<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TRIGGER = 'payroll_rule_sets_distinct_reviewer';

    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_rule_sets_distinct_reviewer
                BEFORE UPDATE ON payroll_rule_sets
                FOR EACH ROW
                BEGIN
                    IF OLD.status = 'draft'
                       AND NEW.status = 'active'
                       AND (
                           NEW.reviewed_by IS NULL
                           OR NEW.reviewed_by = OLD.created_by
                       ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Statutory payroll rule activation requires an independent reviewer';
                    END IF;
                END
            SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_rule_sets_distinct_reviewer
                BEFORE UPDATE ON payroll_rule_sets
                FOR EACH ROW
                WHEN OLD.status = 'draft'
                    AND NEW.status = 'active'
                    AND (
                        NEW.reviewed_by IS NULL
                        OR NEW.reviewed_by = OLD.created_by
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'Statutory payroll rule activation requires an independent reviewer');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::TRIGGER);
    }
};
