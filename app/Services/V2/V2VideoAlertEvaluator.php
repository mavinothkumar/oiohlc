<?php

namespace App\Services\V2;

use App\Http\Controllers\NiftyVolumeDeltaProfileController;
use App\Http\Controllers\OrderFlowStrategyController;
use App\Models\V2VideoTestingAlert;
use App\Services\Options\GammaExposureService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Common, extensible alert evaluator for Video-derived setups in NIFTY MTF Monitor V2.
 *
 * Every emitted alert is STRICTLY classified as:
 *   - tier        = 'TIER_S'
 *   - environment = 'TESTING'
 *   - category    = 'VIDEO'
 *   - allow_execution = false
 *
 * To add a new video setup later (V4, V5, ...), add a new evaluator method and call it inside evaluate().
 */
class V2VideoAlertEvaluator
{
    public const TIER = 'TIER_S';
    public const ENVIRONMENT = 'TESTING';
    public const CATEGORY = 'VIDEO';
    public const ALLOW_EXECUTION = false;

    public const BUFFER_PTS = 15.0;

    public function __construct(
        protected GammaExposureService $gexService,
        protected NiftyVolumeDeltaProfileController $vdController,
        protected OrderFlowStrategyController $ofController
    ) {}

    public function evaluate(string $date, ?string $expiry = null, string $symbol = 'NIFTY', ?string $asOf = null): array
    {
        $symbol = strtoupper(trim($symbol));
        $nowIst = Carbon::now('Asia/Kolkata');
        $alertTime = $nowIst->format('H:i:s');
        $barSlot = $this->floorTo5Min($asOf ?: $nowIst->format('H:i'));

        $vdReq = new Request(array_filter([
            'date'   => $date,
            'symbol' => $symbol,
            'tf'     => '5m',
            'step'   => $symbol === 'BANKNIFTY' ? 10 : 5,
            'window' => 'all',
            'as_of'  => $asOf,
        ], fn ($v) => $v !== null && $v !== ''));

        $vd = [];
        try {
            $vd = $this->vdController->getData($vdReq)->getData(true);
        } catch (\Throwable $e) {
            $vd = [];
        }

        $gex = [];
        try {
            $gex = $this->gexService->calculateGex($date, $expiry, $symbol, $asOf);
        } catch (\Throwable $e) {
            $gex = [];
        }

        $hasVd = !empty($vd['has_data']);
        $hasGex = !empty($gex['success']);
        $price = (float) ($vd['summary']['ltp'] ?? $gex['spot'] ?? 0);
        $poc = isset($vd['summary']['poc']) ? (float) $vd['summary']['poc'] : null;
        $vah = isset($vd['value_area']['vah']) ? (float) $vd['value_area']['vah'] : null;
        $val = isset($vd['value_area']['val']) ? (float) $vd['value_area']['val'] : null;

        $candidates = [];

        if ($price > 0) {
            // Video 1: Negative Gamma + Key Gamma Level Confluence (Flip / Call Wall / Put Wall)
            if ($hasGex) {
                $this->evalVideo1Gex($candidates, $gex, $price, $poc, $vah);
            }

            // Video 2: Vol-TPO Trap (HVN+1T) & Aligned 3-Way Rejection (LVN+1T+Delta)
            if ($hasVd) {
                $this->evalVideo2TrapsAndAligned($candidates, $vd, $price, $poc);
            }

            // Video 3: Finished Tail vs Unfinished Flat Auction (Top / Bottom Row)
            if ($hasVd) {
                $this->evalVideo3AuctionCompletion($candidates, $vd, $price, $poc);
            }

            // Video 5: LVN ("Thin Ice") Entry vs HVN ("Sand") Target + Dwell-Time Rule
            if ($hasVd) {
                $this->evalVideo5LvnIce($candidates, $vd, $price, $poc);
            }
        }

        // Video 4: Institutional Execution Algo Fingerprint (TWAP / POV / Iceberg persistence)
        $this->evalVideo4InstitutionalAlgo($candidates, $date, $symbol, $price, $poc);

        // Persist newly matched alerts ONLY during live market hours (09:15–15:40 IST) for today.
        // Never invent after-hours slots (e.g. 18:30 / 19:20) or pollute history during replay/backtest.
        $newlyLogged = [];
        $nowTimeIst = $nowIst->format('H:i:s');
        $isLiveSessionPersist = ($date === $nowIst->toDateString())
            && empty($asOf)
            && ($nowTimeIst >= '09:15:00' && $nowTimeIst <= '15:40:00');
        if ($isLiveSessionPersist && Schema::hasTable('v2_video_testing_alerts')) {
            foreach ($candidates as $c) {
                $record = [
                    'trade_date'      => $date,
                    'alert_time'      => $alertTime,
                    'bar_slot'        => $barSlot,
                    'symbol'          => $symbol,
                    'expiry_date'     => $gex['expiry'] ?? $expiry,
                    'tier'            => self::TIER,
                    'environment'     => self::ENVIRONMENT,
                    'category'        => self::CATEGORY,
                    'allow_execution' => self::ALLOW_EXECUTION,
                    'video_code'      => $c['video_code'],
                    'video_title'     => $c['video_title'],
                    'rule_name'       => $c['rule_name'],
                    'direction'       => $c['direction'],
                    'price'           => $c['price'],
                    'sl_price'        => $c['sl_price'],
                    'target_price'    => $c['target_price'],
                    'target_label'    => $c['target_label'],
                    'summary'         => mb_substr($c['summary'], 0, 255),
                    'why_text'        => $c['why_text'],
                    'checklist_json'  => $c['checklist'],
                    'metrics_json'    => $c['metrics'],
                    'snapshot_json'   => [
                        'ltp'       => $price,
                        'poc'       => $poc,
                        'vah'       => $vah,
                        'val'       => $val,
                        'net_gex'   => $gex['summary']['total_net_gex_cr'] ?? null,
                        'flip'      => $gex['summary']['zero_gamma_flip'] ?? null,
                        'call_wall' => $gex['summary']['call_wall']['strike'] ?? null,
                        'put_wall'  => $gex['summary']['put_wall']['strike'] ?? null,
                    ],
                ];

                $existing = V2VideoTestingAlert::where('symbol', $symbol)
                    ->whereDate('trade_date', $date)
                    ->where('bar_slot', $barSlot)
                    ->where('video_code', $c['video_code'])
                    ->where('direction', $c['direction'])
                    ->first();

                if (!$existing) {
                    $created = V2VideoTestingAlert::create($record);
                    $newlyLogged[] = $created;

                    try {
                        \App\Models\UnifiedAlertLog::record([
                            'alert_key'  => "V2_VIDEO|{$symbol}|{$date}|{$barSlot}|{$c['video_code']}|{$c['direction']}",
                            'source'     => 'V2_VIDEO',
                            'alert_type' => $c['video_code'] ?? 'VIDEO_ALERT',
                            'symbol'     => $symbol,
                            'trade_date' => $date,
                            'timeframe'  => '5m',
                            'direction'  => $c['direction'],
                            'badge'      => $record['tier'] ?? 'TIER_S',
                            'title'      => $c['rule_name'] ?? 'V2 Video Alert',
                            'detail'     => $c['summary'] ?? null,
                            'price'      => $c['entry_price'] ?? null,
                            'bar_time'   => $barSlot,
                            'payload'    => $record,
                        ]);
                    } catch (\Throwable $e) {
                        // Never block evaluator if unified alert logging fails
                    }
                }
            }
        }

        $todayAlerts = Schema::hasTable('v2_video_testing_alerts')
            ? V2VideoTestingAlert::where('symbol', $symbol)
                ->whereDate('trade_date', $date)
                ->orderByDesc('id')
                ->limit(100)
                ->get()
            : collect();

        return [
            'success'          => true,
            'tier'             => self::TIER,
            'environment'      => self::ENVIRONMENT,
            'category'         => self::CATEGORY,
            'allow_execution'  => self::ALLOW_EXECUTION,
            'trade_date'       => $date,
            'symbol'           => $symbol,
            'bar_slot'         => $barSlot,
            'checked_at'       => $alertTime,
            'price'            => $price,
            'has_vd'           => $hasVd,
            'has_gex'          => $hasGex,
            'matched_now'      => count($candidates),
            'newly_logged'     => count($newlyLogged),
            'new_alerts'       => $newlyLogged,
            'alerts'           => $todayAlerts,
        ];
    }

