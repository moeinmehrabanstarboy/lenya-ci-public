<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\AiConversation;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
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

    public function test_workspace_owner_can_read_minimized_settings_summary(): void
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

    public function test_workspace_manager_can_read_privacy_filtered_organization_summary(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $context = $this->trustedContext($owner, $tenant, $workspace);

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');

        $this->assertContains('workspace.organization.summary.read', $keys);

        $result = $registry->preview('workspace.organization.summary.read', [], $context);
        $organization = $workspace->organization()->firstOrFail();

        $this->assertSame((string) $organization->name, $result['organization_name']);
        $this->assertSame((string) $organization->business_type, $result['business_type']);
        $this->assertSame((string) $organization->country_code, $result['country_code']);
        $this->assertSame((string) $organization->timezone, $result['timezone']);
        $this->assertSame((string) $organization->currency, $result['currency']);
        $this->assertSame((string) $organization->status, $result['status']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        foreach ([
            (string) $organization->registration_number,
            (string) $organization->tax_id,
            'legal_name',
            'registration_number',
            'tax_id',
            'email',
            'phone',
            'website',
            'address',
            'postal_code',
            'tenant_id',
            'workspace_id',
        ] as $sensitive) {
            if ($sensitive !== '') {
                $this->assertStringNotContainsString($sensitive, $encoded);
            }
        }
    }

    public function test_regular_member_cannot_discover_organization_summary(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $context = $this->trustedContext($member, $tenant, $workspace);

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');

        $this->assertNotContains('workspace.organization.summary.read', $keys);
    }

    public function test_workspace_name_update_requires_explicit_approval_and_audit_service(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $context = $this->trustedContext($owner, $tenant, $workspace);
        $lifecycle = app(ActionLifecycleService::class);
        $originalSlug = (string) $workspace->slug;

        $action = $lifecycle->createPreview(
            'workspace.settings.name.update',
            ['new_name' => 'نام تازه فضای کاری'],
            'workspace-settings-name-update-0001',
            $context,
        );

        $this->assertSame('pending_approval', $action->status);
        $this->assertSame((string) $workspace->name, $action->preview['workspace_name']);
        $this->assertSame('نام تازه فضای کاری', $action->preview['proposed_name']);

        $approved = $lifecycle->approve(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );
        $this->assertSame('approved', $approved->status);

        $completed = $lifecycle->execute(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );

        $freshWorkspace = $workspace->fresh();
        $this->assertSame('completed', $completed->status);
        $this->assertSame('نام تازه فضای کاری', $freshWorkspace->name);
        $this->assertNotSame($originalSlug, $freshWorkspace->slug);
    }

    public function test_workspace_name_update_returns_to_approval_when_workspace_changes_after_preview(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $context = $this->trustedContext($owner, $tenant, $workspace);
        $lifecycle = app(ActionLifecycleService::class);

        $action = $lifecycle->createPreview(
            'workspace.settings.name.update',
            ['new_name' => 'نام پیشنهادی'],
            'workspace-settings-name-update-0002',
            $context,
        );
        $lifecycle->approve(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );

        Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->update(['name' => 'نام تغییرکرده همزمان']);

        $result = $lifecycle->execute(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );

        $this->assertSame('pending_approval', $result->status);
        $this->assertNull($result->approved_snapshot_hash);
        $this->assertSame('نام تغییرکرده همزمان', $workspace->fresh()->name);
    }

    public function test_organization_name_update_requires_explicit_approval_and_records_audit(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $context = $this->trustedContext($owner, $tenant, $workspace);
        $organization = $workspace->organization()->firstOrFail();
        $lifecycle = app(ActionLifecycleService::class);

        $action = $lifecycle->createPreview(
            'workspace.organization.name.update',
            ['new_name' => 'نام نمایشی تازه سازمان'],
            'workspace-organization-name-update-0001',
            $context,
        );

        $this->assertSame('pending_approval', $action->status);
        $this->assertSame((string) $organization->name, $action->preview['current_name']);
        $this->assertSame('نام نمایشی تازه سازمان', $action->preview['proposed_name']);

        $approved = $lifecycle->approve(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );
        $this->assertSame('approved', $approved->status);

        $completed = $lifecycle->execute(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completed->status);
        $this->assertSame(
            'نام نمایشی تازه سازمان',
            $organization->fresh()->name,
        );
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.organization.updated',
            'subject_id' => $organization->getKey(),
        ]);
    }

    public function test_organization_name_update_requires_fresh_approval_after_concurrent_change(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $context = $this->trustedContext($owner, $tenant, $workspace);
        $organization = $workspace->organization()->firstOrFail();
        $lifecycle = app(ActionLifecycleService::class);

        $action = $lifecycle->createPreview(
            'workspace.organization.name.update',
            ['new_name' => 'نام پیشنهادی'],
            'workspace-organization-name-update-0002',
            $context,
        );
        $lifecycle->approve(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );

        Organization::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['name' => 'نام تغییرکرده همزمان']);

        $result = $lifecycle->execute(
            (string) $action->public_id,
            (string) $action->snapshot_hash,
            $context,
        );

        $this->assertSame('pending_approval', $result->status);
        $this->assertNull($result->approved_snapshot_hash);
        $this->assertSame('نام تغییرکرده همزمان', $organization->fresh()->name);
    }

    public function test_manager_can_read_sanitized_ai_configuration_without_endpoints_or_secrets(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $context = $this->trustedContext($owner, $tenant, $workspace);

        config([
            'ai.runtime.driver' => 'ollama',
            'ai.runtime.model' => 'qwen3.5:4b',
            'ai.runtime.model_discovery' => true,
            'ai.runtime.max_tokens' => 2048,
            'ai.runtime.context_tokens' => 16384,
            'ai_voice.asr_endpoint' => 'http://127.0.0.1:8090/asr/private-endpoint',
            'ai_voice.tts_endpoint' => 'http://127.0.0.1:8090/tts/private-endpoint',
            'ai_voice.stream_secret' => 'private-live-voice-secret-value-at-least-32-chars',
            'ai.document.sandbox_required' => true,
        ]);

        $registry = app(ToolRegistry::class);
        $keys = array_column($registry->availableTo($context), 'key');
        $this->assertContains('workspace.ai.configuration.read', $keys);

        $result = $registry->preview('workspace.ai.configuration.read', [], $context);

        $this->assertSame('ollama', $result['runtime_driver']);
        $this->assertSame('configured', $result['model_selection']);
        $this->assertSame('qwen3.5:4b', $result['model_name']);
        $this->assertTrue($result['model_discovery_enabled']);
        $this->assertSame(2048, $result['max_output_tokens']);
        $this->assertSame(16384, $result['context_tokens']);
        $this->assertTrue($result['voice_asr_configured']);
        $this->assertTrue($result['voice_tts_configured']);
        $this->assertTrue($result['live_voice_configured']);
        $this->assertTrue($result['document_sandbox_required']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        foreach ([
            '127.0.0.1',
            '8090',
            'private-endpoint',
            'private-live-voice-secret-value',
            'AI_VOICE_STREAM_SECRET',
            'base_url',
            'hostname',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }

        try {
            $registry->execute('workspace.ai.configuration.read', [], $context);
            $this->fail('The AI configuration diagnostic must remain read-only.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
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
        $this->assertNotContains('workspace.settings.name.update', $keys);
        $this->assertNotContains('workspace.organization.summary.read', $keys);
        $this->assertNotContains('workspace.organization.name.update', $keys);
        $this->assertNotContains('workspace.ai.configuration.read', $keys);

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
