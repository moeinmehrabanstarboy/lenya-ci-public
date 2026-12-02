<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\LedgerLine;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\SetFinancialAccountStatus;
use App\Services\Financial\UpdateFinancialAccount;
use App\Support\Financial\DecimalAmount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceFinancialAccountController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): Response {
        $tenant = $currentTenant->require();
        abort_unless(! $workspace->isArchived(), 404);
        $authorization->assertCanView($workspace, $tenant, $request->user());
        $organization = $workspace->organization;

        $balances = LedgerLine::query()
            ->select('financial_account_id')
            ->selectRaw("SUM(CASE WHEN side = 'debit' THEN amount ELSE -amount END) AS balance")
            ->where('workspace_id', $workspace->getKey())
            ->whereNotNull('financial_account_id')
            ->groupBy('financial_account_id')
            ->pluck('balance', 'financial_account_id');

        return Inertia::render('workspaces/financial-accounts/index', [
            'canManage' => $authorization->canManage($workspace, $tenant, $request->user()),
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'type' => $workspace->type,
                'defaultCurrency' => $organization?->currency,
            ],
            'accounts' => FinancialAccount::query()
                ->with('branch:id,name')
                ->where('workspace_id', $workspace->getKey())
                ->orderBy('name')
                ->get([
                    'id',
                    'branch_id',
                    'name',
                    'type',
                    'currency',
                    'institution_name',
                    'reference_hint',
                    'is_active',
                ])
                ->map(fn (FinancialAccount $account): array => [
                    'id' => $account->getKey(),
                    'name' => $account->name,
                    'type' => $account->type,
                    'currency' => $account->currency,
                    'institutionName' => $account->institution_name,
                    'referenceHint' => $account->reference_hint,
                    'branchName' => $account->branch?->name,
                    'branchId' => $account->branch_id,
                    'isActive' => $account->is_active,
                    'hasTransactions' => $balances->has($account->getKey()),
                    'balance' => DecimalAmount::format($balances->get($account->getKey())),
                ]),
            'branches' => Branch::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function updateStatus(
        Request $request,
        Workspace $workspace,
        FinancialAccount $account,
        SetFinancialAccountStatus $setStatus,
    ): RedirectResponse {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $setStatus->execute(
            $workspace,
            $account,
            $request->user(),
            (bool) $validated['is_active'],
        );

        return back()->with('status', 'financial-account-status-updated');
    }

    public function update(
        Request $request,
        Workspace $workspace,
        FinancialAccount $account,
        UpdateFinancialAccount $updateAccount,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(FinancialAccount::TYPES)],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'institution_name' => ['nullable', 'string', 'max:120'],
            'reference_hint' => ['nullable', 'string', 'max:32'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $updateAccount->execute(
            $workspace,
            $account,
            $request->user(),
            $validated,
        );

        return back()->with('status', 'financial-account-updated');
    }

    public function store(
        Request $request,
        Workspace $workspace,
        CreateFinancialAccount $createAccount,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(FinancialAccount::TYPES)],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'institution_name' => ['nullable', 'string', 'max:120'],
            'reference_hint' => ['nullable', 'string', 'max:32'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $createAccount->execute($workspace, $request->user(), $validated);

        return back()->with('status', 'financial-account-created');
    }
}
