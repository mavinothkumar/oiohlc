<?php

// app/Http/Controllers/OhlcController.php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;


class OhlcChartController extends Controller {
    // ── Configurable interval ────────────────────────────────────────────────
    const STEP_INTERVAL = '5minute';
    const STEP_MINUTES = 5;
    const STEP_MARKET_START = '09:15';
    const STEP_MARKET_END = '15:30';

    public function index() {
        // initial page – you can preload symbols or dates if needed
        return view( 'options-chart' );
    }

    public function expiries( Request $request ) {
        $request->validate( [
            'underlying_symbol' => 'required|string',
            'date'              => 'required|date',
        ] );

        $symbol = $request->underlying_symbol;
        $date   = $request->date;
        [ $prevDay, $spot ] = $this->getPrevDayAndSpot( $symbol, $date );

        // build full-day range for the selected date
        $startOfDay = $date . ' 00:00:00';
        $endOfDay   = $date . ' 23:59:59';

        $expiries = DB::table( 'expired_ohlc' )
                      ->where( 'underlying_symbol', $symbol )
                      ->where( 'expiry', '>=', $startOfDay )
                      ->where( 'timestamp', '>=', $startOfDay )
                      ->where( 'timestamp', '<=', $endOfDay )
                      ->limit( 1 )
                      ->pluck( 'expiry' );


        $atmStrike    = null;
        $expiryForAtm = $expiries->first();

        if ( $expiryForAtm ) {
            // use same date (or $prevDay) depending on how you define ATM day
            $atmStrike = $this->getAtmStrikeForDay( $symbol, $expiryForAtm, $date, $prevDay );
        }

        return response()->json( [
            'expiries'   => $expiries,
            'spot'       => $spot,
            'atm_strike' => $atmStrike,
        ] );
    }

    protected function getPrevDayAndSpot( string $symbol, string $date ): array {
        // previous working day from nse_working_days
        $prevDay = DB::table( 'nse_working_days' )
                     ->where( 'working_date', '<', $date )
                     ->orderBy( 'working_date', 'desc' )
                     ->value( 'working_date' );

        if ( ! $prevDay ) {
            return [ null, null ];
        }

        // spot = previous day close of index (interval 'day')
        $spot = DB::table( 'expired_ohlc' )
                  ->where( 'underlying_symbol', $symbol )
                  ->where( 'instrument_type', 'INDEX' )
                  ->where( 'interval', 'day' )
                  ->whereDate( 'timestamp', $prevDay )
                  ->value( 'close' );

        if ( is_null( $spot ) ) {
            $spot = DB::table( 'daily_trend' )
                      ->where( 'symbol_name', $symbol )
                      ->where( 'quote_date', $prevDay )
                      ->value( 'index_close' );
        }

        if ( is_null( $spot ) ) {
            $table = $this->getOptionChainTable( $prevDay );
            $spot  = DB::table( $table )
                       ->where( 'trading_symbol', $symbol )
                       ->whereBetween( 'captured_at', [ "{$prevDay} 09:00:00", "{$prevDay} 15:35:00" ] )
                       ->orderByDesc( 'captured_at' )
                       ->value( 'underlying_spot_price' );
        }

        return [ $prevDay, $spot ? (float) $spot : null ];
    }

    protected function getOptionChainTable( string $date ): string {
        $isLiveToday = ( $date === today()->toDateString() ) && DB::table( 'option_chains' )->limit( 1 )->exists();

        return $isLiveToday ? 'option_chains' : 'option_chains_history';
    }

    protected function normalizeBuildUp( ?string $buildUp, float $diffPrice, float $diffOi ): ?string {
        if ( $buildUp ) {
            $map = [
                'Long Build'    => 'LB',
                'Long Buildup'  => 'LB',
                'LB'            => 'LB',
                'Short Build'   => 'SB',
                'Short Buildup' => 'SB',
                'SB'            => 'SB',
                'Short Cover'   => 'SC',
                'SC'            => 'SC',
                'Long Unwind'   => 'LU',
                'LU'            => 'LU',
            ];
            if ( isset( $map[ $buildUp ] ) ) {
                return $map[ $buildUp ];
            }
        }

        if ( $diffOi > 0 ) {
            return $diffPrice >= 0 ? 'LB' : 'SB';
        }
        if ( $diffOi < 0 ) {
            return $diffPrice >= 0 ? 'SC' : 'LU';
        }

        return null;
    }