    /**
     * VIDEO 1: VWAP + Options Flow + Heatmap (Negative Gamma / Key GEX Level Confluence)
     */
    private function evalVideo1Gex(array &$out, array $gex, float $price, ?float $poc, ?float $vah): void
    {
        $sum = $gex['summary'] ?? [];
        $netGex = (float) ($sum['total_net_gex_cr'] ?? 0);
        $flip = (float) ($sum['zero_gamma_flip'] ?? 0);
        $cw = (float) ($sum['call_wall']['strike'] ?? 0);
        $pw = (float) ($sum['put_wall']['strike'] ?? 0);
        $isNegGex = $netGex < 0;

        $levels = array_filter([
            ['label' => 'Zero Gamma Flip', 'price' => $flip, 'dir' => $price >= $flip ? 'BULLISH' : 'BEARISH'],
            ['label' => 'Call Wall',       'price' => $cw,   'dir' => $price >= $cw ? 'BULLISH' : 'BEARISH'],
            ['label' => 'Put Wall',        'price' => $pw,   'dir' => $price <= $pw ? 'BEARISH' : 'BULLISH'],
        ], fn ($l) => $l['price'] > 0 && abs($price - $l['price']) <= self::BUFFER_PTS);

        foreach ($levels as $lvl) {
            $dist = round($price - $lvl['price'], 2);
            $dir = $lvl['dir'];
            $risk = 25.0;
            $sl = $dir === 'BULLISH' ? round($price - $risk, 2) : round($price + $risk, 2);
            $tp = $dir === 'BULLISH' ? round($price + ($risk * 2), 2) : round($price - ($risk * 2), 2);
            $regimeTxt = $isNegGex ? '-GEX (Trend/Amplify)' : '+GEX (Pin/Revert)';

            $out[] = [
                'video_code'   => 'V1_GEX_CONFLUENCE',
                'video_title'  => 'V1: VWAP + Options Flow + Heatmap',
                'rule_name'    => "GEX Level Test: {$lvl['label']}",
                'direction'    => $dir,
                'price'        => $price,
                'sl_price'     => $sl,
                'target_price' => $tp,
                'target_label' => '2R',
                'summary'      => "Price testing {$lvl['label']} ({$lvl['price']}) in {$regimeTxt} regime",
                'why_text'     => $isNegGex
                    ? "Negative gamma ({$netGex} Cr) causes dealers to amplify moves. Watch for absorption at a resting DOM wall before taking continuation (2R target)."
                    : "Positive gamma ({$netGex} Cr) dampens moves. Expect mean-reversion/pinning unless strong delta breaks through {$lvl['label']}.",
                'checklist'    => [
                    ['item' => 'GEX Regime', 'value' => $regimeTxt, 'ok' => $isNegGex],
                    ['item' => "Near {$lvl['label']}", 'value' => sprintf('%+.1f pts', $dist), 'ok' => true],
                    ['item' => 'VAH Context', 'value' => $vah ? sprintf('VAH %.0f (%s)', $vah, $price > $vah ? 'Above' : 'Below') : 'N/A', 'ok' => $vah !== null && $price > $vah],
                    ['item' => 'Confirm on 30-DOM', 'value' => 'Verify bid/ask wall + absorbed volume before entry', 'ok' => false],
                ],
                'metrics'      => [
                    'net_gex_cr' => round($netGex, 2),
                    'level'      => $lvl['label'],
                    'level_px'   => $lvl['price'],
                    'distance'   => $dist,
                    'flip'       => $flip,
                    'call_wall'  => $cw,
                    'put_wall'   => $pw,
                    'poc'        => $poc,
                ],
            ];
            break; // Emit strongest/closest GEX level per 5m bar
        }
    }

