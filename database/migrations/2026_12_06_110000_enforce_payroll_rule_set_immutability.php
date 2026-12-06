<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const INSERT_TRIGGER = 'payroll_rule_sets_draft_insert_only';

    private const UPDATE_TRIGGER = 'payroll_rule_sets_valid_transition_only';

    private const ACTIVE_UPDATE_TRIGGER = 'payroll_rule_sets_active_no_update';

    private const ACTIVE_DELETE_TRIGGER = 'payroll_rule_sets_active_no_delete';

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_rule_sets_draft_insert_only
                BEFORE INSERT ON payroll_rule_sets
                FOR EACH ROW
                BEGIN
                    IF NEW.status <> 'draft' THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Statutory payroll rule sets must be inserted as draft';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_rule_sets_valid_transition_only
                BEFORE UPDATE ON payroll_rule_sets
                FOR EACH ROW
                BEGIN
                    IF OLD.status = 'active' THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Active statutory payroll rules are immutable';
                    END IF;

                    IF NEW.status <> OLD.status
                       AND (
                           OLD.status <> 'draft'
                           OR NEW.status <> 'active'
                           OR NEW.reviewed_by IS NULL
                           OR NEW.reviewed_at IS NULL
                           OR NEW.source_authority IS NULL
                           OR TRIM(NEW.source_authority) = ''
                           OR NEW.source_reference IS NULL
                           OR TRIM(NEW.source_reference) = ''
                           OR NEW.source_url IS NULL
                           OR TRIM(NEW.source_url) = ''
                           OR NEW.source_document_date IS NULL
                       ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Active statutory rules require official source and reviewer evidence';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_rule_sets_active_no_delete
                BEFORE DELETE ON payroll_rule_sets
                FOR EACH ROW
                BEGIN
                    IF OLD.status = 'active' THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Active statutory payroll rules are immutable';
                    END IF;
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_rule_sets_draft_insert_only
                BEFORE INSERT ON payroll_rule_sets
                FOR EACH ROW
                WHEN NEW.status <> 'draft'
                BEGIN
                    SELECT RAISE(ABORT, 'Statutory payroll rule sets must be inserted as draft');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_rule_sets_valid_transition_only
                BEFORE UPDATE ON payroll_rule_sets
                FOR EACH ROW
                WHEN
                    OLD.status = 'active'
                    OR (
                        NEW.status <> OLD.status
                        AND (
                            OLD.status <> 'draft'
                            OR NEW.status <> 'active'
                            OR NEW.reviewed_by IS NULL
                            OR NEW.reviewed_at IS NULL
                            OR NEW.source_authority IS NULL
                            OR TRIM(NEW.source_authority) = ''
                            OR NEW.source_reference IS NULL
                            OR TRIM(NEW.source_reference) = ''
                            OR NEW.source_url IS NULL
                            OR TRIM(NEW.source_url) = ''
                            OR NEW.source_document_date IS NULL
                        )
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'Active statutory payroll rules are immutable or lack reviewer evidence');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_rule_sets_active_no_delete
                BEFORE DELETE ON payroll_rule_sets
                FOR EACH ROW
                WHEN OLD.status = 'active'
                BEGIN
                    SELECT RAISE(ABORT, 'Active statutory payroll rules are immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::INSERT_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::ACTIVE_DELETE_TRIGGER);
    }
};
