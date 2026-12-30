<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('cost_center_id')->nullable()->after('budget_id');
            $table->foreign(
                ['tenant_id', 'workspace_id', 'cost_center_id'],
                'procurement_requests_cost_center_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('cost_centers')
                ->restrictOnDelete();
            $table->index(
                ['tenant_id', 'workspace_id', 'cost_center_id'],
                'procurement_requests_cost_center_index',
            );
        });

        $receiptSnapshotTriggers = $this->pauseSqliteReceiptOrderTriggers();

        try {
            Schema::table('operations_purchase_orders', function (Blueprint $table): void {
                $table->unsignedBigInteger('cost_center_id')->nullable()->after('warehouse_id');
                $table->foreign(
                    ['tenant_id', 'workspace_id', 'cost_center_id'],
                    'operations_purchase_orders_cost_center_fk',
                )
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('cost_centers')
                    ->restrictOnDelete();
                $table->index(
                    ['tenant_id', 'workspace_id', 'cost_center_id'],
                    'operations_purchase_orders_cost_center_index',
                );
            });
        } finally {
            $this->restoreSqliteReceiptOrderTriggers($receiptSnapshotTriggers);
        }
    }


    /**
     * SQLite rebuilds this table by renaming it temporarily. Receipt-item triggers
     * that query the purchase-order table must be paused during that rename.
     *
     * @return array<string, string>
     */
    private function pauseSqliteReceiptOrderTriggers(): array
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return [];
        }

        $paused = [];

        foreach ([
            'operations_purchase_receipt_items_snapshot_after_insert',
            'operations_purchase_receipt_items_immutable_before_update',
        ] as $triggerName) {
            $sql = DB::table('sqlite_master')
                ->where('type', 'trigger')
                ->where('name', $triggerName)
                ->value('sql');

            if (! is_string($sql) || trim($sql) === '') {
                continue;
            }

            DB::unprepared('DROP TRIGGER IF EXISTS '.$triggerName);
            $paused[$triggerName] = $sql;
        }

        return $paused;
    }

    /**
     * Restore the exact trigger definitions captured before the table rebuild.
     *
     * @param  array<string, string>  $paused
     */
    private function restoreSqliteReceiptOrderTriggers(array $paused): void
    {
        foreach ($paused as $sql) {
            DB::unprepared($sql);
        }
    }

    public function down(): void
    {
        $receiptSnapshotTriggers = $this->pauseSqliteReceiptOrderTriggers();

        try {
            Schema::table('operations_purchase_orders', function (Blueprint $table): void {
                $table->dropForeign('operations_purchase_orders_cost_center_fk');
                $table->dropIndex('operations_purchase_orders_cost_center_index');
                $table->dropColumn('cost_center_id');
            });
        } finally {
            $this->restoreSqliteReceiptOrderTriggers($receiptSnapshotTriggers);
        }

        Schema::table('procurement_requests', function (Blueprint $table): void {
            $table->dropForeign('procurement_requests_cost_center_fk');
            $table->dropIndex('procurement_requests_cost_center_index');
            $table->dropColumn('cost_center_id');
        });
    }
};
