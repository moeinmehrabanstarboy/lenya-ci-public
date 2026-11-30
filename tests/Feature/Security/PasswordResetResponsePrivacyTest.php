<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PasswordResetResponsePrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC_MESSAGE = 'اگر این ایمیل در لنیا ثبت شده باشد، دستورالعمل بازیابی رمز ارسال خواهد شد.';

    public function test_web_password_reset_response_does_not_disclose_account_existence(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        RateLimiter::clear('password-reset|127.0.0.1');

        $knownEmailResponse = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email]);

        $knownEmailResponse
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', self::GENERIC_MESSAGE)
            ->assertSessionHasNoErrors();

        RateLimiter::clear('password-reset|127.0.0.1');

        $unknownEmailResponse = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'unknown@example.test']);

        $unknownEmailResponse
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', self::GENERIC_MESSAGE)
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_json_password_reset_response_does_not_disclose_account_existence(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        RateLimiter::clear('password-reset|127.0.0.1');

        $knownEmailResponse = $this->postJson(route('password.email'), [
            'email' => $user->email,
        ]);

        $knownEmailResponse
            ->assertOk()
            ->assertExactJson(['message' => self::GENERIC_MESSAGE]);

        RateLimiter::clear('password-reset|127.0.0.1');

        $unknownEmailResponse = $this->postJson(route('password.email'), [
            'email' => 'unknown@example.test',
        ]);

        $unknownEmailResponse
            ->assertOk()
            ->assertExactJson(['message' => self::GENERIC_MESSAGE]);

        Notification::assertSentTo($user, ResetPassword::class);
    }
}
