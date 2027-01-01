<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Contracts\AiContextProvider;
use App\Ai\Actions\Providers\ActionsToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Ai\Core\Orchestration\Orchestrator;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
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


    public function test_simple_workspace_inventory_snapshot_returns_a_server_report_without_model_inference(): void
    {
        [$owner, $tenant, $workspace, $trustedContext] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);

        $productId = $this->createCatalogProduct(
            $owner,
            $workspace,
            'AI-SNAPSHOT-001',
            'کالای آزمایشی موجودی',
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه آزمایشی موجودی',
        ]);
        $operations = app(SharedOperationsService::class);
        $warehouseId = $operations->storeWarehouse(
            (int) $workspace->getKey(),
            $owner,
            [
                'name' => 'انبار آزمایشی موجودی',
                'branch_id' => (int) $branch->getKey(),
            ],
        );
        $operations->adjustInventory((int) $workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '12.0000',
            'reason' => 'ورودی آزمایشی مسیر گزارش مستقیم',
            'idempotency_key' => 'ai-stock-fast-path-0001',
        ]);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
        ]);
        $content = 'گزارش موجودی انبار رو چک کن';
        $userMessage = AiMessage::query()->create([
            'conversation_id' => $conversation->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'user',
            'content' => $content,
            'status' => 'completed',
        ]);

        $trustedContext = [
            ...$trustedContext,
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (string) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'user_message' => $content,
        ];

        $contextProvider = new class implements AiContextProvider {
            public int $calls = 0;

            public function buildContext(array $trustedContext): array
            {
                $this->calls++;

                return [];
            }
        };
        $this->app->instance('test.ai.inventory.context-provider', $contextProvider);
        $this->app->tag('test.ai.inventory.context-provider', 'lenya.ai.context-providers');

        $runtime = new class implements LocalModelRuntime {
            public int $calls = 0;

            /** @var array<int, array<string, mixed>> */
            public array $messages = [];

            /** @var array<string, mixed> */
            public array $options = [];

            public function stream(array $messages, array $options = []): iterable
            {
                $this->calls++;
                $this->messages = $messages;
                $this->options = $options;

                yield RuntimeChunk::text('گزارش موجودی بر اساس اطلاعات واقعی فضای کاری آماده شد.');
            }

            public function health(): array
            {
                return ['status' => 'ready'];
            }
        };

        $this->app->instance(LocalModelRuntime::class, $runtime);
        $chunks = iterator_to_array(
            app(Orchestrator::class)->stream($conversation, $userMessage, $trustedContext),
            false,
        );

        $this->assertSame(0, $runtime->calls);
        $this->assertSame(0, $contextProvider->calls);

        $extensionEvent = collect($chunks)->first(
            static fn (RuntimeChunk $chunk): bool => $chunk->type === 'event'
                && $chunk->eventName === 'extension.started',
        );
        $this->assertNotNull($extensionEvent);
        $this->assertSame('در حال بررسی موجودی انبار', $extensionEvent->data['label'] ?? null);

        $answer = collect($chunks)
            ->filter(static fn (RuntimeChunk $chunk): bool => $chunk->type === 'text')
            ->pluck('text')
            ->implode("\n");

        $this->assertStringContainsString('گزارش موجودی انبار', $answer);
        $this->assertStringContainsString('تعداد کالاهای ثبت‌شده: 1', $answer);
        $this->assertStringContainsString('تعداد انبارها: 1', $answer);
        $this->assertStringContainsString('تعداد ردیف‌های موجودی: 1', $answer);
        $this->assertStringContainsString('کالای آزمایشی موجودی', $answer);
        $this->assertStringContainsString('انبار آزمایشی موجودی', $answer);
        $this->assertStringContainsString('شعبه آزمایشی موجودی', $answer);
        $this->assertStringContainsString('موجودی: 12.0000 عدد', $answer);
        $this->assertStringContainsString('رزروشده: 0.0000 عدد', $answer);
        $this->assertStringContainsString('قابل‌دسترس: 12.0000 عدد', $answer);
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

    public function test_shared_operations_dashboard_summary_returns_safe_kpis_and_recent_activity(): void
    {
        [$owner, , $workspace, $context] = $this->createBusinessContext();
        $operations = app(SharedOperationsService::class);
        $productId = $this->createCatalogProduct($owner, $workspace, 'AIDASH-001', 'کالای داشبورد');

        $branch = app(CreateBranch::class)->execute($workspace, $owner, ['name' => 'شعبه داشبورد عملیات']);
        $warehouseId = $operations->storeWarehouse(
            (int) $workspace->getKey(),
            $owner,
            ['name' => 'انبار داشبورد', 'branch_id' => $branch->getKey()],
        );
        $operations->adjustInventory((int) $workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '12.0000',
            'reason' => 'ورودی آزمایشی داشبورد',
            'idempotency_key' => 'ai-dashboard-movement-0001',
        ]);

        $currency = strtoupper((string) DB::table('organizations')
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $saleData = [
            'warehouse_id' => $warehouseId,
            'currency' => $currency,
            'idempotency_key' => 'ai-dashboard-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '2.0000',
                'unit_price' => '3500.0000',
            ]],
        ];
        $operations->createSale((int) $workspace->getKey(), $owner, $saleData);
        $operations->createPurchase((int) $workspace->getKey(), $owner, [
            ...$saleData,
            'idempotency_key' => 'ai-dashboard-purchase-0001',
        ]);

        $registry = app(ToolRegistry::class);
        $available = array_column($registry->availableTo($context), 'key');
        $this->assertContains('store.dashboard.summary.read', $available);
        $this->assertContains('operations.dashboard.summary.read', $available);

        $result = $registry->preview('store.dashboard.summary.read', [], $context);
        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame($currency, $result['currency']);
        $this->assertSame(1, $result['metrics']['catalog_products_total']);
        $this->assertSame(1, $result['metrics']['active_catalog_items']);
        $this->assertSame(1, $result['metrics']['active_inventory_products']);
        $this->assertSame(1, $result['metrics']['visible_warehouses_total']);
        $this->assertSame(1, $result['metrics']['visible_stock_lines_total']);
        $this->assertSame(1, $result['metrics']['visible_sales_orders_total']);
        $this->assertSame(1, $result['metrics']['visible_purchase_orders_total']);
        $this->assertSame(1, $result['metrics']['visible_inventory_movements_total']);
        $this->assertSame('draft', $result['recent_sales'][0]['status']);
        $this->assertSame('draft', $result['recent_purchases'][0]['status']);
        $this->assertSame('کالای داشبورد', $result['recent_movements'][0]['product_name']);
        $this->assertSame('انبار داشبورد', $result['recent_movements'][0]['warehouse_name']);
        $this->assertSame(
            ['order_number', 'status', 'created_at', 'posted_at'],
            array_keys($result['recent_sales'][0]),
        );
        $this->assertSame(
            ['movement_type', 'product_name', 'quantity', 'unit', 'warehouse_name', 'created_at'],
            array_keys($result['recent_movements'][0]),
        );

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['party_name', 'party_id', 'customer', 'total_amount', 'unit_price', 'financial_totals', 'warehouse_id', 'product_id'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
    }

    public function test_store_dashboard_summary_uses_only_the_reader_assigned_branch(): void
    {
        [$owner, $tenant, $workspace, $ownerContext] = $this->createBusinessContext();
        $operations = app(SharedOperationsService::class);
        $productId = $this->createCatalogProduct($owner, $workspace, 'AIDASH-SCOPE', 'کالای شعبه‌ای');
        $allowedBranch = app(CreateBranch::class)->execute($workspace, $owner, ['name' => 'شعبه مجاز داشبورد']);
        $deniedBranch = app(CreateBranch::class)->execute($workspace, $owner, ['name' => 'شعبه غیرمجاز داشبورد']);
        $allowedWarehouse = $operations->storeWarehouse((int) $workspace->getKey(), $owner, [
            'name' => 'انبار مجاز', 'branch_id' => $allowedBranch->getKey(),
        ]);
        $deniedWarehouse = $operations->storeWarehouse((int) $workspace->getKey(), $owner, [
            'name' => 'انبار محرمانه', 'branch_id' => $deniedBranch->getKey(),
        ]);

        foreach ([$allowedWarehouse, $deniedWarehouse] as $index => $warehouseId) {
            $operations->adjustInventory((int) $workspace->getKey(), $owner, [
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'direction' => 'in',
                'quantity' => '3.0000',
                'reason' => 'ورودی شعبه‌ای',
                'idempotency_key' => 'ai-dashboard-scope-'.$index.'-0001',
            ]);
        }

        $reader = User::factory()->create();
        $roleKey = 'store-dashboard-reader-'.$reader->getKey();
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مشاهده‌گر داشبورد شعبه',
            'permissions' => json_encode(['store.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(), 'role' => $roleKey, 'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $allowedBranch->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $readerContext = [...$ownerContext, 'user' => $reader, 'request_id' => 'store-dashboard-branch-scope'];
        $available = array_column(app(ToolRegistry::class)->availableTo($readerContext), 'key');
        $this->assertContains('store.dashboard.summary.read', $available);
        $this->assertNotContains('operations.dashboard.summary.read', $available);

        $result = app(ToolRegistry::class)->preview('store.dashboard.summary.read', [], $readerContext);
        $this->assertSame(1, $result['metrics']['visible_warehouses_total']);
        $this->assertSame(1, $result['metrics']['visible_stock_lines_total']);
        $this->assertSame(1, $result['metrics']['visible_inventory_movements_total']);
        $this->assertSame('انبار مجاز', $result['recent_movements'][0]['warehouse_name']);
        $this->assertStringNotContainsString(
            'انبار محرمانه',
            json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
    }

    public function test_store_catalog_product_read_is_searchable_bounded_and_workspace_scoped(): void
    {
        [$owner, , $workspace, $context] = $this->createBusinessContext();

        $firstProduct = $this->createCatalogProduct($owner, $workspace, 'AICAT-001', 'چای سبز');
        $secondProduct = $this->createCatalogProduct($owner, $workspace, 'AICAT-002', 'چای سیاه');
        $inactiveProduct = $this->createCatalogProduct($owner, $workspace, 'AICAT-003', 'محصول غیرفعال');

        app(SharedOperationsService::class)->setProductStatus(
            (int) $workspace->getKey(),
            $inactiveProduct,
            $owner,
            'inactive',
        );

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری کاتالوگ جدا'],
            ['name' => 'سازمان کاتالوگ جدا', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($otherWorkspace);
        $otherWorkspaceProduct = $this->createCatalogProduct(
            $owner,
            $otherWorkspace,
            'AICAT-OTHER-001',
            'محصول فضای کاری دیگر',
        );
        $this->workspaceContext->set($workspace);

        $registry = app(ToolRegistry::class);
        $available = array_column($registry->availableTo($context), 'key');
        $this->assertContains('store.catalog.products.read', $available);

        $result = $registry->preview('store.catalog.products.read', [
            'q' => 'چای',
            'per_page' => 2,
            'sort' => 'sku',
        ], $context);

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(2, $result['total']);
        $this->assertSame(2, $result['per_page']);
        $this->assertSame(1, $result['current_page']);
        $this->assertFalse($result['has_more_pages']);
        $this->assertSame(
            [$firstProduct, $secondProduct],
            array_column($result['products'], 'id'),
        );
        $this->assertNotContains($inactiveProduct, array_column($result['products'], 'id'));
        $this->assertNotContains($otherWorkspaceProduct, array_column($result['products'], 'id'));

        $this->assertSame([
            'id', 'name', 'sku', 'barcode', 'type', 'unit', 'tracks_inventory', 'status',
        ], array_keys($result['products'][0]));
        $this->assertSame('SKU-01', $result['products'][0]['sku']);
        $this->assertArrayNotHasKey('attributes', $result['products'][0]);
        $this->assertArrayNotHasKey('unit_price', $result['products'][0]);
        $this->assertArrayNotHasKey('cost', $result['products'][0]);

        $inactiveResult = $registry->preview('store.catalog.products.read', [
            'q' => 'محصول غیرفعال',
            'status' => 'inactive',
        ], $context);

        $this->assertSame(1, $inactiveResult['total']);
        $this->assertSame($inactiveProduct, $inactiveResult['products'][0]['id']);
        $this->assertSame('inactive', $inactiveResult['products'][0]['status']);
    }

    public function test_store_catalog_product_read_rejects_oversized_page_size(): void
    {
        [, , , $context] = $this->createBusinessContext();

        $this->expectException(ValidationException::class);

        app(ToolRegistry::class)->preview('store.catalog.products.read', [
            'per_page' => 26,
        ], $context);
    }

    public function test_store_catalog_product_read_rejects_users_without_active_workspace_membership(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $outsider = User::factory()->create();
        $untrustedContext = $context;
        $untrustedContext['user'] = $outsider;

        $registry = app(ToolRegistry::class);
        $available = array_column($registry->availableTo($untrustedContext), 'key');

        $this->assertNotContains('store.catalog.products.read', $available);

        $this->expectException(AuthorizationException::class);
        $registry->preview('store.catalog.products.read', [], $untrustedContext);
    }

    public function test_workspace_branch_directory_is_scoped_and_excludes_contact_data(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();

        $mainBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی دایرکتوری',
            'province' => 'تهران',
            'city' => 'تهران',
            'phone' => '+982100000000',
            'email' => 'private-branch@example.test',
            'address' => 'Private branch address',
        ]);
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم دایرکتوری',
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
        $this->assertSame($mainBranch->code, $result['branches'][0]['code']);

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
        ]);
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از دسترس',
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
        ]);
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مالیاتی دو',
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

    private function createCatalogProduct(User $owner, Workspace $workspace, string $sku, string $name): int
    {
        return app(SharedOperationsService::class)->storeProduct(
            (int) $workspace->getKey(),
            $owner,
            [
                'idempotency_key' => 'ai-catalog-products-'.$sku,
                'name' => $name,
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
            ],
        );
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

    public function test_store_and_operations_dashboard_summaries_reuse_scoped_data_and_exclude_private_order_fields(): void
    {
        [$owner, $tenant, $workspace, $ownerContext] = $this->createBusinessContext();
        $mainBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی داشبورد',
        ]);
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم داشبورد',
        ]);

        $operations = app(SharedOperationsService::class);
        $workspaceId = (int) $workspace->getKey();
        $mainWarehouse = $operations->storeWarehouse($workspaceId, $owner, [
            'name' => 'انبار اصلی داشبورد',
            'branch_id' => (int) $mainBranch->getKey(),
        ]);
        $secondWarehouse = $operations->storeWarehouse($workspaceId, $owner, [
            'name' => 'انبار دوم داشبورد',
            'branch_id' => (int) $secondBranch->getKey(),
        ]);
        $productId = $operations->storeProduct($workspaceId, $owner, [
            'name' => 'خدمت داشبورد',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
            'idempotency_key' => 'ai-dashboard-service-0001',
        ]);

        $createSale = function (int $warehouseId, string $key) use (
            $operations,
            $workspaceId,
            $owner,
            $productId,
        ): string {
            $saleId = $operations->createSale($workspaceId, $owner, [
                'warehouse_id' => $warehouseId,
                'currency' => 'IRR',
                'idempotency_key' => $key,
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1',
                    'unit_price' => '1200',
                ]],
            ]);
            $operations->postSale($workspaceId, $saleId, $owner, []);

            return (string) DB::table('operations_sales_orders')
                ->where('tenant_id', app(CurrentTenant::class)->id())
                ->where('workspace_id', $workspaceId)
                ->where('id', $saleId)
                ->value('number');
        };

        $mainOrderNumber = $createSale((int) $mainWarehouse, 'ai-dashboard-main-sale-0001');
        $secondOrderNumber = $createSale((int) $secondWarehouse, 'ai-dashboard-second-sale-001');

        $registry = app(ToolRegistry::class);
        $ownerKeys = array_column($registry->availableTo($ownerContext), 'key');
        $this->assertContains('store.dashboard.summary.read', $ownerKeys);
        $this->assertContains('operations.dashboard.summary.read', $ownerKeys);

        $ownerSummary = $registry->preview(
            'store.dashboard.summary.read',
            [],
            $ownerContext,
        );
        $operationsSummary = $registry->preview(
            'operations.dashboard.summary.read',
            [],
            $ownerContext,
        );
        $this->assertSame($ownerSummary['metrics'], $operationsSummary['metrics']);

        $this->assertSame($workspace->name, $ownerSummary['workspace_name']);
        $this->assertSame('IRR', $ownerSummary['currency']);
        $this->assertSame([
            'catalog_products_total' => 1,
            'active_catalog_items' => 1,
            'active_inventory_products' => 0,
            'visible_warehouses_total' => 2,
            'visible_active_warehouses_total' => 2,
            'visible_stock_lines_total' => 0,
            'visible_sales_orders_total' => 2,
            'visible_purchase_orders_total' => 0,
            'visible_inventory_movements_total' => 0,
            'visible_active_parties_total' => 0,
        ], $ownerSummary['metrics']);
        $this->assertCount(2, $ownerSummary['recent_sales']);
        $this->assertContains(
            $mainOrderNumber,
            array_column($ownerSummary['recent_sales'], 'order_number'),
        );
        $this->assertContains(
            $secondOrderNumber,
            array_column($ownerSummary['recent_sales'], 'order_number'),
        );
        $this->assertSame(
            ['order_number', 'status', 'created_at', 'posted_at'],
            array_keys($ownerSummary['recent_sales'][0]),
        );
        $this->assertSame([], $ownerSummary['recent_purchases']);
        $this->assertSame([], $ownerSummary['recent_movements']);
        $encodedOwner = json_encode($ownerSummary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['party_name', 'party_id', 'total_amount', 'unit_price', 'created_by', 'warehouse_id', 'ledger_entry_id'] as $privateField) {
            $this->assertStringNotContainsString($privateField, $encodedOwner);
        }
        $this->assertStringNotContainsString('1200.0000', $encodedOwner);

        $branchReader = User::factory()->create();
        $roleKey = 'store-dashboard-branch-reader-'.$branchReader->getKey();
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'role_key' => $roleKey,
            'name' => 'Store dashboard branch reader',
            'permissions' => json_encode(['store.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $tenant->users()->attach($branchReader->getKey(), ['role' => 'member']);
        $workspace->users()->attach($branchReader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'branch_id' => $mainBranch->getKey(),
            'user_id' => $branchReader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $readerContext = [...$ownerContext, 'user' => $branchReader, 'request_id' => 'store-dashboard-branch-reader'];
        $readerKeys = array_column($registry->availableTo($readerContext), 'key');
        $this->assertContains('store.dashboard.summary.read', $readerKeys);
        $this->assertNotContains('operations.dashboard.summary.read', $readerKeys);

        $readerSummary = $registry->preview(
            'store.dashboard.summary.read',
            [],
            $readerContext,
        );

        $this->assertSame(1, $readerSummary['metrics']['visible_warehouses_total']);
        $this->assertSame(1, $readerSummary['metrics']['catalog_products_total']); // Catalog count is Workspace-wide.
        $this->assertSame(1, $readerSummary['metrics']['visible_sales_orders_total']);
        $this->assertSame(1, count($readerSummary['recent_sales']));
        $this->assertSame($mainOrderNumber, $readerSummary['recent_sales'][0]['order_number']);
        $this->assertNotContains(
            $secondOrderNumber,
            array_column($readerSummary['recent_sales'], 'order_number'),
        );
        $this->assertFalse($readerSummary['can_view_financials']);
    }
}
