<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('future_5m_flow_candles', function (Blueprint $table) {
            $table->unsignedTinyInteger('pos_delta_rank')->nullable()->after('vol_rank');
            $table->unsignedTinyInteger('neg_delta_rank')->nullable()->after('pos_delta_rank');
            $table->decimal('opt_up_wt', 5, 2)->nullable()->after('oi_bias');
            $table->decimal('opt_down_wt', 5, 2)->nullable()->after('opt_up_wt');
            $table->string('opt_verdict', 80)->nullable()->after('opt_down_wt');
            $table->json('top_strikes_json')->nullable()->after('opt_verdict');
        });
    }

    public function down(): void
    {
        Schema::table('future_5m_flow_candles', function (Blueprint $table) {
            $table->dropColumn([
                'pos_delta_rank',
                'neg_delta_rank',
                'opt_up_wt',
                'opt_down_wt',
                'opt_verdict',
                'top_strikes_json',
            ]);
        });
    }
};
