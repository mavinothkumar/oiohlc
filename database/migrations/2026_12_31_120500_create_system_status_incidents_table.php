<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('system_status_incidents')) {
            return;
        }

        Schema::create('system_status_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('component', 64)->index();
            $table->string('component_type', 24)->default('DAEMON'); // DAEMON | CRON | FEED
            $table->string('status', 16)->default('DOWN')->index();    // DOWN | RECOVERED
            $table->string('severity', 16)->default('WARNING');      // CRITICAL | WARNING | INFO
            $table->dateTime('started_at')->index();
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('recovered_at')->nullable();
            $table->unsignedInteger('duration_sec')->nullable();
            $table->string('reason', 255);
            $table->text('details')->nullable();
            $table->timestamps();

            $table->index(['component', 'status']);
            $table->index(['status', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_status_incidents');
    }
};
