<?php

namespace App\Console\Commands;

use App\Services\MarketSwitchboardEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SwitchboardReplayCommand extends Command
{
    protected $signature = 'switchboard:replay
        {--date= : Trade date (YYYY-MM-DD, defaults to today IST)}
        {--symbol=NIFTY : Symbol}
        {--as-of= : Optional cutoff time (HH:MM)}
        {--persist : Save resulting states & events to market_switch_states / market_switch_events}';

    protected $description = 'Replay and inspect the stateful Market Switchboard Engine for a trade date.';

    public function handle(MarketSwitchboardEngine $engine): int
    {
        $date = $this->option('date')
            ? Carbon::parse((string) $this->option('date'), 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();
        $symbol = strtoupper((string) $this->option('symbol'));
        $asOf = $this->option('as-of') ? (string) $this->option('as-of') : null;
        $persist = (bool) $this->option('persist');

        $res = $engine->evaluate($date, $symbol, $asOf, $persist);

        $this->info("[{$res['trade_date']} {$res['symbol']}] {$res['alignment_label']} | Net Score: {$res['net_score']} | Bull {$res['bull_active']} ({$res['bull_score']}) vs Bear {$res['bear_active']} ({$res['bear_score']})");
        $this->line($res['narrative']);
        $this->newLine();

        $rows = [];
        foreach (array_slice($res['active'], 0, 15) as $s) {
            $rows[] = [
                $s['status'],
                $s['category'],
                $s['direction'],
                $s['activated_at'],
                $s['stack_count'],
                "{$s['zone_low']}–{$s['zone_high']}",
                "{$s['retrace_pct']}%",
                $s['strength_score'],
                $s['label'],
            ];
        }
        if (!empty($rows)) {
            $this->table(['Status', 'Category', 'Dir', 'Since', 'Stk', 'Zone', 'Retr', 'Str', 'Label'], $rows);
        }

        $this->line("Counts => Active: {$res['counts']['active']}, Stacked: {$res['counts']['stacked']}, Exited: {$res['counts']['exited']}, Events: {$res['counts']['events']}" . ($persist ? ' [PERSISTED]' : ''));

        return self::SUCCESS;
    }
}
