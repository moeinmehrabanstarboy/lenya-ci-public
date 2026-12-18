<?php

namespace Tests\\Feature\\Ai\\Actions;

use App\\Ai\\Actions\\ActionsServiceProvider;
use App\\Ai\\Actions\\ToolRegistry;
use App\\Models\\AiConversation;
use App\\Models\\Plan;
use App\\Models\\User;
use App\\Services\\Tenancy\\ProvisionPersonalTenant;
use App\\Services\\Workspaces\\CreateBusinessWorkspace;
use App\\Support\\Tenancy\\CurrentTenant;
use App\\Support\\Workspaces\\CurrentWorkspace;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Str;
use Tests\\TestCase;

final class WorkspaceMemberDirectoryReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_member_directory_returns_only_names_roles_and_active_status(): void
    {
        $owner = User::factory()->create(['name' => 'مدیر فضای کاری', 'email' => 'owner@example.test']);
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری اعضا', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان اعضا', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $member = User::factory()->create(['name' => 'عضو آزمایشی', 'email' => 'private-member@example.test']);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Workspace member directory test',
        ]);
        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
        ];

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');
        $this->assertContains('workspace.members.directory.read', $keys);

        $result = $registry->preview('workspace.members.directory.read', [], $context);
        $this->assertSame(2, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertCount(2, $result['members']);
        $this->assertEqualsCanonicalizing(['مدیر فضای کاری', 'عضو آزمایشی'], array_column($result['members'], 'name'));
        $this->assertEqualsCanonicalizing(['owner', 'member'], array_column($result['members'], 'role'));
        $this->assertEqualsCanonicalizing(['active', 'active'], array_column($result['members'], 'status'));

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['owner@example.test', 'private-member@example.test', 'email', 'phone', 'permissions'] as $sensitiveField) {
            $this->assertStringNotContainsString($sensitiveField, $encoded);
        }
    }
}
