<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ITEM_INSERT_TRIGGER = 'ops_sales_return_item_scope_insert';

    private const ITEM_UPDATE_TRIGGER = 'ops_sales_return_items_no_update';

    private const ITEM_DELETE_TRIGGER = 'ops_sales_return_items_no_delete';

    private const RETURN_INSERT_TRIGGER = 'ops_sales_returns_ledger_initial_null';

    private const RETURN_UPDATE_TRIGGER = 'ops_sales_returns_link_once';

    private const RETURN_DELETE_TRIGGER = 'ops_sales_returns_no_delete';

    public function up(): void
    {
        $invalidItems = DB::table('operations_sales_return_items as return_items')
            ->join('operations_sales_returns as sales_returns', function ($join): void {
                $join->on('sales_returns.id', '=', 'return_items.sale_return_id')
                    ->on('sales_returns.tenant_id', '=', 'return_items.tenant_id')
                    ->on('sales_returns.workspace_id', '=', 'return_items.workspace_id');
            })
            ->leftJoin('operations_sales_order_items as order_items', function ($join): void {
                $join->on('order_items.id', '=', 'return_items.sale_order_item_id')
                    ->on('order_items.tenant_id', '=', 'return_items.tenant_id')
                    ->on('order_items.workspace_id', '=', 'return_items.workspace_id');
            })
            ->where(function ($query): void {
                $query->whereNull('order_items.id')
                    ->orWhereColumn('order_items.sale_order_id', '<>', 'sales_returns.sale_order_id');
            })
            ->exists();

        if ($invalidItems) {
            throw new RuntimeException(
                'Existing sales-return lines must reference an item from the sale order recorded by their parent return before database guards can be installed.',
            );
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_return_item_scope_insert
BEFORE INSERT ON operations_sales_return_items
FOR EACH ROW
WHEN NOT EXISTS (
    SELECT 1
    FROM operations_sales_returns AS sales_returns
    INNER JOIN operations_sales_order_items AS order_items
        ON order_items.id = NEW.sale_order_item_id
        AND order_items.tenant_id = NEW.tenant_id
        AND order_items.workspace_id = NEW.workspace_id
        AND order_items.sale_order_id = sales_returns.sale_order_id
    WHERE sales_returns.id = NEW.sale_return_id
        AND sales_returns.tenant_id = NEW.tenant_id
        AND sales_returns.workspace_id = NEW.workspace_id
)
BEGIN
    SELECT RAISE(ABORT, 'sales return line must match its parent sale order and item');
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_returns_ledger_initial_null
BEFORE INSERT ON operations_sales_returns
FOR EACH ROW
WHEN NEW.ledger_entry_id IS NOT NULL
BEGIN
    SELECT RAISE(ABORT, 'sales return must be created without a financial journal link');
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_return_items_no_update
BEFORE UPDATE ON operations_sales_return_items
FOR EACH ROW
BEGIN
    SELECT RAISE(ABORT, 'sales return item evidence is immutable');
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_return_items_no_delete
BEFORE DELETE ON operations_sales_return_items
FOR EACH ROW
BEGIN
    SELECT RAISE(ABORT, 'sales return item evidence is immutable');
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_returns_link_once
BEFORE UPDATE ON operations_sales_returns
FOR EACH ROW
WHEN NEW.id IS NOT OLD.id
    OR NEW.tenant_id IS NOT OLD.tenant_id
    OR NEW.workspace_id IS NOT OLD.workspace_id
    OR NEW.sale_order_id IS NOT OLD.sale_order_id
    OR NEW.idempotency_key IS NOT OLD.idempotency_key
    OR NEW.request_payload_hash IS NOT OLD.request_payload_hash
    OR NEW.reason IS NOT OLD.reason
    OR NEW.created_by IS NOT OLD.created_by
    OR NEW.created_at IS NOT OLD.created_at
    OR (
        NEW.order_discount_amount IS NOT OLD.order_discount_amount
        AND (
            OLD.ledger_entry_id IS NOT NULL
            OR NEW.ledger_entry_id IS NOT NULL
            OR CAST(OLD.order_discount_amount AS NUMERIC) <> 0
            OR CAST(NEW.order_discount_amount AS NUMERIC) < 0
        )
    )
    OR (
        NEW.ledger_entry_id IS NOT OLD.ledger_entry_id
        AND (
            OLD.ledger_entry_id IS NOT NULL
            OR NEW.ledger_entry_id IS NULL
            OR NOT EXISTS (
                SELECT 1
                FROM financial_receivable_credit_notes AS credit_notes
                WHERE credit_notes.tenant_id = NEW.tenant_id
                    AND credit_notes.workspace_id = NEW.workspace_id
                    AND credit_notes.sale_return_id = NEW.id
                    AND credit_notes.journal_entry_id = NEW.ledger_entry_id
            )
        )
    )
BEGIN
    SELECT RAISE(ABORT, 'sales return headers are immutable except for first discount allocation and one verified financial journal link');
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_returns_no_delete
BEFORE DELETE ON operations_sales_returns
FOR EACH ROW
BEGIN
    SELECT RAISE(ABORT, 'sales return history is immutable');
END
SQL);

            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_return_item_scope_insert
BEFORE INSERT ON operations_sales_return_items
FOR EACH ROW
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM operations_sales_returns AS sales_returns
        INNER JOIN operations_sales_order_items AS order_items
            ON order_items.id = NEW.sale_order_item_id
            AND order_items.tenant_id = NEW.tenant_id
            AND order_items.workspace_id = NEW.workspace_id
            AND order_items.sale_order_id = sales_returns.sale_order_id
        WHERE sales_returns.id = NEW.sale_return_id
            AND sales_returns.tenant_id = NEW.tenant_id
            AND sales_returns.workspace_id = NEW.workspace_id
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sales return line must match its parent sale order and item';
    END IF;
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_returns_ledger_initial_null
BEFORE INSERT ON operations_sales_returns
FOR EACH ROW
BEGIN
    IF NEW.ledger_entry_id IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sales return must be created without a financial journal link';
    END IF;
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_return_items_no_update
BEFORE UPDATE ON operations_sales_return_items
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'sales return item evidence is immutable'
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_return_items_no_delete
BEFORE DELETE ON operations_sales_return_items
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'sales return item evidence is immutable'
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_returns_link_once
BEFORE UPDATE ON operations_sales_returns
FOR EACH ROW
BEGIN
    IF NOT (NEW.id <=> OLD.id)
        OR NOT (NEW.tenant_id <=> OLD.tenant_id)
        OR NOT (NEW.workspace_id <=> OLD.workspace_id)
        OR NOT (NEW.sale_order_id <=> OLD.sale_order_id)
        OR NOT (NEW.idempotency_key <=> OLD.idempotency_key)
        OR NOT (NEW.request_payload_hash <=> OLD.request_payload_hash)
        OR NOT (NEW.reason <=> OLD.reason)
        OR NOT (NEW.created_by <=> OLD.created_by)
        OR NOT (NEW.created_at <=> OLD.created_at)
        OR (
            NOT (NEW.order_discount_amount <=> OLD.order_discount_amount)
            AND (
                OLD.ledger_entry_id IS NOT NULL
                OR NEW.ledger_entry_id IS NOT NULL
                OR CAST(OLD.order_discount_amount AS DECIMAL(20,4)) <> 0
                OR CAST(NEW.order_discount_amount AS DECIMAL(20,4)) < 0
            )
        )
        OR (
            NOT (NEW.ledger_entry_id <=> OLD.ledger_entry_id)
            AND (
                OLD.ledger_entry_id IS NOT NULL
                OR NEW.ledger_entry_id IS NULL
                OR NOT EXISTS (
                    SELECT 1
                    FROM financial_receivable_credit_notes AS credit_notes
                    WHERE credit_notes.tenant_id = NEW.tenant_id
                        AND credit_notes.workspace_id = NEW.workspace_id
                        AND credit_notes.sale_return_id = NEW.id
                        AND credit_notes.journal_entry_id = NEW.ledger_entry_id
                )
            )
        )
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sales return headers are immutable except for first discount allocation and one verified financial journal link';
    END IF;
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sales_returns_no_delete
BEFORE DELETE ON operations_sales_returns
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'sales return history is immutable'
SQL);

            return;
        }

        throw new RuntimeException('Sales return evidence guards require MySQL or SQLite trigger support.');
    }

    public function down(): void
    {
        $hasItems = Schema::hasTable('operations_sales_return_items')
            && DB::table('operations_sales_return_items')->exists();
        $hasReturns = Schema::hasTable('operations_sales_returns')
            && DB::table('operations_sales_returns')->exists();

        if ($hasItems || $hasReturns) {
            throw new RuntimeException(
                'Sales return headers and lines are immutable stock and accounting evidence; retain or export them before removing their database guards.',
            );
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql' || $driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::ITEM_INSERT_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::ITEM_UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::ITEM_DELETE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::RETURN_INSERT_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::RETURN_UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::RETURN_DELETE_TRIGGER);
            return;
        }

        throw new RuntimeException('Sales return evidence guards require MySQL or SQLite trigger support.');
    }
};
