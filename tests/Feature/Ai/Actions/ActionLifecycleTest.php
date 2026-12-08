<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Models\Plan;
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
use Illuminate\Validation\ValidationException;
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
        $actions = app(ActionLifecycleService::class);
        $arguments = [
            'name' => 'شعبه هوشمند',
            'code' => 'AI-BRANCH-001',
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
            'code' => 'AI-BRANCH-001',
            'name' => 'شعبه هوشمند',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.branch.created',
            'subject_id' => $completed->result['branch_id'],
        ]);
        $this->assertDatabaseCount('ai_action_events', 4);
    }

    public function test_approval_is_bound_to_the_exact_preview_snapshot(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createPreview(
            'workspace.branch.create',
            ['name' => 'شعبه تست', 'code' => 'AI-BRANCH-002'],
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
        $arguments = ['name' => 'شعبه یکسان', 'code' => 'AI-SNAPSHOT-BIND'];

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
            ['name' => 'شعبه خصوصی', 'code' => 'AI-BRANCH-003'],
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
            ['name' => 'شعبه اصلی فعلی', 'code' => 'AI-MAIN-001'],
        );

        $preview = app(ActionLifecycleService::class)->createPreview(
            'workspace.branch.create',
            [
                'name' => 'شعبه اصلی جدید',
                'code' => 'AI-MAIN-002',
                'is_main' => true,
            ],
            'action-idempotency-0004',
            $context,
        );

        $this->assertCount(1, $preview->preview['previous_main_branch']);
        $this->assertSame('AI-MAIN-001', $preview->preview['previous_main_branch'][0]['code']);
        $this->assertTrue($preview->preview['branch']['is_main']);
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>} */
    public function test_revoked_workspace_membership_blocks_approved_action_execution(): void
    {
        [$owner, , $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createPreview(
            'workspace.branch.create',
            ['name' => 'شعبه لغو دسترسی', 'code' => 'AI-REVOKED-001'],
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
            ['name' => 'شعبه لغو شده', 'code' => 'AI-CANCEL-001'],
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
                    'code' => 'AI-RATE-'.$index,
                ],
                'action-rate-limit-key-'.$index,
                $context,
            );
        }

        $preview = $actions->createPreview(
            'workspace.branch.create',
            ['name' => 'شعبه پنجم', 'code' => 'AI-RATE-005'],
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
                'code' => 'AI-SNAPSHOT-001',
                'is_main' => true,
            ],
            'action-snapshot-change-0001',
            $context,
        );
        $actions->approve($preview->public_id, $preview->snapshot_hash, $context);

        app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            ['name' => 'شعبه اصلی رقیب', 'code' => 'AI-SNAPSHOT-EXTERNAL'],
        );

        $revalidated = $actions->execute($preview->public_id, $preview->snapshot_hash, $context);

        $this->assertSame('pending_approval', $revalidated->status);
        $this->assertNotSame($preview->snapshot_hash, $revalidated->snapshot_hash);
        $this->assertDatabaseCount('branches', 1);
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
