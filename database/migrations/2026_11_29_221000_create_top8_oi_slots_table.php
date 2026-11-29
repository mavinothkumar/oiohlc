<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('top8_oi_slots', function (Blueprint $table) {
            $table->id();
            $table->string('underlying_symbol', 20)->default('NIFTY');
            $table->date('trade_date');
            $table->string('slot_time', 5); // HH:MM (e.g. 09:30 .. 15:30)
            $table->date('expiry');

            $table->unsignedTinyInteger('prob_pct')->default(0);
            $table->enum('direction', ['BUY', 'SELL'])->default('BUY');
            $table->enum('role_tag', ['BUYERS', 'SELLERS'])->default('BUYERS');
            $table->string('signal_state', 20)->default('NONE'); // BULL_PANIC, BEAR_PANIC, NONE
            $table->string('signal_tier', 10)->default('NONE');  // HIGH, WATCH, NONE
            $table->string('alert_title', 64)->nullable();

            $table->string('ce_dom_buildup', 4)->nullable(); // LB, SB, SC, LU
            $table->decimal('ce_oi_lakh', 10, 2)->default(0);
            $table->unsignedTinyInteger('ce_cnt')->default(0);

            $table->string('pe_dom_buildup', 4)->nullable(); // LB, SB, SC, LU
            $table->decimal('pe_oi_lakh', 10, 2)->default(0);
            $table->unsignedTinyInteger('pe_cnt')->default(0);

            $table->boolean('has_500')->default(false);
            $table->boolean('is_day_top3')->default(false);
            $table->json('top8_items_json')->nullable();
            $table->json('day_top3_json')->nullable();
            $table->timestamps();

            $table->unique(['underlying_symbol', 'expiry', 'trade_date', 'slot_time'], 'uq_top8_slot');
            $table->index(['trade_date', 'prob_pct', 'direction'], 'idx_top8_date_prob_dir');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('top8_oi_slots');
    }
};
