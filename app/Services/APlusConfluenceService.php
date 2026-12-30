<?php

namespace App\Services;

use App\Models\UnifiedAlertLog;
use Illuminate\Support\Carbon;

class APlusConfluenceService
{
    /**
     * Three independent, regime-agnostic confirmation pillars.
     * Fires A+ (2/3) or A++ (3/3) when distinct pillars align same direction within 5 minutes.
     */
    private const PILLARS = [
        'STRUCTURE' => [
            'TRADE_COCKPIT_V2' => ['BREAKOUT_CONFIRMED'],
            'CPR_INTELLIGENCE' => ['CPR_LEVEL_SUPPORT', 'CPR_LEVEL_REJECTION'],
        ],
        'REGIME' => [
            'SWITCHBOARD' => [
                'POWER_CONFLUENCE_BULL', 'POWER_CONFLUENCE_BEAR',
                'REGIME_FLIP_BULL', 'REGIME_FLIP_BEAR',
                'MAJOR_ZONE_BROKEN_BULL', 'MAJOR_ZONE_BROKEN_BEAR',
            ],
            'MARKET_STORY_MATRIX' => ['MSM_RALLY_IGNITION_FLIP', 'MSM_BEAR_BREAKDOWN_FLIP'],
        ],
        'FLOW' => [
            'V3_MACRO' => ['DUAL_CYCLE_SURGE'],
            'ORDER_FLOW_PRED' => ['5M_VOLUME_SURGE'],
            'V2_VIDEO' => ['V2_ALIGNED_REJECTION'],
        ],
    ];

    public static function pillarFor(string $source, string $alertType): ?string
    {
        $src = strtoupper($source);
        $typ = strtoupper($alertType);
        foreach (self::PILLARS as $pillar => $sources) {
            if (isset($sources[$src]) && in_array($typ, $sources[$src], true)) {
                return $pillar;
            }
        }
        return null;
    }

    /**
     * Evaluate whether a newly recorded alert completes a 2/3 or 3/3 A+ Confluence window.
     * Safe, non-blocking, idempotent (max 1 alert per date + direction + 5m bucket + pillar count).
     */
    public static function evaluateFromLog(UnifiedAlertLog $log): ?UnifiedAlertLog
    {
        if ($log->source === 'A_PLUS_CONFLUENCE') {
            return null;
        }
        if (!in_array($log->direction, ['BULLISH', 'BEARISH'], true)) {
            return null;
        }

        $date = $log->trade_date instanceof Carbon
            ? $log->trade_date->toDateString()
            : substr((string) $log->trade_date, 0, 10);

        $hm = self::extractHm($log);
        if (!$hm || $hm < '09:15' || $hm > '15:25') {
            return null;
        }

        // Check Morning Breakout Tier A pattern (09:15-09:50)
        self::evaluateMorningBreakoutTierA($log, $date, $hm);

        $pillar = self::pillarFor((string) $log->source, (string) $log->alert_type);
        if ($pillar === null) {
            return null;
        }

        $curMin = self::toMinutes($hm);
        if ($curMin === null) {
            return null;
        }

        // Check Reversal + CVD/CPR Flip Tier A pattern (09:45-15:00, non-blocking)
        self::evaluateReversalCvdFlipTierA($log, $date, $hm, $curMin);

        // Gather all qualifying same-direction alerts on the same date within ±5 min (<= curMin)
        $candidates = UnifiedAlertLog::query()
            ->where('trade_date', $date)
            ->where('symbol', $log->symbol)
            ->where('direction', $log->direction)
            ->where('source', '!=', 'A_PLUS_CONFLUENCE')
            ->whereIn('source', self::allSources())
            ->orderBy('bar_time')
            ->orderBy('id')
            ->get(['id', 'source', 'alert_type', 'bar_time', 'triggered_at', 'price', 'title']);

        $matchedPillars = [];
        foreach ($candidates as $c) {
            $cPillar = self::pillarFor((string) $c->source, (string) $c->alert_type);
            if ($cPillar === null) {
                continue;
            }
            $cHm = self::extractHm($c);
            $cMin = self::toMinutes($cHm);
            if ($cMin === null || $cMin > $curMin || ($curMin - $cMin) > 5) {
                continue;
            }
            if (!isset($matchedPillars[$cPillar])) {
                $matchedPillars[$cPillar] = [
                    'pillar' => $cPillar,
                    'source' => $c->source,
                    'alert_type' => $c->alert_type,
                    'time' => $cHm,
                    'price' => $c->price !== null ? (float) $c->price : null,
                ];
            }
        }

        $pillarCount = count($matchedPillars);
        if ($pillarCount < 2) {
            return null;
        }

        $bucketMin = intdiv($curMin, 5) * 5;
        $bucketHm = sprintf('%02d:%02d', intdiv($bucketMin, 60), $bucketMin % 60);
        $isTriple = $pillarCount >= 3;
        $alertType = $isTriple ? 'TIER_S_CONFLUENCE' : 'TIER_A_CONFLUENCE';
        $badge = $isTriple ? 'TIER S (3/3)' : 'TIER A (2/3)';
        $alertKey = "APLUS:{$date}:{$log->symbol}:{$log->direction}:{$bucketHm}:{$pillarCount}P";

        $reasons = [];
        foreach ($matchedPillars as $mp) {
            $reasons[] = "{$mp['pillar']}: {$mp['source']} {$mp['alert_type']} @{$mp['time']}";
        }

        $dirShort = $log->direction === 'BULLISH' ? 'BULL' : 'BEAR';
        return UnifiedAlertLog::createOrFirstSafe($alertKey, [
            'source' => 'A_PLUS_CONFLUENCE',
            'alert_type' => $alertType,
            'symbol' => $log->symbol,
            'trade_date' => $date,
            'timeframe' => '5m',
            'direction' => $log->direction,
            'badge' => $badge,
            'title' => "{$badge} {$dirShort} Confluence · {$hm}",
            'detail' => sprintf(
                '%d/3 independent pillars aligned %s within 5m (%s). Monitoring phase — Scalp 5–10 opt pts or trail runner.',
                $pillarCount,
                $log->direction,
                implode(' + ', array_keys($matchedPillars))
            ),
            'reasons' => $reasons,
            'price' => $log->price !== null ? (float) $log->price : null,
            'bar_time' => $hm,
            'triggered_at' => "{$date} {$hm}:00",
            'payload' => [
                'rule' => 'a_plus_confluence_v1_monitoring',
                'pillars_count' => $pillarCount,
                'pillars' => $matchedPillars,
                'bucket_5m' => $bucketHm,
            ],
        ]);
    }

