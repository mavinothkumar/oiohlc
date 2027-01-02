<?php

namespace App\Services;

use App\Models\UnifiedAlertLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Research-Backed Stateful Dual-Index Thesis Engine (NIFTY × BANKNIFTY).
 *
 * Design pillars (peer-reviewed / institutional microstructure):
 * 1. Prior-day structural anchor (PDH/PDL/PDC/VAH/VAL/POC) as context, NOT blind continuation.
 * 2. First 30m Opening Range Observation (09:15–09:45 IST) — Gao, Han, Li & Zhou (2018, JFE)
 *    & Zarattini et al. (SSRN) ORB dynamics.
 * 3. Volume-weighted rolling Order Flow Imbalance (OFI / CVD) — Cont, Kukanov & Stoikov (2014,
 *    J. Financial Econometrics) & Easley, López de Prado & O'Hara (2012, RFS).
 * 4. Sticky HMM-style Hysteresis State Machine: asymmetric entry vs. hold bands,
 *    5m candle-close invalidation (ignores stop-hunt wicks), mandatory INVALIDATED cooldown,
 *    zero instant CE↔PE flips, designed for 0–2 high-conviction trades per session.
 * 5. Causal (zero look-ahead): live card, timeline strip, and backtest all execute the
 *    exact same bar-by-bar state machine.
 */
class DualIndexThesisService
{
    public const SOURCE = 'DUAL_THESIS';
    public const PAIR_SYMBOL = 'DUAL_NF_BN';

    // Asymmetric hysteresis thresholds (entry is strict; hold is wide)
    public const CONTROL_DEADBAND = 20.0;
    public const PREPARE_ENTRY_SCORE = 30.0;
    public const BUY_ENTRY_SCORE = 36.0;
    public const MAX_PRIMARY_TRADES_PER_DAY = 1;
    public const COOLDOWN_BARS_AFTER_INVALIDATION = 2;

    // Institutional risk discipline (zero chasing, protect winners from EOD giveback)
    public const MAX_RISK_PTS = 55.0;          // Do not enter if stop is farther than 55 NIFTY pts
    public const BREAKEVEN_TRIGGER_PTS = 45.0; // Move stop to BE+5 once MFE reaches +45 pts
    public const TRAIL_TRIGGER_PTS = 75.0;     // Activate trailing stop once MFE reaches +75 pts
    public const TRAIL_DISTANCE_PTS = 35.0;    // Trail 35 pts behind peak/trough on 5m close

