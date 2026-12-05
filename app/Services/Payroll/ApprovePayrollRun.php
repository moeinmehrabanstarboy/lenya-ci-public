<?php

namespace App\Services\Payroll;

use App\Models\PayrollRun;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApprovePayrollRun
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(Workspace $workspace, User $actor, int $runId): PayrollRun
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $runId, $tenant): PayrollRun {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $run = PayrollRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($runId)
                ->lockForUpdate()
                ->firstOrFail();

            $branchId = $run->branch_id === null ? null : (int) $run->branch_id;
            $this->authorization->assertBranchAccess(
                $lockedWorkspace,
                $actor,
                'payroll.manage',
                $branchId,
                true,
            );

            if ($run->status === 'approved') {
                return $run;
            }

            if ($run->status !== 'calculated'
                || $run->calculation_hash === null
                || (int) $run->employee_count < 1
                || $run->slips()->count() !== (int) $run->employee_count) {
                throw ValidationException::withMessages([
                    'run' => 'فقط اجرای کامل و محاسبه‌شده با فیش تمام پرسنل قابل تأیید است.',
                ]);
            }

            $run->forceFill([
                'status' => 'approved',
                'approved_by' => $actor->getKey(),
                'approved_at' => now(),
            ])->save();

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.run.approved',
                (int) $run->getKey(),
                [
                    'employee_count' => (int) $run->employee_count,
                    'revision' => (int) $run->revision,
                    'currency' => (string) $run->currency,
                ],
            );

            return $run->refresh();
        });
    }
}
