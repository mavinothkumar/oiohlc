<?php

namespace App\Http\Controllers;

use App\Models\MarketStory5mSnapshot;
use App\Services\MarketStory\MarketStoryEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MarketStoryMatrixController extends Controller
{
    public function index(Request $request): View
    {
        $dates = DB::table('market_story_5m_snapshots')
            ->where('symbol', 'NIFTY')
            ->selectRaw('DISTINCT trade_date')
            ->orderByDesc('trade_date')
            ->pluck('trade_date')
            ->all();

        $selectedDate = (string) $request->query('date', $dates[0] ?? date('Y-m-d'));
        if (!empty($dates) && !in_array($selectedDate, $dates, true)) {
            $selectedDate = $dates[0];
        }

        return view('labs.market-story-matrix', [
            'dates' => $dates,
            'selectedDate' => $selectedDate,
            'groupsMeta' => MarketStoryEngineService::GROUPS,
        ]);
    }

    public function data(Request $request, MarketStoryEngineService $engine): JsonResponse
    {
        $date = (string) $request->query('date', date('Y-m-d'));
        $recompute = (bool) $request->query('recompute', false);

        if ($recompute) {
            $engine->processDate($date, 'NIFTY', true);
        }

        $bars = MarketStory5mSnapshot::query()
            ->where('symbol', 'NIFTY')
            ->where('trade_date', $date)
            ->orderBy('bar_time')
            ->get();

        // If the requested date exists in source tables but hasn't been backfilled yet, compute on demand.
        if ($bars->isEmpty()) {
            $res = $engine->processDate($date, 'NIFTY', true);
            if ($res['bars'] > 0) {
                $bars = MarketStory5mSnapshot::query()
                    ->where('symbol', 'NIFTY')
                    ->where('trade_date', $date)
                    ->orderBy('bar_time')
                    ->get();
            }
        }

        // Cross-day shadow signal accuracy summary (first trigger per day)
        $allTriggers = DB::table('market_story_5m_snapshots')
            ->where('symbol', 'NIFTY')
            ->where('shadow_triggered', 1)
            ->orderBy('trade_date')
            ->orderBy('bar_time')
            ->get()
            ->groupBy('trade_date')
            ->map(fn ($g) => $g->first());

        $sigN = 0; $w30 = 0; $w60 = 0; $wEod = 0; $s30 = 0.0; $s60 = 0.0; $sEod = 0.0;
        foreach ($allTriggers as $t) {
            $dir = $t->shadow_direction === 'BULL' ? 1 : -1;
            $sigN++;
            if ($t->fwd_30m_pts !== null) {
                $p = $dir * (float) $t->fwd_30m_pts;
                $s30 += $p;
                if ($p > 0) $w30++;
            }
            if ($t->fwd_60m_pts !== null) {
                $p = $dir * (float) $t->fwd_60m_pts;
                $s60 += $p;
                if ($p > 0) $w60++;
            }
            if ($t->fwd_eod_pts !== null) {
                $p = $dir * (float) $t->fwd_eod_pts;
                $sEod += $p;
                if ($p > 0) $wEod++;
            }
        }

        // Compute Tier S / A / B / C classifications & ±30pt Option TP/SL simulation
        // (Approximated cleanly using ATM Delta = 0.50 => 30 opt pts = 60 NIFTY spot pts)
        $evalDay = function ($dayBars) {
            $entries = [];
            $inTradeUntilIdx = -1;
            $list = $dayBars->values()->all();
            $cnt = count($list);

            for ($i = 0; $i < $cnt; $i++) {
                if ($i <= $inTradeUntilIdx) {
                    continue;
                }
                $b = $list[$i];
                $bt = (string) $b->bar_time;
                if ($bt < '09:30' || $bt > '14:00') {
                    continue;
                }
                $s5 = (float) $b->score_5m;
                $s15 = (float) $b->score_15m;
                $sd = (float) $b->score_day;
                $pers = abs((int) $b->persistence_bars);
                $align = (string) $b->alignment_state;
                $isAligned = in_array($align, ['ALIGNED_BULL', 'ALIGNED_BEAR'], true);

                // Count aligned groups out of 7
                $groups = is_array($b->groups_json) ? $b->groups_json : (json_decode((string) $b->groups_json, true) ?: []);
                $dir = $sd >= 0 ? 1 : -1;
                $grpAligned = 0;
                foreach ($groups as $g) {
                    $gp = (float) ($g['pct_15m'] ?? 0);
                    if (($dir > 0 && $gp >= 15) || ($dir < 0 && $gp <= -15)) {
                        $grpAligned++;
                    }
                }

                $tier = null;
                $reason = '';
                if ($isAligned && abs($s15) >= 40 && abs($sd) >= 25 && $pers >= 3 && $grpAligned >= 5 && $bt < '12:30') {
                    $tier = 'TIER_S';
                    $reason = "{$grpAligned}/7 groups · {$pers}b streak · Morning";
                } elseif ($isAligned && abs($s15) >= 30 && abs($sd) >= 15 && $pers >= 2 && $bt < '13:00') {
                    $tier = 'TIER_A';
                    $reason = "{$grpAligned}/7 groups · {$pers}b streak";
                } elseif (abs($s15) >= 25 && abs($sd) >= 10 && $pers >= 2) {
                    $tier = 'TIER_B';
                    $reason = "Moderate alignment ({$grpAligned}/7 groups)";
                } elseif ($b->shadow_triggered) {
                    $tier = 'TIER_C';
                    $reason = "Early / weak / conflict";
                }

                if ($tier === null) {
                    continue;
                }

                $entrySpot = (float) $b->close_price;
                $tradeDir = $align === 'ALIGNED_BULL' ? 1 : ($align === 'ALIGNED_BEAR' ? -1 : ($s15 >= 0 ? 1 : -1));
                $mfeSpot = 0.0;
                $maeSpot = 0.0;
                $exitTime = $list[$cnt - 1]->bar_time;
                $exitReason = 'EOD';
                $optPnl = 0.0;
                $exitIdx = $cnt - 1;

                // Option target = +30 pts, SL = -30 pts (at ATM Delta ≈ 0.50 -> +60 / -60 spot pts)
                for ($k = $i + 1; $k < $cnt; $k++) {
                    $hi = (float) ($list[$k]->high_price ?: $list[$k]->close_price);
                    $lo = (float) ($list[$k]->low_price ?: $list[$k]->close_price);
                    $cl = (float) $list[$k]->close_price;
                    $fav = $tradeDir > 0 ? ($hi - $entrySpot) : ($entrySpot - $lo);
                    $adv = $tradeDir > 0 ? ($lo - $entrySpot) : ($entrySpot - $hi);
                    if ($fav > $mfeSpot) $mfeSpot = $fav;
                    if ($adv < $maeSpot) $maeSpot = $adv;

                    if ($adv <= -60) {
                        $exitReason = 'SL -30p';
                        $optPnl = -30.0;
                        $exitTime = $list[$k]->bar_time;
                        $exitIdx = $k;
                        break;
                    }
                    if ($fav >= 60) {
                        $exitReason = 'TP +30p';
                        $optPnl = 30.0;
                        $exitTime = $list[$k]->bar_time;
                        $exitIdx = $k;
                        break;
                    }
                    if ($k === $cnt - 1) {
                        $optPnl = round(($tradeDir * ($cl - $entrySpot)) * 0.5, 1);
                        $optPnl = max(-30.0, min(30.0, $optPnl));
                        $exitReason = 'EOD';
                    }
                }

                $entries[] = [
                    'tier' => $tier,
                    'bar_index' => $i,
                    'entry_time' => $bt,
                    'exit_time' => $exitTime,
                    'direction' => $tradeDir > 0 ? 'BULL' : 'BEAR',
                    'entry_spot' => round($entrySpot, 1),
                    'score_5m' => round($s5, 1),
                    'score_15m' => round($s15, 1),
                    'score_day' => round($sd, 1),
                    'groups_aligned' => $grpAligned,
                    'reason' => $reason,
                    'opt_pnl' => $optPnl,
                    'max_opt' => round($mfeSpot * 0.5, 1),
                    'min_opt' => round($maeSpot * 0.5, 1),
                    'exit_reason' => $exitReason,
                ];

                $inTradeUntilIdx = $exitIdx;
            }

            return $entries;
        };

        $allByDay = DB::table('market_story_5m_snapshots')
            ->where('symbol', 'NIFTY')
            ->orderBy('trade_date')
            ->orderBy('bar_time')
            ->get()
            ->groupBy('trade_date');

        $tierSummary = [];
        foreach (['TIER_S', 'TIER_A', 'TIER_B', 'TIER_C'] as $tk) {
            $tierSummary[$tk] = ['count' => 0, 'wins' => 0, 'losses' => 0, 'wr' => 0.0, 'tot_opt' => 0.0, 'avg_opt' => 0.0, 'best' => null, 'worst' => null];
        }
        $dayEntries = [];
        foreach ($allByDay as $dKey => $dRows) {
            $ents = $evalDay($dRows);
            if ($dKey === $date) {
                $dayEntries = $ents;
            }
            foreach ($ents as $e) {
                $tk = $e['tier'];
                $tierSummary[$tk]['count']++;
                if ($e['opt_pnl'] > 0) $tierSummary[$tk]['wins']++;
                elseif ($e['opt_pnl'] < 0) $tierSummary[$tk]['losses']++;
                $tierSummary[$tk]['tot_opt'] += $e['opt_pnl'];
                if ($tierSummary[$tk]['best'] === null || $e['opt_pnl'] > $tierSummary[$tk]['best']) {
                    $tierSummary[$tk]['best'] = $e['opt_pnl'];
                }
                if ($tierSummary[$tk]['worst'] === null || $e['opt_pnl'] < $tierSummary[$tk]['worst']) {
                    $tierSummary[$tk]['worst'] = $e['opt_pnl'];
                }
            }
        }
        foreach ($tierSummary as $tk => &$ts) {
            $ts['wr'] = $ts['count'] > 0 ? round($ts['wins'] / $ts['count'] * 100, 1) : 0.0;
            $ts['tot_opt'] = round($ts['tot_opt'], 1);
            $ts['avg_opt'] = $ts['count'] > 0 ? round($ts['tot_opt'] / $ts['count'], 1) : 0.0;
        }
        unset($ts);

        return response()->json([
            'date' => $date,
            'groups_meta' => MarketStoryEngineService::GROUPS,
            'prev_day' => $bars->first()?->prev_day_json ?? null,
            'bars' => $bars->values()->all(),
            'tier_summary' => $tierSummary,
            'day_entries' => $dayEntries,
            'shadow_stats' => [
                'days' => $sigN,
                'wr_30m' => $sigN > 0 ? round($w30 / $sigN * 100, 1) : 0,
                'avg_30m' => $sigN > 0 ? round($s30 / $sigN, 1) : 0,
                'wr_60m' => $sigN > 0 ? round($w60 / $sigN * 100, 1) : 0,
                'avg_60m' => $sigN > 0 ? round($s60 / $sigN, 1) : 0,
                'wr_eod' => $sigN > 0 ? round($wEod / $sigN * 100, 1) : 0,
                'avg_eod' => $sigN > 0 ? round($sEod / $sigN, 1) : 0,
            ],
        ]);
    }
}
