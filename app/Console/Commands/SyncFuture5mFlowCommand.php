<?php

namespace App\Console\Commands;

use App\Models\Future5mFlowCandle;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SyncFuture5mFlowCommand extends Command
{
    protected $signature = 'future-flow:sync
        {--date= : Trade date (YYYY-MM-DD, defaults to today IST)}
        {--symbol=NIFTY : Symbol (default NIFTY)}';

    protected $description = 'Build and upsert future_5m_flow_candles server-side from order_flow_5m_candles, oi_5m_summary, volume_profile_shape_snapshots, and market_story_5m_snapshots (no browser dependency).';

    public function handle(): int
    {
        if (!Schema::hasTable('future_5m_flow_candles') || !Schema::hasTable('order_flow_5m_candles')) {
            $this->warn('Required tables missing.');
            return self::SUCCESS;
        }

        $date = $this->option('date')
            ? Carbon::parse((string) $this->option('date'), 'Asia/Kolkata')->toDateString()
            : Carbon::now('Asia/Kolkata')->toDateString();
        $symbol = strtoupper((string) $this->option('symbol'));

        $ofRows = DB::table('order_flow_5m_candles')
            ->whereDate('trade_date', $date)
            ->where('symbol', $symbol)
            ->where('window_time', '>=', '09:15')
            ->where('window_time', '<=', '15:35')
            ->orderBy('window_time')
            ->get();

        if ($ofRows->isEmpty()) {
            $this->line("[{$date} {$symbol}] 0 rows in order_flow_5m_candles — nothing to sync.");
            return self::SUCCESS;
        }

        // Determine active expiry strictly (>= trade_date, fallback to earliest present)
        $expiry = null;
        if (Schema::hasTable('oi_5m_summary')) {
            $expiry = DB::table('oi_5m_summary')
                ->whereDate('trade_date', $date)
                ->where('symbol', $symbol)
                ->where('expiry_date', '>=', $date)
                ->min('expiry_date');
            if (!$expiry) {
                $expiry = DB::table('oi_5m_summary')
                    ->whereDate('trade_date', $date)
                    ->where('symbol', $symbol)
                    ->min('expiry_date');
            }
        }
        $expiry = $expiry ? Carbon::parse($expiry)->toDateString() : $date;

        // Preload OI 5m locked to active expiry
        $oiMap = [];
        if (Schema::hasTable('oi_5m_summary')) {
            $oiQ = DB::table('oi_5m_summary')
                ->whereDate('trade_date', $date)
                ->where('symbol', $symbol)
                ->where('expiry_date', $expiry)
                ->orderBy('bar_time')
                ->get();
            foreach ($oiQ as $r) {
                $oiMap[substr((string) $r->bar_time, 0, 5)] = $r;
            }
        }

        // Preload Market Story 5m snapshots for Nifty50 stock weight & Option flow %
        $storyMap = [];
        if (Schema::hasTable('market_story_5m_snapshots')) {
            $stQ = DB::table('market_story_5m_snapshots')
                ->whereDate('trade_date', $date)
                ->where('symbol', $symbol)
                ->orderBy('bar_time')
                ->get();
            foreach ($stQ as $r) {
                $storyMap[substr((string) $r->bar_time, 0, 5)] = $r;
            }
        }

        // Compute session ranks for total_qty, positive delta, and negative delta
        $vols = [];
        $posDeltas = [];
        $negDeltas = [];
        foreach ($ofRows as $r) {
            $hm = substr((string) $r->window_time, 0, 5);
            $vols[$hm] = (float) ($r->total_qty ?? 0);
            $d = (float) ($r->net_delta ?? 0);
            if ($d > 0) {
                $posDeltas[$hm] = $d;
            } elseif ($d < 0) {
                $negDeltas[$hm] = abs($d);
            }
        }
        arsort($vols);
        arsort($posDeltas);
        arsort($negDeltas);

        $volRanks = [];
        $rank = 1;
        foreach (array_keys($vols) as $hm) {
            $volRanks[$hm] = $rank++;
        }
        $posRanks = [];
        $rank = 1;
        foreach (array_keys($posDeltas) as $hm) {
            $posRanks[$hm] = $rank++;
        }
        $negRanks = [];
        $rank = 1;
        foreach (array_keys($negDeltas) as $hm) {
            $negRanks[$hm] = $rank++;
        }

        $now = now();
        $upsertRows = [];

        foreach ($ofRows as $r) {
            $hm = substr((string) $r->window_time, 0, 5);
            $open = (float) ($r->open_price ?? 0);
            $high = (float) ($r->high_price ?? $open);
            $low = (float) ($r->low_price ?? $open);
            $close = (float) ($r->close_price ?? $open);
            $span = round(max(0.0, $high - $low), 2);
            $body = round(abs($close - $open), 2);
            $upperWick = round(max(0.0, $high - max($open, $close)), 2);
            $lowerWick = round(max(0.0, min($open, $close) - $low), 2);
            $isUp = $close >= $open ? 1 : 0;

            $buyQty = (int) ($r->buy_qty ?? 0);
            $sellQty = (int) ($r->sell_qty ?? 0);
            $totalQty = (int) ($r->total_qty ?? ($buyQty + $sellQty));
            $buyTrades = (int) ($r->buy_trades ?? 0);
            $sellTrades = (int) ($r->sell_trades ?? 0);
            $totalTrades = max(1, $buyTrades + $sellTrades);
            $netDelta = (int) ($r->net_delta ?? ($buyQty - $sellQty));

            $oi = $oiMap[$hm] ?? null;
            $oiTotalSkew = $oi && $oi->oisq_total_pct !== null ? round((float) $oi->oisq_total_pct, 2) : null;
            $oiBias = $oiTotalSkew !== null
                ? ($oiTotalSkew > 2 ? 'BULL' : ($oiTotalSkew < -2 ? 'BEAR' : 'NEUTRAL'))
                : null;

            $st = $storyMap[$hm] ?? null;
            $stkUp = $this->extractFactorPct($st, 21);
            $stkDn = $stkUp !== null ? max(0.0, round(100.0 - $stkUp, 2)) : null;
            $optUp = $this->extractFactorPct($st, 22);
            $optDn = $optUp !== null ? max(0.0, round(100.0 - $optUp, 2)) : null;
            $optVerdict = $optUp !== null
                ? ($optUp > 70 ? 'STRONG_BULL' : ($optDn > 70 ? 'STRONG_BEAR' : 'MIXED'))
                : null;

            $vRank = $volRanks[$hm] ?? 99;
            $pRank = $posRanks[$hm] ?? null;
            $nRank = $negRanks[$hm] ?? null;
            $isHighVol = $vRank <= 10;

            $eventShort = strtoupper(trim((string) ($r->event_short ?? '')));
            $situation = $eventShort !== ''
                ? substr($eventShort, 0, 32)
                : ($isUp ? 'CLEAN_BULL' : 'CLEAN_BEAR');

            $candleTs = Carbon::parse("{$date} {$hm}:00", 'Asia/Kolkata')->timestamp * 1000;

            $upsertRows[] = [
                'symbol'              => $symbol,
                'trade_date'          => $date,
                'expiry'              => $expiry,
                'candle_time'         => $hm,
                'candle_ts'           => $candleTs,
                'open'                => round($open, 2),
                'high'                => round($high, 2),
                'low'                 => round($low, 2),
                'close'               => round($close, 2),
                'is_price_up'         => $isUp,
                'price_span'          => $span,
                'body_size'           => $body,
                'upper_wick'          => $upperWick,
                'lower_wick'          => $lowerWick,
                'buy_qty'             => $buyQty,
                'sell_qty'            => $sellQty,
                'buy_trades'          => $buyTrades,
                'sell_trades'         => $sellTrades,
                'avg_clip_qty'        => round($totalQty / $totalTrades, 2),
                'total_qty'           => $totalQty,
                'net_delta'           => $netDelta,
                'running_cvd'         => (int) ($r->cvd ?? 0),
                'buy_sell_ratio'      => $sellQty > 0 ? round($buyQty / $sellQty, 3) : ($buyQty > 0 ? 9.99 : 1.0),
                'vol_rank'            => $vRank,
                'pos_delta_rank'      => $pRank,
                'neg_delta_rank'      => $nRank,
                'is_high_vol'         => $isHighVol ? 1 : 0,
                'iceberg_buy'         => $isUp ? (int) ($r->iceberg_count ?? 0) : 0,
                'iceberg_sell'        => $isUp ? 0 : (int) ($r->iceberg_count ?? 0),
                'spoof_count'         => (int) ($r->spoof_count ?? 0),
                'is_stealth_slicing'  => (int) ($r->is_stealth_slicing ?? 0),
                'atm_strike'          => $oi ? (int) ($oi->atm_strike ?? 0) : null,
                'pcr'                 => $oi && $oi->pcr_oi !== null ? round((float) $oi->pcr_oi, 3) : null,
                'oi_diff_pct'         => $oiTotalSkew,
                'oi_bias'             => $oiBias ?: 'NEUTRAL',
                'opt_up_wt'           => $optUp,
                'opt_down_wt'         => $optDn,
                'opt_verdict'         => $optVerdict,
                'stk_up_wt'           => $stkUp,
                'stk_down_wt'         => $stkDn,
                'situation'           => $situation,
                'body_story'          => $r->event_tag ? mb_substr((string) $r->event_tag, 0, 64) : null,
                'tier'                => $isHighVol ? 'HIGH_VOL' : 'STANDARD',
                'confluence_score'    => (int) min(100, abs((float) ($st->score_5m ?? 0))),
                'raw_meta_json'       => json_encode(['synced_by' => 'future-flow:sync', 'symbol' => $symbol]),
                'created_at'          => $now,
                'updated_at'          => $now,
            ];
        }

        if (!empty($upsertRows)) {
            Future5mFlowCandle::upsert(
                $upsertRows,
                ['symbol', 'trade_date', 'expiry', 'candle_time'],
                [
                    'candle_ts', 'open', 'high', 'low', 'close', 'is_price_up',
                    'price_span', 'body_size', 'upper_wick', 'lower_wick',
                    'buy_qty', 'sell_qty', 'buy_trades', 'sell_trades', 'avg_clip_qty',
                    'total_qty', 'net_delta', 'running_cvd', 'buy_sell_ratio',
                    'vol_rank', 'pos_delta_rank', 'neg_delta_rank', 'is_high_vol',
                    'iceberg_buy', 'iceberg_sell', 'spoof_count', 'is_stealth_slicing',
                    'atm_strike', 'pcr', 'oi_diff_pct', 'oi_bias',
                    'opt_up_wt', 'opt_down_wt', 'opt_verdict', 'stk_up_wt', 'stk_down_wt',
                    'situation', 'body_story', 'tier', 'confluence_score', 'raw_meta_json', 'updated_at',
                ]
            );
        }

        $this->info("[{$date} {$symbol}] Synced " . count($upsertRows) . " future_5m_flow_candles (expiry={$expiry}).");
        return self::SUCCESS;
    }

    private function extractFactorPct($storyRow, int $factorId): ?float
    {
        if (!$storyRow || empty($storyRow->factors_json)) {
            return null;
        }
        $factors = is_array($storyRow->factors_json)
            ? $storyRow->factors_json
            : json_decode((string) $storyRow->factors_json, true);
        if (!is_array($factors)) {
            return null;
        }
        foreach ($factors as $f) {
            if ((int) ($f['id'] ?? 0) !== $factorId) {
                continue;
            }
            if (preg_match('/(\d+(?:\.\d+)?)\s*%/', (string) ($f['raw'] ?? ''), $m)) {
                return round((float) $m[1], 2);
            }
        }
        return null;
    }
}
