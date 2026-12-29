<?php

namespace App\Console\Commands;

use App\Services\SwitchboardAlertEvaluator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SwitchboardScanAlertsCommand extends Command
{
    protected $signature = 'switchboard:scan-alerts
        {--date= : Trade date (YYYY-MM-DD, defaults to today IST)}
        {--symbol=NIFTY : Symbol (default NIFTY)}';

    protected $description = 'Scan the 4 high-conviction Switchboard alert rules and persist new alerts into unified_alert_logs.';

    public function handle(SwitchboardAlertEvaluator $evaluator): int
    {
        $date = $this->option('date')
            ? Carbon::parse((string) $this->option('date'), 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();
        $symbol = strtoupper((string) $this->option('symbol'));

        $res = $evaluator->scanAndRecord($date, $symbol, true);

        $this->info("[{$res['trade_date']} {$res['symbol']}] Evaluated {$res['evaluated']} rule hits → {$res['created']} new alert(s) persisted to unified_alert_logs.");
        foreach ($res['alerts'] as $a) {
            $this->line("  [{$a['bar_time']}] {$a['alert_type']} ({$a['direction']}) — {$a['title']}");
        }

        return self::SUCCESS;
    }
}