    /**
     * VIDEO 2: Volume + Delta + TPO -> Trap (HVN+1T) & Aligned 3-Way Rejection (LVN+1T+Delta Outlier)
     */
    private function evalVideo2TrapsAndAligned(array &$out, array $vd, float $price, ?float $poc): void
    {
        $profile = $vd['profile'] ?? [];
        if (empty($profile)) {
            return;
        }

        // 2a. Trap Level: Heavy volume + barely any time (single print)
        $closestTrap = null;
        $minTrapDist = self::BUFFER_PTS + 0.01;
        foreach ($profile as $row) {
            if (empty($row['is_trap'])) {
                continue;
            }
            $d = abs($price - (float) $row['price']);
            if ($d <= self::BUFFER_PTS && $d < $minTrapDist) {
                $minTrapDist = $d;
                $closestTrap = $row;
            }
        }
        if ($closestTrap) {
            $tPx = (float) $closestTrap['price'];
            $delta = (int) ($closestTrap['delta'] ?? 0);
            $dir = $delta >= 0 ? 'BEARISH' : 'BULLISH'; // Heavy one-sided pass-through trap fades toward POC
            $risk = 20.0;
            $sl = $dir === 'BULLISH' ? round($tPx - $risk, 2) : round($tPx + $risk, 2);
            $tp = $poc && abs($poc - $price) >= 10 ? round($poc, 2) : ($dir === 'BULLISH' ? round($price + 40, 2) : round($price - 40, 2));

            $out[] = [
                'video_code'   => 'V2_VOL_TPO_TRAP',
                'video_title'  => 'V2: Volume + Delta + TPO',
                'rule_name'    => 'Trap Zone (HVN + Single Print)',
                'direction'    => $dir,
                'price'        => $price,
                'sl_price'     => $sl,
                'target_price' => $tp,
                'target_label' => $poc ? 'POC' : '2R',
                'summary'      => "Retesting HVN+1T trap at {$tPx} (vol {$closestTrap['volume']}, 1 TPO period)",
                'why_text'     => "Heavy volume traded at {$tPx} in only 1 TPO period ({$closestTrap['tpo_letters']}). Size passed through without acceptance — watch DOM wall holding and target POC.",
                'checklist'    => [
                    ['item' => 'HVN Volume', 'value' => number_format((int) $closestTrap['volume']), 'ok' => true],
                    ['item' => 'TPO Count', 'value' => '1 period (Single Print)', 'ok' => true],
                    ['item' => 'Level Delta', 'value' => sprintf('%+d', $delta), 'ok' => true],
                    ['item' => 'Target POC', 'value' => $poc ? (string) round($poc, 0) : 'N/A', 'ok' => $poc !== null],
                ],
                'metrics'      => [
                    'trap_price' => $tPx,
                    'volume'     => (int) $closestTrap['volume'],
                    'delta'      => $delta,
                    'tpo_letters'=> $closestTrap['tpo_letters'] ?? '',
                    'poc'        => $poc,
                ],
            ];
        }

        // 2b. Aligned 3-Way Rejection: LVN + Single Print + Delta Outlier at one price
        $closestAl = null;
        $minAlDist = self::BUFFER_PTS + 0.01;
        foreach ($profile as $row) {
            if (empty($row['is_aligned_rejection'])) {
                continue;
            }
            $d = abs($price - (float) $row['price']);
            if ($d <= self::BUFFER_PTS && $d < $minAlDist) {
                $minAlDist = $d;
                $closestAl = $row;
            }
        }
        if ($closestAl) {
            $aPx = (float) $closestAl['price'];
            $delta = (int) ($closestAl['delta'] ?? 0);
            $dir = $delta >= 0 ? 'BULLISH' : 'BEARISH';
            $risk = 20.0;
            $sl = $dir === 'BULLISH' ? round($aPx - $risk, 2) : round($aPx + $risk, 2);
            $tp = $poc && abs($poc - $price) >= 10 ? round($poc, 2) : ($dir === 'BULLISH' ? round($price + 40, 2) : round($price - 40, 2));

            $out[] = [
                'video_code'   => 'V2_ALIGNED_REJECTION',
                'video_title'  => 'V2: Volume + Delta + TPO',
                'rule_name'    => 'Aligned LVN + 1T + Delta Outlier',
                'direction'    => $dir,
                'price'        => $price,
                'sl_price'     => $sl,
                'target_price' => $tp,
                'target_label' => $poc ? 'POC' : '2R',
                'summary'      => "3-Way alignment (LVN+1T+Δ) at {$aPx} — delta " . sprintf('%+d', $delta),
                'why_text'     => "Volume (LVN), Time (Single Print), and Aggression (Delta Outlier) all line up at {$aPx}. Check heatmap/DOM for resting wall absorption before entry; target POC.",
                'checklist'    => [
                    ['item' => 'LVN (Low Volume)', 'value' => number_format((int) $closestAl['volume']), 'ok' => true],
                    ['item' => 'Single Print (1T)', 'value' => $closestAl['tpo_letters'] ?? '1', 'ok' => true],
                    ['item' => 'Delta Outlier', 'value' => sprintf('%+d', $delta), 'ok' => true],
                    ['item' => 'Target POC', 'value' => $poc ? (string) round($poc, 0) : 'N/A', 'ok' => $poc !== null],
                ],
                'metrics'      => [
                    'aligned_price' => $aPx,
                    'volume'        => (int) $closestAl['volume'],
                    'delta'         => $delta,
                    'tpo_letters'   => $closestAl['tpo_letters'] ?? '',
                    'poc'           => $poc,
                ],
            ];
        }
    }

