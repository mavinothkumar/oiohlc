<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_engine_settings', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key', 64)->index();
            $table->json('settings_json');
            $table->json('changed_keys')->nullable();
            $table->string('source', 32)->default('ui');
            $table->timestamps();
            $table->index(['setting_key', 'created_at'], 'idx_tes_key_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_engine_settings');
    }
};