    protected function fetch5mCandlesFromOptionChains( string $symbol, string $expiry, string $date, array $strikes ): \Illuminate\Support\Collection {
        if ( empty( $strikes ) ) {
            return collect();
        }

        $table = $this->getOptionChainTable( $date );
        $rows  = DB::table( $table )
                   ->where( 'trading_symbol', $symbol )
                   ->where( 'expiry', $expiry )
                   ->whereIn( 'strike_price', $strikes )
                   ->whereIn( 'option_type', [ 'CE', 'PE' ] )
                   ->whereBetween( 'captured_at', [ "{$date} 09:15:00", "{$date} 15:30:00" ] )
                   ->orderBy( 'captured_at', 'asc' )
                   ->get( [ 'instrument_key', 'strike_price', 'option_type', 'ltp', 'oi', 'captured_at' ] );

        $keyMeta  = []; // instrument_key => ['strike' => float, 'type' => 'CE'|'PE']
        $oiByKey  = []; // "type|strike|bucketTs" => int
        $buckets  = [];

        foreach ( $rows as $row ) {
            $ts        = strtotime( $row->captured_at );
            $bucketTs  = (int) ( floor( $ts / 300 ) * 300 );
            $strikeKey = (float) $row->strike_price;
            $type      = $row->option_type;
            $price     = (float) $row->ltp;
            $oi        = (int) ( $row->oi ?? 0 );
            $key       = "{$type}|{$strikeKey}|{$bucketTs}";

            if ( ! empty( $row->instrument_key ) ) {
                $keyMeta[ $row->instrument_key ] = [
                    'strike' => $strikeKey,
                    'type'   => $type,
                ];
            }
            $oiByKey[ $key ] = $oi;

            if ( ! isset( $buckets[ $key ] ) ) {
                $buckets[ $key ] = (object) [
                    'strike'          => $strikeKey,
                    'instrument_type' => $type,
                    'open'            => $price,
                    'high'            => $price,
                    'low'             => $price,
                    'close'           => $price,
                    'open_interest'   => $oi,
                    'build_up'        => null,
                    'timestamp'       => date( 'Y-m-d H:i:s', $bucketTs ),
                ];
            } else {
                $buckets[ $key ]->high          = max( $buckets[ $key ]->high, $price );
                $buckets[ $key ]->low           = min( $buckets[ $key ]->low, $price );
                $buckets[ $key ]->close         = $price;
                $buckets[ $key ]->open_interest = $oi;
            }
        }

        // Prefer true 5-minute OHLC from ohlc_5m_quotes when available
        if ( ! empty( $keyMeta ) ) {
            $ohlc5m = DB::table( 'ohlc_5m_quotes' )
                        ->whereIn( 'instrument_key', array_keys( $keyMeta ) )
                        ->whereBetween( 'ts_at', [ "{$date} 09:15:00", "{$date} 15:30:00" ] )
                        ->orderBy( 'ts_at', 'asc' )
                        ->get( [ 'instrument_key', 'open', 'high', 'low', 'close', 'ts_at' ] );

            if ( $ohlc5m->isNotEmpty() ) {
                $result      = [];
                $lastOiBySer = [];
                foreach ( $ohlc5m as $c ) {
                    $meta = $keyMeta[ $c->instrument_key ] ?? null;
                    if ( ! $meta ) {
                        continue;
                    }
                    $ts       = strtotime( $c->ts_at );
                    $bucketTs = (int) ( floor( $ts / 300 ) * 300 );
                    $serKey   = "{$meta['type']}|{$meta['strike']}";
                    $oiKey    = "{$serKey}|{$bucketTs}";
                    $oi       = $oiByKey[ $oiKey ] ?? ( $lastOiBySer[ $serKey ] ?? 0 );
                    $lastOiBySer[ $serKey ] = $oi;

                    $result[] = (object) [
                        'strike'          => $meta['strike'],
                        'instrument_type' => $meta['type'],
                        'open'            => (float) $c->open,
                        'high'            => (float) $c->high,
                        'low'             => (float) $c->low,
                        'close'           => (float) $c->close,
                        'open_interest'   => $oi,
                        'build_up'        => null,
                        'timestamp'       => date( 'Y-m-d H:i:s', $bucketTs ),
                    ];
                }

                return collect( $result );
            }
        }

        // Fallback to 1-minute OHLC in ohlc_quotes (live) or ohlc_quotes_history (archived)
        $ohlcTable = ( $date === today()->toDateString() ) && DB::table( 'ohlc_quotes' )->limit( 1 )->exists()
            ? 'ohlc_quotes'
            : 'ohlc_quotes_history';

        $oneMin = DB::table( $ohlcTable )
                    ->where( 'trading_symbol', $symbol )
                    ->where( 'expiry_date', $expiry )
                    ->whereIn( 'strike_price', $strikes )
                    ->whereIn( 'instrument_type', [ 'CE', 'PE' ] )
                    ->whereBetween( 'ts_at', [ "{$date} 09:15:00", "{$date} 15:29:59" ] )
                    ->orderBy( 'ts_at', 'asc' )
                    ->get( [ 'strike_price', 'instrument_type', 'open', 'high', 'low', 'close', 'ts_at' ] );

        if ( $oneMin->isNotEmpty() ) {
            $agg         = [];
            $lastOiBySer = [];
            foreach ( $oneMin as $c ) {
                $ts        = strtotime( $c->ts_at );
                $bucketTs  = (int) ( floor( $ts / 300 ) * 300 );
                $strikeKey = (float) $c->strike_price;
                $type      = $c->instrument_type;
                $serKey    = "{$type}|{$strikeKey}";
                $oiKey     = "{$serKey}|{$bucketTs}";
                $oi        = $oiByKey[ $oiKey ] ?? ( $lastOiBySer[ $serKey ] ?? 0 );
                $lastOiBySer[ $serKey ] = $oi;

                if ( ! isset( $agg[ $oiKey ] ) ) {
                    $agg[ $oiKey ] = (object) [
                        'strike'          => $strikeKey,
                        'instrument_type' => $type,
                        'open'            => (float) $c->open,
                        'high'            => (float) $c->high,
                        'low'             => (float) $c->low,
                        'close'           => (float) $c->close,
                        'open_interest'   => $oi,
                        'build_up'        => null,
                        'timestamp'       => date( 'Y-m-d H:i:s', $bucketTs ),
                    ];
                } else {
                    $agg[ $oiKey ]->high          = max( $agg[ $oiKey ]->high, (float) $c->high );
                    $agg[ $oiKey ]->low           = min( $agg[ $oiKey ]->low, (float) $c->low );
                    $agg[ $oiKey ]->close         = (float) $c->close;
                    $agg[ $oiKey ]->open_interest = $oi;
                }
            }

            return collect( array_values( $agg ) );
        }

        return collect( array_values( $buckets ) );
    }

