<?php

namespace App\Ai\Memory;

use App\Ai\Knowledge\AiWorkspaceAccess;
use App\Ai\Memory\Models\AiPrivateMemory;
use App\Ai\Memory\Models\AiWorkspaceMemory;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MemoryService
{
    private const PRIVATE_RETENTION_DAYS = 90;

    private const WORKSPACE_RETENTION_DAYS = 180;

    public function __construct(
        private readonly AiWorkspaceAccess $access,
    ) {}

    /** @return array{scope: string, items: array<int, array<string, mixed>>} */
    public function list(User $user, string $scope): array
    {
        $this->assertAccountEnabled($user);
        $this->assertScope($scope);

        if ($scope === 'private') {
            $query = AiPrivateMemory::query()->where('user_id', $user->getKey());
        } else {
            $workspace = $this->access->assertCanView($user);
            $query = AiWorkspaceMemory::query()
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->getKey());

            if (! $this->access->canManage($user)) {
                $query->where('sensitivity', 'normal');
            }
        }

        $items = $query->where('expires_at', '>', now())
            ->orderByDesc('updated_at')->limit(100)->get()
            ->map(fn (Model $memory): array => $this->present($memory, $scope))
            ->all();

        return ['scope' => $scope, 'items' => $items];
    }

    public function find(User $user, int $memoryId, string $scope): array
    {
        $this->assertAccountEnabled($user);
        $this->assertScope($scope);

        if ($scope === 'private') {
            $memory = AiPrivateMemory::query()
                ->where('user_id', $user->getKey())
                ->where('expires_at', '>', now())
                ->findOrFail($memoryId);
        } else {
            $workspace = $this->access->assertCanView($user);
            $query = AiWorkspaceMemory::query()
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->getKey())
                ->where('expires_at', '>', now());

            if (! $this->access->canManage($user)) {
                $query->where('sensitivity', 'normal');
            }

            $memory = $query->findOrFail($memoryId);
        }

        return $this->present($memory, $scope);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(User $user, string $scope, array $data): array
    {
        $this->assertScope($scope);
        $this->assertConsent($data);
        $attributes = $this->sharedAttributes($data, $scope);

        return DB::transaction(function () use ($user, $scope, $data, $attributes): array {
            $this->assertAccountEnabled($user, true);

            if ($scope === 'private') {
                $memory = AiPrivateMemory::query()->create($attributes + [
                    'user_id' => $user->getKey(),
                    'conversation_id' => $data['conversation_id'] ?? null,
                ]);
            } else {
                $workspace = $this->access->assertCanManage($user);
                $memory = AiWorkspaceMemory::query()->create($attributes + [
                    'tenant_id' => $workspace->tenant_id,
                    'workspace_id' => $workspace->getKey(),
                    'created_by' => $user->getKey(),
                ]);
            }

            return $this->present($memory, $scope);
        }, 3);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(User $user, int $memoryId, string $scope, array $data): array
    {
        $this->assertScope($scope);
        $this->assertConsent($data);

        return DB::transaction(function () use ($user, $memoryId, $scope, $data): array {
            $this->assertAccountEnabled($user, true);

            if ($scope === 'private') {
                $memory = AiPrivateMemory::query()
                    ->where('user_id', $user->getKey())
                    ->findOrFail($memoryId);
            } else {
                $workspace = $this->access->assertCanManage($user);
                $memory = AiWorkspaceMemory::query()
                    ->where('tenant_id', $workspace->tenant_id)
                    ->where('workspace_id', $workspace->getKey())
                    ->findOrFail($memoryId);
            }

            $updates = [];
            foreach (['title', 'content', 'source_type', 'source_id', 'source_title', 'sensitivity'] as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = $data[$field];
                }
            }

            if (array_key_exists('expires_in_days', $data)) {
                $updates['expires_at'] = now()->addDays((int) $data['expires_in_days']);
            }

            if ($updates !== []) {
                $updates['consent_granted_at'] = now();
                $memory->fill($updates)->save();
            }

            return $this->present($memory->fresh(), $scope);
        }, 3);
    }

    /**
     * Atomically update a memory only when the owner, scope and content-bound revision still match.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateIfRevision(
        User $user,
        int $memoryId,
        string $scope,
        string $expectedUpdatedAt,
        string $expectedRevision,
        array $data,
    ): array {
        $this->assertAccountEnabled($user);
        $this->assertScope($scope);
        $this->assertConsent($data);

        return DB::transaction(function () use (
            $user,
            $memoryId,
            $scope,
            $expectedUpdatedAt,
            $expectedRevision,
            $data,
        ): array {
            $this->assertAccountEnabled($user, true);

            if ($scope === 'private') {
                $memory = AiPrivateMemory::query()
                    ->where('user_id', $user->getKey())
                    ->where('expires_at', '>', now())
                    ->lockForUpdate()
                    ->findOrFail($memoryId);
            } else {
                $workspace = $this->access->assertCanManage($user);
                $memory = AiWorkspaceMemory::query()
                    ->where('tenant_id', $workspace->tenant_id)
                    ->where('workspace_id', $workspace->getKey())
                    ->where('expires_at', '>', now())
                    ->lockForUpdate()
                    ->findOrFail($memoryId);
            }

            $this->assertRevisionMatches($memory, $scope, $expectedUpdatedAt, $expectedRevision);

            $updates = [];
            foreach (['title', 'content', 'source_type', 'source_id', 'source_title', 'sensitivity'] as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = $data[$field];
                }
            }

            if (array_key_exists('expires_in_days', $data)) {
                $updates['expires_at'] = now()->addDays((int) $data['expires_in_days']);
            }

            if ($updates !== []) {
                $updates['consent_granted_at'] = now();
                $memory->fill($updates)->save();
            }

            return $this->present($memory->fresh(), $scope);
        }, 3);
    }

    /**
     * Atomically delete a memory only when the owner, scope and content-bound revision still match.
     *
     * @return array<string, mixed> The deleted record snapshot for a minimal audit/result response.
     */
    public function deleteIfRevision(
        User $user,
        int $memoryId,
        string $scope,
        string $expectedUpdatedAt,
        string $expectedRevision,
    ): array {
        $this->assertAccountEnabled($user);
        $this->assertScope($scope);

        return DB::transaction(function () use (
            $user,
            $memoryId,
            $scope,
            $expectedUpdatedAt,
            $expectedRevision,
        ): array {
            $this->assertAccountEnabled($user, true);

            if ($scope === 'private') {
                $memory = AiPrivateMemory::query()
                    ->where('user_id', $user->getKey())
                    ->where('expires_at', '>', now())
                    ->lockForUpdate()
                    ->findOrFail($memoryId);
            } else {
                $workspace = $this->access->assertCanManage($user);
                $memory = AiWorkspaceMemory::query()
                    ->where('tenant_id', $workspace->tenant_id)
                    ->where('workspace_id', $workspace->getKey())
                    ->where('expires_at', '>', now())
                    ->lockForUpdate()
                    ->findOrFail($memoryId);
            }

            $this->assertRevisionMatches($memory, $scope, $expectedUpdatedAt, $expectedRevision);
            $snapshot = $this->present($memory, $scope);
            $memory->delete();

            return $snapshot;
        }, 3);
    }

    private function assertRevisionMatches(
        Model $memory,
        string $scope,
        string $expectedUpdatedAt,
        string $expectedRevision,
    ): void {
        $actualUpdatedAt = $memory->updated_at?->toISOString() ?? '';
        $actualRevision = $this->revisionFingerprint($memory, $scope);

        if ($actualUpdatedAt === ''
            || ! hash_equals($actualUpdatedAt, $expectedUpdatedAt)
            || ! hash_equals($actualRevision, $expectedRevision)) {
            throw ValidationException::withMessages([
                'expected_revision' => 'The memory changed after it was read. Read it again and request a new preview.',
            ]);
        }
    }

    public function delete(User $user, int $memoryId, string $scope): void
    {
        $this->assertScope($scope);

        DB::transaction(function () use ($user, $memoryId, $scope): void {
            $this->assertAccountEnabled($user, true);

            if ($scope === 'private') {
                AiPrivateMemory::query()
                    ->where('user_id', $user->getKey())
                    ->findOrFail($memoryId)->delete();

                return;
            }

            $workspace = $this->access->assertCanManage($user);
            AiWorkspaceMemory::query()
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->getKey())
                ->findOrFail($memoryId)->delete();
        }, 3);
    }

    private function assertAccountEnabled(User $user, bool $forWrite = false): void
    {
        $accountQuery = DB::table('users')
            ->where('id', $user->getKey());

        if ($forWrite && DB::transactionLevel() > 0) {
            $accountQuery->lockForUpdate();
        }

        $account = $accountQuery->first(['disabled_at']);

        if ($account === null || $account->disabled_at !== null) {
            throw new AuthorizationException('Disabled accounts cannot access AI memory.');
        }
    }

    private function assertScope(string $scope): void
    {
        if (! in_array($scope, ['private', 'workspace'], true)) {
            throw ValidationException::withMessages([
                'scope' => 'Memory scope must be private or workspace.',
            ]);
        }
    }

    /** @param array<string, mixed> $data */
    private function assertConsent(array $data): void
    {
        if (! in_array($data['consent'] ?? null, [true, 1, '1', 'yes', 'on'], true)) {
            throw ValidationException::withMessages([
                'consent' => 'Explicit consent is required before storing persistent memory.',
            ]);
        }

        $sensitivity = $data['sensitivity'] ?? 'normal';

        if ($sensitivity === 'restricted') {
            throw ValidationException::withMessages([
                'sensitivity' => 'Restricted secrets and credentials must not be stored in AI memory.',
            ]);
        }

        if (! in_array($sensitivity, ['normal', 'confidential'], true)) {
            throw ValidationException::withMessages([
                'sensitivity' => 'Memory sensitivity must be normal or confidential.',
            ]);
        }

        if (! in_array($data['source_type'] ?? 'manual', ['manual', 'conversation', 'document'], true)) {
            throw ValidationException::withMessages([
                'source_type' => 'Memory source type is invalid.',
            ]);
        }
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function sharedAttributes(array $data, string $scope): array
    {
        $days = (int) ($data['expires_in_days'] ?? (
            $scope === 'private' ? self::PRIVATE_RETENTION_DAYS : self::WORKSPACE_RETENTION_DAYS
        ));
        $days = max(1, min(365, $days));

        return [
            'title' => $data['title'],
            'content' => $data['content'],
            'source_type' => $data['source_type'] ?? 'manual',
            'source_id' => $data['source_id'] ?? null,
            'source_title' => $data['source_title'] ?? null,
            'sensitivity' => $data['sensitivity'] ?? 'normal',
            'consent_granted_at' => now(),
            'expires_at' => now()->addDays($days),
            'metadata' => [],
        ];
    }

    private function revisionFingerprint(Model $memory, string $scope): string
    {
        $revisionPayload = implode("\0", [
            $scope,
            (string) $memory->getKey(),
            (string) ($memory->user_id ?? ''),
            (string) ($memory->tenant_id ?? ''),
            (string) ($memory->workspace_id ?? ''),
            (string) $memory->title,
            (string) $memory->content,
            (string) ($memory->source_type ?? ''),
            (string) ($memory->source_id ?? ''),
            (string) ($memory->source_title ?? ''),
            (string) ($memory->sensitivity ?? ''),
            $memory->consent_granted_at?->toISOString() ?? '',
            $memory->expires_at?->toISOString() ?? '',
            $memory->updated_at?->toISOString() ?? '',
        ]);

        return hash_hmac('sha256', $revisionPayload, (string) config('app.key'));
    }

    /** @return array<string, mixed> */
    private function present(Model $memory, string $scope): array
    {
        return [
            'id' => (int) $memory->getKey(),
            'scope' => $scope,
            'title' => $memory->title,
            'content' => $memory->content,
            'source' => [
                'type' => $memory->source_type,
                'id' => $memory->source_id,
                'title' => $memory->source_title,
            ],
            'sensitivity' => $memory->sensitivity,
            'consent_granted_at' => $memory->consent_granted_at?->toISOString(),
            'expires_at' => $memory->expires_at?->toISOString(),
            'updated_at' => $memory->updated_at?->toISOString(),
            'revision' => $this->revisionFingerprint($memory, $scope),
        ];
    }
}
