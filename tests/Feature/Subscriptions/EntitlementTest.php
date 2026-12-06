<?php

namespace Tests\Feature\Subscriptions;

use App\Models\AuditEvent;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\CreatePersonalSavingGoal;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Gaming\GamingCenterService;
use App\Services\Hospitality\HospitalityService;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Operations\SharedOperationsService;
use App\Services\Restaurant\RestaurantService;
use App\Services\Integrations\ApiTokenService;
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\BranchOperationTransferService;
use App\Services\Workspaces\BuildOrganizationBranchReport;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Services\Workspaces\RespondToWorkspaceOwnershipTransfer;
use App\Services\Workspaces\TransferWorkspaceOwnership;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EntitlementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_tenant_owners_receive_workspace_creation_entitlement(): void
    {
        [$owner, $tenant] = $this->provisionTenantWithPlan('growth');

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.subscription.businessWorkspace.canCreate', true),
            );

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), [
            'role' => 'member',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.subscription.businessWorkspace.canCreate', false),
            );
    }

    public function test_only_tenant_owner_can_open_business_workspace_creation_page(): void
    {
        [$owner, $tenant] = $this->provisionTenantWithPlan('growth');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.business.create'))
            ->assertOk();

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), [
            'role' => 'member',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.business.create'))
            ->assertForbidden();
    }

    public function test_personal_finance_read_and_write_routes_require_the_active_plan_entitlement(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');
        $disabledPlan = $this->createTestPlan('test-finance-disabled', [
            'personal_finance' => ['enabled' => false],
            'business_workspaces' => ['limit' => 0],
        ]);
        $this->assignPlan($tenant, $disabledPlan);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.index'))
            ->assertForbidden();

        $this->post(route('personal-finance.accounts.store'), [
            'name' => 'حساب غیرمجاز',
            'type' => 'cash',
            'currency' => 'EUR',
        ])->assertForbidden();

        $this->assertDatabaseCount('financial_accounts', 0);
    }

    public function test_disabling_personal_finance_blocks_all_finance_read_and_write_routes(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $account = app(CreateFinancialAccount::class)->execute($workspace, $user, [
            'name' => 'حساب یورو',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);
        $income = app(CreateFinancialCategory::class)->execute($workspace, $user, 'income', 'درآمد');
        $expense = app(CreateFinancialCategory::class)->execute($workspace, $user, 'expense', 'هزینه');

        $entry = app(RecordFinancialTransaction::class)->execute($workspace, $user, [
            'type' => 'income',
            'amount' => '10.0000',
            'currency' => 'EUR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $income->getKey(),
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ]);

        $budget = app(CreateFinancialBudget::class)->execute($workspace, $user, [
            'name' => 'بودجه آزمون',
            'category_id' => $expense->getKey(),
            'target_amount' => '100.0000',
            'currency' => 'EUR',
            'starts_on' => now()->startOfMonth()->toDateString(),
            'ends_on' => now()->addMonth()->endOfMonth()->toDateString(),
        ]);

        $goal = app(CreatePersonalSavingGoal::class)->execute($workspace, $user, [
            'name' => 'هدف آزمون',
            'financial_account_id' => $account->getKey(),
            'target_amount' => '500.0000',
        ]);

        $disabledPlan = $this->createTestPlan('test-finance-disabled-with-data', [
            'personal_finance' => ['enabled' => false],
            'business_workspaces' => ['limit' => 0],
        ]);
        $this->assignPlan($tenant, $disabledPlan);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()]);

        foreach ([
            route('personal-finance.index'),
            route('personal-finance.accounts.index'),
            route('personal-finance.transactions.index'),
            route('personal-finance.budgets.index'),
            route('personal-finance.goals.index'),
            route('personal-finance.reports.index'),
            route('personal-finance.reports.export'),
            route('personal-finance.calendar.index'),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->post(route('personal-finance.accounts.store'), [
            'name' => 'حساب جدید',
            'type' => 'cash',
            'currency' => 'EUR',
        ])->assertForbidden();

        $this->patch(route('personal-finance.accounts.update', $account), [
            'name' => 'تغییر غیرمجاز',
            'type' => 'bank',
            'currency' => 'EUR',
        ])->assertForbidden();

        $this->patch(route('personal-finance.accounts.status', $account), [
            'is_active' => false,
        ])->assertForbidden();

        $this->post(route('personal-finance.transactions.store'), [
            'type' => 'income',
            'amount' => '5.0000',
            'currency' => 'EUR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $income->getKey(),
            'occurred_at' => now()->toDateTimeString(),
            'idempotency_key' => bin2hex(random_bytes(16)),
        ])->assertForbidden();

        $this->post(route('personal-finance.categories.store'), [
            'type' => 'income',
            'name' => 'دسته غیرمجاز',
        ])->assertForbidden();

        $this->post(route('personal-finance.transactions.reverse', $entry), [
            'reason' => 'برگشت غیرمجاز',
        ])->assertForbidden();

        $this->post(route('personal-finance.budgets.store'), [
            'name' => 'بودجه جدید',
            'category_id' => $expense->getKey(),
            'target_amount' => '50.0000',
            'currency' => 'EUR',
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(10)->toDateString(),
        ])->assertForbidden();

        $this->patch(route('personal-finance.budgets.status', $budget), [
            'is_active' => false,
        ])->assertForbidden();

        $this->post(route('personal-finance.goals.store'), [
            'name' => 'هدف جدید',
            'financial_account_id' => $account->getKey(),
            'target_amount' => '300.0000',
        ])->assertForbidden();

        $this->patch(route('personal-finance.goals.status', $goal), [
            'is_active' => false,
        ])->assertForbidden();

        $this->assertDatabaseCount('financial_accounts', 1);
        $this->assertDatabaseCount('financial_categories', 2);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertDatabaseCount('financial_budgets', 1);
        $this->assertDatabaseCount('personal_saving_goals', 1);
    }

    public function test_missing_personal_finance_entitlement_fails_closed(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');
        $missingEntitlementPlan = $this->createTestPlan('test-finance-missing', [
            'business_workspaces' => ['limit' => 0],
        ]);
        $this->assignPlan($tenant, $missingEntitlementPlan);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.index'))
            ->assertForbidden();

        $this->assertDatabaseCount('financial_accounts', 0);
    }

    public function test_personal_plan_cannot_create_a_business_workspace(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');

        try {
            $this->createBusinessWorkspace($user, 'فروشگاه اول');
            $this->fail('The personal plan must not allow business workspaces.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertDatabaseCount('workspaces', 1);
        $this->assertDatabaseHas('subscriptions', [
            'tenant_id' => $tenant->id,
            'status' => 'active',
        ]);
    }

    public function test_personal_plan_is_enforced_through_the_http_endpoint(): void
    {
        [$user] = $this->provisionTenantWithPlan('personal');

        $this->actingAs($user)
            ->from(route('workspaces.business.create'))
            ->post(route('workspaces.business.store'), $this->businessWorkspacePayload('فروشگاه از طریق API'))
            ->assertRedirect(route('workspaces.business.create'))
            ->assertSessionHasErrors('plan');

        $this->assertDatabaseCount('workspaces', 1);
    }

    public function test_business_plan_quota_is_enforced_through_the_http_endpoint(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('business');

        $this->actingAs($user)
            ->post(route('workspaces.business.store'), $this->businessWorkspacePayload('فروشگاه مجاز'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->from(route('workspaces.business.create'))
            ->post(route('workspaces.business.store'), $this->businessWorkspacePayload('فروشگاه دوم از API'))
            ->assertRedirect(route('workspaces.business.create'))
            ->assertSessionHasErrors('plan');

        $this->assertDatabaseCount('workspaces', 2);
        $this->assertDatabaseHas('subscriptions', [
            'tenant_id' => $tenant->id,
            'status' => 'active',
        ]);
    }

    public function test_business_plan_allows_one_business_workspace_and_blocks_the_next(): void
    {
        [$user] = $this->provisionTenantWithPlan('business');

        $this->createBusinessWorkspace($user, 'فروشگاه اول');

        try {
            $this->createBusinessWorkspace($user, 'فروشگاه دوم');
            $this->fail('The business plan must enforce its one-workspace limit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertDatabaseCount('workspaces', 2);
    }

    public function test_growth_plan_allows_multiple_business_workspaces(): void
    {
        [$user] = $this->provisionTenantWithPlan('growth');

        $this->createBusinessWorkspace($user, 'کسب‌وکار اول');
        $this->createBusinessWorkspace($user, 'کسب‌وکار دوم');
        $this->createBusinessWorkspace($user, 'کسب‌وکار سوم');

        $this->assertDatabaseCount('workspaces', 4);
    }

    public function test_downgrading_preserves_existing_business_workspaces(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('growth');

        $workspace = $this->createBusinessWorkspace($user, 'کسب‌وکار موجود');
        $personalPlan = Plan::query()->where('code', 'personal')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $personalPlan->id,
        ]);

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspace->id,
            'tenant_id' => $tenant->id,
            'type' => 'business',
        ]);

        try {
            $this->createBusinessWorkspace($user, 'کسب‌وکار جدید');
            $this->fail('A downgraded plan must not allow additional business workspaces.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertDatabaseCount('workspaces', 2);
    }

    public function test_owner_can_change_plan_and_the_change_is_audited(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');
        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();

        $subscription = app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            $businessPlan->id,
            $user
        );

        $this->assertSame($businessPlan->id, $subscription->plan_id);
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'event_type' => 'plan_changed',
            'from_plan_id' => Plan::query()->where('code', 'personal')->value('id'),
            'to_plan_id' => $businessPlan->id,
            'actor_user_id' => $user->id,
        ]);

        $auditEvent = AuditEvent::query()
            ->where('event_key', 'subscription.plan_changed')
            ->where('subject_id', $subscription->getKey())
            ->firstOrFail();
        $this->assertSame($tenant->getKey(), $auditEvent->tenant_id);
        $this->assertDatabaseHas('workspaces', [
            'id' => $auditEvent->workspace_id,
            'tenant_id' => $tenant->getKey(),
            'type' => 'personal',
        ]);
        $this->assertSame($user->getKey(), $auditEvent->actor_user_id);
        $this->assertSame('personal', $auditEvent->metadata['from_plan']);
        $this->assertSame('business', $auditEvent->metadata['to_plan']);
        $this->assertSame('upgrade', $auditEvent->metadata['change_type']);
        $this->assertSame(0, $auditEvent->metadata['over_quota_business_workspaces']);
    }

    public function test_downgrade_preserves_existing_workspaces_and_blocks_new_ones(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('growth');

        $first = $this->createBusinessWorkspace($user, 'کسب‌وکار اول');
        $second = $this->createBusinessWorkspace($user, 'کسب‌وکار دوم');
        $personalPlan = Plan::query()->where('code', 'personal')->firstOrFail();

        app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            $personalPlan->id,
            $user
        );

        $this->assertDatabaseHas('workspaces', [
            'id' => $first->id,
            'tenant_id' => $tenant->id,
            'type' => 'business',
        ]);
        $this->assertDatabaseHas('workspaces', [
            'id' => $second->id,
            'tenant_id' => $tenant->id,
            'type' => 'business',
        ]);

        try {
            $this->createBusinessWorkspace($user, 'کسب‌وکار جدید');
            $this->fail('A downgraded plan must preserve data but block additional workspaces.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertDatabaseCount('workspaces', 3);
    }

    public function test_plan_change_rejects_malformed_target_entitlement_without_changing_subscription(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');
        $subscription = $tenant->subscription()->firstOrFail();
        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();

        $businessPlan->entitlements()
            ->where('feature_key', 'business_workspaces')
            ->firstOrFail()
            ->update(['value' => ['limit' => 'one']]);

        try {
            app(ChangeSubscriptionPlan::class)->execute(
                $tenant,
                $businessPlan->getKey(),
                $user,
            );

            $this->fail('A malformed target entitlement must reject the plan change.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertSame(
            Plan::query()->where('code', 'personal')->value('id'),
            $subscription->fresh()->plan_id,
        );
        $this->assertDatabaseMissing('subscription_events', [
            'subscription_id' => $subscription->getKey(),
            'event_type' => 'plan_changed',
        ]);
    }

    public function test_plan_change_rejects_malformed_personal_finance_entitlement_without_changing_subscription(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');
        $subscription = $tenant->subscription()->firstOrFail();
        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();

        $businessPlan->entitlements()
            ->where('feature_key', 'personal_finance')
            ->firstOrFail()
            ->update(['value' => ['enabled' => 'yes']]);

        try {
            app(ChangeSubscriptionPlan::class)->execute(
                $tenant,
                $businessPlan->getKey(),
                $user,
            );

            $this->fail('A malformed personal finance entitlement must reject the plan change.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertSame(
            Plan::query()->where('code', 'personal')->value('id'),
            $subscription->fresh()->plan_id,
        );
        $this->assertDatabaseMissing('subscription_events', [
            'subscription_id' => $subscription->getKey(),
            'event_type' => 'plan_changed',
        ]);
    }

    public function test_plan_change_requires_an_active_subscription(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');
        $tenant->subscription()->firstOrFail()->update([
            'status' => 'suspended',
        ]);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        try {
            app(ChangeSubscriptionPlan::class)->execute(
                $tenant,
                $growthPlan->id,
                $user
            );
            $this->fail('A suspended subscription must not be changed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('subscription', $exception->errors());
        }

        $this->assertDatabaseHas('subscriptions', [
            'tenant_id' => $tenant->id,
            'status' => 'suspended',
        ]);
    }

    public function test_tenant_owner_cannot_change_another_tenants_subscription(): void
    {
        [, $tenantA] = $this->provisionTenantWithPlan('personal');
        [$ownerB] = $this->provisionTenantWithPlan('personal');
        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();

        app(CurrentTenant::class)->set($tenantA);

        $this->expectException(AuthorizationException::class);

        app(ChangeSubscriptionPlan::class)->execute(
            $tenantA,
            $businessPlan->getKey(),
            $ownerB,
        );
    }

    public function test_only_tenant_owner_can_change_subscription_plan(): void
    {
        [, $tenant] = $this->provisionTenantWithPlan('personal');
        $member = User::factory()->create();
        $tenant->users()->attach($member->id, ['role' => 'member']);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $this->expectException(AuthorizationException::class);

        app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            $growthPlan->id,
            $member
        );
    }

    public function test_changing_to_the_current_plan_does_not_duplicate_history(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');
        $subscription = $tenant->subscription()->firstOrFail();
        $eventCount = $subscription->events()->count();
        $personalPlan = Plan::query()->where('code', 'personal')->firstOrFail();

        app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            $personalPlan->id,
            $user
        );

        $this->assertSame($eventCount, $subscription->events()->count());
    }

    public function test_suspended_subscription_cannot_create_a_business_workspace(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('growth');

        $tenant->subscription()->firstOrFail()->update([
            'status' => 'suspended',
        ]);

        try {
            $this->createBusinessWorkspace($user, 'کسب‌وکار متوقف‌شده');
            $this->fail('A suspended subscription must not grant entitlements.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertDatabaseCount('workspaces', 1);
    }

    public function test_only_a_tenant_owner_can_create_a_business_workspace(): void
    {
        [, $tenant] = $this->provisionTenantWithPlan('growth');

        $member = User::factory()->create();
        $tenant->users()->attach($member->id, ['role' => 'member']);

        try {
            $this->createBusinessWorkspace($member, 'ایجاد غیرمجاز');
            $this->fail('A tenant member must not be able to create a business workspace.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertDatabaseCount('workspaces', 1);
    }

    public function test_downgraded_over_quota_workspaces_are_read_only_across_core_finance_and_operations(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('growth');

        $oldestWorkspace = $this->createBusinessWorkspace($user, 'کسب‌وکار قدیمی');
        $newerWorkspace = $this->createBusinessWorkspace($user, 'کسب‌وکار مازاد');
        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();

        app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            $businessPlan->getKey(),
            $user,
        );

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.subscription.businessWorkspace.canCreate', false)
                ->where('tenancy.workspaces', function ($workspaces) use ($oldestWorkspace, $newerWorkspace): bool {
                    $oldest = collect($workspaces)->firstWhere('id', $oldestWorkspace->getKey());
                    $newer = collect($workspaces)->firstWhere('id', $newerWorkspace->getKey());

                    return $oldest !== null
                        && $newer !== null
                        && $oldest['isReadOnly'] === false
                        && $newer['isReadOnly'] === true;
                }),
            );

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.branches.index', $newerWorkspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isReadOnly', true)
                ->where('canManageBranches', false));

        $this->get(route('workspaces.members.index', $newerWorkspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isReadOnly', true)
                ->where('canManageMembers', true)
                ->where('canInviteMembers', false)
                ->where('canCreateRoles', false));

        $this->get(route('workspaces.financial-accounts.index', $newerWorkspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', false));

        $this->get(route('workspaces.ledger.index', $newerWorkspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', false));

        app(CurrentTenant::class)->set($tenant);

        // Both existing workspaces remain available for reading.
        $this->assertSame(2, $tenant->workspaces()->where('type', 'business')->count());

        // The oldest workspace remains writable.
        app(CreateBranch::class)->execute($oldestWorkspace, $user, [
            'name' => 'شعبه مجاز',
            'code' => 'BR-ALLOWED',
        ]);
        app(CreateFinancialAccount::class)->execute($oldestWorkspace, $user, [
            'name' => 'حساب مجاز',
            'type' => 'cash',
            'currency' => 'USD',
        ]);
        app(SharedOperationsService::class)->storeParty($oldestWorkspace->getKey(), $user, [
            'name' => 'طرف مجاز',
            'type' => 'customer',
        ]);

        // The over-quota workspace stays readable but rejects every write layer.
        try {
            app(CreateBranch::class)->execute($newerWorkspace, $user, [
                'name' => 'شعبه غیرمجاز',
                'code' => 'BR-DENIED',
            ]);
            $this->fail('Over-quota workspaces must reject branch mutations.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('branches', ['code' => 'BR-DENIED']);
        }

        try {
            app(CreateFinancialAccount::class)->execute($newerWorkspace, $user, [
                'name' => 'حساب غیرمجاز',
                'type' => 'cash',
                'currency' => 'USD',
            ]);
            $this->fail('Over-quota workspaces must reject financial mutations.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('financial_accounts', [
                'workspace_id' => $newerWorkspace->getKey(),
                'name' => 'حساب غیرمجاز',
            ]);
        }

        try {
            app(SharedOperationsService::class)->storeParty($newerWorkspace->getKey(), $user, [
                'name' => 'طرف غیرمجاز',
                'type' => 'customer',
            ]);
            $this->fail('Over-quota workspaces must reject shared operations writes.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('operations_parties', [
                'workspace_id' => $newerWorkspace->getKey(),
                'name' => 'طرف غیرمجاز',
            ]);
        }

        $this->assertDatabaseCount('branches', 1);
        $this->assertDatabaseCount('financial_accounts', 1);
        $this->assertDatabaseCount('operations_parties', 1);
        $this->assertDatabaseHas('workspaces', [
            'id' => $newerWorkspace->getKey(),
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
        ]);
    }

    public function test_downgraded_vertical_pages_hide_all_workspace_mutations(): void
    {
        [$owner, $tenant] = $this->provisionTenantWithPlan('growth');
        $this->createBusinessWorkspace($owner, 'کسب‌وکار دارای سهمیه');

        $fixtures = [];
        foreach ([
            'restaurant' => 'رستوران فقط‌خواندنی',
            'gaming_center' => 'گیمینگ فقط‌خواندنی',
            'hotel' => 'اقامتگاه فقط‌خواندنی',
            'retail' => 'فروشگاه فقط‌خواندنی',
        ] as $businessType => $name) {
            $workspace = $this->createBusinessWorkspace($owner, $name);
            DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['business_type' => $businessType]);

            app(CurrentTenant::class)->set($tenant);
            $branch = app(CreateBranch::class)->execute($workspace, $owner, [
                'name' => 'شعبه اصلی '.$name,
                'code' => 'READONLY-'.strtoupper(str_replace('_', '-', $businessType)),
                'status' => 'active',
            ]);

            $fixtures[$businessType] = [$workspace, $branch];
        }

        app(CurrentTenant::class)->set($tenant);
        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        app(ChangeSubscriptionPlan::class)->execute($tenant, $businessPlan->getKey(), $owner);
        app(CurrentTenant::class)->set($tenant);

        [$restaurantWorkspace, $restaurantBranch] = $fixtures['restaurant'];
        $restaurant = app(RestaurantService::class)->pageData(
            $restaurantWorkspace->getKey(),
            $restaurantBranch->getKey(),
            $owner,
        );
        $this->assertFalse($restaurant['canManage']);
        $this->assertFalse($restaurant['canSettle']);

        [$gamingWorkspace, $gamingBranch] = $fixtures['gaming_center'];
        $gaming = app(GamingCenterService::class)->pageData(
            $gamingWorkspace->getKey(),
            $gamingBranch->getKey(),
            $owner,
        );
        $this->assertFalse($gaming['canManage']);
        $this->assertFalse($gaming['canSettle']);

        [$hospitalityWorkspace, $hospitalityBranch] = $fixtures['hotel'];
        $hospitality = app(HospitalityService::class)->pageData(
            $hospitalityWorkspace->getKey(),
            $hospitalityBranch->getKey(),
            $owner,
        );
        $this->assertFalse($hospitality['canManage']);
        $this->assertFalse($hospitality['canSettle']);

        [$operationsWorkspace] = $fixtures['retail'];
        $operations = app(SharedOperationsService::class)->pageData(
            $operationsWorkspace->getKey(),
            $owner,
            'inventory',
        );
        $this->assertFalse($operations['canManage']);
        $this->assertFalse($operations['canManageInventory']);
        $this->assertSame([], $operations['inventoryManageBranchIds']);

        [$retailWorkspace, $retailBranch] = $fixtures['retail'];
        $branchStaffCapabilities = app(ManageBranchMembers::class)->managementCapabilities(
            $retailBranch,
            $owner,
        );
        $this->assertFalse($branchStaffCapabilities['canManage']);
        $this->assertFalse($branchStaffCapabilities['canAssignElevatedRoles']);

        $branchTransfers = app(BranchOperationTransferService::class)->pageData(
            $retailBranch,
            $owner,
        );
        $this->assertFalse($branchTransfers['canManage']);
        $this->assertFalse($branchTransfers['canCreate']);

        $branchReport = app(BuildOrganizationBranchReport::class)->execute(
            $operationsWorkspace,
            $owner,
        );
        $this->assertFalse($branchReport['canManageStaff']);
    }

    public function test_pending_workspace_ownership_transfer_cannot_be_accepted_after_downgrade(): void
    {
        [$owner, $tenant] = $this->provisionTenantWithPlan('growth');
        $this->createBusinessWorkspace($owner, 'کسب‌وکار دارای سهمیه');
        $readOnlyWorkspace = $this->createBusinessWorkspace($owner, 'کسب‌وکار فقط‌خواندنی');

        $recipient = User::factory()->create();
        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $readOnlyWorkspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        app(CurrentTenant::class)->set($tenant);
        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $readOnlyWorkspace,
            $tenant,
            $owner,
            $recipient,
        );

        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        app(ChangeSubscriptionPlan::class)->execute($tenant, $businessPlan->getKey(), $owner);
        app(CurrentTenant::class)->set($tenant);

        try {
            app(RespondToWorkspaceOwnershipTransfer::class)->execute(
                $transfer,
                $tenant,
                $recipient,
                true,
            );
            $this->fail('A pending ownership transfer must not grant owner permissions after downgrade.');
        } catch (AuthorizationException) {
            $this->assertSame(
                'pending',
                WorkspaceOwnershipTransfer::withoutGlobalScopes()
                    ->whereKey($transfer->getKey())
                    ->value('status'),
            );
        }

        try {
            app(TransferWorkspaceOwnership::class)->execute(
                $readOnlyWorkspace,
                $tenant,
                $owner,
                $recipient,
            );
            $this->fail('A read-only workspace must not create a new ownership transfer.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $readOnlyWorkspace->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $readOnlyWorkspace->getKey(),
                'user_id' => $recipient->getKey(),
                'role' => 'manager',
                'status' => 'active',
            ]);
        }
    }

    public function test_read_only_workspace_allows_membership_reduction_but_blocks_access_increases(): void
    {
        [$owner, $tenant] = $this->provisionTenantWithPlan('growth');
        $this->createBusinessWorkspace($owner, 'کسب‌وکار دارای سهمیه');
        $readOnlyWorkspace = $this->createBusinessWorkspace($owner, 'کسب‌وکار فقط‌خواندنی');

        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        app(ChangeSubscriptionPlan::class)->execute($tenant, $businessPlan->getKey(), $owner);
        app(CurrentTenant::class)->set($tenant);

        $existingMember = User::factory()->create();
        $tenant->users()->attach($existingMember->getKey(), ['role' => 'member']);
        $readOnlyWorkspace->users()->attach($existingMember->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $promotableMember = User::factory()->create();
        $tenant->users()->attach($promotableMember->getKey(), ['role' => 'member']);
        $readOnlyWorkspace->users()->attach($promotableMember->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $deactivatingPromotionMember = User::factory()->create();
        $tenant->users()->attach($deactivatingPromotionMember->getKey(), ['role' => 'member']);
        $readOnlyWorkspace->users()->attach($deactivatingPromotionMember->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        try {
            app(ManageWorkspaceMembers::class)->update(
                $readOnlyWorkspace,
                $tenant,
                $owner,
                $deactivatingPromotionMember,
                'manager',
                'inactive',
            );
            $this->fail('A read-only workspace must not persist a higher role while deactivating a member.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $readOnlyWorkspace->getKey(),
                'user_id' => $deactivatingPromotionMember->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.members.index', $readOnlyWorkspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isReadOnly', true)
                ->where('canTransferOwnership', false)
                ->where('canCancelOwnershipTransfers', true)
                ->where('members', function ($members) use ($existingMember, $promotableMember): bool {
                    $manager = collect($members)->firstWhere('id', $existingMember->getKey());
                    $member = collect($members)->firstWhere('id', $promotableMember->getKey());

                    return $manager !== null
                        && in_array('member', $manager['manageableRoles'], true)
                        && in_array('manager', $manager['manageableRoles'], true)
                        && ! in_array('admin', $manager['manageableRoles'], true)
                        && $member !== null
                        && ! in_array('manager', $member['manageableRoles'], true);
                }));

        app(CurrentTenant::class)->set($tenant);

        $newMember = User::factory()->create();
        $tenant->users()->attach($newMember->getKey(), ['role' => 'member']);

        try {
            app(ManageWorkspaceMembers::class)->add(
                $readOnlyWorkspace,
                $tenant,
                $owner,
                $newMember->email,
                'member',
            );
            $this->fail('A read-only workspace must not add a direct workspace member.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $readOnlyWorkspace->getKey(),
                'user_id' => $newMember->getKey(),
            ]);
        }

        try {
            app(ManageWorkspaceMembers::class)->update(
                $readOnlyWorkspace,
                $tenant,
                $owner,
                $promotableMember,
                'manager',
                'active',
            );
            $this->fail('A read-only workspace must not increase a member role.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $readOnlyWorkspace->getKey(),
                'user_id' => $promotableMember->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }

        // Reducing a manager to member and deactivating them remain available.
        app(ManageWorkspaceMembers::class)->update(
            $readOnlyWorkspace,
            $tenant,
            $owner,
            $existingMember,
            'member',
            'active',
        );
        app(ManageWorkspaceMembers::class)->update(
            $readOnlyWorkspace,
            $tenant,
            $owner,
            $existingMember,
            'member',
            'inactive',
        );

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $readOnlyWorkspace->getKey(),
            'user_id' => $existingMember->getKey(),
            'role' => 'member',
            'status' => 'inactive',
        ]);

        try {
            app(ManageWorkspaceMembers::class)->update(
                $readOnlyWorkspace,
                $tenant,
                $owner,
                $existingMember,
                'member',
                'active',
            );
            $this->fail('A read-only workspace must not reactivate an inactive member.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $readOnlyWorkspace->getKey(),
                'user_id' => $existingMember->getKey(),
                'role' => 'member',
                'status' => 'inactive',
            ]);
        }
    }

    public function test_pending_invitation_cannot_be_accepted_after_downgrade_makes_workspace_read_only(): void
    {
        Notification::fake();
        [$owner, $tenant] = $this->provisionTenantWithPlan('growth');
        $this->createBusinessWorkspace($owner, 'کسب‌وکار دارای سهمیه');
        $workspace = $this->createBusinessWorkspace($owner, 'دعوت‌نامه مازاد');

        app(CurrentTenant::class)->set($tenant);

        $existingInvitation = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'over.quota@example.com',
            'manager',
        );
        $token = basename(parse_url($existingInvitation['acceptanceUrl'], PHP_URL_PATH));

        $invitee = User::factory()->create([
            'email' => 'over.quota@example.com',
        ]);
        app(ProvisionPersonalTenant::class)->execute($invitee);

        app(CurrentTenant::class)->set($tenant);
        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            $businessPlan->getKey(),
            $owner,
        );

        try {
            app(CreateWorkspaceInvitation::class)->execute(
                $workspace,
                $tenant,
                $owner,
                'new.invitation@example.com',
                'member',
            );
            $this->fail('A read-only workspace must not accept new invitations.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspace_invitations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'email' => 'new.invitation@example.com',
            ]);
        }

        try {
            app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);
            $this->fail('A pending invitation must not increase membership in a read-only workspace.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $invitee->getKey(),
            ]);
            $this->assertDatabaseHas('workspace_invitations', [
                'id' => $existingInvitation['invitation']->getKey(),
                'accepted_at' => null,
                'revoked_at' => null,
                'declined_at' => null,
            ]);
        }
    }

    /**
     * @return array{0: User, 1: Tenant}
     */
    private function createTestPlan(string $code, array $features): Plan
    {
        $plan = Plan::query()->create([
            'code' => $code,
            'name' => 'پلن آزمایشی',
            'tagline' => 'Test-only entitlement fixture',
            'description' => null,
            'level' => 4,
            'is_active' => true,
            'sort_order' => 99,
        ]);

        foreach ($features as $featureKey => $value) {
            $plan->entitlements()->create([
                'feature_key' => $featureKey,
                'value' => $value,
            ]);
        }

        return $plan;
    }

    private function assignPlan(Tenant $tenant, Plan $plan): void
    {
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $plan->getKey(),
        ]);
    }

    public function test_downgraded_business_workspaces_are_read_only_through_the_shared_permission_gate(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('growth');

        $writableWorkspace = $this->createBusinessWorkspace($user, 'فضای مجاز پس از کاهش پلن');
        $readOnlyWorkspace = $this->createBusinessWorkspace($user, 'فضای فقط‌خواندنی پس از کاهش پلن');
        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();

        app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            $businessPlan->getKey(),
            $user,
        );

        app(CurrentTenant::class)->set($tenant);

        $permissions = app(WorkspacePermission::class);
        $permissions->assert('owner', 'operations.view', (int) $readOnlyWorkspace->getKey());
        $permissions->assert('owner', 'subscription.manage', (int) $readOnlyWorkspace->getKey());
        $permissions->assert('owner', 'operations.manage', (int) $writableWorkspace->getKey());
        $permissions->assert('owner', 'workspace.manage', (int) $tenant->personalWorkspace()->firstOrFail()->getKey());

        $apiTokens = app(ApiTokenService::class);
        $this->assertSame([], $apiTokens->index((int) $readOnlyWorkspace->getKey(), $user));

        try {
            $apiTokens->create(
                (int) $readOnlyWorkspace->getKey(),
                $user,
                'Blocked after downgrade',
                ['parties:read'],
                now()->addDay()->toDateTimeString(),
            );
            $this->fail('API token creation must be blocked for an over-quota read-only Workspace.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('api_tokens', 0);
        }

        $created = $apiTokens->create(
            (int) $writableWorkspace->getKey(),
            $user,
            'Writable after downgrade',
            ['parties:read'],
            now()->addDay()->toDateTimeString(),
        );

        $this->assertNotEmpty($created['token']);
        $this->assertDatabaseHas('api_tokens', [
            'id' => $created['record_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $writableWorkspace->getKey(),
        ]);
        $this->assertDatabaseMissing('api_tokens', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $readOnlyWorkspace->getKey(),
        ]);
    }

    private function provisionTenantWithPlan(string $planCode): array
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', $planCode)->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $plan->id,
        ]);

        return [$user, $tenant];
    }

    /**
     * @return array{name: string, organization: array{name: string, business_type: string}}
     */
    private function businessWorkspacePayload(string $name): array
    {
        return [
            'name' => $name,
            'organization' => [
                'name' => "سازمان {$name}",
                'business_type' => 'retail',
            ],
        ];
    }

    private function createBusinessWorkspace(User $user, string $name)
    {
        return app(CreateBusinessWorkspace::class)->execute(
            $user,
            ['name' => $name],
            [
                'name' => "سازمان {$name}",
                'business_type' => 'retail',
            ],
        );
    }
}