    protected function getAtmStrikeForDay( string $symbol, string $expiry, string $date, string $prevDay = '' ): ?int {
        $atm = DB::table( 'nse_atm_day_data' )
                 ->where( 'underlying_symbol', $symbol )
                 ->where( 'current_date', $date )->value( 'atm_strike' );

        if ( ! is_null( $atm ) ) {
            return (int) $atm;
        }

        $atm = DB::table( 'daily_trend' )
                 ->where( 'symbol_name', $symbol )
                 ->where( 'quote_date', $date )->value( 'strike' );

        if ( ! is_null( $atm ) ) {
            return (int) $atm;
        }

        // all CE daily bars for that day
        $ceRows = DB::table( 'expired_ohlc' )
                    ->where( 'underlying_symbol', $symbol )
                    ->whereDate( 'expiry', $expiry )
                    ->where( 'instrument_type', 'CE' )
                    ->where( 'interval', 'day' )
                    ->whereDate( 'timestamp', $date )
                    ->get( [ 'strike', 'close' ] );

        if ( $ceRows->isEmpty() ) {
            return null;
        }

        // all PE daily bars for that day, keyed by strike
        $peRows = DB::table( 'expired_ohlc' )
                    ->where( 'underlying_symbol', $symbol )
                    ->whereDate( 'expiry', $expiry )
                    ->where( 'instrument_type', 'PE' )
                    ->where( 'interval', 'day' )
                    ->whereDate( 'timestamp', $date )
                    ->get( [ 'strike', 'close' ] )
                    ->keyBy( 'strike' );

        $bestStrike = null;
        $bestDiff   = null;

        foreach ( $ceRows as $ce ) {
            $strike = (int) $ce->strike;
            $pe     = $peRows->get( $strike );
            if ( ! $pe ) {
                continue; // no matching PE for this strike
            }

            $diff = abs( (float) $ce->close - (float) $pe->close );
            if ( $bestDiff === null || $diff < $bestDiff ) {
                $bestDiff   = $diff;
                $bestStrike = $strike;
            }
        }

        return $bestStrike;
    }


