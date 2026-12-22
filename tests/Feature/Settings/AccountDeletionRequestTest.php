<?php

namespace Tests\Feature\Settings;

use App\Models\AccountDeletionRequest;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountDeletionRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_with_tenant_history_can_request_review_without_losing_access_or_data(): void
    {
        [$user, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('profile.deletion-request.store'), [
                'password' => 'password',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->getKey(),
            'status' => AccountDeletionRequest::STATUS_PENDING_REVIEW,
            'reason_code' => 'workspace_data_preservation',
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'disabled_at' => null,
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('account');

        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'disabled_at' => null,
        ]);
    }

    public function test_owner_can_withdraw_their_own_deletion_request_without_affecting_memberships(): void
    {
        [$user, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('profile.deletion-request.store'), [
                'password' => 'password',
            ])
            ->assertRedirect();

        $deletionRequest = AccountDeletionRequest::query()
            ->where('user_id', $user->getKey())
            ->firstOrFail();

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->delete(route('profile.deletion-request.destroy', $deletionRequest->public_id))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $deletionRequest->getKey(),
            'user_id' => $user->getKey(),
            'status' => AccountDeletionRequest::STATUS_WITHDRAWN,
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'status' => 'active',
        ]);
    }

    public function test_platform_admin_can_review_requests_but_cannot_approve_while_data_relationships_remain(): void
    {
        [$user, $tenant] = $this->createBusinessWorkspace();
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('profile.deletion-request.store'), [
                'password' => 'password',
            ])
            ->assertRedirect();

        $deletionRequest = AccountDeletionRequest::query()
            ->where('user_id', $user->getKey())
            ->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.identity.deletion-requests.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/identity/deletion-requests/index')
                ->has('requests', 1)
                ->where('requests.0.public_id', $deletionRequest->public_id)
                ->where('requests.0.blockers.tenant_membership_history', true),
            );

        $this->actingAs($admin)
            ->patch(route('admin.identity.deletion-requests.update', $deletionRequest->public_id), [
                'status' => AccountDeletionRequest::STATUS_NEEDS_RESOLUTION,
                'decision_code' => 'retention_review_required',
            ])
            ->assertRedirect(route('admin.identity.deletion-requests.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $deletionRequest->getKey(),
            'status' => AccountDeletionRequest::STATUS_NEEDS_RESOLUTION,
            'reviewed_by' => $admin->getKey(),
            'decision_code' => 'retention_review_required',
        ]);
        $this->assertDatabaseHas('growth_audit_logs', [
            'actor_id' => $admin->getKey(),
            'action' => 'identity.account_deletion_request_reviewed',
            'subject_id' => $deletionRequest->getKey(),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.identity.deletion-requests.update', $deletionRequest->public_id), [
                'status' => AccountDeletionRequest::STATUS_APPROVED_FOR_DELETION,
                'decision_code' => 'ready_for_self_service_deletion',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('account_deletion_requests', [
            'id' => $deletionRequest->getKey(),
            'status' => AccountDeletionRequest::STATUS_NEEDS_RESOLUTION,
        ]);
        $this->assertTrue(DB::table('users')->where('id', $user->getKey())->exists());
    }

    public function test_disabled_platform_admin_cannot_access_identity_review_routes(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['disabled_at' => now()])->save();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->get(route('admin.identity.deletion-requests.index'))
            ->assertForbidden();
    }

    private function createBusinessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای حذف حساب'],
            [
                'name' => 'سازمان حذف حساب',
                'business_type' => 'retail',
            ],
        );

        return [$owner, $tenant, $workspace];
    }
}
