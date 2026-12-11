<?php

namespace App\Console\Commands;

use App\Models\ExpiredExpiry;
use App\Services\UpstoxExpiredService;
use App\Services\UpstoxHistoryService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncHistoryPipeline extends Command
{
    protected $signature = 'upstox:sync-history-pipeline
                            {--expiry= : Comma-separated OPT expiry dates YYYY-MM-DD (e.g. 2026-08-11,2026-08-18)}
                            {--after= : Process OPT expiries strictly after this date (YYYY-MM-DD); combine with --pending to skip already-synced}
                            {--fut-expiry= : Comma-separated FUT expiry dates YYYY-MM-DD (e.g. 2026-07-28,2026-08-25)}
                            {--fut-from= : Process FUT expiries on or after this date (YYYY-MM-DD); combine with --pending to skip already-synced}
                            {--pending : Only include OPT/FUT expiries not yet present in expired_ohlc}
                            {--token= : Optional Upstox access token override}
                            {--with-3m-buildup : Also run ohlc:update-buildup for 3minute interval}
                            {--no-5m : Skip 5-minute option candles}
                            {--no-3m : Skip 3-minute option candles}
                            {--cooldown=20 : Seconds to pause between expiries to respect API rate limits}
                            {--dry-run : Show the resolved execution plan without running}';

    protected $description = 'Run the complete NIFTY history sync pipeline (expiries, contracts, index/option/future OHLC, gap, ATM day data, buildup) in strict sequence';

    public function handle(
        UpstoxExpiredService $expiredService,
        UpstoxHistoryService $historyService
    ): int {
        $tokenOpt = $this->option('token');
        if ($tokenOpt) {
            $token = trim((string) $tokenOpt);
            config(['services.upstox.access_token' => $token]);
            $expiredService->setToken($token);
            $historyService->setToken($token);
        }

        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun) {
            $this->info('Validating Upstox access token...');
            if (! $expiredService->validateToken()) {
                $this->error('Upstox access token is missing or expired. Pass --token=... or update config/services.php.');
                return self::FAILURE;
            }
            $this->info('Token is valid.');

            // Step 1 & 2: Sync expiries and verified monthly FUT expiries
            if (! $this->runStep('upstox:sync-nifty-expiries')) {
                return self::FAILURE;
            }
            if (! $this->runStep('expired-expiries:create-fut', ['--cleanup' => true])) {
                return self::FAILURE;
            }
        }

        // Resolve target OPT expiries
        $optExpiries = $this->resolveOptExpiries();
        if ($optExpiries === null) {
            return self::FAILURE;
        }

        // Resolve target FUT expiries
        $futExpiries = $this->resolveFutExpiries($optExpiries);
        if ($futExpiries === null) {
            return self::FAILURE;
        }

        if (empty($optExpiries) && empty($futExpiries)) {
            $this->info('No pending OPT or FUT expiries to process.');
            return self::SUCCESS;
        }

        // Build per-expiry ranges
        $optJobs = [];
        foreach ($optExpiries as $expiryDate) {
            $from = $this->resolvePreviousOptExpiry($expiryDate);
            $optJobs[] = [
                'expiry' => $expiryDate,
                'from'   => $from,
                'to'     => $expiryDate,
            ];
        }

        $futJobs = [];
        foreach ($futExpiries as $futDate) {
            $from = $this->resolvePreviousFutExpiry($futDate);
            $futJobs[] = [
                'expiry' => $futDate,
                'from'   => $from,
                'to'     => $futDate,
            ];
        }

        $this->displayPlan($optJobs, $futJobs);

        if ($dryRun) {
            $this->warn('Dry run enabled — no commands executed.');
            return self::SUCCESS;
        }

        // Ensure nse_working_days is populated for all years in the target range
        $allDates = array_merge(
            array_column($optJobs, 'from'),
            array_column($optJobs, 'to'),
            array_column($futJobs, 'from'),
            array_column($futJobs, 'to')
        );
        $this->ensureWorkingDaysForDates($allDates);

        // Execute OPT pipeline per expiry in chronological order
        $cooldown  = max(0, (int) $this->option('cooldown'));
        $optCount  = count($optJobs);

        foreach ($optJobs as $index => $job) {
            $expiry = $job['expiry'];
            $from   = $job['from'];
            $to     = $job['to'];

            $this->newLine();
            $this->info("=== Processing OPT Expiry {$expiry} ({$from} -> {$to}) ===");

            if (! $this->runStep('upstox:sync-nifty-expired-contracts', ['--expiry' => $expiry])) {
                return self::FAILURE;
            }

            if (! $this->runStep('upstox:sync-nifty-index-ohlc', ['from' => $from, 'to' => $to])) {
                return self::FAILURE;
            }

            $optOhlcArgs = [
                'from'     => $from,
                'to'       => $to,
                '--expiry' => $expiry,
            ];
            if ($this->option('no-5m')) {
                $optOhlcArgs['--no-5m'] = true;
            }
            if ($this->option('no-3m')) {
                $optOhlcArgs['--no-3m'] = true;
            }

            if (! $this->runStep('upstox:sync-nifty-option-ohlc', $optOhlcArgs)) {
                return self::FAILURE;
            }

            if (! $this->runStep('index-gap:generate', ['--from' => $from, '--to' => $to])) {
                return self::FAILURE;
            }

            if (! $this->runStep('nse:generate-atm-day-data', ['--from' => $from, '--to' => $to])) {
                return self::FAILURE;
            }

            if ($cooldown > 0 && $index < $optCount - 1) {
                $this->line("Cooling down {$cooldown}s before next expiry...");
                sleep($cooldown);
            }
        }

        // Execute FUT pipeline per monthly expiry in chronological order
        foreach ($futJobs as $job) {
            $futExpiry = $job['expiry'];
            $this->newLine();
            $this->info("=== Processing FUT Expiry {$futExpiry} ({$job['from']} -> {$job['to']}) ===");

            if (! $this->runStep('upstox:sync-expired-futures-to-options', ['--expiry' => $futExpiry])) {
                return self::FAILURE;
            }

            if (! $this->runStep('upstox:sync-expired-future-ohlc', ['--expiry' => $futExpiry])) {
                return self::FAILURE;
            }
        }

        // Execute buildup calculation once across the full combined date range
        if (! empty($allDates)) {
            $buildupFrom = min($allDates);
            $buildupTo   = max($allDates);

            $this->newLine();
            $this->info("=== Updating Build-Up ({$buildupFrom} -> {$buildupTo}) ===");

            if (! $this->runStep('ohlc:update-buildup', ['from' => $buildupFrom, 'to' => $buildupTo])) {
                return self::FAILURE;
            }

            if ($this->option('with-3m-buildup')) {
                if (! $this->runStep('ohlc:update-buildup', [
                    'from'       => $buildupFrom,
                    'to'         => $buildupTo,
                    '--interval' => '3minute',
                ])) {
                    return self::FAILURE;
                }
            }
        }

        $this->newLine();
        $this->info('History sync pipeline completed successfully.');

        return self::SUCCESS;
    }

    protected function runStep(string $command, array $arguments = []): bool
    {
        $this->line(">> php artisan {$command} " . $this->formatArgs($arguments));
        $exitCode = $this->call($command, $arguments);

        if ($exitCode !== self::SUCCESS) {
            $this->error("Step failed: {$command} (exit code {$exitCode})");
            return false;
        }

        return true;
    }

    protected function formatArgs(array $arguments): string
    {
        $parts = [];
        foreach ($arguments as $k => $v) {
            if ($v === true) {
                $parts[] = $k;
            } elseif (str_starts_with((string) $k, '--')) {
                $parts[] = "{$k}={$v}";
            } else {
                $parts[] = (string) $v;
            }
        }

        return implode(' ', $parts);
    }

    protected function resolveOptExpiries(): ?array
    {
        $expiryOpt  = $this->option('expiry');
        $afterOpt   = $this->option('after');
        $pendingOpt = (bool) $this->option('pending');
        $today      = Carbon::today()->toDateString();

        if ($expiryOpt) {
            $dates = array_filter(array_map('trim', explode(',', (string) $expiryOpt)));
            foreach ($dates as $d) {
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                    $this->error("Invalid expiry date format: {$d}. Expected YYYY-MM-DD.");
                    return null;
                }
            }
            $dates = array_values(array_unique($dates));
            sort($dates);
            return $dates;
        }

        $query = ExpiredExpiry::query()
                              ->where('underlying_instrument_key', 'NSE_INDEX|Nifty 50')
                              ->where('instrument_type', 'OPT')
                              ->whereDate('expiry_date', '<=', $today);

        if ($afterOpt) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $afterOpt)) {
                $this->error("Invalid --after date format: {$afterOpt}. Expected YYYY-MM-DD.");
                return null;
            }
            $query->whereDate('expiry_date', '>', $afterOpt);
        }

        // Apply pending filter if --pending is set, or if neither --expiry nor --after was provided
        if ($pendingOpt || ! $afterOpt) {
            $query->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                  ->from('expired_ohlc')
                  ->where('expired_ohlc.underlying_symbol', 'NIFTY')
                  ->whereIn('expired_ohlc.instrument_type', ['CE', 'PE'])
                  ->where('expired_ohlc.interval', 'day')
                  ->whereColumn('expired_ohlc.expiry', 'expired_expiries.expiry_date');
            });
        }

        return $query->orderBy('expiry_date')
                     ->pluck('expiry_date')
                     ->map(fn ($d) => Carbon::parse($d)->toDateString())
                     ->all();
    }

    protected function resolveFutExpiries(array $optExpiries): ?array
    {
        $futExpiryOpt = $this->option('fut-expiry');
        $futFromOpt   = $this->option('fut-from');
        $expiryOpt    = $this->option('expiry');
        $pendingOpt   = (bool) $this->option('pending');
        $today        = Carbon::today()->toDateString();

        if ($futExpiryOpt) {
            $dates = array_filter(array_map('trim', explode(',', (string) $futExpiryOpt)));
            foreach ($dates as $d) {
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                    $this->error("Invalid --fut-expiry date format: {$d}. Expected YYYY-MM-DD.");
                    return null;
                }
            }
            $dates = array_values(array_unique($dates));
            sort($dates);
            return $dates;
        }

        $query = ExpiredExpiry::query()
                              ->where('underlying_instrument_key', 'NSE_INDEX|Nifty 50')
                              ->where('instrument_type', 'FUT')
                              ->whereDate('expiry_date', '<=', $today);

        if ($futFromOpt) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $futFromOpt)) {
                $this->error("Invalid --fut-from date format: {$futFromOpt}. Expected YYYY-MM-DD.");
                return null;
            }
            $query->whereDate('expiry_date', '>=', $futFromOpt);

            if ($pendingOpt) {
                $query->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                      ->from('expired_ohlc')
                      ->where('expired_ohlc.underlying_symbol', 'NIFTY')
                      ->where('expired_ohlc.instrument_type', 'FUT')
                      ->where('expired_ohlc.interval', 'day')
                      ->whereColumn('expired_ohlc.expiry', 'expired_expiries.expiry_date');
                });
            }
        } elseif ($expiryOpt && ! empty($optExpiries)) {
            $query->whereIn(DB::raw('DATE(expiry_date)'), $optExpiries);
        } else {
            // Pending FUT expiries not yet in expired_ohlc
            $query->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                  ->from('expired_ohlc')
                  ->where('expired_ohlc.underlying_symbol', 'NIFTY')
                  ->where('expired_ohlc.instrument_type', 'FUT')
                  ->where('expired_ohlc.interval', 'day')
                  ->whereColumn('expired_ohlc.expiry', 'expired_expiries.expiry_date');
            });
        }

        return $query->orderBy('expiry_date')
                     ->pluck('expiry_date')
                     ->map(fn ($d) => Carbon::parse($d)->toDateString())
                     ->all();
    }

    protected function resolvePreviousOptExpiry(string $expiryDate): string
    {
        $prev = ExpiredExpiry::query()
                             ->where('underlying_instrument_key', 'NSE_INDEX|Nifty 50')
                             ->where('instrument_type', 'OPT')
                             ->whereDate('expiry_date', '<', $expiryDate)
                             ->orderByDesc('expiry_date')
                             ->value('expiry_date');

        return $prev
            ? Carbon::parse($prev)->toDateString()
            : Carbon::parse($expiryDate)->subDays(7)->toDateString();
    }

    protected function resolvePreviousFutExpiry(string $futDate): string
    {
        $prev = ExpiredExpiry::query()
                             ->where('underlying_instrument_key', 'NSE_INDEX|Nifty 50')
                             ->where('instrument_type', 'FUT')
                             ->whereDate('expiry_date', '<', $futDate)
                             ->orderByDesc('expiry_date')
                             ->value('expiry_date');

        return $prev
            ? Carbon::parse($prev)->toDateString()
            : Carbon::parse($futDate)->subDays(35)->toDateString();
    }

    protected function ensureWorkingDaysForDates(array $dates): void
    {
        if (empty($dates)) {
            return;
        }

        $years = array_unique(array_map(fn ($d) => Carbon::parse($d)->year, $dates));
        sort($years);

        foreach ($years as $year) {
            $count = DB::table('nse_working_days')
                       ->whereYear('working_date', $year)
                       ->count();

            if ($count === 0) {
                $this->warn("nse_working_days has 0 rows for {$year}; running nse:populate-working-days {$year}...");
                $this->call('nse:populate-working-days', ['year' => $year]);
            }
        }
    }

    protected function displayPlan(array $optJobs, array $futJobs): void
    {
        $this->info('Resolved OPT Expiries (' . count($optJobs) . '):');
        foreach ($optJobs as $job) {
            $this->line("  - {$job['expiry']}  (range: {$job['from']} -> {$job['to']})");
        }

        $this->info('Resolved FUT Expiries (' . count($futJobs) . '):');
        foreach ($futJobs as $job) {
            $this->line("  - {$job['expiry']}  (range: {$job['from']} -> {$job['to']})");
        }
    }
}
