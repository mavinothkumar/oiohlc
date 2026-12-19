<?php

namespace App\Services\OrderFlow;

use App\Models\OrderFlowDomSnapshot1m;
use App\Models\OrderFlowDomSnapshot1mHistory;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Extensible Dual-Index (NIFTY + BANKNIFTY) 30-DOM Confluence & Alert Engine.
 *
 * Designed for deep investigation and live testing:
 *  - Evaluates rolling windows: 5m, 10m, 15m, 30m, 40m, 45m, 50m, ALL (session)
 *  - Incorporates Yesterday Close, Current Day Open, Gap, Intraday Change
 *  - Scores Absorption, Exhaustion, Big Bubbles, Whales, Delta/CVD, OBI, Icebergs/Spoofs
 *  - Generates structured, plain-English alerts with "Why" and "What Caused It"
 *  - Computes forward price reactions (+5m, +15m, +30m) on historical alerts for backtesting
 */
class DualDomConfluenceService
{
    public const WINDOWS = [5, 10, 15, 30, 40, 45, 50, 'ALL'];

    public const DEFAULT_WEIGHTS = [
        'delta'      => 25,
        'obi'        => 15,
        'big_bubble' => 15,
        'whale'      => 15,
        'absorption' => 12,
        'exhaustion' => 8,
        'liquidity'  => 5,
        'mtf_trend'  => 5,
    ];

    public function getAvailableDates(): Collection
    {
        $dates = collect();

        foreach (['order_flow_dom_snapshots_1m', 'order_flow_dom_snapshots_1m_history', 'order_flow_5m_candles', 'order_flow_5m_candles_history'] as $table) {
            if (Schema::hasTable($table)) {
                $dates = $dates->merge(
                    DB::table($table)->distinct()->pluck('trade_date')->map(fn ($d) => Carbon::parse($d)->toDateString())
                );
            }
        }

        return $dates->filter()->unique()->sortDesc()->values();
    }

    public function analyze(string $date, array $customWeights = []): array
    {
        $tradeDate = Carbon::parse($date)->toDateString();
        $weights = $this->normalizeWeights($customWeights);

        $niftyCfg = config('order_flow.symbols.NIFTY', []);
        $bnfCfg = config('order_flow.symbols.BANKNIFTY', []);

        $niftyData = $this->loadSymbolBundle('NIFTY', $tradeDate, $niftyCfg);
        $bnfData = $this->loadSymbolBundle('BANKNIFTY', $tradeDate, $bnfCfg);

        $niftyWindows = $this->computeWindowMatrix($niftyData, $weights);
        $bnfWindows = $this->computeWindowMatrix($bnfData, $weights);

        $niftyCurrent = $this->summarizeLatestSymbol('NIFTY', $niftyData, $niftyWindows);
        $bnfCurrent = $this->summarizeLatestSymbol('BANKNIFTY', $bnfData, $bnfWindows);

        $matchSummary = $this->evaluatePairMatch($niftyCurrent, $bnfCurrent);
        $liveAlerts = $this->generatePointAlerts(
            $niftyData['latest_time'] ?? $bnfData['latest_time'] ?? '--:--',
            $niftyCurrent,
            $bnfCurrent,
            $niftyWindows,
            $bnfWindows
        );

        $timelineAlerts = $this->buildHistoricalAlertTimeline($tradeDate, $niftyData, $bnfData, $weights);

        return [
            'trade_date'      => $tradeDate,
            'generated_at'    => Carbon::now('Asia/Kolkata')->toDateTimeString(),
            'weights'         => $weights,
            'windows_order'   => array_map(fn ($w) => $w === 'ALL' ? 'ALL' : "{$w}m", self::WINDOWS),
            'nifty'           => [
                'symbol'  => 'NIFTY',
                'anchors' => $niftyData['anchors'],
                'counts'  => $niftyData['counts'],
                'current' => $niftyCurrent,
                'windows' => $niftyWindows,
            ],
            'banknifty'       => [
                'symbol'  => 'BANKNIFTY',
                'anchors' => $bnfData['anchors'],
                'counts'  => $bnfData['counts'],
                'current' => $bnfCurrent,
                'windows' => $bnfWindows,
            ],
            'match'           => $matchSummary,
            'current_alerts'  => $liveAlerts,
            'timeline_alerts' => $timelineAlerts,
            'timeline_stats'  => $this->computeAlertStats($timelineAlerts),
        ];
    }

    private function normalizeWeights(array $custom): array
    {
        $merged = [];
        foreach (self::DEFAULT_WEIGHTS as $k => $default) {
            $merged[$k] = isset($custom[$k]) ? max(0, (float) $custom[$k]) : (float) $default;
        }
        $sum = array_sum($merged);
        if ($sum <= 0) {
            return self::DEFAULT_WEIGHTS;
        }
        // Normalize to sum = 100
        $out = [];
        foreach ($merged as $k => $v) {
            $out[$k] = round(($v / $sum) * 100, 1);
        }
        return $out;
    }

