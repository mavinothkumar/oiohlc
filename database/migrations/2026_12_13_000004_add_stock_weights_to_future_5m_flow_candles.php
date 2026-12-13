<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('future_5m_flow_candles', function (Blueprint $table) {
            $table->decimal('stk_up_wt', 5, 2)->nullable()->after('opt_verdict');
            $table->decimal('stk_down_wt', 5, 2)->nullable()->after('stk_up_wt');
        });
    }

    public function down(): void
    {
        Schema::table('future_5m_flow_candles', function (Blueprint $table) {
            $table->dropColumn(['stk_up_wt', 'stk_down_wt']);
        });
    }
};
