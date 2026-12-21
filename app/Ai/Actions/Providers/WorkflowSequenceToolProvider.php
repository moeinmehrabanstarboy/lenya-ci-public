<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\AiActionWorkflowService;
use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Support\Facades\DB;

final class WorkflowSequenceToolProvider implements ExecutableAiToolProvider
{
    public function __construct(
        private readonly AiActionWorkflowService $workflows,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        if ($trustedContext !== []) {
            $actor = $trustedContext['user'] ?? null;
            $tenant = $trustedContext['tenant'] ?? null;
            $workspace = $trustedContext['workspace'] ?? null;

            if (($trustedContext['conversation_scope'] ?? null) !== 'workspace'
                || ! $actor instanceof User
                || ! $tenant instanceof Tenant
                || ! $workspace instanceof Workspace
                || (int) $workspace->tenant_id !== (int) $tenant->getKey()
                || (int) ($trustedContext['tenant_id'] ?? 0) !== (int) $tenant->getKey()
                || (int) ($trustedContext['workspace_id'] ?? 0) !== (int) $workspace->getKey()
                || $this->currentTenant->id() !== (int) $tenant->getKey()
                || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
                return [];
            }

            $accountIsEnabled = DB::table('users')
                ->where('id', $actor->getKey())
                ->whereNull('disabled_at')
                ->exists();
            $workspaceIsAvailable = DB::table('workspaces')
                ->where('id', $workspace->getKey())
                ->where('tenant_id', $tenant->getKey())
                ->where('type', 'business')
                ->whereNull('archived_at')
                ->exists();
            $tenantMembershipIsActive = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();
            $workspaceMembershipIsActive = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();

            if (! $workspaceIsAvailable || ! $accountIsEnabled || ! $tenantMembershipIsActive || ! $workspaceMembershipIsActive) {
                return [];
            }
        }

        return [[
            'key' => 'workflow.sequence.prepare',
            'version' => '1.0.0',
            'title' => 'آماده‌سازی گردش‌کار چندمرحله‌ای',
            'description' => 'Prepare a sequential Workspace workflow containing 2–8 authorized approval-gated write steps. Each step is previewed, approved and executed separately; dependent scalar inputs can be bound only to required scalar fields from completed earlier steps.',
            'risk' => 'medium',
            'operation' => 'write',
            'permissions' => ['workspace.view'],
            'scope' => 'workspace',
            'sensitivity' => 'business_write',
            'requires_approval' => true,
            'timeout_ms' => 20_000,
            'rate_limit_per_minute' => 3,
            'idempotency' => 'required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['steps'],
                'properties' => [
                    'steps' => [
                        'type' => 'array',
                        'minItems' => 2,
                        'maxItems' => 8,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['key', 'tool_key', 'arguments'],
                            'properties' => [
                                'key' => ['type' => 'string', 'pattern' => '/^[a-z][a-z0-9_-]{0,39}$/D', 'maxLength' => 40],
                                'tool_key' => ['type' => 'string', 'pattern' => '/^[a-z][a-z0-9_.-]{1,99}$/D', 'maxLength' => 100],
                                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                                'arguments' => [
                                    'type' => 'object',
                                    'additionalProperties' => true,
                                    'properties' => [],
                                    'required' => [],
                                ],
                                'bindings' => [
                                    'type' => 'array',
                                    'maxItems' => 12,
                                    'items' => [
                                        'type' => 'object',
                                        'additionalProperties' => false,
                                        'required' => ['target_argument', 'source_step', 'source_result_key'],
                                        'properties' => [
                                            'target_argument' => ['type' => 'string', 'pattern' => '/^[a-z][a-z0-9_]{0,63}$/D', 'maxLength' => 64],
                                            'source_step' => ['type' => 'string', 'pattern' => '/^[a-z][a-z0-9_-]{0,39}$/D', 'maxLength' => 40],
                                            'source_result_key' => ['type' => 'string', 'pattern' => '/^[a-z][a-z0-9_]{0,63}$/D', 'maxLength' => 64],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'preview_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['operation', 'summary', 'step_total', 'steps'],
                'properties' => [
                    'operation' => ['type' => 'string', 'maxLength' => 100],
                    'summary' => ['type' => 'string', 'maxLength' => 500],
                    'step_total' => ['type' => 'integer', 'minimum' => 2, 'maximum' => 8],
                    'steps' => [
                        'type' => 'array',
                        'minItems' => 2,
                        'maxItems' => 8,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['key', 'tool_key', 'title', 'summary', 'risk'],
                            'properties' => [
                                'key' => ['type' => 'string', 'maxLength' => 40],
                                'tool_key' => ['type' => 'string', 'maxLength' => 100],
                                'title' => ['type' => 'string', 'maxLength' => 120],
                                'summary' => ['type' => 'string', 'maxLength' => 400],
                                'risk' => ['type' => 'string', 'maxLength' => 16],
                            ],
                        ],
                    ],
                ],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['workflow_id', 'status', 'steps_total', 'steps_completed', 'steps', 'current_step', 'completed_effects_reversed'],
                'properties' => [
                    'workflow_id' => ['type' => 'string', 'maxLength' => 36],
                    'status' => ['type' => 'string', 'maxLength' => 32],
                    'steps_total' => ['type' => 'integer', 'minimum' => 2, 'maximum' => 8],
                    'steps_completed' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 8],
                    'steps' => [
                        'type' => 'array',
                        'maxItems' => 8,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['id', 'key', 'sequence', 'title', 'tool_key', 'status'],
                            'properties' => [
                                'id' => ['type' => 'string', 'maxLength' => 36],
                                'key' => ['type' => 'string', 'maxLength' => 40],
                                'sequence' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 8],
                                'title' => ['type' => 'string', 'maxLength' => 180],
                                'tool_key' => ['type' => 'string', 'maxLength' => 100],
                                'status' => ['type' => 'string', 'maxLength' => 32],
                            ],
                        ],
                    ],
                    'failure_code' => ['type' => 'string', 'maxLength' => 80],
                    'completed_at' => ['type' => 'string', 'format' => 'date-time', 'maxLength' => 40],
                    'cancelled_at' => ['type' => 'string', 'format' => 'date-time', 'maxLength' => 40],
                    'completed_effects_reversed' => ['type' => 'boolean'],
                    'current_step' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['id', 'key', 'sequence', 'title', 'status', 'can_retry', 'action_preview'],
                        'properties' => [
                            'id' => ['type' => 'string', 'maxLength' => 36],
                            'key' => ['type' => 'string', 'maxLength' => 40],
                            'sequence' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 8],
                            'title' => ['type' => 'string', 'maxLength' => 180],
                            'status' => ['type' => 'string', 'maxLength' => 32],
                            'can_retry' => ['type' => 'boolean'],
                            'action_preview' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'snapshot_hash', 'status', 'title', 'summary', 'risk', 'impact'],
                                'properties' => [
                                    'id' => ['type' => 'string', 'maxLength' => 36],
                                    'snapshot_hash' => ['type' => 'string', 'pattern' => '/^[a-f0-9]{64}$/D', 'maxLength' => 64],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'title' => ['type' => 'string', 'maxLength' => 180],
                                    'summary' => ['type' => 'string', 'maxLength' => 500],
                                    'risk' => ['type' => 'string', 'maxLength' => 16],
                                    'impact' => [
                                        'type' => 'array',
                                        'maxItems' => 32,
                                        'items' => [
                                            'type' => 'object',
                                            'additionalProperties' => false,
                                            'required' => ['label', 'value'],
                                            'properties' => [
                                                'label' => ['type' => 'string', 'maxLength' => 120],
                                                'value' => ['type' => 'string', 'maxLength' => 180],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]];
    }

    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey !== 'workflow.sequence.prepare') {
            throw new \InvalidArgumentException('Unknown workflow tool.');
        }

        return $this->workflows->previewPlan($arguments, $trustedContext);
    }

    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey !== 'workflow.sequence.prepare') {
            throw new \InvalidArgumentException('Unknown workflow tool.');
        }

        return $this->workflows->createWorkflow($arguments, $trustedContext);
    }
}
