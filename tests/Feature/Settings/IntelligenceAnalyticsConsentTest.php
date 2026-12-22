<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Models\Plan;
use App\Models\Tenant;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\UserPreferences\UserPreferenceService;
use App\Ai\Memory\MemoryService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class IntelligenceAnalyticsConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_collection_is_off_until_user_explicitly_opts_in(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/settings/privacy')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/privacy')
                ->where('analyticsEnabled', false)
                ->where('retentionDays', 180));

        $this->actingAs($user)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'module.viewed',
                'module' => 'dashboard',
            ])
            ->assertAccepted()
            ->assertJson(['accepted' => false]);

        $this->assertDatabaseCount('platform_intelligence_events', 0);

        $this->actingAs($user)
            ->patch('/settings/privacy/intelligence-consent', [
                'analytics_consent' => true,
            ])
            ->assertRedirect(route('privacy.edit', absolute: false));

        $this->assertNotNull($user->fresh()->intelligence_analytics_consent_at);

        $this->actingAs($user)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'module.viewed',
                'module' => 'dashboard',
            ])
            ->assertAccepted()
            ->assertJson(['accepted' => true]);

        $this->assertDatabaseCount('platform_intelligence_events', 1);
    }

    public function test_withdrawal_deletes_only_current_users_analytics_and_blocks_future_events(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $user->forceFill(['intelligence_analytics_consent_at' => now()])->save();
        $otherUser->forceFill(['intelligence_analytics_consent_at' => now()])->save();

        $this->actingAs($user)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'module.viewed',
                'module' => 'workspace',
            ])
            ->assertJson(['accepted' => true]);

        $this->actingAs($otherUser)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'module.viewed',
                'module' => 'dashboard',
            ])
            ->assertJson(['accepted' => true]);

        $this->assertDatabaseCount('platform_intelligence_events', 2);

        $this->actingAs($user)
            ->patch('/settings/privacy/intelligence-consent', [
                'analytics_consent' => false,
            ])
            ->assertRedirect(route('privacy.edit', absolute: false));

        $this->assertNull($user->fresh()->intelligence_analytics_consent_at);
        $this->assertDatabaseMissing('platform_intelligence_events', [
            'user_id' => $user->getKey(),
        ]);
        $this->assertDatabaseHas('platform_intelligence_events', [
            'user_id' => $otherUser->getKey(),
        ]);
        $this->assertDatabaseCount('platform_intelligence_events', 1);

        $this->actingAs($user)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'module.viewed',
                'module' => 'dashboard',
            ])
            ->assertJson(['accepted' => false]);

        $this->assertDatabaseCount('platform_intelligence_events', 1);
    }

    public function test_account_deletion_cascades_its_product_telemetry_rows(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['intelligence_analytics_consent_at' => now()])->save();

        $this->actingAs($user)
            ->postJson('/intelligence/events', [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'module.viewed',
                'module' => 'dashboard',
            ])
            ->assertJson(['accepted' => true]);

        $this->assertDatabaseCount('platform_intelligence_events', 1);

        $user->delete();

        $this->assertDatabaseCount('platform_intelligence_events', 0);
    }

    public function test_password_confirmed_account_export_contains_only_the_users_identity_memberships_and_consent_analytics(): void
    {
        config(['intelligence.retention_days' => 30]);

        $tenantOwner = User::factory()->create(['name' => 'Tenant owner']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($tenantOwner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);
        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $tenantOwner,
            ['name' => 'Shared account export workspace'],
            ['name' => 'Shared account export organization', 'business_type' => 'retail'],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $tenantOwner, [
            'name' => 'Shared account export branch',
            'code' => 'ACCOUNT-EXPORT-01',
            'is_main' => true,
        ]);

        $user = User::factory()->create([
            'name' => 'Export subject',
            'email' => 'export.subject@example.test',
        ]);
        $tenant->users()->attach($user->getKey(), [
            'role' => 'member',
            'status' => 'inactive',
        ]);
        $workspace->users()->attach($user->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $user->getKey(),
            'role' => 'employee',
            'status' => 'inactive',
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user->forceFill(['intelligence_analytics_consent_at' => now()])->save();
        app(UserPreferenceService::class)->update($user, [
            'locale' => 'en',
            'palette' => 'blue',
        ]);
        app(MemoryService::class)->create($user, 'private', [
            'title' => 'Private exported memory',
            'content' => 'This is the owner’s private AI memory.',
            'source_type' => 'manual',
            'sensitivity' => 'normal',
            'consent' => true,
        ]);
        $eventUuid = (string) Str::uuid();
        DB::table('platform_intelligence_events')->insert([
            'event_uuid' => $eventUuid,
            'event_name' => 'feature.used',
            'user_id' => $user->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'module' => 'workspace',
            'feature_key' => 'workspace.member.view',
            'source' => 'web',
            'session_fingerprint' => str_repeat('a', 64),
            'properties' => json_encode(['private_marker' => 'must-not-be-exported'], JSON_THROW_ON_ERROR),
            'schema_version' => 1,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $expiredEventUuid = (string) Str::uuid();
        DB::table('platform_intelligence_events')->insert([
            'event_uuid' => $expiredEventUuid,
            'event_name' => 'feature.used',
            'user_id' => $user->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'module' => 'workspace',
            'feature_key' => 'workspace.member.view',
            'source' => 'web',
            'session_fingerprint' => str_repeat('d', 64),
            'properties' => null,
            'schema_version' => 1,
            'occurred_at' => now()->subDays(31),
            'created_at' => now()->subDays(31),
            'updated_at' => now()->subDays(31),
        ]);

        $otherUser = User::factory()->create([
            'email' => 'other.person@example.test',
        ]);
        DB::table('platform_intelligence_events')->insert([
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'module.viewed',
            'user_id' => $otherUser->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'module' => 'dashboard',
            'feature_key' => null,
            'source' => 'web',
            'session_fingerprint' => str_repeat('b', 64),
            'properties' => json_encode(['private_marker' => 'other-user-secret'], JSON_THROW_ON_ERROR),
            'schema_version' => 1,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/settings/privacy/export')
            ->assertOk()
            ->assertDownload()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $encoded = $response->streamedContent();
        $payload = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('lenya.account-identity-export', $payload['format']);
        $this->assertSame($user->email, $payload['account']['email']);
        $this->assertSame('en', $payload['preferences']['locale']);
        $this->assertSame('blue', $payload['preferences']['palette']);
        $this->assertSame('Private exported memory', $payload['private_ai_memories'][0]['title']);
        $this->assertSame('This is the owner’s private AI memory.', $payload['private_ai_memories'][0]['content']);
        $this->assertTrue($payload['account']['two_factor_enabled'] === false);
        $this->assertSame(1, count($payload['tenant_memberships']));
        $this->assertSame('inactive', $payload['tenant_memberships'][0]['status']);
        $this->assertSame(1, count($payload['personal_tenant_ownerships']));
        $this->assertSame($tenant->getKey(), $payload['personal_tenant_ownerships'][0]['id']);
        $this->assertSame(1, count($payload['workspace_memberships']));
        $this->assertSame('active', $payload['workspace_memberships'][0]['status']);
        $this->assertSame(1, count($payload['branch_memberships']));
        $this->assertSame('inactive', $payload['branch_memberships'][0]['status']);
        $this->assertSame($eventUuid, $payload['usage_analytics']['events'][0]['event_uuid']);
        $this->assertSame(1, $payload['usage_analytics']['event_count']);
        $this->assertSame(1, $payload['usage_analytics']['exported_event_count']);
        $this->assertFalse($payload['usage_analytics']['truncated']);
        $this->assertTrue($payload['usage_analytics']['included']);
        $this->assertArrayNotHasKey('session_fingerprint', $payload['usage_analytics']['events'][0]);
        $this->assertArrayNotHasKey('properties', $payload['usage_analytics']['events'][0]);

        $this->assertStringNotContainsString('other.person@example.test', $encoded);
        $this->assertStringNotContainsString('other-user-secret', $encoded);
        $this->assertStringNotContainsString($expiredEventUuid, $encoded);
        $this->assertStringNotContainsString(str_repeat('d', 64), $encoded);
        $this->assertStringNotContainsString('must-not-be-exported', $encoded);
        $this->assertStringNotContainsString(str_repeat('a', 64), $encoded);
        $this->assertArrayNotHasKey('password', $payload['account']);
        $this->assertArrayNotHasKey('two_factor_secret', $payload['account']);
        $this->assertArrayNotHasKey('remember_token', $payload['account']);
        $this->assertStringContainsString('shared Workspace operational and financial records', $encoded);
    }

    public function test_account_export_omits_usage_events_when_analytics_consent_is_off(): void
    {
        $user = User::factory()->create();
        DB::table('platform_intelligence_events')->insert([
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'module.viewed',
            'user_id' => $user->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'module' => 'dashboard',
            'feature_key' => null,
            'source' => 'web',
            'session_fingerprint' => str_repeat('c', 64),
            'properties' => null,
            'schema_version' => 1,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/settings/privacy/export')
            ->assertOk();

        $payload = json_decode($response->streamedContent(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertFalse($payload['privacy']['analytics_consent_enabled']);
        $this->assertFalse($payload['usage_analytics']['included']);
        $this->assertSame(0, $payload['usage_analytics']['event_count']);
        $this->assertSame([], $payload['usage_analytics']['events']);
    }



    public function test_account_export_includes_personal_tenant_owner_references_created_by_another_account(): void
    {
        $creator = User::factory()->create();
        $personalOwner = User::factory()->create();

        $tenant = Tenant::query()->create([
            'name' => 'Tenant personally owned by export subject',
            'created_by' => $creator->getKey(),
            'personal_owner_id' => $personalOwner->getKey(),
        ]);

        $response = $this->actingAs($personalOwner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/settings/privacy/export')
            ->assertOk()
            ->assertDownload();

        $encoded = $response->streamedContent();
        $payload = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([], $payload['created_tenants']);
        $this->assertCount(1, $payload['personal_tenant_ownerships']);
        $this->assertSame($tenant->getKey(), $payload['personal_tenant_ownerships'][0]['id']);
        $this->assertSame($personalOwner->getKey(), $payload['personal_tenant_ownerships'][0]['personal_owner_id']);
    }


    public function test_account_export_requires_recent_password_confirmation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/settings/privacy/export')
            ->assertRedirect();
    }

    public function test_disabled_account_cannot_export_account_data(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['disabled_at' => now()])->save();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/settings/privacy/export')
            ->assertRedirect();
    }



    public function test_analytics_consent_update_rechecks_account_disable_after_web_middleware(): void
    {
        $user = User::factory()->create();
        $disabledAt = now();
        $disabledAfterMiddlewareCheck = false;

        DB::listen(function (\Illuminate\Database\Events\QueryExecuted $query) use (
            $user,
            $disabledAt,
            &$disabledAfterMiddlewareCheck,
        ): void {
            $sql = strtolower($query->sql);

            if (
                ! $disabledAfterMiddlewareCheck
                && str_contains($sql, 'users')
                && str_contains($sql, 'disabled_at')
                && str_contains($sql, 'is not null')
            ) {
                $disabledAfterMiddlewareCheck = true;
                DB::table('users')
                    ->where('id', $user->getKey())
                    ->update(['disabled_at' => $disabledAt]);
            }
        });

        $this->actingAs($user)
            ->patch(route('privacy.intelligence-consent.update'), [
                'analytics_consent' => true,
            ])
            ->assertForbidden();

        $this->assertTrue($disabledAfterMiddlewareCheck);
        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'disabled_at' => $disabledAt,
            'intelligence_analytics_consent_at' => null,
        ]);
        $this->assertDatabaseMissing('platform_intelligence_events', [
            'user_id' => $user->getKey(),
        ]);
    }


    public function test_disabled_account_cannot_record_platform_intelligence_even_with_prior_consent(): void
    {
        $user = User::factory()->create([
            'intelligence_analytics_consent_at' => now(),
        ]);

        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['disabled_at' => now()]);

        $recorded = app(\\App\\Services\\PlatformIntelligence\\RecordPlatformIntelligenceEvent::class)->record(
            'module.viewed',
            (int) $user->getKey(),
            null,
            null,
            'dashboard',
        );

        $this->assertFalse($recorded);
        $this->assertDatabaseMissing('platform_intelligence_events', [
            'user_id' => $user->getKey(),
        ]);
    }


}
