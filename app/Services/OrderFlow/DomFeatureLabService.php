<?php

namespace App\Services\OrderFlow;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DOM 30 & Order Flow Feature Research Lab.
 *
 * Evaluates pure-data tape and 30-level book features across any date range
 * (From/To or specific picked dates) and returns:
 *  - Column-level data readiness / fill percentage audit
 *  - Live / latest-bar feature state for real-market watching
 *  - Per-feature Win Rate %, Avg pts, Median pts, Winning Days %, LONG/SHORT split
 *  - Per-day breakdown and recent signal timeline with +5m / +15m / +30m outcomes
 */
class DomFeatureLabService
{
    public const DEFAULT_MAX_QTY = 5000;
    public const VALID_TIMEFRAMES = [1, 3, 5, 15];

    /**
     * Catalog of all research features (metadata shown in UI & live watcher).
     */
    public const FEATURE_CATALOG = [
        'baseline_follow_delta' => [
            'name'        => 'Baseline: Follow Delta (|dr| ≥ 0.25)',
            'short'       => 'Follow Delta',
            'group'       => 'BASELINE',
            'expectation' => 'EXTEND',
            'data_source' => 'TAPE',
            'formula'     => 'Follow sign of net delta when |buy - sell| / total ≥ 0.25',
            'desc'        => 'Control benchmark to verify whether blindly chasing aggressive delta beats or loses to each feature.',
        ],
        'effort_result_fade' => [
            'name'        => 'Effort vs. Result: High Vol + Low Impact',
            'short'       => 'Effort/Result Fade',
            'group'       => 'TAPE',
            'expectation' => 'REVERSE',
            'data_source' => 'TAPE',
            'formula'     => 'Vol ≥ 1.4× 30m avg & PriceImpact ≤ 0.5× avg & |dr| ≥ 0.15 → Fade delta',
            'desc'        => 'Heavy aggressive volume producing tiny price move indicates passive absorption; fades the aggressor.',
        ],
        'avg_trade_size_fade' => [
            'name'        => 'Avg Trade Size ≥ 1.35× + Delta (Fade)',
            'short'       => 'Avg Size Fade',
            'group'       => 'TAPE',
            'expectation' => 'REVERSE',
            'data_source' => 'TAPE',
            'formula'     => '(total_qty / tick_count) ≥ 1.35× 30m avg & |dr| ≥ 0.20 → Fade delta',
            'desc'        => 'Large aggressive average print clusters frequently get absorbed by passive limit liquidity.',
        ],
        'avg_trade_size_extend' => [
            'name'        => 'Avg Trade Size ≥ 1.35× + Delta (Extend)',
            'short'       => 'Avg Size Extend',
            'group'       => 'TAPE',
            'expectation' => 'EXTEND',
            'data_source' => 'TAPE',
            'formula'     => '(total_qty / tick_count) ≥ 1.35× 30m avg & |dr| ≥ 0.20 → Follow delta',
            'desc'        => 'Comparison side of Avg Trade Size to confirm whether Fade or Extend dominates in current regime.',
        ],
        'combo_absorb_bigsize' => [
            'name'        => 'Combo: Low Impact + Large Avg Size (Fade)',
            'short'       => 'Absorb + Size Combo',
            'group'       => 'TAPE',
            'expectation' => 'REVERSE',
            'data_source' => 'TAPE',
            'formula'     => 'Vol ≥ 1.2× & Impact ≤ 0.65× & AvgSize ≥ 1.2× & |dr| ≥ 0.15 → Fade delta',
            'desc'        => 'Combines Effort/Result absorption with oversized trade clusters for higher-selectivity fades.',
        ],
        'vacuum_move_extend' => [
            'name'        => 'Vacuum Move: Low Vol + High Impact',
            'short'       => 'Vacuum Extend',
            'group'       => 'TAPE',
            'expectation' => 'EXTEND',
            'data_source' => 'TAPE',
            'formula'     => 'Vol ≤ 1.1× avg & Impact ≥ 1.8× avg & body aligned with delta → Extend',
            'desc'        => 'Tests whether thin-book fast price displacements continue or mean-revert.',
        ],
        'trapped_traders_rev' => [
            'name'        => 'Trapped Traders: Delta vs. Close Position',
            'short'       => 'Trapped ClosePos',
            'group'       => 'TAPE',
            'expectation' => 'REVERSE',
            'data_source' => 'TAPE',
            'formula'     => 'Delta ≥ +0.20 closing in bottom 30% of range (or vice versa) → Reverse',
            'desc'        => 'Aggressive buyers/sellers trapped at the wrong extreme of the bar.',
        ],
        'delta_accel_extend' => [
            'name'        => 'Delta Acceleration (Rising Pace + Trend)',
            'short'       => 'Delta Accel',
            'group'       => 'TAPE',
            'expectation' => 'EXTEND',
            'data_source' => 'TAPE',
            'formula'     => 'Current bar delta > 1.25× prev bar delta (same sign) & price confirms',
            'desc'        => 'Checks if accelerating aggressive flow fuels continuation or exhausts.',
        ],
        'hl_delta_flip_rev' => [
            'name'        => 'New 3-Bar High/Low + Delta Flip',
            'short'       => 'H/L Delta Flip',
            'group'       => 'TAPE',
            'expectation' => 'REVERSE',
            'data_source' => 'TAPE',
            'formula'     => 'New 3-bar high with negative delta (or new low with positive delta)',
            'desc'        => 'Classic momentum divergence / exhaustion flip at local extremes.',
        ],
        'big_print_fade' => [
            'name'        => 'Single Big Print Spike (≥ 2.5× 30m Avg)',
            'short'       => 'Big Print Fade',
            'group'       => 'TAPE',
            'expectation' => 'REVERSE',
            'data_source' => 'TAPE',
            'formula'     => 'Max tick qty in bar ≥ 2.5× avg max tick of prior 30m → Fade delta',
            'desc'        => 'Sudden oversized print spike (whale / sweep) tested as a contrarian absorption signal.',
        ],
        // 30-Level Book Depth Features (auto-activate once order_flow_dom_snapshots_1m populates them)
        'micro_price_bias' => [
            'name'        => 'Micro-Price vs. Mid-Price Pressure',
            'short'       => 'Micro-Price',
            'group'       => 'BOOK_30',
            'expectation' => 'EXTEND',
            'data_source' => 'DOM_1M',
            'formula'     => 'micro_price > mid_price (UP) or < mid_price (DOWN) by ≥ 0.05 pts',
            'desc'        => 'Order-book weighted fair value inside the spread revealing quiet directional lean.',
        ],
        'obi_gradient_align' => [
            'name'        => 'Multi-Band OBI Alignment (OBI-5 & OBI-30)',
            'short'       => 'OBI Align',
            'group'       => 'BOOK_30',
            'expectation' => 'EXTEND',
            'data_source' => 'DOM_1M',
            'formula'     => 'obi_5 & obi_30 both ≥ 1.20 (UP) or both ≤ 0.83 (DOWN)',
            'desc'        => 'Near-book and deep-book liquidity stacked on the same side (real support/resistance).',
        ],
        'obi_divergence_rev' => [
            'name'        => 'Multi-Band OBI Divergence (OBI-5 vs OBI-30)',
            'short'       => 'OBI Diverge',
            'group'       => 'BOOK_30',
            'expectation' => 'REVERSE',
            'data_source' => 'DOM_1M',
            'formula'     => 'obi_5 bullish while obi_30 bearish (or vice versa) → Favor deep book (obi_30)',
            'desc'        => 'Detects near-touch spoofing/baiting stacked against true deep-book positioning.',
        ],
        'futures_basis_atp' => [
            'name'        => 'Futures Basis & ATP Control',
            'short'       => 'Basis + ATP',
            'group'       => 'BOOK_30',
            'expectation' => 'EXTEND',
            'data_source' => 'DOM_1M',
            'formula'     => 'LTP > ATP & Basis (LTP - Index) rising vs prior bar → UP (and inverse)',
            'desc'        => 'Measures institutional willingness to pay futures premium above ATP.',
        ],
        'tbq_tsq_pressure' => [
            'name'        => 'Total Market Queue (TBQ / TSQ Ratio)',
            'short'       => 'TBQ / TSQ',
            'group'       => 'BOOK_30',
            'expectation' => 'EXTEND',
            'data_source' => 'DOM_1M',
            'formula'     => 'tbq / tsq ≥ 1.25 (UP) or ≤ 0.80 (DOWN) across full exchange depth',
            'desc'        => 'Full market resting buy vs. sell interest beyond the top 30 visible levels.',
        ],
        'iceberg_prob_60' => [
            'name'        => 'Iceberg Probability ≥ 60% (Fade Aggressor)',
            'short'       => 'Iceberg ≥60%',
            'group'       => 'DOM_30',
            'expectation' => 'REVERSE',
            'data_source' => 'DOM_1M',
            'formula'     => 'iceberg_max_score ≥ 60% → fade bar delta direction',
            'desc'        => 'Tests whether high-probability iceberg reload zones reliably reject aggressive flow.',
        ],
        'rev_prob_65' => [
            'name'        => 'Reversal Probability ≥ 65%',
            'short'       => 'Rev Prob ≥65%',
            'group'       => 'DOM_30',
            'expectation' => 'REVERSE',
            'data_source' => 'DOM_1M',
            'formula'     => 'bull_rev_prob ≥ 65 (LONG) or bear_rev_prob ≥ 65 (SHORT)',
            'desc'        => 'Calibrates the composite Phase-2 reversal probability gauge against +5m/+15m/+30m outcomes.',
        ],
        'ad_phase_div' => [
            'name'        => 'Phase: Accumulation / Distribution',
            'short'       => 'A/D Phase',
            'group'       => 'DOM_30',
            'expectation' => 'REVERSE',
            'data_source' => 'DOM_1M',
            'formula'     => 'ad_phase = ACCUMULATION (LONG) or DISTRIBUTION (SHORT)',
            'desc'        => 'Evaluates forward moves following rolling 15m Wyckoff-style Accumulation/Distribution phase tags.',
        ],
        'market_state_rev_cand' => [
            'name'        => 'Market State: Reversal Candidate',
            'short'       => 'Rev Candidate',
            'group'       => 'DOM_30',
            'expectation' => 'REVERSE',
            'data_source' => 'DOM_1M',
            'formula'     => 'market_state = REVERSAL_CANDIDATE_UP (LONG) / DOWN (SHORT)',
            'desc'        => 'Validates the unified Market State machine reversal candidate signals.',
        ],
    ];

