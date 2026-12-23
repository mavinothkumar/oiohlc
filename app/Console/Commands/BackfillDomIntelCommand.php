<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BackfillDomIntelCommand extends Command
{
    protected $signature = 'orderflow:backfill-dom-intel
        {--date= : Specific trade_date YYYY-MM-DD (defaults to yesterday)}
        {--symbol=ALL : NIFTY, BANKNIFTY, or ALL}
        {--prune : Delete rows outside 09:00-15:45 IST}';

    protected $description = 'Backfill MTF confluence, market state, regime, A/D phase, reversal probabilities, and micro-event counts for 1m DOM snapshots';

    public function handle(): int
    {
        $date = $this->option('date')
            ? Carbon::parse($this->option('date'))->toDateString()
            : Carbon::yesterday('Asia/Kolkata')->toDateString();

        $symOpt = strtoupper((string) $this->option('symbol'));
        $symbols = $symOpt === 'ALL' ? ['NIFTY', 'BANKNIFTY'] : [$symOpt];

        if ($this->option('prune')) {
            $deleted = DB::table('order_flow_dom_snapshots_1m')
                ->where('trade_date', $date)
                ->whereIn('symbol', $symbols)
                ->where(function ($q) {
                    $q->where('minute_time', '<', '09:00')
                      ->orWhere('minute_time', '>', '15:45');
                })
                ->delete();
            $this->info("Pruned {$deleted} out-of-session rows for {$date} (" . implode(', ', $symbols) . ").");
        }

        foreach ($symbols as $symbol) {
            $rows = DB::table('order_flow_dom_snapshots_1m')
                ->where('symbol', $symbol)
                ->where('trade_date', $date)
                ->where('minute_time', '>=', '09:00')
                ->where('minute_time', '<=', '15:45')
                ->where('ltp', '>', 0)
                ->orderBy('minute_time')
                ->get();

            if ($rows->isEmpty()) {
                $this->warn("No in-session rows for {$symbol} on {$date}.");
                continue;
            }

            // Aggregate micro-event counts per minute for exact sync
            $sweepByMin = [];
            if (Schema::hasTable('order_flow_micro_events')) {
                $sw = DB::table('order_flow_micro_events')
                    ->where('symbol', $symbol)
                    ->where('trade_date', $date)
                    ->where('event_type', 'LIQ_SWEEP')
                    ->select('minute_time', DB::raw('COUNT(*) as cnt'))
                    ->groupBy('minute_time')
                    ->get();
                foreach ($sw as $s) {
                    $sweepByMin[$s->minute_time] = (int) $s->cnt;
                }
            }

            $list = $rows->values()->all();
            $updated = 0;

            foreach ($list as $idx => $r) {
                $mt = substr((string) $r->minute_time, 0, 5);
                $slice15 = array_slice($list, max(0, $idx - 14), min(15, $idx + 1));
                $slice5  = array_slice($list, max(0, $idx - 4), min(5, $idx + 1));

                $first = $slice15[0];
                $priceDelta15 = (float) ($r->close_price ?? $r->ltp) - (float) ($first->open_price ?? $first->ltp);
                $cvdDelta15 = (int) ($r->cvd ?? 0) - (int) ($first->cvd ?? 0);

                $highs = array_filter(array_map(fn ($x) => (float) ($x->high_price ?: $x->ltp), $slice15));
                $lows  = array_filter(array_map(fn ($x) => (float) ($x->low_price ?: $x->ltp), $slice15));
                $range15 = ($highs && $lows) ? (max($highs) - min($lows)) : 0.0;

                $ranges = array_map(fn ($x) => max(0.0, (float) ($x->high_price ?: $x->ltp) - (float) ($x->low_price ?: $x->ltp)), $slice15);
                $avgAtr = count($ranges) ? array_sum($ranges) / count($ranges) : 0.0;

                $depths = array_filter(array_map(fn ($x) => (int) ($x->total_bid_depth ?? 0) + (int) ($x->total_ask_depth ?? 0), $slice15));
                $avgDepth = count($depths) ? array_sum($depths) / count($depths) : 0.0;
                $curDepth = (int) ($r->total_bid_depth ?? 0) + (int) ($r->total_ask_depth ?? 0);

                // Scale thresholds for BANKNIFTY (~2x index price vs NIFTY)
                $scale = $symbol === 'BANKNIFTY' ? 2.0 : 1.0;

                $trendAxis = 'RANGE';
                if ($priceDelta15 >= 12 * $scale && $cvdDelta15 > 0) $trendAxis = 'TREND_UP';
                elseif ($priceDelta15 <= -12 * $scale && $cvdDelta15 < 0) $trendAxis = 'TREND_DOWN';

                $volAxis = 'NORMAL_VOL';
                if ($avgAtr > 0 && $avgAtr <= 4.0 * $scale) $volAxis = 'LOW_VOL';
                elseif ($avgAtr >= 12.0 * $scale) $volAxis = 'HIGH_VOL';

                $bookAxis = 'NORMAL_BOOK';
                if ($avgDepth > 0 && $curDepth >= $avgDepth * 1.25) $bookAxis = 'THICK_BOOK';
                elseif ($avgDepth > 0 && $curDepth <= $avgDepth * 0.75) $bookAxis = 'THIN_BOOK';

                $regimeLabel = "{$trendAxis} | {$volAxis} | {$bookAxis}";

                // A/D Phase
                $adPhase = 'NEUTRAL';
                $tightRange = $range15 > 0 && $range15 <= 22 * $scale;
                if (count($slice15) >= 3) {
                    if ($tightRange && $priceDelta15 <= 4 * $scale && $cvdDelta15 > 1000) $adPhase = 'ACCUMULATION';
                    elseif ($tightRange && $priceDelta15 >= -4 * $scale && $cvdDelta15 < -1000) $adPhase = 'DISTRIBUTION';
                    elseif ($priceDelta15 >= 12 * $scale && $cvdDelta15 > 500) $adPhase = 'MARKUP';
                    elseif ($priceDelta15 <= -12 * $scale && $cvdDelta15 < -500) $adPhase = 'MARKDOWN';
                }

                // MTF Rollup (1m, 3m, 5m, 15m)
                $tfs = [];
                $bullCnt = 0;
                $bearCnt = 0;
                foreach ([1, 3, 5, 15] as $win) {
                    $s = array_slice($list, max(0, $idx - ($win - 1)), min($win, $idx + 1));
                    $buy = 0; $sell = 0; $obiSum = 0; $obiN = 0;
                    foreach ($s as $x) {
                        $buy += (int) ($x->min_buy_qty ?? 0);
                        $sell += (int) ($x->min_sell_qty ?? 0);
                        if ($x->obi_ratio !== null) {
                            $obiSum += (float) $x->obi_ratio;
                            $obiN++;
                        }
                    }
                    $tot = $buy + $sell;
                    $delta = $buy - $sell;
                    $dr = $tot > 0 ? round($delta / $tot, 3) : 0.0;
                    $cvdDiff = (int) ($s[count($s) - 1]->cvd ?? 0) - (int) ($s[0]->cvd ?? 0);
                    $cvdTrend = $cvdDiff > 500 ? 'UP' : ($cvdDiff < -500 ? 'DOWN' : 'FLAT');
                    $bias = $dr >= 0.12 ? 'BULL' : ($dr <= -0.12 ? 'BEAR' : 'NEUTRAL');
                    if ($bias === 'BULL') $bullCnt++;
                    if ($bias === 'BEAR') $bearCnt++;
                    $tfs["{$win}m"] = [
                        'tf' => "{$win}m",
                        'bars' => count($s),
                        'buy' => $buy,
                        'sell' => $sell,
                        'delta' => $delta,
                        'deltaRatio' => $dr,
                        'bias' => $bias,
                        'cvdTrend' => $cvdTrend,
                        'obi' => $obiN > 0 ? round($obiSum / $obiN, 2) : 1.0,
                    ];
                }
                $alignment = $bullCnt >= 3 ? "{$bullCnt}/4 BULL" : ($bearCnt >= 3 ? "{$bearCnt}/4 BEAR" : ($bullCnt > $bearCnt ? "{$bullCnt}/4 LEAN BULL" : ($bearCnt > $bullCnt ? "{$bearCnt}/4 LEAN BEAR" : 'MIXED')));
                $mtfJson = [
                    'updated_at' => $mt,
                    'alignment' => $alignment,
                    'bull_count' => $bullCnt,
                    'bear_count' => $bearCnt,
                    'timeframes' => $tfs,
                ];

                // Reversal Probability (0-100)
                $bullRev = 0; $bearRev = 0;
                if ($priceDelta15 <= -6 * $scale && $cvdDelta15 > 1000) $bullRev += 25;
                if ($priceDelta15 >= 6 * $scale && $cvdDelta15 < -1000) $bearRev += 25;
                if (count($slice5) >= 2) {
                    $prev = $slice5[count($slice5) - 2];
                    if ((int) ($prev->min_sell_qty ?? 0) > 1500 && (int) ($r->min_sell_qty ?? 0) < (int) $prev->min_sell_qty * 0.65 && $priceDelta15 <= 0) $bullRev += 20;
                    if ((int) ($prev->min_buy_qty ?? 0) > 1500 && (int) ($r->min_buy_qty ?? 0) < (int) $prev->min_buy_qty * 0.65 && $priceDelta15 >= 0) $bearRev += 20;
                }
                if ((int) ($r->iceberg_max_score ?? 0) >= 60) {
                    if ($adPhase === 'ACCUMULATION') $bullRev += 20;
                    if ($adPhase === 'DISTRIBUTION') $bearRev += 20;
                }
                if ((float) ($r->obi_ratio ?? 1) >= 1.35 && $priceDelta15 < 0) $bullRev += 15;
                if ((float) ($r->obi_ratio ?? 1) <= 0.72 && $priceDelta15 > 0) $bearRev += 15;
                $bullRev = min(100, $bullRev);
                $bearRev = min(100, $bearRev);

                // Market State
                $marketState = 'CONSOLIDATION';
                if ($bullRev >= 65 && $bullRev >= $bearRev + 10) $marketState = 'REVERSAL_CANDIDATE_UP';
                elseif ($bearRev >= 65 && $bearRev >= $bullRev + 10) $marketState = 'REVERSAL_CANDIDATE_DOWN';
                elseif ($volAxis === 'LOW_VOL' && $range15 > 0 && $range15 <= 12 * $scale) $marketState = 'VOL_COMPRESSION';
                elseif ($trendAxis === 'TREND_UP' || ($bullCnt >= 3 && $priceDelta15 > 5 * $scale)) $marketState = 'EXPANSION_UP';
                elseif ($trendAxis === 'TREND_DOWN' || ($bearCnt >= 3 && $priceDelta15 < -5 * $scale)) $marketState = 'EXPANSION_DOWN';

                // Only fill missing Phase-2/MTF fields (preserve richer live browser values!), always sync sweep count
                $upd = [];
                if (empty($r->mtf_confluence_json)) $upd['mtf_confluence_json'] = json_encode($mtfJson);
                if (empty($r->market_state)) $upd['market_state'] = $marketState;
                if (empty($r->regime_label)) $upd['regime_label'] = $regimeLabel;
                if (empty($r->ad_phase)) $upd['ad_phase'] = $adPhase;
                if ((int) ($r->bull_rev_prob ?? 0) === 0 && $bullRev > 0) $upd['bull_rev_prob'] = $bullRev;
                if ((int) ($r->bear_rev_prob ?? 0) === 0 && $bearRev > 0) $upd['bear_rev_prob'] = $bearRev;
                if (isset($sweepByMin[$mt]) && $sweepByMin[$mt] > (int) ($r->sweep_events_count ?? 0)) {
                    $upd['sweep_events_count'] = $sweepByMin[$mt];
                }

                if ($upd) {
                    DB::table('order_flow_dom_snapshots_1m')
                        ->where('id', $r->id)
                        ->update($upd);
                    $updated++;
                }
            }

            $this->info("Backfilled {$updated}/{$rows->count()} rows for {$symbol} on {$date}.");
        }

        return self::SUCCESS;
    }
}
