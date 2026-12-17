<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('volume_profile_shape_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 20)->default('NIFTY');
            $table->date('trade_date')->index();
            $table->string('bar_time', 8);
            $table->decimal('open', 12, 2);
            $table->decimal('high', 12, 2);
            $table->decimal('low', 12, 2);
            $table->decimal('close', 12, 2);
            $table->unsignedBigInteger('volume')->default(0);
            $table->bigInteger('net_delta')->default(0);
            $table->bigInteger('cvd')->default(0);
            $table->decimal('vwap', 12, 2)->nullable();
            $table->string('shape', 24)->default('FORMING');
            $table->string('shape_label', 64)->nullable();
            $table->unsignedTinyInteger('confidence')->default(0);
            $table->string('bias', 16)->default('NEUTRAL');
            $table->decimal('poc', 12, 2)->nullable();
            $table->decimal('vah', 12, 2)->nullable();
            $table->decimal('val', 12, 2)->nullable();
            $table->decimal('thin_stem_level', 12, 2)->nullable();
            $table->decimal('lvn_gap_low', 12, 2)->nullable();
            $table->decimal('lvn_gap_high', 12, 2)->nullable();
            $table->decimal('target_level', 12, 2)->nullable();
            $table->string('hint_text', 255)->nullable();
            $table->string('rule_text', 255)->nullable();
            $table->boolean('alert_triggered')->default(false);
            $table->string('alert_direction', 16)->nullable();
            $table->unsignedTinyInteger('alert_score')->default(0);
            $table->string('alert_title', 180)->nullable();
            $table->string('alert_reason', 255)->nullable();
            $table->decimal('sl_price', 12, 2)->nullable();
            $table->decimal('t1_price', 12, 2)->nullable();
            $table->decimal('t2_price', 12, 2)->nullable();
            $table->json('bins_summary_json')->nullable();
            $table->json('meta_json')->nullable();
            $table->timestamps();

            $table->unique(['symbol', 'trade_date', 'bar_time'], 'vps_sym_date_time_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('volume_profile_shape_snapshots');
    }
};
