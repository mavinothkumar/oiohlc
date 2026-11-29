<?php

namespace App\Console\Commands;

use App\Services\Options\Top8OiSlotService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BackfillTop8OiSlotsCommand extends Command
{
    protected $signature = 'top8:backfill
                            {--date= : Single date (YYYY-MM-DD)}
                            {--from= : Start date (YYYY-MM-DD)}
                            {--to= : End date (YYYY-MM-DD)}
                            {--days=365 : Lookback days if no date/from is passed}
                            {--expiry= : Optional specific expiry (YYYY-MM-DD)}
                            {--symbol=NIFTY : Trading symbol}';

    protected $description = 'Precompute and store 5m Top-8 OI Slots (prob_pct, direction, dominant buildups, alerts) into top8_oi_slots for fast backtesting';

    public function handle(Top8OiSlotService $service): int
    {
        $symbol = strtoupper((string) $this->option('symbol'));
        $expiry = $this->option('expiry') ?: null;

        if ($singleDate = $this->option('date')) {
            $dates = [$singleDate];
        } else {
            $to   = $this->option('to') ?: Carbon::now('Asia/Kolkata')->toDateString();
            $from = $this->option('from') ?: Carbon::parse($to)->subDays((int) $this->option('days'))->toDateString();

            $dates = DB::table('nse_working_days')
                ->whereBetween('working_date', [$from, $to])
                ->orderBy('working_date')
                ->pluck('working_date')
                ->toArray();
        }

        if (empty($dates)) {
            $this->warn('No trading dates found for the specified range.');
            return self::SUCCESS;
        }

        $totalSlots = 0;
        $daysProcessed = 0;

        foreach ($dates as $d) {
            $cnt = $service->computeAndStoreForDate($d, $expiry, $symbol);
            if ($cnt > 0) {
                $totalSlots += $cnt;
                $daysProcessed++;
                $this->line("{$d}: stored {$cnt} Top-8 OI slots");
            }
        }

        $this->info("Completed! Stored {$totalSlots} Top-8 OI slots across {$daysProcessed} trading days.");
        return self::SUCCESS;
    }
}
