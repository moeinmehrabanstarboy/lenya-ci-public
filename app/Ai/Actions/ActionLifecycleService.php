<?php

namespace App\Ai\Actions;

use App\Ai\Actions\Models\AiActionEvent;
use App\Ai\Actions\Models\AiActionRun;
use App\Ai\Contracts\AiActionLifecycleProvider;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

final class ActionLifecycleService implements AiActionLifecycleProvider
{
    private const PREVIEW_TTL_MINUTES = 15;

    private const APPROVAL_TTL_MINUTES = 5;

    public function __construct(
        private readonly ToolRegistry $tools,
        private readonly ToolPermissionGuard $permissions,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    public function supports(string $toolKey): bool
    {
        try {
            $definition = $this->tools->definition($toolKey);
        } catch (ModelNotFoundException) {
            return false;
        }

        return ($definition['operation'] ?? null) === 'write'
            && ($definition['requires_approval'] ?? false) === true;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function createForChat(string $toolKey, array $arguments, array $trustedContext): array
    {
        $definition = $this->tools->definition($toolKey);
        $conversationScope = $trustedContext['conversation_scope'] ?? null;
        $actionContext = $trustedContext;

        if ($conversationScope === 'private') {
            $isPersonalFinanceAction = str_starts_with($toolKey, 'personal.finance.');
            $isPersonalMemoryAction = str_starts_with($toolKey, 'personal.memory.');

            if (($definition['private_owner_only'] ?? false) !== true
                || (! $isPersonalFinanceAction && ! $isPersonalMemoryAction)) {
                throw new AuthorizationException('Private conversations may create only explicitly owner-scoped Personal Finance or Memory actions.');
            }

            $actionContext = $this->privatePersonalFinanceActionContext($trustedContext);
            if ($isPersonalMemoryAction) {
                $actionContext['personal_memory_private_action'] = true;
            }
        } elseif ($conversationScope !== 'workspace') {
            throw new AuthorizationException('Write actions require an authorized Workspace or a private owner-scoped Personal Finance conversation.');
        }

        $requestId = $trustedContext['request_id'] ?? null;
        if (! is_string($requestId) || trim($requestId) === '') {
            throw new AuthorizationException('A trusted chat request identifier is required for action idempotency.');
        }

        $conversationId = $trustedContext['conversation_id'] ?? null;
        if (! is_string($conversationId) || trim($conversationId) === '') {
            throw new AuthorizationException('A trusted conversation is required for write actions.');
        }

        $argumentsFingerprint = hash('sha256', $this->canonicalJson($arguments));
        $idempotencyKey = hash('sha256', implode(':', [
            'lenya-ai-chat-action',
            $conversationId,
            $requestId,
            $toolKey,
            $argumentsFingerprint,
        ]));

        if ($conversationScope === 'private') {
            $action = $this->withPersonalWorkspaceContext(
                $actionContext,
                fn (): AiActionRun => $this->createPreview($toolKey, $arguments, $idempotencyKey, $actionContext),
            );
        } else {
            $action = $this->createPreview($toolKey, $arguments, $idempotencyKey, $actionContext);
        }

        $preview = is_array($action->preview) ? $action->preview : [];
        $impact = $preview['impact'] ?? $preview['effects'] ?? [];

        return [
            'id' => (string) $action->public_id,
            'tool_key' => $toolKey,
            'title' => (string) ($definition['title'] ?? $toolKey),
            'summary' => (string) ($preview['summary'] ?? $preview['message'] ?? $definition['description']),
            'risk' => (string) ($definition['risk'] ?? 'high'),
            'status' => (string) $action->status,
            'snapshot_hash' => (string) $action->snapshot_hash,
            'expiresAt' => $action->expires_at?->toIso8601String(),
            'impact' => is_array($impact) ? array_values($impact) : [],
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function privatePersonalFinanceActionContext(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $conversationId = filter_var($trustedContext['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        if (! $actor instanceof User
            || ! is_int($conversationId)
            || $conversationId < 1
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null) {
            throw new AuthorizationException('A trusted private conversation with no Workspace context is required for personal finance actions.');
        }

        $conversation = app(ConversationAccess::class)->findFor($actor, $conversationId);
        if ($conversation->scope !== 'private' || (int) $conversation->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private conversation does not belong to the authenticated owner.');
        }

        $tenant = $actor->personalTenant()->first();
        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The authenticated user does not own a Personal Finance Tenant.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace
            || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->wherePivot('status', 'active')->exists()
            || ! $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('role', 'owner')
                ->wherePivot('status', 'active')
                ->exists()) {
            throw new AuthorizationException('An active owner membership in the Personal Finance workspace is required.');
        }

        return [
            ...$trustedContext,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'personal_finance_private_action' => true,
        ];
    }

    /** @template T
     * @param  array<string, mixed>  $trustedContext
     * @param  callable(): T  $callback
     * @return T
     */
    private function withPersonalWorkspaceContext(array $trustedContext, callable $callback): mixed
    {
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $tenant instanceof Tenant || ! $workspace instanceof Workspace) {
            throw new AuthorizationException('The Personal Finance action context is incomplete.');
        }

        $previousTenant = $this->currentTenant->get();
        $previousWorkspace = $this->currentWorkspace->get();

        try {
            $this->currentTenant->set($tenant);
            $this->currentWorkspace->set($workspace);

            return $callback();
        } finally {
            $this->currentWorkspace->set($previousWorkspace);
            $this->currentTenant->set($previousTenant);
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     */
    public function createPreview(
        string $toolKey,
        array $arguments,
        string $idempotencyKey,
        array $trustedContext,
    ): AiActionRun {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);

        if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 128) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'The idempotency key must contain between 16 and 128 characters.',
            ]);
        }

        $definition = $this->tools->definition($toolKey);

        if (($definition['operation'] ?? null) !== 'write'
            || ($definition['requires_approval'] ?? false) !== true) {
            throw ValidationException::withMessages([
                'tool_key' => 'Only approved write tools can create an action.',
            ]);
        }

        $this->permissions->assertCanUse($definition, $trustedContext);

        $idempotencyHash = hash_hmac(
            'sha256',
            $idempotencyKey,
            (string) config('app.key'),
        );
        $argumentsHash = hash('sha256', $this->canonicalJson($arguments));

        $existing = $this->actionQuery($actor, $tenant, $workspace)
            ->where('idempotency_key_hash', $idempotencyHash)
            ->first();

        if ($existing) {
            $this->assertSameIdempotentRequest($existing, $toolKey, (string) $definition['version'], $argumentsHash);

            return $existing;
        }

        $publicId = (string) Str::uuid();
        $preview = $this->tools->preview($toolKey, $arguments, $trustedContext);
        $preview = array_merge($preview, [
            'title' => (string) ($definition['title'] ?? $toolKey),
            'summary' => (string) ($preview['summary'] ?? $preview['message'] ?? $definition['description']),
            'risk' => (string) ($definition['risk'] ?? 'high'),
        ]);
        $snapshotHash = $this->snapshotHash(
            $publicId,
            $toolKey,
            (string) $definition['version'],
            $arguments,
            $preview,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $actor->getKey(),
        );

        try {
            return DB::transaction(function () use (
                $actor,
                $tenant,
                $workspace,
                $toolKey,
                $definition,
                $idempotencyHash,
                $argumentsHash,
                $arguments,
                $preview,
                $snapshotHash,
                $publicId,
                $trustedContext,
            ): AiActionRun {
                $action = AiActionRun::query()->create([
                    'public_id' => $publicId,
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'user_id' => $actor->getKey(),
                    'tool_key' => $toolKey,
                    'tool_version' => (string) $definition['version'],
                    'operation' => 'write',
                    'status' => 'pending_approval',
                    'idempotency_key_hash' => $idempotencyHash,
                    'arguments_hash' => $argumentsHash,
                    'arguments' => $arguments,
                    'preview' => $preview,
                    'snapshot_hash' => $snapshotHash,
                    'expires_at' => now()->addMinutes(self::PREVIEW_TTL_MINUTES),
                ]);

                $this->recordEvent($action, $actor, 'preview.created', [
                    'tool_key' => $toolKey,
                    'snapshot_hash' => $snapshotHash,
                    'request_id' => (string) ($trustedContext['request_id'] ?? ''),
                ]);

                return $action;
            });
        } catch (QueryException $exception) {
            $existing = $this->actionQuery($actor, $tenant, $workspace)
                ->where('idempotency_key_hash', $idempotencyHash)
                ->first();

            if (! $existing) {
                throw $exception;
            }

            $this->assertSameIdempotentRequest($existing, $toolKey, (string) $definition['version'], $argumentsHash);

            return $existing;
        }
    }

