<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class BankNiftyDaemonCommand extends Command
{
    protected $signature = 'banknifty:daemon';

    protected $description = 'Run the isolated headless 30-depth order flow daemon for BANKNIFTY Futures';

    public function handle(): int
    {
        $this->info('====================================================');
        $this->info('🚀 Starting Isolated BANKNIFTY 30-Depth Daemon');
        $this->info('Log File: storage/logs/banknifty-depth-daemon.log');
        $this->info('====================================================');

        $scriptPath = base_path('scripts/banknifty-depth-daemon.js');
        if (!file_exists($scriptPath)) {
            $msg = "Bank Nifty daemon script not found at: {$scriptPath}";
            $this->error($msg);
            Log::channel('banknifty_orderflow')->error($msg);
            return self::FAILURE;
        }

        Log::channel('banknifty_orderflow')->info('Launching scripts/banknifty-depth-daemon.js');

        $env = array_merge($_ENV, [
            'ORDER_FLOW_SYMBOL' => 'BANKNIFTY',
        ]);

        $process = new Process(['node', $scriptPath], base_path(), $env, null, null);
        $process->setTimeout(null);

        $process->run(function ($type, $buffer) {
            $this->output->write($buffer);
        });

        return $process->getExitCode() ?? self::SUCCESS;
    }
}
