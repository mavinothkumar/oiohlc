<?php

namespace App\Services;

use App\Services\Options\GammaExposureService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class MarketRegimeService
{
    protected GammaExposureService $gexService;

    /**
     * Top 3 Nifty 50 heavyweights (~28.73% combined weight).
     */
    protected array $top3Keys = [
        'HDFCBANK'  => 'NSE_EQ|INE040A01034',
        'ICICIBANK' => 'NSE_EQ|INE090A01021',
        'RELIANCE'  => 'NSE_EQ|INE002A01018',
    ];

    public function __construct(GammaExposureService $gexService)
    {
        $this->gexService = $gexService;
    }

    /**
     * Compute unified market regime telemetry for Version 2 & Level 3 Data screens.
     */
    public function getRegimeTelemetry(
        string $date,
        ?string $time = null,
        ?string $expiry = null,
        float $spotPrice = 0.0,
        ?float $stockBreadthScore = null
    ): array {
        $nowKolkata = Carbon::now('Asia/Kolkata');
        $isToday = ($date === $nowKolkata->toDateString());
        $timeStr = $time ? substr($time, 0, 5) : ($isToday ? $nowKolkata->format('H:i') : '15:30');
        $cacheTtl = $isToday ? 20 : 3600;
        $cacheKey = sprintf(
            'market_regime_v1_%s_%s_%s_%d',
            $date,
            str_replace(':', '', $timeStr),
            $expiry ?: 'auto',
            (int) round($spotPrice / 50) * 50
        );

        $base = Cache::store('file')->remember($cacheKey, $cacheTtl, function () use ($date, $timeStr, $expiry, $spotPrice, $isToday) {
            $vix = $this->computeIndiaVix($date, $timeStr, $isToday);
            $top3 = $this->computeTop3Heavyweights($date, $timeStr);
            $straddle = $this->computeAtmStraddleEma($date, $timeStr, $expiry, $spotPrice, $isToday);
            $gex = $this->computeGexSummary($date, $timeStr, $expiry);

            return [
                'vix'      => $vix,
                'top3'     => $top3,
                'straddle' => $straddle,
                'gex'      => $gex,
            ];
        });

        $regime = $this->classifyRegime(
            $base['vix'],
            $base['top3'],
            $base['straddle'],
            $base['gex'],
            $stockBreadthScore
        );

        return array_merge($base, [
            'date'   => $date,
            'time'   => $timeStr,
            'regime' => $regime,
        ]);
    }

    /**
     * Fetch India VIX and compute rolling percentile against recent trading days.
     */
    protected function computeIndiaVix(string $date, string $timeStr, bool $isToday): array
    {
        $vixKey = 'NSE_INDEX|India VIX';
        $currentVix = null;

        if (Schema::hasTable('ohlc_quotes')) {
            $row = DB::table('ohlc_quotes')
                ->where('instrument_key', $vixKey)
                ->where('ts_at', '>=', "{$date} 09:00:00")
                ->where('ts_at', '<=', "{$date} {$timeStr}:59")
                ->orderByDesc('ts_at')
                ->first(['close', 'last_price']);

            if ($row) {
                $currentVix = (float) ($row->last_price ?: $row->close);
            }
        }

        if ($currentVix === null && Schema::hasTable('daily_ohlc_quotes')) {
            $dRow = DB::table('daily_ohlc_quotes')
                ->where('instrument_key', $vixKey)
                ->whereDate('quote_date', '<=', $date)
                ->orderByDesc('quote_date')
                ->first(['close']);

            if ($dRow) {
                $currentVix = (float) $dRow->close;
            }
        }

        // Live Upstox fallback if today and not yet in DB
        if ($currentVix === null && $isToday) {
            $currentVix = Cache::store('file')->remember('live_india_vix_ltp', 60, function () use ($vixKey) {
                $token = config('services.upstox.analytics_token') ?: config('services.upstox.access_token');
                if (!$token) {
                    return null;
                }
                try {
                    $resp = Http::withToken($token)
                        ->timeout(4)
                        ->get('https://api.upstox.com/v2/market-quote/ltp', [
                            'instrument_key' => $vixKey,
                        ]);
                    if ($resp->successful()) {
                        $data = $resp->json('data', []);
                        foreach ($data as $item) {
                            if (isset($item['last_price'])) {
                                return (float) $item['last_price'];
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    return null;
                }
                return null;
            });
        }

        $ivPercentile = null;
        if ($currentVix !== null && Schema::hasTable('ohlc_quotes')) {
            $history = DB::table('ohlc_quotes')
                ->selectRaw('DATE(ts_at) as d, SUBSTRING_INDEX(GROUP_CONCAT(close ORDER BY ts_at DESC), ",", 1) as day_close')
                ->where('instrument_key', $vixKey)
                ->where('ts_at', '<', "{$date} 00:00:00")
                ->groupBy('d')
                ->orderByDesc('d')
                ->limit(60)
                ->pluck('day_close')
                ->map(fn($v) => (float) $v)
                ->filter(fn($v) => $v > 0)
                ->values();

            if ($history->count() >= 5) {
                $belowOrEqual = $history->filter(fn($v) => $v <= $currentVix)->count();
                $ivPercentile = round(($belowOrEqual / $history->count()) * 100, 0);
            }
        }

        $band = 'UNAVAILABLE';
        if ($currentVix !== null) {
            $band = $currentVix < 13.0 ? 'LOW' : ($currentVix > 18.0 ? 'HIGH' : 'NORMAL');
        }

        return [
            'value'         => $currentVix !== null ? round($currentVix, 2) : null,
            'iv_percentile' => $ivPercentile,
            'band'          => $band,
        ];
    }

    /**
     * Evaluate Top-3 Heavyweight Veto (HDFCBANK, ICICIBANK, RELIANCE).
     */
    protected function computeTop3Heavyweights(string $date, string $timeStr): array
    {
        $details = [];
        $bullCount = 0;
        $bearCount = 0;

        $keys = array_values($this->top3Keys);
        $use5m = Schema::hasTable('ohlc_5m_quotes');

        $rowsByKey = [];
        if ($use5m) {
            $rows = DB::table('ohlc_5m_quotes')
                ->whereIn('instrument_key', $keys)
                ->where('ts_at', '>=', "{$date} 09:15:00")
                ->where('ts_at', '<=', "{$date} {$timeStr}:59")
                ->orderBy('ts_at')
                ->get(['instrument_key', 'open', 'high', 'low', 'close', 'volume', 'ts_at']);

            foreach ($rows as $r) {
                $rowsByKey[$r->instrument_key][] = $r;
            }
        }

        // Fallback to 1m ohlc_quotes if 5m table has no rows yet for today
        if (empty($rowsByKey) && Schema::hasTable('ohlc_quotes')) {
            $rows = DB::table('ohlc_quotes')
                ->whereIn('instrument_key', $keys)
                ->where('ts_at', '>=', "{$date} 09:15:00")
                ->where('ts_at', '<=', "{$date} {$timeStr}:59")
                ->orderBy('ts_at')
                ->get(['instrument_key', 'open', 'high', 'low', 'close', 'volume', 'ts_at']);

            foreach ($rows as $r) {
                $rowsByKey[$r->instrument_key][] = $r;
            }
        }

        foreach ($this->top3Keys as $symbol => $key) {
            $candles = $rowsByKey[$key] ?? [];
            if (empty($candles)) {
                $details[$symbol] = ['dir' => 'FLAT', 'above_vwap' => null, 'green' => null];
                continue;
            }

            $cumVol = 0.0;
            $cumTpVol = 0.0;
            $last = null;

            foreach ($candles as $c) {
                $vol = max(0.0, (float) ($c->volume ?? 0));
                $tp = ((float) $c->high + (float) $c->low + (float) $c->close) / 3.0;
                $cumVol += $vol;
                $cumTpVol += ($tp * $vol);
                $last = $c;
            }

            $close = (float) $last->close;
            $open = (float) $last->open;
            $vwap = $cumVol > 0 ? ($cumTpVol / $cumVol) : $close;
            $aboveVwap = $close >= $vwap;
            $isGreen = $close >= $open;

            $dir = 'NEUTRAL';
            if ($aboveVwap && $isGreen) {
                $dir = 'BULL';
                $bullCount++;
            } elseif (!$aboveVwap && !$isGreen) {
                $dir = 'BEAR';
                $bearCount++;
            } elseif ($aboveVwap) {
                $dir = 'BULL';
                $bullCount++;
            } else {
                $dir = 'BEAR';
                $bearCount++;
            }

            $details[$symbol] = [
                'dir'        => $dir,
                'above_vwap' => $aboveVwap,
                'green'      => $isGreen,
                'close'      => round($close, 2),
                'vwap'       => round($vwap, 2),
            ];
        }

        $vetoed = ($bullCount < 2 && $bearCount < 2);
        $consensus = $bullCount >= 2 ? 'BULL' : ($bearCount >= 2 ? 'BEAR' : 'VETOED');

        return [
            'bull_count' => $bullCount,
            'bear_count' => $bearCount,
            'consensus'  => $consensus,
            'vetoed'     => $vetoed,
            'label'      => $consensus === 'VETOED'
                ? "VETOED ({$bullCount}B/{$bearCount}S)"
                : ($consensus === 'BULL' ? "{$bullCount}/3 BULL" : "{$bearCount}/3 BEAR"),
            'stocks'     => $details,
        ];
    }

    /**
     * Compute ATM Straddle (CE + PE) and its 5-period EMA on 5m snapshots.
     */
    protected function computeAtmStraddleEma(
        string $date,
        string $timeStr,
        ?string $expiry,
        float $spotPrice,
        bool $isToday
    ): array {
        $table = 'option_chains_history';
        if ($isToday && Schema::hasTable('option_chains')) {
            $hasLive = DB::table('option_chains')
                ->where('underlying_key', 'NSE_INDEX|Nifty 50')
                ->whereBetween('captured_at', ["{$date} 09:00:00", "{$date} 15:35:00"])
                ->exists();
            if ($hasLive) {
                $table = 'option_chains';
            }
        }
        if (!Schema::hasTable($table)) {
            return ['price' => null, 'ema5' => null, 'state' => 'UNAVAILABLE', 'atm' => null];
        }

        if (!$expiry) {
            $expiry = DB::table($table)
                ->where('underlying_key', 'NSE_INDEX|Nifty 50')
                ->whereBetween('captured_at', ["{$date} 09:00:00", "{$date} 15:35:00"])
                ->where('expiry', '>=', $date)
                ->orderBy('expiry')
                ->value('expiry');
        }

        if (!$expiry) {
            return ['price' => null, 'ema5' => null, 'state' => 'UNAVAILABLE', 'atm' => null];
        }

        $allTs = DB::table($table)
            ->where('underlying_key', 'NSE_INDEX|Nifty 50')
            ->where('expiry', $expiry)
            ->whereBetween('captured_at', ["{$date} 09:15:00", "{$date} {$timeStr}:59"])
            ->distinct()
            ->orderBy('captured_at')
            ->pluck('captured_at')
            ->toArray();

        if (empty($allTs)) {
            return ['price' => null, 'ema5' => null, 'state' => 'UNAVAILABLE', 'atm' => null];
        }

        // Sample one snapshot per 5-minute bucket
        $ts5m = [];
        $lastBucket = null;
        foreach ($allTs as $ts) {
            $c = Carbon::parse($ts);
            $bucket = $c->format('Y-m-d H:') . sprintf('%02d', intdiv((int) $c->format('i'), 5) * 5);
            $ts5m[$bucket] = $ts; // keep latest within the 5m bucket
        }
        $tsList = array_values($ts5m);

        // Determine current ATM strike
        $latestTs = end($tsList);
        if ($spotPrice <= 0) {
            $spotPrice = (float) DB::table($table)
                ->where('underlying_key', 'NSE_INDEX|Nifty 50')
                ->where('expiry', $expiry)
                ->where('captured_at', $latestTs)
                ->value('underlying_spot_price');
        }

        if ($spotPrice <= 0) {
            return ['price' => null, 'ema5' => null, 'state' => 'UNAVAILABLE', 'atm' => null];
        }

        $atm = (int) (round($spotPrice / 50) * 50);

        $rows = DB::table($table)
            ->where('underlying_key', 'NSE_INDEX|Nifty 50')
            ->where('expiry', $expiry)
            ->where('strike_price', $atm)
            ->whereIn('captured_at', $tsList)
            ->get(['captured_at', 'option_type', 'ltp', 'volume']);

        $byTs = [];
        foreach ($rows as $r) {
            $byTs[$r->captured_at][$r->option_type] = [
                'ltp' => (float) $r->ltp,
                'vol' => max(0.0, (float) ($r->volume ?? 0)),
            ];
        }

        $cumPriceVol = 0.0;
        $cumVol = 0.0;
        $sumPrice = 0.0;
        $count = 0;
        $currentPrice = null;

        foreach ($tsList as $ts) {
            if (isset($byTs[$ts]['CE'], $byTs[$ts]['PE'])) {
                $ce = $byTs[$ts]['CE']['ltp'];
                $pe = $byTs[$ts]['PE']['ltp'];
                if ($ce > 0 && $pe > 0) {
                    $price = $ce + $pe;
                    $vol = $byTs[$ts]['CE']['vol'] + $byTs[$ts]['PE']['vol'];
                    $cumPriceVol += ($price * $vol);
                    $cumVol += $vol;
                    $sumPrice += $price;
                    $count++;
                    $currentPrice = $price;
                }
            }
        }

        if ($count === 0 || $currentPrice === null) {
            return ['price' => null, 'vwap' => null, 'state' => 'UNAVAILABLE', 'atm' => $atm];
        }

        // Intraday Straddle VWAP (fallback to equal-weighted average if volume is 0)
        $vwap = $cumVol > 0 ? ($cumPriceVol / $cumVol) : ($sumPrice / $count);
        $diff = $currentPrice - $vwap;
        $state = $diff > 0.5 ? 'EXPANDING' : ($diff < -0.5 ? 'DECAYING' : 'FLAT');

        return [
            'atm'   => $atm,
            'price' => round($currentPrice, 2),
            'vwap'  => round($vwap, 2),
            'diff'  => round($diff, 2),
            'state' => $state,
        ];
    }

    /**
     * Pull GEX summary from GammaExposureService.
     */
    protected function computeGexSummary(string $date, string $timeStr, ?string $expiry): array
    {
        try {
            $res = $this->gexService->calculateGex($date, $expiry, 'NIFTY', $timeStr);
            $netGex = (float) ($res['total_net_gex_cr'] ?? 0.0);
            $sign = $netGex < -0.5 ? 'NEGATIVE' : ($netGex > 0.5 ? 'POSITIVE' : 'NEUTRAL');

            return [
                'net_gex_cr' => round($netGex, 2),
                'sign'       => $sign,
                'raw_regime' => $res['regime'] ?? 'NEUTRAL',
            ];
        } catch (\Throwable $e) {
            return [
                'net_gex_cr' => 0.0,
                'sign'       => 'NEUTRAL',
                'raw_regime' => 'NEUTRAL',
            ];
        }
    }

    /**
     * 3-Way Strategy Regime Classifier:
     * DIRECTIONAL vs. LONG STRADDLE/STRANGLE vs. SHORT STRADDLE/SPREAD.
     */
    protected function classifyRegime(
        array $vix,
        array $top3,
        array $straddle,
        array $gex,
        ?float $stockBreadthScore
    ): array {
        $straddleState = $straddle['state'] ?? 'UNAVAILABLE';
        $gexSign = $gex['sign'] ?? 'NEUTRAL';
        $vixBand = $vix['band'] ?? 'UNAVAILABLE';
        $vetoed = (bool) ($top3['vetoed'] ?? true);
        $consensus = $top3['consensus'] ?? 'VETOED';

        // 1. Short Straddle / Iron Condor: Positive GEX + Decaying Straddle (writers in control)
        if ($gexSign === 'POSITIVE' && $straddleState === 'DECAYING') {
            return [
                'code'  => 'SHORT_STRADDLE',
                'label' => 'SHORT STRADDLE / SPREAD',
                'tone'  => 'amber',
                'hint'  => 'Positive GEX + Straddle below VWAP (theta decay favored).',
            ];
        }

        // 2. Long Straddle / Strangle: Negative GEX + Expanding Straddle + mixed/tug-of-war breadth
        $isMixedBreadth = $vetoed || ($stockBreadthScore !== null && $stockBreadthScore > 35 && $stockBreadthScore < 65);
        if ($gexSign === 'NEGATIVE' && $straddleState === 'EXPANDING' && $isMixedBreadth) {
            return [
                'code'  => 'LONG_STRADDLE',
                'label' => 'LONG STRADDLE / STRANGLE',
                'tone'  => 'purple',
                'hint'  => 'Negative GEX + Expanding Straddle + mixed heavyweights (2-sided expansion).',
            ];
        }

        // 3. Directional: Top-3 aligned + Expanding Straddle (or non-decaying)
        if (!$vetoed && $straddleState !== 'DECAYING') {
            $dirLabel = $consensus === 'BULL' ? 'DIRECTIONAL BULL' : 'DIRECTIONAL BEAR';
            return [
                'code'  => $consensus === 'BULL' ? 'DIRECTIONAL_BULL' : 'DIRECTIONAL_BEAR',
                'label' => $dirLabel,
                'tone'  => $consensus === 'BULL' ? 'emerald' : 'rose',
                'hint'  => "Top-3 {$top3['label']} aligned" . ($vixBand === 'HIGH' ? ' (High VIX: prefer spreads).' : '.'),
            ];
        }

        // 4. Fallback Long Straddle if Straddle is expanding strongly even with neutral GEX & vetoed breadth
        if ($straddleState === 'EXPANDING' && $vetoed && $vixBand !== 'HIGH') {
            return [
                'code'  => 'LONG_STRADDLE',
                'label' => 'LONG STRADDLE / STRANGLE',
                'tone'  => 'purple',
                'hint'  => 'Straddle above VWAP with Top-3 divergence.',
            ];
        }

        return [
            'code'  => 'WAIT',
            'label' => 'WAIT / MIXED',
            'tone'  => 'slate',
            'hint'  => 'No clean directional or volatility edge yet.',
        ];
    }
}
