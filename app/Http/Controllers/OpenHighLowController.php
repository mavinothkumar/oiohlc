<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OpenHighLowController extends Controller
{
    public function index(Request $request): View
    {
        $requestedDate = $request->input('date');
        $payload = $this->buildMonitorPayload($requestedDate);

        return view('open-high-low.index', $payload);
    }

    public function getData(Request $request): JsonResponse
    {
        $requestedDate = $request->input('date');
        return response()->json($this->buildMonitorPayload($requestedDate));
    }

    private function buildMonitorPayload(?string $requestedDate): array
    {
        $today = Carbon::now('Asia/Kolkata')->toDateString();
        $date = $requestedDate ?: $today;

        // If no date explicitly requested and today has no 09:15 NIFTY data yet, fall back to latest available live date
        if (!$requestedDate) {
            $hasToday = DB::table('ohlc_5m_quotes')
                ->where('trading_symbol', 'Nifty 50')
                ->where('instrument_type', 'INDEX')
                ->whereBetween('ts_at', ["$today 09:15:00", "$today 15:30:00"])
                ->exists();

            if (!$hasToday) {
                $hasToday = DB::table('ohlc_quotes')
                    ->where('trading_symbol', 'Nifty 50')
                    ->where('instrument_type', 'INDEX')
                    ->whereBetween('ts_at', ["$today 09:15:00", "$today 15:30:00"])
                    ->exists();
            }

            if (!$hasToday) {
                $latest5m = DB::table('ohlc_5m_quotes')
                    ->where('trading_symbol', 'Nifty 50')
                    ->where('instrument_type', 'INDEX')
                    ->max('ts_at');
                $latest1m = DB::table('ohlc_quotes')
                    ->where('trading_symbol', 'Nifty 50')
                    ->where('instrument_type', 'INDEX')
                    ->max('ts_at');
                $latestLive = max($latest5m ?? '', $latest1m ?? '');
                if ($latestLive !== '') {
                    $date = substr($latestLive, 0, 10);
                }
            }
        }

        // Try 5m live table first, then 1m live quotes aggregated to 5m, then expired_ohlc
        $data = $this->loadFromLiveTables($date);
        $source = 'live';

        if (!$data) {
            $data = $this->loadFromOneMinuteLiveTables($date);
            $source = 'live_1m';
        }

        if (!$data) {
            $data = $this->loadFromExpiredTable($date);
            $source = 'expired';
        }

        if (!$data) {
            return [
                'hasData' => false,
                'date' => $date,
                'source' => $source,
                'spot' => null,
                'atm' => null,
                'expiry' => null,
                'verdict' => $this->emptyVerdict(),
                'strikes' => [],
                'summary' => [],
                'updatedAt' => Carbon::now('Asia/Kolkata')->format('H:i:s'),
            ];
        }

        $evaluated = $this->evaluateSignals($data);

        return [
            'hasData' => true,
            'date' => $date,
            'source' => $source,
            'spot' => $data['spot'],
            'atm' => $data['atm'],
            'expiry' => $data['expiry'],
            'verdict' => $evaluated['verdict'],
            'strikes' => $evaluated['strikes'],
            'summary' => $evaluated['summary'],
            'updatedAt' => Carbon::now('Asia/Kolkata')->format('H:i:s'),
        ];
    }

    private function loadFromLiveTables(string $date): ?array
    {
        $spotRows = DB::table('ohlc_5m_quotes')
            ->where('trading_symbol', 'Nifty 50')
            ->where('instrument_type', 'INDEX')
            ->whereBetween('ts_at', ["$date 09:15:00", "$date 15:30:00"])
            ->orderBy('ts_at')
            ->get(['open', 'high', 'low', 'close', 'ts_at']);

        if ($spotRows->isEmpty()) {
            return null;
        }

        $firstSpot = $spotRows->first();
        $lastSpot = $spotRows->last();
        $spotOpen = (float) $firstSpot->open;
        $spotLtp = (float) $lastSpot->close;
        $atm = (int) (round($spotOpen / 50) * 50);
        $minStrike = $atm - 250;
        $maxStrike = $atm + 250;

        // Find nearest NIFTY expiry >= $date from instruments
        $dateEndMs = strtotime($date . ' 00:00:00') * 1000;
        $nearestExpiryMs = DB::table('instruments')
            ->where('trading_symbol', 'like', 'NIFTY %')
            ->whereIn('instrument_type', ['CE', 'PE'])
            ->where('expiry', '>=', $dateEndMs)
            ->whereBetween('strike_price', [$minStrike, $maxStrike])
            ->min('expiry');

        if (!$nearestExpiryMs) {
            return null;
        }

        $expiryDate = Carbon::createFromTimestampMs($nearestExpiryMs, 'Asia/Kolkata')->toDateString();

        $instRows = DB::table('instruments')
            ->where('trading_symbol', 'like', 'NIFTY %')
            ->whereIn('instrument_type', ['CE', 'PE'])
            ->where('expiry', $nearestExpiryMs)
            ->whereBetween('strike_price', [$minStrike, $maxStrike])
            ->get(['instrument_key', 'instrument_type', 'strike_price']);

        if ($instRows->isEmpty()) {
            return null;
        }

        $keyToMeta = [];
        foreach ($instRows as $ir) {
            $keyToMeta[$ir->instrument_key] = [
                'type' => $ir->instrument_type,
                'strike' => (int) $ir->strike_price,
            ];
        }

        $quoteRows = DB::table('ohlc_5m_quotes')
            ->whereIn('instrument_key', array_keys($keyToMeta))
            ->whereBetween('ts_at', ["$date 09:15:00", "$date 15:30:00"])
            ->orderBy('ts_at')
            ->get(['instrument_key', 'open', 'high', 'low', 'close', 'volume', 'ts_at']);

        if ($quoteRows->isEmpty()) {
            return null;
        }

        $oiMap = $this->buildOiMap($date, $expiryDate, $minStrike, $maxStrike);

        $series = [];
        foreach ($quoteRows as $qr) {
            $meta = $keyToMeta[$qr->instrument_key] ?? null;
            if (!$meta) continue;
            $k = $meta['type'] . '_' . $meta['strike'];
            $t = substr($qr->ts_at, 11, 5);
            $series[$k][$t] = $qr;
        }

        $contracts = [];
        foreach ($series as $k => $candles) {
            if (!isset($candles['09:15'])) continue;
            [$type, $strikeStr] = explode('_', $k);
            $strike = (int) $strikeStr;

            $bu = 'Pending';
            if (isset($oiMap[$k]['09:15'], $oiMap[$k]['09:20'])) {
                $bu = $oiMap[$k]['09:20']->build_up ?: $this->computeBuildUp(
                    (float) $oiMap[$k]['09:20']->ltp - (float) $oiMap[$k]['09:15']->ltp,
                    (float) $oiMap[$k]['09:20']->oi - (float) $oiMap[$k]['09:15']->oi
                );
            } elseif (isset($candles['09:20'])) {
                $bu = 'Neutral';
            }

            $contracts[$k] = $this->formatContractSeries($type, $strike, $atm, $candles, $bu);
        }

        return [
            'spot' => [
                'open' => $spotOpen,
                'high_915' => (float) $firstSpot->high,
                'low_915' => (float) $firstSpot->low,
                'close_915' => (float) $firstSpot->close,
                'candle_915' => ((float) $firstSpot->close > $spotOpen) ? 'GREEN' : (((float) $firstSpot->close < $spotOpen) ? 'RED' : 'DOJI'),
                'ltp' => $spotLtp,
                'change' => round($spotLtp - $spotOpen, 2),
                'last_time' => substr($lastSpot->ts_at, 11, 5),
            ],
            'atm' => $atm,
            'expiry' => $expiryDate,
            'contracts' => $contracts,
        ];
    }

    /**
     * Aggregate 1-minute live quotes (ohlc_quotes / ohlc_quotes_history) into 5-minute candles
     * when ohlc_5m_quotes has not yet been populated (e.g. during live market hours).
     */
    private function loadFromOneMinuteLiveTables(string $date): ?array
    {
        $quoteTable = 'ohlc_quotes';
        $spotRows1m = DB::table($quoteTable)
            ->where('trading_symbol', 'Nifty 50')
            ->where('instrument_type', 'INDEX')
            ->whereBetween('ts_at', ["$date 09:15:00", "$date 15:30:00"])
            ->orderBy('ts_at')
            ->get(['open', 'high', 'low', 'close', 'volume', 'ts_at']);

        if ($spotRows1m->isEmpty()) {
            $quoteTable = 'ohlc_quotes_history';
            $spotRows1m = DB::table($quoteTable)
                ->where('trading_symbol', 'Nifty 50')
                ->where('instrument_type', 'INDEX')
                ->whereBetween('ts_at', ["$date 09:15:00", "$date 15:30:00"])
                ->orderBy('ts_at')
                ->get(['open', 'high', 'low', 'close', 'volume', 'ts_at']);
        }

        if ($spotRows1m->isEmpty()) {
            return null;
        }

        $spotCandles = $this->aggregateOneMinuteToFiveMinute($spotRows1m);
        if (!isset($spotCandles['09:15'])) {
            return null;
        }

        $firstSpot = $spotCandles['09:15'];
        $lastSpot = end($spotCandles);
        $spotOpen = (float) $firstSpot->open;
        $spotLtp = (float) $lastSpot->close;
        $atm = (int) (round($spotOpen / 50) * 50);
        $minStrike = $atm - 250;
        $maxStrike = $atm + 250;

        $expiryDate = DB::table($quoteTable)
            ->where('trading_symbol', 'NIFTY')
            ->whereIn('instrument_type', ['CE', 'PE'])
            ->where('expiry_date', '>=', $date)
            ->whereBetween('strike_price', [$minStrike, $maxStrike])
            ->whereBetween('ts_at', ["$date 09:15:00", "$date 15:30:00"])
            ->min('expiry_date');

        if (!$expiryDate) {
            return null;
        }

        $optionRows1m = DB::table($quoteTable)
            ->where('trading_symbol', 'NIFTY')
            ->whereIn('instrument_type', ['CE', 'PE'])
            ->where('expiry_date', $expiryDate)
            ->whereBetween('strike_price', [$minStrike, $maxStrike])
            ->whereBetween('ts_at', ["$date 09:15:00", "$date 15:30:00"])
            ->orderBy('ts_at')
            ->get(['instrument_type', 'strike_price', 'open', 'high', 'low', 'close', 'volume', 'ts_at']);

        if ($optionRows1m->isEmpty()) {
            return null;
        }

        $grouped1m = [];
        foreach ($optionRows1m as $row) {
            $k = $row->instrument_type . '_' . (int) $row->strike_price;
            $grouped1m[$k][] = $row;
        }

        $oiMap = $this->buildOiMap($date, $expiryDate, $minStrike, $maxStrike);

        $contracts = [];
        foreach ($grouped1m as $k => $rows1m) {
            $candles = $this->aggregateOneMinuteToFiveMinute($rows1m);
            if (!isset($candles['09:15'])) continue;

            [$type, $strikeStr] = explode('_', $k);
            $strike = (int) $strikeStr;

            $bu = 'Pending';
            if (isset($oiMap[$k]['09:15'], $oiMap[$k]['09:20'])) {
                $bu = $oiMap[$k]['09:20']->build_up ?: $this->computeBuildUp(
                    (float) $oiMap[$k]['09:20']->ltp - (float) $oiMap[$k]['09:15']->ltp,
                    (float) $oiMap[$k]['09:20']->oi - (float) $oiMap[$k]['09:15']->oi
                );
            } elseif (isset($candles['09:20'])) {
                $bu = 'Neutral';
            }

            $contracts[$k] = $this->formatContractSeries($type, $strike, $atm, $candles, $bu);
        }

        if (empty($contracts)) {
            return null;
        }

        return [
            'spot' => [
                'open' => $spotOpen,
                'high_915' => (float) $firstSpot->high,
                'low_915' => (float) $firstSpot->low,
                'close_915' => (float) $firstSpot->close,
                'candle_915' => ((float) $firstSpot->close > $spotOpen) ? 'GREEN' : (((float) $firstSpot->close < $spotOpen) ? 'RED' : 'DOJI'),
                'ltp' => $spotLtp,
                'change' => round($spotLtp - $spotOpen, 2),
                'last_time' => substr($lastSpot->ts_at, 11, 5),
            ],
            'atm' => $atm,
            'expiry' => $expiryDate,
            'contracts' => $contracts,
        ];
    }

    /**
     * Bucket 1-minute rows into 5-minute candles keyed by 'HH:MM' (09:15 .. 15:25).
     */
    private function aggregateOneMinuteToFiveMinute(iterable $rows): array
    {
        $buckets = [];
        foreach ($rows as $row) {
            $hm = substr($row->ts_at, 11, 5);
            if ($hm < '09:15' || $hm > '15:29') continue;

            $hour = substr($hm, 0, 2);
            $min = (int) substr($hm, 3, 2);
            $bucketMin = $min - ($min % 5);
            $bucketTime = $hour . ':' . str_pad((string) $bucketMin, 2, '0', STR_PAD_LEFT);
            $buckets[$bucketTime][] = $row;
        }

        $candles = [];
        foreach ($buckets as $bucketTime => $group) {
            $first = $group[0];
            $last = end($group);
            $high = (float) $first->high;
            $low = (float) $first->low;
            $vol = 0;

            foreach ($group as $g) {
                $h = (float) $g->high;
                $l = (float) $g->low;
                if ($h > $high) $high = $h;
                if ($l < $low) $low = $l;
                $vol += (int) ($g->volume ?? 0);
            }

            $candles[$bucketTime] = (object) [
                'open' => (float) $first->open,
                'high' => $high,
                'low' => $low,
                'close' => (float) $last->close,
                'volume' => $vol,
                'ts_at' => substr($first->ts_at, 0, 11) . $bucketTime . ':00',
            ];
        }

        return $candles;
    }

    /**
     * Fetch 09:15 & 09:20 OI snapshots from option_chains (live) or option_chains_history.
     */
    private function buildOiMap(string $date, string $expiryDate, int $minStrike, int $maxStrike): array
    {
        $ochRows = DB::table('option_chains_history')
            ->where('trading_symbol', 'NIFTY')
            ->where('expiry', $expiryDate)
            ->whereBetween('strike_price', [$minStrike, $maxStrike])
            ->whereBetween('captured_at', ["$date 09:14:00", "$date 09:22:00"])
            ->orderBy('captured_at')
            ->get(['option_type', 'strike_price', 'ltp', 'oi', 'captured_at', 'build_up']);

        if ($ochRows->isEmpty()) {
            $ochRows = DB::table('option_chains')
                ->where('trading_symbol', 'NIFTY')
                ->where('expiry', $expiryDate)
                ->whereBetween('strike_price', [$minStrike, $maxStrike])
                ->whereBetween('captured_at', ["$date 09:14:00", "$date 09:22:00"])
                ->orderBy('captured_at')
                ->get(['option_type', 'strike_price', 'ltp', 'oi', 'captured_at', 'build_up']);
        }

        $oiMap = [];
        foreach ($ochRows as $och) {
            $k = $och->option_type . '_' . (int) $och->strike_price;
            $hm = substr($och->captured_at, 11, 5);
            if ($hm <= '09:16') {
                $oiMap[$k]['09:15'] = $och;
            } elseif ($hm >= '09:19' && $hm <= '09:22') {
                $oiMap[$k]['09:20'] = $och;
            }
        }

        return $oiMap;
    }

    private function loadFromExpiredTable(string $date): ?array
    {
        $spotRows = DB::table('expired_ohlc')
            ->where('underlying_symbol', 'NIFTY')
            ->where('instrument_type', 'INDEX')
            ->where('interval', '5minute')
            ->whereBetween('timestamp', ["$date 09:15:00", "$date 15:30:00"])
            ->orderBy('timestamp')
            ->get(['open', 'high', 'low', 'close', 'timestamp']);

        if ($spotRows->isEmpty()) {
            return null;
        }

        $firstSpot = $spotRows->first();
        $lastSpot = $spotRows->last();
        $spotOpen = (float) $firstSpot->open;
        $spotLtp = (float) $lastSpot->close;
        $atm = (int) (round($spotOpen / 50) * 50);
        $minStrike = $atm - 250;
        $maxStrike = $atm + 250;

        $expiry = DB::table('expired_ohlc')
            ->where('underlying_symbol', 'NIFTY')
            ->where('instrument_type', 'CE')
            ->where('interval', 'day')
            ->where('expiry', '>=', $date)
            ->min('expiry');

        if (!$expiry) {
            return null;
        }

        $rows = DB::table('expired_ohlc')
            ->where('underlying_symbol', 'NIFTY')
            ->where('expiry', $expiry)
            ->whereIn('instrument_type', ['CE', 'PE'])
            ->where('interval', '5minute')
            ->whereBetween('timestamp', ["$date 09:15:00", "$date 15:30:00"])
            ->whereBetween('strike', [$minStrike, $maxStrike])
            ->orderBy('timestamp')
            ->get(['instrument_type', 'strike', 'open', 'high', 'low', 'close', 'volume', 'build_up', 'timestamp']);

        if ($rows->isEmpty()) {
            return null;
        }

        $series = [];
        foreach ($rows as $r) {
            $k = $r->instrument_type . '_' . (int) $r->strike;
            $t = substr($r->timestamp, 11, 5);
            $series[$k][$t] = $r;
        }

        $contracts = [];
        foreach ($series as $k => $candles) {
            if (!isset($candles['09:15'])) continue;
            [$type, $strikeStr] = explode('_', $k);
            $strike = (int) $strikeStr;
            $bu = isset($candles['09:20']) ? ($candles['09:20']->build_up ?: 'Neutral') : 'Pending';
            $contracts[$k] = $this->formatContractSeries($type, $strike, $atm, $candles, $bu);
        }

        return [
            'spot' => [
                'open' => $spotOpen,
                'high_915' => (float) $firstSpot->high,
                'low_915' => (float) $firstSpot->low,
                'close_915' => (float) $firstSpot->close,
                'candle_915' => ((float) $firstSpot->close > $spotOpen) ? 'GREEN' : (((float) $firstSpot->close < $spotOpen) ? 'RED' : 'DOJI'),
                'ltp' => $spotLtp,
                'change' => round($spotLtp - $spotOpen, 2),
                'last_time' => substr($lastSpot->timestamp, 11, 5),
            ],
            'atm' => $atm,
            'expiry' => $expiry,
            'contracts' => $contracts,
        ];
    }

    private function formatContractSeries(string $type, int $strike, int $atm, array $candles, string $buildUp): array
    {
        $c1 = $candles['09:15'];
        $o1 = (float) $c1->open;
        $h1 = (float) $c1->high;
        $l1 = (float) $c1->low;
        $cl1 = (float) $c1->close;

        $lastCandle = end($candles);
        $ltp = (float) $lastCandle->close;

        // Track high/low up to 11:00 AM (and full session so far)
        $maxHighAfter = $h1;
        $minLowAfter = $l1;
        foreach ($candles as $t => $c) {
            if ($t === '09:15') continue;
            if ((float) $c->high > $maxHighAfter) $maxHighAfter = (float) $c->high;
            if ((float) $c->low < $minLowAfter) $minLowAfter = (float) $c->low;
        }

        $isOH = ($o1 >= 5.0 && abs($o1 - $h1) <= 0.05 && abs($o1 - $l1) > 0.05);
        $isOL = ($o1 >= 5.0 && abs($o1 - $l1) <= 0.05 && abs($o1 - $h1) > 0.05);

        $dist = ($type === 'CE') ? ($strike - $atm) / 50 : ($atm - $strike) / 50;
        $zone = $dist === 0 ? 'ATM' : ($dist > 0 ? "OTM +$dist" : 'ITM ' . $dist);

        $signal = 'NONE';
        if ($isOH) $signal = 'O=H';
        elseif ($isOL) $signal = 'O=L';

        $openHeld = null;
        if ($isOH) {
            $openHeld = ($maxHighAfter <= $o1 + 0.05);
        } elseif ($isOL) {
            $openHeld = ($minLowAfter >= $o1 - 0.05);
        }

        return [
            'type' => $type,
            'strike' => $strike,
            'is_100' => ($strike % 100 === 0),
            'dist' => $dist,
            'zone' => $zone,
            'open' => $o1,
            'high' => $h1,
            'low' => $l1,
            'close_920' => $cl1,
            'range' => round($h1 - $l1, 2),
            'is_big_40' => (($h1 - $l1) >= 40.0),
            'ltp' => $ltp,
            'chg_from_open_pct' => $o1 > 0 ? round((($ltp - $o1) / $o1) * 100, 1) : 0.0,
            'signal' => $signal,
            'build_up_920' => $buildUp,
            'open_held' => $openHeld,
        ];
    }

    private function evaluateSignals(array $data): array
    {
        $contracts = $data['contracts'];
        $atm = $data['atm'];

        $ceOH = 0; $ceOL = 0; $peOH = 0; $peOL = 0;
        $ceOH_sb = 0; $peOH_sb = 0;
        $ceBig40 = 0; $peBig40 = 0;
        $ceOtmOH = 0; $peOtmOH = 0;
        $totalSignals = 0; $brokenSignals = 0; $heldSignals = 0;

        $byStrike = [];
        for ($s = $atm - 250; $s <= $atm + 250; $s += 50) {
            $ce = $contracts['CE_' . $s] ?? null;
            $pe = $contracts['PE_' . $s] ?? null;
            $diff = $s - $atm;
            $atmLabel = $diff === 0 ? 'ATM' : ($diff > 0 ? "ATM +$diff" : 'ATM - ' . abs($diff));
            $byStrike[] = [
                'strike' => $s,
                'is_atm' => ($diff === 0),
                'is_100' => ($s % 100 === 0),
                'atm_label' => $atmLabel,
                'ce' => $ce,
                'pe' => $pe,
            ];

            if ($ce) {
                $isSB = in_array($ce['build_up_920'], ['Short Build', 'Long Unwind'], true);
                if ($ce['signal'] === 'O=H') {
                    $ceOH++;
                    $totalSignals++;
                    if ($ce['open_held'] === false) $brokenSignals++; elseif ($ce['open_held'] === true) $heldSignals++;
                    if ($isSB) $ceOH_sb++;
                    if ($ce['is_big_40']) $ceBig40++;
                    if ($ce['dist'] >= 2 && $ce['dist'] <= 5) $ceOtmOH++;
                } elseif ($ce['signal'] === 'O=L') {
                    $ceOL++;
                    $totalSignals++;
                    if ($ce['open_held'] === false) $brokenSignals++; elseif ($ce['open_held'] === true) $heldSignals++;
                }
            }
            if ($pe) {
                $isSB = in_array($pe['build_up_920'], ['Short Build', 'Long Unwind'], true);
                if ($pe['signal'] === 'O=H') {
                    $peOH++;
                    $totalSignals++;
                    if ($pe['open_held'] === false) $brokenSignals++; elseif ($pe['open_held'] === true) $heldSignals++;
                    if ($isSB) $peOH_sb++;
                    if ($pe['is_big_40']) $peBig40++;
                    if ($pe['dist'] >= 2 && $pe['dist'] <= 5) $peOtmOH++;
                } elseif ($pe['signal'] === 'O=L') {
                    $peOL++;
                    $totalSignals++;
                    if ($pe['open_held'] === false) $brokenSignals++; elseif ($pe['open_held'] === true) $heldSignals++;
                }
            }
        }

        $bullScore = ($ceOL + $peOH) - ($peOL + $ceOH);
        $oppBull = $peOL + $ceOH;
        $oppBear = $ceOL + $peOH;

        // Classify Tier: DIAMOND / GOLD / SILVER / VOLATILITY / CHOP
        $tier = 'CHOP';
        $direction = 'NEUTRAL / CHOP';
        $noOppProb = '50%';
        $headline = 'No clean directional alignment at 09:15. Avoid forcing a directional trade.';
        $subtext = 'Wait for clear cluster confirmation or trade non-directional only if both sides settle.';

        if ($ceOL >= 1 && $peOL >= 1 && abs($bullScore) <= 2) {
            $tier = 'VOLATILITY';
            $direction = 'HIGH VOLATILITY (BOTH SIDES O=L)';
            $noOppProb = 'Breakout Risk';
            $headline = 'VOLATILITY WARNING: Both CE & PE opened at Low (O=L). Expect sharp two-way or breakout movement (~82.5 pt avg move).';
            $subtext = 'Do NOT sell options blindly here. Favor momentum/breakout entries or stand aside.';
        } elseif ($bullScore >= 5 && $oppBull === 0 && ($peOH_sb >= 1 || $bullScore >= 6)) {
            $tier = 'DIAMOND';
            $direction = 'BULLISH (UPSIDE)';
            $noOppProb = '86%';
            $headline = 'DIAMOND BULLISH: Strong CE O=L + PE O=H alignment with zero opposing signals.';
            $subtext = 'Backtest (438 days): ~86% probability Spot does not move >50 pts against you (83.3% bullish close, +76 pts avg).';
        } elseif ($bullScore <= -5 && $oppBear === 0 && ($ceOH_sb >= 1 || $bullScore <= -6)) {
            $tier = 'DIAMOND';
            $direction = 'BEARISH (DOWNSIDE)';
            $noOppProb = '70%+';
            $headline = 'DIAMOND BEARISH: Strong PE O=L + CE O=H alignment with zero opposing signals.';
            $subtext = 'CE writers in control from 09:15 open. Favor bearish / Bear Call Spread setups.';
        } elseif ($bullScore >= 4 && $oppBull <= 1) {
            $tier = 'GOLD';
            $direction = 'BULLISH (UPSIDE)';
            $noOppProb = '76%';
            $headline = 'GOLD BULLISH: Clear upside cluster across ATM ± 5 strikes.';
            $subtext = 'Backtest: ~76% probability of no >50 pt opposite move (+44 pts avg).';
        } elseif ($bullScore <= -4 && $oppBear <= 1) {
            $tier = 'GOLD';
            $direction = 'BEARISH (DOWNSIDE)';
            $noOppProb = '70%';
            $headline = 'GOLD BEARISH: Clear downside cluster across ATM ± 5 strikes.';
            $subtext = 'Backtest: ~70% probability of no >50 pt opposite move (-42.8 pts avg).';
        } elseif ($ceOtmOH >= 1 && $peOtmOH >= 1) {
            $tier = 'GOLD';
            $direction = 'RANGE / BOTH SIDES O=H';
            $noOppProb = '74%';
            $headline = 'GOLD RANGE (BOTH SIDES O=H): CE & PE OTM writers active from 09:15 open.';
            $subtext = 'Backtest (09:20→11:00): 74.1% win rate on 150-pt Iron Condor with -20.7 pts worst loss.';
        } elseif ($bullScore >= 2 && $bullScore <= 3) {
            $tier = 'SILVER';
            $direction = 'MILD BULLISH';
            $noOppProb = '67%';
            $headline = 'SILVER BULLISH: Moderate upside tilt, but watch for pullbacks.';
            $subtext = 'Backtest: ~67% probability of no >50 pt opposite move; use tighter confirmation.';
        } elseif ($bullScore <= -2 && $bullScore >= -3) {
            $tier = 'SILVER';
            $direction = 'MILD BEARISH';
            $noOppProb = '70%';
            $headline = 'SILVER BEARISH: Moderate downside tilt across ATM ± 5 strikes.';
            $subtext = 'Backtest: ~70–80% probability of no >50 pt opposite move.';
        }

        // Check 09:15 Spot Candle Alignment (instant at 09:20 before entry)
        $spotCandle915 = $data['spot']['candle_915'] ?? 'DOJI';
        $isBullTier = str_contains($direction, 'BULLISH');
        $isBearTier = str_contains($direction, 'BEARISH');
        $spotDivergent = ($isBullTier && $spotCandle915 === 'RED') || ($isBearTier && $spotCandle915 === 'GREEN');
        $spotAligned   = ($isBullTier && $spotCandle915 === 'GREEN') || ($isBearTier && $spotCandle915 === 'RED');

        if ($spotDivergent && in_array($tier, ['DIAMOND', 'GOLD', 'SILVER'], true)) {
            $subtext = "⚠️ CAUTION (09:20): Spot 09:15 candle closed {$spotCandle915} (opposite to {$direction}). Wait for Spot to reclaim 09:15 Open before entering! | " . $subtext;
        }

        // Override to TRAP / INVALIDATED if majority (>50%) of O=H / O=L signal strikes broke their 09:15 Open
        if (!in_array($tier, ['CHOP', 'VOLATILITY', 'NO_DATA'], true) && $totalSignals > 0 && $brokenSignals > ($totalSignals / 2)) {
            $origDir = $direction;
            $tier = 'INVALIDATED';
            $direction = "TRAP / INVALIDATED (WAS $origDir)";
            $noOppProb = "Broken: $brokenSignals / $totalSignals";
            $headline = "SIGNAL INVALIDATED: $brokenSignals of $totalSignals O=H/O=L strikes broke their 09:15 Open.";
            $subtext = 'Opening push failed (bull/bear trap). Do NOT enter in the original signal direction.';
        }

        return [
            'verdict' => [
                'tier' => $tier,
                'direction' => $direction,
                'no_opp_prob' => $noOppProb,
                'headline' => $headline,
                'subtext' => $subtext,
                'spot_candle_915' => $spotCandle915,
                'spot_aligned' => $spotAligned,
                'spot_divergent' => $spotDivergent,
            ],
            'strikes' => $byStrike,
            'summary' => [
                'bull_score' => $bullScore,
                'ce_oh' => $ceOH,
                'ce_ol' => $ceOL,
                'pe_oh' => $peOH,
                'pe_ol' => $peOL,
                'ce_oh_sb' => $ceOH_sb,
                'pe_oh_sb' => $peOH_sb,
                'ce_big40' => $ceBig40,
                'pe_big40' => $peBig40,
                'opp_bull' => $oppBull,
                'opp_bear' => $oppBear,
            ],
        ];
    }

    private function computeBuildUp(float $diffLtp, float $diffOi): string
    {
        if ($diffLtp > 0 && $diffOi > 0) return 'Long Build';
        if ($diffLtp < 0 && $diffOi > 0) return 'Short Build';
        if ($diffLtp > 0 && $diffOi < 0) return 'Short Cover';
        if ($diffLtp < 0 && $diffOi < 0) return 'Long Unwind';
        return 'Neutral';
    }

    private function emptyVerdict(): array
    {
        return [
            'tier' => 'NO_DATA',
            'direction' => 'WAITING FOR 09:15 CANDLE',
            'no_opp_prob' => '—',
            'headline' => 'No 09:15 5-minute NIFTY data found for the selected date.',
            'subtext' => 'Open this page between 09:15 and 09:30 AM on a trading day, or pick a past trading date.',
        ];
    }
}