    public function ohlc( Request $request ) {
        $request->validate( [
            'underlying_symbol' => 'required|string',
            'expiry'            => 'required|date',
            'date'              => 'required|date',
            'ce_instrument_key' => 'required|string',
            'pe_instrument_key' => 'required|string',
        ] );

//        $symbol = 'NIFTY';
//        $expiry = '2025-11-25';
//        $date   = '2025-11-19';
//        $ceKey  = 26000;
//        $peKey  = 26000;

        $symbol = $request->underlying_symbol;
        $expiry = $request->expiry;
        $date   = $request->date;
        $ceKey  = $request->ce_instrument_key;
        $peKey  = $request->pe_instrument_key;

        // previous working day (for backtesting – ignore `current`/`previous` flags)
        $prevDate = $date;
        DB::table( 'nse_working_days' )
          ->where( 'working_date', '<', $date )
          ->orderBy( 'working_date', 'desc' )
          ->value( 'working_date' );   // null if no earlier day

        // base for selected day
        $baseToday = DB::table( 'expired_ohlc' )
                       ->where( 'underlying_symbol', $symbol )
                       ->where( 'expiry', $expiry )
                       ->where( 'interval', '5minute' )
                       ->whereDate( 'timestamp', $date )
                       ->orderBy( 'timestamp', 'asc' );

        $ceToday = ( clone $baseToday )
            ->where( 'strike', $ceKey )
            ->where( 'instrument_type', 'CE' )
            ->select( 'open', 'high', 'low', 'close', 'timestamp' )
            ->groupBy( 'timestamp', 'open', 'high', 'low', 'close' ) // or better: groupBy('timestamp') with aggregates
            ->orderBy( 'timestamp', 'asc' )
            ->get();

        $peToday = ( clone $baseToday )
            ->where( 'strike', $peKey )
            ->where( 'instrument_type', 'PE' )
            ->select( 'open', 'high', 'low', 'close', 'timestamp' )
            ->groupBy( 'timestamp', 'open', 'high', 'low', 'close' ) // or better: groupBy('timestamp') with aggregates
            ->orderBy( 'timestamp', 'asc' )
            ->get();

        if ( $ceToday->isEmpty() && $peToday->isEmpty() ) {
            $todayCandles = $this->fetch5mCandlesFromOptionChains(
                $symbol,
                $expiry,
                $date,
                array_values( array_unique( [ (float) $ceKey, (float) $peKey ] ) )
            );
            $ceToday = $todayCandles->where( 'instrument_type', 'CE' )->where( 'strike', (float) $ceKey )->values();
            $peToday = $todayCandles->where( 'instrument_type', 'PE' )->where( 'strike', (float) $peKey )->values();
        }
        // previous working day data
        $cePrev = collect();
        $pePrev = collect();


        if ( $prevDate ) {
            $basePrev = DB::table( 'expired_ohlc' )
                          ->where( 'underlying_symbol', $symbol )
                          ->where( 'expiry', $expiry )
                          ->where( 'interval', '5minute' )
                          ->whereDate( 'timestamp', $prevDate )
                          ->orderBy( 'timestamp', 'asc' );

            $cePrev = ( clone $basePrev )
                ->where( 'strike', $ceKey )
                ->where( 'instrument_type', 'CE' )
                ->get( [ 'open', 'high', 'low', 'close', 'timestamp' ] );

            $pePrev = ( clone $basePrev )
                ->where( 'strike', $peKey )
                ->where( 'instrument_type', 'PE' )
                ->get( [ 'open', 'high', 'low', 'close', 'timestamp' ] );

            if ( $cePrev->isEmpty() && $pePrev->isEmpty() ) {
                $prevCandles = $this->fetch5mCandlesFromOptionChains(
                    $symbol,
                    $expiry,
                    $prevDate,
                    array_values( array_unique( [ (float) $ceKey, (float) $peKey ] ) )
                );
                $cePrev = $prevCandles->where( 'instrument_type', 'CE' )->where( 'strike', (float) $ceKey )->values();
                $pePrev = $prevCandles->where( 'instrument_type', 'PE' )->where( 'strike', (float) $peKey )->values();
            }
        }


        $map = fn( $row ) => [
            'time'  => strtotime( $row->timestamp ),
            'open'  => (float) $row->open,
            'high'  => (float) $row->high,
            'low'   => (float) $row->low,
            'close' => (float) $row->close,
        ];

        // previous‑day OHLC for marking lines
        $prevOhlcCe = $cePrev->isNotEmpty()
            ? [
                'open'  => (float) $cePrev->first()->open,
                'high'  => (float) $cePrev->max( 'high' ),
                'low'   => (float) $cePrev->min( 'low' ),
                'close' => (float) $cePrev->last()->close,
            ]
            : null;

        $prevOhlcPe = $pePrev->isNotEmpty()
            ? [
                'open'  => (float) $pePrev->first()->open,
                'high'  => (float) $pePrev->max( 'high' ),
                'low'   => (float) $pePrev->min( 'low' ),
                'close' => (float) $pePrev->last()->close,
            ]
            : null;

        return response()->json( [
            'prev_date'    => $prevDate,
            'ce_today'     => $ceToday->map( $map )->values(),
            'pe_today'     => $peToday->map( $map )->values(),
            'ce_prev'      => $cePrev->map( $map )->values(),
            'pe_prev'      => $pePrev->map( $map )->values(),
            'ce_prev_ohlc' => $prevOhlcCe,
            'pe_prev_ohlc' => $prevOhlcPe,
        ] );
    }

