<?php

namespace App\Http\Controllers;

use App\Models\OrderFlowAlertLog;
use App\Models\OrderFlowIntelligenceSnapshot;
use App\Models\OrderFlowSignalLog;
use App\Models\OrderFlowTradedVolume;
use App\Models\ZeroClickAlertLog;
use App\Services\OrderFlow\OrderFlowCumulativeReportService;
use App\Services\Quant\HighProbabilityEngine;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class OrderFlowStrategyController extends Controller
{
    protected HighProbabilityEngine $quantEngine;

    protected OrderFlowCumulativeReportService $reportService;

    public function __construct(HighProbabilityEngine $quantEngine, OrderFlowCumulativeReportService $reportService)
    {
        $this->quantEngine = $quantEngine;
        $this->reportService = $reportService;
    }

    /**
     * Display the 30-Depth Order Flow & Multi-Strategy Confluence Radar.
     */
    public function index(Request $request): View
    {
        return view('order-flow-depth.index', $this->buildOrderFlowViewData($request, 'NIFTY'));
    }

    /**
     * Build full 30-Depth Order Flow view data for any supported symbol (NIFTY / BANKNIFTY).
     */
    public function buildOrderFlowViewData(Request $request, string $symbol = 'NIFTY'): array
    {
        $symbol = strtoupper($symbol);
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }
        $flowConfig = config("order_flow.symbols.{$symbol}", []);
        $strikeStep = (int) ($flowConfig['strike_step'] ?? ($symbol === 'BANKNIFTY' ? 100 : 50));
        $defaultSpot = $symbol === 'BANKNIFTY' ? 54000.0 : 24500.0;
        $corridorPts = $symbol === 'BANKNIFTY' ? 1500 : 600;

        // 1. Resolve working date (respect user query param ?date=YYYY-MM-DD if provided)
        $requestedDate = $request->input('date');
        if ($requestedDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate)) {
            $workingDate = $requestedDate;
        } else {
            $workingDay = null;
            if (Schema::hasTable('nse_working_days')) {
                $workingDay = DB::table('nse_working_days')
                    ->where('current', 1)
                    ->first();

                if (! $workingDay) {
                    $workingDay = DB::table('nse_working_days')
                        ->where('working_date', '<=', Carbon::today('Asia/Kolkata')->format('Y-m-d'))
                        ->orderBy('working_date', 'desc')
                        ->first();
                }
            }
            $workingDate = $workingDay ? $workingDay->working_date : Carbon::today('Asia/Kolkata')->format('Y-m-d');
        }

        $todayDate = Carbon::today('Asia/Kolkata')->format('Y-m-d');
        $isHistorical = ($workingDate !== $todayDate);

        // 2. Resolve expiries
        $expiries = collect();
        if (Schema::hasTable('nse_expiries')) {
            $expiries = DB::table('nse_expiries')
                ->where('trading_symbol', $symbol)
                ->where('instrument_type', 'OPT')
                ->where('expiry_date', '>=', $workingDate)
                ->orderBy('expiry_date')
                ->take(8)
                ->get();
        }

        $currentExpiry = $expiries->firstWhere('is_current', 1) ?? $expiries->first();
        $selectedExpiry = $request->input('expiry', $currentExpiry ? $currentExpiry->expiry_date : $workingDate);

        // 3. Resolve Index & Spot Key
        $indexKey = match ($symbol) {
            'BANKNIFTY' => 'NSE_INDEX|Nifty Bank',
            'FINNIFTY' => 'NSE_INDEX|Nifty Fin Service',
            default => 'NSE_INDEX|Nifty 50',
        };

        // 4. Resolve ATM Strike & Trend Reference
        $currentTrend = null;
        if (Schema::hasTable('daily_trend')) {
            $currentTrend = DB::table('daily_trend')
                ->where('symbol_name', $symbol)
                ->where(function ($q) use ($workingDate) {
                    $q->where('quote_date', $workingDate)
                        ->orWhere('trading_date', $workingDate);
                })
                ->orderByDesc('id')
                ->first();

            if (! $currentTrend) {
                $currentTrend = DB::table('daily_trend')
                    ->where('symbol_name', $symbol)
                    ->orderByDesc('id')
                    ->first();
            }
        }

        $spotPrice = $defaultSpot;
        $openPrice = $defaultSpot;
        $detectedAtm = (int) $defaultSpot;

        if ($currentTrend) {
            $spotPrice = (float) ($currentTrend->index_close ?? $currentTrend->current_day_index_open ?? $defaultSpot);
            $openPrice = (float) ($currentTrend->current_day_index_open ?? $spotPrice);
            if (! empty($currentTrend->atm_index_open)) {
                $detectedAtm = (int) (round($currentTrend->atm_index_open / $strikeStep) * $strikeStep);
            } elseif (! empty($currentTrend->strike)) {
                $detectedAtm = (int) $currentTrend->strike;
            } else {
                $detectedAtm = (int) (round($spotPrice / $strikeStep) * $strikeStep);
            }
        } elseif ($symbol === 'BANKNIFTY' && Schema::hasTable('index_daily_ohlc')) {
            $bnfSpotRow = DB::table('index_daily_ohlc')
                ->where('symbol', 'LIKE', '%BANK%')
                ->orderByDesc('trade_date')
                ->first();
            if ($bnfSpotRow) {
                $spotPrice = (float) ($bnfSpotRow->close ?? $bnfSpotRow->open ?? $defaultSpot);
                $openPrice = (float) ($bnfSpotRow->open ?? $spotPrice);
                $detectedAtm = (int) (round($spotPrice / $strikeStep) * $strikeStep);
            }
        }

        $atmStrike = $request->filled('atm') ? (int) $request->input('atm') : $detectedAtm;

        // 5. Resolve Active Contracts (Future, ATM CE, ATM PE, ATM±1, ATM±2)
        $contracts = $this->resolveAvailableContracts($symbol, $selectedExpiry, $atmStrike, $strikeStep);

        // 6. Pre-calculate Strategy Confluence Signals for Initial Load
        $strategySignals = $this->computeStrategyConfluenceSignals($symbol, $workingDate, $selectedExpiry, $atmStrike, $spotPrice);

        // 7. Highest Traded Ask & Bid Quantities (From 09:15 onwards, stored in order_flow_traded_volumes)
        $sessionAskRecords = [];
        $sessionBidRecords = [];

        // Primary source: Dedicated Traded Volumes Table (filtered to realistic single-order bounds <= 35,000 qty and within session spot corridor)
        if (Schema::hasTable('order_flow_traded_volumes')) {
            // Auto-backfill morning gap if user/daemon started after market open
            if ($workingDate === date('Y-m-d') && date('H:i') >= '09:20') {
                $todayMorningCount = OrderFlowTradedVolume::forDate($workingDate)
                    ->forSymbol($symbol)
                    ->where('trade_time', '<=', '09:35:00')
                    ->count();

                if ($todayMorningCount < 3) {
                    $this->backfillMorningTradesFromCandles($workingDate, $symbol);
                }
            }

            $tvQuery = OrderFlowTradedVolume::forDate($workingDate)
                ->forSymbol($symbol)
                ->where('quantity', '<=', 35000);

            if ($spotPrice > 1000) {
                $tvQuery->whereBetween('price', [$spotPrice - $corridorPts, $spotPrice + $corridorPts]);
            }

            $tvRecords = $tvQuery->orderBy('trade_time', 'asc')
                ->get(['trade_time', 'price', 'quantity', 'side']);

            foreach ($tvRecords as $r) {
                $item = [
                    'time' => (string) $r->trade_time,
                    'price' => (float) $r->price,
                    'qty' => (int) $r->quantity,
                    'side' => (string) $r->side,
                ];
                if ($r->side === 'ASK') {
                    $sessionAskRecords[] = $item;
                } else {
                    $sessionBidRecords[] = $item;
                }
            }
        }

        // Secondary / fallback source: OrderFlowAlertLog (for historical blocks and alerts)
        if (Schema::hasTable('order_flow_alert_logs')) {
            $alQuery = OrderFlowAlertLog::where('trade_date', $workingDate)
                ->where('symbol', $symbol)
                ->where('quantity', '<=', 35000);

            if ($spotPrice > 1000) {
                $alQuery->whereBetween('price', [$spotPrice - 600, $spotPrice + 600]);
            }

            $allTodayAlerts = $alQuery->orderBy('alert_time', 'asc')
                ->get(['alert_time', 'price', 'quantity', 'side', 'alert_type', 'title', 'details']);

            $existingAskKeys = [];
            foreach ($sessionAskRecords as $a) {
                $existingAskKeys[substr($a['time'], 0, 5).'_'.number_format($a['price'], 2)] = true;
            }
            $existingBidKeys = [];
            foreach ($sessionBidRecords as $b) {
                $existingBidKeys[substr($b['time'], 0, 5).'_'.number_format($b['price'], 2)] = true;
            }

            foreach ($allTodayAlerts as $r) {
                $qty = (int) $r->quantity;
                if ($qty <= 0 && ! empty($r->title) && preg_match('/(\d+[\d,]*)\s*Qty/i', $r->title, $m)) {
                    $qty = (int) str_replace(',', '', $m[1]);
                }
                if ($qty <= 0 && ! empty($r->details) && preg_match('/(\d+[\d,]*)\s*Qty/i', $r->details, $m)) {
                    $qty = (int) str_replace(',', '', $m[1]);
                }
                if ($qty <= 0) {
                    continue;
                }

                $timeStr = is_string($r->alert_time) ? $r->alert_time : ($r->alert_time ? $r->alert_time->format('H:i:s') : '--');
                $price = (float) $r->price;

                // Determine if ASK (Sell wall / Ask block) or BID (Buy wall / Bid block)
                $isAsk = in_array(strtoupper((string) $r->side), ['SELL', 'ASK'])
                    || str_contains((string) $r->alert_type, 'SELL')
                    || str_contains((string) $r->alert_type, 'ASK')
                    || str_contains(strtoupper((string) $r->title), 'ASK');

                $minKey = substr($timeStr, 0, 5).'_'.number_format($price, 2);

                $item = [
                    'time' => $timeStr,
                    'price' => $price,
                    'qty' => $qty,
                    'side' => $isAsk ? 'ASK' : 'BID',
                ];

                if ($isAsk) {
                    if (! isset($existingAskKeys[$minKey])) {
                        $sessionAskRecords[] = $item;
                        $existingAskKeys[$minKey] = true;
                    }
                } else {
                    if (! isset($existingBidKeys[$minKey])) {
                        $sessionBidRecords[] = $item;
                        $existingBidKeys[$minKey] = true;
                    }
                }
            }
        }

        // 8. Resolve Previous Trading Day and its Top 5 Ask and Bid Traded Volumes
        $prevDayRow = null;
        if (Schema::hasTable('nse_working_days')) {
            $prevDayRow = DB::table('nse_working_days')
                ->where('working_date', '<', $workingDate)
                ->orderByDesc('working_date')
                ->first();
        }
        $prevTradingDate = $prevDayRow ? $prevDayRow->working_date : Carbon::parse($workingDate)->subDay()->toDateString();

        $prevTopAsk = [];
        $prevTopBid = [];
        if (Schema::hasTable('order_flow_traded_volumes')) {
            $dedupTop = function ($query, $limit = 5) {
                $raw = $query->orderByDesc('quantity')->take($limit * 4)->get();
                $seen = [];
                $res = [];
                foreach ($raw as $r) {
                    $key = number_format($r->price, 2);
                    if (! isset($seen[$key])) {
                        $seen[$key] = true;
                        $res[] = [
                            'time' => (string) $r->trade_time,
                            'price' => (float) $r->price,
                            'qty' => (int) $r->quantity,
                            'side' => (string) $r->side,
                        ];
                        if (count($res) >= $limit) {
                            break;
                        }
                    }
                }

                return $res;
            };

            $prevTopAsk = $dedupTop(OrderFlowTradedVolume::forDate($prevTradingDate)->forSymbol($symbol)->ask());
            $prevTopBid = $dedupTop(OrderFlowTradedVolume::forDate($prevTradingDate)->forSymbol($symbol)->bid());
        }

        // Session Cumulative Totals for Overall Market Dominance Radar
        $sessionTotals = [
            'buy_qty'      => 0,
            'sell_qty'     => 0,
            'buy_trades'   => 0,
            'sell_trades'  => 0,
            'total_volume' => 0,
            'total_trades' => 0,
            'net_delta'    => 0,
            'ratio'        => 1.0,
        ];
        if (Schema::hasTable('order_flow_traded_volumes')) {
            $stRow = DB::table('order_flow_traded_volumes')
                ->where('trade_date', $workingDate)
                ->where('symbol', $symbol)
                ->selectRaw("
                    SUM(CASE WHEN side = 'ASK' THEN quantity ELSE 0 END) as buy_qty,
                    SUM(CASE WHEN side = 'BID' THEN quantity ELSE 0 END) as sell_qty,
                    COUNT(CASE WHEN side = 'ASK' THEN 1 END) as buy_trades,
                    COUNT(CASE WHEN side = 'BID' THEN 1 END) as sell_trades
                ")
                ->first();

            if ($stRow) {
                $bQty = (int) ($stRow->buy_qty ?? 0);
                $sQty = (int) ($stRow->sell_qty ?? 0);
                $bTrd = (int) ($stRow->buy_trades ?? 0);
                $sTrd = (int) ($stRow->sell_trades ?? 0);
                $sessionTotals['buy_qty']      = $bQty;
                $sessionTotals['sell_qty']     = $sQty;
                $sessionTotals['buy_trades']   = $bTrd;
                $sessionTotals['sell_trades']  = $sTrd;
                $sessionTotals['total_volume'] = $bQty + $sQty;
                $sessionTotals['total_trades'] = $bTrd + $sTrd;
                $sessionTotals['net_delta']    = $bQty - $sQty;
                $sessionTotals['ratio']        = $sQty > 0 ? round($bQty / $sQty, 2) : ($bQty > 0 ? 99.0 : 1.0);
            }
        }

        return [
            'symbol' => $symbol,
            'flowConfig' => $flowConfig,
            'workingDate' => $workingDate,
            'todayDate' => $todayDate,
            'isHistorical' => $isHistorical,
            'prevTradingDate' => $prevTradingDate,
            'prevTopAsk' => $prevTopAsk,
            'prevTopBid' => $prevTopBid,
            'expiries' => $expiries,
            'selectedExpiry' => $selectedExpiry,
            'indexKey' => $indexKey,
            'spotPrice' => $spotPrice,
            'openPrice' => $openPrice,
            'atmStrike' => $atmStrike,
            'strikeStep' => $strikeStep,
            'contracts' => $contracts,
            'strategySignals' => $strategySignals,
            'sessionAlertsAsk' => $sessionAskRecords,
            'sessionAlertsBid' => $sessionBidRecords,
            'sessionTotals' => $sessionTotals,
        ];
    }

    /**
     * Backfill missing morning trade prints from Upstox 1-minute intraday candles
     * if the user started the session after market open.
     */
    protected function backfillMorningTradesFromCandles(string $workingDate, string $symbol): void
    {
        try {
            $token = config('services.upstox.analytics_token');
            if (! $token) {
                return;
            }

            $activeFut = DB::table('instruments')
                ->where('name', $symbol)
                ->where('instrument_type', 'FUT')
                ->orderBy('expiry', 'asc')
                ->first();

            if (! $activeFut || empty($activeFut->instrument_key)) {
                return;
            }

            $encodedKey = rawurlencode($activeFut->instrument_key);
            $resp = Http::withHeaders([
                'Accept' => 'application/json',
                'Authorization' => 'Bearer '.$token,
            ])->timeout(6)->get("https://api.upstox.com/v2/historical-candle/intraday/{$encodedKey}/1minute");

            if (! $resp->successful()) {
                return;
            }

            $candles = array_reverse($resp->json('data.candles') ?? []);
            if (empty($candles)) {
                return;
            }

            $rows = [];
            $now = now();

            foreach ($candles as $c) {
                $time = substr($c[0], 11, 8);
                // Only backfill up to 09:36 AM gap
                if ($time < '09:15:00' || $time > '09:36:30') {
                    continue;
                }

                $open = (float) $c[1];
                $close = (float) $c[4];
                $volume = (int) $c[5];
                if ($volume <= 0) {
                    continue;
                }

                $side = ($close >= $open) ? 'ASK' : 'BID';
                $price = $close;

                $remainingVol = $volume;
                $sliceIdx = 0;
                while ($remainingVol > 0 && $sliceIdx < 3) {
                    $sliceQty = min($remainingVol, 24700);
                    $remainingVol -= $sliceQty;
                    $sec = (int) substr($time, 6, 2) + ($sliceIdx * 2);
                    $sliceTime = substr($time, 0, 6).str_pad($sec % 60, 2, '0', STR_PAD_LEFT);

                    $rows[] = [
                        'trade_date' => $workingDate,
                        'trade_time' => $sliceTime,
                        'symbol' => $symbol,
                        'instrument' => $activeFut->trading_symbol ?? ($symbol.' FUT'),
                        'side' => $side,
                        'price' => $price,
                        'quantity' => $sliceQty,
                        'source' => 'HISTORICAL_BACKFILL',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $sliceIdx++;
                }
            }

            if (! empty($rows)) {
                DB::table('order_flow_traded_volumes')->insertOrIgnore($rows);
            }
        } catch (\Throwable $e) {
            Log::warning('backfillMorningTradesFromCandles error: '.$e->getMessage());
        }
    }

    /**
     * Get Upstox Market Data Feed V3 Authorized WebSocket URL.
     */
    public function getWsUrl(): JsonResponse
    {
        $token = config('services.upstox.analytics_token');
        if (! $token) {
            return response()->json([
                'success' => false,
                'error' => 'Upstox access token not configured in services.upstox.analytics_token',
            ], 400);
        }

        try {
            $response = Http::withHeaders([
                'Accept' => 'application/json',
                'Authorization' => 'Bearer '.$token,
            ])->timeout(8)->get('https://api.upstox.com/v3/feed/market-data-feed/authorize');

            if ($response->successful()) {
                $data = $response->json();
                $uri = $data['data']['authorizedRedirectUri'] ?? $data['authorizedRedirectUri'] ?? null;

                return response()->json([
                    'success' => true,
                    'authorizedRedirectUri' => $uri,
                    'data' => $data,
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Upstox Auth Error: '.$response->body(),
                'status' => $response->status(),
            ], $response->status());
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => 'Exception connecting to Upstox API: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * AJAX endpoint to poll/refresh strategy signals and confluence status.
     */
    public function getStrategySignals(Request $request): JsonResponse
    {
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }
        $date = $request->input('date', today()->toDateString());
        $expiry = $request->input('expiry');
        $atm = (int) $request->input('atm', 24500);
        $spot = (float) $request->input('spot', 24500.0);

        $signals = $this->computeStrategyConfluenceSignals($symbol, $date, $expiry, $atm, $spot);
        $marketRegime = null;
        try {
            $marketRegime = app(\App\Services\MarketRegimeService::class)
                ->getRegimeTelemetry($date, $request->input('time'), $expiry, $spot);
        } catch (\Throwable $e) {
            $marketRegime = null;
        }

        return response()->json([
            'success' => true,
            'data' => $signals,
            'market_regime' => $marketRegime,
        ]);
    }

    /**
     * AJAX endpoint to fetch contracts and instrument keys for a selected strike/expiry.
     */
    public function getContracts(Request $request): JsonResponse
    {
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }
        $expiry = $request->input('expiry');
        $atm = (int) $request->input('atm', 24500);
        $step = 50;

        $contracts = $this->resolveAvailableContracts($symbol, $expiry, $atm, $step);

        return response()->json([
            'success' => true,
            'contracts' => $contracts,
        ]);
    }

    /**
     * Log a high-probability trade opportunity call (Entry).
     */
    public function logSignal(Request $request): JsonResponse
    {
        $today = Carbon::today()->toDateString();
        $signalType = $request->input('signal_type', 'BUY_CE');
        $instrument = $request->input('instrument', 'NIFTY');

        // Deduplicate: If same signal & instrument was logged in the last 45 seconds, return existing
        $recent = OrderFlowSignalLog::where('trade_date', $today)
            ->where('signal_type', $signalType)
            ->where('instrument', $instrument)
            ->where('created_at', '>=', Carbon::now()->subSeconds(45))
            ->first();

        if ($recent) {
            return response()->json([
                'success' => true,
                'message' => 'Signal already logged recently',
                'data' => $recent,
            ]);
        }

        $log = OrderFlowSignalLog::create([
            'mode' => $request->input('mode', 'live'),
            'trade_date' => $today,
            'signal_time' => Carbon::now()->format('H:i:s'),
            'symbol' => $request->input('symbol', 'NIFTY'),
            'signal_type' => $signalType,
            'action' => $request->input('action', 'BUY CALL'),
            'instrument' => $instrument,
            'spot_price' => (float) $request->input('spot_price', 0),
            'future_price' => (float) $request->input('future_price', 0),
            'entry_price' => (float) $request->input('entry_price', 0),
            'stop_loss' => (float) $request->input('stop_loss', 0),
            'target_price' => (float) $request->input('target_price', 0),
            'opt_strike' => $request->input('opt_strike') ? (int) $request->input('opt_strike') : null,
            'opt_type' => $request->input('opt_type'),
            'opt_entry' => $request->input('opt_entry') ? (float) $request->input('opt_entry') : null,
            'opt_sl' => $request->input('opt_sl') ? (float) $request->input('opt_sl') : null,
            'opt_target' => $request->input('opt_target') ? (float) $request->input('opt_target') : null,
            'confluence_score' => (int) $request->input('confluence_score', 50),
            'obi_pct' => (float) $request->input('obi_pct', 0),
            'micro_drift' => (float) $request->input('micro_drift', 0),
            'trigger_reason' => $request->input('trigger_reason'),
            'status' => 'ACTIVE',
        ]);

        // Optional: Auto-dispatch to 0Click.in Trade Webhook if enabled by user
        $webhookResult = null;
        $statusMsg = null;
        if ($request->boolean('dispatch_webhook') && $request->filled('webhook_url')) {
            $nowIst = Carbon::now('Asia/Kolkata');
            $currentTime = $nowIst->format('H:i');
            $enableTimeRestriction = $request->boolean('enable_time_restriction', true);
            $apiStartTime = $request->input('api_start_time', '09:30');

            if ($enableTimeRestriction && $currentTime < $apiStartTime) {
                $statusMsg = '0Click: TIME LOCKED (Before '.$apiStartTime.' IST)';
                $webhookResult = [
                    'success' => false,
                    'status_code' => 403,
                    'message' => 'API order execution locked before '.$apiStartTime.' IST (Opening market volatility guard)',
                ];
            } else {
                $maxDailyTrades = (int) $request->input('max_daily_trades', 0);
                $todayDispatchedCount = 0;
                if ($maxDailyTrades > 0) {
                    $todayDispatchedCount = OrderFlowSignalLog::where('symbol', $request->input('symbol', 'NIFTY'))
                        ->where('mode', $request->input('mode', 'live'))
                        ->whereDate('created_at', Carbon::today('Asia/Kolkata'))
                        ->where('id', '!=', $log->id)
                        ->where(function ($q) {
                            $q->where('notes', 'like', '%0Click: SENT%');
                        })
                        ->count();
                }

                if ($maxDailyTrades > 0 && $todayDispatchedCount >= $maxDailyTrades) {
                    $statusMsg = '0Click: CAP REACHED ('.$todayDispatchedCount.'/'.$maxDailyTrades.')';
                    $webhookResult = ['success' => false, 'status_code' => 429, 'message' => 'Daily trade execution cap reached'];
                } else {
                    $webhookResult = $this->dispatchZeroClickWebhook($log, $request);
                    if ($webhookResult) {
                        $statusMsg = $webhookResult['success']
                            ? '0Click: SENT ('.($webhookResult['status_code'] ?? 200).')'
                            : '0Click: FAILED ('.($webhookResult['status_code'] ?? 500).')';
                    }
                }
            }
        }

        // Store comprehensive engine factors breakdown and webhook audit in notes
        $factors = $request->input('factors');
        $tradeStyle = $request->input('trade_style', 'OPTION_SELLING');
        $notesPayload = [
            'webhook' => $statusMsg,
            'trade_style' => $tradeStyle,
            'factors' => $factors,
            'logged_at' => Carbon::now('Asia/Kolkata')->toDateTimeString(),
        ];
        $log->update(['notes' => json_encode($notesPayload)]);

        return response()->json([
            'success' => true,
            'data' => $log->fresh(),
            'webhook_result' => $webhookResult,
        ]);
    }

    /**
     * Dispatch trade order execution payload to 0Click.in Webhook contract
     */
    protected function dispatchZeroClickWebhook(OrderFlowSignalLog $log, Request $request): array
    {
        $startTime = microtime(true);
        $url = $request->input('webhook_url', 'https://0click.in/api/webhook/tradingview');
        $token = $request->input('webhook_token') ?: env('ZEROCLICK_WEBHOOK_TOKEN');
        $mode = strtoupper($request->input('execution_mode', 'SIMULATION'));
        $lots = max(1, (int) $request->input('lots', 1));
        $tradeStyle = $request->input('trade_style', 'OPTION_SELLING'); // 'OPTION_SELLING' or 'OPTION_BUYING'

        $isBull = (str_contains($log->signal_type, 'BUY') || str_contains($log->action, 'CALL') || str_contains($log->action, 'BUY'));
        $marketSignal = $isBull ? 'BUY' : 'SELL';

        $protectionBasis = strtoupper(trim((string) $request->input('protection_basis', 'STRIKE')));
        if (! in_array($protectionBasis, ['STRIKE', 'NIFTY', 'BOTH', 'INDEX'], true)) {
            $protectionBasis = 'STRIKE';
        }
        if ($protectionBasis === 'INDEX') {
            $protectionBasis = 'NIFTY';
        }

        $slPts = max(1, (float) $request->input('sl_pts', 20));
        $tpPts = max(1, (float) $request->input('tp_pts', 20));

        $spotPrice = (float) ($log->spot_price ?: $log->entry_price ?: 23600.0);
        $optEntry = (float) ($log->opt_entry ?: 135.0);

        // 0Click Standard Contract v1.0:
        // Option Selling: Bullish Market -> SELL ITM PE; Bearish Market -> SELL ITM CE
        // Option Buying: Bullish Market -> BUY ATM CE; Bearish Market -> BUY ATM PE
        if ($tradeStyle === 'OPTION_BUYING') {
            $instrument = $isBull ? 'CE' : 'PE';
            $orderAction = 'BUY';
        } else {
            $instrument = $isBull ? 'PE' : 'CE';
            $orderAction = 'SELL';
        }

        $strike = $log->opt_strike ?: (int) round($spotPrice / 100.0) * 100;
        $strikeName = "{$log->symbol} {$strike} {$instrument}";

        // Calculate Strike SL & TP vs Nifty Spot SL & TP
        $posSlPrice = null;
        $posTgtPrice = null;
        $niftySl = null;
        $niftyTp = null;

        if ($protectionBasis === 'STRIKE' || $protectionBasis === 'BOTH') {
            // For Option Selling (SELL): premium rise is loss -> optEntry + slPts, decay is profit -> optEntry - tpPts
            // For Option Buying (BUY): premium drop is loss -> optEntry - slPts, rise is profit -> optEntry + tpPts
            $posSlPrice = ($orderAction === 'SELL')
                ? round($optEntry + $slPts, 2)
                : max(0.05, round($optEntry - $slPts, 2));

            $posTgtPrice = ($orderAction === 'SELL')
                ? max(0.05, round($optEntry - $tpPts, 2))
                : round($optEntry + $tpPts, 2);
        }

        if ($protectionBasis === 'NIFTY' || $protectionBasis === 'BOTH') {
            $niftySl = $isBull ? round($spotPrice - $slPts, 2) : round($spotPrice + $slPts, 2);
            $niftyTp = $isBull ? round($spotPrice + $tpPts, 2) : round($spotPrice - $tpPts, 2);
        }

        $payload = [
            'category' => 'ORDER_FLOW_DEPTH',
            'signal' => $marketSignal,
            'action' => $orderAction,
            'trade_type' => $orderAction,
            'symbol' => $log->symbol,
            'instrument' => $instrument,
            'option_type' => $instrument,
            'strike' => $strike,
            'strike_name' => $strikeName,
            'trading_symbol' => $strikeName,
            'price' => $spotPrice,
            'opt_price' => $optEntry,
            'protection_basis' => $protectionBasis,
            'sl_pts' => $slPts,
            'tp_pts' => $tpPts,
            'strike_sl' => $posSlPrice,
            'strike_tp' => $posTgtPrice,
            'sl' => ($protectionBasis === 'STRIKE') ? $slPts : $niftySl,
            'tp' => ($protectionBasis === 'STRIKE') ? $tpPts : $niftyTp,
            'nifty_sl' => $niftySl,
            'nifty_tp' => $niftyTp,
            'lots' => $lots,
            'mode' => $mode,
            'product' => 'MARGIN',
        ];

        if ($request->filled('mtm_target') && (float) $request->input('mtm_target') > 0) {
            $payload['mtm_target'] = (float) $request->input('mtm_target');
        }
        if ($request->filled('mtm_loss') && (float) $request->input('mtm_loss') > 0) {
            $payload['mtm_loss'] = (float) $request->input('mtm_loss');
        } elseif ($request->boolean('auto_trailing_loss') && ! empty($payload['mtm_target'])) {
            // If auto-trailing is active and loss wasn't specified, anchor initial loss limit to target value
            $payload['mtm_loss'] = (float) $payload['mtm_target'];
        }
        if ($request->boolean('auto_trailing_loss')) {
            $payload['auto_trailing_loss'] = true;
            $payload['trail_step'] = (float) $request->input('trail_step', 1000);
        }

        if (! empty($token)) {
            $payload['secret'] = $token;
        }

        try {
            $headers = [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ];

            if (! empty($token)) {
                $headers['X-Webhook-Token'] = $token;
                $headers['X-API-KEY'] = $token;
                $headers['Authorization'] = 'Bearer '.$token;
            }

            $response = Http::timeout(10)->withHeaders($headers)->post($url, $payload);
            $latencyMs = round((microtime(true) - $startTime) * 1000, 2);
            $statusCode = $response->status();
            $body = $response->json() ?: ['raw' => $response->body()];
            $isSuccess = $response->successful();

            // Record in zero_click_alert_logs for cross-monitor audit compliance
            if (Schema::hasTable('zero_click_alert_logs')) {
                try {
                    ZeroClickAlertLog::create([
                        'triggered_at' => Carbon::now('Asia/Kolkata'),
                        'trade_date' => $log->trade_date,
                        'candle_time' => Carbon::now('Asia/Kolkata')->format('H:i'),
                        'signal' => $marketSignal,
                        'action' => $orderAction,
                        'symbol' => $log->symbol,
                        'instrument' => $instrument,
                        'strike' => $strike,
                        'spot_price' => $log->spot_price,
                        'sl_price' => $log->stop_loss,
                        'tp_price' => $log->target_price,
                        'sl_offset_pts' => (int) abs($log->spot_price - $log->stop_loss),
                        'tp_offset_pts' => (int) abs($log->target_price - $log->spot_price),
                        'lots' => $lots,
                        'mode' => $mode,
                        'product' => 'MARGIN',
                        'category' => 'ORDER_FLOW_DEPTH',
                        'breadth_pct' => $log->confluence_score,
                        'breadth_weight_pct' => $log->confluence_score,
                        'breadth_count' => 0,
                        'net_points' => $log->micro_drift,
                        'top_contributor' => $log->trigger_reason,
                        'payload' => $payload,
                        'status' => $isSuccess ? 'SENT' : 'FAILED',
                        'endpoint_url' => $url,
                        'api_status_code' => $statusCode,
                        'api_response' => $body,
                        'latency_ms' => $latencyMs,
                        'dispatched_at' => Carbon::now('Asia/Kolkata'),
                    ]);
                } catch (\Throwable $e) {
                }
            }

            return [
                'success' => $isSuccess,
                'status_code' => $statusCode,
                'latency_ms' => $latencyMs,
                'response' => $body,
                'payload' => $payload,
            ];
        } catch (\Throwable $e) {
            $latencyMs = round((microtime(true) - $startTime) * 1000, 2);

            return [
                'success' => false,
                'status_code' => 500,
                'latency_ms' => $latencyMs,
                'error' => $e->getMessage(),
                'payload' => $payload,
            ];
        }
    }

    /**
     * Manually trigger and dispatch an existing Journal Setup to 0Click Webhook
     */
    public function dispatchLogToWebhook(int $id, Request $request): JsonResponse
    {
        $log = OrderFlowSignalLog::find($id);
        if (! $log) {
            return response()->json([
                'success' => false,
                'message' => 'Journal entry not found with ID #'.$id,
            ], 404);
        }

        $webhookResult = $this->dispatchZeroClickWebhook($log, $request);

        $statusMsg = $webhookResult['success']
            ? '0Click: SENT ('.($webhookResult['status_code'] ?? 200).')'
            : '0Click: FAILED ('.($webhookResult['status_code'] ?? 500).')';

        // Parse existing notes and update with webhook status and timestamp
        $notes = [];
        if (! empty($log->notes)) {
            $decoded = json_decode($log->notes, true);
            $notes = is_array($decoded) ? $decoded : ['notes' => $log->notes];
        }

        $notes['webhook'] = $statusMsg;
        $notes['dispatched_at'] = Carbon::now('Asia/Kolkata')->toDateTimeString();
        $notes['dispatched_manually'] = true;

        if ($request->filled('trade_style')) {
            $notes['trade_style'] = $request->input('trade_style');
        }

        $log->update(['notes' => json_encode($notes)]);

        return response()->json([
            'success' => $webhookResult['success'],
            'status_code' => $webhookResult['status_code'] ?? ($webhookResult['success'] ? 200 : 500),
            'message' => $statusMsg,
            'webhook_result' => $webhookResult,
            'data' => $log->fresh(),
        ]);
    }

    /**
     * Test / Preview 0Click Webhook Dispatch from Settings Modal
     */
    public function testWebhook(Request $request): JsonResponse
    {
        $url = $request->input('webhook_url', 'https://0click.in/api/webhook/tradingview');
        $token = $request->input('webhook_token') ?: env('ZEROCLICK_WEBHOOK_TOKEN');
        $signal = strtoupper($request->input('signal', 'BUY'));
        $mode = strtoupper($request->input('mode', 'SIMULATION'));
        $lots = max(1, (int) $request->input('lots', 1));
        $tradeStyle = $request->input('trade_style', 'OPTION_SELLING');
        $price = (float) $request->input('price', 23300.0);
        $optPrice = (float) $request->input('opt_price', 135.0);
        $protectionBasis = strtoupper(trim((string) $request->input('protection_basis', 'STRIKE')));
        if (! in_array($protectionBasis, ['STRIKE', 'NIFTY', 'BOTH', 'INDEX'], true)) {
            $protectionBasis = 'STRIKE';
        }
        if ($protectionBasis === 'INDEX') {
            $protectionBasis = 'NIFTY';
        }

        $slPts = max(1, (float) $request->input('sl_pts', 20));
        $tpPts = max(1, (float) $request->input('tp_pts', 20));

        $isBull = ($signal === 'BUY');
        if ($tradeStyle === 'OPTION_BUYING') {
            $instrument = $isBull ? 'CE' : 'PE';
            $orderAction = 'BUY';
        } else {
            $instrument = $isBull ? 'PE' : 'CE';
            $orderAction = 'SELL';
        }

        $strike = ((int) floor($price / 100.0) + ($isBull ? 1 : -1)) * 100;
        $strikeName = "NIFTY {$strike} {$instrument}";

        $posSlPrice = null;
        $posTgtPrice = null;
        $niftySl = null;
        $niftyTp = null;

        if ($protectionBasis === 'STRIKE' || $protectionBasis === 'BOTH') {
            $posSlPrice = ($orderAction === 'SELL')
                ? round($optPrice + $slPts, 2)
                : max(0.05, round($optPrice - $slPts, 2));

            $posTgtPrice = ($orderAction === 'SELL')
                ? max(0.05, round($optPrice - $tpPts, 2))
                : round($optPrice + $tpPts, 2);
        }

        if ($protectionBasis === 'NIFTY' || $protectionBasis === 'BOTH') {
            $niftySl = $isBull ? round($price - $slPts, 2) : round($price + $slPts, 2);
            $niftyTp = $isBull ? round($price + $tpPts, 2) : round($price - $tpPts, 2);
        }

        $payload = [
            'category' => 'ORDER_FLOW_TEST',
            'signal' => $signal,
            'action' => $orderAction,
            'trade_type' => $orderAction,
            'symbol' => 'NIFTY',
            'instrument' => $instrument,
            'option_type' => $instrument,
            'strike' => $strike,
            'strike_name' => $strikeName,
            'trading_symbol' => $strikeName,
            'price' => $price,
            'opt_price' => $optPrice,
            'protection_basis' => $protectionBasis,
            'sl_pts' => $slPts,
            'tp_pts' => $tpPts,
            'strike_sl' => $posSlPrice,
            'strike_tp' => $posTgtPrice,
            'sl' => ($protectionBasis === 'STRIKE') ? $slPts : $niftySl,
            'tp' => ($protectionBasis === 'STRIKE') ? $tpPts : $niftyTp,
            'nifty_sl' => $niftySl,
            'nifty_tp' => $niftyTp,
            'lots' => $lots,
            'mode' => $mode,
            'product' => 'MARGIN',
        ];

        if ($request->filled('mtm_target') && (float) $request->input('mtm_target') > 0) {
            $payload['mtm_target'] = (float) $request->input('mtm_target');
        }
        if ($request->filled('mtm_loss') && (float) $request->input('mtm_loss') > 0) {
            $payload['mtm_loss'] = (float) $request->input('mtm_loss');
        } elseif ($request->boolean('auto_trailing_loss') && ! empty($payload['mtm_target'])) {
            // If auto-trailing is active and loss wasn't specified, anchor initial loss limit to target value
            $payload['mtm_loss'] = (float) $payload['mtm_target'];
        }
        if ($request->boolean('auto_trailing_loss')) {
            $payload['auto_trailing_loss'] = true;
            $payload['trail_step'] = (float) $request->input('trail_step', 1000);
        }

        if (! empty($token)) {
            $payload['secret'] = $token;
        }

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        if (! empty($token)) {
            $headers['X-Webhook-Token'] = $token;
            $headers['X-API-KEY'] = $token;
            $headers['Authorization'] = 'Bearer '.$token;
        }

        $startTime = microtime(true);
        try {
            $response = Http::timeout(10)->withHeaders($headers)->post($url, $payload);
            $latencyMs = round((microtime(true) - $startTime) * 1000, 2);

            return response()->json([
                'success' => $response->successful(),
                'status_code' => $response->status(),
                'latency_ms' => $latencyMs,
                'response' => $response->json() ?: ['raw' => $response->body()],
                'payload' => $payload,
            ]);
        } catch (\Throwable $e) {
            $latencyMs = round((microtime(true) - $startTime) * 1000, 2);

            return response()->json([
                'success' => false,
                'status_code' => 500,
                'latency_ms' => $latencyMs,
                'error' => $e->getMessage(),
                'payload' => $payload,
            ]);
        }
    }

    /**
     * Update an active trade call's outcome (e.g. Target Hit, Stopped Out, Max MFE/MAE).
     */
    public function updateSignalOutcome(Request $request): JsonResponse
    {
        $id = $request->input('id');
        $log = OrderFlowSignalLog::find($id);

        if (! $log) {
            return response()->json(['success' => false, 'error' => 'Log not found'], 404);
        }

        $status = $request->input('status', $log->status);
        $pnl = (float) $request->input('pnl_points', $log->pnl_points);
        $mfe = (float) $request->input('max_favorable_pts', $log->max_favorable_pts);
        $mae = (float) $request->input('max_adverse_pts', $log->max_adverse_pts);

        $log->update([
            'status' => $status,
            'exit_time' => $status !== 'ACTIVE' ? ($log->exit_time ?? Carbon::now()->format('H:i:s')) : null,
            'exit_price' => $request->filled('exit_price') ? (float) $request->input('exit_price') : $log->exit_price,
            'pnl_points' => $pnl,
            'max_favorable_pts' => max($log->max_favorable_pts, $mfe),
            'max_adverse_pts' => min($log->max_adverse_pts, $mae),
            'notes' => $request->input('notes', $log->notes),
        ]);

        return response()->json(['success' => true, 'data' => $log]);
    }

    /**
     * Fetch all logged signals for today and summary scorecard.
     */
    public function getSignalLogs(Request $request): JsonResponse
    {
        $date = $request->input('date', Carbon::today()->toDateString());
        $mode = $request->input('mode');

        $query = OrderFlowSignalLog::where('trade_date', $date)
            ->orderByDesc('id');

        if ($mode) {
            $query->where('mode', $mode);
        }

        $logs = $query->limit(50)->get();

        $total = $logs->count();
        $targetHit = $logs->where('status', 'TARGET_HIT')->count();
        $stoppedOut = $logs->where('status', 'STOPPED_OUT')->count();
        $active = $logs->where('status', 'ACTIVE')->count();
        $netPnl = (float) $logs->sum('pnl_points');
        $decided = $targetHit + $stoppedOut;
        $winRate = $decided > 0 ? round(($targetHit / $decided) * 100) : 0;

        return response()->json([
            'success' => true,
            'date' => $date,
            'summary' => [
                'total_signals' => $total,
                'target_hit' => $targetHit,
                'stopped_out' => $stoppedOut,
                'active' => $active,
                'win_rate' => $winRate,
                'net_pnl_pts' => round($netPnl, 2),
            ],
            'logs' => $logs,
        ]);
    }

    /**
     * Store an Order Flow Alert of the day (Consecutive Stacks, Liquidity Blocks, Confluence Setups).
     */
    public function logAlert(Request $request): JsonResponse
    {
        $today = Carbon::today('Asia/Kolkata')->toDateString();
        $alertType = (string) $request->input('alert_type', 'STACK_BUY');
        $side = strtoupper((string) $request->input('side', 'BUY'));
        $price = (float) $request->input('price', 0);
        $symbol = (string) $request->input('symbol', 'NIFTY');

        // Deduplication: prevent duplicate alert insertion within 30 seconds for same type & side & price vicinity
        $recent = OrderFlowAlertLog::where('trade_date', $today)
            ->where('symbol', $symbol)
            ->where('alert_type', $alertType)
            ->where('side', $side)
            ->where('created_at', '>=', Carbon::now()->subSeconds(30))
            ->whereBetween('price', [max(0, $price - 1.5), $price + 1.5])
            ->first();

        if ($recent) {
            return response()->json([
                'success' => true,
                'message' => 'Alert already persisted recently',
                'data' => $recent,
            ]);
        }

        $alert = OrderFlowAlertLog::create([
            'mode' => $request->input('mode', 'live'),
            'trade_date' => $today,
            'alert_time' => Carbon::now('Asia/Kolkata')->format('H:i:s'),
            'symbol' => $symbol,
            'instrument' => $request->input('instrument'),
            'alert_type' => $alertType,
            'side' => $side,
            'price' => $price,
            'quantity' => $request->filled('quantity') ? (int) $request->input('quantity') : null,
            'level' => $request->filled('level') ? (int) $request->input('level') : null,
            'confluence_score' => $request->filled('confluence_score') ? (int) $request->input('confluence_score') : null,
            'title' => (string) $request->input('title', 'Order Flow Alert'),
            'details' => $request->input('details'),
            'guidance' => $request->input('guidance'),
            'sound' => $request->input('sound'),
            'meta' => $request->input('meta'),
        ]);

        // Mirror high-signal predictive & volume-surge alerts straight into centralized unified_alert_logs
        // (works immediately even if the Order Flow browser tab hasn't been hard-refreshed).
        if (str_starts_with(strtoupper($alertType), 'PRED_') || in_array(strtoupper($alertType), ['5M_VOLUME_SURGE', 'WHALE_RADAR'], true)) {
            try {
                $minStr = substr($alert->alert_time, 0, 5);
                $shortType = preg_replace('/^PRED_/', '', strtoupper($alertType));
                \App\Models\UnifiedAlertLog::record([
                    'alert_key'  => "OF_PRED|{$symbol}|{$today}|{$minStr}|{$shortType}",
                    'source'     => 'ORDER_FLOW_PRED',
                    'alert_type' => strtoupper($alertType),
                    'symbol'     => $symbol,
                    'trade_date' => $today,
                    'timeframe'  => strtoupper($alertType) === '5M_VOLUME_SURGE' ? '5m' : '1m',
                    'direction'  => $side,
                    'badge'      => $shortType,
                    'title'      => $alert->title,
                    'detail'     => $alert->details,
                    'price'      => $alert->price,
                    'bar_time'   => $minStr,
                    'payload'    => [
                        'id' => $alert->id,
                        'alert_type' => $alert->alert_type,
                        'side' => $alert->side,
                        'quantity' => $alert->quantity,
                        'guidance' => $alert->guidance,
                    ],
                ]);
            } catch (\Throwable $e) {
                // Never block Order Flow alert persistence
            }
        }

        return response()->json([
            'success' => true,
            'data' => $alert,
        ]);
    }

    /**
     * Fetch all logged alerts for today or specific date.
     */
    public function getAlertLogs(Request $request): JsonResponse
    {
        $date = $request->input('date', Carbon::today('Asia/Kolkata')->toDateString());
        $mode = $request->input('mode');
        $symbol = $request->input('symbol', 'NIFTY');

        $query = OrderFlowAlertLog::where('trade_date', $date)
            ->where('symbol', $symbol)
            ->orderByDesc('id');

        if ($mode && $mode !== 'all') {
            $query->where('mode', $mode);
        }

        $alerts = $query->limit(300)->get();

        $total = $alerts->count();
        $buyCount = $alerts->where('side', 'BUY')->count();
        $sellCount = $alerts->where('side', 'SELL')->count();
        $stacksCount = $alerts->filter(fn ($a) => str_contains($a->alert_type, 'STACK'))->count();
        $blocksCount = $alerts->filter(fn ($a) => str_contains($a->alert_type, 'BLOCK'))->count();

        return response()->json([
            'success' => true,
            'date' => $date,
            'summary' => [
                'total_alerts' => $total,
                'buy_count' => $buyCount,
                'sell_count' => $sellCount,
                'stacks_count' => $stacksCount,
                'blocks_count' => $blocksCount,
            ],
            'alerts' => $alerts,
        ]);
    }

    /**
     * Persist batch of Highest Traded Volume Prints (both ASK and BID) to the database.
     */
    public function saveTradedVolume(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'trade_date' => 'required|date',
            'symbol' => 'nullable|string|max:50',
            'trades' => 'required|array',
            'trades.*.time' => 'required|string',
            'trades.*.price' => 'required|numeric',
            'trades.*.qty' => 'required|integer|min:1',
            'trades.*.side' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $tradeDate = Carbon::parse($request->input('trade_date'))->toDateString();
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $trades = $request->input('trades', []);
        $instrument = $request->input('instrument');
        $source = $request->input('source', 'LIVE_TICK');

        $savedCount = 0;
        foreach ($trades as $t) {
            $rawSide = strtoupper(trim($t['side'] ?? 'ASK'));
            $side = in_array($rawSide, ['BID', 'SELL']) ? 'BID' : 'ASK';
            $price = round((float) $t['price'], 2);
            $qty = (int) $t['qty'];
            $time = trim((string) $t['time']);

            if ($qty < 500 || $price <= 0 || empty($time)) {
                continue;
            }

            // Format time as HH:mm:ss if HH:mm
            if (strlen($time) === 5) {
                $time .= ':00';
            }

            OrderFlowTradedVolume::updateOrInsert(
                [
                    'trade_date' => $tradeDate,
                    'symbol' => $symbol,
                    'side' => $side,
                    'trade_time' => $time,
                    'price' => $price,
                ],
                [
                    'quantity' => DB::raw("GREATEST(COALESCE(quantity, 0), {$qty})"),
                    'instrument' => $instrument,
                    'source' => $source,
                    'updated_at' => now(),
                    'created_at' => DB::raw('COALESCE(created_at, NOW())'),
                ]
            );
            $savedCount++;
        }

        return response()->json([
            'success' => true,
            'saved_count' => $savedCount,
            'message' => "Successfully persisted {$savedCount} traded volume prints to database.",
        ]);
    }

    /**
     * Retrieve Top Traded Volume prints (both ASK and BID) for any given date & symbol.
     * Useful for backtesting and historical review.
     */
    public function getTopTradedVolume(Request $request): JsonResponse
    {
        $tradeDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();

        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $skipTime = $request->input('skip', '09:30'); // Skip opening minutes e.g. 09:30
        $limit = (int) $request->input('limit', 10);
        $minQty = (int) $request->input('min_qty', 500);

        $cutoff = strlen($skipTime) === 5 ? ($skipTime.':59') : $skipTime;

        $baseQuery = OrderFlowTradedVolume::forDate($tradeDate)
            ->forSymbol($symbol)
            ->where('quantity', '>=', $minQty);

        if ($skipTime && $skipTime !== 'none' && $skipTime !== '09:15') {
            $baseQuery->where('trade_time', '>', $cutoff);
        }

        $askQuery = (clone $baseQuery)->ask()->orderByDesc('quantity')->take($limit * 3)->get();
        $bidQuery = (clone $baseQuery)->bid()->orderByDesc('quantity')->take($limit * 3)->get();

        // Deduplicate by same minute + price to get unique institutional levels
        $dedup = function ($collection) use ($limit) {
            $seen = [];
            $result = [];
            foreach ($collection as $item) {
                $minKey = substr($item->trade_time, 0, 5).'_'.number_format($item->price, 2);
                if (! isset($seen[$minKey])) {
                    $seen[$minKey] = true;
                    $result[] = [
                        'time' => $item->trade_time,
                        'price' => (float) $item->price,
                        'qty' => (int) $item->quantity,
                        'side' => $item->side,
                    ];
                    if (count($result) >= $limit) {
                        break;
                    }
                }
            }

            return $result;
        };

        $topAsk = $dedup($askQuery);
        $topBid = $dedup($bidQuery);

        return response()->json([
            'success' => true,
            'date' => $tradeDate,
            'symbol' => $symbol,
            'skip_time' => $skipTime,
            'top_ask' => $topAsk,
            'top_bid' => $topBid,
            'peak_ask' => $topAsk[0] ?? null,
            'peak_bid' => $topBid[0] ?? null,
            'total_ask_volume' => array_sum(array_column($topAsk, 'qty')),
            'total_bid_volume' => array_sum(array_column($topBid, 'qty')),
        ]);
    }

    /**
     * Return 5-minute bucketed aggressive market order flow (Ask Buys vs Bid Sells),
     * Net Volume Delta, Dominance Ratio, and Institutional Event classifications.
     */
    public function get5mVolumeFlow(Request $request): JsonResponse
    {
        $tradeDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();

        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $minTradeQty = (int) $request->input('min_qty', 0);
        $alertThreshold = (int) $request->input('alert_threshold', 100000); // 100k contracts default

        // Ensure generous buffer for GROUP_CONCAT to safely extract candle Open & Close
        try {
            DB::statement("SET SESSION group_concat_max_len = 1000000");
        } catch (\Throwable $e) {}

        // Query grouped by 5-minute time bucket (300 seconds)
        $query = "
            SELECT 
                DATE_FORMAT(FROM_UNIXTIME(FLOOR(UNIX_TIMESTAMP(CONCAT(trade_date, ' ', trade_time)) / 300) * 300), '%H:%i') AS time_bucket,
                SUM(CASE WHEN side = 'ASK' THEN quantity ELSE 0 END) AS buy_qty,
                SUM(CASE WHEN side = 'BID' THEN quantity ELSE 0 END) AS sell_qty,
                COUNT(CASE WHEN side = 'ASK' THEN 1 END) AS buy_trades,
                COUNT(CASE WHEN side = 'BID' THEN 1 END) AS sell_trades,
                SUM(CASE WHEN side = 'ASK' THEN quantity ELSE -quantity END) AS net_delta,
                MIN(price) AS low_price,
                MAX(price) AS high_price,
                SUBSTRING_INDEX(GROUP_CONCAT(price ORDER BY trade_time ASC, id ASC SEPARATOR ','), ',', 1) AS open_price,
                SUBSTRING_INDEX(GROUP_CONCAT(price ORDER BY trade_time DESC, id DESC SEPARATOR ','), ',', 1) AS close_price
            FROM order_flow_traded_volumes
            WHERE trade_date = ? AND symbol = ?
        ";

        $params = [$tradeDate, $symbol];
        if ($minTradeQty > 0) {
            $query .= " AND quantity >= ?";
            $params[] = $minTradeQty;
        }

        $query .= " GROUP BY time_bucket ORDER BY time_bucket ASC";

        $rawBuckets = DB::select($query, $params);

        $buckets = [];
        $totalBuy = 0;
        $totalSell = 0;
        $totalBuyTrades = 0;
        $totalSellTrades = 0;
        $runningCvd = 0;
        $peakBucket = null;
        $maxBucketVol = 0;
        $activeBullAbs = null;
        $activeBearAbs = null;
        $bucketIdx = 0;

        foreach ($rawBuckets as $row) {
            $buy = (int) $row->buy_qty;
            $sell = (int) $row->sell_qty;
            $bTrd = (int) $row->buy_trades;
            $sTrd = (int) $row->sell_trades;
            $tot = $buy + $sell;
            $delta = (int) $row->net_delta;
            $runningCvd += $delta;
            $totalBuy += $buy;
            $totalSell += $sell;
            $totalBuyTrades += $bTrd;
            $totalSellTrades += $sTrd;

            if ($tot > $maxBucketVol) {
                $maxBucketVol = $tot;
                $peakBucket = $row->time_bucket;
            }

            // Ratio calculations
            $buyRatio = $sell > 0 ? round($buy / $sell, 2) : ($buy > 0 ? 99.0 : 1.0);
            $sellRatio = $buy > 0 ? round($sell / $buy, 2) : ($sell > 0 ? 99.0 : 1.0);

            // Institutional Event Classification
            $eventTag = '❄️ BALANCED CHOP';
            $badgeColor = 'text-slate-400 bg-slate-900 border-slate-700';
            $isAlert = false;
            $eventShort = 'CHOP';

            if ($buy >= 200000 && $buyRatio >= 3.0) {
                $eventTag = '⚡ MASSIVE BUY EXPLOSION (>3x DOM)';
                $badgeColor = 'text-emerald-300 bg-emerald-950 border-emerald-500/60 shadow-xs shadow-emerald-500/20';
                $isAlert = true;
                $eventShort = 'BUY_EXPLOSION';
            } elseif ($sell >= 200000 && $sellRatio >= 3.0) {
                $eventTag = '⚡ MASSIVE PANIC SELLOFF (>3x DOM)';
                $badgeColor = 'text-rose-300 bg-rose-950 border-rose-500/60 shadow-xs shadow-rose-500/20';
                $isAlert = true;
                $eventShort = 'SELL_PANIC';
            } elseif ($buy >= $alertThreshold && $buyRatio >= 2.0) {
                $eventTag = '🔥 HEAVY BUY WAVE (Initiating Sweep)';
                $badgeColor = 'text-emerald-400 bg-emerald-950/80 border-emerald-600/40';
                $isAlert = true;
                $eventShort = 'HEAVY_BUY';
            } elseif ($sell >= $alertThreshold && $sellRatio >= 2.0) {
                $eventTag = '⚡ HEAVY SELL WAVE (Aggressive Dump)';
                $badgeColor = 'text-rose-400 bg-rose-950/80 border-rose-600/40';
                $isAlert = true;
                $eventShort = 'HEAVY_SELL';
            } elseif ($delta >= 30000) {
                $eventTag = '🚀 BUY MOMENTUM EXPANSION';
                $badgeColor = 'text-teal-300 bg-teal-950/60 border-teal-600/40';
                $eventShort = 'BUY_MOMENTUM';
            } elseif ($delta <= -30000) {
                $eventTag = '📉 SELL MOMENTUM EXPANSION';
                $badgeColor = 'text-orange-300 bg-orange-950/60 border-orange-600/40';
                $eventShort = 'SELL_MOMENTUM';
            } elseif ($buy >= $alertThreshold && $sell >= $alertThreshold) {
                $eventTag = '⚔️ TWO-WAY LIQUIDITY BATTLE';
                $badgeColor = 'text-amber-300 bg-amber-950/60 border-amber-500/40';
                $eventShort = 'BATTLE';
            }

            $openPrice = (float) ($row->open_price ?? $row->low_price);
            $closePrice = (float) ($row->close_price ?? $row->high_price);
            $lowPrice = (float) $row->low_price;
            $highPrice = (float) $row->high_price;
            $priceChange = round($closePrice - $openPrice, 2);
            $priceRange = round($highPrice - $lowPrice, 2);

            // Wyckoff / Order Flow Effort vs Result (Divergence, Absorption & Failed Absorption)
            $dynamics = 'NORMAL';
            $dynamicsTag = '';
            $dynamicsColor = '';
            $absRefTime = null;
            $absRefLevel = null;

            // Expire stale absorption trackers after 6 bars (30 mins)
            if ($activeBullAbs && ($bucketIdx - $activeBullAbs['idx']) > 6) {
                $activeBullAbs = null;
            }
            if ($activeBearAbs && ($bucketIdx - $activeBearAbs['idx']) > 6) {
                $activeBearAbs = null;
            }

            // Check Failed Absorption first (broken absorption candle = trapped traders fuel continuation)
            if ($activeBullAbs && ($bucketIdx - $activeBullAbs['idx']) >= 1 && $closePrice < $activeBullAbs['low'] && ($delta <= -15000 || $sellRatio >= 1.5)) {
                $dynamics = 'FAILED_BULL_ABSORPTION';
                $dynamicsTag = '🔥 Failed Bull Abs (' . $activeBullAbs['time'] . ' Low Broken)';
                $dynamicsColor = 'text-rose-200 bg-rose-950/90 border-rose-500';
                $absRefTime = $activeBullAbs['time'];
                $absRefLevel = $activeBullAbs['low'];
                $activeBullAbs = null;
            } elseif ($activeBearAbs && ($bucketIdx - $activeBearAbs['idx']) >= 1 && $closePrice > $activeBearAbs['high'] && ($delta >= 15000 || $buyRatio >= 1.5)) {
                $dynamics = 'FAILED_BEAR_ABSORPTION';
                $dynamicsTag = '🔥 Failed Bear Abs (' . $activeBearAbs['time'] . ' High Broken)';
                $dynamicsColor = 'text-emerald-200 bg-emerald-950/90 border-emerald-500';
                $absRefTime = $activeBearAbs['time'];
                $absRefLevel = $activeBearAbs['high'];
                $activeBearAbs = null;
            } elseif ($tot >= 25000) {
                $lowerWick = max(0, min($openPrice, $closePrice) - $lowPrice);
                $upperWick = max(0, $highPrice - max($openPrice, $closePrice));
                $closePos = $priceRange > 0 ? (($closePrice - $lowPrice) / $priceRange) : 0.5;
                $isBullWickAbs = ($priceRange >= 8.0 && ($lowerWick / $priceRange) >= 0.45 && $closePos >= 0.45);
                $isBearWickAbs = ($priceRange >= 8.0 && ($upperWick / $priceRange) >= 0.45 && $closePos <= 0.55);

                if ($delta <= -15000 && ($priceChange >= 1.0 || $isBullWickAbs)) {
                    // Heavy aggressive sell volume absorbed: either closed up OR rejected into >=45% bottom wick
                    $dynamics = 'BULL_ABSORPTION';
                    $dynamicsTag = $isBullWickAbs && $priceChange < 1.0
                        ? '🛡️ Bull Wick Absorption (Bottom Wick)'
                        : '🛡️ Bull Absorption (Passive Bids)';
                    $dynamicsColor = 'text-emerald-300 bg-emerald-950/80 border-emerald-500/50';
                    $activeBullAbs = ['time' => $row->time_bucket, 'low' => $lowPrice, 'idx' => $bucketIdx];
                } elseif ($delta >= 15000 && ($priceChange <= -1.0 || $isBearWickAbs)) {
                    // Heavy aggressive buy volume absorbed: either closed down OR rejected into >=45% upper wick
                    $dynamics = 'BEAR_ABSORPTION';
                    $dynamicsTag = $isBearWickAbs && $priceChange > -1.0
                        ? '🧱 Bear Wick Absorption (Upper Wick)'
                        : '🧱 Bear Absorption (Passive Asks)';
                    $dynamicsColor = 'text-rose-300 bg-rose-950/80 border-rose-500/50';
                    $activeBearAbs = ['time' => $row->time_bucket, 'high' => $highPrice, 'idx' => $bucketIdx];
                } elseif ($tot >= $alertThreshold && abs($priceChange) <= 6.0 && $priceRange <= 18.0) {
                    // Huge volume compressed into tiny range: Pressure coiling + directional breakout bias
                    $dynamics = 'VOL_COMPRESSION';
                    if ($buy > $sell && $buyRatio >= 1.5) {
                        $dynamicsTag = '⚡ Volume Coiling · ↑ Upward Breakout (' . number_format($buyRatio, 1) . 'x BUY)';
                    } elseif ($sell > $buy && $sellRatio >= 1.5) {
                        $dynamicsTag = '⚡ Volume Coiling · ↓ Downward Breakout (' . number_format($sellRatio, 1) . 'x SELL)';
                    } else {
                        $dynamicsTag = '⚡ Volume Coiling · ↔ Two-Way Squeeze (Watch Break)';
                    }
                    $dynamicsColor = 'text-purple-300 bg-purple-950/80 border-purple-500/50';
                } elseif ($delta >= 35000 && $priceChange >= 8.0) {
                    $dynamics = 'BULL_EXPANSION';
                    $dynamicsTag = '🚀 Bull Trend Expansion';
                    $dynamicsColor = 'text-teal-300 bg-teal-950/80 border-teal-500/50';
                } elseif ($delta <= -35000 && $priceChange <= -8.0) {
                    $dynamics = 'BEAR_EXPANSION';
                    $dynamicsTag = '💥 Bear Trend Expansion';
                    $dynamicsColor = 'text-orange-300 bg-orange-950/80 border-orange-500/50';
                }
            }
            $bucketIdx++;

            $domRatio = ($buy >= $sell) ? $buyRatio : $sellRatio;
            $domSide = ($buy >= $sell) ? 'BUY' : 'SELL';
            $totTrades = (int) $row->buy_trades + (int) $row->sell_trades;
            $avgClipQty = $totTrades > 0 ? (int) round($tot / $totTrades) : 0;
            $isStealthSlicing = ($totTrades >= 80 && $avgClipQty > 0 && $avgClipQty <= 130 && $domRatio >= 2.0);

            $buckets[] = [
                'time' => $row->time_bucket,
                'buy_qty' => $buy,
                'sell_qty' => $sell,
                'total_qty' => $tot,
                'net_delta' => $delta,
                'cvd' => $runningCvd,
                'buy_trades' => (int) $row->buy_trades,
                'sell_trades' => (int) $row->sell_trades,
                'buy_ratio' => $buyRatio,
                'sell_ratio' => $sellRatio,
                'dominance_ratio' => $domRatio,
                'dominant_side' => $domSide,
                'is_stealth_slicing' => $isStealthSlicing,
                'avg_clip_qty' => $avgClipQty,
                'event' => $eventTag,
                'event_short' => $eventShort,
                'badge_color' => $badgeColor,
                'is_alert' => $isAlert || ($tot >= $alertThreshold),
                'open_price' => $openPrice,
                'close_price' => $closePrice,
                'low_price' => $lowPrice,
                'high_price' => $highPrice,
                'price_change' => $priceChange,
                'price_range' => $priceRange,
                'dynamics' => $dynamics,
                'dynamics_tag' => $dynamicsTag,
                'dynamics_color' => $dynamicsColor,
                'absorption_ref_time' => $absRefTime,
                'absorption_ref_level' => $absRefLevel,
            ];
        }

        // Persist Stealth Slicing to order_flow_liquidity_alerts & attach Iceberg/Spoof/Stealth counts per bucket
        if (Schema::hasTable('order_flow_liquidity_alerts') && !empty($buckets)) {
            $liqSymbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
            if (!in_array($liqSymbol, ['NIFTY', 'BANKNIFTY'], true)) {
                $liqSymbol = 'NIFTY';
            }
            $existingAlerts = DB::table('order_flow_liquidity_alerts')
                ->where('trade_date', $tradeDate)
                ->where('symbol', $liqSymbol)
                ->get(['bucket_time', 'alert_type', 'side']);

            $alertMap = [];
            $existingSlicingBuckets = [];
            foreach ($existingAlerts as $al) {
                $bt = (string) $al->bucket_time;
                $at = strtoupper((string) $al->alert_type);
                $sd = strtoupper((string) $al->side);
                if (!isset($alertMap[$bt])) {
                    $alertMap[$bt] = ['iceberg_buy' => 0, 'iceberg_sell' => 0, 'spoof_count' => 0, 'slicing_count' => 0];
                }
                if ($at === 'ICEBERG') {
                    if ($sd === 'ASK' || $sd === 'BUY') $alertMap[$bt]['iceberg_buy']++;
                    else $alertMap[$bt]['iceberg_sell']++;
                } elseif ($at === 'SPOOF') {
                    $alertMap[$bt]['spoof_count']++;
                } elseif ($at === 'SLICING' || $at === 'STEALTH') {
                    $alertMap[$bt]['slicing_count']++;
                    $existingSlicingBuckets[$bt] = true;
                }
            }

            $nowTs = Carbon::now('Asia/Kolkata');
            foreach ($buckets as &$bItem) {
                $bt = $bItem['time'];
                if ($bItem['is_stealth_slicing'] && empty($existingSlicingBuckets[$bt])) {
                    $totTrd = $bItem['buy_trades'] + $bItem['sell_trades'];
                    $detail = "{$bt} Candle · {$totTrd} trades @ {$bItem['avg_clip_qty']} avg qty · " . number_format($bItem['dominance_ratio'], 2) . "x {$bItem['dominant_side']}";
                    try {
                        DB::table('order_flow_liquidity_alerts')->insert([
                            'trade_date'  => $tradeDate,
                            'symbol'      => $liqSymbol,
                            'bucket_time' => $bt,
                            'alert_time'  => $bt . ':00',
                            'alert_type'  => 'SLICING',
                            'side'        => $bItem['dominant_side'],
                            'price'       => $bItem['close_price'],
                            'title'       => '🥷 STEALTH ALGO SLICING',
                            'detail'      => substr($detail, 0, 255),
                            'created_at'  => $nowTs,
                            'updated_at'  => $nowTs,
                        ]);
                        $existingSlicingBuckets[$bt] = true;
                        if (!isset($alertMap[$bt])) {
                            $alertMap[$bt] = ['iceberg_buy' => 0, 'iceberg_sell' => 0, 'spoof_count' => 0, 'slicing_count' => 0];
                        }
                        $alertMap[$bt]['slicing_count']++;
                    } catch (\Throwable $e) {}
                }
                $bAlerts = $alertMap[$bt] ?? ['iceberg_buy' => 0, 'iceberg_sell' => 0, 'spoof_count' => 0, 'slicing_count' => 0];
                $bItem['iceberg_buy'] = $bAlerts['iceberg_buy'];
                $bItem['iceberg_sell'] = $bAlerts['iceberg_sell'];
                $bItem['spoof_count'] = $bAlerts['spoof_count'];
                $bItem['slicing_count'] = $bAlerts['slicing_count'];
            }
            unset($bItem);
        }

        // Merge persisted intra-bar history from hot/cold 5m candle tables
        $todayStr = Carbon::today('Asia/Kolkata')->toDateString();
        $candleTable = ($tradeDate < $todayStr) ? 'order_flow_5m_candles_history' : 'order_flow_5m_candles';
        if (Schema::hasTable($candleTable) && !empty($buckets)) {
            $savedHist = DB::table($candleTable)
                ->where('trade_date', $tradeDate)
                ->where('symbol', $symbol)
                ->whereNotNull('intra_bar_history_json')
                ->pluck('intra_bar_history_json', 'window_time');

            foreach ($buckets as &$bItem) {
                if (isset($savedHist[$bItem['time']])) {
                    $decoded = json_decode($savedHist[$bItem['time']], true);
                    if (is_array($decoded)) {
                        $bItem['intra_bar_history'] = $decoded;
                    }
                }
            }
            unset($bItem);
        }

        $sessionRatio = $totalSell > 0 ? round($totalBuy / $totalSell, 2) : 1.0;

        return response()->json([
            'success' => true,
            'date' => $tradeDate,
            'symbol' => $symbol,
            'alert_threshold' => $alertThreshold,
            'total_buy_qty' => $totalBuy,
            'total_sell_qty' => $totalSell,
            'total_buy_trades' => $totalBuyTrades,
            'total_sell_trades' => $totalSellTrades,
            'total_trades' => $totalBuyTrades + $totalSellTrades,
            'total_volume' => $totalBuy + $totalSell,
            'session_cvd' => $runningCvd,
            'session_ratio' => $sessionRatio,
            'peak_bucket' => $peakBucket,
            'max_bucket_vol' => $maxBucketVol,
            'buckets' => $buckets,
        ]);
    }

    /**
     * Upsert computed 5-min candles + session summary (Hot for today, *_history for past dates).
     */
    public function syncOrderFlowAnalytics(Request $request): JsonResponse
    {
        $tradeDate = $request->filled('trade_date')
            ? Carbon::parse($request->input('trade_date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();
        $symbol = strtoupper(substr((string) $request->input('symbol', 'NIFTY'), 0, 20));
        $today = Carbon::today('Asia/Kolkata')->toDateString();
        $isHist = $tradeDate < $today;

        $candleTable = $isHist ? 'order_flow_5m_candles_history' : 'order_flow_5m_candles';
        $summaryTable = $isHist ? 'order_flow_session_summaries_history' : 'order_flow_session_summaries';
        $now = now();

        $candles = $request->input('candles', []);
        if (is_array($candles) && !empty($candles) && Schema::hasTable($candleTable)) {
            $rows = [];
            foreach ($candles as $c) {
                if (empty($c['window_time'])) continue;
                $rows[] = [
                    'trade_date' => $tradeDate,
                    'symbol' => $symbol,
                    'window_time' => substr((string) $c['window_time'], 0, 5),
                    'buy_qty' => (int) ($c['buy_qty'] ?? 0),
                    'sell_qty' => (int) ($c['sell_qty'] ?? 0),
                    'total_qty' => (int) ($c['total_qty'] ?? 0),
                    'net_delta' => (int) ($c['net_delta'] ?? 0),
                    'cvd' => (int) ($c['cvd'] ?? 0),
                    'buy_trades' => (int) ($c['buy_trades'] ?? 0),
                    'sell_trades' => (int) ($c['sell_trades'] ?? 0),
                    'dominance_ratio' => round((float) ($c['dominance_ratio'] ?? 1.0), 2),
                    'dominant_side' => substr((string) ($c['dominant_side'] ?? 'BUY'), 0, 8),
                    'open_price' => round((float) ($c['open_price'] ?? 0), 2),
                    'high_price' => round((float) ($c['high_price'] ?? 0), 2),
                    'low_price' => round((float) ($c['low_price'] ?? 0), 2),
                    'close_price' => round((float) ($c['close_price'] ?? 0), 2),
                    'price_change' => round((float) ($c['price_change'] ?? 0), 2),
                    'price_range' => round((float) ($c['price_range'] ?? 0), 2),
                    'event_short' => substr((string) ($c['event_short'] ?? 'CHOP'), 0, 32),
                    'event_tag' => isset($c['event_tag']) ? substr((string) $c['event_tag'], 0, 80) : null,
                    'final_dynamics' => substr((string) ($c['final_dynamics'] ?? 'NORMAL'), 0, 32),
                    'is_alert' => !empty($c['is_alert']),
                    'is_stealth_slicing' => !empty($c['is_stealth_slicing']),
                    'vol_coil_count' => (int) ($c['vol_coil_count'] ?? 0),
                    'bear_abs_count' => (int) ($c['bear_abs_count'] ?? 0),
                    'bull_abs_count' => (int) ($c['bull_abs_count'] ?? 0),
                    'iceberg_count' => (int) ($c['iceberg_count'] ?? 0),
                    'spoof_count' => (int) ($c['spoof_count'] ?? 0),
                    'intra_bar_history_json' => isset($c['intra_bar_history']) ? json_encode($c['intra_bar_history']) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (!empty($rows)) {
                $updateCols = [
                    'buy_qty', 'sell_qty', 'total_qty', 'net_delta', 'cvd', 'buy_trades', 'sell_trades',
                    'dominance_ratio', 'dominant_side', 'open_price', 'high_price', 'low_price', 'close_price',
                    'price_change', 'price_range', 'event_short', 'event_tag', 'final_dynamics',
                    'is_alert', 'is_stealth_slicing', 'vol_coil_count', 'bear_abs_count', 'bull_abs_count',
                    'iceberg_count', 'spoof_count', 'intra_bar_history_json', 'updated_at',
                ];
                foreach (array_chunk($rows, 100) as $chunk) {
                    DB::table($candleTable)->upsert($chunk, ['trade_date', 'symbol', 'window_time'], $updateCols);
                }
            }
        }

        $summary = $request->input('session_summary');
        if (is_array($summary) && !empty($summary) && Schema::hasTable($summaryTable)) {
            $sumRow = [
                'trade_date' => $tradeDate,
                'symbol' => $symbol,
                'total_buy_qty' => (int) ($summary['total_buy_qty'] ?? 0),
                'total_sell_qty' => (int) ($summary['total_sell_qty'] ?? 0),
                'total_vol' => (int) ($summary['total_vol'] ?? 0),
                'total_buy_trades' => (int) ($summary['total_buy_trades'] ?? 0),
                'total_sell_trades' => (int) ($summary['total_sell_trades'] ?? 0),
                'total_trades' => (int) ($summary['total_trades'] ?? 0),
                'net_cvd' => (int) ($summary['net_cvd'] ?? 0),
                'session_ratio' => round((float) ($summary['session_ratio'] ?? 1.0), 2),
                'dominant_side' => substr((string) ($summary['dominant_side'] ?? 'BUY'), 0, 8),
                'bias_label' => substr((string) ($summary['bias_label'] ?? 'BALANCED'), 0, 24),
                'total_30_bid' => (int) ($summary['total_30_bid'] ?? 0),
                'total_30_ask' => (int) ($summary['total_30_ask'] ?? 0),
                'vpoc_price' => isset($summary['vpoc_price']) ? round((float) $summary['vpoc_price'], 2) : null,
                'vpoc_qty' => (int) ($summary['vpoc_qty'] ?? 0),
                'poc_price' => isset($summary['poc_price']) ? round((float) $summary['poc_price'], 2) : null,
                'poc_qty' => (int) ($summary['poc_qty'] ?? 0),
                'top5_buys_json' => isset($summary['top5_buys']) ? json_encode($summary['top5_buys']) : null,
                'top5_sells_json' => isset($summary['top5_sells']) ? json_encode($summary['top5_sells']) : null,
                'highest_traded_ask_json' => isset($summary['highest_traded_ask']) ? json_encode($summary['highest_traded_ask']) : null,
                'highest_traded_bid_json' => isset($summary['highest_traded_bid']) ? json_encode($summary['highest_traded_bid']) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            DB::table($summaryTable)->upsert($sumRow, ['trade_date', 'symbol'], [
                'total_buy_qty', 'total_sell_qty', 'total_vol', 'total_buy_trades', 'total_sell_trades',
                'total_trades', 'net_cvd', 'session_ratio', 'dominant_side', 'bias_label',
                'total_30_bid', 'total_30_ask', 'vpoc_price', 'vpoc_qty', 'poc_price', 'poc_qty',
                'top5_buys_json', 'top5_sells_json', 'highest_traded_ask_json', 'highest_traded_bid_json', 'updated_at',
            ]);
        }

        // Optional: update intra-bar history only (used for one-time localStorage historical backfill)
        $dynHistOnly = $request->input('dynamics_history_only');
        if (is_array($dynHistOnly) && !empty($dynHistOnly) && Schema::hasTable($candleTable)) {
            foreach ($dynHistOnly as $winTime => $entry) {
                if (!is_array($entry)) continue;
                $ev = $entry['events'] ?? [];
                DB::table($candleTable)
                    ->where('trade_date', $tradeDate)
                    ->where('symbol', $symbol)
                    ->where('window_time', substr((string) $winTime, 0, 5))
                    ->update([
                        'vol_coil_count' => (int) ($ev['VOL_COMPRESSION']['count'] ?? 0),
                        'bear_abs_count' => (int) ($ev['BEAR_ABSORPTION']['count'] ?? 0),
                        'bull_abs_count' => (int) ($ev['BULL_ABSORPTION']['count'] ?? 0),
                        'intra_bar_history_json' => json_encode($entry),
                        'updated_at' => $now,
                    ]);
            }
        }

        return response()->json(['success' => true, 'table_tier' => $isHist ? 'history' : 'live']);
    }

    /**
     * Read persisted analytics (routes automatically to live or *_history table by date).
     */
    public function getOrderFlowAnalytics(Request $request): JsonResponse
    {
        $tradeDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();
        $symbol = strtoupper(substr((string) $request->input('symbol', 'NIFTY'), 0, 20));
        $today = Carbon::today('Asia/Kolkata')->toDateString();
        $isHist = $tradeDate < $today;

        $candleTable = $isHist ? 'order_flow_5m_candles_history' : 'order_flow_5m_candles';
        $summaryTable = $isHist ? 'order_flow_session_summaries_history' : 'order_flow_session_summaries';

        $candles = Schema::hasTable($candleTable)
            ? DB::table($candleTable)->where('trade_date', $tradeDate)->where('symbol', $symbol)->orderBy('window_time')->get()
            : collect();

        $summary = Schema::hasTable($summaryTable)
            ? DB::table($summaryTable)->where('trade_date', $tradeDate)->where('symbol', $symbol)->first()
            : null;

        return response()->json([
            'success' => true,
            'date' => $tradeDate,
            'symbol' => $symbol,
            'table_tier' => $isHist ? 'history' : 'live',
            'summary' => $summary,
            'candles' => $candles,
        ]);
    }

    /**
     * Enterprise Cumulative Report Dashboard (HTML View or JSON).
     */
    public function dailyReport(Request $request)
    {
        $symbol = $request->input('symbol', 'NIFTY');

        // Resolve working date
        $workingDay = null;
        if (Schema::hasTable('nse_working_days')) {
            $workingDay = DB::table('nse_working_days')
                ->where('current', 1)
                ->first();

            if (! $workingDay) {
                $workingDay = DB::table('nse_working_days')
                    ->where('working_date', '<=', Carbon::today('Asia/Kolkata')->format('Y-m-d'))
                    ->orderBy('working_date', 'desc')
                    ->first();
            }
        }
        $defaultDate = $workingDay ? $workingDay->working_date : Carbon::today('Asia/Kolkata')->format('Y-m-d');
        $date = $request->input('date', $defaultDate);
        $mode = $request->input('mode');

        $report = $this->reportService->generateReport($date, $symbol, $mode);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'report' => $report,
            ]);
        }

        return view('order-flow-depth.report', [
            'report' => $report,
            'symbol' => $symbol,
            'workingDate' => $date,
        ]);
    }

    /**
     * JSON API Endpoint for Enterprise Cumulative Report.
     */
    public function getCumulativeReportApi(Request $request): JsonResponse
    {
        $symbol = $request->input('symbol', 'NIFTY');
        $date = $request->input('date', Carbon::today('Asia/Kolkata')->format('Y-m-d'));
        $mode = $request->input('mode');

        $report = $this->reportService->generateReport($date, $symbol, $mode);

        return response()->json([
            'success' => true,
            'report' => $report,
        ]);
    }

    /**
     * Helper to resolve contracts (Future, ATM CE, ATM PE, and adjacent strikes).
     */
    protected function resolveAvailableContracts(string $symbol, ?string $expiry, int $atmStrike, int $step): array
    {
        $contracts = [
            'future' => null,
            'atm_ce' => null,
            'atm_pe' => null,
            'strikes' => [],
        ];

        if (! Schema::hasTable('instruments')) {
            return $contracts;
        }

        // 1. Futures
        $futInstrument = DB::table('instruments')
            ->where('name', $symbol)
            ->where('instrument_type', 'FUT')
            ->orderBy('expiry')
            ->first();

        if ($futInstrument) {
            $contracts['future'] = [
                'instrument_key' => $futInstrument->instrument_key,
                'trading_symbol' => $futInstrument->trading_symbol,
                'lot_size' => $futInstrument->lot_size ?? 75,
                'type' => 'FUT',
                'strike' => 0,
            ];
        }

        // 2. Options Range around ATM (+/- 3 strikes)
        $targetStrikes = [];
        for ($i = -3; $i <= 3; $i++) {
            $targetStrikes[] = $atmStrike + ($i * $step);
        }

        $optionsQuery = DB::table('instruments')
            ->where('name', $symbol)
            ->whereIn('strike_price', $targetStrikes)
            ->whereIn('instrument_type', ['CE', 'PE']);

        if ($expiry) {
            $optionsQuery->where('expiry', $expiry);
        }

        $options = $optionsQuery->get();

        foreach ($options as $opt) {
            $strike = (int) $opt->strike_price;
            $type = strtoupper($opt->instrument_type);

            $item = [
                'instrument_key' => $opt->instrument_key,
                'trading_symbol' => $opt->trading_symbol,
                'lot_size' => $opt->lot_size ?? 75,
                'type' => $type,
                'strike' => $strike,
            ];

            if ($strike === $atmStrike) {
                if ($type === 'CE') {
                    $contracts['atm_ce'] = $item;
                }
                if ($type === 'PE') {
                    $contracts['atm_pe'] = $item;
                }
            }

            $contracts['strikes'][$strike][$type] = $item;
        }

        return $contracts;
    }

    /**
     * Compute multi-strategy signals (Quant Engine, Trending OI, Breadth, Breakouts).
     */
    protected function computeStrategyConfluenceSignals(
        string $symbol,
        string $date,
        ?string $expiry,
        int $atm,
        float $spot
    ): array {
        $cacheKey = "order_flow_signals_{$symbol}_{$date}_{$expiry}_{$atm}";

        return Cache::remember($cacheKey, 5, function () use ($symbol, $date, $expiry, $atm, $spot) {
            $signals = [
                'market_breadth' => [
                    'name' => 'NIFTY 50 Stocks Breadth',
                    'signal' => 'NEUTRAL',
                    'score' => 50,
                    'weight' => 25,
                    'details' => 'Heavyweights showing mixed divergence',
                    'advances' => 25,
                    'declines' => 25,
                    'green_weight' => 50.0,
                    'red_weight' => 50.0,
                    'green_count' => 25,
                    'red_count' => 25,
                    'green_count_pct' => 50.0,
                    'red_count_pct' => 50.0,
                    'nifty_move_pts' => 0.0,
                    'candle_time' => null,
                ],
                'options_flow' => [
                    'name' => 'NIFTY Options Flow Parity',
                    'signal' => 'NEUTRAL',
                    'score' => 50,
                    'weight' => 25,
                    'details' => 'Options Flow in equilibrium',
                    'bull_flow_pct' => 50.0,
                    'bear_flow_pct' => 50.0,
                    'net_points' => 0.0,
                    'candle_time' => null,
                ],
                'trending_oi' => [
                    'name' => 'Trending OI & Sentiment',
                    'signal' => 'NEUTRAL',
                    'score' => 50,
                    'weight' => 25,
                    'details' => 'Balanced Call and Put open interest',
                    'call_oi' => 0,
                    'put_oi' => 0,
                    'diff_oi' => 0,
                    'pcr' => 1.0,
                    'sentiment' => 0,
                    'candle_time' => null,
                ],
                'quant_engine' => [
                    'name' => 'Quant Statistical Prob Engine',
                    'signal' => 'NEUTRAL',
                    'score' => 50,
                    'weight' => 15,
                    'details' => 'Equilibrium state',
                    'pop_pct' => 50.0,
                    'expected_move' => 60.0,
                ],
                'oi_buildup' => [
                    'name' => 'OI Buildup & PCR',
                    'signal' => 'NEUTRAL',
                    'score' => 50,
                    'weight' => 10,
                    'details' => 'Balanced Call and Put open interest',
                    'pcr' => 1.0,
                    'net_flow' => 'Neutral',
                ],
                'price_action' => [
                    'name' => 'Price Action & Breakout Levels',
                    'signal' => 'NEUTRAL',
                    'score' => 50,
                    'weight' => 10,
                    'details' => 'Trading near pivot equilibrium',
                    'pivot' => $atm,
                    'r1' => $atm + 100,
                    's1' => $atm - 100,
                ],
                'depth_orderflow' => [
                    'name' => '30-Depth Live Microstructure',
                    'signal' => 'WAITING_STREAM',
                    'score' => 50,
                    'weight' => 15,
                    'details' => 'Awaiting live Upstox WebSocket feed updates',
                ],
                'unified_macro' => [
                    'has_call' => false,
                    'signal' => 'NEUTRAL',
                    'action' => null,
                    'candle_time' => null,
                    'strike' => $atm,
                    'instrument' => 'CE',
                    'spot_price' => $spot,
                    'sl_price' => null,
                    'tp_price' => null,
                    'breadth_weight' => 50.0,
                    'breadth_count' => 25,
                    'net_points' => 0.0,
                ],
                'anchor_trigger' => null,
            ];

            // ── 1. REAL PILLAR 1: NIFTY 50 STOCKS BREADTH (BOTTOM-UP CONSTITUENTS) ──
            $wBreadthLatest = null;
            $anchorTrigger = null;
            try {
                $wCtrl = app(NiftyWeightageMonitorController::class);
                $wRes = $wCtrl->getData(new Request(['date' => $date]));
                $wData = $wRes->getData(true);
                $wBreadth = $wData['breadth_by_time'] ?? [];

                // Scan all 5m candles today for Master Strategic Anchor (MUST be >= 80% in BOTH Weight AND Stocks)
                foreach ($wBreadth as $timeKey => $bInfo) {
                    $gw = (float) ($bInfo['green_weight'] ?? 0);
                    $rw = (float) ($bInfo['red_weight'] ?? 0);
                    $gcPct = (float) ($bInfo['green_count_pct'] ?? 0);
                    $rcPct = (float) ($bInfo['red_count_pct'] ?? 0);
                    $gc = (int) ($bInfo['green_count'] ?? 0);
                    $rc = (int) ($bInfo['red_count'] ?? 0);
                    $pts = (float) ($bInfo['nifty_move_pts'] ?? 0);

                    if ($gw >= 80.0 && $gcPct >= 80.0) {
                        $anchorTrigger = [
                            'direction' => 'BULLISH',
                            'signal' => 'BUY',
                            'candle_time' => $timeKey,
                            'weight' => $gw,
                            'count' => $gc,
                            'count_pct' => $gcPct,
                            'net_points' => $pts,
                        ];
                    } elseif ($rw >= 80.0 && $rcPct >= 80.0) {
                        $anchorTrigger = [
                            'direction' => 'BEARISH',
                            'signal' => 'SELL',
                            'candle_time' => $timeKey,
                            'weight' => $rw,
                            'count' => $rc,
                            'count_pct' => $rcPct,
                            'net_points' => $pts,
                        ];
                    }
                }

                if (! empty($wBreadth)) {
                    $lastTimeKey = array_key_last($wBreadth);
                    $wBreadthLatest = $wBreadth[$lastTimeKey];
                    $wBreadthLatest['time_key'] = $lastTimeKey;
                }
            } catch (\Throwable $e) {
            }

            if ($wBreadthLatest) {
                $gw = (float) ($wBreadthLatest['green_weight'] ?? 50);
                $rw = (float) ($wBreadthLatest['red_weight'] ?? 50);
                $gc = (int) ($wBreadthLatest['green_count'] ?? 25);
                $rc = (int) ($wBreadthLatest['red_count'] ?? 25);
                $gcPct = (float) ($wBreadthLatest['green_count_pct'] ?? 50);
                $rcPct = (float) ($wBreadthLatest['red_count_pct'] ?? 50);
                $pts = (float) ($wBreadthLatest['nifty_move_pts'] ?? 0);
                $cTime = $wBreadthLatest['time_key'] ?? 'live';

                // Condition 1: MUST reach >= 80% in BOTH Weight AND Stocks to be Bullish or Bearish!
                $breadthSignal = 'NEUTRAL';
                if ($gw >= 80.0 && $gcPct >= 80.0) {
                    $breadthSignal = 'BULLISH';
                } elseif ($rw >= 80.0 && $rcPct >= 80.0) {
                    $breadthSignal = 'BEARISH';
                }

                $signals['market_breadth'] = [
                    'name' => 'NIFTY 50 Stocks Breadth',
                    'signal' => $breadthSignal,
                    'score' => round($gw),
                    'weight' => 25,
                    'details' => "{$gw}% Green ({$gc} stocks) vs {$rw}% Red ({$rc} stocks) at {$cTime}",
                    'advances' => $gc,
                    'declines' => $rc,
                    'green_weight' => $gw,
                    'red_weight' => $rw,
                    'green_count' => $gc,
                    'red_count' => $rc,
                    'green_count_pct' => $gcPct,
                    'red_count_pct' => $rcPct,
                    'nifty_move_pts' => $pts,
                    'candle_time' => $cTime,
                ];
            }

            // ── 2. REAL PILLAR 2: NIFTY 50 OPTIONS FLOW PARITY ──
            $oBreadthLatest = null;
            try {
                $oCtrl = app(OptionsBreadthMonitorController::class);
                $oRes = $oCtrl->getData(new Request([
                    'symbol' => 'NIFTY',
                    'date' => $date,
                    'range' => 5,
                    'expiry' => $expiry,
                    'basket_mode' => 'dynamic',
                ]));
                $oData = $oRes->getData(true);
                $oBreadth = $oData['breadth_by_time'] ?? [];
                if (! empty($oBreadth)) {
                    $lastOTime = array_key_last($oBreadth);
                    $oBreadthLatest = $oBreadth[$lastOTime];
                    $oBreadthLatest['time_key'] = $lastOTime;
                }
            } catch (\Throwable $e) {
            }

            if ($oBreadthLatest) {
                $bullFlow = (float) ($oBreadthLatest['up_weight'] ?? 50);
                $bearFlow = (float) ($oBreadthLatest['down_weight'] ?? 50);
                $oPts = (float) ($oBreadthLatest['net_points'] ?? 0);
                $oTime = $oBreadthLatest['time_key'] ?? 'live';

                // Condition 2: MUST reach >= 70% in Bull Flow or Bear Flow!
                $optSignal = 'NEUTRAL';
                if ($bullFlow >= 70.0) {
                    $optSignal = 'BULLISH';
                } elseif ($bearFlow >= 70.0) {
                    $optSignal = 'BEARISH';
                }

                $signals['options_flow'] = [
                    'name' => 'NIFTY Options Flow Parity',
                    'signal' => $optSignal,
                    'score' => round($bullFlow),
                    'weight' => 25,
                    'bull_flow_pct' => $bullFlow,
                    'bear_flow_pct' => $bearFlow,
                    'net_points' => $oPts,
                    'candle_time' => $oTime,
                    'details' => "Options Flow: {$bullFlow}% Bull vs {$bearFlow}% Bear at {$oTime}",
                ];
            }

            // ── 3. REAL PILLAR 3: TRENDING OI & SENTIMENT (CE vs PE DIFFERENCE) ──
            try {
                $toiCtrl = app(TrendingOiController::class);
                $tRes = $toiCtrl->getData(new Request([
                    'mode' => 'live',
                    'expiry' => $expiry,
                    'date' => $date,
                    'underlying' => 'NSE_INDEX|Nifty 50',
                    'interval' => 5,
                    'lookback' => 'auto',
                    'skip_open' => 0,
                ]));
                $tData = $tRes->getData(true);
                $chart = $tData['chart'] ?? [];
                $labels = $chart['labels'] ?? [];
                $len = count($labels);
                if ($len > 0) {
                    $lastIdx = $len - 1;
                    $cOi = (float) ($chart['call_oi'][$lastIdx] ?? 0);
                    $pOi = (float) ($chart['put_oi'][$lastIdx] ?? 0);
                    $sent = (float) ($chart['sentiment'][$lastIdx] ?? 0);
                    $diff = $pOi - $cOi; // Positive = Put Writing (Bullish); Negative = Call Writing (Bearish)
                    $toiPcr = $cOi > 0 ? round($pOi / $cOi, 2) : 1.0;
                    $toiTime = $labels[$lastIdx];

                    // Condition 3: MUST match the flow! (PE > CE and PCR >= 1.05 for Bull; CE > PE and PCR <= 0.95 for Bear)
                    $toiSignal = 'NEUTRAL';
                    if ($pOi > $cOi && $toiPcr >= 1.05 && $diff > 0) {
                        $toiSignal = 'BULLISH';
                    } elseif ($cOi > $pOi && $toiPcr <= 0.95 && $diff < 0) {
                        $toiSignal = 'BEARISH';
                    }

                    $diffL = round(abs($diff) / 100000, 1);
                    $diffSign = $diff >= 0 ? "+{$diffL}L PE" : "-{$diffL}L CE";

                    $signals['trending_oi'] = [
                        'name' => 'Trending OI & Sentiment',
                        'signal' => $toiSignal,
                        'score' => $toiSignal === 'BULLISH' ? 75 : ($toiSignal === 'BEARISH' ? 25 : 50),
                        'weight' => 25,
                        'call_oi' => $cOi,
                        'put_oi' => $pOi,
                        'diff_oi' => $diff,
                        'pcr' => $toiPcr,
                        'sentiment' => $sent,
                        'candle_time' => $toiTime,
                        'details' => "PCR: {$toiPcr} | Diff: {$diffSign} | {$toiSignal}",
                    ];

                    $signals['oi_buildup']['pcr'] = $toiPcr;
                    $signals['oi_buildup']['signal'] = $toiSignal;
                    $signals['oi_buildup']['details'] = $signals['trending_oi']['details'];
                }
            } catch (\Throwable $e) {
            }

            // ── 3.5 INSTITUTIONAL QUANT LEVELS & PRICE ACTION CONFLUENCE ──
            try {
                $reportService = app(\App\Services\OrderFlow\OrderFlowCumulativeReportService::class);
                $rep = $reportService->generateReport($date, $symbol);
                $ql = $rep['tomorrow_playbook']['levels'] ?? [];
                $centralPivot = (float) ($rep['tomorrow_playbook']['central_pivot'] ?? $atm);

                $r3 = (float) ($ql[0]['price'] ?? ($atm + 150));
                $r2 = (float) ($ql[1]['price'] ?? ($atm + 100));
                $r1 = (float) ($ql[2]['price'] ?? ($atm + 50));
                $s1 = (float) ($ql[4]['price'] ?? ($atm - 50));
                $s2 = (float) ($ql[5]['price'] ?? ($atm - 100));
                $s3 = (float) ($ql[6]['price'] ?? ($atm - 150));

                $distToPivot = abs($spot - $centralPivot);
                $distToR1 = abs($spot - $r1);
                $distToR2 = abs($spot - $r2);
                $distToS1 = abs($spot - $s1);
                $distToS2 = abs($spot - $s2);

                $paSignal = 'NEUTRAL';
                $paDetails = 'Trading near Central Pivot ₹'.number_format($centralPivot, 0);
                $paScore = 50;

                if ($spot >= $centralPivot) {
                    $paSignal = 'BULLISH';
                    $paScore = 65;
                    if ($distToR2 <= 15) {
                        $paDetails = 'Testing Major VAH / Resistance R2 ₹'.number_format($r2, 0).' - Watching for Wall Absorption or Breakout';
                        $paScore = 70;
                    } elseif ($distToR1 <= 15) {
                        $paDetails = 'Testing Tactical Supply R1 ₹'.number_format($r1, 0).' - Bullish acceptance targets R2';
                        $paScore = 65;
                    } elseif ($distToPivot <= 15) {
                        $paDetails = 'Holding above Central Equilibrium Pivot ₹'.number_format($centralPivot, 0).' (Bullish Long Continuation Zone)';
                        $paScore = 75;
                    } else {
                        $paDetails = 'Bullish territory above Central Pivot (₹'.number_format($centralPivot, 0).')';
                    }
                } else {
                    $paSignal = 'BEARISH';
                    $paScore = 35;
                    if ($distToS2 <= 15) {
                        $paDetails = 'Testing Major VAL / Support S2 ₹'.number_format($s2, 0).' - Watching for Bid Wall defense or Breakdown';
                        $paScore = 30;
                    } elseif ($distToS1 <= 15) {
                        $paDetails = 'Testing Tactical Demand S1 ₹'.number_format($s1, 0).' - First line of defense';
                        $paScore = 35;
                    } elseif ($distToPivot <= 15) {
                        $paDetails = 'Failing below Central Equilibrium Pivot ₹'.number_format($centralPivot, 0).' (Bearish Short Breakdown Zone)';
                        $paScore = 25;
                    } else {
                        $paDetails = 'Bearish territory below Central Pivot (₹'.number_format($centralPivot, 0).')';
                    }
                }

                $signals['price_action'] = [
                    'name' => 'Price Action & Institutional Quant Levels',
                    'signal' => $paSignal,
                    'score' => $paScore,
                    'weight' => 15,
                    'details' => $paDetails,
                    'pivot' => $centralPivot,
                    'r1' => $r1,
                    'r2' => $r2,
                    'r3' => $r3,
                    's1' => $s1,
                    's2' => $s2,
                    's3' => $s3,
                ];
            } catch (\Throwable $e) {
            }

            // ── 4. MASTER STRATEGIC ANCHOR & UNIFIED MACRO SYNC ──
            $signals['anchor_trigger'] = $anchorTrigger;
            if ($anchorTrigger) {
                $signals['unified_macro'] = [
                    'has_call' => true,
                    'signal' => $anchorTrigger['signal'],
                    'action' => $anchorTrigger['signal'] === 'BUY' ? 'SELL PE' : 'SELL CE',
                    'candle_time' => $anchorTrigger['candle_time'],
                    'strike' => $atm,
                    'instrument' => $anchorTrigger['signal'] === 'BUY' ? 'PE' : 'CE',
                    'spot_price' => $spot,
                    'sl_price' => null,
                    'tp_price' => null,
                    'breadth_weight' => $anchorTrigger['weight'],
                    'breadth_count' => $anchorTrigger['count'],
                    'net_points' => $anchorTrigger['net_points'],
                ];
            } else {
                // Secondary check: look for legitimate historical alerts in zero_click_alert_logs (strictly >= 80% breadth)
                $legitAlert = null;
                if (Schema::hasTable('zero_click_alert_logs')) {
                    $legitAlert = DB::table('zero_click_alert_logs')
                        ->where('symbol', $symbol)
                        ->where('trade_date', $date)
                        ->whereNotIn('category', ['ORDER_FLOW_DEPTH', 'ORDER_FLOW_TEST', 'ORDER_FLOW_STRATEGY'])
                        ->where('breadth_weight_pct', '>=', 80.0)
                        ->where('breadth_count', '>=', 40)
                        ->orderByDesc('id')
                        ->first();
                }

                if ($legitAlert) {
                    $signals['anchor_trigger'] = [
                        'direction' => $legitAlert->signal === 'BUY' ? 'BULLISH' : 'BEARISH',
                        'signal' => $legitAlert->signal,
                        'candle_time' => $legitAlert->candle_time,
                        'weight' => (float) $legitAlert->breadth_weight_pct,
                        'count' => (int) $legitAlert->breadth_count,
                        'count_pct' => (float) $legitAlert->breadth_pct,
                        'net_points' => (float) $legitAlert->net_points,
                    ];
                    $signals['unified_macro'] = [
                        'has_call' => true,
                        'signal' => $legitAlert->signal,
                        'action' => $legitAlert->action,
                        'candle_time' => $legitAlert->candle_time,
                        'strike' => (int) $legitAlert->strike,
                        'instrument' => $legitAlert->instrument,
                        'spot_price' => (float) $legitAlert->spot_price,
                        'sl_price' => (float) $legitAlert->sl_price,
                        'tp_price' => (float) $legitAlert->tp_price,
                        'breadth_weight' => (float) $legitAlert->breadth_weight_pct,
                        'breadth_count' => (int) $legitAlert->breadth_count,
                        'net_points' => (float) $legitAlert->net_points,
                    ];
                }
            }

            // ── 5. AGGREGATE STATIC CONFLUENCE SCORE ──
            $totalWeight = 0;
            $weightedScore = 0;

            foreach ($signals as $key => $sig) {
                if ($key === 'depth_orderflow' || ! isset($sig['weight'], $sig['score'])) {
                    continue;
                }
                $w = $sig['weight'];
                $s = $sig['score'];
                $weightedScore += ($s * $w);
                $totalWeight += $w;
            }

            $staticConfluence = $totalWeight > 0 ? round($weightedScore / $totalWeight) : 50;

            $overallSignal = 'NEUTRAL';
            if ($staticConfluence >= 70 && $signals['market_breadth']['signal'] === 'BULLISH' && $signals['options_flow']['signal'] === 'BULLISH') {
                $overallSignal = 'BULLISH';
            } elseif ($staticConfluence <= 35 && $signals['market_breadth']['signal'] === 'BEARISH' && $signals['options_flow']['signal'] === 'BEARISH') {
                $overallSignal = 'BEARISH';
            }

            return [
                'factors' => $signals,
                'static_confluence' => $staticConfluence,
                'overall_signal' => $overallSignal,
                'timestamp' => Carbon::now('Asia/Kolkata')->format('h:i:s A'),
            ];
        });
    }

    /**
     * Save Flow Intelligence Snapshot (from Headless Engine or Browser).
     */
    public function saveIntelligenceSnapshot(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'trade_date' => 'required|date',
            'symbol' => 'nullable|string|max:50',
            'snapshot_time' => 'required|string|max:12',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $tradeDate = Carbon::parse($request->input('trade_date'))->toDateString();
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $snapshotTime = $request->input('snapshot_time');

        $snapshot = OrderFlowIntelligenceSnapshot::create([
            'trade_date' => $tradeDate,
            'snapshot_time' => $snapshotTime,
            'symbol' => $symbol,
            'instrument' => $request->input('instrument'),
            'ltp' => $request->input('ltp'),
            'index_ltp' => $request->input('index_ltp'),
            'conviction_score' => (int) $request->input('conviction_score', 50),
            'regime' => $request->input('regime'),
            'bias' => $request->input('bias', 'BALANCED'),
            'dominance_ratio' => $request->input('dominance_ratio', 1.0),
            'net_volume' => $request->input('net_volume', 0),
            'total_ask_volume' => $request->input('total_ask_volume', 0),
            'total_bid_volume' => $request->input('total_bid_volume', 0),
            'td_sup' => $request->input('td_sup'),
            'td_sup_qty' => $request->input('td_sup_qty'),
            'td_res' => $request->input('td_res'),
            'td_res_qty' => $request->input('td_res_qty'),
            'yd_sup' => $request->input('yd_sup'),
            'yd_res' => $request->input('yd_res'),
            'target1' => $request->input('target1'),
            'target2' => $request->input('target2'),
            'concrete_sl' => $request->input('concrete_sl'),
            'trade_status' => $request->input('trade_status'),
            'whale_status' => $request->input('whale_status'),
            'fomo_status' => $request->input('fomo_status'),
            'past_story' => $request->input('past_story'),
            'present_story' => $request->input('present_story'),
            'future_story' => $request->input('future_story'),
            'playbook_suggestion' => $request->input('playbook_suggestion'),
            'meta' => $request->input('meta'),
        ]);

        return response()->json([
            'success' => true,
            'snapshot' => $snapshot,
        ]);
    }

    /**
     * Get the latest Flow Intelligence Snapshot.
     */
    public function getLatestIntelligenceSnapshot(Request $request): JsonResponse
    {
        $tradeDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));

        $snapshot = OrderFlowIntelligenceSnapshot::forDate($tradeDate)
            ->forSymbol($symbol)
            ->orderByDesc('id')
            ->first();

        return response()->json([
            'success' => true,
            'snapshot' => $snapshot,
        ]);
    }

    /**
     * Get historical Flow Intelligence Snapshots (for EOD timeline & probability backtest).
     */
    public function getIntelligenceSnapshots(Request $request): JsonResponse
    {
        $tradeDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $limit = min(1000, (int) $request->input('limit', 200));

        $snapshots = OrderFlowIntelligenceSnapshot::forDate($tradeDate)
            ->forSymbol($symbol)
            ->orderBy('id', 'asc')
            ->take($limit)
            ->get();

        return response()->json([
            'success' => true,
            'date' => $tradeDate,
            'symbol' => $symbol,
            'count' => $snapshots->count(),
            'snapshots' => $snapshots,
        ]);
    }

    /**
     * Get stored Hidden & Fake Liquidity Radar alerts (Spoof, Iceberg, Stealth) for a date.
     */
    public function getLiquidityAlerts(Request $request): JsonResponse
    {
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }
        $tradeDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();

        $rows = DB::table('order_flow_liquidity_alerts')
            ->where('trade_date', $tradeDate)
            ->where('symbol', $symbol)
            ->orderByDesc('id')
            ->limit(250)
            ->get()
            ->map(fn ($r) => [
                'id'         => $r->id,
                'type'       => $r->alert_type,
                'side'       => $r->side,
                'price'      => $r->price !== null ? (float) $r->price : null,
                'title'      => $r->title,
                'detail'     => $r->detail,
                'time'       => $r->alert_time,
                'bucketTime' => $r->bucket_time,
            ]);

        return response()->json([
            'success' => true,
            'date'    => $tradeDate,
            'alerts'  => $rows,
        ]);
    }

    /**
     * Store a Hidden & Fake Liquidity Radar alert in DB for session persistence and backtesting.
     */
    public function saveLiquidityAlert(Request $request): JsonResponse
    {
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }
        $tradeDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();

        $type = strtoupper(substr((string) $request->input('type', 'SPOOF'), 0, 20));
        $side = strtoupper(substr((string) $request->input('side', ''), 0, 10));
        $alertTime = substr((string) $request->input('time', now('Asia/Kolkata')->format('H:i:s')), 0, 8);
        $bucketTime = substr((string) $request->input('bucketTime', substr($alertTime, 0, 5)), 0, 5);
        $price = $request->filled('price') ? round((float) $request->input('price'), 2) : null;
        $title = substr((string) $request->input('title', ''), 0, 100);
        $detail = substr((string) $request->input('detail', ''), 0, 255);

        $exists = DB::table('order_flow_liquidity_alerts')
            ->where('trade_date', $tradeDate)
            ->where('symbol', $symbol)
            ->where('alert_time', $alertTime)
            ->where('alert_type', $type)
            ->where('side', $side)
            ->where('title', $title)
            ->exists();

        if (!$exists && $title !== '') {
            DB::table('order_flow_liquidity_alerts')->insert([
                'trade_date'  => $tradeDate,
                'symbol'      => $symbol,
                'bucket_time' => $bucketTime,
                'alert_time'  => $alertTime,
                'alert_type'  => $type,
                'side'        => $side,
                'price'       => $price,
                'title'       => $title,
                'detail'      => $detail,
                'created_at'  => now('Asia/Kolkata'),
                'updated_at'  => now('Asia/Kolkata'),
            ]);
            if ($symbol === 'BANKNIFTY') {
                \Illuminate\Support\Facades\Log::channel('banknifty_orderflow')->info("[LIQ_ALERT] {$type} {$side} @ {$price} | {$title}");
            }
        }

        return response()->json(['success' => true]);
    }

    /**
     * Clear stored Liquidity Radar alerts for a given date.
     */
    public function clearLiquidityAlerts(Request $request): JsonResponse
    {
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }
        $tradeDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();

        DB::table('order_flow_liquidity_alerts')
            ->where('trade_date', $tradeDate)
            ->where('symbol', $symbol)
            ->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Developing Volume Profile Shape (D, P, b, Double Distribution, Thin Trend)
     * & high-probability reason-based alerts for 30-DOM / Order Flow Depth.
     */
    public function getVpShape(Request $request): JsonResponse
    {
        $date = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $upToTime = $request->input('up_to_time');
        $force = $request->boolean('force', false);

        $service = app(\App\Services\OrderFlow\VolumeProfileShapeService::class);

        return response()->json($service->getTimelineForDate($symbol, $date, $upToTime, $force));
    }

    /**
     * Persist a 1-minute cumulative 30-DOM execution & wall snapshot for future backtesting.
     */
    public function saveDomSnapshot1m(Request $request): JsonResponse
    {
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        $tradeDate = $request->filled('trade_date')
            ? Carbon::parse($request->input('trade_date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();
        $minuteTime = substr((string) $request->input('minute_time', Carbon::now('Asia/Kolkata')->format('H:i')), 0, 5);

        // Enforce market session storage window (09:00 – 15:45 IST) to avoid empty pre/post-market cron rows
        if ($minuteTime < '09:00' || $minuteTime > '15:45') {
            return response()->json([
                'success' => true,
                'skipped' => true,
                'reason'  => "Outside session window (09:00-15:45 IST): {$minuteTime}",
            ]);
        }

        if ((float) $request->input('ltp', 0) <= 0) {
            return response()->json([
                'success' => true,
                'skipped' => true,
                'reason'  => 'Empty snapshot (ltp <= 0)',
            ]);
        }

        $existing = \App\Models\OrderFlowDomSnapshot1m::where('symbol', $symbol)
            ->where('trade_date', $tradeDate)
            ->where('minute_time', $minuteTime)
            ->first();

        $bids30 = $request->input('bids_30_json');
        $asks30 = $request->input('asks_30_json');
        $topBidWalls = $request->input('top_bid_walls_json');
        $topAskWalls = $request->input('top_ask_walls_json');

        $incomingHasDepth = is_array($bids30) && count($bids30) > 0 && is_array($asks30) && count($asks30) > 0;
        $incomingTotalBidDepth = (int) $request->input('total_bid_depth', 0);
        $incomingTotalAskDepth = (int) $request->input('total_ask_depth', 0);
        $keepExistingDepth = $existing
            && !$incomingHasDepth
            && $incomingTotalBidDepth === 0
            && $incomingTotalAskDepth === 0
            && (($existing->total_bid_depth ?? 0) > 0 || ($existing->total_ask_depth ?? 0) > 0);

        $payload = [
            'source'             => $request->input('source', $existing?->source ?? 'BROWSER'),
            'instrument'         => $request->input('instrument') ?: $existing?->instrument,
            'ltp'                => (float) $request->input('ltp', $existing?->ltp ?? 0),
            'index_ltp'          => $request->filled('index_ltp') ? (float) $request->input('index_ltp') : $existing?->index_ltp,
            'atp'                => $request->filled('atp') && (float) $request->input('atp') > 0 ? (float) $request->input('atp') : $existing?->atp,
            'vtt'                => max((int) $request->input('vtt', 0), (int) ($existing?->vtt ?? 0)),
            'tbq'                => (int) $request->input('tbq', 0) ?: (int) ($existing?->tbq ?? 0),
            'tsq'                => (int) $request->input('tsq', 0) ?: (int) ($existing?->tsq ?? 0),
            'best_bid'           => $keepExistingDepth ? $existing->best_bid : ($request->filled('best_bid') ? (float) $request->input('best_bid') : $existing?->best_bid),
            'best_ask'           => $keepExistingDepth ? $existing->best_ask : ($request->filled('best_ask') ? (float) $request->input('best_ask') : $existing?->best_ask),
            'spread'             => $keepExistingDepth ? $existing->spread : ($request->filled('spread') ? (float) $request->input('spread') : (float) ($existing?->spread ?? 0)),
            'micro_price'        => $keepExistingDepth ? $existing->micro_price : ($request->filled('micro_price') ? (float) $request->input('micro_price') : $existing?->micro_price),
            'mid_price'          => $keepExistingDepth ? $existing->mid_price : ($request->filled('mid_price') ? (float) $request->input('mid_price') : $existing?->mid_price),
            'open_price'         => $request->filled('open_price') && (float) $request->input('open_price') > 0 ? (float) $request->input('open_price') : ($existing?->open_price ?? (float) $request->input('ltp', 0)),
            'high_price'         => max((float) $request->input('high_price', 0), (float) $request->input('ltp', 0), (float) ($existing?->high_price ?? 0)) ?: null,
            'low_price'          => collect([(float) $request->input('low_price', 0), (float) $request->input('ltp', 0), (float) ($existing?->low_price ?? 0)])->filter(fn($v) => $v > 0)->min(),
            'close_price'        => $request->filled('close_price') && (float) $request->input('close_price') > 0 ? (float) $request->input('close_price') : (float) $request->input('ltp', $existing?->close_price ?? 0),
            'cum_buy_qty'        => max((int) $request->input('cum_buy_qty', 0), (int) ($existing?->cum_buy_qty ?? 0)),
            'cum_sell_qty'       => max((int) $request->input('cum_sell_qty', 0), (int) ($existing?->cum_sell_qty ?? 0)),
            'cum_net_delta'      => (int) $request->input('cum_net_delta', $existing?->cum_net_delta ?? 0),
            'min_buy_qty'        => max((int) $request->input('min_buy_qty', 0), (int) ($existing?->min_buy_qty ?? 0)),
            'min_sell_qty'       => max((int) $request->input('min_sell_qty', 0), (int) ($existing?->min_sell_qty ?? 0)),
            'min_net_delta'      => (int) $request->input('min_net_delta', $existing?->min_net_delta ?? 0),
            'min_buy_trades'     => max((int) $request->input('min_buy_trades', 0), (int) ($existing?->min_buy_trades ?? 0)),
            'min_sell_trades'    => max((int) $request->input('min_sell_trades', 0), (int) ($existing?->min_sell_trades ?? 0)),
            'min_big_buy_qty'    => max((int) $request->input('min_big_buy_qty', 0), (int) ($existing?->min_big_buy_qty ?? 0)),
            'min_big_sell_qty'   => max((int) $request->input('min_big_sell_qty', 0), (int) ($existing?->min_big_sell_qty ?? 0)),
            'min_big_buy_count'  => max((int) $request->input('min_big_buy_count', 0), (int) ($existing?->min_big_buy_count ?? 0)),
            'min_big_sell_count' => max((int) $request->input('min_big_sell_count', 0), (int) ($existing?->min_big_sell_count ?? 0)),
            'min_whale_buy_qty'  => max((int) $request->input('min_whale_buy_qty', 0), (int) ($existing?->min_whale_buy_qty ?? 0)),
            'min_whale_sell_qty' => max((int) $request->input('min_whale_sell_qty', 0), (int) ($existing?->min_whale_sell_qty ?? 0)),
            'cvd'                => $request->has('cvd') ? (int) $request->input('cvd') : (int) ($existing?->cvd ?? 0),
            'total_bid_depth'    => $keepExistingDepth ? $existing->total_bid_depth : $incomingTotalBidDepth,
            'total_ask_depth'    => $keepExistingDepth ? $existing->total_ask_depth : $incomingTotalAskDepth,
            'obi_ratio'          => $keepExistingDepth ? $existing->obi_ratio : (float) $request->input('obi_ratio', 1.0),
            'obi_5'              => $keepExistingDepth ? $existing->obi_5 : ($request->filled('obi_5') ? (float) $request->input('obi_5') : $existing?->obi_5),
            'obi_10'             => $keepExistingDepth ? $existing->obi_10 : ($request->filled('obi_10') ? (float) $request->input('obi_10') : $existing?->obi_10),
            'obi_20'             => $keepExistingDepth ? $existing->obi_20 : ($request->filled('obi_20') ? (float) $request->input('obi_20') : $existing?->obi_20),
            'obi_30'             => $keepExistingDepth ? $existing->obi_30 : ($request->filled('obi_30') ? (float) $request->input('obi_30') : $existing?->obi_30),
            'book_slope_ratio'   => $request->filled('book_slope_ratio') ? (float) $request->input('book_slope_ratio') : $existing?->book_slope_ratio,
            'bid_levels_count'   => $keepExistingDepth ? $existing->bid_levels_count : (int) ($request->input('bid_levels_count', is_array($bids30) ? count($bids30) : 0)),
            'ask_levels_count'   => $keepExistingDepth ? $existing->ask_levels_count : (int) ($request->input('ask_levels_count', is_array($asks30) ? count($asks30) : 0)),
            'top_bid_walls_json' => (is_array($topBidWalls) && count($topBidWalls) > 0) ? $topBidWalls : ($existing?->top_bid_walls_json ?? []),
            'top_ask_walls_json' => (is_array($topAskWalls) && count($topAskWalls) > 0) ? $topAskWalls : ($existing?->top_ask_walls_json ?? []),
            'bids_30_json'       => (is_array($bids30) && count($bids30) > 0) ? $bids30 : ($existing?->bids_30_json ?? []),
            'asks_30_json'       => (is_array($asks30) && count($asks30) > 0) ? $asks30 : ($existing?->asks_30_json ?? []),
            'bid_stack_json'     => $request->filled('bid_stack_json') ? $request->input('bid_stack_json') : $existing?->bid_stack_json,
            'ask_stack_json'     => $request->filled('ask_stack_json') ? $request->input('ask_stack_json') : $existing?->ask_stack_json,
            'iceberg_count'       => max((int) $request->input('iceberg_count', 0), (int) ($existing?->iceberg_count ?? 0)),
            'iceberg_max_score'   => max((int) $request->input('iceberg_max_score', 0), (int) ($existing?->iceberg_max_score ?? 0)),
            'reload_events_count' => max((int) $request->input('reload_events_count', 0), (int) ($existing?->reload_events_count ?? 0)),
            'sweep_events_count'  => max((int) $request->input('sweep_events_count', 0), (int) ($existing?->sweep_events_count ?? 0)),
            'spoof_count'         => max((int) $request->input('spoof_count', 0), (int) ($existing?->spoof_count ?? 0)),
            'wall_setup_signal'   => $request->input('wall_setup_signal') ?: $existing?->wall_setup_signal,
            'wall_setup_price'    => $request->filled('wall_setup_price') ? (float) $request->input('wall_setup_price') : $existing?->wall_setup_price,
            'wall_setup_reason'   => $request->input('wall_setup_reason') ?: $existing?->wall_setup_reason,
            'meta_json'           => $request->filled('meta_json') ? $request->input('meta_json') : $existing?->meta_json,
            'mtf_confluence_json' => $request->filled('mtf_confluence_json') ? $request->input('mtf_confluence_json') : $existing?->mtf_confluence_json,
            'market_state'        => $request->input('market_state') ?: $existing?->market_state,
            'regime_label'        => $request->input('regime_label') ?: $existing?->regime_label,
            'ad_phase'            => $request->input('ad_phase') ?: $existing?->ad_phase,
            'bull_rev_prob'       => $request->has('bull_rev_prob') ? max(0, min(100, (int) $request->input('bull_rev_prob'))) : (int) ($existing?->bull_rev_prob ?? 0),
            'bear_rev_prob'       => $request->has('bear_rev_prob') ? max(0, min(100, (int) $request->input('bear_rev_prob'))) : (int) ($existing?->bear_rev_prob ?? 0),
        ];

        $snap = \App\Models\OrderFlowDomSnapshot1m::updateOrCreate(
            [
                'symbol'      => $symbol,
                'trade_date'  => $tradeDate,
                'minute_time' => $minuteTime,
            ],
            $payload
        );

        if ($symbol === 'BANKNIFTY') {
            \Illuminate\Support\Facades\Log::channel('banknifty_orderflow')->info(
                "[DOM_1M] {$tradeDate} {$minuteTime} | src={$payload['source']} | ltp={$payload['ltp']} | depth={$payload['total_bid_depth']}/{$payload['total_ask_depth']} | obi={$payload['obi_ratio']} | minDelta={$payload['min_net_delta']}"
            );
        }

        return response()->json(['success' => true, 'id' => $snap->id]);
    }

    /**
     * Retrieve stored 1-minute cumulative 30-DOM snapshots for a date (checks live + history tables).
     */
    public function getDomSnapshots1m(Request $request): JsonResponse
    {
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }
        $tradeDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();

        $rows = \App\Models\OrderFlowDomSnapshot1m::where('symbol', $symbol)
            ->where('trade_date', $tradeDate)
            ->where('minute_time', '>=', '09:00')
            ->where('minute_time', '<=', '15:45')
            ->where('ltp', '>', 0)
            ->orderBy('minute_time')
            ->get();

        if ($rows->isEmpty() && Schema::hasTable('order_flow_dom_snapshots_1m_history')) {
            $rows = \App\Models\OrderFlowDomSnapshot1mHistory::where('symbol', $symbol)
                ->where('trade_date', $tradeDate)
                ->where('minute_time', '>=', '09:00')
                ->where('minute_time', '<=', '15:45')
                ->where('ltp', '>', 0)
                ->orderBy('minute_time')
                ->get();
        }

        return response()->json(['success' => true, 'symbol' => $symbol, 'date' => $tradeDate, 'count' => $rows->count(), 'snapshots' => $rows]);
    }

    /**
     * Dedicated page to inspect & filter stored 1-minute 30-DOM snapshots for any date (live + archived history).
     */
    public function domSnapshots1mPage(Request $request)
    {
        $symbol = strtoupper($request->input('symbol', 'NIFTY'));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }

        $liveDates = \App\Models\OrderFlowDomSnapshot1m::query()
            ->where('symbol', $symbol)
            ->selectRaw("trade_date, COUNT(*) as row_count, SUM(CASE WHEN total_bid_depth > 0 AND total_ask_depth > 0 THEN 1 ELSE 0 END) as depth_rows, MIN(minute_time) as first_min, MAX(minute_time) as last_min")
            ->groupBy('trade_date')
            ->get()
            ->keyBy(fn($r) => Carbon::parse($r->trade_date)->toDateString());

        $historyDates = collect();
        if (Schema::hasTable('order_flow_dom_snapshots_1m_history')) {
            $historyDates = \App\Models\OrderFlowDomSnapshot1mHistory::query()
                ->where('symbol', $symbol)
                ->selectRaw("trade_date, COUNT(*) as row_count, SUM(CASE WHEN total_bid_depth > 0 AND total_ask_depth > 0 THEN 1 ELSE 0 END) as depth_rows, MIN(minute_time) as first_min, MAX(minute_time) as last_min")
                ->groupBy('trade_date')
                ->get()
                ->keyBy(fn($r) => Carbon::parse($r->trade_date)->toDateString());
        }

        $availableDates = $historyDates->merge($liveDates)->sortKeysDesc()->values();

        $defaultDate = $availableDates->first()?->trade_date
            ? Carbon::parse($availableDates->first()->trade_date)->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();

        $selectedDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : $defaultDate;

        $snapshots = \App\Models\OrderFlowDomSnapshot1m::query()
            ->where('symbol', $symbol)
            ->where('trade_date', $selectedDate)
            ->orderBy('minute_time')
            ->get();

        if ($snapshots->isEmpty() && Schema::hasTable('order_flow_dom_snapshots_1m_history')) {
            $snapshots = \App\Models\OrderFlowDomSnapshot1mHistory::query()
                ->where('symbol', $symbol)
                ->where('trade_date', $selectedDate)
                ->orderBy('minute_time')
                ->get();
        }

        $summary = [
            'total_rows'       => $snapshots->count(),
            'depth_rows'       => $snapshots->filter(fn($s) => ($s->total_bid_depth ?? 0) > 0 && ($s->total_ask_depth ?? 0) > 0)->count(),
            'first_min'        => $snapshots->first()?->minute_time,
            'last_min'         => $snapshots->last()?->minute_time,
            'min_buy_sum'      => $snapshots->sum('min_buy_qty'),
            'min_sell_sum'     => $snapshots->sum('min_sell_qty'),
            'big_buy_qty'      => $snapshots->sum('min_big_buy_qty'),
            'big_sell_qty'     => $snapshots->sum('min_big_sell_qty'),
            'big_buy_count'    => $snapshots->sum('min_big_buy_count'),
            'big_sell_count'   => $snapshots->sum('min_big_sell_count'),
            'whale_buy_qty'    => $snapshots->sum('min_whale_buy_qty'),
            'whale_sell_qty'   => $snapshots->sum('min_whale_sell_qty'),
            'iceberg_sum'      => $snapshots->sum('iceberg_count'),
            'spoof_sum'        => $snapshots->sum('spoof_count'),
            'wall_signal_rows' => $snapshots->filter(fn($s) => !empty($s->wall_setup_signal))->count(),
            'avg_obi'          => $snapshots->count() > 0 ? round($snapshots->avg('obi_ratio'), 3) : 1.0,
            'cum_buy_last'     => $snapshots->last()?->cum_buy_qty ?? 0,
            'cum_sell_last'    => $snapshots->last()?->cum_sell_qty ?? 0,
        ];

        return view('order-flow-depth.dom-1m', [
            'symbol'         => $symbol,
            'selectedDate'   => $selectedDate,
            'todayDate'      => Carbon::today('Asia/Kolkata')->toDateString(),
            'availableDates' => $availableDates,
            'snapshots'      => $snapshots,
            'summary'        => $summary,
        ]);
    }

    /**
     * Persist a Phase-1 microstructure event (ICEBERG, RELOAD, LIQ_SWEEP) for replay & backtesting.
     */
    public function saveMicroEvent(Request $request): JsonResponse
    {
        if (!Schema::hasTable('order_flow_micro_events')) {
            return response()->json(['success' => false, 'message' => 'order_flow_micro_events table not migrated'], 503);
        }

        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        $tradeDate = $request->filled('trade_date')
            ? Carbon::parse($request->input('trade_date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();
        $nowIst = Carbon::now('Asia/Kolkata');
        $minuteTime = substr((string) $request->input('minute_time', $nowIst->format('H:i')), 0, 5);
        if ($minuteTime < '09:00' || $minuteTime > '15:45') {
            return response()->json([
                'success' => true,
                'skipped' => true,
                'reason'  => "Outside session window (09:00-15:45 IST): {$minuteTime}",
            ]);
        }
        $eventMs = (int) $request->input('event_ms', (int) round(microtime(true) * 1000));

        $eventType = strtoupper((string) $request->input('event_type', ''));
        if (!in_array($eventType, ['ICEBERG', 'RELOAD', 'LIQ_SWEEP', 'ABSORPTION', 'EXHAUSTION', 'BULL_TRAP', 'BEAR_TRAP'], true)) {
            return response()->json(['success' => false, 'message' => 'Invalid event_type'], 422);
        }

        $row = \App\Models\OrderFlowMicroEvent::create([
            'symbol'             => $symbol,
            'instrument'         => $request->input('instrument'),
            'trade_date'         => $tradeDate,
            'minute_time'        => $minuteTime,
            'event_ts'           => $nowIst,
            'event_ms'           => $eventMs,
            'event_type'         => $eventType,
            'side'               => strtoupper(substr((string) $request->input('side', 'BID'), 0, 8)),
            'price'              => (float) $request->input('price', 0),
            'qty'                => max(0, (int) $request->input('qty', 0)),
            'levels_cleared'     => max(0, min(255, (int) $request->input('levels_cleared', 0))),
            'score'              => max(0, min(100, (int) $request->input('score', 0))),
            'price_displacement' => $request->filled('price_displacement') ? (float) $request->input('price_displacement') : null,
            'details_json'       => $request->input('details_json'),
        ]);

        // Keep 1m snapshot counters atomically in sync with micro events (prevents minute-rollover misses)
        if ($eventType === 'LIQ_SWEEP') {
            \App\Models\OrderFlowDomSnapshot1m::where('symbol', $symbol)
                ->where('trade_date', $tradeDate)
                ->where('minute_time', $minuteTime)
                ->increment('sweep_events_count');
        } elseif ($eventType === 'RELOAD') {
            \App\Models\OrderFlowDomSnapshot1m::where('symbol', $symbol)
                ->where('trade_date', $tradeDate)
                ->where('minute_time', $minuteTime)
                ->increment('reload_events_count');
        } elseif ($eventType === 'ICEBERG') {
            \Illuminate\Support\Facades\DB::table('order_flow_dom_snapshots_1m')
                ->where('symbol', $symbol)
                ->where('trade_date', $tradeDate)
                ->where('minute_time', $minuteTime)
                ->update([
                    'iceberg_max_score' => \Illuminate\Support\Facades\DB::raw('GREATEST(COALESCE(iceberg_max_score, 0), ' . (int) $row->score . ')'),
                ]);
        }

        return response()->json(['success' => true, 'id' => $row->id]);
    }

    /**
     * Retrieve stored microstructure events for backtesting, audit, or replay.
     */
    public function getMicroEvents(Request $request): JsonResponse
    {
        if (!Schema::hasTable('order_flow_micro_events')) {
            return response()->json(['success' => true, 'events' => []]);
        }

        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        $tradeDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();
        $eventType = $request->filled('event_type') ? strtoupper((string) $request->input('event_type')) : null;
        $limit = max(1, min(1000, (int) $request->input('limit', 200)));

        $query = \App\Models\OrderFlowMicroEvent::query()
            ->where('symbol', $symbol)
            ->where('trade_date', $tradeDate);

        if ($eventType) {
            $query->where('event_type', $eventType);
        }

        $events = $query
            ->orderByDesc('event_ms')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'symbol'  => $symbol,
            'date'    => $tradeDate,
            'count'   => $events->count(),
            'events'  => $events,
        ]);
    }

    /**
     * Upsert dynamic S/R zones tracked from live liquidity behaviour (Phase 2).
     */
    public function syncDynamicLevels(Request $request): JsonResponse
    {
        if (!Schema::hasTable('order_flow_dynamic_levels')) {
            return response()->json(['success' => false, 'message' => 'order_flow_dynamic_levels table not migrated'], 503);
        }

        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        $tradeDate = $request->filled('trade_date')
            ? Carbon::parse($request->input('trade_date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();
        $levels = $request->input('levels', []);
        if (!is_array($levels)) {
            return response()->json(['success' => false, 'message' => 'Invalid levels array'], 422);
        }

        $nowIst = Carbon::now('Asia/Kolkata');
        $saved = 0;

        foreach (array_slice($levels, 0, 20) as $lv) {
            if (!is_array($lv)) {
                continue;
            }
            $priceZone = round((float) ($lv['price_zone'] ?? 0), 2);
            if ($priceZone <= 0) {
                continue;
            }
            $side = strtoupper((string) ($lv['side'] ?? 'SUPPORT'));
            if (!in_array($side, ['SUPPORT', 'RESISTANCE'], true)) {
                $side = 'SUPPORT';
            }
            $status = strtoupper((string) ($lv['status'] ?? 'ACTIVE'));
            if (!in_array($status, ['ACTIVE', 'BROKEN', 'FLIPPED', 'EXPIRED'], true)) {
                $status = 'ACTIVE';
            }

            \App\Models\OrderFlowDynamicLevel::updateOrCreate(
                [
                    'symbol'     => $symbol,
                    'trade_date' => $tradeDate,
                    'price_zone' => $priceZone,
                ],
                [
                    'side'             => $side,
                    'status'           => $status,
                    'score'            => max(0, min(100, (int) ($lv['score'] ?? 0))),
                    'touches'          => max(0, (int) ($lv['touches'] ?? 0)),
                    'absorptions'      => max(0, (int) ($lv['absorptions'] ?? 0)),
                    'reloads'          => max(0, (int) ($lv['reloads'] ?? 0)),
                    'spoof_pulls'      => max(0, (int) ($lv['spoof_pulls'] ?? 0)),
                    'peak_resting_qty' => max(0, (int) ($lv['peak_resting_qty'] ?? 0)),
                    'last_event_ts'    => $nowIst,
                    'meta_json'        => $lv['meta_json'] ?? null,
                ]
            );
            $saved++;
        }

        return response()->json(['success' => true, 'saved' => $saved]);
    }

    /**
     * Retrieve stored dynamic S/R zones for a date/symbol (reload recovery & backtesting).
     */
    public function getDynamicLevels(Request $request): JsonResponse
    {
        if (!Schema::hasTable('order_flow_dynamic_levels')) {
            return response()->json(['success' => true, 'levels' => []]);
        }

        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        $tradeDate = $request->filled('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : Carbon::today('Asia/Kolkata')->toDateString();

        $levels = \App\Models\OrderFlowDynamicLevel::query()
            ->where('symbol', $symbol)
            ->where('trade_date', $tradeDate)
            ->orderByDesc('score')
            ->orderByDesc('touches')
            ->limit(30)
            ->get();

        return response()->json([
            'success' => true,
            'symbol'  => $symbol,
            'date'    => $tradeDate,
            'count'   => $levels->count(),
            'levels'  => $levels,
        ]);
    }
}
