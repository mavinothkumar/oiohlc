<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unified_alert_logs', function (Blueprint $table) {
            $table->id();
            $table->string('alert_key', 191)->nullable()->unique();
            $table->string('source', 64)->index();       // VD_PROFILE, OHL_STATUS, DOM30_TOPN, SELLER_PANIC, V3_MACRO, V2_VIDEO, etc.
            $table->string('alert_type', 64)->index();   // POC_HVN_SHIFT, LIMIT_ABSORPTION, A_PLUS, etc.
            $table->string('symbol', 32)->default('NIFTY')->index();
            $table->date('trade_date')->index();
            $table->string('timeframe', 16)->default('5m');
            $table->string('direction', 16)->nullable(); // BULLISH, BEARISH, NEUTRAL
            $table->string('badge', 100)->nullable();
            $table->string('title', 255);
            $table->text('detail')->nullable();
            $table->json('reasons')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->string('bar_time', 40)->nullable();
            $table->json('payload')->nullable();         // Full snapshot/context for investigation & backtesting
            $table->timestamp('triggered_at')->index();
            $table->timestamp('acknowledged_at')->nullable()->index();
            $table->timestamps();

            $table->index(['trade_date', 'source']);
            $table->index(['trade_date', 'alert_type']);
            $table->index(['symbol', 'trade_date', 'triggered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unified_alert_logs');
    }
};
