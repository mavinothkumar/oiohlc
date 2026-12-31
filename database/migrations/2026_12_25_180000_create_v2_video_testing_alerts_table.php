<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('v2_video_testing_alerts')) {
            return;
        }

        Schema::create('v2_video_testing_alerts', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date')->index();
            $table->string('alert_time', 8);
            $table->string('bar_slot', 5)->index();
            $table->string('symbol', 20)->default('NIFTY')->index();
            $table->string('expiry_date', 10)->nullable();

            // Fixed classification tags requested for all video-derived testing alerts
            $table->string('tier', 16)->default('TIER_S')->index();
            $table->string('environment', 16)->default('TESTING')->index();
            $table->string('category', 16)->default('VIDEO')->index();
            $table->boolean('allow_execution')->default(false);

            // Extensible rule identity (V1_*, V2_*, V3_*, V4_*, ...)
            $table->string('video_code', 48)->index();
            $table->string('video_title', 160);
            $table->string('rule_name', 120);
            $table->string('direction', 16)->default('NEUTRAL'); // BULLISH | BEARISH | NEUTRAL

            // Price levels & suggested reference plan
            $table->decimal('price', 10, 2)->nullable();
            $table->decimal('sl_price', 10, 2)->nullable();
            $table->decimal('target_price', 10, 2)->nullable();
            $table->string('target_label', 40)->nullable();

            // Rich explanation payload
            $table->string('summary', 255);
            $table->text('why_text');
            $table->json('checklist_json')->nullable();
            $table->json('metrics_json')->nullable();
            $table->json('snapshot_json')->nullable();
            $table->timestamps();

            $table->unique(
                ['symbol', 'trade_date', 'bar_slot', 'video_code', 'direction'],
                'uq_v2_video_alert_bar_rule'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_video_testing_alerts');
    }
};
