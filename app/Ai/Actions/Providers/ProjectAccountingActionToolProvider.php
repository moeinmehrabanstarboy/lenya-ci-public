<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Projects\ProjectAccountingService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

final class ProjectAccountingActionToolProvider implements ExecutableAiToolProvider
{
    private const TITLES = [
        'projects.project.create' => 'ایجاد پروژه',
        'projects.daily_log.create' => 'ثبت گزارش روزانه پروژه',
    ];

    public function __construct(
        private readonly ProjectAccountingService $projects,
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly WorkspaceProfileAccess $profileAccess,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        $scope = $this->workspaceScope($trustedContext);
        if ($scope === null) {
            return [];
        }

        [, , $workspace] = $scope;
        try {
            $this->profileAccess->assertSupportsModule($workspace, 'projects');
        } catch (AuthorizationException) {
            return [];
        }

        $base = [
            'version' => '1.0.0',
            'risk' => 'medium',
            'operation' => 'write',
            'permissions' => ['projects.manage'],
            'scope' => 'workspace',
            'sensitivity' => 'business_write',
            'requires_approval' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 5,
            'idempotency' => 'required',
            'preview_schema' => $this->previewSchema(),
            'output_schema' => $this->outputSchema(),
        ];

        return [
            [
                ...$base,
                'key' => 'projects.project.create',
                'title' => self::TITLES['projects.project.create'],
                'description' => 'Create a project record in the active contracting workspace. Budget is metadata only; this does not post a financial transaction. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['title', 'budget_amount', 'currency'],
                    'properties' => [
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                        'budget_amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                        'client_party_id' => ['type' => 'integer', 'minimum' => 1],
                        'contractor_party_id' => ['type' => 'integer', 'minimum' => 1],
                        'cost_center_id' => ['type' => 'integer', 'minimum' => 1],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                        'location' => ['type' => 'string', 'maxLength' => 500],
                        'description' => ['type' => 'string', 'maxLength' => 5000],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.daily_log.create',
                'title' => self::TITLES['projects.daily_log.create'],
                'description' => 'Create an auditable daily work log for a project. It does not approve progress reports or post costs. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id', 'log_date', 'work_description'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'stage_id' => ['type' => 'integer', 'minimum' => 1],
                        'log_date' => ['type' => 'string', 'format' => 'date'],
                        'work_description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000],
                        'issues' => ['type' => 'string', 'maxLength' => 5000],
                        'weather' => ['type' => 'string', 'maxLength' => 120],
                        'workforce_count' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100000],
                    ],
                ],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if (! isset(self::TITLES[$toolKey])) {
            throw new AuthorizationException('The requested project action is unavailable.');
        }

        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $subject = $toolKey === 'projects.project.create'
            ? trim((string) $arguments['title'])
            : 'پروژه شماره '.(int) $arguments['project_id'].' — '.trim((string) $arguments['log_date']);

        if ($subject === '') {
            throw ValidationException::withMessages(['title' => 'عنوان یا شرح عملیات الزامی است.']);
        }

        return [
            'operation' => $toolKey,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr($subject, 0, 180, 'UTF-8'),
            'summary' => mb_substr(self::TITLES[$toolKey].' «'.$subject.'»', 0, 400, 'UTF-8'),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $workspaceId = (int) $workspace->getKey();
        $idempotencyKey = $this->actionIdempotencyKey($trustedContext);

        $recordId = match ($toolKey) {
            'projects.project.create' => $this->projects->createProject($workspaceId, $actor, [...$arguments, 'idempotency_key' => $idempotencyKey]),
            'projects.daily_log.create' => $this->projects->createDailyLog($workspaceId, (int) $arguments['project_id'], $actor, [...$arguments, 'idempotency_key' => $idempotencyKey]),
            default => throw new AuthorizationException('The requested project action is unavailable.'),
        };

        $name = $toolKey === 'projects.project.create'
            ? trim((string) $arguments['title'])
            : 'گزارش روزانه پروژه شماره '.(int) $arguments['project_id'];

        return [
            'record_id' => (int) $recordId,
            'name' => mb_substr($name, 0, 180, 'UTF-8'),
            'kind' => $toolKey === 'projects.project.create' ? 'project' : 'daily_log',
            'status' => 'created',
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (
            ($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->tenantContext->id() !== (int) $tenant->getKey()
            || $this->workspaceContext->id() !== (int) $workspace->getKey()
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
        ) {
            return null;
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active business workspace is required.');
    }

    /** @param array<string, mixed> $trustedContext */
    private function actionIdempotencyKey(array $trustedContext): string
    {
        $publicId = $trustedContext['action_public_id'] ?? null;
        if (! is_string($publicId) || preg_match('/^[0-9a-f-]{36}$/i', $publicId) !== 1) {
            throw new AuthorizationException('A trusted action identity is required for write execution.');
        }

        return 'ai-action:'.$publicId;
    }

    /** @return array<string, mixed> */
    private function previewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'subject_name', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'subject_name' => ['type' => 'string', 'maxLength' => 180],
                'summary' => ['type' => 'string', 'maxLength' => 400],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function outputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['record_id', 'name', 'kind', 'status'],
            'properties' => [
                'record_id' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'maxLength' => 180],
                'kind' => ['type' => 'string', 'enum' => ['project', 'daily_log']],
                'status' => ['type' => 'string', 'enum' => ['created']],
            ],
        ];
    }
}
