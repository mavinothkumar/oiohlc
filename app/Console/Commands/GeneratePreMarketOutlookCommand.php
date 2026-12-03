<?php

namespace App\Console\Commands;

use App\Services\PreMarketOutlookService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GeneratePreMarketOutlookCommand extends Command
{
    protected $signature = 'premarket:generate-outlook
                            {--date= : Target trading date (YYYY-MM-DD)}
                            {--eod : Only evaluate EOD actual outcome for the target date}
                            {--backfill=0 : Backfill last N trading days into pre_market_outlooks}';

    protected $description = 'Generate the 09:15 IST Pre-Market Outlook & EOD outcome metrics for backtesting';

    public function handle(PreMarketOutlookService $service): int
    {
        $backfillDays = (int) $this->option('backfill');
        if ($backfillDays > 0 && Schema::hasTable('nse_working_days')) {
            $today = Carbon::now('Asia/Kolkata')->toDateString();
            $dates = DB::table('nse_working_days')
                ->where('working_date', '<=', $today)
                ->orderByDesc('working_date')
                ->limit($backfillDays)
                ->pluck('working_date')
                ->reverse()
                ->values();

            foreach ($dates as $d) {
                $res = $service->generate((string) $d);
                $hitStr = $res->bias_hit === null ? 'PENDING' : ($res->bias_hit ? 'HIT' : 'MISS');
                $this->line("Backfilled {$d}: {$res->bias} ({$res->bias_score}) | Day Move: " . ($res->day_move_pts ?? '--') . "p | {$hitStr}");
            }
            $this->info("Completed backfill for {$dates->count()} trading days.");
            return self::SUCCESS;
        }

        if ($this->option('eod')) {
            $res = $service->evaluateDayOutcome($this->option('date'));
            if ($res) {
                $this->info("EOD outcome updated for {$res->outlook_date->toDateString()}: Move {$res->day_move_pts}p (Hit: " . ($res->bias_hit ? 'YES' : 'NO') . ')');
            }
            return self::SUCCESS;
        }

        $outlook = $service->generate($this->option('date'));
        $this->info("Pre-Market Outlook generated for {$outlook->outlook_date->toDateString()}: {$outlook->bias} (Score: {$outlook->bias_score}, Conf: {$outlook->confidence_pct}%, Vol: {$outlook->volatility_regime})");
        return self::SUCCESS;
    }
}