    /**
     * Evaluate a single trading date bar-by-bar and return full causal state + timeline.
     */
    public function evaluate(string $tradeDate, ?string $asOfTime = null, bool $persistAlerts = false): array
    {
        $date = Carbon::parse($tradeDate, 'Asia/Kolkata')->toDateString();
        $cutoff = $asOfTime ? substr($asOfTime, 0, 5) : null;

        $nfStory = $this->loadStory('NIFTY', $date, $cutoff);
        $bnStory = $this->loadStory('BANKNIFTY', $date, $cutoff);
        $nfOf = $this->loadOrderFlow('NIFTY', $date, $cutoff);
        $bnOf = $this->loadOrderFlow('BANKNIFTY', $date, $cutoff);
        $nfOhlc = $this->loadOhlc('NSE_INDEX|Nifty 50', $date, $cutoff);
        $bnOhlc = $this->loadOhlc('NSE_INDEX|Nifty Bank', $date, $cutoff);
        $nfOi = $this->loadOi('NIFTY', $date, $cutoff);
        $bnOi = $this->loadOi('BANKNIFTY', $date, $cutoff);
        $nfT8 = $this->loadTop8('NIFTY', $date, $cutoff);
        $bnT8 = $this->loadTop8('BANKNIFTY', $date, $cutoff);

        // Prior-day context (strictly before $date — zero look-ahead)
        $priorDay = $this->loadPriorDayContext($date, $nfStory);
        $fiiContext = $this->loadPriorFiiContext($date);

        $allTimes = collect()
            ->merge(array_keys($nfOhlc))
            ->merge(array_keys($nfStory))
            ->merge(array_keys($nfOf))
            ->filter(fn ($t) => preg_match('/^\d{2}:\d{2}$/', $t) && $t >= '09:15' && $t <= '15:25')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $bars = [];
        $trades = [];
        $events = [];

        // Opening range tracking (09:15 → 09:40 closed = 6 five-minute bars covering 09:15–09:45)
        $orHigh = null;
        $orLow = null;
        $orOpen = null;
        $openPosition = 'UNKNOWN';

        // Sticky state machine variables
        $thesis = null; // null | ['dir'=>'BULLISH'|'BEARISH', 'phase'=>'PREPARE'|'BUY'|'HOLD', 'trigger_time'=>..., 'invalidation'=>..., 'entry_price'=>..., 'confirm_bars'=>int, 'peak'=>float, 'trough'=>float]
        $cooldownLeft = 0;
        $primaryTradesCount = 0;
        $flipCount = 0;
        $lastActiveDir = null;

        $rollingRanges = [];
        $rollingDeltas = [];
        $rollingVols = [];
        $rollingCvd = [];
        $prevSpot = null;

        foreach ($allTimes as $hm) {
            $nO = $nfOhlc[$hm] ?? null;
            $bO = $bnOhlc[$hm] ?? null;
            $nS = $nfStory[$hm] ?? null;
            $bS = $bnStory[$hm] ?? null;
            $nF = $nfOf[$hm] ?? null;
            $bF = $bnOf[$hm] ?? null;
            $nI = $nfOi[$hm] ?? null;
            $bI = $bnOi[$hm] ?? null;
            $nT = $nfT8[$hm] ?? null;
            $bT = $bnT8[$hm] ?? null;

            $open = $nO['o'] ?? $nS['o'] ?? $nF['o'] ?? $prevSpot ?? 0.0;
            $high = $nO['h'] ?? $nS['h'] ?? $nF['h'] ?? $open;
            $low = $nO['l'] ?? $nS['l'] ?? $nF['l'] ?? $open;
            $close = $nO['c'] ?? $nS['c'] ?? $nF['c'] ?? $open;
            if ($close <= 0) {
                continue;
            }
            $prevSpot = $close;
            $range = max(1.0, $high - $low);
            $rollingRanges[] = $range;
            if (count($rollingRanges) > 12) {
                array_shift($rollingRanges);
            }
            $atr = array_sum($rollingRanges) / max(1, count($rollingRanges));

            // Opening range (09:15–09:40 bars)
            if ($hm <= '09:40') {
                $orOpen = $orOpen ?? $open;
                $orHigh = $orHigh === null ? $high : max($orHigh, $high);
                $orLow = $orLow === null ? $low : min($orLow, $low);
                if ($openPosition === 'UNKNOWN' && $priorDay['has_data']) {
                    $openPosition = $this->classifyOpenVsPriorDay($orOpen, $priorDay);
                }
            }
            $orMid = ($orHigh !== null && $orLow !== null) ? round(($orHigh + $orLow) / 2, 2) : null;

            // Volume-weighted rolling OFI (last 3 bars) & CVD momentum
            $barDelta = (float) ($nF['net_delta'] ?? 0.0);
            $barVol = (float) ($nF['total_qty'] ?? 0.0);
            $barCvd = isset($nF['cvd']) ? (float) $nF['cvd'] : (end($rollingCvd) !== false ? end($rollingCvd) + $barDelta : $barDelta);

            $rollingDeltas[] = $barDelta;
            $rollingVols[] = $barVol;
            $rollingCvd[] = $barCvd;
            if (count($rollingDeltas) > 3) {
                array_shift($rollingDeltas);
                array_shift($rollingVols);
            }
            $sumVol3 = array_sum($rollingVols);
            $sumDel3 = array_sum($rollingDeltas);
            // OFI ratio normalized to [-100, +100] (Cont-Kukanov-Stoikov inspired)
            $ofi3b = $sumVol3 > 0 ? max(-100.0, min(100.0, ($sumDel3 / $sumVol3) * 260.0)) : 0.0;
            $cvdSlope = count($rollingCvd) >= 4
                ? $barCvd - $rollingCvd[count($rollingCvd) - 4]
                : $sumDel3;

            $bullAbs = (int) ($nF['bull_abs'] ?? 0);
            $bearAbs = (int) ($nF['bear_abs'] ?? 0);
            $absBias = max(-100.0, min(100.0, ($bullAbs - $bearAbs) * 25.0));

            // Slow structural scores
            $nfS15 = (float) ($nS['s15'] ?? 0.0);
            $nfSDay = (float) ($nS['sday'] ?? 0.0);
            $bnS15 = (float) ($bS['s15'] ?? 0.0);
            $bnSDay = (float) ($bS['sday'] ?? 0.0);
            $story15Blend = $bS ? (($nfS15 * 0.55) + ($bnS15 * 0.45)) : $nfS15;
            $storyDayBlend = $bS ? (($nfSDay * 0.55) + ($bnSDay * 0.45)) : $nfSDay;
            // Scale story scores cleanly to [-100, +100]
            $s15Norm = max(-100.0, min(100.0, $story15Blend * 2.1));
            $sDayNorm = max(-100.0, min(100.0, $storyDayBlend * 2.1));

            // OI Skew + Top-8 OI dual blend
            $nfOiNorm = $nI ? max(-100.0, min(100.0, $nI['skew'] * 5.0)) : 0.0;
            $bnOiNorm = $bI ? max(-100.0, min(100.0, $bI['skew'] * 5.0)) : 0.0;
            $oiBlend = ($nI && $bI) ? ($nfOiNorm * 0.55 + $bnOiNorm * 0.45) : ($nI ? $nfOiNorm : $bnOiNorm);

            $nfT8Norm = $nT ? ($nT['sign'] * min(100.0, $nT['prob'])) : 0.0;
            $bnT8Norm = $bT ? ($bT['sign'] * min(100.0, $bT['prob'])) : 0.0;
            $t8Blend = ($nT && $bT) ? ($nfT8Norm * 0.55 + $bnT8Norm * 0.45) : ($nT ? $nfT8Norm : $bnT8Norm);

            // Price location vs VWAP & Opening Range
            $vwap = (float) ($nS['vwap'] ?? 0.0);
            $locScore = 0.0;
            if ($vwap > 0) {
                $locScore += $close > $vwap ? 25.0 : -25.0;
            }
            if ($orHigh !== null && $orLow !== null && $hm > '09:40') {
                if ($close > $orHigh) {
                    $locScore += 45.0;
                } elseif ($close < $orLow) {
                    $locScore -= 45.0;
                } elseif ($orMid !== null) {
                    $locScore += $close >= $orMid ? 10.0 : -10.0;
                }
            }
            if ($priorDay['has_data']) {
                if ($priorDay['pdh'] && $close > $priorDay['pdh']) {
                    $locScore += 20.0;
                } elseif ($priorDay['pdl'] && $close < $priorDay['pdl']) {
                    $locScore -= 20.0;
                }
            }
            $locScore = max(-100.0, min(100.0, $locScore));

            // Dual-index directional agreement check
            $nfDirScore = ($nfS15 * 1.4) + ($nfSDay * 0.7) + ($nfOiNorm * 0.35) + ($nfT8Norm * 0.25);
            $bnDirScore = ($bnS15 * 1.4) + ($bnSDay * 0.7) + ($bnOiNorm * 0.35) + ($bnT8Norm * 0.25);
            $hasBothIndices = ($bS !== null || $bI !== null || $bT !== null);
            $strongConflict = $hasBothIndices
                && abs($nfDirScore) >= 22.0
                && abs($bnDirScore) >= 22.0
                && (($nfDirScore > 0 && $bnDirScore < 0) || ($nfDirScore < 0 && $bnDirScore > 0));

            // Weighted structural Control Score (-100 .. +100)
            $wSum = 0.0;
            $wVal = 0.0;
            if ($nS || $bS) {
                $wVal += $s15Norm * 0.30;
                $wSum += 0.30;
                $wVal += $sDayNorm * 0.20;
                $wSum += 0.20;
            }
            if ($sumVol3 > 0 || $nF) {
                $wVal += $ofi3b * 0.22;
                $wSum += 0.22;
                if ($bullAbs > 0 || $bearAbs > 0) {
                    $wVal += $absBias * 0.05;
                    $wSum += 0.05;
                }
            }
            if ($nI || $bI) {
                $wVal += $oiBlend * 0.13;
                $wSum += 0.13;
            }
            if ($nT || $bT) {
                $wVal += $t8Blend * 0.05;
                $wSum += 0.05;
            }
            $wVal += $locScore * 0.10;
            $wSum += 0.10;

            $controlScore = $wSum > 0 ? round($wVal / $wSum, 1) : 0.0;
            if ($strongConflict) {
                $controlScore = round($controlScore * 0.45, 1);
            }

            $controller = 'BALANCED_CHOP';
            if (!$strongConflict && $controlScore >= self::CONTROL_DEADBAND) {
                $controller = 'BUYERS_CONTROL';
            } elseif (!$strongConflict && $controlScore <= -self::CONTROL_DEADBAND) {
                $controller = 'SELLERS_CONTROL';
            }

            $prevBarLow = count($bars) > 0 ? $bars[count($bars) - 1]['l'] : $low;
            $prevBarHigh = count($bars) > 0 ? $bars[count($bars) - 1]['h'] : $high;
            $atrBuf = max(6.0, round($atr * 0.25, 1));

            // ─────────── STATEFUL HYSTERESIS ENGINE ───────────
            $state = 'BALANCED';
            $dir = 'NEUTRAL';
            $note = 'Market balanced — stand aside and protect capital.';
            $invalidation = null;
            $triggerTime = null;
            $entryPrice = null;

            if ($hm <= '09:40') {
                $state = 'OBSERVING';
                $note = 'Opening Range Discovery (09:15–09:45 IST) — observing buyers vs. sellers & prior-day acceptance.';
            } else {
                // Step 1: Check existing thesis first (sticky HOLD vs. 5m candle-close INVALIDATION)
                if ($thesis !== null) {
                    $tDir = $thesis['dir'];
                    $thesis['peak'] = max($thesis['peak'], $high);
                    $thesis['trough'] = min($thesis['trough'], $low);

                    // Ratchet stop to breakeven / trailing stop once trade is live and in profit
                    $exitReasonLabel = 'INVALIDATED';
                    if (!empty($thesis['trade_idx']) && isset($trades[$thesis['trade_idx'] - 1])) {
                        $tEntry = $trades[$thesis['trade_idx'] - 1]['entry_price'];
                        $curMfe = $tDir === 'BULLISH' ? ($thesis['peak'] - $tEntry) : ($tEntry - $thesis['trough']);
                        if ($curMfe >= self::TRAIL_TRIGGER_PTS) {
                            $trailLvl = $tDir === 'BULLISH'
                                ? round($thesis['peak'] - self::TRAIL_DISTANCE_PTS, 1)
                                : round($thesis['trough'] + self::TRAIL_DISTANCE_PTS, 1);
                            if (($tDir === 'BULLISH' && $trailLvl > $thesis['invalidation']) || ($tDir === 'BEARISH' && $trailLvl < $thesis['invalidation'])) {
                                $thesis['invalidation'] = $trailLvl;
                                $thesis['stop_kind'] = 'TRAIL_STOP';
                            }
                        } elseif ($curMfe >= self::BREAKEVEN_TRIGGER_PTS) {
                            $beLvl = $tDir === 'BULLISH' ? round($tEntry + 5.0, 1) : round($tEntry - 5.0, 1);
                            if (($tDir === 'BULLISH' && $beLvl > $thesis['invalidation']) || ($tDir === 'BEARISH' && $beLvl < $thesis['invalidation'])) {
                                $thesis['invalidation'] = $beLvl;
                                $thesis['stop_kind'] = 'BREAKEVEN';
                            }
                        }
                        if (!empty($thesis['stop_kind'])) {
                            $exitReasonLabel = $thesis['stop_kind'];
                        }
                    }

                    $isBroken = $tDir === 'BULLISH'
                        ? ($close < $thesis['invalidation'])
                        : ($close > $thesis['invalidation']);

                    if ($isBroken) {
                        // Close active trade record if it was in BUY/HOLD after BUY
                        if (!empty($thesis['trade_idx']) && isset($trades[$thesis['trade_idx'] - 1])) {
                            $ti = $thesis['trade_idx'] - 1;
                            $exitPts = $tDir === 'BULLISH'
                                ? ($close - $trades[$ti]['entry_price'])
                                : ($trades[$ti]['entry_price'] - $close);
                            $trades[$ti]['exit_time'] = $hm;
                            $trades[$ti]['exit_price'] = round($close, 2);
                            $trades[$ti]['exit_reason'] = $exitReasonLabel;
                            $trades[$ti]['pnl_pts'] = round($exitPts, 2);
                            $trades[$ti]['mfe_pts'] = round($tDir === 'BULLISH' ? ($thesis['peak'] - $trades[$ti]['entry_price']) : ($trades[$ti]['entry_price'] - $thesis['trough']), 2);
                            $trades[$ti]['mae_pts'] = round($tDir === 'BULLISH' ? ($thesis['trough'] - $trades[$ti]['entry_price']) : ($trades[$ti]['entry_price'] - $thesis['peak']), 2);
                        }

                        $state = $exitReasonLabel === 'INVALIDATED' ? 'INVALIDATED' : 'PROFIT_LOCKED';
                        $dir = 'NEUTRAL';
                        $invalidation = $thesis['invalidation'];
                        $triggerTime = $thesis['trigger_time'];
                        $note = "5m close ({$close}) crossed {$tDir} {$exitReasonLabel} ({$thesis['invalidation']}). Reset to neutral — cooldown active.";
                        $events[] = ['time' => $hm, 'event' => $state, 'dir' => $tDir, 'price' => round($close, 2), 'note' => $note];
                        $thesis = null;
                        $cooldownLeft = self::COOLDOWN_BARS_AFTER_INVALIDATION;
                    } else {
                        // Thesis STILL ALIVE — pullbacks never flip direction!
                        $thesis['confirm_bars']++;
                        $dir = $tDir;
                        $invalidation = $thesis['invalidation'];
                        $triggerTime = $thesis['trigger_time'];
                        $entryPrice = $thesis['entry_price'];

                        $alignedControl = $tDir === 'BULLISH'
                            ? ($controlScore >= self::BUY_ENTRY_SCORE && !$strongConflict)
                            : ($controlScore <= -self::BUY_ENTRY_SCORE && !$strongConflict);
                        $alignedOfi = $tDir === 'BULLISH' ? ($ofi3b >= 5.0) : ($ofi3b <= -5.0);
                        $alignedOr = $tDir === 'BULLISH'
                            ? ($orHigh === null || $close >= $orHigh - ($atr * 0.15))
                            : ($orLow === null || $close <= $orLow + ($atr * 0.15));

                        $rawRiskPts = abs($close - $thesis['invalidation']);
                        $effectiveInv = $rawRiskPts > self::MAX_RISK_PTS
                            ? round($tDir === 'BULLISH' ? ($close - self::MAX_RISK_PTS) : ($close + self::MAX_RISK_PTS), 1)
                            : $thesis['invalidation'];

                        if (
                            $thesis['phase'] === 'PREPARE'
                            && $thesis['confirm_bars'] >= 2
                            && $alignedControl
                            && $alignedOfi
                            && $alignedOr
                            && $primaryTradesCount < self::MAX_PRIMARY_TRADES_PER_DAY
                            && $hm <= '14:45'
                        ) {
                            $thesis['invalidation'] = $effectiveInv;
                            $invalidation = $effectiveInv;
                            $thesis['stop_kind'] = null;
                            $thesis['phase'] = 'BUY';
                            $thesis['entry_price'] = round($close, 2);
                            $thesis['entry_time'] = $hm;
                            $thesis['peak'] = $high;
                            $thesis['trough'] = $low;
                            $primaryTradesCount++;
                            if ($lastActiveDir !== null && $lastActiveDir !== $tDir) {
                                $flipCount++;
                            }
                            $lastActiveDir = $tDir;

                            $trades[] = [
                                'dir'          => $tDir,
                                'option_type'  => $tDir === 'BULLISH' ? 'CE' : 'PE',
                                'prepare_time' => $thesis['trigger_time'],
                                'entry_time'   => $hm,
                                'entry_price'  => round($close, 2),
                                'invalidation' => $thesis['invalidation'],
                                'exit_time'    => null,
                                'exit_price'   => null,
                                'exit_reason'  => 'EOD',
                                'pnl_pts'      => 0.0,
                                'mfe_pts'      => 0.0,
                                'mae_pts'      => 0.0,
                            ];
                            $thesis['trade_idx'] = count($trades);
                            $state = $tDir === 'BULLISH' ? 'BUY_CE' : 'BUY_PE';
                            $entryPrice = round($close, 2);
                            $note = "CONFIRMED {$state} — 2-bar hold + dual control ({$controlScore}) + OFI ({$ofi3b}%). Stop only on 5m close beyond {$invalidation}.";
                            $events[] = ['time' => $hm, 'event' => $state, 'dir' => $tDir, 'price' => round($close, 2), 'note' => $note];
                        } elseif ($thesis['phase'] === 'BUY' || $thesis['phase'] === 'HOLD') {
                            $thesis['phase'] = 'HOLD';
                            $state = $tDir === 'BULLISH' ? 'HOLD_CE' : 'HOLD_PE';
                            $isPullback = $tDir === 'BULLISH' ? ($controlScore < 20 || $barDelta < 0) : ($controlScore > -20 || $barDelta > 0);
                            $note = $isPullback
                                ? "HOLD {$tDir}: healthy pullback — anchor {$invalidation} still intact (5m close {$close}). Do NOT flip!"
                                : "HOLD {$tDir}: trend intact above/below anchor {$invalidation} (control {$controlScore}).";
                        } else {
                            $state = $tDir === 'BULLISH' ? 'PREPARE_CE' : 'PREPARE_PE';
                            $note = "PREPARE {$tDir} held (bar {$thesis['confirm_bars']}) — waiting for dual control ≥ " . self::BUY_ENTRY_SCORE . " & OFI confirmation above/below {$invalidation}.";
                        }
                    }
                } elseif ($cooldownLeft > 0) {
                    $cooldownLeft--;
                    $state = 'COOLDOWN';
                    $note = "Post-invalidation cooldown ({$cooldownLeft} bar(s) left) — preventing revenge/whipsaw flip.";
                } else {
                    // No active thesis — check strict entry for PREPARE_CE / PREPARE_PE
                    $canBull = !$strongConflict
                        && $controlScore >= self::PREPARE_ENTRY_SCORE
                        && $ofi3b >= 8.0
                        && $cvdSlope >= 0
                        && ($orHigh === null || $close > $orHigh)
                        && ($vwap <= 0 || $close >= $vwap)
                        && $hm <= '14:30';

                    $canBear = !$strongConflict
                        && $controlScore <= -self::PREPARE_ENTRY_SCORE
                        && $ofi3b <= -8.0
                        && $cvdSlope <= 0
                        && ($orLow === null || $close < $orLow)
                        && ($vwap <= 0 || $close <= $vwap)
                        && $hm <= '14:30';

                    if ($canBull) {
                        $inv = round(min($low, $prevBarLow) - $atrBuf, 1);
                        $thesis = [
                            'dir'          => 'BULLISH',
                            'phase'        => 'PREPARE',
                            'trigger_time' => $hm,
                            'invalidation' => $inv,
                            'entry_price'  => null,
                            'confirm_bars' => 1,
                            'peak'         => $high,
                            'trough'       => $low,
                            'trade_idx'    => null,
                        ];
                        $state = 'PREPARE_CE';
                        $dir = 'BULLISH';
                        $invalidation = $inv;
                        $triggerTime = $hm;
                        $note = "NEW BULLISH THESIS: Dual control ({$controlScore}) + OFI ({$ofi3b}%) + ORH breakout. Protected low: {$inv}.";
                        $events[] = ['time' => $hm, 'event' => 'PREPARE_CE', 'dir' => 'BULLISH', 'price' => round($close, 2), 'note' => $note];
                    } elseif ($canBear) {
                        $inv = round(max($high, $prevBarHigh) + $atrBuf, 1);
                        $thesis = [
                            'dir'          => 'BEARISH',
                            'phase'        => 'PREPARE',
                            'trigger_time' => $hm,
                            'invalidation' => $inv,
                            'entry_price'  => null,
                            'confirm_bars' => 1,
                            'peak'         => $high,
                            'trough'       => $low,
                            'trade_idx'    => null,
                        ];
                        $state = 'PREPARE_PE';
                        $dir = 'BEARISH';
                        $invalidation = $inv;
                        $triggerTime = $hm;
                        $note = "NEW BEARISH THESIS: Dual control ({$controlScore}) + OFI ({$ofi3b}%) + ORL breakdown. Protected high: {$inv}.";
                        $events[] = ['time' => $hm, 'event' => 'PREPARE_PE', 'dir' => 'BEARISH', 'price' => round($close, 2), 'note' => $note];
                    } else {
                        $state = $strongConflict ? 'CONFLICT_CHOP' : 'BALANCED';
                        $note = $strongConflict
                            ? 'NIFTY vs BANKNIFTY conflict — high whipsaw risk. Stay out.'
                            : 'Waiting for dual-index control + cumulative delta + OR breakout.';
                    }
                }
            }

            $bars[] = [
                'time'          => $hm,
                'o'             => round($open, 2),
                'h'             => round($high, 2),
                'l'             => round($low, 2),
                'c'             => round($close, 2),
                'vwap'          => $vwap > 0 ? round($vwap, 2) : null,
                'control_score' => $controlScore,
                'controller'    => $controller,
                'state'         => $state,
                'dir'           => $dir,
                'ofi_3b'        => round($ofi3b, 1),
                'bar_delta'     => round($barDelta),
                'cvd'           => round($barCvd),
                'nf_s15'        => round($nfS15, 1),
                'bn_s15'        => round($bnS15, 1),
                'nf_oi_skew'    => $nI ? round($nI['skew'], 2) : null,
                'bn_oi_skew'    => $bI ? round($bI['skew'], 2) : null,
                'conflict'      => $strongConflict,
                'invalidation'  => $invalidation,
                'trigger_time'  => $triggerTime,
                'entry_price'   => $entryPrice,
                'or_high'       => $orHigh !== null ? round($orHigh, 2) : null,
                'or_low'        => $orLow !== null ? round($orLow, 2) : null,
                'note'          => $note,
            ];
        }

        // Close any open trade at the latest bar (EOD mark-to-market)
        if ($thesis !== null && !empty($thesis['trade_idx']) && isset($trades[$thesis['trade_idx'] - 1]) && !empty($bars)) {
            $last = end($bars);
            $ti = $thesis['trade_idx'] - 1;
            if ($trades[$ti]['exit_time'] === null) {
                $tDir = $thesis['dir'];
                $exitPts = $tDir === 'BULLISH'
                    ? ($last['c'] - $trades[$ti]['entry_price'])
                    : ($trades[$ti]['entry_price'] - $last['c']);
                $trades[$ti]['exit_time'] = $last['time'];
                $trades[$ti]['exit_price'] = $last['c'];
                $trades[$ti]['exit_reason'] = $cutoff ? 'OPEN_AT_ASOF' : 'EOD';
                $trades[$ti]['pnl_pts'] = round($exitPts, 2);
                $trades[$ti]['mfe_pts'] = round($tDir === 'BULLISH' ? ($thesis['peak'] - $trades[$ti]['entry_price']) : ($trades[$ti]['entry_price'] - $thesis['trough']), 2);
                $trades[$ti]['mae_pts'] = round($tDir === 'BULLISH' ? ($thesis['trough'] - $trades[$ti]['entry_price']) : ($trades[$ti]['entry_price'] - $thesis['peak']), 2);
            }
        }

        $latest = !empty($bars) ? end($bars) : null;

        // Optional idempotent alert persistence (UnifiedAlertLog rule)
        if ($persistAlerts && $latest && in_array($latest['state'], ['PREPARE_CE', 'PREPARE_PE', 'BUY_CE', 'BUY_PE', 'INVALIDATED'], true)) {
            UnifiedAlertLog::record([
                'alert_key'  => "THESIS:{$latest['state']}:{$date}:{$latest['time']}",
                'source'     => self::SOURCE,
                'alert_type' => $latest['state'],
                'symbol'     => self::PAIR_SYMBOL,
                'trade_date' => $date,
                'timeframe'  => '5m',
                'direction'  => $latest['dir'],
                'badge'      => str_replace('_', ' ', $latest['state']),
                'title'      => $latest['note'],
                'detail'     => "Control: {$latest['control_score']} | OFI-3b: {$latest['ofi_3b']}% | Anchor: " . ($latest['invalidation'] ?? '--'),
                'reasons'    => [
                    "Controller: {$latest['controller']}",
                    "Prior-Day Open: {$openPosition}",
                    "Opening Range: " . ($latest['or_low'] ?? '--') . " – " . ($latest['or_high'] ?? '--'),
                ],
                'price'      => $latest['c'],
                'bar_time'   => $latest['time'],
                'payload'    => $latest,
            ]);
        }

        return [
            'trade_date'     => $date,
            'as_of'          => $latest['time'] ?? ($cutoff ?: '--:--'),
            'prior_day'      => $priorDay,
            'fii_context'    => $fiiContext,
            'open_position'  => $openPosition,
            'opening_range'  => [
                'high' => $orHigh !== null ? round($orHigh, 2) : null,
                'low'  => $orLow !== null ? round($orLow, 2) : null,
                'mid'  => $orMid,
            ],
            'current'        => $latest,
            'stats'          => [
                'bars'            => count($bars),
                'primary_trades'  => count($trades),
                'direction_flips' => $flipCount,
            ],
            'trades'         => $trades,
            'events'         => $events,
            'bars'           => $bars,
        ];
    }

