<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class SyncNiftyOptionsHistoryCommand extends Command
{
    protected $signature = 'options:sync-nifty-history
                            {--from= : Start date (YYYY-MM-DD)}
                            {--to= : End date (YYYY-MM-DD)}
                            {--date= : Specific date (YYYY-MM-DD)}
                            {--expiry= : Target expiry (YYYY-MM-DD)}
                            {--replace : Delete existing NIFTY rows for the target date/expiry before inserting}';

    protected $description = 'Sync historical 5m CE/PE candles with OI and build-up for NIFTY options from Upstox API into option_chains_history';

    public function handle(): int
    {
        $specificDate = $this->option('date');
        $fromDate     = $this->option('from');
        $toDate       = $this->option('to');
        $targetExpiry = $this->option('expiry');
        $replace      = (bool) $this->option('replace');

        $todayStr = Carbon::now('Asia/Kolkata')->toDateString();

        if ($specificDate) {
            $from = $specificDate;
            $to   = $specificDate;
        } else {
            $from = $fromDate ?: $todayStr;
            $to   = $toDate ?: $todayStr;
        }

        if (!$targetExpiry) {
            $targetExpiry = DB::table('nse_expiries')
                ->where('trading_symbol', 'NIFTY')
                ->where('instrument_type', 'OPT')
                ->where('expiry_date', '>=', $to)
                ->orderBy('expiry_date')
                ->value('expiry_date');
        }

        if (!$targetExpiry) {
            $this->error("No NIFTY option expiry found for range {$from} to {$to}.");
            return self::FAILURE;
        }

        $this->info("Syncing NIFTY options 5m history: {$from} -> {$to} | expiry: {$targetExpiry}");

        // Resolve NIFTY option contracts for this expiry from instruments or option_chains_history
        $contracts = DB::table('instruments')
            ->where('underlying_symbol', 'NIFTY')
            ->where('expiry', $targetExpiry)
            ->whereIn('instrument_type', ['CE', 'PE'])
            ->select('instrument_key', 'strike_price', 'instrument_type as option_type')
            ->distinct()
            ->get();

        if ($contracts->isEmpty()) {
            $contracts = DB::table('option_chains_history')
                ->where('trading_symbol', 'NIFTY')
                ->where('expiry', $targetExpiry)
                ->whereBetween('captured_at', ["{$from} 09:00:00", "{$to} 15:35:00"])
                ->select('instrument_key', 'strike_price', 'option_type')
                ->distinct()
                ->get();
        }

        if ($contracts->isEmpty()) {
            $this->error("No NIFTY option contracts found for expiry {$targetExpiry}.");
            return self::FAILURE;
        }

        // Preload NIFTY 5m spot closes
        $indexSpots = DB::table('ohlc_5m_quotes')
            ->where(function ($q) {
                $q->where('instrument_key', 'NSE_INDEX|Nifty 50')
                  ->orWhere('trading_symbol', 'Nifty 50')
                  ->orWhere('trading_symbol', 'NIFTY');
            })
            ->whereBetween('ts_at', ["{$from} 09:00:00", "{$to} 15:35:00"])
            ->pluck('close', 'ts_at')
            ->toArray();

        $this->info("Found {$contracts->count()} contracts. Spot bars loaded: " . count($indexSpots));

        if ($replace) {
            $deleted = DB::table('option_chains_history')
                ->where('trading_symbol', 'NIFTY')
                ->where('expiry', $targetExpiry)
                ->whereBetween('captured_at', ["{$from} 09:00:00", "{$to} 15:35:00"])
                ->delete();
            $this->warn("Replaced {$deleted} existing rows for NIFTY expiry {$targetExpiry} ({$from}..{$to}).");
        }

        $token = config('services.upstox.analytics_token');
        $totalInserted = 0;
        $batch = [];

        foreach ($contracts->chunk(10) as $chunk) {
            $chunkList = $chunk->values();

            $responses = Http::pool(function (Pool $pool) use ($chunkList, $from, $to, $token) {
                foreach ($chunkList as $idx => $contract) {
                    $encodedKey = urlencode($contract->instrument_key);
                    $url = "https://api.upstox.com/v3/historical-candle/{$encodedKey}/minutes/5/{$to}/{$from}";
                    $pool->as((string) $idx)
                        ->withHeaders([
                            'Accept'        => 'application/json',
                            'Authorization' => "Bearer {$token}",
                        ])
                        ->timeout(10)
                        ->get($url);
                }
            });

            foreach ($chunkList as $idx => $contract) {
                $resp = $responses[(string) $idx] ?? null;
                if (!$resp || $resp instanceof \Throwable || !$resp->successful()) {
                    continue;
                }

                $candles = $resp->json('data.candles') ?? [];
                if (empty($candles)) {
                    continue;
                }

                // Upstox returns newest-first; sort ascending so diff_oi / diff_ltp / build_up are chronological
                usort($candles, fn($a, $b) => strcmp($a[0], $b[0]));

                $prevByDate = [];
                $cumVolByDate = [];

                foreach ($candles as $candle) {
                    $tsKolkata  = Carbon::parse(substr($candle[0], 0, 19), 'Asia/Kolkata')->format('Y-m-d H:i:s');
                    $candleDate = substr($tsKolkata, 0, 10);
                    $timePart   = substr($tsKolkata, 11, 8);

                    if ($candleDate < $from || $candleDate > $to) {
                        continue;
                    }
                    if ($timePart < '09:15:00' || $timePart > '15:30:00') {
                        continue;
                    }

                    $close = (float) $candle[4];
                    $vol5m = (int) $candle[5];
                    $oi    = (int) ($candle[6] ?? 0);

                    $cumVolByDate[$candleDate] = ($cumVolByDate[$candleDate] ?? 0) + $vol5m;
                    $prev = $prevByDate[$candleDate] ?? null;

                    $diffLtp = $prev ? round($close - $prev['ltp'], 2) : null;
                    $diffOi  = $prev ? ($oi - $prev['oi']) : null;
                    $diffVol = $prev ? $vol5m : null;

                    $buildUp = null;
                    if (!is_null($diffOi) && !is_null($diffLtp) && $diffOi != 0 && $diffLtp != 0) {
                        if ($diffLtp > 0 && $diffOi > 0) {
                            $buildUp = 'Long Build';
                        } elseif ($diffLtp < 0 && $diffOi > 0) {
                            $buildUp = 'Short Build';
                        } elseif ($diffLtp > 0 && $diffOi < 0) {
                            $buildUp = 'Short Cover';
                        } elseif ($diffLtp < 0 && $diffOi < 0) {
                            $buildUp = 'Long Unwind';
                        }
                    }

                    $spotPrice = $indexSpots[$tsKolkata]
                        ?? ($indexSpots["{$candleDate} 15:25:00"] ?? null);

                    $batch[] = [
                        'instrument_key'        => $contract->instrument_key,
                        'underlying_key'        => 'NSE_INDEX|Nifty 50',
                        'trading_symbol'        => 'NIFTY',
                        'expiry'                => $targetExpiry,
                        'strike_price'          => $contract->strike_price,
                        'option_type'           => $contract->option_type,
                        'ltp'                   => $close,
                        'diff_ltp'              => $diffLtp,
                        'volume'                => $cumVolByDate[$candleDate],
                        'diff_volume'           => $diffVol,
                        'oi'                    => $oi,
                        'diff_oi'               => $diffOi,
                        'close_price'           => $close,
                        'underlying_spot_price' => $spotPrice,
                        'captured_at'           => $tsKolkata,
                        'created_at'            => $tsKolkata,
                        'updated_at'            => $tsKolkata,
                        'build_up'              => $buildUp,
                    ];

                    $prevByDate[$candleDate] = [
                        'ltp' => $close,
                        'oi'  => $oi,
                    ];

                    if (count($batch) >= 500) {
                        DB::table('option_chains_history')->insert($batch);
                        $totalInserted += count($batch);
                        $batch = [];
                    }
                }
            }

            usleep(100000); // 100ms pause between 10-request pools
        }

        if (!empty($batch)) {
            DB::table('option_chains_history')->insert($batch);
            $totalInserted += count($batch);
        }

        Cache::store('file')->flush();

        $this->info("Completed NIFTY options 5m sync! Inserted {$totalInserted} rows into option_chains_history.");
        return self::SUCCESS;
    }
}
