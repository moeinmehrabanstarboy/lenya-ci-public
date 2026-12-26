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
        $hasClosedShifts = Schema::hasTable('operations_cash_shifts')
            && DB::table('operations_cash_shifts')->where('status', 'closed')->exists();

        if ($hasMovements || $hasClosedShifts) {
            throw new RuntimeException(
                'Cash movement and closed-shift evidence is retained operational history; export and retain it before rollback.',
            );
        }

        if (DB::getDriverName() === 'sqlite' || DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS ops_cash_movements_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_cash_movements_no_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_cash_shifts_no_update_after_close');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_cash_shifts_no_delete');
        }
    }
};