    /**
     * VIDEO 3: Buying The Break — Read The Top Row First (Finished Tail vs Unfinished Flat)
     */
    private function evalVideo3AuctionCompletion(array &$out, array $vd, float $price, ?float $poc): void
    {
        $auc = $vd['auction_quality'] ?? [];
        foreach (['high' => true, 'low' => false] as $side => $isHigh) {
            $item = $auc[$side] ?? null;
            if (!$item || empty($item['price']) || ($item['type'] ?? 'NEUTRAL') === 'NEUTRAL') {
                continue;
            }
            $lvlPx = (float) $item['price'];
            $dist = abs($price - $lvlPx);
            if ($dist > self::BUFFER_PTS) {
                continue;
            }

            $isUnfinished = $item['type'] === 'UNFINISHED_FLAT';
            $dir = $isHigh
                ? ($isUnfinished ? 'BULLISH' : 'BEARISH')
                : ($isUnfinished ? 'BEARISH' : 'BULLISH');
            $code = $isUnfinished ? 'V3_UNFINISHED_AUCTION' : 'V3_FINISHED_TAIL_TRAP';
            $risk = 20.0;
            $sl = $dir === 'BULLISH' ? round($price - $risk, 2) : round($price + $risk, 2);
            $tp = (!$isUnfinished && $poc && abs($poc - $price) >= 10)
                ? round($poc, 2)
                : ($dir === 'BULLISH' ? round($price + 40, 2) : round($price - 40, 2));

            $out[] = [
                'video_code'   => $code,
                'video_title'  => 'V3: Read The Top Row First',
                'rule_name'    => $item['label'],
                'direction'    => $dir,
                'price'        => $price,
                'sl_price'     => $sl,
                'target_price' => $tp,
                'target_label' => (!$isUnfinished && $poc) ? 'POC' : '2R',
                'summary'      => "{$item['label']} at {$lvlPx} ({$item['ratio']}x avg · {$item['taps']} taps)",
                'why_text'     => $item['desc'],
                'checklist'    => [
                    ['item' => 'Extreme Type', 'value' => $item['type'], 'ok' => true],
                    ['item' => 'Row Vol Ratio', 'value' => "{$item['ratio']}x avg row vol", 'ok' => $isUnfinished ? $item['ratio'] >= 0.45 : $item['ratio'] <= 0.15],
                    ['item' => 'Candle Taps', 'value' => "{$item['taps']} taps", 'ok' => $isUnfinished ? $item['taps'] >= 2 : $item['taps'] <= 2],
                    ['item' => 'Two-Sided Trade', 'value' => !empty($item['two_sided']) ? 'YES (Bid & Ask)' : 'NO (One-sided)', 'ok' => !empty($item['two_sided'])],
                ],
                'metrics'      => [
                    'side'      => strtoupper($side),
                    'level_px'  => $lvlPx,
                    'buy_vol'   => (int) ($item['buy_vol'] ?? 0),
                    'sell_vol'  => (int) ($item['sell_vol'] ?? 0),
                    'total_vol' => (int) ($item['total_vol'] ?? 0),
                    'ratio'     => (float) ($item['ratio'] ?? 0),
                    'taps'      => (int) ($item['taps'] ?? 0),
                    'two_sided' => (bool) ($item['two_sided'] ?? false),
                    'poc'       => $poc,
                ],
            ];
        }
    }

