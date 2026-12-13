<?php

namespace App\Services\Financial;

use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Workspaces\AutomaticBusinessResourceCodeGenerator;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateCostCenter
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
        private readonly AutomaticBusinessResourceCodeGenerator $resourceCodes,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        string $name,
        string|int|null $branchIdOrLegacyName = null,
        ?int $legacyBranchId = null,
    ): CostCenter {
        if (is_string($branchIdOrLegacyName) && ! ctype_digit($branchIdOrLegacyName)) {
            // Legacy internal callers may still pass (code, name, branchId).
            // The caller-supplied code is intentionally discarded.
            $name = $branchIdOrLegacyName;
            $branchId = $legacyBranchId;
        } else {
            $branchId = $branchIdOrLegacyName === null ? null : (int) $branchIdOrLegacyName;
        }

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $name, $branchId, $tenant): CostCenter {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);
            $this->authorization->assertCanAccessBranch(
                $lockedWorkspace,
                $tenant,
                $actor,
                $branchId,
            );

            $name = trim($name);
            if ($name === '') {
                throw ValidationException::withMessages([
                    'name' => 'نام مرکز هزینه الزامی است.',
                ]);
            }

            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                'workspace',
                'financial.cost_center',
                'CC',
                'cost_centers',
                'code',
            );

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

            $duplicate = CostCenter::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereRaw('UPPER(code) = ?', [$code])
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'کد این مرکز هزینه قبلاً ثبت شده است.',
                ]);
            }

            $costCenter = CostCenter::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'code' => $code,
                'name' => $name,
                'is_active' => true,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.cost_center.created',
                (int) $costCenter->getKey(),
                ['branch_scoped' => $costCenter->branch_id !== null],
            );

            return $costCenter;
        });
    }
}
