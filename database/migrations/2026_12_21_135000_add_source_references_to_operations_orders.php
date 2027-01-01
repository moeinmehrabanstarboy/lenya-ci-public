<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['operations_sales_orders', 'operations_purchase_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->string('source_reference', 100)->nullable();
                $table->unique(
                    ['tenant_id', 'workspace_id', 'source_reference'],
                    $tableName.'_source_reference_unique',
                );
            });
        }
    }

    public function down(): void
    {
        foreach (['operations_sales_orders', 'operations_purchase_orders'] as $tableName) {
            if (DB::table($tableName)->whereNotNull('source_reference')->exists()) {
                throw new RuntimeException(
                    'Imported order source references are retained operational audit data and must be migrated before rollback.',
                );
            }
        }

        foreach (['operations_sales_orders', 'operations_purchase_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dropUnique($tableName.'_source_reference_unique');
                $table->dropColumn('source_reference');
            });
        }
    }
};
