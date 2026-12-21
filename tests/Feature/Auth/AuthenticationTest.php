<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get(route('login'));

        $response->assertOk();
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_platform_admins_land_on_the_global_admin_dashboard_after_login(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $response = $this->post(route('login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($admin);
        $response->assertRedirect(route('admin.dashboard'));
    }

    public function test_platform_admin_login_ignores_a_stale_non_admin_intended_destination(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $response = $this->withSession([
            'url.intended' => 'http://127.0.0.1:8000/dashbord',
        ])->post(route('login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($admin);
        $response->assertRedirect(route('admin.dashboard'));
        $response->assertSessionMissing('url.intended');
    }

    public function test_platform_admin_login_lands_on_the_main_dashboard_even_when_an_admin_subpage_was_requested(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->get('/admin/growth/announcements')
            ->assertRedirect(route('login'));

        $response = $this->post(route('login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($admin);
        $response->assertRedirect(route('admin.dashboard', absolute: false));
    }

    /* @chisel-2fa */
    public function test_users_with_two_factor_enabled_are_redirected_to_two_factor_challenge()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }
    /* @end-chisel-2fa */

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_login_throttle_uses_the_resolved_user_for_database_equivalent_username_variants(): void
    {
        Auth::provider('zero-width-normalizing', fn ($app, $config) => new class($app['hash'], $config['model']) extends EloquentUserProvider
        {
            public function retrieveByCredentials(array $credentials)
            {
                $credentials = array_map(
                    fn ($value) => is_string($value) ? str_replace("\u{200B}", '', $value) : $value,
                    $credentials,
                );

                return parent::retrieveByCredentials($credentials);
            }
        });

        config(['auth.providers.users.driver' => 'zero-width-normalizing']);

        $user = User::factory()->create(['email' => 'normalized@example.com']);

        foreach (range(1, 5) as $attempt) {
            $this->postJson(route('login.store'), [
                'email' => 'normalized'.str_repeat("\u{200B}", $attempt).'@example.com',
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $this->postJson(route('login.store'), [
            'email' => 'normalized@example.com',
            'password' => 'password',
        ])->assertTooManyRequests();

        $this->assertGuest();
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('loginuser:'.$user->getKey().'|127.0.0.1'), amount: 5);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertTooManyRequests();
    }
}
