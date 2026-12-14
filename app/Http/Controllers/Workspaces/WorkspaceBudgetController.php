<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\FinancialCategory;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\EnsureDefaultFinancialCategories;
use App\Services\Financial\ListWorkspaceBudgets;
use App\Services\Financial\SetFinancialBudgetStatus;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceBudgetController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        ListWorkspaceBudgets $listBudgets,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        EnsureDefaultFinancialCategories $ensureCategories,
    ): Response {
        $tenant = $currentTenant->require();
        $branchScope = $authorization->branchScope($workspace, $tenant, $request->user());
        $ensureCategories->execute($workspace);

        try {
            $authorization->assertCanManageWorkspaceWide($workspace, $tenant, $request->user());
        } catch (AuthorizationException) {
            // Read-only and branch-scoped users can use, but cannot create or manage, categories.
        }
        $timezone = $workspace->organization?->timezone ?: (string) config('app.timezone', 'UTC');
        $today = now($timezone)->toDateString();

        return Inertia::render('workspaces/budgets/index', [
            'canManage' => $authorization->canManage($workspace, $tenant, $request->user()),
            'canManageWorkspaceWide' => $branchScope === null && $authorization->canManage($workspace, $tenant, $request->user()),
            'today' => $today,
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
            ],
            'budgets' => $listBudgets->execute($workspace, $request->user()),
            'categories' => FinancialCategory::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('type', 'expense')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'icon', 'color', 'is_system']),
            'branches' => Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name']),
            'currencies' => FinancialAccount::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
                ->distinct()
                ->orderBy('currency')
                ->pluck('currency')
                ->values(),
        ]);
    }

    public function updateStatus(
        Request $request,
        Workspace $workspace,
        FinancialBudget $budget,
        SetFinancialBudgetStatus $setStatus,
    ): RedirectResponse {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $setStatus->execute(
            $workspace,
            $budget,
            $request->user(),
            (bool) $validated['is_active'],
        );

        return back()->with('status', 'financial-budget-status-updated');
    }

    public function store(
        Request $request,
        Workspace $workspace,
        CreateFinancialBudget $createBudget,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['required', 'integer', 'min:1'],
            'target_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $createBudget->execute(
            $workspace,
            $request->user(),
            $validated,
        );

        return back()->with('status', 'financial-budget-created');
    }
}
