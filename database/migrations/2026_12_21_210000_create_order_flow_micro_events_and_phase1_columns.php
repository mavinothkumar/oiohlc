<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('order_flow_micro_events')) {
            Schema::create('order_flow_micro_events', function (Blueprint $table) {
                $table->id();
                $table->string('symbol', 24)->default('NIFTY');
                $table->string('instrument', 100)->nullable();
                $table->date('trade_date');
                $table->string('minute_time', 5);
                $table->dateTime('event_ts');
                $table->unsignedBigInteger('event_ms')->default(0);
                $table->string('event_type', 32); // ICEBERG, RELOAD, LIQ_SWEEP
                $table->string('side', 8); // BID, ASK, BUY, SELL
                $table->decimal('price', 12, 2);
                $table->unsignedBigInteger('qty')->default(0);
                $table->unsignedTinyInteger('levels_cleared')->default(0);
                $table->unsignedTinyInteger('score')->default(0); // 0-100 probability/strength score
                $table->decimal('price_displacement', 8, 2)->nullable();
                $table->json('details_json')->nullable();
                $table->timestamps();

                $table->index(['symbol', 'trade_date', 'event_ts'], 'idx_ofme_sym_date_ts');
                $table->index(['symbol', 'trade_date', 'event_type'], 'idx_ofme_sym_date_type');
                $table->index(['symbol', 'trade_date', 'minute_time'], 'idx_ofme_sym_date_min');
            });
        }

        Schema::table('order_flow_dom_snapshots_1m', function (Blueprint $table) {
            if (!Schema::hasColumn('order_flow_dom_snapshots_1m', 'iceberg_max_score')) {
                $table->unsignedTinyInteger('iceberg_max_score')->default(0)->after('iceberg_count');
            }
            if (!Schema::hasColumn('order_flow_dom_snapshots_1m', 'reload_events_count')) {
                $table->unsignedSmallInteger('reload_events_count')->default(0)->after('iceberg_max_score');
            }
            if (!Schema::hasColumn('order_flow_dom_snapshots_1m', 'sweep_events_count')) {
                $table->unsignedSmallInteger('sweep_events_count')->default(0)->after('reload_events_count');
            }
            if (!Schema::hasColumn('order_flow_dom_snapshots_1m', 'mtf_confluence_json')) {
                $table->json('mtf_confluence_json')->nullable()->after('meta_json');
            }
        });

        if (Schema::hasTable('order_flow_dom_snapshots_1m_history')) {
            Schema::table('order_flow_dom_snapshots_1m_history', function (Blueprint $table) {
                if (!Schema::hasColumn('order_flow_dom_snapshots_1m_history', 'iceberg_max_score')) {
                    $table->unsignedTinyInteger('iceberg_max_score')->default(0);
                }
                if (!Schema::hasColumn('order_flow_dom_snapshots_1m_history', 'reload_events_count')) {
                    $table->unsignedSmallInteger('reload_events_count')->default(0);
                }
                if (!Schema::hasColumn('order_flow_dom_snapshots_1m_history', 'sweep_events_count')) {
                    $table->unsignedSmallInteger('sweep_events_count')->default(0);
                }
                if (!Schema::hasColumn('order_flow_dom_snapshots_1m_history', 'mtf_confluence_json')) {
                    $table->json('mtf_confluence_json')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_flow_micro_events');

        Schema::table('order_flow_dom_snapshots_1m', function (Blueprint $table) {
            $cols = array_filter([
                'iceberg_max_score',
                'reload_events_count',
                'sweep_events_count',
                'mtf_confluence_json',
            ], fn ($c) => Schema::hasColumn('order_flow_dom_snapshots_1m', $c));
            if ($cols) {
                $table->dropColumn(array_values($cols));
            }
        });

        if (Schema::hasTable('order_flow_dom_snapshots_1m_history')) {
            Schema::table('order_flow_dom_snapshots_1m_history', function (Blueprint $table) {
                $cols = array_filter([
                    'iceberg_max_score',
                    'reload_events_count',
                    'sweep_events_count',
                    'mtf_confluence_json',
                ], fn ($c) => Schema::hasColumn('order_flow_dom_snapshots_1m_history', $c));
                if ($cols) {
                    $table->dropColumn(array_values($cols));
                }
            });
        }
    }
};
