<?php

namespace App\Services\OrderFlow;

use App\Models\OrderFlowDomSnapshot1m;
use App\Models\OrderFlowDomSnapshot1mHistory;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * High-performance modular data service for Bank Nifty MTF V2.
 * Combines:
 *  - Historical & live FUT/INDEX 5m OHLC candles (ohlc_5m_quotes + order_flow_traded_volumes + DOM 1m)
 *  - Top-5 Δ So Far (+ / -), VP Shape (P / b / D / Thin Trend), POC Walls
 *  - Developing A+ Absorption, Traps, Exhaustion, Flow Bubbles, Split Intent, Heat, HA, Footprint
 *  - Trending OI & Sentiment (oi_5m_summary — 1+ month already in DB!)
 *  - Top-8 OI Slots & Top-8 Strike Activity (option_chains_history / oi_5m_summary)
 *  - Options Flow Breadth (ATM ± 8 CE/PE) & Bank Nifty 12-Stock Weightage Breadth
 */
class BankNiftyChartDataService
{
    public const BNF_STOCK_WEIGHTS = [
        'HDFCBANK'   => 29.0,
        'ICICIBANK'  => 24.0,
        'SBIN'       => 10.5,
        'KOTAKBANK'  => 9.0,
        'AXISBANK'   => 9.0,
        'INDUSINDBK' => 5.5,
        'BANKBARODA' => 3.0,
        'FEDERALBNK' => 2.5,
        'PNB'        => 2.2,
        'IDFCFIRSTB' => 2.0,
        'AUBANK'     => 1.8,
        'BANDHANBNK' => 1.5,
    ];

    public function getAvailableDates(string $symbol = 'BANKNIFTY'): Collection
    {
        $symbol = in_array(strtoupper($symbol), ['BANKNIFTY', 'NIFTY'], true) ? strtoupper($symbol) : 'BANKNIFTY';
        $dates = collect();

        if (Schema::hasTable('oi_5m_summary')) {
            $dates = $dates->merge(
                DB::table('oi_5m_summary')->where('symbol', $symbol)->distinct()
                    ->orderByDesc('trade_date')->limit(45)->pluck('trade_date')
                    ->map(fn ($d) => Carbon::parse($d)->toDateString())
            );
        }

        foreach ([
            'order_flow_dom_snapshots_1m',
            'order_flow_dom_snapshots_1m_history',
            'order_flow_5m_candles',
            'order_flow_5m_candles_history',
            'order_flow_traded_volumes',
        ] as $tbl) {
            if (Schema::hasTable($tbl)) {
                $dates = $dates->merge(
                    DB::table($tbl)->where('symbol', $symbol)->distinct()
                        ->orderByDesc('trade_date')->limit(30)->pluck('trade_date')
                        ->map(fn ($d) => Carbon::parse($d)->toDateString())
                );
            }
        }

        return $dates->filter()->unique()->sortDesc()->values();
    }

