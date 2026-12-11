<?php

namespace App\Console\Commands;

use App\Models\ExpiredExpiry;
use App\Services\UpstoxExpiredService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CreateFutureExpiries extends Command
{
    protected $signature = 'expired-expiries:create-fut
                            {--cleanup : Remove stale non-monthly FUT rows that have no linked contracts}';

    protected $description = 'Create FUT records for verified monthly expiries without overriding OPT';

    public function handle(UpstoxExpiredService $service): int
    {
        // Get last OPT expiry per month per underlying
        $groups = ExpiredExpiry::query()
                               ->where('instrument_type', 'OPT')
                               ->select([
                                   'underlying_instrument_key',
                                   DB::raw('DATE_FORMAT(expiry_date, "%Y-%m") as ym'),
                                   DB::raw('MAX(expiry_date) as last_expiry'),
                               ])
                               ->groupBy('underlying_instrument_key', 'ym')
                               ->orderBy('ym')
                               ->get();

        $created = 0;
        $skipped = 0;
        $removed = 0;

        foreach ($groups as $group) {
            $optRow = ExpiredExpiry::query()
                                   ->where('underlying_instrument_key', $group->underlying_instrument_key)
                                   ->whereDate('expiry_date', $group->last_expiry)
                                   ->where('instrument_type', 'OPT')
                                   ->first();

            if (! $optRow) {
                continue;
            }

            if ($this->option('cleanup')) {
                $staleIds = ExpiredExpiry::query()
                                         ->where('underlying_instrument_key', $group->underlying_instrument_key)
                                         ->where('instrument_type', 'FUT')
                                         ->whereRaw('DATE_FORMAT(expiry_date, "%Y-%m") = ?', [$group->ym])
                                         ->whereDate('expiry_date', '<', $group->last_expiry)
                                         ->whereNotExists(function ($q) {
                                             $q->select(DB::raw(1))
                                               ->from('expired_option_contracts')
                                               ->whereColumn('expired_option_contracts.expired_expiry_id', 'expired_expiries.id');
                                         })
                                         ->pluck('id');

                if ($staleIds->isNotEmpty()) {
                    $removed += ExpiredExpiry::whereIn('id', $staleIds)->delete();
                }
            }

            $existsFut = ExpiredExpiry::query()
                                      ->where('underlying_instrument_key', $optRow->underlying_instrument_key)
                                      ->whereDate('expiry_date', $optRow->expiry_date)
                                      ->where('instrument_type', 'FUT')
                                      ->exists();

            if ($existsFut) {
                continue;
            }

            $expiryStr = $optRow->expiry_date->format('Y-m-d');

            // Verify with Upstox that this expiry actually has a FUT contract (monthly expiry)
            $contracts = $service->getExpiredFutureContracts(
                $expiryStr,
                $optRow->underlying_instrument_key,
                false
            );

            if (empty($contracts)) {
                $skipped++;
                $this->line("Skipped {$expiryStr} ({$optRow->underlying_symbol}): not a monthly FUT expiry.");
                continue;
            }

            ExpiredExpiry::create([
                'underlying_instrument_key' => $optRow->underlying_instrument_key,
                'underlying_symbol'         => $optRow->underlying_symbol,
                'instrument_type'           => 'FUT',
                'expiry_date'               => $optRow->expiry_date,
            ]);

            $created++;
            $this->info("Created FUT expiry: {$expiryStr} ({$optRow->underlying_symbol})");
        }

        $this->info("Done. Created: {$created}, Skipped (non-monthly): {$skipped}, Cleaned up: {$removed}.");

        return self::SUCCESS;
    }
}
