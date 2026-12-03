<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_news_items', function (Blueprint $table) {
            $table->id();
            $table->string('region', 16)->index(); // 'india' | 'global'
            $table->string('source', 120);
            $table->string('title', 500);
            $table->text('url');
            $table->char('url_hash', 64)->unique();
            $table->text('summary')->nullable();
            $table->string('category', 64)->default('Markets')->index();
            $table->string('sentiment', 16)->default('neutral')->index(); // 'bullish' | 'bearish' | 'neutral'
            $table->unsignedInteger('trend_score')->default(50)->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->index(['region', 'published_at']);
        });

        Schema::create('market_economic_events', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 120)->unique();
            $table->string('title', 300);
            $table->string('country', 10)->index(); // 'IN', 'US', 'EU', 'GB', 'JP', 'CN'
            $table->string('region', 16)->index(); // 'india' | 'global'
            $table->string('currency', 12)->nullable();
            $table->tinyInteger('importance')->default(0)->index(); // 1=High, 0=Medium, -1=Low
            $table->string('importance_label', 16)->default('Medium')->index();
            $table->timestamp('event_at')->index();
            $table->date('event_date')->index(); // IST date (Asia/Kolkata)
            $table->string('period', 64)->nullable();
            $table->string('unit', 24)->nullable();
            $table->string('forecast', 64)->nullable();
            $table->string('previous', 64)->nullable();
            $table->string('actual', 64)->nullable();
            $table->string('status', 20)->default('upcoming')->index(); // 'upcoming' | 'completed'
            $table->string('outcome_status', 20)->default('pending')->index(); // 'pending' | 'beat' | 'missed' | 'inline' | 'neutral'
            $table->string('reaction_bias', 20)->default('neutral'); // 'bullish' | 'bearish' | 'volatile' | 'neutral'
            $table->text('expected_reaction')->nullable();
            $table->text('market_reaction')->nullable();
            $table->text('description')->nullable();
            $table->string('source', 120)->nullable();
            $table->timestamps();

            $table->index(['event_date', 'importance']);
            $table->index(['region', 'event_date']);
        });

        Schema::create('market_daily_briefings', function (Blueprint $table) {
            $table->id();
            $table->date('briefing_date')->unique(); // IST date
            $table->string('summary_title', 300);
            $table->json('payload');
            $table->timestamp('notified_at')->nullable()->index();
            $table->timestamp('acknowledged_at')->nullable();
            $table->json('channels_sent')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_daily_briefings');
        Schema::dropIfExists('market_economic_events');
        Schema::dropIfExists('market_news_items');
    }
};