    public function buildChartPayload(string $symbol, string $date, string $tf = '5m', int $fpStep = 0, ?string $upToTime = null): array
    {
        $symbol = in_array(strtoupper($symbol), ['BANKNIFTY', 'NIFTY'], true) ? strtoupper($symbol) : 'BANKNIFTY';
        $tradeDate = Carbon::parse($date)->toDateString();
        $tfMin = match ($tf) {
            '1m'    => 1,
            '15m'   => 15,
            default => 5,
        };

        $cfg = config("order_flow.symbols.{$symbol}", []);
        $minBubble = (int) ($cfg['min_fomo_qty'] ?? ($symbol === 'BANKNIFTY' ? 840 : 1800));
        $minWhale = (int) ($cfg['min_whale_qty'] ?? ($symbol === 'BANKNIFTY' ? 3600 : 8000));
        $step = $fpStep > 0 ? $fpStep : ($symbol === 'BANKNIFTY' ? 20 : 5);
        $exhaustRange = $symbol === 'BANKNIFTY' ? 28.0 : 9.0;

        $bucketOf = function (string $timeStr) use ($tfMin): string {
            $parts = explode(':', $timeStr);
            $mins = ((int) ($parts[0] ?? 0) * 60) + (int) ($parts[1] ?? 0);
            $b = intdiv($mins, $tfMin) * $tfMin;
            return sprintf('%02d:%02d', intdiv($b, 60), $b % 60);
        };

        // 1. Live raw trade prints (order_flow_traded_volumes)
        $trades = DB::table('order_flow_traded_volumes')
            ->where('symbol', $symbol)
            ->where('trade_date', $tradeDate)
            ->orderBy('trade_time')
            ->get(['trade_time', 'side', 'price', 'quantity']);

        $dataSource = $trades->isNotEmpty() ? 'LIVE_ORDER_FLOW' : 'OHLC_5M_HISTORY';
        $buckets = [];
        $vpMap = [];

        foreach ($trades as $t) {
            $bk = $bucketOf((string) $t->trade_time);
            $p = (float) $t->price;
            $q = (int) $t->quantity;
            if ($p <= 0 || $q <= 0) continue;

            $isBuy = ($t->side === 'ASK');
            $fpLevel = (string) (round($p / $step) * $step);

            if (!isset($buckets[$bk])) {
                $buckets[$bk] = [
                    'time' => $bk, 'open' => $p, 'high' => $p, 'low' => $p, 'close' => $p,
                    'buy_qty' => 0, 'sell_qty' => 0, 'buy_trades' => 0, 'sell_trades' => 0,
                    'big_buy_cnt' => 0, 'big_sell_cnt' => 0, 'big_buy_qty' => 0, 'big_sell_qty' => 0,
                    'whale_buy_qty' => 0, 'whale_sell_qty' => 0,
                    'iceberg' => 0, 'spoof' => 0, 'obi_sum' => 0.0, 'obi_cnt' => 0,
                    'footprint' => [],
                ];
            }
            $b = &$buckets[$bk];
            $b['high'] = max($b['high'], $p);
            $b['low'] = min($b['low'], $p);
            $b['close'] = $p;
            if ($isBuy) {
                $b['buy_qty'] += $q; $b['buy_trades']++;
                if ($q >= $minBubble) { $b['big_buy_cnt']++; $b['big_buy_qty'] += $q; }
                if ($q >= $minWhale) { $b['whale_buy_qty'] += $q; }
            } else {
                $b['sell_qty'] += $q; $b['sell_trades']++;
                if ($q >= $minBubble) { $b['big_sell_cnt']++; $b['big_sell_qty'] += $q; }
                if ($q >= $minWhale) { $b['whale_sell_qty'] += $q; }
            }
            if (!isset($b['footprint'][$fpLevel])) $b['footprint'][$fpLevel] = ['p' => (float) $fpLevel, 'b' => 0, 's' => 0];
            if ($isBuy) $b['footprint'][$fpLevel]['b'] += $q; else $b['footprint'][$fpLevel]['s'] += $q;
            $vpMap[$fpLevel] = ($vpMap[$fpLevel] ?? 0) + $q;
            unset($b);
        }

        // 2. If no live prints yet (e.g. historical Bank Nifty dates), fall back to REAL FUT/INDEX candles from ohlc_5m_quotes (load 2 days: previous trading day + selected date!)
        if (empty($buckets) && Schema::hasTable('ohlc_5m_quotes')) {
            $prevDate = DB::table('ohlc_5m_quotes')
                ->where('trading_symbol', 'LIKE', "%{$symbol}%")
                ->where('instrument_type', 'FUT')
                ->where('ts_at', '<', "{$tradeDate} 00:00:00")
                ->orderByDesc('ts_at')
                ->value('ts_at');
            $startDate = $prevDate ? substr((string) $prevDate, 0, 10) : $tradeDate;

            $ohlcRows = DB::table('ohlc_5m_quotes')
                ->where(function ($q) use ($symbol) {
                    $q->where('trading_symbol', 'LIKE', "%{$symbol}%");
                })
                ->where('instrument_type', 'FUT')
                ->whereBetween('ts_at', ["{$startDate} 09:15:00", "{$tradeDate} 15:35:00"])
                ->orderBy('ts_at')
                ->get(['ts_at', 'open', 'high', 'low', 'close', 'volume']);

            if ($ohlcRows->isEmpty()) {
                $idxMatch = $symbol === 'BANKNIFTY' ? '%Nifty Bank%' : '%Nifty 50%';
                $prevIdxDate = DB::table('ohlc_5m_quotes')
                    ->where('instrument_type', 'INDEX')
                    ->where(function ($q) use ($symbol, $idxMatch) {
                        $q->where('instrument_key', 'LIKE', $idxMatch)
                          ->orWhere('trading_symbol', $symbol);
                    })
                    ->where('ts_at', '<', "{$tradeDate} 00:00:00")
                    ->orderByDesc('ts_at')
                    ->value('ts_at');
                $startIdxDate = $prevIdxDate ? substr((string) $prevIdxDate, 0, 10) : $tradeDate;

                $ohlcRows = DB::table('ohlc_5m_quotes')
                    ->where('instrument_type', 'INDEX')
                    ->where(function ($q) use ($symbol, $idxMatch) {
                        $q->where('instrument_key', 'LIKE', $idxMatch)
                          ->orWhere('trading_symbol', $symbol);
                    })
                    ->whereBetween('ts_at', ["{$startIdxDate} 09:15:00", "{$tradeDate} 15:35:00"])
                    ->orderBy('ts_at')
                    ->get(['ts_at', 'open', 'high', 'low', 'close', 'volume']);
            }

            foreach ($ohlcRows as $row) {
                $dStr = substr((string) $row->ts_at, 0, 10);
                $timeStr = substr((string) $row->ts_at, 11, 5);
                $bk = $dStr . ' ' . $bucketOf($timeStr);
                $o = (float) $row->open; $h = (float) $row->high; $l = (float) $row->low; $c = (float) $row->close;
                $vol = max(0, (int) ($row->volume ?? 0));
                if ($o <= 0 || $c <= 0) continue;

                // Estimate directional split from candle close location in range (for Heat/Split visual when no tick feed)
                $rng = max(0.01, $h - $l);
                $buyFrac = min(0.92, max(0.08, ($c - $l) / $rng));
                $bQty = (int) round($vol * $buyFrac);
                $sQty = max(0, $vol - $bQty);

                if (!isset($buckets[$bk])) {
                    $buckets[$bk] = [
                        'date' => $dStr, 'time' => $bucketOf($timeStr), 'open' => $o, 'high' => $h, 'low' => $l, 'close' => $c,
                        'buy_qty' => $bQty, 'sell_qty' => $sQty, 'buy_trades' => 0, 'sell_trades' => 0,
                        'big_buy_cnt' => 0, 'big_sell_cnt' => 0, 'big_buy_qty' => 0, 'big_sell_qty' => 0,
                        'whale_buy_qty' => 0, 'whale_sell_qty' => 0,
                        'iceberg' => 0, 'spoof' => 0, 'obi_sum' => 1.0, 'obi_cnt' => 1,
                        'footprint' => [],
                    ];
                } else {
                    $buckets[$bk]['high'] = max($buckets[$bk]['high'], $h);
                    $buckets[$bk]['low'] = min($buckets[$bk]['low'], $l);
                    $buckets[$bk]['close'] = $c;
                    $buckets[$bk]['buy_qty'] += $bQty;
                    $buckets[$bk]['sell_qty'] += $sQty;
                }

                // Compute VP Shape & POC from selected day only
                if ($dStr === $tradeDate) {
                    $fpLevel = (string) (round((($h + $l + $c) / 3) / $step) * $step);
                    $vpMap[$fpLevel] = ($vpMap[$fpLevel] ?? 0) + max(1, $vol);
                }
            }
        }

        // 3. Supplement OBI/icebergs/spoofs from 1m DOM snapshots
        $domRows = OrderFlowDomSnapshot1m::where('symbol', $symbol)
            ->where('trade_date', $tradeDate)
            ->orderBy('minute_time')
            ->get(['minute_time', 'obi_ratio', 'iceberg_count', 'spoof_count']);
        if ($domRows->isEmpty() && Schema::hasTable('order_flow_dom_snapshots_1m_history')) {
            $domRows = OrderFlowDomSnapshot1mHistory::where('symbol', $symbol)
                ->where('trade_date', $tradeDate)
                ->orderBy('minute_time')
                ->get(['minute_time', 'obi_ratio', 'iceberg_count', 'spoof_count']);
        }
        foreach ($domRows as $r) {
            $bk = $bucketOf((string) $r->minute_time);
            if (!isset($buckets[$bk])) continue;
            $buckets[$bk]['obi_sum'] += (float) ($r->obi_ratio ?: 1.0);
            $buckets[$bk]['obi_cnt']++;
            $buckets[$bk]['iceberg'] = max($buckets[$bk]['iceberg'], (int) $r->iceberg_count);
            $buckets[$bk]['spoof'] = max($buckets[$bk]['spoof'], (int) $r->spoof_count);
        }

        ksort($buckets);

        // Compute Heikin Ashi, VWAP, Heat, Grades, Top-5 Δ So Far
        $candles = [];
        $alerts = [];
        $maxVol = max(1, ...array_map(fn ($x) => $x['buy_qty'] + $x['sell_qty'], array_values($buckets) ?: [['buy_qty' => 0, 'sell_qty' => 0]]));
        $cumPv = 0.0; $cumVol = 0.0; $cvd = 0;
        $prevHaO = null; $prevHaC = null;
        $posDeltas = []; $negDeltas = [];

        foreach ($buckets as $b) {
            $vol = $b['buy_qty'] + $b['sell_qty'];
            $delta = $b['buy_qty'] - $b['sell_qty'];
            $cvd += $delta;
            $typ = ($b['high'] + $b['low'] + $b['close']) / 3;
            $cumPv += $typ * max(1, $vol);
            $cumVol += max(1, $vol);
            $vwap = round($cumPv / $cumVol, 2);

            $haC = ($b['open'] + $b['high'] + $b['low'] + $b['close']) / 4;
            $haO = $prevHaO === null ? (($b['open'] + $b['close']) / 2) : (($prevHaO + $prevHaC) / 2);
            $haH = max($b['high'], $haO, $haC);
            $haL = min($b['low'], $haO, $haC);
            $prevHaO = $haO; $prevHaC = $haC;

            $range = max(0.01, $b['high'] - $b['low']);
            $body = abs($b['close'] - $b['open']);
            $chg = $b['close'] - $b['open'];
            $upperWick = $b['high'] - max($b['open'], $b['close']);
            $lowerWick = min($b['open'], $b['close']) - $b['low'];
            $buyRatio = $vol > 0 ? round($b['buy_qty'] / $vol, 3) : 0.5;
            $heat = round(min(1.0, $vol / $maxVol), 3);

            if ($delta > 0) $posDeltas[] = ['time' => $b['time'], 'delta' => $delta, 'vol' => $vol];
            elseif ($delta < 0) $negDeltas[] = ['time' => $b['time'], 'delta' => $delta, 'vol' => $vol];

            $grade = null; $badge = null; $reason = null;
            if ($vol >= $maxVol * 0.45 && $delta > 0 && ($chg <= 0 || $upperWick > $body * 1.4)) {
                $grade = ($vol >= $maxVol * 0.65 || $b['big_buy_cnt'] >= 2 || $b['iceberg'] > 0) ? 'A+' : 'A';
                $badge = 'BEAR_ABS';
                $reason = "Heavy buying (+{$delta} Δ) absorbed near {$b['high']} with weak close/wick.";
            } elseif ($vol >= $maxVol * 0.45 && $delta < 0 && ($chg >= 0 || $lowerWick > $body * 1.4)) {
                $grade = ($vol >= $maxVol * 0.65 || $b['big_sell_cnt'] >= 2 || $b['iceberg'] > 0) ? 'A+' : 'A';
                $badge = 'BULL_ABS';
                $reason = "Heavy selling ({$delta} Δ) absorbed near {$b['low']} with strong close/wick.";
            } elseif ($b['whale_buy_qty'] > 0 && $chg < -($exhaustRange * 0.4)) {
                $grade = 'TRAP'; $badge = 'BULL_TRAP';
                $reason = "Whale buy ({$b['whale_buy_qty']}) trapped by negative close ({$chg} pts).";
            } elseif ($b['whale_sell_qty'] > 0 && $chg > ($exhaustRange * 0.4)) {
                $grade = 'TRAP'; $badge = 'BEAR_TRAP';
                $reason = "Whale sell ({$b['whale_sell_qty']}) trapped by positive close (+{$chg} pts).";
            } elseif ($vol >= $maxVol * 0.35 && $range <= $exhaustRange * ($tfMin / 5)) {
                $grade = 'EXH'; $badge = $delta >= 0 ? 'BUY_EXH' : 'SELL_EXH';
                $reason = "High effort ({$vol}) produced tight range ({$range} pts) — exhaustion.";
            }

            if ($badge) {
                $alerts[] = ['time' => $b['time'], 'grade' => $grade, 'badge' => $badge, 'price' => round($b['close'], 2), 'delta' => $delta, 'vol' => $vol, 'reason' => $reason];
            }

            $fpList = array_values($b['footprint']);
            usort($fpList, fn ($x, $y) => $y['p'] <=> $x['p']);

            $candles[] = [
                'date' => $b['date'] ?? $tradeDate,
                'time' => $b['time'],
                'open' => round($b['open'], 2), 'high' => round($b['high'], 2),
                'low' => round($b['low'], 2), 'close' => round($b['close'], 2),
                'ha_open' => round($haO, 2), 'ha_high' => round($haH, 2),
                'ha_low' => round($haL, 2), 'ha_close' => round($haC, 2),
                'vwap' => $vwap,
                'buy_qty' => $b['buy_qty'], 'sell_qty' => $b['sell_qty'], 'vol' => $vol,
                'delta' => $delta, 'cvd' => $cvd, 'buy_ratio' => $buyRatio, 'heat' => $heat,
                'avg_obi' => $b['obi_cnt'] > 0 ? round($b['obi_sum'] / $b['obi_cnt'], 2) : 1.0,
                'big_buy_cnt' => $b['big_buy_cnt'], 'big_sell_cnt' => $b['big_sell_cnt'],
                'whale_buy_qty' => $b['whale_buy_qty'], 'whale_sell_qty' => $b['whale_sell_qty'],
                'iceberg' => $b['iceberg'], 'spoof' => $b['spoof'],
                'grade' => $grade, 'badge' => $badge, 'reason' => $reason,
                'footprint' => array_slice($fpList, 0, 18),
            ];
        }

        usort($posDeltas, fn ($a, $b) => $b['delta'] <=> $a['delta']);
        usort($negDeltas, fn ($a, $b) => $a['delta'] <=> $b['delta']);

        // Developing Volume Profile Shape (P, b, D, Thin Trend)
        arsort($vpMap);
        $walls = [];
        foreach (array_slice($vpMap, 0, 3, true) as $pStr => $q) {
            $walls[] = ['price' => (float) $pStr, 'qty' => (int) $q];
        }
        $vpShape = $this->detectVpShape($vpMap);

        // OI Summary, Top-8 OI Slots, Trending OI & Sentiment (sliced to $upToTime for backtest replay!)
        $oiData = $this->loadOiSummaryPanels($symbol, $tradeDate, $upToTime);

        // Bank Nifty 12-Stock Weightage Breadth (point-in-time up to $upToTime!)
        $stockBreadth = $symbol === 'BANKNIFTY' ? $this->loadBnfStockBreadth($tradeDate, $upToTime) : null;

        // Top-8 Activity Strikes (ATM ± 8 CE/PE from option_chains_history up to $upToTime!)
        $strikeData = $this->loadTopStrikeActivity($symbol, $tradeDate, $oiData['latest']['atm_strike'] ?? null, $upToTime);

        return [
            'symbol'        => $symbol,
            'date'          => $tradeDate,
            'tf'            => $tf,
            'fp_step'       => $step,
            'data_source'   => $dataSource,
            'count'         => count($candles),
            'candles'       => $candles,
            'walls'         => $walls,
            'vp_shape'      => $vpShape,
            'top5_pos'      => array_slice($posDeltas, 0, 5),
            'top5_neg'      => array_slice($negDeltas, 0, 5),
            'alerts'        => array_reverse($alerts),
            'oi'            => $oiData,
            'stock_breadth' => $stockBreadth,
            'top_strikes'      => $strikeData['top_activity'],
            'top_strikes_time' => $strikeData['captured_at'] ?? null,
            'opt_breadth'      => $strikeData['breadth'],
            'summary'       => [
                'a_plus'  => count(array_filter($alerts, fn ($a) => $a['grade'] === 'A+')),
                'traps'   => count(array_filter($alerts, fn ($a) => $a['grade'] === 'TRAP')),
                'exhaust' => count(array_filter($alerts, fn ($a) => $a['grade'] === 'EXH')),
                'cvd'     => $cvd,
                'last'    => !empty($candles) ? end($candles)['close'] : null,
            ],
            'generated_at'  => Carbon::now('Asia/Kolkata')->format('H:i:s'),
        ];
    }

