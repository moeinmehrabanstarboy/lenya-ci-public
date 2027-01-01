<?php

namespace App\Services\Financial;

use App\Models\AuditEvent;
use App\Models\LedgerEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostFinancialJournalEntry
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
        private readonly AssertBankAccountingPeriodOpen $bankPeriodGuard,
        private readonly AssertFinancialAccountingPeriodOpen $accountingPeriodGuard,
    ) {}

    public function execute(Workspace $workspace, User $actor, array $data): int
    {
        return $this->post($workspace, $actor, $data, null);
    }

    /**
     * Post only a source-backed material issue or finished output. This is
     * not a general Finance permission bypass: the order, immutable WIP row,
     * actor membership, manufacturing permission, entitlement and branch
     * scope are revalidated here before the shared journal is written.
     */
    public function executeForManufacturing(
        Workspace $workspace,
        User $actor,
        array $data,
        int $productionOrderId,
    ): int {
        if ($productionOrderId < 1) {
            throw new \InvalidArgumentException('A production order is required for manufacturing posting.');
        }

        return $this->post($workspace, $actor, $data, $productionOrderId);
    }

    private function post(
        Workspace $workspace,
        User $actor,
        array $data,
        ?int $manufacturingOrderId,
    ): int {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $data, $tenant, $manufacturingOrderId): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($manufacturingOrderId === null) {
                $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);
            } else {
                $this->assertCanPostManufacturingWip(
                    $lockedWorkspace,
                    $tenant,
                    $actor,
                    $data,
                    $manufacturingOrderId,
                );
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['currency', 'timezone', 'currency_precision', 'rounding_mode']);

            if (! $organization) {
                throw ValidationException::withMessages(['workspace' => 'تنظیمات مالی سازمان یافت نشد.']);
            }

            $currency = $this->currencyPolicy->assertCurrency((string) ($data['currency'] ?? $organization->currency));
            if ($currency !== strtoupper((string) $organization->currency)) {
                throw ValidationException::withMessages(['currency' => 'دفترکل حسابداری فقط با ارز مبنای سازمان ثبت می‌شود.']);
            }

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای سند معتبر نیست.']);
            }

            $lines = $data['lines'] ?? [];
            if (! is_array($lines) || count($lines) < 2 || count($lines) > 40) {
                throw ValidationException::withMessages(['lines' => 'سند باید حداقل دو ردیف و حداکثر چهل ردیف داشته باشد.']);
            }

            $normalized = [];
            $debit = '0.0000';
            $credit = '0.0000';
            foreach (array_values($lines) as $index => $line) {
                $side = (string) ($line['side'] ?? '');
                $accountId = (int) ($line['chart_account_id'] ?? 0);
                $amountInput = $line['amount'] ?? null;

                if (! in_array($side, ['debit', 'credit'], true)
                    || $accountId < 1
                    || (! is_string($amountInput) && ! is_int($amountInput))) {
                    throw ValidationException::withMessages(['lines' => 'ساختار ردیف سند معتبر نیست.']);
                }

                $amount = $this->currencyPolicy->normalize(
                    (string) $amountInput,
                    (int) $organization->currency_precision,
                    (string) $organization->rounding_mode,
                );

                if (Decimal::compare($amount, '0') <= 0) {
                    throw ValidationException::withMessages(['lines' => 'مبلغ هر ردیف باید بزرگ‌تر از صفر باشد.']);
                }

                $costCenterId = isset($line['cost_center_id']) && $line['cost_center_id'] !== '' ? (int) $line['cost_center_id'] : null;
                if ($costCenterId !== null && $costCenterId < 1) {
                    throw ValidationException::withMessages(['lines' => 'مرکز هزینه ردیف سند معتبر نیست.']);
                }
                $normalized[] = [
                    'chart_account_id' => $accountId,
                    'cost_center_id' => $costCenterId,
                    'side' => $side,
                    'amount' => $amount,
                    'line_number' => $index + 1,
                ];

                if ($side === 'debit') {
                    $debit = Decimal::add($debit, $amount);
                } else {
                    $credit = Decimal::add($credit, $amount);
                }
            }

            if (Decimal::compare($debit, $credit) !== 0) {
                throw ValidationException::withMessages(['lines' => 'جمع بدهکار و بستانکار سند باید دقیقاً برابر باشد.']);
            }

            $accountIds = collect($normalized)->pluck('chart_account_id')->unique()->values();

            // Lock mapped financial accounts first, matching the lock order used
            // by cash/bank reconciliation and legacy financial transactions.
            $initialMappings = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('id', $accountIds)
                ->get(['id', 'financial_account_id', 'financial_category_id', 'account_type', 'normal_side'])
                ->keyBy('id');

            if ($initialMappings->count() !== $accountIds->count()) {
                throw ValidationException::withMessages(['lines' => 'یکی از حساب‌های کدینگ خارج از فضای کاری است.']);
            }

            $financialAccountIds = $initialMappings
                ->pluck('financial_account_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values();

            $financialAccounts = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('id', $financialAccountIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'type', 'currency', 'branch_id', 'is_active'])
                ->keyBy('id');

            if ($financialAccounts->count() !== $financialAccountIds->count()
                || $financialAccounts->contains(static fn (object $account): bool => ! (bool) $account->is_active)) {
                throw ValidationException::withMessages(['lines' => 'حساب مالی متصل به کدینگ غیرفعال یا خارج از فضای کاری است.']);
            }

            $accounts = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('id', $accountIds)
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'financial_account_id', 'financial_category_id', 'account_type', 'normal_side'])
                ->keyBy('id');

            if ($accounts->count() !== $accountIds->count()) {
                throw ValidationException::withMessages(['lines' => 'یکی از حساب‌های سند غیرفعال یا خارج از فضای کاری است.']);
            }

            $categoryIds = $accounts
                ->pluck('financial_category_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values();

            $categories = $categoryIds->isEmpty()
                ? collect()
                : DB::table('financial_categories')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->whereIn('id', $categoryIds)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id', 'type'])
                    ->keyBy('id');

            if ($categories->count() !== $categoryIds->count()) {
                throw ValidationException::withMessages([
                    'lines' => 'دسته مالی متصل به حساب کدینگ غیرفعال یا خارج از فضای کاری است.',
                ]);
            }

            foreach ($accounts as $chartAccount) {
                $initial = $initialMappings[$chartAccount->id];
                if ((int) ($chartAccount->financial_account_id ?? 0) !== (int) ($initial->financial_account_id ?? 0)
                    || (int) ($chartAccount->financial_category_id ?? 0) !== (int) ($initial->financial_category_id ?? 0)
                    || (string) $chartAccount->account_type !== (string) $initial->account_type
                    || (string) $chartAccount->normal_side !== (string) $initial->normal_side) {
                    throw ValidationException::withMessages(['lines' => 'نگاشت حساب مالی، دسته‌بندی یا ماهیت کدینگ هنگام ثبت سند تغییر کرده است؛ درخواست را دوباره ارسال کنید.']);
                }

                $financialAccountId = $chartAccount->financial_account_id === null
                    ? null
                    : (int) $chartAccount->financial_account_id;
                $financialCategoryId = $chartAccount->financial_category_id === null
                    ? null
                    : (int) $chartAccount->financial_category_id;

                if ($financialAccountId !== null && $financialCategoryId !== null) {
                    throw ValidationException::withMessages([
                        'lines' => 'یک حساب کدینگ نمی‌تواند هم‌زمان به حساب مالی و دسته درآمد/هزینه متصل باشد.',
                    ]);
                }

                if ($financialCategoryId !== null) {
                    $category = $categories[$financialCategoryId];
                    $expectedNormalSide = $category->type === 'income' ? 'credit' : 'debit';

                    if (! in_array($category->type, ['income', 'expense'], true)
                        || $chartAccount->account_type !== $category->type
                        || $chartAccount->normal_side !== $expectedNormalSide) {
                        throw ValidationException::withMessages([
                            'lines' => 'نوع و سمت عادی حساب کدینگ باید با دسته درآمد یا هزینه متصل یکسان باشد.',
                        ]);
                    }
                }
            }

            $sourceType = isset($data['source_type']) ? trim((string) $data['source_type']) : null;
            $sourceId = isset($data['source_id']) ? (int) $data['source_id'] : null;
            if ($sourceType !== null && (strlen($sourceType) > 48 || $sourceId === null || $sourceId < 1)) {
                throw ValidationException::withMessages(['source_type' => 'مرجع سند معتبر نیست.']);
            }

            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
            if ($branchId !== null && ! DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $branchId)
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages(['branch_id' => 'شعبه سند فعال یا متعلق به همین فضای کاری نیست.']);
            }

            foreach ($accounts as $chartAccount) {
                $financialAccountId = $chartAccount->financial_account_id === null
                    ? null
                    : (int) $chartAccount->financial_account_id;
                if ($financialAccountId === null) {
                    continue;
                }

                $financialAccount = $financialAccounts[$financialAccountId];
                if ($financialAccount->branch_id !== null
                    && (int) $financialAccount->branch_id !== (int) ($branchId ?? 0)) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'حساب مالی ردیف سند به شعبه دیگری متصل است.',
                    ]);
                }

                if (strtoupper((string) $financialAccount->currency) !== $currency
                    && ! in_array($sourceType, [
                        'payable_payment',
                        'receivable_payment',
                        'sales_order',
                        'purchase_return_cash_refund',
                        'sale_return_credit_note',
                        'customer_credit_refund',
                    ], true)) {
                    throw ValidationException::withMessages([
                        'currency' => 'حساب مالی متصل به ثبت عمومی باید با ارز دفترکل سند یکسان باشد؛ ارز متفاوت فقط از مسیر تسویه سند دریافتنی یا پرداختنی و با Snapshot مجزا مجاز است.',
                    ]);
                }
            }

            $costCenterIds = collect($normalized)->pluck('cost_center_id')->filter()->unique()->values();
            if ($costCenterIds->isNotEmpty()) {
                $costCenters = DB::table('cost_centers')->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())->whereIn('id', $costCenterIds)
                    ->where('is_active', true)->lockForUpdate()->get(['id', 'branch_id'])->keyBy('id');
                if ($costCenters->count() !== $costCenterIds->count()) {
                    throw ValidationException::withMessages(['lines' => 'مرکز هزینه ردیف سند فعال یا متعلق به همین فضای کاری نیست.']);
                }
                foreach ($normalized as $line) {
                    if ($line['cost_center_id'] === null) {
                        continue;
                    }
                    $center = $costCenters[$line['cost_center_id']];
                    if ($center->branch_id !== null && (int) $center->branch_id !== $branchId) {
                        throw ValidationException::withMessages(['lines' => 'مرکز هزینه باید با شعبه سند یکسان باشد.']);
                    }
                }
            }

            $occurredAt = CarbonImmutable::parse(
                (string) ($data['occurred_at'] ?? now($organization->timezone)),
                (string) $organization->timezone,
            )->utc()->toDateTimeString();

            $this->accountingPeriodGuard->assertOpen(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $occurredAt,
                (string) $organization->timezone,
            );

            $this->bankPeriodGuard->assertOpen(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $financialAccounts
                    ->filter(static fn (object $account): bool => $account->type === 'bank')
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all(),
                $occurredAt,
                (string) $organization->timezone,
            );



            $description = trim((string) ($data['description'] ?? ''));
            if ($description === '' || mb_strlen($description) > 255) {
                throw ValidationException::withMessages(['description' => 'شرح سند الزامی و حداکثر ۲۵۵ نویسه است.']);
            }

            $storedIdempotencyKey = hash('sha256', $idempotencyKey);
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'currency' => $currency,
                'occurred_at' => $occurredAt,
                'description' => $description,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'lines' => $normalized,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $storedIdempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->idempotency_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای سند متفاوتی استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $journalNumber = 'JE-'.now('UTC')->format('YmdHis').'-'.strtoupper(bin2hex(random_bytes(3)));
            $entryId = (int) DB::table('ledger_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'type' => 'journal',
                'amount' => $debit,
                'currency' => $currency,
                'base_currency' => $currency,
                'exchange_rate' => '1.0000',
                'base_amount' => $debit,
                'description' => $journalNumber.' · '.($sourceType ? $sourceType.' '.$sourceId.' · ' : '').$description,
                'occurred_at' => $occurredAt,
                'created_by' => $actor->getKey(),
                'reversal_of_id' => null,
                'idempotency_key' => $storedIdempotencyKey,
                'idempotency_hash' => $payloadHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalized as $line) {
                DB::table('ledger_lines')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'ledger_entry_id' => $entryId,
                    'financial_account_id' => $accounts[$line['chart_account_id']]->financial_account_id,
                    'category_id' => $accounts[$line['chart_account_id']]->financial_category_id,
                    'cost_center_id' => $line['cost_center_id'],
                    'chart_account_id' => $line['chart_account_id'],
                    'line_number' => $line['line_number'],
                    'side' => $line['side'],
                    'amount' => $line['amount'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            AuditEvent::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'financial.journal.posted',
                'subject_type' => 'ledger_entry',
                'subject_id' => $entryId,
                'metadata' => [
                    'journal_number' => $journalNumber,
                    'ledger_entry_id' => $entryId,
                    'currency' => $currency,
                    'base_currency' => $currency,
                    'exchange_rate' => '1.0000',
                    'base_amount' => $debit,
                    'total' => $debit,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                ],
                'occurred_at' => now(),
            ]);

            return $entryId;
        });
    }

    private function assertCanPostManufacturingWip(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        array $data,
        int $productionOrderId,
    ): void {
        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw new AuthorizationException('Manufacturing ledger posting is available only in an active business Workspace.');
        }

        if (($data['source_type'] ?? null) !== 'manufacturing_wip_entry'
            || ! is_int($data['source_id'] ?? null)
            || $data['source_id'] < 1) {
            throw new AuthorizationException('Manufacturing journal posting requires a valid WIP source.');
        }

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        $isTenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->exists();

        if (! $membership || ! $isTenantMember
            || ! $this->permissions->allows((string) $membership->role, 'manufacturing.manage', (int) $workspace->getKey())) {
            throw new AuthorizationException('Active manufacturing management permission is required for this posting.');
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['status']);

        if (! $organization || $organization->status !== 'active') {
            throw new AuthorizationException('Manufacturing ledger posting is blocked for an inactive organization.');
        }

        $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);

        $order = DB::table('manufacturing_production_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productionOrderId)
            ->lockForUpdate()
            ->first(['id', 'branch_id', 'warehouse_id', 'product_id']);

        $wipEntry = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $data['source_id'])
            ->where('production_order_id', $productionOrderId)
            ->lockForUpdate()
            ->first([
                'entry_type',
                'source_type',
                'source_id',
                'quantity',
                'unit_cost',
                'amount',
                'currency',
                'created_by',
            ]);

        if (! $order) {
            throw new AuthorizationException('The manufacturing order is not available in this Workspace.');
        }

        $expectedBranchId = $order->branch_id === null ? null : (int) $order->branch_id;
        $submittedBranchId = $data['branch_id'] ?? null;
        if ($submittedBranchId !== null && (! is_int($submittedBranchId) || $submittedBranchId < 1)) {
            throw ValidationException::withMessages([
                'branch_id' => 'Manufacturing journal branch must be a positive integer or null.',
            ]);
        }

        if ($submittedBranchId !== $expectedBranchId) {
            throw ValidationException::withMessages([
                'branch_id' => 'Manufacturing journal branch must exactly match the source production order branch.',
            ]);
        }

        $this->assertManufacturingBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $actor->getKey(),
            (string) $membership->role,
            $expectedBranchId,
        );

        if (! $wipEntry
            || (int) $wipEntry->created_by !== (int) $actor->getKey()
            || ! (
                ($wipEntry->source_type === 'material_issue' && $wipEntry->entry_type === 'debit')
                || ($wipEntry->source_type === 'production_output' && $wipEntry->entry_type === 'credit')
            )) {
            throw new AuthorizationException('The WIP source is not a valid material issue or finished output for this order.');
        }

        if (Decimal::compare((string) $wipEntry->amount, '0') <= 0
            || Decimal::compare((string) $wipEntry->quantity, '0') <= 0
            || Decimal::compare((string) $wipEntry->unit_cost, '0') <= 0
            || strtoupper((string) ($data['currency'] ?? '')) !== strtoupper((string) $wipEntry->currency)) {
            throw ValidationException::withMessages([
                'lines' => 'The manufacturing journal amount, quantity, unit cost and currency must match a positive immutable WIP source.',
            ]);
        }

        if ($wipEntry->source_type === 'material_issue') {
            $source = DB::table('manufacturing_material_issues')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $wipEntry->source_id)
                ->where('production_order_id', $productionOrderId)
                ->first(['order_material_id', 'inventory_movement_id', 'product_id', 'warehouse_id', 'quantity', 'created_by']);
            $expectedMovementType = 'manufacturing_consumption';
        } else {
            $source = DB::table('manufacturing_production_outputs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $wipEntry->source_id)
                ->where('production_order_id', $productionOrderId)
                ->first(['inventory_movement_id', 'product_id', 'warehouse_id', 'quantity', 'created_by']);
            $expectedMovementType = 'manufacturing_output';
        }

        $sourceProductMatchesOrder = false;
        if ($source) {
            if ($wipEntry->source_type === 'material_issue') {
                $orderMaterial = DB::table('manufacturing_production_order_materials')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('production_order_id', $productionOrderId)
                    ->where('id', $source->order_material_id)
                    ->first(['product_id', 'warehouse_id']);

                $sourceProductMatchesOrder = $orderMaterial
                    && (int) $orderMaterial->product_id === (int) $source->product_id
                    && (int) $orderMaterial->warehouse_id === (int) $source->warehouse_id;
            } else {
                $sourceProductMatchesOrder = (int) $source->product_id === (int) $order->product_id
                    && (int) $source->warehouse_id === (int) $order->warehouse_id;
            }
        }

        if (! $source
            || ! $sourceProductMatchesOrder
            || (int) $source->created_by !== (int) $actor->getKey()
            || Decimal::compare((string) $source->quantity, (string) $wipEntry->quantity) !== 0) {
            throw ValidationException::withMessages([
                'source' => 'The manufacturing WIP entry does not match an authentic source document for this order.',
            ]);
        }

        $movement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $source->inventory_movement_id)
            ->where('type', $expectedMovementType)
            ->where('reference_type', 'manufacturing_order')
            ->where('reference_id', $productionOrderId)
            ->lockForUpdate()
            ->first([
                'id',
                'product_id',
                'warehouse_id',
                'quantity',
                'unit_cost',
                'total_cost',
                'valuation_currency',
                'created_by',
            ]);

        $warehouse = DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $source->warehouse_id)
            ->where('status', 'active')
            ->first(['branch_id']);

        $movementQuantityMatches = $movement
            && ($expectedMovementType === 'manufacturing_consumption'
                ? Decimal::compare((string) $movement->quantity, '-'.(string) $source->quantity) === 0
                : Decimal::compare((string) $movement->quantity, (string) $source->quantity) === 0);

        if (! $movement || ! $warehouse
            || (int) $movement->created_by !== (int) $actor->getKey()
            || (int) $movement->product_id !== (int) $source->product_id
            || (int) $movement->warehouse_id !== (int) $source->warehouse_id
            || ! $movementQuantityMatches
            || $movement->unit_cost === null
            || $movement->total_cost === null
            || $movement->valuation_currency === null
            || Decimal::compare((string) $movement->unit_cost, '0') <= 0
            || Decimal::compare((string) $movement->total_cost, '0') <= 0
            || Decimal::compare((string) $movement->unit_cost, (string) $wipEntry->unit_cost) !== 0
            || Decimal::compare((string) $movement->total_cost, (string) $wipEntry->amount) !== 0
            || strtoupper((string) $movement->valuation_currency) !== strtoupper((string) $wipEntry->currency)
            || (int) ($warehouse->branch_id ?? 0) !== (int) ($order->branch_id ?? 0)) {
            throw ValidationException::withMessages([
                'source' => 'The stock movement, WIP snapshot and production-order branch do not reconcile exactly.',
            ]);
        }

        $mappings = [];
        foreach ([
            'work_in_progress_asset' => ['asset', 'debit'],
            'inventory_asset' => ['asset', 'debit'],
        ] as $mappingRole => [$expectedType, $expectedSide]) {
            $mapping = DB::table('manufacturing_ledger_account_mappings')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('mapping_role', $mappingRole)
                ->orderByDesc('revision')
                ->lockForUpdate()
                ->first(['chart_account_id']);

            if (! $mapping) {
                throw ValidationException::withMessages([
                    'lines' => 'Finance must configure both WIP and Inventory control accounts before manufacturing posting.',
                ]);
            }

            $account = DB::table('financial_chart_accounts as accounts')
                ->where('accounts.tenant_id', $tenant->getKey())
                ->where('accounts.workspace_id', $workspace->getKey())
                ->where('accounts.id', $mapping->chart_account_id)
                ->where('accounts.account_type', $expectedType)
                ->where('accounts.normal_side', $expectedSide)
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
                ->lockForUpdate()
                ->first(['accounts.id']);

            if (! $account) {
                throw ValidationException::withMessages([
                    'lines' => 'A manufacturing control-account mapping is inactive or is no longer a compatible leaf account.',
                ]);
            }

            $mappings[$mappingRole] = (int) $account->id;
        }

        if ($mappings['work_in_progress_asset'] === $mappings['inventory_asset']) {
            throw ValidationException::withMessages([
                'lines' => 'WIP and Inventory must use different control accounts.',
            ]);
        }

        $expectedLines = $wipEntry->source_type === 'material_issue'
            ? [
                ['chart_account_id' => $mappings['work_in_progress_asset'], 'side' => 'debit'],
                ['chart_account_id' => $mappings['inventory_asset'], 'side' => 'credit'],
            ]
            : [
                ['chart_account_id' => $mappings['inventory_asset'], 'side' => 'debit'],
                ['chart_account_id' => $mappings['work_in_progress_asset'], 'side' => 'credit'],
            ];

        $submittedLines = $data['lines'] ?? [];
        if (! is_array($submittedLines) || count($submittedLines) !== 2) {
            throw ValidationException::withMessages([
                'lines' => 'A manufacturing inventory journal must contain exactly two control-account lines.',
            ]);
        }

        foreach ($expectedLines as $expectedIndex => $expectedLine) {
            $submittedLine = $submittedLines[$expectedIndex] ?? null;
            if (! is_array($submittedLine)
                || (int) ($submittedLine['chart_account_id'] ?? 0) !== $expectedLine['chart_account_id']
                || ($submittedLine['side'] ?? null) !== $expectedLine['side']
                || (! is_string($submittedLine['amount'] ?? null) && ! is_int($submittedLine['amount'] ?? null))
                || Decimal::compare((string) ($submittedLine['amount'] ?? '0'), (string) $wipEntry->amount) !== 0) {
                throw ValidationException::withMessages([
                    'lines' => 'Manufacturing journal lines must match the exact WIP/Inventory accounts, direction and source amount.',
                ]);
            }
        }

        $branchId = $order->branch_id === null ? null : (int) $order->branch_id;
        $role = (string) $membership->role;
        $requestedBranchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;

        if ($requestedBranchId !== $branchId) {
            throw new AuthorizationException('The journal branch must match the source production order.');
        }

        if ($branchId === null) {
            if (! in_array($role, ['owner', 'admin', 'manager'], true)) {
                throw new AuthorizationException('Only Workspace administrators may post manufacturing entries for shared resources.');
            }

            return;
        }

        $branch = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branchId)
            ->where('status', 'active')
            ->first(['organization_id']);

        if (! $branch) {
            throw new AuthorizationException('The production order branch is not active in this Workspace.');
        }

        if (in_array($role, ['owner', 'admin', 'manager'], true)) {
            return;
        }

        $allowed = DB::table('branch_memberships as memberships')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'memberships.branch_id')
                    ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                    ->on('branches.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenant->getKey())
            ->where('memberships.workspace_id', $workspace->getKey())
            ->where('memberships.user_id', $actor->getKey())
            ->where('memberships.status', 'active')
            ->where('branches.status', 'active')
            ->where(function ($query) use ($branchId, $branch): void {
                $query->where(function ($direct) use ($branchId): void {
                    $direct->where('memberships.branch_id', $branchId)
                        ->whereIn('memberships.role', ['branch_manager', 'supervisor', 'employee', 'operator']);
                })->orWhere(function ($organizationScope) use ($branch): void {
                    $organizationScope->where('memberships.role', 'organization_manager')
                        ->where('branches.organization_id', $branch->organization_id);
                });
            })
            ->exists();

        if (! $allowed) {
            throw new AuthorizationException('The actor does not have write access to the production order branch.');
        }
    }

    private function assertManufacturingBranchScope(
        int $tenantId,
        int $workspaceId,
        int $actorId,
        string $workspaceRole,
        ?int $branchId,
    ): void {
        if ($branchId === null) {
            if (! in_array($workspaceRole, ['owner', 'admin', 'manager'], true)) {
                throw new AuthorizationException('Only Workspace managers may post manufacturing journals for Workspace-wide orders.');
            }

            return;
        }

        $branch = DB::table('branches')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $branchId)
            ->where('status', 'active')
            ->first(['id', 'organization_id']);

        if (! $branch) {
            throw new AuthorizationException('The source production-order branch is not active in this Workspace.');
        }

        if (in_array($workspaceRole, ['owner', 'admin', 'manager'], true)) {
            return;
        }

        $allowed = DB::table('branch_memberships as memberships')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'memberships.branch_id')
                    ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                    ->on('branches.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenantId)
            ->where('memberships.workspace_id', $workspaceId)
            ->where('memberships.user_id', $actorId)
            ->where('memberships.status', 'active')
            ->where('branches.status', 'active')
            ->where(function ($query) use ($branchId, $branch): void {
                $query->where(function ($direct) use ($branchId): void {
                    $direct->where('memberships.branch_id', $branchId)
                        ->whereIn('memberships.role', ['branch_manager', 'supervisor', 'employee', 'operator']);
                })->orWhere(function ($organization) use ($branch): void {
                    $organization->where('memberships.role', 'organization_manager')
                        ->where('branches.organization_id', $branch->organization_id);
                });
            })
            ->exists();

        if (! $allowed) {
            throw new AuthorizationException('Active membership in the source branch is required for manufacturing journal posting.');
        }
    }
}