    /**
     * VIDEO 4: TWAP, POV, Iceberg, VWAP — Institutional Order Algorithm Fingerprint
     * Detects persistent one-sided slicing/iceberg/POV share across the last 6 x 5m bars.
     */
    private function evalVideo4InstitutionalAlgo(array &$out, string $date, string $symbol, float $fallbackPrice, ?float $poc): void
    {
        try {
            $req = new Request([
                'date'   => $date,
                'symbol' => $symbol,
            ]);
            $res = $this->ofController->get5mVolumeFlow($req)->getData(true);
            $buckets = $res['buckets'] ?? [];
            if (count($buckets) < 3) {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }

        $window = array_slice($buckets, -6);
        $winCount = count($window);
        $buyDom = 0;
        $sellDom = 0;
        $stealthBars = 0;
        $icebergBars = 0;
        $buyVolSum = 0;
        $sellVolSum = 0;
        $totVolSum = 0;
        $clipSum = 0;
        $clipCnt = 0;

        foreach ($window as $b) {
            $side = strtoupper((string) ($b['dominant_side'] ?? ''));
            if ($side === 'BUY') {
                $buyDom++;
            } elseif ($side === 'SELL') {
                $sellDom++;
            }
            if (!empty($b['is_stealth_slicing'])) {
                $stealthBars++;
            }
            if ((int) ($b['iceberg_count'] ?? 0) > 0) {
                $icebergBars++;
            }
            $buyVolSum += (int) ($b['buy_qty'] ?? 0);
            $sellVolSum += (int) ($b['sell_qty'] ?? 0);
            $totVolSum += (int) ($b['total_qty'] ?? 0);
            if ((int) ($b['avg_clip_qty'] ?? 0) > 0) {
                $clipSum += (int) $b['avg_clip_qty'];
                $clipCnt++;
            }
        }

        if ($totVolSum <= 0) {
            return;
        }

        $isBull = $buyDom >= $sellDom;
        $alignedBars = $isBull ? $buyDom : $sellDom;
        $share = $isBull ? ($buyVolSum / $totVolSum) : ($sellVolSum / $totVolSum);
        $sharePct = round($share * 100, 1);
        $avgClip = $clipCnt > 0 ? (int) round($clipSum / $clipCnt) : 0;

        // Require persistent one-sided dominance + either slicing/iceberg footprint or elevated POV share
        $persistent = ($alignedBars / $winCount) >= 0.65;
        $hasAlgoEvidence = ($stealthBars >= 1 || $icebergBars >= 1 || $share >= 0.62);
        if (!$persistent || !$hasAlgoEvidence) {
            return;
        }

        $first = $window[0];
        $last = $window[$winCount - 1];
        $startOpen = (float) ($first['open_price'] ?? $fallbackPrice);
        $curPrice = (float) ($last['close_price'] ?? $fallbackPrice);
        if ($curPrice <= 0) {
            $curPrice = $fallbackPrice;
        }
        $priceChg = round($curPrice - $startOpen, 2);
        $priceConfirmed = $isBull ? ($priceChg >= 0) : ($priceChg <= 0);

        $dir = $isBull ? 'BULLISH' : 'BEARISH';
        $algoTags = [];
        if ($stealthBars > 0) {
            $algoTags[] = "TWAP/Stealth ({$stealthBars}b)";
        }
        if ($icebergBars > 0) {
            $algoTags[] = "Iceberg ({$icebergBars}b)";
        }
        if ($share >= 0.60) {
            $algoTags[] = "POV {$sharePct}%";
        }
        $algoLabel = implode(' + ', $algoTags) ?: 'Algo Persistence';

        $risk = 25.0;
        $sl = $isBull ? round($curPrice - $risk, 2) : round($curPrice + $risk, 2);
        $tp = $isBull ? round($curPrice + ($risk * 2), 2) : round($curPrice - ($risk * 2), 2);
        $modeTxt = $isBull ? ($priceConfirmed ? 'Accumulation' : 'Passive Absorption') : ($priceConfirmed ? 'Distribution' : 'Passive Absorption');

        $out[] = [
            'video_code'   => 'V4_INSTITUTIONAL_ALGO',
            'video_title'  => 'V4: TWAP / POV / Iceberg Algos',
            'rule_name'    => "Institutional {$modeTxt} ({$dir})",
            'direction'    => $dir,
            'price'        => $curPrice,
            'sl_price'     => $sl,
            'target_price' => $tp,
            'target_label' => '2R',
            'summary'      => "{$algoLabel} · {$alignedBars}/{$winCount} bars {$dir} · Price " . sprintf('%+.1f', $priceChg) . 'p',
            'why_text'     => $priceConfirmed
                ? "Persistent one-sided execution ({$alignedBars}/{$winCount} 5m bars, {$sharePct}% volume share, avg clip {$avgClip}) with price confirming ({$priceChg}p). Institutional {$modeTxt} bias."
                : "Persistent {$dir} slicing ({$alignedBars}/{$winCount} bars, {$sharePct}% share) detected while price moved against it ({$priceChg}p). Wait for reclaim/confirmation before entry.",
            'checklist'    => [
                ['item' => 'Direction Persistence', 'value' => "{$alignedBars}/{$winCount} bars {$dir}", 'ok' => true],
                ['item' => 'POV Volume Share', 'value' => "{$sharePct}%", 'ok' => $share >= 0.60],
                ['item' => 'TWAP / Stealth Slicing', 'value' => "{$stealthBars} bars (avg clip {$avgClip})", 'ok' => $stealthBars >= 1],
                ['item' => 'Iceberg Reloads', 'value' => "{$icebergBars} bars", 'ok' => $icebergBars >= 1],
                ['item' => 'Price Confirmation', 'value' => sprintf('%+.1f pts (%s)', $priceChg, $priceConfirmed ? 'Aligned' : 'Diverging'), 'ok' => $priceConfirmed],
            ],
            'metrics'      => [
                'aligned_bars' => "{$alignedBars}/{$winCount}",
                'pov_share'    => "{$sharePct}%",
                'stealth_bars' => $stealthBars,
                'iceberg_bars' => $icebergBars,
                'avg_clip'     => $avgClip,
                'price_chg'    => $priceChg,
                'poc'          => $poc,
            ],
        ];
    }

    /**
     * VIDEO 5: LVN & HVN — Enter at LVN ("Thin Ice") fast bounce, avoid HVN ("Sand") entries & use HVN/POC as TP.
     * Dwell-time rule: instant bounce (1-2 bars) = BOUNCE; sitting on LVN >=3 bars (~15m) with delta = CRACK warning.
     */
    private function evalVideo5LvnIce(array &$out, array $vd, float $price, ?float $poc): void
    {
        $lvns = $vd['lvns'] ?? [];
        $candles = $vd['candles'] ?? [];
        $hvns = $vd['zones'] ?? [];
        if (empty($lvns) || count($candles) < 2) {
            return;
        }

        // Find nearest LVN edge within +-15 pts of current price
        $nearest = null;
        $minDist = 15.01;
        foreach ($lvns as $z) {
            $lo = (float) ($z['band_low'] ?? $z['low'] ?? 0);
            $hi = (float) ($z['band_high'] ?? $z['high'] ?? 0);
            if ($lo <= 0 || $hi <= 0) {
                continue;
            }
            $mid = ($lo + $hi) / 2.0;
            $d = min(abs($price - $lo), abs($price - $hi), abs($price - $mid));
            if ($d <= 15.0 && $d < $minDist) {
                $minDist = $d;
                $nearest = ['low' => $lo, 'high' => $hi, 'mid' => $mid];
            }
        }
        if (!$nearest) {
            return;
        }

        // Check dwell time across last 6 x 5m candles
        $recent = array_slice($candles, -6);
        $dwellBars = 0;
        $recentDelta = 0;
        foreach ($recent as $c) {
            $cLo = (float) ($c['low'] ?? 0);
            $cHi = (float) ($c['high'] ?? 0);
            if ($cLo <= $nearest['high'] + 8 && $cHi >= $nearest['low'] - 8) {
                $dwellBars++;
                $recentDelta += (int) ($c['delta'] ?? 0);
            }
        }

        $last = end($recent);
        $prev = count($recent) >= 2 ? $recent[count($recent) - 2] : $last;
        $lastOpen = (float) ($last['open'] ?? $price);
        $lastClose = (float) ($last['close'] ?? $price);
        $lastLow = (float) ($last['low'] ?? $price);
        $lastHigh = (float) ($last['high'] ?? $price);
        $lastDelta = (int) ($last['delta'] ?? 0);

        // Nearest HVN / POC as take-profit target (never enter at HVN!)
        $tp = $poc ? round($poc, 2) : null;
        $tpLabel = 'POC';
        $bestHvnDist = PHP_FLOAT_MAX;
        foreach ($hvns as $hz) {
            $hMid = ((float) ($hz['band_low'] ?? 0) + (float) ($hz['band_high'] ?? 0)) / 2.0;
            if ($hMid > 0 && abs($hMid - $price) >= 18 && abs($hMid - $price) < $bestHvnDist) {
                $bestHvnDist = abs($hMid - $price);
                $tp = round($hMid, 2);
                $tpLabel = 'HVN';
            }
        }

        // Case A: Sitting on the ice (>=3 bars ~15m) -> likely to crack through
        if ($dwellBars >= 3) {
            $dir = $recentDelta >= 0 ? 'BULLISH' : 'BEARISH';
            $risk = 20.0;
            $sl = $dir === 'BULLISH' ? round($nearest['low'] - $risk, 2) : round($nearest['high'] + $risk, 2);
            $tpOut = $tp ?? ($dir === 'BULLISH' ? round($price + 40, 2) : round($price - 40, 2));

            $out[] = [
                'video_code'   => 'V5_LVN_ICE_CRACK',
                'video_title'  => 'V5: LVN (Ice) & HVN (Sand)',
                'rule_name'    => 'LVN Ice Cracking (Dwell ≥ 3 Bars)',
                'direction'    => $dir,
                'price'        => $price,
                'sl_price'     => $sl,
                'target_price' => $tpOut,
                'target_label' => $tp ? $tpLabel : '2R',
                'summary'      => sprintf('Price sat on LVN %.0f–%.0f for %d bars (~%dm) · Δ %+d', $nearest['low'], $nearest['high'], $dwellBars, $dwellBars * 5, $recentDelta),
                'why_text'     => "Price lingered on the LVN ('thin ice') for {$dwellBars} bars (~" . ($dwellBars * 5) . "m) instead of bouncing instantly. Expect a break-through in delta direction; take profit at {$tpLabel} (do NOT enter at HVN).",
                'checklist'    => [
                    ['item' => 'LVN Zone', 'value' => sprintf('%.0f–%.0f', $nearest['low'], $nearest['high']), 'ok' => true],
                    ['item' => 'Dwell Time', 'value' => "{$dwellBars} bars (~" . ($dwellBars * 5) . 'm) — Slow', 'ok' => false],
                    ['item' => 'Cumulative Dwell Δ', 'value' => sprintf('%+d', $recentDelta), 'ok' => true],
                    ['item' => "Target {$tpLabel}", 'value' => (string) $tpOut, 'ok' => $tp !== null],
                ],
                'metrics'      => [
                    'lvn_low'     => round($nearest['low'], 1),
                    'lvn_high'    => round($nearest['high'], 1),
                    'dwell_bars'  => $dwellBars,
                    'dwell_delta' => $recentDelta,
                    'target_hvn'  => $tpOut,
                ],
            ];
            return;
        }

        // Case B: Fast bounce off the LVN edge (touched within 1-2 bars and rejected away)
        $bullBounce = ($lastLow <= $nearest['high'] + 5 && $lastClose > $lastOpen && ($lastClose - $lastLow) >= max(4.0, ($lastHigh - $lastLow) * 0.5));
        $bearBounce = ($lastHigh >= $nearest['low'] - 5 && $lastClose < $lastOpen && ($lastHigh - $lastClose) >= max(4.0, ($lastHigh - $lastLow) * 0.5));
        if (!$bullBounce && !$bearBounce) {
            return;
        }

        $dir = $bullBounce ? 'BULLISH' : 'BEARISH';
        $sl = $bullBounce ? round($nearest['low'] - 15, 2) : round($nearest['high'] + 15, 2);
        $tpOut = $tp ?? ($bullBounce ? round($price + 40, 2) : round($price - 40, 2));

        $out[] = [
            'video_code'   => 'V5_LVN_ICE_BOUNCE',
            'video_title'  => 'V5: LVN (Ice) & HVN (Sand)',
            'rule_name'    => "LVN Fast Bounce ({$dir})",
            'direction'    => $dir,
            'price'        => $price,
            'sl_price'     => $sl,
            'target_price' => $tpOut,
            'target_label' => $tp ? $tpLabel : '2R',
            'summary'      => sprintf('Fast %s bounce off LVN %.0f–%.0f (%d bar dwell) → Target %s %.0f', $dir, $nearest['low'], $nearest['high'], $dwellBars, $tpLabel, $tpOut),
            'why_text'     => "Price touched the LVN edge ('thin ice') and bounced immediately ({$dwellBars} bar dwell, Δ " . sprintf('%+d', $lastDelta) . "). Enter on the rejection and take profit at {$tpLabel} ('sand') — avoid entering at HVN.",
            'checklist'    => [
                ['item' => 'LVN Zone', 'value' => sprintf('%.0f–%.0f', $nearest['low'], $nearest['high']), 'ok' => true],
                ['item' => 'Dwell Time', 'value' => "{$dwellBars} bar(s) — Fast Bounce", 'ok' => true],
                ['item' => 'Bounce Candle Δ', 'value' => sprintf('%+d', $lastDelta), 'ok' => $bullBounce ? $lastDelta >= 0 : $lastDelta <= 0],
                ['item' => "Target {$tpLabel}", 'value' => (string) $tpOut, 'ok' => $tp !== null],
            ],
            'metrics'      => [
                'lvn_low'     => round($nearest['low'], 1),
                'lvn_high'    => round($nearest['high'], 1),
                'dwell_bars'  => $dwellBars,
                'last_delta'  => $lastDelta,
                'target_hvn'  => $tpOut,
            ],
        ];
    }

    private function floorTo5Min(string $hhmm): string
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})/', $hhmm, $m)) {
            return '09:15';
        }
        $h = (int) $m[1];
        $min = intdiv((int) $m[2], 5) * 5;
        return sprintf('%02d:%02d', $h, $min);
    }
}