    /**
     * List all available dates with compact data availability flags.
     */
    public function getAvailableDatesMeta(string $symbol = 'NIFTY'): Collection
    {
        $symbol = strtoupper(trim($symbol));
        $meta = [];

        if (Schema::hasTable('order_flow_traded_volumes')) {
            $tickDays = DB::table('order_flow_traded_volumes')
                ->where('symbol', $symbol)
                ->select('trade_date', DB::raw('COUNT(*) as cnt'))
                ->groupBy('trade_date')
                ->get();
            foreach ($tickDays as $r) {
                $d = Carbon::parse($r->trade_date)->toDateString();
                $meta[$d]['date'] = $d;
                $meta[$d]['ticks'] = (int) $r->cnt;
            }
        }

        foreach (['order_flow_dom_snapshots_1m', 'order_flow_dom_snapshots_1m_history'] as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }
            $hasObi5 = Schema::hasColumn($tbl, 'obi_5');
            $hasMicro = Schema::hasColumn($tbl, 'micro_price');
            $domDays = DB::table($tbl)
                ->where('symbol', $symbol)
                ->select(
                    'trade_date',
                    DB::raw('COUNT(*) as cnt'),
                    DB::raw($hasObi5 ? 'SUM(CASE WHEN obi_5 IS NOT NULL THEN 1 ELSE 0 END) as exp_obi' : '0 as exp_obi'),
                    DB::raw($hasMicro ? 'SUM(CASE WHEN micro_price IS NOT NULL AND micro_price > 0 THEN 1 ELSE 0 END) as exp_micro' : '0 as exp_micro')
                )
                ->groupBy('trade_date')
                ->get();
            foreach ($domDays as $r) {
                $d = Carbon::parse($r->trade_date)->toDateString();
                $meta[$d]['date'] = $d;
                $meta[$d]['dom_rows'] = max($meta[$d]['dom_rows'] ?? 0, (int) $r->cnt);
                $meta[$d]['dom_expanded'] = max(
                    $meta[$d]['dom_expanded'] ?? 0,
                    (int) $r->exp_obi + (int) $r->exp_micro
                );
            }
        }

