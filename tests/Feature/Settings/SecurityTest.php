<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_page_is_displayed()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);
        /* @chisel-passkeys */
        Features::passkeys(['confirmPassword' => true]);
        /* @end-chisel-passkeys */

        $user = User::factory()->create();

        $this->actingAs($user)
            /* @chisel-password-confirmation */
            ->withSession(['auth.password_confirmed_at' => time()])
            /* @end-chisel-password-confirmation */
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/security')
                /* @chisel-passkeys */
                ->where('canManagePasskeys', true)
                ->where('passkeys', [])
                /* @end-chisel-passkeys */
                ->where('canManageTwoFactor', true)
                ->where('twoFactorEnabled', false),
            );
    }

    /* @chisel-password-confirmation */
    public function test_security_page_requires_password_confirmation_when_enabled()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $user = User::factory()->create();

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $response = $this->actingAs($user)->get(route('security.edit'));

        $response->assertRedirect(route('password.confirm'));
    }
    /* @end-chisel-password-confirmation */

    public function test_unverified_user_is_redirected_to_email_verification_before_security_settings(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_security_page_renders_without_two_factor_when_feature_is_disabled()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        config(['fortify.features' => []]);

        $user = User::factory()->create();

        $this->actingAs($user)
            /* @chisel-password-confirmation */
            ->withSession(['auth.password_confirmed_at' => time()])
            /* @end-chisel-password-confirmation */
            ->get(route('security.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                /* @chisel-passkeys */
                ->where('canManagePasskeys', false)
                ->where('passkeys', [])
                /* @end-chisel-passkeys */
                ->where('canManageTwoFactor', false)
                ->missing('twoFactorEnabled')
                ->missing('requiresConfirmation'),
            );
    }

    public function test_existing_web_session_is_rejected_after_password_changes(): void
    {
        $user = User::factory()->create();
        $oldPasswordHash = $user->getAuthPassword();

        $this->actingAs($user)
            ->withSession(['password_hash_web' => $oldPasswordHash])
            ->get(route('dashboard'))
            ->assertOk();

        $user->forceFill([
            'password' => 'changed-on-another-device',
        ])->save();

        $this->withSession(['password_hash_web' => $oldPasswordHash])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_password_can_be_updated()
    {
        Event::fake([OtherDeviceLogout::class]);

        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.edit'));

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
        Event::assertDispatched(OtherDeviceLogout::class);
    }

    public function test_password_change_revokes_other_database_sessions_and_preserves_current_session(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $oldPasswordHash = $user->getAuthPassword();
        $staleSessionId = 'stale-password-session';
        $unrelatedSessionId = 'unrelated-user-session';

        DB::table('sessions')->insert([
            [
                'id' => $staleSessionId,
                'user_id' => $user->getKey(),
                'ip_address' => '192.0.2.11',
                'user_agent' => 'stale-device',
                'payload' => base64_encode('stale-session'),
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => $unrelatedSessionId,
                'user_id' => $otherUser->getKey(),
                'ip_address' => '192.0.2.12',
                'user_agent' => 'unrelated-device',
                'payload' => base64_encode('unrelated-session'),
                'last_activity' => now()->timestamp,
            ],
        ]);

        $this->actingAs($user)
            ->withSession(['password_hash_web' => $oldPasswordHash])
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => $staleSessionId]);
        $this->assertDatabaseHas('sessions', [
            'id' => $unrelatedSessionId,
            'user_id' => $otherUser->getKey(),
        ]);

        $this->get(route('dashboard'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_update_rechecks_persisted_disabled_state_after_the_authenticated_user_was_loaded(): void
    {
        $user = User::factory()->create();
        $originalPasswordHash = $user->getAuthPassword();
        $disabledAt = now();

        $this->actingAs($user);
        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['disabled_at' => $disabledAt]);

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertForbidden();

        $fresh = $user->fresh();
        $this->assertSame($disabledAt->toDateTimeString(), $fresh->disabled_at?->toDateTimeString());
        $this->assertSame($originalPasswordHash, $fresh->getAuthPassword());
    }

    public function test_correct_password_must_be_provided_to_update_password()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasErrors('current_password')
            ->assertRedirect(route('security.edit'));
    }
}
