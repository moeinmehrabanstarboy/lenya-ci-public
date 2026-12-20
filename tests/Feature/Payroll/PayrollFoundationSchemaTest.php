<?php

namespace Tests\Feature\Payroll;

use App\Models\PayrollContract;
use App\Models\PayrollEmployee;
use App\Models\PayrollSlip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PayrollFoundationSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_payroll_tables_are_scoped_to_tenant_and_workspace(): void
    {
        $tables = [
            'payroll_employees',
            'payroll_contracts',
            'payroll_rule_sets',
            'payroll_periods',
            'payroll_runs',
            'payroll_slips',
            'payroll_slip_lines',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
            $this->assertTrue(
                Schema::hasColumns($table, ['tenant_id', 'workspace_id']),
                $table.' must carry Tenant and Workspace scope',
            );
        }
    }

    public function test_payroll_correction_cancellation_migration_can_be_reapplied_when_fields_already_exist(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('MySQL migration replay runs in the dedicated operations-mysql rollback/reapply job.');
        }

        $migration = require database_path(
            'migrations/2026_12_05_304000_add_payroll_correction_draft_cancellation.php',
        );

        // Fresh migrations already created the fields and foreign key. Re-running
        // this migration must only refresh its guards/triggers, not add duplicate columns.
        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasColumns('payroll_run_corrections', [
            'cancelled_at',
            'cancelled_by',
            'cancel_reason',
        ]));
    }

    public function test_payroll_component_catalogue_is_workspace_scoped_and_preserves_tax_flags(): void
    {
        $this->assertTrue(Schema::hasTable('payroll_components'));
        $this->assertTrue(Schema::hasColumns('payroll_components', [
            'tenant_id',
            'workspace_id',
            'branch_id',
            'code',
            'line_type',
            'default_amount',
            'is_taxable',
            'is_insurable',
            'is_active',
            'created_by',
        ]));

        $this->assertTrue(Schema::hasIndex('payroll_components', ['tenant_id', 'workspace_id', 'code'], 'unique'));
        $this->assertTrue(Schema::hasIndex('payroll_components', 'pay_component_active_type_index'));
    }

    public function test_employee_personal_fields_are_encrypted_and_hidden_by_default(): void
    {
        $employee = new PayrollEmployee;
        $employee->full_name = 'کارمند آزمایشی';
        $employee->birth_date = '1990-01-02';
        $employee->national_id = '0012345678';
        $employee->mobile_phone = '09120000000';
        $employee->work_email = 'employee@example.test';

        $raw = $employee->getAttributes();

        $this->assertNotSame('کارمند آزمایشی', $raw['full_name']);
        $this->assertNotSame('0012345678', $raw['national_id']);
        $this->assertSame('کارمند آزمایشی', $employee->full_name);
        $this->assertNotSame('09120000000', $raw['mobile_phone']);
        $this->assertNotSame('employee@example.test', $raw['work_email']);
        $this->assertSame('0012345678', $employee->national_id);

        $serialized = $employee->toArray();
        foreach (['full_name', 'birth_date', 'national_id', 'mobile_phone', 'work_email'] as $field) {
            $this->assertArrayNotHasKey($field, $serialized, $field.' must not leak through default model serialization');
        }
    }

    public function test_contract_salary_and_payslip_amounts_are_hidden_by_default(): void
    {
        $contract = new PayrollContract;
        $contract->base_salary = '125000000.0000';
        $this->assertArrayNotHasKey('base_salary', $contract->toArray());

        $slip = new PayrollSlip;
        $slip->gross_amount = '125000000.0000';
        $slip->deduction_amount = '5000000.0000';
        $slip->tax_amount = '1000000.0000';
        $slip->employee_insurance_amount = '8750000.0000';
        $slip->employer_insurance_amount = '28750000.0000';
        $slip->net_amount = '110250000.0000';

        $serialized = $slip->toArray();
        foreach ([
            'gross_amount',
            'deduction_amount',
            'tax_amount',
            'employee_insurance_amount',
            'employer_insurance_amount',
            'net_amount',
        ] as $field) {
            $this->assertArrayNotHasKey($field, $serialized, $field.' must not leak through default model serialization');
        }
    }
}
