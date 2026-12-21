<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class NavigationPreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_pinned_shortcuts_are_saved_per_account_and_can_be_removed(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $href = '/workspaces/41/financial-analytics';

        $this->actingAs($firstUser)
            ->patchJson(route('settings.preferences.navigation-pin.update'), [
                'href' => $href,
                'pinned' => true,
            ])
            ->assertOk()
            ->assertJsonPath('navigation.pinned.0', $href);

        $this->actingAs($secondUser)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('uxPreferences.navigation.pinned', [])
                ->where('uxPreferences.navigation.recent', []));

        $this->actingAs($firstUser)
            ->patchJson(route('settings.preferences.navigation-pin.update'), [
                'href' => $href,
                'pinned' => false,
            ])
            ->assertOk()
            ->assertJsonPath('navigation.pinned', []);

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $secondUser->getKey(),
            'preference_key' => 'navigation',
        ]);
    }

    public function test_shortcut_usage_updates_recent_order_and_per_account_counts(): void
    {
        $user = User::factory()->create();
        $first = '/workspaces/41/financial-analytics';
        $second = '/workspaces/41/operations';

        $this->actingAs($user)
            ->postJson(route('settings.preferences.navigation-use.store'), [
                'href' => $first,
            ])
            ->assertAccepted()
            ->assertJson(['accepted' => true]);

        $this->actingAs($user)
            ->postJson(route('settings.preferences.navigation-use.store'), [
                'href' => $second,
            ])
            ->assertAccepted()
            ->assertJson(['accepted' => true]);

        $this->actingAs($user)
            ->postJson(route('settings.preferences.navigation-use.store'), [
                'href' => $first,
            ])
            ->assertAccepted();

        $preferences = app(\App\Services\UserPreferences\UserPreferenceService::class)
            ->forUser($user);

        $this->assertSame([$first, $second], $preferences['navigation']['recent']);
        $this->assertSame(2, $preferences['navigation']['usage'][$first]);
        $this->assertSame(1, $preferences['navigation']['usage'][$second]);
    }

    public function test_shortcut_preferences_reject_external_query_and_traversal_paths(): void
    {
        $user = User::factory()->create();

        foreach ([
            'https://example.com/admin',
            '//example.com/admin',
            '/workspaces/41/../admin',
            '/workspaces/41/reports?private=1',
            '/workspaces/41/reports#private',
        ] as $href) {
            $this->actingAs($user)
                ->patchJson(route('settings.preferences.navigation-pin.update'), [
                    'href' => $href,
                    'pinned' => true,
                ])
                ->assertUnprocessable();
        }

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'navigation',
        ]);
    }

    public function test_pinned_shortcut_limit_is_enforced_by_the_server(): void
    {
        $user = User::factory()->create();

        for ($index = 1; $index <= 12; $index++) {
            $this->actingAs($user)
                ->patchJson(route('settings.preferences.navigation-pin.update'), [
                    'href' => '/workspaces/41/shortcut-'.$index,
                    'pinned' => true,
                ])
                ->assertOk();
        }

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.navigation-pin.update'), [
                'href' => '/workspaces/41/shortcut-13',
                'pinned' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pinned');

        $this->assertCount(
            12,
            app(\App\Services\UserPreferences\UserPreferenceService::class)
                ->forUser($user)['navigation']['pinned'],
        );
    }

    public function test_guests_cannot_pin_or_record_navigation_shortcuts(): void
    {
        $payload = ['href' => '/dashboard'];

        $this->patchJson(route('settings.preferences.navigation-pin.update'), [
            ...$payload,
            'pinned' => true,
        ])->assertUnauthorized();

        $this->postJson(route('settings.preferences.navigation-use.store'), $payload)
            ->assertUnauthorized();

        $this->assertDatabaseCount('user_preferences', 0);
    }
}
