<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('v2_session_trades')) {
            if (!Schema::hasColumn('v2_session_trades', 'symbol')) {
                Schema::table('v2_session_trades', function (Blueprint $table) {
                    $table->string('symbol', 16)->default('NIFTY')->after('id');
                });
                DB::table('v2_session_trades')->whereNull('symbol')->update(['symbol' => 'NIFTY']);
            }
            $idx = collect(DB::select('SHOW INDEX FROM v2_session_trades'))->pluck('Key_name')->unique()->all();
            Schema::table('v2_session_trades', function (Blueprint $table) use ($idx) {
                if (!in_array('idx_v2_st_sym_date', $idx, true)) {
                    $table->index(['symbol', 'trade_date'], 'idx_v2_st_sym_date');
                }
            });
        }

        if (Schema::hasTable('v2_candle_decision_logs')) {
            if (!Schema::hasColumn('v2_candle_decision_logs', 'symbol')) {
                Schema::table('v2_candle_decision_logs', function (Blueprint $table) {
                    $table->string('symbol', 16)->default('NIFTY')->after('id');
                });
                DB::table('v2_candle_decision_logs')->whereNull('symbol')->update(['symbol' => 'NIFTY']);
            }
            $idxRows = collect(DB::select('SHOW INDEX FROM v2_candle_decision_logs'));
            $oldUnique = $idxRows
                ->where('Non_unique', 0)
                ->where('Key_name', '!=', 'PRIMARY')
                ->pluck('Key_name')
                ->unique()
                ->all();
            $allIdx = $idxRows->pluck('Key_name')->unique()->all();

            Schema::table('v2_candle_decision_logs', function (Blueprint $table) use ($oldUnique, $allIdx) {
                foreach ($oldUnique as $u) {
                    if ($u !== 'uniq_v2_cdl_sym_date_tf_time') {
                        $table->dropUnique($u);
                    }
                }
                if (!in_array('uniq_v2_cdl_sym_date_tf_time', $allIdx, true)) {
                    $table->unique(['symbol', 'trade_date', 'timeframe', 'candle_time'], 'uniq_v2_cdl_sym_date_tf_time');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('v2_session_trades')) {
            $idx = collect(DB::select('SHOW INDEX FROM v2_session_trades'))->pluck('Key_name')->unique()->all();
            Schema::table('v2_session_trades', function (Blueprint $table) use ($idx) {
                if (in_array('idx_v2_st_sym_date', $idx, true)) {
                    $table->dropIndex('idx_v2_st_sym_date');
                }
                if (Schema::hasColumn('v2_session_trades', 'symbol')) {
                    $table->dropColumn('symbol');
                }
            });
        }

        if (Schema::hasTable('v2_candle_decision_logs')) {
            $idx = collect(DB::select('SHOW INDEX FROM v2_candle_decision_logs'))->pluck('Key_name')->unique()->all();
            Schema::table('v2_candle_decision_logs', function (Blueprint $table) use ($idx) {
                if (in_array('uniq_v2_cdl_sym_date_tf_time', $idx, true)) {
                    $table->dropUnique('uniq_v2_cdl_sym_date_tf_time');
                }
                if (Schema::hasColumn('v2_candle_decision_logs', 'symbol')) {
                    $table->dropColumn('symbol');
                }
            });
        }
    }
};
