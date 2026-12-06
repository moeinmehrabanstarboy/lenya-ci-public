<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LINE_UPDATE_TRIGGER = 'payroll_run_correction_lines_draft_update_only';

    private const LINE_DELETE_TRIGGER = 'payroll_run_correction_lines_draft_delete_only';

    public function up(): void
    {
        Schema::create('payroll_run_corrections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('original_run_id');
            $table->unsignedBigInteger('original_journal_entry_id');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('reason', 500);
            $table->json('before_snapshot');
            $table->json('after_snapshot')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'original_run_id'], 'pay_run_correction_original_run_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_runs')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'original_journal_entry_id'], 'pay_run_correction_original_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'pay_run_correction_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('submitted_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'pay_run_correction_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'original_run_id', 'status'], 'pay_run_correction_original_status_index');
        });

        Schema::create('payroll_run_correction_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('correction_id');
            $table->unsignedBigInteger('original_slip_id');
            $table->unsignedBigInteger('employee_id');
            $table->string('correction_type', 24);
            $table->string('component_code', 48);
            $table->string('description', 180);
            $table->decimal('amount_delta', 20, 4);
            $table->unsignedBigInteger('chart_account_id')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'correction_id'], 'pay_run_correction_line_header_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_run_corrections')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'original_slip_id'], 'pay_run_correction_line_slip_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_slips')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'employee_id'], 'pay_run_correction_line_employee_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_employees')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'chart_account_id'], 'pay_run_correction_line_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_chart_accounts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'pay_run_correction_line_scope_id_unique');
            $table->unique(
                ['tenant_id', 'workspace_id', 'correction_id', 'original_slip_id', 'correction_type', 'component_code'],
                'pay_run_correction_line_component_unique',
            );
            $table->index(['tenant_id', 'workspace_id', 'correction_id', 'employee_id'], 'pay_run_correction_line_employee_index');
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_lines_draft_update_only
                BEFORE UPDATE ON payroll_run_correction_lines
                FOR EACH ROW
                BEGIN
                    DECLARE correction_status VARCHAR(20);
                    SELECT status INTO correction_status
                    FROM payroll_run_corrections
                    WHERE tenant_id = OLD.tenant_id
                      AND workspace_id = OLD.workspace_id
                      AND id = OLD.correction_id
                    LIMIT 1;

                    IF correction_status <> 'draft' THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Submitted payroll correction lines cannot be changed';
                    END IF;
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_run_correction_lines_draft_delete_only
                BEFORE DELETE ON payroll_run_correction_lines
                FOR EACH ROW
                BEGIN
                    DECLARE correction_status VARCHAR(20);
                    SELECT status INTO correction_status
                    FROM payroll_run_corrections
                    WHERE tenant_id = OLD.tenant_id
                      AND workspace_id = OLD.workspace_id
                      AND id = OLD.correction_id
                    LIMIT 1;

                    IF correction_status <> 'draft' THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Submitted payroll correction lines cannot be deleted';
                    END IF;
                END
            SQL);
        } elseif ($driver === 'sqlite') {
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
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::LINE_UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::LINE_DELETE_TRIGGER);
        Schema::dropIfExists('payroll_run_correction_lines');
        Schema::dropIfExists('payroll_run_corrections');
    }
};