    protected function resolveExpiriesAndMidPoints( string $symbol, string $date, ?string $selectedExpiry = null ): array {
        $startOfDay = "{$date} 00:00:00";
        $endOfDay   = "{$date} 23:59:59";

        [ $prevDay, $spot ] = $this->getPrevDayAndSpot( $symbol, $date );

        $expiries = collect();
        if ( $prevDay ) {
            $expiries = DB::table( 'daily_trend' )
                          ->where( 'symbol_name', $symbol )
                          ->where( 'quote_date', $prevDay )
                          ->where( 'expiry_date', '>=', $date )
                          ->orderBy( 'expiry_date' )
                          ->pluck( 'expiry_date' );
        }

        if ( $expiries->isEmpty() ) {
            $expiries = DB::table( 'expired_expiries' )
                          ->where( 'underlying_symbol', $symbol )
                          ->where( 'instrument_type', 'OPT' )
                          ->where( 'expiry_date', '>=', $date )
                          ->orderBy( 'expiry_date' )
                          ->pluck( 'expiry_date' );
        }

        if ( $expiries->isEmpty() ) {
            $expiries = DB::table( 'nse_expiries' )
                          ->where( 'trading_symbol', $symbol )
                          ->where( 'instrument_type', 'OPT' )
                          ->where( 'expiry_date', '>=', $date )
                          ->orderBy( 'expiry_date' )
                          ->pluck( 'expiry_date' );
        }

        if ( $expiries->isEmpty() ) {
            $table    = $this->getOptionChainTable( $date );
            $expiries = DB::table( $table )
                          ->where( 'trading_symbol', $symbol )
                          ->whereBetween( 'captured_at', [ $startOfDay, $endOfDay ] )
                          ->distinct()
                          ->orderBy( 'expiry' )
                          ->pluck( 'expiry' );
        }

        $expiries     = $expiries->unique()->values();
        $expiryForAtm = ( $selectedExpiry && $expiries->contains( $selectedExpiry ) )
            ? $selectedExpiry
            : $expiries->first();

        $atmStrike = $expiryForAtm
            ? $this->getAtmStrikeForDay( $symbol, $expiryForAtm, $date, (string) $prevDay )
            : null;

        $dayTrend = DB::table( 'nse_atm_day_data' )
                      ->where( 'underlying_symbol', $symbol )
                      ->where( 'current_date', $date )
                      ->first();

        if ( ! $dayTrend ) {
            $dayTrend = DB::table( 'daily_trend' )
                          ->where( 'symbol_name', $symbol )
                          ->where( 'quote_date', $date )
                          ->first();
        }

        $openAtmStrike = ( $dayTrend && ! is_null( $dayTrend->current_day_index_open ) )
            ? (int) ( round( (float) $dayTrend->current_day_index_open / 50 ) * 50 )
            : null;

        if ( is_null( $openAtmStrike ) ) {
            $table     = $this->getOptionChainTable( $date );
            $firstSpot = DB::table( $table )
                           ->where( 'trading_symbol', $symbol )
                           ->whereBetween( 'captured_at', [ "{$date} 09:15:00", "{$date} 09:20:00" ] )
                           ->orderBy( 'captured_at' )
                           ->value( 'underlying_spot_price' );

            if ( ! is_null( $firstSpot ) ) {
                $openAtmStrike = (int) ( round( (float) $firstSpot / 50 ) * 50 );
            }
        }

        $openAtmStrike = $openAtmStrike ?? $atmStrike;

        $cwMidPoint     = null;
        $nwMidPoint     = null;
        $nextExpiryDate = null;

        $trendQueryDate = $prevDay ?: $date;
        $prevTrends     = DB::table( 'daily_trend' )
                            ->where( 'symbol_name', $symbol )
                            ->where( 'quote_date', $trendQueryDate )
                            ->orderBy( 'expiry_date' )
                            ->get( [ 'expiry_date', 'mid_point' ] );

        if ( $prevTrends->isNotEmpty() ) {
            $cwRow = $expiryForAtm
                ? ( $prevTrends->firstWhere( 'expiry_date', $expiryForAtm ) ?? $prevTrends->first( fn( $r ) => $r->expiry_date >= $expiryForAtm ) )
                : $prevTrends->first();

            if ( $cwRow ) {
                $cwMidPoint = (float) $cwRow->mid_point;
                $nwRow      = $prevTrends->first( fn( $r ) => $r->expiry_date > $cwRow->expiry_date );
                if ( $nwRow ) {
                    $nwMidPoint     = (float) $nwRow->mid_point;
                    $nextExpiryDate = $nwRow->expiry_date;
                }
            }
        }

        if ( is_null( $cwMidPoint ) && $dayTrend && isset( $dayTrend->mid_point ) ) {
            $cwMidPoint = (float) $dayTrend->mid_point;
        }

        return [
            'prev_day'         => $prevDay,
            'spot'             => $spot,
            'expiries'         => $expiries->all(),
            'expiry'           => $expiryForAtm,
            'next_expiry_date' => $nextExpiryDate,
            'atm_strike'       => $atmStrike,
            'open_atm_strike'  => $openAtmStrike,
            'cw_mid_point'     => $cwMidPoint,
            'nw_mid_point'     => $nwMidPoint,
        ];
    }