    /**
     * Causal multi-day backtest across all overlapping days (story + oi + order_flow).
     */
    public function backtest(int $limitDays = 30): array
    {
        $storyDates = Schema::hasTable('market_story_5m_snapshots')
            ? DB::table('market_story_5m_snapshots')->where('symbol', 'NIFTY')->distinct()->pluck('trade_date')->map(fn ($d) => substr((string) $d, 0, 10))->all()
            : [];
        $oiDates = Schema::hasTable('oi_5m_summary')
            ? DB::table('oi_5m_summary')->where('symbol', 'NIFTY')->distinct()->pluck('trade_date')->map(fn ($d) => substr((string) $d, 0, 10))->all()
            : [];
        $ofDates = array_unique(array_merge(
            Schema::hasTable('order_flow_5m_candles') ? DB::table('order_flow_5m_candles')->where('symbol', 'NIFTY')->distinct()->pluck('trade_date')->map(fn ($d) => substr((string) $d, 0, 10))->all() : [],
            Schema::hasTable('order_flow_5m_candles_history') ? DB::table('order_flow_5m_candles_history')->where('symbol', 'NIFTY')->distinct()->pluck('trade_date')->map(fn ($d) => substr((string) $d, 0, 10))->all() : []
        ));

        $common = array_values(array_intersect($storyDates, $oiDates, $ofDates));
        sort($common);
        if (count($common) > $limitDays) {
            $common = array_slice($common, -$limitDays);
        }

        $allTrades = [];
        $daily = [];
        $totalFlips = 0;
        $equity = 0.0;
        $peakEq = 0.0;
        $maxDd = 0.0;

        foreach ($common as $d) {
            $res = $this->evaluate($d, null, false);
            $dayPnl = 0.0;
            $dayTrades = $res['trades'];
            $totalFlips += $res['stats']['direction_flips'];

            foreach ($dayTrades as $tr) {
                $tr['trade_date'] = $d;
                $allTrades[] = $tr;
                $dayPnl += (float) $tr['pnl_pts'];
                $equity += (float) $tr['pnl_pts'];
                $peakEq = max($peakEq, $equity);
                $maxDd = min($maxDd, $equity - $peakEq);
            }

            $daily[] = [
                'date'          => $d,
                'open_position' => $res['open_position'],
                'trades'        => count($dayTrades),
                'flips'         => $res['stats']['direction_flips'],
                'pnl_pts'       => round($dayPnl, 2),
                'or_low'        => $res['opening_range']['low'],
                'or_high'       => $res['opening_range']['high'],
                'final_state'   => $res['current']['state'] ?? 'NONE',
            ];
        }

        $n = count($allTrades);
        $wins = array_filter($allTrades, fn ($t) => $t['pnl_pts'] > 0);
        $losses = array_filter($allTrades, fn ($t) => $t['pnl_pts'] <= 0);
        $grossWin = array_sum(array_column($wins, 'pnl_pts'));
        $grossLoss = abs(array_sum(array_column($losses, 'pnl_pts')));
        $totalPnl = array_sum(array_column($allTrades, 'pnl_pts'));

        return [
            'days_tested'      => count($common),
            'date_range'       => count($common) ? ($common[0] . ' → ' . end($common)) : 'N/A',
            'total_trades'     => $n,
            'trades_per_day'   => count($common) ? round($n / count($common), 2) : 0.0,
            'direction_flips'  => $totalFlips,
            'win_count'        => count($wins),
            'loss_count'       => count($losses),
            'win_rate_pct'     => $n > 0 ? round((count($wins) / $n) * 100, 1) : 0.0,
            'total_pnl_pts'    => round($totalPnl, 2),
            'avg_pnl_pts'      => $n > 0 ? round($totalPnl / $n, 2) : 0.0,
            'avg_win_pts'      => count($wins) > 0 ? round($grossWin / count($wins), 2) : 0.0,
            'avg_loss_pts'     => count($losses) > 0 ? round(-$grossLoss / count($losses), 2) : 0.0,
            'profit_factor'    => $grossLoss > 0 ? round($grossWin / $grossLoss, 2) : ($grossWin > 0 ? 99.0 : 0.0),
            'max_drawdown_pts' => round($maxDd, 2),
            'avg_mfe_pts'      => $n > 0 ? round(array_sum(array_column($allTrades, 'mfe_pts')) / $n, 2) : 0.0,
            'avg_mae_pts'      => $n > 0 ? round(array_sum(array_column($allTrades, 'mae_pts')) / $n, 2) : 0.0,
            'daily'            => array_reverse($daily),
            'trades'           => array_reverse($allTrades),
        ];
    }

