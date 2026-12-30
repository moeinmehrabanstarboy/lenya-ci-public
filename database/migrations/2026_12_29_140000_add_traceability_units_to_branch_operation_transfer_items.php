<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('branch_operation_transfer_items', 'traceability_units')) {
            Schema::table('branch_operation_transfer_items', function (Blueprint $table): void {
                $table->json('traceability_units')->nullable()->after('quantity');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('branch_operation_transfer_items', 'traceability_units')) {
            return;
        }

        if (DB::table('branch_operation_transfer_items')->whereNotNull('traceability_units')->exists()) {
            throw new \RuntimeException(
                'Branch-transfer traceability selections exist; export and reconcile them before rollback.',
            );
        }

        Schema::table('branch_operation_transfer_items', function (Blueprint $table): void {
            $table->dropColumn('traceability_units');
        });
    }
};
