<?php

namespace Tests\Feature\Settings;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('canDeleteAccount', true),
            );
    }

    public function test_profile_page_discloses_when_tenant_membership_blocks_account_deletion(): void
    {
        $user = User::factory()->create();
        app(\App\Services\Tenancy\ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('canDeleteAccount', false),
            );
    }

    public function test_profile_information_can_be_updated()
    {
        Notification::fake();
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'current_password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_email_change_requires_the_current_password(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'changed@example.com',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('current_password');

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_email_change_rejects_an_incorrect_current_password(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'changed@example.com',
                'current_password' => 'incorrect-password',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('current_password');

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_account_with_tenant_data_is_not_physically_deleted_or_logged_out(): void
    {
        $user = User::factory()->create();
        $tenant = app(\App\Services\Tenancy\ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('account');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->getKey()]);
        $this->assertDatabaseHas('tenants', ['id' => $tenant->getKey()]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $user->getKey(),
        ]);
    }

    public function test_unverified_user_can_delete_their_account(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->fresh());
    }

    public function test_inactive_tenant_membership_history_still_blocks_physical_account_deletion(): void
    {
        $user = User::factory()->create();
        $tenant = app(\App\Services\Tenancy\ProvisionPersonalTenant::class)->execute($user);

        \Illuminate\Support\Facades\DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $user->getKey())
            ->update(['status' => 'inactive']);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('account');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $user->getKey(),
            'status' => 'inactive',
        ]);
    }

    public function test_personal_tenant_owner_reference_blocks_deletion_when_another_user_created_the_tenant(): void
    {
        $creator = User::factory()->create();
        $personalOwner = User::factory()->create();
        $tenant = \App\Models\Tenant::query()->create([
            'name' => 'Personally owned Tenant retained for export subject',
            'created_by' => $creator->getKey(),
            'personal_owner_id' => $personalOwner->getKey(),
        ]);

        $this->actingAs($personalOwner)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('account');

        $this->assertAuthenticatedAs($personalOwner);
        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->getKey(),
            'personal_owner_id' => $personalOwner->getKey(),
        ]);
        $this->assertDatabaseHas('users', ['id' => $personalOwner->getKey()]);
    }



    public function test_profile_update_rechecks_account_disable_after_web_middleware(): void
    {
        $user = User::factory()->create(['name' => 'Before disable']);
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
            ->patch(route('profile.update'), [
                'name' => 'Must not be saved',
                'email' => $user->email,
            ])
            ->assertForbidden();

        $this->assertTrue($disabledAfterMiddlewareCheck);
        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'name' => 'Before disable',
            'disabled_at' => $disabledAt,
        ]);
    }


    public function test_profile_delete_rechecks_account_disable_under_the_user_row_lock(): void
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
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertForbidden();

        $this->assertTrue($disabledAfterMiddlewareCheck);
        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'disabled_at' => $disabledAt,
        ]);
    }


    public function test_personal_tenant_owner_reference_alone_blocks_physical_account_deletion(): void
    {
        $creator = User::factory()->create();
        $personalOwner = User::factory()->create();

        $tenant = Tenant::query()->create([
            'name' => 'Personal owner reference without creator match',
            'created_by' => $creator->getKey(),
            'personal_owner_id' => $personalOwner->getKey(),
        ]);

        $this->actingAs($personalOwner)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('canDeleteAccount', false),
            );

        $this->actingAs($personalOwner)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('account');

        $this->assertAuthenticatedAs($personalOwner);
        $this->assertDatabaseHas('users', ['id' => $personalOwner->getKey()]);
        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->getKey(),
            'created_by' => $creator->getKey(),
            'personal_owner_id' => $personalOwner->getKey(),
        ]);
    }

    public function test_profile_page_discloses_pending_account_deletion_request_state(): void
    {
        $user = User::factory()->create();
        app(\App\Services\Tenancy\ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->post(route('profile.deletion-request.store'), ['password' => 'password']);

        $publicId = DB::table('account_deletion_requests')
            ->where('user_id', $user->getKey())
            ->value('public_id');

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('pendingDeletionRequest.public_id', $publicId),
            );
    }

    public function test_user_can_withdraw_a_pending_account_deletion_request(): void
    {
        $user = User::factory()->create();
        app(\App\Services\Tenancy\ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->post(route('profile.deletion-request.store'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'));

        $publicId = DB::table('account_deletion_requests')
            ->where('user_id', $user->getKey())
            ->value('public_id');

        $this->actingAs($user)
            ->delete(route('profile.deletion-request.destroy', ['publicId' => $publicId]))
            ->assertRedirect(route('profile.edit'));

        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->getKey(),
            'public_id' => $publicId,
            'status' => 'withdrawn',
        ]);
        $this->assertNotNull(DB::table('account_deletion_requests')
            ->where('public_id', $publicId)
            ->value('withdrawn_at'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_account_deletion_request_is_idempotent_while_pending(): void
    {
        $user = User::factory()->create();
        app(\App\Services\Tenancy\ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)->post(route('profile.deletion-request.store'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'));
        $this->actingAs($user)->post(route('profile.deletion-request.store'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'));

        $this->assertDatabaseCount('account_deletion_requests', 1);
        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->getKey(),
            'status' => 'pending_review',
        ]);
    }

    public function test_user_with_workspace_history_can_submit_a_non_destructive_account_deletion_request(): void
    {
        $user = User::factory()->create();
        app(\App\Services\Tenancy\ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->post(route('profile.deletion-request.store'), [
                'password' => 'password',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->getKey(),
            'status' => 'pending_review',
            'reason_code' => 'workspace_data_preservation',
        ]);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', ['id' => $user->getKey()]);
    }

    public function test_approved_account_deletion_request_allows_only_self_service_deletion_when_eligible(): void
    {
        $user = User::factory()->create();
        $request = AccountDeletionRequest::query()->create([
            'public_id' => (string) Str::uuid(),
            'user_id' => $user->getKey(),
            'status' => AccountDeletionRequest::STATUS_APPROVED_FOR_DELETION,
            'reason_code' => 'workspace_data_preservation',
            'requested_at' => now(),
            'reviewed_at' => now(),
            'decision_code' => 'ready_for_self_service_deletion',
        ]);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertDatabaseMissing('users', ['id' => $user->getKey()]);
        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $request->getKey(),
            'user_id' => null,
            'status' => AccountDeletionRequest::STATUS_COMPLETED,
        ]);
        $this->assertNotNull(DB::table('account_deletion_requests')
            ->where('id', $request->getKey())
            ->value('completed_at'));
    }

    public function test_pending_account_deletion_request_requires_admin_approval_before_physical_deletion(): void
    {
        $user = User::factory()->create();
        $request = AccountDeletionRequest::query()->create([
            'public_id' => (string) Str::uuid(),
            'user_id' => $user->getKey(),
            'status' => AccountDeletionRequest::STATUS_PENDING_REVIEW,
            'reason_code' => 'workspace_data_preservation',
            'requested_at' => now(),
        ]);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrors('account');

        $this->assertDatabaseHas('users', ['id' => $user->getKey()]);
        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $request->getKey(),
            'status' => AccountDeletionRequest::STATUS_PENDING_REVIEW,
        ]);
    }

    public function test_rejected_account_deletion_request_remains_visible_and_blocks_direct_deletion(): void
    {
        $user = User::factory()->create();
        $request = AccountDeletionRequest::query()->create([
            'public_id' => (string) Str::uuid(),
            'user_id' => $user->getKey(),
            'status' => AccountDeletionRequest::STATUS_REJECTED,
            'reason_code' => 'workspace_data_preservation',
            'requested_at' => now(),
            'reviewed_at' => now(),
            'decision_code' => 'request_rejected',
        ]);

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('pendingDeletionRequest.status', AccountDeletionRequest::STATUS_REJECTED),
            );

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrors('account');

        $this->assertDatabaseHas('users', ['id' => $user->getKey()]);
        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $request->getKey(),
            'status' => AccountDeletionRequest::STATUS_REJECTED,
        ]);
    }



    public function test_account_owner_cannot_withdraw_an_administratively_rejected_deletion_request(): void
    {
        $user = User::factory()->create();
        $request = AccountDeletionRequest::query()->create([
            'public_id' => (string) Str::uuid(),
            'user_id' => $user->getKey(),
            'status' => AccountDeletionRequest::STATUS_REJECTED,
            'reason_code' => 'workspace_data_preservation',
            'requested_at' => now(),
            'reviewed_at' => now(),
            'decision_code' => 'request_rejected',
        ]);

        $this->actingAs($user)
            ->delete(route('profile.deletion-request.destroy', [
                'publicId' => $request->public_id,
            ]))
            ->assertNotFound();

        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $request->getKey(),
            'status' => AccountDeletionRequest::STATUS_REJECTED,
        ]);
    }


}