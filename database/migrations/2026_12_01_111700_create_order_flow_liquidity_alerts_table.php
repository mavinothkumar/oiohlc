<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_flow_liquidity_alerts', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date');
            $table->string('bucket_time', 5); // 5m window HH:MM (e.g. 11:05)
            $table->string('alert_time', 8);  // HH:MM:SS (e.g. 11:09:52)
            $table->string('alert_type', 20); // SPOOF, ICEBERG, STEALTH
            $table->string('side', 10)->nullable(); // BID, ASK, BUY, SELL
            $table->decimal('price', 10, 2)->nullable();
            $table->string('title', 100);
            $table->string('detail', 255);
            $table->timestamps();

            $table->index(['trade_date', 'bucket_time', 'alert_type'], 'idx_ofla_date_bucket_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_flow_liquidity_alerts');
    }
};
