<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
