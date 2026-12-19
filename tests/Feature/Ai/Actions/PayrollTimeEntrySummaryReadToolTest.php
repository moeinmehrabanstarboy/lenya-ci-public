<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\WorkspaceRole;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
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
