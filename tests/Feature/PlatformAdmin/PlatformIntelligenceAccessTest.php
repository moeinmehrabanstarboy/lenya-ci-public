<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformIntelligenceEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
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
                'event_name' => 'module.viewed',
                'module' => 'dashboard',
                'properties' => ['message' => 'private text'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('properties');

        $this->assertDatabaseCount('platform_intelligence_events', 0);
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
}
