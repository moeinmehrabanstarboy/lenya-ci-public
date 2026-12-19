<?php

namespace Tests\Feature\Settings;

use App\Models\User;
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
}
