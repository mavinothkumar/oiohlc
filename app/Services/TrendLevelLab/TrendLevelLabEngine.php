<?php

namespace App\Services\TrendLevelLab;

use App\Http\Controllers\NiftyWeightageMonitorController;
use App\Http\Controllers\OptionsBreadthMonitorController;
use App\Models\DailyTrend;
use App\Services\TrendLevelLab\Factors\TrendLevelFactorInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TrendLevelLabEngine
{
    protected NiftyWeightageMonitorController $stockController;
    protected OptionsBreadthMonitorController $optionsController;

    /** @var array<string, TrendLevelFactorInterface> */
    protected array $factors = [];

    public function __construct()
    {
        $this->stockController = app(NiftyWeightageMonitorController::class);
        $this->optionsController = app(OptionsBreadthMonitorController::class);
    }

    /**
     * Resolve eligible NIFTY trading dates from daily_trend (zero full-table OHLC scans).
     *
     * @return array<int, array{trade_date: string, trend: DailyTrend}>
     */
    public function resolveSessions(?string $fromDate = null, ?string $toDate = null, ?int $limit = null): array
    {
        $symbol = (string) config('trend_level_lab.symbol', 'NIFTY');

        $query = DailyTrend::where('symbol_name', $symbol)
            ->where(function ($q) {
                $q->whereNotNull('trading_date')->orWhereNotNull('quote_date');
            })
            ->orderByRaw('COALESCE(trading_date, quote_date) asc')
            ->orderBy('expiry_date', 'asc');

        if ($fromDate) {
            $query->whereRaw('COALESCE(trading_date, quote_date) >= ?', [$fromDate]);
        }
        if ($toDate) {
            $query->whereRaw('COALESCE(trading_date, quote_date) <= ?', [$toDate]);
        }

        $rows = $query->get();

        // Keep nearest expiry row per trade date
        $byDate = [];
        foreach ($rows as $row) {
            $date = $row->trading_date
                ? substr((string) $row->trading_date, 0, 10)
                : substr((string) $row->quote_date, 0, 10);

            if (!isset($byDate[$date])) {
                $byDate[$date] = [
                    'trade_date' => $date,
                    'trend' => $row,
                ];
            }
        }

        $sessions = array_values($byDate);

        if ($limit && $limit > 0) {
            $sessions = array_slice($sessions, -$limit);
        }

        return $sessions;
    }

    /**
     * Resolve configured pluggable factors (optionally filtered by key list).
     *
     * @param array<int, string>|null $onlyKeys
     * @return array<string, TrendLevelFactorInterface>
     */
    public function loadFactors(?array $onlyKeys = null): array
    {
        $registry = (array) config('trend_level_lab.factors', []);
        $loaded = [];

        foreach ($registry as $key => $className) {
            if ($onlyKeys && !in_array($key, $onlyKeys, true)) {
                continue;
            }
            if (is_string($className) && class_exists($className)) {
                $instance = app($className);
                if ($instance instanceof TrendLevelFactorInterface) {
                    $loaded[$key] = $instance;
                }
            }
        }

        return $this->factors = $loaded;
    }

    /**
     * Evaluate a single NIFTY trading date and return normalized event rows.
     *
     * @param array<int, string>|null $onlyLevels
     * @param array<int, string>|null $onlyFactors
     * @return array<int, array<string, mixed>>
     */
    public function processSession(
        string $tradeDate,
        DailyTrend $trend,
        ?float $bufferOverride = null,
        ?array $onlyLevels = null,
        ?array $onlyFactors = null
    ): array {
        $symbol = (string) config('trend_level_lab.symbol', 'NIFTY');
        $bufferPts = $bufferOverride ?? (float) config('trend_level_lab.touch_buffer_pts', 15.0);
        $cooldownBars = (int) config('trend_level_lab.cooldown_bars_between_touches', 3);
        $basketMode = (string) config('trend_level_lab.thresholds.option_basket_mode', 'dynamic');
        $schemaVersion = (string) config('trend_level_lab.schema_version', 'v1');
        $fixedRisk = (float) config('trend_level_lab.fixed_risk_pts', 25.0);

        $levelDefs = (array) config('trend_level_lab.levels', []);
        if ($onlyLevels) {
            $levelDefs = array_intersect_key($levelDefs, array_flip($onlyLevels));
        }

        $activeLevels = [];
        foreach ($levelDefs as $key => $def) {
            $col = $def['column'];
            $price = $trend->{$col} ?? null;
            if ($price !== null && (float) $price > 0) {
                $activeLevels[$key] = [
                    'price' => (float) $price,
                    'side' => (string) ($def['side'] ?? 'res'),
                    'label' => (string) ($def['label'] ?? $key),
                ];
            }
        }

        if (empty($activeLevels)) {
            return [];
        }

        // 1. Reuse existing NIFTY 5m candles & Stock Breadth controller
        $stockRes = $this->stockController->getData(new Request(['date' => $tradeDate]))->getData(true);
        if (empty($stockRes['success']) || empty($stockRes['nifty_candles'])) {
            return [];
        }

        $niftyCandles = $stockRes['nifty_candles'];
        $stockBreadth = $stockRes['breadth_by_time'] ?? [];

        $candlesByTime = [];
        foreach ($niftyCandles as $c) {
            $t = substr((string) ($c['time_str'] ?? ''), 0, 5);
            if ($t >= '09:15' && $t <= '15:25') {
                $candlesByTime[$t] = $c;
            }
        }
        ksort($candlesByTime);

        if (empty($candlesByTime)) {
            return [];
        }

        $timeKeys = array_keys($candlesByTime);

        // 2. Options Breadth (best effort)
        $optBreadth = [];
        try {
            $optRes = $this->optionsController->getData(new Request([
                'date' => $tradeDate,
                'range' => 5,
                'basket_mode' => $basketMode,
            ]))->getData(true);
            if (!empty($optRes['success']) && !empty($optRes['breadth_by_time'])) {
                $optBreadth = $optRes['breadth_by_time'];
            }
        } catch (\Throwable $e) {
            $optBreadth = [];
        }

        // 3. OI 5m Summary (keyed by HH:MM)
        $oiByTime = [];
        if (Schema::hasTable('oi_5m_summary')) {
            $oiRows = DB::table('oi_5m_summary')
                ->where('symbol', $symbol)
                ->where('trade_date', $tradeDate)
                ->get();
            foreach ($oiRows as $row) {
                $oiByTime[substr((string) $row->bar_time, 0, 5)] = $row;
            }
        }

        // 4. Recent-Only Order Flow 5m Candles (best effort)
        $flowByTime = [];
        if (Schema::hasTable('future_5m_flow_candles')) {
            $flowRows = DB::table('future_5m_flow_candles')
                ->where('trade_date', $tradeDate)
                ->get();
            foreach ($flowRows as $row) {
                $flowByTime[substr((string) $row->candle_time, 0, 5)] = $row;
            }
        }

        // 5. Recent-Only Micro Events (Iceberg / Reload / Sweep) grouped by 5m slot
        $microBy5m = [];
        if (Schema::hasTable('order_flow_micro_events')) {
            $microRows = DB::table('order_flow_micro_events')
                ->where('symbol', $symbol)
                ->where('trade_date', $tradeDate)
                ->get();
            foreach ($microRows as $ev) {
                $slot = $this->floorTo5Min(substr((string) $ev->minute_time, 0, 5));
                $microBy5m[$slot][] = $ev;
            }
        }

        // 6. Compute running intraday VWAP (zero look-ahead)
        $vwapByTime = $this->computeRunningVwap($candlesByTime, $flowByTime);

        // 7. Load pluggable factors
        $factors = $this->loadFactors($onlyFactors);

        $touchCounts = array_fill_keys(array_keys($activeLevels), 0);
        $lastTouchIdx = array_fill_keys(array_keys($activeLevels), -999);
        $events = [];
        $now = now();

        foreach ($timeKeys as $idx => $timeStr) {
            $candle = $candlesByTime[$timeStr];
            $open = (float) ($candle['open'] ?? 0);
            $high = (float) ($candle['high'] ?? 0);
            $low = (float) ($candle['low'] ?? 0);
            $close = (float) ($candle['close'] ?? 0);

            $windowKey = $this->resolveTimeWindow($timeStr);
            if ($windowKey === null) {
                continue;
            }

            foreach ($activeLevels as $levelName => $levelMeta) {
                $lvlPrice = $levelMeta['price'];
                $lvlSide = $levelMeta['side'];

                $touched = ($low <= $lvlPrice + $bufferPts) && ($high >= $lvlPrice - $bufferPts);
                if (!$touched) {
                    continue;
                }

                if (($idx - $lastTouchIdx[$levelName]) < $cooldownBars) {
                    continue;
                }

                $touchCounts[$levelName]++;
                $lastTouchIdx[$levelName] = $idx;

                // Confirmed rejection: wick enters level zone, close finishes back on original side
                $isConfirmedRejection = $lvlSide === 'res'
                    ? ($high >= $lvlPrice - $bufferPts && $close < $lvlPrice)
                    : ($low <= $lvlPrice + $bufferPts && $close > $lvlPrice);

                $context = [
                    'symbol' => $symbol,
                    'trade_date' => $tradeDate,
                    'bar_time' => $timeStr,
                    'level_name' => $levelName,
                    'level_side' => $lvlSide,
                    'level_price' => $lvlPrice,
                    'trend' => $trend,
                    'candle' => $candle,
                    'vwap' => $vwapByTime[$timeStr] ?? null,
                    'stock_breadth' => $stockBreadth[$timeStr] ?? null,
                    'option_breadth' => $optBreadth[$timeStr] ?? null,
                    'oi_summary' => $oiByTime[$timeStr] ?? null,
                    'flow_candle' => $flowByTime[$timeStr] ?? null,
                    'micro_events' => $microBy5m[$timeStr] ?? [],
                ];

                $columns = [];
                $features = [];

                foreach ($factors as $factorKey => $factor) {
                    $result = $factor->evaluate($context);
                    if (!empty($result['columns']) && is_array($result['columns'])) {
                        $columns = array_merge($columns, $result['columns']);
                    }
                    $features[$factorKey] = $result['features'] ?? [];
                }

                // 2x2 Bucket Classification (A=None, B=Strike, C=Option, D=Both)
                $strikeHit = (bool) ($columns['strike_hit'] ?? false);
                $optionHit = (bool) ($columns['option_hit'] ?? false);
                $bucket = match (true) {
                    $strikeHit && $optionHit => 'D',
                    $strikeHit => 'B',
                    $optionHit => 'C',
                    default => 'A',
                };

                $dominantBias = $this->resolveDominantBias($features);

                // Forward outcomes (rejection vs breakout)
                $outcomes = $this->computeForwardOutcomes(
                    $candlesByTime,
                    $timeKeys,
                    $idx,
                    $close,
                    $lvlSide,
                    $fixedRisk
                );

                $events[] = array_merge([
                    'symbol' => $symbol,
                    'schema_version' => $schemaVersion,
                    'trade_date' => $tradeDate,
                    'quote_date' => $trend->quote_date ? substr((string) $trend->quote_date, 0, 10) : null,
                    'expiry_date' => $trend->expiry_date ? substr((string) $trend->expiry_date, 0, 10) : null,
                    'is_expiry_day' => false,
                    'bar_time' => $timeStr,
                    'time_window' => $windowKey,
                    'level_name' => $levelName,
                    'level_side' => $lvlSide,
                    'level_price' => round($lvlPrice, 2),
                    'buffer_pts' => round($bufferPts, 2),
                    'touch_number' => $touchCounts[$levelName],
                    'is_confirmed_rejection' => $isConfirmedRejection,
                    'bar_open' => round($open, 2),
                    'bar_high' => round($high, 2),
                    'bar_low' => round($low, 2),
                    'bar_close' => round($close, 2),
                    'distance_pts' => round($close - $lvlPrice, 2),
                    'open_type' => null,
                    'market_type' => null,
                    'ce_type' => null,
                    'pe_type' => null,
                    'vwap_price' => null,
                    'vwap_side' => 'unknown',
                    'stock_adv_pct' => null,
                    'stock_dec_pct' => null,
                    'opt_bull_pct' => null,
                    'opt_bear_pct' => null,
                    'strike_hit' => $strikeHit,
                    'option_hit' => $optionHit,
                    'confluence_bucket' => $bucket,
                    'dominant_bias' => $dominantBias,
                    'oisq_diff_pct' => null,
                    'pcr_diff_oi' => null,
                    'has_oi_data' => false,
                    'has_absorption_data' => false,
                    'absorption_confirmed' => false,
                    'features_json' => json_encode($features),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $columns, $outcomes);
            }
        }

        return $events;
    }

    /**
     * Save or update events idempotently (supports partial factor patching).
     *
     * @param array<int, array<string, mixed>> $events
     * @param bool $mergeFeatures
     */
    public function persistEvents(array $events, bool $mergeFeatures = false): int
    {
        if (empty($events)) {
            return 0;
        }

        if ($mergeFeatures) {
            $count = 0;
            foreach ($events as $ev) {
                $existing = DB::table('nifty_trend_level_events')
                    ->where('symbol', $ev['symbol'])
                    ->where('trade_date', $ev['trade_date'])
                    ->where('bar_time', $ev['bar_time'])
                    ->where('level_name', $ev['level_name'])
                    ->first();

                if ($existing) {
                    $oldJson = json_decode((string) $existing->features_json, true) ?: [];
                    $newJson = json_decode((string) $ev['features_json'], true) ?: [];
                    $merged = array_merge($oldJson, $newJson);

                    DB::table('nifty_trend_level_events')
                        ->where('id', $existing->id)
                        ->update([
                            'features_json' => json_encode($merged),
                            'updated_at' => now(),
                        ]);
                    $count++;
                }
            }
            return $count;
        }

        $updateCols = array_values(array_diff(array_keys($events[0]), [
            'symbol', 'trade_date', 'bar_time', 'level_name', 'created_at',
        ]));

        foreach (array_chunk($events, 200) as $chunk) {
            DB::table('nifty_trend_level_events')->upsert(
                $chunk,
                ['symbol', 'trade_date', 'bar_time', 'level_name'],
                $updateCols
            );
        }

        return count($events);
    }

    protected function computeRunningVwap(array $candlesByTime, array $flowByTime): array
    {
        $cumPV = 0.0;
        $cumVol = 0.0;
        $vwap = [];

        foreach ($candlesByTime as $t => $c) {
            $high = (float) ($c['high'] ?? 0);
            $low = (float) ($c['low'] ?? 0);
            $close = (float) ($c['close'] ?? 0);
            $typical = ($high + $low + $close) / 3.0;

            $vol = (float) ($c['volume'] ?? 0);
            if ($vol <= 0 && isset($flowByTime[$t])) {
                $vol = (float) ($flowByTime[$t]->total_qty ?? 0);
            }

            if ($vol > 0) {
                $cumPV += $typical * $vol;
                $cumVol += $vol;
                $vwap[$t] = $cumPV / $cumVol;
            } else {
                // Fallback to running TWAP-equivalent if spot candle has no volume
                $vwap[$t] = empty($vwap) ? $typical : null;
            }
        }

        // Fill null entries with simple running typical price mean only if entire day lacks volume
        if ($cumVol <= 0) {
            $sum = 0.0;
            $n = 0;
            foreach ($candlesByTime as $t => $c) {
                $sum += ((float) $c['high'] + (float) $c['low'] + (float) $c['close']) / 3.0;
                $n++;
                $vwap[$t] = $sum / $n;
            }
        }

        return $vwap;
    }

    protected function computeForwardOutcomes(
        array $candlesByTime,
        array $timeKeys,
        int $entryIdx,
        float $entryPrice,
        string $levelSide,
        float $riskPts
    ): array {
        $horizons = (array) config('trend_level_lab.horizons_bars', ['15m' => 3, '30m' => 6, '60m' => 12]);
        $total = count($timeKeys);

        // Rejection direction: fade resistance (short -> -1) or bounce support (long -> +1)
        $rejDir = $levelSide === 'res' ? -1.0 : 1.0;
        $brkDir = -$rejDir;

        $calcMfeMae = function (int $barsAhead, float $dir) use ($candlesByTime, $timeKeys, $entryIdx, $entryPrice, $total): array {
            $end = min($total - 1, $entryIdx + $barsAhead);
            if ($end <= $entryIdx) {
                return [null, null];
            }
            $mfe = 0.0;
            $mae = 0.0;
            for ($i = $entryIdx + 1; $i <= $end; $i++) {
                $c = $candlesByTime[$timeKeys[$i]];
                $fav = $dir > 0 ? ((float) $c['high'] - $entryPrice) : ($entryPrice - (float) $c['low']);
                $adv = $dir > 0 ? ($entryPrice - (float) $c['low']) : ((float) $c['high'] - $entryPrice);
                if ($fav > $mfe) {
                    $mfe = $fav;
                }
                if ($adv > $mae) {
                    $mae = $adv;
                }
            }
            return [round($mfe, 2), round($mae, 2)];
        };

        $calcRR = function (float $dir, float $ratio) use ($candlesByTime, $timeKeys, $entryIdx, $entryPrice, $total, $riskPts): string {
            $targetPts = $riskPts * $ratio;
            for ($i = $entryIdx + 1; $i < $total; $i++) {
                $c = $candlesByTime[$timeKeys[$i]];
                $fav = $dir > 0 ? ((float) $c['high'] - $entryPrice) : ($entryPrice - (float) $c['low']);
                $adv = $dir > 0 ? ($entryPrice - (float) $c['low']) : ((float) $c['high'] - $entryPrice);
                if ($adv >= $riskPts) {
                    return 'LOSS';
                }
                if ($fav >= $targetPts) {
                    return 'WIN';
                }
            }
            return 'OPEN';
        };

        [$rMfe15, $rMae15] = $calcMfeMae((int) ($horizons['15m'] ?? 3), $rejDir);
        [$rMfe30, $rMae30] = $calcMfeMae((int) ($horizons['30m'] ?? 6), $rejDir);
        [$rMfe60, $rMae60] = $calcMfeMae((int) ($horizons['60m'] ?? 12), $rejDir);
        [$rMfeEod, $rMaeEod] = $calcMfeMae($total, $rejDir);

        [$bMfe30, $bMae30] = $calcMfeMae((int) ($horizons['30m'] ?? 6), $brkDir);
        [$bMfeEod, $bMaeEod] = $calcMfeMae($total, $brkDir);

        return [
            'rej_mfe_15m' => $rMfe15,
            'rej_mae_15m' => $rMae15,
            'rej_mfe_30m' => $rMfe30,
            'rej_mae_30m' => $rMae30,
            'rej_mfe_60m' => $rMfe60,
            'rej_mae_60m' => $rMae60,
            'rej_mfe_eod' => $rMfeEod,
            'rej_mae_eod' => $rMaeEod,
            'brk_mfe_30m' => $bMfe30,
            'brk_mae_30m' => $bMae30,
            'brk_mfe_eod' => $bMfeEod,
            'brk_mae_eod' => $bMaeEod,
            'rej_rr_1_1' => $calcRR($rejDir, 1.0),
            'rej_rr_1_15' => $calcRR($rejDir, 1.5),
            'rej_rr_1_2' => $calcRR($rejDir, 2.0),
            'brk_rr_1_1' => $calcRR($brkDir, 1.0),
            'brk_rr_1_15' => $calcRR($brkDir, 1.5),
            'brk_rr_1_2' => $calcRR($brkDir, 2.0),
        ];
    }

    protected function resolveTimeWindow(string $timeStr): ?string
    {
        $windows = (array) config('trend_level_lab.time_windows', []);
        foreach ($windows as $key => $cfg) {
            if ($timeStr >= ($cfg['start'] ?? '09:15') && $timeStr <= ($cfg['end'] ?? '15:15')) {
                return $key;
            }
        }
        return null;
    }

    protected function resolveDominantBias(array $features): string
    {
        $sBull = (bool) ($features['stock_breadth']['bull_hit'] ?? false);
        $sBear = (bool) ($features['stock_breadth']['bear_hit'] ?? false);
        $oBull = (bool) ($features['option_breadth']['bull_hit'] ?? false);
        $oBear = (bool) ($features['option_breadth']['bear_hit'] ?? false);

        $anyBull = $sBull || $oBull;
        $anyBear = $sBear || $oBear;

        if ($anyBull && $anyBear) {
            return 'CONFLICT';
        }
        if ($anyBull) {
            return 'BULL';
        }
        if ($anyBear) {
            return 'BEAR';
        }
        return 'NEUTRAL';
    }

    protected function floorTo5Min(string $hhmm): string
    {
        $parts = explode(':', $hhmm);
        if (count($parts) !== 2) {
            return $hhmm;
        }
        $h = (int) $parts[0];
        $m = (int) floor(((int) $parts[1]) / 5) * 5;
        return sprintf('%02d:%02d', $h, $m);
    }
}
