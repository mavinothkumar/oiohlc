<?php

namespace App\Console\Commands;

use App\Models\ExpiredExpiry;
use App\Models\ExpiredOptionContract;
use App\Services\UpstoxExpiredService;
use Illuminate\Console\Command;

class SyncExpiredFutureContracts extends Command
{
    protected $signature = 'upstox:sync-expired-futures-to-options
                            {--expiry= : Optional explicit expiry date YYYY-MM-DD}';
    protected $description = 'Fetch expired future contracts for FUT expiries and store details in expired_option_contracts';

    public function handle(UpstoxExpiredService $service): int
    {
        if ($service->getToken() === '') {
            $this->error('Upstox token not configured.');
            return self::FAILURE;
        }

        $expiryOpt = $this->option('expiry');

        $query = ExpiredExpiry::query()
                              ->where('instrument_type', 'FUT');

        if ($expiryOpt) {
            $query->whereDate('expiry_date', $expiryOpt);
        }

        $futExpiries = $query->orderBy('expiry_date')->get();

        if ($futExpiries->isEmpty()) {
            $this->warn('No FUT expiries found.');
            return self::FAILURE;
        }

        foreach ($futExpiries as $expiry) {
            $expiryDate = $expiry->expiry_date->format('Y-m-d');
            $this->info("Processing FUT expiry: {$expiry->underlying_instrument_key} - {$expiryDate}");

            $contracts = $service->getExpiredFutureContracts(
                $expiryDate,
                $expiry->underlying_instrument_key
            );

            if (empty($contracts)) {
                $this->warn("No contracts returned for {$expiry->underlying_instrument_key} - {$expiryDate}");
                continue;
            }

            foreach ($contracts as $contract) {
                $exists = ExpiredOptionContract::query()
                                               ->where('instrument_key', $contract['instrument_key'])
                                               ->where('expired_expiry_id', $expiry->id)
                                               ->exists();

                if ($exists) {
                    continue;
                }

                ExpiredOptionContract::create([
                    'name'              => $contract['name'] ?? $expiry->underlying_symbol,
                    'segment'           => $contract['segment'] ?? 'NSE_FO',
                    'exchange'          => $contract['exchange'] ?? 'NSE',
                    'expiry'            => $contract['expiry'],
                    'instrument_key'    => $contract['instrument_key'],
                    'exchange_token'    => $contract['exchange_token'] ?? null,
                    'trading_symbol'    => $contract['trading_symbol'],
                    'tick_size'         => $contract['tick_size'] ?? 0,
                    'lot_size'          => $contract['lot_size'] ?? 0,
                    'instrument_type'   => $contract['instrument_type'],
                    'freeze_quantity'   => $contract['freeze_quantity'] ?? 0,
                    'weekly'            => $contract['weekly'] ?? 0,
                    'underlying_key'    => $contract['underlying_key'] ?? $expiry->underlying_instrument_key,
                    'underlying_type'   => $contract['underlying_type'] ?? 'INDEX',
                    'underlying_symbol' => $contract['underlying_symbol'] ?? $expiry->underlying_symbol,
                    'strike_price'      => $contract['strike_price'] ?? 0,
                    'minimum_lot'       => $contract['minimum_lot'] ?? ($contract['lot_size'] ?? 0),
                    'expired_expiry_id' => $expiry->id,
                ]);
            }
        }

        $this->info('Expired future contracts synced into expired_option_contracts.');

        return self::SUCCESS;
    }
}
