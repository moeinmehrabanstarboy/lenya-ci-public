<?php

namespace App\Services\DataExchange;

use App\Models\User;
use App\Services\Operations\SharedOperationsService;

/**
 * Optional import capability for resources where several file rows form one
 * domain document. Non-batch adapters keep the existing per-row contract.
 */
interface BatchImportAdapter extends ImportAdapter
{
    /**
     * Return a stable, non-reversible key shared by all rows of one document.
     * Null means the row cannot participate in a grouped document.
     *
     * @param array<string, string> $mapped
     */
    public function groupKey(array $mapped): ?string;

    /**
     * @param list<array<string, string>> $rows
     * @return array<string, array<int, string>>
     */
    public function validateGroup(array $rows, int $tenantId, int $workspaceId): array;

    /**
     * @param list<array<string, string>> $rows
     * @return array{status:string,resource_id:?int,errors:array<string,array<int,string>>}
     */
    public function importGroup(
        SharedOperationsService $operations,
        int $workspaceId,
        User $actor,
        array $rows,
        ?object $duplicate,
        string $duplicatePolicy,
        string $idempotencyKey,
    ): array;
}