    private function loadSymbolBundle(string $symbol, string $tradeDate, array $cfg): array
    {
        $minBubble = (int) ($cfg['min_fomo_qty'] ?? ($symbol === 'BANKNIFTY' ? 840 : 1800));
        $minWhale = (int) ($cfg['min_whale_qty'] ?? ($symbol === 'BANKNIFTY' ? 3600 : 8000));
        $exhaustRangePts = $symbol === 'BANKNIFTY' ? 22.0 : 8.0;

        // 1. 1m DOM Snapshots (live preferred, fallback to history)
        $domRows = OrderFlowDomSnapshot1m::where('symbol', $symbol)
            ->where('trade_date', $tradeDate)
            ->orderBy('minute_time')
            ->get();

        if ($domRows->isEmpty() && Schema::hasTable('order_flow_dom_snapshots_1m_history')) {
            $domRows = OrderFlowDomSnapshot1mHistory::where('symbol', $symbol)
                ->where('trade_date', $tradeDate)
                ->orderBy('minute_time')
                ->get();
        }

        // 2. 5m Candles (deduplicated live + history)
        $candles = collect();
        if (Schema::hasTable('order_flow_5m_candles')) {
            $candles = DB::table('order_flow_5m_candles')
                ->where('symbol', $symbol)
                ->where('trade_date', $tradeDate)
                ->orderBy('window_time')
                ->get();
        }
        if ($candles->isEmpty() && Schema::hasTable('order_flow_5m_candles_history')) {
            $candles = DB::table('order_flow_5m_candles_history')
                ->where('symbol', $symbol)
                ->where('trade_date', $tradeDate)
                ->orderBy('window_time')
                ->get();
        }

        // 3. Raw Traded Volumes (big bubbles & whales fallback / enrichment)
        $trades = collect();
        if (Schema::hasTable('order_flow_traded_volumes')) {
            $trades = DB::table('order_flow_traded_volumes')
                ->where('symbol', $symbol)
                ->where('trade_date', $tradeDate)
                ->orderBy('trade_time')
                ->get(['trade_time', 'side', 'price', 'quantity']);
        }

        // 4. Liquidity Alerts (iceberg / spoof)
        $liqAlerts = collect();
        if (Schema::hasTable('order_flow_liquidity_alerts')) {
            $q = DB::table('order_flow_liquidity_alerts')->where('trade_date', $tradeDate);
            if (Schema::hasColumn('order_flow_liquidity_alerts', 'symbol')) {
                $q->where('symbol', $symbol);
            }
            $liqAlerts = $q->get(['bucket_time', 'alert_time', 'alert_type', 'side', 'price']);
        }
        if ($liqAlerts->isEmpty() && Schema::hasTable('order_flow_liquidity_alerts_history')) {
            $q = DB::table('order_flow_liquidity_alerts_history')->where('trade_date', $tradeDate);
            if (Schema::hasColumn('order_flow_liquidity_alerts_history', 'symbol')) {
                $q->where('symbol', $symbol);
            }
            $liqAlerts = $q->get(['bucket_time', 'alert_time', 'alert_type', 'side', 'price']);
        }

        // Build unified 1-minute series (prefer DOM 1m snapshots; supplement from 5m candles + raw prints)
        $minuteMap = [];

        foreach ($domRows as $r) {
            $m = substr((string) $r->minute_time, 0, 5);
            $minuteMap[$m] = [
                'time'          => $m,
                'ltp'           => (float) $r->ltp,
                'open'          => (float) ($r->open_price ?: $r->ltp),
                'high'          => (float) ($r->high_price ?: $r->ltp),
                'low'           => (float) ($r->low_price ?: $r->ltp),
                'close'         => (float) ($r->close_price ?: $r->ltp),
                'buy_qty'       => (int) $r->min_buy_qty,
                'sell_qty'      => (int) $r->min_sell_qty,
                'net_delta'     => (int) $r->min_net_delta,
                'cvd'           => (int) $r->cvd,
                'big_buy_qty'   => (int) $r->min_big_buy_qty,
                'big_sell_qty'  => (int) $r->min_big_sell_qty,
                'big_buy_cnt'   => (int) $r->min_big_buy_count,
                'big_sell_cnt'  => (int) $r->min_big_sell_count,
                'whale_buy_qty' => (int) $r->min_whale_buy_qty,
                'whale_sell_qty'=> (int) $r->min_whale_sell_qty,
                'obi'           => (float) ($r->obi_ratio ?: 1.0),
                'has_depth'     => ((int) $r->total_bid_depth > 0 && (int) $r->total_ask_depth > 0),
                'iceberg'       => (int) $r->iceberg_count,
                'spoof'         => (int) $r->spoof_count,
                'bear_abs'      => 0,
                'bull_abs'      => 0,
                'wall_signal'   => $r->wall_setup_signal,
            ];
        }

        // Enrich from 5m candles (absorption counts, price fallback when no DOM 1m exists)
        foreach ($candles as $c) {
            $m = substr((string) $c->window_time, 0, 5);
            if (!isset($minuteMap[$m])) {
                $minuteMap[$m] = [
                    'time'          => $m,
                    'ltp'           => (float) $c->close_price,
                    'open'          => (float) $c->open_price,
                    'high'          => (float) $c->high_price,
                    'low'           => (float) $c->low_price,
                    'close'         => (float) $c->close_price,
                    'buy_qty'       => (int) $c->buy_qty,
                    'sell_qty'      => (int) $c->sell_qty,
                    'net_delta'     => (int) $c->net_delta,
                    'cvd'           => (int) $c->cvd,
                    'big_buy_qty'   => 0,
                    'big_sell_qty'  => 0,
                    'big_buy_cnt'   => 0,
                    'big_sell_cnt'  => 0,
                    'whale_buy_qty' => 0,
                    'whale_sell_qty'=> 0,
                    'obi'           => (float) ($c->dominance_ratio ?: 1.0),
                    'has_depth'     => false,
                    'iceberg'       => (int) $c->iceberg_count,
                    'spoof'         => (int) $c->spoof_count,
                    'bear_abs'      => (int) $c->bear_abs_count,
                    'bull_abs'      => (int) $c->bull_abs_count,
                    'wall_signal'   => null,
                ];
            } else {
                $minuteMap[$m]['bear_abs'] += (int) $c->bear_abs_count;
                $minuteMap[$m]['bull_abs'] += (int) $c->bull_abs_count;
                $minuteMap[$m]['iceberg'] = max($minuteMap[$m]['iceberg'], (int) $c->iceberg_count);
                $minuteMap[$m]['spoof'] = max($minuteMap[$m]['spoof'], (int) $c->spoof_count);
            }
        }

        // Enrich big bubbles & whales from raw trade prints where minute snapshot didn't already capture them
        foreach ($trades as $t) {
            $m = substr((string) $t->trade_time, 0, 5);
            $q = (int) $t->quantity;
            if (!isset($minuteMap[$m])) {
                continue;
            }
            if ($q >= $minBubble && $minuteMap[$m]['big_buy_cnt'] + $minuteMap[$m]['big_sell_cnt'] === 0) {
                if ($t->side === 'ASK') {
                    $minuteMap[$m]['big_buy_qty'] += $q;
                    $minuteMap[$m]['big_buy_cnt']++;
                } else {
                    $minuteMap[$m]['big_sell_qty'] += $q;
                    $minuteMap[$m]['big_sell_cnt']++;
                }
            }
            if ($q >= $minWhale && $minuteMap[$m]['whale_buy_qty'] + $minuteMap[$m]['whale_sell_qty'] === 0) {
                if ($t->side === 'ASK') {
                    $minuteMap[$m]['whale_buy_qty'] += $q;
                } else {
                    $minuteMap[$m]['whale_sell_qty'] += $q;
                }
            }
        }

        ksort($minuteMap);
        $series = array_values($minuteMap);

        // Yesterday Close & Today Open anchors
        $anchors = $this->resolveAnchors($symbol, $tradeDate, $series);

        return [
            'symbol'            => $symbol,
            'min_bubble'        => $minBubble,
            'min_whale'         => $minWhale,
            'exhaust_range_pts' => $exhaustRangePts,
            'series'            => $series,
            'latest_time'       => !empty($series) ? end($series)['time'] : null,
            'anchors'           => $anchors,
            'counts'            => [
                'dom_1m'     => $domRows->count(),
                'candles_5m' => $candles->count(),
                'trades'     => $trades->count(),
                'liq_alerts' => $liqAlerts->count(),
            ],
        ];
    }

