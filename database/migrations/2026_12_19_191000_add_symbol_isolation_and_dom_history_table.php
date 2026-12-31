<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('order_flow_liquidity_alerts', 'symbol')) {
            Schema::table('order_flow_liquidity_alerts', function (Blueprint $table) {
                $table->string('symbol', 20)->default('NIFTY')->after('trade_date');
                $table->index(['symbol', 'trade_date', 'bucket_time'], 'of_liq_sym_date_bkt_idx');
            });
        }

        if (! Schema::hasColumn('order_flow_liquidity_alerts_history', 'symbol')) {
            Schema::table('order_flow_liquidity_alerts_history', function (Blueprint $table) {
                $table->string('symbol', 20)->default('NIFTY')->after('trade_date');
                $table->index(['symbol', 'trade_date', 'bucket_time'], 'of_liqh_sym_date_bkt_idx');
            });
        }

        if (! Schema::hasTable('order_flow_dom_snapshots_1m_history')) {
            Schema::create('order_flow_dom_snapshots_1m_history', function (Blueprint $table) {
                $table->id();
                $table->string('symbol', 20)->default('NIFTY');
                $table->string('source', 24)->default('BROWSER');
                $table->string('instrument', 100)->nullable();
                $table->date('trade_date')->index();
                $table->string('minute_time', 8);
                $table->decimal('ltp', 12, 2)->default(0);
                $table->decimal('index_ltp', 12, 2)->nullable();
                $table->decimal('atp', 12, 2)->nullable();
                $table->unsignedBigInteger('vtt')->default(0);
                $table->unsignedBigInteger('tbq')->default(0);
                $table->unsignedBigInteger('tsq')->default(0);
                $table->decimal('best_bid', 12, 2)->nullable();
                $table->decimal('best_ask', 12, 2)->nullable();
                $table->decimal('spread', 8, 2)->default(0);
                $table->decimal('micro_price', 12, 2)->nullable();
                $table->decimal('mid_price', 12, 2)->nullable();
                $table->decimal('open_price', 12, 2)->nullable();
                $table->decimal('high_price', 12, 2)->nullable();
                $table->decimal('low_price', 12, 2)->nullable();
                $table->decimal('close_price', 12, 2)->nullable();
                $table->unsignedBigInteger('cum_buy_qty')->default(0);
                $table->unsignedBigInteger('cum_sell_qty')->default(0);
                $table->bigInteger('cum_net_delta')->default(0);
                $table->unsignedBigInteger('min_buy_qty')->default(0);
                $table->unsignedBigInteger('min_sell_qty')->default(0);
                $table->bigInteger('min_net_delta')->default(0);
                $table->unsignedInteger('min_buy_trades')->default(0);
                $table->unsignedInteger('min_sell_trades')->default(0);
                $table->unsignedBigInteger('min_big_buy_qty')->default(0);
                $table->unsignedBigInteger('min_big_sell_qty')->default(0);
                $table->unsignedSmallInteger('min_big_buy_count')->default(0);
                $table->unsignedSmallInteger('min_big_sell_count')->default(0);
                $table->unsignedBigInteger('min_whale_buy_qty')->default(0);
                $table->unsignedBigInteger('min_whale_sell_qty')->default(0);
                $table->bigInteger('cvd')->default(0);
                $table->unsignedBigInteger('total_bid_depth')->default(0);
                $table->unsignedBigInteger('total_ask_depth')->default(0);
                $table->decimal('obi_ratio', 8, 3)->default(1.000);
                $table->decimal('obi_5', 8, 3)->nullable();
                $table->decimal('obi_10', 8, 3)->nullable();
                $table->decimal('obi_20', 8, 3)->nullable();
                $table->decimal('obi_30', 8, 3)->nullable();
                $table->decimal('book_slope_ratio', 8, 3)->nullable();
                $table->unsignedTinyInteger('bid_levels_count')->default(0);
                $table->unsignedTinyInteger('ask_levels_count')->default(0);
                $table->json('top_bid_walls_json')->nullable();
                $table->json('top_ask_walls_json')->nullable();
                $table->json('bids_30_json')->nullable();
                $table->json('asks_30_json')->nullable();
                $table->json('bid_stack_json')->nullable();
                $table->json('ask_stack_json')->nullable();
                $table->unsignedInteger('iceberg_count')->default(0);
                $table->unsignedInteger('spoof_count')->default(0);
                $table->string('wall_setup_signal', 32)->nullable();
                $table->decimal('wall_setup_price', 12, 2)->nullable();
                $table->string('wall_setup_reason', 255)->nullable();
                $table->json('meta_json')->nullable();
                $table->timestamps();

                $table->unique(['symbol', 'trade_date', 'minute_time'], 'of_dom_1mh_sym_date_min_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_flow_dom_snapshots_1m_history');

        if (Schema::hasColumn('order_flow_liquidity_alerts_history', 'symbol')) {
            Schema::table('order_flow_liquidity_alerts_history', function (Blueprint $table) {
                $table->dropIndex('of_liqh_sym_date_bkt_idx');
                $table->dropColumn('symbol');
            });
        }

        if (Schema::hasColumn('order_flow_liquidity_alerts', 'symbol')) {
            Schema::table('order_flow_liquidity_alerts', function (Blueprint $table) {
                $table->dropIndex('of_liq_sym_date_bkt_idx');
                $table->dropColumn('symbol');
            });
        }
    }
};
