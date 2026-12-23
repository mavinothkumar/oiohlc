<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nifty_trend_level_events')) {
            return;
        }

        Schema::create('nifty_trend_level_events', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 16)->default('NIFTY');
            $table->string('schema_version', 16)->default('v1');
            $table->date('trade_date')->index();
            $table->date('quote_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->boolean('is_expiry_day')->default(false)->index();

            // Event Time & Window
            $table->string('bar_time', 5); // HH:MM
            $table->string('time_window', 16)->index(); // before_10, before_12, afternoon

            // Level Metadata
            $table->string('level_name', 24)->index(); // min_r, max_r, min_s, max_s, earth_high, earth_low
            $table->string('level_side', 8); // res, sup
            $table->decimal('level_price', 10, 2);
            $table->decimal('buffer_pts', 6, 2)->default(15.00);
            $table->unsignedTinyInteger('touch_number')->default(1)->index();
            $table->boolean('is_confirmed_rejection')->default(false)->index();

            // Trigger Bar OHLC
            $table->decimal('bar_open', 10, 2);
            $table->decimal('bar_high', 10, 2);
            $table->decimal('bar_low', 10, 2);
            $table->decimal('bar_close', 10, 2);
            $table->decimal('distance_pts', 8, 2)->default(0); // bar_close - level_price

            // Trend Regime (Core Indexed Filters)
            $table->string('open_type', 32)->nullable()->index();
            $table->string('market_type', 32)->nullable()->index();
            $table->string('ce_type', 32)->nullable();
            $table->string('pe_type', 32)->nullable();

            // VWAP Context
            $table->decimal('vwap_price', 10, 2)->nullable();
            $table->string('vwap_side', 12)->nullable()->index(); // above, below, unknown

            // 2x2 Breadth Matrix (Separately & Combined)
            $table->decimal('stock_adv_pct', 6, 2)->nullable();
            $table->decimal('stock_dec_pct', 6, 2)->nullable();
            $table->decimal('opt_bull_pct', 6, 2)->nullable();
            $table->decimal('opt_bear_pct', 6, 2)->nullable();
            $table->boolean('strike_hit')->default(false)->index(); // >= 80%
            $table->boolean('option_hit')->default(false)->index(); // >= 70%
            $table->string('confluence_bucket', 1)->default('A')->index(); // A=None, B=Strike, C=Option, D=Both
            $table->string('dominant_bias', 12)->default('NEUTRAL'); // BULL, BEAR, NEUTRAL, CONFLICT

            // OI Skew Snapshot (from oi_5m_summary when available)
            $table->decimal('oisq_diff_pct', 8, 2)->nullable();
            $table->decimal('pcr_diff_oi', 8, 4)->nullable();
            $table->boolean('has_oi_data')->default(false)->index();

            // Recent-Only Absorption / Flow Availability Flag
            $table->boolean('has_absorption_data')->default(false)->index();
            $table->boolean('absorption_confirmed')->default(false)->index();

            // Forward Outcomes: Rejection Direction (Fade Level)
            $table->decimal('rej_mfe_15m', 8, 2)->nullable();
            $table->decimal('rej_mae_15m', 8, 2)->nullable();
            $table->decimal('rej_mfe_30m', 8, 2)->nullable();
            $table->decimal('rej_mae_30m', 8, 2)->nullable();
            $table->decimal('rej_mfe_60m', 8, 2)->nullable();
            $table->decimal('rej_mae_60m', 8, 2)->nullable();
            $table->decimal('rej_mfe_eod', 8, 2)->nullable();
            $table->decimal('rej_mae_eod', 8, 2)->nullable();

            // Forward Outcomes: Breakout Direction (Follow-Through)
            $table->decimal('brk_mfe_30m', 8, 2)->nullable();
            $table->decimal('brk_mae_30m', 8, 2)->nullable();
            $table->decimal('brk_mfe_eod', 8, 2)->nullable();
            $table->decimal('brk_mae_eod', 8, 2)->nullable();

            // Fixed-R:R Outcomes ('WIN', 'LOSS', 'OPEN')
            $table->string('rej_rr_1_1', 8)->nullable()->index();
            $table->string('rej_rr_1_15', 8)->nullable()->index();
            $table->string('rej_rr_1_2', 8)->nullable()->index();
            $table->string('brk_rr_1_1', 8)->nullable()->index();
            $table->string('brk_rr_1_15', 8)->nullable()->index();
            $table->string('brk_rr_1_2', 8)->nullable()->index();

            // Flexible JSON payload for pluggable factors (no ALTER TABLE needed)
            $table->json('features_json')->nullable();
            $table->timestamps();

            $table->unique(['symbol', 'trade_date', 'bar_time', 'level_name'], 'uq_ntle_sym_date_bar_lvl');
            $table->index(['trade_date', 'level_name', 'confluence_bucket'], 'idx_ntle_date_lvl_bkt');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nifty_trend_level_events');
    }
};
