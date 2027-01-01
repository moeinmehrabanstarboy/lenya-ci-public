<?php

namespace Tests\Feature\PlatformThemes;

use App\Ai\Flame\FlameAvatarCatalog;
use App\Models\PlatformBackgroundSetting;
use App\Models\PlatformMission;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserPointsLedger;
use App\Services\Backgrounds\DashboardThemeService;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\LenyaClub\PersonalizationUnlockRules;
use App\Services\PlatformMissions\MissionEvaluator;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DashboardThemeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_account_starts_with_a_free_theme_without_a_subscription_or_workspace(): void
    {
        $user = User::factory()->create();
        $store = app(DashboardThemeService::class)->storeFor($user);

        $this->assertSame('default', $store['selected']);
        $this->assertSame(['default'], $store['unlocked']);
        $this->assertSame(0, $store['balance']);
        $this->assertFalse($user->personalTenant()->exists());
        $this->assertFalse($user->tenants()->exists());
        $this->assertFalse($user->workspaces()->exists());
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(
            ['default'],
            collect($store['themes'])->where('unlocked', true)->pluck('id')->all(),
        );
    }

    public function test_points_missions_fund_the_theme_wallet_without_granting_xp_and_xp_missions_stay_separate(): void
    {
        $user = User::factory()->create();

        PlatformMission::query()->create([
            'code' => 'theme-points-'.str()->random(10),
            'title' => 'مأموریت امتیاز پوسته',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'auth.user_registered',
            'points_reward' => 100,
            'xp_reward' => 0,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        PlatformMission::query()->create([
            'code' => 'assistant-xp-'.str()->random(10),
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

        $evaluator = app(MissionEvaluator::class);
        $this->assertSame(2, $evaluator->evaluate($user, 'auth.user_registered'));
        $this->assertSame(0, $evaluator->evaluate($user, 'auth.user_registered'));

        $points = app(PointsLedgerService::class);
        $experience = app(LenyaClubExperienceService::class);
        $themes = app(DashboardThemeService::class);

        $this->assertSame(100, $points->balance($user));
        $profile = $experience->profile($user);
        $this->assertSame(100, $profile['totalXp']);

        $sproutRequirement = FlameAvatarCatalog::requiredXp('sprout', $profile['levels']);
        $this->assertTrue(PersonalizationUnlockRules::hasRequiredXp($profile['totalXp'], $sproutRequirement));

        $this->assertContains('default', $themes->storeFor($user)['unlocked']);
        $themes->unlock($user, 'ink');
        $this->assertSame(0, $points->balance($user));
        $this->assertContains('ink', $themes->storeFor($user)['unlocked']);

        // Theme purchases consume Points only; assistant progression XP is untouched.
        $this->assertSame(100, $experience->profile($user)['totalXp']);
        $this->assertSame(
            1,
            UserPointsLedger::query()
                ->where('user_id', $user->getKey())
                ->where('entry_type', 'dashboard_theme_unlock')
                ->count(),
        );
    }

    public function test_unlocking_a_theme_debits_points_once_and_persists_the_unlock(): void
    {
        $user = User::factory()->create();
        $points = app(PointsLedgerService::class);
        $themes = app(DashboardThemeService::class);
        $points->credit($user, 250, 'اعتبار آزمایشی', 'theme-test:credit:purple', 'test');

        $first = $themes->unlock($user, 'purple');
        $second = $themes->unlock($user, 'purple');

        $this->assertSame(0, $points->balance($user));
        $this->assertContains('purple', $first['unlocked']);
        $this->assertContains('purple', $second['unlocked']);
        $this->assertSame(
            1,
            UserPointsLedger::query()
                ->where('user_id', $user->getKey())
                ->where('entry_type', 'dashboard_theme_unlock')
                ->count(),
        );
        $this->assertFalse($user->fresh()->personalTenant()->exists());
    }

    public function test_an_account_cannot_unlock_a_theme_without_enough_points(): void
    {
        $user = User::factory()->create();
        $points = app(PointsLedgerService::class);
        $points->credit($user, 100, 'اعتبار آزمایشی', 'theme-test:credit:short', 'test');

        try {
            app(DashboardThemeService::class)->unlock($user, 'purple');
            $this->fail('Unlocking a 250-point theme must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(100, $points->balance($user));
            $this->assertDatabaseMissing('user_points_ledger', [
                'user_id' => $user->getKey(),
                'entry_type' => 'dashboard_theme_unlock',
            ]);
        }
    }

    public function test_unlocked_themes_are_private_to_each_user_and_selection_is_free(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $points = app(PointsLedgerService::class);
        $themes = app(DashboardThemeService::class);
        $points->credit($owner, 100, 'اعتبار آزمایشی', 'theme-test:credit:ink', 'test');

        $themes->unlock($owner, 'ink');
        $themes->select($owner, 'ink');

        $ownerStore = $themes->storeFor($owner->fresh());
        $otherStore = $themes->storeFor($otherUser);

        $this->assertSame('ink', $ownerStore['selected']);
        $this->assertSame('default', $otherStore['selected']);
        $this->assertContains('ink', $ownerStore['unlocked']);
        $this->assertNotContains('ink', $otherStore['unlocked']);
        $this->assertSame(0, $points->balance($owner));
        $this->assertSame(0, $points->balance($otherUser));
        $this->assertSame(
            ['#0f172a', '#1e293b', '#334155', '#64748b'],
            $themes->configurationFor($owner)['colors'],
        );
    }

    public function test_personal_palette_overrides_keep_platform_shader_defaults_and_safety_controls(): void
    {
        $user = User::factory()->create();
        PlatformBackgroundSetting::query()->updateOrCreate(
            ['id' => 1],
            ['configuration' => [
                'enabled' => true,
                'preset' => 'custom',
                'colors' => ['#102030', '#405060', '#708090'],
                'speed' => 0.73,
                'scale' => 1.25,
                'distortion' => 0.41,
            ]],
        );

        $themes = app(DashboardThemeService::class);
        $globalConfiguration = $themes->configurationFor($user);
        $this->assertSame(['#102030', '#405060', '#708090'], $globalConfiguration['colors']);
        $this->assertSame(0.73, $globalConfiguration['speed']);

        app(PointsLedgerService::class)->credit(
            $user,
            100,
            'اعتبار آزمایشی',
            'theme-test:credit:preserve-admin-defaults',
            'test',
        );
        $themes->unlock($user, 'ink');
        $themes->select($user, 'ink');

        $personalConfiguration = $themes->configurationFor($user);
        $this->assertSame(['#0f172a', '#1e293b', '#334155', '#64748b'], $personalConfiguration['colors']);
        $this->assertSame(0.73, $personalConfiguration['speed']);
        $this->assertSame(1.25, $personalConfiguration['scale']);
        $this->assertSame(0.41, $personalConfiguration['distortion']);
        $this->assertTrue($personalConfiguration['enabled']);
    }

    public function test_selecting_a_locked_theme_is_rejected_without_changing_the_current_theme(): void
    {
        $user = User::factory()->create();
        $themes = app(DashboardThemeService::class);

        try {
            $themes->select($user, 'ember');
            $this->fail('A locked theme must not be selectable.');
        } catch (ValidationException) {
            $this->assertSame('default', $themes->storeFor($user)['selected']);
            $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
        }
    }
}
