<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Http\Controllers\NiftyWeightageMonitorController;
use App\Http\Controllers\OptionsBreadthMonitorController;
use App\Http\Controllers\TrendingOiController;

ini_set('memory_limit', '1024M');
set_time_limit(0);

$t0 = microtime(true);
$sc = app(NiftyWeightageMonitorController::class);
$oc = app(OptionsBreadthMonitorController::class);
$tc = app(TrendingOiController::class);

$fromDate = '2026-06-03';
$toDate   = '2026-12-03';

$dates = DB::table('nse_working_days')
    ->whereBetween('working_date', [$fromDate, $toDate])
    ->orderBy('working_date')
    ->pluck('working_date')
    ->toArray();

echo "Loaded " . count($dates) . " working days ($fromDate to $toDate)\n";

function wilsonLower(int $wins, int $n, float $z = 1.96): float {
    if ($n === 0) return 0.0;
    $p = $wins / $n;
    $denom = 1 + ($z * $z) / $n;
    $center = $p + ($z * $z) / (2 * $n);
    $rad = $z * sqrt(($p * (1 - $p) + ($z * $z) / (4 * $n)) / $n);
    return max(0.0, ($center - $rad) / $denom) * 100.0;
}

function evalMatrixScore(
    array $stk,
    ?array $opt,
    ?array $oi,
    ?array $depth,
    float $cClose,
    ?float $vwap
): array {
    $stkBullCnt = (float)($stk['green_count_pct'] ?? 0);
    $stkBearCnt = (float)($stk['red_count_pct'] ?? 0);
    $stkBullWt  = (float)($stk['green_weight'] ?? 0);
    $stkBearWt  = (float)($stk['red_weight'] ?? 0);

    $effBullStk = min($stkBullCnt, $stkBullWt);
    $effBearStk = min($stkBearCnt, $stkBearWt);

    $optUpWt   = $opt ? (float)($opt['up_weight'] ?? 0) : 0.0;
    $optDownWt = $opt ? (float)($opt['down_weight'] ?? 0) : 0.0;

    $bullStr = $effBullStk + ($optUpWt * 0.6);
    $bearStr = $effBearStk + ($optDownWt * 0.6);
    $dir     = ($bullStr >= $bearStr) ? 'BULL' : 'BEAR';
    $isBull  = ($dir === 'BULL');

    // 1. Stock Breadth (40 pts)
    $stkVal = $isBull ? $effBullStk : $effBearStk;
    $stkTh  = 80.0;
    if ($stkVal >= $stkTh) $stkPts = 40;
    elseif ($stkVal >= 70) $stkPts = (int)round(30 + (($stkVal - 70) / 10) * 9);
    elseif ($stkVal >= 55) $stkPts = (int)round(14 + (($stkVal - 55) / 15) * 15);
    else $stkPts = (int)round(($stkVal / 55) * 13);

    // 2. Options Flow (30 pts)
    $optVal = $isBull ? $optUpWt : $optDownWt;
    $optOpp = $isBull ? $optDownWt : $optUpWt;
    $optTh  = 70.0;
    if ($optOpp >= $optTh) $optPts = 0;
    elseif ($optVal >= $optTh) $optPts = 30;
    elseif ($optVal >= 55) $optPts = (int)round(16 + (($optVal - 55) / 15) * 13);
    else $optPts = (int)round(($optVal / 55) * 15);

    // 3. OI Wall / Skew (10 pts)
    $oiDiffPct = $oi ? (float)($oi['diffPct'] ?? 0) : 0.0;
    $isPutUnw  = (bool)($oi['isPutUnwinding'] ?? false);
    $isCallUnw = (bool)($oi['isCallUnwinding'] ?? false);
    $oiSkewPts = 6;
    if ($oi) {
        if ($isBull) {
            if ($oiDiffPct <= -25 && !$isCallUnw) $oiSkewPts = 0;
            elseif ($isCallUnw) $oiSkewPts = 8;
            elseif ($oiDiffPct >= 20) $oiSkewPts = 10;
            elseif ($oiDiffPct >= 0) $oiSkewPts = 8;
            else $oiSkewPts = 4;
        } else {
            if ($oiDiffPct >= 25 && !$isPutUnw) $oiSkewPts = 0;
            elseif ($isPutUnw) $oiSkewPts = 8;
            elseif ($oiDiffPct <= -20) $oiSkewPts = 10;
            elseif ($oiDiffPct <= 0) $oiSkewPts = 8;
            else $oiSkewPts = 4;
        }
    }

    // 4. OI Squeeze (10 pts)
    $oiSqzPts = 5;
    if ($oi) {
        $absOi = abs($oiDiffPct);
        if ($absOi <= 15 || ($isBull && $isCallUnw) || (!$isBull && $isPutUnw)) $oiSqzPts = 10;
        elseif ($absOi <= 25) $oiSqzPts = 6;
        else $oiSqzPts = 3;
    }

    // 5. 30-Depth (10 pts)
    $depthPts = 4;
    if ($depth && !empty($depth['hasData'])) {
        if ($depth['bias'] === $dir) $depthPts = 10;
        elseif (($isBull && $depth['netDelta'] > 0) || (!$isBull && $depth['netDelta'] < 0)) $depthPts = 7;
        elseif ($depth['bias'] !== 'NEUTRAL') $depthPts = 0;
        else $depthPts = 5;
    }

    $totalScore = min(100, $stkPts + $optPts + $oiSkewPts + $oiSqzPts + $depthPts);

    $vwapValid = true;
    $effTh = 80;
    if ($vwap !== null && $vwap > 0) {
        $vwapDist = $cClose - $vwap;
        $absDist  = abs($vwapDist);
        $aligned  = $isBull ? ($vwapDist >= 0) : ($vwapDist <= 0);
        if ($aligned) {
            if ($absDist > 120) $vwapValid = false;
        } elseif ($absDist >= 60) {
            $oppExt = $isBull ? ($oiDiffPct <= -40 && !$isCallUnw) : ($oiDiffPct >= 40 && !$isPutUnw);
            if ($oppExt) $vwapValid = false;
            else $effTh = 85;
        } else {
            $vwapValid = false;
        }
    }

    $stkMaxSide = $isBull ? max($stkBullCnt, $stkBullWt) : max($stkBearCnt, $stkBearWt);
    $hasImpulse = ($stkMaxSide >= 70);
    $meetsRaw   = $hasImpulse && ($totalScore >= 80);
    $meetsVwap  = $hasImpulse && $vwapValid && ($totalScore >= $effTh);

    return [
        'dir'        => $dir,
        'score'      => $totalScore,
        'meets_raw'  => $meetsRaw,
        'meets_vwap' => $meetsVwap,
    ];
}

