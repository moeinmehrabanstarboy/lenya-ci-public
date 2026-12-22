<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\AiActionWorkflowService;
use App\Ai\Actions\Models\AiActionWorkflowEvent;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WorkflowSequenceLifecycleTest extends TestCase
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

    public function test_dependent_write_steps_are_previewed_approved_and_executed_one_at_a_time(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $arguments = $this->dependentProjectPlan();
        $actions = app(ActionLifecycleService::class);

        $this->assertContains(
            'workflow.sequence.prepare',
            array_column(app(ToolRegistry::class)->availableTo($context), 'key'),
        );

        $parent = $actions->createPreview(
            'workflow.sequence.prepare',
            $arguments,
            'workflow-parent-plan-idempotency-0001',
            $context,
        );

        $this->assertSame('pending_approval', $parent->status);
        $this->assertSame(2, $parent->preview['step_total']);
        $this->assertSame(0, DB::table('project_accounting_projects')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $actions->approve($parent->public_id, $parent->snapshot_hash, $context);
        $completedPlan = $actions->execute($parent->public_id, $parent->snapshot_hash, $context);

        $this->assertSame('completed', $completedPlan->status);
        $this->assertSame($parent->public_id, $completedPlan->result['workflow_id']);

        $workflows = app(AiActionWorkflowService::class);
        $workflow = $workflows->show($parent->public_id, $context);
        $this->assertSame('awaiting_step_approval', $workflow['status']);
        $this->assertSame(0, $workflow['steps_completed']);
        $this->assertSame('pending_approval', $workflow['current_step']['status']);
        $this->assertSame('projects.project.create', $workflow['steps'][0]['tool_key']);

        $storedArguments = (string) DB::table('ai_action_workflow_steps')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('workflow_id', DB::table('ai_action_workflows')
                ->where('public_id', $workflow['workflow_id'])
                ->value('id'))
            ->where('sequence', 1)
            ->value('arguments');
        $this->assertStringNotContainsString('پروژه زنجیره‌ای آزمایشی', $storedArguments);

        $auditEvent = AiActionWorkflowEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'workflow.created')
            ->firstOrFail();

        try {
            $auditEvent->event_key = 'workflow.tampered';
            $auditEvent->save();
            $this->fail('Workflow event records must be append-only.');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }

        try {
            $auditEvent->delete();
            $this->fail('Workflow event records must not be deleted.');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        $this->assertSame(0, DB::table('project_accounting_projects')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $first = $workflow['current_step'];
        $workflows->approveStep(
            $workflow['workflow_id'],
            $first['id'],
            $first['action_preview']['snapshot_hash'],
            $context,
        );
        $afterFirst = $workflows->executeStep($workflow['workflow_id'], $first['id'], $context);

        $this->assertSame('awaiting_step_approval', $afterFirst['status']);
        $this->assertSame(1, $afterFirst['steps_completed']);
        $this->assertSame('daily_log', $afterFirst['current_step']['key']);
        $this->assertSame('pending_approval', $afterFirst['current_step']['status']);
        $this->assertSame(1, DB::table('project_accounting_projects')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(0, DB::table('project_accounting_daily_logs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $second = $afterFirst['current_step'];
        $this->assertSame('projects.daily_log.create', $afterFirst['steps'][1]['tool_key']);
        $workflows->approveStep(
            $workflow['workflow_id'],
            $second['id'],
            $second['action_preview']['snapshot_hash'],
            $context,
        );
        $completed = $workflows->executeStep($workflow['workflow_id'], $second['id'], $context);

        $this->assertSame('completed', $completed['status']);
        $this->assertSame(2, $completed['steps_completed']);
        $this->assertNull($completed['current_step']);
        $this->assertSame(['completed', 'completed'], array_column($completed['steps'], 'status'));
        $this->assertSame(1, DB::table('project_accounting_daily_logs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $replay = $actions->execute($parent->public_id, $parent->snapshot_hash, $context);
        $this->assertSame($completedPlan->result, $replay->result);
        $this->assertSame(1, DB::table('ai_action_workflows')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertDatabaseHas('ai_action_workflow_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workflow.completed',
        ]);

        $otherUser = User::factory()->create();
        $this->expectException(AuthorizationException::class);
        $workflows->show($workflow['workflow_id'], [
            ...$context,
            'user' => $otherUser,
        ]);
    }

    public function test_interrupted_approved_step_is_reconciled_without_replay(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $parent = $actions->createPreview(
            'workflow.sequence.prepare',
            $this->dependentProjectPlan(),
            'workflow-recovery-idempotency-0001',
            $context,
        );
        $actions->approve($parent->public_id, $parent->snapshot_hash, $context);
        $actions->execute($parent->public_id, $parent->snapshot_hash, $context);

        $workflows = app(AiActionWorkflowService::class);
        $workflow = $workflows->show($parent->public_id, $context);
        $step = $workflow['current_step'];

        $workflows->approveStep(
            $workflow['workflow_id'],
            $step['id'],
            $step['action_preview']['snapshot_hash'],
            $context,
        );

        // Simulate process interruption after the parent/step claimed execution,
        // but before ActionLifecycleService executed the already-approved child.
        DB::table('ai_action_workflows')
            ->where('public_id', $workflow['workflow_id'])
            ->update(['status' => 'executing']);
        DB::table('ai_action_workflow_steps')
            ->where('public_id', $step['id'])
            ->update(['status' => 'executing']);

        $recovered = $workflows->show($workflow['workflow_id'], $context);

        $this->assertSame('awaiting_step_execution', $recovered['status']);
        $this->assertSame('approved', $recovered['current_step']['status']);
        $this->assertSame(0, $recovered['steps_completed']);
        $this->assertSame(0, DB::table('project_accounting_projects')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $continued = $workflows->executeStep(
            $workflow['workflow_id'],
            $step['id'],
            $context,
        );

        $this->assertSame('awaiting_step_approval', $continued['status']);
        $this->assertSame(1, $continued['steps_completed']);
        $this->assertSame('daily_log', $continued['current_step']['key']);
        $this->assertSame(1, DB::table('project_accounting_projects')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_cancel_stops_future_steps_without_reversing_completed_business_effects(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $parent = $actions->createPreview(
            'workflow.sequence.prepare',
            $this->dependentProjectPlan(),
            'workflow-parent-cancel-idempotency-0001',
            $context,
        );

        $actions->approve($parent->public_id, $parent->snapshot_hash, $context);
        $actions->execute($parent->public_id, $parent->snapshot_hash, $context);

        $workflows = app(AiActionWorkflowService::class);
        $workflow = $workflows->show($parent->public_id, $context);
        $first = $workflow['current_step'];
        $workflows->approveStep(
            $workflow['workflow_id'],
            $first['id'],
            $first['action_preview']['snapshot_hash'],
            $context,
        );
        $workflows->executeStep($workflow['workflow_id'], $first['id'], $context);

        $cancelled = $workflows->cancel($workflow['workflow_id'], $context);

        $this->assertSame('cancelled', $cancelled['status']);
        $this->assertSame(1, $cancelled['steps_completed']);
        $this->assertSame(['completed', 'cancelled'], array_column($cancelled['steps'], 'status'));
        $this->assertFalse($cancelled['completed_effects_reversed']);
        $this->assertSame(1, DB::table('project_accounting_projects')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(0, DB::table('project_accounting_daily_logs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_workflow_rejects_read_tools_and_non_required_output_bindings(): void
    {
        [, , $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);

        try {
            $actions->createPreview(
                'workflow.sequence.prepare',
                [
                    'steps' => [
                        [
                            'key' => 'read',
                            'tool_key' => 'projects.list.read',
                            'arguments' => [],
                        ],
                        [
                            'key' => 'write',
                            'tool_key' => 'projects.project.create',
                            'arguments' => ['title' => 'پروژه نامعتبر'],
                        ],
                    ],
                ],
                'workflow-read-tool-rejected-0001',
                $context,
            );
            $this->fail('A workflow must not accept a read tool as an executable step.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        try {
            $actions->createPreview(
                'workflow.sequence.prepare',
                [
                    'steps' => [
                        [
                            'key' => 'project',
                            'tool_key' => 'projects.project.create',
                            'arguments' => ['title' => 'پروژه وابستگی'],
                        ],
                        [
                            'key' => 'daily_log',
                            'tool_key' => 'projects.daily_log.create',
                            'arguments' => [
                                'log_date' => today()->toDateString(),
                                'work_description' => 'گزارش وابسته',
                            ],
                            'bindings' => [[
                                'target_argument' => 'project_id',
                                'source_step' => 'project',
                                'source_result_key' => 'title',
                            ]],
                        ],
                    ],
                ],
                'workflow-invalid-binding-rejected-0001',
                $context,
            );
            $this->fail('A binding must reference a required scalar output field.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        try {
            $actions->createPreview(
                'workflow.sequence.prepare',
                [
                    'steps' => [
                        [
                            'key' => 'project',
                            'tool_key' => 'projects.project.create',
                            'arguments' => ['title' => 'پروژه وابستگی اختیاری'],
                        ],
                        [
                            'key' => 'daily_log',
                            'tool_key' => 'projects.daily_log.create',
                            'arguments' => [
                                'project_id' => 1,
                                'log_date' => today()->toDateString(),
                                'work_description' => 'گزارش با ورودی اختیاری',
                            ],
                            'bindings' => [[
                                'target_argument' => 'workforce_count',
                                'source_step' => 'project',
                                'source_result_key' => 'project_id',
                            ]],
                        ],
                    ],
                ],
                'workflow-optional-binding-rejected-0001',
                $context,
            );
            $this->fail('A workflow binding must not populate an optional child argument.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    /** @return array{steps: list<array<string, mixed>>} */
    private function dependentProjectPlan(): array
    {
        return [
            'steps' => [
                [
                    'key' => 'project',
                    'tool_key' => 'projects.project.create',
                    'arguments' => [
                        'title' => 'پروژه زنجیره‌ای آزمایشی',
                    ],
                ],
                [
                    'key' => 'daily_log',
                    'tool_key' => 'projects.daily_log.create',
                    'arguments' => [
                        'log_date' => today()->toDateString(),
                        'work_description' => 'ثبت گزارش روزانه پس از ایجاد پروژه',
                    ],
                    'bindings' => [[
                        'target_argument' => 'project_id',
                        'source_step' => 'project',
                        'source_result_key' => 'project_id',
                    ]],
                ],
            ],
        ];
    }

    public function test_workflow_reads_are_denied_after_tenant_membership_is_suspended(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $parent = $actions->createPreview(
            'workflow.sequence.prepare',
            $this->dependentProjectPlan(),
            'workflow-suspended-tenant-test-idempotency',
            $context,
        );
        $actions->approve($parent->public_id, $parent->snapshot_hash, $context);
        $actions->execute($parent->public_id, $parent->snapshot_hash, $context);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $context['user']->getKey())
            ->update(['status' => 'inactive']);

        try {
            app(AiActionWorkflowService::class)->show((string) $parent->public_id, $context);
            $this->fail('A suspended Tenant member must not read AI action workflows.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_ai_action_approval_is_denied_after_account_is_disabled(): void
    {
        [, , $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $action = $actions->createPreview(
            'projects.project.create',
            ['title' => 'Disabled actor approval'],
            'ai-disabled-actor-approval-idempotency',
            $context,
        );

        DB::table('users')
            ->where('id', $context['user']->getKey())
            ->update(['disabled_at' => now()]);

        try {
            $actions->approve($action->public_id, $action->snapshot_hash, $context);
            $this->fail('Disabled accounts must not approve existing AI actions.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('ai_action_runs', [
                'id' => $action->getKey(),
                'status' => 'pending_approval',
            ]);
        }
    }

    public function test_ai_action_approval_is_denied_after_workspace_is_archived(): void
    {
        [, $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $action = $actions->createPreview(
            'projects.project.create',
            ['title' => 'Archived workspace approval'],
            'ai-archived-workspace-approval-idempotency',
            $context,
        );

        DB::table('workspaces')
            ->where('id', $workspace->getKey())
            ->update(['archived_at' => now()]);

        $this->assertNotContains(
            'workflow.sequence.prepare',
            array_column(app(ToolRegistry::class)->availableTo($context), 'key'),
        );

        try {
            $actions->approve($action->public_id, $action->snapshot_hash, $context);
            $this->fail('Archived Workspaces must not accept AI action approvals.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('ai_action_runs', [
                'id' => $action->getKey(),
                'status' => 'pending_approval',
            ]);
        }
    }

    /** @return array{0: object, 1: object, 2: array<string, mixed>} */
    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای گردش‌کار AI', 'workspace_profile' => 'contracting.company'],
            ['name' => 'سازمان گردش‌کار AI', 'contracting_type' => 'company'],
        );
        $this->workspaceContext->set($workspace);

        return [
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
                'request_id' => 'workflow-sequence-test-request',
            ],
        ];
    }
}
