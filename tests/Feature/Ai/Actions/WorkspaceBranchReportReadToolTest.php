<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\VerticalOperationsReadToolProvider;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WorkspaceBranchReportReadToolTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_workspace_owner_can_read_bounded_branch_report_with_financial_aggregates(): void
    {
        [$owner, $tenant, $workspace, $first, $second, $context] = $this->createBusinessContext();

        $keys = array_column(app(VerticalOperationsReadToolProvider::class)->definitions($context), 'key');
        $this->assertContains('workspace.branch.reports.read', $keys);

        $result = app(VerticalOperationsReadToolProvider::class)->preview('workspace.branch.reports.read', [
            'from' => today()->subDays(30)->toDateString(),
            'to' => today()->toDateString(),
        ], $context);

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame('سازمان گزارش شعب', $result['organization_name']);
        $this->assertSame(2, $result['total_branches']);
        $this->assertSame(2, $result['active_branches']);
        $this->assertSame(2, $result['branches_returned']);
        $this->assertFalse($result['truncated']);
        $this->assertEqualsCanonicalizing(
            ['شعبه اول', 'شعبه دوم'],
            array_column($result['branches'], 'name'),
        );
        $this->assertArrayHasKey('sales_by_currency', $result);
        $this->assertArrayHasKey('financial_by_currency', $result);
        $this->assertArrayNotHasKey('id', $result['branches'][0]);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'tenant_id',
            'workspace_id',
            'branch_id',
            'user_id',
            'phone',
            'email',
            'address',
            'postal_code',
            'created_by',
            'approved_by',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
    }

    public function test_branch_manager_only_receives_the_assigned_branch_and_no_financial_amounts(): void
    {
        [$owner, $tenant, $workspace, $first, $second] = $this->createBusinessContext();
        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $first,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        $context = $this->trustedContext($manager, $tenant, $workspace);
        $keys = array_column(app(VerticalOperationsReadToolProvider::class)->definitions($context), 'key');
        $this->assertContains('workspace.branch.reports.read', $keys);

        $result = app(VerticalOperationsReadToolProvider::class)->preview('workspace.branch.reports.read', [], $context);

        $this->assertSame(1, $result['total_branches']);
        $this->assertSame(['شعبه اول'], array_column($result['branches'], 'name'));
        $this->assertArrayNotHasKey('sales_by_currency', $result);
        $this->assertArrayNotHasKey('financial_by_currency', $result);
        $this->assertArrayNotHasKey('sales_by_currency', $result['branches'][0]);
        $this->assertArrayNotHasKey('financial_by_currency', $result['branches'][0]);
    }

    public function test_organization_manager_can_read_all_branches_in_the_organization(): void
    {
        [$owner, $tenant, $workspace, $first, $second] = $this->createBusinessContext();
        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $first,
            $owner,
            (int) $manager->getKey(),
            'organization_manager',
        );

        $context = $this->trustedContext($manager, $tenant, $workspace);
        $provider = app(VerticalOperationsReadToolProvider::class);
        $keys = array_column($provider->definitions($context), 'key');
        $this->assertContains('workspace.branch.reports.read', $keys);

        $result = $provider->preview('workspace.branch.reports.read', [], $context);

        $this->assertSame(2, $result['total_branches']);
        $this->assertEqualsCanonicalizing(
            ['شعبه اول', 'شعبه دوم'],
            array_column($result['branches'], 'name'),
        );
        $this->assertArrayNotHasKey('sales_by_currency', $result);
        $this->assertArrayNotHasKey('financial_by_currency', $result);
    }

    public function test_workspace_member_without_report_or_branch_manager_access_does_not_receive_tool(): void
    {
        [, $tenant, $workspace, , ,] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $context = $this->trustedContext($member, $tenant, $workspace);

        $keys = array_column(app(VerticalOperationsReadToolProvider::class)->definitions($context), 'key');
        $this->assertNotContains('workspace.branch.reports.read', $keys);

        $this->expectException(AuthorizationException::class);
        app(VerticalOperationsReadToolProvider::class)->preview('workspace.branch.reports.read', [], $context);
    }

    public function test_branch_report_rejects_reversed_invalid_and_overlong_date_ranges(): void
    {
        [, , , , , $context] = $this->createBusinessContext();
        $tool = app(VerticalOperationsReadToolProvider::class);

        foreach ([
            ['from' => today()->toDateString(), 'to' => today()->subDay()->toDateString()],
            ['from' => '2026-2-01', 'to' => today()->toDateString()],
            ['from' => today()->subDays(93)->toDateString(), 'to' => today()->toDateString()],
        ] as $filters) {
            try {
                $tool->preview('workspace.branch.reports.read', $filters, $context);
                $this->fail('Invalid or overlong branch report ranges must be rejected.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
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
            ['name' => 'فضای گزارش شعب'],
            ['name' => 'سازمان گزارش شعب', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($workspace);

        $createBranch = app(CreateBranch::class);
        $first = $createBranch->execute($workspace, $owner, [
            'name' => 'شعبه اول',
            'code' => 'REPORT-FIRST',
            'is_main' => true,
            'status' => 'active',
        ]);
        $second = $createBranch->execute($workspace, $owner, [
            'name' => 'شعبه دوم',
            'code' => 'REPORT-SECOND',
            'is_main' => false,
            'status' => 'active',
        ]);

        return [
            $owner,
            $tenant,
            $workspace,
            $first,
            $second,
            $this->trustedContext($owner, $tenant, $workspace),
        ];
    }

    private function trustedContext(User $user, $tenant, $workspace): array
    {
        return [
            'request_id' => (string) Str::uuid(),
            'user' => $user,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];
    }
}