    private function loadPriorDayContext(string $date, array $todayStory): array
    {
        // First priority: already-computed prev_day_json in market_story_5m_snapshots
        if (!empty($todayStory)) {
            $first = reset($todayStory);
            if (!empty($first['prev_day_json'])) {
                $p = is_array($first['prev_day_json']) ? $first['prev_day_json'] : json_decode((string) $first['prev_day_json'], true);
                if (is_array($p) && !empty($p['high'])) {
                    return [
                        'has_data'      => true,
                        'prev_date'     => $p['prev_date'] ?? null,
                        'pdh'           => (float) ($p['high'] ?? 0),
                        'pdl'           => (float) ($p['low'] ?? 0),
                        'pdc'           => (float) ($p['close'] ?? 0),
                        'vwap'          => isset($p['vwap']) ? (float) $p['vwap'] : null,
                        'poc'           => isset($p['poc']) ? (float) $p['poc'] : null,
                        'vah'           => isset($p['vah']) ? (float) $p['vah'] : null,
                        'val'           => isset($p['val']) ? (float) $p['val'] : null,
                        'bias'          => strtoupper((string) ($p['bias'] ?? 'NEUTRAL')),
                        'shape'         => (string) ($p['shape'] ?? 'UNKNOWN'),
                        'max_abs_delta' => isset($p['max_abs_delta']) ? (float) $p['max_abs_delta'] : null,
                    ];
                }
            }
        }

        // Fallback: compute PDH/PDL/PDC from prior date's ohlc_5m_quotes
        if (Schema::hasTable('ohlc_5m_quotes')) {
            $prevDate = DB::table('ohlc_5m_quotes')
                ->where('instrument_key', 'NSE_INDEX|Nifty 50')
                ->whereRaw('DATE(ts_at) < ?', [$date])
                ->max(DB::raw('DATE(ts_at)'));
            if ($prevDate) {
                $agg = DB::table('ohlc_5m_quotes')
                    ->where('instrument_key', 'NSE_INDEX|Nifty 50')
                    ->whereBetween('ts_at', ["{$prevDate} 09:15:00", "{$prevDate} 15:30:00"])
                    ->selectRaw('MAX(high) as h, MIN(low) as l')
                    ->first();
                $last = DB::table('ohlc_5m_quotes')
                    ->where('instrument_key', 'NSE_INDEX|Nifty 50')
                    ->whereBetween('ts_at', ["{$prevDate} 09:15:00", "{$prevDate} 15:30:00"])
                    ->orderByDesc('ts_at')
                    ->value('close');
                if ($agg && $agg->h) {
                    return [
                        'has_data'      => true,
                        'prev_date'     => $prevDate,
                        'pdh'           => round((float) $agg->h, 2),
                        'pdl'           => round((float) $agg->l, 2),
                        'pdc'           => round((float) $last, 2),
                        'vwap'          => null,
                        'poc'           => null,
                        'vah'           => null,
                        'val'           => null,
                        'bias'          => 'NEUTRAL',
                        'shape'         => 'OHLC_ONLY',
                        'max_abs_delta' => null,
                    ];
                }
            }
        }

        return [
            'has_data' => false, 'prev_date' => null, 'pdh' => null, 'pdl' => null, 'pdc' => null,
            'vwap' => null, 'poc' => null, 'vah' => null, 'val' => null, 'bias' => 'UNKNOWN', 'shape' => 'UNKNOWN', 'max_abs_delta' => null,
        ];
    }

