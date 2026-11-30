<?php

namespace App\\Http\\Controllers\\PersonalFinance;

use App\\Http\\Controllers\\Controller;
use App\\Models\\FinancialAccount;
use App\\Models\\LedgerLine;
use App\\Models\\Workspace;
use App\\Services\\Financial\\CreateFinancialAccount;
use App\\Services\\Financial\\SetFinancialAccountStatus;
use App\\Services\\Financial\\UpdateFinancialAccount;
use App\\Support\\Financial\\FinancialAccountAuthorization;
use App\\Support\\Tenancy\\CurrentTenant;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Validation\\Rule;
use Inertia\\Inertia;
use Inertia\\Response;

class PersonalFinanceAccountController extends Controller
{
    private function workspace(CurrentTenant $currentTenant): array
    {
        $tenant = $currentTenant->require();
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        return [$tenant, $workspace];
    }

    public function index(
        Request $request,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): Response {
        [$tenant, $workspace] = $this->workspace($currentTenant);
        $authorization->assertCanManage($workspace, $tenant, $request->user());

        $balances = LedgerLine::query()
            ->select('financial_account_id')
            ->selectRaw("SUM(CASE WHEN side = 'debit' THEN amount ELSE -amount END) AS balance")
            ->where('workspace_id', $workspace->getKey())
            ->whereNotNull('financial_account_id')
            ->groupBy('financial_account_id')
            ->pluck('balance', 'financial_account_id');

        return Inertia::render('verticals/personal-finance/accounts/index', [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'accounts' => FinancialAccount::query()
                ->where('workspace_id', $workspace->getKey())
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'currency', 'institution_name', 'reference_hint', 'is_active'])
                ->map(fn (FinancialAccount $account): array => [
                    'id' => $account->getKey(),
                    'name' => $account->name,
                    'type' => $account->type,
                    'currency' => $account->currency,
                    'institutionName' => $account->institution_name,
                    'referenceHint' => $account->reference_hint,
                    'isActive' => $account->is_active,
                    'hasTransactions' => $balances->has($account->getKey()),
                    'balance' => (string) ($balances->get($account->getKey()) ?? '0.0000'),
                ])->values(),
        ]);
    }

    public function store(
        Request $request,
        CurrentTenant $currentTenant,
        CreateFinancialAccount $createAccount,
    ): RedirectResponse {
        [, $workspace] = $this->workspace($currentTenant);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(FinancialAccount::TYPES)],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'institution_name' => ['nullable', 'string', 'max:120'],
            'reference_hint' => ['nullable', 'string', 'max:32'],
        ]);

        $createAccount->execute($workspace, $request->user(), $data);

        return back()->with('status', 'financial-account-created');
    }

    public function update(
        Request $request,
        CurrentTenant $currentTenant,
        FinancialAccount $account,
        UpdateFinancialAccount $updateAccount,
    ): RedirectResponse {
        [, $workspace] = $this->workspace($currentTenant);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(FinancialAccount::TYPES)],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'institution_name' => ['nullable', 'string', 'max:120'],
            'reference_hint' => ['nullable', 'string', 'max:32'],
        ]);

        $updateAccount->execute($workspace, $account, $request->user(), $data);

        return back()->with('status', 'financial-account-updated');
    }

    public function updateStatus(
        Request $request,
        CurrentTenant $currentTenant,
        FinancialAccount $account,
        SetFinancialAccountStatus $setStatus,
    ): RedirectResponse {
        [, $workspace] = $this->workspace($currentTenant);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        $setStatus->execute($workspace, $account, $request->user(), (bool) $data['is_active']);

        return back()->with('status', 'financial-account-status-updated');
    }
}
