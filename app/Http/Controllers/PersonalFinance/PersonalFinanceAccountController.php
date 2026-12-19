<?php

namespace App\Http\Controllers\PersonalFinance;

use App\Http\Controllers\Controller;
use App\Models\FinancialAccount;
use App\Services\Financial\PersonalFinanceWorkspaceScope;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\SetFinancialAccountStatus;
use App\Services\Financial\UpdateFinancialAccount;
use App\Support\Financial\DecimalAmount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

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
        PersonalFinanceWorkspaceScope $workspaceScope,
    ): Response {
        [$tenant, $workspace] = $this->workspace($currentTenant);
        $authorization->assertCanManage($workspace, $tenant, $request->user());

        $scope = $workspaceScope->resolve($tenant, $request->user());
        $personalAccounts = FinancialAccount::query()
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'currency', 'institution_name', 'reference_hint', 'is_active']);
        $accountIds = $personalAccounts->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $balances = DB::table('ledger_lines as lines')
            ->join('financial_accounts as source_accounts', function ($join): void {
                $join->on('source_accounts.tenant_id', '=', 'lines.tenant_id')
                    ->on('source_accounts.workspace_id', '=', 'lines.workspace_id')
                    ->on('source_accounts.id', '=', 'lines.financial_account_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->whereIn('lines.workspace_id', $scope['workspaceIds'])
            ->whereIn('source_accounts.shared_account_id', $accountIds)
            ->select('source_accounts.shared_account_id as account_id')
            ->selectRaw("SUM(CASE WHEN lines.side = 'debit' THEN lines.amount ELSE -lines.amount END) AS balance")
            ->groupBy('source_accounts.shared_account_id')
            ->pluck('balance', 'account_id');

        $accountSources = DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->whereIn('workspace_id', $scope['workspaceIds'])
            ->whereIn('shared_account_id', $accountIds)
            ->get(['shared_account_id', 'workspace_id'])
            ->groupBy('shared_account_id');

        return Inertia::render('verticals/personal-finance/accounts/index', [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'accounts' => $personalAccounts
                ->map(function (FinancialAccount $account) use ($balances, $accountSources, $scope): array {
                    $sources = $accountSources->get($account->getKey(), collect())
                        ->pluck('workspace_id')
                        ->map(static fn ($id): int => (int) $id)
                        ->unique()
                        ->values()
                        ->map(fn (int $id): string => $scope['nameById'][$id] ?? 'فضای کاری')
                        ->all();

                    return [
                        'id' => $account->getKey(),
                        'name' => $account->name,
                        'type' => $account->type,
                        'currency' => $account->currency,
                        'institutionName' => $account->institution_name,
                        'referenceHint' => $account->reference_hint,
                        'isActive' => $account->is_active,
                        'hasTransactions' => $balances->has($account->getKey()),
                        'balance' => DecimalAmount::format($balances->get($account->getKey())),
                        'sharedWorkspaces' => $sources,
                    ];
                })
                ->values(),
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