    private function loadPriorFiiContext(string $date): ?array
    {
        if (!Schema::hasTable('fii_dii_flows')) {
            return null;
        }
        $row = DB::table('fii_dii_flows')
            ->where('trade_date', '<', $date)
            ->orderByDesc('trade_date')
            ->first();
        if (!$row) {
            return null;
        }
        $longPct = $row->fii_idx_fut_long_pct !== null ? (float) $row->fii_idx_fut_long_pct : null;
        $regime = 'NEUTRAL';
        if ($longPct !== null) {
            if ($longPct <= 25.0) {
                $regime = 'CROWDED_SHORT';
            } elseif ($longPct >= 65.0) {
                $regime = 'CROWDED_LONG';
            } elseif ($longPct < 45.0) {
                $regime = 'NET_SHORT_BIAS';
            } elseif ($longPct > 55.0) {
                $regime = 'NET_LONG_BIAS';
            }
        }
        return [
            'trade_date'   => substr((string) $row->trade_date, 0, 10),
            'fii_cash_net' => $row->fii_cash_net !== null ? round((float) $row->fii_cash_net, 1) : null,
            'dii_cash_net' => $row->dii_cash_net !== null ? round((float) $row->dii_cash_net, 1) : null,
            'fii_fut_net'  => $row->fii_idx_fut_net !== null ? round((float) $row->fii_idx_fut_net, 1) : null,
            'long_pct'     => $longPct,
            'regime'       => $regime,
        ];
    }

