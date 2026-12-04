<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_employees', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('cost_center_id')->nullable();
            $table->string('employee_code', 48);
            $table->string('full_name', 180);
            $table->text('national_id')->nullable();
            $table->char('national_id_fingerprint', 64)->nullable();
            $table->text('mobile_phone')->nullable();
            $table->text('work_email')->nullable();
            $table->date('birth_date')->nullable();
            $table->date('hired_at');
            $table->date('terminated_at')->nullable();
            $table->string('employment_status', 20)->default('active');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'pay_emp_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'pay_emp_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'cost_center_id'], 'pay_emp_cost_center_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('cost_centers')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'pay_emp_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'employee_code'], 'pay_emp_code_unique');
            $table->unique(['tenant_id', 'workspace_id', 'national_id_fingerprint'], 'pay_emp_national_fingerprint_unique');
            $table->index(['tenant_id', 'workspace_id', 'employment_status'], 'pay_emp_status_index');
            $table->index(['tenant_id', 'workspace_id', 'branch_id'], 'pay_emp_branch_index');
        });

        Schema::create('payroll_contracts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('cost_center_id')->nullable();
            $table->string('contract_number', 64);
            $table->string('employment_type', 24);
            $table->string('job_title', 140);
            $table->string('department_name', 140)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('pay_frequency', 16)->default('monthly');
            $table->decimal('base_salary', 20, 4);
            $table->char('currency', 3);
            $table->decimal('weekly_working_hours', 8, 4)->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'pay_contract_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'employee_id'], 'pay_contract_employee_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_employees')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'pay_contract_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'cost_center_id'], 'pay_contract_cost_center_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('cost_centers')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'pay_contract_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'contract_number'], 'pay_contract_number_unique');
            $table->index(['tenant_id', 'workspace_id', 'employee_id', 'starts_on'], 'pay_contract_employee_date_index');
            $table->index(['tenant_id', 'workspace_id', 'status', 'starts_on', 'ends_on'], 'pay_contract_status_date_index');
        });

        Schema::create('payroll_rule_sets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('rule_type', 32);
            $table->string('version', 40);
            $table->string('name', 160);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('source_authority', 160)->nullable();
            $table->string('source_reference', 160)->nullable();
            $table->text('source_url')->nullable();
            $table->date('source_document_date')->nullable();
            $table->json('rules');
            $table->string('status', 16)->default('draft');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'pay_rules_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'pay_rules_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'rule_type', 'version'], 'pay_rules_version_unique');
            $table->index(['tenant_id', 'workspace_id', 'rule_type', 'status', 'effective_from'], 'pay_rules_effective_index');
        });

        Schema::create('payroll_periods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('period_code', 40);
            $table->string('title', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('payable_on')->nullable();
            $table->string('status', 16)->default('draft');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('locked_by')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'pay_period_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('locked_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'pay_period_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'period_code'], 'pay_period_code_unique');
            $table->unique(['tenant_id', 'workspace_id', 'starts_on', 'ends_on'], 'pay_period_dates_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'starts_on'], 'pay_period_status_date_index');
        });

        Schema::create('payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('period_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->string('status', 16)->default('draft');
            $table->char('currency', 3);
            $table->unsignedInteger('employee_count')->default(0);
            $table->decimal('gross_total', 20, 4)->default(0);
            $table->decimal('deduction_total', 20, 4)->default(0);
            $table->decimal('tax_total', 20, 4)->default(0);
            $table->decimal('employee_insurance_total', 20, 4)->default(0);
            $table->decimal('employer_insurance_total', 20, 4)->default(0);
            $table->decimal('net_total', 20, 4)->default(0);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->char('calculation_hash', 64)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('idempotency_hash', 64);
            $table->unsignedBigInteger('generated_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('locked_by')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'pay_run_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'period_id'], 'pay_run_period_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_periods')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'pay_run_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'pay_run_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('generated_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('locked_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'pay_run_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'pay_run_idempotency_unique');
            $table->unique(['tenant_id', 'workspace_id', 'period_id', 'branch_id', 'revision'], 'pay_run_revision_unique');
            $table->index(['tenant_id', 'workspace_id', 'period_id', 'status'], 'pay_run_period_status_index');
        });

        Schema::create('payroll_slips', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('run_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('cost_center_id')->nullable();
            $table->char('currency', 3);
            $table->decimal('gross_amount', 20, 4);
            $table->decimal('deduction_amount', 20, 4);
            $table->decimal('tax_amount', 20, 4);
            $table->decimal('employee_insurance_amount', 20, 4);
            $table->decimal('employer_insurance_amount', 20, 4);
            $table->decimal('net_amount', 20, 4);
            $table->string('status', 16)->default('draft');
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'pay_slip_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'run_id'], 'pay_slip_run_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_runs')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'employee_id'], 'pay_slip_employee_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_employees')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'contract_id'], 'pay_slip_contract_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_contracts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'pay_slip_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'cost_center_id'], 'pay_slip_cost_center_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('cost_centers')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'pay_slip_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'run_id', 'employee_id'], 'pay_slip_employee_run_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'cost_center_id'], 'pay_slip_cost_scope_index');
        });

        Schema::create('payroll_slip_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('slip_id');
            $table->string('component_code', 48);
            $table->string('line_type', 24);
            $table->string('description', 180);
            $table->decimal('quantity', 20, 4)->default(1);
            $table->decimal('unit_rate', 20, 4)->default(0);
            $table->decimal('amount', 20, 4);
            $table->boolean('is_taxable')->default(false);
            $table->boolean('is_insurable')->default(false);
            $table->boolean('is_employer_cost')->default(false);
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'slip_id'], 'pay_line_slip_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_slips')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'slip_id', 'display_order'], 'pay_line_slip_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_slip_lines');
        Schema::dropIfExists('payroll_slips');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('payroll_periods');
        Schema::dropIfExists('payroll_rule_sets');
        Schema::dropIfExists('payroll_contracts');
        Schema::dropIfExists('payroll_employees');
    }
};
