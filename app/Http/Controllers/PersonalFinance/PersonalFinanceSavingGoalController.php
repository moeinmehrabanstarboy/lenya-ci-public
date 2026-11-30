<?php

namespace App\Http\Controllers\PersonalFinance;

use App\Http\Controllers\Controller;
use App\Models\FinancialAccount;
use App\Models\PersonalSavingGoal;
use App\Services\Financial\CreatePersonalSavingGoal;
use App\Services\Financial\ListPersonalSavingGoals;
use App\Services\Financial\SetPersonalSavingGoalStatus;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PersonalFinanceSavingGoalController extends Controller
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
        ListPersonalSavingGoals $listGoals,
    ): Response {
        [$tenant, $workspace] = $this->personalWorkspace($currentTenant);
        $authorization->assertCanManage($workspace, $tenant, $request->user());

        return Inertia::render('verticals/personal-finance/goals/index', [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'goals' => $listGoals->execute($workspace, $request->user()),
            'accounts' => FinancialAccount::query()
                ->where('workspace_id', $workspace->getKey())
                ->whereNull('branch_id')
                ->where('is_active', true)
                ->whereNotIn('id', PersonalSavingGoal::query()
                    ->where('workspace_id', $workspace->getKey())
                    ->select('financial_account_id'))
                ->orderBy('name')
                ->get(['id', 'name', 'currency']),
        ]);
    }

    public function store(
        Request $request,
        CurrentTenant $currentTenant,
        CreatePersonalSavingGoal $createGoal,
    ): RedirectResponse {
        [, $workspace] = $this->personalWorkspace($currentTenant);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'target_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $createGoal->execute($workspace, $request->user(), $data);

        return back()->with('status', 'personal-finance-saving-goal-created');
    }

    public function updateStatus(
        Request $request,
        CurrentTenant $currentTenant,
        PersonalSavingGoal $goal,
        SetPersonalSavingGoalStatus $setStatus,
    ): RedirectResponse {
        [, $workspace] = $this->personalWorkspace($currentTenant);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        $setStatus->execute(
            $workspace,
            $goal,
            $request->user(),
            (bool) $data['is_active'],
        );

        return back()->with('status', 'personal-finance-saving-goal-status-updated');
    }
}
