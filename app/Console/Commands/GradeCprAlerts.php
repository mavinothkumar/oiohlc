<?php

namespace App\Console\Commands;

use App\Models\CprLevelAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GradeCprAlerts extends Command
{
    protected $signature = 'cpr:grade-alerts
        {--date= : Specific trade_date (YYYY-MM-DD) to grade}
        {--target=20 : Target option points}
        {--sl=30 : Stop-loss option points}';

    protected $description = 'Auto-grade PENDING cpr_level_alerts using real expired_ohlc 5m option candles (SL-first tie-breaker).';

    public function handle(): int
    {
        $tgt = (float)$this->option('target');
        $sl = (float)$this->option('sl');
        $q = CprLevelAlert::where('outcome', 'PENDING')
            ->whereNotNull('option_strike')
            ->whereNotNull('option_type');

        if ($this->option('date')) {
            $q->where('trade_date', $this->option('date'));
        }

        $alerts = $q->orderBy('trade_date')->get();
        if ($alerts->isEmpty()) {
            $this->info('No PENDING option alerts to grade.');
            return self::SUCCESS;
        }

        $graded = 0;
        $skipped = 0;

        foreach ($alerts as $alert) {
            $date = $alert->trade_date->format('Y-m-d');
            $exp = DB::table('expired_expiries')
                ->where('underlying_symbol', 'NIFTY')
                ->where('instrument_type', 'OPT')
                ->where('expiry_date', '>=', $date)
                ->orderBy('expiry_date')
                ->value('expiry_date');

            if (!$exp) {
                $skipped++;
                continue;
            }

            $rows = DB::select("
                SELECT TIME(timestamp) as t, open, high, low, close
                FROM expired_ohlc
                WHERE underlying_symbol='NIFTY'
                  AND expiry=?
                  AND strike=?
                  AND instrument_type=?
                  AND `interval`='5minute'
                  AND timestamp >= ?
                  AND timestamp <= ?
                ORDER BY timestamp ASC
            ", [$exp, $alert->option_strike, $alert->option_type, "$date 09:15:00", "$date 15:30:00"]);

            if (empty($rows)) {
                $skipped++;
                continue;
            }

            $entryTime = substr($alert->alert_time, 0, 5);
            $started = false;
            $entry = null;
            $lastClose = null;
            $isSell = ($alert->suggested_mode === 'SELL_OPP_ATM');
            $outcome = null;
            $pnl = 0.0;

            foreach ($rows as $r) {
                $t = substr($r->t, 0, 5);
                if (!$started) {
                    if ($t >= $entryTime) {
                        $started = true;
                        $entry = (float)$r->close;
                        $lastClose = $entry;
                    }
                    continue;
                }
                if ($t > '15:15') break;
                $lastClose = (float)$r->close;

                if ($isSell) {
                    if ((float)$r->high >= $entry + $sl) {
                        $outcome = 'SL';
                        $pnl = -$sl;
                        break;
                    }
                    if ((float)$r->low <= $entry - $tgt) {
                        $outcome = 'WIN';
                        $pnl = $tgt;
                        break;
                    }
                } else {
                    if ((float)$r->low <= $entry - $sl) {
                        $outcome = 'SL';
                        $pnl = -$sl;
                        break;
                    }
                    if ((float)$r->high >= $entry + $tgt) {
                        $outcome = 'WIN';
                        $pnl = $tgt;
                        break;
                    }
                }
            }

            if ($entry === null) {
                $skipped++;
                continue;
            }

            if ($outcome === null) {
                $outcome = 'EOD';
                $pnl = $isSell ? ($entry - $lastClose) : ($lastClose - $entry);
            }

            $alert->update([
                'entry_option_price' => round($entry, 2),
                'outcome' => $outcome,
                'outcome_pnl' => round($pnl, 2),
                'notes' => trim(($alert->notes ? $alert->notes . ' | ' : '') . "Auto-graded T{$tgt}/SL{$sl} ({$exp})"),
            ]);
            $graded++;
        }

        $this->info("Graded: {$graded}, Skipped (no expired_ohlc yet): {$skipped}");
        return self::SUCCESS;
    }
}
