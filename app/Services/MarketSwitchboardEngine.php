<?php

namespace App\Services;

use App\Models\MarketSwitchEvent;
use App\Models\MarketSwitchState;
use App\Models\UnifiedAlertLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MarketSwitchboardEngine
{
    public const ZONE_TOLERANCE_PTS = 15.0;
    public const TOP_N_PER_ZONE_CATEGORY = 3;
    public const OBSERVE_UNTIL_HM = '09:40';

    private const ZONED_CATEGORIES = ['ABSORPTION', 'EXHAUSTION', 'POC_TANK'];

    /**
     * Evaluate (and optionally persist) the full stateful switchboard for a trade date.
     * Uses 5m bars for signal activation/stacking and 1m spot candles for invalidation & retrace checks.
     */
    public function evaluate(
        string $tradeDate,
        string $symbol = 'NIFTY',
        ?string $asOfTime = null,
        bool $persist = false,
        float $zoneTol = self::ZONE_TOLERANCE_PTS,
        bool $includeTimeline = false
    ): array {
        $symbol = strtoupper($symbol ?: 'NIFTY');
        $date = Carbon::parse($tradeDate, 'Asia/Kolkata')->toDateString();

        // Load all inputs in one read-only batch
        $spot1m = $this->loadSpot1m($date, $symbol, $asOfTime);
        $flow5m = $this->loadFlow5m($date, $symbol, $asOfTime);
        $of5m = $this->loadOrderFlow5m($date, $symbol, $asOfTime);
        $vp5m = $this->loadVolumeProfile5m($date, $symbol, $asOfTime);
        $oi5m = $this->loadOi5m($date, $symbol, $asOfTime);
        $story5m = $this->loadStory5m($date, $symbol, $asOfTime);
        $alerts = $this->loadRelevantAlerts($date, $symbol, $asOfTime);

        if ($zoneTol === self::ZONE_TOLERANCE_PTS && $symbol === 'BANKNIFTY') {
            $zoneTol = 35.0;
        }
        $scale = $symbol === 'BANKNIFTY' ? 2.3 : 1.0;

        // Build unified sorted 5m bar timeline
        $timeline = array_unique(array_merge(
            array_keys($flow5m),
            array_keys($of5m),
            array_keys($vp5m),
            array_keys($oi5m),
            array_keys($story5m),
            array_keys($alerts)
        ));
        sort($timeline);

        if (empty($timeline)) {
            return $this->emptyResult($date, $symbol, $asOfTime);
        }

        // In-memory state machine
        $states = []; // switch_key => state array
        $events = []; // sequential timeline events
        $seqCounter = 0;

        $spotTimes = array_keys($spot1m);
        sort($spotTimes);

        // Running session-so-far delta history for Top-10 Delta ranking when future_5m_flow_candles is empty
        $posDeltasSeen = [];
        $negDeltasSeen = [];
        $timelineSnapshots = [];

        foreach ($timeline as $hm) {
            if ($hm < '09:15' || $hm > '15:35') {
                continue;
            }
            if ($asOfTime && $hm > $asOfTime) {
                break;
            }

            $f = $flow5m[$hm] ?? null;
            $o = $of5m[$hm] ?? null;
            $v = $vp5m[$hm] ?? null;
            $oi = $oi5m[$hm] ?? null;
            $st = $story5m[$hm] ?? null;
            $barAlerts = $alerts[$hm] ?? [];

            // Determine current 5m bar OHLC anchor (prefer 1m spot slice, fallback to flow/story/vp)
            $barPrice = $this->resolveBarPrice($hm, $spot1m, $f, $o, $v, $st);
            $barHigh = $barPrice['high'];
            $barLow = $barPrice['low'];
            $barClose = $barPrice['close'];
            $barVol = (float) ($f->total_qty ?? $o->total_qty ?? $v->volume ?? 0);
            $barDelta = (float) ($f->net_delta ?? $o->net_delta ?? $v->net_delta ?? 0);

            // Build Futures 5m OHLC snapshot when available (prevents comparing Futures POC/zones against Spot candles!)
            $futClose = (float) ($v->close ?? $f->close ?? $o->close_price ?? 0);
            $futHigh  = (float) ($v->high ?? $f->high ?? $o->high_price ?? $futClose);
            $futLow   = (float) ($v->low ?? $f->low ?? $o->low_price ?? $futClose);
            $futBar   = $futClose > 0 ? ['h' => $futHigh, 'l' => $futLow, 'c' => $futClose] : null;

            // 1) Update existing active zoned switches (Spot zones vs Spot 1m; Futures zones vs Futures 5m!)
            $this->checkPriceInvalidations($states, $events, $spot1m, $spotTimes, $hm, $barClose, $futBar, $zoneTol, $scale);

            // 2) ABSORPTION switch (from order_flow_5m_candles + unified_alert_logs)
            $bullAbs = (int) ($o->bull_abs_count ?? 0);
            $bearAbs = (int) ($o->bear_abs_count ?? 0);
            if ($bullAbs > 0) {
                $this->upsertZonedSwitch($states, $events, $seqCounter, 'ABSORPTION', 'BULL', $hm, $barClose, $barHigh, $barLow, $barVol, $zoneTol, 'OF_5M', "Bull Absorption ×{$bullAbs}");
            }
            if ($bearAbs > 0) {
                $this->upsertZonedSwitch($states, $events, $seqCounter, 'ABSORPTION', 'BEAR', $hm, $barClose, $barHigh, $barLow, $barVol, $zoneTol, 'OF_5M', "Bear Absorption ×{$bearAbs}");
            }

            foreach ($barAlerts as $al) {
                $txt = strtoupper($al['alert_type'] . ' ' . $al['title'] . ' ' . $al['badge']);
                $dir = $al['direction'] === 'BULLISH' ? 'BULL' : ($al['direction'] === 'BEARISH' ? 'BEAR' : null);
                $px = $al['price'] ?? $barClose;
                if (!$dir || !$px) {
                    continue;
                }
                if (str_contains($txt, 'ABSORPTION')) {
                    $this->upsertZonedSwitch($states, $events, $seqCounter, 'ABSORPTION', $dir, $hm, $px, max($barHigh, $px), min($barLow, $px), $barVol, $zoneTol, $al['source'], $al['title']);
                } elseif (str_contains($txt, 'EXHAUSTION') || str_contains($txt, 'TRAP') || str_contains($txt, 'PANIC')) {
                    $exLabel = $al['title'];
                    if (str_contains($txt, 'TRAP') && !str_contains($txt, 'TRAPPED')) {
                        $exLabel = ($dir === 'BULL' ? 'Sellers Trapped (Bull)' : 'Buyers Trapped (Bear)') . ' · ' . $al['title'];
                    }
                    $this->upsertZonedSwitch($states, $events, $seqCounter, 'EXHAUSTION', $dir, $hm, $px, max($barHigh, $px), min($barLow, $px), $barVol, $zoneTol, $al['source'], $exLabel);
                } elseif (str_contains($txt, 'DUAL_CYCLE') || str_contains($txt, 'MACRO_S_PLUS') || str_contains($txt, 'RALLY_IGNITION') || str_contains($txt, 'BREAKDOWN')) {
                    $this->upsertSingletonSwitch($states, $events, 'DUAL_SURGE', 'DUAL_SURGE', $dir, $hm, $px, 75, $al['source'], $al['title']);
                }
            }

            // 3) EXHAUSTION from order_flow_5m_candles tags
            $ofTag = strtoupper((string) (($o->event_tag ?? '') . ' ' . ($o->event_short ?? '')));
            if ($ofTag && (str_contains($ofTag, 'EXHAUST') || str_contains($ofTag, 'CLIMAX') || str_contains($ofTag, 'TRAP'))) {
                $eDir = $barDelta >= 0 ? 'BEAR' : 'BULL'; // Buying exhaustion hints bear reversal; selling exhaustion hints bull
                if (str_contains($ofTag, 'BULL')) $eDir = 'BULL';
                if (str_contains($ofTag, 'BEAR')) $eDir = 'BEAR';
                $this->upsertZonedSwitch($states, $events, $seqCounter, 'EXHAUSTION', $eDir, $hm, $barClose, $barHigh, $barLow, $barVol, $zoneTol, 'OF_5M', trim($o->event_short ?: 'Exhaustion'));
            }

            // 4) POC_TANK (clustering high-volume / POC zones — Futures price space when sourced from VP_5M!)
            $pocPrice = (float) ($v->poc ?? $st->poc ?? 0);
            if ($pocPrice > 0) {
                $pocDir = $barDelta >= 0 ? 'BULL' : 'BEAR';
                if ($v && !empty($v->bias)) {
                    $vb = strtoupper((string) $v->bias);
                    if (str_contains($vb, 'BULL')) $pocDir = 'BULL';
                    elseif (str_contains($vb, 'BEAR')) $pocDir = 'BEAR';
                }
                // Detect if POC is in Futures price space (>40 pts away from Spot close)
                $isFuturesPoc = $futBar !== null && ($barClose <= 0 || abs($pocPrice - $barClose) > 40.0);
                $pocH = $isFuturesPoc ? max($futBar['h'], $pocPrice) : max($barHigh, $pocPrice);
                $pocL = $isFuturesPoc ? min($futBar['l'], $pocPrice) : min($barLow, $pocPrice);
                $pocSpace = $isFuturesPoc ? 'FUTURES' : 'SPOT';
                $this->upsertZonedSwitch($states, $events, $seqCounter, 'POC_TANK', $pocDir, $hm, $pocPrice, $pocH, $pocL, $barVol, $zoneTol, 'VP_5M', ($pocDir === 'BULL' ? 'Support' : 'Resist') . ' POC Tank', $pocSpace);
            }

            // 5) VWAP switch (flips only with opposing close + confirming volume/delta)
            $vwap = (float) ($v->vwap ?? $st->vwap ?? 0);
            if ($vwap > 0 && $barClose > 0) {
                $vDir = $barClose >= $vwap ? 'BULL' : 'BEAR';
                $currentVwap = $states['VWAP'] ?? null;
                $canFlip = ($currentVwap === null || $currentVwap['status'] !== 'ACTIVE')
                    || $currentVwap['direction'] === $vDir
                    || (($vDir === 'BULL' && $barDelta > 0) || ($vDir === 'BEAR' && $barDelta < 0));
                if ($canFlip) {
                    $strength = ($vDir === 'BULL' && $barDelta > 0) || ($vDir === 'BEAR' && $barDelta < 0) ? 72 : 55;
                    $this->upsertSingletonSwitch(
                        $states,
                        $events,
                        'VWAP',
                        'VWAP',
                        $vDir,
                        $hm,
                        $vwap,
                        $strength,
                        'VWAP',
                        $vDir === 'BULL' ? 'Trading Above VWAP' : 'Trading Below VWAP',
                        ['vwap' => round($vwap, 2), 'spot' => round($barClose, 2), 'delta' => round($barDelta, 0)],
                        'VWAP_CROSS_DELTA'
                    );
                }
            }

            // 6) OI_SKEW Cumulative Net Diff crossover switch (use oisq_total_pct so 5m unwinding blips don't falsely flip)
            $oiSkew = null;
            $oiDiff5m = $oi && $oi->oisq_diff_pct !== null ? (float) $oi->oisq_diff_pct : null;
            $netDiffL = ($oi && $oi->pe_oi !== null && $oi->ce_oi !== null)
                ? round(((float) $oi->pe_oi - (float) $oi->ce_oi) / 100000.0, 1)
                : null;
            if ($oi && $oi->oisq_total_pct !== null) {
                $oiSkew = (float) $oi->oisq_total_pct;
            } elseif ($oi && $oi->oisq_diff_pct !== null) {
                $oiSkew = (float) $oi->oisq_diff_pct;
            } elseif ($f && $f->oi_diff_pct !== null) {
                $oiSkew = (float) $f->oi_diff_pct;
            }
            if ($oiSkew !== null && abs($oiSkew) >= 2.0) {
                $oiDir = $oiSkew > 0 ? 'BULL' : 'BEAR';
                $strength = (int) min(95, max(45, 45 + abs($oiSkew) * 1.4));
                $this->upsertSingletonSwitch(
                    $states,
                    $events,
                    'OI_SKEW',
                    'OI_SKEW',
                    $oiDir,
                    $hm,
                    $barClose,
                    $strength,
                    'OI_5M',
                    sprintf('OI Net Skew %s (%.1f%%)', $oiDir === 'BULL' ? 'POS' : 'NEG', $oiSkew),
                    [
                        'oisq_total_pct' => round($oiSkew, 2),
                        'oisq_diff_pct'  => $oiDiff5m !== null ? round($oiDiff5m, 2) : null,
                        'net_diff_l'     => $netDiffL,
                    ],
                    'OI_SKEW_FLIP'
                );
            }

            // 7) TOP-10 Delta switch (future_5m_flow_candles OR computed live from order_flow_5m_candles.net_delta)
            $posRank = ($f && $f->pos_delta_rank !== null) ? (int) $f->pos_delta_rank : null;
            $negRank = ($f && $f->neg_delta_rank !== null) ? (int) $f->neg_delta_rank : null;
            $deltaSource = 'FLOW_5M';

            if ($posRank === null && $negRank === null && $o && $o->net_delta !== null) {
                $deltaSource = 'OF_5M';
                $ofDelta = (float) $o->net_delta;
                if ($ofDelta > 0) {
                    $posDeltasSeen[] = $ofDelta;
                    rsort($posDeltasSeen);
                    $posDeltasSeen = array_slice($posDeltasSeen, 0, 10);
                    $idxPos = array_search($ofDelta, $posDeltasSeen, true);
                    if ($idxPos !== false) {
                        $posRank = $idxPos + 1;
                    }
                } elseif ($ofDelta < 0) {
                    $absNeg = abs($ofDelta);
                    $negDeltasSeen[] = $absNeg;
                    rsort($negDeltasSeen);
                    $negDeltasSeen = array_slice($negDeltasSeen, 0, 10);
                    $idxNeg = array_search($absNeg, $negDeltasSeen, true);
                    if ($idxNeg !== false) {
                        $negRank = $idxNeg + 1;
                    }
                }
            }

            if ($posRank !== null && $posRank >= 1 && $posRank <= 10 && $barDelta > 0) {
                $strength = (int) min(95, 55 + (11 - $posRank) * 4);
                $this->upsertSingletonSwitch($states, $events, 'DELTA_TOP10', 'DELTA_TOP10', 'BULL', $hm, $barClose, $strength, $deltaSource, "Top-10 +Delta (Rank #{$posRank})", ['rank' => $posRank, 'delta' => round($barDelta, 0)], 'OPPOSITE_TOP10_DELTA');
            } elseif ($negRank !== null && $negRank >= 1 && $negRank <= 10 && $barDelta < 0) {
                $strength = (int) min(95, 55 + (11 - $negRank) * 4);
                $this->upsertSingletonSwitch($states, $events, 'DELTA_TOP10', 'DELTA_TOP10', 'BEAR', $hm, $barClose, $strength, $deltaSource, "Top-10 -Delta (Rank #{$negRank})", ['rank' => $negRank, 'delta' => round($barDelta, 0)], 'OPPOSITE_TOP10_DELTA');
            }

            // 8) NIFTY 50 STOCKS WEIGHT >= 80% (sticky last-triggered direction; fallback to market_story_5m_snapshots factor #21)
            $stkUp = $f ? (float) ($f->stk_up_wt ?? 0) : 0.0;
            $stkDn = $f ? (float) ($f->stk_down_wt ?? 0) : 0.0;
            $stkSource = 'NIFTY50_WT';
            if ($stkUp == 0.0 && $stkDn == 0.0 && $st) {
                $parsedStk = $this->extractStoryFactorPct($st, 21);
                if ($parsedStk !== null) {
                    $stkUp = $parsedStk;
                    $stkDn = max(0.0, round(100.0 - $parsedStk, 1));
                    $stkSource = 'STORY_5M';
                }
            }
            if ($stkUp >= 80.0) {
                $this->upsertSingletonSwitch($states, $events, 'STOCK_WEIGHT_80', 'STOCK_WEIGHT_80', 'BULL', $hm, $barClose, (int) min(100, $stkUp), $stkSource, sprintf('Nifty50 Weight UP %.1f%%', $stkUp), ['stk_up_wt' => $stkUp, 'stk_down_wt' => $stkDn], 'STOCK_WEIGHT_FLIP');
            } elseif ($stkDn >= 80.0) {
                $this->upsertSingletonSwitch($states, $events, 'STOCK_WEIGHT_80', 'STOCK_WEIGHT_80', 'BEAR', $hm, $barClose, (int) min(100, $stkDn), $stkSource, sprintf('Nifty50 Weight DN %.1f%%', $stkDn), ['stk_up_wt' => $stkUp, 'stk_down_wt' => $stkDn], 'STOCK_WEIGHT_FLIP');
            }

            // 9) OPTION FLOW > 70 (sticky last-triggered direction; fallback to market_story_5m_snapshots factor #22)
            $optUp = $f ? (float) ($f->opt_up_wt ?? 0) : 0.0;
            $optDn = $f ? (float) ($f->opt_down_wt ?? 0) : 0.0;
            $optSource = 'OPT_FLOW';
            if ($optUp == 0.0 && $optDn == 0.0 && $st) {
                $parsedOpt = $this->extractStoryFactorPct($st, 22);
                if ($parsedOpt !== null) {
                    $optUp = $parsedOpt;
                    $optDn = max(0.0, round(100.0 - $parsedOpt, 1));
                    $optSource = 'STORY_5M';
                }
            }
            if ($optUp > 70.0) {
                $this->upsertSingletonSwitch($states, $events, 'OPT_FLOW_70', 'OPT_FLOW_70', 'BULL', $hm, $barClose, (int) min(98, $optUp), $optSource, sprintf('Option Flow UP %.1f%%', $optUp), ['opt_up_wt' => $optUp, 'opt_down_wt' => $optDn], 'OPT_FLOW_FLIP');
            } elseif ($optDn > 70.0) {
                $this->upsertSingletonSwitch($states, $events, 'OPT_FLOW_70', 'OPT_FLOW_70', 'BEAR', $hm, $barClose, (int) min(98, $optDn), $optSource, sprintf('Option Flow DN %.1f%%', $optDn), ['opt_up_wt' => $optUp, 'opt_down_wt' => $optDn], 'OPT_FLOW_FLIP');
            }

            // 10) Bull / Bear Volume Expansion (future_5m_flow_candles OR order_flow_5m_candles event_tag)
            $expTriggered = false;
            if ($f) {
                $isHighVol = (bool) ($f->is_high_vol ?? false) || ((int) ($f->vol_rank ?? 99) <= 5);
                if ($isHighVol && abs((float) ($f->body_size ?? 0)) >= 12.0) {
                    $exDir = ((int) ($f->is_price_up ?? 0) === 1 || $barClose >= (float) $f->open) ? 'BULL' : 'BEAR';
                    $this->upsertSingletonSwitch($states, $events, 'EXPANSION', 'EXPANSION', $exDir, $hm, $barClose, 78, 'FLOW_5M', $exDir === 'BULL' ? 'Bull Volume Expansion' : 'Bear Volume Expansion', ['body' => round((float) $f->body_size, 1), 'vol_rank' => (int) ($f->vol_rank ?? 0)], 'OPPOSITE_EXPANSION');
                    $expTriggered = true;
                }
            }
            if (!$expTriggered && $o) {
                $evtTagUp = strtoupper((string) (($o->event_tag ?? '') . ' ' . ($o->event_short ?? '')));
                if (str_contains($evtTagUp, 'EXPANSION') || str_contains($evtTagUp, 'MOMENTUM') || str_contains($evtTagUp, 'BREAKOUT')) {
                    $exDir = str_contains($evtTagUp, 'BUY') || str_contains($evtTagUp, 'BULL')
                        ? 'BULL'
                        : (str_contains($evtTagUp, 'SELL') || str_contains($evtTagUp, 'BEAR') ? 'BEAR' : ($barDelta >= 0 ? 'BULL' : 'BEAR'));
                    $expLabel = $exDir === 'BULL' ? 'Bull Momentum Expansion' : 'Bear Momentum Expansion';
                    $this->upsertSingletonSwitch($states, $events, 'EXPANSION', 'EXPANSION', $exDir, $hm, $barClose, 76, 'OF_5M', $expLabel, ['delta' => round($barDelta, 0), 'tag' => trim((string) ($o->event_short ?? ''))], 'OPPOSITE_EXPANSION');
                }
            }

            // 11) Enforce Top-3 Active Zone cap per zoned category (auto-retire weaker ones)
            $this->enforceTop3Zones($states, $events, $hm, $barClose);

            // Optional single-pass 5m timeline snapshot for /labs/switchboard-timeline
            if ($includeTimeline && $hm <= '15:30') {
                $snap = $this->buildSummary($date, $symbol, $hm, $barClose > 0 ? $barClose : null, $states, []);
                $timelineSnapshots[] = [
                    'time'            => $hm,
                    'spot'            => $barClose > 0 ? round($barClose, 2) : null,
                    'net_score'       => $snap['net_score'],
                    'bull_score'      => $snap['bull_score'],
                    'bear_score'      => $snap['bear_score'],
                    'bull_active'     => $snap['bull_active'],
                    'bear_active'     => $snap['bear_active'],
                    'alignment'       => $snap['alignment'],
                    'alignment_label' => $snap['alignment_label'],
                    'narrative'       => $snap['narrative'],
                ];
            }
        }

        $lastHm = end($timeline) ?: null;
        $latestSpot = !empty($spotTimes) ? (float) $spot1m[end($spotTimes)]['c'] : null;

        // Build summary queues & composite narrative
        $summary = $this->buildSummary($date, $symbol, $lastHm, $latestSpot, $states, $events);
        if ($includeTimeline) {
            $summary['timeline'] = $timelineSnapshots;
        }

        if ($persist) {
            $this->persistState($date, $symbol, $states, $events);
        }

        return $summary;
    }

    private function upsertZonedSwitch(
        array &$states,
        array &$events,
        int &$seq,
        string $category,
        string $direction,
        string $hm,
        float $price,
        float $high,
        float $low,
        float $volume,
        float $zoneTol,
        string $sourceHint,
        string $label,
        string $priceSpace = 'SPOT'
    ): void {
        // Look for an active/stacked/weakening switch of same category+direction within ±zoneTol
        $matchKey = null;
        foreach ($states as $key => $s) {
            if ($s['category'] !== $category || $s['direction'] !== $direction) {
                continue;
            }
            if ($s['status'] === 'DEACTIVATED') {
                continue;
            }
            $mid = ($s['zone_low'] + $s['zone_high']) / 2;
            if (abs($price - $mid) <= $zoneTol) {
                $matchKey = $key;
                break;
            }
        }

        if ($matchKey !== null) {
            $s = &$states[$matchKey];
            // For POC_TANK, only count a new stack visit if price previously left the zone (avoid inflating dwell bars to ×29)
            $isDwell = ($category === 'POC_TANK') && empty($s['meta_json']['left_zone']);
            $s['zone_low'] = round(min($s['zone_low'], $price), 2);
            $s['zone_high'] = round(max($s['zone_high'], $price), 2);
            $s['anchor_high'] = round(max($s['anchor_high'], $high), 2);
            $s['anchor_low'] = round(min($s['anchor_low'], $low), 2);
            $s['peak_volume'] = max($s['peak_volume'], $volume);
            $vols = $s['meta_json']['vols'] ?? [];
            $vols[] = round($volume, 0);
            rsort($vols);
            $top3 = array_slice($vols, 0, 3);
            $s['top3_volume_sum'] = array_sum($top3);
            $s['meta_json']['vols'] = array_slice($vols, 0, 8);
            $s['last_reinforced_at'] = $hm;

            if ($isDwell) {
                $s['meta_json']['dwell_bars'] = (int) ($s['meta_json']['dwell_bars'] ?? 1) + 1;
                $s['meta_json']['left_zone'] = false;
                $dwellBonus = min(10, (int) floor($s['meta_json']['dwell_bars'] / 4) * 2);
                $s['strength_score'] = (int) min(92, 46 + $s['stack_count'] * 12 + $dwellBonus);
                return;
            }

            $s['stack_count']++;
            $s['meta_json']['left_zone'] = false;
            $hits = $s['meta_json']['hits'] ?? [];
            $hits[] = [
                't'   => $hm,
                'px'  => round($price, 1),
                'src' => $sourceHint,
                'lbl' => mb_substr($label, 0, 40),
            ];
            $s['meta_json']['hits'] = array_slice($hits, -12);
            $s['status'] = $s['stack_count'] >= 2 ? 'STACKED' : 'ACTIVE';
            $s['is_major'] = $s['stack_count'] >= 2;
            $maxStr = $category === 'POC_TANK' ? 92 : 100;
            $s['strength_score'] = (int) min($maxStr, 48 + $s['stack_count'] * 13 + ($s['peak_volume'] > 0 ? 8 : 0));
            $events[] = [
                'switch_key' => $matchKey,
                'category' => $category,
                'direction' => $direction,
                'event_type' => 'REINFORCED',
                'event_time' => $hm,
                'price' => round($price, 2),
                'strength_score' => $s['strength_score'],
                'reason' => "Stacked ×{$s['stack_count']} in zone {$s['zone_low']}–{$s['zone_high']}",
            ];
            return;
        }

        $seq++;
        $key = sprintf('%s_%s_%d', $category, $direction, $seq);
        $baseScore = $category === 'ABSORPTION' ? 62 : ($category === 'EXHAUSTION' ? 56 : 52);
        $states[$key] = [
            'switch_key' => $key,
            'category' => $category,
            'label' => mb_substr($label, 0, 120),
            'direction' => $direction,
            'status' => 'ACTIVE',
            'is_major' => false,
            'zone_low' => round($price, 2),
            'zone_high' => round($price, 2),
            'anchor_price' => round($price, 2),
            'anchor_high' => round($high, 2),
            'anchor_low' => round($low, 2),
            'stack_count' => 1,
            'peak_volume' => round($volume, 0),
            'top3_volume_sum' => round($volume, 0),
            'retrace_pct' => 0.0,
            'strength_score' => $baseScore,
            'activated_at' => $hm,
            'last_reinforced_at' => $hm,
            'deactivated_at' => null,
            'exit_reason' => null,
            'source_hint' => $sourceHint,
            'meta_json' => [
                'vols' => [round($volume, 0)],
                'dwell_bars' => 1,
                'left_zone' => false,
                'max_retrace_pct' => 0.0,
                'price_space' => $priceSpace,
                'hits' => [[
                    't'   => $hm,
                    'px'  => round($price, 1),
                    'src' => $sourceHint,
                    'lbl' => mb_substr($label, 0, 40),
                ]],
            ],
        ];
        $events[] = [
            'switch_key' => $key,
            'category' => $category,
            'direction' => $direction,
            'event_type' => 'ACTIVATED',
            'event_time' => $hm,
            'price' => round($price, 2),
            'strength_score' => $baseScore,
            'reason' => mb_substr($label, 0, 160),
        ];
    }

    private function upsertSingletonSwitch(
        array &$states,
        array &$events,
        string $key,
        string $category,
        string $direction,
        string $hm,
        float $price,
        int $strength,
        string $sourceHint,
        string $label,
        array $meta = [],
        string $flipReason = 'OPPOSITE_FLIP'
    ): void {
        $existing = $states[$key] ?? null;

        if ($existing && $existing['status'] !== 'DEACTIVATED' && $existing['direction'] === $direction) {
            $states[$key]['last_reinforced_at'] = $hm;
            $states[$key]['strength_score'] = max($existing['strength_score'], $strength);
            $states[$key]['label'] = mb_substr($label, 0, 120);
            $states[$key]['meta_json'] = array_merge($existing['meta_json'] ?? [], $meta);
            return;
        }

        $isFlip = $existing && $existing['status'] !== 'DEACTIVATED' && $existing['direction'] !== $direction;
        if ($isFlip) {
            $events[] = [
                'switch_key' => $key,
                'category' => $category,
                'direction' => $existing['direction'],
                'event_type' => 'DEACTIVATED',
                'event_time' => $hm,
                'price' => round($price, 2),
                'strength_score' => 0,
                'reason' => "{$flipReason} ({$existing['direction']} → {$direction})",
            ];
        }

        $states[$key] = [
            'switch_key' => $key,
            'category' => $category,
            'label' => mb_substr($label, 0, 120),
            'direction' => $direction,
            'status' => 'ACTIVE',
            'is_major' => in_array($category, ['STOCK_WEIGHT_80', 'OPT_FLOW_70', 'DUAL_SURGE'], true),
            'zone_low' => round($price, 2),
            'zone_high' => round($price, 2),
            'anchor_price' => round($price, 2),
            'anchor_high' => round($price, 2),
            'anchor_low' => round($price, 2),
            'stack_count' => $isFlip ? 1 : (($existing['stack_count'] ?? 0) + 1),
            'peak_volume' => 0,
            'top3_volume_sum' => 0,
            'retrace_pct' => 0.0,
            'strength_score' => $strength,
            'activated_at' => $hm,
            'last_reinforced_at' => $hm,
            'deactivated_at' => null,
            'exit_reason' => null,
            'source_hint' => $sourceHint,
            'meta_json' => $meta,
        ];

        $events[] = [
            'switch_key' => $key,
            'category' => $category,
            'direction' => $direction,
            'event_type' => $isFlip ? 'FLIPPED' : 'ACTIVATED',
            'event_time' => $hm,
            'price' => round($price, 2),
            'strength_score' => $strength,
            'reason' => mb_substr($label, 0, 160),
        ];
    }

    private function checkPriceInvalidations(
        array &$states,
        array &$events,
        array $spot1m,
        array $spotTimes,
        string $hm5m,
        float $fallbackClose,
        ?array $futBar = null,
        float $zoneTol = self::ZONE_TOLERANCE_PTS,
        float $scale = 1.0
    ): void {
        if (empty($spotTimes) && $futBar === null) {
            return;
        }
        $startMin = $this->hmToMin($hm5m);
        if ($startMin === null) {
            return;
        }
        $endMin = $startMin + 4;

        $spotWinHigh = $fallbackClose;
        $spotWinLow = $fallbackClose;
        $found = false;
        foreach ($spotTimes as $t) {
            $tm = $this->hmToMin($t);
            if ($tm < $startMin) continue;
            if ($tm > $endMin) break;
            $b = $spot1m[$t];
            if (!$found) {
                $spotWinHigh = $b['h'];
                $spotWinLow = $b['l'];
                $found = true;
            } else {
                if ($b['h'] > $spotWinHigh) $spotWinHigh = $b['h'];
                if ($b['l'] < $spotWinLow) $spotWinLow = $b['l'];
            }
        }

        foreach ($states as &$s) {
            if (!in_array($s['category'], self::ZONED_CATEGORIES, true) || $s['status'] === 'DEACTIVATED') {
                continue;
            }
            if ($s['last_reinforced_at'] === $hm5m) {
                continue; // Don't invalidate on the exact candle it formed
            }

            // Pick matching price space (never compare Futures anchor against Spot candle!)
            $isFut = strtoupper((string) ($s['meta_json']['price_space'] ?? 'SPOT')) === 'FUTURES';
            if ($isFut) {
                if ($futBar === null || $futBar['c'] <= 0) {
                    continue;
                }
                $winHigh = $futBar['h'];
                $winLow = $futBar['l'];
                $refClose = $futBar['c'];
            } else {
                if ($fallbackClose <= 0) {
                    continue;
                }
                $winHigh = $spotWinHigh;
                $winLow = $spotWinLow;
                $refClose = $fallbackClose;
            }

            $span = max(8.0 * $scale, $s['anchor_high'] - $s['anchor_low']);
            $mid = ($s['zone_low'] + $s['zone_high']) / 2.0;
            // Mark if price left the zone so future return counts as a distinct POC visit
            if (abs($refClose - $mid) > ($zoneTol * 1.5)) {
                $s['meta_json']['left_zone'] = true;
            }

            // Track peak favorable reward delivered (for PROVEN / EXTENDED badge & live weight decay)
            $anchorPx = (float) ($s['anchor_price'] ?: (($s['anchor_high'] + $s['anchor_low']) / 2.0));
            $barFav = $s['direction'] === 'BULL' ? ($winHigh - $anchorPx) : ($anchorPx - $winLow);
            $prevPeakFav = (float) ($s['meta_json']['peak_favor_pts'] ?? 0.0);
            $s['meta_json']['peak_favor_pts'] = round(max($prevPeakFav, $barFav), 1);

            $breakPad = 6.0 * $scale;
            if ($s['direction'] === 'BULL') {
                $liveRetrace = ($s['anchor_high'] - $refClose) / $span * 100.0;
                $wickRetrace = ($s['anchor_high'] - $winLow) / $span * 100.0;
                $broken = $winLow < ($s['anchor_low'] - $breakPad);
            } else {
                $liveRetrace = ($refClose - $s['anchor_low']) / $span * 100.0;
                $wickRetrace = ($winHigh - $s['anchor_low']) / $span * 100.0;
                $broken = $winHigh > ($s['anchor_high'] + $breakPad);
            }
            $liveRetrace = max(0.0, round($liveRetrace, 1));
            $wickRetrace = max(0.0, round($wickRetrace, 1));

            // Keep live retrace separate from historical deepest test so recovered defenses show green again!
            $s['retrace_pct'] = $liveRetrace;
            $prevMax = (float) ($s['meta_json']['max_retrace_pct'] ?? 0.0);
            $s['meta_json']['max_retrace_pct'] = max($prevMax, $wickRetrace);

            if ($broken) {
                $s['status'] = 'DEACTIVATED';
                $s['deactivated_at'] = $hm5m;
                $s['exit_reason'] = $s['direction'] === 'BULL' ? 'ANCHOR_LOW_BROKEN' : 'ANCHOR_HIGH_BROKEN';
                $events[] = [
                    'switch_key' => $s['switch_key'],
                    'category' => $s['category'],
                    'direction' => $s['direction'],
                    'event_type' => 'DEACTIVATED',
                    'event_time' => $hm5m,
                    'price' => round($s['direction'] === 'BULL' ? $winLow : $winHigh, 2),
                    'strength_score' => 0,
                    'reason' => $s['exit_reason'] . " (max {$s['meta_json']['max_retrace_pct']}%)",
                ];
            } elseif ($liveRetrace >= 75.0 && $s['status'] !== 'WEAKENING') {
                $s['status'] = 'WEAKENING';
                $s['meta_json']['pre_weak_strength'] = $s['strength_score'];
                $s['strength_score'] = max(25, (int) round($s['strength_score'] * 0.6));
                $events[] = [
                    'switch_key' => $s['switch_key'],
                    'category' => $s['category'],
                    'direction' => $s['direction'],
                    'event_type' => 'WEAKENING',
                    'event_time' => $hm5m,
                    'price' => round($fallbackClose, 2),
                    'strength_score' => $s['strength_score'],
                    'reason' => "Deep retrace {$liveRetrace}% into anchor zone",
                ];
            } elseif ($liveRetrace < 40.0 && $s['status'] === 'WEAKENING') {
                // Price defended the anchor zone and bounced back out!
                $s['status'] = $s['stack_count'] >= 2 ? 'STACKED' : 'ACTIVE';
                $s['strength_score'] = (int) ($s['meta_json']['pre_weak_strength'] ?? max(55, $s['strength_score']));
                $events[] = [
                    'switch_key' => $s['switch_key'],
                    'category' => $s['category'],
                    'direction' => $s['direction'],
                    'event_type' => 'REINFORCED',
                    'event_time' => $hm5m,
                    'price' => round($fallbackClose, 2),
                    'strength_score' => $s['strength_score'],
                    'reason' => "Defended & bounced out (max test {$s['meta_json']['max_retrace_pct']}%)",
                ];
            }
        }
        unset($s);
    }

    private function enforceTop3Zones(array &$states, array &$events, string $hm, float $price): void
    {
        foreach (self::ZONED_CATEGORIES as $cat) {
            $activeKeys = [];
            foreach ($states as $key => $s) {
                if ($s['category'] === $cat && $s['status'] !== 'DEACTIVATED') {
                    $activeKeys[$key] = ($s['strength_score'] * 1000) + $s['stack_count'] * 50;
                }
            }
            if (count($activeKeys) <= self::TOP_N_PER_ZONE_CATEGORY) {
                continue;
            }
            arsort($activeKeys);
            $evict = array_slice(array_keys($activeKeys), self::TOP_N_PER_ZONE_CATEGORY);
            foreach ($evict as $ek) {
                $states[$ek]['status'] = 'DEACTIVATED';
                $states[$ek]['deactivated_at'] = $hm;
                $states[$ek]['exit_reason'] = 'RANK_EVICTED_TOP3';
                $events[] = [
                    'switch_key' => $ek,
                    'category' => $cat,
                    'direction' => $states[$ek]['direction'],
                    'event_type' => 'DEACTIVATED',
                    'event_time' => $hm,
                    'price' => round($price, 2),
                    'strength_score' => 0,
                    'reason' => 'Evicted by stronger zone (Top-3 cap)',
                ];
            }
        }
    }

    private function buildSummary(
        string $date,
        string $symbol,
        ?string $asOfTime,
        ?float $latestSpot,
        array $states,
        array $events
    ): array {
        $active = [];
        $stacked = [];
        $exited = [];

        $bullScore = 0.0;
        $bearScore = 0.0;
        $bullActive = 0;
        $bearActive = 0;
        $asOfMin = $this->hmToMin($asOfTime);

        foreach ($states as &$s) {
            if ($s['status'] === 'DEACTIVATED') {
                $exited[] = $s;
                continue;
            }

            // Compute Age (since last reinforcement) & Live Favorable Reward Points
            $refHm = $s['last_reinforced_at'] ?: $s['activated_at'];
            $refMin = $this->hmToMin($refHm);
            $ageMin = ($asOfMin !== null && $refMin !== null) ? max(0, $asOfMin - $refMin) : null;
            $anchorPx = (float) ($s['anchor_price'] ?: $latestSpot ?: 0);
            $favorPts = ($latestSpot !== null && $anchorPx > 0)
                ? round($s['direction'] === 'BULL' ? ($latestSpot - $anchorPx) : ($anchorPx - $latestSpot), 1)
                : 0.0;
            $peakFav = round(max((float) ($s['meta_json']['peak_favor_pts'] ?? 0.0), $favorPts), 1);

            $isZoned = in_array($s['category'], self::ZONED_CATEGORIES, true);
            $mid = ($s['zone_low'] + $s['zone_high']) / 2.0;
            $isRetest = $isZoned && $latestSpot !== null && abs($latestSpot - $mid) <= 20.0;

            // Smooth Age decay so stale morning signals don't block afternoon reversals
            $ageMult = match (true) {
                $ageMin === null => 1.0,
                $ageMin <= 30    => 1.00,
                $ageMin <= 60    => 0.80,
                $ageMin <= 120   => 0.55,
                default          => 0.35,
            };

            // Distance / Reward decay (keeps proven S/R visible on board while reducing live entry weight)
            $distMult = 1.0;
            $rewardState = ($ageMin !== null && $ageMin > 45) ? 'AGING' : 'FRESH';
            if ($isZoned) {
                if ($favorPts >= 80.0 || $peakFav >= 80.0) {
                    $rewardState = 'EXTENDED';
                    $distMult = $isRetest ? 1.00 : 0.45;
                } elseif ($favorPts >= 40.0 || $peakFav >= 40.0) {
                    $rewardState = 'PROVEN';
                    $distMult = $isRetest ? 1.00 : 0.70;
                }
            }

            // Extra weight for your backtested Nifty50 >= 80 & Option Flow > 70
            $mult = match ($s['category']) {
                'STOCK_WEIGHT_80' => 1.6,
                'OPT_FLOW_70'     => 1.4,
                'VWAP', 'OI_SKEW' => 1.2,
                'ABSORPTION', 'EXHAUSTION', 'POC_TANK' => $s['status'] === 'STACKED' ? 1.35 : 0.9,
                default => 1.0,
            };
            if ($s['status'] === 'WEAKENING') {
                $mult *= 0.6;
            }
            $liveDecay = round($ageMult * $distMult, 2);
            $pts = $s['strength_score'] * $mult * $liveDecay;

            $s['meta_json'] = array_merge($s['meta_json'] ?? [], [
                'age_min'         => $ageMin,
                'favor_pts'       => $favorPts,
                'peak_favor_pts'  => $peakFav,
                'reward_state'    => $rewardState,
                'live_weight_pct' => (int) round($liveDecay * 100),
                'effective_pts'   => round($pts, 1),
            ]);

            $active[] = $s;
            if ($s['status'] === 'STACKED') {
                $stacked[] = $s;
            }
            if ($s['direction'] === 'BULL') {
                $bullScore += $pts;
                $bullActive++;
            } elseif ($s['direction'] === 'BEAR') {
                $bearScore += $pts;
                $bearActive++;
            }
        }
        unset($s);

        usort($active, fn ($a, $b) => $b['strength_score'] <=> $a['strength_score']);
        usort($stacked, fn ($a, $b) => $b['stack_count'] <=> $a['stack_count'] ?: $b['strength_score'] <=> $a['strength_score']);
        usort($exited, fn ($a, $b) => strcmp((string) ($b['deactivated_at'] ?? ''), (string) ($a['deactivated_at'] ?? '')));

        $totalScore = $bullScore + $bearScore;
        $netScore = $totalScore > 0 ? (int) round((($bullScore - $bearScore) / $totalScore) * 100) : 0;

        $isObserving = $asOfTime && $asOfTime < self::OBSERVE_UNTIL_HM;
        if ($isObserving) {
            $alignment = 'OBSERVING';
            $alignmentLabel = 'OBSERVING (09:15–09:40)';
        } elseif ($netScore >= 45 && $bullActive >= 3) {
            $alignment = 'BULL_ALIGNED';
            $alignmentLabel = 'BULL ALIGNED';
        } elseif ($netScore <= -45 && $bearActive >= 3) {
            $alignment = 'BEAR_ALIGNED';
            $alignmentLabel = 'BEAR ALIGNED';
        } elseif ($netScore >= 20) {
            $alignment = 'LEAN_BULL';
            $alignmentLabel = 'LEAN BULL';
        } elseif ($netScore <= -20) {
            $alignment = 'LEAN_BEAR';
            $alignmentLabel = 'LEAN BEAR';
        } else {
            $alignment = 'CHOP_TRANSITION';
            $alignmentLabel = 'CHOP / TRANSITION';
        }

        $narrative = $this->buildNarrative($alignmentLabel, $active, $stacked, $bullActive, $bearActive);

        return [
            'trade_date' => $date,
            'symbol' => $symbol,
            'as_of' => $asOfTime,
            'latest_spot' => $latestSpot !== null ? round($latestSpot, 2) : null,
            'alignment' => $alignment,
            'alignment_label' => $alignmentLabel,
            'net_score' => $netScore,
            'bull_score' => round($bullScore, 1),
            'bear_score' => round($bearScore, 1),
            'bull_active' => $bullActive,
            'bear_active' => $bearActive,
            'narrative' => $narrative,
            'counts' => [
                'active' => count($active),
                'stacked' => count($stacked),
                'exited' => count($exited),
                'events' => count($events),
            ],
            'active' => $active,
            'stacked' => $stacked,
            'exited' => array_slice($exited, 0, 40),
            'events' => array_slice(array_reverse($events), 0, 60),
        ];
    }

    private function buildNarrative(string $label, array $active, array $stacked, int $bullActive, int $bearActive): string
    {
        $parts = ["{$label} ({$bullActive} Bull / {$bearActive} Bear switches ON)"];
        foreach (array_slice($stacked, 0, 2) as $t) {
            $parts[] = "{$t['category']} {$t['direction']} ×{$t['stack_count']} @ {$t['zone_low']}–{$t['zone_high']} since {$t['activated_at']}";
        }
        foreach ($active as $s) {
            if (in_array($s['category'], ['STOCK_WEIGHT_80', 'OPT_FLOW_70', 'VWAP', 'OI_SKEW'], true)) {
                $parts[] = "{$s['label']} since {$s['activated_at']}";
                if (count($parts) >= 5) break;
            }
        }
        return implode(' · ', $parts);
    }

    private function persistState(string $date, string $symbol, array $states, array $events): void
    {
        if (!Schema::hasTable('market_switch_states') || !Schema::hasTable('market_switch_events')) {
            return;
        }
        DB::transaction(function () use ($date, $symbol, $states, $events) {
            MarketSwitchState::whereDate('trade_date', $date)->where('symbol', $symbol)->delete();
            MarketSwitchEvent::whereDate('trade_date', $date)->where('symbol', $symbol)->delete();

            $now = now();
            if (!empty($states)) {
                $rows = [];
                foreach ($states as $s) {
                    $rows[] = array_merge($s, [
                        'symbol' => $symbol,
                        'trade_date' => $date,
                        'meta_json' => isset($s['meta_json']) ? json_encode($s['meta_json']) : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
                foreach (array_chunk($rows, 100) as $chunk) {
                    DB::table('market_switch_states')->insert($chunk);
                }
            }

            if (!empty($events)) {
                $evRows = [];
                foreach ($events as $e) {
                    $evRows[] = array_merge($e, [
                        'symbol' => $symbol,
                        'trade_date' => $date,
                        'snapshot_json' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
                foreach (array_chunk($evRows, 200) as $chunk) {
                    DB::table('market_switch_events')->insert($chunk);
                }
            }
        });
    }

    private function resolveBarPrice(string $hm, array $spot1m, $f, $o, $v, $st): array
    {
        $close = (float) ($spot1m[$hm]['c'] ?? $st->close_price ?? $v->close ?? $o->close_price ?? $f->close ?? 0);
        $high = (float) ($spot1m[$hm]['h'] ?? $st->high_price ?? $v->high ?? $o->high_price ?? $f->high ?? $close);
        $low = (float) ($spot1m[$hm]['l'] ?? $st->low_price ?? $v->low ?? $o->low_price ?? $f->low ?? $close);
        return ['high' => $high, 'low' => $low, 'close' => $close];
    }

    private function loadSpot1m(string $date, string $symbol, ?string $asOf): array
    {
        $instrumentKey = $symbol === 'BANKNIFTY' ? 'NSE_INDEX|Nifty Bank' : 'NSE_INDEX|Nifty 50';
        $bars = [];
        foreach (['ohlc_quotes', 'ohlc_quotes_history'] as $tbl) {
            if (!Schema::hasTable($tbl)) continue;
            $q = DB::table($tbl)
                ->selectRaw('TIME(ts_at) as t, open, high, low, close')
                ->where('instrument_key', $instrumentKey)
                ->where('instrument_type', 'INDEX')
                ->where('ts_at', '>=', "{$date} 09:15:00")
                ->where('ts_at', '<=', "{$date} " . ($asOf ? "{$asOf}:59" : '15:40:00'))
                ->orderBy('ts_at');
            $rows = $q->get();
            if ($rows->isNotEmpty()) {
                foreach ($rows as $r) {
                    $hm = substr((string) $r->t, 0, 5);
                    if (!isset($bars[$hm])) {
                        $bars[$hm] = ['o' => (float) $r->open, 'h' => (float) $r->high, 'l' => (float) $r->low, 'c' => (float) $r->close];
                    }
                }
                break;
            }
        }
        return $bars;
    }

    private function loadFlow5m(string $date, string $symbol, ?string $asOf): array
    {
        if (!Schema::hasTable('future_5m_flow_candles')) return [];
        $q = DB::table('future_5m_flow_candles')->whereDate('trade_date', $date);
        if (Schema::hasColumn('future_5m_flow_candles', 'symbol')) {
            $q->where('symbol', $symbol);
        } elseif ($symbol !== 'NIFTY') {
            return [];
        }
        $rows = $q->orderBy('candle_time')->get();
        $out = [];
        foreach ($rows as $r) {
            $hm = substr((string) $r->candle_time, 0, 5);
            if ($asOf && $hm > $asOf) continue;
            $out[$hm] = $r;
        }
        return $out;
    }

    private function loadOrderFlow5m(string $date, string $symbol, ?string $asOf): array
    {
        $out = [];
        foreach (['order_flow_5m_candles', 'order_flow_5m_candles_history'] as $tbl) {
            if (!Schema::hasTable($tbl)) continue;
            $rows = DB::table($tbl)->whereDate('trade_date', $date)->where('symbol', $symbol)->orderBy('window_time')->get();
            if ($rows->isNotEmpty()) {
                foreach ($rows as $r) {
                    $hm = substr((string) $r->window_time, 0, 5);
                    if ($asOf && $hm > $asOf) continue;
                    $out[$hm] = $r;
                }
                break;
            }
        }
        return $out;
    }

    private function loadVolumeProfile5m(string $date, string $symbol, ?string $asOf): array
    {
        if (!Schema::hasTable('volume_profile_shape_snapshots')) return [];
        $rows = DB::table('volume_profile_shape_snapshots')->whereDate('trade_date', $date)->where('symbol', $symbol)->orderBy('bar_time')->get();
        $out = [];
        foreach ($rows as $r) {
            $hm = substr((string) $r->bar_time, 0, 5);
            if ($asOf && $hm > $asOf) continue;
            $out[$hm] = $r;
        }
        return $out;
    }

    private function loadOi5m(string $date, string $symbol, ?string $asOf): array
    {
        if (!Schema::hasTable('oi_5m_summary')) return [];
        $activeExpiry = DB::table('oi_5m_summary')
            ->whereDate('trade_date', $date)
            ->where('symbol', $symbol)
            ->where('expiry_date', '>=', $date)
            ->min('expiry_date');
        if (!$activeExpiry) {
            $activeExpiry = DB::table('oi_5m_summary')
                ->whereDate('trade_date', $date)
                ->where('symbol', $symbol)
                ->min('expiry_date');
        }
        $q = DB::table('oi_5m_summary')->whereDate('trade_date', $date)->where('symbol', $symbol);
        if ($activeExpiry) {
            $q->where('expiry_date', $activeExpiry);
        }
        $rows = $q->orderBy('bar_time')->get();
        $out = [];
        foreach ($rows as $r) {
            $hm = substr((string) $r->bar_time, 0, 5);
            if ($asOf && $hm > $asOf) continue;
            $out[$hm] = $r;
        }
        return $out;
    }

    private function loadStory5m(string $date, string $symbol, ?string $asOf): array
    {
        if (!Schema::hasTable('market_story_5m_snapshots')) return [];
        $rows = DB::table('market_story_5m_snapshots')->whereDate('trade_date', $date)->where('symbol', $symbol)->orderBy('bar_time')->get();
        $out = [];
        foreach ($rows as $r) {
            $hm = substr((string) $r->bar_time, 0, 5);
            if ($asOf && $hm > $asOf) continue;
            $out[$hm] = $r;
        }
        return $out;
    }

    private function loadRelevantAlerts(string $date, string $symbol, ?string $asOf): array
    {
        if (!Schema::hasTable('unified_alert_logs')) return [];
        $rows = UnifiedAlertLog::whereDate('trade_date', $date)
            ->where('symbol', $symbol)
            ->whereIn('direction', ['BULLISH', 'BEARISH'])
            ->orderBy('id')
            ->get();
        $out = [];
        foreach ($rows as $r) {
            $hm = null;
            if (!empty($r->bar_time) && preg_match('/(\d{2}:\d{2})/', (string) $r->bar_time, $m)) {
                $hm = $m[1];
            } elseif ($r->triggered_at) {
                $hm = $r->triggered_at->format('H:i');
            }
            if (!$hm || ($asOf && $hm > $asOf)) continue;
            // Snap to 5m bucket
            $min = $this->hmToMin($hm);
            $bucketHm = $min !== null ? sprintf('%02d:%02d', intdiv($min - ($min % 5), 60), ($min - ($min % 5)) % 60) : $hm;
            $out[$bucketHm][] = [
                'source' => strtoupper((string) $r->source),
                'alert_type' => strtoupper((string) $r->alert_type),
                'direction' => strtoupper((string) $r->direction),
                'badge' => (string) ($r->badge ?? ''),
                'title' => (string) $r->title,
                'price' => $r->price !== null ? (float) $r->price : null,
            ];
        }
        return $out;
    }

    private function extractStoryFactorPct($storyRow, int $factorId): ?float
    {
        if (!$storyRow || empty($storyRow->factors_json)) {
            return null;
        }
        $factors = is_array($storyRow->factors_json)
            ? $storyRow->factors_json
            : json_decode((string) $storyRow->factors_json, true);
        if (!is_array($factors)) {
            return null;
        }
        foreach ($factors as $f) {
            if ((int) ($f['id'] ?? 0) !== $factorId) {
                continue;
            }
            $raw = (string) ($f['raw'] ?? '');
            if (preg_match('/(\d+(?:\.\d+)?)\s*%/', $raw, $m)) {
                return (float) $m[1];
            }
        }
        return null;
    }

    private function hmToMin(?string $hm): ?int
    {
        if (!$hm || !preg_match('/^(\d{2}):(\d{2})$/', $hm, $m)) return null;
        return ((int) $m[1]) * 60 + (int) $m[2];
    }

    private function emptyResult(string $date, string $symbol, ?string $asOfTime): array
    {
        return [
            'trade_date' => $date,
            'symbol' => $symbol,
            'as_of' => $asOfTime,
            'latest_spot' => null,
            'alignment' => 'NO_DATA',
            'alignment_label' => 'NO DATA',
            'net_score' => 0,
            'bull_score' => 0,
            'bear_score' => 0,
            'bull_active' => 0,
            'bear_active' => 0,
            'narrative' => 'No 5m flow/order-flow/OI data found for this date yet.',
            'counts' => ['active' => 0, 'stacked' => 0, 'exited' => 0, 'events' => 0],
            'active' => [],
            'stacked' => [],
            'exited' => [],
            'events' => [],
        ];
    }
}
