<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Auth\Access\AuthorizationException;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkspaceMemberEntitlementTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_invitations_reserve_seats_and_cannot_exceed_the_plan_limit(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspaceWithSeatLimit(2);

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'first.member@example.com',
            'member',
        );

        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $created['invitation']->getKey(),
            'workspace_id' => $workspace->getKey(),
            'revoked_at' => null,
        ]);

        try {
            app(CreateWorkspaceInvitation::class)->execute(
                $workspace,
                $tenant,
                $owner,
                'second.member@example.com',
                'member',
            );
            $this->fail('A pending invitation must reserve the final available workspace seat.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('members', $exception->errors());
        }

        $this->assertSame(
            1,
            \Illuminate\Support\Facades\DB::table('workspace_invitations')
                ->where('workspace_id', $workspace->getKey())
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->whereNull('declined_at')
                ->count(),
        );
    }

    public function test_invitation_acceptance_rechecks_current_seat_entitlement(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspaceWithSeatLimit(2);

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'first.member@example.com',
            'member',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));
        $invitee = User::factory()->create(['email' => 'first.member@example.com']);
        app(ProvisionPersonalTenant::class)->execute($invitee);

        app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $invitee->getKey(),
            'status' => 'active',
        ]);

        app(CurrentTenant::class)->set($tenant);

        try {
            app(CreateWorkspaceInvitation::class)->execute(
                $workspace,
                $tenant,
                $owner,
                'second.member@example.com',
                'member',
            );
            $this->fail('No additional seat should be available after the invitee joins.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('members', $exception->errors());
        }
    }

    public function test_pending_invitation_cannot_be_accepted_after_workspace_becomes_read_only(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspaceWithSeatLimit(4);

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'downgrade.member@example.com',
            'member',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        PlanEntitlement::query()
            ->where('plan_id', $growthPlan->getKey())
            ->where('feature_key', 'business_workspaces')
            ->firstOrFail()
            ->forceFill(['value' => ['limit' => 0]])
            ->save();

        $invitee = User::factory()->create(['email' => 'downgrade.member@example.com']);
        app(ProvisionPersonalTenant::class)->execute($invitee);

        try {
            app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);
            $this->fail('An invitation must not grant access after its business workspace becomes read-only.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $invitee->getKey(),
            ]);
            $this->assertDatabaseHas('workspace_invitations', [
                'id' => $created['invitation']->getKey(),
                'accepted_at' => null,
            ]);
        }
    }

    private function createWorkspaceWithSeatLimit(int $limit): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        PlanEntitlement::query()
            ->where('plan_id', $growthPlan->getKey())
            ->where('feature_key', 'workspace_members')
            ->firstOrFail()
            ->forceFill(['value' => ['limit' => $limit]])
            ->save();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای ظرفیت اعضا'],
            ['name' => 'سازمان ظرفیت اعضا', 'business_type' => 'retail'],
        );

        return [$owner, $tenant, $workspace];
    }
}
