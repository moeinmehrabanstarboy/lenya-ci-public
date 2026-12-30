<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\Growth\GrowthExperiment;
use App\Models\Growth\GrowthExperimentAssignment;
use App\Models\Growth\GrowthTrackingEvent;
use App\Models\Plan;
use App\Models\PlatformIntelligenceEvent;
use App\Models\User;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

final class PlatformIntelligenceAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_explicit_platform_admins_can_open_the_intelligence_center(): void
    {
        $admin = User::factory()->create();
        $businessManager = User::factory()->create();

        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->get('/admin/intelligence')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('section', 'overview')
                ->where('data.summary.users', 2));

        $this->actingAs($businessManager)
            ->get('/admin/intelligence')
            ->assertForbidden();
    }

    public function test_customer_cohorts_are_date_bounded_and_only_use_consented_activity(): void
    {
        $admin = User::factory()->create();
        $activeCustomer = User::factory()->create();
        $quietConsentedCustomer = User::factory()->create();
        $unconsentedNewCustomer = User::factory()->create();
        $oldCustomer = User::factory()->create();

        $activeCustomer->forceFill(['intelligence_analytics_consent_at' => now()])->save();
        $quietConsentedCustomer->forceFill(['intelligence_analytics_consent_at' => now()])->save();
        $oldCustomer->forceFill(['created_at' => now()->subDays(60)])->save();

        PlatformIntelligenceEvent::query()->create([
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'module.viewed',
            'user_id' => $activeCustomer->getKey(),
            'module' => 'dashboard',
            'source' => 'web',
            'session_fingerprint' => hash('sha256', 'active-customer-session'),
            'schema_version' => 1,
            'occurred_at' => now()->subDays(2),
        ]);

        // A legacy event from a user without consent must never enter a cohort count.
        PlatformIntelligenceEvent::query()->create([
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'module.viewed',
            'user_id' => $unconsentedNewCustomer->getKey(),
            'module' => 'dashboard',
            'source' => 'web',
            'session_fingerprint' => hash('sha256', 'unconsented-customer-session'),
            'schema_version' => 1,
            'occurred_at' => now()->subDays(2),
        ]);

        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        $from = now()->subDays(14)->toDateString();
        $to = now()->toDateString();

        $this->actingAs($admin)
            ->get('/admin/intelligence/customers?from='.$from.'&to='.$to.'&cohort=active')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('filters.cohort', 'active')
                ->where('data.cohort_counts.all', 5)
                ->where('data.cohort_counts.new', 4)
                ->where('data.cohort_counts.active', 1)
                ->where('data.cohort_counts.consented', 2)
                ->where('data.summary.tracked_users', 1)
                ->where('data.filtered_users', 1)
                ->where('data.customers.0.id', (int) $activeCustomer->getKey())
                ->missing('data.customers.1'));

        $this->actingAs($admin)
            ->get('/admin/intelligence/customers?from='.$from.'&to='.$to.'&cohort=consented')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.cohort', 'consented')
                ->where('data.filtered_users', 2));
    }

    public function test_customer_cohort_trend_is_daily_aggregated_and_excludes_unconsented_activity(): void
    {
        $admin = User::factory()->create();
        $activeCustomer = User::factory()->create();
        $unconsentedCustomer = User::factory()->create();

        $activeCustomer->forceFill(['intelligence_analytics_consent_at' => now()])->save();
        $activeEventAt = now()->subDay()->setTime(10, 0);

        PlatformIntelligenceEvent::query()->create([
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'module.viewed',
            'user_id' => $activeCustomer->getKey(),
            'module' => 'dashboard',
            'source' => 'web',
            'session_fingerprint' => hash('sha256', 'cohort-trend-active-session'),
            'schema_version' => 1,
            'occurred_at' => $activeEventAt,
        ]);

        // A legacy event without consent must not be counted as active telemetry.
        DB::table('platform_intelligence_events')->insert([
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'module.viewed',
            'user_id' => $unconsentedCustomer->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'module' => 'dashboard',
            'feature_key' => null,
            'source' => 'web',
            'session_fingerprint' => null,
            'properties' => null,
            'schema_version' => 1,
            'occurred_at' => $activeEventAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $today = now()->toDateString();
        $activeDay = $activeEventAt->toDateString();
        $from = now()->subDays(7)->toDateString();
        $to = now()->toDateString();

        $this->actingAs($admin)
            ->get('/admin/intelligence/customers?from='.$from.'&to='.$to)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('data.cohort_trend', function ($trend) use ($today, $activeDay): bool {
                    $todayPoint = collect($trend)->firstWhere('date', $today);
                    $activePoint = collect($trend)->firstWhere('date', $activeDay);

                    $this->assertNotNull($todayPoint);
                    $this->assertNotNull($activePoint);
                    $this->assertSame(3, (int) $todayPoint['new_users']);
                    $this->assertSame(1, (int) $activePoint['active_users']);
                    $this->assertSame(0, (int) $activePoint['new_users']);

                    return true;
                }));
    }

    public function test_customer_dimension_breakdowns_are_aggregate_and_consent_scoped(): void
    {
        $admin = User::factory()->create();
        $consentedMember = User::factory()->create();
        $unconsentedMember = User::factory()->create();

        $consentedMember->forceFill([
            'intelligence_analytics_consent_at' => now(),
        ])->save();

        $now = now();
        $businessPlanId = DB::table('plans')->where('code', 'business')->value('id');
        $growthPlanId = DB::table('plans')->where('code', 'growth')->value('id');
        $personalPlanId = DB::table('plans')->where('code', 'personal')->value('id');

        $this->assertNotNull($businessPlanId);
        $this->assertNotNull($growthPlanId);
        $this->assertNotNull($personalPlanId);

        $createBusinessTenant = function (
            User $member,
            string $name,
            string $slug,
            string $profileId,
            int $planId,
        ) use ($now): void {
            $tenantId = DB::table('tenants')->insertGetId([
                'name' => $name,
                'created_by' => $member->getKey(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('tenant_user')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $member->getKey(),
                'role' => 'owner',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $workspaceId = DB::table('workspaces')->insertGetId([
                'tenant_id' => $tenantId,
                'type' => 'business',
                'workspace_profile' => $profileId,
                'name' => $name,
                'slug' => $slug,
                'personal_tenant_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('workspace_user')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'user_id' => $member->getKey(),
                'role' => 'owner',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('subscriptions')->insert([
                'tenant_id' => $tenantId,
                'plan_id' => $planId,
                'status' => 'active',
                'starts_at' => $now->copy()->subDay(),
                'ends_at' => null,
                'cancel_at_period_end' => false,
                'canceled_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        };

        $createBusinessTenant(
            $consentedMember,
            'Consented tenant',
            'consented-workspace',
            'commercial.retail',
            (int) $businessPlanId,
        );
        $createBusinessTenant(
            $unconsentedMember,
            'Unconsented tenant',
            'unconsented-workspace',
            'commercial.restaurant',
            (int) $growthPlanId,
        );

        $expiredTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Expired subscription tenant',
            'created_by' => $admin->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('subscriptions')->insert([
            'tenant_id' => $expiredTenantId,
            'plan_id' => $personalPlanId,
            'status' => 'active',
            'starts_at' => $now->copy()->subDays(30),
            'ends_at' => $now->copy()->subDay(),
            'cancel_at_period_end' => false,
            'canceled_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        $from = $now->copy()->subDays(7)->toDateString();
        $to = $now->toDateString();

        $this->actingAs($admin)
            ->get('/admin/intelligence/customers?from='.$from.'&to='.$to)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('data.plan_breakdown', function ($items): bool {
                    $plans = collect($items)->keyBy('plan_code');

                    $this->assertSame(1, (int) $plans['business']['tenants']);
                    $this->assertSame(1, (int) $plans['growth']['tenants']);
                    $this->assertArrayNotHasKey('personal', $plans->all());
                    $this->assertArrayNotHasKey('tenant_id', $items[0]);

                    return true;
                })
                ->where('data.workspace_profile_breakdown', function ($items): bool {
                    $this->assertCount(1, $items);
                    $this->assertSame('commercial.retail', $items[0]['profile_id']);
                    $this->assertSame(1, (int) $items[0]['workspaces']);
                    $this->assertSame(1, (int) $items[0]['consenting_members']);
                    $this->assertArrayNotHasKey('workspace_id', $items[0]);
                    $this->assertArrayNotHasKey('user_id', $items[0]);

                    return true;
                }));
    }

    public function test_each_intelligence_section_uses_the_same_platform_admin_guard(): void
    {
        $user = User::factory()->create();
        config(['growth.platform_admin_ids' => []]);

        foreach ([
            'customers', 'behavior', 'needs', 'products', 'growth',
            'flame', 'health', 'opportunities', 'personalization',
            'feedback', 'trends', 'experiments', 'privacy', 'reports',
        ] as $section) {
            $this->actingAs($user)
                ->get('/admin/intelligence/'.$section)
                ->assertForbidden();
        }
    }

    public function test_authenticated_users_can_submit_minimal_module_view_events(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['intelligence_analytics_consent_at' => now()])->save();

        $this->actingAs($user)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'module.viewed',
                'module' => 'dashboard',
            ])
            ->assertAccepted()
            ->assertJson(['accepted' => true]);

        $event = PlatformIntelligenceEvent::query()->sole();

        $this->assertSame((int) $user->getKey(), (int) $event->user_id);
        $this->assertNull($event->tenant_id);
        $this->assertNull($event->workspace_id);
        $this->assertSame('dashboard', $event->module);
        $this->assertSame('web', $event->source);
        $this->assertSame(1, $event->schema_version);
        $this->assertNotSame(session()->getId(), $event->session_fingerprint);
        $this->assertSame(64, strlen((string) $event->session_fingerprint));
    }

    public function test_feature_usage_events_store_allowlisted_keys_in_the_structured_column(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['intelligence_analytics_consent_at' => now()])->save();

        $this->actingAs($user)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'feature.used',
                'module' => 'workspace',
                'feature' => 'workspace.branch.create',
            ])
            ->assertAccepted()
            ->assertJson(['accepted' => true]);

        $event = PlatformIntelligenceEvent::query()->sole();

        $this->assertSame('feature.used', $event->event_name);
        $this->assertSame('workspace.branch.create', $event->feature_key);
        $this->assertNull($event->properties);
    }

    public function test_internal_event_taxonomy_persists_only_allowlisted_lifecycle_metadata(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['intelligence_analytics_consent_at' => now()])->save();
        $recorder = app(RecordPlatformIntelligenceEvent::class);

        $this->assertTrue($recorder->record(
            eventName: 'workflow.completed',
            userId: (int) $user->getKey(),
            tenantId: null,
            workspaceId: null,
            module: 'flame',
            properties: ['workflow_key' => 'flame.write_action', 'outcome' => 'success'],
        ));
        $this->assertTrue($recorder->record(
            eventName: 'checkout.started',
            userId: (int) $user->getKey(),
            tenantId: null,
            workspaceId: null,
            module: 'subscriptions',
            properties: ['plan_code' => 'growth', 'billing_interval' => 'month'],
        ));
        $this->assertTrue($recorder->record(
            eventName: 'flame.action.completed',
            userId: (int) $user->getKey(),
            tenantId: null,
            workspaceId: null,
            module: 'flame',
            properties: ['tool_key' => 'inventory_adjust'],
        ));
        $this->assertTrue($recorder->record(
            eventName: 'support.requested',
            userId: (int) $user->getKey(),
            tenantId: null,
            workspaceId: null,
            module: 'settings',
            properties: ['support_category' => 'support'],
        ));

        $this->assertDatabaseCount('platform_intelligence_events', 4);
        $checkout = PlatformIntelligenceEvent::query()
            ->where('event_name', 'checkout.started')
            ->sole();

        $this->assertSame([
            'plan_code' => 'growth',
            'billing_interval' => 'month',
        ], $checkout->properties);
    }

    public function test_client_cannot_assign_event_to_another_user_or_tenant(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'module.viewed',
                'module' => 'dashboard',
                'user_id' => $otherUser->getKey(),
                'tenant_id' => 999,
                'workspace_id' => 999,
                'session_id' => 'raw-session-id',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'tenant_id', 'workspace_id', 'session_id']);

        $this->assertDatabaseCount('platform_intelligence_events', 0);
    }

    public function test_analytics_persistence_failure_does_not_interrupt_product_operation_or_log_exception_details(): void
    {
        DB::shouldReceive('transaction')
            ->once()
            ->andThrow(new RuntimeException('private payload must never be logged'));

        Log::shouldReceive('warning')
            ->once()
            ->with('Platform intelligence event persistence failed.', [
                'event_name' => 'module.viewed',
                'exception_class' => RuntimeException::class,
            ]);

        $recorded = app(RecordPlatformIntelligenceEvent::class)->record(
            eventName: 'module.viewed',
            userId: 1,
            tenantId: null,
            workspaceId: null,
            module: 'dashboard',
        );

        $this->assertFalse($recorded);
    }

    public function test_unknown_events_and_free_form_properties_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'private.message.read',
                'module' => 'dashboard',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('event_name');

        $this->actingAs($user)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'checkout.started',
                'module' => 'subscriptions',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('event_name');

        $this->actingAs($user)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'module.viewed',
                'module' => 'dashboard',
                'properties' => ['message' => 'private text'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('properties');

        $this->assertDatabaseCount('platform_intelligence_events', 0);
    }

    public function test_only_platform_admins_can_open_a_customer_360_profile(): void
    {
        $admin = User::factory()->create();
        $customer = User::factory()->create([
            'name' => 'Customer 360 profile',
            'email' => 'customer-profile@lenya.test',
        ]);
        $businessManager = User::factory()->create();

        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->get('/admin/intelligence/customers/'.$customer->getKey())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/customer')
                ->where('data.user.name', 'Customer 360 profile')
                ->where('data.summary.tenants', 0)
                ->where('data.summary.workspaces', 0));

        $this->assertDatabaseHas('growth_audit_logs', [
            'actor_id' => $admin->getKey(),
            'action' => 'intelligence.customer_profile.viewed',
            'subject_type' => 'user',
            'subject_id' => $customer->getKey(),
        ]);

        $this->actingAs($businessManager)
            ->get('/admin/intelligence/customers/'.$customer->getKey())
            ->assertForbidden();
    }

    public function test_customer_360_uses_real_tenant_workspace_profile_branch_and_plan_membership_data(): void
    {
        $admin = User::factory()->create();
        $customer = User::factory()->create([
            'name' => 'Customer 360 business owner',
            'email' => 'customer-360-owner@lenya.test',
        ]);
        $customer->forceFill(['intelligence_analytics_consent_at' => now()])->save();

        $tenant = app(ProvisionPersonalTenant::class)->execute($customer);
        $growthPlan = Plan::query()->where('code', 'growth_3')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $customer,
            ['name' => 'فضای فروشگاه نمایه مشتری'],
            [
                'name' => 'سازمان نمایه مشتری',
                'business_type' => 'retail',
            ],
        );

        app(CreateBranch::class)->execute($workspace, $customer, [
            'name' => 'شعبه نمایه مشتری',
            'code' => 'C360-BRANCH',
            'is_main' => true,
            'status' => 'active',
        ]);

        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->get('/admin/intelligence/customers/'.$customer->getKey())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/customer')
                ->where('data.user.name', 'Customer 360 business owner')
                ->where('data.summary.tenants', 1)
                ->where('data.summary.workspaces', 2)
                ->where('data.summary.active_branches', 1)
                ->where('data.summary.tracked_events', 6)
                ->has('data.subscriptions', 1)
                ->where('data.subscriptions.0.plan_code', 'growth_3')
                ->has('data.workspaces', 2)
                ->where('data.workspaces.1.type', 'business')
                ->where('data.workspaces.1.profile_id', 'commercial.retail')
                ->where('data.workspaces.1.profile_name_en', 'Retail')
                ->where('data.workspaces.1.profile_name', 'فروشگاه و خرده‌فروشی')
                ->where('data.workspaces.1.profile_module_keys.0', 'store')
                ->where('data.workspaces.1.active_branches', 1)
                ->where('data.workspaces.1.licensed_module_keys.1', 'store')
                ->where('data.workspaces.1.licensed_modules.1', 'فروشگاه')
                ->has('data.recent_activity', 6)
                ->where('data.recent_activity.0.event_name', 'feature.used')
                ->where('data.recent_activity.0.feature_key', 'workspace.branch.create'));

        $this->actingAs($admin)
            ->get('/admin/intelligence/opportunities')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('data.summary.eligible_workspaces', 1)
                ->where('data.summary.workspaces_with_unused_licensed_modules', 1)
                ->where('data.opportunities.0.workspace_name', 'فضای فروشگاه نمایه مشتری'));

        $this->assertDatabaseHas('growth_audit_logs', [
            'actor_id' => $admin->getKey(),
            'action' => 'intelligence.customer_profile.viewed',
            'subject_type' => 'user',
            'subject_id' => $customer->getKey(),
        ]);
    }

    public function test_customer_360_reports_consent_gated_feature_adoption_counts_and_unknown_keys(): void
    {
        $admin = User::factory()->create();
        $customer = User::factory()->create();
        $otherCustomer = User::factory()->create();
        $unconsentedCustomer = User::factory()->create();

        $customer->forceFill(['intelligence_analytics_consent_at' => now()])->save();
        $otherCustomer->forceFill(['intelligence_analytics_consent_at' => now()])->save();

        $recorder = app(RecordPlatformIntelligenceEvent::class);

        foreach (['workspace.branch.create', 'workspace.branch.create'] as $featureKey) {
            $this->assertTrue($recorder->record(
                eventName: 'feature.used',
                userId: (int) $customer->getKey(),
                tenantId: null,
                workspaceId: null,
                module: 'workspace',
                properties: ['feature_key' => $featureKey],
            ));
        }

        $branchEventIds = DB::table('platform_intelligence_events')
            ->where('user_id', $customer->getKey())
            ->where('feature_key', 'workspace.branch.create')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $this->assertCount(2, $branchEventIds);

        $firstUsedAt = now()->subDays(9)->startOfSecond();
        $lastUsedAt = now()->subDay()->startOfSecond();

        DB::table('platform_intelligence_events')
            ->where('id', $branchEventIds[0])
            ->update(['occurred_at' => $firstUsedAt]);
        DB::table('platform_intelligence_events')
            ->where('id', $branchEventIds[1])
            ->update(['occurred_at' => $lastUsedAt]);

        $this->assertTrue($recorder->record(
            eventName: 'feature.used',
            userId: (int) $customer->getKey(),
            tenantId: null,
            workspaceId: null,
            module: 'personal-finance',
            properties: ['feature_key' => 'financial.transaction.record'],
        ));
        $this->assertTrue($recorder->record(
            eventName: 'feature.used',
            userId: (int) $customer->getKey(),
            tenantId: null,
            workspaceId: null,
            module: 'workspace',
            properties: ['feature_key' => 'workspace.experimental.unlisted'],
        ));

        $this->assertTrue($recorder->record(
            eventName: 'feature.used',
            userId: (int) $otherCustomer->getKey(),
            tenantId: null,
            workspaceId: null,
            module: 'workspace',
            properties: ['feature_key' => 'workspace.branch.create'],
        ));

        $this->assertFalse($recorder->record(
            eventName: 'feature.used',
            userId: (int) $unconsentedCustomer->getKey(),
            tenantId: null,
            workspaceId: null,
            module: 'workspace',
            properties: ['feature_key' => 'workspace.branch.create'],
        ));

        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->get('/admin/intelligence/customers/'.$customer->getKey())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/customer')
                ->where('data.analytics_consent', true)
                ->where('data.feature_usage_status', 'partial')
                ->where('data.feature_usage_summary.total_recorded_uses', 4)
                ->where('data.feature_usage_summary.known_feature_uses', 3)
                ->where('data.feature_usage_summary.observed_features', 2)
                ->where('data.feature_usage_summary.unregistered_features', 1)
                ->where('data.feature_usage.2.feature_key', 'workspace.branch.create')
                ->where('data.feature_usage.2.uses', 2)
                ->where('data.feature_usage', function ($featureUsage) use ($firstUsedAt, $lastUsedAt): bool {
                    $branchUsage = collect($featureUsage)->firstWhere(
                        'feature_key',
                        'workspace.branch.create',
                    );

                    $this->assertNotNull($branchUsage);
                    $this->assertSame(2, $branchUsage['uses']);
                    $this->assertSame(
                        $firstUsedAt->toDateTimeString(),
                        $branchUsage['first_used_at'],
                    );
                    $this->assertSame(
                        $lastUsedAt->toDateTimeString(),
                        $branchUsage['last_used_at'],
                    );

                    $financialUsage = collect($featureUsage)->firstWhere(
                        'feature_key',
                        'financial.transaction.record',
                    );

                    $this->assertNotNull($financialUsage);
                    $this->assertSame(1, $financialUsage['uses']);

                    return true;
                })
                ->where('data.unknown_features.0.feature_key', 'workspace.experimental.unlisted')
                ->where('data.unknown_features.0.uses', 1));

        $this->actingAs($admin)
            ->get('/admin/intelligence/customers/'.$unconsentedCustomer->getKey())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/customer')
                ->where('data.analytics_consent', false)
                ->where('data.feature_usage_status', 'consent_required')
                ->has('data.feature_usage', 0)
                ->has('data.unknown_features', 0)
                ->where('data.feature_usage_summary.total_recorded_uses', 0));
    }

    public function test_customer_health_needs_and_personalization_use_only_consented_telemetry(): void
    {
        $admin = User::factory()->create();
        $consented = User::factory()->create([
            'name' => 'Consented insight account',
            'email' => 'consented-insight@lenya.test',
        ]);
        $notConsented = User::factory()->create([
            'name' => 'Unconsented account',
            'email' => 'unconsented-insight@lenya.test',
        ]);
        $consented->forceFill(['intelligence_analytics_consent_at' => now()])->save();

        $this->actingAs($consented)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'module.viewed',
                'module' => 'dashboard',
            ])
            ->assertJson(['accepted' => true]);

        // Simulate a legacy event from before consent existed. It must not be
        // visible in any current analytics aggregate for a non-consenting user.
        DB::table('platform_intelligence_events')->insert([
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'module.viewed',
            'user_id' => $notConsented->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'module' => 'projects',
            'feature_key' => null,
            'source' => 'web',
            'session_fingerprint' => null,
            'properties' => null,
            'schema_version' => 1,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->get('/admin/intelligence/health')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('data.summary.measured_users', 1)
                ->where('data.summary.at_risk', 1)
                ->where('data.health_customers.0.name', 'Consented insight account'));

        $this->actingAs($admin)
            ->get('/admin/intelligence/needs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('data.summary.observed_modules', 0));

        $this->actingAs($admin)
            ->get('/admin/intelligence/personalization')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('data.module_interests.0.module', 'dashboard')
                ->missing('data.module_interests.1'));
    }

    public function test_guests_cannot_submit_product_behavior_events(): void
    {
        $this->postJson('/intelligence/events', [
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'module.viewed',
            'module' => 'dashboard',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('platform_intelligence_events', 0);
    }

    public function test_experiment_insights_use_existing_pseudonymous_assignments_and_goal_events(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $experiment = GrowthExperiment::query()->create([
            'name' => 'آزمون مرکز هوشمندی',
            'slug' => 'intelligence-experiment-test',
            'goal_event' => 'lead_submit',
            'status' => 'running',
            'traffic_allocation' => 10000,
        ]);

        $variantA = $experiment->variants()->create([
            'variant_key' => 'a',
            'name' => 'نسخه A',
            'content' => ['headline' => 'A'],
            'allocation_basis_points' => 5000,
        ]);
        $variantB = $experiment->variants()->create([
            'variant_key' => 'b',
            'name' => 'نسخه B',
            'content' => ['headline' => 'B'],
            'allocation_basis_points' => 5000,
        ]);

        $visitorA = str_repeat('a', 64);
        $visitorB = str_repeat('b', 64);
        $assignedAt = now()->subMinutes(10);

        GrowthExperimentAssignment::query()->create([
            'experiment_id' => $experiment->getKey(),
            'variant_id' => $variantA->getKey(),
            'visitor_key' => $visitorA,
            'assigned_at' => $assignedAt,
        ]);
        GrowthExperimentAssignment::query()->create([
            'experiment_id' => $experiment->getKey(),
            'variant_id' => $variantB->getKey(),
            'visitor_key' => $visitorB,
            'assigned_at' => $assignedAt,
        ]);

        GrowthTrackingEvent::query()->create([
            'event_name' => 'lead_submit',
            'visitor_key' => $visitorA,
            'occurred_at' => now()->subMinutes(2),
        ]);
        GrowthTrackingEvent::query()->create([
            'event_name' => 'lead_submit',
            'visitor_key' => $visitorA,
            'occurred_at' => now()->subMinute(),
        ]);
        GrowthTrackingEvent::query()->create([
            'event_name' => 'lead_submit',
            'visitor_key' => $visitorB,
            'occurred_at' => now()->subMinutes(20),
        ]);

        $this->actingAs($admin)
            ->get('/admin/intelligence/experiments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('data.summary.experiments', 1)
                ->where('data.summary.running', 1)
                ->where('data.summary.assignments', 2)
                ->where('data.experiments.0.variants.0.assigned', 1)
                ->where('data.experiments.0.variants.0.conversions', 1)
                ->where('data.experiments.0.variants.0.conversion_rate', 100)
                ->where('data.experiments.0.variants.0.sample_size_status', 'insufficient')
                ->where('data.experiments.0.variants.1.assigned', 1)
                ->where('data.experiments.0.variants.1.conversions', 0)
                ->where('data.experiments.0.variants.1.sample_size_status', 'insufficient')
                ->missing('data.experiments.0.visitor_keys'));
    }

    public function test_growth_intelligence_uses_aggregated_acquisition_and_lead_sources(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $visitor = str_repeat('e', 64);
        $now = now();

        DB::table('growth_tracking_events')->insert([
            [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'page_view',
                'visitor_key' => $visitor,
                'session_key' => null,
                'industry_id' => null,
                'campaign_id' => null,
                'page_path' => '/pricing',
                'referrer_host' => null,
                'utm' => null,
                'properties' => null,
                'occurred_at' => $now->copy()->subMinutes(8),
                'created_at' => $now->copy()->subMinutes(8),
                'updated_at' => $now->copy()->subMinutes(8),
            ],
            [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'cta_click',
                'visitor_key' => $visitor,
                'session_key' => null,
                'industry_id' => null,
                'campaign_id' => null,
                'page_path' => '/pricing',
                'referrer_host' => null,
                'utm' => null,
                'properties' => null,
                'occurred_at' => $now->copy()->subMinutes(7),
                'created_at' => $now->copy()->subMinutes(7),
                'updated_at' => $now->copy()->subMinutes(7),
            ],
            [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'lead_submit',
                'visitor_key' => $visitor,
                'session_key' => null,
                'industry_id' => null,
                'campaign_id' => null,
                'page_path' => '/pricing',
                'referrer_host' => null,
                'utm' => null,
                'properties' => null,
                'occurred_at' => $now->copy()->subMinutes(6),
                'created_at' => $now->copy()->subMinutes(6),
                'updated_at' => $now->copy()->subMinutes(6),
            ],
        ]);

        DB::table('growth_leads')->insert([
            'industry_id' => null,
            'campaign_id' => null,
            'name' => 'Private lead name',
            'email' => 'private-lead@example.test',
            'phone' => null,
            'company' => null,
            'source' => 'website',
            'stage' => 'qualified',
            'score' => 80,
            'status' => 'open',
            'lost_reason' => null,
            'next_follow_up_at' => null,
            'qualified_at' => $now,
            'won_at' => null,
            'lost_at' => null,
            'attribution' => null,
            'assigned_to' => null,
            'created_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($admin)
            ->get('/admin/intelligence/growth')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('data.summary.pricing_views', 1)
                ->where('data.summary.pricing_visitors', 1)
                ->where('data.summary.leads', 1)
                ->where('data.public_funnel.1.event_name', 'lead_submit')
                ->where('data.public_funnel.1.unique_visitors', 1)
                ->where('data.lead_pipeline.0.stage', 'qualified')
                ->where('data.lead_pipeline.0.total', 1)
                ->missing('data.leads')
                ->missing('data.private-lead@example.test'));
    }

    public function test_intelligence_csv_exports_are_platform_admin_only_aggregate_and_audited(): void
    {
        $admin = User::factory()->create();
        $businessManager = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $response = $this->actingAs($admin)
            ->get('/admin/intelligence/overview/export?from=2026-12-01&to=2026-12-18')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('x-content-type-options', 'nosniff');

        $csv = $response->streamedContent();
        $this->assertStringContainsString('کاربران ثبت‌شده', $csv);
        $this->assertStringContainsString('از تاریخ', $csv);
        $this->assertStringNotContainsString($businessManager->email, $csv);

        $this->assertDatabaseHas('growth_audit_logs', [
            'actor_id' => $admin->getKey(),
            'action' => 'intelligence.report.exported',
            'subject_type' => 'intelligence_report',
        ]);

        $this->actingAs($businessManager)
            ->get('/admin/intelligence/overview/export')
            ->assertForbidden();

        $this->actingAs($admin)
            ->get('/admin/intelligence/customers/export')
            ->assertNotFound();

        $this->actingAs($admin)
            ->get('/admin/intelligence/privacy/export')
            ->assertNotFound();
    }

    public function test_csv_cell_sanitizer_neutralizes_formula_prefixes_and_preserves_safe_values(): void
    {
        $controller = app(\App\Http\Controllers\PlatformAdmin\PlatformIntelligenceController::class);
        $sanitizer = new \ReflectionMethod($controller, 'safeCsvCell');

        $this->assertSame("'=1+1", $sanitizer->invoke($controller, '=1+1'));
        $this->assertSame("'  @SUM(A1:A2)", $sanitizer->invoke($controller, '  @SUM(A1:A2)'));
        $this->assertSame("'\t=1+1", $sanitizer->invoke($controller, "\t=1+1"));
        $this->assertSame("'\n=1+1", $sanitizer->invoke($controller, "\n=1+1"));
        $this->assertSame("'\r@SUM(A1:A2)", $sanitizer->invoke($controller, "\r@SUM(A1:A2)"));
        $this->assertSame("'\u{00A0}=1+1", $sanitizer->invoke($controller, "\u{00A0}=1+1"));
        $this->assertSame("'\u{FEFF}=1+1", $sanitizer->invoke($controller, "\u{FEFF}=1+1"));
        $this->assertSame("'+cmd", $sanitizer->invoke($controller, '+cmd'));
        $this->assertSame("'-1+2", $sanitizer->invoke($controller, '-1+2'));
        $this->assertSame('ordinary text', $sanitizer->invoke($controller, 'ordinary text'));
        $this->assertSame('', $sanitizer->invoke($controller, null));
        $this->assertSame('', $sanitizer->invoke($controller, ['not', 'scalar']));
    }

    public function test_flame_analytics_use_request_metadata_without_loading_private_message_content(): void
    {
        $admin = User::factory()->create();
        $customer = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $now = now();
        $conversationId = DB::table('ai_conversations')->insertGetId([
            'user_id' => $customer->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'scope' => 'private',
            'title' => 'private conversation title',
            'last_message_at' => $now,
            'metadata' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('ai_requests')->insert([
            'id' => (string) Str::uuid(),
            'conversation_id' => $conversationId,
            'user_id' => $customer->getKey(),
            'client_request_id' => (string) Str::uuid(),
            'status' => 'completed',
            'failure_code' => null,
            'started_at' => $now->copy()->subSecond(),
            'completed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($admin)
            ->get('/admin/intelligence/flame')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('data.summary.requests', 1)
                ->where('data.summary.request_users', 1)
                ->where('data.summary.actions', 0)
                ->where('data.request_statuses.0.status', 'completed')
                ->missing('data.messages')
                ->missing('data.conversation_title'));
    }
}
