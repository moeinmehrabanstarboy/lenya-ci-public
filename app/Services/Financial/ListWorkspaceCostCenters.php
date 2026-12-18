<?php

namespace App\Services\Financial;

use App\Models\CostCenter;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ListWorkspaceCostCenters
{
    private const MAX_ITEMS = 50;

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {}

    /**
     * Return cost centers visible to the active financial user. Shared
     * workspace centers remain readable; branch-owned centers are restricted.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function execute(Workspace $workspace, User $actor, array $filters = []): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanView($workspace, $tenant, $actor);
        $branchScope = $this->authorization->branchScope($workspace, $tenant, $actor);

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if (mb_strlen($search) > 100) {
            throw ValidationException::withMessages([
                'search' => 'عبارت جست‌وجوی مرکز هزینه حداکثر ۱۰۰ نویسه است.',
            ]);
        }

        if (array_key_exists('is_active', $filters) && ! is_bool($filters['is_active'])) {
            throw ValidationException::withMessages([
                'is_active' => 'وضعیت مرکز هزینه معتبر نیست.',
            ]);
        }

        $limit = isset($filters['limit'])
            ? max(1, min(self::MAX_ITEMS, (int) $filters['limit']))
            : self::MAX_ITEMS;

        $query = CostCenter::query()
            ->with('branch:id,name')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        if ($branchScope !== null) {
            $query->where(function ($scoped) use ($branchScope): void {
                $scoped->whereNull('branch_id');
                if ($branchScope !== []) {
                    $scoped->orWhereIn('branch_id', $branchScope);
                }
            });
        }

        if (array_key_exists('is_active', $filters)) {
            $query->where('is_active', $filters['is_active']);
        }

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(function ($builder) use ($term): void {
                $builder->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term);
            });
        }

        $total = (clone $query)->count();
        $centers = $query
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'total' => $total,
            'returned' => $centers->count(),
            'truncated' => $total > $centers->count(),
            'cost_centers' => $centers->map(static fn (CostCenter $center): array => [
                'selector_id' => (int) $center->getKey(),
                'code' => mb_substr((string) $center->code, 0, 64, 'UTF-8'),
                'name' => mb_substr((string) $center->name, 0, 160, 'UTF-8'),
                'branch_name' => mb_substr((string) ($center->branch?->name ?? 'مشترک'), 0, 160, 'UTF-8'),
                'is_active' => (bool) $center->is_active,
                'expected_revision' => SetFinancialReferenceStatus::costCenterRevisionFingerprint($center),
            ])->values()->all(),
        ];
    }
}
