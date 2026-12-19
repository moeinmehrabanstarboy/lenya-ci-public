<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsContextFactory;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Models\AiActionRun;
use App\Ai\Actions\Providers\PersonalFinancePageReadToolProvider;
use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Models\AiConversation;
use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\FinancialCategory;
use App\Models\LedgerEntry;
use App\Models\PersonalSavingGoal;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\CreatePersonalSavingGoal;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PersonalFinanceActionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_private_owner_budget_action_is_visible_previewed_and_executed_only_after_explicit_approval(): void
    {
        [$owner, $tenant, $workspace, $conversation, $context] = $this->createPrivateOwnerContext();
        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه شخصی آزمایشی',
        );
        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $definitions = app(AiExtensionRegistry::class)->toolDefinitions($context);
        $this->assertContains('personal.finance.budget.create', array_column($definitions, 'key'));
        $this->assertContains('personal.finance.goal.create', array_column($definitions, 'key'));

        $ledgerBefore = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createForChat('personal.finance.budget.create', [
            'name' => 'بودجه شخصی آزمایشی',
            'category_id' => (int) $category->getKey(),
            'target_amount' => '250.0000',
            'currency' => 'EUR',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ], $context);

        $this->assertSame('pending_approval', $preview['status']);
        $this->assertSame(0, FinancialBudget::query()->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame($ledgerBefore, LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $approvalContext = $this->ownerActionContext($owner, $preview['id']);
        try {
            $actions->execute($preview['id'], $preview['snapshot_hash'], $approvalContext);
            $this->fail('A personal budget must not execute before explicit approval.');
        } catch (ValidationException) {
            $this->assertSame('pending_approval', $actions->find($preview['id'], $approvalContext)->status);
            $this->assertSame(0, FinancialBudget::query()->where('workspace_id', $workspace->getKey())->count());
        }

        $approved = $actions->approve($preview['id'], $preview['snapshot_hash'], $approvalContext);
        $this->assertSame('approved', $approved->status);
        $completed = $actions->execute($preview['id'], $preview['snapshot_hash'], $approvalContext);

        $this->assertSame('completed', $completed->status);
        $this->assertSame('بودجه شخصی آزمایشی', $completed->result['name']);
        $this->assertDatabaseHas('financial_budgets', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'بودجه شخصی آزمایشی',
            'currency' => 'EUR',
        ]);
        $this->assertSame($ledgerBefore, LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame('completed', AiActionRun::query()
            ->where('public_id', $preview['id'])
            ->value('status'));
    }

    public function test_private_owner_savings_goal_is_previewed_and_requires_approval_without_moving_money(): void
    {
        [$owner, $tenant, $workspace, , $context] = $this->createPrivateOwnerContext();
        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب هدف شخصی آزمایشی',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $ledgerBefore = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createForChat('personal.finance.goal.create', [
            'name' => 'هدف پس‌انداز آزمایشی',
            'financial_account_id' => (int) $account->getKey(),
            'target_amount' => '500.0000',
            'target_date' => '2027-12-31',
        ], $context);

        $this->assertSame('pending_approval', $preview['status']);
        $this->assertSame(0, PersonalSavingGoal::query()->where('workspace_id', $workspace->getKey())->count());
        $approvalContext = $this->ownerActionContext($owner, $preview['id']);

        $actions->approve($preview['id'], $preview['snapshot_hash'], $approvalContext);
        $completed = $actions->execute($preview['id'], $preview['snapshot_hash'], $approvalContext);

        $this->assertSame('completed', $completed->status);
        $this->assertDatabaseHas('personal_saving_goals', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'financial_account_id' => $account->getKey(),
            'name' => 'هدف پس‌انداز آزمایشی',
        ]);
        $this->assertSame($ledgerBefore, LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_private_owner_can_create_personal_finance_category_only_after_approval(): void
    {
        [$owner, $tenant, $workspace, , $context] = $this->createPrivateOwnerContext();

        $definitions = app(AiExtensionRegistry::class)->toolDefinitions($context);
        $this->assertContains('personal.finance.category.create', array_column($definitions, 'key'));

        $categoryCount = DB::table('financial_categories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $ledgerCount = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createForChat('personal.finance.category.create', [
            'category_type' => 'expense',
            'name' => 'هزینه‌های روزانه',
        ], [...$context, 'request_id' => (string) Str::uuid()]);

        $this->assertSame('pending_approval', $preview['status']);
        $this->assertSame($categoryCount, DB::table('financial_categories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $approval = $this->ownerActionContext($owner, $preview['id']);
        $actions->approve($preview['id'], $preview['snapshot_hash'], $approval);
        $completed = $actions->execute($preview['id'], $preview['snapshot_hash'], $approval);

        $this->assertSame('completed', $completed->status);
        $this->assertSame('created', $completed->result['status']);
        $this->assertSame('expense', $completed->result['category_type']);
        $this->assertSame('هزینه‌های روزانه', $completed->result['name']);
        $this->assertDatabaseHas('financial_categories', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'type' => 'expense',
            'name' => 'هزینه‌های روزانه',
            'is_active' => true,
            'is_system' => false,
        ]);

        try {
            $actions->createForChat('personal.finance.category.create', [
                'category_type' => 'expense',
                'name' => 'هزینه‌های روزانه',
            ], [...$context, 'request_id' => (string) Str::uuid()]);

            $this->fail('A duplicate personal finance category must be rejected during preview.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('name', $exception->errors());
        }

        $this->assertSame($ledgerCount, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_private_owner_can_update_budget_and_goal_metadata_only_after_approval_and_fresh_revision(): void
    {
        [$owner, $tenant, $workspace, , $context] = $this->createPrivateOwnerContext();

        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);

        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه بودجه شخصی',
        );
        $budget = app(CreateFinancialBudget::class)->execute($workspace, $owner, [
            'name' => 'بودجه اولیه',
            'category_id' => (int) $category->getKey(),
            'target_amount' => '250.0000',
            'currency' => 'EUR',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب هدف پس‌انداز',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        $goal = app(CreatePersonalSavingGoal::class)->execute($workspace, $owner, [
            'name' => 'هدف اولیه',
            'financial_account_id' => (int) $account->getKey(),
            'target_amount' => '700.0000',
            'target_date' => '2027-12-31',
        ]);

        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $definitions = app(AiExtensionRegistry::class)->toolDefinitions($context);
        $keys = array_column($definitions, 'key');
        $this->assertContains('personal.finance.budget.update', $keys);
        $this->assertContains('personal.finance.goal.update', $keys);

        $reads = app(PersonalFinancePageReadToolProvider::class);
        $budgetRead = $reads->preview('personal.finance.budgets.read', [], $context);
        $budgetItem = collect($budgetRead['items'])->firstWhere('selector_id', (int) $budget->getKey());
        $this->assertNotNull($budgetItem);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $budgetItem['expected_revision']);

        // Keep the correct tenant active for tenant-scoped assertions and model refreshes.
        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);

        $ledgerBefore = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $actions = app(ActionLifecycleService::class);

        // A concurrent edit invalidates the revision emitted by the previous read.
        $budget->forceFill(['name' => 'بودجه با تغییر همزمان'])->save();
        try {
            $actions->createForChat('personal.finance.budget.update', [
                'budget_selector_id' => (int) $budgetItem['selector_id'],
                'expected_revision' => $budgetItem['expected_revision'],
                'name' => 'تغییر با نسخه قدیمی',
                'target_amount' => '300.0000',
            ], [...$context, 'request_id' => (string) Str::uuid()]);

            $this->fail('A stale budget revision must be rejected before creating an action.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('expected_revision', $exception->errors());
        }
        $this->assertSame('بودجه با تغییر همزمان', $budget->fresh()->name);

        $budgetRead = $reads->preview('personal.finance.budgets.read', [], $context);
        $budgetItem = collect($budgetRead['items'])->firstWhere('selector_id', (int) $budget->getKey());
        $budgetPreview = $actions->createForChat('personal.finance.budget.update', [
            'budget_selector_id' => (int) $budgetItem['selector_id'],
            'expected_revision' => $budgetItem['expected_revision'],
            'name' => 'بودجه ماهانه خانه',
            'target_amount' => '325.5000',
        ], [...$context, 'request_id' => (string) Str::uuid()]);

        $this->assertSame('pending_approval', $budgetPreview['status']);
        $this->assertSame('بودجه با تغییر همزمان', $budget->fresh()->name);
        $this->assertSame('250.0000', $budget->fresh()->target_amount);

        $budgetApproval = $this->ownerActionContext($owner, $budgetPreview['id']);
        $actions->approve($budgetPreview['id'], $budgetPreview['snapshot_hash'], $budgetApproval);
        $budgetDone = $actions->execute($budgetPreview['id'], $budgetPreview['snapshot_hash'], $budgetApproval);

        $this->assertSame('completed', $budgetDone->status);
        $this->assertSame('بودجه ماهانه خانه', $budgetDone->result['name']);
        $this->assertSame('325.5000', $budget->fresh()->target_amount);
        $this->assertSame('EUR', $budget->fresh()->currency);
        $this->assertSame($category->getKey(), $budget->fresh()->category_id);

        $goalRead = $reads->preview('personal.finance.goals.read', [], $context);
        $goalItem = collect($goalRead['items'])->firstWhere('selector_id', (int) $goal->getKey());
        $this->assertNotNull($goalItem);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $goalItem['expected_revision']);

        $goalPreview = $actions->createForChat('personal.finance.goal.update', [
            'goal_selector_id' => (int) $goalItem['selector_id'],
            'expected_revision' => $goalItem['expected_revision'],
            'name' => 'هدف سفر',
            'target_amount' => '950.0000',
        ], [...$context, 'request_id' => (string) Str::uuid()]);

        $this->assertSame('pending_approval', $goalPreview['status']);
        $this->assertSame('هدف اولیه', $goal->fresh()->name);
        $goalApproval = $this->ownerActionContext($owner, $goalPreview['id']);
        $actions->approve($goalPreview['id'], $goalPreview['snapshot_hash'], $goalApproval);
        $goalDone = $actions->execute($goalPreview['id'], $goalPreview['snapshot_hash'], $goalApproval);

        $this->assertSame('completed', $goalDone->status);
        $this->assertSame('هدف سفر', $goalDone->result['name']);
        $this->assertSame('950.0000', $goal->fresh()->target_amount);
        $this->assertSame($account->getKey(), $goal->fresh()->financial_account_id);
        $this->assertSame('2027-12-31', $goal->fresh()->target_date?->toDateString());

        $this->assertSame($ledgerBefore, LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.budget.updated',
            'subject_id' => $budget->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.saving_goal.updated',
            'subject_id' => $goal->getKey(),
        ]);

        $budgetAudit = DB::table('audit_events')
            ->where('event_key', 'financial.budget.updated')
            ->where('subject_id', $budget->getKey())
            ->first(['metadata']);
        $goalAudit = DB::table('audit_events')
            ->where('event_key', 'financial.saving_goal.updated')
            ->where('subject_id', $goal->getKey())
            ->first(['metadata']);

        $this->assertSame(['changed_fields' => ['name', 'target_amount']], json_decode($budgetAudit->metadata, true, 512, JSON_THROW_ON_ERROR));
        $this->assertSame(['changed_fields' => ['name', 'target_amount']], json_decode($goalAudit->metadata, true, 512, JSON_THROW_ON_ERROR));
    }

    public function test_private_personal_finance_action_cannot_be_approved_by_another_user(): void
    {
        [$owner, $tenant, $workspace, , $context] = $this->createPrivateOwnerContext();
        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'دسته تست مجوز شخصی',
        );
        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $preview = app(ActionLifecycleService::class)->createForChat(
            'personal.finance.budget.create',
            [
                'name' => 'بودجه تست مجوز شخصی',
                'category_id' => (int) $category->getKey(),
                'target_amount' => '10.0000',
                'currency' => 'EUR',
                'starts_on' => '2026-01-01',
                'ends_on' => '2026-12-31',
            ],
            $context,
        );

        $otherUser = User::factory()->create();
        $request = Request::create('/api/ai/v1/actions/'.$preview['id']);
        $request->setUserResolver(fn (): User => $otherUser);
        $request->attributes->set('ai_request_id', (string) Str::uuid());

        $this->expectException(AuthorizationException::class);
        app(ActionsContextFactory::class)->fromRequest($request, $preview['id']);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: AiConversation, 4: array<string, mixed>}
     */
    public function test_private_owner_can_activate_and_deactivate_budgets_and_saving_goals_only_after_approval(): void
    {
        [$owner, $tenant, $workspace, , $context] = $this->createPrivateOwnerContext();

        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);

        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه وضعیت بودجه',
        );
        $budget = app(CreateFinancialBudget::class)->execute($workspace, $owner, [
            'name' => 'بودجه قابل تغییر وضعیت',
            'category_id' => (int) $category->getKey(),
            'target_amount' => '350.0000',
            'currency' => 'EUR',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب هدف وضعیت',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        $goal = app(CreatePersonalSavingGoal::class)->execute($workspace, $owner, [
            'name' => 'هدف قابل تغییر وضعیت',
            'financial_account_id' => (int) $account->getKey(),
            'target_amount' => '800.0000',
        ]);

        app(CurrentWorkspace::class)->set(null);
        app(CurrentTenant::class)->set(null);

        $definitions = app(AiExtensionRegistry::class)->toolDefinitions($context);
        $keys = array_column($definitions, 'key');
        $this->assertContains('personal.finance.budget.status.update', $keys);
        $this->assertContains('personal.finance.goal.status.update', $keys);

        $ledgerBefore = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $actions = app(ActionLifecycleService::class);

        $budgetPreview = $actions->createForChat('personal.finance.budget.status.update', [
            'budget_selector_id' => (int) $budget->getKey(),
            'expected_is_active' => true,
            'is_active' => false,
        ], $context);
        $this->assertSame('pending_approval', $budgetPreview['status']);
        $this->assertTrue($budget->fresh()->is_active);

        $budgetApproval = $this->ownerActionContext($owner, $budgetPreview['id']);
        $actions->approve($budgetPreview['id'], $budgetPreview['snapshot_hash'], $budgetApproval);
        $budgetDone = $actions->execute($budgetPreview['id'], $budgetPreview['snapshot_hash'], $budgetApproval);
        $this->assertSame('completed', $budgetDone->status);
        $this->assertSame('inactive', $budgetDone->result['status']);
        $this->assertFalse($budget->fresh()->is_active);

        $context['request_id'] = (string) Str::uuid();
        $goalPreview = $actions->createForChat('personal.finance.goal.status.update', [
            'goal_selector_id' => (int) $goal->getKey(),
            'expected_is_active' => true,
            'is_active' => false,
        ], $context);
        $this->assertSame('pending_approval', $goalPreview['status']);
        $this->assertTrue($goal->fresh()->is_active);

        $goalApproval = $this->ownerActionContext($owner, $goalPreview['id']);
        $actions->approve($goalPreview['id'], $goalPreview['snapshot_hash'], $goalApproval);
        $goalDone = $actions->execute($goalPreview['id'], $goalPreview['snapshot_hash'], $goalApproval);
        $this->assertSame('completed', $goalDone->status);
        $this->assertSame('inactive', $goalDone->result['status']);
        $this->assertFalse($goal->fresh()->is_active);

        $this->assertSame($ledgerBefore, LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.budget.status_changed',
            'subject_id' => $budget->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.saving_goal.status_changed',
            'subject_id' => $goal->getKey(),
        ]);
    }

    public function test_private_owner_can_create_rename_and_deactivate_personal_accounts_only_after_approval(): void
    {
        [$owner, $tenant, $workspace, , $context] = $this->createPrivateOwnerContext();

        $ledgerBefore = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $actions = app(ActionLifecycleService::class);

        $create = $actions->createForChat('personal.finance.account.create', [
            'name' => 'حساب نقدی شخصی',
            'type' => 'cash',
            'currency' => 'EUR',
        ], [...$context, 'request_id' => (string) Str::uuid()]);

        $this->assertSame('pending_approval', $create['status']);
        $this->assertSame(0, FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $createApproval = $this->ownerActionContext($owner, $create['id']);
        $actions->approve($create['id'], $create['snapshot_hash'], $createApproval);
        $created = $actions->execute($create['id'], $create['snapshot_hash'], $createApproval);

        $this->assertSame('completed', $created->status);
        $this->assertSame('created', $created->result['status']);
        $this->assertSame('EUR', $created->result['currency']);

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'حساب نقدی شخصی')
            ->firstOrFail();

        $this->assertNull($account->branch_id);
        $this->assertNull($account->institution_name);
        $this->assertNull($account->reference_hint);

        $accountsRead = app(PersonalFinancePageReadToolProvider::class)->preview(
            'personal.finance.accounts.read',
            [],
            $context,
        );
        $accountItem = collect($accountsRead['items'])->firstWhere('selector_id', (int) $account->getKey());

        $this->assertNotNull($accountItem);
        $this->assertSame($account->revisionFingerprint(), $accountItem['expected_revision']);
        $this->assertArrayNotHasKey('institution_name', $accountItem);
        $this->assertArrayNotHasKey('reference_hint', $accountItem);

        // A stale model-held revision must never be allowed to rename the account.
        try {
            $actions->createForChat('personal.finance.account.update', [
                'account_selector_id' => (int) $account->getKey(),
                'expected_revision' => str_repeat('0', 64),
                'name' => 'نام قدیمی نباید اعمال شود',
            ], [...$context, 'request_id' => (string) Str::uuid()]);

            $this->fail('A stale personal account revision must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('expected_revision', $exception->errors());
        }

        $this->assertSame('حساب نقدی شخصی', $account->fresh()->name);

        $update = $actions->createForChat('personal.finance.account.update', [
            'account_selector_id' => (int) $account->getKey(),
            'expected_revision' => $accountItem['expected_revision'],
            'name' => 'حساب روزمره شخصی',
        ], [...$context, 'request_id' => (string) Str::uuid()]);

        $this->assertSame('pending_approval', $update['status']);
        $this->assertSame('حساب نقدی شخصی', $account->fresh()->name);

        $updateApproval = $this->ownerActionContext($owner, $update['id']);
        $actions->approve($update['id'], $update['snapshot_hash'], $updateApproval);
        $updated = $actions->execute($update['id'], $update['snapshot_hash'], $updateApproval);

        $this->assertSame('completed', $updated->status);
        $this->assertSame('حساب روزمره شخصی', $updated->result['name']);
        $account->refresh();
        $this->assertSame('cash', $account->type);
        $this->assertSame('EUR', $account->currency);

        $status = $actions->createForChat('personal.finance.account.status.update', [
            'account_selector_id' => (int) $account->getKey(),
            'expected_revision' => $account->revisionFingerprint(),
            'is_active' => false,
        ], [...$context, 'request_id' => (string) Str::uuid()]);

        $this->assertSame('pending_approval', $status['status']);
        $this->assertTrue($account->fresh()->is_active);

        $statusApproval = $this->ownerActionContext($owner, $status['id']);
        $actions->approve($status['id'], $status['snapshot_hash'], $statusApproval);
        $deactivated = $actions->execute($status['id'], $status['snapshot_hash'], $statusApproval);

        $this->assertSame('completed', $deactivated->status);
        $this->assertSame('inactive', $deactivated->result['status']);
        $this->assertFalse($account->fresh()->is_active);

        $this->assertSame($ledgerBefore, LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.account.created',
            'subject_id' => $account->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.account.updated',
            'subject_id' => $account->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.account.status_changed',
            'subject_id' => $account->getKey(),
        ]);
    }

    private function createPrivateOwnerContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'scope' => 'private',
            'title' => 'Personal Finance AI lifecycle test',
        ]);

        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'conversation_tenant_id' => null,
            'conversation_workspace_id' => null,
            'conversation_id' => (string) $conversation->getKey(),
            'conversation_scope' => 'private',
            'user' => $owner,
            'tenant' => null,
            'workspace' => null,
            'user_message' => 'برای فضای مالی شخصی یک برنامه ایجاد کن.',
        ];

        return [$owner, $tenant, $workspace, $conversation, $context];
    }

    /**
     * Resolve the personal owner context from an existing, owner-scoped action.
     *
     * @return array<string, mixed>
     */
    private function ownerActionContext(User $owner, string $publicId): array
    {
        $request = Request::create('/api/ai/v1/actions/'.$publicId);
        $request->setUserResolver(fn (): User => $owner);
        $request->attributes->set('ai_request_id', (string) Str::uuid());

        return app(ActionsContextFactory::class)->fromRequest($request, $publicId);
    }
}
