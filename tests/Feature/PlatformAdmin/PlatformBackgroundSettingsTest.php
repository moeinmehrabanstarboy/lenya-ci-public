<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformBackgroundSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class PlatformBackgroundSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_background_manager_is_restricted_to_explicit_platform_admins(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->get('/admin/growth/backgrounds')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/growth/backgrounds/index')
                ->where('settings.enabled', true)
                ->where('settings.preset', 'default')
                ->has('presets.default', 4)
                ->where('setupRequired', false));

        $this->actingAs($member)->get('/admin/growth/backgrounds')->assertForbidden();
        $this->actingAs($member)->patch('/admin/growth/backgrounds', [])->assertForbidden();
    }

    public function test_platform_admin_can_save_global_mesh_gradient_configuration(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        $settings = [
            'enabled' => true, 'preset' => 'custom',
            'colors' => ['#112233', '#445566', '#778899'],
            'speed' => 0.42, 'scale' => 1.35, 'distortion' => 0.67, 'swirl' => 0.21,
            'grainMixer' => 0.11, 'grainOverlay' => 0.14,
            'offsetX' => 0.3, 'offsetY' => -0.2, 'rotation' => 32,
        ];

        $this->actingAs($admin)
            ->patch('/admin/growth/backgrounds', $settings)
            ->assertRedirect();

        $stored = PlatformBackgroundSetting::query()->findOrFail(1);
        $this->assertSame($settings['colors'], $stored->configuration['colors']);
        $this->assertSame(0.42, $stored->configuration['speed']);
        $this->assertSame(1.35, $stored->configuration['scale']);
        $this->assertSame((int) $admin->getKey(), (int) $stored->updated_by);
    }

    public function test_invalid_color_values_are_rejected_without_changing_saved_settings(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)->patch('/admin/growth/backgrounds', [
            'enabled' => true, 'preset' => 'custom',
            'colors' => ['url(javascript:alert(1))', '#445566'],
            'speed' => 0.16, 'scale' => 1.12, 'distortion' => 0.38, 'swirl' => 0.12,
            'grainMixer' => 0.02, 'grainOverlay' => 0.025,
            'offsetX' => 0, 'offsetY' => 0, 'rotation' => 0,
        ])->assertSessionHasErrors('colors.0');

        $this->assertDatabaseCount('platform_background_settings', 0);
    }

    public function test_dashboard_receives_saved_global_background_configuration(): void
    {
        $user = User::factory()->create();
        PlatformBackgroundSetting::query()->create([
            'configuration' => [
                'enabled' => true, 'preset' => 'custom',
                'colors' => ['#112233', '#445566'],
                'speed' => 0.73, 'scale' => 1.4, 'distortion' => 0.5, 'swirl' => 0.2,
                'grainMixer' => 0.1, 'grainOverlay' => 0.2,
                'offsetX' => 0.1, 'offsetY' => -0.1, 'rotation' => 45,
            ],
        ]);

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('dashboardBackground.speed', 0.73)
                ->where('dashboardBackground.colors.0', '#112233'));
    }
}