    /**
     * Pattern 1: TIER_A_MORNING_BREAKOUT (09:15-09:50 IST)
     * CPR SETUP_PASS / LEVEL_SUPPORT / LEVEL_REJECTION + DOM-30 5m delta surge (>=25k) OR 5M_VOLUME_SURGE same direction within 10m.
     */
    private static function evaluateMorningBreakoutTierA(UnifiedAlertLog $log, string $date, string $hm): ?UnifiedAlertLog
    {
        if ($hm < '09:15' || $hm > '09:50') {
            return null;
        }
        $isCpr = $log->source === 'CPR_INTELLIGENCE'
            && in_array($log->alert_type, ['SETUP_PASS', 'CPR_LEVEL_SUPPORT', 'CPR_LEVEL_REJECTION', 'SPOOF_WARN'], true);
        $isVol = $log->source === 'ORDER_FLOW_PRED' && $log->alert_type === '5M_VOLUME_SURGE';
        if (!$isCpr && !$isVol) {
            return null;
        }

        $curMin = self::toMinutes($hm);
        if ($curMin === null) {
            return null;
        }

        $hasCpr = $isCpr ? $log : null;
        $hasVol = $isVol ? $log : null;

        $recent = UnifiedAlertLog::query()
            ->where('trade_date', $date)
            ->where('symbol', $log->symbol)
            ->where('direction', $log->direction)
            ->whereIn('source', ['CPR_INTELLIGENCE', 'ORDER_FLOW_PRED'])
            ->get(['id', 'source', 'alert_type', 'bar_time', 'triggered_at', 'price', 'title']);

        foreach ($recent as $r) {
            $rHm = self::extractHm($r);
            $rMin = self::toMinutes($rHm);
            if ($rMin === null || $rMin > $curMin || ($curMin - $rMin) > 10) {
                continue;
            }
            if (!$hasCpr && $r->source === 'CPR_INTELLIGENCE'
                && in_array($r->alert_type, ['SETUP_PASS', 'CPR_LEVEL_SUPPORT', 'CPR_LEVEL_REJECTION', 'SPOOF_WARN'], true)) {
                $hasCpr = $r;
            }
            if (!$hasVol && $r->source === 'ORDER_FLOW_PRED' && $r->alert_type === '5M_VOLUME_SURGE') {
                $hasVol = $r;
            }
        }

        // Also allow strong DOM-30 5m delta (>= ±25k) directly with a CPR trigger
        $domDelta = null;
        if ($hasCpr && !$hasVol) {
            $domDelta = self::getDom5mDelta($date, $log->symbol, $hm);
            $dirOk = ($log->direction === 'BULLISH' && $domDelta !== null && $domDelta >= 25000)
                || ($log->direction === 'BEARISH' && $domDelta !== null && $domDelta <= -25000);
            if (!$dirOk) {
                return null;
            }
        }
        if (!$hasCpr) {
            return null;
        }

        $bucketMin = intdiv($curMin, 15) * 15;
        $bucketHm = sprintf('%02d:%02d', intdiv($bucketMin, 60), $bucketMin % 60);
        $dirShort = $log->direction === 'BULLISH' ? 'BULL' : 'BEAR';
        $reasons = [
            "CPR: {$hasCpr->alert_type} @" . (self::extractHm($hasCpr) ?: $hm),
            $hasVol
                ? "FLOW: 5M_VOLUME_SURGE @" . (self::extractHm($hasVol) ?: $hm)
                : sprintf('DOM30 5m Δ: %+d', (int) $domDelta),
        ];

        return UnifiedAlertLog::createOrFirstSafe("TIERA_MORN:{$date}:{$log->symbol}:{$log->direction}:{$bucketHm}", [
            'source' => 'A_PLUS_CONFLUENCE',
            'alert_type' => 'TIER_A_MORNING_BREAKOUT',
            'symbol' => $log->symbol,
            'trade_date' => $date,
            'timeframe' => '5m',
            'direction' => $log->direction,
            'badge' => 'TIER A (MORNING)',
            'title' => "TIER A (MORNING) {$dirShort} Breakout · {$hm}",
            'detail' => "Morning breakout confirmed ({$log->direction}): CPR trigger + strong volume/delta surge. Monitoring phase — Scalp 5–10 opt pts or trail.",
            'reasons' => $reasons,
            'price' => $log->price !== null ? (float) $log->price : null,
            'bar_time' => $hm,
            'triggered_at' => "{$date} {$hm}:00",
            'payload' => ['pattern' => 'morning_breakout_v1', 'dom_5m_delta' => $domDelta],
        ]);
    }

