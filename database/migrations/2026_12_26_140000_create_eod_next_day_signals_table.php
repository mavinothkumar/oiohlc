<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('eod_next_day_signals')) {
            return;
        }

        Schema::create('eod_next_day_signals', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 20)->default('NIFTY')->index();
            $table->date('signal_date')->index();
            $table->tinyInteger('dow')->nullable(); // 1=Mon..5=Fri
            $table->integer('dte')->nullable();
            $table->date('expiry_date')->nullable();

            // Day T Spot Metrics
            $table->decimal('spot_open', 12, 2)->nullable();
            $table->decimal('spot_high', 12, 2)->nullable();
            $table->decimal('spot_low', 12, 2)->nullable();
            $table->decimal('spot_close', 12, 2)->nullable();
            $table->decimal('day_range_pct', 8, 4)->nullable();
            $table->decimal('day_ret_pct', 8, 4)->nullable();
            $table->decimal('c2c_pct', 8, 4)->nullable();

            // Day T Option Chain OI Metrics (oi_5m_summary)
            $table->decimal('pcr_0915', 8, 4)->nullable();
            $table->decimal('pcr_1525', 8, 4)->nullable();
            $table->decimal('pcr_chg_day', 8, 4)->nullable();
            $table->decimal('oi_imbal_30m', 8, 4)->nullable();
            $table->decimal('atm_imbal_30m', 8, 4)->nullable();
            $table->boolean('has_oi')->default(false);

            // Day T Futures Metrics (expired_ohlc FUT)
            $table->string('fut_buildup_day', 24)->nullable();
            $table->string('fut_buildup_30m', 24)->nullable();
            $table->decimal('fut_ret_day_pct', 8, 4)->nullable();
            $table->decimal('fut_oi_chg_day_pct', 8, 4)->nullable();
            $table->boolean('has_fut')->default(false);

            // Signal Output
            $table->unsignedTinyInteger('signal_count')->default(0);
            $table->string('primary_bias', 16)->default('NONE')->index(); // LONG, SHORT, WATCH_GAP, MIXED, NONE
            $table->json('matched_signals')->nullable();

            // Forward Outcome (Day T+1)
            $table->date('next_trade_date')->nullable()->index();
            $table->decimal('next_open', 12, 2)->nullable();
            $table->decimal('next_gap_pts', 10, 2)->nullable();
            $table->decimal('next_0930_pts', 10, 2)->nullable();
            $table->decimal('next_1000_pts', 10, 2)->nullable();
            $table->decimal('next_o2c_pts', 10, 2)->nullable();
            $table->boolean('outcome_evaluated')->default(false);

            $table->timestamps();
            $table->unique(['symbol', 'signal_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eod_next_day_signals');
    }
};
