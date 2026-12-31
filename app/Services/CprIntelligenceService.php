<?php

namespace App\Services;

use App\Models\CprLevelAlert;
use DateTime;
use Illuminate\Support\Facades\DB;

class CprIntelligenceService
{
    /**
     * Get list of recent available trading dates for NIFTY spot 5m data.
     */
    public function getAvailableDates(int $limit = 60): array
    {
        return DB::table('ohlc_5m_quotes')
            ->selectRaw('DISTINCT DATE(ts_at) as d')
            ->where('instrument_key', 'NSE_INDEX|Nifty 50')
            ->where('instrument_type', 'INDEX')
            ->orderByDesc('d')
            ->limit($limit)
            ->pluck('d')
            ->toArray();
    }

    /**
     * Main dashboard payload for a given trade date (defaults to latest available).
     */
    public function buildDashboard(?string $date = null, float $proximityPts = 15.0): array
    {
        $availableDates = $this->getAvailableDates(60);
        if (empty($availableDates)) {
            return ['error' => 'No NIFTY 5m spot data found in ohlc_5m_quotes.'];
        }

        $targetDate = ($date && in_array($date, $availableDates, true))
            ? $date
            : $availableDates[0];

        // Load up to 45 prior trading days for Monthly CPR, 20d width percentile, and 15d VCPR tracking
        $fromDate = date('Y-m-d', strtotime($targetDate . ' -95 days'));
        $rawBars = DB::select("
            SELECT DATE(ts_at) as d, TIME(ts_at) as t, open, high, low, close, volume
            FROM ohlc_5m_quotes
            WHERE instrument_key = 'NSE_INDEX|Nifty 50'
              AND instrument_type = 'INDEX'
              AND ts_at >= ?
              AND ts_at <= ?
              AND TIME(ts_at) >= '09:15:00'
              AND TIME(ts_at) <= '15:29:00'
            ORDER BY ts_at ASC, (CASE WHEN trading_symbol = 'NIFTY' THEN 0 ELSE 1 END) ASC
        ", ["$fromDate 00:00:00", "$targetDate 23:59:59"]);

        $days = [];
        $seen = [];
        foreach ($rawBars as $r) {
            $t = substr($r->t, 0, 5);
            $k = $r->d . ' ' . $t;
            if (isset($seen[$k])) continue;
            $seen[$k] = true;
            $days[$r->d][] = [
                't' => $t,
                'o' => (float)$r->open,
                'h' => (float)$r->high,
                'l' => (float)$r->low,
                'c' => (float)$r->close,
                'v' => (int)$r->volume,
            ];
        }
        ksort($days);
        $dates = array_keys($days);
        if (count($dates) < 3) {
            return ['error' => 'Not enough historical days to compute CPR for ' . $targetDate];
        }

        // Daily OHLC summary
        $daily = [];
        foreach ($dates as $d) {
            $bars = $days[$d];
            $daily[$d] = [
                'o' => $bars[0]['o'],
                'h' => max(array_column($bars, 'h')),
                'l' => min(array_column($bars, 'l')),
                'c' => $bars[count($bars) - 1]['c'],
                'bars_count' => count($bars),
            ];
        }

        // Compute weekly & monthly aggregates (strictly completed prior periods)
        $weekGroups = [];
        $monthGroups = [];
        foreach ($dates as $d) {
            $dt = new DateTime($d);
            $wk = $dt->format('o-W');
            $mo = $dt->format('Y-m');
            if (!isset($weekGroups[$wk])) $weekGroups[$wk] = ['h' => -INF, 'l' => INF, 'c' => 0];
            $weekGroups[$wk]['h'] = max($weekGroups[$wk]['h'], $daily[$d]['h']);
            $weekGroups[$wk]['l'] = min($weekGroups[$wk]['l'], $daily[$d]['l']);
            $weekGroups[$wk]['c'] = $daily[$d]['c'];

            if (!isset($monthGroups[$mo])) $monthGroups[$mo] = ['h' => -INF, 'l' => INF, 'c' => 0];
            $monthGroups[$mo]['h'] = max($monthGroups[$mo]['h'], $daily[$d]['h']);
            $monthGroups[$mo]['l'] = min($monthGroups[$mo]['l'], $daily[$d]['l']);
            $monthGroups[$mo]['c'] = $daily[$d]['c'];
        }
        $wkKeys = array_keys($weekGroups);
        $wkIdxMap = array_flip($wkKeys);
        $moKeys = array_keys($monthGroups);
        $moIdxMap = array_flip($moKeys);

        // Build VCPR 3-state tracker & 20-day width history up to $targetDate
        $vcprs = [];
        $widthHist = [];
        $todayIdx = array_search($targetDate, $dates, true);
        $prevDate = $dates[$todayIdx - 1];
        $prev2Date = $todayIdx >= 2 ? $dates[$todayIdx - 2] : null;

        for ($di = 1; $di <= $todayIdx; $di++) {
            $d = $dates[$di];
            $prevD = $dates[$di - 1];
            $cprD = $this->calcPivots($daily[$prevD]['h'], $daily[$prevD]['l'], $daily[$prevD]['c']);
            $widthHist[$d] = $cprD['widthPct'];

            // Age existing VCPRs
            $nextVcprs = [];
            foreach ($vcprs as $vc) {
                $vc['age']++;
                if ($vc['age'] <= 15) {
                    $nextVcprs[] = $vc;
                }
            }

            // Update state of existing VCPRs using $d's intraday bars
            $bars = $days[$d];
            $todayEntered = false;
            $firstTouchInfo = null;
            foreach ($bars as $bi => $b) {
                if ($b['l'] <= $cprD['top'] && $b['h'] >= $cprD['bot']) {
                    $todayEntered = true;
                }
                foreach ($nextVcprs as &$vc) {
                    if ($vc['state'] === 'CONSUMED') continue;
                    $touches = ($b['l'] <= $vc['top'] && $b['h'] >= $vc['bot']);
                    $consumed = ($b['l'] <= $vc['bot'] && $b['h'] >= $vc['top'])
                        || ($bi > 0 && (($bars[$bi - 1]['c'] < $vc['bot'] && $b['c'] > $vc['top']) || ($bars[$bi - 1]['c'] > $vc['top'] && $b['c'] < $vc['bot'])));

                    if ($touches && $vc['state'] === 'VIRGIN' && $d === $targetDate) {
                        $vc['touched_today'] = true;
                        $vc['touch_time'] = $b['t'];
                        $rng = max(0.01, $b['h'] - $b['l']);
                        $uwR = ($b['h'] - max($b['o'], $b['c'])) / $rng;
                        $lwR = (min($b['o'], $b['c']) - $b['l']) / $rng;
                        $vc['touch_wick_pct'] = round(max($uwR, $lwR) * 100, 1);
                        $vc['touch_dir'] = ($bi > 0 && $bars[$bi - 1]['c'] < $vc['bot']) ? 'PE' : 'CE';
                    }
                    if ($consumed) {
                        $vc['state'] = 'CONSUMED';
                        $vc['consumed_date'] = $d;
                    } elseif ($touches && $vc['state'] === 'VIRGIN') {
                        $vc['state'] = 'TESTED';
                        $vc['tested_date'] = $d;
                    }
                }
                unset($vc);
            }

            // If $d didn't touch its own CPR, register it as a new VIRGIN CPR for future days
            if (!$todayEntered && $di < $todayIdx) {
                $nextVcprs[] = [
                    'date' => $d,
                    'age' => 0,
                    'top' => round($cprD['top'], 2),
                    'p' => round($cprD['p'], 2),
                    'bot' => round($cprD['bot'], 2),
                    'width' => round($cprD['width'], 2),
                    'state' => 'VIRGIN',
                    'touched_today' => false,
                    'touch_time' => null,
                    'touch_wick_pct' => null,
                    'touch_dir' => null,
                ];
            }
            $vcprs = $nextVcprs;
        }

        $todayBars = $days[$targetDate];

        // Load 1-minute NIFTY spot candles once and merge into today's 5m series
        // so incomplete/forming 5m bars (and latest LTP) stay real-time instead of
        // lagging behind the 5-minute cron write.
        $bars1mData = $this->load1mBarsForDate($targetDate);
        $bars1m = $bars1mData['bars'];
        $source1m = $bars1mData['source'];
        $candleSource = 'ohlc_5m_quotes';
        $isFormingBar = false;
        $formingMins = 0;
        $last1mTime = !empty($bars1m) ? $bars1m[count($bars1m) - 1]['t'] : null;

        if (!empty($bars1m)) {
            $todayMap = [];
            foreach ($todayBars as $tb) {
                $todayMap[$tb['t']] = $tb;
            }
            $m5From1m = [];
            foreach ($bars1m as $b1) {
                $hh = (int) substr($b1['t'], 0, 2);
                $mm = (int) substr($b1['t'], 3, 2);
                $b5 = sprintf('%02d:%02d', $hh, intdiv($mm, 5) * 5);
                if (!isset($m5From1m[$b5])) {
                    $m5From1m[$b5] = [
                        't' => $b5,
                        'o' => $b1['o'],
                        'h' => $b1['h'],
                        'l' => $b1['l'],
                        'c' => $b1['c'],
                        'v' => $b1['v'],
                        'mins' => 1,
                    ];
                } else {
                    $m5From1m[$b5]['h'] = max($m5From1m[$b5]['h'], $b1['h']);
                    $m5From1m[$b5]['l'] = min($m5From1m[$b5]['l'], $b1['l']);
                    $m5From1m[$b5]['c'] = $b1['c'];
                    $m5From1m[$b5]['v'] += $b1['v'];
                    $m5From1m[$b5]['mins']++;
                }
            }

            $mergedAny = false;
            foreach ($m5From1m as $b5 => $agg) {
                if (!isset($todayMap[$b5])) {
                    $todayMap[$b5] = [
                        't' => $agg['t'],
                        'o' => $agg['o'],
                        'h' => $agg['h'],
                        'l' => $agg['l'],
                        'c' => $agg['c'],
                        'v' => $agg['v'],
                        'mins' => $agg['mins'],
                    ];
                    $mergedAny = true;
                } else {
                    $existing = $todayMap[$b5];
                    // If 1m aggregate has a fresher close/high/low (e.g. 10:10 missing 10:14),
                    // refresh the bucket so chart matches actual 1m tape.
                    $diffH = $agg['h'] > $existing['h'];
                    $diffL = $agg['l'] < $existing['l'];
                    $diffC = abs($agg['c'] - $existing['c']) > 0.001;
                    if ($agg['mins'] >= 5 || $b5 === array_key_last($m5From1m) || $diffH || $diffL || $diffC) {
                        $todayMap[$b5] = [
                            't' => $b5,
                            'o' => $existing['o'] > 0 ? $existing['o'] : $agg['o'],
                            'h' => max($existing['h'], $agg['h']),
                            'l' => min($existing['l'], $agg['l']),
                            'c' => $agg['c'],
                            'v' => max($existing['v'], $agg['v']),
                            'mins' => $agg['mins'],
                        ];
                        $mergedAny = true;
                    }
                }
            }
            if ($mergedAny) {
                ksort($todayMap);
                $todayBars = array_values($todayMap);
                $days[$targetDate] = $todayBars;
                $daily[$targetDate]['h'] = max(array_column($todayBars, 'h'));
                $daily[$targetDate]['l'] = min(array_column($todayBars, 'l'));
                $daily[$targetDate]['c'] = $todayBars[count($todayBars) - 1]['c'];
                $daily[$targetDate]['bars_count'] = count($todayBars);
                $candleSource = 'ohlc_5m + 1m_live';
            }

            $lastAggKey = array_key_last($m5From1m);
            $lastAgg = $lastAggKey !== null ? $m5From1m[$lastAggKey] : null;
            if ($lastAgg && $targetDate === now()->format('Y-m-d') && $lastAgg['mins'] < 5) {
                $isFormingBar = true;
                $formingMins = $lastAgg['mins'];
            }
        }

        $lastBar = $todayBars[count($todayBars) - 1];
        $prevBar = count($todayBars) >= 2 ? $todayBars[count($todayBars) - 2] : $lastBar;
        // Anti-repaint: for candle-pattern strategy checks, evaluate on the latest completed 5m bar
        // when the newest bar is still forming intra-bar.
        $evalBar = ($isFormingBar && count($todayBars) >= 2) ? $todayBars[count($todayBars) - 2] : $lastBar;
        $evalPrevBar = ($isFormingBar && count($todayBars) >= 3) ? $todayBars[count($todayBars) - 3] : $prevBar;
        $spotLtp = !empty($bars1m) ? $bars1m[count($bars1m) - 1]['c'] : $lastBar['c'];
        $openPrice = $todayBars[0]['o'];

        $todayCpr = $this->calcPivots($daily[$prevDate]['h'], $daily[$prevDate]['l'], $daily[$prevDate]['c']);
        $prevCpr = $prev2Date ? $this->calcPivots($daily[$prev2Date]['h'], $daily[$prev2Date]['l'], $daily[$prev2Date]['c']) : null;
        $valueRel = $prevCpr ? $this->valueRel($todayCpr, $prevCpr) : 'UNKNOWN';

        // Weekly / Monthly CPR
        $dt = new DateTime($targetDate);
        $wkIdx = $wkIdxMap[$dt->format('o-W')];
        $weeklyCpr = $wkIdx > 0
            ? $this->calcPivots($weekGroups[$wkKeys[$wkIdx - 1]]['h'], $weekGroups[$wkKeys[$wkIdx - 1]]['l'], $weekGroups[$wkKeys[$wkIdx - 1]]['c'])
            : null;
        $moIdx = $moIdxMap[$dt->format('Y-m')];
        $monthlyCpr = $moIdx > 0
            ? $this->calcPivots($monthGroups[$moKeys[$moIdx - 1]]['h'], $monthGroups[$moKeys[$moIdx - 1]]['l'], $monthGroups[$moKeys[$moIdx - 1]]['c'])
            : null;

        // 20-day width percentile (strictly past 20 days before targetDate)
        $histValues = array_values($widthHist);
        array_pop($histValues); // remove today
        $past20 = array_slice($histValues, -20);
        $widthRank = 50.0;
        if (count($past20) >= 5) {
            $below = 0;
            foreach ($past20 as $w) {
                if ($w <= $todayCpr['widthPct']) $below++;
            }
            $widthRank = round(($below / count($past20)) * 100, 1);
        }
        $widthBucket = 'MEDIUM';
        if ($widthRank <= 20) $widthBucket = 'VERY_NARROW';
        elseif ($widthRank <= 40) $widthBucket = 'NARROW';
        elseif ($widthRank <= 60) $widthBucket = 'MEDIUM';
        elseif ($widthRank <= 80) $widthBucket = 'WIDE';
        else $widthBucket = 'VERY_WIDE';

        // Opening location
        $pdh = $daily[$prevDate]['h'];
        $pdl = $daily[$prevDate]['l'];
        $pdc = $daily[$prevDate]['c'];
        $openLoc = 'INSIDE_CPR';
        if ($openPrice > $pdh) $openLoc = 'ABOVE_PDH';
        elseif ($openPrice > $todayCpr['top']) $openLoc = 'ABOVE_CPR';
        elseif ($openPrice < $pdl) $openLoc = 'BELOW_PDL';
        elseif ($openPrice < $todayCpr['bot']) $openLoc = 'BELOW_CPR';

        // EMA 20 on 5m spot (warmed from prev day)
        $warmup = array_slice($days[$prevDate], -30);
        $ema20 = $warmup[0]['c'];
        $k = 2.0 / 21.0;
        foreach ($warmup as $wb) {
            $ema20 = ($wb['c'] - $ema20) * $k + $ema20;
        }
        foreach ($todayBars as $tb) {
            $ema20 = ($tb['c'] - $ema20) * $k + $ema20;
        }

        // Opening Range 15m (first 3 bars)
        $or15Bars = array_slice($todayBars, 0, min(3, count($todayBars)));
        $or15High = max(array_column($or15Bars, 'h'));
        $or15Low = min(array_column($or15Bars, 'l'));

        // Live/Historical 5m OI Summary
        $oiRow = DB::table('oi_5m_summary')
            ->where('symbol', 'NIFTY')
            ->where('trade_date', $targetDate)
            ->orderByDesc('bar_time')
            ->first();

        $oiData = $oiRow ? [
            'bar_time' => substr($oiRow->bar_time, 0, 5),
            'pcr_oi' => (float)$oiRow->pcr_oi,
            'pcr_diff_oi' => (float)$oiRow->pcr_diff_oi,
            'ce_diff_oi' => (int)$oiRow->ce_diff_oi,
            'pe_diff_oi' => (int)$oiRow->pe_diff_oi,
            'atm_ce_diff_oi' => (int)$oiRow->atm_ce_diff_oi,
            'atm_pe_diff_oi' => (int)$oiRow->atm_pe_diff_oi,
            'atm_ce_buildup' => $oiRow->atm_ce_buildup,
            'atm_pe_buildup' => $oiRow->atm_pe_buildup,
            'oisq_diff_pct' => (float)$oiRow->oisq_diff_pct,
            'max_ce_oi_strike' => $oiRow->max_ce_oi_strike,
            'max_pe_oi_strike' => $oiRow->max_pe_oi_strike,
            'bias' => ((int)$oiRow->pe_diff_oi > (int)$oiRow->ce_diff_oi) ? 'BULL' : 'BEAR',
            'strong_bull' => ((float)$oiRow->pcr_diff_oi >= 1.25 && (int)$oiRow->atm_pe_diff_oi > (int)$oiRow->atm_ce_diff_oi),
            'strong_bear' => ((float)$oiRow->pcr_diff_oi > 0 && (float)$oiRow->pcr_diff_oi <= 0.80 && (int)$oiRow->atm_ce_diff_oi > (int)$oiRow->atm_pe_diff_oi),
        ] : null;

        // Live/Historical DOM-30 Snapshot & Order Flow (NIFTY)
        $dom = $this->getLatestDom30($targetDate);
        $of5m = $this->getLatestOrderFlow5m($targetDate);
        $intel = $this->getLatestIntelligence($targetDate);

        // Futures Price & Real VWAP/ATP (prefer live DOM-30 futures LTP/ATP, fallback to expired_ohlc)
        $futPrice = $dom['ltp'] ?? null;
        $futVwap = $dom['atp'] ?? null;
        if (!$futPrice || !$futVwap) {
            $futFallback = $this->getFuturesFallback($targetDate);
            $futPrice = $futPrice ?: $futFallback['price'];
            $futVwap = $futVwap ?: $futFallback['vwap'];
        }
        $basis = ($futPrice && $spotLtp) ? round($futPrice - $spotLtp, 2) : null;
        $vwapSide = ($futPrice && $futVwap) ? ($futPrice >= $futVwap ? 'ABOVE' : 'BELOW') : 'UNKNOWN';
        $vwapSpotAdj = ($futVwap !== null && $basis !== null) ? round($futVwap - $basis, 2) : null;

        // Nearest Expiry & 0-DTE flag
        $expiryInfo = $this->getExpiryInfo($targetDate);

        // Build intraday chart candles (previous day tail + full today) with 20 EMA
        $chartCandles = [];
        $emaSeries = [];
        $cEma = $warmup[0]['c'];
        foreach ($warmup as $wb) {
            $cEma = ($wb['c'] - $cEma) * $k + $cEma;
        }
        $prevTail = array_slice($days[$prevDate], -25);
        $prevSeedEma = $days[$prevDate][0]['c'];
        foreach ($days[$prevDate] as $idxPb => $pbRow) {
            $prevSeedEma = ($pbRow['c'] - $prevSeedEma) * $k + $prevSeedEma;
            if ($idxPb >= count($days[$prevDate]) - 25) {
                $ts = strtotime("$prevDate {$pbRow['t']}:00");
                $chartCandles[] = ['time' => $ts, 'open' => $pbRow['o'], 'high' => $pbRow['h'], 'low' => $pbRow['l'], 'close' => $pbRow['c']];
                $emaSeries[] = ['time' => $ts, 'value' => round($prevSeedEma, 2)];
            }
        }
        $todayEmaRun = $prevSeedEma;
        foreach ($todayBars as $tbIdx => $tbRow) {
            $todayEmaRun = ($tbRow['c'] - $todayEmaRun) * $k + $todayEmaRun;
            $ts = strtotime("$targetDate {$tbRow['t']}:00");
            $isLastForming = $isFormingBar && ($tbIdx === count($todayBars) - 1);
            $chartCandles[] = [
                'time' => $ts,
                'open' => $tbRow['o'],
                'high' => $tbRow['h'],
                'low' => $tbRow['l'],
                'close' => $tbRow['c'],
                'forming' => $isLastForming,
            ];
            $emaSeries[] = ['time' => $ts, 'value' => round($todayEmaRun, 2)];
        }

        // Build 1-minute chart candles + 20 EMA for instant 1m chart switching
        $chartCandles1m = [];
        $emaSeries1m = [];
        if (!empty($bars1m)) {
            $ema1m = $bars1m[0]['c'];
            foreach ($bars1m as $b1) {
                $ema1m = ($b1['c'] - $ema1m) * $k + $ema1m;
                $ts1 = strtotime("$targetDate {$b1['t']}:00");
                $chartCandles1m[] = [
                    'time' => $ts1,
                    'open' => $b1['o'],
                    'high' => $b1['h'],
                    'low' => $b1['l'],
                    'close' => $b1['c'],
                ];
                $emaSeries1m[] = ['time' => $ts1, 'value' => round($ema1m, 2)];
            }
        }

        // Candle stats on evaluation bar (latest closed 5m bar to avoid intra-bar repaint)
        $rng = max(0.01, $evalBar['h'] - $evalBar['l']);
        $lastCandle = [
            'time' => $evalBar['t'],
            'open' => $evalBar['o'],
            'high' => $evalBar['h'],
            'low' => $evalBar['l'],
            'close' => $evalBar['c'],
            'bull' => $evalBar['c'] > $evalBar['o'],
            'bear' => $evalBar['c'] < $evalBar['o'],
            'body_pct' => round((abs($evalBar['c'] - $evalBar['o']) / $rng) * 100, 1),
            'upper_wick_pct' => round((($evalBar['h'] - max($evalBar['o'], $evalBar['c'])) / $rng) * 100, 1),
            'lower_wick_pct' => round(((min($evalBar['o'], $evalBar['c']) - $evalBar['l']) / $rng) * 100, 1),
        ];

        // Attach distance & sort VCPRs
        foreach ($vcprs as &$vc) {
            $mid = ($vc['top'] + $vc['bot']) / 2.0;
            $vc['distance_pts'] = round($mid - $spotLtp, 2);
            $vc['abs_dist'] = abs($vc['distance_pts']);
        }
        unset($vc);
        usort($vcprs, fn($a, $b) => $a['date'] <=> $b['date']);
        $vcprsDesc = array_reverse($vcprs);

        // Build Level Proximity & DOM-30 Watchlist (with Basis-Adjusted Futures Price)
        $levelWatch = $this->buildLevelWatch(
            $spotLtp,
            $todayCpr,
            $weeklyCpr,
            $pdh,
            $pdl,
            $pdc,
            $vcprsDesc,
            $dom,
            $of5m,
            $lastCandle,
            $proximityPts,
            $basis
        );

        // Evaluate 6 Validated Strategies + Tier-S Snipers
        $atmStrike = (int)(round($spotLtp / 50.0) * 50);
        $strategies = $this->evaluateStrategies([
            'targetDate' => $targetDate,
            'spotLtp' => $spotLtp,
            'futPrice' => $futPrice,
            'futVwap' => $futVwap,
            'vwapSide' => $vwapSide,
            'openPrice' => $openPrice,
            'openLoc' => $openLoc,
            'todayCpr' => $todayCpr,
            'weeklyCpr' => $weeklyCpr,
            'valueRel' => $valueRel,
            'widthBucket' => $widthBucket,
            'widthRank' => $widthRank,
            'pdh' => $pdh,
            'pdl' => $pdl,
            'or15High' => $or15High,
            'or15Low' => $or15Low,
            'ema20' => $ema20,
            'lastCandle' => $lastCandle,
            'prevBar' => $evalPrevBar,
            'oiData' => $oiData,
            'vcprs' => $vcprsDesc,
            'dom' => $dom,
            'of5m' => $of5m,
            'atmStrike' => $atmStrike,
        ]);

        // Build 1-minute level touch/reversal timeline + 5-minute completed bar recap (reusing loaded 1m bars)
        $timeline1m = $this->buildTimeline1mAndRecap5m($targetDate, $levelWatch, $proximityPts, $bars1mData);
        $this->recordUnifiedAlertsFromEvents($targetDate, $timeline1m['events_1m']);

        // Recent persisted alerts for this date
        $recentAlerts = CprLevelAlert::where('trade_date', $targetDate)
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->toArray();

        return [
            'meta' => [
                'trade_date' => $targetDate,
                'prev_date' => $prevDate,
                'available_dates' => $availableDates,
                'last_bar_time' => $lastBar['t'],
                'eval_bar_time' => $evalBar['t'],
                'last_1m_time' => $last1mTime,
                'is_forming_bar' => $isFormingBar,
                'forming_mins' => $formingMins,
                'candle_source' => $candleSource,
                'proximity_pts' => $proximityPts,
                'generated_at' => now()->format('Y-m-d H:i:s'),
                'is_today' => $targetDate === now()->format('Y-m-d'),
                'data_source_1m' => $timeline1m['source'],
                'bars_1m_count' => $timeline1m['bars_1m_count'],
            ],
            'market' => [
                'spot_ltp' => round($spotLtp, 2),
                'spot_open' => round($openPrice, 2),
                'day_high' => round($daily[$targetDate]['h'], 2),
                'day_low' => round($daily[$targetDate]['l'], 2),
                'futures_ltp' => $futPrice ? round($futPrice, 2) : null,
                'futures_vwap' => $futVwap ? round($futVwap, 2) : null,
                'vwap_spot_adj' => $vwapSpotAdj,
                'vwap_side' => $vwapSide,
                'basis' => $basis,
                'expiry' => $expiryInfo,
                'atm_strike' => $atmStrike,
                'ema20' => round($ema20, 2),
                'or15_high' => round($or15High, 2),
                'or15_low' => round($or15Low, 2),
                'open_loc' => $openLoc,
                'last_candle' => $lastCandle,
            ],
            'chart' => [
                'candles' => $chartCandles,
                'ema20' => $emaSeries,
                'candles_1m' => $chartCandles1m,
                'ema20_1m' => $emaSeries1m,
            ],
            'cpr' => [
                'daily' => $this->roundPivots($todayCpr),
                'previous' => $prevCpr ? $this->roundPivots($prevCpr) : null,
                'weekly' => $weeklyCpr ? $this->roundPivots($weeklyCpr) : null,
                'monthly' => $monthlyCpr ? $this->roundPivots($monthlyCpr) : null,
                'value_rel' => $valueRel,
                'width_bucket' => $widthBucket,
                'width_rank_pct' => $widthRank,
                'pdh' => round($pdh, 2),
                'pdl' => round($pdl, 2),
                'pdc' => round($pdc, 2),
            ],
            'oi' => $oiData,
            'dom30' => $dom,
            'order_flow_5m' => $of5m,
            'intelligence' => $intel,
            'level_watch' => $levelWatch,
            'level_events_1m' => $timeline1m['events_1m'],
            'five_min_recap' => $timeline1m['recap_5m'],
            'vcprs' => $vcprsDesc,
            'strategies' => $strategies,
            'recent_alerts' => $recentAlerts,
            'backtest_summary' => $this->getVerifiedBacktestSummary(),
        ];
    }

    /**
     * Persist high-conviction CPR / Pivot / PD / Weekly CPR DOM-30 absorption & rejection events
     * into the centralized unified_alert_logs table (idempotent via alert_key).
     */
    private function recordUnifiedAlertsFromEvents(string $date, array $events): void
    {
        $keyLevels = ['S1', 'S2', 'S3', 'R1', 'R2', 'R3', 'BC', 'P', 'TC', 'PDL', 'PDH', 'PDC', 'W_BC', 'W_P', 'W_TC'];

        foreach ($events as $ev) {
            $lvName = strtoupper((string) ($ev['level_name'] ?? ''));
            if (!in_array($lvName, $keyLevels, true)) {
                continue;
            }
            if (($ev['event_type'] ?? '') !== 'ABSORPTION' || ($ev['severity'] ?? '') !== 'TIER_A') {
                continue;
            }

            $dir = strtoupper((string) ($ev['direction'] ?? 'NEUTRAL'));
            $obi30 = isset($ev['obi_30']) ? (float) $ev['obi_30'] : null;
            $obi5 = isset($ev['obi_5']) ? (float) $ev['obi_5'] : null;
            $ice = (int) ($ev['iceberg_count'] ?? 0);
            $rel = (int) ($ev['reload_count'] ?? 0);
            $bullRev = (int) ($ev['bull_rev_prob'] ?? 0);
            $bearRev = (int) ($ev['bear_rev_prob'] ?? 0);
            $delta = (int) ($ev['net_delta'] ?? 0);
            $minTime = (string) ($ev['minute_time'] ?? '');
            $bucket = (string) ($ev['bucket_5m'] ?? substr($minTime, 0, 5));

            $isBullHold = $dir === 'BULL'
                && (($obi30 !== null && $obi30 >= 1.50) || $bullRev >= 50)
                && ($ice >= 1 || $rel >= 25);
            $isBearReject = $dir === 'BEAR'
                && (($obi30 !== null && $obi30 <= 0.75) || $bearRev >= 50)
                && ($ice >= 1 || $rel >= 25 || $bearRev >= 50);

            if (!$isBullHold && !$isBearReject) {
                continue;
            }

            $alertType = $isBearReject ? 'CPR_LEVEL_REJECTION' : 'CPR_LEVEL_SUPPORT';
            $badge = $isBearReject ? 'TIER_A REJECT' : 'TIER_A SUPPORT';
            $alertKey = "CPR_ABS:{$date}:{$lvName}:{$dir}:{$bucket}";
            $lvPrice = (float) ($ev['level_price'] ?? 0);
            $spotClose = (float) ($ev['spot_close'] ?? $lvPrice);
            $revProb = $isBearReject ? $bearRev : $bullRev;

            $reasons = [];
            if ($obi30 !== null) {
                $reasons[] = 'OBI30 ' . number_format($obi30, 2);
            }
            if ($obi5 !== null) {
                $reasons[] = 'OBI5 ' . number_format($obi5, 2);
            }
            if ($ice > 0) {
                $reasons[] = "Ice:{$ice}";
            }
            if ($rel > 0) {
                $reasons[] = "Rel:{$rel}";
            }
            if ($revProb >= 20) {
                $reasons[] = ($isBearReject ? 'BearRev ' : 'BullRev ') . "{$revProb}%";
            }
            if ($delta !== 0) {
                $reasons[] = 'Δ ' . ($delta > 0 ? '+' : '') . $delta;
            }

            try {
                \App\Models\UnifiedAlertLog::record([
                    'alert_key' => $alertKey,
                    'source' => 'CPR_INTELLIGENCE',
                    'alert_type' => $alertType,
                    'symbol' => 'NIFTY',
                    'trade_date' => $date,
                    'timeframe' => '1m',
                    'direction' => $isBearReject ? 'BEARISH' : 'BULLISH',
                    'badge' => $badge,
                    'title' => sprintf(
                        '%s (%s) %s · %s',
                        $lvName,
                        number_format($lvPrice, 2),
                        $isBearReject ? 'BEAR Rejection' : 'BULL Absorption Hold',
                        $minTime
                    ),
                    'detail' => sprintf(
                        'CPR/Level %s at %s held with DOM-30 absorption (%s). Sample rule from 2026-12-28.',
                        $lvName,
                        number_format($lvPrice, 2),
                        implode(' · ', $reasons)
                    ),
                    'reasons' => $reasons,
                    'price' => $spotClose,
                    'bar_time' => $minTime,
                    'triggered_at' => "{$date} {$minTime}:00",
                    'payload' => [
                        'sample_rule' => 'cpr_dom30_v1_2026_12_28',
                        'level_name' => $lvName,
                        'level_group' => $ev['level_group'] ?? null,
                        'level_price' => $lvPrice,
                        'spot_close' => $spotClose,
                        'obi_30' => $obi30,
                        'obi_5' => $obi5,
                        'iceberg_count' => $ice,
                        'reload_count' => $rel,
                        'net_delta' => $delta,
                        'bull_rev_prob' => $bullRev,
                        'bear_rev_prob' => $bearRev,
                        'fwd_5m_move' => $ev['fwd_5m_move'] ?? null,
                    ],
                ]);
            } catch (\Throwable $e) {
                // Never break dashboard loading if alert logging encounters a transient error
            }
        }
    }

    private function calcPivots(float $h, float $l, float $c): array
    {
        $p = ($h + $l + $c) / 3.0;
        $bc = ($h + $l) / 2.0;
        $tc = 2.0 * $p - $bc;
        $top = max($tc, $bc);
        $bot = min($tc, $bc);
        $width = $top - $bot;
        $widthPct = $p > 0 ? ($width / $p) * 100.0 : 0.0;
        return [
            'h' => $h, 'l' => $l, 'c' => $c,
            'p' => $p, 'bc' => $bc, 'tc' => $tc,
            'top' => $top, 'bot' => $bot,
            'width' => $width, 'widthPct' => $widthPct,
            'r1' => 2 * $p - $l, 's1' => 2 * $p - $h,
            'r2' => $p + ($h - $l), 's2' => $p - ($h - $l),
            'r3' => $h + 2 * ($p - $l), 's3' => $l - 2 * ($h - $p),
        ];
    }

    private function roundPivots(array $p): array
    {
        $out = [];
        foreach ($p as $k => $v) {
            $out[$k] = is_float($v) ? round($v, 2) : $v;
        }
        return $out;
    }

    private function valueRel(array $t, array $p): string
    {
        if ($t['bot'] > $p['top']) return 'HIGHER';
        if ($t['top'] < $p['bot']) return 'LOWER';
        if ($t['top'] <= $p['top'] && $t['bot'] >= $p['bot']) return 'INSIDE';
        if ($t['top'] >= $p['top'] && $t['bot'] <= $p['bot']) return 'OUTSIDE';
        return $t['p'] > $p['p'] ? 'OVERLAP_HIGHER' : 'OVERLAP_LOWER';
    }

    private function getLatestDom30(string $date): ?array
    {
        $row = DB::table('order_flow_dom_snapshots_1m')
            ->where('symbol', 'NIFTY')
            ->where('trade_date', $date)
            ->orderByDesc('id')
            ->first();

        if (!$row) {
            $row = DB::table('order_flow_dom_snapshots_1m_history')
                ->where('symbol', 'NIFTY')
                ->where('trade_date', $date)
                ->orderByDesc('id')
                ->first();
        }
        if (!$row) return null;

        return [
            'minute_time' => $row->minute_time,
            'instrument' => $row->instrument,
            'ltp' => (float)$row->ltp,
            'index_ltp' => $row->index_ltp ? (float)$row->index_ltp : null,
            'atp' => $row->atp ? (float)$row->atp : null,
            'spread' => $row->spread ? (float)$row->spread : null,
            'obi_ratio' => $row->obi_ratio !== null ? (float)$row->obi_ratio : null,
            'obi_5' => $row->obi_5 !== null ? (float)$row->obi_5 : null,
            'obi_10' => $row->obi_10 !== null ? (float)$row->obi_10 : null,
            'obi_20' => $row->obi_20 !== null ? (float)$row->obi_20 : null,
            'obi_30' => $row->obi_30 !== null ? (float)$row->obi_30 : null,
            'min_buy_qty' => (int)$row->min_buy_qty,
            'min_sell_qty' => (int)$row->min_sell_qty,
            'min_net_delta' => (int)$row->min_net_delta,
            'cum_net_delta' => (int)$row->cum_net_delta,
            'cvd' => (int)$row->cvd,
            'min_big_buy_qty' => (int)$row->min_big_buy_qty,
            'min_big_sell_qty' => (int)$row->min_big_sell_qty,
            'iceberg_count' => (int)$row->iceberg_count,
            'reload_events_count' => (int)$row->reload_events_count,
            'sweep_events_count' => (int)$row->sweep_events_count,
            'spoof_count' => (int)$row->spoof_count,
            'wall_setup_signal' => $row->wall_setup_signal,
            'wall_setup_price' => $row->wall_setup_price ? (float)$row->wall_setup_price : null,
            'wall_setup_reason' => $row->wall_setup_reason,
            'market_state' => $row->market_state ?? null,
            'regime_label' => $row->regime_label ?? null,
            'ad_phase' => $row->ad_phase ?? null,
            'bull_rev_prob' => isset($row->bull_rev_prob) ? (int)$row->bull_rev_prob : null,
            'bear_rev_prob' => isset($row->bear_rev_prob) ? (int)$row->bear_rev_prob : null,
            'top_bid_walls' => json_decode($row->top_bid_walls_json ?: '[]', true) ?: [],
            'top_ask_walls' => json_decode($row->top_ask_walls_json ?: '[]', true) ?: [],
            'bids_30' => array_slice(json_decode($row->bids_30_json ?: '[]', true) ?: [], 0, 12),
            'asks_30' => array_slice(json_decode($row->asks_30_json ?: '[]', true) ?: [], 0, 12),
            'mtf_confluence' => json_decode($row->mtf_confluence_json ?: 'null', true),
        ];
    }

    private function getLatestOrderFlow5m(string $date): ?array
    {
        $row = DB::table('order_flow_5m_candles')
            ->where('symbol', 'NIFTY')
            ->where('trade_date', $date)
            ->orderByDesc('window_time')
            ->first();

        if (!$row) {
            $row = DB::table('order_flow_5m_candles_history')
                ->where('symbol', 'NIFTY')
                ->where('trade_date', $date)
                ->orderByDesc('window_time')
                ->first();
        }
        if (!$row) return null;

        return [
            'window_time' => $row->window_time,
            'buy_qty' => (int)$row->buy_qty,
            'sell_qty' => (int)$row->sell_qty,
            'net_delta' => (int)$row->net_delta,
            'cvd' => (int)$row->cvd,
            'dominance_ratio' => (float)$row->dominance_ratio,
            'dominant_side' => $row->dominant_side,
            'event_short' => $row->event_short,
            'event_tag' => $row->event_tag,
            'final_dynamics' => $row->final_dynamics,
            'bear_abs_count' => (int)$row->bear_abs_count,
            'bull_abs_count' => (int)$row->bull_abs_count,
            'iceberg_count' => (int)$row->iceberg_count,
            'spoof_count' => (int)$row->spoof_count,
        ];
    }

    private function getLatestIntelligence(string $date): ?array
    {
        $row = DB::table('order_flow_intelligence_snapshots')
            ->where('symbol', 'NIFTY')
            ->where('trade_date', $date)
            ->orderByDesc('id')
            ->first();
        if (!$row) return null;

        return [
            'snapshot_time' => $row->snapshot_time,
            'conviction_score' => (int)$row->conviction_score,
            'regime' => $row->regime,
            'bias' => $row->bias,
            'td_sup' => $row->td_sup ? (float)$row->td_sup : null,
            'td_res' => $row->td_res ? (float)$row->td_res : null,
            'playbook_suggestion' => $row->playbook_suggestion,
            'present_story' => $row->present_story,
        ];
    }

    private function getFuturesFallback(string $date): array
    {
        $exp = DB::table('expired_expiries')
            ->where('underlying_symbol', 'NIFTY')
            ->where('instrument_type', 'FUT')
            ->where('expiry_date', '>=', $date)
            ->orderBy('expiry_date')
            ->value('expiry_date');

        if (!$exp) return ['price' => null, 'vwap' => null];

        $rows = DB::select("
            SELECT high, low, close, volume
            FROM expired_ohlc
            WHERE underlying_symbol='NIFTY' AND expiry=? AND instrument_type='FUT' AND `interval`='5minute'
              AND timestamp >= ? AND timestamp <= ?
            ORDER BY timestamp ASC
        ", [$exp, "$date 09:15:00", "$date 15:29:00"]);

        if (empty($rows)) return ['price' => null, 'vwap' => null];

        $cumPV = 0.0;
        $cumV = 0.0;
        $lastC = null;
        foreach ($rows as $r) {
            $typ = ((float)$r->high + (float)$r->low + (float)$r->close) / 3.0;
            $v = max(1, (int)$r->volume);
            $cumPV += $typ * $v;
            $cumV += $v;
            $lastC = (float)$r->close;
        }
        return [
            'price' => $lastC,
            'vwap' => $cumV > 0 ? round($cumPV / $cumV, 2) : null,
        ];
    }

    private function getExpiryInfo(string $date): array
    {
        $exp = DB::table('nse_expiries')
            ->where('trading_symbol', 'NIFTY')
            ->where('instrument_type', 'OPT')
            ->where('expiry_date', '>=', $date)
            ->orderBy('expiry_date')
            ->value('expiry_date');

        if (!$exp) {
            $exp = DB::table('expired_expiries')
                ->where('underlying_symbol', 'NIFTY')
                ->where('instrument_type', 'OPT')
                ->where('expiry_date', '>=', $date)
                ->orderBy('expiry_date')
                ->value('expiry_date');
        }

        if (!$exp) {
            return ['expiry_date' => null, 'dte' => null, 'is_expiry_day' => false];
        }

        $dte = (int)(new DateTime($date))->diff(new DateTime($exp))->format('%r%a');
        return [
            'expiry_date' => $exp,
            'dte' => max(0, $dte),
            'is_expiry_day' => ($exp === $date),
        ];
    }

    private function buildLevelWatch(
        float $spotLtp,
        array $cpr,
        ?array $weeklyCpr,
        float $pdh,
        float $pdl,
        float $pdc,
        array $vcprs,
        ?array $dom,
        ?array $of5m,
        array $lastCandle,
        float $proximityPts,
        ?float $basis = null
    ): array {
        $levels = [
            ['name' => 'R3', 'group' => 'PIVOT', 'price' => $cpr['r3'], 'priority' => 2],
            ['name' => 'R2', 'group' => 'PIVOT', 'price' => $cpr['r2'], 'priority' => 2],
            ['name' => 'R1', 'group' => 'PIVOT', 'price' => $cpr['r1'], 'priority' => 1],
            ['name' => 'PDH', 'group' => 'PREV_DAY', 'price' => $pdh, 'priority' => 1],
            ['name' => 'PDC', 'group' => 'PREV_DAY', 'price' => $pdc, 'priority' => 2],
            ['name' => 'TC', 'group' => 'CPR', 'price' => $cpr['top'], 'priority' => 1],
            ['name' => 'P', 'group' => 'CPR', 'price' => $cpr['p'], 'priority' => 1],
            ['name' => 'BC', 'group' => 'CPR', 'price' => $cpr['bot'], 'priority' => 1],
            ['name' => 'PDL', 'group' => 'PREV_DAY', 'price' => $pdl, 'priority' => 1],
            ['name' => 'S1', 'group' => 'PIVOT', 'price' => $cpr['s1'], 'priority' => 1],
            ['name' => 'S2', 'group' => 'PIVOT', 'price' => $cpr['s2'], 'priority' => 2],
            ['name' => 'S3', 'group' => 'PIVOT', 'price' => $cpr['s3'], 'priority' => 2],
        ];

        if ($weeklyCpr) {
            $levels[] = ['name' => 'W_TC', 'group' => 'WEEKLY', 'price' => $weeklyCpr['top'], 'priority' => 2];
            $levels[] = ['name' => 'W_P', 'group' => 'WEEKLY', 'price' => $weeklyCpr['p'], 'priority' => 2];
            $levels[] = ['name' => 'W_BC', 'group' => 'WEEKLY', 'price' => $weeklyCpr['bot'], 'priority' => 2];
        }

        foreach ($vcprs as $vc) {
            if ($vc['state'] === 'VIRGIN' && $vc['age'] <= 10) {
                $mid = ($vc['top'] + $vc['bot']) / 2.0;
                $levels[] = [
                    'name' => 'VCPR_' . $vc['date'],
                    'group' => 'VCPR',
                    'price' => $mid,
                    'priority' => $vc['age'] <= 3 ? 0 : 1,
                    'zone_top' => $vc['top'],
                    'zone_bot' => $vc['bot'],
                    'age' => $vc['age'],
                ];
            }
        }

        $out = [];
        foreach ($levels as $lv) {
            $dist = round($lv['price'] - $spotLtp, 2);
            $absDist = abs($dist);
            $inRange = $absDist <= $proximityPts;
            $verdict = 'AWAY';
            $verdictNote = '';
            $confidence = 0;

            if ($inRange) {
                $verdict = 'IN_ZONE';
                $verdictNote = 'Price inside ±' . $proximityPts . ' pts watch zone';
                $confidence = 35;

                $ice = ($dom['iceberg_count'] ?? 0) + ($of5m['iceberg_count'] ?? 0);
                $rel = $dom['reload_events_count'] ?? 0;
                $swp = $dom['sweep_events_count'] ?? 0;
                $spf = ($dom['spoof_count'] ?? 0) + ($of5m['spoof_count'] ?? 0);
                $bullAbs = $of5m['bull_abs_count'] ?? 0;
                $bearAbs = $of5m['bear_abs_count'] ?? 0;
                $bullRev = $dom['bull_rev_prob'] ?? 0;
                $bearRev = $dom['bear_rev_prob'] ?? 0;
                $obi30 = $dom['obi_30'] ?? null;

                if ($spf >= 1) {
                    $verdict = 'SPOOF_WARN';
                    $verdictNote = "Spoof activity detected ($spf) — wait for real execution";
                    $confidence = 25;
                } elseif ($ice >= 1 || $rel >= 2 || $bullAbs >= 1 || $bearAbs >= 1) {
                    $verdict = 'ABSORPTION';
                    $verdictNote = "Passive defense active (Iceberg:$ice Reload:$rel Abs:B$bullAbs/S$bearAbs)";
                    $confidence = 82;
                } elseif ($swp >= 1 && $obi30 !== null && ($obi30 >= 1.35 || $obi30 <= 0.72)) {
                    $verdict = 'BREAKOUT_PRESSURE';
                    $verdictNote = "Aggressive sweep ($swp) with OBI-30=" . number_format($obi30, 2);
                    $confidence = 78;
                } elseif ($bullRev >= 60 || $bearRev >= 60 || max($lastCandle['upper_wick_pct'], $lastCandle['lower_wick_pct']) >= 35) {
                    $verdict = 'REJECTION';
                    $verdictNote = "Rejection wick {$lastCandle['upper_wick_pct']}%/{$lastCandle['lower_wick_pct']}% | RevProb B:$bullRev/S:$bearRev";
                    $confidence = 74;
                }
            }

            $out[] = array_merge($lv, [
                'price' => round($lv['price'], 2),
                'fut_equiv' => $basis !== null ? round($lv['price'] + $basis, 2) : null,
                'distance_pts' => $dist,
                'abs_dist' => round($absDist, 2),
                'in_range' => $inRange,
                'verdict' => $verdict,
                'verdict_note' => $verdictNote,
                'confidence' => $confidence,
            ]);
        }

        usort($out, fn($a, $b) => $a['abs_dist'] <=> $b['abs_dist']);
        return $out;
    }

    private function evaluateStrategies(array $ctx): array
    {
        $spot = $ctx['spotLtp'];
        $cpr = $ctx['todayCpr'];
        $wCpr = $ctx['weeklyCpr'];
        $rel = $ctx['valueRel'];
        $wb = $ctx['widthBucket'];
        $lc = $ctx['lastCandle'];
        $pb = $ctx['prevBar'];
        $oi = $ctx['oiData'];
        $atm = $ctx['atmStrike'];

        $wBull = $wCpr ? $cpr['p'] > $wCpr['p'] : false;
        $wBear = $wCpr ? $cpr['p'] < $wCpr['p'] : false;
        $valBull = in_array($rel, ['HIGHER', 'OVERLAP_HIGHER'], true);
        $valBear = in_array($rel, ['LOWER', 'OVERLAP_LOWER'], true);
        $isVeryNarrow = $wb === 'VERY_NARROW';
        $isWide = in_array($wb, ['WIDE', 'VERY_WIDE'], true);
        $isOutside = $rel === 'OUTSIDE';

        $strongOiBull = $oi['strong_bull'] ?? false;
        $strongOiBear = $oi['strong_bear'] ?? false;
        $vwapBull = $ctx['vwapSide'] === 'ABOVE';
        $vwapBear = $ctx['vwapSide'] === 'BELOW';

        $pdhBreak = $spot > $ctx['pdh'] && $pb['c'] <= $ctx['pdh'];
        $pdlBreak = $spot < $ctx['pdl'] && $pb['c'] >= $ctx['pdl'];
        $or15Up = $spot > $ctx['or15High'] && $pb['c'] <= $ctx['or15High'];
        $or15Dn = $spot < $ctx['or15Low'] && $pb['c'] >= $ctx['or15Low'];

        $retestBull = ($lc['low'] <= $cpr['top'] + 10) && ($spot > $cpr['top']) && ($spot > $ctx['ema20']) && $lc['bull'] && $lc['lower_wick_pct'] >= 25 && $ctx['openPrice'] > $cpr['top'];
        $retestBear = ($lc['high'] >= $cpr['bot'] - 10) && ($spot < $cpr['bot']) && ($spot < $ctx['ema20']) && $lc['bear'] && $lc['upper_wick_pct'] >= 25 && $ctx['openPrice'] < $cpr['bot'];

        $makeRec = function (string $dir, string $mode) use ($atm) {
            if ($dir === 'NEUTRAL') return null;
            $optType = $mode === 'SELL_OPP_ATM' ? ($dir === 'CE' ? 'PE' : 'CE') : $dir;
            return [
                'action' => $mode === 'SELL_OPP_ATM' ? 'SELL' : 'BUY',
                'strike' => $atm,
                'option_type' => $optType,
                'label' => ($mode === 'SELL_OPP_ATM' ? 'SELL ' : 'BUY ') . $atm . ' ' . $optType,
                'target' => '₹20',
                'sl' => '₹30',
            ];
        };

        // 1. PDH/PDL Break + Real FUT VWAP + Strong 5m OI (Our #1 Profit Maker)
        $s1Bull = $spot > $ctx['pdh'] && $vwapBull && $strongOiBull;
        $s1Bear = $spot < $ctx['pdl'] && $vwapBear && $strongOiBear;
        $s1Dir = $s1Bull ? 'CE' : ($s1Bear ? 'PE' : 'NEUTRAL');
        $s1Status = ($s1Bull && $pdhBreak) || ($s1Bear && $pdlBreak) ? 'PASS' : (($s1Bull || $s1Bear || $strongOiBull || $strongOiBear) ? 'WATCH' : 'WAIT');

        // 2. Spot CPR Retest + 20 EMA + Value Shift Align
        $s2Bull = $valBull && $retestBull;
        $s2Bear = $valBear && $retestBear;
        $s2Dir = $s2Bull ? 'CE' : ($s2Bear ? 'PE' : ($valBull ? 'CE' : ($valBear ? 'PE' : 'NEUTRAL')));
        $s2Status = ($s2Bull || $s2Bear) ? 'PASS' : (($valBull || $valBear) ? 'WATCH' : 'WAIT');

        // 3. Very Narrow (<=20%) CPR + OR15 Breakout
        $s3Bull = $isVeryNarrow && $spot > $ctx['or15High'] && $spot > $cpr['top'];
        $s3Bear = $isVeryNarrow && $spot < $ctx['or15Low'] && $spot < $cpr['bot'];
        $s3Dir = $s3Bull ? 'CE' : ($s3Bear ? 'PE' : 'NEUTRAL');
        $s3Status = ($isVeryNarrow && ($or15Up || $or15Dn)) ? 'PASS' : ($isVeryNarrow ? 'WATCH' : 'WAIT');

        // 4. Fresh VCPR (<=3d / <=10d) Strict Wick >= 35%
        $freshVcprHit = null;
        $freshVcprCount = 0;
        foreach ($ctx['vcprs'] as $vc) {
            if ($vc['state'] === 'VIRGIN' && $vc['age'] <= 10) $freshVcprCount++;
            if ($vc['touched_today'] && $vc['age'] <= 10 && ($vc['touch_wick_pct'] ?? 0) >= 35) {
                $freshVcprHit = $vc;
            }
        }
        $s4Status = $freshVcprHit ? 'PASS' : ($freshVcprCount > 0 ? 'WATCH' : 'WAIT');
        $s4Dir = $freshVcprHit ? ($freshVcprHit['touch_dir'] ?? 'NEUTRAL') : 'NEUTRAL';

        // 5. Outside Value Day Fade R1 / S1
        $s5Hit = $isOutside && (($lc['high'] >= $cpr['r1'] && $lc['close'] < $cpr['r1']) || ($lc['low'] <= $cpr['s1'] && $lc['close'] > $cpr['s1']));
        $s5Dir = ($lc['high'] >= $cpr['r1'] && $lc['close'] < $cpr['r1']) ? 'PE' : (($lc['low'] <= $cpr['s1'] && $lc['close'] > $cpr['s1']) ? 'CE' : 'NEUTRAL');
        $s5Status = $s5Hit ? 'PASS' : ($isOutside ? 'WATCH' : 'WAIT');

        // 6. Very Wide CPR Fade R1/S1 (AM <= 11:30)
        $isAm = $lc['time'] <= '11:30';
        $s6Hit = $isWide && $isAm && (
            ($lc['high'] >= $cpr['r1'] && $lc['close'] < $cpr['r1'] && $lc['upper_wick_pct'] >= 30 && $lc['bear'])
            || ($lc['low'] <= $cpr['s1'] && $lc['close'] > $cpr['s1'] && $lc['lower_wick_pct'] >= 30 && $lc['bull'])
        );
        $s6Dir = ($lc['high'] >= $cpr['r1']) ? 'PE' : (($lc['low'] <= $cpr['s1']) ? 'CE' : 'NEUTRAL');
        $s6Status = $s6Hit ? 'PASS' : (($isWide && $isAm) ? 'WATCH' : 'WAIT');

        return [
            [
                'code' => 'FUT_PDH_PDL_VWAP_STRONG_OI',
                'tier' => 'TIER_A',
                'name' => 'PDH/PDL Break + FUT VWAP + Strong 5m OI',
                'best_mode' => 'SELL_OPP_ATM',
                'status' => $s1Status,
                'direction' => $s1Dir,
                'recommendation' => $makeRec($s1Dir, 'SELL_OPP_ATM'),
                'stats' => ['n' => 85, 'dec_wr' => 69.7, 'oos_wr' => 72.1, 'net_pts' => 397.0, 'rule' => 'T20/SL30 Sell Opp ATM'],
                'checks' => [
                    ['label' => 'Above PDH / Below PDL', 'ok' => ($spot > $ctx['pdh'] || $spot < $ctx['pdl'])],
                    ['label' => 'Real FUT VWAP Aligned', 'ok' => ($s1Bull || $s1Bear || $vwapBull || $vwapBear)],
                    ['label' => 'Strong 5m OI (PCRd≥1.25/≤0.80)', 'ok' => ($strongOiBull || $strongOiBear)],
                ],
            ],
            [
                'code' => 'SPOT_CPR_RETEST_EMA20_VAL',
                'tier' => 'TIER_A',
                'name' => 'Spot CPR Retest + 20 EMA + Value Shift',
                'best_mode' => 'SELL_OPP_ATM',
                'status' => $s2Status,
                'direction' => $s2Dir,
                'recommendation' => $makeRec($s2Dir, 'SELL_OPP_ATM'),
                'stats' => ['n' => 53, 'dec_wr' => 72.3, 'oos_wr' => 70.8, 'net_pts' => 275.0, 'rule' => 'T20/SL30 Sell Opp ATM (74.3% AM)'],
                'checks' => [
                    ['label' => 'Higher/Lower Value vs Yday', 'ok' => ($valBull || $valBear)],
                    ['label' => 'Retest TC/BC + Wick ≥25%', 'ok' => ($retestBull || $retestBear)],
                    ['label' => 'Aligned w/ 5m 20 EMA', 'ok' => ($valBull ? $spot > $ctx['ema20'] : ($valBear ? $spot < $ctx['ema20'] : false))],
                ],
            ],
            [
                'code' => 'FUT_VERY_NARROW_OR15',
                'tier' => 'TIER_A',
                'name' => 'Very Narrow CPR (≤20%) + OR15 Break',
                'best_mode' => 'SELL_OPP_ATM',
                'status' => $s3Status,
                'direction' => $s3Dir,
                'recommendation' => $makeRec($s3Dir, 'SELL_OPP_ATM'),
                'stats' => ['n' => 80, 'dec_wr' => 64.0, 'oos_wr' => 71.1, 'net_pts' => 184.2, 'rule' => 'T20/SL30 (Buy +172.9 / Sell +184.2)'],
                'checks' => [
                    ['label' => '20d Width ≤20% (Very Narrow)', 'ok' => $isVeryNarrow],
                    ['label' => 'OR15 High/Low Broken', 'ok' => ($spot > $ctx['or15High'] || $spot < $ctx['or15Low'])],
                    ['label' => 'Outside CPR Body', 'ok' => ($spot > $cpr['top'] || $spot < $cpr['bot'])],
                ],
            ],
            [
                'code' => 'VCPR_FRESH_STRICT_WICK35',
                'tier' => 'TIER_S',
                'name' => 'Fresh Virgin CPR (≤10d) + Strict Wick ≥35%',
                'best_mode' => 'BUY_ATM',
                'status' => $s4Status,
                'direction' => $s4Dir,
                'recommendation' => $makeRec($s4Dir, 'BUY_ATM'),
                'stats' => ['n' => 11, 'dec_wr' => 85.7, 'oos_wr' => 100.0, 'net_pts' => 82.3, 'rule' => '≤3d = 100% (5W/0SL, +104.4 pts)'],
                'checks' => [
                    ['label' => "Active Fresh VCPRs: $freshVcprCount", 'ok' => $freshVcprCount > 0],
                    ['label' => 'First Touch Only (Un-tested)', 'ok' => (bool)$freshVcprHit],
                    ['label' => 'Rejection Wick ≥35%', 'ok' => $freshVcprHit ? (($freshVcprHit['touch_wick_pct'] ?? 0) >= 35) : false],
                ],
            ],
            [
                'code' => 'OUTSIDE_DAY_FADE_R1S1',
                'tier' => 'TIER_S',
                'name' => 'Outside Value Day Fade R1 / S1',
                'best_mode' => 'BUY_ATM',
                'status' => $s5Status,
                'direction' => $s5Dir,
                'recommendation' => $makeRec($s5Dir, 'BUY_ATM'),
                'stats' => ['n' => 6, 'dec_wr' => 100.0, 'oos_wr' => 100.0, 'net_pts' => 80.2, 'rule' => 'Rare A+ Sniper (5W/0SL)'],
                'checks' => [
                    ['label' => 'Today CPR Engulfs Yday (OUTSIDE)', 'ok' => $isOutside],
                    ['label' => 'Rejection at R1 or S1', 'ok' => $s5Hit],
                ],
            ],
            [
                'code' => 'WIDE_CPR_FADE_R1S1_AM',
                'tier' => 'TIER_B',
                'name' => 'Wide CPR Fade R1 / S1 (Morning ≤11:30)',
                'best_mode' => 'BUY_ATM',
                'status' => $s6Status,
                'direction' => $s6Dir,
                'recommendation' => $makeRec($s6Dir, 'BUY_ATM'),
                'stats' => ['n' => 21, 'dec_wr' => 76.2, 'oos_wr' => 72.7, 'net_pts' => 30.7, 'rule' => 'Morning AM Mean-Reversion'],
                'checks' => [
                    ['label' => 'Wide / Very Wide CPR', 'ok' => $isWide],
                    ['label' => 'Morning Window ≤11:30', 'ok' => $isAm],
                    ['label' => 'Wick ≥30% Rejection at R1/S1', 'ok' => $s6Hit],
                ],
            ],
        ];
    }

    public function getVerifiedBacktestSummary(): array
    {
        return [
            ['name' => 'PDH/PDL Break + Real FUT VWAP + Strong 5m OI', 'mode' => 'SELL OPP ATM (T20/SL30)', 'n' => 85, 'win' => 53, 'sl' => 23, 'dec_wr' => 69.7, 'oos_wr' => 72.1, 'net_pts' => 397.0, 'verdict' => 'KEEP_CORE'],
            ['name' => 'Spot CPR Retest + 20 EMA + Value Shift', 'mode' => 'SELL OPP ATM (T20/SL30)', 'n' => 53, 'win' => 34, 'sl' => 13, 'dec_wr' => 72.3, 'oos_wr' => 70.8, 'net_pts' => 275.0, 'verdict' => 'KEEP_CORE'],
            ['name' => 'FUT CPR Retest + 20 EMA', 'mode' => 'BUY ATM (T30/SL30)', 'n' => 87, 'win' => 42, 'sl' => 28, 'dec_wr' => 60.0, 'oos_wr' => 58.8, 'net_pts' => 243.8, 'verdict' => 'KEEP_CORE'],
            ['name' => 'Very Narrow (≤20%) + OR15 Break', 'mode' => 'SELL OPP ATM (T20/SL30)', 'n' => 80, 'win' => 48, 'sl' => 27, 'dec_wr' => 64.0, 'oos_wr' => 71.1, 'net_pts' => 184.2, 'verdict' => 'KEEP_CORE'],
            ['name' => 'Spot CPR Retest + 20 EMA + Value Shift', 'mode' => 'BUY ATM (T20/SL30)', 'n' => 52, 'win' => 32, 'sl' => 14, 'dec_wr' => 69.6, 'oos_wr' => 70.8, 'net_pts' => 180.6, 'verdict' => 'KEEP_CORE'],
            ['name' => 'Very Narrow (≤20%) + OR15 Break', 'mode' => 'BUY ATM (T20/SL30)', 'n' => 80, 'win' => 51, 'sl' => 27, 'dec_wr' => 65.4, 'oos_wr' => 62.5, 'net_pts' => 172.9, 'verdict' => 'KEEP_CORE'],
            ['name' => 'Fresh VCPR (≤3d) + Strict Wick ≥35%', 'mode' => 'BUY ATM (T20/SL30)', 'n' => 8, 'win' => 5, 'sl' => 0, 'dec_wr' => 100.0, 'oos_wr' => 100.0, 'net_pts' => 104.4, 'verdict' => 'TIER_S_RARE'],
            ['name' => 'Fresh VCPR (≤10d) + Strict Wick ≥35%', 'mode' => 'BUY ATM (T20/SL30)', 'n' => 11, 'win' => 6, 'sl' => 1, 'dec_wr' => 85.7, 'oos_wr' => 100.0, 'net_pts' => 82.3, 'verdict' => 'TIER_S_RARE'],
            ['name' => 'Outside Value Day Fade R1/S1', 'mode' => 'BUY ATM (T20/SL30)', 'n' => 6, 'win' => 5, 'sl' => 0, 'dec_wr' => 100.0, 'oos_wr' => 100.0, 'net_pts' => 80.2, 'verdict' => 'TIER_S_RARE'],
            ['name' => 'Setup 6: Failed CPR Breakout (Trap, No DOM)', 'mode' => 'BUY ATM (T20/SL30)', 'n' => 225, 'win' => 102, 'sl' => 104, 'dec_wr' => 49.5, 'oos_wr' => 53.8, 'net_pts' => -1342.0, 'verdict' => 'REJECTED'],
            ['name' => 'Naive PDH/PDL Breakout (No VWAP/OI)', 'mode' => 'BUY ATM (T20/SL30)', 'n' => 197, 'win' => 103, 'sl' => 88, 'dec_wr' => 53.9, 'oos_wr' => 52.8, 'net_pts' => -651.9, 'verdict' => 'REJECTED'],
            ['name' => 'Already-Tested VCPR (TESTED State)', 'mode' => 'BUY ATM (T20/SL30)', 'n' => 128, 'win' => 60, 'sl' => 50, 'dec_wr' => 54.5, 'oos_wr' => 58.9, 'net_pts' => -489.1, 'verdict' => 'REJECTED'],
        ];
    }

    /**
     * Load 1-minute NIFTY spot candles for a trading date from ohlc_quotes (or history fallback).
     */
    private function load1mBarsForDate(string $date): array
    {
        $source = 'none';
        $bars1m = [];

        foreach (['ohlc_quotes', 'ohlc_quotes_history'] as $tbl) {
            try {
                $rows = DB::table($tbl)
                    ->selectRaw("TIME(ts_at) as t, open, high, low, close, volume")
                    ->where('instrument_key', 'NSE_INDEX|Nifty 50')
                    ->where('instrument_type', 'INDEX')
                    ->where('ts_at', '>=', "{$date} 09:15:00")
                    ->where('ts_at', '<=', "{$date} 15:30:00")
                    ->orderBy('ts_at', 'asc')
                    ->get();

                if ($rows->isNotEmpty()) {
                    $source = $tbl;
                    $seen = [];
                    foreach ($rows as $r) {
                        $t = substr((string) $r->t, 0, 5);
                        if (isset($seen[$t])) {
                            continue;
                        }
                        $seen[$t] = true;
                        $bars1m[] = [
                            't' => $t,
                            'o' => (float) $r->open,
                            'h' => (float) $r->high,
                            'l' => (float) $r->low,
                            'c' => (float) $r->close,
                            'v' => (int) ($r->volume ?? 0),
                        ];
                    }
                    break;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return ['source' => $source, 'bars' => $bars1m];
    }

    /**
     * Load 1-minute NIFTY spot candles and 1-minute DOM-30 snapshots to build:
     *   - events_1m: exact 1m touch / wick rejection / absorption / reversal events at CPR/Pivot/PDH/PDL/PDC/VCPR levels
     *   - recap_5m : completed 5-minute summary buckets with levels touched, DOM-30 flow, and reversal verdict
     */
    public function buildTimeline1mAndRecap5m(string $date, array $levels, float $proximityPts = 15.0, ?array $preloaded1m = null): array
    {
        $loaded = $preloaded1m ?? $this->load1mBarsForDate($date);
        $source = $loaded['source'];
        $bars1m = $loaded['bars'];

        // Load 1-minute DOM-30 snapshots keyed by HH:MM
        $domByMin = [];
        foreach (['order_flow_dom_snapshots_1m_history', 'order_flow_dom_snapshots_1m'] as $tbl) {
            try {
                $dRows = DB::table($tbl)
                    ->where('symbol', 'NIFTY')
                    ->where('trade_date', $date)
                    ->orderBy('minute_time', 'asc')
                    ->get();

                foreach ($dRows as $r) {
                    $hm = substr((string) $r->minute_time, 0, 5);
                    if (strlen($hm) < 5) {
                        continue;
                    }
                    $domByMin[$hm] = [
                        'obi_30' => $r->obi_30 !== null ? (float) $r->obi_30 : null,
                        'obi_5' => $r->obi_5 !== null ? (float) $r->obi_5 : null,
                        'min_net_delta' => (int) ($r->min_net_delta ?? 0),
                        'cvd' => (int) ($r->cvd ?? 0),
                        'iceberg_count' => (int) ($r->iceberg_count ?? 0),
                        'reload_events_count' => (int) ($r->reload_events_count ?? 0),
                        'sweep_events_count' => (int) ($r->sweep_events_count ?? 0),
                        'spoof_count' => (int) ($r->spoof_count ?? 0),
                        'bull_rev_prob' => isset($r->bull_rev_prob) ? (int) $r->bull_rev_prob : null,
                        'bear_rev_prob' => isset($r->bear_rev_prob) ? (int) $r->bear_rev_prob : null,
                        'wall_setup_signal' => $r->wall_setup_signal ?? null,
                        'market_state' => $r->market_state ?? null,
                    ];
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        $touchPad = 2.5;
        $events1m = [];
        $buckets5m = [];
        $total1m = count($bars1m);
        $lastEventByLevelBucket = [];

        for ($i = 0; $i < $total1m; $i++) {
            $b = $bars1m[$i];
            $t = $b['t'];
            $hh = (int) substr($t, 0, 2);
            $mm = (int) substr($t, 3, 2);
            $b5 = sprintf('%02d:%02d', $hh, intdiv($mm, 5) * 5);

            $rng = max(0.01, $b['h'] - $b['l']);
            $uwPct = round((($b['h'] - max($b['o'], $b['c'])) / $rng) * 100, 1);
            $lwPct = round(((min($b['o'], $b['c']) - $b['l']) / $rng) * 100, 1);
            $dom = $domByMin[$t] ?? null;

            if (!isset($buckets5m[$b5])) {
                $buckets5m[$b5] = [
                    'bar_time' => $b5,
                    'open' => $b['o'],
                    'high' => $b['h'],
                    'low' => $b['l'],
                    'close' => $b['c'],
                    'mins' => 0,
                    'levels_touched' => [],
                    'events' => [],
                    'net_delta_sum' => 0,
                    'cvd_last' => null,
                    'obi30_sum' => 0.0,
                    'obi30_cnt' => 0,
                    'icebergs' => 0,
                    'reloads' => 0,
                    'sweeps' => 0,
                    'spoofs' => 0,
                    'max_bull_rev' => 0,
                    'max_bear_rev' => 0,
                ];
            }
            $bk = &$buckets5m[$b5];
            $bk['high'] = max($bk['high'], $b['h']);
            $bk['low'] = min($bk['low'], $b['l']);
            $bk['close'] = $b['c'];
            $bk['mins']++;
            if ($dom) {
                $bk['net_delta_sum'] += $dom['min_net_delta'];
                $bk['cvd_last'] = $dom['cvd'];
                if ($dom['obi_30'] !== null) {
                    $bk['obi30_sum'] += $dom['obi_30'];
                    $bk['obi30_cnt']++;
                }
                $bk['icebergs'] += $dom['iceberg_count'];
                $bk['reloads'] += $dom['reload_events_count'];
                $bk['sweeps'] += $dom['sweep_events_count'];
                $bk['spoofs'] += $dom['spoof_count'];
                $bk['max_bull_rev'] = max($bk['max_bull_rev'], (int) ($dom['bull_rev_prob'] ?? 0));
                $bk['max_bear_rev'] = max($bk['max_bear_rev'], (int) ($dom['bear_rev_prob'] ?? 0));
            }
            unset($bk);

            // Check each level against this 1m candle
            foreach ($levels as $lv) {
                $lvPrice = (float) ($lv['price'] ?? 0);
                if ($lvPrice <= 0) {
                    continue;
                }
                $lvName = (string) ($lv['name'] ?? '');
                $lvGroup = (string) ($lv['group'] ?? '');
                $zoneLow = isset($lv['zone_bot']) ? (float) $lv['zone_bot'] - $touchPad : $lvPrice - $touchPad;
                $zoneHigh = isset($lv['zone_top']) ? (float) $lv['zone_top'] + $touchPad : $lvPrice + $touchPad;

                $touched = ($b['l'] <= $zoneHigh && $b['h'] >= $zoneLow);
                if (!$touched) {
                    continue;
                }

                // Track level touch inside 5m recap bucket
                if (!in_array($lvName, $buckets5m[$b5]['levels_touched'], true)) {
                    $buckets5m[$b5]['levels_touched'][] = $lvName;
                }

                // Determine reaction direction from next 1-5 min candle close (if available)
                $fwdMove = 0.0;
                $revDir = 'NEUTRAL';
                if ($b['c'] >= $lvPrice && $lwPct >= 30) {
                    $revDir = 'BULL';
                } elseif ($b['c'] <= $lvPrice && $uwPct >= 30) {
                    $revDir = 'BEAR';
                }
                $lookEnd = min($total1m - 1, $i + 5);
                if ($lookEnd > $i) {
                    $maxUp = 0.0;
                    $maxDn = 0.0;
                    for ($k = $i + 1; $k <= $lookEnd; $k++) {
                        $maxUp = max($maxUp, $bars1m[$k]['h'] - $lvPrice);
                        $maxDn = max($maxDn, $lvPrice - $bars1m[$k]['l']);
                    }
                    if ($maxUp >= 10.0 && $maxUp >= $maxDn * 1.4 && $bars1m[$lookEnd]['c'] > $lvPrice + 5) {
                        $fwdMove = round($maxUp, 2);
                        $revDir = 'BULL';
                    } elseif ($maxDn >= 10.0 && $maxDn >= $maxUp * 1.4 && $bars1m[$lookEnd]['c'] < $lvPrice - 5) {
                        $fwdMove = round(-$maxDn, 2);
                        $revDir = 'BEAR';
                    }
                }

                // Classify event type with DOM-30 confirmation
                $ice = $dom['iceberg_count'] ?? 0;
                $rel = $dom['reload_events_count'] ?? 0;
                $swp = $dom['sweep_events_count'] ?? 0;
                $spf = $dom['spoof_count'] ?? 0;
                $obi30 = $dom['obi_30'] ?? null;
                $bullRev = $dom['bull_rev_prob'] ?? 0;
                $bearRev = $dom['bear_rev_prob'] ?? 0;

                $eventType = 'TOUCH_TEST';
                $severity = 'INFO';
                $confidence = 40;
                $noteParts = [];

                if ($spf >= 1) {
                    $eventType = 'SPOOF_WARN';
                    $severity = 'WARN';
                    $confidence = 30;
                    $noteParts[] = "Spoof={$spf}";
                } elseif ($ice >= 1 || $rel >= 2) {
                    $eventType = 'ABSORPTION';
                    $severity = 'TIER_A';
                    $confidence = 82;
                    $noteParts[] = "Ice={$ice} Rel={$rel}";
                } elseif ($swp >= 1 && $obi30 !== null && ($obi30 >= 1.35 || $obi30 <= 0.72)) {
                    $eventType = 'BREAKOUT_PRESSURE';
                    $severity = 'TIER_A';
                    $confidence = 78;
                    $noteParts[] = "Sweep={$swp} OBI30=" . number_format($obi30, 2);
                } elseif (abs($fwdMove) >= 10.0) {
                    $eventType = 'REVERSAL_CONFIRMED';
                    $severity = 'TIER_A';
                    $confidence = 80;
                    $noteParts[] = ($fwdMove > 0 ? "Bounce +{$fwdMove}" : "Drop {$fwdMove}") . " pts (5m)";
                } elseif ($uwPct >= 35 || $lwPct >= 35 || $bullRev >= 60 || $bearRev >= 60) {
                    $eventType = 'REJECTION';
                    $severity = 'WATCH';
                    $confidence = 70;
                    $noteParts[] = "Wick U{$uwPct}%/L{$lwPct}%";
                } else {
                    $noteParts[] = "Range {$b['l']}-{$b['h']}";
                }

                if ($dom) {
                    $noteParts[] = "Δ=" . $dom['min_net_delta'];
                    if ($obi30 !== null) {
                        $noteParts[] = "OBI=" . number_format($obi30, 2);
                    }
                    if ($bullRev >= 55 || $bearRev >= 55) {
                        $noteParts[] = "Rev B{$bullRev}/S{$bearRev}%";
                    }
                }

                // Keep at most 1 event per (level, 5m bucket) unless higher priority
                $dedupKey = "{$b5}|{$lvName}";
                $rankMap = [
                    'TOUCH_TEST' => 1,
                    'REJECTION' => 2,
                    'SPOOF_WARN' => 3,
                    'BREAKOUT_PRESSURE' => 4,
                    'ABSORPTION' => 5,
                    'REVERSAL_CONFIRMED' => 6,
                ];
                $curRank = $rankMap[$eventType] ?? 1;
                if (isset($lastEventByLevelBucket[$dedupKey]) && $lastEventByLevelBucket[$dedupKey]['rank'] >= $curRank) {
                    continue;
                }

                $ev = [
                    'minute_time' => $t,
                    'bucket_5m' => $b5,
                    'level_name' => $lvName,
                    'level_group' => $lvGroup,
                    'level_price' => round($lvPrice, 2),
                    'spot_open' => round($b['o'], 2),
                    'spot_high' => round($b['h'], 2),
                    'spot_low' => round($b['l'], 2),
                    'spot_close' => round($b['c'], 2),
                    'distance_pts' => round($b['c'] - $lvPrice, 2),
                    'upper_wick_pct' => $uwPct,
                    'lower_wick_pct' => $lwPct,
                    'event_type' => $eventType,
                    'severity' => $severity,
                    'direction' => $revDir,
                    'fwd_5m_move' => $fwdMove,
                    'confidence' => $confidence,
                    'obi_30' => $obi30,
                    'obi_5' => $dom['obi_5'] ?? null,
                    'net_delta' => $dom['min_net_delta'] ?? null,
                    'cvd' => $dom['cvd'] ?? null,
                    'iceberg_count' => $ice,
                    'reload_count' => $rel,
                    'sweep_count' => $swp,
                    'spoof_count' => $spf,
                    'bull_rev_prob' => $dom['bull_rev_prob'] ?? null,
                    'bear_rev_prob' => $dom['bear_rev_prob'] ?? null,
                    'wall_setup_signal' => $dom['wall_setup_signal'] ?? null,
                    'market_state' => $dom['market_state'] ?? null,
                    'note' => implode(' · ', $noteParts),
                ];

                $lastEventByLevelBucket[$dedupKey] = ['rank' => $curRank, 'idx' => count($events1m), 'ev' => $ev];
                $events1m[] = $ev;
                if (!in_array("{$lvName}:{$eventType}", $buckets5m[$b5]['events'], true)) {
                    $buckets5m[$b5]['events'][] = "{$lvName}:{$eventType}";
                }
            }
        }

        // Dedupe events1m down to best per (5m bucket, level) and sort newest first
        $finalEvents = array_values(array_map(fn ($x) => $x['ev'], $lastEventByLevelBucket));
        usort($finalEvents, fn ($a, $b) => strcmp($b['minute_time'], $a['minute_time']));

        // Finalize 5m recap rows (newest first)
        $recap5m = [];
        foreach ($buckets5m as $bk) {
            $move = round($bk['close'] - $bk['open'], 2);
            $dir = $move > 2 ? 'BULL' : ($move < -2 ? 'BEAR' : 'DOJI');
            $recap5m[] = [
                'bar_time' => $bk['bar_time'],
                'open' => round($bk['open'], 2),
                'high' => round($bk['high'], 2),
                'low' => round($bk['low'], 2),
                'close' => round($bk['close'], 2),
                'move_pts' => $move,
                'range_pts' => round($bk['high'] - $bk['low'], 2),
                'direction' => $dir,
                'mins_count' => $bk['mins'],
                'levels_touched' => $bk['levels_touched'],
                'events' => $bk['events'],
                'net_delta' => $bk['net_delta_sum'],
                'cvd' => $bk['cvd_last'],
                'obi_30_avg' => $bk['obi30_cnt'] > 0 ? round($bk['obi30_sum'] / $bk['obi30_cnt'], 2) : null,
                'icebergs' => $bk['icebergs'],
                'reloads' => $bk['reloads'],
                'sweeps' => $bk['sweeps'],
                'spoofs' => $bk['spoofs'],
                'max_bull_rev' => $bk['max_bull_rev'],
                'max_bear_rev' => $bk['max_bear_rev'],
            ];
        }
        usort($recap5m, fn ($a, $b) => strcmp($b['bar_time'], $a['bar_time']));

        return [
            'source' => $source,
            'bars_1m_count' => $total1m,
            'events_1m' => $finalEvents,
            'recap_5m' => $recap5m,
        ];
    }
}
