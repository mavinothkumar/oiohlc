<?php

use App\Http\Controllers\BacktestStrategyController;
use App\Http\Controllers\BasketBuilderController;
use App\Http\Controllers\FiiDiiController;
use App\Http\Controllers\OptionLevelMatchController;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MidPointController;
use App\Http\Controllers\TradingViewController;

Route::get( '/', [ \App\Http\Controllers\HomeController::class, 'index' ] )->name( 'home' );
Route::post( '/cron/run', [ \App\Http\Controllers\HomeController::class, 'runCommand' ] )->name( 'cron.run' );
Route::post( '/cron/clear-locks', [ \App\Http\Controllers\HomeController::class, 'clearLocks' ] )->name( 'cron.clear-locks' );
Route::post( '/cron/clear-locks-and-refill', [ \App\Http\Controllers\HomeController::class, 'clearLocksAndRefill' ] )->name( 'cron.clear-locks-and-refill' );
Route::get( '/api/cron/status', [ \App\Http\Controllers\HomeController::class, 'getStatusApi' ] )->name( 'api.cron.status' );
Route::get( '/api/cron/log', [ \App\Http\Controllers\HomeController::class, 'getLog' ] )->name( 'api.cron.log' );

Route::get( '/111', function () {
    return  '';
} );

Route::get('/option-premium-analysis', [\App\Http\Controllers\OptionPremiumAnalysisController::class, 'index'])->name('option.premium.analysis');

Route::get( 'test', [ '\App\Http\Controllers\OhlcChartController', 'ohlc' ] );

Route::get( '/snipper-point', [ App\Http\Controllers\SnipperPointController::class, 'index' ] )->name( 'snipper-point' );
Route::get( '/mid-point', [ MidPointController::class, 'index' ] )->name( 'mid-point.index' );
Route::get( '/live-strike-chart', [ \App\Http\Controllers\LiveStrikeChartController::class, 'index' ] )->name( 'live.strike.chart' );
Route::get( '/api/live-strike-chart/data', [ \App\Http\Controllers\LiveStrikeChartController::class, 'getData' ] )->name( 'api.live.strike.chart.data' );
Route::get( '/api/live-strike-chart/ws-url', [ \App\Http\Controllers\LiveStrikeChartController::class, 'getWsUrl' ] )->name( 'api.live.strike.chart.ws-url' );

// Delta Neutral Strategy (Live Stream, VIX, Safe Corridor, Strike Shifter)
Route::get( '/delta-neutral', [ \App\Http\Controllers\DeltaNeutralStrategyController::class, 'index' ] )->name( 'delta.neutral' );
Route::get( '/api/delta-neutral/data', [ \App\Http\Controllers\DeltaNeutralStrategyController::class, 'getData' ] )->name( 'api.delta.neutral.data' );
Route::get( '/api/delta-neutral/ws-url', [ \App\Http\Controllers\DeltaNeutralStrategyController::class, 'getWsUrl' ] )->name( 'api.delta.neutral.ws-url' );

// 30-Depth Order Flow & High-Probability Strategy Confluence Radar
Route::get( '/order-flow-depth', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'index' ] )->name( 'order-flow-depth.index' );
Route::get( '/order-flow-depth/report', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'dailyReport' ] )->name( 'order-flow-depth.report' );
Route::get( '/order-flow-depth/dom-1m', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'domSnapshots1mPage' ] )->name( 'order-flow-depth.dom-1m' );
Route::get( '/order-flow-depth/confluence', [ \App\Http\Controllers\BankNiftyOrderFlowController::class, 'confluence' ] )->name( 'order-flow-depth.confluence' );
Route::get( '/order-flow-depth/confluence-lab', [ \App\Http\Controllers\DualDomConfluenceLabController::class, 'index' ] )->name( 'order-flow-depth.confluence-lab' );
Route::get( '/api/order-flow/confluence-lab/data', [ \App\Http\Controllers\DualDomConfluenceLabController::class, 'data' ] )->name( 'api.order-flow.confluence-lab.data' );
Route::get( '/dual-index-confluence', [ \App\Http\Controllers\DualIndexConfluenceController::class, 'index' ] )->name( 'dual-index-confluence.index' );
Route::get( '/api/dual-index-confluence/data', [ \App\Http\Controllers\DualIndexConfluenceController::class, 'data' ] )->name( 'api.dual-index-confluence.data' );
Route::get( '/api/dual-index-confluence/timeline', [ \App\Http\Controllers\DualIndexConfluenceController::class, 'timeline' ] )->name( 'api.dual-index-confluence.timeline' );
Route::post( '/api/dual-index-confluence/scan', [ \App\Http\Controllers\DualIndexConfluenceController::class, 'scan' ] )->name( 'api.dual-index-confluence.scan' );
Route::get( '/dual-index-thesis', [ \App\Http\Controllers\DualIndexThesisController::class, 'index' ] )->name( 'dual-index-thesis.index' );
Route::get( '/api/dual-index-thesis/data', [ \App\Http\Controllers\DualIndexThesisController::class, 'data' ] )->name( 'api.dual-index-thesis.data' );
Route::post( '/api/dual-index-thesis/scan', [ \App\Http\Controllers\DualIndexThesisController::class, 'scan' ] )->name( 'api.dual-index-thesis.scan' );
Route::get( '/api/dual-index-thesis/backtest', [ \App\Http\Controllers\DualIndexThesisController::class, 'backtest' ] )->name( 'api.dual-index-thesis.backtest' );
Route::get( '/basket-c-desk', [ \App\Http\Controllers\BasketCDeskController::class, 'index' ] )->name( 'basket-c-desk.index' );
Route::get( '/api/basket-c-desk/data', [ \App\Http\Controllers\BasketCDeskController::class, 'data' ] )->name( 'api.basket-c-desk.data' );
Route::post( '/api/basket-c-desk/scan', [ \App\Http\Controllers\BasketCDeskController::class, 'scan' ] )->name( 'api.basket-c-desk.scan' );
Route::get( '/api/basket-c-desk/ws-url', [ \App\Http\Controllers\BasketCDeskController::class, 'wsUrl' ] )->name( 'api.basket-c-desk.ws-url' );
Route::get( '/order-flow-depth/feature-lab', [ \App\Http\Controllers\DomFeatureLabController::class, 'index' ] )->name( 'order-flow-depth.feature-lab' );
Route::get( '/api/order-flow/feature-lab/data', [ \App\Http\Controllers\DomFeatureLabController::class, 'data' ] )->name( 'api.order-flow.feature-lab.data' );

