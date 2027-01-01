<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Knowledge\AiWorkspaceAccess;
use App\Ai\Memory\MemoryService;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final class WorkspaceMemoryActionToolProvider implements ExecutableAiToolProvider
{
    private const CREATE = 'workspace.memory.create';

    private const UPDATE = 'workspace.memory.update';

    private const DELETE = 'workspace.memory.delete';

    public function __construct(
        private readonly MemoryService $memories,
        private readonly AiWorkspaceAccess $access,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        $definitions = $this->catalogDefinitions();

        if ($trustedContext === []) {
            return $definitions;
        }

        try {
            return $this->workspaceManagerScope($trustedContext) === null
                ? []
                : $definitions;
        } catch (AuthorizationException|ModelNotFoundException) {
            return [];
        }
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor] = $this->workspaceManagerScopeOrFail($trustedContext);

        return match ($toolKey) {
            self::CREATE => $this->previewCreate($arguments),
            self::UPDATE => $this->previewUpdate($actor, $arguments),
            self::DELETE => $this->previewDelete($actor, $arguments),
            default => throw new AuthorizationException('The requested Workspace memory operation is unavailable.'),
        };
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor] = $this->workspaceManagerScopeOrFail($trustedContext);

        return match ($toolKey) {
            self::CREATE => $this->executeCreate($actor, $arguments),
            self::UPDATE => $this->executeUpdate($actor, $arguments),
            self::DELETE => $this->executeDelete($actor, $arguments),
            default => throw new AuthorizationException('The requested Workspace memory operation is unavailable.'),
        };
    }

    /** @return list<array<string, mixed>> */
    private function catalogDefinitions(): array
    {
        $common = [
            'version' => '1.0.0',
            'operation' => 'write',
            'permissions' => ['workspace.manage'],
            'scope' => 'workspace',
            'sensitivity' => 'business_memory_write',
            'risk' => 'medium',
            'requires_approval' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 4,
            'idempotency' => 'required',
            'preview_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['operation', 'scope', 'title', 'summary'],
                'properties' => [
                    'operation' => ['type' => 'string', 'maxLength' => 40],
                    'scope' => ['type' => 'string', 'enum' => ['workspace']],
                    'title' => ['type' => 'string', 'maxLength' => 120],
                    'summary' => ['type' => 'string', 'maxLength' => 400],
                    'sensitivity' => ['type' => 'string', 'enum' => ['normal', 'confidential']],
                    'retention_days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365],
                    'content_characters' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 4000],
                    'expected_updated_at' => ['type' => 'string', 'maxLength' => 40],
                    'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                ],
            ],
        ];

        return [
            [
                ...$common,
                'key' => self::CREATE,
                'title' => 'ذخیره یادداشت در حافظه فضای کاری',
                'description' => 'Create one shared memory note in the authenticated active business Workspace. Only users with workspace.manage can discover or use this action. Requires explicit consent and a separate approval of the exact preview. Memory content and action arguments are encrypted at rest. Never store passwords, credentials, authentication codes or other restricted secrets.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['title', 'content', 'consent'],
                    'properties' => [
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'content' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4000],
                        'source_type' => ['type' => 'string', 'enum' => ['manual', 'conversation', 'document']],
                        'sensitivity' => ['type' => 'string', 'enum' => ['normal', 'confidential']],
                        'expires_in_days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365],
                        'consent' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'scope', 'id', 'title', 'sensitivity', 'expires_at'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'scope' => ['type' => 'string', 'enum' => ['workspace']],
                        'id' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'sensitivity' => ['type' => 'string', 'enum' => ['normal', 'confidential']],
                        'expires_at' => ['type' => 'string', 'maxLength' => 40],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::UPDATE,
                'title' => 'به‌روزرسانی حافظه فضای کاری',
                'description' => 'Update one shared memory note in the authenticated active Workspace. Requires a current timestamp and content-bound revision, explicit consent and approval of the exact preview. Confidential notes are available only to Workspace managers.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['memory_id', 'expected_updated_at', 'expected_revision', 'consent'],
                    'properties' => [
                        'memory_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_updated_at' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 40],
                        'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'content' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4000],
                        'consent' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'scope', 'id', 'title', 'sensitivity', 'expires_at'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['updated']],
                        'scope' => ['type' => 'string', 'enum' => ['workspace']],
                        'id' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'sensitivity' => ['type' => 'string', 'enum' => ['normal', 'confidential']],
                        'expires_at' => ['type' => 'string', 'maxLength' => 40],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::DELETE,
                'title' => 'حذف یادداشت از حافظه فضای کاری',
                'description' => 'Delete one shared memory note in the authenticated active Workspace. Requires its current timestamp and content-bound revision, confirm_delete=true, and a separate approval of the exact preview. Only users with workspace.manage may use this operation.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['memory_id', 'expected_updated_at', 'expected_revision', 'confirm_delete'],
                    'properties' => [
                        'memory_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_updated_at' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 40],
                        'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                        'confirm_delete' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'scope', 'title'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['deleted']],
                        'scope' => ['type' => 'string', 'enum' => ['workspace']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                    ],
                ],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewCreate(array $arguments): array
    {
        $data = $this->validatedCreate($arguments);

        return [
            'operation' => 'create',
            'scope' => 'workspace',
            'title' => $data['title'],
            'sensitivity' => $data['sensitivity'],
            'retention_days' => $data['expires_in_days'],
            'content_characters' => mb_strlen($data['content'], 'UTF-8'),
            'summary' => 'یک یادداشت مشترک با عنوان «'.$data['title'].'» در حافظه فضای کاری با رضایت ثبت‌شده و مهلت نگهداری '.$data['expires_in_days'].' روز ایجاد می‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewUpdate(User $actor, array $arguments): array
    {
        $data = $this->validatedUpdate($arguments);
        $memory = $this->currentMemory(
            $actor,
            $data['memory_id'],
            $data['expected_updated_at'],
            $data['expected_revision'],
        );

        return [
            'operation' => 'update',
            'scope' => 'workspace',
            'title' => $data['title'] ?? (string) $memory['title'],
            'expected_updated_at' => (string) $memory['updated_at'],
            'expected_revision' => (string) $memory['revision'],
            'summary' => 'یادداشت فضای کاری «'.$memory['title'].'» پس از تأیید مدیر فضای کاری به‌روزرسانی می‌شود. محتوای کامل در پیش‌نمایش نمایش داده نمی‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewDelete(User $actor, array $arguments): array
    {
        $data = $this->validatedDelete($arguments);
        $memory = $this->currentMemory(
            $actor,
            $data['memory_id'],
            $data['expected_updated_at'],
            $data['expected_revision'],
        );

        return [
            'operation' => 'delete',
            'scope' => 'workspace',
            'title' => (string) $memory['title'],
            'expected_updated_at' => (string) $memory['updated_at'],
            'expected_revision' => (string) $memory['revision'],
            'summary' => 'پس از تأیید مدیر فضای کاری، یادداشت مشترک «'.$memory['title'].'» حذف خواهد شد. نسخهٔ یادداشت پیش از اجرا دوباره بررسی می‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeCreate(User $actor, array $arguments): array
    {
        $data = $this->validatedCreate($arguments);
        $memory = $this->memories->create($actor, 'workspace', $data);

        return [
            'status' => 'created',
            'scope' => 'workspace',
            'id' => (int) $memory['id'],
            'title' => (string) $memory['title'],
            'sensitivity' => (string) $memory['sensitivity'],
            'expires_at' => (string) $memory['expires_at'],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeUpdate(User $actor, array $arguments): array
    {
        $data = $this->validatedUpdate($arguments);
        $updates = ['consent' => true];
        if (isset($data['title'])) {
            $updates['title'] = $data['title'];
        }
        if (isset($data['content'])) {
            $updates['content'] = $data['content'];
        }

        $memory = $this->memories->updateIfRevision(
            $actor,
            $data['memory_id'],
            'workspace',
            $data['expected_updated_at'],
            $data['expected_revision'],
            $updates,
        );

        return [
            'status' => 'updated',
            'scope' => 'workspace',
            'id' => (int) $memory['id'],
            'title' => (string) $memory['title'],
            'sensitivity' => (string) $memory['sensitivity'],
            'expires_at' => (string) $memory['expires_at'],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeDelete(User $actor, array $arguments): array
    {
        $data = $this->validatedDelete($arguments);
        $memory = $this->memories->deleteIfRevision(
            $actor,
            $data['memory_id'],
            'workspace',
            $data['expected_updated_at'],
            $data['expected_revision'],
        );

        return [
            'status' => 'deleted',
            'scope' => 'workspace',
            'title' => (string) $memory['title'],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function validatedCreate(array $arguments): array
    {
        $this->assertArguments($arguments, ['title', 'content', 'source_type', 'sensitivity', 'expires_in_days', 'consent']);
        $title = $this->requiredText($arguments['title'] ?? null, 'title', 120);
        $content = $this->requiredText($arguments['content'] ?? null, 'content', 4000);
        $sourceType = $arguments['source_type'] ?? 'manual';
        $sensitivity = $arguments['sensitivity'] ?? 'normal';
        $days = $arguments['expires_in_days'] ?? 180;

        if (! is_string($sourceType) || ! in_array($sourceType, ['manual', 'conversation', 'document'], true)) {
            throw ValidationException::withMessages(['source_type' => 'The memory source type is invalid.']);
        }
        if (! is_string($sensitivity) || ! in_array($sensitivity, ['normal', 'confidential'], true)) {
            throw ValidationException::withMessages(['sensitivity' => 'Workspace memory sensitivity is invalid.']);
        }
        if (! is_int($days) || $days < 1 || $days > 365) {
            throw ValidationException::withMessages(['expires_in_days' => 'Memory retention must be between 1 and 365 days.']);
        }
        $this->assertConsent($arguments['consent'] ?? null, 'consent');

        return [
            'title' => $title,
            'content' => $content,
            'source_type' => $sourceType,
            'sensitivity' => $sensitivity,
            'expires_in_days' => $days,
            'consent' => true,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function validatedUpdate(array $arguments): array
    {
        $this->assertArguments($arguments, ['memory_id', 'expected_updated_at', 'expected_revision', 'title', 'content', 'consent']);
        $id = $this->positiveId($arguments['memory_id'] ?? null);
        $updatedAt = $this->requiredRevision($arguments['expected_updated_at'] ?? null);
        $revision = $this->requiredRevisionHash($arguments['expected_revision'] ?? null);
        $title = array_key_exists('title', $arguments) ? $this->requiredText($arguments['title'], 'title', 120) : null;
        $content = array_key_exists('content', $arguments) ? $this->requiredText($arguments['content'], 'content', 4000) : null;

        if ($title === null && $content === null) {
            throw ValidationException::withMessages(['arguments' => 'At least a new title or content value is required.']);
        }
        $this->assertConsent($arguments['consent'] ?? null, 'consent');

        return [
            'memory_id' => $id,
            'expected_updated_at' => $updatedAt,
            'expected_revision' => $revision,
            'title' => $title,
            'content' => $content,
            'consent' => true,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array{memory_id: int, expected_updated_at: string, expected_revision: string}
     */
    private function validatedDelete(array $arguments): array
    {
        $this->assertArguments($arguments, ['memory_id', 'expected_updated_at', 'expected_revision', 'confirm_delete']);
        if (($arguments['confirm_delete'] ?? null) !== true) {
            throw ValidationException::withMessages(['confirm_delete' => 'Explicit confirmation is required before deleting a Workspace memory.']);
        }

        return [
            'memory_id' => $this->positiveId($arguments['memory_id'] ?? null),
            'expected_updated_at' => $this->requiredRevision($arguments['expected_updated_at'] ?? null),
            'expected_revision' => $this->requiredRevisionHash($arguments['expected_revision'] ?? null),
        ];
    }

    private function requiredRevisionHash(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw ValidationException::withMessages(['expected_revision' => 'A valid owner-scoped Workspace memory revision is required.']);
        }

        return $value;
    }

    private function currentMemory(User $actor, int $memoryId, string $expectedUpdatedAt, string $expectedRevision): array
    {
        $memory = $this->memories->find($actor, $memoryId, 'workspace');
        $updatedAt = (string) ($memory['updated_at'] ?? '');

        if ($updatedAt === '' || ! hash_equals($updatedAt, $expectedUpdatedAt)
            || ! hash_equals((string) ($memory['revision'] ?? ''), $expectedRevision)) {
            throw ValidationException::withMessages([
                'expected_updated_at' => 'The Workspace memory changed after it was read. Read it again and request a new preview.',
            ]);
        }

        return $memory;
    }

    /** @param array<string, mixed> $arguments
     * @param  list<string>  $allowed
     */
    private function assertArguments(array $arguments, array $allowed): void
    {
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages(['arguments' => 'The Workspace memory action contains an unsupported argument.']);
            }
        }
    }

    private function positiveId(mixed $value): int
    {
        if (! is_int($value) || $value < 1) {
            throw ValidationException::withMessages(['memory_id' => 'A valid Workspace memory identifier is required.']);
        }

        return $value;
    }

    private function requiredRevision(mixed $value): string
    {
        if (! is_string($value) || strlen($value) < 20 || strlen($value) > 40) {
            throw ValidationException::withMessages(['expected_updated_at' => 'A current Workspace memory timestamp is required.']);
        }

        return $value;
    }

    private function requiredText(mixed $value, string $attribute, int $maximum): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > $maximum) {
            throw ValidationException::withMessages([$attribute => 'The value must contain between 1 and '.$maximum.' characters.']);
        }

        return trim($value);
    }

    private function assertConsent(mixed $value, string $attribute): void
    {
        if ($value !== true) {
            throw ValidationException::withMessages([$attribute => 'Explicit user consent is required for Workspace memory changes.']);
        }
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceManagerScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            return null;
        }

        try {
            $activeWorkspace = $this->access->assertCanManage($actor);
        } catch (AuthorizationException) {
            return null;
        }

        if ((int) $activeWorkspace->tenant_id !== (int) $tenant->getKey()
            || (int) $activeWorkspace->getKey() !== (int) $workspace->getKey()
            || ! $activeWorkspace->isBusiness()
            || $activeWorkspace->isArchived()) {
            return null;
        }

        return [$actor, $tenant, $activeWorkspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceManagerScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceManagerScope($trustedContext)
            ?? throw new AuthorizationException('An authenticated Workspace manager context is required.');
    }
}
