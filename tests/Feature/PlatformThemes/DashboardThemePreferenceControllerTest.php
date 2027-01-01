<?php

namespace Tests\Feature\PlatformThemes;

use App\Models\PlatformMission;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Backgrounds\DashboardThemeService;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DashboardThemePreferenceControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_authenticated_account_receives_personal_theme_catalog_in_appearance_settings(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->get(route('appearance.edit'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('dashboardThemeStore')
                ->where('dashboardThemeStore.balance', 0)
                ->where('dashboardThemeStore.selected', 'default')
                ->has('dashboardThemeStore.themes', 6),
            );

        $this->assertFalse($user->personalTenant()->exists());
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_regular_user_can_spend_mission_points_to_unlock_and_select_a_personal_theme(): void
    {
        $user = User::factory()->create();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 100, 'پاداش مأموریت آزمایشی', 'theme-controller:credit:ink', 'platform_mission');

        $this->actingAs($user)
            ->from(route('appearance.edit'))
            ->post(route('settings.preferences.dashboard-background.unlock'), ['theme' => 'ink'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('appearance.edit'));

        $this->assertSame(0, $points->balance($user));
        $this->assertContains('ink', app(DashboardThemeService::class)->storeFor($user)['unlocked']);

        $this->actingAs($user)
            ->from(route('appearance.edit'))
            ->patch(route('settings.preferences.dashboard-background.update'), ['theme' => 'ink'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('appearance.edit'));

        $this->assertSame('ink', app(DashboardThemeService::class)->storeFor($user)['selected']);
        $this->assertSame(0, $points->balance($user));
    }

    public function test_theme_purchase_is_counted_as_spent_points_in_the_missions_wallet(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $points = app(PointsLedgerService::class);
        $points->credit($user, 100, 'پاداش مأموریت آزمایشی', 'theme-wallet:credit:ink', 'platform_mission');
        app(DashboardThemeService::class)->unlock($user, 'ink');

        $this->actingAs($user)
            ->get(route('missions.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('wallet.balance', 0)
                ->where('wallet.spent', 100),
            );
    }

    public function test_points_center_and_assistant_club_list_only_their_own_mission_reward_track(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $pointsMission = PlatformMission::query()->create([
            'code' => 'points-center-'.str()->random(10),
            'title' => 'مأموریت امتیازی',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'auth.user_registered',
            'points_reward' => 100,
            'xp_reward' => 0,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $xpMission = PlatformMission::query()->create([
            'code' => 'assistant-club-'.str()->random(10),
            'title' => 'مأموریت XP دستیار',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'auth.user_registered',
            'points_reward' => 0,
            'xp_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $this->actingAs($user)
            ->get(route('missions.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('missions', fn (array $missions): bool => collect($missions)->contains(
                    fn (array $mission): bool => (int) $mission['id'] === (int) $pointsMission->getKey(),
                ) && ! collect($missions)->contains(
                    fn (array $mission): bool => (int) $mission['id'] === (int) $xpMission->getKey(),
                )),
            );

        $this->actingAs($user)
            ->get(route('club.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('missions', fn (array $missions): bool => collect($missions)->contains(
                    fn (array $mission): bool => (int) $mission['id'] === (int) $xpMission->getKey(),
                ) && ! collect($missions)->contains(
                    fn (array $mission): bool => (int) $mission['id'] === (int) $pointsMission->getKey(),
                )),
            );
    }

    public function test_direct_selection_of_a_locked_theme_is_rejected_for_regular_accounts(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('appearance.edit'))
            ->patch(route('settings.preferences.dashboard-background.update'), ['theme' => 'ember'])
            ->assertRedirect(route('appearance.edit'))
            ->assertSessionHasErrors('theme');

        $this->assertSame('default', app(DashboardThemeService::class)->storeFor($user)['selected']);
    }

    public function test_theme_preference_mutations_require_authentication(): void
    {
        $this->post(route('settings.preferences.dashboard-background.unlock'), ['theme' => 'ink'])
            ->assertRedirect(route('login'));

        $this->patch(route('settings.preferences.dashboard-background.update'), ['theme' => 'ink'])
            ->assertRedirect(route('login'));
    }
}
