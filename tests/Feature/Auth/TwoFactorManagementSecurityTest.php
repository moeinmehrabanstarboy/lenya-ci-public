<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use Tests\TestCase;

class TwoFactorManagementSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    }

    public function test_all_two_factor_management_routes_require_password_confirmation(): void
    {
        $this->assertTrue(
            Features::optionEnabled(
                Features::twoFactorAuthentication(),
                'confirmPassword',
            ),
        );

        $routeNames = [
            'two-factor.enable',
            'two-factor.confirm',
            'two-factor.disable',
            'two-factor.qr-code',
            'two-factor.secret-key',
            'two-factor.recovery-codes',
            'two-factor.regenerate-recovery-codes',
        ];

        foreach ($routeNames as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Expected route [{$routeName}] to exist.");
            $this->assertContains(
                'password.confirm',
                $route->gatherMiddleware(),
                "Route [{$routeName}] must require recent password confirmation.",
            );
        }
    }

    public function test_passkey_management_routes_require_password_confirmation(): void
    {
        $this->assertTrue(
            Features::optionEnabled(Features::passkeys(), 'confirmPassword'),
        );

        foreach ([
            'passkey.registration-options',
            'passkey.store',
            'passkey.destroy',
        ] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Expected route [{$routeName}] to exist.");
            $this->assertContains(
                'password.confirm',
                $route->gatherMiddleware(),
                "Route [{$routeName}] must require recent password confirmation.",
            );
        }
    }

    public function test_user_cannot_enable_two_factor_without_password_confirmation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('security.edit'))
            ->post(route('two-factor.enable'))
            ->assertRedirect(route('password.confirm'));

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_user_cannot_disable_two_factor_without_password_confirmation(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $secret = $user->two_factor_secret;

        $this->actingAs($user)
            ->from(route('security.edit'))
            ->delete(route('two-factor.disable'))
            ->assertRedirect(route('password.confirm'));

        $this->assertSame($secret, $user->fresh()->two_factor_secret);
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
    }
}
