<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\DailyTrend;
use App\Models\DailyOhlcQuote;
use Illuminate\Support\Facades\DB;

class PopulateDailyTrend extends Command {
    protected $signature = 'trend:populate-daily {--date= : Specific date YYYY-MM-DD}';
    protected $description = 'Populate daily trend data from yesterday\'s OHLC';

    public function handle() {

        $targetDate  = DB::table( 'nse_working_days' )
                         ->where( 'previous', 1 )->orWhere( 'current', 1 )
                         ->get();
        $currentDay  = '';
        $previousDay = '';

        foreach ( $targetDate as $day ) {
            if ( $day->current === 1 ) {
                $currentDay = $day->working_date;
            }
            if ( $day->previous === 1 ) {
                $previousDay = $day->working_date;
            }
        }

        if ( ! $previousDay ) {
            $this->error( "No working day found for {$previousDay}" );

            return 1;
        }

        $symbols = [ 'NIFTY', 'BANKNIFTY', 'SENSEX' ]; //, 'FINNIFTY'
        $saved   = 0;

        foreach ($symbols as $symbol) {

            $referenceDate = $currentDay ?: $previousDay;

            $expiries = DB::table('nse_expiries')
                          ->where('instrument_type', 'OPT')
                          ->where('trading_symbol', $symbol)
                          ->where('expiry_date', '>=', $referenceDate)
                          ->orderBy('expiry_date', 'asc')
                          ->limit(4)
                          ->get();

            if ($expiries->isEmpty()) {
                $expiries = DB::table('nse_expiries')
                              ->where('instrument_type', 'OPT')
                              ->where('trading_symbol', $symbol)
                              ->where(function ($q) {
                                  $q->where('is_current', 1)
                                    ->orWhere('is_next', 1);
                              })
                              ->orderBy('expiry_date', 'asc')
                              ->get();
            }

            foreach ($expiries as $expiryRow) {

                $data = $this->calculateTrendData(
                    $previousDay,
                    $currentDay,
                    $symbol,
                    $expiryRow->expiry_date
                );

                if ($data) {
                    DailyTrend::updateOrCreate(
                        [
                            'quote_date'  => $previousDay,
                            'symbol_name' => $symbol,
                            'expiry_date' => $expiryRow->expiry_date,
                        ],
                        $data
                    );

                    $saved++;
                }
            }
        }

        $this->info( "Saved/updated {$saved} records for {$previousDay}" );

        return 0;
    }

