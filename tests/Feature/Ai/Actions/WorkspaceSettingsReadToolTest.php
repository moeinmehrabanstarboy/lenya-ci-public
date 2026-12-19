<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkspaceSettingsReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_workspace_manager_can_read_minimized_settings_summary(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $context = $this->trustedContext($owner, $tenant, $workspace);

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertContains('workspace.settings.summary.read', $keys);

        $result = $registry->preview('workspace.settings.summary.read', [], $context);

        $this->assertSame((string) $workspace->name, $result['workspace_name']);
        $this->assertSame((string) $workspace->slug, $result['workspace_slug']);
        $this->assertSame((string) $workspace->type, $result['workspace_type']);
        $this->assertTrue($result['can_archive']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        foreach (['tenant_id', 'workspace_id', 'organization_id', 'tax_id', 'registration_number', 'email', 'phone', 'address'] as $sensitive) {
            $this->assertStringNotContainsString($sensitive, $encoded);
        }
        $this->assertArrayNotHasKey('id', $result);
    }

    public function test_regular_workspace_member_cannot_discover_or_read_settings(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $member = User::factory()->create(['name' => 'عضو عادی']);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $context = $this->trustedContext($member, $tenant, $workspace);

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertNotContains('workspace.settings.summary.read', $keys);

        try {
            $registry->preview('workspace.settings.summary.read', [], $context);
            $this->fail('A regular Workspace member must not read manager-only settings.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_mismatched_active_workspace_context_fails_closed(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری دیگر', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان دیگر', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $context = $this->trustedContext($owner, $tenant, $otherWorkspace);

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertNotContains('workspace.settings.summary.read', $keys);

        try {
            $registry->preview('workspace.settings.summary.read', [], $context);
            $this->fail('A context for another Workspace must not be trusted.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create(['name' => 'مدیر فضای کاری']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $growthPlanId = Plan::query()->where('code', 'growth')->value('id');
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlanId]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری تنظیمات', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان تنظیمات', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        return [$owner, $tenant, $workspace];
    }

    private function trustedContext(User $user, $tenant, $workspace): array
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Workspace settings read test',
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
