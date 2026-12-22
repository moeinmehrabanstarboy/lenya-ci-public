<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProductFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_submit_structured_feedback_without_behavioral_analytics_consent(): void
    {
        $user = User::factory()->create([
            'name' => 'Feedback participant',
        ]);
        $admin = User::factory()->create();

        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($user)
            ->get('/settings/feedback')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/feedback')
                ->has('categories')
                ->has('modules')
                ->has('featureKeys'));

        $this->assertNull($user->fresh()->intelligence_analytics_consent_at);

        $this->actingAs($user)
            ->post('/settings/feedback', [
                'rating' => 4,
                'category' => 'missing_feature',
                'module' => 'store',
                'feature_key' => 'workspace.branch.create',
            ])
            ->assertRedirect(route('feedback.edit', absolute: false));

        $this->assertDatabaseHas('platform_product_feedback', [
            'user_id' => $user->getKey(),
            'rating' => 4,
            'category' => 'missing_feature',
            'module' => 'store',
            'feature_key' => 'workspace.branch.create',
            'status' => 'new',
        ]);

        $this->actingAs($admin)
            ->get('/admin/intelligence/feedback')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('data.summary.total_feedback', 1)
                ->where('data.summary.unique_users', 1)
                ->where('data.summary.average_rating', 4)
                ->where('data.categories.0.category', 'missing_feature')
                ->where('data.recent_feedback.0.rating', 4)
                ->missing('data.recent_feedback.0.user_id')
                ->missing('data.recent_feedback.0.user_name'));

        $this->actingAs($admin)
            ->get('/admin/intelligence/needs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/intelligence/index')
                ->where('data.reported_needs.0.module', 'store')
                ->where('data.reported_needs.0.feature_key', 'workspace.branch.create')
                ->where('data.reported_needs.0.reports', 1));

        $this->actingAs($user)
            ->get('/admin/intelligence/feedback')
            ->assertForbidden();
    }

    public function test_feedback_rejects_free_text_sensitive_fields_and_unknown_taxonomy(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/settings/feedback', [
                'rating' => 5,
                'category' => 'other',
                'message' => 'This free-form content must not be stored.',
            ])
            ->assertSessionHasErrors('message');

        $this->actingAs($user)
            ->post('/settings/feedback', [
                'rating' => 5,
                'category' => 'other',
                'phone' => '+100000000',
            ])
            ->assertSessionHasErrors('phone');

        $this->actingAs($user)
            ->post('/settings/feedback', [
                'rating' => 5,
                'category' => 'not-a-category',
            ])
            ->assertSessionHasErrors('category');

        $this->actingAs($user)
            ->post('/settings/feedback', [
                'rating' => 5,
                'category' => 'other',
                'user_id' => 999,
                'tenant_id' => 999,
                'workspace_id' => 999,
                'status' => 'reviewed',
            ])
            ->assertSessionHasErrors(['user_id', 'tenant_id', 'workspace_id', 'status']);

        $this->assertDatabaseCount('platform_product_feedback', 0);
    }

    public function test_disabled_account_cannot_submit_product_feedback(): void
    {
        $user = User::factory()->create([
            'disabled_at' => now(),
        ]);

        $this->actingAs($user)
            ->post('/settings/feedback', [
                'rating' => 5,
                'category' => 'reliability',
                'module' => 'settings',
            ]);

        $this->assertDatabaseCount('platform_product_feedback', 0);
    }

}
