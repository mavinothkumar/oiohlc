<?php

namespace App\Console\Commands;

use App\Models\ExpiredExpiry;
use App\Models\ExpiredOptionContract;
use App\Services\UpstoxExpiredService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncExpiredFutureOhlc extends Command
{
    protected $signature = 'upstox:sync-expired-future-ohlc
                             {--expiry= : Optional explicit expiry date YYYY-MM-DD}';
    protected $description = 'Fetch expired OHLC (day & 5minute) for FUT monthly expiries and store in expired_ohlc';

    public function handle(UpstoxExpiredService $service): int
    {
        if ($service->getToken() === '') {
            $this->error('Upstox access token not configured.');
            return self::FAILURE;
        }

        $expiry = $this->option('expiry');

        $futExpiriesQuery = ExpiredExpiry::query()
                                         ->where('instrument_type', 'FUT');
        if ($expiry) {
            $futExpiriesQuery->whereDate('expiry_date', $expiry);
        }
        $futExpiries = $futExpiriesQuery->orderBy('expiry_date')->get();

        if ($futExpiries->isEmpty()) {
            $this->warn('No FUT expiries found.');
            return self::FAILURE;
        }

        if ($expiry) {
            $prevExpiry = ExpiredExpiry::query()
                                       ->where('instrument_type', 'FUT')
                                       ->whereDate('expiry_date', '<', $expiry)
                                       ->orderBy('expiry_date', 'desc')
                                       ->value('expiry_date');

            $manualFirstFrom = $prevExpiry
                ? Carbon::parse($prevExpiry)
                : Carbon::parse($expiry)->subDays(35);
        } else {
            $manualFirstFrom = Carbon::parse('2024-09-27');
        }

        $previousExpiryDate = null;

        foreach ($futExpiries as $index => $expiryRow) {
            $currentExpiry = Carbon::parse($expiryRow->expiry_date);

            if ($index === 0) {
                $fromDate = $manualFirstFrom->copy();
                $toDate   = $currentExpiry->copy();
            } else {
                $fromDate = $previousExpiryDate->copy()->addDay();
                $toDate   = $currentExpiry->copy();
            }

            $previousExpiryDate = $currentExpiry->copy();

            $this->info("Expiry {$currentExpiry->toDateString()} => range {$fromDate->toDateString()} to {$toDate->toDateString()}");

            $contract = ExpiredOptionContract::query()
                                             ->where('expired_expiry_id', $expiryRow->id)
                                             ->where('instrument_type', 'FUT')
                                             ->first();

            if (! $contract) {
                $this->warn("No FUT contract row found for expired_expiry_id={$expiryRow->id}");
                continue;
            }

            $expiredInstrumentKey = $contract->instrument_key;

            // Day candles
            $this->info("Fetching day candles for {$expiredInstrumentKey} from {$fromDate->toDateString()} to {$toDate->toDateString()}");
            $dayCandles = $service->getExpiredHistoricalCandles(
                $expiredInstrumentKey,
                'day',
                $fromDate->toDateString(),
                $toDate->toDateString()
            );
            $this->storeCandles($contract, $dayCandles, 'day');

            // 5minute candles in 15-day chunks to stay within intraday range limits
            $chunkDays = 15;
            $period    = new CarbonPeriod($fromDate->copy(), $chunkDays . ' days', $toDate->copy());

            foreach ($period as $chunkStart) {
                $chunkEnd = $chunkStart->copy()->addDays($chunkDays - 1);
                if ($chunkEnd->gt($toDate)) {
                    $chunkEnd = $toDate->copy();
                }

                $chunkFrom = $chunkStart->toDateString();
                $chunkTo   = $chunkEnd->toDateString();

                $this->info("Fetching 5minute candles for {$expiredInstrumentKey} from {$chunkFrom} to {$chunkTo}");
                $fiveMinCandles = $service->getExpiredHistoricalCandles(
                    $expiredInstrumentKey,
                    '5minute',
                    $chunkFrom,
                    $chunkTo
                );
                $this->storeCandles($contract, $fiveMinCandles, '5minute');
            }
        }

        $this->info('Expired FUT OHLC synced for day & 5minute.');

        return self::SUCCESS;
    }

    protected function storeCandles(ExpiredOptionContract $contract, array $candles, string $interval): void
    {
        if (empty($candles)) {
            return;
        }

        $rows = [];
        foreach ($candles as $candle) {
            $ts = $candle[0] ?? $candle['timestamp'] ?? null;
            if (! $ts) {
                continue;
            }

            $timestamp = is_numeric($ts)
                ? gmdate('Y-m-d H:i:s', (int) ($ts / 1000))
                : date('Y-m-d H:i:s', strtotime($ts));

            $rows[] = [
                'underlying_symbol' => $contract->underlying_symbol,
                'exchange'          => $contract->exchange ?? 'NSE',
                'expiry'            => $contract->expiry,
                'instrument_key'    => $contract->instrument_key,
                'instrument_type'   => 'FUT',
                'strike'            => $contract->strike_price ?? null,
                'interval'          => $interval,
                'open'              => $candle[1] ?? $candle['open'] ?? null,
                'high'              => $candle[2] ?? $candle['high'] ?? null,
                'low'               => $candle[3] ?? $candle['low'] ?? null,
                'close'             => $candle[4] ?? $candle['close'] ?? null,
                'volume'            => $candle[5] ?? $candle['volume'] ?? null,
                'open_interest'     => $candle[6] ?? $candle['open_interest'] ?? null,
                'timestamp'         => $timestamp,
                'created_at'        => now(),
                'updated_at'        => now(),
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('expired_ohlc')->upsert(
                $chunk,
                ['instrument_key', 'interval', 'timestamp'],
                ['open', 'high', 'low', 'close', 'volume', 'open_interest', 'expiry', 'strike', 'updated_at']
            );
        }
    }
}
