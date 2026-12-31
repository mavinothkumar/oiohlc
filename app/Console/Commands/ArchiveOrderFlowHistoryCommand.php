<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ArchiveOrderFlowHistoryCommand extends Command
{
    protected $signature = 'orderflow:archive-history {--before= : Archive rows strictly before YYYY-MM-DD (defaults to today IST)} {--include-today : Also archive today\'s completed session (use after market close)}';

    protected $description = 'Archive past-day live order flow tables into *_history tables to keep live queries fast';

    public function handle(): int
    {
        if ($this->option('before')) {
            $cutoffDate = Carbon::parse($this->option('before'))->toDateString();
        } elseif ($this->option('include-today')) {
            $cutoffDate = Carbon::tomorrow('Asia/Kolkata')->toDateString();
        } else {
            $cutoffDate = Carbon::today('Asia/Kolkata')->toDateString();
        }

        $this->info("Archiving order flow live rows with trade_date < {$cutoffDate}...");

        $candleColumns = [
            'trade_date', 'symbol', 'window_time', 'buy_qty', 'sell_qty', 'total_qty',
            'net_delta', 'cvd', 'buy_trades', 'sell_trades', 'dominance_ratio', 'dominant_side',
            'open_price', 'high_price', 'low_price', 'close_price', 'price_change', 'price_range',
            'event_short', 'event_tag', 'final_dynamics', 'is_alert', 'is_stealth_slicing',
            'vol_coil_count', 'bear_abs_count', 'bull_abs_count', 'iceberg_count', 'spoof_count',
            'intra_bar_history_json', 'created_at', 'updated_at',
        ];

        $summaryColumns = [
            'trade_date', 'symbol', 'total_buy_qty', 'total_sell_qty', 'total_vol',
            'total_buy_trades', 'total_sell_trades', 'total_trades', 'net_cvd', 'session_ratio',
            'dominant_side', 'bias_label', 'total_30_bid', 'total_30_ask',
            'vpoc_price', 'vpoc_qty', 'poc_price', 'poc_qty',
            'top5_buys_json', 'top5_sells_json', 'highest_traded_ask_json', 'highest_traded_bid_json',
            'created_at', 'updated_at',
        ];

        $movedCandles = $this->archiveUniqueTable(
            'order_flow_5m_candles',
            'order_flow_5m_candles_history',
            $cutoffDate,
            $candleColumns,
            ['trade_date', 'symbol', 'window_time']
        );

        $movedSummaries = $this->archiveUniqueTable(
            'order_flow_session_summaries',
            'order_flow_session_summaries_history',
            $cutoffDate,
            $summaryColumns,
            ['trade_date', 'symbol']
        );

        $movedAlerts = $this->archiveAlertTable($cutoffDate);

        $domColumns = [
            'symbol', 'source', 'instrument', 'trade_date', 'minute_time',
            'ltp', 'index_ltp', 'atp', 'vtt', 'tbq', 'tsq',
            'best_bid', 'best_ask', 'spread', 'micro_price', 'mid_price',
            'open_price', 'high_price', 'low_price', 'close_price',
            'cum_buy_qty', 'cum_sell_qty', 'cum_net_delta',
            'min_buy_qty', 'min_sell_qty', 'min_net_delta',
            'min_buy_trades', 'min_sell_trades',
            'min_big_buy_qty', 'min_big_sell_qty', 'min_big_buy_count', 'min_big_sell_count',
            'min_whale_buy_qty', 'min_whale_sell_qty', 'cvd',
            'total_bid_depth', 'total_ask_depth', 'obi_ratio',
            'obi_5', 'obi_10', 'obi_20', 'obi_30', 'book_slope_ratio',
            'bid_levels_count', 'ask_levels_count',
            'top_bid_walls_json', 'top_ask_walls_json',
            'bids_30_json', 'asks_30_json', 'bid_stack_json', 'ask_stack_json',
            'iceberg_count', 'spoof_count',
            'wall_setup_signal', 'wall_setup_price', 'wall_setup_reason', 'meta_json',
            'created_at', 'updated_at',
        ];

        $movedDom1m = $this->archiveUniqueTable(
            'order_flow_dom_snapshots_1m',
            'order_flow_dom_snapshots_1m_history',
            $cutoffDate,
            $domColumns,
            ['symbol', 'trade_date', 'minute_time']
        );

        $msg = "Archived (< {$cutoffDate}): {$movedCandles} 5m candles, {$movedSummaries} session summaries, {$movedAlerts} liquidity alerts, {$movedDom1m} 1m DOM snapshots.";
        $this->info($msg);
        \Illuminate\Support\Facades\Log::channel('orderflow_archive')->info($msg);
        \Illuminate\Support\Facades\Log::channel('banknifty_orderflow')->info('[ARCHIVE] ' . $msg);

        return self::SUCCESS;
    }

    private function archiveUniqueTable(string $live, string $history, string $cutoffDate, array $columns, array $uniqueBy): int
    {
        return DB::transaction(function () use ($live, $history, $cutoffDate, $columns, $uniqueBy) {
            $rows = DB::table($live)->where('trade_date', '<', $cutoffDate)->get($columns);
            if ($rows->isEmpty()) {
                return 0;
            }

            $payload = $rows->map(fn ($r) => (array) $r)->all();
            $updateCols = array_values(array_diff($columns, array_merge($uniqueBy, ['created_at'])));

            foreach (array_chunk($payload, 250) as $chunk) {
                DB::table($history)->upsert($chunk, $uniqueBy, $updateCols);
            }

            return DB::table($live)->where('trade_date', '<', $cutoffDate)->delete();
        });
    }

    private function archiveAlertTable(string $cutoffDate): int
    {
        return DB::transaction(function () use ($cutoffDate) {
            $cols = [
                'trade_date', 'symbol', 'bucket_time', 'alert_time', 'alert_type',
                'side', 'price', 'title', 'detail', 'created_at', 'updated_at',
            ];
            $rows = DB::table('order_flow_liquidity_alerts')->where('trade_date', '<', $cutoffDate)->get($cols);
            if ($rows->isEmpty()) {
                return 0;
            }

            $payload = $rows->map(fn ($r) => (array) $r)->all();
            foreach (array_chunk($payload, 250) as $chunk) {
                DB::table('order_flow_liquidity_alerts_history')->insert($chunk);
            }

            return DB::table('order_flow_liquidity_alerts')->where('trade_date', '<', $cutoffDate)->delete();
        });
    }
}
