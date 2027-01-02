<?php

namespace App\Services;

use App\Models\UnifiedAlertLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enterprise Stateful Basket C Desk Service.
 *
 * Implements the verified, non-expiry, margin-hedged Basket C strategy (under ₹8.4L margin):
 * - 18 Short Lots (9 CE + 9 PE) centered at ATM (or ATM ±50 when 150pt-Stepped OI >= ±25%)
 * - 18 Protective Long Hedge Lots (9 CE + 9 PE) at center ±450 (configurable)
 * - Entry: 09:50 AM IST | Exit: 1:1 MTM (±₹10,000 default) or 14:30 PM IST
 * - Bonus Card: X1 A+ Sniper (150pt-Stepped OI |diff_pct| >= 40% held 60m -> Buy ITM ~0.65 delta, 40/40 opt pts)
 *
 * Strictly causal (zero look-ahead) & 100% stateful across every 5m bar.
 */
class BasketCDeskService
{
    public const SOURCE = 'BASKET_C_DESK';
    public const PAIR_SYMBOL = 'NIFTY_BASKET_C';
    public const LOT_QTY = 75;
    public const EST_DAY_COST_RS = 1440; // 18 short (~₹60/lot) + 18 hedge (~₹20/lot)

    // Exact Basket C short legs [offset_from_center => [CE_lots, PE_lots]]
    public const BASKET_C = [
        -150 => [0, 1],
        -100 => [0, 2],
        -50  => [1, 3],
        0    => [2, 2],
        50   => [3, 1],
        100  => [2, 0],
        150  => [1, 0],
    ];

