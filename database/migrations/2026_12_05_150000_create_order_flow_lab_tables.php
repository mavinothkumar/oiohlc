<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_flow_lab_settings', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 20)->unique();
            $table->unsignedInteger('bin_size_pts')->default(10);
            $table->unsignedInteger('tpo_period_mins')->default(30);
            $table->decimal('eq_chop_buffer_pts', 8, 2)->default(25.00);
            $table->unsignedTinyInteger('min_individual_trigger')->default(65);
            $table->unsignedTinyInteger('min_overall_score')->default(70);
            $table->unsignedTinyInteger('min_alert_level')->default(60);
            $table->boolean('sound_alerts_enabled')->default(true);
            $table->unsignedInteger('auto_refresh_sec')->default(15);
            $table->json('pattern_configs')->nullable();
            $table->timestamps();
        });

        Schema::create('order_flow_lab_snapshots', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date')->index();
            $table->string('bar_time', 8); // e.g. 09:30
            $table->string('symbol', 20)->default('NIFTY');
            $table->decimal('open', 12, 2);
            $table->decimal('high', 12, 2);
            $table->decimal('low', 12, 2);
            $table->decimal('close', 12, 2);
            $table->unsignedBigInteger('volume')->default(0);
            $table->bigInteger('net_delta')->default(0);
            $table->bigInteger('cvd')->default(0);
            $table->unsignedTinyInteger('overall_score')->default(0);
            $table->string('bias', 16)->default('NEUTRAL'); // BULLISH, BEARISH, NEUTRAL
            $table->string('signal_action', 24)->default('WAIT'); // BUY_CE, BUY_PE, WAIT, VETO
            $table->string('trigger_source', 24)->default('NONE'); // SOLO_PATTERN, OVERALL_CONFLUENCE, NONE
            $table->unsignedTinyInteger('active_patterns_count')->default(0);
            $table->json('patterns_json')->nullable();
            $table->json('levels_json')->nullable();
            $table->timestamps();

            $table->unique(['symbol', 'trade_date', 'bar_time'], 'ofl_snap_unique');
        });

        Schema::create('order_flow_lab_alerts', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date')->index();
            $table->string('alert_time', 8);
            $table->string('symbol', 20)->default('NIFTY');
            $table->string('alert_type', 32); // SOLO_TRIGGER, CONFLUENCE_TRIGGER, TRAP_WARNING, CHOP_VETO
            $table->string('pattern_id', 48)->nullable();
            $table->string('direction', 16)->default('NEUTRAL'); // BULLISH, BEARISH, NEUTRAL
            $table->unsignedTinyInteger('score')->default(0);
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('sl_price', 12, 2)->nullable();
            $table->decimal('t1_price', 12, 2)->nullable();
            $table->decimal('t2_price', 12, 2)->nullable();
            $table->string('title', 160);
            $table->json('details_json')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->unique(['symbol', 'trade_date', 'alert_time', 'alert_type', 'pattern_id'], 'ofl_alert_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_flow_lab_alerts');
        Schema::dropIfExists('order_flow_lab_snapshots');
        Schema::dropIfExists('order_flow_lab_settings');
    }
};
