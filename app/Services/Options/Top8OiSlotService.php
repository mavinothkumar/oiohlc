<?php

namespace App\Services\Options;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Top8OiSlotService
{
    public function computeAndStoreForDate(string $date, ?string $expiry = null, string $symbol = 'NIFTY'): int
    {
        $table = 'option_chains_history';
        $hasHistory = DB::table($table)
            ->where('trading_symbol', $symbol)
            ->whereBetween('captured_at', ["{$date} 09:00:00", "{$date} 15:35:00"])
            ->exists();

        if (!$hasHistory && $date === now('Asia/Kolkata')->toDateString()) {
            $table = 'option_chains';
        }

        if (!$expiry) {
            $expiry = DB::table($table)
                ->where('trading_symbol', $symbol)
                ->whereBetween('captured_at', ["{$date} 09:00:00", "{$date} 15:35:00"])
                ->where('expiry', '>=', $date)
                ->orderBy('expiry')
                ->value('expiry');
        }

        if (!$expiry) {
            return 0;
        }

        $allTs = DB::table($table)
            ->where('trading_symbol', $symbol)
            ->where('expiry', $expiry)
            ->whereBetween('captured_at', ["{$date} 09:15:00", "{$date} 15:35:00"])
            ->distinct()
            ->orderBy('captured_at')
            ->pluck('captured_at')
            ->toArray();

        if (count($allTs) < 2) {
            return 0;
        }

        // Sample first timestamp in each 5-minute bucket
        $ts5mList = [];
        $lastBucket = null;
        foreach ($allTs as $ts) {
            $c = Carbon::parse($ts);
            $bucket = $c->format('Y-m-d H:') . sprintf('%02d', intdiv((int) $c->format('i'), 5) * 5);
            if ($bucket !== $lastBucket) {
                $ts5mList[] = $ts;
                $lastBucket = $bucket;
            }
        }

        if (count($ts5mList) < 2) {
            return 0;
        }

        $rows = DB::table($table)
            ->where('trading_symbol', $symbol)
            ->where('expiry', $expiry)
            ->whereIn('captured_at', $ts5mList)
            ->get(['captured_at', 'strike_price', 'option_type', 'oi', 'ltp']);

        if ($rows->isEmpty()) {
            return 0;
        }

        $dataByTs = [];
        foreach ($rows as $r) {
            $key = ((int) $r->strike_price) . ' ' . $r->option_type;
            $dataByTs[$r->captured_at][$key] = $r;
        }

        // Build Top-8 items per 5m slot (>= 09:30)
        $slotsTop8 = [];
        $allStrikeRecords = [];
        $buildupRecords = ['LB' => [], 'SB' => [], 'SC' => [], 'LU' => []];

        for ($i = 1; $i < count($ts5mList); $i++) {
            $tPrev = $ts5mList[$i - 1];
            $tCurr = $ts5mList[$i];
            $slotTime = Carbon::parse($tCurr)->format('H:i');

            if ($slotTime <= '09:15') {
                continue;
            }

            $prevMap = $dataByTs[$tPrev] ?? [];
            $currMap = $dataByTs[$tCurr] ?? [];
            $diffs = [];

            foreach ($currMap as $k => $cRow) {
                if (!isset($prevMap[$k])) {
                    continue;
                }
                $pRow = $prevMap[$k];
                $dOi = (int) $cRow->oi - (int) $pRow->oi;
                $dLtp = round((float) $cRow->ltp - (float) $pRow->ltp, 2);
                if ($dOi === 0) {
                    continue;
                }
                $cls = $this->classifyBuildup($dOi, $dLtp);
                $valLakh = round(abs($dOi) / 100000, 2);

                $diffs[] = [
                    'strike'           => (int) $cRow->strike_price,
                    'option_type'      => $cRow->option_type,
                    'diff_oi'          => $dOi,
                    'diff_ltp'         => $dLtp,
                    'diff_oi_val_lakh' => $valLakh,
                    'cls'              => $cls,
                ];
            }

            usort($diffs, fn($a, $b) => abs($b['diff_oi']) <=> abs($a['diff_oi']));
            $top8 = array_slice($diffs, 0, 8);
            if (empty($top8)) {
                continue;
            }

            $slotsTop8[$slotTime] = $top8;

            foreach ($top8 as $item) {
                $allStrikeRecords[] = [
                    'strike' => $item['strike'],
                    'side'   => $item['option_type'],
                    'cls'    => $item['cls'],
                    'val'    => $item['diff_oi_val_lakh'],
                    'time'   => $slotTime,
                ];
                $buildupRecords[$item['cls']][] = [
                    'strike' => $item['strike'],
                    'side'   => $item['option_type'],
                    'val'    => $item['diff_oi_val_lakh'],
                    'time'   => $slotTime,
                ];
            }
        }

        if (empty($slotsTop8)) {
            return 0;
        }

        // Day Top-3 (>= 09:30)
        usort($allStrikeRecords, fn($a, $b) => $b['val'] <=> $a['val']);
        $top3Strikes = [];
        $seenStrike = [];
        foreach ($allStrikeRecords as $rec) {
            $k = "{$rec['strike']}_{$rec['side']}";
            if (!isset($seenStrike[$k])) {
                $seenStrike[$k] = true;
                $top3Strikes[] = $rec;
                if (count($top3Strikes) >= 3) {
                    break;
                }
            }
        }

        $top3Buildups = [];
        foreach (['LB', 'SB', 'SC', 'LU'] as $clsKey) {
            $list = $buildupRecords[$clsKey];
            usort($list, fn($a, $b) => $b['val'] <=> $a['val']);
            $top3Buildups[$clsKey] = array_slice($list, 0, 3);
        }

        $now = now('Asia/Kolkata');
        $upsertRows = [];

        foreach ($slotsTop8 as $slotTime => $top8) {
            $eval = $this->evaluateSlot($slotTime, $top8, $top3Strikes, $top3Buildups);
            $upsertRows[] = [
                'underlying_symbol' => $symbol,
                'trade_date'        => $date,
                'slot_time'         => $slotTime,
                'expiry'            => $expiry,
                'prob_pct'          => $eval['prob_pct'],
                'direction'         => $eval['direction'],
                'role_tag'          => $eval['role_tag'],
                'signal_state'      => $eval['signal_state'],
                'signal_tier'       => $eval['signal_tier'],
                'alert_title'       => $eval['alert_title'],
                'ce_dom_buildup'    => $eval['ce_dom_buildup'],
                'ce_oi_lakh'        => $eval['ce_oi_lakh'],
                'ce_cnt'            => $eval['ce_cnt'],
                'pe_dom_buildup'    => $eval['pe_dom_buildup'],
                'pe_oi_lakh'        => $eval['pe_oi_lakh'],
                'pe_cnt'            => $eval['pe_cnt'],
                'has_500'           => $eval['has_500'],
                'is_day_top3'       => $eval['is_day_top3'],
                'top8_items_json'   => json_encode($top8),
                'day_top3_json'     => json_encode($top3Strikes),
                'created_at'        => $now,
                'updated_at'        => $now,
            ];
        }

        DB::table('top8_oi_slots')->upsert(
            $upsertRows,
            ['underlying_symbol', 'expiry', 'trade_date', 'slot_time'],
            [
                'prob_pct', 'direction', 'role_tag', 'signal_state', 'signal_tier',
                'alert_title', 'ce_dom_buildup', 'ce_oi_lakh', 'ce_cnt',
                'pe_dom_buildup', 'pe_oi_lakh', 'pe_cnt', 'has_500', 'is_day_top3',
                'top8_items_json', 'day_top3_json', 'updated_at',
            ]
        );

        return count($upsertRows);
    }

