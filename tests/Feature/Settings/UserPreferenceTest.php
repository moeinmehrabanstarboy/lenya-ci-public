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

    public function test_dashboard_density_is_persisted_and_scoped_to_the_authenticated_account(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $this->actingAs($firstUser)
            ->patchJson(route('settings.preferences.density.update'), [
                'density' => 'compact',
            ])
            ->assertOk()
            ->assertJsonPath('preferences.density', 'compact');

        $this->actingAs($firstUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('uxPreferences.density', 'compact'));

        $this->actingAs($secondUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('uxPreferences.density', 'comfortable'));

        $this->assertDatabaseHas('user_preferences', [
            'user_id' => $firstUser->getKey(),
            'preference_key' => 'density',
        ]);
        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $secondUser->getKey(),
            'preference_key' => 'density',
        ]);
    }

    public function test_unsupported_dashboard_density_is_rejected_without_writing_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.density.update'), [
                'density' => 'ultra-compact',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('density');

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'density',
        ]);
    }

    public function test_guests_cannot_update_dashboard_density_preferences(): void
    {
        $this->patchJson(route('settings.preferences.density.update'), [
            'density' => 'compact',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('user_preferences', 0);
    }

    public function test_guests_cannot_update_palette_preferences(): void
    {
        $this->patchJson(route('settings.preferences.palette.update'), [
            'palette' => 'blue',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('user_preferences', 0);
    }

    public function test_dashboard_layout_profiles_are_saved_and_scoped_to_their_account(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $defaultOrder = [
            'profile-card',
            'activity-calendar',
            'onboarding-checklist',
            'most-active-workspaces',
            'dashboard-insights',
            'quick-access',
        ];
        $compactOrder = [
            'activity-calendar',
            'profile-card',
            'quick-access',
            'onboarding-checklist',
            'dashboard-insights',
            'most-active-workspaces',
        ];
        $layout = [
            'activeProfileId' => 'profile-compact',
            'profiles' => [
                [
                    'id' => 'default',
                    'name' => 'Default',
                    'order' => $defaultOrder,
                    'hidden' => [],
                    'spans' => ['profile-card' => 'full'],
                ],
                [
                    'id' => 'profile-compact',
                    'name' => 'Compact',
                    'order' => $compactOrder,
                    'hidden' => ['onboarding-checklist'],
                    'spans' => ['activity-calendar' => 'full'],
                ],
            ],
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

        $this->assertEquals(
            $layout,
            json_decode((string) $stored, true, 512, JSON_THROW_ON_ERROR),
        );

        $this->actingAs($firstUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('uxPreferences.dashboardLayout.activeProfileId', 'profile-compact')
                ->has('uxPreferences.dashboardLayout.profiles', 2)
                ->where('uxPreferences.dashboardLayout.profiles.1.order.0', 'activity-calendar')
                ->where('uxPreferences.dashboardLayout.profiles.1.hidden.0', 'onboarding-checklist')
                ->where('uxPreferences.dashboardLayout.profiles.0.spans.profile-card', 'full')
                ->where('uxPreferences.dashboardLayout.profiles.1.spans.activity-calendar', 'full'));

        $this->actingAs($secondUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('uxPreferences.dashboardLayout.activeProfileId', 'default')
                ->has('uxPreferences.dashboardLayout.profiles', 1)
                ->where('uxPreferences.dashboardLayout.profiles.0.id', 'default'));

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $secondUser->getKey(),
            'preference_key' => 'dashboard_layout',
        ]);
    }

    public function test_dashboard_layout_rejects_duplicate_widgets_and_hiding_the_required_profile_card(): void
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
        $defaultProfile = [
            'id' => 'default',
            'name' => 'Default',
            'order' => $defaultOrder,
            'hidden' => [],
        ];

        $duplicateProfile = $defaultProfile;
        $duplicateProfile['order'] = $duplicateOrder;

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.dashboard-layout.update'), [
                'layout' => [
                    'activeProfileId' => 'default',
                    'profiles' => [$duplicateProfile],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('layout.profiles.0.order');

        $hiddenProfile = $defaultProfile;
        $hiddenProfile['hidden'] = ['profile-card'];

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.dashboard-layout.update'), [
                'layout' => [
                    'activeProfileId' => 'default',
                    'profiles' => [$hiddenProfile],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('layout.profiles.0.hidden.0');

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.dashboard-layout.update'), [
                'layout' => [
                    'activeProfileId' => 'profile-missing',
                    'profiles' => [$defaultProfile],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('layout');

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'dashboard_layout',
        ]);
    }

    public function test_dashboard_layout_rejects_invalid_widget_widths_and_unknown_widget_ids(): void
    {
        $user = User::factory()->create();
        $order = [
            'profile-card',
            'activity-calendar',
            'onboarding-checklist',
            'most-active-workspaces',
            'dashboard-insights',
            'quick-access',
        ];
        $profile = [
            'id' => 'default',
            'name' => 'Default',
            'order' => $order,
            'hidden' => [],
            'spans' => ['profile-card' => 'wide'],
        ];

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.dashboard-layout.update'), [
                'layout' => [
                    'activeProfileId' => 'default',
                    'profiles' => [$profile],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('layout.profiles.0.spans.profile-card');

        $profile['spans'] = ['unknown-card' => 'full'];

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.dashboard-layout.update'), [
                'layout' => [
                    'activeProfileId' => 'default',
                    'profiles' => [$profile],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('layout.profiles.0.spans.unknown-card');

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'dashboard_layout',
        ]);
    }

    public function test_legacy_dashboard_layout_profiles_without_width_overrides_remain_valid(): void
    {
        $user = User::factory()->create();
        $layout = [
            'activeProfileId' => 'default',
            'profiles' => [[
                'id' => 'default',
                'name' => 'Default',
                'order' => [
                    'profile-card',
                    'activity-calendar',
                    'onboarding-checklist',
                    'most-active-workspaces',
                    'dashboard-insights',
                    'quick-access',
                ],
                'hidden' => [],
            ]],
        ];

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('settings.preferences.dashboard-layout.update'), [
                'layout' => $layout,
            ])
            ->assertRedirect(route('profile.edit'));

        $stored = DB::table('user_preferences')
            ->where('user_id', $user->getKey())
            ->where('preference_key', 'dashboard_layout')
            ->value('value');

        $this->assertEquals(
            $layout,
            json_decode((string) $stored, true, 512, JSON_THROW_ON_ERROR),
        );
    }

    public function test_guests_cannot_update_dashboard_layout_preferences(): void
    {
        $this->patchJson(route('settings.preferences.dashboard-layout.update'), [
            'layout' => [
                'activeProfileId' => 'default',
                'profiles' => [
                    [
                        'id' => 'default',
                        'name' => 'Default',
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
                ],
            ],
        ])->assertUnauthorized();

        $this->assertDatabaseCount('user_preferences', 0);
    }
}
