<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bnf_v2_ui_settings')) {
            Schema::create('bnf_v2_ui_settings', function (Blueprint $table) {
                $table->id();
                $table->string('page_key', 64)->unique();
                $table->json('settings_json');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bnf_v2_ui_settings');
    }
};
