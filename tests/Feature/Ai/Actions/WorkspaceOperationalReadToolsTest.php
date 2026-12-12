<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\ActionsToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkspaceOperationalReadToolsTest extends TestCase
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

    public function test_inventory_tax_and_payroll_reads_use_the_active_workspace_scope(): void
    {
        [, , $workspace, $context] = $this->createBusinessContext();
        $registry = app(ToolRegistry::class);

        $available = array_column($registry->availableTo($context), 'key');

        foreach ([
            'store.inventory.read',
            'operations.inventory.read',
            'workspace.tax.submissions.read',
            'workspace.payroll.runs.read',
            'workspace.branch.staff.read',
            'workspace.branches.read',
        ] as $key) {
            $this->assertContains($key, $available);
        }

        $storeInventory = $registry->preview('store.inventory.read', [], $context);
        $this->assertSame($workspace->name, $storeInventory['workspace_name']);
        $this->assertSame([], $storeInventory['warehouses']);
        $this->assertSame([], $storeInventory['balances']);
        $this->assertSame(0, $storeInventory['total_stock_lines']);

        $operationsInventory = $registry->preview('operations.inventory.read', [], $context);
        $this->assertSame($workspace->name, $operationsInventory['workspace_name']);
        $this->assertSame([], $operationsInventory['warehouses']);
        $this->assertSame([], $operationsInventory['balances']);

        $taxSubmissions = $registry->preview('workspace.tax.submissions.read', [], $context);
        $this->assertSame($workspace->name, $taxSubmissions['workspace_name']);
        $this->assertSame(0, $taxSubmissions['total']);
        $this->assertSame([], $taxSubmissions['by_status']);
        $this->assertSame([], $taxSubmissions['recent_submissions']);

        $payrollRuns = $registry->preview('workspace.payroll.runs.read', [], $context);
        $this->assertSame($workspace->name, $payrollRuns['workspace_name']);
        $this->assertSame(0, $payrollRuns['total']);
        $this->assertSame([], $payrollRuns['status_counts']);
        $this->assertSame([], $payrollRuns['recent_runs']);
    }

    public function test_workspace_branch_directory_is_scoped_and_excludes_contact_data(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();

        $mainBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی دایرکتوری',
            'code' => 'AIDIR001',
            'province' => 'تهران',
            'city' => 'تهران',
            'phone' => '+982100000000',
            'email' => 'private-branch@example.test',
            'address' => 'Private branch address',
        ]);
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم دایرکتوری',
            'code' => 'AIDIR002',
            'province' => 'البرز',
            'city' => 'کرج',
        ]);

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری جداگانه'],
            ['name' => 'سازمان جداگانه', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($otherWorkspace);
        $otherBranch = app(CreateBranch::class)->execute($otherWorkspace, $owner, [
            'name' => 'شعبه محرمانه فضای دیگر',
            'code' => 'AIDIR003',
        ]);
        $this->workspaceContext->set($workspace);

        $registry = app(ToolRegistry::class);
        $available = array_column($registry->availableTo($context), 'key');
        $this->assertContains('workspace.branches.read', $available);

        $result = $registry->preview('workspace.branches.read', [], $context);

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame($workspace->organization->name, $result['organization_name']);
        $this->assertSame(2, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertSame(
            [$mainBranch->getKey(), $secondBranch->getKey()],
            array_column($result['branches'], 'id'),
        );
        $this->assertNotContains(
            $otherBranch->getKey(),
            array_column($result['branches'], 'id'),
        );
        $this->assertTrue($result['branches'][0]['is_main']);
        $this->assertSame('AIDIR001', $result['branches'][0]['code']);

        foreach ($result['branches'] as $branch) {
            $this->assertArrayNotHasKey('phone', $branch);
            $this->assertArrayNotHasKey('email', $branch);
            $this->assertArrayNotHasKey('address', $branch);
            $this->assertArrayNotHasKey('postal_code', $branch);
        }

        $outsider = User::factory()->create();
        $untrustedContext = $context;
        $untrustedContext['user'] = $outsider;

        $this->expectException(AuthorizationException::class);
        $registry->preview('workspace.branches.read', [], $untrustedContext);
    }

    public function test_branch_staff_read_uses_existing_branch_authorization_and_excludes_private_fields(): void
    {
        [$owner, $tenant, $workspace, $ownerContext] = $this->createBusinessContext();

        $firstBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه کارکنان مجاز',
            'code' => 'AISTAFF1',
        ]);
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از دسترس',
            'code' => 'AISTAFF2',
        ]);

        $staff = User::factory()->create(['name' => 'کارمند آزمایشی']);
        $tenant->users()->attach($staff->getKey(), ['role' => 'member']);
        $workspace->users()->attach($staff->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $firstBranch->getKey(),
            'user_id' => $staff->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $registry = app(ToolRegistry::class);
        $ownerResult = $registry->preview(
            'workspace.branch.staff.read',
            ['branch_id' => (int) $firstBranch->getKey()],
            $ownerContext,
        );

        $this->assertSame($workspace->name, $ownerResult['workspace_name']);
        $this->assertSame($firstBranch->name, $ownerResult['branch_name']);
        $this->assertSame(1, $ownerResult['total']);
        $this->assertFalse($ownerResult['truncated']);
        $this->assertSame([
            'name' => 'کارمند آزمایشی',
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
        ], $ownerResult['members'][0]);
        $this->assertArrayNotHasKey('email', $ownerResult['members'][0]);
        $this->assertArrayNotHasKey('user_id', $ownerResult['members'][0]);

        $staffContext = $ownerContext;
        $staffContext['user'] = $staff;
        $staffContext['request_id'] = 'test-branch-staff-member-scope';

        $ownBranchResult = $registry->preview(
            'workspace.branch.staff.read',
            ['branch_id' => (int) $firstBranch->getKey()],
            $staffContext,
        );
        $this->assertSame(1, $ownBranchResult['total']);

        try {
            $registry->preview(
                'workspace.branch.staff.read',
                ['branch_id' => (int) $secondBranch->getKey()],
                $staffContext,
            );
            $this->fail('A branch employee must not read another branch roster.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_provider_fails_closed_without_trusted_workspace_conversation_scope(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $provider = app(ActionsToolProvider::class);

        $withoutScope = $context;
        unset($withoutScope['conversation_scope']);
        $this->assertSame([], $provider->definitions($withoutScope));

        $outsider = User::factory()->create();
        $untrustedContext = $context;
        $untrustedContext['user'] = $outsider;

        $this->assertSame([], $provider->definitions($untrustedContext));

        $this->expectException(AuthorizationException::class);

        app(ToolRegistry::class)->preview(
            'store.inventory.read',
            [],
            $untrustedContext,
        );
    }

    public function test_tax_submission_read_respects_active_branch_memberships(): void
    {
        [$owner, $tenant, $workspace, $ownerContext] = $this->createBusinessContext();

        $firstBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مالیاتی یک',
            'code' => 'AITAX1',
        ]);
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مالیاتی دو',
            'code' => 'AITAX2',
        ]);

        $firstSubmissionId = $this->insertTaxSubmission(
            $tenant,
            $workspace,
            $firstBranch,
            $owner,
            'branch-one',
        );
        $this->insertTaxSubmission(
            $tenant,
            $workspace,
            $secondBranch,
            $owner,
            'branch-two',
        );

        $reader = User::factory()->create();
        $roleKey = 'tax-reader-'.$reader->getKey();

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'Tax status reader',
            'permissions' => json_encode(['tax_invoices.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);

        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $firstBranch->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'member',
            'status' => 'active',
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $readerContext = $ownerContext;
        $readerContext['user'] = $reader;
        $readerContext['request_id'] = 'test-tax-branch-read';
        $this->workspaceContext->set($workspace);

        $readerResult = app(ToolRegistry::class)->preview(
            'workspace.tax.submissions.read',
            [],
            $readerContext,
        );
        $this->assertSame(1, $readerResult['total']);
        $this->assertSame($firstSubmissionId, $readerResult['recent_submissions'][0]['id']);
        $this->assertArrayNotHasKey('invoice_uid', $readerResult['recent_submissions'][0]);
        $this->assertArrayNotHasKey('payload_ciphertext', $readerResult['recent_submissions'][0]);

        $ownerResult = app(ToolRegistry::class)->preview(
            'workspace.tax.submissions.read',
            [],
            $ownerContext,
        );
        $this->assertSame(2, $ownerResult['total']);
    }

    private function insertTaxSubmission(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        User $creator,
        string $suffix,
    ): int {
        $id = DB::table('tax_invoice_outbox')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'source_type' => 'sale_order',
            'source_id' => 9000 + strlen($suffix),
            'invoice_uid' => (string) Str::uuid(),
            'idempotency_key' => 'ai-tax-read-'.$suffix,
            'payload_ciphertext' => 'encrypted-test-payload',
            'payload_hash' => hash('sha256', 'payload-'.$suffix),
            'status' => 'queued',
            'provider_key' => 'moadian',
            'attempts' => 0,
            'created_by' => $creator->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) $id;
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>} */
    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری ابزارهای خواندنی'],
            [
                'name' => 'سازمان ابزارهای خواندنی',
                'business_type' => 'retail',
            ],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'request_id' => 'test-operational-read-tools',
                'conversation_scope' => 'workspace',
            ],
        ];
    }
}
