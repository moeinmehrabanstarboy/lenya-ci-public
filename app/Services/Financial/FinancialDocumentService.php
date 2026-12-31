<?php

namespace App\Services\Financial;

use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Services\Procurement\ReconcileProcurementBudgetCommitment;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

class FinancialDocumentService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
        private readonly ChartOfAccounts $chart,
        private readonly PostFinancialJournalEntry $journals,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly ResolveFinancialExchangeRate $exchangeRateResolver,
        private readonly ReconcileProcurementBudgetCommitment $budgetCommitmentReconciliation,
        private readonly ReverseFinancialTransaction $financialReversals,
    ) {}

    /**
     * A null scope means a workspace owner/admin. An empty array means the
     * member has no assigned branches and must see no branch-owned bank data.
     *
     * @return list<int>|null
     */
    private function financialBranchScope(int $tenantId, int $workspaceId, User $actor): ?array
    {
        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        abort_unless($membership, 403);

        if (in_array((string) $membership->role, ['owner', 'admin'], true)) {
            return null;
        }

        return DB::table('branch_memberships')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->pluck('branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Salary payables contain compensation data. Financial visibility alone
     * is not sufficient to reveal or mutate them.
     *
     * @return list<int>|null Null is workspace-wide payroll access; an empty
     *                        list means payroll compensation is not permitted.
     */
    private function payrollCompensationBranchScope(
        int $tenantId,
        int $workspaceId,
        User $actor,
    ): ?array {
        $tenantMembershipExists = DB::table('tenant_user')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $actor->getKey())
            ->exists();

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        if (! $tenantMembershipExists || ! $membership) {
            return [];
        }

        $role = (string) $membership->role;
        if (! $this->permissions->allows($role, 'payroll.view', $workspaceId)
            || ! $this->permissions->allows($role, 'payroll.compensation.view', $workspaceId)) {
            return [];
        }

        if (in_array($role, ['owner', 'admin'], true)) {
            return null;
        }

        return DB::table('branch_memberships')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->orderBy('branch_id')
            ->pluck('branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<int>|null  $branchScope
     */
    private function assertPayrollPayableAccess(object $payable, ?array $branchScope): void
    {
        if ($branchScope === []
            || ($branchScope !== null
                && ($payable->branch_id === null
                    || ! in_array((int) $payable->branch_id, $branchScope, true)))) {
            abort(403, 'برای مشاهده یا پرداخت حقوق، مجوز مشاهده جبران خدمات در شعبه مربوط لازم است.');
        }
    }

    /**
     * Hide salary payables from finance-only lists and forecasts.
     *
     * @param  list<int>|null  $payrollBranchScope
     */
    private function constrainPayrollPayableVisibility(
        $query,
        ?array $payrollBranchScope,
        string $payableAlias = 'financial_payables',
    ): void {
        if ($payrollBranchScope === null) {
            return;
        }

        $query->where(function ($scopeQuery) use ($payrollBranchScope, $payableAlias): void {
            $scopeQuery->whereNull($payableAlias.'.payroll_slip_id');

            if ($payrollBranchScope !== []) {
                $scopeQuery->orWhere(function ($payrollQuery) use ($payrollBranchScope, $payableAlias): void {
                    $payrollQuery->whereNotNull($payableAlias.'.payroll_slip_id')
                        ->whereIn($payableAlias.'.branch_id', $payrollBranchScope);
                });
            }
        });
    }

    /**
     * A cheque can expose salary data through its direct payable or any
     * historical settlement allocation. Hide it unless each related salary
     * document is inside the viewer's compensation scope.
     *
     * @param  list<int>|null  $payrollBranchScope
     */
    private function constrainPayrollChequeVisibility(
        $query,
        ?array $payrollBranchScope,
        string $chequeAlias = 'financial_cheques',
    ): void {
        if ($payrollBranchScope === null) {
            return;
        }

        $query->whereNotExists(function ($subQuery) use ($payrollBranchScope, $chequeAlias): void {
            $subQuery->selectRaw('1')
                ->from('financial_payables as restricted_primary_payables')
                ->whereColumn('restricted_primary_payables.tenant_id', $chequeAlias.'.tenant_id')
                ->whereColumn('restricted_primary_payables.workspace_id', $chequeAlias.'.workspace_id')
                ->whereColumn('restricted_primary_payables.id', $chequeAlias.'.payable_id')
                ->whereNotNull('restricted_primary_payables.payroll_slip_id');

            if ($payrollBranchScope !== []) {
                $subQuery->where(function ($scopeQuery) use ($payrollBranchScope): void {
                    $scopeQuery->whereNull('restricted_primary_payables.branch_id')
                        ->orWhereNotIn('restricted_primary_payables.branch_id', $payrollBranchScope);
                });
            }
        });

        $query->whereNotExists(function ($subQuery) use ($payrollBranchScope, $chequeAlias): void {
            $subQuery->selectRaw('1')
                ->from('financial_cheque_settlement_allocations as restricted_allocations')
                ->join('financial_payables as restricted_allocation_payables', function ($join): void {
                    $join->on('restricted_allocation_payables.id', '=', 'restricted_allocations.payable_id')
                        ->on('restricted_allocation_payables.tenant_id', '=', 'restricted_allocations.tenant_id')
                        ->on('restricted_allocation_payables.workspace_id', '=', 'restricted_allocations.workspace_id');
                })
                ->whereColumn('restricted_allocations.tenant_id', $chequeAlias.'.tenant_id')
                ->whereColumn('restricted_allocations.workspace_id', $chequeAlias.'.workspace_id')
                ->whereColumn('restricted_allocations.cheque_id', $chequeAlias.'.id')
                ->where('restricted_allocations.document_type', 'payable')
                ->whereNotNull('restricted_allocation_payables.payroll_slip_id');

            if ($payrollBranchScope !== []) {
                $subQuery->where(function ($scopeQuery) use ($payrollBranchScope): void {
                    $scopeQuery->whereNull('restricted_allocation_payables.branch_id')
                        ->orWhereNotIn('restricted_allocation_payables.branch_id', $payrollBranchScope);
                });
            }
        });
    }

    /**
     * Branch members cannot access workspace-wide bank accounts because those
     * accounts may contain transactions spanning branches.
     *
     * @param  list<int>|null  $branchScope
     */
    private function assertFinancialBranchAccess(?int $accountBranchId, ?array $branchScope): void
    {
        if ($branchScope !== null
            && ($accountBranchId === null || ! in_array($accountBranchId, $branchScope, true))) {
            abort(403, 'دسترسی به حساب بانکی این تراکنش برای شما مجاز نیست.');
        }
    }

    private function workspace(int $workspaceId, User $actor, bool $write = false, ?string $additionalViewPermission = null): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        if ($write) {
            $this->authorization->assertCanManage($workspace, $tenant, $actor, true);
        } else {
            $this->authorization->assertCanView($workspace, $tenant, $actor, $additionalViewPermission);
        }

        if (! $workspace->isBusiness()) {
            throw ValidationException::withMessages([
                'workspace' => 'این عملیات فقط در فضای کاری کسب‌وکار قابل انجام است.',
            ]);
        }

        $hasOrganization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->exists();

        if (! $hasOrganization) {
            throw ValidationException::withMessages([
                'workspace' => 'ابتدا اطلاعات سازمان این فضای کاری را تکمیل کنید.',
            ]);
        }

        return [$tenant, $workspace];
    }

    /**
     * Normalize an optional AP/AR payment date into Workspace-local and UTC
     * representations. The UTC instant is the idempotency contract; the local
     * representation is passed to the journal service with the same timezone.
     *
     * @return array{local:string,utc:string,provided:bool}
     */
    private function normalizePaymentEffectiveAt(
        mixed $value,
        string $timezone,
        string $field,
    ): array {
        try {
            if ($value === null || $value === '') {
                $occurredAt = CarbonImmutable::now($timezone);
            } elseif (! is_string($value) || trim($value) === '' || mb_strlen($value) > 100) {
                throw new \InvalidArgumentException('Payment effective date is invalid.');
            } else {
                $occurredAt = CarbonImmutable::parse(trim($value), $timezone);
            }

            return [
                'local' => $occurredAt->setTimezone($timezone)->toDateTimeString(),
                'utc' => $occurredAt->utc()->toDateTimeString(),
                'provided' => $value !== null && $value !== '',
            ];
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                $field => 'تاریخ مؤثر پرداخت باید یک تاریخ و زمان معتبر باشد.',
            ]);
        }
    }

    private function organization(int $tenantId, int $workspaceId): object
    {
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->first(['tenant_id', 'workspace_id', 'currency', 'timezone', 'currency_precision', 'rounding_mode']);

        abort_unless($organization, 404);

        return $organization;
    }

    private function audit(
        int $tenantId,
        int $workspaceId,
        int $actorId,
        string $event,
        string $subject,
        int $subjectId,
        array $metadata = [],
    ): void {
        DB::table('audit_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId,
            'event_key' => $event,
            'subject_type' => $subject,
            'subject_id' => $subjectId,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function normalizeAmount(
        string|int $amount,
        string $currency,
        object $organization,
        bool $rejectPrecisionLoss = true,
    ): string {
        $isBaseCurrency = strtoupper($currency) === strtoupper((string) $organization->currency);

        $normalized = $this->currencyPolicy->normalize(
            (string) $amount,
            $isBaseCurrency
                ? (int) $organization->currency_precision
                : $this->currencyPolicy->precision($currency),
            $isBaseCurrency ? (string) $organization->rounding_mode : 'half_up',
        );

        if ($rejectPrecisionLoss && Decimal::compare($normalized, (string) $amount) !== 0) {
            throw ValidationException::withMessages([
                'amount' => 'مبلغ با دقت مجاز ارز سازگار نیست؛ سیستم اجازه گردکردن پنهانی مبلغ مالی را نمی‌دهد.',
            ]);
        }

        return $normalized;
    }

    private function fxRate(
        object $organization,
        string $currency,
        mixed $rate,
        ?string $effectiveOn = null,
        string $field = 'exchange_rate',
    ): string {
        $baseCurrency = strtoupper((string) $organization->currency);
        $date = $effectiveOn
            ?? CarbonImmutable::now((string) $organization->timezone)->toDateString();
        $normalizedOverride = null;

        if ($rate !== null && $rate !== '') {
            if ((! is_string($rate) && ! is_int($rate) && ! is_float($rate))
                || (is_float($rate) && ! is_finite($rate))) {
                throw ValidationException::withMessages([
                    $field => 'نرخ تبدیل ارسالی معتبر نیست؛ مبلغ باید عدد متناهی باشد.',
                ]);
            }

            $normalizedOverride = $this->currencyPolicy->normalize((string) $rate, 4);
            if (Decimal::compare($normalizedOverride, '0') <= 0) {
                throw ValidationException::withMessages([
                    $field => 'نرخ تبدیل باید بزرگ‌تر از صفر باشد.',
                ]);
            }
        }

        if ($currency === $baseCurrency) {
            if ($normalizedOverride !== null && Decimal::compare($normalizedOverride, '1.0000') !== 0) {
                throw ValidationException::withMessages([
                    $field => 'نرخ ارز مبنای سازمان همیشه ۱ است و قابل override نیست.',
                ]);
            }

            return '1.0000';
        }

        // Every non-base-currency posting uses the dated, Workspace-owned
        // immutable rate register. A request value is only a consistency
        // assertion; it can never bypass the effective-date resolver.
        $registeredRate = $this->exchangeRateResolver->execute(
            (int) $organization->tenant_id,
            (int) $organization->workspace_id,
            $baseCurrency,
            $currency,
            $date,
        );

        if ($normalizedOverride !== null
            && Decimal::compare($normalizedOverride, $registeredRate) !== 0) {
            throw ValidationException::withMessages([
                $field => 'نرخ ارسالی با آخرین نرخ معتبر ثبت‌شده برای تاریخ مؤثر سند یکسان نیست؛ ابتدا revision نرخ Workspace را ثبت کنید.',
            ]);
        }

        return $registeredRate;
    }

    /**
     * Resolve the actual cash/bank amount independently from the document amount.
     *
     * @return array{currency:string, amount:string, exchange_rate:string, base_amount:string}
     */
    private function resolvePaymentAccountAmounts(
        object $account,
        object $organization,
        string $documentCurrency,
        string $documentAmount,
        string $documentRate,
        array $data,
        ?string $effectiveOn = null,
    ): array {
        $documentCurrency = $this->currencyPolicy->assertCurrency($documentCurrency);
        $accountCurrency = $this->currencyPolicy->assertCurrency((string) $account->currency);
        $baseCurrency = $this->currencyPolicy->assertCurrency((string) $organization->currency);

        if ($accountCurrency === $documentCurrency) {
            $accountAmount = $documentAmount;
            $accountRate = $documentRate;
        } elseif ($accountCurrency === $baseCurrency) {
            $accountAmount = $this->baseAmount($documentAmount, $documentRate, $organization);
            $accountRate = '1.0000';
        } else {
            $rawAccountAmount = $data['account_amount'] ?? null;
            if (! is_string($rawAccountAmount) && ! is_int($rawAccountAmount)) {
                throw ValidationException::withMessages([
                    'account_amount' => 'مبلغ واقعی تراکنش به ارز حساب الزامی است.',
                ]);
            }

            $accountAmount = $this->normalizeAmount((string) $rawAccountAmount, $accountCurrency, $organization);
            if (Decimal::compare($accountAmount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'account_amount' => 'مبلغ تراکنش به ارز حساب باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $accountRate = $this->fxRate(
                $organization,
                $accountCurrency,
                $data['account_exchange_rate'] ?? null,
                $effectiveOn,
                'account_exchange_rate',
            );
        }

        return [
            'currency' => $accountCurrency,
            'amount' => $accountAmount,
            'exchange_rate' => $accountRate,
            'base_amount' => $this->baseAmount($accountAmount, $accountRate, $organization),
        ];
    }

    private function baseAmount(string $amount, string $rate, object $organization): string
    {
        return $this->currencyPolicy->toBase(
            $amount,
            $rate,
            (int) $organization->currency_precision,
            (string) $organization->rounding_mode,
        );
    }

    private function accountId(int $tenantId, int $workspaceId, string $code): int
    {
        $id = $this->chart->idForCode($tenantId, $workspaceId, $code);

        if ($id < 1) {
            throw ValidationException::withMessages([
                'chart_account_id' => 'حساب پیش‌فرض موردنیاز در کدینگ مالی وجود ندارد.',
            ]);
        }

        return $id;
    }

    /**
     * Resolve an explicitly approved inventory/COGS chart mapping. The old
     * system chart codes remain a compatibility fallback only when no mapping
     * has ever been configured for that role.
     */
    private function mappedChartAccountId(
        int $tenantId,
        int $workspaceId,
        string $mappingRole,
        string $accountType,
    ): ?int {
        $mapping = DB::table('manufacturing_ledger_account_mappings')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('mapping_role', $mappingRole)
            ->orderByDesc('revision')
            ->first(['chart_account_id']);

        if ($mapping === null) {
            return null;
        }

        $accountId = DB::table('financial_chart_accounts as accounts')
            ->where('accounts.tenant_id', $tenantId)
            ->where('accounts.workspace_id', $workspaceId)
            ->where('accounts.id', $mapping->chart_account_id)
            ->where('accounts.account_type', $accountType)
            ->where('accounts.normal_side', 'debit')
            ->where('accounts.is_active', true)
            ->whereNull('accounts.financial_account_id')
            ->whereNull('accounts.financial_category_id')
            ->whereNotExists(function ($children): void {
                $children->selectRaw('1')
                    ->from('financial_chart_accounts as child_accounts')
                    ->whereColumn('child_accounts.tenant_id', 'accounts.tenant_id')
                    ->whereColumn('child_accounts.workspace_id', 'accounts.workspace_id')
                    ->whereColumn('child_accounts.parent_account_id', 'accounts.id');
            })
            ->value('accounts.id');

        if ($accountId === null) {
            throw ValidationException::withMessages([
                'chart_account_id' => 'حساب نگاشت‌شده غیرفعال یا از نظر ماهیت حسابداری نامعتبر شده است؛ پیش از ثبت سند، نگاشت را با مدیر مالی اصلاح کنید.',
            ]);
        }

        return (int) $accountId;
    }

    private function inventoryChartAccountId(int $tenantId, int $workspaceId): int
    {
        return $this->mappedChartAccountId(
            $tenantId,
            $workspaceId,
            'inventory_asset',
            'asset',
        ) ?? $this->accountId($tenantId, $workspaceId, '1200');
    }

    private function costOfGoodsSoldChartAccountId(int $tenantId, int $workspaceId): int
    {
        return $this->mappedChartAccountId(
            $tenantId,
            $workspaceId,
            'cost_of_goods_sold_expense',
            'expense',
        ) ?? $this->accountId($tenantId, $workspaceId, '5000');
    }

    /**
     * Read the exact WAC snapshots generated by shared inventory finalization.
     * Missing or foreign-currency costs are never replaced with catalog prices
     * or zero.
     *
     * @return array{amount: string, currency: string}|null
     */
    private function saleInventoryCostSnapshot(
        int $tenantId,
        int $workspaceId,
        int $saleOrderId,
        object $organization,
    ): ?array {
        $trackedLineCount = DB::table('operations_sales_order_items as items')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'items.product_id')
                    ->on('products.tenant_id', '=', 'items.tenant_id')
                    ->on('products.workspace_id', '=', 'items.workspace_id');
            })
            ->where('items.tenant_id', $tenantId)
            ->where('items.workspace_id', $workspaceId)
            ->where('items.sale_order_id', $saleOrderId)
            ->where('products.track_inventory', true)
            ->count();

        if ($trackedLineCount === 0) {
            return null;
        }

        $movements = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('type', 'sale')
            ->where('reference_type', 'sale_order')
            ->where('reference_id', $saleOrderId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'total_cost', 'valuation_currency']);

        if ($movements->count() !== $trackedLineCount) {
            throw ValidationException::withMessages([
                'inventory_cost' => 'Snapshot بهای خروج انبار برای تمام اقلام انباری سفارش فروش موجود نیست؛ ثبت مالی فروش متوقف شد.',
            ]);
        }

        $baseCurrency = strtoupper((string) $organization->currency);
        $totalCost = '0.0000';

        foreach ($movements as $movement) {
            $movementCurrency = strtoupper((string) ($movement->valuation_currency ?? ''));

            if ($movement->total_cost === null
                || $movementCurrency !== $baseCurrency
                || Decimal::compare((string) $movement->total_cost, '0') <= 0) {
                throw ValidationException::withMessages([
                    'inventory_cost' => 'بهای معتبر و مثبت با ارز مبنای سازمان برای تمام خروج‌های انبار لازم است؛ قیمت صفر یا قیمت روز کاتالوگ جایگزین نمی‌شود.',
                ]);
            }

            $totalCost = Decimal::add($totalCost, (string) $movement->total_cost);
        }

        $normalizedCost = $this->currencyPolicy->normalize(
            $totalCost,
            (int) $organization->currency_precision,
            (string) $organization->rounding_mode,
        );

        if (Decimal::compare($normalizedCost, $totalCost) !== 0) {
            throw ValidationException::withMessages([
                'inventory_cost' => 'بهای میانگین موزون با دقت ارز مبنای دفترکل قابل ثبت دقیق نیست؛ گردکردن خودکار می‌تواند موجودی و بهای فروش را نامتوازن کند.',
            ]);
        }

        return [
            'amount' => $totalCost,
            'currency' => $baseCurrency,
        ];
    }

    /**
     * Called inside the authorized purchase-receipt transaction. It creates a
     * draft payable only; receiving stock never silently posts a financial
     * liability on behalf of an operator who may not have finance.manage.
     */
    /**
     * Record an actual cash/bank refund received from a supplier for a
     * stock-tracked purchase return. Inventory is credited at the immutable
     * weighted-average cost recorded by the return stock movements; the
     * difference from the supplier's refund is posted to purchase-price
     * variance, never to sales revenue.
     *
     * Non-stock lines are rejected until their original expense/AP receipt
     * allocation can be identified without guessing across multiple receipts.
     */
    public function postPurchaseReturnCashRefund(
        int $workspaceId,
        int $purchaseOrderId,
        int $purchaseReturnId,
        int $financialAccountId,
        string $refundAmountInput,
        User $actor,
    ): int {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $purchaseOrderId,
            $purchaseReturnId,
            $financialAccountId,
            $refundAmountInput,
            $actor,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $tenantId = (int) $tenant->getKey();
            $lockedWorkspaceId = (int) $lockedWorkspace->getKey();
            $branchScope = $this->financialBranchScope($tenantId, $lockedWorkspaceId, $actor);
            $organization = $this->organization($tenantId, $lockedWorkspaceId);
            $baseCurrency = $this->currencyPolicy->assertCurrency((string) $organization->currency);

            $order = DB::table('operations_purchase_orders')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $purchaseOrderId)
                ->lockForUpdate()
                ->first();

            abort_unless($order, 404);

            $return = DB::table('operations_purchase_returns')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('purchase_order_id', $purchaseOrderId)
                ->where('id', $purchaseReturnId)
                ->lockForUpdate()
                ->first();

            abort_unless($return, 404);

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $order->warehouse_id)
                ->lockForUpdate()
                ->first(['branch_id']);

            abort_unless($warehouse, 404);
            $branchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;
            $this->assertFinancialBranchAccess($branchId, $branchScope);

            if (strtoupper((string) $order->currency) !== $baseCurrency) {
                throw ValidationException::withMessages([
                    'currency' => 'برگشت نقدی خرید فقط زمانی قابل ثبت است که ارز سفارش با ارز مبنای سازمان یکسان باشد.',
                ]);
            }

            $cashAccount = DB::table('financial_accounts')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $financialAccountId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first(['id', 'type', 'currency', 'branch_id']);

            if (! $cashAccount || ! in_array((string) $cashAccount->type, ['cash', 'bank'], true)) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'برای دریافت بازپرداخت، حساب فعال نقدی یا بانکی انتخاب کنید.',
                ]);
            }

            if (strtoupper((string) $cashAccount->currency) !== $baseCurrency) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'ارز حساب دریافت‌کننده باید با ارز مبنای سازمان یکسان باشد.',
                ]);
            }

            $cashAccountBranchId = $cashAccount->branch_id === null ? null : (int) $cashAccount->branch_id;
            $this->assertFinancialBranchAccess($cashAccountBranchId, $branchScope);
            if ($cashAccountBranchId !== null && $cashAccountBranchId !== $branchId) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب دریافت‌کننده باید به همان شعبه انبار مرجوعی متصل باشد.',
                ]);
            }

            $this->chart->ensure($lockedWorkspace, $actor);
            $cashChartAccountId = $this->chart->idForFinancialAccount(
                $tenantId,
                $lockedWorkspaceId,
                $financialAccountId,
            );
            if ($cashChartAccountId < 1) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب دریافت‌کننده در کدینگ دفترکل فعال نیست.',
                ]);
            }

            $returnItems = DB::table('operations_purchase_return_items as return_items')
                ->join('operations_purchase_order_items as order_items', function ($join): void {
                    $join->on('order_items.id', '=', 'return_items.purchase_order_item_id')
                        ->on('order_items.tenant_id', '=', 'return_items.tenant_id')
                        ->on('order_items.workspace_id', '=', 'return_items.workspace_id');
                })
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.id', '=', 'order_items.product_id')
                        ->on('products.tenant_id', '=', 'order_items.tenant_id')
                        ->on('products.workspace_id', '=', 'order_items.workspace_id');
                })
                ->where('return_items.tenant_id', $tenantId)
                ->where('return_items.workspace_id', $lockedWorkspaceId)
                ->where('return_items.purchase_return_id', $purchaseReturnId)
                ->orderBy('return_items.id')
                ->lockForUpdate()
                ->get([
                    'return_items.purchase_order_item_id',
                    'return_items.quantity',
                    'order_items.product_id',
                    'order_items.unit_price',
                    'products.track_inventory',
                ]);

            if ($returnItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'برای این مرجوعی قلم قابل ثبت مالی وجود ندارد.',
                ]);
            }

            if ($returnItems->contains(static fn (object $item): bool => ! (bool) $item->track_inventory)) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'بازپرداخت نقدی اقلام غیرانبارگردانی تا زمان اتصال به سند هزینه و رسید پرداختنی پشتیبانی نمی‌شود؛ برای این اقلام از مسیر اعتبار تأمین‌کننده و تطبیق پرداختنی استفاده کنید.',
                ]);
            }

            $returnTotal = '0.0000';
            $expectedMovementKeys = [];
            foreach ($returnItems as $item) {
                $lineAmount = $this->normalizeAmount(
                    Decimal::multiply((string) $item->quantity, (string) $item->unit_price),
                    $baseCurrency,
                    $organization,
                    false,
                );
                $returnTotal = Decimal::add($returnTotal, $lineAmount);
                $expectedMovementKeys[] = hash(
                    'sha256',
                    (string) $return->idempotency_key.':'.(int) $item->purchase_order_item_id,
                );
            }

            $refundAmount = $this->currencyPolicy->normalize(
                $refundAmountInput,
                (int) $organization->currency_precision,
                (string) $organization->rounding_mode,
            );

            if (Decimal::compare($refundAmount, '0') <= 0
                || Decimal::compare($refundAmount, $returnTotal) !== 0
                || Decimal::compare($refundAmountInput, $refundAmount) !== 0) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'مبلغ بازپرداخت باید مثبت، دقیق و برابر ارزش تاریخی اقلام مرجوعی باشد.',
                ]);
            }

            $journalIdempotencyKey = 'purchase-return-cash-refund:'.$purchaseReturnId;
            $storedJournalKey = hash('sha256', $journalIdempotencyKey);

            if ($return->ledger_entry_id !== null) {
                $existingEntry = DB::table('ledger_entries')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $lockedWorkspaceId)
                    ->where('id', $return->ledger_entry_id)
                    ->where('idempotency_key', $storedJournalKey)
                    ->first(['id']);

                $existingRefund = DB::table('financial_purchase_return_refunds')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $lockedWorkspaceId)
                    ->where('purchase_return_id', $purchaseReturnId)
                    ->where('journal_entry_id', $return->ledger_entry_id)
                    ->first();

                if ($existingEntry
                    && $existingRefund
                    && (int) $existingRefund->financial_account_id === $financialAccountId
                    && Decimal::compare((string) $existingRefund->amount, $refundAmount) === 0
                    && strtoupper((string) $existingRefund->currency) === $baseCurrency
                    && strtoupper((string) $existingRefund->account_currency) === strtoupper((string) $cashAccount->currency)
                    && hash_equals((string) $existingRefund->reason, (string) ($return->reason ?? ''))) {
                    return (int) $existingEntry->id;
                }

                throw ValidationException::withMessages([
                    'refund_amount' => 'برای این مرجوعی سند مالی دیگری ثبت شده یا سابقه بازپرداخت کامل نیست؛ تطبیق دستی لازم است.',
                ]);
            }

            $movements = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('type', 'purchase_return')
                ->where('reference_type', 'purchase_return')
                ->where('reference_id', $purchaseReturnId)
                ->whereIn('idempotency_key', $expectedMovementKeys)
                ->orderBy('id')
                ->lockForUpdate()
                ->get([
                    'idempotency_key',
                    'quantity',
                    'total_cost',
                    'unit_cost',
                    'valuation_currency',
                ])
                ->keyBy('idempotency_key');

            if ($movements->count() !== count($expectedMovementKeys)) {
                throw ValidationException::withMessages([
                    'inventory_cost' => 'Snapshot بهای میانگین موزون برای تمام اقلام مرجوعی موجود نیست؛ ثبت بازپرداخت متوقف شد.',
                ]);
            }

            $inventoryCost = '0.0000';
            foreach ($returnItems as $item) {
                $movementKey = hash(
                    'sha256',
                    (string) $return->idempotency_key.':'.(int) $item->purchase_order_item_id,
                );
                $movement = $movements->get($movementKey);

                if ($movement === null
                    || Decimal::compare((string) $movement->quantity, '-'.(string) $item->quantity) !== 0
                    || $movement->total_cost === null
                    || $movement->unit_cost === null
                    || strtoupper((string) $movement->valuation_currency) !== $baseCurrency
                    || Decimal::compare((string) $movement->total_cost, '0') <= 0
                    || Decimal::compare((string) $movement->unit_cost, '0') <= 0) {
                    throw ValidationException::withMessages([
                        'inventory_cost' => 'Snapshot بهای خروج مرجوعی ناقص یا با مقدار برگشتی ناسازگار است.',
                    ]);
                }

                $normalizedMovementCost = $this->normalizeAmount(
                    (string) $movement->total_cost,
                    $baseCurrency,
                    $organization,
                    false,
                );

                // The immutable stock movement retains its full four-decimal valuation.
                // The journal uses the Workspace currency precision and the difference
                // is captured in purchase-price variance, never discarded or guessed.
                $inventoryCost = Decimal::add($inventoryCost, $normalizedMovementCost);
            }

            if (Decimal::compare($inventoryCost, '0') <= 0) {
                throw ValidationException::withMessages([
                    'inventory_cost' => 'بهای میانگین موزون مرجوعی باید مثبت باشد.',
                ]);
            }

            $inventoryChartAccountId = $this->inventoryChartAccountId($tenantId, $lockedWorkspaceId);
            $purchasePriceVarianceAccountId = $this->accountId($tenantId, $lockedWorkspaceId, '5200');
            $priceVariance = Decimal::subtractSigned($refundAmount, $inventoryCost);

            $journalLines = [
                [
                    'chart_account_id' => $cashChartAccountId,
                    'side' => 'debit',
                    'amount' => $refundAmount,
                ],
                [
                    'chart_account_id' => $inventoryChartAccountId,
                    'side' => 'credit',
                    'amount' => $inventoryCost,
                ],
            ];

            if (Decimal::compare($priceVariance, '0') > 0) {
                $journalLines[] = [
                    'chart_account_id' => $purchasePriceVarianceAccountId,
                    'side' => 'credit',
                    'amount' => $priceVariance,
                ];
            } elseif (Decimal::compare($priceVariance, '0') < 0) {
                $journalLines[] = [
                    'chart_account_id' => $purchasePriceVarianceAccountId,
                    'side' => 'debit',
                    'amount' => Decimal::subtract('0.0000', $priceVariance),
                ];
            }

            $occurredAt = CarbonImmutable::parse((string) $return->created_at, 'UTC')
                ->setTimezone((string) $organization->timezone)
                ->toDateTimeString();

            $journalEntryId = $this->journals->execute($lockedWorkspace, $actor, [
                'currency' => $baseCurrency,
                'occurred_at' => $occurredAt,
                'description' => 'بازپرداخت نقدی مرجوعی خرید '.$order->number,
                'source_type' => 'purchase_return_cash_refund',
                'source_id' => $purchaseReturnId,
                'idempotency_key' => $journalIdempotencyKey,
                'branch_id' => $branchId,
                'lines' => $journalLines,
            ]);

            $refundPayloadHash = hash('sha256', json_encode([
                'purchase_return_id' => $purchaseReturnId,
                'financial_account_id' => $financialAccountId,
                'amount' => $refundAmount,
                'currency' => $baseCurrency,
                'inventory_cost' => $inventoryCost,
                'purchase_price_variance' => $priceVariance,
                'reason' => (string) ($return->reason ?? ''),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            DB::table('financial_purchase_return_refunds')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $lockedWorkspaceId,
                'branch_id' => $branchId,
                'purchase_return_id' => $purchaseReturnId,
                'financial_account_id' => $financialAccountId,
                'journal_entry_id' => $journalEntryId,
                'currency' => $baseCurrency,
                'account_currency' => strtoupper((string) $cashAccount->currency),
                'amount' => $refundAmount,
                'base_amount' => $refundAmount,
                'inventory_cost' => $inventoryCost,
                'purchase_price_variance' => $priceVariance,
                'reason' => mb_substr((string) ($return->reason ?? ''), 0, 180, 'UTF-8'),
                'idempotency_key' => $journalIdempotencyKey,
                'payload_hash' => $refundPayloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('operations_purchase_returns')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $purchaseReturnId)
                ->update([
                    'ledger_entry_id' => $journalEntryId,
                    'updated_at' => now(),
                ]);

            $this->audit(
                $tenantId,
                $lockedWorkspaceId,
                (int) $actor->getKey(),
                'financial.purchase_return.cash_refunded',
                'operations_purchase_return',
                $purchaseReturnId,
                [
                    'purchase_order_id' => $purchaseOrderId,
                    'cash_account_id' => $financialAccountId,
                    'refund_amount' => $refundAmount,
                    'inventory_cost' => $inventoryCost,
                    'purchase_price_variance' => $priceVariance,
                    'currency' => $baseCurrency,
                    'movement_count' => $movements->count(),
                    'journal_entry_id' => $journalEntryId,
                ],
            );

            return $journalEntryId;
        });
    }

    /**
     * Apply a supplier credit note to the single posted payable associated with
     * the purchase order. This path is intentionally unavailable when receipts
     * created multiple payables: return-to-receipt allocation must be explicit
     * before a credit can reduce one of several liabilities.
     */
    public function postPurchaseReturnSupplierCreditNote(
        int $workspaceId,
        int $purchaseOrderId,
        int $purchaseReturnId,
        int $payableId,
        string $reason,
        User $actor,
    ): int {
        $reason = trim($reason);

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل اعتبار تأمین‌کننده باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $purchaseOrderId,
            $purchaseReturnId,
            $payableId,
            $reason,
            $actor,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $tenantId = (int) $tenant->getKey();
            $lockedWorkspaceId = (int) $lockedWorkspace->getKey();
            $branchScope = $this->financialBranchScope($tenantId, $lockedWorkspaceId, $actor);
            $organization = $this->organization($tenantId, $lockedWorkspaceId);
            $baseCurrency = $this->currencyPolicy->assertCurrency((string) $organization->currency);

            $order = DB::table('operations_purchase_orders')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $purchaseOrderId)
                ->lockForUpdate()
                ->first();

            abort_unless($order, 404);

            $return = DB::table('operations_purchase_returns')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('purchase_order_id', $purchaseOrderId)
                ->where('id', $purchaseReturnId)
                ->lockForUpdate()
                ->first();

            abort_unless($return, 404);

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $order->warehouse_id)
                ->first(['branch_id']);

            abort_unless($warehouse, 404);
            $branchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;
            $this->assertFinancialBranchAccess($branchId, $branchScope);

            $existingCredit = DB::table('financial_payable_credit_notes')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('purchase_return_id', $purchaseReturnId)
                ->first();

            if ($existingCredit) {
                if ((int) $existingCredit->payable_id === $payableId
                    && (int) $existingCredit->created_by === (int) $actor->getKey()
                    && hash_equals((string) $existingCredit->reason, $reason)) {
                    return (int) $existingCredit->journal_entry_id;
                }

                throw ValidationException::withMessages([
                    'purchase_return' => 'برای این مرجوعی قبلاً اعتبار تأمین‌کننده با مشخصات دیگری صادر شده است.',
                ]);
            }

            if ($return->ledger_entry_id !== null) {
                throw ValidationException::withMessages([
                    'purchase_return' => 'برای این مرجوعی قبلاً سند مالی ثبت شده است؛ اعتبار تأمین‌کننده و بازپرداخت نقدی قابل ثبت هم‌زمان نیستند.',
                ]);
            }

            $payable = DB::table('financial_payables')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('purchase_order_id', $purchaseOrderId)
                ->where('id', $payableId)
                ->whereNull('payroll_slip_id')
                ->whereNotNull('journal_entry_id')
                ->lockForUpdate()
                ->first();

            if (! $payable || $payable->purchase_receipt_id === null) {
                throw ValidationException::withMessages([
                    'payable_id' => 'پرداختنی انتخاب‌شده برای این سفارش و یک رسید مشخص معتبر نیست.',
                ]);
            }

            $purchaseReceipt = DB::table('operations_purchase_receipts')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('purchase_order_id', $purchaseOrderId)
                ->where('id', (int) $payable->purchase_receipt_id)
                ->first(['id']);

            if (! $purchaseReceipt) {
                throw ValidationException::withMessages([
                    'payable_id' => 'رسید پرداختنی انتخاب‌شده به سفارش خرید تعلق ندارد.',
                ]);
            }

            $this->assertFinancialBranchAccess(
                $payable->branch_id === null ? null : (int) $payable->branch_id,
                $branchScope,
            );

            if ($order->party_id === null
                || (int) $payable->supplier_party_id !== (int) $order->party_id
                || ($payable->branch_id === null ? null : (int) $payable->branch_id) !== $branchId
                || $payable->purchase_order_id === null
                || (int) $payable->purchase_order_id !== $purchaseOrderId
                || $payable->journal_entry_id === null
                || ! in_array((string) $payable->status, ['open', 'partially_paid'], true)
                || strtoupper((string) $payable->currency) !== strtoupper((string) $order->currency)
                || $payable->exchange_rate === null
                || Decimal::compare((string) $payable->exchange_rate, '0') <= 0) {
                throw ValidationException::withMessages([
                    'payable_id' => 'سند پرداختنی باید ثبت‌شده، باز و هم‌ارز ارز سفارش باشد.',
                ]);
            }

            $returnItems = DB::table('operations_purchase_return_items as return_items')
                ->join('operations_purchase_order_items as order_items', function ($join): void {
                    $join->on('order_items.id', '=', 'return_items.purchase_order_item_id')
                        ->on('order_items.tenant_id', '=', 'return_items.tenant_id')
                        ->on('order_items.workspace_id', '=', 'return_items.workspace_id');
                })
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.id', '=', 'order_items.product_id')
                        ->on('products.tenant_id', '=', 'order_items.tenant_id')
                        ->on('products.workspace_id', '=', 'order_items.workspace_id');
                })
                ->join('operations_purchase_receipt_items as receipt_items', function ($join) use ($payable): void {
                    $join->on('receipt_items.id', '=', 'return_items.purchase_receipt_item_id')
                        ->on('receipt_items.tenant_id', '=', 'return_items.tenant_id')
                        ->on('receipt_items.workspace_id', '=', 'return_items.workspace_id')
                        ->where('receipt_items.receipt_id', (int) $payable->purchase_receipt_id);
                })
                ->join('financial_payable_items as payable_items', function ($join) use ($payableId): void {
                    $join->on('payable_items.purchase_receipt_item_id', '=', 'receipt_items.id')
                        ->on('payable_items.tenant_id', '=', 'receipt_items.tenant_id')
                        ->on('payable_items.workspace_id', '=', 'receipt_items.workspace_id')
                        ->where('payable_items.payable_id', $payableId);
                })
                ->where('return_items.tenant_id', $tenantId)
                ->where('return_items.workspace_id', $lockedWorkspaceId)
                ->where('return_items.purchase_return_id', $purchaseReturnId)
                ->orderBy('return_items.id')
                ->lockForUpdate()
                ->get([
                    'return_items.purchase_order_item_id',
                    'return_items.purchase_receipt_item_id',
                    'return_items.quantity',
                    'receipt_items.quantity as receipt_item_quantity',
                    'products.track_inventory',
                    'payable_items.quantity as receipted_quantity',
                    'payable_items.unit_price as supplier_unit_price',
                    'payable_items.is_inventory',
                ]);

            $returnItemCount = DB::table('operations_purchase_return_items')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('purchase_return_id', $purchaseReturnId)
                ->count();

            if ($returnItems->isEmpty() || $returnItems->count() !== $returnItemCount) {
                throw ValidationException::withMessages([
                    'purchase_return' => 'همه اقلام مرجوعی به رسید پرداختنی انتخاب‌شده قابل تخصیص نیستند.',
                ]);
            }

            if ($returnItems->contains(static fn (object $item): bool => ! (bool) $item->track_inventory
                || ! (bool) $item->is_inventory)) {
                throw ValidationException::withMessages([
                    'purchase_return' => 'اعتبار خودکار فقط برای اقلام انبارگردانی‌شده پشتیبانی می‌شود؛ اقلام هزینه‌ای نیازمند تخصیص به سند هزینه اصلی هستند.',
                ]);
            }

            $currency = $this->currencyPolicy->assertCurrency((string) $payable->currency);
            $creditAmount = '0.0000';
            $expectedMovementKeys = [];

            foreach ($returnItems as $item) {
                $allocatedReturnQuantities = DB::table('operations_purchase_return_items')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $lockedWorkspaceId)
                    ->where('purchase_receipt_item_id', (int) $item->purchase_receipt_item_id)
                    ->orderBy('id')
                    ->pluck('quantity');
                $allocatedReturnAmount = '0.0000';
                foreach ($allocatedReturnQuantities as $allocatedReturnQuantity) {
                    $allocatedReturnAmount = Decimal::add(
                        $allocatedReturnAmount,
                        (string) $allocatedReturnQuantity,
                    );
                }

                if ($item->purchase_receipt_item_id === null
                    || Decimal::compare((string) $item->receipt_item_quantity, (string) $item->receipted_quantity) !== 0
                    || Decimal::compare($allocatedReturnAmount, (string) $item->receipt_item_quantity) > 0) {
                    throw ValidationException::withMessages([
                        'purchase_return' => 'تخصیص مرجوعی به رسید یا مقدار باقی‌مانده ریزقلم پرداختنی معتبر نیست.',
                    ]);
                }

                $lineAmount = $this->normalizeAmount(
                    Decimal::multiply((string) $item->quantity, (string) $item->supplier_unit_price),
                    $currency,
                    $organization,
                    false,
                );
                $creditAmount = Decimal::add($creditAmount, $lineAmount);
                $expectedMovementKeys[] = hash(
                    'sha256',
                    (string) $return->idempotency_key.':'.(int) $item->purchase_order_item_id,
                );
            }

            if (Decimal::compare($creditAmount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ اعتبار تأمین‌کننده باید مثبت باشد.',
                ]);
            }

            $payableBalanceBefore = Decimal::subtract(
                (string) $payable->total_amount,
                (string) $payable->paid_amount,
            );

            if (Decimal::compare($creditAmount, $payableBalanceBefore) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ اعتبار از مانده پرداختنی بیشتر است؛ مازاد باید به‌صورت بازپرداخت نقدی و جداگانه ثبت شود.',
                ]);
            }

            $rate = (string) $payable->exchange_rate;
            $baseCreditAmount = $this->baseAmount($creditAmount, $rate, $organization);
            $newPayableTotal = Decimal::subtract((string) $payable->total_amount, $creditAmount);
            $newPayableBalanceAfter = Decimal::subtract($newPayableTotal, (string) $payable->paid_amount);
            $newPayableBaseTotal = Decimal::subtract((string) $payable->base_total, $baseCreditAmount);

            if (Decimal::compare($newPayableBalanceAfter, '0') < 0
                || Decimal::compare($newPayableBaseTotal, '0') < 0
                || Decimal::compare($baseCreditAmount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'اعتبار با مانده ثبت‌شده یا دقت ارز مبنا سازگار نیست.',
                ]);
            }

            $movements = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('type', 'purchase_return')
                ->where('reference_type', 'purchase_return')
                ->where('reference_id', $purchaseReturnId)
                ->whereIn('idempotency_key', $expectedMovementKeys)
                ->orderBy('id')
                ->lockForUpdate()
                ->get([
                    'idempotency_key',
                    'quantity',
                    'total_cost',
                    'unit_cost',
                    'valuation_currency',
                ])
                ->keyBy('idempotency_key');

            if ($movements->count() !== count($expectedMovementKeys)) {
                throw ValidationException::withMessages([
                    'inventory_cost' => 'Snapshot بهای میانگین موزون برای تمام اقلام مرجوعی موجود نیست.',
                ]);
            }

            $inventoryCost = '0.0000';
            foreach ($returnItems as $item) {
                $movementKey = hash(
                    'sha256',
                    (string) $return->idempotency_key.':'.(int) $item->purchase_order_item_id,
                );
                $movement = $movements->get($movementKey);

                if ($movement === null
                    || Decimal::compare((string) $movement->quantity, '-'.(string) $item->quantity) !== 0
                    || $movement->total_cost === null
                    || strtoupper((string) $movement->valuation_currency) !== $baseCurrency) {
                    throw ValidationException::withMessages([
                        'inventory_cost' => 'Snapshot بهای انبار مرجوعی ناقص یا ناسازگار است.',
                    ]);
                }

                $inventoryCost = Decimal::add(
                    $inventoryCost,
                    $this->normalizeAmount((string) $movement->total_cost, $baseCurrency, $organization, false),
                );
            }

            $payloadHash = hash('sha256', json_encode([
                'purchase_order_id' => $purchaseOrderId,
                'purchase_return_id' => $purchaseReturnId,
                'payable_id' => $payableId,
                'credit_amount' => $creditAmount,
                'base_credit_amount' => $baseCreditAmount,
                'inventory_cost' => $inventoryCost,
                'exchange_rate' => $rate,
                'reason' => $reason,
                'actor_id' => (int) $actor->getKey(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingByKey = DB::table('financial_payable_credit_notes')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('idempotency_key', 'purchase-return-credit-note:'.$purchaseReturnId)
                ->first();

            if ($existingByKey) {
                if (hash_equals((string) $existingByKey->payload_hash, $payloadHash)) {
                    return (int) $existingByKey->journal_entry_id;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'این کلید اعتبار تأمین‌کننده قبلاً با اطلاعات دیگری ثبت شده است.',
                ]);
            }

            if ($return->ledger_entry_id !== null) {
                throw ValidationException::withMessages([
                    'purchase_return' => 'مرجوعی قبلاً در دفترکل ثبت شده است؛ اعتبار تأمین‌کننده تکراری مجاز نیست.',
                ]);
            }

            $this->chart->ensure($lockedWorkspace, $actor);
            $payableControlAccountId = $this->accountId($tenantId, $lockedWorkspaceId, '2000');
            $inventoryChartAccountId = $this->inventoryChartAccountId($tenantId, $lockedWorkspaceId);
            $purchasePriceVarianceAccountId = $this->accountId($tenantId, $lockedWorkspaceId, '5200');
            $priceVariance = Decimal::subtractSigned($baseCreditAmount, $inventoryCost);

            $journalLines = [
                [
                    'chart_account_id' => $payableControlAccountId,
                    'side' => 'debit',
                    'amount' => $baseCreditAmount,
                ],
                [
                    'chart_account_id' => $inventoryChartAccountId,
                    'side' => 'credit',
                    'amount' => $inventoryCost,
                ],
            ];

            if (Decimal::compare($priceVariance, '0') > 0) {
                $journalLines[] = [
                    'chart_account_id' => $purchasePriceVarianceAccountId,
                    'side' => 'credit',
                    'amount' => $priceVariance,
                ];
            } elseif (Decimal::compare($priceVariance, '0') < 0) {
                $journalLines[] = [
                    'chart_account_id' => $purchasePriceVarianceAccountId,
                    'side' => 'debit',
                    'amount' => Decimal::subtract('0.0000', $priceVariance),
                ];
            }

            $idempotencyKey = 'purchase-return-credit-note:'.$purchaseReturnId;
            $journalEntryId = $this->journals->execute($lockedWorkspace, $actor, [
                'currency' => $baseCurrency,
                'occurred_at' => CarbonImmutable::parse((string) $return->created_at, 'UTC')
                    ->setTimezone((string) $organization->timezone)
                    ->toDateTimeString(),
                'description' => 'اعتبار تأمین‌کننده '.$payable->document_number.' بابت مرجوعی خرید',
                'source_type' => 'purchase_return_supplier_credit_note',
                'source_id' => $purchaseReturnId,
                'idempotency_key' => $idempotencyKey,
                'branch_id' => $branchId,
                'lines' => $journalLines,
            ]);

            $documentNumber = 'AP-CN-'.$payableId.'-'.$purchaseReturnId;
            $creditNoteId = (int) DB::table('financial_payable_credit_notes')->insertGetId([
                'tenant_id' => $tenantId,
                'workspace_id' => $lockedWorkspaceId,
                'branch_id' => $branchId,
                'payable_id' => $payableId,
                'purchase_return_id' => $purchaseReturnId,
                'journal_entry_id' => $journalEntryId,
                'document_number' => $documentNumber,
                'currency' => $currency,
                'amount' => $creditAmount,
                'base_amount' => $baseCreditAmount,
                'inventory_cost' => $inventoryCost,
                'purchase_price_variance' => $priceVariance,
                'exchange_rate' => $rate,
                'payable_balance_before' => $payableBalanceBefore,
                'payable_balance_after' => $newPayableBalanceAfter,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $newStatus = Decimal::compare($newPayableTotal, (string) $payable->paid_amount) === 0
                ? 'paid'
                : (Decimal::compare((string) $payable->paid_amount, '0') > 0 ? 'partially_paid' : 'open');

            DB::table('financial_payables')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $payableId)
                ->update([
                    'total_amount' => $newPayableTotal,
                    'base_total' => $newPayableBaseTotal,
                    'status' => $newStatus,
                    'updated_at' => now(),
                ]);

            DB::table('operations_purchase_returns')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $purchaseReturnId)
                ->update([
                    'ledger_entry_id' => $journalEntryId,
                    'updated_at' => now(),
                ]);

            $this->audit(
                $tenantId,
                $lockedWorkspaceId,
                (int) $actor->getKey(),
                'financial.payable.credit_note.issued',
                'financial_payable_credit_notes',
                $creditNoteId,
                [
                    'payable_id' => $payableId,
                    'purchase_return_id' => $purchaseReturnId,
                    'document_number' => $documentNumber,
                    'amount' => $creditAmount,
                    'base_amount' => $baseCreditAmount,
                    'inventory_cost' => $inventoryCost,
                    'purchase_price_variance' => $priceVariance,
                    'payable_balance_before' => $payableBalanceBefore,
                    'payable_balance_after' => $newPayableBalanceAfter,
                    'journal_entry_id' => $journalEntryId,
                ],
            );

            return $journalEntryId;
        });
    }

    /**
     * Reverse a supplier credit note without mutating its immutable source
     * evidence. The payable balance is restored by the original credit amount.
     */
    public function reversePurchaseReturnCashRefund(
        int $workspaceId,
        int $purchaseOrderId,
        int $purchaseReturnId,
        User $actor,
        array $data,
    ): int {
        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل برگشت بازپرداخت خرید باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای برگشت بازپرداخت خرید معتبر نیست.',
            ]);
        }

        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $purchaseOrderId,
            $purchaseReturnId,
            $actor,
            $reason,
            $idempotencyKey,
            $branchScope,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $order = DB::table('operations_purchase_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $purchaseOrderId)
                ->lockForUpdate()
                ->first();
            abort_unless($order !== null, 404);

            $purchaseReturn = DB::table('operations_purchase_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('purchase_order_id', $purchaseOrderId)
                ->where('id', $purchaseReturnId)
                ->lockForUpdate()
                ->first();
            abort_unless($purchaseReturn !== null, 404);

            $refund = DB::table('financial_purchase_return_refunds')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('purchase_return_id', $purchaseReturnId)
                ->lockForUpdate()
                ->first();
            abort_unless($refund !== null, 404);

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $order->warehouse_id)
                ->first(['branch_id']);
            abort_unless($warehouse !== null, 404);

            $branchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;
            if (($refund->branch_id === null ? null : (int) $refund->branch_id) !== $branchId
                || (int) $purchaseReturn->ledger_entry_id !== (int) $refund->journal_entry_id
                || strtoupper((string) $order->currency) !== strtoupper((string) $refund->currency)
                || Decimal::compare((string) $refund->amount, '0') <= 0
                || Decimal::compare((string) $refund->base_amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'purchase_return_id' => 'بازپرداخت نقدی با سفارش، مرجوعی، شعبه یا سند دفترکل سازگار نیست.',
                ]);
            }

            $this->assertFinancialBranchAccess($branchId, $branchScope);

            $cashAccount = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $refund->financial_account_id)
                ->first(['id', 'type', 'currency', 'branch_id']);
            $cashAccountBranchId = $cashAccount?->branch_id === null
                ? null
                : (int) $cashAccount->branch_id;
            if ($cashAccount === null
                || ! in_array((string) $cashAccount->type, ['cash', 'bank'], true)
                || strtoupper((string) $cashAccount->currency) !== strtoupper((string) $refund->account_currency)
                || ($cashAccountBranchId !== null && $cashAccountBranchId !== $branchId)) {
                throw ValidationException::withMessages([
                    'purchase_return_id' => 'حساب نقدی/بانکی ثبت‌شده برای بازپرداخت با شعبه یا ارز آن سازگار نیست.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'purchase_order_id' => $purchaseOrderId,
                'purchase_return_id' => $purchaseReturnId,
                'refund_id' => (int) $refund->id,
                'reason' => $reason,
                'actor_id' => (int) $actor->getKey(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingReversal = DB::table('financial_purchase_return_refund_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where(function ($query) use ($refund, $idempotencyKey): void {
                    $query->where('refund_id', $refund->id)
                        ->orWhere('idempotency_key', $idempotencyKey);
                })
                ->lockForUpdate()
                ->first();

            if ($existingReversal !== null) {
                $originalJournalEntryId = (int) $refund->journal_entry_id;
                $reversalJournalEntryId = (int) $existingReversal->reversal_journal_entry_id;
                $reversalJournalIsValid = $originalJournalEntryId > 0
                    && $reversalJournalEntryId > 0
                    && (int) $existingReversal->original_journal_entry_id === $originalJournalEntryId
                    && (int) ($existingReversal->branch_id ?? 0) === (int) ($branchId ?? 0)
                    && (int) $existingReversal->created_by === (int) $actor->getKey()
                    && (string) $existingReversal->reason === $reason
                    && DB::table('ledger_entries')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $lockedWorkspace->getKey())
                        ->where('id', $reversalJournalEntryId)
                        ->where('type', 'reversal')
                        ->where('reversal_of_id', $originalJournalEntryId)
                        ->exists();

                $payloadMatches = hash_equals((string) $existingReversal->payload_hash, $payloadHash)
                    && hash_equals((string) $existingReversal->idempotency_key, $idempotencyKey)
                    && (int) $existingReversal->refund_id === (int) $refund->id;

                if ($payloadMatches && $reversalJournalIsValid) {
                    return $reversalJournalEntryId;
                }

                if (! $payloadMatches) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این بازپرداخت قبلاً با درخواست برگشت دیگری ثبت شده است.',
                    ]);
                }

                throw ValidationException::withMessages([
                    'purchase_return_id' => 'شواهد برگشت بازپرداخت با سند اصلی و سند برگشت دفترکل سازگار نیست.',
                ]);
            }

            $originalEntry = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey((int) $refund->journal_entry_id)
                ->firstOrFail();

            if ((int) ($originalEntry->branch_id ?? 0) !== (int) ($branchId ?? 0)) {
                throw ValidationException::withMessages([
                    'purchase_return_id' => 'شعبه سند دفترکل بازپرداخت با شعبه سفارش یکسان نیست.',
                ]);
            }

            $reversal = $this->financialReversals->execute(
                $lockedWorkspace,
                $originalEntry,
                $actor,
                $reason,
                allowPurchaseReturnCashRefundReversal: true,
            );
            $reversalId = (int) $reversal->getKey();

            $evidenceId = (int) DB::table('financial_purchase_return_refund_reversals')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'refund_id' => $refund->id,
                'original_journal_entry_id' => $originalEntry->getKey(),
                'reversal_journal_entry_id' => $reversalId,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'reason' => $reason,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $actor->getKey(),
                'financial.purchase_return.cash_refund_reversed',
                'financial_purchase_return_refund_reversal',
                $evidenceId,
                [
                    'purchase_order_id' => $purchaseOrderId,
                    'purchase_return_id' => $purchaseReturnId,
                    'refund_id' => (int) $refund->id,
                    'original_journal_entry_id' => (int) $originalEntry->getKey(),
                    'reversal_journal_entry_id' => $reversalId,
                    'amount' => (string) $refund->amount,
                    'currency' => (string) $refund->currency,
                ],
            );

            return $reversalId;
        });
    }

    public function reverseSupplierCreditNote(
        int $workspaceId,
        int $payableId,
        int $creditNoteId,
        User $actor,
        array $data,
    ): int {
        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل برگشت اعتبار تأمین‌کننده باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای برگشت اعتبار تأمین‌کننده معتبر نیست.',
            ]);
        }

        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $payableId,
            $creditNoteId,
            $actor,
            $reason,
            $idempotencyKey,
            $branchScope,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $payable = DB::table('financial_payables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $payableId)
                ->whereNull('payroll_slip_id')
                ->lockForUpdate()
                ->first();

            abort_unless($payable !== null, 404);

            $creditNote = DB::table('financial_payable_credit_notes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('payable_id', $payableId)
                ->where('id', $creditNoteId)
                ->lockForUpdate()
                ->first();

            abort_unless($creditNote !== null, 404);

            $purchaseReturn = DB::table('operations_purchase_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $creditNote->purchase_return_id)
                ->lockForUpdate()
                ->first();

            abort_unless($purchaseReturn !== null, 404);

            $order = DB::table('operations_purchase_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $purchaseReturn->purchase_order_id)
                ->first();

            abort_unless($order !== null, 404);

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $order->warehouse_id)
                ->first(['branch_id']);

            abort_unless($warehouse !== null, 404);
            $branchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;

            if ((int) $purchaseReturn->purchase_order_id !== (int) $payable->purchase_order_id
                || (int) $order->party_id !== (int) $payable->supplier_party_id
                || ($payable->branch_id === null ? null : (int) $payable->branch_id) !== $branchId
                || ($creditNote->branch_id === null ? null : (int) $creditNote->branch_id) !== $branchId
                || (int) $purchaseReturn->ledger_entry_id !== (int) $creditNote->journal_entry_id
                || strtoupper((string) $payable->currency) !== strtoupper((string) $creditNote->currency)
                || Decimal::compare((string) $payable->exchange_rate, (string) $creditNote->exchange_rate) !== 0
                || Decimal::compare((string) $creditNote->amount, '0') <= 0
                || Decimal::compare((string) $creditNote->base_amount, '0') <= 0
                || ! in_array((string) $payable->status, ['open', 'partially_paid', 'paid'], true)) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'اعتبار تأمین‌کننده با سفارش، شعبه، پرداختنی یا وضعیت فعلی آن سازگار نیست.',
                ]);
            }

            $this->assertFinancialBranchAccess($branchId, $branchScope);

            $payloadHash = hash('sha256', json_encode([
                'payable_id' => $payableId,
                'credit_note_id' => $creditNoteId,
                'purchase_return_id' => (int) $creditNote->purchase_return_id,
                'reason' => $reason,
                'actor_id' => (int) $actor->getKey(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingReversal = DB::table('financial_payable_credit_note_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where(function ($query) use ($creditNoteId, $idempotencyKey): void {
                    $query->where('credit_note_id', $creditNoteId)
                        ->orWhere('idempotency_key', $idempotencyKey);
                })
                ->lockForUpdate()
                ->first();

            if ($existingReversal !== null) {
                $originalJournalEntryId = (int) $creditNote->journal_entry_id;
                $reversalJournalEntryId = (int) $existingReversal->reversal_journal_entry_id;
                $reversalJournalIsValid = $originalJournalEntryId > 0
                    && $reversalJournalEntryId > 0
                    && (int) $existingReversal->original_journal_entry_id === $originalJournalEntryId
                    && (int) ($existingReversal->branch_id ?? 0) === (int) ($branchId ?? 0)
                    && (int) $existingReversal->created_by === (int) $actor->getKey()
                    && (string) $existingReversal->reason === $reason
                    && DB::table('ledger_entries')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $lockedWorkspace->getKey())
                        ->where('id', $reversalJournalEntryId)
                        ->where('type', 'reversal')
                        ->where('reversal_of_id', $originalJournalEntryId)
                        ->exists();

                $payloadMatches = hash_equals((string) $existingReversal->payload_hash, $payloadHash)
                    && hash_equals((string) $existingReversal->idempotency_key, $idempotencyKey)
                    && (int) $existingReversal->credit_note_id === $creditNoteId;

                if ($payloadMatches && $reversalJournalIsValid) {
                    return $reversalJournalEntryId;
                }

                if (! $payloadMatches) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این اعتبار تأمین‌کننده قبلاً با درخواست برگشت دیگری ثبت شده است.',
                    ]);
                }

                throw ValidationException::withMessages([
                    'credit_note_id' => 'شواهد برگشت اعتبار تأمین‌کننده با سند اصلی و سند برگشت دفترکل سازگار نیست.',
                ]);
            }

            $originalEntry = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey((int) $creditNote->journal_entry_id)
                ->firstOrFail();

            if ((int) ($originalEntry->branch_id ?? 0) !== (int) ($branchId ?? 0)) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'شعبه سند دفترکل اعتبار با شعبه سفارش یکسان نیست.',
                ]);
            }

            $reversal = $this->financialReversals->execute(
                $lockedWorkspace,
                $originalEntry,
                $actor,
                $reason,
                allowSupplierCreditNoteReversal: true,
            );
            $reversalId = (int) $reversal->getKey();

            $newPayableTotal = Decimal::add((string) $payable->total_amount, (string) $creditNote->amount);
            $newPayableBaseTotal = Decimal::add((string) $payable->base_total, (string) $creditNote->base_amount);
            if (Decimal::compare($newPayableTotal, (string) $payable->paid_amount) < 0
                || Decimal::compare($newPayableBaseTotal, '0') <= 0) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'برگشت اعتبار با مانده پرداختنی فعلی سازگار نیست.',
                ]);
            }

            $newStatus = Decimal::compare($newPayableTotal, (string) $payable->paid_amount) === 0
                ? 'paid'
                : (Decimal::compare((string) $payable->paid_amount, '0') > 0 ? 'partially_paid' : 'open');

            DB::table('financial_payables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $payableId)
                ->update([
                    'total_amount' => $newPayableTotal,
                    'base_total' => $newPayableBaseTotal,
                    'status' => $newStatus,
                    'updated_at' => now(),
                ]);

            $reversalEvidenceId = (int) DB::table('financial_payable_credit_note_reversals')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'credit_note_id' => $creditNoteId,
                'original_journal_entry_id' => $originalEntry->getKey(),
                'reversal_journal_entry_id' => $reversalId,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'reason' => $reason,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $actor->getKey(),
                'financial.payable.credit_note.reversed',
                'financial_payable_credit_note_reversal',
                $reversalEvidenceId,
                [
                    'payable_id' => $payableId,
                    'credit_note_id' => $creditNoteId,
                    'purchase_return_id' => (int) $creditNote->purchase_return_id,
                    'original_journal_entry_id' => (int) $originalEntry->getKey(),
                    'reversal_journal_entry_id' => $reversalId,
                    'payable_total_before_reversal' => (string) $payable->total_amount,
                    'payable_total_after_reversal' => $newPayableTotal,
                ],
            );

            return $reversalId;
        });
    }

    public function createDraftPayableForReceipt(
        int $workspaceId,
        User $actor,
        int $purchaseOrderId,
        int $receiptId,
    ): ?int {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspaceId, $actor, $purchaseOrderId, $receiptId, $tenant): ?int {
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspaceId)
                ->lockForUpdate()
                ->firstOrFail();

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first();

            if (! $membership) {
                abort(403);
            }

            $this->permissions->assert((string) $membership->role, 'operations.manage', (int) $workspace->getKey());
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);

            $order = DB::table('operations_purchase_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $purchaseOrderId)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return null;
            }

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $order->warehouse_id)
                ->first(['branch_id']);

            abort_unless($warehouse, 404);
            $branchScope = $this->financialBranchScope(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $actor,
            );
            $branchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;
            $this->assertFinancialBranchAccess($branchId, $branchScope);

            $receipt = DB::table('operations_purchase_receipts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_order_id', $purchaseOrderId)
                ->where('id', $receiptId)
                ->first();

            if (! $order || ! $receipt || ! $order->party_id) {
                return null;
            }

            $supplier = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $order->party_id)
                ->whereIn('type', ['supplier', 'both'])
                ->first();

            if (! $supplier) {
                return null;
            }

            $existing = DB::table('financial_payables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_receipt_id', $receiptId)
                ->first();

            if ($existing) {
                return (int) $existing->id;
            }

            $receiptItems = DB::table('operations_purchase_receipt_items as receipt_items')
                ->join('operations_purchase_order_items as order_items', function ($join): void {
                    $join->on('order_items.id', '=', 'receipt_items.purchase_order_item_id')
                        ->on('order_items.tenant_id', '=', 'receipt_items.tenant_id')
                        ->on('order_items.workspace_id', '=', 'receipt_items.workspace_id');
                })
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.id', '=', 'order_items.product_id')
                        ->on('products.tenant_id', '=', 'order_items.tenant_id')
                        ->on('products.workspace_id', '=', 'order_items.workspace_id');
                })
                ->where('receipt_items.tenant_id', $tenant->getKey())
                ->where('receipt_items.workspace_id', $workspace->getKey())
                ->where('receipt_items.receipt_id', $receiptId)
                ->orderBy('receipt_items.id')
                ->get([
                    'receipt_items.id as receipt_item_id',
                    'receipt_items.quantity',
                    'receipt_items.unit_cost_snapshot',
                    'receipt_items.currency as currency_snapshot',
                    'order_items.product_id',
                    'products.name as product_name',
                    'products.track_inventory',
                ]);

            if ($receiptItems->isEmpty()) {
                return null;
            }

            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $currency = null;
            $lineTotals = [];
            $total = '0.0000';

            foreach ($receiptItems as $item) {
                if ($item->unit_cost_snapshot === null || $item->currency_snapshot === null) {
                    throw ValidationException::withMessages([
                        'receipt' => 'Snapshot بهای خرید یا ارز این رسید ناقص است؛ ابتدا اطلاعات تاریخی را تطبیق دهید.',
                    ]);
                }

                $itemCurrency = $this->currencyPolicy->assertCurrency((string) $item->currency_snapshot);
                if ($currency !== null && $currency !== $itemCurrency) {
                    throw ValidationException::withMessages([
                        'receipt' => 'ارز اقلام یک رسید با یکدیگر سازگار نیست؛ سند پرداختنی ایجاد نشد.',
                    ]);
                }

                $currency = $itemCurrency;
                $lineTotal = $this->normalizeAmount(
                    Decimal::multiply((string) $item->quantity, (string) $item->unit_cost_snapshot),
                    $currency,
                    $organization,
                    false,
                );
                $lineTotals[(int) $item->receipt_item_id] = $lineTotal;
                $total = Decimal::add($total, $lineTotal);
            }

            if ($currency === null) {
                throw ValidationException::withMessages([
                    'receipt' => 'ارز Snapshot رسید برای ایجاد سند پرداختنی موجود نیست.',
                ]);
            }

            if (Decimal::compare($total, '0') <= 0) {
                return null;
            }

            $issuedAt = CarbonImmutable::parse($receipt->received_at, 'UTC')->setTimezone((string) $organization->timezone);

            $payableId = (int) DB::table('financial_payables')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId,
                'supplier_party_id' => $supplier->id,
                'purchase_order_id' => $purchaseOrderId,
                'purchase_receipt_id' => $receiptId,
                'journal_entry_id' => null,
                'document_number' => 'AP-'.$receiptId,
                'issue_date' => $issuedAt->toDateString(),
                'due_date' => $issuedAt->addDays(30)->toDateString(),
                'currency' => $currency,
                'exchange_rate' => null,
                'total_amount' => $total,
                'base_total' => '0.0000',
                'paid_amount' => '0.0000',
                'status' => 'draft',
                'idempotency_key' => 'purchase-receipt:'.$receiptId,
                'payload_hash' => hash('sha256', json_encode([
                    'receipt_id' => $receiptId,
                    'supplier_id' => (int) $supplier->id,
                    'total' => $total,
                    'items' => $receiptItems->map(fn ($item): array => [
                        'receipt_item_id' => (int) $item->receipt_item_id,
                        'quantity' => (string) $item->quantity,
                        'unit_cost_snapshot' => (string) $item->unit_cost_snapshot,
                    ])->all(),
                ], JSON_THROW_ON_ERROR)),
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($receiptItems as $item) {
                $lineTotal = $lineTotals[(int) $item->receipt_item_id];
                DB::table('financial_payable_items')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'payable_id' => $payableId,
                    'purchase_receipt_item_id' => $item->receipt_item_id,
                    'product_id' => $item->product_id,
                    'description' => (string) $item->product_name,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_cost_snapshot,
                    'total_amount' => $lineTotal,
                    'is_inventory' => (bool) $item->track_inventory,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.payable.draft_created',
                'financial_payable',
                $payableId,
                ['receipt_id' => $receiptId, 'supplier_id' => (int) $supplier->id, 'amount' => $total],
            );

            return $payableId;
        });
    }

    /**
     * Return a bounded, privacy-minimized view of supplier payables or customer
     * receivables. Payroll-linked payables and all payment details are excluded.
     *
     * @param  'payables'|'receivables'  $kind
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function assistantFinancialDocumentsRead(
        int $workspaceId,
        User $actor,
        string $kind,
        array $filters = [],
    ): array {
        if (! in_array($kind, ['payables', 'receivables'], true)) {
            throw ValidationException::withMessages(['kind' => 'نوع سند مالی معتبر نیست.']);
        }

        [$tenant, $workspace] = $this->workspace($workspaceId, $actor);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if (mb_strlen($search) > 64) {
            throw ValidationException::withMessages(['search' => 'عبارت جست‌وجوی شماره سند حداکثر ۶۴ نویسه است.']);
        }

        $status = isset($filters['status']) ? trim((string) $filters['status']) : '';
        if (mb_strlen($status) > 20) {
            throw ValidationException::withMessages(['status' => 'وضعیت سند معتبر نیست.']);
        }

        $limit = isset($filters['limit']) ? max(1, min(30, (int) $filters['limit'])) : 30;
        $table = $kind === 'payables' ? 'financial_payables' : 'financial_receivables';
        $settledColumn = $kind === 'payables' ? 'paid_amount' : 'received_amount';

        $query = DB::table($table.' as documents')
            ->where('documents.tenant_id', $tenant->getKey())
            ->where('documents.workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($builder) => $builder->whereIn('documents.branch_id', $branchScope))
            ->when($kind === 'payables', fn ($builder) => $builder->whereNull('documents.payroll_slip_id'))
            ->when($status !== '', fn ($builder) => $builder->where('documents.status', $status))
            ->when($search !== '', fn ($builder) => $builder->where('documents.document_number', 'like', '%'.$search.'%'));

        $total = (clone $query)->count();
        $documents = $query
            ->orderByRaw("CASE WHEN documents.status IN ('draft', 'open', 'partially_paid') THEN 0 ELSE 1 END")
            ->orderBy('documents.due_date')
            ->orderByDesc('documents.id')
            ->limit($limit)
            ->get(array_merge([
                'documents.document_number',
                'documents.issue_date',
                'documents.due_date',
                'documents.currency',
                'documents.total_amount',
                'documents.'.$settledColumn.' as settled_amount',
                'documents.status',
            ], $kind === 'receivables' ? ['documents.credited_amount'] : []))
            ->map(static function (object $document): array {
                $credited = Decimal::add('0.0000', (string) ($document->credited_amount ?? '0.0000'));

                return [
                    'number' => mb_substr((string) $document->document_number, 0, 64, 'UTF-8'),
                    'issue_date' => (string) $document->issue_date,
                    'due_date' => (string) $document->due_date,
                    'currency' => strtoupper((string) $document->currency),
                    'total_amount' => Decimal::add('0.0000', (string) $document->total_amount),
                    'settled_amount' => Decimal::add('0.0000', (string) $document->settled_amount),
                    'credited_amount' => $credited,
                    'remaining_amount' => Decimal::subtract(
                        Decimal::subtract((string) $document->total_amount, (string) $document->settled_amount),
                        $credited,
                    ),
                    'status' => mb_substr((string) $document->status, 0, 20, 'UTF-8'),
                ];
            })
            ->values()
            ->all();

        return [
            'kind' => $kind,
            'total' => $total,
            'returned' => count($documents),
            'truncated' => $total > count($documents),
            'documents' => $documents,
        ];
    }

    /**
     * Build a full-scope receivable/payable aging summary without loading every
     * document into memory. Outstanding base balances are revalued at each
     * document's immutable original exchange-rate snapshot. Settlement FX
     * differences are not incorrectly treated as reductions of the document's
     * carrying amount.
     *
     * @param  'financial_payables'|'financial_receivables'  $documentTable
     * @param  'paid_amount'|'received_amount'  $settledColumn
     * @return array<string, mixed>
     */
    private function outstandingDocumentAgingSummary(
        int $tenantId,
        int $workspaceId,
        string $documentTable,
        string $settledColumn,
        ?array $branchScope,
        ?array $payrollBranchScope,
        bool $payrollDocuments,
        object $organization,
        string $asOfDate,
    ): array {
        $baseCurrency = strtoupper((string) $organization->currency);
        $cutoff30 = CarbonImmutable::parse($asOfDate)->subDays(30)->toDateString();
        $cutoff60 = CarbonImmutable::parse($asOfDate)->subDays(60)->toDateString();
        $cutoff90 = CarbonImmutable::parse($asOfDate)->subDays(90)->toDateString();
        $bucketKeys = ['notDue', 'days1To30', 'days31To60', 'days61To90', 'over90'];
        $byCurrency = [];
        $missingBaseCount = 0;

        $hasCreditColumn = $documentTable === 'financial_receivables';
        $query = DB::table($documentTable.' as documents')
            ->where('documents.tenant_id', $tenantId)
            ->where('documents.workspace_id', $workspaceId)
            ->whereIn('documents.status', ['open', 'partially_paid'])
            ->whereRaw($hasCreditColumn
                ? '(documents.total_amount - documents.'.$settledColumn.' - COALESCE(documents.credited_amount, 0)) > 0'
                : '(documents.total_amount - documents.'.$settledColumn.') > 0');

        if ($branchScope !== null) {
            $query->whereIn('documents.branch_id', $branchScope);
        }

        if ($payrollDocuments) {
            $query->where(function ($nested) use ($payrollBranchScope): void {
                $nested->whereNull('documents.payroll_slip_id');

                if ($payrollBranchScope === null) {
                    $nested->orWhereNotNull('documents.payroll_slip_id');
                } elseif ($payrollBranchScope !== []) {
                    $nested->orWhere(function ($payroll) use ($payrollBranchScope): void {
                        $payroll->whereNotNull('documents.payroll_slip_id')
                            ->whereIn('documents.branch_id', $payrollBranchScope);
                    });
                }
            });
        }

        $query->select(array_merge([
            'documents.id',
            'documents.currency',
            'documents.exchange_rate',
            'documents.base_total',
            'documents.total_amount',
            'documents.'.$settledColumn,
            'documents.due_date',
        ], $hasCreditColumn ? ['documents.credited_amount'] : []));

        $query->chunkById(500, function ($documents) use (
            &$byCurrency,
            &$missingBaseCount,
            $bucketKeys,
            $baseCurrency,
            $organization,
            $asOfDate,
            $cutoff30,
            $cutoff60,
            $cutoff90,
            $settledColumn,
            $hasCreditColumn,
        ): void {
            foreach ($documents as $document) {
                $currency = strtoupper((string) $document->currency);
                $remaining = Decimal::subtract(
                    Decimal::subtract(
                        (string) $document->total_amount,
                        (string) $document->{$settledColumn},
                    ),
                    $hasCreditColumn ? (string) ($document->credited_amount ?? '0.0000') : '0.0000',
                );

                if (Decimal::compare($remaining, '0') <= 0) {
                    continue;
                }

                if (! isset($byCurrency[$currency])) {
                    $byCurrency[$currency] = [
                        'local' => array_fill_keys($bucketKeys, '0.0000'),
                        'base' => array_fill_keys($bucketKeys, '0.0000'),
                        'missingBaseCount' => 0,
                    ];
                }

                $dueDate = (string) $document->due_date;
                $bucket = match (true) {
                    $dueDate >= $asOfDate => 'notDue',
                    $dueDate >= $cutoff30 => 'days1To30',
                    $dueDate >= $cutoff60 => 'days31To60',
                    $dueDate >= $cutoff90 => 'days61To90',
                    default => 'over90',
                };

                $byCurrency[$currency]['local'][$bucket] = Decimal::add(
                    $byCurrency[$currency]['local'][$bucket],
                    $remaining,
                );

                if ($currency === $baseCurrency) {
                    $baseRemaining = $remaining;
                } elseif (Decimal::compare((string) $document->base_total, '0') > 0
                    && Decimal::compare((string) $document->exchange_rate, '0') > 0) {
                    // Carry the unpaid document amount at the original rate.
                    // Payment base_amount is the cash/bank settlement value and
                    // includes realized FX differences, so it is not the
                    // appropriate amount to subtract from the document balance.
                    $baseRemaining = $this->baseAmount(
                        $remaining,
                        (string) $document->exchange_rate,
                        $organization,
                    );
                } else {
                    $baseRemaining = '0.0000';
                    $byCurrency[$currency]['missingBaseCount']++;
                    $missingBaseCount++;
                }

                $byCurrency[$currency]['base'][$bucket] = Decimal::add(
                    $byCurrency[$currency]['base'][$bucket],
                    $baseRemaining,
                );
            }
        }, 'documents.id', 'id');

        ksort($byCurrency);

        $baseTotals = array_fill_keys($bucketKeys, '0.0000');
        $baseTotals['outstanding'] = '0.0000';
        $rows = [];

        $sumBuckets = static function (array $values) use ($bucketKeys): string {
            $total = '0.0000';

            foreach ($bucketKeys as $key) {
                $total = Decimal::add($total, (string) ($values[$key] ?? '0.0000'));
            }

            return $total;
        };

        foreach ($byCurrency as $currency => $amounts) {
            $local = $amounts['local'];
            $base = $amounts['base'];
            $local['outstanding'] = $sumBuckets($local);
            $base['outstanding'] = $sumBuckets($base);

            foreach ($bucketKeys as $key) {
                $baseTotals[$key] = Decimal::add($baseTotals[$key], $base[$key]);
            }

            $rows[] = [
                'currency' => $currency,
                'local' => $local,
                'base' => $base,
                'missingBaseCount' => $amounts['missingBaseCount'],
            ];
        }

        $baseTotals['outstanding'] = $sumBuckets($baseTotals);

        return [
            'asOf' => $asOfDate,
            'baseCurrency' => $baseCurrency,
            'totalsBase' => $baseTotals,
            'missingBaseCount' => $missingBaseCount,
            'byCurrency' => $rows,
        ];
    }

    public function payablePageData(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $payrollBranchScope = $this->payrollCompensationBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
        $asOfDate = CarbonImmutable::now($organization->timezone)->toDateString();
        $this->chart->ensure($workspace, $actor);

        $payables = DB::table('financial_payables as payables')
            ->leftJoin('operations_parties as suppliers', function ($join): void {
                $join->on('suppliers.id', '=', 'payables.supplier_party_id')
                    ->on('suppliers.tenant_id', '=', 'payables.tenant_id')
                    ->on('suppliers.workspace_id', '=', 'payables.workspace_id');
            })
            ->leftJoin('payroll_slips as payroll_slips', function ($join): void {
                $join->on('payroll_slips.id', '=', 'payables.payroll_slip_id')
                    ->on('payroll_slips.tenant_id', '=', 'payables.tenant_id')
                    ->on('payroll_slips.workspace_id', '=', 'payables.workspace_id');
            })
            ->leftJoin('payroll_employees as payroll_employees', function ($join): void {
                $join->on('payroll_employees.id', '=', 'payroll_slips.employee_id')
                    ->on('payroll_employees.tenant_id', '=', 'payroll_slips.tenant_id')
                    ->on('payroll_employees.workspace_id', '=', 'payroll_slips.workspace_id');
            })
            ->leftJoin('payroll_runs as payroll_runs', function ($join): void {
                $join->on('payroll_runs.id', '=', 'payroll_slips.run_id')
                    ->on('payroll_runs.tenant_id', '=', 'payroll_slips.tenant_id')
                    ->on('payroll_runs.workspace_id', '=', 'payroll_slips.workspace_id');
            })
            ->leftJoin('payroll_periods as payroll_periods', function ($join): void {
                $join->on('payroll_periods.id', '=', 'payroll_runs.period_id')
                    ->on('payroll_periods.tenant_id', '=', 'payroll_runs.tenant_id')
                    ->on('payroll_periods.workspace_id', '=', 'payroll_runs.workspace_id');
            })
            ->where('payables.tenant_id', $tenant->getKey())
            ->where('payables.workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('payables.branch_id', $branchScope))
            ->where(function ($query) use ($payrollBranchScope): void {
                $query->whereNull('payables.payroll_slip_id');

                if ($payrollBranchScope === null) {
                    $query->orWhereNotNull('payables.payroll_slip_id');
                } elseif ($payrollBranchScope !== []) {
                    $query->orWhere(function ($payrollQuery) use ($payrollBranchScope): void {
                        $payrollQuery->whereNotNull('payables.payroll_slip_id')
                            ->whereIn('payables.branch_id', $payrollBranchScope);
                    });
                }
            })
            ->orderByRaw("CASE WHEN payables.status = 'draft' THEN 0 WHEN payables.status IN ('open','partially_paid') THEN 1 ELSE 2 END")
            ->orderBy('payables.due_date')
            ->orderByDesc('payables.id')
            ->limit(300)
            ->get([
                'payables.id',
                'payables.document_number',
                'payables.purchase_order_id',
                'payables.purchase_receipt_id',
                'payables.payroll_slip_id',
                'payroll_employees.employee_code as payroll_employee_code',
                'payroll_periods.period_code as payroll_period_code',
                'payables.issue_date',
                'payables.due_date',
                'payables.currency',
                'payables.exchange_rate',
                'payables.total_amount',
                'payables.base_total',
                'payables.paid_amount',
                'payables.status',
                'payables.journal_entry_id',
                'suppliers.name as supplier_name',
            ]);

        $payments = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('payable_id', $payables->pluck('id'))
            ->orderByDesc('paid_at')
            ->get()
            ->groupBy('payable_id');

        $supplierCreditNotes = DB::table('financial_payable_credit_notes as credit_notes')
            ->leftJoin('financial_payable_credit_note_reversals as reversals', function ($join): void {
                $join->on('reversals.credit_note_id', '=', 'credit_notes.id')
                    ->on('reversals.tenant_id', '=', 'credit_notes.tenant_id')
                    ->on('reversals.workspace_id', '=', 'credit_notes.workspace_id');
            })
            ->where('credit_notes.tenant_id', $tenant->getKey())
            ->where('credit_notes.workspace_id', $workspace->getKey())
            ->whereIn('credit_notes.payable_id', $payables->pluck('id'))
            ->orderByDesc('credit_notes.created_at')
            ->orderByDesc('credit_notes.id')
            ->get([
                'credit_notes.*',
                'reversals.reversal_journal_entry_id',
                'reversals.reason as reversal_reason',
                'reversals.created_at as reversed_at',
            ])
            ->groupBy('payable_id');

        $visiblePayablePaymentIds = $payments->flatten(1)->pluck('id')->map(static fn ($id): int => (int) $id);
        $chequeLinkedPayablePaymentIds = $visiblePayablePaymentIds->isEmpty()
            ? collect()
            : DB::table('financial_cheque_settlement_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('payment_id', $visiblePayablePaymentIds)
                ->pluck('payment_id')
                ->merge(
                    DB::table('financial_cheque_events')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('event_key', 'settled')
                        ->whereIn('note', $visiblePayablePaymentIds->map(
                            static fn (int $id): string => 'payment_id:'.$id,
                        ))
                        ->pluck('note')
                        ->map(static fn (string $note): int => (int) substr($note, strlen('payment_id:'))),
                )
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();

        $agingSummary = $this->outstandingDocumentAgingSummary(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            'financial_payables',
            'paid_amount',
            $branchScope,
            $payrollBranchScope,
            true,
            $organization,
            $asOfDate,
        );

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'canManage' => $this->authorization->canManage($workspace, $tenant, $actor),
            'policy' => [
                'currency' => $organization->currency,
                'timezone' => $organization->timezone,
                'currencyPrecision' => (int) $organization->currency_precision,
                'roundingMode' => $organization->rounding_mode,
            ],
            'agingSummary' => $agingSummary,
            'payables' => $payables->map(fn ($payable): array => [
                'id' => (int) $payable->id,
                'number' => $payable->document_number,
                'sourceType' => $payable->payroll_slip_id === null ? 'supplier' : 'payroll',
                'supplier' => $payable->supplier_name === null ? 'حقوق و دستمزد' : (string) $payable->supplier_name,
                'payrollEmployeeCode' => $payable->payroll_employee_code === null ? null : (string) $payable->payroll_employee_code,
                'payrollPeriodCode' => $payable->payroll_period_code === null ? null : (string) $payable->payroll_period_code,
                'purchaseOrderId' => $payable->purchase_order_id === null ? null : (int) $payable->purchase_order_id,
                'receiptId' => $payable->purchase_receipt_id === null ? null : (int) $payable->purchase_receipt_id,
                'issueDate' => $payable->issue_date,
                'dueDate' => $payable->due_date,
                'currency' => $payable->currency,
                'exchangeRate' => $payable->exchange_rate,
                'total' => (string) $payable->total_amount,
                'baseTotal' => (string) $payable->base_total,
                'paid' => (string) $payable->paid_amount,
                'remaining' => Decimal::subtract((string) $payable->total_amount, (string) $payable->paid_amount),
                'status' => $payable->status,
                'journalEntryId' => $payable->journal_entry_id === null ? null : (int) $payable->journal_entry_id,
                'creditNotes' => $supplierCreditNotes->get($payable->id, collect())->map(fn ($creditNote): array => [
                    'id' => (int) $creditNote->id,
                    'number' => (string) $creditNote->document_number,
                    'purchaseReturnId' => (int) $creditNote->purchase_return_id,
                    'amount' => Decimal::add('0.0000', (string) $creditNote->amount),
                    'baseAmount' => Decimal::add('0.0000', (string) $creditNote->base_amount),
                    'inventoryCost' => Decimal::add('0.0000', (string) $creditNote->inventory_cost),
                    'purchasePriceVariance' => Decimal::add('0.0000', (string) $creditNote->purchase_price_variance),
                    'currency' => strtoupper((string) $creditNote->currency),
                    'exchangeRate' => Decimal::add('0.0000', (string) $creditNote->exchange_rate),
                    'payableBalanceBefore' => Decimal::add('0.0000', (string) $creditNote->payable_balance_before),
                    'payableBalanceAfter' => Decimal::add('0.0000', (string) $creditNote->payable_balance_after),
                    'reason' => (string) $creditNote->reason,
                    'createdAt' => CarbonImmutable::parse($creditNote->created_at, 'UTC')
                        ->setTimezone($organization->timezone)
                        ->format('Y-m-d H:i'),
                    'journalEntryId' => (int) $creditNote->journal_entry_id,
                    'reversalJournalEntryId' => $creditNote->reversal_journal_entry_id === null
                        ? null
                        : (int) $creditNote->reversal_journal_entry_id,
                    'reversalReason' => $creditNote->reversal_reason,
                    'reversedAt' => $creditNote->reversed_at === null
                        ? null
                        : CarbonImmutable::parse($creditNote->reversed_at, 'UTC')
                            ->setTimezone($organization->timezone)
                            ->format('Y-m-d H:i'),
                ])->values(),
                'payments' => $payments->get($payable->id, collect())->map(fn ($payment): array => [
                    'id' => (int) $payment->id,
                    'chequeLinked' => $chequeLinkedPayablePaymentIds->contains((int) $payment->id),
                    'amount' => (string) $payment->amount,
                    'currency' => $payment->currency,
                    'paidAt' => CarbonImmutable::parse($payment->paid_at, 'UTC')->setTimezone($organization->timezone)->format('Y-m-d H:i'),
                    'note' => $payment->note,
                    'journalEntryId' => (int) $payment->journal_entry_id,
                    'reversedAt' => $payment->reversed_at === null
                        ? null
                        : CarbonImmutable::parse($payment->reversed_at, 'UTC')
                            ->setTimezone($organization->timezone)
                            ->format('Y-m-d H:i'),
                    'reversalJournalEntryId' => $payment->reversal_journal_entry_id === null
                        ? null
                        : (int) $payment->reversal_journal_entry_id,
                    'reversedBy' => $payment->reversed_by === null ? null : (int) $payment->reversed_by,
                    'reversalReason' => $payment->reversal_reason,
                    'accountAmount' => $payment->account_amount === null ? null : (string) $payment->account_amount,
                    'accountExchangeRate' => $payment->account_exchange_rate === null ? null : (string) $payment->account_exchange_rate,
                ])->values(),
            ])->values(),
            'accounts' => DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name', 'currency', 'branch_id']),
        ];
    }

    public function postPayable(int $workspaceId, int $payableId, User $actor, array $data): int
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $payrollBranchScope = $this->payrollCompensationBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        $purchaseOrderId = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $payableId)
            ->value('purchase_order_id');

        return DB::transaction(function () use ($tenant, $workspace, $payableId, $purchaseOrderId, $actor, $data, $branchScope, $payrollBranchScope): int {
            // Receipt creation locks Workspace before the purchase order via
            // SharedOperationsService::context(). Match that order here to avoid
            // lock inversion when a receipt and its payable are processed at once.
            Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($purchaseOrderId !== null) {
                $purchaseOrder = DB::table('operations_purchase_orders')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', (int) $purchaseOrderId)
                    ->lockForUpdate()
                    ->first(['id']);

                abort_unless($purchaseOrder, 404);
            }

            if ($purchaseOrderId !== null) {
                $purchasePayables = DB::table('financial_payables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('purchase_order_id', (int) $purchaseOrderId)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $payable = $purchasePayables->firstWhere('id', (int) $payableId);
            } else {
                $payable = DB::table('financial_payables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $payableId)
                    ->lockForUpdate()
                    ->first();
            }

            abort_unless($payable, 404);
            $this->assertFinancialBranchAccess(
                $payable->branch_id === null ? null : (int) $payable->branch_id,
                $branchScope,
            );

            if ($payable->payroll_slip_id !== null) {
                $this->assertPayrollPayableAccess($payable, $payrollBranchScope);
            }

            if ($payable->journal_entry_id !== null) {
                if ($payable->purchase_order_id !== null) {
                    $this->budgetCommitmentReconciliation->execute(
                        $workspace,
                        $actor,
                        (int) $payable->purchase_order_id,
                    );
                }

                return (int) $payable->journal_entry_id;
            }
            if ($payable->status !== 'draft') {
                throw ValidationException::withMessages(['payable' => 'این سند خرید قابل ثبت نیست.']);
            }

            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $currency = $this->currencyPolicy->assertCurrency((string) $payable->currency);
            $rate = $this->fxRate($organization, $currency, $data['exchange_rate'] ?? null, (string) $payable->issue_date);
            $baseTotal = $this->baseAmount((string) $payable->total_amount, $rate, $organization);

            $items = DB::table('financial_payable_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('payable_id', $payableId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $inventoryTotal = '0.0000';
            foreach ($items as $item) {
                if ($item->is_inventory) {
                    $inventoryTotal = Decimal::add($inventoryTotal, (string) $item->total_amount);
                }
            }

            $inventoryBase = $this->baseAmount($inventoryTotal, $rate, $organization);
            $expenseBase = Decimal::subtract($baseTotal, $inventoryBase);
            if (Decimal::compare($expenseBase, '0') < 0) {
                throw ValidationException::withMessages(['exchange_rate' => 'گردکردن ارز باعث عدم توازن سند شد؛ نرخ دقیق‌تری وارد کنید.']);
            }

            $this->chart->ensure($workspace, $actor);
            $lines = [];
            if (Decimal::compare($inventoryBase, '0') > 0) {
                $lines[] = ['chart_account_id' => $this->inventoryChartAccountId((int) $tenant->getKey(), (int) $workspace->getKey()), 'side' => 'debit', 'amount' => $inventoryBase];
            }
            if (Decimal::compare($expenseBase, '0') > 0) {
                $lines[] = ['chart_account_id' => $this->accountId((int) $tenant->getKey(), (int) $workspace->getKey(), '6000'), 'side' => 'debit', 'amount' => $expenseBase];
            }
            $lines[] = ['chart_account_id' => $this->accountId((int) $tenant->getKey(), (int) $workspace->getKey(), '2000'), 'side' => 'credit', 'amount' => $baseTotal];

            $entryId = $this->journals->execute($workspace, $actor, [
                'currency' => $organization->currency,
                'occurred_at' => CarbonImmutable::parse($payable->issue_date, $organization->timezone)->toDateTimeString(),
                'description' => 'ثبت سند خرید '.$payable->document_number,
                'source_type' => 'supplier_payable',
                'source_id' => $payableId,
                'idempotency_key' => 'financial.payable.post:'.$payableId,
                'branch_id' => $payable->branch_id,
                'lines' => $lines,
            ]);

            DB::table('financial_payables')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())->where('id', $payableId)
                ->update([
                    'journal_entry_id' => $entryId,
                    'exchange_rate' => $rate,
                    'base_total' => $baseTotal,
                    'status' => 'open',
                    'updated_at' => now(),
                ]);

            $this->audit((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), 'financial.payable.posted', 'financial_payable', $payableId, [
                'journal_entry_id' => $entryId,
                'exchange_rate' => $rate,
                'base_total' => $baseTotal,
            ]);

            if ($payable->purchase_order_id !== null) {
                $this->budgetCommitmentReconciliation->execute(
                    $workspace,
                    $actor,
                    (int) $payable->purchase_order_id,
                );
            }

            return $entryId;
        });
    }

    public function payPayable(
        int $workspaceId,
        int $payableId,
        User $actor,
        array $data,
        ?string $trustedFxEffectiveOn = null,
    ): int {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $payrollBranchScope = $this->payrollCompensationBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use ($tenant, $workspace, $payableId, $actor, $data, $branchScope, $payrollBranchScope, $trustedFxEffectiveOn): int {
            // Keep the global lock order consistent with period close, cash-shift
            // close and journal posting: Workspace before payable/account rows.
            Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $payable = DB::table('financial_payables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $payableId)
                ->lockForUpdate()
                ->first();

            abort_unless($payable, 404);
            $this->assertFinancialBranchAccess(
                $payable->branch_id === null ? null : (int) $payable->branch_id,
                $branchScope,
            );

            if ($payable->payroll_slip_id !== null) {
                $this->assertPayrollPayableAccess($payable, $payrollBranchScope);
            }

            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $currency = (string) $payable->currency;
            $amount = $this->normalizeAmount((string) $data['amount'], $currency, $organization);
            $accountId = (int) $data['financial_account_id'];
            $paymentOccurredAt = $this->normalizePaymentEffectiveAt(
                $data['paid_at'] ?? null,
                (string) $organization->timezone,
                'paid_at',
            );
            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای پرداخت معتبر نیست.']);
            }
            $existingPayment = DB::table('financial_payable_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            // Resolve exact retries from persisted evidence before consulting
            // mutable account state. A later account deactivation must not turn
            // a previously committed payment into a failed retry.
            $exchangeRateOverride = $data['exchange_rate'] ?? null;
            $rate = $existingPayment !== null && $exchangeRateOverride === null
                ? $this->currencyPolicy->normalize((string) $existingPayment->exchange_rate, 4)
                : $this->fxRate(
                    $organization,
                    $currency,
                    $exchangeRateOverride,
                    $trustedFxEffectiveOn ?? substr($paymentOccurredAt['local'], 0, 10),
                );

            $legacyPayloadHash = $existingPayment === null
                ? null
                : hash('sha256', json_encode([
                    'payable_id' => $payableId,
                    'amount' => $amount,
                    'financial_account_id' => $accountId,
                    'rate' => $rate,
                    'note' => (string) ($data['note'] ?? ''),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $payloadHash = hash('sha256', json_encode([
                'payable_id' => $payableId,
                'amount' => $amount,
                'financial_account_id' => $accountId,
                'rate' => $rate,
                'paid_at_utc' => $paymentOccurredAt['provided'] ? $paymentOccurredAt['utc'] : null,
                'note' => (string) ($data['note'] ?? ''),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            if ($existingPayment) {
                $legacyReplay = ! $paymentOccurredAt['provided']
                    && hash_equals((string) $existingPayment->payload_hash, $legacyPayloadHash);
                if ((int) $existingPayment->payable_id !== $payableId
                    || (int) $existingPayment->financial_account_id !== $accountId
                    || (! hash_equals((string) $existingPayment->payload_hash, $payloadHash) && ! $legacyReplay)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای پرداخت متفاوتی استفاده شده است.']);
                }

                return (int) $existingPayment->id;
            }

            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $accountId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب بانکی یا نقدی معتبر نیست.']);
            }

            $this->assertFinancialBranchAccess(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );

            if ($account->branch_id !== null && (int) $account->branch_id !== (int) ($payable->branch_id ?? 0)) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب انتخاب‌شده به شعبه دیگری تعلق دارد.']);
            }

            $accountAmounts = $this->resolvePaymentAccountAmounts(
                $account,
                $organization,
                $currency,
                $amount,
                $rate,
                $data,
                $trustedFxEffectiveOn ?? substr($paymentOccurredAt['local'], 0, 10),
            );

            if (! in_array($payable->status, ['open', 'partially_paid'], true)) {
                throw ValidationException::withMessages(['payable' => 'این سند پرداخت‌پذیر نیست.']);
            }
            $remaining = Decimal::subtract((string) $payable->total_amount, (string) $payable->paid_amount);
            if (Decimal::compare($amount, '0') <= 0 || Decimal::compare($amount, $remaining) > 0) {
                throw ValidationException::withMessages(['amount' => 'مبلغ پرداخت باید مثبت و حداکثر برابر مانده بدهی باشد.']);
            }

            $documentBaseAmount = $this->baseAmount($amount, (string) $payable->exchange_rate, $organization);
            $cashBaseAmount = $accountAmounts['base_amount'];
            $difference = Decimal::compare($cashBaseAmount, $documentBaseAmount);
            $this->chart->ensure($workspace, $actor);
            $cashChartId = $this->chart->idForFinancialAccount((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $account->id);
            if ($cashChartId < 1) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب انتخاب‌شده در کدینگ مالی آماده نشده است.']);
            }

            $lines = [
                ['chart_account_id' => $this->accountId((int) $tenant->getKey(), (int) $workspace->getKey(), '2000'), 'side' => 'debit', 'amount' => $documentBaseAmount],
            ];

            if ($difference > 0) {
                $lines[] = ['chart_account_id' => $this->accountId((int) $tenant->getKey(), (int) $workspace->getKey(), '7100'), 'side' => 'debit', 'amount' => Decimal::subtract($cashBaseAmount, $documentBaseAmount)];
            } elseif ($difference < 0) {
                $lines[] = ['chart_account_id' => $this->accountId((int) $tenant->getKey(), (int) $workspace->getKey(), '7000'), 'side' => 'credit', 'amount' => Decimal::subtract($documentBaseAmount, $cashBaseAmount)];
            }

            $lines[] = ['chart_account_id' => $cashChartId, 'side' => 'credit', 'amount' => $cashBaseAmount];

            $entryId = $this->journals->execute($workspace, $actor, [
                'currency' => $organization->currency,
                'occurred_at' => $paymentOccurredAt['local'],
                'description' => $payable->payroll_slip_id !== null
                    ? 'پرداخت حقوق پرسنل '.$payable->document_number
                    : 'پرداخت بدهی تأمین‌کننده '.$payable->document_number,
                'source_type' => 'payable_payment',
                'source_id' => $payableId,
                'idempotency_key' => 'financial.payable.payment:'.hash('sha256', $idempotencyKey),
                'branch_id' => $payable->branch_id,
                'lines' => $lines,
            ]);

            $paymentId = (int) DB::table('financial_payable_payments')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'payable_id' => $payableId,
                'financial_account_id' => $account->id,
                'journal_entry_id' => $entryId,
                'amount' => $amount,
                'base_amount' => $cashBaseAmount,
                'currency' => $currency,
                'exchange_rate' => $rate,
                'account_currency' => $account->currency,
                'account_amount' => $accountAmounts['amount'],
                'account_exchange_rate' => $accountAmounts['exchange_rate'],
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'created_by' => $actor->getKey(),
                'paid_at' => $paymentOccurredAt['utc'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $paidAmount = Decimal::add((string) $payable->paid_amount, $amount);
            $status = Decimal::compare($paidAmount, (string) $payable->total_amount) === 0
                ? 'paid'
                : 'partially_paid';

            DB::table('financial_payables')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())->where('id', $payableId)
                ->update(['paid_amount' => $paidAmount, 'status' => $status, 'updated_at' => now()]);

            $this->audit((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), 'financial.payable.payment_recorded', 'financial_payable', $payableId, [
                'payment_id' => $paymentId,
                'journal_entry_id' => $entryId,
                'amount' => $amount,
                'currency' => $currency,
                'account_currency' => $accountAmounts['currency'],
                'account_amount' => $accountAmounts['amount'],
            ]);

            if ($payable->supplier_party_id !== null) {
                $variables = [
                    'document_number' => (string) $payable->document_number,
                    'payment_id' => $paymentId,
                    'amount' => $amount,
                    'paid_amount' => $paidAmount,
                    'remaining_amount' => Decimal::subtract((string) $payable->total_amount, $paidAmount),
                    'currency' => $currency,
                    'due_date' => (string) $payable->due_date,
                    'status' => $status,
                ];

                app(SmsService::class)->queueEvent(
                    (int) $workspace->getKey(),
                    (int) $payable->supplier_party_id,
                    $actor,
                    'financial.payable.payment_recorded',
                    $paymentId,
                    $variables,
                    true,
                );
            }

            // Payroll payables have no supplier party. Never publish salary amounts
            // to generic supplier-facing workspace webhook subscriptions.
            if ($payable->supplier_party_id !== null) {
                app(WebhookService::class)->queueEvent(
                    (int) $workspace->getKey(),
                    $actor,
                    'financial.payable.payment_recorded',
                    $paymentId,
                    [
                        'payable_id' => $payableId,
                        'payment_id' => $paymentId,
                        'supplier_id' => (int) $payable->supplier_party_id,
                        'amount' => $amount,
                        'paid_amount' => $paidAmount,
                        'remaining_amount' => Decimal::subtract((string) $payable->total_amount, $paidAmount),
                        'currency' => $currency,
                        'status' => $status,
                    ],
                    true,
                );
            }

            return $paymentId;
        });
    }

    /**
     * Called while posting a sale. The revenue and the paid/unpaid split are
     * journaled once, while the legacy ledger continues to track cash receipts.
     */
    public function recordSale(
        int $workspaceId,
        int $saleOrderId,
        User $actor,
        ?string $cashAmount,
        ?int $cashAccountId,
        ?string $exchangeRate,
    ): int {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use ($tenant, $workspace, $saleOrderId, $actor, $cashAmount, $cashAccountId, $exchangeRate, $branchScope): int {
            $order = DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleOrderId)
                ->lockForUpdate()
                ->first();

            abort_unless($order, 404);

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $order->warehouse_id)
                ->first();

            abort_unless($warehouse, 404);
            $branchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;
            $this->assertFinancialBranchAccess($branchId, $branchScope);

            $existing = DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->first();

            if ($existing) {
                return (int) $existing->id;
            }

            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $currency = $this->currencyPolicy->assertCurrency((string) $order->currency);
            $saleOccurredAt = now((string) $organization->timezone)->toDateTimeString();
            $rate = $this->fxRate($organization, $currency, $exchangeRate, substr($saleOccurredAt, 0, 10));
            $total = $this->normalizeAmount((string) $order->total_amount, $currency, $organization);
            $paid = $cashAmount === null ? '0.0000' : $this->normalizeAmount($cashAmount, $currency, $organization);

            if (Decimal::compare($paid, $total) > 0) {
                throw ValidationException::withMessages(['payment_amount' => 'مبلغ دریافتی نمی‌تواند از مبلغ فروش بیشتر باشد.']);
            }

            $baseTotal = $this->baseAmount($total, $rate, $organization);
            $cashBase = $this->baseAmount($paid, $rate, $organization);
            $receivableBase = Decimal::subtract($baseTotal, $cashBase);

            $this->chart->ensure($workspace, $actor);
            $inventoryCostSnapshot = $this->saleInventoryCostSnapshot(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $saleOrderId,
                $organization,
            );
            $inventoryChartAccountId = $inventoryCostSnapshot !== null
                ? $this->inventoryChartAccountId((int) $tenant->getKey(), (int) $workspace->getKey())
                : null;
            $costOfGoodsSoldChartAccountId = $inventoryCostSnapshot !== null
                ? $this->costOfGoodsSoldChartAccountId((int) $tenant->getKey(), (int) $workspace->getKey())
                : null;

            $lines = [];
            if (Decimal::compare($cashBase, '0') > 0) {
                if (! $cashAccountId) {
                    throw ValidationException::withMessages(['financial_account_id' => 'برای ثبت مبلغ نقدی، حساب دریافت وجه لازم است.']);
                }
                $cashAccount = DB::table('financial_accounts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $cashAccountId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                $baseCurrency = strtoupper((string) $organization->currency);
                if (! $cashAccount
                    || ! in_array(strtoupper((string) $cashAccount->currency), [$currency, $baseCurrency], true)) {
                    throw ValidationException::withMessages(['financial_account_id' => 'حساب دریافت وجه باید فعال و به ارز سفارش یا ارز مبنای سازمان باشد.']);
                }

                $this->assertFinancialBranchAccess(
                    $cashAccount->branch_id === null ? null : (int) $cashAccount->branch_id,
                    $branchScope,
                );

                if ($cashAccount->branch_id !== null
                    && (int) $cashAccount->branch_id !== (int) ($branchId ?? 0)) {
                    throw ValidationException::withMessages(['financial_account_id' => 'حساب دریافت وجه به شعبه دیگری تعلق دارد.']);
                }

                $cashChartId = $this->chart->idForFinancialAccount((int) $tenant->getKey(), (int) $workspace->getKey(), $cashAccountId);
                $lines[] = ['chart_account_id' => $cashChartId, 'side' => 'debit', 'amount' => $cashBase];
            }

            if (Decimal::compare($receivableBase, '0') > 0) {
                $lines[] = ['chart_account_id' => $this->accountId((int) $tenant->getKey(), (int) $workspace->getKey(), '1100'), 'side' => 'debit', 'amount' => $receivableBase];
            }

            $lines[] = ['chart_account_id' => $this->accountId((int) $tenant->getKey(), (int) $workspace->getKey(), '4000'), 'side' => 'credit', 'amount' => $baseTotal];

            $entryId = $this->journals->execute($workspace, $actor, [
                'currency' => $organization->currency,
                'occurred_at' => $saleOccurredAt,
                'description' => 'ثبت فروش '.$order->number,
                'source_type' => 'sales_order',
                'source_id' => $saleOrderId,
                'idempotency_key' => 'financial.sale.post:'.$saleOrderId,
                'branch_id' => $branchId,
                'lines' => $lines,
            ]);

            if ($inventoryCostSnapshot !== null) {
                $inventoryCost = $inventoryCostSnapshot['amount'];
                $costJournalEntryId = $this->journals->execute($workspace, $actor, [
                    'currency' => $organization->currency,
                    'occurred_at' => $saleOccurredAt,
                    'description' => 'ثبت بهای تمام‌شده اقلام انباری فروش '.$order->number,
                    'source_type' => 'sale_inventory_cost',
                    'source_id' => $saleOrderId,
                    'idempotency_key' => 'financial.sale.inventory-cost:'.$saleOrderId,
                    'branch_id' => $branchId,
                    'lines' => [
                        [
                            'chart_account_id' => $costOfGoodsSoldChartAccountId,
                            'side' => 'debit',
                            'amount' => $inventoryCost,
                        ],
                        [
                            'chart_account_id' => $inventoryChartAccountId,
                            'side' => 'credit',
                            'amount' => $inventoryCost,
                        ],
                    ],
                ]);

                DB::table('operations_inventory_cost_journal_links')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'source_type' => 'sale_cogs',
                    'source_id' => $saleOrderId,
                    'sale_order_id' => $saleOrderId,
                    'sale_return_id' => null,
                    'ledger_entry_id' => $costJournalEntryId,
                    'inventory_chart_account_id' => $inventoryChartAccountId,
                    'cost_chart_account_id' => $costOfGoodsSoldChartAccountId,
                    'amount' => $inventoryCost,
                    'currency' => $inventoryCostSnapshot['currency'],
                    'idempotency_key' => 'sale-cogs:'.$saleOrderId,
                    'payload_hash' => hash('sha256', implode('|', [
                        $saleOrderId,
                        $inventoryCost,
                        $inventoryCostSnapshot['currency'],
                        $inventoryChartAccountId,
                        $costOfGoodsSoldChartAccountId,
                    ])),
                    'created_by' => $actor->getKey(),
                    'occurred_at' => $saleOccurredAt,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $issuedAt = CarbonImmutable::now((string) $organization->timezone);
            $dueDate = $issuedAt->addDays(30);
            $status = Decimal::compare($paid, $total) === 0
                ? 'paid'
                : (Decimal::compare($paid, '0') > 0 ? 'partially_paid' : 'open');

            $receivableId = (int) DB::table('financial_receivables')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId,
                'customer_party_id' => $order->party_id,
                'sale_order_id' => $saleOrderId,
                'journal_entry_id' => $entryId,
                'document_number' => 'AR-'.$saleOrderId,
                'issue_date' => $issuedAt->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'currency' => $currency,
                'exchange_rate' => $rate,
                'total_amount' => $total,
                'base_total' => $baseTotal,
                'received_amount' => $paid,
                'credited_amount' => '0.0000',
                'status' => $status,
                'idempotency_key' => 'sale-order:'.$saleOrderId,
                'payload_hash' => hash('sha256', $saleOrderId.'|'.$total.'|'.$paid.'|'.$rate),
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (Decimal::compare($paid, '0') > 0 && $cashAccountId) {
                DB::table('financial_receivable_payments')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'receivable_id' => $receivableId,
                    'financial_account_id' => $cashAccountId,
                    'journal_entry_id' => $entryId,
                    'amount' => $paid,
                    'base_amount' => $cashBase,
                    'currency' => $currency,
                    'exchange_rate' => $rate,
                    'account_currency' => strtoupper((string) $cashAccount->currency),
                    'idempotency_key' => 'sale-initial-payment:'.$saleOrderId,
                    'payload_hash' => hash('sha256', $saleOrderId.'|'.$paid.'|'.$cashAccountId),
                    'note' => 'دریافت اولیه هنگام ثبت فروش',
                    'created_by' => $actor->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->audit((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), 'financial.receivable.created', 'financial_receivable', $receivableId, [
                'sale_order_id' => $saleOrderId,
                'journal_entry_id' => $entryId,
                'total_amount' => $total,
                'received_amount' => $paid,
                'currency' => $currency,
            ]);

            return $receivableId;
        });
    }

    /**
     * Post a revenue credit note for a sales return and settle it against the
     * outstanding receivable first. Any excess remains a customer credit
     * liability unless explicitly refunded to a cash/bank account.
     *
     * @return int|null The credit-note journal entry, or null for a legacy sale
     *                  that predates receivable-ledger integration.
     */
    public function recordSaleReturnCreditNote(
        int $workspaceId,
        int $saleOrderId,
        int $saleReturnId,
        User $actor,
        string $returnAmount,
        ?string $refundAmount,
        ?int $cashAccountId,
        string $reason,
    ): ?int {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $saleOrderId,
            $saleReturnId,
            $actor,
            $returnAmount,
            $refundAmount,
            $cashAccountId,
            $reason,
            $branchScope,
        ): ?int {
            Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $order = DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleOrderId)
                ->lockForUpdate()
                ->first();

            abort_unless($order && $order->status === 'posted', 404);

            $saleReturn = DB::table('operations_sales_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->where('id', $saleReturnId)
                ->lockForUpdate()
                ->first();

            abort_unless($saleReturn, 404);

            $invoice = DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->lockForUpdate()
                ->first();

            if (! $invoice) {
                if ($refundAmount !== null && Decimal::compare($refundAmount, '0') > 0) {
                    throw ValidationException::withMessages([
                        'receivable' => 'برای فروش قدیمی بدون سند دریافتنی، بازپرداخت خودکار ممکن نیست؛ ابتدا سابقه مالی را تطبیق دهید.',
                    ]);
                }

                return null;
            }

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $order->warehouse_id)
                ->first();

            abort_unless($warehouse, 404);
            $branchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;
            $this->assertFinancialBranchAccess($branchId, $branchScope);

            if ((int) $invoice->branch_id !== (int) ($branchId ?? 0)
                || strtoupper((string) $invoice->currency) !== strtoupper((string) $order->currency)) {
                throw ValidationException::withMessages([
                    'receivable' => 'شعبه یا ارز سند دریافتنی با سفارش فروش یکسان نیست.',
                ]);
            }

            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $currency = $this->currencyPolicy->assertCurrency((string) $invoice->currency);
            $amount = $this->normalizeAmount($returnAmount, $currency, $organization);
            $refund = $refundAmount === null || $refundAmount === ''
                ? '0.0000'
                : $this->normalizeAmount($refundAmount, $currency, $organization);

            if (Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'ارزش خالص اقلام مرجوعی باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            if (Decimal::compare($refund, '0') < 0 || Decimal::compare($refund, $amount) > 0) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'مبلغ بازپرداخت باید بین صفر و ارزش مرجوعی باشد.',
                ]);
            }

            $documentRate = (string) $invoice->exchange_rate;
            if (Decimal::compare($documentRate, '0') <= 0) {
                throw ValidationException::withMessages([
                    'exchange_rate' => 'Snapshot نرخ ارز سند فروش معتبر نیست؛ پیش از مرجوعی باید مغایرت مالی بررسی شود.',
                ]);
            }

            $alreadyCreditedTotal = '0.0000';
            $priorCreditAmounts = DB::table('financial_receivable_credit_notes as credit_notes')
                ->where('credit_notes.tenant_id', $tenant->getKey())
                ->where('credit_notes.workspace_id', $workspace->getKey())
                ->where('credit_notes.receivable_id', $invoice->id)
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('financial_receivable_credit_note_reversals as reversals')
                        ->whereColumn('reversals.tenant_id', 'credit_notes.tenant_id')
                        ->whereColumn('reversals.workspace_id', 'credit_notes.workspace_id')
                        ->whereColumn('reversals.credit_note_id', 'credit_notes.id');
                })
                ->orderBy('credit_notes.id')
                ->get(['credit_notes.amount as amount']);

            foreach ($priorCreditAmounts as $priorCreditAmount) {
                $alreadyCreditedTotal = Decimal::add(
                    $alreadyCreditedTotal,
                    (string) $priorCreditAmount->amount,
                );
            }
            $uncreditedDocumentTotal = Decimal::subtract(
                (string) $invoice->total_amount,
                $alreadyCreditedTotal,
            );

            if (Decimal::compare($amount, $uncreditedDocumentTotal) > 0) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'ارزش مرجوعی از مانده قابل بستانکاری فاکتور بیشتر است.',
                ]);
            }

            $receivableBalanceBefore = Decimal::subtract(
                Decimal::subtract((string) $invoice->total_amount, (string) $invoice->received_amount),
                (string) ($invoice->credited_amount ?? '0.0000'),
            );
            if (Decimal::compare($receivableBalanceBefore, '0') < 0) {
                throw ValidationException::withMessages([
                    'receivable' => 'مانده سند دریافتنی منفی است؛ ابتدا مغایرت تاریخی را رفع کنید.',
                ]);
            }

            $appliedAmount = Decimal::compare($amount, $receivableBalanceBefore) >= 0
                ? $receivableBalanceBefore
                : $amount;
            $excessCreditAmount = Decimal::subtract($amount, $appliedAmount);

            if (Decimal::compare($refund, $excessCreditAmount) > 0) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'بازپرداخت نقدی فقط از بخش مازاد بر مانده دریافتنی قابل پرداخت است.',
                ]);
            }

            if (Decimal::compare($refund, '0') === 0 && $cashAccountId !== null) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'برای انتخاب حساب پرداخت، مبلغ بازپرداخت را نیز وارد کنید.',
                ]);
            }

            $refundRate = Decimal::compare($refund, '0') > 0
                ? $this->fxRate($organization, $currency, null)
                : $documentRate;
            $baseAmount = $this->baseAmount($amount, $documentRate, $organization);
            $appliedBaseAmount = $this->baseAmount($appliedAmount, $documentRate, $organization);
            $excessCreditBaseAmount = Decimal::subtract($baseAmount, $appliedBaseAmount);
            $refundBookBaseAmount = $this->baseAmount($refund, $documentRate, $organization);
            $customerCreditAmount = Decimal::subtract($excessCreditAmount, $refund);
            $customerCreditBaseAmount = Decimal::subtract(
                $excessCreditBaseAmount,
                $refundBookBaseAmount,
            );

            if (Decimal::compare($customerCreditAmount, '0') > 0
                && $invoice->customer_party_id === null) {
                throw ValidationException::withMessages([
                    'customer_id' => 'اعتبار مازاد مرجوعی باید به حساب یک مشتری مشخص متصل باشد.',
                ]);
            }

            if (Decimal::compare($customerCreditBaseAmount, '0') < 0) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'مبلغ بازپرداخت پس از تبدیل ارز از ارزش دفتری اعتبار مشتری بیشتر است.',
                ]);
            }

            $refundBaseAmount = Decimal::compare($refund, '0') > 0
                ? $this->baseAmount($refund, $refundRate, $organization)
                : '0.0000';

            if ((Decimal::compare($appliedAmount, '0') > 0 && Decimal::compare($appliedBaseAmount, '0') <= 0)
                || (Decimal::compare($refund, '0') > 0 && Decimal::compare($refundBaseAmount, '0') <= 0)
                || (Decimal::compare($customerCreditAmount, '0') > 0 && Decimal::compare($customerCreditBaseAmount, '0') <= 0)) {
                throw ValidationException::withMessages([
                    'amount' => 'ارزش دفتری یکی از اجزای مرجوعی پس از گرد کردن صفر شده است؛ مبلغ یا نرخ ارز را اصلاح کنید.',
                ]);
            }

            $this->chart->ensure($workspace, $actor);

            $cashAccount = null;
            $cashChartId = null;
            if (Decimal::compare($refund, '0') > 0) {
                if (! $cashAccountId) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'برای بازپرداخت نقدی، حساب پرداخت لازم است.',
                    ]);
                }

                $cashAccount = DB::table('financial_accounts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $cashAccountId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                $baseCurrency = strtoupper((string) $organization->currency);
                if (! $cashAccount
                    || ! in_array((string) $cashAccount->type, ['cash', 'bank'], true)
                    || ! in_array(strtoupper((string) $cashAccount->currency), [$currency, $baseCurrency], true)) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'حساب پرداخت باید فعال، از نوع صندوق یا بانک و به ارز فاکتور یا ارز مبنای سازمان باشد.',
                    ]);
                }

                $this->assertFinancialBranchAccess(
                    $cashAccount->branch_id === null ? null : (int) $cashAccount->branch_id,
                    $branchScope,
                );

                if ($cashAccount->branch_id !== null
                    && (int) $cashAccount->branch_id !== (int) ($branchId ?? 0)) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'حساب پرداخت به شعبه دیگری تعلق دارد.',
                    ]);
                }

                $cashChartId = $this->chart->idForFinancialAccount(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $cashAccount->id,
                );

                if ($cashChartId < 1) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'حساب پرداخت در کدینگ مالی آماده نشده است.',
                    ]);
                }
            }

            $revenueAccountId = $this->accountId(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                '4000',
            );
            $receivableAccountId = $this->accountId(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                '1100',
            );
            $customerCreditAccountId = $this->accountId(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                '2200',
            );

            $lines = [[
                'chart_account_id' => $revenueAccountId,
                'side' => 'debit',
                'amount' => $baseAmount,
            ]];

            if (Decimal::compare($appliedBaseAmount, '0') > 0) {
                $lines[] = [
                    'chart_account_id' => $receivableAccountId,
                    'side' => 'credit',
                    'amount' => $appliedBaseAmount,
                ];
            }

            if (Decimal::compare($customerCreditBaseAmount, '0') > 0) {
                $lines[] = [
                    'chart_account_id' => $customerCreditAccountId,
                    'side' => 'credit',
                    'amount' => $customerCreditBaseAmount,
                ];
            }

            if (Decimal::compare($refundBaseAmount, '0') > 0 && $cashChartId !== null) {
                $lines[] = [
                    'chart_account_id' => $cashChartId,
                    'side' => 'credit',
                    'amount' => $refundBaseAmount,
                ];
            }

            $fxDifference = Decimal::subtract($refundBaseAmount, $refundBookBaseAmount);
            if (Decimal::compare($fxDifference, '0') > 0) {
                $lines[] = [
                    'chart_account_id' => $this->accountId(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        '7100',
                    ),
                    'side' => 'debit',
                    'amount' => $fxDifference,
                ];
            } elseif (Decimal::compare($fxDifference, '0') < 0) {
                $lines[] = [
                    'chart_account_id' => $this->accountId(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        '7000',
                    ),
                    'side' => 'credit',
                    'amount' => Decimal::subtract('0.0000', $fxDifference),
                ];
            }

            $occurredAt = now((string) $organization->timezone)->toDateTimeString();
            $idempotencyKey = 'financial.sale.return.credit-note:'.$saleReturnId;
            $payloadHash = hash('sha256', json_encode([
                'sale_order_id' => $saleOrderId,
                'sale_return_id' => $saleReturnId,
                'receivable_id' => (int) $invoice->id,
                'amount' => $amount,
                'refund_amount' => $refund,
                'cash_account_id' => $cashAccountId,
                'reason' => trim($reason),
                'document_exchange_rate' => $documentRate,
                'refund_exchange_rate' => $refundRate,
                'applied_amount' => $appliedAmount,
                'customer_credit_amount' => $customerCreditAmount,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingCreditNote = DB::table('financial_receivable_credit_notes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_return_id', $saleReturnId)
                ->lockForUpdate()
                ->first();

            if ($existingCreditNote) {
                if (! hash_equals((string) $existingCreditNote->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'برای این مرجوعی سند بستانکاری متفاوتی ثبت شده است.',
                    ]);
                }

                return (int) $existingCreditNote->journal_entry_id;
            }

            $entryId = $this->journals->execute($workspace, $actor, [
                'currency' => $organization->currency,
                'occurred_at' => $occurredAt,
                'description' => 'سند بستانکاری مرجوعی فروش '.$order->number,
                'source_type' => 'sale_return_credit_note',
                'source_id' => $saleReturnId,
                'idempotency_key' => $idempotencyKey,
                'branch_id' => $branchId,
                'lines' => $lines,
            ]);

            $receivableBalanceAfter = Decimal::subtract(
                $receivableBalanceBefore,
                $appliedAmount,
            );
            $newCreditedAmount = Decimal::add(
                (string) ($invoice->credited_amount ?? '0.0000'),
                $appliedAmount,
            );
            $settledAfterCredit = Decimal::add(
                (string) $invoice->received_amount,
                $newCreditedAmount,
            );
            $newStatus = Decimal::compare($settledAfterCredit, (string) $invoice->total_amount) >= 0
                ? 'paid'
                : (Decimal::compare($settledAfterCredit, '0') > 0 ? 'partially_paid' : 'open');

            DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $invoice->id)
                ->update([
                    'credited_amount' => $newCreditedAmount,
                    'status' => $newStatus,
                    'updated_at' => now(),
                ]);

            DB::table('financial_receivable_credit_notes')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId,
                'receivable_id' => $invoice->id,
                'sale_return_id' => $saleReturnId,
                'journal_entry_id' => $entryId,
                'financial_account_id' => $cashAccountId,
                'refund_account_currency' => $cashAccount === null
                    ? null
                    : strtoupper((string) $cashAccount->currency),
                'document_number' => 'CR-AR-'.$saleReturnId,
                'currency' => $currency,
                'amount' => $amount,
                'base_amount' => $baseAmount,
                'applied_amount' => $appliedAmount,
                'applied_base_amount' => $appliedBaseAmount,
                'refund_amount' => $refund,
                'refund_base_amount' => $refundBaseAmount,
                'customer_credit_amount' => $customerCreditAmount,
                'customer_credit_base_amount' => $customerCreditBaseAmount,
                'exchange_rate' => $documentRate,
                'refund_exchange_rate' => Decimal::compare($refund, '0') > 0 ? $refundRate : null,
                'receivable_balance_before' => $receivableBalanceBefore,
                'receivable_balance_after' => $receivableBalanceAfter,
                'reason' => mb_substr(trim($reason), 0, 500, 'UTF-8'),
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.receivable.credit_note.issued',
                'financial_receivable_credit_note',
                $saleReturnId,
                [
                    'sale_order_id' => $saleOrderId,
                    'receivable_id' => (int) $invoice->id,
                    'journal_entry_id' => $entryId,
                    'amount' => $amount,
                    'applied_amount' => $appliedAmount,
                    'refund_amount' => $refund,
                    'customer_credit_amount' => $customerCreditAmount,
                    'currency' => $currency,
                ],
            );

            return $entryId;
        });
    }

    /**
     * Reverse the inventory/COGS portion of a partial sale return. The
     * historical sale journal link is the authority for account IDs: a later
     * mapping revision must never redirect an old return.
     */
    public function recordSaleReturnInventoryCost(
        int $workspaceId,
        int $saleOrderId,
        int $saleReturnId,
        User $actor,
    ): ?int {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $saleOrderId,
            $saleReturnId,
            $actor,
        ): ?int {
            Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $return = DB::table('operations_sales_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->where('id', $saleReturnId)
                ->lockForUpdate()
                ->first();

            abort_unless($return, 404);

            $originalCostLink = DB::table('operations_inventory_cost_journal_links')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('source_type', 'sale_cogs')
                ->where('source_id', $saleOrderId)
                ->where('sale_order_id', $saleOrderId)
                ->lockForUpdate()
                ->first();

            // Legacy sales predating the COGS integration must not get a
            // fabricated cost reversal.
            if ($originalCostLink === null) {
                return null;
            }

            $existingReturnLink = DB::table('operations_inventory_cost_journal_links')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('source_type', 'sale_return_cogs')
                ->where('source_id', $saleReturnId)
                ->lockForUpdate()
                ->first(['ledger_entry_id', 'amount']);

            if ($existingReturnLink !== null) {
                return (int) $existingReturnLink->ledger_entry_id;
            }

            $trackedReturnLineCount = DB::table('operations_sales_return_items as return_items')
                ->join('operations_sales_order_items as sale_items', function ($join): void {
                    $join->on('sale_items.id', '=', 'return_items.sale_order_item_id')
                        ->on('sale_items.tenant_id', '=', 'return_items.tenant_id')
                        ->on('sale_items.workspace_id', '=', 'return_items.workspace_id');
                })
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.id', '=', 'sale_items.product_id')
                        ->on('products.tenant_id', '=', 'sale_items.tenant_id')
                        ->on('products.workspace_id', '=', 'sale_items.workspace_id');
                })
                ->where('return_items.tenant_id', $tenant->getKey())
                ->where('return_items.workspace_id', $workspace->getKey())
                ->where('return_items.sale_return_id', $saleReturnId)
                ->where('products.track_inventory', true)
                ->count();

            if ($trackedReturnLineCount === 0) {
                return null;
            }

            $movements = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('type', 'sale_return')
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $saleReturnId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'total_cost', 'valuation_currency']);

            if ($movements->count() !== $trackedReturnLineCount) {
                throw ValidationException::withMessages([
                    'inventory_cost' => 'Snapshot بهای برگشت انبار برای تمام اقلام انباری برگشتی موجود نیست.',
                ]);
            }

            $currency = strtoupper((string) $originalCostLink->currency);
            $organization = $this->organization(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
            );
            $baseCurrency = strtoupper((string) $organization->currency);

            if ($currency !== $baseCurrency) {
                throw ValidationException::withMessages([
                    'inventory_cost' => 'ارز سند بهای فروش با ارز مبنای جاری سازمان سازگار نیست؛ برگشت خودکار متوقف شد.',
                ]);
            }

            $returnCost = '0.0000';
            foreach ($movements as $movement) {
                if ($movement->total_cost === null
                    || strtoupper((string) ($movement->valuation_currency ?? '')) !== $currency
                    || Decimal::compare((string) $movement->total_cost, '0') <= 0) {
                    throw ValidationException::withMessages([
                        'inventory_cost' => 'بهای برگشت باید از Snapshot مثبت و هم‌ارز با فروش اصلی دریافت شود.',
                    ]);
                }

                $returnCost = Decimal::add($returnCost, (string) $movement->total_cost);
            }

            $normalizedCost = $this->currencyPolicy->normalize(
                $returnCost,
                (int) $organization->currency_precision,
                (string) $organization->rounding_mode,
            );

            if (Decimal::compare($normalizedCost, $returnCost) !== 0) {
                throw ValidationException::withMessages([
                    'inventory_cost' => 'بهای برگشتی با دقت ارز مبنای دفترکل قابل ثبت دقیق نیست؛ گردکردن خودکار مجاز نیست.',
                ]);
            }

            $priorReturnedCost = '0.0000';
            $priorReturnedCostRows = DB::table('operations_inventory_cost_journal_links')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->where('source_type', 'sale_return_cogs')
                ->orderBy('id')
                ->pluck('amount');

            foreach ($priorReturnedCostRows as $priorReturnedCostRow) {
                $priorReturnedCost = Decimal::add($priorReturnedCost, (string) $priorReturnedCostRow);
            }

            $remainingOriginalCost = Decimal::subtract(
                (string) $originalCostLink->amount,
                $priorReturnedCost,
            );

            if (Decimal::compare($returnCost, $remainingOriginalCost) > 0) {
                throw ValidationException::withMessages([
                    'inventory_cost' => 'مجموع بهای برگشت از بهای ثبت‌شده فروش اصلی بیشتر می‌شود.',
                ]);
            }

            $saleOrder = DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleOrderId)
                ->first();

            abort_unless($saleOrder, 404);

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleOrder->warehouse_id)
                ->first();

            abort_unless($warehouse, 404);

            $branchId = $warehouse->branch_id === null
                ? null
                : (int) $warehouse->branch_id;
            $branchScope = $this->financialBranchScope(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $actor,
            );
            $this->assertFinancialBranchAccess($branchId, $branchScope);

            $journalEntryId = $this->journals->execute($workspace, $actor, [
                'currency' => $baseCurrency,
                'occurred_at' => now($organization->timezone)->toDateTimeString(),
                'description' => 'برگشت بهای تمام‌شده اقلام انباری فروش '.$saleOrder->number,
                'source_type' => 'sale_return_inventory_cost',
                'source_id' => $saleReturnId,
                'idempotency_key' => 'financial.sale.return.inventory-cost:'.$saleReturnId,
                'branch_id' => $branchId,
                'lines' => [
                    [
                        'chart_account_id' => (int) $originalCostLink->inventory_chart_account_id,
                        'side' => 'debit',
                        'amount' => $returnCost,
                    ],
                    [
                        'chart_account_id' => (int) $originalCostLink->cost_chart_account_id,
                        'side' => 'credit',
                        'amount' => $returnCost,
                    ],
                ],
            ]);

            DB::table('operations_inventory_cost_journal_links')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'source_type' => 'sale_return_cogs',
                'source_id' => $saleReturnId,
                'sale_order_id' => $saleOrderId,
                'sale_return_id' => $saleReturnId,
                'ledger_entry_id' => $journalEntryId,
                'inventory_chart_account_id' => (int) $originalCostLink->inventory_chart_account_id,
                'cost_chart_account_id' => (int) $originalCostLink->cost_chart_account_id,
                'amount' => $returnCost,
                'currency' => $currency,
                'idempotency_key' => 'sale-return-cogs:'.$saleReturnId,
                'payload_hash' => hash('sha256', implode('|', [
                    $saleOrderId,
                    $saleReturnId,
                    $returnCost,
                    $currency,
                    $originalCostLink->inventory_chart_account_id,
                    $originalCostLink->cost_chart_account_id,
                ])),
                'created_by' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $journalEntryId;
        });
    }

    public function receivablePageData(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $payrollBranchScope = $this->payrollCompensationBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
        $asOfDate = CarbonImmutable::now($organization->timezone)->toDateString();
        $this->chart->ensure($workspace, $actor);

        $receivables = DB::table('financial_receivables as receivables')
            ->leftJoin('operations_parties as customers', function ($join): void {
                $join->on('customers.id', '=', 'receivables.customer_party_id')
                    ->on('customers.tenant_id', '=', 'receivables.tenant_id')
                    ->on('customers.workspace_id', '=', 'receivables.workspace_id');
            })
            ->where('receivables.tenant_id', $tenant->getKey())
            ->where('receivables.workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('receivables.branch_id', $branchScope))
            ->orderByRaw("CASE WHEN receivables.status IN ('open','partially_paid') THEN 0 ELSE 1 END")
            ->orderBy('receivables.due_date')
            ->orderByDesc('receivables.id')
            ->limit(300)
            ->get([
                'receivables.id',
                'receivables.document_number',
                'receivables.sale_order_id',
                'receivables.customer_party_id',
                'receivables.issue_date',
                'receivables.due_date',
                'receivables.currency',
                'receivables.exchange_rate',
                'receivables.total_amount',
                'receivables.base_total',
                'receivables.received_amount',
                'receivables.credited_amount',
                'receivables.status',
                'receivables.journal_entry_id',
                'customers.name as customer_name',
            ]);

        $payments = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('receivable_id', $receivables->pluck('id'))
            ->orderByDesc('received_at')
            ->get()
            ->groupBy('receivable_id');

        $visibleReceivablePaymentIds = $payments->flatten(1)->pluck('id')->map(static fn ($id): int => (int) $id);
        $chequeLinkedReceivablePaymentIds = $visibleReceivablePaymentIds->isEmpty()
            ? collect()
            : DB::table('financial_cheque_settlement_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('payment_id', $visibleReceivablePaymentIds)
                ->pluck('payment_id')
                ->merge(
                    DB::table('financial_cheque_events')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('event_key', 'settled')
                        ->whereIn('note', $visibleReceivablePaymentIds->map(
                            static fn (int $id): string => 'payment_id:'.$id,
                        ))
                        ->pluck('note')
                        ->map(static fn (string $note): int => (int) substr($note, strlen('payment_id:'))),
                )
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();

        $creditNotes = DB::table('financial_receivable_credit_notes as notes')
            ->leftJoin('financial_receivable_credit_note_reversals as reversals', function ($join): void {
                $join->on('reversals.credit_note_id', '=', 'notes.id')
                    ->on('reversals.tenant_id', '=', 'notes.tenant_id')
                    ->on('reversals.workspace_id', '=', 'notes.workspace_id');
            })
            ->where('notes.tenant_id', $tenant->getKey())
            ->where('notes.workspace_id', $workspace->getKey())
            ->whereIn('notes.receivable_id', $receivables->pluck('id'))
            ->orderByDesc('notes.created_at')
            ->get([
                'notes.*',
                'reversals.reversal_journal_entry_id',
                'reversals.reason as reversal_reason',
                'reversals.created_at as reversed_at',
            ])
            ->groupBy('receivable_id');

        $visibleCreditNoteIds = $creditNotes->flatten(1)->pluck('id');
        $creditNoteApplicationsForHistory = $visibleCreditNoteIds->isEmpty()
            ? collect()
            : DB::table('financial_receivable_credit_note_applications as applications')
                ->join('financial_receivables as applied_to', function ($join): void {
                    $join->on('applied_to.id', '=', 'applications.receivable_id')
                        ->on('applied_to.tenant_id', '=', 'applications.tenant_id')
                        ->on('applied_to.workspace_id', '=', 'applications.workspace_id');
                })
                ->where('applications.tenant_id', $tenant->getKey())
                ->where('applications.workspace_id', $workspace->getKey())
                ->whereIn('applications.credit_note_id', $visibleCreditNoteIds)
                ->orderBy('applications.id')
                ->limit(1500)
                ->get([
                    'applications.id',
                    'applications.credit_note_id',
                    'applications.receivable_id',
                    'applications.amount',
                    'applications.source_base_amount',
                    'applications.receivable_base_amount',
                    'applications.fx_difference',
                    'applications.currency',
                    'applications.reason',
                    'applications.journal_entry_id',
                    'applications.created_at',
                    'applied_to.document_number as target_receivable_number',
                ])
                ->groupBy('credit_note_id');

        $creditNoteRefundsForHistory = $visibleCreditNoteIds->isEmpty()
            ? collect()
            : DB::table('financial_receivable_credit_note_refunds as refunds')
                ->join('financial_accounts as accounts', function ($join): void {
                    $join->on('accounts.id', '=', 'refunds.financial_account_id')
                        ->on('accounts.tenant_id', '=', 'refunds.tenant_id')
                        ->on('accounts.workspace_id', '=', 'refunds.workspace_id');
                })
                ->leftJoin('financial_receivable_credit_note_refund_reversals as reversals', function ($join): void {
                    $join->on('reversals.refund_id', '=', 'refunds.id')
                        ->on('reversals.tenant_id', '=', 'refunds.tenant_id')
                        ->on('reversals.workspace_id', '=', 'refunds.workspace_id');
                })
                ->where('refunds.tenant_id', $tenant->getKey())
                ->where('refunds.workspace_id', $workspace->getKey())
                ->whereIn('refunds.credit_note_id', $visibleCreditNoteIds)
                ->orderBy('refunds.id')
                ->limit(1500)
                ->get([
                    'refunds.id',
                    'refunds.credit_note_id',
                    'refunds.amount',
                    'refunds.source_base_amount',
                    'refunds.refund_base_amount',
                    'refunds.fx_difference',
                    'refunds.refund_exchange_rate',
                    'refunds.currency',
                    'refunds.reason',
                    'refunds.journal_entry_id',
                    'refunds.created_at',
                    'accounts.name as financial_account_name',
                    'reversals.reversal_journal_entry_id',
                    'reversals.reason as reversal_reason',
                    'reversals.created_at as reversed_at',
                ])
                ->groupBy('credit_note_id');

        $sourceCreditNotes = DB::table('financial_receivable_credit_notes as notes')
            ->join('financial_receivables as source_receivables', function ($join): void {
                $join->on('source_receivables.id', '=', 'notes.receivable_id')
                    ->on('source_receivables.tenant_id', '=', 'notes.tenant_id')
                    ->on('source_receivables.workspace_id', '=', 'notes.workspace_id');
            })
            ->where('notes.tenant_id', $tenant->getKey())
            ->where('notes.workspace_id', $workspace->getKey())
            ->whereNotNull('source_receivables.customer_party_id')
            ->where('notes.customer_credit_amount', '>', '0')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('financial_receivable_credit_note_reversals as reversals')
                    ->whereColumn('reversals.tenant_id', 'notes.tenant_id')
                    ->whereColumn('reversals.workspace_id', 'notes.workspace_id')
                    ->whereColumn('reversals.credit_note_id', 'notes.id');
            })
            ->when($branchScope !== null, fn ($query) => $query->whereIn('notes.branch_id', $branchScope))
            ->orderByDesc('notes.id')
            ->limit(500)
            ->get([
                'notes.id',
                'notes.receivable_id',
                'notes.document_number',
                'notes.currency',
                'notes.customer_credit_amount',
                'notes.customer_credit_base_amount',
                'notes.reason',
                'notes.created_at',
                'notes.branch_id',
                'source_receivables.customer_party_id',
                'source_receivables.document_number as source_receivable_number',
            ]);

        $creditNoteApplications = $sourceCreditNotes->isEmpty()
            ? collect()
            : DB::table('financial_receivable_credit_note_applications')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('credit_note_id', $sourceCreditNotes->pluck('id'))
                ->orderBy('id')
                ->get(['credit_note_id', 'amount', 'source_base_amount'])
                ->groupBy('credit_note_id');

        $creditNoteRefunds = $sourceCreditNotes->isEmpty()
            ? collect()
            : DB::table('financial_receivable_credit_note_refunds as refunds')
                ->leftJoin('financial_receivable_credit_note_refund_reversals as reversals', function ($join): void {
                    $join->on('reversals.refund_id', '=', 'refunds.id')
                        ->on('reversals.tenant_id', '=', 'refunds.tenant_id')
                        ->on('reversals.workspace_id', '=', 'refunds.workspace_id');
                })
                ->where('refunds.tenant_id', $tenant->getKey())
                ->where('refunds.workspace_id', $workspace->getKey())
                ->whereIn('refunds.credit_note_id', $sourceCreditNotes->pluck('id'))
                ->whereNull('reversals.id')
                ->orderBy('refunds.id')
                ->get(['refunds.credit_note_id', 'refunds.amount', 'refunds.source_base_amount'])
                ->groupBy('credit_note_id');

        $availableCredits = $sourceCreditNotes->map(function ($note) use ($creditNoteApplications, $creditNoteRefunds, $organization): array {
            $appliedAmount = '0.0000';
            $appliedBaseAmount = '0.0000';
            $refundedAmount = '0.0000';
            $refundedBaseAmount = '0.0000';

            foreach ($creditNoteApplications->get($note->id, collect()) as $application) {
                $appliedAmount = Decimal::add($appliedAmount, (string) $application->amount);
                $appliedBaseAmount = Decimal::add($appliedBaseAmount, (string) $application->source_base_amount);
            }

            foreach ($creditNoteRefunds->get($note->id, collect()) as $refund) {
                $refundedAmount = Decimal::add($refundedAmount, (string) $refund->amount);
                $refundedBaseAmount = Decimal::add($refundedBaseAmount, (string) $refund->source_base_amount);
            }

            return [
                'id' => (int) $note->id,
                'sourceReceivableId' => (int) $note->receivable_id,
                'sourceReceivableNumber' => (string) $note->source_receivable_number,
                'number' => (string) $note->document_number,
                'customerPartyId' => (int) $note->customer_party_id,
                'currency' => strtoupper((string) $note->currency),
                'availableAmount' => Decimal::subtract(
                    Decimal::subtract((string) $note->customer_credit_amount, $appliedAmount),
                    $refundedAmount,
                ),
                'availableBaseAmount' => Decimal::subtract(
                    Decimal::subtract((string) $note->customer_credit_base_amount, $appliedBaseAmount),
                    $refundedBaseAmount,
                ),
                'reason' => (string) $note->reason,
                'createdAt' => CarbonImmutable::parse($note->created_at, 'UTC')
                    ->setTimezone($organization->timezone)
                    ->format('Y-m-d H:i'),
                'branchId' => $note->branch_id === null ? null : (int) $note->branch_id,
            ];
        })->filter(fn (array $credit): bool => Decimal::compare($credit['availableAmount'], '0') > 0
            && Decimal::compare($credit['availableBaseAmount'], '0') > 0)
            ->values();

        $agingSummary = $this->outstandingDocumentAgingSummary(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            'financial_receivables',
            'received_amount',
            $branchScope,
            null,
            false,
            $organization,
            $asOfDate,
        );

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'canManage' => $this->authorization->canManage($workspace, $tenant, $actor),
            'policy' => [
                'currency' => $organization->currency,
                'timezone' => $organization->timezone,
                'currencyPrecision' => (int) $organization->currency_precision,
                'roundingMode' => $organization->rounding_mode,
            ],
            'agingSummary' => $agingSummary,
            'receivables' => $receivables->map(fn ($invoice): array => [
                'id' => (int) $invoice->id,
                'number' => $invoice->document_number,
                'customer' => $invoice->customer_name ?? 'مشتری نقدی',
                'saleOrderId' => (int) $invoice->sale_order_id,
                'issueDate' => $invoice->issue_date,
                'dueDate' => $invoice->due_date,
                'currency' => $invoice->currency,
                'exchangeRate' => $invoice->exchange_rate,
                'total' => (string) $invoice->total_amount,
                'baseTotal' => (string) $invoice->base_total,
                'received' => (string) $invoice->received_amount,
                'credited' => (string) $invoice->credited_amount,
                'remaining' => Decimal::subtract(
                    Decimal::subtract((string) $invoice->total_amount, (string) $invoice->received_amount),
                    (string) $invoice->credited_amount,
                ),
                'status' => $invoice->status,
                'journalEntryId' => $invoice->journal_entry_id === null ? null : (int) $invoice->journal_entry_id,
                'availableCredits' => in_array((string) $invoice->status, ['open', 'partially_paid'], true)
                    && $invoice->journal_entry_id !== null
                    && $invoice->customer_party_id !== null
                    ? $availableCredits
                        ->filter(fn (array $credit): bool => $credit['customerPartyId'] === (int) $invoice->customer_party_id
                            && $credit['sourceReceivableId'] !== (int) $invoice->id
                            && $credit['currency'] === strtoupper((string) $invoice->currency))
                        ->map(function (array $credit) use ($invoice): array {
                            $remaining = Decimal::subtract(
                                Decimal::subtract((string) $invoice->total_amount, (string) $invoice->received_amount),
                                (string) $invoice->credited_amount,
                            );
                            $credit['maxApplyAmount'] = Decimal::compare($credit['availableAmount'], $remaining) <= 0
                                ? $credit['availableAmount']
                                : $remaining;

                            return $credit;
                        })
                        ->filter(fn (array $credit): bool => Decimal::compare($credit['maxApplyAmount'], '0') > 0)
                        ->values()
                    : collect(),
                'payments' => $payments->get($invoice->id, collect())->map(fn ($payment): array => [
                    'id' => (int) $payment->id,
                    'chequeLinked' => $chequeLinkedReceivablePaymentIds->contains((int) $payment->id),
                    'amount' => (string) $payment->amount,
                    'currency' => $payment->currency,
                    'receivedAt' => CarbonImmutable::parse($payment->received_at, 'UTC')->setTimezone($organization->timezone)->format('Y-m-d H:i'),
                    'note' => $payment->note,
                    'journalEntryId' => (int) $payment->journal_entry_id,
                    'reversedAt' => $payment->reversed_at === null
                        ? null
                        : CarbonImmutable::parse($payment->reversed_at, 'UTC')
                            ->setTimezone($organization->timezone)
                            ->format('Y-m-d H:i'),
                    'reversalJournalEntryId' => $payment->reversal_journal_entry_id === null
                        ? null
                        : (int) $payment->reversal_journal_entry_id,
                    'reversedBy' => $payment->reversed_by === null ? null : (int) $payment->reversed_by,
                    'reversalReason' => $payment->reversal_reason,
                    'accountAmount' => $payment->account_amount === null ? null : (string) $payment->account_amount,
                    'accountExchangeRate' => $payment->account_exchange_rate === null ? null : (string) $payment->account_exchange_rate,
                ])->values(),
                'creditNotes' => $creditNotes->get($invoice->id, collect())->map(function ($creditNote) use ($creditNoteApplicationsForHistory, $creditNoteRefundsForHistory, $organization): array {
                    $applications = $creditNoteApplicationsForHistory->get($creditNote->id, collect());
                    $refunds = $creditNoteRefundsForHistory->get($creditNote->id, collect());
                    $appliedToFutureInvoices = '0.0000';
                    $paidOutToCustomer = '0.0000';

                    foreach ($applications as $application) {
                        $appliedToFutureInvoices = Decimal::add(
                            $appliedToFutureInvoices,
                            (string) $application->amount,
                        );
                    }

                    foreach ($refunds as $refund) {
                        if ($refund->reversed_at === null) {
                            $paidOutToCustomer = Decimal::add($paidOutToCustomer, (string) $refund->amount);
                        }
                    }

                    return [
                        'id' => (int) $creditNote->id,
                        'number' => (string) $creditNote->document_number,
                        'amount' => (string) $creditNote->amount,
                        'appliedAmount' => (string) $creditNote->applied_amount,
                        'refundAmount' => (string) $creditNote->refund_amount,
                        'refundAccountCurrency' => $creditNote->refund_account_currency === null
                            ? null
                            : strtoupper((string) $creditNote->refund_account_currency),
                        'refundAccountAmount' => $creditNote->refund_account_currency === null
                            ? null
                            : Decimal::add(
                                '0.0000',
                                strtoupper((string) $creditNote->currency) === strtoupper((string) $creditNote->refund_account_currency)
                                    ? (string) $creditNote->refund_amount
                                    : (string) $creditNote->refund_base_amount,
                            ),
                        'customerCreditAmount' => (string) $creditNote->customer_credit_amount,
                        'availableCustomerCreditAmount' => $creditNote->reversed_at !== null
                            ? '0.0000'
                            : Decimal::subtract(
                                Decimal::subtract((string) $creditNote->customer_credit_amount, $appliedToFutureInvoices),
                                $paidOutToCustomer,
                            ),
                        'reversalJournalEntryId' => $creditNote->reversal_journal_entry_id === null
                            ? null
                            : (int) $creditNote->reversal_journal_entry_id,
                        'reversalReason' => $creditNote->reversal_reason,
                        'reversedAt' => $creditNote->reversed_at === null
                            ? null
                            : CarbonImmutable::parse($creditNote->reversed_at, 'UTC')
                                ->setTimezone($organization->timezone)
                                ->format('Y-m-d H:i'),
                        'currency' => (string) $creditNote->currency,
                        'reason' => (string) $creditNote->reason,
                        'createdAt' => CarbonImmutable::parse($creditNote->created_at, 'UTC')
                            ->setTimezone($organization->timezone)
                            ->format('Y-m-d H:i'),
                        'journalEntryId' => (int) $creditNote->journal_entry_id,
                        'applications' => $applications->map(fn ($application): array => [
                            'id' => (int) $application->id,
                            'targetReceivableNumber' => (string) $application->target_receivable_number,
                            'amount' => (string) $application->amount,
                            'sourceBaseAmount' => (string) $application->source_base_amount,
                            'receivableBaseAmount' => (string) $application->receivable_base_amount,
                            'fxDifference' => (string) $application->fx_difference,
                            'currency' => (string) $application->currency,
                            'reason' => (string) $application->reason,
                            'journalEntryId' => (int) $application->journal_entry_id,
                            'createdAt' => CarbonImmutable::parse($application->created_at, 'UTC')
                                ->setTimezone($organization->timezone)
                                ->format('Y-m-d H:i'),
                        ])->values(),
                        'refundedAmount' => $paidOutToCustomer,
                        'refunds' => $refunds->map(fn ($refund): array => [
                            'id' => (int) $refund->id,
                            'amount' => (string) $refund->amount,
                            'sourceBaseAmount' => (string) $refund->source_base_amount,
                            'refundBaseAmount' => (string) $refund->refund_base_amount,
                            'fxDifference' => (string) $refund->fx_difference,
                            'exchangeRate' => (string) $refund->refund_exchange_rate,
                            'currency' => (string) $refund->currency,
                            'reason' => (string) $refund->reason,
                            'financialAccountName' => (string) $refund->financial_account_name,
                            'journalEntryId' => (int) $refund->journal_entry_id,
                            'reversalJournalEntryId' => $refund->reversal_journal_entry_id === null
                                ? null
                                : (int) $refund->reversal_journal_entry_id,
                            'reversalReason' => $refund->reversal_reason,
                            'reversedAt' => $refund->reversed_at === null
                                ? null
                                : CarbonImmutable::parse($refund->reversed_at, 'UTC')
                                    ->setTimezone($organization->timezone)
                                    ->format('Y-m-d H:i'),
                            'createdAt' => CarbonImmutable::parse($refund->created_at, 'UTC')
                                ->setTimezone($organization->timezone)
                                ->format('Y-m-d H:i'),
                        ])->values(),
                    ];
                })->values(),
            ])->values(),
            'accounts' => DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name', 'currency', 'branch_id']),
        ];
    }

    /**
     * Apply unused customer credit from a sales-return credit note to another
     * posted receivable for the same customer and currency.
     *
     * @return int The immutable credit-application evidence ID.
     */
    public function applyCustomerCreditNote(
        int $workspaceId,
        int $creditNoteId,
        int $receivableId,
        User $actor,
        array $data,
    ): int {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $creditNoteId,
            $receivableId,
            $actor,
            $data,
            $branchScope,
        ): int {
            Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $creditNote = DB::table('financial_receivable_credit_notes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $creditNoteId)
                ->lockForUpdate()
                ->first();

            abort_unless($creditNote, 404);

            if ((int) $creditNote->receivable_id === $receivableId) {
                throw ValidationException::withMessages([
                    'receivable_id' => 'اعتبار مازاد باید برای فاکتور دیگری از همان مشتری استفاده شود.',
                ]);
            }

            // Lock both receivable documents in a stable ID order to keep
            // concurrent applications from reserving the same credit twice.
            $receivables = DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', [(int) $creditNote->receivable_id, $receivableId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $sourceReceivable = $receivables->get((int) $creditNote->receivable_id);
            $targetReceivable = $receivables->get($receivableId);

            abort_unless($sourceReceivable && $targetReceivable, 404);

            $creditNoteBranchId = $creditNote->branch_id === null ? null : (int) $creditNote->branch_id;
            $sourceReceivableBranchId = $sourceReceivable->branch_id === null ? null : (int) $sourceReceivable->branch_id;
            if ($creditNoteBranchId !== $sourceReceivableBranchId || $sourceReceivable->journal_entry_id === null) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'سند اعتبار با شعبه یا دفترکل فاکتور مبدأ سازگار نیست.',
                ]);
            }

            $this->assertFinancialBranchAccess(
                $sourceReceivable->branch_id === null ? null : (int) $sourceReceivable->branch_id,
                $branchScope,
            );
            $this->assertFinancialBranchAccess(
                $targetReceivable->branch_id === null ? null : (int) $targetReceivable->branch_id,
                $branchScope,
            );

            if ($sourceReceivable->customer_party_id === null
                || (int) $sourceReceivable->customer_party_id !== (int) $targetReceivable->customer_party_id) {
                throw ValidationException::withMessages([
                    'receivable_id' => 'فاکتور مقصد باید متعلق به همان مشتریِ صاحب اعتبار باشد.',
                ]);
            }

            $currency = strtoupper((string) $creditNote->currency);
            if ($currency !== strtoupper((string) $sourceReceivable->currency)
                || $currency !== strtoupper((string) $targetReceivable->currency)) {
                throw ValidationException::withMessages([
                    'receivable_id' => 'برای تهاتر اعتبار مشتری، ارز فاکتور مقصد باید با ارز سند اعتبار یکسان باشد.',
                ]);
            }

            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $currency = $this->currencyPolicy->assertCurrency($currency);
            $amount = $this->normalizeAmount((string) ($data['amount'] ?? ''), $currency, $organization);
            if (Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ استفاده از اعتبار باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای استفاده از اعتبار معتبر نیست.',
                ]);
            }

            $sourceRate = Decimal::add('0.0000', (string) $creditNote->exchange_rate);
            $targetRate = Decimal::add('0.0000', (string) $targetReceivable->exchange_rate);
            if (Decimal::compare($sourceRate, '0') <= 0 || Decimal::compare($targetRate, '0') <= 0) {
                throw ValidationException::withMessages([
                    'exchange_rate' => 'Snapshot نرخ ارز سند اعتبار یا فاکتور مقصد معتبر نیست.',
                ]);
            }

            $reasonInput = trim((string) ($data['reason'] ?? ''));
            $reason = mb_substr(
                $reasonInput !== '' ? $reasonInput : 'تهاتر اعتبار مشتری با فاکتور',
                0,
                500,
                'UTF-8',
            );
            $payloadHash = hash('sha256', json_encode([
                'credit_note_id' => $creditNoteId,
                'receivable_id' => $receivableId,
                'amount' => $amount,
                'source_exchange_rate' => $sourceRate,
                'receivable_exchange_rate' => $targetRate,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingApplication = DB::table('financial_receivable_credit_note_applications')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingApplication) {
                if (! hash_equals((string) $existingApplication->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه برای استفاده از اعتبار متفاوتی ثبت شده است.',
                    ]);
                }

                return (int) $existingApplication->id;
            }

            if (DB::table('financial_receivable_credit_note_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('credit_note_id', $creditNoteId)
                ->exists()) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'این سند اعتبار برگشت داده شده و دیگر قابل استفاده نیست.',
                ]);
            }

            if (! in_array((string) $targetReceivable->status, ['open', 'partially_paid'], true)
                || $targetReceivable->journal_entry_id === null) {
                throw ValidationException::withMessages([
                    'receivable_id' => 'فاکتور مقصد مانده قابل تسویه ندارد یا هنوز در دفترکل ثبت نشده است.',
                ]);
            }

            $availableAmount = Decimal::add('0.0000', (string) $creditNote->customer_credit_amount);
            $availableBaseAmount = Decimal::add('0.0000', (string) $creditNote->customer_credit_base_amount);
            $priorApplications = DB::table('financial_receivable_credit_note_applications')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('credit_note_id', $creditNoteId)
                ->orderBy('id')
                ->get(['amount', 'source_base_amount']);

            foreach ($priorApplications as $priorApplication) {
                $availableAmount = Decimal::subtract($availableAmount, (string) $priorApplication->amount);
                $availableBaseAmount = Decimal::subtract($availableBaseAmount, (string) $priorApplication->source_base_amount);
            }

            $priorRefunds = DB::table('financial_receivable_credit_note_refunds as refunds')
                ->where('refunds.tenant_id', $tenant->getKey())
                ->where('refunds.workspace_id', $workspace->getKey())
                ->where('refunds.credit_note_id', $creditNoteId)
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('financial_receivable_credit_note_refund_reversals as reversals')
                        ->whereColumn('reversals.tenant_id', 'refunds.tenant_id')
                        ->whereColumn('reversals.workspace_id', 'refunds.workspace_id')
                        ->whereColumn('reversals.refund_id', 'refunds.id');
                })
                ->orderBy('refunds.id')
                ->get(['refunds.amount', 'refunds.source_base_amount']);

            foreach ($priorRefunds as $priorRefund) {
                $availableAmount = Decimal::subtract($availableAmount, (string) $priorRefund->amount);
                $availableBaseAmount = Decimal::subtract($availableBaseAmount, (string) $priorRefund->source_base_amount);
            }

            $receivableRemaining = Decimal::subtract(
                Decimal::subtract(
                    (string) $targetReceivable->total_amount,
                    (string) $targetReceivable->received_amount,
                ),
                (string) ($targetReceivable->credited_amount ?? '0.0000'),
            );

            if (Decimal::compare($availableAmount, '0') <= 0
                || Decimal::compare($availableBaseAmount, '0') < 0
                || Decimal::compare($receivableRemaining, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'اعتبار قابل استفاده یا مانده فاکتور مقصد وجود ندارد.',
                ]);
            }

            if (Decimal::compare($amount, $availableAmount) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ از اعتبار باقی‌مانده مشتری بیشتر است.',
                ]);
            }

            if (Decimal::compare($amount, $receivableRemaining) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ از مانده فاکتور مقصد بیشتر است.',
                ]);
            }

            $sourceBaseAmount = Decimal::compare($amount, $availableAmount) === 0
                ? $availableBaseAmount
                : Decimal::multiplyDivide($amount, $availableBaseAmount, $availableAmount);
            $receivableBaseAmount = $this->baseAmount($amount, $targetRate, $organization);

            if (Decimal::compare($sourceBaseAmount, '0') <= 0
                || Decimal::compare($receivableBaseAmount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ اعتبار پس از تبدیل به ارز مبنا کمتر از حداقل دقت حسابداری است.',
                ]);
            }

            $fxDifference = Decimal::subtract($receivableBaseAmount, $sourceBaseAmount);
            $this->chart->ensure($workspace, $actor);

            $customerCreditAccountId = $this->accountId(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                '2200',
            );
            $receivableAccountId = $this->accountId(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                '1100',
            );

            $lines = [[
                'chart_account_id' => $customerCreditAccountId,
                'side' => 'debit',
                'amount' => $sourceBaseAmount,
            ], [
                'chart_account_id' => $receivableAccountId,
                'side' => 'credit',
                'amount' => $receivableBaseAmount,
            ]];

            if (Decimal::compare($fxDifference, '0') > 0) {
                $lines[] = [
                    'chart_account_id' => $this->accountId(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        '7100',
                    ),
                    'side' => 'debit',
                    'amount' => $fxDifference,
                ];
            } elseif (Decimal::compare($fxDifference, '0') < 0) {
                $lines[] = [
                    'chart_account_id' => $this->accountId(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        '7000',
                    ),
                    'side' => 'credit',
                    'amount' => Decimal::subtract('0.0000', $fxDifference),
                ];
            }

            $occurredAt = now((string) $organization->timezone)->toDateTimeString();
            $journalIdempotencyKey = 'financial.customer-credit.apply:'.substr(hash('sha256', $idempotencyKey), 0, 40);
            $journalEntryId = $this->journals->execute($workspace, $actor, [
                'currency' => $organization->currency,
                'occurred_at' => $occurredAt,
                'description' => 'تهاتر اعتبار مشتری '.$creditNote->document_number.' با دریافتنی '.$targetReceivable->document_number,
                'source_type' => 'customer_credit_application',
                'source_id' => $creditNoteId,
                'idempotency_key' => $journalIdempotencyKey,
                'branch_id' => $targetReceivable->branch_id,
                'lines' => $lines,
            ]);

            $newCreditedAmount = Decimal::add(
                (string) ($targetReceivable->credited_amount ?? '0.0000'),
                $amount,
            );
            $settledAmount = Decimal::add((string) $targetReceivable->received_amount, $newCreditedAmount);
            $newStatus = Decimal::compare($settledAmount, (string) $targetReceivable->total_amount) >= 0
                ? 'paid'
                : (Decimal::compare($settledAmount, '0') > 0 ? 'partially_paid' : 'open');

            DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $receivableId)
                ->update([
                    'credited_amount' => $newCreditedAmount,
                    'status' => $newStatus,
                    'updated_at' => now(),
                ]);

            $applicationId = (int) DB::table('financial_receivable_credit_note_applications')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $targetReceivable->branch_id,
                'credit_note_id' => $creditNoteId,
                'receivable_id' => $receivableId,
                'journal_entry_id' => $journalEntryId,
                'currency' => $currency,
                'amount' => $amount,
                'source_base_amount' => $sourceBaseAmount,
                'receivable_base_amount' => $receivableBaseAmount,
                'fx_difference' => $fxDifference,
                'source_exchange_rate' => $sourceRate,
                'receivable_exchange_rate' => $targetRate,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.receivable.credit_note.applied',
                'financial_receivable_credit_note_application',
                $applicationId,
                [
                    'credit_note_id' => $creditNoteId,
                    'receivable_id' => $receivableId,
                    'journal_entry_id' => $journalEntryId,
                    'amount' => $amount,
                    'currency' => $currency,
                    'source_base_amount' => $sourceBaseAmount,
                    'receivable_base_amount' => $receivableBaseAmount,
                    'fx_difference' => $fxDifference,
                ],
            );

            return $applicationId;
        });
    }

    /**
     * Pay out unused customer credit created by a sales-return credit note.
     * The credit liability is reduced only by the original booked base value;
     * settlement FX is recorded separately in the journal and immutable log.
     */
    public function refundCustomerCreditNote(
        int $workspaceId,
        int $sourceReceivableId,
        int $creditNoteId,
        User $actor,
        array $data,
    ): int {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $sourceReceivableId,
            $creditNoteId,
            $actor,
            $data,
            $branchScope,
        ): int {
            Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $creditNote = DB::table('financial_receivable_credit_notes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $creditNoteId)
                ->lockForUpdate()
                ->first();

            abort_unless($creditNote, 404);
            abort_unless((int) $creditNote->receivable_id === $sourceReceivableId, 404);

            $sourceReceivable = DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $creditNote->receivable_id)
                ->lockForUpdate()
                ->first();

            abort_unless($sourceReceivable, 404);

            $creditBranchId = $creditNote->branch_id === null ? null : (int) $creditNote->branch_id;
            $sourceBranchId = $sourceReceivable->branch_id === null ? null : (int) $sourceReceivable->branch_id;
            if ($creditBranchId !== $sourceBranchId
                || $sourceReceivable->journal_entry_id === null
                || $sourceReceivable->customer_party_id === null) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'سند اعتبار به فاکتور معتبر مشتری و شعبه منطبق متصل نیست.',
                ]);
            }

            $this->assertFinancialBranchAccess($sourceBranchId, $branchScope);

            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $currency = $this->currencyPolicy->assertCurrency((string) $creditNote->currency);
            if ($currency !== strtoupper((string) $sourceReceivable->currency)) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'ارز سند اعتبار با فاکتور مبدأ یکسان نیست.',
                ]);
            }

            $amount = $this->normalizeAmount((string) ($data['amount'] ?? ''), $currency, $organization);
            if (Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ بازپرداخت اعتبار باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $financialAccountId = (int) ($data['financial_account_id'] ?? 0);
            if ($financialAccountId < 1) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب صندوق یا بانک برای بازپرداخت لازم است.',
                ]);
            }

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای بازپرداخت اعتبار معتبر نیست.',
                ]);
            }

            $reasonInput = trim((string) ($data['reason'] ?? ''));
            $reason = mb_substr(
                $reasonInput !== '' ? $reasonInput : 'بازپرداخت اعتبار مشتری',
                0,
                500,
                'UTF-8',
            );
            $payloadHash = hash('sha256', json_encode([
                'credit_note_id' => $creditNoteId,
                'financial_account_id' => $financialAccountId,
                'amount' => $amount,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingRefund = DB::table('financial_receivable_credit_note_refunds')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingRefund) {
                if (! hash_equals((string) $existingRefund->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه برای بازپرداخت اعتبار متفاوتی استفاده شده است.',
                    ]);
                }

                return (int) $existingRefund->id;
            }

            if (DB::table('financial_receivable_credit_note_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('credit_note_id', $creditNoteId)
                ->exists()) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'این سند اعتبار برگشت داده شده و دیگر قابل بازپرداخت نیست.',
                ]);
            }

            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $financialAccountId)
                ->where('is_active', true)
                ->whereIn('type', ['cash', 'bank'])
                ->lockForUpdate()
                ->first();

            $baseCurrency = strtoupper((string) $organization->currency);
            if (! $account
                || ! in_array(strtoupper((string) $account->currency), [$currency, $baseCurrency], true)) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب بازپرداخت باید فعال، صندوق یا بانک و به ارز سند یا ارز مبنای سازمان باشد.',
                ]);
            }

            $accountBranchId = $account->branch_id === null ? null : (int) $account->branch_id;
            $this->assertFinancialBranchAccess($accountBranchId, $branchScope);
            if ($accountBranchId !== null && $accountBranchId !== $sourceBranchId) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب بازپرداخت به شعبه دیگری تعلق دارد.',
                ]);
            }

            $sourceRate = Decimal::add('0.0000', (string) $creditNote->exchange_rate);
            if (Decimal::compare($sourceRate, '0') <= 0) {
                throw ValidationException::withMessages([
                    'exchange_rate' => 'Snapshot نرخ ارز سند اعتبار معتبر نیست.',
                ]);
            }

            $availableAmount = Decimal::add('0.0000', (string) $creditNote->customer_credit_amount);
            $availableBaseAmount = Decimal::add('0.0000', (string) $creditNote->customer_credit_base_amount);

            $priorApplications = DB::table('financial_receivable_credit_note_applications')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('credit_note_id', $creditNoteId)
                ->orderBy('id')
                ->get(['amount', 'source_base_amount']);

            foreach ($priorApplications as $application) {
                $availableAmount = Decimal::subtract($availableAmount, (string) $application->amount);
                $availableBaseAmount = Decimal::subtract($availableBaseAmount, (string) $application->source_base_amount);
            }

            $priorRefunds = DB::table('financial_receivable_credit_note_refunds as refunds')
                ->where('refunds.tenant_id', $tenant->getKey())
                ->where('refunds.workspace_id', $workspace->getKey())
                ->where('refunds.credit_note_id', $creditNoteId)
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('financial_receivable_credit_note_refund_reversals as reversals')
                        ->whereColumn('reversals.tenant_id', 'refunds.tenant_id')
                        ->whereColumn('reversals.workspace_id', 'refunds.workspace_id')
                        ->whereColumn('reversals.refund_id', 'refunds.id');
                })
                ->orderBy('refunds.id')
                ->get(['refunds.amount', 'refunds.source_base_amount']);

            foreach ($priorRefunds as $priorRefund) {
                $availableAmount = Decimal::subtract($availableAmount, (string) $priorRefund->amount);
                $availableBaseAmount = Decimal::subtract($availableBaseAmount, (string) $priorRefund->source_base_amount);
            }

            if (Decimal::compare($availableAmount, '0') <= 0
                || Decimal::compare($availableBaseAmount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'اعتبار قابل بازپرداخت باقی نمانده است.',
                ]);
            }

            if (Decimal::compare($amount, $availableAmount) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ بازپرداخت از اعتبار نقدنشده و تهاتر‌نشده بیشتر است.',
                ]);
            }

            $sourceBaseAmount = Decimal::compare($amount, $availableAmount) === 0
                ? $availableBaseAmount
                : Decimal::multiplyDivide($amount, $availableBaseAmount, $availableAmount);

            $refundRate = $this->fxRate($organization, $currency, null);
            if (Decimal::compare($refundRate, '0') <= 0) {
                throw ValidationException::withMessages([
                    'exchange_rate' => 'نرخ ارز بازپرداخت معتبر نیست.',
                ]);
            }

            $refundBaseAmount = $this->baseAmount($amount, $refundRate, $organization);
            if (Decimal::compare($sourceBaseAmount, '0') <= 0 || Decimal::compare($refundBaseAmount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'ارزش دفتری بازپرداخت پس از تبدیل کمتر از حداقل دقت حسابداری است.',
                ]);
            }

            $fxDifference = Decimal::subtract($refundBaseAmount, $sourceBaseAmount);
            $this->chart->ensure($workspace, $actor);

            $cashChartId = $this->chart->idForFinancialAccount(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $financialAccountId,
            );
            if ($cashChartId < 1) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب صندوق یا بانک در کدینگ دفترکل آماده نشده است.',
                ]);
            }

            $customerCreditAccountId = $this->accountId(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                '2200',
            );

            $lines = [[
                'chart_account_id' => $customerCreditAccountId,
                'side' => 'debit',
                'amount' => $sourceBaseAmount,
            ], [
                'chart_account_id' => $cashChartId,
                'side' => 'credit',
                'amount' => $refundBaseAmount,
            ]];

            if (Decimal::compare($fxDifference, '0') > 0) {
                $lines[] = [
                    'chart_account_id' => $this->accountId(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        '7100',
                    ),
                    'side' => 'debit',
                    'amount' => $fxDifference,
                ];
            } elseif (Decimal::compare($fxDifference, '0') < 0) {
                $lines[] = [
                    'chart_account_id' => $this->accountId(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        '7000',
                    ),
                    'side' => 'credit',
                    'amount' => Decimal::subtract('0.0000', $fxDifference),
                ];
            }

            $occurredAt = now((string) $organization->timezone)->toDateTimeString();
            $journalIdempotencyKey = 'financial.customer-credit.refund:'.substr(hash('sha256', $idempotencyKey), 0, 40);
            $journalEntryId = $this->journals->execute($workspace, $actor, [
                'currency' => $organization->currency,
                'occurred_at' => $occurredAt,
                'description' => 'بازپرداخت اعتبار مشتری '.$creditNote->document_number,
                'source_type' => 'customer_credit_refund',
                'source_id' => $creditNoteId,
                'idempotency_key' => $journalIdempotencyKey,
                'branch_id' => $sourceBranchId,
                'lines' => $lines,
            ]);

            $refundId = (int) DB::table('financial_receivable_credit_note_refunds')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $sourceBranchId,
                'credit_note_id' => $creditNoteId,
                'financial_account_id' => $financialAccountId,
                'journal_entry_id' => $journalEntryId,
                'currency' => $currency,
                'account_currency' => strtoupper((string) $account->currency),
                'amount' => $amount,
                'source_base_amount' => $sourceBaseAmount,
                'refund_base_amount' => $refundBaseAmount,
                'fx_difference' => $fxDifference,
                'source_exchange_rate' => $sourceRate,
                'refund_exchange_rate' => $refundRate,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.receivable.credit_note.refunded',
                'financial_receivable_credit_note_refund',
                $refundId,
                [
                    'credit_note_id' => $creditNoteId,
                    'financial_account_id' => $financialAccountId,
                    'journal_entry_id' => $journalEntryId,
                    'amount' => $amount,
                    'currency' => $currency,
                    'source_base_amount' => $sourceBaseAmount,
                    'refund_base_amount' => $refundBaseAmount,
                    'fx_difference' => $fxDifference,
                ],
            );

            return $refundId;
        });
    }

    /**
     * Reverse a customer credit note only after all downstream applications and
     * cash refunds have been compensated. Original note and evidence stay immutable.
     */
    public function reverseCustomerCreditNote(
        int $workspaceId,
        int $sourceReceivableId,
        int $creditNoteId,
        User $actor,
        array $data,
    ): int {
        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل برگشت اعتبار مشتری باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای برگشت اعتبار مشتری معتبر نیست.',
            ]);
        }

        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $sourceReceivableId,
            $creditNoteId,
            $actor,
            $reason,
            $idempotencyKey,
            $branchScope,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $creditNote = DB::table('financial_receivable_credit_notes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('receivable_id', $sourceReceivableId)
                ->where('id', $creditNoteId)
                ->lockForUpdate()
                ->first();

            abort_unless($creditNote !== null, 404);

            $sourceReceivable = DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $sourceReceivableId)
                ->lockForUpdate()
                ->first();

            abort_unless($sourceReceivable !== null, 404);

            $branchId = $sourceReceivable->branch_id === null ? null : (int) $sourceReceivable->branch_id;
            if (($creditNote->branch_id === null ? null : (int) $creditNote->branch_id) !== $branchId
                || Decimal::compare((string) $creditNote->amount, '0') <= 0
                || Decimal::compare((string) $creditNote->base_amount, '0') <= 0
                || Decimal::compare((string) $creditNote->applied_amount, '0') < 0
                || Decimal::compare((string) $creditNote->applied_amount, (string) $creditNote->amount) > 0) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'اعتبار مشتری با سند دریافتنی یا مقادیر مالی آن سازگار نیست.',
                ]);
            }

            $this->assertFinancialBranchAccess($branchId, $branchScope);

            $payloadHash = hash('sha256', json_encode([
                'source_receivable_id' => $sourceReceivableId,
                'credit_note_id' => $creditNoteId,
                'reason' => $reason,
                'actor_id' => (int) $actor->getKey(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingReversal = DB::table('financial_receivable_credit_note_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where(function ($query) use ($creditNoteId, $idempotencyKey): void {
                    $query->where('credit_note_id', $creditNoteId)
                        ->orWhere('idempotency_key', $idempotencyKey);
                })
                ->lockForUpdate()
                ->first();

            if ($existingReversal !== null) {
                $originalJournalEntryId = (int) $creditNote->journal_entry_id;
                $reversalJournalEntryId = (int) $existingReversal->reversal_journal_entry_id;
                $reversalJournalIsValid = $originalJournalEntryId > 0
                    && $reversalJournalEntryId > 0
                    && (int) $existingReversal->original_journal_entry_id === $originalJournalEntryId
                    && (int) ($existingReversal->branch_id ?? 0) === (int) ($branchId ?? 0)
                    && (int) $existingReversal->created_by === (int) $actor->getKey()
                    && (string) $existingReversal->reason === $reason
                    && DB::table('ledger_entries')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $lockedWorkspace->getKey())
                        ->where('id', $reversalJournalEntryId)
                        ->where('type', 'reversal')
                        ->where('reversal_of_id', $originalJournalEntryId)
                        ->exists();

                $payloadMatches = hash_equals((string) $existingReversal->payload_hash, $payloadHash)
                    && hash_equals((string) $existingReversal->idempotency_key, $idempotencyKey)
                    && (int) $existingReversal->credit_note_id === $creditNoteId;

                if ($payloadMatches && $reversalJournalIsValid) {
                    return $reversalJournalEntryId;
                }

                if (! $payloadMatches) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این اعتبار مشتری قبلاً با درخواست برگشت دیگری ثبت شده است.',
                    ]);
                }

                throw ValidationException::withMessages([
                    'credit_note_id' => 'شواهد برگشت اعتبار مشتری با سند اصلی و سند برگشت دفترکل سازگار نیست.',
                ]);
            }

            $hasApplications = DB::table('financial_receivable_credit_note_applications')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('credit_note_id', $creditNoteId)
                ->exists();

            if ($hasApplications) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'این اعتبار قبلاً با فاکتور دیگری تهاتر شده است؛ ابتدا باید تهاتر آن از مسیر اختصاصی برگشت داده شود.',
                ]);
            }

            $hasUnreversedRefunds = DB::table('financial_receivable_credit_note_refunds as refunds')
                ->where('refunds.tenant_id', $tenant->getKey())
                ->where('refunds.workspace_id', $lockedWorkspace->getKey())
                ->where('refunds.credit_note_id', $creditNoteId)
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('financial_receivable_credit_note_refund_reversals as reversals')
                        ->whereColumn('reversals.tenant_id', 'refunds.tenant_id')
                        ->whereColumn('reversals.workspace_id', 'refunds.workspace_id')
                        ->whereColumn('reversals.refund_id', 'refunds.id');
                })
                ->exists();

            if ($hasUnreversedRefunds) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'ابتدا تمام بازپرداخت‌های نقدی این اعتبار را از مسیر برگشت بازپرداخت معکوس کنید.',
                ]);
            }

            $newCreditedAmount = Decimal::subtract(
                (string) ($sourceReceivable->credited_amount ?? '0.0000'),
                (string) $creditNote->applied_amount,
            );

            if (Decimal::compare($newCreditedAmount, '0') < 0) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'مانده اعتبار ثبت‌شده در دریافتنی با مبلغ اعمال‌شده این سند سازگار نیست.',
                ]);
            }

            $originalEntry = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey((int) $creditNote->journal_entry_id)
                ->firstOrFail();

            if (($originalEntry->branch_id === null ? null : (int) $originalEntry->branch_id) !== $branchId) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'شعبه سند دفترکل اعتبار با شعبه دریافتنی یکسان نیست.',
                ]);
            }

            $reversal = $this->financialReversals->execute(
                $lockedWorkspace,
                $originalEntry,
                $actor,
                $reason,
                allowCustomerCreditNoteReversal: true,
            );
            $reversalId = (int) $reversal->getKey();

            $settledAfterReversal = Decimal::add(
                (string) $sourceReceivable->received_amount,
                $newCreditedAmount,
            );
            $newStatus = Decimal::compare($settledAfterReversal, (string) $sourceReceivable->total_amount) >= 0
                ? 'paid'
                : (Decimal::compare($settledAfterReversal, '0') > 0 ? 'partially_paid' : 'open');

            DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $sourceReceivableId)
                ->update([
                    'credited_amount' => $newCreditedAmount,
                    'status' => $newStatus,
                    'updated_at' => now(),
                ]);

            $evidenceId = (int) DB::table('financial_receivable_credit_note_reversals')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'credit_note_id' => $creditNoteId,
                'original_journal_entry_id' => $originalEntry->getKey(),
                'reversal_journal_entry_id' => $reversalId,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'reason' => $reason,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $actor->getKey(),
                'financial.receivable.credit_note.reversed',
                'financial_receivable_credit_note_reversal',
                $evidenceId,
                [
                    'receivable_id' => $sourceReceivableId,
                    'credit_note_id' => $creditNoteId,
                    'original_journal_entry_id' => (int) $originalEntry->getKey(),
                    'reversal_journal_entry_id' => $reversalId,
                    'credited_amount_before' => (string) $sourceReceivable->credited_amount,
                    'credited_amount_after' => $newCreditedAmount,
                    'received_amount_preserved' => (string) $sourceReceivable->received_amount,
                ],
            );

            return $reversalId;
        });
    }

    /**
     * Reverse a customer-credit payout through its dedicated immutable
     * compensation record. The original refund row and journal remain intact.
     */
    public function reverseCustomerCreditNoteRefund(
        int $workspaceId,
        int $sourceReceivableId,
        int $creditNoteId,
        int $refundId,
        User $actor,
        array $data,
    ): int {
        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل برگشت بازپرداخت باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای برگشت بازپرداخت معتبر نیست.',
            ]);
        }

        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $sourceReceivableId,
            $creditNoteId,
            $refundId,
            $actor,
            $reason,
            $idempotencyKey,
            $branchScope,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $creditNote = DB::table('financial_receivable_credit_notes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $creditNoteId)
                ->lockForUpdate()
                ->first();

            abort_unless($creditNote !== null && (int) $creditNote->receivable_id === $sourceReceivableId, 404);

            $sourceReceivable = DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $sourceReceivableId)
                ->lockForUpdate()
                ->first();

            abort_unless($sourceReceivable !== null, 404);

            $refund = DB::table('financial_receivable_credit_note_refunds')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('credit_note_id', $creditNoteId)
                ->where('id', $refundId)
                ->lockForUpdate()
                ->first();

            abort_unless($refund !== null, 404);

            $branchId = $sourceReceivable->branch_id === null ? null : (int) $sourceReceivable->branch_id;
            if (($creditNote->branch_id === null ? null : (int) $creditNote->branch_id) !== $branchId
                || ($refund->branch_id === null ? null : (int) $refund->branch_id) !== $branchId
                || (int) $refund->journal_entry_id < 1) {
                throw ValidationException::withMessages([
                    'refund_id' => 'بازپرداخت با شعبه یا دفترکل سند اعتبار سازگار نیست.',
                ]);
            }

            $this->assertFinancialBranchAccess($branchId, $branchScope);

            $payloadHash = hash('sha256', json_encode([
                'source_receivable_id' => $sourceReceivableId,
                'credit_note_id' => $creditNoteId,
                'refund_id' => $refundId,
                'reason' => $reason,
                'actor_id' => (int) $actor->getKey(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingReversal = DB::table('financial_receivable_credit_note_refund_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where(function ($query) use ($refundId, $idempotencyKey): void {
                    $query->where('refund_id', $refundId)
                        ->orWhere('idempotency_key', $idempotencyKey);
                })
                ->lockForUpdate()
                ->first();

            if ($existingReversal !== null) {
                $originalJournalEntryId = (int) $refund->journal_entry_id;
                $reversalJournalEntryId = (int) $existingReversal->reversal_journal_entry_id;
                $reversalJournalIsValid = $originalJournalEntryId > 0
                    && $reversalJournalEntryId > 0
                    && (int) $existingReversal->original_journal_entry_id === $originalJournalEntryId
                    && (int) ($existingReversal->branch_id ?? 0) === (int) ($branchId ?? 0)
                    && (int) $existingReversal->created_by === (int) $actor->getKey()
                    && (string) $existingReversal->reason === $reason
                    && DB::table('ledger_entries')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $lockedWorkspace->getKey())
                        ->where('id', $reversalJournalEntryId)
                        ->where('type', 'reversal')
                        ->where('reversal_of_id', $originalJournalEntryId)
                        ->exists();

                $payloadMatches = hash_equals((string) $existingReversal->payload_hash, $payloadHash)
                    && hash_equals((string) $existingReversal->idempotency_key, $idempotencyKey)
                    && (int) $existingReversal->refund_id === $refundId;

                if ($payloadMatches && $reversalJournalIsValid) {
                    return $reversalJournalEntryId;
                }

                if (! $payloadMatches) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این بازپرداخت قبلاً با درخواست برگشت دیگری ثبت شده است.',
                    ]);
                }

                throw ValidationException::withMessages([
                    'refund_id' => 'شواهد برگشت بازپرداخت مشتری با سند اصلی و سند برگشت دفترکل سازگار نیست.',
                ]);
            }

            $originalEntry = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey((int) $refund->journal_entry_id)
                ->firstOrFail();

            if ((int) ($originalEntry->branch_id ?? 0) !== (int) ($branchId ?? 0)) {
                throw ValidationException::withMessages([
                    'refund_id' => 'شعبه سند دفترکل بازپرداخت با شعبه اعتبار مشتری یکسان نیست.',
                ]);
            }

            $reversal = $this->financialReversals->execute(
                $lockedWorkspace,
                $originalEntry,
                $actor,
                $reason,
                allowCustomerCreditRefundReversal: true,
            );

            $reversalId = (int) $reversal->getKey();
            $reversalEvidenceId = (int) DB::table('financial_receivable_credit_note_refund_reversals')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'refund_id' => $refundId,
                'original_journal_entry_id' => $originalEntry->getKey(),
                'reversal_journal_entry_id' => $reversalId,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'reason' => $reason,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                (int) $actor->getKey(),
                'financial.receivable.credit_note.refund_reversed',
                'financial_receivable_credit_note_refund_reversal',
                $reversalEvidenceId,
                [
                    'credit_note_id' => $creditNoteId,
                    'refund_id' => $refundId,
                    'original_journal_entry_id' => (int) $originalEntry->getKey(),
                    'reversal_journal_entry_id' => $reversalId,
                ],
            );

            return $reversalId;
        });
    }

    /**
     * Backward-compatible entry point for callers that use the payment-record
     * terminology. The same authorization and transaction path is retained.
     */
    public function recordReceivablePayment(
        int $workspaceId,
        int $receivableId,
        User $actor,
        array $data,
    ): int {
        return $this->receiveReceivable($workspaceId, $receivableId, $actor, $data);
    }

    public function receiveReceivable(
        int $workspaceId,
        int $receivableId,
        User $actor,
        array $data,
        ?string $trustedFxEffectiveOn = null,
    ): int {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use ($tenant, $workspace, $receivableId, $actor, $data, $branchScope, $trustedFxEffectiveOn): int {
            // Keep the global lock order consistent with period close, cash-shift
            // close and journal posting: Workspace before receivable/account rows.
            Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $invoice = DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $receivableId)
                ->lockForUpdate()
                ->first();

            abort_unless($invoice, 404);
            $this->assertFinancialBranchAccess(
                $invoice->branch_id === null ? null : (int) $invoice->branch_id,
                $branchScope,
            );

            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $currency = (string) $invoice->currency;
            $amount = $this->normalizeAmount((string) $data['amount'], $currency, $organization);
            $accountId = (int) $data['financial_account_id'];
            $paymentOccurredAt = $this->normalizePaymentEffectiveAt(
                $data['received_at'] ?? null,
                (string) $organization->timezone,
                'received_at',
            );
            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای دریافت معتبر نیست.']);
            }
            $existingPayment = DB::table('financial_receivable_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            // Resolve exact retries from persisted evidence before consulting
            // mutable account state. A later account deactivation must not turn
            // a previously committed receipt into a failed retry.
            $exchangeRateOverride = $data['exchange_rate'] ?? null;
            $rate = $existingPayment !== null && $exchangeRateOverride === null
                ? $this->currencyPolicy->normalize((string) $existingPayment->exchange_rate, 4)
                : $this->fxRate(
                    $organization,
                    $currency,
                    $exchangeRateOverride,
                    $trustedFxEffectiveOn ?? substr($paymentOccurredAt['local'], 0, 10),
                );

            $legacyPayloadHash = $existingPayment === null
                ? null
                : hash('sha256', json_encode([
                    'receivable_id' => $receivableId,
                    'amount' => $amount,
                    'financial_account_id' => $accountId,
                    'rate' => $rate,
                    'note' => (string) ($data['note'] ?? ''),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $payloadHash = hash('sha256', json_encode([
                'receivable_id' => $receivableId,
                'amount' => $amount,
                'financial_account_id' => $accountId,
                'rate' => $rate,
                'received_at_utc' => $paymentOccurredAt['provided'] ? $paymentOccurredAt['utc'] : null,
                'note' => (string) ($data['note'] ?? ''),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            if ($existingPayment) {
                $legacyReplay = ! $paymentOccurredAt['provided']
                    && hash_equals((string) $existingPayment->payload_hash, $legacyPayloadHash);
                if ((int) $existingPayment->receivable_id !== $receivableId
                    || (int) $existingPayment->financial_account_id !== $accountId
                    || (! hash_equals((string) $existingPayment->payload_hash, $payloadHash) && ! $legacyReplay)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای دریافت متفاوتی استفاده شده است.']);
                }

                return (int) $existingPayment->id;
            }

            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $accountId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب دریافت وجه معتبر نیست.']);
            }

            $this->assertFinancialBranchAccess(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );

            if ($account->branch_id !== null && (int) $account->branch_id !== (int) ($invoice->branch_id ?? 0)) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب انتخاب‌شده به شعبه دیگری تعلق دارد.']);
            }

            $accountAmounts = $this->resolvePaymentAccountAmounts(
                $account,
                $organization,
                $currency,
                $amount,
                $rate,
                $data,
                $trustedFxEffectiveOn ?? substr($paymentOccurredAt['local'], 0, 10),
            );

            if (! in_array($invoice->status, ['open', 'partially_paid'], true)) {
                throw ValidationException::withMessages(['receivable' => 'این فاکتور مانده قابل دریافت ندارد.']);
            }
            $remaining = Decimal::subtract(
                Decimal::subtract((string) $invoice->total_amount, (string) $invoice->received_amount),
                (string) ($invoice->credited_amount ?? '0.0000'),
            );
            if (Decimal::compare($amount, '0') <= 0 || Decimal::compare($amount, $remaining) > 0) {
                throw ValidationException::withMessages(['amount' => 'مبلغ دریافتی باید مثبت و حداکثر برابر مانده فاکتور باشد.']);
            }

            $documentBaseAmount = $this->baseAmount($amount, (string) $invoice->exchange_rate, $organization);
            $cashBaseAmount = $accountAmounts['base_amount'];
            $difference = Decimal::compare($cashBaseAmount, $documentBaseAmount);

            $this->chart->ensure($workspace, $actor);
            $cashChartId = $this->chart->idForFinancialAccount((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $account->id);
            if ($cashChartId < 1) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب انتخاب‌شده در کدینگ مالی آماده نشده است.']);
            }

            $lines = [
                ['chart_account_id' => $cashChartId, 'side' => 'debit', 'amount' => $cashBaseAmount],
            ];

            if ($difference > 0) {
                $lines[] = ['chart_account_id' => $this->accountId((int) $tenant->getKey(), (int) $workspace->getKey(), '7000'), 'side' => 'credit', 'amount' => Decimal::subtract($cashBaseAmount, $documentBaseAmount)];
            } elseif ($difference < 0) {
                $lines[] = ['chart_account_id' => $this->accountId((int) $tenant->getKey(), (int) $workspace->getKey(), '7100'), 'side' => 'debit', 'amount' => Decimal::subtract($documentBaseAmount, $cashBaseAmount)];
            }

            $lines[] = ['chart_account_id' => $this->accountId((int) $tenant->getKey(), (int) $workspace->getKey(), '1100'), 'side' => 'credit', 'amount' => $documentBaseAmount];

            $entryId = $this->journals->execute($workspace, $actor, [
                'currency' => $organization->currency,
                'occurred_at' => $paymentOccurredAt['local'],
                'description' => 'دریافت از مشتری '.$invoice->document_number,
                'source_type' => 'receivable_payment',
                'source_id' => $receivableId,
                'idempotency_key' => 'financial.receivable.payment:'.hash('sha256', $idempotencyKey),
                'branch_id' => $invoice->branch_id,
                'lines' => $lines,
            ]);

            $paymentId = (int) DB::table('financial_receivable_payments')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'receivable_id' => $receivableId,
                'financial_account_id' => $account->id,
                'journal_entry_id' => $entryId,
                'amount' => $amount,
                'base_amount' => $cashBaseAmount,
                'currency' => $currency,
                'exchange_rate' => $rate,
                'account_currency' => $account->currency,
                'account_amount' => $accountAmounts['amount'],
                'account_exchange_rate' => $accountAmounts['exchange_rate'],
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'created_by' => $actor->getKey(),
                'received_at' => $paymentOccurredAt['utc'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $receivedAmount = Decimal::add((string) $invoice->received_amount, $amount);
            $settledAmount = Decimal::add(
                $receivedAmount,
                (string) ($invoice->credited_amount ?? '0.0000'),
            );
            $status = Decimal::compare($settledAmount, (string) $invoice->total_amount) >= 0
                ? 'paid'
                : 'partially_paid';

            DB::table('financial_receivables')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())->where('id', $receivableId)
                ->update(['received_amount' => $receivedAmount, 'status' => $status, 'updated_at' => now()]);

            $this->audit((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), 'financial.receivable.payment_recorded', 'financial_receivable', $receivableId, [
                'payment_id' => $paymentId,
                'journal_entry_id' => $entryId,
                'amount' => $amount,
                'currency' => $currency,
                'account_currency' => $accountAmounts['currency'],
                'account_amount' => $accountAmounts['amount'],
            ]);

            if ($invoice->customer_party_id !== null) {
                $variables = [
                    'document_number' => (string) $invoice->document_number,
                    'payment_id' => $paymentId,
                    'amount' => $amount,
                    'received_amount' => $receivedAmount,
                    'remaining_amount' => Decimal::subtract(
                        Decimal::subtract((string) $invoice->total_amount, $receivedAmount),
                        (string) ($invoice->credited_amount ?? '0.0000'),
                    ),
                    'currency' => $currency,
                    'due_date' => (string) $invoice->due_date,
                    'status' => $status,
                ];

                app(SmsService::class)->queueEvent(
                    (int) $workspace->getKey(),
                    (int) $invoice->customer_party_id,
                    $actor,
                    'financial.receivable.payment_recorded',
                    $paymentId,
                    $variables,
                    true,
                );
            }

            app(WebhookService::class)->queueEvent(
                (int) $workspace->getKey(),
                $actor,
                'financial.receivable.payment_recorded',
                $paymentId,
                [
                    'receivable_id' => $receivableId,
                    'payment_id' => $paymentId,
                    'customer_id' => $invoice->customer_party_id === null ? null : (int) $invoice->customer_party_id,
                    'amount' => $amount,
                    'received_amount' => $receivedAmount,
                    'remaining_amount' => Decimal::subtract(
                        Decimal::subtract((string) $invoice->total_amount, $receivedAmount),
                        (string) ($invoice->credited_amount ?? '0.0000'),
                    ),
                    'currency' => $currency,
                    'status' => $status,
                ],
                true,
            );

            return $paymentId;
        });
    }

    public function reversePayablePayment(
        int $workspaceId,
        int $payableId,
        int $paymentId,
        User $actor,
        string $reason,
        string $idempotencyKey,
    ): int {
        return $this->reverseDocumentPayment(
            $workspaceId,
            'payable',
            $payableId,
            $paymentId,
            $actor,
            $reason,
            $idempotencyKey,
        );
    }

    public function reverseReceivablePayment(
        int $workspaceId,
        int $receivableId,
        int $paymentId,
        User $actor,
        string $reason,
        string $idempotencyKey,
    ): int {
        return $this->reverseDocumentPayment(
            $workspaceId,
            'receivable',
            $receivableId,
            $paymentId,
            $actor,
            $reason,
            $idempotencyKey,
        );
    }

    private function reverseDocumentPayment(
        int $workspaceId,
        string $documentType,
        int $documentId,
        int $paymentId,
        User $actor,
        string $reason,
        string $idempotencyKey,
    ): int {
        $reason = trim($reason);

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل برگشت پرداخت باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای برگشت پرداخت معتبر نیست.',
            ]);
        }

        if (! in_array($documentType, ['payable', 'receivable'], true)) {
            throw ValidationException::withMessages([
                'document' => 'نوع سند مالی برای برگشت معتبر نیست.',
            ]);
        }

        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $tenantId = (int) $tenant->getKey();
        $lockedWorkspaceId = (int) $workspace->getKey();
        $branchScope = $this->financialBranchScope($tenantId, $lockedWorkspaceId, $actor);
        $payrollBranchScope = $documentType === 'payable'
            ? $this->payrollCompensationBranchScope($tenantId, $lockedWorkspaceId, $actor)
            : null;

        $documentTable = $documentType === 'payable'
            ? 'financial_payables'
            : 'financial_receivables';
        $paymentTable = $documentType === 'payable'
            ? 'financial_payable_payments'
            : 'financial_receivable_payments';
        $otherPaymentTable = $documentType === 'payable'
            ? 'financial_receivable_payments'
            : 'financial_payable_payments';
        $documentForeignKey = $documentType === 'payable' ? 'payable_id' : 'receivable_id';
        $balanceColumn = $documentType === 'payable' ? 'paid_amount' : 'received_amount';

        return DB::transaction(function () use (
            $tenant,
            $tenantId,
            $lockedWorkspaceId,
            $branchScope,
            $payrollBranchScope,
            $documentType,
            $documentId,
            $paymentId,
            $actor,
            $reason,
            $idempotencyKey,
            $documentTable,
            $paymentTable,
            $otherPaymentTable,
            $documentForeignKey,
            $balanceColumn,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($lockedWorkspaceId)
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            // The payment's immutable document reference is read first so we
            // can preserve the document-before-payment lock order used by
            // payment creation and avoid cross-operation deadlocks.
            $paymentReference = DB::table($paymentTable)
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $paymentId)
                ->first([$documentForeignKey]);

            abort_unless($paymentReference, 404);

            if ((int) $paymentReference->{$documentForeignKey} !== $documentId) {
                abort(404);
            }

            $document = DB::table($documentTable)
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $documentId)
                ->lockForUpdate()
                ->first();

            abort_unless($document, 404);

            $this->assertFinancialBranchAccess(
                $document->branch_id === null ? null : (int) $document->branch_id,
                $branchScope,
            );

            if ($documentType === 'payable' && $document->payroll_slip_id !== null) {
                $this->assertPayrollPayableAccess($document, $payrollBranchScope);
            }

            $payment = DB::table($paymentTable)
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $paymentId)
                ->where($documentForeignKey, $documentId)
                ->lockForUpdate()
                ->first();

            abort_unless($payment, 404);

            $payloadHash = hash('sha256', json_encode([
                'document_type' => $documentType,
                'document_id' => $documentId,
                'payment_id' => $paymentId,
                'reason' => $reason,
                'actor_id' => (int) $actor->getKey(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if ($payment->reversed_at !== null || $payment->reversal_journal_entry_id !== null) {
                $sameRequest = is_string($payment->reversal_idempotency_key)
                    && hash_equals((string) $payment->reversal_idempotency_key, $idempotencyKey);

                if ($sameRequest) {
                    if (! hash_equals((string) $payment->reversal_payload_hash, $payloadHash)) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'شناسه یکتای برگشت برای درخواست دیگری استفاده شده است.',
                        ]);
                    }

                    $reversalJournalId = (int) ($payment->reversal_journal_entry_id ?? 0);
                    $reversalExists = $reversalJournalId > 0 && LedgerEntry::query()
                        ->where('tenant_id', $tenantId)
                        ->where('workspace_id', $lockedWorkspaceId)
                        ->whereKey($reversalJournalId)
                        ->where('reversal_of_id', (int) $payment->journal_entry_id)
                        ->where('type', 'reversal')
                        ->exists();

                    if ($payment->reversed_at !== null && $reversalExists) {
                        return $reversalJournalId;
                    }

                    throw ValidationException::withMessages([
                        'payment' => 'وضعیت ممیزی برگشت پرداخت ناسازگار است؛ عملیات متوقف شد.',
                    ]);
                }

                throw ValidationException::withMessages([
                    'payment' => 'این پرداخت قبلاً برگشت داده شده است.',
                ]);
            }

            if ($payment->reversal_idempotency_key !== null || $payment->reversal_payload_hash !== null) {
                throw ValidationException::withMessages([
                    'payment' => 'وضعیت ممیزی برگشت پرداخت ناسازگار است؛ عملیات متوقف شد.',
                ]);
            }

            if (! in_array((string) $document->status, ['open', 'partially_paid', 'paid'], true)) {
                throw ValidationException::withMessages([
                    'document' => 'وضعیت فعلی سند اجازه برگشت پرداخت را نمی‌دهد.',
                ]);
            }

            $keyAlreadyUsed = DB::table($paymentTable)
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('reversal_idempotency_key', $idempotencyKey)
                ->where('id', '<>', $paymentId)
                ->exists()
                || DB::table($otherPaymentTable)
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $lockedWorkspaceId)
                    ->where('reversal_idempotency_key', $idempotencyKey)
                    ->exists();

            if ($keyAlreadyUsed) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'این شناسه قبلاً برای برگشت پرداخت دیگری استفاده شده است.',
                ]);
            }

            // Cheque-settled payments must be reversed through the cheque
            // workflow so the instrument state and bank reconciliation stay
            // aligned with the payment and its journal entry.
            $linkedToSingleCheque = DB::table('financial_cheque_events')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('event_key', 'settled')
                ->where('note', 'payment_id:'.$paymentId)
                ->exists();
            $linkedToAllocatedCheque = DB::table('financial_cheque_settlement_allocations')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('payment_id', $paymentId)
                ->exists();

            if ($linkedToSingleCheque || $linkedToAllocatedCheque) {
                throw ValidationException::withMessages([
                    'payment' => 'پرداخت مرتبط با چک باید از مسیر برگشت تسویه همان چک انجام شود.',
                ]);
            }

            $newBalance = Decimal::subtract(
                (string) $document->{$balanceColumn},
                (string) $payment->amount,
            );

            if (Decimal::compare($newBalance, '0') < 0
                || Decimal::compare((string) $payment->amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'document' => 'مانده سند با مبلغ پرداخت قابل برگشت سازگار نیست.',
                ]);
            }

            $entry = LedgerEntry::query()
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->whereKey((int) $payment->journal_entry_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) ($entry->branch_id ?? 0) !== (int) ($document->branch_id ?? 0)) {
                throw ValidationException::withMessages([
                    'journal_entry_id' => 'شعبه سند دفترکل با شعبه سند مالی یکسان نیست.',
                ]);
            }

            $reversal = $this->financialReversals->execute(
                $lockedWorkspace,
                $entry,
                $actor,
                $reason,
                allowFinancialDocumentPayment: true,
            );

            $timestamp = now();
            DB::table($paymentTable)
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $paymentId)
                ->update([
                    'reversed_at' => $timestamp,
                    'reversal_journal_entry_id' => $reversal->getKey(),
                    'reversed_by' => $actor->getKey(),
                    'reversal_reason' => $reason,
                    'reversal_idempotency_key' => $idempotencyKey,
                    'reversal_payload_hash' => $payloadHash,
                    'updated_at' => $timestamp,
                ]);

            $creditedBalance = $documentType === 'receivable'
                ? Decimal::add('0.0000', (string) ($document->credited_amount ?? '0.0000'))
                : '0.0000';
            $settledAfterReversal = Decimal::add($newBalance, $creditedBalance);
            $newDocumentStatus = Decimal::compare($settledAfterReversal, (string) $document->total_amount) >= 0
                ? 'paid'
                : (Decimal::compare($settledAfterReversal, '0') > 0 ? 'partially_paid' : 'open');

            DB::table($documentTable)
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $lockedWorkspaceId)
                ->where('id', $documentId)
                ->update([
                    $balanceColumn => $newBalance,
                    'status' => $newDocumentStatus,
                    'updated_at' => $timestamp,
                ]);

            $this->audit(
                $tenantId,
                $lockedWorkspaceId,
                (int) $actor->getKey(),
                $documentType === 'payable'
                    ? 'financial.payable.payment_reversed'
                    : 'financial.receivable.payment_reversed',
                $paymentTable,
                $paymentId,
                [
                    'document_id' => $documentId,
                    'original_journal_entry_id' => (int) $payment->journal_entry_id,
                    'reversal_journal_entry_id' => (int) $reversal->getKey(),
                    'amount' => (string) $payment->amount,
                    'currency' => (string) $payment->currency,
                    'reason_length' => mb_strlen($reason),
                    'idempotency_key_hash' => hash('sha256', $idempotencyKey),
                ],
            );

            return (int) $reversal->getKey();
        });
    }

    public function createBalanceItem(int $workspaceId, User $actor, array $data): int
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use ($tenant, $workspace, $actor, $data, $branchScope): int {
            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $kind = (string) $data['kind'];
            $amount = $this->currencyPolicy->normalize(
                (string) $data['amount'],
                (int) $organization->currency_precision,
                (string) $organization->rounding_mode,
            );

            if (! in_array($kind, ['asset', 'liability'], true) || Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages(['kind' => 'نوع و مبلغ دارایی یا بدهی معتبر نیست.']);
            }

            $this->chart->ensure($workspace, $actor);
            $accountId = (int) $data['account_id'];
            $counterId = (int) $data['counter_chart_account_id'];
            $accounts = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', [$accountId, $counterId])
                ->where('is_active', true)
                ->get()
                ->keyBy('id');

            if ($accounts->count() !== 2 || $accountId === $counterId) {
                throw ValidationException::withMessages(['account_id' => 'حساب‌های انتخاب‌شده معتبر نیستند.']);
            }

            $expectedType = $kind === 'asset' ? 'asset' : 'liability';
            if ($accounts[$accountId]->account_type !== $expectedType) {
                throw ValidationException::withMessages(['account_id' => 'نوع حساب با نوع دارایی یا بدهی مطابقت ندارد.']);
            }

            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
            $this->assertFinancialBranchAccess($branchId, $branchScope);
            if ($branchId !== null && ! DB::table('branches')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())->where('id', $branchId)->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['branch_id' => 'شعبه انتخاب‌شده معتبر نیست.']);
            }

            $lines = $kind === 'asset'
                ? [
                    ['chart_account_id' => $accountId, 'side' => 'debit', 'amount' => $amount],
                    ['chart_account_id' => $counterId, 'side' => 'credit', 'amount' => $amount],
                ]
                : [
                    ['chart_account_id' => $counterId, 'side' => 'debit', 'amount' => $amount],
                    ['chart_account_id' => $accountId, 'side' => 'credit', 'amount' => $amount],
                ];

            $idempotencyKey = trim((string) $data['idempotency_key']);
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای ثبت دارایی یا بدهی معتبر نیست.']);
            }
            $balancePayloadHash = hash('sha256', json_encode([
                'kind' => $kind,
                'account_id' => $accountId,
                'counter_chart_account_id' => $counterId,
                'amount' => $amount,
                'name' => trim((string) $data['name']),
                'reference' => (string) ($data['reference'] ?? ''),
                'effective_date' => $data['effective_date'],
                'branch_id' => $branchId,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existingBalanceItem = DB::table('financial_balance_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existingBalanceItem) {
                if (! hash_equals((string) $existingBalanceItem->payload_hash, $balancePayloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای ثبت دارایی یا بدهی متفاوتی استفاده شده است.']);
                }

                return (int) $existingBalanceItem->id;
            }
            $journalId = $this->journals->execute($workspace, $actor, [
                'currency' => $organization->currency,
                'occurred_at' => $data['effective_date'],
                'description' => 'ثبت اولیه '.($kind === 'asset' ? 'دارایی ' : 'بدهی ').trim((string) $data['name']),
                'source_type' => 'balance_item',
                'source_id' => (int) hexdec(substr(hash('sha256', $idempotencyKey), 0, 7)),
                'idempotency_key' => 'financial.balance:'.hash('sha256', $idempotencyKey),
                'branch_id' => $branchId,
                'lines' => $lines,
            ]);

            $balanceId = (int) DB::table('financial_balance_items')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId,
                'account_id' => $accountId,
                'counter_chart_account_id' => $counterId,
                'journal_entry_id' => $journalId,
                'kind' => $kind,
                'name' => trim((string) $data['name']),
                'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                'currency' => $organization->currency,
                'amount' => $amount,
                'effective_date' => $data['effective_date'],
                'status' => 'active',
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $balancePayloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), 'financial.balance_item.created', 'financial_balance_item', $balanceId, [
                'kind' => $kind,
                'amount' => $amount,
                'journal_entry_id' => $journalId,
            ]);

            return $balanceId;
        });
    }

    public function balanceItemsPageData(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $this->chart->ensure($workspace, $actor);

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name, 'currency' => $workspace->organization?->currency, 'timezone' => $workspace->organization?->timezone],
            'canManage' => $this->authorization->canManage($workspace, $tenant, $actor),
            'accounts' => DB::table('financial_chart_accounts')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())->where('is_active', true)
                ->orderBy('code')->get(['id', 'code', 'name', 'account_type']),
            'items' => DB::table('financial_balance_items as items')
                ->join('financial_chart_accounts as accounts', function ($join): void {
                    $join->on('accounts.id', '=', 'items.account_id')
                        ->on('accounts.tenant_id', '=', 'items.tenant_id')
                        ->on('accounts.workspace_id', '=', 'items.workspace_id');
                })
                ->where('items.tenant_id', $tenant->getKey())
                ->where('items.workspace_id', $workspace->getKey())
                ->when($branchScope !== null, fn ($query) => $query->whereIn('items.branch_id', $branchScope))
                ->orderByDesc('items.effective_date')
                ->orderByDesc('items.id')
                ->limit(300)
                ->get([
                    'items.id', 'items.kind', 'items.name', 'items.reference', 'items.amount',
                    'items.currency', 'items.effective_date', 'items.status', 'items.journal_entry_id',
                    'accounts.code as account_code', 'accounts.name as account_name',
                ]),
        ];
    }

    /**
     * A privacy-preserving reconciliation overview for Flame. Individual
     * bank statement rows, descriptions, references, match identities and
     * internal ledger selectors are intentionally not returned.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function assistantBankReconciliationSummary(int $workspaceId, User $actor, array $filters = []): array
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
        $timezone = (string) ($organization->timezone ?: config('app.timezone', 'UTC'));
        $today = CarbonImmutable::now($timezone)->toDateString();

        $from = $this->normalizeAssistantBankDate($filters['from'] ?? null, 'from', $timezone, $today);
        $to = $this->normalizeAssistantBankDate($filters['to'] ?? null, 'to', $timezone, $today);
        if ($from > $to || $to > $today) {
            throw ValidationException::withMessages([
                'to' => 'بازه گزارش تطبیق بانکی باید معتبر باشد و به تاریخ آینده نرسد.',
            ]);
        }

        $fromDate = CarbonImmutable::parse($from, $timezone);
        $toDate = CarbonImmutable::parse($to, $timezone);
        if ($fromDate->diffInDays($toDate) >= 93) {
            throw ValidationException::withMessages([
                'to' => 'بازه گزارش تطبیق بانکی حداکثر ۹۳ روز است.',
            ]);
        }

        $accountsQuery = DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'bank')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope));
        $accountId = isset($filters['account_id']) ? (int) $filters['account_id'] : null;
        if ($accountId !== null) {
            $accountExists = (clone $accountsQuery)->where('id', $accountId)->exists();
            if (! $accountExists) {
                throw new AuthorizationException('You are not authorized to view reconciliation data for this account.');
            }
            $accountsQuery->where('id', $accountId);
        }

        $accountIds = $accountsQuery->orderBy('id')->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $query = DB::table('financial_bank_transactions as transactions')
            ->where('transactions.tenant_id', $tenant->getKey())
            ->where('transactions.workspace_id', $workspace->getKey())
            ->whereIn('transactions.financial_account_id', $accountIds)
            ->where('transactions.transaction_date', '>=', $from)
            ->where('transactions.transaction_date', '<=', $to);

        $statusRows = (clone $query)
            ->select('transactions.status')
            ->selectRaw('COUNT(*) AS transaction_count')
            ->groupBy('transactions.status')
            ->get()
            ->keyBy('status');

        $byStatus = collect(['unmatched', 'matched', 'ignored'])
            ->map(static fn (string $status): array => [
                'status' => $status,
                'count' => (int) ($statusRows->get($status)?->transaction_count ?? 0),
            ])
            ->all();

        $currencyRows = (clone $query)
            ->select(['transactions.currency', 'transactions.amount'])
            ->orderBy('transactions.currency')
            ->orderBy('transactions.id')
            ->get();

        $currencyTotals = [];
        foreach ($currencyRows as $row) {
            $currency = strtoupper((string) $row->currency);
            $currencyTotals[$currency] ??= [
                'currency' => $currency,
                'count' => 0,
                'absolute_amount' => '0.0000',
            ];

            $amount = (string) $row->amount;
            $absoluteAmount = Decimal::compare($amount, '0.0000') < 0
                ? Decimal::subtractSigned('0.0000', $amount)
                : Decimal::add('0.0000', $amount);

            $currencyTotals[$currency]['count']++;
            $currencyTotals[$currency]['absolute_amount'] = Decimal::add(
                $currencyTotals[$currency]['absolute_amount'],
                $absoluteAmount,
            );
        }

        ksort($currencyTotals);
        $byCurrency = array_values($currencyTotals);

        $total = array_sum(array_column($byStatus, 'count'));

        return [
            'from' => $from,
            'to' => $to,
            'timezone' => $timezone,
            'total_transactions' => $total,
            'by_status' => $byStatus,
            'by_currency' => $byCurrency,
        ];
    }

    private function normalizeAssistantBankDate(mixed $value, string $field, string $timezone, string $today): string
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

    /**
     * Close a bank reconciliation period using a statement balance and an exact
     * ledger snapshot. A discrepancy is never silently accepted: it must carry
     * a retained explanation and the resulting snapshot is immutable.
     */
    /**
     * Closed reconciliation snapshots are immutable evidence. Imported rows
     * inside a closed period must not be matched, ignored, restored or allocated
     * afterwards, otherwise the snapshot would no longer describe the source data.
     */
    private function assertBankTransactionPeriodOpen(
        int $tenantId,
        int $workspaceId,
        int $accountId,
        string $transactionDate,
    ): void {
        $closedPeriod = DB::table('financial_bank_reconciliation_runs')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('financial_account_id', $accountId)
            ->whereDate('period_start', '<=', $transactionDate)
            ->whereDate('period_end', '>=', $transactionDate)
            ->exists();

        if ($closedPeriod) {
            throw ValidationException::withMessages([
                'transaction' => 'این تراکنش در یک دوره تطبیق بسته‌شده قرار دارد و دیگر قابل تغییر نیست؛ اصلاح باید در یک دوره باز و با سند جدید انجام شود.',
            ]);
        }
    }

    public function createBankReconciliationRun(
        int $workspaceId,
        User $actor,
        array $data,
    ): int {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $organization = $this->organization(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        );

        $accountId = (int) ($data['financial_account_id'] ?? 0);
        $periodStart = (string) ($data['period_start'] ?? '');
        $periodEnd = (string) ($data['period_end'] ?? '');
        $requestKey = trim((string) ($data['idempotency_key'] ?? ''));
        $reasonInput = $data['discrepancy_reason'] ?? null;

        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $requestKey) !== 1
            || ! is_string($reasonInput) && $reasonInput !== null) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'کلید تطبیق دوره معتبر نیست.',
            ]);
        }

        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $periodStart);
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $periodEnd);
        } catch (\Throwable) {
            $start = false;
            $end = false;
        }

        if (! $start || ! $end
            || $start->format('Y-m-d') !== $periodStart
            || $end->format('Y-m-d') !== $periodEnd
            || $end->lessThan($start)
            || $start->diffInDays($end) > 365) {
            throw ValidationException::withMessages([
                'period_end' => 'بازه تطبیق باید معتبر، معکوس‌نشده و حداکثر ۳۶۶ روز باشد.',
            ]);
        }

        $statementOpeningInput = $data['opening_statement_balance'] ?? null;
        $statementClosingInput = $data['closing_statement_balance'] ?? null;
        if ((! is_string($statementOpeningInput) && ! is_int($statementOpeningInput))
            || (! is_string($statementClosingInput) && ! is_int($statementClosingInput))) {
            throw ValidationException::withMessages([
                'opening_statement_balance' => 'مانده‌های صورت‌حساب باید به‌صورت رشته عددی معتبر ارسال شوند.',
            ]);
        }

        $openingRaw = trim((string) $statementOpeningInput);
        $closingRaw = trim((string) $statementClosingInput);
        if (preg_match('/^-?\d+(?:\.\d{1,4})?$/D', $openingRaw) !== 1
            || preg_match('/^-?\d+(?:\.\d{1,4})?$/D', $closingRaw) !== 1) {
            throw ValidationException::withMessages([
                'opening_statement_balance' => 'مانده‌های صورت‌حساب باید حداکثر چهار رقم اعشار داشته باشند.',
            ]);
        }

        $reason = trim((string) ($reasonInput ?? ''));
        if ($reason !== '' && (mb_strlen($reason) < 10 || mb_strlen($reason) > 1000)) {
            throw ValidationException::withMessages([
                'discrepancy_reason' => 'شرح مغایرت باید بین ۱۰ تا ۱۰۰۰ نویسه باشد.',
            ]);
        }

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $actor,
            $branchScope,
            $organization,
            $accountId,
            $periodStart,
            $periodEnd,
            $requestKey,
            $openingRaw,
            $closingRaw,
            $reason,
        ): int {
            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $accountId)
                ->where('type', 'bank')
                ->where('is_active', true)
                ->lockForUpdate()
                ->first(['id', 'branch_id', 'currency']);

            if (! $account) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب بانکی فعال و متعلق به همین Workspace انتخاب کنید.',
                ]);
            }

            $this->assertFinancialBranchAccess(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );

            $currency = strtoupper((string) $account->currency);
            $openingBalance = $this->normalizeAmount($openingRaw, $currency, $organization);
            $closingBalance = $this->normalizeAmount($closingRaw, $currency, $organization);

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => (int) $actor->getKey(),
                'financial_account_id' => $accountId,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'currency' => $currency,
                'opening_statement_balance' => $openingBalance,
                'closing_statement_balance' => $closingBalance,
                'discrepancy_reason' => $reason !== '' ? $reason : null,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('financial_bank_reconciliation_runs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $requestKey)
                ->first(['id', 'payload_hash']);

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای دوره یا مانده متفاوتی استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            $overlappingRun = DB::table('financial_bank_reconciliation_runs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('financial_account_id', $accountId)
                ->whereDate('period_start', '<=', $periodEnd)
                ->whereDate('period_end', '>=', $periodStart)
                ->exists();

            if ($overlappingRun) {
                throw ValidationException::withMessages([
                    'period_start' => 'این بازه با یک دوره تطبیق بسته‌شده هم‌پوشانی دارد؛ برای جلوگیری از دو بار شمردن گردش بانکی، بازه بدون هم‌پوشانی انتخاب کنید.',
                ]);
            }

            $transactionRows = DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('financial_account_id', $accountId)
                ->whereBetween('transaction_date', [$periodStart, $periodEnd])
                ->orderBy('id')
                ->lockForUpdate()
                ->cursor();

            $statementMovement = '0.0000';
            $transactionCount = 0;
            $matchedCount = 0;
            $unmatchedCount = 0;
            $ignoredCount = 0;

            foreach ($transactionRows as $transaction) {
                $statementMovement = Decimal::add($statementMovement, (string) $transaction->amount);
                $transactionCount++;

                if ($transaction->status === 'matched') {
                    $matchedCount++;
                } elseif ($transaction->status === 'ignored') {
                    $ignoredCount++;
                } else {
                    $unmatchedCount++;
                }
            }

            $calculatedStatementBalance = Decimal::add($openingBalance, $statementMovement);
            $statementDifference = $this->signedDecimalDifference(
                $closingBalance,
                $calculatedStatementBalance,
            );

            $ledgerBalance = $this->bankLedgerBalanceAsOf(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $accountId,
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
                $periodEnd,
                (string) $organization->timezone,
            );
            $ledgerDifference = $this->signedDecimalDifference($closingBalance, $ledgerBalance);

            $hasDiscrepancy = Decimal::compare($statementDifference, '0') !== 0
                || Decimal::compare($ledgerDifference, '0') !== 0
                || $unmatchedCount > 0
                || $ignoredCount > 0;

            if ($hasDiscrepancy && mb_strlen($reason) < 10) {
                throw ValidationException::withMessages([
                    'discrepancy_reason' => 'برای اختلاف مانده، تراکنش تطبیق‌نیافته یا تراکنش نادیده‌گرفته‌شده، ثبت توضیح ۱۰ تا ۱۰۰۰ نویسه‌ای الزامی است.',
                ]);
            }

            $status = $hasDiscrepancy ? 'closed_with_discrepancy' : 'closed_balanced';
            $runId = (int) DB::table('financial_bank_reconciliation_runs')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'financial_account_id' => $accountId,
                'branch_id' => $account->branch_id,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'currency' => $currency,
                'opening_statement_balance' => $openingBalance,
                'statement_movement' => $statementMovement,
                'calculated_statement_balance' => $calculatedStatementBalance,
                'closing_statement_balance' => $closingBalance,
                'statement_difference' => $statementDifference,
                'ledger_balance' => $ledgerBalance,
                'ledger_difference' => $ledgerDifference,
                'transaction_count' => $transactionCount,
                'matched_count' => $matchedCount,
                'unmatched_count' => $unmatchedCount,
                'ignored_count' => $ignoredCount,
                'status' => $status,
                'discrepancy_reason' => $reason !== '' ? $reason : null,
                'payload_hash' => $payloadHash,
                'idempotency_key' => $requestKey,
                'created_by' => $actor->getKey(),
                'closed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.bank.reconciliation_closed',
                'financial_bank_reconciliation_run',
                $runId,
                [
                    'financial_account_id' => $accountId,
                    'branch_id' => $account->branch_id === null ? null : (int) $account->branch_id,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'currency' => $currency,
                    'statement_difference' => $statementDifference,
                    'ledger_difference' => $ledgerDifference,
                    'transaction_count' => $transactionCount,
                    'unmatched_count' => $unmatchedCount,
                    'ignored_count' => $ignoredCount,
                    'status' => $status,
                    'has_discrepancy_reason' => $reason !== '',
                ],
            );

            return $runId;
        });
    }

    private function signedDecimalDifference(string $left, string $right): string
    {
        if (Decimal::compare($left, $right) >= 0) {
            return Decimal::subtract($left, $right);
        }

        return '-'.Decimal::subtract($right, $left);
    }

    /**
     * Restrict movement snapshots to the same date, branch and account scope
     * as the ledger query before materializing their exact decimal amounts.
     *
     * @param  list<int>|null  $branchScope
     * @return Collection<int,object>
     */
    /**
     * Build cash and bank balances from the immutable journal/payment evidence.
     * Raw source amounts are folded in PHP with Decimal so SQLite cannot introduce
     * binary floating-point residue through SQL SUM(decimal_column).
     *
     * @param  list<int>|null  $branchScope
     * @return Collection<int,array{accountId:int,name:string,currency:string,balance:string}>
     */
    private function analyticsBankBalances(
        int $tenantId,
        int $workspaceId,
        ?array $branchScope,
        string $timezone,
    ): Collection {
        $cutoff = CarbonImmutable::now($timezone)
            ->utc()
            ->toDateTimeString();

        $payableMovementRows = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id', 'currency', 'account_currency', 'amount', 'base_amount', 'account_amount')
            ->unionAll(
                DB::table('financial_payable_payments')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereNotNull('reversal_journal_entry_id')
                    ->select('tenant_id', 'workspace_id')
                    ->selectRaw('reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('financial_account_id', 'currency', 'account_currency', 'amount', 'base_amount', 'account_amount'),
            );

        $payableMovements = $this->bankAccountMovementMap(
            $this->scopedWorkspaceBankAccountMovementRows(
                $payableMovementRows,
                $tenantId,
                $workspaceId,
                $branchScope,
                $cutoff,
            ),
        );

        $receivableMovementRows = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id', 'currency', 'account_currency', 'amount', 'base_amount', 'account_amount')
            ->unionAll(
                DB::table('financial_receivable_payments')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereNotNull('reversal_journal_entry_id')
                    ->select('tenant_id', 'workspace_id')
                    ->selectRaw('reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('financial_account_id', 'currency', 'account_currency', 'amount', 'base_amount', 'account_amount'),
            );

        $receivableMovements = $this->bankAccountMovementMap(
            $this->scopedWorkspaceBankAccountMovementRows(
                $receivableMovementRows,
                $tenantId,
                $workspaceId,
                $branchScope,
                $cutoff,
            ),
        );

        $creditRefundMovementRows = DB::table('financial_receivable_credit_note_refunds')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id', 'currency', 'account_currency', 'amount')
            ->selectRaw('refund_base_amount AS base_amount')
            ->selectRaw('NULL AS account_amount')
            ->unionAll(
                DB::table('financial_receivable_credit_note_refund_reversals as reversals')
                    ->join('financial_receivable_credit_note_refunds as refunds', function ($join): void {
                        $join->on('refunds.id', '=', 'reversals.refund_id')
                            ->on('refunds.tenant_id', '=', 'reversals.tenant_id')
                            ->on('refunds.workspace_id', '=', 'reversals.workspace_id');
                    })
                    ->where('reversals.tenant_id', $tenantId)
                    ->where('reversals.workspace_id', $workspaceId)
                    ->select('refunds.tenant_id', 'refunds.workspace_id')
                    ->selectRaw('reversals.reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('refunds.financial_account_id', 'refunds.currency', 'refunds.account_currency', 'refunds.amount')
                    ->selectRaw('refunds.refund_base_amount AS base_amount')
                    ->selectRaw('NULL AS account_amount'),
            );

        $creditRefundMovements = $this->bankAccountMovementMap(
            $this->scopedWorkspaceBankAccountMovementRows(
                $creditRefundMovementRows,
                $tenantId,
                $workspaceId,
                $branchScope,
                $cutoff,
            ),
        );

        $immediateCreditNoteRefundRows = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereNotNull('financial_account_id')
            ->where('refund_amount', '>', '0')
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id', 'currency')
            ->selectRaw('refund_account_currency AS account_currency')
            ->selectRaw('refund_amount AS amount')
            ->selectRaw('refund_base_amount AS base_amount')
            ->selectRaw('NULL AS account_amount')
            ->unionAll(
                DB::table('financial_receivable_credit_note_reversals as reversals')
                    ->join('financial_receivable_credit_notes as notes', function ($join): void {
                        $join->on('notes.id', '=', 'reversals.credit_note_id')
                            ->on('notes.tenant_id', '=', 'reversals.tenant_id')
                            ->on('notes.workspace_id', '=', 'reversals.workspace_id');
                    })
                    ->where('reversals.tenant_id', $tenantId)
                    ->where('reversals.workspace_id', $workspaceId)
                    ->whereNotNull('notes.financial_account_id')
                    ->where('notes.refund_amount', '>', '0')
                    ->select('notes.tenant_id', 'notes.workspace_id')
                    ->selectRaw('reversals.reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('notes.financial_account_id', 'notes.currency')
                    ->selectRaw('notes.refund_account_currency AS account_currency')
                    ->selectRaw('notes.refund_amount AS amount')
                    ->selectRaw('notes.refund_base_amount AS base_amount')
                    ->selectRaw('NULL AS account_amount'),
            );

        $immediateCreditNoteRefundMovements = $this->bankAccountMovementMap(
            $this->scopedWorkspaceBankAccountMovementRows(
                $immediateCreditNoteRefundRows,
                $tenantId,
                $workspaceId,
                $branchScope,
                $cutoff,
            ),
        );

        $purchaseReturnRefundRows = DB::table('financial_purchase_return_refunds')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id', 'currency', 'account_currency', 'amount', 'base_amount')
            ->selectRaw('NULL AS account_amount')
            ->unionAll(
                DB::table('financial_purchase_return_refund_reversals as reversals')
                    ->join('financial_purchase_return_refunds as refunds', function ($join): void {
                        $join->on('refunds.id', '=', 'reversals.refund_id')
                            ->on('refunds.tenant_id', '=', 'reversals.tenant_id')
                            ->on('refunds.workspace_id', '=', 'reversals.workspace_id');
                    })
                    ->where('reversals.tenant_id', $tenantId)
                    ->where('reversals.workspace_id', $workspaceId)
                    ->select('refunds.tenant_id', 'refunds.workspace_id')
                    ->selectRaw('reversals.reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('refunds.financial_account_id', 'refunds.currency', 'refunds.account_currency', 'refunds.amount', 'refunds.base_amount')
                    ->selectRaw('NULL AS account_amount'),
            );

        $purchaseReturnRefundMovements = $this->bankAccountMovementMap(
            $this->scopedWorkspaceBankAccountMovementRows(
                $purchaseReturnRefundRows,
                $tenantId,
                $workspaceId,
                $branchScope,
                $cutoff,
            ),
        );

        $ledgerLines = DB::table('ledger_lines as lines')
            ->join('financial_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'lines.financial_account_id')
                    ->on('accounts.tenant_id', '=', 'lines.tenant_id')
                    ->on('accounts.workspace_id', '=', 'lines.workspace_id');
            })
            ->join('ledger_entries as entries', function ($join): void {
                $join->on('entries.id', '=', 'lines.ledger_entry_id')
                    ->on('entries.tenant_id', '=', 'lines.tenant_id')
                    ->on('entries.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('lines.tenant_id', $tenantId)
            ->where('lines.workspace_id', $workspaceId)
            ->where('entries.occurred_at', '<=', $cutoff)
            ->whereIn('accounts.type', ['cash', 'bank'])
            ->where('accounts.is_active', true)
            ->when($branchScope !== null, fn ($query) => $query->whereIn('accounts.branch_id', $branchScope))
            ->select(
                'accounts.id',
                'accounts.name',
                'accounts.currency',
                'lines.side',
                'lines.ledger_entry_id',
                'lines.financial_account_id',
                'lines.amount',
            )
            ->orderBy('accounts.name')
            ->orderBy('lines.ledger_entry_id')
            ->get();

        return $ledgerLines
            ->groupBy('id')
            ->map(function ($entries) use (
                $payableMovements,
                $receivableMovements,
                $creditRefundMovements,
                $immediateCreditNoteRefundMovements,
                $purchaseReturnRefundMovements,
            ): array {
                $account = $entries->first();
                $balance = '0.0000';

                // A journal can contain multiple bank-account lines. A movement
                // source represents the whole journal/account cash leg, so apply
                // that exact source amount once per key, never once per line.
                $journalGroups = $entries->groupBy(
                    static fn (object $entry): string => (int) $entry->ledger_entry_id.':'.(int) $entry->financial_account_id,
                );

                foreach ($journalGroups as $key => $journalLines) {
                    $ledgerMovement = '0.0000';
                    foreach ($journalLines as $line) {
                        $ledgerMovement = $line->side === 'debit'
                            ? Decimal::add($ledgerMovement, (string) $line->amount)
                            : Decimal::subtractSigned($ledgerMovement, (string) $line->amount);
                    }

                    $sourceAmount = $payableMovements[$key]
                        ?? $receivableMovements[$key]
                        ?? $creditRefundMovements[$key]
                        ?? $immediateCreditNoteRefundMovements[$key]
                        ?? $purchaseReturnRefundMovements[$key]
                        ?? null;

                    $movement = $sourceAmount === null ? $ledgerMovement : (
                        Decimal::compare($ledgerMovement, '0') < 0
                            ? '-'.$sourceAmount
                            : $sourceAmount
                    );
                    $balance = Decimal::add($balance, $movement);
                }

                return [
                    'accountId' => (int) $account->id,
                    'name' => $account->name,
                    'currency' => $account->currency,
                    'balance' => $balance,
                ];
            })
            ->values();
    }

    /**
     * Apply the tenant, Workspace, account, date and branch boundaries to
     * analytics movement rows before folding their exact decimal amounts.
     *
     * @param  list<int>|null  $branchScope
     * @return LazyCollection<int,object>
     */
    private function scopedWorkspaceBankAccountMovementRows(
        Builder $movementRows,
        int $tenantId,
        int $workspaceId,
        ?array $branchScope,
        string $cutoff,
    ): LazyCollection {
        // Keep the source reader independent of ledger-line joins. Matching
        // is performed later by the exact journal/account key, avoiding an
        // accidental drop when a source row's account mapping is being repaired.
        return DB::query()
            ->fromSub($movementRows, 'movement_rows')
            ->join('ledger_entries as movement_entries', function ($join): void {
                $join->on('movement_entries.tenant_id', '=', 'movement_rows.tenant_id')
                    ->on('movement_entries.workspace_id', '=', 'movement_rows.workspace_id')
                    ->on('movement_entries.id', '=', 'movement_rows.journal_entry_id');
            })
            ->where('movement_rows.tenant_id', $tenantId)
            ->where('movement_rows.workspace_id', $workspaceId)
            ->where('movement_entries.occurred_at', '<=', $cutoff)
            ->when(
                $branchScope !== null,
                fn ($query) => $query->whereIn('movement_entries.branch_id', $branchScope),
            )
            // ledger_entries has overlapping names such as amount and currency.
            // Keep only the immutable source payload so the join cannot shadow
            // the payment/refund amount or account-currency metadata.
            ->select([
                'movement_rows.tenant_id',
                'movement_rows.workspace_id',
                'movement_rows.journal_entry_id',
                'movement_rows.financial_account_id',
                'movement_rows.currency',
                'movement_rows.account_currency',
                'movement_rows.amount',
                'movement_rows.base_amount',
                'movement_rows.account_amount',
            ])
            ->orderBy('movement_rows.journal_entry_id')
            ->orderBy('movement_rows.financial_account_id')
            ->cursor();
    }

    private function scopedBankAccountMovementRows(
        Builder $movementRows,
        int $tenantId,
        int $workspaceId,
        int $accountId,
        ?int $accountBranchId,
        ?array $branchScope,
        string $cutoff,
    ): Collection {
        return DB::query()
            ->fromSub($movementRows, 'movement_rows')
            ->join('ledger_entries as movement_entries', function ($join): void {
                $join->on('movement_entries.tenant_id', '=', 'movement_rows.tenant_id')
                    ->on('movement_entries.workspace_id', '=', 'movement_rows.workspace_id')
                    ->on('movement_entries.id', '=', 'movement_rows.journal_entry_id');
            })
            ->where('movement_rows.tenant_id', $tenantId)
            ->where('movement_rows.workspace_id', $workspaceId)
            ->where('movement_rows.financial_account_id', $accountId)
            ->where('movement_entries.occurred_at', '<', $cutoff)
            ->when(
                $branchScope !== null,
                fn ($query) => $query->whereIn('movement_entries.branch_id', $branchScope),
            )
            ->when(
                $accountBranchId !== null,
                fn ($query) => $query->where('movement_entries.branch_id', $accountBranchId),
            )
            ->orderBy('movement_rows.journal_entry_id')
            ->get([
                'movement_rows.journal_entry_id',
                'movement_rows.financial_account_id',
                'movement_rows.currency',
                'movement_rows.account_currency',
                'movement_rows.amount',
                'movement_rows.base_amount',
                'movement_rows.account_amount',
            ]);
    }

    /**
     * Fold account-currency movement snapshots by journal/account key. Every
     * source amount is read from its original decimal column before arithmetic;
     * SQLite must never be allowed to aggregate these values as floating point.
     *
     * @param  iterable<object>  $rows
     * @return array<string,string>
     */
    private function bankAccountMovementMap(iterable $rows): array
    {
        $movements = [];

        foreach ($rows as $row) {
            $journalEntryId = (int) $row->journal_entry_id;
            $financialAccountId = (int) $row->financial_account_id;
            if ($journalEntryId < 1 || $financialAccountId < 1) {
                continue;
            }

            $documentCurrency = strtoupper((string) $row->currency);
            $accountCurrency = strtoupper((string) ($row->account_currency ?? $documentCurrency));
            // Prefer the persisted amount in the account's own currency.
            // Older payment rows have no account_amount; retain the historical
            // conversion fallback for those rows.
            $sourceAmount = $row->account_amount
                ?? ($documentCurrency === $accountCurrency ? $row->amount : $row->base_amount);

            if ($sourceAmount === null) {
                continue;
            }

            $key = $journalEntryId.':'.$financialAccountId;
            $movements[$key] = Decimal::add(
                $movements[$key] ?? '0.0000',
                (string) $sourceAmount,
            );
        }

        return $movements;
    }

    /**
     * Calculate the bank-account ledger balance in the account's own currency.
     * Advanced AP/AR payment rows retain the actual account-currency amount;
     * their journal lines are base-currency amounts and must not be substituted
     * when account and document currencies differ.
     *
     * @param  list<int>|null  $branchScope
     */
    private function bankLedgerBalanceAsOf(
        int $tenantId,
        int $workspaceId,
        int $accountId,
        ?int $accountBranchId,
        ?array $branchScope,
        string $date,
        string $timezone,
    ): string {
        $cutoff = CarbonImmutable::parse($date, $timezone)
            ->addDay()
            ->startOfDay()
            ->utc()
            ->toDateTimeString();

        $payableMovementRows = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id', 'currency', 'account_currency', 'amount', 'base_amount', 'account_amount')
            ->unionAll(
                DB::table('financial_payable_payments')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereNotNull('reversal_journal_entry_id')
                    ->select('tenant_id', 'workspace_id')
                    ->selectRaw('reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('financial_account_id', 'currency', 'account_currency', 'amount', 'base_amount', 'account_amount'),
            );

        $payableAccountMovements = $this->bankAccountMovementMap(
            $this->scopedBankAccountMovementRows(
                $payableMovementRows,
                $tenantId,
                $workspaceId,
                $accountId,
                $accountBranchId,
                $branchScope,
                $cutoff,
            ),
        );

        $receivableMovementRows = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id', 'currency', 'account_currency', 'amount', 'base_amount', 'account_amount')
            ->unionAll(
                DB::table('financial_receivable_payments')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->whereNotNull('reversal_journal_entry_id')
                    ->select('tenant_id', 'workspace_id')
                    ->selectRaw('reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('financial_account_id', 'currency', 'account_currency', 'amount', 'base_amount', 'account_amount'),
            );

        $receivableAccountMovements = $this->bankAccountMovementMap(
            $this->scopedBankAccountMovementRows(
                $receivableMovementRows,
                $tenantId,
                $workspaceId,
                $accountId,
                $accountBranchId,
                $branchScope,
                $cutoff,
            ),
        );

        $creditRefundMovementRows = DB::table('financial_receivable_credit_note_refunds')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id', 'currency', 'account_currency', 'amount')
            ->selectRaw('refund_base_amount AS base_amount')
            ->selectRaw('NULL AS account_amount')
            ->unionAll(
                DB::table('financial_receivable_credit_note_refund_reversals as reversals')
                    ->join('financial_receivable_credit_note_refunds as refunds', function ($join): void {
                        $join->on('refunds.id', '=', 'reversals.refund_id')
                            ->on('refunds.tenant_id', '=', 'reversals.tenant_id')
                            ->on('refunds.workspace_id', '=', 'reversals.workspace_id');
                    })
                    ->where('reversals.tenant_id', $tenantId)
                    ->where('reversals.workspace_id', $workspaceId)
                    ->select('refunds.tenant_id', 'refunds.workspace_id')
                    ->selectRaw('reversals.reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('refunds.financial_account_id', 'refunds.currency', 'refunds.account_currency', 'refunds.amount')
                    ->selectRaw('refunds.refund_base_amount AS base_amount')
                    ->selectRaw('NULL AS account_amount'),
            );

        $creditRefundAccountMovements = $this->bankAccountMovementMap(
            $this->scopedBankAccountMovementRows(
                $creditRefundMovementRows,
                $tenantId,
                $workspaceId,
                $accountId,
                $accountBranchId,
                $branchScope,
                $cutoff,
            ),
        );

        $immediateCreditNoteRefundRows = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereNotNull('financial_account_id')
            ->where('refund_amount', '>', '0')
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id', 'currency')
            ->selectRaw('refund_account_currency AS account_currency')
            ->selectRaw('refund_amount AS amount')
            ->selectRaw('refund_base_amount AS base_amount')
            ->selectRaw('NULL AS account_amount')
            ->unionAll(
                DB::table('financial_receivable_credit_note_reversals as reversals')
                    ->join('financial_receivable_credit_notes as notes', function ($join): void {
                        $join->on('notes.id', '=', 'reversals.credit_note_id')
                            ->on('notes.tenant_id', '=', 'reversals.tenant_id')
                            ->on('notes.workspace_id', '=', 'reversals.workspace_id');
                    })
                    ->where('reversals.tenant_id', $tenantId)
                    ->where('reversals.workspace_id', $workspaceId)
                    ->whereNotNull('notes.financial_account_id')
                    ->where('notes.refund_amount', '>', '0')
                    ->select('notes.tenant_id', 'notes.workspace_id')
                    ->selectRaw('reversals.reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('notes.financial_account_id', 'notes.currency')
                    ->selectRaw('notes.refund_account_currency AS account_currency')
                    ->selectRaw('notes.refund_amount AS amount')
                    ->selectRaw('notes.refund_base_amount AS base_amount')
                    ->selectRaw('NULL AS account_amount'),
            );

        $immediateCreditNoteRefundAccountMovements = $this->bankAccountMovementMap(
            $this->scopedBankAccountMovementRows(
                $immediateCreditNoteRefundRows,
                $tenantId,
                $workspaceId,
                $accountId,
                $accountBranchId,
                $branchScope,
                $cutoff,
            ),
        );

        $purchaseReturnRefundRows = DB::table('financial_purchase_return_refunds')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id', 'currency', 'account_currency', 'amount', 'base_amount')
            ->selectRaw('NULL AS account_amount')
            ->unionAll(
                DB::table('financial_purchase_return_refund_reversals as reversals')
                    ->join('financial_purchase_return_refunds as refunds', function ($join): void {
                        $join->on('refunds.id', '=', 'reversals.refund_id')
                            ->on('refunds.tenant_id', '=', 'reversals.tenant_id')
                            ->on('refunds.workspace_id', '=', 'reversals.workspace_id');
                    })
                    ->where('reversals.tenant_id', $tenantId)
                    ->where('reversals.workspace_id', $workspaceId)
                    ->select('refunds.tenant_id', 'refunds.workspace_id')
                    ->selectRaw('reversals.reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('refunds.financial_account_id', 'refunds.currency', 'refunds.account_currency', 'refunds.amount', 'refunds.base_amount')
                    ->selectRaw('NULL AS account_amount'),
            );

        $purchaseReturnRefundAccountMovements = $this->bankAccountMovementMap(
            $this->scopedBankAccountMovementRows(
                $purchaseReturnRefundRows,
                $tenantId,
                $workspaceId,
                $accountId,
                $accountBranchId,
                $branchScope,
                $cutoff,
            ),
        );

        $query = DB::table('ledger_lines as lines')
            ->join('ledger_entries as entries', function ($join): void {
                $join->on('entries.id', '=', 'lines.ledger_entry_id')
                    ->on('entries.tenant_id', '=', 'lines.tenant_id')
                    ->on('entries.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('lines.tenant_id', $tenantId)
            ->where('lines.workspace_id', $workspaceId)
            ->where('lines.financial_account_id', $accountId)
            ->where('entries.occurred_at', '<', $cutoff)
            ->when(
                $branchScope !== null,
                fn ($builder) => $builder->whereIn('entries.branch_id', $branchScope),
            )
            ->when(
                $accountBranchId !== null,
                fn ($builder) => $builder->where('entries.branch_id', $accountBranchId),
            )
            ->select([
                'lines.id as line_id',
                'lines.ledger_entry_id',
                'lines.financial_account_id',
                'lines.side',
                'lines.amount',
            ])
            ->orderBy('lines.id');

        $balance = '0.0000';
        $query->chunkById(500, function ($lines) use (
            &$balance,
            $payableAccountMovements,
            $receivableAccountMovements,
            $creditRefundAccountMovements,
            $immediateCreditNoteRefundAccountMovements,
            $purchaseReturnRefundAccountMovements,
        ): void {
            foreach ($lines as $line) {
                $movementKey = (int) $line->ledger_entry_id.':'.(int) $line->financial_account_id;
                $amount = $payableAccountMovements[$movementKey]
                    ?? $receivableAccountMovements[$movementKey]
                    ?? $creditRefundAccountMovements[$movementKey]
                    ?? $immediateCreditNoteRefundAccountMovements[$movementKey]
                    ?? $purchaseReturnRefundAccountMovements[$movementKey]
                    ?? (string) $line->amount;

                $balance = $line->side === 'debit'
                    ? Decimal::add($balance, (string) $amount)
                    : Decimal::subtractSigned($balance, (string) $amount);
            }
        }, 'lines.id', 'line_id');

        return $balance;
    }

    public function bankPageData(int $workspaceId, User $actor, array $filters = []): array
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $accounts = DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'bank')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->orderBy('name')
            ->get(['id', 'name', 'currency', 'is_active', 'branch_id']);
        $accessibleAccountIds = $accounts->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $organization = $this->organization(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        );

        $transactions = DB::table('financial_bank_transactions as transactions')
            ->join('financial_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'transactions.financial_account_id')
                    ->on('accounts.tenant_id', '=', 'transactions.tenant_id')
                    ->on('accounts.workspace_id', '=', 'transactions.workspace_id');
            })
            ->leftJoin('ledger_entries as journals', function ($join): void {
                $join->on('journals.id', '=', 'transactions.matched_ledger_entry_id')
                    ->on('journals.tenant_id', '=', 'transactions.tenant_id')
                    ->on('journals.workspace_id', '=', 'transactions.workspace_id');
            })
            ->leftJoin('financial_bank_cheque_reconciliations as cheque_matches', function ($join): void {
                $join->on('cheque_matches.bank_transaction_id', '=', 'transactions.id')
                    ->on('cheque_matches.tenant_id', '=', 'transactions.tenant_id')
                    ->on('cheque_matches.workspace_id', '=', 'transactions.workspace_id');
            })
            ->leftJoin('financial_cheques as matched_cheques', function ($join): void {
                $join->on('matched_cheques.id', '=', 'cheque_matches.cheque_id')
                    ->on('matched_cheques.tenant_id', '=', 'cheque_matches.tenant_id')
                    ->on('matched_cheques.workspace_id', '=', 'cheque_matches.workspace_id');
            })
            ->where('transactions.tenant_id', $tenant->getKey())
            ->where('transactions.workspace_id', $workspace->getKey())
            ->whereIn('transactions.financial_account_id', $accessibleAccountIds)
            ->when(! empty($filters['account_id']), fn ($query) => $query->where('transactions.financial_account_id', (int) $filters['account_id']))
            ->when(! empty($filters['status']), fn ($query) => $query->where('transactions.status', $filters['status']))
            ->orderByDesc('transactions.transaction_date')
            ->orderByDesc('transactions.id')
            ->select([
                'transactions.id', 'transactions.financial_account_id', 'accounts.name as account_name',
                'accounts.branch_id as account_branch_id',
                'transactions.transaction_date', 'transactions.amount', 'transactions.currency',
                'transactions.description', 'transactions.external_reference', 'transactions.status',
                'transactions.matched_ledger_entry_id', 'transactions.matched_by',
                'transactions.last_ignored_by', 'transactions.last_ignored_at', 'transactions.last_ignore_reason',
                'matched_cheques.cheque_number as matched_cheque_number',
                'cheque_matches.allocation_count as matched_cheque_allocation_count',
            ])
            ->selectSub(
                DB::table('financial_bank_transaction_allocations as allocations')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('allocations.tenant_id', 'transactions.tenant_id')
                    ->whereColumn('allocations.workspace_id', 'transactions.workspace_id')
                    ->whereColumn('allocations.bank_transaction_id', 'transactions.id'),
                'matched_allocation_count',
            )
            ->paginate(50)
            ->withQueryString();

        // Only load settled cheques referenced by the 50 current bank rows.
        // Querying every cleared cheque in a large Workspace on each page
        // would make this view's memory and query cost grow without bound.
        $references = collect($transactions->items())
            ->pluck('external_reference')
            ->filter(static fn ($reference): bool => is_string($reference) && trim($reference) !== '')
            ->map(static fn (string $reference): string => trim($reference))
            ->unique()
            ->values()
            ->all();

        $settledCheques = $references === []
            ? collect()
            : DB::table('financial_cheques as cheques')
                ->where('cheques.tenant_id', $tenant->getKey())
                ->where('cheques.workspace_id', $workspace->getKey())
                ->whereIn('cheques.financial_account_id', $accessibleAccountIds)
                ->whereIn('cheques.cheque_number', $references)
                ->when($branchScope !== null, fn ($query) => $query->whereIn('cheques.branch_id', $branchScope))
                ->where('cheques.status', 'cleared')
                ->whereExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('financial_cheque_events as events')
                        ->whereColumn('events.cheque_id', 'cheques.id')
                        ->whereColumn('events.tenant_id', 'cheques.tenant_id')
                        ->whereColumn('events.workspace_id', 'cheques.workspace_id')
                        ->where('events.event_key', 'settled');
                })
                ->get([
                    'cheques.id',
                    'cheques.cheque_number',
                    'cheques.direction',
                    'cheques.amount',
                    'cheques.currency',
                    'cheques.exchange_rate',
                    'cheques.financial_account_id',
                    'cheques.branch_id',
                    'cheques.settlement_revision',
                ])
                ->groupBy('cheque_number');

        // Third-currency bank accounts must be matched from the immutable
        // account-side amount saved on the settlement payment.
        $chequesOnPage = $settledCheques->flatten(1);
        $chequeIdsOnPage = $chequesOnPage->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
        $settlementAllocations = $chequeIdsOnPage === []
            ? collect()
            : DB::table('financial_cheque_settlement_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('cheque_id', $chequeIdsOnPage)
                ->orderBy('cheque_id')
                ->orderBy('id')
                ->get(['cheque_id', 'settlement_sequence', 'direction', 'payment_id', 'amount', 'currency']);
        $incomingPaymentIds = $settlementAllocations
            ->where('direction', 'incoming')->pluck('payment_id')
            ->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        $outgoingPaymentIds = $settlementAllocations
            ->where('direction', 'outgoing')->pluck('payment_id')
            ->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        $incomingPayments = $incomingPaymentIds === []
            ? collect()
            : DB::table('financial_receivable_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $incomingPaymentIds)
                ->get(['id', 'financial_account_id', 'amount', 'currency', 'account_currency', 'account_amount', 'reversed_at'])
                ->keyBy('id');
        $outgoingPayments = $outgoingPaymentIds === []
            ? collect()
            : DB::table('financial_payable_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $outgoingPaymentIds)
                ->get(['id', 'financial_account_id', 'amount', 'currency', 'account_currency', 'account_amount', 'reversed_at'])
                ->keyBy('id');
        $settlementSnapshots = collect();

        foreach ($chequesOnPage as $chequeOnPage) {
            $currentAllocations = $settlementAllocations
                ->filter(static fn (object $allocation): bool => (int) $allocation->cheque_id === (int) $chequeOnPage->id
                    && (int) $allocation->settlement_sequence === (int) ($chequeOnPage->settlement_revision ?? 0))
                ->values();

            if ($currentAllocations->isEmpty()) {
                continue;
            }

            $snapshot = [
                'valid' => true,
                'financialAccountId' => null,
                'accountCurrency' => null,
                'currency' => null,
                'documentAmount' => '0.0000',
                'accountAmount' => '0.0000',
            ];

            foreach ($currentAllocations as $allocation) {
                $direction = (string) $allocation->direction;
                $payment = $direction === 'incoming'
                    ? $incomingPayments->get((int) $allocation->payment_id)
                    : ($direction === 'outgoing'
                        ? $outgoingPayments->get((int) $allocation->payment_id)
                        : null);

                if (
                    $direction !== (string) $chequeOnPage->direction
                    || ! $payment
                    || $payment->reversed_at !== null
                    || (int) $payment->financial_account_id !== (int) $chequeOnPage->financial_account_id
                    || strtoupper((string) $allocation->currency) !== strtoupper((string) $chequeOnPage->currency)
                    || strtoupper((string) $payment->currency) !== strtoupper((string) $allocation->currency)
                    || Decimal::compare((string) $payment->amount, (string) $allocation->amount) !== 0
                    || Decimal::compare((string) $allocation->amount, '0') <= 0
                ) {
                    $snapshot['valid'] = false;

                    continue;
                }

                $paymentCurrency = strtoupper((string) $payment->currency);
                $accountCurrency = strtoupper((string) ($payment->account_currency ?? $paymentCurrency));
                $accountAmount = $payment->account_amount !== null
                    ? (string) $payment->account_amount
                    : ($accountCurrency === $paymentCurrency ? (string) $payment->amount : null);

                if ($accountAmount === null || Decimal::compare($accountAmount, '0') <= 0) {
                    $snapshot['valid'] = false;

                    continue;
                }

                $accountId = (int) $payment->financial_account_id;
                if (
                    ($snapshot['financialAccountId'] !== null && $snapshot['financialAccountId'] !== $accountId)
                    || ($snapshot['accountCurrency'] !== null && $snapshot['accountCurrency'] !== $accountCurrency)
                    || ($snapshot['currency'] !== null && $snapshot['currency'] !== $paymentCurrency)
                ) {
                    $snapshot['valid'] = false;

                    continue;
                }

                $snapshot['financialAccountId'] = $accountId;
                $snapshot['accountCurrency'] = $accountCurrency;
                $snapshot['currency'] = $paymentCurrency;
                $snapshot['documentAmount'] = Decimal::add($snapshot['documentAmount'], (string) $payment->amount);
                $snapshot['accountAmount'] = Decimal::add($snapshot['accountAmount'], $accountAmount);
            }

            if (
                $snapshot['financialAccountId'] === null
                || $snapshot['currency'] !== strtoupper((string) $chequeOnPage->currency)
                || Decimal::compare($snapshot['documentAmount'], (string) $chequeOnPage->amount) !== 0
            ) {
                $snapshot['valid'] = false;
            }

            $settlementSnapshots->put((int) $chequeOnPage->id, $snapshot);
        }

        $transactions = $transactions->through(function ($transaction) use ($settledCheques, $organization, $settlementSnapshots): array {
            $candidates = filled($transaction->external_reference)
                ? $settledCheques->get(trim((string) $transaction->external_reference), collect())
                : collect();
            $bankAmount = (string) $transaction->amount;
            $bankIsCredit = Decimal::compare($bankAmount, '0') > 0;
            $absoluteBankAmount = str_starts_with($bankAmount, '-')
                ? substr($bankAmount, 1)
                : $bankAmount;
            $matchingCheques = $candidates->filter(function (object $cheque) use (
                $transaction,
                $organization,
                $bankIsCredit,
                $absoluteBankAmount,
                $settlementSnapshots,
            ): bool {
                if ((int) $cheque->financial_account_id !== (int) $transaction->financial_account_id
                    || ($transaction->account_branch_id !== null
                        && (int) ($cheque->branch_id ?? 0) !== (int) $transaction->account_branch_id)
                    || ! (($cheque->direction === 'incoming' && $bankIsCredit)
                        || ($cheque->direction === 'outgoing' && ! $bankIsCredit))) {
                    return false;
                }

                $chequeCurrency = strtoupper((string) $cheque->currency);
                $bankCurrency = strtoupper((string) $transaction->currency);
                $settlementSnapshot = $settlementSnapshots->get((int) $cheque->id);

                if ($settlementSnapshot !== null) {
                    return $settlementSnapshot['valid']
                        && (int) $settlementSnapshot['financialAccountId'] === (int) $transaction->financial_account_id
                        && $settlementSnapshot['accountCurrency'] === $bankCurrency
                        && $settlementSnapshot['currency'] === $chequeCurrency
                        && Decimal::compare($settlementSnapshot['documentAmount'], (string) $cheque->amount) === 0
                        && Decimal::compare($settlementSnapshot['accountAmount'], $absoluteBankAmount) === 0;
                }

                // Legacy cheques without immutable settlement allocations retain
                // the historical same-currency/base-currency matching behavior.
                if ($chequeCurrency === $bankCurrency) {
                    $expectedBankAmount = (string) $cheque->amount;
                } elseif ($bankCurrency === strtoupper((string) $organization->currency)) {
                    try {
                        $expectedBankAmount = $this->baseAmount(
                            (string) $cheque->amount,
                            (string) $cheque->exchange_rate,
                            $organization,
                        );
                    } catch (\Throwable) {
                        return false;
                    }
                } else {
                    return false;
                }

                return Decimal::compare($expectedBankAmount, $absoluteBankAmount) === 0;
            });
            $chequeMatchable = $matchingCheques->count() === 1;
            $currency = strtoupper((string) $transaction->currency);
            $currencyPrecision = $currency === strtoupper((string) $organization->currency)
                ? (int) $organization->currency_precision
                : $this->currencyPolicy->precision($currency);

            return [
                'id' => (int) $transaction->id,
                'accountId' => (int) $transaction->financial_account_id,
                'accountName' => $transaction->account_name,
                'date' => $transaction->transaction_date,
                'amount' => (string) $transaction->amount,
                'currency' => $transaction->currency,
                'currencyPrecision' => $currencyPrecision,
                'description' => $transaction->description,
                'reference' => $transaction->external_reference,
                'status' => $transaction->status,
                'matchedEntryId' => $transaction->matched_ledger_entry_id === null ? null : (int) $transaction->matched_ledger_entry_id,
                'matchedChequeNumber' => $transaction->matched_cheque_number,
                'matchedChequeAllocationCount' => $transaction->matched_cheque_allocation_count === null
                    ? null
                    : (int) $transaction->matched_cheque_allocation_count,
                'matchedAllocationCount' => (int) $transaction->matched_allocation_count,
                'matchedBy' => $transaction->matched_by,
                'lastIgnoredBy' => $transaction->last_ignored_by === null ? null : (int) $transaction->last_ignored_by,
                'lastIgnoredAt' => $transaction->last_ignored_at,
                'lastIgnoreReason' => $transaction->last_ignore_reason,
                'chequeMatchable' => $chequeMatchable,
                'chequeMatchAmbiguous' => $matchingCheques->count() > 1,
            ];
        });

        $reconciliationRuns = DB::table('financial_bank_reconciliation_runs as runs')
            ->join('financial_accounts as run_accounts', function ($join): void {
                $join->on('run_accounts.id', '=', 'runs.financial_account_id')
                    ->on('run_accounts.tenant_id', '=', 'runs.tenant_id')
                    ->on('run_accounts.workspace_id', '=', 'runs.workspace_id');
            })
            ->leftJoin('users as run_actors', 'run_actors.id', '=', 'runs.created_by')
            ->where('runs.tenant_id', $tenant->getKey())
            ->where('runs.workspace_id', $workspace->getKey())
            ->whereIn('runs.financial_account_id', $accessibleAccountIds)
            ->orderByDesc('runs.period_end')
            ->orderByDesc('runs.id')
            ->limit(20)
            ->get([
                'runs.id',
                'runs.financial_account_id',
                'run_accounts.name as account_name',
                'runs.period_start',
                'runs.period_end',
                'runs.currency',
                'runs.opening_statement_balance',
                'runs.statement_movement',
                'runs.closing_statement_balance',
                'runs.statement_difference',
                'runs.ledger_balance',
                'runs.ledger_difference',
                'runs.transaction_count',
                'runs.matched_count',
                'runs.unmatched_count',
                'runs.ignored_count',
                'runs.status',
                'runs.discrepancy_reason',
                'runs.closed_at',
                'run_actors.name as created_by_name',
            ]);

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'canManage' => $this->authorization->canManage($workspace, $tenant, $actor),
            'accounts' => $accounts,
            'transactions' => $transactions,
            'reconciliationRuns' => $reconciliationRuns,
            'filters' => [
                'account_id' => $filters['account_id'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
        ];
    }

    public function importBankCsv(int $workspaceId, User $actor, UploadedFile $file, int $accountId): array
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);

        return DB::transaction(function () use ($tenant, $workspace, $actor, $file, $accountId): array {
            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $accountId)
                ->where('type', 'bank')
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                throw ValidationException::withMessages(['financial_account_id' => 'حساب بانکی فعال و متعلق به این فضای کاری انتخاب کنید.']);
            }
            $branchScope = $this->financialBranchScope(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $actor,
            );
            $this->assertFinancialBranchAccess(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );

            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $path = $file->getRealPath();
            $stream = $path ? fopen($path, 'rb') : false;
            if ($stream === false) {
                throw ValidationException::withMessages(['file' => 'خواندن فایل تراکنش بانکی ممکن نیست.']);
            }

            try {
                $headers = fgetcsv($stream, 0, ',', '"', '');
                if (! is_array($headers)) {
                    throw ValidationException::withMessages(['file' => 'فایل CSV خالی یا نامعتبر است.']);
                }

                foreach ($headers as $header) {
                    if (! mb_check_encoding((string) $header, 'UTF-8')) {
                        throw ValidationException::withMessages([
                            'file' => 'عنوان ستون‌های فایل باید با کدگذاری UTF-8 معتبر باشد.',
                        ]);
                    }
                }

                $headers = array_map(static function ($header): string {
                    return strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $header)));
                }, $headers);
                if (count($headers) !== count(array_unique($headers))) {
                    throw ValidationException::withMessages(['file' => 'نام ستون‌های CSV نباید تکراری باشد.']);
                }

                $required = ['date', 'amount', 'currency'];
                foreach ($required as $requiredHeader) {
                    if (! in_array($requiredHeader, $headers, true)) {
                        throw ValidationException::withMessages(['file' => 'ستون‌های الزامی CSV عبارت‌اند از date, amount, currency.']);
                    }
                }

                $indexes = array_flip($headers);
                $rows = 0;
                $imported = 0;
                $duplicates = 0;
                $fingerprintOccurrences = [];

                $importId = (int) DB::table('financial_bank_imports')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'financial_account_id' => $accountId,
                    'file_name' => mb_substr(basename($file->getClientOriginalName()), 0, 180),
                    'row_count' => 0,
                    'imported_count' => 0,
                    'duplicate_count' => 0,
                    'created_by' => $actor->getKey(),
                    'imported_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                    if ($row === [null] || $row === []) {
                        continue;
                    }

                    $rows++;
                    if ($rows > 10000) {
                        throw ValidationException::withMessages(['file' => 'هر فایل حداکثر می‌تواند ده‌هزار تراکنش داشته باشد.']);
                    }

                    if (count($row) !== count($headers)) {
                        throw ValidationException::withMessages([
                            'file' => "تعداد ستون‌های ردیف {$rows} با عنوان‌های فایل یکسان نیست؛ Import لغو شد.",
                        ]);
                    }

                    foreach ($row as $cell) {
                        if (! mb_check_encoding((string) ($cell ?? ''), 'UTF-8')) {
                            throw ValidationException::withMessages([
                                'file' => "کدگذاری متن در ردیف {$rows} معتبر نیست؛ فایل را با UTF-8 ذخیره کنید.",
                            ]);
                        }
                    }

                    $value = static fn (string $key): string => isset($indexes[$key]) ? trim((string) ($row[$indexes[$key]] ?? '')) : '';
                    $rawDate = $value('date');
                    $rawAmount = $value('amount');
                    $currency = strtoupper($value('currency'));
                    $description = $value('description');
                    $reference = $value('reference');

                    if ($rawDate === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)
                        || $rawAmount === '' || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                        throw ValidationException::withMessages(['file' => 'تاریخ باید با قالب YYYY-MM-DD و مبلغ و ارز نیز معتبر باشند.']);
                    }

                    if ($currency !== strtoupper((string) $account->currency)) {
                        throw ValidationException::withMessages(['file' => 'ارز همه ردیف‌ها باید با ارز حساب بانکی انتخاب‌شده یکسان باشد.']);
                    }

                    try {
                        $parsedDate = CarbonImmutable::createFromFormat('!Y-m-d', $rawDate, (string) $organization->timezone);
                        if (! $parsedDate || $parsedDate->format('Y-m-d') !== $rawDate) {
                            throw new \InvalidArgumentException('Invalid calendar date.');
                        }
                        $date = $parsedDate->toDateString();
                    } catch (\Throwable) {
                        throw ValidationException::withMessages(['file' => 'تاریخ یکی از ردیف‌های CSV معتبر نیست؛ قالب و روز تقویمی YYYY-MM-DD را بررسی کنید.']);
                    }

                    $amount = $this->currencyPolicy->normalize(
                        $rawAmount,
                        strtoupper($currency) === strtoupper((string) $organization->currency)
                            ? (int) $organization->currency_precision
                            : $this->currencyPolicy->precision($currency),
                        strtoupper($currency) === strtoupper((string) $organization->currency)
                            ? (string) $organization->rounding_mode
                            : 'half_up',
                    );
                    if (Decimal::compare($rawAmount, $amount) !== 0) {
                        throw ValidationException::withMessages([
                            'file' => 'مبلغ یکی از ردیف‌های فایل با دقت مجاز ارز حساب تطبیق ندارد؛ مقدار را پیش از ورود اصلاح کنید.',
                        ]);
                    }

                    if (Decimal::compare($amount, '0') === 0) {
                        throw ValidationException::withMessages(['file' => 'مبلغ تراکنش بانکی نمی‌تواند صفر باشد.']);
                    }

                    if (mb_strlen($description) > 255 || mb_strlen($reference) > 120) {
                        throw ValidationException::withMessages(['file' => 'شرح یا شماره مرجع در CSV بیش از حد مجاز است.']);
                    }

                    $baseFingerprint = hash('sha256', json_encode([
                        'account_id' => $accountId,
                        'date' => $date,
                        'amount' => $amount,
                        'currency' => $currency,
                        'description' => $description,
                        'reference' => $reference,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

                    // Preserve identical-looking but separate rows inside one
                    // statement. The first occurrence keeps the historical
                    // fingerprint for backward compatibility; later occurrences
                    // receive deterministic per-file ordinal fingerprints.
                    $fingerprintOccurrences[$baseFingerprint] = ($fingerprintOccurrences[$baseFingerprint] ?? 0) + 1;
                    $occurrence = $fingerprintOccurrences[$baseFingerprint];
                    $fingerprint = $occurrence === 1
                        ? $baseFingerprint
                        : hash('sha256', $baseFingerprint.'|occurrence:'.$occurrence);

                    $closedPeriod = DB::table('financial_bank_reconciliation_runs')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('financial_account_id', $accountId)
                        ->whereDate('period_start', '<=', $date)
                        ->whereDate('period_end', '>=', $date)
                        ->exists();

                    if ($closedPeriod) {
                        $alreadyImported = DB::table('financial_bank_transactions')
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->where('fingerprint', $fingerprint)
                            ->exists();

                        if (! $alreadyImported) {
                            throw ValidationException::withMessages([
                                'file' => "ردیف {$rows} تاریخ {$date} دارد و این دوره بانکی قبلاً بسته شده است؛ برای حفظ Snapshot نهایی، تراکنش جدید به دوره بسته وارد نمی‌شود.",
                            ]);
                        }

                        $duplicates++;

                        continue;
                    }

                    $inserted = DB::table('financial_bank_transactions')->insertOrIgnore([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'import_id' => $importId,
                        'financial_account_id' => $accountId,
                        'matched_ledger_entry_id' => null,
                        'transaction_date' => $date,
                        'amount' => $amount,
                        'currency' => $currency,
                        'description' => $description !== '' ? $description : null,
                        'external_reference' => $reference !== '' ? $reference : null,
                        'fingerprint' => $fingerprint,
                        'status' => 'unmatched',
                        'matched_by' => null,
                        'matched_at' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $inserted > 0 ? $imported++ : $duplicates++;
                }

                if ($rows === 0) {
                    throw ValidationException::withMessages(['file' => 'فایل هیچ ردیف تراکنشی ندارد.']);
                }

                DB::table('financial_bank_imports')->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())->where('id', $importId)
                    ->update([
                        'row_count' => $rows,
                        'imported_count' => $imported,
                        'duplicate_count' => $duplicates,
                        'updated_at' => now(),
                    ]);

                $this->audit((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), 'financial.bank.imported', 'financial_bank_import', $importId, [
                    'row_count' => $rows,
                    'imported_count' => $imported,
                    'duplicate_count' => $duplicates,
                ]);

                return ['importId' => $importId, 'rows' => $rows, 'imported' => $imported, 'duplicates' => $duplicates];
            } finally {
                fclose($stream);
            }
        });
    }

    public function ignoreBankTransaction(
        int $workspaceId,
        int $bankTransactionId,
        User $actor,
        string $reason,
    ): void {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل نادیده‌گرفتن تراکنش باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        DB::transaction(function () use ($tenant, $workspace, $actor, $bankTransactionId, $reason, $branchScope): void {
            $transaction = DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionId)
                ->lockForUpdate()
                ->first();

            abort_unless($transaction, 404);

            $this->assertBankTransactionPeriodOpen(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $transaction->financial_account_id,
                (string) $transaction->transaction_date,
            );

            if ($transaction->status !== 'unmatched'
                || $transaction->matched_ledger_entry_id !== null) {
                throw ValidationException::withMessages([
                    'transaction' => 'فقط تراکنش تطبیق‌نیافته قابل نادیده‌گرفتن است.',
                ]);
            }

            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $transaction->financial_account_id)
                ->where('type', 'bank')
                ->lockForUpdate()
                ->first(['branch_id']);

            abort_unless($account, 404);
            $this->assertFinancialBranchAccess(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );

            $hasCommerceSettlementMatch = DB::table('financial_commerce_settlement_bank_matches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('bank_transaction_id', $bankTransactionId)
                ->exists();

            if ($hasCommerceSettlementMatch) {
                throw ValidationException::withMessages([
                    'transaction' => 'این تراکنش به شواهد تسویه کانال فروش متصل است و قابل نادیده‌گرفتن نیست.',
                ]);
            }

            DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionId)
                ->update([
                    'status' => 'ignored',
                    'last_ignored_by' => $actor->getKey(),
                    'last_ignored_at' => now(),
                    'last_ignore_reason' => $reason,
                    'updated_at' => now(),
                ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.bank.transaction_ignored',
                'financial_bank_transaction',
                $bankTransactionId,
                [
                    'reason' => $reason,
                    'reason_length' => mb_strlen($reason),
                    'previous_ignore_at' => $transaction->last_ignored_at,
                ],
            );
        });
    }

    public function restoreIgnoredBankTransaction(
        int $workspaceId,
        int $bankTransactionId,
        User $actor,
    ): void {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        DB::transaction(function () use ($tenant, $workspace, $actor, $bankTransactionId, $branchScope): void {
            $transaction = DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionId)
                ->lockForUpdate()
                ->first();

            abort_unless($transaction, 404);
            $this->assertBankTransactionPeriodOpen(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $transaction->financial_account_id,
                (string) $transaction->transaction_date,
            );

            if ($transaction->status !== 'ignored'
                || $transaction->matched_ledger_entry_id !== null) {
                throw ValidationException::withMessages([
                    'transaction' => 'فقط تراکنش نادیده‌گرفته‌شده و بدون تطبیق قابل بازگردانی است.',
                ]);
            }

            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $transaction->financial_account_id)
                ->where('type', 'bank')
                ->lockForUpdate()
                ->first(['branch_id']);

            abort_unless($account, 404);
            $this->assertFinancialBranchAccess(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );

            DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionId)
                ->update([
                    'status' => 'unmatched',
                    'updated_at' => now(),
                ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.bank.transaction_restored',
                'financial_bank_transaction',
                $bankTransactionId,
                [
                    'previous_ignore_reason' => $transaction->last_ignore_reason,
                    'ignored_at' => $transaction->last_ignored_at,
                    'previous_ignored_by' => $transaction->last_ignored_by,
                ],
            );
        });
    }

    public function matchBankTransaction(int $workspaceId, int $bankTransactionId, int $journalEntryId, User $actor): void
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);

        DB::transaction(function () use ($tenant, $workspace, $bankTransactionId, $journalEntryId, $actor): void {
            $bank = DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionId)
                ->lockForUpdate()
                ->first();

            abort_unless($bank, 404);
            // A retry after a committed match is a read of immutable evidence,
            // not a new posting. Return only when the exact ledger entry is linked.
            if ($bank->status === 'matched'
                && (int) ($bank->matched_ledger_entry_id ?? 0) === $journalEntryId) {
                $existingEntry = DB::table('ledger_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $journalEntryId)
                    ->exists();

                if ($existingEntry) {
                    return;
                }

                throw ValidationException::withMessages([
                    'transaction' => 'سابقه تطبیق بانکی به سند دفترکل موجودی اشاره نمی‌کند؛ بررسی دستی لازم است.',
                ]);
            }

            $this->assertBankTransactionPeriodOpen(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $bank->financial_account_id,
                (string) $bank->transaction_date,
            );

            if ($bank->status !== 'unmatched' || $bank->matched_ledger_entry_id !== null) {
                throw ValidationException::withMessages(['transaction' => 'این تراکنش بانکی قبلاً تطبیق داده شده است.']);
            }

            $bankAccount = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bank->financial_account_id)
                ->where('type', 'bank')
                ->where('is_active', true)
                ->first(['branch_id', 'currency']);
            abort_unless($bankAccount, 404);
            if (strtoupper((string) $bankAccount->currency) !== strtoupper((string) $bank->currency)) {
                throw ValidationException::withMessages([
                    'transaction' => 'ارز تراکنش با ارز حساب بانکی فعال یکسان نیست.',
                ]);
            }
            $branchScope = $this->financialBranchScope(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $actor,
            );
            $this->assertFinancialBranchAccess(
                $bankAccount->branch_id === null ? null : (int) $bankAccount->branch_id,
                $branchScope,
            );

            $journalEntry = DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $journalEntryId)
                ->lockForUpdate()
                ->first(['id', 'branch_id']);

            abort_unless($journalEntry, 404);
            if ($bankAccount->branch_id !== null
                && (int) ($journalEntry->branch_id ?? 0) !== (int) $bankAccount->branch_id) {
                throw ValidationException::withMessages([
                    'journal_entry_id' => 'شعبه سند دفترکل با شعبه حساب بانکی یکسان نیست.',
                ]);
            }

            $alreadyAllocated = DB::table('financial_bank_transaction_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('journal_entry_id', $journalEntryId)
                ->exists();

            $alreadyChequeReconciled = DB::table('financial_bank_cheque_reconciliation_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('journal_entry_id', $journalEntryId)
                ->exists();

            $alreadyInChequeSettlement = DB::table('financial_cheque_settlement_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('journal_entry_id', $journalEntryId)
                ->exists();

            if ($alreadyAllocated || $alreadyChequeReconciled || $alreadyInChequeSettlement) {
                throw ValidationException::withMessages([
                    'journal_entry_id' => 'این سند دفترکل قبلاً در تخصیص بانکی یا تطبیق تسویه چک استفاده شده است.',
                ]);
            }

            $accountLineSide = Decimal::compare((string) $bank->amount, '0') > 0 ? 'debit' : 'credit';
            $absoluteAmount = ltrim((string) $bank->amount, '-');
            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $legacyCandidates = DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $journalEntryId)
                ->where('currency', $bank->currency)
                ->where('amount', $absoluteAmount)
                ->when($bankAccount->branch_id !== null, fn ($query) => $query->where('branch_id', $bankAccount->branch_id))
                ->whereExists(function ($query) use ($tenant, $workspace, $bank, $accountLineSide): void {
                    $query->selectRaw('1')->from('ledger_lines')
                        ->whereColumn('ledger_lines.ledger_entry_id', 'ledger_entries.id')
                        ->where('ledger_lines.tenant_id', $tenant->getKey())
                        ->where('ledger_lines.workspace_id', $workspace->getKey())
                        ->where('ledger_lines.financial_account_id', $bank->financial_account_id)
                        ->where('ledger_lines.side', $accountLineSide);
                })
                ->lockForUpdate()
                ->first();
            $legacyEntry = $legacyCandidates && CarbonImmutable::parse($legacyCandidates->occurred_at, 'UTC')
                ->setTimezone((string) $organization->timezone)->toDateString() === $bank->transaction_date
                ? $legacyCandidates
                : null;

            $payablePayment = Decimal::compare((string) $bank->amount, '0') < 0
                ? DB::table('financial_payable_payments')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('journal_entry_id', $journalEntryId)
                    ->where('financial_account_id', $bank->financial_account_id)
                    ->first(['currency', 'account_currency', 'amount', 'account_amount', 'base_amount', 'paid_at'])
                : null;
            $receivablePayment = Decimal::compare((string) $bank->amount, '0') > 0
                ? DB::table('financial_receivable_payments')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('journal_entry_id', $journalEntryId)
                    ->where('financial_account_id', $bank->financial_account_id)
                    ->first(['currency', 'account_currency', 'amount', 'account_amount', 'base_amount', 'received_at'])
                : null;
            $payablePaymentReversal = Decimal::compare((string) $bank->amount, '0') > 0
                ? DB::table('financial_payable_payments')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('reversal_journal_entry_id', $journalEntryId)
                    ->where('financial_account_id', $bank->financial_account_id)
                    ->whereNotNull('reversed_at')
                    ->first([
                        'currency',
                        'account_currency',
                        'amount',
                        'account_amount',
                        'base_amount',
                        'reversed_at as paid_at',
                    ])
                : null;
            $receivablePaymentReversal = Decimal::compare((string) $bank->amount, '0') < 0
                ? DB::table('financial_receivable_payments')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('reversal_journal_entry_id', $journalEntryId)
                    ->where('financial_account_id', $bank->financial_account_id)
                    ->whereNotNull('reversed_at')
                    ->first([
                        'currency',
                        'account_currency',
                        'amount',
                        'account_amount',
                        'base_amount',
                        'reversed_at as received_at',
                    ])
                : null;
            $customerCreditRefund = Decimal::compare((string) $bank->amount, '0') < 0
                ? DB::table('financial_receivable_credit_note_refunds')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('journal_entry_id', $journalEntryId)
                    ->where('financial_account_id', $bank->financial_account_id)
                    ->first([
                        'currency',
                        'account_currency',
                        'amount',
                        'refund_base_amount as base_amount',
                        'created_at as paid_at',
                    ])
                : null;
            $immediateCreditNoteRefund = Decimal::compare((string) $bank->amount, '0') < 0
                ? DB::table('financial_receivable_credit_notes')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('journal_entry_id', $journalEntryId)
                    ->where('financial_account_id', $bank->financial_account_id)
                    ->where('refund_amount', '>', '0')
                    ->first([
                        'currency',
                        'refund_account_currency as account_currency',
                        'refund_amount as amount',
                        'refund_base_amount as base_amount',
                        'created_at as paid_at',
                    ])
                : null;
            $immediateCreditNoteRefundReversal = Decimal::compare((string) $bank->amount, '0') > 0
                ? DB::table('financial_receivable_credit_note_reversals as reversals')
                    ->join('financial_receivable_credit_notes as notes', function ($join): void {
                        $join->on('notes.id', '=', 'reversals.credit_note_id')
                            ->on('notes.tenant_id', '=', 'reversals.tenant_id')
                            ->on('notes.workspace_id', '=', 'reversals.workspace_id');
                    })
                    ->where('reversals.tenant_id', $tenant->getKey())
                    ->where('reversals.workspace_id', $workspace->getKey())
                    ->where('reversals.reversal_journal_entry_id', $journalEntryId)
                    ->where('notes.financial_account_id', $bank->financial_account_id)
                    ->where('notes.refund_amount', '>', '0')
                    ->first([
                        'notes.currency',
                        'notes.refund_account_currency as account_currency',
                        'notes.refund_amount as amount',
                        'notes.refund_base_amount as base_amount',
                        'reversals.created_at as paid_at',
                    ])
                : null;
            $customerCreditRefundReversal = Decimal::compare((string) $bank->amount, '0') > 0
                ? DB::table('financial_receivable_credit_note_refund_reversals as reversals')
                    ->join('financial_receivable_credit_note_refunds as refunds', function ($join): void {
                        $join->on('refunds.id', '=', 'reversals.refund_id')
                            ->on('refunds.tenant_id', '=', 'reversals.tenant_id')
                            ->on('refunds.workspace_id', '=', 'reversals.workspace_id');
                    })
                    ->where('reversals.tenant_id', $tenant->getKey())
                    ->where('reversals.workspace_id', $workspace->getKey())
                    ->where('reversals.reversal_journal_entry_id', $journalEntryId)
                    ->where('refunds.financial_account_id', $bank->financial_account_id)
                    ->first([
                        'refunds.currency',
                        'refunds.account_currency',
                        'refunds.amount',
                        'refunds.refund_base_amount as base_amount',
                        'reversals.created_at as paid_at',
                    ])
                : null;
            $purchaseReturnRefund = Decimal::compare((string) $bank->amount, '0') > 0
                ? DB::table('financial_purchase_return_refunds')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('journal_entry_id', $journalEntryId)
                    ->where('financial_account_id', $bank->financial_account_id)
                    ->first([
                        'currency',
                        'account_currency',
                        'amount',
                        'base_amount',
                        'created_at as paid_at',
                    ])
                : null;
            $purchaseReturnRefundReversal = Decimal::compare((string) $bank->amount, '0') < 0
                ? DB::table('financial_purchase_return_refund_reversals as reversals')
                    ->join('financial_purchase_return_refunds as refunds', function ($join): void {
                        $join->on('refunds.id', '=', 'reversals.refund_id')
                            ->on('refunds.tenant_id', '=', 'reversals.tenant_id')
                            ->on('refunds.workspace_id', '=', 'reversals.workspace_id');
                    })
                    ->where('reversals.tenant_id', $tenant->getKey())
                    ->where('reversals.workspace_id', $workspace->getKey())
                    ->where('reversals.reversal_journal_entry_id', $journalEntryId)
                    ->where('refunds.financial_account_id', $bank->financial_account_id)
                    ->first([
                        'refunds.currency',
                        'refunds.account_currency',
                        'refunds.amount',
                        'refunds.base_amount',
                        'reversals.created_at as paid_at',
                    ])
                : null;

            // Compare exact decimal strings in PHP. SQL CASE expressions can lose
            // decimal affinity on SQLite and reject numerically equal amounts.
            $paymentMatches = false;
            foreach ([
                $payablePayment,
                $receivablePayment,
                $payablePaymentReversal,
                $receivablePaymentReversal,
                $customerCreditRefund,
                $immediateCreditNoteRefund,
                $immediateCreditNoteRefundReversal,
                $customerCreditRefundReversal,
                $purchaseReturnRefund,
                $purchaseReturnRefundReversal,
            ] as $payment) {
                if (! $payment) {
                    continue;
                }

                // Historical payment rows predate account_currency. In that case,
                // preserve the original invoice-currency interpretation.
                $paymentCurrency = strtoupper((string) $payment->currency);
                $accountCurrency = strtoupper((string) ($payment->account_currency ?? $paymentCurrency));
                if ($accountCurrency !== strtoupper((string) $bank->currency)) {
                    continue;
                }

                $accountAmount = $paymentCurrency === $accountCurrency
                    ? (string) $payment->amount
                    : (
                        isset($payment->account_amount) && $payment->account_amount !== null
                            ? (string) $payment->account_amount
                            : (string) $payment->base_amount
                    );
                $paymentTimestamp = $payment->paid_at ?? $payment->received_at;

                if (Decimal::compare($accountAmount, $absoluteAmount) === 0
                    && CarbonImmutable::parse($paymentTimestamp, 'UTC')
                        ->setTimezone((string) $organization->timezone)->toDateString() === $bank->transaction_date) {
                    $paymentMatches = true;
                    break;
                }
            }

            if ($paymentMatches && $bankAccount->branch_id !== null) {
                $paymentEntryBranchId = DB::table('ledger_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $journalEntryId)
                    ->value('branch_id');

                $paymentMatches = $paymentEntryBranchId !== null
                    && (int) $paymentEntryBranchId === (int) $bankAccount->branch_id;
            }

            if (! $legacyEntry && ! $paymentMatches) {
                throw ValidationException::withMessages([
                    'journal_entry_id' => 'ثبت دفترکل یا پرداخت مرتبط باید از نظر حساب، شعبه، مبلغ، ارز، جهت و تاریخ محلی دقیقاً با تراکنش بانکی سازگار باشد.',
                ]);
            }

            $alreadyMatched = DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('matched_ledger_entry_id', $journalEntryId)
                ->exists();

            if ($alreadyMatched) {
                throw ValidationException::withMessages(['journal_entry_id' => 'این ثبت دفترکل قبلاً با تراکنش بانکی دیگری تطبیق داده شده است.']);
            }

            DB::table('financial_bank_transactions')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())->where('id', $bankTransactionId)
                ->update([
                    'matched_ledger_entry_id' => $journalEntryId,
                    'status' => 'matched',
                    'matched_by' => $actor->getKey(),
                    'matched_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->audit((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), 'financial.bank.transaction_matched', 'financial_bank_transaction', $bankTransactionId, [
                'ledger_entry_id' => $journalEntryId,
            ]);
        });
    }

    /**
     * Match one imported bank statement row to multiple independent Ledger
     * entries. Every entry must individually reconcile to the same bank
     * account, currency, direction and local transaction date.
     *
     * @param  list<array{ledger_entry_id:int|string, amount:string|int}>  $allocations
     */
    public function allocateBankTransaction(
        int $workspaceId,
        int $bankTransactionId,
        User $actor,
        array $allocations,
    ): int {
        if (count($allocations) < 2 || count($allocations) > 20 || ! array_is_list($allocations)) {
            throw ValidationException::withMessages([
                'allocations' => 'برای تخصیص چندسندی باید بین ۲ تا ۲۰ ردیف معتبر ثبت شود.',
            ]);
        }

        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $bankTransactionId,
            $actor,
            $allocations,
        ): int {
            $bank = DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionId)
                ->lockForUpdate()
                ->first();

            abort_unless($bank, 404);

            // Multi-document allocation evidence is immutable. A network retry
            // may return the prior result only when the entire requested mapping
            // is identical; reordered rows are equivalent, changed amounts/IDs
            // or incomplete evidence are rejected.
            if ($bank->status === 'matched' && $bank->matched_ledger_entry_id === null) {
                $existingAllocations = DB::table('financial_bank_transaction_allocations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('bank_transaction_id', $bankTransactionId)
                    ->orderBy('journal_entry_id')
                    ->get(['journal_entry_id', 'amount']);

                $requestedAllocations = [];
                foreach ($allocations as $index => $allocation) {
                    $journalEntryId = (int) ($allocation['ledger_entry_id'] ?? 0);
                    $rawAmount = $allocation['amount'] ?? null;

                    if ($journalEntryId < 1
                        || isset($requestedAllocations[$journalEntryId])
                        || (! is_string($rawAmount) && ! is_int($rawAmount))
                        || preg_match('/^(0|[1-9][0-9]{0,15})(\.[0-9]{1,4})?$/', (string) $rawAmount) !== 1
                        || Decimal::compare((string) $rawAmount, '0') <= 0) {
                        throw ValidationException::withMessages([
                            "allocations.{$index}" => 'تخصیص تکراری یا نامعتبر با سابقه ثبت‌شده مطابقت ندارد.',
                        ]);
                    }

                    $requestedAllocations[$journalEntryId] = (string) $rawAmount;
                }

                ksort($requestedAllocations);
                $storedAllocations = [];
                $storedTotal = '0.0000';
                foreach ($existingAllocations as $allocation) {
                    $journalEntryId = (int) $allocation->journal_entry_id;
                    $storedAllocations[$journalEntryId] = (string) $allocation->amount;
                    $storedTotal = Decimal::add($storedTotal, (string) $allocation->amount);
                }

                $bankAmount = ltrim((string) $bank->amount, '-');
                $sameAllocationSet = count($storedAllocations) === count($requestedAllocations)
                    && array_keys($storedAllocations) === array_keys($requestedAllocations);

                if ($sameAllocationSet) {
                    foreach ($storedAllocations as $journalEntryId => $storedAmount) {
                        if (Decimal::compare($storedAmount, $requestedAllocations[$journalEntryId]) !== 0) {
                            $sameAllocationSet = false;
                            break;
                        }
                    }
                }

                if ($sameAllocationSet && Decimal::compare($storedTotal, $bankAmount) === 0) {
                    return count($existingAllocations);
                }

                throw ValidationException::withMessages([
                    'allocations' => 'این تراکنش قبلاً با تخصیص دیگری ثبت شده است؛ تغییر یا تکمیل شواهد تطبیق مجاز نیست.',
                ]);
            }

            $this->assertBankTransactionPeriodOpen(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $bank->financial_account_id,
                (string) $bank->transaction_date,
            );

            if ($bank->status !== 'unmatched' || $bank->matched_ledger_entry_id !== null) {
                throw ValidationException::withMessages([
                    'transaction' => 'این تراکنش بانکی قبلاً تطبیق داده شده است.',
                ]);
            }

            $bankAccount = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bank->financial_account_id)
                ->where('type', 'bank')
                ->where('is_active', true)
                ->first(['branch_id', 'currency']);

            abort_unless($bankAccount, 404);

            $branchScope = $this->financialBranchScope(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $actor,
            );
            $this->assertFinancialBranchAccess(
                $bankAccount->branch_id === null ? null : (int) $bankAccount->branch_id,
                $branchScope,
            );

            if (strtoupper((string) $bankAccount->currency) !== strtoupper((string) $bank->currency)
                || Decimal::compare((string) $bank->amount, '0') === 0) {
                throw ValidationException::withMessages([
                    'transaction' => 'ارز تراکنش با ارز حساب بانکی سازگار نیست یا مبلغ تراکنش صفر است.',
                ]);
            }

            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $absoluteBankAmount = str_starts_with((string) $bank->amount, '-')
                ? substr((string) $bank->amount, 1)
                : (string) $bank->amount;
            $accountLineSide = Decimal::compare((string) $bank->amount, '0') > 0
                ? 'debit'
                : 'credit';

            $prepared = [];
            $seenEntryIds = [];
            $total = '0.0000';

            foreach ($allocations as $index => $allocation) {
                $journalEntryId = (int) ($allocation['ledger_entry_id'] ?? 0);
                if ($journalEntryId < 1 || isset($seenEntryIds[$journalEntryId])) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.ledger_entry_id" => 'شناسه ثبت دفترکل نامعتبر یا تکراری است.',
                    ]);
                }
                $seenEntryIds[$journalEntryId] = true;

                $rawAmount = $allocation['amount'] ?? null;
                if ((! is_string($rawAmount) && ! is_int($rawAmount))
                    || preg_match('/^(0|[1-9][0-9]{0,15})(\.[0-9]{1,4})?$/', (string) $rawAmount) !== 1) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.amount" => 'مبلغ تخصیص باید عدد مثبت با حداکثر چهار رقم اعشار باشد.',
                    ]);
                }

                $amount = $this->normalizeAmount(
                    (string) $rawAmount,
                    strtoupper((string) $bank->currency),
                    $organization,
                );

                if (Decimal::compare($amount, '0') <= 0) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.amount" => 'مبلغ هر تخصیص باید بزرگ‌تر از صفر باشد.',
                    ]);
                }

                if (Decimal::compare((string) $rawAmount, $amount) !== 0) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.amount" => 'مبلغ تخصیص نباید با سیاست دقت ارز گرد شود؛ تعداد رقم اعشار مجاز را رعایت کنید.',
                    ]);
                }

                $entry = DB::table('ledger_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $journalEntryId)
                    ->lockForUpdate()
                    ->first([
                        'id',
                        'currency',
                        'amount',
                        'occurred_at',
                        'branch_id',
                    ]);

                if (! $entry) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.ledger_entry_id" => 'ثبت دفترکل در همین فضای کاری پیدا نشد.',
                    ]);
                }

                if ($bankAccount->branch_id !== null
                    && (int) ($entry->branch_id ?? 0) !== (int) $bankAccount->branch_id) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.ledger_entry_id" => 'شعبه سند دفترکل با شعبه حساب بانکی یکسان نیست.',
                    ]);
                }

                $alreadyDirectlyMatched = DB::table('financial_bank_transactions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('matched_ledger_entry_id', $journalEntryId)
                    ->exists();

                $alreadyAllocated = DB::table('financial_bank_transaction_allocations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('journal_entry_id', $journalEntryId)
                    ->exists();

                $alreadyChequeReconciled = DB::table('financial_bank_cheque_reconciliation_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('journal_entry_id', $journalEntryId)
                    ->exists();

                $alreadyInChequeSettlement = DB::table('financial_cheque_settlement_allocations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('journal_entry_id', $journalEntryId)
                    ->exists();

                if ($alreadyDirectlyMatched || $alreadyAllocated || $alreadyChequeReconciled || $alreadyInChequeSettlement) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.ledger_entry_id" => 'این سند دفترکل قبلاً با تراکنش بانکی یا تسویه چک دیگری تطبیق داده شده است.',
                    ]);
                }

                $legacyEntryMatches = strtoupper((string) $entry->currency) === strtoupper((string) $bank->currency)
                    && Decimal::compare((string) $entry->amount, $amount) === 0
                    && CarbonImmutable::parse($entry->occurred_at, 'UTC')
                        ->setTimezone((string) $organization->timezone)
                        ->toDateString() === (string) $bank->transaction_date
                    && DB::table('ledger_lines')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('ledger_entry_id', $journalEntryId)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->where('side', $accountLineSide)
                        ->exists();

                // Keep multi-allocation reconciliation aligned with direct matching:
                // each bank movement may originate from a payment, refund or immutable reversal.
                $payablePayment = $accountLineSide === 'credit'
                    ? DB::table('financial_payable_payments')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('journal_entry_id', $journalEntryId)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->first(['currency', 'account_currency', 'amount', 'account_amount', 'base_amount', 'paid_at'])
                    : null;

                $receivablePayment = $accountLineSide === 'debit'
                    ? DB::table('financial_receivable_payments')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('journal_entry_id', $journalEntryId)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->first([
                            'currency',
                            'account_currency',
                            'amount',
                            'account_amount',
                            'base_amount',
                            'received_at as paid_at',
                        ])
                    : null;

                $payablePaymentReversal = $accountLineSide === 'debit'
                    ? DB::table('financial_payable_payments')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('reversal_journal_entry_id', $journalEntryId)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->whereNotNull('reversed_at')
                        ->first([
                            'currency',
                            'account_currency',
                            'amount',
                            'account_amount',
                            'base_amount',
                            'reversed_at as paid_at',
                        ])
                    : null;

                $receivablePaymentReversal = $accountLineSide === 'credit'
                    ? DB::table('financial_receivable_payments')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('reversal_journal_entry_id', $journalEntryId)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->whereNotNull('reversed_at')
                        ->first([
                            'currency',
                            'account_currency',
                            'amount',
                            'account_amount',
                            'base_amount',
                            'reversed_at as paid_at',
                        ])
                    : null;

                $customerCreditRefund = $accountLineSide === 'credit'
                    ? DB::table('financial_receivable_credit_note_refunds')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('journal_entry_id', $journalEntryId)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->first([
                            'currency',
                            'account_currency',
                            'amount',
                            'refund_base_amount as base_amount',
                            'created_at as paid_at',
                        ])
                    : null;

                $immediateCreditNoteRefund = $accountLineSide === 'credit'
                    ? DB::table('financial_receivable_credit_notes')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('journal_entry_id', $journalEntryId)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->where('refund_amount', '>', '0')
                        ->first([
                            'currency',
                            'refund_account_currency as account_currency',
                            'refund_amount as amount',
                            'refund_base_amount as base_amount',
                            'created_at as paid_at',
                        ])
                    : null;
                $immediateCreditNoteRefundReversal = $accountLineSide === 'debit'
                    ? DB::table('financial_receivable_credit_note_reversals as reversals')
                        ->join('financial_receivable_credit_notes as notes', function ($join): void {
                            $join->on('notes.id', '=', 'reversals.credit_note_id')
                                ->on('notes.tenant_id', '=', 'reversals.tenant_id')
                                ->on('notes.workspace_id', '=', 'reversals.workspace_id');
                        })
                        ->where('reversals.tenant_id', $tenant->getKey())
                        ->where('reversals.workspace_id', $workspace->getKey())
                        ->where('reversals.reversal_journal_entry_id', $journalEntryId)
                        ->where('notes.financial_account_id', $bank->financial_account_id)
                        ->where('notes.refund_amount', '>', '0')
                        ->first([
                            'notes.currency',
                            'notes.refund_account_currency as account_currency',
                            'notes.refund_amount as amount',
                            'notes.refund_base_amount as base_amount',
                            'reversals.created_at as paid_at',
                        ])
                    : null;

                $customerCreditRefundReversal = $accountLineSide === 'debit'
                    ? DB::table('financial_receivable_credit_note_refund_reversals as reversals')
                        ->join('financial_receivable_credit_note_refunds as refunds', function ($join): void {
                            $join->on('refunds.id', '=', 'reversals.refund_id')
                                ->on('refunds.tenant_id', '=', 'reversals.tenant_id')
                                ->on('refunds.workspace_id', '=', 'reversals.workspace_id');
                        })
                        ->where('reversals.tenant_id', $tenant->getKey())
                        ->where('reversals.workspace_id', $workspace->getKey())
                        ->where('reversals.reversal_journal_entry_id', $journalEntryId)
                        ->where('refunds.financial_account_id', $bank->financial_account_id)
                        ->first([
                            'refunds.currency',
                            'refunds.account_currency',
                            'refunds.amount',
                            'refunds.refund_base_amount as base_amount',
                            'reversals.created_at as paid_at',
                        ])
                    : null;

                $purchaseReturnRefund = $accountLineSide === 'debit'
                    ? DB::table('financial_purchase_return_refunds')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('journal_entry_id', $journalEntryId)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->first([
                            'currency',
                            'account_currency',
                            'amount',
                            'base_amount',
                            'created_at as paid_at',
                        ])
                    : null;

                $purchaseReturnRefundReversal = $accountLineSide === 'credit'
                    ? DB::table('financial_purchase_return_refund_reversals as reversals')
                        ->join('financial_purchase_return_refunds as refunds', function ($join): void {
                            $join->on('refunds.id', '=', 'reversals.refund_id')
                                ->on('refunds.tenant_id', '=', 'reversals.tenant_id')
                                ->on('refunds.workspace_id', '=', 'reversals.workspace_id');
                        })
                        ->where('reversals.tenant_id', $tenant->getKey())
                        ->where('reversals.workspace_id', $workspace->getKey())
                        ->where('reversals.reversal_journal_entry_id', $journalEntryId)
                        ->where('refunds.financial_account_id', $bank->financial_account_id)
                        ->first([
                            'refunds.currency',
                            'refunds.account_currency',
                            'refunds.amount',
                            'refunds.base_amount',
                            'reversals.created_at as paid_at',
                        ])
                    : null;

                $paymentMatches = false;
                foreach ([
                    $payablePayment,
                    $receivablePayment,
                    $payablePaymentReversal,
                    $receivablePaymentReversal,
                    $customerCreditRefund,
                    $immediateCreditNoteRefund,
                    $immediateCreditNoteRefundReversal,
                    $customerCreditRefundReversal,
                    $purchaseReturnRefund,
                    $purchaseReturnRefundReversal,
                ] as $payment) {
                    if (! $payment) {
                        continue;
                    }

                    $paymentCurrency = strtoupper((string) $payment->currency);
                    $accountCurrency = strtoupper((string) ($payment->account_currency ?? $paymentCurrency));
                    if ($accountCurrency !== strtoupper((string) $bank->currency)) {
                        continue;
                    }

                    $accountAmount = $paymentCurrency === $accountCurrency
                        ? (string) $payment->amount
                        : (
                            isset($payment->account_amount) && $payment->account_amount !== null
                                ? (string) $payment->account_amount
                                : (string) $payment->base_amount
                        );

                    if (Decimal::compare($accountAmount, $amount) === 0
                        && CarbonImmutable::parse($payment->paid_at, 'UTC')
                            ->setTimezone((string) $organization->timezone)
                            ->toDateString() === (string) $bank->transaction_date) {
                        $paymentMatches = true;
                        break;
                    }
                }

                if (! $legacyEntryMatches && ! $paymentMatches) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.ledger_entry_id" => 'سند دفترکل از نظر حساب بانکی، مبلغ، ارز، جهت و تاریخ محلی با مبلغ تخصیص سازگار نیست.',
                    ]);
                }

                $total = Decimal::add($total, $amount);
                $prepared[] = [
                    'journal_entry_id' => $journalEntryId,
                    'amount' => $amount,
                ];
            }

            if (Decimal::compare($total, $absoluteBankAmount) !== 0) {
                throw ValidationException::withMessages([
                    'allocations' => 'جمع تخصیص‌ها باید دقیقاً برابر قدرمطلق مبلغ تراکنش بانکی باشد.',
                ]);
            }

            $allocationIds = [];
            $journalEntryIds = [];
            foreach ($prepared as $allocation) {
                $allocationId = (int) DB::table('financial_bank_transaction_allocations')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'bank_transaction_id' => $bankTransactionId,
                    'journal_entry_id' => $allocation['journal_entry_id'],
                    'amount' => $allocation['amount'],
                    'created_by' => $actor->getKey(),
                    'allocated_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $allocationIds[] = $allocationId;
                $journalEntryIds[] = $allocation['journal_entry_id'];
            }

            DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionId)
                ->update([
                    'status' => 'matched',
                    'matched_by' => $actor->getKey(),
                    'matched_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.bank.transaction_allocated',
                'financial_bank_transaction',
                $bankTransactionId,
                [
                    'allocation_count' => count($allocationIds),
                    'allocation_ids' => $allocationIds,
                    'journal_entry_ids' => $journalEntryIds,
                    'amount' => $absoluteBankAmount,
                    'currency' => (string) $bank->currency,
                ],
            );

            return count($allocationIds);
        });
    }

    public function matchBankTransactionToCheque(
        int $workspaceId,
        int $bankTransactionId,
        User $actor,
    ): void {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);

        DB::transaction(function () use ($tenant, $workspace, $bankTransactionId, $actor): void {
            $bank = DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionId)
                ->lockForUpdate()
                ->first();

            abort_unless($bank, 404);

            // A committed bank-cheque match may be retried after a lost response.
            // Verify its immutable source evidence before bypassing period guards.
            if ($bank->status === 'matched') {
                if (! filled($bank->external_reference)) {
                    throw ValidationException::withMessages([
                        'transaction' => 'تراکنش تطبیق‌شده فاقد شماره مرجع چک است.',
                    ]);
                }

                $bankAccount = DB::table('financial_accounts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $bank->financial_account_id)
                    ->where('type', 'bank')
                    ->where('is_active', true)
                    ->first(['branch_id', 'currency']);

                abort_unless($bankAccount, 404);
                if (strtoupper((string) $bankAccount->currency) !== strtoupper((string) $bank->currency)) {
                    throw ValidationException::withMessages([
                        'transaction' => 'ارز تراکنش با ارز حساب بانکی فعال یکسان نیست.',
                    ]);
                }

                $branchScope = $this->financialBranchScope(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $actor,
                );
                $this->assertFinancialBranchAccess(
                    $bankAccount->branch_id === null ? null : (int) $bankAccount->branch_id,
                    $branchScope,
                );

                $expectedDirection = Decimal::compare((string) $bank->amount, '0') > 0
                    ? 'incoming'
                    : 'outgoing';

                if ($bank->matched_ledger_entry_id !== null) {
                    $paymentTable = $expectedDirection === 'outgoing'
                        ? 'financial_payable_payments'
                        : 'financial_receivable_payments';
                    $paymentTimestampColumn = $expectedDirection === 'outgoing' ? 'paid_at' : 'received_at';
                    $payment = DB::table($paymentTable)
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->where('journal_entry_id', $bank->matched_ledger_entry_id)
                        ->first([
                            'id',
                            'journal_entry_id',
                            'amount',
                            'currency',
                            'base_amount',
                            'account_currency',
                            'account_amount',
                            $paymentTimestampColumn,
                        ]);

                    if ($payment) {
                        $settledCheques = DB::table('financial_cheque_events as events')
                            ->join('financial_cheques as cheques', function ($join): void {
                                $join->on('cheques.id', '=', 'events.cheque_id')
                                    ->on('cheques.tenant_id', '=', 'events.tenant_id')
                                    ->on('cheques.workspace_id', '=', 'events.workspace_id');
                            })
                            ->where('events.tenant_id', $tenant->getKey())
                            ->where('events.workspace_id', $workspace->getKey())
                            ->where('events.event_key', 'settled')
                            ->where('events.note', 'payment_id:'.(int) $payment->id)
                            ->where('cheques.cheque_number', trim((string) $bank->external_reference))
                            ->where('cheques.direction', $expectedDirection)
                            ->where('cheques.financial_account_id', $bank->financial_account_id)
                            ->when($bankAccount->branch_id !== null, fn ($query) => $query->where('cheques.branch_id', $bankAccount->branch_id))
                            ->when($branchScope !== null, fn ($query) => $query->whereIn('cheques.branch_id', $branchScope))
                            ->orderBy('cheques.id')
                            ->limit(2)
                            ->get([
                                'cheques.id',
                                'cheques.branch_id',
                                'cheques.amount',
                                'cheques.currency',
                            ]);

                        if ($settledCheques->count() === 1) {
                            $cheque = $settledCheques->first();
                            $organization = $this->organization(
                                (int) $tenant->getKey(),
                                (int) $workspace->getKey(),
                            );
                            $paymentCurrency = strtoupper((string) $payment->currency);
                            $paymentAccountCurrency = strtoupper((string) ($payment->account_currency ?? $paymentCurrency));
                            $paymentBankAmount = $payment->account_amount !== null
                                ? (string) $payment->account_amount
                                : ($paymentCurrency === $paymentAccountCurrency ? (string) $payment->amount : null);
                            $paymentTimestamp = $payment->{$paymentTimestampColumn};
                            $entryBranchId = DB::table('ledger_entries')
                                ->where('tenant_id', $tenant->getKey())
                                ->where('workspace_id', $workspace->getKey())
                                ->where('id', $bank->matched_ledger_entry_id)
                                ->value('branch_id');

                            $singleMatchEvidenceIsConsistent = $paymentBankAmount !== null
                                && $paymentAccountCurrency === strtoupper((string) $bank->currency)
                                && $paymentCurrency === strtoupper((string) $cheque->currency)
                                && Decimal::compare((string) $payment->amount, (string) $cheque->amount) === 0
                                && Decimal::compare($paymentBankAmount, ltrim((string) $bank->amount, '-')) === 0
                                && CarbonImmutable::parse($paymentTimestamp, 'UTC')
                                    ->setTimezone((string) $organization->timezone)
                                    ->toDateString() === (string) $bank->transaction_date
                                && (int) ($entryBranchId ?? 0) === (int) ($cheque->branch_id ?? 0)
                                && ($bankAccount->branch_id === null
                                    || (int) $bankAccount->branch_id === (int) ($cheque->branch_id ?? 0));

                            if (! $singleMatchEvidenceIsConsistent) {
                                throw ValidationException::withMessages([
                                    'transaction' => 'شواهد پرداخت، ارز، مبلغ، تاریخ یا شعبه با تطبیق قبلی چک یکسان نیست.',
                                ]);
                            }

                            $this->assertFinancialBranchAccess(
                                $cheque->branch_id === null
                                    ? null
                                    : (int) $cheque->branch_id,
                                $branchScope,
                            );

                            $this->matchBankTransaction(
                                (int) $workspace->getKey(),
                                $bankTransactionId,
                                (int) $bank->matched_ledger_entry_id,
                                $actor,
                            );

                            return;
                        }
                    }

                    throw ValidationException::withMessages([
                        'transaction' => 'تطبیق قبلی به تسویه چک متناظر و یکتا متصل نیست؛ تطبیق خودکار مجدد مجاز نیست.',
                    ]);
                }

                $reconciliation = DB::table('financial_bank_cheque_reconciliations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('bank_transaction_id', $bankTransactionId)
                    ->first();

                if (! $reconciliation) {
                    throw ValidationException::withMessages([
                        'transaction' => 'شواهد تطبیق چندسندی چک برای این ردیف بانکی پیدا نشد.',
                    ]);
                }

                $cheque = DB::table('financial_cheques')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $reconciliation->cheque_id)
                    ->where('cheque_number', trim((string) $bank->external_reference))
                    ->where('direction', $expectedDirection)
                    ->where('financial_account_id', $bank->financial_account_id)
                    ->first(['id', 'branch_id', 'amount', 'currency']);

                if (! $cheque
                    || (int) $reconciliation->cheque_id !== (int) $cheque->id
                    || (int) $reconciliation->settlement_sequence < 1
                    || (string) $reconciliation->direction !== $expectedDirection
                    || strtoupper((string) $reconciliation->currency) !== strtoupper((string) $bank->currency)
                    || Decimal::compare((string) $reconciliation->amount, ltrim((string) $bank->amount, '-')) !== 0
                    || (int) $reconciliation->allocation_count < 1
                    || ($bankAccount->branch_id !== null
                        && (int) ($cheque->branch_id ?? 0) !== (int) $bankAccount->branch_id)
                    || ($reconciliation->branch_id === null
                        ? $cheque->branch_id !== null
                        : (int) $reconciliation->branch_id !== (int) ($cheque->branch_id ?? 0))) {
                    throw ValidationException::withMessages([
                        'transaction' => 'سربرگ تطبیق چک با شماره مرجع، حساب، شعبه، جهت یا مبلغ تراکنش بانکی سازگار نیست.',
                    ]);
                }

                $this->assertFinancialBranchAccess(
                    $cheque->branch_id === null ? null : (int) $cheque->branch_id,
                    $branchScope,
                );

                $allocations = DB::table('financial_cheque_settlement_allocations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('cheque_id', $cheque->id)
                    ->where('settlement_sequence', (int) $reconciliation->settlement_sequence)
                    ->orderBy('id')
                    ->get(['id', 'journal_entry_id', 'payment_id', 'amount', 'currency', 'direction']);
                $reconciliationItems = DB::table('financial_bank_cheque_reconciliation_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('reconciliation_id', $reconciliation->id)
                    ->orderBy('allocation_id')
                    ->get(['allocation_id', 'journal_entry_id', 'amount']);

                if ($allocations->count() !== (int) $reconciliation->allocation_count
                    || $reconciliationItems->count() !== (int) $reconciliation->allocation_count) {
                    throw ValidationException::withMessages([
                        'transaction' => 'تعداد تخصیص‌های تسویه با شواهد تطبیق بانکی برابر نیست.',
                    ]);
                }

                $reconciliationItemMap = $reconciliationItems->keyBy('allocation_id');
                $reconciledBankTotal = '0.0000';
                $allocationTotal = '0.0000';
                $organization = $this->organization(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                );
                $paymentTable = $expectedDirection === 'outgoing'
                    ? 'financial_payable_payments'
                    : 'financial_receivable_payments';
                $paymentTimestampColumn = $expectedDirection === 'outgoing' ? 'paid_at' : 'received_at';

                foreach ($allocations as $allocation) {
                    $item = $reconciliationItemMap->get((int) $allocation->id);
                    $payment = DB::table($paymentTable)
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $allocation->payment_id)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->first([
                            'journal_entry_id',
                            'amount',
                            'currency',
                            'base_amount',
                            'account_currency',
                            'account_amount',
                            $paymentTimestampColumn,
                        ]);

                    if (! $item
                        || (int) $allocation->journal_entry_id !== (int) $item->journal_entry_id
                        || ! $payment
                        || (int) $payment->journal_entry_id !== (int) $allocation->journal_entry_id
                        || strtolower((string) $allocation->direction) !== $expectedDirection
                        || strtoupper((string) $allocation->currency) !== strtoupper((string) $cheque->currency)
                        || Decimal::compare((string) $allocation->amount, '0') <= 0
                        || strtoupper((string) $payment->currency) !== strtoupper((string) $allocation->currency)
                        || Decimal::compare((string) $payment->amount, (string) $allocation->amount) !== 0
                        || strtoupper((string) ($payment->account_currency ?? $payment->currency)) !== strtoupper((string) $bank->currency)
                        || Decimal::compare((string) $item->amount, '0') <= 0) {
                        throw ValidationException::withMessages([
                            'transaction' => 'یکی از اقلام تطبیق چک به پرداخت یا تخصیص تغییرناپذیر متناظر متصل نیست.',
                        ]);
                    }

                    $paymentCurrency = strtoupper((string) $payment->currency);
                    $paymentAccountCurrency = strtoupper((string) ($payment->account_currency ?? $paymentCurrency));
                    $paymentBankAmount = $payment->account_amount !== null
                        ? (string) $payment->account_amount
                        : ($paymentAccountCurrency === $paymentCurrency ? (string) $payment->amount : null);
                    $paymentTimestamp = $payment->{$paymentTimestampColumn};
                    $entryBranchId = DB::table('ledger_entries')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $allocation->journal_entry_id)
                        ->value('branch_id');

                    if ($paymentBankAmount === null
                        || Decimal::compare($paymentBankAmount, '0') <= 0
                        || Decimal::compare($paymentBankAmount, (string) $item->amount) !== 0
                        || CarbonImmutable::parse($paymentTimestamp, 'UTC')
                            ->setTimezone((string) $organization->timezone)
                            ->toDateString() !== (string) $bank->transaction_date
                        || (int) ($entryBranchId ?? 0) !== (int) ($cheque->branch_id ?? 0)) {
                        throw ValidationException::withMessages([
                            'transaction' => 'مبلغ معادل، تاریخ یا شعبه یکی از پرداخت‌های تخصیص‌یافته با تطبیق قبلی چک سازگار نیست.',
                        ]);
                    }

                    $allocationTotal = Decimal::add($allocationTotal, (string) $allocation->amount);
                    $reconciledBankTotal = Decimal::add($reconciledBankTotal, (string) $item->amount);
                }

                if (Decimal::compare($allocationTotal, (string) $cheque->amount) !== 0) {
                    throw ValidationException::withMessages([
                        'transaction' => 'جمع تخصیص‌های تاریخی با مبلغ چک برابر نیست.',
                    ]);
                }

                if (Decimal::compare($reconciledBankTotal, ltrim((string) $bank->amount, '-')) !== 0) {
                    throw ValidationException::withMessages([
                        'transaction' => 'جمع شواهد تطبیق چک با مبلغ تراکنش بانکی برابر نیست.',
                    ]);
                }

                $settlementEvent = DB::table('financial_cheque_events')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('cheque_id', $cheque->id)
                    ->where('event_key', 'settled')
                    ->orderBy('id')
                    ->offset((int) $reconciliation->settlement_sequence - 1)
                    ->first(['note']);

                $settlementEventMatches = $settlementEvent
                    && (
                        (string) $settlementEvent->note === 'allocation_count:'.(int) $reconciliation->allocation_count
                        || (
                            (int) $reconciliation->allocation_count === 1
                            && (string) $settlementEvent->note === 'payment_id:'.(int) $allocations->first()->payment_id
                        )
                    );

                if (! $settlementEventMatches) {
                    throw ValidationException::withMessages([
                        'transaction' => 'رویداد تسویه متناظر با شواهد تخصیص چک پیدا نشد.',
                    ]);
                }

                return;
            }

            $this->assertBankTransactionPeriodOpen(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $bank->financial_account_id,
                (string) $bank->transaction_date,
            );

            if ($bank->status !== 'unmatched'
                || $bank->matched_ledger_entry_id !== null
                || ! filled($bank->external_reference)) {
                throw ValidationException::withMessages([
                    'transaction' => 'تراکنش باید تطبیق‌نیافته و دارای شماره مرجع چک باشد.',
                ]);
            }

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first(['role']);
            abort_unless($membership, 403);

            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bank->financial_account_id)
                ->where('type', 'bank')
                ->where('is_active', true)
                ->first(['branch_id']);
            abort_unless($account, 404);

            $branchScope = $this->financialBranchScope(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $actor,
            );
            $this->assertFinancialBranchAccess(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );

            $bankAmount = (string) $bank->amount;
            $bankIsCredit = Decimal::compare($bankAmount, '0') > 0;
            $absoluteBankAmount = str_starts_with($bankAmount, '-')
                ? substr($bankAmount, 1)
                : $bankAmount;
            $expectedDirection = $bankIsCredit ? 'incoming' : 'outgoing';

            $matchingCheques = DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('cheque_number', trim((string) $bank->external_reference))
                ->where('direction', $expectedDirection)
                ->where('financial_account_id', $bank->financial_account_id)
                ->where('status', 'cleared')
                ->when($account->branch_id !== null, fn ($query) => $query->where('branch_id', $account->branch_id))
                ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
                ->orderBy('id')
                ->lockForUpdate()
                ->limit(2)
                ->get();

            if ($matchingCheques->isEmpty()) {
                throw ValidationException::withMessages([
                    'cheque' => 'چک تسویه‌شده‌ای با شماره مرجع، حساب بانکی و ارز این تراکنش پیدا نشد.',
                ]);
            }

            if ($matchingCheques->count() !== 1) {
                throw ValidationException::withMessages([
                    'cheque' => 'شماره مرجع چک یکتا نیست؛ برای جلوگیری از تطبیق اشتباه، یک چک مشخص را با شناسه دفترکل به‌صورت دستی تطبیق دهید.',
                ]);
            }

            $cheque = $matchingCheques->first();

            $directionMatches = ($cheque->direction === 'incoming' && $bankIsCredit)
                || ($cheque->direction === 'outgoing' && ! $bankIsCredit);

            if (! $directionMatches) {
                throw ValidationException::withMessages([
                    'cheque' => 'جهت چک باید با علامت مبلغ تراکنش بانکی مطابقت داشته باشد.',
                ]);
            }

            if ($branchScope !== null
                && ($cheque->branch_id === null || ! in_array((int) $cheque->branch_id, $branchScope, true))) {
                abort(403, 'دسترسی به چک این شعبه برای شما مجاز نیست.');
            }

            if ($account->branch_id !== null
                && (int) $account->branch_id !== (int) ($cheque->branch_id ?? 0)) {
                throw ValidationException::withMessages([
                    'cheque' => 'شعبه چک با شعبه حساب بانکی سازگار نیست.',
                ]);
            }

            $organization = $this->organization(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
            );

            $settlementEvent = DB::table('financial_cheque_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('cheque_id', $cheque->id)
                ->where('event_key', 'settled')
                ->orderByDesc('id')
                ->first(['note']);

            $allocations = DB::table('financial_cheque_settlement_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('cheque_id', $cheque->id)
                ->where('settlement_sequence', max(1, (int) ($cheque->settlement_revision ?? 0)))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($allocations->isNotEmpty()) {
                $priorReconciliation = DB::table('financial_bank_cheque_reconciliations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('cheque_id', $cheque->id)
                    ->where('settlement_sequence', max(1, (int) ($cheque->settlement_revision ?? 0)))
                    ->lockForUpdate()
                    ->first(['id']);

                if ($priorReconciliation) {
                    throw ValidationException::withMessages([
                        'cheque' => 'تسویه این نسخه از چک قبلاً با تراکنش بانکی تطبیق داده شده است.',
                    ]);
                }

                $settlementEventMatches = false;
                if ($settlementEvent && is_string($settlementEvent->note)) {
                    if ($allocations->count() === 1) {
                        $singleAllocation = $allocations->first();
                        $settlementEventMatches = $settlementEvent->note === 'payment_id:'.(int) $singleAllocation->payment_id
                            || $settlementEvent->note === 'allocation_count:1';
                    } elseif (preg_match('/^allocation_count:([1-9][0-9]*)$/', $settlementEvent->note, $allocationMatches) === 1) {
                        $settlementEventMatches = (int) $allocationMatches[1] === $allocations->count();
                    }
                }

                if (! $settlementEventMatches) {
                    throw ValidationException::withMessages([
                        'cheque' => 'تاریخچه تخصیص‌های چک با رویداد تسویه سازگار نیست.',
                    ]);
                }

                $allocationTotal = '0.0000';
                $bankAllocationTotal = '0.0000';
                $bankAmountsByAllocation = [];
                $journalIds = [];
                foreach ($allocations as $allocation) {
                    if (strtoupper((string) $allocation->currency) !== strtoupper((string) $cheque->currency)
                        || (string) $allocation->direction !== (string) $cheque->direction
                        || Decimal::compare((string) $allocation->amount, '0') <= 0) {
                        throw ValidationException::withMessages([
                            'cheque' => 'یکی از تخصیص‌های چک دارای ارز، جهت یا مبلغ ناسازگار است.',
                        ]);
                    }

                    $allocationTotal = Decimal::add($allocationTotal, (string) $allocation->amount);
                    $journalIds[] = (int) $allocation->journal_entry_id;

                    $paymentTable = $cheque->direction === 'outgoing'
                        ? 'financial_payable_payments'
                        : 'financial_receivable_payments';
                    $paymentTimestampColumn = $cheque->direction === 'outgoing' ? 'paid_at' : 'received_at';
                    $payment = DB::table($paymentTable)
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $allocation->payment_id)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->lockForUpdate()
                        ->first([
                            'journal_entry_id',
                            'amount',
                            'currency',
                            'base_amount',
                            'account_currency',
                            'account_amount',
                            'reversed_at',
                            $paymentTimestampColumn,
                        ]);

                    if (! $payment
                        || $payment->reversed_at !== null
                        || (int) $payment->journal_entry_id !== (int) $allocation->journal_entry_id
                        || strtoupper((string) $payment->currency) !== strtoupper((string) $allocation->currency)
                        || Decimal::compare((string) $payment->amount, (string) $allocation->amount) !== 0) {
                        throw ValidationException::withMessages([
                            'cheque' => 'پرداخت یکی از تخصیص‌های چک معتبر یا فعال نیست.',
                        ]);
                    }

                    $paymentCurrency = strtoupper((string) $payment->currency);
                    $accountCurrency = strtoupper((string) ($payment->account_currency ?? $paymentCurrency));
                    if ($accountCurrency !== strtoupper((string) $bank->currency)) {
                        throw ValidationException::withMessages([
                            'cheque' => 'ارز حساب بانکی با ارز حساب دریافت/پرداخت ثبت‌شده برای یکی از تخصیص‌ها سازگار نیست.',
                        ]);
                    }

                    $bankAccountAmount = $payment->account_amount !== null
                        ? (string) $payment->account_amount
                        : ($accountCurrency === $paymentCurrency ? (string) $payment->amount : null);

                    if ($bankAccountAmount === null || Decimal::compare($bankAccountAmount, '0') <= 0) {
                        throw ValidationException::withMessages([
                            'cheque' => 'مبلغ معادل یکی از تخصیص‌ها در ارز حساب بانکی معتبر نیست.',
                        ]);
                    }

                    $paymentTimestamp = $payment->{$paymentTimestampColumn};
                    if (CarbonImmutable::parse($paymentTimestamp, 'UTC')
                        ->setTimezone((string) $organization->timezone)
                        ->toDateString() !== (string) $bank->transaction_date) {
                        throw ValidationException::withMessages([
                            'cheque' => 'تاریخ محلی پرداخت یکی از تخصیص‌ها با تاریخ تراکنش بانکی یکسان نیست.',
                        ]);
                    }

                    $bankAllocationTotal = Decimal::add($bankAllocationTotal, $bankAccountAmount);
                    $bankAmountsByAllocation[(int) $allocation->id] = $bankAccountAmount;

                    $entry = DB::table('ledger_entries')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $allocation->journal_entry_id)
                        ->lockForUpdate()
                        ->first(['branch_id']);

                    if (! $entry || (int) ($entry->branch_id ?? 0) !== (int) ($cheque->branch_id ?? 0)) {
                        throw ValidationException::withMessages([
                            'cheque' => 'سند دفترکل یکی از تخصیص‌ها به محدوده شعبه چک تعلق ندارد.',
                        ]);
                    }
                }

                if (Decimal::compare($allocationTotal, (string) $cheque->amount) !== 0) {
                    throw ValidationException::withMessages([
                        'cheque' => 'جمع تخصیص‌های ثبت‌شده با مبلغ چک برابر نیست.',
                    ]);
                }

                if (Decimal::compare($bankAllocationTotal, $absoluteBankAmount) !== 0) {
                    throw ValidationException::withMessages([
                        'transaction' => 'جمع مبالغ تخصیص‌ها در ارز حساب بانکی با ردیف صورت‌حساب بانکی برابر نیست.',
                    ]);
                }

                $alreadyMatched = DB::table('financial_bank_transactions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn('matched_ledger_entry_id', $journalIds)
                    ->exists();

                $alreadyAllocated = DB::table('financial_bank_transaction_allocations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn('journal_entry_id', $journalIds)
                    ->exists();

                $alreadyChequeReconciled = DB::table('financial_bank_cheque_reconciliation_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn('journal_entry_id', $journalIds)
                    ->exists();

                if ($alreadyMatched || $alreadyAllocated || $alreadyChequeReconciled) {
                    throw ValidationException::withMessages([
                        'transaction' => 'یکی از اسناد تخصیص این چک قبلاً با تراکنش بانکی دیگری تطبیق داده شده است.',
                    ]);
                }

                $reconciliationId = (int) DB::table('financial_bank_cheque_reconciliations')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $cheque->branch_id,
                    'bank_transaction_id' => $bankTransactionId,
                    'cheque_id' => $cheque->id,
                    'settlement_sequence' => max(1, (int) ($cheque->settlement_revision ?? 0)),
                    'direction' => (string) $cheque->direction,
                    'allocation_count' => $allocations->count(),
                    'amount' => $absoluteBankAmount,
                    'currency' => (string) $bank->currency,
                    'created_by' => $actor->getKey(),
                    'matched_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach ($allocations as $allocation) {
                    DB::table('financial_bank_cheque_reconciliation_items')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'reconciliation_id' => $reconciliationId,
                        'allocation_id' => $allocation->id,
                        'journal_entry_id' => $allocation->journal_entry_id,
                        'amount' => $bankAmountsByAllocation[(int) $allocation->id],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('financial_bank_transactions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $bankTransactionId)
                    ->update([
                        'status' => 'matched',
                        'matched_by' => $actor->getKey(),
                        'matched_at' => now(),
                        'updated_at' => now(),
                    ]);

                $this->audit(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $actor->getKey(),
                    'financial.bank.cheque_reconciled',
                    'financial_bank_transaction',
                    $bankTransactionId,
                    [
                        'cheque_id' => (int) $cheque->id,
                        'reconciliation_id' => $reconciliationId,
                        'settlement_sequence' => max(1, (int) ($cheque->settlement_revision ?? 0)),
                        'allocation_count' => $allocations->count(),
                        'journal_entry_ids' => $journalIds,
                        'amount' => $absoluteBankAmount,
                        'currency' => (string) $bank->currency,
                    ],
                );

                return;
            }

            if (! $settlementEvent
                || ! is_string($settlementEvent->note)
                || preg_match('/^payment_id:([1-9][0-9]*)$/', $settlementEvent->note, $matches) !== 1) {
                throw ValidationException::withMessages([
                    'cheque' => 'شناسه پرداخت تسویه چک در تاریخچه معتبر نیست.',
                ]);
            }

            $paymentId = (int) $matches[1];
            $paymentRow = DB::table($cheque->direction === 'outgoing'
                    ? 'financial_payable_payments'
                    : 'financial_receivable_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $paymentId)
                ->first(['journal_entry_id']);

            if (! $paymentRow || $paymentRow->journal_entry_id === null) {
                throw ValidationException::withMessages([
                    'cheque' => 'سند دفترکل پرداخت تسویه چک پیدا نشد.',
                ]);
            }

            $alreadyAllocated = DB::table('financial_bank_transaction_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('journal_entry_id', $paymentRow->journal_entry_id)
                ->exists();

            if ($alreadyAllocated) {
                throw ValidationException::withMessages([
                    'cheque' => 'پرداخت این چک قبلاً در تطبیق بانکی دیگری استفاده شده است.',
                ]);
            }

            $paymentTable = $cheque->direction === 'outgoing'
                ? 'financial_payable_payments'
                : 'financial_receivable_payments';
            $payment = DB::table($paymentTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $paymentId)
                ->where('financial_account_id', $bank->financial_account_id)
                ->first(['journal_entry_id']);

            if (! $payment || $payment->journal_entry_id === null) {
                throw ValidationException::withMessages([
                    'cheque' => 'سند دفترکل پرداخت تسویه چک پیدا نشد.',
                ]);
            }

            $this->matchBankTransaction(
                (int) $workspace->getKey(),
                $bankTransactionId,
                (int) $payment->journal_entry_id,
                $actor,
            );
        });
    }

    public function analytics(int $workspaceId, User $actor, array $filters = [], bool $initializeChart = true): array
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, false, 'reports.view');
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $payrollBranchScope = $this->payrollCompensationBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());

        if ($initializeChart) {
            $this->chart->ensure($workspace, $actor);
        } else {
            $this->assertChartMappingsReady((int) $tenant->getKey(), (int) $workspace->getKey());
        }

        $fromUtc = ! empty($filters['from'])
            ? CarbonImmutable::parse($filters['from'], $organization->timezone)->startOfDay()->utc()->toDateTimeString()
            : null;
        $toExclusiveUtc = ! empty($filters['to'])
            ? CarbonImmutable::parse($filters['to'], $organization->timezone)->addDay()->startOfDay()->utc()->toDateTimeString()
            : null;

        $baseQuery = DB::table('ledger_lines as lines')
            ->join('ledger_entries as entries', function ($join): void {
                $join->on('entries.id', '=', 'lines.ledger_entry_id')
                    ->on('entries.tenant_id', '=', 'lines.tenant_id')
                    ->on('entries.workspace_id', '=', 'lines.workspace_id');
            })
            ->join('financial_chart_accounts as accounts', function ($join): void {
                $join->on('accounts.tenant_id', '=', 'lines.tenant_id')
                    ->on('accounts.workspace_id', '=', 'lines.workspace_id')
                    ->whereRaw(
                        'accounts.id = COALESCE(
                            lines.chart_account_id,
                            (
                                SELECT mapped_account.id
                                FROM financial_chart_accounts AS mapped_account
                                WHERE mapped_account.tenant_id = lines.tenant_id
                                    AND mapped_account.workspace_id = lines.workspace_id
                                    AND mapped_account.financial_account_id = lines.financial_account_id
                                LIMIT 1
                            ),
                            (
                                SELECT mapped_category.id
                                FROM financial_chart_accounts AS mapped_category
                                WHERE mapped_category.tenant_id = lines.tenant_id
                                    AND mapped_category.workspace_id = lines.workspace_id
                                    AND mapped_category.financial_category_id = lines.category_id
                                LIMIT 1
                            )
                        )',
                    );
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('entries.branch_id', $branchScope));

        $periodQuery = (clone $baseQuery)
            ->when($fromUtc !== null, fn ($builder) => $builder->where('entries.occurred_at', '>=', $fromUtc))
            ->when($toExclusiveUtc !== null, fn ($builder) => $builder->where('entries.occurred_at', '<', $toExclusiveUtc));

        $balanceQuery = (clone $baseQuery)
            ->when($toExclusiveUtc !== null, fn ($builder) => $builder->where('entries.occurred_at', '<', $toExclusiveUtc));

        $summarize = static function ($builder): Collection {
            $totals = [];

            $builder
                ->select([
                    'lines.id as line_id',
                    'lines.side',
                    'lines.amount',
                    'accounts.id as account_id',
                    'accounts.code',
                    'accounts.name',
                    'accounts.account_type',
                    'accounts.normal_side',
                    'entries.currency',
                ])
                ->chunkById(500, function ($lines) use (&$totals): void {
                    foreach ($lines as $line) {
                        $accountId = (int) $line->account_id;
                        $currency = strtoupper((string) $line->currency);
                        $key = $accountId.':'.$currency;

                        $totals[$key] ??= [
                            'id' => $accountId,
                            'code' => (string) $line->code,
                            'name' => (string) $line->name,
                            'type' => (string) $line->account_type,
                            'normalSide' => (string) $line->normal_side,
                            'currency' => $currency,
                            'debit' => '0.0000',
                            'credit' => '0.0000',
                        ];

                        if ($line->side === 'debit') {
                            $totals[$key]['debit'] = Decimal::add(
                                $totals[$key]['debit'],
                                (string) $line->amount,
                            );
                        } elseif ($line->side === 'credit') {
                            $totals[$key]['credit'] = Decimal::add(
                                $totals[$key]['credit'],
                                (string) $line->amount,
                            );
                        }
                    }
                }, 'lines.id', 'line_id');

            $rows = array_map(static function (array $row): array {
                $balance = $row['normalSide'] === 'debit'
                    ? (Decimal::compare($row['debit'], $row['credit']) >= 0
                        ? Decimal::subtract($row['debit'], $row['credit'])
                        : '-'.Decimal::subtract($row['credit'], $row['debit']))
                    : (Decimal::compare($row['credit'], $row['debit']) >= 0
                        ? Decimal::subtract($row['credit'], $row['debit'])
                        : '-'.Decimal::subtract($row['debit'], $row['credit']));

                unset($row['normalSide']);
                $row['balance'] = $balance;

                return $row;
            }, array_values($totals));

            usort($rows, static fn (array $left, array $right): int => [
                $left['code'],
                $left['currency'],
            ] <=> [
                $right['code'],
                $right['currency'],
            ]);

            return collect($rows);
        };

        $trialBalance = $summarize(clone $balanceQuery);
        $periodAccounts = $summarize(clone $periodQuery);

        $profitLoss = $periodAccounts->whereIn('type', ['income', 'expense'])->values();
        $profitLossTotals = [];
        foreach ($profitLoss as $row) {
            $currency = (string) $row['currency'];
            $profitLossTotals[$currency] ??= [
                'currency' => $currency,
                'income' => '0.0000',
                'expense' => '0.0000',
            ];

            if ($row['type'] === 'income') {
                $profitLossTotals[$currency]['income'] = Decimal::add(
                    $profitLossTotals[$currency]['income'],
                    (string) $row['balance'],
                );
            } else {
                $profitLossTotals[$currency]['expense'] = Decimal::add(
                    $profitLossTotals[$currency]['expense'],
                    (string) $row['balance'],
                );
            }
        }

        $profitLossByCurrency = array_values(array_map(static function (array $totals): array {
            $totals['net'] = Decimal::compare($totals['income'], $totals['expense']) >= 0
                ? Decimal::subtract($totals['income'], $totals['expense'])
                : '-'.Decimal::subtract($totals['expense'], $totals['income']);

            return $totals;
        }, $profitLossTotals));

        // Compare an explicitly selected interval with the immediately
        // preceding interval of the same inclusive calendar-day length.
        // Each currency remains independent; no implicit FX conversion is used.
        $profitLossComparison = null;
        if (! empty($filters['from']) && ! empty($filters['to'])) {
            $selectedStart = CarbonImmutable::parse(
                (string) $filters['from'],
                (string) $organization->timezone,
            )->startOfDay();
            $selectedEnd = CarbonImmutable::parse(
                (string) $filters['to'],
                (string) $organization->timezone,
            )->startOfDay();

            if ($selectedEnd->lessThan($selectedStart)) {
                throw ValidationException::withMessages([
                    'to' => 'تاریخ پایان دوره باید پس از تاریخ شروع باشد.',
                ]);
            }

            // Count calendar dates in UTC so a daylight-saving transition
            // cannot shorten a two-day reporting interval to one full day.
            $selectedStartDate = CarbonImmutable::parse((string) $filters['from'], 'UTC')->startOfDay();
            $selectedEndDate = CarbonImmutable::parse((string) $filters['to'], 'UTC')->startOfDay();
            $periodDays = (int) $selectedStartDate->diffInDays($selectedEndDate) + 1;
            $comparisonEnd = $selectedStart->subDay();
            $comparisonStart = $comparisonEnd->subDays($periodDays - 1);
            $comparisonStartUtc = $comparisonStart->startOfDay()->utc()->toDateTimeString();
            $comparisonEndExclusiveUtc = $comparisonEnd->addDay()->startOfDay()->utc()->toDateTimeString();

            $comparisonAccounts = $summarize(
                (clone $baseQuery)
                    ->where('entries.occurred_at', '>=', $comparisonStartUtc)
                    ->where('entries.occurred_at', '<', $comparisonEndExclusiveUtc),
            );

            $previousTotals = [];
            foreach ($comparisonAccounts->whereIn('type', ['income', 'expense'])->values() as $row) {
                $currency = (string) $row['currency'];
                $previousTotals[$currency] ??= [
                    'income' => '0.0000',
                    'expense' => '0.0000',
                ];

                $key = $row['type'] === 'income' ? 'income' : 'expense';
                $previousTotals[$currency][$key] = Decimal::add(
                    $previousTotals[$currency][$key],
                    (string) $row['balance'],
                );
            }

            $currentTotals = collect($profitLossByCurrency)->keyBy('currency');
            $currencies = array_values(array_unique(array_merge(
                array_keys($previousTotals),
                $currentTotals->keys()->all(),
            )));
            sort($currencies, SORT_STRING);

            $negateDecimal = static fn (string $value): string => str_starts_with($value, '-')
                ? substr($value, 1)
                : '-'.$value;

            $comparisonRows = [];
            foreach ($currencies as $currency) {
                $previous = $previousTotals[$currency] ?? [
                    'income' => '0.0000',
                    'expense' => '0.0000',
                ];
                $current = $currentTotals->get($currency) ?? [
                    'income' => '0.0000',
                    'expense' => '0.0000',
                    'net' => '0.0000',
                ];
                $previousNet = Decimal::add(
                    $previous['income'],
                    $negateDecimal($previous['expense']),
                );
                $currentNet = (string) $current['net'];

                $comparisonRows[] = [
                    'currency' => $currency,
                    'previousIncome' => $previous['income'],
                    'currentIncome' => $current['income'],
                    'incomeChange' => Decimal::add(
                        (string) $current['income'],
                        $negateDecimal($previous['income']),
                    ),
                    'previousExpense' => $previous['expense'],
                    'currentExpense' => $current['expense'],
                    'expenseChange' => Decimal::add(
                        (string) $current['expense'],
                        $negateDecimal($previous['expense']),
                    ),
                    'previousNet' => $previousNet,
                    'currentNet' => $currentNet,
                    'netChange' => Decimal::add($currentNet, $negateDecimal($previousNet)),
                ];
            }

            $profitLossComparison = [
                'from' => $comparisonStart->toDateString(),
                'to' => $comparisonEnd->toDateString(),
                'periodDays' => $periodDays,
                'byCurrency' => $comparisonRows,
            ];
        }

        $baseCurrency = strtoupper((string) $organization->currency);
        $baseProfitLoss = collect($profitLossByCurrency)->firstWhere('currency', $baseCurrency)
            ?? ['currency' => $baseCurrency, 'income' => '0.0000', 'expense' => '0.0000', 'net' => '0.0000'];
        $incomeTotal = $baseProfitLoss['income'];
        $expenseTotal = $baseProfitLoss['expense'];

        // The balance sheet is reported in the organization's base currency.
        // Foreign-currency legacy ledger entries remain visible in the trial balance
        // and profit/loss breakdown, but are never added together without FX conversion.
        $baseTrialBalance = $trialBalance->where('currency', $baseCurrency)->values();
        $assetTotal = '0.0000';
        $liabilityTotal = '0.0000';
        $equityTotal = '0.0000';
        $cumulativeIncome = '0.0000';
        $cumulativeExpense = '0.0000';
        foreach ($baseTrialBalance as $row) {
            $amount = (string) $row['balance'];
            if ($row['type'] === 'asset') {
                $assetTotal = Decimal::add($assetTotal, $amount);
            } elseif ($row['type'] === 'liability') {
                $liabilityTotal = Decimal::add($liabilityTotal, $amount);
            } elseif ($row['type'] === 'equity') {
                $equityTotal = Decimal::add($equityTotal, $amount);
            } elseif ($row['type'] === 'income') {
                $cumulativeIncome = Decimal::add($cumulativeIncome, $amount);
            } elseif ($row['type'] === 'expense') {
                $cumulativeExpense = Decimal::add($cumulativeExpense, $amount);
            }
        }
        $currentEarnings = Decimal::compare($cumulativeIncome, $cumulativeExpense) >= 0
            ? Decimal::subtract($cumulativeIncome, $cumulativeExpense)
            : '-'.Decimal::subtract($cumulativeExpense, $cumulativeIncome);

        $balanceSheetByCurrency = [];
        foreach ($trialBalance->groupBy('currency') as $currency => $rows) {
            $totals = [
                'currency' => (string) $currency,
                'assets' => '0.0000',
                'liabilities' => '0.0000',
                'equity' => '0.0000',
                'income' => '0.0000',
                'expense' => '0.0000',
            ];

            foreach ($rows as $row) {
                $amount = (string) $row['balance'];
                if ($row['type'] === 'asset') {
                    $totals['assets'] = Decimal::add($totals['assets'], $amount);
                } elseif ($row['type'] === 'liability') {
                    $totals['liabilities'] = Decimal::add($totals['liabilities'], $amount);
                } elseif ($row['type'] === 'equity') {
                    $totals['equity'] = Decimal::add($totals['equity'], $amount);
                } elseif ($row['type'] === 'income') {
                    $totals['income'] = Decimal::add($totals['income'], $amount);
                } elseif ($row['type'] === 'expense') {
                    $totals['expense'] = Decimal::add($totals['expense'], $amount);
                }
            }

            $totals['currentEarnings'] = Decimal::compare($totals['income'], $totals['expense']) >= 0
                ? Decimal::subtract($totals['income'], $totals['expense'])
                : '-'.Decimal::subtract($totals['expense'], $totals['income']);
            $totals['liabilitiesAndEquity'] = Decimal::add(
                Decimal::add($totals['liabilities'], $totals['equity']),
                $totals['currentEarnings'],
            );
            unset($totals['income'], $totals['expense']);
            $balanceSheetByCurrency[] = $totals;
        }

        $agingPayablesQuery = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('status', ['open', 'partially_paid'])
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope));
        $this->constrainPayrollPayableVisibility($agingPayablesQuery, $payrollBranchScope);
        $agingPayables = $agingPayablesQuery
            ->orderBy('due_date')
            ->get(['id', 'document_number', 'currency', 'total_amount', 'paid_amount', 'due_date'])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'number' => $row->document_number,
                'currency' => $row->currency,
                'remaining' => Decimal::subtract((string) $row->total_amount, (string) $row->paid_amount),
                'dueDate' => $row->due_date,
                'daysOverdue' => max(0, CarbonImmutable::parse($row->due_date, $organization->timezone)->startOfDay()->diffInDays(CarbonImmutable::now($organization->timezone)->startOfDay(), false)),
            ]);

        $agingReceivables = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('status', ['open', 'partially_paid'])
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->orderBy('due_date')
            ->get(['id', 'document_number', 'currency', 'total_amount', 'received_amount', 'credited_amount', 'due_date'])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'number' => $row->document_number,
                'currency' => $row->currency,
                'remaining' => Decimal::subtract(
                    Decimal::subtract((string) $row->total_amount, (string) $row->received_amount),
                    (string) $row->credited_amount,
                ),
                'dueDate' => $row->due_date,
                'daysOverdue' => max(0, CarbonImmutable::parse($row->due_date, $organization->timezone)->startOfDay()->diffInDays(CarbonImmutable::now($organization->timezone)->startOfDay(), false)),
            ]);

        $bankBalances = $this->analyticsBankBalances(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $branchScope,
            (string) $organization->timezone,
        );

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'policy' => [
                'currency' => $organization->currency,
                'timezone' => $organization->timezone,
                'currencyPrecision' => (int) $organization->currency_precision,
                'roundingMode' => $organization->rounding_mode,
            ],
            'filters' => ['from' => $filters['from'] ?? '', 'to' => $filters['to'] ?? ''],
            'trialBalance' => $trialBalance,
            'profitLoss' => [
                'accounts' => $profitLoss,
                'income' => $incomeTotal,
                'expense' => $expenseTotal,
                'net' => $baseProfitLoss['net'],
                'byCurrency' => $profitLossByCurrency,
                'comparison' => $profitLossComparison,
            ],
            'balanceSheet' => [
                'assets' => $assetTotal,
                'liabilities' => $liabilityTotal,
                'equity' => $equityTotal,
                'currentEarnings' => $currentEarnings,
                'liabilitiesAndEquity' => Decimal::add(Decimal::add($liabilityTotal, $equityTotal), $currentEarnings),
                'byCurrency' => $balanceSheetByCurrency,
            ],
            'payablesAging' => $agingPayables,
            'receivablesAging' => $agingReceivables,
            'bankBalances' => $bankBalances,
            'cashFlowForecast' => $this->cashFlowForecast(
                $tenant,
                $workspace,
                $branchScope,
                $payrollBranchScope,
                $organization,
                $bankBalances->all(),
            ),
        ];
    }

    /**
     * Forecast expected receipts and payments by business date and currency.
     * Outstanding cheques linked to a payable/receivable are deducted from
     * that document's uncovered balance to prevent double counting.
     *
     * @param  list<int>|null  $branchScope
     * @return array<string, mixed>
     */
    private function assertChartMappingsReady(int $tenantId, int $workspaceId): void
    {
        $hasUnmappedLines = DB::table('ledger_lines as lines')
            ->where('lines.tenant_id', $tenantId)
            ->where('lines.workspace_id', $workspaceId)
            ->whereRaw(
                'COALESCE(
                    lines.chart_account_id,
                    (
                        SELECT mapped_account.id
                        FROM financial_chart_accounts AS mapped_account
                        WHERE mapped_account.tenant_id = lines.tenant_id
                            AND mapped_account.workspace_id = lines.workspace_id
                            AND mapped_account.financial_account_id = lines.financial_account_id
                        LIMIT 1
                    ),
                    (
                        SELECT mapped_category.id
                        FROM financial_chart_accounts AS mapped_category
                        WHERE mapped_category.tenant_id = lines.tenant_id
                            AND mapped_category.workspace_id = lines.workspace_id
                            AND mapped_category.financial_category_id = lines.category_id
                        LIMIT 1
                    )
                ) IS NULL',
            )
            ->exists();

        if ($hasUnmappedLines) {
            throw ValidationException::withMessages([
                'financial_chart' => 'گزارش تحلیلی به‌دلیل ناقص بودن نگاشت حساب‌های دفترکل قابل محاسبه نیست.',
            ]);
        }
    }

    private function cashFlowForecast(
        object $tenant,
        Workspace $workspace,
        ?array $branchScope,
        ?array $payrollBranchScope,
        object $organization,
        array $bankBalances,
    ): array {
        $today = CarbonImmutable::now((string) $organization->timezone)->startOfDay();
        $horizonEnd = $today->addDays(180);
        $calendar = DB::table('financial_working_calendars')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['working_days']);

        $workingDays = [1, 2, 3, 4, 5, 6, 7];
        if ($calendar !== null) {
            $decoded = is_string($calendar->working_days)
                ? json_decode($calendar->working_days, true)
                : $calendar->working_days;

            if (is_array($decoded)) {
                $candidateDays = array_values(array_unique(array_filter(
                    array_map(static fn ($day): int => (int) $day, $decoded),
                    static fn (int $day): bool => $day >= 1 && $day <= 7,
                )));
                if ($candidateDays !== []) {
                    $workingDays = $candidateDays;
                }
            }
        }

        $overrides = DB::table('financial_working_calendar_overrides')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->orderBy('calendar_date')
            ->get(['calendar_date', 'is_working_day'])
            ->mapWithKeys(static fn (object $row): array => [
                (string) $row->calendar_date => (bool) $row->is_working_day,
            ])
            ->all();

        $isWorkingDay = static function (CarbonImmutable $date) use ($workingDays, $overrides): bool {
            $key = $date->toDateString();
            if (array_key_exists($key, $overrides)) {
                return $overrides[$key];
            }

            return in_array((int) $date->dayOfWeekIso, $workingDays, true);
        };

        $adjustedDateCache = [];
        $adjustDate = static function (string $rawDate) use (
            $today,
            $isWorkingDay,
            $organization,
            &$adjustedDateCache,
        ): string {
            if (isset($adjustedDateCache[$rawDate])) {
                return $adjustedDateCache[$rawDate];
            }

            $date = CarbonImmutable::createFromFormat('!Y-m-d', $rawDate, (string) $organization->timezone);
            if ($date === false) {
                throw ValidationException::withMessages([
                    'due_date' => 'یکی از تاریخ‌های سررسید سند مالی معتبر نیست.',
                ]);
            }

            if ($date->lessThan($today)) {
                $date = $today;
            }

            $shift = 0;
            while (! $isWorkingDay($date) && $shift < 366) {
                $date = $date->addDay();
                $shift++;
            }

            if (! $isWorkingDay($date)) {
                throw ValidationException::withMessages([
                    'working_calendar' => 'در تقویم کاری برای یک سررسید تا یک سال روز کاری پیدا نشد.',
                ]);
            }

            return $adjustedDateCache[$rawDate] = $date->toDateString();
        };

        $payablesQuery = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('status', ['open', 'partially_paid'])
            ->whereDate('due_date', '<=', $horizonEnd->toDateString())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope));
        $this->constrainPayrollPayableVisibility($payablesQuery, $payrollBranchScope);

        $receivablesQuery = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('status', ['open', 'partially_paid'])
            ->whereRaw('(total_amount - received_amount - COALESCE(credited_amount, 0)) > 0')
            ->whereDate('due_date', '<=', $horizonEnd->toDateString())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope));

        $payableCount = (clone $payablesQuery)->count();
        $receivableCount = (clone $receivablesQuery)->count();

        $payables = (clone $payablesQuery)
            ->whereDate('due_date', '<', $today->toDateString())
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->limit(1000)
            ->get([
                'id', 'branch_id', 'document_number', 'currency',
                'total_amount', 'paid_amount', 'due_date',
            ])
            ->merge(
                (clone $payablesQuery)
                    ->whereDate('due_date', '>=', $today->toDateString())
                    ->orderBy('due_date')
                    ->orderBy('id')
                    ->limit(4000)
                    ->get([
                        'id', 'branch_id', 'document_number', 'currency',
                        'total_amount', 'paid_amount', 'due_date',
                    ]),
            );

        $receivables = (clone $receivablesQuery)
            ->whereDate('due_date', '<', $today->toDateString())
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->limit(1000)
            ->get([
                'id', 'branch_id', 'document_number', 'currency',
                'total_amount', 'received_amount', 'credited_amount', 'due_date',
            ])
            ->merge(
                (clone $receivablesQuery)
                    ->whereDate('due_date', '>=', $today->toDateString())
                    ->orderBy('due_date')
                    ->orderBy('id')
                    ->limit(4000)
                    ->get([
                        'id', 'branch_id', 'document_number', 'currency',
                        'total_amount', 'received_amount', 'credited_amount', 'due_date',
                    ]),
            );

        $chequesQuery = DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('status', ['registered', 'deposited', 'issued'])
            ->whereDate('due_date', '<=', $horizonEnd->toDateString())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope));
        $this->constrainPayrollChequeVisibility($chequesQuery, $payrollBranchScope);

        $chequeCount = (clone $chequesQuery)->count();
        $unlinkedChequeCount = (clone $chequesQuery)
            ->where(function ($query): void {
                $query->where(function ($incomingOrOutgoing): void {
                    $incomingOrOutgoing->where('direction', 'outgoing')
                        ->whereNull('payable_id');
                })->orWhere(function ($incomingOrOutgoing): void {
                    $incomingOrOutgoing->where('direction', 'incoming')
                        ->whereNull('receivable_id');
                });
            })
            ->count();

        $cheques = (clone $chequesQuery)
            ->whereDate('due_date', '<', $today->toDateString())
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->limit(1000)
            ->get([
                'id', 'branch_id', 'direction', 'payable_id', 'receivable_id',
                'cheque_number', 'currency', 'amount', 'due_date', 'status',
            ])
            ->merge(
                (clone $chequesQuery)
                    ->whereDate('due_date', '>=', $today->toDateString())
                    ->orderBy('due_date')
                    ->orderBy('id')
                    ->limit(4000)
                    ->get([
                        'id', 'branch_id', 'direction', 'payable_id', 'receivable_id',
                        'cheque_number', 'currency', 'amount', 'due_date', 'status',
                    ]),
            );

        // Coverage includes all open cheques, even where their due date is
        // beyond this forecast horizon. A covered obligation must not be
        // counted again on the document's earlier due date.
        $coverage = [
            'payable' => [],
            'receivable' => [],
        ];
        $payableCoverageQuery = DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('direction', 'outgoing')
            ->whereIn('status', ['registered', 'issued'])
            ->whereNotNull('payable_id')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope));
        $this->constrainPayrollChequeVisibility($payableCoverageQuery, $payrollBranchScope);
        $payableCoverage = $payableCoverageQuery
            ->orderBy('payable_id')
            ->orderBy('id')
            ->cursor();

        foreach ($payableCoverage as $row) {
            $key = strtoupper((string) $row->currency).'|'.(int) ($row->branch_id ?? 0);
            $payableId = (int) $row->payable_id;
            $existingCoverage = $coverage['payable'][$payableId][$key] ?? '0.0000';
            $coverage['payable'][$payableId][$key] = Decimal::add(
                $existingCoverage,
                (string) $row->amount,
            );
        }

        $receivableCoverageQuery = DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('direction', 'incoming')
            ->whereIn('status', ['registered', 'deposited'])
            ->whereNotNull('receivable_id')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope));
        $this->constrainPayrollChequeVisibility($receivableCoverageQuery, $payrollBranchScope);
        $receivableCoverage = $receivableCoverageQuery
            ->orderBy('receivable_id')
            ->orderBy('id')
            ->cursor();

        foreach ($receivableCoverage as $row) {
            $key = strtoupper((string) $row->currency).'|'.(int) ($row->branch_id ?? 0);
            $receivableId = (int) $row->receivable_id;
            $existingCoverage = $coverage['receivable'][$receivableId][$key] ?? '0.0000';
            $coverage['receivable'][$receivableId][$key] = Decimal::add(
                $existingCoverage,
                (string) $row->amount,
            );
        }

        $issues = [];

        $mismatchedPayablesQuery = DB::table('financial_cheques as cheques')
            ->join('financial_payables as documents', function ($join): void {
                $join->on('documents.id', '=', 'cheques.payable_id')
                    ->on('documents.tenant_id', '=', 'cheques.tenant_id')
                    ->on('documents.workspace_id', '=', 'cheques.workspace_id');
            })
            ->where('cheques.tenant_id', $tenant->getKey())
            ->where('cheques.workspace_id', $workspace->getKey())
            ->where('cheques.direction', 'outgoing')
            ->whereIn('cheques.status', ['registered', 'issued'])
            ->whereNotNull('cheques.payable_id')
            ->where(function ($query): void {
                $query->whereRaw('UPPER(cheques.currency) <> UPPER(documents.currency)')
                    ->orWhereRaw('COALESCE(cheques.branch_id, 0) <> COALESCE(documents.branch_id, 0)');
            })
            ->when($branchScope !== null, fn ($query) => $query->whereIn('cheques.branch_id', $branchScope));
        $this->constrainPayrollChequeVisibility($mismatchedPayablesQuery, $payrollBranchScope, 'cheques');
        $mismatchedPayables = $mismatchedPayablesQuery
            ->limit(100)
            ->get([
                'cheques.cheque_number',
                'cheques.currency as cheque_currency',
                'documents.document_number',
                'documents.currency as document_currency',
            ]);

        foreach ($mismatchedPayables as $mismatch) {
            $issues[] = [
                'type' => 'payable_link_mismatch',
                'documentNumber' => (string) $mismatch->cheque_number,
                'message' => 'چک مرتبط به دلیل ناسازگاری ارز یا شعبه با سند پرداختنی از پوشش کسر نشد؛ مبلغ سند و چک جداگانه محاسبه شده‌اند.',
                'currency' => (string) $mismatch->document_currency,
            ];
        }

        $mismatchedReceivablesQuery = DB::table('financial_cheques as cheques')
            ->join('financial_receivables as documents', function ($join): void {
                $join->on('documents.id', '=', 'cheques.receivable_id')
                    ->on('documents.tenant_id', '=', 'cheques.tenant_id')
                    ->on('documents.workspace_id', '=', 'cheques.workspace_id');
            })
            ->where('cheques.tenant_id', $tenant->getKey())
            ->where('cheques.workspace_id', $workspace->getKey())
            ->where('cheques.direction', 'incoming')
            ->whereIn('cheques.status', ['registered', 'deposited'])
            ->whereNotNull('cheques.receivable_id')
            ->where(function ($query): void {
                $query->whereRaw('UPPER(cheques.currency) <> UPPER(documents.currency)')
                    ->orWhereRaw('COALESCE(cheques.branch_id, 0) <> COALESCE(documents.branch_id, 0)');
            })
            ->when($branchScope !== null, fn ($query) => $query->whereIn('cheques.branch_id', $branchScope));
        $this->constrainPayrollChequeVisibility($mismatchedReceivablesQuery, $payrollBranchScope, 'cheques');
        $mismatchedReceivables = $mismatchedReceivablesQuery
            ->limit(100)
            ->get([
                'cheques.cheque_number',
                'cheques.currency as cheque_currency',
                'documents.document_number',
                'documents.currency as document_currency',
            ]);

        foreach ($mismatchedReceivables as $mismatch) {
            $issues[] = [
                'type' => 'receivable_link_mismatch',
                'documentNumber' => (string) $mismatch->cheque_number,
                'message' => 'چک مرتبط به دلیل ناسازگاری ارز یا شعبه با سند دریافتنی از پوشش کسر نشد؛ مبلغ سند و چک جداگانه محاسبه شده‌اند.',
                'currency' => (string) $mismatch->document_currency,
            ];
        }

        $openingBankBalances = [];
        foreach ($bankBalances as $bankBalance) {
            $currency = strtoupper((string) $bankBalance['currency']);
            $openingBankBalances[$currency] = Decimal::add(
                $openingBankBalances[$currency] ?? '0.0000',
                (string) $bankBalance['balance'],
            );
        }

        $negativeBalanceWarnings = [];
        foreach ($openingBankBalances as $currency => $openingBalance) {
            if (Decimal::compare((string) $openingBalance, '0') < 0) {
                $negativeBalanceWarnings[$currency] = true;
                $issues[] = [
                    'type' => 'negative_opening_bank_balance',
                    'documentNumber' => 'مانده آغاز دوره',
                    'message' => 'مانده آغاز دوره حساب‌های نقدی/بانکی منفی است؛ کسری نقدینگی از ابتدای پیش‌بینی وجود دارد.',
                    'currency' => (string) $currency,
                ];
            }
        }

        $groups = [];
        $addMovement = static function (
            string $date,
            string $currency,
            string $direction,
            string $amount,
            string $sourceType,
            string $sourceNumber,
            bool $overdue,
        ) use (&$groups): void {
            $currency = strtoupper($currency);
            $key = $date.'|'.$currency;
            $groups[$key] ??= [
                'date' => $date,
                'currency' => $currency,
                'incoming' => '0.0000',
                'outgoing' => '0.0000',
                'net' => '0.0000',
                'sourceCount' => 0,
                'documentCount' => 0,
                'chequeCount' => 0,
                'overdueCount' => 0,
                'sources' => [],
            ];

            if ($direction === 'incoming') {
                $groups[$key]['incoming'] = Decimal::add($groups[$key]['incoming'], $amount);
            } else {
                $groups[$key]['outgoing'] = Decimal::add($groups[$key]['outgoing'], $amount);
            }

            $groups[$key]['sourceCount']++;
            if (str_contains($sourceType, 'cheque')) {
                $groups[$key]['chequeCount']++;
            } else {
                $groups[$key]['documentCount']++;
            }
            if ($overdue) {
                $groups[$key]['overdueCount']++;
            }

            if (count($groups[$key]['sources']) < 10) {
                $groups[$key]['sources'][] = [
                    'type' => $sourceType,
                    'number' => $sourceNumber,
                    'amount' => $amount,
                ];
            }
        };

        foreach ($payables as $document) {
            $remaining = Decimal::subtract(
                (string) $document->total_amount,
                (string) $document->paid_amount,
            );
            $coverageKey = strtoupper((string) $document->currency).'|'.(int) ($document->branch_id ?? 0);
            $coveredByCheques = $coverage['payable'][(int) $document->id][$coverageKey] ?? '0.0000';
            $uncovered = Decimal::compare($coveredByCheques, $remaining) >= 0
                ? '0.0000'
                : Decimal::subtract($remaining, $coveredByCheques);

            if (Decimal::compare($coveredByCheques, $remaining) > 0) {
                $issues[] = [
                    'type' => 'payable_overcovered',
                    'documentNumber' => (string) $document->document_number,
                    'message' => 'مبلغ چک‌های باز مرتبط از مانده سند پرداختنی بیشتر است.',
                    'currency' => (string) $document->currency,
                ];
            }

            if (Decimal::compare($uncovered, '0') > 0) {
                $dueDate = (string) $document->due_date;
                $addMovement(
                    $adjustDate($dueDate),
                    (string) $document->currency,
                    'outgoing',
                    $uncovered,
                    'payable',
                    (string) $document->document_number,
                    $dueDate < $today->toDateString(),
                );
            }
        }

        foreach ($receivables as $document) {
            $remaining = Decimal::subtract(
                Decimal::subtract((string) $document->total_amount, (string) $document->received_amount),
                (string) ($document->credited_amount ?? '0.0000'),
            );
            $coverageKey = strtoupper((string) $document->currency).'|'.(int) ($document->branch_id ?? 0);
            $coveredByCheques = $coverage['receivable'][(int) $document->id][$coverageKey] ?? '0.0000';
            $uncovered = Decimal::compare($coveredByCheques, $remaining) >= 0
                ? '0.0000'
                : Decimal::subtract($remaining, $coveredByCheques);

            if (Decimal::compare($coveredByCheques, $remaining) > 0) {
                $issues[] = [
                    'type' => 'receivable_overcovered',
                    'documentNumber' => (string) $document->document_number,
                    'message' => 'مبلغ چک‌های باز مرتبط از مانده سند دریافتنی بیشتر است.',
                    'currency' => (string) $document->currency,
                ];
            }

            if (Decimal::compare($uncovered, '0') > 0) {
                $dueDate = (string) $document->due_date;
                $addMovement(
                    $adjustDate($dueDate),
                    (string) $document->currency,
                    'incoming',
                    $uncovered,
                    'receivable',
                    (string) $document->document_number,
                    $dueDate < $today->toDateString(),
                );
            }
        }

        foreach ($cheques as $cheque) {
            $isUnlinked = $cheque->direction === 'outgoing'
                ? $cheque->payable_id === null
                : $cheque->receivable_id === null;

            if ($isUnlinked) {
                $issues[] = [
                    'type' => 'unlinked_cheque',
                    'documentNumber' => (string) $cheque->cheque_number,
                    'message' => 'این چک به سند پرداختنی یا دریافتنی پیوند نشده است؛ مبلغ آن مستقل در پیش‌بینی محاسبه شده و نیاز به تطبیق دارد.',
                    'currency' => (string) $cheque->currency,
                ];
            }

            $dueDate = (string) $cheque->due_date;
            $addMovement(
                $adjustDate($dueDate),
                (string) $cheque->currency,
                (string) $cheque->direction,
                (string) $cheque->amount,
                $cheque->direction === 'incoming' ? 'incoming_cheque' : 'outgoing_cheque',
                (string) $cheque->cheque_number,
                $dueDate < $today->toDateString(),
            );
        }

        $rows = array_values($groups);
        foreach ($rows as &$row) {
            $row['net'] = Decimal::add($row['incoming'], Decimal::multiply($row['outgoing'], '-1'));
        }
        unset($row);

        usort($rows, static fn (array $a, array $b): int => [$a['date'], $a['currency']] <=> [$b['date'], $b['currency']]);

        $projectedBalances = $openingBankBalances;
        foreach ($rows as &$row) {
            $currency = $row['currency'];
            if (array_key_exists($currency, $openingBankBalances)) {
                $projectedBalances[$currency] = Decimal::add(
                    $projectedBalances[$currency],
                    $row['net'],
                );
                $row['projectedBankBalance'] = $projectedBalances[$currency];

                if (Decimal::compare((string) $row['projectedBankBalance'], '0') < 0
                    && ! isset($negativeBalanceWarnings[$currency])) {
                    $negativeBalanceWarnings[$currency] = true;
                    $issues[] = [
                        'type' => 'negative_projected_bank_balance',
                        'documentNumber' => (string) $row['date'],
                        'message' => 'مانده پیش‌بینی‌شده حساب‌های نقدی/بانکی در این تاریخ منفی می‌شود؛ برای جلوگیری از کسری نقدینگی، تأمین وجه یا زمان‌بندی پرداخت بررسی شود.',
                        'currency' => (string) $currency,
                    ];
                }
            } else {
                $row['projectedBankBalance'] = null;
            }
        }
        unset($row);

        $totals = [];
        foreach ($openingBankBalances as $currency => $openingBalance) {
            $totals[$currency] = [
                'currency' => $currency,
                'openingBankBalance' => $openingBalance,
                'incoming' => '0.0000',
                'outgoing' => '0.0000',
                'net' => '0.0000',
                'projectedBankBalance' => $openingBalance,
                'sourceCount' => 0,
            ];
        }

        foreach ($rows as $row) {
            $currency = $row['currency'];
            $totals[$currency] ??= [
                'currency' => $currency,
                'openingBankBalance' => $openingBankBalances[$currency] ?? null,
                'incoming' => '0.0000',
                'outgoing' => '0.0000',
                'net' => '0.0000',
                'projectedBankBalance' => null,
                'sourceCount' => 0,
            ];

            $totals[$currency]['incoming'] = Decimal::add($totals[$currency]['incoming'], $row['incoming']);
            $totals[$currency]['outgoing'] = Decimal::add($totals[$currency]['outgoing'], $row['outgoing']);
            $totals[$currency]['net'] = Decimal::add(
                $totals[$currency]['incoming'],
                Decimal::multiply($totals[$currency]['outgoing'], '-1'),
            );
            $totals[$currency]['projectedBankBalance'] = $projectedBalances[$currency] ?? null;
            $totals[$currency]['sourceCount'] += $row['sourceCount'];
        }

        return [
            'asOf' => $today->toDateString(),
            'horizonDays' => 180,
            'rows' => $rows,
            'currencyTotals' => array_values($totals),
            'issues' => array_slice($issues, 0, 100),
            'counts' => [
                'payables' => $payableCount,
                'receivables' => $receivableCount,
                'cheques' => $chequeCount,
                'includedPayables' => $payables->count(),
                'includedReceivables' => $receivables->count(),
                'includedCheques' => $cheques->count(),
                'unlinkedCheques' => $unlinkedChequeCount,
                'truncated' => $payableCount > $payables->count()
                    || $receivableCount > $receivables->count()
                    || $chequeCount > $cheques->count(),
            ],
            'calendarConfigured' => $calendar !== null,
            'datePolicy' => 'overdue_to_today_then_following_working_day',
            'currencyPolicy' => 'no_automatic_fx_conversion',
            'coveragePolicy' => 'active_linked_cheques_reduce_open_document_residual',
        ];
    }
}
