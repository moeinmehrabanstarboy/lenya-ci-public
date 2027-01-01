<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Ai\Flame\FlameAvatarCatalog;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\LenyaClub\PersonalizationUnlockRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FlameAvatarPreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_cumulative_xp_balance_unlocks_both_flame_figures_and_dashboard_themes(): void
    {
        $user = User::factory()->create();
        $experience = app(LenyaClubExperienceService::class);

        $experience->award(
            $user,
            100,
            'test:shared-personalization:one-hundred-xp',
            'test',
            null,
            'پیشرفت مشترک شخصی‌سازی',
        );

        $profile = $experience->profile($user);
        $themeRequirements = PersonalizationUnlockRules::dashboardThemeRequirements();
        $sproutRequirement = FlameAvatarCatalog::requiredXp('sprout', $profile['levels']);

        $this->assertSame(100, $profile['totalXp']);
        $this->assertSame(100, $sproutRequirement);
        $this->assertSame(100, $themeRequirements['ink']);
        $this->assertTrue(PersonalizationUnlockRules::hasRequiredXp($profile['totalXp'], $sproutRequirement));
        $this->assertTrue(PersonalizationUnlockRules::hasRequiredXp($profile['totalXp'], $themeRequirements['ink']));
        $this->assertFalse(PersonalizationUnlockRules::hasRequiredXp(99, $themeRequirements['ink']));
        $this->assertSame(100, $experience->profile($user)['totalXp'], 'Unlock checks must not consume earned XP.');
    }

    public function test_avatar_settings_page_lists_supported_figures_and_current_choice(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('profile.avatar.edit'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selectedAvatar', 'flame')
                ->where('currentXp', 0)
                ->has('avatarOptions', 7)
                ->where('avatarOptions.0.key', 'keeper')
                ->where('avatarOptions.0.requiredXp', 300)
                ->where('avatarOptions.0.unlocked', false)
                ->where('avatarOptions.5.key', 'flame')
                ->where('avatarOptions.5.unlocked', true)
                ->where('avatarOptions.6.key', 'warden'),
            );
    }

    public function test_avatar_options_unlock_from_server_verified_xp(): void
    {
        $user = User::factory()->create();
        app(LenyaClubExperienceService::class)->award(
            $user,
            100,
            'test:avatar:unlock:sprout',
            'test',
            null,
            'آزادسازی شخصیت جوانه',
        );

        $this->actingAs($user)
            ->get(route('profile.avatar.edit'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('currentXp', 100)
                ->where('avatarOptions.2.key', 'sprout')
                ->where('avatarOptions.2.unlocked', true)
                ->where('avatarOptions.0.unlocked', false),
            );
    }


    public function test_avatar_unlocks_follow_admin_configured_level_thresholds(): void
    {
        $user = User::factory()->create();
        app(LenyaClubExperienceService::class)->award(
            $user,
            100,
            'test:avatar:dynamic-level',
            'test',
            null,
            'پیشرفت تا سطح کاوشگر',
        );
        \Illuminate\Support\Facades\DB::table('lenya_club_levels')
            ->where('level_key', 'explorer')
            ->update(['min_xp' => 150]);

        $this->actingAs($user)
            ->get(route('profile.avatar.edit'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('currentXp', 100)
                ->where('avatarOptions.2.requiredXp', 150)
                ->where('avatarOptions.2.unlocked', false));

        $this->actingAs($user)
            ->from(route('profile.avatar.edit'))
            ->patch(route('profile.avatar.update'), ['flame_avatar_figure' => 'sprout'])
            ->assertRedirect(route('profile.avatar.edit'))
            ->assertSessionHasErrors('flame_avatar_figure');
    }

    public function test_user_can_update_their_own_avatar_preference_after_unlocking_it(): void
    {
        $user = User::factory()->create();
        DB::table('lenya_club_settings')
            ->where('setting_key', 'daily_xp_cap')
            ->update(['setting_value' => '1000']);
        app(LenyaClubExperienceService::class)->award(
            $user,
            700,
            'test:avatar:unlock:sentinel',
            'test',
            null,
            'آزادسازی شخصیت دیده‌بان',
        );

        $this->actingAs($user)
            ->patch(route('profile.avatar.update'), [
                'flame_avatar_figure' => 'sentinel',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.avatar.edit'));

        $this->assertSame('sentinel', $user->fresh()->flame_avatar_figure);
    }

    public function test_locked_avatar_cannot_be_selected_by_direct_request(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile.avatar.edit'))
            ->patch(route('profile.avatar.update'), [
                'flame_avatar_figure' => 'sentinel',
            ])
            ->assertRedirect(route('profile.avatar.edit'))
            ->assertSessionHasErrors('flame_avatar_figure');

        $this->assertSame('flame', $user->fresh()->flame_avatar_figure);
    }

    public function test_unsupported_avatar_figures_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile.avatar.edit'))
            ->patch(route('profile.avatar.update'), [
                'flame_avatar_figure' => 'unknown-character',
            ])
            ->assertRedirect(route('profile.avatar.edit'))
            ->assertSessionHasErrors('flame_avatar_figure');

        $this->assertSame('flame', $user->fresh()->flame_avatar_figure);
    }

    public function test_avatar_preferences_are_only_available_to_authenticated_users(): void
    {
        $this->get(route('profile.avatar.edit'))
            ->assertRedirect(route('login'));

        $this->patch(route('profile.avatar.update'), [
            'flame_avatar_figure' => 'visitor',
        ])->assertRedirect(route('login'));
    }
}
