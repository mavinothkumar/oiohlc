<?php

use App\Console\Commands\CollectLiveOhlcCommand;
use Illuminate\Support\Facades\Schedule;

/**
 * php artisan app:run-trading-pipeline
 */

/**
 * php artisan queue:work --queue=ohlc
 * php artisan queue:work --queue=trend5m
 * php artisan queue:work --queue=optionchain
 */

Schedule::command( 'upstox:fetch-market-holidays' ) // php artisan upstox:fetch-market-holidays
        ->yearlyOn( 1, 1, '08:40' )
        ->timezone( 'Asia/Kolkata' )
        ->appendOutputTo( storage_path( 'logs/working-days.log' ) );

Schedule::command( 'nse:populate-working-days' ) // php artisan nse:populate-working-days
        ->yearlyOn( 1, 1, '08:43' )
        ->timezone( 'Asia/Kolkata' )
        ->appendOutputTo( storage_path( 'logs/working-days.log' ) );


Schedule::command('nse:update-working-day-flags') // php artisan nse:update-working-day-flags
        ->dailyAt('08:50')
        ->timezone('Asia/Kolkata')
        ->appendOutputTo(storage_path('logs/update-working-day-flags.log'));

Schedule::command('upstox:fetch-instruments') // php artisan upstox:fetch-instruments
        ->dailyAt('08:52')
        ->timezone('Asia/Kolkata')
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/instruments.log'));

Schedule::command('expiries:update-benchmarks') // php artisan expiries:update-benchmarks
        ->weekdays()
        ->dailyAt('09:00')
        ->timezone('Asia/Kolkata')
        ->appendOutputTo(storage_path('logs/expiry.log'));

Schedule::command('indices:collect-daily-ohlc') // php artisan indices:collect-daily-ohlc
        ->dailyAt('09:01')
        ->timezone('Asia/Kolkata')
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/working-days.log'));

Schedule::command('indices:collect-daily-ohlc') // Collect evening EOD OHLC right after market close
        ->weekdays()
        ->dailyAt('15:45')
        ->timezone('Asia/Kolkata')
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/working-days.log'));

Schedule::command('trend:populate-daily') // php artisan trend:populate-daily
        ->dailyAt('09:09')
        ->timezone('Asia/Kolkata')
        ->appendOutputTo(storage_path('logs/populate-daily.log'));

Schedule::command( 'trend:update-index-open' ) // php artisan trend:update-index-open
        ->dailyAt( '09:13' )
        ->timezone( 'Asia/Kolkata' )
        ->appendOutputTo( storage_path( 'logs/update-index-open.log' ) );

Schedule::command( 'trading:generate-daily-strategies' ) // php artisan trading:generate-daily-strategies
        ->dailyAt( '09:14' )
        ->timezone( 'Asia/Kolkata' )
        ->appendOutputTo( storage_path( 'logs/generate-daily-strategies.log' ) );


Schedule::command('ohlc:collect-1min') // php artisan ohlc:collect-1min
        ->everyMinute()
        ->between('9:15', '15:35')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(3)
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/ohlc-1min.log'));

Schedule::command('ohlc:sync-nifty50-stocks') // Sync 1m intraday candles for all 50 stocks concurrently in ~1s
        ->everyMinute()
        ->between('9:15', '15:35')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(2)
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/nifty50-stocks-sync.log'));

Schedule::command('ohlc:sync-nifty50-stocks --full') // Full day sync right after market close
        ->weekdays()
        ->dailyAt('15:32')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(5)
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/nifty50-stocks-sync.log'));


Schedule::command('ohlc:aggregate-daily-5m')
        ->weekdays()
        ->dailyAt('15:36')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/ohlc-aggregate-daily-5m.log'));

Schedule::command('option-chains:archive')
        ->dailyAt('15:40')
        ->timezone('Asia/Kolkata')
        ->appendOutputTo(storage_path('logs/option-chains-archive.log'));

Schedule::command('ohlc:sync-nifty50')
        ->weekdays()
        ->dailyAt('15:35')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/nifty50-5m-eod-sync.log'));

Schedule::command('ohlc:sync-banknifty')
        ->weekdays()
        ->dailyAt('15:35')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/banknifty-5m-eod-sync.log'));


//Schedule::command( 'optionchain:fetch' ) // php artisan optionchain:fetch
//        ->everyFiveMinutes()
//        ->between( '9:15', '15:30' )
//        ->timezone( 'Asia/Kolkata' )
//        ->appendOutputTo( storage_path( 'logs/update-index-open.log' ) );

