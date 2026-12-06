<?php

namespace App\Services\DataExchange;

interface ExportAdapter
{
    public function key(): string;

    public function label(): string;

    /**
     * @return array<string, string>
     */
    public function columns(): array;

    public function permission(): string;

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int>|null  $allowedBranchIds
     * @return iterable<array<string, mixed>>
     */
    public function rows(int $tenantId, int $workspaceId, array $filters, ?array $allowedBranchIds): iterable;
}
