<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class UserPreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_persist_their_palette_preference(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.palette.update'), [
                'palette' => 'orange',
            ])
            ->assertOk()
            ->assertJsonPath('preferences.palette', 'orange');

        $stored = DB::table('user_preferences')
            ->where('user_id', $user->getKey())
            ->where('preference_key', 'palette')
            ->value('value');

        $this->assertSame(
            'orange',
            json_decode((string) $stored, true, 512, JSON_THROW_ON_ERROR),
        );
    }

    public function test_unsupported_palette_values_are_rejected_without_writing_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.palette.update'), [
                'palette' => 'ultraviolet',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('palette');

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'palette',
        ]);
    }

    public function test_preferences_are_scoped_to_the_authenticated_account(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $this->actingAs($firstUser)
            ->patchJson(route('settings.preferences.palette.update'), [
                'palette' => 'green',
            ])
            ->assertOk();

        $this->actingAs($firstUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('uxPreferences.palette', 'green'),
            );

        $this->actingAs($secondUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('uxPreferences.palette', 'default'),
            );

        $this->assertDatabaseHas('user_preferences', [
            'user_id' => $firstUser->getKey(),
            'preference_key' => 'palette',
        ]);
        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $secondUser->getKey(),
            'preference_key' => 'palette',
        ]);
    }

    public function test_guests_cannot_update_palette_preferences(): void
    {
        $this->patchJson(route('settings.preferences.palette.update'), [
            'palette' => 'blue',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('user_preferences', 0);
    }


    public function test_dashboard_layout_is_saved_and_shared_only_with_its_own_account(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $layout = [
            'order' => [
                'activity-calendar',
                'profile-card',
                'quick-access',
                'onboarding-checklist',
                'dashboard-insights',
                'most-active-workspaces',
            ],
            'hidden' => ['onboarding-checklist'],
        ];

        $this->actingAs($firstUser)
            ->from(route('profile.edit'))
            ->patch(route('settings.preferences.dashboard-layout.update'), [
                'layout' => $layout,
            ])
            ->assertRedirect(route('profile.edit'));

        $stored = DB::table('user_preferences')
            ->where('user_id', $firstUser->getKey())
            ->where('preference_key', 'dashboard_layout')
            ->value('value');

        $this->assertSame(
            $layout,
            json_decode((string) $stored, true, 512, JSON_THROW_ON_ERROR),
        );

        $this->actingAs($firstUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('uxPreferences.dashboardLayout.order.0', 'activity-calendar')
                ->where('uxPreferences.dashboardLayout.hidden.0', 'onboarding-checklist'));

        $this->actingAs($secondUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('uxPreferences.dashboardLayout.order.0', 'profile-card')
                ->has('uxPreferences.dashboardLayout.hidden', 0));

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $secondUser->getKey(),
            'preference_key' => 'dashboard_layout',
        ]);
    }

    public function test_dashboard_layout_rejects_duplicate_unknown_and_non_hideable_widgets(): void
    {
        $user = User::factory()->create();
        $defaultOrder = [
            'profile-card',
            'activity-calendar',
            'onboarding-checklist',
            'most-active-workspaces',
            'dashboard-insights',
            'quick-access',
        ];

        $duplicateOrder = $defaultOrder;
        $duplicateOrder[1] = 'profile-card';

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.dashboard-layout.update'), [
                'layout' => [
                    'order' => $duplicateOrder,
                    'hidden' => [],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('layout.order.1');

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.dashboard-layout.update'), [
                'layout' => [
                    'order' => $defaultOrder,
                    'hidden' => ['profile-card'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('layout.hidden.0');

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'dashboard_layout',
        ]);
    }

    public function test_guests_cannot_update_dashboard_layout_preferences(): void
    {
        $this->patchJson(route('settings.preferences.dashboard-layout.update'), [
            'layout' => [
                'order' => [
                    'profile-card',
                    'activity-calendar',
                    'onboarding-checklist',
                    'most-active-workspaces',
                    'dashboard-insights',
                    'quick-access',
                ],
                'hidden' => [],
            ],
        ])->assertUnauthorized();

        $this->assertDatabaseCount('user_preferences', 0);
    }
}
