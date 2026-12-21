<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class AuthenticationSecurityLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_login_is_logged_without_credentials(): void
    {
        $user = User::factory()->create();

        Log::spy();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'incorrect-password-must-not-be-logged',
        ])->assertSessionHasErrors();

        Log::shouldHaveReceived('notice')
            ->once()
            ->with('security.auth.login_failed', Mockery::on(
                fn (array $context): bool => ($context['user_id'] ?? null) === (string) $user->getKey()
                    && array_key_exists('ip_address', $context)
                    && ! array_key_exists('password', $context)
                    && ! array_key_exists('email', $context),
            ));
    }

    public function test_successful_login_is_logged_with_user_and_request_context(): void
    {
        $user = User::factory()->create();

        Log::spy();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        Log::shouldHaveReceived('notice')
            ->once()
            ->with('security.auth.login_succeeded', Mockery::on(
                fn (array $context): bool => ($context['user_id'] ?? null) === (string) $user->getKey()
                    && ($context['guard'] ?? null) === 'web'
                    && array_key_exists('ip_address', $context),
            ));
    }

    public function test_password_update_rechecks_account_disable_after_web_middleware(): void
    {
        $user = User::factory()->create();
        $disabledAt = now();
        $disabledAfterMiddlewareCheck = false;

        DB::listen(function (\Illuminate\Database\Events\QueryExecuted $query) use (
            $user,
            $disabledAt,
            &$disabledAfterMiddlewareCheck,
        ): void {
            $sql = strtolower($query->sql);

            if (
                ! $disabledAfterMiddlewareCheck
                && str_contains($sql, 'users')
                && str_contains($sql, 'disabled_at')
                && str_contains($sql, 'is not null')
            ) {
                $disabledAfterMiddlewareCheck = true;
                DB::table('users')
                    ->where('id', $user->getKey())
                    ->update(['disabled_at' => $disabledAt]);
            }
        });

        $this->actingAs($user)
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'replacement-password',
                'password_confirmation' => 'replacement-password',
            ])
            ->assertForbidden();

        $user->refresh();

        $this->assertTrue($disabledAfterMiddlewareCheck);
        $this->assertNotNull($user->disabled_at);
        $this->assertTrue(Hash::check('password', $user->getAuthPassword()));
        $this->assertFalse(Hash::check('replacement-password', $user->getAuthPassword()));
    }


}
