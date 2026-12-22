<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ActiveSessionManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_page_exposes_safe_session_metadata_without_session_ids(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->create();
        $sessionId = 'private-session-id-for-test';

        $this->insertSession($sessionId, $user->getKey());

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sessionManagementAvailable', true)
                ->where('activeSessions.0.reference', hash_hmac('sha256', $sessionId, (string) config('app.key')))
                ->missing('activeSessions.0.id'),
            );
    }

    public function test_user_can_revoke_another_session_without_affecting_other_users(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $targetSessionId = 'session-to-revoke';
        $otherUserSessionId = 'other-users-session';

        $this->insertSession($targetSessionId, $user->getKey());
        $this->insertSession($otherUserSessionId, $otherUser->getKey());

        $reference = hash_hmac('sha256', $targetSessionId, (string) config('app.key'));

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('sessions.destroy', ['reference' => $reference]), [
                'current_password' => 'password',
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('sessions', ['id' => $targetSessionId]);
        $this->assertDatabaseHas('sessions', [
            'id' => $otherUserSessionId,
            'user_id' => $otherUser->getKey(),
        ]);
    }

    public function test_user_can_sign_out_all_sessions_without_deleting_other_users_sessions(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $firstSessionId = 'first-user-session';
        $secondSessionId = 'second-user-session';
        $otherUserSessionId = 'unrelated-user-session';

        $this->insertSession($firstSessionId, $user->getKey());
        $this->insertSession($secondSessionId, $user->getKey());
        $this->insertSession($otherUserSessionId, $otherUser->getKey());

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('sessions.destroy-all'), [
                'current_password' => 'password',
            ])
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertDatabaseMissing('sessions', ['id' => $firstSessionId]);
        $this->assertDatabaseMissing('sessions', ['id' => $secondSessionId]);
        $this->assertDatabaseHas('sessions', [
            'id' => $otherUserSessionId,
            'user_id' => $otherUser->getKey(),
        ]);
    }

    public function test_session_revocation_rechecks_persisted_disabled_state_after_the_authenticated_user_was_loaded(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->create();
        $targetSessionId = 'session-protected-from-disabled-account';
        $this->insertSession($targetSessionId, $user->getKey());
        $reference = hash_hmac('sha256', $targetSessionId, (string) config('app.key'));
        $disabledAt = now();

        $this->actingAs($user);
        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['disabled_at' => $disabledAt]);

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('sessions.destroy', ['reference' => $reference]), [
                'current_password' => 'password',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('sessions', [
            'id' => $targetSessionId,
            'user_id' => $user->getKey(),
        ]);
        $this->assertSame(
            $disabledAt->toDateTimeString(),
            $user->fresh()->disabled_at?->toDateTimeString(),
        );
    }

    private function insertSession(string $id, int $userId): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => '192.0.2.10',
            'user_agent' => 'Lenya Session Test',
            'payload' => base64_encode('test-session-payload'),
            'last_activity' => now()->timestamp,
        ]);
    }
}