// Preload 30-depth 5m buckets for dates that have it
$depthByDate = [];
$depthRows = DB::table('order_flow_traded_volumes')
    ->whereBetween('trade_date', [$fromDate, $toDate])
    ->where('symbol', 'NIFTY')
    ->select('trade_date', 'trade_time', 'side', 'quantity')
    ->get();

foreach ($depthRows as $r) {
    $hm = substr($r->trade_time, 0, 5);
    $mins = ((int)substr($hm, 0, 2)) * 60 + ((int)substr($hm, 3, 2));
    $bMins = (int)(floor($mins / 5) * 5);
    $bTime = sprintf('%02d:%02d', intdiv($bMins, 60), $bMins % 60);
    if (!isset($depthByDate[$r->trade_date][$bTime])) {
        $depthByDate[$r->trade_date][$bTime] = ['buy' => 0.0, 'sell' => 0.0];
    }
    if (strtoupper($r->side) === 'BUY') $depthByDate[$r->trade_date][$bTime]['buy'] += (float)$r->quantity;
    else $depthByDate[$r->trade_date][$bTime]['sell'] += (float)$r->quantity;
}

$scenarios = ['S1_STOCKS', 'S2_OPTIONS', 'S3_BOTH', 'S4_MATRIX_RAW', 'S4_MATRIX_VWAP'];
$events = []; // Collect every trigger event for flexible analysis
$daysWithStocks = 0;
$daysWithOptions = 0;
$daysWithBoth = 0;