    public function evaluate(
        string $tradeDate,
        ?string $asOfTime = null,
        int $hedgeDist = 450,
        int $targetRs = 10000,
        bool $persistAlerts = false,
        bool $enableBeLock = true
    ): array {
        $date = Carbon::parse($tradeDate, 'Asia/Kolkata')->toDateString();
        $cutoff = $asOfTime ? substr($asOfTime, 0, 5) : null;
        $hedgeDist = in_array($hedgeDist, [400, 450, 500], true) ? $hedgeDist : 450;
        $targetRs = max(3000, min(50000, $targetRs));

        // 1. Load 5m Trending OI fixed/stepped state
        $oiBars = $this->loadTrendingOiBars($date, $cutoff);
        $isExpiry = !empty($oiBars) ? (bool) ($oiBars[0]['is_expiry_day'] ?? false) : false;
        $expiryDate = !empty($oiBars) ? (string) ($oiBars[0]['expiry_date'] ?? '') : '';

        // 2. Fallback expiry check from oi_5m_summary if trending_oi_fixed_5m hasn't backfilled today yet
        if ($expiryDate === '' && Schema::hasTable('oi_5m_summary')) {
            $exp = DB::table('oi_5m_summary')
                ->where('symbol', 'NIFTY')
                ->where('trade_date', $date)
                ->where('expiry_date', '>=', $date)
                ->min('expiry_date');
            if ($exp) {
                $expiryDate = substr((string) $exp, 0, 10);
                $isExpiry = ($expiryDate === $date);
            }
        }

        // 3. Determine stateful OI X-Factors & early 09:15–09:50 range across the session up to $cutoff
        $x1Streak = 0;
        $x1Dir = 0;
        $x1TriggeredAt = null;
        $x1TriggerDir = null;
        $x1TriggerSpot = null;

        $x3Cooldown = 0;
        $x3PeakDir = 0;
        $x3TriggeredAt = null;
        $x3RevDir = null;

        $oiAt0950 = null;
        $latestOi = !empty($oiBars) ? end($oiBars) : null;
        $earlyHigh = null;
        $earlyLow = null;

        foreach ($oiBars as $b) {
            $hm = $b['bar_time'];
            $p = (float) $b['step_net_diff_pct'];

            if ($hm <= '09:50') {
                $bh = isset($b['spot_high']) ? (float) $b['spot_high'] : (float) $b['spot_close'];
                $bl = isset($b['spot_low']) ? (float) $b['spot_low'] : (float) $b['spot_close'];
                $earlyHigh = $earlyHigh === null ? $bh : max($earlyHigh, $bh);
                $earlyLow = $earlyLow === null ? $bl : min($earlyLow, $bl);
            }

            if ($hm === '09:50' || ($oiAt0950 === null && $hm >= '09:50' && $hm <= '10:00')) {
                $oiAt0950 = $b;
            }

            // X1 A+ Sniper hold counter (|diff_pct| >= 40% continuously)
            $dir = abs($p) >= 40.0 ? ($p > 0 ? 1 : -1) : 0;
            if ($dir !== 0 && $dir === $x1Dir) {
                $x1Streak++;
            } elseif ($dir !== 0) {
                $x1Dir = $dir;
                $x1Streak = 1;
            } else {
                $x1Dir = 0;
                $x1Streak = 0;
            }
            if ($x1Streak === 12 && $x1TriggeredAt === null && $hm <= '13:30') {
                $x1TriggeredAt = $hm;
                $x1TriggerDir = $x1Dir === 1 ? 'CE' : 'PE';
                $x1TriggerSpot = (float) $b['spot_close'];
            }

            // X3 Cooldown Reversal (drop >= 100% from peak held 6 bars / 30m)
            $pkDir = (int) $b['step_peak_dir'];
            $ret = (float) $b['step_retrace_pct'];
            if ($hm >= '09:30' && $hm <= '13:30' && $pkDir !== 0 && $ret >= 100.0) {
                if ($x3PeakDir === $pkDir) {
                    $x3Cooldown++;
                } else {
                    $x3PeakDir = $pkDir;
                    $x3Cooldown = 1;
                }
                if ($x3Cooldown === 6 && $x3TriggeredAt === null) {
                    $x3TriggeredAt = $hm;
                    $x3RevDir = $pkDir === 1 ? 'PE' : 'CE';
                }
            } else {
                $x3Cooldown = 0;
                $x3PeakDir = 0;
            }
        }

        // X2 Exhaustion guard on latest bar
        $x2D30 = $latestOi ? (float) ($latestOi['fixed_d30m_pct'] ?? 0) : 0.0;
        $x2D15 = $latestOi ? (float) ($latestOi['step_d15m_pct'] ?? 0) : 0.0;
        $x2Exhausted = (abs($x2D30) >= 25.0 || abs($x2D15) >= 50.0);

        // 4. Entry & Center Shift Decision (09:50 AM lock)
        $entryBar = $oiAt0950;
        $entryReady = ($entryBar !== null);
        $entrySpot = $entryBar ? (float) $entryBar['spot_close'] : ($latestOi ? (float) $latestOi['spot_close'] : 0.0);
        $atmStrike = $entrySpot > 0 ? (int) (round($entrySpot / 50) * 50) : 0;
        $oiPct0950 = $entryBar ? (float) $entryBar['step_net_diff_pct'] : ($latestOi ? (float) $latestOi['step_net_diff_pct'] : 0.0);

        $shiftPts = 0;
        $biasLabel = 'BALANCED';
        if ($oiPct0950 >= 25.0) {
            $shiftPts = 50;
            $biasLabel = 'BULLISH SHIFT (+50)';
        } elseif ($oiPct0950 <= -25.0) {
            $shiftPts = -50;
            $biasLabel = 'BEARISH SHIFT (-50)';
        }
        $centerStrike = $atmStrike > 0 ? ($atmStrike + $shiftPts) : 0;

        // 5. Simulate exact hedged Basket C MTM curve (09:50 -> min(cutoff, 14:30))
        $legs = [];
        $curve = [];
        $tradeStatus = 'WAITING';
        $exitReason = null;
        $exitTime = null;
        $currentPnlRs = 0.0;
        $maxProfitRs = 0.0;
        $maxLossRs = 0.0;
        $entryCreditRs = 0.0;
        $entryStraddlePct = null;
        $entryStraddlePts = null;
        $vwapSeries = [];
        $activeStopRs = (float) -$targetRs;
        $beLocked = false;
        $beLockedAt = null;
        $beTriggerRs = 5000.0;
        $beLockLevelRs = 500.0;
        $oiByHm = [];
        foreach ($oiBars as $ob) {
            $oiByHm[$ob['bar_time']] = $ob;
        }

        if ($isExpiry) {
            $tradeStatus = 'SKIP_EXPIRY';
        } elseif (!$entryReady) {
            $tradeStatus = 'OBSERVING_PRE_0950';
        } elseif ($expiryDate !== '' && $centerStrike > 0) {
            $endHm = ($cutoff && $cutoff < '14:30') ? $cutoff : '14:30';
            $lo = $centerStrike - $hedgeDist;
            $hi = $centerStrike + $hedgeDist;

            $rawChain = DB::table('option_chains_history')
                ->where('underlying_key', 'NSE_INDEX|Nifty 50')
                ->where('expiry', $expiryDate)
                ->whereBetween('captured_at', ["{$date} 09:50:00", "{$date} {$endHm}:59"])
                ->whereBetween('strike_price', [$lo, $hi])
                ->select('captured_at', 'strike_price', 'option_type', 'ltp', 'delta', 'volume')
                ->orderBy('captured_at')
                ->get();

            $snaps = [];
            foreach ($rawChain as $r) {
                $ltp = (float) $r->ltp;
                if ($ltp <= 0) continue;
                $snaps[$r->captured_at][(int) round((float) $r->strike_price)][$r->option_type] = [
                    'ltp'   => $ltp,
                    'delta' => $r->delta !== null ? (float) $r->delta : null,
                    'vol'   => (float) ($r->volume ?? 0),
                ];
            }
            $tsList = array_keys($snaps);
            sort($tsList);

            if (!empty($tsList)) {
                $eSnap = $snaps[$tsList[0]];
                $lSnap = $snaps[end($tsList)];

                if ($atmStrike > 0 && isset($eSnap[$atmStrike]['CE']['ltp'], $eSnap[$atmStrike]['PE']['ltp'])) {
                    $entryStraddlePts = round($eSnap[$atmStrike]['CE']['ltp'] + $eSnap[$atmStrike]['PE']['ltp'], 2);
                    $entryStraddlePct = $entrySpot > 0 ? round(($entryStraddlePts / $entrySpot) * 100, 3) : null;
                }

                $shortEntrySum = 0.0;
                $hedgeEntrySum = 0.0;
                $complete = true;

                // Build short legs table
                foreach (self::BASKET_C as $off => [$ceL, $peL]) {
                    $k = $centerStrike + $off;
                    $ceE = $eSnap[$k]['CE']['ltp'] ?? null;
                    $peE = $eSnap[$k]['PE']['ltp'] ?? null;
                    $ceC = $lSnap[$k]['CE']['ltp'] ?? $ceE;
                    $peC = $lSnap[$k]['PE']['ltp'] ?? $peE;
                    if (($ceL > 0 && $ceE === null) || ($peL > 0 && $peE === null)) {
                        $complete = false;
                    }
                    if ($ceL > 0 && $ceE !== null) $shortEntrySum += $ceE * $ceL;
                    if ($peL > 0 && $peE !== null) $shortEntrySum += $peE * $peL;

                    $legs[] = [
                        'strike'  => $k,
                        'offset'  => $off,
                        'role'    => $off === 0 ? 'CENTER' : 'SHORT',
                        'ce_lots' => $ceL,
                        'ce_side' => 'SELL',
                        'ce_ent'  => $ceE !== null ? round($ceE, 2) : null,
                        'ce_ltp'  => $ceC !== null ? round($ceC, 2) : null,
                        'pe_lots' => $peL,
                        'pe_side' => 'SELL',
                        'pe_ent'  => $peE !== null ? round($peE, 2) : null,
                        'pe_ltp'  => $peC !== null ? round($peC, 2) : null,
                    ];
                }

                // Protective hedges (9 CE at center + hedgeDist, 9 PE at center - hedgeDist)
                $hCeK = $centerStrike + $hedgeDist;
                $hPeK = $centerStrike - $hedgeDist;
                $hCeE = $eSnap[$hCeK]['CE']['ltp'] ?? null;
                $hPeE = $eSnap[$hPeK]['PE']['ltp'] ?? null;
                $hCeC = $lSnap[$hCeK]['CE']['ltp'] ?? $hCeE;
                $hPeC = $lSnap[$hPeK]['PE']['ltp'] ?? $hPeE;

                if ($hCeE === null || $hPeE === null) {
                    $complete = false;
                } else {
                    $hedgeEntrySum = ($hCeE * 9) + ($hPeE * 9);
                }

                array_unshift($legs, [
                    'strike'  => $hPeK,
                    'offset'  => -$hedgeDist,
                    'role'    => 'HEDGE',
                    'ce_lots' => 0, 'ce_side' => 'BUY', 'ce_ent' => null, 'ce_ltp' => null,
                    'pe_lots' => 9, 'pe_side' => 'BUY',
                    'pe_ent'  => $hPeE !== null ? round($hPeE, 2) : null,
                    'pe_ltp'  => $hPeC !== null ? round($hPeC, 2) : null,
                ]);
                $legs[] = [
                    'strike'  => $hCeK,
                    'offset'  => $hedgeDist,
                    'role'    => 'HEDGE',
                    'ce_lots' => 9, 'ce_side' => 'BUY',
                    'ce_ent'  => $hCeE !== null ? round($hCeE, 2) : null,
                    'ce_ltp'  => $hCeC !== null ? round($hCeC, 2) : null,
                    'pe_lots' => 0, 'pe_side' => 'BUY', 'pe_ent' => null, 'pe_ltp' => null,
                ];

                if ($complete) {
                    $entryNetShort = $shortEntrySum - $hedgeEntrySum;
                    $entryCreditRs = round($entryNetShort * self::LOT_QTY, 0);
                    $tradeStatus = 'ACTIVE';
                    $prevPnlRs = null;
                    $cumPv = 0.0;
                    $cumVol = 0.0;
                    $prevTotVol = null;

                    foreach ($tsList as $ts) {
                        $hm = substr($ts, 11, 5);
                        if ($hm > '14:30') break;
                        $s = $snaps[$ts];
                        $sv = 0.0; $totVol = 0.0; $ok = true;
                        foreach (self::BASKET_C as $off => [$ceL, $peL]) {
                            $k = $centerStrike + $off;
                            if ($ceL > 0) { if (!isset($s[$k]['CE'])) { $ok = false; break; } $sv += $s[$k]['CE']['ltp'] * $ceL; $totVol += $s[$k]['CE']['vol'] * $ceL; }
                            if ($peL > 0) { if (!isset($s[$k]['PE'])) { $ok = false; break; } $sv += $s[$k]['PE']['ltp'] * $peL; $totVol += $s[$k]['PE']['vol'] * $peL; }
                        }
                        if (!$ok || !isset($s[$hCeK]['CE'], $s[$hPeK]['PE'])) continue;
                        $hv = ($s[$hCeK]['CE']['ltp'] * 9) + ($s[$hPeK]['PE']['ltp'] * 9);
                        $pnlRs = round(($entryNetShort - ($sv - $hv)) * self::LOT_QTY, 0);
                        $maxProfitRs = max($maxProfitRs, $pnlRs);
                        $maxLossRs = min($maxLossRs, $pnlRs);
                        $currentPnlRs = $pnlRs;

                        // True cumulative Volume-Weighted VWAP of the Basket C short combined premium
                        $dVol = $prevTotVol !== null ? max(0.0, $totVol - $prevTotVol) : 0.0;
                        $prevTotVol = $totVol;
                        $weightVol = $dVol > 0 ? $dVol : 1.0;
                        $cumPv += $sv * $weightVol;
                        $cumVol += $weightVol;
                        $vwapVal = $cumVol > 0 ? ($cumPv / $cumVol) : $sv;
                        $vwapSeries[] = [
                            'time'       => $hm,
                            'premium'    => round($sv, 2),
                            'vwap'       => round($vwapVal, 2),
                            'diff'       => round($sv - $vwapVal, 2),
                            'above_vwap' => $sv > $vwapVal,
                        ];

                        // Proven BE lock: once peak >= +₹5,000, ratchet stop to +₹500 (WR 66.7% -> 78.1%, PF 1.76 -> 2.28)
                        if ($enableBeLock && !$beLocked && $maxProfitRs >= $beTriggerRs && $beLockLevelRs > $activeStopRs) {
                            $activeStopRs = $beLockLevelRs;
                            $beLocked = true;
                            $beLockedAt = $hm;
                        }

                        // Map nearest 5m bucket for OI context
                        $hmParts = explode(':', $hm);
                        $bMin = intdiv(((int) $hmParts[0]) * 60 + (int) $hmParts[1], 5) * 5;
                        $bHm = sprintf('%02d:%02d', intdiv($bMin, 60), $bMin % 60);
                        $oiRef = $oiByHm[$bHm] ?? null;

                        $deltaRs = $prevPnlRs === null ? 0 : round($pnlRs - $prevPnlRs, 0);
                        $prevPnlRs = $pnlRs;

                        $curve[] = [
                            'time'     => $hm,
                            'pnl_rs'   => $pnlRs,
                            'delta_rs' => $deltaRs,
                            'peak_rs'  => $maxProfitRs,
                            'stop_rs'  => $activeStopRs,
                            'spot'     => $oiRef ? round((float) $oiRef['spot_close'], 1) : null,
                            'oi_pct'   => $oiRef ? round((float) $oiRef['step_net_diff_pct'], 1) : null,
                            'be_armed' => $beLocked,
                        ];

                        if ($pnlRs >= $targetRs) {
                            $tradeStatus = 'TARGET_HIT';
                            $exitReason = "+₹" . number_format($targetRs) . " 1:1 Target Hit";
                            $exitTime = $hm;
                            $currentPnlRs = $targetRs;
                            break;
                        }
                        if ($pnlRs <= $activeStopRs) {
                            $tradeStatus = $beLocked ? 'BE_LOCK_EXIT' : 'SL_HIT';
                            $exitReason = $beLocked
                                ? "Trailing BE Lock Hit (+₹" . number_format($activeStopRs) . " saved!)"
                                : "-₹" . number_format($targetRs) . " 1:1 Stop-Loss Hit";
                            $exitTime = $hm;
                            $currentPnlRs = $activeStopRs;
                            break;
                        }
                    }

                    if ($tradeStatus === 'ACTIVE' && ($cutoff === null || $cutoff >= '14:30') && !empty($curve) && end($curve)['time'] >= '14:25') {
                        $tradeStatus = 'TIME_EXIT';
                        $exitReason = '14:30 IST Hard Time Exit';
                        $exitTime = end($curve)['time'];
                    }
                } else {
                    $tradeStatus = 'DATA_INCOMPLETE';
                }
            }
        }

        // 6. Pick recommended ITM ~0.65 delta option if X1 A+ Sniper fired
        $sniperContract = null;
        if ($x1TriggeredAt !== null && $expiryDate !== '' && $x1TriggerSpot > 0) {
            $sniperContract = $this->findItmSniperContract($date, $x1TriggeredAt, $expiryDate, $x1TriggerSpot, $x1TriggerDir);
        }

        // 7. Proven 3-Guard Quality Filter (verified 2025 Thu-exp + 2026 Tue-exp)
        $dow = Carbon::parse($date, 'Asia/Kolkata')->format('D');
        $isMonday = ($dow === 'Mon');
        $earlyRangePts = ($earlyHigh !== null && $earlyLow !== null) ? round($earlyHigh - $earlyLow, 1) : null;
        $earlyRangeOk = ($earlyRangePts === null || $earlyRangePts <= 150.0);
        $straddleOk = ($entryStraddlePct === null || $entryStraddlePct < 1.00);

        $guardFailures = [];
        if ($isExpiry) $guardFailures[] = 'Expiry Day (margin ₹13–14L)';
        if ($isMonday) $guardFailures[] = 'Monday (2× Never-Green rate; -₹47k net historically)';
        if (!$earlyRangeOk) $guardFailures[] = "Wild Morning Range ({$earlyRangePts} pts > 150)";
        if (!$straddleOk) $guardFailures[] = "High-IV Straddle ({$entryStraddlePct}% ≥ 1.00% of spot)";

        $qualityVerdict = $isExpiry ? 'SKIP_EXPIRY' : (empty($guardFailures) ? 'GO' : 'CAUTION_SKIP');

        // 8. Build Step-by-Step Decision Checklist (Confidence & Discipline Panel)
        $steps = [
            [
                'step'   => 1,
                'title'  => 'Non-Expiry Day',
                'status' => $isExpiry ? 'FAIL' : 'PASS',
                'detail' => $isExpiry
                    ? "TODAY IS EXPIRY ({$expiryDate}) — Margin spikes to ₹13–14L. Do NOT enter."
                    : "Expiry {$expiryDate} — hedged margin stays under ₹8.4L.",
            ],
            [
                'step'   => 2,
                'title'  => 'Non-Monday Filter',
                'status' => $isMonday ? 'FAIL' : 'PASS',
                'detail' => $isMonday
                    ? "MONDAY ({$dow}) — 13.7% Never-Green rate, -₹47k net across 73 days. Recommend SKIP."
                    : "{$dow} — 77.1% WR (+₹3.02L net across 236 days).",
            ],
            [
                'step'   => 3,
                'title'  => 'Early Range ≤ 150 pts',
                'status' => $earlyRangePts === null ? 'WAIT' : ($earlyRangeOk ? 'PASS' : 'FAIL'),
                'detail' => $earlyRangePts === null
                    ? 'Measuring 09:15–09:50 high/low range...'
                    : "09:15–09:50 range = {$earlyRangePts} pts " . ($earlyRangeOk ? '(calm ✓ — 77.2% WR)' : '(> 150 wild — 66.2% WR, skip!)'),
            ],
            [
                'step'   => 4,
                'title'  => 'Straddle < 1.00% Spot',
                'status' => $entryStraddlePct === null ? 'WAIT' : ($straddleOk ? 'PASS' : 'FAIL'),
                'detail' => $entryStraddlePct === null
                    ? 'Waiting for 09:50 ATM straddle premium...'
                    : "ATM straddle ₹{$entryStraddlePts} ({$entryStraddlePct}% of spot) " . ($straddleOk ? '(normal IV ✓ — 78.0% WR, PF 2.56)' : '(high IV ≥ 1.0% — skip!)'),
            ],
            [
                'step'   => 5,
                'title'  => '09:50 OI Shift + ±₹' . number_format($targetRs),
                'status' => in_array($tradeStatus, ['SL_HIT'], true) ? 'FAIL' : ($tradeStatus === 'TARGET_HIT' ? 'PASS' : 'ACTIVE'),
                'detail' => "OI " . sprintf('%+.1f%%', $oiPct0950) . " → {$biasLabel} | Hard 1:1 ±₹" . number_format($targetRs) . ($enableBeLock ? ' + BE@₹5k.' : '.'),
            ],
        ];

        // Persist key state alerts idempotently into unified_alert_logs
        if ($persistAlerts && in_array($tradeStatus, ['TARGET_HIT', 'SL_HIT'], true)) {
            UnifiedAlertLog::record([
                'alert_key'  => "BASKETC:{$tradeStatus}:{$date}:{$hedgeDist}:{$targetRs}",
                'source'     => self::SOURCE,
                'alert_type' => $tradeStatus,
                'symbol'     => self::PAIR_SYMBOL,
                'trade_date' => $date,
                'timeframe'  => '5m',
                'direction'  => $tradeStatus === 'TARGET_HIT' ? 'BULLISH' : 'BEARISH',
                'badge'      => $tradeStatus === 'TARGET_HIT' ? 'TARGET HIT' : 'SL HIT',
                'title'      => $exitReason ?? $tradeStatus,
                'detail'     => "Center: {$centerStrike} | Hedge: ±{$hedgeDist} | PnL: ₹" . number_format($currentPnlRs),
                'price'      => $entrySpot ?: null,
                'bar_time'   => $exitTime ?: ($latestOi['bar_time'] ?? null),
            ]);
        }

        if ($persistAlerts && $x1TriggeredAt !== null) {
            UnifiedAlertLog::record([
                'alert_key'  => "X1_SNIPER:{$date}:{$x1TriggerDir}:{$x1TriggeredAt}",
                'source'     => self::SOURCE,
                'alert_type' => 'X1_SNIPER_60M',
                'symbol'     => 'NIFTY',
                'trade_date' => $date,
                'timeframe'  => '5m',
                'direction'  => $x1TriggerDir === 'CE' ? 'BULLISH' : 'BEARISH',
                'badge'      => "X1 A+ {$x1TriggerDir}",
                'title'      => "X1 A+ Sniper: |OI diff| ≥ 40% held 60m → BUY ITM {$x1TriggerDir}",
                'detail'     => $sniperContract ? "Strike {$sniperContract['strike']} {$x1TriggerDir} (Δ {$sniperContract['delta']}) @ ₹{$sniperContract['ltp']}" : 'Trigger logged',
                'price'      => $x1TriggerSpot,
                'bar_time'   => $x1TriggeredAt,
            ]);
        }

        // Latest spot distance vs safe corridor (center ± 100 pts)
        $latestSpot = $latestOi ? (float) $latestOi['spot_close'] : $entrySpot;
        $corridorDist = ($centerStrike > 0 && $latestSpot > 0) ? round($latestSpot - $centerStrike, 1) : 0.0;

        return [
            'trade_date'     => $date,
            'as_of'          => $latestOi['bar_time'] ?? ($cutoff ?: '--:--'),
            'expiry_date'    => $expiryDate,
            'is_expiry_day'  => $isExpiry,
            'hedge_dist'     => $hedgeDist,
            'target_rs'      => $targetRs,
            'est_cost_rs'    => self::EST_DAY_COST_RS,
            'margin_note'    => 'Under ₹8.4L (non-expiry w/ ±' . $hedgeDist . ' hedges)',
            'status'         => $tradeStatus,
            'exit_reason'    => $exitReason,
            'exit_time'      => $exitTime,
            'entry_spot'     => round($entrySpot, 2),
            'latest_spot'    => round($latestSpot, 2),
            'atm_strike'     => $atmStrike,
            'center_strike'  => $centerStrike,
            'shift_pts'      => $shiftPts,
            'bias_label'     => $biasLabel,
            'oi_pct_0950'    => round($oiPct0950, 1),
            'quality'        => [
                'verdict'       => $qualityVerdict,
                'dow'           => $dow,
                'is_monday'     => $isMonday,
                'early_range'   => $earlyRangePts,
                'straddle_pts'  => $entryStraddlePts,
                'straddle_pct'  => $entryStraddlePct,
                'failures'      => $guardFailures,
            ],
            'corridor'       => [
                'low'       => $centerStrike > 0 ? $centerStrike - 100 : null,
                'high'      => $centerStrike > 0 ? $centerStrike + 100 : null,
                'dist_pts'  => $corridorDist,
                'is_inside' => abs($corridorDist) <= 100,
            ],
            'mtm'            => [
                'entry_credit_rs' => $entryCreditRs,
                'current_pnl_rs'  => $currentPnlRs,
                'net_after_cost'  => round($currentPnlRs - self::EST_DAY_COST_RS, 0),
                'max_profit_rs'   => $maxProfitRs,
                'max_loss_rs'     => $maxLossRs,
                'active_stop_rs'  => $activeStopRs,
                'be_lock_enabled' => $enableBeLock,
                'be_locked'       => $beLocked,
                'be_locked_at'    => $beLockedAt,
                'be_trigger_rs'   => $beTriggerRs,
                'be_level_rs'     => $beLockLevelRs,
                'progress_pct'    => $targetRs > 0 ? round(max(-100, min(100, ($currentPnlRs / $targetRs) * 100)), 1) : 0,
            ],
            'xfactor'        => [
                'latest_oi_pct'   => $latestOi ? round((float) $latestOi['step_net_diff_pct'], 1) : 0.0,
                'step_anchor'     => $latestOi ? (int) $latestOi['step_anchor_strike'] : null,
                'step_shifts'     => $latestOi ? (int) $latestOi['step_shift_count'] : 0,
                'x1_streak_bars'  => $x1Streak,
                'x1_streak_mins'  => $x1Streak * 5,
                'x1_dir'          => $x1Dir === 1 ? 'CE' : ($x1Dir === -1 ? 'PE' : 'NEUTRAL'),
                'x1_triggered_at' => $x1TriggeredAt,
                'x1_trigger_dir'  => $x1TriggerDir,
                'sniper_contract' => $sniperContract,
                'x2_d30m_pct'     => round($x2D30, 1),
                'x2_d15m_pct'     => round($x2D15, 1),
                'x2_exhausted'    => $x2Exhausted,
                'x3_cooldown_bars'=> $x3Cooldown,
                'x3_cooldown_mins'=> $x3Cooldown * 5,
                'x3_triggered_at' => $x3TriggeredAt,
                'x3_rev_dir'      => $x3RevDir,
            ],
            'steps'          => $steps,
            'legs'           => $legs,
            'curve'          => $curve,
            'vwap_series'    => $vwapSeries,
            'combined_url'   => ($centerStrike > 0 && $expiryDate !== '')
                ? url('/combined-premium-analysis') . '?' . http_build_query([
                    'put_strikes'  => [$centerStrike - 150, $centerStrike - 100, $centerStrike - 50, $centerStrike],
                    'call_strikes' => [$centerStrike, $centerStrike + 50, $centerStrike + 100, $centerStrike + 150],
                    'expiry'       => $expiryDate,
                    'date'         => "{$date} 09:15:00",
                    'chart_view'   => 'combined',
                ])
                : null,
            'oi_series'      => array_map(fn ($b) => [
                'time'     => $b['bar_time'],
                'pct'      => round((float) $b['step_net_diff_pct'], 1),
                'spot'     => round((float) $b['spot_close'], 1),
                'retrace'  => round((float) $b['step_retrace_pct'], 1),
                'anchor'   => (int) $b['step_anchor_strike'],
            ], $oiBars),
        ];
    }

