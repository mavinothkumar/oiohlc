<?php

namespace App\Services;

use App\Http\Controllers\NiftyWeightageMonitorController;
use App\Http\Controllers\TrendingOiController;
use App\Models\MarketEconomicEvent;
use App\Models\MarketNewsItem;
use App\Models\OrderFlowIntelligenceSnapshot;
use App\Models\PreMarketOutlook;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PreMarketOutlookService
{
    public function __construct(
        protected NiftyWeightageMonitorController $stockController,
        protected TrendingOiController $trendingOiController,
    ) {}

    public function generate(?string $targetDate = null): PreMarketOutlook
    {
        $date = $targetDate
            ? Carbon::parse($targetDate, 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();

        $prevDate = $this->resolvePreviousTradingDate($date);

        $lastHourData = $this->collectLastHourData($prevDate);
        $preOpenData  = $this->collectPreOpenGapData($date, $lastHourData['prev_close'] ?? null);
        $fiiDiiData   = $this->collectFiiDiiData();
        $newsData     = $this->collectNewsAndEventsData($date);

        // Compute weighted directional score (-100 to +100)
        // Priority 1: Prev Day Last 1 Hour (max ±40)
        $p1Score = $this->scoreLastHour($lastHourData);
        // Priority 2: Pre-Open Gap (max ±25)
        $p2Score = $this->scorePreOpenGap($preOpenData);
        // Priority 3: FII / DII Flow (max ±20)
        $p3Score = $this->scoreFiiDii($fiiDiiData);
        // Priority 4: News & Events Sentiment (max ±15)
        $p4Score = $this->scoreNewsEvents($newsData);

        $totalScore = max(-100, min(100, round($p1Score['score'] + $p2Score['score'] + $p3Score['score'] + $p4Score['score'], 1)));

        $bias = 'NEUTRAL';
        if ($totalScore >= 18) {
            $bias = 'BULLISH';
        } elseif ($totalScore <= -18) {
            $bias = 'BEARISH';
        }

        // Confidence % reflects alignment strength + available data coverage
        $absScore = abs($totalScore);
        $confidence = (int) min(95, max(35, round(40 + ($absScore * 0.55))));

        $highEventsCount = (int) ($newsData['high_impact_count'] ?? 0);
        $gapAbs = abs((float) ($preOpenData['gap_points'] ?? 0));
        $volatilityRegime = 'NORMAL';
        if ($highEventsCount > 0 || $gapAbs >= 120) {
            $volatilityRegime = 'HIGH_EVENT';
        } elseif (($newsData['med_impact_count'] ?? 0) > 0 || $gapAbs >= 60) {
            $volatilityRegime = 'ELEVATED';
        }

        $priorityFactors = [
            [
                'key' => 'last_hour',
                'priority' => 1,
                'label' => 'Prev Day Last 1H (14:30–15:30)',
                'weight_max' => 40,
                'score' => $p1Score['score'],
                'direction' => $p1Score['direction'],
                'summary' => $p1Score['summary'],
            ],
            [
                'key' => 'pre_open',
                'priority' => 2,
                'label' => 'Today Pre-Open / Opening Gap',
                'weight_max' => 25,
                'score' => $p2Score['score'],
                'direction' => $p2Score['direction'],
                'summary' => $p2Score['summary'],
            ],
            [
                'key' => 'fii_dii',
                'priority' => 3,
                'label' => 'FII & DII Institutional Flow',
                'weight_max' => 20,
                'score' => $p3Score['score'],
                'direction' => $p3Score['direction'],
                'summary' => $p3Score['summary'],
            ],
            [
                'key' => 'news_events',
                'priority' => 4,
                'label' => 'Macro News & Economic Events',
                'weight_max' => 15,
                'score' => $p4Score['score'],
                'direction' => $p4Score['direction'],
                'summary' => $p4Score['summary'],
            ],
        ];

        $playbook = $this->buildFirstCandlesPlaybook($bias, $totalScore, $volatilityRegime, $lastHourData, $preOpenData, $newsData);

        $outlook = PreMarketOutlook::updateOrCreate(
            ['outlook_date' => $date],
            [
                'prev_trade_date' => $prevDate,
                'bias' => $bias,
                'bias_score' => $totalScore,
                'confidence_pct' => $confidence,
                'volatility_regime' => $volatilityRegime,
                'prev_close' => $lastHourData['prev_close'] ?? null,
                'preopen_price' => $preOpenData['preopen_price'] ?? null,
                'gap_points' => $preOpenData['gap_points'] ?? null,
                'p1_score' => $p1Score['score'],
                'p2_score' => $p2Score['score'],
                'p3_score' => $p3Score['score'],
                'p4_score' => $p4Score['score'],
                'last_hour_move_pts' => $lastHourData['last_hour_move_pts'] ?? null,
                'last_hour_stock_bull_wt' => $lastHourData['stock_bull_wt'] ?? null,
                'last_hour_stock_bear_wt' => $lastHourData['stock_bear_wt'] ?? null,
                'last_hour_oi_diff_pct' => $lastHourData['oi_diff_pct'] ?? null,
                'last_hour_of_net_delta' => (int) ($lastHourData['of_net_delta'] ?? 0),
                'last_hour_of_ratio' => (float) ($lastHourData['of_ratio'] ?? 1.0),
                'yd_sup' => $lastHourData['yd_sup'] ?? null,
                'yd_res' => $lastHourData['yd_res'] ?? null,
                'fii_cash_net' => $fiiDiiData['fii_cash_net'] ?? null,
                'dii_cash_net' => $fiiDiiData['dii_cash_net'] ?? null,
                'fii_idx_fut_net' => $fiiDiiData['fii_idx_fut_net'] ?? null,
                'fii_idx_fut_long_pct' => $fiiDiiData['fii_idx_fut_long_pct'] ?? null,
                'high_impact_events_cnt' => (int) ($newsData['high_impact_count'] ?? 0),
                'med_impact_events_cnt' => (int) ($newsData['med_impact_count'] ?? 0),
                'bull_news_cnt' => (int) ($newsData['bull_news_count'] ?? 0),
                'bear_news_cnt' => (int) ($newsData['bear_news_count'] ?? 0),
                'priority_factors_json' => $priorityFactors,
                'last_hour_json' => $lastHourData,
                'fii_dii_json' => $fiiDiiData,
                'news_events_json' => $newsData,
                'first_candles_playbook' => $playbook,
                'generated_at' => Carbon::now('Asia/Kolkata'),
            ]
        );

        // If today's session already has intraday candles (e.g. during backfill or EOD), evaluate actual outcome
        $this->evaluateDayOutcome($date, $outlook);

        return $outlook->fresh();
    }

    public function evaluateDayOutcome(?string $targetDate = null, ?PreMarketOutlook $outlook = null): ?PreMarketOutlook
    {
        $date = $targetDate
            ? Carbon::parse($targetDate, 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();

        $outlook = $outlook ?? PreMarketOutlook::where('outlook_date', $date)->first();
        if (!$outlook || !Schema::hasTable('ohlc_5m_quotes')) {
            return $outlook;
        }

        $bars = DB::table('ohlc_5m_quotes')
            ->where('instrument_key', 'NSE_INDEX|Nifty 50')
            ->where('ts_at', '>=', "{$date} 09:15:00")
            ->where('ts_at', '<=', "{$date} 15:30:00")
            ->orderBy('ts')
            ->get(['ts_at', 'open', 'high', 'low', 'close']);

        if ($bars->count() < 3) {
            return $outlook;
        }

        $first = $bars->first();
        $last = $bars->last();
        $dayOpen = round((float) $first->open, 2);
        $dayHigh = round((float) $bars->max('high'), 2);
        $dayLow  = round((float) $bars->min('low'), 2);
        $dayClose = round((float) $last->close, 2);
        $dayMove = round($dayClose - $dayOpen, 2);

        $bar15m = $bars->first(fn ($b) => substr((string) $b->ts_at, 11, 5) >= '09:25');
        $bar30m = $bars->first(fn ($b) => substr((string) $b->ts_at, 11, 5) >= '09:40');
        $m15 = $bar15m ? round((float) $bar15m->close - $dayOpen, 2) : null;
        $m30 = $bar30m ? round((float) $bar30m->close - $dayOpen, 2) : null;

        $biasHit = null;
        if ($outlook->bias === 'BULLISH') {
            $biasHit = ($dayMove > 0);
        } elseif ($outlook->bias === 'BEARISH') {
            $biasHit = ($dayMove < 0);
        } else {
            $biasHit = (abs($dayMove) <= 80);
        }

        $outlook->update([
            'day_open' => $dayOpen,
            'day_high' => $dayHigh,
            'day_low' => $dayLow,
            'day_close' => $dayClose,
            'first_15m_move_pts' => $m15,
            'first_30m_move_pts' => $m30,
            'day_move_pts' => $dayMove,
            'bias_hit' => $biasHit,
        ]);

        return $outlook;
    }

    protected function resolvePreviousTradingDate(string $targetDate): ?string
    {
        if (Schema::hasTable('nse_working_days')) {
            $prev = DB::table('nse_working_days')
                ->where('working_date', '<', $targetDate)
                ->orderByDesc('working_date')
                ->value('working_date');
            if ($prev) {
                return (string) $prev;
            }
        }

        if (Schema::hasTable('ohlc_5m_quotes')) {
            $ts = DB::table('ohlc_5m_quotes')
                ->where('instrument_key', 'NSE_INDEX|Nifty 50')
                ->where('ts_at', '<', "{$targetDate} 00:00:00")
                ->orderByDesc('ts')
                ->value('ts_at');
            if ($ts) {
                return substr((string) $ts, 0, 10);
            }
        }

        return null;
    }

    protected function collectLastHourData(?string $prevDate): array
    {
        if (!$prevDate) {
            return ['available' => false];
        }

        $out = [
            'available' => true,
            'date' => $prevDate,
            'prev_close' => null,
            'spot_1430' => null,
            'last_hour_move_pts' => null,
            'stock_bull_wt' => null,
            'stock_bear_wt' => null,
            'oi_diff_pct' => null,
            'of_buy_qty' => 0,
            'of_sell_qty' => 0,
            'of_net_delta' => 0,
            'of_ratio' => 1.0,
            'yd_sup' => null,
            'yd_res' => null,
        ];

        // 1. Spot candles (14:30 to 15:30)
        try {
            $stockRes = $this->stockController->getData(new Request(['date' => $prevDate]))->getData(true);
            $candles = $stockRes['nifty_candles'] ?? [];
            $breadth = $stockRes['breadth_by_time'] ?? [];

            if (!empty($candles)) {
                $lastCandle = end($candles);
                $out['prev_close'] = isset($lastCandle['close']) ? round((float) $lastCandle['close'], 2) : null;
                foreach ($candles as $c) {
                    if (($c['time_str'] ?? '') >= '14:30') {
                        $out['spot_1430'] = round((float) ($c['open'] ?? $c['close']), 2);
                        break;
                    }
                }
                if ($out['prev_close'] !== null && $out['spot_1430'] !== null) {
                    $out['last_hour_move_pts'] = round($out['prev_close'] - $out['spot_1430'], 2);
                }
            }

            if (!empty($breadth)) {
                $bullSum = 0;
                $bearSum = 0;
                $cnt = 0;
                foreach ($breadth as $tStr => $b) {
                    if ($tStr >= '14:30' && $tStr <= '15:30') {
                        $bullSum += (float) ($b['green_weight'] ?? 0);
                        $bearSum += (float) ($b['red_weight'] ?? 0);
                        $cnt++;
                    }
                }
                if ($cnt > 0) {
                    $out['stock_bull_wt'] = round($bullSum / $cnt, 1);
                    $out['stock_bear_wt'] = round($bearSum / $cnt, 1);
                }
            }
        } catch (\Throwable $e) {
            Log::warning("PreMarketOutlook: Failed last-hour stock/spot for {$prevDate}: " . $e->getMessage());
        }

        // 2. Last-Hour Trending OI Skew
        try {
            $expiry = null;
            if (Schema::hasTable('expired_expiries')) {
                $expiry = DB::table('expired_expiries')
                    ->where('underlying_symbol', 'NIFTY')
                    ->where('instrument_type', 'OPT')
                    ->where('expiry_date', '>=', $prevDate)
                    ->orderBy('expiry_date')
                    ->value('expiry_date');
            }
            if (!$expiry && Schema::hasTable('nse_expiries')) {
                $expiry = DB::table('nse_expiries')
                    ->where('trading_symbol', 'NIFTY')
                    ->where('instrument_type', 'OPT')
                    ->where('expiry_date', '>=', $prevDate)
                    ->orderBy('expiry_date')
                    ->value('expiry_date');
            }
            if ($expiry) {
                $toiRes = $this->trendingOiController->getData(new Request([
                    'date' => $prevDate,
                    'expiry' => $expiry,
                    'mode' => 'historical',
                ]));
                $toiData = is_array($toiRes) ? $toiRes : ($toiRes instanceof \Illuminate\Http\JsonResponse ? $toiRes->getData(true) : null);
                $callOi = $toiData['chart']['call_oi'] ?? [];
                $putOi = $toiData['chart']['put_oi'] ?? [];
                if (!empty($callOi) && !empty($putOi)) {
                    $cLast = (float) end($callOi);
                    $pLast = (float) end($putOi);
                    $tot = $cLast + $pLast;
                    if ($tot > 0) {
                        $out['oi_diff_pct'] = round((($pLast - $cLast) / $tot) * 100, 1);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning("PreMarketOutlook: Failed OI skew for {$prevDate}: " . $e->getMessage());
        }

        // 3. Last-Hour 30-Depth Futures Flow (14:30:00 - 15:30:00)
        try {
            if (Schema::hasTable('order_flow_traded_volumes')) {
                $row = DB::table('order_flow_traded_volumes')
                    ->where('trade_date', $prevDate)
                    ->where('symbol', 'NIFTY')
                    ->whereBetween('trade_time', ['14:30:00', '15:30:00'])
                    ->selectRaw("
                        SUM(CASE WHEN side = 'ASK' THEN quantity ELSE 0 END) AS buy_qty,
                        SUM(CASE WHEN side = 'BID' THEN quantity ELSE 0 END) AS sell_qty,
                        SUM(CASE WHEN side = 'ASK' THEN quantity ELSE -quantity END) AS net_delta
                    ")
                    ->first();
                if ($row) {
                    $buy = (int) ($row->buy_qty ?? 0);
                    $sell = (int) ($row->sell_qty ?? 0);
                    $out['of_buy_qty'] = $buy;
                    $out['of_sell_qty'] = $sell;
                    $out['of_net_delta'] = (int) ($row->net_delta ?? 0);
                    $out['of_ratio'] = ($buy >= $sell)
                        ? ($sell > 0 ? round($buy / $sell, 2) : ($buy > 0 ? 9.9 : 1.0))
                        : ($buy > 0 ? round($sell / $buy, 2) : ($sell > 0 ? 9.9 : 1.0));
                }
            }

            if (Schema::hasTable('order_flow_intelligence_snapshots')) {
                $snap = OrderFlowIntelligenceSnapshot::where('trade_date', $prevDate)
                    ->where('symbol', 'NIFTY')
                    ->orderByDesc('id')
                    ->first();
                if ($snap) {
                    $out['yd_sup'] = $snap->td_sup ? (float) $snap->td_sup : ($snap->yd_sup ? (float) $snap->yd_sup : null);
                    $out['yd_res'] = $snap->td_res ? (float) $snap->td_res : ($snap->yd_res ? (float) $snap->yd_res : null);
                }
            }
        } catch (\Throwable $e) {
            Log::warning("PreMarketOutlook: Failed order flow last hour for {$prevDate}: " . $e->getMessage());
        }

        return $out;
    }

    protected function collectPreOpenGapData(string $date, ?float $prevClose): array
    {
        $preopenPrice = null;
        if (Schema::hasTable('ohlc_5m_quotes')) {
            $q = DB::table('ohlc_5m_quotes')
                ->where('instrument_key', 'NSE_INDEX|Nifty 50')
                ->where('ts_at', '>=', "{$date} 09:00:00")
                ->where('ts_at', '<=', "{$date} 09:20:00")
                ->orderBy('ts')
                ->first();
            if ($q && isset($q->open)) {
                $preopenPrice = round((float) $q->open, 2);
            }
        }

        $gapPoints = ($preopenPrice !== null && $prevClose !== null && $prevClose > 0)
            ? round($preopenPrice - $prevClose, 2)
            : null;

        return [
            'available' => $preopenPrice !== null,
            'preopen_price' => $preopenPrice,
            'gap_points' => $gapPoints,
        ];
    }

    protected function collectFiiDiiData(): array
    {
        $token = config('services.upstox.analytics_token');
        if (!$token) {
            return ['available' => false, 'note' => 'Upstox analytics token not configured'];
        }

        $out = [
            'available' => false,
            'date' => null,
            'fii_cash_net' => null,
            'dii_cash_net' => null,
            'fii_idx_fut_net' => null,
            'fii_idx_fut_long_pct' => null,
        ];

        try {
            $client = Http::withToken($token)->acceptJson()->timeout(10);
            $fiiRes = $client->get('https://api.upstox.com/v3/market/fii?data_type=NSE_EQ%7CCASH&data_type=NSE_FO%7CINDEX_FUTURES&interval=1D');
            $diiRes = $client->get('https://api.upstox.com/v3/market/dii?data_type=NSE_EQ%7CCASH&interval=1D');

            if ($fiiRes->successful()) {
                $fiiRows = $fiiRes->json('data', []);
                foreach ($fiiRows as $seg) {
                    $dt = $seg['data_type'] ?? '';
                    $first = $seg['data'][0] ?? null;
                    if (!$first) continue;
                    $out['available'] = true;
                    $out['date'] = $out['date'] ?? ($first['date'] ?? null);
                    $net = (float) ($first['net'] ?? (($first['buy'] ?? 0) - ($first['sell'] ?? 0)));
                    if (str_contains($dt, 'CASH')) {
                        $out['fii_cash_net'] = round($net, 2);
                    } elseif (str_contains($dt, 'INDEX_FUTURES')) {
                        $out['fii_idx_fut_net'] = round($net, 2);
                        $buy = (float) ($first['buy'] ?? 0);
                        $sell = (float) ($first['sell'] ?? 0);
                        if (($buy + $sell) > 0) {
                            $out['fii_idx_fut_long_pct'] = round(($buy / ($buy + $sell)) * 100, 1);
                        }
                    }
                }
            }

            if ($diiRes->successful()) {
                $diiRows = $diiRes->json('data', []);
                $firstDii = $diiRows[0]['data'][0] ?? null;
                if ($firstDii) {
                    $out['available'] = true;
                    $out['dii_cash_net'] = round((float) ($firstDii['net'] ?? (($firstDii['buy'] ?? 0) - ($firstDii['sell'] ?? 0))), 2);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('PreMarketOutlook: FII/DII fetch failed: ' . $e->getMessage());
        }

        return $out;
    }

    protected function collectNewsAndEventsData(string $date): array
    {
        $events = [];
        $highCount = 0;
        $medCount = 0;
        if (Schema::hasTable('market_economic_events')) {
            $evRows = MarketEconomicEvent::where('event_date', $date)
                ->where('importance', '>=', 0)
                ->orderByDesc('importance')
                ->orderBy('event_at')
                ->limit(10)
                ->get();
            foreach ($evRows as $ev) {
                if ((int) $ev->importance === 1) $highCount++;
                else $medCount++;
                $events[] = [
                    'title' => $ev->title,
                    'region' => $ev->region,
                    'importance' => (int) $ev->importance,
                    'importance_label' => $ev->importance_label,
                    'time_ist' => $ev->event_at?->copy()->setTimezone('Asia/Kolkata')->format('h:i A'),
                    'reaction_bias' => $ev->reaction_bias,
                ];
            }
        }

        $bullNews = 0;
        $bearNews = 0;
        $topNews = [];
        if (Schema::hasTable('market_news_items')) {
            $newsRows = MarketNewsItem::orderByDesc('trend_score')
                ->orderByDesc('published_at')
                ->limit(12)
                ->get();
            foreach ($newsRows as $n) {
                $s = strtolower((string) ($n->sentiment ?? 'neutral'));
                if (str_contains($s, 'bull') || str_contains($s, 'pos')) $bullNews++;
                elseif (str_contains($s, 'bear') || str_contains($s, 'neg')) $bearNews++;
                if (count($topNews) < 6) {
                    $topNews[] = [
                        'title' => $n->title,
                        'region' => $n->region,
                        'source' => $n->source,
                        'sentiment' => $n->sentiment ?? 'neutral',
                        'trend_score' => $n->trend_score,
                    ];
                }
            }
        }

        return [
            'high_impact_count' => $highCount,
            'med_impact_count' => $medCount,
            'events' => $events,
            'bull_news_count' => $bullNews,
            'bear_news_count' => $bearNews,
            'top_news' => $topNews,
        ];
    }

    protected function scoreLastHour(array $lh): array
    {
        if (empty($lh['available'])) {
            return ['score' => 0, 'direction' => 'NEUTRAL', 'summary' => 'No previous day data'];
        }
        $pts = 0.0;
        $parts = [];

        $bullWt = (float) ($lh['stock_bull_wt'] ?? 50);
        $bearWt = (float) ($lh['stock_bear_wt'] ?? 50);
        if ($bullWt >= 65) { $pts += 15; $parts[] = "Stk {$bullWt}% Bull"; }
        elseif ($bearWt >= 65) { $pts -= 15; $parts[] = "Stk {$bearWt}% Bear"; }
        else { $parts[] = "Stk Mixed"; }

        $oiDiff = (float) ($lh['oi_diff_pct'] ?? 0);
        if ($oiDiff >= 15) { $pts += 12; $parts[] = "OI +{$oiDiff}% Put Support"; }
        elseif ($oiDiff <= -15) { $pts -= 12; $parts[] = "OI {$oiDiff}% Call Wall"; }

        $delta = (int) ($lh['of_net_delta'] ?? 0);
        if ($delta >= 20000) { $pts += 13; $parts[] = "30D Δ +" . number_format($delta); }
        elseif ($delta <= -20000) { $pts -= 13; $parts[] = "30D Δ " . number_format($delta); }

        $pts = max(-40, min(40, $pts));
        $dir = $pts >= 8 ? 'BULLISH' : ($pts <= -8 ? 'BEARISH' : 'NEUTRAL');
        return ['score' => $pts, 'direction' => $dir, 'summary' => implode(' • ', $parts) ?: 'Balanced close'];
    }

    protected function scorePreOpenGap(array $po): array
    {
        if (empty($po['available']) || $po['gap_points'] === null) {
            return ['score' => 0, 'direction' => 'NEUTRAL', 'summary' => 'Awaiting 09:08–09:15 Pre-Open'];
        }
        $gap = (float) $po['gap_points'];
        $pts = 0.0;
        if ($gap >= 60) $pts = 20;
        elseif ($gap >= 25) $pts = 12;
        elseif ($gap <= -60) $pts = -20;
        elseif ($gap <= -25) $pts = -12;

        $dir = $pts > 0 ? 'BULLISH' : ($pts < 0 ? 'BEARISH' : 'NEUTRAL');
        $sign = $gap >= 0 ? '+' : '';
        return ['score' => $pts, 'direction' => $dir, 'summary' => "Gap {$sign}{$gap} pts vs prev close"];
    }

    protected function scoreFiiDii(array $fd): array
    {
        if (empty($fd['available'])) {
            return ['score' => 0, 'direction' => 'NEUTRAL', 'summary' => 'FII/DII feed unavailable'];
        }
        $pts = 0.0;
        $fiiFut = (float) ($fd['fii_idx_fut_net'] ?? 0);
        $fiiCash = (float) ($fd['fii_cash_net'] ?? 0);
        $diiCash = (float) ($fd['dii_cash_net'] ?? 0);

        if ($fiiFut > 0) $pts += 10;
        elseif ($fiiFut < 0) $pts -= 10;

        if ($fiiCash + $diiCash > 0) $pts += 10;
        elseif ($fiiCash + $diiCash < 0) $pts -= 10;

        $dir = $pts > 0 ? 'BULLISH' : ($pts < 0 ? 'BEARISH' : 'NEUTRAL');
        return [
            'score' => $pts,
            'direction' => $dir,
            'summary' => sprintf('FII Fut: %s | FII Cash: %s | DII: %s', number_format($fiiFut, 0), number_format($fiiCash, 0), number_format($diiCash, 0)),
        ];
    }

    protected function scoreNewsEvents(array $nd): array
    {
        $b = (int) ($nd['bull_news_count'] ?? 0);
        $s = (int) ($nd['bear_news_count'] ?? 0);
        $pts = 0.0;
        if ($b > $s + 1) $pts = 10;
        elseif ($s > $b + 1) $pts = -10;
        $dir = $pts > 0 ? 'BULLISH' : ($pts < 0 ? 'BEARISH' : 'NEUTRAL');
        return [
            'score' => $pts,
            'direction' => $dir,
            'summary' => "{$nd['high_impact_count']} High-Impact Events • News {$b} Bull / {$s} Bear",
        ];
    }

    protected function buildFirstCandlesPlaybook(string $bias, float $score, string $volRegime, array $lh, array $po, array $nd): string
    {
        $sup = !empty($lh['yd_sup']) ? number_format((float) $lh['yd_sup'], 0) : 'Prev Day Low';
        $res = !empty($lh['yd_res']) ? number_format((float) $lh['yd_res'], 0) : 'Prev Day High';
        $volNote = ($volRegime === 'HIGH_EVENT')
            ? 'HIGH EVENT VOLATILITY: Expect wide opening swings — prefer Breakout Confirmation or V2-SCALP with strict SL.'
            : 'Normal volatility regime: Wait for 09:35 structural breadth + V2 30-Depth confirmation.';

        if ($bias === 'BULLISH') {
            return "BULLISH BIAS (Score +{$score}): Watch first 2–3 candles (09:15–09:30) holding above VWAP and YD Support ({$sup}). If V2 Live 30-Depth >= 75 and Stocks >= 70%, look for Bullish continuation toward YD Resistance ({$res}). {$volNote}";
        }
        if ($bias === 'BEARISH') {
            return "BEARISH BIAS (Score {$score}): Watch first 2–3 candles (09:15–09:30) rejecting VWAP or YD Resistance ({$res}). If V2 Live 30-Depth turns Bearish >= 75 and Stocks >= 70% Red, look for Bearish breakdown toward YD Support ({$sup}). {$volNote}";
        }
        return "NEUTRAL / TWO-WAY BIAS (Score {$score}): No strong overnight edge — let the opening range (09:15–09:35) form between {$sup} and {$res}, then follow V1 Structural + V2 30-Depth breakout direction. {$volNote}";
    }
}