    private function resolveAnchors(string $symbol, string $tradeDate, array $series): array
    {
        $prevClose = null;
        $todayOpen = !empty($series) ? (float) ($series[0]['open'] ?: $series[0]['ltp']) : null;
        $latestLtp = !empty($series) ? (float) (end($series)['close'] ?: end($series)['ltp']) : null;

        if (Schema::hasTable('index_daily_ohlc')) {
            $like = $symbol === 'BANKNIFTY' ? '%BANK%' : 'NIFTY 50';
            $prevRow = DB::table('index_daily_ohlc')
                ->where(function ($q) use ($symbol, $like) {
                    $q->where('symbol', $symbol)->orWhere('symbol', 'LIKE', $like);
                })
                ->where('trade_date', '<', $tradeDate)
                ->orderByDesc('trade_date')
                ->first();
            if ($prevRow) {
                $prevClose = (float) ($prevRow->close ?? $prevRow->open ?? 0) ?: null;
            }
        }

        // Fallback to previous day's last DOM snapshot / 5m candle close
        if (!$prevClose && Schema::hasTable('order_flow_5m_candles_history')) {
            $prevCloseVal = DB::table('order_flow_5m_candles_history')
                ->where('symbol', $symbol)
                ->where('trade_date', '<', $tradeDate)
                ->orderByDesc('trade_date')
                ->orderByDesc('window_time')
                ->value('close_price');
            $prevClose = $prevCloseVal ? (float) $prevCloseVal : null;
        }

        $gapPts = ($prevClose && $todayOpen) ? round($todayOpen - $prevClose, 2) : null;
        $gapPct = ($prevClose && $todayOpen) ? round((($todayOpen - $prevClose) / $prevClose) * 100, 2) : null;
        $intradayPts = ($todayOpen && $latestLtp) ? round($latestLtp - $todayOpen, 2) : null;
        $intradayPct = ($todayOpen && $latestLtp) ? round((($latestLtp - $todayOpen) / $todayOpen) * 100, 2) : null;

        return [
            'prev_close'   => $prevClose,
            'today_open'   => $todayOpen,
            'latest_ltp'   => $latestLtp,
            'gap_pts'      => $gapPts,
            'gap_pct'      => $gapPct,
            'intraday_pts' => $intradayPts,
            'intraday_pct' => $intradayPct,
        ];
    }

