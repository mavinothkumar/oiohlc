<?php

namespace App\Services\TrendLevelLab;

use App\Models\DailyTrend;
use App\Models\TrendLevelTestingAlert;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TrendLevelAlertEvaluator
{
    public const ENVIRONMENT = 'TESTING';
    public const ALLOW_EXECUTION = false;
    public const BUFFER_PTS = 15.0;
    public const OI_SKEW_THRESHOLD = -15.0;

    /**
     * Evaluate live NIFTY /trend E-H & RES Min Afternoon Rejection signals (Tier S/A/B/C).
     * Never restricts trades/alerts per day; deduplicates only within the same 5m bar per tier.
     */
    public function evaluate(?string $date = null, bool $allowOutsideWindow = false): array
    {
        $nowIst = Carbon::now('Asia/Kolkata');
        $tradeDate = $date ?: $nowIst->format('Y-m-d');
        $timeNow = $nowIst->format('H:i');
        $timeFull = $nowIst->format('H:i:s');
        $barSlot = $this->floorTo5Min($timeNow);
        $inWindow = ($timeNow >= '12:00' && $timeNow <= '15:15');

        $base = [
            'success' => true,
            'environment' => self::ENVIRONMENT,
            'allow_execution' => self::ALLOW_EXECUTION,
            'trade_date' => $tradeDate,
            'bar_time' => $barSlot,
            'checked_at' => $timeFull,
            'in_window' => $inWindow,
            'window_label' => '12:00–15:15 IST',
            'status' => $inWindow ? 'WATCHING' : 'OUTSIDE_WINDOW',
            'spot_ltp' => null,
            'levels' => ['earth_high' => null, 'min_r' => null],
            'oisq_diff_pct' => null,
            'pcr_diff_oi' => null,
            'vwap_price' => null,
            'vwap_side' => 'unknown',
            'atm_strike' => null,
            'ce_ltp' => null,
            'has_absorption_data' => false,
            'absorption_confirmed' => false,
            'alerts' => [],
            'newly_logged_count' => 0,
            'today_alert_count' => Schema::hasTable('trend_level_testing_alerts')
                ? TrendLevelTestingAlert::whereDate('trade_date', $tradeDate)->count()
                : 0,
        ];

        // 1. Load today's NIFTY DailyTrend row
        $trend = DailyTrend::where('symbol_name', 'NIFTY')
            ->where(function ($q) use ($tradeDate) {
                $q->whereDate('trading_date', $tradeDate)
                  ->orWhereDate('quote_date', $tradeDate);
            })
            ->orderBy('expiry_date', 'asc')
            ->first();

        if (!$trend) {
            $trend = DailyTrend::where('symbol_name', 'NIFTY')
                ->whereNotNull('earth_high')
                ->orderByDesc('quote_date')
                ->orderBy('expiry_date', 'asc')
                ->first();
        }

        if (!$trend) {
            $base['status'] = 'NO_TREND_DATA';
            return $base;
        }

        $eh = $trend->earth_high !== null ? (float) $trend->earth_high : null;
        $minR = $trend->min_r !== null ? (float) $trend->min_r : null;
        $expiryDate = $trend->expiry_date ? substr((string) $trend->expiry_date, 0, 10) : null;

        $base['levels'] = [
            'earth_high' => $eh !== null ? round($eh, 2) : null,
            'min_r' => $minR !== null ? round($minR, 2) : null,
        ];

        // 2. Latest NIFTY Spot LTP + running VWAP
        $spotInfo = $this->resolveSpotAndVwap($tradeDate);
        $spotLtp = $spotInfo['spot_ltp'];
        $vwapPrice = $spotInfo['vwap_price'];
        $vwapSide = $spotInfo['vwap_side'];

        $base['spot_ltp'] = $spotLtp;
        $base['vwap_price'] = $vwapPrice;
        $base['vwap_side'] = $vwapSide;

        // 3. Latest OI 5m Summary
        $oiRow = null;
        if (Schema::hasTable('oi_5m_summary')) {
            $oiRow = DB::table('oi_5m_summary')
                ->where('symbol', 'NIFTY')
                ->where('trade_date', $tradeDate)
                ->orderByDesc('bar_time')
                ->first();
        }

        $oisq = $oiRow && $oiRow->oisq_diff_pct !== null ? round((float) $oiRow->oisq_diff_pct, 2) : null;
        $pcrDiff = $oiRow && $oiRow->pcr_diff_oi !== null ? round((float) $oiRow->pcr_diff_oi, 4) : null;

        $base['oisq_diff_pct'] = $oisq;
        $base['pcr_diff_oi'] = $pcrDiff;

        // 4. ATM Strike & CE LTP (for reference entry/TP/SL)
        $atmStrike = $spotLtp !== null ? (int) (round($spotLtp / 50) * 50) : null;
        $ceLtp = $this->resolveAtmCeLtp($tradeDate, $expiryDate, $atmStrike);

        $base['atm_strike'] = $atmStrike;
        $base['ce_ltp'] = $ceLtp;

        // 5. Recent Absorption / Order Flow context (captured into snapshot_json)
        $flowSnap = $this->resolveAbsorptionSnapshot($tradeDate, $barSlot);
        $base['has_absorption_data'] = $flowSnap['has_data'];
        $base['absorption_confirmed'] = $flowSnap['confirmed'];

        if ($spotLtp === null || (!$inWindow && !$allowOutsideWindow)) {
            return $base;
        }

        $ehDist = $eh !== null ? round($spotLtp - $eh, 2) : null;
        $minRDist = $minR !== null ? round($spotLtp - $minR, 2) : null;

        $nearEh = $eh !== null && abs($spotLtp - $eh) <= self::BUFFER_PTS;
        $nearMinR = $minR !== null && abs($spotLtp - $minR) <= self::BUFFER_PTS;
        $oiOk = $oisq !== null && $oisq <= self::OI_SKEW_THRESHOLD;
        $vwapBelow = $vwapSide === 'below';

        // Build detailed condition checklist (shared audit structure)
        $buildChecklist = function (string $lvlLabel, ?float $lvlPrice, ?float $dist, bool $nearLvl, bool $reqOi, bool $reqVwap) use ($inWindow, $timeNow, $oisq, $oiOk, $vwapPrice, $vwapSide, $vwapBelow, $spotLtp, $flowSnap): array {
            $items = [
                [
                    'key' => 'time_window',
                    'label' => 'Afternoon Window (12:00–15:15 IST)',
                    'met' => $inWindow,
                    'actual' => $timeNow . ' IST',
                    'required' => '12:00–15:15 IST',
                ],
                [
                    'key' => 'level_touch',
                    'label' => "Near {$lvlLabel} (±" . self::BUFFER_PTS . ' pts)',
                    'met' => $nearLvl,
                    'actual' => $lvlPrice !== null ? sprintf('Spot %.2f vs %s %.2f (%+.2f pts)', $spotLtp, $lvlLabel, $lvlPrice, $dist ?? 0) : 'Level unavailable',
                    'required' => '|Spot - Level| ≤ ' . self::BUFFER_PTS . ' pts',
                ],
            ];

            if ($reqOi) {
                $items[] = [
                    'key' => 'oi_skew',
                    'label' => 'Bearish OI Skew (oisq_diff_pct)',
                    'met' => $oiOk,
                    'actual' => $oisq !== null ? sprintf('%+.2f%%', $oisq) : 'N/A',
                    'required' => '≤ ' . self::OI_SKEW_THRESHOLD . '%',
                ];
            }

            if ($reqVwap) {
                $items[] = [
                    'key' => 'vwap_side',
                    'label' => 'Price Below Intraday VWAP',
                    'met' => $vwapBelow,
                    'actual' => $vwapPrice !== null ? sprintf('%s (VWAP %.2f)', strtoupper($vwapSide), $vwapPrice) : 'N/A',
                    'required' => 'BELOW VWAP',
                ];
            }

            // Bonus / informational context (always logged for future backtesting)
            $items[] = [
                'key' => 'absorption_info',
                'label' => 'DOM / Absorption Context (Info)',
                'met' => $flowSnap['confirmed'],
                'actual' => $flowSnap['has_data'] ? ($flowSnap['confirmed'] ? 'CONFIRMED' : 'NO ABSORPTION') : 'UNAVAILABLE',
                'required' => 'Informational bonus',
            ];

            return $items;
        };

        // Evaluate ALL 4 Tiers independently (no daily cap while testing!)
        $tierSpecs = [
            [
                'tier' => 'TIER_S',
                'grade_label' => 'Tier S — Max Confluence',
                'level_name' => 'earth_high',
                'level_label' => 'E-H',
                'level_price' => $eh,
                'dist' => $ehDist,
                'matched' => $nearEh && $oiOk && $vwapBelow,
                'req_oi' => true,
                'req_vwap' => true,
                'wr_ref' => '~78%+ WR (E-H + OI Skew ≤ -15% + Below VWAP)',
            ],
            [
                'tier' => 'TIER_A',
                'grade_label' => 'Tier A — Core Verified Edge',
                'level_name' => 'earth_high',
                'level_label' => 'E-H',
                'level_price' => $eh,
                'dist' => $ehDist,
                'matched' => $nearEh && $oiOk,
                'req_oi' => true,
                'req_vwap' => false,
                'wr_ref' => '78.4% WR TP15/SL30 (PF 2.53) | 71.6% WR TP20/SL20 (PF 2.84)',
            ],
            [
                'tier' => 'TIER_B',
                'grade_label' => 'Tier B — E-H + Below VWAP',
                'level_name' => 'earth_high',
                'level_label' => 'E-H',
                'level_price' => $eh,
                'dist' => $ehDist,
                'matched' => $nearEh && $vwapBelow,
                'req_oi' => false,
                'req_vwap' => true,
                'wr_ref' => '74.3% WR TP15/SL30 (PF 1.60)',
            ],
            [
                'tier' => 'TIER_C',
                'grade_label' => 'Tier C — RES Min + OI Skew',
                'level_name' => 'min_r',
                'level_label' => 'RES Min',
                'level_price' => $minR,
                'dist' => $minRDist,
                'matched' => $nearMinR && $oiOk,
                'req_oi' => true,
                'req_vwap' => false,
                'wr_ref' => '70.7% WR TP20/SL30 (PF 1.88)',
            ],
        ];

        $snapshotPayload = [
            'trade_date' => $tradeDate,
            'bar_time' => $barSlot,
            'triggered_at_time' => $timeFull,
            'spot_ltp' => $spotLtp,
            'earth_high' => $eh,
            'min_r' => $minR,
            'open_type' => $trend->open_type,
            'market_type' => $trend->market_type,
            'ce_type' => $trend->ce_type,
            'pe_type' => $trend->pe_type,
            'oisq_diff_pct' => $oisq,
            'oisq_total_pct' => $oiRow->oisq_total_pct ?? null,
            'pcr_oi' => $oiRow->pcr_oi ?? null,
            'pcr_diff_oi' => $pcrDiff,
            'ce_diff_oi' => $oiRow->ce_diff_oi ?? null,
            'pe_diff_oi' => $oiRow->pe_diff_oi ?? null,
            'vwap_price' => $vwapPrice,
            'vwap_side' => $vwapSide,
            'atm_strike' => $atmStrike,
            'ce_ltp' => $ceLtp,
            'flow_absorption' => $flowSnap,
        ];

        $triggeredAlerts = [];
        $newlyLogged = 0;

        foreach ($tierSpecs as $spec) {
            if (!$spec['matched'] || $spec['level_price'] === null) {
                continue;
            }

            $checklist = $buildChecklist(
                $spec['level_label'],
                $spec['level_price'],
                $spec['dist'],
                true,
                $spec['req_oi'],
                $spec['req_vwap']
            );

            $tp20 = $ceLtp !== null ? round(max(0.05, $ceLtp - 20.0), 2) : null;
            $sl20 = $ceLtp !== null ? round($ceLtp + 20.0, 2) : null;
            $tp15 = $ceLtp !== null ? round(max(0.05, $ceLtp - 15.0), 2) : null;
            $sl30 = $ceLtp !== null ? round($ceLtp + 30.0, 2) : null;

            $isNew = false;
            $recordId = null;

            if (Schema::hasTable('trend_level_testing_alerts')) {
                $existing = TrendLevelTestingAlert::where('symbol', 'NIFTY')
                    ->where('trade_date', $tradeDate)
                    ->where('bar_time', $barSlot)
                    ->where('tier', $spec['tier'])
                    ->where('level_name', $spec['level_name'])
                    ->first();

                if ($existing) {
                    $recordId = $existing->id;
                } else {
                    $created = TrendLevelTestingAlert::create([
                        'symbol' => 'NIFTY',
                        'environment' => self::ENVIRONMENT,
                        'allow_execution' => self::ALLOW_EXECUTION,
                        'strategy_key' => 'trend_eh_afternoon_ce_sell',
                        'trade_date' => $tradeDate,
                        'bar_time' => $barSlot,
                        'triggered_at_time' => $timeFull,
                        'expiry_date' => $expiryDate,
                        'tier' => $spec['tier'],
                        'level_name' => $spec['level_name'],
                        'level_label' => $spec['level_label'],
                        'level_price' => round($spec['level_price'], 2),
                        'spot_ltp' => round($spotLtp, 2),
                        'distance_pts' => round($spec['dist'] ?? 0, 2),
                        'buffer_pts' => self::BUFFER_PTS,
                        'oisq_diff_pct' => $oisq,
                        'pcr_diff_oi' => $pcrDiff,
                        'vwap_price' => $vwapPrice,
                        'vwap_side' => $vwapSide,
                        'has_absorption_data' => $flowSnap['has_data'],
                        'absorption_confirmed' => $flowSnap['confirmed'],
                        'action' => 'SELL_ATM_CE',
                        'atm_strike' => $atmStrike,
                        'entry_ce_ltp' => $ceLtp,
                        'tp_20_price' => $tp20,
                        'sl_20_price' => $sl20,
                        'tp_15_price' => $tp15,
                        'sl_30_price' => $sl30,
                        'reasons_json' => [
                            'grade_label' => $spec['grade_label'],
                            'wr_reference' => $spec['wr_ref'],
                            'checklist' => $checklist,
                        ],
                        'snapshot_json' => $snapshotPayload,
                        'status' => 'OPEN',
                    ]);
                    $recordId = $created->id;
                    $isNew = true;
                    $newlyLogged++;
                }
            }

            $triggeredAlerts[] = [
                'id' => $recordId,
                'is_new' => $isNew,
                'environment' => self::ENVIRONMENT,
                'allow_execution' => self::ALLOW_EXECUTION,
                'tier' => $spec['tier'],
                'grade_label' => $spec['grade_label'],
                'wr_reference' => $spec['wr_ref'],
                'action' => 'SELL_ATM_CE',
                'level_name' => $spec['level_name'],
                'level_label' => $spec['level_label'],
                'level_price' => round($spec['level_price'], 2),
                'spot_ltp' => round($spotLtp, 2),
                'distance_pts' => round($spec['dist'] ?? 0, 2),
                'bar_time' => $barSlot,
                'triggered_at_time' => $timeFull,
                'atm_strike' => $atmStrike,
                'entry_ce_ltp' => $ceLtp,
                'tp_20_price' => $tp20,
                'sl_20_price' => $sl20,
                'tp_15_price' => $tp15,
                'sl_30_price' => $sl30,
                'oisq_diff_pct' => $oisq,
                'vwap_price' => $vwapPrice,
                'vwap_side' => $vwapSide,
                'checklist' => $checklist,
            ];
        }

        if (!empty($triggeredAlerts)) {
            $base['status'] = 'TRIGGERED';
        }

        $base['alerts'] = $triggeredAlerts;
        $base['newly_logged_count'] = $newlyLogged;
        $base['today_alert_count'] = Schema::hasTable('trend_level_testing_alerts')
            ? TrendLevelTestingAlert::whereDate('trade_date', $tradeDate)->count()
            : 0;

        return $base;
    }

    protected function resolveSpotAndVwap(string $tradeDate): array
    {
        $spotLtp = null;
        $vwapPrice = null;
        $vwapSide = 'unknown';

        // Try live ohlc_quotes first (1m/5m intraday)
        if (Schema::hasTable('ohlc_quotes')) {
            $latest = DB::table('ohlc_quotes')
                ->where('instrument_type', 'INDEX')
                ->whereIn('trading_symbol', ['Nifty 50', 'NIFTY'])
                ->whereDate('created_at', $tradeDate)
                ->orderByDesc('id')
                ->first();
            if ($latest && isset($latest->last_price) && (float) $latest->last_price > 0) {
                $spotLtp = round((float) $latest->last_price, 2);
            }
        }

        // Compute running VWAP from future_5m_flow_candles if available (has real futures volume!)
        if (Schema::hasTable('future_5m_flow_candles')) {
            $fRows = DB::table('future_5m_flow_candles')
                ->where('trade_date', $tradeDate)
                ->orderBy('candle_time')
                ->get(['high', 'low', 'close', 'total_qty']);
            if ($fRows->isNotEmpty()) {
                $cumPV = 0.0;
                $cumV = 0.0;
                foreach ($fRows as $fr) {
                    $tp = ((float) $fr->high + (float) $fr->low + (float) $fr->close) / 3.0;
                    $v = (float) ($fr->total_qty ?? 0);
                    if ($v > 0) {
                        $cumPV += $tp * $v;
                        $cumV += $v;
                    }
                }
                if ($cumV > 0) {
                    $vwapPrice = round($cumPV / $cumV, 2);
                }
                if ($spotLtp === null) {
                    $spotLtp = round((float) $fRows->last()->close, 2);
                }
            }
        }

        if ($spotLtp !== null && $vwapPrice !== null && $vwapPrice > 0) {
            $vwapSide = $spotLtp >= $vwapPrice ? 'above' : 'below';
        }

        return [
            'spot_ltp' => $spotLtp,
            'vwap_price' => $vwapPrice,
            'vwap_side' => $vwapSide,
        ];
    }

    protected function resolveAtmCeLtp(string $tradeDate, ?string $expiryDate, ?int $atmStrike): ?float
    {
        if (!$atmStrike || !Schema::hasTable('ohlc_quotes')) {
            return null;
        }

        $q = DB::table('ohlc_quotes')
            ->where('trading_symbol', 'NIFTY')
            ->where('instrument_type', 'CE')
            ->where('strike_price', $atmStrike)
            ->whereDate('created_at', $tradeDate);

        if ($expiryDate) {
            $q->where('expiry_date', $expiryDate);
        }

        $row = $q->orderByDesc('id')->first();
        return ($row && isset($row->last_price) && (float) $row->last_price > 0)
            ? round((float) $row->last_price, 2)
            : null;
    }

    protected function resolveAbsorptionSnapshot(string $tradeDate, string $barSlot): array
    {
        $hasData = false;
        $confirmed = false;
        $situation = null;
        $icebergEvents = 0;

        if (Schema::hasTable('future_5m_flow_candles')) {
            $flow = DB::table('future_5m_flow_candles')
                ->where('trade_date', $tradeDate)
                ->orderByDesc('candle_time')
                ->first();
            if ($flow) {
                $hasData = true;
                $situation = $flow->situation ?? null;
                if ($situation && stripos($situation, 'ABSORB') !== false) {
                    $confirmed = true;
                }
            }
        }

        if (Schema::hasTable('order_flow_micro_events')) {
            $evs = DB::table('order_flow_micro_events')
                ->where('symbol', 'NIFTY')
                ->where('trade_date', $tradeDate)
                ->where('minute_time', '>=', $barSlot)
                ->get();
            if ($evs->isNotEmpty()) {
                $hasData = true;
                foreach ($evs as $ev) {
                    $t = strtoupper((string) ($ev->event_type ?? ''));
                    if ($t === 'ICEBERG' || $t === 'RELOAD') {
                        $icebergEvents++;
                        if ((int) ($ev->score ?? 0) >= 60) {
                            $confirmed = true;
                        }
                    }
                }
            }
        }

        return [
            'has_data' => $hasData,
            'confirmed' => $confirmed,
            'situation' => $situation,
            'iceberg_or_reload_events' => $icebergEvents,
        ];
    }

    protected function floorTo5Min(string $hhmm): string
    {
        $parts = explode(':', $hhmm);
        if (count($parts) !== 2) {
            return $hhmm;
        }
        return sprintf('%02d:%02d', (int) $parts[0], (int) floor(((int) $parts[1]) / 5) * 5);
    }
}
