<?php

namespace App\Services\Financial;

use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Financial\DecimalAmount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordFinancialTransaction
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly AssertBankAccountingPeriodOpen $bankPeriodGuard,
        private readonly AssertFinancialAccountingPeriodOpen $accountingPeriodGuard,
        private readonly ChartOfAccounts $chart,
        private readonly ResolveFinancialExchangeRate $exchangeRateResolver,
    ) {}

    public function execute(Workspace $workspace, User $actor, array $data): LedgerEntry
    {
        return $this->record($workspace, $actor, $data, false);
    }

    /**
     * Record only the income leg of a Gaming bill payment for a user with the
     * narrow gaming.payments.receive capability. This does not grant access to
     * general finance mutations or workspace-wide financial references.
     */
    public function executeForGamingPayment(Workspace $workspace, User $actor, array $data): LedgerEntry
    {
        if (($data['type'] ?? null) !== 'income' || empty($data['branch_id'])) {
            throw new \InvalidArgumentException('Gaming payment entries must be branch-scoped income transactions.');
        }

        return $this->record($workspace, $actor, $data, true);
    }

    private function record(
        Workspace $workspace,
        User $actor,
        array $data,
        bool $gamingPayment,
    ): LedgerEntry {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $actor, $data, $gamingPayment): LedgerEntry {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($gamingPayment) {
                $this->authorization->assertCanReceiveGamingPayment(
                    $lockedWorkspace,
                    $tenant,
                    $actor,
                    (int) ($data['branch_id'] ?? 0),
                );
            } else {
                $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);
            }

            $currency = $this->currencyPolicy->assertCurrency((string) ($data['currency'] ?? ''));
            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['currency', 'timezone', 'currency_precision', 'rounding_mode']);

            // Personal workspaces deliberately have no Organization row. Their
            // transactions use their own account currency and the application
            // timezone; business workspaces continue using organization policy.
            if (! $organization && $lockedWorkspace->isPersonal()) {
                $organization = (object) [
                    'currency' => $currency,
                    'timezone' => (string) config('app.timezone', 'UTC'),
                    'currency_precision' => $this->currencyPolicy->precision($currency),
                    'rounding_mode' => 'half_up',
                ];
            }

            if (! $organization) {
                throw ValidationException::withMessages(['workspace' => 'تنظیمات مالی سازمان یافت نشد.']);
            }

            $type = $data['type'] ?? '';
            $amountInput = $data['amount'] ?? null;

            if (! is_string($amountInput) && ! is_int($amountInput)) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ باید به‌صورت رشته یا عدد صحیح دقیق ارسال شود.',
                ]);
            }

            $amount = trim((string) $amountInput);
            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
            $this->authorization->assertCanAccessBranch(
                $lockedWorkspace,
                $tenant,
                $actor,
                $branchId,
            );

            if (! in_array($type, LedgerEntry::POSTABLE_TYPES, true)) {
                throw ValidationException::withMessages([
                    'type' => 'نوع تراکنش معتبر نیست.',
                ]);
            }

            if (
                ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $amount)
                || ! preg_match('/[1-9]/', $amount)
            ) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ باید بزرگ‌تر از صفر و حداکثر با چهار رقم اعشار باشد.',
                ]);
            }

            if (! preg_match('/^[A-Z]{3}$/', $currency)) {
                throw ValidationException::withMessages([
                    'currency' => 'واحد پول معتبر نیست.',
                ]);
            }

            $sourceId = isset($data['financial_account_id'])
                ? (int) $data['financial_account_id']
                : null;
            $destinationId = isset($data['destination_account_id'])
                ? (int) $data['destination_account_id']
                : null;
            $categoryId = isset($data['category_id'])
                ? (int) $data['category_id']
                : null;
            $costCenterId = isset($data['cost_center_id'])
                ? (int) $data['cost_center_id']
                : null;
            $description = isset($data['description'])
                ? trim((string) $data['description'])
                : null;
            $occurredAtInput = $data['occurred_at'] ?? '';
            $occurredAt = (string) $occurredAtInput;
            $requestOccurredAt = $occurredAt;
            $isDateTimeInput = $occurredAtInput instanceof \DateTimeInterface;
            $idempotencyKey = $data['idempotency_key'] ?? null;

            if (! is_string($idempotencyKey)
                || preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای درخواست معتبر است و برای هر عملیات مالی الزامی است.',
                ]);
            }

            $legacyAmount = $amount;
            $legacyCanonicalAmount = DecimalAmount::format($amount);
            $isBaseCurrency = $currency === strtoupper((string) $organization->currency);
            $amount = $this->currencyPolicy->normalize(
                $amount,
                $isBaseCurrency
                    ? (int) $organization->currency_precision
                    : $this->currencyPolicy->precision($currency),
                $isBaseCurrency ? (string) $organization->rounding_mode : 'half_up',
            );
            $occurredAt = $isDateTimeInput
                ? CarbonImmutable::instance($occurredAtInput)->utc()->toDateTimeString()
                : CarbonImmutable::parse($requestOccurredAt, (string) $organization->timezone)
                    ->utc()
                    ->toDateTimeString();

            $canonicalHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'type' => $type,
                'amount' => $amount,
                'currency' => $currency,
                'branch_id' => $branchId,
                'source_account_id' => $sourceId,
                'destination_account_id' => $destinationId,
                'category_id' => $categoryId,
                'cost_center_id' => $costCenterId,
                'description' => $description,
                'occurred_at' => $requestOccurredAt,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            // Accept hashes written before amount canonicalization during safe retries.
            $legacyHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'type' => $type,
                'amount' => $legacyAmount,
                'currency' => $currency,
                'branch_id' => $branchId,
                'source_account_id' => $sourceId,
                'destination_account_id' => $destinationId,
                'category_id' => $categoryId,
                'cost_center_id' => $costCenterId,
                'description' => $description,
                'occurred_at' => $requestOccurredAt,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $previousCanonicalHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'type' => $type,
                'amount' => $legacyCanonicalAmount,
                'currency' => $currency,
                'branch_id' => $branchId,
                'source_account_id' => $sourceId,
                'destination_account_id' => $destinationId,
                'category_id' => $categoryId,
                'cost_center_id' => $costCenterId,
                'description' => $description,
                'occurred_at' => $requestOccurredAt,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingEntry = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingEntry) {
                $existingHash = $existingEntry->idempotency_hash;

                if (! is_string($existingHash)
                    || (! hash_equals($existingHash, $canonicalHash)
                        && ! hash_equals($existingHash, $legacyHash)
                        && ! hash_equals($existingHash, $previousCanonicalHash))) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه قبلاً برای درخواست مالی متفاوتی استفاده شده است.',
                    ]);
                }

                return $existingEntry->load([
                    'lines.financialAccount',
                    'lines.category',
                    'lines.costCenter',
                ]);
            }

            if ($gamingPayment) {
                $this->authorization->assertCanReceiveGamingPayment(
                    $lockedWorkspace,
                    $tenant,
                    $actor,
                    (int) ($branchId ?? 0),
                );
            } else {
                $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);
            }
            if ($branchId !== null) {
                $branchExists = Branch::query()
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('status', 'active')
                    ->whereKey($branchId)
                    ->lockForUpdate()
                    ->exists();

                if (! $branchExists) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'شعبه انتخاب‌شده فعال نیست یا متعلق به این فضای کاری نیست.',
                    ]);
                }
            }

            $accountIds = array_values(array_unique(array_filter([
                $sourceId,
                $destinationId,
            ])));

            $accounts = FinancialAccount::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('is_active', true)
                ->whereIn('id', $accountIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if (count($accountIds) !== $accounts->count()) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب مالی انتخاب‌شده فعال یا متعلق به این فضای کاری نیست.',
                ]);
            }

            foreach ($accounts as $account) {
                $this->authorization->assertCanAccessBranch(
                    $lockedWorkspace,
                    $tenant,
                    $actor,
                    $account->branch_id === null ? null : (int) $account->branch_id,
                );

                if (
                    $account->branch_id !== null
                    && (int) $account->branch_id !== $branchId
                ) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'حساب انتخاب‌شده متعلق به شعبه دیگری است.',
                    ]);
                }

                if ($account->currency !== $currency) {
                    throw ValidationException::withMessages([
                        'currency' => 'واحد پول تراکنش باید با حساب مالی یکسان باشد.',
                    ]);
                }
            }

            $this->accountingPeriodGuard->assertOpen(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $occurredAt,
                (string) $organization->timezone,
            );

            $this->bankPeriodGuard->assertOpen(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $accounts
                    ->filter(static fn (FinancialAccount $account): bool => $account->type === 'bank')
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all(),
                $occurredAt,
                (string) $organization->timezone,
            );

            $category = null;

            if ($type === 'income' || $type === 'expense') {
                $expectedCategoryType = $type;
                $category = FinancialCategory::query()
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('is_active', true)
                    ->where('type', $expectedCategoryType)
                    ->whereKey($categoryId)
                    ->lockForUpdate()
                    ->first();

                if (! $sourceId || ! $category) {
                    throw ValidationException::withMessages([
                        'category_id' => 'برای این تراکنش باید یک حساب و دسته‌بندی هم‌نوع انتخاب شود.',
                    ]);
                }

                if ($destinationId !== null) {
                    throw ValidationException::withMessages([
                        'destination_account_id' => 'حساب مقصد فقط برای انتقال وجه استفاده می‌شود.',
                    ]);
                }
            } else {
                if (
                    ! $sourceId
                    || ! $destinationId
                    || $sourceId === $destinationId
                    || $categoryId !== null
                    || $costCenterId !== null
                ) {
                    throw ValidationException::withMessages([
                        'type' => 'برای انتقال، دو حساب متفاوت لازم است و دسته‌بندی یا مرکز هزینه قابل انتخاب نیست.',
                    ]);
                }

                if ($accounts[$sourceId]->currency !== $accounts[$destinationId]->currency) {
                    throw ValidationException::withMessages([
                        'destination_account_id' => 'انتقال بین حساب‌هایی با واحد پول متفاوت مجاز نیست.',
                    ]);
                }
            }

            $costCenter = null;

            if ($costCenterId !== null) {
                $costCenter = CostCenter::query()
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('is_active', true)
                    ->whereKey($costCenterId)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $costCenter
                    || (
                        $costCenter->branch_id !== null
                        && (int) $costCenter->branch_id !== $branchId
                    )
                ) {
                    throw ValidationException::withMessages([
                        'cost_center_id' => 'مرکز هزینه انتخاب‌شده فعال یا در دسترس این شعبه نیست.',
                    ]);
                }
            }

            if ($gamingPayment) {
                $this->chart->ensureForGamingPayment(
                    $lockedWorkspace,
                    $actor,
                    (int) $branchId,
                    (int) $sourceId,
                    (int) $categoryId,
                );
            } else {
                $this->chart->ensure($lockedWorkspace, $actor);
            }

            $chartAccountIds = [];
            foreach ($accountIds as $accountId) {
                $chartAccountId = $this->chart->idForFinancialAccount(
                    (int) $tenant->getKey(),
                    (int) $lockedWorkspace->getKey(),
                    (int) $accountId,
                );

                if ($chartAccountId < 1) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'نگاشت حساب مالی در کدینگ حسابداری آماده نیست.',
                    ]);
                }

                $chartAccountIds[(int) $accountId] = $chartAccountId;
            }

            $categoryChartId = null;
            if ($category !== null) {
                $categoryChartId = $this->chart->idForFinancialCategory(
                    (int) $tenant->getKey(),
                    (int) $lockedWorkspace->getKey(),
                    (int) $category->getKey(),
                );

                if ($categoryChartId < 1) {
                    throw ValidationException::withMessages([
                        'category_id' => 'نگاشت دسته‌بندی در کدینگ حسابداری آماده نیست.',
                    ]);
                }
            }

            $baseCurrency = strtoupper((string) $organization->currency);
            $exchangeRateDate = CarbonImmutable::parse($occurredAt, 'UTC')
                ->setTimezone((string) ($organization->timezone ?: config('app.timezone', 'UTC')))
                ->toDateString();
            $exchangeRate = $this->exchangeRateResolver->execute(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $baseCurrency,
                $currency,
                $exchangeRateDate,
            );
            $baseAmount = $this->currencyPolicy->toBase(
                $amount,
                $exchangeRate,
                (int) $organization->currency_precision,
                (string) $organization->rounding_mode,
            );

            $timestamp = now();
            $entryId = (int) DB::table('ledger_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'type' => $type,
                'amount' => $amount,
                'currency' => $currency,
                'base_currency' => $baseCurrency,
                'exchange_rate' => $exchangeRate,
                'base_amount' => $baseAmount,
                'description' => $description,
                'occurred_at' => $occurredAt,
                'idempotency_key' => $idempotencyKey,
                'idempotency_hash' => $canonicalHash,
                'created_by' => $actor->getKey(),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            $entry = LedgerEntry::query()
                ->whereKey($entryId)
                ->firstOrFail();

            $lines = match ($type) {
                'income' => [
                    [
                        'financial_account_id' => $sourceId,
                        'category_id' => null,
                        'chart_account_id' => $chartAccountIds[$sourceId],
                        'side' => 'debit',
                        'cost_center_id' => null,
                    ],
                    [
                        'financial_account_id' => null,
                        'category_id' => $category->getKey(),
                        'chart_account_id' => $categoryChartId,
                        'side' => 'credit',
                        'cost_center_id' => $costCenter?->getKey(),
                    ],
                ],
                'expense' => [
                    [
                        'financial_account_id' => null,
                        'category_id' => $category->getKey(),
                        'chart_account_id' => $categoryChartId,
                        'side' => 'debit',
                        'cost_center_id' => $costCenter?->getKey(),
                    ],
                    [
                        'financial_account_id' => $sourceId,
                        'category_id' => null,
                        'chart_account_id' => $chartAccountIds[$sourceId],
                        'side' => 'credit',
                        'cost_center_id' => null,
                    ],
                ],
                default => [
                    [
                        'financial_account_id' => $destinationId,
                        'category_id' => null,
                        'chart_account_id' => $chartAccountIds[$destinationId],
                        'side' => 'debit',
                        'cost_center_id' => null,
                    ],
                    [
                        'financial_account_id' => $sourceId,
                        'category_id' => null,
                        'chart_account_id' => $chartAccountIds[$sourceId],
                        'side' => 'credit',
                        'cost_center_id' => null,
                    ],
                ],
            };

            $lineRows = [];

            foreach ($lines as $index => $line) {
                $lineRows[] = [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'ledger_entry_id' => $entry->getKey(),
                    ...$line,
                    'line_number' => $index + 1,
                    'amount' => $amount,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }

            DB::table('ledger_lines')->insert($lineRows);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.transaction.recorded',
                (int) $entry->getKey(),
                [
                    'type' => $type,
                    'currency' => $currency,
                    'base_currency' => $baseCurrency,
                    'exchange_rate' => $exchangeRate,
                    'base_amount' => $baseAmount,
                ],
            );

            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'feature.used',
                userId: (int) $actor->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $lockedWorkspace->getKey(),
                module: $gamingPayment
                    ? 'gaming'
                    : ($lockedWorkspace->isPersonal() ? 'personal-finance' : 'workspace'),
                properties: [
                    'feature_key' => $gamingPayment
                        ? 'gaming.payment.receive'
                        : 'financial.transaction.record',
                ],
            );

            return $entry->load([
                'lines.financialAccount',
                'lines.category',
                'lines.costCenter',
            ]);
        });
    }
}
