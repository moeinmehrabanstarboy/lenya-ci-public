<?php

namespace App\Services\Financial;

use App\Models\FinancialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

class SetFinancialAccountStatus
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {
    }

    public function execute(
        Workspace $workspace,
        FinancialAccount $account,
        User $actor,
        bool $isActive,
    ): FinancialAccount {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $account,
            $actor,
            $isActive,
        ): FinancialAccount {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $actor,
            );

            $lockedAccount = FinancialAccount::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($account->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedAccount->is_active !== $isActive) {
                $lockedAccount->update(['is_active' => $isActive]);
            }

            return $lockedAccount->refresh();
        });
    }
}
