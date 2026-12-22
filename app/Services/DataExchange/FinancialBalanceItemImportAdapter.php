<?php

namespace App\Services\DataExchange;

use App\Models\Branch;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Operations\SharedOperationsService;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class FinancialBalanceItemImportAdapter implements ImportAdapter, PermissionAwareImportAdapter
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialDocumentService $documents,
        private readonly CurrencyPolicy $currencyPolicy,
    ) {}

    public function requiredPermission(): string
    {
        return 'finance.manage';
    }

    public function key(): string
    {
        return 'financial_balance_items';
    }

    public function fields(): array
    {
        return [
            'kind' => 'نوع مانده افتتاحیه (asset/liability)',
            'name' => 'عنوان دارایی یا بدهی',
            'reference' => 'مرجع یکتای سند مبدأ',
            'account_code' => 'کد حساب دارایی یا بدهی',
            'counter_account_code' => 'کد حساب طرف مقابل',
            'amount' => 'مبلغ مانده افتتاحیه',
            'effective_date' => 'تاریخ اثر (YYYY-MM-DD)',
            'branch_code' => 'کد شعبه (اختیاری)',
        ];
    }

    public function requiredFields(): array
    {
        return [
            'kind',
            'name',
            'reference',
            'account_code',
            'counter_account_code',
            'amount',
            'effective_date',
        ];
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $errors = [];
        $kind = trim((string) ($mapped['kind'] ?? ''));
        $name = trim((string) ($mapped['name'] ?? ''));
        $reference = trim((string) ($mapped['reference'] ?? ''));
        $accountCode = trim((string) ($mapped['account_code'] ?? ''));
        $counterCode = trim((string) ($mapped['counter_account_code'] ?? ''));
        $amount = trim((string) ($mapped['amount'] ?? ''));
        $effectiveDate = trim((string) ($mapped['effective_date'] ?? ''));

        if (! in_array($kind, ['asset', 'liability'], true)) {
            $errors['kind'][] = 'نوع مانده افتتاحیه باید asset یا liability باشد.';
        }

        if ($name === '' || mb_strlen($name) > 180) {
            $errors['name'][] = 'عنوان مانده افتتاحیه الزامی و حداکثر ۱۸۰ نویسه است.';
        }

        if ($reference === '' || mb_strlen($reference) > 100) {
            $errors['reference'][] = 'مرجع مبدأ الزامی و حداکثر ۱۰۰ نویسه است.';
        }

        if ($accountCode === '' || mb_strlen($accountCode) > 40 || $counterCode === '' || mb_strlen($counterCode) > 40) {
            $errors['account_code'][] = 'کد هر دو حساب کدینگ الزامی و حداکثر ۴۰ نویسه است.';
        } elseif ($accountCode === $counterCode) {
            $errors['counter_account_code'][] = 'حساب اصلی و حساب طرف مقابل باید متفاوت باشند.';
        } else {
            $expectedType = $kind === 'asset' ? 'asset' : 'liability';
            $account = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $accountCode)
                ->where('is_active', true)
                ->first(['id', 'account_type']);
            if (! $account || $account->account_type !== $expectedType) {
                $errors['account_code'][] = 'حساب اصلی باید فعال و از نوع انتخاب‌شده در همین Workspace باشد.';
            }

            $counter = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $counterCode)
                ->where('is_active', true)
                ->exists();
            if (! $counter) {
                $errors['counter_account_code'][] = 'حساب طرف مقابل باید فعال و متعلق به همین Workspace باشد.';
            }
        }

        if (preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D', $amount) !== 1
            || preg_match('/[1-9]/', $amount) !== 1) {
            $errors['amount'][] = 'مبلغ باید مثبت و با حداکثر چهار رقم اعشار باشد.';
        }

        if ($this->validDate($effectiveDate) === null) {
            $errors['effective_date'][] = 'تاریخ اثر باید یک تاریخ واقعی با قالب YYYY-MM-DD باشد.';
        }

        if (filled($mapped['branch_code'] ?? null)) {
            $branchCode = trim((string) $mapped['branch_code']);
            if (mb_strlen($branchCode) > 64 || ! Branch::query()
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $branchCode)
                ->where('status', 'active')
                ->exists()) {
                $errors['branch_code'][] = 'کد شعبه باید به یک شعبه فعال در همین Workspace اشاره کند.';
            }
        }

        return $errors;
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        return DB::table('financial_balance_items')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('reference', trim((string) ($mapped['reference'] ?? '')))
            ->first();
    }

    public function importRow(
        SharedOperationsService $operations,
        int $workspaceId,
        User $actor,
        array $mapped,
        ?object $duplicate,
        string $duplicatePolicy,
        string $idempotencyKey,
    ): array {
        return DB::transaction(function () use ($workspaceId, $actor, $mapped, $duplicatePolicy): array {
            $tenant = $this->currentTenant->require();
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspaceId)
                ->lockForUpdate()
                ->firstOrFail();

            $reference = trim((string) $mapped['reference']);
            $name = trim((string) $mapped['name']);
            $kind = trim((string) $mapped['kind']);
            $accountCode = trim((string) $mapped['account_code']);
            $counterCode = trim((string) $mapped['counter_account_code']);
            $amountInput = trim((string) $mapped['amount']);
            $effectiveDate = $this->validDate(trim((string) $mapped['effective_date']));

            if ($effectiveDate === null) {
                return ['status' => 'rejected', 'resource_id' => null, 'errors' => ['effective_date' => ['تاریخ اثر هنگام اعمال معتبر نیست.']]];
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode']);
            if (! $organization) {
                return ['status' => 'rejected', 'resource_id' => null, 'errors' => ['workspace' => ['تنظیمات مالی سازمان یافت نشد.']]];
            }

            $expectedType = $kind === 'asset' ? 'asset' : 'liability';
            $accounts = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('code', [$accountCode, $counterCode])
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'code', 'account_type'])
                ->keyBy('code');

            if (! isset($accounts[$accountCode])
                || ! isset($accounts[$counterCode])
                || $accountCode === $counterCode
                || $accounts[$accountCode]->account_type !== $expectedType) {
                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => ['account_code' => ['نگاشت حساب‌های کدینگ هنگام اعمال تغییر کرده یا معتبر نیست.']],
                ];
            }

            $branchCode = filled($mapped['branch_code'] ?? null)
                ? trim((string) $mapped['branch_code'])
                : null;
            $branchId = null;
            if ($branchCode !== null) {
                $branch = Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('code', $branchCode)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first();
                if (! $branch) {
                    return [
                        'status' => 'rejected',
                        'resource_id' => null,
                        'errors' => ['branch_code' => ['شعبه پس از Dry Run غیرفعال یا از Workspace خارج شده است.']],
                    ];
                }
                $branchId = (int) $branch->getKey();
            }

            $amount = $this->currencyPolicy->normalize(
                $amountInput,
                (int) $organization->currency_precision,
                (string) $organization->rounding_mode,
            );
            if (\App\Support\Operations\Decimal::compare($amount, '0') <= 0) {
                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => ['amount' => ['مبلغ مانده افتتاحیه باید پس از گردکردن سیاست سازمان مثبت باقی بماند.']],
                ];
            }

            $accountId = (int) $accounts[$accountCode]->id;
            $counterAccountId = (int) $accounts[$counterCode]->id;
            $payloadHash = hash('sha256', json_encode([
                'kind' => $kind,
                'account_id' => $accountId,
                'counter_chart_account_id' => $counterAccountId,
                'amount' => $amount,
                'name' => $name,
                'reference' => $reference,
                'effective_date' => $effectiveDate,
                'branch_id' => $branchId,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $currentDuplicate = DB::table('financial_balance_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('reference', $reference)
                ->lockForUpdate()
                ->first();

            if ($currentDuplicate !== null) {
                $samePayload = is_string($currentDuplicate->payload_hash)
                    && hash_equals((string) $currentDuplicate->payload_hash, $payloadHash);
                if ($samePayload && $duplicatePolicy === 'skip') {
                    return [
                        'status' => 'skipped',
                        'resource_id' => (int) $currentDuplicate->id,
                        'errors' => [],
                    ];
                }

                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => [
                        'duplicate' => ['مرجع مبدأ قبلاً برای ثبت مالی استفاده شده است؛ تغییر یا جایگزینی ثبت قطعی مجاز نیست.'],
                    ],
                ];
            }

            $stableIdempotencyKey = 'balance-import:'.hash('sha256', implode('|', [
                $tenant->getKey(),
                $workspace->getKey(),
                $reference,
            ]));

            try {
                $balanceItemId = $this->documents->createBalanceItem(
                    (int) $workspace->getKey(),
                    $actor,
                    [
                        'kind' => $kind,
                        'amount' => $amount,
                        'account_id' => $accountId,
                        'counter_chart_account_id' => $counterAccountId,
                        'branch_id' => $branchId,
                        'name' => $name,
                        'reference' => $reference,
                        'effective_date' => $effectiveDate,
                        'idempotency_key' => $stableIdempotencyKey,
                    ],
                );
            } catch (ValidationException $exception) {
                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => $exception->errors(),
                ];
            }

            return [
                'status' => 'imported',
                'resource_id' => (int) $balanceItemId,
                'errors' => [],
            ];
        }, attempts: 1);
    }

    private function validDate(string $value): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
