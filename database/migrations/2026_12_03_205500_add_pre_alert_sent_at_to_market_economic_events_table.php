<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('market_economic_events', function (Blueprint $table) {
            $table->timestamp('pre_alert_sent_at')->nullable()->after('source')->index();
        });
    }

    public function down(): void
    {
        Schema::table('market_economic_events', function (Blueprint $table) {
            $table->dropColumn('pre_alert_sent_at');
        });
    }
};