    /**
     * Pattern 2: TIER_A_REVERSAL_CVD_FLIP (09:45-15:00 IST)
     * SWITCHBOARD/MSM regime flip + CPR level ABSORPTION/REJECTION OR DOM-30 CVD zero-line cross within 15m.
     */
    private static function evaluateReversalCvdFlipTierA(UnifiedAlertLog $log, string $date, string $hm, int $curMin): ?UnifiedAlertLog
    {
        if ($hm < '09:45' || $hm > '15:00') {
            return null;
        }
        $isRegimeFlip = ($log->source === 'SWITCHBOARD' && in_array($log->alert_type, [
            'REGIME_FLIP_BULL', 'REGIME_FLIP_BEAR',
            'POWER_CONFLUENCE_BULL', 'POWER_CONFLUENCE_BEAR',
            'MAJOR_ZONE_BROKEN_BULL', 'MAJOR_ZONE_BROKEN_BEAR',
        ], true)) || ($log->source === 'MARKET_STORY_MATRIX' && in_array($log->alert_type, [
            'MSM_RALLY_IGNITION_FLIP', 'MSM_BEAR_BREAKDOWN_FLIP',
        ], true));

        if (!$isRegimeFlip) {
            return null;
        }

        $recentCpr = UnifiedAlertLog::query()
            ->where('trade_date', $date)
            ->where('symbol', $log->symbol)
            ->where('direction', $log->direction)
            ->where('source', 'CPR_INTELLIGENCE')
            ->whereIn('alert_type', ['ABSORPTION', 'CPR_LEVEL_SUPPORT', 'CPR_LEVEL_REJECTION'])
            ->get(['id', 'alert_type', 'bar_time', 'triggered_at', 'title']);

        $matchedCpr = null;
        foreach ($recentCpr as $r) {
            $rHm = self::extractHm($r);
            $rMin = self::toMinutes($rHm);
            if ($rMin !== null && $rMin <= $curMin && ($curMin - $rMin) <= 15) {
                $matchedCpr = $r;
                break;
            }
        }

        $cvdFlip = self::hasCvdCrossInDirection($date, $log->symbol, $hm, $log->direction);
        if (!$matchedCpr && !$cvdFlip) {
            return null;
        }

        $bucketMin = intdiv($curMin, 15) * 15;
        $bucketHm = sprintf('%02d:%02d', intdiv($bucketMin, 60), $bucketMin % 60);
        $dirShort = $log->direction === 'BULLISH' ? 'BULL' : 'BEAR';
        $reasons = ["REGIME: {$log->source} {$log->alert_type} @{$hm}"];
        if ($matchedCpr) {
            $reasons[] = "CPR: {$matchedCpr->alert_type} @" . (self::extractHm($matchedCpr) ?: $hm);
        }
        if ($cvdFlip) {
            $reasons[] = "DOM30: CVD crossed zero {$dirShort}";
        }

        return UnifiedAlertLog::createOrFirstSafe("TIERA_REV:{$date}:{$log->symbol}:{$log->direction}:{$bucketHm}", [
            'source' => 'A_PLUS_CONFLUENCE',
            'alert_type' => 'TIER_A_REVERSAL_CVD_FLIP',
            'symbol' => $log->symbol,
            'trade_date' => $date,
            'timeframe' => '5m',
            'direction' => $log->direction,
            'badge' => 'TIER A (REV+CVD)',
            'title' => "TIER A (REV+CVD) {$dirShort} Reversal · {$hm}",
            'detail' => "Major reversal confirmed ({$log->direction}): Regime Flip + CPR Absorption / CVD zero-line cross. Monitoring phase — Scalp 5–10 opt pts or trail runner.",
            'reasons' => $reasons,
            'price' => $log->price !== null ? (float) $log->price : null,
            'bar_time' => $hm,
            'triggered_at' => "{$date} {$hm}:00",
            'payload' => ['pattern' => 'reversal_cvd_flip_v1', 'cvd_cross' => $cvdFlip, 'has_cpr' => (bool) $matchedCpr],
        ]);
    }

