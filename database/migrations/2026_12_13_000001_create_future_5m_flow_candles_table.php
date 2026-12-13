<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('future_5m_flow_candles', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date')->index();
            $table->string('expiry', 20)->index();
            $table->string('candle_time', 8);
            $table->bigInteger('candle_ts')->index();

            // OHLC & Bar Geometry
            $table->decimal('open', 10, 2);
            $table->decimal('high', 10, 2);
            $table->decimal('low', 10, 2);
            $table->decimal('close', 10, 2);
            $table->boolean('is_price_up')->default(true);
            $table->decimal('price_span', 10, 2)->default(0);
            $table->decimal('body_size', 10, 2)->default(0);
            $table->decimal('upper_wick', 10, 2)->default(0);
            $table->decimal('lower_wick', 10, 2)->default(0);

            // 30-Depth Order Flow
            $table->bigInteger('buy_qty')->default(0);
            $table->bigInteger('sell_qty')->default(0);
            $table->bigInteger('total_qty')->default(0);
            $table->bigInteger('net_delta')->default(0);
            $table->bigInteger('running_cvd')->default(0);
            $table->decimal('buy_sell_ratio', 8, 2)->default(1.00);
            $table->unsignedTinyInteger('vol_rank')->nullable();
            $table->boolean('is_high_vol')->default(false);
            $table->bigInteger('ask_block_qty')->default(0);
            $table->decimal('ask_block_price', 10, 2)->default(0);
            $table->bigInteger('bid_block_qty')->default(0);
            $table->decimal('bid_block_price', 10, 2)->default(0);

            // Option Chain & Strike Context
            $table->integer('atm_strike')->nullable();
            $table->decimal('pcr', 8, 3)->nullable();
            $table->decimal('oi_diff_pct', 8, 2)->nullable();
            $table->string('oi_bias', 16)->default('NEUTRAL');

            // Pre-computed Situation, Causes & Tier (Zero-compute Backtesting)
            $table->string('situation', 32)->index();
            $table->string('top_wick_cause', 32)->default('THIN_DRIFT');
            $table->string('bot_wick_cause', 32)->default('THIN_DRIFT');
            $table->string('body_story', 64)->nullable();
            $table->string('tier', 16)->default('STANDARD')->index();
            $table->unsignedTinyInteger('confluence_score')->default(0);
            $table->json('raw_meta_json')->nullable();

            $table->timestamps();

            $table->unique(['trade_date', 'expiry', 'candle_time'], 'uniq_fut_5m_date_exp_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('future_5m_flow_candles');
    }
};
