<?php

namespace Tests\Feature\Ai\Extensions;

use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Ai\Knowledge\ApplicationCapabilityContextProvider;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Services\Operations\StoreCatalogExtensionService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ToolProviderIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_conversation_exposes_only_the_owner_personal_finance_read_tool(): void
    {
        $owner = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($owner);

        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'scope' => 'private',
            'title' => 'Private tool-provider integration',
        ]);

        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'conversation_tenant_id' => null,
            'conversation_workspace_id' => null,
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'private',
            'user' => $owner,
            'tenant' => null,
            'workspace' => null,
            'user_message' => 'گزارش مالی شخصی من را نمایش بده.',
        ];

        $extensions = app(AiExtensionRegistry::class);
        $keys = array_column($extensions->toolDefinitions($context), 'key');

        $privateContexts = $extensions->context($context);
        $privateApplicationContext = $privateContexts[ApplicationCapabilityContextProvider::class]['application_context'] ?? [];
        $privatePageKeys = array_column($privateApplicationContext['available_pages'] ?? [], 'key');
        $this->assertSame('private', $privateApplicationContext['scope'] ?? null);
        $this->assertContains('personal.finance.accounts', $privatePageKeys);
        $this->assertNotContains('workspace.store', $privatePageKeys);

        $this->assertContains('personal.finance.summary.read', $keys);
        $this->assertContains('navigation.open', $keys);
        $this->assertNotContains('hospitality.overview.read', $keys);
        $this->assertNotContains('restaurant.overview.read', $keys);
        $this->assertNotContains('gaming.overview.read', $keys);
        $this->assertNotContains('forms.draft.create', $keys);

        $preview = $extensions->preview(
            'personal.finance.summary.read',
            [],
            $context,
        );

        $this->assertSame('personal_finance', $preview['result']['module']);
        $this->assertTrue($preview['result']['methodology']['read_only']);
        $this->assertNull(app(CurrentTenant::class)->id());
        $this->assertNull(app(CurrentWorkspace::class)->id());
    }

    public function test_store_variants_read_tool_returns_only_safe_variant_catalog_fields(): void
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
            ['name' => 'فضای کاری تنوع کالا'],
            [
                'name' => 'سازمان تنوع کالا',
                'business_type' => 'retail',
            ],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $parentProductId = app(SharedOperationsService::class)->storeProduct(
            $workspace->getKey(),
            $owner,
            [
                'idempotency_key' => 'store-ai-variants-parent-product-001',
                'sku' => 'STORE-PARENT-001',
                'name' => 'محصول پایه آزمون',
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
            ],
        );
        $parentSku = (string) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $parentProductId)
            ->value('sku');
        app(StoreCatalogExtensionService::class)->createVariant(
            $workspace->getKey(),
            $parentProductId,
            $owner,
            [
                'name' => 'رنگ آبی',
                'barcode' => 'STORE-VARIANT-001',
                'attributes' => ['رنگ' => 'آبی', 'سایز' => 'متوسط'],
                'idempotency_key' => 'store-ai-variants-child-product-001',
            ],
        );

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Store variants tool integration',
        ]);

        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'user_message' => 'تنوع‌های محصول پایه را نشان بده.',
        ];

        $extensions = app(AiExtensionRegistry::class);
        $keys = array_column($extensions->toolDefinitions($context), 'key');
        $this->assertContains('store.variants.read', $keys);
        $this->assertGreaterThan(32, count($keys));
        $this->assertContains('operations.purchase.draft.create', $keys);
        $this->assertContains('operations.inventory.stocktake.record', $keys);

        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده ابزارهای آزمون',
            'type' => 'supplier',
            'phone' => '09120000000',
            'email' => 'supplier@example.test',
        ]);

        $partyDirectoryPreview = $extensions->preview('operations.party.directory.read', [
            'party_kind' => 'supplier',
            'page' => 1,
        ], $context);
        $partyDirectory = $partyDirectoryPreview['result'];

        $this->assertSame('supplier', $partyDirectory['party_kind']);
        $this->assertSame(1, $partyDirectory['total']);
        $this->assertSame(1, $partyDirectory['page']);
        $this->assertSame(20, $partyDirectory['per_page']);
        $this->assertCount(1, $partyDirectory['parties']);
        $this->assertSame((int) $partyId, $partyDirectory['parties'][0]['party_id']);
        $this->assertSame('تأمین‌کننده ابزارهای آزمون', $partyDirectory['parties'][0]['name']);
        $this->assertGreaterThan(0, $partyDirectory['parties'][0]['revision']);

        $partyJson = json_encode($partyDirectory, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['phone', 'email', 'address', 'supplier@example.test', '09120000000'] as $sensitiveValue) {
            $this->assertStringNotContainsString($sensitiveValue, mb_strtolower($partyJson));
        }

        $preview = $extensions->preview('store.variants.read', [
            'product_id' => $parentProductId,
        ], $context);
        $result = $preview['result'];

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame('محصول پایه آزمون', $result['parent_product']['name']);
        $this->assertCount(1, $result['variants']);
        $this->assertSame('آبی', $result['variants'][0]['attributes']['رنگ']);
        $this->assertSame('متوسط', $result['variants'][0]['attributes']['سایز']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['unitPrice', 'priceLists', 'balances', 'movements', 'customerName', 'financialAccount'] as $sensitiveField) {
            $this->assertStringNotContainsString($sensitiveField, $encoded);
        }

        $operations = app(SharedOperationsService::class);
        $warehouseId = $operations->storeWarehouse(
            $workspace->getKey(),
            $owner,
            ['name' => 'انبار سفارش‌های آزمون'],
        );
        $operations->createSale($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'currency' => 'IRR',
            'idempotency_key' => 'store-ai-sales-read-order-0001',
            'items' => [[
                'product_id' => $parentProductId,
                'quantity' => '2.0000',
                'unit_price' => '12000.0000',
            ]],
        ]);
        $operations->createPurchase($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'currency' => 'IRR',
            'party_id' => $partyDirectory['parties'][0]['party_id'],
            'idempotency_key' => 'store-ai-purchase-read-order-0001',
            'items' => [[
                'product_id' => $parentProductId,
                'quantity' => '3.0000',
                'unit_price' => '8000.0000',
            ]],
        ]);

        foreach (['sales', 'purchases'] as $kind) {
            $orderPreview = $extensions->preview('store.orders.read', ['kind' => $kind], $context);
            $orderData = $orderPreview['result'];

            $detailPreview = $extensions->preview('store.order.items.read', [
                'kind' => $kind,
                'order_number' => $orderData['orders'][0]['number'],
            ], $context);
            $orderDetail = $detailPreview['result'];

            $this->assertSame($kind, $orderDetail['kind']);
            $this->assertSame($orderData['orders'][0]['number'], $orderDetail['order_number']);
            $this->assertSame(1, $orderDetail['total_items']);
            $this->assertCount(1, $orderDetail['items']);
            $this->assertSame('محصول پایه آزمون', $orderDetail['items'][0]['product_name']);
            $this->assertSame($parentSku, $orderDetail['items'][0]['sku']);
            $this->assertSame('عدد', $orderDetail['items'][0]['unit']);
            $this->assertEquals($kind === 'sales' ? 2.0 : 3.0, (float) $orderDetail['items'][0]['quantity']);

            $detailJson = json_encode($orderDetail, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            foreach (['party_id', 'customer', 'supplier', 'phone', 'email', 'unit_price', 'total_amount', 'payment', 'financial_account', 'order_id'] as $sensitiveField) {
                $this->assertStringNotContainsString($sensitiveField, mb_strtolower($detailJson));
            }

            $this->assertSame($kind, $orderData['kind']);
            $this->assertSame($workspace->name, $orderData['workspace_name']);
            $this->assertSame(1, $orderData['total']);
            $this->assertCount(1, $orderData['orders']);
            $this->assertSame(1, $orderData['orders'][0]['item_count']);
            $this->assertSame('draft', $orderData['orders'][0]['status']);
            $this->assertStringNotContainsString('order_id', json_encode($orderData, JSON_THROW_ON_ERROR));

            $orderJson = json_encode($orderData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            foreach (['party_name', 'customer', 'supplier', 'phone', 'email', 'unit_price', 'total_amount', 'financial_account', 'payment'] as $sensitiveField) {
                $this->assertStringNotContainsString($sensitiveField, mb_strtolower($orderJson));
            }
        }

        $referencePreview = $extensions->preview('store.reference_data.read', [], $context);
        $referenceData = $referencePreview['result'];

        $this->assertSame($workspace->name, $referenceData['workspace_name']);
        foreach (['branches', 'warehouses', 'categories', 'units'] as $section) {
            $this->assertIsArray($referenceData[$section]);
            $this->assertLessThanOrEqual(100, count($referenceData[$section]));
        }

        $referenceJson = json_encode($referenceData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['tenant_id', 'workspace_id', 'financial', 'unit_price', 'customer', 'phone', 'email', 'price_list'] as $sensitiveField) {
            $this->assertStringNotContainsString($sensitiveField, mb_strtolower($referenceJson));
        }
    }

    public function test_restaurant_workspace_exposes_default_inventory_warehouse_reader(): void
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
            ['name' => 'فضای کاری تنظیم انبار رستوران'],
            [
                'name' => 'سازمان تنظیم انبار رستوران',
                'business_type' => 'restaurant',
            ],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه رستوران ابزار',
            'city' => 'تهران',
            'is_main' => true,
        ]);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Restaurant inventory settings tool-provider integration',
        ]);

        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'user_message' => 'انبار پیش‌فرض مواد اولیه این شعبه را بررسی کن.',
        ];

        $extensions = app(AiExtensionRegistry::class);
        $keys = array_column($extensions->toolDefinitions($context), 'key');

        $this->assertContains('restaurant.overview.read', $keys);
        $this->assertContains('restaurant.inventory.settings.read', $keys);
        $this->assertNotContains('hospitality.overview.read', $keys);
        $this->assertNotContains('gaming.overview.read', $keys);

        $preview = $extensions->preview(
            'restaurant.inventory.settings.read',
            [],
            $context,
        );

        $this->assertSame($workspace->name, $preview['result']['workspace_name']);
        $this->assertSame($branch->name, $preview['result']['branch_name']);
        $this->assertSame('', $preview['result']['current_warehouse_name']);
        $this->assertSame(0, $preview['result']['setting_revision']);
    }

    public function test_workspace_conversation_exposes_only_the_active_vertical_read_tool(): void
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
            ['name' => 'فضای کاری یکپارچه‌سازی هوش مصنوعی'],
            [
                'name' => 'سازمان یکپارچه‌سازی هوش مصنوعی',
                'business_type' => 'hotel',
            ],
        );
        app(CurrentWorkspace::class)->set($workspace);

        app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی آزمون یکپارچه‌سازی',
            'city' => 'تهران',
            'is_main' => true,
        ]);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Workspace tool-provider integration',
        ]);

        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'user_message' => 'وضعیت عملیاتی اقامتگاه را بررسی کن.',
        ];

        $extensions = app(AiExtensionRegistry::class);
        $keys = array_column($extensions->toolDefinitions($context), 'key');

        $workspaceContexts = $extensions->context($context);
        $workspaceApplicationContext = $workspaceContexts[ApplicationCapabilityContextProvider::class]['application_context'] ?? [];
        $workspacePageKeys = array_column($workspaceApplicationContext['available_pages'] ?? [], 'key');
        $this->assertSame('workspace', $workspaceApplicationContext['scope'] ?? null);
        $this->assertSame($workspace->name, $workspaceApplicationContext['workspace']['name'] ?? null);
        $this->assertContains('workspace.hospitality', $workspacePageKeys);
        $this->assertNotContains('personal.finance.accounts', $workspacePageKeys);

        $this->assertContains('hospitality.overview.read', $keys);
        $this->assertContains('subscription.current.summary.read', $keys);
        $this->assertContains('subscription.plans.catalog.read', $keys);
        $this->assertContains('workspace.invitations.summary.read', $keys);
        $this->assertContains('workspace.ownership.transfers.summary.read', $keys);
        $this->assertContains('navigation.open', $keys);
        $this->assertContains('forms.draft.create', $keys);
        $this->assertLessThanOrEqual((int) config('ai.max_tool_definitions'), count($keys));
        $this->assertNotContains('restaurant.overview.read', $keys);
        $this->assertNotContains('gaming.overview.read', $keys);
        $this->assertNotContains('personal.finance.summary.read', $keys);

        $preview = $extensions->preview(
            'hospitality.overview.read',
            [],
            $context,
        );

        $this->assertSame('hospitality', $preview['result']['module']);
        $this->assertSame($workspace->name, $preview['result']['workspace_name']);
        $this->assertSame('workspace', $context['conversation_scope']);
    }
}
