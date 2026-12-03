<?php

namespace App\Http\Controllers;

use App\Http\Controllers\NiftyWeightageMonitorController;
use App\Http\Controllers\OptionsBreadthMonitorController;
use App\Http\Controllers\TrendingOiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class TimeSlotProbabilityController extends Controller
{
    private const CACHE_FILE = 'backtest/time_slot_6m_results.json';

    public function index(): View
    {
        $payload = $this->loadCachedResults();

        return view('backtest.time-slot-probability', [
            'meta'       => $payload['meta'] ?? [
                'from'              => '2026-06-03',
                'to'                => '2026-12-03',
                'working_days'      => 0,
                'days_with_stocks'  => 0,
                'days_with_options' => 0,
                'total_events'      => 0,
                'elapsed_sec'       => 0,
            ],
            'events'     => $payload['events'] ?? [],
            'hasData'    => !empty($payload['events']),
        ]);
    }

    public function data(): JsonResponse
    {
        $payload = $this->loadCachedResults();

        return response()->json([
            'success' => !empty($payload['events']),
            'meta'    => $payload['meta'] ?? [],
            'events'  => $payload['events'] ?? [],
        ]);
    }

    public function run(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from_date'      => 'nullable|date',
            'to_date'        => 'nullable|date',
            'stock_wt_min'   => 'nullable|numeric|min:50|max:100',
            'stock_cnt_min'  => 'nullable|numeric|min:50|max:100',
            'opt_wt_min'     => 'nullable|numeric|min:50|max:100',
        ]);

        $fromDate    = $validated['from_date'] ?? '2026-06-03';
        $toDate      = $validated['to_date'] ?? '2026-12-03';
        $stockWtMin  = (float)($validated['stock_wt_min'] ?? 80.0);
        $stockCntMin = (float)($validated['stock_cnt_min'] ?? 75.0);
        $optWtMin    = (float)($validated['opt_wt_min'] ?? 75.0);

        ini_set('memory_limit', '1024M');
        set_time_limit(0);

        $t0 = microtime(true);
        $sc = app(NiftyWeightageMonitorController::class);
        $oc = app(OptionsBreadthMonitorController::class);
        $tc = app(TrendingOiController::class);

        $dates = DB::table('nse_working_days')
            ->whereBetween('working_date', [$fromDate, $toDate])
            ->orderBy('working_date')
            ->pluck('working_date')
            ->toArray();

        $depthByDate = $this->loadDepthBuckets($fromDate, $toDate);

        $events = [];
        $daysWithStocks = 0;
        $daysWithOptions = 0;

        foreach ($dates as $date) {
            try {
                $sRes = $sc->getData(new Request(['date' => $date]))->getData(true);
            } catch (\Throwable $e) {
                continue;
            }
            if (empty($sRes['success']) || empty($sRes['breadth_by_time']) || empty($sRes['nifty_candles'])) {
                continue;
            }
            $daysWithStocks++;

            $candles    = $sRes['nifty_candles'];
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
            }

            $toiSnaps = $this->loadTrendingOi($tc, $date);

            usort($candles, fn($a, $b) => strcmp($a['time_str'], $b['time_str']));
            $nC = count($candles);

            $cumPV = 0.0; $cumV = 0.0; $cumTP = 0.0; $tpCnt = 0;

            for ($i = 0; $i < $nC; $i++) {
                $c    = $candles[$i];
                $tStr = $c['time_str'];
                $tp   = ((float)$c['high'] + (float)$c['low'] + (float)$c['close']) / 3.0;
                $vol  = (float)($c['volume'] ?? 0);
                if ($vol > 0) {
                    $cumPV += $tp * $vol;
                    $cumV  += $vol;
                }
                $cumTP += $tp;
                $tpCnt++;
                $vwap = $cumV > 0 ? ($cumPV / $cumV) : ($cumTP / $tpCnt);

                if ($tStr < '09:13' || $tStr > '15:15' || $i >= $nC - 1) {
                    continue;
                }

                $stk = $stkBreadth[$tStr] ?? null;
                if (!$stk) {
                    continue;
                }
                $opt = $optBreadth[$tStr] ?? null;
                $oi  = $toiSnaps[$tStr] ?? null;

                $depthSnap = null;
                if (isset($depthByDate[$date][$tStr])) {
                    $b     = $depthByDate[$date][$tStr]['buy'];
                    $s     = $depthByDate[$date][$tStr]['sell'];
                    $nd    = $b - $s;
                    $totD  = $b + $s;
                    $ratio = $totD > 0 ? abs($nd) / $totD : 0;
                    $bias  = ($ratio >= 0.10) ? ($nd > 0 ? 'BULL' : 'BEAR') : 'NEUTRAL';
                    $depthSnap = ['hasData' => true, 'netDelta' => $nd, 'bias' => $bias];
                }

                $prevStk = ($i > 0) ? ($stkBreadth[$candles[$i - 1]['time_str']] ?? null) : null;

                $sBullWt = (float)($stk['green_weight'] ?? 0);
                $sBullCn = (float)($stk['green_count_pct'] ?? 0);
                $sBearWt = (float)($stk['red_weight'] ?? 0);
                $sBearCn = (float)($stk['red_count_pct'] ?? 0);

                $oUpWt   = $opt ? (float)($opt['up_weight'] ?? 0) : 0.0;
                $oDownWt = $opt ? (float)($opt['down_weight'] ?? 0) : 0.0;

                $s1Bull = ($sBullWt >= $stockWtMin && $sBullCn >= $stockCntMin);
                $s1Bear = ($sBearWt >= $stockWtMin && $sBearCn >= $stockCntMin);
                $s2Bull = ($opt !== null && $oUpWt > $optWtMin);
                $s2Bear = ($opt !== null && $oDownWt > $optWtMin);
                $s3Bull = ($s1Bull && $s2Bull);
                $s3Bear = ($s1Bear && $s2Bear);

                $mx = $this->evalMatrixScore($stk, $opt, $oi, $depthSnap, (float)$c['close'], $vwap);

                $triggers = [];
                if ($s1Bull) $triggers['S1_STOCKS'] = 'BULL';
                elseif ($s1Bear) $triggers['S1_STOCKS'] = 'BEAR';

                if ($s2Bull) $triggers['S2_OPTIONS'] = 'BULL';
                elseif ($s2Bear) $triggers['S2_OPTIONS'] = 'BEAR';

                if ($s3Bull) $triggers['S3_BOTH'] = 'BULL';
                elseif ($s3Bear) $triggers['S3_BOTH'] = 'BEAR';

                if ($mx['meets_raw'])  $triggers['S4_MATRIX_RAW']  = $mx['dir'];
                if ($mx['meets_vwap']) $triggers['S4_MATRIX_VWAP'] = $mx['dir'];

                if (empty($triggers)) {
                    continue;
                }

                $entry      = (float)$c['close'];
                $cRange     = max(0.01, (float)$c['high'] - (float)$c['low']);
                $bullBodyOk = ((float)$c['close'] > (float)$c['open']) && (((float)$c['close'] - (float)$c['low']) / $cRange >= 0.65);
                $bearBodyOk = ((float)$c['close'] < (float)$c['open']) && (((float)$c['high'] - (float)$c['close']) / $cRange >= 0.65);

                foreach ($triggers as $scen => $dir) {
                    $isBull      = ($dir === 'BULL');
                    $streakClose = 0;
                    $streakClean = 0;
                    $cleanBroken = false;
                    for ($k = $i + 1; $k < $nC; $k++) {
                        $nk       = $candles[$k];
                        $favClose = $isBull ? ((float)$nk['close'] > $entry) : ((float)$nk['close'] < $entry);
                        if (!$favClose) break;
                        $streakClose++;
                        if (!$cleanBroken) {
                            $favClean = $isBull ? ((float)$nk['low'] >= $entry) : ((float)$nk['high'] <= $entry);
                            if ($favClean) $streakClean++;
                            else $cleanBroken = true;
                        }
                    }

                    $mfe2 = 0.0; $mae2 = 0.0; $mfe6 = 0.0; $mae6 = 0.0;
                    for ($k = $i + 1; $k < min($nC, $i + 7); $k++) {
                        $nk  = $candles[$k];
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
                        'fresh'        => ($prevWt < 70.0) ? 1 : 0,
                        'body_ok'      => ($isBull ? $bullBodyOk : $bearBodyOk) ? 1 : 0,
                    ];
                }
            }
        }

        $out = [
            'meta' => [
                'from'              => $fromDate,
                'to'                => $toDate,
                'working_days'      => count($dates),
                'days_with_stocks'  => $daysWithStocks,
                'days_with_options' => $daysWithOptions,
                'total_events'      => count($events),
                'elapsed_sec'       => round(microtime(true) - $t0, 2),
                'stock_wt_min'      => $stockWtMin,
                'stock_cnt_min'     => $stockCntMin,
                'opt_wt_min'        => $optWtMin,
            ],
            'events' => $events,
        ];

        Storage::disk('local')->put(self::CACHE_FILE, json_encode($out));

        return response()->json([
            'success' => true,
            'meta'    => $out['meta'],
            'events'  => $out['events'],
        ]);
    }

    private function loadCachedResults(): array
    {
        if (!Storage::disk('local')->exists(self::CACHE_FILE)) {
            return [];
        }
        $raw = Storage::disk('local')->get(self::CACHE_FILE);
        return json_decode($raw, true) ?: [];
    }

    private function loadDepthBuckets(string $fromDate, string $toDate): array
    {
        $depthByDate = [];
        $rows = DB::table('order_flow_traded_volumes')
            ->whereBetween('trade_date', [$fromDate, $toDate])
            ->where('symbol', 'NIFTY')
            ->select('trade_date', 'trade_time', 'side', 'quantity')
            ->get();

        foreach ($rows as $r) {
            $hm    = substr($r->trade_time, 0, 5);
            $mins  = ((int)substr($hm, 0, 2)) * 60 + ((int)substr($hm, 3, 2));
            $bMins = (int)(floor($mins / 5) * 5);
            $bTime = sprintf('%02d:%02d', intdiv($bMins, 60), $bMins % 60);
            if (!isset($depthByDate[$r->trade_date][$bTime])) {
                $depthByDate[$r->trade_date][$bTime] = ['buy' => 0.0, 'sell' => 0.0];
            }
            if (in_array(strtoupper($r->side), ['BUY', 'ASK'], true)) $depthByDate[$r->trade_date][$bTime]['buy'] += (float)$r->quantity;
            else $depthByDate[$r->trade_date][$bTime]['sell'] += (float)$r->quantity;
        }

        return $depthByDate;
    }

    private function loadTrendingOi(TrendingOiController $tc, string $date): array
    {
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
        if (!$expiry) {
            return $toiSnaps;
        }

        try {
            $toiRes  = $tc->getData(new Request(['date' => $date, 'expiry' => $expiry, 'mode' => 'historical']));
            $toiData = is_array($toiRes) ? $toiRes : ($toiRes instanceof JsonResponse ? $toiRes->getData(true) : null);
            if (!empty($toiData['chart']['labels'])) {
                $labels = $toiData['chart']['labels'];
                $callOi = $toiData['chart']['call_oi'] ?? [];
                $putOi  = $toiData['chart']['put_oi'] ?? [];
                foreach ($labels as $lIdx => $lTime) {
                    $cVal    = (float)($callOi[$lIdx] ?? 0);
                    $pVal    = (float)($putOi[$lIdx] ?? 0);
                    $tot     = $cVal + $pVal;
                    $diffPct = $tot > 0 ? (($pVal - $cVal) / $tot) * 100 : 0;
                    $prevPePeak = $pVal; $prevCePeak = $cVal;
                    for ($lb = 1; $lb <= 3; $lb++) {
                        if ($lIdx - $lb >= 0) {
                            $prevPePeak = max($prevPePeak, (float)($putOi[$lIdx - $lb] ?? $pVal));
                            $prevCePeak = max($prevCePeak, (float)($callOi[$lIdx - $lb] ?? $cVal));
                        }
                    }
                    $pePrev1   = $lIdx > 0 ? (float)($putOi[$lIdx - 1] ?? $pVal) : $pVal;
                    $cePrev1   = $lIdx > 0 ? (float)($callOi[$lIdx - 1] ?? $cVal) : $cVal;
                    $peDropPct = $prevPePeak > 0 ? (($pVal - $prevPePeak) / $prevPePeak) * 100 : 0;
                    $ceDropPct = $prevCePeak > 0 ? (($cVal - $prevCePeak) / $prevCePeak) * 100 : 0;
                    $toiSnaps[$lTime] = [
                        'diffPct'         => $diffPct,
                        'isPutUnwinding'  => ($pVal < $pePrev1 && ($peDropPct <= -3.0 || ($pVal - $prevPePeak) <= -500000)),
                        'isCallUnwinding' => ($cVal < $cePrev1 && ($ceDropPct <= -3.0 || ($cVal - $prevCePeak) <= -500000)),
                    ];
                }
            }
        } catch (\Throwable $e) {
            return [];
        }

        return $toiSnaps;
    }

    private function evalMatrixScore(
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

        $stkVal = $isBull ? $effBullStk : $effBearStk;
        if ($stkVal >= 80.0) $stkPts = 40;
        elseif ($stkVal >= 70.0) $stkPts = (int)round(30 + (($stkVal - 70.0) / 10.0) * 9);
        elseif ($stkVal >= 55.0) $stkPts = (int)round(14 + (($stkVal - 55.0) / 15.0) * 15);
        else $stkPts = (int)round(($stkVal / 55.0) * 13);

        $optVal = $isBull ? $optUpWt : $optDownWt;
        $optOpp = $isBull ? $optDownWt : $optUpWt;
        if ($optOpp >= 70.0) $optPts = 0;
        elseif ($optVal >= 70.0) $optPts = 30;
        elseif ($optVal >= 55.0) $optPts = (int)round(16 + (($optVal - 55.0) / 15.0) * 13);
        else $optPts = (int)round(($optVal / 55.0) * 15);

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

        $oiSqzPts = 5;
        if ($oi) {
            $absOi = abs($oiDiffPct);
            if ($absOi <= 15 || ($isBull && $isCallUnw) || (!$isBull && $isPutUnw)) $oiSqzPts = 10;
            elseif ($absOi <= 25) $oiSqzPts = 6;
            else $oiSqzPts = 3;
        }

        $depthPts = 4;
        if ($depth && !empty($depth['hasData'])) {
            if ($depth['bias'] === $dir) $depthPts = 10;
            elseif (($isBull && $depth['netDelta'] > 0) || (!$isBull && $depth['netDelta'] < 0)) $depthPts = 7;
            elseif ($depth['bias'] !== 'NEUTRAL') $depthPts = 0;
            else $depthPts = 5;
        }

        $totalScore = min(100, $stkPts + $optPts + $oiSkewPts + $oiSqzPts + $depthPts);

        $vwapValid = true;
        $effTh     = 80;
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
        $hasImpulse = ($stkMaxSide >= 70.0);

        return [
            'dir'        => $dir,
            'score'      => $totalScore,
            'meets_raw'  => $hasImpulse && ($totalScore >= 80),
            'meets_vwap' => $hasImpulse && $vwapValid && ($totalScore >= $effTh),
        ];
    }
}
