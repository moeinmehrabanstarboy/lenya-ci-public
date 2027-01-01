<?php

namespace Tests\Feature\PlatformThemes;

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
