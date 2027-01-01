<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('future_5m_flow_candles')) {
            return;
        }

        if (!Schema::hasColumn('future_5m_flow_candles', 'symbol')) {
            Schema::table('future_5m_flow_candles', function (Blueprint $table) {
                $table->string('symbol', 16)->default('NIFTY')->after('id');
            });

            DB::table('future_5m_flow_candles')->whereNull('symbol')->update(['symbol' => 'NIFTY']);
        }

        $indexes = collect(DB::select('SHOW INDEX FROM future_5m_flow_candles'))
            ->pluck('Key_name')
            ->unique()
            ->all();

        Schema::table('future_5m_flow_candles', function (Blueprint $table) use ($indexes) {
            if (in_array('uniq_fut_5m_date_exp_time', $indexes, true)) {
                $table->dropUnique('uniq_fut_5m_date_exp_time');
            }
            if (!in_array('uniq_fut_5m_sym_date_exp_time', $indexes, true)) {
                $table->unique(['symbol', 'trade_date', 'expiry', 'candle_time'], 'uniq_fut_5m_sym_date_exp_time');
            }
            if (!in_array('idx_fut_5m_date_time_sym', $indexes, true)) {
                $table->index(['trade_date', 'candle_time', 'symbol'], 'idx_fut_5m_date_time_sym');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('future_5m_flow_candles')) {
            return;
        }

        $indexes = collect(DB::select('SHOW INDEX FROM future_5m_flow_candles'))
            ->pluck('Key_name')
            ->unique()
            ->all();

        Schema::table('future_5m_flow_candles', function (Blueprint $table) use ($indexes) {
            if (in_array('idx_fut_5m_date_time_sym', $indexes, true)) {
                $table->dropIndex('idx_fut_5m_date_time_sym');
            }
            if (in_array('uniq_fut_5m_sym_date_exp_time', $indexes, true)) {
                $table->dropUnique('uniq_fut_5m_sym_date_exp_time');
            }
            if (!in_array('uniq_fut_5m_date_exp_time', $indexes, true)) {
                $table->unique(['trade_date', 'expiry', 'candle_time'], 'uniq_fut_5m_date_exp_time');
            }
            if (Schema::hasColumn('future_5m_flow_candles', 'symbol')) {
                $table->dropColumn('symbol');
            }
        });
    }
};
