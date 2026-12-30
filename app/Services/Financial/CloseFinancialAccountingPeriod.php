<?php

namespace App\Services\Financial;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Operations\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CloseFinancialAccountingPeriod
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
        private readonly FinancialAccountingPeriodSnapshotHash $snapshotHashes,
    ) {}

    public function pageData(Workspace $workspace, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);
        $this->authorization->assertCanView($workspace, $tenant, $actor, 'reports.view');

        $branchScope = $this->authorization->branchScope($workspace, $tenant, $actor);
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone', 'currency']);

        abort_unless($organization, 404);

        // Accounting closures are Workspace-wide financial snapshots.
        // Branch-scoped viewers may have reports.view for their assigned
        // operational data, but must not receive aggregate period totals.
        $closures = [];

        if ($branchScope === null) {
            $closures = DB::table('financial_accounting_period_closures as periods')
                ->leftJoin('users as actors', 'actors.id', '=', 'periods.closed_by')
                ->where('periods.tenant_id', $tenant->getKey())
                ->where('periods.workspace_id', $workspace->getKey())
                ->orderByDesc('periods.period_end')
                ->orderByDesc('periods.id')
                ->limit(100)
                ->get([
                    'periods.id',
                    'periods.period_start',
                    'periods.period_end',
                    'periods.currency_totals',
                    'periods.entry_count',
                    'periods.line_count',
                    'periods.snapshot_hash',
                    'periods.closed_at',
                    'actors.name as closed_by_name',
                ])
                ->map(function (object $row) use ($tenant, $workspace): array {
                    $currencyTotals = is_array($row->currency_totals)
                        ? $row->currency_totals
                        : (json_decode((string) $row->currency_totals, true) ?: []);
                    $integrityValid = $this->snapshotHashes->verify([
                        'tenant_id' => (int) $tenant->getKey(),
                        'workspace_id' => (int) $workspace->getKey(),
                        'period_start' => (string) $row->period_start,
                        'period_end' => (string) $row->period_end,
                        'entry_count' => (int) $row->entry_count,
                        'line_count' => (int) $row->line_count,
                        'currency_totals' => $row->currency_totals,
                        'snapshot_hash' => (string) $row->snapshot_hash,
                    ]);

                    return [
                        'id' => (int) $row->id,
                        'periodStart' => (string) $row->period_start,
                        'periodEnd' => (string) $row->period_end,
                        'currencyTotals' => $integrityValid ? $currencyTotals : [],
                        'integrityValid' => $integrityValid,
                        'entryCount' => (int) $row->entry_count,
                        'lineCount' => (int) $row->line_count,
                        'snapshotHash' => (string) $row->snapshot_hash,
                        'closedAt' => (string) $row->closed_at,
                        'closedByName' => $row->closed_by_name,
                    ];
                })
                ->all();
        }

        $canManage = $branchScope === null
            && $this->authorization->canManage($workspace, $tenant, $actor);

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
                'currency' => strtoupper((string) $organization->currency),
                'timezone' => (string) $organization->timezone,
            ],
            'canManage' => $canManage,
            'closures' => $closures,
        ];
    }

    public function execute(Workspace $workspace, User $actor, array $data): int
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $actor, $data): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedWorkspace->isBusiness() || $lockedWorkspace->isArchived()) {
                throw ValidationException::withMessages([
                    'workspace' => 'بستن دوره حسابداری فقط برای Workspace تجاری فعال مجاز است.',
                ]);
            }

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);
            $this->authorization->assertCanManageWorkspaceWide($lockedWorkspace, $tenant, $actor);

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['timezone', 'currency']);

            if (! $organization) {
                throw ValidationException::withMessages([
                    'workspace' => 'تنظیمات سازمان برای بستن دوره حسابداری یافت نشد.',
                ]);
            }

            $timezone = (string) ($organization->timezone ?: config('app.timezone', 'UTC'));
            $periodStart = $this->date($data['period_start'] ?? null, $timezone, 'period_start');
            $periodEnd = $this->date($data['period_end'] ?? null, $timezone, 'period_end');

            if ($periodStart > $periodEnd) {
                throw ValidationException::withMessages([
                    'period_end' => 'تاریخ پایان دوره نمی‌تواند پیش از تاریخ شروع باشد.',
                ]);
            }

            $today = CarbonImmutable::now($timezone)->toDateString();
            if ($periodEnd >= $today) {
                throw ValidationException::withMessages([
                    'period_end' => 'فقط دوره‌هایی قابل بستن هستند که پایان آن‌ها پیش از تاریخ جاری سازمان باشد.',
                ]);
            }

            $rawKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $rawKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای بستن دوره معتبر نیست.',
                ]);
            }

            $idempotencyKey = hash('sha256', $rawKey);
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => (int) $actor->getKey(),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('financial_accounting_period_closures')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first(['id', 'payload_hash']);

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه برای بستن دوره دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            $overlap = DB::table('financial_accounting_period_closures')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereDate('period_start', '<=', $periodEnd)
                ->whereDate('period_end', '>=', $periodStart)
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'period_start' => 'بازه انتخاب‌شده با یک دوره حسابداری بسته‌شده هم‌پوشانی دارد.',
                ]);
            }

            $fromUtc = CarbonImmutable::createFromFormat('!Y-m-d', $periodStart, $timezone)
                ->startOfDay()->utc()->toDateTimeString();
            $toExclusiveUtc = CarbonImmutable::createFromFormat('!Y-m-d', $periodEnd, $timezone)
                ->addDay()->startOfDay()->utc()->toDateTimeString();

            // Fetch raw DECIMAL line values and validate/fold them with the
            // shared Decimal helper. SQL SUM() can coerce SQLite DECIMAL values
            // through floating-point arithmetic and is not suitable for a
            // financial close integrity decision.
            $periodRows = DB::table('ledger_entries as entries')
                ->leftJoin('ledger_lines as lines', function ($join): void {
                    $join->on('lines.tenant_id', '=', 'entries.tenant_id')
                        ->on('lines.workspace_id', '=', 'entries.workspace_id')
                        ->on('lines.ledger_entry_id', '=', 'entries.id');
                })
                ->where('entries.tenant_id', $tenant->getKey())
                ->where('entries.workspace_id', $lockedWorkspace->getKey())
                ->where('entries.occurred_at', '>=', $fromUtc)
                ->where('entries.occurred_at', '<', $toExclusiveUtc)
                ->orderBy('entries.id')
                ->orderBy('lines.id')
                ->select([
                    'entries.id as entry_id',
                    'entries.currency',
                    'lines.id as line_id',
                    'lines.side',
                    'lines.amount',
                ])
                ->cursor();

            // Stream the ordered cursor one entry at a time. Only currency
            // aggregates are retained in memory, regardless of period length.
            $currencyTotalsByCode = [];
            $entryCount = 0;
            $lineCount = 0;
            $currentEntryId = null;
            $currentEntry = null;

            $finalizeEntry = static function (?array $entry) use (
                &$currencyTotalsByCode,
                &$entryCount,
                &$lineCount,
            ): void {
                if ($entry === null) {
                    return;
                }

                if ($entry['line_count'] < 2
                    || $entry['invalid_line']
                    || Decimal::compare($entry['debit_total'], $entry['credit_total']) !== 0) {
                    throw ValidationException::withMessages([
                        'period_end' => 'دوره شامل ثبت دفترکل ناقص یا نامتوازن است و تا اصلاح آن قابل بستن نیست.',
                    ]);
                }

                $currency = $entry['currency'];
                $currencyTotalsByCode[$currency] ??= [
                    'currency' => $currency,
                    'entry_count' => 0,
                    'line_count' => 0,
                    'debit_total' => '0.0000',
                    'credit_total' => '0.0000',
                ];
                $currencyTotalsByCode[$currency]['entry_count']++;
                $currencyTotalsByCode[$currency]['line_count'] += $entry['line_count'];
                $currencyTotalsByCode[$currency]['debit_total'] = Decimal::add(
                    $currencyTotalsByCode[$currency]['debit_total'],
                    $entry['debit_total'],
                );
                $currencyTotalsByCode[$currency]['credit_total'] = Decimal::add(
                    $currencyTotalsByCode[$currency]['credit_total'],
                    $entry['credit_total'],
                );

                $entryCount++;
                $lineCount += $entry['line_count'];
            };

            foreach ($periodRows as $row) {
                $entryId = (int) $row->entry_id;

                if ($currentEntryId !== $entryId) {
                    $finalizeEntry($currentEntry);
                    $currentEntryId = $entryId;
                    $currentEntry = [
                        'currency' => strtoupper((string) $row->currency),
                        'line_count' => 0,
                        'debit_total' => '0.0000',
                        'credit_total' => '0.0000',
                        'invalid_line' => false,
                    ];
                }

                if ($row->line_id === null) {
                    continue;
                }

                $currentEntry['line_count']++;
                $amount = (string) $row->amount;
                if (! in_array($row->side, ['debit', 'credit'], true)
                    || Decimal::compare($amount, '0.0000') <= 0) {
                    $currentEntry['invalid_line'] = true;

                    continue;
                }

                $totalKey = $row->side === 'debit' ? 'debit_total' : 'credit_total';
                $currentEntry[$totalKey] = Decimal::add(
                    $currentEntry[$totalKey],
                    $amount,
                );
            }

            $finalizeEntry($currentEntry);
            ksort($currencyTotalsByCode);
            $currencyTotals = array_values($currencyTotalsByCode);
            $summedEntryCount = array_sum(array_column($currencyTotals, 'entry_count'));

            if ($entryCount !== $summedEntryCount) {
                throw ValidationException::withMessages([
                    'period_end' => 'تعداد ثبت‌های دفترکل با خطوط قابل تطبیق نیست؛ بستن دوره متوقف شد.',
                ]);
            }

            foreach ($currencyTotals as $totals) {
                if (Decimal::compare($totals['debit_total'], $totals['credit_total']) !== 0) {
                    throw ValidationException::withMessages([
                        'period_end' => 'جمع بدهکار و بستانکار دوره در تمام ارزها باید برابر باشد.',
                    ]);
                }
            }

            $snapshotHash = $this->snapshotHashes->make(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $periodStart,
                $periodEnd,
                $entryCount,
                $lineCount,
                $currencyTotals,
            );
            $closedAt = now();

            $closureId = (int) DB::table('financial_accounting_period_closures')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'currency_totals' => json_encode($currencyTotals, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'entry_count' => $entryCount,
                'line_count' => $lineCount,
                'snapshot_hash' => $snapshotHash,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'closed_by' => $actor->getKey(),
                'closed_at' => $closedAt,
                'created_at' => $closedAt,
                'updated_at' => $closedAt,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.accounting_period.closed',
                $closureId,
                [
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'entry_count' => $entryCount,
                    'line_count' => $lineCount,
                    'currency_count' => count($currencyTotals),
                    'snapshot_hash' => $snapshotHash,
                ],
            );

            return $closureId;
        }, 3);
    }

    private function date(mixed $value, string $timezone, string $field): string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                $field => 'تاریخ باید با قالب YYYY-MM-DD وارد شود.',
            ]);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                $field => 'تاریخ انتخاب‌شده معتبر نیست.',
            ]);
        }

        return $date->toDateString();
    }
}
