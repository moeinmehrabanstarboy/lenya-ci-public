<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_time_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('period_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('entry_type', 16);
            $table->date('entry_date');
            $table->unsignedSmallInteger('minutes');
            $table->string('leave_type', 24)->nullable();
            $table->boolean('is_paid')->nullable();
            $table->string('status', 16)->default('submitted');
            $table->string('source', 16)->default('manual');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'pay_time_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'period_id'], 'pay_time_period_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_periods')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'employee_id'], 'pay_time_employee_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_employees')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'pay_time_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'pay_time_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'pay_time_idempotency_unique');
            $table->unique(['tenant_id', 'workspace_id', 'employee_id', 'entry_date', 'entry_type'], 'pay_time_employee_date_type_unique');
            $table->index(['tenant_id', 'workspace_id', 'period_id', 'branch_id', 'entry_date'], 'pay_time_period_branch_date_index');
            $table->index(['tenant_id', 'workspace_id', 'employee_id', 'entry_date', 'entry_type'], 'pay_time_employee_date_type_index');
            $table->index(['tenant_id', 'workspace_id', 'status', 'entry_type'], 'pay_time_status_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_time_entries');
    }
};
