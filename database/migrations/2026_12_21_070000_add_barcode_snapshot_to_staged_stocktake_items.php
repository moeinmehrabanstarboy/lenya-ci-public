<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_stocktake_session_items', function (Blueprint $table): void {
            $table->string('barcode_snapshot', 100)->nullable();
            $table->index(
                ['tenant_id', 'workspace_id', 'session_id', 'barcode_snapshot'],
                'ops_staged_items_barcode_scan_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('operations_stocktake_session_items', function (Blueprint $table): void {
            $table->dropIndex('ops_staged_items_barcode_scan_index');
            $table->dropColumn('barcode_snapshot');
        });
    }
};
