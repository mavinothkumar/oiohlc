<?php

namespace App\Console\Commands;

use App\Services\MarketStory\MarketStoryEngineService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillMarketStoryCommand extends Command
{
    protected $signature = 'story:backfill
                            {--date= : Process a single date (YYYY-MM-DD)}
                            {--days=30 : Number of most recent trading days to backfill}
                            {--symbol=NIFTY : Underlying symbol}';

    protected $description = 'Backfill the isolated Market Story Matrix (38 factors across 5m / 15m / Day horizons)';

    public function handle(MarketStoryEngineService $engine): int
    {
        $symbol = strtoupper((string) $this->option('symbol'));
        $singleDate = $this->option('date');

        if ($singleDate) {
            $dates = [$singleDate];
        } else {
            $days = max(1, (int) $this->option('days'));
            $dates = DB::table('oi_5m_summary')
                ->where('symbol', $symbol)
                ->selectRaw('DISTINCT trade_date')
                ->orderByDesc('trade_date')
                ->limit($days)
                ->pluck('trade_date')
                ->sort()
                ->values()
                ->all();
        }

        if (empty($dates)) {
            $this->warn("No dates found for {$symbol}.");
            return self::SUCCESS;
        }

        $this->info("Backfilling Market Story Matrix for {$symbol} (" . count($dates) . " day(s))...");
        $totBars = 0;
        $totTrig = 0;

        foreach ($dates as $d) {
            $res = $engine->processDate((string) $d, $symbol, true);
            $totBars += $res['bars'];
            $totTrig += $res['triggers'];
            $this->line("  {$res['date']}: {$res['bars']} bars, {$res['triggers']} shadow triggers");
        }

        $this->info("Done! Total bars: {$totBars}, shadow trigger bars: {$totTrig}.");
        return self::SUCCESS;
    }
}
