<?php

namespace App\Console\Commands;

use App\Services\TrendLevelLab\TrendLevelLabEngine;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class RunNiftyTrendLevelBacktest extends Command
{
    protected $signature = 'backtest:nifty-trend-levels
                            {--from= : Start trade date (YYYY-MM-DD)}
                            {--to= : End trade date (YYYY-MM-DD)}
                            {--limit= : Limit to the most recent N trading days}
                            {--buffer= : Override touch buffer in NIFTY points}
                            {--only-levels= : Comma-separated level keys (e.g. earth_high,earth_low,min_r)}
                            {--factors= : Comma-separated factor keys to run/merge into features_json}
                            {--merge-features : Merge only the specified factors into existing rows}
                            {--dry-run : Simulate without writing to database}
                            {--allow-live-hours : Bypass live market hours safety guard (09:15-15:45 IST)}';

    protected $description = 'Backtest NIFTY /trend levels (RES, SUP, E-H, E-L) with pluggable factors and 2x2 breadth matrix';

    public function handle(TrendLevelLabEngine $engine): int
    {
        // Safety Guard: Protect live 1-minute data collectors & post-market sync jobs
        if (config('trend_level_lab.live_hours_guard.enabled', true) && !$this->option('allow-live-hours')) {
            $tz = (string) config('trend_level_lab.live_hours_guard.timezone', 'Asia/Kolkata');
            $start = (string) config('trend_level_lab.live_hours_guard.start', '09:15');
            $end = (string) config('trend_level_lab.live_hours_guard.end', '15:45');
            $now = Carbon::now($tz);
            $hhmm = $now->format('H:i');

            if ($now->isWeekday() && $hhmm >= $start && $hhmm <= $end) {
                $this->error("Blocked by live-market safety guard ({$start}-{$end} {$tz}, now {$hhmm}).");
                $this->line('Run this after 15:45 IST to avoid competing with 1-minute live data collection,');
                $this->line('or pass --allow-live-hours if you explicitly want to run it now.');
                return self::FAILURE;
            }
        }

        $dryRun = (bool) $this->option('dry-run');
        if (!$dryRun && !Schema::hasTable('nifty_trend_level_events')) {
            $this->error('Table `nifty_trend_level_events` does not exist yet. Run `php artisan migrate` after 15:45 IST first.');
            return self::FAILURE;
        }

        $fromDate = $this->option('from') ?: null;
        $toDate = $this->option('to') ?: null;
        $limit = $this->option('limit') ? (int) $this->option('limit') : null;
        $buffer = $this->option('buffer') !== null ? (float) $this->option('buffer') : null;
        $mergeFeatures = (bool) $this->option('merge-features');

        $onlyLevels = $this->parseList($this->option('only-levels'));
        $onlyFactors = $this->parseList($this->option('factors'));

        $sessions = $engine->resolveSessions($fromDate, $toDate, $limit);
        $total = count($sessions);

        if ($total === 0) {
            $this->warn('No NIFTY sessions found in daily_trend for the requested range.');
            return self::SUCCESS;
        }

        $this->info("NIFTY Trend Level Lab Backtest — {$total} session(s)" . ($dryRun ? ' [DRY-RUN]' : ''));
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $totalEvents = 0;
        $totalSaved = 0;

        foreach ($sessions as $session) {
            $events = $engine->processSession(
                $session['trade_date'],
                $session['trend'],
                $buffer,
                $onlyLevels,
                $onlyFactors
            );

            $totalEvents += count($events);

            if (!$dryRun && !empty($events)) {
                $totalSaved += $engine->persistEvents($events, $mergeFeatures);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("Completed. Events detected: {$totalEvents}" . ($dryRun ? ' (not saved — dry run)' : " | Saved/updated: {$totalSaved}"));
        $this->line('View results at: /labs/nifty-trend-levels');

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>|null
     */
    protected function parseList(?string $raw): ?array
    {
        if (!$raw) {
            return null;
        }
        $items = array_values(array_filter(array_map('trim', explode(',', $raw))));
        return empty($items) ? null : $items;
    }
}
