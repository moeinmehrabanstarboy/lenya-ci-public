<?php

namespace Tests\Feature\Subscriptions;

use App\Models\AuditEvent;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Gaming\GamingCenterService;
use App\Services\Hospitality\HospitalityService;
use App\Services\Integrations\ApiTokenService;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Operations\SharedOperationsService;
use App\Services\Restaurant\RestaurantService;
use App\Services\Subscriptions\ApplySubscriptionProviderTransition;
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Services\Subscriptions\EntitlementService;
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

    public function test_personal_finance_remains_available_when_the_business_plan_disables_its_legacy_entitlement(): void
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
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/index')
                ->where('workspace.id', DB::table('workspaces')->where('tenant_id', $tenant->getKey())->where('type', 'personal')->value('id'))
            );

        $this->from(route('personal-finance.accounts.index'))
            ->post(route('personal-finance.accounts.store'), [
                'name' => 'حساب شخصی مستقل',
                'type' => 'cash',
                'currency' => 'EUR',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('financial_accounts', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => DB::table('workspaces')->where('tenant_id', $tenant->getKey())->where('type', 'personal')->value('id'),
            'name' => 'حساب شخصی مستقل',
        ]);
    }

    public function test_personal_finance_data_remains_accessible_and_writable_after_business_plan_change(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $account = app(CreateFinancialAccount::class)->execute($workspace, $user, [
            'name' => 'حساب شخصی موجود',
            'type' => 'bank',
            'currency' => 'EUR',
        ]);

        $disabledPlan = $this->createTestPlan('test-finance-disabled-with-data', [
            'personal_finance' => ['enabled' => false],
            'business_workspaces' => ['limit' => 0],
        ]);
        $this->assignPlan($tenant, $disabledPlan);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.accounts.index'))
            ->assertOk();

        $this->from(route('personal-finance.accounts.index'))
            ->post(route('personal-finance.accounts.store'), [
                'name' => 'حساب شخصی جدید',
                'type' => 'cash',
                'currency' => 'EUR',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('financial_accounts', [
            'id' => $account->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'حساب شخصی موجود',
        ]);
        $this->assertDatabaseHas('financial_accounts', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'حساب شخصی جدید',
        ]);
    }

    public function test_missing_legacy_personal_finance_entitlement_does_not_disable_the_personal_workspace(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');
        $missingEntitlementPlan = $this->createTestPlan('test-finance-missing', [
            'business_workspaces' => ['limit' => 0],
        ]);
        $this->assignPlan($tenant, $missingEntitlementPlan);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.index'))
            ->assertOk();

        $this->assertDatabaseCount('financial_accounts', 0);
    }

    public function test_personal_workspace_provisioning_is_idempotent_for_the_same_owner(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');

        $again = app(ProvisionPersonalTenant::class)->execute($user);

        $this->assertSame($tenant->getKey(), $again->getKey());
        $this->assertSame($user->getKey(), (int) $again->personal_owner_id);
        $this->assertDatabaseCount('tenants', 1);
        $this->assertDatabaseCount('workspaces', 1);
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseHas('workspaces', [
            'id' => $tenant->personalWorkspace()->value('id'),
            'type' => 'personal',
            'personal_tenant_id' => $tenant->getKey(),
        ]);
    }

    public function test_personal_finance_route_uses_the_users_own_personal_tenant_after_joining_another_tenant(): void
    {
        [$user, $personalTenant] = $this->provisionTenantWithPlan('personal');
        [$foreignOwner, $foreignTenant] = $this->provisionTenantWithPlan('business');

        $foreignTenant->users()->attach($user->getKey(), ['role' => 'member']);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $foreignTenant->getKey()])
            ->get(route('personal-finance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/index')
                ->where('workspace.id', DB::table('workspaces')->where('tenant_id', $personalTenant->getKey())->where('type', 'personal')->value('id'))
            );

        $this->assertDatabaseMissing('workspaces', [
            'tenant_id' => $foreignTenant->getKey(),
            'type' => 'personal',
            'id' => $personalTenant->personalWorkspace()->value('id'),
        ]);
    }

    public function test_user_cannot_use_another_users_personal_finance_entitlement(): void
    {
        [$ownerA] = $this->provisionTenantWithPlan('personal');
        [$ownerB, $tenantB] = $this->provisionTenantWithPlan('personal');
        $workspaceB = $tenantB->personalWorkspace()->firstOrFail();

        app(CurrentTenant::class)->set($tenantB);

        try {
            app(EntitlementService::class)
                ->assertCanUsePersonalFinance($tenantB, $workspaceB, $ownerA);
            $this->fail('A user must not access another owner personal workspace.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('tenants', [
                'id' => $tenantB->getKey(),
                'personal_owner_id' => $ownerB->getKey(),
            ]);
        } finally {
            app(CurrentTenant::class)->set(null);
        }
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
            $user,
            [],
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

    public function test_downgrade_requires_owner_selection_and_persists_the_exact_writable_set(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('growth');
        $olderWorkspace = $this->createBusinessWorkspace($user, 'فضای قدیمی');
        $newerWorkspace = $this->createBusinessWorkspace($user, 'فضای انتخاب‌شده');
        $subscription = $tenant->subscription()->firstOrFail();
        $startPlan = Plan::query()->where('code', 'start')->firstOrFail();

        app(CurrentTenant::class)->set($tenant);

        try {
            app(ChangeSubscriptionPlan::class)->execute(
                $tenant,
                $startPlan->getKey(),
                $user,
            );

            $this->fail('A capacity downgrade must require explicit retained workspace selection.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('retained_workspace_ids', $exception->errors());
        }

        $this->assertSame(
            'growth',
            $subscription->fresh()->plan->code,
        );
        $this->assertDatabaseCount('subscription_workspace_selections', 0);
        $this->assertSame(
            0,
            DB::table('subscription_events')
                ->where('subscription_id', $subscription->getKey())
                ->where('event_type', 'plan_changed')
                ->count(),
        );

        app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            $startPlan->getKey(),
            $user,
            [$newerWorkspace->getKey()],
        );

        $this->assertSame('start', $subscription->fresh()->plan->code);
        $this->assertDatabaseHas('subscription_workspace_selections', [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'workspace_id' => $olderWorkspace->getKey(),
            'is_writable' => false,
        ]);
        $this->assertDatabaseHas('subscription_workspace_selections', [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'workspace_id' => $newerWorkspace->getKey(),
            'is_writable' => true,
        ]);
        $this->assertSame(
            [$newerWorkspace->getKey()],
            app(EntitlementService::class)
                ->writableBusinessWorkspaceIds($tenant)
                ->all(),
        );
    }

    public function test_paid_upgrade_preserves_owner_selection_and_fills_new_workspace_capacity(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('growth');
        $workspaces = collect([
            $this->createBusinessWorkspace($user, 'فضای اول'),
            $this->createBusinessWorkspace($user, 'فضای دوم'),
            $this->createBusinessWorkspace($user, 'فضای سوم'),
            $this->createBusinessWorkspace($user, 'فضای چهارم'),
        ])->values();

        $subscription = $tenant->subscription()->firstOrFail();
        $startPlan = Plan::query()->where('code', 'start')->firstOrFail();
        $growthPlan = Plan::query()->where('code', 'growth_3')->firstOrFail();

        app(CurrentTenant::class)->set($tenant);
        app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            $startPlan->getKey(),
            $user,
            [$workspaces[3]->getKey()],
        );

        $this->assertSame(
            [$workspaces[3]->getKey()],
            app(EntitlementService::class)
                ->writableBusinessWorkspaceIds($tenant)
                ->all(),
        );

        $selectedWorkspaceSelectionBeforeUpgrade = DB::table('subscription_workspace_selections')
            ->where('tenant_id', $tenant->getKey())
            ->where('subscription_id', $subscription->getKey())
            ->where('workspace_id', $workspaces[3]->getKey())
            ->first(['selected_by_user_id', 'selected_at']);
        $this->assertNotNull($selectedWorkspaceSelectionBeforeUpgrade);

        app(ApplySubscriptionProviderTransition::class)->execute(
            $subscription->fresh(),
            ['plan_id' => $growthPlan->getKey()],
            'activated',
            [
                'provider' => 'stripe',
                'payment_id' => 999001,
                'provider_transaction_id' => 'upgrade-test-transaction',
            ],
        );

        $this->assertSame($growthPlan->getKey(), $subscription->fresh()->plan_id);
        $this->assertSame(
            [$workspaces[0]->getKey(), $workspaces[1]->getKey(), $workspaces[3]->getKey()],
            app(EntitlementService::class)
                ->writableBusinessWorkspaceIds($tenant)
                ->all(),
        );
        $this->assertDatabaseHas('subscription_workspace_selections', [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'workspace_id' => $workspaces[2]->getKey(),
            'is_writable' => false,
        ]);
        $this->assertDatabaseHas('subscription_workspace_selections', [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'workspace_id' => $workspaces[3]->getKey(),
            'is_writable' => true,
            'selected_by_user_id' => $user->getKey(),
        ]);

        $selectedWorkspaceSelectionAfterUpgrade = DB::table('subscription_workspace_selections')
            ->where('tenant_id', $tenant->getKey())
            ->where('subscription_id', $subscription->getKey())
            ->where('workspace_id', $workspaces[3]->getKey())
            ->first(['selected_by_user_id', 'selected_at']);
        $this->assertNotNull($selectedWorkspaceSelectionAfterUpgrade);
        $this->assertSame(
            (int) $selectedWorkspaceSelectionBeforeUpgrade->selected_by_user_id,
            (int) $selectedWorkspaceSelectionAfterUpgrade->selected_by_user_id,
        );
        $this->assertSame(
            (string) $selectedWorkspaceSelectionBeforeUpgrade->selected_at,
            (string) $selectedWorkspaceSelectionAfterUpgrade->selected_at,
        );
    }

    public function test_downgrade_rejects_a_workspace_owned_by_another_tenant(): void
    {
        [$owner, $tenant] = $this->provisionTenantWithPlan('growth');
        $this->createBusinessWorkspace($owner, 'فضای متعلق به حساب اول');
        [$foreignOwner, $foreignTenant] = $this->provisionTenantWithPlan('growth');
        app(CurrentTenant::class)->set($foreignTenant);
        $foreignWorkspace = $this->createBusinessWorkspace($foreignOwner, 'فضای متعلق به حساب دوم');

        app(CurrentTenant::class)->set($tenant);
        $startPlan = Plan::query()->where('code', 'start')->firstOrFail();

        try {
            app(ChangeSubscriptionPlan::class)->execute(
                $tenant,
                $startPlan->getKey(),
                $owner,
                [$foreignWorkspace->getKey()],
            );
            $this->fail('A tenant must not select a foreign workspace as retained.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('retained_workspace_ids', $exception->errors());
        }

        $this->assertSame(
            'growth',
            Plan::query()->whereKey(
                DB::table('subscriptions')->where('tenant_id', $tenant->getKey())->value('plan_id'),
            )->value('code'),
        );
        $this->assertDatabaseCount('subscription_workspace_selections', 0);
    }

    public function test_owner_can_downgrade_over_http_with_an_explicit_workspace_selection(): void
    {
        [$owner, $tenant] = $this->provisionTenantWithPlan('growth');
        $olderWorkspace = $this->createBusinessWorkspace($owner, 'فضای قدیمی');
        $newerWorkspace = $this->createBusinessWorkspace($owner, 'فضای منتخب');
        $startPlan = Plan::query()->where('code', 'start')->firstOrFail();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('plans.index'))
            ->post(route('subscription.downgrade'), [
                'plan' => $startPlan->code,
                'retained_workspace_ids' => [$newerWorkspace->getKey()],
            ])
            ->assertRedirect(route('plans.index'))
            ->assertSessionHas('status', 'subscription-plan-downgraded')
            ->assertSessionHasNoErrors();

        $this->assertSame(
            $startPlan->getKey(),
            DB::table('subscriptions')->where('tenant_id', $tenant->getKey())->value('plan_id'),
        );
        $this->assertDatabaseHas('subscription_workspace_selections', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $olderWorkspace->getKey(),
            'is_writable' => false,
        ]);
        $this->assertDatabaseHas('subscription_workspace_selections', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $newerWorkspace->getKey(),
            'is_writable' => true,
        ]);
    }

    public function test_workspace_downgrade_endpoint_is_owner_only(): void
    {
        [$owner, $tenant] = $this->provisionTenantWithPlan('growth');
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $this->createBusinessWorkspace($owner, 'فضای اول');
        $this->createBusinessWorkspace($owner, 'فضای دوم');
        $startPlan = Plan::query()->where('code', 'start')->firstOrFail();

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('subscription.downgrade'), [
                'plan' => $startPlan->code,
                'retained_workspace_ids' => [],
            ])
            ->assertForbidden();

        $this->assertSame(
            'growth',
            (string) DB::table('subscriptions')
                ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
                ->where('subscriptions.tenant_id', $tenant->getKey())
                ->value('plans.code'),
        );
        $this->assertDatabaseCount('subscription_workspace_selections', 0);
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

    public function test_plan_change_to_a_plan_without_legacy_personal_finance_entitlement_succeeds(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('personal');
        $subscription = $tenant->subscription()->firstOrFail();
        $startPlan = Plan::query()->where('code', 'start')->firstOrFail();

        $this->assertDatabaseMissing('plan_entitlements', [
            'plan_id' => $startPlan->getKey(),
            'feature_key' => 'personal_finance',
        ]);

        app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            $startPlan->getKey(),
            $user,
        );

        $this->assertSame(
            $startPlan->getKey(),
            $subscription->fresh()->plan_id,
        );
        $this->assertDatabaseHas('subscription_events', [
            'subscription_id' => $subscription->getKey(),
            'event_type' => 'plan_changed',
            'to_plan_id' => $startPlan->getKey(),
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

    public function test_past_due_subscription_fails_closed_for_workspace_creation_and_snapshot_entitlements(): void
    {
        [$user, $tenant] = $this->provisionTenantWithPlan('growth');

        $tenant->subscription()->firstOrFail()->update([
            'status' => 'past_due',
        ]);

        try {
            $this->createBusinessWorkspace($user, 'فضای اشتراک معوق');
            $this->fail('A past-due subscription must not grant write entitlements before its renewal succeeds.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $snapshot = app(\App\Services\Subscriptions\EntitlementService::class)
            ->snapshotForTenant($tenant);

        $this->assertSame('past_due', $snapshot['subscription']['status']);
        $this->assertFalse($snapshot['subscription']['is_effective']);
        $this->assertSame([], $snapshot['writable_business_workspace_ids']);
        $this->assertDatabaseCount('workspaces', 1);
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
            [$oldestWorkspace->getKey()],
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
        $retainedWorkspace = $this->createBusinessWorkspace($owner, 'کسب‌وکار دارای سهمیه');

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
        app(ChangeSubscriptionPlan::class)->execute($tenant, $businessPlan->getKey(), $owner, [$retainedWorkspace->getKey()]);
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
        $retainedWorkspace = $this->createBusinessWorkspace($owner, 'کسب‌وکار دارای سهمیه');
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
        app(ChangeSubscriptionPlan::class)->execute($tenant, $businessPlan->getKey(), $owner, [$retainedWorkspace->getKey()]);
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
        $retainedWorkspace = $this->createBusinessWorkspace($owner, 'کسب‌وکار دارای سهمیه');
        $readOnlyWorkspace = $this->createBusinessWorkspace($owner, 'کسب‌وکار فقط‌خواندنی');

        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        app(ChangeSubscriptionPlan::class)->execute($tenant, $businessPlan->getKey(), $owner, [$retainedWorkspace->getKey()]);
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
        $retainedWorkspace = $this->createBusinessWorkspace($owner, 'کسب‌وکار دارای سهمیه');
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
            [$retainedWorkspace->getKey()],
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
            'level' => ((int) Plan::query()->max('level')) + 1,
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
            [$writableWorkspace->getKey()],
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
