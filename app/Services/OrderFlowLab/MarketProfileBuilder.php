<?php

namespace App\Services\OrderFlowLab;

use Carbon\Carbon;
use Illuminate\Support\Collection;

class MarketProfileBuilder
{
    /**
     * Build developing Volume Profile, Delta Profile, and TPO Profile up to $upToTime (no lookahead).
     */
    public function buildUpTo(
        array $candles5m,
        Collection $tradedTicks,
        string $upToTime,
        int $binSize = 10,
        int $tpoPeriodMins = 30
    ): array {
        $binSize = max(5, $binSize);
        $tpoPeriodMins = max(5, $tpoPeriodMins);

        $volBins = [];
        $deltaBins = [];
        $tpoBuckets = [];

        // 1. TPO & Candle Volume Distribution from 5m bars up to $upToTime
        foreach ($candles5m as $c) {
            $t = $c['time_str'] ?? '';
            if ($t === '' || $t > $upToTime) {
                continue;
            }

            $lowBin = (int) (floor($c['low'] / $binSize) * $binSize);
            $highBin = (int) (floor($c['high'] / $binSize) * $binSize);
            $tpoSlot = $this->getTpoSlot($t, $tpoPeriodMins);

            $steps = max(1, (int) (($highBin - $lowBin) / $binSize) + 1);
            $volPerBin = (int) round(($c['volume'] ?? 0) / $steps);
            $isBull = ($c['close'] ?? 0) >= ($c['open'] ?? 0);
            $approxDeltaPerBin = $isBull ? (int) round($volPerBin * 0.25) : -(int) round($volPerBin * 0.25);

            for ($p = $lowBin; $p <= $highBin; $p += $binSize) {
                $tpoBuckets[$p][$tpoSlot] = true;
                $volBins[$p] = ($volBins[$p] ?? 0) + $volPerBin;
                if ($tradedTicks->isEmpty()) {
                    $deltaBins[$p] = ($deltaBins[$p] ?? 0) + $approxDeltaPerBin;
                }
            }
        }

        // 2. Overlay real 30-Depth ASK/BID prints when available
        $hasRealTicks = false;
        if ($tradedTicks->isNotEmpty()) {
            $tickVolBins = [];
            foreach ($tradedTicks as $tick) {
                $tt = substr((string) $tick->trade_time, 0, 5);
                if ($tt > $upToTime) {
                    continue;
                }
                $hasRealTicks = true;
                $p = (int) (floor((float) $tick->price / $binSize) * $binSize);
                $qty = (int) $tick->quantity;
                $tickVolBins[$p] = ($tickVolBins[$p] ?? 0) + $qty;
                $signed = strtoupper((string) $tick->side) === 'ASK' ? $qty : -$qty;
                $deltaBins[$p] = ($deltaBins[$p] ?? 0) + $signed;
            }
            // Blend real tick volume into volBins where ticks exist
            foreach ($tickVolBins as $p => $tv) {
                $volBins[$p] = max($volBins[$p] ?? 0, $tv);
            }
        }

        if (empty($volBins)) {
            return [
                'poc'           => null,
                'vah'           => null,
                'val'           => null,
                'hvns'          => [],
                'lvns'          => [],
                'single_prints' => [],
                'trap_levels'   => [],
                'stacked_zones' => [],
                'bins'          => [],
                'has_real_ticks' => $hasRealTicks,
            ];
        }

        ksort($volBins);
        $totalVol = array_sum($volBins);
        $maxVol = max($volBins);
        $avgVol = $totalVol / max(1, count($volBins));

        // POC = price bin with highest volume
        $poc = (int) array_keys($volBins, $maxVol)[0];

        // Value Area (70% around POC)
        $prices = array_keys($volBins);
        $pocIdx = array_search($poc, $prices, true);
        $vaVol = $volBins[$poc];
        $targetVaVol = $totalVol * 0.70;
        $left = $pocIdx - 1;
        $right = $pocIdx + 1;
        $val = $poc;
        $vah = $poc;

        while ($vaVol < $targetVaVol && ($left >= 0 || $right < count($prices))) {
            $lVol = $left >= 0 ? $volBins[$prices[$left]] : -1;
            $rVol = $right < count($prices) ? $volBins[$prices[$right]] : -1;
            if ($rVol >= $lVol && $right < count($prices)) {
                $vaVol += $rVol;
                $vah = $prices[$right];
                $right++;
            } elseif ($left >= 0) {
                $vaVol += $lVol;
                $val = $prices[$left];
                $left--;
            } else {
                break;
            }
        }

        // Max absolute delta for outlier detection
        $absDeltas = array_map('abs', $deltaBins ?: [0]);
        $avgAbsDelta = array_sum($absDeltas) / max(1, count($absDeltas));

        $hvns = [];
        $lvns = [];
        $singlePrints = [];
        $trapLevels = [];
        $stackedZones = [];
        $binsOut = [];

        foreach ($prices as $p) {
            $v = $volBins[$p];
            $tpoCount = isset($tpoBuckets[$p]) ? count($tpoBuckets[$p]) : 1;
            $d = $deltaBins[$p] ?? 0;

            $isHvn = $v >= ($avgVol * 1.45);
            $isLvn = $v <= ($avgVol * 0.55);
            $isSinglePrint = $tpoCount === 1;
            $isDeltaOutlier = abs($d) >= max(1, $avgAbsDelta * 1.6);
            $isTrap = $isHvn && $isSinglePrint; // Heavy volume + little time = size passing through
            $isStacked = ($isLvn || $isSinglePrint) && $isDeltaOutlier;

            if ($isHvn) {
                $hvns[] = $p;
            }
            if ($isLvn) {
                $lvns[] = $p;
            }
            if ($isSinglePrint) {
                $singlePrints[] = $p;
            }
            if ($isTrap) {
                $trapLevels[] = $p;
            }
            if ($isStacked) {
                $stackedZones[] = [
                    'price' => $p,
                    'delta' => $d,
                    'bias'  => $d >= 0 ? 'BULLISH' : 'BEARISH',
                    'tpo'   => $tpoCount,
                    'vol'   => $v,
                ];
            }

            $binsOut[] = [
                'price'           => $p,
                'volume'          => $v,
                'delta'           => $d,
                'tpo_count'       => $tpoCount,
                'is_poc'          => $p === $poc,
                'is_hvn'          => $isHvn,
                'is_lvn'          => $isLvn,
                'is_single_print' => $isSinglePrint,
                'is_trap'         => $isTrap,
                'is_stacked'      => $isStacked,
            ];
        }

        return [
            'poc'            => $poc,
            'vah'            => $vah,
            'val'            => $val,
            'hvns'           => $hvns,
            'lvns'           => $lvns,
            'single_prints'  => $singlePrints,
            'trap_levels'    => $trapLevels,
            'stacked_zones'  => $stackedZones,
            'bins'           => $binsOut,
            'has_real_ticks' => $hasRealTicks,
        ];
    }

    private function getTpoSlot(string $timeStr, int $periodMins): int
    {
        $parts = explode(':', $timeStr);
        $mins = ((int) $parts[0] * 60) + (int) ($parts[1] ?? 0);
        $startMins = 9 * 60 + 15;
        return max(0, (int) floor(($mins - $startMins) / $periodMins));
    }
}
