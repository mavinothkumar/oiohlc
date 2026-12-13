<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('future_5m_flow_candles', function (Blueprint $table) {
            $table->integer('buy_trades')->default(0)->after('sell_qty');
            $table->integer('sell_trades')->default(0)->after('buy_trades');
            $table->integer('avg_clip_qty')->default(0)->after('sell_trades');
            $table->integer('iceberg_buy')->default(0)->after('bid_block_price');
            $table->integer('iceberg_sell')->default(0)->after('iceberg_buy');
            $table->integer('spoof_count')->default(0)->after('iceberg_sell');
            $table->integer('slicing_count')->default(0)->after('spoof_count');
            $table->boolean('is_stealth_slicing')->default(false)->after('slicing_count');
            $table->decimal('activity_width_mult', 4, 2)->default(1.00)->after('is_stealth_slicing');
            $table->json('top_vol_zones_json')->nullable()->after('top_strikes_json');
        });
    }

    public function down(): void
    {
        Schema::table('future_5m_flow_candles', function (Blueprint $table) {
            $table->dropColumn([
                'buy_trades',
                'sell_trades',
                'avg_clip_qty',
                'iceberg_buy',
                'iceberg_sell',
                'spoof_count',
                'slicing_count',
                'is_stealth_slicing',
                'activity_width_mult',
                'top_vol_zones_json',
            ]);
        });
    }
};
