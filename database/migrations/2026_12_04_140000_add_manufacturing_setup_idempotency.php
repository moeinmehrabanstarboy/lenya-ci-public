<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'manufacturing_work_centers' => 'mfg_work_centers_idem_unique',
            'manufacturing_work_stations' => 'mfg_work_stations_idem_unique',
            'manufacturing_bom_item_alternatives' => 'mfg_bom_alternatives_idem_unique',
        ] as $tableName => $indexName) {
            Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                $table->string('idempotency_key', 100)->nullable();
                $table->char('payload_hash', 64)->nullable();
                $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], $indexName);
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'manufacturing_work_centers' => 'mfg_work_centers_idem_unique',
            'manufacturing_work_stations' => 'mfg_work_stations_idem_unique',
            'manufacturing_bom_item_alternatives' => 'mfg_bom_alternatives_idem_unique',
        ] as $tableName => $indexName) {
            Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                $table->dropUnique($indexName);
                $table->dropColumn(['idempotency_key', 'payload_hash']);
            });
        }
    }
};
