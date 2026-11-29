<?php

namespace App\Console\Commands;

use App\Services\Options\Top8OiSlotService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ArchiveOptionChains extends Command
{
    protected $signature = 'option-chains:archive';
    protected $description = 'Move previous day option chain and OHLC quotes data to history tables and keep only current day data in live tables';

    public function handle(): int
    {
        //$todayStart = now('Asia/Kolkata')->startOfDay()->toDateTimeString();

        DB::transaction(function (){
            // Archive only confirmed 5-minute option_chains snapshots (:00, :05, :10, ...)
            // Omit `id` so option_chains_history uses its own AUTO_INCREMENT and never collides with historical IDs.
            DB::statement("
            INSERT INTO option_chains_history (
                instrument_key, underlying_key, trading_symbol,
                expiry, strike_price, option_type, ltp, diff_ltp,
                volume, diff_volume, oi, diff_oi, close_price,
                bid_price, bid_qty, ask_price, ask_qty, prev_oi,
                vega, theta, gamma, delta, iv, pop,
                underlying_spot_price, pcr, captured_at,
                created_at, updated_at, build_up
            )
            SELECT
                oc.instrument_key, oc.underlying_key, oc.trading_symbol,
                oc.expiry, oc.strike_price, oc.option_type, oc.ltp, oc.diff_ltp,
                oc.volume, oc.diff_volume, oc.oi, oc.diff_oi, oc.close_price,
                oc.bid_price, oc.bid_qty, oc.ask_price, oc.ask_qty, oc.prev_oi,
                oc.vega, oc.theta, oc.gamma, oc.delta, oc.iv, oc.pop,
                oc.underlying_spot_price, oc.pcr, oc.captured_at,
                oc.created_at, oc.updated_at, oc.build_up
            FROM option_chains oc
            WHERE MINUTE(oc.captured_at) % 5 = 0
              AND SECOND(oc.captured_at) = 0
              AND NOT EXISTS (
                  SELECT 1 FROM option_chains_history och
                  WHERE och.trading_symbol = oc.trading_symbol
                    AND och.expiry = oc.expiry
                    AND och.strike_price = oc.strike_price
                    AND och.option_type = oc.option_type
                    AND och.captured_at = oc.captured_at
              )
        ");

            DB::table('option_chains')->delete();

            // Omit `id` so deduplication uses UNIQUE KEY uq_instrument_ts (instrument_key, ts)
            DB::statement("
            INSERT IGNORE INTO ohlc_quotes_history (
                instrument_key, instrument_type, trading_symbol,
                expiry_date, strike_price, open, high, low, close,
                volume, ts, ts_at, last_price, created_at, updated_at
            )
            SELECT
                instrument_key, instrument_type, trading_symbol,
                expiry_date, strike_price, open, high, low, close,
                volume, ts, ts_at, last_price, created_at, updated_at
            FROM ohlc_quotes
        ");


            DB::table('ohlc_quotes')->delete();
        });

        $today = now('Asia/Kolkata')->toDateString();
        try {
            $slotsSaved = app(Top8OiSlotService::class)->computeAndStoreForDate($today);
            $this->info("Stored {$slotsSaved} Top-8 OI slots for {$today}.");
        } catch (\Throwable $e) {
            $this->warn("Top-8 OI slot snapshot failed for {$today}: " . $e->getMessage());
        }

        $this->info('Previous option chain and OHLC quotes data moved to history successfully.');

        return self::SUCCESS;
    }
}
