<?php

namespace App\Services\MarketStory;

use App\Models\MarketStory5mSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Isolated Experimental Stateful Market Story Engine.
 * Evaluates 38 factors across 7 groups (A–G) on every 5-minute bar (09:15 → 15:25),
 * computing 3 timeframe horizons simultaneously:
 *   - 5m  : Current closed 5-minute bar pulse (-2 .. +2)
 *   - 15m : Weighted rolling 3-bar momentum (0.50*t + 0.30*t-1 + 0.20*t-2)
 *   - Day : Cumulative running score from 09:15 -> t (recency-weighted avg)
 *
 * Strictly read-only on all source tables; writes ONLY to market_story_5m_snapshots.
 * Never mixes BankNifty rows (always filters symbol = 'NIFTY').
 */
class MarketStoryEngineService
{
    public const GROUPS = [
        'A' => 'Prior-Day Anchors',
        'B' => 'Price Structure & VWAP',
        'C' => 'Volume Profile Shape',
        'D' => 'NIFTY 50 Cash Breadth',
        'E' => 'Options Flow & OI',
        'F' => 'Order Flow & Delta',
        'G' => '30-DOM Microstructure',
        'H' => 'Gamma & TPO Context',
    ];

    /**
     * Build and persist all 5m snapshots for a single trading date.
     *
     * @return array{date: string, bars: int, triggers: int}
     */
    public function processDate(string $date, string $symbol = 'NIFTY', bool $persist = true): array
    {
        $symbol = strtoupper($symbol);

        // 1. Load primary 5m timeline sources (strictly filtered by symbol)
        $oiRows = DB::table('oi_5m_summary')
            ->where('symbol', $symbol)
            ->where('trade_date', $date)
            ->orderBy('bar_time')
            ->get()
            ->keyBy(fn ($r) => substr((string) $r->bar_time, 0, 5));

        $vpRows = Schema::hasTable('volume_profile_shape_snapshots')
            ? DB::table('volume_profile_shape_snapshots')
                ->where('symbol', $symbol)
                ->where('trade_date', $date)
                ->orderBy('bar_time')
                ->get()
                ->keyBy(fn ($r) => substr((string) $r->bar_time, 0, 5))
            : collect();

        $ofRows = collect();
        foreach (['order_flow_5m_candles_history', 'order_flow_5m_candles'] as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }
            $rows = DB::table($tbl)
                ->where('symbol', $symbol)
                ->where('trade_date', $date)
                ->orderBy('window_time')
                ->get();
            foreach ($rows as $r) {
                $ofRows->put(substr((string) $r->window_time, 0, 5), $r);
            }
        }

        $ffRows = Schema::hasTable('future_5m_flow_candles')
            ? DB::table('future_5m_flow_candles')
                ->when(Schema::hasColumn('future_5m_flow_candles', 'symbol'), fn ($q) => $q->where('symbol', $symbol))
                ->where('trade_date', $date)
                ->orderBy('candle_time')
                ->get()
                ->keyBy(fn ($r) => substr((string) $r->candle_time, 0, 5))
            : collect();

        $t8Rows = Schema::hasTable('top8_oi_slots')
            ? DB::table('top8_oi_slots')
                ->where('underlying_symbol', $symbol)
                ->where('trade_date', $date)
                ->orderBy('slot_time')
                ->get()
                ->keyBy(fn ($r) => substr((string) $r->slot_time, 0, 5))
            : collect();

        $decRows = Schema::hasTable('v2_candle_decision_logs')
            ? DB::table('v2_candle_decision_logs')
                ->where('trade_date', $date)
                ->orderBy('candle_time')
                ->get()
                ->groupBy(fn ($r) => substr((string) $r->candle_time, 0, 5))
                ->map(fn ($g) => $g->sortByDesc(fn ($r) => $r->timeframe === '5m' ? 1 : 0)->first())
            : collect();

