<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    private const SCOPE_COLUMNS = ['tenant_id', 'workspace_id', 'branch_id', 'id'];

    private const WAITLIST_TABLES = [
        'gaming_waitlist_entries' => 'gaming_waitlist_entries_scope_id_unique',
        'restaurant_waitlist_entries' => 'restaurant_waitlist_entries_scope_id_unique',
    ];

    public function up(): void
    {
        foreach (self::WAITLIST_TABLES as $tableName => $indexName) {
            if (! Schema::hasTable($tableName) || Schema::hasIndex($tableName, $indexName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                $table->unique(self::SCOPE_COLUMNS, $indexName);
            });
        }
    }

    public function down(): void
    {
        foreach (self::WAITLIST_TABLES as $tableName => $indexName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasIndex($tableName, $indexName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                $table->dropUnique($indexName);
            });
        }
    }
};
