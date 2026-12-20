<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\CostCenter;
use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateCostCenter;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WorkspaceCostCenterToolProviderTest extends TestCase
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

    public function test_cost_center_directory_and_approved_create_and_status_actions_use_domain_services(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext();
        $existing = app(CreateCostCenter::class)->execute(
            $workspace,
            $owner,
            'مرکز هزینه موجود',
            $branch->getKey(),
        );

        $this->assertDatabaseHas('cost_centers', [
            'id' => $existing->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'name' => 'مرکز هزینه موجود',
            'is_active' => true,
        ]);
        $this->assertSame('مرکز هزینه موجود', $existing->name);

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');
        $this->assertContains('finance.cost_centers.read', $keys);
        $this->assertContains('finance.cost_center.create', $keys);
        $this->assertContains('finance.cost_center.status.set', $keys);
        $this->assertContains('finance.cost_center.update', $keys);

        $unfilteredDirectory = $registry->preview('finance.cost_centers.read', [], $context);
        $this->assertSame(1, $unfilteredDirectory['total'], 'The owner must see the workspace/branch cost-center row without optional filters.');

        $searchedDirectory = $registry->preview('finance.cost_centers.read', [
            'search' => $existing->name,
        ], $context);
        $this->assertSame(1, $searchedDirectory['total'], 'The cost-center name filter must match the persisted name.');

        $activeDirectory = $registry->preview('finance.cost_centers.read', [
            'is_active' => true,
        ], $context);
        $this->assertSame(1, $activeDirectory['total'], 'The active-only filter must retain active cost centers.');

        $directory = $registry->preview('finance.cost_centers.read', [
            'search' => 'مرکز هزینه موجود',
            'is_active' => true,
        ], $context);
        $this->assertSame(1, $directory['total']);
        $this->assertSame($existing->code, $directory['cost_centers'][0]['code']);
        $this->assertSame($branch->name, $directory['cost_centers'][0]['branch_name']);
        $this->assertGreaterThan(0, $directory['cost_centers'][0]['selector_id']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $directory['cost_centers'][0]['expected_revision']);

        $encodedDirectory = json_encode($directory, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['tenant_id', 'workspace_id', 'branch_id', 'created_by'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encodedDirectory);
        }

        $actions = app(ActionLifecycleService::class);
        $createPreview = $actions->createPreview(
            'finance.cost_center.create',
            ['name' => 'مرکز هزینه تازه', 'branch_id' => $branch->getKey()],
            'cost-center-create-preview-0001',
            $context,
        );
        $this->assertSame('pending_approval', $createPreview->status);
        $this->assertSame(0, CostCenter::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'مرکز هزینه تازه')
            ->count(), 'Preview must not persist a cost center before approval.');

        $actions->approve($createPreview->public_id, $createPreview->snapshot_hash, $context);
        $created = $actions->execute($createPreview->public_id, $createPreview->snapshot_hash, $context);
        $this->assertSame('completed', $created->status);
        $this->assertSame('created', $created->result['status']);
        $this->assertDatabaseHas('cost_centers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'name' => 'مرکز هزینه تازه',
            'is_active' => true,
        ]);

        $fresh = $registry->preview('finance.cost_centers.read', ['search' => 'مرکز هزینه تازه'], $context);
        $center = $fresh['cost_centers'][0];
        $statusPreview = $actions->createPreview(
            'finance.cost_center.status.set',
            [
                'cost_center_id' => $center['selector_id'],
                'expected_revision' => $center['expected_revision'],
                'is_active' => false,
            ],
            'cost-center-status-preview-0001',
            $context,
        );
        $this->assertSame('pending_approval', $statusPreview->status);
        $this->assertDatabaseHas('cost_centers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $center['selector_id'],
            'is_active' => true,
        ]);

        $actions->approve($statusPreview->public_id, $statusPreview->snapshot_hash, $context);
        $statusResult = $actions->execute($statusPreview->public_id, $statusPreview->snapshot_hash, $context);
        $this->assertSame('completed', $statusResult->status);
        $this->assertSame('deactivated', $statusResult->result['status']);
        $this->assertDatabaseHas('cost_centers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $center['selector_id'],
            'is_active' => false,
        ]);

        $afterStatus = $registry->preview('finance.cost_centers.read', [
            'search' => 'مرکز هزینه تازه',
            'is_active' => false,
        ], $context);
        $renameTarget = $afterStatus['cost_centers'][0];
        $renamePreview = $actions->createPreview(
            'finance.cost_center.update',
            [
                'cost_center_id' => $renameTarget['selector_id'],
                'expected_revision' => $renameTarget['expected_revision'],
                'name' => 'مرکز هزینه تازه ـ نام اصلاح‌شده',
            ],
            'cost-center-rename-preview-0001',
            $context,
        );

        $this->assertSame('pending_approval', $renamePreview->status);
        $this->assertDatabaseHas('cost_centers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $renameTarget['selector_id'],
            'name' => 'مرکز هزینه تازه',
            'is_active' => false,
        ]);

        $actions->approve($renamePreview->public_id, $renamePreview->snapshot_hash, $context);
        $renamed = $actions->execute($renamePreview->public_id, $renamePreview->snapshot_hash, $context);
        $this->assertSame('completed', $renamed->status);
        $this->assertSame('updated', $renamed->result['status']);
        $this->assertSame('مرکز هزینه تازه ـ نام اصلاح‌شده', $renamed->result['name']);
        $this->assertSame($created->result['code'], $renamed->result['code']);
        $this->assertSame($branch->name, $renamed->result['branch_name']);
        $this->assertFalse($renamed->result['is_active']);
        $this->assertDatabaseHas('cost_centers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $renameTarget['selector_id'],
            'name' => 'مرکز هزینه تازه ـ نام اصلاح‌شده',
            'is_active' => false,
        ]);

        $auditMetadata = DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.cost_center.renamed')
            ->where('subject_type', 'cost_center')
            ->where('subject_id', $renameTarget['selector_id'])
            ->value('metadata');
        $this->assertIsString($auditMetadata);
        $decodedAuditMetadata = json_decode($auditMetadata, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('مرکز هزینه تازه', $decodedAuditMetadata['name_before']);
        $this->assertSame('مرکز هزینه تازه ـ نام اصلاح‌شده', $decodedAuditMetadata['name_after']);
    }

    public function test_cost_center_status_rejects_a_stale_revision(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext();
        $center = app(CreateCostCenter::class)->execute(
            $workspace,
            $owner,
            'مرکز هزینه نسخه‌دار',
            $branch->getKey(),
        );
        $registry = app(ToolRegistry::class);
        $directory = $registry->preview('finance.cost_centers.read', ['search' => 'نسخه‌دار'], $context);
        $record = $directory['cost_centers'][0];

        DB::table('cost_centers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $center->getKey())
            ->update(['name' => 'مرکز هزینه تغییرکرده', 'updated_at' => now()]);

        $this->expectException(ValidationException::class);
        app(ActionLifecycleService::class)->createPreview(
            'finance.cost_center.status.set',
            [
                'cost_center_id' => $record['selector_id'],
                'expected_revision' => $record['expected_revision'],
                'is_active' => false,
            ],
            'cost-center-stale-preview-0001',
            $context,
        );
    }

    public function test_cost_center_rename_rejects_a_stale_revision(): void
    {
        [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext();
        $center = app(CreateCostCenter::class)->execute(
            $workspace,
            $owner,
            'مرکز هزینه قابل تغییر',
            $branch->getKey(),
        );
        $registry = app(ToolRegistry::class);
        $directory = $registry->preview('finance.cost_centers.read', ['search' => 'قابل تغییر'], $context);
        $record = $directory['cost_centers'][0];

        DB::table('cost_centers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $center->getKey())
            ->update(['name' => 'مرکز هزینه تغییرکرده', 'updated_at' => now()]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(ActionLifecycleService::class)->createPreview(
            'finance.cost_center.update',
            [
                'cost_center_id' => $record['selector_id'],
                'expected_revision' => $record['expected_revision'],
                'name' => 'نام جدید نباید پذیرفته شود',
            ],
            'cost-center-rename-stale-preview-0001',
            $context,
        );
    }

    public function test_cost_center_tools_deny_users_without_tenant_membership(): void
    {
        [$owner, $tenant, $workspace, , $context] = $this->createBusinessContext();
        $outsider = User::factory()->create();
        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview(
            'finance.cost_centers.read',
            [],
            [...$context, 'user' => $outsider],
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
            ['name' => 'فضای مراکز هزینه'],
            ['name' => 'سازمان مراکز هزینه', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($workspace);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مراکز هزینه',
            'code' => 'COST-CENTER',
            'is_main' => true,
        ]);

        return [
            $owner,
            $tenant,
            $workspace,
            $branch,
            [
                'request_id' => (string) Str::uuid(),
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