// Dedicated Isolated BANKNIFTY 30-DOM Order Flow Pages
Route::get( '/banknifty-order-flow-depth', [ \App\Http\Controllers\BankNiftyOrderFlowController::class, 'index' ] )->name( 'banknifty-order-flow-depth.index' );
Route::get( '/banknifty-order-flow-depth/dom-1m', [ \App\Http\Controllers\BankNiftyOrderFlowController::class, 'domSnapshots1mPage' ] )->name( 'banknifty-order-flow-depth.dom-1m' );
Route::get( '/banknifty-multi-timeframe-v2', [ \App\Http\Controllers\BankNiftyMtfV2Controller::class, 'index' ] )->name( 'banknifty.multi.timeframe.v2' );
Route::get( '/api/banknifty-mtf-v2/chart-data', [ \App\Http\Controllers\BankNiftyMtfV2Controller::class, 'chartData' ] )->name( 'api.banknifty.mtf-v2.chart-data' );
Route::get( '/api/banknifty-mtf-v2/ui-settings', [ \App\Http\Controllers\BankNiftyMtfV2Controller::class, 'getUiSettings' ] )->name( 'api.banknifty.mtf-v2.ui-settings.get' );
Route::post( '/api/banknifty-mtf-v2/ui-settings', [ \App\Http\Controllers\BankNiftyMtfV2Controller::class, 'saveUiSettings' ] )->name( 'api.banknifty.mtf-v2.ui-settings.save' );
Route::get( '/banknifty-alarm-settings', [ \App\Http\Controllers\BankNiftyAlarmSettingsController::class, 'index' ] )->name( 'banknifty.alarm-settings' );
Route::get( '/api/banknifty-alarm-settings', [ \App\Http\Controllers\BankNiftyAlarmSettingsController::class, 'get' ] )->name( 'api.banknifty.alarm-settings.get' );
Route::post( '/api/banknifty-alarm-settings', [ \App\Http\Controllers\BankNiftyAlarmSettingsController::class, 'save' ] )->name( 'api.banknifty.alarm-settings.save' );
Route::get( '/api/order-flow/ws-url', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getWsUrl' ] )->name( 'api.order-flow.ws-url' );
Route::get( '/api/order-flow/strategy-signals', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getStrategySignals' ] )->name( 'api.order-flow.strategy-signals' );
Route::get( '/api/order-flow/contracts', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getContracts' ] )->name( 'api.order-flow.contracts' );
Route::post( '/api/order-flow/log-signal', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'logSignal' ] )->name( 'api.order-flow.log-signal' );
Route::post( '/api/order-flow/update-outcome', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'updateSignalOutcome' ] )->name( 'api.order-flow.update-outcome' );
Route::get( '/api/order-flow/signal-logs', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getSignalLogs' ] )->name( 'api.order-flow.signal-logs' );
Route::post( '/api/order-flow/log-alert', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'logAlert' ] )->name( 'api.order-flow.log-alert' );
Route::get( '/api/order-flow/alert-logs', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getAlertLogs' ] )->name( 'api.order-flow.alert-logs' );
Route::get( '/api/order-flow/cumulative-report', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getCumulativeReportApi' ] )->name( 'api.order-flow.cumulative-report' );
Route::post( '/api/order-flow/test-webhook', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'testWebhook' ] )->name( 'api.order-flow.test-webhook' );
Route::post( '/api/order-flow/dispatch-log/{id}', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'dispatchLogToWebhook' ] )->name( 'api.order-flow.dispatch-log' );
Route::post( '/api/order-flow/save-traded-volume', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'saveTradedVolume' ] )->name( 'api.order-flow.save-traded-volume' );
Route::get( '/api/order-flow/top-traded-volume', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getTopTradedVolume' ] )->name( 'api.order-flow.top-traded-volume' );
Route::get( '/api/order-flow/5m-volume-flow', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'get5mVolumeFlow' ] )->name( 'api.order-flow.5m-volume-flow' );
Route::get( '/api/order-flow/vp-shape', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getVpShape' ] )->name( 'api.order-flow.vp-shape' );
Route::post( '/api/order-flow/dom-snapshot-1m', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'saveDomSnapshot1m' ] )->name( 'api.order-flow.dom-snapshot-1m.save' );
Route::get( '/api/order-flow/dom-snapshots-1m', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getDomSnapshots1m' ] )->name( 'api.order-flow.dom-snapshot-1m.index' );
Route::post( '/api/order-flow/micro-events', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'saveMicroEvent' ] )->name( 'api.order-flow.micro-events.save' );
Route::get( '/api/order-flow/micro-events', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getMicroEvents' ] )->name( 'api.order-flow.micro-events.index' );
Route::post( '/api/order-flow/dynamic-levels', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'syncDynamicLevels' ] )->name( 'api.order-flow.dynamic-levels.sync' );
Route::get( '/api/order-flow/dynamic-levels', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getDynamicLevels' ] )->name( 'api.order-flow.dynamic-levels.index' );
Route::post( '/api/order-flow/intelligence/snapshot', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'saveIntelligenceSnapshot' ] )->name( 'api.order-flow.intelligence.snapshot' );
Route::get( '/api/order-flow/intelligence/latest', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getLatestIntelligenceSnapshot' ] )->name( 'api.order-flow.intelligence.latest' );
Route::get( '/api/order-flow/intelligence/snapshots', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getIntelligenceSnapshots' ] )->name( 'api.order-flow.intelligence.snapshots' );
Route::get( '/api/order-flow/liquidity-alerts', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getLiquidityAlerts' ] )->name( 'api.order-flow.liquidity-alerts.get' );
Route::post( '/api/order-flow/liquidity-alerts', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'saveLiquidityAlert' ] )->name( 'api.order-flow.liquidity-alerts.save' );
Route::delete( '/api/order-flow/liquidity-alerts', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'clearLiquidityAlerts' ] )->name( 'api.order-flow.liquidity-alerts.clear' );
Route::post( '/api/order-flow/sync-analytics', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'syncOrderFlowAnalytics' ] )->name( 'api.order-flow.sync-analytics' );
Route::get( '/api/order-flow/analytics', [ \App\Http\Controllers\OrderFlowStrategyController::class, 'getOrderFlowAnalytics' ] )->name( 'api.order-flow.analytics' );

// Order Flow & FII/DII Institutional Pattern Lab (Isolated from V2)
Route::get( '/order-flow-lab', [ \App\Http\Controllers\OrderFlowLabController::class, 'index' ] )->name( 'order-flow-lab.index' );
Route::get( '/api/order-flow-lab/analyze', [ \App\Http\Controllers\OrderFlowLabController::class, 'analyze' ] )->name( 'api.order-flow-lab.analyze' );
Route::get( '/api/order-flow-lab/settings', [ \App\Http\Controllers\OrderFlowLabController::class, 'getSettings' ] )->name( 'api.order-flow-lab.settings.get' );
Route::post( '/api/order-flow-lab/settings', [ \App\Http\Controllers\OrderFlowLabController::class, 'saveSettings' ] )->name( 'api.order-flow-lab.settings.save' );
Route::post( '/api/order-flow-lab/alerts/{id}/ack', [ \App\Http\Controllers\OrderFlowLabController::class, 'acknowledgeAlert' ] )->name( 'api.order-flow-lab.alerts.ack' );

// Institutional NIFTY Option Trader Desk (Integrated with 0Click.in)
Route::get( '/nifty-option-trader', [ \App\Http\Controllers\NiftyOptionTraderController::class, 'index' ] )->name( 'nifty.option.trader' );
Route::post( '/api/nifty-option-trader/dispatch', [ \App\Http\Controllers\NiftyOptionTraderController::class, 'dispatchOrder' ] )->name( 'api.nifty.option.trader.dispatch' );
Route::get( '/api/nifty-option-trader/logs', [ \App\Http\Controllers\NiftyOptionTraderController::class, 'getLogs' ] )->name( 'api.nifty.option.trader.logs' );
Route::get( '/market-flow', [ App\Http\Controllers\MarketFlowController::class, 'index' ] )->name( 'market-flow.index' );

// FII & DII Activity
Route::get( '/fii-dii', [ FiiDiiController::class, 'index' ] )->name( 'fii-dii.index' );
Route::get( '/api/fii-dii/data', [ FiiDiiController::class, 'data' ] )->name( 'fii-dii.data' );


