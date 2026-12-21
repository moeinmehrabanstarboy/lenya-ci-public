<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Models\AiActionRun;
use App\Ai\Actions\ToolRegistry;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\PlatformIntelligenceEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\FakeAiRuntime;
use Tests\TestCase;

class ActionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_write_tool_requires_explicit_approval_and_executes_idempotently(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $owner->forceFill(['intelligence_analytics_consent_at' => now()])->save();
        $actions = app(ActionLifecycleService::class);
        $arguments = [
            'name' => 'شعبه هوشمند',
            'city' => 'تهران',
        ];

        $preview = $actions->createPreview(
            'workspace.branch.create',
            $arguments,
            'action-idempotency-0001',
            $context,
        );

        $duplicatePreview = $actions->createPreview(
            'workspace.branch.create',
            $arguments,
            'action-idempotency-0001',
            $context,
        );

        $this->assertSame($preview->public_id, $duplicatePreview->public_id);
        $this->assertSame('pending_approval', $preview->status);
        $this->assertSame(0, $workspace->branches()->count());
        $this->assertSame('شعبه هوشمند', $preview->preview['branch']['name']);
        $this->assertSame('IR', $preview->preview['branch']['country_code']);

        try {
            $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
            $this->fail('A pending action must not execute before explicit approval.');
        } catch (ValidationException) {
            $this->assertSame('pending_approval', $actions->find($preview->public_id, $context)->status);
        }

        $approved = $actions->approve($preview->public_id, $preview->snapshot_hash, $context);
        $this->assertSame('approved', $approved->status);
        $this->assertSame($owner->getKey(), $approved->approved_by_user_id);

        $completed = $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
        $again = $actions->execute($preview->public_id, $preview->snapshot_hash, $context);

        $this->assertSame('completed', $completed->status);
        $this->assertSame($completed->result, $again->result);
        $this->assertSame(1, $workspace->branches()->count());
        $this->assertDatabaseHas('branches', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'BR-01',
            'name' => 'شعبه هوشمند',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.branch.created',
            'subject_id' => $completed->result['branch_id'],
        ]);
        $this->assertDatabaseCount('ai_action_events', 4);
        $this->assertSame(
            1,
            PlatformIntelligenceEvent::query()
                ->where('user_id', $owner->getKey())
                ->where('event_name', 'workflow.started')
                ->count(),
        );
        $this->assertSame(
            1,
            PlatformIntelligenceEvent::query()
                ->where('user_id', $owner->getKey())
                ->where('event_name', 'workflow.completed')
                ->count(),
        );
        $this->assertSame(
            1,
            PlatformIntelligenceEvent::query()
                ->where('user_id', $owner->getKey())
                ->where('event_name', 'flame.action.completed')
                ->count(),
        );
        $workflowEvent = PlatformIntelligenceEvent::query()
            ->where('user_id', $owner->getKey())
            ->where('event_name', 'workflow.completed')
            ->sole();
        $this->assertSame('flame.workspace.branch.create', $workflowEvent->properties['workflow_key']);
        $this->assertSame('success', $workflowEvent->properties['outcome']);
        $this->assertArrayNotHasKey('arguments', $workflowEvent->properties);
        $this->assertArrayNotHasKey('result', $workflowEvent->properties);
    }

    public function test_chat_write_tool_creates_a_persisted_preview_and_executes_only_after_ui_approval(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);

        $runtime = new FakeAiRuntime;
        $runtime->chunks = [
            RuntimeChunk::toolCall('workspace.branch.create', [
                'name' => 'شعبه ایجادشده توسط دستیار',
            ]),
        ];
        $this->app->instance(LocalModelRuntime::class, $runtime);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Chat action integration',
        ]);

        $session = [
            'current_tenant_id' => $tenant->getKey(),
            'current_workspace_id' => $workspace->getKey(),
        ];
        $this->actingAs($owner)->withSession($session);

        $requestId = (string) Str::uuid();
        $chat = $this->post(
            '/api/ai/v1/conversations/'.$conversation->getKey().'/messages',
            [
                'content' => 'یک شعبه جدید ایجاد کن',
                'client_request_id' => $requestId,
            ],
            ['Accept' => 'text/event-stream'],
        );

        $chat->assertOk();
        $stream = $chat->streamedContent();
        $this->assertStringContainsString('event: action.preview_ready', $stream);
        $this->assertStringContainsString('"status":"pending_approval"', $stream);
        $this->assertStringContainsString('"risk":"medium"', $stream);

        $action = AiActionRun::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->where('tool_key', 'workspace.branch.create')
            ->firstOrFail();

        $this->assertSame('pending_approval', $action->status);
        $this->assertSame(0, DB::table('branches')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $action->snapshot_hash);
        $this->assertStringContainsString('"id":"'.$action->public_id.'"', $stream);
        $this->assertStringContainsString('"snapshot_hash":"'.$action->snapshot_hash.'"', $stream);

        $assistantMessage = $conversation->messages()
            ->where('role', 'assistant')
            ->firstOrFail();
        $this->assertSame(
            $action->public_id,
            data_get($assistantMessage->metadata, 'action_preview.preview.id'),
        );
        $this->assertSame(
            $action->snapshot_hash,
            data_get($assistantMessage->metadata, 'action_preview.preview.snapshot_hash'),
        );
        $this->assertSame('medium', data_get($assistantMessage->metadata, 'action_preview.preview.risk'));

        $replay = $this->post(
            '/api/ai/v1/conversations/'.$conversation->getKey().'/messages',
            [
                'content' => 'یک شعبه جدید ایجاد کن',
                'client_request_id' => $requestId,
            ],
            ['Accept' => 'text/event-stream'],
        );
        $replay->assertOk();
        $this->assertStringContainsString('event: action.preview_ready', $replay->streamedContent());
        $this->assertStringContainsString('"replayed":true', $replay->streamedContent());
        $this->assertSame(1, AiActionRun::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->where('tool_key', 'workspace.branch.create')
            ->count());
        $this->assertSame(2, $runtime->calls);

        $this->postJson(
            '/api/ai/v1/actions/'.$action->public_id.'/approve',
            ['snapshot_hash' => $action->snapshot_hash],
        )->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertSame(0, DB::table('branches')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());

        $this->postJson(
            '/api/ai/v1/actions/'.$action->public_id.'/execute',
            ['snapshot_hash' => $action->snapshot_hash],
        )->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertSame(1, DB::table('branches')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());

        $this->postJson(
            '/api/ai/v1/actions/'.$action->public_id.'/execute',
            ['snapshot_hash' => $action->snapshot_hash],
        )->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertSame(1, DB::table('branches')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
        $this->assertDatabaseHas('branches', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'BR-01',
            'name' => 'شعبه ایجادشده توسط دستیار',
        ]);
        $this->assertDatabaseHas('ai_action_runs', [
            'public_id' => $action->public_id,
            'status' => 'completed',
        ]);
    }

    public function test_chat_action_idempotency_allows_multiple_distinct_previews_in_one_request(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $chatContext = array_merge($context, [
            'conversation_scope' => 'workspace',
            'conversation_id' => 'workspace-conversation-multi-preview',
            'request_id' => 'workspace-request-multi-preview',
        ]);
        $actions = app(ActionLifecycleService::class);

        $branch = $actions->createForChat(
            'workspace.branch.create',
            ['name' => 'شعبه پیش‌نمایش اول'],
            $chatContext,
        );
        $party = $actions->createForChat(
            'operations.party.create',
            ['name' => 'تأمین‌کننده پیش‌نمایش دوم', 'type' => 'supplier'],
            $chatContext,
        );
        $branchRetry = $actions->createForChat(
            'workspace.branch.create',
            ['name' => 'شعبه پیش‌نمایش اول'],
            $chatContext,
        );

        $this->assertNotSame($branch['id'], $party['id']);
        $this->assertSame($branch['id'], $branchRetry['id']);
        $this->assertSame('pending_approval', $branch['status']);
        $this->assertSame('pending_approval', $party['status']);
        $this->assertDatabaseCount('ai_action_runs', 2);
        $this->assertDatabaseMissing('branches', [
            'workspace_id' => $context['workspace']->getKey(),
            'name' => 'شعبه پیش‌نمایش اول',
        ]);
        $this->assertDatabaseMissing('operations_parties', [
            'workspace_id' => $context['workspace']->getKey(),
            'name' => 'تأمین‌کننده پیش‌نمایش دوم',
        ]);
    }

    public function test_private_chat_cannot_create_a_workspace_write_action(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $trustedContext = array_merge($context, [
            'conversation_scope' => 'private',
            'request_id' => (string) Str::uuid(),
            'conversation_id' => (string) Str::uuid(),
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
        ]);

        try {
            app(ActionLifecycleService::class)->createForChat(
                'workspace.branch.create',
                [
                    'name' => 'این عملیات نباید اجرا شود',
                ],
                $trustedContext,
            );
            $this->fail('A private conversation must not create a workspace write action.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('ai_action_runs', 0);
            $this->assertSame(0, DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count());
        }
    }

    public function test_approval_is_bound_to_the_exact_preview_snapshot(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createPreview(
            'workspace.branch.create',
            ['name' => 'شعبه تست'],
            'action-idempotency-0002',
            $context,
        );

        try {
            $actions->approve($preview->public_id, str_repeat('0', 64), $context);
            $this->fail('An altered snapshot hash must not be approved.');
        } catch (ValidationException) {
            $this->assertSame('pending_approval', $actions->find($preview->public_id, $context)->status);
        }
    }

    public function test_snapshot_hash_is_bound_to_the_unique_action_identity(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $arguments = ['name' => 'شعبه یکسان'];

        $first = $actions->createPreview(
            'workspace.branch.create',
            $arguments,
            'snapshot-action-binding-0001',
            $context,
        );
        $second = $actions->createPreview(
            'workspace.branch.create',
            $arguments,
            'snapshot-action-binding-0002',
            $context,
        );

        $this->assertNotSame($first->public_id, $second->public_id);
        $this->assertNotSame($first->snapshot_hash, $second->snapshot_hash);

        try {
            $actions->approve($second->public_id, $first->snapshot_hash, $context);
            $this->fail('A snapshot from another action must not approve this action.');
        } catch (ValidationException) {
            $this->assertSame('pending_approval', $actions->find($second->public_id, $context)->status);
        }

        $approved = $actions->approve($second->public_id, $second->snapshot_hash, $context);
        $this->assertSame('approved', $approved->status);
    }

    public function test_another_user_cannot_read_an_action_created_by_a_different_user(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createPreview(
            'workspace.branch.create',
            ['name' => 'شعبه خصوصی'],
            'action-idempotency-0003',
            $context,
        );

        $otherUser = User::factory()->create();
        $otherContext = [
            'user' => $otherUser,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'test-other-user',
        ];

        $this->expectException(ModelNotFoundException::class);
        $actions->find($preview->public_id, $otherContext);
    }

    public function test_preview_exposes_the_existing_main_branch_that_would_be_replaced(): void
    {
        [$owner, , $workspace, $context] = $this->createBusinessContext();
        app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            ['name' => 'شعبه اصلی فعلی'],
        );

        $preview = app(ActionLifecycleService::class)->createPreview(
            'workspace.branch.create',
            [
                'name' => 'شعبه اصلی جدید',
                'is_main' => true,
            ],
            'action-idempotency-0004',
            $context,
        );

        $this->assertCount(1, $preview->preview['previous_main_branch']);
        $this->assertSame('BR-01', $preview->preview['previous_main_branch'][0]['code']);
        $this->assertTrue($preview->preview['branch']['is_main']);
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>} */
    public function test_revoked_workspace_membership_blocks_approved_action_execution(): void
    {
        [$owner, , $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createPreview(
            'workspace.branch.create',
            ['name' => 'شعبه لغو دسترسی'],
            'action-idempotency-0005',
            $context,
        );
        $actions->approve($preview->public_id, $preview->snapshot_hash, $context);

        $workspace->users()->detach($owner->getKey());

        $this->expectException(AuthorizationException::class);
        $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
    }

    public function test_pending_action_can_be_cancelled_and_cannot_execute_afterwards(): void
    {
        [, , $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createPreview(
            'workspace.branch.create',
            ['name' => 'شعبه لغو شده'],
            'action-idempotency-0006',
            $context,
        );

        $cancelled = $actions->cancel($preview->public_id, $context);

        $this->assertSame('cancelled', $cancelled->status);
        $this->assertDatabaseHas('ai_action_events', [
            'action_id' => $cancelled->getKey(),
            'event_key' => 'action.cancelled',
        ]);

        $this->expectException(ValidationException::class);
        $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
    }

    public function test_execution_revalidation_does_not_consume_the_preview_rate_limit(): void
    {
        [, , $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);

        for ($index = 1; $index <= 4; $index++) {
            $actions->createPreview(
                'workspace.branch.create',
                [
                    'name' => 'شعبه محدودیت '.$index,
                ],
                'action-rate-limit-key-'.$index,
                $context,
            );
        }

        $preview = $actions->createPreview(
            'workspace.branch.create',
            ['name' => 'شعبه پنجم'],
            'action-rate-limit-key-0005',
            $context,
        );
        $actions->approve($preview->public_id, $preview->snapshot_hash, $context);

        $completed = $actions->execute($preview->public_id, $preview->snapshot_hash, $context);

        $this->assertSame('completed', $completed->status);
        $this->assertSame(1, $workspace->branches()->count());
    }

    public function test_approved_snapshot_is_invalidated_when_current_preview_changes(): void
    {
        [$owner, , $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createPreview(
            'workspace.branch.create',
            [
                'name' => 'شعبه اصلی هوشمند',
                'is_main' => true,
            ],
            'action-snapshot-change-0001',
            $context,
        );
        $actions->approve($preview->public_id, $preview->snapshot_hash, $context);

        app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            ['name' => 'شعبه اصلی رقیب'],
        );

        $revalidated = $actions->execute($preview->public_id, $preview->snapshot_hash, $context);

        $this->assertSame('pending_approval', $revalidated->status);
        $this->assertNotSame($preview->snapshot_hash, $revalidated->snapshot_hash);
        $this->assertDatabaseCount('branches', 1);
    }


    public function test_disabled_account_cannot_create_ai_workspace_actions_from_a_stale_user_context(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        app(ActionLifecycleService::class)->createPreview(
            'workspace.branch.create',
            ['name' => 'غیرمجاز'],
            'disabled-ai-action-key-0001',
            $context,
        );
    }

    public function test_suspended_tenant_member_cannot_use_ai_workspace_tools_with_active_workspace_pivot(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'status' => 'active',
        ]);

        $this->expectException(AuthorizationException::class);
        app(ActionLifecycleService::class)->createPreview(
            'workspace.branch.create',
            ['name' => 'عضویت Tenant تعلیق‌شده'],
            'suspended-ai-action-key-0001',
            $context,
        );
    }



    public function test_archived_workspace_hides_ai_write_tools_and_rejects_new_previews(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);

        DB::table('workspaces')
            ->where('id', $workspace->getKey())
            ->where('tenant_id', $tenant->getKey())
            ->update(['archived_at' => now()]);

        $availableKeys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertNotContains('workspace.branch.create', $availableKeys);

        $this->expectException(AuthorizationException::class);
        app(ActionLifecycleService::class)->createPreview(
            'workspace.branch.create',
            ['name' => 'نباید در فضای بایگانی‌شده ساخته شود'],
            'archived-ai-action-key-0001',
            $context,
        );
    }

    public function test_disabling_an_account_revokes_access_to_existing_ai_action_runs(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);
        $actions = app(ActionLifecycleService::class);

        $preview = $actions->createPreview(
            'workspace.branch.create',
            ['name' => 'شعبه پیش‌نمایش'],
            'ai-action-revoke-disabled-0001',
            $context,
        );

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        $actions->find($preview->public_id, $context);
    }

    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری تست AI'],
            [
                'name' => 'سازمان تست AI',
                'business_type' => 'retail',
            ],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'request_id' => 'test-action-request',
            ],
        ];
    }
}
