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

    public function test_user_can_enable_two_factor_after_password_confirmation_and_recovery_codes_are_encrypted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('security.edit'))
            ->post(route('two-factor.enable'))
            ->assertRedirect(route('security.edit'));

        $user->refresh();

        $this->assertNotNull($user->two_factor_secret);
        $this->assertNotNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertCount(8, $user->recoveryCodes());
        $this->assertNotSame(decrypt($user->two_factor_secret), $user->two_factor_secret);
        $this->assertNotSame(json_encode($user->recoveryCodes()), $user->two_factor_recovery_codes);
        $this->assertSame(
            $user->recoveryCodes(),
            json_decode(decrypt($user->two_factor_recovery_codes), true),
        );
    }

    public function test_user_can_disable_two_factor_after_password_confirmation(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('security.edit'))
            ->delete(route('two-factor.disable'))
            ->assertRedirect(route('security.edit'));

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertNull($user->fresh()->two_factor_recovery_codes);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_recovery_code_can_be_used_once_during_two_factor_login(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.login'));

        $this->post(route('two-factor.login'), [
            'recovery_code' => 'recovery-code-1',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertNotContains('recovery-code-1', $user->fresh()->recoveryCodes());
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
