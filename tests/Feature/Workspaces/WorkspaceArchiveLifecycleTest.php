<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\ArchiveBusinessWorkspace;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\RestoreBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspaceArchiveLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_archive_workspace_without_deleting_business_or_financial_data_and_revokes_pending_invitations(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق محفوظ پس از بایگانی',
            'type' => 'cash',
            'currency' => 'EUR',
        ]);

        $createdInvitation = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'archive-invite@example.com',
            'member',
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.archive', $workspace))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->assertNotNull($workspace->fresh()->archived_at);
        $this->assertDatabaseHas('organizations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
        $this->assertDatabaseHas('branches', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'شعبه حفظ‌شده',
            'code' => 'BR-01',
        ]);
        $this->assertDatabaseHas('financial_accounts', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'صندوق محفوظ پس از بایگانی',
        ]);
        $this->assertNotNull($createdInvitation['invitation']->fresh()->revoked_at);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.archived',
            'subject_type' => 'workspace',
            'subject_id' => $workspace->getKey(),
            'actor_user_id' => $owner->getKey(),
        ]);

        $this->get(route('workspaces.settings.edit', $workspace))
            ->assertNotFound();

        $this->get(route('workspaces.financial-accounts.index', $workspace))
            ->assertNotFound();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.workspaces', function ($workspaces) use ($workspace): bool {
                    return ! collect($workspaces)->contains(
                        fn (array $item): bool => (int) $item['id'] === (int) $workspace->getKey(),
                    );
                })
                ->where('tenancy.archivedWorkspaces', function ($workspaces) use ($workspace): bool {
                    $archived = collect($workspaces)->firstWhere('id', $workspace->getKey());

                    return $archived !== null
                        && $archived['isArchived'] === true
                        && $archived['isReadOnly'] === true
                        && $archived['canRestore'] === true;
                }),
            );
    }

    public function test_disabled_workspace_owner_cannot_archive_workspace_through_the_service(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        app(CurrentTenant::class)->set($tenant);

        try {
            app(ArchiveBusinessWorkspace::class)->execute($workspace, $owner);
            $this->fail('A disabled owner must not archive a Workspace.');
        } catch (AuthorizationException) {
            $this->assertNull($workspace->fresh()->archived_at);
            $this->assertDatabaseMissing('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'workspace.archived',
            ]);
        }
    }

    public function test_inactive_tenant_owner_cannot_archive_workspace_through_the_service(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        app(CurrentTenant::class)->set($tenant);

        try {
            app(ArchiveBusinessWorkspace::class)->execute($workspace, $owner);
            $this->fail('An inactive Tenant owner must not archive a Workspace.');
        } catch (AuthorizationException) {
            $this->assertNull($workspace->fresh()->archived_at);
            $this->assertDatabaseMissing('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'workspace.archived',
            ]);
        }
    }

    public function test_only_workspace_owner_can_archive_or_restore_workspace(): void
    {
        [$owner, $tenant, $workspace, $admin] = $this->createBusinessWorkspaceWithAdmin();

        $this->actingAs($admin)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.archive', $workspace))
            ->assertForbidden();

        $this->assertNull($workspace->fresh()->archived_at);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.archive', $workspace))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.restore', $workspace))
            ->assertForbidden();

        $this->assertNotNull($workspace->fresh()->archived_at);

        $this->actingAs($admin)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.workspaces', function ($workspaces) use ($workspace): bool {
                    return ! collect($workspaces)->contains(
                        fn (array $item): bool => (int) $item['id'] === (int) $workspace->getKey(),
                    );
                })
                ->where('tenancy.archivedWorkspaces', function ($workspaces) use ($workspace): bool {
                    return ! collect($workspaces)->contains(
                        fn (array $item): bool => (int) $item['id'] === (int) $workspace->getKey(),
                    );
                }),
            );
    }

    public function test_owner_can_restore_archived_workspace_when_plan_quota_allows_it(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.archive', $workspace))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.restore', $workspace))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->assertNull($workspace->fresh()->archived_at);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.restored',
            'subject_type' => 'workspace',
            'subject_id' => $workspace->getKey(),
            'actor_user_id' => $owner->getKey(),
        ]);
    }

    public function test_suspended_tenant_owner_cannot_restore_an_archived_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.archive', $workspace))
            ->assertRedirect(route('dashboard'));

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        // Simulate a stale in-request Tenant context: the restore service must
        // re-check the persisted Tenant membership under lock.
        app(CurrentTenant::class)->set($tenant);

        try {
            app(RestoreBusinessWorkspace::class)->execute($workspace, $owner);
            $this->fail('A suspended Tenant owner must not restore a Workspace.');
        } catch (AuthorizationException) {
            $this->assertNotNull($workspace->fresh()->archived_at);
            $this->assertDatabaseMissing('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'workspace.restored',
            ]);
        }
    }

    public function test_disabled_owner_cannot_restore_an_archived_workspace_through_the_service(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.archive', $workspace))
            ->assertRedirect(route('dashboard'));

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        app(CurrentTenant::class)->set($tenant);

        try {
            app(RestoreBusinessWorkspace::class)->execute($workspace, $owner);
            $this->fail('A disabled owner must not restore a Workspace.');
        } catch (AuthorizationException) {
            $this->assertNotNull($workspace->fresh()->archived_at);
            $this->assertDatabaseMissing('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'workspace.restored',
            ]);
        }
    }

    public function test_archived_workspace_cannot_be_restored_when_the_current_plan_has_no_business_workspace_quota(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $subscription = $tenant->subscription()->firstOrFail();
        $growthPlanId = (int) $subscription->plan_id;

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.archive', $workspace))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $personalPlan = Plan::query()->where('code', 'personal')->firstOrFail();
        app(CurrentTenant::class)->set($tenant);
        $subscription->update(['plan_id' => $personalPlan->getKey()]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('dashboard'))
            ->post(route('workspaces.restore', $workspace))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('plan');

        app(CurrentTenant::class)->set($tenant);
        $this->assertNotNull($workspace->fresh()->archived_at);
        $this->assertDatabaseMissing('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.restored',
            'subject_type' => 'workspace',
            'subject_id' => $workspace->getKey(),
        ]);

        // The archive remains recoverable after the plan has sufficient capacity again.
        $subscription->fresh()->update(['plan_id' => $growthPlanId]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.restore', $workspace))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);
        $this->assertNull($workspace->fresh()->archived_at);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.restored',
            'subject_type' => 'workspace',
            'subject_id' => $workspace->getKey(),
            'actor_user_id' => $owner->getKey(),
        ]);
    }

    public function test_archived_workspace_invitation_cannot_be_accepted(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $invitee = User::factory()->create(['email' => 'archived-invitee@example.com']);

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $invitee->email,
            'member',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.archive', $workspace))
            ->assertRedirect(route('dashboard'));

        $this->assertNotNull($created['invitation']->fresh()->revoked_at);

        try {
            app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);
            $this->fail('A revoked invitation for an archived workspace must not be accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('invitation', $exception->errors());
        }

        $this->assertDatabaseMissing('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $invitee->getKey(),
        ]);
    }

    private function createBusinessWorkspaceWithAdmin(): array
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $admin = User::factory()->create(['email' => 'archive-admin@example.com']);
        $tenant->users()->attach($admin->getKey(), ['role' => 'member']);
        $workspace->users()->attach($admin->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $admin];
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
            ['name' => 'فضای بایگانی'],
            [
                'name' => 'سازمان بایگانی',
                'business_type' => 'retail',
            ],
        );

        app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه حفظ‌شده',
            'code' => 'ARCHIVE-BRANCH',
            'is_main' => true,
        ]);

        return [$owner, $tenant, $workspace];
    }
}