    private function timeToMinutes(string $hhmm): int
    {
        $parts = explode(':', $hhmm);
        return ((int) ($parts[0] ?? 0) * 60) + (int) ($parts[1] ?? 0);
    }

    private function computeWindowMatrix(array $bundle, array $weights, ?string $asOfTime = null): array
    {
        $series = $bundle['series'];
        if (empty($series)) {
            $empty = [];
            foreach (self::WINDOWS as $w) {
                $key = $w === 'ALL' ? 'ALL' : "{$w}m";
                $empty[$key] = $this->emptyWindowStats($key);
            }
            return $empty;
        }

        if ($asOfTime !== null) {
            $series = array_values(array_filter($series, fn ($r) => $r['time'] <= $asOfTime));
        }
        if (empty($series)) {
            $empty = [];
            foreach (self::WINDOWS as $w) {
                $key = $w === 'ALL' ? 'ALL' : "{$w}m";
                $empty[$key] = $this->emptyWindowStats($key);
            }
            return $empty;
        }

        $latestMin = $this->timeToMinutes(end($series)['time']);
        $matrix = [];

        foreach (self::WINDOWS as $w) {
            $key = $w === 'ALL' ? 'ALL' : "{$w}m";
            $slice = ($w === 'ALL')
                ? $series
                : array_values(array_filter($series, fn ($r) => ($latestMin - $this->timeToMinutes($r['time'])) <= $w));

            if (empty($slice)) {
                $matrix[$key] = $this->emptyWindowStats($key);
                continue;
            }

            $buyQty = 0; $sellQty = 0; $netDelta = 0;
            $bigBuyQty = 0; $bigSellQty = 0; $bigBuyCnt = 0; $bigSellCnt = 0;
            $whaleBuyQty = 0; $whaleSellQty = 0;
            $iceberg = 0; $spoof = 0; $bearAbs = 0; $bullAbs = 0;
            $obiSum = 0.0; $obiCnt = 0; $high = null; $low = null;

            foreach ($slice as $row) {
                $buyQty += $row['buy_qty'];
                $sellQty += $row['sell_qty'];
                $netDelta += $row['net_delta'];
                $bigBuyQty += $row['big_buy_qty'];
                $bigSellQty += $row['big_sell_qty'];
                $bigBuyCnt += $row['big_buy_cnt'];
                $bigSellCnt += $row['big_sell_cnt'];
                $whaleBuyQty += $row['whale_buy_qty'];
                $whaleSellQty += $row['whale_sell_qty'];
                $iceberg += $row['iceberg'];
                $spoof += $row['spoof'];
                $bearAbs += $row['bear_abs'];
                $bullAbs += $row['bull_abs'];
                if ($row['obi'] > 0) {
                    $obiSum += $row['obi'];
                    $obiCnt++;
                }
                if ($row['high'] > 0) $high = $high === null ? $row['high'] : max($high, $row['high']);
                if ($row['low'] > 0) $low = $low === null ? $row['low'] : min($low, $row['low']);
            }

            $open = (float) ($slice[0]['open'] ?: $slice[0]['ltp']);
            $close = (float) (end($slice)['close'] ?: end($slice)['ltp']);
            $priceChg = round($close - $open, 2);
            $range = ($high !== null && $low !== null) ? round($high - $low, 2) : 0.0;
            $avgObi = $obiCnt > 0 ? round($obiSum / $obiCnt, 3) : 1.0;

            // Detect Exhaustion (high effort / delta vs tiny price movement)
            $totVol = $buyQty + $sellQty;
            $totBubbles = $bigBuyQty + $bigSellQty;
            $exhaustFlag = 'NONE';
            if (($totVol > 0 || $totBubbles > 0) && $range <= $bundle['exhaust_range_pts'] * max(1, ($w === 'ALL' ? 2 : $w / 15))) {
                if ($netDelta > 0 && $priceChg <= 0) $exhaustFlag = 'BUY_EXHAUSTION';
                elseif ($netDelta < 0 && $priceChg >= 0) $exhaustFlag = 'SELL_EXHAUSTION';
            }

            // Directional Score Calculation (0–100% Bullish / Bearish conviction)
            $bullPts = 0.0; $bearPts = 0.0; $factors = [];

            // Delta
            if ($totVol > 0) {
                $deltaRatio = $netDelta / $totVol; // -1 to +1
                $mag = min(1.0, abs($deltaRatio) * 2.5);
                if ($deltaRatio > 0) {
                    $bullPts += $weights['delta'] * $mag;
                    $factors[] = 'Delta +';
                } elseif ($deltaRatio < 0) {
                    $bearPts += $weights['delta'] * $mag;
                    $factors[] = 'Delta -';
                }
            }

            // OBI
            if ($avgObi >= 1.15) {
                $bullPts += $weights['obi'] * min(1.0, ($avgObi - 1.0) / 0.8);
                $factors[] = "OBI {$avgObi}x";
            } elseif ($avgObi <= 0.85) {
                $bearPts += $weights['obi'] * min(1.0, (1.0 - $avgObi) / 0.5);
                $factors[] = "OBI {$avgObi}x";
            }

            // Big Bubbles
            if ($totBubbles > 0) {
                $bNet = $bigBuyQty - $bigSellQty;
                $bMag = min(1.0, abs($bNet) / $totBubbles);
                if ($bNet > 0) { $bullPts += $weights['big_bubble'] * $bMag; $factors[] = "Bubbles +{$bigBuyCnt}"; }
                elseif ($bNet < 0) { $bearPts += $weights['big_bubble'] * $bMag; $factors[] = "Bubbles -{$bigSellCnt}"; }
            }

            // Whales
            $totWhale = $whaleBuyQty + $whaleSellQty;
            if ($totWhale > 0) {
                $wNet = $whaleBuyQty - $whaleSellQty;
                $wMag = min(1.0, abs($wNet) / $totWhale);
                if ($wNet > 0) { $bullPts += $weights['whale'] * $wMag; $factors[] = 'Whale BUY'; }
                elseif ($wNet < 0) { $bearPts += $weights['whale'] * $wMag; $factors[] = 'Whale SELL'; }
            }

            // Absorption (Bull absorption absorbs sellers → bullish reversal; Bear absorption absorbs buyers → bearish)
            if ($bullAbs > $bearAbs && $bullAbs > 0) {
                $bullPts += $weights['absorption'] * min(1.0, $bullAbs / 3);
                $factors[] = "BullAbs:{$bullAbs}";
            } elseif ($bearAbs > $bullAbs && $bearAbs > 0) {
                $bearPts += $weights['absorption'] * min(1.0, $bearAbs / 3);
                $factors[] = "BearAbs:{$bearAbs}";
            }

            // Exhaustion (contrarian flip)
            if ($exhaustFlag === 'SELL_EXHAUSTION') {
                $bullPts += $weights['exhaustion'];
                $factors[] = 'SellExh';
            } elseif ($exhaustFlag === 'BUY_EXHAUSTION') {
                $bearPts += $weights['exhaustion'];
                $factors[] = 'BuyExh';
            }

            // Price trend confirmation
            if ($priceChg > 0) {
                $bullPts += $weights['mtf_trend'];
            } elseif ($priceChg < 0) {
                $bearPts += $weights['mtf_trend'];
            }

            // Liquidity presence bonus (iceberg > spoof signals real defense)
            if ($iceberg > 0 && $iceberg >= $spoof) {
                if ($priceChg >= 0) $bullPts += $weights['liquidity'] * 0.8;
                else $bearPts += $weights['liquidity'] * 0.8;
            }

            // Normalize active score
            $rawDiff = $bullPts - $bearPts;
            $dominant = $rawDiff > 4 ? 'BULL' : ($rawDiff < -4 ? 'BEAR' : 'NEUTRAL');
            $scorePct = (int) min(100, max(0, round(max($bullPts, $bearPts) / max(1, array_sum($weights)) * 100 * 1.15)));

            $matrix[$key] = [
                'window'          => $key,
                'samples'         => count($slice),
                'open'            => $open,
                'close'           => $close,
                'price_chg'       => $priceChg,
                'range'           => $range,
                'buy_qty'         => $buyQty,
                'sell_qty'        => $sellQty,
                'net_delta'       => $netDelta,
                'big_buy_qty'     => $bigBuyQty,
                'big_sell_qty'    => $bigSellQty,
                'big_buy_cnt'     => $bigBuyCnt,
                'big_sell_cnt'    => $bigSellCnt,
                'whale_buy_qty'   => $whaleBuyQty,
                'whale_sell_qty'  => $whaleSellQty,
                'avg_obi'         => $avgObi,
                'iceberg'         => $iceberg,
                'spoof'           => $spoof,
                'bull_abs'        => $bullAbs,
                'bear_abs'        => $bearAbs,
                'exhaustion'      => $exhaustFlag,
                'bias'            => $dominant,
                'score_pct'       => $scorePct,
                'bull_pts'        => round($bullPts, 1),
                'bear_pts'        => round($bearPts, 1),
                'factors'         => $factors,
            ];
        }

        return $matrix;
    }

