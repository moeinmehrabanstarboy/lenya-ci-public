<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'payroll_contract_terminations_append_only_update';

    private const DELETE_TRIGGER = 'payroll_contract_terminations_append_only_delete';

    public function up(): void
    {
        Schema::create('payroll_contract_terminations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('contract_id');
            $table->date('last_working_day');
            $table->string('reason', 500);
            $table->json('before_snapshot');
            $table->json('after_snapshot');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'pay_contract_termination_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'employee_id'], 'pay_contract_termination_employee_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_employees')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'contract_id'], 'pay_contract_termination_contract_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_contracts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'contract_id'], 'pay_contract_termination_once_unique');
            $table->index(['tenant_id', 'workspace_id', 'employee_id', 'last_working_day'], 'pay_contract_termination_employee_date_index');
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_contract_terminations_append_only_update
                BEFORE UPDATE ON payroll_contract_terminations
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll contract terminations are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_contract_terminations_append_only_delete
                BEFORE DELETE ON payroll_contract_terminations
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll contract terminations are append-only';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_contract_terminations_append_only_update
                BEFORE UPDATE ON payroll_contract_terminations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll contract terminations are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_contract_terminations_append_only_delete
                BEFORE DELETE ON payroll_contract_terminations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll contract terminations are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('payroll_contract_terminations');
    }
};
