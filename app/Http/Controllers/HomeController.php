<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class HomeController extends Controller
{
    /**
     * Allowed commands for manual trigger
     */
    protected array $allowedCommands = [
        'app:run-trading-pipeline'          => 'Run All Pre-Market Tasks (Pipeline)',
        'market:collect-pulse'              => 'Collect Market Pulse (News & Events)',
        'market:collect-fii-dii'            => 'Collect FII/DII Flows (Upstox v2)',
        'market:send-daily-briefing'        => 'Send Daily Pre-Market Briefing',
        'market:send-pre-event-alerts'      => 'Check High-Impact Pre-Event Alerts',
        'nse:update-working-day-flags'      => 'Update Working Day Flags',
        'upstox:fetch-instruments'          => 'Fetch Upstox Instruments Master',
        'expiries:update-benchmarks'        => 'Update Benchmark Expiries',
        'indices:collect-daily-ohlc'        => 'Collect Previous Day Index OHLC',
        'trend:populate-daily'              => 'Populate Daily Trend & Earth Levels',
        'trend:update-index-open'           => 'Update Index Open & ATM Strikes',
        'trading:generate-daily-strategies' => 'Generate Daily Strategy Panels',
        'premarket:generate-outlook'        => 'Generate 09:15 Pre-Market Outlook',
        'ohlc:collect-1min'                 => 'Collect 1-Min OHLC (Single Iteration)',
        'ohlc:sync-nifty50-stocks'          => 'Sync NIFTY 50 Stocks OHLC (Single Iteration)',
        'ohlc:sync-nifty50'                 => 'Sync Nifty 50 5m EOD Candles',
        'ohlc:sync-banknifty'               => 'Sync Bank Nifty 5m EOD Candles',
        'oi:build-5m-summary'               => 'Build OI 5m Summary (All Symbols)',
        'ohlc:aggregate-daily-5m'           => 'Aggregate Daily 5-Min Quotes',
        'option-chains:archive'             => 'Archive Option Chains',
        'trade:auto-engine-backtest'        => 'Auto-Trade V2 Daily Backtest',
        'orderflow:archive-history'         => 'Archive Order Flow & DOM 1m (_history)',
        'upstox:sync-history-pipeline'      => 'Weekly / Post-Expiry NIFTY History Sync Pipeline',
        'future-flow:sync'                  => 'Sync Futures 5m Flow Candles (Server-Side)',
        'backup:live-data'                  => 'OneDrive Live Data Backup (3-Day Rolling)',
    ];

    /**
     * Map commands to their scheduler log files so manual runs update status accurately.
     */
    protected array $commandLogFiles = [
        'nse:update-working-day-flags'      => 'update-working-day-flags.log',
        'upstox:fetch-instruments'          => 'instruments.log',
        'expiries:update-benchmarks'        => 'expiry.log',
        'indices:collect-daily-ohlc'        => 'working-days.log',
        'trend:populate-daily'              => 'populate-daily.log',
        'trend:update-index-open'           => 'update-index-open.log',
        'trading:generate-daily-strategies' => 'generate-daily-strategies.log',
        'ohlc:collect-1min'                 => 'ohlc-1min.log',
        'ohlc:sync-nifty50-stocks'          => 'nifty50-stocks-sync.log',
        'ohlc:sync-nifty50'                 => 'nifty50-5m-eod-sync.log',
        'ohlc:sync-banknifty'               => 'banknifty-5m-eod-sync.log',
        'oi:build-5m-summary'               => 'oi-5m-summary.log',
        'ohlc:aggregate-daily-5m'           => 'ohlc-aggregate-daily-5m.log',
        'option-chains:archive'             => 'option-chains-archive.log',
        'orderflow:archive-history'         => 'orderflow-archive.log',
        'market:collect-pulse'              => 'market-pulse.log',
        'market:send-daily-briefing'        => 'market-pulse.log',
        'market:send-pre-event-alerts'      => 'market-pulse.log',
        'market:collect-fii-dii'            => 'fii-dii.log',
        'premarket:generate-outlook'        => 'pre-market-outlook.log',
        'trade:auto-engine-backtest'        => 'auto-trade-v2-daily.log',
        'upstox:sync-history-pipeline'      => 'history-sync-pipeline.log',
        'backup:live-data'                  => 'live-backup.log',
    ];

    /**
     * Display the Home Page Dashboard with Current Day Cron Status
     */
    public function index()
    {
        $statusData = $this->gatherSystemStatus();

        return view('welcome', $statusData);
    }

    /**
     * API endpoint to get real-time status as JSON
     */
    public function getStatusApi()
    {
        $statusData = $this->gatherSystemStatus();

        return response()->json($statusData);
    }

    /**
     * Trigger a whitelisted artisan command manually
     */
    public function runCommand(Request $request)
    {
        $command = $request->input('command');
        $skipInstruments = $request->boolean('skip_instruments', false);

        if (!array_key_exists($command, $this->allowedCommands)) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized or invalid command specified.',
                ], 403);
            }

            return redirect()->route('home')->with('error', 'Unauthorized or invalid command specified.');
        }

        try {
            $params = [];
            if ($command === 'app:run-trading-pipeline' && $skipInstruments) {
                $params['--skip-instruments'] = true;
            } elseif ($command === 'oi:build-5m-summary') {
                $params['--today'] = true;
                $params['--symbol'] = 'ALL';
            } elseif ($command === 'market:collect-fii-dii') {
                $params['--interval'] = '1D';
            } elseif ($command === 'trade:auto-engine-backtest') {
                $params['--days'] = 1;
            } elseif ($command === 'upstox:sync-history-pipeline') {
                @set_time_limit(600);
                if ($request->boolean('dry_run', false)) {
                    $params['--dry-run'] = true;
                } else {
                    $params['--pending'] = true;
                }
                if ($request->boolean('with_3m_buildup', false)) {
                    $params['--with-3m-buildup'] = true;
                }
            } elseif ($command === 'backup:live-data') {
                @set_time_limit(0);
                if ($request->boolean('tier1_only', false)) {
                    $params['--tier1-only'] = true;
                }
            }

            $startTime = microtime(true);
            $exitCode = Artisan::call($command, $params);
            $output = Artisan::output();
            $duration = round(microtime(true) - $startTime, 2);

            $commandLabel = $this->allowedCommands[$command] ?? $command;
            $success = ($exitCode === 0);

            // Append manual run output to the job's log file so Command Center reflects completion immediately
            if (isset($this->commandLogFiles[$command])) {
                $logPath = storage_path('logs/' . $this->commandLogFiles[$command]);
                $stamp = Carbon::now('Asia/Kolkata')->format('Y-m-d H:i:s');
                $statusTag = $success ? 'OK' : "EXIT={$exitCode}";
                $entry = "[{$stamp} IST] [MANUAL RUN: {$command}] ({$statusTag}, {$duration}s)\n";
                if (trim($output) !== '') {
                    $entry .= trim($output) . "\n";
                }
                @File::append($logPath, $entry);
            }

            $msg = $success
                ? "Successfully executed '{$commandLabel}' in {$duration}s."
                : "Command '{$commandLabel}' exited with code {$exitCode}.";

            if ($request->wantsJson()) {
                return response()->json([
                    'success'  => $success,
                    'command'  => $command,
                    'label'    => $commandLabel,
                    'duration' => $duration,
                    'output'   => $output,
                    'message'  => $msg,
                ]);
            }

            return redirect()->route('home')
                ->with($success ? 'success' : 'error', $msg)
                ->with('command_output', $output);

        } catch (\Throwable $e) {
            $msg = "Error executing '{$command}': " . $e->getMessage();

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'command' => $command,
                    'message' => $msg,
                    'error'   => $e->getMessage(),
                ], 500);
            }

            return redirect()->route('home')->with('error', $msg);
        }
    }

    /**
     * Clear stale scheduler locks from cache_locks
     */
    public function clearLocks(Request $request)
    {
        try {
            $deleted = DB::table('cache_locks')
                ->where('key', 'like', '%schedule%')
                ->delete();

            $msg = $deleted > 0 
                ? "Cleared {$deleted} active scheduler lock(s). Scheduler is unblocked." 
                : "No active scheduler locks found in cache_locks.";

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                    'deleted' => $deleted,
                ]);
            }

            return redirect()->route('home')->with('success', $msg);
        } catch (\Throwable $e) {
            $msg = "Error clearing locks: " . $e->getMessage();
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 500);
            }
            return redirect()->route('home')->with('error', $msg);
        }
    }

    /**
     * Clear stale scheduler locks and refill missed 1m & 5m OHLC candles
     */
    public function clearLocksAndRefill(Request $request)
    {
        @set_time_limit(180);

        try {
            // 1. Delete stuck schedule locks
            $deleted = DB::table('cache_locks')
                ->where('key', 'like', '%schedule%')
                ->delete();

            $logs = [];
            $logs[] = "Cleared {$deleted} schedule lock(s) from cache_locks.";

            // 2. Run 1-min index & stock quotes fetch (and syncs index intraday series)
            $start1 = microtime(true);
            Artisan::call('ohlc:collect-1min');
            $dur1 = round(microtime(true) - $start1, 2);
            $logs[] = "ohlc:collect-1min completed in {$dur1}s: " . trim(Artisan::output());

            // 3. Run full intraday 1m candle backfill for all 50 constituent stocks
            $start2 = microtime(true);
            Artisan::call('ohlc:sync-nifty50-stocks');
            $dur2 = round(microtime(true) - $start2, 2);
            $logs[] = "ohlc:sync-nifty50-stocks completed in {$dur2}s: " . trim(Artisan::output());

            $output = implode("\n", $logs);
            $msg = "Successfully cleared {$deleted} lock(s) and refilled missed 1m & 5m OHLC candles!";

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                    'output'  => $output,
                ]);
            }

            return redirect()->route('home')
                ->with('success', $msg)
                ->with('command_output', $output);

        } catch (\Throwable $e) {
            $msg = "Error during clear & refill: " . $e->getMessage();
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 500);
            }
            return redirect()->route('home')->with('error', $msg);
        }
    }

    /**
     * Fetch raw log content for inspection
     */
    public function getLog(Request $request)
    {
        $file = $request->query('file');
        $allowedLogs = [
            'update-working-day-flags.log',
            'instruments.log',
            'expiry.log',
            'working-days.log',
            'populate-daily.log',
            'update-index-open.log',
            'generate-daily-strategies.log',
            'ohlc-1min.log',
            'nifty50-stocks-sync.log',
            'ohlc-aggregate-daily-5m.log',
            'option-chains-archive.log',
            'orderflow-archive.log',
            'nifty50-5m-eod-sync.log',
            'banknifty-5m-eod-sync.log',
            'oi-5m-summary.log',
            'market-pulse.log',
            'pre-market-outlook.log',
            'fii-dii.log',
            'auto-trade-v2-daily.log',
            'history-sync-pipeline.log',
            'live-backup.log',
            'laravel.log',
        ];

        if (!in_array($file, $allowedLogs)) {
            return response()->json(['error' => 'Log file not accessible'], 403);
        }

        $path = storage_path('logs/' . $file);
        if (!File::exists($path)) {
            return response()->json([
                'file'    => $file,
                'content' => '(Log file does not exist yet)',
                'updated' => null,
            ]);
        }

        $lines = $this->tailFile($path, 60);

        return response()->json([
            'file'    => $file,
            'content' => implode("\n", $lines),
            'updated' => date('d M Y, h:i:s A', File::lastModified($path)),
        ]);
    }

    /**
     * Gather complete system status for current trading day
     */
    protected function gatherSystemStatus(): array
    {
        $now = Carbon::now('Asia/Kolkata');
        $today = $now->toDateString(); // e.g. '2026-12-20'
        $currentTime = $now->format('H:i');
        $isWeekday = $now->isWeekday();

        // Check real NSE trading calendar (handles weekends AND weekday market holidays)
        $hasWorkingDaysTable = Schema::hasTable('nse_working_days');
        $isTodayInCalendar = $hasWorkingDaysTable
            ? DB::table('nse_working_days')->where('working_date', $today)->exists()
            : $isWeekday;
        $isTradingDay = $isWeekday && $isTodayInCalendar;
        $isMarketHoliday = !$isTradingDay;
        $nextTradingRow = $hasWorkingDaysTable
            ? DB::table('nse_working_days')->where('working_date', '>', $today)->orderBy('working_date')->first()
            : null;
        $nextTradingDate = $nextTradingRow
            ? $nextTradingRow->working_date
            : $now->copy()->nextWeekday()->toDateString();
        $nextTradingLabel = Carbon::parse($nextTradingDate, 'Asia/Kolkata')->format('D, d M');
        $nextTradingFull = Carbon::parse($nextTradingDate, 'Asia/Kolkata')->format('D, d M Y');

        // 1. Session Status
        $session = 'closed';
        $sessionLabel = 'Market Closed';
        $sessionColor = 'slate';

        if ($isTradingDay) {
            if ($currentTime >= '08:45' && $currentTime < '09:15') {
                $session = 'pre_market';
                $sessionLabel = 'Pre-Market Discovery (08:45 - 09:15)';
                $sessionColor = 'amber';
            } elseif ($currentTime >= '09:15' && $currentTime <= '15:30') {
                $session = 'open';
                $sessionLabel = 'Live Regular Trading (09:15 - 15:30)';
                $sessionColor = 'emerald';
            } elseif ($currentTime > '15:30' && $currentTime <= '16:00') {
                $session = 'post_market';
                $sessionLabel = 'Post-Market EOD Processing (15:30 - 16:00)';
                $sessionColor = 'indigo';
            } else {
                $session = 'closed';
                $sessionLabel = 'Market Closed (Night Session)';
                $sessionColor = 'slate';
            }
        } else {
            $session = 'holiday';
            $sessionLabel = $isWeekday
                ? "Market Holiday · Next: {$nextTradingLabel}"
                : "Weekend (Market Closed) · Next: {$nextTradingLabel}";
        }

        // 2. Working Days Check
        $currentWorkingRow = DB::table('nse_working_days')->where('current', 1)->first();
        $previousWorkingRow = DB::table('nse_working_days')->where('previous', 1)->first();

        $currentTradingDate = $currentWorkingRow ? $currentWorkingRow->working_date : null;
        $previousTradingDate = $previousWorkingRow ? $previousWorkingRow->working_date : null;

        $workingDaysStatus = 'pending';
        $workingDaysLabel = 'Pending';
        if ($currentTradingDate) {
            if ($currentTradingDate === $today) {
                $workingDaysStatus = 'success';
                $workingDaysLabel = 'Active for Today';
            } elseif ($isWeekday && $currentTime > '08:50') {
                $workingDaysStatus = 'danger';
                $workingDaysLabel = 'Outdated (Flag not updated for today)';
            } else {
                $workingDaysStatus = 'info';
                $workingDaysLabel = "Set to {$currentTradingDate}";
            }
        } else {
            $workingDaysStatus = $currentTime > '08:50' ? 'danger' : 'pending';
            $workingDaysLabel = 'No current flag found';
        }

        // 3. Upstox Instruments Check
        $instrumentsCount = DB::table('instruments')->count();
        $instrumentsLog = storage_path('logs/instruments.log');
        $instrumentsLogTime = File::exists($instrumentsLog) ? File::lastModified($instrumentsLog) : null;
        $instrumentsUpdatedToday = $instrumentsLogTime && date('Y-m-d', $instrumentsLogTime) === $today;

        $instrumentsStatus = 'pending';
        if ($instrumentsCount >= 5000 || ($instrumentsCount > 0 && $instrumentsUpdatedToday)) {
            $instrumentsStatus = 'success';
            $instrumentsLabel = number_format($instrumentsCount) . ' instruments active' . ($instrumentsUpdatedToday ? ' (Updated Today)' : '');
        } elseif ($instrumentsCount > 0) {
            $instrumentsStatus = 'warning';
            $instrumentsLabel = number_format($instrumentsCount) . ' instruments';
        } else {
            $instrumentsStatus = 'danger';
            $instrumentsLabel = '0 instruments found';
        }

        // 4. Benchmark Expiries Check
        $currentNiftyOpt = DB::table('nse_expiries')
            ->where('instrument_type', 'OPT')
            ->where('trading_symbol', 'NIFTY')
            ->where('is_current', 1)
            ->first();

        $currentBankNiftyOpt = DB::table('nse_expiries')
            ->where('instrument_type', 'OPT')
            ->where('trading_symbol', 'BANKNIFTY')
            ->where('is_current', 1)
            ->first();

        $totalExpiries = DB::table('nse_expiries')->count();
        $expiriesStatus = 'pending';
        $expiriesLabel = 'Pending';

        if ($currentNiftyOpt && $currentNiftyOpt->expiry_date >= $today) {
            $expiriesStatus = 'success';
            $expiriesLabel = "NIFTY: {$currentNiftyOpt->expiry_date}" . ($currentBankNiftyOpt ? " | BNF: {$currentBankNiftyOpt->expiry_date}" : '');
        } else {
            if ($currentTime > '09:00' && $isWeekday) {
                $expiriesStatus = 'danger';
                $expiriesLabel = $currentNiftyOpt ? "Expired current date ({$currentNiftyOpt->expiry_date})" : 'No current expiry defined';
            } else {
                $expiriesStatus = 'pending';
                $expiriesLabel = 'Scheduled at 09:00';
            }
        }

        // 5. Previous Day Index & Options OHLC Check
        $previousDayOhlcCount = 0;
        $previousDayDateUsed = $previousTradingDate ?? Carbon::yesterday()->toDateString();
        if ($previousTradingDate) {
            $previousDayOhlcCount = DB::table('daily_ohlc_quotes')
                ->whereDate('quote_date', $previousTradingDate)
                ->count();
        }

        $dailyOhlcStatus = 'pending';
        $dailyOhlcLabel = 'Pending';
        if ($previousDayOhlcCount > 0) {
            $dailyOhlcStatus = 'success';
            $dailyOhlcLabel = number_format($previousDayOhlcCount) . " quotes for {$previousTradingDate}";
        } else {
            if ($currentTime > '09:01' && $isWeekday) {
                $dailyOhlcStatus = 'danger';
                $dailyOhlcLabel = "0 quotes collected for {$previousTradingDate}";
            } else {
                $dailyOhlcStatus = 'pending';
                $dailyOhlcLabel = 'Scheduled at 09:01';
            }
        }

        // 6. Daily Trend & Earth Levels Check
        $dailyTrendRows = DB::table('daily_trend')
            ->whereDate('trading_date', $today)
            ->get();
        $dailyTrendCount = $dailyTrendRows->count();
        $niftyTrend = $dailyTrendRows->firstWhere('symbol_name', 'NIFTY');

        $trendDailyStatus = 'pending';
        $trendDailyLabel = 'Pending';
        if ($dailyTrendCount > 0) {
            $trendDailyStatus = 'success';
            $earthVal = $niftyTrend ? (float)$niftyTrend->earth_value : 0;
            $trendDailyLabel = "{$dailyTrendCount} symbols calculated (NIFTY Earth: {$earthVal})";
        } else {
            if ($currentTime > '09:09' && $isWeekday) {
                $trendDailyStatus = 'danger';
                $trendDailyLabel = 'Daily trend not populated for today';
            } else {
                $trendDailyStatus = 'pending';
                $trendDailyLabel = 'Scheduled at 09:09';
            }
        }

        // 7. Index Open & ATM Strike Check
        $hasIndexOpen = $niftyTrend && !empty($niftyTrend->current_day_index_open) && (float)$niftyTrend->current_day_index_open > 0;
        $indexOpenPrice = $niftyTrend ? (float)$niftyTrend->current_day_index_open : null;
        $atmIndexOpen = $niftyTrend ? (float)$niftyTrend->atm_index_open : null;
        $earthHigh = $niftyTrend ? (float)$niftyTrend->earth_high : null;
        $earthLow = $niftyTrend ? (float)$niftyTrend->earth_low : null;

        $indexOpenStatus = 'pending';
        $indexOpenLabel = 'Pending';
        if ($hasIndexOpen) {
            $indexOpenStatus = 'success';
            $indexOpenLabel = "NIFTY Open: " . number_format($indexOpenPrice, 2) . " | ATM: " . number_format($atmIndexOpen, 0) . " (EH: " . number_format($earthHigh, 1) . " / EL: " . number_format($earthLow, 1) . ")";
        } else {
            if ($currentTime > '09:13' && $isWeekday) {
                $indexOpenStatus = 'danger';
                $indexOpenLabel = 'Index Open missing in daily_trend';
            } else {
                $indexOpenStatus = 'pending';
                $indexOpenLabel = 'Scheduled at 09:13';
            }
        }

        // 8. Daily Strategy Panels Check
        $todayPanelsCount = DB::table('strategy_panels')->whereDate('created_at', $today)->count();
        $todayLegsCount = DB::table('strategy_panel_legs')->whereDate('created_at', $today)->count();

        $strategiesStatus = 'pending';
        $strategiesLabel = 'Pending';
        if ($todayPanelsCount > 0) {
            $strategiesStatus = 'success';
            $strategiesLabel = "{$todayPanelsCount} Strategy Panels generated ({$todayLegsCount} Legs)";
        } else {
            if ($currentTime > '09:14' && $isWeekday) {
                $strategiesStatus = 'danger';
                $strategiesLabel = 'No strategy panels generated for today';
            } else {
                $strategiesStatus = 'pending';
                $strategiesLabel = 'Scheduled at 09:14';
            }
        }

        // 9. Live 1-Minute OHLC Stream Check
        $latestOhlc = DB::table('ohlc_quotes')->latest('id')->first();
        $candlesTodayCount = DB::table('ohlc_quotes')->where('created_at', '>=', $today . ' 00:00:00')->count();
        $latestOhlcTime = null;
        $latestOhlcDiffMinutes = null;
        $ohlcStreamStatus = 'pending';
        $ohlcStreamLabel = 'Idle';

        if ($latestOhlc) {
            $tsString = $latestOhlc->ts_at ?? $latestOhlc->created_at;
            $latestOhlcTime = Carbon::parse($tsString, 'Asia/Kolkata');
            $latestOhlcDiffMinutes = $latestOhlcTime->diffInMinutes($now);

            if ($latestOhlcTime->isToday()) {
                if ($session === 'open') {
                    if ($latestOhlcDiffMinutes <= 3) {
                        $ohlcStreamStatus = 'success';
                        $ohlcStreamLabel = "Streaming active (Last candle: {$latestOhlcTime->format('h:i:s A')}, " . number_format($candlesTodayCount) . " candles today)";
                    } else {
                        $ohlcStreamStatus = 'danger';
                        $ohlcStreamLabel = "Delayed: Last candle was {$latestOhlcDiffMinutes} min ago ({$latestOhlcTime->format('h:i:s A')})";
                    }
                } else {
                    $ohlcStreamStatus = 'success';
                    $ohlcStreamLabel = "Completed for session (" . number_format($candlesTodayCount) . " candles recorded, last at {$latestOhlcTime->format('h:i:s A')})";
                }
            } else {
                if ($session === 'open') {
                    $ohlcStreamStatus = 'danger';
                    $ohlcStreamLabel = "No candles collected today! Last: {$latestOhlcTime->format('d M h:i A')}";
                } else {
                    $ohlcStreamStatus = 'info';
                    $ohlcStreamLabel = "Waiting for market open at 09:15";
                }
            }
        } else {
            $ohlcStreamStatus = $session === 'open' ? 'danger' : 'pending';
            $ohlcStreamLabel = 'No candles in database';
        }

        // 10. Nifty 50 Stocks 1m Intraday Sync
        $niftyStocksLog = storage_path('logs/nifty50-stocks-sync.log');
        $niftyStocksLogTime = File::exists($niftyStocksLog) ? File::lastModified($niftyStocksLog) : null;
        $niftyStocksStatus = 'pending';
        $niftyStocksLabel = 'Scheduled every 5m';

        if ($niftyStocksLogTime) {
            $diffMinutes = round((time() - $niftyStocksLogTime) / 60);
            $logDate = date('Y-m-d', $niftyStocksLogTime);

            if ($logDate === $today) {
                if ($session === 'open') {
                    if ($diffMinutes <= 8) {
                        $niftyStocksStatus = 'success';
                        $niftyStocksLabel = "Sync active (Last sync {$diffMinutes}m ago at " . date('h:i A', $niftyStocksLogTime) . ")";
                    } else {
                        $niftyStocksStatus = 'warning';
                        $niftyStocksLabel = "Last sync {$diffMinutes}m ago at " . date('h:i A', $niftyStocksLogTime);
                    }
                } else {
                    $niftyStocksStatus = 'success';
                    $niftyStocksLabel = "Synced today (Last at " . date('h:i A', $niftyStocksLogTime) . ")";
                }
            } else {
                $niftyStocksStatus = $session === 'open' ? 'danger' : 'pending';
                $niftyStocksLabel = "Last sync was on {$logDate}";
            }
        }

        // 11. EOD & Archival Jobs
        $agg5mLog = storage_path('logs/ohlc-aggregate-daily-5m.log');
        $agg5mLogTime = File::exists($agg5mLog) ? File::lastModified($agg5mLog) : null;
        $agg5mDoneToday = $agg5mLogTime && date('Y-m-d', $agg5mLogTime) === $today;

        $archiveLog = storage_path('logs/option-chains-archive.log');
        $archiveLogTime = File::exists($archiveLog) ? File::lastModified($archiveLog) : null;
        $archiveDoneToday = $archiveLogTime && date('Y-m-d', $archiveLogTime) === $today;
        $archiveUpToDate = $archiveDoneToday || ($isMarketHoliday && $archiveLogTime && $previousTradingDate && date('Y-m-d', $archiveLogTime) >= $previousTradingDate);

        $ofArchiveLog = storage_path('logs/orderflow-archive.log');
        $ofArchiveLogTime = File::exists($ofArchiveLog) ? File::lastModified($ofArchiveLog) : null;
        $ofArchiveDoneToday = $ofArchiveLogTime && date('Y-m-d', $ofArchiveLogTime) === $today;
        $ofLiveCandles = Schema::hasTable('order_flow_5m_candles') ? DB::table('order_flow_5m_candles')->count() : 0;
        $ofHistCandles = Schema::hasTable('order_flow_5m_candles_history') ? DB::table('order_flow_5m_candles_history')->count() : 0;
        $domLiveCount = Schema::hasTable('order_flow_dom_snapshots_1m') ? DB::table('order_flow_dom_snapshots_1m')->count() : 0;
        $domHistCount = Schema::hasTable('order_flow_dom_snapshots_1m_history') ? DB::table('order_flow_dom_snapshots_1m_history')->count() : 0;
        $bnfDomLiveCount = Schema::hasTable('order_flow_dom_snapshots_1m') ? DB::table('order_flow_dom_snapshots_1m')->where('symbol', 'BANKNIFTY')->count() : 0;
        $ofUnarchivedPast = (Schema::hasTable('order_flow_5m_candles') ? DB::table('order_flow_5m_candles')->where('trade_date', '<', $today)->count() : 0)
            + (Schema::hasTable('order_flow_dom_snapshots_1m') ? DB::table('order_flow_dom_snapshots_1m')->where('trade_date', '<', $today)->count() : 0);
        $ofArchiveUpToDate = $ofArchiveDoneToday || ($isMarketHoliday && $ofUnarchivedPast === 0);

        // Additional scheduled jobs (Bank Nifty EOD, Nifty EOD, OI 5m, Pulse, FII/DII, Pre-Market Outlook, Auto-Trade Backtest)
        $bnf5mLog = storage_path('logs/banknifty-5m-eod-sync.log');
        $bnf5mLogTime = File::exists($bnf5mLog) ? File::lastModified($bnf5mLog) : null;
        $bnf5mDoneToday = $bnf5mLogTime && date('Y-m-d', $bnf5mLogTime) === $today;

        $n50_5mLog = storage_path('logs/nifty50-5m-eod-sync.log');
        $n50_5mLogTime = File::exists($n50_5mLog) ? File::lastModified($n50_5mLog) : null;
        $n50_5mDoneToday = $n50_5mLogTime && date('Y-m-d', $n50_5mLogTime) === $today;

        $oi5mLog = storage_path('logs/oi-5m-summary.log');
        $oi5mLogTime = File::exists($oi5mLog) ? File::lastModified($oi5mLog) : null;
        $oi5mDoneToday = $oi5mLogTime && date('Y-m-d', $oi5mLogTime) === $today;

        $pulseLog = storage_path('logs/market-pulse.log');
        $pulseLogTime = File::exists($pulseLog) ? File::lastModified($pulseLog) : null;
        $pulseDoneToday = $pulseLogTime && date('Y-m-d', $pulseLogTime) === $today;

        $fiiDiiLog = storage_path('logs/fii-dii.log');
        $fiiDiiLogTime = File::exists($fiiDiiLog) ? File::lastModified($fiiDiiLog) : null;
        $fiiDiiDoneToday = $fiiDiiLogTime && date('Y-m-d', $fiiDiiLogTime) === $today;

        $outlookLog = storage_path('logs/pre-market-outlook.log');
        $outlookLogTime = File::exists($outlookLog) ? File::lastModified($outlookLog) : null;
        $outlookDoneToday = $outlookLogTime && date('Y-m-d', $outlookLogTime) === $today;

        $autoBacktestLog = storage_path('logs/auto-trade-v2-daily.log');
        $autoBacktestLogTime = File::exists($autoBacktestLog) ? File::lastModified($autoBacktestLog) : null;
        $autoBacktestDoneToday = $autoBacktestLogTime && date('Y-m-d', $autoBacktestLogTime) === $today;

        // Structured Pre-Market Jobs List (The Core requirement)
        $preMarketJobs = [
            [
                'id'             => 'working_days',
                'name'           => 'NSE Working Day Flags',
                'time'           => '08:50 AM',
                'command'        => 'nse:update-working-day-flags',
                'status'         => $workingDaysStatus,
                'status_label'   => $workingDaysLabel,
                'description'    => 'Designates current trading date and previous reference date in nse_working_days.',
                'log_file'       => 'update-working-day-flags.log',
                'last_log'       => $this->getLastLogSnippet('update-working-day-flags.log'),
                'verified_value' => "Current: " . ($currentTradingDate ?: 'None') . " | Previous: " . ($previousTradingDate ?: 'None'),
                'critical'       => true,
            ],
            [
                'id'             => 'instruments',
                'name'           => 'Upstox Instrument Master',
                'time'           => '08:52 AM',
                'command'        => 'upstox:fetch-instruments',
                'status'         => $instrumentsStatus,
                'status_label'   => $instrumentsLabel,
                'description'    => 'Downloads and indexes complete contract master keys, lot sizes, and strike identifiers.',
                'log_file'       => 'instruments.log',
                'last_log'       => $this->getLastLogSnippet('instruments.log'),
                'verified_value' => number_format($instrumentsCount) . ' instruments registered',
                'critical'       => false,
            ],
            [
                'id'             => 'expiries',
                'name'           => 'Benchmark Index Expiries',
                'time'           => '09:00 AM',
                'command'        => 'expiries:update-benchmarks',
                'status'         => $expiriesStatus,
                'status_label'   => $expiriesLabel,
                'description'    => 'Updates current and next weekly/monthly benchmark expiries for NIFTY, BANKNIFTY, SENSEX.',
                'log_file'       => 'expiry.log',
                'last_log'       => $this->getLastLogSnippet('expiry.log'),
                'verified_value' => "Active Expiry: " . ($currentNiftyOpt ? $currentNiftyOpt->expiry_date : 'Missing') . " ({$totalExpiries} total expiries)",
                'critical'       => true,
            ],
            [
                'id'             => 'daily_ohlc',
                'name'           => 'Previous Day OHLC Collection',
                'time'           => '09:01 AM',
                'command'        => 'indices:collect-daily-ohlc',
                'status'         => $dailyOhlcStatus,
                'status_label'   => $dailyOhlcLabel,
                'description'    => 'Fetches official previous trading day Open, High, Low, Close quotes for all index options.',
                'log_file'       => 'working-days.log',
                'last_log'       => $this->getLastLogSnippet('working-days.log'),
                'verified_value' => number_format($previousDayOhlcCount) . " contracts saved for {$previousDayDateUsed}",
                'critical'       => true,
            ],
            [
                'id'             => 'trend_daily',
                'name'           => 'Daily Trend & Earth Level Calculation',
                'time'           => '09:09 AM',
                'command'        => 'trend:populate-daily',
                'status'         => $trendDailyStatus,
                'status_label'   => $trendDailyLabel,
                'description'    => 'Calculates Earth Values, Support/Resistance ranges, and initial trend rows for today.',
                'log_file'       => 'populate-daily.log',
                'last_log'       => $this->getLastLogSnippet('populate-daily.log'),
                'verified_value' => $dailyTrendCount > 0 ? "{$dailyTrendCount} records active for {$today} (Earth: " . ($niftyTrend ? (float)$niftyTrend->earth_value : 0) . ")" : 'Not populated',
                'critical'       => true,
            ],
            [
                'id'             => 'index_open',
                'name'           => 'Index Open & ATM Strike Discovery',
                'time'           => '09:13 AM',
                'command'        => 'trend:update-index-open',
                'status'         => $indexOpenStatus,
                'status_label'   => $indexOpenLabel,
                'description'    => 'Fetches pre-market discovered opening index prices from Upstox and establishes ATM strikes.',
                'log_file'       => 'update-index-open.log',
                'last_log'       => $this->getLastLogSnippet('update-index-open.log'),
                'verified_value' => $hasIndexOpen ? "Open: {$indexOpenPrice} | ATM: {$atmIndexOpen} | EH: {$earthHigh} | EL: {$earthLow}" : 'Open not recorded',
                'critical'       => true,
            ],
            [
                'id'             => 'strategies',
                'name'           => 'Daily Strategy Panels Generation',
                'time'           => '09:14 AM',
                'command'        => 'trading:generate-daily-strategies',
                'status'         => $strategiesStatus,
                'status_label'   => $strategiesLabel,
                'description'    => 'Builds ATM, ITM, OTM, Straddle and Strangle execution panels based on today\'s opening ATM.',
                'log_file'       => 'generate-daily-strategies.log',
                'last_log'       => $this->getLastLogSnippet('generate-daily-strategies.log'),
                'verified_value' => "{$todayPanelsCount} Panels ({$todayLegsCount} Strategy Legs) generated",
                'critical'       => true,
            ],
        ];

        // Intraday & EOD Jobs List
        $intradayJobs = [
            [
                'id'             => 'ohlc_1min',
                'name'           => '1-Minute OHLC Live Stream Collector',
                'schedule'       => 'Every 1 min (09:15 - 15:35)',
                'command'        => 'ohlc:collect-1min',
                'status'         => $ohlcStreamStatus,
                'status_label'   => $ohlcStreamLabel,
                'description'    => 'Polls Upstox market quotes every minute and aggregates live candle price flow.',
                'log_file'       => 'ohlc-1min.log',
                'last_log'       => $this->getLastLogSnippet('ohlc-1min.log'),
                'verified_value' => number_format($candlesTodayCount) . ' candles today' . ($latestOhlcTime ? " (Last: {$latestOhlcTime->format('h:i:s A')})" : ''),
            ],
            [
                'id'             => 'nifty50_stocks',
                'name'           => 'NIFTY 50 Constituent Stocks Sync',
                'schedule'       => 'Every 5 mins (09:16 - 15:30)',
                'command'        => 'ohlc:sync-nifty50-stocks',
                'status'         => $niftyStocksStatus,
                'status_label'   => $niftyStocksLabel,
                'description'    => 'Syncs 1-minute intraday candles for all 50 constituent stocks for weightage & breadth analytics.',
                'log_file'       => 'nifty50-stocks-sync.log',
                'last_log'       => $this->getLastLogSnippet('nifty50-stocks-sync.log'),
                'verified_value' => $niftyStocksLogTime ? 'Last run: ' . date('h:i A', $niftyStocksLogTime) : 'Pending',
            ],
            [
                'id'             => 'aggregate_5m',
                'name'           => 'Aggregate Daily 5-Minute Candles',
                'schedule'       => 'Weekdays at 15:36',
                'command'        => 'ohlc:aggregate-daily-5m',
                'status'         => $agg5mDoneToday ? 'success' : ($currentTime > '15:36' && $isWeekday ? 'warning' : 'pending'),
                'status_label'   => $agg5mDoneToday ? 'Completed today' : ($currentTime > '15:36' && $isWeekday ? 'Pending execution' : 'Scheduled at 15:36'),
                'description'    => 'Permanently aggregates 1m intraday candles into historical 5m OHLC dataset.',
                'log_file'       => 'ohlc-aggregate-daily-5m.log',
                'last_log'       => $this->getLastLogSnippet('ohlc-aggregate-daily-5m.log'),
                'verified_value' => $agg5mDoneToday ? 'Archived today' : 'Pending',
            ],
            [
                'id'             => 'archive_chains',
                'name'           => 'Option Chains Daily Archive',
                'schedule'       => 'Daily at 15:40',
                'command'        => 'option-chains:archive',
                'status'         => $archiveUpToDate ? 'success' : ($isMarketHoliday ? 'holiday' : ($currentTime > '15:40' && $isWeekday ? 'warning' : 'pending')),
                'status_label'   => $archiveDoneToday ? 'Archived today' : ($archiveUpToDate ? "Up to date (since {$previousTradingDate})" : ($isMarketHoliday ? "Next run: {$nextTradingLabel} · 15:40" : ($currentTime > '15:40' && $isWeekday ? 'Pending execution' : 'Scheduled at 15:40'))),
                'description'    => 'Moves high-frequency intraday option chains to historical cold storage.',
                'log_file'       => 'option-chains-archive.log',
                'last_log'       => $this->getLastLogSnippet('option-chains-archive.log'),
                'verified_value' => $archiveUpToDate ? 'Up to date' : 'Pending',
            ],
            [
                'id'             => 'nifty50_eod_5m',
                'name'           => 'Nifty 50 5m EOD Candles Sync',
                'schedule'       => 'Weekdays at 15:35',
                'command'        => 'ohlc:sync-nifty50',
                'status'         => $n50_5mDoneToday ? 'success' : ($currentTime > '15:35' && $isWeekday ? 'warning' : 'pending'),
                'status_label'   => $n50_5mDoneToday ? 'Synced today' : ($currentTime > '15:35' && $isWeekday ? 'Pending execution' : 'Scheduled at 15:35'),
                'description'    => 'Syncs official NIFTY 50 index 5-minute historical OHLC candles after market close.',
                'log_file'       => 'nifty50-5m-eod-sync.log',
                'last_log'       => $this->getLastLogSnippet('nifty50-5m-eod-sync.log'),
                'verified_value' => $n50_5mLogTime ? 'Last run: ' . date('d M h:i A', $n50_5mLogTime) : 'No log yet',
            ],
            [
                'id'             => 'banknifty_eod_5m',
                'name'           => 'Bank Nifty 5m EOD Candles Sync',
                'schedule'       => 'Weekdays at 15:35',
                'command'        => 'ohlc:sync-banknifty',
                'status'         => $bnf5mDoneToday ? 'success' : ($currentTime > '15:35' && $isWeekday ? 'warning' : 'pending'),
                'status_label'   => $bnf5mDoneToday ? 'Synced today' : ($currentTime > '15:35' && $isWeekday ? 'Pending execution' : 'Scheduled at 15:35'),
                'description'    => 'Syncs official BANK NIFTY index 5-minute historical OHLC candles after market close.',
                'log_file'       => 'banknifty-5m-eod-sync.log',
                'last_log'       => $this->getLastLogSnippet('banknifty-5m-eod-sync.log'),
                'verified_value' => $bnf5mLogTime ? 'Last run: ' . date('d M h:i A', $bnf5mLogTime) : 'No log yet',
            ],
            [
                'id'             => 'oi_5m_summary',
                'name'           => 'OI 5m Summary Builder (ALL Symbols)',
                'schedule'       => 'Weekdays at 15:35',
                'command'        => 'oi:build-5m-summary',
                'status'         => $oi5mDoneToday ? 'success' : ($currentTime > '15:35' && $isWeekday ? 'warning' : 'pending'),
                'status_label'   => $oi5mDoneToday ? 'Built today' : ($currentTime > '15:35' && $isWeekday ? 'Pending execution' : 'Scheduled at 15:35'),
                'description'    => 'Accumulates daily option_chains into fast oi_5m_summary table for NIFTY & BANKNIFTY.',
                'log_file'       => 'oi-5m-summary.log',
                'last_log'       => $this->getLastLogSnippet('oi-5m-summary.log'),
                'verified_value' => $oi5mLogTime ? 'Last run: ' . date('d M h:i A', $oi5mLogTime) : 'No log yet',
            ],
            [
                'id'             => 'market_pulse',
                'name'           => 'Market Pulse (News, Events & Alerts)',
                'schedule'       => 'Daily 08:30 / 13:00 / 18:30 · 1m Pre-Event',
                'command'        => 'market:collect-pulse',
                'status'         => $pulseDoneToday ? 'success' : ($currentTime > '08:30' ? 'warning' : 'pending'),
                'status_label'   => $pulseDoneToday ? 'Active today' : ($currentTime > '08:30' ? 'Pending execution' : 'Scheduled at 08:30'),
                'description'    => 'Collects global/India news, high-impact economic events, 08:45 briefing & 10m pre-event alerts.',
                'log_file'       => 'market-pulse.log',
                'last_log'       => $this->getLastLogSnippet('market-pulse.log'),
                'verified_value' => $pulseLogTime ? 'Last run: ' . date('d M h:i A', $pulseLogTime) : 'No log yet',
            ],
            [
                'id'             => 'fii_dii_flows',
                'name'           => 'FII / DII Cash & Flows Collector',
                'schedule'       => 'Weekdays at 08:35 & 19:30',
                'command'        => 'market:collect-fii-dii',
                'status'         => $fiiDiiDoneToday ? 'success' : ($currentTime > '08:35' && $isWeekday ? 'warning' : 'pending'),
                'status_label'   => $fiiDiiDoneToday ? 'Collected today' : ($currentTime > '08:35' && $isWeekday ? 'Pending execution' : 'Scheduled at 08:35'),
                'description'    => 'Fetches daily FII/DII flows from Upstox v2 into fii_dii_flows table.',
                'log_file'       => 'fii-dii.log',
                'last_log'       => $this->getLastLogSnippet('fii-dii.log'),
                'verified_value' => $fiiDiiLogTime ? 'Last run: ' . date('d M h:i A', $fiiDiiLogTime) : 'No log yet',
            ],
            [
                'id'             => 'premarket_outlook',
                'name'           => 'Pre-Market Outlook & EOD Evaluator',
                'schedule'       => 'Weekdays at 09:15 & 15:45',
                'command'        => 'premarket:generate-outlook',
                'status'         => $outlookDoneToday ? 'success' : ($currentTime > '09:15' && $isWeekday ? 'warning' : 'pending'),
                'status_label'   => $outlookDoneToday ? 'Updated today' : ($currentTime > '09:15' && $isWeekday ? 'Pending execution' : 'Scheduled at 09:15'),
                'description'    => 'Generates 09:15 market outlook and evaluates actual EOD moves at 15:45 IST.',
                'log_file'       => 'pre-market-outlook.log',
                'last_log'       => $this->getLastLogSnippet('pre-market-outlook.log'),
                'verified_value' => $outlookLogTime ? 'Last run: ' . date('d M h:i A', $outlookLogTime) : 'No log yet',
            ],
            [
                'id'             => 'auto_trade_backtest',
                'name'           => 'Auto-Trade V2 Daily Backtest Log',
                'schedule'       => 'Weekdays at 15:45',
                'command'        => 'trade:auto-engine-backtest',
                'status'         => $autoBacktestDoneToday ? 'success' : ($currentTime > '15:45' && $isWeekday ? 'warning' : 'pending'),
                'status_label'   => $autoBacktestDoneToday ? 'Completed today' : ($currentTime > '15:45' && $isWeekday ? 'Pending execution' : 'Scheduled at 15:45'),
                'description'    => 'Runs automated trading engine daily session backtest and performance logging.',
                'log_file'       => 'auto-trade-v2-daily.log',
                'last_log'       => $this->getLastLogSnippet('auto-trade-v2-daily.log'),
                'verified_value' => $autoBacktestLogTime ? 'Last run: ' . date('d M h:i A', $autoBacktestLogTime) : 'No log yet',
            ],
            [
                'id'             => 'orderflow_archive',
                'name'           => 'Order Flow & DOM 1m Archival (_history)',
                'schedule'       => 'Daily at 20:00 & 08:45 IST',
                'command'        => 'orderflow:archive-history',
                'status'         => $ofArchiveUpToDate ? 'success' : ($isMarketHoliday && $ofUnarchivedPast > 0 ? 'pending' : ($currentTime > '20:00' ? 'warning' : 'pending')),
                'status_label'   => $ofArchiveDoneToday ? 'Archived today' : ($ofArchiveUpToDate ? 'Up to date (0 unarchived)' : ($isMarketHoliday && $ofUnarchivedPast > 0 ? "Catch-up: {$ofUnarchivedPast} past-day rows unarchived" : ($currentTime > '20:00' ? 'Pending execution' : 'Scheduled at 20:00'))),
                'description'    => 'Moves completed NIFTY & BANKNIFTY 5m candles, session summaries, alerts & 1m DOM snapshots into *_history.',
                'log_file'       => 'orderflow-archive.log',
                'last_log'       => $this->getLastLogSnippet('orderflow-archive.log'),
                'verified_value' => "5m: {$ofLiveCandles}/{$ofHistCandles} | DOM1m: {$domLiveCount}/{$domHistCount} (BNF: {$bnfDomLiveCount})",
            ],
            [
                'id'             => 'future_5m_flow',
                'name'           => 'Futures 5m Flow Candles Sync',
                'schedule'       => 'Every 5m (09:15 - 15:35) · EOD 15:56',
                'command'        => 'future-flow:sync',
                'status'         => ($ffTodayCount = Schema::hasTable('future_5m_flow_candles') ? DB::table('future_5m_flow_candles')->whereDate('trade_date', $today)->count() : 0) > 0
                    ? 'success'
                    : ($isMarketHoliday ? 'holiday' : ($currentTime >= '09:20' && $isWeekday ? 'warning' : 'pending')),
                'status_label'   => $ffTodayCount > 0
                    ? "{$ffTodayCount} bars synced today"
                    : ($isMarketHoliday ? "Next run: {$nextTradingLabel}" : 'Pending execution'),
                'description'    => 'Server-side 5m futures flow candles (zero browser dependency) powering Story Matrix, Trend Level Lab & Switchboard.',
                'log_file'       => 'future-flow-sync.log',
                'last_log'       => $this->getLastLogSnippet('future-flow-sync.log'),
                'verified_value' => $ffTodayCount > 0
                    ? "{$ffTodayCount} bars for {$today}"
                    : ('0 today · Last: ' . ((Schema::hasTable('future_5m_flow_candles') ? DB::table('future_5m_flow_candles')->max('trade_date') : null) ?: 'none')),
            ],
            [
                'id'             => 'market_story_5m',
                'name'           => 'Market Story 5m Snapshots',
                'schedule'       => 'Intraday 5m (09:15 - 15:30)',
                'command'        => 'story:backfill-5m',
                'status'         => ($msTodayCount = Schema::hasTable('market_story_5m_snapshots') ? DB::table('market_story_5m_snapshots')->whereDate('trade_date', $today)->count() : 0) > 0
                    ? 'success'
                    : ($isMarketHoliday ? 'holiday' : ($currentTime >= '09:25' && $isWeekday ? 'warning' : 'pending')),
                'status_label'   => $msTodayCount > 0
                    ? "{$msTodayCount} snapshots today"
                    : ($isMarketHoliday ? "Next run: {$nextTradingLabel}" : 'Missing today'),
                'description'    => '5-minute 50-factor Market Story Matrix snapshots powering regime tracking and Switchboard fallbacks.',
                'log_file'       => null,
                'last_log'       => null,
                'verified_value' => $msTodayCount > 0
                    ? "{$msTodayCount} snapshots for {$today}"
                    : ('0 today · Last: ' . ((Schema::hasTable('market_story_5m_snapshots') ? DB::table('market_story_5m_snapshots')->max('trade_date') : null) ?: 'none')),
            ],
            [
                'id'             => 'vp_shape_5m',
                'name'           => 'Volume Profile Shape 5m Snapshots',
                'schedule'       => 'Intraday 5m (09:15 - 15:30)',
                'command'        => 'vp:shape-5m',
                'status'         => ($vpTodayCount = Schema::hasTable('volume_profile_shape_snapshots') ? DB::table('volume_profile_shape_snapshots')->whereDate('trade_date', $today)->count() : 0) > 0
                    ? 'success'
                    : ($isMarketHoliday ? 'holiday' : ($currentTime >= '09:25' && $isWeekday ? 'warning' : 'pending')),
                'status_label'   => $vpTodayCount > 0
                    ? "{$vpTodayCount} profiles today"
                    : ($isMarketHoliday ? "Next run: {$nextTradingLabel}" : 'Missing today'),
                'description'    => '5-minute POC, VAH, VAL, VWAP & profile shape snapshots used by VD Profile and Switchboard.',
                'log_file'       => null,
                'last_log'       => null,
                'verified_value' => $vpTodayCount > 0
                    ? "{$vpTodayCount} profiles for {$today}"
                    : ('0 today · Last: ' . ((Schema::hasTable('volume_profile_shape_snapshots') ? DB::table('volume_profile_shape_snapshots')->max('trade_date') : null) ?: 'none')),
            ],
        ];

        // Lightweight health scan: check last 4KB of each job log for fatal errors + check stuck schedule locks
        $annotateJobErrors = function (array $jobs): array {
            return array_map(function (array $job) {
                if (($job['status'] ?? '') === 'holiday' || empty($job['log_file'])) {
                    return $job;
                }
                $err = $this->scanLogTailForError($job['log_file']);
                if ($err) {
                    $job['status'] = 'warning';
                    $job['status_label'] = 'Error in log — ' . $err['fix_hint'];
                    $job['verified_value'] = trim(($job['verified_value'] ?? '') . ' | ERR: ' . $err['error_line']);
                }
                return $job;
            }, $jobs);
        };
        $preMarketJobs = $annotateJobErrors($preMarketJobs);
        $intradayJobs = $annotateJobErrors($intradayJobs);

        // Surface any active stuck schedule mutex locks (>15m old) in Attention & Pending Queue
        try {
            if (Schema::hasTable('cache_locks')) {
                $stuckLocks = DB::table('cache_locks')
                    ->where('key', 'like', '%schedule-%')
                    ->where('expiration', '>', time())
                    ->count();
                if ($stuckLocks > 0) {
                    array_unshift($intradayJobs, [
                        'id'             => 'stuck_schedule_locks',
                        'name'           => "Stuck Scheduler Locks ({$stuckLocks} active)",
                        'schedule'       => 'Health Check',
                        'command'        => 'app:run-trading-pipeline',
                        'status'         => 'warning',
                        'status_label'   => 'Active mutex lock detected — use Clear Locks if a job stopped updating',
                        'description'    => 'A withoutOverlapping() lock is currently held. If no artisan process is running, clear stuck locks from the Command Center.',
                        'log_file'       => null,
                        'last_log'       => null,
                        'verified_value' => "{$stuckLocks} lock(s) in cache_locks",
                    ]);
                }
            }
        } catch (\Throwable $e) {}

        // Mark market-day-only jobs as 'holiday' on weekends/NSE holidays with explicit next run date
        $dailyOnlyJobIds = ['market_pulse', 'orderflow_archive', 'instruments'];
        if ($isMarketHoliday) {
            $preMarketJobs = array_map(function ($job) use ($dailyOnlyJobIds, $nextTradingLabel) {
                if (!in_array($job['id'], $dailyOnlyJobIds, true) && $job['status'] !== 'success') {
                    $job['status'] = 'holiday';
                    $job['status_label'] = "Next run: {$nextTradingLabel} · {$job['time']}";
                }
                return $job;
            }, $preMarketJobs);

            $intradayJobs = array_map(function ($job) use ($dailyOnlyJobIds, $nextTradingLabel) {
                if (!in_array($job['id'], $dailyOnlyJobIds, true) && $job['status'] !== 'success') {
                    $job['status'] = 'holiday';
                    $job['status_label'] = "Next run: {$nextTradingLabel} · {$job['schedule']}";
                }
                return $job;
            }, $intradayJobs);
        }

        // Overall Health Assessment
        $preMarketCriticalTotal = count(array_filter($preMarketJobs, fn($j) => $j['critical']));
        $preMarketSuccessCount = count(array_filter($preMarketJobs, fn($j) => $j['critical'] && $j['status'] === 'success'));
        $missedCriticalJobs = array_filter($preMarketJobs, fn($j) => $j['critical'] && $j['status'] === 'danger');
        $preMarketAllReady = $isMarketHoliday ? true : ($preMarketSuccessCount === $preMarketCriticalTotal);

        // Dependent Pages Readiness Matrix
        $pageReadiness = [
            [
                'name'        => 'Order Flow Cockpit & Strategies',
                'route'       => 'order-flow-depth.index',
                'category'    => 'Trading Cockpit',
                'is_ready'    => ($todayPanelsCount > 0 && $hasIndexOpen),
                'reason'      => ($todayPanelsCount > 0 && $hasIndexOpen)
                    ? '12 Strategy Panels and ATM discovery ready.'
                    : 'Missing today\'s ATM discovery or strategy panels generation.',
                'fix_command' => 'trading:generate-daily-strategies',
            ],
            [
                'name'        => 'Live Strike Chart & Delta Neutral',
                'route'       => 'live.strike.chart',
                'category'    => 'Monitors',
                'is_ready'    => ($expiriesStatus === 'success' && $hasIndexOpen),
                'reason'      => ($expiriesStatus === 'success' && $hasIndexOpen)
                    ? 'Active expiry identified with live strike mapping.'
                    : 'Missing active expiry date or ATM strike discovery.',
                'fix_command' => 'trend:update-index-open',
            ],
            [
                'name'        => 'Daily Trend & Earth Levels',
                'route'       => 'trend.index',
                'category'    => 'Trend & Levels',
                'is_ready'    => ($dailyTrendCount > 0 && $hasIndexOpen),
                'reason'      => ($dailyTrendCount > 0 && $hasIndexOpen)
                    ? 'Earth High, Earth Low, and ATM Resistance/Support active.'
                    : 'Missing index open or earth value in daily_trend.',
                'fix_command' => 'trend:update-index-open',
            ],
            [
                'name'        => 'HLC & Mid-Point Analysis',
                'route'       => 'hlc.index',
                'category'    => 'Trend & Levels',
                'is_ready'    => ($dailyTrendCount > 0),
                'reason'      => ($dailyTrendCount > 0)
                    ? 'Calculated from yesterday\'s OHLC.'
                    : 'Previous day OHLC not populated in daily_trend.',
                'fix_command' => 'trend:populate-daily',
            ],
            [
                'name'        => 'Option Chain View & Trending OI',
                'route'       => 'option-chain-view',
                'category'    => 'Option Analytics',
                'is_ready'    => ($expiriesStatus === 'success' && $instrumentsCount >= 5000),
                'reason'      => ($expiriesStatus === 'success' && $instrumentsCount >= 5000)
                    ? 'Instruments catalog & current weekly expiry linked.'
                    : 'Expiries or instrument definitions incomplete.',
                'fix_command' => 'expiries:update-benchmarks',
            ],
            [
                'name'        => 'NIFTY Weightage & Breadth Matrix',
                'route'       => 'nifty.weightage.monitor',
                'category'    => 'Market Breadth',
                'is_ready'    => ($candlesTodayCount > 0 || $niftyStocksStatus === 'success'),
                'reason'      => ($candlesTodayCount > 0 || $niftyStocksStatus === 'success')
                    ? '1m constituent candle sync active.'
                    : 'Constituent stock candles not streaming yet.',
                'fix_command' => 'ohlc:sync-nifty50-stocks',
            ],
            [
                'name'        => 'Bank Nifty 30-Depth & MTF V2',
                'route'       => 'banknifty-order-flow-depth.index',
                'category'    => 'Bank Nifty',
                'is_ready'    => ($expiriesStatus === 'success' && $currentBankNiftyOpt !== null),
                'reason'      => ($expiriesStatus === 'success' && $currentBankNiftyOpt !== null)
                    ? "BNF active expiry {$currentBankNiftyOpt->expiry_date} · DOM1m rows: {$bnfDomLiveCount}."
                    : 'Missing active BANKNIFTY expiry in nse_expiries.',
                'fix_command' => 'ohlc:sync-banknifty',
            ],
            [
                'name'        => 'DOM 30 Feature Research Lab',
                'route'       => 'order-flow-depth.feature-lab',
                'category'    => 'Labs',
                'is_ready'    => ($domLiveCount > 0 || $domHistCount > 0),
                'reason'      => "DOM 1m Live: {$domLiveCount} | History: {$domHistCount} (Expanded cols populate on live sessions).",
                'fix_command' => 'orderflow:archive-history',
            ],
        ];

        // Weekly / Post-Expiry Historical Sync Jobs
        $historyPipelineLog = storage_path('logs/history-sync-pipeline.log');
        $historyPipelineLogTime = File::exists($historyPipelineLog) ? File::lastModified($historyPipelineLog) : null;
        $pendingOptExpiries = 0;
        $pendingFutExpiries = 0;
        $latestSyncedOptExpiry = null;
        $latestSyncedFutExpiry = null;

        if (Schema::hasTable('expired_expiries') && Schema::hasTable('expired_ohlc')) {
            try {
                $pendingOptExpiries = DB::table('expired_expiries')
                    ->where('underlying_instrument_key', 'NSE_INDEX|Nifty 50')
                    ->where('instrument_type', 'OPT')
                    ->whereDate('expiry_date', '<=', $today)
                    ->whereNotExists(function ($q) {
                        $q->select(DB::raw(1))
                            ->from('expired_ohlc')
                            ->where('expired_ohlc.underlying_symbol', 'NIFTY')
                            ->whereIn('expired_ohlc.instrument_type', ['CE', 'PE'])
                            ->where('expired_ohlc.interval', 'day')
                            ->whereColumn('expired_ohlc.expiry', 'expired_expiries.expiry_date');
                    })
                    ->count();

                $pendingFutExpiries = DB::table('expired_expiries')
                    ->where('underlying_instrument_key', 'NSE_INDEX|Nifty 50')
                    ->where('instrument_type', 'FUT')
                    ->whereDate('expiry_date', '<=', $today)
                    ->whereNotExists(function ($q) {
                        $q->select(DB::raw(1))
                            ->from('expired_ohlc')
                            ->where('expired_ohlc.underlying_symbol', 'NIFTY')
                            ->where('expired_ohlc.instrument_type', 'FUT')
                            ->where('expired_ohlc.interval', 'day')
                            ->whereColumn('expired_ohlc.expiry', 'expired_expiries.expiry_date');
                    })
                    ->count();

                $latestSyncedOptExpiry = DB::table('expired_ohlc')
                    ->where('underlying_symbol', 'NIFTY')
                    ->whereIn('instrument_type', ['CE', 'PE'])
                    ->where('interval', 'day')
                    ->max('expiry');

                $latestSyncedFutExpiry = DB::table('expired_ohlc')
                    ->where('underlying_symbol', 'NIFTY')
                    ->where('instrument_type', 'FUT')
                    ->where('interval', 'day')
                    ->max('expiry');
            } catch (\Throwable $e) {
                // Keep dashboard resilient if tables are temporarily unavailable
            }
        }

        $totalPendingExpiries = $pendingOptExpiries + $pendingFutExpiries;
        $weeklyJobs = [
            [
                'id'             => 'history_sync_pipeline',
                'name'           => 'NIFTY History Sync Pipeline (All-in-One)',
                'schedule'       => 'Weekly / After Expiry (OPT & FUT)',
                'command'        => 'upstox:sync-history-pipeline',
                'status'         => $totalPendingExpiries === 0 ? 'success' : 'warning',
                'status_label'   => $totalPendingExpiries === 0
                    ? 'All past expiries synced'
                    : "{$pendingOptExpiries} OPT & {$pendingFutExpiries} FUT pending",
                'description'    => 'Runs expiries sync, future expiries, expired contracts, index & option OHLC, index gap, ATM day data, expired futures & OHLC, and ohlc:update-buildup in strict sequence.',
                'log_file'       => 'history-sync-pipeline.log',
                'last_log'       => $this->getLastLogSnippet('history-sync-pipeline.log'),
                'verified_value' => 'OPT: ' . ($latestSyncedOptExpiry ?: 'N/A') . ' | FUT: ' . ($latestSyncedFutExpiry ?: 'N/A') . ($historyPipelineLogTime ? ' · Last run: ' . date('d M h:i A', $historyPipelineLogTime) : ''),
                'pending_opt'    => $pendingOptExpiries,
                'pending_fut'    => $pendingFutExpiries,
            ],
        ];

        // Check for active/stale scheduler mutex locks
        $stuckLocks = $this->getScheduleLocks();

        // Live Operational Health & Downtime Incident History (separate from trade unified_alert_logs)
        $opsHealth = $this->gatherOpsHealthAndIncidents($now, $today, $isTradingDay, $isMarketHoliday);

        // OneDrive Live Data Backup Status (3-day rolling)
        $backupBaseDir = rtrim((string) env('BACKUP_ONEDRIVE_PATH', 'D:\\OneDrive - Buffercode\\0iohlc\\db-backup'), '\\/');
        $backupRetentionDays = max(1, (int) env('BACKUP_RETENTION_DAYS', 3));
        $backupDailyAt = (string) env('BACKUP_DAILY_AT', '17:00');
        $backupDirs = [];
        $latestBackupManifest = null;
        $totalBackupGb = 0.0;
        if (File::isDirectory($backupBaseDir)) {
            $dirs = [];
            foreach (File::directories($backupBaseDir) as $dir) {
                $name = basename($dir);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $name)) {
                    $dirs[$name] = $dir;
                }
            }
            krsort($dirs);
            foreach ($dirs as $name => $dir) {
                $manifestPath = $dir . DIRECTORY_SEPARATOR . 'manifest.json';
                $manifest = File::exists($manifestPath) ? json_decode(File::get($manifestPath), true) : null;
                $sizeMb = $manifest['compressed_mb'] ?? 0;
                $totalBackupGb += ($sizeMb / 1024);
                $backupDirs[] = [
                    'date' => $name,
                    'scope' => $manifest['scope'] ?? 'unknown',
                    'file' => $manifest['file'] ?? null,
                    'compressed_mb' => $sizeMb,
                    'raw_mb' => $manifest['raw_mb'] ?? 0,
                    'table_count' => $manifest['table_count'] ?? 0,
                    'duration_sec' => $manifest['duration_sec'] ?? 0,
                    'timestamp' => $manifest['timestamp'] ?? null,
                ];
                if ($latestBackupManifest === null && $manifest) {
                    $latestBackupManifest = $manifest;
                }
            }
        }
        $backupDoneToday = !empty($backupDirs) && $backupDirs[0]['date'] === $today;
        $backupStatus = [
            'base_dir' => $backupBaseDir,
            'retention_days' => $backupRetentionDays,
            'daily_at' => $backupDailyAt,
            'retained_count' => count($backupDirs),
            'total_gb' => round($totalBackupGb, 2),
            'done_today' => $backupDoneToday,
            'latest' => $latestBackupManifest,
            'backups' => $backupDirs,
            'log_file' => 'live-backup.log',
        ];

        return [
            'now'                    => $now,
            'today'                  => $today,
            'currentTime'            => $currentTime,
            'isWeekday'              => $isWeekday,
            'isTradingDay'           => $isTradingDay,
            'isMarketHoliday'        => $isMarketHoliday,
            'nextTradingDate'        => $nextTradingDate,
            'nextTradingLabel'       => $nextTradingLabel,
            'nextTradingFull'        => $nextTradingFull,
            'session'                => $session,
            'sessionLabel'           => $sessionLabel,
            'sessionColor'           => $sessionColor,
            'currentTradingDate'     => $currentTradingDate,
            'previousTradingDate'    => $previousTradingDate,
            'stuckLocks'             => $stuckLocks,
            'hasStuckLocks'          => !empty($stuckLocks),
            'opsHealth'              => $opsHealth,
            'recentIncidents'        => $opsHealth['incidents'],
            'backupStatus'           => $backupStatus,
            'preMarketJobs'          => $preMarketJobs,
            'intradayJobs'           => $intradayJobs,
            'weeklyJobs'             => $weeklyJobs,
            'preMarketCriticalTotal' => $preMarketCriticalTotal,
            'preMarketSuccessCount'  => $preMarketSuccessCount,
            'missedCriticalJobs'     => $missedCriticalJobs,
            'preMarketAllReady'      => $preMarketAllReady,
            'pageReadiness'          => $pageReadiness,
            'allowedCommands'        => $this->allowedCommands,
            'metrics'                => [
                'instrumentsCount'     => $instrumentsCount,
                'expiriesCount'        => $totalExpiries,
                'currentExpiry'        => $currentNiftyOpt ? $currentNiftyOpt->expiry_date : 'N/A',
                'previousOhlcCount'    => $previousDayOhlcCount,
                'dailyTrendCount'      => $dailyTrendCount,
                'niftyOpen'            => $indexOpenPrice,
                'atmStrike'            => $atmIndexOpen,
                'earthHigh'            => $earthHigh,
                'earthLow'             => $earthLow,
                'panelsCount'          => $todayPanelsCount,
                'legsCount'            => $todayLegsCount,
                'candlesCount'         => $candlesTodayCount,
                'latestCandleTime'     => $latestOhlcTime ? $latestOhlcTime->format('h:i:s A') : 'N/A',
            ],
        ];
    }

    /**
     * Gather live feed daemon health and recent operational downtime/recovery incidents.
     * Kept strictly separate from trade-related unified_alert_logs.
     */
    protected function gatherOpsHealthAndIncidents(Carbon $now, string $today, bool $isTradingDay, bool $isMarketHoliday): array
    {
        $mins = ($now->hour * 60) + $now->minute;
        $isMarketHours = $isTradingDay && ($mins >= (9 * 60 + 16) && $mins <= (15 * 60 + 26));

        $daemons = [];
        $anyDown = false;

        foreach (['NIFTY', 'BANKNIFTY'] as $sym) {
            $tickAgeSec = null;
            $domAgeSec = null;
            $lastTickTime = null;
            $lastLtp = null;
            $isFrozen = false;

            try {
                if (Schema::hasTable('order_flow_traded_volumes')) {
                    $tRow = DB::table('order_flow_traded_volumes')
                        ->where('trade_date', $today)
                        ->where('symbol', $sym)
                        ->where('source', 'HEADLESS_DAEMON')
                        ->orderByDesc('id')
                        ->first(['trade_time', 'price']);
                    if ($tRow) {
                        $lastTickTime = substr((string) $tRow->trade_time, 0, 8);
                        $lastLtp = (float) $tRow->price;
                        $tickCarbon = Carbon::createFromFormat('Y-m-d H:i:s', "{$today} {$lastTickTime}", 'Asia/Kolkata');
                        $tickAgeSec = max(0, (int) $tickCarbon->diffInSeconds($now, false));
                    }
                }

                if (Schema::hasTable('order_flow_dom_snapshots_1m')) {
                    $recentDom = DB::table('order_flow_dom_snapshots_1m')
                        ->where('trade_date', $today)
                        ->where('symbol', $sym)
                        ->where('source', 'HEADLESS_DAEMON')
                        ->orderByDesc('minute_time')
                        ->limit(3)
                        ->get(['ltp', 'vtt', 'updated_at']);
                    if ($recentDom->isNotEmpty()) {
                        $latest = $recentDom->first();
                        $lastLtp = $lastLtp ?? (float) $latest->ltp;
                        if (!empty($latest->updated_at)) {
                            $uCarbon = Carbon::parse((string) $latest->updated_at, 'Asia/Kolkata');
                            $domAgeSec = max(0, (int) $uCarbon->diffInSeconds($now, false));
                        }
                        if ($recentDom->count() >= 3 && $recentDom->pluck('vtt')->unique()->count() === 1 && $recentDom->pluck('ltp')->unique()->count() === 1) {
                            $isFrozen = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Non-fatal
            }

            $staleThreshold = ($sym === 'BANKNIFTY') ? 240 : 90;
            $domIsFresh = ($domAgeSec !== null && $domAgeSec < 120);
            $effectiveAge = ($sym === 'BANKNIFTY' && $domIsFresh && $tickAgeSec !== null)
                ? min($tickAgeSec, $domAgeSec)
                : ($tickAgeSec !== null ? $tickAgeSec : $domAgeSec);
            $frozenAlert = ($sym === 'BANKNIFTY') ? ($isFrozen && !$domIsFresh) : $isFrozen;
            $isStale = $isMarketHours && ($effectiveAge === null || $effectiveAge >= $staleThreshold || $frozenAlert);
            if ($isStale) {
                $anyDown = true;
            }

            $status = $isMarketHoliday ? 'MARKET_HOLIDAY' : (!$isMarketHours ? 'MARKET_CLOSED' : ($isStale ? ($isFrozen ? 'FROZEN' : 'STALE') : 'HEALTHY'));

            $daemons[$sym] = [
                'symbol'         => $sym,
                'status'         => $status,
                'is_stale'       => $isStale,
                'is_frozen'      => $isFrozen,
                'last_tick_time' => $lastTickTime,
                'tick_age_sec'   => $tickAgeSec,
                'dom_age_sec'    => $domAgeSec,
                'last_ltp'       => $lastLtp,
            ];
        }

        $incidents = collect();
        $openCount = 0;
        $todayRecoveredCount = 0;
        $todayDowntimeSec = 0;

        try {
            if (Schema::hasTable('system_status_incidents')) {
                $incidents = \App\Models\SystemStatusIncident::query()
                    ->orderByRaw("CASE WHEN status = 'DOWN' THEN 0 ELSE 1 END ASC")
                    ->orderByDesc('started_at')
                    ->limit(15)
                    ->get();

                $openCount = \App\Models\SystemStatusIncident::query()
                    ->where('status', 'DOWN')
                    ->count();

                $todayRecoveredCount = \App\Models\SystemStatusIncident::query()
                    ->where('status', 'RECOVERED')
                    ->where('started_at', '>=', "{$today} 00:00:00")
                    ->count();

                $todayDowntimeSec = (int) \App\Models\SystemStatusIncident::query()
                    ->where('started_at', '>=', "{$today} 00:00:00")
                    ->sum('duration_sec');
            }
        } catch (\Throwable $e) {
            // Non-fatal
        }

        return [
            'is_market_hours'       => $isMarketHours,
            'is_market_holiday'     => $isMarketHoliday,
            'all_healthy'           => !$anyDown && $openCount === 0,
            'any_down'              => $anyDown || $openCount > 0,
            'daemons'               => $daemons,
            'open_count'            => $openCount,
            'today_recovered_count' => $todayRecoveredCount,
            'today_downtime_sec'    => $todayDowntimeSec,
            'incidents'             => $incidents,
        ];
    }

    /**
     * Efficiently read the last N lines of a file
     */
    protected function tailFile(string $filePath, int $lines = 10): array
    {
        if (!File::exists($filePath)) {
            return [];
        }

        $f = fopen($filePath, 'rb');
        if (!$f) {
            return [];
        }

        $buffer = '';
        $chunkSize = 4096;
        fseek($f, 0, SEEK_END);
        $fileSize = ftell($f);
        $pointer = $fileSize;

        $lineCount = 0;
        $output = '';

        while ($pointer > 0 && $lineCount <= $lines) {
            $readSize = min($chunkSize, $pointer);
            $pointer -= $readSize;
            fseek($f, $pointer);
            $chunk = fread($f, $readSize);
            $output = $chunk . $output;
            $lineCount = substr_count($output, "\n");
        }

        fclose($f);

        $allLines = explode("\n", trim($output));
        return array_slice($allLines, -$lines);
    }

    /**
     * Return a short snippet of the last 3-4 lines from a log file
     */
    protected function getLastLogSnippet(string $filename, int $lines = 4): string
    {
        $path = storage_path('logs/' . $filename);
        if (!File::exists($path)) {
            return 'No log file generated yet';
        }

        $tail = $this->tailFile($path, $lines);
        if (empty($tail)) {
            return 'Log is empty';
        }

        return implode("\n", array_filter(array_map('trim', $tail)));
    }

    /**
     * Inspect cache_locks table to detect any stuck schedule mutex locks
     */
    protected function getScheduleLocks(): array
    {
        try {
            $now = time();

            // Clean up already-expired schedule locks so they aren't reported as active
            DB::table('cache_locks')
                ->where('key', 'like', '%schedule%')
                ->where('expiration', '<=', $now)
                ->delete();

            $locks = DB::table('cache_locks')
                ->where('key', 'like', '%schedule%')
                ->where('expiration', '>', $now)
                ->get();

            if ($locks->isEmpty()) {
                return [];
            }

            // Map schedule events to commands using mutex names
            $schedule = app(\Illuminate\Console\Scheduling\Schedule::class);
            $eventMap = [];
            foreach ($schedule->events() as $event) {
                $cmd = $event->command;
                if (preg_match('/artisan"?\s+([a-zA-Z0-9\:\-_]+)/', $cmd, $matches)) {
                    $cmd = $matches[1];
                }
                $eventMap[$event->mutexName()] = $cmd;
            }

            $result = [];
            foreach ($locks as $lock) {
                $matchedCommand = null;
                foreach ($eventMap as $mutexName => $cmd) {
                    if (str_contains($lock->key, $mutexName)) {
                        $matchedCommand = $cmd;
                        break;
                    }
                }

                $result[] = [
                    'key'                => $lock->key,
                    'owner'              => $lock->owner,
                    'expiration'         => $lock->expiration,
                    'expires_in_seconds' => max(0, $lock->expiration - $now),
                    'expires_at_human'   => date('d M Y, h:i:s A', $lock->expiration),
                    'command'            => $matchedCommand ?: 'Scheduled Task',
                ];
            }

            return $result;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ultra-lightweight scan of only the last 4KB of a cron log file for fatal error signatures.
     * Never loads full log files into memory.
     */
    private function scanLogTailForError(string $logFile): ?array
    {
        $path = storage_path('logs/' . basename($logFile));
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        // Only flag errors written today (ignore stale past-day errors)
        if (date('Y-m-d', (int) @filemtime($path)) !== date('Y-m-d')) {
            return null;
        }

        $size = (int) @filesize($path);
        if ($size <= 0) {
            return null;
        }

        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return null;
        }
        $readLen = min(4096, $size);
        @fseek($fh, -$readLen, SEEK_END);
        $tail = (string) @fread($fh, $readLen);
        @fclose($fh);

        $patterns = [
            '/Token expired|401 Unauthorized|UDAPI100050/i' => 'Refresh Upstox token',
            '/SQLSTATE|QueryException/i'                    => 'Check DB query/migration',
            '/cURL error|Connection timed out|Could not resolve/i' => 'Network/API timeout — retry job',
            '/Fatal error|Uncaught|ErrorException|TypeError/i'     => 'Inspect View Log & fix exception',
            '/Permission denied/i'                          => 'Check storage/log permissions',
        ];

        $lines = preg_split('/\r\n|\r|\n/', trim($tail)) ?: [];
        foreach (array_reverse($lines) as $line) {
            $trim = trim($line);
            if ($trim === '') {
                continue;
            }
            foreach ($patterns as $regex => $hint) {
                if (preg_match($regex, $trim)) {
                    return [
                        'error_line' => mb_substr($trim, 0, 110),
                        'fix_hint'   => $hint,
                    ];
                }
            }
        }
        return null;
    }
}
