<?php

namespace Tests\Feature\Settings;

use App\Models\AccountDeletionRequest;
use App\Models\AccountDeletionRequestEvent;
use App\Models\User;
use App\Services\Identity\CancelAccountDeletionRequest;
use App\Services\Identity\ReviewAccountDeletionRequest;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccountDeletionRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_with_retained_tenant_history_can_request_manual_review_without_losing_data_or_access(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('profile.deletion-request.store'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'account-deletion-requested');

        $request = AccountDeletionRequest::query()
            ->where('user_id', $user->getKey())
            ->firstOrFail();

        $this->assertSame('pending', $request->status);
        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'disabled_at' => null,
        ]);
        $this->assertDatabaseHas('tenants', ['id' => $tenant->getKey()]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $user->getKey(),
        ]);
        $this->assertDatabaseHas('account_deletion_request_events', [
            'account_deletion_request_id' => $request->getKey(),
            'actor_user_id' => $user->getKey(),
            'event_key' => 'requested',
            'from_status' => null,
            'to_status' => 'pending',
        ]);
    }

    public function test_user_can_cancel_only_a_pending_deletion_review_request(): void
    {
        $user = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('profile.deletion-request.store'))
            ->assertRedirect(route('profile.edit'));

        $this->delete(route('profile.deletion-request.cancel'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'account-deletion-request-cancelled');

        $request = AccountDeletionRequest::query()
            ->where('user_id', $user->getKey())
            ->firstOrFail();

        $this->assertSame('cancelled', $request->status);
        $this->assertDatabaseHas('account_deletion_request_events', [
            'account_deletion_request_id' => $request->getKey(),
            'event_key' => 'cancelled',
            'from_status' => 'pending',
            'to_status' => 'cancelled',
        ]);

        try {
            app(CancelAccountDeletionRequest::class)->execute($user);
            $this->fail('A cancelled request cannot be cancelled again.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('account', $exception->errors());
        }
    }

    public function test_unlinked_account_cannot_open_a_manual_review_request(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('profile.edit'))
            ->post(route('profile.deletion-request.store'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('account');

        $this->assertDatabaseHas('users', ['id' => $user->getKey()]);
        $this->assertDatabaseCount('account_deletion_requests', 0);
    }

    public function test_platform_admin_review_does_not_disable_or_delete_subject_account(): void
    {
        $subject = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($subject);

        $this->actingAs($subject)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('profile.deletion-request.store'))
            ->assertRedirect(route('profile.edit'));

        $request = AccountDeletionRequest::query()
            ->where('user_id', $subject->getKey())
            ->firstOrFail();

        $admin = User::factory()->create();
        config()->set('growth.platform_admin_ids', [(int) $admin->getKey()]);

        $this->actingAs($admin)
            ->patch(route('admin.account-deletion-requests.review', $request), [
                'decision' => 'in_review',
                'review_note' => 'بررسی اولیه آغاز شد.',
            ])
            ->assertRedirect();

        $this->patch(route('admin.account-deletion-requests.review', $request), [
            'decision' => 'approved_for_manual_processing',
            'review_note' => 'مالکیت Tenant و سوابق مشترک باید پیش از هر اقدام تعیین تکلیف شوند.',
        ])->assertRedirect();

        $request->refresh();

        $this->assertSame('approved_for_manual_processing', $request->status);
        $this->assertSame($admin->getKey(), $request->reviewed_by);
        $this->assertDatabaseHas('users', [
            'id' => $subject->getKey(),
            'disabled_at' => null,
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $subject->getKey(),
        ]);
        $this->assertDatabaseHas('account_deletion_request_events', [
            'account_deletion_request_id' => $request->getKey(),
            'event_key' => 'approved_for_manual_processing',
            'from_status' => 'in_review',
            'to_status' => 'approved_for_manual_processing',
            'actor_user_id' => $admin->getKey(),
        ]);
    }

    public function test_non_allowlisted_platform_user_cannot_review_an_account_request(): void
    {
        $subject = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($subject);

        $this->actingAs($subject)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('profile.deletion-request.store'));

        $request = AccountDeletionRequest::query()
            ->where('user_id', $subject->getKey())
            ->firstOrFail();
        $notAdmin = User::factory()->create();
        config()->set('growth.platform_admin_ids', []);

        $this->actingAs($notAdmin)
            ->patch(route('admin.account-deletion-requests.review', $request), [
                'decision' => 'in_review',
                'review_note' => 'این کاربر مدیر پلتفرم نیست.',
            ])
            ->assertForbidden();

        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_account_deletion_request_events_are_append_only_through_eloquent(): void
    {
        $user = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('profile.deletion-request.store'))
            ->assertRedirect(route('profile.edit'));

        $event = AccountDeletionRequestEvent::query()
            ->whereHas('deletionRequest', fn ($query) => $query->where('user_id', $user->getKey()))
            ->firstOrFail();

        try {
            $event->note = 'tampered';
            $event->save();
            $this->fail('Deletion request event history must not be modified through Eloquent.');
        } catch (\LogicException) {
            $this->assertDatabaseHas('account_deletion_request_events', [
                'id' => $event->getKey(),
                'note' => null,
            ]);
        }

        $event = AccountDeletionRequestEvent::query()->findOrFail($event->getKey());

        try {
            $event->delete();
            $this->fail('Deletion request event history must not be deleted through Eloquent.');
        } catch (\LogicException) {
            $this->assertDatabaseHas('account_deletion_request_events', [
                'id' => $event->getKey(),
                'event_key' => 'requested',
            ]);
        }
    }

    public function test_disabled_allowlisted_platform_admin_cannot_review_an_account_request(): void
    {
        $subject = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($subject);

        $this->actingAs($subject)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('profile.deletion-request.store'));

        $request = AccountDeletionRequest::query()
            ->where('user_id', $subject->getKey())
            ->firstOrFail();

        $admin = User::factory()->create();
        config()->set('growth.platform_admin_ids', [(int) $admin->getKey()]);
        $admin->forceFill(['disabled_at' => now()])->save();

        try {
            app(ReviewAccountDeletionRequest::class)->execute(
                $request,
                $admin,
                'in_review',
                'Disabled platform admins must be rejected.',
            );

            $this->fail('A disabled allowlisted platform admin must not review account-deletion requests.');
        } catch (AuthorizationException) {
            $this->assertSame('pending', $request->fresh()->status);
            $this->assertDatabaseMissing('account_deletion_request_events', [
                'account_deletion_request_id' => $request->getKey(),
                'event_key' => 'in_review',
            ]);
        }
    }

    public function test_platform_admin_cannot_review_their_own_account_deletion_request(): void
    {
        $admin = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($admin);

        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('profile.deletion-request.store'));

        $request = AccountDeletionRequest::query()
            ->where('user_id', $admin->getKey())
            ->firstOrFail();

        config()->set('growth.platform_admin_ids', [(int) $admin->getKey()]);

        try {
            app(ReviewAccountDeletionRequest::class)->execute(
                $request,
                $admin,
                'in_review',
                'Self-review should not be allowed.',
            );
            $this->fail('Platform administrators must not review their own deletion requests.');
        } catch (AuthorizationException) {
            $this->assertSame('pending', $request->fresh()->status);
        }
    }
}