foreach ($dates as $idx => $date) {
    try {
        $sRes = $sc->getData(new Request(['date' => $date]))->getData(true);
    } catch (\Throwable $e) {
        continue;
    }
    if (empty($sRes['success']) || empty($sRes['breadth_by_time']) || empty($sRes['nifty_candles'])) {
        continue;
    }
    $daysWithStocks++;

    $candles = $sRes['nifty_candles'];
    $stkBreadth = $sRes['breadth_by_time'];

    $optBreadth = [];
    try {
        $oRes = $oc->getData(new Request(['date' => $date, 'range' => 5, 'basket_mode' => 'dynamic']))->getData(true);
        if (!empty($oRes['success']) && !empty($oRes['breadth_by_time'])) {
            $optBreadth = $oRes['breadth_by_time'];
        }
    } catch (\Throwable $e) {
        $optBreadth = [];
    }
    if (!empty($optBreadth)) {
        $daysWithOptions++;
        $daysWithBoth++;
    }

    // Trending OI for nearest expiry
    $toiSnaps = [];
    $expiry = DB::table('expired_expiries')
        ->where('underlying_symbol', 'NIFTY')
        ->where('instrument_type', 'OPT')
        ->where('expiry_date', '>=', $date)
        ->orderBy('expiry_date')
        ->value('expiry_date');
    if (!$expiry) {
        $expiry = DB::table('nse_expiries')
            ->where('trading_symbol', 'NIFTY')
            ->where('instrument_type', 'OPT')
            ->where('expiry_date', '>=', $date)
            ->orderBy('expiry_date')
            ->value('expiry_date');
    }
    if ($expiry) {
        try {
            $toiRes = $tc->getData(new Request(['date' => $date, 'expiry' => $expiry, 'mode' => 'historical']));
            $toiData = is_array($toiRes) ? $toiRes : ($toiRes instanceof \Illuminate\Http\JsonResponse ? $toiRes->getData(true) : null);
            if (!empty($toiData['chart']['labels'])) {
                $labels = $toiData['chart']['labels'];
                $callOi = $toiData['chart']['call_oi'] ?? [];
                $putOi  = $toiData['chart']['put_oi'] ?? [];
                foreach ($labels as $lIdx => $lTime) {
                    $cVal = (float)($callOi[$lIdx] ?? 0);
                    $pVal = (float)($putOi[$lIdx] ?? 0);
                    $tot = $cVal + $pVal;
                    $diffPct = $tot > 0 ? (($pVal - $cVal) / $tot) * 100 : 0;
                    $prevPePeak = $pVal; $prevCePeak = $cVal;
                    for ($lb = 1; $lb <= 3; $lb++) {
                        if ($lIdx - $lb >= 0) {
                            $prevPePeak = max($prevPePeak, (float)($putOi[$lIdx - $lb] ?? $pVal));
                            $prevCePeak = max($prevCePeak, (float)($callOi[$lIdx - $lb] ?? $cVal));
                        }
                    }
                    $pePrev1 = $lIdx > 0 ? (float)($putOi[$lIdx - 1] ?? $pVal) : $pVal;
                    $cePrev1 = $lIdx > 0 ? (float)($callOi[$lIdx - 1] ?? $cVal) : $cVal;
                    $peDropPct = $prevPePeak > 0 ? (($pVal - $prevPePeak) / $prevPePeak) * 100 : 0;
                    $ceDropPct = $prevCePeak > 0 ? (($cVal - $prevCePeak) / $prevCePeak) * 100 : 0;
                    $toiSnaps[$lTime] = [
                        'diffPct'         => $diffPct,
                        'isPutUnwinding'  => ($pVal < $pePrev1 && ($peDropPct <= -3.0 || ($pVal - $prevPePeak) <= -500000)),
                        'isCallUnwinding' => ($cVal < $cePrev1 && ($ceDropPct <= -3.0 || ($cVal - $prevCePeak) <= -500000)),
                    ];
                }
            }
        } catch (\Throwable $e) {}
    }

    // Sort candles by time_str
    usort($candles, fn($a, $b) => strcmp($a['time_str'], $b['time_str']));
    $nC = count($candles);

    // Running VWAP (equal-weight typical price if volume=0, else volume-weighted)
    $cumPV = 0.0; $cumV = 0.0; $cumTP = 0.0; $tpCnt = 0;

    for ($i = 0; $i < $nC; $i++) {
        $c = $candles[$i];
        $tStr = $c['time_str'];
        $tp = ((float)$c['high'] + (float)$c['low'] + (float)$c['close']) / 3.0;
        $vol = (float)($c['volume'] ?? 0);
        if ($vol > 0) { $cumPV += $tp * $vol; $cumV += $vol; }
        $cumTP += $tp; $tpCnt++;
        $vwap = $cumV > 0 ? ($cumPV / $cumV) : ($cumTP / $tpCnt);

        if ($tStr < '09:15' || $tStr > '15:15') continue;
        // Need at least 1 future candle to evaluate outcome
        if ($i >= $nC - 1) continue;

        $stk = $stkBreadth[$tStr] ?? null;
        if (!$stk) continue;
        $opt = $optBreadth[$tStr] ?? null;
        $oi  = $toiSnaps[$tStr] ?? null;

        $depthSnap = null;
        if (isset($depthByDate[$date][$tStr])) {
            $b = $depthByDate[$date][$tStr]['buy'];
            $s = $depthByDate[$date][$tStr]['sell'];
            $nd = $b - $s;
            $totD = $b + $s;
            $ratio = $totD > 0 ? abs($nd) / $totD : 0;
            $bias = ($ratio >= 0.10) ? ($nd > 0 ? 'BULL' : 'BEAR') : 'NEUTRAL';
            $depthSnap = ['hasData' => true, 'netDelta' => $nd, 'bias' => $bias];
        }

        // Previous candle stock weight for "Fresh Impulse" check
        $prevStk = ($i > 0) ? ($stkBreadth[$candles[$i - 1]['time_str']] ?? null) : null;

        $sBullWt = (float)($stk['green_weight'] ?? 0);
        $sBullCn = (float)($stk['green_count_pct'] ?? 0);
        $sBearWt = (float)($stk['red_weight'] ?? 0);
        $sBearCn = (float)($stk['red_count_pct'] ?? 0);

        $oUpWt   = $opt ? (float)($opt['up_weight'] ?? 0) : 0.0;
        $oDownWt = $opt ? (float)($opt['down_weight'] ?? 0) : 0.0;

        $s1Bull = ($sBullWt >= 80.0 && $sBullCn >= 75.0);
        $s1Bear = ($sBearWt >= 80.0 && $sBearCn >= 75.0);
        $s2Bull = ($opt !== null && $oUpWt > 75.0);
        $s2Bear = ($opt !== null && $oDownWt > 75.0);
        $s3Bull = ($s1Bull && $s2Bull);
        $s3Bear = ($s1Bear && $s2Bear);

        $mx = evalMatrixScore($stk, $opt, $oi, $depthSnap, (float)$c['close'], $vwap);

        $triggers = [];
        if ($s1Bull) $triggers['S1_STOCKS'] = 'BULL';
        elseif ($s1Bear) $triggers['S1_STOCKS'] = 'BEAR';

        if ($s2Bull) $triggers['S2_OPTIONS'] = 'BULL';
        elseif ($s2Bear) $triggers['S2_OPTIONS'] = 'BEAR';

        if ($s3Bull) $triggers['S3_BOTH'] = 'BULL';
        elseif ($s3Bear) $triggers['S3_BOTH'] = 'BEAR';

        if ($mx['meets_raw'])  $triggers['S4_MATRIX_RAW']  = $mx['dir'];
        if ($mx['meets_vwap']) $triggers['S4_MATRIX_VWAP'] = $mx['dir'];

        if (empty($triggers)) continue;

        $entry = (float)$c['close'];
        $cRange = max(0.01, (float)$c['high'] - (float)$c['low']);
        $bullBodyOk = ((float)$c['close'] > (float)$c['open']) && (((float)$c['close'] - (float)$c['low']) / $cRange >= 0.65);
        $bearBodyOk = ((float)$c['close'] < (float)$c['open']) && (((float)$c['high'] - (float)$c['close']) / $cRange >= 0.65);

        foreach ($triggers as $scen => $dir) {
            $isBull = ($dir === 'BULL');

            // Compute consecutive candles staying in direction (close > entry for BULL, < entry for BEAR)
            $streakClose = 0;
            $streakClean = 0;
            $cleanBroken = false;
            for ($k = $i + 1; $k < $nC; $k++) {
                $nk = $candles[$k];
                $favClose = $isBull ? ((float)$nk['close'] > $entry) : ((float)$nk['close'] < $entry);
                if (!$favClose) break;
                $streakClose++;
                if (!$cleanBroken) {
                    $favClean = $isBull ? ((float)$nk['low'] >= $entry) : ((float)$nk['high'] <= $entry);
                    if ($favClean) $streakClean++;
                    else $cleanBroken = true;
                }
            }

            // Compute MFE/MAE over next 2 candles (10m) and next 6 candles (30m)
            $mfe2 = 0.0; $mae2 = 0.0;
            $mfe6 = 0.0; $mae6 = 0.0;
            for ($k = $i + 1; $k < min($nC, $i + 7); $k++) {
                $nk = $candles[$k];
                $fav = $isBull ? ((float)$nk['high'] - $entry) : ($entry - (float)$nk['low']);
                $adv = $isBull ? ($entry - (float)$nk['low']) : ((float)$nk['high'] - $entry);
                if ($k <= $i + 2) {
                    if ($fav > $mfe2) $mfe2 = $fav;
                    if ($adv > $mae2) $mae2 = $adv;
                }
                if ($fav > $mfe6) $mfe6 = $fav;
                if ($adv > $mae6) $mae6 = $adv;
            }

            $prevWt = $prevStk ? (float)($isBull ? ($prevStk['green_weight'] ?? 0) : ($prevStk['red_weight'] ?? 0)) : 0.0;
            $isFresh = ($prevWt < 70.0);
            $bodyOk  = $isBull ? $bullBodyOk : $bearBodyOk;

            $events[] = [
                'date'         => $date,
                'time'         => $tStr,
                'scenario'     => $scen,
                'dir'          => $dir,
                'streak_close' => $streakClose,
                'streak_clean' => $streakClean,
                'mfe2'         => round($mfe2, 2),
                'mae2'         => round($mae2, 2),
                'mfe6'         => round($mfe6, 2),
                'mae6'         => round($mae6, 2),
                'fresh'        => $isFresh ? 1 : 0,
                'body_ok'      => $bodyOk ? 1 : 0,
            ];
        }
    }
}

$out = [
    'meta' => [
        'from' => $fromDate,
        'to' => $toDate,
        'working_days' => count($dates),
        'days_with_stocks' => $daysWithStocks,
        'days_with_options' => $daysWithOptions,
        'total_events' => count($events),
        'elapsed_sec' => round(microtime(true) - $t0, 2),
    ],
    'events' => $events,
];

file_put_contents(__DIR__ . '/backtest_6m_results.json', json_encode($out));
echo sprintf(
    "Done in %.2fs | StockDays=%d OptDays=%d TotalEvents=%d\n",
    $out['meta']['elapsed_sec'],
    $daysWithStocks,
    $daysWithOptions,
    count($events)
);
