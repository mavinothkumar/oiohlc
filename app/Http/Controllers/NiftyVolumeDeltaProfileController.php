<?php

namespace App\Http\Controllers;

use App\Models\OrderFlowTradedVolume;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class NiftyVolumeDeltaProfileController extends Controller
{
    public function index(Request $request): View
    {
        $nowKolkata = Carbon::now('Asia/Kolkata');
        $todayStr = $nowKolkata->toDateString();
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }

        $availableDates = [];

        if (Schema::hasTable('order_flow_traded_volumes')) {
            $tickDates = DB::table('order_flow_traded_volumes')
                ->where('symbol', $symbol)
                ->select('trade_date')
                ->distinct()
                ->orderByDesc('trade_date')
                ->limit(30)
                ->pluck('trade_date')
                ->map(fn ($d) => substr((string) $d, 0, 10))
                ->toArray();
            $availableDates = array_merge($availableDates, $tickDates);
        }

        if (Schema::hasTable('nse_working_days')) {
            $workingDates = DB::table('nse_working_days')
                ->where('working_date', '<=', $todayStr)
                ->orderByDesc('working_date')
                ->limit(20)
                ->pluck('working_date')
                ->map(fn ($d) => substr((string) $d, 0, 10))
                ->toArray();
            $availableDates = array_merge($availableDates, $workingDates);
        }

        $availableDates = array_values(array_unique(array_filter($availableDates)));
        rsort($availableDates);

        if (empty($availableDates)) {
            $availableDates = [$todayStr];
        }

        // Default to latest date that actually has tick data if available
        $defaultDate = $availableDates[0];
        if (Schema::hasTable('order_flow_traded_volumes')) {
            $latestTickDate = DB::table('order_flow_traded_volumes')
                ->where('symbol', $symbol)
                ->orderByDesc('trade_date')
                ->value('trade_date');
            if ($latestTickDate) {
                $defaultDate = substr((string) $latestTickDate, 0, 10);
            }
        }

        $selectedDate = (string) $request->input('date', $defaultDate);
        if (!in_array($selectedDate, $availableDates, true) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            array_unshift($availableDates, $selectedDate);
            $availableDates = array_values(array_unique($availableDates));
            rsort($availableDates);
        }

        $defaultStep = $symbol === 'BANKNIFTY' ? 10 : 5;

        return view('nifty-unified.volume-delta-profile', [
            'availableDates' => $availableDates,
            'selectedDate'   => $selectedDate,
            'selectedSymbol' => $symbol,
            'defaultStep'    => $defaultStep,
        ]);
    }

    public function getData(Request $request): JsonResponse
    {
        $todayStr = Carbon::now('Asia/Kolkata')->toDateString();
        $date = (string) $request->input('date', $todayStr);
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }

        $tfRaw = strtolower((string) $request->input('tf', '5m'));
        $tfMin = (int) preg_replace('/[^0-9]/', '', $tfRaw);
        if (!in_array($tfMin, [1, 3, 5, 15], true)) {
            $tfMin = 5;
        }

        $defaultStep = $symbol === 'BANKNIFTY' ? 10.0 : 5.0;
        $step = (float) $request->input('step', $defaultStep);
        if ($step <= 0 || $step > 100) {
            $step = $defaultStep;
        }

        $windowRaw = strtolower((string) $request->input('window', 'all'));
        $windowMins = $windowRaw === 'all' ? 0 : max(5, min(390, (int) $windowRaw));

        $asOfRaw = trim((string) $request->input('as_of', ''));
        $asOfMins = null;
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $asOfRaw, $m)) {
            $asOfMins = ((int) $m[1] * 60) + (int) $m[2];
        }

        $maxQty = (int) $request->input('max_qty', 50000);
        if ($maxQty < 100) {
            $maxQty = 50000;
        }

        if (!Schema::hasTable('order_flow_traded_volumes')) {
            return response()->json([
                'ok'      => false,
                'message' => 'order_flow_traded_volumes table is not available.',
                'date'    => $date,
                'symbol'  => $symbol,
            ]);
        }

        // Cache primary instrument + raw day ticks to avoid re-scanning MySQL on every candle scrub
        $isToday = ($date === $todayStr);
        $rawCacheKey = "vd_raw_ticks_v1_{$symbol}_{$date}_{$maxQty}";
        $rawCacheTtl = $isToday ? 15 : 3600;
        $rawPayload = Cache::remember($rawCacheKey, $rawCacheTtl, function () use ($date, $symbol, $maxQty) {
            $primaryInstrument = DB::table('order_flow_traded_volumes')
                ->where('trade_date', $date)
                ->where('symbol', $symbol)
                ->whereNotNull('instrument')
                ->where('instrument', '!=', '')
                ->select('instrument', DB::raw('COUNT(*) as cnt'))
                ->groupBy('instrument')
                ->orderByDesc('cnt')
                ->value('instrument');

            $ticksQuery = DB::table('order_flow_traded_volumes')
                ->where('trade_date', $date)
                ->where('symbol', $symbol)
                ->where('quantity', '<=', $maxQty);

            if ($primaryInstrument) {
                $ticksQuery->where('instrument', $primaryInstrument);
            }

            $rows = $ticksQuery
                ->orderBy('trade_time')
                ->orderBy('id')
                ->get(['trade_time', 'side', 'price', 'quantity', 'instrument', 'source']);

            return [
                'primaryInstrument' => $primaryInstrument,
                'ticks' => $rows,
            ];
        });

        $primaryInstrument = $rawPayload['primaryInstrument'];
        $ticks = $rawPayload['ticks'];

        if ($ticks->isEmpty()) {
            return response()->json([
                'ok'             => true,
                'has_data'       => false,
                'source'         => 'order_flow_traded_volumes',
                'date'           => $date,
                'symbol'         => $symbol,
                'tf'             => "{$tfMin}m",
                'step'           => $step,
                'window'         => $windowRaw,
                'message'        => "No tick-level traded volume prints found for {$symbol} on {$date}.",
                'candles'        => [],
                'profile'        => [],
                'absorption'     => null,
                'zones'          => [],
                'commentary'     => [],
                'latest_alert'   => null,
                'summary'        => null,
                'updated_at'     => Carbon::now('Asia/Kolkata')->format('H:i:s'),
            ]);
        }

        $openMins = 9 * 60 + 15; // 09:15 IST
        $lastTickTime = (string) ($ticks->last()->trade_time ?? '');
        $instrument = $primaryInstrument ?: (string) ($ticks->last()->instrument ?? "{$symbol} FUT");
        $feedSource = (string) ($ticks->last()->source ?? 'order_flow_traded_volumes');

        // Collect all available 5-minute replay slots across the full day (for backtest stepping)
        $allSlotSet = [];
        foreach ($ticks as $t) {
            $p = explode(':', substr((string) $t->trade_time, 0, 5));
            if (count($p) < 2) {
                continue;
            }
            $mm = ((int) $p[0] * 60) + (int) $p[1];
            $slotM = $mm >= $openMins
                ? $openMins + (int) (floor(($mm - $openMins) / 5) * 5)
                : (int) (floor($mm / 5) * 5);
            $allSlotSet[$slotM] = sprintf('%02d:%02d', intdiv($slotM, 60), $slotM % 60);
        }
        ksort($allSlotSet);
        $replaySlots = array_values($allSlotSet);

        // Determine cutoff time if a rolling window or backtest as_of is requested
        $effectiveEndMins = null;
        if ($asOfMins !== null) {
            // Include the full active timeframe bucket ending at as_of + (tfMin - 1):59
            $effectiveEndMins = $asOfMins + max(0, $tfMin - 1);
            $lastTickTime = sprintf('%02d:%02d:59', intdiv($effectiveEndMins, 60), $effectiveEndMins % 60);
        } elseif ($lastTickTime !== '') {
            $lp = explode(':', substr($lastTickTime, 0, 5));
            if (count($lp) >= 2) {
                $effectiveEndMins = ((int) $lp[0] * 60) + (int) $lp[1];
            }
        }

        $cutoffMins = null;
        if ($windowMins > 0 && $effectiveEndMins !== null) {
            $cutoffMins = $effectiveEndMins - $windowMins;
        }

        $candleBuckets = [];
        $comm5mBuckets = [];
        $profileBuckets = [];
        $totalTicks = 0;

        foreach ($ticks as $t) {
            $tt = substr((string) $t->trade_time, 0, 8);
            $parts = explode(':', substr($tt, 0, 5));
            if (count($parts) < 2) {
                continue;
            }
            $mins = ((int) $parts[0] * 60) + (int) $parts[1];
            if ($asOfMins !== null && $mins > $effectiveEndMins) {
                continue;
            }
            if ($cutoffMins !== null && $mins < $cutoffMins) {
                continue;
            }

            $price = (float) $t->price;
            $qty = (int) $t->quantity;
            if ($price <= 0 || $qty <= 0) {
                continue;
            }

            $isAsk = strtoupper((string) $t->side) === 'ASK';
            $totalTicks++;

            // 1. Chart timeframe bucket (1m / 3m / 5m / 15m)
            if ($mins >= $openMins && $tfMin > 1) {
                $cMins = $openMins + (int) (floor(($mins - $openMins) / $tfMin) * $tfMin);
            } else {
                $cMins = (int) (floor($mins / $tfMin) * $tfMin);
            }
            $cKey = sprintf('%02d:%02d', intdiv($cMins, 60), $cMins % 60);

            if (!isset($candleBuckets[$cKey])) {
                $candleBuckets[$cKey] = [
                    'time'     => $cKey,
                    'mins'     => $cMins,
                    'open'     => $price,
                    'high'     => $price,
                    'low'      => $price,
                    'close'    => $price,
                    'buy_vol'  => 0,
                    'sell_vol' => 0,
                    'volume'   => 0,
                    'delta'    => 0,
                    'ticks'    => 0,
                ];
            } else {
                $candleBuckets[$cKey]['high'] = max($candleBuckets[$cKey]['high'], $price);
                $candleBuckets[$cKey]['low'] = min($candleBuckets[$cKey]['low'], $price);
                $candleBuckets[$cKey]['close'] = $price;
            }
            $candleBuckets[$cKey]['volume'] += $qty;
            $candleBuckets[$cKey]['ticks']++;
            if ($isAsk) {
                $candleBuckets[$cKey]['buy_vol'] += $qty;
                $candleBuckets[$cKey]['delta'] += $qty;
            } else {
                $candleBuckets[$cKey]['sell_vol'] += $qty;
                $candleBuckets[$cKey]['delta'] -= $qty;
            }

            // 2. Price-level Volume + Delta Profile bucket
            $pBucket = round($price / $step) * $step;
            $decimals = ($step == floor($step)) ? 0 : 1;
            $pKey = number_format($pBucket, $decimals, '.', '');

            if (!isset($profileBuckets[$pKey])) {
                $profileBuckets[$pKey] = [
                    'price'     => (float) $pBucket,
                    'buy_vol'   => 0,
                    'sell_vol'  => 0,
                    'volume'    => 0,
                    'delta'     => 0,
                    'tpo_slots' => [],
                ];
            }
            $profileBuckets[$pKey]['volume'] += $qty;
            if ($isAsk) {
                $profileBuckets[$pKey]['buy_vol'] += $qty;
                $profileBuckets[$pKey]['delta'] += $qty;
            } else {
                $profileBuckets[$pKey]['sell_vol'] += $qty;
                $profileBuckets[$pKey]['delta'] -= $qty;
            }
            // 30-minute TPO slot from 09:15 IST (A=09:15, B=09:45, ..., M=15:15)
            $tpoIdx = $mins >= $openMins ? (int) floor(($mins - $openMins) / 30) : 0;
            $tpoIdx = max(0, min(25, $tpoIdx));
            $profileBuckets[$pKey]['tpo_slots'][$tpoIdx] = true;

            // 3. Dedicated 5-minute Commentary Bucket
            if ($mins >= $openMins) {
                $m5 = $openMins + (int) (floor(($mins - $openMins) / 5) * 5);
            } else {
                $m5 = (int) (floor($mins / 5) * 5);
            }
            $m5Key = sprintf('%02d:%02d', intdiv($m5, 60), $m5 % 60);

            if (!isset($comm5mBuckets[$m5Key])) {
                $comm5mBuckets[$m5Key] = [
                    'time'     => $m5Key,
                    'mins'     => $m5,
                    'open'     => $price,
                    'high'     => $price,
                    'low'      => $price,
                    'close'    => $price,
                    'buy_vol'  => 0,
                    'sell_vol' => 0,
                    'volume'   => 0,
                    'delta'    => 0,
                    'ticks'    => 0,
                    'levels'   => [],
                ];
            } else {
                $comm5mBuckets[$m5Key]['high'] = max($comm5mBuckets[$m5Key]['high'], $price);
                $comm5mBuckets[$m5Key]['low'] = min($comm5mBuckets[$m5Key]['low'], $price);
                $comm5mBuckets[$m5Key]['close'] = $price;
            }
            $comm5mBuckets[$m5Key]['volume'] += $qty;
            $comm5mBuckets[$m5Key]['ticks']++;
            if ($isAsk) {
                $comm5mBuckets[$m5Key]['buy_vol'] += $qty;
                $comm5mBuckets[$m5Key]['delta'] += $qty;
            } else {
                $comm5mBuckets[$m5Key]['sell_vol'] += $qty;
                $comm5mBuckets[$m5Key]['delta'] -= $qty;
            }
            if (!isset($comm5mBuckets[$m5Key]['levels'][$pKey])) {
                $comm5mBuckets[$m5Key]['levels'][$pKey] = ['p' => (float) $pBucket, 'v' => 0, 'd' => 0];
            }
            $comm5mBuckets[$m5Key]['levels'][$pKey]['v'] += $qty;
            $comm5mBuckets[$m5Key]['levels'][$pKey]['d'] += $isAsk ? $qty : -$qty;
        }

        ksort($candleBuckets);
        ksort($comm5mBuckets);

        // Compute CVD on chart candles
        $candles = [];
        $cvd = 0;
        $totalVol = 0;
        $totalBuy = 0;
        $totalSell = 0;
        $dayHigh = null;
        $dayLow = null;

        foreach ($candleBuckets as $c) {
            $cvd += $c['delta'];
            $c['cvd'] = $cvd;
            $candles[] = $c;
            $totalVol += $c['volume'];
            $totalBuy += $c['buy_vol'];
            $totalSell += $c['sell_vol'];
            $dayHigh = $dayHigh === null ? $c['high'] : max($dayHigh, $c['high']);
            $dayLow = $dayLow === null ? $c['low'] : min($dayLow, $c['low']);
        }

        // Normalize Profile rows sorted high -> low price (matching vertical price axis)
        $profileRows = array_values($profileBuckets);
        usort($profileRows, fn ($a, $b) => $b['price'] <=> $a['price']);

        $maxVol = 0;
        $maxAbsDelta = 0;
        $maxTpoCount = 0;
        $tpoPocPrice = null;
        $pocPrice = null;
        $sumLevelVol = 0;
        foreach ($profileRows as $r) {
            $sumLevelVol += $r['volume'];
            if ($r['volume'] > $maxVol) {
                $maxVol = $r['volume'];
                $pocPrice = $r['price'];
            }
            $absD = abs($r['delta']);
            if ($absD > $maxAbsDelta) {
                $maxAbsDelta = $absD;
            }
            $tCnt = isset($r['tpo_slots']) ? count($r['tpo_slots']) : 0;
            if ($tCnt > $maxTpoCount) {
                $maxTpoCount = $tCnt;
                $tpoPocPrice = $r['price'];
            }
        }

        $avgLevelVol = count($profileRows) > 0 ? ($sumLevelVol / count($profileRows)) : 0;
        $hvnThreshold = $maxVol * 0.55;
        $lvnThreshold = $avgLevelVol * 0.55;
        $deepDeltaThreshold = $maxAbsDelta * 0.45;
        $hvnLevels = [];
        $singlePrintCount = 0;
        $trapCount = 0;
        $alignedRejectionCount = 0;
        foreach ($profileRows as &$r) {
            $slots = isset($r['tpo_slots']) ? array_keys($r['tpo_slots']) : [];
            sort($slots);
            $tCnt = count($slots);
            $letters = '';
            foreach ($slots as $si) {
                $letters .= chr(65 + max(0, min(25, (int) $si)));
            }
            unset($r['tpo_slots']);

            $r['vol_pct'] = $maxVol > 0 ? round(($r['volume'] / $maxVol) * 100, 1) : 0;
            $r['delta_pct'] = $maxAbsDelta > 0 ? round((abs($r['delta']) / $maxAbsDelta) * 100, 1) : 0;
            $r['tpo_count'] = $tCnt;
            $r['tpo_letters'] = $letters;
            $r['tpo_pct'] = $maxTpoCount > 0 ? round(($tCnt / $maxTpoCount) * 100, 1) : 0;
            $r['is_tpo_poc'] = ($tpoPocPrice !== null && $r['price'] == $tpoPocPrice);
            $r['is_poc'] = ($pocPrice !== null && $r['price'] == $pocPrice);
            $r['is_hvn'] = ($maxVol > 0 && $r['volume'] >= $hvnThreshold);
            $r['is_lvn'] = ($avgLevelVol > 0 && $r['volume'] <= $lvnThreshold);
            $r['is_deep_delta'] = ($maxAbsDelta > 0 && abs($r['delta']) >= $deepDeltaThreshold);
            $r['is_single_print'] = ($tCnt === 1);
            // Trap: Heavy volume + barely any time (size passing through, not acceptance)
            $r['is_trap'] = ($r['is_hvn'] && $r['is_single_print']);
            // Aligned 3-way rejection: LVN + Single Print + Delta Outlier at one price
            $r['is_aligned_rejection'] = ($r['is_lvn'] && $r['is_single_print'] && $r['is_deep_delta']);

            if ($r['is_single_print']) {
                $singlePrintCount++;
            }
            if ($r['is_trap']) {
                $trapCount++;
            }
            if ($r['is_aligned_rejection']) {
                $alignedRejectionCount++;
            }
            if ($r['is_hvn']) {
                $hvnLevels[] = $r;
            }
        }
        unset($r);

        // Build contiguous HVN zones (amber highlight boxes like the video)
        $zones = $this->buildHvnZones($hvnLevels, $step);

        // 1b. Top/Bottom Row Auction Quality (Finished Tail vs Unfinished Flat High/Low)
        $auctionQuality = $this->computeAuctionQuality($profileRows, $candles, $avgLevelVol, $step);

        // 2. Session Value Area (70% of volume centered around POC)
        $valueArea = $this->computeValueArea($profileRows, $pocPrice, $totalVol);

        // 3. Previous Day Levels (PD-POC, PD-VAH, PD-VAL, PDH, PDL)
        $prevDay = $this->computePreviousDayLevels($symbol, $date, $step);

        // 4. Low-Volume Nodes (LVN) / Fast-Move Gaps
        $lvns = $this->buildLvnZones($profileRows, $maxVol, $step);

        // 5. DOM 30 Confluence Markers (Icebergs, Spoofs, Sweeps, OBI) respecting as_of cutoff
        $domEvents = $this->fetchDomConfluenceEvents($symbol, $date, $effectiveEndMins, $cutoffMins);

        // 5b. Futures Open Interest (OI) & Buildup Summary from order_flow_dom_snapshots_1m
        $futuresOi = $this->fetchFuturesOiSummary($symbol, $date, $effectiveEndMins, $cutoffMins, $candles);

        // 5c. Per-candle Absorptions, Exhaustions & Big Trade Bubbles
        $flowMarkers = $this->detectCandleFlowMarkers($candles, $zones, $step);

        // 5d. Strict LIMIT ABSORPTION (Heavy Market Δ + DOM 30 Iceberg/Reload + Price Stall)
        $limitAbsorptions = $this->detectLimitAbsorptions($candles, $domEvents, $tfMin, $step);
        $flowMarkers['limit_absorptions'] = $limitAbsorptions;

        // 5e. Past / Current / Future Volume+Delta Story & HVN Shift Tracker
        $story = $this->buildVolumeDeltaStory($candles, $profileRows, $zones, $valueArea, $pocPrice, $step);

        // Detect latest / strongest Absorption & Control signal
        $absorption = $this->detectAbsorption($candles, $zones, $profileRows, $step);

        // Build 5-minute dynamic rolling commentary (newest first)
        $commentary = $this->buildFiveMinuteCommentary($comm5mBuckets, $zones, $pocPrice, $step);

        // 7. Evaluate A+ Setup Outcome Tracker (30m forward MFE / MAE / Win Rate)
        $outcomeStats = $this->evaluateHighQualityOutcomes($commentary, $comm5mBuckets);

        // Identify the latest high-quality (A+) trade setup for live alerting
        $latestAlert = null;
        $highQualityCount = 0;
        foreach ($commentary as $cRow) {
            if (!empty($cRow['is_high_quality'])) {
                $highQualityCount++;
                if ($latestAlert === null) {
                    $latestAlert = [
                        'key'        => "{$date}|{$symbol}|{$cRow['time']}",
                        'time'       => $cRow['time'],
                        'end_time'   => $cRow['end_time'],
                        'score'      => $cRow['quality_score'],
                        'grade'      => $cRow['quality_grade'],
                        'direction'  => $cRow['quality_direction'],
                        'command'    => $cRow['command'],
                        'tag'        => $cRow['tag'],
                        'close'      => $cRow['close'],
                        'delta'      => $cRow['delta'],
                        'delta_pct'  => $cRow['delta_pct'],
                        'reasons'    => $cRow['quality_reasons'],
                        'comment'    => $cRow['comment'],
                    ];
                }
            }
        }

        $lastCandle = !empty($candles) ? $candles[count($candles) - 1] : null;
        $firstCandle = !empty($candles) ? $candles[0] : null;
        $netPriceChange = ($firstCandle && $lastCandle) ? round($lastCandle['close'] - $firstCandle['open'], 2) : 0.0;
        $netDelta = $totalBuy - $totalSell;
        $deltaRatio = $totalVol > 0 ? round(($netDelta / $totalVol) * 100, 1) : 0.0;

        return response()->json([
            'ok'                 => true,
            'has_data'           => true,
            'source'             => $feedSource,
            'date'               => $date,
            'symbol'             => $symbol,
            'instrument'         => $instrument,
            'tf'                 => "{$tfMin}m",
            'step'               => $step,
            'window'             => $windowRaw,
            'last_tick_time'     => $lastTickTime,
            'total_ticks'        => $totalTicks,
            'candles'            => $candles,
            'profile'            => $profileRows,
            'zones'              => $zones,
            'auction_quality'    => $auctionQuality,
            'value_area'         => $valueArea,
            'prev_day'           => $prevDay,
            'lvns'               => $lvns,
            'dom_events'         => $domEvents,
            'futures_oi'         => $futuresOi,
            'flow_markers'       => $flowMarkers,
            'limit_absorptions'  => $limitAbsorptions,
            'latest_limit_abs'   => !empty($limitAbsorptions) ? end($limitAbsorptions) : null,
            'absorption'         => $absorption,
            'story'              => $story,
            'commentary'         => $commentary,
            'outcome_stats'      => $outcomeStats,
            'latest_alert'       => $latestAlert,
            'high_quality_count' => $highQualityCount,
            'replay_slots'       => $replaySlots,
            'as_of'              => $asOfRaw !== '' ? $asOfRaw : null,
            'summary'            => [
                'ltp'              => $lastCandle ? $lastCandle['close'] : 0,
                'open'             => $firstCandle ? $firstCandle['open'] : 0,
                'high'             => $dayHigh ?? 0,
                'low'              => $dayLow ?? 0,
                'net_change'       => $netPriceChange,
                'total_volume'     => $totalVol,
                'buy_volume'       => $totalBuy,
                'sell_volume'      => $totalSell,
                'net_delta'        => $netDelta,
                'delta_ratio_pct'  => $deltaRatio,
                'poc'                     => $pocPrice,
                'tpo_poc'                 => $tpoPocPrice,
                'max_tpo_count'           => $maxTpoCount,
                'single_print_count'      => $singlePrintCount,
                'trap_count'              => $trapCount,
                'aligned_rejection_count' => $alignedRejectionCount,
                'high_auction_type'       => $auctionQuality['high']['type'] ?? 'NEUTRAL',
                'low_auction_type'        => $auctionQuality['low']['type'] ?? 'NEUTRAL',
                'max_level_volume'        => $maxVol,
                'max_abs_delta'           => $maxAbsDelta,
                'hvn_count'               => count($zones),
            ],
            'updated_at'         => Carbon::now('Asia/Kolkata')->format('H:i:s'),
        ]);
    }

    /**
     * Group adjacent HVN price buckets into clean horizontal Volume Node zones.
     */
    /**
     * Evaluate Top & Bottom row auction completion (Finished Tail vs Unfinished Flat).
     * High volume + multi-tap two-sided trade at the extreme = UNFINISHED_FLAT (real demand/breakout fuel).
     * Low volume (<=15% of avg row) + <=2 taps = FINISHED_TAIL (exhaustion/trap risk).
     */
    private function computeAuctionQuality(array $profileRows, array $candles, float $avgLevelVol, float $step): array
    {
        if (empty($profileRows) || $avgLevelVol <= 0) {
            return ['high' => null, 'low' => null];
        }

        // $profileRows is sorted high -> low price
        $topRow = $profileRows[0];
        $botRow = $profileRows[count($profileRows) - 1];

        $evalRow = function (array $row, bool $isHigh) use ($candles, $avgLevelVol, $step): array {
            $p = (float) $row['price'];
            $buy = (int) $row['buy_vol'];
            $sell = (int) $row['sell_vol'];
            $tot = (int) $row['volume'];
            $ratio = round($tot / $avgLevelVol, 2);
            $twoSided = ($buy > 0 && $sell > 0);

            $taps = 0;
            foreach ($candles as $c) {
                $edge = $isHigh ? (float) $c['high'] : (float) $c['low'];
                if (abs($edge - $p) <= $step) {
                    $taps++;
                }
            }

            $type = 'NEUTRAL';
            if (($twoSided && $ratio >= 0.45) || ($taps >= 3 && $ratio >= 0.25)) {
                $type = 'UNFINISHED_FLAT';
            } elseif ($ratio <= 0.15 && $taps <= 2) {
                $type = 'FINISHED_TAIL';
            }

            if ($isHigh) {
                $label = $type === 'UNFINISHED_FLAT'
                    ? 'FLAT HIGH · DEMAND'
                    : ($type === 'FINISHED_TAIL' ? 'TAIL HIGH · NO DEMAND' : 'NORMAL HIGH');
                $desc = $type === 'UNFINISHED_FLAT'
                    ? "Unfinished high ({$taps} taps, {$ratio}x avg vol). Active demand waiting — breakout likely continues."
                    : ($type === 'FINISHED_TAIL'
                        ? "Finished tail high ({$taps} taps, {$ratio}x avg vol). Thin top row — avoid buying breakout (trap risk)."
                        : "Balanced top row ({$taps} taps, {$ratio}x avg vol).");
            } else {
                $label = $type === 'UNFINISHED_FLAT'
                    ? 'FLAT LOW · SUPPLY'
                    : ($type === 'FINISHED_TAIL' ? 'TAIL LOW · NO SUPPLY' : 'NORMAL LOW');
                $desc = $type === 'UNFINISHED_FLAT'
                    ? "Unfinished low ({$taps} taps, {$ratio}x avg vol). Active supply waiting — breakdown likely continues."
                    : ($type === 'FINISHED_TAIL'
                        ? "Finished tail low ({$taps} taps, {$ratio}x avg vol). Thin bottom row — avoid selling breakdown (trap risk)."
                        : "Balanced bottom row ({$taps} taps, {$ratio}x avg vol).");
            }

            return [
                'price'     => $p,
                'buy_vol'   => $buy,
                'sell_vol'  => $sell,
                'total_vol' => $tot,
                'avg_vol'   => round($avgLevelVol, 0),
                'ratio'     => $ratio,
                'taps'      => $taps,
                'two_sided' => $twoSided,
                'type'      => $type,
                'label'     => $label,
                'desc'      => $desc,
            ];
        };

        return [
            'high' => $evalRow($topRow, true),
            'low'  => $evalRow($botRow, false),
        ];
    }

    private function buildHvnZones(array $hvnLevels, float $step): array
    {
        if (empty($hvnLevels)) {
            return [];
        }

        usort($hvnLevels, fn ($a, $b) => $a['price'] <=> $b['price']);
        $groups = [];
        $current = null;

        foreach ($hvnLevels as $lvl) {
            if ($current === null) {
                $current = [
                    'low'      => $lvl['price'],
                    'high'     => $lvl['price'],
                    'volume'   => $lvl['volume'],
                    'delta'    => $lvl['delta'],
                    'buy_vol'  => $lvl['buy_vol'],
                    'sell_vol' => $lvl['sell_vol'],
                    'poc'      => $lvl['price'],
                    'poc_vol'  => $lvl['volume'],
                    'has_poc'  => (bool) $lvl['is_poc'],
                ];
            } elseif (($lvl['price'] - $current['high']) <= ($step * 1.5)) {
                $current['high'] = $lvl['price'];
                $current['volume'] += $lvl['volume'];
                $current['delta'] += $lvl['delta'];
                $current['buy_vol'] += $lvl['buy_vol'];
                $current['sell_vol'] += $lvl['sell_vol'];
                if ($lvl['volume'] > $current['poc_vol']) {
                    $current['poc'] = $lvl['price'];
                    $current['poc_vol'] = $lvl['volume'];
                }
                if ($lvl['is_poc']) {
                    $current['has_poc'] = true;
                }
            } else {
                $groups[] = $current;
                $current = [
                    'low'      => $lvl['price'],
                    'high'     => $lvl['price'],
                    'volume'   => $lvl['volume'],
                    'delta'    => $lvl['delta'],
                    'buy_vol'  => $lvl['buy_vol'],
                    'sell_vol' => $lvl['sell_vol'],
                    'poc'      => $lvl['price'],
                    'poc_vol'  => $lvl['volume'],
                    'has_poc'  => (bool) $lvl['is_poc'],
                ];
            }
        }
        if ($current !== null) {
            $groups[] = $current;
        }

        // Pad bounds slightly by half a step for clean box rendering
        foreach ($groups as &$g) {
            $g['band_low'] = round($g['low'] - ($step * 0.5), 2);
            $g['band_high'] = round($g['high'] + ($step * 0.5), 2);
            $g['bias'] = $g['delta'] > 0 ? 'BUYERS' : ($g['delta'] < 0 ? 'SELLERS' : 'BALANCED');
        }
        unset($g);

        usort($groups, fn ($a, $b) => $b['volume'] <=> $a['volume']);
        return array_slice($groups, 0, 3);
    }

    /**
     * Detect video-style Absorption & Control Shift around the primary HVN.
     */
    private function detectAbsorption(array $candles, array $zones, array $profileRows, float $step): ?array
    {
        if (empty($candles) || empty($zones)) {
            return null;
        }

        $n = count($candles);
        $last = $candles[$n - 1];
        $recentSlice = array_slice($candles, max(0, $n - 15));
        $recentHigh = max(array_column($recentSlice, 'high'));
        $recentLow = min(array_column($recentSlice, 'low'));
        $recentDelta = array_sum(array_column($recentSlice, 'delta'));

        // Last 3 candles delta for control shift detection
        $last3 = array_slice($candles, max(0, $n - 3));
        $last3Delta = array_sum(array_column($last3, 'delta'));

        // Check primary zones for negative delta at support or positive delta at resistance
        foreach ($zones as $z) {
            $inOrNearZone = ($last['low'] <= $z['band_high'] + $step) && ($last['high'] >= $z['band_low'] - $step);
            $retestedLow = ($recentLow >= $z['band_low'] - $step) && ($recentLow <= $z['band_high'] + $step);
            $retestedHigh = ($recentHigh >= $z['band_low'] - $step) && ($recentHigh <= $z['band_high'] + $step);

            // Bullish Absorption: heavy negative delta in HVN + holding low
            if ($z['delta'] < 0 && ($inOrNearZone || $retestedLow) && $last['close'] >= $z['band_low'] - $step) {
                $buyersFlipping = ($last3Delta > 0) || ($last['close'] > $z['band_high']);
                return [
                    'type'       => 'BULLISH_ABSORPTION',
                    'label'      => $buyersFlipping ? 'BUYERS TAKING CONTROL' : 'SELLERS ABSORBED',
                    'badge'      => 'ABSORBED',
                    'detail'     => $buyersFlipping
                        ? sprintf('Heavy sell delta (%s) absorbed at %.0f–%.0f; no lower low, buyers stepping in.', number_format($z['delta']), $z['band_low'], $z['band_high'])
                        : sprintf('Deep red delta (%s) at %.0f–%.0f with price holding above %.0f (no lower low).', number_format($z['delta']), $z['band_low'], $z['band_high'], $z['band_low']),
                    'zone_low'   => $z['band_low'],
                    'zone_high'  => $z['band_high'],
                    'level_ref'  => $recentLow,
                    'level_text' => 'NO LOWER LOW',
                    'control'    => $buyersFlipping ? 'BUYERS' : 'ABSORPTION',
                ];
            }

            // Bearish Absorption: heavy positive delta in HVN + failing higher high
            if ($z['delta'] > 0 && ($inOrNearZone || $retestedHigh) && $last['close'] <= $z['band_high'] + $step) {
                $sellersFlipping = ($last3Delta < 0) || ($last['close'] < $z['band_low']);
                return [
                    'type'       => 'BEARISH_ABSORPTION',
                    'label'      => $sellersFlipping ? 'SELLERS TAKING CONTROL' : 'BUYERS ABSORBED',
                    'badge'      => 'ABSORBED',
                    'detail'     => $sellersFlipping
                        ? sprintf('Heavy buy delta (+%s) absorbed at %.0f–%.0f; no higher high, sellers taking control.', number_format($z['delta']), $z['band_low'], $z['band_high'])
                        : sprintf('Deep green delta (+%s) at %.0f–%.0f with price capped below %.0f (no higher high).', number_format($z['delta']), $z['band_low'], $z['band_high'], $z['band_high']),
                    'zone_low'   => $z['band_low'],
                    'zone_high'  => $z['band_high'],
                    'level_ref'  => $recentHigh,
                    'level_text' => 'NO HIGHER HIGH',
                    'control'    => $sellersFlipping ? 'SELLERS' : 'ABSORPTION',
                ];
            }
        }

        // Default directional state
        if ($recentDelta > 0) {
            return [
                'type'       => 'BUYERS_CONTROL',
                'label'      => 'BUYERS IN CONTROL',
                'badge'      => 'BULLISH FLOW',
                'detail'     => sprintf('Recent 15-bar net delta is +%s with price holding %.1f.', number_format($recentDelta), $last['close']),
                'zone_low'   => $zones[0]['band_low'],
                'zone_high'  => $zones[0]['band_high'],
                'level_ref'  => $recentLow,
                'level_text' => 'FLOW SUPPORT',
                'control'    => 'BUYERS',
            ];
        }

        return [
            'type'       => 'SELLERS_CONTROL',
            'label'      => 'SELLERS IN CONTROL',
            'badge'      => 'BEARISH FLOW',
            'detail'     => sprintf('Recent 15-bar net delta is %s with price near %.1f.', number_format($recentDelta), $last['close']),
            'zone_low'   => $zones[0]['band_low'],
            'zone_high'  => $zones[0]['band_high'],
            'level_ref'  => $recentHigh,
            'level_text' => 'FLOW RESISTANCE',
            'control'    => 'SELLERS',
        ];
    }

    /**
     * Build dynamic 5-minute commentary log from 5m buckets + HVN context + Trade Quality score.
     */
    private function buildFiveMinuteCommentary(array $comm5mBuckets, array $zones, ?float $pocPrice, float $step): array
    {
        $entries = [];
        $runningCvd = 0;
        $prevBar = null;
        $primaryZone = $zones[0] ?? null;

        // Average 5m volume across the active window for relative-volume confirmation
        $bucketCount = max(1, count($comm5mBuckets));
        $totalBucketVol = array_sum(array_column($comm5mBuckets, 'volume'));
        $avgBarVol = $totalBucketVol / $bucketCount;

        foreach ($comm5mBuckets as $b) {
            $runningCvd += $b['delta'];
            $priceChg = round($b['close'] - $b['open'], 2);
            $range = round($b['high'] - $b['low'], 2);
            $deltaPct = $b['volume'] > 0 ? round(($b['delta'] / $b['volume']) * 100, 1) : 0.0;
            $relVol = $avgBarVol > 0 ? round($b['volume'] / $avgBarVol, 2) : 1.0;

            // Find peak volume level inside this 5m bar
            $barPoc = null;
            $barPocVol = -1;
            $barPocDelta = 0;
            foreach ($b['levels'] as $lv) {
                if ($lv['v'] > $barPocVol) {
                    $barPocVol = $lv['v'];
                    $barPoc = $lv['p'];
                    $barPocDelta = $lv['d'];
                }
            }

            // Classify the 5m bar behavior
            $tag = 'NEUTRAL';
            $command = 'WAIT / OBSERVE';
            $tone = 'slate';
            $qualityDirection = 'NEUTRAL';
            $commentParts = [];

            $nearHvn = $primaryZone && ($b['low'] <= $primaryZone['band_high'] + $step) && ($b['high'] >= $primaryZone['band_low'] - $step);
            $nearPoc = $pocPrice !== null && ($b['low'] <= $pocPrice + $step) && ($b['high'] >= $pocPrice - $step);
            $noLowerLow = $prevBar !== null && $b['low'] >= ($prevBar['low'] - ($step * 0.5));
            $noHigherHigh = $prevBar !== null && $b['high'] <= ($prevBar['high'] + ($step * 0.5));

            $isSellAbsorption = ($b['delta'] < 0 && $priceChg >= 0);
            $isBuyAbsorption = ($b['delta'] > 0 && $priceChg <= 0);

            if ($isSellAbsorption) {
                $tag = 'SELL ABSORPTION';
                $command = 'WATCH LONG FLIP';
                $tone = 'amber';
                $qualityDirection = 'LONG';
                $commentParts[] = sprintf(
                    'Sellers pushed negative delta (%s, %.1f%%) yet price closed %s (+%.1f pts) — aggressive selling is being absorbed.',
                    number_format($b['delta']),
                    $deltaPct,
                    number_format($b['close'], 1),
                    $priceChg
                );
            } elseif ($isBuyAbsorption) {
                $tag = 'BUY ABSORPTION';
                $command = 'WATCH SHORT FLIP';
                $tone = 'amber';
                $qualityDirection = 'SHORT';
                $commentParts[] = sprintf(
                    'Buyers pushed positive delta (+%s, +%.1f%%) yet price closed %s (%.1f pts) — supply is absorbing the bid.',
                    number_format($b['delta']),
                    $deltaPct,
                    number_format($b['close'], 1),
                    $priceChg
                );
            } elseif ($b['delta'] > 0 && $priceChg > 0) {
                $tag = 'BUYERS CONTROL';
                $command = $deltaPct >= 20 ? 'BULLISH MOMENTUM' : 'HOLD LONG BIAS';
                $tone = 'emerald';
                $qualityDirection = 'LONG';
                $commentParts[] = sprintf(
                    'Buyers in control: price lifted +%.1f pts to %s backed by +%s net delta (%.1f%% of volume).',
                    $priceChg,
                    number_format($b['close'], 1),
                    number_format($b['delta']),
                    $deltaPct
                );
            } elseif ($b['delta'] < 0 && $priceChg < 0) {
                $tag = 'SELLERS CONTROL';
                $command = $deltaPct <= -20 ? 'BEARISH MOMENTUM' : 'HOLD SHORT BIAS';
                $tone = 'rose';
                $qualityDirection = 'SHORT';
                $commentParts[] = sprintf(
                    'Sellers in control: price dropped %.1f pts to %s on %s net delta (%.1f%% of volume).',
                    $priceChg,
                    number_format($b['close'], 1),
                    number_format($b['delta']),
                    $deltaPct
                );
            } else {
                $commentParts[] = sprintf(
                    'Balanced 5m bar around %s with range %.1f pts and net delta %s.',
                    number_format($b['close'], 1),
                    $range,
                    ($b['delta'] >= 0 ? '+' : '') . number_format($b['delta'])
                );
            }

            if ($nearHvn && $primaryZone) {
                $commentParts[] = sprintf(
                    'Trading inside main Volume Node (%.0f–%.0f).',
                    $primaryZone['band_low'],
                    $primaryZone['band_high']
                );
                if ($b['delta'] < 0 && $noLowerLow) {
                    $commentParts[] = 'No lower low printed vs prior 5m bar.';
                    $tag = 'ABSORBED AT HVN';
                    $command = 'READY FOR LONG CHECK';
                    $tone = 'amber';
                    $qualityDirection = 'LONG';
                } elseif ($b['delta'] > 0 && $noHigherHigh) {
                    $commentParts[] = 'No higher high printed vs prior 5m bar.';
                    $tag = 'ABSORBED AT HVN';
                    $command = 'READY FOR SHORT CHECK';
                    $tone = 'amber';
                    $qualityDirection = 'SHORT';
                }
            } elseif ($pocPrice !== null) {
                $dist = round($b['close'] - $pocPrice, 1);
                $side = $dist >= 0 ? 'above' : 'below';
                $commentParts[] = sprintf('Price is %.1f pts %s session POC (%.0f).', abs($dist), $side, $pocPrice);
            }

            // Compute Expected Trade Quality Score (0–100)
            $score = 0;
            $reasons = [];

            if ($nearHvn || $nearPoc) {
                $score += 25;
                $reasons[] = $nearHvn ? 'At HVN' : 'At POC';
            }

            if (($isSellAbsorption || $isBuyAbsorption) && abs($deltaPct) >= 15) {
                $score += 30;
                $reasons[] = 'Delta Absorption';
            } elseif (abs($deltaPct) >= 35 && (($b['delta'] > 0 && $priceChg > 0) || ($b['delta'] < 0 && $priceChg < 0))) {
                $score += 20;
                $reasons[] = 'Strong Conviction';
            }

            if (($b['delta'] < 0 && $noLowerLow) || ($b['delta'] > 0 && $noHigherHigh)) {
                $score += 20;
                $reasons[] = $b['delta'] < 0 ? 'No Lower Low' : 'No Higher High';
            }

            if ($relVol >= 1.4 && $b['volume'] > 0) {
                $score += 15;
                $reasons[] = "Vol {$relVol}x";
            } elseif ($relVol >= 1.1 && $b['volume'] > 0) {
                $score += 8;
            }

            if (abs($deltaPct) >= 25) {
                $score += 10;
                $reasons[] = sprintf('Δ %+.0f%%', $deltaPct);
            }

            $score = min(100, $score);
            $grade = $score >= 75 ? 'A+' : ($score >= 60 ? 'A' : ($score >= 40 ? 'B' : 'C'));
            $isHighQuality = ($score >= 75 && $qualityDirection !== 'NEUTRAL');

            $entries[] = [
                'time'              => $b['time'],
                'end_time'          => sprintf('%02d:%02d', intdiv($b['mins'] + 5, 60), ($b['mins'] + 5) % 60),
                'open'              => $b['open'],
                'high'              => $b['high'],
                'low'               => $b['low'],
                'close'             => $b['close'],
                'price_change'      => $priceChg,
                'range'             => $range,
                'volume'            => $b['volume'],
                'rel_vol'           => $relVol,
                'buy_vol'           => $b['buy_vol'],
                'sell_vol'          => $b['sell_vol'],
                'delta'             => $b['delta'],
                'delta_pct'         => $deltaPct,
                'cvd'               => $runningCvd,
                'bar_poc'           => $barPoc,
                'bar_poc_delta'     => $barPocDelta,
                'tag'               => $tag,
                'command'           => $command,
                'tone'              => $tone,
                'quality_score'     => $score,
                'quality_grade'     => $grade,
                'is_high_quality'   => $isHighQuality,
                'quality_direction' => $qualityDirection,
                'quality_reasons'   => $reasons,
                'comment'           => implode(' ', $commentParts),
            ];

            $prevBar = $b;
        }

        // Latest 5-minute comment on top
        return array_reverse($entries);
    }

    /**
     * Compute standard 70% Value Area (VAH / VAL / POC) expanding outward from POC.
     */
    private function computeValueArea(array $profileRows, ?float $pocPrice, int $totalVol): ?array
    {
        if (empty($profileRows) || $pocPrice === null || $totalVol <= 0) {
            return null;
        }

        $asc = $profileRows;
        usort($asc, fn ($a, $b) => $a['price'] <=> $b['price']);

        $pocIdx = 0;
        foreach ($asc as $idx => $r) {
            if ($r['price'] == $pocPrice) {
                $pocIdx = $idx;
                break;
            }
        }

        $targetVol = $totalVol * 0.70;
        $cumVol = $asc[$pocIdx]['volume'];
        $lowIdx = $pocIdx;
        $highIdx = $pocIdx;
        $count = count($asc);

        while ($cumVol < $targetVol && ($lowIdx > 0 || $highIdx < $count - 1)) {
            $nextUp = ($highIdx + 1 < $count) ? $asc[$highIdx + 1]['volume'] : -1;
            $nextDn = ($lowIdx - 1 >= 0) ? $asc[$lowIdx - 1]['volume'] : -1;

            if ($nextUp >= $nextDn && $highIdx + 1 < $count) {
                $highIdx++;
                $cumVol += $asc[$highIdx]['volume'];
            } elseif ($lowIdx - 1 >= 0) {
                $lowIdx--;
                $cumVol += $asc[$lowIdx]['volume'];
            } else {
                break;
            }
        }

        return [
            'poc'        => $pocPrice,
            'vah'        => $asc[$highIdx]['price'],
            'val'        => $asc[$lowIdx]['price'],
            'va_vol_pct' => round(($cumVol / $totalVol) * 100, 1),
        ];
    }

    /**
     * Compute Previous Trading Day Volume Profile levels (PD-POC, PD-VAH, PD-VAL, PDH, PDL).
     */
    private function computePreviousDayLevels(string $symbol, string $date, float $step): ?array
    {
        try {
            $prevDate = DB::table('order_flow_traded_volumes')
                ->where('symbol', $symbol)
                ->where('trade_date', '<', $date)
                ->max('trade_date');

            if (!$prevDate) {
                return null;
            }
            $prevDate = substr((string) $prevDate, 0, 10);

            $prevInst = DB::table('order_flow_traded_volumes')
                ->where('trade_date', $prevDate)
                ->where('symbol', $symbol)
                ->whereNotNull('instrument')
                ->where('instrument', '!=', '')
                ->select('instrument', DB::raw('COUNT(*) as cnt'))
                ->groupBy('instrument')
                ->orderByDesc('cnt')
                ->value('instrument');

            $q = DB::table('order_flow_traded_volumes')
                ->where('trade_date', $prevDate)
                ->where('symbol', $symbol);
            if ($prevInst) {
                $q->where('instrument', $prevInst);
            }
            $rows = $q->get(['price', 'quantity']);
            if ($rows->isEmpty()) {
                return null;
            }

            $buckets = [];
            $high = -INF;
            $low = INF;
            $tot = 0;
            $decimals = ($step == floor($step)) ? 0 : 1;

            foreach ($rows as $r) {
                $p = (float) $r->price;
                $v = (int) $r->quantity;
                if ($p <= 0 || $v <= 0) {
                    continue;
                }
                if ($p > $high) $high = $p;
                if ($p < $low) $low = $p;
                $tot += $v;
                $bp = round($p / $step) * $step;
                $k = number_format($bp, $decimals, '.', '');
                if (!isset($buckets[$k])) {
                    $buckets[$k] = ['price' => (float) $bp, 'volume' => 0];
                }
                $buckets[$k]['volume'] += $v;
            }

            $list = array_values($buckets);
            $poc = null;
            $maxV = -1;
            foreach ($list as $b) {
                if ($b['volume'] > $maxV) {
                    $maxV = $b['volume'];
                    $poc = $b['price'];
                }
            }
            $va = $this->computeValueArea($list, $poc, $tot);

            return [
                'date'       => $prevDate,
                'instrument' => $prevInst ?: "{$symbol} FUT",
                'high'       => round($high, 2),
                'low'        => round($low, 2),
                'poc'        => $va['poc'] ?? $poc,
                'vah'        => $va['vah'] ?? null,
                'val'        => $va['val'] ?? null,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Identify thin Low-Volume Nodes (LVN) inside the profile range (fast-move zones).
     */
    private function buildLvnZones(array $profileRows, int $maxVol, float $step): array
    {
        if (count($profileRows) < 5 || $maxVol <= 0) {
            return [];
        }

        $asc = $profileRows;
        usort($asc, fn ($a, $b) => $a['price'] <=> $b['price']);
        $threshold = $maxVol * 0.20;

        // Ignore extreme outer tails (first & last 10% of rows)
        $n = count($asc);
        $start = (int) floor($n * 0.10);
        $end = (int) ceil($n * 0.90);

        $lvns = [];
        for ($i = $start; $i < $end; $i++) {
            $r = $asc[$i];
            if ($r['volume'] <= $threshold) {
                $lvns[] = [
                    'price'     => $r['price'],
                    'band_low'  => round($r['price'] - ($step * 0.45), 2),
                    'band_high' => round($r['price'] + ($step * 0.45), 2),
                    'volume'    => $r['volume'],
                    'vol_pct'   => $r['vol_pct'] ?? 0,
                ];
            }
        }

        // Return up to 5 thinnest interior LVNs
        usort($lvns, fn ($a, $b) => $a['volume'] <=> $b['volume']);
        return array_slice($lvns, 0, 5);
    }

    /**
     * Fetch DOM 30 confluence markers (Icebergs, Spoof Walls, Sweeps, OBI) from order_flow_dom_snapshots_1m.
     */
    private function fetchDomConfluenceEvents(string $symbol, string $date, ?int $effectiveEndMins, ?int $cutoffMins): array
    {
        if (!Schema::hasTable('order_flow_dom_snapshots_1m')) {
            return [];
        }

        try {
            $baseQ = DB::table('order_flow_dom_snapshots_1m')
                ->where('symbol', $symbol)
                ->where('trade_date', $date);

            $hasDaemon = (clone $baseQ)->where('source', 'HEADLESS_DAEMON')->exists();
            if ($hasDaemon) {
                $baseQ->where('source', 'HEADLESS_DAEMON');
            }

            $rows = $baseQ
                ->orderBy('minute_time')
                ->get([
                    'minute_time', 'ltp', 'obi_ratio', 'iceberg_count', 'iceberg_max_score',
                    'reload_events_count', 'sweep_events_count', 'spoof_count',
                    'wall_setup_signal', 'wall_setup_price', 'market_state',
                ]);

            $events = [];
            foreach ($rows as $r) {
                $mt = substr((string) $r->minute_time, 0, 5);
                $p = explode(':', $mt);
                if (count($p) < 2) {
                    continue;
                }
                $mm = ((int) $p[0] * 60) + (int) $p[1];
                if ($effectiveEndMins !== null && $mm > $effectiveEndMins) {
                    continue;
                }
                if ($cutoffMins !== null && $mm < $cutoffMins) {
                    continue;
                }

                $ice = (int) ($r->iceberg_count ?? 0);
                $spf = (int) ($r->spoof_count ?? 0);
                $swp = (int) ($r->sweep_events_count ?? 0);
                $rel = (int) ($r->reload_events_count ?? 0);

                if ($ice > 0 || $spf > 0 || $swp > 0 || $rel > 0 || !empty($r->wall_setup_signal)) {
                    $events[] = [
                        'time'     => $mt,
                        'ltp'      => (float) ($r->ltp ?? 0),
                        'obi'      => round((float) ($r->obi_ratio ?? 1), 2),
                        'iceberg'  => $ice,
                        'ice_pct'  => (int) ($r->iceberg_max_score ?? 0),
                        'reload'   => $rel,
                        'sweep'    => $swp,
                        'spoof'    => $spf,
                        'signal'   => $r->wall_setup_signal ?: null,
                        'sig_p'    => $r->wall_setup_price ? (float) $r->wall_setup_price : null,
                        'state'    => $r->market_state ?: null,
                    ];
                }
            }

            return $events;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Strict LIMIT ABSORPTION detector shared by Volume Delta Profile and MTF v2:
     * Requires ALL 3:
     *   1. Aggressive market orders (|delta| >= 30% of bar volume on >= 1.2x avg vol)
     *   2. Resting limit-order defense from DOM 30 (iceberg_count > 0 or reload_events_count > 0)
     *   3. Price stall during the candle OR next 1-2 candles failing to break past the absorbed level
     */
    private function detectLimitAbsorptions(array $candles, array $domEvents, int $tfMin, float $step): array
    {
        $n = count($candles);
        if ($n < 2 || empty($domEvents)) {
            return [];
        }

        $openMins = 9 * 60 + 15;
        $domByBar = [];
        foreach ($domEvents as $ev) {
            $p = explode(':', (string) ($ev['time'] ?? ''));
            if (count($p) < 2) {
                continue;
            }
            $mm = ((int) $p[0] * 60) + (int) $p[1];
            $bMins = ($mm >= $openMins && $tfMin > 1)
                ? $openMins + (int) (floor(($mm - $openMins) / $tfMin) * $tfMin)
                : (int) (floor($mm / $tfMin) * $tfMin);
            $bKey = sprintf('%02d:%02d', intdiv($bMins, 60), $bMins % 60);

            if (!isset($domByBar[$bKey])) {
                $domByBar[$bKey] = ['iceberg' => 0, 'reload' => 0, 'spoof' => 0, 'max_ice_pct' => 0, 'obi' => null];
            }
            $domByBar[$bKey]['iceberg'] += (int) ($ev['iceberg'] ?? 0);
            $domByBar[$bKey]['reload'] += (int) ($ev['reload'] ?? 0);
            $domByBar[$bKey]['spoof'] += (int) ($ev['spoof'] ?? 0);
            $domByBar[$bKey]['max_ice_pct'] = max($domByBar[$bKey]['max_ice_pct'], (int) ($ev['ice_pct'] ?? 0));
            if (isset($ev['obi']) && $ev['obi'] !== null) {
                $domByBar[$bKey]['obi'] = (float) $ev['obi'];
            }
        }

        $totalVol = array_sum(array_column($candles, 'volume'));
        $avgVol = max(1, $totalVol / $n);
        $hits = [];

        foreach ($candles as $i => $c) {
            $dom = $domByBar[$c['time']] ?? null;
            if (!$dom || ($dom['iceberg'] <= 0 && $dom['reload'] <= 0)) {
                continue;
            }

            $vol = (int) ($c['volume'] ?? 0);
            $delta = (int) ($c['delta'] ?? 0);
            $relVol = $vol / $avgVol;
            $deltaPct = $vol > 0 ? ($delta / $vol) * 100 : 0.0;
            $priceChg = (float) $c['close'] - (float) $c['open'];

            if ($relVol < 1.2 || abs($deltaPct) < 30) {
                continue;
            }

            $side = null;
            $stalledInBar = false;
            $stalledAfter = false;

            if ($delta < 0) {
                $stalledInBar = $priceChg >= -($step * 0.5);
                $nextBars = array_slice($candles, $i + 1, 2);
                if (!empty($nextBars)) {
                    $minNextLow = min(array_column($nextBars, 'low'));
                    $stalledAfter = $minNextLow >= ((float) $c['low'] - ($step * 0.25));
                }
                if ($stalledInBar || $stalledAfter) {
                    $side = 'BULL'; // Aggressive sellers absorbed by resting buy limits
                }
            } elseif ($delta > 0) {
                $stalledInBar = $priceChg <= ($step * 0.5);
                $nextBars = array_slice($candles, $i + 1, 2);
                if (!empty($nextBars)) {
                    $maxNextHigh = max(array_column($nextBars, 'high'));
                    $stalledAfter = $maxNextHigh <= ((float) $c['high'] + ($step * 0.25));
                }
                if ($stalledInBar || $stalledAfter) {
                    $side = 'BEAR'; // Aggressive buyers absorbed by resting sell limits
                }
            }

            if (!$side) {
                continue;
            }

            $defenseCnt = $dom['iceberg'] + $dom['reload'];
            $hits[] = [
                'time'          => $c['time'],
                'price'         => $side === 'BULL' ? (float) $c['low'] : (float) $c['high'],
                'close'         => (float) $c['close'],
                'side'          => $side,
                'delta'         => $delta,
                'delta_pct'     => round($deltaPct, 1),
                'volume'        => $vol,
                'rel_vol'       => round($relVol, 1),
                'iceberg'       => $dom['iceberg'],
                'reload'        => $dom['reload'],
                'max_ice_pct'   => $dom['max_ice_pct'],
                'obi'           => $dom['obi'],
                'stalled_after' => $stalledAfter,
                'reason'        => $side === 'BULL'
                    ? sprintf('Market selling (Δ %s, %.0f%%) absorbed by %dx DOM30 iceberg/reload; price stalled%s.', number_format($delta), $deltaPct, $defenseCnt, $stalledAfter ? ' (held next 1-2 bars)' : '')
                    : sprintf('Market buying (Δ +%s, +%.0f%%) absorbed by %dx DOM30 iceberg/reload; price stalled%s.', number_format($delta), $deltaPct, $defenseCnt, $stalledAfter ? ' (held next 1-2 bars)' : ''),
            ];
        }

        return $hits;
    }

    /**
     * Lightweight endpoint for MTF v2 to check LIMIT ABSORPTION candles on any chart timeframe.
     */
    public function limitAbsorptionAlerts(Request $request): JsonResponse
    {
        $subReq = Request::create('/api/volume-delta-profile/data', 'GET', [
            'date'   => $request->input('date', Carbon::now('Asia/Kolkata')->toDateString()),
            'symbol' => $request->input('symbol', 'NIFTY'),
            'tf'     => $request->input('tf', '5m'),
            'step'   => $request->input('step', 5),
        ]);
        $data = $this->getData($subReq)->getData(true);
        $hits = $data['limit_absorptions'] ?? [];

        return response()->json([
            'ok'         => true,
            'date'       => $data['date'] ?? null,
            'symbol'     => $data['symbol'] ?? 'NIFTY',
            'tf'         => $data['tf'] ?? '5m',
            'instrument' => $data['instrument'] ?? null,
            'count'      => count($hits),
            'latest'     => !empty($hits) ? end($hits) : null,
            'alerts'     => array_reverse($hits),
        ]);
    }

    /**
     * Global Daemon Health Check API for Emergency Siren & Auto-Failover.
     * Checks both NIFTY & BANKNIFTY headless daemon liveness AND whether data (LTP/VTT) is actually moving.
     */
    public function daemonHealth(): JsonResponse
    {
        $now = Carbon::now('Asia/Kolkata');
        $today = $now->toDateString();
        $dow = (int) $now->dayOfWeek; // 0=Sun, 6=Sat
        $mins = ($now->hour * 60) + $now->minute;
        $isWeekday = ($dow >= 1 && $dow <= 5);

        // Check real NSE trading calendar (handles weekends AND weekday market holidays)
        $hasWorkingDaysTable = Schema::hasTable('nse_working_days');
        $isTodayInCalendar = $hasWorkingDaysTable
            ? DB::table('nse_working_days')->where('working_date', $today)->exists()
            : $isWeekday;
        $isTradingDay = $isWeekday && $isTodayInCalendar;
        $isMarketHoliday = !$isTradingDay;
        $isMarketHours = $isTradingDay && ($mins >= (9 * 60 + 16) && $mins <= (15 * 60 + 26));

        $result = [];
        $anyStale = false;

        foreach (['NIFTY', 'BANKNIFTY'] as $sym) {
            $lastTickAt = null;
            $lastTickTime = null;
            $tickAgeSec = null;
            $domAgeSec = null;
            $isFrozen = false;
            $instrument = null;
            $lastLtp = null;

            if (Schema::hasTable('order_flow_traded_volumes')) {
                $tRow = DB::table('order_flow_traded_volumes')
                    ->where('trade_date', $today)
                    ->where('symbol', $sym)
                    ->where('source', 'HEADLESS_DAEMON')
                    ->orderByDesc('id')
                    ->first(['trade_time', 'instrument', 'price', 'created_at']);

                if ($tRow) {
                    $lastTickTime = substr((string) $tRow->trade_time, 0, 8);
                    $instrument = $tRow->instrument ?: null;
                    $lastLtp = (float) $tRow->price;
                    $tickCarbon = Carbon::createFromFormat('Y-m-d H:i:s', "{$today} {$lastTickTime}", 'Asia/Kolkata');
                    $tickAgeSec = max(0, (int) $tickCarbon->diffInSeconds($now, false));
                }
            }

            if (Schema::hasTable('order_flow_dom_snapshots_1m')) {
                $recentDom = DB::table('order_flow_dom_snapshots_1m')
                    ->where('trade_date', $today)
                    ->where('symbol', $sym)
                    ->where('source', 'HEADLESS_DAEMON')
                    ->orderByDesc('minute_time')
                    ->limit(3)
                    ->get(['minute_time', 'ltp', 'vtt', 'oi', 'instrument', 'updated_at']);

                if ($recentDom->isNotEmpty()) {
                    $latest = $recentDom->first();
                    $instrument = $instrument ?: ($latest->instrument ?: null);
                    $lastLtp = $lastLtp ?? (float) $latest->ltp;
                    if (!empty($latest->updated_at)) {
                        $uCarbon = Carbon::parse((string) $latest->updated_at, 'Asia/Kolkata');
                        $domAgeSec = max(0, (int) $uCarbon->diffInSeconds($now, false));
                    }

                    // Detect frozen data: 3 consecutive 1m snapshots with identical VTT and identical LTP
                    if ($recentDom->count() >= 3) {
                        $vtts = $recentDom->pluck('vtt')->unique()->count();
                        $ltps = $recentDom->pluck('ltp')->unique()->count();
                        if ($vtts === 1 && $ltps === 1) {
                            $isFrozen = true;
                        }
                    }
                }
            }

            $staleThreshold = ($sym === 'BANKNIFTY') ? 240 : 90;
            $domIsFresh = ($domAgeSec !== null && $domAgeSec < 120);
            $effectiveAge = ($sym === 'BANKNIFTY' && $domIsFresh && $tickAgeSec !== null)
                ? min($tickAgeSec, $domAgeSec)
                : ($tickAgeSec !== null ? $tickAgeSec : $domAgeSec);
            $frozenAlert = ($sym === 'BANKNIFTY') ? ($isFrozen && !$domIsFresh) : $isFrozen;
            $stale = $isMarketHours && (
                $effectiveAge === null
                || $effectiveAge >= $staleThreshold
                || $frozenAlert
            );

            if ($stale) {
                $anyStale = true;
            }

            $statusStr = $isMarketHoliday ? 'MARKET_HOLIDAY' : (!$isMarketHours ? 'MARKET_CLOSED' : ($stale ? ($isFrozen ? 'FROZEN' : 'STALE') : 'HEALTHY'));

            // Record operational downtime / recovery into system_status_incidents (NEVER unified_alert_logs)
            if ($isMarketHours && !$isMarketHoliday) {
                $compKey = "DAEMON_{$sym}";
                if ($stale) {
                    $ageDesc = $tickAgeSec !== null ? "tickAge={$tickAgeSec}s" : ($domAgeSec !== null ? "domAge={$domAgeSec}s" : 'no ticks yet');
                    $reason = $isFrozen
                        ? "FROZEN — 3 consecutive 1m DOM snapshots had identical LTP/VTT ({$ageDesc})"
                        : "STALE — no fresh {$sym} daemon tick ({$ageDesc})";
                    $details = "last_tick=" . ($lastTickTime ?: 'n/a')
                        . ", ltp=" . ($lastLtp !== null ? number_format($lastLtp, 1, '.', '') : 'n/a')
                        . ($instrument ? ", inst={$instrument}" : '');
                    \App\Models\SystemStatusIncident::openOrUpdate($compKey, 'DAEMON', 'CRITICAL', $reason, $details);
                } else {
                    \App\Models\SystemStatusIncident::resolveIfOpen(
                        $compKey,
                        "Recovered: last_tick=" . ($lastTickTime ?: 'n/a') . ", ltp=" . ($lastLtp !== null ? number_format($lastLtp, 1, '.', '') : 'n/a')
                    );
                }
            }

            $result[$sym] = [
                'symbol'         => $sym,
                'instrument'     => $instrument,
                'last_tick_time' => $lastTickTime,
                'tick_age_sec'   => $tickAgeSec,
                'dom_age_sec'    => $domAgeSec,
                'last_ltp'       => $lastLtp,
                'is_frozen'      => $isFrozen,
                'is_stale'       => $stale,
                'status'         => $statusStr,
            ];
        }

        return response()->json([
            'ok'                => true,
            'checked_at'        => $now->format('H:i:s'),
            'is_trading_day'    => $isTradingDay,
            'is_market_holiday' => $isMarketHoliday,
            'is_market_hours'   => $isMarketHours,
            'any_stale'         => $anyStale,
            'daemons'           => $result,
        ]);
    }

    /**
     * Compact Futures Flow endpoint for the NIFTY MTF v2 sidebar card (sits directly under OPTIONS FLOW).
     * Mirrors BUY/SELL %, Tug-of-War, Delta, CVD, OBI, and Futures OI Buildup from clean daemon data.
     */
    public function futuresFlow(Request $request): JsonResponse
    {
        $todayStr = Carbon::now('Asia/Kolkata')->toDateString();
        $date = (string) $request->input('date', $todayStr);
        $symbol = strtoupper((string) $request->input('symbol', 'NIFTY'));
        if (!in_array($symbol, ['NIFTY', 'BANKNIFTY'], true)) {
            $symbol = 'NIFTY';
        }
        $tfRaw = strtolower((string) $request->input('tf', '5m'));
        $tfMin = (int) preg_replace('/[^0-9]/', '', $tfRaw);
        if (!in_array($tfMin, [1, 3, 5, 15, 30, 60], true)) {
            $tfMin = 5;
        }
        $asOfRaw = trim((string) $request->input('time', ''));
        $asOfMins = null;
        if (preg_match('/^(\d{1,2}):(\d{2})/', $asOfRaw, $m)) {
            $asOfMins = ((int) $m[1] * 60) + (int) $m[2];
        }

        if (!Schema::hasTable('order_flow_traded_volumes')) {
            return response()->json(['ok' => false, 'has_data' => false]);
        }

        $primaryInstrument = DB::table('order_flow_traded_volumes')
            ->where('trade_date', $date)
            ->where('symbol', $symbol)
            ->whereNotNull('instrument')
            ->where('instrument', '!=', '')
            ->select('instrument', DB::raw('COUNT(*) as cnt'))
            ->groupBy('instrument')
            ->orderByDesc('cnt')
            ->value('instrument');

        $q = DB::table('order_flow_traded_volumes')
            ->where('trade_date', $date)
            ->where('symbol', $symbol)
            ->where('quantity', '<=', 50000);
        if ($primaryInstrument) {
            $q->where('instrument', $primaryInstrument);
        }
        $ticks = $q->orderBy('trade_time')->orderBy('id')->get(['trade_time', 'side', 'price', 'quantity']);

        if ($ticks->isEmpty()) {
            return response()->json([
                'ok'       => true,
                'has_data' => false,
                'date'     => $date,
                'symbol'   => $symbol,
            ]);
        }

        $openMins = 9 * 60 + 15;
        $buckets = [];
        $cvd = 0;
        $effectiveEndMins = $asOfMins !== null ? ($asOfMins + max(0, $tfMin - 1)) : null;

        foreach ($ticks as $t) {
            $p = explode(':', substr((string) $t->trade_time, 0, 5));
            if (count($p) < 2) {
                continue;
            }
            $mm = ((int) $p[0] * 60) + (int) $p[1];
            if ($effectiveEndMins !== null && $mm > $effectiveEndMins) {
                continue;
            }
            $qty = (int) $t->quantity;
            $price = (float) $t->price;
            $isAsk = strtoupper((string) $t->side) === 'ASK';
            $cvd += $isAsk ? $qty : -$qty;

            $bm = ($mm >= $openMins && $tfMin > 1)
                ? $openMins + (int) (floor(($mm - $openMins) / $tfMin) * $tfMin)
                : (int) (floor($mm / $tfMin) * $tfMin);
            if (!isset($buckets[$bm])) {
                $buckets[$bm] = [
                    'time'     => sprintf('%02d:%02d', intdiv($bm, 60), $bm % 60),
                    'open'     => $price,
                    'close'    => $price,
                    'buy_qty'  => 0,
                    'sell_qty' => 0,
                    'vol'      => 0,
                    'delta'    => 0,
                ];
            } else {
                $buckets[$bm]['close'] = $price;
            }
            $buckets[$bm]['vol'] += $qty;
            if ($isAsk) {
                $buckets[$bm]['buy_qty'] += $qty;
                $buckets[$bm]['delta'] += $qty;
            } else {
                $buckets[$bm]['sell_qty'] += $qty;
                $buckets[$bm]['delta'] -= $qty;
            }
        }

        if (empty($buckets)) {
            return response()->json(['ok' => true, 'has_data' => false, 'date' => $date, 'symbol' => $symbol]);
        }

        ksort($buckets);
        $list = array_values($buckets);
        $cur = $list[count($list) - 1];
        $prev = count($list) >= 2 ? $list[count($list) - 2] : null;

        $buyPct = $cur['vol'] > 0 ? (int) round(($cur['buy_qty'] / $cur['vol']) * 100) : 50;
        $sellPct = $cur['vol'] > 0 ? (100 - $buyPct) : 50;
        $prevBuyPct = ($prev && $prev['vol'] > 0) ? (int) round(($prev['buy_qty'] / $prev['vol']) * 100) : 50;
        $prevSellPct = ($prev && $prev['vol'] > 0) ? (100 - $prevBuyPct) : 50;

        // Fetch latest OBI & Futures OI from order_flow_dom_snapshots_1m
        $obi = null;
        $futOi = $this->fetchFuturesOiSummary($symbol, $date, $effectiveEndMins, null, array_map(fn ($b) => ['open' => $b['open'], 'close' => $b['close']], $list));
        if (Schema::hasTable('order_flow_dom_snapshots_1m')) {
            $domQ = DB::table('order_flow_dom_snapshots_1m')
                ->where('symbol', $symbol)
                ->where('trade_date', $date);
            if ((clone $domQ)->where('source', 'HEADLESS_DAEMON')->exists()) {
                $domQ->where('source', 'HEADLESS_DAEMON');
            }
            if ($effectiveEndMins !== null) {
                $endStr = sprintf('%02d:%02d', intdiv($effectiveEndMins, 60), $effectiveEndMins % 60);
                $domQ->where('minute_time', '<=', $endStr);
            }
            $obiVal = $domQ->orderByDesc('minute_time')->value('obi_ratio');
            if ($obiVal !== null) {
                $obi = round((float) $obiVal, 2);
            }
        }

        $verdict = '⚖️ Balanced Futures Flow';
        $bias = 'NEUTRAL';
        if ($buyPct >= 62) {
            $verdict = '🟢 Aggressive Futures Buying';
            $bias = 'BULL';
        } elseif ($sellPct >= 62) {
            $verdict = '🔴 Aggressive Futures Selling';
            $bias = 'BEAR';
        } elseif ($buyPct >= 55) {
            $verdict = '↗ Slight Futures Buy Edge';
            $bias = 'BULL';
        } elseif ($sellPct >= 55) {
            $verdict = '↘ Slight Futures Sell Edge';
            $bias = 'BEAR';
        }

        return response()->json([
            'ok'             => true,
            'has_data'       => true,
            'date'           => $date,
            'symbol'         => $symbol,
            'instrument'     => $primaryInstrument ?: "{$symbol} FUT",
            'tf'             => "{$tfMin}m",
            'bar_time'       => $cur['time'],
            'buy_qty'        => $cur['buy_qty'],
            'sell_qty'       => $cur['sell_qty'],
            'total_vol'      => $cur['vol'],
            'buy_pct'        => $buyPct,
            'sell_pct'       => $sellPct,
            'prev_buy_pct'   => $prevBuyPct,
            'prev_sell_pct'  => $prevSellPct,
            'buy_pct_delta'  => $buyPct - $prevBuyPct,
            'sell_pct_delta' => $sellPct - $prevSellPct,
            'net_delta'      => $cur['delta'],
            'cvd'            => $cvd,
            'obi'            => $obi,
            'futures_oi'     => $futOi,
            'bias'           => $bias,
            'verdict'        => $verdict,
        ]);
    }

    /**
     * Compact Futures Open Interest (OI) & Buildup summary from order_flow_dom_snapshots_1m.
     */
    private function fetchFuturesOiSummary(string $symbol, string $date, ?int $effectiveEndMins, ?int $cutoffMins, array $candles): ?array
    {
        if (!Schema::hasTable('order_flow_dom_snapshots_1m') || !Schema::hasColumn('order_flow_dom_snapshots_1m', 'oi')) {
            return null;
        }

        try {
            $q = DB::table('order_flow_dom_snapshots_1m')
                ->where('symbol', $symbol)
                ->where('trade_date', $date)
                ->whereNotNull('oi')
                ->where('oi', '>', 0);

            if ((clone $q)->where('source', 'HEADLESS_DAEMON')->exists()) {
                $q->where('source', 'HEADLESS_DAEMON');
            }

            $rows = $q->orderBy('minute_time')->get(['minute_time', 'ltp', 'oi', 'min_oi_delta']);
            $filtered = [];
            foreach ($rows as $r) {
                $mt = substr((string) $r->minute_time, 0, 5);
                $p = explode(':', $mt);
                if (count($p) < 2) {
                    continue;
                }
                $mm = ((int) $p[0] * 60) + (int) $p[1];
                if ($effectiveEndMins !== null && $mm > $effectiveEndMins) {
                    continue;
                }
                if ($cutoffMins !== null && $mm < $cutoffMins) {
                    continue;
                }
                $filtered[] = $r;
            }

            if (empty($filtered)) {
                return null;
            }

            $first = $filtered[0];
            $last = $filtered[count($filtered) - 1];
            $openOi = (int) $first->oi;
            $latestOi = (int) $last->oi;
            $oiChange = $latestOi - $openOi;
            $oiChangePct = $openOi > 0 ? round(($oiChange / $openOi) * 100, 2) : 0.0;

            $priceChg = 0.0;
            if (!empty($candles)) {
                $priceChg = (float) end($candles)['close'] - (float) $candles[0]['open'];
            } else {
                $priceChg = (float) $last->ltp - (float) $first->ltp;
            }

            $buildup = 'NEUTRAL';
            if ($priceChg > 0 && $oiChange > 0) {
                $buildup = 'LONG BUILDUP';
            } elseif ($priceChg < 0 && $oiChange > 0) {
                $buildup = 'SHORT BUILDUP';
            } elseif ($priceChg > 0 && $oiChange < 0) {
                $buildup = 'SHORT COVERING';
            } elseif ($priceChg < 0 && $oiChange < 0) {
                $buildup = 'LONG UNWINDING';
            }

            return [
                'open_oi'       => $openOi,
                'latest_oi'     => $latestOi,
                'oi_change'     => $oiChange,
                'oi_change_pct' => $oiChangePct,
                'last_min_doi'  => $last->min_oi_delta !== null ? (int) $last->min_oi_delta : 0,
                'buildup'       => $buildup,
                'as_of'         => substr((string) $last->minute_time, 0, 5),
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Detect per-candle Absorption, Exhaustion, and Big Trade Bubble markers for the chart canvas.
     */
    private function detectCandleFlowMarkers(array $candles, array $zones, float $step): array
    {
        $n = count($candles);
        if ($n < 3) {
            return ['absorptions' => [], 'exhaustions' => [], 'bubbles' => []];
        }

        $totalVol = array_sum(array_column($candles, 'volume'));
        $avgVol = max(1, $totalVol / $n);
        $absorptions = [];
        $exhaustions = [];
        $bubbles = [];

        foreach ($candles as $i => $c) {
            $vol = (int) ($c['volume'] ?? 0);
            $delta = (int) ($c['delta'] ?? 0);
            $deltaPct = $vol > 0 ? ($delta / $vol) * 100 : 0.0;
            $priceChg = (float) $c['close'] - (float) $c['open'];
            $range = (float) $c['high'] - (float) $c['low'];
            $relVol = $vol / $avgVol;

            // Big Trade Bubbles: high-volume candles >= 2.1x session average
            if ($relVol >= 2.1 && $vol > 0) {
                $bubbles[] = [
                    'time'    => $c['time'],
                    'price'   => (float) $c['close'],
                    'volume'  => $vol,
                    'delta'   => $delta,
                    'rel_vol' => round($relVol, 1),
                    'side'    => $delta >= 0 ? 'BUY' : 'SELL',
                ];
            }

            // Absorption: heavy delta opposite to price close on elevated volume
            if ($relVol >= 1.25 && abs($deltaPct) >= 30) {
                if ($delta < 0 && $priceChg >= -($step * 0.25)) {
                    $absorptions[] = [
                        'time'  => $c['time'],
                        'price' => (float) $c['low'],
                        'side'  => 'BULL', // sellers absorbed by buyers
                        'delta' => $delta,
                        'vol'   => $vol,
                    ];
                } elseif ($delta > 0 && $priceChg <= ($step * 0.25)) {
                    $absorptions[] = [
                        'time'  => $c['time'],
                        'price' => (float) $c['high'],
                        'side'  => 'BEAR', // buyers absorbed by sellers
                        'delta' => $delta,
                        'vol'   => $vol,
                    ];
                }
            }

            // Exhaustion: extended wick / extreme move vs previous 2 bars with volume spike & weak close
            if ($i >= 2 && $relVol >= 1.5 && $range > 0) {
                $prevHigh = max($candles[$i - 1]['high'], $candles[$i - 2]['high']);
                $prevLow = min($candles[$i - 1]['low'], $candles[$i - 2]['low']);
                $upperWick = (float) $c['high'] - max((float) $c['open'], (float) $c['close']);
                $lowerWick = min((float) $c['open'], (float) $c['close']) - (float) $c['low'];

                if ((float) $c['high'] > $prevHigh && ($upperWick / $range) >= 0.45 && $delta >= 0) {
                    $exhaustions[] = [
                        'time'  => $c['time'],
                        'price' => (float) $c['high'],
                        'side'  => 'TOP', // buying exhaustion
                        'delta' => $delta,
                    ];
                } elseif ((float) $c['low'] < $prevLow && ($lowerWick / $range) >= 0.45 && $delta <= 0) {
                    $exhaustions[] = [
                        'time'  => $c['time'],
                        'price' => (float) $c['low'],
                        'side'  => 'BOT', // selling exhaustion
                        'delta' => $delta,
                    ];
                }
            }
        }

        // Cap bubbles to strongest 25 so the chart stays crisp and readable
        if (count($bubbles) > 25) {
            usort($bubbles, fn ($a, $b) => $b['volume'] <=> $a['volume']);
            $bubbles = array_slice($bubbles, 0, 25);
        }

        return [
            'absorptions' => $absorptions,
            'exhaustions' => $exhaustions,
            'bubbles'     => $bubbles,
        ];
    }

    /**
     * Build a live 3-box narrative (PAST / CURRENT / FUTURE) plus Orange↔Gray HVN shift detection.
     * Compares the earlier half of the active session against the current profile so it works
     * immediately on load and step-by-step in Backtest Replay.
     */
    private function buildVolumeDeltaStory(array $candles, array $profileRows, array $zones, ?array $valueArea, ?float $pocPrice, float $step): ?array
    {
        if (empty($candles) || empty($profileRows) || $pocPrice === null) {
            return null;
        }

        $n = count($candles);
        $last = $candles[$n - 1];
        $ltp = (float) $last['close'];
        $decimals = ($step == floor($step)) ? 0 : 1;

        // Compute earlier session profile (excluding last ~20% of candles, min 1 bar) to detect Orange↔Gray & POC shifts
        $splitIdx = max(1, min($n - 1, (int) floor($n * 0.72)));
        $pastBuckets = [];
        $pastVolMax = 0;
        $pastPoc = null;

        foreach (array_slice($candles, 0, $splitIdx) as $c) {
            $bp = round(((float) $c['close']) / $step) * $step;
            $k = number_format($bp, $decimals, '.', '');
            if (!isset($pastBuckets[$k])) {
                $pastBuckets[$k] = ['price' => (float) $bp, 'volume' => 0, 'delta' => 0];
            }
            $pastBuckets[$k]['volume'] += (int) $c['volume'];
            $pastBuckets[$k]['delta'] += (int) $c['delta'];
        }
        foreach ($pastBuckets as $b) {
            if ($b['volume'] > $pastVolMax) {
                $pastVolMax = $b['volume'];
                $pastPoc = $b['price'];
            }
        }
        $pastHvnTh = $pastVolMax * 0.55;
        $fadedToGray = [];
        $turnedOrange = [];

        foreach ($profileRows as $r) {
            $k = number_format($r['price'], $decimals, '.', '');
            $wasHvn = isset($pastBuckets[$k]) && $pastVolMax > 0 && $pastBuckets[$k]['volume'] >= $pastHvnTh;
            $isHvn = !empty($r['is_hvn']);
            if ($wasHvn && !$isHvn) {
                $fadedToGray[] = $r['price'];
            } elseif (!$wasHvn && $isHvn && $n >= 6) {
                $turnedOrange[] = $r['price'];
            }
        }

        // Lookup POC delta & decide whether POC acts as Support, Resistance, or Battle
        $pocRow = null;
        foreach ($profileRows as $r) {
            if ($r['price'] == $pocPrice) {
                $pocRow = $r;
                break;
            }
        }
        $pocDelta = (int) ($pocRow['delta'] ?? 0);
        $pocVol = (int) ($pocRow['volume'] ?? 0);
        $pocRole = 'BATTLE / COIL';
        if ($ltp > $pocPrice + ($step * 0.6)) {
            $pocRole = 'SUPPORT';
        } elseif ($ltp < $pocPrice - ($step * 0.6)) {
            $pocRole = 'RESISTANCE';
        }

        $recentSlice = array_slice($candles, max(0, $n - 6));
        $recentDelta = array_sum(array_column($recentSlice, 'delta'));
        $recentVol = max(1, array_sum(array_column($recentSlice, 'volume')));
        $recentDeltaPct = round((abs($recentDelta) / $recentVol) * 100, 1);
        $recentChg = round((float) end($recentSlice)['close'] - (float) $recentSlice[0]['open'], 1);

        $pocMoved = ($pastPoc !== null && abs($pocPrice - $pastPoc) >= $step);
        $pocShiftDir = $pocMoved ? ($pocPrice > $pastPoc ? 'UP' : 'DOWN') : 'HELD';

        // Compute dynamic 0-100% strength meters for PAST / CURRENT / FUTURE
        $avgLvlVol = max(1, array_sum(array_column($profileRows, 'volume')) / max(1, count($profileRows)));
        $pocDominance = min(1.0, ($pocVol / $avgLvlVol) / 3.5);
        $rotationCount = count($fadedToGray) + count($turnedOrange);
        $pastPct = (int) round(min(98, max(25,
            ($pocDominance * 45)
            + ($pocMoved ? min(30, (abs($pocPrice - $pastPoc) / max(1, $step)) * 6) : 10)
            + min(23, $rotationCount * 4)
        )));

        $curAligned = ($pocRole === 'SUPPORT' && $recentDelta > 0) || ($pocRole === 'RESISTANCE' && $recentDelta < 0);
        $pocDeltaRatio = $pocVol > 0 ? min(1.0, abs($pocDelta) / $pocVol) : 0;
        $curPct = (int) round(min(98, max(20,
            min(55, $recentDeltaPct * 1.35)
            + ($curAligned ? 25 : ($pocRole === 'BATTLE / COIL' ? 8 : 5))
            + ($pocDeltaRatio * 18)
        )));
        $pocShiftText = $pocMoved
            ? sprintf('POC migrated %s from %s → %s.', $pocShiftDir, number_format($pastPoc, 0), number_format($pocPrice, 0))
            : sprintf('POC held steady around %s.', number_format($pocPrice, 0));

        // 1. PAST box
        $pastLines = [$pocShiftText];
        if (!empty($fadedToGray)) {
            sort($fadedToGray);
            $pastLines[] = sprintf(
                'Faded Orange → Gray: %s (older zone lost relative dominance).',
                implode(', ', array_map(fn ($p) => number_format($p, 0), array_slice($fadedToGray, 0, 4)))
            );
        }
        if (!empty($turnedOrange)) {
            sort($turnedOrange);
            $pastLines[] = sprintf(
                'New Orange Nodes: %s (fresh volume piled in).',
                implode(', ', array_map(fn ($p) => number_format($p, 0), array_slice($turnedOrange, 0, 4)))
            );
        }
        if (empty($fadedToGray) && empty($turnedOrange)) {
            $pastLines[] = 'No major Orange ↔ Gray rotation yet — volume stayed clustered at existing nodes.';
        }

        // 2. CURRENT box
        $curRoleText = sprintf(
            'POC %s is currently acting as %s (LTP %s, POC Δ %s%s).',
            number_format($pocPrice, 0),
            $pocRole,
            number_format($ltp, 1),
            $pocDelta >= 0 ? '+' : '',
            number_format($pocDelta)
        );
        $curFlowText = $recentDelta > 0
            ? sprintf('Recent 6-bar flow is BUY-leaning (Δ +%s, price %s%.1f pts).', number_format($recentDelta), $recentChg >= 0 ? '+' : '', $recentChg)
            : sprintf('Recent 6-bar flow is SELL-leaning (Δ %s, price %s%.1f pts).', number_format($recentDelta), $recentChg >= 0 ? '+' : '', $recentChg);
        if (abs($pocPrice - $ltp) <= $step * 1.5 && $pocVol > 0) {
            $curFlowText .= ' Tight battle/coiling right at POC.';
        }

        // 3. FUTURE box (conditional roadmap — no blind guessing)
        $vah = $valueArea['vah'] ?? ($zones[0]['band_high'] ?? $pocPrice + $step * 3);
        $val = $valueArea['val'] ?? ($zones[0]['band_low'] ?? $pocPrice - $step * 3);
        $bullTrig = round(max($pocPrice + $step, $ltp + $step), 0);
        $bearTrig = round(min($val, $pocPrice - $step), 0);

        $futBias = 'COIL / WAIT';
        if ($ltp > $pocPrice + $step && $recentDelta > 0) {
            $futBias = 'BULLISH LEAN';
        } elseif ($ltp < $pocPrice - $step && $recentDelta < 0) {
            $futBias = 'BEARISH LEAN';
        }

        // Future conviction meter (0-100%): Price vs POC + 6-bar Delta + POC Shift + Room to VAH/VAL
        $futScore = 0;
        if (str_contains($futBias, 'BULL') || str_contains($futBias, 'BEAR')) {
            $futScore += 30;
        } else {
            $futScore += 12;
        }
        $futScore += min(35, $recentDeltaPct * 0.9);
        $shiftAgrees = ($futBias === 'BULLISH LEAN' && $pocShiftDir === 'UP') || ($futBias === 'BEARISH LEAN' && $pocShiftDir === 'DOWN');
        $futScore += $shiftAgrees ? 20 : ($pocShiftDir === 'HELD' ? 10 : 5);
        $hasRoom = ($futBias === 'BULLISH LEAN' && $ltp < $vah - $step) || ($futBias === 'BEARISH LEAN' && $ltp > $val + $step);
        if ($hasRoom) {
            $futScore += 13;
        }
        $futPct = (int) round(min(98, max(20, $futScore)));

        $bullPath = sprintf(
            'If close holds above %s with +Δ → targets %s (VAH).',
            number_format($bullTrig, 0),
            number_format($vah, 0)
        );
        $bearPath = sprintf(
            'If close breaks below %s with -Δ → sellers take control / fast move down.',
            number_format($bearTrig, 0)
        );

        return [
            'past' => [
                'title'          => 'PAST • What Happened',
                'poc_shift'      => $pocShiftDir,
                'past_poc'       => $pastPoc,
                'faded_to_gray'  => array_values($fadedToGray),
                'turned_orange'  => array_values($turnedOrange),
                'strength_pct'   => $pastPct,
                'summary'        => implode(' ', $pastLines),
            ],
            'current' => [
                'title'        => 'CURRENT • What Is Happening',
                'poc_role'     => $pocRole,
                'poc_delta'    => $pocDelta,
                'rec_delta'    => $recentDelta,
                'strength_pct' => $curPct,
                'summary'      => $curRoleText . ' ' . $curFlowText,
            ],
            'future' => [
                'title'        => 'FUTURE • What May Happen',
                'bias'         => $futBias,
                'bull_path'    => $bullPath,
                'bear_path'    => $bearPath,
                'strength_pct' => $futPct,
                'summary'      => $bullPath . ' | ' . $bearPath,
            ],
            'shift_alert' => ($pocMoved || !empty($turnedOrange) || !empty($fadedToGray)) ? [
                'key'     => sprintf('SHIFT|%s|%s|%d|%d', (string) $pocPrice, (string) $pastPoc, count($turnedOrange), count($fadedToGray)),
                'title'   => $pocMoved ? "POC SHIFTED {$pocShiftDir}: {$pastPoc} → {$pocPrice}" : 'HVN ROTATION (Orange ↔ Gray)',
                'detail'  => implode(' ', $pastLines),
                'is_bull' => $pocShiftDir === 'UP' || ($recentDelta >= 0 && $ltp >= $pocPrice),
            ] : null,
        ];
    }

    /**
     * Evaluate forward 30m (next 6 5-minute bars) outcome of every A+ high-quality setup.
     * Mutates each A+ entry in $commentary to attach `outcome`.
     */
    private function evaluateHighQualityOutcomes(array &$commentary, array $comm5mBuckets): array
    {
        $ordered = array_values($comm5mBuckets);
        $indexByTime = [];
        foreach ($ordered as $idx => $b) {
            $indexByTime[$b['time']] = $idx;
        }

        $total = 0;
        $wins = 0;
        $losses = 0;
        $open = 0;
        $mfeList = [];
        $maeList = [];

        foreach ($commentary as &$row) {
            $row['outcome'] = null;
            if (empty($row['is_high_quality'])) {
                continue;
            }
            $total++;
            $idx = $indexByTime[$row['time']] ?? null;
            if ($idx === null || $idx >= count($ordered) - 1) {
                $open++;
                $row['outcome'] = ['status' => 'OPEN', 'mfe' => 0, 'mae' => 0, 'end_pts' => 0];
                continue;
            }

            $entry = (float) $row['close'];
            $dir = $row['quality_direction'];
            $future = array_slice($ordered, $idx + 1, 6); // next 30m

            $mfe = 0.0;
            $mae = 0.0;
            foreach ($future as $fb) {
                if ($dir === 'LONG') {
                    $mfe = max($mfe, (float) $fb['high'] - $entry);
                    $mae = min($mae, (float) $fb['low'] - $entry);
                } else {
                    $mfe = max($mfe, $entry - (float) $fb['low']);
                    $mae = min($mae, $entry - (float) $fb['high']);
                }
            }
            $lastClose = (float) end($future)['close'];
            $endPts = $dir === 'LONG' ? ($lastClose - $entry) : ($entry - $lastClose);
            $mfe = round($mfe, 1);
            $mae = round($mae, 1);
            $endPts = round($endPts, 1);

            // Win if favorable excursion >= +15 pts OR closed positive after 30m while beating MAE
            $status = ($mfe >= 15 || $endPts > 0) ? 'WIN' : 'LOSS';
            if ($status === 'WIN') {
                $wins++;
            } else {
                $losses++;
            }
            $mfeList[] = $mfe;
            $maeList[] = $mae;

            $row['outcome'] = [
                'status'  => $status,
                'mfe'     => $mfe,
                'mae'     => $mae,
                'end_pts' => $endPts,
                'bars'    => count($future),
            ];
        }
        unset($row);

        $closed = $wins + $losses;
        return [
            'total'        => $total,
            'closed'       => $closed,
            'wins'         => $wins,
            'losses'       => $losses,
            'open'         => $open,
            'win_rate_pct' => $closed > 0 ? round(($wins / $closed) * 100, 1) : 0.0,
            'avg_mfe'      => !empty($mfeList) ? round(array_sum($mfeList) / count($mfeList), 1) : 0.0,
            'avg_mae'      => !empty($maeList) ? round(array_sum($maeList) / count($maeList), 1) : 0.0,
        ];
    }
}
