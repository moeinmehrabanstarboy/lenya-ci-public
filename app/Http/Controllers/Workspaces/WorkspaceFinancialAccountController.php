<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\Workspace;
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
        $branchScope = $authorization->branchScope($workspace, $tenant, $request->user());
        $organization = $workspace->organization;
        $personalWorkspace = $workspace->isBusiness()
            ? $tenant->personalWorkspace()->first()
            : null;
        $personalMembershipRole = $personalWorkspace
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $personalWorkspace->getKey())
                ->where('user_id', $request->user()->getKey())
                ->where('status', 'active')
                ->value('role')
            : null;
        $canManagePersonalAccounts = $personalWorkspace !== null
            && $personalMembershipRole !== null
            && $authorization->canManage($personalWorkspace, $tenant, $request->user());
        $sharedAccounts = $canManagePersonalAccounts
            ? FinancialAccount::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $personalWorkspace->getKey())
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'currency'])
                ->map(fn (FinancialAccount $account): array => [
                    'id' => $account->getKey(),
                    'name' => $account->name,
                    'type' => $account->type,
                    'currency' => $account->currency,
                ])
                ->values()
            : collect();

        $balances = DB::table('ledger_lines as lines')
            ->join('ledger_entries as entries', function ($join): void {
                $join->on('entries.id', '=', 'lines.ledger_entry_id')
                    ->on('entries.tenant_id', '=', 'lines.tenant_id')
                    ->on('entries.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->whereNotNull('lines.financial_account_id')
            ->when($branchScope !== null, function ($query) use ($branchScope): void {
                if ($branchScope === []) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $query->whereIn('entries.branch_id', $branchScope);
            })
            ->groupBy('lines.financial_account_id')
            ->select('lines.financial_account_id')
            ->selectRaw("SUM(CASE WHEN lines.side = 'debit' THEN lines.amount ELSE -lines.amount END) AS balance")
            ->pluck('balance', 'financial_account_id');

        return Inertia::render('workspaces/financial-accounts/index', [
            'canManage' => $authorization->canManage($workspace, $tenant, $request->user()),
            'reservationReturnUrl' => $this->reservationReturnUrl($request, $workspace),
            'createdAccountId' => $request->integer('created_account_id') > 0
                ? $request->integer('created_account_id')
                : null,
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'type' => $workspace->type,
                'defaultCurrency' => $organization?->currency,
            ],
            'accounts' => FinancialAccount::query()
                ->with('branch:id,name')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->when($branchScope !== null, function ($query) use ($branchScope): void {
                    if ($branchScope === []) {
                        $query->whereRaw('1 = 0');

                        return;
                    }

                    $query->whereIn('branch_id', $branchScope);
                })
                ->orderBy('name')
                ->get([
                    'id',
                    'branch_id',
                    'shared_account_id',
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
                    'sharedAccountId' => $account->shared_account_id,
                    'isShared' => $account->shared_account_id !== null
                        && (int) $account->shared_account_id !== (int) $account->getKey(),
                    'isActive' => $account->is_active,
                    'hasTransactions' => $balances->has($account->getKey()),
                    'balance' => DecimalAmount::format($balances->get($account->getKey())),
                ]),
            'sharedAccounts' => $sharedAccounts,
            'branches' => Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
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
            'shared_account_id' => ['nullable', 'integer', 'min:1'],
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
            'shared_account_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $returnTo = $this->reservationReturnUrl($request, $workspace);
        $account = $createAccount->execute($workspace, $request->user(), $validated);

        if ($returnTo === null) {
            return back()->with('status', 'financial-account-created');
        }

        return redirect()
            ->route('workspaces.financial-accounts.index', [
                'workspace' => $workspace->getKey(),
                'return_to' => $returnTo,
                'created_account_id' => $account->getKey(),
            ])
            ->with('status', 'financial-account-created');
    }

    /**
     * Accept only a local reservation form belonging to this workspace.
     * The opaque draft key is validated before it is returned to the browser.
     */
    private function reservationReturnUrl(Request $request, Workspace $workspace): ?string
    {
        $returnTo = $request->query('return_to');
        if (! is_string($returnTo) || strlen($returnTo) > 512) {
            return null;
        }

        $parts = parse_url($returnTo);
        if (
            ! is_array($parts) ||
            isset($parts['scheme']) ||
            isset($parts['host']) ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['fragment'])
        ) {
            return null;
        }

        $path = (string) ($parts['path'] ?? '');
        $workspaceId = preg_quote((string) $workspace->getKey(), '#');
        if (! preg_match(
            '#\\A/workspaces/'.$workspaceId.'/branches/([1-9][0-9]*)/hospitality/reservations\\z#D',
            $path,
            $matches,
        )) {
            return null;
        }

        parse_str((string) ($parts['query'] ?? ''), $query);
        $draftKey = $query['resume_draft'] ?? null;
        if (
            ! is_string($draftKey) ||
            preg_match('/\\A[A-Za-z0-9._:-]{16,64}\\z/D', $draftKey) !== 1
        ) {
            return null;
        }

        $branchIsActiveInWorkspace = Branch::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $matches[1])
            ->where('status', 'active')
            ->exists();
        if (! $branchIsActiveInWorkspace) {
            return null;
        }

        return $path.'?resume_draft='.rawurlencode($draftKey);
    }
}
