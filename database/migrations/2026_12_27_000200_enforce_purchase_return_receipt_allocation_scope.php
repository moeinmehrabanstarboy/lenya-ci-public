<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    private const INSERT_TRIGGER = 'ops_purchase_return_receipt_scope_insert';

    private const UPDATE_TRIGGER = 'ops_purchase_return_items_no_update';

    private const DELETE_TRIGGER = 'ops_purchase_return_items_no_delete';

    public function up(): void
    {
        $invalidAllocations = DB::table('operations_purchase_return_items as return_items')
            ->join('operations_purchase_returns as purchase_returns', function ($join): void {
                $join->on('purchase_returns.id', '=', 'return_items.purchase_return_id')
                    ->on('purchase_returns.tenant_id', '=', 'return_items.tenant_id')
                    ->on('purchase_returns.workspace_id', '=', 'return_items.workspace_id');
            })
            ->leftJoin('operations_purchase_receipt_items as receipt_items', function ($join): void {
                $join->on('receipt_items.id', '=', 'return_items.purchase_receipt_item_id')
                    ->on('receipt_items.tenant_id', '=', 'return_items.tenant_id')
                    ->on('receipt_items.workspace_id', '=', 'return_items.workspace_id');
            })
            ->leftJoin('operations_purchase_receipts as receipts', function ($join): void {
                $join->on('receipts.id', '=', 'receipt_items.receipt_id')
                    ->on('receipts.tenant_id', '=', 'receipt_items.tenant_id')
                    ->on('receipts.workspace_id', '=', 'receipt_items.workspace_id');
            })
            ->leftJoin('operations_purchase_order_items as order_items', function ($join): void {
                $join->on('order_items.id', '=', 'return_items.purchase_order_item_id')
                    ->on('order_items.tenant_id', '=', 'return_items.tenant_id')
                    ->on('order_items.workspace_id', '=', 'return_items.workspace_id');
            })
            ->whereNotNull('return_items.purchase_receipt_item_id')
            ->where(function ($query): void {
                $query->whereNull('receipt_items.id')
                    ->orWhereNull('receipts.id')
                    ->orWhereNull('order_items.id')
                    ->orWhereColumn('receipt_items.purchase_order_item_id', '<>', 'return_items.purchase_order_item_id')
                    ->orWhereColumn('receipts.purchase_order_id', '<>', 'purchase_returns.purchase_order_id')
                    ->orWhereColumn('order_items.purchase_order_id', '<>', 'purchase_returns.purchase_order_id');
            })
            ->exists();

        if ($invalidAllocations) {
            throw new RuntimeException(
                'Purchase return receipt allocations must reference a receipt item and order item from the same purchase order before database guards can be installed.',
            );
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_return_receipt_scope_insert
BEFORE INSERT ON operations_purchase_return_items
FOR EACH ROW
WHEN NEW.purchase_receipt_item_id IS NOT NULL
AND NOT EXISTS (
    SELECT 1
    FROM operations_purchase_returns AS purchase_returns
    INNER JOIN operations_purchase_receipt_items AS receipt_items
        ON receipt_items.id = NEW.purchase_receipt_item_id
        AND receipt_items.tenant_id = NEW.tenant_id
        AND receipt_items.workspace_id = NEW.workspace_id
        AND receipt_items.purchase_order_item_id = NEW.purchase_order_item_id
    INNER JOIN operations_purchase_receipts AS receipts
        ON receipts.id = receipt_items.receipt_id
        AND receipts.tenant_id = receipt_items.tenant_id
        AND receipts.workspace_id = receipt_items.workspace_id
    INNER JOIN operations_purchase_order_items AS order_items
        ON order_items.id = NEW.purchase_order_item_id
        AND order_items.tenant_id = NEW.tenant_id
        AND order_items.workspace_id = NEW.workspace_id
        AND order_items.purchase_order_id = purchase_returns.purchase_order_id
    WHERE purchase_returns.id = NEW.purchase_return_id
        AND purchase_returns.tenant_id = NEW.tenant_id
        AND purchase_returns.workspace_id = NEW.workspace_id
        AND receipts.purchase_order_id = purchase_returns.purchase_order_id
)
BEGIN
    SELECT RAISE(ABORT, 'purchase return receipt allocation must match its purchase order and item');
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_return_items_no_update
BEFORE UPDATE ON operations_purchase_return_items
FOR EACH ROW
BEGIN
    SELECT RAISE(ABORT, 'purchase return item evidence is immutable');
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_return_items_no_delete
BEFORE DELETE ON operations_purchase_return_items
FOR EACH ROW
BEGIN
    SELECT RAISE(ABORT, 'purchase return item evidence is immutable');
END
SQL);

            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_return_receipt_scope_insert
BEFORE INSERT ON operations_purchase_return_items
FOR EACH ROW
BEGIN
    IF NEW.purchase_receipt_item_id IS NOT NULL
        AND NOT EXISTS (
            SELECT 1
            FROM operations_purchase_returns AS purchase_returns
            INNER JOIN operations_purchase_receipt_items AS receipt_items
                ON receipt_items.id = NEW.purchase_receipt_item_id
                AND receipt_items.tenant_id = NEW.tenant_id
                AND receipt_items.workspace_id = NEW.workspace_id
                AND receipt_items.purchase_order_item_id = NEW.purchase_order_item_id
            INNER JOIN operations_purchase_receipts AS receipts
                ON receipts.id = receipt_items.receipt_id
                AND receipts.tenant_id = receipt_items.tenant_id
                AND receipts.workspace_id = receipt_items.workspace_id
            INNER JOIN operations_purchase_order_items AS order_items
                ON order_items.id = NEW.purchase_order_item_id
                AND order_items.tenant_id = NEW.tenant_id
                AND order_items.workspace_id = NEW.workspace_id
                AND order_items.purchase_order_id = purchase_returns.purchase_order_id
            WHERE purchase_returns.id = NEW.purchase_return_id
                AND purchase_returns.tenant_id = NEW.tenant_id
                AND purchase_returns.workspace_id = NEW.workspace_id
                AND receipts.purchase_order_id = purchase_returns.purchase_order_id
        ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'purchase return receipt allocation must match its purchase order and item';
    END IF;
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_return_items_no_update
BEFORE UPDATE ON operations_purchase_return_items
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'purchase return item evidence is immutable'
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_return_items_no_delete
BEFORE DELETE ON operations_purchase_return_items
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'purchase return item evidence is immutable'
SQL);

            return;
        }

        throw new RuntimeException('Purchase return receipt allocation guards require MySQL or SQLite trigger support.');
    }

    public function down(): void
    {
        if (Schema::hasTable('operations_purchase_return_items')
            && DB::table('operations_purchase_return_items')->exists()) {
            throw new RuntimeException(
                'Purchase return item rows are immutable stock and accounting evidence; retain or export them before removing their database guards.',
            );
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql' || $driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::INSERT_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);

            return;
        }

        throw new RuntimeException('Purchase return receipt allocation guards require MySQL or SQLite trigger support.');
    }
};
