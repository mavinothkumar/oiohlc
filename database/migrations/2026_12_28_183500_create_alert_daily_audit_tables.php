<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('alert_daily_scorecards')) {
            Schema::create('alert_daily_scorecards', function (Blueprint $table) {
                $table->id();
                $table->date('trade_date')->index();
                $table->string('symbol', 24)->default('NIFTY');
                $table->string('source', 64)->index();
                $table->string('alert_type', 96)->index();
                $table->string('direction', 16)->default('NEUTRAL');
                $table->boolean('is_combo')->default(false)->index();
                $table->unsignedInteger('total_count')->default(0);
                $table->unsignedInteger('scored_count')->default(0);
                $table->unsignedInteger('win_5m')->default(0);
                $table->unsignedInteger('n_5m')->default(0);
                $table->decimal('wr_5m', 5, 1)->nullable();
                $table->decimal('avg_5m', 8, 2)->nullable();
                $table->unsignedInteger('win_15m')->default(0);
                $table->unsignedInteger('n_15m')->default(0);
                $table->decimal('wr_15m', 5, 1)->nullable();
                $table->decimal('avg_15m', 8, 2)->nullable();
                $table->unsignedInteger('win_30m')->default(0);
                $table->unsignedInteger('n_30m')->default(0);
                $table->decimal('wr_30m', 5, 1)->nullable();
                $table->decimal('avg_30m', 8, 2)->nullable();
                $table->decimal('avg_mfe_30m', 8, 2)->nullable();
                $table->decimal('avg_mae_30m', 8, 2)->nullable();
                $table->unsignedInteger('hit_20p_count')->default(0);
                $table->string('verdict', 24)->default('MONITOR')->index();
                $table->json('sample_times')->nullable();
                $table->timestamps();

                $table->unique(
                    ['trade_date', 'symbol', 'source', 'alert_type', 'direction', 'is_combo'],
                    'uniq_alert_daily_scorecard'
                );
            });
        }

        if (!Schema::hasTable('alert_tuning_findings')) {
            Schema::create('alert_tuning_findings', function (Blueprint $table) {
                $table->id();
                $table->string('finding_key', 191)->unique();
                $table->date('trade_date')->index();
                $table->string('symbol', 24)->default('NIFTY');
                $table->string('source', 64)->index();
                $table->string('alert_type', 96)->nullable();
                $table->string('category', 32)->index(); // KEEP, TUNE, PRUNE, COMBO_EDGE, BUG, DATA_QUALITY
                $table->string('status', 24)->default('OPEN')->index(); // OPEN, MONITORING, APPROVED, IMPLEMENTED, REMOVED, REJECTED
                $table->string('severity', 16)->default('MEDIUM'); // HIGH, MEDIUM, LOW
                $table->string('title', 255);
                $table->text('evidence');
                $table->text('proposed_action')->nullable();
                $table->json('metrics_json')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_tuning_findings');
        Schema::dropIfExists('alert_daily_scorecards');
    }
};
