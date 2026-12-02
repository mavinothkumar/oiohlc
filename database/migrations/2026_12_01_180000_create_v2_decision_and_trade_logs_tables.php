<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('v2_candle_decision_logs', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date');
            $table->string('timeframe', 8)->default('5m');
            $table->string('candle_time', 8); // HH:MM
            $table->decimal('spot', 10, 2)->default(0);
            $table->decimal('vwap', 10, 2)->nullable();

            // Decision Matrix Scores & Probabilities (indexed for fast criteria/probability filtering)
            $table->string('direction', 10)->default('NEUTRAL'); // BULL | BEAR | NEUTRAL
            $table->unsignedTinyInteger('total_score')->default(0);
            $table->unsignedTinyInteger('conf_threshold')->default(80);
            $table->boolean('meets_score')->default(false);
            $table->boolean('vwap_valid')->default(false);
            $table->string('vwap_state', 24)->nullable();
            $table->decimal('vwap_dist', 8, 2)->nullable();

            $table->unsignedTinyInteger('stock_score')->default(0);      // max 40
            $table->unsignedTinyInteger('options_score')->default(0);    // max 30
            $table->unsignedTinyInteger('oi_wall_score')->default(0);    // max 10
            $table->unsignedTinyInteger('oi_squeeze_score')->default(0); // max 10
            $table->unsignedTinyInteger('depth_score')->default(0);      // max 10

            // Raw Criteria Metrics
            $table->decimal('stk_bull_cnt_pct', 5, 2)->default(0);
            $table->decimal('stk_bull_wt_pct', 5, 2)->default(0);
            $table->decimal('stk_bear_cnt_pct', 5, 2)->default(0);
            $table->decimal('stk_bear_wt_pct', 5, 2)->default(0);
            $table->decimal('opt_up_wt_pct', 5, 2)->default(0);
            $table->decimal('opt_down_wt_pct', 5, 2)->default(0);
            $table->decimal('oi_diff_pct', 6, 2)->default(0);
            $table->string('oi_skew_label', 64)->nullable();
            $table->decimal('depth_ratio', 6, 2)->nullable();
            $table->string('depth_bias', 16)->nullable();

            // 5M Candle Decision Verdict
            $table->string('candle_state', 32)->default('STANDBY');
            $table->string('verdict_text', 128)->nullable();
            $table->text('diagnostic_reason')->nullable();
            $table->json('matrix_json')->nullable();

            $table->timestamps();

            $table->unique(['trade_date', 'timeframe', 'candle_time'], 'uq_v2_cdl_date_tf_time');
            $table->index(['trade_date', 'total_score', 'direction'], 'idx_v2_cdl_date_score_dir');
            $table->index(['trade_date', 'candle_state'], 'idx_v2_cdl_date_state');
            $table->index(['total_score', 'meets_score', 'vwap_valid'], 'idx_v2_cdl_prob_gates');
        });

        Schema::create('v2_session_trades', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date');
            $table->string('trade_uid', 80)->unique();
            $table->string('direction', 10)->default('BULL');
            $table->string('action', 16)->default('BUY');
            $table->string('instrument', 64)->nullable();
            $table->unsignedInteger('strike')->nullable();
            $table->string('opt_type', 16)->nullable();
            $table->string('setup_type', 48)->nullable();
            $table->string('entry_time', 8);
            $table->decimal('entry_spot', 10, 2)->default(0);
            $table->decimal('entry_opt_price', 10, 2)->nullable();
            $table->unsignedSmallInteger('entry_lots')->default(3);
            $table->string('exit_time', 8)->nullable();
            $table->decimal('exit_spot', 10, 2)->nullable();
            $table->decimal('exit_opt_price', 10, 2)->nullable();
            $table->decimal('pnl_points', 8, 2)->default(0);
            $table->decimal('pnl_rupees', 12, 2)->default(0);
            $table->string('exit_reason', 255)->nullable();
            $table->string('status', 24)->default('ACTIVE');
            $table->unsignedTinyInteger('entry_score')->nullable();
            $table->decimal('oi_skew_at_entry', 6, 2)->nullable();
            $table->json('meta_json')->nullable();
            $table->timestamps();

            $table->index(['trade_date', 'direction'], 'idx_v2_st_date_dir');
            $table->index(['trade_date', 'status'], 'idx_v2_st_date_status');
            $table->index('entry_score', 'idx_v2_st_entry_score');
            $table->index('setup_type', 'idx_v2_st_setup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_session_trades');
        Schema::dropIfExists('v2_candle_decision_logs');
    }
};
