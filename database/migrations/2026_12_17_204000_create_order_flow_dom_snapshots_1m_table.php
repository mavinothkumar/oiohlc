<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_flow_dom_snapshots_1m', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 20)->default('NIFTY');
            $table->date('trade_date')->index();
            $table->string('minute_time', 8); // HH:MM
            $table->decimal('ltp', 12, 2)->default(0);
            $table->decimal('best_bid', 12, 2)->nullable();
            $table->decimal('best_ask', 12, 2)->nullable();
            $table->decimal('spread', 8, 2)->default(0);
            $table->unsignedBigInteger('cum_buy_qty')->default(0);
            $table->unsignedBigInteger('cum_sell_qty')->default(0);
            $table->bigInteger('cum_net_delta')->default(0);
            $table->unsignedBigInteger('min_buy_qty')->default(0);
            $table->unsignedBigInteger('min_sell_qty')->default(0);
            $table->bigInteger('min_net_delta')->default(0);
            $table->unsignedBigInteger('total_bid_depth')->default(0);
            $table->unsignedBigInteger('total_ask_depth')->default(0);
            $table->decimal('obi_ratio', 8, 3)->default(1.000);
            $table->json('top_bid_walls_json')->nullable();
            $table->json('top_ask_walls_json')->nullable();
            $table->unsignedInteger('iceberg_count')->default(0);
            $table->unsignedInteger('spoof_count')->default(0);
            $table->string('wall_setup_signal', 32)->nullable(); // ENTRY_4_LONG, ENTRY_4_SHORT, ENTRY_2_LONG, ENTRY_2_SHORT
            $table->decimal('wall_setup_price', 12, 2)->nullable();
            $table->string('wall_setup_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['symbol', 'trade_date', 'minute_time'], 'of_dom_1m_sym_date_min_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_flow_dom_snapshots_1m');
    }
};