//Schedule::command( 'ohlc:collect-live' ) // php artisan ohlc:collect-live
//        ->everyFiveMinutes()
//        ->between( '9:15', '15:30' )
//        ->timezone( 'Asia/Kolkata' )
//        ->withoutOverlapping()
//        ->runInBackground()
//        ->appendOutputTo( storage_path( 'logs/live-ohlc.log' ) );

//Schedule::command('bias:snapshot NIFTY --strikes=3') // php artisan bias:snapshot NIFTY --strikes=3
//        ->everyFiveMinutes()
//        ->between('9:20', '15:30')
//        ->timezone('Asia/Kolkata')
//        ->appendOutputTo(storage_path('logs/update-snapshop-bias.log'));

//Schedule::call( function () {
//    DB::table( 'option_chains' )
//      ->where( 'captured_at', '<', now()->subDays( 30 ) )
//      ->delete();
//} )->dailyAt( '16:00' )
//        ->timezone( 'Asia/Kolkata' )
//        ->appendOutputTo( storage_path( 'logs/option-chains-cleanup.log' ) );



//Schedule::command('market:collect-ohlc')->weekdays()  // php artisan market:collect-ohlc
//        ->everyMinute()
//        ->between('9:15', '15:30')
//        ->withoutOverlapping()
//        ->appendOutputTo(storage_path('logs/collect-ohlc.log'));

//Schedule::job(new \App\Jobs\CollectOhlcJob(), 'ohlc')
//        ->weekdays()
//        ->everyMinute()
//        ->between('9:15', '15:30')
//        ->appendOutputTo(storage_path('logs/collect-ohlc.log'));

//Schedule::command('trend:process-5m')->weekdays()  // php artisan trend:process-5m
//        ->everyFiveMinutes()
//        ->between('9:15', '15:30')
//        ->withoutOverlapping()
//        ->appendOutputTo(storage_path('logs/process-5m.log'));


//Schedule::job(new \App\Jobs\ProcessTrend5mJob(), 'trend5m')->weekdays()  // php artisan trend:process-5m
//        ->everyFiveMinutes()
//        ->between('9:15', '15:30')
//        ->withoutOverlapping()
//        ->appendOutputTo(storage_path('logs/process-5m.log'));

//Schedule::command('optionchain:fetch')->weekdays()  // php artisan optionchain:fetch
//        ->everyThreeMinutes()
//        ->between('9:15', '15:33')
//        ->appendOutputTo(storage_path('logs/optionchain.log'));


//Schedule::job(new \App\Jobs\FetchOptionChainJob(), 'optionchain')  // php artisan optionchain:fetch
//        ->everyMinute()
//        ->between('9:15', '15:33')
//        ->appendOutputTo(storage_path('logs/optionchain.log'));


//Schedule::command('ohlc:cleanup-daily')
//        ->dailyAt('15:45')
//        ->appendOutputTo(storage_path('logs/cleanup-daily.log'));

//php artisan queue:work --queue=default --sleep=1 --tries=1

//Schedule::command('quotes:collect-daily-ohlc') // php artisan quotes:collect-daily-ohlc
//        ->dailyAt('09:08')
//        ->timezone('Asia/Kolkata')
//        ->appendOutputTo(storage_path('logs/instruments.log'));


//Schedule::command('market:collect-ohlc-5m')->weekdays()  // php artisan market:collect-ohlc-5m
//        ->everyMinute()
//        ->between('9:15', '15:30')
//        ->appendOutputTo(storage_path('logs/collect-ohlc-5m.log'));


//Schedule::command('full-market:collect-quotes')->weekdays()
//        ->everyMinute()
//        ->between( '9:15', '15:32' )
//        ->appendOutputTo( storage_path( 'logs/full-market-collect-quotes.log' ) );
//
//Schedule::command('market:ohlc:cleanup-daily')->weekdays()
//        ->dailyAt('15:45')
//        ->appendOutputTo( storage_path( 'logs/cleanup-daily.log' ) );

//Schedule::command('app:testing')
//        ->timezone('Asia/Kolkata')
//        ->appendOutputTo(storage_path('logs/testing.log'));

// High-Probability Automated Trading Engine: Daily Session Backtest & Performance Logging at Market Close
Schedule::command('trade:auto-engine-backtest --days=1')
        ->weekdays()
        ->at('15:45')
        ->timezone('Asia/Kolkata')
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/auto-trade-v2-daily.log'));

// Enterprise Hot/Cold Partitioning: Archive completed session at 20:00 IST & catch-up before open at 08:45 IST
Schedule::command('orderflow:archive-history --include-today')
        ->dailyAt('20:00')
        ->timezone('Asia/Kolkata')
        ->appendOutputTo(storage_path('logs/orderflow-archive.log'));

