<?php

namespace Tests\Feature\Procurement;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceRole;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Operations\SharedOperationsService;
use App\Services\Procurement\WorkspaceProcurementService;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProcurementPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_account_cannot_configure_procurement_policy_through_service(): void
    {
        [$owner, , $workspace] = $this->businessWorkspace();
        DB::table('users')->where('id', $owner->getKey())->update(['disabled_at' => now()]);
        $this->assertNull($owner->disabled_at, 'The fixture intentionally retains a stale Procurement User instance.');

        $this->expectException(AuthorizationException::class);

        app(WorkspaceProcurementService::class)->configurePolicy($workspace, $owner, [
            'approval_steps' => [['role' => 'manager']],
            'require_budget' => true,
        ]);
    }

    public function test_procurement_schema_and_named_routes_are_registered(): void
    {
        foreach ([
            'procurement_approval_policies',
            'procurement_requests',
            'procurement_request_items',
            'procurement_approval_steps',
            'procurement_events',
            'procurement_supplier_quotes',
            'procurement_supplier_quote_items',
            'procurement_budget_commitments',
        ] as $table) {
            $this->assertTrue(
                DB::getSchemaBuilder()->hasTable($table),
                "Expected {$table} to be migrated.",
            );
        }

        foreach ([
            'workspaces.procurement.index',
            'workspaces.procurement.reports.requests.export',
            'workspaces.procurement.reports.receipt-inspections.export',
            'workspaces.procurement.policy.update',
            'workspaces.procurement.requests.store',
            'workspaces.procurement.requests.update',
            'workspaces.procurement.requests.submit',
            'workspaces.procurement.requests.decide',
            'workspaces.procurement.requests.cancel',
            'workspaces.procurement.quotes.store',
            'workspaces.procurement.quotes.award',
            'workspaces.procurement.requests.convert',
        ] as $routeName) {
            $this->assertTrue(Route::has($routeName), "Expected route {$routeName} to exist.");
        }
    }

    public function test_workspace_policy_versions_are_immutable_and_only_one_is_active(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();

        $service = app(WorkspaceProcurementService::class);
        $firstVersion = $service->configurePolicy($workspace, $owner, [
            'approval_steps' => [['role' => 'manager']],
            'require_budget' => true,
        ]);
        $secondVersion = $service->configurePolicy($workspace, $owner, [
            'approval_steps' => [['role' => 'admin'], ['role' => 'manager']],
            'require_budget' => false,
        ]);

        $this->assertSame(1, $firstVersion);
        $this->assertSame(2, $secondVersion);
        $this->assertDatabaseHas('procurement_approval_policies', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'version' => 1,
            'is_active' => false,
            'require_budget' => true,
        ]);
        $this->assertDatabaseHas('procurement_approval_policies', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'version' => 2,
            'is_active' => true,
            'require_budget' => false,
        ]);
        $this->assertSame(
            1,
            DB::table('procurement_approval_policies')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->count(),
        );
    }

    public function test_procurement_read_model_loads_for_an_authorized_empty_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();

        $payload = app(WorkspaceProcurementService::class)->pageData($workspace, $owner);

        $this->assertSame((int) $workspace->getKey(), $payload['workspace']['id']);
        $this->assertCount(0, $payload['requests']);
        $this->assertTrue($payload['permissions']['canRequest']);
        $this->assertTrue($payload['permissions']['canApprove']);
        $this->assertTrue($payload['permissions']['canManage']);
        $this->assertContains(
            'manager',
            array_column($payload['approvalRoles']->all(), 'role'),
        );
        $this->assertSame((int) $tenant->getKey(), app(CurrentTenant::class)->id());
    }

    public function test_read_only_quota_hides_all_procurement_mutation_permissions(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();

        $this->mock(EntitlementService::class, function ($mock): void {
            $mock->shouldReceive('snapshotForTenant')
                ->zeroOrMoreTimes()
                ->andReturn(['subscription' => null, 'features' => [], 'writable_business_workspace_ids' => [], 'quotas' => []]);
            $mock->shouldReceive('assertCanWriteBusinessWorkspace')
                ->once()
                ->andThrow(new AuthorizationException('Workspace is read-only because of plan quota.'));
        });

        $payload = app(WorkspaceProcurementService::class)->pageData($workspace, $owner);

        $this->assertSame((int) $tenant->getKey(), app(CurrentTenant::class)->id());
        $this->assertCount(0, $payload['requests']);
        foreach ([
            'canRequest',
            'canApprove',
            'canEvaluate',
            'canManage',
            'canConvert',
            'canManagePolicy',
        ] as $permission) {
            $this->assertFalse($payload['permissions'][$permission], $permission.' must be false in a read-only Workspace.');
        }
    }

    public function test_purchase_order_conversion_control_requires_procurement_and_store_permissions(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();

        $operator = User::factory()->create();
        $roleKey = '4b9d1c32-f7ac-4dd7-903c-188efad4ab79';
        $tenant->users()->attach($operator->getKey(), [
            'role' => 'member',
            'status' => 'active',
        ]);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مدیر فروشگاه بدون مدیریت تدارکات',
            'permissions' => [
                'procurement.view',
                'store.manage',
                'store.view',
            ],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($operator->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);

        $payload = app(WorkspaceProcurementService::class)->pageData($workspace, $operator);

        $this->assertSame($roleKey, $payload['currentRole']);
        $this->assertFalse($payload['permissions']['canConvert']);
        $this->assertFalse($payload['permissions']['canManage']);
        $this->assertFalse($payload['permissions']['canManagePolicy']);
    }

    public function test_request_creation_rejects_a_warehouse_outside_the_workspace(): void
    {
        [$owner, , $workspace] = $this->businessWorkspace();

        try {
            app(WorkspaceProcurementService::class)->createDraft($workspace, $owner, [
                'warehouse_id' => 999999,
                'required_by' => now()->addWeek()->toDateString(),
                'purpose' => 'درخواست آزمایشی',
                'justification' => 'انبار خارج از فضای کاری نباید پذیرفته شود.',
                'items' => [[
                    'product_id' => 1,
                    'unit_id' => 1,
                    'quantity' => '1.0000',
                    'estimated_unit_price' => '10.0000',
                ]],
            ]);
            $this->fail('A warehouse outside the Workspace must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('warehouse_id', $exception->errors());
        }

        $this->assertDatabaseCount('procurement_requests', 0);
    }

    public function test_a_member_cannot_read_procurement_for_another_workspace_in_the_same_tenant(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), [
            'role' => 'member',
            'status' => 'active',
        ]);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری مستقل تدارکات'],
            [
                'name' => 'سازمان مستقل تدارکات',
                'business_type' => 'retail',
            ],
        );

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.procurement.index', [
                'workspace' => $otherWorkspace->getKey(),
            ]))
            ->assertForbidden();
    }

    public function test_a_foreign_tenant_cannot_read_or_configure_another_workspace(): void
    {
        [$owner, , $workspace] = $this->businessWorkspace();
        [$foreignOwner, $foreignTenant] = $this->businessWorkspace();

        $this->actingAs($foreignOwner)
            ->withSession(['current_tenant_id' => $foreignTenant->getKey()])
            ->get(route('workspaces.procurement.index', [
                'workspace' => $workspace->getKey(),
            ]))
            ->assertNotFound();

        app(CurrentTenant::class)->set($foreignTenant);
        $this->expectException(ModelNotFoundException::class);

        app(WorkspaceProcurementService::class)->configurePolicy($workspace, $foreignOwner, [
            'approval_steps' => [['role' => 'manager']],
            'require_budget' => false,
        ]);
    }

    public function test_budget_commitment_is_held_released_reheld_and_never_posts_a_ledger_entry(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه بودجه تدارکات',
            'code' => 'PROC-BUDGET',
            'is_main' => true,
        ]);
        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');

        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه خرید تدارکات',
        );
        $budget = app(CreateFinancialBudget::class)->execute($workspace, $owner, [
            'name' => 'بودجه خرید فصل',
            'category_id' => $category->getKey(),
            'target_amount' => '100.0000',
            'currency' => $currency,
            'starts_on' => now()->subDay()->toDateString(),
            'ends_on' => now()->addDays(30)->toDateString(),
            'branch_id' => $branch->getKey(),
        ]);

        $operations = app(SharedOperationsService::class);
        $unitId = $operations->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'procurement-budget-product-01',
            'name' => 'کالای بودجه‌ای',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار بودجه تدارکات',
            'branch_id' => $branch->getKey(),
        ]);

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $procurement = app(WorkspaceProcurementService::class);
        $procurement->configurePolicy($workspace, $owner, [
            'approval_steps' => [['role' => 'manager']],
            'require_budget' => true,
        ]);

        $requestId = $procurement->createDraft($workspace, $owner, [
            'warehouse_id' => $warehouseId,
            'budget_id' => $budget->getKey(),
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'تأمین کالای ضروری',
            'justification' => 'برای اجرای فعالیت شعبه به این کالا نیاز است.',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '80.0000',
            ]],
        ]);

        $procurement->submit($workspace, $requestId, $owner);

        $this->assertDatabaseHas('procurement_budget_commitments', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'procurement_request_id' => $requestId,
            'budget_id' => $budget->getKey(),
            'amount' => '80.0000',
            'currency' => $currency,
            'status' => 'held',
        ]);

        $returnReason = 'مبلغ تخمینی باید پس از بررسی کاهش یابد.';
        $procurement->decide($workspace, $requestId, $manager, 'return', $returnReason);
        $releaseEventCount = DB::table('procurement_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('procurement_request_id', $requestId)
            ->where('event_type', 'budget_commitment_released')
            ->count();

        $procurement->decide($workspace, $requestId, $manager, 'return', $returnReason);
        $this->assertSame(
            $releaseEventCount,
            DB::table('procurement_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->where('event_type', 'budget_commitment_released')
                ->count(),
            'An exact return retry must not release the same commitment or append a second event.',
        );

        try {
            $procurement->decide($workspace, $requestId, $manager, 'return', 'دلیل متفاوت برای همان مرحله');
            $this->fail('A decided return cannot be replayed with a conflicting reason.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('decision', $exception->errors());
        }

        $this->assertDatabaseHas('procurement_budget_commitments', [
            'procurement_request_id' => $requestId,
            'status' => 'released',
            'release_reason' => 'بازگشت برای اصلاح: مبلغ تخمینی باید پس از بررسی کاهش یابد.',
        ]);

        $procurement->updateDraft($workspace, $requestId, $owner, [
            'revision' => 3,
            'warehouse_id' => $warehouseId,
            'budget_id' => $budget->getKey(),
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'تأمین کالای ضروری پس از اصلاح',
            'justification' => 'برآورد پس از مذاکره اصلاح شده است.',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '70.0000',
            ]],
        ]);
        $procurement->submit($workspace, $requestId, $owner);

        $this->assertDatabaseHas('procurement_budget_commitments', [
            'procurement_request_id' => $requestId,
            'budget_id' => $budget->getKey(),
            'amount' => '70.0000',
            'status' => 'held',
            'released_by' => null,
            'released_at' => null,
        ]);

        $excessRequestId = $procurement->createDraft($workspace, $owner, [
            'warehouse_id' => $warehouseId,
            'budget_id' => $budget->getKey(),
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'درخواست بیش از مانده بودجه',
            'justification' => 'این درخواست نباید سقف تعهد را نقض کند.',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '40.0000',
            ]],
        ]);

        try {
            $procurement->submit($workspace, $excessRequestId, $owner);
            $this->fail('A procurement request exceeding the available budget must not be submitted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('budget_id', $exception->errors());
        }

        $this->assertDatabaseHas('procurement_requests', [
            'id' => $excessRequestId,
            'status' => 'draft',
        ]);
        $this->assertDatabaseMissing('procurement_budget_commitments', [
            'procurement_request_id' => $excessRequestId,
        ]);
        $this->assertSame(
            0,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'Holding a procurement commitment must never post an accounting journal entry.',
        );
    }

    public function test_budget_commitment_uses_net_ledger_expenses_after_reversals(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency')) ?: 'IRR';
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه بودجه و هزینه',
            'code' => 'PROC-BUDGET-ACTUAL',
            'is_main' => true,
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه مرتبط با تدارکات',
        );
        $budget = app(CreateFinancialBudget::class)->execute($workspace, $owner, [
            'name' => 'بودجه خالص تدارکات',
            'category_id' => $category->getKey(),
            'target_amount' => '100.0000',
            'currency' => $currency,
            'starts_on' => now()->subDay()->toDateString(),
            'ends_on' => now()->addDays(30)->toDateString(),
            'branch_id' => $branch->getKey(),
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق هزینه تدارکات',
            'type' => 'cash',
            'currency' => $currency,
            'branch_id' => $branch->getKey(),
        ]);
        $expense = app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'expense',
            'amount' => '60.0000',
            'currency' => $currency,
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'هزینه واقعی پیش از تعهد',
            'idempotency_key' => 'procurement-actual-expense-01',
            'occurred_at' => now()->toDateTimeString(),
        ]);

        $operations = app(SharedOperationsService::class);
        $unitId = $operations->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'procurement-actual-product-01',
            'name' => 'کالای متصل به هزینه واقعی',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار هزینه واقعی',
            'branch_id' => $branch->getKey(),
        ]);

        $procurement = app(WorkspaceProcurementService::class);
        $procurement->configurePolicy($workspace, $owner, [
            'approval_steps' => [['role' => 'manager']],
            'require_budget' => true,
        ]);
        $requestId = $procurement->createDraft($workspace, $owner, [
            'warehouse_id' => $warehouseId,
            'budget_id' => $budget->getKey(),
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'درخواست پس از هزینه واقعی',
            'justification' => 'بودجه باید هزینه قطعی و برگشت آن را محاسبه کند.',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '50.0000',
            ]],
        ]);

        try {
            $procurement->submit($workspace, $requestId, $owner);
            $this->fail('A 60 expense plus a 50 commitment must exceed a 100 budget.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('budget_id', $exception->errors());
        }

        $this->assertDatabaseHas('procurement_requests', [
            'id' => $requestId,
            'status' => 'draft',
        ]);
        $this->assertDatabaseMissing('procurement_budget_commitments', [
            'procurement_request_id' => $requestId,
        ]);

        app(ReverseFinancialTransaction::class)->execute(
            $workspace,
            $expense,
            $owner,
            'برگشت بخشی از هزینه پیشین',
        );

        $procurement->submit($workspace, $requestId, $owner);

        $this->assertDatabaseHas('procurement_budget_commitments', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'procurement_request_id' => $requestId,
            'budget_id' => $budget->getKey(),
            'amount' => '50.0000',
            'status' => 'held',
        ]);
    }

    public function test_branch_viewer_can_read_requisitions_but_cannot_create_them(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مشاهده تدارکات',
            'code' => 'PROC-VIEWER',
            'is_main' => true,
        ]);

        $operations = app(SharedOperationsService::class);
        $unitId = $operations->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'procurement-viewer-product-01',
            'name' => 'کالای قابل مشاهده',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار قابل مشاهده',
            'branch_id' => $branch->getKey(),
        ]);
        $procurement = app(WorkspaceProcurementService::class);
        $requestId = $procurement->createDraft($workspace, $owner, [
            'warehouse_id' => $warehouseId,
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'درخواست برای مشاهده شعبه',
            'justification' => 'این درخواست باید برای نقش مشاهده‌گر قابل رؤیت باشد.',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '3.0000',
            ]],
        ]);

        $viewer = User::factory()->create();
        $tenant->users()->attach($viewer->getKey(), ['role' => 'member']);
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'procurement-branch-viewer',
            'name' => 'Procurement branch viewer',
            'permissions' => json_encode(['procurement.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $workspace->users()->attach($viewer->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'procurement-branch-viewer',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $viewer->getKey(),
            'role' => 'viewer',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = $procurement->pageData($workspace, $viewer);
        $this->assertCount(1, $payload['requests']);
        $this->assertSame($requestId, $payload['requests'][0]['id']);
        $this->assertCount(1, $payload['warehouses']);
        $this->assertSame($warehouseId, (int) $payload['warehouses'][0]->id);
        $this->assertFalse($payload['permissions']['canRequest']);
        $this->assertFalse($payload['permissions']['canManage']);

        try {
            $procurement->createDraft($workspace, $viewer, [
                'warehouse_id' => $warehouseId,
                'required_by' => now()->addWeek()->toDateString(),
                'purpose' => 'ثبت غیرمجاز مشاهده‌گر',
                'justification' => 'نقش مشاهده‌گر فقط مجوز خواندن دارد.',
                'items' => [],
            ]);
            $this->fail('A branch viewer must not create procurement requests.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('procurement_requests', 1);
        }
    }

    public function test_branch_scoped_manager_cannot_view_other_branch_or_change_workspace_policy(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();

        $mainBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز تدارکات',
            'code' => 'PROC-ALLOWED',
            'is_main' => true,
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه غیرمجاز تدارکات',
            'code' => 'PROC-DENIED',
            'is_main' => false,
        ]);

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $mainBranch,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        $operations = app(SharedOperationsService::class);
        $unitId = $operations->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'procurement-branch-product-01',
            'name' => 'کالای شعبه‌ای تدارکات',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ]);
        $allowedWarehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار شعبه مجاز',
            'branch_id' => $mainBranch->getKey(),
        ]);
        $deniedWarehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار شعبه غیرمجاز',
            'branch_id' => $otherBranch->getKey(),
        ]);

        $procurement = app(WorkspaceProcurementService::class);
        $requestId = $procurement->createDraft($workspace, $manager, [
            'warehouse_id' => $allowedWarehouseId,
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'درخواست شعبه مجاز',
            'justification' => 'این درخواست فقط به محدوده شعبه مجاز تعلق دارد.',
            'department' => 'PRIVATE-DEPARTMENT-FREE-TEXT',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '5.0000',
                'notes' => 'اطلاعات آزاد این قلم نباید در گزارش عملیاتی صادر شود.',
            ]],
        ]);
        $otherBranchRequestId = $procurement->createDraft($workspace, $owner, [
            'warehouse_id' => $deniedWarehouseId,
            'required_by' => now()->addDays(10)->toDateString(),
            'purpose' => 'PRIVATE-OTHER-BRANCH-PURPOSE',
            'justification' => 'PRIVATE-OTHER-BRANCH-JUSTIFICATION',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '2.0000',
                'estimated_unit_price' => '25.0000',
            ]],
        ]);

        try {
            $procurement->createDraft($workspace, $manager, [
                'warehouse_id' => $deniedWarehouseId,
                'required_by' => now()->addWeek()->toDateString(),
                'purpose' => 'درخواست خارج از محدوده',
                'justification' => 'این درخواست نباید برای شعبه دیگر ثبت شود.',
                'items' => [[
                    'product_id' => $productId,
                    'unit_id' => $unitId,
                    'quantity' => '1.0000',
                    'estimated_unit_price' => '5.0000',
                ]],
            ]);
            $this->fail('A branch-scoped manager must not create requests for another branch.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('procurement_requests', 2);
        }

        $payload = $procurement->pageData($workspace, $manager);
        $this->assertCount(1, $payload['requests']);
        $this->assertSame($requestId, $payload['requests'][0]['id']);
        $this->assertCount(1, $payload['warehouses']);
        $this->assertSame($allowedWarehouseId, (int) $payload['warehouses'][0]->id);
        $this->assertFalse($payload['permissions']['canManagePolicy']);

        $export = $procurement->reportExportData($workspace, $manager);
        $this->assertSame(1, $export['count']);
        $exportedRows = $export['query']->get();
        $this->assertCount(1, $exportedRows);
        $this->assertSame($requestId, (int) $exportedRows[0]->id);
        $this->assertSame(1, (int) $exportedRows[0]->item_count);

        $csvResponse = $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.procurement.reports.requests.export', [
                'workspace' => $workspace->getKey(),
            ]));

        $csvResponse->assertOk();
        $this->assertEqualsCanonicalizing(
            ['private', 'no-store'],
            array_map('trim', explode(',', (string) $csvResponse->headers->get('Cache-Control'))),
        );
        $this->assertSame('nosniff', $csvResponse->headers->get('X-Content-Type-Options'));
        $csv = $csvResponse->streamedContent();
        $allowedRequestNumber = (string) DB::table('procurement_requests')->where('id', $requestId)->value('request_number');
        $otherRequestNumber = (string) DB::table('procurement_requests')->where('id', $otherBranchRequestId)->value('request_number');

        $this->assertStringContainsString($allowedRequestNumber, $csv);
        $this->assertStringNotContainsString($otherRequestNumber, $csv);
        $this->assertStringNotContainsString('PRIVATE-OTHER-BRANCH-PURPOSE', $csv);
        $this->assertStringNotContainsString('PRIVATE-OTHER-BRANCH-JUSTIFICATION', $csv);
        $this->assertStringNotContainsString('PRIVATE-DEPARTMENT-FREE-TEXT', $csv);
        $this->assertStringNotContainsString('اطلاعات آزاد این قلم', $csv);
        $this->assertStringNotContainsString('25.0000', $csv);
        $this->assertStringContainsString('انبار شعبه مجاز', $csv);
        $this->assertStringContainsString('شعبه مجاز تدارکات', $csv);

        try {
            $procurement->configurePolicy($workspace, $manager, [
                'approval_steps' => [['role' => 'manager']],
                'require_budget' => false,
            ]);
            $this->fail('A branch-scoped manager must not change workspace-wide procurement policy.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('procurement_approval_policies', 0);
        }
    }

    public function test_submission_rejects_a_policy_whose_approver_role_was_removed(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'temporary-procurement-approver',
            'name' => 'Temporary procurement approver',
            'permissions' => json_encode(['procurement.approve'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $operations = app(SharedOperationsService::class);
        $unitId = $operations->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'procurement-stale-policy-product',
            'name' => 'کالای سیاست منقضی',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار سیاست منقضی',
        ]);

        $procurement = app(WorkspaceProcurementService::class);
        $procurement->configurePolicy($workspace, $owner, [
            'approval_steps' => [['role' => 'temporary-procurement-approver']],
            'require_budget' => false,
        ]);

        $requestId = $procurement->createDraft($workspace, $owner, [
            'warehouse_id' => $warehouseId,
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'آزمون نقش حذف‌شده',
            'justification' => 'سیاست باید در زمان ارسال دوباره اعتبارسنجی شود.',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '2.0000',
            ]],
        ]);

        DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('role_key', 'temporary-procurement-approver')
            ->delete();

        try {
            $procurement->submit($workspace, $requestId, $owner);
            $this->fail('A requisition must not be submitted with a removed approver role.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('policy', $exception->errors());
        }

        $this->assertDatabaseHas('procurement_requests', [
            'id' => $requestId,
            'status' => 'draft',
            'approval_round' => 0,
        ]);
        $this->assertDatabaseCount('procurement_approval_steps', 0);
        $this->assertDatabaseMissing('procurement_events', [
            'procurement_request_id' => $requestId,
            'event_type' => 'submitted',
        ]);
    }

    public function test_submission_refreshes_stock_snapshot_after_inventory_changes(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $operations = app(SharedOperationsService::class);
        $unitId = $operations->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'procurement-stock-refresh-product',
            'name' => 'کالای تصویر موجودی',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار تصویر موجودی',
        ]);

        $procurement = app(WorkspaceProcurementService::class);
        $procurement->configurePolicy($workspace, $owner, [
            'approval_steps' => [['role' => 'manager']],
            'require_budget' => false,
        ]);
        $requestId = $procurement->createDraft($workspace, $owner, [
            'warehouse_id' => $warehouseId,
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'بررسی موجودی پیش از تأیید',
            'justification' => 'موجودی باید در لحظه ارسال دوباره خوانده شود.',
            'idempotency_key' => 'procurement-stock-refresh-request',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '2.0000',
                'estimated_unit_price' => '4.0000',
            ]],
        ]);

        $lineBeforeSubmission = DB::table('procurement_request_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('procurement_request_id', $requestId)
            ->first();
        $this->assertSame(0, Decimal::compare((string) $lineBeforeSubmission->stock_on_hand_snapshot, '0'));

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'unit_id' => $unitId,
            'direction' => 'in',
            'quantity' => '8.0000',
            'reason' => 'ورود موجودی برای آزمون به‌روزرسانی تصویر درخواست',
            'idempotency_key' => 'procurement-stock-refresh-adjustment',
        ]);

        $procurement->submit($workspace, $requestId, $owner);

        $lineAfterSubmission = DB::table('procurement_request_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('procurement_request_id', $requestId)
            ->first();

        $this->assertSame('8.0000', Decimal::add((string) $lineAfterSubmission->stock_on_hand_snapshot, '0'));
        $this->assertSame(0, Decimal::compare((string) $lineAfterSubmission->stock_reserved_snapshot, '0'));
        $this->assertNotNull($lineAfterSubmission->stock_checked_at);

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
        ]);

        $physicalBalance = DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->first(['quantity', 'reserved_quantity']);

        $this->assertSame('8.0000', Decimal::add((string) $physicalBalance->quantity, '0'));
        $this->assertSame(0, Decimal::compare((string) $physicalBalance->reserved_quantity, '0'));
        $this->assertDatabaseHas('procurement_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'procurement_request_id' => $requestId,
            'event_type' => 'stock_snapshot_refreshed',
        ]);
        $this->assertDatabaseHas('procurement_requests', [
            'id' => $requestId,
            'status' => 'awaiting_approval',
        ]);
    }

    public function test_submission_rejects_a_warehouse_deactivated_after_draft_creation(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $operations = app(SharedOperationsService::class);
        $unitId = $operations->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'procurement-inactive-warehouse-product',
            'name' => 'کالای انبار غیرفعال',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار غیرفعال‌شده',
        ]);

        $procurement = app(WorkspaceProcurementService::class);
        $requestId = $procurement->createDraft($workspace, $owner, [
            'warehouse_id' => $warehouseId,
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'آزمون وضعیت انبار',
            'justification' => 'انبار ممکن است پس از ثبت پیش‌نویس غیرفعال شود.',
            'idempotency_key' => 'procurement-inactive-warehouse-request',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '1.0000',
            ]],
        ]);
        $operations->setWarehouseStatus($workspace->getKey(), $warehouseId, $owner, 'inactive');

        try {
            $procurement->submit($workspace, $requestId, $owner);
            $this->fail('A request must not be submitted to an inactive warehouse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('warehouse_id', $exception->errors());
        }

        $this->assertDatabaseHas('procurement_requests', [
            'id' => $requestId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'draft',
        ]);
        $this->assertDatabaseCount('procurement_approval_steps', 0);
        $this->assertDatabaseCount('procurement_events', 1);
    }

    public function test_stale_requisition_revision_is_rejected_without_overwriting_newer_draft(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $operations = app(SharedOperationsService::class);
        $unitId = $operations->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'procurement-stale-editor-product',
            'name' => 'کالای آزمون نسخه',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار آزمون نسخه',
        ]);

        $procurement = app(WorkspaceProcurementService::class);
        $requestId = $procurement->createDraft($workspace, $owner, [
            'warehouse_id' => $warehouseId,
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'درخواست اولیه',
            'justification' => 'ثبت اولیه برای آزمون هم‌زمانی ویرایش.',
            'idempotency_key' => 'procurement-stale-editor-request',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '2.0000',
            ]],
        ]);

        $latestEdit = [
            'revision' => 1,
            'warehouse_id' => $warehouseId,
            'budget_id' => '',
            'required_by' => now()->addWeek()->toDateString(),
            'department' => '',
            'purpose' => 'درخواست به‌روزشده',
            'justification' => 'این تغییر باید باقی بماند.',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '3.0000',
                'notes' => '',
            ]],
        ];
        $procurement->updateDraft($workspace, $requestId, $owner, $latestEdit);

        $staleEdit = $latestEdit;
        $staleEdit['purpose'] = 'ویرایش قدیمی نباید ذخیره شود';
        $staleEdit['items'][0]['estimated_unit_price'] = '9.0000';

        try {
            $procurement->updateDraft($workspace, $requestId, $owner, $staleEdit);
            $this->fail('A stale requisition revision must not overwrite a newer draft.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('revision', $exception->errors());
        }

        $this->assertDatabaseHas('procurement_requests', [
            'id' => $requestId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'revision' => 2,
            'purpose' => 'درخواست به‌روزشده',
        ]);

        $storedPrice = DB::table('procurement_request_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('procurement_request_id', $requestId)
            ->value('estimated_unit_price');

        $this->assertSame('3.0000', Decimal::add((string) $storedPrice, '0'));
        $this->assertDatabaseCount('procurement_events', 2);
    }

    public function test_multi_step_approval_rejects_out_of_order_and_repeated_decisions(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();

        $manager = User::factory()->create();
        $administrator = User::factory()->create();
        foreach ([
            [$manager, 'manager'],
            [$administrator, 'admin'],
        ] as [$approver, $role]) {
            $tenant->users()->attach($approver->getKey(), ['role' => 'member']);
            $workspace->users()->attach($approver->getKey(), [
                'tenant_id' => $tenant->getKey(),
                'role' => $role,
                'status' => 'active',
            ]);
        }

        $operations = app(SharedOperationsService::class);
        $unitId = $operations->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'procurement-sequential-approval-product',
            'name' => 'کالای گردش تأیید',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار گردش تأیید',
        ]);

        $procurement = app(WorkspaceProcurementService::class);
        $procurement->configurePolicy($workspace, $owner, [
            'approval_steps' => [
                ['role' => 'manager'],
                ['role' => 'admin'],
            ],
            'require_budget' => false,
        ]);

        $requestId = $procurement->createDraft($workspace, $owner, [
            'warehouse_id' => $warehouseId,
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'آزمون زنجیره چندمرحله‌ای',
            'justification' => 'تأیید مدیر و سپس مدیر سامانه باید به ترتیب انجام شود.',
            'idempotency_key' => 'procurement-sequential-approval-request',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '5.0000',
            ]],
        ]);
        $procurement->submit($workspace, $requestId, $owner);

        try {
            $procurement->decide(
                $workspace,
                $requestId,
                $administrator,
                'approve',
                'تلاش برای تأیید خارج از ترتیب',
            );
            $this->fail('The second approver must not skip the first approval step.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('procurement_approval_steps', [
                'procurement_request_id' => $requestId,
                'sequence' => 1,
                'role_key' => 'manager',
                'status' => 'pending',
            ]);
        }

        $procurement->decide(
            $workspace,
            $requestId,
            $manager,
            'approve',
            'مرحله اول تأیید شد.',
        );

        $this->assertDatabaseHas('procurement_requests', [
            'id' => $requestId,
            'status' => 'awaiting_approval',
        ]);
        $this->assertDatabaseHas('procurement_approval_steps', [
            'procurement_request_id' => $requestId,
            'sequence' => 1,
            'role_key' => 'manager',
            'status' => 'approved',
            'decided_by' => $manager->getKey(),
        ]);
        $this->assertDatabaseHas('procurement_approval_steps', [
            'procurement_request_id' => $requestId,
            'sequence' => 2,
            'role_key' => 'admin',
            'status' => 'pending',
        ]);

        $firstApprovalEventCount = DB::table('procurement_events')
            ->where('procurement_request_id', $requestId)
            ->count();
        $procurement->decide(
            $workspace,
            $requestId,
            $manager,
            'approve',
            'مرحله اول تأیید شد.',
        );
        $this->assertSame(
            $firstApprovalEventCount,
            DB::table('procurement_events')
                ->where('procurement_request_id', $requestId)
                ->count(),
            'An exact approval retry must not append another event.',
        );

        try {
            $procurement->decide(
                $workspace,
                $requestId,
                $manager,
                'approve',
                'تلاش برای تکرار مرحله اول با دلیل متفاوت',
            );
            $this->fail('A conflicting replay must not overwrite a completed approval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('decision', $exception->errors());
            $this->assertDatabaseHas('procurement_approval_steps', [
                'procurement_request_id' => $requestId,
                'sequence' => 1,
                'role_key' => 'manager',
                'status' => 'approved',
                'decided_by' => $manager->getKey(),
            ]);
            $this->assertDatabaseHas('procurement_approval_steps', [
                'procurement_request_id' => $requestId,
                'sequence' => 2,
                'role_key' => 'admin',
                'status' => 'pending',
            ]);
        }

        $procurement->decide(
            $workspace,
            $requestId,
            $administrator,
            'approve',
            'مرحله دوم تأیید شد.',
        );

        $this->assertDatabaseHas('procurement_requests', [
            'id' => $requestId,
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('procurement_approval_steps', [
            'procurement_request_id' => $requestId,
            'sequence' => 2,
            'role_key' => 'admin',
            'status' => 'approved',
            'decided_by' => $administrator->getKey(),
        ]);
    }

    public function test_request_can_be_approved_sourced_converted_received_and_budget_reconciled(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');
        $budgetCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه خرید گردش تدارکات',
        );
        $budget = app(CreateFinancialBudget::class)->execute($workspace, $owner, [
            'name' => 'بودجه گردش کامل تدارکات',
            'category_id' => $budgetCategory->getKey(),
            'target_amount' => '1000.0000',
            'currency' => $currency,
            'starts_on' => now()->subDay()->toDateString(),
            'ends_on' => now()->addDays(30)->toDateString(),
        ]);

        $operations = app(SharedOperationsService::class);
        $unitId = $operations->storeUnit($workspace->getKey(), $owner, ['name' => 'عدد']);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'procurement-e2e-product-0001',
            'name' => 'کالای آزمایشی تدارکات',
            'type' => 'product',
            'unit_id' => $unitId,
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار دریافت تدارکات',
        ]);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده آزمایشی تدارکات',
            'type' => 'supplier',
        ]);

        $procurement = app(WorkspaceProcurementService::class);
        $procurement->configurePolicy($workspace, $owner, [
            'approval_steps' => [['role' => 'manager']],
            'require_budget' => true,
        ]);

        $requestData = [
            'warehouse_id' => $warehouseId,
            'budget_id' => $budget->getKey(),
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'تجهیز واحد فناوری',
            'justification' => 'اقلام برای ادامه فعالیت واحد ضروری هستند.',
            'idempotency_key' => 'procurement-e2e-request-0001',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '2.0000',
                'estimated_unit_price' => '12.5000',
            ]],
        ];
        $requestId = $procurement->createDraft($workspace, $owner, $requestData);
        $retriedRequestId = $procurement->createDraft($workspace, $owner, $requestData);

        $this->assertSame($requestId, $retriedRequestId);
        $this->assertDatabaseCount('procurement_requests', 1);
        $this->assertDatabaseCount('procurement_events', 1);

        $changedRequestData = $requestData;
        $changedRequestData['items'][0]['estimated_unit_price'] = '13.0000';

        try {
            $procurement->createDraft($workspace, $owner, $changedRequestData);
            $this->fail('A request idempotency key must not be reused for altered data.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertDatabaseHas('procurement_requests', [
            'id' => $requestId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'draft',
            'requested_by' => $owner->getKey(),
        ]);
        $storedQuantity = DB::table('procurement_request_items')
            ->where('procurement_request_id', $requestId)
            ->where('product_id', $productId)
            ->value('quantity');

        $this->assertSame('2.0000', Decimal::add((string) $storedQuantity, '0'));

        $procurement->submit($workspace, $requestId, $owner);

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        try {
            $procurement->decide($workspace, $requestId, $owner, 'approve', 'تأیید توسط درخواست‌دهنده');
            $this->fail('A requester must never approve their own procurement request.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('procurement_requests', [
                'id' => $requestId,
                'status' => 'awaiting_approval',
            ]);
        }

        $approvalReason = 'درخواست از نظر نیاز سازمانی تأیید شد.';
        $procurement->decide($workspace, $requestId, $manager, 'approve', $approvalReason);
        $approvalEventCount = DB::table('procurement_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('procurement_request_id', $requestId)
            ->where('event_type', 'approval_approved')
            ->count();

        $procurement->decide($workspace, $requestId, $manager, 'approve', $approvalReason);
        $this->assertSame(
            $approvalEventCount,
            DB::table('procurement_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->where('event_type', 'approval_approved')
                ->count(),
            'An exact approval retry must not append another decision event.',
        );

        try {
            $procurement->decide($workspace, $requestId, $manager, 'reject', $approvalReason);
            $this->fail('A decided approval step cannot be replayed as a conflicting rejection.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('decision', $exception->errors());
        }

        $request = DB::table('procurement_requests')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $requestId)
            ->firstOrFail();

        $this->assertSame('approved', $request->status);

        $quoteData = [
            'supplier_party_id' => $supplierId,
            'quote_reference' => 'SUP-Q-0001',
            'currency' => $request->currency,
            'valid_until' => now()->addDays(14)->toDateString(),
            'delivery_lead_days' => 5,
            'price_score' => '90',
            'quality_score' => '85',
            'delivery_score' => '80',
            'evaluation_notes' => 'قیمت و زمان تحویل بررسی شد.',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '2.0000',
                'unit_price' => '11.7500',
            ]],
        ];
        $quoteId = $procurement->addQuote($workspace, $requestId, $manager, $quoteData);
        $retriedQuoteId = $procurement->addQuote($workspace, $requestId, $manager, $quoteData);

        $this->assertSame($quoteId, $retriedQuoteId);
        $this->assertDatabaseCount('procurement_supplier_quotes', 1);
        $this->assertDatabaseCount('procurement_supplier_quote_items', 1);

        $changedQuoteData = $quoteData;
        $changedQuoteData['items'][0]['unit_price'] = '12.0000';

        try {
            $procurement->addQuote($workspace, $requestId, $manager, $changedQuoteData);
            $this->fail('A supplier reference must not be reused for altered commercial terms.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quote_reference', $exception->errors());
        }

        $awardReason = 'بهترین تناسب مستند قیمت و زمان تحویل';
        $procurement->awardQuote($workspace, $requestId, $quoteId, $manager, $awardReason);
        $awardEventCount = DB::table('procurement_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('procurement_request_id', $requestId)
            ->where('event_type', 'quote_awarded')
            ->count();

        $procurement->awardQuote($workspace, $requestId, $quoteId, $manager, $awardReason);
        $this->assertSame(
            $awardEventCount,
            DB::table('procurement_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->where('event_type', 'quote_awarded')
                ->count(),
            'An exact quote-award retry must not append another event or change the budget commitment.',
        );

        try {
            $procurement->awardQuote($workspace, $requestId, $quoteId, $manager, 'علت انتخاب متفاوت');
            $this->fail('An awarded quotation cannot be replayed with a conflicting reason.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('request', $exception->errors());
        }

        $this->assertDatabaseHas('procurement_requests', [
            'id' => $requestId,
            'status' => 'awarded',
            'selected_quote_id' => $quoteId,
        ]);

        $purchaseOrderId = $procurement->convertToPurchaseOrder($workspace, $requestId, $manager);

        $this->assertGreaterThan(0, $purchaseOrderId);
        $procurement->awardQuote($workspace, $requestId, $quoteId, $manager, $awardReason);
        $this->assertSame(
            $awardEventCount,
            DB::table('procurement_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->where('event_type', 'quote_awarded')
                ->count(),
            'Retrying the original award after conversion remains a no-op.',
        );

        $this->assertDatabaseHas('operations_purchase_orders', [
            'id' => $purchaseOrderId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'status' => 'draft',
            'currency' => $request->currency,
        ]);
        $this->assertDatabaseHas('procurement_requests', [
            'id' => $requestId,
            'status' => 'converted',
            'purchase_order_id' => $purchaseOrderId,
        ]);
        $this->assertDatabaseHas('procurement_supplier_quotes', [
            'id' => $quoteId,
            'status' => 'awarded',
            'award_reason' => 'بهترین تناسب مستند قیمت و زمان تحویل',
        ]);
        $this->assertDatabaseHas('procurement_events', [
            'procurement_request_id' => $requestId,
            'event_type' => 'purchase_order_created',
            'to_status' => 'converted',
        ]);
        $this->assertDatabaseHas('procurement_budget_commitments', [
            'procurement_request_id' => $requestId,
            'purchase_order_id' => $purchaseOrderId,
            'status' => 'ordered',
            'amount' => '23.5000',
        ]);

        $purchaseOrderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        // First partial delivery: posting its payable must not reconcile the PO.
        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'procurement-e2e-receipt-0001',
            'items' => [[
                'order_item_id' => $purchaseOrderItemId,
                'quantity' => '1.0000',
            ]],
        ]);
        $firstReceiptId = (int) DB::table('operations_purchase_receipts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $firstReceiptItemId = (int) DB::table('operations_purchase_receipt_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receipt_id', $firstReceiptId)
            ->value('id');
        $procurement->inspectReceiptItem($workspace, $firstReceiptId, $firstReceiptItemId, $owner, [
            'revision' => 0,
            'inspection_status' => 'accepted_with_discrepancy',
            'discrepancy_type' => 'quality',
            'discrepancy_quantity' => '0.2500',
            'reason' => 'PRIVATE-RECEIPT-INSPECTION-REASON',
            'idempotency_key' => 'procurement-e2e-inspection-0001',
        ]);
        $firstPayableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_receipt_id', $firstReceiptId)
            ->value('id');

        $this->assertGreaterThan(0, $firstReceiptId);
        $this->assertGreaterThan(0, $firstReceiptItemId);
        $this->assertGreaterThan(0, $firstPayableId);
        $inspectionExport = $procurement->receiptInspectionExportData($workspace, $owner);
        $this->assertSame(1, $inspectionExport['count']);
        $inspectionRow = $inspectionExport['query']->first();
        $this->assertSame($request->request_number, $inspectionRow->request_number);
        $this->assertSame('accepted_with_discrepancy', $inspectionRow->inspection_status);
        $this->assertSame('quality', $inspectionRow->discrepancy_type);

        $inspectionCsvResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.procurement.reports.receipt-inspections.export', [
                'workspace' => $workspace->getKey(),
            ]));
        $inspectionCsvResponse->assertOk();
        $this->assertEqualsCanonicalizing(
            ['private', 'no-store'],
            array_map('trim', explode(',', (string) $inspectionCsvResponse->headers->get('Cache-Control'))),
        );
        $this->assertSame('nosniff', $inspectionCsvResponse->headers->get('X-Content-Type-Options'));
        $inspectionCsv = $inspectionCsvResponse->streamedContent();
        $this->assertStringContainsString($request->request_number, $inspectionCsv);
        $this->assertStringContainsString('کالای آزمایشی تدارکات', $inspectionCsv);
        $this->assertStringContainsString('عدم انطباق کیفیت', $inspectionCsv);
        $this->assertStringContainsString('1.0000', $inspectionCsv);
        $this->assertStringContainsString('0.2500', $inspectionCsv);
        $this->assertStringNotContainsString('PRIVATE-RECEIPT-INSPECTION-REASON', $inspectionCsv);
        $this->assertStringNotContainsString('11.7500', $inspectionCsv);
        $this->assertStringNotContainsString('12.5000', $inspectionCsv);

        // Restore the scoped tenant after the streamed HTTP response before
        // invoking the financial domain service directly.
        app(CurrentTenant::class)->set($tenant);
        $this->assertDatabaseHas('operations_purchase_orders', [
            'id' => $purchaseOrderId,
            'status' => 'partially_received',
        ]);

        $firstJournalEntryId = app(FinancialDocumentService::class)->postPayable(
            $workspace->getKey(),
            $firstPayableId,
            $owner,
            [],
        );
        $this->assertGreaterThan(0, $firstJournalEntryId);
        $this->assertDatabaseHas('procurement_budget_commitments', [
            'procurement_request_id' => $requestId,
            'status' => 'ordered',
            'reconciled_amount' => '0.0000',
        ]);
        $this->assertSame(
            0,
            DB::table('procurement_events')
                ->where('procurement_request_id', $requestId)
                ->where('event_type', 'budget_commitment_reconciled')
                ->count(),
        );

        // Complete the second half of the same purchase order.
        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'procurement-e2e-receipt-0002',
            'items' => [[
                'order_item_id' => $purchaseOrderItemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $receiptIds = DB::table('operations_purchase_receipts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $this->assertCount(2, $receiptIds);
        $secondReceiptId = $receiptIds[1];
        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_receipt_id', $secondReceiptId)
            ->value('id');

        $this->assertGreaterThan(0, $payableId);
        $this->assertDatabaseHas('operations_purchase_orders', [
            'id' => $purchaseOrderId,
            'status' => 'received',
        ]);
        $this->assertDatabaseHas('procurement_budget_commitments', [
            'procurement_request_id' => $requestId,
            'status' => 'ordered',
            'reconciled_amount' => '0.0000',
        ]);

        // The order is fully received, but the second receipt's payable has not
        // been posted yet. Only posting it may reconcile the full commitment.
        $journalEntryId = app(FinancialDocumentService::class)->postPayable(
            $workspace->getKey(),
            $payableId,
            $owner,
            [],
        );
        $this->assertGreaterThan(0, $journalEntryId);
        $this->assertSame(
            $purchaseOrderId,
            $procurement->convertToPurchaseOrder($workspace, $requestId, $manager),
        );
        $commitment = DB::table('procurement_budget_commitments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('procurement_request_id', $requestId)
            ->first();

        $this->assertSame('reconciled', $commitment->status);
        $this->assertSame('24.0000', Decimal::add((string) $commitment->reconciled_amount, '0'));
        $this->assertSame('0.5000', Decimal::add((string) $commitment->reconciliation_variance, '0'));
        $this->assertSame($owner->getKey(), (int) $commitment->reconciled_by);
        $this->assertNotNull($commitment->reconciled_at);
        $this->assertSame(
            $journalEntryId,
            app(FinancialDocumentService::class)->postPayable(
                $workspace->getKey(),
                $payableId,
                $owner,
                [],
            ),
            'Posting retry returns the original journal entry.',
        );
        $this->assertSame(
            1,
            DB::table('procurement_events')
                ->where('procurement_request_id', $requestId)
                ->where('event_type', 'budget_commitment_reconciled')
                ->count(),
        );
        $physicalBalance = DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->first(['quantity', 'reserved_quantity']);
        $this->assertSame('2.0000', Decimal::add((string) $physicalBalance->quantity, '0'));
        $this->assertSame('0.0000', Decimal::add((string) $physicalBalance->reserved_quantity, '0'));
        $this->assertSame(
            2,
            DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('product_id', $productId)
                ->where('type', 'purchase_receipt')
                ->count(),
            'Two receipts create two stock movements; payable posting creates none.',
        );
        $this->assertSame(
            2,
            DB::table('financial_payables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_order_id', $purchaseOrderId)
                ->whereNotNull('journal_entry_id')
                ->count(),
        );
        $this->assertDatabaseHas('financial_payables', [
            'id' => $payableId,
            'status' => 'open',
            'journal_entry_id' => $journalEntryId,
        ]);
        $this->assertDatabaseHas('procurement_events', [
            'procurement_request_id' => $requestId,
            'event_type' => 'budget_commitment_reconciled',
            'to_status' => 'converted',
        ]);

        $overBudgetRequestId = $procurement->createDraft($workspace, $owner, [
            'warehouse_id' => $warehouseId,
            'budget_id' => $budget->getKey(),
            'required_by' => now()->addWeek()->toDateString(),
            'purpose' => 'درخواست بیش از مانده پس از تطبیق',
            'justification' => 'مبلغ واقعی خرید قبلی باید همچنان ظرفیت بودجه را مصرف کند.',
            'idempotency_key' => 'procurement-after-reconcile-over-budget',
            'items' => [[
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => '1.0000',
                'estimated_unit_price' => '980.0000',
            ]],
        ]);

        try {
            $procurement->submit($workspace, $overBudgetRequestId, $owner);
            $this->fail('A reconciled payable must continue consuming the approved budget amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('budget_id', $exception->errors());
        }

        $this->assertDatabaseHas('procurement_requests', [
            'id' => $overBudgetRequestId,
            'status' => 'draft',
        ]);
        $this->assertDatabaseMissing('procurement_budget_commitments', [
            'procurement_request_id' => $overBudgetRequestId,
        ]);

        $this->assertSame(
            $purchaseOrderId,
            $procurement->convertToPurchaseOrder($workspace, $requestId, $manager),
            'Retried conversion must return the already-linked purchase order.',
        );
        $this->assertSame(
            1,
            DB::table('operations_purchase_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', 'procurement-'.$requestId.'-r5')
                ->count(),
        );
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function businessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری تدارکات'],
            [
                'name' => 'سازمان تدارکات',
                'business_type' => 'retail',
            ],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}
