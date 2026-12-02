<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $create5mCandlesSchema = function (Blueprint $table, string $idxPrefix) {
            $table->id();
            $table->date('trade_date');
            $table->string('symbol', 20)->default('NIFTY');
            $table->string('window_time', 5); // HH:MM
            $table->unsignedBigInteger('buy_qty')->default(0);
            $table->unsignedBigInteger('sell_qty')->default(0);
            $table->unsignedBigInteger('total_qty')->default(0);
            $table->bigInteger('net_delta')->default(0);
            $table->bigInteger('cvd')->default(0);
            $table->unsignedInteger('buy_trades')->default(0);
            $table->unsignedInteger('sell_trades')->default(0);
            $table->decimal('dominance_ratio', 8, 2)->default(1.00);
            $table->string('dominant_side', 8)->default('BUY');
            $table->decimal('open_price', 10, 2)->default(0);
            $table->decimal('high_price', 10, 2)->default(0);
            $table->decimal('low_price', 10, 2)->default(0);
            $table->decimal('close_price', 10, 2)->default(0);
            $table->decimal('price_change', 8, 2)->default(0);
            $table->decimal('price_range', 8, 2)->default(0);
            $table->string('event_short', 32)->default('CHOP');
            $table->string('event_tag', 80)->nullable();
            $table->string('final_dynamics', 32)->default('NORMAL');
            $table->boolean('is_alert')->default(false);
            $table->boolean('is_stealth_slicing')->default(false);
            $table->unsignedSmallInteger('vol_coil_count')->default(0);
            $table->unsignedSmallInteger('bear_abs_count')->default(0);
            $table->unsignedSmallInteger('bull_abs_count')->default(0);
            $table->unsignedSmallInteger('iceberg_count')->default(0);
            $table->unsignedSmallInteger('spoof_count')->default(0);
            $table->json('intra_bar_history_json')->nullable();
            $table->timestamps();

            $table->unique(['trade_date', 'symbol', 'window_time'], "uq_{$idxPrefix}_date_sym_win");
            $table->index(['trade_date', 'symbol', 'final_dynamics'], "idx_{$idxPrefix}_dyn");
            $table->index(['trade_date', 'symbol', 'event_short'], "idx_{$idxPrefix}_evt");
        };

        Schema::create('order_flow_5m_candles', fn (Blueprint $t) => $create5mCandlesSchema($t, 'of5m'));
        Schema::create('order_flow_5m_candles_history', fn (Blueprint $t) => $create5mCandlesSchema($t, 'of5mh'));

        $createSessionSummarySchema = function (Blueprint $table, string $idxPrefix) {
            $table->id();
            $table->date('trade_date');
            $table->string('symbol', 20)->default('NIFTY');
            $table->unsignedBigInteger('total_buy_qty')->default(0);
            $table->unsignedBigInteger('total_sell_qty')->default(0);
            $table->unsignedBigInteger('total_vol')->default(0);
            $table->unsignedInteger('total_buy_trades')->default(0);
            $table->unsignedInteger('total_sell_trades')->default(0);
            $table->unsignedInteger('total_trades')->default(0);
            $table->bigInteger('net_cvd')->default(0);
            $table->decimal('session_ratio', 8, 2)->default(1.00);
            $table->string('dominant_side', 8)->default('BUY');
            $table->string('bias_label', 24)->default('BALANCED');
            $table->unsignedBigInteger('total_30_bid')->default(0);
            $table->unsignedBigInteger('total_30_ask')->default(0);
            $table->decimal('vpoc_price', 10, 2)->nullable();
            $table->unsignedBigInteger('vpoc_qty')->default(0);
            $table->decimal('poc_price', 10, 2)->nullable();
            $table->unsignedBigInteger('poc_qty')->default(0);
            $table->json('top5_buys_json')->nullable();
            $table->json('top5_sells_json')->nullable();
            $table->json('highest_traded_ask_json')->nullable();
            $table->json('highest_traded_bid_json')->nullable();
            $table->timestamps();

            $table->unique(['trade_date', 'symbol'], "uq_{$idxPrefix}_date_sym");
        };

        Schema::create('order_flow_session_summaries', fn (Blueprint $t) => $createSessionSummarySchema($t, 'ofss'));
        Schema::create('order_flow_session_summaries_history', fn (Blueprint $t) => $createSessionSummarySchema($t, 'ofssh'));

        Schema::create('order_flow_liquidity_alerts_history', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date');
            $table->string('bucket_time', 5);
            $table->string('alert_time', 8);
            $table->string('alert_type', 20);
            $table->string('side', 10)->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->string('title', 100);
            $table->string('detail', 255);
            $table->timestamps();

            $table->index(['trade_date', 'bucket_time', 'alert_type'], 'idx_oflah_date_bucket_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_flow_liquidity_alerts_history');
        Schema::dropIfExists('order_flow_session_summaries_history');
        Schema::dropIfExists('order_flow_session_summaries');
        Schema::dropIfExists('order_flow_5m_candles_history');
        Schema::dropIfExists('order_flow_5m_candles');
    }
};
