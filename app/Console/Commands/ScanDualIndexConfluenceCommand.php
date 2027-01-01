<?php

namespace App\Console\Commands;

use App\Services\DualIndexConfluenceService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class ScanDualIndexConfluenceCommand extends Command
{
    protected $signature = 'dual-confluence:scan
        {--date= : Trade date (YYYY-MM-DD, defaults to today IST)}
        {--as-of= : Optional replay cutoff time (HH:MM IST)}';

    protected $description = 'Evaluate NIFTY × BN Dual-Index Confluence and persist saturation/lead-lag/lock alerts into unified_alert_logs (source=DUAL_CONFLUENCE). Lightweight read-only DB scan; zero external API calls.';

    public function handle(DualIndexConfluenceService $service): int
    {
        $t0 = microtime(true);
        $date = $this->option('date')
            ? Carbon::parse((string) $this->option('date'), 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();
        $asOf = $this->option('as-of') ? substr((string) $this->option('as-of'), 0, 5) : null;

        $res = $service->evaluate($date, $asOf, true);
        $tl = $service->timeline($date, true);
        $cb = $res['combined'] ?? [];
        $nfScore = $res['nifty']['composite_score'] ?? 0;
        $bnScore = $res['banknifty']['composite_score'] ?? 0;
        $ms = round((microtime(true) - $t0) * 1000);

        $persisted = !empty($cb['persisted_id']) ? "persisted id={$cb['persisted_id']}" : 'no new alert';
        $barCnt = count($tl['bars'] ?? []);
        $this->info("[{$res['trade_date']} {$res['as_of']}] DUAL_CONFLUENCE state={$cb['state']} dir={$cb['direction']} comb={$cb['score']} (NF={$nfScore}, BN={$bnScore}) bars={$barCnt} → {$persisted} ({$ms}ms)");

        return self::SUCCESS;
    }
}
