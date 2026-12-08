<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'payroll_run_correction_events_no_update';

    private const DELETE_TRIGGER = 'payroll_run_correction_events_no_delete';

    public function up(): void
    {
        // SQLite rebuilds this table when adding a constrained column. Its
        // child-table triggers reference the parent table by name, so remove
        // and restore them around the rebuild to avoid a dangling reference.
        $this->dropCorrectionLineGuardsForSqlite();

        Schema::table('payroll_run_corrections', function (Blueprint $table): void {
            $table->unsignedBigInteger('reversal_journal_entry_id')->nullable()->after('original_journal_entry_id');
            $table->foreign(
                ['tenant_id', 'workspace_id', 'reversal_journal_entry_id'],
                'pay_run_correction_reversal_journal_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('ledger_entries')
                ->restrictOnDelete();
        });

        Schema::create('payroll_run_correction_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('correction_id');
            $table->string('event_key', 32);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('summary', 180)->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'pay_run_correction_events_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'correction_id'], 'pay_run_correction_events_header_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_run_corrections')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'pay_run_correction_event_scope_id_unique');
            $table->index(
                ['tenant_id', 'workspace_id', 'correction_id', 'occurred_at'],
                'pay_run_correction_event_history_index',
            );
        });

        $this->restoreCorrectionLineGuardsForSqlite();

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_events_no_update
                BEFORE UPDATE ON payroll_run_correction_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll correction events are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_events_no_delete
                BEFORE DELETE ON payroll_run_correction_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll correction events are append-only';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_events_no_update
                BEFORE UPDATE ON payroll_run_correction_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll correction events are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_events_no_delete
                BEFORE DELETE ON payroll_run_correction_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll correction events are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('payroll_run_correction_events');

        $this->dropCorrectionLineGuardsForSqlite();

        Schema::table('payroll_run_corrections', function (Blueprint $table): void {
            $table->dropForeign('pay_run_correction_reversal_journal_fk');
            $table->dropColumn('reversal_journal_entry_id');
        });

        $this->restoreCorrectionLineGuardsForSqlite();
    }

    private function dropCorrectionLineGuardsForSqlite(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS payroll_run_correction_lines_draft_update_only');
        DB::unprepared('DROP TRIGGER IF EXISTS payroll_run_correction_lines_draft_delete_only');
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
            WHEN (SELECT status
                  FROM payroll_run_corrections
                  WHERE tenant_id = OLD.tenant_id
                    AND workspace_id = OLD.workspace_id
                    AND id = OLD.correction_id) <> 'draft'
            BEGIN
                SELECT RAISE(ABORT, 'Submitted payroll correction lines cannot be changed');
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER payroll_run_correction_lines_draft_delete_only
            BEFORE DELETE ON payroll_run_correction_lines
            FOR EACH ROW
            WHEN (SELECT status
                  FROM payroll_run_corrections
                  WHERE tenant_id = OLD.tenant_id
                    AND workspace_id = OLD.workspace_id
                    AND id = OLD.correction_id) <> 'draft'
            BEGIN
                SELECT RAISE(ABORT, 'Submitted payroll correction lines cannot be deleted');
            END
        SQL);
    }
};
