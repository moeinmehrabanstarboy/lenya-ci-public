<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INSERT_TRIGGER = 'ops_purchase_return_receipt_scope_insert';

    private const RETURN_INSERT_TRIGGER = 'ops_purchase_returns_ledger_initial_null';

    private const UPDATE_TRIGGER = 'ops_purchase_return_items_no_update';

    private const DELETE_TRIGGER = 'ops_purchase_return_items_no_delete';

    private const RETURN_UPDATE_TRIGGER = 'ops_purchase_returns_link_once';

    private const RETURN_DELETE_TRIGGER = 'ops_purchase_returns_no_delete';

    public function up(): void
    {
        $invalidRows = DB::table('operations_purchase_return_items as return_items')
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
            ->where(function ($query): void {
                $query->whereNull('order_items.id')
                    ->orWhereColumn('order_items.purchase_order_id', '<>', 'purchase_returns.purchase_order_id')
                    ->orWhere(function ($query): void {
                        $query->whereNotNull('return_items.purchase_receipt_item_id')
                            ->where(function ($query): void {
                                $query->whereNull('receipt_items.id')
                                    ->orWhereNull('receipts.id')
                                    ->orWhereColumn('receipt_items.purchase_order_item_id', '<>', 'return_items.purchase_order_item_id')
                                    ->orWhereColumn('receipts.purchase_order_id', '<>', 'purchase_returns.purchase_order_id');
                            });
                    });
            })
            ->exists();

        if ($invalidRows) {
            throw new RuntimeException(
                'Existing purchase return rows must keep their order and receipt evidence within the same purchase order before database guards can be installed.',
            );
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_return_receipt_scope_insert
BEFORE INSERT ON operations_purchase_return_items
FOR EACH ROW
WHEN NOT EXISTS (
    SELECT 1
    FROM operations_purchase_returns AS purchase_returns
    INNER JOIN operations_purchase_order_items AS order_items
        ON order_items.id = NEW.purchase_order_item_id
        AND order_items.tenant_id = NEW.tenant_id
        AND order_items.workspace_id = NEW.workspace_id
        AND order_items.purchase_order_id = purchase_returns.purchase_order_id
    WHERE purchase_returns.id = NEW.purchase_return_id
        AND purchase_returns.tenant_id = NEW.tenant_id
        AND purchase_returns.workspace_id = NEW.workspace_id
        AND (
            NEW.purchase_receipt_item_id IS NULL
            OR EXISTS (
                SELECT 1
                FROM operations_purchase_receipt_items AS receipt_items
                INNER JOIN operations_purchase_receipts AS receipts
                    ON receipts.id = receipt_items.receipt_id
                    AND receipts.tenant_id = receipt_items.tenant_id
                    AND receipts.workspace_id = receipt_items.workspace_id
                    AND receipts.purchase_order_id = purchase_returns.purchase_order_id
                WHERE receipt_items.id = NEW.purchase_receipt_item_id
                    AND receipt_items.tenant_id = NEW.tenant_id
                    AND receipt_items.workspace_id = NEW.workspace_id
                    AND receipt_items.purchase_order_item_id = NEW.purchase_order_item_id
            )
        )
)
BEGIN
    SELECT RAISE(ABORT, 'purchase return line must match its purchase order, order item, and optional receipt item');
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_returns_ledger_initial_null
BEFORE INSERT ON operations_purchase_returns
FOR EACH ROW
WHEN NEW.ledger_entry_id IS NOT NULL
BEGIN
    SELECT RAISE(ABORT, 'purchase return must be created without a financial journal link');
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

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_returns_link_once
BEFORE UPDATE ON operations_purchase_returns
FOR EACH ROW
WHEN OLD.ledger_entry_id IS NOT NULL
    OR NEW.ledger_entry_id IS NULL
    OR NEW.id IS NOT OLD.id
    OR NEW.tenant_id IS NOT OLD.tenant_id
    OR NEW.workspace_id IS NOT OLD.workspace_id
    OR NEW.purchase_order_id IS NOT OLD.purchase_order_id
    OR NEW.idempotency_key IS NOT OLD.idempotency_key
    OR NEW.request_payload_hash IS NOT OLD.request_payload_hash
    OR NEW.reason IS NOT OLD.reason
    OR NEW.created_by IS NOT OLD.created_by
    OR NEW.created_at IS NOT OLD.created_at
    OR (
        NOT EXISTS (
            SELECT 1
            FROM financial_purchase_return_refunds AS refunds
            WHERE refunds.tenant_id = NEW.tenant_id
                AND refunds.workspace_id = NEW.workspace_id
                AND refunds.purchase_return_id = NEW.id
                AND refunds.journal_entry_id = NEW.ledger_entry_id
        )
        AND NOT EXISTS (
            SELECT 1
            FROM financial_payable_credit_notes AS credit_notes
            WHERE credit_notes.tenant_id = NEW.tenant_id
                AND credit_notes.workspace_id = NEW.workspace_id
                AND credit_notes.purchase_return_id = NEW.id
                AND credit_notes.journal_entry_id = NEW.ledger_entry_id
        )
    )
BEGIN
    SELECT RAISE(ABORT, 'purchase return headers are immutable except for one verified financial journal link');
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_returns_no_delete
BEFORE DELETE ON operations_purchase_returns
FOR EACH ROW
BEGIN
    SELECT RAISE(ABORT, 'purchase return history is immutable');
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
    IF NOT EXISTS (
        SELECT 1
        FROM operations_purchase_returns AS purchase_returns
        INNER JOIN operations_purchase_order_items AS order_items
            ON order_items.id = NEW.purchase_order_item_id
            AND order_items.tenant_id = NEW.tenant_id
            AND order_items.workspace_id = NEW.workspace_id
            AND order_items.purchase_order_id = purchase_returns.purchase_order_id
        WHERE purchase_returns.id = NEW.purchase_return_id
            AND purchase_returns.tenant_id = NEW.tenant_id
            AND purchase_returns.workspace_id = NEW.workspace_id
            AND (
                NEW.purchase_receipt_item_id IS NULL
                OR EXISTS (
                    SELECT 1
                    FROM operations_purchase_receipt_items AS receipt_items
                    INNER JOIN operations_purchase_receipts AS receipts
                        ON receipts.id = receipt_items.receipt_id
                        AND receipts.tenant_id = receipt_items.tenant_id
                        AND receipts.workspace_id = receipt_items.workspace_id
                        AND receipts.purchase_order_id = purchase_returns.purchase_order_id
                    WHERE receipt_items.id = NEW.purchase_receipt_item_id
                        AND receipt_items.tenant_id = NEW.tenant_id
                        AND receipt_items.workspace_id = NEW.workspace_id
                        AND receipt_items.purchase_order_item_id = NEW.purchase_order_item_id
                )
            )
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'purchase return line must match its purchase order, order item, and optional receipt item';
    END IF;
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_returns_ledger_initial_null
BEFORE INSERT ON operations_purchase_returns
FOR EACH ROW
BEGIN
    IF NEW.ledger_entry_id IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'purchase return must be created without a financial journal link';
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

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_returns_link_once
BEFORE UPDATE ON operations_purchase_returns
FOR EACH ROW
BEGIN
    IF OLD.ledger_entry_id IS NOT NULL
        OR NEW.ledger_entry_id IS NULL
        OR NOT (NEW.id <=> OLD.id)
        OR NOT (NEW.tenant_id <=> OLD.tenant_id)
        OR NOT (NEW.workspace_id <=> OLD.workspace_id)
        OR NOT (NEW.purchase_order_id <=> OLD.purchase_order_id)
        OR NOT (NEW.idempotency_key <=> OLD.idempotency_key)
        OR NOT (NEW.request_payload_hash <=> OLD.request_payload_hash)
        OR NOT (NEW.reason <=> OLD.reason)
        OR NOT (NEW.created_by <=> OLD.created_by)
        OR NOT (NEW.created_at <=> OLD.created_at)
        OR (
            NOT EXISTS (
                SELECT 1
                FROM financial_purchase_return_refunds AS refunds
                WHERE refunds.tenant_id = NEW.tenant_id
                    AND refunds.workspace_id = NEW.workspace_id
                    AND refunds.purchase_return_id = NEW.id
                    AND refunds.journal_entry_id = NEW.ledger_entry_id
            )
            AND NOT EXISTS (
                SELECT 1
                FROM financial_payable_credit_notes AS credit_notes
                WHERE credit_notes.tenant_id = NEW.tenant_id
                    AND credit_notes.workspace_id = NEW.workspace_id
                    AND credit_notes.purchase_return_id = NEW.id
                    AND credit_notes.journal_entry_id = NEW.ledger_entry_id
            )
        )
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'purchase return headers are immutable except for one verified financial journal link';
    END IF;
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_purchase_returns_no_delete
BEFORE DELETE ON operations_purchase_returns
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'purchase return history is immutable'
SQL);

            return;
        }

        throw new RuntimeException('Purchase return receipt allocation guards require MySQL or SQLite trigger support.');
    }

    public function down(): void
    {
        $hasReturnItems = Schema::hasTable('operations_purchase_return_items')
            && DB::table('operations_purchase_return_items')->exists();
        $hasReturns = Schema::hasTable('operations_purchase_returns')
            && DB::table('operations_purchase_returns')->exists();

        if ($hasReturnItems || $hasReturns) {
            throw new RuntimeException(
                'Purchase return headers and lines are immutable stock and accounting evidence; retain or export them before removing their database guards.',
            );
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql' || $driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::INSERT_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::RETURN_INSERT_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::RETURN_UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::RETURN_DELETE_TRIGGER);

            return;
        }

        throw new RuntimeException('Purchase return receipt allocation guards require MySQL or SQLite trigger support.');
    }
};
