<?php

namespace App\Services\Financial;

use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateFinancialAccount
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(
        Workspace $workspace,
        User $actor,
        array $data,
    ): FinancialAccount {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $actor,
            $data,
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

            $branchId = $data['branch_id'] ?? null;

            if ($branchId !== null) {
                $branchExists = Branch::query()
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('status', 'active')
                    ->whereKey($branchId)
                    ->lockForUpdate()
                    ->exists();

                if (! $branchExists) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'شعبه انتخاب‌شده فعال نیست یا متعلق به این فضای کاری نیست.',
                    ]);
                }
            }

            $account = FinancialAccount::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'name' => trim($data['name']),
                'type' => $data['type'],
                'currency' => strtoupper(trim($data['currency'])),
                'institution_name' => isset($data['institution_name'])
                    ? trim($data['institution_name'])
                    : null,
                'reference_hint' => isset($data['reference_hint'])
                    ? trim($data['reference_hint'])
                    : null,
                'is_active' => true,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.account.created',
                (int) $account->getKey(),
                [
                    'type' => $account->type,
                    'currency' => $account->currency,
                    'is_active' => $account->is_active,
                    'branch_scoped' => $account->branch_id !== null,
                ],
            );

            return $account;
        });
    }
}