    private function classifyOpenVsPriorDay(float $open, array $pd): string
    {
        if ($pd['pdh'] && $open > $pd['pdh']) {
            return 'ABOVE_PDH';
        }
        if ($pd['pdl'] && $open < $pd['pdl']) {
            return 'BELOW_PDL';
        }
        if ($pd['vah'] && $open > $pd['vah']) {
            return 'ABOVE_VAH';
        }
        if ($pd['val'] && $open < $pd['val']) {
            return 'BELOW_VAL';
        }
        return 'INSIDE_VA';
    }

    private function loadStory(string $symbol, string $date, ?string $cutoff): array
    {
        if (!Schema::hasTable('market_story_5m_snapshots')) {
            return [];
        }
        $q = DB::table('market_story_5m_snapshots')->where('symbol', $symbol)->where('trade_date', $date);
        if ($cutoff) {
            $q->where('bar_time', '<=', $cutoff);
        }
        $rows = $q->orderBy('bar_time')->get(['bar_time', 'open_price', 'high_price', 'low_price', 'close_price', 'vwap', 'poc', 'vah', 'val', 'score_5m', 'score_15m', 'score_day', 'regime', 'prev_day_json']);
        $map = [];
        foreach ($rows as $r) {
            $hm = substr((string) $r->bar_time, 0, 5);
            $map[$hm] = [
                'o'             => $r->open_price !== null ? (float) $r->open_price : null,
                'h'             => $r->high_price !== null ? (float) $r->high_price : null,
                'l'             => $r->low_price !== null ? (float) $r->low_price : null,
                'c'             => $r->close_price !== null ? (float) $r->close_price : null,
                'vwap'          => $r->vwap !== null ? (float) $r->vwap : null,
                's5'            => (float) ($r->score_5m ?? 0),
                's15'           => (float) ($r->score_15m ?? 0),
                'sday'          => (float) ($r->score_day ?? 0),
                'regime'        => (string) ($r->regime ?? ''),
                'prev_day_json' => $r->prev_day_json,
            ];
        }
        return $map;
    }