    private function detectVpShape(array $vpMap): array
    {
        if (count($vpMap) < 3) {
            return ['shape' => 'BUILDING', 'confidence' => 0, 'poc' => null, 'hint' => 'Waiting for profile distribution'];
        }
        $prices = array_map('floatval', array_keys($vpMap));
        $minP = min($prices); $maxP = max($prices); $rng = max(1.0, $maxP - $minP);
        reset($vpMap);
        $poc = (float) key($vpMap);
        $pos = ($poc - $minP) / $rng;

        if ($pos >= 0.65) {
            return ['shape' => 'P-SHAPE', 'confidence' => min(95, (int) round(60 + ($pos - 0.65) * 90)), 'poc' => $poc, 'hint' => "Hold > {$poc} · Buyers defending upper value"];
        }
        if ($pos <= 0.35) {
            return ['shape' => 'b-SHAPE', 'confidence' => min(95, (int) round(60 + (0.35 - $pos) * 90)), 'poc' => $poc, 'hint' => "Cap < {$poc} · Sellers defending lower value"];
        }
        return ['shape' => 'D-SHAPE', 'confidence' => 78, 'poc' => $poc, 'hint' => "Balanced auction around POC {$poc}"];
    }

    private function loadOiSummaryPanels(string $symbol, string $tradeDate, ?string $upToTime = null): array
    {
        if (!Schema::hasTable('oi_5m_summary')) {
            return ['series' => [], 'top8_slots' => [], 'day_top3' => [], 'latest' => null];
        }

        $q = DB::table('oi_5m_summary')
            ->where('symbol', $symbol)
            ->where('trade_date', $tradeDate);
        if ($upToTime) {
            $q->where('bar_time', '<=', substr($upToTime, 0, 5));
        }
        $rows = $q->orderBy('bar_time')->get();

        if ($rows->isEmpty()) {
            return ['series' => [], 'top8_slots' => [], 'day_top3' => [], 'latest' => null];
        }

        $series = [];
        $slots = [];
        foreach ($rows as $r) {
            $ceDiff = (int) $r->ce_diff_oi;
            $peDiff = (int) $r->pe_diff_oi;
            $netDiff = $peDiff - $ceDiff;
            $series[] = [
                'time'     => (string) $r->bar_time,
                'spot'     => (float) $r->spot_close,
                'ce_oi'    => (int) $r->ce_oi,
                'pe_oi'    => (int) $r->pe_oi,
                'ce_diff'  => $ceDiff,
                'pe_diff'  => $peDiff,
                'net_diff' => $netDiff,
                'skew_pct' => (float) $r->oisq_diff_pct,
                'pcr'      => (float) $r->pcr_oi,
            ];
            $slots[] = [
                'time'        => (string) $r->bar_time,
                'spot'        => (float) $r->spot_close,
                'net_diff'    => $netDiff,
                'skew_pct'    => (float) $r->oisq_diff_pct,
                'ce_buildup'  => (string) ($r->atm_ce_buildup ?: 'NA'),
                'pe_buildup'  => (string) ($r->atm_pe_buildup ?: 'NA'),
                'ce_diff'     => (int) $r->atm_ce_diff_oi,
                'pe_diff'     => (int) $r->atm_pe_diff_oi,
                'pcr'         => (float) $r->pcr_oi,
                'bias'        => $netDiff > 0 ? 'BULL' : ($netDiff < 0 ? 'BEAR' : 'NEUTRAL'),
            ];
        }

        $dayTop3 = $slots;
        usort($dayTop3, fn ($a, $b) => abs($b['net_diff']) <=> abs($a['net_diff']));
        $last = $rows->last();

        return [
            'series'     => $series,
            'top8_slots' => array_slice(array_reverse($slots), 0, 8),
            'day_top3'   => array_slice($dayTop3, 0, 3),
            'latest'     => [
                'time'        => (string) $last->bar_time,
                'spot'        => (float) $last->spot_close,
                'atm_strike'  => (float) $last->atm_strike,
                'ce_oi'       => (int) $last->ce_oi,
                'pe_oi'       => (int) $last->pe_oi,
                'ce_diff'     => (int) $last->ce_diff_oi,
                'pe_diff'     => (int) $last->pe_diff_oi,
                'net_diff'    => (int) $last->pe_diff_oi - (int) $last->ce_diff_oi,
                'skew_pct'    => (float) $last->oisq_diff_pct,
                'pcr'         => (float) $last->pcr_oi,
                'max_ce_str'  => (float) $last->max_ce_oi_strike,
                'max_pe_str'  => (float) $last->max_pe_oi_strike,
            ],
        ];
    }

