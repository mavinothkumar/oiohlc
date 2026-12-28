<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cpr_level_alerts', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date')->index();
            $table->string('alert_time', 10)->index();
            $table->string('symbol', 20)->default('NIFTY')->index();
            $table->string('category', 30)->index(); // LEVEL_DOM_REACTION | CPR_SIGNAL | VCPR_TOUCH
            $table->string('event_type', 40)->index(); // ABSORPTION | REJECTION | BREAKOUT_PRESSURE | SPOOF_WARN | SETUP_PASS | VCPR_FIRST_TOUCH
            $table->string('severity', 16)->default('INFO'); // TIER_S | TIER_A | WATCH | WARN | INFO
            $table->string('level_name', 40)->nullable()->index(); // PDH, PDL, PDC, TC, P, BC, R1..R3, S1..S3, VCPR_YYYY-MM-DD
            $table->decimal('level_price', 12, 2)->nullable();
            $table->decimal('spot_price', 12, 2)->nullable();
            $table->decimal('futures_price', 12, 2)->nullable();
            $table->decimal('distance_pts', 10, 2)->nullable();

            // CPR Context
            $table->string('cpr_width_bucket', 24)->nullable();
            $table->string('value_rel', 24)->nullable();
            $table->string('vwap_side', 12)->nullable(); // ABOVE | BELOW
            $table->decimal('pcr_diff_oi', 10, 3)->nullable();

            // DOM-30 / Order Flow Context
            $table->decimal('obi_5', 8, 3)->nullable();
            $table->decimal('obi_10', 8, 3)->nullable();
            $table->decimal('obi_20', 8, 3)->nullable();
            $table->decimal('obi_30', 8, 3)->nullable();
            $table->bigInteger('net_delta')->nullable();
            $table->bigInteger('cvd')->nullable();
            $table->string('dominant_side', 16)->nullable();
            $table->integer('iceberg_count')->default(0);
            $table->integer('reload_count')->default(0);
            $table->integer('sweep_count')->default(0);
            $table->integer('spoof_count')->default(0);
            $table->integer('bull_rev_prob')->nullable();
            $table->integer('bear_rev_prob')->nullable();
            $table->string('wall_setup_signal', 40)->nullable();
            $table->string('market_state', 40)->nullable();

            // Trade Suggestion & Future Backtest Outcome
            $table->string('strategy_code', 50)->nullable()->index();
            $table->string('direction', 10)->nullable(); // CE | PE | WATCH
            $table->string('suggested_mode', 24)->nullable(); // BUY_ATM | SELL_OPP_ATM
            $table->integer('option_strike')->nullable();
            $table->string('option_type', 4)->nullable(); // CE | PE
            $table->decimal('entry_option_price', 10, 2)->nullable();
            $table->integer('confidence_score')->default(0);
            $table->string('outcome', 16)->default('PENDING')->index(); // PENDING | WIN | SL | EOD | SKIP
            $table->decimal('outcome_pnl', 10, 2)->nullable();
            $table->text('notes')->nullable();
            $table->json('payload_json')->nullable();

            $table->timestamps();
            $table->index(['trade_date', 'level_name', 'event_type'], 'idx_cpr_alert_dedup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cpr_level_alerts');
    }
};
