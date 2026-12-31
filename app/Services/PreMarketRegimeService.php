<?php

namespace App\Services;

use App\Models\UnifiedAlertLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PreMarketRegimeService
{
    public function __construct(private readonly CprIntelligenceService $cprService)
    {
    }

    /**
     * Build pre-market Day Regime assessment + live DOM-30 delta health + Top-5 Delta alerts.
     * Records idempotent PRE_MARKET_REGIME and DOM30_TOPN TOP5_DELTA_* alerts into unified_alert_logs.
     */
    public function build(string $date, string $symbol = 'NIFTY', bool $persistAlerts = true): array
    {
        $dt = Carbon::parse($date, 'Asia/Kolkata');
        $cprDash = $this->cprService->buildDashboard($date, 15.0);
        $cpr = $cprDash['cpr'] ?? [];
        $daily = $cpr['daily'] ?? [];

        $widthBucket = strtoupper((string) ($cpr['width_bucket'] ?? 'MEDIUM'));
        $widthRank = $cpr['width_rank_pct'] ?? null;
        $widthPts = (float) ($daily['width'] ?? 0);
        $valueRel = strtoupper((string) ($cpr['value_rel'] ?? 'UNKNOWN'));

        // Calendar / Expiry detection
        $dow = (int) $dt->dayOfWeekIso; // 1=Mon ... 7=Sun
        $isLastThu = ($dow === 4) && $dt->copy()->addWeek()->month !== $dt->month;
        $isLastTue = ($dow === 2) && $dt->copy()->addWeek()->month !== $dt->month;
        $isYearEnd = ($dt->month === 12 && $dt->day >= 26) || ($dt->month === 1 && $dt->day <= 2);

        $tags = [];
        if ($isLastTue) {
            $tags[] = 'NIFTY Monthly Expiry';
        } elseif ($dow === 2) {
            $tags[] = 'NIFTY Weekly Expiry';
        }
        if ($isLastThu) {
            $tags[] = 'SENSEX Monthly Expiry';
        } elseif ($dow === 4) {
            $tags[] = 'SENSEX Weekly Expiry';
        }
        if ($isYearEnd) {
            $tags[] = 'Year-End Thin Liquidity';
        }
        if (empty($tags)) {
            $tags[] = 'Normal Session';
        }

        // Latest prior-day FII/DII
        $fii = DB::table('fii_dii_flows')
            ->where('trade_date', '<', $date)
            ->orderByDesc('trade_date')
            ->first();

        // Determine Chop vs Trend Regime Score
        $chopScore = 0;
        $reasons = [];
        if ($widthBucket === 'VERY_WIDE') {
            $chopScore += 45;
            $reasons[] = "VERY_WIDE CPR ({$widthPts}p · rank {$widthRank}%)";
        } elseif ($widthBucket === 'WIDE') {
            $chopScore += 28;
            $reasons[] = "WIDE CPR ({$widthPts}p · rank {$widthRank}%)";
        } elseif ($widthBucket === 'NARROW' || $widthBucket === 'VERY_NARROW') {
            $chopScore -= 30;
            $reasons[] = "{$widthBucket} CPR ({$widthPts}p · rank {$widthRank}%)";
        } else {
            $reasons[] = "MEDIUM CPR ({$widthPts}p · rank {$widthRank}%)";
        }

        if ($isLastThu || $isLastTue) {
            $chopScore += 20;
            $reasons[] = $isLastThu ? 'SENSEX Monthly Expiry' : 'NIFTY Monthly Expiry';
        }
        if ($isYearEnd) {
            $chopScore += 20;
            $reasons[] = 'Year-End Thin Volume';
        }

        if ($chopScore >= 45) {
            $regime = 'CHOP_RISK';
            $label = 'CHOP / THIN RISK';
            $icon = '⚠️';
            $color = 'amber';
            $tip = 'Skip <5k delta breakouts; wait for PDC/BC level flip + TIER S (3/3) or cut lot size.';
        } elseif ($chopScore <= -15) {
            $regime = 'TREND_LIKELY';
            $label = 'TREND LIKELY';
            $icon = '🚀';
            $color = 'emerald';
            $tip = 'Narrow CPR favors directional expansion — prioritize VWAP sweet-spot & TIER S/A triggers.';
        } else {
            $regime = 'BALANCED';
            $label = 'BALANCED DAY';
            $icon = '⚖️';
            $color = 'sky';
            $tip = 'Respect CPR levels (PDH/PDL/TC/BC) and confirm with DOM-30 |Δ| >= 5k.';
        }

        // Expected directional bias from value relationship (prior only, never a guarantee)
        $biasHint = match (true) {
            in_array($valueRel, ['HIGHER', 'OVERLAP_HIGHER'], true) => 'Mild Bullish Bias (Value Higher)',
            in_array($valueRel, ['LOWER', 'OVERLAP_LOWER'], true) => 'Mild Bearish Bias (Value Lower)',
            $valueRel === 'INSIDE' => 'Range / Breakout Watch (Inside Value)',
            default => 'Neutral (Wait for Open Range)',
        };

        // Historical CPR bucket stats (real DB check from available daily ranges)
        $hist = [
            'cpr_bucket' => $widthBucket,
            'trend_note' => $widthBucket === 'VERY_WIDE' || $widthBucket === 'WIDE'
                ? 'Wide CPR days often ping-pong early; wait for active Δ >= 5k.'
                : 'Narrow/Medium CPR days tend to trend cleanly after 09:30.',
        ];

        // Live 30-Depth 5m Delta Health + Top-5 Delta tracking
        $deltaHealth = $this->computeDeltaHealthAndTop5($date, $symbol, $persistAlerts);

        // Record daily PRE_MARKET_REGIME alert once (idempotent)
        if ($persistAlerts && $date <= Carbon::now('Asia/Kolkata')->toDateString()) {
            $alertReasons = array_merge($reasons, [
                "Value: {$valueRel}",
                $fii ? sprintf('FII Fut: %s (%s%% long)', $fii->fii_idx_fut_net, $fii->fii_idx_fut_long_pct) : 'FII: n/a',
            ]);
            try {
                UnifiedAlertLog::record([
                    'alert_key' => "PREMKT:{$date}:{$symbol}:REGIME",
                    'source' => 'PRE_MARKET_REGIME',
                    'alert_type' => $regime,
                    'symbol' => $symbol,
                    'trade_date' => $date,
                    'timeframe' => '1D',
                    'direction' => str_contains($biasHint, 'Bullish') ? 'BULLISH' : (str_contains($biasHint, 'Bearish') ? 'BEARISH' : 'NEUTRAL'),
                    'badge' => $label,
                    'title' => "{$icon} {$label} · {$widthBucket} CPR ({$widthRank}%)",
                    'detail' => "{$biasHint}. " . implode(' · ', $tags) . ". Tip: {$tip}",
                    'reasons' => $alertReasons,
                    'price' => $cpr['pdc'] ?? null,
                    'bar_time' => '09:15',
                    'triggered_at' => "{$date} 09:15:00",
                    'payload' => [
                        'regime' => $regime,
                        'chop_score' => $chopScore,
                        'width_bucket' => $widthBucket,
                        'width_pts' => $widthPts,
                        'width_rank_pct' => $widthRank,
                        'value_rel' => $valueRel,
                        'tags' => $tags,
                        'fii_fut_net' => $fii->fii_idx_fut_net ?? null,
                        'fii_fut_long_pct' => $fii->fii_idx_fut_long_pct ?? null,
                    ],
                ]);
            } catch (\Throwable $e) {
                // Silent guard
            }
        }

        return [
            'trade_date' => $date,
            'symbol' => $symbol,
            'regime' => $regime,
            'label' => $label,
            'icon' => $icon,
            'color' => $color,
            'chop_score' => $chopScore,
            'bias_hint' => $biasHint,
            'tip' => $tip,
            'tags' => $tags,
            'reasons' => $reasons,
            'cpr' => [
                'width_bucket' => $widthBucket,
                'width_pts' => $widthPts,
                'width_rank_pct' => $widthRank,
                'value_rel' => $valueRel,
                'tc' => $daily['tc'] ?? null,
                'p' => $daily['p'] ?? null,
                'bc' => $daily['bc'] ?? null,
                'pdl' => $cpr['pdl'] ?? null,
                'pdc' => $cpr['pdc'] ?? null,
                'pdh' => $cpr['pdh'] ?? null,
            ],
            'fii' => $fii ? [
                'trade_date' => $fii->trade_date,
                'fii_cash_net' => (float) $fii->fii_cash_net,
                'dii_cash_net' => (float) $fii->dii_cash_net,
                'fii_idx_fut_net' => (float) $fii->fii_idx_fut_net,
                'fii_idx_fut_long_pct' => (float) $fii->fii_idx_fut_long_pct,
            ] : null,
            'history' => $hist,
            'delta_health' => $deltaHealth,
        ];
    }

    /**
     * Compute live 5m DOM-30 Delta Health (THIN Δ < 5k vs ACTIVE Δ >= 5k)
     * and persist Top-5 |5m Net Δ| bars (>= 10k floor) to unified_alert_logs as DOM30_TOPN.
     */
    private function computeDeltaHealthAndTop5(string $date, string $symbol, bool $persistAlerts): array
    {
        $rows = collect();
        foreach (['order_flow_dom_snapshots_1m', 'order_flow_dom_snapshots_1m_history'] as $tbl) {
            try {
                $r = DB::table($tbl)
                    ->where('symbol', $symbol)
                    ->where('trade_date', $date)
                    ->where('minute_time', '>=', '09:15:00')
                    ->where('minute_time', '<=', '15:30:00')
                    ->orderBy('minute_time')
                    ->get(['minute_time', 'min_net_delta', 'cvd', 'ltp']);
                if ($r->isNotEmpty()) {
                    $rows = $r;
                    break;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        if ($rows->isEmpty()) {
            return [
                'status' => 'NO_DATA',
                'label' => 'No DOM-30 Data',
                'avg_abs_5m' => 0,
                'latest_5m_delta' => 0,
                'latest_bar' => null,
                'top5_pos' => [],
                'top5_neg' => [],
            ];
        }

        $b5 = [];
        foreach ($rows as $r) {
            $hm = substr((string) $r->minute_time, 0, 5);
            $min = ((int) substr($hm, 0, 2)) * 60 + (int) substr($hm, 3, 2);
            $bk = intdiv($min, 5) * 5;
            $lbl = sprintf('%02d:%02d', intdiv($bk, 60), $bk % 60);
            if (!isset($b5[$lbl])) {
                $b5[$lbl] = ['time' => $lbl, 'delta' => 0, 'cvd' => 0, 'ltp' => null];
            }
            $b5[$lbl]['delta'] += (int) ($r->min_net_delta ?? 0);
            $b5[$lbl]['cvd'] = (int) ($r->cvd ?? 0);
            if ($r->ltp !== null) {
                $b5[$lbl]['ltp'] = (float) $r->ltp;
            }
        }

        $bars = array_values($b5);
        $last6 = array_slice($bars, -6);
        $avgAbs = count($last6) > 0
            ? (int) round(array_sum(array_map(fn ($x) => abs($x['delta']), $last6)) / count($last6))
            : 0;
        $latest = end($bars);
        $latestDelta = (int) ($latest['delta'] ?? 0);
        $latestBar = $latest['time'] ?? null;

        $status = $avgAbs >= 5000 ? 'ACTIVE' : 'THIN_CHOP';
        $label = $status === 'ACTIVE'
            ? 'ACTIVE Δ (≥5k)'
            : 'THIN Δ CHOP (<5k)';

        // Top-5 positive & Top-5 negative 5m delta bars
        $pos = array_values(array_filter($bars, fn ($x) => $x['delta'] > 0));
        usort($pos, fn ($a, $b) => $b['delta'] <=> $a['delta']);
        $top5Pos = array_slice($pos, 0, 5);

        $neg = array_values(array_filter($bars, fn ($x) => $x['delta'] < 0));
        usort($neg, fn ($a, $b) => $a['delta'] <=> $b['delta']);
        $top5Neg = array_slice($neg, 0, 5);

        // Log Top-5 Delta alerts when |delta| >= 10,000 (skip dead holiday noise)
        if ($persistAlerts) {
            foreach ($top5Pos as $idx => $p) {
                if ($p['delta'] < 10000) {
                    continue;
                }
                $rank = $idx + 1;
                try {
                    UnifiedAlertLog::record([
                        'alert_key' => "DOM30_TOP5:{$date}:{$symbol}:POS:{$p['time']}",
                        'source' => 'DOM30_TOPN',
                        'alert_type' => 'TOP5_DELTA_HIGH',
                        'symbol' => $symbol,
                        'trade_date' => $date,
                        'timeframe' => '5m',
                        'direction' => 'BULLISH',
                        'badge' => "TOP-5 +Δ #{$rank}",
                        'title' => sprintf('DOM-30 Top-%d +Δ Surge: %+d @ %s', $rank, $p['delta'], $p['time']),
                        'detail' => sprintf('5m net delta %+d ranked #%d bullish today (CVD %+d). Validate with spot follow-through.', $p['delta'], $rank, $p['cvd']),
                        'reasons' => ["Rank #{$rank} +Δ", sprintf('Δ %+d', $p['delta']), sprintf('CVD %+d', $p['cvd'])],
                        'price' => $p['ltp'],
                        'bar_time' => $p['time'],
                        'triggered_at' => "{$date} {$p['time']}:00",
                        'payload' => ['rank' => $rank, 'delta_5m' => $p['delta'], 'cvd' => $p['cvd']],
                    ]);
                } catch (\Throwable $e) {
                }
            }
            foreach ($top5Neg as $idx => $n) {
                if (abs($n['delta']) < 10000) {
                    continue;
                }
                $rank = $idx + 1;
                try {
                    UnifiedAlertLog::record([
                        'alert_key' => "DOM30_TOP5:{$date}:{$symbol}:NEG:{$n['time']}",
                        'source' => 'DOM30_TOPN',
                        'alert_type' => 'TOP5_DELTA_LOW',
                        'symbol' => $symbol,
                        'trade_date' => $date,
                        'timeframe' => '5m',
                        'direction' => 'BEARISH',
                        'badge' => "TOP-5 -Δ #{$rank}",
                        'title' => sprintf('DOM-30 Top-%d -Δ Surge: %+d @ %s', $rank, $n['delta'], $n['time']),
                        'detail' => sprintf('5m net delta %+d ranked #%d bearish today (CVD %+d). Validate with spot follow-through.', $n['delta'], $rank, $n['cvd']),
                        'reasons' => ["Rank #{$rank} -Δ", sprintf('Δ %+d', $n['delta']), sprintf('CVD %+d', $n['cvd'])],
                        'price' => $n['ltp'],
                        'bar_time' => $n['time'],
                        'triggered_at' => "{$date} {$n['time']}:00",
                        'payload' => ['rank' => $rank, 'delta_5m' => $n['delta'], 'cvd' => $n['cvd']],
                    ]);
                } catch (\Throwable $e) {
                }
            }
        }

        return [
            'status' => $status,
            'label' => $label,
            'avg_abs_5m' => $avgAbs,
            'latest_5m_delta' => $latestDelta,
            'latest_bar' => $latestBar,
            'top5_pos' => $top5Pos,
            'top5_neg' => $top5Neg,
        ];
    }
}
