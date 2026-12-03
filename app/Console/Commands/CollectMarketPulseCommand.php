<?php

namespace App\Console\Commands;

use App\Services\MarketPulse\EconomicEventFetcherService;
use App\Services\MarketPulse\MarketNewsFetcherService;
use Illuminate\Console\Command;

class CollectMarketPulseCommand extends Command
{
    protected $signature = 'market:collect-pulse';

    protected $description = 'Fetch India & Global trending market news and top-rated economic events';

    public function handle(
        MarketNewsFetcherService $newsFetcher,
        EconomicEventFetcherService $eventFetcher
    ): int {
        $this->info('Fetching India & Global market news...');
        $newsStats = $newsFetcher->fetchAll();
        $this->line(sprintf(
            'News upserted -> India: %d | Global: %d | Errors: %d',
            $newsStats['india_upserted'],
            $newsStats['global_upserted'],
            count($newsStats['errors'])
        ));

        $this->info('Fetching economic events (India & Global)...');
        $eventStats = $eventFetcher->fetchAll();
        $this->line(sprintf(
            'Events upserted: %d (Completed: %d, Upcoming: %d) | Errors: %d',
            $eventStats['upserted'],
            $eventStats['completed'],
            $eventStats['upcoming'],
            count($eventStats['errors'])
        ));

        return self::SUCCESS;
    }
}