    private function emptyWindowStats(string $key): array
    {
        return [
            'window' => $key, 'samples' => 0, 'open' => 0, 'close' => 0, 'price_chg' => 0, 'range' => 0,
            'buy_qty' => 0, 'sell_qty' => 0, 'net_delta' => 0,
            'big_buy_qty' => 0, 'big_sell_qty' => 0, 'big_buy_cnt' => 0, 'big_sell_cnt' => 0,
            'whale_buy_qty' => 0, 'whale_sell_qty' => 0, 'avg_obi' => 1.0,
            'iceberg' => 0, 'spoof' => 0, 'bull_abs' => 0, 'bear_abs' => 0,
            'exhaustion' => 'NONE', 'bias' => 'NEUTRAL', 'score_pct' => 0,
            'bull_pts' => 0, 'bear_pts' => 0, 'factors' => [],
        ];
    }

    private function summarizeLatestSymbol(string $symbol, array $bundle, array $windows): array
    {
        $weightsByTf = ['5m' => 0.14, '10m' => 0.14, '15m' => 0.16, '30m' => 0.16, '40m' => 0.10, '45m' => 0.10, '50m' => 0.08, 'ALL' => 0.12];
        $bullW = 0.0; $bearW = 0.0; $scoreW = 0.0; $wSum = 0.0;
        $alignedCount = 0; $totalActive = 0;

        foreach ($weightsByTf as $tf => $wt) {
            $w = $windows[$tf] ?? null;
            if (!$w || $w['samples'] === 0) continue;
            $wSum += $wt;
            $scoreW += $w['score_pct'] * $wt;
            if ($w['bias'] === 'BULL') $bullW += $wt;
            elseif ($w['bias'] === 'BEAR') $bearW += $wt;
            $totalActive++;
        }

        if ($wSum <= 0) {
            return [
                'symbol' => $symbol, 'has_data' => false, 'score_pct' => 0, 'bias' => 'NEUTRAL',
                'aligned_windows' => 0, 'total_windows' => 0, 'latest_ltp' => $bundle['anchors']['latest_ltp'],
            ];
        }

        $bias = $bullW > $bearW * 1.15 ? 'BULL' : ($bearW > $bullW * 1.15 ? 'BEAR' : 'NEUTRAL');
        foreach ($weightsByTf as $tf => $wt) {
            $w = $windows[$tf] ?? null;
            if ($w && $w['samples'] > 0 && $w['bias'] === $bias && $bias !== 'NEUTRAL') {
                $alignedCount++;
            }
        }

        return [
            'symbol'          => $symbol,
            'has_data'        => true,
            'score_pct'       => (int) round($scoreW / $wSum),
            'bias'            => $bias,
            'aligned_windows' => $alignedCount,
            'total_windows'   => $totalActive,
            'latest_ltp'      => $bundle['anchors']['latest_ltp'],
        ];
    }

