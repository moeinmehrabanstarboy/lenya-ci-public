<?php

namespace App\Services\Financial;

use App\Models\FinancialAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerLine;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReadWorkspaceLedgerEntries
{
    private const MAX_RANGE_DAYS = 93;
    private const MAX_LIMIT = 30;

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {}

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function execute(Workspace $workspace, User $actor, array $filters = []): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanView($workspace, $tenant, $actor);
        $branchScope = $this->authorization->branchScope($workspace, $tenant, $actor);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        $timezone = $organization?->timezone ?: (string) config('app.timezone', 'UTC');
        $today = CarbonImmutable::now($timezone)->toDateString();
        $from = $this->normalizeDate($filters['from'] ?? null, 'from', $timezone, today: $today);
        $to = $this->normalizeDate($filters['to'] ?? null, 'to', $timezone, today: $today);

        if ($from > $to || $to > $today) {
            throw ValidationException::withMessages([
                'to' => 'بازه دفترکل باید معتبر باشد و به تاریخ آینده نرسد.',
            ]);
        }

        $fromDate = CarbonImmutable::parse($from, $timezone);
        $toDate = CarbonImmutable::parse($to, $timezone);
        if ($fromDate->diffInDays($toDate) >= self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages([
                'to' => 'بازه خواندن دفترکل حداکثر ۹۳ روز است.',
            ]);
        }

        $fromUtc = $fromDate->startOfDay()->utc()->toDateTimeString();
        $toExclusiveUtc = $toDate->addDay()->startOfDay()->utc()->toDateTimeString();

        $type = $filters['type'] ?? null;
        if ($type !== null && ! in_array($type, LedgerEntry::TYPES, true)) {
            throw ValidationException::withMessages(['type' => 'نوع سند دفترکل معتبر نیست.']);
        }

        $branchId = isset($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        if ($branchId !== null) {
            $exists = DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $branchId)
                ->exists();
            if (! $exists) {
                throw ValidationException::withMessages(['branch_id' => 'شعبه در این فضای کاری یافت نشد.']);
            }
            if ($branchScope !== null && ! in_array($branchId, $branchScope, true)) {
                throw new AuthorizationException('You are not authorized to view ledger entries for this branch.');
            }
        }

        $accountId = isset($filters['account_id']) ? (int) $filters['account_id'] : null;
        if ($accountId !== null) {
            $account = FinancialAccount::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($accountId)
                ->firstOrFail();
            $this->authorization->assertCanAccessBranch(
                $workspace,
                $tenant,
                $actor,
                $account->branch_id === null ? null : (int) $account->branch_id,
            );
        }

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if (mb_strlen($search) > 120) {
            throw ValidationException::withMessages(['search' => 'عبارت جست‌وجو حداکثر ۱۲۰ نویسه است.']);
        }
        $limit = isset($filters['limit']) ? max(1, min(self::MAX_LIMIT, (int) $filters['limit'])) : self::MAX_LIMIT;

        $query = LedgerEntry::query()
            ->with([
                'lines.financialAccount:id,name,branch_id',
                'lines.category:id,name',
                'lines.costCenter:id,name,branch_id',
                'lines.chartAccount:id,code,name',
                'reversedBy:id,reversal_of_id',
            ])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('occurred_at', '>=', $fromUtc)
            ->where('occurred_at', '<', $toExclusiveUtc)
            ->when($branchScope !== null, function ($builder) use ($branchScope): void {
                if ($branchScope === []) {
                    $builder->whereRaw('1 = 0');
                } else {
                    $builder->whereIn('branch_id', $branchScope);
                }
            })
            ->when($type !== null, fn ($builder) => $builder->where('type', $type))
            ->when($branchId !== null, fn ($builder) => $builder->where('branch_id', $branchId))
            ->when($accountId !== null, fn ($builder) => $builder->whereHas(
                'lines',
                fn ($lines) => $lines->where('financial_account_id', $accountId),
            ));

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(function ($builder) use ($term, $branchScope): void {
                $builder->where('description', 'like', $term)
                    ->orWhereHas('lines.financialAccount', function ($related) use ($term, $branchScope): void {
                        $related->where('name', 'like', $term);
                        if ($branchScope !== null) {
                            if ($branchScope === []) {
                                $related->whereRaw('1 = 0');
                            } else {
                                $related->whereIn('branch_id', $branchScope);
                            }
                        }
                    })
                    ->orWhereHas('lines.category', fn ($related) => $related->where('name', 'like', $term))
                    ->orWhereHas('lines.costCenter', function ($related) use ($term, $branchScope): void {
                        $related->where('name', 'like', $term);
                        if ($branchScope !== null) {
                            $related->where(function ($scoped) use ($branchScope): void {
                                if ($branchScope === []) {
                                    $scoped->whereRaw('1 = 0');
                                } else {
                                    $scoped->whereNull('branch_id')->orWhereIn('branch_id', $branchScope);
                                }
                            });
                        }
                    })
                    ->orWhereHas('lines.chartAccount', fn ($related) => $related->where('name', 'like', $term));
            });
        }

        $total = (clone $query)->count();
        $entries = $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (LedgerEntry $entry) use ($branchScope): array {
                return [
                    'type' => (string) $entry->type,
                    'amount' => (string) $entry->amount,
                    'currency' => (string) $entry->currency,
                    'description' => mb_substr((string) ($entry->description ?? ''), 0, 255, 'UTF-8'),
                    'occurred_at' => $entry->occurred_at?->toIso8601String() ?? '',
                    'is_reversal' => $entry->reversal_of_id !== null,
                    'has_reversal' => $entry->reversedBy !== null,
                    'lines' => $entry->lines->take(40)->map(function (LedgerLine $line) use ($branchScope): array {
                        $account = $line->financialAccount;
                        $accountVisible = $account !== null && (
                            $branchScope === null
                            || ($account->branch_id !== null && in_array((int) $account->branch_id, $branchScope, true))
                        );
                        $center = $line->costCenter;
                        $centerVisible = $center !== null && (
                            $branchScope === null
                            || $center->branch_id === null
                            || in_array((int) $center->branch_id, $branchScope, true)
                        );
                        $chart = $line->chartAccount;

                        return [
                            'side' => (string) $line->side,
                            'amount' => (string) $line->amount,
                            'financial_account' => $accountVisible ? mb_substr((string) $account->name, 0, 160, 'UTF-8') : '',
                            'category' => mb_substr((string) ($line->category?->name ?? ''), 0, 160, 'UTF-8'),
                            'cost_center' => $centerVisible ? mb_substr((string) $center->name, 0, 160, 'UTF-8') : '',
                            'chart_account_code' => mb_substr((string) ($chart?->code ?? ''), 0, 64, 'UTF-8'),
                            'chart_account_name' => mb_substr((string) ($chart?->name ?? ''), 0, 160, 'UTF-8'),
                        ];
                    })->values()->all(),
                ];
            })->values()->all();

        return [
            'from' => $from,
            'to' => $to,
            'timezone' => $timezone,
            'total' => $total,
            'returned' => count($entries),
            'truncated' => $total > count($entries),
            'entries' => $entries,
        ];
    }

    private function normalizeDate(mixed $value, string $field, string $timezone, string $today): string
    {
        if ($value === null || $value === '') {
            return $field === 'from'
                ? CarbonImmutable::parse($today, $timezone)->subDays(30)->toDateString()
                : $today;
        }

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([$field => 'تاریخ باید به قالب سال-ماه-روز باشد.']);
        }

        try {
            $date = CarbonImmutable::parse($value, $timezone);
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'تاریخ انتخاب‌شده معتبر نیست.']);
        }

        if ($date->toDateString() !== $value) {
            throw ValidationException::withMessages([$field => 'تاریخ انتخاب‌شده معتبر نیست.']);
        }

        return $value;
    }
}
