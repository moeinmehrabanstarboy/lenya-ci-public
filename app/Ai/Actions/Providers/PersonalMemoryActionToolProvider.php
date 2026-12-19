<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Memory\MemoryService;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final class PersonalMemoryActionToolProvider implements ExecutableAiToolProvider
{
    private const CREATE = 'personal.memory.create';

    private const UPDATE = 'personal.memory.update';

    private const DELETE = 'personal.memory.delete';

    public function __construct(
        private readonly ConversationAccess $conversations,
        private readonly MemoryService $memories,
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
            $this->privateConversationScope($trustedContext);

            return $definitions;
        } catch (AuthorizationException|ModelNotFoundException) {
            return [];
        }
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor] = $this->privateActionScope($trustedContext);

        return match ($toolKey) {
            self::CREATE => $this->previewCreate($arguments),
            self::UPDATE => $this->previewUpdate($actor, $arguments),
            self::DELETE => $this->previewDelete($actor, $arguments),
            default => throw new AuthorizationException('The requested private memory action is unavailable.'),
        };
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor] = $this->privateActionScope($trustedContext);

        return match ($toolKey) {
            self::CREATE => $this->executeCreate($actor, $arguments, $trustedContext),
            self::UPDATE => $this->executeUpdate($actor, $arguments),
            self::DELETE => $this->executeDelete($actor, $arguments),
            default => throw new AuthorizationException('The requested private memory action is unavailable.'),
        };
    }

    /** @return list<array<string, mixed>> */
    private function catalogDefinitions(): array
    {
        $common = [
            'version' => '1.0.0',
            'operation' => 'write',
            'permissions' => ['workspace.view'],
            'allowed_roles' => ['owner'],
            'scope' => 'workspace',
            'sensitivity' => 'private_memory_write',
            'risk' => 'medium',
            'requires_approval' => true,
            'private_owner_only' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 4,
            'idempotency' => 'required',
            'preview_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['operation', 'scope', 'title', 'summary'],
                'properties' => [
                    'operation' => ['type' => 'string', 'maxLength' => 40],
                    'scope' => ['type' => 'string', 'enum' => ['private']],
                    'title' => ['type' => 'string', 'maxLength' => 120],
                    'summary' => ['type' => 'string', 'maxLength' => 400],
                    'sensitivity' => ['type' => 'string', 'enum' => ['normal', 'confidential']],
                    'retention_days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365],
                    'content_characters' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 4000],
                    'expected_updated_at' => ['type' => 'string', 'maxLength' => 40],
                    'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}
                ],
            ],
        ];

        return [
            [
                ...$common,
                'key' => self::CREATE,
                'title' => 'ذخیره یادداشت در حافظه خصوصی',
                'description' => 'Create one private memory note for the authenticated account owner. This is available only in a private conversation and requires explicit consent in the arguments plus a separate approval of the exact preview. Content is encrypted at rest in the memory record and in the action lifecycle payload. Never store passwords, credentials, authentication codes or other restricted secrets.',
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
                        'scope' => ['type' => 'string', 'enum' => ['private']],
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
                'title' => 'به‌روزرسانی حافظه خصوصی',
                'description' => 'Update the title or content of one of the authenticated owner’s private memories. Requires the exact current updated_at revision, explicit consent and approval of the exact preview. It is unavailable in Workspace conversations and cannot update another user’s record.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['memory_id', 'expected_updated_at', 'expected_revision', 'consent'],
                    'properties' => [
                        'memory_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_updated_at' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 40],
                        'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}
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
                        'scope' => ['type' => 'string', 'enum' => ['private']],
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
                'title' => 'حذف یادداشت از حافظه خصوصی',
                'description' => 'Delete one private memory owned by the authenticated user. Requires an exact current updated_at revision, an explicit confirm_delete flag and a separate approval of the exact preview. It cannot delete Workspace memories or another user’s records.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['memory_id', 'expected_updated_at', 'expected_revision', 'confirm_delete'],
                    'properties' => [
                        'memory_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_updated_at' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 40],
                        'confirm_delete' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'scope', 'title'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['deleted']],
                        'scope' => ['type' => 'string', 'enum' => ['private']],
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
            'scope' => 'private',
            'title' => $data['title'],
            'sensitivity' => $data['sensitivity'],
            'retention_days' => $data['expires_in_days'],
            'content_characters' => mb_strlen($data['content'], 'UTF-8'),
            'summary' => 'یک یادداشت خصوصی با عنوان «'.$data['title'].'» با رضایت ثبت‌شده و مهلت نگهداری '.$data['expires_in_days'].' روز ایجاد می‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewUpdate(User $actor, array $arguments): array
    {
        $data = $this->validatedUpdate($arguments);
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at'], $data['expected_revision']);
        $title = $data['title'] ?? (string) $memory['title'];

        return [
            'operation' => 'update',
            'scope' => 'private',
            'title' => $title,
            'expected_updated_at' => (string) $memory['updated_at'],
            'expected_revision' => (string) $memory['revision'],
            'summary' => 'یادداشت خصوصی «'.$memory['title'].'» فقط در محدوده حساب مالک به‌روزرسانی می‌شود. محتوای کامل در پیش‌نمایش نمایش داده نمی‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewDelete(User $actor, array $arguments): array
    {
        $data = $this->validatedDelete($arguments);
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);

        return [
            'operation' => 'delete',
            'scope' => 'private',
            'title' => (string) $memory['title'],
            'expected_updated_at' => (string) $memory['updated_at'],
            'expected_revision' => (string) $memory['revision'],
            'summary' => 'پس از تأیید صریح مالک، یادداشت خصوصی «'.$memory['title'].'» حذف خواهد شد. نسخه یادداشت پیش از اجرا دوباره بررسی می‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeCreate(User $actor, array $arguments, array $trustedContext): array
    {
        $data = $this->validatedCreate($arguments);
        $memory = $this->memories->create($actor, 'private', $data + [
            'conversation_id' => (int) ($trustedContext['conversation_id'] ?? 0) ?: null,
        ]);

        return [
            'status' => 'created',
            'scope' => 'private',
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
        $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at'], $data['expected_revision']);

        $updates = ['consent' => true];
        if (isset($data['title'])) {
            $updates['title'] = $data['title'];
        }
        if (isset($data['content'])) {
            $updates['content'] = $data['content'];
        }

        $memory = $this->memories->update($actor, $data['memory_id'], 'private', $updates);

        return [
            'status' => 'updated',
            'scope' => 'private',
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
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);
        $this->memories->delete($actor, $data['memory_id'], 'private');

        return [
            'status' => 'deleted',
            'scope' => 'private',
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
        $days = $arguments['expires_in_days'] ?? 90;

        if (! is_string($sourceType) || ! in_array($sourceType, ['manual', 'conversation', 'document'], true)) {
            throw ValidationException::withMessages(['source_type' => 'The memory source type is invalid.']);
        }
        if (! is_string($sensitivity) || ! in_array($sensitivity, ['normal', 'confidential'], true)) {
            throw ValidationException::withMessages(['sensitivity' => 'Private memory sensitivity is invalid.']);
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
        $this->assertArguments($arguments, ['memory_id', 'expected_updated_at', 'title', 'content', 'consent']);
        $id = $this->positiveId($arguments['memory_id'] ?? null);
        $revision = $this->requiredRevision($arguments['expected_updated_at'] ?? null);
        $title = array_key_exists('title', $arguments) ? $this->requiredText($arguments['title'], 'title', 120) : null;
        $content = array_key_exists('content', $arguments) ? $this->requiredText($arguments['content'], 'content', 4000) : null;

        if ($title === null && $content === null) {
            throw ValidationException::withMessages(['arguments' => 'At least a new title or content value is required.']);
        }
        $this->assertConsent($arguments['consent'] ?? null, 'consent');

        return [
            'memory_id' => $id,
            'expected_updated_at' => $revision,
            'expected_revision' => $this->requiredRevisionHash($arguments['expected_revision'] ?? null),
            'title' => $title,
            'content' => $content,
            'consent' => true,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array{memory_id: int, expected_updated_at: string}
     */
    private function validatedDelete(array $arguments): array
    {
        $this->assertArguments($arguments, ['memory_id', 'expected_updated_at', 'expected_revision', 'confirm_delete']);
        if (($arguments['confirm_delete'] ?? null) !== true) {
            throw ValidationException::withMessages(['confirm_delete' => 'Explicit confirmation is required before deleting a private memory.']);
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
            throw ValidationException::withMessages(['expected_revision' => 'A valid owner-scoped memory revision is required.']);
        }

        return $value;
    }

    private function currentMemory(User $actor, int $memoryId, string $expectedUpdatedAt, string $expectedRevision): array
    {
        $memory = $this->memories->find($actor, $memoryId, 'private');
        $updatedAt = (string) ($memory['updated_at'] ?? '');

        if ($updatedAt === '' || ! hash_equals($updatedAt, $expectedUpdatedAt)
            || ! hash_equals((string) ($memory['revision'] ?? ''), $expectedRevision)) {
            throw ValidationException::withMessages([
                'expected_updated_at' => 'The private memory changed after it was read. Read it again and request a new preview.',
            ]);
        }

        return $memory;
    }

    /** @param array<string, mixed> $arguments
     * @param list<string> $allowed
     */
    private function assertArguments(array $arguments, array $allowed): void
    {
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages(['arguments' => 'The action contains an unsupported argument.']);
            }
        }
    }

    private function positiveId(mixed $value): int
    {
        if (! is_int($value) || $value < 1) {
            throw ValidationException::withMessages(['memory_id' => 'A valid private memory identifier is required.']);
        }

        return $value;
    }

    private function requiredRevision(mixed $value): string
    {
        if (! is_string($value) || strlen($value) < 20 || strlen($value) > 40) {
            throw ValidationException::withMessages(['expected_updated_at' => 'A current private memory revision is required.']);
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
            throw ValidationException::withMessages([$attribute => 'Explicit user consent is required for private memory changes.']);
        }
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function privateConversationScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $conversationId = filter_var($trustedContext['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            || $this->currentTenant->id() !== null
            || $this->currentWorkspace->id() !== null
            || ! $actor instanceof User
            || ! is_int($conversationId)
            || $conversationId < 1) {
            throw new AuthorizationException('Private memory actions are available only in an authenticated private conversation.');
        }

        $conversation = $this->conversations->findFor($actor, $conversationId);
        if ($conversation->scope !== 'private' || (int) $conversation->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private conversation does not belong to the authenticated user.');
        }

        [$tenant, $workspace] = $this->personalOwnerWorkspace($actor);

        return [$actor, $tenant, $workspace];
    }

    /** @return array{0: Tenant, 1: Workspace} */
    private function personalOwnerWorkspace(User $actor): array
    {
        $tenant = $actor->personalTenant()->first();
        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The authenticated user does not own the Personal Finance scope required for private memory actions.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->exists()
            || ! $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('role', 'owner')
                ->wherePivot('status', 'active')
                ->exists()) {
            throw new AuthorizationException('An active owner membership in the private Personal Finance scope is required.');
        }

        return [$tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateActionScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ($trustedContext['personal_memory_private_action'] ?? false) !== true
            || ! $workspace->isPersonal()
            || (int) $tenant->personal_owner_id !== (int) $actor->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('A trusted active private memory owner scope is required.');
        }

        [$ownedTenant, $ownedWorkspace] = $this->personalOwnerWorkspace($actor);
        if ((int) $ownedTenant->getKey() !== (int) $tenant->getKey()
            || (int) $ownedWorkspace->getKey() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('The private memory action does not match the current owner scope.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @template T
     * @param array<string, mixed> $trustedContext
     * @param callable(): T $callback
     * @return T
     */
    private function withActiveScope(Tenant $tenant, Workspace $workspace, callable $callback): mixed
    {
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
}
],
                ],
            ],
        ];

        return [
            [
                ...$common,
                'key' => self::CREATE,
                'title' => 'ذخیره یادداشت در حافظه خصوصی',
                'description' => 'Create one private memory note for the authenticated account owner. This is available only in a private conversation and requires explicit consent in the arguments plus a separate approval of the exact preview. Content is encrypted at rest in the memory record and in the action lifecycle payload. Never store passwords, credentials, authentication codes or other restricted secrets.',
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
                        'scope' => ['type' => 'string', 'enum' => ['private']],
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
                'title' => 'به‌روزرسانی حافظه خصوصی',
                'description' => 'Update the title or content of one of the authenticated owner’s private memories. Requires the exact current updated_at revision, explicit consent and approval of the exact preview. It is unavailable in Workspace conversations and cannot update another user’s record.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['memory_id', 'expected_updated_at', 'consent'],
                    'properties' => [
                        'memory_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_updated_at' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 40],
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
                        'scope' => ['type' => 'string', 'enum' => ['private']],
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
                'title' => 'حذف یادداشت از حافظه خصوصی',
                'description' => 'Delete one private memory owned by the authenticated user. Requires an exact current updated_at revision, an explicit confirm_delete flag and a separate approval of the exact preview. It cannot delete Workspace memories or another user’s records.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['memory_id', 'expected_updated_at', 'confirm_delete'],
                    'properties' => [
                        'memory_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_updated_at' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 40],
                        'confirm_delete' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'scope', 'title'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['deleted']],
                        'scope' => ['type' => 'string', 'enum' => ['private']],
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
            'scope' => 'private',
            'title' => $data['title'],
            'sensitivity' => $data['sensitivity'],
            'retention_days' => $data['expires_in_days'],
            'content_characters' => mb_strlen($data['content'], 'UTF-8'),
            'summary' => 'یک یادداشت خصوصی با عنوان «'.$data['title'].'» با رضایت ثبت‌شده و مهلت نگهداری '.$data['expires_in_days'].' روز ایجاد می‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewUpdate(User $actor, array $arguments): array
    {
        $data = $this->validatedUpdate($arguments);
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);
        $title = $data['title'] ?? (string) $memory['title'];

        return [
            'operation' => 'update',
            'scope' => 'private',
            'title' => $title,
            'expected_updated_at' => (string) $memory['updated_at'],
            'summary' => 'یادداشت خصوصی «'.$memory['title'].'» فقط در محدوده حساب مالک به‌روزرسانی می‌شود. محتوای کامل در پیش‌نمایش نمایش داده نمی‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewDelete(User $actor, array $arguments): array
    {
        $data = $this->validatedDelete($arguments);
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);

        return [
            'operation' => 'delete',
            'scope' => 'private',
            'title' => (string) $memory['title'],
            'expected_updated_at' => (string) $memory['updated_at'],
            'summary' => 'پس از تأیید صریح مالک، یادداشت خصوصی «'.$memory['title'].'» حذف خواهد شد. نسخه یادداشت پیش از اجرا دوباره بررسی می‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeCreate(User $actor, array $arguments, array $trustedContext): array
    {
        $data = $this->validatedCreate($arguments);
        $memory = $this->memories->create($actor, 'private', $data + [
            'conversation_id' => (int) ($trustedContext['conversation_id'] ?? 0) ?: null,
        ]);

        return [
            'status' => 'created',
            'scope' => 'private',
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
        $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);

        $updates = ['consent' => true];
        if (isset($data['title'])) {
            $updates['title'] = $data['title'];
        }
        if (isset($data['content'])) {
            $updates['content'] = $data['content'];
        }

        $memory = $this->memories->update($actor, $data['memory_id'], 'private', $updates);

        return [
            'status' => 'updated',
            'scope' => 'private',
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
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);
        $this->memories->delete($actor, $data['memory_id'], 'private');

        return [
            'status' => 'deleted',
            'scope' => 'private',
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
        $days = $arguments['expires_in_days'] ?? 90;

        if (! is_string($sourceType) || ! in_array($sourceType, ['manual', 'conversation', 'document'], true)) {
            throw ValidationException::withMessages(['source_type' => 'The memory source type is invalid.']);
        }
        if (! is_string($sensitivity) || ! in_array($sensitivity, ['normal', 'confidential'], true)) {
            throw ValidationException::withMessages(['sensitivity' => 'Private memory sensitivity is invalid.']);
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
        $this->assertArguments($arguments, ['memory_id', 'expected_updated_at', 'title', 'content', 'consent']);
        $id = $this->positiveId($arguments['memory_id'] ?? null);
        $revision = $this->requiredRevision($arguments['expected_updated_at'] ?? null);
        $title = array_key_exists('title', $arguments) ? $this->requiredText($arguments['title'], 'title', 120) : null;
        $content = array_key_exists('content', $arguments) ? $this->requiredText($arguments['content'], 'content', 4000) : null;

        if ($title === null && $content === null) {
            throw ValidationException::withMessages(['arguments' => 'At least a new title or content value is required.']);
        }
        $this->assertConsent($arguments['consent'] ?? null, 'consent');

        return [
            'memory_id' => $id,
            'expected_updated_at' => $revision,
            'title' => $title,
            'content' => $content,
            'consent' => true,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array{memory_id: int, expected_updated_at: string}
     */
    private function validatedDelete(array $arguments): array
    {
        $this->assertArguments($arguments, ['memory_id', 'expected_updated_at', 'confirm_delete']);
        if (($arguments['confirm_delete'] ?? null) !== true) {
            throw ValidationException::withMessages(['confirm_delete' => 'Explicit confirmation is required before deleting a private memory.']);
        }

        return [
            'memory_id' => $this->positiveId($arguments['memory_id'] ?? null),
            'expected_updated_at' => $this->requiredRevision($arguments['expected_updated_at'] ?? null),
        ];
    }

    private function currentMemory(User $actor, int $memoryId, string $expectedUpdatedAt): array
    {
        $memory = $this->memories->find($actor, $memoryId, 'private');
        $updatedAt = (string) ($memory['updated_at'] ?? '');

        if ($updatedAt === '' || ! hash_equals($updatedAt, $expectedUpdatedAt)) {
            throw ValidationException::withMessages([
                'expected_updated_at' => 'The private memory changed after it was read. Read it again and request a new preview.',
            ]);
        }

        return $memory;
    }

    /** @param array<string, mixed> $arguments
     * @param list<string> $allowed
     */
    private function assertArguments(array $arguments, array $allowed): void
    {
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages(['arguments' => 'The action contains an unsupported argument.']);
            }
        }
    }

    private function positiveId(mixed $value): int
    {
        if (! is_int($value) || $value < 1) {
            throw ValidationException::withMessages(['memory_id' => 'A valid private memory identifier is required.']);
        }

        return $value;
    }

    private function requiredRevision(mixed $value): string
    {
        if (! is_string($value) || strlen($value) < 20 || strlen($value) > 40) {
            throw ValidationException::withMessages(['expected_updated_at' => 'A current private memory revision is required.']);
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
            throw ValidationException::withMessages([$attribute => 'Explicit user consent is required for private memory changes.']);
        }
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function privateConversationScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $conversationId = filter_var($trustedContext['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            || $this->currentTenant->id() !== null
            || $this->currentWorkspace->id() !== null
            || ! $actor instanceof User
            || ! is_int($conversationId)
            || $conversationId < 1) {
            throw new AuthorizationException('Private memory actions are available only in an authenticated private conversation.');
        }

        $conversation = $this->conversations->findFor($actor, $conversationId);
        if ($conversation->scope !== 'private' || (int) $conversation->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private conversation does not belong to the authenticated user.');
        }

        [$tenant, $workspace] = $this->personalOwnerWorkspace($actor);

        return [$actor, $tenant, $workspace];
    }

    /** @return array{0: Tenant, 1: Workspace} */
    private function personalOwnerWorkspace(User $actor): array
    {
        $tenant = $actor->personalTenant()->first();
        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The authenticated user does not own the Personal Finance scope required for private memory actions.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->exists()
            || ! $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('role', 'owner')
                ->wherePivot('status', 'active')
                ->exists()) {
            throw new AuthorizationException('An active owner membership in the private Personal Finance scope is required.');
        }

        return [$tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateActionScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ($trustedContext['personal_memory_private_action'] ?? false) !== true
            || ! $workspace->isPersonal()
            || (int) $tenant->personal_owner_id !== (int) $actor->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('A trusted active private memory owner scope is required.');
        }

        [$ownedTenant, $ownedWorkspace] = $this->personalOwnerWorkspace($actor);
        if ((int) $ownedTenant->getKey() !== (int) $tenant->getKey()
            || (int) $ownedWorkspace->getKey() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('The private memory action does not match the current owner scope.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @template T
     * @param array<string, mixed> $trustedContext
     * @param callable(): T $callback
     * @return T
     */
    private function withActiveScope(Tenant $tenant, Workspace $workspace, callable $callback): mixed
    {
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
}
],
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
                        'scope' => ['type' => 'string', 'enum' => ['private']],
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
                'title' => 'حذف یادداشت از حافظه خصوصی',
                'description' => 'Delete one private memory owned by the authenticated user. Requires an exact current updated_at revision, an explicit confirm_delete flag and a separate approval of the exact preview. It cannot delete Workspace memories or another user’s records.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['memory_id', 'expected_updated_at', 'confirm_delete'],
                    'properties' => [
                        'memory_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_updated_at' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 40],
                        'confirm_delete' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'scope', 'title'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['deleted']],
                        'scope' => ['type' => 'string', 'enum' => ['private']],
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
            'scope' => 'private',
            'title' => $data['title'],
            'sensitivity' => $data['sensitivity'],
            'retention_days' => $data['expires_in_days'],
            'content_characters' => mb_strlen($data['content'], 'UTF-8'),
            'summary' => 'یک یادداشت خصوصی با عنوان «'.$data['title'].'» با رضایت ثبت‌شده و مهلت نگهداری '.$data['expires_in_days'].' روز ایجاد می‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewUpdate(User $actor, array $arguments): array
    {
        $data = $this->validatedUpdate($arguments);
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);
        $title = $data['title'] ?? (string) $memory['title'];

        return [
            'operation' => 'update',
            'scope' => 'private',
            'title' => $title,
            'expected_updated_at' => (string) $memory['updated_at'],
            'summary' => 'یادداشت خصوصی «'.$memory['title'].'» فقط در محدوده حساب مالک به‌روزرسانی می‌شود. محتوای کامل در پیش‌نمایش نمایش داده نمی‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewDelete(User $actor, array $arguments): array
    {
        $data = $this->validatedDelete($arguments);
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);

        return [
            'operation' => 'delete',
            'scope' => 'private',
            'title' => (string) $memory['title'],
            'expected_updated_at' => (string) $memory['updated_at'],
            'summary' => 'پس از تأیید صریح مالک، یادداشت خصوصی «'.$memory['title'].'» حذف خواهد شد. نسخه یادداشت پیش از اجرا دوباره بررسی می‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeCreate(User $actor, array $arguments, array $trustedContext): array
    {
        $data = $this->validatedCreate($arguments);
        $memory = $this->memories->create($actor, 'private', $data + [
            'conversation_id' => (int) ($trustedContext['conversation_id'] ?? 0) ?: null,
        ]);

        return [
            'status' => 'created',
            'scope' => 'private',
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
        $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);

        $updates = ['consent' => true];
        if (isset($data['title'])) {
            $updates['title'] = $data['title'];
        }
        if (isset($data['content'])) {
            $updates['content'] = $data['content'];
        }

        $memory = $this->memories->update($actor, $data['memory_id'], 'private', $updates);

        return [
            'status' => 'updated',
            'scope' => 'private',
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
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);
        $this->memories->delete($actor, $data['memory_id'], 'private');

        return [
            'status' => 'deleted',
            'scope' => 'private',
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
        $days = $arguments['expires_in_days'] ?? 90;

        if (! is_string($sourceType) || ! in_array($sourceType, ['manual', 'conversation', 'document'], true)) {
            throw ValidationException::withMessages(['source_type' => 'The memory source type is invalid.']);
        }
        if (! is_string($sensitivity) || ! in_array($sensitivity, ['normal', 'confidential'], true)) {
            throw ValidationException::withMessages(['sensitivity' => 'Private memory sensitivity is invalid.']);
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
        $this->assertArguments($arguments, ['memory_id', 'expected_updated_at', 'title', 'content', 'consent']);
        $id = $this->positiveId($arguments['memory_id'] ?? null);
        $revision = $this->requiredRevision($arguments['expected_updated_at'] ?? null);
        $title = array_key_exists('title', $arguments) ? $this->requiredText($arguments['title'], 'title', 120) : null;
        $content = array_key_exists('content', $arguments) ? $this->requiredText($arguments['content'], 'content', 4000) : null;

        if ($title === null && $content === null) {
            throw ValidationException::withMessages(['arguments' => 'At least a new title or content value is required.']);
        }
        $this->assertConsent($arguments['consent'] ?? null, 'consent');

        return [
            'memory_id' => $id,
            'expected_updated_at' => $revision,
            'title' => $title,
            'content' => $content,
            'consent' => true,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array{memory_id: int, expected_updated_at: string}
     */
    private function validatedDelete(array $arguments): array
    {
        $this->assertArguments($arguments, ['memory_id', 'expected_updated_at', 'confirm_delete']);
        if (($arguments['confirm_delete'] ?? null) !== true) {
            throw ValidationException::withMessages(['confirm_delete' => 'Explicit confirmation is required before deleting a private memory.']);
        }

        return [
            'memory_id' => $this->positiveId($arguments['memory_id'] ?? null),
            'expected_updated_at' => $this->requiredRevision($arguments['expected_updated_at'] ?? null),
        ];
    }

    private function currentMemory(User $actor, int $memoryId, string $expectedUpdatedAt): array
    {
        $memory = $this->memories->find($actor, $memoryId, 'private');
        $updatedAt = (string) ($memory['updated_at'] ?? '');

        if ($updatedAt === '' || ! hash_equals($updatedAt, $expectedUpdatedAt)) {
            throw ValidationException::withMessages([
                'expected_updated_at' => 'The private memory changed after it was read. Read it again and request a new preview.',
            ]);
        }

        return $memory;
    }

    /** @param array<string, mixed> $arguments
     * @param list<string> $allowed
     */
    private function assertArguments(array $arguments, array $allowed): void
    {
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages(['arguments' => 'The action contains an unsupported argument.']);
            }
        }
    }

    private function positiveId(mixed $value): int
    {
        if (! is_int($value) || $value < 1) {
            throw ValidationException::withMessages(['memory_id' => 'A valid private memory identifier is required.']);
        }

        return $value;
    }

    private function requiredRevision(mixed $value): string
    {
        if (! is_string($value) || strlen($value) < 20 || strlen($value) > 40) {
            throw ValidationException::withMessages(['expected_updated_at' => 'A current private memory revision is required.']);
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
            throw ValidationException::withMessages([$attribute => 'Explicit user consent is required for private memory changes.']);
        }
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function privateConversationScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $conversationId = filter_var($trustedContext['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            || $this->currentTenant->id() !== null
            || $this->currentWorkspace->id() !== null
            || ! $actor instanceof User
            || ! is_int($conversationId)
            || $conversationId < 1) {
            throw new AuthorizationException('Private memory actions are available only in an authenticated private conversation.');
        }

        $conversation = $this->conversations->findFor($actor, $conversationId);
        if ($conversation->scope !== 'private' || (int) $conversation->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private conversation does not belong to the authenticated user.');
        }

        [$tenant, $workspace] = $this->personalOwnerWorkspace($actor);

        return [$actor, $tenant, $workspace];
    }

    /** @return array{0: Tenant, 1: Workspace} */
    private function personalOwnerWorkspace(User $actor): array
    {
        $tenant = $actor->personalTenant()->first();
        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The authenticated user does not own the Personal Finance scope required for private memory actions.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->exists()
            || ! $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('role', 'owner')
                ->wherePivot('status', 'active')
                ->exists()) {
            throw new AuthorizationException('An active owner membership in the private Personal Finance scope is required.');
        }

        return [$tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateActionScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ($trustedContext['personal_memory_private_action'] ?? false) !== true
            || ! $workspace->isPersonal()
            || (int) $tenant->personal_owner_id !== (int) $actor->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('A trusted active private memory owner scope is required.');
        }

        [$ownedTenant, $ownedWorkspace] = $this->personalOwnerWorkspace($actor);
        if ((int) $ownedTenant->getKey() !== (int) $tenant->getKey()
            || (int) $ownedWorkspace->getKey() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('The private memory action does not match the current owner scope.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @template T
     * @param array<string, mixed> $trustedContext
     * @param callable(): T $callback
     * @return T
     */
    private function withActiveScope(Tenant $tenant, Workspace $workspace, callable $callback): mixed
    {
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
}
],
                ],
            ],
        ];

        return [
            [
                ...$common,
                'key' => self::CREATE,
                'title' => 'ذخیره یادداشت در حافظه خصوصی',
                'description' => 'Create one private memory note for the authenticated account owner. This is available only in a private conversation and requires explicit consent in the arguments plus a separate approval of the exact preview. Content is encrypted at rest in the memory record and in the action lifecycle payload. Never store passwords, credentials, authentication codes or other restricted secrets.',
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
                        'scope' => ['type' => 'string', 'enum' => ['private']],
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
                'title' => 'به‌روزرسانی حافظه خصوصی',
                'description' => 'Update the title or content of one of the authenticated owner’s private memories. Requires the exact current updated_at revision, explicit consent and approval of the exact preview. It is unavailable in Workspace conversations and cannot update another user’s record.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['memory_id', 'expected_updated_at', 'consent'],
                    'properties' => [
                        'memory_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_updated_at' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 40],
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
                        'scope' => ['type' => 'string', 'enum' => ['private']],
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
                'title' => 'حذف یادداشت از حافظه خصوصی',
                'description' => 'Delete one private memory owned by the authenticated user. Requires an exact current updated_at revision, an explicit confirm_delete flag and a separate approval of the exact preview. It cannot delete Workspace memories or another user’s records.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['memory_id', 'expected_updated_at', 'confirm_delete'],
                    'properties' => [
                        'memory_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_updated_at' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 40],
                        'confirm_delete' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'scope', 'title'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['deleted']],
                        'scope' => ['type' => 'string', 'enum' => ['private']],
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
            'scope' => 'private',
            'title' => $data['title'],
            'sensitivity' => $data['sensitivity'],
            'retention_days' => $data['expires_in_days'],
            'content_characters' => mb_strlen($data['content'], 'UTF-8'),
            'summary' => 'یک یادداشت خصوصی با عنوان «'.$data['title'].'» با رضایت ثبت‌شده و مهلت نگهداری '.$data['expires_in_days'].' روز ایجاد می‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewUpdate(User $actor, array $arguments): array
    {
        $data = $this->validatedUpdate($arguments);
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);
        $title = $data['title'] ?? (string) $memory['title'];

        return [
            'operation' => 'update',
            'scope' => 'private',
            'title' => $title,
            'expected_updated_at' => (string) $memory['updated_at'],
            'summary' => 'یادداشت خصوصی «'.$memory['title'].'» فقط در محدوده حساب مالک به‌روزرسانی می‌شود. محتوای کامل در پیش‌نمایش نمایش داده نمی‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewDelete(User $actor, array $arguments): array
    {
        $data = $this->validatedDelete($arguments);
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);

        return [
            'operation' => 'delete',
            'scope' => 'private',
            'title' => (string) $memory['title'],
            'expected_updated_at' => (string) $memory['updated_at'],
            'summary' => 'پس از تأیید صریح مالک، یادداشت خصوصی «'.$memory['title'].'» حذف خواهد شد. نسخه یادداشت پیش از اجرا دوباره بررسی می‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeCreate(User $actor, array $arguments, array $trustedContext): array
    {
        $data = $this->validatedCreate($arguments);
        $memory = $this->memories->create($actor, 'private', $data + [
            'conversation_id' => (int) ($trustedContext['conversation_id'] ?? 0) ?: null,
        ]);

        return [
            'status' => 'created',
            'scope' => 'private',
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
        $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);

        $updates = ['consent' => true];
        if (isset($data['title'])) {
            $updates['title'] = $data['title'];
        }
        if (isset($data['content'])) {
            $updates['content'] = $data['content'];
        }

        $memory = $this->memories->update($actor, $data['memory_id'], 'private', $updates);

        return [
            'status' => 'updated',
            'scope' => 'private',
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
        $memory = $this->currentMemory($actor, $data['memory_id'], $data['expected_updated_at']);
        $this->memories->delete($actor, $data['memory_id'], 'private');

        return [
            'status' => 'deleted',
            'scope' => 'private',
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
        $days = $arguments['expires_in_days'] ?? 90;

        if (! is_string($sourceType) || ! in_array($sourceType, ['manual', 'conversation', 'document'], true)) {
            throw ValidationException::withMessages(['source_type' => 'The memory source type is invalid.']);
        }
        if (! is_string($sensitivity) || ! in_array($sensitivity, ['normal', 'confidential'], true)) {
            throw ValidationException::withMessages(['sensitivity' => 'Private memory sensitivity is invalid.']);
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
        $this->assertArguments($arguments, ['memory_id', 'expected_updated_at', 'title', 'content', 'consent']);
        $id = $this->positiveId($arguments['memory_id'] ?? null);
        $revision = $this->requiredRevision($arguments['expected_updated_at'] ?? null);
        $title = array_key_exists('title', $arguments) ? $this->requiredText($arguments['title'], 'title', 120) : null;
        $content = array_key_exists('content', $arguments) ? $this->requiredText($arguments['content'], 'content', 4000) : null;

        if ($title === null && $content === null) {
            throw ValidationException::withMessages(['arguments' => 'At least a new title or content value is required.']);
        }
        $this->assertConsent($arguments['consent'] ?? null, 'consent');

        return [
            'memory_id' => $id,
            'expected_updated_at' => $revision,
            'title' => $title,
            'content' => $content,
            'consent' => true,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array{memory_id: int, expected_updated_at: string}
     */
    private function validatedDelete(array $arguments): array
    {
        $this->assertArguments($arguments, ['memory_id', 'expected_updated_at', 'confirm_delete']);
        if (($arguments['confirm_delete'] ?? null) !== true) {
            throw ValidationException::withMessages(['confirm_delete' => 'Explicit confirmation is required before deleting a private memory.']);
        }

        return [
            'memory_id' => $this->positiveId($arguments['memory_id'] ?? null),
            'expected_updated_at' => $this->requiredRevision($arguments['expected_updated_at'] ?? null),
        ];
    }

    private function currentMemory(User $actor, int $memoryId, string $expectedUpdatedAt): array
    {
        $memory = $this->memories->find($actor, $memoryId, 'private');
        $updatedAt = (string) ($memory['updated_at'] ?? '');

        if ($updatedAt === '' || ! hash_equals($updatedAt, $expectedUpdatedAt)) {
            throw ValidationException::withMessages([
                'expected_updated_at' => 'The private memory changed after it was read. Read it again and request a new preview.',
            ]);
        }

        return $memory;
    }

    /** @param array<string, mixed> $arguments
     * @param list<string> $allowed
     */
    private function assertArguments(array $arguments, array $allowed): void
    {
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages(['arguments' => 'The action contains an unsupported argument.']);
            }
        }
    }

    private function positiveId(mixed $value): int
    {
        if (! is_int($value) || $value < 1) {
            throw ValidationException::withMessages(['memory_id' => 'A valid private memory identifier is required.']);
        }

        return $value;
    }

    private function requiredRevision(mixed $value): string
    {
        if (! is_string($value) || strlen($value) < 20 || strlen($value) > 40) {
            throw ValidationException::withMessages(['expected_updated_at' => 'A current private memory revision is required.']);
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
            throw ValidationException::withMessages([$attribute => 'Explicit user consent is required for private memory changes.']);
        }
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function privateConversationScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $conversationId = filter_var($trustedContext['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            || $this->currentTenant->id() !== null
            || $this->currentWorkspace->id() !== null
            || ! $actor instanceof User
            || ! is_int($conversationId)
            || $conversationId < 1) {
            throw new AuthorizationException('Private memory actions are available only in an authenticated private conversation.');
        }

        $conversation = $this->conversations->findFor($actor, $conversationId);
        if ($conversation->scope !== 'private' || (int) $conversation->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private conversation does not belong to the authenticated user.');
        }

        [$tenant, $workspace] = $this->personalOwnerWorkspace($actor);

        return [$actor, $tenant, $workspace];
    }

    /** @return array{0: Tenant, 1: Workspace} */
    private function personalOwnerWorkspace(User $actor): array
    {
        $tenant = $actor->personalTenant()->first();
        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The authenticated user does not own the Personal Finance scope required for private memory actions.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->exists()
            || ! $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('role', 'owner')
                ->wherePivot('status', 'active')
                ->exists()) {
            throw new AuthorizationException('An active owner membership in the private Personal Finance scope is required.');
        }

        return [$tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateActionScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ($trustedContext['personal_memory_private_action'] ?? false) !== true
            || ! $workspace->isPersonal()
            || (int) $tenant->personal_owner_id !== (int) $actor->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('A trusted active private memory owner scope is required.');
        }

        [$ownedTenant, $ownedWorkspace] = $this->personalOwnerWorkspace($actor);
        if ((int) $ownedTenant->getKey() !== (int) $tenant->getKey()
            || (int) $ownedWorkspace->getKey() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('The private memory action does not match the current owner scope.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @template T
     * @param array<string, mixed> $trustedContext
     * @param callable(): T $callback
     * @return T
     */
    private function withActiveScope(Tenant $tenant, Workspace $workspace, callable $callback): mixed
    {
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
}
