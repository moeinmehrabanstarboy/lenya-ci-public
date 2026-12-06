<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'payroll_contract_revisions_append_only_update';

    private const DELETE_TRIGGER = 'payroll_contract_revisions_append_only_delete';

    public function up(): void
    {
        Schema::create('payroll_contract_revisions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('previous_contract_id');
            $table->unsignedBigInteger('replacement_contract_id');
            $table->date('effective_on');
            $table->string('reason', 500);
            $table->json('before_snapshot');
            $table->json('after_snapshot');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'pay_contract_revision_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'employee_id'], 'pay_contract_revision_employee_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_employees')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'previous_contract_id'], 'pay_contract_revision_previous_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_contracts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'replacement_contract_id'], 'pay_contract_revision_replacement_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_contracts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'replacement_contract_id'], 'pay_contract_revision_replacement_unique');
            $table->index(['tenant_id', 'workspace_id', 'employee_id', 'effective_on'], 'pay_contract_revision_employee_date_index');
            $table->index(['tenant_id', 'workspace_id', 'previous_contract_id'], 'pay_contract_revision_previous_index');
        });

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_contract_revisions_append_only_update
                BEFORE UPDATE ON payroll_contract_revisions
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll contract revisions are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_contract_revisions_append_only_delete
                BEFORE DELETE ON payroll_contract_revisions
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll contract revisions are append-only';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_contract_revisions_append_only_update
                BEFORE UPDATE ON payroll_contract_revisions
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll contract revisions are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_contract_revisions_append_only_delete
                BEFORE DELETE ON payroll_contract_revisions
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll contract revisions are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('payroll_contract_revisions');
    }
};