    public function multiExpiries( Request $request ) {
        $request->validate( [
            'underlying_symbol' => 'required|string',
            'date'              => 'required|date',
            'expiry'            => 'nullable|date',
        ] );

        $symbol   = strtoupper( $request->underlying_symbol );
        $date     = $request->date;
        $resolved = $this->resolveExpiriesAndMidPoints( $symbol, $date, $request->input( 'expiry' ) );

        return response()->json( [
            'expiries'         => $resolved['expiries'],
            'expiry'           => $resolved['expiry'],
            'next_expiry_date' => $resolved['next_expiry_date'],
            'spot'             => $resolved['spot'],
            'atm_strike'       => $resolved['atm_strike'],
            'open_atm_strike'  => $resolved['open_atm_strike'],
            'cw_mid_point'     => $resolved['cw_mid_point'],
            'nw_mid_point'     => $resolved['nw_mid_point'],
            'date'             => $date,
        ] );
    }

    public function multiOhlc( Request $request ) {
        $request->validate( [
            'underlying_symbol' => 'nullable|string',
            'date'              => 'required|date',
            'expiry'            => 'required|date',
            'strikes'           => 'required',
        ] );

        $symbol     = strtoupper( $request->input( 'underlying_symbol', 'NIFTY' ) );
        $date       = $request->input( 'date' );
        $expiry     = $request->input( 'expiry' );
        $rawStrikes = $request->input( 'strikes' );
        $strikes    = is_array( $rawStrikes )
            ? $rawStrikes
            : explode( ',', (string) $rawStrikes );
        $strikes    = array_values( array_unique( array_filter( array_map( 'floatval', $strikes ) ) ) );
        sort( $strikes );

        $rows = DB::table( 'expired_ohlc' )
                  ->where( 'underlying_symbol', $symbol )
                  ->where( 'expiry', $expiry )
                  ->where( 'interval', '5minute' )
                  ->whereDate( 'timestamp', $date )
                  ->whereIn( 'strike', $strikes )
                  ->whereIn( 'instrument_type', [ 'CE', 'PE' ] )
                  ->orderBy( 'timestamp', 'asc' )
                  ->get( [ 'strike', 'instrument_type', 'open', 'high', 'low', 'close', 'open_interest', 'build_up', 'timestamp' ] );

        if ( $rows->isEmpty() ) {
            $rows = $this->fetch5mCandlesFromOptionChains( $symbol, $expiry, $date, $strikes );
        }

        $charts = [];
        foreach ( $strikes as $s ) {
            $charts[ (string) (int) $s ] = [ 'ce' => [], 'pe' => [] ];
        }

        $prevBySeries = [];
        foreach ( $rows as $row ) {
            $key  = (string) (int) (float) $row->strike;
            $type = strtolower( $row->instrument_type );
            if ( ! isset( $charts[ $key ][ $type ] ) ) {
                continue;
            }

            $seriesKey = "{$key}|{$type}";
            $close     = (float) $row->close;
            $oi        = (int) ( $row->open_interest ?? 0 );
            $prev      = $prevBySeries[ $seriesKey ] ?? null;

            $diffPrice = $prev ? ( $close - $prev['close'] ) : ( $close - (float) $row->open );
            $diffOi    = $prev ? ( $oi - $prev['oi'] ) : 0;
            $bu        = $this->normalizeBuildUp( $row->build_up ?? null, $diffPrice, $diffOi );

            $prevBySeries[ $seriesKey ] = [ 'close' => $close, 'oi' => $oi ];

            $charts[ $key ][ $type ][] = [
                'time'  => strtotime( $row->timestamp ),
                'open'  => (float) $row->open,
                'high'  => (float) $row->high,
                'low'   => (float) $row->low,
                'close' => $close,
                'oi'    => $oi,
                'bu'    => $bu,
            ];
        }

        return response()->json( [
            'symbol' => $symbol,
            'date'   => $date,
            'expiry' => $expiry,
            'charts' => $charts,
        ] );
    }

