<?php

namespace Tests\Feature\Settings;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountDeletionRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_unlinked_account_can_be_physically_deleted_after_password_confirmation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertDatabaseMissing('users', ['id' => $user->getKey()]);
    }

    public function test_account_with_tenant_history_receives_a_review_request_without_losing_data_or_access(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'account-deletion-requested');

        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'disabled_at' => null,
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $user->getKey(),
        ]);
        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->getKey(),
            'status' => 'pending',
        ]);
    }

    public function test_user_can_cancel_a_pending_account_deletion_request(): void
    {
        $user = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'));

        $this->actingAs($user)
            ->post(route('profile.deletion-request.cancel'))
            ->assertRedirect(route('profile.edit'));

        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->getKey(),
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('account_deletion_request_events', [
            'event_key' => 'requested',
            'from_status' => null,
            'to_status' => 'pending',
        ]);
        $this->assertDatabaseHas('account_deletion_request_events', [
            'event_key' => 'cancelled',
            'from_status' => 'pending',
            'to_status' => 'cancelled',
        ]);

        try {
            DB::table('account_deletion_request_events')
                ->where('event_key', 'cancelled')
                ->update(['note' => 'tampered']);
            $this->fail('Deletion request history must be append-only.');
        } catch (QueryException) {
            $this->assertDatabaseHas('account_deletion_request_events', [
                'event_key' => 'cancelled',
                'note' => null,
            ]);
        }

        try {
            DB::table('account_deletion_request_events')
                ->where('event_key', 'cancelled')
                ->delete();
            $this->fail('Deletion request history must not be deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('account_deletion_request_events', [
                'event_key' => 'cancelled',
            ]);
        }
    }

    public function test_non_allowlisted_user_cannot_review_a_deletion_request_through_the_service(): void
    {
        $subject = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($subject);
        $this->actingAs($subject)
            ->delete(route('profile.destroy'), ['password' => 'password']);

        $request = AccountDeletionRequest::query()
            ->where('user_id', $subject->getKey())
            ->firstOrFail();

        $nonAdmin = User::factory()->create();
        config()->set('growth.platform_admin_ids', []);

        try {
            app(\App\Services\Identity\ReviewAccountDeletionRequest::class)->execute(
                $request,
                $nonAdmin,
                'in_review',
                'Direct service call should be denied.',
            );
            $this->fail('A non-allowlisted user must not review deletion requests through the service.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseHas('account_deletion_requests', [
                'id' => $request->getKey(),
                'status' => 'pending',
            ]);
            $this->assertDatabaseMissing('account_deletion_request_events', [
                'account_deletion_request_id' => $request->getKey(),
                'event_key' => 'in_review',
            ]);
        }
    }

    public function test_rejected_request_is_visible_as_closed_and_user_can_submit_a_new_request(): void
    {
        $user = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'));

        $firstRequest = AccountDeletionRequest::query()
            ->where('user_id', $user->getKey())
            ->firstOrFail();

        $admin = User::factory()->create();
        config()->set('growth.platform_admin_ids', [(int) $admin->getKey()]);

        $this->actingAs($admin)
            ->patch(route('admin.account-deletion-requests.review', $firstRequest), [
                'decision' => 'in_review',
                'review_note' => 'بررسی اولیه',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->patch(route('admin.account-deletion-requests.review', $firstRequest), [
                'decision' => 'rejected',
                'review_note' => 'اطلاعات لازم برای ادامه درخواست کامل نیست.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $firstRequest->getKey(),
            'status' => 'rejected',
        ]);

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('accountDeletionRequest', null)
                ->where('canDeleteAccount', true)
                ->where('deletionRequiresReview', true));

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'account-deletion-requested');

        $this->assertDatabaseCount('account_deletion_requests', 2);
    }

    public function test_platform_admin_can_review_request_without_deleting_or_disabling_the_account(): void
    {
        $user = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($user);
        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password']);

        $deletionRequest = AccountDeletionRequest::query()
            ->where('user_id', $user->getKey())
            ->firstOrFail();

        $admin = User::factory()->create();
        config()->set('growth.platform_admin_ids', [(int) $admin->getKey()]);

        $this->actingAs($admin)
            ->patch(route('admin.account-deletion-requests.review', $deletionRequest), [
                'decision' => 'in_review',
                'review_note' => 'Initial review started.',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->patch(route('admin.account-deletion-requests.review', $deletionRequest), [
                'decision' => 'approved_for_manual_processing',
                'review_note' => 'Approved for a separate ownership and retention review.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'disabled_at' => null,
        ]);
        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $deletionRequest->getKey(),
            'status' => 'approved_for_manual_processing',
            'reviewed_by' => $admin->getKey(),
        ]);
        $this->assertDatabaseHas('account_deletion_request_events', [
            'account_deletion_request_id' => $deletionRequest->getKey(),
            'event_key' => 'in_review',
            'from_status' => 'pending',
            'to_status' => 'in_review',
            'actor_user_id' => $admin->getKey(),
        ]);
        $this->assertDatabaseHas('account_deletion_request_events', [
            'account_deletion_request_id' => $deletionRequest->getKey(),
            'event_key' => 'approved_for_manual_processing',
            'from_status' => 'in_review',
            'to_status' => 'approved_for_manual_processing',
            'actor_user_id' => $admin->getKey(),
        ]);
    }
}
