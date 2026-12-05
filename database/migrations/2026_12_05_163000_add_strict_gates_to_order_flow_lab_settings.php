<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_flow_lab_settings', function (Blueprint $table) {
            $table->boolean('strict_mode')->default(true)->after('auto_refresh_sec');
            $table->unsignedTinyInteger('min_aligned_patterns')->default(2)->after('strict_mode');
            $table->boolean('require_vwap_alignment')->default(true)->after('min_aligned_patterns');
            $table->boolean('require_delta_alignment')->default(true)->after('require_vwap_alignment');
            $table->unsignedTinyInteger('signal_cooldown_bars')->default(4)->after('require_delta_alignment');
        });
    }

    public function down(): void
    {
        Schema::table('order_flow_lab_settings', function (Blueprint $table) {
            $table->dropColumn([
                'strict_mode',
                'min_aligned_patterns',
                'require_vwap_alignment',
                'require_delta_alignment',
                'signal_cooldown_bars',
            ]);
        });
    }
};
