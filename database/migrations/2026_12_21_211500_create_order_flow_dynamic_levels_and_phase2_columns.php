<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('order_flow_dynamic_levels')) {
            Schema::create('order_flow_dynamic_levels', function (Blueprint $table) {
                $table->id();
                $table->string('symbol', 24)->default('NIFTY');
                $table->date('trade_date');
                $table->decimal('price_zone', 12, 2);
                $table->string('side', 12); // SUPPORT, RESISTANCE
                $table->string('status', 12)->default('ACTIVE'); // ACTIVE, BROKEN, FLIPPED, EXPIRED
                $table->unsignedTinyInteger('score')->default(0); // 0-100
                $table->unsignedSmallInteger('touches')->default(0);
                $table->unsignedSmallInteger('absorptions')->default(0);
                $table->unsignedSmallInteger('reloads')->default(0);
                $table->unsignedSmallInteger('spoof_pulls')->default(0);
                $table->unsignedBigInteger('peak_resting_qty')->default(0);
                $table->dateTime('last_event_ts')->nullable();
                $table->json('meta_json')->nullable();
                $table->timestamps();

                $table->unique(['symbol', 'trade_date', 'price_zone'], 'uq_ofdl_sym_date_zone');
                $table->index(['symbol', 'trade_date', 'status'], 'idx_ofdl_sym_date_status');
            });
        }

        foreach (['order_flow_dom_snapshots_1m', 'order_flow_dom_snapshots_1m_history'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (!Schema::hasColumn($tableName, 'market_state')) {
                    $table->string('market_state', 32)->nullable();
                }
                if (!Schema::hasColumn($tableName, 'regime_label')) {
                    $table->string('regime_label', 48)->nullable();
                }
                if (!Schema::hasColumn($tableName, 'ad_phase')) {
                    $table->string('ad_phase', 24)->nullable();
                }
                if (!Schema::hasColumn($tableName, 'bull_rev_prob')) {
                    $table->unsignedTinyInteger('bull_rev_prob')->default(0);
                }
                if (!Schema::hasColumn($tableName, 'bear_rev_prob')) {
                    $table->unsignedTinyInteger('bear_rev_prob')->default(0);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_flow_dynamic_levels');

        foreach (['order_flow_dom_snapshots_1m', 'order_flow_dom_snapshots_1m_history'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $cols = array_filter([
                    'market_state',
                    'regime_label',
                    'ad_phase',
                    'bull_rev_prob',
                    'bear_rev_prob',
                ], fn ($c) => Schema::hasColumn($tableName, $c));
                if ($cols) {
                    $table->dropColumn(array_values($cols));
                }
            });
        }
    }
};
