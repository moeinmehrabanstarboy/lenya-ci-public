<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $invalidReceiptItems = DB::table('operations_purchase_receipt_items as receipt_items')
            ->leftJoin('operations_purchase_receipts as receipts', function ($join): void {
                $join->on('receipts.id', '=', 'receipt_items.receipt_id')
                    ->on('receipts.tenant_id', '=', 'receipt_items.tenant_id')
                    ->on('receipts.workspace_id', '=', 'receipt_items.workspace_id');
            })
            ->leftJoin('operations_purchase_order_items as order_items', function ($join): void {
                $join->on('order_items.id', '=', 'receipt_items.purchase_order_item_id')
                    ->on('order_items.tenant_id', '=', 'receipt_items.tenant_id')
                    ->on('order_items.workspace_id', '=', 'receipt_items.workspace_id')
                    ->on('order_items.purchase_order_id', '=', 'receipts.purchase_order_id');
            })
            ->where(function ($query): void {
                $query->whereNull('receipts.id')
                    ->orWhereNull('order_items.id');
            })
            ->exists();

        if ($invalidReceiptItems) {
            throw new RuntimeException(
                'Purchase receipt items with mismatched receipt orders must be reconciled before enforcing parent-order integrity.',
            );
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER operations_purchase_receipt_items_parent_before_insert
BEFORE INSERT ON operations_purchase_receipt_items
FOR EACH ROW
FOLLOWS operations_purchase_receipt_items_snapshot_before_insert
BEGIN
    DECLARE valid_order_item_id BIGINT DEFAULT NULL;

    SELECT order_items.id
    INTO valid_order_item_id
    FROM operations_purchase_receipts AS receipts
    INNER JOIN operations_purchase_order_items AS order_items
        ON order_items.tenant_id = receipts.tenant_id
       AND order_items.workspace_id = receipts.workspace_id
       AND order_items.purchase_order_id = receipts.purchase_order_id
    WHERE receipts.id = NEW.receipt_id
      AND receipts.tenant_id = NEW.tenant_id
      AND receipts.workspace_id = NEW.workspace_id
      AND order_items.id = NEW.purchase_order_item_id
    LIMIT 1;

    IF valid_order_item_id IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Purchase receipt item must belong to its receipt purchase order';
    END IF;
END
SQL);

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER operations_purchase_receipt_items_parent_before_insert
BEFORE INSERT ON operations_purchase_receipt_items
FOR EACH ROW
WHEN NOT EXISTS (
    SELECT 1
    FROM operations_purchase_receipts AS receipts
    INNER JOIN operations_purchase_order_items AS order_items
        ON order_items.tenant_id = receipts.tenant_id
       AND order_items.workspace_id = receipts.workspace_id
       AND order_items.purchase_order_id = receipts.purchase_order_id
    WHERE receipts.id = NEW.receipt_id
      AND receipts.tenant_id = NEW.tenant_id
      AND receipts.workspace_id = NEW.workspace_id
      AND order_items.id = NEW.purchase_order_item_id
)
BEGIN
    SELECT RAISE(ABORT, 'Purchase receipt item must belong to its receipt purchase order');
END
SQL);

            return;
        }

        throw new RuntimeException(
            'Purchase receipt parent-order integrity requires MySQL or SQLite trigger support.',
        );
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql' || $driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS operations_purchase_receipt_items_parent_before_insert');

            return;
        }

        throw new RuntimeException(
            'Purchase receipt parent-order integrity requires MySQL or SQLite trigger support.',
        );
    }
};