    private function evaluatePairMatch(array $n, array $b): array
    {
        if (!$n['has_data'] && !$b['has_data']) {
            return ['tier' => 'NO_DATA', 'label' => 'No Data Yet', 'combined_score' => 0, 'direction' => 'NEUTRAL', 'color' => 'slate'];
        }
        if ($n['has_data'] && !$b['has_data']) {
            $tier = $n['score_pct'] >= 80 ? 'SINGLE_STRONG' : 'SINGLE_ONLY';
            return [
                'tier' => $tier,
                'label' => "NIFTY Only ({$n['score_pct']}% {$n['bias']})",
                'combined_score' => $n['score_pct'],
                'direction' => $n['bias'],
                'color' => $n['bias'] === 'BULL' ? 'emerald' : ($n['bias'] === 'BEAR' ? 'rose' : 'slate'),
            ];
        }
        if (!$n['has_data'] && $b['has_data']) {
            return [
                'tier' => 'SINGLE_ONLY',
                'label' => "BNF Only ({$b['score_pct']}% {$b['bias']})",
                'combined_score' => $b['score_pct'],
                'direction' => $b['bias'],
                'color' => 'indigo',
            ];
        }

        $ns = $n['score_pct']; $bs = $b['score_pct'];
        $sameSide = ($n['bias'] !== 'NEUTRAL' && $n['bias'] === $b['bias']);
        $opposite = ($n['bias'] !== 'NEUTRAL' && $b['bias'] !== 'NEUTRAL' && $n['bias'] !== $b['bias']);
        $combined = (int) round(($ns * 0.55) + ($bs * 0.45));

        if ($sameSide && $ns >= 80 && $bs >= 80) {
            return ['tier' => 'A_PLUS_GOLD', 'label' => 'A+ GOLD DUAL MATCH (≥80% BOTH)', 'combined_score' => $combined, 'direction' => $n['bias'], 'color' => 'emerald'];
        }
        if ($sameSide && (($ns >= 85 && $bs >= 55) || ($bs >= 85 && $ns >= 55) || $combined >= 72)) {
            return ['tier' => 'A_HIGH', 'label' => 'A HIGH CONFLUENCE (Leader + Confirm)', 'combined_score' => $combined, 'direction' => $n['bias'], 'color' => 'cyan'];
        }
        if ($opposite && ($ns >= 60 || $bs >= 60)) {
            return ['tier' => 'DIVERGENCE', 'label' => 'DIVERGENCE / TRAP WARNING', 'combined_score' => $combined, 'direction' => 'DIVERGE', 'color' => 'amber'];
        }
        if ($sameSide && $combined >= 50) {
            return ['tier' => 'B_WATCH', 'label' => 'B WATCHLIST ALIGNMENT', 'combined_score' => $combined, 'direction' => $n['bias'], 'color' => 'indigo'];
        }

        return ['tier' => 'NEUTRAL', 'label' => 'Neutral / Range Chop', 'combined_score' => $combined, 'direction' => 'NEUTRAL', 'color' => 'slate'];
    }

