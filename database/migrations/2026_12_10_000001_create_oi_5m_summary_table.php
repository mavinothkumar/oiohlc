<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oi_5m_summary', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 20);
            $table->date('trade_date');
            $table->string('bar_time', 5);
            $table->date('expiry_date');
            $table->decimal('spot_close', 10, 2)->nullable();
            $table->decimal('atm_strike', 10, 2)->nullable();

            // Total Nearest-Expiry OI & Volume
            $table->bigInteger('ce_oi')->default(0);
            $table->bigInteger('pe_oi')->default(0);
            $table->bigInteger('ce_diff_oi')->default(0);
            $table->bigInteger('pe_diff_oi')->default(0);
            $table->bigInteger('ce_volume')->default(0);
            $table->bigInteger('pe_volume')->default(0);
            $table->bigInteger('ce_diff_volume')->default(0);
            $table->bigInteger('pe_diff_volume')->default(0);

            // Computed Skew & Ratios
            $table->decimal('oisq_diff_pct', 8, 2)->default(0);
            $table->decimal('oisq_total_pct', 8, 2)->default(0);
            $table->decimal('pcr_oi', 8, 4)->default(0);
            $table->decimal('pcr_diff_oi', 8, 4)->default(0);

            // ATM +/- 100 Band Build-Up
            $table->bigInteger('atm_ce_diff_oi')->default(0);
            $table->bigInteger('atm_pe_diff_oi')->default(0);
            $table->string('atm_ce_buildup', 32)->nullable();
            $table->string('atm_pe_buildup', 32)->nullable();

            // Key OI Walls (Support / Resistance Strikes)
            $table->decimal('max_ce_oi_strike', 10, 2)->nullable();
            $table->decimal('max_pe_oi_strike', 10, 2)->nullable();
            $table->decimal('max_ce_diff_oi_strike', 10, 2)->nullable();
            $table->decimal('max_pe_diff_oi_strike', 10, 2)->nullable();

            $table->timestamps();

            $table->unique(['symbol', 'trade_date', 'bar_time'], 'uq_oi5m_sym_date_bar');
            $table->index(['trade_date', 'symbol'], 'idx_oi5m_date_sym');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oi_5m_summary');
    }
};
