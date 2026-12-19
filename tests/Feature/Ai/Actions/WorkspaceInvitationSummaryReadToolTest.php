<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\WorkspaceInvitationNotification;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Invitations\DeclineWorkspaceInvitation;
use App\Services\Invitations\RevokeWorkspaceInvitation;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkspaceInvitationSummaryReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_workspace_manager_can_read_invitation_counts_without_recipient_or_token_data(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای دعوت مستقل', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان دعوت مستقل', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $this->createInvitation($owner, $tenant, $workspace, 'pending.invitee@example.test');
        $expiring = $this->createInvitation($owner, $tenant, $workspace, 'soon.invitee@example.test');
        $expiring['invitation']->forceFill(['expires_at' => now()->addHours(12)])->save();

        $this->createInvitation($owner, $tenant, $otherWorkspace, 'other.workspace@example.test');

        $accepted = $this->createInvitation($owner, $tenant, $workspace, 'accepted.invitee@example.test');
        $acceptedUser = User::factory()->create(['email' => 'accepted.invitee@example.test']);
        app(AcceptWorkspaceInvitation::class)->execute(
            $this->token($accepted['acceptanceUrl']),
            $acceptedUser,
        );

        $revoked = $this->createInvitation($owner, $tenant, $workspace, 'revoked.invitee@example.test');
        app(RevokeWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $revoked['invitation'],
        );

        $declined = $this->createInvitation($owner, $tenant, $workspace, 'declined.invitee@example.test');
        $declinedUser = User::factory()->create(['email' => 'declined.invitee@example.test']);
        app(DeclineWorkspaceInvitation::class)->execute(
            $this->token($declined['acceptanceUrl']),
            $declinedUser,
        );

        $expired = $this->createInvitation($owner, $tenant, $workspace, 'expired.invitee@example.test');
        $expired['invitation']->forceFill(['expires_at' => now()->subMinute()])->save();

        $context = $this->trustedContext($owner, $tenant, $workspace);
        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertContains('workspace.invitations.summary.read', $keys);

        $result = $registry->preview('workspace.invitations.summary.read', [], $context);

        $this->assertSame((string) $workspace->name, $result['workspace_name']);
        $this->assertSame(6, $result['total']);
        $this->assertSame(2, $result['pending']);
        $this->assertSame(1, $result['pending_expiring_24h']);
        $this->assertSame(1, $result['accepted']);
        $this->assertSame(1, $result['revoked']);
        $this->assertSame(1, $result['declined']);
        $this->assertSame(1, $result['expired']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'email',
            'pending.invitee@example.test',
            'accepted.invitee@example.test',
            'revoked.invitee@example.test',
            'declined.invitee@example.test',
            'expired.invitee@example.test',
            'token_hash',
            'invited_by',
            'accepted_by',
            'acceptanceUrl',
            'workspace_id',
            'tenant_id',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
    }

    public function test_member_without_members_view_cannot_discover_or_read_invitation_summary(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $member = User::factory()->create(['name' => 'عضو بدون مجوز مشاهده اعضا']);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $context = $this->trustedContext($member, $tenant, $workspace);

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertNotContains('workspace.invitations.summary.read', $keys);

        try {
            $registry->preview('workspace.invitations.summary.read', [], $context);
            $this->fail('A member without members.view must not read invitation metadata.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_mismatched_active_workspace_context_fails_closed(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری دعوت دیگر', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان دعوت دیگر', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $context = $this->trustedContext($owner, $tenant, $otherWorkspace);
        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');

        $this->assertNotContains('workspace.invitations.summary.read', $keys);
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create(['name' => 'مالک فضای کاری']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری دعوت‌ها', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان دعوت‌ها', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        return [$owner, $tenant, $workspace];
    }

    private function createInvitation(User $owner, $tenant, $workspace, string $email): array
    {
        return app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $email,
            'member',
        );
    }

    private function token(string $acceptanceUrl): string
    {
        return basename(parse_url($acceptanceUrl, PHP_URL_PATH));
    }

    private function trustedContext(User $user, $tenant, $workspace): array
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Workspace invitation summary test',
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
