<?php

namespace App\Http\Controllers;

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
                ->where('instrument_key', 'NSE_INDEX|Nifty 50')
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

        $defaultDate = $currentWorkingDate ?: ($availableDates[0] ?? $todayStr);
        $selectedDate = $request->input('date', $defaultDate);

        // 2. Fetch available Expiries for NIFTY
        $expiries = [];
        if ($selectedDate < $todayStr) {
            if (Schema::hasTable('option_chains_history')) {
                $pastExpiries = DB::table(DB::raw("option_chains_history USE INDEX (idx_och_sym_exp_cap)"))
                    ->where('trading_symbol', 'NIFTY')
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
                    ->where('underlying_symbol', 'NIFTY')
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
                ->where('trading_symbol', 'NIFTY')
                ->where('instrument_type', 'OPT')
                ->orderBy('expiry_date')
                ->pluck('expiry_date')
                ->toArray();
        }

        if (empty($expiries) && Schema::hasTable('option_chains')) {
            $expiries = DB::table('option_chains')
                ->where('underlying_key', 'like', '%Nifty%')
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

        // 4. Institutional Quant S/R Levels (Nifty Spot)
        $quantPlaybook = null;
        try {
            $reportService = app(\App\Services\OrderFlow\OrderFlowCumulativeReportService::class);
            $reportData = $reportService->generateReport($selectedDate);
            $quantPlaybook = $reportData['tomorrow_playbook'] ?? null;
        } catch (\Throwable $e) {
            $quantPlaybook = null;
        }

        return view('nifty-unified.multi-timeframe-v2', compact(
            'selectedDate',
            'availableDates',
            'expiries',
            'selectedExpiry',
            'quantPlaybook',
            'availableTimeframes',
            'selectedTimeframe',
            'tfMinutes'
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
     * API to fetch Option Chain & Greeks snapshot at a specific candle time.
     * Used by the High-Probability Trade Engine for accurate strike selection, pricing & M2M tracking.
     */
    public function getOptionSnapshot(Request $request): JsonResponse
    {
        $date = $request->input('date', Carbon::today('Asia/Kolkata')->toDateString());
        $time = $request->input('time', '09:15');
        $expiry = $request->input('expiry');
        $spotPrice = (float) $request->input('spot', 0);

        $nowKolkata = Carbon::now('Asia/Kolkata');
        $isToday = ($date === $nowKolkata->toDateString());
        $table = ($isToday && Schema::hasTable('option_chains')) ? 'option_chains' : 'option_chains_history';

        if (!Schema::hasTable($table)) {
            $table = 'option_chains';
        }

        try {
            // Find closest capture timestamp <= date + time:59
            $targetDateTime = "{$date} {$time}:59";
            
            $query = DB::table($table)
                ->where('underlying_key', 'NSE_INDEX|Nifty 50');

            if ($expiry) {
                $query->where('expiry', $expiry);
            }

            $capturedAt = (clone $query)
                ->where('captured_at', '<=', $targetDateTime)
                ->whereDate('captured_at', $date)
                ->orderByDesc('captured_at')
                ->value('captured_at');

            if (!$capturedAt) {
                // Try closest after
                $capturedAt = (clone $query)
                    ->whereDate('captured_at', $date)
                    ->orderBy('captured_at')
                    ->value('captured_at');
            }

            if (!$capturedAt) {
                return response()->json([
                    'success' => false,
                    'message' => 'No option chain data available for this timeframe',
                    'rows'    => [],
                ]);
            }

            $rows = (clone $query)
                ->where('captured_at', $capturedAt)
                ->select([
                    'trading_symbol', 'expiry', 'strike_price', 'option_type',
                    'ltp', 'diff_ltp', 'oi', 'diff_oi', 'volume', 'iv', 'delta', 'theta', 'gamma', 'vega',
                    'build_up', 'underlying_spot_price', 'captured_at'
                ])
                ->get();

            $sellerPanic = $this->computeSellerPanic($rows, $spotPrice, $expiry);

            return response()->json([
                'success'      => true,
                'captured_at'  => $capturedAt,
                'time_str'     => substr($capturedAt, 11, 5),
                'count'        => $rows->count(),
                'rows'         => $rows,
                'seller_panic' => $sellerPanic,
            ]);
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

        $keys = ['trade_engine_v2_cfg', 'nifty_unified_alarm_settings'];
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

        if (!in_array($key, ['trade_engine_v2_cfg', 'nifty_unified_alarm_settings'], true) || !is_array($data)) {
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
}
