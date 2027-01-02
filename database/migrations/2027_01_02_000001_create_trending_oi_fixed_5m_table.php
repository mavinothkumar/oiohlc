<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('trending_oi_fixed_5m')) {
            return;
        }

        Schema::create('trending_oi_fixed_5m', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 16)->default('NIFTY');
            $table->date('trade_date');
            $table->string('bar_time', 5); // HH:MM (5m bucket start)
            $table->date('expiry_date');
            $table->boolean('is_expiry_day')->default(false);

            // Spot OHLC (5m)
            $table->decimal('spot_open', 10, 2);
            $table->decimal('spot_high', 10, 2);
            $table->decimal('spot_low', 10, 2);
            $table->decimal('spot_close', 10, 2);

            // Anchor geometry
            $table->integer('open_atm_strike');
            $table->integer('step_anchor_strike');
            $table->unsignedTinyInteger('step_shift_count')->default(0);
            $table->boolean('step_shifted_here')->default(false);
            $table->decimal('dist_from_open_pts', 8, 2)->default(0);
            $table->decimal('dist_from_step_pts', 8, 2)->default(0);

            // MODE A: Pure Fixed Open Anchor (±5 strikes = ±250 pts)
            $table->bigInteger('fixed_ce_oi')->default(0);
            $table->bigInteger('fixed_pe_oi')->default(0);
            $table->bigInteger('fixed_ce_diff_oi')->default(0);
            $table->bigInteger('fixed_pe_diff_oi')->default(0);
            $table->bigInteger('fixed_net_diff_oi')->default(0); // PE_diff - CE_diff
            $table->decimal('fixed_net_diff_pct', 7, 2)->default(0); // -100..+100
            $table->decimal('fixed_net_total_pct', 7, 2)->default(0);
            $table->bigInteger('fixed_peak_abs_diff')->default(0);
            $table->tinyInteger('fixed_peak_dir')->default(0); // +1 PE (bull), -1 CE (bear)
            $table->string('fixed_peak_time', 5)->nullable();
            $table->decimal('fixed_retrace_pct', 8, 2)->default(0); // 0=at peak, 100=zero cross, >100=flipped
            $table->unsignedSmallInteger('fixed_streak_bars')->default(0);
            $table->bigInteger('fixed_d5m_diff')->default(0);
            $table->bigInteger('fixed_d15m_diff')->default(0);
            $table->bigInteger('fixed_d30m_diff')->default(0);
            $table->decimal('fixed_d5m_pct', 7, 2)->default(0);
            $table->decimal('fixed_d15m_pct', 7, 2)->default(0);
            $table->decimal('fixed_d30m_pct', 7, 2)->default(0);

            // MODE B: 150pt Dead-Zone Stepped Anchor (step ±50 pts, jump-free re-baselined)
            $table->bigInteger('step_ce_oi')->default(0);
            $table->bigInteger('step_pe_oi')->default(0);
            $table->bigInteger('step_ce_diff_oi')->default(0);
            $table->bigInteger('step_pe_diff_oi')->default(0);
            $table->bigInteger('step_net_diff_oi')->default(0);
            $table->decimal('step_net_diff_pct', 7, 2)->default(0);
            $table->bigInteger('step_continuous_diff')->default(0); // shift-adjusted continuous series
            $table->bigInteger('step_peak_abs_diff')->default(0);
            $table->tinyInteger('step_peak_dir')->default(0);
            $table->string('step_peak_time', 5)->nullable();
            $table->decimal('step_retrace_pct', 8, 2)->default(0);
            $table->unsignedSmallInteger('step_streak_bars')->default(0);
            $table->bigInteger('step_d5m_diff')->default(0);
            $table->bigInteger('step_d15m_diff')->default(0);
            $table->bigInteger('step_d30m_diff')->default(0);
            $table->decimal('step_d5m_pct', 7, 2)->default(0);
            $table->decimal('step_d15m_pct', 7, 2)->default(0);

            // Forward research outcomes ONLY (never used causally by signals)
            $table->decimal('fwd_15m_pts', 8, 2)->nullable();
            $table->decimal('fwd_30m_pts', 8, 2)->nullable();
            $table->decimal('fwd_60m_pts', 8, 2)->nullable();
            $table->decimal('fwd_eod_pts', 8, 2)->nullable();
            $table->decimal('fwd_max_up_pts', 8, 2)->nullable();
            $table->decimal('fwd_max_dn_pts', 8, 2)->nullable();

            $table->timestamps();

            $table->unique(['symbol', 'trade_date', 'bar_time'], 'uniq_toif5m_sym_date_bar');
            $table->index(['symbol', 'trade_date', 'is_expiry_day'], 'idx_toif5m_sym_date_exp');
            $table->index(['symbol', 'bar_time', 'fixed_retrace_pct'], 'idx_toif5m_time_retrace');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trending_oi_fixed_5m');
    }
};
