<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Integrations\WebhookService;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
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

        app(\App\Support\Tenancy\CurrentTenant::class)->set($tenant);
        Bus::fake();
        $endpointId = (int) DB::table('api_webhook_endpoints')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'Endpoint آرشیو',
            'url' => 'https://trusted.example.test/events',
            'signing_secret_encrypted' => Crypt::encryptString('archive-webhook-signing-secret'),
            'events' => json_encode(['sale.posted'], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'max_attempts' => 6,
            'timeout_seconds' => 10,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(WebhookService::class)->queueEvent(
            (int) $workspace->getKey(),
            $owner,
            'sale.posted',
            91001,
            ['sale_id' => 91001],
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
        $this->assertDatabaseHas('api_webhook_endpoints', [
            'id' => $endpointId,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('api_webhook_deliveries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'status' => 'failed',
            'next_attempt_at' => null,
            'sending_at' => null,
        ]);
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

    public function test_disabled_workspace_owner_cannot_restore_archived_workspace_through_service(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $workspace->forceFill(['archived_at' => now()])->save();

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);
        app(\App\Support\Tenancy\CurrentTenant::class)->set($tenant);

        try {
            app(\App\Services\Workspaces\RestoreBusinessWorkspace::class)->execute($workspace, $owner);
            $this->fail('A disabled account must not restore an archived Workspace.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseHas('workspaces', [
                'id' => $workspace->getKey(),
                'archived_at' => $workspace->archived_at,
            ]);
        }
    }

    public function test_owner_with_suspended_tenant_membership_cannot_restore_archived_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $workspace->forceFill(['archived_at' => now()])->save();

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);
        app(\App\Support\Tenancy\CurrentTenant::class)->set($tenant);

        try {
            app(\App\Services\Workspaces\RestoreBusinessWorkspace::class)->execute($workspace, $owner);
            $this->fail('A suspended Tenant owner must not restore an archived Workspace.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseHas('workspaces', [
                'id' => $workspace->getKey(),
                'archived_at' => $workspace->archived_at,
            ]);
        }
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
