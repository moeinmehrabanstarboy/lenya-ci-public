<?php

namespace App\Services\Workspaces;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

final class AutomaticBusinessResourceCodeGenerator
{
    /**
     * @var array<string, array{column: string, filters: list<string>}>
     */
    private const RESOURCE_TABLES = [
        'branches' => ['column' => 'code', 'filters' => ['organization_id']],
        'gaming_stations' => ['column' => 'code', 'filters' => ['branch_id']],
        'gaming_tariffs' => ['column' => 'code', 'filters' => ['branch_id']],
        'gaming_time_packages' => ['column' => 'code', 'filters' => ['branch_id']],
        'gaming_catalog_services' => ['column' => 'code', 'filters' => ['branch_id']],
        'hospitality_room_types' => ['column' => 'code', 'filters' => []],
        'operations_parties' => ['column' => 'code', 'filters' => []],
        'operations_units' => ['column' => 'code', 'filters' => []],
        'operations_products' => ['column' => 'sku', 'filters' => []],
        'operations_warehouses' => ['column' => 'code', 'filters' => []],
        'operations_price_lists' => ['column' => 'code', 'filters' => []],
        'cost_centers' => ['column' => 'code', 'filters' => []],
        'manufacturing_work_centers' => ['column' => 'code', 'filters' => []],
        'manufacturing_work_stations' => ['column' => 'code', 'filters' => ['work_center_id']],
        'project_accounting_projects' => ['column' => 'code', 'filters' => []],
        'project_accounting_stages' => ['column' => 'code', 'filters' => ['project_id']],
    ];

    /**
     * Generate the next identifier inside the caller's existing transaction.
     *
     * @param  array<string, int|null>  $filters
     */
    public function next(
        int $tenantId,
        int $workspaceId,
        string $scopeKey,
        string $resourceKey,
        string $prefix,
        string $table,
        string $column,
        array $filters = [],
    ): string {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Automatic resource codes must be generated inside a database transaction.');
        }

        $definition = self::RESOURCE_TABLES[$table] ?? null;

        if ($definition === null
            || $definition['column'] !== $column
            || array_diff(array_keys($filters), $definition['filters']) !== []
            || preg_match('/^[A-Z0-9][A-Z0-9-]{0,17}$/', $prefix) !== 1
            || preg_match('/^[a-z0-9._:-]{1,100}$/', $scopeKey) !== 1
            || preg_match('/^[a-z0-9._:-]{1,80}$/', $resourceKey) !== 1) {
            throw new InvalidArgumentException('Unsupported automatic resource code definition.');
        }

        foreach ($filters as $value) {
            if ($value !== null && (! is_int($value) || $value < 1)) {
                throw new InvalidArgumentException('Resource code scope filters must be positive integer IDs or null.');
            }
        }

        $counterQuery = DB::table('business_resource_code_counters')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('scope_key', $scopeKey)
            ->where('resource_key', $resourceKey);

        $counter = (clone $counterQuery)->lockForUpdate()->first();

        if (! $counter) {
            $initialNumber = $this->highestExistingNumber(
                $tenantId,
                $workspaceId,
                $prefix,
                $table,
                $column,
                $filters,
            );

            DB::table('business_resource_code_counters')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'scope_key' => $scopeKey,
                'resource_key' => $resourceKey,
                'last_number' => $initialNumber,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $counter = (clone $counterQuery)->lockForUpdate()->first();
        }

        if (! $counter) {
            throw new LogicException('The automatic resource code counter could not be initialized.');
        }

        // Include legacy/manual codes that may have been added after the
        // counter was created. Deleted records do not cause numbers to be reused.
        $nextNumber = max(
            (int) $counter->last_number,
            $this->highestExistingNumber(
                $tenantId,
                $workspaceId,
                $prefix,
                $table,
                $column,
                $filters,
            ),
        ) + 1;

        do {
            $candidate = $prefix.'-'.str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT);
            $query = $this->scopedResourceQuery(
                $tenantId,
                $workspaceId,
                $table,
                $column,
                $filters,
            );

            if (! $query->where($column, $candidate)->exists()) {
                break;
            }

            $nextNumber++;
        } while (true);

        DB::table('business_resource_code_counters')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('scope_key', $scopeKey)
            ->where('resource_key', $resourceKey)
            ->update([
                'last_number' => $nextNumber,
                'updated_at' => now(),
            ]);

        return $candidate;
    }

    /**
     * @param  array<string, int|null>  $filters
     */
    private function highestExistingNumber(
        int $tenantId,
        int $workspaceId,
        string $prefix,
        string $table,
        string $column,
        array $filters,
    ): int {
        $pattern = '/^'.preg_quote($prefix, '/').'-(\d+)$/';
        $codes = $this->scopedResourceQuery(
            $tenantId,
            $workspaceId,
            $table,
            $column,
            $filters,
        )
            ->where($column, 'like', $prefix.'-%')
            ->pluck($column);

        $highest = 0;

        foreach ($codes as $code) {
            if (preg_match($pattern, strtoupper((string) $code), $matches) === 1) {
                $highest = max($highest, (int) $matches[1]);
            }
        }

        return $highest;
    }

    /**
     * @param  array<string, int|null>  $filters
     */
    private function scopedResourceQuery(
        int $tenantId,
        int $workspaceId,
        string $table,
        string $column,
        array $filters,
    ): Builder {
        $query = DB::table($table)
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId);

        foreach ($filters as $filter => $value) {
            if ($value === null) {
                $query->whereNull($filter);
            } else {
                $query->where($filter, $value);
            }
        }

        return $query;
    }
}
