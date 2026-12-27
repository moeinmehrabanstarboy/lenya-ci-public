<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_shifts_insert_open_only
BEFORE INSERT ON operations_cash_shifts
WHEN NEW.status <> 'open'
    OR NEW.opening_amount < 0
    OR NEW.closed_by IS NOT NULL
    OR NEW.closed_at IS NOT NULL
    OR NEW.closing_amount IS NOT NULL
    OR NEW.closing_currency IS NOT NULL
    OR NEW.expected_closing_amount IS NOT NULL
    OR NEW.closing_difference_amount IS NOT NULL
    OR NEW.discrepancy_reason IS NOT NULL
BEGIN
    SELECT RAISE(ABORT, 'cash shifts must start as an open non-negative snapshot without closing evidence');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_movements_no_update
BEFORE UPDATE ON operations_cash_movements
BEGIN
    SELECT RAISE(ABORT, 'cash movement evidence is immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_movements_no_delete
BEFORE DELETE ON operations_cash_movements
BEGIN
    SELECT RAISE(ABORT, 'cash movement evidence is immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_shifts_guard_open_update
BEFORE UPDATE ON operations_cash_shifts
WHEN OLD.status <> 'closed'
    AND (
        OLD.status <> 'open'
        OR 
        NEW.status <> 'closed'
        OR NEW.id IS NOT OLD.id
    OR NEW.tenant_id IS NOT OLD.tenant_id
    OR NEW.workspace_id IS NOT OLD.workspace_id
    OR NEW.branch_id IS NOT OLD.branch_id
    OR NEW.financial_account_id IS NOT OLD.financial_account_id
    OR NEW.opened_by IS NOT OLD.opened_by
    OR NEW.opening_amount IS NOT OLD.opening_amount
    OR NEW.opened_at IS NOT OLD.opened_at
    OR NEW.created_at IS NOT OLD.created_at
    OR NEW.closing_amount IS NULL
    OR NEW.closing_currency IS NULL
    OR NEW.expected_closing_amount IS NULL
    OR NEW.closing_difference_amount IS NULL
    OR NEW.closed_by IS NULL
    OR NEW.closed_at IS NULL
        OR NEW.closed_at < OLD.opened_at
    )
BEGIN
    SELECT RAISE(ABORT, 'open cash shift can only be closed without changing its opening evidence');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_shifts_no_update_after_close
BEFORE UPDATE ON operations_cash_shifts
WHEN OLD.status = 'closed'
BEGIN
    SELECT RAISE(ABORT, 'closed cash shift reconciliation evidence is immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_shifts_no_delete
BEFORE DELETE ON operations_cash_shifts
BEGIN
    SELECT RAISE(ABORT, 'cash shift history is retained');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_shifts_insert_open_only
BEFORE INSERT ON operations_cash_shifts
FOR EACH ROW
BEGIN
    IF NEW.status <> 'open'
        OR NEW.opening_amount < 0
        OR NEW.closed_by IS NOT NULL
        OR NEW.closed_at IS NOT NULL
        OR NEW.closing_amount IS NOT NULL
        OR NEW.closing_currency IS NOT NULL
        OR NEW.expected_closing_amount IS NOT NULL
        OR NEW.closing_difference_amount IS NOT NULL
        OR NEW.discrepancy_reason IS NOT NULL
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'cash shifts must start as an open non-negative snapshot without closing evidence';
    END IF;
END
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_movements_no_update
BEFORE UPDATE ON operations_cash_movements
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'cash movement evidence is immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_movements_no_delete
BEFORE DELETE ON operations_cash_movements
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'cash movement evidence is immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_shifts_guard_open_update
BEFORE UPDATE ON operations_cash_shifts
FOR EACH ROW
BEGIN
    IF OLD.status <> 'closed' AND (
        OLD.status <> 'open'
        OR 
        NOT (NEW.status <=> 'closed')
        OR NOT (NEW.id <=> OLD.id)
        OR NOT (NEW.tenant_id <=> OLD.tenant_id)
        OR NOT (NEW.workspace_id <=> OLD.workspace_id)
        OR NOT (NEW.branch_id <=> OLD.branch_id)
        OR NOT (NEW.financial_account_id <=> OLD.financial_account_id)
        OR NOT (NEW.opened_by <=> OLD.opened_by)
        OR NOT (NEW.opening_amount <=> OLD.opening_amount)
        OR NOT (NEW.opened_at <=> OLD.opened_at)
        OR NOT (NEW.created_at <=> OLD.created_at)
        OR NEW.closing_amount IS NULL
        OR NEW.closing_currency IS NULL
        OR NEW.expected_closing_amount IS NULL
        OR NEW.closing_difference_amount IS NULL
        OR NEW.closed_by IS NULL
        OR NEW.closed_at IS NULL
        OR NEW.closed_at < OLD.opened_at
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'open cash shift can only be closed without changing its opening evidence';
    END IF;
END
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_shifts_no_update_after_close
BEFORE UPDATE ON operations_cash_shifts
FOR EACH ROW
BEGIN
    IF OLD.status = 'closed' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'closed cash shift reconciliation evidence is immutable';
    END IF;
END
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_cash_shifts_no_delete
BEFORE DELETE ON operations_cash_shifts
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'cash shift history is retained'
SQL);
        }
    }

    public function down(): void
    {
        $hasMovements = Schema::hasTable('operations_cash_movements')
            && DB::table('operations_cash_movements')->exists();
        $hasShifts = Schema::hasTable('operations_cash_shifts')
            && DB::table('operations_cash_shifts')->exists();

        if ($hasMovements || $hasShifts) {
            throw new RuntimeException(
                'Cash movement and closed-shift evidence is retained operational history; export and retain it before rollback.',
            );
        }

        if (DB::getDriverName() === 'sqlite' || DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS ops_cash_shifts_insert_open_only');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_cash_movements_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_cash_movements_no_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_cash_shifts_guard_open_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_cash_shifts_no_update_after_close');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_cash_shifts_no_delete');
        }
    }
};
