<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\SharedOperationsActionToolProvider;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SharedOperationsActionToolProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_party_unit_and_product_creation_require_the_approved_action_lifecycle(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری ابزارهای عملیات'],
            [
                'name' => 'سازمان ابزارهای عملیات',
                'business_type' => 'retail',
            ],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $context = [
            'request_id' => 'operations-action-provider-test',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];

        $provider = app(SharedOperationsActionToolProvider::class);
        $keys = array_column($provider->definitions($context), 'key');

        $this->assertSame([
            'operations.party.create',
            'operations.category.create',
            'operations.warehouse.create',
            'operations.unit.create',
            'operations.product.create',
        ], $keys);

        $partyArguments = [
            'name' => 'تأمین‌کننده آزمایشی',
            'type' => 'supplier',
        ];

        $partyAction = app(ActionLifecycleService::class)->createPreview(
            'operations.party.create',
            $partyArguments,
            'operations-party-create-0001',
            $context,
        );

        $this->assertDatabaseMissing('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $partyArguments['name'],
        ]);

        app(ActionLifecycleService::class)->approve(
            (string) $partyAction->public_id,
            (string) $partyAction->snapshot_hash,
            $context,
        );
        $completedParty = app(ActionLifecycleService::class)->execute(
            (string) $partyAction->public_id,
            (string) $partyAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedParty->status);
        $this->assertDatabaseHas('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $partyArguments['name'],
            'type' => 'supplier',
        ]);

        $unitArguments = [
            'name' => 'واحد سفارشی هوش مصنوعی',
            'category' => 'custom',
            'symbol' => 'ai-unit-test',
        ];

        $unitAction = app(ActionLifecycleService::class)->createPreview(
            'operations.unit.create',
            $unitArguments,
            'operations-unit-create-0001',
            $context,
        );
        app(ActionLifecycleService::class)->approve(
            (string) $unitAction->public_id,
            (string) $unitAction->snapshot_hash,
            $context,
        );
        $completedUnit = app(ActionLifecycleService::class)->execute(
            (string) $unitAction->public_id,
            (string) $unitAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedUnit->status);
        $this->assertDatabaseHas('operations_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $unitArguments['name'],
        ]);

        $categoryArguments = ['name' => 'دسته‌بندی آزمایشی'];
        $categoryAction = app(ActionLifecycleService::class)->createPreview(
            'operations.category.create',
            $categoryArguments,
            'operations-category-create-0001',
            $context,
        );
        app(ActionLifecycleService::class)->approve(
            (string) $categoryAction->public_id,
            (string) $categoryAction->snapshot_hash,
            $context,
        );
        $completedCategory = app(ActionLifecycleService::class)->execute(
            (string) $categoryAction->public_id,
            (string) $categoryAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedCategory->status);
        $this->assertDatabaseHas('operations_categories', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $categoryArguments['name'],
        ]);

        $warehouseArguments = ['name' => 'انبار آزمایشی دستیار'];
        $warehouseAction = app(ActionLifecycleService::class)->createPreview(
            'operations.warehouse.create',
            $warehouseArguments,
            'operations-warehouse-create-0001',
            $context,
        );
        app(ActionLifecycleService::class)->approve(
            (string) $warehouseAction->public_id,
            (string) $warehouseAction->snapshot_hash,
            $context,
        );
        $completedWarehouse = app(ActionLifecycleService::class)->execute(
            (string) $warehouseAction->public_id,
            (string) $warehouseAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedWarehouse->status);
        $this->assertDatabaseHas('operations_warehouses', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $warehouseArguments['name'],
        ]);

        $productArguments = [
            'name' => 'کالای آزمایشی دستیار',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ];

        $productAction = app(ActionLifecycleService::class)->createPreview(
            'operations.product.create',
            $productArguments,
            'operations-product-create-0001',
            $context,
        );
        app(ActionLifecycleService::class)->approve(
            (string) $productAction->public_id,
            (string) $productAction->snapshot_hash,
            $context,
        );
        $completedProduct = app(ActionLifecycleService::class)->execute(
            (string) $productAction->public_id,
            (string) $productAction->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completedProduct->status);
        $this->assertDatabaseHas('operations_products', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => $productArguments['name'],
            'type' => 'product',
        ]);
    }

    public function test_shared_operations_actions_are_not_available_without_operations_manage_permission(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری کنترل مجوز'],
            [
                'name' => 'سازمان کنترل مجوز',
                'business_type' => 'retail',
            ],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $context = [
            'request_id' => 'operations-action-permission-test',
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];

        $available = app(\App\Ai\Actions\ToolRegistry::class)->availableTo($context);
        $keys = array_column($available, 'key');

        $this->assertNotContains('operations.party.create', $keys);
        $this->assertNotContains('operations.unit.create', $keys);
        $this->assertNotContains('operations.product.create', $keys);
    }
}
