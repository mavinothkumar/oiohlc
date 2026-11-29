<?php

namespace App\Listeners;

use App\Events\OhlcOneMinCollected;
use App\Jobs\FetchOptionChainJob;
use Illuminate\Contracts\Queue\ShouldQueue;

class TriggerOptionChainOnFiveMin
{
    public function handle(OhlcOneMinCollected $event): void
    {
        // optionchain:fetch already fetches both NIFTY and BANKNIFTY, so only trigger once per minute (on NIFTY).
        if ($event->symbol !== 'NIFTY') {
            return;
        }

        // Dispatch option chain collection for 1-minute live tracking and confirmed 5-minute archiving
        dispatch(new FetchOptionChainJob($event->symbol, $event->timestamp));
    }
}
