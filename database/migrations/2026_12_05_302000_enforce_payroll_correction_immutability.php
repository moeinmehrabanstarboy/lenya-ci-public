<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const LINE_INSERT_TRIGGER = 'payroll_run_correction_lines_draft_insert_only';

    private const LINE_UPDATE_TRIGGER = 'payroll_run_correction_lines_no_update';

    private const LINE_DELETE_TRIGGER = 'payroll_run_correction_lines_no_delete';

    private const HEADER_UPDATE_TRIGGER = 'payroll_run_corrections_valid_transition_only';

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_lines_draft_insert_only
                BEFORE INSERT ON payroll_run_correction_lines
                FOR EACH ROW
                BEGIN
                    DECLARE correction_status VARCHAR(20);
                    SELECT status INTO correction_status
                    FROM payroll_run_corrections
                    WHERE tenant_id = NEW.tenant_id
                      AND workspace_id = NEW.workspace_id
                      AND id = NEW.correction_id
                    LIMIT 1;

                    IF correction_status IS NULL OR correction_status <> 'draft' THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Correction lines may only be added to a draft';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_lines_no_update
                BEFORE UPDATE ON payroll_run_correction_lines
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll correction lines are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_lines_no_delete
                BEFORE DELETE ON payroll_run_correction_lines
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll correction lines are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_corrections_valid_transition_only
                BEFORE UPDATE ON payroll_run_corrections
                FOR EACH ROW
                BEGIN
                    IF OLD.tenant_id <> NEW.tenant_id
                       OR OLD.workspace_id <> NEW.workspace_id
                       OR OLD.original_run_id <> NEW.original_run_id
                       OR OLD.original_journal_entry_id <> NEW.original_journal_entry_id
                       OR OLD.reason <> NEW.reason
                       OR OLD.created_by <> NEW.created_by
                       OR CAST(OLD.before_snapshot AS CHAR) <> CAST(NEW.before_snapshot AS CHAR) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Payroll correction identity and before snapshot are immutable';
                    END IF;

                    IF OLD.status = 'draft' AND NEW.status = 'pending_review' THEN
                        IF NEW.submitted_by IS NULL OR NEW.submitted_at IS NULL
                           OR OLD.reviewed_by IS NOT NULL OR OLD.reviewed_at IS NOT NULL
                           OR OLD.reversal_journal_entry_id IS NOT NULL
                           OR OLD.journal_entry_id IS NOT NULL
                           OR OLD.after_snapshot IS NOT NULL OR OLD.posted_at IS NOT NULL THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Invalid payroll correction submission transition';
                        END IF;
                    ELSEIF OLD.status = 'pending_review' AND NEW.status IN ('approved', 'rejected') THEN
                        IF OLD.submitted_by IS NULL OR OLD.submitted_at IS NULL
                           OR NEW.reviewed_by IS NULL OR NEW.reviewed_at IS NULL
                           OR NOT (OLD.submitted_by <> NEW.reviewed_by)
                           OR OLD.reversal_journal_entry_id IS NOT NULL
                           OR OLD.journal_entry_id IS NOT NULL
                           OR OLD.after_snapshot IS NOT NULL OR OLD.posted_at IS NOT NULL THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Invalid payroll correction review transition';
                        END IF;
                    ELSEIF OLD.status = 'approved' AND NEW.status = 'posted' THEN
                        IF OLD.reviewed_by IS NULL OR OLD.reviewed_at IS NULL
                           OR NEW.reversal_journal_entry_id IS NULL
                           OR NEW.journal_entry_id IS NULL
                           OR NEW.after_snapshot IS NULL
                           OR NEW.posted_at IS NULL THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Invalid payroll correction posting transition';
                        END IF;
                    ELSE
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Invalid payroll correction status transition';
                    END IF;

                    IF OLD.after_snapshot IS NOT NULL
                       AND CAST(OLD.after_snapshot AS CHAR) <> CAST(NEW.after_snapshot AS CHAR) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Payroll correction after snapshot is immutable';
                    END IF;

                    IF OLD.reversal_journal_entry_id IS NOT NULL
                       AND NOT (OLD.reversal_journal_entry_id <=> NEW.reversal_journal_entry_id) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Payroll correction reversal entry is immutable';
                    END IF;

                    IF OLD.journal_entry_id IS NOT NULL
                       AND NOT (OLD.journal_entry_id <=> NEW.journal_entry_id) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Payroll correction replacement entry is immutable';
                    END IF;
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_lines_draft_insert_only
                BEFORE INSERT ON payroll_run_correction_lines
                FOR EACH ROW
                WHEN (SELECT status
                      FROM payroll_run_corrections
                      WHERE tenant_id = NEW.tenant_id
                        AND workspace_id = NEW.workspace_id
                        AND id = NEW.correction_id) <> 'draft'
                BEGIN
                    SELECT RAISE(ABORT, 'Correction lines may only be added to a draft');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_lines_no_update
                BEFORE UPDATE ON payroll_run_correction_lines
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll correction lines are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_lines_no_delete
                BEFORE DELETE ON payroll_run_correction_lines
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll correction lines are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_corrections_valid_transition_only
                BEFORE UPDATE ON payroll_run_corrections
                FOR EACH ROW
                WHEN
                    OLD.tenant_id <> NEW.tenant_id
                    OR OLD.workspace_id <> NEW.workspace_id
                    OR OLD.original_run_id <> NEW.original_run_id
                    OR OLD.original_journal_entry_id <> NEW.original_journal_entry_id
                    OR OLD.reason <> NEW.reason
                    OR OLD.created_by <> NEW.created_by
                    OR OLD.before_snapshot IS NOT NEW.before_snapshot
                    OR NOT (
                        (OLD.status = 'draft' AND NEW.status = 'pending_review'
                            AND NEW.submitted_by IS NOT NULL AND NEW.submitted_at IS NOT NULL
                            AND OLD.reviewed_by IS NULL AND OLD.reviewed_at IS NULL
                            AND OLD.reversal_journal_entry_id IS NULL AND OLD.journal_entry_id IS NULL
                            AND OLD.after_snapshot IS NULL AND OLD.posted_at IS NULL)
                        OR
                        (OLD.status = 'pending_review' AND NEW.status IN ('approved', 'rejected')
                            AND OLD.submitted_by IS NOT NULL AND OLD.submitted_at IS NOT NULL
                            AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_at IS NOT NULL
                            AND OLD.submitted_by <> NEW.reviewed_by
                            AND OLD.reversal_journal_entry_id IS NULL AND OLD.journal_entry_id IS NULL
                            AND OLD.after_snapshot IS NULL AND OLD.posted_at IS NULL)
                        OR
                        (OLD.status = 'approved' AND NEW.status = 'posted'
                            AND OLD.reviewed_by IS NOT NULL AND OLD.reviewed_at IS NOT NULL
                            AND NEW.reversal_journal_entry_id IS NOT NULL AND NEW.journal_entry_id IS NOT NULL
                            AND NEW.after_snapshot IS NOT NULL AND NEW.posted_at IS NOT NULL)
                    )
                    OR (OLD.after_snapshot IS NOT NULL AND OLD.after_snapshot IS NOT NEW.after_snapshot)
                    OR (OLD.reversal_journal_entry_id IS NOT NULL AND OLD.reversal_journal_entry_id IS NOT NEW.reversal_journal_entry_id)
                    OR (OLD.journal_entry_id IS NOT NULL AND OLD.journal_entry_id IS NOT NEW.journal_entry_id)
                BEGIN
                    SELECT RAISE(ABORT, 'Invalid or immutable payroll correction transition');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::LINE_INSERT_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::LINE_UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::LINE_DELETE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::HEADER_UPDATE_TRIGGER);
    }
};
