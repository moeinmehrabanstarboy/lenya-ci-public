<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\AiConversation;
use App\Models\FinancialBudget;
use App\Models\FinancialCategory;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\SetFinancialReferenceStatus;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class FinancialBudgetActionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_expense_category_read_and_budget_create_status_are_approval_gated(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه زیرساخت آزمایشی',
        );

        $categories = app(ToolRegistry::class)->preview('finance.categories.read', [], $context);
        $this->assertContains($category->getKey(), array_column($categories['categories'], 'category_id'));

        $actions = app(ActionLifecycleService::class);
        $create = $actions->createPreview(
            'finance.budget.create',
            [
                'name' => 'بودجه زیرساخت آزمایشی',
                'category_id' => (int) $category->getKey(),
                'target_amount' => '1200.0000',
                'currency' => 'USD',
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-12-31',
            ],
            'finance-budget-create-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $create->status);
        $this->assertSame(0, FinancialBudget::query()->where('workspace_id', $workspace->getKey())->count());

        $actions->approve($create->public_id, $create->snapshot_hash, $context);
        $created = $actions->execute($create->public_id, $create->snapshot_hash, $context);
        $this->assertSame('completed', $created->status);
        $this->assertSame('بودجه زیرساخت آزمایشی', $created->result['name']);

        $budget = FinancialBudget::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($created->result['record_id'])
            ->firstOrFail();
        $this->assertTrue($budget->is_active);

        $status = $actions->createPreview(
            'finance.budget.status.set',
            ['budget_id' => (int) $budget->getKey(), 'is_active' => false],
            'finance-budget-status-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $status->status);
        $actions->approve($status->public_id, $status->snapshot_hash, $context);
        $deactivated = $actions->execute($status->public_id, $status->snapshot_hash, $context);
        $this->assertSame('completed', $deactivated->status);
        $this->assertFalse($budget->fresh()->is_active);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.budget.created',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.budget.status_changed',
        ]);
    }

    public function test_financial_category_creation_requires_approval_and_is_visible_in_directory(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);

        $preview = $actions->createPreview(
            'finance.category.create',
            ['type' => 'expense', 'name' => 'هزینه خدمات ابری'],
            'finance-category-create-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $preview->status);
        $actions->approve($preview->public_id, $preview->snapshot_hash, $context);
        $created = $actions->execute($preview->public_id, $preview->snapshot_hash, $context);

        $this->assertSame('completed', $created->status);
        $this->assertSame('هزینه خدمات ابری', $created->result['name']);
        $this->assertDatabaseHas('financial_categories', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'هزینه خدمات ابری',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $directory = app(ToolRegistry::class)->preview('finance.categories.read', [], $context);
        $createdCategory = collect($directory['categories'])->firstWhere('category_id', $created->result['record_id']);
        $this->assertNotNull($createdCategory);
        $this->assertSame('expense', $createdCategory['type']);
    }

    public function test_category_directory_includes_inactive_records_and_status_changes_require_approval(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه مرکز داده',
        );
        $registry = app(ToolRegistry::class);
        $actions = app(ActionLifecycleService::class);

        $directory = $registry->preview('finance.categories.read', [
            'type' => 'expense',
            'is_active' => true,
        ], $context);
        $record = collect($directory['categories'])->firstWhere('category_id', $category->getKey());
        $this->assertNotNull($record);
        $this->assertTrue($record['is_active']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $record['expected_revision']);

        $encoded = json_encode($directory, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['tenant_id', 'workspace_id', 'created_by', 'updated_at'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }

        $deactivate = $actions->createPreview(
            'finance.category.status.set',
            [
                'category_id' => $record['category_id'],
                'expected_revision' => $record['expected_revision'],
                'is_active' => false,
            ],
            'finance-category-status-off-preview-0001',
            $context,
        );
        $this->assertSame('pending_approval', $deactivate->status);
        $this->assertTrue($category->fresh()->is_active);

        $actions->approve($deactivate->public_id, $deactivate->snapshot_hash, $context);
        $deactivated = $actions->execute($deactivate->public_id, $deactivate->snapshot_hash, $context);
        $this->assertSame('completed', $deactivated->status);
        $this->assertFalse($category->fresh()->is_active);
        $this->assertFalse($deactivated->result['is_active']);

        $inactiveDirectory = $registry->preview('finance.categories.read', [
            'type' => 'expense',
            'is_active' => false,
        ], $context);
        $inactiveRecord = collect($inactiveDirectory['categories'])->firstWhere('category_id', $category->getKey());
        $this->assertNotNull($inactiveRecord);
        $this->assertFalse($inactiveRecord['is_active']);

        $activate = $actions->createPreview(
            'finance.category.status.set',
            [
                'category_id' => $inactiveRecord['category_id'],
                'expected_revision' => $inactiveRecord['expected_revision'],
                'is_active' => true,
            ],
            'finance-category-status-on-preview-0001',
            $context,
        );
        $this->assertSame('pending_approval', $activate->status);
        $actions->approve($activate->public_id, $activate->snapshot_hash, $context);
        $activated = $actions->execute($activate->public_id, $activate->snapshot_hash, $context);
        $this->assertSame('completed', $activated->status);
        $this->assertTrue($category->fresh()->is_active);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.category.status_changed',
            'subject_id' => $category->getKey(),
        ]);
    }

    public function test_category_status_rejects_stale_revisions_and_system_category_deactivation(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد قراردادها',
        );
        $directory = app(ToolRegistry::class)->preview('finance.categories.read', [], $context);
        $record = collect($directory['categories'])->firstWhere('category_id', $category->getKey());
        $this->assertNotNull($record);

        DB::table('financial_categories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $category->getKey())
            ->update(['name' => 'درآمد قراردادهای اصلاح‌شده', 'updated_at' => now()->addSecond()]);

        $this->expectException(ValidationException::class);
        app(ActionLifecycleService::class)->createPreview(
            'finance.category.status.set',
            [
                'category_id' => $record['category_id'],
                'expected_revision' => $record['expected_revision'],
                'is_active' => false,
            ],
            'finance-category-stale-status-preview-0001',
            $context,
        );
    }

    public function test_system_financial_category_cannot_be_deactivated_through_domain_status_service(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessContext();
        $systemCategory = FinancialCategory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'type' => 'expense',
            'name' => 'دسته پیش‌فرض سیستمی',
            'icon' => 'shapes',
            'color' => '#64748b',
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->expectException(ValidationException::class);
        app(SetFinancialReferenceStatus::class)->setCategoryStatus(
            $workspace,
            $systemCategory,
            $owner,
            false,
        );
    }

    public function test_overlapping_active_budget_is_rejected_before_preview_approval(): void
    {
        [$owner, , $workspace, $context] = $this->createBusinessContext();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه اجاره آزمایشی',
        );
        app(CreateFinancialBudget::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'بودجه موجود',
                'category_id' => $category->getKey(),
                'target_amount' => '500.0000',
                'currency' => 'USD',
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-12-31',
            ],
        );

        $this->expectException(ValidationException::class);
        app(ActionLifecycleService::class)->createPreview(
            'finance.budget.create',
            [
                'name' => 'بودجه هم‌پوشان',
                'category_id' => (int) $category->getKey(),
                'target_amount' => '900.0000',
                'currency' => 'USD',
                'starts_on' => '2026-06-01',
                'ends_on' => '2027-01-31',
            ],
            'finance-budget-overlap-action-0001',
            $context,
        );
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>} */
    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری بودجه'],
            ['name' => 'سازمان بودجه', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);
        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Financial budget lifecycle',
        ]);

        return [
            $owner,
            $tenant,
            $workspace,
            [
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
            ],
        ];
    }
}
