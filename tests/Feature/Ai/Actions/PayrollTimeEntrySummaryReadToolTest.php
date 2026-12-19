<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\PayrollEmployee;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\WorkspaceRole;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Payroll\PayrollTimeEntryService;
use App\Services\Workspaces\CreateBranch;
use App\Support\Operations\Decimal;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PayrollTimeEntrySummaryReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_payroll_time_entry_summary_returns_aggregates_without_employee_rows(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('workspace.payroll.time.entries.summary.read', $keys);

        $result = app(ToolRegistry::class)->preview(
            'workspace.payroll.time.entries.summary.read',
            [],
            $context,
        );

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(0, $result['sampled_entries']);
        $this->assertFalse($result['truncated']);
        $this->assertSame([], $result['by_type']);
        $this->assertSame([], $result['by_status']);
        $this->assertArrayNotHasKey('employees', $result);
        $this->assertArrayNotHasKey('entries', $result);
        $this->assertArrayNotHasKey('employee_name', $result);
    }

    public function test_payroll_time_entry_details_are_branch_scoped_and_exclude_private_notes_and_ids(): void
    {
        [$owner, $tenant, $workspace, $ownerContext] = $this->createBusinessContext();
        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز کارکرد',
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از دسترس',
            'status' => 'active',
        ]);

        $period = PayrollPeriod::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_code' => 'TIME-READ-2026-01',
            'title' => 'دوره آزمایشی کارکرد',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-31',
            'pay_frequency' => 'monthly',
            'payable_on' => '2026-02-05',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $createEmployee = function (int $branchId, string $code, string $name, string $nationalId) use ($tenant, $workspace, $owner): PayrollEmployee {
            return PayrollEmployee::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId,
                'cost_center_id' => null,
                'employee_code' => $code,
                'full_name' => $name,
                'national_id' => $nationalId,
                'mobile_phone' => '+989120000001',
                'work_email' => $code.'@example.test',
                'birth_date' => '1990-04-12',
                'hired_at' => '2025-01-15',
                'terminated_at' => null,
                'employment_status' => 'active',
                'created_by' => $owner->getKey(),
            ]);
        };
        $employeeA = $createEmployee((int) $branchA->getKey(), 'EMP-BRANCH-A', 'کارمند شعبه مجاز', '1234567890');
        $employeeB = $createEmployee((int) $branchB->getKey(), 'EMP-BRANCH-B', 'کارمند شعبه دیگر', '1234567891');

        $timeEntries = app(PayrollTimeEntryService::class);
        $timeEntries->create($workspace, $owner, [
            'period_id' => (int) $period->getKey(),
            'employee_id' => (int) $employeeA->getKey(),
            'entry_type' => 'attendance',
            'entry_date' => '2026-01-12',
            'minutes' => 480,
            'note' => 'PRIVATE_ENTRY_NOTE_SHOULD_NOT_LEAK',
            'idempotency_key' => 'flame-time-entry-read-branch-a',
        ]);
        $timeEntries->create($workspace, $owner, [
            'period_id' => (int) $period->getKey(),
            'employee_id' => (int) $employeeB->getKey(),
            'entry_type' => 'overtime',
            'entry_date' => '2026-01-13',
            'minutes' => 60,
            'note' => 'PRIVATE_BRANCH_B_NOTE',
            'idempotency_key' => 'flame-time-entry-read-branch-b',
        ]);

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'payroll-time-entry-reader',
            'name' => 'مشاهده‌گر کارکرد شعبه',
            'permissions' => ['payroll.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'payroll-time-entry-reader',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchA->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $readerContext = [...$ownerContext, 'user' => $reader];
        $keys = array_column(app(ToolRegistry::class)->availableTo($readerContext), 'key');
        $this->assertContains('workspace.payroll.time.entries.read', $keys);
        $result = app(ToolRegistry::class)->preview('workspace.payroll.time.entries.read', [], $readerContext);

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(1, $result['sampled_entries']);
        $this->assertFalse($result['truncated']);
        $this->assertCount(1, $result['entries']);
        $entry = $result['entries'][0];
        $this->assertSame('EMP-BRANCH-A', $entry['employee_code']);
        $this->assertSame('کارمند شعبه مجاز', $entry['employee_name']);
        $this->assertSame('شعبه مجاز کارکرد', $entry['branch_name']);
        $this->assertSame('attendance', $entry['entry_type']);
        $this->assertSame('2026-01-12', $entry['entry_date']);
        $this->assertSame(480, $entry['minutes']);
        $this->assertSame('not_applicable', $entry['leave_pay_status']);
        $this->assertSame('submitted', $entry['status']);
        $this->assertSame('manual', $entry['source']);

        foreach (['id', 'employee_id', 'period_id', 'branch_id', 'note', 'review_note'] as $field) {
            $this->assertArrayNotHasKey($field, $entry);
        }
        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['EMP-BRANCH-B', 'کارمند شعبه دیگر', 'PRIVATE_ENTRY_NOTE_SHOULD_NOT_LEAK', 'PRIVATE_BRANCH_B_NOTE'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $encoded);
        }
    }

    public function test_payroll_run_amounts_are_returned_only_with_compensation_permission_and_branch_scope(): void
    {
        [$owner, $tenant, $workspace, $ownerContext] = $this->createBusinessContext();

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه گزارش حقوق آزمایشی',
            'status' => 'active',
        ]);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency']);
        $currency = strtoupper((string) ($organization->currency ?? 'USD')) ?: 'USD';

        $period = PayrollPeriod::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_code' => 'RUN-READ-2026-01',
            'title' => 'دوره آزمایشی گزارش حقوق',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-31',
            'pay_frequency' => 'monthly',
            'payable_on' => '2026-02-05',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        PayrollRun::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_id' => $period->getKey(),
            'tax_rule_set_id' => null,
            'insurance_rule_set_id' => null,
            'branch_id' => $branch->getKey(),
            'run_scope_key' => 'branch:'.$branch->getKey().':'.$currency,
            'revision' => 1,
            'status' => 'approved',
            'currency' => $currency,
            'employee_count' => 1,
            'gross_total' => '99887766.0000',
            'deduction_total' => '112233.0000',
            'tax_total' => '223344.0000',
            'employee_insurance_total' => '334455.0000',
            'employer_insurance_total' => '445566.0000',
            'net_total' => '99118988.0000',
            'journal_entry_id' => null,
            'calculation_hash' => hash('sha256', 'payroll-run-read-test'),
            'idempotency_key' => 'payroll-run-read-test-0001',
            'idempotency_hash' => hash('sha256', 'payroll-run-read-test-0001'),
            'generated_by' => $owner->getKey(),
            'approved_by' => $owner->getKey(),
            'approved_at' => now(),
        ]);

        $periodResult = app(ToolRegistry::class)->preview(
            'workspace.payroll.periods.read',
            [],
            $ownerContext,
        );
        $this->assertSame(1, $periodResult['total']);
        $this->assertSame('RUN-READ-2026-01', $periodResult['periods'][0]['period_code']);
        $this->assertSame(1, $periodResult['periods'][0]['runs_count']);
        $this->assertSame('draft', $periodResult['periods'][0]['status']);

        $ownerResult = app(ToolRegistry::class)->preview(
            'workspace.payroll.runs.read',
            [],
            $ownerContext,
        );

        $this->assertSame(1, $ownerResult['total']);
        $this->assertSame($currency, $ownerResult['recent_runs'][0]['currency']);
        $this->assertSame(0, Decimal::compare($ownerResult['recent_runs'][0]['financial_totals']['gross_total'], '99887766.0000'));
        $this->assertSame(0, Decimal::compare($ownerResult['recent_runs'][0]['financial_totals']['net_total'], '99118988.0000'));

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'payroll-run-status-reader',
            'name' => 'مشاهده‌گر وضعیت حقوق',
            'permissions' => ['payroll.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'payroll-run-status-reader',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $readerContext = [...$ownerContext, 'user' => $reader];
        $readerKeys = array_column(app(ToolRegistry::class)->availableTo($readerContext), 'key');
        $this->assertContains('workspace.payroll.runs.read', $readerKeys);

        $readerPeriods = app(ToolRegistry::class)->preview(
            'workspace.payroll.periods.read',
            [],
            $readerContext,
        );
        $this->assertSame(1, $readerPeriods['total']);
        $this->assertSame(1, $readerPeriods['periods'][0]['runs_count']);

        $readerResult = app(ToolRegistry::class)->preview(
            'workspace.payroll.runs.read',
            [],
            $readerContext,
        );

        $this->assertSame(1, $readerResult['total']);
        $this->assertSame('approved', $readerResult['recent_runs'][0]['status']);
        $this->assertArrayNotHasKey('financial_totals', $readerResult['recent_runs'][0]);
        $this->assertStringNotContainsString(
            '99887766.0000',
            json_encode($readerResult, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
    }

    public function test_member_without_payroll_view_cannot_read_time_entry_summary(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $context['user'] = $member;
        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertNotContains('workspace.payroll.periods.read', $keys);

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview(
            'workspace.payroll.periods.read',
            [],
            $context,
        );
    }

    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری خلاصه کارکرد', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان خلاصه کارکرد', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'request_id' => 'payroll-time-entry-summary-test',
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
            ],
        ];
    }
}