Route::get( '/option-chain', [ App\Http\Controllers\OptionChainController::class, 'index' ] )->name( 'option.chain' );
Route::get( '/option-chain-view', [ App\Http\Controllers\OptionChainViewController::class, 'index' ] )->name( 'option-chain-view' );
Route::get( '/api/option-chain-view/data', [ App\Http\Controllers\OptionChainViewController::class, 'getData' ] )->name( 'api.option-chain-view.data' );
Route::get( '/api/option-chain-view/expiries', [ App\Http\Controllers\OptionChainViewController::class, 'getExpiries' ] )->name( 'api.option-chain-view.expiries' );
Route::get( '/trending-oi', [ App\Http\Controllers\TrendingOiController::class, 'index' ] )->name( 'trending-oi.index' );
Route::get( '/api/trending-oi/data', [ App\Http\Controllers\TrendingOiController::class, 'getData' ] )->name( 'api.trending-oi.data' );
Route::get( '/api/trending-oi/expiries', [ App\Http\Controllers\TrendingOiController::class, 'getExpiries' ] )->name( 'api.trending-oi.expiries' );
Route::get( '/api/trending-oi/strikes', [ App\Http\Controllers\TrendingOiController::class, 'getStrikes' ] )->name( 'api.trending-oi.strikes' );
Route::get( '/api/trending-oi/strategy-calls', [ App\Http\Controllers\TrendingOiController::class, 'getStrategyCalls' ] )->name( 'api.trending-oi.strategy-calls' );
Route::get( '/api/trending-oi/ws-url', [ App\Http\Controllers\TrendingOiController::class, 'getWsUrl' ] )->name( 'api.trending-oi.ws-url' );
Route::get( '/buildups', [ App\Http\Controllers\BuildUpSummaryController::class, 'index' ] )->name( 'buildups.index' );
Route::get( '/buildup/strike', [ App\Http\Controllers\BuildUpSummaryController::class, 'strike' ] )->name( 'buildups.strike' );
Route::get( '/option-chain-diff', [ App\Http\Controllers\OptionChainDiffController::class, 'index' ] )->name( 'option-chain-diff' );
Route::get( '/option-chain/build-up', [ App\Http\Controllers\OptionChainController::class, 'showBuildUp' ] )->name( 'option-chain.build-up' );
Route::get( '/option-chain/build-up-all', [ App\Http\Controllers\OptionChainController::class, 'showBuildUpAll' ] )->name( 'option-chain.build-up-all' );
Route::get( '/option-straddle', [ App\Http\Controllers\OptionStraddleController::class, 'show' ] )->name( 'option-straddle' );
Route::get( '/ohlc', [ App\Http\Controllers\OHLCController::class, 'index' ] )->name( 'ohlc.index' );

Route::get( '/hlc', [ App\Http\Controllers\HlcController::class, 'index' ] )->name( 'hlc.index' );

Route::get( '/hlc-close', [ App\Http\Controllers\HlcCloseController::class, 'index' ] )->name( 'hlc.close' );

Route::get( '/trend', [ App\Http\Controllers\TrendController::class, 'index' ] )->name( 'trend.index' );
Route::get( '/trend/meta', [ \App\Http\Controllers\TrendMetaController::class, 'index' ] )->name( 'trend.meta' );

Route::get( '/backtests/six-level', [ \App\Http\Controllers\SixLevelController::class, 'index' ] )->name( 'backtests.six-level.index' );

Route::get( '/backtests/straddles', [ \App\Http\Controllers\StraddleBacktestController::class, 'index' ] )
     ->name( 'backtests.straddles.index' );
Route::get( '/backtests/futures/ohlc', [ \App\Http\Controllers\FutureOhlcController::class, 'index' ] )
     ->name( 'backtests.futures.ohlc.index' );

Route::get( '/analysis', [ \App\Http\Controllers\IndexOptionAnalysisController::class, 'index' ] )
     ->name( 'analysis.index' );


Route::get( '/options-chart', [ App\Http\Controllers\OhlcChartController::class, 'index' ] )->name( 'options.chart' );

// AJAX: get expiries for a date + underlying
Route::get( '/api/expiries', [ App\Http\Controllers\OhlcChartController::class, 'expiries' ] )->name( 'api.expiries' );

// AJAX: get OHLC for CE & PE
Route::get( '/api/ohlc', [ App\Http\Controllers\OhlcChartController::class, 'ohlc' ] )->name( 'api.ohlc' );


Route::get( '/strangle-profit', [ App\Http\Controllers\StrangleController::class, 'index' ] )->name( 'strangle.profit' );


Route::get( '/entry', [ App\Http\Controllers\EntryController::class, 'index' ] )->name( 'entries.index' );   // show form + P&L table
Route::post( '/entries', [ App\Http\Controllers\EntryController::class, 'store' ] )->name( 'entries.store' ); // save entry
Route::put( '/entries/{entry}', [ App\Http\Controllers\EntryController::class, 'update' ] )->name( 'entries.update' ); // new
Route::get( '/pnl-data', [ App\Http\Controllers\EntryController::class, 'pnlData' ] )->name( 'entries.pnl' ); // ajax P&L refresh
Route::delete( '/entries/{entry}', [ App\Http\Controllers\EntryController::class, 'destroy' ] )->name( 'entries.destroy' );
Route::get( '/pnl-series', [ App\Http\Controllers\EntryController::class, 'pnlSeries' ] )->name( 'entries.pnlSeries' );


Route::get( '/index-futures-chart', [ App\Http\Controllers\IndexFuturesChartController::class, 'index' ] )->name( 'index.futures.chart' );
Route::get( '/api/index-futures-daily', [ App\Http\Controllers\IndexFuturesChartController::class, 'dailyTrend' ] )->name( 'api.index.futures.daily' );


Route::get( '/oi-buildup-live', [ App\Http\Controllers\OiBuildupLiveController::class, 'index' ] )->name( 'oi-buildup.live' );
Route::get( '/oi-buildup/expiries', [ App\Http\Controllers\OiBuildupController::class, 'expiries' ] )
     ->name( 'oi-buildup.expiries' );

Route::get( '/volume-buildup-live', [ App\Http\Controllers\VolumeBuildupLiveController::class, 'index' ] )->name( 'volume-buildup.live' );
Route::get( '/live-ohlc', [ App\Http\Controllers\OhlcLiveSnapshotController::class, 'index' ] )->name( 'live-ohlc.index' );

// AJAX: get expiries for a date + underlying
Route::get( '/api/multi-chart-expiries', [ App\Http\Controllers\OhlcChartController::class, 'multiExpiries' ] )->name( 'api.multi-chart-expiries' );

// AJAX: get OHLC for CE & PE
Route::get( '/api/multi-chart-ohlc', [ App\Http\Controllers\OhlcChartController::class, 'multiOhlc' ] )->name( 'api.multi-chart-ohlc' );


Route::get( '/daily-trend-view', [ App\Http\Controllers\DailyTrendController::class, 'index' ] )
     ->name( 'daily_trend.view' );

Route::get( '/oi-diff-live', [ \App\Http\Controllers\OiDiffLiveController::class, 'index' ] )->name( 'oi-diff-live.index' );
Route::get( '/oi-diff-live/data', [ \App\Http\Controllers\OiDiffLiveController::class, 'data' ] )->name( 'oi-diff-live.data' );

Route::get( '/build-up-snapshot', [ App\Http\Controllers\BuildUpSnapshotController::class, 'index' ] )->name( 'buildup.snapshot' );
Route::get( '/buildups/net-pressure-history', [ App\Http\Controllers\BuildUpSummaryController::class, 'netPressureHistory' ] );
Route::get( '/build-up-analysis', [ App\Http\Controllers\BuildUpAnalysisController::class, 'index' ] )->name( 'build-up.index' );

Route::get( '/option-chain-analysis', [ App\Http\Controllers\OptionChainAnalysisController::class, 'index' ] )->name( 'option-chain.analysis' );
Route::get( '/api/option-chain-analysis', [ App\Http\Controllers\OptionChainAnalysisController::class, 'getData' ] )->name( 'option-chain.analysis.data' );

Route::get( '/options-charts', [ App\Http\Controllers\OptionsChartController::class, 'index' ] )->name( 'options.chart.index' );
Route::get( '/options-charts/expiry-range', [ App\Http\Controllers\OptionsChartController::class, 'getExpiryRange' ] )->name( 'options.chart.expiry.range' );
Route::get( '/options-charts/chart-data', [ App\Http\Controllers\OptionsChartController::class, 'getChartData' ] )->name( 'options.chart.chart.data' );

