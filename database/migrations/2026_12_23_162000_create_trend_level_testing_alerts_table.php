<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('trend_level_testing_alerts')) {
            return;
        }

        Schema::create('trend_level_testing_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 16)->default('NIFTY');
            $table->string('environment', 16)->default('TESTING')->index(); // TESTING vs PRODUCTION
            $table->boolean('allow_execution')->default(false); // Hard guard: always false for TESTING
            $table->string('strategy_key', 48)->default('trend_eh_afternoon_ce_sell');

            $table->date('trade_date')->index();
            $table->string('bar_time', 5); // 5m candle slot HH:MM
            $table->string('triggered_at_time', 8)->nullable(); // Exact IST HH:MM:SS when detected
            $table->date('expiry_date')->nullable();

            // Tier & Level
            $table->string('tier', 10)->index(); // TIER_S, TIER_A, TIER_B, TIER_C
            $table->string('level_name', 24)->index(); // earth_high, min_r
            $table->string('level_label', 24);
            $table->decimal('level_price', 10, 2);
            $table->decimal('spot_ltp', 10, 2);
            $table->decimal('distance_pts', 8, 2);
            $table->decimal('buffer_pts', 6, 2)->default(15.00);

            // Signal Context
            $table->decimal('oisq_diff_pct', 8, 2)->nullable();
            $table->decimal('pcr_diff_oi', 8, 4)->nullable();
            $table->decimal('vwap_price', 10, 2)->nullable();
            $table->string('vwap_side', 12)->default('unknown');
            $table->boolean('has_absorption_data')->default(false);
            $table->boolean('absorption_confirmed')->default(false);

            // Recommended Option Paper-Trade Reference (NO REAL ORDER)
            $table->string('action', 24)->default('SELL_ATM_CE');
            $table->unsignedInteger('atm_strike')->nullable();
            $table->decimal('entry_ce_ltp', 10, 2)->nullable();
            $table->decimal('tp_20_price', 10, 2)->nullable();
            $table->decimal('sl_20_price', 10, 2)->nullable();
            $table->decimal('tp_15_price', 10, 2)->nullable();
            $table->decimal('sl_30_price', 10, 2)->nullable();

            // Detailed Audit / Backtest Payloads (100% DB-backed)
            $table->json('reasons_json'); // Detailed satisfied & unsatisfied condition checklist
            $table->json('snapshot_json')->nullable(); // Full OI, VWAP, Trend, DOM/absorption snapshot

            // Future Backtest Outcome Columns
            $table->string('status', 16)->default('OPEN')->index(); // OPEN, TP_HIT, SL_HIT, EOD_CLOSED
            $table->decimal('exit_ce_ltp', 10, 2)->nullable();
            $table->decimal('pnl_pts', 8, 2)->nullable();
            $table->timestamps();

            // Prevents duplicate rows when polling inside the same 5m bar,
            // while allowing unlimited alerts across different 5m bars & tiers!
            $table->unique(['symbol', 'trade_date', 'bar_time', 'tier', 'level_name'], 'uq_tlta_sym_date_bar_tier_lvl');
            $table->index(['trade_date', 'environment', 'tier'], 'idx_tlta_date_env_tier');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trend_level_testing_alerts');
    }
};