    private function loadBnfStockBreadth(string $tradeDate, ?string $upToTime = null): array
    {
        $upWt = 0.0; $dnWt = 0.0; $upCnt = 0; $dnCnt = 0; $items = [];

        if (Schema::hasTable('ohlc_5m_quotes')) {
            $symbols = array_keys(self::BNF_STOCK_WEIGHTS);
            $endTs = $upToTime ? "{$tradeDate} " . substr($upToTime, 0, 5) . ":59" : "{$tradeDate} 15:35:00";
            $rows = DB::table('ohlc_5m_quotes')
                ->whereIn('trading_symbol', $symbols)
                ->whereBetween('ts_at', ["{$tradeDate} 09:15:00", $endTs])
                ->selectRaw('trading_symbol, MIN(ts_at) as first_ts, MAX(ts_at) as last_ts')
                ->groupBy('trading_symbol')
                ->get();

            foreach ($rows as $r) {
                $sym = (string) $r->trading_symbol;
                $wt = self::BNF_STOCK_WEIGHTS[$sym] ?? 0;
                $open = (float) DB::table('ohlc_5m_quotes')->where('trading_symbol', $sym)->where('ts_at', $r->first_ts)->value('open');
                $close = (float) DB::table('ohlc_5m_quotes')->where('trading_symbol', $sym)->where('ts_at', $r->last_ts)->value('close');
                if ($open <= 0) continue;
                $pct = round((($close - $open) / $open) * 100, 2);
                if ($pct >= 0) { $upWt += $wt; $upCnt++; } else { $dnWt += $wt; $dnCnt++; }
                $items[] = ['symbol' => $sym, 'weight' => $wt, 'chg_pct' => $pct];
            }
        }

        usort($items, fn ($a, $b) => $b['weight'] <=> $a['weight']);

        return [
            'up_wt'  => round($upWt, 1),
            'dn_wt'  => round($dnWt, 1),
            'up_cnt' => $upCnt,
            'dn_cnt' => $dnCnt,
            'total'  => $upCnt + $dnCnt,
            'items'  => $items,
        ];
    }

