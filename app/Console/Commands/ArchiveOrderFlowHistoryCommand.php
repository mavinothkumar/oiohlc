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

        $this->info("Archived: {$movedCandles} 5m candles, {$movedSummaries} session summaries, {$movedAlerts} liquidity alerts.");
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
                'trade_date', 'bucket_time', 'alert_time', 'alert_type',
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
