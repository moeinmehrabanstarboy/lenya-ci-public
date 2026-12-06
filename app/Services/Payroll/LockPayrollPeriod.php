<?php

namespace App\Services\Payroll;

use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Payroll\CreatePayrollDisbursements;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LockPayrollPeriod
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly CreatePayrollDisbursements $disbursements,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(Workspace $workspace, User $actor, int $periodId): PayrollPeriod
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $periodId, $tenant): PayrollPeriod {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Closing a period affects every branch, so branch-only members cannot close it.
            $branchScope = $this->authorization->branchScope(
                $lockedWorkspace,
                $actor,
                'payroll.manage',
                true,
            );
            if ($branchScope !== null) {
                throw new AuthorizationException('قفل دوره حقوق نیازمند مجوز مدیریتی در سطح کل فضای کاری است.');
            }

            $period = PayrollPeriod::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($periodId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($period->status === 'locked') {
                return $period;
            }

            if ($period->status !== 'draft') {
                throw ValidationException::withMessages([
                    'period' => 'وضعیت فعلی دوره اجازه قفل‌کردن را نمی‌دهد.',
                ]);
            }

            $runs = PayrollRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('period_id', $period->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($runs->isEmpty() || $runs->contains(
                static fn (PayrollRun $run): bool => $run->status !== 'posted' || $run->journal_entry_id === null,
            )) {
                throw ValidationException::withMessages([
                    'period' => 'تمام اجراهای حقوق دوره باید تأیید و در دفترکل ثبت شده باشند.',
                ]);
            }

            $employeeCount = (int) $runs->sum('employee_count');
            $createdPayables = $this->disbursements->execute($lockedWorkspace, $actor, $period, $runs);
            $lockedAt = now();

            foreach ($runs as $run) {
                $run->forceFill([
                    'status' => 'locked',
                    'locked_by' => $actor->getKey(),
                    'locked_at' => $lockedAt,
                ])->save();

                $run->slips()
                    ->where('status', 'draft')
                    ->update([
                        'status' => 'issued',
                        'issued_at' => $lockedAt,
                        'updated_at' => $lockedAt,
                    ]);
            }

            $period->forceFill([
                'status' => 'locked',
                'locked_by' => $actor->getKey(),
                'locked_at' => $lockedAt,
            ])->save();

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.period.locked',
                (int) $period->getKey(),
                [
                    'period_code' => (string) $period->period_code,
                    'run_count' => $runs->count(),
                    'employee_count' => $employeeCount,
                    'payable_count' => $createdPayables,
                ],
            );

            return $period->refresh();
        });
    }
}