    private function loadOrderFlow(string $symbol, string $date, ?string $cutoff): array
    {
        foreach (['order_flow_5m_candles', 'order_flow_5m_candles_history'] as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }
            $q = DB::table($tbl)->where('symbol', $symbol)->where('trade_date', $date)->where('window_time', '>=', '09:15');
            if ($cutoff) {
                $q->where('window_time', '<=', $cutoff);
            }
            $rows = $q->orderBy('window_time')->get(['window_time', 'open_price', 'high_price', 'low_price', 'close_price', 'total_qty', 'net_delta', 'cvd', 'bull_abs_count', 'bear_abs_count']);
            if ($rows->isEmpty()) {
                continue;
            }
            $map = [];
            foreach ($rows as $r) {
                $hm = substr((string) $r->window_time, 0, 5);
                $map[$hm] = [
                    'o'         => $r->open_price !== null ? (float) $r->open_price : null,
                    'h'         => $r->high_price !== null ? (float) $r->high_price : null,
                    'l'         => $r->low_price !== null ? (float) $r->low_price : null,
                    'c'         => $r->close_price !== null ? (float) $r->close_price : null,
                    'total_qty' => (float) ($r->total_qty ?? 0),
                    'net_delta' => (float) ($r->net_delta ?? 0),
                    'cvd'       => $r->cvd !== null ? (float) $r->cvd : null,
                    'bull_abs'  => (int) ($r->bull_abs_count ?? 0),
                    'bear_abs'  => (int) ($r->bear_abs_count ?? 0),
                ];
            }
            return $map;
        }
        return [];
    }

    private function loadOhlc(string $instrumentKey, string $date, ?string $cutoff): array
    {
        if (!Schema::hasTable('ohlc_5m_quotes')) {
            return [];
        }
        $end = $cutoff ? "{$date} {$cutoff}:59" : "{$date} 15:30:00";
        $rows = DB::table('ohlc_5m_quotes')
            ->where('instrument_key', $instrumentKey)
            ->whereBetween('ts_at', ["{$date} 09:15:00", $end])
            ->orderBy('ts_at')
            ->get(['ts_at', 'open', 'high', 'low', 'close']);
        $map = [];
        foreach ($rows as $r) {
            $hm = substr((string) $r->ts_at, 11, 5);
            $map[$hm] = [
                'o' => (float) $r->open,
                'h' => (float) $r->high,
                'l' => (float) $r->low,
                'c' => (float) $r->close,
            ];
        }
        return $map;
    }

    private function loadOi(string $symbol, string $date, ?string $cutoff): array
    {
        if (!Schema::hasTable('oi_5m_summary')) {
            return [];
        }
        $exp = DB::table('oi_5m_summary')->where('symbol', $symbol)->where('trade_date', $date)->where('expiry_date', '>=', $date)->min('expiry_date')
            ?: DB::table('oi_5m_summary')->where('symbol', $symbol)->where('trade_date', $date)->min('expiry_date');
        if (!$exp) {
            return [];
        }
        $q = DB::table('oi_5m_summary')->where('symbol', $symbol)->where('trade_date', $date)->where('expiry_date', $exp);
        if ($cutoff) {
            $q->where('bar_time', '<=', $cutoff);
        }
        $rows = $q->orderBy('bar_time')->get(['bar_time', 'oisq_total_pct', 'pcr_oi']);
        $map = [];
        foreach ($rows as $r) {
            $hm = substr((string) $r->bar_time, 0, 5);
            $map[$hm] = [
                'skew' => (float) ($r->oisq_total_pct ?? 0),
                'pcr'  => $r->pcr_oi !== null ? (float) $r->pcr_oi : null,
            ];
        }
        return $map;
    }

    private function loadTop8(string $symbol, string $date, ?string $cutoff): array
    {
        if (!Schema::hasTable('top8_oi_slots')) {
            return [];
        }
        $q = DB::table('top8_oi_slots')->where('underlying_symbol', $symbol)->where('trade_date', $date);
        if ($cutoff) {
            $q->where('slot_time', '<=', $cutoff);
        }
        $rows = $q->orderBy('slot_time')->get(['slot_time', 'prob_pct', 'direction']);
        $map = [];
        foreach ($rows as $r) {
            $hm = substr((string) $r->slot_time, 0, 5);
            $d = strtoupper((string) ($r->direction ?? ''));
            $sign = str_contains($d, 'BULL') ? 1 : (str_contains($d, 'BEAR') ? -1 : 0);
            $map[$hm] = [
                'prob' => (float) ($r->prob_pct ?? 0),
                'sign' => $sign,
            ];
        }
        return $map;
    }
}