    private function classifyBuildup(int $diffOi, float $diffLtp): string
    {
        if ($diffOi > 0 && $diffLtp >= 0) return 'LB';
        if ($diffOi > 0 && $diffLtp < 0)  return 'SB';
        if ($diffOi < 0 && $diffLtp >= 0) return 'SC';
        return 'LU';
    }

    private function evaluateSlot(string $slotTime, array $top8, array $top3Strikes, array $top3Buildups): array
    {
        $b = [
            'CE' => ['LB' => ['cnt' => 0, 'val' => 0.0], 'SB' => ['cnt' => 0, 'val' => 0.0], 'SC' => ['cnt' => 0, 'val' => 0.0], 'LU' => ['cnt' => 0, 'val' => 0.0]],
            'PE' => ['LB' => ['cnt' => 0, 'val' => 0.0], 'SB' => ['cnt' => 0, 'val' => 0.0], 'SC' => ['cnt' => 0, 'val' => 0.0], 'LU' => ['cnt' => 0, 'val' => 0.0]],
        ];

        $totalVal = 0.0;
        $has500 = false;
        $has500Strong = false;
        $hitTop3Strike = false;

        foreach ($top8 as $item) {
            $side = ($item['option_type'] === 'PE') ? 'PE' : 'CE';
            $cls = $item['cls'];
            $val = (float) $item['diff_oi_val_lakh'];
            $strike = (int) $item['strike'];

            $b[$side][$cls]['cnt']++;
            $b[$side][$cls]['val'] += $val;
            $totalVal += $val;

            if ($strike > 0 && $strike % 500 === 0) {
                $has500 = true;
                if ($cls === 'SC' || $cls === 'SB') {
                    $has500Strong = true;
                }
            }

            foreach ($top3Strikes as $t3) {
                if ($t3['time'] === $slotTime && $t3['strike'] === $strike && $t3['side'] === $side) {
                    $hitTop3Strike = true;
                    break;
                }
            }
        }

        $hitTop3Bld = false;
        foreach (['LB', 'SB', 'SC', 'LU'] as $k) {
            foreach ($top3Buildups[$k] as $x) {
                if ($x['time'] === $slotTime) {
                    $hitTop3Bld = true;
                    break 2;
                }
            }
        }
        $isDayTop3 = $hitTop3Strike || $hitTop3Bld;

        $bullVal = $b['CE']['SC']['val'] + $b['CE']['LB']['val'] + $b['PE']['SB']['val'] + $b['PE']['LU']['val'];
        $bearVal = $b['PE']['SC']['val'] + $b['PE']['LB']['val'] + $b['CE']['SB']['val'] + $b['CE']['LU']['val'];
        $bullPct = $totalVal > 0 ? (int) round(($bullVal / $totalVal) * 100) : 0;
        $bearPct = $totalVal > 0 ? (int) round(($bearVal / $totalVal) * 100) : 0;
        $isBullDom = $bullVal >= $bearVal;
        $domDirVal = $isBullDom ? $bullVal : $bearVal;

        $buyerForce = $isBullDom ? ($b['CE']['LB']['val'] + $b['CE']['SC']['val']) : ($b['PE']['LB']['val'] + $b['PE']['SC']['val']);
        $sellerForce = $isBullDom ? $b['PE']['SB']['val'] : $b['CE']['SB']['val'];
        $roleTag = $buyerForce > $sellerForce ? 'BUYERS' : 'SELLERS';

        $pDir = $totalVal > 0 ? (int) round(($domDirVal / $totalVal) * 35) : 0;
        $maxBucketCnt = max(
            $b['CE']['LB']['cnt'], $b['CE']['SB']['cnt'], $b['CE']['SC']['cnt'], $b['CE']['LU']['cnt'],
            $b['PE']['LB']['cnt'], $b['PE']['SB']['cnt'], $b['PE']['SC']['cnt'], $b['PE']['LU']['cnt']
        );
        $pConc = $maxBucketCnt >= 5 ? 20 : ($maxBucketCnt === 4 ? 15 : ($maxBucketCnt === 3 ? 10 : 0));

        $ceOppBearCnt = $b['CE']['SB']['cnt'] + $b['CE']['LU']['cnt'];
        $peOppBullCnt = $b['PE']['SB']['cnt'] + $b['PE']['LU']['cnt'];
        $bullConfl = ($b['CE']['LB']['cnt'] + $b['CE']['SC']['cnt']) >= 3 && $peOppBullCnt >= 2;
        $bearConfl = ($b['PE']['LB']['cnt'] + $b['PE']['SC']['cnt']) >= 3 && $ceOppBearCnt >= 2;
        $bullRev = $b['PE']['LU']['cnt'] >= 2 && ($b['PE']['SB']['cnt'] >= 2 || ($b['CE']['LB']['cnt'] + $b['CE']['SC']['cnt']) >= 2);
        $bearRev = $b['CE']['LU']['cnt'] >= 2 && ($b['CE']['SB']['cnt'] >= 2 || ($b['PE']['LB']['cnt'] + $b['PE']['SC']['cnt']) >= 2);
        $pConfl = ($bullConfl || $bearConfl) ? 20 : (($bullRev || $bearRev) ? 15 : 0);

        $p500 = $has500Strong ? 15 : ($has500 ? 8 : 0);
        $pTop3 = $isDayTop3 ? 10 : 0;
        $straddlePenalty = (($b['CE']['SB']['cnt'] >= 3 && $b['PE']['SB']['cnt'] >= 3) || ($b['CE']['LU']['cnt'] + $b['PE']['LU']['cnt']) >= 5) ? -20 : 0;
        $probPct = max(0, min(100, $pDir + $pConc + $pConfl + $p500 + $pTop3 + $straddlePenalty));

        $state = 'NONE';
        $tier = 'NONE';
        $shortTitle = null;

        if ($b['CE']['SC']['cnt'] >= 4 && $bullPct >= 65) {
            $state = 'BULL_PANIC';
            $tier = ($b['CE']['SC']['cnt'] >= 5 || $probPct >= 75) ? 'HIGH' : 'MODERATE';
            $shortTitle = "CE COVER {$b['CE']['SC']['cnt']}/8";
        } elseif ($b['PE']['SC']['cnt'] >= 4 && $bearPct >= 65) {
            $state = 'BEAR_PANIC';
            $tier = ($b['PE']['SC']['cnt'] >= 5 || $probPct >= 75) ? 'HIGH' : 'MODERATE';
            $shortTitle = "PE COVER {$b['PE']['SC']['cnt']}/8";
        } elseif ($b['CE']['LB']['cnt'] >= 3 && $peOppBullCnt >= 2 && $bullPct >= 65) {
            $state = 'BULL_PANIC';
            $tier = ($b['CE']['LB']['cnt'] >= 4 || $probPct >= 75) ? 'HIGH' : 'MODERATE';
            $shortTitle = "CE MOM {$b['CE']['LB']['cnt']}/8";
        } elseif ($b['PE']['LB']['cnt'] >= 3 && $ceOppBearCnt >= 2 && $bearPct >= 65) {
            $state = 'BEAR_PANIC';
            $tier = ($b['PE']['LB']['cnt'] >= 4 || $probPct >= 75) ? 'HIGH' : 'MODERATE';
            $shortTitle = "PE MOM {$b['PE']['LB']['cnt']}/8";
        } elseif ($b['CE']['SB']['cnt'] >= 5 && $bearPct >= 70) {
            $state = 'BEAR_PANIC';
            $tier = 'MODERATE';
            $shortTitle = "CE WALL {$b['CE']['SB']['cnt']}/8";
        } elseif ($b['PE']['SB']['cnt'] >= 5 && $bullPct >= 70) {
            $state = 'BULL_PANIC';
            $tier = 'MODERATE';
            $shortTitle = "PE WALL {$b['PE']['SB']['cnt']}/8";
        } elseif ($bearRev && $bearPct >= 65) {
            $state = 'BEAR_PANIC';
            $tier = 'MODERATE';
            $shortTitle = "CE UNW {$b['CE']['LU']['cnt']}/8";
        } elseif ($bullRev && $bullPct >= 65) {
            $state = 'BULL_PANIC';
            $tier = 'MODERATE';
            $shortTitle = "PE UNW {$b['PE']['LU']['cnt']}/8";
        }

        $ceDom = $this->dominantSide($b['CE']);
        $peDom = $this->dominantSide($b['PE']);

        return [
            'prob_pct'       => $probPct,
            'direction'      => $isBullDom ? 'BUY' : 'SELL',
            'role_tag'       => $roleTag,
            'signal_state'   => $state,
            'signal_tier'    => $tier,
            'alert_title'    => $shortTitle,
            'ce_dom_buildup' => $ceDom['cnt'] > 0 ? $ceDom['key'] : null,
            'ce_oi_lakh'     => round($ceDom['val'], 2),
            'ce_cnt'         => $ceDom['cnt'],
            'pe_dom_buildup' => $peDom['cnt'] > 0 ? $peDom['key'] : null,
            'pe_oi_lakh'     => round($peDom['val'], 2),
            'pe_cnt'         => $peDom['cnt'],
            'has_500'        => $has500,
            'is_day_top3'    => $isDayTop3,
        ];
    }

    private function dominantSide(array $sideBuckets): array
    {
        $bestKey = 'LB';
        $bestVal = -1.0;
        $totVal = 0.0;
        $totCnt = 0;

        foreach (['SC', 'LB', 'SB', 'LU'] as $k) {
            $v = $sideBuckets[$k]['val'];
            $c = $sideBuckets[$k]['cnt'];
            $totVal += $v;
            $totCnt += $c;
            if ($v > $bestVal) {
                $bestVal = $v;
                $bestKey = $k;
            }
        }

        return ['key' => $bestKey, 'val' => $totVal, 'cnt' => $totCnt];
    }
}
