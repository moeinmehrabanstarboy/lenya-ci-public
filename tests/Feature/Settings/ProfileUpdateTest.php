<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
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
                ->where('canDeleteAccount', true)
                ->where('deletionRequiresReview', true)
                ->where('accountDeletionRequest', null),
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
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'account-deletion-requested');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->getKey(),
            'status' => 'pending',
        ]);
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
        $tenantOwner = User::factory()->create();
        $tenant = app(\App\Services\Tenancy\ProvisionPersonalTenant::class)->execute($tenantOwner);
        $tenant->users()->attach($user->getKey(), ['role' => 'member']);
        app(\App\Support\Tenancy\CurrentTenant::class)->set($tenant);
        app(\App\Services\Tenancy\ManageTenantMembers::class)->updateStatus($tenantOwner, $user, 'inactive');

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'account-deletion-requested');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->getKey(),
            'status' => 'pending',
        ]);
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
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'account-deletion-requested');

        $this->assertAuthenticatedAs($personalOwner);
        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $personalOwner->getKey(),
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->getKey(),
            'personal_owner_id' => $personalOwner->getKey(),
        ]);
        $this->assertDatabaseHas('users', ['id' => $personalOwner->getKey()]);
    }


}
