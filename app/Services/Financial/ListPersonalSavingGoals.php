<?php

namespace App\Services\Financial;

use App\Models\PersonalSavingGoal;
use App\Models\Workspace;
use App\Models\User;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

class ListPersonalSavingGoals
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {
    }

    public function execute(Workspace $workspace, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanManage($workspace, $tenant, $actor);

        $balance = DB::table('ledger_lines as lines')
            ->selectRaw("COALESCE(SUM(CASE WHEN lines.side = 'debit' THEN lines.amount ELSE -lines.amount END), 0)")
            ->whereColumn('lines.tenant_id', 'personal_saving_goals.tenant_id')
            ->whereColumn('lines.workspace_id', 'personal_saving_goals.workspace_id')
            ->whereColumn('lines.financial_account_id', 'personal_saving_goals.financial_account_id');

        return PersonalSavingGoal::query()
            ->with('account:id,name,currency,is_active')
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('is_active', 'desc')
            ->orderBy('target_date')
            ->orderBy('name')
            ->addSelect(['saved_amount' => $balance])
            ->get()
            ->map(fn (PersonalSavingGoal $goal): array => [
                'id' => $goal->getKey(),
                'name' => $goal->name,
                'accountId' => $goal->financial_account_id,
                'accountName' => $goal->account->name,
                'currency' => $goal->account->currency,
                'targetAmount' => $goal->target_amount,
                'savedAmount' => (string) $goal->getAttribute('saved_amount'),
                'targetDate' => $goal->target_date?->toDateString(),
                'isActive' => $goal->is_active,
            ])
            ->values()
            ->all();
    }
}
