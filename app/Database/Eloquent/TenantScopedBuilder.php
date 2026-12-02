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
        $this->assertBulkMutationAllowed();
        $this->applyActiveTenantConstraint();
        $this->assertTenantImmutable($values);

        return parent::update($values);
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        $this->assertBulkMutationAllowed();
        $this->applyActiveTenantConstraint();
        $this->assertTenantImmutable($extra);

        if (! is_string($column) || $this->columnName($column) === 'tenant_id') {
            throw new AuthorizationException(
                'Tenant ownership cannot be changed through an increment.'
            );
        }

        return parent::increment($column, $amount, $extra);
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        $this->assertBulkMutationAllowed();
        $this->applyActiveTenantConstraint();
        $this->assertTenantImmutable($extra);

        if (! is_string($column) || $this->columnName($column) === 'tenant_id') {
            throw new AuthorizationException(
                'Tenant ownership cannot be changed through a decrement.'
            );
        }

        return parent::decrement($column, $amount, $extra);
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        $this->assertBulkMutationAllowed();
        $this->applyActiveTenantConstraint();
        $this->assertTenantImmutable($columns);
        $this->assertTenantImmutable($extra);

        return parent::incrementEach($columns, $extra);
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        $this->assertBulkMutationAllowed();
        $this->applyActiveTenantConstraint();
        $this->assertTenantImmutable($columns);
        $this->assertTenantImmutable($extra);

        return parent::decrementEach($columns, $extra);
    }

    public function insert(array $values): bool
    {
        $this->assertBulkInsertAllowed();
        return $this->toBase()->insert($this->tenantRows($values));
    }

    public function insertGetId(array $values, $sequence = null): int
    {
        $this->assertBulkInsertAllowed();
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
        $this->assertBulkInsertAllowed();
        return $this->toBase()->insertOrIgnore($this->tenantRows($values));
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        // MySQL implements upsert with ON DUPLICATE KEY UPDATE and ignores the
        // supplied conflict target. A collision on the globally unique primary
        // key can therefore update another Tenant's row even when uniqueBy
        // includes tenant_id. Reject the operation on every driver so this
        // builder never offers different isolation guarantees by database.
        throw new AuthorizationException(
            'Upserts are disabled for tenant-owned models. Use tenant-scoped create or update operations.'
        );
    }

    public function delete()
    {
        $this->assertBulkMutationAllowed();
        $this->applyActiveTenantConstraint();

        return parent::delete();
    }

    public function forceDelete()
    {
        $this->assertBulkMutationAllowed();
        // Laravel's default forceDelete deliberately bypasses global scopes.
        // Tenant-owned models must keep their tenant filter even for hard deletes.
        $this->applyActiveTenantConstraint();

        return $this->toBase()->delete();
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

    private function assertBulkInsertAllowed(): void
    {
        $model = $this->getModel();

        if (
            $model instanceof \App\Models\LedgerEntry
            || $model instanceof \App\Models\LedgerLine
        ) {
            throw new AuthorizationException(
                'Ledger records must be created through the financial transaction service.'
            );
        }
    }

    private function assertBulkMutationAllowed(): void
    {
        $model = $this->getModel();

        if (
            $model instanceof \App\Models\LedgerEntry
            || $model instanceof \App\Models\LedgerLine
            || $model instanceof \App\Models\SubscriptionEvent
        ) {
            throw new AuthorizationException(
                'Posted ledger and subscription history records are immutable and cannot be changed through bulk queries.'
            );
        }
    }

    private function applyActiveTenantConstraint(): void
    {
        $tenantId = app(CurrentTenant::class)->id();

        if (! $tenantId) {
            throw new AuthorizationException('An active tenant is required.');
        }

        $this->where(
            $this->getModel()->qualifyColumn('tenant_id'),
            $tenantId,
        );
    }

    private function assertTenantImmutable(array $values): void
    {
        foreach (array_keys($values) as $column) {
            if ($this->columnName((string) $column) === 'tenant_id') {
                throw new AuthorizationException(
                    'Tenant ownership cannot be changed through a bulk write.'
                );
            }
        }
    }

    private function columnName(string $column): string
    {
        $column = str_replace(['`', '"'], '', $column);
        $segments = explode('.', $column);

        return (string) end($segments);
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