Schedule::command('orderflow:archive-history')
        ->weekdays()
        ->dailyAt('08:45')
        ->timezone('Asia/Kolkata')
        ->appendOutputTo(storage_path('logs/orderflow-archive.log'));

// Market Pulse: Collect Global & India News + Top-Rated Economic Events before 9:00 AM IST
Schedule::command('market:collect-pulse')
        ->dailyAt('08:30')
        ->timezone('Asia/Kolkata')
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/market-pulse.log'));

// 09:15 Pre-Market Outlook: Combine Prev-Day Last 1H + Pre-Open Gap + FII/DII + News/Events
Schedule::command('premarket:generate-outlook')
        ->weekdays()
        ->dailyAt('09:15')
        ->timezone('Asia/Kolkata')
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/pre-market-outlook.log'));

// 15:45 EOD Outcome Evaluator: Record actual Open/High/Low/Close & first 15m/30m moves for backtesting
Schedule::command('premarket:generate-outlook --eod')
        ->weekdays()
        ->dailyAt('15:45')
        ->timezone('Asia/Kolkata')
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/pre-market-outlook.log'));

Schedule::command('market:collect-pulse')
        ->dailyAt('13:00')
        ->timezone('Asia/Kolkata')
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/market-pulse.log'));

Schedule::command('market:collect-pulse')
        ->dailyAt('18:30')
        ->timezone('Asia/Kolkata')
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/market-pulse.log'));

// Market Pulse: One-time Daily Pre-Market Briefing Notification at 08:45 IST (before 9:00 AM)
Schedule::command('market:send-daily-briefing --skip-fetch')
        ->dailyAt('08:45')
        ->timezone('Asia/Kolkata')
        ->appendOutputTo(storage_path('logs/market-pulse.log'));

// Market Pulse: 10-minute pre-event alert for High-impact events only
Schedule::command('market:send-pre-event-alerts')
        ->weekdays()
        ->everyMinute()
        ->between('08:30', '15:50')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/market-pulse.log'));

// FII/DII Flows: Collect from Upstox v2 into internal fii_dii_flows table (pre-market & EOD)
Schedule::command('market:collect-fii-dii --interval=1D')
        ->weekdays()
        ->dailyAt('08:35')
        ->timezone('Asia/Kolkata')
        ->appendOutputTo(storage_path('logs/fii-dii.log'));

Schedule::command('market:collect-fii-dii --interval=1D')
        ->weekdays()
        ->dailyAt('19:30')
        ->timezone('Asia/Kolkata')
        ->appendOutputTo(storage_path('logs/fii-dii.log'));

// OI 5m Summary: Accumulate daily option_chains into fast oi_5m_summary table after market close
Schedule::command('oi:build-5m-summary --today --symbol=ALL')
        ->weekdays()
        ->dailyAt('15:35')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/oi-5m-summary.log'));

// EOD Next-Day Signal Scanner: Flag validated 15:25 setups right after oi:build-5m-summary completes
Schedule::command('eod:scan-next-day-signals --symbol=NIFTY')
        ->weekdays()
        ->dailyAt('15:37')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/eod-next-day-signals.log'));

// 30-DOM Phase 1/2 safety-net backfill & out-of-session pruning for NIFTY & BANKNIFTY
Schedule::command('orderflow:backfill-dom-intel --date=' . now('Asia/Kolkata')->toDateString() . ' --symbol=ALL --prune')
        ->weekdays()
        ->dailyAt('15:50')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/orderflow-backfill.log'));

// Unified Live 5m Pipeline (Market Story Matrix + CPR Intelligence):
// Runs every 5m during live hours in strict order:
//   1. ohlc:aggregate-daily-5m (1m ohlc_quotes -> ohlc_5m_quotes)
//   2. oi:build-5m-summary (live option_chains -> oi_5m_summary)
//   3. story:backfill (updates market_story_5m_snapshots for /labs/market-story-matrix)
//   4. cpr:scan-live (scans 1m candles + 1m DOM-30 against TC/P/BC/PDH/PDL/PDC/R1-R3/S1-S3/VCPR for /cpr-intelligence)
Schedule::command('live:refresh-5m --symbol=NIFTY')
        ->weekdays()
        ->everyFiveMinutes()
        ->between('09:15', '15:35')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(4)
        ->runInBackground()
        ->onSuccess(function () {
            \App\Models\SystemStatusIncident::resolveIfOpen('CRON:live:refresh-5m', 'Next scheduled run completed successfully.');
        })
        ->onFailure(function () {
            \App\Models\SystemStatusIncident::openOrUpdate(
                'CRON:live:refresh-5m',
                'CRON',
                'CRITICAL',
                'live:refresh-5m scheduled run failed',
                'Check storage/logs/live-refresh-5m.log or clear stuck schedule locks from the Command Center homepage.'
            );
        })
        ->appendOutputTo(storage_path('logs/live-refresh-5m.log'));

