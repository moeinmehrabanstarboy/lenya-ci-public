<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_purchase_receipt_items', function (Blueprint $table): void {
            $table->decimal('unit_cost_snapshot', 20, 4)->nullable()->after('quantity');
            $table->char('currency', 3)->nullable()->after('unit_cost_snapshot');
        });

        DB::table('operations_purchase_receipt_items')
            ->orderBy('id')
            ->chunkById(250, function ($receiptItems): void {
                foreach ($receiptItems as $receiptItem) {
                    $orderItem = DB::table('operations_purchase_order_items')
                        ->where('tenant_id', $receiptItem->tenant_id)
                        ->where('workspace_id', $receiptItem->workspace_id)
                        ->where('id', $receiptItem->purchase_order_item_id)
                        ->first(['purchase_order_id', 'unit_price']);

                    if (! $orderItem) {
                        continue;
                    }

                    $currency = DB::table('operations_purchase_orders')
                        ->where('tenant_id', $receiptItem->tenant_id)
                        ->where('workspace_id', $receiptItem->workspace_id)
                        ->where('id', $orderItem->purchase_order_id)
                        ->value('currency');

                    if (! is_string($currency) || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                        continue;
                    }

                    DB::table('operations_purchase_receipt_items')
                        ->where('id', $receiptItem->id)
                        ->update([
                            'unit_cost_snapshot' => $orderItem->unit_price,
                            'currency' => $currency,
                        ]);
                }
            });


        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER operations_purchase_receipt_items_snapshot_before_insert
BEFORE INSERT ON operations_purchase_receipt_items
FOR EACH ROW
BEGIN
    SET NEW.unit_cost_snapshot = (
        SELECT purchase_order_items.unit_price
        FROM operations_purchase_order_items AS purchase_order_items
        WHERE purchase_order_items.id = NEW.purchase_order_item_id
          AND purchase_order_items.tenant_id = NEW.tenant_id
          AND purchase_order_items.workspace_id = NEW.workspace_id
    );
    SET NEW.currency = (
        SELECT purchase_orders.currency
        FROM operations_purchase_order_items AS purchase_order_items
        INNER JOIN operations_purchase_orders AS purchase_orders
            ON purchase_orders.id = purchase_order_items.purchase_order_id
           AND purchase_orders.tenant_id = NEW.tenant_id
           AND purchase_orders.workspace_id = NEW.workspace_id
        WHERE purchase_order_items.id = NEW.purchase_order_item_id
          AND purchase_order_items.tenant_id = NEW.tenant_id
          AND purchase_order_items.workspace_id = NEW.workspace_id
    );
END
SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER operations_purchase_receipt_items_snapshot_after_insert
AFTER INSERT ON operations_purchase_receipt_items
FOR EACH ROW
BEGIN
    UPDATE operations_purchase_receipt_items
    SET unit_cost_snapshot = (
            SELECT purchase_order_items.unit_price
            FROM operations_purchase_order_items AS purchase_order_items
            WHERE purchase_order_items.id = NEW.purchase_order_item_id
              AND purchase_order_items.tenant_id = NEW.tenant_id
              AND purchase_order_items.workspace_id = NEW.workspace_id
        ),
        currency = (
            SELECT purchase_orders.currency
            FROM operations_purchase_order_items AS purchase_order_items
            INNER JOIN operations_purchase_orders AS purchase_orders
                ON purchase_orders.id = purchase_order_items.purchase_order_id
               AND purchase_orders.tenant_id = NEW.tenant_id
               AND purchase_orders.workspace_id = NEW.workspace_id
            WHERE purchase_order_items.id = NEW.purchase_order_item_id
              AND purchase_order_items.tenant_id = NEW.tenant_id
              AND purchase_order_items.workspace_id = NEW.workspace_id
        )
    WHERE id = NEW.id;
END
SQL);
        } else {
            throw new RuntimeException('Purchase receipt cost snapshots require MySQL or SQLite trigger support.');
        }
    }

    public function down(): void
    {

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS operations_purchase_receipt_items_snapshot_before_insert');
        } elseif ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS operations_purchase_receipt_items_snapshot_after_insert');
        }

        if (DB::table('operations_purchase_receipt_items')
            ->whereNotNull('unit_cost_snapshot')
            ->orWhereNotNull('currency')
            ->exists()) {
            throw new RuntimeException(
                'Purchase receipt cost snapshots exist; export and reconcile them before rollback.',
            );
        }

        Schema::table('operations_purchase_receipt_items', function (Blueprint $table): void {
            $table->dropColumn(['unit_cost_snapshot', 'currency']);
        });
    }
};
