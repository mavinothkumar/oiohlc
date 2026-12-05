<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_flow_lab_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('min_stock_breadth_pct')->default(85)->after('signal_cooldown_bars');
            $table->unsignedTinyInteger('min_option_breadth_pct')->default(75)->after('min_stock_breadth_pct');
            $table->unsignedInteger('max_candle_range_pts')->default(45)->after('min_option_breadth_pct');
            $table->boolean('morning_window_only')->default(true)->after('max_candle_range_pts');
            $table->boolean('use_50pct_pullback_entry')->default(true)->after('morning_window_only');
        });
    }

    public function down(): void
    {
        Schema::table('order_flow_lab_settings', function (Blueprint $table) {
            $table->dropColumn([
                'min_stock_breadth_pct',
                'min_option_breadth_pct',
                'max_candle_range_pts',
                'morning_window_only',
                'use_50pct_pullback_entry',
            ]);
        });
    }
};
