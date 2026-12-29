<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class RefreshLive5mCommand extends Command
{
    protected $signature = 'live:refresh-5m
        {--date= : Trade date (YYYY-MM-DD), defaults to today IST}
        {--symbol=NIFTY : Underlying symbol}';

    protected $description = 'Sequential 5-minute live market pipeline: aggregate 1m->5m OHLC, refresh OI 5m summary, update Market Story Matrix, and scan CPR 1m level touches/DOM-30.';

    public function handle(): int
    {
        $date = (string) ($this->option('date') ?: now('Asia/Kolkata')->toDateString());
        $symbol = strtoupper((string) ($this->option('symbol') ?: 'NIFTY'));
        $t0 = microtime(true);

        $this->info("[live:refresh-5m] Starting pipeline for {$symbol} on {$date} at " . now('Asia/Kolkata')->format('H:i:s'));

        $steps = [
            ['ohlc:aggregate-daily-5m', ['--date' => $date]],
            ['oi:build-5m-summary', ['--symbol' => $symbol, '--from' => $date, '--to' => $date, '--force' => true]],
            ['story:backfill', ['--date' => $date, '--symbol' => $symbol]],
            ['cpr:scan-live', ['--date' => $date]],
        ];

        foreach ($steps as [$cmd, $args]) {
            $stepStart = microtime(true);
            $this->line(" -> Running {$cmd} ...");
            $exit = Artisan::call($cmd, $args);
            $out = trim(Artisan::output());
            $ms = round((microtime(true) - $stepStart) * 1000);
            if ($out !== '') {
                foreach (explode("\n", $out) as $line) {
                    $this->line("    {$line}");
                }
            }
            $this->line("    [{$cmd}] exit={$exit} ({$ms}ms)");
        }

        $totalSec = round(microtime(true) - $t0, 2);
        $this->info("[live:refresh-5m] Completed in {$totalSec}s.");

        return self::SUCCESS;
    }
}