    public function multiIndex( Request $request ) {
        $request->validate( [
            'symbol'            => 'nullable|string',
            'quote_date'        => 'nullable|date',
            'expiry_date'       => 'nullable|date',
            'atm_strike'        => 'nullable|numeric',
            'strikes_each_side' => 'nullable|integer|min:1|max:10',
        ] );

        $symbol          = strtoupper( $request->input( 'symbol', 'NIFTY' ) );
        $strikesEachSide = (int) $request->input( 'strikes_each_side', 5 );

        $quoteDate = $request->input( 'quote_date' );
        if ( ! $quoteDate ) {
            $quoteDate = DB::table( 'nse_working_days' )
                           ->where( 'current', 1 )
                           ->value( 'working_date' )
                         ?: DB::table( 'nse_working_days' )
                              ->where( 'working_date', '<=', today()->toDateString() )
                              ->orderByDesc( 'working_date' )
                              ->value( 'working_date' )
                         ?: today()->toDateString();
        }

        $resolved      = $this->resolveExpiriesAndMidPoints( $symbol, $quoteDate, $request->input( 'expiry_date' ) );
        $expiryDate    = $resolved['expiry'];
        $openAtmStrike = $resolved['open_atm_strike'];
        $centerAtm     = $request->filled( 'atm_strike' )
            ? (int) $request->input( 'atm_strike' )
            : $openAtmStrike;

        $strikes = [];
        if ( $centerAtm ) {
            $step = str_contains( $symbol, 'BANK' ) ? 100 : 50;
            for ( $i = -$strikesEachSide; $i <= $strikesEachSide; $i++ ) {
                $strikes[] = $centerAtm + ( $i * $step );
            }
        }

        return view( 'options-chart-multi', [
            'symbol'          => $symbol,
            'quoteDate'       => $quoteDate,
            'expiryDate'      => $expiryDate,
            'expiries'        => $resolved['expiries'],
            'nextExpiryDate'  => $resolved['next_expiry_date'],
            'spot'            => $resolved['spot'],
            'openAtmStrike'   => $openAtmStrike,
            'centerAtm'       => $centerAtm,
            'strikesEachSide' => $strikesEachSide,
            'strikes'         => $strikes,
            'cwMidPoint'      => $resolved['cw_mid_point'],
            'nwMidPoint'      => $resolved['nw_mid_point'],
        ] );
    }

    /**
     * Page load — filter form only, no charts yet.
     */
    public function chartStepIndex( Request $request ) {
        $request->validate( [
            'symbol'     => 'nullable|string',
            'quote_date' => 'nullable|date',
            'expiry'     => 'nullable|date',
            'strikes'    => 'nullable|array|max:6',
            'strikes.*'  => 'nullable|numeric',
            'saturation' => 'nullable|numeric',
        ] );

        $strikes = array_filter(
            (array) $request->input( 'strikes', [] ),
            fn( $v ) => $v !== null && $v !== ''
        );
        $strikes = array_map( 'floatval', array_values( $strikes ) );

        return view( 'test.options-chart-step', [
            'symbol'     => $request->input( 'symbol', 'NIFTY' ),
            'quote_date' => $request->input( 'quote_date' ),
            'expiry'     => $request->input( 'expiry' ),
            'strikes'    => $strikes,
            'saturation' => (float) $request->input( 'saturation', 5 ),
            'slots'      => $this->buildChartSlots(),
            'interval'   => self::STEP_INTERVAL,
        ] );
    }