// Final EOD grading after 15:50 DOM backfill
Schedule::command('story:backfill --days=1 --symbol=NIFTY')
        ->weekdays()
        ->dailyAt('15:55')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/market-story.log'));

// Server-side 5m Futures Flow Candles sync (replaces browser-only /nifty-future-flow-chart persistence)
Schedule::command('future-flow:sync --symbol=NIFTY')
        ->weekdays()
        ->everyFiveMinutes()
        ->between('09:15', '15:35')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(4)
        ->runInBackground()
        ->onSuccess(function () {
            \App\Models\SystemStatusIncident::resolveIfOpen('CRON:future-flow:sync', 'Next scheduled run completed successfully.');
        })
        ->onFailure(function () {
            \App\Models\SystemStatusIncident::openOrUpdate(
                'CRON:future-flow:sync',
                'CRON',
                'WARNING',
                'future-flow:sync scheduled run failed',
                'Check storage/logs/future-flow-sync.log or run php artisan future-flow:sync manually.'
            );
        })
        ->appendOutputTo(storage_path('logs/future-flow-sync.log'));

Schedule::command('future-flow:sync --symbol=NIFTY')
        ->weekdays()
        ->dailyAt('15:56')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/future-flow-sync.log'));

// High-conviction Switchboard alerts (4 rules only, persisted to unified_alert_logs with source=SWITCHBOARD)
Schedule::command('switchboard:scan-alerts --symbol=NIFTY')
        ->weekdays()
        ->everyFiveMinutes()
        ->between('09:20', '15:35')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(4)
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/switchboard-alerts.log'));

Schedule::command('cpr:scan-live')
        ->weekdays()
        ->dailyAt('15:56')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/cpr-scan-live.log'));

// ── BANKNIFTY Multi-Timeframe V2 & Cross-Symbol Confluence Pipeline ──
// Live 5m OI summary so BN Trending OI + Market Story stay fresh intraday (not just EOD)
Schedule::command('oi:build-5m-summary --today --symbol=BANKNIFTY --force')
        ->weekdays()
        ->everyFiveMinutes()
        ->between('09:15', '15:35')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(4)
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/bnf-oi-5m-summary.log'));

Schedule::command('top8:backfill --symbol=BANKNIFTY --days=2')
        ->weekdays()
        ->dailyAt('15:40')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/bnf-top8-backfill.log'));

Schedule::command('story:backfill --days=1 --symbol=BANKNIFTY')
        ->weekdays()
        ->everyFiveMinutes()
        ->between('09:16', '15:36')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(4)
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/bnf-market-story.log'));

Schedule::command('story:backfill --days=1 --symbol=BANKNIFTY')
        ->weekdays()
        ->dailyAt('15:56')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/bnf-market-story.log'));

Schedule::command('future-flow:sync --symbol=BANKNIFTY')
        ->weekdays()
        ->everyFiveMinutes()
        ->between('09:16', '15:36')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(4)
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/bnf-future-flow-sync.log'));

Schedule::command('future-flow:sync --symbol=BANKNIFTY')
        ->weekdays()
        ->dailyAt('15:57')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping()
        ->appendOutputTo(storage_path('logs/bnf-future-flow-sync.log'));

Schedule::command('switchboard:scan-alerts --symbol=BANKNIFTY')
        ->weekdays()
        ->everyFiveMinutes()
        ->between('09:21', '15:36')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(4)
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/bnf-switchboard-alerts.log'));

// Dual-Index Confluence (NIFTY × BN): lightweight read-only local DB scan, zero external API calls.
// Runs in background every 5m offset from 1m collectors; persists to unified_alert_logs (source=DUAL_CONFLUENCE).
Schedule::command('dual-confluence:scan')
        ->weekdays()
        ->everyFiveMinutes()
        ->between('09:22', '15:37')
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(4)
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/dual-confluence-alerts.log'));

// Daily OneDrive Live-Only Data Backup (Tier 1 + Tier 2, streaming gzip, 3-day rolling retention)
Schedule::command('backup:live-data')
        ->dailyAt((string) env('BACKUP_DAILY_AT', '17:00'))
        ->timezone('Asia/Kolkata')
        ->withoutOverlapping(60)
        ->runInBackground()
        ->appendOutputTo(storage_path('logs/live-backup.log'));

