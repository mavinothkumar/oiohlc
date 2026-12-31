<?php

namespace App\Services;

use App\Models\AlertSourceClassification;
use App\Models\UnifiedAlertLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AlertSignalAnalyzer
{
    public const PILLAR_LABELS = [
        'STRUCTURE'  => 'Structure & Macro',
        'ORDER_FLOW' => 'Order Flow & Liq.',
        'EXECUTION'  => 'Execution & Squeeze',
        'NOISE'      => 'Filtered Noise',
    ];

    private const DEFAULT_SOURCE_PILLARS = [
        'V3_MACRO'            => 'STRUCTURE',
        'MARKET_STORY_MATRIX' => 'STRUCTURE',
        'CPR_INTELLIGENCE'    => 'STRUCTURE',
        'OHL_STATUS'          => 'STRUCTURE',
        'ORDER_FLOW_PRED'     => 'ORDER_FLOW',
        'VD_PROFILE'          => 'ORDER_FLOW',
        'DOM30_TOPN'          => 'ORDER_FLOW',
        'TRADE_COCKPIT_V2'    => 'EXECUTION',
        'SELLER_PANIC'        => 'EXECUTION',
        'V2_VIDEO'            => 'EXECUTION',
    ];

    private const VERDICT_WEIGHTS = [
        'PROMOTE'         => 1.50,
        'KEEP'            => 1.00,
        'MONITOR'         => 0.35,
        'LOW_SAMPLE'      => 0.30,
        'TUNE'            => 0.20,
        'PRUNE_CANDIDATE' => 0.00,
        'NOISE_NEUTRAL'   => 0.00,
    ];

    /**
     * Analyze a collection of UnifiedAlertLog rows into a conviction meter,
     * stacked pillar breakdown, noise-filtered stream, and price confirmation states.
     *
     * Strictly read-only against market data and scorecards.
     */
    public function analyze(
        Collection $alerts,
        string $window = '15m',
        ?string $tradeDate = null,
        string $visibility = 'clean',
        ?array $preloaded = null
    ): array {
        $windowKey = $this->normalizeWindow($window);
        $windowMinutes = $this->windowToMinutes($windowKey);
        $visibility = in_array($visibility, ['clean', 'all', 'noise'], true) ? $visibility : 'clean';

        $classifications = $preloaded['classifications'] ?? $this->loadClassifications();
        $scorecardMap = $preloaded['scorecardMap'] ?? $this->loadScorecardMap();

        // Determine trade date for 1m spot price anchor checks
        $resolvedDate = $tradeDate;
        if (!$resolvedDate && $alerts->isNotEmpty()) {
            $firstDate = $alerts->first()->trade_date;
            $resolvedDate = $firstDate ? Carbon::parse($firstDate)->toDateString() : null;
        }
        $spotBars = $preloaded['spotBars'] ?? ($resolvedDate ? $this->loadSpot1mBars($resolvedDate) : []);
        $spotTimes = $preloaded['spotTimes'] ?? array_keys($spotBars);
        if (!isset($preloaded['spotTimes'])) {
            sort($spotTimes);
        }
        $latestSpotPrice = !empty($spotTimes) ? $spotBars[end($spotTimes)]['c'] : null;

        // Reference time for alert aging (explicit replay minute, live IST during today, or latest bar)
        $refMinute = $preloaded['refMinute'] ?? $this->resolveReferenceMinute($alerts, $spotTimes, $resolvedDate);

        // First pass: extract time, scorecard verdict, pillar, combo links, price state
        $enriched = [];
        $dirEvents = [];

        foreach ($alerts as $idx => $alert) {
            /** @var UnifiedAlertLog $alert */
            $source = strtoupper((string) $alert->source);
            $alertType = strtoupper((string) $alert->alert_type);
            $direction = strtoupper((string) ($alert->direction ?: 'NEUTRAL'));
            $hm = $this->extractHm($alert);
            $min = $this->hmToMin($hm);

            $cls = $this->resolveClassification($classifications, $source, $alertType);
            $sc = $this->lookupScorecard($scorecardMap, $source, $alertType, $direction);

            $verdict = $cls['verdict_override']
                ?: ($sc['verdict'] ?? ($direction === 'NEUTRAL' ? 'NOISE_NEUTRAL' : 'LOW_SAMPLE'));

            $pillar = $cls['pillar'];
            if ($direction === 'NEUTRAL' || in_array($verdict, ['NOISE_NEUTRAL', 'PRUNE_CANDIDATE'], true)) {
                $pillar = 'NOISE';
            }

            $isNoise = ($direction === 'NEUTRAL')
                || in_array($verdict, ['NOISE_NEUTRAL', 'PRUNE_CANDIDATE'], true)
                || $pillar === 'NOISE'
                || $cls['is_hidden_by_default'];

            // Age relative to reference minute
            $ageMin = ($min !== null && $refMinute !== null) ? max(0, $refMinute - $min) : null;
            $inWindow = ($windowMinutes === null) || ($ageMin !== null && $ageMin <= $windowMinutes);

            // Timing label
            $timing = match (true) {
                $ageMin === null => 'UNKNOWN',
                $ageMin <= 5     => 'FRESH',
                $ageMin <= 15    => 'ACTIVE',
                $ageMin <= 30    => 'LATE',
                $ageMin <= 60    => 'AGING',
                default          => 'EXPIRED',
            };

            // Price confirmation / invalidation check against subsequent 1m spot bars
            $priceCheck = $this->evaluatePriceState(
                $spotBars,
                $spotTimes,
                $hm,
                $direction,
                $alert->price !== null ? (float) $alert->price : null,
                $cls['invalidation_pts'],
                $cls['confirmation_pts'],
                $cls['extension_pts']
            );

            $enriched[$idx] = [
                'alert'      => $alert,
                'source'     => $source,
                'alert_type' => $alertType,
                'direction'  => $direction,
                'hm'         => $hm,
                'min'        => $min,
                'age_min'    => $ageMin,
                'in_window'  => $inWindow,
                'pillar'     => $pillar,
                'pillar_label' => self::PILLAR_LABELS[$pillar] ?? $pillar,
                'verdict'    => $verdict,
                'edge_tier'  => $this->verdictToEdgeTier($verdict),
                'is_noise'   => $isNoise,
                'is_pruned'  => $verdict === 'PRUNE_CANDIDATE',
                'is_neutral' => $direction === 'NEUTRAL' || $verdict === 'NOISE_NEUTRAL',
                'timing'     => $timing,
                'wr_30m'     => $sc['wr_30m'] ?? null,
                'avg_30m'    => $sc['avg_30m'] ?? null,
                'avg_mfe_30m' => $sc['avg_mfe_30m'] ?? null,
                'n_30m'      => $sc['n_30m'] ?? 0,
                'weight_override' => $cls['weight_multiplier'],
                'is_combo'   => false,
                'combo_with' => [],
                'price_state'  => $priceCheck['state'],
                'price_delta'  => $priceCheck['delta'],
                'price_worst'  => $priceCheck['worst'],
                'anchor_price' => $priceCheck['anchor'],
            ];

            if (!$isNoise && $min !== null && in_array($direction, ['BULLISH', 'BEARISH'], true)) {
                $dirEvents[] = [
                    'idx' => $idx,
                    'source' => $source,
                    'direction' => $direction,
                    'min' => $min,
                ];
            }
        }

        // Second pass: detect active cross-source combos (±5m, same direction, distinct sources)
        $evCount = count($dirEvents);
        for ($i = 0; $i < $evCount; $i++) {
            for ($j = $i + 1; $j < $evCount; $j++) {
                $e1 = $dirEvents[$i];
                $e2 = $dirEvents[$j];
                if (abs($e1['min'] - $e2['min']) > 5) {
                    continue;
                }
                if ($e1['direction'] !== $e2['direction'] || $e1['source'] === $e2['source']) {
                    continue;
                }
                $enriched[$e1['idx']]['is_combo'] = true;
                $enriched[$e2['idx']]['is_combo'] = true;
                if (!in_array($e2['source'], $enriched[$e1['idx']]['combo_with'], true)) {
                    $enriched[$e1['idx']]['combo_with'][] = $e2['source'];
                }
                if (!in_array($e1['source'], $enriched[$e2['idx']]['combo_with'], true)) {
                    $enriched[$e2['idx']]['combo_with'][] = $e1['source'];
                }
            }
        }

        // Third pass: compute effective weights, pillar totals, and counts
        $pillars = [];
        foreach (['STRUCTURE', 'ORDER_FLOW', 'EXECUTION'] as $pKey) {
            $pillars[$pKey] = [
                'key'               => $pKey,
                'label'             => self::PILLAR_LABELS[$pKey],
                'bull_weight'       => 0.0,
                'bear_weight'       => 0.0,
                'bull_count'        => 0,
                'bear_count'        => 0,
                'confirmed_count'   => 0,
                'invalidated_count' => 0,
                'score'             => 0,
            ];
        }

        $sourceDirCounts = []; // Diminishing returns per (source, direction) within the active window
        $totalBullW = 0.0;
        $totalBearW = 0.0;
        $totalBullC = 0;
        $totalBearC = 0;
        $confirmedCount = 0;
        $invalidatedCount = 0;
        $cleanCount = 0;
        $noiseCount = 0;
        $prunedCount = 0;
        $neutralCount = 0;
        $inWindowCount = 0;
        $activePillars = [];

        foreach ($enriched as $idx => &$item) {
            $item['impact'] = $this->computeImpact(
                $item['avg_mfe_30m'],
                $item['verdict'],
                $item['is_combo'],
                $item['price_state']
            );

            $baseW = $item['weight_override'] !== null
                ? (float) $item['weight_override']
                : (self::VERDICT_WEIGHTS[$item['verdict']] ?? 0.30);

            if ($item['is_combo']) {
                $baseW += 0.35;
            }

            $timeDecay = $this->computeTimeDecay($item['age_min'], $windowKey);
            $priceMult = $this->priceStateMultiplier($item['price_state']);

            $effectiveW = 0.0;
            if ($item['is_noise']) {
                $noiseCount++;
                if ($item['is_pruned']) {
                    $prunedCount++;
                }
                if ($item['is_neutral']) {
                    $neutralCount++;
                }
            } else {
                $cleanCount++;
                if ($item['in_window'] && in_array($item['direction'], ['BULLISH', 'BEARISH'], true)) {
                    $inWindowCount++;
                    $sdKey = $item['source'] . '|' . $item['direction'];
                    $rank = ($sourceDirCounts[$sdKey] ?? 0) + 1;
                    $sourceDirCounts[$sdKey] = $rank;

                    // Diminishing returns for repeated alerts from the same source (1.0, 0.71, 0.58, 0.50...)
                    $diminishing = 1.0 / sqrt($rank);
                    $effectiveW = round($baseW * $timeDecay * $priceMult * $diminishing, 3);

                    if ($item['price_state'] === 'CONFIRMED' || $item['price_state'] === 'EXTENDED') {
                        $confirmedCount++;
                    } elseif ($item['price_state'] === 'INVALIDATED') {
                        $invalidatedCount++;
                    }

                    $pKey = isset($pillars[$item['pillar']]) ? $item['pillar'] : 'STRUCTURE';
                    if ($item['direction'] === 'BULLISH') {
                        $pillars[$pKey]['bull_weight'] += $effectiveW;
                        $pillars[$pKey]['bull_count']++;
                        $totalBullW += $effectiveW;
                        $totalBullC++;
                    } else {
                        $pillars[$pKey]['bear_weight'] += $effectiveW;
                        $pillars[$pKey]['bear_count']++;
                        $totalBearW += $effectiveW;
                        $totalBearC++;
                    }
                    if ($item['price_state'] === 'CONFIRMED' || $item['price_state'] === 'EXTENDED') {
                        $pillars[$pKey]['confirmed_count']++;
                    } elseif ($item['price_state'] === 'INVALIDATED') {
                        $pillars[$pKey]['invalidated_count']++;
                    }
                    if ($effectiveW > 0.15) {
                        $activePillars[$pKey] = true;
                    }
                }
            }

            $item['effective_weight'] = $effectiveW;
        }
        unset($item);

        // Compute per-pillar diverging scores
        foreach ($pillars as &$p) {
            $sum = $p['bull_weight'] + $p['bear_weight'];
            $p['bull_weight'] = round($p['bull_weight'], 2);
            $p['bear_weight'] = round($p['bear_weight'], 2);
            $p['score'] = $sum > 0.05 ? (int) round((($p['bull_weight'] - $p['bear_weight']) / $sum) * 100) : 0;
        }
        unset($p);

        // Overall Conviction Score (-100..+100), Conflict Ratio & Signal Label
        $totalW = $totalBullW + $totalBearW;
        $rawScore = $totalW > 0.05 ? (int) round((($totalBullW - $totalBearW) / $totalW) * 100) : 0;
        $conflictRatio = ($totalBullW > 0.25 && $totalBearW > 0.25)
            ? round(min($totalBullW, $totalBearW) / max($totalBullW, $totalBearW), 2)
            : 0.0;

        $pillarCount = count($activePillars);
        $absScore = abs($rawScore);

        if ($totalW < 0.25) {
            $signal = 'NO_SIGNAL';
            $signalLabel = 'NO SIGNAL';
            $trustLevel = 'NONE';
        } elseif ($conflictRatio >= 0.65 && $absScore < 35) {
            $signal = 'CONFLICT_CHOP';
            $signalLabel = 'CONFLICT / CHOP';
            $trustLevel = 'LOW';
        } elseif ($rawScore >= 60 && $pillarCount >= 2 && $totalBullW >= 1.2) {
            $signal = 'STRONG_BUY';
            $signalLabel = 'STRONG BUY';
            $trustLevel = $pillarCount >= 3 ? 'HIGH' : 'MODERATE';
        } elseif ($rawScore >= 25) {
            $signal = 'LEAN_BUY';
            $signalLabel = 'LEAN BUY';
            $trustLevel = $pillarCount >= 2 ? 'MODERATE' : 'LOW';
        } elseif ($rawScore <= -60 && $pillarCount >= 2 && $totalBearW >= 1.2) {
            $signal = 'STRONG_SELL';
            $signalLabel = 'STRONG SELL';
            $trustLevel = $pillarCount >= 3 ? 'HIGH' : 'MODERATE';
        } elseif ($rawScore <= -25) {
            $signal = 'LEAN_SELL';
            $signalLabel = 'LEAN SELL';
            $trustLevel = $pillarCount >= 2 ? 'MODERATE' : 'LOW';
        } else {
            $signal = 'CONFLICT_CHOP';
            $signalLabel = 'MIXED / NEUTRAL';
            $trustLevel = 'LOW';
        }

        // Format enriched alert rows and apply visibility filter
        $rows = [];
        foreach ($enriched as $item) {
            if ($visibility === 'clean' && $item['is_noise']) {
                continue;
            }
            if ($visibility === 'noise' && !$item['is_noise']) {
                continue;
            }

            $arr = $item['alert']->toArray();
            $arr['analysis'] = [
                'pillar'       => $item['pillar'],
                'pillar_label' => $item['pillar_label'],
                'verdict'      => $item['verdict'],
                'edge_tier'    => $item['edge_tier'],
                'impact'       => $item['impact'],
                'timing'       => $item['timing'],
                'age_min'      => $item['age_min'],
                'in_window'    => $item['in_window'],
                'is_noise'     => $item['is_noise'],
                'is_combo'     => $item['is_combo'],
                'combo_with'   => $item['combo_with'],
                'wr_30m'       => $item['wr_30m'],
                'avg_30m'      => $item['avg_30m'],
                'avg_mfe_30m'  => $item['avg_mfe_30m'],
                'n_30m'        => $item['n_30m'],
                'price_state'  => $item['price_state'],
                'price_delta'  => $item['price_delta'],
                'price_worst'  => $item['price_worst'],
                'anchor_price' => $item['anchor_price'],
                'weight'       => $item['effective_weight'],
            ];
            $rows[] = $arr;
        }

        return [
            'rows' => $rows,
            'analysis' => [
                'window'          => $windowKey,
                'visibility'      => $visibility,
                'reference_time'  => $refMinute !== null ? sprintf('%02d:%02d', intdiv($refMinute, 60), $refMinute % 60) : null,
                'latest_spot'     => $latestSpotPrice !== null ? round($latestSpotPrice, 2) : null,
                'score'           => $rawScore,
                'signal'          => $signal,
                'signal_label'    => $signalLabel,
                'trust_level'     => $trustLevel,
                'pillar_agree'    => $pillarCount,
                'conflict_ratio'  => $conflictRatio,
                'bull_weight'     => round($totalBullW, 2),
                'bear_weight'     => round($totalBearW, 2),
                'bull_count'      => $totalBullC,
                'bear_count'      => $totalBearC,
                'pillars'         => array_values($pillars),
                'counts'          => [
                    'total'        => count($enriched),
                    'visible'      => count($rows),
                    'clean'        => $cleanCount,
                    'noise_hidden' => $noiseCount,
                    'pruned'       => $prunedCount,
                    'neutral'      => $neutralCount,
                    'in_window'    => $inWindowCount,
                    'confirmed'    => $confirmedCount,
                    'invalidated'  => $invalidatedCount,
                ],
            ],
        ];
    }

    public function defaultSourcePillars(): array
    {
        return self::DEFAULT_SOURCE_PILLARS;
    }

    /**
     * Zero-lookahead replay backtest of the aggregate Conviction Meter across given trade dates.
     */
    public function backtestMeter(array $dates, string $window = '15m', int $stepMin = 5): array
    {
        $windowKey = $this->normalizeWindow($window);
        $stepMin = max(5, min(30, $stepMin));
        $classifications = $this->loadClassifications();
        $scorecardMap = $this->loadScorecardMap();

        $bucketOrder = ['STRONG_BUY', 'LEAN_BUY', 'CONFLICT_CHOP', 'LEAN_SELL', 'STRONG_SELL', 'NO_SIGNAL'];
        $buckets = [];
        foreach ($bucketOrder as $bKey) {
            $buckets[$bKey] = [
                'signal' => $bKey,
                'count'  => 0,
                'w5' => 0, 'n5' => 0, 's5' => 0.0,
                'w15' => 0, 'n15' => 0, 's15' => 0.0,
                'w30' => 0, 'n30' => 0, 's30' => 0.0,
                'nmfe' => 0, 'smfe' => 0.0, 'smae' => 0.0,
            ];
        }

        $samples = [];
        $totalPoints = 0;

        foreach ($dates as $date) {
            $allBars = $this->loadSpot1mBars($date);
            if (empty($allBars)) {
                continue;
            }
            $allTimes = array_keys($allBars);
            sort($allTimes);
            $timeIdx = array_flip($allTimes);
            $barCount = count($allTimes);

            $dayAlerts = UnifiedAlertLog::whereDate('trade_date', $date)
                ->orderBy('id')
                ->get()
                ->map(function (UnifiedAlertLog $a) {
                    $a->setAttribute('_replay_min', $this->hmToMin($this->extractHm($a)));
                    return $a;
                })
                ->filter(fn (UnifiedAlertLog $a) => $a->getAttribute('_replay_min') !== null)
                ->values();

            if ($dayAlerts->isEmpty()) {
                continue;
            }

            // Replay from 09:20 (560) to 15:25 (925)
            for ($tMin = 560; $tMin <= 925; $tMin += $stepMin) {
                $hm = sprintf('%02d:%02d', intdiv($tMin, 60), $tMin % 60);
                // Find spot index at or before hm
                $idx = $timeIdx[$hm] ?? null;
                if ($idx === null) {
                    for ($i = $barCount - 1; $i >= 0; $i--) {
                        if ($allTimes[$i] <= $hm) {
                            $idx = $i;
                            break;
                        }
                    }
                }
                if ($idx === null) {
                    continue;
                }

                // Strictly slice alerts & spot bars up to tMin (zero look-ahead)
                $sliceAlerts = $dayAlerts->filter(fn (UnifiedAlertLog $a) => (int) $a->getAttribute('_replay_min') <= $tMin)->values();
                if ($sliceAlerts->isEmpty()) {
                    continue;
                }

                $sliceTimes = array_slice($allTimes, 0, $idx + 1);
                $sliceBars = array_intersect_key($allBars, array_flip($sliceTimes));

                $res = $this->analyze($sliceAlerts, $windowKey, $date, 'clean', [
                    'classifications' => $classifications,
                    'scorecardMap'    => $scorecardMap,
                    'spotBars'        => $sliceBars,
                    'spotTimes'       => $sliceTimes,
                    'refMinute'       => $tMin,
                ]);
                $an = $res['analysis'];
                $sig = $an['signal'];
                if (!isset($buckets[$sig])) {
                    continue;
                }

                $entry = $allBars[$allTimes[$idx]]['c'];
                $dirSign = in_array($sig, ['STRONG_BUY', 'LEAN_BUY'], true)
                    ? 1.0
                    : (in_array($sig, ['STRONG_SELL', 'LEAN_SELL'], true) ? -1.0 : 0.0);

                $f5 = ($idx + 5 < $barCount) ? round($allBars[$allTimes[$idx + 5]]['c'] - $entry, 2) : null;
                $f15 = ($idx + 15 < $barCount) ? round($allBars[$allTimes[$idx + 15]]['c'] - $entry, 2) : null;
                $f30 = ($idx + 30 < $barCount) ? round($allBars[$allTimes[$idx + 30]]['c'] - $entry, 2) : null;

                $b = &$buckets[$sig];
                $b['count']++;
                $totalPoints++;

                if ($dirSign !== 0.0) {
                    if ($f5 !== null) {
                        $sf5 = $dirSign * $f5;
                        $b['n5']++; $b['s5'] += $sf5;
                        if ($sf5 > 0) $b['w5']++;
                    }
                    if ($f15 !== null) {
                        $sf15 = $dirSign * $f15;
                        $b['n15']++; $b['s15'] += $sf15;
                        if ($sf15 > 0) $b['w15']++;
                    }
                    if ($f30 !== null) {
                        $sf30 = $dirSign * $f30;
                        $b['n30']++; $b['s30'] += $sf30;
                        if ($sf30 > 0) $b['w30']++;
                    }
                    $end = min($barCount - 1, $idx + 30);
                    if ($end > $idx) {
                        $best = -99999.0;
                        $worst = 99999.0;
                        for ($k = $idx + 1; $k <= $end; $k++) {
                            $bar = $allBars[$allTimes[$k]];
                            $fav = $dirSign > 0 ? ($bar['h'] - $entry) : ($entry - $bar['l']);
                            $adv = $dirSign > 0 ? ($bar['l'] - $entry) : ($entry - $bar['h']);
                            if ($fav > $best) $best = $fav;
                            if ($adv < $worst) $worst = $adv;
                        }
                        $b['nmfe']++;
                        $b['smfe'] += $best;
                        $b['smae'] += $worst;
                    }
                } else {
                    // For CHOP / NO_SIGNAL, track unsigned absolute move at 15m/30m to verify chop vs trend
                    if ($f5 !== null) { $b['n5']++; $b['s5'] += abs($f5); }
                    if ($f15 !== null) { $b['n15']++; $b['s15'] += abs($f15); }
                    if ($f30 !== null) { $b['n30']++; $b['s30'] += abs($f30); }
                }
                unset($b);

                if (in_array($sig, ['STRONG_BUY', 'LEAN_BUY', 'STRONG_SELL', 'LEAN_SELL'], true) || count($samples) < 40) {
                    $samples[] = [
                        'trade_date' => $date,
                        'time'       => $hm,
                        'signal'     => $sig,
                        'score'      => $an['score'],
                        'trust'      => $an['trust_level'],
                        'bull_count' => $an['bull_count'],
                        'bear_count' => $an['bear_count'],
                        'spot'       => round($entry, 2),
                        'f5'         => $f5 !== null ? round(($dirSign ?: 1.0) * $f5, 1) : null,
                        'f15'        => $f15 !== null ? round(($dirSign ?: 1.0) * $f15, 1) : null,
                        'f30'        => $f30 !== null ? round(($dirSign ?: 1.0) * $f30, 1) : null,
                    ];
                }
            }
        }

        $formattedBuckets = [];
        foreach ($buckets as $b) {
            $isDir = in_array($b['signal'], ['STRONG_BUY', 'LEAN_BUY', 'STRONG_SELL', 'LEAN_SELL'], true);
            $formattedBuckets[] = [
                'signal'      => $b['signal'],
                'is_directional' => $isDir,
                'count'       => $b['count'],
                'n5'          => $b['n5'],
                'wr5'         => ($isDir && $b['n5'] > 0) ? round($b['w5'] / $b['n5'] * 100, 1) : null,
                'avg5'        => $b['n5'] > 0 ? round($b['s5'] / $b['n5'], 1) : null,
                'n15'         => $b['n15'],
                'wr15'        => ($isDir && $b['n15'] > 0) ? round($b['w15'] / $b['n15'] * 100, 1) : null,
                'avg15'       => $b['n15'] > 0 ? round($b['s15'] / $b['n15'], 1) : null,
                'n30'         => $b['n30'],
                'wr30'        => ($isDir && $b['n30'] > 0) ? round($b['w30'] / $b['n30'] * 100, 1) : null,
                'avg30'       => $b['n30'] > 0 ? round($b['s30'] / $b['n30'], 1) : null,
                'avg_mfe30'   => $b['nmfe'] > 0 ? round($b['smfe'] / $b['nmfe'], 1) : null,
                'avg_mae30'   => $b['nmfe'] > 0 ? round($b['smae'] / $b['nmfe'], 1) : null,
            ];
        }

        return [
            'window'       => $windowKey,
            'step_min'     => $stepMin,
            'dates'        => $dates,
            'total_points' => $totalPoints,
            'buckets'      => $formattedBuckets,
            'samples'      => array_slice(array_reverse($samples), 0, 80),
        ];
    }

    private function normalizeWindow(string $window): string
    {
        return match (strtolower(trim($window))) {
            '15', '15m'             => '15m',
            '30', '30m'             => '30m',
            '60', '60m', '1h', '1hr' => '1h',
            'session', 'all', 'day', 'full' => 'session',
            default => '15m',
        };
    }

    private function windowToMinutes(string $windowKey): ?int
    {
        return match ($windowKey) {
            '15m'     => 15,
            '30m'     => 30,
            '1h'      => 60,
            'session' => null,
            default   => 15,
        };
    }

    private function computeTimeDecay(?int $ageMin, string $windowKey): float
    {
        if ($ageMin === null) {
            return 0.50;
        }
        if ($windowKey === 'session') {
            // In full-session accumulation mode, keep earlier valid signals meaningfully weighted
            return match (true) {
                $ageMin <= 30  => 1.00,
                $ageMin <= 90  => 0.85,
                $ageMin <= 180 => 0.70,
                default        => 0.55,
            };
        }
        if ($windowKey === '1h') {
            return match (true) {
                $ageMin <= 15 => 1.00,
                $ageMin <= 30 => 0.80,
                $ageMin <= 60 => 0.55,
                default       => 0.00,
            };
        }
        return match (true) {
            $ageMin <= 5  => 1.00,
            $ageMin <= 15 => 0.75,
            $ageMin <= 30 => 0.45,
            default       => 0.00,
        };
    }

    private function priceStateMultiplier(string $state): float
    {
        return match ($state) {
            'CONFIRMED'   => 1.25, // Price followed through & held anchor level
            'HOLDING'     => 1.00, // Still holding anchor level
            'PENDING'     => 0.90, // Too fresh for follow-through bar
            'EXTENDED'    => 0.75, // Valid move, slight caution against chasing late
            'INVALIDATED' => 0.10, // Anchor level broken decisively -> heavily discounted
            default       => 0.85,
        };
    }

    private function verdictToEdgeTier(string $verdict): string
    {
        return match ($verdict) {
            'PROMOTE' => 'A+',
            'KEEP'    => 'B',
            'MONITOR', 'LOW_SAMPLE' => 'C',
            'TUNE'    => 'TUNE',
            'PRUNE_CANDIDATE', 'NOISE_NEUTRAL' => 'NOISE',
            default   => 'C',
        };
    }

    private function computeImpact(?float $avgMfe, string $verdict, bool $isCombo, string $priceState): string
    {
        if (in_array($verdict, ['NOISE_NEUTRAL', 'PRUNE_CANDIDATE'], true)) {
            return 'LOW';
        }
        if ($priceState === 'INVALIDATED') {
            return 'LOW';
        }
        $score = 0;
        if ($avgMfe !== null) {
            if ($avgMfe >= 35) $score += 3;
            elseif ($avgMfe >= 20) $score += 2;
            elseif ($avgMfe >= 10) $score += 1;
        } elseif ($verdict === 'PROMOTE') {
            $score += 2;
        } elseif ($verdict === 'KEEP') {
            $score += 1;
        }
        if ($isCombo) $score += 2;
        if ($priceState === 'CONFIRMED') $score += 1;

        return match (true) {
            $score >= 4 => 'CRITICAL',
            $score >= 3 => 'HIGH',
            $score >= 1 => 'MEDIUM',
            default     => 'LOW',
        };
    }

    private function evaluatePriceState(
        array $spotBars,
        array $spotTimes,
        ?string $hm,
        string $direction,
        ?float $alertPrice,
        float $invalidationPts,
        float $confirmationPts,
        float $extensionPts
    ): array {
        if (!in_array($direction, ['BULLISH', 'BEARISH'], true) || empty($spotTimes) || !$hm) {
            return ['state' => 'NA', 'delta' => null, 'worst' => null, 'anchor' => $alertPrice];
        }

        // Find the alert bar (or first bar at/after alert time)
        $startIdx = null;
        foreach ($spotTimes as $i => $t) {
            if ($t >= $hm) {
                $startIdx = $i;
                break;
            }
        }
        if ($startIdx === null) {
            return ['state' => 'PENDING', 'delta' => null, 'worst' => null, 'anchor' => $alertPrice];
        }

        $bar = $spotBars[$spotTimes[$startIdx]];
        $anchor = $bar['c'];
        $sign = $direction === 'BULLISH' ? 1.0 : -1.0;

        $lastIdx = count($spotTimes) - 1;
        if ($lastIdx <= $startIdx) {
            return ['state' => 'PENDING', 'delta' => 0.0, 'worst' => 0.0, 'anchor' => round($anchor, 2)];
        }

        // Check subsequent bars for invalidation (breaking anchor level) and follow-through
        $worstAdv = 0.0;
        $bestFav = 0.0;
        $invalidated = false;

        // Evaluate using the anchor candle's extreme for absorption protection when available
        $invalRef = $direction === 'BULLISH' ? min($anchor, $bar['l']) : max($anchor, $bar['h']);

        for ($k = $startIdx + 1; $k <= $lastIdx; $k++) {
            $b = $spotBars[$spotTimes[$k]];
            $fav = $direction === 'BULLISH' ? ($b['h'] - $anchor) : ($anchor - $b['l']);
            $adv = $direction === 'BULLISH' ? ($b['l'] - $invalRef) : ($invalRef - $b['h']);
            if ($fav > $bestFav) $bestFav = $fav;
            if ($adv < $worstAdv) $worstAdv = $adv;

            if ($adv <= -abs($invalidationPts)) {
                $invalidated = true;
            }
        }

        $currentClose = $spotBars[$spotTimes[$lastIdx]]['c'];
        $delta = round($sign * ($currentClose - $anchor), 2);
        $worstAdv = round($worstAdv, 2);

        if ($invalidated) {
            return ['state' => 'INVALIDATED', 'delta' => $delta, 'worst' => $worstAdv, 'anchor' => round($anchor, 2)];
        }
        if ($delta >= $extensionPts || ($bestFav >= $extensionPts && $delta >= $confirmationPts)) {
            return ['state' => 'EXTENDED', 'delta' => $delta, 'worst' => $worstAdv, 'anchor' => round($anchor, 2)];
        }
        if ($delta >= $confirmationPts || $bestFav >= $confirmationPts * 1.5) {
            return ['state' => 'CONFIRMED', 'delta' => $delta, 'worst' => $worstAdv, 'anchor' => round($anchor, 2)];
        }
        return ['state' => 'HOLDING', 'delta' => $delta, 'worst' => $worstAdv, 'anchor' => round($anchor, 2)];
    }

    private function resolveReferenceMinute(Collection $alerts, array $spotTimes, ?string $resolvedDate): ?int
    {
        $nowIst = Carbon::now('Asia/Kolkata');
        $todayIst = $nowIst->toDateString();
        $nowHm = $nowIst->format('H:i');

        // During live market hours on today's date, age relative to current IST clock
        if ($resolvedDate === $todayIst && $nowHm >= '09:15' && $nowHm <= '15:40') {
            return $this->hmToMin($nowHm);
        }

        // Otherwise age relative to latest available spot bar or latest alert time on that date
        $maxMin = null;
        if (!empty($spotTimes)) {
            $maxMin = $this->hmToMin(end($spotTimes));
        }
        foreach ($alerts as $a) {
            $m = $this->hmToMin($this->extractHm($a));
            if ($m !== null && ($maxMin === null || $m > $maxMin)) {
                $maxMin = $m;
            }
        }
        return $maxMin;
    }

    private function extractHm(UnifiedAlertLog $a): ?string
    {
        if (!empty($a->bar_time) && preg_match('/(\d{2}:\d{2})/', (string) $a->bar_time, $m)) {
            return $m[1];
        }
        return $a->triggered_at ? $a->triggered_at->format('H:i') : null;
    }

    private function hmToMin(?string $hm): ?int
    {
        if (!$hm || !preg_match('/^(\d{2}):(\d{2})$/', $hm, $m)) {
            return null;
        }
        return ((int) $m[1]) * 60 + (int) $m[2];
    }

    private function loadClassifications(): array
    {
        try {
            if (!Schema::hasTable('alert_source_classifications')) {
                return [];
            }
            $rows = AlertSourceClassification::where('is_active', true)->get();
            $map = [];
            foreach ($rows as $r) {
                $key = strtoupper($r->source) . '|' . strtoupper($r->alert_type ?: '*');
                $map[$key] = [
                    'pillar'               => strtoupper($r->pillar ?: 'STRUCTURE'),
                    'verdict_override'     => $r->verdict_override ? strtoupper($r->verdict_override) : null,
                    'weight_multiplier'    => $r->weight_multiplier !== null ? (float) $r->weight_multiplier : null,
                    'invalidation_pts'     => (float) ($r->invalidation_pts ?? 12.0),
                    'confirmation_pts'     => (float) ($r->confirmation_pts ?? 6.0),
                    'extension_pts'        => (float) ($r->extension_pts ?? 25.0),
                    'is_hidden_by_default' => (bool) $r->is_hidden_by_default,
                ];
            }
            return $map;
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function resolveClassification(array $map, string $source, string $alertType): array
    {
        if (isset($map["{$source}|{$alertType}"])) {
            return $map["{$source}|{$alertType}"];
        }
        if (isset($map["{$source}|*"])) {
            return $map["{$source}|*"];
        }
        return [
            'pillar'               => self::DEFAULT_SOURCE_PILLARS[$source] ?? 'STRUCTURE',
            'verdict_override'     => null,
            'weight_multiplier'    => null,
            'invalidation_pts'     => 12.0,
            'confirmation_pts'     => 6.0,
            'extension_pts'        => 25.0,
            'is_hidden_by_default' => false,
        ];
    }

    private function loadScorecardMap(): array
    {
        try {
            if (!Schema::hasTable('alert_daily_scorecards')) {
                return [];
            }
            $rows = DB::table('alert_daily_scorecards')
                ->where('is_combo', 0)
                ->selectRaw('
                    source,
                    alert_type,
                    direction,
                    SUM(total_count) as total_count,
                    SUM(n_30m) as n30,
                    SUM(win_30m) as w30,
                    ROUND(SUM(win_30m) * 100.0 / NULLIF(SUM(n_30m), 0), 1) as wr30,
                    ROUND(SUM(COALESCE(avg_30m, 0) * n_30m) / NULLIF(SUM(n_30m), 0), 1) as avg30,
                    ROUND(SUM(COALESCE(avg_mfe_30m, 0) * scored_count) / NULLIF(SUM(scored_count), 0), 1) as avg_mfe30,
                    ROUND(SUM(COALESCE(avg_15m, 0) * n_15m) / NULLIF(SUM(n_15m), 0), 1) as avg15,
                    ROUND(SUM(win_15m) * 100.0 / NULLIF(SUM(n_15m), 0), 1) as wr15
                ')
                ->groupBy('source', 'alert_type', 'direction')
                ->get();

            $map = [];
            foreach ($rows as $r) {
                $total = (int) $r->total_count;
                $n30 = (int) $r->n30;
                $wr15 = $r->wr15 !== null ? (float) $r->wr15 : null;
                $wr30 = $r->wr30 !== null ? (float) $r->wr30 : null;
                $avg30 = $r->avg30 !== null ? (float) $r->avg30 : null;
                $dir = strtoupper((string) $r->direction);

                $verdict = match (true) {
                    $dir === 'NEUTRAL' && $total >= 20                          => 'NOISE_NEUTRAL',
                    $dir === 'NEUTRAL'                                          => 'NOISE_NEUTRAL',
                    $n30 < 2                                                    => 'LOW_SAMPLE',
                    $wr30 !== null && $wr30 >= 75 && ($avg30 ?? 0) >= 15        => 'PROMOTE',
                    $wr30 !== null && $wr30 >= 60 && ($avg30 ?? 0) >= 5         => 'KEEP',
                    $wr30 !== null && $wr30 <= 35 && ($avg30 ?? 0) <= -5 && $n30 >= 5 => 'PRUNE_CANDIDATE',
                    $wr15 !== null && $wr15 < 50 && ($wr30 ?? 50) < 50          => 'TUNE',
                    default                                                     => 'MONITOR',
                };

                $key = strtoupper($r->source) . '|' . strtoupper($r->alert_type) . '|' . $dir;
                $map[$key] = [
                    'verdict'     => $verdict,
                    'n_30m'       => $n30,
                    'wr_30m'      => $wr30,
                    'avg_30m'     => $avg30,
                    'avg_mfe_30m' => $r->avg_mfe30 !== null ? (float) $r->avg_mfe30 : null,
                ];
            }
            return $map;
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function lookupScorecard(array $map, string $source, string $alertType, string $direction): ?array
    {
        return $map["{$source}|{$alertType}|{$direction}"] ?? null;
    }

    private function loadSpot1mBars(string $date): array
    {
        $bars = [];
        try {
            foreach (['ohlc_quotes', 'ohlc_quotes_history'] as $tbl) {
                if (!Schema::hasTable($tbl)) {
                    continue;
                }
                $rows = DB::table($tbl)
                    ->selectRaw('TIME(ts_at) as t, open, high, low, close')
                    ->where('instrument_key', 'NSE_INDEX|Nifty 50')
                    ->where('instrument_type', 'INDEX')
                    ->where('ts_at', '>=', "{$date} 09:15:00")
                    ->where('ts_at', '<=', "{$date} 15:40:00")
                    ->orderBy('ts_at', 'asc')
                    ->get();
                if ($rows->isNotEmpty()) {
                    foreach ($rows as $r) {
                        $hm = substr((string) $r->t, 0, 5);
                        if (!isset($bars[$hm])) {
                            $bars[$hm] = [
                                'o' => (float) $r->open,
                                'h' => (float) $r->high,
                                'l' => (float) $r->low,
                                'c' => (float) $r->close,
                            ];
                        }
                    }
                    break;
                }
            }
        } catch (\Throwable $e) {
            return [];
        }
        return $bars;
    }
}
