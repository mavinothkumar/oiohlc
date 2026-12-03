<?php

namespace App\Console\Commands;

use App\Services\MarketPulse\DailyMarketBriefingService;
use App\Services\MarketPulse\EconomicEventFetcherService;
use App\Services\MarketPulse\MarketNewsFetcherService;
use Illuminate\Console\Command;

class SendDailyMarketBriefingCommand extends Command
{
    protected $signature = 'market:send-daily-briefing {--force : Re-generate and notify even if already sent today} {--skip-fetch : Skip fetching fresh data before generating briefing}';

    protected $description = 'Collect pre-market data and send the one-time daily briefing notification before 9:00 AM IST';

    public function handle(
        MarketNewsFetcherService $newsFetcher,
        EconomicEventFetcherService $eventFetcher,
        DailyMarketBriefingService $briefingService
    ): int {
        if (!$this->option('skip-fetch')) {
            $this->info('Refreshing news & economic events...');
            $newsFetcher->fetchAll();
            $eventFetcher->fetchAll();
        }

        $result = $briefingService->generateAndNotifyOnce((bool) $this->option('force'));

        if ($result['sent']) {
            $this->info('Daily briefing dispatched: ' . $result['briefing']->summary_title);
            $this->line('Channels: ' . implode(', ', $result['briefing']->channels_sent ?? []));
        } else {
            $this->warn($result['reason']);
        }

        return self::SUCCESS;
    }
}
