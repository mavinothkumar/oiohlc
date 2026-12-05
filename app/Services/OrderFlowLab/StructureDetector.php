<?php

namespace App\Services\OrderFlowLab;

class StructureDetector
{
    /**
     * Detect structural levels & events strictly up to bar index $idx (zero lookahead).
     */
    public function detectAtBar(array $candles5m, int $idx, ?array $prevDayLevels): array
    {
        $slice = array_slice($candles5m, 0, $idx + 1);
        $cur = $slice[$idx];
        $prev = $idx > 0 ? $slice[$idx - 1] : null;

        // 1. PDH / PDL / 50% Equilibrium
        $pdh = $prevDayLevels['pdh'] ?? null;
        $pdl = $prevDayLevels['pdl'] ?? null;
        $eq50 = ($pdh !== null && $pdl !== null) ? round(($pdh + $pdl) / 2, 2) : null;

        // 2. 1H CRT (most recently completed 60m block: 12 x 5m bars)
        $crt = $this->detectLatest1hCrt($slice);

        // 3. 3-Candle Swing Highs & Lows
        [$swingHighs, $swingLows] = $this->detectSwings($slice);

        // 4. Equal Highs / Equal Lows (within 5 pts)
        $eqHighs = $this->findEqualLevels($swingHighs, 5.0);
        $eqLows = $this->findEqualLevels($swingLows, 5.0);

        // 5. Candle Sweep Flip on current bar
        $candleSweepFlip = $this->detectCandleSweepFlip($cur, $prev);

        // 6. CISD (Change in State of Delivery) on current bar
        $cisd = $this->detectCisd($slice);

        // 7. FVGs, iFVGs & BPRs (last 20 bars)
        $fvgState = $this->detectFvgsAndBpr($slice);

        // 8. BOS / MSS on current bar
        $structureShift = $this->detectBosMss($cur, $swingHighs, $swingLows);

        // 9. Opening Range (09:15 - 09:30, i.e., first 3 x 5m bars)
        $orHigh = null;
        $orLow = null;
        if (count($slice) >= 3) {
            $first3 = array_slice($slice, 0, 3);
            $orHigh = max(array_column($first3, 'high'));
            $orLow = min(array_column($first3, 'low'));
        }

        return [
            'pdh'               => $pdh,
            'pdl'               => $pdl,
            'eq_50'             => $eq50,
            'or_high'           => $orHigh,
            'or_low'            => $orLow,
            'crt_high'          => $crt['high'] ?? null,
            'crt_low'           => $crt['low'] ?? null,
            'crt_50'            => $crt['mid'] ?? null,
            'swing_highs'       => array_slice($swingHighs, -4),
            'swing_lows'        => array_slice($swingLows, -4),
            'equal_highs'       => $eqHighs,
            'equal_lows'        => $eqLows,
            'candle_sweep_flip' => $candleSweepFlip,
            'cisd'              => $cisd,
            'bos_mss'           => $structureShift,
            'bull_fvgs'         => $fvgState['bull_fvgs'],
            'bear_fvgs'         => $fvgState['bear_fvgs'],
            'bpr_zones'         => $fvgState['bprs'],
            'ifvg_flips'        => $fvgState['ifvgs'],
        ];
    }

    private function detectLatest1hCrt(array $slice): ?array
    {
        $n = count($slice);
        // Group into 12-bar (1H) chunks; use the last *completed* 1H bar
        $completedBlocks = (int) floor(($n - 1) / 12);
        if ($completedBlocks < 1) {
            return null;
        }
        $start = ($completedBlocks - 1) * 12;
        $block = array_slice($slice, $start, 12);
        $h = max(array_column($block, 'high'));
        $l = min(array_column($block, 'low'));

        return [
            'high' => round($h, 2),
            'low'  => round($l, 2),
            'mid'  => round(($h + $l) / 2, 2),
        ];
    }

    private function detectSwings(array $slice): array
    {
        $highs = [];
        $lows = [];
        $n = count($slice);
        for ($i = 1; $i < $n - 1; $i++) {
            if ($slice[$i]['high'] > $slice[$i - 1]['high'] && $slice[$i]['high'] > $slice[$i + 1]['high']) {
                $highs[] = ['idx' => $i, 'time' => $slice[$i]['time_str'], 'price' => $slice[$i]['high']];
            }
            if ($slice[$i]['low'] < $slice[$i - 1]['low'] && $slice[$i]['low'] < $slice[$i + 1]['low']) {
                $lows[] = ['idx' => $i, 'time' => $slice[$i]['time_str'], 'price' => $slice[$i]['low']];
            }
        }
        return [$highs, $lows];
    }

    private function findEqualLevels(array $swings, float $tol): array
    {
        $recent = array_slice($swings, -6);
        $equals = [];
        for ($i = 0; $i < count($recent); $i++) {
            for ($j = $i + 1; $j < count($recent); $j++) {
                if (abs($recent[$i]['price'] - $recent[$j]['price']) <= $tol) {
                    $equals[] = round(($recent[$i]['price'] + $recent[$j]['price']) / 2, 2);
                }
            }
        }
        return array_values(array_unique($equals));
    }