Route::get('/option-data', [App\Http\Controllers\OptionAnalysisController::class, 'index'])->name('option-data');
Route::get('/api/option-data', [App\Http\Controllers\OptionAnalysisController::class, 'getOptionData'])->name('api.option.data');
Route::get('/strike-detail', [App\Http\Controllers\StrikeDetailController::class, 'index'])->name('strike.detail');
Route::get('/api/strike-data', [App\Http\Controllers\StrikeDetailController::class, 'getStrikeData'])->name('api.strike.data');

Route::get('/strangle-analyzer', [App\Http\Controllers\StrangleAnalyzerController::class, 'index'])->name('strangle.analyzer');

/**
 * Greeks Analysis Starts
 */
Route::get('/options-breadth-monitor', [\App\Http\Controllers\OptionsBreadthMonitorController::class, 'index'])->name('options.breadth.monitor');
Route::get('/api/options-breadth-monitor/data', [\App\Http\Controllers\OptionsBreadthMonitorController::class, 'getData'])->name('api.options.breadth.monitor.data');
Route::get('/vega-analysis', [App\Http\Controllers\VegaAnalysisController::class, 'index'])->name('vega.analysis');
Route::get('/greek-analysis', [App\Http\Controllers\GreekAnalysisController::class, 'index'])->name('greek.analysis');
Route::get('/multi-strike-analysis', [App\Http\Controllers\MultiStrikeAnalysisController::class, 'index'])->name('multi.strike.analysis');
Route::get('/combined-premium-analysis', [App\Http\Controllers\CombinedPremiumAnalysisController::class, 'index'])->name('combined.premium.analysis');


Route::get('/strike-optimizer', [App\Http\Controllers\CombinedPremiumAnalysisController::class, 'strikeOptimizer'])->name('strike.optimizer');


/**
 * New Investigation
 */
Route::get('/option-analysis', [App\Http\Controllers\OptionChainBuildupController::class, 'index'])->name('options.analysis');
//Route::get('/oi-chain', [App\Http\Controllers\OIChainController::class, 'index'])->name('oi-chain.index');

Route::get('/oi-analysis', [App\Http\Controllers\OiAnalysisController::class, 'index'])->name('oi-analysis.index');

/**
 * End New investigation
 */




/**
 * Greeks Analysis Ends
 */
Route::prefix( 'trading' )->name( 'trading.' )->group( function () {

    // Main chart page
    Route::get( '/chart', [ TradingViewController::class, 'index' ] )
         ->name( 'chart' );

    // AJAX: fetch candle data for submitted strikes
    Route::post( '/chart/data', [ TradingViewController::class, 'fetchChartData' ] )
         ->name( 'chart.data' );

    // AJAX: expiry dates for a symbol  (reads nse_expiries, is_current = 1)
    Route::get( '/expiries', [ TradingViewController::class, 'getExpiries' ] )
         ->name( 'expiries' );

    Route::get('/prev-level-match', [OptionLevelMatchController::class, 'index'])
         ->name('prev-level-match');

    Route::get('/prev-level-match/live', [OptionLevelMatchController::class, 'live'])
         ->name('prev-level-match.live');

//    Route::get('/straddle-sell', [App\Http\Controllers\PremiumSellController::class, 'straddleIndex'])->name('straddle.sell');
//    Route::get('/api/straddle-data', [App\Http\Controllers\PremiumSellController::class, 'getStraddleData'])->name('api.straddle.data');
//
//    Route::get('/straddle-pairs', [App\Http\Controllers\StraddlePairsController::class, 'index'])->name('straddle.pairs');
//    Route::get('/api/straddle-pairs-data', [App\Http\Controllers\StraddlePairsController::class, 'getPairsData'])->name('api.straddle.pairs.data');
//    Route::get('/short-strangle', [App\Http\Controllers\ShortStrangleController::class, 'index'])->name('short.strangle');
//    Route::get('/api/short-strangle-data', [App\Http\Controllers\ShortStrangleController::class, 'getStrangleData'])->name('api.short.strangle.data');

//    Route::get('/strangle-view', [App\Http\Controllers\StrangleViewController::class, 'index'])->name('strangle.view');

} );


Route::prefix( 'test' )->name( 'test.' )->group( function () {
    Route::get( '/options-multi-chart', [ App\Http\Controllers\OhlcChartController::class, 'multiIndex' ] )->name( 'options.multi.chart' );
    Route::get( '/index-futures-chart', [ App\Http\Controllers\IndexFuturesChartController::class, 'index' ] )->name( 'index.futures.chart' );


    Route::get( '/oi-diff', [ App\Http\Controllers\OiDiffController::class, 'index' ] )->name( 'oi.diff' );
    Route::get( '/oi-diff/expiries', [ App\Http\Controllers\OiDiffController::class, 'fetchExpiries' ] )->name( 'oi.diff.expiries' );

    Route::get( '/oi-buildup', [ App\Http\Controllers\OiBuildupController::class, 'index' ] )->name( 'oi-buildup.index' );

    Route::get( '/short-build-atm', [ App\Http\Controllers\ShortBuildController::class, 'index' ] )
         ->name( 'short-build-atm.index' );


    Route::get( '/buildup-report', [ App\Http\Controllers\BuildUpReportController::class, 'index' ] )->name( 'buildup.report' );


    Route::get( '/oi-step', [ App\Http\Controllers\OiStepController::class, 'index' ] )->name( 'oi.step' );
    Route::get( '/oi-step/slot', [ App\Http\Controllers\OiStepController::class, 'fetchSlot' ] )->name( 'oi.step.slot' );
    Route::get( '/oi-step/expiries', [ App\Http\Controllers\OiStepController::class, 'fetchExpiries' ] )->name( 'oi.step.expiries' );

    Route::get( '/options-chart-step', [ App\Http\Controllers\OhlcChartController::class, 'chartStepIndex' ] )->name( 'options.chart.step' );
    Route::get( '/api/chart-step-slot', [ App\Http\Controllers\OhlcChartController::class, 'chartStepSlot' ] )->name( 'api.chart.step.slot' );


    Route::get( '/trading-simulator', [ App\Http\Controllers\TradingSimulatorController::class, 'index' ] )->name( 'trading-simulator' );
    Route::get( '/trading-simulator/expiry', [ App\Http\Controllers\TradingSimulatorController::class, 'getExpiry' ] )->name( 'trading-simulator.expiry' );
    Route::get( '/trading-simulator/strikes', [ App\Http\Controllers\TradingSimulatorController::class, 'getStrikes' ] )->name( 'trading-simulator.strikes' );
    Route::get( '/trading-simulator/price', [ App\Http\Controllers\TradingSimulatorController::class, 'getPrice' ] )->name( 'trading-simulator.price' );


    // Simulator actions (POST)
    Route::post( '/trading-simulator/position/enter', [ App\Http\Controllers\TradingSimulatorController::class, 'enterPosition' ] )->name( 'trading-simulator.enter' );
    Route::post( '/trading-simulator/position/exit', [ App\Http\Controllers\TradingSimulatorController::class, 'exitPosition' ] )->name( 'trading-simulator.exit' );
    Route::delete( '/trading-simulator/position/{id}', [ App\Http\Controllers\TradingSimulatorController::class, 'deletePosition' ] )->name( 'trading-simulator.delete' );
// Report
    Route::get( '/trading-simulator/report', [ App\Http\Controllers\TradingSimulatorController::class, 'report' ] )->name( 'trading-simulator.report' );
    Route::get( '/trading-simulator/report/{position}', [ App\Http\Controllers\TradingSimulatorController::class, 'reportDetail' ] )->name( 'trading-simulator.report.detail' );
    Route::post( '/trading-simulator/report/{position}/note', [ App\Http\Controllers\TradingSimulatorController::class, 'storeNote' ] )->name( 'trading-simulator.report.note' );


    Route::get( '/oi-volume-chart', [ App\Http\Controllers\OiVolumeChartController::class, 'index' ] )->name( 'oi.volume.chart' );
    Route::get( '/api/oi-volume-expiries', [ App\Http\Controllers\OiVolumeChartController::class, 'getExpiries' ] )->name( 'api.oi.volume.expiries' );
    Route::get( '/api/oi-volume-slot', [ App\Http\Controllers\OiVolumeChartController::class, 'getSlotData' ] )->name( 'api.oi.volume.slot' );


} );


