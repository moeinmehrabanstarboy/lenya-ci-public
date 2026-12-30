<?php

namespace Tests\Feature\Audit;

use App\Models\AuditEvent;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Invitations\DeclineWorkspaceInvitation;
use App\Services\Invitations\RevokeWorkspaceInvitation;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use LogicException;
use Tests\TestCase;

class WorkspaceAccessAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_add_update_and_remove_are_recorded_with_before_and_after_state(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);

        $service = app(ManageWorkspaceMembers::class);
        $service->add($workspace, $tenant, $owner, $member->email, 'member');
        $service->update($workspace, $tenant, $owner, $member, 'manager', 'inactive');
        $service->remove($workspace, $tenant, $owner, $member);

        $events = AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('id')
            ->get();

        $this->assertSame([
            'workspace.member.added',
            'workspace.member.updated',
            'workspace.member.removed',
        ], $events->pluck('event_key')->all());

        $updated = $events->get(1);
        $this->assertSame(
            ['role' => 'member', 'status' => 'active'],
            $updated->metadata['before'],
        );
        $this->assertSame(
            ['role' => 'manager', 'status' => 'inactive'],
            $updated->metadata['after'],
        );

        $removed = $events->get(2);
        $this->assertSame($member->getKey(), $removed->subject_id);
        $this->assertSame('manager', $removed->metadata['role']);
        $this->assertSame('inactive', $removed->metadata['status']);
    }

    public function test_invitation_create_accept_and_revoke_are_recorded_without_token_material(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'New.Member@example.com',
            'manager',
        );

        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));
        $createdEvent = AuditEvent::query()
            ->where('event_key', 'workspace.invitation.created')
            ->firstOrFail();

        $encodedMetadata = json_encode($createdEvent->metadata);
        $this->assertStringNotContainsString($token, $encodedMetadata);
        $this->assertStringNotContainsString($created['invitation']->token_hash, $encodedMetadata);
        $this->assertSame('n***@example.com', $createdEvent->metadata['email']);

        $invitee = User::factory()->create(['email' => 'new.member@example.com']);
        app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);

        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'workspace.invitation.accepted',
            'actor_user_id' => $invitee->getKey(),
            'subject_id' => $created['invitation']->getKey(),
        ]);

        $second = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'another.member@example.com',
            'member',
        );

        app(RevokeWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $second['invitation'],
        );

        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'workspace.invitation.revoked',
            'actor_user_id' => $owner->getKey(),
            'subject_id' => $second['invitation']->getKey(),
        ]);
    }

    public function test_audit_queries_are_tenant_scoped_and_events_cannot_be_changed_through_the_model(): void
    {
        [$ownerA, $tenantA, $workspaceA] = $this->createWorkspace();
        app(RecordAuditEvent::class)->execute(
            $tenantA,
            $workspaceA,
            $ownerA,
            'workspace.member.added',
            (int) $ownerA->getKey(),
            ['role' => 'owner', 'status' => 'active'],
        );

        [$ownerB, $tenantB, $workspaceB] = $this->createWorkspace();
        app(RecordAuditEvent::class)->execute(
            $tenantB,
            $workspaceB,
            $ownerB,
            'workspace.member.added',
            (int) $ownerB->getKey(),
            ['role' => 'owner', 'status' => 'active'],
        );

        app(CurrentTenant::class)->set($tenantA);

        $visibleEvents = AuditEvent::query()->get();

        $this->assertCount(1, $visibleEvents);
        $this->assertSame($workspaceA->getKey(), $visibleEvents->first()->workspace_id);

        $event = $visibleEvents->first();
        $this->expectException(LogicException::class);
        $event->update(['event_key' => 'tampered']);
    }

    public function test_audit_events_cannot_be_updated_or_deleted_through_query_builder(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $actor = User::factory()->create();
        $tenant->users()->attach($actor->getKey(), ['role' => 'member']);

        app(RecordAuditEvent::class)->execute(
            $tenant,
            $workspace,
            $actor,
            'workspace.member.added',
            (int) $owner->getKey(),
            ['role' => 'member', 'status' => 'active'],
        );

        $eventId = (int) DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'workspace.member.added')
            ->value('id');

        try {
            DB::table('audit_events')
                ->where('id', $eventId)
                ->update(['event_key' => 'tampered']);
            $this->fail('A direct query-builder update must not mutate audit history.');
        } catch (QueryException) {
            $this->assertDatabaseHas('audit_events', [
                'id' => $eventId,
                'event_key' => 'workspace.member.added',
            ]);
        }

        try {
            DB::table('audit_events')
                ->where('id', $eventId)
                ->delete();
            $this->fail('A direct query-builder delete must not remove audit history.');
        } catch (QueryException) {
            $this->assertDatabaseHas('audit_events', [
                'id' => $eventId,
                'event_key' => 'workspace.member.added',
            ]);
        }

        // Remove the tenant membership first because tenant_user intentionally
        // restricts deleting users that still belong to a tenant. The audit actor
        // foreign key may then anonymize the actor reference while preserving the event.
        $tenant->users()->detach($actor->getKey());
        DB::table('users')->where('id', $actor->getKey())->delete();

        $this->assertDatabaseHas('audit_events', [
            'id' => $eventId,
            'actor_user_id' => null,
            'event_key' => 'workspace.member.added',
        ]);
    }

    public function test_standalone_audit_writer_checks_actor_inside_a_transaction(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $accountLookupTransactionLevel = null;

        DB::listen(static function (QueryExecuted $query) use (&$accountLookupTransactionLevel): void {
            $sql = strtolower($query->sql);

            if (
                str_contains($sql, 'users')
                && str_contains($sql, 'disabled_at')
                && str_contains($sql, 'email')
            ) {
                $accountLookupTransactionLevel = DB::transactionLevel();
            }
        });

        app(RecordAuditEvent::class)->execute(
            $tenant,
            $workspace,
            $owner,
            'workspace.member.added',
            (int) $owner->getKey(),
            ['role' => 'owner', 'status' => 'active'],
        );

        $this->assertNotNull($accountLookupTransactionLevel);
        $this->assertGreaterThan(0, $accountLookupTransactionLevel);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'actor_user_id' => $owner->getKey(),
            'event_key' => 'workspace.member.added',
        ]);
    }

    public function test_audit_writer_rechecks_disabled_actor_from_the_database(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        app(CurrentTenant::class)->set($tenant);

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertNull($owner->disabled_at, 'The fixture intentionally retains a stale audit actor.');
        $this->expectException(AuthorizationException::class);

        app(RecordAuditEvent::class)->execute(
            $tenant,
            $workspace,
            $owner,
            'workspace.member.added',
            (int) $owner->getKey(),
            ['role' => 'owner', 'status' => 'active'],
        );
    }

    public function test_audit_writer_requires_active_tenant_membership_with_active_workspace_membership(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'status' => 'active',
        ]);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);

        app(RecordAuditEvent::class)->execute(
            $tenant,
            $workspace,
            $owner,
            'workspace.member.added',
            (int) $owner->getKey(),
            ['role' => 'owner', 'status' => 'active'],
        );
    }

    public function test_audit_writer_preserves_the_unjoined_recipient_invitation_decline_exception(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'decline.member@example.test',
            'member',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));
        $invitee = User::factory()->create(['email' => 'decline.member@example.test']);

        $this->assertDatabaseMissing('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $invitee->getKey(),
        ]);

        app(DeclineWorkspaceInvitation::class)->execute($token, $invitee);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.invitation.declined',
            'actor_user_id' => $invitee->getKey(),
            'subject_id' => $created['invitation']->getKey(),
        ]);
    }

    public function test_audit_writer_rejects_a_workspace_from_another_tenant(): void
    {
        [$ownerA, $tenantA, $workspaceA] = $this->createWorkspace();
        [$ownerB, $tenantB] = $this->createWorkspace();

        $this->expectException(AuthorizationException::class);
        app(RecordAuditEvent::class)->execute(
            $tenantB,
            $workspaceA,
            $ownerB,
            'workspace.member.added',
            (int) $ownerB->getKey(),
            ['role' => 'owner', 'status' => 'active'],
        );
    }

    public function test_subscription_audit_is_limited_to_its_tenant_personal_workspace(): void
    {
        [$ownerA, $tenantA, $businessWorkspaceA] = $this->createWorkspace();
        [$ownerB, $tenantB] = $this->createWorkspace();

        app(CurrentTenant::class)->set($tenantA);
        $personalWorkspaceA = Workspace::query()
            ->where('tenant_id', $tenantA->getKey())
            ->where('type', 'personal')
            ->firstOrFail();
        $subscriptionAId = (int) DB::table('subscriptions')
            ->where('tenant_id', $tenantA->getKey())
            ->value('id');
        $subscriptionBId = (int) DB::table('subscriptions')
            ->where('tenant_id', $tenantB->getKey())
            ->value('id');

        try {
            app(RecordAuditEvent::class)->execute(
                $tenantA,
                $businessWorkspaceA,
                $ownerA,
                'subscription.plan_changed',
                $subscriptionAId,
                [
                    'from_plan' => 'personal',
                    'to_plan' => 'growth',
                    'change_type' => 'upgrade',
                    'existing_business_workspaces' => 1,
                    'over_quota_business_workspaces' => 0,
                ],
            );
            $this->fail('Subscription audit events must use the personal workspace.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('audit_events', [
                'event_key' => 'subscription.plan_changed',
                'subject_id' => $subscriptionAId,
                'workspace_id' => $businessWorkspaceA->getKey(),
            ]);
        }

        $this->expectException(AuthorizationException::class);
        app(RecordAuditEvent::class)->execute(
            $tenantA,
            $personalWorkspaceA,
            $ownerA,
            'subscription.plan_changed',
            $subscriptionBId,
            [
                'from_plan' => 'personal',
                'to_plan' => 'growth',
                'change_type' => 'upgrade',
                'existing_business_workspaces' => 1,
                'over_quota_business_workspaces' => 0,
            ],
        );
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای آزمایشی'],
            [
                'name' => 'سازمان آزمایشی',
                'business_type' => 'retail',
            ],
        );

        return [$owner, $tenant, $workspace];
    }
}