    /**
     * AJAX — returns OHLC data for ALL strikes for a single time slot.
     * Front-end renders a chart per strike.
     */
    public function chartStepSlot( Request $request ) {
        $request->validate( [
            'symbol'     => 'required|string',
            'quote_date' => 'required|date',
            'expiry'     => 'required|date',
            'strikes'    => 'required|array',
            'strikes.*'  => 'required|numeric',
            'slot_index' => 'required|integer|min:0',
            'saturation' => 'nullable|numeric',
        ] );

        $symbol     = $request->input( 'symbol' );
        $date       = $request->input( 'quote_date' );
        $expiry     = $request->input( 'expiry' );
        $strikes    = array_map( 'floatval', $request->input( 'strikes' ) );
        $slotIdx    = (int) $request->input( 'slot_index' );
        $saturation = (float) $request->input( 'saturation', 5 );

        $slots = $this->buildChartSlots();

        if ( ! isset( $slots[ $slotIdx ] ) ) {
            return response()->json( [ 'error' => 'Invalid slot index' ], 422 );
        }

        $currSlot = $slots[ $slotIdx ]; // e.g. "09:20"

        // ── avgAtm from daily_trend ───────────────────────────────────────────
//        $trend  = DB::table('daily_trend')
//                    ->where('symbol_name', $symbol)
//                    ->where('quote_date', $date)
//                    ->where('expiry_date', $expiry)
//                    ->first();

        $trend = DB::table( 'nse_atm_day_data' )
                   ->where( 'underlying_symbol', $symbol )
                   ->where( 'current_date', $date )
                   ->where( 'current_expiry_date', $expiry )
                   ->first();

        $avgAtm = (float) $trend->mid_point;

        // ── Fetch candles from 09:15 up to current slot ───────────────────────
        $rows = DB::table( 'expired_ohlc' )
                  ->where( 'underlying_symbol', $symbol )
                  ->where( 'expiry', $expiry )
                  ->where( 'interval', self::STEP_INTERVAL )
                  ->whereDate( 'timestamp', $date )
                  ->whereIn( 'strike', $strikes )
                  ->whereIn( 'instrument_type', [ 'CE', 'PE' ] )
                  ->whereRaw( "TIME(timestamp) <= ?", [ $currSlot . ':00' ] )
                  ->orderBy( 'timestamp', 'asc' )
                  ->distinct()
                  ->get( [ 'strike', 'instrument_type', 'open', 'high', 'low', 'close', 'volume', 'open_interest', 'timestamp' ] );

        // ── Group: [strike][type][] = candle array ────────────────────────────
        $grouped = [];
        foreach ( $rows as $row ) {
            $grouped[ (float) $row->strike ][ $row->instrument_type ][] = [
                'time'  => strtotime( $row->timestamp ),
                'open'  => (float) $row->open,
                'high'  => (float) $row->high,
                'low'   => (float) $row->low,
                'close' => (float) $row->close,
                'oi'    => (float) $row->open_interest,
                'vol'   => (float) $row->volume,
            ];
        }

        // ── First candle (09:15) high/low per strike — for reference lines ────
        $firstSlot    = $slots[0]; // "09:15"
        $firstCandles = DB::table( 'expired_ohlc' )
                          ->where( 'underlying_symbol', $symbol )
                          ->where( 'expiry', $expiry )
                          ->where( 'interval', self::STEP_INTERVAL )
                          ->whereDate( 'timestamp', $date )
                          ->whereIn( 'strike', $strikes )
                          ->whereIn( 'instrument_type', [ 'CE', 'PE' ] )
                          ->whereRaw( "TIME(timestamp) = ?", [ $firstSlot . ':00' ] )
                          ->get( [ 'strike', 'instrument_type', 'high', 'low' ] );

        $firstCandleLines = [];
        foreach ( $firstCandles as $fc ) {
            $firstCandleLines[ (float) $fc->strike ][ $fc->instrument_type ] = [
                'high' => (float) $fc->high,
                'low'  => (float) $fc->low,
            ];
        }

        // ── Cell badge data ───────────────────────────────────────────────────
        $cellData = [];
        foreach ( $strikes as $strike ) {
            $ceCandles = $grouped[ $strike ]['CE'] ?? [];
            $peCandles = $grouped[ $strike ]['PE'] ?? [];
            $ce        = end( $ceCandles ) ?: null;
            $pe        = end( $peCandles ) ?: null;

            if ( $ce && $pe ) {
                $diff                = round( $ce['close'] - $pe['close'], 2 );
                $inBand              = abs( $diff ) <= $saturation;
                $cellData[ $strike ] = [
                    'ce_close'  => $ce['close'],
                    'ce_open'   => $ce['open'],
                    'ce_high'   => $ce['high'],
                    'ce_low'    => $ce['low'],
                    'pe_close'  => $pe['close'],
                    'pe_open'   => $pe['open'],
                    'pe_high'   => $pe['high'],
                    'pe_low'    => $pe['low'],
                    'ce_side'   => $ce['close'] >= $ce['open'] ? 'green' : 'red',
                    'pe_side'   => $pe['close'] >= $pe['open'] ? 'green' : 'red',
                    'diff'      => $diff,
                    'in_band'   => $inBand,
                    'direction' => $ce['close'] > $pe['close'] ? 'CE_SELL' : 'PE_SELL',
                ];
            }
        }

        return response()->json( [
            'slot_index'         => $slotIdx,
            'label'              => $currSlot,
            'total_slots'        => count( $slots ),
            'strikes'            => $strikes,
            'ohlc'               => $grouped,
            'cells'              => $cellData,
            'saturation'         => $saturation,
            'avg_atm'            => $avgAtm,      // ← horizontal line value
            'first_candle_lines' => $firstCandleLines, // ← CE/PE high+low of 09:15
        ] );
    }


    /**
     * Build ordered slot labels: ["09:15","09:20",...]
     */
    private function buildChartSlots(): array {
        $slots = [];
        $start = strtotime( self::STEP_MARKET_START );
        $end   = strtotime( self::STEP_MARKET_END );
        $step  = self::STEP_MINUTES * 60;

        for ( $t = $start; $t <= $end; $t += $step ) {
            $slots[] = date( 'H:i', $t );
        }

        return $slots;
    }


}
