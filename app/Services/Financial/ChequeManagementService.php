<?php

namespace App\Services\Financial;

use App\Models\LedgerEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ChequeManagementService
{
    private const STATUSES = [
        'incoming' => ['registered', 'deposited', 'cleared', 'returned', 'voided'],
        'outgoing' => ['registered', 'issued', 'cleared', 'returned', 'voided'],
    ];

    private const TRANSITIONS = [
        'incoming' => [
            'registered' => ['deposited', 'voided'],
            'deposited' => ['returned'],
            'returned' => ['deposited', 'voided'],
        ],
        'outgoing' => [
            'registered' => ['issued', 'voided'],
            'issued' => ['returned'],
            'returned' => ['issued', 'voided'],
        ],
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly WorkspacePermission $permissions,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly ResolveFinancialExchangeRate $exchangeRateResolver,
        private readonly ReverseFinancialTransaction $financialReversals,
    ) {}

    private function scope(int $workspaceId, User $actor, bool $write = false): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        if ($write) {
            $this->authorization->assertCanManage($workspace, $tenant, $actor, true);
        } else {
            $this->authorization->assertCanView($workspace, $tenant, $actor, 'cheques.view');
        }

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        abort_unless($membership, 403);
        $this->permissions->assert(
            (string) $membership->role,
            $write ? 'cheques.manage' : 'cheques.view',
            (int) $workspace->getKey(),
        );

        $branchScope = in_array((string) $membership->role, ['owner', 'admin'], true)
            ? null
            : DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

        $payrollBranchScope = $this->payrollCompensationBranchScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
            (string) $membership->role,
        );

        return [
            $tenant,
            $workspace,
            $branchScope,
            $this->permissions->allows((string) $membership->role, 'finance.manage', (int) $workspace->getKey())
                && $this->permissions->allows((string) $membership->role, 'cheques.manage', (int) $workspace->getKey()),
            $payrollBranchScope,
        ];
    }

    /** @param  list<int>|null  $branchScope */
    private function assertBranchScope(?int $branchId, ?array $branchScope): void
    {
        if ($branchScope !== null && ($branchId === null || ! in_array($branchId, $branchScope, true))) {
            throw new AuthorizationException('دسترسی به چک‌های این شعبه برای شما مجاز نیست.');
        }
    }

    /**
     * Salary payables are sensitive compensation records. Cheque operators
     * only receive them when they independently have payroll compensation
     * visibility in the same Branch scope.
     *
     * @return list<int>|null Null is workspace-wide authorized payroll access;
     *                        [] means no payroll compensation access.
     */
    private function payrollCompensationBranchScope(
        int $tenantId,
        int $workspaceId,
        User $actor,
        string $role,
    ): ?array {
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
     * Apply payroll privacy separately from cheque/finance visibility.
     *
     * @param  list<int>|null  $payrollBranchScope
     */
    private function assertPayrollPayableAccess(object $payable, ?array $payrollBranchScope): void
    {
        if (($payable->payroll_slip_id ?? null) === null) {
            return;
        }

        $branchId = $payable->branch_id === null ? null : (int) $payable->branch_id;
        if ($payrollBranchScope === []
            || ($payrollBranchScope !== null
                && ($branchId === null || ! in_array($branchId, $payrollBranchScope, true)))) {
            throw new AuthorizationException(
                'برای اتصال چک به پرداختنی حقوق، مجوز مشاهده جبران خدمات در شعبه مربوط لازم است.'
            );
        }
    }

    /**
     * Hide cheque instruments that are linked to salary payables unless the
     * actor has compensation visibility for every linked salary payable.
     *
     * @param  list<int>|null  $payrollBranchScope
     */
    private function constrainPayrollChequeVisibility($query, ?array $payrollBranchScope, string $chequeAlias = 'financial_cheques'): void
    {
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
     * Verify the linked salary documents for one cheque before a read or
     * mutation. This also covers multi-allocation cheques whose legacy
     * primary document is a supplier payable.
     *
     * @param  list<int>|null  $payrollBranchScope
     */
    private function assertChequePayrollAccess(
        int $tenantId,
        int $workspaceId,
        object $cheque,
        ?array $payrollBranchScope,
    ): void {
        if ($payrollBranchScope === null) {
            return;
        }

        if (($cheque->payable_id ?? null) !== null) {
            $payable = DB::table('financial_payables')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $cheque->payable_id)
                ->first(['branch_id', 'payroll_slip_id']);

            if ($payable) {
                $this->assertPayrollPayableAccess($payable, $payrollBranchScope);
            }
        }

        $salaryAllocations = DB::table('financial_cheque_settlement_allocations as allocations')
            ->join('financial_payables as payables', function ($join): void {
                $join->on('payables.id', '=', 'allocations.payable_id')
                    ->on('payables.tenant_id', '=', 'allocations.tenant_id')
                    ->on('payables.workspace_id', '=', 'allocations.workspace_id');
            })
            ->where('allocations.tenant_id', $tenantId)
            ->where('allocations.workspace_id', $workspaceId)
            ->where('allocations.cheque_id', $cheque->id)
            ->where('allocations.document_type', 'payable')
            ->whereNotNull('payables.payroll_slip_id')
            ->get(['payables.branch_id', 'payables.payroll_slip_id']);

        foreach ($salaryAllocations as $payable) {
            $this->assertPayrollPayableAccess($payable, $payrollBranchScope);
        }
    }

    /**
     * Cheque face values retain their own currency and cheque-to-base rate.
     * Settlement may use any supported bank-account currency. When that currency
     * is neither the cheque/document currency nor the workspace base currency,
     * the caller provides a separate account-side amount and account-to-base FX
     * rate to the shared payable/receivable payment services.
     */
    private function normalizeChequeExchangeRate(
        int $tenantId,
        int $workspaceId,
        string $currency,
        string $baseCurrency,
        mixed $rawRate,
        string $effectiveOn,
    ): string {
        $currency = $this->currencyPolicy->assertCurrency($currency);
        $baseCurrency = $this->currencyPolicy->assertCurrency($baseCurrency);
        $normalizedOverride = null;

        if ($rawRate !== null && $rawRate !== '') {
            if (! is_string($rawRate) && ! is_int($rawRate)) {
                throw ValidationException::withMessages([
                    'exchange_rate' => 'نرخ تبدیل ارسالی معتبر نیست.',
                ]);
            }

            try {
                $normalizedOverride = $this->currencyPolicy->normalize((string) $rawRate, 4, 'half_up');
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'exchange_rate' => 'نرخ تبدیل باید عدد مثبت و حداکثر با چهار رقم اعشار باشد.',
                ]);
            }

            if (Decimal::compare($normalizedOverride, '0') <= 0
                || Decimal::compare($normalizedOverride, (string) $rawRate) !== 0) {
                throw ValidationException::withMessages([
                    'exchange_rate' => 'نرخ تبدیل باید مثبت و بدون گردکردن پنهان ثبت شود.',
                ]);
            }
        }

        if ($currency === $baseCurrency) {
            if ($normalizedOverride !== null && Decimal::compare($normalizedOverride, '1.0000') !== 0) {
                throw ValidationException::withMessages([
                    'exchange_rate' => 'نرخ ارز مبنای سازمان برای چک همیشه ۱ است.',
                ]);
            }

            return '1.0000';
        }

        $registeredRate = $this->exchangeRateResolver->execute(
            $tenantId,
            $workspaceId,
            $baseCurrency,
            $currency,
            $effectiveOn,
        );

        if ($normalizedOverride !== null && Decimal::compare($normalizedOverride, $registeredRate) !== 0) {
            throw ValidationException::withMessages([
                'exchange_rate' => 'نرخ چک با revision معتبر Workspace برای تاریخ مؤثر یکسان نیست.',
            ]);
        }

        return $registeredRate;
    }

    private function chequeFxEffectiveOn(object $cheque, string $timezone): string
    {
        if (is_string($cheque->issue_date ?? null) && trim((string) $cheque->issue_date) !== '') {
            return (string) $cheque->issue_date;
        }

        return CarbonImmutable::parse((string) $cheque->created_at, 'UTC')
            ->setTimezone($timezone)
            ->toDateString();
    }

    private function assertStoredChequeExchangeRate(string $currency, string $baseCurrency, mixed $rawRate): void
    {
        if (strtoupper($currency) === strtoupper($baseCurrency)) {
            if ($rawRate !== null && Decimal::compare((string) $rawRate, '1.0000') !== 0) {
                throw ValidationException::withMessages([
                    'exchange_rate' => 'Snapshot نرخ ارز مبنای چک معتبر نیست.',
                ]);
            }

            return;
        }

        if ((! is_string($rawRate) && ! is_int($rawRate) && ! is_float($rawRate))
            || ! is_finite((float) $rawRate)
            || trim((string) $rawRate) === '') {
            throw ValidationException::withMessages([
                'exchange_rate' => 'Snapshot نرخ تاریخی چک موجود نیست.',
            ]);
        }

        try {
            $rate = $this->currencyPolicy->normalize((string) $rawRate, 4, 'half_up');
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'exchange_rate' => 'Snapshot نرخ تاریخی چک معتبر نیست.',
            ]);
        }

        if (Decimal::compare($rate, '0') <= 0 || Decimal::compare($rate, (string) $rawRate) !== 0) {
            throw ValidationException::withMessages([
                'exchange_rate' => 'Snapshot نرخ تاریخی چک معتبر نیست.',
            ]);
        }
    }

    private function assertSettlementBankCurrency(object $cheque, object $bankAccount, object $organization): string
    {
        $chequeCurrency = strtoupper((string) $cheque->currency);
        $baseCurrency = strtoupper((string) $organization->currency);
        $accountCurrency = strtoupper((string) $bankAccount->currency);

        if (! in_array($accountCurrency, [$chequeCurrency, $baseCurrency], true)) {
            throw ValidationException::withMessages([
                'cheque' => 'ارز حساب بانکی باید با ارز چک یا ارز مبنای سازمان یکسان باشد.',
            ]);
        }

        $this->currencyPolicy->assertCurrency($accountCurrency);

        // SQLite may hydrate DECIMAL as a float while MySQL returns a string.
        // Normalize the persisted four-place snapshot before strict validation.
        $storedRate = $cheque->exchange_rate ?? null;
        if (is_float($storedRate) && is_finite($storedRate)) {
            $storedRate = number_format($storedRate, 4, '.', '');
        }

        // Settlement must preserve the immutable registration-time rate;
        // never resolve a newer revision when re-reading an existing cheque.
        $this->assertStoredChequeExchangeRate($chequeCurrency, $baseCurrency, $storedRate);

        if ($chequeCurrency === $baseCurrency) {
            return '1.0000';
        }

        return $this->currencyPolicy->normalize((string) $storedRate, 4, 'half_up');
    }

    public function pageData(int $workspaceId, User $actor, array $filters = []): array
    {
        [$tenant, $workspace, $branchScope, $canManage, $payrollBranchScope] = $this->scope($workspaceId, $actor);
        $query = DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($q) => $q->whereIn('branch_id', $branchScope));
        $this->constrainPayrollChequeVisibility($query, $payrollBranchScope);
        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($nested) use ($search): void {
                $nested->where('cheque_number', 'like', '%'.$search.'%')
                    ->orWhere('party_name', 'like', '%'.$search.'%')
                    ->orWhere('bank_name', 'like', '%'.$search.'%')
                    ->orWhere('reference', 'like', '%'.$search.'%');
            });
        }

        $currentPage = max(1, (int) ($filters['page'] ?? 1));
        $perPage = in_array((int) ($filters['per_page'] ?? 25), [25, 50], true)
            ? (int) ($filters['per_page'] ?? 25)
            : 25;
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency', 'currency_precision']);

        abort_unless($organization, 404);

        $printLayoutRecord = DB::table('financial_cheque_print_layouts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first();

        $printLayout = $this->printLayoutPayload($printLayoutRecord);
        $canManagePrintLayout = $canManage && $branchScope === null;

        if (! empty($filters['direction'])) {
            $query->where('direction', $filters['direction']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', $filters['branch_id']);
        }

        // Count only after all request filters have been applied so the
        // pagination metadata matches the records shown on the current query.
        $totalCheques = (clone $query)->count();

        $cheques = $query
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->offset(($currentPage - 1) * $perPage)
            ->limit($perPage)
            ->get([
                'id', 'branch_id', 'cheque_book_id', 'financial_account_id', 'payable_id',
                'receivable_id', 'direction', 'cheque_number', 'bank_name', 'party_name',
                'amount', 'currency', 'issue_date', 'due_date', 'status', 'reference', 'note',
                'current_holder_name', 'current_holder_reference',
            ])->map(function (object $cheque) use ($organization): array {
                $data = (array) $cheque;
                $currency = strtoupper((string) $cheque->currency);
                $data['currency_precision'] = $currency === strtoupper((string) $organization->currency)
                    ? (int) $organization->currency_precision
                    : $this->currencyPolicy->precision($currency);

                return $data;
            })->all();

        return [
            'baseCurrency' => strtoupper((string) $organization->currency),
            'pagination' => [
                'currentPage' => $currentPage,
                'perPage' => $perPage,
                'total' => $totalCheques,
                'lastPage' => max(1, (int) ceil($totalCheques / $perPage)),
            ],
            'filters' => [
                'search' => (string) ($filters['search'] ?? ''),
                'direction' => $filters['direction'] ?? null,
                'status' => $filters['status'] ?? null,
                'branch_id' => $filters['branch_id'] ?? null,
            ],
            'canManage' => $canManage,
            'canManagePrintLayout' => $canManagePrintLayout,
            'workingCalendar' => $this->workingCalendarPayload(
                $tenant,
                $workspace,
                $branchScope,
                $canManage,
            ),
            'printLayout' => $printLayout,
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
            ],
            'cheques' => $cheques,
            'books' => DB::table('financial_cheque_books')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->when($branchScope !== null, fn ($q) => $q->whereIn('branch_id', $branchScope))
                ->orderBy('bank_name')
                ->get(['id', 'financial_account_id', 'bank_name', 'account_reference', 'series', 'first_number', 'last_number', 'next_number', 'branch_id'])
                ->map(static fn (object $book): array => (array) $book)
                ->all(),
            'accounts' => DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->when($branchScope !== null, fn ($q) => $q->whereIn('branch_id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'currency', 'branch_id'])
                ->map(static fn (object $account): array => (array) $account)
                ->all(),
            'branches' => DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->when($branchScope !== null, fn ($q) => $q->whereIn('id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(static fn (object $branch): array => (array) $branch)
                ->all(),
            'allocatablePayables' => $canManage ? DB::table('financial_payables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('status', ['open', 'partially_paid'])
                ->where(function ($query) use ($payrollBranchScope): void {
                    $query->whereNull('payroll_slip_id');

                    if ($payrollBranchScope === null) {
                        $query->orWhereNotNull('payroll_slip_id');
                    } elseif ($payrollBranchScope !== []) {
                        $query->orWhere(function ($payrollQuery) use ($payrollBranchScope): void {
                            $payrollQuery->whereNotNull('payroll_slip_id')
                                ->whereIn('branch_id', $payrollBranchScope);
                        });
                    }
                })
                ->when($branchScope !== null, fn ($q) => $q->whereIn('branch_id', $branchScope))
                ->orderByDesc('due_date')
                ->limit(200)
                ->get(['id', 'branch_id', 'document_number', 'currency', 'total_amount', 'paid_amount'])
                ->map(static fn (object $document): array => [
                    'id' => (int) $document->id,
                    'branch_id' => $document->branch_id === null ? null : (int) $document->branch_id,
                    'document_number' => (string) $document->document_number,
                    'currency' => (string) $document->currency,
                    'remaining_amount' => Decimal::subtract(
                        (string) $document->total_amount,
                        (string) $document->paid_amount,
                    ),
                ])
                ->all() : [],
            'allocatableReceivables' => $canManage ? DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('status', ['open', 'partially_paid'])
                ->when($branchScope !== null, fn ($q) => $q->whereIn('branch_id', $branchScope))
                ->orderByDesc('due_date')
                ->limit(200)
                ->get(['id', 'branch_id', 'document_number', 'currency', 'total_amount', 'received_amount'])
                ->map(static fn (object $document): array => [
                    'id' => (int) $document->id,
                    'branch_id' => $document->branch_id === null ? null : (int) $document->branch_id,
                    'document_number' => (string) $document->document_number,
                    'currency' => (string) $document->currency,
                    'remaining_amount' => Decimal::subtract(
                        (string) $document->total_amount,
                        (string) $document->received_amount,
                    ),
                ])
                ->all() : [],
        ];
    }

    /**
     * Save the workspace-wide cheque print template. Branch operators cannot
     * change a template shared by the whole workspace.
     *
     * @param  array<string, mixed>  $data
     */
    public function savePrintLayout(int $workspaceId, User $actor, array $data): void
    {
        [$tenant, $workspace, $branchScope, $canManage] = $this->scope($workspaceId, $actor, true);

        if (! $canManage || $branchScope !== null) {
            throw new AuthorizationException('فقط مدیر مالی فضای کاری می‌تواند قالب چاپ مشترک چک‌ها را تغییر دهد.');
        }

        $paperSize = strtoupper(trim((string) ($data['paper_size'] ?? 'A4')));
        if (! in_array($paperSize, ['A4', 'A5', 'LETTER'], true)) {
            throw ValidationException::withMessages([
                'paper_size' => 'اندازه کاغذ باید A4، A5 یا Letter باشد.',
            ]);
        }

        $templateName = trim((string) ($data['template_name'] ?? ''));
        if ($templateName === '' || mb_strlen($templateName) > 80) {
            throw ValidationException::withMessages([
                'template_name' => 'نام قالب باید بین ۱ تا ۸۰ نویسه باشد.',
            ]);
        }

        $headerText = filled($data['header_text'] ?? null)
            ? trim((string) $data['header_text'])
            : null;
        $footerText = filled($data['footer_text'] ?? null)
            ? trim((string) $data['footer_text'])
            : null;

        DB::transaction(function () use (
            $tenant,
            $workspace,
            $actor,
            $templateName,
            $paperSize,
            $headerText,
            $footerText,
            $data,
        ): void {
            DB::table('workspaces')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $workspace->getKey())
                ->lockForUpdate()
                ->first(['id']);

            $existing = DB::table('financial_cheque_print_layouts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first();

            $values = [
                'template_name' => $templateName,
                'paper_size' => $paperSize,
                'header_text' => $headerText,
                'footer_text' => $footerText,
                'show_branch' => (bool) ($data['show_branch'] ?? false),
                'show_bank_account' => (bool) ($data['show_bank_account'] ?? false),
                'show_reference' => (bool) ($data['show_reference'] ?? false),
                'show_notes' => (bool) ($data['show_notes'] ?? false),
                'show_status_history' => (bool) ($data['show_status_history'] ?? false),
                'show_holder_history' => (bool) ($data['show_holder_history'] ?? false),
                'show_settlement_allocations' => (bool) ($data['show_settlement_allocations'] ?? false),
                'show_reversals' => (bool) ($data['show_reversals'] ?? false),
                'show_bank_reconciliation' => (bool) ($data['show_bank_reconciliation'] ?? false),
                'updated_by' => $actor->getKey(),
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('financial_cheque_print_layouts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $existing->id)
                    ->update($values);
                $layoutId = (int) $existing->id;
                $event = 'updated';
            } else {
                $layoutId = (int) DB::table('financial_cheque_print_layouts')->insertGetId(array_merge($values, [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'created_by' => $actor->getKey(),
                    'created_at' => now(),
                ]));
                $event = 'created';
            }

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.cheque.print_layout.'.$event,
                'financial_cheque_print_layout',
                $layoutId,
                [
                    'paper_size' => $paperSize,
                    'template_name_length' => mb_strlen($templateName),
                    'has_header' => $headerText !== null,
                    'has_footer' => $footerText !== null,
                ],
            );
        });
    }

    /**
     * @return array<string, bool|string|null>
     */
    private function printLayoutPayload(?object $layout): array
    {
        return [
            'templateName' => $layout === null ? 'قالب پیش‌فرض چک' : (string) $layout->template_name,
            'paperSize' => $layout === null ? 'A4' : (string) $layout->paper_size,
            'headerText' => $layout?->header_text,
            'footerText' => $layout?->footer_text,
            'showBranch' => $layout === null ? true : (bool) $layout->show_branch,
            'showBankAccount' => $layout === null ? true : (bool) $layout->show_bank_account,
            'showReference' => $layout === null ? true : (bool) $layout->show_reference,
            'showNotes' => $layout === null ? true : (bool) $layout->show_notes,
            'showStatusHistory' => $layout === null ? true : (bool) $layout->show_status_history,
            'showHolderHistory' => $layout === null ? true : (bool) $layout->show_holder_history,
            'showSettlementAllocations' => $layout === null ? true : (bool) $layout->show_settlement_allocations,
            'showReversals' => $layout === null ? true : (bool) $layout->show_reversals,
            'showBankReconciliation' => $layout === null ? true : (bool) $layout->show_bank_reconciliation,
        ];
    }

    public function workingCalendarData(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $branchScope, $canManage] = $this->scope($workspaceId, $actor);

        return $this->workingCalendarPayload($tenant, $workspace, $branchScope, $canManage);
    }

    /**
     * @param  list<int|string>  $days  ISO weekdays: Monday=1 through Sunday=7.
     */
    public function saveWorkingDays(int $workspaceId, User $actor, array $days): void
    {
        [$tenant, $workspace, $branchScope, $canManage] = $this->scope($workspaceId, $actor, true);

        if (! $canManage || $branchScope !== null) {
            throw new AuthorizationException('فقط مدیر مالی فضای کاری می‌تواند تقویم مشترک سررسیدها را تغییر دهد.');
        }

        $workingDays = array_values(array_unique(array_map(static fn ($day): int => (int) $day, $days)));
        sort($workingDays);

        if ($workingDays === [] || count($workingDays) > 7
            || array_diff($workingDays, [1, 2, 3, 4, 5, 6, 7]) !== []) {
            throw ValidationException::withMessages([
                'working_days' => 'حداقل یک روز کاری و حداکثر هفت روز معتبر انتخاب کنید.',
            ]);
        }

        DB::transaction(function () use ($tenant, $workspace, $actor, $workingDays): void {
            DB::table('workspaces')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $workspace->getKey())
                ->lockForUpdate()
                ->first(['id']);

            $calendar = DB::table('financial_working_calendars')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first(['id', 'working_days']);

            $before = $calendar === null
                ? null
                : ['working_days' => $this->decodeWorkingDays($calendar->working_days)];

            $now = now();
            if ($calendar === null) {
                $calendarId = (int) DB::table('financial_working_calendars')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'working_days' => json_encode($workingDays, JSON_THROW_ON_ERROR),
                    'created_by' => $actor->getKey(),
                    'updated_by' => $actor->getKey(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $eventKey = 'created';
            } else {
                $calendarId = (int) $calendar->id;
                DB::table('financial_working_calendars')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $calendarId)
                    ->update([
                        'working_days' => json_encode($workingDays, JSON_THROW_ON_ERROR),
                        'updated_by' => $actor->getKey(),
                        'updated_at' => $now,
                    ]);
                $eventKey = 'working_days_updated';
            }

            $after = ['working_days' => $workingDays];
            $this->recordWorkingCalendarEvent(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $calendarId,
                null,
                $eventKey,
                $before,
                $after,
                $actor,
                ['working_day_count' => count($workingDays)],
            );

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.working_calendar.'.$eventKey,
                'financial_working_calendar',
                $calendarId,
                ['working_day_count' => count($workingDays)],
            );
        });
    }

    /**
     * Add or replace one explicit workspace-wide date override.
     *
     * @param  array{calendar_date:string,is_working_day:bool,label:string}  $data
     */
    public function saveCalendarOverride(int $workspaceId, User $actor, array $data): int
    {
        [$tenant, $workspace, $branchScope, $canManage] = $this->scope($workspaceId, $actor, true);

        if (! $canManage || $branchScope !== null) {
            throw new AuthorizationException('فقط مدیر مالی فضای کاری می‌تواند تعطیلات و استثناهای تقویم را تغییر دهد.');
        }

        $date = trim((string) ($data['calendar_date'] ?? ''));
        $label = trim((string) ($data['label'] ?? ''));
        $isWorkingDay = $data['is_working_day'] ?? null;

        try {
            $parsedDate = Carbon::createFromFormat('!Y-m-d', $date);
        } catch (\Throwable) {
            $parsedDate = false;
        }

        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $date) {
            throw ValidationException::withMessages([
                'calendar_date' => 'تاریخ باید در قالب سال-ماه-روز معتبر باشد.',
            ]);
        }

        if (! is_bool($isWorkingDay) || mb_strlen($label) < 1 || mb_strlen($label) > 120) {
            throw ValidationException::withMessages([
                'label' => 'عنوان روز و وضعیت کاری آن معتبر نیست.',
            ]);
        }

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $actor,
            $date,
            $label,
            $isWorkingDay,
        ): int {
            DB::table('workspaces')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $workspace->getKey())
                ->lockForUpdate()
                ->first(['id']);

            $calendar = DB::table('financial_working_calendars')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first(['id', 'working_days']);

            if (! $calendar) {
                throw ValidationException::withMessages([
                    'working_days' => 'ابتدا روزهای کاری هفته را ذخیره کنید.',
                ]);
            }

            $existing = DB::table('financial_working_calendar_overrides')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('calendar_date', $date)
                ->lockForUpdate()
                ->first(['id', 'is_working_day', 'label', 'is_active']);

            $before = $existing === null ? null : [
                'calendar_date' => $date,
                'is_working_day' => (bool) $existing->is_working_day,
                'label' => (string) $existing->label,
                'is_active' => (bool) $existing->is_active,
            ];

            $now = now();
            if ($existing === null) {
                $overrideId = (int) DB::table('financial_working_calendar_overrides')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'calendar_id' => $calendar->id,
                    'calendar_date' => $date,
                    'is_working_day' => $isWorkingDay,
                    'label' => $label,
                    'is_active' => true,
                    'created_by' => $actor->getKey(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $eventKey = 'override_created';
            } else {
                $overrideId = (int) $existing->id;
                DB::table('financial_working_calendar_overrides')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $overrideId)
                    ->update([
                        'is_working_day' => $isWorkingDay,
                        'label' => $label,
                        'is_active' => true,
                        'updated_at' => $now,
                    ]);
                $eventKey = (bool) $existing->is_active ? 'override_updated' : 'override_reactivated';
            }

            $after = [
                'calendar_date' => $date,
                'is_working_day' => $isWorkingDay,
                'label' => $label,
                'is_active' => true,
            ];

            $this->recordWorkingCalendarEvent(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $calendar->id,
                $overrideId,
                $eventKey,
                $before,
                $after,
                $actor,
                [
                    'calendar_date' => $date,
                    'is_working_day' => $isWorkingDay,
                    'label_length' => mb_strlen($label),
                ],
            );

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.working_calendar.'.$eventKey,
                'financial_working_calendar',
                (int) $calendar->id,
                [
                    'calendar_date' => $date,
                    'is_working_day' => $isWorkingDay,
                    'label_length' => mb_strlen($label),
                ],
            );

            return $overrideId;
        });
    }

    public function disableCalendarOverride(int $workspaceId, int $overrideId, User $actor): void
    {
        [$tenant, $workspace, $branchScope, $canManage] = $this->scope($workspaceId, $actor, true);

        if (! $canManage || $branchScope !== null) {
            throw new AuthorizationException('فقط مدیر مالی فضای کاری می‌تواند استثنای تقویم را غیرفعال کند.');
        }

        DB::transaction(function () use ($tenant, $workspace, $overrideId, $actor): void {
            DB::table('workspaces')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $workspace->getKey())
                ->lockForUpdate()
                ->first(['id']);

            $override = DB::table('financial_working_calendar_overrides')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $overrideId)
                ->lockForUpdate()
                ->first();

            abort_unless($override, 404);
            if (! (bool) $override->is_active) {
                throw ValidationException::withMessages([
                    'override' => 'این استثنا قبلاً غیرفعال شده است.',
                ]);
            }

            DB::table('financial_working_calendar_overrides')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $overrideId)
                ->update([
                    'is_active' => false,
                    'updated_at' => now(),
                ]);

            $this->recordWorkingCalendarEvent(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $override->calendar_id,
                $overrideId,
                'override_disabled',
                [
                    'calendar_date' => (string) $override->calendar_date,
                    'is_working_day' => (bool) $override->is_working_day,
                    'label' => (string) $override->label,
                    'is_active' => true,
                ],
                [
                    'calendar_date' => (string) $override->calendar_date,
                    'is_working_day' => (bool) $override->is_working_day,
                    'label' => (string) $override->label,
                    'is_active' => false,
                ],
                $actor,
                [
                    'calendar_date' => (string) $override->calendar_date,
                    'is_working_day' => (bool) $override->is_working_day,
                ],
            );

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.working_calendar.override_disabled',
                'financial_working_calendar',
                (int) $override->calendar_id,
                ['calendar_date' => (string) $override->calendar_date],
            );
        });
    }

    public function agingData(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $branchScope, $canManage, $payrollBranchScope] = $this->scope($workspaceId, $actor);
        $workingCalendar = $this->workingCalendarPayload($tenant, $workspace, $branchScope, $canManage);
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        abort_unless($organization, 404);

        $timezone = filled($organization->timezone)
            ? (string) $organization->timezone
            : (string) config('app.timezone', 'UTC');
        $asOf = Carbon::now($timezone)->startOfDay();
        $today = $asOf->toDateString();
        $sevenDays = $asOf->copy()->addDays(7)->toDateString();
        $thirtyDays = $asOf->copy()->addDays(30)->toDateString();

        $bucketsQuery = DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope));
        $this->constrainPayrollChequeVisibility($bucketsQuery, $payrollBranchScope);
        $bucketTotals = [];

        foreach ($bucketsQuery
            ->whereIn('status', ['registered', 'deposited', 'issued', 'returned'])
            ->orderBy('id')
            ->select(['id', 'direction', 'currency', 'status', 'due_date', 'amount'])
            ->cursor() as $cheque) {
            $dueDate = (string) $cheque->due_date;
            $bucket = $dueDate < $today
                ? 'overdue'
                : ($dueDate === $today
                    ? 'due_today'
                    : ($dueDate <= $sevenDays
                        ? 'due_7_days'
                        : ($dueDate <= $thirtyDays ? 'due_30_days' : 'later')));

            $key = implode('|', [
                (string) $cheque->direction,
                strtoupper((string) $cheque->currency),
                (string) $cheque->status,
                $bucket,
            ]);

            $bucketTotals[$key] ??= [
                'direction' => (string) $cheque->direction,
                'currency' => strtoupper((string) $cheque->currency),
                'status' => (string) $cheque->status,
                'bucket' => $bucket,
                'count' => 0,
                'amount' => '0.0000',
            ];
            $bucketTotals[$key]['count']++;
            $bucketTotals[$key]['amount'] = Decimal::add(
                $bucketTotals[$key]['amount'],
                (string) $cheque->amount,
            );
        }

        $buckets = array_values($bucketTotals);
        usort($buckets, static fn (array $left, array $right): int => [
            $left['direction'],
            $left['currency'],
            $left['status'],
            $left['bucket'],
        ] <=> [
            $right['direction'],
            $right['currency'],
            $right['status'],
            $right['bucket'],
        ]);

        // Weighted maturity follows the calendar-day formula, independently by
        // direction and currency. All money and weighted products are accumulated
        // with Decimal; the final quotient is rounded half-up directly to a whole
        // day, without a lower-precision intermediate or database floating SUM.
        $weightedTotals = [];
        $asOfDate = Carbon::parse($today, $timezone)->startOfDay();
        $weightedRowsQuery = DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope));
        $this->constrainPayrollChequeVisibility($weightedRowsQuery, $payrollBranchScope);

        foreach ($weightedRowsQuery
            ->whereIn('status', ['registered', 'deposited', 'issued'])
            ->where('amount', '>', 0)
            ->orderBy('id')
            ->select(['id', 'direction', 'currency', 'amount', 'due_date'])
            ->cursor() as $cheque) {
            $key = (string) $cheque->direction.'|'.strtoupper((string) $cheque->currency);
            $weightedTotals[$key] ??= [
                'direction' => (string) $cheque->direction,
                'currency' => strtoupper((string) $cheque->currency),
                'count' => 0,
                'amount' => '0.0000',
                'weightedAmount' => '0.0000',
            ];

            $amount = (string) $cheque->amount;
            $dayOffset = (int) $asOfDate->diffInDays(
                Carbon::parse((string) $cheque->due_date, $timezone)->startOfDay(),
                false,
            );

            $weightedTotals[$key]['count']++;
            $weightedTotals[$key]['amount'] = Decimal::add(
                $weightedTotals[$key]['amount'],
                $amount,
            );
            $weightedTotals[$key]['weightedAmount'] = Decimal::add(
                $weightedTotals[$key]['weightedAmount'],
                Decimal::multiply($amount, (string) $dayOffset),
            );
        }

        foreach ($weightedTotals as &$weightedTotal) {
            $roundedOffset = (int) Decimal::divideRoundHalfUpToInteger(
                $weightedTotal['weightedAmount'],
                $weightedTotal['amount'],
            );
            $weightedTotal['weightedDayOffset'] = $roundedOffset;
            $weightedTotal['weightedDate'] = $asOfDate
                ->copy()
                ->addDays($roundedOffset)
                ->toDateString();
            unset($weightedTotal['weightedAmount']);
        }
        unset($weightedTotal);

        $weightedMaturities = array_values(array_filter(
            $weightedTotals,
            static fn (array $row): bool => isset($row['weightedDayOffset'], $row['weightedDate']),
        ));
        usort($weightedMaturities, static fn (array $left, array $right): int => [
            $left['direction'],
            $left['currency'],
        ] <=> [
            $right['direction'],
            $right['currency'],
        ]);

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
                'timezone' => $timezone,
            ],
            'asOf' => $today,
            'dayCountBasis' => 'calendar_days',
            'roundingPolicy' => 'half_up_to_whole_day',
            'excludedStatuses' => ['cleared', 'returned', 'voided'],
            'buckets' => $buckets,
            'weightedMaturities' => $weightedMaturities,
            'workingCalendar' => $workingCalendar,
            'adjustedMaturities' => $this->adjustedMaturitySchedule(
                $tenant,
                $workspace,
                $branchScope,
                $payrollBranchScope,
                $today,
                $workingCalendar,
            ),
        ];
    }

    private function workingCalendarPayload(
        object $tenant,
        Workspace $workspace,
        ?array $branchScope,
        bool $canManage,
    ): array {
        $calendar = DB::table('financial_working_calendars')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['id', 'working_days', 'updated_at']);

        $workingDays = $calendar === null
            ? [1, 2, 3, 4, 5, 6, 7]
            : $this->decodeWorkingDays($calendar->working_days);

        $overrides = $calendar === null
            ? []
            : DB::table('financial_working_calendar_overrides')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('calendar_id', $calendar->id)
                ->where('is_active', true)
                ->orderBy('calendar_date')
                ->orderBy('id')
                ->get(['id', 'calendar_date', 'is_working_day', 'label'])
                ->map(static fn (object $override): array => [
                    'id' => (int) $override->id,
                    'calendarDate' => (string) $override->calendar_date,
                    'isWorkingDay' => (bool) $override->is_working_day,
                    'label' => (string) $override->label,
                ])
                ->all();

        $events = $calendar === null
            ? []
            : DB::table('financial_working_calendar_events as events')
                ->leftJoin('users', 'users.id', '=', 'events.actor_user_id')
                ->where('events.tenant_id', $tenant->getKey())
                ->where('events.workspace_id', $workspace->getKey())
                ->where('events.calendar_id', $calendar->id)
                ->orderByDesc('events.occurred_at')
                ->orderByDesc('events.id')
                ->limit(100)
                ->get([
                    'events.id',
                    'events.override_id',
                    'events.event_key',
                    'events.before_snapshot',
                    'events.after_snapshot',
                    'events.metadata',
                    'events.occurred_at',
                    'users.name as actor_name',
                ])
                ->map(static function (object $event): array {
                    $decode = static function (mixed $value): ?array {
                        if (! is_string($value) || $value === '') {
                            return null;
                        }

                        try {
                            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);

                            return is_array($decoded) ? $decoded : null;
                        } catch (\Throwable) {
                            return null;
                        }
                    };

                    return [
                        'id' => (int) $event->id,
                        'overrideId' => $event->override_id === null ? null : (int) $event->override_id,
                        'eventKey' => (string) $event->event_key,
                        'before' => $decode($event->before_snapshot),
                        'after' => $decode($event->after_snapshot),
                        'metadata' => $decode($event->metadata),
                        'occurredAt' => Carbon::parse((string) $event->occurred_at, (string) config('app.timezone', 'UTC'))->toIso8601String(),
                        'actorName' => $event->actor_name,
                    ];
                })
                ->all();

        return [
            'configured' => $calendar !== null,
            'workingDays' => $workingDays,
            'overrides' => $overrides,
            'events' => $events,
            'updatedAt' => $calendar?->updated_at === null
                ? null
                : Carbon::parse((string) $calendar->updated_at, (string) config('app.timezone', 'UTC'))->toIso8601String(),
            'canManage' => $canManage && $branchScope === null,
            'scope' => 'workspace',
            'defaultPolicy' => 'all_calendar_days_until_configured',
            'adjustmentPolicy' => 'following_working_day',
        ];
    }

    /**
     * @return list<int>
     */
    private function decodeWorkingDays(mixed $value): array
    {
        if (is_string($value)) {
            try {
                $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                return [1, 2, 3, 4, 5, 6, 7];
            }
        }

        if (! is_array($value)) {
            return [1, 2, 3, 4, 5, 6, 7];
        }

        $days = array_values(array_unique(array_filter(
            array_map(static fn ($day): int => (int) $day, $value),
            static fn (int $day): bool => $day >= 1 && $day <= 7,
        )));
        sort($days);

        return $days === [] ? [1, 2, 3, 4, 5, 6, 7] : $days;
    }

    private function recordWorkingCalendarEvent(
        int $tenantId,
        int $workspaceId,
        int $calendarId,
        ?int $overrideId,
        string $eventKey,
        ?array $before,
        ?array $after,
        User $actor,
        array $metadata,
    ): void {
        DB::table('financial_working_calendar_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'calendar_id' => $calendarId,
            'override_id' => $overrideId,
            'event_key' => $eventKey,
            'before_snapshot' => $before === null
                ? null
                : json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'after_snapshot' => $after === null
                ? null
                : json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'actor_user_id' => $actor->getKey(),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Generate an expected maturity schedule from open cheques only. Amounts
     * remain separated by direction and currency; no FX conversion is applied.
     *
     * @param  list<int>|null  $branchScope
     * @param  array{configured:bool,workingDays:list<int>,overrides:list<array{id:int,calendarDate:string,isWorkingDay:bool,label:string}>}  $calendar
     */
    private function adjustedMaturitySchedule(
        object $tenant,
        Workspace $workspace,
        ?array $branchScope,
        ?array $payrollBranchScope,
        string $asOf,
        array $calendar,
    ): array {
        $baseQuery = DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->whereIn('status', ['registered', 'deposited', 'issued']);

        $this->constrainPayrollChequeVisibility($baseQuery, $payrollBranchScope);
        $totalCount = (clone $baseQuery)->count();
        $cheques = (clone $baseQuery)
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit(5000)
            ->get(['direction', 'currency', 'status', 'amount', 'due_date']);

        $workingDays = $calendar['workingDays'];
        $overrides = [];
        foreach ($calendar['overrides'] as $override) {
            $overrides[$override['calendarDate']] = $override['isWorkingDay'];
        }

        $isWorkingDay = static function (Carbon $date) use ($workingDays, $overrides): bool {
            $key = $date->toDateString();
            if (array_key_exists($key, $overrides)) {
                return $overrides[$key];
            }

            return in_array((int) $date->dayOfWeekIso, $workingDays, true);
        };

        $origin = Carbon::createFromFormat('!Y-m-d', $asOf);
        if ($origin === false) {
            throw ValidationException::withMessages([
                'as_of' => 'تاریخ مبنای گزارش معتبر نیست.',
            ]);
        }

        $groups = [];
        $adjustmentsByOriginalDate = [];
        $businessDayOffsets = [];

        foreach ($cheques as $cheque) {
            $originalDateKey = (string) $cheque->due_date;
            if (! isset($adjustmentsByOriginalDate[$originalDateKey])) {
                $originalDueDate = Carbon::createFromFormat('!Y-m-d', $originalDateKey);
                if ($originalDueDate === false) {
                    continue;
                }

                $adjustedDueDate = $originalDueDate->copy();
                $shiftDays = 0;
                while (! $isWorkingDay($adjustedDueDate) && $shiftDays < 366) {
                    $adjustedDueDate->addDay();
                    $shiftDays++;
                }

                if (! $isWorkingDay($adjustedDueDate)) {
                    throw ValidationException::withMessages([
                        'working_calendar' => 'در تقویم کاری برای یکی از سررسیدها تا یک سال روز کاری پیدا نشد؛ تعطیلات ثبت‌شده را بازبینی کنید.',
                    ]);
                }

                $dateKey = $adjustedDueDate->toDateString();
                if (! array_key_exists($dateKey, $businessDayOffsets)) {
                    $businessDayOffsets[$dateKey] = $this->businessDayOffset(
                        $origin,
                        $adjustedDueDate,
                        $isWorkingDay,
                    );
                }

                $adjustmentsByOriginalDate[$originalDateKey] = [
                    'adjusted_due_date' => $dateKey,
                    'shift_days' => $shiftDays,
                    'business_day_offset' => $businessDayOffsets[$dateKey],
                ];
            }

            $adjustment = $adjustmentsByOriginalDate[$originalDateKey];
            $dateKey = $adjustment['adjusted_due_date'];
            $shiftDays = $adjustment['shift_days'];
            $businessDayOffset = $adjustment['business_day_offset'];
            $key = (string) $cheque->direction.'|'.strtoupper((string) $cheque->currency).'|'.$dateKey;
            $groups[$key] ??= [
                'direction' => (string) $cheque->direction,
                'currency' => strtoupper((string) $cheque->currency),
                'adjustedDueDate' => $dateKey,
                'businessDayOffset' => $businessDayOffset,
                'count' => 0,
                'amount' => '0.0000',
                'shiftedCount' => 0,
                'maxCalendarShiftDays' => 0,
            ];

            $groups[$key]['count']++;
            $groups[$key]['amount'] = Decimal::add(
                $groups[$key]['amount'],
                (string) $cheque->amount,
            );
            if ($shiftDays > 0) {
                $groups[$key]['shiftedCount']++;
                $groups[$key]['maxCalendarShiftDays'] = max(
                    $groups[$key]['maxCalendarShiftDays'],
                    $shiftDays,
                );
            }
        }

        $rows = array_values($groups);
        usort($rows, static function (array $left, array $right): int {
            return [$left['adjustedDueDate'], $left['direction'], $left['currency']]
                <=> [$right['adjustedDueDate'], $right['direction'], $right['currency']];
        });

        return [
            'rows' => $rows,
            'totalOpenCheques' => (int) $totalCount,
            'includedCheques' => $cheques->count(),
            'truncated' => $totalCount > $cheques->count(),
            'basis' => $calendar['configured'] ? 'configured_business_days' : 'calendar_days_until_configured',
            'shiftPolicy' => 'following_working_day',
        ];
    }

    private function businessDayOffset(Carbon $origin, Carbon $target, callable $isWorkingDay): int
    {
        if ($origin->toDateString() === $target->toDateString()) {
            return 0;
        }

        $direction = $target->greaterThan($origin) ? 1 : -1;
        $cursor = $origin->copy();
        $offset = 0;

        for ($step = 0; $step < 3660; $step++) {
            $direction > 0 ? $cursor->addDay() : $cursor->subDay();
            if ($isWorkingDay($cursor)) {
                $offset += $direction;
            }

            if ($cursor->toDateString() === $target->toDateString()) {
                return $offset;
            }
        }

        throw ValidationException::withMessages([
            'working_calendar' => 'فاصله سررسید از تاریخ مبنا برای محاسبه قابل پشتیبانی نیست.',
        ]);
    }

    public function createBook(int $workspaceId, User $actor, array $data): int
    {
        [$tenant, $workspace, $branchScope, , $payrollBranchScope] = $this->scope($workspaceId, $actor, true);

        return DB::transaction(function () use ($tenant, $workspace, $actor, $data, $branchScope): int {
            // Serialize range-overlap checks across concurrent cheque-book creations.
            // Locking the shared workspace row prevents two transactions from both
            // observing an empty/available number range and inserting overlapping books.
            DB::table('workspaces')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $data['financial_account_id'])
                ->where('type', 'bank')
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'دسته‌چک باید به حساب بانکی فعال همین فضای کاری متصل باشد.',
                ]);
            }

            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
            $this->assertBranchScope($branchId, $branchScope);
            $this->assertBranchScope(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );

            if ($account->branch_id !== null && (int) $account->branch_id !== $branchId) {
                throw ValidationException::withMessages([
                    'branch_id' => 'شعبه دسته‌چک باید با شعبه حساب بانکی یکسان باشد.',
                ]);
            }
            if ($branchId !== null && ! DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $branchId)
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages(['branch_id' => 'شعبه انتخاب‌شده معتبر نیست.']);
            }

            $accountReference = trim((string) $data['account_reference']);
            preg_match_all('/[0-9]/', $accountReference, $accountDigits);
            if ($accountReference === '' || count($accountDigits[0]) > 4) {
                throw ValidationException::withMessages([
                    'account_reference' => 'برای امنیت، فقط شناسه غیرحساس یا حداکثر چهار رقم پایانی حساب را ثبت کنید.',
                ]);
            }

            $first = (int) $data['first_number'];
            $last = (int) $data['last_number'];
            if ($first < 1 || $last < $first || ($last - $first) > 9999) {
                throw ValidationException::withMessages([
                    'last_number' => 'بازه شماره‌های دسته‌چک معتبر نیست (حداکثر ۱۰٬۰۰۰ برگ).',
                ]);
            }

            $overlap = DB::table('financial_cheque_books')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('financial_account_id', $account->id)
                ->where('status', 'active')
                ->where('first_number', '<=', $last)
                ->where('last_number', '>=', $first)
                ->lockForUpdate()
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages([
                    'first_number' => 'بازه شماره‌های این دسته‌چک با دسته‌چک فعال دیگری هم‌پوشانی دارد.',
                ]);
            }

            $id = (int) DB::table('financial_cheque_books')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId,
                'financial_account_id' => $account->id,
                'bank_name' => trim((string) $data['bank_name']),
                'account_reference' => $accountReference,
                'series' => filled($data['series'] ?? null) ? trim((string) $data['series']) : null,
                'first_number' => $first,
                'last_number' => $last,
                'next_number' => $first,
                'status' => 'active',
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'financial.cheque_book.created', 'financial_cheque_book', $id, [
                'financial_account_id' => (int) $account->id,
                'branch_id' => $branchId,
                'first_number' => $first,
                'last_number' => $last,
            ]);

            return $id;
        });
    }

    /**
     * Validate date-only cheque fields without applying the PHP server timezone.
     *
     * @return array{issue_date:?string,due_date:string}
     */
    private function validateChequeDates(mixed $rawIssueDate, mixed $rawDueDate): array
    {
        $normalize = static function (mixed $value, string $field, bool $nullable): ?string {
            if ($nullable && ($value === null || $value === '')) {
                return null;
            }

            if (! is_string($value) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value) !== 1) {
                throw ValidationException::withMessages([
                    $field => 'تاریخ باید با قالب معتبر سال-ماه-روز وارد شود.',
                ]);
            }

            try {
                $date = Carbon::createFromFormat('!Y-m-d', $value);
            } catch (\Throwable) {
                $date = false;
            }

            if ($date === false || $date->format('Y-m-d') !== $value) {
                throw ValidationException::withMessages([
                    $field => 'تاریخ واردشده معتبر نیست.',
                ]);
            }

            return $value;
        };

        $issueDate = $normalize($rawIssueDate, 'issue_date', true);
        $dueDate = $normalize($rawDueDate, 'due_date', false);

        if ($issueDate !== null && $dueDate < $issueDate) {
            throw ValidationException::withMessages([
                'due_date' => 'تاریخ سررسید چک نمی‌تواند قبل از تاریخ صدور باشد.',
            ]);
        }

        return [
            'issue_date' => $issueDate,
            'due_date' => $dueDate,
        ];
    }

    public function register(int $workspaceId, User $actor, array $data): int
    {
        [$tenant, $workspace, $branchScope, , $payrollBranchScope] = $this->scope($workspaceId, $actor, true);

        return DB::transaction(function () use ($tenant, $workspace, $actor, $data, $branchScope, $payrollBranchScope): int {
            Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای ثبت چک معتبر نیست.',
                ]);
            }

            $existing = DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            $direction = (string) $data['direction'];
            $dates = $this->validateChequeDates(
                $data['issue_date'] ?? ($existing->issue_date ?? null),
                $data['due_date'] ?? null,
            );
            $currency = $this->currencyPolicy->assertCurrency((string) $data['currency']);
            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $data['financial_account_id'])
                ->where('type', 'bank')
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode', 'timezone']);

            abort_unless($organization, 404);

            $baseCurrency = strtoupper((string) $organization->currency);
            if ($existing) {
                // A retry must reuse the originally booked cheque snapshot even
                // if a newer Workspace revision for the same effective date
                // has since been registered.
                $exchangeRate = $existing->exchange_rate === null
                    && strtoupper((string) $existing->currency) === $baseCurrency
                    ? '1.0000'
                    : $this->currencyPolicy->normalize((string) $existing->exchange_rate, 4, 'half_up');
                $this->assertStoredChequeExchangeRate(
                    (string) $existing->currency,
                    $baseCurrency,
                    $exchangeRate,
                );

                if (isset($data['exchange_rate']) && $data['exchange_rate'] !== '') {
                    if (! is_string($data['exchange_rate']) && ! is_int($data['exchange_rate'])) {
                        throw ValidationException::withMessages([
                            'exchange_rate' => 'نرخ تبدیل ارسالی معتبر نیست.',
                        ]);
                    }

                    try {
                        $requestedRate = $this->currencyPolicy->normalize((string) $data['exchange_rate'], 4, 'half_up');
                    } catch (\Throwable) {
                        throw ValidationException::withMessages([
                            'exchange_rate' => 'نرخ تبدیل ارسالی معتبر نیست.',
                        ]);
                    }

                    if (Decimal::compare($requestedRate, '0') <= 0
                        || Decimal::compare($requestedRate, (string) $data['exchange_rate']) !== 0) {
                        throw ValidationException::withMessages([
                            'exchange_rate' => 'نرخ ارسالی باید مثبت و بدون گردکردن پنهان باشد.',
                        ]);
                    }

                    // A different explicit rate changes the payload hash and
                    // is rejected as a non-identical replay below.
                    $exchangeRate = $requestedRate;
                }
            } else {
                $dates['issue_date'] ??= CarbonImmutable::now((string) $organization->timezone)->toDateString();
                $effectiveOn = (string) $dates['issue_date'];
                $exchangeRate = $this->normalizeChequeExchangeRate(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    $currency,
                    $baseCurrency,
                    $data['exchange_rate'] ?? null,
                    $effectiveOn,
                );
            }
            if (! $account) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'حساب بانکی فعال و معتبر برای ثبت چک انتخاب کنید.',
                ]);
            }
            $this->currencyPolicy->assertCurrency((string) $account->currency);

            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
            $book = null;
            $number = trim((string) $data['cheque_number']);
            if ($direction === 'outgoing') {
                $book = DB::table('financial_cheque_books')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', (int) ($data['cheque_book_id'] ?? 0))
                    ->where('financial_account_id', $account->id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first();

                if (! $book) {
                    throw ValidationException::withMessages([
                        'cheque_number' => 'شماره چک صادره باید دقیقاً شماره بعدی دسته‌چک فعال باشد.',
                    ]);
                }
                $branchId = $book->branch_id;
                if (trim((string) $data['bank_name']) !== trim((string) $book->bank_name)) {
                    throw ValidationException::withMessages(['bank_name' => 'بانک چک باید با بانک دسته‌چک یکسان باشد.']);
                }
            }

            $this->assertBranchScope($branchId, $branchScope);
            $this->assertBranchScope(
                $account->branch_id === null ? null : (int) $account->branch_id,
                $branchScope,
            );
            if ($account->branch_id !== null && (int) $account->branch_id !== $branchId) {
                throw ValidationException::withMessages(['branch_id' => 'شعبه چک با شعبه حساب بانکی سازگار نیست.']);
            }

            $amountPrecision = $currency === $baseCurrency
                ? (int) $organization->currency_precision
                : $this->currencyPolicy->precision($currency);
            $amountRoundingMode = $currency === $baseCurrency
                ? (string) $organization->rounding_mode
                : 'half_up';
            $rawAmount = (string) $data['amount'];
            $amount = $this->currencyPolicy->normalize(
                $rawAmount,
                $amountPrecision,
                $amountRoundingMode,
            );

            if (Decimal::compare($rawAmount, $amount) !== 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ چک با دقت مجاز ارز سازگار نیست؛ مبلغ را بدون گردکردن و با رقم اعشار مجاز وارد کنید.',
                ]);
            }
            $payloadHash = hash('sha256', json_encode([
                'direction' => $direction,
                'number' => $number,
                'amount' => $amount,
                'currency' => $currency,
                'account_id' => (int) $account->id,
                'branch_id' => $branchId,
                'bank_name' => trim((string) $data['bank_name']),
                'party_name' => trim((string) $data['party_name']),
                'exchange_rate' => $exchangeRate,
                'issue_date' => $dates['issue_date'],
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
                'due_date' => $dates['due_date'],
                'payable_id' => $data['payable_id'] ?? null,
                'receivable_id' => $data['receivable_id'] ?? null,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if ($existing) {
                if ($direction === 'outgoing'
                    && (int) ($existing->cheque_book_id ?? 0) !== (int) ($data['cheque_book_id'] ?? 0)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'شناسه یکتای ثبت چک برای دسته‌چک دیگری استفاده شده است.',
                    ]);
                }
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای چک دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            if ($book !== null && ($book->next_number > $book->last_number || ! ctype_digit($number) || (int) $number !== (int) $book->next_number)) {
                throw ValidationException::withMessages([
                    'cheque_number' => 'شماره چک باید دقیقاً شماره بعدی دسته‌چک فعال باشد.',
                ]);
            }

            if ($book !== null) {
                DB::table('financial_cheque_books')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $book->id)
                    ->update(['next_number' => $book->next_number + 1, 'updated_at' => now()]);
            }

            if (($data['payable_id'] ?? null) && ($data['receivable_id'] ?? null)) {
                throw ValidationException::withMessages(['payable_id' => 'چک نمی‌تواند هم‌زمان به سند پرداختنی و دریافتنی متصل باشد.']);
            }
            if (($direction === 'outgoing' && empty($data['payable_id']))
                || ($direction === 'incoming' && empty($data['receivable_id']))) {
                throw ValidationException::withMessages([
                    'payable_id' => 'چک صادره باید به سند پرداختنی و چک دریافتی باید به سند دریافتنی متصل باشد.',
                ]);
            }

            $payableId = isset($data['payable_id']) ? (int) $data['payable_id'] : null;
            $receivableId = isset($data['receivable_id']) ? (int) $data['receivable_id'] : null;
            if ($payableId !== null) {
                $payable = DB::table('financial_payables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $payableId)
                    ->where('currency', $currency)
                    ->lockForUpdate()
                    ->first(['branch_id', 'total_amount', 'paid_amount', 'status', 'payroll_slip_id']);
                if (! $payable || (int) ($payable->branch_id ?? 0) !== (int) ($branchId ?? 0)) {
                    throw ValidationException::withMessages(['payable_id' => 'سند پرداختنی باید متعلق به همین شعبه و ارز چک باشد.']);
                }
                $this->assertPayrollPayableAccess($payable, $payrollBranchScope);

                if (! in_array((string) $payable->status, ['open', 'partially_paid'], true)) {
                    throw ValidationException::withMessages(['payable_id' => 'فقط بدهی باز یا دارای پرداخت جزئی قابل صدور چک است.']);
                }

                $outstandingCheques = DB::table('financial_cheques')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('direction', 'outgoing')
                    ->where('payable_id', $payableId)
                    ->whereIn('status', ['registered', 'issued'])
                    ->lockForUpdate()
                    ->get(['amount']);

                $alreadyCovered = '0.0000';
                foreach ($outstandingCheques as $outstandingCheque) {
                    $alreadyCovered = Decimal::add($alreadyCovered, (string) $outstandingCheque->amount);
                }

                $availableAfterCoverage = Decimal::subtract(
                    Decimal::subtract((string) $payable->total_amount, (string) $payable->paid_amount),
                    $alreadyCovered,
                );

                if (Decimal::compare($amount, $availableAfterCoverage) > 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'مبلغ چک از مانده بدهی پس از کسر چک‌های صادرشده قبلی بیشتر است.',
                    ]);
                }
            }
            if ($receivableId !== null) {
                $receivable = DB::table('financial_receivables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $receivableId)
                    ->where('currency', $currency)
                    ->lockForUpdate()
                    ->first(['branch_id', 'total_amount', 'received_amount', 'status']);
                if (! $receivable || (int) ($receivable->branch_id ?? 0) !== (int) ($branchId ?? 0)) {
                    throw ValidationException::withMessages(['receivable_id' => 'سند دریافتنی باید متعلق به همین شعبه و ارز چک باشد.']);
                }
                if (! in_array((string) $receivable->status, ['open', 'partially_paid'], true)) {
                    throw ValidationException::withMessages(['receivable_id' => 'فقط دریافتنی باز یا دارای دریافت جزئی قابل ثبت چک است.']);
                }

                $outstandingCheques = DB::table('financial_cheques')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('direction', 'incoming')
                    ->where('receivable_id', $receivableId)
                    ->whereIn('status', ['registered', 'deposited'])
                    ->lockForUpdate()
                    ->get(['amount']);

                $alreadyCovered = '0.0000';
                foreach ($outstandingCheques as $outstandingCheque) {
                    $alreadyCovered = Decimal::add($alreadyCovered, (string) $outstandingCheque->amount);
                }

                $availableAfterCoverage = Decimal::subtract(
                    Decimal::subtract((string) $receivable->total_amount, (string) $receivable->received_amount),
                    $alreadyCovered,
                );

                if (Decimal::compare($amount, $availableAfterCoverage) > 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'مبلغ چک از مانده دریافتنی پس از کسر چک‌های ثبت‌شده قبلی بیشتر است.',
                    ]);
                }
            }

            $id = (int) DB::table('financial_cheques')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId,
                'cheque_book_id' => $book?->id,
                'financial_account_id' => $account->id,
                'payable_id' => $payableId,
                'receivable_id' => $receivableId,
                'direction' => $direction,
                'cheque_number' => $number,
                'bank_name' => trim((string) $data['bank_name']),
                'party_name' => trim((string) $data['party_name']),
                'current_holder_name' => $direction === 'incoming' ? (string) $workspace->name : trim((string) $data['party_name']),
                'current_holder_reference' => null,
                'amount' => $amount,
                'currency' => $currency,
                'exchange_rate' => $exchangeRate,
                'issue_date' => $dates['issue_date'],
                'due_date' => $dates['due_date'],
                'status' => 'registered',
                'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->event($tenant->getKey(), $workspace->getKey(), $id, null, 'registered', 'registered', $actor->getKey(), null);
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'financial.cheque.registered', 'financial_cheque', $id, [
                'direction' => $direction,
                'amount' => $amount,
                'currency' => $currency,
                'branch_id' => $branchId,
            ]);

            return $id;
        });
    }

    public function transition(int $workspaceId, int $chequeId, User $actor, string $nextStatus, ?string $note = null): void
    {
        [$tenant, $workspace, $branchScope, , $payrollBranchScope] = $this->scope($workspaceId, $actor, true);

        DB::transaction(function () use ($tenant, $workspace, $chequeId, $actor, $nextStatus, $note, $branchScope, $payrollBranchScope): void {
            $cheque = DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $chequeId)
                ->lockForUpdate()
                ->first();

            abort_unless($cheque, 404);
            $this->assertBranchScope($cheque->branch_id === null ? null : (int) $cheque->branch_id, $branchScope);
            $this->assertChequePayrollAccess((int) $tenant->getKey(), (int) $workspace->getKey(), $cheque, $payrollBranchScope);
            $direction = (string) $cheque->direction;
            $allowed = self::TRANSITIONS[$direction][$cheque->status] ?? [];
            if (! in_array($nextStatus, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => 'تغییر وضعیت انتخاب‌شده با گردش مجاز این چک سازگار نیست.',
                ]);
            }

            DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $chequeId)
                ->update(['status' => $nextStatus, 'updated_at' => now()]);

            $this->event($tenant->getKey(), $workspace->getKey(), $chequeId, (string) $cheque->status, $nextStatus, $nextStatus, $actor->getKey(), $note);
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'financial.cheque.status_changed', 'financial_cheque', $chequeId, [
                'from' => (string) $cheque->status,
                'to' => $nextStatus,
                'direction' => $direction,
                'has_note' => filled($note),
            ]);
        });
    }

    public function transferHolder(
        int $workspaceId,
        int $chequeId,
        User $actor,
        string $toHolderName,
        ?string $toHolderReference,
        string $transferType,
        ?string $note = null,
    ): int {
        [$tenant, $workspace, $branchScope, , $payrollBranchScope] = $this->scope($workspaceId, $actor, true);

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $branchScope,
            $chequeId,
            $actor,
            $toHolderName,
            $toHolderReference,
            $transferType,
            $note,
            $payrollBranchScope,
        ): int {
            $cheque = DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $chequeId)
                ->lockForUpdate()
                ->first();

            abort_unless($cheque, 404);
            $this->assertBranchScope($cheque->branch_id === null ? null : (int) $cheque->branch_id, $branchScope);
            $this->assertChequePayrollAccess((int) $tenant->getKey(), (int) $workspace->getKey(), $cheque, $payrollBranchScope);

            $incomingTransferAllowed = $cheque->direction === 'incoming'
                && in_array($cheque->status, ['registered', 'deposited'], true);
            $outgoingEndorsementAllowed = $cheque->direction === 'outgoing'
                && $cheque->status === 'issued';

            if (! $incomingTransferAllowed && ! $outgoingEndorsementAllowed) {
                throw ValidationException::withMessages([
                    'cheque' => 'انتقال دارنده برای چک دریافتیِ ثبت‌شده/واگذار‌شده یا چک صادره و صادرشده مجاز است.',
                ]);
            }
            if (! in_array($transferType, $outgoingEndorsementAllowed ? ['endorsement'] : ['endorsement', 'custody'], true)) {
                throw ValidationException::withMessages([
                    'transfer_type' => 'برای چک صادره فقط ظهرنویسی مجاز است؛ انتقال امانی مختص چک دریافتی است.',
                ]);
            }

            $fromHolder = trim((string) ($cheque->current_holder_name ?: $workspace->name));
            $toHolderName = trim($toHolderName);
            $holderReference = filled($toHolderReference) ? trim((string) $toHolderReference) : null;
            preg_match_all('/[0-9]/', (string) $holderReference, $holderDigits);
            if ($holderReference !== null && count($holderDigits[0]) > 4) {
                throw ValidationException::withMessages([
                    'to_holder_reference' => 'برای حفظ حریم خصوصی فقط شناسه غیرحساس یا حداکثر چهار رقم پایانی را ثبت کنید.',
                ]);
            }
            if ($toHolderName === '' || mb_strtolower($toHolderName) === mb_strtolower($fromHolder)) {
                throw ValidationException::withMessages([
                    'to_holder_name' => 'دارنده جدید باید مشخص و با دارنده فعلی متفاوت باشد.',
                ]);
            }

            $transferId = (int) DB::table('financial_cheque_transfers')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $cheque->branch_id,
                'cheque_id' => $chequeId,
                'transfer_type' => $transferType,
                'from_holder_name' => $fromHolder,
                'to_holder_name' => $toHolderName,
                'to_holder_reference' => $holderReference,
                'note' => filled($note) ? trim((string) $note) : null,
                'actor_user_id' => $actor->getKey(),
                'transferred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $chequeId)
                ->update([
                    'current_holder_name' => $toHolderName,
                    'current_holder_reference' => $holderReference,
                    'updated_at' => now(),
                ]);

            $this->event(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $chequeId,
                (string) $cheque->status,
                (string) $cheque->status,
                $transferType === 'endorsement' ? 'endorsed' : 'custody_transferred',
                (int) $actor->getKey(),
                'transfer_id:'.$transferId,
            );
            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.cheque.'.$transferType,
                'financial_cheque',
                $chequeId,
                [
                    'transfer_id' => $transferId,
                    'from_holder' => $fromHolder,
                    'to_holder' => $toHolderName,
                    'branch_id' => $cheque->branch_id,
                ],
            );

            return $transferId;
        });
    }

    /**
     * Settle one instrument across multiple same-branch, same-currency documents.
     * Each allocation creates its own balanced Ledger payment and an immutable
     * source allocation row, while the cheque itself is marked cleared once.
     *
     * @param  list<array{document_id:int|string, amount:string|int}>  $allocations
     */
    public function settleWithAllocations(
        int $workspaceId,
        int $chequeId,
        User $actor,
        array $allocations,
        FinancialDocumentService $documents,
    ): int {
        if (count($allocations) < 2 || count($allocations) > 20) {
            throw ValidationException::withMessages([
                'allocations' => 'برای تسویه چندسندی، بین ۲ تا ۲۰ تخصیص لازم است.',
            ]);
        }

        [$tenant, $workspace, $branchScope, , $payrollBranchScope] = $this->scope($workspaceId, $actor, true);

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $branchScope,
            $payrollBranchScope,
            $chequeId,
            $actor,
            $allocations,
            $documents,
        ): int {
            $cheque = DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $chequeId)
                ->lockForUpdate()
                ->first();

            abort_unless($cheque, 404);
            $this->assertBranchScope(
                $cheque->branch_id === null ? null : (int) $cheque->branch_id,
                $branchScope,
            );
            $this->assertChequePayrollAccess((int) $tenant->getKey(), (int) $workspace->getKey(), $cheque, $payrollBranchScope);

            $expectedStatus = $cheque->direction === 'incoming' ? 'deposited' : 'issued';
            if ($cheque->status !== $expectedStatus) {
                throw ValidationException::withMessages([
                    'status' => 'چک باید ابتدا به بانک واگذار یا صادر شده باشد و هنوز تسویه نشده باشد.',
                ]);
            }

            $isOutgoing = $cheque->direction === 'outgoing';
            $currency = $this->currencyPolicy->assertCurrency((string) $cheque->currency);
            $bankAccount = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $cheque->financial_account_id)
                ->where('type', 'bank')
                ->where('is_active', true)
                ->lockForUpdate()
                ->first(['branch_id', 'currency']);

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode', 'timezone']);

            abort_unless($organization, 404);

            if (! $bankAccount
                || ($bankAccount->branch_id !== null
                    && (int) $bankAccount->branch_id !== (int) ($cheque->branch_id ?? 0))) {
                throw ValidationException::withMessages([
                    'cheque' => 'حساب بانکی چک باید فعال و در همان محدوده شعبه باشد.',
                ]);
            }
            $chequeExchangeRate = $this->assertSettlementBankCurrency($cheque, $bankAccount, $organization);

            $isBaseCurrency = strtoupper((string) $organization->currency) === $currency;
            $allocationPrecision = $isBaseCurrency
                ? (int) $organization->currency_precision
                : $this->currencyPolicy->precision($currency);
            $allocationRoundingMode = $isBaseCurrency
                ? (string) $organization->rounding_mode
                : 'half_up';

            $documentTable = $isOutgoing ? 'financial_payables' : 'financial_receivables';
            $documentType = $isOutgoing ? 'payable' : 'receivable';
            $balanceColumn = $isOutgoing ? 'paid_amount' : 'received_amount';
            $total = '0.0000';
            $prepared = [];
            $seen = [];

            foreach ($allocations as $index => $allocation) {
                $documentId = (int) ($allocation['document_id'] ?? 0);
                if ($documentId < 1 || isset($seen[$documentId])) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.document_id" => 'سند انتخاب‌شده نامعتبر یا تکراری است.',
                    ]);
                }
                $seen[$documentId] = true;

                $rawAmount = trim((string) ($allocation['amount'] ?? ''));
                $amount = $this->currencyPolicy->normalize(
                    $rawAmount,
                    $allocationPrecision,
                    $allocationRoundingMode,
                );
                if (Decimal::compare($rawAmount, $amount) !== 0) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.amount" => 'مبلغ تخصیص نباید با سیاست دقت ارز گرد شود؛ تعداد رقم اعشار مجاز را رعایت کنید.',
                    ]);
                }

                if (Decimal::compare($amount, '0') <= 0) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.amount" => 'مبلغ هر تخصیص باید مثبت باشد.',
                    ]);
                }

                $document = DB::table($documentTable)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $documentId)
                    ->lockForUpdate()
                    ->first();

                if (! $document
                    || ! in_array((string) $document->status, ['open', 'partially_paid'], true)
                    || strtoupper((string) $document->currency) !== strtoupper((string) $cheque->currency)
                    || (int) ($document->branch_id ?? 0) !== (int) ($cheque->branch_id ?? 0)) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.document_id" => 'سند باید باز، متعلق به همین شعبه و هم‌ارز چک باشد.',
                    ]);
                }

                if ($isOutgoing) {
                    $this->assertPayrollPayableAccess($document, $payrollBranchScope);
                }

                $creditedBalance = $isOutgoing
                    ? '0.0000'
                    : Decimal::add('0.0000', (string) ($document->credited_amount ?? '0.0000'));
                $remaining = Decimal::subtract(
                    Decimal::subtract(
                        (string) $document->total_amount,
                        (string) $document->{$balanceColumn},
                    ),
                    $creditedBalance,
                );
                if (Decimal::compare($amount, $remaining) > 0) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.amount" => 'مبلغ تخصیص از مانده سند بیشتر است.',
                    ]);
                }

                $total = Decimal::add($total, $amount);
                $prepared[] = [
                    'document_id' => $documentId,
                    'amount' => $amount,
                    'account_amount' => $allocation['account_amount'] ?? null,
                    'account_exchange_rate' => $allocation['account_exchange_rate'] ?? null,
                    'document' => $document,
                ];
            }

            $legacyDocumentId = (int) ($isOutgoing
                ? ($cheque->payable_id ?? 0)
                : ($cheque->receivable_id ?? 0));
            if ($legacyDocumentId > 0 && ! isset($seen[$legacyDocumentId])) {
                throw ValidationException::withMessages([
                    'allocations' => 'سند پایه متصل به چک باید در فهرست تخصیص‌ها وجود داشته باشد.',
                ]);
            }

            if (Decimal::compare($total, (string) $cheque->amount) !== 0) {
                throw ValidationException::withMessages([
                    'allocations' => 'جمع تخصیص‌ها باید دقیقاً برابر مبلغ چک باشد.',
                ]);
            }

            $settlementSequence = ((int) ($cheque->settlement_revision ?? 0)) + 1;
            $allocationIds = [];
            $paymentIds = [];
            foreach ($prepared as $index => $allocation) {
                $idempotencyKey = 'cheque.settlement:'.$chequeId.':v'.$settlementSequence.':doc:'.$allocation['document_id'];
                $paymentData = [
                    'amount' => $allocation['amount'],
                    'financial_account_id' => (int) $cheque->financial_account_id,
                    'exchange_rate' => $chequeExchangeRate,
                    'account_amount' => $allocation['account_amount'] ?? null,
                    'account_exchange_rate' => $allocation['account_exchange_rate'] ?? null,
                    'note' => 'تخصیص چک '.$cheque->cheque_number.' به سند '.$allocation['document_id'],
                    'idempotency_key' => $idempotencyKey,
                ];

                $paymentId = $isOutgoing
                    ? $documents->payPayable(
                        (int) $workspace->getKey(),
                        (int) $allocation['document_id'],
                        $actor,
                        $paymentData,
                        $this->chequeFxEffectiveOn($cheque, (string) $organization->timezone),
                    )
                    : $documents->receiveReceivable(
                        (int) $workspace->getKey(),
                        (int) $allocation['document_id'],
                        $actor,
                        $paymentData,
                        $this->chequeFxEffectiveOn($cheque, (string) $organization->timezone),
                    );

                $paymentTable = $isOutgoing ? 'financial_payable_payments' : 'financial_receivable_payments';
                $payment = DB::table($paymentTable)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $paymentId)
                    ->first(['journal_entry_id', 'amount', 'currency']);

                if (! $payment || $payment->journal_entry_id === null
                    || strtoupper((string) $payment->currency) !== $currency
                    || Decimal::compare((string) $payment->amount, $allocation['amount']) !== 0) {
                    throw ValidationException::withMessages([
                        'allocations.'.$index => 'مبلغ نهایی پرداخت پس از اعمال دقت ارز با مبلغ تخصیص سازگار نیست.',
                    ]);
                }

                $allocation['amount'] = (string) $payment->amount;

                $allocationId = (int) DB::table('financial_cheque_settlement_allocations')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $cheque->branch_id,
                    'cheque_id' => $chequeId,
                    'settlement_sequence' => $settlementSequence,
                    'direction' => (string) $cheque->direction,
                    'document_type' => $documentType,
                    'payable_id' => $isOutgoing ? (int) $allocation['document_id'] : null,
                    'receivable_id' => $isOutgoing ? null : (int) $allocation['document_id'],
                    'payment_id' => $paymentId,
                    'journal_entry_id' => (int) $payment->journal_entry_id,
                    'amount' => $allocation['amount'],
                    'currency' => (string) $cheque->currency,
                    'created_by' => $actor->getKey(),
                    'settled_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $allocationIds[] = $allocationId;
                $paymentIds[] = $paymentId;
            }

            DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $chequeId)
                ->update([
                    'status' => 'cleared',
                    'settlement_revision' => $settlementSequence,
                    'updated_at' => now(),
                ]);

            $this->event(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $chequeId,
                (string) $cheque->status,
                'cleared',
                'settled',
                (int) $actor->getKey(),
                'allocation_count:'.count($allocationIds),
            );
            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.cheque.settled',
                'financial_cheque',
                $chequeId,
                [
                    'settlement_sequence' => $settlementSequence,
                    'allocation_count' => count($allocationIds),
                    'allocation_ids' => $allocationIds,
                    'payment_ids' => $paymentIds,
                    'amount' => (string) $cheque->amount,
                    'currency' => (string) $cheque->currency,
                ],
            );

            return count($allocationIds);
        });
    }

    /**
     * Post a cleared cheque through the existing payable/receivable payment flow.
     * That flow owns idempotency, partial balance updates and the balanced Ledger entry.
     */
    public function settle(
        int $workspaceId,
        int $chequeId,
        User $actor,
        FinancialDocumentService $documents,
        array $data = [],
    ): int {

        [$tenant, $workspace, $branchScope, , $payrollBranchScope] = $this->scope($workspaceId, $actor, true);

        return DB::transaction(function () use ($tenant, $workspace, $chequeId, $actor, $documents, $data, $branchScope, $payrollBranchScope): int {
            $cheque = DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $chequeId)
                ->lockForUpdate()
                ->first();

            abort_unless($cheque, 404);
            $this->assertBranchScope($cheque->branch_id === null ? null : (int) $cheque->branch_id, $branchScope);
            $this->assertChequePayrollAccess((int) $tenant->getKey(), (int) $workspace->getKey(), $cheque, $payrollBranchScope);
            $expectedStatus = $cheque->direction === 'incoming' ? 'deposited' : 'issued';
            if ($cheque->status === 'cleared') {
                throw ValidationException::withMessages(['cheque' => 'این چک قبلاً تسویه و در دفترکل ثبت شده است.']);
            }
            if ($cheque->status !== $expectedStatus) {
                throw ValidationException::withMessages(['status' => 'چک باید ابتدا به بانک واگذار یا صادر شده باشد.']);
            }

            $isOutgoing = $cheque->direction === 'outgoing';
            $account = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $cheque->financial_account_id)
                ->where('type', 'bank')
                ->where('is_active', true)
                ->lockForUpdate()
                ->first(['branch_id', 'currency']);

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency', 'timezone']);

            abort_unless($organization, 404);

            if (! $account
                || ($account->branch_id !== null
                    && (int) $account->branch_id !== (int) ($cheque->branch_id ?? 0))) {
                throw ValidationException::withMessages([
                    'cheque' => 'حساب بانکی چک باید فعال و در همان محدوده شعبه باشد.',
                ]);
            }
            $chequeExchangeRate = $this->assertSettlementBankCurrency($cheque, $account, $organization);

            $documentTable = $isOutgoing ? 'financial_payables' : 'financial_receivables';
            $documentId = (int) ($isOutgoing ? ($cheque->payable_id ?? 0) : ($cheque->receivable_id ?? 0));
            $document = $documentId > 0
                ? DB::table($documentTable)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $documentId)
                    ->lockForUpdate()
                    ->first($isOutgoing
                        ? ['branch_id', 'currency', 'payroll_slip_id']
                        : ['branch_id', 'currency'])
                : null;

            if (! $document
                || strtoupper((string) $document->currency) !== strtoupper((string) $cheque->currency)
                || (int) ($document->branch_id ?? 0) !== (int) ($cheque->branch_id ?? 0)) {
                throw ValidationException::withMessages([
                    'cheque' => 'سند مالی متصل به چک باید هم‌ارز و متعلق به همان شعبه باشد.',
                ]);
            }

            if ($isOutgoing) {
                $this->assertPayrollPayableAccess($document, $payrollBranchScope);
            }

            $settlementSequence = ((int) ($cheque->settlement_revision ?? 0)) + 1;
            $key = 'cheque.settlement:'.$chequeId.':v'.$settlementSequence;
            $paymentData = [
                'amount' => (string) $cheque->amount,
                'financial_account_id' => (int) $cheque->financial_account_id,
                'exchange_rate' => $chequeExchangeRate,
                'account_amount' => $data['account_amount'] ?? null,
                'account_exchange_rate' => $data['account_exchange_rate'] ?? null,
                'note' => 'تسویه چک '.$cheque->cheque_number,
                'idempotency_key' => $key,
            ];

            if ($cheque->direction === 'outgoing') {
                if (! $cheque->payable_id) {
                    throw ValidationException::withMessages(['cheque' => 'سند پرداختنی این چک مشخص نشده است.']);
                }
                $paymentId = $documents->payPayable(
                    (int) $workspace->getKey(),
                    (int) $cheque->payable_id,
                    $actor,
                    $paymentData,
                    $this->chequeFxEffectiveOn($cheque, (string) $organization->timezone),
                );
            } else {
                if (! $cheque->receivable_id) {
                    throw ValidationException::withMessages(['cheque' => 'سند دریافتنی این چک مشخص نشده است.']);
                }
                $paymentId = $documents->receiveReceivable(
                    (int) $workspace->getKey(),
                    (int) $cheque->receivable_id,
                    $actor,
                    $paymentData,
                    $this->chequeFxEffectiveOn($cheque, (string) $organization->timezone),
                );
            }

            $paymentTable = $isOutgoing ? 'financial_payable_payments' : 'financial_receivable_payments';
            $payment = DB::table($paymentTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $paymentId)
                ->where('financial_account_id', $cheque->financial_account_id)
                ->first(['id', 'journal_entry_id', 'amount', 'currency']);

            if (! $payment || $payment->journal_entry_id === null
                || Decimal::compare((string) $payment->amount, (string) $cheque->amount) !== 0
                || strtoupper((string) $payment->currency) !== strtoupper((string) $cheque->currency)) {
                throw ValidationException::withMessages([
                    'cheque' => 'پرداخت ثبت‌شده برای تسویه چک با مبلغ، ارز یا حساب بانکی چک یکسان نیست.',
                ]);
            }

            // Even a single-payment cheque gets one immutable allocation. This
            // gives bank matching the same durable evidence shape as split
            // settlements without changing the existing payment_id event note.
            DB::table('financial_cheque_settlement_allocations')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $cheque->branch_id,
                'cheque_id' => $chequeId,
                'settlement_sequence' => $settlementSequence,
                'direction' => (string) $cheque->direction,
                'document_type' => $isOutgoing ? 'payable' : 'receivable',
                'payable_id' => $isOutgoing ? $documentId : null,
                'receivable_id' => $isOutgoing ? null : $documentId,
                'payment_id' => $paymentId,
                'journal_entry_id' => $payment->journal_entry_id,
                'amount' => (string) $cheque->amount,
                'currency' => (string) $cheque->currency,
                'created_by' => $actor->getKey(),
                'settled_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $chequeId)
                ->update([
                    'status' => 'cleared',
                    'settlement_revision' => $settlementSequence,
                    'updated_at' => now(),
                ]);

            $this->event(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $chequeId,
                (string) $cheque->status,
                'cleared',
                'settled',
                (int) $actor->getKey(),
                'payment_id:'.$paymentId,
            );
            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.cheque.settled',
                'financial_cheque',
                $chequeId,
                [
                    'direction' => (string) $cheque->direction,
                    'payment_id' => $paymentId,
                    'amount' => (string) $cheque->amount,
                    'currency' => (string) $cheque->currency,
                ],
            );

            return $paymentId;
        });
    }

    public function reverseSettlement(
        int $workspaceId,
        int $chequeId,
        User $actor,
        string $reason,
    ): int {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل برگشت تسویه باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        [$tenant, $workspace, $branchScope, , $payrollBranchScope] = $this->scope($workspaceId, $actor, true);

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $branchScope,
            $payrollBranchScope,
            $chequeId,
            $actor,
            $reason,
        ): int {
            $cheque = DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $chequeId)
                ->lockForUpdate()
                ->first();

            abort_unless($cheque, 404);
            $this->assertBranchScope(
                $cheque->branch_id === null ? null : (int) $cheque->branch_id,
                $branchScope,
            );
            $this->assertChequePayrollAccess((int) $tenant->getKey(), (int) $workspace->getKey(), $cheque, $payrollBranchScope);

            if ($cheque->status !== 'cleared') {
                // A retry after a committed reversal must return the original
                // result instead of failing because the cheque is now returned.
                // Replays are accepted only for the same actor/reason and a
                // complete, internally consistent reversal set.
                if ($cheque->status === 'returned') {
                    $settlementSequence = max(1, (int) ($cheque->settlement_revision ?? 0));
                    $existingReversals = DB::table('financial_cheque_settlement_reversals')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('cheque_id', $chequeId)
                        ->where('settlement_sequence', $settlementSequence)
                        ->orderBy('id')
                        ->get();

                    if ($existingReversals->isNotEmpty()) {
                        $allocationCount = DB::table('financial_cheque_settlement_allocations')
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->where('cheque_id', $chequeId)
                            ->where('settlement_sequence', $settlementSequence)
                            ->count();
                        $expectedNote = $allocationCount > 0
                            ? 'reversal_count:'.$allocationCount
                            : 'reversal_id:'.(int) $existingReversals->first()->id;
                        $reversalEvent = DB::table('financial_cheque_events')
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->where('cheque_id', $chequeId)
                            ->where('event_key', 'settlement_reversed')
                            ->orderByDesc('id')
                            ->first(['note']);

                        $expectedPaymentIds = $allocationCount > 0
                            ? DB::table('financial_cheque_settlement_allocations')
                                ->where('tenant_id', $tenant->getKey())
                                ->where('workspace_id', $workspace->getKey())
                                ->where('cheque_id', $chequeId)
                                ->where('settlement_sequence', $settlementSequence)
                                ->orderBy('payment_id')
                                ->pluck('payment_id')
                                ->map(static fn ($id): int => (int) $id)
                                ->all()
                            : [(int) $existingReversals->first()->payment_id];
                        $reversedPaymentIds = $existingReversals->pluck('payment_id')
                            ->map(static fn ($id): int => (int) $id)
                            ->all();
                        sort($expectedPaymentIds);
                        sort($reversedPaymentIds);

                        $paymentTable = $cheque->direction === 'outgoing'
                            ? 'financial_payable_payments'
                            : 'financial_receivable_payments';
                        $reversedPaymentsCount = DB::table($paymentTable)
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->whereIn('id', $reversedPaymentIds)
                            ->whereNotNull('reversed_at')
                            ->whereNotNull('reversal_journal_entry_id')
                            ->count();

                        // A non-null reversal pointer is not sufficient evidence:
                        // it must identify the matching reversal journal for this
                        // exact original payment, and both immutable records must agree.
                        $reversalEvidenceMatches = $existingReversals->every(function (object $row) use (
                            $tenant,
                            $workspace,
                            $paymentTable,
                            $chequeId,
                            $settlementSequence,
                            $cheque,
                            $actor,
                            $reason,
                        ): bool {
                            $paymentId = (int) $row->payment_id;
                            $payment = DB::table($paymentTable)
                                ->where('tenant_id', $tenant->getKey())
                                ->where('workspace_id', $workspace->getKey())
                                ->where('id', $paymentId)
                                ->first();

                            $originalJournalEntryId = (int) ($payment->journal_entry_id ?? 0);
                            $reversalJournalEntryId = (int) ($row->reversal_journal_entry_id ?? 0);

                            if (! $payment
                                || $originalJournalEntryId < 1
                                || $reversalJournalEntryId < 1
                                || (int) ($row->original_journal_entry_id ?? 0) !== $originalJournalEntryId
                                || (int) ($payment->reversal_journal_entry_id ?? 0) !== $reversalJournalEntryId
                                || $payment->reversed_at === null
                                || (int) ($payment->reversed_by ?? 0) !== (int) $row->created_by
                                || (string) ($payment->reversal_reason ?? '') !== (string) $row->reason
                                || (int) ($row->branch_id ?? 0) !== (int) ($cheque->branch_id ?? 0)
                                || (string) $row->direction !== (string) $cheque->direction) {
                                return false;
                            }

                            $journalEvidenceExists = DB::table('ledger_entries')
                                ->where('tenant_id', $tenant->getKey())
                                ->where('workspace_id', $workspace->getKey())
                                ->where('id', $reversalJournalEntryId)
                                ->where('type', 'reversal')
                                ->where('reversal_of_id', $originalJournalEntryId)
                                ->exists();

                            if (! $journalEvidenceExists) {
                                return false;
                            }

                            $expectedAttributes = $this->paymentReversalAttributes(
                                $chequeId,
                                $settlementSequence,
                                $paymentId,
                                $cheque,
                                $payment,
                                $reversalJournalEntryId,
                                $actor,
                                $reason,
                            );

                            return hash_equals(
                                (string) $expectedAttributes['reversal_idempotency_key'],
                                (string) ($payment->reversal_idempotency_key ?? ''),
                            ) && hash_equals(
                                (string) $expectedAttributes['reversal_payload_hash'],
                                (string) ($payment->reversal_payload_hash ?? ''),
                            );
                        });

                        $complete = $existingReversals->count() === ($allocationCount > 0 ? $allocationCount : 1)
                            && $existingReversals->every(fn (object $row): bool => (int) $row->created_by === (int) $actor->getKey()
                                && hash_equals((string) $row->reason, $reason))
                            && $expectedPaymentIds === $reversedPaymentIds
                            && $reversedPaymentsCount === $existingReversals->count()
                            && $reversalEvidenceMatches
                            && $reversalEvent !== null
                            && (string) $reversalEvent->note === $expectedNote;

                        if ($complete) {
                            return (int) $existingReversals->first()->id;
                        }
                    }
                }

                throw ValidationException::withMessages([
                    'cheque' => 'فقط چک تسویه‌شده قابل برگشت حسابداری است؛ تکرار برگشت فقط با همان دلیل و سابقه کامل مجاز است.',
                ]);
            }

            // Rows settled before the revision column was introduced are
            // treated as the first settlement version. The value is persisted
            // when the reversal succeeds so a later re-settlement uses v2.
            $settlementSequence = max(1, (int) ($cheque->settlement_revision ?? 0));

            $allocations = DB::table('financial_cheque_settlement_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('cheque_id', $chequeId)
                ->where('settlement_sequence', $settlementSequence)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($allocations->isNotEmpty()) {
                $settlementEvent = DB::table('financial_cheque_events')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('cheque_id', $chequeId)
                    ->where('event_key', 'settled')
                    ->orderByDesc('id')
                    ->first(['note']);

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
                        'cheque' => 'تعداد تخصیص‌های ثبت‌شده با رویداد تسویه سازگار نیست؛ برگشت برای حفظ یکپارچگی متوقف شد.',
                    ]);
                }

                return $this->reverseAllocatedSettlement(
                    $tenant,
                    $workspace,
                    $cheque,
                    $allocations,
                    $settlementSequence,
                    $actor,
                    $reason,
                    $payrollBranchScope,
                );
            }

            $alreadyReversed = DB::table('financial_cheque_settlement_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('cheque_id', $chequeId)
                ->where('settlement_sequence', $settlementSequence)
                ->exists();

            if ($alreadyReversed) {
                throw ValidationException::withMessages([
                    'cheque' => 'این نسخه از تسویه قبلاً برگشت داده شده است.',
                ]);
            }

            $settlementEvent = DB::table('financial_cheque_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('cheque_id', $chequeId)
                ->where('event_key', 'settled')
                ->orderByDesc('id')
                ->first(['note']);

            if (! $settlementEvent
                || ! is_string($settlementEvent->note)
                || preg_match('/^payment_id:([1-9][0-9]*)$/', $settlementEvent->note, $matches) !== 1) {
                throw ValidationException::withMessages([
                    'cheque' => 'مرجع پرداخت تسویه در تاریخچه چک معتبر نیست.',
                ]);
            }

            $paymentId = (int) $matches[1];
            $isOutgoing = $cheque->direction === 'outgoing';
            $paymentTable = $isOutgoing
                ? 'financial_payable_payments'
                : 'financial_receivable_payments';
            $documentTable = $isOutgoing
                ? 'financial_payables'
                : 'financial_receivables';
            $documentForeignKey = $isOutgoing ? 'payable_id' : 'receivable_id';

            $payment = DB::table($paymentTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $paymentId)
                ->lockForUpdate()
                ->first();

            if (! $payment
                || $payment->reversed_at !== null
                || $payment->reversal_journal_entry_id !== null
                || (int) $payment->financial_account_id !== (int) $cheque->financial_account_id
                || strtoupper((string) $payment->currency) !== strtoupper((string) $cheque->currency)
                || Decimal::compare((string) $payment->amount, (string) $cheque->amount) !== 0
                || $payment->journal_entry_id === null) {
                throw ValidationException::withMessages([
                    'payment' => 'پرداخت مرتبط با چک قابل برگشت امن نیست یا قبلاً برگشت داده شده است.',
                ]);
            }

            $documentId = (int) ($payment->{$documentForeignKey} ?? 0);
            if ($documentId < 1
                || (int) ($isOutgoing ? $cheque->payable_id : $cheque->receivable_id) !== $documentId) {
                throw ValidationException::withMessages([
                    'payment' => 'سند مالی پرداخت با مرجع چک مطابقت ندارد.',
                ]);
            }

            $document = DB::table($documentTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $documentId)
                ->lockForUpdate()
                ->first();

            if (! $document
                || (int) ($document->branch_id ?? 0) !== (int) ($cheque->branch_id ?? 0)) {
                throw ValidationException::withMessages([
                    'document' => 'سند مالی مرتبط با چک در همان محدوده شعبه پیدا نشد.',
                ]);
            }

            if ($isOutgoing) {
                $this->assertPayrollPayableAccess($document, $payrollBranchScope);
            }

            $balanceColumn = $isOutgoing ? 'paid_amount' : 'received_amount';
            $currentBalance = (string) $document->{$balanceColumn};
            $newBalance = Decimal::subtract(
                $currentBalance,
                (string) $payment->amount,
            );

            if (Decimal::compare($newBalance, '0') < 0) {
                throw ValidationException::withMessages([
                    'document' => 'مانده سند با مبلغ پرداخت قابل برگشت سازگار نیست.',
                ]);
            }

            $entry = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey((int) $payment->journal_entry_id)
                ->firstOrFail();

            if ((int) ($entry->branch_id ?? 0) !== (int) ($cheque->branch_id ?? 0)) {
                throw ValidationException::withMessages([
                    'journal_entry_id' => 'شعبه ثبت دفترکل با شعبه چک یکسان نیست.',
                ]);
            }

            $reversal = $this->financialReversals->execute(
                $workspace,
                $entry,
                $actor,
                $reason,
                allowFinancialDocumentPayment: true,
                allowChequeSettlementReversal: true,
            );

            DB::table($paymentTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $paymentId)
                ->update($this->paymentReversalAttributes(
                    $chequeId,
                    $settlementSequence,
                    $paymentId,
                    $cheque,
                    $payment,
                    (int) $reversal->getKey(),
                    $actor,
                    $reason,
                ));

            $creditedBalance = $isOutgoing
                ? '0.0000'
                : Decimal::add('0.0000', (string) ($document->credited_amount ?? '0.0000'));
            $settledAfterReversal = Decimal::add($newBalance, $creditedBalance);
            $newStatus = Decimal::compare($settledAfterReversal, (string) $document->total_amount) >= 0
                ? 'paid'
                : (Decimal::compare($settledAfterReversal, '0') > 0 ? 'partially_paid' : 'open');

            DB::table($documentTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $documentId)
                ->update([
                    $balanceColumn => $newBalance,
                    'status' => $newStatus,
                    'updated_at' => now(),
                ]);

            $reversalId = (int) DB::table('financial_cheque_settlement_reversals')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $cheque->branch_id,
                'cheque_id' => $chequeId,
                'settlement_sequence' => $settlementSequence,
                'direction' => (string) $cheque->direction,
                'payment_id' => $paymentId,
                'original_journal_entry_id' => $entry->getKey(),
                'reversal_journal_entry_id' => $reversal->getKey(),
                'reason' => $reason,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $chequeId)
                ->update([
                    'status' => 'returned',
                    'settlement_revision' => $settlementSequence,
                    'updated_at' => now(),
                ]);

            $this->event(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $chequeId,
                'cleared',
                'returned',
                'settlement_reversed',
                (int) $actor->getKey(),
                'reversal_id:'.$reversalId,
            );

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.cheque.settlement_reversed',
                'financial_cheque',
                $chequeId,
                [
                    'settlement_sequence' => $settlementSequence,
                    'payment_id' => $paymentId,
                    'original_journal_entry_id' => (int) $entry->getKey(),
                    'reversal_journal_entry_id' => (int) $reversal->getKey(),
                    'reversal_id' => $reversalId,
                    'reason_length' => mb_strlen($reason),
                ],
            );

            return $reversalId;
        });
    }

    /**
     * Build immutable payment-level reversal metadata for the exact cheque
     * settlement version and payment. The deterministic key makes duplicate
     * reversal attempts identifiable without changing the original payment.
     *
     * @return array<string, mixed>
     */
    private function paymentReversalAttributes(
        int $chequeId,
        int $settlementSequence,
        int $paymentId,
        object $cheque,
        object $payment,
        int $reversalJournalEntryId,
        User $actor,
        string $reason,
    ): array {
        $idempotencyKey = 'cheque:'.$chequeId.':settlement:'.$settlementSequence.':payment:'.$paymentId;
        $payloadHash = hash('sha256', json_encode([
            'cheque_id' => $chequeId,
            'settlement_sequence' => $settlementSequence,
            'payment_id' => $paymentId,
            'document_id' => (int) ($payment->payable_id ?? $payment->receivable_id ?? 0),
            'direction' => (string) $cheque->direction,
            'original_journal_entry_id' => (int) $payment->journal_entry_id,
            'reversal_journal_entry_id' => $reversalJournalEntryId,
            'amount' => (string) $payment->amount,
            'currency' => strtoupper((string) $payment->currency),
            'actor_id' => (int) $actor->getKey(),
            'reason' => $reason,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $timestamp = now();

        return [
            'reversed_at' => $timestamp,
            'reversal_journal_entry_id' => $reversalJournalEntryId,
            'reversed_by' => $actor->getKey(),
            'reversal_reason' => $reason,
            'reversal_idempotency_key' => $idempotencyKey,
            'reversal_payload_hash' => $payloadHash,
            'updated_at' => $timestamp,
        ];
    }

    /**
     * @param  Collection<int, object>  $allocations
     */
    private function reverseAllocatedSettlement(
        Tenant $tenant,
        Workspace $workspace,
        object $cheque,
        Collection $allocations,
        int $settlementSequence,
        User $actor,
        string $reason,
        ?array $payrollBranchScope,
    ): int {
        $chequeId = (int) $cheque->id;
        $isOutgoing = $cheque->direction === 'outgoing';
        $paymentTable = $isOutgoing ? 'financial_payable_payments' : 'financial_receivable_payments';
        $documentTable = $isOutgoing ? 'financial_payables' : 'financial_receivables';
        $documentKey = $isOutgoing ? 'payable_id' : 'receivable_id';
        $balanceColumn = $isOutgoing ? 'paid_amount' : 'received_amount';
        $reversalIds = [];
        $paymentIds = [];
        $journalIds = [];
        $allocationTotal = '0.0000';

        foreach ($allocations as $allocation) {
            $paymentId = (int) $allocation->payment_id;
            $documentId = (int) ($allocation->{$documentKey} ?? 0);

            if ($documentId < 1
                || (string) $allocation->document_type !== ($isOutgoing ? 'payable' : 'receivable')
                || strtoupper((string) $allocation->currency) !== strtoupper((string) $cheque->currency)
                || Decimal::compare(
                    (string) $allocation->amount,
                    '0',
                ) <= 0) {
                throw ValidationException::withMessages([
                    'allocation' => 'یکی از تخصیص‌های ثبت‌شده برای چک معتبر نیست.',
                ]);
            }

            $allocationTotal = Decimal::add(
                $allocationTotal,
                (string) $allocation->amount,
            );

            $payment = DB::table($paymentTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $paymentId)
                ->where('financial_account_id', $cheque->financial_account_id)
                ->lockForUpdate()
                ->first();

            if (! $payment
                || $payment->reversed_at !== null
                || $payment->reversal_journal_entry_id !== null
                || (int) ($payment->{$documentKey} ?? 0) !== $documentId
                || (int) $payment->journal_entry_id !== (int) $allocation->journal_entry_id
                || strtoupper((string) $payment->currency) !== strtoupper((string) $cheque->currency)
                || Decimal::compare(
                    (string) $payment->amount,
                    (string) $allocation->amount,
                ) !== 0) {
                throw ValidationException::withMessages([
                    'payment' => 'پرداخت یکی از تخصیص‌ها پیدا نشد یا قبلاً برگشت خورده است.',
                ]);
            }

            $document = DB::table($documentTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $documentId)
                ->lockForUpdate()
                ->first();

            if (! $document
                || (int) ($document->branch_id ?? 0) !== (int) ($cheque->branch_id ?? 0)) {
                throw ValidationException::withMessages([
                    'document' => 'سند مرتبط با یکی از تخصیص‌ها در همان شعبه پیدا نشد.',
                ]);
            }

            if ($isOutgoing) {
                $this->assertPayrollPayableAccess($document, $payrollBranchScope);
            }

            $newBalance = Decimal::subtract(
                (string) $document->{$balanceColumn},
                (string) $payment->amount,
            );

            if (Decimal::compare($newBalance, '0') < 0) {
                throw ValidationException::withMessages([
                    'document' => 'مانده سند با مبلغ تخصیص برگشت‌خورده سازگار نیست.',
                ]);
            }

            $entry = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey((int) $allocation->journal_entry_id)
                ->firstOrFail();

            if ((int) ($entry->branch_id ?? 0) !== (int) ($cheque->branch_id ?? 0)) {
                throw ValidationException::withMessages([
                    'journal_entry_id' => 'شعبه سند دفترکل با شعبه چک یکسان نیست.',
                ]);
            }

            $reversal = $this->financialReversals->execute(
                $workspace,
                $entry,
                $actor,
                $reason,
                allowFinancialDocumentPayment: true,
                allowChequeSettlementReversal: true,
            );

            DB::table($paymentTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $paymentId)
                ->update($this->paymentReversalAttributes(
                    $chequeId,
                    $settlementSequence,
                    $paymentId,
                    $cheque,
                    $payment,
                    (int) $reversal->getKey(),
                    $actor,
                    $reason,
                ));

            $creditedBalance = $isOutgoing
                ? '0.0000'
                : Decimal::add('0.0000', (string) ($document->credited_amount ?? '0.0000'));
            $settledAfterReversal = Decimal::add($newBalance, $creditedBalance);
            $newDocumentStatus = Decimal::compare($settledAfterReversal, (string) $document->total_amount) >= 0
                ? 'paid'
                : (Decimal::compare($settledAfterReversal, '0') > 0 ? 'partially_paid' : 'open');

            DB::table($documentTable)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $documentId)
                ->update([
                    $balanceColumn => $newBalance,
                    'status' => $newDocumentStatus,
                    'updated_at' => now(),
                ]);

            $reversalId = (int) DB::table('financial_cheque_settlement_reversals')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $cheque->branch_id,
                'cheque_id' => $cheque->id,
                'settlement_sequence' => $settlementSequence,
                'direction' => (string) $cheque->direction,
                'payment_id' => $paymentId,
                'original_journal_entry_id' => (int) $entry->getKey(),
                'reversal_journal_entry_id' => (int) $reversal->getKey(),
                'reason' => $reason,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $reversalIds[] = $reversalId;
            $paymentIds[] = $paymentId;
            $journalIds[] = (int) $reversal->getKey();
        }

        if (Decimal::compare($allocationTotal, (string) $cheque->amount) !== 0
            || count($reversalIds) !== $allocations->count()) {
            throw ValidationException::withMessages([
                'allocations' => 'جمع یا تعداد تخصیص‌های برگشت‌خورده با مبلغ و تاریخچه تسویه چک سازگار نیست.',
            ]);
        }

        DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $cheque->id)
            ->update([
                'status' => 'returned',
                'settlement_revision' => $settlementSequence,
                'updated_at' => now(),
            ]);

        $this->event(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $cheque->id,
            'cleared',
            'returned',
            'settlement_reversed',
            (int) $actor->getKey(),
            'reversal_count:'.count($reversalIds),
        );

        $this->audit(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $actor->getKey(),
            'financial.cheque.settlement_reversed',
            'financial_cheque',
            (int) $cheque->id,
            [
                'settlement_sequence' => $settlementSequence,
                'allocation_count' => count($reversalIds),
                'payment_ids' => $paymentIds,
                'reversal_ids' => $reversalIds,
                'reversal_journal_entry_ids' => $journalIds,
                'reason_length' => mb_strlen($reason),
            ],
        );

        return $reversalIds[0];
    }

    public function remindersPageData(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $branchScope, $canManage, $payrollBranchScope] = $this->scope($workspaceId, $actor);

        $reminders = DB::table('financial_cheque_reminders as reminders')
            ->join('financial_cheques as cheques', function ($join): void {
                $join->on('cheques.id', '=', 'reminders.cheque_id')
                    ->on('cheques.tenant_id', '=', 'reminders.tenant_id')
                    ->on('cheques.workspace_id', '=', 'reminders.workspace_id');
            })
            ->where('reminders.tenant_id', $tenant->getKey())
            ->where('reminders.workspace_id', $workspace->getKey())
            ->where(function ($query): void {
                $query->whereColumn('reminders.branch_id', 'cheques.branch_id')
                    ->orWhere(function ($nullBranches): void {
                        $nullBranches->whereNull('reminders.branch_id')
                            ->whereNull('cheques.branch_id');
                    });
            })
            ->when($branchScope !== null, fn ($query) => $query->whereIn('reminders.branch_id', $branchScope));
        $this->constrainPayrollChequeVisibility($reminders, $payrollBranchScope, 'cheques');
        $reminders = $reminders->orderBy('reminders.remind_on')
            ->orderBy('reminders.id')
            ->limit(200)
            ->get([
                'reminders.id',
                'reminders.branch_id',
                'reminders.cheque_id',
                'reminders.remind_on',
                'reminders.note',
                'reminders.status',
                'reminders.notified_at',
                'reminders.completed_at',
                'cheques.cheque_number',
                'cheques.direction',
                'cheques.party_name',
                'cheques.amount',
                'cheques.currency',
                'cheques.due_date',
                'cheques.status as cheque_status',
            ])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'branchId' => $row->branch_id === null ? null : (int) $row->branch_id,
                'chequeId' => (int) $row->cheque_id,
                'chequeNumber' => (string) $row->cheque_number,
                'direction' => (string) $row->direction,
                'partyName' => (string) $row->party_name,
                'amount' => (string) $row->amount,
                'currency' => (string) $row->currency,
                'dueDate' => (string) $row->due_date,
                'chequeStatus' => (string) $row->cheque_status,
                'remindOn' => (string) $row->remind_on,
                'note' => $row->note,
                'status' => (string) $row->status,
                'notifiedAt' => $row->notified_at,
                'completedAt' => $row->completed_at,
            ])
            ->all();

        $inbox = DB::table('financial_cheque_reminder_inbox as inbox')
            ->join('financial_cheque_reminders as reminders', function ($join): void {
                $join->on('reminders.id', '=', 'inbox.reminder_id')
                    ->on('reminders.tenant_id', '=', 'inbox.tenant_id')
                    ->on('reminders.workspace_id', '=', 'inbox.workspace_id');
            })
            ->join('financial_cheques as cheques', function ($join): void {
                $join->on('cheques.id', '=', 'reminders.cheque_id')
                    ->on('cheques.tenant_id', '=', 'reminders.tenant_id')
                    ->on('cheques.workspace_id', '=', 'reminders.workspace_id');
            })
            ->where('inbox.tenant_id', $tenant->getKey())
            ->where('inbox.workspace_id', $workspace->getKey())
            ->where('inbox.recipient_user_id', $actor->getKey())
            ->where(function ($query): void {
                $query->whereColumn('reminders.branch_id', 'cheques.branch_id')
                    ->orWhere(function ($nullBranches): void {
                        $nullBranches->whereNull('reminders.branch_id')
                            ->whereNull('cheques.branch_id');
                    });
            })
            ->when($branchScope !== null, fn ($query) => $query->whereIn('reminders.branch_id', $branchScope));
        $this->constrainPayrollChequeVisibility($inbox, $payrollBranchScope, 'cheques');
        $inbox = $inbox->orderByDesc('inbox.created_at')
            ->limit(100)
            ->get([
                'inbox.id',
                'inbox.reminder_id',
                'inbox.title',
                'inbox.body',
                'inbox.read_at',
                'inbox.created_at',
                'reminders.remind_on',
            ])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'reminderId' => (int) $row->reminder_id,
                'title' => (string) $row->title,
                'body' => (string) $row->body,
                'readAt' => $row->read_at,
                'createdAt' => $row->created_at,
                'remindOn' => (string) $row->remind_on,
            ])
            ->all();

        $openChequesQuery = DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('status', ['registered', 'deposited', 'issued', 'returned'])
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope));
        $this->constrainPayrollChequeVisibility($openChequesQuery, $payrollBranchScope);
        $openCheques = $openChequesQuery
            ->orderBy('due_date')
            ->orderBy('cheque_number')
            ->limit(200)
            ->get(['id', 'cheque_number', 'direction', 'party_name', 'amount', 'currency', 'due_date', 'branch_id', 'status'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'number' => (string) $row->cheque_number,
                'direction' => (string) $row->direction,
                'partyName' => (string) $row->party_name,
                'amount' => (string) $row->amount,
                'currency' => (string) $row->currency,
                'dueDate' => (string) $row->due_date,
                'branchId' => $row->branch_id === null ? null : (int) $row->branch_id,
                'status' => (string) $row->status,
            ])
            ->all();

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        abort_unless($organization, 404);
        $timezone = filled($organization->timezone)
            ? (string) $organization->timezone
            : (string) config('app.timezone', 'UTC');

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
            ],
            'canManage' => $canManage,
            'today' => Carbon::now($timezone)->toDateString(),
            'reminders' => $reminders,
            'inbox' => $inbox,
            'openCheques' => $openCheques,
        ];
    }

    public function createReminder(
        int $workspaceId,
        int $chequeId,
        User $actor,
        string $remindOn,
        ?string $note = null,
    ): int {
        [$tenant, $workspace, $branchScope, , $payrollBranchScope] = $this->scope($workspaceId, $actor, true);

        try {
            $remindDate = Carbon::createFromFormat('!Y-m-d', $remindOn);
            if (! $remindDate || $remindDate->format('Y-m-d') !== $remindOn) {
                throw new \InvalidArgumentException('Invalid date.');
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'remind_on' => 'تاریخ یادآوری باید یک تاریخ معتبر با قالب YYYY-MM-DD باشد.',
            ]);
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        abort_unless($organization, 404);
        $timezone = filled($organization->timezone)
            ? (string) $organization->timezone
            : (string) config('app.timezone', 'UTC');

        if ($remindDate->toDateString() < Carbon::now($timezone)->toDateString()) {
            throw ValidationException::withMessages([
                'remind_on' => 'تاریخ یادآوری نمی‌تواند در گذشته باشد.',
            ]);
        }

        return DB::transaction(function () use ($tenant, $workspace, $branchScope, $payrollBranchScope, $chequeId, $actor, $remindOn, $note): int {
            $cheque = DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $chequeId)
                ->lockForUpdate()
                ->first();

            abort_unless($cheque, 404);
            $this->assertBranchScope($cheque->branch_id === null ? null : (int) $cheque->branch_id, $branchScope);
            $this->assertChequePayrollAccess((int) $tenant->getKey(), (int) $workspace->getKey(), $cheque, $payrollBranchScope);

            if (! in_array((string) $cheque->status, ['registered', 'deposited', 'issued', 'returned'], true)) {
                throw ValidationException::withMessages([
                    'cheque_id' => 'برای چک تسویه‌شده یا باطل‌شده یادآوری سررسید ثبت نمی‌شود.',
                ]);
            }

            $alreadyExists = DB::table('financial_cheque_reminders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('cheque_id', $chequeId)
                ->where('remind_on', $remindOn)
                ->exists();

            if ($alreadyExists) {
                throw ValidationException::withMessages([
                    'remind_on' => 'برای این چک در تاریخ انتخاب‌شده یادآوری وجود دارد.',
                ]);
            }

            $timestamp = now();
            $reminderId = (int) DB::table('financial_cheque_reminders')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $cheque->branch_id,
                'cheque_id' => $chequeId,
                'remind_on' => $remindOn,
                'note' => filled($note) ? trim((string) $note) : null,
                'status' => 'pending',
                'created_by' => $actor->getKey(),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            $this->reminderEvent(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $reminderId,
                'created',
                null,
                'pending',
                (int) $actor->getKey(),
                'remind_on:'.$remindOn,
            );

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.cheque.reminder.created',
                'financial_cheque_reminder',
                $reminderId,
                ['cheque_id' => $chequeId, 'remind_on' => $remindOn],
            );

            return $reminderId;
        });
    }

    public function changeReminderStatus(
        int $workspaceId,
        int $reminderId,
        User $actor,
        string $nextStatus,
    ): void {
        if (! in_array($nextStatus, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages([
                'status' => 'وضعیت نهایی یادآوری معتبر نیست.',
            ]);
        }

        [$tenant, $workspace, $branchScope, , $payrollBranchScope] = $this->scope($workspaceId, $actor, true);

        DB::transaction(function () use ($tenant, $workspace, $branchScope, $payrollBranchScope, $reminderId, $actor, $nextStatus): void {
            $reminder = DB::table('financial_cheque_reminders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reminderId)
                ->lockForUpdate()
                ->first();

            abort_unless($reminder, 404);
            $this->assertBranchScope(
                $reminder->branch_id === null ? null : (int) $reminder->branch_id,
                $branchScope,
            );
            $cheque = DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reminder->cheque_id)
                ->first();
            abort_unless($cheque, 404);

            $reminderBranchId = $reminder->branch_id === null ? null : (int) $reminder->branch_id;
            $chequeBranchId = $cheque->branch_id === null ? null : (int) $cheque->branch_id;
            abort_unless($reminderBranchId === $chequeBranchId, 404);
            $this->assertBranchScope($chequeBranchId, $branchScope);
            $this->assertChequePayrollAccess((int) $tenant->getKey(), (int) $workspace->getKey(), $cheque, $payrollBranchScope);

            if ($reminder->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'فقط یادآوری در انتظار قابل تکمیل یا لغو است.',
                ]);
            }

            $timestamp = now();
            DB::table('financial_cheque_reminders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reminderId)
                ->update([
                    'status' => $nextStatus,
                    'completed_at' => $nextStatus === 'completed' ? $timestamp : null,
                    'completed_by' => $nextStatus === 'completed' ? $actor->getKey() : null,
                    'updated_at' => $timestamp,
                ]);

            $this->reminderEvent(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $reminderId,
                $nextStatus,
                (string) $reminder->status,
                $nextStatus,
                (int) $actor->getKey(),
                null,
            );

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.cheque.reminder.'.$nextStatus,
                'financial_cheque_reminder',
                $reminderId,
                ['cheque_id' => (int) $reminder->cheque_id],
            );
        });
    }

    public function markReminderInboxRead(int $workspaceId, int $inboxId, User $actor): void
    {
        [$tenant, $workspace, $branchScope, , $payrollBranchScope] = $this->scope($workspaceId, $actor);

        DB::transaction(function () use ($tenant, $workspace, $branchScope, $payrollBranchScope, $inboxId, $actor): void {
            $inbox = DB::table('financial_cheque_reminder_inbox as inbox')
                ->join('financial_cheque_reminders as reminders', function ($join): void {
                    $join->on('reminders.id', '=', 'inbox.reminder_id')
                        ->on('reminders.tenant_id', '=', 'inbox.tenant_id')
                        ->on('reminders.workspace_id', '=', 'inbox.workspace_id');
                })
                ->join('financial_cheques as cheques', function ($join): void {
                    $join->on('cheques.id', '=', 'reminders.cheque_id')
                        ->on('cheques.tenant_id', '=', 'reminders.tenant_id')
                        ->on('cheques.workspace_id', '=', 'reminders.workspace_id');
                })
                ->where('inbox.tenant_id', $tenant->getKey())
                ->where('inbox.workspace_id', $workspace->getKey())
                ->where('inbox.recipient_user_id', $actor->getKey())
                ->where('inbox.id', $inboxId)
                ->where(function ($query): void {
                    $query->whereColumn('reminders.branch_id', 'cheques.branch_id')
                        ->orWhere(function ($nullBranches): void {
                            $nullBranches->whereNull('reminders.branch_id')
                                ->whereNull('cheques.branch_id');
                        });
                })
                ->when($branchScope !== null, fn ($query) => $query->whereIn('reminders.branch_id', $branchScope));
            $this->constrainPayrollChequeVisibility($inbox, $payrollBranchScope, 'cheques');
            $inbox = $inbox
                ->lockForUpdate()
                ->first(['inbox.id', 'inbox.read_at']);

            abort_unless($inbox, 404);

            if ($inbox->read_at === null) {
                DB::table('financial_cheque_reminder_inbox')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $inboxId)
                    ->where('recipient_user_id', $actor->getKey())
                    ->update(['read_at' => now()]);
            }
        });
    }

    private function reminderEvent(
        int $tenantId,
        int $workspaceId,
        int $reminderId,
        string $eventKey,
        ?string $fromStatus,
        string $toStatus,
        ?int $actorId,
        ?string $summary,
    ): void {
        DB::table('financial_cheque_reminder_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'reminder_id' => $reminderId,
            'event_key' => $eventKey,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'summary' => $summary,
            'actor_user_id' => $actorId,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function printData(int $workspaceId, int $chequeId, User $actor): array
    {
        [$tenant, $workspace, $branchScope, , $payrollBranchScope] = $this->scope($workspaceId, $actor);

        $cheque = DB::table('financial_cheques')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $chequeId)
            ->first([
                'id', 'branch_id', 'cheque_book_id', 'financial_account_id',
                'payable_id', 'receivable_id', 'direction', 'cheque_number',
                'bank_name', 'party_name', 'amount', 'currency', 'exchange_rate',
                'issue_date', 'due_date', 'status', 'reference', 'note',
                'current_holder_name', 'created_at',
            ]);

        abort_unless($cheque, 404);
        $this->assertBranchScope(
            $cheque->branch_id === null ? null : (int) $cheque->branch_id,
            $branchScope,
        );
        $this->assertChequePayrollAccess((int) $tenant->getKey(), (int) $workspace->getKey(), $cheque, $payrollBranchScope);

        $branchName = $cheque->branch_id === null
            ? null
            : DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $cheque->branch_id)
                ->value('name');

        $accountName = DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $cheque->financial_account_id)
            ->value('name');

        $book = $cheque->cheque_book_id === null
            ? null
            : DB::table('financial_cheque_books')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $cheque->cheque_book_id)
                ->first(['bank_name', 'series', 'first_number', 'last_number']);

        $events = DB::table('financial_cheque_events as events')
            ->leftJoin('users', 'users.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->where('events.cheque_id', $chequeId)
            ->orderBy('events.occurred_at')
            ->orderBy('events.id')
            ->get(['events.from_status', 'events.to_status', 'events.event_key', 'events.note', 'events.occurred_at', 'users.name as actor_name'])
            ->map(static fn (object $event): array => [
                'fromStatus' => $event->from_status,
                'toStatus' => (string) $event->to_status,
                'event' => (string) $event->event_key,
                'note' => $event->note,
                'occurredAt' => (string) $event->occurred_at,
                'actorName' => $event->actor_name,
            ])
            ->all();

        $transfers = DB::table('financial_cheque_transfers as transfers')
            ->leftJoin('users', 'users.id', '=', 'transfers.actor_user_id')
            ->where('transfers.tenant_id', $tenant->getKey())
            ->where('transfers.workspace_id', $workspace->getKey())
            ->where('transfers.cheque_id', $chequeId)
            ->orderBy('transfers.transferred_at')
            ->orderBy('transfers.id')
            ->get([
                'transfers.transfer_type',
                'transfers.from_holder_name',
                'transfers.to_holder_name',
                'transfers.note',
                'transfers.transferred_at',
                'users.name as actor_name',
            ])
            ->map(static fn (object $transfer): array => [
                'type' => (string) $transfer->transfer_type,
                'from' => (string) $transfer->from_holder_name,
                'to' => (string) $transfer->to_holder_name,
                'note' => $transfer->note,
                'transferredAt' => (string) $transfer->transferred_at,
                'actorName' => $transfer->actor_name,
            ])
            ->all();

        $printLayoutRecord = DB::table('financial_cheque_print_layouts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first();

        $printLayout = $this->printLayoutPayload($printLayoutRecord);

        $allocations = DB::table('financial_cheque_settlement_allocations as allocations')
            ->leftJoin('financial_payables as payables', function ($join): void {
                $join->on('payables.id', '=', 'allocations.payable_id')
                    ->on('payables.tenant_id', '=', 'allocations.tenant_id')
                    ->on('payables.workspace_id', '=', 'allocations.workspace_id');
            })
            ->leftJoin('financial_receivables as receivables', function ($join): void {
                $join->on('receivables.id', '=', 'allocations.receivable_id')
                    ->on('receivables.tenant_id', '=', 'allocations.tenant_id')
                    ->on('receivables.workspace_id', '=', 'allocations.workspace_id');
            })
            ->where('allocations.tenant_id', $tenant->getKey())
            ->where('allocations.workspace_id', $workspace->getKey())
            ->where('allocations.cheque_id', $chequeId)
            ->orderBy('allocations.settlement_sequence')
            ->orderBy('allocations.id')
            ->get([
                'allocations.settlement_sequence',
                'allocations.document_type',
                'allocations.amount',
                'allocations.currency',
                'allocations.payment_id',
                'allocations.journal_entry_id',
                'allocations.settled_at',
                'payables.document_number as payable_number',
                'receivables.document_number as receivable_number',
            ])
            ->map(static fn (object $allocation): array => [
                'settlementSequence' => (int) $allocation->settlement_sequence,
                'documentType' => (string) $allocation->document_type,
                'documentNumber' => $allocation->document_type === 'payable'
                    ? $allocation->payable_number
                    : $allocation->receivable_number,
                'amount' => (string) $allocation->amount,
                'currency' => (string) $allocation->currency,
                'paymentId' => (int) $allocation->payment_id,
                'journalEntryId' => (int) $allocation->journal_entry_id,
                'settledAt' => (string) $allocation->settled_at,
            ])
            ->all();

        $reversals = DB::table('financial_cheque_settlement_reversals as reversals')
            ->leftJoin('users', 'users.id', '=', 'reversals.created_by')
            ->where('reversals.tenant_id', $tenant->getKey())
            ->where('reversals.workspace_id', $workspace->getKey())
            ->where('reversals.cheque_id', $chequeId)
            ->orderBy('reversals.settlement_sequence')
            ->orderBy('reversals.created_at')
            ->orderBy('reversals.id')
            ->get([
                'reversals.id',
                'reversals.settlement_sequence',
                'reversals.direction',
                'reversals.payment_id',
                'reversals.original_journal_entry_id',
                'reversals.reversal_journal_entry_id',
                'reversals.reason',
                'reversals.created_at',
                'users.name as creator_name',
            ])
            ->map(static fn (object $reversal): array => [
                'id' => (int) $reversal->id,
                'settlementSequence' => (int) $reversal->settlement_sequence,
                'direction' => (string) $reversal->direction,
                'paymentId' => (int) $reversal->payment_id,
                'originalJournalEntryId' => (int) $reversal->original_journal_entry_id,
                'reversalJournalEntryId' => (int) $reversal->reversal_journal_entry_id,
                'reason' => (string) $reversal->reason,
                'createdAt' => (string) $reversal->created_at,
                'createdBy' => $reversal->creator_name,
            ])
            ->all();

        $bankReconciliations = DB::table('financial_bank_cheque_reconciliations as reconciliations')
            ->join('financial_bank_transactions as transactions', function ($join): void {
                $join->on('transactions.id', '=', 'reconciliations.bank_transaction_id')
                    ->on('transactions.tenant_id', '=', 'reconciliations.tenant_id')
                    ->on('transactions.workspace_id', '=', 'reconciliations.workspace_id');
            })
            ->leftJoin('users', 'users.id', '=', 'reconciliations.created_by')
            ->where('reconciliations.tenant_id', $tenant->getKey())
            ->where('reconciliations.workspace_id', $workspace->getKey())
            ->where('reconciliations.cheque_id', $chequeId)
            ->orderBy('reconciliations.settlement_sequence')
            ->orderBy('reconciliations.matched_at')
            ->orderBy('reconciliations.id')
            ->get([
                'reconciliations.id',
                'reconciliations.settlement_sequence',
                'reconciliations.bank_transaction_id',
                'reconciliations.direction',
                'reconciliations.allocation_count',
                'reconciliations.amount',
                'reconciliations.currency',
                'reconciliations.matched_at',
                'transactions.transaction_date',
                'transactions.external_reference',
                'transactions.description',
                'transactions.amount as bank_amount',
                'transactions.currency as bank_currency',
                'users.name as reconciled_by',
            ])
            ->map(static fn (object $reconciliation): array => [
                'id' => (int) $reconciliation->id,
                'settlementSequence' => (int) $reconciliation->settlement_sequence,
                'bankTransactionId' => (int) $reconciliation->bank_transaction_id,
                'direction' => (string) $reconciliation->direction,
                'allocationCount' => (int) $reconciliation->allocation_count,
                'chequeAmount' => (string) $reconciliation->amount,
                'chequeCurrency' => (string) $reconciliation->currency,
                'bankDate' => (string) $reconciliation->transaction_date,
                'bankReference' => $reconciliation->external_reference,
                'bankDescription' => $reconciliation->description,
                'bankAmount' => (string) $reconciliation->bank_amount,
                'bankCurrency' => (string) $reconciliation->bank_currency,
                'matchedAt' => (string) $reconciliation->matched_at,
                'reconciledBy' => $reconciliation->reconciled_by,
            ])
            ->all();

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
            ],
            'cheque' => [
                'id' => (int) $cheque->id,
                'branchName' => $branchName,
                'accountName' => $accountName,
                'book' => $book === null ? null : [
                    'bankName' => (string) $book->bank_name,
                    'series' => $book->series,
                    'firstNumber' => (int) $book->first_number,
                    'lastNumber' => (int) $book->last_number,
                ],
                'payableId' => $cheque->payable_id === null ? null : (int) $cheque->payable_id,
                'receivableId' => $cheque->receivable_id === null ? null : (int) $cheque->receivable_id,
                'direction' => (string) $cheque->direction,
                'number' => (string) $cheque->cheque_number,
                'bankName' => (string) $cheque->bank_name,
                'partyName' => (string) $cheque->party_name,
                'amount' => (string) $cheque->amount,
                'currency' => (string) $cheque->currency,
                'exchangeRate' => $cheque->exchange_rate === null ? null : (string) $cheque->exchange_rate,
                'issueDate' => $cheque->issue_date,
                'dueDate' => (string) $cheque->due_date,
                'status' => (string) $cheque->status,
                'reference' => $cheque->reference,
                'note' => $cheque->note,
                'currentHolder' => $cheque->current_holder_name,
                'createdAt' => (string) $cheque->created_at,
            ],
            'printLayout' => $printLayout,
            'events' => $events,
            'transfers' => $transfers,
            'allocations' => $allocations,
            'reversals' => $reversals,
            'bankReconciliations' => $bankReconciliations,
        ];
    }

    private function event(int $tenantId, int $workspaceId, int $chequeId, ?string $from, string $to, string $key, int $actorId, ?string $note): void
    {
        DB::table('financial_cheque_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'cheque_id' => $chequeId,
            'from_status' => $from,
            'to_status' => $to,
            'event_key' => $key,
            'note' => $note,
            'actor_user_id' => $actorId,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function audit(int $tenantId, int $workspaceId, int $actorId, string $event, string $subject, int $subjectId, array $metadata): void
    {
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
}