    private function loadTopStrikeActivity(string $symbol, string $tradeDate, ?float $atmStrike, ?string $upToTime = null): array
    {
        if (!Schema::hasTable('option_chains_history') || !$atmStrike) {
            return ['top_activity' => [], 'breadth' => ['buy_wt' => 0, 'sell_wt' => 0, 'buy_cnt' => 0, 'sell_cnt' => 0]];
        }

        $step = $symbol === 'BANKNIFTY' ? 100 : 50;
        $lo = $atmStrike - ($step * 8);
        $hi = $atmStrike + ($step * 8);

        $endCap = $upToTime ? "{$tradeDate} " . substr($upToTime, 0, 5) . ":59" : "{$tradeDate} 15:35:00";
        $latestCap = DB::table('option_chains_history')
            ->where('trading_symbol', $symbol)
            ->whereBetween('captured_at', ["{$tradeDate} 09:15:00", $endCap])
            ->max('captured_at');

        if (!$latestCap) {
            return ['top_activity' => [], 'breadth' => ['buy_wt' => 0, 'sell_wt' => 0, 'buy_cnt' => 0, 'sell_cnt' => 0]];
        }

        $rows = DB::table('option_chains_history')
            ->where('trading_symbol', $symbol)
            ->where('captured_at', $latestCap)
            ->whereBetween('strike_price', [$lo, $hi])
            ->get(['strike_price', 'option_type', 'oi', 'prev_oi', 'diff_oi', 'build_up']);

        $acts = [];
        $buyCnt = 0; $sellCnt = 0;
        $byStrike = [];
        foreach ($rows as $r) {
            $type = strtoupper((string) $r->option_type);
            $diff = $r->diff_oi !== null ? (int) $r->diff_oi : ((int) ($r->oi ?? 0) - (int) ($r->prev_oi ?? 0));
            $sk = (int) round((float) $r->strike_price);
            $acts[] = [
                'label'    => "{$sk} {$type}",
                'side'     => $type,
                'diff'     => $diff,
                'build_up' => (string) ($r->build_up ?? ''),
            ];
            $byStrike[$sk][$type] = $diff;
        }

        foreach ($byStrike as $pair) {
            $peD = $pair['PE'] ?? 0;
            $ceD = $pair['CE'] ?? 0;
            if ($peD > $ceD) $buyCnt++;
            elseif ($ceD > $peD) $sellCnt++;
        }

        usort($acts, fn ($a, $b) => abs($b['diff']) <=> abs($a['diff']));
        $tot = max(1, $buyCnt + $sellCnt);

        return [
            'top_activity' => array_slice($acts, 0, 8),
            'captured_at'  => $latestCap ? substr((string) $latestCap, 11, 5) : null,
            'breadth'      => [
                'buy_cnt'  => $buyCnt,
                'sell_cnt' => $sellCnt,
                'buy_wt'   => (int) round(($buyCnt / $tot) * 100),
                'sell_wt'  => (int) round(($sellCnt / $tot) * 100),
            ],
        ];
    }
}