Route::prefix( 'backtest' )->name( 'backtest.' )->group( function () {
    Route::get( '/', [ App\Http\Controllers\BacktestController::class, 'index' ] )->name( 'index' );
    Route::get( '/trades', [ App\Http\Controllers\BacktestController::class, 'trades' ] )->name( 'trades' );

    Route::prefix('strategies')
         ->name('strategies.')
        // Add ->middleware('auth') here if this is an authenticated admin area.
         ->group(function (): void {
            Route::get('/', [BacktestStrategyController::class, 'index'])
                 ->name('index');
            Route::get('/create', [BacktestStrategyController::class, 'create'])
                 ->name('create');
            Route::post('/', [BacktestStrategyController::class, 'store'])
                 ->name('store');
            Route::get('/{id}/edit', [BacktestStrategyController::class, 'edit'])
                 ->name('edit');
            Route::put('/{id}', [BacktestStrategyController::class, 'update'])
                 ->name('update');
            Route::post('/{id}/clone', [BacktestStrategyController::class, 'clone'])
                 ->name('clone');
            Route::delete('/{id}', [BacktestStrategyController::class, 'destroy'])
                 ->name('destroy');
        });

} );

Route::get('/strategies', fn () => redirect()->route('backtest.strategies.index'));

Route::get('/backtests/basket-builder', [BasketBuilderController::class, 'index'])
     ->name('backtests.basket-builder');

Route::prefix('trading-journal')->name('trading-journal.')->group(function () {
    Route::get('/', [App\Http\Controllers\TradingJournalController::class, 'index'])->name('index');
    Route::get('/data', [App\Http\Controllers\TradingJournalController::class, 'getPanels'])->name('data');
    Route::post('/panel', [App\Http\Controllers\TradingJournalController::class, 'savePanel'])->name('panel.save');
    Route::post('/panel/delete/{id}', [App\Http\Controllers\TradingJournalController::class, 'deletePanel'])->name('panel.delete');
    Route::get('/ws-url', [App\Http\Controllers\TradingJournalController::class, 'getWsUrl'])->name('ws-url');
    Route::post('/panel/reorder', [App\Http\Controllers\TradingJournalController::class, 'reorderPanels'])->name('panel.reorder');
    Route::post('/update-all-times', [App\Http\Controllers\TradingJournalController::class, 'updateAllTimes'])->name('update-all-times');

    Route::post('/from-template', [App\Http\Controllers\TradingJournalController::class, 'generateFromTemplate'])->name('from-template');
});

// High-Probability Quant Strategy (80%+ Target)
Route::get('/high-probability-strategy', [\App\Http\Controllers\QuantStrategyController::class, 'index'])->name('quant-strategy.index');
Route::get('/api/quant-strategy/signal', [\App\Http\Controllers\QuantStrategyController::class, 'apiSignal'])->name('api.quant-strategy.signal');

// Straddle Combined Premium & VWAP Chart
Route::get('/straddle-chart', [\App\Http\Controllers\StraddleChartController::class, 'index'])->name('straddle.chart');
Route::get('/api/straddle-chart/data', [\App\Http\Controllers\StraddleChartController::class, 'getData'])->name('api.straddle.chart.data');

// Strategy-Agnostic Options Analytics & Risk Management Framework
Route::get('/options-analytics/{positionId?}', [\App\Http\Controllers\OptionsAnalyticsController::class, 'index'])->name('options-analytics.index');
Route::get('/api/options-analytics/{position}/data', [\App\Http\Controllers\OptionsAnalyticsController::class, 'analytics'])->name('api.options-analytics.data');
Route::post('/api/options-analytics/{position}/simulate-action', [\App\Http\Controllers\OptionsAnalyticsController::class, 'simulateAction'])->name('api.options-analytics.simulate-action');
Route::post('/api/options-analytics/create-from-strategy', [\App\Http\Controllers\OptionsAnalyticsController::class, 'createFromStrategy'])->name('api.options-analytics.create-from-strategy');
Route::post('/api/options-analytics/{position}/legs/{leg}', [\App\Http\Controllers\OptionsAnalyticsController::class, 'updateLeg'])->name('api.options-analytics.update-leg');

// Strategy Premium & Greek Velocity Analytics (Unified Big Chart & Strategy Builder)
Route::get('/strategy-premium-analytics', [\App\Http\Controllers\StrategyPremiumAnalyticsController::class, 'index'])->name('strategy.premium.analytics');
Route::get('/api/strategy-premium-analytics/data', [\App\Http\Controllers\StrategyPremiumAnalyticsController::class, 'getData'])->name('api.strategy.premium.analytics.data');

// Multi-Chart Strategy Grid (2×3 or 3×3) — Strike reaction comparison across strategies
Route::get('/strategy-multi-chart', [\App\Http\Controllers\MultiChartStrategyController::class, 'index'])->name('strategy.multi.chart');
Route::get('/api/strategy-multi-chart/data', [\App\Http\Controllers\MultiChartStrategyController::class, 'getChartData'])->name('api.strategy.multi.chart.data');

// Matching Strike Analysis (Current & Next Week Expiry with Delta / Price Difference Match)
Route::get('/matching-strike-analysis', [\App\Http\Controllers\MatchingStrikeAnalysisController::class, 'index'])->name('matching.strike.analysis');
Route::get('/strike-matcher', [\App\Http\Controllers\MatchingStrikeAnalysisController::class, 'index'])->name('strike.matcher');
Route::get('/api/matching-strike-analysis/ws-url', [\App\Http\Controllers\MatchingStrikeAnalysisController::class, 'getWsUrl'])->name('api.matching-strike-analysis.ws-url');

// NIFTY Multi-Chart Matrix (4x2, 3x3, 4x3, 3x4) with ATM Center, Indicators, Logic Lines
Route::get('/nifty-matrix-chart', [\App\Http\Controllers\NiftyMatrixChartController::class, 'index'])->name('nifty.matrix.chart');
Route::match(['GET', 'POST'], '/api/nifty-matrix-chart/data', [\App\Http\Controllers\NiftyMatrixChartController::class, 'getData'])->name('api.nifty.matrix.chart.data');
Route::get('/api/nifty-matrix-chart/ws-url', [\App\Http\Controllers\NiftyMatrixChartController::class, 'getWsUrl'])->name('api.nifty.matrix.chart.ws-url');

// NIFTY 50 Weightage & Candle Breadth Monitor (5-min Candle Matrix & Breadth Ratio)
Route::get('/nifty-unified-monitor', [\App\Http\Controllers\NiftyUnifiedMonitorController::class, 'index'])->name('nifty.unified.monitor');
Route::get('/nifty-cockpit', [\App\Http\Controllers\NiftyUnifiedMonitorController::class, 'index']);
Route::get('/nifty-market-command', [\App\Http\Controllers\NiftyUnifiedMonitorController::class, 'index']);

// Multi-Timeframe Unified Monitor (1m, 3m, 5m, 15m, 30m, 60m, 1D)
Route::get('/nifty-multi-timeframe-monitor', [\App\Http\Controllers\NiftyMultiTimeframeMonitorController::class, 'index'])->name('nifty.multi.timeframe.monitor');
Route::get('/nifty-unified-v2', [\App\Http\Controllers\NiftyMultiTimeframeMonitorController::class, 'index']);

