<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fii_dii_flows', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date')->unique();
            $table->decimal('fii_cash_buy', 14, 2)->nullable();
            $table->decimal('fii_cash_sell', 14, 2)->nullable();
            $table->decimal('fii_cash_net', 14, 2)->nullable();
            $table->decimal('dii_cash_buy', 14, 2)->nullable();
            $table->decimal('dii_cash_sell', 14, 2)->nullable();
            $table->decimal('dii_cash_net', 14, 2)->nullable();
            $table->decimal('fii_idx_fut_buy', 14, 2)->nullable();
            $table->decimal('fii_idx_fut_sell', 14, 2)->nullable();
            $table->decimal('fii_idx_fut_net', 14, 2)->nullable();
            $table->unsignedInteger('fii_idx_fut_long_contracts')->nullable();
            $table->unsignedInteger('fii_idx_fut_short_contracts')->nullable();
            $table->decimal('fii_idx_fut_long_pct', 5, 1)->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fii_dii_flows');
    }
};