    private static function getDom5mDelta(string $date, string $symbol, string $hm): ?int
    {
        $min = self::toMinutes($hm);
        if ($min === null) {
            return null;
        }
        $fromMin = max(555, $min - 5);
        $fromHm = sprintf('%02d:%02d:00', intdiv($fromMin, 60), $fromMin % 60);
        $toHm = "{$hm}:59";

        foreach (['order_flow_dom_snapshots_1m', 'order_flow_dom_snapshots_1m_history'] as $tbl) {
            try {
                $sum = \Illuminate\Support\Facades\DB::table($tbl)
                    ->where('symbol', $symbol)
                    ->where('trade_date', $date)
                    ->whereBetween('minute_time', [$fromHm, $toHm])
                    ->sum('min_net_delta');
                if ($sum !== null && (int) $sum !== 0) {
                    return (int) $sum;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }
        return null;
    }

    private static function hasCvdCrossInDirection(string $date, string $symbol, string $hm, string $direction): bool
    {
        $min = self::toMinutes($hm);
        if ($min === null) {
            return false;
        }
        $fromMin = max(555, $min - 20);
        $fromHm = sprintf('%02d:%02d:00', intdiv($fromMin, 60), $fromMin % 60);
        $toHm = "{$hm}:59";

        foreach (['order_flow_dom_snapshots_1m', 'order_flow_dom_snapshots_1m_history'] as $tbl) {
            try {
                $rows = \Illuminate\Support\Facades\DB::table($tbl)
                    ->where('symbol', $symbol)
                    ->where('trade_date', $date)
                    ->whereBetween('minute_time', [$fromHm, $toHm])
                    ->orderBy('minute_time')
                    ->pluck('cvd')
                    ->all();
                if (count($rows) >= 2) {
                    $first = (float) $rows[0];
                    $last = (float) $rows[count($rows) - 1];
                    if ($direction === 'BEARISH' && $first > 0 && $last < 0) {
                        return true;
                    }
                    if ($direction === 'BULLISH' && $first < 0 && $last > 0) {
                        return true;
                    }
                    return false;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }
        return false;
    }

    private static function allSources(): array
    {
        $out = [];
        foreach (self::PILLARS as $sources) {
            foreach (array_keys($sources) as $s) {
                $out[] = $s;
            }
        }
        return array_values(array_unique($out));
    }

    private static function extractHm(UnifiedAlertLog $a): ?string
    {
        if (!empty($a->bar_time) && preg_match('/(\d{2}:\d{2})/', (string) $a->bar_time, $m)) {
            return $m[1];
        }
        return $a->triggered_at ? $a->triggered_at->format('H:i') : null;
    }

    private static function toMinutes(?string $hm): ?int
    {
        if (!$hm || !preg_match('/^(\d{2}):(\d{2})$/', $hm, $m)) {
            return null;
        }
        return ((int) $m[1]) * 60 + (int) $m[2];
    }
}
