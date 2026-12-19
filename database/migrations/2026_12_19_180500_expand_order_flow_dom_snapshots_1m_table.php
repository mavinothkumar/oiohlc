<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_flow_dom_snapshots_1m', function (Blueprint $table) {
            $table->string('source', 24)->default('BROWSER')->after('symbol');
            $table->string('instrument', 100)->nullable()->after('source');
            $table->decimal('index_ltp', 12, 2)->nullable()->after('ltp');
            $table->decimal('atp', 12, 2)->nullable()->after('index_ltp');
            $table->unsignedBigInteger('vtt')->default(0)->after('atp');
            $table->unsignedBigInteger('tbq')->default(0)->after('vtt');
            $table->unsignedBigInteger('tsq')->default(0)->after('tbq');
            $table->decimal('micro_price', 12, 2)->nullable()->after('spread');
            $table->decimal('mid_price', 12, 2)->nullable()->after('micro_price');
            $table->decimal('open_price', 12, 2)->nullable()->after('mid_price');
            $table->decimal('high_price', 12, 2)->nullable()->after('open_price');
            $table->decimal('low_price', 12, 2)->nullable()->after('high_price');
            $table->decimal('close_price', 12, 2)->nullable()->after('low_price');
            $table->unsignedInteger('min_buy_trades')->default(0)->after('min_net_delta');
            $table->unsignedInteger('min_sell_trades')->default(0)->after('min_buy_trades');
            $table->unsignedBigInteger('min_big_buy_qty')->default(0)->after('min_sell_trades');
            $table->unsignedBigInteger('min_big_sell_qty')->default(0)->after('min_big_buy_qty');
            $table->unsignedSmallInteger('min_big_buy_count')->default(0)->after('min_big_sell_qty');
            $table->unsignedSmallInteger('min_big_sell_count')->default(0)->after('min_big_buy_count');
            $table->unsignedBigInteger('min_whale_buy_qty')->default(0)->after('min_big_sell_count');
            $table->unsignedBigInteger('min_whale_sell_qty')->default(0)->after('min_whale_buy_qty');
            $table->bigInteger('cvd')->default(0)->after('min_whale_sell_qty');
            $table->decimal('obi_5', 8, 3)->nullable()->after('obi_ratio');
            $table->decimal('obi_10', 8, 3)->nullable()->after('obi_5');
            $table->decimal('obi_20', 8, 3)->nullable()->after('obi_10');
            $table->decimal('obi_30', 8, 3)->nullable()->after('obi_20');
            $table->decimal('book_slope_ratio', 8, 3)->nullable()->after('obi_30');
            $table->unsignedTinyInteger('bid_levels_count')->default(0)->after('book_slope_ratio');
            $table->unsignedTinyInteger('ask_levels_count')->default(0)->after('bid_levels_count');
            $table->json('bids_30_json')->nullable()->after('top_ask_walls_json');
            $table->json('asks_30_json')->nullable()->after('bids_30_json');
            $table->json('bid_stack_json')->nullable()->after('asks_30_json');
            $table->json('ask_stack_json')->nullable()->after('bid_stack_json');
            $table->json('meta_json')->nullable()->after('wall_setup_reason');
        });
    }

    public function down(): void
    {
        Schema::table('order_flow_dom_snapshots_1m', function (Blueprint $table) {
            $table->dropColumn([
                'source',
                'instrument',
                'index_ltp',
                'atp',
                'vtt',
                'tbq',
                'tsq',
                'micro_price',
                'mid_price',
                'open_price',
                'high_price',
                'low_price',
                'close_price',
                'min_buy_trades',
                'min_sell_trades',
                'min_big_buy_qty',
                'min_big_sell_qty',
                'min_big_buy_count',
                'min_big_sell_count',
                'min_whale_buy_qty',
                'min_whale_sell_qty',
                'cvd',
                'obi_5',
                'obi_10',
                'obi_20',
                'obi_30',
                'book_slope_ratio',
                'bid_levels_count',
                'ask_levels_count',
                'bids_30_json',
                'asks_30_json',
                'bid_stack_json',
                'ask_stack_json',
                'meta_json',
            ]);
        });
    }
};
