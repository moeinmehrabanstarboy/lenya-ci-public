<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class StoreVariantActionToolTest extends TestCase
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

    public function test_store_variant_create_update_and_status_require_preview_approval_and_are_idempotent(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $parentProductId = app(SharedOperationsService::class)->storeProduct(
            (int) $workspace->getKey(),
            $owner,
            [
                'idempotency_key' => 'ai-store-variant-parent-0001',
                'name' => 'چای سبز',
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
            ],
        );

        $definitions = app(ToolRegistry::class)->availableTo($context);
        $keys = array_column($definitions, 'key');
        $this->assertContains('store.variant.create', $keys);
        $this->assertContains('store.variant.update', $keys);
        $this->assertContains('store.variant.status.set', $keys);
        $this->assertNotContains('store.variant.delete', $keys);

        $lifecycle = app(ActionLifecycleService::class);
        $createArguments = [
            'parent_product_id' => $parentProductId,
            'name' => 'بسته ۲۵۰ گرمی',
            'barcode' => '6260000000001',
            'attributes' => ['وزن' => '۲۵۰ گرم'],
        ];

        $createPreview = $lifecycle->createPreview(
            'store.variant.create',
            $createArguments,
            'store-variant-create-0001',
            $context,
        );

        $this->assertSame('pending_approval', $createPreview->status);
        $this->assertSame('چای سبز', $createPreview->preview['parent_product']['name']);
        $this->assertSame('بسته ۲۵۰ گرمی', $createPreview->preview['variant']['name']);
        $this->assertDatabaseMissing('operations_products', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'parent_product_id' => $parentProductId,
            'barcode' => $createArguments['barcode'],
        ]);
        $this->assertArrayNotHasKey('balances', $createPreview->preview);
        $this->assertArrayNotHasKey('movements', $createPreview->preview);
        $this->assertArrayNotHasKey('priceLists', $createPreview->preview);

        $lifecycle->approve($createPreview->public_id, $createPreview->snapshot_hash, $context);
        $created = $lifecycle->execute($createPreview->public_id, $createPreview->snapshot_hash, $context);

        $this->assertSame('completed', $created->status);
        $variantId = (int) $created->result['variant_id'];
        $this->assertGreaterThan(0, $variantId);
        $this->assertSame($parentProductId, $created->result['parent_product_id']);
        $this->assertSame('active', $created->result['status']);
        $this->assertSame(1, $created->result['revision']);
        $this->assertSame(['وزن' => '۲۵۰ گرم'], $created->result['attributes']);
        $this->assertArrayNotHasKey('balances', $created->result);
        $this->assertArrayNotHasKey('movements', $created->result);
        $this->assertArrayNotHasKey('priceLists', $created->result);

        $this->assertDatabaseHas('operations_products', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $variantId,
            'parent_product_id' => $parentProductId,
            'barcode' => $createArguments['barcode'],
            'revision' => 1,
            'status' => 'active',
        ]);

        $createdReplay = $lifecycle->execute($createPreview->public_id, $createPreview->snapshot_hash, $context);
        $this->assertSame($variantId, $createdReplay->result['variant_id']);
        $this->assertSame(1, DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('parent_product_id', $parentProductId)
            ->count());

        $updateArguments = [
            'variant_id' => $variantId,
            'expected_revision' => 1,
            'name' => 'بسته ۵۰۰ گرمی',
            'barcode' => '6260000000002',
            'attributes' => [
                'وزن' => '۵۰۰ گرم',
                'بسته‌بندی' => 'پاکتی',
            ],
        ];

        $updatePreview = $lifecycle->createPreview(
            'store.variant.update',
            $updateArguments,
            'store-variant-update-0001',
            $context,
        );

        $this->assertSame('pending_approval', $updatePreview->status);
        $this->assertSame('چای سبز — بسته ۲۵۰ گرمی', $updatePreview->preview['before']['name']);
        $this->assertSame('چای سبز — بسته ۵۰۰ گرمی', $updatePreview->preview['after']['name']);
        $this->assertDatabaseHas('operations_products', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $variantId,
            'barcode' => $createArguments['barcode'],
            'revision' => 1,
            'status' => 'active',
        ]);

        $lifecycle->approve($updatePreview->public_id, $updatePreview->snapshot_hash, $context);
        $updated = $lifecycle->execute($updatePreview->public_id, $updatePreview->snapshot_hash, $context);

        $this->assertSame('completed', $updated->status);
        $this->assertSame('چای سبز — بسته ۵۰۰ گرمی', $updated->result['name']);
        $this->assertSame('6260000000002', $updated->result['barcode']);
        $this->assertSame(2, $updated->result['revision']);
        $this->assertEqualsCanonicalizing($updateArguments['attributes'], $updated->result['attributes']);
        $this->assertArrayNotHasKey('priceLists', $updated->result);

        $this->assertDatabaseHas('operations_products', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $variantId,
            'barcode' => '6260000000002',
            'revision' => 2,
            'status' => 'active',
        ]);

        $statusArguments = [
            'variant_id' => $variantId,
            'expected_revision' => 2,
            'status' => 'inactive',
        ];
        $statusPreview = $lifecycle->createPreview(
            'store.variant.status.set',
            $statusArguments,
            'store-variant-status-0001',
            $context,
        );

        $this->assertSame('pending_approval', $statusPreview->status);
        $this->assertSame('active', $statusPreview->preview['from_status']);
        $this->assertSame('inactive', $statusPreview->preview['to_status']);
        $this->assertDatabaseHas('operations_products', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $variantId,
            'revision' => 2,
            'status' => 'active',
        ]);

        $lifecycle->approve($statusPreview->public_id, $statusPreview->snapshot_hash, $context);
        $deactivated = $lifecycle->execute($statusPreview->public_id, $statusPreview->snapshot_hash, $context);

        $this->assertSame('completed', $deactivated->status);
        $this->assertSame('inactive', $deactivated->result['status']);
        $this->assertSame(3, $deactivated->result['revision']);

        $replayedStatus = $lifecycle->execute($statusPreview->public_id, $statusPreview->snapshot_hash, $context);
        $this->assertSame('inactive', $replayedStatus->result['status']);
        $this->assertSame(3, $replayedStatus->result['revision']);
        $this->assertDatabaseHas('operations_products', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $variantId,
            'revision' => 3,
            'status' => 'inactive',
        ]);
    }

    public function test_store_variant_tools_are_hidden_from_non_store_workspace_profiles(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext('commercial.restaurant');

        $availableKeys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');

        $this->assertNotContains('store.catalog.products.read', $availableKeys);
        $this->assertNotContains('store.variants.read', $availableKeys);
        $this->assertNotContains('store.variant.create', $availableKeys);
        $this->assertNotContains('store.variant.update', $availableKeys);
        $this->assertNotContains('store.variant.status.set', $availableKeys);
    }

    public function test_store_variant_writes_are_not_available_to_non_members(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $outsider = User::factory()->create();
        $outsiderContext = $context;
        $outsiderContext['user'] = $outsider;
        $outsiderContext['request_id'] = 'store-variant-outsider-request';

        $availableKeys = array_column(app(ToolRegistry::class)->availableTo($outsiderContext), 'key');
        $this->assertNotContains('store.variant.create', $availableKeys);
        $this->assertNotContains('store.variant.update', $availableKeys);
        $this->assertNotContains('store.variant.status.set', $availableKeys);

        $this->expectException(AuthorizationException::class);
        app(ActionLifecycleService::class)->createPreview(
            'store.variant.create',
            [
                'parent_product_id' => 1,
                'name' => 'غیرمجاز',
            ],
            'store-variant-outsider-0001',
            $outsiderContext,
        );
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>}
     */
    private function createBusinessContext(string $profile = 'commercial.retail'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);

        $businessType = match ($profile) {
            'commercial.restaurant' => 'restaurant',
            'commercial.cafe' => 'cafe',
            default => 'retail',
        };

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری تنوع کالا', 'workspace_profile' => $profile],
            [
                'name' => $businessType === 'restaurant' ? 'رستوران آزمایشی' : 'فروشگاه آزمایشی',
                'business_type' => $businessType,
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
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'request_id' => 'store-variant-action-test',
                'conversation_scope' => 'workspace',
            ],
        ];
    }
}