        // Aggregate 1m DOM-30 snapshots into 5m buckets (strictly symbol = NIFTY)
        $dom5 = [];
        foreach (['order_flow_dom_snapshots_1m_history', 'order_flow_dom_snapshots_1m'] as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }
            $dRows = DB::table($tbl)
                ->where('symbol', $symbol)
                ->where('trade_date', $date)
                ->where('ltp', '>', 0)
                ->orderBy('minute_time')
                ->get();
            foreach ($dRows as $r) {
                $hm = substr((string) $r->minute_time, 0, 5);
                if (strlen($hm) < 5) {
                    continue;
                }
                $m5 = sprintf('%02d:%02d', (int) substr($hm, 0, 2), intdiv((int) substr($hm, 3, 2), 5) * 5);
                if (!isset($dom5[$m5])) {
                    $dom5[$m5] = [
                        'obi_30_sum' => 0.0,
                        'obi_30_cnt' => 0,
                        'ice_max' => 0,
                        'rel_sum' => 0,
                        'swp_sum' => 0,
                        'br_max' => 0,
                        'sr_max' => 0,
                        'min_delta_sum' => 0,
                        'cnt' => 0,
                    ];
                }
                $dom5[$m5]['cnt']++;
                $obi30 = (float) ($r->obi_30 ?? $r->obi_ratio ?? 0);
                if ($obi30 > 0) {
                    $dom5[$m5]['obi_30_sum'] += $obi30;
                    $dom5[$m5]['obi_30_cnt']++;
                }
                $dom5[$m5]['ice_max'] = max($dom5[$m5]['ice_max'], (int) ($r->iceberg_max_score ?? 0));
                $dom5[$m5]['rel_sum'] += (int) ($r->reload_events_count ?? 0);
                $dom5[$m5]['swp_sum'] += (int) ($r->sweep_events_count ?? 0);
                $dom5[$m5]['br_max'] = max($dom5[$m5]['br_max'], (int) ($r->bull_rev_prob ?? 0));
                $dom5[$m5]['sr_max'] = max($dom5[$m5]['sr_max'], (int) ($r->bear_rev_prob ?? 0));
                $dom5[$m5]['min_delta_sum'] += (int) ($r->min_net_delta ?? 0);
            }
        }

        // Collect all 5m bar times in session window
        $allTimes = collect(array_merge(
            $oiRows->keys()->all(),
            $vpRows->keys()->all(),
            $ofRows->keys()->all(),
            $ffRows->keys()->all(),
            array_keys($dom5)
        ))
            ->filter(fn ($t) => strlen($t) === 5 && $t >= '09:15' && $t <= '15:25')
            ->unique()
            ->sort()
            ->values()
            ->all();

        if (empty($allTimes)) {
            return ['date' => $date, 'bars' => 0, 'triggers' => 0];
        }

        // 2. Load Prior-Day Anchor Snapshot (strictly < $date, strictly $symbol)
        $prevDay = $this->loadPrevDayContext($date, $symbol);

        // 2b. Pre-load Gamma Exposure (GEX) snapshots by 5m bar (read-only, cached per day)
        $gexBy5m = $this->loadGexTimeline($date, $symbol);

        // 2c. Pre-load 30m TPO + Trap + Aligned Rejection state per 5m bar (no lookahead)
        $tpoBy5m = $this->loadTpoTimeline($date, $symbol, $symbol === 'BANKNIFTY' ? 10.0 : 5.0);

        // Rolling state across the session
        $openSpot = null;
        $runHi = null;
        $runLo = null;
        $orbHi = null;
        $orbLo = null;
        $prevBarClose = null;
        $prevBarHigh = null;
        $prevBarLow = null;
        $prevPoc = null;
        $prevOisq = null;
        $prevCvd = null;
        $prevVwapSide = 0;
        $atmDualStreak = 0;
        $atmPanicStreak = 0;
        $relBaselineSum = 0.0;
        $relBaselineCnt = 0;
        $persistence = 0;
        $historyScores = [];   // factor_id => [s5_0, s5_1, ...]
        $pendingBars = [];
        $triggerCount = 0;

        foreach ($allTimes as $idx => $bt) {
            $oi = $oiRows->get($bt);
            $vp = $vpRows->get($bt);
            $of = $ofRows->get($bt);
            $ff = $ffRows->get($bt);
            $t8 = $t8Rows->get($bt);
            $dec = $decRows->get($bt);
            $dm = $dom5[$bt] ?? null;

            // Resolve OHLC cleanly (prefer future/vp/of/oi spot consistency)
            $open = $this->firstPos([$vp->open ?? 0, $ff->open ?? 0, $of->open_price ?? 0, $oi->spot_close ?? 0, $dec->spot ?? 0]);
            $high = $this->firstPos([$vp->high ?? 0, $ff->high ?? 0, $of->high_price ?? 0, $open]);
            $low = $this->firstPos([$vp->low ?? 0, $ff->low ?? 0, $of->low_price ?? 0, $open]);
            $close = $this->firstPos([$vp->close ?? 0, $ff->close ?? 0, $of->close_price ?? 0, $oi->spot_close ?? 0, $dec->spot ?? 0]);

            // Guard against corrupt outlier rows (e.g. mixed index values)
            if ($openSpot !== null && $close > 0 && abs($close - $openSpot) / max(1.0, $openSpot) > 0.15) {
                $close = $this->firstPos([$oi->spot_close ?? 0, $prevBarClose ?? $openSpot]);
                $open = $close;
                $high = $close;
                $low = $close;
            }
            if ($close <= 0) {
                continue;
            }
            if ($openSpot === null) {
                $openSpot = $open > 0 ? $open : $close;
            }

            $vwap = $this->firstPos([$vp->vwap ?? 0, $dec->vwap ?? 0]);
            $poc = $this->firstPos([$vp->poc ?? 0]);
            $vah = $this->firstPos([$vp->vah ?? 0]);
            $val = $this->firstPos([$vp->val ?? 0]);

            // Prior-range comparisons BEFORE updating running high/low
            $brokeAllPriorHi = ($idx >= 2 && $runHi !== null && $close > $runHi);
            $brokeAllPriorLo = ($idx >= 2 && $runLo !== null && $close < $runLo);

            if ($bt <= '09:25') {
                $orbHi = $orbHi === null ? $high : max($orbHi, $high);
                $orbLo = $orbLo === null ? $low : min($orbLo, $low);
            }

            // Compute all 38 factors: [id, group, name, s5, active, raw]
            $fList = [];
            $add = function (int $id, string $grp, string $name, ?float $val5, string $raw = '') use (&$fList) {
                $active = $val5 !== null;
                $s5 = $active ? max(-2.0, min(2.0, $val5)) : 0.0;
                $fList[] = ['id' => $id, 'group' => $grp, 'name' => $name, 's5' => $s5, 'active' => $active, 'raw' => $raw];
            };

            // ── GROUP A: Prior-Day Anchors ─────────────────────────────────────
            $pHi = $prevDay['high'] ?? 0;
            $pLo = $prevDay['low'] ?? 0;
            $pCl = $prevDay['close'] ?? 0;
            $pPoc = $prevDay['poc'] ?? 0;
            $pVah = $prevDay['vah'] ?? 0;
            $pVal = $prevDay['val'] ?? 0;
            $pVwap = $prevDay['vwap'] ?? 0;
            $pShape = strtoupper((string) ($prevDay['shape'] ?? ''));
            $pBias = strtoupper((string) ($prevDay['bias'] ?? ''));
            $pMaxD = (int) ($prevDay['max_abs_delta'] ?? 0);

            $add(1, 'A', 'vs Prev High/Low', $pHi > 0 && $pLo > 0 ? ($close > $pHi ? 2 : ($close < $pLo ? -2 : 0)) : null,
                $pHi > 0 ? sprintf('P.H %.0f / P.L %.0f', $pHi, $pLo) : 'N/A');
            $add(2, 'A', 'vs Prev Close', $pCl > 0 ? ($close > $pCl * 1.0005 ? 1 : ($close < $pCl * 0.9995 ? -1 : 0)) : null,
                $pCl > 0 ? sprintf('P.C %.0f (%+.0f)', $pCl, $close - $pCl) : 'N/A');
            $add(3, 'A', 'vs Prev POC', $pPoc > 0 ? ($close > $pPoc + 10 ? 1 : ($close < $pPoc - 10 ? -1 : 0)) : null,
                $pPoc > 0 ? sprintf('P.POC %.0f', $pPoc) : 'N/A');
            $add(4, 'A', 'vs Prev VA (VAH/VAL)', $pVah > 0 && $pVal > 0 ? ($close > $pVah ? 1.5 : ($close < $pVal ? -1.5 : 0)) : null,
                $pVah > 0 ? sprintf('%.0f–%.0f', $pVal, $pVah) : 'N/A');
            $add(5, 'A', 'vs Prev VWAP', $pVwap > 0 ? ($close > $pVwap + 10 ? 1 : ($close < $pVwap - 10 ? -1 : 0)) : null,
                $pVwap > 0 ? sprintf('P.VWAP %.0f', $pVwap) : 'N/A');
            $add(6, 'A', 'Prev VP Shape Bias', $pShape !== '' ? ($pBias === 'BULLISH' ? 1 : ($pBias === 'BEARISH' ? -1 : 0)) : null,
                $pShape !== '' ? "$pShape ($pBias)" : 'N/A');

            $curDelta = $of ? (int) $of->net_delta : ($ff ? (int) $ff->net_delta : null);
            $add(7, 'A', 'Delta vs Prev Max |Δ|', ($pMaxD > 0 && $curDelta !== null) ? (abs($curDelta) >= $pMaxD * 0.7 ? ($curDelta > 0 ? 2 : -2) : 0) : null,
                $curDelta !== null ? sprintf('%+d / max %d', $curDelta, $pMaxD) : 'N/A');

            // ── GROUP B: Intraday Price Structure & VWAP ───────────────────────
            $vwapSide = $vwap > 0 ? ($close > $vwap + 2 ? 1 : ($close < $vwap - 2 ? -1 : 0)) : null;
            $add(8, 'B', 'Candle vs Daily VWAP', $vwapSide !== null ? (float) $vwapSide : null,
                $vwap > 0 ? sprintf('VWAP %.0f (%+.0f)', $vwap, $close - $vwap) : 'N/A');
            $vwapCross = 0.0;
            if ($vwapSide !== null) {
                if ($prevVwapSide <= 0 && $vwapSide > 0) $vwapCross = 2.0;
                elseif ($prevVwapSide >= 0 && $vwapSide < 0) $vwapCross = -2.0;
                $prevVwapSide = $vwapSide;
            }
            $add(9, 'B', 'VWAP Cross / Reclaim', $vwapSide !== null ? $vwapCross : null,
                $vwapCross > 0 ? 'Crossed UP' : ($vwapCross < 0 ? 'Crossed DN' : 'No cross'));
            $add(10, 'B', 'Candle vs Day Open', $close > $openSpot + 5 ? 1 : ($close < $openSpot - 5 ? -1 : 0),
                sprintf('Open %.0f (%+.0f)', $openSpot, $close - $openSpot));
            $add(11, 'B', 'Candle vs Session POC', $poc > 0 ? ($close > $poc + 5 ? 1 : ($close < $poc - 5 ? -1 : 0)) : null,
                $poc > 0 ? sprintf('POC %.0f (%+.0f)', $poc, $close - $poc) : 'N/A');
            $add(12, 'B', 'Candle vs Session VAH/VAL', ($vah > 0 && $val > 0) ? ($close > $vah ? 1.5 : ($close < $val ? -1.5 : 0)) : null,
                $vah > 0 ? sprintf('%.0f–%.0f', $val, $vah) : 'N/A');
            $add(13, 'B', 'Opening Range Break (ORB)', ($bt > '09:25' && $orbHi !== null && $orbLo !== null) ? ($close > $orbHi ? 1.5 : ($close < $orbLo ? -1.5 : 0)) : null,
                $orbHi !== null ? sprintf('%.0f–%.0f', $orbLo, $orbHi) : 'Forming');
            $add(14, 'B', 'All-Prior-Candles Break', $idx >= 2 ? ($brokeAllPriorHi ? 2 : ($brokeAllPriorLo ? -2 : 0)) : null,
                $brokeAllPriorHi ? 'New Day High Break' : ($brokeAllPriorLo ? 'New Day Low Break' : 'Inside'));
            $stepScore = ($prevBarClose !== null)
                ? (($high > $prevBarHigh && $close > $prevBarClose) ? 1 : (($low < $prevBarLow && $close < $prevBarClose) ? -1 : 0))
                : null;
            $add(15, 'B', 'Bar HH/LL Progression', $stepScore !== null ? (float) $stepScore : null,
                $prevBarClose !== null ? sprintf('Δ %+.1f pts', $close - $prevBarClose) : 'First bar');

            // ── GROUP C: Volume Profile Evolution ──────────────────────────────
            $vpShape = $vp ? strtoupper((string) $vp->shape) : '';
            $vpBias = $vp ? strtoupper((string) $vp->bias) : '';
            $vpConf = $vp ? (int) $vp->confidence : 0;
            $shapeS = null;
            if ($vp) {
                if ($vpShape === 'P_SHAPE' || ($vpShape === 'THIN_TREND' && $vpBias === 'BULLISH')) $shapeS = 1.5;
                elseif ($vpShape === 'B_SHAPE' || ($vpShape === 'THIN_TREND' && $vpBias === 'BEARISH')) $shapeS = -1.5;
                elseif ($vpShape === 'DOUBLE_DIST') $shapeS = $vpBias === 'BULLISH' ? 1.0 : ($vpBias === 'BEARISH' ? -1.0 : 0.0);
                else $shapeS = 0.0;
            }
            $add(16, 'C', 'VP Shape', $shapeS, $vp ? $vpShape : 'N/A');
            $add(17, 'C', 'VP Bias & Confidence', $vp ? (($vpBias === 'BULLISH' && $vpConf >= 55) ? 1 : (($vpBias === 'BEARISH' && $vpConf >= 55) ? -1 : 0)) : null,
                $vp ? "$vpBias {$vpConf}%" : 'N/A');
            $add(18, 'C', 'Session POC Migration', ($poc > 0 && $prevPoc !== null) ? ($poc > $prevPoc ? 1 : ($poc < $prevPoc ? -1 : 0)) : null,
                $poc > 0 ? sprintf('POC %.0f → %.0f', $prevPoc ?? $poc, $poc) : 'N/A');
            $vaMig = ($vah > 0 && $val > 0 && $pVah > 0 && $pVal > 0)
                ? ($val > $pVah ? 2 : ($vah < $pVal ? -2 : ($poc > $pPoc && $pPoc > 0 ? 1 : ($poc < $pPoc && $pPoc > 0 ? -1 : 0))))
                : null;
            $add(19, 'C', 'Value Area vs Prev VA', $vaMig !== null ? (float) $vaMig : null,
                $vaMig !== null ? ($vaMig > 0 ? 'Higher VA' : ($vaMig < 0 ? 'Lower VA' : 'Overlap')) : 'N/A');

            // ── GROUP D: NIFTY 50 Cash Breadth ─────────────────────────────────
            $stkBull = $dec ? (float) ($dec->stk_bull_cnt_pct ?? 0) : null;
            $stkWt = $dec ? (float) ($dec->stk_bull_wt_pct ?? 0) : null;
            $add(20, 'D', 'Stock Adv/Dec Count %', $stkBull !== null && $stkBull > 0 ? ($stkBull >= 80 ? 2 : ($stkBull >= 65 ? 1 : ($stkBull <= 20 ? -2 : ($stkBull <= 35 ? -1 : 0)))) : null,
                $stkBull !== null ? sprintf('%.0f%% Green', $stkBull) : 'N/A');
            $add(21, 'D', 'Heavyweight Weight %', $stkWt !== null && $stkWt > 0 ? ($stkWt >= 80 ? 2 : ($stkWt >= 65 ? 1 : ($stkWt <= 20 ? -2 : ($stkWt <= 35 ? -1 : 0)))) : null,
                $stkWt !== null ? sprintf('%.0f%% Bull Wt', $stkWt) : 'N/A');

            // ── GROUP E: Options Flow & OI Structure ───────────────────────────
            $optUp = $dec ? (float) ($dec->opt_up_wt_pct ?? 0) : null;
            $add(22, 'E', 'Options Flow Parity %', $optUp !== null && $optUp > 0 ? ($optUp >= 80 ? 2 : ($optUp >= 65 ? 1 : ($optUp <= 20 ? -2 : ($optUp <= 35 ? -1 : 0)))) : null,
                $optUp !== null ? sprintf('%.0f%% Bull Opt', $optUp) : 'N/A');

            $ceBu = $oi ? (string) ($oi->atm_ce_buildup ?? '') : '';
            $peBu = $oi ? (string) ($oi->atm_pe_buildup ?? '') : '';
            $add(23, 'E', 'ATM CE Buildup', $ceBu !== '' ? (($ceBu === 'Short Cover' || $ceBu === 'Long Unwind') ? 1 : -1) : null, $ceBu ?: 'N/A');
            $add(24, 'E', 'ATM PE Buildup', $peBu !== '' ? (($peBu === 'Short Build' || $peBu === 'Long Build') ? 1 : -1) : null, $peBu ?: 'N/A');

            $dualBull = ($ceBu === 'Short Cover' && $peBu === 'Short Build');
            $dualBear = ($peBu === 'Short Cover' && $ceBu === 'Short Build');
            $panicBull = ($ceBu === 'Short Cover' && $peBu !== 'Short Cover');
            $panicBear = ($peBu === 'Short Cover' && $ceBu !== 'Short Cover');
            $dualS = $oi ? ($dualBull ? 2 : ($dualBear ? -2 : ($panicBull ? 1 : ($panicBear ? -1 : 0)))) : null;
            $add(25, 'E', 'ATM Writer Panic (Dual)', $dualS !== null ? (float) $dualS : null,
                $dualBull ? 'CE SC + PE SB' : ($dualBear ? 'PE SC + CE SB' : ($panicBull ? 'CE Panic SC' : ($panicBear ? 'PE Panic SC' : 'Mixed'))));

            $atmDualStreak = $dualBull ? ($atmDualStreak >= 0 ? $atmDualStreak + 1 : 1) : ($dualBear ? ($atmDualStreak <= 0 ? $atmDualStreak - 1 : -1) : 0);
            $atmPanicStreak = $panicBull ? ($atmPanicStreak >= 0 ? $atmPanicStreak + 1 : 1) : ($panicBear ? ($atmPanicStreak <= 0 ? $atmPanicStreak - 1 : -1) : 0);

            $oisq = $oi ? (float) $oi->oisq_diff_pct : null;
            $add(26, 'E', 'OISQ diff_pct Level', $oisq !== null ? ($oisq > 10 ? 1 : ($oisq < -10 ? -1 : 0)) : null,
                $oisq !== null ? sprintf('%+.1f%%', $oisq) : 'N/A');
            $add(27, 'E', 'OISQ Slope (Δ)', ($oisq !== null && $prevOisq !== null) ? ($oisq - $prevOisq > 1 ? 1 : ($oisq - $prevOisq < -1 ? -1 : 0)) : null,
                ($oisq !== null && $prevOisq !== null) ? sprintf('%+.1f%%', $oisq - $prevOisq) : 'N/A');
            $pcrD = $oi ? (float) $oi->pcr_diff_oi : null;
            $add(28, 'E', 'PCR diff_oi', $pcrD !== null && $pcrD > 0 ? ($pcrD >= 1.15 ? 1 : ($pcrD <= 0.85 ? -1 : 0)) : null,
                $pcrD !== null ? sprintf('%.2f', $pcrD) : 'N/A');

            $t8Dir = $t8 ? strtoupper((string) $t8->direction) : '';
            $t8Prob = $t8 ? (float) $t8->prob_pct : 0;
            $add(29, 'E', 'Top-8 OI Slot Dir', $t8 ? ($t8Dir === 'BUY' ? ($t8Prob >= 70 ? 2 : 1) : ($t8Dir === 'SELL' ? ($t8Prob >= 70 ? -2 : -1) : 0)) : null,
                $t8 ? sprintf('%s (%.0f%%)', $t8Dir, $t8Prob) : 'N/A');
            $add(30, 'E', 'Top-8 Climax Warning', $t8 ? ($t8->is_day_top3 ? ($t8Dir === 'BUY' ? -1 : 1) : 0) : null,
                $t8 ? ($t8->is_day_top3 ? 'DAY TOP-3 CLIMAX' : 'Normal') : 'N/A');

            // ── GROUP F: Order Flow, Futures Flow & Delta ──────────────────────
            $ev = $of ? strtoupper((string) $of->event_short) : '';
            $ofEvS = null;
            if ($of) {
                if (in_array($ev, ['BUY_EXPLOSION', 'HEAVY_BUY', 'BUY_MOMENTUM'], true)) $ofEvS = $ev === 'BUY_EXPLOSION' ? 2 : 1.5;
                elseif (in_array($ev, ['SELL_PANIC', 'HEAVY_SELL', 'SELL_MOMENTUM'], true)) $ofEvS = $ev === 'SELL_PANIC' ? -2 : -1.5;
                else $ofEvS = 0.0;
            }
            $add(31, 'F', 'OF 5m Regime (no CHOP)', $ofEvS, $of ? $ev : 'N/A');
            $domR = $of ? (float) $of->dominance_ratio : 0;
            $add(32, 'F', 'OF 5m Delta & Dom Ratio', $of ? (($domR >= 1.3 && (int) $of->net_delta > 0) ? 1 : (($domR >= 1.3 && (int) $of->net_delta < 0) ? -1 : 0)) : null,
                $of ? sprintf('%+d (%.2fx)', (int) $of->net_delta, $domR) : 'N/A');
            $cvd = $of ? (int) $of->cvd : ($ff ? (int) $ff->running_cvd : null);
            $add(33, 'F', 'Running CVD Slope', ($cvd !== null && $prevCvd !== null) ? ($cvd > $prevCvd ? 1 : ($cvd < $prevCvd ? -1 : 0)) : null,
                $cvd !== null ? sprintf('%+d', $cvd) : 'N/A');
            $sit = $ff ? strtoupper((string) $ff->situation) : '';
            $ffS = null;
            if ($ff) {
                if (in_array($sit, ['CLEAN_BULL', 'BULL_VOLUME_COILING'], true)) $ffS = 1.5;
                elseif (in_array($sit, ['CLEAN_BEAR', 'BEAR_VOLUME_COILING'], true)) $ffS = -1.5;
                else $ffS = 0.0;
            }
            $add(34, 'F', 'Futures 5m Situation', $ffS, $ff ? $sit : 'N/A');
            $absS = null;
            if ($ff || $of) {
                $bAbs = ($of && (int) $of->bull_abs_count > 0) || $sit === 'BULL_ABSORPTION';
                $sAbs = ($of && (int) $of->bear_abs_count > 0) || $sit === 'BEAR_ABSORPTION';
                $absS = ($bAbs && !$sAbs) ? 2.0 : (($sAbs && !$bAbs) ? -2.0 : 0.0);
            }
            $add(35, 'F', 'Absorption / Exhaustion', $absS, $sit !== '' && str_contains($sit, 'ABSORPTION') ? $sit : ($absS ? 'Detected' : 'None'));

            // ── GROUP G: 30-DOM Live Microstructure ────────────────────────────
            $obi30 = ($dm && $dm['obi_30_cnt'] > 0) ? ($dm['obi_30_sum'] / $dm['obi_30_cnt']) : null;
            $add(36, 'G', 'DOM OBI-30 Depth Ratio', $obi30 !== null ? ($obi30 >= 1.3 ? 1 : ($obi30 <= 0.77 ? -1 : 0)) : null,
                $obi30 !== null ? sprintf('%.2fx', $obi30) : 'N/A');
            $iceS = null;
            if ($dm) {
                if ($dm['ice_max'] >= 60 && $dm['br_max'] > $dm['sr_max']) $iceS = 2.0;
                elseif ($dm['ice_max'] >= 60 && $dm['sr_max'] > $dm['br_max']) $iceS = -2.0;
                else $iceS = 0.0;
            }
            $add(37, 'G', 'DOM Iceberg + Rev Prob', $iceS, $dm ? sprintf('Ice:%d B:%d%% S:%d%%', $dm['ice_max'], $dm['br_max'], $dm['sr_max']) : 'N/A');

            $relSpike = false;
            if ($dm) {
                $avgRel = $relBaselineCnt > 0 ? $relBaselineSum / $relBaselineCnt : $dm['rel_sum'];
                $relSpike = ($avgRel > 0 && $dm['rel_sum'] >= $avgRel * 1.4);
                $relBaselineSum += $dm['rel_sum'];
                $relBaselineCnt++;
            }
            $domFlowS = $dm ? (($dm['swp_sum'] >= 1 || $relSpike) ? ($dm['min_delta_sum'] > 0 ? 1.5 : ($dm['min_delta_sum'] < 0 ? -1.5 : 0)) : 0) : null;
            $add(38, 'G', 'DOM Reloads / Sweeps', $domFlowS !== null ? (float) $domFlowS : null,
                $dm ? sprintf('Rel:%d Swp:%d', $dm['rel_sum'], $dm['swp_sum']) : 'N/A');

            // ── GROUP H: Gamma Exposure (GEX) & TPO Context ────────────────────
            $gx = $gexBy5m[$bt] ?? null;
            $gexRegimeS = null;
            $gexFlipS = null;
            $gexWallS = null;
            if ($gx) {
                $netGex = (float) $gx['net_gex_cr'];
                // +GEX pins/dampens (neutral 0), -GEX amplifies moves in direction of bar/day momentum
                $gexRegimeS = $netGex >= 0 ? 0.0 : (($prevBarClose !== null && $close >= $prevBarClose) ? 1.5 : -1.5);
                if ($gx['zero_gamma_flip'] > 0) {
                    $gexFlipS = $close > $gx['zero_gamma_flip'] ? 1.0 : ($close < $gx['zero_gamma_flip'] ? -1.0 : 0.0);
                }
                if ($gx['call_wall'] > 0 && $gx['put_wall'] > 0) {
                    if ($close > $gx['call_wall']) $gexWallS = 1.5;
                    elseif ($close < $gx['put_wall']) $gexWallS = -1.5;
                    elseif (abs($close - $gx['put_wall']) <= 25) $gexWallS = 1.0;
                    elseif (abs($close - $gx['call_wall']) <= 25) $gexWallS = -1.0;
                    else $gexWallS = 0.0;
                }
            }
            $add(39, 'H', 'GEX Regime (+Pin / -Trend)', $gexRegimeS,
                $gx ? sprintf('%s (%.1fCr)', $gx['net_gex_cr'] >= 0 ? '+GEX' : '-GEX', $gx['net_gex_cr']) : 'N/A');
            $add(40, 'H', 'vs Zero Gamma Flip', $gexFlipS,
                ($gx && $gx['zero_gamma_flip'] > 0) ? sprintf('Flip %.0f (%+.0f)', $gx['zero_gamma_flip'], $close - $gx['zero_gamma_flip']) : 'N/A');
            $add(41, 'H', 'vs Call / Put Wall', $gexWallS,
                ($gx && $gx['call_wall'] > 0) ? sprintf('PW %.0f / CW %.0f', $gx['put_wall'], $gx['call_wall']) : 'N/A');

            $tp = $tpoBy5m[$bt] ?? null;
            $tpoSpS = null;
            $tpoTrapS = null;
            $tpoAlignedS = null;
            if ($tp) {
                $nearSp = false;
                foreach ($tp['single_prints'] as $spP) {
                    if (abs($close - $spP) <= 10) {
                        $nearSp = true;
                        break;
                    }
                }
                $tpoSpS = $nearSp ? ($prevBarClose !== null && $close >= $prevBarClose ? 1.0 : -1.0) : 0.0;

                $nearTrap = false;
                foreach ($tp['traps'] as $trP) {
                    if (abs($close - $trP) <= 10) {
                        $nearTrap = true;
                        break;
                    }
                }
                $tpoTrapS = $nearTrap ? ($prevBarClose !== null && $close >= $prevBarClose ? -1.0 : 1.0) : 0.0;

                $nearAligned = null;
                foreach ($tp['aligned'] as $al) {
                    if (abs($close - $al['price']) <= 10) {
                        $nearAligned = $al;
                        break;
                    }
                }
                $tpoAlignedS = $nearAligned ? ($nearAligned['delta'] >= 0 ? 1.5 : -1.5) : 0.0;
            }
            $add(42, 'H', 'TPO Single Print Zone', $tpoSpS,
                $tp ? sprintf('%d 1T lvls%s', count($tp['single_prints']), $tpoSpS ? ' (NEAR)' : '') : 'N/A');
            $add(43, 'H', 'Vol-TPO Trap (HVN+1T)', $tpoTrapS,
                $tp ? sprintf('%d traps%s', count($tp['traps']), $tpoTrapS ? ' (AT TRAP)' : '') : 'N/A');
            $add(44, 'H', 'Aligned LVN+1T+Δ', $tpoAlignedS,
                $tp ? sprintf('%d zones%s', count($tp['aligned']), $tpoAlignedS ? ' (ALIGNED)' : '') : 'N/A');

            $aucS = null;
            $aucRaw = 'N/A';
            if ($tp && isset($tp['auction'])) {
                $auc = $tp['auction'];
                $hiT = $auc['high_type'] ?? 'NEUTRAL';
                $loT = $auc['low_type'] ?? 'NEUTRAL';
                $nearHi = abs($close - ($auc['high_price'] ?? 0)) <= 15;
                $nearLo = abs($close - ($auc['low_price'] ?? 0)) <= 15;
                if ($nearHi) {
                    $aucS = $hiT === 'UNFINISHED_FLAT' ? 1.5 : ($hiT === 'FINISHED_TAIL' ? -1.5 : 0.0);
                    $aucRaw = "HI:{$hiT} ({$auc['high_ratio']}x)";
                } elseif ($nearLo) {
                    $aucS = $loT === 'UNFINISHED_FLAT' ? -1.5 : ($loT === 'FINISHED_TAIL' ? 1.5 : 0.0);
                    $aucRaw = "LO:{$loT} ({$auc['low_ratio']}x)";
                } else {
                    $aucS = 0.0;
                    $aucRaw = "H:{$hiT[0]} L:{$loT[0]}";
                }
            }
            $add(45, 'H', 'Top/Bot Row Auction', $aucS, $aucRaw);

            // ── GROUP F additions: Footprint Imbalance, 3/3 Triple Agree, Exhaustion & Peak 1m Anchor ──
            $fpA = $tp['fp'] ?? null;
            $imbScore = null;
            $imbRaw = 'N/A';
            $stackScore = null;
            $stackRaw = 'N/A';
            $exhScore = null;
            $exhRaw = 'N/A';
            $dExhScore = null;
            $dExhRaw = 'N/A';
            $peakScore = null;
            $peakRaw = 'N/A';

            if ($fpA) {
                $ib = (int) ($fpA['imb_buy'] ?? 0);
                $is = (int) ($fpA['imb_sell'] ?? 0);
                $mBullS = (int) ($fpA['max_bull_stack'] ?? 0);
                $mBearS = (int) ($fpA['max_bear_stack'] ?? 0);
                $netImb = $ib - $is;
                $imbScore = $netImb >= 3 ? 1.5 : ($netImb >= 1 ? 1.0 : ($netImb <= -3 ? -1.5 : ($netImb <= -1 ? -1.0 : 0.0)));
                $imbRaw = sprintf('B:%d S:%d (Δ%+d)', $ib, $is, $netImb);

                $tri = $fpA['triple_agree'] ?? null;
                if ($tri === 'BULL') {
                    $stackScore = 2.0;
                    $stackRaw = sprintf('3/3 BULL (%dx)', $mBullS);
                } elseif ($tri === 'BEAR') {
                    $stackScore = -2.0;
                    $stackRaw = sprintf('3/3 BEAR (%dx)', $mBearS);
                } elseif ($mBullS >= 3 && $mBullS >= $mBearS) {
                    $stackScore = 1.5;
                    $stackRaw = sprintf('STACK BUY %dx', $mBullS);
                } elseif ($mBearS >= 3) {
                    $stackScore = -1.5;
                    $stackRaw = sprintf('STACK SELL %dx', $mBearS);
                } else {
                    $stackScore = 0.0;
                    $stackRaw = sprintf('Max B:%d S:%d', $mBullS, $mBearS);
                }

                $exh = $fpA['exhaustion'] ?? null;
                if ($exh === 'TOP') {
                    $exhScore = -1.5;
                    $exhRaw = 'EXH TOP';
                } elseif ($exh === 'BOT') {
                    $exhScore = 1.5;
                    $exhRaw = 'EXH BOT';
                } else {
                    $exhScore = 0.0;
                    $exhRaw = 'None';
                }

                $dExh = $fpA['delta_exhaustion'] ?? null;
                if ($dExh && !empty($dExh['rank'])) {
                    $dr = (int) $dExh['rank'];
                    $dSide = (string) ($dExh['side'] ?? '');
                    $mag = $dr === 1 ? 2.0 : ($dr <= 3 ? 1.5 : 1.0);
                    $dExhScore = $dSide === 'TOP' ? -$mag : $mag;
                    $dExhRaw = sprintf('EX#%d %s (%s)', $dr, $dSide, $dExh['reason'] ?? '');
                } else {
                    $dExhScore = 0.0;
                    $dExhRaw = 'None';
                }

                $pkPrice = $fpA['peak_price'] ?? null;
                $pkSide = $fpA['peak_side'] ?? null;
                $pkMin = $fpA['peak_min'] ?? '';
                $pkQty = (int) ($fpA['peak_qty'] ?? 0);
                if ($pkPrice !== null && $pkQty > 0) {
                    $pkBroken = (bool) ($fpA['peak_broken'] ?? false);
                    $peakScore = $pkSide === 'BUY' ? ($pkBroken ? -1.0 : 1.0) : ($pkBroken ? 1.0 : -1.0);
                    $peakRaw = sprintf('%s %.0f @%s %s', $pkSide, $pkPrice, $pkMin, $pkBroken ? '(BRK)' : '');
                } else {
                    $peakScore = 0.0;
                    $peakRaw = 'None';
                }
            }
            $add(46, 'F', 'Footprint Diagonal Imb', $imbScore, $imbRaw);
            $add(47, 'F', 'Stacked Imb (3+) / 3/3', $stackScore, $stackRaw);
            $add(48, 'F', 'True Exhaustion', $exhScore, $exhRaw);
            $add(49, 'F', 'Peak 1m Anchor', $peakScore, $peakRaw);
            $add(50, 'F', 'Top 5 Δ Exhaustion', $dExhScore, $dExhRaw);

            // ── Compute 3-Timeframe Scores (5m, 15m, Day) per factor ───────────
            $activeCnt = 0; $bullCnt = 0; $bearCnt = 0;
            $sum5 = 0.0; $sum15 = 0.0; $sumD = 0.0; $maxMag = 0.0;
            $groups = [];
            foreach (self::GROUPS as $gk => $gl) {
                $groups[$gk] = ['label' => $gl, 's5' => 0.0, 's15' => 0.0, 'sd' => 0.0, 'max' => 0.0, 'active' => 0];
            }

            foreach ($fList as &$f) {
                $fid = $f['id'];
                if ($f['active']) {
                    $historyScores[$fid][] = $f['s5'];
                }
                $h = $historyScores[$fid] ?? [];
                $hLen = count($h);

                // 15m rolling weighted (last 3 active bars: 0.5 / 0.3 / 0.2)
                if ($hLen === 0) {
                    $s15 = 0.0; $sd = 0.0;
                } else {
                    $wSum = 0.0; $wTot = 0.0;
                    $weights = [0.50, 0.30, 0.20];
                    for ($k = 0; $k < min(3, $hLen); $k++) {
                        $wSum += $h[$hLen - 1 - $k] * $weights[$k];
                        $wTot += $weights[$k];
                    }
                    $s15 = $wTot > 0 ? $wSum / $wTot : 0.0;

                    // Day cumulative (09:15 → t) with gentle recency ramp (0.6 → 1.0)
                    $dSum = 0.0; $dTot = 0.0;
                    for ($k = 0; $k < $hLen; $k++) {
                        $w = 0.6 + 0.4 * ($k / max(1, $hLen - 1));
                        $dSum += $h[$k] * $w;
                        $dTot += $w;
                    }
                    $sd = $dTot > 0 ? $dSum / $dTot : 0.0;
                }

                $f['s5'] = round($f['s5'], 2);
                $f['s15'] = round($s15, 2);
                $f['sd'] = round($sd, 2);

                if ($f['active']) {
                    $activeCnt++;
                    if ($f['s5'] > 0) $bullCnt++;
                    elseif ($f['s5'] < 0) $bearCnt++;

                    $weight = ($f['group'] === 'E' || $f['group'] === 'B') ? 1.2 : 1.0;
                    $sum5 += $f['s5'] * $weight;
                    $sum15 += $s15 * $weight;
                    $sumD += $sd * $weight;
                    $maxMag += 1.5 * $weight;

                    $gk = $f['group'];
                    $groups[$gk]['s5'] += $f['s5'];
                    $groups[$gk]['s15'] += $s15;
                    $groups[$gk]['sd'] += $sd;
                    $groups[$gk]['max'] += 1.5;
                    $groups[$gk]['active']++;
                }
            }
            unset($f);

            $pct5 = $maxMag > 0 ? max(-100, min(100, round(($sum5 / $maxMag) * 100, 1))) : 0.0;
            $pct15 = $maxMag > 0 ? max(-100, min(100, round(($sum15 / $maxMag) * 100, 1))) : 0.0;
            $pctD = $maxMag > 0 ? max(-100, min(100, round(($sumD / $maxMag) * 100, 1))) : 0.0;

            foreach ($groups as $gk => &$gv) {
                $gv['pct_5m'] = $gv['max'] > 0 ? max(-100, min(100, round(($gv['s5'] / $gv['max']) * 100, 1))) : 0.0;
                $gv['pct_15m'] = $gv['max'] > 0 ? max(-100, min(100, round(($gv['s15'] / $gv['max']) * 100, 1))) : 0.0;
                $gv['pct_day'] = $gv['max'] > 0 ? max(-100, min(100, round(($gv['sd'] / $gv['max']) * 100, 1))) : 0.0;
            }
            unset($gv);

            // Regime & Alignment Classification
            $regime = 'SIDEWAYS';
            if ($pctD >= 30 && $pct15 >= 20) $regime = 'TREND_BULL';
            elseif ($pctD <= -30 && $pct15 <= -20) $regime = 'TREND_BEAR';
            elseif (($pctD >= 25 && $pct15 <= -15) || ($pctD <= -25 && $pct15 >= 15)) $regime = 'VOLATILE';

            $alignment = 'NEUTRAL';
            if ($pct5 > 15 && $pct15 > 15 && $pctD > 15) $alignment = 'ALIGNED_BULL';
            elseif ($pct5 < -15 && $pct15 < -15 && $pctD < -15) $alignment = 'ALIGNED_BEAR';
            elseif ($pct5 > 15 && $pct15 > 15 && $pctD < -10) $alignment = 'REVERSAL_UP';
            elseif ($pct5 < -15 && $pct15 < -15 && $pctD > 10) $alignment = 'REVERSAL_DOWN';
            elseif (abs($pct5 - $pctD) >= 45) $alignment = 'CONFLICT';

            // Persistence streak on aligned composite
            if ($pct15 >= 25 && $pctD >= 15) $persistence = $persistence >= 0 ? $persistence + 1 : 1;
            elseif ($pct15 <= -25 && $pctD <= -15) $persistence = $persistence <= 0 ? $persistence - 1 : -1;
            else $persistence = 0;

            $shadowTriggered = false;
            $shadowDir = null;
            if ($bt >= '09:30' && $bt <= '13:30' && abs($persistence) >= 2) {
                $shadowTriggered = true;
                $shadowDir = $persistence > 0 ? 'BULL' : 'BEAR';
                $triggerCount++;
            }

            // Story sentence
            $storyParts = [];
            if ($vwap > 0) $storyParts[] = ($close >= $vwap ? 'Above' : 'Below') . ' VWAP (' . number_format($vwap, 0) . ')';
            if ($poc > 0) $storyParts[] = ($close >= $poc ? 'Above' : 'Below') . ' POC (' . number_format($poc, 0) . ')';
            if ($brokeAllPriorHi) $storyParts[] = 'ORB/All-Prior High Break';
            if ($brokeAllPriorLo) $storyParts[] = 'ORB/All-Prior Low Break';
            if ($atmDualStreak >= 2) $storyParts[] = "CE SC+PE SB streak ({$atmDualStreak}b)";
            if ($atmDualStreak <= -2) $storyParts[] = 'PE SC+CE SB streak (' . abs($atmDualStreak) . 'b)';
            if ($vpShape !== '') $storyParts[] = "VP:{$vpShape}";
            if ($ev !== '' && $ev !== 'CHOP') $storyParts[] = "OF:{$ev}";
            if ($dm && $dm['ice_max'] >= 60) $storyParts[] = "Ice:{$dm['ice_max']}%";
            $storyParts[] = "5m:{$pct5}% | 15m:{$pct15}% | Day:{$pctD}%";
            $story = implode(' · ', $storyParts);

            $pendingBars[] = [
                'symbol' => $symbol,
                'trade_date' => $date,
                'bar_time' => $bt,
                'open_price' => round($open, 2),
                'high_price' => round($high, 2),
                'low_price' => round($low, 2),
                'close_price' => round($close, 2),
                'vwap' => $vwap > 0 ? round($vwap, 2) : null,
                'poc' => $poc > 0 ? round($poc, 2) : null,
                'vah' => $vah > 0 ? round($vah, 2) : null,
                'val' => $val > 0 ? round($val, 2) : null,
                'score_5m' => $pct5,
                'score_15m' => $pct15,
                'score_day' => $pctD,
                'active_factors_count' => $activeCnt,
                'bull_factors_count' => $bullCnt,
                'bear_factors_count' => $bearCnt,
                'regime' => $regime,
                'persistence_bars' => $persistence,
                'alignment_state' => $alignment,
                'shadow_triggered' => $shadowTriggered,
                'shadow_direction' => $shadowDir,
                'story_text' => $story,
                'groups_json' => json_encode($groups),
                'factors_json' => json_encode($fList),
                'prev_day_json' => json_encode($prevDay),
                'created_at' => now(),
                'updated_at' => now(),
            ];

            // Update running state for next bar
            $runHi = $runHi === null ? $high : max($runHi, $high);
            $runLo = $runLo === null ? $low : min($runLo, $low);
            $prevBarClose = $close;
            $prevBarHigh = $high;
            $prevBarLow = $low;
            if ($poc > 0) $prevPoc = $poc;
            if ($oisq !== null) $prevOisq = $oisq;
            if ($cvd !== null) $prevCvd = $cvd;
        }

        // 3. Auto-grade forward outcomes (+30m, +60m, EOD)
        $cnt = count($pendingBars);
        $eodClose = $cnt > 0 ? (float) $pendingBars[$cnt - 1]['close_price'] : 0.0;
        for ($i = 0; $i < $cnt; $i++) {
            $entry = (float) $pendingBars[$i]['close_price'];
            $pendingBars[$i]['fwd_30m_pts'] = isset($pendingBars[$i + 6]) ? round((float) $pendingBars[$i + 6]['close_price'] - $entry, 2) : null;
            $pendingBars[$i]['fwd_60m_pts'] = isset($pendingBars[$i + 12]) ? round((float) $pendingBars[$i + 12]['close_price'] - $entry, 2) : null;
            $pendingBars[$i]['fwd_eod_pts'] = round($eodClose - $entry, 2);
        }

        if ($persist && $cnt > 0) {
            DB::table('market_story_5m_snapshots')->upsert(
                $pendingBars,
                ['symbol', 'trade_date', 'bar_time'],
                [
                    'open_price', 'high_price', 'low_price', 'close_price', 'vwap', 'poc', 'vah', 'val',
                    'score_5m', 'score_15m', 'score_day', 'active_factors_count', 'bull_factors_count',
                    'bear_factors_count', 'regime', 'persistence_bars', 'alignment_state',
                    'shadow_triggered', 'shadow_direction', 'fwd_30m_pts', 'fwd_60m_pts', 'fwd_eod_pts',
                    'story_text', 'groups_json', 'factors_json', 'prev_day_json', 'updated_at',
                ]
            );
        }

        return ['date' => $date, 'bars' => $cnt, 'triggers' => $triggerCount];
    }

    private function loadPrevDayContext(string $date, string $symbol): array
    {
        $prevOiDate = DB::table('oi_5m_summary')
            ->where('symbol', $symbol)
            ->where('trade_date', '<', $date)
            ->max('trade_date');

        $ctx = [
            'prev_date' => $prevOiDate,
            'high' => 0.0,
            'low' => 0.0,
            'close' => 0.0,
            'poc' => 0.0,
            'vah' => 0.0,
            'val' => 0.0,
            'vwap' => 0.0,
            'shape' => '',
            'bias' => '',
            'max_abs_delta' => 0,
        ];

        if ($prevOiDate) {
            $oiAgg = DB::table('oi_5m_summary')
                ->where('symbol', $symbol)
                ->where('trade_date', $prevOiDate)
                ->where('spot_close', '>', 0)
                ->selectRaw('MAX(spot_close) as hi, MIN(spot_close) as lo')
                ->first();
            $lastSpot = DB::table('oi_5m_summary')
                ->where('symbol', $symbol)
                ->where('trade_date', $prevOiDate)
                ->where('spot_close', '>', 0)
                ->orderByDesc('bar_time')
                ->value('spot_close');
            $ctx['high'] = (float) ($oiAgg->hi ?? 0);
            $ctx['low'] = (float) ($oiAgg->lo ?? 0);
            $ctx['close'] = (float) ($lastSpot ?? 0);
        }

        if (Schema::hasTable('volume_profile_shape_snapshots')) {
            $pVp = DB::table('volume_profile_shape_snapshots')
                ->where('symbol', $symbol)
                ->where('trade_date', '<', $date)
                ->orderByDesc('trade_date')
                ->orderByDesc('bar_time')
                ->first();
            if ($pVp) {
                $ctx['poc'] = (float) $pVp->poc;
                $ctx['vah'] = (float) $pVp->vah;
                $ctx['val'] = (float) $pVp->val;
                $ctx['vwap'] = (float) $pVp->vwap;
                $ctx['shape'] = (string) $pVp->shape;
                $ctx['bias'] = (string) $pVp->bias;
            }
        }

        if (Schema::hasTable('order_flow_5m_candles_history')) {
            $pOfDate = DB::table('order_flow_5m_candles_history')
                ->where('symbol', $symbol)
                ->where('trade_date', '<', $date)
                ->max('trade_date');
            if ($pOfDate) {
                $ctx['max_abs_delta'] = (int) DB::table('order_flow_5m_candles_history')
                    ->where('symbol', $symbol)
                    ->where('trade_date', $pOfDate)
                    ->selectRaw('MAX(ABS(net_delta)) as md')
                    ->value('md');
            }
        }

        return $ctx;
    }

    private function firstPos(array $vals): float
    {
        foreach ($vals as $v) {
            $f = (float) $v;
            if ($f > 0) {
                return $f;
            }
        }
        return 0.0;
    }

    /**
     * Pre-load nearest-expiry Gamma Exposure (GEX) summary keyed by 5m bar time.
     * Strictly read-only on option_chains / option_chains_history.
     *
     * @return array<string, array{net_gex_cr: float, call_wall: float, put_wall: float, zero_gamma_flip: float}>
     */
    private function loadGexTimeline(string $date, string $symbol): array
    {
        try {
            $lotSize = $symbol === 'BANKNIFTY' ? 30 : 75;
            $today = now('Asia/Kolkata')->toDateString();
            $table = ($date === $today && Schema::hasTable('option_chains')
                && DB::table('option_chains')->where('trading_symbol', $symbol)->exists())
                ? 'option_chains'
                : 'option_chains_history';

            if (!Schema::hasTable($table)) {
                return [];
            }

            $expiry = DB::table($table)
                ->where('trading_symbol', $symbol)
                ->where('captured_at', '>=', "{$date} 09:00:00")
                ->where('captured_at', '<=', "{$date} 15:35:00")
                ->where('expiry', '>=', $date)
                ->orderBy('expiry')
                ->value('expiry');

            if (!$expiry) {
                return [];
            }

            $rows = DB::table($table)
                ->where('trading_symbol', $symbol)
                ->where('expiry', $expiry)
                ->where('captured_at', '>=', "{$date} 09:15:00")
                ->where('captured_at', '<=', "{$date} 15:30:00")
                ->get(['captured_at', 'strike_price', 'option_type', 'oi', 'gamma', 'underlying_spot_price']);

            if ($rows->isEmpty()) {
                return [];
            }

            $byTs = [];
            foreach ($rows as $r) {
                $ts = substr((string) $r->captured_at, 11, 5);
                $byTs[$ts][] = $r;
            }
            ksort($byTs);

            $out = [];
            foreach ($byTs as $ts => $snap) {
                $spot = 0.0;
                $byStrike = [];
                foreach ($snap as $r) {
                    if ($spot <= 0 && (float) ($r->underlying_spot_price ?? 0) > 0) {
                        $spot = (float) $r->underlying_spot_price;
                    }
                    $k = (float) $r->strike_price;
                    $g = (float) ($r->gamma ?? 0);
                    $oi = (int) ($r->oi ?? 0);
                    $isCe = strtoupper((string) $r->option_type) === 'CE';
                    if (!isset($byStrike[$k])) {
                        $byStrike[$k] = ['ce' => 0.0, 'pe' => 0.0];
                    }
                    $gexCr = ($oi * $g * $spot * $lotSize) / 10000000.0;
                    if ($isCe) {
                        $byStrike[$k]['ce'] += $gexCr;
                    } else {
                        $byStrike[$k]['pe'] -= $gexCr;
                    }
                }
                if ($spot <= 0 || empty($byStrike)) {
                    continue;
                }
                ksort($byStrike);
                $netGex = 0.0;
                $cwStrike = 0.0; $cwVal = -PHP_FLOAT_MAX;
                $pwStrike = 0.0; $pwVal = -PHP_FLOAT_MAX;
                $prevK = null; $prevNet = null; $flip = 0.0; $minFlipDist = PHP_FLOAT_MAX;

                foreach ($byStrike as $k => $v) {
                    $sNet = $v['ce'] + $v['pe'];
                    $netGex += $sNet;
                    if ($v['ce'] > $cwVal) { $cwVal = $v['ce']; $cwStrike = (float) $k; }
                    if (abs($v['pe']) > $pwVal) { $pwVal = abs($v['pe']); $pwStrike = (float) $k; }
                    if ($prevK !== null && (($prevNet < 0 && $sNet >= 0) || ($prevNet >= 0 && $sNet < 0))) {
                        $denom = abs($sNet - $prevNet);
                        $interp = $denom > 0 ? $prevK + ((0 - $prevNet) / ($sNet - $prevNet)) * ($k - $prevK) : $k;
                        $dist = abs($interp - $spot);
                        if ($dist < $minFlipDist) {
                            $minFlipDist = $dist;
                            $flip = round($interp, 2);
                        }
                    }
                    $prevK = (float) $k;
                    $prevNet = $sNet;
                }

                $m5 = sprintf('%02d:%02d', (int) substr($ts, 0, 2), intdiv((int) substr($ts, 3, 2), 5) * 5);
                $out[$m5] = [
                    'net_gex_cr'      => round($netGex, 2),
                    'call_wall'       => $cwStrike,
                    'put_wall'        => $pwStrike,
                    'zero_gamma_flip' => $flip,
                ];
            }

            // Forward-fill 5m gaps cleanly
            $filled = [];
            $last = null;
            for ($m = 9 * 60 + 15; $m <= 15 * 60 + 25; $m += 5) {
                $slot = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
                if (isset($out[$slot])) {
                    $last = $out[$slot];
                }
                if ($last !== null) {
                    $filled[$slot] = $last;
                }
            }
            return $filled;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Pre-load developing 30m TPO single prints, HVN+1T traps, and LVN+1T+Delta aligned zones per 5m bar.
     * Strictly read-only on order_flow_traded_volumes with zero lookahead.
     *
     * @return array<string, array{single_prints: float[], traps: float[], aligned: array<int, array{price: float, delta: int}>}>
     */
    private function loadTpoTimeline(string $date, string $symbol, float $step = 5.0): array
    {
        try {
            if (!Schema::hasTable('order_flow_traded_volumes')) {
                return [];
            }

            $primaryInstrument = DB::table('order_flow_traded_volumes')
                ->where('trade_date', $date)
                ->where('symbol', $symbol)
                ->whereNotNull('instrument')
                ->where('instrument', '!=', '')
                ->select('instrument', DB::raw('COUNT(*) as cnt'))
                ->groupBy('instrument')
                ->orderByDesc('cnt')
                ->value('instrument');

            $q = DB::table('order_flow_traded_volumes')
                ->where('trade_date', $date)
                ->where('symbol', $symbol)
                ->where('quantity', '<=', 50000);
            if ($primaryInstrument) {
                $q->where('instrument', $primaryInstrument);
            }

            $ticks = $q->orderBy('trade_time')
                ->get(['trade_time', 'side', 'price', 'quantity']);

            if ($ticks->isEmpty()) {
                return [];
            }

            $openMins = 9 * 60 + 15;
            $bins = [];
            $slotTicks = [];
            $barFootprint = [];
            $bar1mPrice = [];
            $barVol = [];
            $barDelta = [];
            foreach ($ticks as $t) {
                $tt = substr((string) $t->trade_time, 0, 5);
                if (strlen($tt) < 5) continue;
                $mins = ((int) substr($tt, 0, 2)) * 60 + ((int) substr($tt, 3, 2));
                if ($mins < $openMins || $mins > 15 * 60 + 29) continue;
                $m5 = $openMins + (int) (floor(($mins - $openMins) / 5) * 5);
                $m5Key = sprintf('%02d:%02d', intdiv($m5, 60), $m5 % 60);
                $tpoIdx = (int) floor(($mins - $openMins) / 30);
                $pBin = round(((float) $t->price) / $step) * $step;
                $qty = (int) $t->quantity;
                $isAsk = strtoupper((string) $t->side) === 'ASK';
                $signed = $isAsk ? $qty : -$qty;
                $slotTicks[$m5Key][] = [$pBin, $qty, $signed, $tpoIdx];

                $pk = (string) $pBin;
                if (!isset($barFootprint[$m5Key][$pk])) {
                    $barFootprint[$m5Key][$pk] = ['p' => $pBin, 'ask' => 0, 'bid' => 0];
                }
                if ($isAsk) {
                    $barFootprint[$m5Key][$pk]['ask'] += $qty;
                } else {
                    $barFootprint[$m5Key][$pk]['bid'] += $qty;
                }

                if (!isset($bar1mPrice[$m5Key][$tt][$pk])) {
                    $bar1mPrice[$m5Key][$tt][$pk] = ['p' => $pBin, 'ask' => 0, 'bid' => 0, 'tot' => 0];
                }
                $bar1mPrice[$m5Key][$tt][$pk]['tot'] += $qty;
                if ($isAsk) {
                    $bar1mPrice[$m5Key][$tt][$pk]['ask'] += $qty;
                } else {
                    $bar1mPrice[$m5Key][$tt][$pk]['bid'] += $qty;
                }

                $barVol[$m5Key] = ($barVol[$m5Key] ?? 0) + $qty;
                $barDelta[$m5Key] = ($barDelta[$m5Key] ?? 0) + $signed;
            }

            $avg5mVol = count($barVol) > 0 ? array_sum($barVol) / count($barVol) : 0.0;
            $prevM5Key = null;
            $prevBarHighFp = null;
            $prevBarLowFp = null;
            $prevPeakInfo = null;
            $barOhlcFp = [];
            foreach ($slotTicks as $mk => $items) {
                $fOpen = $items[0][0] ?? 0.0;
                $fHigh = $fOpen;
                $fLow = $fOpen;
                $fClose = $fOpen;
                foreach ($items as [$pBin]) {
                    if ($pBin > $fHigh) $fHigh = $pBin;
                    if ($pBin < $fLow) $fLow = $pBin;
                    $fClose = $pBin;
                }
                $barOhlcFp[$mk] = ['o' => $fOpen, 'h' => $fHigh, 'l' => $fLow, 'c' => $fClose];
            }

            ksort($slotTicks);
            $out = [];
            foreach ($slotTicks as $m5Key => $items) {
                foreach ($items as [$pBin, $qty, $signed, $tpoIdx]) {
                    $k = (string) $pBin;
                    if (!isset($bins[$k])) {
                        $bins[$k] = ['p' => $pBin, 'v' => 0, 'd' => 0, 'tpo' => []];
                    }
                    $bins[$k]['v'] += $qty;
                    $bins[$k]['d'] += $signed;
                    $bins[$k]['tpo'][$tpoIdx] = true;
                }

                $cnt = count($bins);
                if ($cnt === 0) continue;
                $sumV = 0; $maxV = 0; $maxAbsD = 0;
                foreach ($bins as $b) {
                    $sumV += $b['v'];
                    if ($b['v'] > $maxV) $maxV = $b['v'];
                    $ad = abs($b['d']);
                    if ($ad > $maxAbsD) $maxAbsD = $ad;
                }
                $avgV = $sumV / $cnt;
                $hvnThr = $maxV * 0.55;
                $lvnThr = $avgV * 0.55;
                $deltaThr = $maxAbsD * 0.45;

                $sp = []; $traps = []; $aligned = [];
                $topBin = null; $botBin = null;
                foreach ($bins as $b) {
                    $tCnt = count($b['tpo']);
                    $isSp = ($tCnt === 1);
                    if ($isSp) $sp[] = (float) $b['p'];
                    if ($isSp && $maxV > 0 && $b['v'] >= $hvnThr) $traps[] = (float) $b['p'];
                    if ($isSp && $avgV > 0 && $b['v'] <= $lvnThr && $maxAbsD > 0 && abs($b['d']) >= $deltaThr) {
                        $aligned[] = ['price' => (float) $b['p'], 'delta' => (int) $b['d']];
                    }
                    if ($topBin === null || $b['p'] > $topBin['p']) $topBin = $b;
                    if ($botBin === null || $b['p'] < $botBin['p']) $botBin = $b;
                }
                $hiRatio = ($topBin && $avgV > 0) ? round($topBin['v'] / $avgV, 2) : 0.0;
                $loRatio = ($botBin && $avgV > 0) ? round($botBin['v'] / $avgV, 2) : 0.0;
                $hiType = $hiRatio >= 0.45 ? 'UNFINISHED_FLAT' : ($hiRatio <= 0.15 ? 'FINISHED_TAIL' : 'NEUTRAL');
                $loType = $loRatio >= 0.45 ? 'UNFINISHED_FLAT' : ($loRatio <= 0.15 ? 'FINISHED_TAIL' : 'NEUTRAL');

                // Footprint Diagonal & Stacked Imbalances + 3/3 Triple Agree + Exhaustion + Peak 1m Anchor
                $fpLevels = $barFootprint[$m5Key] ?? [];
                usort($fpLevels, fn ($a, $b) => $a['p'] <=> $b['p']);
                $imbBuyCnt = 0; $imbSellCnt = 0;
                $bullStack = 0; $maxBullStack = 0;
                $bearStack = 0; $maxBearStack = 0;
                $maxStepGap = $step * 2.0;
                for ($k = 1; $k < count($fpLevels); $k++) {
                    $lvlL = $fpLevels[$k - 1];
                    $lvlH = $fpLevels[$k];
                    if (($lvlH['p'] - $lvlL['p']) > $maxStepGap) {
                        $bullStack = 0;
                        $bearStack = 0;
                        continue;
                    }
                    $askAbove = (int) $lvlH['ask'];
                    $bidBelow = (int) $lvlL['bid'];
                    if ($askAbove >= 100 && $askAbove >= max(50, $bidBelow * 2.5)) {
                        $imbBuyCnt++;
                        $bullStack++;
                        if ($bullStack > $maxBullStack) $maxBullStack = $bullStack;
                    } else {
                        $bullStack = 0;
                    }
                    if ($bidBelow >= 100 && $bidBelow >= max(50, $askAbove * 2.5)) {
                        $imbSellCnt++;
                        $bearStack++;
                        if ($bearStack > $maxBearStack) $maxBearStack = $bearStack;
                    } else {
                        $bearStack = 0;
                    }
                }

                $curOhlc = $barOhlcFp[$m5Key] ?? ['o' => 0, 'h' => 0, 'l' => 0, 'c' => 0];
                $curV = $barVol[$m5Key] ?? 0;
                $curD = $barDelta[$m5Key] ?? 0;

                // Exhaustion (push volume < 65% of prior bar at equal/new high or low)
                $exhaustion = null;
                if ($prevM5Key !== null) {
                    $pV = $barVol[$prevM5Key] ?? 0;
                    if ($pV >= $avg5mVol * 0.7 && $curV > 0 && $curV < $pV * 0.65) {
                        if ($curOhlc['h'] >= $prevBarHighFp - 3 && $curOhlc['c'] > $curOhlc['o']) {
                            $exhaustion = 'TOP';
                        } elseif ($curOhlc['l'] <= $prevBarLowFp + 3 && $curOhlc['c'] < $curOhlc['o']) {
                            $exhaustion = 'BOT';
                        }
                    }
                }

                // Delta Exhaustion (Top 5 rolling up to current bar — zero lookahead, auto-shifts on stronger bar)
                static $deltaExhPoolByDate = [];
                $poolKey = $symbol . '|' . $date;
                if ($prevM5Key === null) {
                    $deltaExhPoolByDate[$poolKey] = [];
                }
                $deltaExhInfo = null;
                if ($prevM5Key !== null) {
                    $pDEx = $barDelta[$prevM5Key] ?? 0;
                    $pOhlcEx = $barOhlcFp[$prevM5Key] ?? ['o' => 0, 'h' => 0, 'l' => 0, 'c' => 0];
                    if ($curD !== 0 || $pDEx !== 0) {
                        $exRange = max(0.5, $curOhlc['h'] - $curOhlc['l']);
                        $upWick = max(0.0, $curOhlc['h'] - max($curOhlc['o'], $curOhlc['c']));
                        $dnWick = max(0.0, min($curOhlc['o'], $curOhlc['c']) - $curOhlc['l']);
                        $isGreenEx = $curOhlc['c'] >= $curOhlc['o'];

                        // TOP (Buying Exhaustion)
                        $pushHiEx = ($curOhlc['h'] >= $prevBarHighFp - 2) || ($isGreenEx && $curOhlc['c'] >= $pOhlcEx['c']);
                        $topDropEx = ($pDEx > 0 && $curD < $pDEx * 0.65);
                        $topFlipEx = ($isGreenEx && $curD < 0);
                        if ($pushHiEx && ($topDropEx || $topFlipEx)) {
                            $swing = max(0, $pDEx - $curD);
                            $divMag = $topFlipEx ? abs($curD) : 0;
                            $score = ($swing * 0.75 + $divMag * 1.1) * (1 + ($upWick / $exRange) * 0.6) * ($curOhlc['h'] > $prevBarHighFp ? 1.2 : 1.0);
                            if ($score > 0) {
                                $deltaExhPoolByDate[$poolKey][] = [
                                    'time'   => $m5Key,
                                    'side'   => 'TOP',
                                    'reason' => $topFlipEx ? 'G/−Δ' : ($curD <= 0 ? '+Δ→−Δ' : 'Δ Weak'),
                                    'score'  => $score,
                                ];
                            }
                        }

                        // BOT (Selling Exhaustion)
                        $pushLoEx = ($curOhlc['l'] <= $prevBarLowFp + 2) || (!$isGreenEx && $curOhlc['c'] <= $pOhlcEx['c']);
                        $botDropEx = ($pDEx < 0 && $curD > $pDEx * 0.65);
                        $botFlipEx = (!$isGreenEx && $curD > 0);
                        if ($pushLoEx && ($botDropEx || $botFlipEx)) {
                            $swing = max(0, $curD - $pDEx);
                            $divMag = $botFlipEx ? abs($curD) : 0;
                            $score = ($swing * 0.75 + $divMag * 1.1) * (1 + ($dnWick / $exRange) * 0.6) * ($curOhlc['l'] < $prevBarLowFp ? 1.2 : 1.0);
                            if ($score > 0) {
                                $deltaExhPoolByDate[$poolKey][] = [
                                    'time'   => $m5Key,
                                    'side'   => 'BOT',
                                    'reason' => $botFlipEx ? 'R/+Δ' : ($curD >= 0 ? '−Δ→+Δ' : 'Δ Weak'),
                                    'score'  => $score,
                                ];
                            }
                        }

                        // Keep only Top 5 seen so far (shifts out weakest)
                        if (!empty($deltaExhPoolByDate[$poolKey])) {
                            usort($deltaExhPoolByDate[$poolKey], fn ($a, $b) => $b['score'] <=> $a['score']);
                            $deltaExhPoolByDate[$poolKey] = array_slice($deltaExhPoolByDate[$poolKey], 0, 5);
                            foreach ($deltaExhPoolByDate[$poolKey] as $ri => $entry) {
                                if ($entry['time'] === $m5Key) {
                                    $deltaExhInfo = [
                                        'rank'   => $ri + 1,
                                        'side'   => $entry['side'],
                                        'reason' => $entry['reason'],
                                        'score'  => round($entry['score'], 1),
                                    ];
                                    break;
                                }
                            }
                        }
                    }
                }

                // 3/3 Triple Agree (prev bar absorption + >=3 diagonal stacked imbalances + delta flip)
                $tripleAgree = null;
                if ($prevM5Key !== null) {
                    $pD = $barDelta[$prevM5Key] ?? 0;
                    $pO = $barOhlcFp[$prevM5Key] ?? ['o' => 0, 'h' => 0, 'l' => 0, 'c' => 0];
                    $pRange = max(1.0, $pO['h'] - $pO['l']);
                    $bullAbsPrev = ($pD <= -1000 && ($pO['c'] - $pO['l']) >= $pRange * 0.35);
                    $bearAbsPrev = ($pD >= 1000 && ($pO['h'] - $pO['c']) >= $pRange * 0.35);
                    if ($bullAbsPrev && $maxBullStack >= 3 && $curD > 0 && $curOhlc['c'] > $curOhlc['o']) {
                        $tripleAgree = 'BULL';
                    } elseif ($bearAbsPrev && $maxBearStack >= 3 && $curD < 0 && $curOhlc['c'] < $curOhlc['o']) {
                        $tripleAgree = 'BEAR';
                    }
                }

                // Peak 1m anchor inside this 5m bar
                $pkMin = null; $pkPrice = null; $pkQty = 0; $pkAsk = 0; $pkBid = 0;
                foreach (($bar1mPrice[$m5Key] ?? []) as $mStr => $pMap) {
                    foreach ($pMap as $ps) {
                        if ($ps['tot'] > $pkQty) {
                            $pkQty = $ps['tot'];
                            $pkMin = $mStr;
                            $pkPrice = (float) $ps['p'];
                            $pkAsk = $ps['ask'];
                            $pkBid = $ps['bid'];
                        }
                    }
                }
                $pkSide = $pkAsk >= $pkBid ? 'BUY' : 'SELL';
                // No lookahead: report whether the *previous* bar's peak was broken by this bar's close
                $pkBrokenPrev = false;
                if ($prevPeakInfo !== null && $prevPeakInfo['price'] !== null) {
                    $pkBrokenPrev = ($prevPeakInfo['side'] === 'BUY')
                        ? ($curOhlc['c'] < $prevPeakInfo['price'])
                        : ($curOhlc['c'] > $prevPeakInfo['price']);
                }

                $out[$m5Key] = [
                    'single_prints' => $sp,
                    'traps'         => $traps,
                    'aligned'       => $aligned,
                    'auction'       => [
                        'high_price' => $topBin ? (float) $topBin['p'] : 0.0,
                        'high_ratio' => $hiRatio,
                        'high_type'  => $hiType,
                        'low_price'  => $botBin ? (float) $botBin['p'] : 0.0,
                        'low_ratio'  => $loRatio,
                        'low_type'   => $loType,
                    ],
                    'fp'            => [
                        'imb_buy'        => $imbBuyCnt,
                        'imb_sell'       => $imbSellCnt,
                        'max_bull_stack' => $maxBullStack,
                        'max_bear_stack' => $maxBearStack,
                        'triple_agree'     => $tripleAgree,
                        'exhaustion'       => $exhaustion,
                        'delta_exhaustion' => $deltaExhInfo,
                        'peak_min'         => $pkMin,
                        'peak_price'     => $pkPrice,
                        'peak_side'      => $pkSide,
                        'peak_qty'       => $pkQty,
                        'peak_broken'    => $pkBrokenPrev,
                    ],
                ];

                $prevM5Key = $m5Key;
                $prevBarHighFp = $curOhlc['h'];
                $prevBarLowFp = $curOhlc['l'];
                $prevPeakInfo = ['price' => $pkPrice, 'side' => $pkSide];
            }

            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }
}
