<?php

namespace App\Console\Commands;

use App\Services\FiiDiiCollectorService;
use Illuminate\Console\Command;

class CollectFiiDiiCommand extends Command
{
    protected $signature = 'market:collect-fii-dii {--interval=1D : 1D or 1M}';

    protected $description = 'Fetch FII/DII flows from Upstox v2 and store in internal fii_dii_flows table';

    public function handle(FiiDiiCollectorService $collector): int
    {
        $res = $collector->collectLatest((string) $this->option('interval'));

        if ($res['ok']) {
            $this->info("FII/DII flows upserted: {$res['upserted']} day(s).");
            return self::SUCCESS;
        }

        $this->warn('FII/DII collection skipped/failed: ' . ($res['error'] ?? 'unknown error'));
        return self::SUCCESS;
    }
}
