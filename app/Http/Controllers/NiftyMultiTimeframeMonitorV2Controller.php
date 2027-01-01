<?php

namespace App\Http\Controllers;

use App\Models\V2CandleDecisionLog;
use App\Models\V2SessionTrade;
use App\Services\TimeframeResampler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class NiftyMultiTimeframeMonitorV2Controller extends NiftyMultiTimeframeMonitorController
{
    /**
     * Unified NIFTY 50 Command Center v2:
     * Multi-Timeframe Monitor with True Bar Replay & High-Probability Trade Engine
     */
    public function index(Request $request): View
    {
        $reqSym = strtoupper((string) $request->input('symbol', 'NIFTY'));
        return $this->renderForSymbol($request, in_array($reqSym, ['NIFTY', 'BANKNIFTY'], true) ? $reqSym : 'NIFTY');
    }

    /**
     * Shared enterprise Multi-Timeframe V2 cockpit for any supported index symbol.
     * Ensures NIFTY and BANKNIFTY share one maintainable view & API contract, ready
     * for side-by-side comparison and cross-symbol confluence alerts.
     */
    public function renderForSymbol(Request $request, string $symbol = 'NIFTY'): View
    {
        $symbol = in_array(strtoupper($symbol), ['NIFTY', 'BANKNIFTY'], true) ? strtoupper($symbol) : 'NIFTY';
        $isBnf = $symbol === 'BANKNIFTY';
        $indexKey = $isBnf ? 'NSE_INDEX|Nifty Bank' : 'NSE_INDEX|Nifty 50';
        $nowKolkata = Carbon::now('Asia/Kolkata');
        $todayStr = $nowKolkata->toDateString();

        // 1. Fetch available trading dates efficiently from nse_working_days (<1ms)
        $availableDates = [];
        if (Schema::hasTable('nse_working_days')) {
            $availableDates = DB::table('nse_working_days')
                ->where('working_date', '<=', $todayStr)
                ->orderByDesc('working_date')
                ->limit(20)
                ->pluck('working_date')
                ->toArray();
        }

        if (empty($availableDates)) {
            $availableDates = [$todayStr];
        }

        // Fast resolution of latest date with quotes
        $latestQuoteDate = null;
        try {
            $latestTs = DB::table('ohlc_5m_quotes')
                ->where('instrument_key', $indexKey)
                ->orderByDesc('ts')
                ->value('ts_at');
            if ($latestTs) {
                $latestQuoteDate = substr($latestTs, 0, 10);
            }
        } catch (\Throwable $e) {
            $latestQuoteDate = null;
        }

        if ($latestQuoteDate && !in_array($latestQuoteDate, $availableDates)) {
            array_unshift($availableDates, $latestQuoteDate);
            $availableDates = array_values(array_unique($availableDates));
            rsort($availableDates);
        }

        $currentWorkingDate = null;
        if (Schema::hasTable('nse_working_days')) {
            $currentWorkingDate = DB::table('nse_working_days')
                ->where('current', 1)
                ->value('working_date');
        }

        // Never default to a future date (e.g. when nse_working_days rolls current=1 to Monday on a weekend/holiday)
        $latestPastOrToday = collect($availableDates)->first(fn ($d) => $d <= $todayStr) ?? ($availableDates[0] ?? $todayStr);
        $defaultDate = ($currentWorkingDate && $currentWorkingDate <= $todayStr)
            ? $currentWorkingDate
            : $latestPastOrToday;
        $selectedDate = $request->input('date', $defaultDate);

        // 2. Fetch available Expiries for symbol
        $expiries = [];
        if ($selectedDate < $todayStr) {
            if (Schema::hasTable('option_chains_history')) {
                $pastExpiries = DB::table(DB::raw("option_chains_history USE INDEX (idx_och_sym_exp_cap)"))
                    ->where('trading_symbol', $symbol)
                    ->where('captured_at', '>=', "{$selectedDate} 09:00:00")
                    ->where('captured_at', '<=', "{$selectedDate} 15:35:00")
                    ->distinct()
                    ->orderBy('expiry')
                    ->pluck('expiry')
                    ->toArray();
                if (!empty($pastExpiries)) {
                    $expiries = $pastExpiries;
                }
            }

            if (empty($expiries) && Schema::hasTable('expired_expiries')) {
                $expiries = DB::table('expired_expiries')
                    ->where('underlying_symbol', $symbol)
                    ->where('instrument_type', 'OPT')
                    ->where('expiry_date', '>=', $selectedDate)
                    ->orderBy('expiry_date')
                    ->limit(6)
                    ->pluck('expiry_date')
                    ->toArray();
            }
        }

        if (empty($expiries) && Schema::hasTable('nse_expiries')) {
            $expiries = DB::table('nse_expiries')
                ->where('trading_symbol', $symbol)
                ->where('instrument_type', 'OPT')
                ->orderBy('expiry_date')
                ->pluck('expiry_date')
                ->toArray();
        }

        if (empty($expiries) && Schema::hasTable('option_chains')) {
            $expiries = DB::table('option_chains')
                ->where('underlying_key', 'like', $isBnf ? '%Nifty Bank%' : '%Nifty%')
                ->select('expiry')
                ->distinct()
                ->orderBy('expiry')
                ->pluck('expiry')
                ->toArray();
        }

        $defaultExpiry = null;
        if (!empty($expiries)) {
            foreach ($expiries as $exp) {
                if ($exp >= $selectedDate) {
                    $defaultExpiry = $exp;
                    break;
                }
            }
            if (!$defaultExpiry) {
                $defaultExpiry = $expiries[0];
            }
        } else {
            $defaultExpiry = $selectedDate;
        }

        $selectedExpiry = $request->input('expiry', $defaultExpiry);

        // 3. Multi-Timeframe options
        $availableTimeframes = [
            '1m'  => ['label' => '1M',  'minutes' => 1],
            '3m'  => ['label' => '3M',  'minutes' => 3],
            '5m'  => ['label' => '5M',  'minutes' => 5],
            '15m' => ['label' => '15M', 'minutes' => 15],
            '30m' => ['label' => '30M', 'minutes' => 30],
            '60m' => ['label' => '1H',  'minutes' => 60],
            '1D'  => ['label' => '1D',  'minutes' => 375],
        ];

        $rawTf = $request->input('timeframe', $request->input('interval', '5m'));
        $tfMinutes = TimeframeResampler::normalizeInterval($rawTf);
        $selectedTimeframe = match ($tfMinutes) {
            1       => '1m',
            3       => '3m',
            15      => '15m',
            30      => '30m',
            60      => '60m',
            375     => '1D',
            default => '5m',
        };

        // 4. Institutional Quant S/R Levels
        $quantPlaybook = null;
        try {
            $reportService = app(\App\Services\OrderFlow\OrderFlowCumulativeReportService::class);
            $reportData = $reportService->generateReport($selectedDate);
            $quantPlaybook = $reportData['tomorrow_playbook'] ?? null;
        } catch (\Throwable $e) {
            $quantPlaybook = null;
        }

        $mtfConfig = [
            'symbol'       => $symbol,
            'shortName'    => $isBnf ? 'BN' : 'NIFTY',
            'displayName'  => $isBnf ? 'BN Cockpit' : 'NIFTY 50',
            'stocksLabel'  => $isBnf ? 'BN 12 BANKS' : 'NIFTY 50 STOCKS',
            'spotLabel'    => $isBnf ? 'BN Spot' : 'Nifty 50 Spot',
            'indexKey'     => $indexKey,
            'strikeStep'   => $isBnf ? 100 : 50,
            'fpStep'       => $isBnf ? 20 : 5,
            'zoneTol'      => $isBnf ? 35 : 15,
            'weightageApi' => $isBnf ? '/api/banknifty-weightage-monitor/data' : '/api/nifty-weightage-monitor/data',
            'settingsKey'  => $isBnf ? 'banknifty_mtf_v2' : 'mtf_v2',
        ];

        return view('nifty-unified.multi-timeframe-v2', compact(
            'selectedDate',
            'availableDates',
            'expiries',
            'selectedExpiry',
            'quantPlaybook',
            'availableTimeframes',
            'selectedTimeframe',
            'tfMinutes',
            'mtfConfig'
        ));
    }

    /**
     * Dedicated Full-Page 5-Minute Candle Decision & Telemetry Forensics Report
     */
    public function telemetryReport(Request $request): View
    {
        $view = $this->index($request);
        $data = $view->getData();
        return view('nifty-unified.telemetry-report-v2', $data);
    }

    /**
     * Dedicated Future Flow Candle Lab: Visualizes 5m Futures with 30-Depth, Option Chain & Situation Glyphs
     */
    public function futureFlowChart(Request $request): View
    {
        $view = $this->index($request);
        $data = $view->getData();
        return view('nifty-unified.future-flow-chart', $data);
    }

    /**
     * API to fetch Option Chain & Greeks snapshot at a specific candle time.
     * Used by the High-Probability Trade Engine for accurate strike selection, pricing & M2M tracking.
     */
    public function getOptionSnapshot(Request $request): JsonResponse
    {
        $symbol = in_array(strtoupper((string) $request->input('symbol', 'NIFTY')), ['NIFTY', 'BANKNIFTY'], true)
            ? strtoupper((string) $request->input('symbol', 'NIFTY'))
            : 'NIFTY';
        $indexKey = $symbol === 'BANKNIFTY' ? 'NSE_INDEX|Nifty Bank' : 'NSE_INDEX|Nifty 50';
        $date = $request->input('date', Carbon::today('Asia/Kolkata')->toDateString());
        $time = substr((string) $request->input('time', '09:15'), 0, 5);
        $expiry = (string) ($request->input('expiry') ?? '');
        $spotPrice = (float) $request->input('spot', 0);

        $nowKolkata = Carbon::now('Asia/Kolkata');
        $todayStr = $nowKolkata->toDateString();
        $isToday = ($date === $todayStr);
        $isAfterHours = $isToday && $nowKolkata->format('H:i:s') >= '15:40:00';
        $isImmutable = ($date < $todayStr) || $isAfterHours;

        // Serve immutable/already-captured 5m option snapshots from cache (isolated per symbol).
        $cacheKey = 'v2_opt_snap:' . $symbol . ':' . $date . ':' . $time . ':' . ($expiry ?: 'auto');
        if ($isImmutable && \Illuminate\Support\Facades\Cache::has($cacheKey)) {
            $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if (is_array($cached)) {
                return response()->json($cached)->header('X-Snapshot-Cache', 'HIT');
            }
        }
        if (!$isImmutable && \Illuminate\Support\Facades\Cache::has($cacheKey)) {
            $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if (is_array($cached)) {
                return response()->json($cached)->header('X-Snapshot-Cache', 'HIT-LIVE');
            }
        }

        $dayStart = "{$date} 00:00:00";
        $dayEnd = "{$date} 23:59:59";
        $table = 'option_chains_history';
        if ($isToday && Schema::hasTable('option_chains')) {
            $hasLive = DB::table('option_chains')
                ->where('underlying_key', $indexKey)
                ->whereBetween('captured_at', ["{$date} 09:00:00", "{$date} 15:35:00"])
                ->exists();
            if ($hasLive) {
                $table = 'option_chains';
            }
        }

        try {
            // Find closest capture timestamp <= date + time:59 (uses captured_at range index instead of whereDate)
            $targetDateTime = "{$date} {$time}:59";

            $query = DB::table($table)
                ->where('underlying_key', $indexKey);

            if ($expiry !== '') {
                $query->where('expiry', $expiry);
            }

            $capturedAt = (clone $query)
                ->whereBetween('captured_at', [$dayStart, $targetDateTime])
                ->orderByDesc('captured_at')
                ->value('captured_at');

            if (!$capturedAt) {
                // Try closest after
                $capturedAt = (clone $query)
                    ->whereBetween('captured_at', [$dayStart, $dayEnd])
                    ->orderBy('captured_at')
                    ->value('captured_at');
            }

            if (!$capturedAt) {
                $fallbackRegime = null;
                try {
                    $fallbackRegime = app(\App\Services\MarketRegimeService::class)
                        ->getRegimeTelemetry($date, $time, $expiry ?: null, $spotPrice);
                } catch (\Throwable $e) {
                    $fallbackRegime = null;
                }
                $emptyPayload = [
                    'success'       => false,
                    'message'       => 'No option chain data available for this timeframe',
                    'rows'          => [],
                    'market_regime' => $fallbackRegime,
                ];
                \Illuminate\Support\Facades\Cache::put($cacheKey, $emptyPayload, $isImmutable ? now()->addHours(12) : now()->addSeconds(30));
                return response()->json($emptyPayload);
            }

            $rows = (clone $query)
                ->where('captured_at', $capturedAt)
                ->select([
                    'instrument_key', 'trading_symbol', 'expiry', 'strike_price', 'option_type',
                    'ltp', 'diff_ltp', 'oi', 'diff_oi', 'volume', 'iv', 'delta', 'theta', 'gamma', 'vega',
                    'build_up', 'underlying_spot_price', 'captured_at'
                ])
                ->get();

            // Enrich LTP with exact 1-minute OHLC open price at {$date} {$time}:00 so entry prices never lag behind option_chains
            $exactTimeMatched = (substr($capturedAt, 11, 5) === $time);
            $ohlcTable = function_exists('getTableName') ? getTableName('ohlc_quotes') : 'ohlc_quotes';
            $instKeys = $rows->pluck('instrument_key')->filter()->unique()->values()->all();
            if (!empty($instKeys) && Schema::hasTable($ohlcTable)) {
                $exactQuotes = DB::table($ohlcTable)
                    ->whereIn('instrument_key', $instKeys)
                    ->where('ts_at', "{$date} {$time}:00")
                    ->get(['instrument_key', 'open', 'close'])
                    ->keyBy('instrument_key');
                if ($exactQuotes->isNotEmpty()) {
                    $exactTimeMatched = true;
                    foreach ($rows as $row) {
                        $q = $exactQuotes->get($row->instrument_key);
                        if ($q && (float) ($q->open ?: $q->close) > 0) {
                            $row->ltp = (float) ($q->open ?: $q->close);
                        }
                    }
                }
            }

            $sellerPanic = $this->computeSellerPanic($rows, $spotPrice, $expiry ?: null);
            $timeStr = substr($capturedAt, 11, 5);
            $marketRegime = null;
            try {
                $marketRegime = app(\App\Services\MarketRegimeService::class)
                    ->getRegimeTelemetry($date, $timeStr, $expiry ?: null, $spotPrice);
            } catch (\Throwable $e) {
                $marketRegime = null;
            }

            $payload = [
                'success'            => true,
                'captured_at'        => $capturedAt,
                'time_str'           => $timeStr,
                'exact_time_matched' => $exactTimeMatched,
                'count'              => $rows->count(),
                'rows'               => $rows,
                'seller_panic'       => $sellerPanic,
                'market_regime'      => $marketRegime,
            ];

            $ttl = $isImmutable
                ? now()->addDays(7)
                : ($exactTimeMatched ? now()->addMinutes(10) : now()->addSeconds(30));
            \Illuminate\Support\Facades\Cache::put($cacheKey, $payload, $ttl);

            return response()->json($payload)->header('X-Snapshot-Cache', 'MISS');
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Fetch the latest persisted Trade Engine & Alarm settings from DB (with timestamps).
     */
    public function getSettings(Request $request): JsonResponse
    {
        if (!Schema::hasTable('trade_engine_settings')) {
            return response()->json(['success' => false, 'settings' => []]);
        }

        $keys = ['trade_engine_v2_cfg', 'nifty_unified_alarm_settings', 'nifty_v2_w_candle_settings'];
        $out = [];
        foreach ($keys as $key) {
            $row = DB::table('trade_engine_settings')
                ->where('setting_key', $key)
                ->orderByDesc('id')
                ->first();
            if ($row) {
                $out[$key] = [
                    'data'         => json_decode($row->settings_json, true) ?? [],
                    'changed_keys' => json_decode($row->changed_keys ?? '[]', true) ?? [],
                    'updated_at'   => $row->created_at,
                ];
            }
        }

        return response()->json(['success' => true, 'settings' => $out]);
    }

    /**
     * Append a timestamped Trade Engine / Alarm settings snapshot whenever a setting changes.
     */
    public function saveSettings(Request $request): JsonResponse
    {
        if (!Schema::hasTable('trade_engine_settings')) {
            return response()->json(['success' => false, 'message' => 'Settings table not migrated'], 500);
        }

        $key = (string) $request->input('setting_key', '');
        $data = $request->input('settings');
        $source = substr((string) $request->input('source', 'ui'), 0, 32);

        if (!in_array($key, ['trade_engine_v2_cfg', 'nifty_unified_alarm_settings', 'nifty_v2_w_candle_settings', 'zeroclick_v2_allowed_tiers'], true) || !is_array($data)) {
            return response()->json(['success' => false, 'message' => 'Invalid setting payload'], 422);
        }

        $prevRow = DB::table('trade_engine_settings')
            ->where('setting_key', $key)
            ->orderByDesc('id')
            ->first();
        $prevData = $prevRow ? (json_decode($prevRow->settings_json, true) ?? []) : [];

        $changedKeys = [];
        foreach ($data as $k => $v) {
            if (!array_key_exists($k, $prevData) || $prevData[$k] !== $v) {
                $changedKeys[] = $k;
            }
        }

        // Skip duplicate insert if nothing actually changed
        if ($prevRow && empty($changedKeys) && count($data) === count($prevData)) {
            return response()->json([
                'success'      => true,
                'unchanged'    => true,
                'updated_at'   => $prevRow->created_at,
                'changed_keys' => [],
            ]);
        }

        $now = Carbon::now('Asia/Kolkata')->toDateTimeString();
        DB::table('trade_engine_settings')->insert([
            'setting_key'   => $key,
            'settings_json' => json_encode($data),
            'changed_keys'  => json_encode($changedKeys),
            'source'        => $source,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        return response()->json([
            'success'      => true,
            'unchanged'    => false,
            'updated_at'   => $now,
            'changed_keys' => $changedKeys,
        ]);
    }

    /**
     * Detect Multi-Strike Seller Panic (OI Flip + Short Cover Unwind across ATM ± 200 on nearest expiry).
     */
    private function computeSellerPanic($rows, float $spotPrice = 0, ?string $expiry = null): array
    {
        $empty = [
            'state'             => 'NONE',
            'tier'              => 'NONE',
            'atm'               => 0,
            'window_strikes'    => 9,
            'ce_unwind_strikes' => 0,
            'pe_unwind_strikes' => 0,
            'ce_doi_sum'        => 0,
            'pe_doi_sum'        => 0,
            'ce_oi_sum'         => 0,
            'pe_oi_sum'         => 0,
            'oi_flip_bull'      => false,
            'oi_flip_bear'      => false,
        ];

        if ($rows->isEmpty()) {
            return $empty;
        }

        if ($spotPrice <= 0) {
            $spotPrice = (float) ($rows->first()->underlying_spot_price ?? 0);
        }
        if ($spotPrice <= 0) {
            return $empty;
        }

        // Filter to a single expiry (nearest active expiry if not specified) to avoid counting far-month expiries
        $targetExpiry = $expiry ?: $rows->pluck('expiry')->filter()->sort()->first();

        $atm = (int) (round($spotPrice / 50) * 50);
        $minStrike = $atm - 200;
        $maxStrike = $atm + 200;

        $ceUnwind = 0;
        $peUnwind = 0;
        $ceDoiSum = 0;
        $peDoiSum = 0;
        $ceOiSum = 0;
        $peOiSum = 0;

        foreach ($rows as $row) {
            if ($targetExpiry && ($row->expiry ?? null) !== $targetExpiry) {
                continue;
            }
            $strike = (int) $row->strike_price;
            if ($strike < $minStrike || $strike > $maxStrike) {
                continue;
            }
            $oi = (int) $row->oi;
            $doi = (int) $row->diff_oi;
            $dLtp = (float) ($row->diff_ltp ?? 0);
            $buildUp = (string) ($row->build_up ?? '');
            $isShortCover = ($doi < 0) && ($buildUp === 'Short Cover' || $dLtp > 0);

            if ($row->option_type === 'CE') {
                $ceOiSum += $oi;
                $ceDoiSum += $doi;
                if ($isShortCover) {
                    $ceUnwind++;
                }
            } elseif ($row->option_type === 'PE') {
                $peOiSum += $oi;
                $peDoiSum += $doi;
                if ($isShortCover) {
                    $peUnwind++;
                }
            }
        }

        $oiFlipBull = $peOiSum > $ceOiSum;
        $oiFlipBear = $ceOiSum > $peOiSum;

        $bullPanic = ($ceUnwind >= 3 && $ceDoiSum < 0 && ($oiFlipBull || $peDoiSum > 0));
        $bearPanic = ($peUnwind >= 3 && $peDoiSum < 0 && ($oiFlipBear || $ceDoiSum > 0));

        $state = 'NONE';
        $tier = 'NONE';
        if ($bullPanic && (!$bearPanic || $ceUnwind >= $peUnwind)) {
            $state = 'BULL_PANIC';
            $tier = ($ceUnwind >= 4 && $oiFlipBull) ? 'HIGH' : 'MODERATE';
        } elseif ($bearPanic) {
            $state = 'BEAR_PANIC';
            $tier = ($peUnwind >= 4 && $oiFlipBear) ? 'HIGH' : 'MODERATE';
        }

        return [
            'state'             => $state,
            'tier'              => $tier,
            'atm'               => $atm,
            'window_strikes'    => 9,
            'ce_unwind_strikes' => $ceUnwind,
            'pe_unwind_strikes' => $peUnwind,
            'ce_doi_sum'        => $ceDoiSum,
            'pe_doi_sum'        => $peDoiSum,
            'ce_oi_sum'         => $ceOiSum,
            'pe_oi_sum'         => $peOiSum,
            'oi_flip_bull'      => $oiFlipBull,
            'oi_flip_bear'      => $oiFlipBear,
        ];
    }

    /**
     * Persist evaluated 5M Candle Decision Logs (with Decision Matrix scores & criteria)
     * and Session Trades for fast SQL criteria/probability filtering & backtesting.
     */
    public function persistSession(Request $request): JsonResponse
    {
        if (!Schema::hasTable('v2_candle_decision_logs') || !Schema::hasTable('v2_session_trades')) {
            return response()->json(['success' => false, 'message' => 'V2 decision tables not migrated'], 500);
        }

        $tradeDate = (string) $request->input('trade_date', '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tradeDate)) {
            return response()->json(['success' => false, 'message' => 'Invalid trade_date'], 422);
        }

        $symbol = in_array(strtoupper((string) $request->input('symbol', 'NIFTY')), ['NIFTY', 'BANKNIFTY'], true)
            ? strtoupper((string) $request->input('symbol', 'NIFTY'))
            : 'NIFTY';
        $timeframe = substr((string) $request->input('timeframe', '5m'), 0, 8) ?: '5m';
        $candles = $request->input('candles', []);
        $trades = $request->input('trades', []);
        $now = now();

        $candleRows = [];
        if (is_array($candles)) {
            foreach ($candles as $c) {
                if (!is_array($c) || empty($c['candle_time'])) {
                    continue;
                }
                $candleRows[] = [
                    'symbol'            => $symbol,
                    'trade_date'        => $tradeDate,
                    'timeframe'         => $timeframe,
                    'candle_time'       => substr((string) $c['candle_time'], 0, 8),
                    'spot'              => round((float) ($c['spot'] ?? 0), 2),
                    'vwap'              => isset($c['vwap']) && $c['vwap'] !== null ? round((float) $c['vwap'], 2) : null,
                    'direction'         => substr((string) ($c['direction'] ?? 'NEUTRAL'), 0, 10),
                    'total_score'       => max(0, min(100, (int) ($c['total_score'] ?? 0))),
                    'conf_threshold'    => max(0, min(100, (int) ($c['conf_threshold'] ?? 80))),
                    'meets_score'       => !empty($c['meets_score']),
                    'vwap_valid'        => !empty($c['vwap_valid']),
                    'vwap_state'        => isset($c['vwap_state']) ? substr((string) $c['vwap_state'], 0, 24) : null,
                    'vwap_dist'         => isset($c['vwap_dist']) && $c['vwap_dist'] !== null ? round((float) $c['vwap_dist'], 2) : null,
                    'stock_score'       => max(0, min(40, (int) ($c['stock_score'] ?? 0))),
                    'options_score'     => max(0, min(30, (int) ($c['options_score'] ?? 0))),
                    'oi_wall_score'     => max(0, min(10, (int) ($c['oi_wall_score'] ?? 0))),
                    'oi_squeeze_score'  => max(0, min(10, (int) ($c['oi_squeeze_score'] ?? 0))),
                    'depth_score'       => max(0, min(10, (int) ($c['depth_score'] ?? 0))),
                    'stk_bull_cnt_pct'  => round((float) ($c['stk_bull_cnt_pct'] ?? 0), 2),
                    'stk_bull_wt_pct'   => round((float) ($c['stk_bull_wt_pct'] ?? 0), 2),
                    'stk_bear_cnt_pct'  => round((float) ($c['stk_bear_cnt_pct'] ?? 0), 2),
                    'stk_bear_wt_pct'   => round((float) ($c['stk_bear_wt_pct'] ?? 0), 2),
                    'opt_up_wt_pct'     => round((float) ($c['opt_up_wt_pct'] ?? 0), 2),
                    'opt_down_wt_pct'   => round((float) ($c['opt_down_wt_pct'] ?? 0), 2),
                    'oi_diff_pct'       => round((float) ($c['oi_diff_pct'] ?? 0), 2),
                    'oi_skew_label'     => isset($c['oi_skew_label']) ? substr((string) $c['oi_skew_label'], 0, 64) : null,
                    'depth_ratio'       => isset($c['depth_ratio']) && $c['depth_ratio'] !== null ? round((float) $c['depth_ratio'], 2) : null,
                    'depth_bias'        => isset($c['depth_bias']) ? substr((string) $c['depth_bias'], 0, 16) : null,
                    'candle_state'      => substr((string) ($c['candle_state'] ?? 'STANDBY'), 0, 32),
                    'verdict_text'      => isset($c['verdict_text']) ? substr((string) $c['verdict_text'], 0, 128) : null,
                    'diagnostic_reason' => $c['diagnostic_reason'] ?? null,
                    'matrix_json'       => isset($c['matrix_json']) ? json_encode($c['matrix_json']) : null,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];
            }
        }

        if (!empty($candleRows)) {
            V2CandleDecisionLog::upsert(
                $candleRows,
                ['symbol', 'trade_date', 'timeframe', 'candle_time'],
                [
                    'spot', 'vwap', 'direction', 'total_score', 'conf_threshold',
                    'meets_score', 'vwap_valid', 'vwap_state', 'vwap_dist',
                    'stock_score', 'options_score', 'oi_wall_score', 'oi_squeeze_score', 'depth_score',
                    'stk_bull_cnt_pct', 'stk_bull_wt_pct', 'stk_bear_cnt_pct', 'stk_bear_wt_pct',
                    'opt_up_wt_pct', 'opt_down_wt_pct', 'oi_diff_pct', 'oi_skew_label',
                    'depth_ratio', 'depth_bias', 'candle_state', 'verdict_text',
                    'diagnostic_reason', 'matrix_json', 'updated_at',
                ]
            );
        }

        $tradeRows = [];
        if (is_array($trades)) {
            foreach ($trades as $idx => $t) {
                if (!is_array($t) || empty($t['entry_time'])) {
                    continue;
                }
                $dir = substr((string) ($t['direction'] ?? 'BULL'), 0, 10);
                $entryTime = substr((string) $t['entry_time'], 0, 8);
                $instStr = isset($t['instrument']) ? (string) $t['instrument'] : '';
                $strikeVal = isset($t['strike']) && $t['strike'] !== null ? (int) $t['strike'] : 0;
                $spotVal = (float) ($t['entry_spot'] ?? 0);

                // Prevent cross-symbol contamination (e.g., Bank Nifty 62xxx saved under NIFTY)
                if ($symbol === 'NIFTY' && ($spotVal > 40000 || $strikeVal > 40000 || str_starts_with(strtoupper($instStr), 'BN '))) {
                    continue;
                }
                if ($symbol === 'BANKNIFTY' && (($spotVal > 0 && $spotVal < 35000) || ($strikeVal > 0 && $strikeVal < 35000))) {
                    continue;
                }

                $rawUid = !empty($t['trade_uid'])
                    ? substr((string) $t['trade_uid'], 0, 68)
                    : sprintf('UI_%s_%s_%s_%d', $tradeDate, str_replace(':', '', $entryTime), $dir, $idx + 1);
                $uid = ($symbol !== 'NIFTY' && !str_starts_with($rawUid, $symbol . '_'))
                    ? substr($symbol . '_' . $rawUid, 0, 80)
                    : $rawUid;

                $tradeRows[] = [
                    'symbol'           => $symbol,
                    'trade_date'       => $tradeDate,
                    'trade_uid'        => $uid,
                    'direction'        => $dir,
                    'action'           => substr((string) ($t['action'] ?? 'BUY'), 0, 16),
                    'instrument'       => isset($t['instrument']) ? substr((string) $t['instrument'], 0, 64) : null,
                    'strike'           => isset($t['strike']) && $t['strike'] !== null ? (int) $t['strike'] : null,
                    'opt_type'         => isset($t['opt_type']) ? substr((string) $t['opt_type'], 0, 16) : null,
                    'setup_type'       => isset($t['setup_type']) ? substr((string) $t['setup_type'], 0, 48) : null,
                    'entry_time'       => $entryTime,
                    'entry_spot'       => round((float) ($t['entry_spot'] ?? 0), 2),
                    'entry_opt_price'  => isset($t['entry_opt_price']) && $t['entry_opt_price'] !== null ? round((float) $t['entry_opt_price'], 2) : null,
                    'entry_lots'       => max(1, (int) ($t['entry_lots'] ?? 3)),
                    'exit_time'        => isset($t['exit_time']) && $t['exit_time'] !== null ? substr((string) $t['exit_time'], 0, 8) : null,
                    'exit_spot'        => isset($t['exit_spot']) && $t['exit_spot'] !== null ? round((float) $t['exit_spot'], 2) : null,
                    'exit_opt_price'   => isset($t['exit_opt_price']) && $t['exit_opt_price'] !== null ? round((float) $t['exit_opt_price'], 2) : null,
                    'pnl_points'       => round((float) ($t['pnl_points'] ?? 0), 2),
                    'pnl_rupees'       => round((float) ($t['pnl_rupees'] ?? 0), 2),
                    'exit_reason'      => isset($t['exit_reason']) ? substr((string) $t['exit_reason'], 0, 255) : null,
                    'status'           => substr((string) ($t['status'] ?? 'CLOSED'), 0, 24),
                    'entry_score'      => isset($t['entry_score']) && $t['entry_score'] !== null ? max(0, min(100, (int) $t['entry_score'])) : null,
                    'oi_skew_at_entry' => isset($t['oi_skew_at_entry']) && $t['oi_skew_at_entry'] !== null ? round((float) $t['oi_skew_at_entry'], 2) : null,
                    'meta_json'        => isset($t['meta_json']) ? json_encode($t['meta_json']) : null,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ];
            }
        }

        if (!empty($tradeRows)) {
            V2SessionTrade::upsert(
                $tradeRows,
                ['trade_uid'],
                [
                    'direction', 'action', 'instrument', 'strike', 'opt_type', 'setup_type',
                    'entry_time', 'entry_spot', 'entry_opt_price', 'entry_lots',
                    'exit_time', 'exit_spot', 'exit_opt_price', 'pnl_points', 'pnl_rupees',
                    'exit_reason', 'status', 'entry_score', 'oi_skew_at_entry', 'meta_json', 'updated_at',
                ]
            );
        }

        return response()->json([
            'success'       => true,
            'trade_date'    => $tradeDate,
            'candles_saved' => count($candleRows),
            'trades_saved'  => count($tradeRows),
        ]);
    }

    /**
     * Fetch stored live V2 session trades for a date so post-market reloads
     * display the exact trades captured during live market hours.
     */
    public function getSessionTrades(Request $request): JsonResponse
    {
        if (!Schema::hasTable('v2_session_trades')) {
            return response()->json(['success' => true, 'trades' => []]);
        }
        $date = $request->query('date', now('Asia/Kolkata')->toDateString());
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
            return response()->json(['success' => false, 'message' => 'Invalid date'], 422);
        }

        $symbol = in_array(strtoupper((string) $request->query('symbol', 'NIFTY')), ['NIFTY', 'BANKNIFTY'], true)
            ? strtoupper((string) $request->query('symbol', 'NIFTY'))
            : 'NIFTY';
        $rows = V2SessionTrade::where('symbol', $symbol)
            ->where('trade_date', $date)
            ->orderBy('entry_time')
            ->orderBy('id')
            ->get();

        return response()->json([
            'success'    => true,
            'symbol'     => $symbol,
            'trade_date' => $date,
            'trades'     => $rows,
        ]);
    }

    /**
     * Query stored V2 Candle Decision Logs & Session Trades by criteria & probabilities.
     */
    public function queryDecisionLogs(Request $request): JsonResponse
    {
        if (!Schema::hasTable('v2_candle_decision_logs')) {
            return response()->json(['success' => false, 'message' => 'Table not migrated'], 500);
        }

        $q = V2CandleDecisionLog::query();

        if ($request->filled('date')) {
            $q->where('trade_date', $request->input('date'));
        }
        if ($request->filled('from_date')) {
            $q->where('trade_date', '>=', $request->input('from_date'));
        }
        if ($request->filled('to_date')) {
            $q->where('trade_date', '<=', $request->input('to_date'));
        }
        if ($request->filled('timeframe')) {
            $q->where('timeframe', $request->input('timeframe'));
        }
        if ($request->filled('min_score')) {
            $q->where('total_score', '>=', (int) $request->input('min_score'));
        }
        if ($request->filled('max_score')) {
            $q->where('total_score', '<=', (int) $request->input('max_score'));
        }
        if ($request->filled('direction')) {
            $q->where('direction', strtoupper((string) $request->input('direction')));
        }
        if ($request->filled('candle_state')) {
            $q->where('candle_state', strtoupper((string) $request->input('candle_state')));
        }
        if ($request->has('meets_score') && $request->input('meets_score') !== '') {
            $q->where('meets_score', filter_var($request->input('meets_score'), FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->has('vwap_valid') && $request->input('vwap_valid') !== '') {
            $q->where('vwap_valid', filter_var($request->input('vwap_valid'), FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->filled('min_stk_pct')) {
            $minStk = (float) $request->input('min_stk_pct');
            $q->where(function ($sub) use ($minStk) {
                $sub->where('stk_bull_wt_pct', '>=', $minStk)
                    ->orWhere('stk_bear_wt_pct', '>=', $minStk);
            });
        }
        if ($request->filled('min_opt_pct')) {
            $minOpt = (float) $request->input('min_opt_pct');
            $q->where(function ($sub) use ($minOpt) {
                $sub->where('opt_up_wt_pct', '>=', $minOpt)
                    ->orWhere('opt_down_wt_pct', '>=', $minOpt);
            });
        }

        $limit = max(1, min(1000, (int) $request->input('limit', 200)));
        $logs = $q->orderByDesc('trade_date')->orderBy('candle_time')->limit($limit)->get();

        // Auto-enrich any stored log rows missing full 30-Depth OHLC / Session Dominance fields
        $datesNeedingEnrich = [];
        foreach ($logs as $row) {
            $dtStr = $row->trade_date instanceof \DateTimeInterface ? $row->trade_date->format('Y-m-d') : substr((string) $row->trade_date, 0, 10);
            $m = is_array($row->matrix_json) ? $row->matrix_json : (json_decode((string) $row->matrix_json, true) ?: []);
            if (!array_key_exists('buy_qty', $m) || !array_key_exists('sess_buy_qty', $m) || !array_key_exists('fut_open', $m)) {
                $datesNeedingEnrich[$dtStr] = true;
            }
        }
        if (!empty($datesNeedingEnrich)) {
            $ofController = app(OrderFlowStrategyController::class);
            $ofByDate = [];
            foreach (array_keys($datesNeedingEnrich) as $dt) {
                try {
                    $ofReq = Request::create('/api/order-flow/5m-volume-flow', 'GET', ['symbol' => 'NIFTY', 'date' => $dt]);
                    $ofData = json_decode($ofController->get5mVolumeFlow($ofReq)->getContent(), true);
                    $buckets = $ofData['buckets'] ?? [];
                    $map = [];
                    $sBuy = 0; $sSell = 0; $sBuyTrd = 0; $sSellTrd = 0;
                    foreach ($buckets as $bk) {
                        $bt = $bk['time_bucket'] ?? $bk['time'] ?? '';
                        if (!$bt) continue;
                        $sBuy += (float) ($bk['buy_qty'] ?? 0);
                        $sSell += (float) ($bk['sell_qty'] ?? 0);
                        $sBuyTrd += (int) ($bk['buy_trades'] ?? 0);
                        $sSellTrd += (int) ($bk['sell_trades'] ?? 0);
                        $sTot = $sBuy + $sSell;
                        $bk['_sess'] = [
                            'sess_buy_qty'    => (int) round($sBuy),
                            'sess_buy_pct'    => $sTot > 0 ? round(($sBuy / $sTot) * 100, 1) : 0,
                            'sess_buy_trades' => $sBuyTrd,
                            'sess_sell_qty'   => (int) round($sSell),
                            'sess_sell_pct'   => $sTot > 0 ? round(($sSell / $sTot) * 100, 1) : 0,
                            'sess_sell_trades'=> $sSellTrd,
                            'sess_total_vol'  => (int) round($sTot),
                            'sess_net_cvd'    => (int) round($sBuy - $sSell),
                            'sess_vol_ratio'  => ($sBuy > 0 && $sSell > 0) ? round(max($sBuy, $sSell) / min($sBuy, $sSell), 2) : null,
                            'sess_edge'       => $sBuy > $sSell * 1.1 ? 'BUYERS DOMINANT' : ($sSell > $sBuy * 1.1 ? 'SELLERS DOMINANT' : 'BALANCED'),
                        ];
                        $map[$bt] = $bk;
                    }
                    $ofByDate[$dt] = $map;
                } catch (\Throwable $e) {
                    $ofByDate[$dt] = [];
                }
            }
            foreach ($logs as $row) {
                $dtStr = $row->trade_date instanceof \DateTimeInterface ? $row->trade_date->format('Y-m-d') : substr((string) $row->trade_date, 0, 10);
                $bk = $ofByDate[$dtStr][$row->candle_time] ?? null;
                if (!$bk) continue;
                $m = is_array($row->matrix_json) ? $row->matrix_json : (json_decode((string) $row->matrix_json, true) ?: []);
                if (!array_key_exists('buy_qty', $m) || !array_key_exists('sess_buy_qty', $m) || !array_key_exists('fut_open', $m)) {
                    $m['buy_qty']          = (int) ($bk['buy_qty'] ?? 0);
                    $m['sell_qty']         = (int) ($bk['sell_qty'] ?? 0);
                    $m['total_qty']        = (int) ($bk['total_qty'] ?? 0);
                    $m['buy_trades']       = (int) ($bk['buy_trades'] ?? 0);
                    $m['sell_trades']      = (int) ($bk['sell_trades'] ?? 0);
                    $m['net_delta']        = (int) round((float) ($bk['net_delta'] ?? ($m['net_delta'] ?? 0)));
                    $m['cvd']              = (int) round((float) ($bk['cvd'] ?? ($m['cvd'] ?? 0)));
                    $m['dominant_side']    = $bk['dominant_side'] ?? ($m['dominant_side'] ?? null);
                    $m['fut_open']         = $bk['open_price'] ?? null;
                    $m['fut_high']         = $bk['high_price'] ?? null;
                    $m['fut_low']          = $bk['low_price'] ?? null;
                    $m['fut_close']        = $bk['close_price'] ?? null;
                    $m['fut_price_change'] = $bk['price_change'] ?? null;
                    $m['fut_price_range']  = $bk['price_range'] ?? null;
                    $m['of_event']         = $bk['event'] ?? null;
                    $m['of_event_short']   = $bk['event_short'] ?? null;
                    $m['dynamics']         = $bk['dynamics'] ?? ($m['dynamics'] ?? 'NORMAL');
                    $m['dynamics_tag']     = $bk['dynamics_tag'] ?? null;
                    $m['avg_clip_qty']     = (int) ($bk['avg_clip_qty'] ?? 0);
                    $m['is_stealth_slicing'] = (bool) ($bk['is_stealth_slicing'] ?? false);
                    $m['slicing_count']    = (int) ($bk['slicing_count'] ?? 0);
                    $m['intra_bar_events'] = $bk['intra_bar_history']['events'] ?? null;
                    $m['iceberg_buy']      = (int) ($bk['iceberg_buy'] ?? ($m['iceberg_buy'] ?? 0));
                    $m['iceberg_sell']     = (int) ($bk['iceberg_sell'] ?? ($m['iceberg_sell'] ?? 0));
                    $m['spoof_count']      = (int) ($bk['spoof_count'] ?? ($m['spoof_count'] ?? 0));
                    $m = array_merge($m, $bk['_sess']);
                    $row->matrix_json = $m;
                    V2CandleDecisionLog::where('id', $row->id)->update(['matrix_json' => json_encode($m)]);
                }
            }
        }

        $trades = [];
        if (filter_var($request->input('include_trades', false), FILTER_VALIDATE_BOOLEAN)) {
            $tq = V2SessionTrade::query();
            if ($request->filled('date')) {
                $tq->where('trade_date', $request->input('date'));
            }
            if ($request->filled('from_date')) {
                $tq->where('trade_date', '>=', $request->input('from_date'));
            }
            if ($request->filled('to_date')) {
                $tq->where('trade_date', '<=', $request->input('to_date'));
            }
            $trades = $tq->orderByDesc('trade_date')->orderBy('entry_time')->limit($limit)->get();
        }

        return response()->json([
            'success' => true,
            'count'   => $logs->count(),
            'logs'    => $logs,
            'trades'  => $trades,
        ]);
    }

    /**
     * Render the full-page 5-Minute Stored Candle Decision & L3 Audit Explorer.
     */
    public function candleAudit(Request $request)
    {
        $selectedDate = $request->query('date', now('Asia/Kolkata')->toDateString());
        return view('nifty-unified.v2-candle-audit', [
            'selectedDate' => $selectedDate,
        ]);
    }

    /**
     * Render the Day-by-Day Trades & Tier S/A/B/C Trust Dashboard.
     */
    public function tierDashboard(Request $request)
    {
        $engineFilter = strtoupper((string) $request->query('engine', 'ALL'));
        $tierFilter = strtoupper((string) $request->query('tier', 'ALL'));
        $outcomeFilter = strtoupper((string) $request->query('outcome', 'ALL'));
        $fromDate = $request->query('from', '');
        $toDate = $request->query('to', '');

        $query = DB::table('v2_session_trades')
            ->orderBy('trade_date', 'asc')
            ->orderBy('entry_time', 'asc')
            ->orderBy('id', 'asc');

        if ($fromDate !== '') {
            $query->where('trade_date', '>=', $fromDate);
        }
        if ($toDate !== '') {
            $query->where('trade_date', '<=', $toDate);
        }

        $rawRows = Schema::hasTable('v2_session_trades') ? $query->get() : collect();
        $engineVersions = ['ALL', 'V2-DUAL', 'V1', 'V2-SCALP'];

        // Sequence trades per (trade_date, engine_version) so Tier S/A/B/C matches live classifySetupTier()
        $seqMap = [];
        $allTrades = [];
        $allDates = [];

        foreach ($rawRows as $r) {
            $meta = is_string($r->meta_json) ? (json_decode($r->meta_json, true) ?: []) : [];
            $engineVer = strtoupper((string) ($meta['engine_version'] ?? (str_contains($r->trade_uid, 'V2-SCALP') ? 'V2-SCALP' : (str_contains($r->trade_uid, 'V2-DUAL') ? 'V2-DUAL' : 'V1'))));

            if (!in_array($engineVer, $engineVersions, true)) {
                $engineVersions[] = $engineVer;
            }
            if ($engineFilter !== 'ALL' && $engineVer !== $engineFilter) {
                continue;
            }

            $seqKey = $r->trade_date . '|' . $engineVer;
            $seqMap[$seqKey] = ($seqMap[$seqKey] ?? 0) + 1;
            $tradeSeq = $seqMap[$seqKey];

            $hp = $meta['high_prob_meta'] ?? [];
            $optVal = 0;
            foreach (($hp['factors'] ?? []) as $fac) {
                $lbl = (string) ($fac['label'] ?? '');
                if (stripos($lbl, 'Options') === 0 && preg_match('/(\d+)/', $lbl, $m)) {
                    $optVal = (float) $m[1];
                    break;
                }
            }
            $totalScore = (float) ($meta['struct_score'] ?? 0);
            $isDiamondElite = (($hp['tier'] ?? '') === 'ELITE_81');
            $setupReason = (string) ($meta['setup_reason'] ?? '');
            $isOppUnwind = (stripos($setupReason, 'opposing') !== false && stripos($setupReason, 'unwind') !== false);

            $tierInfo = $this->classifySetupTierForDashboard(
                $tradeSeq,
                substr((string) $r->entry_time, 0, 5),
                $totalScore,
                $optVal,
                (string) $r->action,
                $isDiamondElite,
                $isOppUnwind
            );

            $pnlRs = (float) ($r->pnl_rupees ?? 0);
            $pnlPts = (float) ($r->pnl_points ?? 0);
            $isWin = $pnlRs > 0;
            $isLoss = $pnlRs < 0;

            if ($tierFilter !== 'ALL' && $tierInfo['tier'] !== $tierFilter) {
                continue;
            }
            if ($outcomeFilter === 'WIN' && !$isWin) {
                continue;
            }
            if ($outcomeFilter === 'LOSS' && !$isLoss) {
                continue;
            }

            $allDates[$r->trade_date] = true;
            $allTrades[] = [
                'id'           => $r->id,
                'trade_date'   => $r->trade_date,
                'trade_uid'    => $r->trade_uid,
                'engine'       => $engineVer,
                'seq'          => $tradeSeq,
                'direction'    => $r->direction,
                'action'       => $r->action,
                'instrument'   => $r->instrument,
                'strike'       => $r->strike,
                'opt_type'     => $r->opt_type,
                'setup_type'   => $r->setup_type,
                'setup_reason' => $setupReason,
                'entry_time'   => substr((string) $r->entry_time, 0, 5),
                'exit_time'    => substr((string) ($r->exit_time ?? ''), 0, 5),
                'entry_spot'   => (float) ($r->entry_spot ?? 0),
                'exit_spot'    => (float) ($r->exit_spot ?? 0),
                'entry_lots'   => (int) ($r->entry_lots ?? 0),
                'pnl_points'   => $pnlPts,
                'pnl_rupees'   => $pnlRs,
                'exit_reason'  => (string) ($r->exit_reason ?? ''),
                'status'       => (string) ($r->status ?? ''),
                'struct_score' => $totalScore,
                'live30_score' => $meta['live30_score'] ?? null,
                'opt_val'      => $optVal,
                'tier'         => $tierInfo['tier'],
                'tier_label'   => $tierInfo['label'],
                'tier_icon'    => $tierInfo['icon'],
                'tier_reason'  => $tierInfo['reason'],
                'is_win'       => $isWin,
                'is_loss'      => $isLoss,
            ];
        }

        // Compute Tier S / A / B / C stats
        $tierOrder = ['TIER_S', 'TIER_A', 'TIER_B', 'TIER_C'];
        $tierMeta = [
            'TIER_S' => ['label' => 'TIER S', 'icon' => '🏆', 'desc' => '2nd trade (<90) or Morning <12:30 (Score 80–89)', 'playbook' => 'Scale up (4–5L) • Hold +30p T1'],
            'TIER_A' => ['label' => 'TIER A', 'icon' => '💎', 'desc' => 'Diamond Elite, Opt ≥75% (<90), or Morning SELL (<90)', 'playbook' => 'Normal+ (3–4L) • +20p / +30p / +50p'],
            'TIER_B' => ['label' => 'TIER B', 'icon' => '🎯', 'desc' => 'Standard setup (Score <90, Seq ≥2)', 'playbook' => 'Standard (2–3L) • Quick +15p–20p'],
            'TIER_C' => ['label' => 'TIER C', 'icon' => '⚠️', 'desc' => 'Climax ≥90, 1st opening trade, or opposing OI unwind', 'playbook' => 'Small size (1L) / Skip'],
        ];
        $tierStats = [];
        foreach ($tierOrder as $tk) {
            $subset = array_filter($allTrades, fn ($t) => $t['tier'] === $tk);
            $cnt = count($subset);
            $wins = count(array_filter($subset, fn ($t) => $t['is_win']));
            $losses = count(array_filter($subset, fn ($t) => $t['is_loss']));
            $dec = $wins + $losses;
            $wr = $dec > 0 ? round(($wins / $dec) * 100, 1) : 0.0;
            $totRs = array_sum(array_column($subset, 'pnl_rupees'));
            $totPts = round(array_sum(array_column($subset, 'pnl_points')), 1);
            $avgRs = $cnt > 0 ? round($totRs / $cnt, 0) : 0;

            if ($cnt < 5) {
                $trustLabel = 'LOW DATA';
                $trustColor = 'slate';
            } elseif ($wr >= 75.0 && $totRs > 0) {
                $trustLabel = 'HIGH TRUST';
                $trustColor = 'emerald';
            } elseif ($wr >= 60.0 && $totRs >= 0) {
                $trustLabel = 'BUILDING';
                $trustColor = 'amber';
            } else {
                $trustLabel = 'CAUTION';
                $trustColor = 'rose';
            }

            $tierStats[$tk] = [
                'key'         => $tk,
                'label'       => $tierMeta[$tk]['label'],
                'icon'        => $tierMeta[$tk]['icon'],
                'desc'        => $tierMeta[$tk]['desc'],
                'playbook'    => $tierMeta[$tk]['playbook'],
                'total'       => $cnt,
                'wins'        => $wins,
                'losses'      => $losses,
                'breakeven'   => $cnt - $wins - $losses,
                'win_rate'    => $wr,
                'pnl_rupees'  => $totRs,
                'pnl_points'  => $totPts,
                'avg_rupees'  => $avgRs,
                'trust_label' => $trustLabel,
                'trust_color' => $trustColor,
            ];
        }

        // Overall KPI
        $totalTrades = count($allTrades);
        $totalWins = count(array_filter($allTrades, fn ($t) => $t['is_win']));
        $totalLosses = count(array_filter($allTrades, fn ($t) => $t['is_loss']));
        $totalDec = $totalWins + $totalLosses;
        $overallWr = $totalDec > 0 ? round(($totalWins / $totalDec) * 100, 1) : 0.0;
        $totalRs = array_sum(array_column($allTrades, 'pnl_rupees'));
        $totalPts = round(array_sum(array_column($allTrades, 'pnl_points')), 1);

        // Group day-by-day (newest date first)
        $grouped = [];
        foreach ($allTrades as $t) {
            $d = $t['trade_date'];
            if (!isset($grouped[$d])) {
                $grouped[$d] = [
                    'date'       => $d,
                    'trades'     => [],
                    'wins'       => 0,
                    'losses'     => 0,
                    'pnl_rupees' => 0.0,
                    'pnl_points' => 0.0,
                    'tiers'      => ['TIER_S' => 0, 'TIER_A' => 0, 'TIER_B' => 0, 'TIER_C' => 0],
                ];
            }
            $grouped[$d]['trades'][] = $t;
            if ($t['is_win']) $grouped[$d]['wins']++;
            if ($t['is_loss']) $grouped[$d]['losses']++;
            $grouped[$d]['pnl_rupees'] += $t['pnl_rupees'];
            $grouped[$d]['pnl_points'] += $t['pnl_points'];
            $grouped[$d]['tiers'][$t['tier']]++;
        }
        krsort($grouped);

        $bestTier = collect($tierStats)->filter(fn ($s) => $s['total'] > 0)->sortByDesc('pnl_rupees')->first();
        $worstTier = collect($tierStats)->filter(fn ($s) => $s['total'] > 0)->sortBy('pnl_rupees')->first();

        return view('nifty-unified.v2-tier-dashboard', [
            'engineFilter'   => $engineFilter,
            'tierFilter'     => $tierFilter,
            'outcomeFilter'  => $outcomeFilter,
            'fromDate'       => $fromDate,
            'toDate'         => $toDate,
            'engineVersions' => $engineVersions,
            'tierStats'      => $tierStats,
            'groupedDays'    => $grouped,
            'summary'        => [
                'days'        => count($allDates),
                'total'       => $totalTrades,
                'wins'        => $totalWins,
                'losses'      => $totalLosses,
                'win_rate'    => $overallWr,
                'pnl_rupees'  => $totalRs,
                'pnl_points'  => $totalPts,
                'best_tier'   => $bestTier,
                'worst_tier'  => $worstTier,
            ],
        ]);
    }

    /**
     * Exact PHP mirror of frontend classifySetupTier() in multi-timeframe-v2.blade.php.
     */
    private function classifySetupTierForDashboard(
        int $tradeSeq,
        string $tStr,
        float $totalScore,
        float $optVal,
        string $action,
        bool $isDiamondElite,
        bool $isOpposingOiUnwind
    ): array {
        $isMorning1230 = ($tStr !== '' && $tStr < '12:30');
        $isSell = strtoupper($action) === 'SELL';

        if ($isOpposingOiUnwind) {
            return ['tier' => 'TIER_C', 'icon' => '⚠️', 'label' => 'TIER C', 'reason' => 'Opposing OI unwinding'];
        }
        if (($tradeSeq === 2 && $totalScore < 90) || ($isMorning1230 && $totalScore >= 80 && $totalScore < 90)) {
            return [
                'tier' => 'TIER_S', 'icon' => '🏆', 'label' => 'TIER S',
                'reason' => $tradeSeq === 2 ? '2nd trade (<90)' : 'Morning <12:30 & Score 80–89',
            ];
        }
        if ($isDiamondElite || ($optVal >= 75 && $totalScore < 90) || ($isMorning1230 && $isSell && $totalScore < 90)) {
            return [
                'tier' => 'TIER_A', 'icon' => '💎', 'label' => 'TIER A',
                'reason' => $isDiamondElite ? 'Diamond ELITE_81' : ($optVal >= 75 ? "Strong Opt {$optVal}%" : 'Morning SELL (<90)'),
            ];
        }
        if ($totalScore >= 90 || $tradeSeq === 1) {
            return [
                'tier' => 'TIER_C', 'icon' => '⚠️', 'label' => 'TIER C',
                'reason' => $totalScore >= 90 ? "Climax score {$totalScore}" : '1st opening trade',
            ];
        }
        return [
            'tier' => 'TIER_B', 'icon' => '🎯', 'label' => 'TIER B',
            'reason' => $isMorning1230 ? 'Standard morning' : 'Afternoon setup',
        ];
    }

    /**
     * Persist pre-computed 5m Future Flow Candle metadata for instant zero-compute backtesting.
     */
    public function persistFutureFlowCandles(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'trade_date' => 'required|date',
            'expiry'     => 'required|string|max:20',
            'candles'    => 'required|array|min:1',
        ]);

        $tradeDate = $validated['trade_date'];
        $expiry = $validated['expiry'];
        $now = now();

        $rows = [];
        foreach ($validated['candles'] as $c) {
            $timeStr = (string) ($c['timeStr'] ?? $c['candle_time'] ?? '');
            if ($timeStr === '') continue;

            $rows[] = [
                'trade_date'       => $tradeDate,
                'expiry'           => $expiry,
                'candle_time'      => substr($timeStr, 0, 8),
                'candle_ts'        => (int) ($c['time'] ?? $c['candle_ts'] ?? 0),
                'open'             => round((float) ($c['open'] ?? 0), 2),
                'high'             => round((float) ($c['high'] ?? 0), 2),
                'low'              => round((float) ($c['low'] ?? 0), 2),
                'close'            => round((float) ($c['close'] ?? 0), 2),
                'is_price_up'      => (bool) ($c['isPriceUp'] ?? true),
                'price_span'       => round((float) ($c['span'] ?? 0), 2),
                'body_size'        => round((float) ($c['bodySize'] ?? 0), 2),
                'upper_wick'       => round((float) ($c['upperWick'] ?? 0), 2),
                'lower_wick'       => round((float) ($c['lowerWick'] ?? 0), 2),
                'buy_qty'          => (int) ($c['buyQty'] ?? 0),
                'sell_qty'         => (int) ($c['sellQty'] ?? 0),
                'buy_trades'       => (int) ($c['buyTrades'] ?? 0),
                'sell_trades'      => (int) ($c['sellTrades'] ?? 0),
                'avg_clip_qty'     => (int) ($c['avgClipQty'] ?? 0),
                'total_qty'        => (int) ($c['totalQty'] ?? 0),
                'net_delta'        => (int) ($c['netDelta'] ?? 0),
                'running_cvd'      => (int) ($c['runningCvd'] ?? 0),
                'buy_sell_ratio'   => round((float) ($c['ratio'] ?? 1.0), 2),
                'vol_rank'         => isset($c['volRank']) && $c['volRank'] !== null ? (int) $c['volRank'] : null,
                'pos_delta_rank'   => isset($c['posDeltaRank']) && $c['posDeltaRank'] !== null ? (int) $c['posDeltaRank'] : null,
                'neg_delta_rank'   => isset($c['negDeltaRank']) && $c['negDeltaRank'] !== null ? (int) $c['negDeltaRank'] : null,
                'is_high_vol'      => (bool) ($c['isHighVol'] ?? false),
                'ask_block_qty'    => (int) ($c['askBlockQty'] ?? 0),
                'ask_block_price'  => round((float) ($c['askBlockPrice'] ?? 0), 2),
                'bid_block_qty'    => (int) ($c['bidBlockQty'] ?? 0),
                'bid_block_price'  => round((float) ($c['bidBlockPrice'] ?? 0), 2),
                'iceberg_buy'      => (int) ($c['icebergBuy'] ?? 0),
                'iceberg_sell'     => (int) ($c['icebergSell'] ?? 0),
                'spoof_count'      => (int) ($c['spoofCount'] ?? 0),
                'slicing_count'    => (int) ($c['slicingCount'] ?? 0),
                'is_stealth_slicing' => (bool) ($c['isStealthSlicing'] ?? false),
                'activity_width_mult' => round((float) ($c['activityWidthMult'] ?? 1.0), 2),
                'atm_strike'       => isset($c['atmStrike']) ? (int) $c['atmStrike'] : null,
                'pcr'              => isset($c['pcr']) && $c['pcr'] !== null ? round((float) $c['pcr'], 3) : null,
                'oi_diff_pct'      => isset($c['diffPct']) && $c['diffPct'] !== null ? round((float) $c['diffPct'], 2) : null,
                'oi_bias'          => (string) ($c['oiBias'] ?? 'NEUTRAL'),
                'opt_up_wt'        => isset($c['optUpWt']) && $c['optUpWt'] !== null ? round((float) $c['optUpWt'], 2) : null,
                'opt_down_wt'      => isset($c['optDownWt']) && $c['optDownWt'] !== null ? round((float) $c['optDownWt'], 2) : null,
                'opt_verdict'      => isset($c['optVerdict']) ? substr((string) $c['optVerdict'], 0, 80) : null,
                'stk_up_wt'        => isset($c['stkUpWt']) && $c['stkUpWt'] !== null ? round((float) $c['stkUpWt'], 2) : null,
                'stk_down_wt'      => isset($c['stkDownWt']) && $c['stkDownWt'] !== null ? round((float) $c['stkDownWt'], 2) : null,
                'top_strikes_json' => isset($c['topStrikes']) ? json_encode($c['topStrikes']) : null,
                'top_vol_zones_json' => isset($c['topVolZones']) ? json_encode($c['topVolZones']) : null,
                'situation'        => (string) ($c['situation'] ?? 'CLEAN_BULL'),
                'top_wick_cause'   => (string) ($c['topWickCause'] ?? 'THIN_DRIFT'),
                'bot_wick_cause'   => (string) ($c['botWickCause'] ?? 'THIN_DRIFT'),
                'body_story'       => isset($c['bodyStory']) ? substr((string) $c['bodyStory'], 0, 64) : null,
                'tier'             => (string) ($c['tier'] ?? 'STANDARD'),
                'confluence_score' => (int) ($c['confluenceScore'] ?? 0),
                'raw_meta_json'    => isset($c['rawMeta']) ? json_encode($c['rawMeta']) : null,
                'created_at'       => $now,
                'updated_at'       => $now,
            ];
        }

        if (!empty($rows)) {
            \App\Models\Future5mFlowCandle::upsert(
                $rows,
                ['trade_date', 'expiry', 'candle_time'],
                [
                    'candle_ts', 'open', 'high', 'low', 'close', 'is_price_up',
                    'price_span', 'body_size', 'upper_wick', 'lower_wick',
                    'buy_qty', 'sell_qty', 'buy_trades', 'sell_trades', 'avg_clip_qty',
                    'total_qty', 'net_delta', 'running_cvd',
                    'buy_sell_ratio', 'vol_rank', 'pos_delta_rank', 'neg_delta_rank', 'is_high_vol',
                    'ask_block_qty', 'ask_block_price', 'bid_block_qty', 'bid_block_price',
                    'iceberg_buy', 'iceberg_sell', 'spoof_count', 'slicing_count', 'is_stealth_slicing', 'activity_width_mult',
                    'atm_strike', 'pcr', 'oi_diff_pct', 'oi_bias',
                    'opt_up_wt', 'opt_down_wt', 'opt_verdict', 'stk_up_wt', 'stk_down_wt', 'top_strikes_json', 'top_vol_zones_json',
                    'situation', 'top_wick_cause', 'bot_wick_cause', 'body_story',
                    'tier', 'confluence_score', 'raw_meta_json', 'updated_at',
                ]
            );
        }

        return response()->json([
            'success' => true,
            'saved'   => count($rows),
        ]);
    }

    /**
     * Fetch pre-computed 5m Future Flow Candles from DB for instant zero-compute loading & backtesting.
     */
    public function getStoredFutureFlowCandles(Request $request): JsonResponse
    {
        $tradeDate = $request->query('date');
        $expiry = $request->query('expiry');

        $q = \App\Models\Future5mFlowCandle::query();
        if ($tradeDate) $q->where('trade_date', $tradeDate);
        if ($expiry) $q->where('expiry', $expiry);

        $rows = $q->orderBy('trade_date')->orderBy('candle_ts')->get();

        return response()->json([
            'success' => true,
            'count'   => $rows->count(),
            'candles' => $rows,
        ]);
    }

    /**
     * Evaluate the standalone Daily OAI V2 Alarm Signal for the current date/expiry/time.
     * Kept completely isolated from existing Monitor V2 alarm/confluence pipelines.
     */
    public function getOaiV2Signal(Request $request): JsonResponse
    {
        $nowKolkata = Carbon::now('Asia/Kolkata');
        $todayStr = $nowKolkata->toDateString();
        $date = (string) $request->query('date', $todayStr);
        $asOfTime = $request->query('time'); // optional HH:MM or HH:MM:SS for replay

        $table = ($date === $todayStr && Schema::hasTable('option_chains'))
            ? 'option_chains'
            : 'option_chains_history';

        $expiry = (string) $request->query('expiry', '');
        if ($expiry === '') {
            $expiry = (string) DB::table($table)
                ->where('trading_symbol', 'NIFTY')
                ->where('captured_at', '>=', "{$date} 09:15:00")
                ->where('captured_at', '<=', "{$date} 15:30:00")
                ->where('expiry', '>=', $date)
                ->min('expiry');
        }

        if ($expiry === '') {
            return response()->json(['success' => false, 'tier' => 'NONE', 'reason' => 'No expiry data']);
        }

        $isNonExpiry = ($expiry !== $date);
        $dte = (int) round((strtotime($expiry) - strtotime($date)) / 86400);

        $endCap = $asOfTime ? "{$date} " . (strlen($asOfTime) === 5 ? "{$asOfTime}:59" : $asOfTime) : "{$date} 15:30:00";

        $rows = DB::table($table)
            ->where('trading_symbol', 'NIFTY')
            ->where('expiry', $expiry)
            ->where('captured_at', '>=', "{$date} 09:15:00")
            ->where('captured_at', '<=', $endCap)
            ->orderBy('captured_at')
            ->get(['strike_price', 'option_type', 'ltp', 'oi', 'underlying_spot_price', 'captured_at']);

        if ($rows->isEmpty()) {
            return response()->json(['success' => false, 'tier' => 'NONE', 'reason' => 'No option chain snapshots']);
        }

        $byTime = [];
        foreach ($rows as $r) {
            $t = substr((string) $r->captured_at, 11, 8);
            $k = (int) $r->strike_price . '_' . strtoupper((string) $r->option_type);
            $byTime[$t]['ltp'][$k] = (float) $r->ltp;
            $byTime[$t]['oi'][$k] = (float) $r->oi;
            if (!isset($byTime[$t]['spot'])) {
                $byTime[$t]['spot'] = (float) $r->underlying_spot_price;
            }
        }
        ksort($byTime);
        $times = array_keys($byTime);
        if (count($times) < 4) {
            return response()->json(['success' => true, 'tier' => 'NONE', 'reason' => 'Waiting for 4+ snapshots', 'dte' => $dte, 'is_non_expiry' => $isNonExpiry]);
        }

        $baseTime = $times[0];
        $latestTime = end($times);
        $openSpot = $byTime[$baseTime]['spot'];
        $spot = $byTime[$latestTime]['spot'];
        $baseAtm = round($openSpot / 50.0) * 50.0;
        $atm = round($spot / 50.0) * 50.0;

        $baseCeOi = 0.0;
        $basePeOi = 0.0;
        foreach ($byTime[$baseTime]['oi'] as $k => $oi) {
            [$stk, $tp] = explode('_', $k);
            if (abs((float) $stk - $baseAtm) <= 500) {
                if ($tp === 'CE') $baseCeOi += $oi;
                else $basePeOi += $oi;
            }
        }

        $curCeOi = 0.0;
        $curPeOi = 0.0;
        foreach ($byTime[$latestTime]['oi'] as $k => $oi) {
            [$stk, $tp] = explode('_', $k);
            if (abs((float) $stk - $baseAtm) <= 500) {
                if ($tp === 'CE') $curCeOi += $oi;
                else $curPeOi += $oi;
            }
        }

        $chngCe = $curCeOi - $baseCeOi;
        $chngPe = $curPeOi - $basePeOi;
        $totChng = abs($chngCe) + abs($chngPe);
        $strengthPct = $totChng > 100000 ? round((($chngPe - $chngCe) / $totChng) * 100.0, 2) : 0.0;

        $direction = 'NEUTRAL';
        if ($strengthPct >= 80.0) $direction = 'BULL';
        elseif ($strengthPct <= -80.0) $direction = 'BEAR';

        $inWindow = (($latestTime >= '09:20:00' && $latestTime < '10:00:00') || ($latestTime >= '11:30:00' && $latestTime <= '14:30:00'));

        $midpoint = $direction === 'BULL' ? ($atm + 200) : ($direction === 'BEAR' ? ($atm - 200) : $atm);
        $oppKey = (int) $midpoint . '_' . ($direction === 'BULL' ? 'PE' : 'CE');
        $oppItmLtp = $byTime[$latestTime]['ltp'][$oppKey] ?? null;

        $oppItm3BarLowBreak = false;
        if ($direction !== 'NEUTRAL' && $oppItmLtp !== null) {
            $n = count($times);
            $prev3 = [];
            for ($p = 2; $p <= 4; $p++) {
                $pt = $times[$n - $p];
                if (isset($byTime[$pt]['ltp'][$oppKey])) {
                    $prev3[] = $byTime[$pt]['ltp'][$oppKey];
                }
            }
            if (count($prev3) === 3 && $oppItmLtp < min($prev3)) {
                $oppItm3BarLowBreak = true;
            }
        }

        // Round-100 strike O=H / O=L check within +-300 of ATM
        $runHigh = $byTime[$baseTime]['ltp'];
        $runLow = $byTime[$baseTime]['ltp'];
        foreach ($times as $t) {
            foreach ($byTime[$t]['ltp'] as $k => $ltp) {
                if (!isset($runHigh[$k]) || $ltp > $runHigh[$k]) $runHigh[$k] = $ltp;
                if (!isset($runLow[$k]) || $ltp < $runLow[$k]) $runLow[$k] = $ltp;
            }
        }
        $hasRound100Pin = false;
        for ($s = (int) floor(($atm - 300) / 100) * 100; $s <= (int) ceil(($atm + 300) / 100) * 100; $s += 100) {
            foreach (['CE', 'PE'] as $tp) {
                $k = "{$s}_{$tp}";
                $o = $byTime[$baseTime]['ltp'][$k] ?? 0;
                if ($o <= 10) continue;
                $h = $runHigh[$k] ?? $o;
                $l = $runLow[$k] ?? $o;
                if ((($h - $o) / $o) <= 0.01 || (($o - $l) / $o) <= 0.01) {
                    $hasRound100Pin = true;
                    break 2;
                }
            }
        }

        // Gap check vs previous working day close
        $gapPts = 0.0;
        $prevDate = DB::table('option_chains_history')
            ->where('trading_symbol', 'NIFTY')
            ->where('captured_at', '<', "{$date} 00:00:00")
            ->orderByDesc('captured_at')
            ->value('captured_at');
        if ($prevDate) {
            $prevClose = DB::table('option_chains_history')
                ->where('trading_symbol', 'NIFTY')
                ->where('captured_at', $prevDate)
                ->value('underlying_spot_price');
            if ($prevClose) {
                $gapPts = round($openSpot - (float) $prevClose, 1);
            }
        }
        $isFlatOpen = abs($gapPts) < 50.0;

        $tier = 'NONE';
        if ($isNonExpiry && $inWindow && $direction !== 'NEUTRAL' && $oppItm3BarLowBreak) {
            $tier = ($dte <= 3) ? 'A_PLUS_100' : 'HIGH_PROB_70';
        }

        // Resolve Daily OAI V2 legs
        $basketLegs = [];
        $strat = DB::table('backtest_strategies')->where('name', 'Daily OAI V2')->first();
        if ($strat) {
            $def = json_decode((string) $strat->definition, true);
            foreach ($def['legs'] ?? [] as $idx => $leg) {
                $mon = strtoupper((string) ($leg['moneyness'] ?? 'ATM'));
                $off = (float) ($leg['strike_offset'] ?? 0);
                $adj = match ($mon) {
                    'ITM' => -50.0 - $off,
                    'OTM' => 50.0 + $off,
                    default => 0.0,
                };
                $basketLegs[] = [
                    'leg'         => $idx + 1,
                    'side'        => strtoupper((string) ($leg['side'] ?? 'SELL')),
                    'option_type' => strtoupper((string) ($leg['option_type'] ?? 'CE')),
                    'strike'      => (int) ($midpoint + $adj),
                    'lots'        => (int) ($leg['lots'] ?? 1),
                ];
            }
        }

        return response()->json([
            'success'               => true,
            'date'                  => $date,
            'expiry'                => $expiry,
            'time'                  => substr($latestTime, 0, 5),
            'is_non_expiry'         => $isNonExpiry,
            'dte'                   => $dte,
            'in_window'             => $inWindow,
            'spot'                  => round($spot, 2),
            'atm'                   => (int) $atm,
            'midpoint'              => (int) $midpoint,
            'strength_pct'          => $strengthPct,
            'direction'             => $direction,
            'opp_itm_key'           => $oppKey,
            'opp_itm_ltp'           => $oppItmLtp,
            'opp_itm_3bar_low_break'=> $oppItm3BarLowBreak,
            'gap_pts'               => $gapPts,
            'is_flat_open'          => $isFlatOpen,
            'has_round100_pin'      => $hasRound100Pin,
            'tier'                  => $tier,
            'basket_legs'           => $basketLegs,
        ]);
    }

    /**
     * Evaluate the Midpoint Cross 70/70 & Gold/Diamond Final Entry Gate:
     * - Fetches current-week expiry mid_point from daily_trend
     * - Tracks fresh mid_point crosses (1st..N) from 09:15 for Nearest-50 ATM & 1-step ITM
     * - Requires opposite leg < mid_point and entry after 09:30
     */
    public function getMidpointCrossSignal(Request $request): JsonResponse
    {
        $nowKolkata = Carbon::now('Asia/Kolkata');
        $todayStr = $nowKolkata->toDateString();
        $date = (string) $request->query('date', $todayStr);
        $asOfTime = $request->query('time');
        $maxCrosses = max(1, min(5, (int) $request->query('max_crosses', 3)));
        $checkItm1 = filter_var($request->query('check_itm1', '1'), FILTER_VALIDATE_BOOLEAN);

        $mpRow = DB::table('daily_trend')
            ->where('symbol_name', 'NIFTY')
            ->where('trading_date', $date)
            ->where('expiry_date', '>=', $date)
            ->orderBy('expiry_date')
            ->first(['expiry_date', 'mid_point']);

        if (!$mpRow || (float) $mpRow->mid_point <= 0) {
            return response()->json([
                'success' => false,
                'reason'  => "No daily_trend mid_point found for {$date}",
            ]);
        }

        $expiry = (string) $mpRow->expiry_date;
        $midPoint = (float) $mpRow->mid_point;

        $table = ($date === $todayStr && Schema::hasTable('option_chains'))
            ? 'option_chains'
            : 'option_chains_history';

        $endCap = $asOfTime
            ? "{$date} " . (strlen((string) $asOfTime) === 5 ? "{$asOfTime}:59" : (string) $asOfTime)
            : "{$date} 15:30:00";

        $rows = DB::table($table)
            ->where('trading_symbol', 'NIFTY')
            ->where('expiry', $expiry)
            ->where('captured_at', '>=', "{$date} 09:15:00")
            ->where('captured_at', '<=', $endCap)
            ->orderBy('captured_at')
            ->get(['strike_price', 'option_type', 'ltp', 'underlying_spot_price', 'captured_at']);

        if ($rows->isEmpty()) {
            return response()->json([
                'success'   => false,
                'mid_point' => $midPoint,
                'expiry'    => $expiry,
                'reason'    => 'No option chain snapshots available',
            ]);
        }

        $byTime = [];
        foreach ($rows as $r) {
            $t = substr((string) $r->captured_at, 11, 8);
            $k = (int) $r->strike_price . '_' . strtoupper((string) $r->option_type);
            $byTime[$t]['ltp'][$k] = (float) $r->ltp;
            if (!isset($byTime[$t]['spot'])) {
                $byTime[$t]['spot'] = (float) $r->underlying_spot_price;
            }
        }
        ksort($byTime);
        $times = array_keys($byTime);
        $latestTime = end($times);

        $crossCount = [];
        $prevAbove = [];
        foreach ($byTime[$times[0]]['ltp'] as $k => $ltp) {
            $prevAbove[$k] = ($ltp >= $midPoint);
            $crossCount[$k] = 0;
        }

        $freshAtLatest = [];
        foreach ($times as $idx => $t) {
            if ($idx === 0) continue;
            $isLast = ($t === $latestTime);
            foreach ($byTime[$t]['ltp'] as $k => $ltp) {
                $wasAbove = $prevAbove[$k] ?? false;
                $isAbove = ($ltp >= $midPoint);
                if (!$wasAbove && $isAbove) {
                    $crossCount[$k] = ($crossCount[$k] ?? 0) + 1;
                    if ($isLast) {
                        $freshAtLatest[$k] = $crossCount[$k];
                    }
                }
                $prevAbove[$k] = $isAbove;
            }
        }

        $spot = (float) ($byTime[$latestTime]['spot'] ?? 0);
        $atm = (int) (round($spot / 50.0) * 50.0);
        $after0930 = ($latestTime > '09:30:00');

        $evalDir = function (bool $isBull) use ($atm, $byTime, $latestTime, $midPoint, $freshAtLatest, $crossCount, $maxCrosses, $checkItm1, $after0930): array {
            $opt = $isBull ? 'CE' : 'PE';
            $opp = $isBull ? 'PE' : 'CE';
            $itmStrike = $isBull ? ($atm - 50) : ($atm + 50);

            $atmKey = "{$atm}_{$opt}";
            $atmOppKey = "{$atm}_{$opp}";
            $itmKey = "{$itmStrike}_{$opt}";
            $itmOppKey = "{$itmStrike}_{$opp}";

            $atmLtp = $byTime[$latestTime]['ltp'][$atmKey] ?? null;
            $atmOppLtp = $byTime[$latestTime]['ltp'][$atmOppKey] ?? null;
            $itmLtp = $byTime[$latestTime]['ltp'][$itmKey] ?? null;
            $itmOppLtp = $byTime[$latestTime]['ltp'][$itmOppKey] ?? null;

            $atmCrossNum = $freshAtLatest[$atmKey] ?? 0;
            $itmCrossNum = $freshAtLatest[$itmKey] ?? 0;

            $atmOk = $after0930 && $atmCrossNum >= 1 && $atmCrossNum <= $maxCrosses && $atmOppLtp !== null && $atmOppLtp < $midPoint;
            $itmOk = $checkItm1 && $after0930 && $itmCrossNum >= 1 && $itmCrossNum <= $maxCrosses && $itmOppLtp !== null && $itmOppLtp < $midPoint;

            $passed = ($atmOk || $itmOk);
            $triggerStrike = $atmOk ? $atm : ($itmOk ? $itmStrike : $atm);
            $triggerCrossNo = $atmOk ? $atmCrossNum : ($itmOk ? $itmCrossNum : ($crossCount[$atmKey] ?? 0));
            $triggerOppLtp = $atmOk ? $atmOppLtp : ($itmOk ? $itmOppLtp : $atmOppLtp);

            $reason = $passed
                ? "{$triggerStrike} {$opt} Crossed Midpoint ₹{$midPoint} (Cross #{$triggerCrossNo}) while {$opp} ₹{$triggerOppLtp} < Midpoint"
                : (!$after0930
                    ? "Waiting for > 09:30 IST"
                    : "No fresh 1–{$maxCrosses} cross with {$opp} < ₹{$midPoint} (ATM {$opt}=" . ($atmLtp ?? '—') . ", {$opp}=" . ($atmOppLtp ?? '—') . ")");

            return [
                'passed'          => $passed,
                'buy_strike'      => $atm,
                'buy_opt'         => $opt,
                'buy_ltp'         => $atmLtp,
                'opp_ltp'         => $atmOppLtp,
                'trigger_strike'  => $triggerStrike,
                'cross_number'    => $triggerCrossNo,
                'total_crosses'   => $crossCount[$atmKey] ?? 0,
                'itm1_strike'     => $itmStrike,
                'itm1_ltp'        => $itmLtp,
                'itm1_crosses'    => $crossCount[$itmKey] ?? 0,
                'reason'          => $reason,
            ];
        };

        return response()->json([
            'success'    => true,
            'date'       => $date,
            'expiry'     => $expiry,
            'time'       => substr($latestTime, 0, 5),
            'after_0930' => $after0930,
            'spot'       => round($spot, 2),
            'atm'        => $atm,
            'mid_point'  => round($midPoint, 2),
            'bull'       => $evalDir(true),
            'bear'       => $evalDir(false),
        ]);
    }

    /**
     * Developing Volume Profile Shape (D, P, b, Double Distribution, Thin Trend)
     * with stored 5m snapshots for instant backward/forward replay.
     */
    public function getVpShapeSignal(Request $request): JsonResponse
    {
        $date = $request->input('date', Carbon::today('Asia/Kolkata')->toDateString());
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $upToTime = $request->input('up_to_time');
        $force = $request->boolean('force', false);

        $service = app(\App\Services\OrderFlow\VolumeProfileShapeService::class);

        return response()->json($service->getTimelineForDate($symbol, $date, $upToTime, $force));
    }

    /**
     * Per-5m-candle 1-minute Peak Volume Anchor (e.g. 10:07 @ 25,640) +
     * Minimalist Micro-Dots (3/3 Triple Agree, Absorption, Exhaustion) for Chart 1.
     */
    public function getCandleMicroAnchors(Request $request): JsonResponse
    {
        $date = $request->input('date', Carbon::today('Asia/Kolkata')->toDateString());
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));

        $candles = \App\Services\FuturesCandleService::loadCandlesForDate($symbol, $date, 5);
        if (empty($candles)) {
            return response()->json(['success' => false, 'anchors' => []]);
        }

        $ticks = \App\Models\OrderFlowTradedVolume::where('trade_date', $date)
            ->where('symbol', $symbol)
            ->where('quantity', '<=', 3000)
            ->orderBy('trade_time')
            ->get(['trade_time', 'side', 'price', 'quantity']);

        // Bucket ticks by 5m -> 1m -> 5-pt price, and 5m -> footprint
        $by5m1mPrice = [];
        $fpBy5m = [];
        $deltaBy5m = [];
        $volBy5m = [];

        foreach ($ticks as $t) {
            $tt = substr((string) $t->trade_time, 0, 5);
            $parts = explode(':', $tt);
            if (count($parts) < 2) {
                continue;
            }
            $mins = ((int) $parts[0] * 60) + (int) $parts[1];
            $bMins = (int) (floor($mins / 5) * 5);
            $bStr = sprintf('%02d:%02d', intdiv($bMins, 60), $bMins % 60);
            $pBin = (int) (round(((float) $t->price) / 5) * 5);
            $qty = (int) $t->quantity;
            $isAsk = strtoupper((string) $t->side) === 'ASK';

            if (! isset($by5m1mPrice[$bStr][$tt][$pBin])) {
                $by5m1mPrice[$bStr][$tt][$pBin] = ['ask' => 0, 'bid' => 0, 'tot' => 0];
            }
            $by5m1mPrice[$bStr][$tt][$pBin][$isAsk ? 'ask' : 'bid'] += $qty;
            $by5m1mPrice[$bStr][$tt][$pBin]['tot'] += $qty;

            if (! isset($fpBy5m[$bStr][$pBin])) {
                $fpBy5m[$bStr][$pBin] = ['ask' => 0, 'bid' => 0];
            }
            $fpBy5m[$bStr][$pBin][$isAsk ? 'ask' : 'bid'] += $qty;

            $deltaBy5m[$bStr] = ($deltaBy5m[$bStr] ?? 0) + ($isAsk ? $qty : -$qty);
            $volBy5m[$bStr] = ($volBy5m[$bStr] ?? 0) + $qty;
        }

        $avg5mVol = ! empty($volBy5m) ? (array_sum($volBy5m) / count($volBy5m)) : 1000;
        $anchors = [];

        foreach ($candles as $idx => $bar) {
            $bt = $bar['time_str'];
            $open = (float) $bar['open'];
            $high = (float) $bar['high'];
            $low = (float) $bar['low'];
            $close = (float) $bar['close'];
            $nextBar = $candles[$idx + 1] ?? null;
            $prevBar = $idx > 0 ? $candles[$idx - 1] : null;

            // 1. Find biggest 1-minute + price inside this 5m candle
            $peakMin = null;
            $peakPrice = null;
            $peakQty = 0;
            $peakAsk = 0;
            $peakBid = 0;
            if (! empty($by5m1mPrice[$bt])) {
                foreach ($by5m1mPrice[$bt] as $mStr => $priceMap) {
                    foreach ($priceMap as $p => $stats) {
                        if ($stats['tot'] > $peakQty) {
                            $peakQty = $stats['tot'];
                            $peakMin = $mStr;
                            $peakPrice = (float) $p;
                            $peakAsk = $stats['ask'];
                            $peakBid = $stats['bid'];
                        }
                    }
                }
            }

            $peakSide = $peakAsk >= $peakBid ? 'BUY' : 'SELL';
            $peakBroken = false;
            if ($peakPrice !== null && $nextBar) {
                $peakBroken = ($peakSide === 'BUY')
                    ? ((float) $nextBar['close'] < $peakPrice)
                    : ((float) $nextBar['close'] > $peakPrice);
            }

            // 2. Absorption (heavy 30-DOM volume stalled at extreme)
            $barTickVol = $volBy5m[$bt] ?? 0;
            $upperWick = $high - max($open, $close);
            $lowerWick = min($open, $close) - $low;
            $absorption = null;
            if ($barTickVol >= $avg5mVol * 1.15) {
                if ($upperWick >= 5 && ($deltaBy5m[$bt] ?? 0) > 0 && $close <= $open) {
                    $absorption = 'TOP';
                } elseif ($lowerWick >= 5 && ($deltaBy5m[$bt] ?? 0) < 0 && $close >= $open) {
                    $absorption = 'BOT';
                }
            }

            // 3. Exhaustion (equal/higher high or lower low with shrinking volume < 65% of prior bar)
            $exhaustion = null;
            if ($prevBar) {
                $prevVol = $volBy5m[$prevBar['time_str']] ?? 0;
                if ($prevVol >= $avg5mVol * 0.7 && $barTickVol > 0 && $barTickVol < $prevVol * 0.65) {
                    if ($high >= (float) $prevBar['high'] - 3 && $close > $open) {
                        $exhaustion = 'TOP';
                    } elseif ($low <= (float) $prevBar['low'] + 3 && $close < $open) {
                        $exhaustion = 'BOT';
                    }
                }
            }

            // 4. Stacked diagonal imbalances (>=3 levels) + 3/3 Triple Agree
            $tripleAgree = null;
            $maxBullStack = 0;
            $maxBearStack = 0;
            $fp = $fpBy5m[$bt] ?? [];
            if (count($fp) >= 4) {
                ksort($fp);
                $prices = array_keys($fp);
                $bullStack = 0;
                $bearStack = 0;
                for ($k = 1; $k < count($prices); $k++) {
                    $pL = $prices[$k - 1];
                    $pH = $prices[$k];
                    if (($pH - $pL) > 10) {
                        $bullStack = 0;
                        $bearStack = 0;
                        continue;
                    }
                    $askAbove = $fp[$pH]['ask'];
                    $bidBelow = $fp[$pL]['bid'];
                    if ($askAbove >= 100 && $askAbove >= max(50, $bidBelow * 2.5)) {
                        $bullStack++;
                        $maxBullStack = max($maxBullStack, $bullStack);
                    } else {
                        $bullStack = 0;
                    }
                    if ($bidBelow >= 100 && $bidBelow >= max(50, $askAbove * 2.5)) {
                        $bearStack++;
                        $maxBearStack = max($maxBearStack, $bearStack);
                    } else {
                        $bearStack = 0;
                    }
                }

                if ($prevBar) {
                    $prevD = $deltaBy5m[$prevBar['time_str']] ?? 0;
                    $curD = $deltaBy5m[$bt] ?? 0;
                    $pRange = max(1.0, (float) $prevBar['high'] - (float) $prevBar['low']);
                    $bullAbsPrev = ($prevD <= -1000 && ((float) $prevBar['close'] - (float) $prevBar['low']) >= $pRange * 0.35);
                    $bearAbsPrev = ($prevD >= 1000 && ((float) $prevBar['high'] - (float) $prevBar['close']) >= $pRange * 0.35);

                    if ($bullAbsPrev && $maxBullStack >= 3 && $curD > 0 && $close > $open) {
                        $tripleAgree = 'BULL';
                    } elseif ($bearAbsPrev && $maxBearStack >= 3 && $curD < 0 && $close < $open) {
                        $tripleAgree = 'BEAR';
                    }
                }
            }

            $stackedImb = ($maxBullStack >= 3 && $maxBullStack >= $maxBearStack)
                ? 'BULL'
                : ($maxBearStack >= 3 ? 'BEAR' : null);
            $stackedImbCnt = max($maxBullStack, $maxBearStack);

            $anchors[$bt] = [
                'bar_time'        => $bt,
                'timestamp'       => $bar['timestamp'] ?? null,
                'high'            => $high,
                'low'             => $low,
                'close'           => $close,
                'peak_min'        => $peakMin,
                'peak_price'      => $peakPrice,
                'peak_side'       => $peakSide,
                'peak_qty'        => $peakQty,
                'peak_broken'     => $peakBroken,
                'net_delta'       => $deltaBy5m[$bt] ?? 0,
                'absorption'      => $absorption,
                'exhaustion'      => $exhaustion,
                'triple_agree'    => $tripleAgree,
                'max_bull_stack'  => $maxBullStack,
                'max_bear_stack'  => $maxBearStack,
                'stacked_imb'     => $stackedImb,
                'stacked_imb_cnt' => $stackedImbCnt,
            ];
        }

        return response()->json([
            'success' => true,
            'date'    => $date,
            'symbol'  => $symbol,
            'anchors' => $anchors,
        ]);
    }

    /**
     * Per-bar Footprint (Bid x Ask volume ladder, POC, Delta, Diagonal Imbalances)
     * aggregated from OrderFlowTradedVolume ticks for the requested timeframe and price step.
     */
    public function getFootprintData(Request $request): JsonResponse
    {
        $date = $request->input('date', Carbon::today('Asia/Kolkata')->toDateString());
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $tfRaw = strtolower((string) $request->input('tf', '5m'));
        $tfMin = (int) preg_replace('/[^0-9]/', '', $tfRaw);
        if (! in_array($tfMin, [1, 3, 5, 15, 30, 60], true)) {
            $tfMin = 5;
        }
        $step = (float) $request->input('step', 5);
        if ($step <= 0 || $step > 50) {
            $step = 5.0;
        }
        $maxQty = max(100, (int) $request->input('max_qty', 3000));

        $ticks = \App\Models\OrderFlowTradedVolume::where('trade_date', $date)
            ->where('symbol', $symbol)
            ->where('quantity', '<=', $maxQty)
            ->orderBy('trade_time')
            ->get(['trade_time', 'side', 'price', 'quantity']);

        $rawBars = [];
        $openMins = 9 * 60 + 15; // 09:15 IST market open

        foreach ($ticks as $t) {
            $tt = substr((string) $t->trade_time, 0, 5);
            $parts = explode(':', $tt);
            if (count($parts) < 2) {
                continue;
            }
            $mins = ((int) $parts[0] * 60) + (int) $parts[1];
            if ($mins >= $openMins && $tfMin > 1) {
                $bMins = $openMins + (int) (floor(($mins - $openMins) / $tfMin) * $tfMin);
            } else {
                $bMins = (int) (floor($mins / $tfMin) * $tfMin);
            }
            $bStr = sprintf('%02d:%02d', intdiv($bMins, 60), $bMins % 60);

            $pVal = round(((float) $t->price) / $step) * $step;
            $pKey = number_format($pVal, ($step == floor($step)) ? 0 : 1, '.', '');
            $qty = (int) $t->quantity;
            $isAsk = strtoupper((string) $t->side) === 'ASK';

            if (! isset($rawBars[$bStr][$pKey])) {
                $rawBars[$bStr][$pKey] = ['p' => $pVal, 'b' => 0, 'a' => 0];
            }
            if ($isAsk) {
                $rawBars[$bStr][$pKey]['a'] += $qty;
            } else {
                $rawBars[$bStr][$pKey]['b'] += $qty;
            }
        }

        $bars = [];
        foreach ($rawBars as $bStr => $levelsMap) {
            // Sort levels ascending by price so diagonal comparison is clean
            usort($levelsMap, fn ($x, $y) => $x['p'] <=> $y['p']);

            $totalAsk = 0;
            $totalBid = 0;
            $maxVol = 0;
            $poc = null;
            $maxStepGap = $step * 1.5;

            $count = count($levelsMap);
            $levels = [];
            for ($i = 0; $i < $count; $i++) {
                $lvl = $levelsMap[$i];
                $a = $lvl['a'];
                $b = $lvl['b'];
                $tot = $a + $b;
                $totalAsk += $a;
                $totalBid += $b;

                if ($tot > $maxVol) {
                    $maxVol = $tot;
                    $poc = $lvl['p'];
                }

                // Diagonal imbalance: Ask(P) vs Bid(P - step) and Bid(P) vs Ask(P + step)
                $imbBuy = false;
                if ($i > 0 && ($lvl['p'] - $levelsMap[$i - 1]['p']) <= $maxStepGap) {
                    $bidBelow = $levelsMap[$i - 1]['b'];
                    if ($a >= 100 && $a >= max(50, $bidBelow * 2.5)) {
                        $imbBuy = true;
                    }
                }
                $imbSell = false;
                if ($i + 1 < $count && ($levelsMap[$i + 1]['p'] - $lvl['p']) <= $maxStepGap) {
                    $askAbove = $levelsMap[$i + 1]['a'];
                    if ($b >= 100 && $b >= max(50, $askAbove * 2.5)) {
                        $imbSell = true;
                    }
                }

                $levels[] = [
                    'p'  => $lvl['p'],
                    'b'  => $b,
                    'a'  => $a,
                    'd'  => $a - $b,
                    'ib' => $imbBuy,
                    'is' => $imbSell,
                ];
            }

            $bars[$bStr] = [
                'poc'       => $poc,
                'max_vol'   => $maxVol,
                'total_ask' => $totalAsk,
                'total_bid' => $totalBid,
                'delta'     => $totalAsk - $totalBid,
                'levels'    => $levels,
            ];
        }

        return response()->json([
            'success' => true,
            'date'    => $date,
            'symbol'  => $symbol,
            'tf_min'  => $tfMin,
            'step'    => $step,
            'bars'    => $bars,
        ]);
    }

    /**
     * Combined Heat Map Data for Chart 1 Background Overlay:
     * - Option A (dom): Resting 30-Depth Bid/Ask Liquidity Walls from OrderFlowDomSnapshot1m
     * - Option B (vol): Traded Volume & Net Delta intensity from OrderFlowTradedVolume
     */
    public function getHeatMapData(Request $request): JsonResponse
    {
        $date = $request->input('date', Carbon::today('Asia/Kolkata')->toDateString());
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $tfRaw = strtolower((string) $request->input('tf', '5m'));
        $tfMin = (int) preg_replace('/[^0-9]/', '', $tfRaw);
        if (! in_array($tfMin, [1, 3, 5, 15, 30, 60], true)) {
            $tfMin = 5;
        }
        $step = (float) $request->input('step', 5);
        if ($step <= 0 || $step > 50) {
            $step = 5.0;
        }
        $openMins = 9 * 60 + 15;

        $bucketTime = function (string $timeStr) use ($tfMin, $openMins): ?string {
            $tt = substr($timeStr, 0, 5);
            $parts = explode(':', $tt);
            if (count($parts) < 2) {
                return null;
            }
            $mins = ((int) $parts[0] * 60) + (int) $parts[1];
            if ($mins >= $openMins && $tfMin > 1) {
                $bMins = $openMins + (int) (floor(($mins - $openMins) / $tfMin) * $tfMin);
            } else {
                $bMins = (int) (floor($mins / $tfMin) * $tfMin);
            }
            return sprintf('%02d:%02d', intdiv($bMins, 60), $bMins % 60);
        };

        // Option A: DOM Liquidity Walls (OrderFlowDomSnapshot1m)
        $domSnaps = \App\Models\OrderFlowDomSnapshot1m::where('symbol', $symbol)
            ->where('trade_date', $date)
            ->orderBy('minute_time')
            ->get(['minute_time', 'obi_ratio', 'top_bid_walls_json', 'top_ask_walls_json', 'iceberg_count', 'spoof_count']);

        $domRaw = [];
        $domBarMeta = [];
        foreach ($domSnaps as $snap) {
            $bStr = $bucketTime((string) $snap->minute_time);
            if (! $bStr) {
                continue;
            }
            if (! isset($domBarMeta[$bStr])) {
                $domBarMeta[$bStr] = ['obi_sum' => 0.0, 'n' => 0, 'ice' => 0, 'spoof' => 0];
            }
            $domBarMeta[$bStr]['obi_sum'] += (float) ($snap->obi_ratio ?? 1.0);
            $domBarMeta[$bStr]['n']++;
            $domBarMeta[$bStr]['ice'] += (int) ($snap->iceberg_count ?? 0);
            $domBarMeta[$bStr]['spoof'] += (int) ($snap->spoof_count ?? 0);

            $ingestWalls = function ($walls, string $side) use (&$domRaw, $bStr, $step) {
                if (! is_array($walls)) {
                    return;
                }
                foreach ($walls as $w) {
                    if (! is_array($w)) {
                        continue;
                    }
                    $price = (float) ($w['price'] ?? $w['p'] ?? 0);
                    $qty = (int) ($w['qty'] ?? $w['quantity'] ?? $w['q'] ?? $w['volume'] ?? $w['vol'] ?? 0);
                    if ($price <= 0 || $qty <= 0) {
                        continue;
                    }
                    $pVal = round($price / $step) * $step;
                    $pKey = number_format($pVal, ($step == floor($step)) ? 0 : 1, '.', '');
                    if (! isset($domRaw[$bStr][$pKey])) {
                        $domRaw[$bStr][$pKey] = ['p' => $pVal, 'bw' => 0, 'aw' => 0];
                    }
                    if ($side === 'BID') {
                        $domRaw[$bStr][$pKey]['bw'] = max($domRaw[$bStr][$pKey]['bw'], $qty);
                    } else {
                        $domRaw[$bStr][$pKey]['aw'] = max($domRaw[$bStr][$pKey]['aw'], $qty);
                    }
                }
            };

            $ingestWalls($snap->top_bid_walls_json, 'BID');
            $ingestWalls($snap->top_ask_walls_json, 'ASK');
        }

        $domBars = [];
        $globalMaxWall = 1;
        $wallSamples = [];
        foreach ($domRaw as $bStr => $levelsMap) {
            $levels = array_values($levelsMap);
            $barMaxWall = 0;
            foreach ($levels as $lv) {
                $m = max($lv['bw'], $lv['aw']);
                if ($m > 0) {
                    $wallSamples[] = $m;
                }
                if ($m > $barMaxWall) {
                    $barMaxWall = $m;
                }
                if ($m > $globalMaxWall) {
                    $globalMaxWall = $m;
                }
            }
            $meta = $domBarMeta[$bStr] ?? ['obi_sum' => 1.0, 'n' => 1, 'ice' => 0, 'spoof' => 0];
            $domBars[$bStr] = [
                'max_wall' => $barMaxWall,
                'obi'      => round($meta['obi_sum'] / max(1, $meta['n']), 2),
                'ice'      => $meta['ice'],
                'spoof'    => $meta['spoof'],
                'levels'   => $levels,
            ];
        }
        $p95Wall = $globalMaxWall;
        if (count($wallSamples) >= 5) {
            sort($wallSamples);
            $p95Wall = max(1, $wallSamples[(int) floor(count($wallSamples) * 0.95)]);
        }

        // Option B: Traded Volume / Delta Heatmap (OrderFlowTradedVolume)
        $ticks = \App\Models\OrderFlowTradedVolume::where('trade_date', $date)
            ->where('symbol', $symbol)
            ->where('quantity', '<=', 3000)
            ->orderBy('trade_time')
            ->get(['trade_time', 'side', 'price', 'quantity']);

        $volRaw = [];
        foreach ($ticks as $t) {
            $bStr = $bucketTime((string) $t->trade_time);
            if (! $bStr) {
                continue;
            }
            $pVal = round(((float) $t->price) / $step) * $step;
            $pKey = number_format($pVal, ($step == floor($step)) ? 0 : 1, '.', '');
            $qty = (int) $t->quantity;
            $isAsk = strtoupper((string) $t->side) === 'ASK';

            if (! isset($volRaw[$bStr][$pKey])) {
                $volRaw[$bStr][$pKey] = ['p' => $pVal, 'tot' => 0, 'd' => 0];
            }
            $volRaw[$bStr][$pKey]['tot'] += $qty;
            $volRaw[$bStr][$pKey]['d'] += ($isAsk ? $qty : -$qty);
        }

        $volBars = [];
        $globalMaxVol = 1;
        $globalMaxAbsDelta = 1;
        $volSamples = [];
        $deltaSamples = [];
        foreach ($volRaw as $bStr => $levelsMap) {
            $levels = array_values($levelsMap);
            $barDelta = 0;
            foreach ($levels as $lv) {
                $barDelta += $lv['d'];
                if ($lv['tot'] > 0) {
                    $volSamples[] = $lv['tot'];
                }
                if ($lv['tot'] > $globalMaxVol) {
                    $globalMaxVol = $lv['tot'];
                }
                $absD = abs($lv['d']);
                if ($absD > 0) {
                    $deltaSamples[] = $absD;
                }
                if ($absD > $globalMaxAbsDelta) {
                    $globalMaxAbsDelta = $absD;
                }
            }
            $volBars[$bStr] = [
                'delta'  => $barDelta,
                'levels' => $levels,
            ];
        }
        $p95Vol = $globalMaxVol;
        if (count($volSamples) >= 5) {
            sort($volSamples);
            $p95Vol = max(1, $volSamples[(int) floor(count($volSamples) * 0.95)]);
        }
        $p95AbsDelta = $globalMaxAbsDelta;
        if (count($deltaSamples) >= 5) {
            sort($deltaSamples);
            $p95AbsDelta = max(1, $deltaSamples[(int) floor(count($deltaSamples) * 0.95)]);
        }

        return response()->json([
            'success'              => true,
            'date'                 => $date,
            'symbol'               => $symbol,
            'tf_min'               => $tfMin,
            'step'                 => $step,
            'global_max_wall'      => $globalMaxWall,
            'global_max_vol'       => $globalMaxVol,
            'global_max_abs_delta' => $globalMaxAbsDelta,
            'p95_wall'             => $p95Wall,
            'p95_vol'              => $p95Vol,
            'p95_abs_delta'        => $p95AbsDelta,
            'dom_bars'             => $domBars,
            'vol_bars'             => $volBars,
        ]);
    }

    /**
     * Monthly Expiry Cycle (Top 10) & Weekly Expiry Cycle (Top 5) Futures Volume Tracker.
     * Supports both:
     * - Accumulated 5-pt price-level volume across the cycle
     * - Single 1-minute burst/cluster prints across the cycle
     * Historical days (< $date) are cached so live intraday refreshes only scan today's ticks.
     */
    public function getCycleTopVolumes(Request $request): JsonResponse
    {
        $date = $request->input('date', Carbon::today('Asia/Kolkata')->toDateString());
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $step = (float) $request->input('step', 5);
        if ($step <= 0 || $step > 50) {
            $step = 5.0;
        }

        // 1. Resolve Weekly & Monthly Expiry Cycle Boundaries
        $allExpiries = [];
        if (Schema::hasTable('nse_expiries')) {
            $allExpiries = DB::table('nse_expiries')
                ->where('trading_symbol', $symbol)
                ->where('instrument_type', 'OPT')
                ->orderBy('expiry_date')
                ->pluck('expiry_date')
                ->toArray();
        }
        if (empty($allExpiries) && Schema::hasTable('expired_expiries')) {
            $allExpiries = DB::table('expired_expiries')
                ->where('underlying_symbol', $symbol)
                ->where('instrument_type', 'OPT')
                ->orderBy('expiry_date')
                ->pluck('expiry_date')
                ->toArray();
        }
        if (empty($allExpiries) && Schema::hasTable('option_chains')) {
            $allExpiries = DB::table('option_chains')
                ->where('underlying_key', 'like', '%Nifty%')
                ->select('expiry')
                ->distinct()
                ->orderBy('expiry')
                ->pluck('expiry')
                ->toArray();
        }

        $prevWeeklyExp = null;
        $currWeeklyExp = null;
        $monthlyByYm = [];
        foreach ($allExpiries as $exp) {
            $expStr = substr((string) $exp, 0, 10);
            if ($expStr < $date) {
                $prevWeeklyExp = $expStr;
            } elseif ($currWeeklyExp === null && $expStr >= $date) {
                $currWeeklyExp = $expStr;
            }
            $ym = substr($expStr, 0, 7);
            if (! isset($monthlyByYm[$ym]) || $expStr > $monthlyByYm[$ym]) {
                $monthlyByYm[$ym] = $expStr;
            }
        }

        $prevMonthlyExp = null;
        $currMonthlyExp = null;
        foreach ($monthlyByYm as $mExp) {
            if ($mExp < $date) {
                $prevMonthlyExp = $mExp;
            } elseif ($currMonthlyExp === null && $mExp >= $date) {
                $currMonthlyExp = $mExp;
            }
        }

        $weekStart = $prevWeeklyExp
            ? Carbon::parse($prevWeeklyExp)->addDay()->toDateString()
            : Carbon::parse($date)->startOfWeek()->toDateString();
        $monthStart = $prevMonthlyExp
            ? Carbon::parse($prevMonthlyExp)->addDay()->toDateString()
            : Carbon::parse($date)->startOfMonth()->toDateString();

        // Helper to aggregate ticks for a date range (< $date cached, == $date live)
        $aggregateRange = function (string $startDate, string $endDate) use ($symbol, $step) {
            if ($startDate > $endDate) {
                return ['accum' => [], 'bursts' => []];
            }
            $ticks = \App\Models\OrderFlowTradedVolume::where('symbol', $symbol)
                ->whereBetween('trade_date', [$startDate, $endDate])
                ->where('quantity', '<=', 3000)
                ->get(['trade_date', 'trade_time', 'side', 'price', 'quantity']);

            $accum = [];
            $bursts = [];
            foreach ($ticks as $t) {
                $td = substr((string) $t->trade_date, 0, 10);
                $tt = substr((string) $t->trade_time, 0, 5);
                $pVal = round(((float) $t->price) / $step) * $step;
                $pKey = number_format($pVal, ($step == floor($step)) ? 0 : 1, '.', '');
                $qty = (int) $t->quantity;
                $isAsk = strtoupper((string) $t->side) === 'ASK';

                if (! isset($accum[$pKey])) {
                    $accum[$pKey] = ['p' => $pVal, 'tot' => 0, 'ask' => 0, 'bid' => 0];
                }
                $accum[$pKey]['tot'] += $qty;
                if ($isAsk) {
                    $accum[$pKey]['ask'] += $qty;
                } else {
                    $accum[$pKey]['bid'] += $qty;
                }

                $bKey = "{$td}|{$tt}|{$pKey}";
                if (! isset($bursts[$bKey])) {
                    $bursts[$bKey] = ['d' => $td, 't' => $tt, 'p' => $pVal, 'tot' => 0, 'ask' => 0, 'bid' => 0];
                }
                $bursts[$bKey]['tot'] += $qty;
                if ($isAsk) {
                    $bursts[$bKey]['ask'] += $qty;
                } else {
                    $bursts[$bKey]['bid'] += $qty;
                }
            }

            return ['accum' => $accum, 'bursts' => array_values($bursts)];
        };

        $yesterday = Carbon::parse($date)->subDay()->toDateString();

        $histMonth = ($monthStart <= $yesterday)
            ? \Illuminate\Support\Facades\Cache::remember("v2_cycle_hist_v2_{$symbol}_{$monthStart}_{$yesterday}_{$step}", 43200, fn () => $aggregateRange($monthStart, $yesterday))
            : ['accum' => [], 'bursts' => []];

        $histWeek = ($weekStart <= $yesterday)
            ? \Illuminate\Support\Facades\Cache::remember("v2_cycle_hist_v2_{$symbol}_{$weekStart}_{$yesterday}_{$step}", 43200, fn () => $aggregateRange($weekStart, $yesterday))
            : ['accum' => [], 'bursts' => []];

        $todayData = $aggregateRange($date, $date);

        $buildRankings = function (array $hist, array $today, int $limit) use ($step, $date) {
            $accum = $hist['accum'];
            $todayMap = [];
            foreach ($today['accum'] as $k => $tv) {
                $todayMap[$k] = $tv['tot'];
                if (! isset($accum[$k])) {
                    $accum[$k] = $tv;
                } else {
                    $accum[$k]['tot'] += $tv['tot'];
                    $accum[$k]['ask'] += $tv['ask'];
                    $accum[$k]['bid'] += $tv['bid'];
                }
            }
            $allBursts = array_merge($hist['bursts'], $today['bursts']);
            // Map each price bin to its biggest 1m burst date+time
            $peakByPrice = [];
            foreach ($allBursts as $b) {
                $pk = number_format($b['p'], ($step == floor($step)) ? 0 : 1, '.', '');
                if (! isset($peakByPrice[$pk]) || $b['tot'] > $peakByPrice[$pk]['tot']) {
                    $peakByPrice[$pk] = $b;
                }
            }

            $accumList = array_values($accum);
            usort($accumList, fn ($a, $b) => $b['tot'] <=> $a['tot']);
            $accumTop = [];
            foreach (array_slice($accumList, 0, $limit) as $idx => $lv) {
                $pKey = number_format($lv['p'], ($step == floor($step)) ? 0 : 1, '.', '');
                $tQty = $todayMap[$pKey] ?? 0;
                $pkInfo = $peakByPrice[$pKey] ?? null;
                $accumTop[] = [
                    'rank'            => $idx + 1,
                    'price'           => $lv['p'],
                    'total_qty'       => $lv['tot'],
                    'ask_qty'         => $lv['ask'],
                    'bid_qty'         => $lv['bid'],
                    'net_delta'       => $lv['ask'] - $lv['bid'],
                    'today_qty'       => $tQty,
                    'is_today_active' => $tQty > 0,
                    'peak_date'       => $pkInfo ? $pkInfo['d'] : null,
                    'peak_time'       => $pkInfo ? $pkInfo['t'] : null,
                ];
            }

            usort($allBursts, fn ($a, $b) => $b['tot'] <=> $a['tot']);
            $burstTop = [];
            foreach (array_slice($allBursts, 0, $limit) as $idx => $b) {
                $burstTop[] = [
                    'rank'       => $idx + 1,
                    'trade_date' => $b['d'],
                    'time_str'   => $b['t'],
                    'price'      => $b['p'],
                    'qty'        => $b['tot'],
                    'side'       => $b['ask'] >= $b['bid'] ? 'BUY' : 'SELL',
                    'net_delta'  => $b['ask'] - $b['bid'],
                    'is_today'   => ($b['d'] === $date),
                ];
            }

            return ['accum' => $accumTop, 'burst' => $burstTop];
        };

        $monthRanked = $buildRankings($histMonth, $todayData, 10);
        $weekRanked = $buildRankings($histWeek, $todayData, 5);

        return response()->json([
            'success'             => true,
            'date'                => $date,
            'symbol'              => $symbol,
            'step'                => $step,
            'week_start'          => $weekStart,
            'month_start'         => $monthStart,
            'curr_weekly_exp'     => $currWeeklyExp,
            'curr_monthly_exp'    => $currMonthlyExp,
            'monthly_accum_top10' => $monthRanked['accum'],
            'weekly_accum_top5'   => $weekRanked['accum'],
            'monthly_burst_top10' => $monthRanked['burst'],
            'weekly_burst_top5'   => $weekRanked['burst'],
        ]);
    }

    /**
     * Evaluate NIFTY /trend E-H & RES Min Afternoon Rejection Testing Alert (Tier S/A/B/C).
     * Strictly marked TESTING (allow_execution = false) — logs every trigger to DB.
     */
    public function getTrendEhTestingSignal(Request $request): JsonResponse
    {
        $date = $request->input('date');
        $evaluator = app(\App\Services\TrendLevelLab\TrendLevelAlertEvaluator::class);
        return response()->json($evaluator->evaluate($date));
    }

    /**
     * Fetch database-logged TESTING alerts for the V2 Testing Logs Modal / Backtesting.
     */
    public function getTrendEhTestingAlerts(Request $request): JsonResponse
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('trend_level_testing_alerts')) {
            return response()->json([
                'success' => true,
                'total' => 0,
                'alerts' => [],
            ]);
        }

        $q = \App\Models\TrendLevelTestingAlert::query()->orderByDesc('trade_date')->orderByDesc('id');

        if ($tier = $request->input('tier')) {
            if ($tier !== 'ALL') {
                $q->where('tier', $tier);
            }
        }
        if ($date = $request->input('date')) {
            $q->whereDate('trade_date', $date);
        }

        $total = (clone $q)->count();
        $alerts = $q->limit(200)->get();

        return response()->json([
            'success' => true,
            'environment' => 'TESTING',
            'total' => $total,
            'alerts' => $alerts,
        ]);
    }
}
