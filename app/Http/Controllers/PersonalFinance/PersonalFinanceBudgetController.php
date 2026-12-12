<?php

namespace App\Http\Controllers\PersonalFinance;

use App\Http\Controllers\Controller;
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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PersonalFinanceBudgetController extends Controller
{
    private function personalWorkspace(CurrentTenant $currentTenant): array
    {
        $tenant = $currentTenant->require();
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        return [$tenant, $workspace];
    }

    public function index(
        Request $request,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        ListWorkspaceBudgets $listBudgets,
        EnsureDefaultFinancialCategories $ensureCategories,
    ): Response {
        [$tenant, $workspace] = $this->personalWorkspace($currentTenant);
        $authorization->assertCanManage($workspace, $tenant, $request->user());
        $ensureCategories->execute($workspace);

        return Inertia::render('verticals/personal-finance/budgets/index', [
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
            'currencies' => FinancialAccount::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->distinct()
                ->orderBy('currency')
                ->pluck('currency')
                ->values(),
        ]);
    }

    public function store(
        Request $request,
        CurrentTenant $currentTenant,
        CreateFinancialBudget $createBudget,
    ): RedirectResponse {
        [, $workspace] = $this->personalWorkspace($currentTenant);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['required', 'integer', 'min:1'],
            'target_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);

        $createBudget->execute($workspace, $request->user(), $validated);

        return back()->with('status', 'personal-finance-budget-created');
    }

    public function updateStatus(
        Request $request,
        CurrentTenant $currentTenant,
        FinancialBudget $budget,
        SetFinancialBudgetStatus $setStatus,
    ): RedirectResponse {
        [, $workspace] = $this->personalWorkspace($currentTenant);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $setStatus->execute(
            $workspace,
            $budget,
            $request->user(),
            (bool) $validated['is_active'],
        );

        return back()->with('status', 'personal-finance-budget-status-updated');
    }
}
