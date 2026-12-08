<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            return;
        }

        if ($driver !== 'sqlite') {
            throw new RuntimeException(
                'Purchase receipt snapshot immutability requires MySQL or SQLite trigger support.',
            );
        }

        DB::unprepared(
            'DROP TRIGGER IF EXISTS operations_purchase_receipt_items_immutable_before_update',
        );

        DB::unprepared(<<<'SQL'
CREATE TRIGGER operations_purchase_receipt_items_immutable_before_update
BEFORE UPDATE ON operations_purchase_receipt_items
FOR EACH ROW
WHEN NOT (
    NEW.id = OLD.id
    AND NEW.tenant_id = OLD.tenant_id
    AND NEW.workspace_id = OLD.workspace_id
    AND NEW.receipt_id = OLD.receipt_id
    AND NEW.purchase_order_item_id = OLD.purchase_order_item_id
    AND NEW.quantity = OLD.quantity
    AND NEW.created_at = OLD.created_at
    AND NEW.updated_at = OLD.updated_at
    AND NEW.unit_cost_snapshot = (
        SELECT order_items.unit_price
        FROM operations_purchase_receipts AS receipts
        INNER JOIN operations_purchase_order_items AS order_items
            ON order_items.tenant_id = receipts.tenant_id
           AND order_items.workspace_id = receipts.workspace_id
           AND order_items.purchase_order_id = receipts.purchase_order_id
        WHERE receipts.id = OLD.receipt_id
          AND receipts.tenant_id = OLD.tenant_id
          AND receipts.workspace_id = OLD.workspace_id
          AND order_items.id = OLD.purchase_order_item_id
    )
    AND NEW.currency = (
        SELECT orders.currency
        FROM operations_purchase_receipts AS receipts
        INNER JOIN operations_purchase_order_items AS order_items
            ON order_items.tenant_id = receipts.tenant_id
           AND order_items.workspace_id = receipts.workspace_id
           AND order_items.purchase_order_id = receipts.purchase_order_id
        INNER JOIN operations_purchase_orders AS orders
            ON orders.id = receipts.purchase_order_id
           AND orders.tenant_id = receipts.tenant_id
           AND orders.workspace_id = receipts.workspace_id
        WHERE receipts.id = OLD.receipt_id
          AND receipts.tenant_id = OLD.tenant_id
          AND receipts.workspace_id = OLD.workspace_id
          AND order_items.id = OLD.purchase_order_item_id
    )
    AND (
        (
            OLD.unit_cost_snapshot IS NULL
            AND OLD.currency IS NULL
        )
        OR (
            OLD.unit_cost_snapshot = NEW.unit_cost_snapshot
            AND OLD.currency = NEW.currency
        )
    )
)
BEGIN
    SELECT RAISE(ABORT, 'Historical purchase receipt items are immutable.');
END
SQL);
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            return;
        }

        if ($driver !== 'sqlite') {
            throw new RuntimeException(
                'Purchase receipt snapshot immutability requires MySQL or SQLite trigger support.',
            );
        }

        DB::unprepared(
            'DROP TRIGGER IF EXISTS operations_purchase_receipt_items_immutable_before_update',
        );

        DB::unprepared(<<<'SQL'
CREATE TRIGGER operations_purchase_receipt_items_immutable_before_update
BEFORE UPDATE ON operations_purchase_receipt_items
FOR EACH ROW
WHEN NOT (
    OLD.unit_cost_snapshot IS NULL
    AND OLD.currency IS NULL
    AND NEW.id = OLD.id
    AND NEW.tenant_id = OLD.tenant_id
    AND NEW.workspace_id = OLD.workspace_id
    AND NEW.receipt_id = OLD.receipt_id
    AND NEW.purchase_order_item_id = OLD.purchase_order_item_id
    AND NEW.quantity = OLD.quantity
    AND NEW.created_at = OLD.created_at
    AND NEW.updated_at = OLD.updated_at
    AND NEW.unit_cost_snapshot = (
        SELECT order_items.unit_price
        FROM operations_purchase_receipts AS receipts
        INNER JOIN operations_purchase_order_items AS order_items
            ON order_items.tenant_id = receipts.tenant_id
           AND order_items.workspace_id = receipts.workspace_id
           AND order_items.purchase_order_id = receipts.purchase_order_id
        WHERE receipts.id = OLD.receipt_id
          AND receipts.tenant_id = OLD.tenant_id
          AND receipts.workspace_id = OLD.workspace_id
          AND order_items.id = OLD.purchase_order_item_id
    )
    AND NEW.currency = (
        SELECT orders.currency
        FROM operations_purchase_receipts AS receipts
        INNER JOIN operations_purchase_order_items AS order_items
            ON order_items.tenant_id = receipts.tenant_id
           AND order_items.workspace_id = receipts.workspace_id
           AND order_items.purchase_order_id = receipts.purchase_order_id
        INNER JOIN operations_purchase_orders AS orders
            ON orders.id = receipts.purchase_order_id
           AND orders.tenant_id = receipts.tenant_id
           AND orders.workspace_id = receipts.workspace_id
        WHERE receipts.id = OLD.receipt_id
          AND receipts.tenant_id = OLD.tenant_id
          AND receipts.workspace_id = OLD.workspace_id
          AND order_items.id = OLD.purchase_order_item_id
    )
)
BEGIN
    SELECT RAISE(ABORT, 'Historical purchase receipt items are immutable.');
END
SQL);
    }
};
