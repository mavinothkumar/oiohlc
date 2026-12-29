<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('alert_source_classifications')) {
            Schema::create('alert_source_classifications', function (Blueprint $table) {
                $table->id();
                $table->string('source', 64)->index();
                $table->string('alert_type', 96)->default('*')->index(); // '*' applies to entire source unless overridden
                $table->string('pillar', 32)->default('STRUCTURE')->index(); // STRUCTURE, ORDER_FLOW, EXECUTION, NOISE
                $table->string('display_label', 96)->nullable();
                $table->string('verdict_override', 24)->nullable(); // PROMOTE, KEEP, MONITOR, TUNE, PRUNE_CANDIDATE, NOISE_NEUTRAL
                $table->decimal('weight_multiplier', 5, 2)->nullable(); // Optional manual override (e.g. 0.00 to 2.00)
                $table->decimal('invalidation_pts', 6, 2)->default(12.00); // Adverse break threshold against anchor price
                $table->decimal('confirmation_pts', 6, 2)->default(6.00);  // Favorable follow-through threshold
                $table->decimal('extension_pts', 6, 2)->default(25.00);    // Move considered extended / late
                $table->boolean('is_hidden_by_default')->default(false)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['source', 'alert_type'], 'uniq_alert_source_classification');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_source_classifications');
    }
};
