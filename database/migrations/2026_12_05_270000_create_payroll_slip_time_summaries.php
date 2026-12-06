<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'payroll_slip_time_summaries_no_update';

    private const DELETE_TRIGGER = 'payroll_slip_time_summaries_no_delete';

    public function up(): void
    {
        Schema::create('payroll_slip_time_summaries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('slip_id');
            $table->unsignedBigInteger('run_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('period_id');
            $table->unsignedInteger('attendance_minutes')->default(0);
            $table->unsignedInteger('paid_leave_minutes')->default(0);
            $table->unsignedInteger('unpaid_leave_minutes')->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            $table->unsignedSmallInteger('approved_entry_count')->default(0);
            $table->char('snapshot_hash', 64);
            $table->date('period_starts_on');
            $table->date('period_ends_on');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'slip_id'], 'pay_slip_time_summary_slip_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_slips')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'run_id'], 'pay_slip_time_summary_run_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_runs')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'employee_id'], 'pay_slip_time_summary_employee_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_employees')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'pay_slip_time_summary_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'period_id'], 'pay_slip_time_summary_period_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_periods')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'slip_id'], 'pay_slip_time_summary_slip_unique');
            $table->unique(['tenant_id', 'workspace_id', 'run_id', 'employee_id'], 'pay_slip_time_summary_run_employee_unique');
            $table->index(['tenant_id', 'workspace_id', 'period_id', 'employee_id'], 'pay_slip_time_summary_period_employee_index');
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_slip_time_summaries_no_update
                BEFORE UPDATE ON payroll_slip_time_summaries
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll slip time summaries are immutable';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_slip_time_summaries_no_delete
                BEFORE DELETE ON payroll_slip_time_summaries
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll slip time summaries are immutable';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_slip_time_summaries_no_update
                BEFORE UPDATE ON payroll_slip_time_summaries
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll slip time summaries are immutable');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_slip_time_summaries_no_delete
                BEFORE DELETE ON payroll_slip_time_summaries
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll slip time summaries are immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('payroll_slip_time_summaries');
    }
};
