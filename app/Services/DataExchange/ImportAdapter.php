<?php

namespace App\Services\DataExchange;

use App\Models\User;
use App\Services\Operations\SharedOperationsService;

interface ImportAdapter
{
    public function key(): string;

    /**
     * @return array<string, string>
     */
    public function fields(): array;

    /**
     * @return array<int, string>
     */
    public function requiredFields(): array;

    /**
     * @param  array<string, string>  $mapped
     * @return array<string, array<int, string>>
     */
    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array;

    /**
     * @param  array<string, string>  $mapped
     */
    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object;

    /**
     * @param  array<string, string>  $mapped
     */
    public function importRow(
        SharedOperationsService $operations,
        int $workspaceId,
        User $actor,
        array $mapped,
        ?object $duplicate,
        string $duplicatePolicy,
        string $idempotencyKey,
    ): array;
}
