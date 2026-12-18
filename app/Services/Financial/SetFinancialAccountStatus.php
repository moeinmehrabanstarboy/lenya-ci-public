<?php

namespace App\Services\Financial;

use App\Models\FinancialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetFinancialAccountStatus
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function execute(
        Workspace $workspace,
        FinancialAccount $account,
        User $actor,
        bool $isActive,
        ?string $expectedUpdatedAt = null,
    ): FinancialAccount {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $account,
            $actor,
            $isActive,
            $expectedUpdatedAt,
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
                true,
            );

            $lockedAccount = FinancialAccount::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($account->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($expectedUpdatedAt !== null
                && $lockedAccount->updated_at?->format('Y-m-d\\TH:i:s.uP') !== $expectedUpdatedAt) {
                throw ValidationException::withMessages([
                    'expected_updated_at' => 'وضعیت حساب مالی پس از پیش‌نمایش تغییر کرده است؛ پیش‌نمایش جدید بگیرید.',
                ]);
            }

            $this->authorization->assertCanAccessBranch(
                $lockedWorkspace,
                $tenant,
                $actor,
                $lockedAccount->branch_id === null ? null : (int) $lockedAccount->branch_id,
            );

            if ($lockedAccount->is_active !== $isActive) {
                $before = $lockedAccount->is_active;
                $lockedAccount->update(['is_active' => $isActive]);

                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'financial.account.status_changed',
                    (int) $lockedAccount->getKey(),
                    [
                        'before' => $before,
                        'after' => $isActive,
                    ],
                );
            }

            return $lockedAccount->refresh();
        });
    }
}
