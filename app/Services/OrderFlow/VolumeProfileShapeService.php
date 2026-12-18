<?php

namespace App\Services\OrderFlow;

use App\Models\OrderFlowTradedVolume;
use App\Models\VolumeProfileShapeSnapshot;
use App\Services\FuturesCandleService;
use App\Services\OrderFlowLab\MarketProfileBuilder;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class VolumeProfileShapeService
{
    public const SHAPE_D = 'D_SHAPE';
    public const SHAPE_P = 'P_SHAPE';
    public const SHAPE_B = 'B_SHAPE';
    public const SHAPE_DOUBLE = 'DOUBLE_DIST';
    public const SHAPE_THIN = 'THIN_TREND';
    public const SHAPE_FORMING = 'FORMING';

    public function __construct(
        protected MarketProfileBuilder $profileBuilder
    ) {}

    /**
     * Get stored 5m VP Shape snapshots for a date, automatically building & persisting
     * missing bars (e.g. historical backfill or newly closed live bars) without recalculating
     * already-stored bars on replay.
     */
    public function getTimelineForDate(
        string $symbol,
        string $date,
        ?string $upToTime = null,
        bool $forceRebuild = false
    ): array {
        $symbol = strtoupper(trim($symbol));
        $nowKolkata = Carbon::now('Asia/Kolkata');
        $isToday = ($date === $nowKolkata->toDateString());
        $curTimeStr = $nowKolkata->format('H:i');

        $stored = VolumeProfileShapeSnapshot::where('symbol', $symbol)
            ->where('trade_date', $date)
            ->orderBy('bar_time')
            ->get();

        if ($forceRebuild) {
            $stored = collect();
        }

        // If scrubbing to a specific historical time already stored in DB, return immediately without recalculating
        if (! $forceRebuild && $upToTime && $stored->isNotEmpty() && $stored->last()->bar_time >= $upToTime) {
            $needBuild = false;
        } else {
            // Load 5m candles only if we have no stored rows, or if it's today (to catch new 5m bars)
            $needBuild = $stored->isEmpty() || ($isToday && $curTimeStr <= '15:40');
        }

        if ($needBuild) {
            $candles5m = FuturesCandleService::loadCandlesForDate($symbol, $date, 5);
            if (! empty($candles5m)) {
                $storedMap = $stored->keyBy('bar_time');
                $latestCandleTime = end($candles5m)['time_str'] ?? '';

                // Determine if any completed candle bar is missing from DB (skip unclosed forming live bar)
                $missingBars = [];
                foreach ($candles5m as $c) {
                    $bt = $c['time_str'] ?? '';
                    if ($bt === '') {
                        continue;
                    }
                    if ($isToday && $curTimeStr <= '15:35') {
                        $barCloseStr = date('H:i', strtotime("1970-01-01 {$bt}:00") + 300);
                        if ($curTimeStr < $barCloseStr) {
                            continue;
                        }
                    }
                    if (! $storedMap->has($bt)) {
                        $missingBars[] = $bt;
                    }
                }

                if (! empty($missingBars)) {
                    $completedCandles = ($isToday && $curTimeStr <= '15:35')
                        ? array_values(array_filter($candles5m, function ($c) use ($curTimeStr) {
                            $bt = $c['time_str'] ?? '';
                            if ($bt === '') {
                                return false;
                            }
                            $barCloseStr = date('H:i', strtotime("1970-01-01 {$bt}:00") + 300);
                            return $curTimeStr >= $barCloseStr;
                        }))
                        : $candles5m;

                    if (! empty($completedCandles)) {
                        $this->buildAndPersistDate($symbol, $date, $completedCandles, $storedMap, null);
                        $stored = VolumeProfileShapeSnapshot::where('symbol', $symbol)
                            ->where('trade_date', $date)
                            ->orderBy('bar_time')
                            ->get();
                    }
                }
            }
        }

        if ($stored->isEmpty()) {
            return [
                'success'  => false,
                'message'  => "No 5m Futures data available for {$symbol} on {$date}.",
                'symbol'   => $symbol,
                'date'     => $date,
                'current'  => null,
                'alerts'   => [],
                'timeline' => [],
            ];
        }

        // Filter up to $upToTime if provided (for Backward/Forward scrubbing in MTF V2)
        $filtered = $upToTime
            ? $stored->filter(fn ($row) => $row->bar_time <= $upToTime)->values()
            : $stored;

        if ($filtered->isEmpty()) {
            $filtered = collect([$stored->first()]);
        }

        $current = $filtered->last();
        $allRows = $filtered->values();
        $alerts = $filtered->where('alert_triggered', true)->values()->map(fn ($r) => $this->formatAlertRow($r, $allRows))->all();

        return [
            'success'  => true,
            'symbol'   => $symbol,
            'date'     => $date,
            'up_to'    => $upToTime ?: $current->bar_time,
            'current'  => $this->formatSnapshotRow($current),
            'alerts'   => array_reverse($alerts), // newest first
            'timeline' => $filtered->map(fn ($r) => [
                'bar_time'        => $r->bar_time,
                'shape'           => $r->shape,
                'confidence'      => $r->confidence,
                'bias'            => $r->bias,
                'poc'             => $r->poc,
                'vah'             => $r->vah,
                'val'             => $r->val,
                'alert_triggered' => $r->alert_triggered,
                'alert_direction' => $r->alert_direction,
            ])->all(),
        ];
    }

    /**
     * Build missing 5m bars up to each bar_time (zero lookahead) and persist to DB.
     */
    protected function buildAndPersistDate(
        string $symbol,
        string $date,
        array $candles5m,
        Collection $existingByTime,
        ?string $refreshBarTime = null
    ): void {
        $tradedTicks = OrderFlowTradedVolume::where('trade_date', $date)
            ->where('symbol', $symbol)
            ->where('quantity', '<=', 3000)
            ->orderBy('trade_time')
            ->get(['trade_time', 'side', 'price', 'quantity']);

        $deltaBy5m = [];
        foreach ($tradedTicks as $tick) {
            $tt = substr((string) $tick->trade_time, 0, 5);
            $parts = explode(':', $tt);
            if (count($parts) < 2) {
                continue;
            }
            $mins = ((int) $parts[0] * 60) + (int) $parts[1];
            $bucketMins = (int) (floor($mins / 5) * 5);
            $bucketStr = sprintf('%02d:%02d', intdiv($bucketMins, 60), $bucketMins % 60);
            $signed = strtoupper((string) $tick->side) === 'ASK' ? (int) $tick->quantity : -(int) $tick->quantity;
            $deltaBy5m[$bucketStr] = ($deltaBy5m[$bucketStr] ?? 0) + $signed;
        }

        $runningCvd = 0;
        $cumPV = 0.0;
        $cumVol = 0.0;
        $sessionOpen = (float) ($candles5m[0]['open'] ?? 0);
        $lastAlertIdx = -99;
        $lastAlertDir = '';

        foreach ($candles5m as $idx => $bar) {
            $barTime = $bar['time_str'] ?? '';
            if ($barTime === '') {
                continue;
            }

            $barVol = max(1, (int) ($bar['volume'] ?? 0));
            $isBullBar = ($bar['close'] ?? 0) >= ($bar['open'] ?? 0);
            $netDelta = $deltaBy5m[$barTime] ?? ($isBullBar ? (int) round($barVol * 0.20) : -(int) round($barVol * 0.20));
            $runningCvd += $netDelta;

            $tp = ($bar['high'] + $bar['low'] + $bar['close']) / 3.0;
            $cumPV += ($tp * $barVol);
            $cumVol += $barVol;
            $vwap = round($cumPV / $cumVol, 2);

            // Track cooldown from already-stored bars too
            $existing = $existingByTime->get($barTime);
            if ($existing && $barTime !== $refreshBarTime) {
                if ($existing->alert_triggered) {
                    $lastAlertIdx = $idx;
                    $lastAlertDir = (string) $existing->alert_direction;
                }
                continue;
            }

            $profile = $this->profileBuilder->buildUpTo($candles5m, $tradedTicks, $barTime, 10, 30);
            $classified = $this->classifyShape($profile, $bar, $sessionOpen, $idx + 1);

            $prevBar = $idx > 0 ? $candles5m[$idx - 1] : null;
            $signal = $this->evaluateHighProbAlert(
                $classified,
                $profile,
                $bar,
                $prevBar,
                $netDelta,
                $vwap,
                $sessionOpen,
                $idx,
                $lastAlertIdx,
                $lastAlertDir
            );

            if ($signal['alert_triggered']) {
                $lastAlertIdx = $idx;
                $lastAlertDir = $signal['alert_direction'];
            }

            // Compact bins summary (max 24 bins for mini-histogram UI)
            $binsOut = $this->compactBins($profile['bins'] ?? []);

            VolumeProfileShapeSnapshot::updateOrCreate(
                [
                    'symbol'     => $symbol,
                    'trade_date' => $date,
                    'bar_time'   => $barTime,
                ],
                [
                    'open'              => $bar['open'],
                    'high'              => $bar['high'],
                    'low'               => $bar['low'],
                    'close'             => $bar['close'],
                    'volume'            => (int) ($bar['volume'] ?? 0),
                    'net_delta'         => $netDelta,
                    'cvd'               => $runningCvd,
                    'vwap'              => $vwap,
                    'shape'             => $classified['shape'],
                    'shape_label'       => $classified['shape_label'],
                    'confidence'        => $classified['confidence'],
                    'bias'              => $classified['bias'],
                    'poc'               => $profile['poc'],
                    'vah'               => $profile['vah'],
                    'val'               => $profile['val'],
                    'thin_stem_level'   => $classified['thin_stem_level'],
                    'lvn_gap_low'       => $classified['lvn_gap_low'],
                    'lvn_gap_high'      => $classified['lvn_gap_high'],
                    'target_level'      => $classified['target_level'],
                    'hint_text'         => $classified['hint_text'],
                    'rule_text'         => $classified['rule_text'],
                    'alert_triggered'   => $signal['alert_triggered'],
                    'alert_direction'   => $signal['alert_direction'],
                    'alert_score'       => $signal['alert_score'],
                    'alert_title'       => $signal['alert_title'],
                    'alert_reason'      => $signal['alert_reason'],
                    'sl_price'          => $signal['sl_price'],
                    't1_price'          => $signal['t1_price'],
                    't2_price'          => $signal['t2_price'],
                    'bins_summary_json' => $binsOut,
                    'meta_json'         => array_merge($classified['meta'], [
                        'has_real_ticks' => $profile['has_real_ticks'] ?? false,
                        'vwap_aligned'   => $signal['vwap_aligned'],
                        'delta_aligned'  => $signal['delta_aligned'],
                    ]),
                ]
            );
        }
    }

    /**
     * Classify developing Volume Profile into D, P, b, Double Distribution, or Thin Profile.
     */
    protected function classifyShape(array $profile, array $bar, float $sessionOpen, int $barCount): array
    {
        $bins = $profile['bins'] ?? [];
        $poc = $profile['poc'];
        $vah = $profile['vah'];
        $val = $profile['val'];
        $close = (float) $bar['close'];

        if ($barCount < 3 || empty($bins) || $poc === null) {
            return [
                'shape'           => self::SHAPE_FORMING,
                'shape_label'     => 'Forming Initial Balance',
                'confidence'      => 35,
                'bias'            => 'NEUTRAL',
                'thin_stem_level' => null,
                'lvn_gap_low'     => null,
                'lvn_gap_high'    => null,
                'target_level'    => $poc,
                'hint_text'       => 'Profile forming (< 15m). Waiting for structure.',
                'rule_text'       => 'Wait for at least 3 x 5m candles before trading VP shape.',
                'meta'            => ['bar_count' => $barCount],
            ];
        }

        $prices = array_column($bins, 'price');
        $vols = array_column($bins, 'volume');
        $minP = min($prices);
        $maxP = max($prices);
        $range = max(10.0, (float) ($maxP - $minP));
        $totalVol = max(1, array_sum($vols));
        $avgVol = $totalVol / max(1, count($bins));
        $maxVol = max($vols);

        $pocPos = ($poc - $minP) / $range; // 0 = bottom, 1 = top
        $upperCutoff = $minP + ($range * 0.55);
        $lowerCutoff = $minP + ($range * 0.45);
        $midLow = $minP + ($range * 0.28);
        $midHigh = $minP + ($range * 0.72);

        $upperVol = 0;
        $lowerVol = 0;
        $midVol = 0;
        foreach ($bins as $b) {
            if ($b['price'] >= $upperCutoff) {
                $upperVol += $b['volume'];
            }
            if ($b['price'] <= $lowerCutoff) {
                $lowerVol += $b['volume'];
            }
            if ($b['price'] >= $midLow && $b['price'] <= $midHigh) {
                $midVol += $b['volume'];
            }
        }

        $upperPct = round(($upperVol / $totalVol) * 100, 1);
        $lowerPct = round(($lowerVol / $totalVol) * 100, 1);
        $midPct = round(($midVol / $totalVol) * 100, 1);
        $vaRatio = ($vah - $val) / $range;
        $trendMoveRatio = abs($close - $sessionOpen) / $range;

        $meta = [
            'poc_pos_pct'      => round($pocPos * 100, 1),
            'upper_vol_pct'    => $upperPct,
            'lower_vol_pct'    => $lowerPct,
            'mid_vol_pct'      => $midPct,
            'va_ratio_pct'     => round($vaRatio * 100, 1),
            'trend_move_ratio' => round($trendMoveRatio, 2),
        ];

        // 1. Check Double Distribution (2 distinct HVN zones separated by LVN gap >= 20 pts)
        $doubleDist = $this->detectDoubleDistribution($bins, $avgVol);
        if ($doubleDist !== null) {
            $gapLow = $doubleDist['gap_low'];
            $gapHigh = $doubleDist['gap_high'];
            $inUpper = $close >= $gapHigh;
            $inLower = $close <= $gapLow;
            $target = $inUpper ? $doubleDist['lower_peak'] : ($inLower ? $doubleDist['upper_peak'] : ($close >= ($gapLow + $gapHigh) / 2 ? $doubleDist['upper_peak'] : $doubleDist['lower_peak']));

            return [
                'shape'           => self::SHAPE_DOUBLE,
                'shape_label'     => 'Double Distribution (2 HVNs + Gap)',
                'confidence'      => $doubleDist['confidence'],
                'bias'            => $inUpper ? 'BULLISH' : ($inLower ? 'BEARISH' : 'NEUTRAL'),
                'thin_stem_level' => null,
                'lvn_gap_low'     => $gapLow,
                'lvn_gap_high'    => $gapHigh,
                'target_level'    => $target,
                'hint_text'       => "2-Dist · Gap {$gapLow}-{$gapHigh} · Trade toward far HVN {$target}",
                'rule_text'       => "Two fat zones separated by LVN gap ({$gapLow}-{$gapHigh}). Once price enters gap with momentum, trade toward far zone ({$target}); never chop inside gap.",
                'meta'            => $meta,
            ];
        }

        // 2. Check Thin Profile (Trend Day: stretched profile, one side in full control)
        $peakToAvg = $maxVol / max(1, $avgVol);
        if ($range >= 60 && $trendMoveRatio >= 0.58 && ($peakToAvg <= 2.15 || $vaRatio >= 0.68)) {
            $isBullTrend = $close >= $sessionOpen;
            return [
                'shape'           => self::SHAPE_THIN,
                'shape_label'     => $isBullTrend ? 'Thin Profile (Bull Trend Day)' : 'Thin Profile (Bear Trend Day)',
                'confidence'      => min(94, (int) round(68 + ($trendMoveRatio * 25))),
                'bias'            => $isBullTrend ? 'BULLISH' : 'BEARISH',
                'thin_stem_level' => null,
                'lvn_gap_low'     => null,
                'lvn_gap_high'    => null,
                'target_level'    => $isBullTrend ? $maxP : $minP,
                'hint_text'       => ($isBullTrend ? 'THIN BULL' : 'THIN BEAR') . ' · Never fade! Join pullbacks only',
                'rule_text'       => 'One side is in full control. Never bet against this trend — only join on pullbacks in trend direction.',
                'meta'            => $meta,
            ];
        }

        // 3. Check P-Shape (Buyers built new home in upper head, thin stem below)
        if ($pocPos >= 0.56 && $upperPct >= 48.0 && $lowerPct <= 34.0) {
            $thinStem = (float) $val;
            $conf = min(95, (int) round(65 + (($pocPos - 0.5) * 40) + (($upperPct - $lowerPct) * 0.35)));

            // Lesson 28 Delta Profile check inside P-Shape head: Low Base (-Delta absorbed) vs High Trap (+Delta stuck)
            $absDeltas = array_map(fn ($b) => abs($b['delta'] ?? 0), $bins);
            $avgAbsDelta = max(1.0, array_sum($absDeltas) / max(1, count($absDeltas)));
            $topDelta = 0;
            $botDelta = 0;
            foreach ($bins as $b) {
                if ($b['price'] >= $vah) {
                    $topDelta += ($b['delta'] ?? 0);
                }
                if ($b['price'] >= $val && $b['price'] <= $poc) {
                    $botDelta += ($b['delta'] ?? 0);
                }
            }

            $open = (float) ($bar['open'] ?? $close);
            $high = (float) ($bar['high'] ?? $close);
            $low = (float) ($bar['low'] ?? $close);
            $upperWick = $high - max($open, $close);
            $lowerWick = min($open, $close) - $low;

            $isHighTrap = ($topDelta >= $avgAbsDelta * 1.5 && $high >= $vah && ($close < $open || $upperWick >= 5));
            $isLowBase = ($botDelta <= -$avgAbsDelta * 1.5 && $close >= $val && $low <= ($poc + 5) && ($close >= $open || $lowerWick >= 5));

            $meta['top_delta'] = $topDelta;
            $meta['bot_delta'] = $botDelta;
            $meta['p_high_trap'] = $isHighTrap;
            $meta['p_low_base'] = $isLowBase;

            $hint = "P-SHAPE · Hold > {$thinStem} · Buy pullbacks into head";
            if ($isLowBase) {
                $hint = "P-SHAPE · New Base (-Δ absorbed at {$val}) · Buy CE";
            } elseif ($isHighTrap) {
                $hint .= ' · ⚠️ +Δ stuck at high — trail CE SL';
            }

            return [
                'shape'           => self::SHAPE_P,
                'shape_label'     => 'P-Shape (Buyers Upper Head)',
                'confidence'      => max(60, $conf),
                'bias'            => 'BULLISH',
                'thin_stem_level' => $thinStem,
                'lvn_gap_low'     => null,
                'lvn_gap_high'    => null,
                'target_level'    => $vah,
                'hint_text'       => $hint,
                'rule_text'       => "Buyers built value in upper head (POC {$poc}). Buy pullbacks while above thin stem ({$thinStem}). Selling stuck at low = New Base; +Delta stuck at high = caution (trail SL).",
                'meta'            => $meta,
            ];
        }

        // 4. Check b-Shape (Sellers live in lower belly, thin stem above)
        if ($pocPos <= 0.44 && $lowerPct >= 48.0 && $upperPct <= 34.0) {
            $thinStem = (float) $vah;
            $conf = min(95, (int) round(65 + ((0.5 - $pocPos) * 40) + (($lowerPct - $upperPct) * 0.35)));
            return [
                'shape'           => self::SHAPE_B,
                'shape_label'     => 'b-Shape (Sellers Lower Belly)',
                'confidence'      => max(60, $conf),
                'bias'            => 'BEARISH',
                'thin_stem_level' => $thinStem,
                'lvn_gap_low'     => null,
                'lvn_gap_high'    => null,
                'target_level'    => $val,
                'hint_text'       => "b-SHAPE · Hold < {$thinStem} · Sell rallies into belly",
                'rule_text'       => "Sellers control lower belly (POC {$poc}). Sell rallies into belly while below thin stem ({$thinStem}). Get out if price climbs into thin upper part.",
                'meta'            => $meta,
            ];
        }

        // 5. Default / D-Shape (Balanced profile, fat in the middle)
        $conf = min(92, max(55, (int) round(55 + ($midPct * 0.45))));
        return [
            'shape'           => self::SHAPE_D,
            'shape_label'     => 'D-Shape (Balanced / Range)',
            'confidence'      => $conf,
            'bias'            => 'NEUTRAL',
            'thin_stem_level' => null,
            'lvn_gap_low'     => null,
            'lvn_gap_high'    => null,
            'target_level'    => $poc,
            'hint_text'       => "D-SHAPE · Fade VAH {$vah} / VAL {$val} → POC {$poc}",
            'rule_text'       => "Nobody is in control. Sell top edge ({$vah}) and buy bottom edge ({$val}), targeting middle POC ({$poc}). Never enter in the middle.",
            'meta'            => $meta,
        ];
    }

    /**
     * Detect Double Distribution: two HVN clusters separated by an LVN valley >= 20 pts.
     */
    protected function detectDoubleDistribution(array $bins, float $avgVol): ?array
    {
        if (count($bins) < 6) {
            return null;
        }

        $hvnIndices = [];
        foreach ($bins as $i => $b) {
            if ($b['volume'] >= $avgVol * 1.20) {
                $hvnIndices[] = $i;
            }
        }

        if (count($hvnIndices) < 2) {
            return null;
        }

        $best = null;
        for ($a = 0; $a < count($hvnIndices) - 1; $a++) {
            for ($b = $a + 1; $b < count($hvnIndices); $b++) {
                $i1 = $hvnIndices[$a];
                $i2 = $hvnIndices[$b];
                if (($i2 - $i1) < 3) {
                    continue;
                }
                $p1 = $bins[$i1]['price'];
                $p2 = $bins[$i2]['price'];
                if (($p2 - $p1) < 30) {
                    continue;
                }

                // Check valley between $i1 and $i2
                $valleyMin = PHP_FLOAT_MAX;
                $gapPrices = [];
                for ($k = $i1 + 1; $k < $i2; $k++) {
                    $v = $bins[$k]['volume'];
                    if ($v < $valleyMin) {
                        $valleyMin = $v;
                    }
                    if ($v <= $avgVol * 0.65) {
                        $gapPrices[] = $bins[$k]['price'];
                    }
                }

                if ($valleyMin <= $avgVol * 0.60 && count($gapPrices) >= 2) {
                    $score = (int) min(94, 68 + count($gapPrices) * 6);
                    if (! $best || $score > $best['confidence']) {
                        $best = [
                            'lower_peak' => $p1,
                            'upper_peak' => $p2,
                            'gap_low'    => min($gapPrices),
                            'gap_high'   => max($gapPrices),
                            'confidence' => $score,
                        ];
                    }
                }
            }
        }

        return $best;
    }

    /**
     * Evaluate whether the current bar triggers a high-probability, reason-backed alert.
     */
    protected function evaluateHighProbAlert(
        array $classified,
        array $profile,
        array $bar,
        ?array $prevBar,
        int $netDelta,
        float $vwap,
        float $sessionOpen,
        int $idx,
        int $lastAlertIdx,
        string $lastAlertDir
    ): array {
        $shape = $classified['shape'];
        $poc = $classified['target_level'];
        $open = (float) $bar['open'];
        $high = (float) $bar['high'];
        $low = (float) $bar['low'];
        $close = (float) $bar['close'];
        $prevClose = $prevBar ? (float) $prevBar['close'] : $open;

        $none = [
            'alert_triggered' => false,
            'alert_direction' => null,
            'alert_score'     => 0,
            'alert_title'     => null,
            'alert_reason'    => null,
            'sl_price'        => null,
            't1_price'        => null,
            't2_price'        => null,
            'vwap_aligned'    => false,
            'delta_aligned'   => false,
        ];

        if ($shape === self::SHAPE_FORMING || $classified['confidence'] < 60) {
            return $none;
        }

        $dir = null;
        $reason = null;
        $score = 0;
        $sl = null;
        $t1 = null;
        $t2 = null;

        $barTime = (string) ($bar['time_str'] ?? '09:15');
        $minDelta = 5000;

        // Require at least 30m Initial Balance (>= 09:45) before firing any shape alert
        if ($barTime < '09:45') {
            return $none;
        }

        if ($shape === self::SHAPE_D) {
            // D-Shape: Fade VAH or VAL toward POC; never enter in the middle or invert target
            $vah = (float) ($profile['vah'] ?? $high);
            $val = (float) ($profile['val'] ?? $low);
            $pocPrice = (float) ($profile['poc'] ?? $poc ?? $close);
            $midDist = abs($close - $pocPrice);

            $vaHalf = max(15.0, ($vah - $val) * 0.25);
            if ($midDist >= $vaHalf) {
                if ($high >= ($vah - 5) && $close < $vah && $close <= $open && $netDelta <= -$minDelta && $pocPrice <= ($close - 10)) {
                    $dir = 'BUY_PE';
                    $score = min(92, $classified['confidence'] + 8);
                    $reason = "D-Shape VAH rejection ({$vah}) with {$netDelta} delta → targeting middle POC {$pocPrice}";
                    $sl = round($high + 15, 2);
                    $t1 = round($pocPrice, 2);
                    $t2 = round(min($pocPrice - 15, $val + 10), 2);
                } elseif ($low <= ($val + 5) && $close > $val && $close >= $open && $netDelta >= $minDelta && $pocPrice >= ($close + 10)) {
                    $dir = 'BUY_CE';
                    $score = min(92, $classified['confidence'] + 8);
                    $reason = "D-Shape VAL bounce ({$val}) with +{$netDelta} delta → targeting middle POC {$pocPrice}";
                    $sl = round($low - 15, 2);
                    $t1 = round($pocPrice, 2);
                    $t2 = round(max($pocPrice + 15, $vah - 10), 2);
                }
            }
        } elseif ($shape === self::SHAPE_P) {
            // P-Shape: Buy pullbacks into upper head while above thin stem, OR Low Base (-Delta absorbed at low before 15:00)
            $thinStem = (float) $classified['thin_stem_level'];
            $upperTarget = (float) ($classified['target_level'] ?? $high);
            $isLowBase = (bool) ($classified['meta']['p_low_base'] ?? false);
            $botDelta = (int) ($classified['meta']['bot_delta'] ?? 0);

            if ($barTime <= '15:00' && $isLowBase && $botDelta <= -$minDelta) {
                $dir = 'BUY_CE';
                $score = min(96, $classified['confidence'] + 12);
                $reason = "P-Shape New Base: selling ({$botDelta} Δ) absorbed at head low above thin stem ({$thinStem})";
                $sl = round($thinStem - 15, 2);
                $t1 = round($close + 25, 2);
                $t2 = round($close + 50, 2);
            } elseif ($barTime <= '15:00' && $close >= $thinStem && $low <= ($upperTarget + 5) && $low >= ($thinStem - 5) && $close >= $open && $netDelta >= $minDelta) {
                $dir = 'BUY_CE';
                $score = min(95, $classified['confidence'] + 10);
                $reason = "P-Shape pullback holding upper head above thin stem ({$thinStem}) with +{$netDelta} delta";
                $sl = round($thinStem - 10, 2);
                $t1 = round($close + 25, 2);
                $t2 = round($close + 50, 2);
            }
        } elseif ($shape === self::SHAPE_B) {
            // b-Shape: Sell rallies into lower belly while below thin stem
            $thinStem = (float) $classified['thin_stem_level'];
            $lowerTarget = (float) ($classified['target_level'] ?? $low);
            if ($close <= $thinStem && $high >= ($lowerTarget - 5) && $high <= ($thinStem + 5) && $close <= $open && $netDelta <= -$minDelta) {
                $dir = 'BUY_PE';
                $score = min(95, $classified['confidence'] + 10);
                $reason = "b-Shape rally rejected in lower belly below thin stem ({$thinStem}) with {$netDelta} delta";
                $sl = round($thinStem + 10, 2);
                $t1 = round($close - 25, 2);
                $t2 = round($close - 50, 2);
            }
        } elseif ($shape === self::SHAPE_DOUBLE) {
            // Double Distribution: Trade gap traversal toward far HVN
            $gapLow = (float) $classified['lvn_gap_low'];
            $gapHigh = (float) $classified['lvn_gap_high'];
            $target = (float) $classified['target_level'];

            if ($prevClose >= ($gapHigh - 5) && $close < $gapHigh && $close > $gapLow && $close < $open && $netDelta <= -$minDelta) {
                $dir = 'BUY_PE';
                $score = min(93, $classified['confidence'] + 8);
                $reason = "Double Dist breakdown into LVN gap ({$gapLow}-{$gapHigh}) with {$netDelta} delta → targeting far lower HVN {$target}";
                $sl = round($gapHigh + 12, 2);
                $t1 = round(($gapLow + $gapHigh) / 2, 2);
                $t2 = round($target, 2);
            } elseif ($prevClose <= ($gapLow + 5) && $close > $gapLow && $close < $gapHigh && $close > $open && $netDelta >= $minDelta) {
                $dir = 'BUY_CE';
                $score = min(93, $classified['confidence'] + 8);
                $reason = "Double Dist breakout into LVN gap ({$gapLow}-{$gapHigh}) with +{$netDelta} delta → targeting far upper HVN {$target}";
                $sl = round($gapLow - 12, 2);
                $t1 = round(($gapLow + $gapHigh) / 2, 2);
                $t2 = round($target, 2);
            }
        } elseif ($shape === self::SHAPE_THIN) {
            // Thin Profile: Never fade; join pullbacks in trend direction
            $isBull = $close >= $sessionOpen;
            if ($isBull && $prevBar && $low <= ($prevBar['high'] - 5) && $close > $open && $netDelta >= $minDelta && $close >= $vwap) {
                $dir = 'BUY_CE';
                $score = min(94, $classified['confidence'] + 8);
                $reason = "Thin Bull Trend pullback continuation above VWAP ({$vwap}) with +{$netDelta} delta";
                $sl = round($low - 15, 2);
                $t1 = round($close + 25, 2);
                $t2 = round($close + 50, 2);
            } elseif (! $isBull && $prevBar && $high >= ($prevBar['low'] + 5) && $close < $open && $netDelta <= -$minDelta && $close <= $vwap) {
                $dir = 'BUY_PE';
                $score = min(94, $classified['confidence'] + 8);
                $reason = "Thin Bear Trend rally continuation below VWAP ({$vwap}) with {$netDelta} delta";
                $sl = round($high + 15, 2);
                $t1 = round($close - 25, 2);
                $t2 = round($close - 50, 2);
            }
        }

        if ($dir === null) {
            return $none;
        }

        // Cooldown: prevent repeating same direction within 4 bars (20 mins)
        if ($dir === $lastAlertDir && ($idx - $lastAlertIdx) < 4) {
            return $none;
        }

        $vwapAligned = ($dir === 'BUY_CE') ? ($close >= $vwap) : ($close <= $vwap);
        $deltaAligned = ($dir === 'BUY_CE') ? ($netDelta > 0) : ($netDelta < 0);

        // Block counter-VWAP shape alerts (prevents counter-trend VAH fades from firing against strong momentum)
        if (! $vwapAligned) {
            return $none;
        }

        $score = min(98, $score + 3);

        return [
            'alert_triggered' => true,
            'alert_direction' => $dir,
            'alert_score'     => $score,
            'alert_title'     => "[{$shape}] {$dir} ({$score}%)",
            'alert_reason'    => $reason,
            'sl_price'        => $sl,
            't1_price'        => $t1,
            't2_price'        => $t2,
            'vwap_aligned'    => $vwapAligned,
            'delta_aligned'   => $deltaAligned,
        ];
    }

    protected function compactBins(array $bins): array
    {
        if (empty($bins)) {
            return [];
        }
        $maxVol = max(1, max(array_column($bins, 'volume')));
        // Downsample if > 24 bins so JSON stays tiny
        $step = max(1, (int) ceil(count($bins) / 24));
        $out = [];
        for ($i = 0; $i < count($bins); $i += $step) {
            $b = $bins[$i];
            $out[] = [
                'p'   => $b['price'],
                'v'   => $b['volume'],
                'pct' => (int) round(($b['volume'] / $maxVol) * 100),
                'd'   => $b['delta'] ?? 0,
            ];
        }
        return $out;
    }

    protected function computeGradeAndOption(VolumeProfileShapeSnapshot $r): array
    {
        $vwapAligned = (bool) ($r->meta_json['vwap_aligned'] ?? false);
        $shape = (string) $r->shape;
        $isMorning = ($r->bar_time >= '09:30' && $r->bar_time <= '11:30');

        if (! $r->alert_triggered) {
            return ['grade' => null, 'option_strike' => null, 'option_type' => null, 'option_label' => null];
        }

        if ($vwapAligned && ($shape === self::SHAPE_P || ($isMorning && in_array($shape, [self::SHAPE_B, self::SHAPE_THIN], true)))) {
            $grade = 'A+';
        } elseif ($vwapAligned && in_array($shape, [self::SHAPE_B, self::SHAPE_THIN], true)) {
            $grade = 'A';
        } else {
            $grade = 'B';
        }

        $atmStrike = (int) (round(((float) $r->close) / 50) * 50);
        $optType = $r->alert_direction === 'BUY_CE' ? 'CE' : 'PE';

        return [
            'grade'         => $grade,
            'option_strike' => $atmStrike,
            'option_type'   => $optType,
            'option_label'  => "{$atmStrike} {$optType}",
        ];
    }

    protected function formatSnapshotRow(VolumeProfileShapeSnapshot $r): array
    {
        $extra = $this->computeGradeAndOption($r);

        return [
            'bar_time'        => $r->bar_time,
            'close'           => $r->close,
            'net_delta'       => $r->net_delta,
            'cvd'             => $r->cvd,
            'vwap'            => $r->vwap,
            'shape'           => $r->shape,
            'shape_label'     => $r->shape_label,
            'confidence'      => $r->confidence,
            'bias'            => $r->bias,
            'poc'             => $r->poc,
            'vah'             => $r->vah,
            'val'             => $r->val,
            'thin_stem_level' => $r->thin_stem_level,
            'lvn_gap_low'     => $r->lvn_gap_low,
            'lvn_gap_high'    => $r->lvn_gap_high,
            'target_level'    => $r->target_level,
            'hint_text'       => $r->hint_text,
            'rule_text'       => $r->rule_text,
            'alert_triggered' => $r->alert_triggered,
            'alert_direction' => $r->alert_direction,
            'alert_score'     => $r->alert_score,
            'alert_title'     => $r->alert_title,
            'alert_reason'    => $r->alert_reason,
            'grade'           => $extra['grade'],
            'option_strike'   => $extra['option_strike'],
            'option_type'     => $extra['option_type'],
            'option_label'    => $extra['option_label'],
            'sl_price'        => $r->sl_price,
            't1_price'        => $r->t1_price,
            't2_price'        => $r->t2_price,
            'bins'            => $r->bins_summary_json ?? [],
            'meta'            => $r->meta_json ?? [],
        ];
    }

    protected function formatAlertRow(VolumeProfileShapeSnapshot $r, ?Collection $dayRows = null): array
    {
        $extra = $this->computeGradeAndOption($r);
        $outcome = 'OPEN';
        $outcomePts = 0.0;
        $exitTime = null;

        if ($dayRows && $dayRows->isNotEmpty()) {
            $entry = (float) $r->close;
            $sl = (float) $r->sl_price;
            $t1 = (float) $r->t1_price;
            $isCe = ($r->alert_direction === 'BUY_CE');
            $subsequent = $dayRows->filter(fn ($row) => $row->bar_time > $r->bar_time);

            if ($subsequent->isNotEmpty()) {
                $exitPrice = (float) $subsequent->last()->close;
                foreach ($subsequent as $bar) {
                    if ($isCe) {
                        if ($sl > 0 && (float) $bar->low <= $sl) { $outcome = 'SL_HIT'; $exitPrice = $sl; $exitTime = $bar->bar_time; break; }
                        if ($t1 > 0 && (float) $bar->high >= $t1) { $outcome = 'T1_HIT'; $exitPrice = $t1; $exitTime = $bar->bar_time; break; }
                    } else {
                        if ($sl > 0 && (float) $bar->high >= $sl) { $outcome = 'SL_HIT'; $exitPrice = $sl; $exitTime = $bar->bar_time; break; }
                        if ($t1 > 0 && (float) $bar->low <= $t1) { $outcome = 'T1_HIT'; $exitPrice = $t1; $exitTime = $bar->bar_time; break; }
                    }
                }
                $outcomePts = round($isCe ? ($exitPrice - $entry) : ($entry - $exitPrice), 2);
                if ($outcome === 'OPEN') {
                    $outcome = $outcomePts >= 0 ? 'IN_PROFIT' : 'IN_LOSS';
                }
            }
        }

        return [
            'bar_time'        => $r->bar_time,
            'shape'           => $r->shape,
            'shape_label'     => $r->shape_label,
            'direction'       => $r->alert_direction,
            'grade'           => $extra['grade'],
            'option_strike'   => $extra['option_strike'],
            'option_type'     => $extra['option_type'],
            'option_label'    => $extra['option_label'],
            'score'           => $r->alert_score,
            'title'           => $r->alert_title,
            'reason'          => $r->alert_reason,
            'price'           => $r->close,
            'sl_price'        => $r->sl_price,
            't1_price'        => $r->t1_price,
            't2_price'        => $r->t2_price,
            'outcome'         => $outcome,
            'outcome_pts'     => $outcomePts,
            'exit_time'       => $exitTime,
            'net_delta'       => $r->net_delta,
            'vwap'            => $r->vwap,
            'vwap_aligned'    => $r->meta_json['vwap_aligned'] ?? false,
            'delta_aligned'   => $r->meta_json['delta_aligned'] ?? false,
        ];
    }
}
