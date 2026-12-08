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
        private readonly ChartOfAccounts $chart,
    ) {}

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

            $name = trim((string) ($data['name'] ?? ''));
            $type = (string) ($data['type'] ?? '');
            $currency = strtoupper(trim((string) ($data['currency'] ?? '')));
            $branchId = isset($data['branch_id']) && $data['branch_id'] !== ''
                ? (int) $data['branch_id']
                : null;

            $this->authorization->assertCanAccessBranch(
                $lockedWorkspace,
                $tenant,
                $actor,
                $branchId,
            );

            if ($name === '' || mb_strlen($name) > 120) {
                throw ValidationException::withMessages([
                    'name' => 'نام حساب مالی معتبر نیست.',
                ]);
            }

            if (! in_array($type, FinancialAccount::TYPES, true)) {
                throw ValidationException::withMessages([
                    'type' => 'نوع حساب مالی معتبر نیست.',
                ]);
            }

            if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                throw ValidationException::withMessages([
                    'currency' => 'واحد پول حساب معتبر نیست.',
                ]);
            }

            if ($branchId !== null && $branchId < 1) {
                throw ValidationException::withMessages([
                    'branch_id' => 'شعبه انتخاب‌شده معتبر نیست.',
                ]);
            }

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
                'name' => $name,
                'type' => $type,
                'currency' => $currency,
                'institution_name' => isset($data['institution_name'])
                    ? trim($data['institution_name'])
                    : null,
                'reference_hint' => isset($data['reference_hint'])
                    ? trim($data['reference_hint'])
                    : null,
                'is_active' => true,
            ]);

            // Keep every newly created financial account mapped in the ledger chart.
            $this->chart->ensure($lockedWorkspace, $actor);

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
