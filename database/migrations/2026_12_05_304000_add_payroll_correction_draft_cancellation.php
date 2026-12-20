<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CANCELLED_BY_FOREIGN_KEY = 'payroll_run_corrections_cancelled_by_foreign';

    public function up(): void
    {
        // A deployment may already have the cancellation columns (for example
        // after a partially recorded release or an imported schema). Make this
        // migration safe to re-run while still adding any missing constraint.
        $hasCancelledAt = Schema::hasColumn('payroll_run_corrections', 'cancelled_at');
        $hasCancelledBy = Schema::hasColumn('payroll_run_corrections', 'cancelled_by');
        $hasCancelReason = Schema::hasColumn('payroll_run_corrections', 'cancel_reason');
        $hasCancelledByForeignKey = $this->hasCancelledByForeignKey();

        if (! $hasCancelledAt || ! $hasCancelledBy || ! $hasCancelReason || ! $hasCancelledByForeignKey) {
            // SQLite rebuilds the parent table for these columns. Temporarily
            // remove all child-line guards that query it, then restore them.
            $this->dropCorrectionLineGuardsForSqlite();

            Schema::table('payroll_run_corrections', function (Blueprint $table) use (
                $hasCancelledAt,
                $hasCancelledBy,
                $hasCancelReason,
                $hasCancelledByForeignKey,
            ): void {
                if (! $hasCancelledAt) {
                    $table->timestamp('cancelled_at')->nullable()->after('posted_at');
                }

                if (! $hasCancelledBy) {
                    $table->unsignedBigInteger('cancelled_by')->nullable()->after('cancelled_at');
                }

                if (! $hasCancelReason) {
                    $table->string('cancel_reason', 500)->nullable()->after('cancelled_by');
                }

                if (! $hasCancelledByForeignKey) {
                    $table->foreign('cancelled_by', self::CANCELLED_BY_FOREIGN_KEY)
                        ->references('id')
                        ->on('users')
                        ->restrictOnDelete();
                }
            });

            $this->restoreCorrectionLineGuardsForSqlite();
        }

        DB::unprepared('DROP TRIGGER IF EXISTS payroll_run_corrections_valid_transition_only');

        if (DB::getDriverName() === 'mysql') {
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
                           OR NEW.submitted_by <> OLD.created_by
                           OR OLD.reviewed_by IS NOT NULL OR OLD.reviewed_at IS NOT NULL
                           OR OLD.reversal_journal_entry_id IS NOT NULL
                           OR OLD.journal_entry_id IS NOT NULL
                           OR OLD.after_snapshot IS NOT NULL OR OLD.posted_at IS NOT NULL
                           OR NEW.cancelled_at IS NOT NULL OR NEW.cancelled_by IS NOT NULL
                           OR NEW.cancel_reason IS NOT NULL THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Invalid payroll correction submission transition';
                        END IF;
                    ELSEIF OLD.status = 'draft' AND NEW.status = 'cancelled' THEN
                        IF NEW.cancelled_at IS NULL
                           OR NEW.cancelled_by IS NULL
                           OR NEW.cancelled_by <> OLD.created_by
                           OR NEW.cancel_reason IS NULL
                           OR CHAR_LENGTH(TRIM(NEW.cancel_reason)) < 5
                           OR CHAR_LENGTH(NEW.cancel_reason) > 500
                           OR NOT (OLD.submitted_by <=> NEW.submitted_by)
                           OR NOT (OLD.submitted_at <=> NEW.submitted_at)
                           OR NOT (OLD.reviewed_by <=> NEW.reviewed_by)
                           OR NOT (OLD.reviewed_at <=> NEW.reviewed_at)
                           OR OLD.reversal_journal_entry_id IS NOT NULL
                           OR OLD.journal_entry_id IS NOT NULL
                           OR OLD.after_snapshot IS NOT NULL
                           OR OLD.posted_at IS NOT NULL
                           OR NEW.reversal_journal_entry_id IS NOT NULL
                           OR NEW.journal_entry_id IS NOT NULL
                           OR NEW.after_snapshot IS NOT NULL
                           OR NEW.posted_at IS NOT NULL THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Invalid payroll correction cancellation transition';
                        END IF;
                    ELSEIF OLD.status = 'pending_review' AND NEW.status IN ('approved', 'rejected') THEN
                        IF OLD.submitted_by IS NULL OR OLD.submitted_at IS NULL
                           OR NOT (OLD.submitted_by <=> NEW.submitted_by)
                           OR NOT (OLD.submitted_at <=> NEW.submitted_at)
                           OR NEW.reviewed_by IS NULL OR NEW.reviewed_at IS NULL
                           OR OLD.submitted_by = NEW.reviewed_by
                           OR OLD.reversal_journal_entry_id IS NOT NULL
                           OR OLD.journal_entry_id IS NOT NULL
                           OR OLD.after_snapshot IS NOT NULL OR OLD.posted_at IS NOT NULL
                           OR NEW.cancelled_at IS NOT NULL OR NEW.cancelled_by IS NOT NULL
                           OR NEW.cancel_reason IS NOT NULL THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Invalid payroll correction review transition';
                        END IF;
                    ELSEIF OLD.status = 'approved' AND NEW.status = 'posted' THEN
                        IF OLD.reviewed_by IS NULL OR OLD.reviewed_at IS NULL
                           OR NOT (OLD.reviewed_by <=> NEW.reviewed_by)
                           OR NOT (OLD.reviewed_at <=> NEW.reviewed_at)
                           OR NEW.reversal_journal_entry_id IS NULL
                           OR NEW.journal_entry_id IS NULL
                           OR NEW.after_snapshot IS NULL
                           OR NEW.posted_at IS NULL
                           OR NEW.cancelled_at IS NOT NULL OR NEW.cancelled_by IS NOT NULL
                           OR NEW.cancel_reason IS NOT NULL THEN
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

                    IF OLD.cancelled_at IS NOT NULL
                       AND (NOT (OLD.cancelled_at <=> NEW.cancelled_at)
                            OR NOT (OLD.cancelled_by <=> NEW.cancelled_by)
                            OR NOT (OLD.cancel_reason <=> NEW.cancel_reason)) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Payroll correction cancellation data is immutable';
                    END IF;
                END
            SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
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
                            AND NEW.submitted_by = OLD.created_by AND NEW.submitted_at IS NOT NULL
                            AND OLD.reviewed_by IS NULL AND OLD.reviewed_at IS NULL
                            AND OLD.reversal_journal_entry_id IS NULL AND OLD.journal_entry_id IS NULL
                            AND OLD.after_snapshot IS NULL AND OLD.posted_at IS NULL
                            AND NEW.cancelled_at IS NULL AND NEW.cancelled_by IS NULL
                            AND NEW.cancel_reason IS NULL)
                        OR
                        (OLD.status = 'draft' AND NEW.status = 'cancelled'
                            AND NEW.cancelled_at IS NOT NULL AND NEW.cancelled_by = OLD.created_by
                            AND NEW.cancel_reason IS NOT NULL
                            AND LENGTH(TRIM(NEW.cancel_reason)) BETWEEN 5 AND 500
                            AND OLD.submitted_by IS NEW.submitted_by
                            AND OLD.submitted_at IS NEW.submitted_at
                            AND OLD.reviewed_by IS NEW.reviewed_by
                            AND OLD.reviewed_at IS NEW.reviewed_at
                            AND OLD.reversal_journal_entry_id IS NULL
                            AND OLD.journal_entry_id IS NULL
                            AND OLD.after_snapshot IS NULL AND OLD.posted_at IS NULL
                            AND NEW.reversal_journal_entry_id IS NULL
                            AND NEW.journal_entry_id IS NULL
                            AND NEW.after_snapshot IS NULL AND NEW.posted_at IS NULL)
                        OR
                        (OLD.status = 'pending_review' AND NEW.status IN ('approved', 'rejected')
                            AND OLD.submitted_by IS NOT NULL AND OLD.submitted_at IS NOT NULL
                            AND OLD.submitted_by IS NEW.submitted_by
                            AND OLD.submitted_at IS NEW.submitted_at
                            AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_at IS NOT NULL
                            AND OLD.submitted_by <> NEW.reviewed_by
                            AND OLD.reversal_journal_entry_id IS NULL
                            AND OLD.journal_entry_id IS NULL
                            AND OLD.after_snapshot IS NULL AND OLD.posted_at IS NULL
                            AND NEW.cancelled_at IS NULL AND NEW.cancelled_by IS NULL
                            AND NEW.cancel_reason IS NULL)
                        OR
                        (OLD.status = 'approved' AND NEW.status = 'posted'
                            AND OLD.reviewed_by IS NOT NULL AND OLD.reviewed_at IS NOT NULL
                            AND OLD.reviewed_by IS NEW.reviewed_by
                            AND OLD.reviewed_at IS NEW.reviewed_at
                            AND NEW.reversal_journal_entry_id IS NOT NULL
                            AND NEW.journal_entry_id IS NOT NULL
                            AND NEW.after_snapshot IS NOT NULL AND NEW.posted_at IS NOT NULL
                            AND NEW.cancelled_at IS NULL AND NEW.cancelled_by IS NULL
                            AND NEW.cancel_reason IS NULL)
                    )
                    OR (OLD.after_snapshot IS NOT NULL AND OLD.after_snapshot IS NOT NEW.after_snapshot)
                    OR (OLD.reversal_journal_entry_id IS NOT NULL AND OLD.reversal_journal_entry_id IS NOT NEW.reversal_journal_entry_id)
                    OR (OLD.journal_entry_id IS NOT NULL AND OLD.journal_entry_id IS NOT NEW.journal_entry_id)
                    OR (OLD.cancelled_at IS NOT NULL AND (
                        OLD.cancelled_at IS NOT NEW.cancelled_at
                        OR OLD.cancelled_by IS NOT NEW.cancelled_by
                        OR OLD.cancel_reason IS NOT NEW.cancel_reason
                    ))
                BEGIN
                    SELECT RAISE(ABORT, 'Invalid or immutable payroll correction transition');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS payroll_run_corrections_valid_transition_only');
        $hasCancelledByForeignKey = $this->hasCancelledByForeignKey();
        $columnsToDrop = array_values(array_filter(
            ['cancelled_at', 'cancelled_by', 'cancel_reason'],
            static fn (string $column): bool => Schema::hasColumn('payroll_run_corrections', $column),
        ));

        if ($hasCancelledByForeignKey || $columnsToDrop !== []) {
            $this->dropCorrectionLineGuardsForSqlite();

            Schema::table('payroll_run_corrections', function (Blueprint $table) use (
                $hasCancelledByForeignKey,
                $columnsToDrop,
            ): void {
                if ($hasCancelledByForeignKey) {
                    $table->dropForeign(self::CANCELLED_BY_FOREIGN_KEY);
                }

                if ($columnsToDrop !== []) {
                    $table->dropColumn($columnsToDrop);
                }
            });

            $this->restoreCorrectionLineGuardsForSqlite();
        }

        if (DB::getDriverName() === 'mysql') {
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
                           OR NEW.submitted_by <> OLD.created_by
                           OR OLD.reviewed_by IS NOT NULL OR OLD.reviewed_at IS NOT NULL
                           OR OLD.reversal_journal_entry_id IS NOT NULL
                           OR OLD.journal_entry_id IS NOT NULL
                           OR OLD.after_snapshot IS NOT NULL OR OLD.posted_at IS NOT NULL THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Invalid payroll correction submission transition';
                        END IF;
                    ELSEIF OLD.status = 'pending_review' AND NEW.status IN ('approved', 'rejected') THEN
                        IF OLD.submitted_by IS NULL OR OLD.submitted_at IS NULL
                           OR NOT (OLD.submitted_by <=> NEW.submitted_by)
                           OR NOT (OLD.submitted_at <=> NEW.submitted_at)
                           OR NEW.reviewed_by IS NULL OR NEW.reviewed_at IS NULL
                           OR OLD.submitted_by = NEW.reviewed_by
                           OR OLD.reversal_journal_entry_id IS NOT NULL
                           OR OLD.journal_entry_id IS NOT NULL
                           OR OLD.after_snapshot IS NOT NULL OR OLD.posted_at IS NOT NULL THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Invalid payroll correction review transition';
                        END IF;
                    ELSEIF OLD.status = 'approved' AND NEW.status = 'posted' THEN
                        IF OLD.reviewed_by IS NULL OR OLD.reviewed_at IS NULL
                           OR NOT (OLD.reviewed_by <=> NEW.reviewed_by)
                           OR NOT (OLD.reviewed_at <=> NEW.reviewed_at)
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
        } elseif (DB::getDriverName() === 'sqlite') {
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
                            AND NEW.submitted_by = OLD.created_by AND NEW.submitted_at IS NOT NULL
                            AND OLD.reviewed_by IS NULL AND OLD.reviewed_at IS NULL
                            AND OLD.reversal_journal_entry_id IS NULL AND OLD.journal_entry_id IS NULL
                            AND OLD.after_snapshot IS NULL AND OLD.posted_at IS NULL)
                        OR
                        (OLD.status = 'pending_review' AND NEW.status IN ('approved', 'rejected')
                            AND OLD.submitted_by IS NOT NULL AND OLD.submitted_at IS NOT NULL
                            AND OLD.submitted_by IS NEW.submitted_by
                            AND OLD.submitted_at IS NEW.submitted_at
                            AND NEW.reviewed_by IS NOT NULL AND NEW.reviewed_at IS NOT NULL
                            AND OLD.submitted_by <> NEW.reviewed_by
                            AND OLD.reversal_journal_entry_id IS NULL AND OLD.journal_entry_id IS NULL
                            AND OLD.after_snapshot IS NULL AND OLD.posted_at IS NULL)
                        OR
                        (OLD.status = 'approved' AND NEW.status = 'posted'
                            AND OLD.reviewed_by IS NOT NULL AND OLD.reviewed_at IS NOT NULL
                            AND OLD.reviewed_by IS NEW.reviewed_by
                            AND OLD.reviewed_at IS NEW.reviewed_at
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

    private function hasCancelledByForeignKey(): bool
    {
        if (! Schema::hasTable('payroll_run_corrections')) {
            return false;
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            foreach (DB::select('PRAGMA foreign_key_list("payroll_run_corrections")') as $foreignKey) {
                if (
                    ($foreignKey->from ?? null) === 'cancelled_by'
                    && ($foreignKey->table ?? null) === 'users'
                    && ($foreignKey->to ?? null) === 'id'
                ) {
                    return true;
                }
            }

            return false;
        }

        if ($driver === 'mysql') {
            return DB::table('information_schema.KEY_COLUMN_USAGE')
                ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
                ->where('TABLE_NAME', 'payroll_run_corrections')
                ->where('COLUMN_NAME', 'cancelled_by')
                ->where('REFERENCED_TABLE_NAME', 'users')
                ->where('REFERENCED_COLUMN_NAME', 'id')
                ->exists();
        }

        if ($driver === 'pgsql') {
            return DB::table('information_schema.key_column_usage')
                ->whereRaw('table_schema = current_schema()')
                ->where('table_name', 'payroll_run_corrections')
                ->where('column_name', 'cancelled_by')
                ->where('referenced_table_name', 'users')
                ->where('referenced_column_name', 'id')
                ->exists();
        }

        return false;
    }

    private function dropCorrectionLineGuardsForSqlite(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach ([
            'payroll_run_correction_lines_draft_update_only',
            'payroll_run_correction_lines_draft_delete_only',
            'payroll_run_correction_lines_draft_insert_only',
            'payroll_run_correction_lines_no_update',
            'payroll_run_correction_lines_no_delete',
        ] as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }

    private function restoreCorrectionLineGuardsForSqlite(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER payroll_run_correction_lines_draft_update_only
            BEFORE UPDATE ON payroll_run_correction_lines
            FOR EACH ROW
            WHEN (SELECT status FROM payroll_run_corrections
                  WHERE tenant_id = OLD.tenant_id AND workspace_id = OLD.workspace_id
                    AND id = OLD.correction_id) <> 'draft'
            BEGIN
                SELECT RAISE(ABORT, 'Submitted payroll correction lines cannot be changed');
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER payroll_run_correction_lines_draft_delete_only
            BEFORE DELETE ON payroll_run_correction_lines
            FOR EACH ROW
            WHEN (SELECT status FROM payroll_run_corrections
                  WHERE tenant_id = OLD.tenant_id AND workspace_id = OLD.workspace_id
                    AND id = OLD.correction_id) <> 'draft'
            BEGIN
                SELECT RAISE(ABORT, 'Submitted payroll correction lines cannot be deleted');
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER payroll_run_correction_lines_draft_insert_only
            BEFORE INSERT ON payroll_run_correction_lines
            FOR EACH ROW
            WHEN (SELECT status FROM payroll_run_corrections
                  WHERE tenant_id = NEW.tenant_id AND workspace_id = NEW.workspace_id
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
    }
};