    private function calculateTrendData(
        $quoteDate,
        $currentDay,
        $symbol,
        $expiryDate
    ) {
        $buildExpiredDailyTrend = new BuildExpiredDailyTrend();

        $indexRow = DailyOhlcQuote::where('option_type', 'INDEX')
                                  ->where('quote_date', $quoteDate)
                                  ->where('symbol_name', $symbol)
                                  ->first();

        if (!$indexRow) {
            return null;
        }

        $options = DailyOhlcQuote::where('quote_date', $quoteDate)
                                 ->where('symbol_name', $symbol)
                                 ->whereIn('option_type', ['CE', 'PE'])
                                 ->where('expiry_date', $expiryDate)
                                 ->get();

        if ($options->isEmpty()) {
            return null;
        }

        $bestPair = $buildExpiredDailyTrend->findBestPair(
            $options,
            $symbol,
            true
        );

        if (!$bestPair) {
            return null;
        }

        $strike   = $bestPair['strike'];
        $ce       = $bestPair['ce'];
        $pe       = $bestPair['pe'];

        $ceClose  = $ce->close;
        $peClose  = $pe->close;
        $sumClose = $ceClose + $peClose;

        $atmData = $buildExpiredDailyTrend->findNearestAtmPair(
            $options,
            $strike,
            $symbol,
            true
        );

        $atm_ce       = $atmData['atm_ce'];
        $atm_pe       = $atmData['atm_pe'];
        $atm_ce_close = $atmData['atm_ce_close'];
        $atm_pe_close = $atmData['atm_pe_close'];
        $atm_ce_high  = $atmData['atm_ce_high'];
        $atm_pe_high  = $atmData['atm_pe_high'];
        $atm_ce_low   = $atmData['atm_ce_low'];
        $atm_pe_low   = $atmData['atm_pe_low'];

        $earthValue = ($indexRow->high - $indexRow->low) * 0.2611;

        $ceType = $buildExpiredDailyTrend->computeType(
            $ce,
            $symbol
        );

        $peType = $buildExpiredDailyTrend->computeType(
            $pe,
            $symbol
        );

        $marketType = $buildExpiredDailyTrend->computeMarketType(
            $ceType,
            $peType
        );

        $midPoint = $sumClose / 2;

        return [
            'quote_date'      => $quoteDate,
            'trading_date'    => $currentDay,
            'symbol_name'     => $symbol,

            'index_high'      => $indexRow->high,
            'index_low'       => $indexRow->low,
            'index_close'     => $indexRow->close,
            'index_day_range' => $indexRow->high - $indexRow->low,

            'earth_value'     => $earthValue,

            'strike'          => $strike,

            'ce_high'         => $ce->high,
            'ce_low'          => $ce->low,
            'ce_close'        => $ceClose,

            'pe_high'         => $pe->high,
            'pe_low'          => $pe->low,
            'pe_close'        => $peClose,

            'min_r'           => $strike + $ceClose,
            'min_s'           => $strike - $peClose,

            'max_r'           => $strike + $sumClose,
            'max_s'           => $strike - $sumClose,

            'expiry_date'     => $expiryDate,

            'market_type'     => $marketType,
            'ce_type'         => $ceType,
            'pe_type'         => $peType,

            'mid_point'       => $midPoint,

            'atm_ce'          => $atm_ce,
            'atm_pe'          => $atm_pe,

            'atm_ce_close'    => $atm_ce_close,
            'atm_pe_close'    => $atm_pe_close,

            'atm_ce_high'     => $atm_ce_high,
            'atm_pe_high'     => $atm_pe_high,

            'atm_ce_low'      => $atm_ce_low,
            'atm_pe_low'      => $atm_pe_low,
        ];
    }

    private function findBestPair( $options ) {
        $groupedByStrike = $options->groupBy( 'strike' );
        $bestPair        = null;
        $bestDiff        = null;

        foreach ( $groupedByStrike as $strike => $contracts ) {
            $ce = $contracts->firstWhere( 'option_type', 'CE' );
            $pe = $contracts->firstWhere( 'option_type', 'PE' );

            if ( ! $ce || ! $pe ) {
                continue;
            }

            $diff = abs( $ce->close - $pe->close );
            if ( $bestDiff === null || $diff < $bestDiff ) {
                $bestDiff = $diff;
                $bestPair = [
                    'strike' => $strike,
                    'ce'     => $ce,
                    'pe'     => $pe,
                ];
            }
        }

        return $bestPair;
    }

    private function computeType( $contract, string $symbol ): string {
        $high  = $contract->high;
        $low   = $contract->low;
        $close = $contract->close;

        $highCloseDiff = max( 0, $high - $close );
        $closeLowDiff  = max( 0, $close - $low );

        $sideThreshold = match ( $symbol ) {
            'NIFTY' => 30,
            'BANKNIFTY' => 60,
            'SENSEX' => 90,
            default => 30,
        };

        if ( $highCloseDiff > $closeLowDiff ) {
            $type = 'Profit';
        } elseif ( $highCloseDiff < $closeLowDiff ) {
            $type = 'Panic';
        } else {
            $type = 'Side';
        }

        $minDiff = min( $highCloseDiff, $closeLowDiff );
        if ( $minDiff > $sideThreshold && $type !== 'Side' ) {
            $type .= ' Side';
        }

        return $type;
    }

    private function computeMarketType( string $ceType, string $peType ): string {
        // You can define your own combination rules; simple example:
        if ( str_starts_with( $ceType, 'Panic' ) && str_starts_with( $peType, 'Panic' ) ) {
            return 'Both Panic';
        }

        if ( str_starts_with( $ceType, 'Profit' ) && str_starts_with( $peType, 'Profit' ) ) {
            return 'Both Profit';
        }

        if ( str_starts_with( $ceType, 'Panic' ) ) {
            return 'Call Panic';
        }

        if ( str_starts_with( $peType, 'Panic' ) ) {
            return 'Put Panic';
        }

        return 'Side';
    }

}
