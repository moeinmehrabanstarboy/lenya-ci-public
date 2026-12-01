<?php

namespace App\Database\Eloquent;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Eloquent builder that preserves the active Tenant boundary for bulk writes.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 * @extends Builder<TModel>
 */
class TenantScopedBuilder extends Builder
{
    public function update(array $values)
    {
        if (array_key_exists('tenant_id', $values)) {
            throw new AuthorizationException(
                'Tenant ownership cannot be changed through a bulk update.'
            );
        }

        return parent::update($values);
    }

    public function insert(array $values): bool
    {
        return $this->toBase()->insert($this->tenantRows($values));
    }

    public function insertGetId(array $values, $sequence = null): int
    {
        $rows = $this->tenantRows($values);

        if (count($rows) !== 1) {
            throw new InvalidArgumentException(
                'insertGetId accepts exactly one tenant-owned record.'
            );
        }

        return (int) $this->toBase()->insertGetId($rows[0], $sequence);
    }

    public function insertOrIgnore(array $values): int
    {
        return $this->toBase()->insertOrIgnore($this->tenantRows($values));
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        if ($values === []) {
            return 0;
        }

        $rows = $this->tenantRows($values);
        $uniqueColumns = is_array($uniqueBy) ? $uniqueBy : [$uniqueBy];

        if (! in_array('tenant_id', $uniqueColumns, true)) {
            throw new AuthorizationException(
                'Tenant-owned upserts must include tenant_id in their conflict key.'
            );
        }

        if ($update !== null && in_array('tenant_id', $update, true)) {
            throw new AuthorizationException(
                'Tenant ownership cannot be changed through an upsert.'
            );
        }

        $update ??= array_values(array_diff(
            array_keys($rows[0]),
            ['tenant_id'],
        ));

        return parent::upsert($rows, $uniqueColumns, $update);
    }

    public function updateOrInsert(array $attributes, array $values = [])
    {
        throw new AuthorizationException(
            'Use tenant-scoped model create/update operations instead of updateOrInsert.'
        );
    }

    public function insertUsing(array $columns, $query)
    {
        throw new AuthorizationException(
            'Insert-from-query is disabled for tenant-owned Eloquent models.'
        );
    }

    public function insertOrIgnoreUsing(array $columns, $query)
    {
        throw new AuthorizationException(
            'Insert-from-query is disabled for tenant-owned Eloquent models.'
        );
    }

    public function truncate()
    {
        throw new AuthorizationException(
            'Truncating tenant-owned tables through Eloquent is not permitted.'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tenantRows(array $values): array
    {
        $tenantId = app(CurrentTenant::class)->id();

        if (! $tenantId) {
            throw new AuthorizationException('An active tenant is required.');
        }

        if ($values === []) {
            throw new InvalidArgumentException(
                'At least one tenant-owned record is required.'
            );
        }

        $multipleRows = array_is_list($values)
            && isset($values[0])
            && is_array($values[0]);

        $rows = $multipleRows ? $values : [$values];

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                throw new InvalidArgumentException(
                    'Tenant-owned inserts must contain arrays of column values.'
                );
            }

            $providedTenantId = $row['tenant_id'] ?? null;

            if ($providedTenantId !== null && (int) $providedTenantId !== $tenantId) {
                throw new AuthorizationException(
                    'A tenant-owned record cannot be inserted for another tenant.'
                );
            }

            $rows[$index]['tenant_id'] = $tenantId;
        }

        return $rows;
    }
}
