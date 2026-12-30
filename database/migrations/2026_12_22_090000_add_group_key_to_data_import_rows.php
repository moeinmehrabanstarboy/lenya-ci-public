<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_import_rows', function (Blueprint $table): void {
            $table->char('group_key', 64)->nullable()->after('row_number');
            $table->index(
                ['tenant_id', 'workspace_id', 'import_id', 'group_key', 'status'],
                'data_import_rows_group_status_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('data_import_rows', function (Blueprint $table): void {
            $table->dropIndex('data_import_rows_group_status_index');
            $table->dropColumn('group_key');
        });
    }
};
