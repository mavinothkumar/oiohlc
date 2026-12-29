<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('market_switch_states')) {
            Schema::create('market_switch_states', function (Blueprint $table) {
                $table->id();
                $table->string('symbol', 24)->default('NIFTY')->index();
                $table->date('trade_date')->index();
                $table->string('switch_key', 120);
                $table->string('category', 32)->index(); // ABSORPTION, EXHAUSTION, POC_TANK, VWAP, OI_SKEW, DELTA_TOP10, STOCK_WEIGHT_80, OPT_FLOW_70, EXPANSION, DUAL_SURGE
                $table->string('label', 120);
                $table->string('direction', 12)->default('NEUTRAL')->index(); // BULL, BEAR, NEUTRAL
                $table->string('status', 16)->default('ACTIVE')->index(); // ACTIVE, STACKED, WEAKENING, DEACTIVATED
                $table->boolean('is_major')->default(false)->index();

                $table->decimal('zone_low', 12, 2)->nullable();
                $table->decimal('zone_high', 12, 2)->nullable();
                $table->decimal('anchor_price', 12, 2)->nullable();
                $table->decimal('anchor_high', 12, 2)->nullable();
                $table->decimal('anchor_low', 12, 2)->nullable();

                $table->unsignedSmallInteger('stack_count')->default(1);
                $table->decimal('peak_volume', 18, 2)->default(0);
                $table->decimal('top3_volume_sum', 18, 2)->default(0);
                $table->decimal('retrace_pct', 6, 1)->default(0); // How deep price tested the anchor candle (0-100+)
                $table->unsignedTinyInteger('strength_score')->default(0); // 0-100

                $table->string('activated_at', 8)->nullable();      // HH:MM
                $table->string('last_reinforced_at', 8)->nullable(); // HH:MM
                $table->string('deactivated_at', 8)->nullable();    // HH:MM
                $table->string('exit_reason', 64)->nullable();      // CANDLE_LOW_BROKEN, RETRACE_75PCT, VWAP_CROSS_DELTA, OI_SKEW_FLIP, RANK_EVICTED, OPPOSITE_FLIP, etc.
                $table->string('source_hint', 64)->nullable();
                $table->json('meta_json')->nullable();
                $table->timestamps();

                $table->unique(['symbol', 'trade_date', 'switch_key'], 'uq_mss_sym_date_key');
                $table->index(['symbol', 'trade_date', 'status'], 'idx_mss_sym_date_status');
                $table->index(['symbol', 'trade_date', 'category'], 'idx_mss_sym_date_cat');
            });
        }

        if (!Schema::hasTable('market_switch_events')) {
            Schema::create('market_switch_events', function (Blueprint $table) {
                $table->id();
                $table->string('symbol', 24)->default('NIFTY')->index();
                $table->date('trade_date')->index();
                $table->string('switch_key', 120)->index();
                $table->string('category', 32)->index();
                $table->string('direction', 12)->default('NEUTRAL');
                $table->string('event_type', 24)->index(); // ACTIVATED, REINFORCED, WEAKENING, DEACTIVATED, FLIPPED
                $table->string('event_time', 8)->index();  // HH:MM
                $table->decimal('price', 12, 2)->nullable();
                $table->unsignedTinyInteger('strength_score')->default(0);
                $table->string('reason', 160)->nullable();
                $table->json('snapshot_json')->nullable();
                $table->timestamps();

                $table->index(['symbol', 'trade_date', 'event_time'], 'idx_mse_sym_date_time');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('market_switch_events');
        Schema::dropIfExists('market_switch_states');
    }
};