        return collect($meta)
            ->map(function ($row) {
                return [
                    'date'         => $row['date'],
                    'ticks'        => $row['ticks'] ?? 0,
                    'dom_rows'     => $row['dom_rows'] ?? 0,
                    'dom_expanded' => $row['dom_expanded'] ?? 0,
                    'has_ticks'    => ($row['ticks'] ?? 0) >= 100,
                    'has_dom'      => ($row['dom_rows'] ?? 0) > 0,
                    'has_expanded' => ($row['dom_expanded'] ?? 0) > 0,
                ];
            })
            ->sortByDesc('date')
            ->values();
    }

    /**
     * Run complete analysis for the requested symbol, date range or specific dates, and timeframe.
     */
    public function analyze(array $params): array
    {
        $symbol = strtoupper(trim((string) ($params['symbol'] ?? 'NIFTY')));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }

        $tf = (int) ($params['tf'] ?? 5);
        if (!in_array($tf, self::VALID_TIMEFRAMES, true)) {
            $tf = 5;
        }

        $maxQty = (int) ($params['max_qty'] ?? self::DEFAULT_MAX_QTY);
        if ($maxQty < 100) {
            $maxQty = self::DEFAULT_MAX_QTY;
        }

        $availableMeta = $this->getAvailableDatesMeta($symbol);
        $allDates = $availableMeta->pluck('date')->all();

        $selectedDates = [];
        if (!empty($params['dates']) && is_array($params['dates'])) {
            $selectedDates = collect($params['dates'])
                ->filter()
                ->map(fn ($d) => Carbon::parse($d)->toDateString())
                ->unique()
                ->sort()
                ->values()
                ->all();
        }

        $fromDate = !empty($params['from_date']) ? Carbon::parse($params['from_date'])->toDateString() : null;
        $toDate = !empty($params['to_date']) ? Carbon::parse($params['to_date'])->toDateString() : null;

        if (empty($selectedDates)) {
            if ($fromDate && $toDate) {
                if ($fromDate > $toDate) {
                    [$fromDate, $toDate] = [$toDate, $fromDate];
                }
                $selectedDates = array_values(array_filter(
                    $allDates,
                    fn ($d) => $d >= $fromDate && $d <= $toDate
                ));
                sort($selectedDates);
            } else {
                // Default to last 25 days with tick data (or most recent available)
                $denseDates = $availableMeta->where('has_ticks', true)->pluck('date')->take(25)->all();
                $selectedDates = !empty($denseDates) ? $denseDates : array_slice($allDates, 0, 10);
                sort($selectedDates);
                $fromDate = !empty($selectedDates) ? reset($selectedDates) : Carbon::today('Asia/Kolkata')->toDateString();
                $toDate = !empty($selectedDates) ? end($selectedDates) : $fromDate;
            }
        } else {
            $fromDate = reset($selectedDates);
            $toDate = end($selectedDates);
        }

        $domCoverage = $this->computeDomCoverage($symbol, $selectedDates);
        $barsByDay = $this->buildUnifiedBars($symbol, $selectedDates, $tf, $maxQty);

        $evalResult = $this->evaluateFeatures($barsByDay, $tf);

        return [
            'meta' => [
                'symbol'         => $symbol,
                'tf'             => $tf,
                'max_qty'        => $maxQty,
                'from_date'      => $fromDate,
                'to_date'        => $toDate,
                'selected_dates' => $selectedDates,
                'valid_days'     => count($barsByDay),
                'total_bars'     => array_sum(array_map('count', $barsByDay)),
                'generated_at'   => Carbon::now('Asia/Kolkata')->format('Y-m-d H:i:s'),
            ],
            'dom_coverage'   => $domCoverage,
            'live_state'     => $evalResult['live_state'],
            'features'       => $evalResult['features'],
            'daily_summary'  => $evalResult['daily_summary'],
            'recent_signals' => $evalResult['recent_signals'],
            'catalog'        => self::FEATURE_CATALOG,
        ];
    }

    /**
     * Audit fill % for every important column in order_flow_dom_snapshots_1m across selected dates.
     */
    private function computeDomCoverage(string $symbol, array $dates): array
    {
        $trackedCols = [
            'total_bid_depth'  => ['label' => '30-Level Bid Depth', 'type' => 'gt0'],
            'obi_5'            => ['label' => 'OBI-5 (Near Book)', 'type' => 'notnull'],
            'obi_10'           => ['label' => 'OBI-10', 'type' => 'notnull'],
            'obi_20'           => ['label' => 'OBI-20', 'type' => 'notnull'],
            'obi_30'           => ['label' => 'OBI-30 (Deep Book)', 'type' => 'notnull'],
            'book_slope_ratio' => ['label' => 'Book Slope Ratio', 'type' => 'notnull'],
            'micro_price'      => ['label' => 'Micro-Price', 'type' => 'gt0'],
            'mid_price'        => ['label' => 'Mid-Price', 'type' => 'gt0'],
            'atp'              => ['label' => 'ATP (Futures)', 'type' => 'gt0'],
            'index_ltp'        => ['label' => 'Index Spot LTP', 'type' => 'gt0'],
            'tbq'              => ['label' => 'TBQ (Total Buy Q)', 'type' => 'gt0'],
            'tsq'              => ['label' => 'TSQ (Total Sell Q)', 'type' => 'gt0'],
            'min_buy_trades'   => ['label' => 'Min Buy Trade Cnt', 'type' => 'gt0'],
            'min_sell_trades'  => ['label' => 'Min Sell Trade Cnt', 'type' => 'gt0'],
            'bids_30_json'     => ['label' => 'Bids 30 JSON', 'type' => 'nonempty'],
        ];

        $totalRows = 0;
        $counts = array_fill_keys(array_keys($trackedCols), 0);

        if (!empty($dates)) {
            foreach (['order_flow_dom_snapshots_1m', 'order_flow_dom_snapshots_1m_history'] as $tbl) {
                if (!Schema::hasTable($tbl)) {
                    continue;
                }
                $tblCols = Schema::getColumnListing($tbl);
                $selects = [DB::raw('COUNT(*) as total_rows')];
                foreach ($trackedCols as $col => $cfg) {
                    if (!in_array($col, $tblCols, true)) {
                        $selects[] = DB::raw("0 as c_{$col}");
                        continue;
                    }
                    if ($cfg['type'] === 'gt0') {
                        $selects[] = DB::raw("SUM(CASE WHEN {$col} IS NOT NULL AND {$col} > 0 THEN 1 ELSE 0 END) as c_{$col}");
                    } elseif ($cfg['type'] === 'nonempty') {
                        $selects[] = DB::raw("SUM(CASE WHEN {$col} IS NOT NULL AND {$col} != '' AND {$col} != '[]' THEN 1 ELSE 0 END) as c_{$col}");
                    } else {
                        $selects[] = DB::raw("SUM(CASE WHEN {$col} IS NOT NULL THEN 1 ELSE 0 END) as c_{$col}");
                    }
                }
                $res = DB::table($tbl)
                    ->where('symbol', $symbol)
                    ->whereIn('trade_date', $dates)
                    ->select($selects)
                    ->first();
                if ($res) {
                    $totalRows += (int) $res->total_rows;
                    foreach (array_keys($trackedCols) as $col) {
                        $counts[$col] += (int) ($res->{"c_{$col}"} ?? 0);
                    }
                }
            }
        }

        $columnsOut = [];
        foreach ($trackedCols as $col => $cfg) {
            $filled = $counts[$col];
            $pct = $totalRows > 0 ? round(($filled / $totalRows) * 100, 1) : 0.0;
            $columnsOut[] = [
                'column' => $col,
                'label'  => $cfg['label'],
                'filled' => $filled,
                'total'  => $totalRows,
                'pct'    => $pct,
                'status' => $pct >= 60 ? 'READY' : ($pct > 0 ? 'PARTIAL' : 'EMPTY'),
            ];
        }

        $readyCount = count(array_filter($columnsOut, fn ($c) => $c['pct'] >= 60));

        return [
            'total_dom_rows' => $totalRows,
            'ready_columns'  => $readyCount,
            'total_columns'  => count($columnsOut),
            'columns'        => $columnsOut,
        ];
    }

    /**
     * Build unified N-minute bars from raw traded ticks + optional DOM 1m snapshots.
     */
    private function buildUnifiedBars(string $symbol, array $dates, int $tf, int $maxQty): array
    {
        if (empty($dates)) {
            return [];
        }

        $barsByDay = [];

        // 1. Load raw traded ticks
        if (Schema::hasTable('order_flow_traded_volumes')) {
            $rows = DB::table('order_flow_traded_volumes')
                ->where('symbol', $symbol)
                ->whereIn('trade_date', $dates)
                ->where('trade_time', '>=', '09:15:00')
                ->where('trade_time', '<=', '15:29:59')
                ->where('quantity', '>', 0)
                ->where('quantity', '<=', $maxQty)
                ->orderBy('trade_date')
                ->orderBy('trade_time')
                ->orderBy('id')
                ->get(['trade_date', 'trade_time', 'side', 'price', 'quantity']);

            foreach ($rows as $r) {
                $p = (float) $r->price;
                if ($p <= 0) {
                    continue;
                }
                $d = Carbon::parse($r->trade_date)->toDateString();
                $mins = ((int) substr($r->trade_time, 0, 2) * 60) + (int) substr($r->trade_time, 3, 2);
                $bMins = (int) (floor($mins / $tf) * $tf);
                $bKey = sprintf('%02d:%02d', intdiv($bMins, 60), $bMins % 60);

                if (!isset($barsByDay[$d][$bKey])) {
                    $barsByDay[$d][$bKey] = $this->emptyBar($d, $bKey, $bMins, $p);
                }
                $b = &$barsByDay[$d][$bKey];
                if ($p > $b['high']) $b['high'] = $p;
                if ($p < $b['low']) $b['low'] = $p;
                $b['close'] = $p;
                $q = (int) $r->quantity;
                if (strtoupper((string) $r->side) === 'ASK') {
                    $b['buy_qty'] += $q;
                    $b['buy_cnt']++;
                } else {
                    $b['sell_qty'] += $q;
                    $b['sell_cnt']++;
                }
                $b['ticks']++;
                if ($q > $b['max_qty']) $b['max_qty'] = $q;
                unset($b);
            }
        }

        // 2. Overlay DOM 1m snapshot depth fields where present
        foreach (['order_flow_dom_snapshots_1m', 'order_flow_dom_snapshots_1m_history'] as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }
            $domRows = DB::table($tbl)
                ->where('symbol', $symbol)
                ->whereIn('trade_date', $dates)
                ->where('minute_time', '>=', '09:15')
                ->where('minute_time', '<=', '15:29')
                ->orderBy('trade_date')
                ->orderBy('minute_time')
                ->get();

            foreach ($domRows as $r) {
                $d = Carbon::parse($r->trade_date)->toDateString();
                $mt = substr((string) $r->minute_time, 0, 5);
                $mins = ((int) substr($mt, 0, 2) * 60) + (int) substr($mt, 3, 2);
                $bMins = (int) (floor($mins / $tf) * $tf);
                $bKey = sprintf('%02d:%02d', intdiv($bMins, 60), $bMins % 60);
                $p = (float) ($r->ltp ?? 0);

                if (!isset($barsByDay[$d][$bKey])) {
                    if ($p <= 0) {
                        continue;
                    }
                    $barsByDay[$d][$bKey] = $this->emptyBar($d, $bKey, $bMins, $p);
                }
                $b = &$barsByDay[$d][$bKey];
                if ($p > 0 && $b['ticks'] === 0) {
                    if ($p > $b['high']) $b['high'] = $p;
                    if ($p < $b['low']) $b['low'] = $p;
                    $b['close'] = $p;
                }

                // Store latest non-null DOM snapshot values for the bar
                if (isset($r->micro_price) && (float) $r->micro_price > 0) $b['micro_price'] = (float) $r->micro_price;
                if (isset($r->mid_price) && (float) $r->mid_price > 0) $b['mid_price'] = (float) $r->mid_price;
                if (isset($r->obi_5) && $r->obi_5 !== null) $b['obi_5'] = (float) $r->obi_5;
                if (isset($r->obi_30) && $r->obi_30 !== null) $b['obi_30'] = (float) $r->obi_30;
                if (isset($r->book_slope_ratio) && $r->book_slope_ratio !== null) $b['book_slope'] = (float) $r->book_slope_ratio;
                if (isset($r->atp) && (float) $r->atp > 0) $b['atp'] = (float) $r->atp;
                if (isset($r->index_ltp) && (float) $r->index_ltp > 0) $b['index_ltp'] = (float) $r->index_ltp;
                if (isset($r->tbq) && (int) $r->tbq > 0) $b['tbq'] = (int) $r->tbq;
                if (isset($r->tsq) && (int) $r->tsq > 0) $b['tsq'] = (int) $r->tsq;
                if (isset($r->iceberg_max_score)) $b['iceberg_max_score'] = max($b['iceberg_max_score'] ?? 0, (int) $r->iceberg_max_score);
                if (isset($r->reload_events_count)) $b['reload_events_count'] += (int) $r->reload_events_count;
                if (isset($r->sweep_events_count)) $b['sweep_events_count'] += (int) $r->sweep_events_count;
                if (isset($r->bull_rev_prob)) $b['bull_rev_prob'] = max($b['bull_rev_prob'] ?? 0, (int) $r->bull_rev_prob);
                if (isset($r->bear_rev_prob)) $b['bear_rev_prob'] = max($b['bear_rev_prob'] ?? 0, (int) $r->bear_rev_prob);
                if (!empty($r->ad_phase)) $b['ad_phase'] = (string) $r->ad_phase;
                if (!empty($r->market_state)) $b['market_state'] = (string) $r->market_state;
                if (!empty($r->regime_label)) $b['regime_label'] = (string) $r->regime_label;
                if ($b['dom_ltp'] === null && $p > 0) $b['dom_ltp'] = $p;
                if ($p > 0) $b['dom_ltp'] = $p;
                unset($b);
            }
        }

        // Keep days with at least 1 bar (so live intraday works from 09:15!)
        ksort($barsByDay);
        foreach ($barsByDay as $d => &$bars) {
            ksort($bars);
            $bars = array_values($bars);
        }
        unset($bars);

        return $barsByDay;
    }

    private function emptyBar(string $date, string $time, int $mins, float $price): array
    {
        return [
            'date'        => $date,
            'time'        => $time,
            'mins'        => $mins,
            'open'        => $price,
            'high'        => $price,
            'low'         => $price,
            'close'       => $price,
            'buy_qty'     => 0,
            'sell_qty'    => 0,
            'buy_cnt'     => 0,
            'sell_cnt'    => 0,
            'ticks'       => 0,
            'max_qty'     => 0,
            'dom_ltp'     => null,
            'micro_price' => null,
            'mid_price'   => null,
            'obi_5'       => null,
            'obi_30'      => null,
            'book_slope'  => null,
            'atp'         => null,
            'index_ltp'           => null,
            'tbq'                 => null,
            'tsq'                 => null,
            'iceberg_max_score'   => null,
            'reload_events_count' => 0,
            'sweep_events_count'  => 0,
            'bull_rev_prob'       => null,
            'bear_rev_prob'       => null,
            'ad_phase'            => null,
            'market_state'        => null,
            'regime_label'        => null,
        ];
    }

    private function evaluateFeatures(array $barsByDay, int $tf): array
    {
        $warmupBars = max(3, (int) round(30 / $tf)); // ~30 min rolling baseline
        $minTicks = $tf <= 1 ? 2 : ($tf <= 3 ? 3 : 5);
        $minRange = $tf <= 1 ? 2.5 : ($tf <= 3 ? 4.0 : 6.0);
        $minBody = $tf <= 1 ? 3.0 : ($tf <= 3 ? 5.0 : 8.0);

        $agg = [];
        foreach (self::FEATURE_CATALOG as $key => $meta) {
            $agg[$key] = [
                'n' => 0, 'bull_n' => 0, 'bear_n' => 0,
                'w5' => 0, 's5' => 0.0, 'c5' => 0,
                'w15' => 0, 's15' => 0.0, 'c15' => 0,
                'w30' => 0, 's30' => 0.0, 'c30' => 0,
                'bull_w15' => 0, 'bull_s15' => 0.0, 'bull_c15' => 0,
                'bear_w15' => 0, 'bear_s15' => 0.0, 'bear_c15' => 0,
                'all_m15' => [],
                'by_day_15' => [],
                'has_data_bars' => 0,
            ];
        }

        $dailySummary = [];
        $allSignals = [];
        $latestBarInfo = null;
        $latestFeatureStates = [];

        foreach ($barsByDay as $d => $bars) {
            $vols = [];
            $impacts = [];
            $avgSizes = [];
            $maxQtys = [];

            $dayStats = [
                'date' => $d,
                'bars' => count($bars),
                'open' => $bars[0]['open'] ?? 0,
                'close' => end($bars)['close'] ?? 0,
                'chg' => round((end($bars)['close'] ?? 0) - ($bars[0]['open'] ?? 0), 2),
                'ticks' => 0,
                'delta' => 0,
                'signals' => 0,
                'er_hits' => 0,
                'er_wins' => 0,
                'sz_hits' => 0,
                'sz_wins' => 0,
                'dom_bars' => 0,
            ];

            $barCount = count($bars);
            for ($i = 0; $i < $barCount; $i++) {
                $b = $bars[$i];
                $totVol = $b['buy_qty'] + $b['sell_qty'];
                $delta = $b['buy_qty'] - $b['sell_qty'];
                $range = max(0.05, $b['high'] - $b['low']);
                $body = $b['close'] - $b['open'];
                $absBody = abs($body);
                $impact = $totVol > 0 ? ($absBody / $totVol) * 10000 : 0.0;
                $avgSize = $b['ticks'] > 0 ? ($totVol / $b['ticks']) : 0.0;
                $closePos = ($b['close'] - $b['low']) / $range;
                $deltaRatio = $totVol > 0 ? ($delta / $totVol) : 0.0;

                $bars[$i]['tot_vol'] = $totVol;
                $bars[$i]['delta'] = $delta;
                $bars[$i]['delta_ratio'] = $deltaRatio;
                $bars[$i]['impact'] = $impact;
                $bars[$i]['avg_size'] = $avgSize;

                $dayStats['ticks'] += $b['ticks'];
                $dayStats['delta'] += $delta;
                if ($b['obi_5'] !== null || $b['micro_price'] !== null) {
                    $dayStats['dom_bars']++;
                }

                $isLastBarOfAll = ($d === array_key_last($barsByDay) && $i === $barCount - 1);
                $signalsNow = [];

                // Rolling averages from prior bars
                $hasWarmup = ($i >= $warmupBars);
                $winVol = $hasWarmup ? array_slice($vols, -$warmupBars) : $vols;
                $winImp = $hasWarmup ? array_slice($impacts, -$warmupBars) : $impacts;
                $winAvgSz = $hasWarmup ? array_slice($avgSizes, -$warmupBars) : $avgSizes;
                $winMaxQ = $hasWarmup ? array_slice($maxQtys, -$warmupBars) : $maxQtys;

                $avgVol = !empty($winVol) ? array_sum($winVol) / count($winVol) : 0;
                $avgImp = !empty($winImp) ? array_sum($winImp) / count($winImp) : 0;
                $avgSzBase = !empty($winAvgSz) ? array_sum($winAvgSz) / count($winAvgSz) : 0;
                $avgMaxQ = !empty($winMaxQ) ? array_sum($winMaxQ) / count($winMaxQ) : 0;

                $volRatio = $avgVol > 0 ? $totVol / $avgVol : 0;
                $impRatio = $avgImp > 0 ? $impact / $avgImp : 0;
                $szRatio = $avgSzBase > 0 ? $avgSize / $avgSzBase : 0;
                $maxQRatio = $avgMaxQ > 0 ? $b['max_qty'] / $avgMaxQ : 0;

                // Evaluate TAPE features when warmed up & active
                if ($hasWarmup && $totVol > 0 && $b['ticks'] >= $minTicks) {
                    foreach (['baseline_follow_delta', 'effort_result_fade', 'avg_trade_size_fade', 'avg_trade_size_extend', 'combo_absorb_bigsize', 'vacuum_move_extend', 'trapped_traders_rev', 'delta_accel_extend', 'hl_delta_flip_rev', 'big_print_fade'] as $fk) {
                        $agg[$fk]['has_data_bars']++;
                    }

                    // 0. Baseline
                    if (abs($deltaRatio) >= 0.25) {
                        $signalsNow['baseline_follow_delta'] = [$delta > 0 ? 1 : -1, sprintf('DR %+.0f%%', $deltaRatio * 100)];
                    }
                    // 1. Effort vs Result Fade
                    if ($volRatio >= 1.4 && $impRatio > 0 && $impRatio <= 0.5 && abs($deltaRatio) >= 0.15) {
                        $signalsNow['effort_result_fade'] = [$delta > 0 ? -1 : 1, sprintf('Vol %.1f× · Imp %.2f× · DR %+.0f%%', $volRatio, $impRatio, $deltaRatio * 100)];
                    }
                    // 2. Avg Trade Size Fade & Extend
                    if ($szRatio >= 1.35 && abs($deltaRatio) >= 0.20) {
                        $detail = sprintf('AvgSz %.2f× (%.0f) · DR %+.0f%%', $szRatio, $avgSize, $deltaRatio * 100);
                        $signalsNow['avg_trade_size_fade'] = [$delta > 0 ? -1 : 1, $detail];
                        $signalsNow['avg_trade_size_extend'] = [$delta > 0 ? 1 : -1, $detail];
                    }
                    // 3. Combo
                    if ($volRatio >= 1.2 && $impRatio > 0 && $impRatio <= 0.65 && $szRatio >= 1.2 && abs($deltaRatio) >= 0.15) {
                        $signalsNow['combo_absorb_bigsize'] = [$delta > 0 ? -1 : 1, sprintf('Vol %.1f× · Imp %.2f× · Sz %.2f×', $volRatio, $impRatio, $szRatio)];
                    }
                    // 4. Vacuum Move
                    if ($volRatio <= 1.1 && $impRatio >= 1.8 && $absBody >= $minBody && (($body > 0 && $delta > 0) || ($body < 0 && $delta < 0))) {
                        $signalsNow['vacuum_move_extend'] = [$body > 0 ? 1 : -1, sprintf('Vol %.2f× · Imp %.2f× · %+.1fp', $volRatio, $impRatio, $body)];
                    }
                    // 5. Trapped Traders
                    if ($range >= $minRange && $deltaRatio >= 0.20 && $closePos <= 0.30) {
                        $signalsNow['trapped_traders_rev'] = [-1, sprintf('DR %+.0f%% · Close %.0f%% of range', $deltaRatio * 100, $closePos * 100)];
                    } elseif ($range >= $minRange && $deltaRatio <= -0.20 && $closePos >= 0.70) {
                        $signalsNow['trapped_traders_rev'] = [1, sprintf('DR %+.0f%% · Close %.0f%% of range', $deltaRatio * 100, $closePos * 100)];
                    }
                    // 6. Delta Acceleration
                    $prevDelta = $bars[$i - 1]['delta'];
                    if ($delta > 0 && $prevDelta > 0 && $delta > $prevDelta * 1.25 && $b['close'] > $bars[$i - 1]['close']) {
                        $signalsNow['delta_accel_extend'] = [1, sprintf('Δ %d → %d', $prevDelta, $delta)];
                    } elseif ($delta < 0 && $prevDelta < 0 && $delta < $prevDelta * 1.25 && $b['close'] < $bars[$i - 1]['close']) {
                        $signalsNow['delta_accel_extend'] = [-1, sprintf('Δ %d → %d', $prevDelta, $delta)];
                    }
                    // 7. New 3-bar H/L + Delta Flip
                    if ($i >= 3) {
                        $maxH3 = max($bars[$i - 1]['high'], $bars[$i - 2]['high'], $bars[$i - 3]['high']);
                        $minL3 = min($bars[$i - 1]['low'], $bars[$i - 2]['low'], $bars[$i - 3]['low']);
                        $avgPrevD = ($bars[$i - 1]['delta'] + $bars[$i - 2]['delta']) / 2;
                        if ($b['high'] > $maxH3 && $avgPrevD > 0 && $delta < 0) {
                            $signalsNow['hl_delta_flip_rev'] = [-1, sprintf('New High + Δ flip (%d)', $delta)];
                        } elseif ($b['low'] < $minL3 && $avgPrevD < 0 && $delta > 0) {
                            $signalsNow['hl_delta_flip_rev'] = [1, sprintf('New Low + Δ flip (%d)', $delta)];
                        }
                    }
                    // 8. Big Print Spike Fade
                    if ($maxQRatio >= 2.5 && abs($deltaRatio) >= 0.15) {
                        $signalsNow['big_print_fade'] = [$delta > 0 ? -1 : 1, sprintf('MaxQ %d (%.1f×) · DR %+.0f%%', $b['max_qty'], $maxQRatio, $deltaRatio * 100)];
                    }
                }

                // Evaluate BOOK_30 features whenever data is present
                if ($b['micro_price'] !== null && $b['mid_price'] !== null) {
                    $agg['micro_price_bias']['has_data_bars']++;
                    $diff = $b['micro_price'] - $b['mid_price'];
                    if (abs($diff) >= 0.05) {
                        $signalsNow['micro_price_bias'] = [$diff > 0 ? 1 : -1, sprintf('Micro−Mid %+.2fp', $diff)];
                    }
                }
                if ($b['obi_5'] !== null && $b['obi_30'] !== null) {
                    $agg['obi_gradient_align']['has_data_bars']++;
                    $agg['obi_divergence_rev']['has_data_bars']++;
                    if ($b['obi_5'] >= 1.20 && $b['obi_30'] >= 1.20) {
                        $signalsNow['obi_gradient_align'] = [1, sprintf('OBI5 %.2f / OBI30 %.2f', $b['obi_5'], $b['obi_30'])];
                    } elseif ($b['obi_5'] <= 0.83 && $b['obi_30'] <= 0.83) {
                        $signalsNow['obi_gradient_align'] = [-1, sprintf('OBI5 %.2f / OBI30 %.2f', $b['obi_5'], $b['obi_30'])];
                    } elseif ($b['obi_5'] >= 1.20 && $b['obi_30'] <= 0.83) {
                        $signalsNow['obi_divergence_rev'] = [-1, sprintf('OBI5 %.2f vs OBI30 %.2f', $b['obi_5'], $b['obi_30'])];
                    } elseif ($b['obi_5'] <= 0.83 && $b['obi_30'] >= 1.20) {
                        $signalsNow['obi_divergence_rev'] = [1, sprintf('OBI5 %.2f vs OBI30 %.2f', $b['obi_5'], $b['obi_30'])];
                    }
                }
                if ($b['atp'] !== null && $b['index_ltp'] !== null && $i > 0 && $bars[$i - 1]['index_ltp'] !== null) {
                    $agg['futures_basis_atp']['has_data_bars']++;
                    $ltp = $b['dom_ltp'] ?? $b['close'];
                    $prevLtp = $bars[$i - 1]['dom_ltp'] ?? $bars[$i - 1]['close'];
                    $basis = $ltp - $b['index_ltp'];
                    $prevBasis = $prevLtp - $bars[$i - 1]['index_ltp'];
                    if ($ltp > $b['atp'] && $basis > $prevBasis) {
                        $signalsNow['futures_basis_atp'] = [1, sprintf('LTP>ATP · Basis %+.1f→%+.1f', $prevBasis, $basis)];
                    } elseif ($ltp < $b['atp'] && $basis < $prevBasis) {
                        $signalsNow['futures_basis_atp'] = [-1, sprintf('LTP<ATP · Basis %+.1f→%+.1f', $prevBasis, $basis)];
                    }
                }
                if ($b['tbq'] !== null && $b['tsq'] !== null && $b['tsq'] > 0) {
                    $agg['tbq_tsq_pressure']['has_data_bars']++;
                    $ratio = $b['tbq'] / $b['tsq'];
                    if ($ratio >= 1.25) {
                        $signalsNow['tbq_tsq_pressure'] = [1, sprintf('TBQ/TSQ %.2fx', $ratio)];
                    } elseif ($ratio <= 0.80) {
                        $signalsNow['tbq_tsq_pressure'] = [-1, sprintf('TBQ/TSQ %.2fx', $ratio)];
                    }
                }
                if ($b['iceberg_max_score'] !== null) {
                    $agg['iceberg_prob_60']['has_data_bars']++;
                    if ($b['iceberg_max_score'] >= 60 && abs($deltaRatio) >= 0.10) {
                        $signalsNow['iceberg_prob_60'] = [$deltaRatio > 0 ? -1 : 1, sprintf('Iceberg %d%% (fade)', $b['iceberg_max_score'])];
                    }
                }
                if ($b['bull_rev_prob'] !== null || $b['bear_rev_prob'] !== null) {
                    $agg['rev_prob_65']['has_data_bars']++;
                    $br = (int) ($b['bull_rev_prob'] ?? 0);
                    $sr = (int) ($b['bear_rev_prob'] ?? 0);
                    if ($br >= 65 && $br >= $sr + 10) {
                        $signalsNow['rev_prob_65'] = [1, sprintf('Bull Rev %d%% vs Bear %d%%', $br, $sr)];
                    } elseif ($sr >= 65 && $sr >= $br + 10) {
                        $signalsNow['rev_prob_65'] = [-1, sprintf('Bear Rev %d%% vs Bull %d%%', $sr, $br)];
                    }
                }
                if (!empty($b['ad_phase'])) {
                    $agg['ad_phase_div']['has_data_bars']++;
                    if ($b['ad_phase'] === 'ACCUMULATION') {
                        $signalsNow['ad_phase_div'] = [1, 'Phase: ACCUMULATION'];
                    } elseif ($b['ad_phase'] === 'DISTRIBUTION') {
                        $signalsNow['ad_phase_div'] = [-1, 'Phase: DISTRIBUTION'];
                    }
                }
                if (!empty($b['market_state'])) {
                    $agg['market_state_rev_cand']['has_data_bars']++;
                    if ($b['market_state'] === 'REVERSAL_CANDIDATE_UP') {
                        $signalsNow['market_state_rev_cand'] = [1, 'State: REV CAND UP'];
                    } elseif ($b['market_state'] === 'REVERSAL_CANDIDATE_DOWN') {
                        $signalsNow['market_state_rev_cand'] = [-1, 'State: REV CAND DOWN'];
                    }
                }

                // Compute forward moves for every triggered signal
                $entry = $b['close'];
                $m5Base = $this->forwardMove($bars, $i, 5, $entry);
                $m15Base = $this->forwardMove($bars, $i, 15, $entry);
                $m30Base = $this->forwardMove($bars, $i, 30, $entry);

                foreach ($signalsNow as $fk => [$dir, $reason]) {
                    $a = &$agg[$fk];
                    $a['n']++;
                    if ($dir > 0) $a['bull_n']++; else $a['bear_n']++;

                    $mv5 = $m5Base !== null ? round($m5Base * $dir, 2) : null;
                    $mv15 = $m15Base !== null ? round($m15Base * $dir, 2) : null;
                    $mv30 = $m30Base !== null ? round($m30Base * $dir, 2) : null;

                    if ($mv5 !== null) { $a['c5']++; $a['s5'] += $mv5; if ($mv5 > 0) $a['w5']++; }
                    if ($mv15 !== null) {
                        $a['c15']++; $a['s15'] += $mv15; if ($mv15 > 0) $a['w15']++;
                        $a['all_m15'][] = $mv15;
                        $a['by_day_15'][$d] = ($a['by_day_15'][$d] ?? 0.0) + $mv15;
                        if ($dir > 0) { $a['bull_c15']++; $a['bull_s15'] += $mv15; if ($mv15 > 0) $a['bull_w15']++; }
                        else { $a['bear_c15']++; $a['bear_s15'] += $mv15; if ($mv15 > 0) $a['bear_w15']++; }
                    }
                    if ($mv30 !== null) { $a['c30']++; $a['s30'] += $mv30; if ($mv30 > 0) $a['w30']++; }
                    unset($a);

                    if ($fk !== 'baseline_follow_delta' && $fk !== 'avg_trade_size_extend') {
                        $dayStats['signals']++;
                        $allSignals[] = [
                            'date'      => $d,
                            'time'      => $b['time'],
                            'feature'   => $fk,
                            'label'     => self::FEATURE_CATALOG[$fk]['short'],
                            'group'     => self::FEATURE_CATALOG[$fk]['group'],
                            'direction' => $dir > 0 ? 'LONG' : 'SHORT',
                            'price'     => $entry,
                            'reason'    => $reason,
                            'fwd_5m'    => $mv5,
                            'fwd_15m'   => $mv15,
                            'fwd_30m'   => $mv30,
                        ];
                    }

                    if ($fk === 'effort_result_fade' && $mv15 !== null) {
                        $dayStats['er_hits']++;
                        if ($mv15 > 0) $dayStats['er_wins']++;
                    }
                    if ($fk === 'avg_trade_size_fade' && $mv15 !== null) {
                        $dayStats['sz_hits']++;
                        if ($mv15 > 0) $dayStats['sz_wins']++;
                    }
                }

                // Capture live watch state from latest bar
                if ($isLastBarOfAll) {
                    $latestBarInfo = [
                        'date'        => $d,
                        'time'        => $b['time'],
                        'price'       => $b['close'],
                        'tot_vol'     => $totVol,
                        'delta'       => $delta,
                        'delta_pct'   => round($deltaRatio * 100, 1),
                        'ticks'       => $b['ticks'],
                        'avg_size'    => round($avgSize, 1),
                        'vol_ratio'   => round($volRatio, 2),
                        'imp_ratio'   => round($impRatio, 2),
                        'sz_ratio'    => round($szRatio, 2),
                        'close_pos'   => round($closePos * 100, 1),
                        'max_qty'     => $b['max_qty'],
                        'micro_price' => $b['micro_price'],
                        'mid_price'   => $b['mid_price'],
                        'obi_5'       => $b['obi_5'],
                        'obi_30'      => $b['obi_30'],
                        'tbq'         => $b['tbq'],
                        'tsq'         => $b['tsq'],
                    ];
                    foreach (self::FEATURE_CATALOG as $fk => $meta) {
                        $hasData = ($agg[$fk]['has_data_bars'] > 0);
                        $triggered = isset($signalsNow[$fk]);
                        $latestFeatureStates[] = [
                            'key'       => $fk,
                            'short'     => $meta['short'],
                            'group'     => $meta['group'],
                            'expect'    => $meta['expectation'],
                            'source'    => $meta['data_source'],
                            'state'     => !$hasData ? 'NO_DATA' : ($triggered ? 'FIRING' : 'WATCHING'),
                            'direction' => $triggered ? ($signalsNow[$fk][0] > 0 ? 'LONG' : 'SHORT') : 'NONE',
                            'reading'   => $triggered ? $signalsNow[$fk][1] : ($hasData ? 'Condition not met on latest bar' : 'Waiting for recorder data'),
                        ];
                    }
                }

                $vols[] = $totVol;
                $impacts[] = $impact;
                $avgSizes[] = $avgSize;
                $maxQtys[] = $b['max_qty'];
            }

            $dailySummary[] = $dayStats;
        }

        // Compute baseline reference for Edge calculation
        $baseWr15 = $agg['baseline_follow_delta']['c15'] > 0
            ? round(($agg['baseline_follow_delta']['w15'] / $agg['baseline_follow_delta']['c15']) * 100, 1)
            : 0.0;
        $baseAvg15 = $agg['baseline_follow_delta']['c15'] > 0
            ? round($agg['baseline_follow_delta']['s15'] / $agg['baseline_follow_delta']['c15'], 2)
            : 0.0;

        $featuresOut = [];
        foreach (self::FEATURE_CATALOG as $fk => $meta) {
            $a = $agg[$fk];
            $m15 = $a['all_m15'];
            sort($m15);
            $med15 = !empty($m15) ? round($m15[(int) (count($m15) / 2)], 2) : null;
            $winDays = count(array_filter($a['by_day_15'], fn ($v) => $v > 0));
            $totDays = count($a['by_day_15']);

            $wr5 = $a['c5'] > 0 ? round(($a['w5'] / $a['c5']) * 100, 1) : null;
            $avg5 = $a['c5'] > 0 ? round($a['s5'] / $a['c5'], 2) : null;
            $wr15 = $a['c15'] > 0 ? round(($a['w15'] / $a['c15']) * 100, 1) : null;
            $avg15 = $a['c15'] > 0 ? round($a['s15'] / $a['c15'], 2) : null;
            $wr30 = $a['c30'] > 0 ? round(($a['w30'] / $a['c30']) * 100, 1) : null;
            $avg30 = $a['c30'] > 0 ? round($a['s30'] / $a['c30'], 2) : null;

            $featuresOut[] = [
                'key'           => $fk,
                'name'          => $meta['name'],
                'short'         => $meta['short'],
                'group'         => $meta['group'],
                'expectation'   => $meta['expectation'],
                'data_source'   => $meta['data_source'],
                'formula'       => $meta['formula'],
                'desc'          => $meta['desc'],
                'has_data'      => $a['has_data_bars'] > 0,
                'data_bars'     => $a['has_data_bars'],
                'n'             => $a['n'],
                'bull_n'        => $a['bull_n'],
                'bear_n'        => $a['bear_n'],
                'wr_5'          => $wr5,
                'avg_5'         => $avg5,
                'wr_15'         => $wr15,
                'avg_15'        => $avg15,
                'med_15'        => $med15,
                'wr_30'         => $wr30,
                'avg_30'        => $avg30,
                'win_days'      => $winDays,
                'active_days'   => $totDays,
                'win_days_pct'  => $totDays > 0 ? round(($winDays / $totDays) * 100, 1) : null,
                'bull_wr_15'    => $a['bull_c15'] > 0 ? round(($a['bull_w15'] / $a['bull_c15']) * 100, 1) : null,
                'bull_avg_15'   => $a['bull_c15'] > 0 ? round($a['bull_s15'] / $a['bull_c15'], 2) : null,
                'bear_wr_15'    => $a['bear_c15'] > 0 ? round(($a['bear_w15'] / $a['bear_c15']) * 100, 1) : null,
                'bear_avg_15'   => $a['bear_c15'] > 0 ? round($a['bear_s15'] / $a['bear_c15'], 2) : null,
                'edge_wr_15'    => $wr15 !== null ? round($wr15 - $baseWr15, 1) : null,
                'edge_avg_15'   => $avg15 !== null ? round($avg15 - $baseAvg15, 2) : null,
            ];
        }

        // Most recent days first, most recent signals first
        $dailySummary = array_reverse($dailySummary);
        $recentSignals = array_slice(array_reverse($allSignals), 0, 100);

        return [
            'live_state' => [
                'bar'      => $latestBarInfo,
                'features' => $latestFeatureStates,
            ],
            'features'       => $featuresOut,
            'daily_summary'  => $dailySummary,
            'recent_signals' => $recentSignals,
        ];
    }

    private function forwardMove(array $bars, int $idx, int $offsetMins, float $entry): ?float
    {
        $targetMins = $bars[$idx]['mins'] + $offsetMins;
        $count = count($bars);
        for ($j = $idx + 1; $j < $count; $j++) {
            if ($bars[$j]['mins'] === $targetMins) {
                return $bars[$j]['close'] - $entry;
            }
            if ($bars[$j]['mins'] > $targetMins) {
                return null;
            }
        }
        return null;
    }
}
