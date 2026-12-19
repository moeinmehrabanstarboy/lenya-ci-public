<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsContextFactory;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\PersonalFinanceActionToolProvider;
use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Models\AiConversation;
use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\PersonalSavingGoal;
use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\EnsureDefaultFinancialCategories;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PersonalFinanceActionToolProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_private_owner_can_create_a_budget_only_after_preview_and_approval(): void
    {
        [$owner, $tenant, $workspace, $conversation, $context, $categoryId] = $this->createPersonalContext();

        $provider = app(PersonalFinanceActionToolProvider::class);
        $definitions = $provider->definitions($context);
        $this->assertContains(
            'personal.finance.budget.create',
            array_column($definitions, 'key'),
        );

        $modelCatalogKeys = array_column(
            app(AiExtensionRegistry::class)->toolDefinitions($context),
            'key',
        );
        $this->assertContains('personal.finance.budget.create', $modelCatalogKeys);
        $this->assertContains('personal.finance.goal.create', $modelCatalogKeys);

        $read = app(AiExtensionRegistry::class)->preview(
            'personal.finance.budgets.read',
            [],
            $context,
        );
        $this->assertContains(
            $categoryId,
            array_column($read['result']['available_categories'], 'selector_id'),
        );

        $budgetCountBefore = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $startsOn = now()->addDay()->toDateString();
        $endsOn = now()->addDays(30)->toDateString();
        $arguments = [
            'name' => 'بودجه خوراک ماه آینده',
            'category_id' => $categoryId,
            'target_amount' => '2500000.0000',
            'currency' => 'IRR',
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
        ];

        $preview = app(ActionLifecycleService::class)->createForChat(
            'personal.finance.budget.create',
            $arguments,
            $context,
        );

        $this->assertSame('pending_approval', $preview['status']);
        $this->assertStringContainsString('بودجه خوراک ماه آینده', $preview['summary']);
        $this->assertSame($budgetCountBefore, FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertNull(app(CurrentTenant::class)->id());
        $this->assertNull(app(CurrentWorkspace::class)->id());

        $actionContext = $this->approvalContext($owner, $preview['id']);
        try {
            $lifecycle = app(ActionLifecycleService::class);
            $approved = $lifecycle->approve(
                $preview['id'],
                $preview['snapshot_hash'],
                $actionContext,
            );
            $this->assertSame('approved', $approved->status);

            $completed = $lifecycle->execute(
                $preview['id'],
                $preview['snapshot_hash'],
                $actionContext,
            );

            $this->assertSame('completed', $completed->status);
            $this->assertSame('created', $completed->result['status']);
            $this->assertSame('بودجه خوراک ماه آینده', $completed->result['name']);
            $this->assertSame('IRR', $completed->result['currency']);
            $this->assertDatabaseHas('financial_budgets', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'category_id' => $categoryId,
                'name' => 'بودجه خوراک ماه آینده',
                'currency' => 'IRR',
            ]);
            $createdBudget = FinancialBudget::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('name', 'بودجه خوراک ماه آینده')
                ->firstOrFail();
            $this->assertSame('2500000.0000', (string) $createdBudget->target_amount);
            $this->assertSame($startsOn, $createdBudget->starts_on->toDateString());
            $this->assertSame($endsOn, $createdBudget->ends_on->toDateString());
            $this->assertTrue($createdBudget->is_active);

            $replayed = $lifecycle->execute(
                $preview['id'],
                $preview['snapshot_hash'],
                $actionContext,
            );
            $this->assertSame('completed', $replayed->status);
            $this->assertSame(1, FinancialBudget::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('name', 'بودجه خوراک ماه آینده')
                ->count());
        } finally {
            app(CurrentWorkspace::class)->set(null);
            app(CurrentTenant::class)->set(null);
        }

        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_private_owner_can_create_a_savings_goal_without_moving_money(): void
    {
        [$owner, $tenant, $workspace, $conversation, $context] = $this->createPersonalContext(true);

        $read = app(AiExtensionRegistry::class)->preview(
            'personal.finance.goals.read',
            [],
            $context,
        );
        $accounts = $read['result']['available_accounts'];
        $this->assertNotEmpty($accounts);
        $accountId = (int) $accounts[0]['selector_id'];

        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $lineCountBefore = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $preview = app(ActionLifecycleService::class)->createForChat(
            'personal.finance.goal.create',
            [
                'name' => 'پس‌انداز سفر',
                'financial_account_id' => $accountId,
                'target_amount' => '750.0000',
                ],
            $context,
        );

        $this->assertSame('pending_approval', $preview['status']);
        $this->assertStringContainsString('پس‌انداز سفر', $preview['summary']);
        $this->assertDatabaseMissing('personal_saving_goals', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'financial_account_id' => $accountId,
        ]);

        $actionContext = $this->approvalContext($owner, $preview['id']);
        try {
            $lifecycle = app(ActionLifecycleService::class);
            $lifecycle->approve($preview['id'], $preview['snapshot_hash'], $actionContext);
            $completed = $lifecycle->execute($preview['id'], $preview['snapshot_hash'], $actionContext);

            $this->assertSame('completed', $completed->status);
            $this->assertSame('created', $completed->result['status']);
            $this->assertSame('پس‌انداز سفر', $completed->result['name']);
            $this->assertArrayNotHasKey('target_date', $completed->result);
            $this->assertDatabaseHas('personal_saving_goals', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'financial_account_id' => $accountId,
                'name' => 'پس‌انداز سفر',
                'target_amount' => '750.0000',
                'is_active' => true,
            ]);
        } finally {
            app(CurrentWorkspace::class)->set(null);
            app(CurrentTenant::class)->set(null);
        }

        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame($lineCountBefore, DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_personal_recurring_reminders_require_owner_approval_and_never_post_ledger_entries(): void
    {
        [$owner, $tenant, $workspace, $conversation, $context, $categoryId] = $this->createPersonalContext();

        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب یادآور شخصی',
            'type' => 'bank',
            'currency' => 'IRR',
        ]);
        app(CurrentWorkspace::class)->set(null);
        app(CurrentTenant::class)->set(null);

        $modelCatalogKeys = array_column(
            app(AiExtensionRegistry::class)->toolDefinitions($context),
            'key',
        );
        foreach ([
            'personal.finance.recurring.create',
            'personal.finance.recurring.status.update',
            'personal.finance.recurring.occurrence.review',
        ] as $key) {
            $this->assertContains($key, $modelCatalogKeys);
        }

        $read = app(AiExtensionRegistry::class)->preview('personal.finance.recurring.read', [], $context);
        $this->assertFalse($read['result']['automatic_posting_enabled']);
        $this->assertContains(
            (int) $account->getKey(),
            array_column($read['result']['available_accounts'], 'selector_id'),
        );
        $this->assertContains(
            (int) $categoryId,
            array_column($read['result']['available_categories'], 'selector_id'),
        );

        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $ruleCountBefore = DB::table('personal_finance_recurring_rules')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $startDate = now()->addDay()->toDateString();
        $lifecycle = app(ActionLifecycleService::class);

        $context['request_id'] = (string) Str::uuid();
        $createPreview = $lifecycle->createForChat('personal.finance.recurring.create', [
            'title' => 'یادآور هزینه ماهانه',
            'type' => 'expense',
            'amount' => '125000.0000',
            'currency' => 'IRR',
            'cadence' => 'monthly',
            'start_date' => $startDate,
            'timezone' => 'Europe/Berlin',
            'financial_account_id' => (int) $account->getKey(),
            'category_id' => (int) $categoryId,
        ], $context);

        $this->assertSame('pending_approval', $createPreview['status']);
        $this->assertStringContainsString('یادآور هزینه ماهانه', $createPreview['summary']);
        $this->assertSame($ruleCountBefore, DB::table('personal_finance_recurring_rules')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $createContext = $this->approvalContext($owner, $createPreview['id']);
        $lifecycle->approve($createPreview['id'], $createPreview['snapshot_hash'], $createContext);
        $created = $lifecycle->execute($createPreview['id'], $createPreview['snapshot_hash'], $createContext);
        $this->assertSame('completed', $created->status);
        $this->assertSame('created', $created->result['status']);
        $this->assertFalse($created->result['automatic_payment_enabled']);
        $this->assertFalse($created->result['ledger_entry_created']);

        $rule = DB::table('personal_finance_recurring_rules')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('title', 'یادآور هزینه ماهانه')
            ->first();
        $this->assertNotNull($rule);
        $this->assertSame($startDate, $rule->next_due_date);
        $this->assertSame('active', $rule->status);

        $ruleRead = app(AiExtensionRegistry::class)->preview('personal.finance.recurring.read', [], [
            ...$context,
            'request_id' => (string) Str::uuid(),
        ]);
        $selector = collect($ruleRead['result']['rules'])->firstWhere('selector_id', (int) $rule->id);
        $this->assertNotNull($selector);
        $this->assertSame(1, (int) $selector['revision']);

        $context['request_id'] = (string) Str::uuid();
        $pausePreview = $lifecycle->createForChat('personal.finance.recurring.status.update', [
            'rule_selector_id' => (int) $selector['selector_id'],
            'expected_revision' => (int) $selector['revision'],
            'status' => 'paused',
        ], $context);
        $pauseContext = $this->approvalContext($owner, $pausePreview['id']);
        $lifecycle->approve($pausePreview['id'], $pausePreview['snapshot_hash'], $pauseContext);
        $paused = $lifecycle->execute($pausePreview['id'], $pausePreview['snapshot_hash'], $pauseContext);
        $this->assertSame('paused', $paused->result['status']);

        $pausedRule = DB::table('personal_finance_recurring_rules')->where('id', $rule->id)->first();
        $this->assertSame('paused', $pausedRule->status);
        $this->assertSame(2, (int) $pausedRule->revision);

        $context['request_id'] = (string) Str::uuid();
        $resumePreview = $lifecycle->createForChat('personal.finance.recurring.status.update', [
            'rule_selector_id' => (int) $rule->id,
            'expected_revision' => 2,
            'status' => 'active',
        ], $context);
        $resumeContext = $this->approvalContext($owner, $resumePreview['id']);
        $lifecycle->approve($resumePreview['id'], $resumePreview['snapshot_hash'], $resumeContext);
        $resumed = $lifecycle->execute($resumePreview['id'], $resumePreview['snapshot_hash'], $resumeContext);
        $this->assertSame('active', $resumed->result['status']);

        $context['request_id'] = (string) Str::uuid();
        $reviewPreview = $lifecycle->createForChat('personal.finance.recurring.occurrence.review', [
            'rule_selector_id' => (int) $rule->id,
            'due_date' => $startDate,
            'action' => 'reviewed',
        ], $context);
        $reviewContext = $this->approvalContext($owner, $reviewPreview['id']);
        $lifecycle->approve($reviewPreview['id'], $reviewPreview['snapshot_hash'], $reviewContext);
        $reviewed = $lifecycle->execute($reviewPreview['id'], $reviewPreview['snapshot_hash'], $reviewContext);
        $this->assertSame('reviewed', $reviewed->result['status']);
        $this->assertFalse($reviewed->result['automatic_payment_enabled']);
        $this->assertFalse($reviewed->result['ledger_entry_created']);
        $this->assertDatabaseHas('personal_finance_recurring_occurrences', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rule_id' => $rule->id,
            'due_date' => $startDate,
            'status' => 'reviewed',
        ]);

        $updatedRule = DB::table('personal_finance_recurring_rules')->where('id', $rule->id)->first();
        $this->assertNotSame($startDate, $updatedRule->next_due_date);
        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_recurring_reminder_updates_require_owner_approval_and_revision_match(): void
    {
        [$owner, $tenant, $workspace, , $context, $categoryId] = $this->createPersonalContext();

        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب ویرایش یادآور',
            'type' => 'bank',
            'currency' => 'IRR',
        ]);
        $ruleId = app(\App\Services\Financial\PersonalFinanceRecurringService::class)->create($owner, [
            'idempotency_key' => Str::random(32),
            'title' => 'یادآور اولیه',
            'type' => 'expense',
            'amount' => '1000.0000',
            'currency' => 'IRR',
            'cadence' => 'monthly',
            'start_date' => now()->addDay()->toDateString(),
            'timezone' => 'Europe/Berlin',
            'financial_account_id' => (int) $account->getKey(),
            'category_id' => (int) $categoryId,
        ]);
        app(CurrentWorkspace::class)->set(null);
        app(CurrentTenant::class)->set(null);

        $modelCatalogKeys = array_column(
            app(AiExtensionRegistry::class)->toolDefinitions($context),
            'key',
        );
        $this->assertContains('personal.finance.recurring.update', $modelCatalogKeys);

        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $lifecycle = app(ActionLifecycleService::class);
        $context['request_id'] = (string) Str::uuid();
        $preview = $lifecycle->createForChat('personal.finance.recurring.update', [
            'rule_selector_id' => $ruleId,
            'expected_revision' => 1,
            'title' => 'یادآور ماهانه ویرایش‌شده',
            'amount' => '8750.0000',
            'cadence' => 'weekly',
            'description' => 'توضیح جدید یادآور',
        ], $context);

        $this->assertSame('pending_approval', $preview['status']);
        $this->assertStringContainsString('یادآور ماهانه ویرایش‌شده', $preview['summary']);
        $this->assertSame('یادآور اولیه', DB::table('personal_finance_recurring_rules')->where('id', $ruleId)->value('title'));
        $this->assertSame('1000.0000', (string) DB::table('personal_finance_recurring_rules')->where('id', $ruleId)->value('amount'));

        $approvalContext = $this->approvalContext($owner, $preview['id']);
        $lifecycle->approve($preview['id'], $preview['snapshot_hash'], $approvalContext);
        $completed = $lifecycle->execute($preview['id'], $preview['snapshot_hash'], $approvalContext);

        $this->assertSame('completed', $completed->status);
        $this->assertSame('updated', $completed->result['status']);
        $this->assertSame('یادآور ماهانه ویرایش‌شده', $completed->result['title']);
        $this->assertSame('8750.0000', $completed->result['amount']);
        $this->assertSame('weekly', $completed->result['cadence']);
        $this->assertFalse($completed->result['automatic_payment_enabled']);
        $this->assertFalse($completed->result['ledger_entry_created']);

        $updatedRule = DB::table('personal_finance_recurring_rules')->where('id', $ruleId)->first();
        $this->assertSame('یادآور ماهانه ویرایش‌شده', $updatedRule->title);
        $this->assertSame('8750.0000', (string) $updatedRule->amount);
        $this->assertSame('weekly', $updatedRule->cadence);
        $this->assertSame('توضیح جدید یادآور', $updatedRule->description);
        $this->assertSame(2, (int) $updatedRule->revision);
        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_private_finance_action_definitions_are_not_exposed_in_workspace_or_foreign_owner_context(): void
    {
        [$owner, $tenant, $workspace, $conversation, $context] = $this->createPersonalContext();
        $provider = app(PersonalFinanceActionToolProvider::class);

        $this->assertSame([], $provider->definitions([
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ]));

        $outsider = User::factory()->create();
        $outsiderConversation = AiConversation::query()->create([
            'user_id' => $outsider->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'scope' => 'private',
            'title' => 'Outsider private finance action test',
        ]);
        $outsiderContext = [
            ...$context,
            'user' => $outsider,
            'user_id' => (int) $outsider->getKey(),
            'conversation_id' => (string) $outsiderConversation->getKey(),
        ];

        $this->assertSame([], $provider->definitions($outsiderContext));

        $this->expectException(AuthorizationException::class);
        $provider->preview('personal.finance.budget.create', [
            'name' => 'بودجه غیرمجاز',
            'target_amount' => '100.0000',
            'currency' => 'IRR',
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDay()->toDateString(),
        ], $context);
    }

    public function test_private_conversation_cannot_use_workspace_financial_write_tools(): void
    {
        [$owner, $tenant, $workspace, $conversation, $context] = $this->createPersonalContext();

        $this->expectException(AuthorizationException::class);
        app(ActionLifecycleService::class)->createForChat(
            'finance.account.create',
            [],
            $context,
        );
    }

    public function test_action_context_factory_resolves_private_action_from_its_owner_only(): void
    {
        [$owner, $tenant, $workspace, $conversation, $context, $categoryId] = $this->createPersonalContext();

        $preview = app(ActionLifecycleService::class)->createForChat(
            'personal.finance.budget.create',
            [
                'name' => 'بودجه تأیید خصوصی',
                'category_id' => $categoryId,
                'target_amount' => '500.0000',
                'currency' => 'IRR',
                'starts_on' => now()->addDay()->toDateString(),
                'ends_on' => now()->addDays(10)->toDateString(),
            ],
            $context,
        );

        $request = Request::create('/api/ai/v1/actions/'.$preview['id'].'/approve', 'POST');
        $request->setUserResolver(static fn () => $owner);

        $resolved = app(ActionsContextFactory::class)->fromRequest($request, $preview['id']);

        $this->assertSame((int) $tenant->getKey(), (int) $resolved['tenant']->getKey());
        $this->assertSame((int) $workspace->getKey(), (int) $resolved['workspace']->getKey());
        $this->assertTrue($resolved['personal_finance_private_action']);

        app(CurrentWorkspace::class)->set(null);
        app(CurrentTenant::class)->set(null);

        $outsider = User::factory()->create();
        $foreignRequest = Request::create('/api/ai/v1/actions/'.$preview['id'].'/approve', 'POST');
        $foreignRequest->setUserResolver(static fn () => $outsider);

        $this->expectException(AuthorizationException::class);
        app(ActionsContextFactory::class)->fromRequest($foreignRequest, $preview['id']);
    }

    private function createPersonalContext(bool $createAccount = false): array
    {
        $owner = User::factory()->create(['name' => 'مالک مالی شخصی']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        app(CurrentTenant::class)->set($tenant);
        app(CurrentWorkspace::class)->set($workspace);
        app(EnsureDefaultFinancialCategories::class)->execute($workspace);

        if ($createAccount) {
            app(CreateFinancialAccount::class)->execute($workspace, $owner, [
                'name' => 'حساب هدف پس‌انداز',
                'type' => 'bank',
                'currency' => 'USD',
            ]);
        }

        $categoryId = DB::table('financial_categories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('is_active', true)
            ->orderBy('id')
            ->value('id');

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'scope' => 'private',
            'title' => 'Personal Finance private action test',
        ]);

        app(CurrentWorkspace::class)->set(null);
        app(CurrentTenant::class)->set(null);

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
            'user_message' => 'برای حساب شخصی من یک برنامه ایجاد کن.',
        ];

        return [$owner, $tenant, $workspace, $conversation, $context, $categoryId ? (int) $categoryId : null];
    }

    private function approvalContext(User $owner, string $actionPublicId): array
    {
        $request = Request::create('/api/ai/v1/actions/'.$actionPublicId.'/approve', 'POST');
        $request->setUserResolver(static fn () => $owner);

        return app(ActionsContextFactory::class)->fromRequest($request, $actionPublicId);
    }
}
