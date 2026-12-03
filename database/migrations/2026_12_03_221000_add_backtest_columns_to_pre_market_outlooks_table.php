<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pre_market_outlooks')) {
            return;
        }

        Schema::table('pre_market_outlooks', function (Blueprint $table) {
            // Priority sub-scores for fast SQL filtering
            $table->decimal('p1_score', 6, 2)->default(0)->after('gap_points');
            $table->decimal('p2_score', 6, 2)->default(0)->after('p1_score');
            $table->decimal('p3_score', 6, 2)->default(0)->after('p2_score');
            $table->decimal('p4_score', 6, 2)->default(0)->after('p3_score');

            // Flat Previous Day Last 1H (14:30-15:30) metrics
            $table->decimal('last_hour_move_pts', 8, 2)->nullable()->after('p4_score');
            $table->decimal('last_hour_stock_bull_wt', 5, 1)->nullable()->after('last_hour_move_pts');
            $table->decimal('last_hour_stock_bear_wt', 5, 1)->nullable()->after('last_hour_stock_bull_wt');
            $table->decimal('last_hour_oi_diff_pct', 6, 1)->nullable()->after('last_hour_stock_bear_wt');
            $table->bigInteger('last_hour_of_net_delta')->default(0)->after('last_hour_oi_diff_pct');
            $table->decimal('last_hour_of_ratio', 5, 2)->default(1.00)->after('last_hour_of_net_delta');
            $table->decimal('yd_sup', 10, 2)->nullable()->after('last_hour_of_ratio');
            $table->decimal('yd_res', 10, 2)->nullable()->after('yd_sup');

            // Flat FII / DII metrics
            $table->decimal('fii_cash_net', 12, 2)->nullable()->after('yd_res');
            $table->decimal('dii_cash_net', 12, 2)->nullable()->after('fii_cash_net');
            $table->decimal('fii_idx_fut_net', 12, 2)->nullable()->after('dii_cash_net');
            $table->decimal('fii_idx_fut_long_pct', 5, 1)->nullable()->after('fii_idx_fut_net');

            // Flat News / Events counts
            $table->unsignedSmallInteger('high_impact_events_cnt')->default(0)->after('fii_idx_fut_long_pct');
            $table->unsignedSmallInteger('med_impact_events_cnt')->default(0)->after('high_impact_events_cnt');
            $table->unsignedSmallInteger('bull_news_cnt')->default(0)->after('med_impact_events_cnt');
            $table->unsignedSmallInteger('bear_news_cnt')->default(0)->after('bull_news_cnt');

            // Actual Intraday Outcome (populated at EOD 15:45 for backtesting accuracy)
            $table->decimal('day_open', 10, 2)->nullable()->after('bear_news_cnt');
            $table->decimal('day_high', 10, 2)->nullable()->after('day_open');
            $table->decimal('day_low', 10, 2)->nullable()->after('day_high');
            $table->decimal('day_close', 10, 2)->nullable()->after('day_low');
            $table->decimal('first_15m_move_pts', 8, 2)->nullable()->after('day_close');
            $table->decimal('first_30m_move_pts', 8, 2)->nullable()->after('first_15m_move_pts');
            $table->decimal('day_move_pts', 8, 2)->nullable()->after('first_30m_move_pts');
            $table->boolean('bias_hit')->nullable()->after('day_move_pts');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('pre_market_outlooks')) {
            return;
        }

        Schema::table('pre_market_outlooks', function (Blueprint $table) {
            $table->dropColumn([
                'p1_score', 'p2_score', 'p3_score', 'p4_score',
                'last_hour_move_pts', 'last_hour_stock_bull_wt', 'last_hour_stock_bear_wt',
                'last_hour_oi_diff_pct', 'last_hour_of_net_delta', 'last_hour_of_ratio',
                'yd_sup', 'yd_res',
                'fii_cash_net', 'dii_cash_net', 'fii_idx_fut_net', 'fii_idx_fut_long_pct',
                'high_impact_events_cnt', 'med_impact_events_cnt', 'bull_news_cnt', 'bear_news_cnt',
                'day_open', 'day_high', 'day_low', 'day_close',
                'first_15m_move_pts', 'first_30m_move_pts', 'day_move_pts', 'bias_hit',
            ]);
        });
    }
};
