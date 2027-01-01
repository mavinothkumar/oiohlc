<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dual_confluence_5m_snapshots')) {
            return;
        }

        Schema::create('dual_confluence_5m_snapshots', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date');
            $table->string('bar_time', 8);

            // NIFTY snapshot
            $table->decimal('nf_score', 6, 2)->default(0);
            $table->integer('nf_sw')->nullable();
            $table->decimal('nf_oi_skew', 8, 2)->nullable();
            $table->decimal('nf_story', 6, 2)->nullable();
            $table->decimal('nf_top8', 6, 2)->nullable();
            $table->decimal('nf_spot', 10, 2)->nullable();

            // BANKNIFTY (BN) snapshot
            $table->decimal('bn_score', 6, 2)->default(0);
            $table->integer('bn_sw')->nullable();
            $table->decimal('bn_oi_skew', 8, 2)->nullable();
            $table->decimal('bn_story', 6, 2)->nullable();
            $table->decimal('bn_top8', 6, 2)->nullable();
            $table->decimal('bn_spot', 10, 2)->nullable();

            // Combined confluence outcome
            $table->decimal('combined_score', 6, 2)->default(0);
            $table->unsignedTinyInteger('saturation_pct')->default(0);
            $table->string('direction', 12)->default('NEUTRAL');
            $table->string('state', 24)->default('NEUTRAL');
            $table->boolean('is_locked')->default(false);
            $table->timestamps();

            $table->unique(['trade_date', 'bar_time'], 'uniq_dual_conf_5m_date_time');
            $table->index(['trade_date', 'state', 'combined_score'], 'idx_dual_conf_5m_state_score');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dual_confluence_5m_snapshots');
    }
};
