<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Features;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::resetPasswords());
    }

    public function test_reset_password_link_screen_can_be_rendered()
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
    }

    public function test_reset_password_link_can_be_requested()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get(route('password.reset', $notification->token));

            $response->assertOk();

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token()
    {
        Notification::fake();

        config(['session.driver' => 'database']);

        $user = User::factory()->create();
        $rememberToken = $user->getRememberToken();
        $sessionId = 'stale-session-for-password-reset';
        $otherUser = User::factory()->create();
        $otherSessionId = 'unrelated-user-session';

        DB::table(config('session.table', 'sessions'))->insert([
            [
                'id' => $sessionId,
                'user_id' => $user->getKey(),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'password-reset-test',
                'payload' => base64_encode('stale-session'),
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => $otherSessionId,
                'user_id' => $otherUser->getKey(),
                'ip_address' => '127.0.0.2',
                'user_agent' => 'unrelated-user',
                'payload' => base64_encode('unrelated-session'),
                'last_activity' => now()->timestamp,
            ],
        ]);

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user, $rememberToken, $sessionId, $otherUser, $otherSessionId) {
            $response = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            $this->assertNotSame($rememberToken, $user->fresh()->getRememberToken());
            $this->assertDatabaseMissing(config('session.table', 'sessions'), [
                'id' => $sessionId,
                'user_id' => $user->getKey(),
            ]);
            $this->assertDatabaseHas(config('session.table', 'sessions'), [
                'id' => $otherSessionId,
                'user_id' => $otherUser->getKey(),
            ]);

            return true;
        });
    }

    public function test_password_reset_token_expires(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->travel(61)->minutes();

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('password', $user->fresh()->password));
    }

    public function test_password_reset_token_cannot_be_reused(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $payload = [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ];

        $this->post(route('password.update'), $payload)
            ->assertRedirect(route('login'));

        $newPasswordHash = $user->fresh()->password;

        $this->post(route('password.update'), $payload)
            ->assertSessionHasErrors('email');

        $this->assertSame($newPasswordHash, $user->fresh()->password);
    }

    public function test_password_cannot_be_reset_with_invalid_token(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertSessionHasErrors('email');
    }
}
