<?php

namespace App\Console\Commands;

use App\Services\EodNextDaySignalService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ScanEodNextDaySignalsCommand extends Command
{
    protected $signature = 'eod:scan-next-day-signals
                            {--date= : Target trading date (YYYY-MM-DD)}
                            {--symbol=NIFTY : Underlying symbol}
                            {--backfill=0 : Backfill last N trading days from oi_5m_summary/expired_ohlc}
                            {--all : Backfill all available NIFTY trading days}
                            {--evaluate-outcomes : Evaluate next-day outcomes for pending signals}';

    protected $description = 'Scan 15:25 EOD option/futures signals to flag high-probability next-day opening setups';

    public function handle(EodNextDaySignalService $service): int
    {
        $symbol = strtoupper((string) $this->option('symbol'));

        if ($this->option('all') || (int) $this->option('backfill') > 0) {
            $datesQuery = DB::table('expired_ohlc')
                ->where('underlying_symbol', $symbol)
                ->where('instrument_type', 'INDEX')
                ->where('interval', '5minute')
                ->selectRaw('DISTINCT DATE(timestamp) as d')
                ->orderBy('d');

            $dates = $datesQuery->pluck('d')->values();
            $limit = (int) $this->option('backfill');
            if (!$this->option('all') && $limit > 0) {
                $dates = $dates->slice(-$limit)->values();
            }

            $this->info("Backfilling {$dates->count()} trading days for {$symbol}...");
            $scanned = 0;
            $triggered = 0;
            foreach ($dates as $d) {
                $rec = $service->scanDate((string) $d, $symbol);
                if ($rec) {
                    $scanned++;
                    if ($rec->signal_count > 0) {
                        $triggered++;
                    }
                }
            }
            $evaluated = $service->evaluateOutcomes($symbol);
            $this->info("Done! Scanned: {$scanned} | Days with signals: {$triggered} | Outcomes evaluated: {$evaluated}");
            return self::SUCCESS;
        }

        if ($this->option('evaluate-outcomes')) {
            $n = $service->evaluateOutcomes($symbol);
            $this->info("Evaluated outcomes for {$n} pending signal(s).");
            return self::SUCCESS;
        }

        $date = $this->option('date') ?: Carbon::now('Asia/Kolkata')->toDateString();
        $rec = $service->scanDate($date, $symbol);
        $evaluated = $service->evaluateOutcomes($symbol);

        if (!$rec) {
            $this->warn("No spot or OI summary data found for {$symbol} on {$date}.");
            return self::SUCCESS;
        }

        $codes = collect($rec->matched_signals ?? [])->pluck('code')->implode(', ') ?: 'NONE';
        $this->info("EOD Scan {$date} [{$symbol}]: Bias={$rec->primary_bias} | Signals={$rec->signal_count} ({$codes}) | Range={$rec->day_range_pct}% | C2C={$rec->c2c_pct}% | PCR={$rec->pcr_1525} | ATM30={$rec->atm_imbal_30m} | OI30={$rec->oi_imbal_30m} | Outcomes updated={$evaluated}");

        return self::SUCCESS;
    }
}
