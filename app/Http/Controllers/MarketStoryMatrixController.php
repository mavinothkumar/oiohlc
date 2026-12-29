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

        $this->recordUnifiedAlertsFromBars($date, $bars->values()->all());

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

    /**
     * Persist Market Story Matrix turning-point confluence alerts into unified_alert_logs
     * based on the 2026-12-28 sample rules (idempotent via alert_key).
     */
    private function recordUnifiedAlertsFromBars(string $date, array $bars): void
    {
        $prev = null;
        foreach ($bars as $b) {
            $bt = substr((string) ($b->bar_time ?? ''), 0, 5);
            if ($bt < '09:15' || $bt > '15:25') {
                $prev = $b;
                continue;
            }

            $factors = is_array($b->factors_json)
                ? $b->factors_json
                : (json_decode((string) $b->factors_json, true) ?: []);
            $fById = [];
            foreach ($factors as $f) {
                if (is_array($f) && isset($f['id'])) {
                    $fById[(int) $f['id']] = $f;
                }
            }

            $f37 = $fById[37] ?? null; // DOM Iceberg + Rev Prob
            $f45 = $fById[45] ?? null; // Top/Bot Row Auction
            $f50 = $fById[50] ?? null; // Top 5 Δ Exhaustion
            $f9 = $fById[9] ?? null;   // VWAP Cross / Reclaim
            $f20 = $fById[20] ?? null; // Stock Adv/Dec Count %
            $f21 = $fById[21] ?? null; // Heavyweight Weight %
            $f25 = $fById[25] ?? null; // ATM Writer Panic (Dual)
            $f29 = $fById[29] ?? null; // Top-8 OI Slot Dir
            $f47 = $fById[47] ?? null; // Stacked Imb (3+)

            $raw37 = (string) ($f37['raw'] ?? '');
            $icePct = 0; $bullRev = 0; $bearRev = 0;
            if (preg_match('/Ice:(\d+)/', $raw37, $m)) $icePct = (int) $m[1];
            if (preg_match('/B:(\d+)%/', $raw37, $m)) $bullRev = (int) $m[1];
            if (preg_match('/S:(\d+)%/', $raw37, $m)) $bearRev = (int) $m[1];

            $s37 = (float) ($f37['s5'] ?? 0);
            $s50 = (float) ($f50['s5'] ?? 0);
            $raw50 = (string) ($f50['raw'] ?? '');
            $raw45 = (string) ($f45['raw'] ?? '');
            $s5 = (float) ($b->score_5m ?? 0);
            $s15 = (float) ($b->score_15m ?? 0);
            $prevS5 = $prev ? (float) ($prev->score_5m ?? 0) : 0.0;
            $prevS15 = $prev ? (float) ($prev->score_15m ?? 0) : 0.0;
            $close = (float) ($b->close_price ?? 0);

            $prevF37 = 0.0;
            if ($prev) {
                $pf = is_array($prev->factors_json)
                    ? $prev->factors_json
                    : (json_decode((string) $prev->factors_json, true) ?: []);
                foreach ($pf as $x) {
                    if (is_array($x) && (int) ($x['id'] ?? 0) === 37) {
                        $prevF37 = (float) ($x['s5'] ?? 0);
                        break;
                    }
                }
            }

            // 1) Top Reversal Watch (2026-12-28 11:20 signature: G#37 S>=45% OR S>=35% + F#50 EX#1/#2 TOP)
            $isTopRev = ($s37 <= -1.5 && $bearRev >= 45)
                || ($s37 <= -1.5 && $bearRev >= 35 && $s50 <= -1.5 && str_contains($raw50, 'TOP'));
            if ($isTopRev) {
                $reasons = ["G#37 {$raw37}"];
                if ($s50 <= -1.5 && $raw50 !== '') $reasons[] = "F#50 {$raw50}";
                $this->persistMsmAlert($date, $bt, 'MSM_TOP_REVERSAL_WATCH', 'BEARISH', 'TOP REV WATCH', $close,
                    "MSM Top Reversal Watch · {$bt}",
                    "DOM Iceberg + Sell-Reversal probability spiked near top ({$raw37}). Sample rule from 2026-12-28 11:20.",
                    $reasons, ['s5' => $s5, 's15' => $s15, 'ice' => $icePct, 'bear_rev' => $bearRev, 'f50' => $raw50]
                );
            }

            // 2) Bottom Defense Watch (2026-12-28 10:00–10:05 signature: G#37 B>=20% & S<=10% + Tail/Bot Exh/2-bar streak)
            $isBotDef = $s37 >= 1.5 && $bullRev >= 20 && $bearRev <= 10
                && (str_contains($raw45, 'FINISHED_TAIL') || ($s50 >= 1.5 && str_contains($raw50, 'BOT')) || $prevF37 >= 1.5);
            if ($isBotDef) {
                $reasons = ["G#37 {$raw37}"];
                if (str_contains($raw45, 'FINISHED_TAIL')) $reasons[] = "H#45 {$raw45}";
                if ($s50 >= 1.5 && $raw50 !== '') $reasons[] = "F#50 {$raw50}";
                if ($prevF37 >= 1.5) $reasons[] = 'G#37 2-bar streak';
                $this->persistMsmAlert($date, $bt, 'MSM_BOTTOM_DEFENSE_WATCH', 'BULLISH', 'BOT DEFENSE', $close,
                    "MSM Bottom Defense Watch · {$bt}",
                    "Passive bid iceberg defense holding lows ({$raw37}). Sample rule from 2026-12-28 10:00–10:05.",
                    $reasons, ['s5' => $s5, 's15' => $s15, 'ice' => $icePct, 'bull_rev' => $bullRev, 'f45' => $raw45]
                );
            }

            // 3) Rally Ignition Flip (2026-12-28 10:15 signature: S5m <0 -> >=+15 (+25p jump) + >=3 confirming groups)
            $bullConfirm = 0;
            $bullReasons = [];
            if ((float) ($f9['s5'] ?? 0) >= 1.5) { $bullConfirm++; $bullReasons[] = 'B#9 VWAP UP'; }
            if ((float) ($f20['s5'] ?? 0) >= 1.5 && (float) ($f21['s5'] ?? 0) >= 1.5) { $bullConfirm++; $bullReasons[] = 'D#20/21 ' . ($f20['raw'] ?? ''); }
            if ((float) ($f25['s5'] ?? 0) >= 1.5) { $bullConfirm++; $bullReasons[] = 'E#25 ' . ($f25['raw'] ?? ''); }
            if ((float) ($f29['s5'] ?? 0) >= 1.5) { $bullConfirm++; $bullReasons[] = 'E#29 ' . ($f29['raw'] ?? ''); }
            if ((float) ($f47['s5'] ?? 0) >= 1.5) { $bullConfirm++; $bullReasons[] = 'F#47 ' . ($f47['raw'] ?? ''); }
            if ($prev && $prevS5 < 0 && $s5 >= 15 && ($s5 - $prevS5) >= 25 && $bullConfirm >= 3) {
                array_unshift($bullReasons, sprintf('S5m %.1f→%.1f', $prevS5, $s5));
                $this->persistMsmAlert($date, $bt, 'MSM_RALLY_IGNITION_FLIP', 'BULLISH', 'RALLY IGNITION', $close,
                    "MSM Rally Ignition Flip · {$bt}",
                    sprintf('Cross-group bullish ignition (S5m %.1f → +%.1f, %d confirmations). Sample rule from 2026-12-28 10:15.', $prevS5, $s5, $bullConfirm),
                    $bullReasons, ['s5' => $s5, 'prev_s5' => $prevS5, 's15' => $s15, 'confirms' => $bullConfirm]
                );
            }

            // 4) Bear Breakdown Flip (2026-12-28 12:00–12:10 signature: S5m<=-15 & S15m crosses <=-10 + Breadth/Options bear)
            $bearOk = ((float) ($f20['s5'] ?? 0) <= -1.5 || (float) ($f21['s5'] ?? 0) <= -1.5 || (float) ($f25['s5'] ?? 0) <= -1.5);
            if ($prev && $s5 <= -15 && $s15 <= -10 && $prevS15 > -10 && $bearOk) {
                $bearReasons = [sprintf('S5m %.1f / S15m %.1f', $s5, $s15)];
                if ((float) ($f20['s5'] ?? 0) <= -1.5) $bearReasons[] = 'D#20 ' . ($f20['raw'] ?? '');
                if ((float) ($f21['s5'] ?? 0) <= -1.5) $bearReasons[] = 'D#21 ' . ($f21['raw'] ?? '');
                if ((float) ($f25['s5'] ?? 0) <= -1.5) $bearReasons[] = 'E#25 ' . ($f25['raw'] ?? '');
                $this->persistMsmAlert($date, $bt, 'MSM_BEAR_BREAKDOWN_FLIP', 'BEARISH', 'BEAR BREAKDOWN', $close,
                    "MSM Bear Breakdown Flip · {$bt}",
                    sprintf('Multi-timeframe bearish breakdown confirmed (S5m %.1f, S15m %.1f). Sample rule from 2026-12-28 12:00.', $s5, $s15),
                    $bearReasons, ['s5' => $s5, 's15' => $s15, 'prev_s15' => $prevS15]
                );
            }

            $prev = $b;
        }
    }

    private function persistMsmAlert(
        string $date,
        string $barTime,
        string $alertType,
        string $direction,
        string $badge,
        float $price,
        string $title,
        string $detail,
        array $reasons,
        array $payload
    ): void {
        try {
            \App\Models\UnifiedAlertLog::record([
                'alert_key' => "MSM:{$date}:{$alertType}:{$barTime}",
                'source' => 'MARKET_STORY_MATRIX',
                'alert_type' => $alertType,
                'symbol' => 'NIFTY',
                'trade_date' => $date,
                'timeframe' => '5m',
                'direction' => $direction,
                'badge' => $badge,
                'title' => $title,
                'detail' => $detail,
                'reasons' => $reasons,
                'price' => $price,
                'bar_time' => $barTime,
                'triggered_at' => "{$date} {$barTime}:00",
                'payload' => array_merge(['sample_rule' => 'msm_turns_v1_2026_12_28'], $payload),
            ]);
        } catch (\Throwable $e) {
            // Never break MSM API if alert logging fails
        }
    }
}
