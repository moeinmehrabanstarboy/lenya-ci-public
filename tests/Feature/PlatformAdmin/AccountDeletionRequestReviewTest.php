<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountDeletionRequestReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_allowlisted_platform_admin_can_review_requests_without_deleting_the_account(): void
    {
        $admin = User::factory()->create();
        $subject = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $deletionRequest = AccountDeletionRequest::query()->create([
            'public_id' => (string) (string) Str::uuid(),
            'user_id' => $subject->getKey(),
            'status' => AccountDeletionRequest::STATUS_PENDING_REVIEW,
            'reason_code' => 'workspace_data_preservation',
            'requested_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.identity.deletion-requests.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/identity/deletion-requests/index')
                ->has('requests', 1)
                ->where('requests.0.public_id', $deletionRequest->public_id));

        $this->actingAs($admin)
            ->patch(route('admin.identity.deletion-requests.update', [
                'publicId' => $deletionRequest->public_id,
            ]), [
                'status' => AccountDeletionRequest::STATUS_APPROVED_FOR_DELETION,
                'decision_code' => 'ready_for_self_service_deletion',
            ])
            ->assertRedirect(route('admin.identity.deletion-requests.index'));

        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $deletionRequest->getKey(),
            'status' => AccountDeletionRequest::STATUS_APPROVED_FOR_DELETION,
            'reviewed_by' => $admin->getKey(),
            'decision_code' => 'ready_for_self_service_deletion',
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $subject->getKey(),
            'disabled_at' => null,
        ]);
        $this->assertDatabaseHas('growth_audit_logs', [
            'actor_id' => $admin->getKey(),
            'action' => 'identity.account_deletion_request_reviewed',
            'subject_type' => AccountDeletionRequest::class,
            'subject_id' => $deletionRequest->getKey(),
        ]);
    }

    public function test_admin_cannot_approve_deletion_while_workspace_relationship_history_remains(): void
    {
        $admin = User::factory()->create();
        $subject = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($subject);
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $deletionRequest = AccountDeletionRequest::query()->create([
            'public_id' => (string) (string) Str::uuid(),
            'user_id' => $subject->getKey(),
            'status' => AccountDeletionRequest::STATUS_PENDING_REVIEW,
            'reason_code' => 'workspace_data_preservation',
            'requested_at' => now(),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.identity.deletion-requests.update', [
                'publicId' => $deletionRequest->public_id,
            ]), [
                'status' => AccountDeletionRequest::STATUS_APPROVED_FOR_DELETION,
                'decision_code' => 'ready_for_self_service_deletion',
            ])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $deletionRequest->getKey(),
            'status' => AccountDeletionRequest::STATUS_PENDING_REVIEW,
        ]);
        $this->assertDatabaseHas('users', ['id' => $subject->getKey()]);
    }

    public function test_admin_can_reopen_a_rejected_account_deletion_request_for_resolution(): void
    {
        $admin = User::factory()->create();
        $subject = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $deletionRequest = AccountDeletionRequest::query()->create([
            'public_id' => (string) Str::uuid(),
            'user_id' => $subject->getKey(),
            'status' => AccountDeletionRequest::STATUS_REJECTED,
            'reason_code' => 'workspace_data_preservation',
            'requested_at' => now(),
            'reviewed_at' => now(),
            'decision_code' => 'request_rejected',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.identity.deletion-requests.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('requests.0.status', AccountDeletionRequest::STATUS_REJECTED));

        $this->actingAs($admin)
            ->patch(route('admin.identity.deletion-requests.update', [
                'publicId' => $deletionRequest->public_id,
            ]), [
                'status' => AccountDeletionRequest::STATUS_NEEDS_RESOLUTION,
                'decision_code' => 'retention_review_required',
            ])
            ->assertRedirect(route('admin.identity.deletion-requests.index'));

        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $deletionRequest->getKey(),
            'status' => AccountDeletionRequest::STATUS_NEEDS_RESOLUTION,
            'reviewed_by' => $admin->getKey(),
            'decision_code' => 'retention_review_required',
        ]);
    }

    public function test_admin_cannot_approve_deletion_for_a_disabled_account(): void
    {
        $admin = User::factory()->create();
        $subject = User::factory()->create(['disabled_at' => now()]);
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $deletionRequest = AccountDeletionRequest::query()->create([
            'public_id' => (string) Str::uuid(),
            'user_id' => $subject->getKey(),
            'status' => AccountDeletionRequest::STATUS_PENDING_REVIEW,
            'reason_code' => 'workspace_data_preservation',
            'requested_at' => now(),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.identity.deletion-requests.update', [
                'publicId' => $deletionRequest->public_id,
            ]), [
                'status' => AccountDeletionRequest::STATUS_APPROVED_FOR_DELETION,
                'decision_code' => 'ready_for_self_service_deletion',
            ])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $deletionRequest->getKey(),
            'status' => AccountDeletionRequest::STATUS_PENDING_REVIEW,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $subject->getKey(),
            'disabled_at' => $subject->disabled_at,
        ]);
    }

    public function test_regular_user_cannot_view_or_review_account_deletion_requests(): void
    {
        $user = User::factory()->create();
        config(['growth.platform_admin_ids' => []]);

        $this->actingAs($user)
            ->get(route('admin.identity.deletion-requests.index'))
            ->assertForbidden();
    }

    public function test_disabled_allowlisted_admin_cannot_review_account_deletion_requests(): void
    {
        $admin = User::factory()->create(['disabled_at' => now()]);
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->get(route('admin.identity.deletion-requests.index'))
            ->assertForbidden();
    }
}
