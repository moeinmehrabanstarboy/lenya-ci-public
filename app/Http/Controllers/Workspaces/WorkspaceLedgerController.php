<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\LedgerEntry;
use App\Models\LedgerLine;
use App\Models\Workspace;
use App\Services\Financial\CreateCostCenter;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\EnsureDefaultFinancialCategories;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Financial\SetFinancialReferenceStatus;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceLedgerController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        EnsureDefaultFinancialCategories $ensureCategories,
    ): Response {
        $tenant = $currentTenant->require();
        $authorization->assertCanView($workspace, $tenant, $request->user());
        $branchScope = $authorization->branchScope($workspace, $tenant, $request->user());
        $ensureCategories->execute($workspace);

        try {
            $authorization->assertCanManageWorkspaceWide($workspace, $tenant, $request->user());
        } catch (AuthorizationException) {
            // Read-only and branch-scoped users can use, but cannot create or manage, categories.
        }

        $canViewReports = false;
        $canViewTaxInvoices = false;

        try {
            $authorization->assertCanView($workspace, $tenant, $request->user(), 'reports.view');
            $canViewReports = true;
        } catch (AuthorizationException) {
            // The Ledger remains readable without the separate reports capability.
        }

        try {
            $authorization->assertCanView($workspace, $tenant, $request->user(), 'tax_invoices.view');
            $canViewTaxInvoices = $workspace->isBusiness();
        } catch (AuthorizationException) {
            // Tax invoices require their own workspace permission.
        }

        $validatedFilters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'type' => ['nullable', Rule::in(LedgerEntry::TYPES)],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey()),
            ],
            'account_id' => [
                'nullable',
                'integer',
                Rule::exists('financial_accounts', 'id')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey()),
            ],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        if (isset($validatedFilters['branch_id']) && $branchScope !== null
            && ! in_array((int) $validatedFilters['branch_id'], $branchScope, true)) {
            throw new AuthorizationException('You are not authorized to view ledger entries for this branch.');
        }

        if (isset($validatedFilters['account_id'])) {
            $selectedAccount = FinancialAccount::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($validatedFilters['account_id'])
                ->firstOrFail();

            $authorization->assertCanAccessBranch(
                $workspace,
                $tenant,
                $request->user(),
                $selectedAccount->branch_id === null ? null : (int) $selectedAccount->branch_id,
            );
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        $timezone = $organization?->timezone ?: (string) config('app.timezone', 'UTC');
        $fromUtc = ! empty($validatedFilters['from'])
            ? CarbonImmutable::parse($validatedFilters['from'], $timezone)->startOfDay()->utc()->toDateTimeString()
            : null;
        $toExclusiveUtc = ! empty($validatedFilters['to'])
            ? CarbonImmutable::parse($validatedFilters['to'], $timezone)->addDay()->startOfDay()->utc()->toDateTimeString()
            : null;

        $entriesQuery = LedgerEntry::query()
            ->with([
                'lines.financialAccount:id,name,branch_id',
                'lines.category:id,name',
                'lines.costCenter:id,name,branch_id',
                'lines.chartAccount:id,code,name',
                'reversedBy:id,reversal_of_id',
            ])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, function ($query) use ($branchScope): void {
                if ($branchScope === []) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $query->whereIn('branch_id', $branchScope);
            });

        if ($fromUtc !== null) {
            $entriesQuery->where('occurred_at', '>=', $fromUtc);
        }

        if ($toExclusiveUtc !== null) {
            $entriesQuery->where('occurred_at', '<', $toExclusiveUtc);
        }

        if (! empty($validatedFilters['type'])) {
            $entriesQuery->where('type', $validatedFilters['type']);
        }

        if (! empty($validatedFilters['branch_id'])) {
            $entriesQuery->where('branch_id', (int) $validatedFilters['branch_id']);
        }

        if (! empty($validatedFilters['account_id'])) {
            $entriesQuery->whereHas('lines', fn ($query) => $query
                ->where('financial_account_id', (int) $validatedFilters['account_id']));
        }

        if (! empty($validatedFilters['search'])) {
            $term = '%'.$validatedFilters['search'].'%';
            $entriesQuery->where(function ($query) use ($term, $branchScope): void {
                $query->where('description', 'like', $term)
                    ->orWhereHas('lines.financialAccount', function ($related) use ($term, $branchScope): void {
                        $related->where('name', 'like', $term);

                        if ($branchScope !== null) {
                            $related->whereIn('branch_id', $branchScope);
                        }
                    })
                    ->orWhereHas('lines.category', fn ($related) => $related->where('name', 'like', $term))
                    ->orWhereHas('lines.costCenter', function ($related) use ($term, $branchScope): void {
                        $related->where('name', 'like', $term);

                        if ($branchScope !== null) {
                            if ($branchScope === []) {
                                $related->whereRaw('1 = 0');

                                return;
                            }

                            $related->where(function ($scopedQuery) use ($branchScope): void {
                                $scopedQuery->whereNull('branch_id')
                                    ->orWhereIn('branch_id', $branchScope);
                            });
                        }
                    })
                    ->orWhereHas('lines.chartAccount', fn ($related) => $related->where('name', 'like', $term));
            });
        }

        return Inertia::render('workspaces/ledger/index', [
            'canManage' => $authorization->canManage($workspace, $tenant, $request->user()),
            'canManageWorkspaceWide' => $branchScope === null && $authorization->canManage($workspace, $tenant, $request->user()),
            'canViewReports' => $canViewReports,
            'canViewTaxInvoices' => $canViewTaxInvoices,
            'returnToPayroll' => $request->query('return') === 'payroll',
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'type' => $workspace->type,
                'defaultCurrency' => $workspace->organization?->currency,
                'timezone' => $timezone,
            ],
            'accounts' => FinancialAccount::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name', 'currency', 'branch_id']),
            'categories' => FinancialCategory::query()
                ->where('workspace_id', $workspace->getKey())
                ->orderBy('type')
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'is_active', 'icon', 'color', 'is_system']),
            'costCenters' => CostCenter::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->when($branchScope !== null, function ($query) use ($branchScope): void {
                    if ($branchScope === []) {
                        $query->whereRaw('1 = 0');

                        return;
                    }

                    $query->where(function ($scopedQuery) use ($branchScope): void {
                        $scopedQuery->whereNull('branch_id')
                            ->orWhereIn('branch_id', $branchScope);
                    });
                })
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'branch_id', 'is_active']),
            'branches' => Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name']),
            'filterBranches' => Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name']),
            'filterAccounts' => FinancialAccount::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name', 'currency']),
            'filters' => [
                'from' => $validatedFilters['from'] ?? '',
                'to' => $validatedFilters['to'] ?? '',
                'type' => $validatedFilters['type'] ?? '',
                'branch_id' => isset($validatedFilters['branch_id']) ? (string) $validatedFilters['branch_id'] : '',
                'account_id' => isset($validatedFilters['account_id']) ? (string) $validatedFilters['account_id'] : '',
                'search' => $validatedFilters['search'] ?? '',
            ],
            'entries' => $entriesQuery
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->paginate(25)
                ->withQueryString()
                ->through(function (LedgerEntry $entry) use ($branchScope): array {
                    return [
                        'id' => $entry->getKey(),
                        'type' => $entry->type,
                        'amount' => $entry->amount,
                        'currency' => $entry->currency,
                        'description' => $entry->description,
                        'occurredAt' => $entry->occurred_at->toIso8601String(),
                        'reversalOfId' => $entry->reversal_of_id,
                        'reversedById' => $entry->reversedBy?->getKey(),
                        'lines' => $entry->lines->map(fn (LedgerLine $line): array => [
                            'side' => $line->side,
                            'financialAccount' => $line->financialAccount !== null
                                && ($branchScope === null
                                    || ($line->financialAccount->branch_id !== null
                                        && in_array((int) $line->financialAccount->branch_id, $branchScope, true)))
                                ? $line->financialAccount->name
                                : null,
                            'category' => $line->category?->name,
                            'costCenter' => $line->costCenter !== null
                                && ($branchScope === null
                                    || $line->costCenter->branch_id === null
                                    || in_array((int) $line->costCenter->branch_id, $branchScope, true))
                                ? $line->costCenter->name
                                : null,
                            'chartAccount' => $line->chartAccount?->name,
                        ])->values(),
                    ];
                }),
        ]);
    }

    public function store(
        Request $request,
        Workspace $workspace,
        RecordFinancialTransaction $recordTransaction,
    ): RedirectResponse {
        $validated = $request->validate([
            'type' => ['required', Rule::in(LedgerEntry::POSTABLE_TYPES)],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'financial_account_id' => ['nullable', 'integer', 'min:1'],
            'destination_account_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'cost_center_id' => ['nullable', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
            'occurred_at' => ['required', 'date'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $recordTransaction->execute(
            $workspace,
            $request->user(),
            $validated,
        );

        return back()->with('status', 'financial-transaction-recorded');
    }

    public function reverse(
        Request $request,
        Workspace $workspace,
        LedgerEntry $entry,
        ReverseFinancialTransaction $reverseTransaction,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reverseTransaction->execute(
            $workspace,
            $entry,
            $request->user(),
            $validated['reason'] ?? null,
        );

        return back()->with('status', 'financial-transaction-reversed');
    }

    public function storeCategory(
        Request $request,
        Workspace $workspace,
        CreateFinancialCategory $createCategory,
    ): RedirectResponse {
        $validated = $request->validate([
            'type' => ['required', Rule::in(FinancialCategory::TYPES)],
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['nullable', 'string', Rule::in(['house', 'utensils', 'car-front', 'heart-pulse', 'graduation-cap', 'gamepad-2', 'lightbulb', 'shirt', 'paw-print', 'smartphone', 'plane', 'receipt', 'sparkles', 'shapes', 'briefcase-business', 'laptop', 'chart-no-axes-combined', 'gift', 'building-2', 'shopping-bag', 'award', 'wallet'])],
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $createCategory->execute(
            $workspace,
            $request->user(),
            $validated['type'],
            $validated['name'],
            $validated['icon'] ?? 'shapes',
            $validated['color'] ?? '#64748b',
        );

        return back()->with('status', 'financial-category-created');
    }

    public function updateCategoryStatus(
        Request $request,
        Workspace $workspace,
        FinancialCategory $category,
        SetFinancialReferenceStatus $setStatus,
    ): RedirectResponse {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $setStatus->setCategoryStatus(
            $workspace,
            $category,
            $request->user(),
            (bool) $validated['is_active'],
        );

        return back()->with('status', 'financial-category-status-updated');
    }

    public function updateCostCenterStatus(
        Request $request,
        Workspace $workspace,
        CostCenter $costCenter,
        SetFinancialReferenceStatus $setStatus,
    ): RedirectResponse {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $setStatus->setCostCenterStatus(
            $workspace,
            $costCenter,
            $request->user(),
            (bool) $validated['is_active'],
        );

        return back()->with('status', 'cost-center-status-updated');
    }

    public function storeCostCenter(
        Request $request,
        Workspace $workspace,
        CreateCostCenter $createCostCenter,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $createCostCenter->execute(
            $workspace,
            $request->user(),
            $validated['name'],
            isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
        );

        if ($request->query('return') === 'payroll') {
            return redirect()
                ->to(route('workspaces.ledger.index', $workspace).'?return=payroll#cost-centers')
                ->with('status', 'cost-center-created');
        }

        return back()->with('status', 'cost-center-created');
    }
}
