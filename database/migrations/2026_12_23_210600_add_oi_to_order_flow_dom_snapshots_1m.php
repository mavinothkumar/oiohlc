<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('order_flow_dom_snapshots_1m')) {
            return;
        }

        Schema::table('order_flow_dom_snapshots_1m', function (Blueprint $table) {
            if (!Schema::hasColumn('order_flow_dom_snapshots_1m', 'oi')) {
                $table->unsignedBigInteger('oi')->nullable()->after('tsq');
            }
            if (!Schema::hasColumn('order_flow_dom_snapshots_1m', 'min_oi_delta')) {
                $table->bigInteger('min_oi_delta')->nullable()->after('oi');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('order_flow_dom_snapshots_1m')) {
            return;
        }

        Schema::table('order_flow_dom_snapshots_1m', function (Blueprint $table) {
            if (Schema::hasColumn('order_flow_dom_snapshots_1m', 'min_oi_delta')) {
                $table->dropColumn('min_oi_delta');
            }
            if (Schema::hasColumn('order_flow_dom_snapshots_1m', 'oi')) {
                $table->dropColumn('oi');
            }
        });
    }
};
