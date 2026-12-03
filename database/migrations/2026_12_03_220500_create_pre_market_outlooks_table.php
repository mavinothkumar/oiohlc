<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pre_market_outlooks')) {
            return;
        }

        Schema::create('pre_market_outlooks', function (Blueprint $table) {
            $table->id();
            $table->date('outlook_date')->unique();
            $table->date('prev_trade_date')->nullable();
            $table->string('bias', 20)->default('NEUTRAL'); // BULLISH | BEARISH | NEUTRAL
            $table->decimal('bias_score', 6, 2)->default(0); // -100 to +100
            $table->unsignedTinyInteger('confidence_pct')->default(50); // 0 to 100
            $table->string('volatility_regime', 24)->default('NORMAL'); // HIGH_EVENT | ELEVATED | NORMAL
            $table->decimal('prev_close', 10, 2)->nullable();
            $table->decimal('preopen_price', 10, 2)->nullable();
            $table->decimal('gap_points', 8, 2)->nullable();
            $table->json('priority_factors_json')->nullable();
            $table->json('last_hour_json')->nullable();
            $table->json('fii_dii_json')->nullable();
            $table->json('news_events_json')->nullable();
            $table->text('first_candles_playbook')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pre_market_outlooks');
    }
};