// Multi-Timeframe Unified Monitor Version 2 (Backtest Bar Replay & High-Probability Trade Engine)
Route::get('/nifty-multi-timeframe-monitor-v2', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'index'])->name('nifty.multi.timeframe.monitor.v2');
Route::get('/nifty-future-flow-chart', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'futureFlowChart'])->name('nifty.future.flow.chart');
Route::get('/nifty-volume-delta-profile', [\App\Http\Controllers\NiftyVolumeDeltaProfileController::class, 'index'])->name('nifty.volume-delta-profile');
Route::get('/api/volume-delta-profile/data', [\App\Http\Controllers\NiftyVolumeDeltaProfileController::class, 'getData'])->name('api.volume-delta-profile.data');
Route::get('/api/multi-timeframe-v2/futures-flow', [\App\Http\Controllers\NiftyVolumeDeltaProfileController::class, 'futuresFlow'])->name('api.multi-timeframe-v2.futures-flow');
Route::get('/api/multi-timeframe-v2/limit-absorption', [\App\Http\Controllers\NiftyVolumeDeltaProfileController::class, 'limitAbsorptionAlerts'])->name('api.multi-timeframe-v2.limit-absorption');
Route::get('/api/order-flow/daemon-health', [\App\Http\Controllers\NiftyVolumeDeltaProfileController::class, 'daemonHealth'])->name('api.order-flow.daemon-health');
Route::get('/api/multi-timeframe-v2/testing-alerts', [\App\Http\Controllers\OneDayCandleTestingController::class, 'getAlerts'])->name('api.multi-timeframe-v2.testing-alerts');
Route::post('/api/future-flow-chart/persist', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'persistFutureFlowCandles'])->name('api.future-flow-chart.persist');
Route::get('/api/future-flow-chart/stored', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getStoredFutureFlowCandles'])->name('api.future-flow-chart.stored');
Route::get('/nifty-trade-telemetry-v2', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'telemetryReport'])->name('nifty.trade.telemetry.v2');
Route::get('/api/multi-timeframe-v2/option-snapshot', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getOptionSnapshot'])->name('api.multi-timeframe-v2.option-snapshot');
Route::get('/api/multi-timeframe-v2/settings', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getSettings'])->name('api.multi-timeframe-v2.settings.get');
Route::post('/api/multi-timeframe-v2/settings', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'saveSettings'])->name('api.multi-timeframe-v2.settings.save');
Route::post('/api/multi-timeframe-v2/persist-session', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'persistSession'])->name('api.multi-timeframe-v2.persist-session');
Route::get('/api/multi-timeframe-v2/session-trades', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getSessionTrades'])->name('api.multi-timeframe-v2.session-trades');
Route::get('/api/multi-timeframe-v2/decision-logs', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'queryDecisionLogs'])->name('api.multi-timeframe-v2.decision-logs');
Route::get('/api/multi-timeframe-v2/oai-v2-signal', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getOaiV2Signal'])->name('api.multi-timeframe-v2.oai-v2-signal');
Route::get('/api/multi-timeframe-v2/trend-eh-signal', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getTrendEhTestingSignal'])->name('api.multi-timeframe-v2.trend-eh-signal');
Route::get('/api/multi-timeframe-v2/trend-eh-alerts', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getTrendEhTestingAlerts'])->name('api.multi-timeframe-v2.trend-eh-alerts');
Route::get('/api/multi-timeframe-v2/midpoint-cross-signal', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getMidpointCrossSignal'])->name('api.multi-timeframe-v2.midpoint-cross-signal');
Route::get('/api/multi-timeframe-v2/vp-shape-signal', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getVpShapeSignal'])->name('api.multi-timeframe-v2.vp-shape-signal');
Route::get('/api/multi-timeframe-v2/candle-micro-anchors', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getCandleMicroAnchors'])->name('api.multi-timeframe-v2.candle-micro-anchors');
Route::get('/api/multi-timeframe-v2/footprint', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getFootprintData'])->name('api.multi-timeframe-v2.footprint');
Route::get('/api/multi-timeframe-v2/heatmap', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getHeatMapData'])->name('api.multi-timeframe-v2.heatmap');
Route::get('/api/multi-timeframe-v2/cycle-top-volumes', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'getCycleTopVolumes'])->name('api.multi-timeframe-v2.cycle-top-volumes');
Route::get('/multi-timeframe-v2/candle-audit', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'candleAudit'])->name('nifty.v2.candle-audit');
Route::get('/multi-timeframe-v2/tier-dashboard', [\App\Http\Controllers\NiftyMultiTimeframeMonitorV2Controller::class, 'tierDashboard'])->name('nifty.v2.tier-dashboard');
Route::get('/oi-2candle-research', [\App\Http\Controllers\Oi2CandleResearchController::class, 'index'])->name('oi.2candle.research');

// Automated Trading Engine (V2 Backtest & Multi-Day Performance Analytics)
Route::get('/automated-trading-backtest', [\App\Http\Controllers\AutoTradingBacktestController::class, 'index'])->name('automated.trading.backtest');
Route::get('/api/automated-trading-backtest/forensics/{date}', [\App\Http\Controllers\AutoTradingBacktestController::class, 'dayForensics'])->name('api.automated.trading.forensics');
Route::post('/api/automated-trading-backtest/run', [\App\Http\Controllers\AutoTradingBacktestController::class, 'runRecalculation'])->name('api.automated.trading.run');

// Nifty 50 Participation Engine & Directional Strength Monitor (4 Pillars: Breadth, Strength, Momentum, Consistency)
Route::get('/nifty-participation-engine', [\App\Http\Controllers\NiftyParticipationEngineController::class, 'index'])->name('nifty.participation.engine');
Route::get('/api/nifty-participation-engine/data', [\App\Http\Controllers\NiftyParticipationEngineController::class, 'getData'])->name('api.nifty.participation.engine.data');
Route::get('/api/nifty-unified/quant-levels', [\App\Http\Controllers\NiftyUnifiedMonitorController::class, 'getQuantLevels'])->name('api.nifty.unified.quant-levels');
Route::get('/api/multi-timeframe/order-flow-levels', [\App\Http\Controllers\NiftyMultiTimeframeMonitorController::class, 'getOrderFlowLevels'])->name('api.multi-timeframe.order-flow-levels');
Route::get('/api/multi-timeframe/multi-day-order-flow-levels', [\App\Http\Controllers\NiftyMultiTimeframeMonitorController::class, 'getMultiDayOrderFlowLevels'])->name('api.multi-timeframe.multi-day-order-flow-levels');
Route::get('/api/multi-timeframe/day-ai-diagnosis', [\App\Http\Controllers\NiftyMultiTimeframeMonitorController::class, 'downloadDayAiDiagnosis'])->name('api.multi-timeframe.day-ai-diagnosis');
Route::post('/api/multi-timeframe/save-screenshot', [\App\Http\Controllers\NiftyMultiTimeframeMonitorController::class, 'saveScreenshot'])->name('api.multi-timeframe.save-screenshot');
Route::get('/nifty-unified-backtest', [\App\Http\Controllers\UnifiedBreadthBacktestController::class, 'index'])->name('nifty.unified.backtest');
Route::post('/api/nifty-unified-backtest/run', [\App\Http\Controllers\UnifiedBreadthBacktestController::class, 'run'])->name('api.nifty.unified.backtest.run');

// Time-Slot Probability & Confluence Matrix (09:13 - 15:15, 6-Month Candle-by-Candle Analytics)
Route::get('/time-slot-probability', [\App\Http\Controllers\TimeSlotProbabilityController::class, 'index'])->name('time.slot.probability');
Route::get('/api/time-slot-probability/data', [\App\Http\Controllers\TimeSlotProbabilityController::class, 'data'])->name('api.time.slot.probability.data');
Route::post('/api/time-slot-probability/run', [\App\Http\Controllers\TimeSlotProbabilityController::class, 'run'])->name('api.time.slot.probability.run');

// BANK NIFTY Multi-Timeframe Unified Monitor (1m, 3m, 5m, 15m, 30m, 60m, 1D)
Route::get('/banknifty-multi-timeframe-monitor', [\App\Http\Controllers\BankNiftyMultiTimeframeMonitorController::class, 'index'])->name('banknifty.multi.timeframe.monitor');
Route::get('/api/banknifty-weightage-monitor/data', [\App\Http\Controllers\BankNiftyWeightageMonitorController::class, 'getData'])->name('api.banknifty.weightage.monitor.data');

// Heikin Ashi Nifty Breadth Backtest (5m/15m/30m | 70-90% Breadth | HA Confirmation | Normal SL)
Route::get('/backtests/heikin-breadth', [\App\Http\Controllers\HeikinBreadthBacktestController::class, 'index'])->name('backtests.heikin-breadth.index');
Route::get('/heikin-breadth-backtest', [\App\Http\Controllers\HeikinBreadthBacktestController::class, 'index']);
Route::post('/api/backtests/heikin-breadth/run', [\App\Http\Controllers\HeikinBreadthBacktestController::class, 'run'])->name('api.backtests.heikin-breadth.run');
Route::post('/api/backtests/heikin-breadth/matrix', [\App\Http\Controllers\HeikinBreadthBacktestController::class, 'matrix'])->name('api.backtests.heikin-breadth.matrix');
Route::get('/api/backtests/heikin-breadth/export', [\App\Http\Controllers\HeikinBreadthBacktestController::class, 'exportCsv'])->name('api.backtests.heikin-breadth.export');

// Institutional Gamma Exposure (GEX) & Gamma Blast Scalping Radar
Route::get('/gamma-blast-radar', [\App\Http\Controllers\GammaBlastRadarController::class, 'index'])->name('gamma-blast.index');
Route::get('/gamma-exposure', [\App\Http\Controllers\GammaBlastRadarController::class, 'index']);
Route::get('/gamma-blast', [\App\Http\Controllers\GammaBlastRadarController::class, 'index']);
Route::get('/api/gamma-blast/data', [\App\Http\Controllers\GammaBlastRadarController::class, 'getData'])->name('api.gamma-blast.data');
Route::get('/api/gamma-blast/expiries', [\App\Http\Controllers\GammaBlastRadarController::class, 'getExpiries'])->name('api.gamma-blast.expiries');
Route::post('/api/gamma-blast/alerts/log', [\App\Http\Controllers\GammaBlastRadarController::class, 'logAlert'])->name('api.gamma-blast.alerts.log');
Route::get('/api/gamma-blast/alerts', [\App\Http\Controllers\GammaBlastRadarController::class, 'getAlertLogs'])->name('api.gamma-blast.alerts');
Route::delete('/api/gamma-blast/alerts', [\App\Http\Controllers\GammaBlastRadarController::class, 'clearAlertLogs'])->name('api.gamma-blast.alerts.clear');

// V2 Dedicated Video Alert System (TESTING · VIDEO · TIER_S)
Route::get('/api/v2/video-alerts/evaluate', [\App\Http\Controllers\V2VideoAlertController::class, 'evaluate'])->name('v2.video-alerts.evaluate');
Route::get('/api/v2/video-alerts', [\App\Http\Controllers\V2VideoAlertController::class, 'index'])->name('v2.video-alerts.index');
Route::delete('/api/v2/video-alerts', [\App\Http\Controllers\V2VideoAlertController::class, 'clear'])->name('v2.video-alerts.clear');

Route::get('/nifty-weightage-monitor', [\App\Http\Controllers\NiftyWeightageMonitorController::class, 'index'])->name('nifty.weightage.monitor');
Route::get('/api/nifty-weightage-monitor/data', [\App\Http\Controllers\NiftyWeightageMonitorController::class, 'getData'])->name('api.nifty.weightage.monitor.data');

// Breadth Impulse Calendar (Multi-Day STK / OPT / BOTH Counts & Worthiness Forensics)
Route::get('/breadth-impulse-calendar', [\App\Http\Controllers\BreadthImpulseCalendarController::class, 'index'])->name('breadth.impulse.calendar');
Route::get('/api/breadth-impulse-calendar/summary', [\App\Http\Controllers\BreadthImpulseCalendarController::class, 'summary'])->name('api.breadth.impulse.summary');
Route::get('/api/breadth-impulse-calendar/day', [\App\Http\Controllers\BreadthImpulseCalendarController::class, 'dayDetail'])->name('api.breadth.impulse.day');

// EOD 15:25 Next-Day Signal Scanner (Validated 2-Year Options + Futures Setups)
Route::get('/eod-next-day-signals', [\App\Http\Controllers\EodNextDaySignalController::class, 'index'])->name('eod-signals.index');
Route::post('/api/eod-next-day-signals/run', [\App\Http\Controllers\EodNextDaySignalController::class, 'run'])->name('api.eod-signals.run');

// S4 + OI 3-Bar Clean Runner Research Lab (6-Month Forensics)
Route::get('/scalper-s4-lab', [\App\Http\Controllers\ScalperS4LabController::class, 'index'])->name('scalper.s4.lab');
Route::get('/api/scalper-s4-lab/data', [\App\Http\Controllers\ScalperS4LabController::class, 'data'])->name('api.scalper.s4.lab.data');

// ZeroClick V2 Execution Bridge (Entry, Pre-Verified Exit, Trailing SL Sync & Logs)
Route::post('/api/v2/zeroclick/entry',   [\App\Http\Controllers\ZeroClickBridgeController::class, 'entry'])->name('api.v2.zeroclick.entry');
Route::post('/api/v2/zeroclick/exit',    [\App\Http\Controllers\ZeroClickBridgeController::class, 'exit'])->name('api.v2.zeroclick.exit');
Route::post('/api/v2/zeroclick/sync-sl', [\App\Http\Controllers\ZeroClickBridgeController::class, 'syncSl'])->name('api.v2.zeroclick.sync_sl');
Route::get('/api/v2/zeroclick/logs',     [\App\Http\Controllers\ZeroClickBridgeController::class, 'logs'])->name('api.v2.zeroclick.logs');
Route::post('/api/v2/zeroclick/logs/{id}/resend', [\App\Http\Controllers\ZeroClickBridgeController::class, 'resendLog'])->name('api.v2.zeroclick.logs.resend');
Route::delete('/api/v2/zeroclick/logs',  [\App\Http\Controllers\ZeroClickBridgeController::class, 'clearLogs'])->name('api.v2.zeroclick.logs.clear');
Route::post('/api/nifty-weightage-monitor/alert-log', [\App\Http\Controllers\NiftyWeightageMonitorController::class, 'logAlert'])->name('api.nifty.weightage.monitor.alert-log');
Route::get('/api/nifty-weightage-monitor/alert-logs', [\App\Http\Controllers\NiftyWeightageMonitorController::class, 'getAlertLogs'])->name('api.nifty.weightage.monitor.alert-logs');
Route::post('/api/nifty-weightage-monitor/alert-logs/{id}/dispatch', [\App\Http\Controllers\NiftyWeightageMonitorController::class, 'dispatchAlertLog'])->name('api.nifty.weightage.monitor.alert-logs.dispatch');
Route::delete('/api/nifty-weightage-monitor/alert-logs', [\App\Http\Controllers\NiftyWeightageMonitorController::class, 'clearAlertLogs'])->name('api.nifty.weightage.monitor.alert-logs.clear');

// Option Expiry Day-over-Day Dynamics & OI/Volume Radar
Route::get('/expiry-oi-volume-analysis', [\App\Http\Controllers\ExpiryOiVolumeAnalysisController::class, 'index'])->name('expiry.oi.volume.analysis');
Route::get('/expiry-day-dynamics', [\App\Http\Controllers\ExpiryOiVolumeAnalysisController::class, 'index']);
Route::get('/api/expiry-oi-volume-analysis/data', [\App\Http\Controllers\ExpiryOiVolumeAnalysisController::class, 'getData'])->name('api.expiry.oi.volume.analysis.data');
Route::get('/api/expiry-oi-volume-analysis/strike-history', [\App\Http\Controllers\ExpiryOiVolumeAnalysisController::class, 'getStrikeHistory'])->name('api.expiry.oi.volume.analysis.strike-history');

// Live Straddle Decay & Expansion Radar (Live Stream Spikes & Continuous Alarm)
Route::get('/live-straddle-radar', [\App\Http\Controllers\LiveStraddleRadarController::class, 'index'])->name('live.straddle.radar');
Route::get('/api/live-straddle-radar/data', [\App\Http\Controllers\LiveStraddleRadarController::class, 'getData'])->name('api.live.straddle.radar.data');
Route::get('/api/live-straddle-radar/ws-url', [\App\Http\Controllers\LiveStraddleRadarController::class, 'getWsUrl'])->name('api.live.straddle.radar.ws-url');

// Market Pulse: Global & India Trending News, Top-Rated Economic Events & Daily 9:00 AM Briefing
Route::get('/market-pulse', [\App\Http\Controllers\MarketPulseController::class, 'index'])->name('market-pulse.index');
Route::get('/pre-market-outlook', [\App\Http\Controllers\PreMarketOutlookController::class, 'index'])->name('pre-market-outlook.index');
Route::post('/api/pre-market-outlook/generate', [\App\Http\Controllers\PreMarketOutlookController::class, 'generate'])->name('pre-market-outlook.generate');
Route::get('/api/market-pulse/data', [\App\Http\Controllers\MarketPulseController::class, 'data'])->name('market-pulse.data');
Route::post('/api/market-pulse/refresh', [\App\Http\Controllers\MarketPulseController::class, 'refresh'])->name('market-pulse.refresh');
Route::post('/api/market-pulse/briefing/acknowledge', [\App\Http\Controllers\MarketPulseController::class, 'acknowledgeBriefing'])->name('market-pulse.briefing.acknowledge');
Route::post('/api/market-pulse/briefing/send', [\App\Http\Controllers\MarketPulseController::class, 'sendBriefing'])->name('market-pulse.briefing.send');

// NIFTY 09:15 Open=High / Open=Low Directional Confidence Monitor
Route::get('/open-high-low', [\App\Http\Controllers\OpenHighLowController::class, 'index'])->name('open-high-low.index');
Route::get('/api/open-high-low/data', [\App\Http\Controllers\OpenHighLowController::class, 'getData'])->name('api.open-high-low.data');

// NIFTY Trend Level Lab (Flexible 2x2 Breadth Matrix on /trend RES/SUP/EARTH levels)
Route::get('/labs/nifty-trend-levels', [\App\Http\Controllers\NiftyTrendLevelLabController::class, 'index'])->name('labs.nifty-trend-levels');

// Market Story Matrix (Isolated 38-Factor x 3-Timeframe Experimental Shadow Engine)
Route::get('/labs/market-story-matrix', [\App\Http\Controllers\MarketStoryMatrixController::class, 'index'])->name('labs.market-story-matrix');
Route::get('/api/labs/market-story-matrix/data', [\App\Http\Controllers\MarketStoryMatrixController::class, 'data'])->name('api.labs.market-story-matrix.data');

// Alert Audit & Governance Lab (Daily Scorecards, Multi-Day Leaderboard & Prune Queue)
Route::get('/labs/alert-audit', [\App\Http\Controllers\AlertAuditLabController::class, 'index'])->name('labs.alert-audit');
Route::get('/api/labs/alert-audit/data', [\App\Http\Controllers\AlertAuditLabController::class, 'data'])->name('api.labs.alert-audit.data');
Route::post('/api/labs/alert-audit/run', [\App\Http\Controllers\AlertAuditLabController::class, 'runAudit'])->name('api.labs.alert-audit.run');
Route::post('/api/labs/alert-audit/findings/{id}/status', [\App\Http\Controllers\AlertAuditLabController::class, 'updateFindingStatus'])->name('api.labs.alert-audit.findings.status');

// Pre-Market Day Regime + Live DOM-30 Delta Health + Top-5 Delta Alerts
Route::get('/api/pre-market-regime', [\App\Http\Controllers\PreMarketRegimeController::class, 'show'])->name('api.pre-market-regime');
Route::get('/api/labs/alert-audit/calibration', [\App\Http\Controllers\AlertAuditLabController::class, 'calibration'])->name('api.labs.alert-audit.calibration');
Route::post('/api/labs/alert-audit/classifications', [\App\Http\Controllers\AlertAuditLabController::class, 'saveClassification'])->name('api.labs.alert-audit.classifications.save');

// NIFTY CPR Intelligence Engine & DOM-30 Level Proximity Radar
Route::get('/cpr-intelligence', [\App\Http\Controllers\CprIntelligenceController::class, 'index'])->name('cpr.intelligence.index');
Route::get('/api/cpr-intelligence/data', [\App\Http\Controllers\CprIntelligenceController::class, 'getData'])->name('api.cpr-intelligence.data');
Route::post('/api/cpr-intelligence/alerts/log', [\App\Http\Controllers\CprIntelligenceController::class, 'logAlert'])->name('api.cpr-intelligence.alerts.log');
Route::get('/api/cpr-intelligence/alerts', [\App\Http\Controllers\CprIntelligenceController::class, 'getAlerts'])->name('api.cpr-intelligence.alerts');
Route::post('/api/cpr-intelligence/alerts/{id}/outcome', [\App\Http\Controllers\CprIntelligenceController::class, 'updateOutcome'])->name('api.cpr-intelligence.alerts.outcome');
Route::delete('/api/cpr-intelligence/alerts', [\App\Http\Controllers\CprIntelligenceController::class, 'clearAlerts'])->name('api.cpr-intelligence.alerts.clear');
Route::get('/api/cpr-intelligence/alerts/export', [\App\Http\Controllers\CprIntelligenceController::class, 'exportCsv'])->name('api.cpr-intelligence.alerts.export');

// Centralized Unified Alert & Event Logs (all sources, persistent DB history for missed alerts & backtesting)
Route::get('/api/alerts/logs', [\App\Http\Controllers\UnifiedAlertLogController::class, 'index'])->name('api.alerts.logs.index');
Route::post('/api/alerts/logs', [\App\Http\Controllers\UnifiedAlertLogController::class, 'store'])->name('api.alerts.logs.store');
Route::post('/api/alerts/logs/ack-all', [\App\Http\Controllers\UnifiedAlertLogController::class, 'acknowledgeAll'])->name('api.alerts.logs.ack-all');
Route::post('/api/alerts/logs/{id}/ack', [\App\Http\Controllers\UnifiedAlertLogController::class, 'acknowledge'])->name('api.alerts.logs.ack');

// Stateful Market Switchboard Engine (Active/Stacked/Exited switches for Nifty MTF V2)
Route::get('/api/switchboard', [\App\Http\Controllers\MarketSwitchboardController::class, 'index'])->name('api.switchboard.index');
Route::get('/api/switchboard/timeline', [\App\Http\Controllers\MarketSwitchboardController::class, 'timelineData'])->name('api.switchboard.timeline');
Route::get('/labs/switchboard-timeline', [\App\Http\Controllers\MarketSwitchboardController::class, 'timelinePage'])->name('labs.switchboard-timeline');