    private function generatePointAlerts(string $time, array $n, array $b, array $nw, array $bw): array
    {
        $alerts = [];
        $match = $this->evaluatePairMatch($n, $b);

        if ($match['tier'] === 'A_PLUS_GOLD') {
            $dirLabel = $match['direction'] === 'BULL' ? 'LONG / CALLS' : 'SHORT / PUTS';
            $alerts[] = [
                'time' => $time,
                'type' => 'DUAL_A_PLUS',
                'tier' => 'A+ GOLD',
                'direction' => $match['direction'],
                'title' => "🏆 A+ GOLD {$dirLabel}: NIFTY {$n['score_pct']}% + BNF {$b['score_pct']}%",
                'why' => "Both NIFTY 50 and BANK NIFTY are showing ≥80% institutional agreement in the {$match['direction']} direction across multiple rolling windows.",
                'causes' => array_values(array_unique(array_merge($nw['15m']['factors'] ?? [], $bw['15m']['factors'] ?? []))),
                'playbook' => $match['direction'] === 'BULL'
                    ? 'High-conviction bullish setup. Look for pullback hold above 5m/15m demand with ATM CE or Bull Put Spread.'
                    : 'High-conviction bearish setup. Look for failed bounce below 5m/15m supply with ATM PE or Bear Call Spread.',
            ];
        } elseif ($match['tier'] === 'A_HIGH') {
            $leader = $n['score_pct'] >= $b['score_pct'] ? "NIFTY ({$n['score_pct']}%)" : "BANK NIFTY ({$b['score_pct']}%)";
            $follower = $n['score_pct'] >= $b['score_pct'] ? "BANK NIFTY ({$b['score_pct']}%)" : "NIFTY ({$n['score_pct']}%)";
            $alerts[] = [
                'time' => $time,
                'type' => 'LEADER_CONFIRM',
                'tier' => 'A HIGH',
                'direction' => $match['direction'],
                'title' => "⚡ A HIGH {$match['direction']}: {$leader} leading, {$follower} confirming",
                'why' => "{$leader} is driving directional flow strongly while {$follower} confirms in the same direction (e.g. 100%/60% pattern).",
                'causes' => array_values(array_unique(array_merge($nw['10m']['factors'] ?? [], $bw['10m']['factors'] ?? []))),
                'playbook' => 'Strong directional edge. Best entry once the follower crosses 65%+ or holds above its 5m open.',
            ];
        } elseif ($match['tier'] === 'DIVERGENCE') {
            $alerts[] = [
                'time' => $time,
                'type' => 'DIVERGENCE',
                'tier' => 'CAUTION',
                'direction' => 'DIVERGE',
                'title' => "⚠️ DIVERGENCE: NIFTY {$n['bias']} ({$n['score_pct']}%) vs BNF {$b['bias']} ({$b['score_pct']}%)",
                'why' => 'The two indices are pulling in opposite directions — classic sign of sector rotation, trap, or range chop.',
                'causes' => [
                    "NIFTY 15m Δ: " . number_format($nw['15m']['net_delta'] ?? 0),
                    "BNF 15m Δ: " . number_format($bw['15m']['net_delta'] ?? 0),
                ],
                'playbook' => 'Reduce size or wait for the lagging index to flip into alignment before entering.',
            ];
        }

        // Window Shift Alerts (5m flips sharply against 30m/45m/50m)
        foreach ([['NIFTY', $nw], ['BANKNIFTY', $bw]] as [$sym, $wm]) {
            $s5 = $wm['5m'] ?? null; $s30 = $wm['30m'] ?? null; $s45 = $wm['45m'] ?? null;
            if ($s5 && $s30 && $s5['samples'] > 0 && $s30['samples'] > 0) {
                if ($s5['bias'] !== 'NEUTRAL' && $s30['bias'] !== 'NEUTRAL' && $s5['bias'] !== $s30['bias'] && $s5['score_pct'] >= 55) {
                    $alerts[] = [
                        'time' => $time,
                        'type' => 'WINDOW_SHIFT',
                        'tier' => 'SHIFT',
                        'direction' => $s5['bias'],
                        'title' => "🔄 {$sym} 5m Flip ({$s5['bias']} {$s5['score_pct']}%) vs 30m ({$s30['bias']} {$s30['score_pct']}%)",
                        'why' => "Short-term order flow in {$sym} just reversed against the 30m/45m trend ({$s45['bias']}). Early reversal or shakeout warning.",
                        'causes' => $s5['factors'] ?: ['5m Delta Shift'],
                        'playbook' => 'Monitor whether 10m confirms the flip; avoid chasing the old trend blindly.',
                    ];
                }
            }

            // Absorption / Exhaustion Alert
            $s15 = $wm['15m'] ?? null;
            if ($s15 && ($s15['exhaustion'] !== 'NONE' || $s15['bull_abs'] >= 2 || $s15['bear_abs'] >= 2)) {
                $absType = $s15['bull_abs'] >= $s15['bear_abs'] ? 'BULL' : 'BEAR';
                $alerts[] = [
                    'time' => $time,
                    'type' => 'ABSORPTION_EXHAUSTION',
                    'tier' => 'FLOW',
                    'direction' => $s15['exhaustion'] === 'SELL_EXHAUSTION' ? 'BULL' : ($s15['exhaustion'] === 'BUY_EXHAUSTION' ? 'BEAR' : $absType),
                    'title' => "🧽 {$sym} Absorption / Exhaustion ({$s15['exhaustion']})",
                    'why' => "Heavy aggressive volume in {$sym} over the last 15m produced limited price follow-through — passive institutions absorbing flow.",
                    'causes' => [
                        "BullAbs: {$s15['bull_abs']} · BearAbs: {$s15['bear_abs']}",
                        "15m Δ: " . number_format($s15['net_delta']) . " · Move: {$s15['price_chg']} pts",
                    ],
                    'playbook' => 'Wait for a confirming 5m displacement candle away from the absorbed zone.',
                ];
            }
        }

        return $alerts;
    }

