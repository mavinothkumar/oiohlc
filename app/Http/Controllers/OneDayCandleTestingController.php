<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OneDayCandleTestingController extends Controller
{
    /**
     * Modular Testing Alerts API for NIFTY MTF v2.
     * Currently houses Strategy #1: "One Day Candle Trading" (PDH / PDL / 50% Midpoint Roadmap).
     * Categorizes every alert into Tier A / Tier B / Tier C and tracks 25-pt SL / 25-pt TP outcomes.
     */
    public function getAlerts(Request $request): JsonResponse
    {
        $instrumentKey = 'NSE_INDEX|Nifty 50';
        $slPts = max(10, min(60, (float) $request->input('sl', 25)));
        $tpPts = max(10, min(60, (float) $request->input('tp', 25)));
        $tierFilter = strtoupper(trim((string) $request->input('tier', 'A'))); // Default: TIER A only

        if (!Schema::hasTable('ohlc_5m_quotes')) {
            return response()->json(['ok' => false, 'strategies' => []]);
        }

        $todayStr = Carbon::now('Asia/Kolkata')->toDateString();
        $date = (string) $request->input('date', $todayStr);

        // Ensure we have a valid trading date with quotes (fallback to latest available date <= requested)
        $hasRequested = DB::table('ohlc_5m_quotes')
            ->where('instrument_key', $instrumentKey)
            ->whereDate('ts_at', $date)
            ->exists();

        if (!$hasRequested) {
            $latestTs = DB::table('ohlc_5m_quotes')
                ->where('instrument_key', $instrumentKey)
                ->where('ts_at', '<=', "{$date} 23:59:59")
                ->orderByDesc('ts')
                ->value('ts_at');
            if ($latestTs) {
                $date = substr((string) $latestTs, 0, 10);
            }
        }

        // Resolve previous trading day strictly before $date
        $prevTs = DB::table('ohlc_5m_quotes')
            ->where('instrument_key', $instrumentKey)
            ->where('ts_at', '<', "{$date} 00:00:00")
            ->orderByDesc('ts')
            ->value('ts_at');

        if (!$prevTs) {
            return response()->json([
                'ok'         => true,
                'date'       => $date,
                'strategies' => [],
            ]);
        }
        $prevDate = substr((string) $prevTs, 0, 10);

        $prevRows = DB::table('ohlc_5m_quotes')
            ->where('instrument_key', $instrumentKey)
            ->whereBetween('ts_at', ["{$prevDate} 09:15:00", "{$prevDate} 15:30:00"])
            ->orderBy('ts')
            ->get(['open', 'high', 'low', 'close']);

        $curRows = DB::table('ohlc_5m_quotes')
            ->where('instrument_key', $instrumentKey)
            ->whereBetween('ts_at', ["{$date} 09:15:00", "{$date} 15:30:00"])
            ->orderBy('ts')
            ->get(['ts_at', 'open', 'high', 'low', 'close']);

        if ($prevRows->isEmpty() || $curRows->isEmpty()) {
            return response()->json([
                'ok'         => true,
                'date'       => $date,
                'strategies' => [],
            ]);
        }

        $pdh = round((float) $prevRows->max('high'), 2);
        $pdl = round((float) $prevRows->min('low'), 2);
        $mid50 = round(($pdh + $pdl) / 2, 2);
        $pdRange = round(max(1, $pdh - $pdl), 2);
        $chopHalf = round($pdRange * 0.12, 2); // ±12% around 50% midpoint

        $candles = [];
        foreach ($curRows as $r) {
            $candles[] = [
                't' => substr((string) $r->ts_at, 11, 5),
                'o' => (float) $r->open,
                'h' => (float) $r->high,
                'l' => (float) $r->low,
                'c' => (float) $r->close,
            ];
        }

        $lastC = end($candles)['c'];
        $zoneStatus = 'AT 50% CHOP ZONE';
        if ($lastC > $pdh) {
            $zoneStatus = 'ABOVE PDH';
        } elseif ($lastC < $pdl) {
            $zoneStatus = 'BELOW PDL';
        } elseif ($lastC > $mid50 + $chopHalf) {
            $zoneStatus = 'ABOVE 50% (LOOK SELL SWEEP)';
        } elseif ($lastC < $mid50 - $chopHalf) {
            $zoneStatus = 'BELOW 50% (LOOK BUY SWEEP)';
        }

        // Scan 5m candles for One Day Candle Trading setups
        $alerts = [];
        $tierStats = [
            'A' => ['wins' => 0, 'losses' => 0, 'open' => 0],
            'B' => ['wins' => 0, 'losses' => 0, 'open' => 0],
            'C' => ['wins' => 0, 'losses' => 0, 'open' => 0],
        ];

        $sweptHigh = false;
        $sweptLow = false;
        $takenBuy = false;
        $takenSell = false;
        $count = count($candles);

        for ($i = 0; $i < $count; $i++) {
            $b = $candles[$i];
            if ($b['h'] > $pdh) {
                $sweptHigh = true;
            }
            if ($b['l'] < $pdl) {
                $sweptLow = true;
            }
            if ($i === 0) {
                continue;
            }

            $body = abs($b['c'] - $b['o']);
            $bRng = max(0.1, $b['h'] - $b['l']);
            $uw = $b['h'] - max($b['o'], $b['c']);
            $lw = min($b['o'], $b['c']) - $b['l'];
            $notChop = abs($b['c'] - $mid50) > $chopHalf;

            $dir = null;
            $setup = null;
            $tier = 'C';
            $reasons = [];

            // SELL: PDH Liquidity Sweep & Close Back Inside
            if (!$takenSell && $sweptHigh && $b['h'] >= $pdh && $b['c'] < $pdh && $b['c'] < $b['o'] && $notChop) {
                $dir = 'SELL';
                $setup = 'PDH Liquidity Sweep & Reclaim';
                $takenSell = true;
                $wickRatio = round(($uw / $bRng) * 100, 0);
                $reasons[] = "Swept PDH {$pdh}";
                $reasons[] = "Upper wick {$wickRatio}%";
                if ($uw / $bRng >= 0.40 && $body >= 6) {
                    $tier = 'A';
                    $reasons[] = 'Strong rejection';
                } elseif ($uw / $bRng >= 0.25 || $body >= 8) {
                    $tier = 'B';
                    $reasons[] = 'Moderate reclaim';
                } else {
                    $tier = 'C';
                    $reasons[] = 'Weak wick';
                }
            }
            // BUY: PDL Liquidity Sweep & Close Back Inside
            elseif (!$takenBuy && $sweptLow && $b['l'] <= $pdl && $b['c'] > $pdl && $b['c'] > $b['o'] && $notChop) {
                $dir = 'BUY';
                $setup = 'PDL Liquidity Sweep & Reclaim';
                $takenBuy = true;
                $wickRatio = round(($lw / $bRng) * 100, 0);
                $reasons[] = "Swept PDL {$pdl}";
                $reasons[] = "Lower wick {$wickRatio}%";
                if ($lw / $bRng >= 0.40 && $body >= 6) {
                    $tier = 'A';
                    $reasons[] = 'Strong rejection';
                } elseif ($lw / $bRng >= 0.25 || $body >= 8) {
                    $tier = 'B';
                    $reasons[] = 'Moderate reclaim';
                } else {
                    $tier = 'C';
                    $reasons[] = 'Weak wick';
                }
            }

            if (!$dir) {
                continue;
            }

            $entry = round($b['c'], 2);
            $slPrice = $dir === 'BUY' ? round($entry - $slPts, 2) : round($entry + $slPts, 2);
            $tpPrice = $dir === 'BUY' ? round($entry + $tpPts, 2) : round($entry - $tpPts, 2);

            $outcome = 'OPEN';
            $pnlPts = 0.0;
            for ($j = $i + 1; $j < $count; $j++) {
                $fb = $candles[$j];
                if ($dir === 'BUY') {
                    if ($fb['l'] <= $slPrice) {
                        $outcome = 'LOSS';
                        $pnlPts = -$slPts;
                        break;
                    }
                    if ($fb['h'] >= $tpPrice) {
                        $outcome = 'WIN';
                        $pnlPts = $tpPts;
                        break;
                    }
                } else {
                    if ($fb['h'] >= $slPrice) {
                        $outcome = 'LOSS';
                        $pnlPts = -$slPts;
                        break;
                    }
                    if ($fb['l'] <= $tpPrice) {
                        $outcome = 'WIN';
                        $pnlPts = $tpPts;
                        break;
                    }
                }
            }

            if ($outcome === 'WIN') {
                $tierStats[$tier]['wins']++;
            } elseif ($outcome === 'LOSS') {
                $tierStats[$tier]['losses']++;
            } else {
                $tierStats[$tier]['open']++;
            }

            // Optional DOM 30 confluence tag for that 5m window (Iceberg / Spoof / OBI / Futures OI)
            $domConfirm = null;
            if ($tier === 'A' && Schema::hasTable('order_flow_dom_snapshots_1m')) {
                $p = explode(':', $b['t']);
                if (count($p) >= 2) {
                    $endMins = ((int) $p[0] * 60) + (int) $p[1] + 4;
                    $endStr = sprintf('%02d:%02d', intdiv($endMins, 60), $endMins % 60);
                    $domQ = DB::table('order_flow_dom_snapshots_1m')
                        ->where('symbol', 'NIFTY')
                        ->where('trade_date', $date)
                        ->whereBetween('minute_time', [$b['t'], $endStr]);
                    if ((clone $domQ)->where('source', 'HEADLESS_DAEMON')->exists()) {
                        $domQ->where('source', 'HEADLESS_DAEMON');
                    }
                    $ice = (int) (clone $domQ)->sum('iceberg_count');
                    $spf = (int) (clone $domQ)->sum('spoof_count');
                    $obi = (clone $domQ)->orderByDesc('minute_time')->value('obi_ratio');
                    if ($ice > 0 || $spf > 0 || $obi !== null) {
                        $domConfirm = [
                            'iceberg' => $ice,
                            'spoof'   => $spf,
                            'obi'     => $obi !== null ? round((float) $obi, 2) : null,
                        ];
                    }
                }
            }

            $alerts[] = [
                'time'        => $b['t'],
                'strategy'    => 'One Day Candle Trading',
                'setup'       => $setup,
                'dir'         => $dir,
                'tier'        => $tier,
                'entry'       => $entry,
                'sl'          => $slPrice,
                'tp'          => $tpPrice,
                'tp1_50'      => $mid50,
                'tp2_opp'     => $dir === 'BUY' ? $pdh : $pdl,
                'outcome'     => $outcome,
                'pnl_pts'     => $pnlPts,
                'reasons'     => $reasons,
                'dom_confirm' => $domConfirm,
            ];
        }

        // Default to Tier A only so only high-quality alerts surface
        if ($tierFilter === 'A') {
            $alerts = array_values(array_filter($alerts, fn ($a) => $a['tier'] === 'A'));
        }

        // Latest alert first
        $alerts = array_reverse($alerts);

        return response()->json([
            'ok'          => true,
            'date'        => $date,
            'prev_date'   => $prevDate,
            'sl_pts'      => $slPts,
            'tp_pts'      => $tpPts,
            'tier_filter' => $tierFilter,
            'strategies' => [
                [
                    'id'          => 'one_day_candle',
                    'name'        => 'One Day Candle Trading',
                    'status'      => 'UNDER TESTING',
                    'timeframe'   => '5m (1D Roadmap)',
                    'levels'      => [
                        'pdh'       => $pdh,
                        'mid_50'    => $mid50,
                        'pdl'       => $pdl,
                        'range'     => $pdRange,
                        'chop_low'  => round($mid50 - $chopHalf, 2),
                        'chop_high' => round($mid50 + $chopHalf, 2),
                        'last_ltp'  => round($lastC, 2),
                        'zone'      => $zoneStatus,
                    ],
                    'tier_stats'  => $tierStats,
                    'backtest_ref' => [
                        'days'    => 740,
                        'sl_tp'   => '25/25',
                        'tier_a'  => '54.7% (35W/29L)',
                        'all'     => '50.3% (234W/231L)',
                    ],
                    'alerts'      => $alerts,
                ],
            ],
        ]);
    }
}