    private function loadTrendingOiBars(string $date, ?string $cutoff): array
    {
        if (!Schema::hasTable('trending_oi_fixed_5m')) {
            return [];
        }
        $q = DB::table('trending_oi_fixed_5m')
            ->where('symbol', 'NIFTY')
            ->where('trade_date', $date);
        if ($cutoff) {
            $q->where('bar_time', '<=', $cutoff);
        }
        return $q->orderBy('bar_time')
            ->get([
                'bar_time', 'expiry_date', 'is_expiry_day', 'spot_high', 'spot_low', 'spot_close',
                'step_anchor_strike', 'step_shift_count', 'step_net_diff_pct',
                'step_peak_dir', 'step_retrace_pct', 'step_d15m_pct', 'fixed_d30m_pct',
            ])
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    private function findItmSniperContract(string $date, string $trigTime, string $exp, float $spot, string $optType): ?array
    {
        $parts = explode(':', $trigTime);
        $endMin = (int) $parts[0] * 60 + (int) $parts[1] + 4;
        $endStr = sprintf('%02d:%02d:59', intdiv($endMin, 60), $endMin % 60);
        $cap = DB::table('option_chains_history')
            ->where('underlying_key', 'NSE_INDEX|Nifty 50')
            ->where('expiry', $exp)
            ->whereBetween('captured_at', ["{$date} {$trigTime}:00", "{$date} {$endStr}"])
            ->max('captured_at');
        if (!$cap) return null;

        $atm = (int) (round($spot / 50) * 50);
        $cands = DB::table('option_chains_history')
            ->where('underlying_key', 'NSE_INDEX|Nifty 50')
            ->where('expiry', $exp)
            ->where('captured_at', $cap)
            ->where('option_type', $optType)
            ->whereBetween('strike_price', [$atm - 300, $atm + 300])
            ->get(['strike_price', 'ltp', 'delta']);

        $best = null;
        $bestDiff = 999;
        foreach ($cands as $c) {
            if ($c->delta === null || (float) $c->ltp <= 0) continue;
            $ad = abs((float) $c->delta);
            if ($ad >= 0.55 && $ad <= 0.78 && abs($ad - 0.65) < $bestDiff) {
                $bestDiff = abs($ad - 0.65);
                $best = $c;
            }
        }
        if (!$best) return null;
        $ltp = (float) $best->ltp;
        return [
            'strike' => (int) round((float) $best->strike_price),
            'type'   => $optType,
            'delta'  => round(abs((float) $best->delta), 2),
            'ltp'    => round($ltp, 2),
            'tp_ltp' => round($ltp + 40.0, 2),
            'sl_ltp' => round(max(0.5, $ltp - 40.0), 2),
        ];
    }
}