    private function buildHistoricalAlertTimeline(string $tradeDate, array $niftyData, array $bnfData, array $weights): array
    {
        $allTimes = collect(array_column($niftyData['series'], 'time'))
            ->merge(array_column($bnfData['series'], 'time'))
            ->unique()->sort()->values();

        if ($allTimes->isEmpty()) {
            return [];
        }

        // Sample every 5 minutes across the session for fast, crisp timeline evaluation
        $sampleTimes = $allTimes->filter(function ($t) {
            $m = (int) substr($t, 3, 2);
            return $m % 5 === 0;
        })->values();

        $niftyByTime = collect($niftyData['series'])->keyBy('time');
        $bnfByTime = collect($bnfData['series'])->keyBy('time');

        $timeline = [];
        $lastTierKey = null;

        foreach ($sampleTimes as $t) {
            $nw = $this->computeWindowMatrix($niftyData, $weights, $t);
            $bw = $this->computeWindowMatrix($bnfData, $weights, $t);
            $nCur = $this->summarizeLatestSymbol('NIFTY', $niftyData, $nw);
            $bCur = $this->summarizeLatestSymbol('BANKNIFTY', $bnfData, $bw);

            // Override latest_ltp with price at time $t
            $nLtp = isset($niftyByTime[$t]) ? (float) $niftyByTime[$t]['close'] : null;
            $bLtp = isset($bnfByTime[$t]) ? (float) $bnfByTime[$t]['close'] : null;

            $match = $this->evaluatePairMatch($nCur, $bCur);
            $tierKey = $match['tier'] . '_' . $match['direction'];

            // Record whenever notable or when regime changes
            $isNotable = in_array($match['tier'], ['A_PLUS_GOLD', 'A_HIGH', 'DIVERGENCE', 'SINGLE_STRONG'], true);
            if ($isNotable || $tierKey !== $lastTierKey) {
                $lastTierKey = $tierKey;
                $fwd = $this->computeForwardMove($niftyByTime, $t, $nLtp);
                $timeline[] = [
                    'time'          => $t,
                    'tier'          => $match['tier'],
                    'label'         => $match['label'],
                    'direction'     => $match['direction'],
                    'combined'      => $match['combined_score'],
                    'nifty_score'   => $nCur['score_pct'],
                    'nifty_bias'    => $nCur['bias'],
                    'nifty_ltp'     => $nLtp,
                    'bnf_score'     => $bCur['score_pct'],
                    'bnf_bias'      => $bCur['bias'],
                    'bnf_ltp'       => $bLtp,
                    'fwd_5m'        => $fwd['5m'],
                    'fwd_15m'       => $fwd['15m'],
                    'fwd_30m'       => $fwd['30m'],
                ];
            }
        }

        return array_reverse($timeline); // newest first
    }

    private function computeForwardMove(Collection $priceMap, string $fromTime, ?float $basePrice): array
    {
        $out = ['5m' => null, '15m' => null, '30m' => null];
        if (!$basePrice || $basePrice <= 0) return $out;
        $baseMin = $this->timeToMinutes($fromTime);

        foreach ([5 => '5m', 15 => '15m', 30 => '30m'] as $offset => $label) {
            $targetMin = $baseMin + $offset;
            $hh = str_pad((string) intdiv($targetMin, 60), 2, '0', STR_PAD_LEFT);
            $mm = str_pad((string) ($targetMin % 60), 2, '0', STR_PAD_LEFT);
            $tKey = "{$hh}:{$mm}";
            if ($priceMap->has($tKey)) {
                $p = (float) ($priceMap->get($tKey)['close'] ?: $priceMap->get($tKey)['ltp']);
                if ($p > 0) $out[$label] = round($p - $basePrice, 2);
            }
        }

        return $out;
    }

    private function computeAlertStats(array $timeline): array
    {
        $stats = ['total' => count($timeline), 'a_plus' => 0, 'a_high' => 0, 'divergence' => 0, 'single_strong' => 0];
        foreach ($timeline as $item) {
            if ($item['tier'] === 'A_PLUS_GOLD') $stats['a_plus']++;
            elseif ($item['tier'] === 'A_HIGH') $stats['a_high']++;
            elseif ($item['tier'] === 'DIVERGENCE') $stats['divergence']++;
            elseif ($item['tier'] === 'SINGLE_STRONG') $stats['single_strong']++;
        }
        return $stats;
    }
}
