<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    private const SCOPE_KEYS = [
        'gaming_waitlist_entries' => [
            'columns' => ['tenant_id', 'workspace_id', 'branch_id', 'id'],
            'index' => 'gaming_waitlist_entries_scope_id_unique',
        ],
        'restaurant_waitlist_entries' => [
            'columns' => ['tenant_id', 'workspace_id', 'branch_id', 'id'],
            'index' => 'restaurant_waitlist_entries_scope_id_unique',
        ],
        'restaurant_orders' => [
            'columns' => ['tenant_id', 'workspace_id', 'branch_id', 'id'],
            'index' => 'restaurant_orders_scope_branch_id_unique',
        ],
        'hospitality_stays' => [
            'columns' => ['tenant_id', 'workspace_id', 'branch_id', 'id'],
            'index' => 'hosp_stays_scope_id_unique',
        ],
        'operations_stock_reservations' => [
            'columns' => ['tenant_id', 'workspace_id', 'id'],
            'index' => 'ops_stock_reservations_scope_id_unique',
        ],
    ];

    public function up(): void
    {
        foreach (self::SCOPE_KEYS as $tableName => $definition) {
            if (! Schema::hasTable($tableName) || Schema::hasIndex($tableName, $definition['index'])) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($definition): void {
                $table->unique($definition['columns'], $definition['index']);
            });
        }
    }

    public function down(): void
    {
        foreach (self::SCOPE_KEYS as $tableName => $definition) {
            if (! Schema::hasTable($tableName) || ! Schema::hasIndex($tableName, $definition['index'])) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($definition): void {
                $table->dropUnique($definition['index']);
            });
        }
    }
};
