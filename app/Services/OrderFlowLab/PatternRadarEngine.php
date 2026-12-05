<?php

namespace App\Services\OrderFlowLab;

use App\Http\Controllers\NiftyWeightageMonitorController;
use App\Http\Controllers\OptionsBreadthMonitorController;
use App\Models\OrderFlowLabAlert;
use App\Models\OrderFlowLabSnapshot;
use App\Models\OrderFlowTradedVolume;
use App\Services\FuturesCandleService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PatternRadarEngine
{
    public function __construct(
        protected LabSettingsService $settingsService,
        protected MarketProfileBuilder $profileBuilder,
        protected StructureDetector $structureDetector
    ) {}

    /**
     * Run full-day 5m bar-by-bar evaluation, persist snapshots & alerts, and return complete payload.
     */
    public function analyzeDay(string $date, string $symbol = 'NIFTY', bool $persist = true): array
    {
        $symbol = strtoupper(trim($symbol));
        $settings = $this->settingsService->getOrCreate($symbol);
        $patternConfigs = $settings->pattern_configs ?? LabSettingsService::DEFAULT_PATTERNS;

        $candles5m = FuturesCandleService::loadCandlesForDate($symbol, $date, 5);
        if (empty($candles5m)) {
            return [
                'success'  => false,
                'message'  => "No 5m Futures candles available for {$symbol} on {$date}.",
                'date'     => $date,
                'symbol'   => $symbol,
                'settings' => $settings,
            ];
        }

        // Resolve previous trading day for PDH / PDL / 50%
        $prevDate = $this->resolvePreviousTradingDate($date);
        $prevDayLevels = null;
        if ($prevDate) {
            $prevCandles = FuturesCandleService::loadCandlesForDate($symbol, $prevDate, 5);
            if (! empty($prevCandles)) {
                $prevDayLevels = [
                    'date' => $prevDate,
                    'pdh'  => round(max(array_column($prevCandles, 'high')), 2),
                    'pdl'  => round(min(array_column($prevCandles, 'low')), 2),
                ];
            }
        }

        // Load 30-depth traded ticks for the day
        $tradedTicks = OrderFlowTradedVolume::where('trade_date', $date)
            ->where('symbol', $symbol)
            ->where('quantity', '<=', 3000)
            ->orderBy('trade_time')
            ->get(['trade_time', 'side', 'price', 'quantity']);

        // Pre-bucket ticks into 5m delta map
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

        if ($persist) {
            OrderFlowLabAlert::where('symbol', $symbol)
                ->where('trade_date', $date)
                ->delete();
        }

        // Load Stock Breadth & Options Breadth for FII/DII 85%+ Confluence
        $stkMap = [];
        $optMap = [];
        try {
            $sRes = app(NiftyWeightageMonitorController::class)->getData(new Request(['date' => $date]))->getData(true);
            $stkMap = $sRes['breadth_by_time'] ?? [];
            $oRes = app(OptionsBreadthMonitorController::class)->getData(new Request(['date' => $date, 'range' => 5]))->getData(true);
            $optMap = $oRes['breadth_by_time'] ?? [];
        } catch (\Throwable $e) {
            // Safe fallback if breadth unavailable
        }

        $timeline = [];
        $runningCvd = 0;
        $cvdHistory = [];
        $cumPV = 0.0;
        $cumVol = 0.0;
        $lastSignalIdx = -99;
        $lastSignalDir = 'NEUTRAL';
        $latestProfile = null;
        $latestStructure = null;
        $generatedAlerts = [];

        foreach ($candles5m as $idx => $bar) {
            $barTime = $bar['time_str'];
            $netDelta = $deltaBy5m[$barTime] ?? (($bar['close'] >= $bar['open']) ? (int) round(($bar['volume'] ?? 0) * 0.2) : -(int) round(($bar['volume'] ?? 0) * 0.2));
            $runningCvd += $netDelta;
            $cvdHistory[$idx] = $runningCvd;
            $cvdSlope = $idx >= 3 ? ($runningCvd - $cvdHistory[$idx - 3]) : $runningCvd;

            $tp = ($bar['high'] + $bar['low'] + $bar['close']) / 3.0;
            $barVol = max(1, (int) ($bar['volume'] ?? 0));
            $cumPV += ($tp * $barVol);
            $cumVol += $barVol;
            $sessionVwap = round($cumPV / $cumVol, 2);

            $stk = $stkMap[$barTime] ?? null;
            $opt = $optMap[$barTime] ?? null;
            $breadth = [
                'has_data' => ($stk !== null && $opt !== null),
                'stk_bull' => (float) ($stk['green_weight'] ?? 0),
                'stk_bear' => (float) ($stk['red_weight'] ?? 0),
                'opt_bull' => (float) ($opt['up_weight'] ?? 50),
                'opt_bear' => (float) ($opt['down_weight'] ?? 50),
            ];

            $profile = $this->profileBuilder->buildUpTo(
                $candles5m,
                $tradedTicks,
                $barTime,
                $settings->bin_size_pts,
                $settings->tpo_period_mins
            );
            $structure = $this->structureDetector->detectAtBar($candles5m, $idx, $prevDayLevels);

            $eval = $this->evaluateAllPatterns(
                $bar,
                $idx > 0 ? $candles5m[$idx - 1] : null,
                $idx > 1 ? $candles5m[$idx - 2] : null,
                $netDelta,
                $runningCvd,
                $cvdSlope,
                $sessionVwap,
                $breadth,
                $profile,
                $structure,
                $patternConfigs,
                $settings
            );

            // Apply Signal Cooldown so we don't fire on consecutive candles
            $cooldown = (int) ($settings->signal_cooldown_bars ?? 4);
            if (in_array($eval['signal_action'], ['BUY_CE', 'BUY_PE'], true)) {
                if (($idx - $lastSignalIdx) < $cooldown && $eval['bias'] === $lastSignalDir) {
                    $eval['signal_action'] = 'WAIT';
                    $eval['trigger_source'] = 'COOLDOWN';
                } else {
                    $lastSignalIdx = $idx;
                    $lastSignalDir = $eval['bias'];
                }
            }

            $snapshotData = [
                'trade_date'            => $date,
                'bar_time'              => $barTime,
                'symbol'                => $symbol,
                'open'                  => $bar['open'],
                'high'                  => $bar['high'],
                'low'                   => $bar['low'],
                'close'                 => $bar['close'],
                'volume'                => (int) ($bar['volume'] ?? 0),
                'net_delta'             => $netDelta,
                'cvd'                   => $runningCvd,
                'overall_score'         => $eval['overall_score'],
                'bias'                  => $eval['bias'],
                'signal_action'         => $eval['signal_action'],
                'trigger_source'        => $eval['trigger_source'],
                'active_patterns_count' => $eval['active_count'],
                'patterns_json'         => $eval['patterns'],
                'levels_json'           => [
                    'vwap'          => $sessionVwap,
                    'time_zone'     => $eval['time_zone'],
                    'alert_tier'    => $eval['alert_tier'],
                    'stk_bull'      => $breadth['stk_bull'],
                    'stk_bear'      => $breadth['stk_bear'],
                    'opt_bull'      => $breadth['opt_bull'],
                    'opt_bear'      => $breadth['opt_bear'],
                    'entry_price'   => $eval['entry_price'],
                    'pdh'           => $structure['pdh'],
                    'pdl'           => $structure['pdl'],
                    'eq_50'         => $structure['eq_50'],
                    'or_high'       => $structure['or_high'],
                    'or_low'        => $structure['or_low'],
                    'crt_high'      => $structure['crt_high'],
                    'crt_low'       => $structure['crt_low'],
                    'poc'           => $profile['poc'],
                    'vah'           => $profile['vah'],
                    'val'           => $profile['val'],
                    'hvns'          => $profile['hvns'],
                    'lvns'          => $profile['lvns'],
                    'single_prints' => $profile['single_prints'],
                    'trap_levels'   => $profile['trap_levels'],
                    'bull_fvgs'     => $structure['bull_fvgs'],
                    'bear_fvgs'     => $structure['bear_fvgs'],
                ],
            ];

            if ($persist) {
                OrderFlowLabSnapshot::updateOrCreate(
                    ['symbol' => $symbol, 'trade_date' => $date, 'bar_time' => $barTime],
                    $snapshotData
                );
            }

            // Generate Enterprise Alerts ONLY when signal_action is BUY_CE/BUY_PE (or high-score pattern when strict_mode is off)
            $barAlerts = [];
            if (in_array($eval['signal_action'], ['BUY_CE', 'BUY_PE'], true) || ! ($settings->strict_mode ?? true)) {
                foreach ($eval['patterns'] as $pat) {
                    if (! $pat['enabled'] || ! $pat['active'] || $pat['score'] < $settings->min_alert_level) {
                        continue;
                    }
                    $patAction = $pat['direction'] === 'BULLISH' ? 'BUY_CE' : 'BUY_PE';
                    $barAlerts[] = [
                        'trade_date'   => $date,
                        'alert_time'   => $barTime,
                        'symbol'       => $symbol,
                        'alert_type'   => $eval['alert_tier'] . '_ALERT',
                        'pattern_id'   => $pat['id'],
                        'direction'    => $pat['direction'],
                        'score'        => $pat['score'],
                        'price'        => $eval['entry_price'],
                        'sl_price'     => $eval['sl_price'],
                        't1_price'     => $eval['t1_price'],
                        't2_price'     => $eval['t2_price'],
                        'title'        => "[{$eval['alert_tier']}] {$patAction} ({$pat['score']}%) — {$pat['name']} · {$pat['reason']}",
                        'details_json' => [
                            'alert_tier'     => $eval['alert_tier'],
                            'time_zone'      => $eval['time_zone'],
                            'trigger_source' => $eval['trigger_source'],
                            'net_delta'      => $netDelta,
                            'poc'            => $profile['poc'],
                            'vwap'           => $sessionVwap,
                            'stk_bull'       => $breadth['stk_bull'],
                            'stk_bear'       => $breadth['stk_bear'],
                            'opt_bull'       => $breadth['opt_bull'],
                            'opt_bear'       => $breadth['opt_bear'],
                        ],
                    ];
                }

                if ($eval['alert_tier'] !== 'NONE' && $eval['overall_score'] >= $settings->min_alert_level && $eval['bias'] !== 'NEUTRAL') {
                    $stkPct = $eval['bias'] === 'BULLISH' ? $breadth['stk_bull'] : $breadth['stk_bear'];
                    $optPct = $eval['bias'] === 'BULLISH' ? $breadth['opt_bull'] : $breadth['opt_bear'];
                    $entryLabel = ($settings->use_50pct_pullback_entry ?? true) ? '50% PB Limit' : 'Close';
                    $tierIcon = $eval['alert_tier'] === 'DIAMOND' ? '💎 DIAMOND' : ($eval['alert_tier'] === 'GOLDEN' ? '🥇 GOLDEN' : '🥈 SILVER');
                    $barAlerts[] = [
                        'trade_date'   => $date,
                        'alert_time'   => $barTime,
                        'symbol'       => $symbol,
                        'alert_type'   => $eval['alert_tier'] . '_ALERT',
                        'pattern_id'   => 'overall_confluence',
                        'direction'    => $eval['bias'],
                        'score'        => $eval['overall_score'],
                        'price'        => $eval['entry_price'],
                        'sl_price'     => $eval['sl_price'],
                        't1_price'     => $eval['t1_price'],
                        't2_price'     => $eval['t2_price'],
                        'title'        => "{$tierIcon} {$eval['signal_action']} ({$eval['overall_score']}%) · {$eval['time_zone']} · Stk {$stkPct}%/Opt {$optPct}% [{$entryLabel}]",
                        'details_json' => [
                            'alert_tier'      => $eval['alert_tier'],
                            'time_zone'       => $eval['time_zone'],
                            'active_patterns' => $eval['active_count'],
                            'trigger_source'  => $eval['trigger_source'],
                            'net_delta'       => $netDelta,
                            'poc'             => $profile['poc'],
                            'vwap'            => $sessionVwap,
                        ],
                    ];
                }
            }

            foreach ($barAlerts as $alertPayload) {
                if ($persist) {
                    OrderFlowLabAlert::updateOrCreate(
                        [
                            'symbol'     => $symbol,
                            'trade_date' => $date,
                            'alert_time' => $barTime,
                            'alert_type' => $alertPayload['alert_type'],
                            'pattern_id' => $alertPayload['pattern_id'],
                        ],
                        $alertPayload
                    );
                }
                $generatedAlerts[] = $alertPayload;
            }

            $timeline[] = $snapshotData;
            $latestProfile = $profile;
            $latestStructure = $structure;
        }

        $alerts = $persist
            ? OrderFlowLabAlert::where('symbol', $symbol)
                ->where('trade_date', $date)
                ->where('score', '>=', $settings->min_alert_level)
                ->orderByDesc('alert_time')
                ->get()
            : collect($generatedAlerts)->reverse()->values();

        return [
            'success'          => true,
            'date'             => $date,
            'prev_date'        => $prevDate,
            'symbol'           => $symbol,
            'settings'         => $settings,
            'timeline'         => $timeline,
            'latest_snapshot'  => ! empty($timeline) ? end($timeline) : null,
            'latest_profile'   => $latestProfile,
            'latest_structure' => $latestStructure,
            'alerts'           => $alerts,
            'has_real_ticks'   => $latestProfile['has_real_ticks'] ?? false,
        ];
    }

    private function evaluateAllPatterns(
        array $bar,
        ?array $prev,
        ?array $prev2,
        int $netDelta,
        int $cvd,
        int $cvdSlope,
        float $sessionVwap,
        array $breadth,
        array $profile,
        array $structure,
        array $configs,
        $settings
    ): array {
        $close = $bar['close'];
        $high = $bar['high'];
        $low = $bar['low'];
        $open = $bar['open'];
        $pdh = $structure['pdh'];
        $pdl = $structure['pdl'];
        $eq50 = $structure['eq_50'];
        $sweepFlip = $structure['candle_sweep_flip'];
        $cisd = $structure['cisd'];
        $bosMss = $structure['bos_mss'];

        $results = [];

        // 1. PDH / PDL 50% Sweep
        $p1Score = 0; $p1Dir = 'NEUTRAL'; $p1Reason = 'No PDH/PDL sweep';
        if ($pdh !== null && $pdl !== null && $eq50 !== null) {
            if ($close >= $eq50 && $high > $pdh && $close < $pdh) {
                $p1Dir = 'BEARISH';
                $p1Score = 65 + ($sweepFlip === 'BEARISH' ? 15 : 0) + ($cisd === 'BEARISH' ? 10 : 0) + ($netDelta < 0 ? 10 : 0);
                $p1Reason = 'Swept PDH & closed inside above 50%';
            } elseif ($close <= $eq50 && $low < $pdl && $close > $pdl) {
                $p1Dir = 'BULLISH';
                $p1Score = 65 + ($sweepFlip === 'BULLISH' ? 15 : 0) + ($cisd === 'BULLISH' ? 10 : 0) + ($netDelta > 0 ? 10 : 0);
                $p1Reason = 'Swept PDL & closed inside below 50%';
            }
        }
        $results['pdh_pdl_sweep'] = $this->formatPatternResult('pdh_pdl_sweep', $configs, min(100, $p1Score), $p1Dir, $p1Reason);

        // 2. 1H CRT Range Reclaim
        $p2Score = 0; $p2Dir = 'NEUTRAL'; $p2Reason = 'No 1H CRT reclaim';
        $crtH = $structure['crt_high']; $crtL = $structure['crt_low'];
        if ($crtH !== null && $crtL !== null) {
            if ($high > $crtH && $close < $crtH) {
                $p2Dir = 'BEARISH';
                $p2Score = 62 + ($sweepFlip === 'BEARISH' ? 15 : 0) + ($cisd === 'BEARISH' ? 13 : 0) + ($netDelta < 0 ? 10 : 0);
                $p2Reason = 'Swept 1H CRT High & closed inside';
            } elseif ($low < $crtL && $close > $crtL) {
                $p2Dir = 'BULLISH';
                $p2Score = 62 + ($sweepFlip === 'BULLISH' ? 15 : 0) + ($cisd === 'BULLISH' ? 13 : 0) + ($netDelta > 0 ? 10 : 0);
                $p2Reason = 'Swept 1H CRT Low & closed inside';
            }
        }
        $results['crt_reclaim'] = $this->formatPatternResult('crt_reclaim', $configs, min(100, $p2Score), $p2Dir, $p2Reason);

        // 3. ICT 2022 (Sweep + MSS/CISD + FVG)
        $p3Score = 0; $p3Dir = 'NEUTRAL'; $p3Reason = 'Waiting Sweep+MSS+FVG';
        $inBullFvg = $this->isPriceInZones($low, $high, $structure['bull_fvgs']);
        $inBearFvg = $this->isPriceInZones($low, $high, $structure['bear_fvgs']);
        if ($inBullFvg && ($sweepFlip === 'BULLISH' || $cisd === 'BULLISH' || $bosMss === 'BULLISH_BREAK')) {
            $p3Dir = 'BULLISH';
            $p3Score = 60 + ($cisd === 'BULLISH' ? 15 : 0) + ($sweepFlip === 'BULLISH' ? 15 : 0) + ($netDelta > 0 ? 10 : 0);
            $p3Reason = 'Bullish FVG tap + CISD/Sweep';
        } elseif ($inBearFvg && ($sweepFlip === 'BEARISH' || $cisd === 'BEARISH' || $bosMss === 'BEARISH_BREAK')) {
            $p3Dir = 'BEARISH';
            $p3Score = 60 + ($cisd === 'BEARISH' ? 15 : 0) + ($sweepFlip === 'BEARISH' ? 15 : 0) + ($netDelta < 0 ? 10 : 0);
            $p3Reason = 'Bearish FVG tap + CISD/Sweep';
        }
        $results['ict_2022_model'] = $this->formatPatternResult('ict_2022_model', $configs, min(100, $p3Score), $p3Dir, $p3Reason);

        // 4. BPR / Unicorn / iFVG Flip
        $p4Score = 0; $p4Dir = 'NEUTRAL'; $p4Reason = 'No BPR/iFVG flip';
        if (! empty($structure['bpr_zones']) && $this->isPriceInZones($low, $high, $structure['bpr_zones'])) {
            $p4Dir = $close >= $open ? 'BULLISH' : 'BEARISH';
            $p4Score = 72 + (($p4Dir === 'BULLISH' && $netDelta > 0) || ($p4Dir === 'BEARISH' && $netDelta < 0) ? 18 : 0);
            $p4Reason = 'Active BPR overlapping FVG retest';
        } elseif (! empty($structure['ifvg_flips'])) {
            $lastFlip = end($structure['ifvg_flips']);
            $p4Dir = $lastFlip['dir'];
            $p4Score = 68 + ($cisd === $p4Dir ? 15 : 0);
            $p4Reason = "iFVG flipped {$p4Dir}";
        }
        $results['bpr_unicorn'] = $this->formatPatternResult('bpr_unicorn', $configs, min(100, $p4Score), $p4Dir, $p4Reason);

        // 5. Inducement + High-Value OB / Equal H-L Sweep
        $p5Score = 0; $p5Dir = 'NEUTRAL'; $p5Reason = 'No Equal H/L sweep';
        foreach ($structure['equal_lows'] as $el) {
            if ($low < $el && $close > $el) {
                $p5Dir = 'BULLISH';
                $p5Score = 66 + ($sweepFlip === 'BULLISH' ? 15 : 0) + ($netDelta > 0 ? 10 : 0);
                $p5Reason = "Swept Equal Lows ({$el})";
                break;
            }
        }
        if ($p5Score === 0) {
            foreach ($structure['equal_highs'] as $eh) {
                if ($high > $eh && $close < $eh) {
                    $p5Dir = 'BEARISH';
                    $p5Score = 66 + ($sweepFlip === 'BEARISH' ? 15 : 0) + ($netDelta < 0 ? 10 : 0);
                    $p5Reason = "Swept Equal Highs ({$eh})";
                    break;
                }
            }
        }
        $results['inducement_ob'] = $this->formatPatternResult('inducement_ob', $configs, min(100, $p5Score), $p5Dir, $p5Reason);

        // 6. Breakout vs Trap (3-Check on Opening Range — FRESH transitions only, never repeated every bar)
        $p6Score = 0; $p6Dir = 'NEUTRAL'; $p6Reason = 'Inside OR / Neutral';
        $orH = $structure['or_high']; $orL = $structure['or_low'];
        if ($orH !== null && $orL !== null && ($bar['time_str'] ?? '') > '09:30') {
            if ($high > $orH && $close < $orH) {
                $p6Dir = 'BEARISH';
                $p6Score = 68 + ($netDelta < 0 ? 12 : 0);
                $p6Reason = 'OR High Breakout Trap (closed inside)';
            } elseif ($low < $orL && $close > $orL) {
                $p6Dir = 'BULLISH';
                $p6Score = 68 + ($netDelta > 0 ? 12 : 0);
                $p6Reason = 'OR Low Breakdown Trap (closed inside)';
            } elseif ($prev && $prev2 && $prev2['close'] <= $orH && $prev['close'] > $orH && $close > $orH && $close > $open) {
                $p6Dir = 'BULLISH';
                $p6Score = 68 + ($netDelta > 0 ? 14 : 0);
                $p6Reason = 'Fresh OR High 2-Bar Hold Breakout';
            } elseif ($prev && $prev2 && $prev2['close'] >= $orL && $prev['close'] < $orL && $close < $orL && $close < $open) {
                $p6Dir = 'BEARISH';
                $p6Score = 68 + ($netDelta < 0 ? 14 : 0);
                $p6Reason = 'Fresh OR Low 2-Bar Hold Breakdown';
            }
        }
        $results['trap_vs_breakout'] = $this->formatPatternResult('trap_vs_breakout', $configs, min(100, $p6Score), $p6Dir, $p6Reason);

        // 7. Stacked Profile (LVN + TPO Single Print + Delta Absorption)
        $p7Score = 0; $p7Dir = 'NEUTRAL'; $p7Reason = 'No stacked profile absorption';
        foreach ($profile['stacked_zones'] ?? [] as $sz) {
            if ($low <= $sz['price'] + $settings->bin_size_pts && $high >= $sz['price'] - $settings->bin_size_pts) {
                // Check absorption: aggressive sellers absorbed into bullish close, or vice versa
                if ($close > $open && ($netDelta <= 0 || $sz['bias'] === 'BULLISH')) {
                    $p7Dir = 'BULLISH';
                    $p7Score = 72 + ($sweepFlip === 'BULLISH' ? 15 : 0);
                    $p7Reason = "Stacked LVN+TPO+Delta ({$sz['price']}) Bull Abs";
                    break;
                } elseif ($close < $open && ($netDelta >= 0 || $sz['bias'] === 'BEARISH')) {
                    $p7Dir = 'BEARISH';
                    $p7Score = 72 + ($sweepFlip === 'BEARISH' ? 15 : 0);
                    $p7Reason = "Stacked LVN+TPO+Delta ({$sz['price']}) Bear Abs";
                    break;
                }
            }
        }
        $results['stacked_absorption'] = $this->formatPatternResult('stacked_absorption', $configs, min(100, $p7Score), $p7Dir, $p7Reason);

        // Aggregate Overall Weighted Score & Solo Triggers
        $bullWeightSum = 0; $bearWeightSum = 0; $totalEnabledWeight = 0;
        $activeCount = 0;
        $bestSolo = null;

        foreach ($results as $id => $r) {
            if (! $r['enabled']) {
                continue;
            }
            $totalEnabledWeight += $r['weight'];
            if ($r['active']) {
                $activeCount++;
                if ($r['direction'] === 'BULLISH') {
                    $bullWeightSum += ($r['score'] * $r['weight']);
                } elseif ($r['direction'] === 'BEARISH') {
                    $bearWeightSum += ($r['score'] * $r['weight']);
                }
            }
            if ($r['solo_triggered']) {
                if (! $bestSolo || $r['score'] > $bestSolo['score']) {
                    $bestSolo = $r;
                }
            }
        }

        $bias = 'NEUTRAL';
        $overallScore = 0;
        if ($totalEnabledWeight > 0) {
            $bullNorm = (int) round($bullWeightSum / $totalEnabledWeight);
            $bearNorm = (int) round($bearWeightSum / $totalEnabledWeight);
            // Boost overall score when >=2 patterns align in the same direction
            $alignedCount = count(array_filter($results, fn ($r) => $r['enabled'] && $r['active'] && $r['direction'] === ($bullNorm >= $bearNorm ? 'BULLISH' : 'BEARISH')));
            $confluenceBonus = $alignedCount >= 2 ? min(35, ($alignedCount - 1) * 14) : 0;

            if ($bullNorm > $bearNorm && $bullNorm > 0) {
                $bias = 'BULLISH';
                $overallScore = min(100, $bullNorm + $confluenceBonus);
            } elseif ($bearNorm > $bullNorm && $bearNorm > 0) {
                $bias = 'BEARISH';
                $overallScore = min(100, $bearNorm + $confluenceBonus);
            }
        }

        // Chop Equilibrium Veto near 50% PDH/PDL if weak score
        $inChop50 = $eq50 !== null && abs($close - $eq50) <= $settings->eq_chop_buffer_pts && $activeCount <= 1;

        // 85%+ FII/DII Institutional Gate (Stock Breadth + Options Breadth + VWAP 10-120 + Delta/CVD + Range <= 45 + Morning)
        $strictMode = (bool) ($settings->strict_mode ?? true);
        $minStk = (float) ($settings->min_stock_breadth_pct ?? 85);
        $minOpt = (float) ($settings->min_option_breadth_pct ?? 75);
        $maxRange = (float) ($settings->max_candle_range_pts ?? 45);
        $morningOnly = (bool) ($settings->morning_window_only ?? true);
        $use50Pb = (bool) ($settings->use_50pct_pullback_entry ?? true);
        $reqVwap = (bool) ($settings->require_vwap_alignment ?? true);
        $reqDelta = (bool) ($settings->require_delta_alignment ?? true);
        $minAligned = (int) ($settings->min_aligned_patterns ?? 2);

        $barTime = $bar['time_str'] ?? '';
        $timeZone = $this->classifyTimeZone($barTime);
        $candleRange = $high - $low;
        $inTimeWindow = ! $morningOnly || ($barTime >= '09:30' && $barTime <= '12:00');
        $rangeOk = $candleRange <= $maxRange;

        $fiiDir = 'NEUTRAL';
        $fiiTier4Dir = 'NEUTRAL';
        if ($breadth['has_data']) {
            if ($breadth['stk_bull'] >= $minStk && $breadth['opt_bull'] >= $minOpt) {
                $fiiDir = 'BULLISH';
            } elseif ($breadth['stk_bear'] >= $minStk && $breadth['opt_bear'] >= $minOpt) {
                $fiiDir = 'BEARISH';
            }
            if ($breadth['stk_bull'] >= 80 && $breadth['opt_bull'] >= 65) {
                $fiiTier4Dir = 'BULLISH';
            } elseif ($breadth['stk_bear'] >= 80 && $breadth['opt_bear'] >= 65) {
                $fiiTier4Dir = 'BEARISH';
            }
        }

        // Count aligned patterns per direction for Pure 7-Tech Time-Slot Tiers
        $bullPats = []; $bearPats = [];
        foreach ($results as $id => $r) {
            if ($r['enabled'] && $r['active']) {
                if ($r['direction'] === 'BULLISH') $bullPats[] = $id;
                elseif ($r['direction'] === 'BEARISH') $bearPats[] = $id;
            }
        }
        $patDir = count($bullPats) > count($bearPats) ? 'BULLISH' : (count($bearPats) > count($bullPats) ? 'BEARISH' : 'NEUTRAL');
        $patAlignedList = $patDir === 'BULLISH' ? $bullPats : ($patDir === 'BEARISH' ? $bearPats : []);
        $patCount = count($patAlignedList);

        $signalAction = 'WAIT';
        $triggerSource = 'NONE';
        $alertTier = 'NONE';

        // 1. Check DIAMOND: FII/DII 85%+ Core OR Golden-1 (09:30-10:00) Pure 7-Tech Sniper
        if ($fiiDir !== 'NEUTRAL' && $inTimeWindow && $rangeOk) {
            $isB = $fiiDir === 'BULLISH';
            $vwapDist = $isB ? ($close - $sessionVwap) : ($sessionVwap - $close);
            $vwapPass = ! $reqVwap || ($vwapDist >= 10 && $vwapDist <= 120);
            $deltaPass = ! $reqDelta || ($isB ? ($netDelta > 0 && $cvdSlope > 0) : ($netDelta < 0 && $cvdSlope < 0));
            if ($vwapPass && $deltaPass) {
                $bias = $fiiDir;
                $overallScore = max($overallScore, 92);
                $signalAction = $isB ? 'BUY_CE' : 'BUY_PE';
                $triggerSource = 'FII_DII_85';
                $alertTier = 'DIAMOND';
            }
        }

        if ($alertTier === 'NONE' && $patDir !== 'NEUTRAL' && $timeZone !== 'DEAD_ZONE') {
            $isB = $patDir === 'BULLISH';
            $vwapDist = $isB ? ($close - $sessionVwap) : ($sessionVwap - $close);
            $vwapPass = ! $reqVwap || ($vwapDist >= 10 && $vwapDist <= 120);
            $deltaPass = ! $reqDelta || ($isB ? ($netDelta > 0) : ($netDelta < 0));

            if ($vwapPass && $deltaPass) {
                $hasTrap = in_array('trap_vs_breakout', $patAlignedList, true);
                $hasStacked = in_array('stacked_absorption', $patAlignedList, true);

                if ($timeZone === 'GOLDEN_1' && ($hasTrap || $hasStacked || $patCount >= 2)) {
                    $bias = $patDir;
                    $overallScore = max($overallScore, 86);
                    $signalAction = $isB ? 'BUY_CE' : 'BUY_PE';
                    $triggerSource = 'GOLDEN_1_SNIPER';
                    $alertTier = 'DIAMOND';
                } elseif (($timeZone === 'GOLDEN_2' && $patCount >= 2) || ($timeZone === 'GOOD' && $patCount >= 1)) {
                    $bias = $patDir;
                    $overallScore = max($overallScore, 78);
                    $signalAction = $isB ? 'BUY_CE' : 'BUY_PE';
                    $triggerSource = $timeZone === 'GOLDEN_2' ? 'GOLDEN_2_WINDOW' : 'GOOD_WINDOW';
                    $alertTier = 'GOLDEN';
                } elseif ($timeZone === 'NEUTRAL' && $patCount >= 2) {
                    $bias = $patDir;
                    $overallScore = max($overallScore, 68);
                    $signalAction = $isB ? 'BUY_CE' : 'BUY_PE';
                    $triggerSource = 'NEUTRAL_CONFLUENCE';
                    $alertTier = 'SILVER';
                }
            }
        }

        // Fallback Golden for FII/DII Tier 4 (Stk>=80 + Opt>=65) outside Dead Zones
        if ($alertTier === 'NONE' && $fiiTier4Dir !== 'NEUTRAL' && $timeZone !== 'DEAD_ZONE' && $rangeOk) {
            $isB = $fiiTier4Dir === 'BULLISH';
            $vwapDist = $isB ? ($close - $sessionVwap) : ($sessionVwap - $close);
            $vwapPass = ! $reqVwap || ($vwapDist >= 10 && $vwapDist <= 120);
            $deltaPass = ! $reqDelta || ($isB ? ($netDelta > 0 && $cvdSlope > 0) : ($netDelta < 0 && $cvdSlope < 0));
            if ($vwapPass && $deltaPass) {
                $bias = $fiiTier4Dir;
                $overallScore = max($overallScore, 76);
                $signalAction = $isB ? 'BUY_CE' : 'BUY_PE';
                $triggerSource = 'FII_DII_TIER4';
                $alertTier = 'GOLDEN';
            }
        }

        if ($alertTier === 'NONE' && ($timeZone === 'DEAD_ZONE' || ($inChop50 && $overallScore < $settings->min_overall_score))) {
            $signalAction = 'VETO';
        }

        // Lead pattern name for UI & alerts
        $leadPattern = $bestSolo;
        if (! $leadPattern) {
            foreach ($results as $r) {
                if ($r['active'] && (! $leadPattern || $r['score'] > $leadPattern['score'])) {
                    $leadPattern = $r;
                }
            }
        }

        $entryPrice = $use50Pb ? round(($high + $low) / 2, 2) : $close;
        $slPts = $use50Pb ? 25 : 30;
        $slPrice = $bias === 'BULLISH' ? round($entryPrice - $slPts, 2) : ($bias === 'BEARISH' ? round($entryPrice + $slPts, 2) : null);
        $t1Price = $bias === 'BULLISH' ? round($entryPrice + 20, 2) : ($bias === 'BEARISH' ? round($entryPrice - 20, 2) : null);
        $t2Price = $bias === 'BULLISH' ? round($entryPrice + 40, 2) : ($bias === 'BEARISH' ? round($entryPrice - 40, 2) : null);

        return [
            'overall_score'     => $overallScore,
            'bias'              => $bias,
            'signal_action'     => $signalAction,
            'trigger_source'    => $triggerSource,
            'alert_tier'        => $alertTier,
            'time_zone'         => $timeZone,
            'active_count'      => $activeCount,
            'lead_pattern_id'   => $leadPattern['id'] ?? 'fii_dii_85',
            'lead_pattern_name' => $leadPattern['name'] ?? 'FII/DII Breadth+VWAP+Delta',
            'entry_price'       => $entryPrice,
            'sl_price'          => $slPrice,
            't1_price'          => $t1Price,
            't2_price'          => $t2Price,
            'patterns'          => array_values($results),
        ];
    }

    private function classifyTimeZone(string $barTime): string
    {
        if ($barTime >= '09:30' && $barTime <= '10:00') {
            return 'GOLDEN_1';
        }
        if ($barTime >= '13:05' && $barTime <= '13:30') {
            return 'GOLDEN_2';
        }
        if ($barTime >= '11:05' && $barTime <= '11:30') {
            return 'GOOD';
        }
        if (($barTime >= '10:05' && $barTime <= '10:30') || ($barTime >= '12:05' && $barTime <= '13:00') || ($barTime >= '13:35' && $barTime <= '14:00')) {
            return 'NEUTRAL';
        }
        return 'DEAD_ZONE';
    }

    private function formatPatternResult(string $id, array $configs, int $score, string $direction, string $reason): array
    {
        $cfg = $configs[$id] ?? LabSettingsService::DEFAULT_PATTERNS[$id];
        $enabled = (bool) ($cfg['enabled'] ?? true);
        $minInd = (int) ($cfg['min_individual_score'] ?? 65);
        $canSolo = (bool) ($cfg['can_trigger_solo'] ?? false);
        $active = $enabled && $score >= 50 && $direction !== 'NEUTRAL';
        $soloTriggered = $active && $canSolo && $score >= $minInd;

        return [
            'id'                   => $id,
            'name'                 => $cfg['name'],
            'short'                => $cfg['short'],
            'enabled'              => $enabled,
            'weight'               => (int) ($cfg['weight'] ?? 10),
            'min_individual_score' => $minInd,
            'can_trigger_solo'     => $canSolo,
            'active'               => $active,
            'direction'            => $active ? $direction : 'NEUTRAL',
            'score'                => $enabled ? $score : 0,
            'solo_triggered'       => $soloTriggered,
            'reason'               => $enabled ? $reason : 'Disabled in settings',
        ];
    }

    private function isPriceInZones(float $low, float $high, array $zones): bool
    {
        foreach ($zones as $z) {
            if ($low <= $z['high'] && $high >= $z['low']) {
                return true;
            }
        }
        return false;
    }

    private function resolvePreviousTradingDate(string $date): ?string
    {
        if (Schema::hasTable('nse_working_days')) {
            $prev = DB::table('nse_working_days')
                ->where('working_date', '<', $date)
                ->orderByDesc('working_date')
                ->value('working_date');
            if ($prev) {
                return $prev;
            }
        }
        $dt = Carbon::parse($date)->subDay();
        while ($dt->isWeekend()) {
            $dt->subDay();
        }
        return $dt->toDateString();
    }
}