    private function detectCandleSweepFlip(array $cur, ?array $prev): ?string
    {
        if (! $prev) {
            return null;
        }
        $bullFlip = $cur['low'] < $prev['low'] && $cur['close'] > $prev['low'] && $cur['close'] > $cur['open'];
        if ($bullFlip) {
            return 'BULLISH';
        }
        $bearFlip = $cur['high'] > $prev['high'] && $cur['close'] < $prev['high'] && $cur['close'] < $cur['open'];
        if ($bearFlip) {
            return 'BEARISH';
        }
        return null;
    }

    private function detectCisd(array $slice): ?string
    {
        $n = count($slice);
        if ($n < 3) {
            return null;
        }
        $cur = $slice[$n - 1];
        // Bullish CISD: close above open of last consecutive bearish candle series
        if ($cur['close'] > $cur['open']) {
            for ($i = $n - 2; $i >= max(0, $n - 6); $i--) {
                if ($slice[$i]['close'] < $slice[$i]['open']) {
                    // Find start of that bearish series
                    $seriesOpen = $slice[$i]['open'];
                    while ($i > 0 && $slice[$i - 1]['close'] < $slice[$i - 1]['open']) {
                        $i--;
                        $seriesOpen = $slice[$i]['open'];
                    }
                    if ($cur['close'] > $seriesOpen) {
                        return 'BULLISH';
                    }
                    break;
                }
            }
        }
        // Bearish CISD: close below open of last consecutive bullish candle series
        if ($cur['close'] < $cur['open']) {
            for ($i = $n - 2; $i >= max(0, $n - 6); $i--) {
                if ($slice[$i]['close'] > $slice[$i]['open']) {
                    $seriesOpen = $slice[$i]['open'];
                    while ($i > 0 && $slice[$i - 1]['close'] > $slice[$i - 1]['open']) {
                        $i--;
                        $seriesOpen = $slice[$i]['open'];
                    }
                    if ($cur['close'] < $seriesOpen) {
                        return 'BEARISH';
                    }
                    break;
                }
            }
        }
        return null;
    }

    private function detectBosMss(array $cur, array $swingHighs, array $swingLows): ?string
    {
        $lastH = ! empty($swingHighs) ? end($swingHighs)['price'] : null;
        $lastL = ! empty($swingLows) ? end($swingLows)['price'] : null;

        if ($lastH !== null && $cur['close'] > $lastH) {
            return 'BULLISH_BREAK';
        }
        if ($lastL !== null && $cur['close'] < $lastL) {
            return 'BEARISH_BREAK';
        }
        return null;
    }

    private function detectFvgsAndBpr(array $slice): array
    {
        $n = count($slice);
        $bullFvgs = [];
        $bearFvgs = [];
        $bprs = [];
        $ifvgs = [];
        $cur = $slice[$n - 1];

        $start = max(2, $n - 24);
        for ($i = $start; $i < $n; $i++) {
            $c1 = $slice[$i - 2];
            $c2 = $slice[$i - 1];
            $c3 = $slice[$i];

            // Bullish FVG: C1.high < C3.low
            if ($c1['high'] < $c3['low']) {
                $low = $c1['high'];
                $high = $c3['low'];
                $mitigated = false;
                $inverted = false;
                for ($k = $i + 1; $k < $n; $k++) {
                    if ($slice[$k]['low'] <= $high && $slice[$k]['close'] >= $low) {
                        $mitigated = true;
                    }
                    if ($slice[$k]['close'] < $low) {
                        $inverted = true;
                    }
                }
                if ($inverted && $cur['close'] < $low && $cur['high'] >= $low) {
                    $ifvgs[] = ['dir' => 'BEARISH', 'low' => $low, 'high' => $high];
                }
                if (! $inverted) {
                    $bullFvgs[] = [
                        'low'       => $low,
                        'high'      => $high,
                        'mid'       => round(($low + $high) / 2, 2),
                        'mitigated' => $mitigated,
                        'time'      => $c3['time_str'],
                    ];
                }
            }

            // Bearish FVG: C1.low > C3.high
            if ($c1['low'] > $c3['high']) {
                $low = $c3['high'];
                $high = $c1['low'];
                $mitigated = false;
                $inverted = false;
                for ($k = $i + 1; $k < $n; $k++) {
                    if ($slice[$k]['high'] >= $low && $slice[$k]['close'] <= $high) {
                        $mitigated = true;
                    }
                    if ($slice[$k]['close'] > $high) {
                        $inverted = true;
                    }
                }
                if ($inverted && $cur['close'] > $high && $cur['low'] <= $high) {
                    $ifvgs[] = ['dir' => 'BULLISH', 'low' => $low, 'high' => $high];
                }
                if (! $inverted) {
                    $bearFvgs[] = [
                        'low'       => $low,
                        'high'      => $high,
                        'mid'       => round(($low + $high) / 2, 2),
                        'mitigated' => $mitigated,
                        'time'      => $c3['time_str'],
                    ];
                }
            }
        }

        // Check BPR (overlapping active bull & bear FVGs)
        foreach ($bullFvgs as $bf) {
            foreach ($bearFvgs as $sf) {
                $oLow = max($bf['low'], $sf['low']);
                $oHigh = min($bf['high'], $sf['high']);
                if ($oLow < $oHigh) {
                    $bprs[] = ['low' => $oLow, 'high' => $oHigh];
                }
            }
        }

        return [
            'bull_fvgs' => array_slice($bullFvgs, -4),
            'bear_fvgs' => array_slice($bearFvgs, -4),
            'bprs'      => array_slice($bprs, -3),
            'ifvgs'     => array_slice($ifvgs, -3),
        ];
    }
}
