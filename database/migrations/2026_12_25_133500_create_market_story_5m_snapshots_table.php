<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('market_story_5m_snapshots')) {
            return;
        }

        Schema::create('market_story_5m_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 16)->default('NIFTY')->index();
            $table->date('trade_date')->index();
            $table->string('bar_time', 5)->index(); // HH:MM (5m bucket start, e.g. 09:15)

            // OHLC & Reference Context
            $table->decimal('open_price', 12, 2)->nullable();
            $table->decimal('high_price', 12, 2)->nullable();
            $table->decimal('low_price', 12, 2)->nullable();
            $table->decimal('close_price', 12, 2)->nullable();
            $table->decimal('vwap', 12, 2)->nullable();
            $table->decimal('poc', 12, 2)->nullable();
            $table->decimal('vah', 12, 2)->nullable();
            $table->decimal('val', 12, 2)->nullable();

            // 3-Timeframe Normalized Composite Scores (-100.0 .. +100.0)
            $table->decimal('score_5m', 6, 2)->default(0);
            $table->decimal('score_15m', 6, 2)->default(0);
            $table->decimal('score_day', 6, 2)->default(0);

            // Active factor coverage (how many of the 38 factors had live data on this bar)
            $table->unsignedTinyInteger('active_factors_count')->default(0);
            $table->unsignedTinyInteger('bull_factors_count')->default(0);
            $table->unsignedTinyInteger('bear_factors_count')->default(0);

            // Regime & Persistence
            $table->string('regime', 24)->default('SIDEWAYS')->index(); // TREND_BULL, TREND_BEAR, SIDEWAYS, VOLATILE
            $table->integer('persistence_bars')->default(0); // +N bull streak, -N bear streak
            $table->string('alignment_state', 24)->default('MIXED'); // ALIGNED_BULL, ALIGNED_BEAR, REVERSAL_UP, REVERSAL_DOWN, CONFLICT, NEUTRAL

            // Shadow signal (triggers when score crosses threshold for >=2 bars after 09:30)
            $table->boolean('shadow_triggered')->default(false)->index();
            $table->string('shadow_direction', 12)->nullable(); // BULL / BEAR

            // Forward grading (populated automatically during backfill)
            $table->decimal('fwd_30m_pts', 8, 2)->nullable();
            $table->decimal('fwd_60m_pts', 8, 2)->nullable();
            $table->decimal('fwd_eod_pts', 8, 2)->nullable();

            // Human-readable evolving story sentence
            $table->text('story_text')->nullable();

            // Full structured payloads for the 38-Factor × Time Heatmap UI
            $table->json('groups_json')->nullable();      // 7 group totals (5m, 15m, day)
            $table->json('factors_json')->nullable();     // all 38 factors {id, group, name, s5, s15, sd, raw}
            $table->json('prev_day_json')->nullable();    // prior-day anchor context

            $table->timestamps();

            $table->unique(['symbol', 'trade_date', 'bar_time'], 'ms5m_sym_date_bar_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_story_5m_snapshots');
    }
};