    /** @param array<string, mixed> $trustedContext */
    public function approve(
        string $publicId,
        string $snapshotHash,
        array $trustedContext,
    ): AiActionRun {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);

        return DB::transaction(function () use (
            $publicId,
            $snapshotHash,
            $actor,
            $tenant,
            $workspace,
            $trustedContext,
        ): AiActionRun {
            $action = $this->actionQuery($actor, $tenant, $workspace)
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->firstOrFail();

            $definition = $this->tools->definition($action->tool_key);
            $this->permissions->assertCanUse($definition, $trustedContext);
            ToolRiskPolicy::assertApprovalAllowed($definition);

            if ($action->status === 'approved'
                && is_string($action->approved_snapshot_hash)
                && hash_equals($action->approved_snapshot_hash, $snapshotHash)) {
                return $action;
            }

            if ($action->status !== 'pending_approval') {
                throw ValidationException::withMessages([
                    'action' => 'This action is not awaiting approval.',
                ]);
            }

            if ($action->expires_at->isPast()) {
                $action->forceFill(['status' => 'expired'])->save();
                $this->recordEvent($action, $actor, 'preview.expired', []);

                return $action;
            }

            if (! hash_equals((string) $action->snapshot_hash, $snapshotHash)) {
                throw ValidationException::withMessages([
                    'snapshot_hash' => 'The preview has changed. Request a new preview before approving.',
                ]);
            }

            $action->forceFill([
                'status' => 'approved',
                'approved_by_user_id' => $actor->getKey(),
                'approved_snapshot_hash' => $action->snapshot_hash,
                'approved_at' => now(),
                'approval_expires_at' => now()->addMinutes(self::APPROVAL_TTL_MINUTES),
            ])->save();

            $this->recordEvent($action, $actor, 'approval.granted', [
                'snapshot_hash' => $action->snapshot_hash,
                'expires_at' => $action->approval_expires_at?->toIso8601String(),
            ]);

            return $action;
        }, 3);
    }

    /** @param array<string, mixed> $trustedContext */
    public function execute(
        string $publicId,
        string $snapshotHash,
        array $trustedContext,
    ): AiActionRun {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);

        $executionAttempted = false;
        $workflowKey = null;
        $workflowToolKey = null;
        $workflowStartedAt = null;
        $workflowCompletedAt = null;

        try {
            $action = DB::transaction(function () use (
                $publicId,
                $snapshotHash,
                $actor,
                $tenant,
                $workspace,
                $trustedContext,
                &$executionAttempted,
                &$workflowKey,
                &$workflowToolKey,
                &$workflowStartedAt,
                &$workflowCompletedAt,
            ): AiActionRun {
                $action = $this->actionQuery($actor, $tenant, $workspace)
                    ->where('public_id', $publicId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $definition = $this->tools->definition($action->tool_key);
                $this->permissions->assertCanUse($definition, $trustedContext);

                if ($action->status === 'completed') {
                    return $action;
                }

                ToolRiskPolicy::assertApprovalAllowed($definition);

                if (! in_array($action->status, ['approved', 'failed'], true)) {
                    throw ValidationException::withMessages([
                        'action' => 'This action is not approved for execution.',
                    ]);
                }

                if ($action->approval_expires_at === null || $action->approval_expires_at->isPast()) {
                    $action->forceFill(['status' => 'expired'])->save();
                    $this->recordEvent($action, $actor, 'approval.expired', []);

                    return $action;
                }

                if (! is_string($action->approved_snapshot_hash)
                    || ! hash_equals($action->snapshot_hash, $action->approved_snapshot_hash)
                    || ! hash_equals($action->approved_snapshot_hash, $snapshotHash)) {
                    throw ValidationException::withMessages([
                        'snapshot_hash' => 'The approved snapshot does not match this action.',
                    ]);
                }

                $freshPreview = $this->tools->preview(
                    $action->tool_key,
                    $action->arguments,
                    $trustedContext,
                    false,
                );
                $freshPreview = array_merge($freshPreview, [
                    'title' => (string) ($definition['title'] ?? $action->tool_key),
                    'summary' => (string) ($freshPreview['summary'] ?? $freshPreview['message'] ?? $definition['description']),
                    'risk' => (string) ($definition['risk'] ?? 'high'),
                ]);
                $freshSnapshotHash = $this->snapshotHash(
                    (string) $action->public_id,
                    $action->tool_key,
                    (string) $definition['version'],
                    $action->arguments,
                    $freshPreview,
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $actor->getKey(),
                );

                if (! hash_equals($action->snapshot_hash, $freshSnapshotHash)) {
                    $action->forceFill([
                        'status' => 'pending_approval',
                        'preview' => $freshPreview,
                        'snapshot_hash' => $freshSnapshotHash,
                        'approved_by_user_id' => null,
                        'approved_snapshot_hash' => null,
                        'approved_at' => null,
                        'approval_expires_at' => null,
                        'expires_at' => now()->addMinutes(self::PREVIEW_TTL_MINUTES),
                        'failure_code' => null,
                    ])->save();

                    $this->recordEvent($action, $actor, 'preview.changed', [
                        'snapshot_hash' => $freshSnapshotHash,
                    ]);

                    return $action;
                }

                $workflowToolKey = strtolower((string) $action->tool_key);
                $workflowToolKey = preg_replace('/[^a-z0-9._-]/', '_', $workflowToolKey) ?: 'unknown_tool';
                $workflowToolKey = substr($workflowToolKey, 0, 100);
                $workflowKey = 'flame.'.substr($workflowToolKey, 0, 94);
                $workflowStartedAt = now();

                $action->forceFill([
                    'status' => 'executing',
                    'execution_started_at' => $workflowStartedAt,
                    'failure_code' => null,
                ])->save();

                $this->recordEvent($action, $actor, 'execution.started', [
                    'snapshot_hash' => $action->snapshot_hash,
                ]);

                $executionAttempted = true;

                $executionContext = $trustedContext;
                $executionContext['action_public_id'] = (string) $action->public_id;

                $result = $this->tools->execute(
                    $action->tool_key,
                    $action->arguments,
                    $executionContext,
                );

                $workflowCompletedAt = now();
                $action->forceFill([
                    'status' => 'completed',
                    'result' => $result,
                    'completed_at' => $workflowCompletedAt,
                    'failure_code' => null,
                ])->save();

                $this->recordEvent($action, $actor, 'execution.completed', [
                    'snapshot_hash' => $action->snapshot_hash,
                ]);

                return $action;
            }, 3);

            if ($workflowKey !== null
                && $workflowToolKey !== null
                && $workflowStartedAt !== null
                && $workflowCompletedAt !== null) {
                $recorder = app(RecordPlatformIntelligenceEvent::class);
                $userId = (int) $actor->getKey();
                $tenantId = (int) $tenant->getKey();
                $workspaceId = (int) $workspace->getKey();

                $recorder->record(
                    eventName: 'workflow.started',
                    userId: $userId,
                    tenantId: $tenantId,
                    workspaceId: $workspaceId,
                    module: 'flame',
                    properties: ['workflow_key' => $workflowKey],
                    occurredAt: $workflowStartedAt,
                );
                $recorder->record(
                    eventName: 'workflow.completed',
                    userId: $userId,
                    tenantId: $tenantId,
                    workspaceId: $workspaceId,
                    module: 'flame',
                    properties: [
                        'workflow_key' => $workflowKey,
                        'outcome' => 'success',
                    ],
                    occurredAt: $workflowCompletedAt,
                );
                $recorder->record(
                    eventName: 'flame.action.completed',
                    userId: $userId,
                    tenantId: $tenantId,
                    workspaceId: $workspaceId,
                    module: 'flame',
                    properties: ['tool_key' => $workflowToolKey],
                    occurredAt: $workflowCompletedAt,
                );
            }

            return $action;
        } catch (Throwable $exception) {
            if ($executionAttempted) {
                $this->recordFailure($publicId, $actor, $tenant, $workspace, $exception);

                if ($workflowKey !== null && $workflowToolKey !== null && $workflowStartedAt !== null) {
                    $recorder = app(RecordPlatformIntelligenceEvent::class);
                    $userId = (int) $actor->getKey();
                    $tenantId = (int) $tenant->getKey();
                    $workspaceId = (int) $workspace->getKey();

                    $recorder->record(
                        eventName: 'workflow.started',
                        userId: $userId,
                        tenantId: $tenantId,
                        workspaceId: $workspaceId,
                        module: 'flame',
                        properties: ['workflow_key' => $workflowKey],
                        occurredAt: $workflowStartedAt,
                    );
                    $recorder->record(
                        eventName: 'workflow.failed',
                        userId: $userId,
                        tenantId: $tenantId,
                        workspaceId: $workspaceId,
                        module: 'flame',
                        properties: [
                            'workflow_key' => $workflowKey,
                            'outcome' => 'failed',
                        ],
                    );
                }
            }

            throw $exception;
        }
    }

    /** @param array<string, mixed> $trustedContext */
    public function cancel(string $publicId, array $trustedContext): AiActionRun
    {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);

        return DB::transaction(function () use (
            $publicId,
            $actor,
            $tenant,
            $workspace,
            $trustedContext,
        ): AiActionRun {
            $action = $this->actionQuery($actor, $tenant, $workspace)
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->firstOrFail();

            $definition = $this->tools->definition($action->tool_key);
            $this->permissions->assertCanUse($definition, $trustedContext);

            if ($action->status === 'cancelled') {
                return $action;
            }

            if (! in_array($action->status, ['pending_approval', 'approved', 'failed'], true)) {
                throw ValidationException::withMessages([
                    'action' => 'This action can no longer be cancelled.',
                ]);
            }

            $previousStatus = $action->status;
            $action->forceFill([
                'status' => 'cancelled',
                'approved_snapshot_hash' => null,
                'approval_expires_at' => null,
            ])->save();

            $this->recordEvent($action, $actor, 'action.cancelled', [
                'previous_status' => $previousStatus,
            ]);

            return $action;
        }, 3);
    }

    /** @param array<string, mixed> $trustedContext */
    public function find(string $publicId, array $trustedContext): AiActionRun
    {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);
        $action = $this->actionQuery($actor, $tenant, $workspace)
            ->where('public_id', $publicId)
            ->firstOrFail();

        $definition = $this->tools->definition($action->tool_key);
        $this->permissions->assertCanUse($definition, $trustedContext);

        return $action;
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace} */
    private function trustedScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User || ! $tenant instanceof Tenant || ! $workspace instanceof Workspace) {
            throw new AuthorizationException('A trusted user, tenant and workspace context is required.');
        }

        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();

        if (! $accountIsEnabled) {
            throw new AuthorizationException('Disabled accounts cannot access AI actions.');
        }

        if ($this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('The active tenant or workspace context is invalid.');
        }

        return [$actor, $tenant, $workspace];
    }

    private function actionQuery(User $actor, Tenant $tenant, Workspace $workspace)
    {
        return AiActionRun::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey());
    }

    private function assertSameIdempotentRequest(
        AiActionRun $existing,
        string $toolKey,
        string $toolVersion,
        string $argumentsHash,
    ): void {
        if ($existing->tool_key !== $toolKey
            || $existing->tool_version !== $toolVersion
            || ! hash_equals($existing->arguments_hash, $argumentsHash)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This idempotency key has already been used for a different action.',
            ]);
        }
    }

    /** @param array<string, mixed> $metadata */
    private function recordEvent(
        AiActionRun $action,
        User $actor,
        string $eventKey,
        array $metadata,
    ): void {
        AiActionEvent::query()->create([
            'tenant_id' => $action->tenant_id,
            'workspace_id' => $action->workspace_id,
            'action_id' => $action->getKey(),
            'actor_user_id' => $actor->getKey(),
            'event_key' => $eventKey,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }

    private function recordFailure(
        string $publicId,
        User $actor,
        Tenant $tenant,
        Workspace $workspace,
        Throwable $exception,
    ): void {
        DB::transaction(function () use ($publicId, $actor, $tenant, $workspace, $exception): void {
            $action = $this->actionQuery($actor, $tenant, $workspace)
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->first();

            if (! $action || ! in_array($action->status, ['approved', 'failed'], true)) {
                return;
            }

            $failureCode = $exception instanceof AuthorizationException
                ? 'authorization_failed'
                : ($exception instanceof ValidationException ? 'validation_failed' : 'execution_failed');

            $action->forceFill([
                'status' => 'failed',
                'failure_code' => $failureCode,
            ])->save();

            $this->recordEvent($action, $actor, 'execution.failed', [
                'failure_code' => $failureCode,
            ]);
        }, 3);
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $preview
     */
    private function snapshotHash(
        string $actionPublicId,
        string $toolKey,
        string $toolVersion,
        array $arguments,
        array $preview,
        int $tenantId,
        int $workspaceId,
        int $userId,
    ): string {
        return hash('sha256', $this->canonicalJson([
            'action_public_id' => $actionPublicId,
            'tool_key' => $toolKey,
            'tool_version' => $toolVersion,
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'user_id' => $userId,
            'arguments' => $arguments,
            'preview' => $preview,
        ]));
    }

    /** @throws JsonException */
    private function canonicalJson(mixed $value): string
    {
        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value, SORT_STRING);
            }

            foreach ($value as $key => $child) {
                $value[$key] = $this->normalize($child);
            }
        }

        return json_encode(
            $value,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    private function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $child) {
            $value[$key] = $this->normalize($child);
        }

        return $value;
    }
}
