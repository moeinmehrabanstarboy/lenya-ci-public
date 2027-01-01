<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkspaceOwnershipTransferSummaryReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_active_workspace_owner_can_read_aggregate_transfer_counts_without_party_details(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $recipient = User::factory()->create(['email' => 'recipient.private@example.test']);
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای انتقال دیگر', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان انتقال دیگر', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $this->createTransfer($tenant->getKey(), $workspace->getKey(), $owner->getKey(), $recipient->getKey(), 'pending');
        $this->createTransfer($tenant->getKey(), $workspace->getKey(), $owner->getKey(), $recipient->getKey(), 'expiring');
        $this->createTransfer($tenant->getKey(), $workspace->getKey(), $owner->getKey(), $recipient->getKey(), 'accepted');
        $this->createTransfer($tenant->getKey(), $workspace->getKey(), $owner->getKey(), $recipient->getKey(), 'declined');
        $this->createTransfer($tenant->getKey(), $workspace->getKey(), $owner->getKey(), $recipient->getKey(), 'cancelled');
        $this->createTransfer($tenant->getKey(), $workspace->getKey(), $owner->getKey(), $recipient->getKey(), 'expired');
        $this->createTransfer($tenant->getKey(), $workspace->getKey(), $owner->getKey(), $recipient->getKey(), 'stale_pending');
        $this->createTransfer($tenant->getKey(), $otherWorkspace->getKey(), $owner->getKey(), $recipient->getKey(), 'pending');

        $context = $this->trustedContext($owner, $tenant, $workspace);
        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertContains('workspace.ownership.transfers.summary.read', $keys);

        $result = $registry->preview('workspace.ownership.transfers.summary.read', [], $context);

        $this->assertSame((string) $workspace->name, $result['workspace_name']);
        $this->assertSame(7, $result['total']);
        $this->assertSame(2, $result['pending']);
        $this->assertSame(1, $result['pending_expiring_24h']);
        $this->assertSame(1, $result['accepted']);
        $this->assertSame(1, $result['declined']);
        $this->assertSame(1, $result['cancelled']);
        $this->assertSame(2, $result['expired']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'recipient.private@example.test',
            'from_user_id',
            'to_user_id',
            'transfer_id',
            'workspace_id',
            'tenant_id',
            'recipient',
            'sender',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
    }

    public function test_workspace_admin_cannot_discover_or_read_owner_only_transfer_summary(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $admin = User::factory()->create(['email' => 'admin@example.test']);
        $tenant->users()->attach($admin->getKey(), ['role' => 'member']);
        $workspace->users()->attach($admin->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);

        $context = $this->trustedContext($admin, $tenant, $workspace);
        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertNotContains('workspace.ownership.transfers.summary.read', $keys);

        try {
            $registry->preview('workspace.ownership.transfers.summary.read', [], $context);
            $this->fail('A Workspace admin must not read owner-only ownership transfer state.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_mismatched_active_workspace_context_fails_closed(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای هدف دیگر', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان هدف دیگر', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $context = $this->trustedContext($owner, $tenant, $otherWorkspace);
        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');

        $this->assertNotContains('workspace.ownership.transfers.summary.read', $keys);
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create(['name' => 'مالک انتقال']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری انتقال', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان انتقال', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        return [$owner, $tenant, $workspace];
    }

    private function createTransfer(
        int $tenantId,
        int $workspaceId,
        int $fromUserId,
        int $toUserId,
        string $state,
    ): WorkspaceOwnershipTransfer {
        $now = now();
        $attributes = [
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
            'status' => 'pending',
            'expires_at' => $now->copy()->addDays(2),
        ];

        match ($state) {
            'pending' => null,
            'expiring' => $attributes['expires_at'] = $now->copy()->addHours(12),
            'accepted' => [$attributes['status'] = 'accepted', $attributes['accepted_at'] = $now],
            'declined' => [$attributes['status'] = 'declined', $attributes['declined_at'] = $now],
            'cancelled' => [$attributes['status'] = 'cancelled', $attributes['cancelled_at'] = $now],
            'expired' => [$attributes['status'] = 'expired', $attributes['expired_at'] = $now],
            'stale_pending' => $attributes['expires_at'] = $now->copy()->subMinute(),
            default => throw new \InvalidArgumentException('Unsupported ownership transfer fixture state.'),
        };

        return WorkspaceOwnershipTransfer::withoutGlobalScopes()->create($attributes);
    }

    private function trustedContext(User $user, $tenant, $workspace): array
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Workspace ownership transfer summary test',
        ]);

        return [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $user->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $user,
            'tenant' => $tenant,
            'workspace' => $workspace,
        ];
    }
}
