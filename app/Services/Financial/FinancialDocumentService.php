<?php

namespace App\Services\Financial;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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

    private function organization(int $tenantId, int $workspaceId): object
    {
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->first(['currency', 'timezone', 'currency_precision', 'rounding_mode']);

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

    private function normalizeAmount(string|int $amount, string $currency, object $organization): string
    {
        $isBaseCurrency = strtoupper($currency) === strtoupper((string) $organization->currency);

        return $this->currencyPolicy->normalize(
            (string) $amount,
            $isBaseCurrency
                ? (int) $organization->currency_precision
                : $this->currencyPolicy->precision($currency),
            $isBaseCurrency ? (string) $organization->rounding_mode : 'half_up',
        );
    }

    private function fxRate(object $organization, string $currency, mixed $rate): string
    {
        $baseCurrency = strtoupper((string) $organization->currency);

        if ($currency === $baseCurrency) {
            return '1.0000';
        }

        if (! is_string($rate) && ! is_int($rate)) {
            throw ValidationException::withMessages([
                'exchange_rate' => 'برای ارز متفاوت از ارز مبنای سازمان، نرخ تبدیل الزامی است.',
            ]);
        }

        $normalized = $this->currencyPolicy->normalize((string) $rate, 4);
        if (Decimal::compare($normalized, '0') <= 0) {
            throw ValidationException::withMessages([
                'exchange_rate' => 'نرخ تبدیل باید بزرگ‌تر از صفر باشد.',
            ]);
        }

        return $normalized;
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
                'payables.credited_amount',
                'payables.status',
                'payables.journal_entry_id',
                'payables.supplier_party_id',
                'payables.branch_id',
                'suppliers.name as supplier_name',
            ]);

        $payments = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('payable_id', $payables->pluck('id'))
            ->orderByDesc('paid_at')
            ->get()
            ->groupBy('payable_id');

        $payableIds = $payables->pluck('id');
        $creditAllocations = $payableIds->isEmpty()
            ? collect()
            : DB::table('financial_supplier_credit_note_allocations as allocations')
                ->join('financial_supplier_credit_notes as notes', function ($join): void {
                    $join->on('notes.id', '=', 'allocations.credit_note_id')
                        ->on('notes.tenant_id', '=', 'allocations.tenant_id')
                        ->on('notes.workspace_id', '=', 'allocations.workspace_id');
                })
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->whereIn('allocations.payable_id', $payableIds)
                ->orderByDesc('notes.credited_at')
                ->orderByDesc('notes.id')
                ->get([
                    'allocations.payable_id',
                    'allocations.amount',
                    'allocations.base_amount',
                    'notes.id as credit_note_id',
                    'notes.purchase_return_id',
                    'notes.journal_entry_id',
                    'notes.currency',
                    'notes.credited_at',
                ])
                ->groupBy('payable_id');

        $settlements = DB::table('financial_supplier_settlements as settlements')
            ->join('operations_parties as suppliers', function ($join): void {
                $join->on('suppliers.id', '=', 'settlements.supplier_party_id')
                    ->on('suppliers.tenant_id', '=', 'settlements.tenant_id')
                    ->on('suppliers.workspace_id', '=', 'settlements.workspace_id');
            })
            ->join('financial_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'settlements.financial_account_id')
                    ->on('accounts.tenant_id', '=', 'settlements.tenant_id')
                    ->on('accounts.workspace_id', '=', 'settlements.workspace_id');
            })
            ->where('settlements.tenant_id', $tenant->getKey())
            ->where('settlements.workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('settlements.branch_id', $branchScope))
            ->orderByDesc('settlements.paid_at')
            ->orderByDesc('settlements.id')
            ->limit(100)
            ->get([
                'settlements.id',
                'settlements.supplier_party_id',
                'suppliers.name as supplier_name',
                'settlements.branch_id',
                'settlements.financial_account_id',
                'accounts.name as financial_account_name',
                'settlements.journal_entry_id',
                'settlements.currency',
                'settlements.exchange_rate',
                'settlements.total_amount',
                'settlements.base_total',
                'settlements.note',
                'settlements.paid_at',
            ]);

        $settlementIds = $settlements->pluck('id');
        $settlementAllocations = $settlementIds->isEmpty()
            ? collect()
            : DB::table('financial_payable_payments as payments')
                ->join('financial_payables as payables', function ($join): void {
                    $join->on('payables.id', '=', 'payments.payable_id')
                        ->on('payables.tenant_id', '=', 'payments.tenant_id')
                        ->on('payables.workspace_id', '=', 'payments.workspace_id');
                })
                ->where('payments.tenant_id', $tenant->getKey())
                ->where('payments.workspace_id', $workspace->getKey())
                ->whereIn('payments.settlement_id', $settlementIds)
                ->orderBy('payments.id')
                ->get([
                    'payments.settlement_id',
                    'payments.payable_id',
                    'payments.amount',
                    'payments.currency',
                    'payables.document_number',
                ])
                ->groupBy('settlement_id');

        $supplierReturnCredits = DB::table('financial_supplier_credit_notes as notes')
            ->join('operations_parties as suppliers', function ($join): void {
                $join->on('suppliers.id', '=', 'notes.supplier_party_id')
                    ->on('suppliers.tenant_id', '=', 'notes.tenant_id')
                    ->on('suppliers.workspace_id', '=', 'notes.workspace_id');
            })
            ->join('operations_purchase_orders as orders', function ($join): void {
                $join->on('orders.id', '=', 'notes.purchase_order_id')
                    ->on('orders.tenant_id', '=', 'notes.tenant_id')
                    ->on('orders.workspace_id', '=', 'notes.workspace_id');
            })
            ->leftJoin('financial_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'notes.financial_account_id')
                    ->on('accounts.tenant_id', '=', 'notes.tenant_id')
                    ->on('accounts.workspace_id', '=', 'notes.workspace_id');
            })
            ->where('notes.tenant_id', $tenant->getKey())
            ->where('notes.workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('notes.branch_id', $branchScope))
            ->orderByDesc('notes.credited_at')
            ->orderByDesc('notes.id')
            ->limit(100)
            ->get([
                'notes.id',
                'notes.purchase_return_id',
                'notes.purchase_order_id',
                'orders.number as purchase_order_number',
                'notes.supplier_party_id',
                'suppliers.name as supplier_name',
                'notes.branch_id',
                'notes.currency',
                'notes.total_amount',
                'notes.cash_refund_amount',
                'notes.cash_refund_base_amount',
                'notes.base_total',
                'notes.financial_account_id',
                'accounts.name as financial_account_name',
                'notes.journal_entry_id',
                'notes.credited_at',
            ]);

        $supplierReturnCreditIds = $supplierReturnCredits->pluck('id');
        $supplierReturnCreditAllocations = $supplierReturnCreditIds->isEmpty()
            ? collect()
            : DB::table('financial_supplier_credit_note_allocations as allocations')
                ->join('financial_payables as payables', function ($join): void {
                    $join->on('payables.id', '=', 'allocations.payable_id')
                        ->on('payables.tenant_id', '=', 'allocations.tenant_id')
                        ->on('payables.workspace_id', '=', 'allocations.workspace_id');
                })
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->whereIn('allocations.credit_note_id', $supplierReturnCreditIds)
                ->orderBy('allocations.id')
                ->get([
                    'allocations.credit_note_id',
                    'allocations.payable_id',
                    'allocations.amount',
                    'allocations.base_amount',
                    'payables.document_number',
                ])
                ->groupBy('credit_note_id');

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'canManage' => $this->authorization->canManage($workspace, $tenant, $actor),
            'policy' => [
                'currency' => $organization->currency,
                'timezone' => $organization->timezone,
                'currencyPrecision' => (int) $organization->currency_precision,
                'roundingMode' => $organization->rounding_mode,
            ],
            'supplierReturnCredits' => $supplierReturnCredits->map(
                fn ($credit): array => [
                    'id' => (int) $credit->id,
                    'purchaseReturnId' => (int) $credit->purchase_return_id,
                    'purchaseOrderId' => (int) $credit->purchase_order_id,
                    'purchaseOrderNumber' => (string) $credit->purchase_order_number,
                    'supplier' => (string) $credit->supplier_name,
                    'branchId' => $credit->branch_id === null ? null : (int) $credit->branch_id,
                    'currency' => (string) $credit->currency,
                    'total' => (string) $credit->total_amount,
                    'cashRefundAmount' => (string) $credit->cash_refund_amount,
                    'cashRefundBaseAmount' => (string) $credit->cash_refund_base_amount,
                    'allocatedTotal' => $supplierReturnCreditAllocations
                        ->get($credit->id, collect())
                        ->reduce(
                            static fn (string $total, object $allocation): string => Decimal::add(
                                $total,
                                (string) $allocation->amount,
                            ),
                            '0.0000',
                        ),
                    'baseTotal' => (string) $credit->base_total,
                    'financialAccount' => $credit->financial_account_name === null
                        ? null
                        : (string) $credit->financial_account_name,
                    'journalEntryId' => $credit->journal_entry_id === null
                        ? null
                        : (int) $credit->journal_entry_id,
                    'creditedAt' => CarbonImmutable::parse($credit->credited_at, 'UTC')
                        ->setTimezone($organization->timezone)
                        ->format('Y-m-d H:i'),
                    'allocations' => $supplierReturnCreditAllocations->get($credit->id, collect())->map(
                        fn ($allocation): array => [
                            'payableId' => (int) $allocation->payable_id,
                            'documentNumber' => (string) $allocation->document_number,
                            'amount' => (string) $allocation->amount,
                            'baseAmount' => (string) $allocation->base_amount,
                        ],
                    )->values(),
                ],
            )->values(),
            'settlements' => $settlements->map(fn ($settlement): array => [
                'id' => (int) $settlement->id,
                'supplier' => (string) $settlement->supplier_name,
                'branchId' => $settlement->branch_id === null ? null : (int) $settlement->branch_id,
                'financialAccount' => (string) $settlement->financial_account_name,
                'journalEntryId' => $settlement->journal_entry_id === null ? null : (int) $settlement->journal_entry_id,
                'currency' => (string) $settlement->currency,
                'exchangeRate' => (string) $settlement->exchange_rate,
                'total' => (string) $settlement->total_amount,
                'baseTotal' => (string) $settlement->base_total,
                'note' => $settlement->note === null ? null : (string) $settlement->note,
                'paidAt' => CarbonImmutable::parse($settlement->paid_at, 'UTC')
                    ->setTimezone($organization->timezone)
                    ->format('Y-m-d H:i'),
                'allocations' => $settlementAllocations->get($settlement->id, collect())->map(
                    fn ($allocation): array => [
                        'payableId' => (int) $allocation->payable_id,
                        'documentNumber' => (string) $allocation->document_number,
                        'amount' => (string) $allocation->amount,
                        'currency' => (string) $allocation->currency,
                    ],
                )->values(),
            ])->values(),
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
                'credited' => (string) $payable->credited_amount,
                'remaining' => Decimal::subtract(
                    Decimal::subtract((string) $payable->total_amount, (string) $payable->paid_amount),
                    (string) $payable->credited_amount,
                ),
                'status' => $payable->status,
                'journalEntryId' => $payable->journal_entry_id === null ? null : (int) $payable->journal_entry_id,
                'supplierPartyId' => $payable->supplier_party_id === null ? null : (int) $payable->supplier_party_id,
                'branchId' => $payable->branch_id === null ? null : (int) $payable->branch_id,
                'creditAllocations' => $creditAllocations->get($payable->id, collect())->map(
                    fn ($credit): array => [
                        'creditNoteId' => (int) $credit->credit_note_id,
                        'purchaseReturnId' => (int) $credit->purchase_return_id,
                        'amount' => (string) $credit->amount,
                        'baseAmount' => (string) $credit->base_amount,
                        'currency' => (string) $credit->currency,
                        'journalEntryId' => $credit->journal_entry_id === null
                            ? null
                            : (int) $credit->journal_entry_id,
                        'creditedAt' => CarbonImmutable::parse($credit->credited_at, 'UTC')
                            ->setTimezone($organization->timezone)
                            ->format('Y-m-d H:i'),
                    ],
                )->values(),
                'payments' => $payments->get($payable->id, collect())->map(fn ($payment): array => [
                    'id' => (int) $payment->id,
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

        return DB::transaction(function () use ($tenant, $workspace, $payableId, $actor, $data, $branchScope, $payrollBranchScope): int {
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

            if ($payable->journal_entry_id !== null) {
                return (int) $payable->journal_entry_id;
            }
            if ($payable->status !== 'draft') {
                throw ValidationException::withMessages(['payable' => 'این سند خرید قابل ثبت نیست.']);
            }

            $organization = $this->organization((int) $tenant->getKey(), (int) $workspace->getKey());
            $currency = $this->currencyPolicy->assertCurrency((string) $payable->currency);
            $rate = $this->fxRate($organization, $currency, $data['exchange_rate'] ?? null);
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

            return $entryId;
        });
    }

    public function payPayable(int $workspaceId, int $payableId, User $actor, array $data): int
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

        return DB::transaction(function () use ($tenant, $workspace, $payableId, $actor, $data, $branchScope, $payrollBranchScope): int {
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
            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $data['financial_account_id'])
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

            $baseCurrency = strtoupper((string) $organization->currency);
            if (strtoupper((string) $account->currency) !== $currency && strtoupper((string) $account->currency) !== $baseCurrency) {
                throw ValidationException::withMessages(['financial_account_id' => 'ارز حساب پرداخت باید با ارز سند یا ارز مبنای سازمان یکسان باشد.']);
            }

            $rate = $this->fxRate($organization, $currency, $data['exchange_rate'] ?? null);

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای پرداخت معتبر نیست.']);
            }
            $payloadHash = hash('sha256', json_encode([
                'payable_id' => $payableId,
                'amount' => $amount,
                'financial_account_id' => (int) $account->id,
                'rate' => $rate,
                'note' => (string) ($data['note'] ?? ''),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existingPayment = DB::table('financial_payable_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existingPayment) {
                if (! hash_equals((string) $existingPayment->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای پرداخت متفاوتی استفاده شده است.']);
                }

                return (int) $existingPayment->id;
            }

            if (! in_array($payable->status, ['open', 'partially_paid'], true)) {
                throw ValidationException::withMessages(['payable' => 'این سند پرداخت‌پذیر نیست.']);
            }
            $remaining = Decimal::subtract(
                Decimal::subtract((string) $payable->total_amount, (string) $payable->paid_amount),
                (string) $payable->credited_amount,
            );
            if (Decimal::compare($amount, '0') <= 0 || Decimal::compare($amount, $remaining) > 0) {
                throw ValidationException::withMessages(['amount' => 'مبلغ پرداخت باید مثبت و حداکثر برابر مانده بدهی باشد.']);
            }

            $documentBaseAmount = $this->baseAmount($amount, (string) $payable->exchange_rate, $organization);
            $cashBaseAmount = $this->baseAmount($amount, $rate, $organization);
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
                'occurred_at' => $data['paid_at'] ?? now($organization->timezone)->toDateTimeString(),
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
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'created_by' => $actor->getKey(),
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $paidAmount = Decimal::add((string) $payable->paid_amount, $amount);
            $settledAmount = Decimal::add($paidAmount, (string) $payable->credited_amount);
            $status = Decimal::compare($settledAmount, (string) $payable->total_amount) === 0
                ? (Decimal::compare((string) $payable->credited_amount, '0') > 0 ? 'settled' : 'paid')
                : 'partially_paid';

            DB::table('financial_payables')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())->where('id', $payableId)
                ->update(['paid_amount' => $paidAmount, 'status' => $status, 'updated_at' => now()]);

            $this->audit((int) $tenant->getKey(), (int) $workspace->getKey(), (int) $actor->getKey(), 'financial.payable.payment_recorded', 'financial_payable', $payableId, [
                'payment_id' => $paymentId,
                'journal_entry_id' => $entryId,
                'amount' => $amount,
                'currency' => $currency,
            ]);

            if ($payable->supplier_party_id !== null) {
                $variables = [
                    'document_number' => (string) $payable->document_number,
                    'payment_id' => $paymentId,
                    'amount' => $amount,
                    'paid_amount' => $paidAmount,
                    'remaining_amount' => Decimal::subtract(
                        Decimal::subtract((string) $payable->total_amount, $paidAmount),
                        (string) $payable->credited_amount,
                    ),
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
                        'remaining_amount' => Decimal::subtract(
                        Decimal::subtract((string) $payable->total_amount, $paidAmount),
                        (string) $payable->credited_amount,
                    ),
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
     * Settle multiple supplier payables with one balanced journal entry.
     *
     * A batch is deliberately restricted to one supplier, currency and branch.
     * Each payable keeps its own allocation/payment row while all rows reference
     * the same settlement and ledger entry.
     */
    public function settleSupplierPayables(int $workspaceId, User $actor, array $data): int
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use ($tenant, $workspace, $actor, $data, $branchScope): int {
            Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای تسویه معتبر نیست.',
                ]);
            }

            $requestedAllocations = $data['allocations'] ?? [];
            if (! is_array($requestedAllocations) || count($requestedAllocations) < 2 || count($requestedAllocations) > 100) {
                throw ValidationException::withMessages([
                    'allocations' => 'تسویه گروهی باید دست‌کم دو و حداکثر صد سند پرداختنی داشته باشد.',
                ]);
            }

            $allocationAmounts = [];
            foreach ($requestedAllocations as $allocation) {
                $payableId = (int) ($allocation['payable_id'] ?? 0);
                $amount = trim((string) ($allocation['amount'] ?? ''));

                if ($payableId < 1 || array_key_exists($payableId, $allocationAmounts)) {
                    throw ValidationException::withMessages([
                        'allocations' => 'شناسه اسناد تسویه باید معتبر و غیرتکراری باشد.',
                    ]);
                }

                $allocationAmounts[$payableId] = $amount;
            }

            $payableIds = array_keys($allocationAmounts);
            sort($payableIds, SORT_NUMERIC);

            $payables = DB::table('financial_payables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $payableIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($payables->count() !== count($payableIds)) {
                abort(404);
            }

            $organization = $this->organization(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
            );
            $firstPayable = $payables->get($payableIds[0]);
            $supplierId = (int) ($firstPayable->supplier_party_id ?? 0);
            $branchId = $firstPayable->branch_id === null ? null : (int) $firstPayable->branch_id;
            $currency = $this->currencyPolicy->assertCurrency((string) $firstPayable->currency);
            $normalizedAllocations = [];

            foreach ($payableIds as $payableId) {
                $payable = $payables->get($payableId);
                $payableSupplierId = (int) ($payable->supplier_party_id ?? 0);
                $payableBranchId = $payable->branch_id === null ? null : (int) $payable->branch_id;
                $payableCurrency = strtoupper((string) $payable->currency);

                if ($supplierId < 1
                    || $payableSupplierId !== $supplierId
                    || $payable->payroll_slip_id !== null
                    || $payableBranchId !== $branchId
                    || $payableCurrency !== $currency) {
                    throw ValidationException::withMessages([
                        'allocations' => 'فقط اسناد یک تأمین‌کننده، یک ارز و یک شعبه را می‌توان در یک تسویه گروهی ثبت کرد.',
                    ]);
                }

                $this->assertFinancialBranchAccess($payableBranchId, $branchScope);

                $amount = $this->normalizeAmount(
                    $allocationAmounts[$payableId],
                    $currency,
                    $organization,
                );

                $normalizedAllocations[] = [
                    'payable' => $payable,
                    'amount' => $amount,
                ];
            }

            $accountId = (int) ($data['financial_account_id'] ?? 0);
            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $accountId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب بانکی یا نقدی فعال و معتبر نیست.',
                ]);
            }

            $this->assertFinancialBranchAccess(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );

            if ($account->branch_id !== null
                && (int) $account->branch_id !== (int) ($branchId ?? 0)) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب انتخاب‌شده به شعبه دیگری تعلق دارد.',
                ]);
            }

            $baseCurrency = strtoupper((string) $organization->currency);
            if (strtoupper((string) $account->currency) !== $currency
                && strtoupper((string) $account->currency) !== $baseCurrency) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'ارز حساب پرداخت باید با ارز اسناد یا ارز مبنای سازمان یکسان باشد.',
                ]);
            }

            $rate = $this->fxRate($organization, $currency, $data['exchange_rate'] ?? null);
            $note = trim((string) ($data['note'] ?? ''));
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'supplier_party_id' => $supplierId,
                'branch_id' => $branchId,
                'currency' => $currency,
                'financial_account_id' => $accountId,
                'exchange_rate' => $rate,
                'note' => $note,
                'allocations' => array_map(
                    static fn (array $allocation): array => [
                        'payable_id' => (int) $allocation['payable']->id,
                        'amount' => $allocation['amount'],
                    ],
                    $normalizedAllocations,
                ),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('financial_supplier_settlements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه قبلاً برای تسویه متفاوتی استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            // Use one server-authoritative timestamp across settlement, journal and allocations.
            $paidAt = now($organization->timezone);

            $supplier = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $supplierId)
                ->whereIn('type', ['supplier', 'both'])
                ->first();

            if (! $supplier) {
                throw ValidationException::withMessages([
                    'supplier' => 'تأمین‌کننده معتبر این اسناد پیدا نشد.',
                ]);
            }

            $totalAmount = '0.0000';
            $payableBaseTotal = '0.0000';
            $cashBaseTotal = '0.0000';
            $exchangeLossTotal = '0.0000';
            $exchangeGainTotal = '0.0000';

            foreach ($normalizedAllocations as $allocation) {
                $payable = $allocation['payable'];
                $amount = $allocation['amount'];

                if (! in_array($payable->status, ['open', 'partially_paid'], true)
                    || $payable->journal_entry_id === null
                    || $payable->exchange_rate === null) {
                    throw ValidationException::withMessages([
                        'allocations' => 'تمام اسناد انتخاب‌شده باید قبلاً در دفترکل ثبت شده و دارای مانده قابل پرداخت باشند.',
                    ]);
                }

                $remaining = Decimal::subtract(
                    Decimal::subtract(
                        (string) $payable->total_amount,
                        (string) $payable->paid_amount,
                    ),
                    (string) $payable->credited_amount,
                );

                if (Decimal::compare($amount, '0') <= 0
                    || Decimal::compare($amount, $remaining) > 0) {
                    throw ValidationException::withMessages([
                        'allocations' => 'مبلغ هر تخصیص باید مثبت و حداکثر برابر مانده همان سند باشد.',
                    ]);
                }

                $documentBaseAmount = $this->baseAmount(
                    $amount,
                    (string) $payable->exchange_rate,
                    $organization,
                );
                $cashBaseAmount = $this->baseAmount($amount, $rate, $organization);
                $difference = Decimal::compare($cashBaseAmount, $documentBaseAmount);

                $totalAmount = Decimal::add($totalAmount, $amount);
                $payableBaseTotal = Decimal::add($payableBaseTotal, $documentBaseAmount);
                $cashBaseTotal = Decimal::add($cashBaseTotal, $cashBaseAmount);

                if ($difference > 0) {
                    $exchangeLossTotal = Decimal::add(
                        $exchangeLossTotal,
                        Decimal::subtract($cashBaseAmount, $documentBaseAmount),
                    );
                } elseif ($difference < 0) {
                    $exchangeGainTotal = Decimal::add(
                        $exchangeGainTotal,
                        Decimal::subtract($documentBaseAmount, $cashBaseAmount),
                    );
                }
            }

            if (Decimal::compare($totalAmount, '0') <= 0
                || Decimal::compare($cashBaseTotal, '0') <= 0
                || Decimal::compare($payableBaseTotal, '0') <= 0) {
                throw ValidationException::withMessages([
                    'allocations' => 'مجموع مبلغ تسویه باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $settlementId = (int) DB::table('financial_supplier_settlements')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'supplier_party_id' => $supplierId,
                'branch_id' => $branchId,
                'financial_account_id' => $account->id,
                'journal_entry_id' => null,
                'currency' => $currency,
                'exchange_rate' => $rate,
                'total_amount' => $totalAmount,
                'base_total' => $cashBaseTotal,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'note' => $note !== '' ? $note : null,
                'created_by' => $actor->getKey(),
                'paid_at' => $paidAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->chart->ensure($workspace, $actor);
            $cashChartId = $this->chart->idForFinancialAccount(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $account->id,
            );

            if ($cashChartId < 1) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب انتخاب‌شده در کدینگ مالی آماده نشده است.',
                ]);
            }

            $lines = [[
                'chart_account_id' => $this->accountId(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    '2000',
                ),
                'side' => 'debit',
                'amount' => $payableBaseTotal,
            ]];

            if (Decimal::compare($exchangeLossTotal, '0') > 0) {
                $lines[] = [
                    'chart_account_id' => $this->accountId(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        '7100',
                    ),
                    'side' => 'debit',
                    'amount' => $exchangeLossTotal,
                ];
            }

            if (Decimal::compare($exchangeGainTotal, '0') > 0) {
                $lines[] = [
                    'chart_account_id' => $this->accountId(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        '7000',
                    ),
                    'side' => 'credit',
                    'amount' => $exchangeGainTotal,
                ];
            }

            $lines[] = [
                'chart_account_id' => $cashChartId,
                'side' => 'credit',
                'amount' => $cashBaseTotal,
            ];

            $entryId = $this->journals->execute($workspace, $actor, [
                'currency' => $organization->currency,
                'occurred_at' => $paidAt->toDateTimeString(),
                'description' => 'تسویه گروهی بدهی تأمین‌کننده',
                'source_type' => 'supplier_settlement',
                'source_id' => $settlementId,
                'idempotency_key' => 'financial.supplier.settlement:'.hash('sha256', $idempotencyKey),
                'branch_id' => $branchId,
                'lines' => $lines,
            ]);

            DB::table('financial_supplier_settlements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $settlementId)
                ->update([
                    'journal_entry_id' => $entryId,
                    'updated_at' => now(),
                ]);

            foreach ($normalizedAllocations as $allocation) {
                $payable = $allocation['payable'];
                $amount = $allocation['amount'];
                $cashBaseAmount = $this->baseAmount($amount, $rate, $organization);
                $paymentKey = hash(
                    'sha256',
                    'financial.supplier.settlement.payment:'.$settlementId.':'.(int) $payable->id,
                );
                $paymentPayloadHash = hash('sha256', json_encode([
                    'settlement_id' => $settlementId,
                    'payable_id' => (int) $payable->id,
                    'amount' => $amount,
                    'financial_account_id' => (int) $account->id,
                    'exchange_rate' => $rate,
                ], JSON_THROW_ON_ERROR));

                $paymentId = (int) DB::table('financial_payable_payments')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'payable_id' => $payable->id,
                    'settlement_id' => $settlementId,
                    'financial_account_id' => $account->id,
                    'journal_entry_id' => $entryId,
                    'amount' => $amount,
                    'base_amount' => $cashBaseAmount,
                    'currency' => $currency,
                    'exchange_rate' => $rate,
                    'account_currency' => $account->currency,
                    'idempotency_key' => $paymentKey,
                    'payload_hash' => $paymentPayloadHash,
                    'note' => $note !== '' ? $note : null,
                    'created_by' => $actor->getKey(),
                    'paid_at' => $paidAt,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $paidAmount = Decimal::add((string) $payable->paid_amount, $amount);
                $settledAmount = Decimal::add($paidAmount, (string) $payable->credited_amount);
                $status = Decimal::compare($settledAmount, (string) $payable->total_amount) === 0
                    ? (Decimal::compare((string) $payable->credited_amount, '0') > 0 ? 'settled' : 'paid')
                    : 'partially_paid';

                DB::table('financial_payables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $payable->id)
                    ->update([
                        'paid_amount' => $paidAmount,
                        'status' => $status,
                        'updated_at' => now(),
                    ]);

                $this->audit(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $actor->getKey(),
                    'financial.payable.payment_recorded',
                    'financial_payable',
                    (int) $payable->id,
                    [
                        'payment_id' => $paymentId,
                        'settlement_id' => $settlementId,
                        'journal_entry_id' => $entryId,
                        'amount' => $amount,
                        'currency' => $currency,
                    ],
                );

                $variables = [
                    'document_number' => (string) $payable->document_number,
                    'payment_id' => $paymentId,
                    'settlement_id' => $settlementId,
                    'amount' => $amount,
                    'paid_amount' => $paidAmount,
                    'remaining_amount' => Decimal::subtract(
                        Decimal::subtract((string) $payable->total_amount, $paidAmount),
                        (string) $payable->credited_amount,
                    ),
                    'currency' => $currency,
                    'due_date' => (string) $payable->due_date,
                    'status' => $status,
                ];

                app(SmsService::class)->queueEvent(
                    (int) $workspace->getKey(),
                    $supplierId,
                    $actor,
                    'financial.payable.payment_recorded',
                    $paymentId,
                    $variables,
                    true,
                );

                app(WebhookService::class)->queueEvent(
                    (int) $workspace->getKey(),
                    $actor,
                    'financial.payable.payment_recorded',
                    $paymentId,
                    [
                        'payable_id' => (int) $payable->id,
                        'payment_id' => $paymentId,
                        'settlement_id' => $settlementId,
                        'supplier_id' => $supplierId,
                        'amount' => $amount,
                        'paid_amount' => $paidAmount,
                        'remaining_amount' => Decimal::subtract(
                        Decimal::subtract((string) $payable->total_amount, $paidAmount),
                        (string) $payable->credited_amount,
                    ),
                        'currency' => $currency,
                        'status' => $status,
                    ],
                    true,
                );
            }

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.supplier_settlement.recorded',
                'financial_supplier_settlement',
                $settlementId,
                [
                    'supplier_party_id' => $supplierId,
                    'branch_id' => $branchId,
                    'financial_account_id' => (int) $account->id,
                    'journal_entry_id' => $entryId,
                    'allocation_count' => count($normalizedAllocations),
                    'total_amount' => $totalAmount,
                    'currency' => $currency,
                    'exchange_rate' => $rate,
                ],
            );

            return $settlementId;
        });
    }

    /**
     * Apply the value of a purchase return as an immutable supplier credit note.
     * Credits are scoped to payables from the same purchase order, supplier,
     * branch and currency; the original payable and payment rows are preserved.
     *
     * @param  array<int, array{payable_id:int|string, amount:string|int|float}>  $data
     */
    public function recordSupplierReturnCredit(
        int $workspaceId,
        int $purchaseReturnId,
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
            $purchaseReturnId,
            $actor,
            $data,
            $branchScope,
        ): int {
            Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $purchaseReturn = DB::table('operations_purchase_returns as returns')
                ->join('operations_purchase_orders as orders', function ($join): void {
                    $join->on('orders.id', '=', 'returns.purchase_order_id')
                        ->on('orders.tenant_id', '=', 'returns.tenant_id')
                        ->on('orders.workspace_id', '=', 'returns.workspace_id');
                })
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.id', '=', 'orders.warehouse_id')
                        ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
                })
                ->where('returns.tenant_id', $tenant->getKey())
                ->where('returns.workspace_id', $workspace->getKey())
                ->where('returns.id', $purchaseReturnId)
                ->lockForUpdate()
                ->first([
                    'returns.id',
                    'returns.purchase_order_id',
                    'orders.party_id as supplier_party_id',
                    'orders.currency',
                    'orders.number as purchase_order_number',
                    'orders.warehouse_id',
                    'warehouses.branch_id',
                ]);

            abort_unless($purchaseReturn, 404);

            $branchId = $purchaseReturn->branch_id === null
                ? null
                : (int) $purchaseReturn->branch_id;
            $this->assertFinancialBranchAccess($branchId, $branchScope);

            $supplier = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $purchaseReturn->supplier_party_id)
                ->whereIn('type', ['supplier', 'both'])
                ->where('status', 'active')
                ->first(['id']);

            if (! $supplier) {
                throw ValidationException::withMessages([
                    'supplier' => 'تأمین‌کننده فعال و معتبر برای این برگشت خرید پیدا نشد.',
                ]);
            }

            if (! is_array($data)) {
                throw ValidationException::withMessages([
                    'supplier_credit_allocations' => 'اطلاعات تخصیص اعتبار معتبر نیست.',
                ]);
            }

            $allocationData = $data['supplier_credit_allocations'] ?? [];
            if (! is_array($allocationData) || count($allocationData) > 50) {
                throw ValidationException::withMessages([
                    'supplier_credit_allocations' => 'اعتبار برگشت حداکثر به پنجاه سند پرداختنی تخصیص داده می‌شود.',
                ]);
            }

            $requestedAmounts = [];
            foreach ($allocationData as $allocation) {
                if (! is_array($allocation)) {
                    throw ValidationException::withMessages([
                        'supplier_credit_allocations' => 'هر ردیف تخصیص باید یک آرایه معتبر باشد.',
                    ]);
                }

                $payableId = (int) ($allocation['payable_id'] ?? 0);
                $rawAmount = trim((string) ($allocation['amount'] ?? ''));

                if ($payableId < 1 || array_key_exists($payableId, $requestedAmounts)) {
                    throw ValidationException::withMessages([
                        'supplier_credit_allocations' => 'شناسه اسناد اعتبار باید معتبر و غیرتکراری باشد.',
                    ]);
                }

                $requestedAmounts[$payableId] = $rawAmount;
            }

            $payableIds = array_keys($requestedAmounts);
            sort($payableIds, SORT_NUMERIC);

            $payables = DB::table('financial_payables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $payableIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($payables->count() !== count($payableIds)) {
                abort(404);
            }

            $organization = $this->organization(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
            );
            $currency = $this->currencyPolicy->assertCurrency((string) $purchaseReturn->currency);
            $cashRefundAmount = filled($data['refund_amount'] ?? null)
                ? $this->normalizeAmount((string) $data['refund_amount'], $currency, $organization)
                : '0.0000';
            if (Decimal::compare($cashRefundAmount, '0') < 0) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'مبلغ بازپرداخت نقدی نمی‌تواند منفی باشد.',
                ]);
            }

            $cashAccountId = Decimal::compare($cashRefundAmount, '0') > 0
                ? (int) ($data['financial_account_id'] ?? 0)
                : null;

            if (Decimal::compare($cashRefundAmount, '0') > 0 && ($cashAccountId === null || $cashAccountId < 1)) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'برای بازپرداخت نقدی، حساب بانکی یا صندوق فعال لازم است.',
                ]);
            }

            if (Decimal::compare($cashRefundAmount, '0') === 0 && filled($data['financial_account_id'] ?? null)) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب دریافت فقط همراه با مبلغ بازپرداخت نقدی ارسال شود.',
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
                ->where('return_items.tenant_id', $tenant->getKey())
                ->where('return_items.workspace_id', $workspace->getKey())
                ->where('return_items.purchase_return_id', $purchaseReturnId)
                ->orderBy('return_items.id')
                ->get([
                    'return_items.quantity',
                    'order_items.product_id',
                    'order_items.unit_price',
                    'products.track_inventory',
                ]);

            $returnTotal = '0.0000';
            $inventoryReturnTotal = '0.0000';

            foreach ($returnItems as $item) {
                $lineTotal = Decimal::multiply(
                    (string) $item->quantity,
                    (string) $item->unit_price,
                );
                $returnTotal = Decimal::add($returnTotal, $lineTotal);

                if ((bool) $item->track_inventory) {
                    $inventoryReturnTotal = Decimal::add($inventoryReturnTotal, $lineTotal);
                }
            }

            if (Decimal::compare($returnTotal, '0') <= 0) {
                throw ValidationException::withMessages([
                    'supplier_credit_allocations' => 'برگشت خرید فاقد ارزش مالی معتبر است.',
                ]);
            }

            $normalizedAllocations = [];
            $allocatedTotal = '0.0000';

            foreach ($payableIds as $payableId) {
                $payable = $payables->get($payableId);
                $payableBranchId = $payable->branch_id === null
                    ? null
                    : (int) $payable->branch_id;

                if ((int) $payable->purchase_order_id !== (int) $purchaseReturn->purchase_order_id
                    || (int) $payable->supplier_party_id !== (int) $supplier->id
                    || $payableBranchId !== $branchId
                    || strtoupper((string) $payable->currency) !== $currency
                    || $payable->payroll_slip_id !== null) {
                    throw ValidationException::withMessages([
                        'supplier_credit_allocations' => 'اعتبار فقط به اسناد همان سفارش خرید، تأمین‌کننده، شعبه و ارز قابل تخصیص است.',
                    ]);
                }

                $amount = $this->normalizeAmount(
                    $requestedAmounts[$payableId],
                    $currency,
                    $organization,
                );

                if (Decimal::compare($amount, '0') <= 0) {
                    throw ValidationException::withMessages([
                        'supplier_credit_allocations' => 'مبلغ اعتبار هر فاکتور باید مثبت باشد.',
                    ]);
                }

                $allocatedTotal = Decimal::add($allocatedTotal, $amount);
                $normalizedAllocations[] = [
                    'payable' => $payable,
                    'amount' => $amount,
                ];
            }

            $refundAndCreditTotal = Decimal::add($allocatedTotal, $cashRefundAmount);
            if (Decimal::compare($refundAndCreditTotal, $returnTotal) !== 0) {
                throw ValidationException::withMessages([
                    'supplier_credit_allocations' => 'جمع اعتبار فاکتورها و بازپرداخت نقدی باید دقیقاً برابر ارزش اقلام برگشتی باشد.',
                ]);
            }

            if (Decimal::compare($refundAndCreditTotal, '0') <= 0) {
                throw ValidationException::withMessages([
                    'supplier_credit_allocations' => 'حداقل یک تخصیص به بدهی یا بازپرداخت نقدی لازم است.',
                ]);
            }

            $idempotencyKey = 'purchase-return-credit:'.$purchaseReturnId;
            $payloadHash = hash('sha256', json_encode([
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'purchase_return_id' => $purchaseReturnId,
                'actor_id' => (int) $actor->getKey(),
                'total_amount' => $returnTotal,
                'cash_refund_amount' => $cashRefundAmount,
                'financial_account_id' => $cashAccountId,
                'allocations' => array_map(
                    static fn (array $allocation): array => [
                        'payable_id' => (int) $allocation['payable']->id,
                        'amount' => $allocation['amount'],
                    ],
                    $normalizedAllocations,
                ),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('financial_supplier_credit_notes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_return_id', $purchaseReturnId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'supplier_credit_allocations' => 'برای این برگشت خرید قبلاً اعتبار متفاوتی ثبت شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            // Do not guess inventory valuation or exchange-rate allocation.
            // One return may credit several receipt payables only when they were
            // booked at the same functional-currency rate.
            $sharedExchangeRate = null;
            foreach ($normalizedAllocations as $allocation) {
                $payable = $allocation['payable'];

                if (! in_array($payable->status, ['open', 'partially_paid'], true)
                    || $payable->journal_entry_id === null
                    || $payable->exchange_rate === null) {
                    throw ValidationException::withMessages([
                        'supplier_credit_allocations' => 'اعتبار فقط به بدهی ثبت‌شده و دارای نرخ قطعی در دفترکل قابل تخصیص است.',
                    ]);
                }

                $payableRate = (string) $payable->exchange_rate;
                if ($sharedExchangeRate !== null
                    && Decimal::compare($sharedExchangeRate, $payableRate) !== 0) {
                    throw ValidationException::withMessages([
                        'supplier_credit_allocations' => 'فاکتورهای انتخاب‌شده نرخ ثبت متفاوت دارند؛ تخصیص این برگشت نیازمند بررسی حسابداری است.',
                    ]);
                }
                $sharedExchangeRate ??= $payableRate;

                $remaining = Decimal::subtract(
                    Decimal::subtract(
                        (string) $payable->total_amount,
                        (string) $payable->paid_amount,
                    ),
                    (string) $payable->credited_amount,
                );

                if (Decimal::compare($allocation['amount'], $remaining) > 0) {
                    throw ValidationException::withMessages([
                        'supplier_credit_allocations' => 'مبلغ اعتبار از مانده قابل تسویه همان فاکتور بیشتر است.',
                    ]);
                }
            }

            $cashRefundBaseAmount = '0.0000';
            if (Decimal::compare($cashRefundAmount, '0') > 0) {
                if ($currency !== strtoupper((string) $organization->currency)) {
                    throw ValidationException::withMessages([
                        'refund_amount' => 'بازپرداخت نقدی فقط برای برگشت با ارز مبنای Workspace فعال است؛ بازپرداخت ارزی نیازمند سیاست نرخ ارز مصوب است.',
                    ]);
                }

                $cashAccount = DB::table('financial_accounts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $cashAccountId)
                    ->whereIn('type', ['bank', 'cash'])
                    ->where('is_active', true)
                    ->where('currency', $currency)
                    ->lockForUpdate()
                    ->first(['id', 'currency', 'branch_id']);

                if (! $cashAccount) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'حساب بانکی یا صندوق فعال با ارز برگشت خرید انتخاب کنید.',
                    ]);
                }

                $cashAccountBranchId = $cashAccount->branch_id === null
                    ? null
                    : (int) $cashAccount->branch_id;
                if ($cashAccountBranchId !== null && $cashAccountBranchId !== $branchId) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'حساب دریافت نقدی باید در همین شعبه یا در سطح کل Workspace باشد.',
                    ]);
                }
                $this->assertFinancialBranchAccess($cashAccountBranchId, $branchScope);

                $orderPayables = DB::table('financial_payables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('purchase_order_id', $purchaseReturn->purchase_order_id)
                    ->where('supplier_party_id', $supplier->id)
                    ->where('currency', $currency)
                    ->whereNull('payroll_slip_id')
                    ->when(
                        $branchId !== null,
                        fn ($query) => $query->where('branch_id', $branchId),
                        fn ($query) => $query->whereNull('branch_id'),
                    )
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get([
                        'id',
                        'paid_amount',
                        'exchange_rate',
                    ]);

                $paidAvailable = '0.0000';
                foreach ($orderPayables as $orderPayable) {
                    if (Decimal::compare((string) $orderPayable->paid_amount, '0') <= 0) {
                        continue;
                    }

                    if ($orderPayable->exchange_rate === null
                        || Decimal::compare((string) $orderPayable->exchange_rate, '1') !== 0) {
                        throw ValidationException::withMessages([
                            'refund_amount' => 'نرخ ثبت فاکتورهای پرداخت‌شده یک نیست؛ بازپرداخت نقدی تا تعیین تکلیف تفاوت ارز متوقف شد.',
                        ]);
                    }

                    $paidAvailable = Decimal::add($paidAvailable, (string) $orderPayable->paid_amount);
                }

                $priorCashRefunds = DB::table('financial_supplier_credit_notes')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('purchase_order_id', $purchaseReturn->purchase_order_id)
                    ->where('supplier_party_id', $supplier->id)
                    ->where('currency', $currency)
                    ->when(
                        $branchId !== null,
                        fn ($query) => $query->where('branch_id', $branchId),
                        fn ($query) => $query->whereNull('branch_id'),
                    )
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['cash_refund_amount']);

                $alreadyRefunded = '0.0000';
                foreach ($priorCashRefunds as $priorRefund) {
                    $alreadyRefunded = Decimal::add(
                        $alreadyRefunded,
                        (string) $priorRefund->cash_refund_amount,
                    );
                }

                $paidAvailable = Decimal::subtract($paidAvailable, $alreadyRefunded);
                if (Decimal::compare($paidAvailable, '0') < 0) {
                    throw ValidationException::withMessages([
                        'refund_amount' => 'جمع بازپرداخت‌های نقدی قبلی از پرداخت ثبت‌شده بیشتر شده است؛ ابتدا مغایرت را بررسی کنید.',
                    ]);
                }

                if (Decimal::compare($cashRefundAmount, $paidAvailable) > 0) {
                    throw ValidationException::withMessages([
                        'refund_amount' => 'بازپرداخت نقدی از مبلغی که قبلاً به همین تأمین‌کننده پرداخت شده بیشتر است؛ بخش باقیمانده را به بدهی باز تخصیص دهید.',
                    ]);
                }

                if ($sharedExchangeRate !== null
                    && Decimal::compare($sharedExchangeRate, '1') !== 0) {
                    throw ValidationException::withMessages([
                        'supplier_credit_allocations' => 'ترکیب اعتبار ارزی با بازپرداخت نقدی فقط با نرخ مبنای یک مجاز است.',
                    ]);
                }

                $sharedExchangeRate = '1.0000';
                $cashRefundBaseAmount = $cashRefundAmount;
            }

            $expectedInventoryQuantities = [];
            $trackedReturnItemCount = 0;
            foreach ($returnItems as $item) {
                if (! (bool) $item->track_inventory) {
                    continue;
                }

                $trackedReturnItemCount++;
                $productId = (int) $item->product_id;
                $expectedInventoryQuantities[$productId] = Decimal::add(
                    $expectedInventoryQuantities[$productId] ?? '0.0000',
                    (string) $item->quantity,
                );
            }

            $returnMovements = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $purchaseReturn->warehouse_id)
                ->where('type', 'purchase_return')
                ->where('reference_type', 'purchase_return')
                ->where('reference_id', $purchaseReturnId)
                ->orderBy('id')
                ->get(['product_id', 'quantity', 'total_cost', 'valuation_currency']);

            if ($returnMovements->count() !== $trackedReturnItemCount) {
                throw ValidationException::withMessages([
                    'supplier_credit_allocations' => 'برای تمام اقلام انباری برگشتی، گردش خروج متناظر و Snapshot ارزش‌گذاری معتبر وجود ندارد؛ اعتبار به دفترکل ثبت نشد.',
                ]);
            }

            $movementQuantities = [];
            $inventoryMovementTotal = '0.0000';
            foreach ($returnMovements as $movement) {
                $productId = (int) $movement->product_id;
                $movementQuantities[$productId] = Decimal::add(
                    $movementQuantities[$productId] ?? '0.0000',
                    (string) $movement->quantity,
                );

                if ($movement->total_cost === null
                    || $movement->valuation_currency === null
                    || strtoupper((string) $movement->valuation_currency) !== $currency) {
                    throw ValidationException::withMessages([
                        'supplier_credit_allocations' => 'ارز یا بهای تاریخی خروج انبار برای این برگشت معتبر نیست؛ ابتدا مغایرت ارزش‌گذاری بررسی شود.',
                    ]);
                }

                $inventoryMovementTotal = Decimal::add(
                    $inventoryMovementTotal,
                    (string) $movement->total_cost,
                );
            }

            foreach ($expectedInventoryQuantities as $productId => $expectedQuantity) {
                if (! array_key_exists($productId, $movementQuantities)
                    || Decimal::compare(
                        (string) $movementQuantities[$productId],
                        '-'.$expectedQuantity,
                    ) !== 0) {
                    throw ValidationException::withMessages([
                        'supplier_credit_allocations' => 'مقدار خروج انبار با اقلام برگشتی این سند یکسان نیست؛ اعتبار ثبت نشد.',
                    ]);
                }
            }

            if (Decimal::compare($inventoryMovementTotal, $inventoryReturnTotal) !== 0) {
                throw ValidationException::withMessages([
                    'supplier_credit_allocations' => 'بهای میانگین ثبت‌شده برای خروج انبار با بهای فاکتور یکسان نیست؛ اعتبار نیازمند بررسی حسابداری است و به‌صورت حدسی ثبت نشد.',
                ]);
            }

            $this->chart->ensure($workspace, $actor);

            $payableBaseTotal = '0.0000';
            foreach ($normalizedAllocations as $allocation) {
                $payableBaseTotal = Decimal::add(
                    $payableBaseTotal,
                    $this->baseAmount(
                        $allocation['amount'],
                        (string) $allocation['payable']->exchange_rate,
                        $organization,
                    ),
                );
            }

            $baseTotal = Decimal::add($payableBaseTotal, $cashRefundBaseAmount);

            if (Decimal::compare($baseTotal, '0') <= 0) {
                throw ValidationException::withMessages([
                    'supplier_credit_allocations' => 'معادل ارز مبنای اعتبار باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            // Inventory movements were verified against invoice return cost above.
            // Apply one identical booked exchange rate to all allocated payables.
            $inventoryBaseTotal = Decimal::compare($cashRefundBaseAmount, '0') > 0
                ? $inventoryReturnTotal
                : $this->baseAmount(
                    $inventoryReturnTotal,
                    (string) $sharedExchangeRate,
                    $organization,
                );
            if (Decimal::compare($inventoryBaseTotal, $baseTotal) > 0) {
                throw ValidationException::withMessages([
                    'supplier_credit_allocations' => 'ارزش پایه موجودی برگشتی از کل اعتبار بیشتر شده است؛ ثبت حسابداری متوقف شد.',
                ]);
            }
            $expenseBaseTotal = Decimal::subtract($baseTotal, $inventoryBaseTotal);

            $creditNoteId = (int) DB::table('financial_supplier_credit_notes')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'purchase_return_id' => $purchaseReturnId,
                'purchase_order_id' => $purchaseReturn->purchase_order_id,
                'supplier_party_id' => $supplier->id,
                'branch_id' => $branchId,
                'journal_entry_id' => null,
                'financial_account_id' => $cashAccountId,
                'currency' => $currency,
                'total_amount' => $returnTotal,
                'cash_refund_amount' => $cashRefundAmount,
                'base_total' => $baseTotal,
                'cash_refund_base_amount' => $cashRefundBaseAmount,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'credited_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $lines = [];

            if (Decimal::compare($payableBaseTotal, '0') > 0) {
                $lines[] = [
                    'chart_account_id' => $this->accountId(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        '2000',
                    ),
                    'side' => 'debit',
                    'amount' => $payableBaseTotal,
                ];
            }

            if (Decimal::compare($cashRefundBaseAmount, '0') > 0) {
                $cashChartId = $this->chart->idForFinancialAccount(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $cashAccountId,
                );

                if ($cashChartId < 1) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'حساب دریافت نقدی در کدینگ مالی آماده نشده است.',
                    ]);
                }

                $lines[] = [
                    'chart_account_id' => $cashChartId,
                    'side' => 'debit',
                    'amount' => $cashRefundBaseAmount,
                ];
            }

            if (Decimal::compare($inventoryBaseTotal, '0') > 0) {
                $lines[] = [
                    'chart_account_id' => $this->accountId(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        '1200',
                    ),
                    'side' => 'credit',
                    'amount' => $inventoryBaseTotal,
                ];
            }

            if (Decimal::compare($expenseBaseTotal, '0') > 0) {
                $lines[] = [
                    'chart_account_id' => $this->accountId(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        '6000',
                    ),
                    'side' => 'credit',
                    'amount' => $expenseBaseTotal,
                ];
            }

            $journalEntryId = $this->journals->execute($workspace, $actor, [
                'currency' => $organization->currency,
                'occurred_at' => now($organization->timezone)->toDateTimeString(),
                'description' => 'اعتبار برگشت خرید سفارش '.$purchaseReturn->purchase_order_number,
                'source_type' => 'supplier_credit_note',
                'source_id' => $creditNoteId,
                'idempotency_key' => 'financial.supplier.credit-note:'.hash('sha256', $idempotencyKey),
                'branch_id' => $branchId,
                'lines' => $lines,
            ]);

            DB::table('financial_supplier_credit_notes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $creditNoteId)
                ->update([
                    'journal_entry_id' => $journalEntryId,
                    'updated_at' => now(),
                ]);

            foreach ($normalizedAllocations as $allocation) {
                $payable = $allocation['payable'];
                $amount = $allocation['amount'];
                $payableBaseAmount = $this->baseAmount(
                    $amount,
                    (string) $payable->exchange_rate,
                    $organization,
                );

                DB::table('financial_supplier_credit_note_allocations')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'credit_note_id' => $creditNoteId,
                    'payable_id' => $payable->id,
                    'amount' => $amount,
                    'base_amount' => $payableBaseAmount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $creditedAmount = Decimal::add(
                    (string) $payable->credited_amount,
                    $amount,
                );
                $settledAmount = Decimal::add(
                    (string) $payable->paid_amount,
                    $creditedAmount,
                );
                $remaining = Decimal::subtract(
                    (string) $payable->total_amount,
                    $settledAmount,
                );
                $status = Decimal::compare($remaining, '0') === 0
                    ? 'settled'
                    : 'partially_paid';

                DB::table('financial_payables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $payable->id)
                    ->update([
                        'credited_amount' => $creditedAmount,
                        'status' => $status,
                        'updated_at' => now(),
                    ]);

                $this->audit(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $actor->getKey(),
                    'financial.payable.credit_note_applied',
                    'financial_payable',
                    (int) $payable->id,
                    [
                        'credit_note_id' => $creditNoteId,
                        'purchase_return_id' => $purchaseReturnId,
                        'journal_entry_id' => $journalEntryId,
                        'amount' => $amount,
                        'currency' => $currency,
                        'remaining_amount' => $remaining,
                    ],
                );
            }

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.supplier_credit_note.recorded',
                'financial_supplier_credit_note',
                $creditNoteId,
                [
                    'purchase_return_id' => $purchaseReturnId,
                    'purchase_order_id' => (int) $purchaseReturn->purchase_order_id,
                    'supplier_party_id' => (int) $supplier->id,
                    'journal_entry_id' => $journalEntryId,
                    'allocation_count' => count($normalizedAllocations),
                    'total_amount' => $returnTotal,
                    'cash_refund_amount' => $cashRefundAmount,
                    'financial_account_id' => $cashAccountId,
                    'currency' => $currency,
                ],
            );

            return $creditNoteId;
        }, 3);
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
            $rate = $this->fxRate($organization, $currency, $exchangeRate);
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

            $saleOccurredAt = now($organization->timezone)->toDateTimeString();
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

            $priorReturnedCost = (string) DB::table('operations_inventory_cost_journal_links')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->where('source_type', 'sale_return_cogs')
                ->sum('amount');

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
                'receivables.issue_date',
                'receivables.due_date',
                'receivables.currency',
                'receivables.exchange_rate',
                'receivables.total_amount',
                'receivables.base_total',
                'receivables.received_amount',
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

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'canManage' => $this->authorization->canManage($workspace, $tenant, $actor),
            'policy' => [
                'currency' => $organization->currency,
                'timezone' => $organization->timezone,
                'currencyPrecision' => (int) $organization->currency_precision,
                'roundingMode' => $organization->rounding_mode,
            ],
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
                'remaining' => Decimal::subtract((string) $invoice->total_amount, (string) $invoice->received_amount),
                'status' => $invoice->status,
                'journalEntryId' => $invoice->journal_entry_id === null ? null : (int) $invoice->journal_entry_id,
                'payments' => $payments->get($invoice->id, collect())->map(fn ($payment): array => [
                    'id' => (int) $payment->id,
                    'amount' => (string) $payment->amount,
                    'currency' => $payment->currency,
                    'receivedAt' => CarbonImmutable::parse($payment->received_at, 'UTC')->setTimezone($organization->timezone)->format('Y-m-d H:i'),
                    'note' => $payment->note,
                    'journalEntryId' => (int) $payment->journal_entry_id,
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

    public function receiveReceivable(int $workspaceId, int $receivableId, User $actor, array $data): int
    {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );

        return DB::transaction(function () use ($tenant, $workspace, $receivableId, $actor, $data, $branchScope): int {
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
            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $data['financial_account_id'])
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

            $baseCurrency = strtoupper((string) $organization->currency);
            if (strtoupper((string) $account->currency) !== $currency && strtoupper((string) $account->currency) !== $baseCurrency) {
                throw ValidationException::withMessages(['financial_account_id' => 'ارز حساب باید با ارز فاکتور یا ارز مبنای سازمان یکسان باشد.']);
            }

            $rate = $this->fxRate($organization, $currency, $data['exchange_rate'] ?? null);

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای دریافت معتبر نیست.']);
            }
            $payloadHash = hash('sha256', json_encode([
                'receivable_id' => $receivableId,
                'amount' => $amount,
                'financial_account_id' => (int) $account->id,
                'rate' => $rate,
                'note' => (string) ($data['note'] ?? ''),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $existingPayment = DB::table('financial_receivable_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existingPayment) {
                if (! hash_equals((string) $existingPayment->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای دریافت متفاوتی استفاده شده است.']);
                }

                return (int) $existingPayment->id;
            }

            if (! in_array($invoice->status, ['open', 'partially_paid'], true)) {
                throw ValidationException::withMessages(['receivable' => 'این فاکتور مانده قابل دریافت ندارد.']);
            }
            $remaining = Decimal::subtract((string) $invoice->total_amount, (string) $invoice->received_amount);
            if (Decimal::compare($amount, '0') <= 0 || Decimal::compare($amount, $remaining) > 0) {
                throw ValidationException::withMessages(['amount' => 'مبلغ دریافتی باید مثبت و حداکثر برابر مانده فاکتور باشد.']);
            }

            $documentBaseAmount = $this->baseAmount($amount, (string) $invoice->exchange_rate, $organization);
            $cashBaseAmount = $this->baseAmount($amount, $rate, $organization);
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
                'occurred_at' => $data['received_at'] ?? now($organization->timezone)->toDateTimeString(),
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
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'created_by' => $actor->getKey(),
                'received_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $receivedAmount = Decimal::add((string) $invoice->received_amount, $amount);
            $status = Decimal::compare($receivedAmount, (string) $invoice->total_amount) === 0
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
            ]);

            if ($invoice->customer_party_id !== null) {
                $variables = [
                    'document_number' => (string) $invoice->document_number,
                    'payment_id' => $paymentId,
                    'amount' => $amount,
                    'received_amount' => $receivedAmount,
                    'remaining_amount' => Decimal::subtract((string) $invoice->total_amount, $receivedAmount),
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
                    'remaining_amount' => Decimal::subtract((string) $invoice->total_amount, $receivedAmount),
                    'currency' => $currency,
                    'status' => $status,
                ],
                true,
            );

            return $paymentId;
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
     * Read-only candidates for a bank movement. Amount differences are surfaced
     * to the operator; only an exact, unique candidate may be auto-matched.
     *
     * @return list<array{ledgerEntryId:int,amount:string,difference:string,description:?string,occurredAt:string}>
     */
    private function bankTransactionMatchSuggestions(
        Tenant $tenant,
        Workspace $workspace,
        object $transaction,
        object $organization,
    ): array {
        if ((string) $transaction->status !== 'unmatched'
            || Decimal::compare((string) $transaction->amount, '0') === 0) {
            return [];
        }

        $localDate = CarbonImmutable::createFromFormat(
            '!Y-m-d',
            (string) $transaction->transaction_date,
            (string) $organization->timezone,
        );
        if (! $localDate || $localDate->format('Y-m-d') !== (string) $transaction->transaction_date) {
            return [];
        }

        $startUtc = $localDate->startOfDay()->utc()->toDateTimeString();
        $endUtc = $localDate->endOfDay()->utc()->toDateTimeString();
        $bankAmount = (string) $transaction->amount;
        $absoluteBankAmount = str_starts_with($bankAmount, '-')
            ? substr($bankAmount, 1)
            : $bankAmount;
        $accountLineSide = Decimal::compare($bankAmount, '0') > 0 ? 'debit' : 'credit';

        $candidates = DB::table('ledger_entries as entries')
            ->where('entries.tenant_id', $tenant->getKey())
            ->where('entries.workspace_id', $workspace->getKey())
            ->where('entries.currency', $transaction->currency)
            ->whereBetween('entries.occurred_at', [$startUtc, $endUtc])
            ->when(
                $transaction->account_branch_id !== null,
                fn ($query) => $query->where('entries.branch_id', $transaction->account_branch_id),
            )
            ->whereExists(function ($query) use ($tenant, $workspace, $transaction, $accountLineSide): void {
                $query->selectRaw('1')
                    ->from('ledger_lines')
                    ->whereColumn('ledger_lines.ledger_entry_id', 'entries.id')
                    ->where('ledger_lines.tenant_id', $tenant->getKey())
                    ->where('ledger_lines.workspace_id', $workspace->getKey())
                    ->where('ledger_lines.financial_account_id', $transaction->financial_account_id)
                    ->where('ledger_lines.side', $accountLineSide);
            })
            ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                $query->selectRaw('1')
                    ->from('financial_bank_transactions as matched_transactions')
                    ->whereColumn('matched_transactions.tenant_id', 'entries.tenant_id')
                    ->whereColumn('matched_transactions.workspace_id', 'entries.workspace_id')
                    ->whereColumn('matched_transactions.matched_ledger_entry_id', 'entries.id');
            })
            ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                $query->selectRaw('1')
                    ->from('financial_bank_transaction_allocations as allocations')
                    ->whereColumn('allocations.tenant_id', 'entries.tenant_id')
                    ->whereColumn('allocations.workspace_id', 'entries.workspace_id')
                    ->whereColumn('allocations.journal_entry_id', 'entries.id')
                    ->whereNotExists(function ($reversals): void {
                        $reversals->selectRaw('1')
                            ->from('financial_bank_transaction_allocation_reversals as reversals')
                            ->whereColumn('reversals.tenant_id', 'allocations.tenant_id')
                            ->whereColumn('reversals.workspace_id', 'allocations.workspace_id')
                            ->whereColumn('reversals.allocation_id', 'allocations.id');
                    });
            })
            ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                $query->selectRaw('1')
                    ->from('financial_bank_cheque_reconciliation_items as items')
                    ->whereColumn('items.tenant_id', 'entries.tenant_id')
                    ->whereColumn('items.workspace_id', 'entries.workspace_id')
                    ->whereColumn('items.journal_entry_id', 'entries.id');
            })
            ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                $query->selectRaw('1')
                    ->from('financial_cheque_settlement_allocations as items')
                    ->whereColumn('items.tenant_id', 'entries.tenant_id')
                    ->whereColumn('items.workspace_id', 'entries.workspace_id')
                    ->whereColumn('items.journal_entry_id', 'entries.id');
            })
            ->orderByRaw('ABS(entries.amount - ?) ASC', [$absoluteBankAmount])
            ->orderBy('entries.id')
            ->limit(5)
            ->get(['entries.id', 'entries.amount', 'entries.description', 'entries.occurred_at']);

        return $candidates->map(function (object $entry) use ($absoluteBankAmount): array {
            $entryAmount = (string) $entry->amount;
            $difference = Decimal::compare($entryAmount, $absoluteBankAmount) >= 0
                ? Decimal::subtract($entryAmount, $absoluteBankAmount)
                : Decimal::subtract($absoluteBankAmount, $entryAmount);

            return [
                'ledgerEntryId' => (int) $entry->id,
                'amount' => $entryAmount,
                'difference' => $difference,
                'description' => $entry->description,
                'occurredAt' => $entry->occurred_at,
            ];
        })->values()->all();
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
                    ->whereColumn('allocations.bank_transaction_id', 'transactions.id')
                    ->whereNotExists(function ($reversals): void {
                        $reversals->selectRaw('1')
                            ->from('financial_bank_transaction_allocation_reversals as reversals')
                            ->whereColumn('reversals.tenant_id', 'allocations.tenant_id')
                            ->whereColumn('reversals.workspace_id', 'allocations.workspace_id')
                            ->whereColumn('reversals.allocation_id', 'allocations.id');
                    }),
                'matched_allocation_count',
            )
            ->paginate(50)
            ->withQueryString();

        $pageTransactionIds = collect($transactions->items())
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $reversedAllocations = $pageTransactionIds === []
            ? collect()
            : DB::table('financial_bank_transaction_allocation_reversals as reversals')
                ->join('financial_bank_transaction_allocations as allocations', function ($join): void {
                    $join->on('allocations.id', '=', 'reversals.allocation_id')
                        ->on('allocations.tenant_id', '=', 'reversals.tenant_id')
                        ->on('allocations.workspace_id', '=', 'reversals.workspace_id');
                })
                ->leftJoin('users as actors', 'actors.id', '=', 'reversals.created_by')
                ->where('reversals.tenant_id', $tenant->getKey())
                ->where('reversals.workspace_id', $workspace->getKey())
                ->whereIn('allocations.bank_transaction_id', $pageTransactionIds)
                ->orderByDesc('reversals.reversed_at')
                ->orderByDesc('reversals.id')
                ->get([
                    'allocations.bank_transaction_id',
                    'allocations.id as allocation_id',
                    'allocations.journal_entry_id',
                    'allocations.amount',
                    'reversals.reason',
                    'reversals.reversed_at',
                    'actors.name as reversed_by_name',
                ])
                ->groupBy('bank_transaction_id');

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
                    'cheques.cheque_number',
                    'cheques.direction',
                    'cheques.amount',
                    'cheques.currency',
                    'cheques.exchange_rate',
                    'cheques.financial_account_id',
                    'cheques.branch_id',
                ])
                ->groupBy('cheque_number');

        $transactions = $transactions->through(function ($transaction) use (
            $settledCheques,
            $reversedAllocations,
            $organization,
            $tenant,
            $workspace,
        ): array {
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
            $candidateSuggestions = $this->bankTransactionMatchSuggestions(
                $tenant,
                $workspace,
                $transaction,
                $organization,
            );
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
                'reversedAllocations' => $reversedAllocations->get($transaction->id, collect())->map(
                    fn ($allocation): array => [
                        'allocationId' => (int) $allocation->allocation_id,
                        'ledgerEntryId' => (int) $allocation->journal_entry_id,
                        'amount' => (string) $allocation->amount,
                        'reason' => (string) $allocation->reason,
                        'reversedAt' => CarbonImmutable::parse($allocation->reversed_at, 'UTC')
                            ->setTimezone((string) $organization->timezone)
                            ->format('Y-m-d H:i'),
                        'reversedBy' => $allocation->reversed_by_name === null
                            ? null
                            : (string) $allocation->reversed_by_name,
                    ],
                )->values(),
                'matchedBy' => $transaction->matched_by,
                'lastIgnoredBy' => $transaction->last_ignored_by === null ? null : (int) $transaction->last_ignored_by,
                'lastIgnoredAt' => $transaction->last_ignored_at,
                'lastIgnoreReason' => $transaction->last_ignore_reason,
                'chequeMatchable' => $chequeMatchable,
                'chequeMatchAmbiguous' => $matchingCheques->count() > 1,
                'candidateSuggestions' => $candidateSuggestions,
            ];
        });

        $imports = DB::table('financial_bank_imports as imports')
            ->join('financial_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'imports.financial_account_id')
                    ->on('accounts.tenant_id', '=', 'imports.tenant_id')
                    ->on('accounts.workspace_id', '=', 'imports.workspace_id');
            })
            ->leftJoin('users as actors', 'actors.id', '=', 'imports.created_by')
            ->where('imports.tenant_id', $tenant->getKey())
            ->where('imports.workspace_id', $workspace->getKey())
            ->whereIn('imports.financial_account_id', $accessibleAccountIds)
            ->orderByDesc('imports.imported_at')
            ->orderByDesc('imports.id')
            ->limit(50)
            ->get([
                'imports.id',
                'imports.file_name',
                'imports.row_count',
                'imports.imported_count',
                'imports.duplicate_count',
                'imports.imported_at',
                'accounts.name as account_name',
                'actors.name as imported_by',
            ])
            ->map(fn (object $import): array => [
                'id' => (int) $import->id,
                'fileName' => (string) $import->file_name,
                'accountName' => (string) $import->account_name,
                'rows' => (int) $import->row_count,
                'imported' => (int) $import->imported_count,
                'duplicates' => (int) $import->duplicate_count,
                'importedAt' => CarbonImmutable::parse($import->imported_at, 'UTC')
                    ->setTimezone((string) $organization->timezone)
                    ->format('Y-m-d H:i'),
                'importedBy' => $import->imported_by === null ? null : (string) $import->imported_by,
            ])->values();

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'canManage' => $this->authorization->canManage($workspace, $tenant, $actor),
            'policy' => ['timezone' => (string) $organization->timezone],
            'imports' => $imports,
            'accounts' => $accounts,
            'transactions' => $transactions,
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

    /**
     * Automatically reconcile only a single exact ledger candidate for a
     * single, non-duplicated bank statement row. Ambiguous and near matches
     * remain unmatched for a human review.
     */
    public function autoMatchImportedBankTransactions(
        int $workspaceId,
        int $importId,
        User $actor,
    ): int {
        [$tenant, $workspace] = $this->workspace($workspaceId, $actor, true);

        $import = DB::table('financial_bank_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $importId)
            ->first(['id', 'financial_account_id']);

        abort_unless($import, 404);

        $organization = $this->organization(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        );
        $branchScope = $this->financialBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
        );
        $bankRows = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $importId)
            ->where('status', 'unmatched')
            ->orderBy('id')
            ->get();

        $matched = 0;
        foreach ($bankRows as $bank) {
            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bank->financial_account_id)
                ->where('type', 'bank')
                ->where('is_active', true)
                ->first(['id', 'branch_id', 'currency']);

            if (! $account
                || strtoupper((string) $account->currency) !== strtoupper((string) $bank->currency)
                || Decimal::compare((string) $bank->amount, '0') === 0) {
                continue;
            }

            $this->assertFinancialBranchAccess(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );

            // Do not auto-match visually identical bank movements to one
            // candidate. A human must disambiguate duplicated statement rows.
            $sameBankRows = DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('financial_account_id', $bank->financial_account_id)
                ->where('transaction_date', $bank->transaction_date)
                ->where('amount', $bank->amount)
                ->where('currency', $bank->currency)
                ->where('status', 'unmatched')
                ->count();

            if ($sameBankRows !== 1) {
                continue;
            }

            $localDate = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                (string) $bank->transaction_date,
                (string) $organization->timezone,
            );
            if (! $localDate || $localDate->format('Y-m-d') !== (string) $bank->transaction_date) {
                continue;
            }

            $startUtc = $localDate->startOfDay()->utc()->toDateTimeString();
            $endUtc = $localDate->endOfDay()->utc()->toDateTimeString();
            $absoluteAmount = str_starts_with((string) $bank->amount, '-')
                ? substr((string) $bank->amount, 1)
                : (string) $bank->amount;
            $accountLineSide = Decimal::compare((string) $bank->amount, '0') > 0
                ? 'debit'
                : 'credit';

            $candidateIds = DB::table('ledger_entries as entries')
                ->where('entries.tenant_id', $tenant->getKey())
                ->where('entries.workspace_id', $workspace->getKey())
                ->where('entries.currency', $bank->currency)
                ->where('entries.amount', $absoluteAmount)
                ->whereBetween('entries.occurred_at', [$startUtc, $endUtc])
                ->when(
                    $account->branch_id !== null,
                    fn ($query) => $query->where('entries.branch_id', $account->branch_id),
                )
                ->whereExists(function ($query) use ($tenant, $workspace, $bank, $accountLineSide): void {
                    $query->selectRaw('1')
                        ->from('ledger_lines')
                        ->whereColumn('ledger_lines.ledger_entry_id', 'entries.id')
                        ->where('ledger_lines.tenant_id', $tenant->getKey())
                        ->where('ledger_lines.workspace_id', $workspace->getKey())
                        ->where('ledger_lines.financial_account_id', $bank->financial_account_id)
                        ->where('ledger_lines.side', $accountLineSide);
                })
                ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                    $query->selectRaw('1')
                        ->from('financial_bank_transactions as matched_transactions')
                        ->whereColumn('matched_transactions.tenant_id', 'entries.tenant_id')
                        ->whereColumn('matched_transactions.workspace_id', 'entries.workspace_id')
                        ->whereColumn('matched_transactions.matched_ledger_entry_id', 'entries.id');
                })
                ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                    $query->selectRaw('1')
                        ->from('financial_bank_transaction_allocations as allocations')
                        ->whereColumn('allocations.tenant_id', 'entries.tenant_id')
                        ->whereColumn('allocations.workspace_id', 'entries.workspace_id')
                        ->whereColumn('allocations.journal_entry_id', 'entries.id')
                    ->whereNotExists(function ($reversals): void {
                        $reversals->selectRaw('1')
                            ->from('financial_bank_transaction_allocation_reversals as reversals')
                            ->whereColumn('reversals.tenant_id', 'allocations.tenant_id')
                            ->whereColumn('reversals.workspace_id', 'allocations.workspace_id')
                            ->whereColumn('reversals.allocation_id', 'allocations.id');
                    });
                })
                ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                    $query->selectRaw('1')
                        ->from('financial_bank_cheque_reconciliation_items as items')
                        ->whereColumn('items.tenant_id', 'entries.tenant_id')
                        ->whereColumn('items.workspace_id', 'entries.workspace_id')
                        ->whereColumn('items.journal_entry_id', 'entries.id');
                })
                ->whereNotExists(function ($query) use ($tenant, $workspace): void {
                    $query->selectRaw('1')
                        ->from('financial_cheque_settlement_allocations as items')
                        ->whereColumn('items.tenant_id', 'entries.tenant_id')
                        ->whereColumn('items.workspace_id', 'entries.workspace_id')
                        ->whereColumn('items.journal_entry_id', 'entries.id');
                })
                ->orderBy('entries.id')
                ->limit(2)
                ->pluck('entries.id');

            // Never guess between two otherwise exact accounting documents.
            if ($candidateIds->count() !== 1) {
                continue;
            }

            try {
                $this->matchBankTransaction(
                    (int) $workspace->getKey(),
                    (int) $bank->id,
                    (int) $candidateIds->first(),
                    $actor,
                );
                $matched++;
            } catch (ValidationException) {
                // A concurrent edit or a stricter domain check wins over
                // automatic matching. Leave the statement movement unmatched.
                continue;
            }
        }

        return $matched;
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
                ->whereNotExists(function ($reversals): void {
                    $reversals->selectRaw('1')
                        ->from('financial_bank_transaction_allocation_reversals as reversals')
                        ->whereColumn('reversals.tenant_id', 'financial_bank_transaction_allocations.tenant_id')
                        ->whereColumn('reversals.workspace_id', 'financial_bank_transaction_allocations.workspace_id')
                        ->whereColumn('reversals.allocation_id', 'financial_bank_transaction_allocations.id');
                })
                ->exists();

            $alreadyChequeReconciled = DB::table('financial_bank_cheque_reconciliation_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('journal_entry_id', $journalEntryId)
                ->whereNotExists(function ($reversals): void {
                    $reversals->selectRaw('1')
                        ->from('financial_bank_transaction_allocation_reversals as reversals')
                        ->whereColumn('reversals.tenant_id', 'financial_bank_transaction_allocations.tenant_id')
                        ->whereColumn('reversals.workspace_id', 'financial_bank_transaction_allocations.workspace_id')
                        ->whereColumn('reversals.allocation_id', 'financial_bank_transaction_allocations.id');
                })
                ->exists();

            $alreadyInChequeSettlement = DB::table('financial_cheque_settlement_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('journal_entry_id', $journalEntryId)
                ->whereNotExists(function ($reversals): void {
                    $reversals->selectRaw('1')
                        ->from('financial_bank_transaction_allocation_reversals as reversals')
                        ->whereColumn('reversals.tenant_id', 'financial_bank_transaction_allocations.tenant_id')
                        ->whereColumn('reversals.workspace_id', 'financial_bank_transaction_allocations.workspace_id')
                        ->whereColumn('reversals.allocation_id', 'financial_bank_transaction_allocations.id');
                })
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
                    ->first(['currency', 'account_currency', 'amount', 'base_amount', 'paid_at'])
                : null;
            $receivablePayment = Decimal::compare((string) $bank->amount, '0') > 0
                ? DB::table('financial_receivable_payments')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('journal_entry_id', $journalEntryId)
                    ->where('financial_account_id', $bank->financial_account_id)
                    ->first(['currency', 'account_currency', 'amount', 'base_amount', 'received_at'])
                : null;

            // Compare exact decimal strings in PHP. SQL CASE expressions can lose
            // decimal affinity on SQLite and reject numerically equal amounts.
            $paymentMatches = false;
            foreach ([$payablePayment, $receivablePayment] as $payment) {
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
                    : (string) $payment->base_amount;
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
    public function unmatchBankTransaction(
        int $workspaceId,
        int $bankTransactionId,
        User $actor,
        string $reason,
    ): void {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل لغو تطبیق باید بین ۵ تا ۵۰۰ نویسه باشد.',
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

            if ($transaction->status !== 'matched') {
                throw ValidationException::withMessages([
                    'transaction' => 'فقط تراکنش بانکی تطبیق‌شده قابل بازگشایی است.',
                ]);
            }

            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $transaction->financial_account_id)
                ->where('type', 'bank')
                ->where('is_active', true)
                ->first(['branch_id']);

            abort_unless($account, 404);
            $this->assertFinancialBranchAccess(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );

            $hasChequeReconciliation = DB::table('financial_bank_cheque_reconciliations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('bank_transaction_id', $bankTransactionId)
                ->exists();

            if ($hasChequeReconciliation) {
                throw ValidationException::withMessages([
                    'transaction' => 'تطبیق مرتبط با تسویه چک باید از گردش تخصصی چک اصلاح شود.',
                ]);
            }

            $allocations = DB::table('financial_bank_transaction_allocations as allocations')
                ->where('allocations.tenant_id', $tenant->getKey())
                ->where('allocations.workspace_id', $workspace->getKey())
                ->where('allocations.bank_transaction_id', $bankTransactionId)
                ->whereNotExists(function ($reversals): void {
                    $reversals->selectRaw('1')
                        ->from('financial_bank_transaction_allocation_reversals as reversals')
                        ->whereColumn('reversals.tenant_id', 'allocations.tenant_id')
                        ->whereColumn('reversals.workspace_id', 'allocations.workspace_id')
                        ->whereColumn('reversals.allocation_id', 'allocations.id');
                })
                ->orderBy('allocations.id')
                ->lockForUpdate()
                ->get([
                    'allocations.id',
                    'allocations.journal_entry_id',
                    'allocations.amount',
                ]);

            $directLedgerEntryId = $transaction->matched_ledger_entry_id === null
                ? null
                : (int) $transaction->matched_ledger_entry_id;

            if ($directLedgerEntryId === null && $allocations->isEmpty()) {
                throw ValidationException::withMessages([
                    'transaction' => 'برای این تراکنش تطبیق مستقیم یا تخصیص فعال پیدا نشد.',
                ]);
            }

            if ($directLedgerEntryId !== null && $allocations->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'transaction' => 'وضعیت تطبیق مستقیم و تخصیصی هم‌زمان است؛ ابتدا ناسازگاری داده بررسی شود.',
                ]);
            }

            $journalEntryIds = $directLedgerEntryId !== null
                ? [$directLedgerEntryId]
                : $allocations->pluck('journal_entry_id')->map(static fn ($id): int => (int) $id)->all();

            $entries = DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $journalEntryIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'branch_id'])
                ->keyBy('id');

            if ($entries->count() !== count(array_unique($journalEntryIds))) {
                abort(404);
            }

            foreach ($entries as $entry) {
                if ($account->branch_id !== null
                    && (int) ($entry->branch_id ?? 0) !== (int) $account->branch_id) {
                    throw ValidationException::withMessages([
                        'transaction' => 'شعبه یکی از اسناد دفترکل با شعبه حساب بانکی یکسان نیست.',
                    ]);
                }
            }

            $hasChequeReconciliationItem = DB::table('financial_bank_cheque_reconciliation_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('journal_entry_id', $journalEntryIds)
                ->exists();

            $hasChequeSettlementAllocation = DB::table('financial_cheque_settlement_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('journal_entry_id', $journalEntryIds)
                ->exists();

            if ($hasChequeReconciliationItem || $hasChequeSettlementAllocation) {
                throw ValidationException::withMessages([
                    'transaction' => 'یکی از اسناد دفترکل به تسویه چک متصل است و باید از گردش تخصصی چک اصلاح شود.',
                ]);
            }

            if ($directLedgerEntryId !== null) {
                $hasActiveAllocation = DB::table('financial_bank_transaction_allocations as allocations')
                    ->where('allocations.tenant_id', $tenant->getKey())
                    ->where('allocations.workspace_id', $workspace->getKey())
                    ->where('allocations.journal_entry_id', $directLedgerEntryId)
                    ->whereNotExists(function ($reversals): void {
                        $reversals->selectRaw('1')
                            ->from('financial_bank_transaction_allocation_reversals as reversals')
                            ->whereColumn('reversals.tenant_id', 'allocations.tenant_id')
                            ->whereColumn('reversals.workspace_id', 'allocations.workspace_id')
                            ->whereColumn('reversals.allocation_id', 'allocations.id');
                    })
                    ->exists();

                if ($hasActiveAllocation) {
                    throw ValidationException::withMessages([
                        'transaction' => 'سند دفترکل در یک تخصیص بانکی فعال استفاده شده است.',
                    ]);
                }
            } else {
                foreach ($allocations as $allocation) {
                    DB::table('financial_bank_transaction_allocation_reversals')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'allocation_id' => $allocation->id,
                        'created_by' => $actor->getKey(),
                        'reason' => $reason,
                        'reversed_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionId)
                ->where('status', 'matched')
                ->update([
                    'matched_ledger_entry_id' => null,
                    'status' => 'unmatched',
                    'matched_by' => null,
                    'matched_at' => null,
                    'updated_at' => now(),
                ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                $directLedgerEntryId === null
                    ? 'financial.bank.transaction_allocations_unmatched'
                    : 'financial.bank.transaction_unmatched',
                'financial_bank_transaction',
                $bankTransactionId,
                [
                    'ledger_entry_ids' => $journalEntryIds,
                    'allocation_ids' => $allocations->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
                    'allocation_count' => $allocations->count(),
                    'previous_matched_by' => $transaction->matched_by,
                    'previous_matched_at' => $transaction->matched_at,
                    'reason' => $reason,
                    'reason_length' => mb_strlen($reason),
                ],
            );
        });
    }

    public function allocateBankTransaction(
        int $workspaceId,
        int $bankTransactionId,
        User $actor,
        array $allocations,
    ): int {
        if (count($allocations) < 1 || count($allocations) > 20 || ! array_is_list($allocations)) {
            throw ValidationException::withMessages([
                'allocations' => 'برای تخصیص بانکی باید بین ۱ تا ۲۰ ردیف معتبر ثبت شود.',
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

                if ($alreadyDirectlyMatched || $alreadyChequeReconciled || $alreadyInChequeSettlement) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.ledger_entry_id" => 'این سند دفترکل قبلاً به‌صورت مستقیم یا در تسویه چک تطبیق داده شده است.',
                    ]);
                }

                // Repeated ledger allocations are permitted only up to the
                // immutable amount of the same ledger entry. Locking the parent
                // ledger row above serializes concurrent split allocations.
                $priorAllocations = DB::table('financial_bank_transaction_allocations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('journal_entry_id', $journalEntryId)
                    ->whereNotExists(function ($reversals): void {
                        $reversals->selectRaw('1')
                            ->from('financial_bank_transaction_allocation_reversals as reversals')
                            ->whereColumn('reversals.tenant_id', 'financial_bank_transaction_allocations.tenant_id')
                            ->whereColumn('reversals.workspace_id', 'financial_bank_transaction_allocations.workspace_id')
                            ->whereColumn('reversals.allocation_id', 'financial_bank_transaction_allocations.id');
                    })
                    ->lockForUpdate()
                    ->pluck('amount');

                $alreadyAllocatedAmount = '0.0000';
                foreach ($priorAllocations as $priorAmount) {
                    $alreadyAllocatedAmount = Decimal::add($alreadyAllocatedAmount, (string) $priorAmount);
                }

                if (Decimal::compare($alreadyAllocatedAmount, (string) $entry->amount) > 0
                    || Decimal::compare(
                        $amount,
                        Decimal::subtract((string) $entry->amount, $alreadyAllocatedAmount),
                    ) > 0) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.amount" => 'مجموع تخصیص‌های قبلی و این ردیف از مبلغ سند دفترکل بیشتر می‌شود.',
                    ]);
                }

                $legacyEntryMatches = strtoupper((string) $entry->currency) === strtoupper((string) $bank->currency)
                    && Decimal::compare((string) $entry->amount, $amount) >= 0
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

                $alreadyAllocatedToThisBank = DB::table('financial_bank_transaction_allocations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('bank_transaction_id', $bankTransactionId)
                    ->where('journal_entry_id', $journalEntryId)
                    ->whereNotExists(function ($reversals): void {
                        $reversals->selectRaw('1')
                            ->from('financial_bank_transaction_allocation_reversals as reversals')
                            ->whereColumn('reversals.tenant_id', 'financial_bank_transaction_allocations.tenant_id')
                            ->whereColumn('reversals.workspace_id', 'financial_bank_transaction_allocations.workspace_id')
                            ->whereColumn('reversals.allocation_id', 'financial_bank_transaction_allocations.id');
                    })
                    ->exists();

                if ($alreadyAllocatedToThisBank) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.ledger_entry_id" => 'این سند در همین تراکنش بانکی قبلاً تخصیص فعال دارد.',
                    ]);
                }

                $payablePayment = $accountLineSide === 'credit'
                    ? DB::table('financial_payable_payments')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('journal_entry_id', $journalEntryId)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->first(['currency', 'account_currency', 'amount', 'base_amount', 'paid_at'])
                    : null;

                $receivablePayment = $accountLineSide === 'debit'
                    ? DB::table('financial_receivable_payments')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('journal_entry_id', $journalEntryId)
                        ->where('financial_account_id', $bank->financial_account_id)
                        ->first(['currency', 'account_currency', 'amount', 'base_amount', 'received_at'])
                    : null;

                $paymentMatches = false;
                foreach ([$payablePayment, $receivablePayment] as $payment) {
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
                        : (string) $payment->base_amount;
                    $paymentTimestamp = $payment->paid_at ?? $payment->received_at;

                    if (Decimal::compare($accountAmount, $amount) === 0
                        && CarbonImmutable::parse($paymentTimestamp, 'UTC')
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

                if (! $settlementEvent
                    || ! is_string($settlementEvent->note)
                    || preg_match('/^allocation_count:([1-9][0-9]*)$/', $settlementEvent->note, $allocationMatches) !== 1
                    || (int) $allocationMatches[1] !== $allocations->count()) {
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

                    $bankAccountAmount = $paymentCurrency === $accountCurrency
                        ? (string) $payment->amount
                        : (string) $payment->base_amount;

                    if (Decimal::compare($bankAccountAmount, '0') <= 0) {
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
                    ->whereNotExists(function ($reversals): void {
                        $reversals->selectRaw('1')
                            ->from('financial_bank_transaction_allocation_reversals as reversals')
                            ->whereColumn('reversals.tenant_id', 'financial_bank_transaction_allocations.tenant_id')
                            ->whereColumn('reversals.workspace_id', 'financial_bank_transaction_allocations.workspace_id')
                            ->whereColumn('reversals.allocation_id', 'financial_bank_transaction_allocations.id');
                    })
                    ->exists();

                $alreadyChequeReconciled = DB::table('financial_bank_cheque_reconciliation_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn('journal_entry_id', $journalIds)
                    ->whereNotExists(function ($reversals): void {
                        $reversals->selectRaw('1')
                            ->from('financial_bank_transaction_allocation_reversals as reversals')
                            ->whereColumn('reversals.tenant_id', 'financial_bank_transaction_allocations.tenant_id')
                            ->whereColumn('reversals.workspace_id', 'financial_bank_transaction_allocations.workspace_id')
                            ->whereColumn('reversals.allocation_id', 'financial_bank_transaction_allocations.id');
                    })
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

    public function analytics(int $workspaceId, User $actor, array $filters = []): array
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
        $this->chart->ensure($workspace, $actor);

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
            ->get(['id', 'document_number', 'currency', 'total_amount', 'received_amount', 'due_date'])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'number' => $row->document_number,
                'currency' => $row->currency,
                'remaining' => Decimal::subtract((string) $row->total_amount, (string) $row->received_amount),
                'dueDate' => $row->due_date,
                'daysOverdue' => max(0, CarbonImmutable::parse($row->due_date, $organization->timezone)->startOfDay()->diffInDays(CarbonImmutable::now($organization->timezone)->startOfDay(), false)),
            ]);

        // Advanced journal entries are always denominated in the organization's
        // base currency. Their payment records retain the actual account-currency
        // amount, which must be used when presenting a foreign-currency cash account.
        $payableMovementRows = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id')
            ->selectRaw(
                'CASE WHEN UPPER(currency) = UPPER(COALESCE(account_currency, currency)) THEN amount ELSE base_amount END AS account_amount',
            )
            ->unionAll(
                DB::table('financial_payable_payments')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereNotNull('reversal_journal_entry_id')
                    ->select('tenant_id', 'workspace_id')
                    ->selectRaw('reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('financial_account_id')
                    ->selectRaw(
                        'CASE WHEN UPPER(currency) = UPPER(COALESCE(account_currency, currency)) THEN amount ELSE base_amount END AS account_amount',
                    ),
            );

        $payableAccountMovements = DB::query()
            ->fromSub($payableMovementRows, 'payable_movement_rows')
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id')
            ->selectRaw('SUM(account_amount) AS account_amount')
            ->groupBy('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id');

        $receivableMovementRows = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id')
            ->selectRaw(
                'CASE WHEN UPPER(currency) = UPPER(COALESCE(account_currency, currency)) THEN amount ELSE base_amount END AS account_amount',
            )
            ->unionAll(
                DB::table('financial_receivable_payments')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereNotNull('reversal_journal_entry_id')
                    ->select('tenant_id', 'workspace_id')
                    ->selectRaw('reversal_journal_entry_id AS journal_entry_id')
                    ->addSelect('financial_account_id')
                    ->selectRaw(
                        'CASE WHEN UPPER(currency) = UPPER(COALESCE(account_currency, currency)) THEN amount ELSE base_amount END AS account_amount',
                    ),
            );

        $receivableAccountMovements = DB::query()
            ->fromSub($receivableMovementRows, 'receivable_movement_rows')
            ->select('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id')
            ->selectRaw('SUM(account_amount) AS account_amount')
            ->groupBy('tenant_id', 'workspace_id', 'journal_entry_id', 'financial_account_id');

        $accountAmount = 'COALESCE(payable_account_movements.account_amount, receivable_account_movements.account_amount, lines.amount)';
        $bankBalanceAsOf = CarbonImmutable::now((string) $organization->timezone)
            ->utc()
            ->toDateTimeString();

        $bankBalances = DB::table('ledger_lines as lines')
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
            ->leftJoinSub($payableAccountMovements, 'payable_account_movements', function ($join): void {
                $join->on('payable_account_movements.tenant_id', '=', 'lines.tenant_id')
                    ->on('payable_account_movements.workspace_id', '=', 'lines.workspace_id')
                    ->on('payable_account_movements.journal_entry_id', '=', 'lines.ledger_entry_id')
                    ->on('payable_account_movements.financial_account_id', '=', 'lines.financial_account_id');
            })
            ->leftJoinSub($receivableAccountMovements, 'receivable_account_movements', function ($join): void {
                $join->on('receivable_account_movements.tenant_id', '=', 'lines.tenant_id')
                    ->on('receivable_account_movements.workspace_id', '=', 'lines.workspace_id')
                    ->on('receivable_account_movements.journal_entry_id', '=', 'lines.ledger_entry_id')
                    ->on('receivable_account_movements.financial_account_id', '=', 'lines.financial_account_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->where('entries.occurred_at', '<=', $bankBalanceAsOf)
            ->whereIn('accounts.type', ['cash', 'bank'])
            ->where('accounts.is_active', true)
            ->when($branchScope !== null, fn ($query) => $query->whereIn('accounts.branch_id', $branchScope))
            ->select('accounts.id', 'accounts.name', 'accounts.currency', 'lines.side')
            ->selectRaw("{$accountAmount} AS account_amount")
            ->orderBy('accounts.name')
            ->get()
            // Sum individual four-decimal values in PHP. SQLite can return a
            // floating-point SUM with binary residue; the domain Decimal helper
            // keeps the account balance exact across SQLite and MySQL.
            ->groupBy('id')
            ->map(function ($entries): array {
                $account = $entries->first();
                $balance = '0.0000';

                foreach ($entries as $entry) {
                    $amount = (string) $entry->account_amount;
                    $balance = Decimal::add(
                        $balance,
                        $entry->side === 'debit' ? $amount : '-'.$amount,
                    );
                }

                return [
                    'accountId' => (int) $account->id,
                    'name' => $account->name,
                    'currency' => $account->currency,
                    'balance' => $balance,
                ];
            })
            ->values();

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
                'total_amount', 'received_amount', 'due_date',
            ])
            ->merge(
                (clone $receivablesQuery)
                    ->whereDate('due_date', '>=', $today->toDateString())
                    ->orderBy('due_date')
                    ->orderBy('id')
                    ->limit(4000)
                    ->get([
                        'id', 'branch_id', 'document_number', 'currency',
                        'total_amount', 'received_amount', 'due_date',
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
                (string) $document->total_amount,
                (string) $document->received_amount,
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
