<?php

namespace App\Services\Payroll;

use App\Models\PayrollContract;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ActivatePayrollContract
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(Workspace $workspace, User $actor, int $contractId): PayrollContract
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $contractId, $tenant): PayrollContract {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $contract = PayrollContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($contractId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($contract->status !== 'draft') {
                throw ValidationException::withMessages([
                    'contract' => 'فقط قرارداد پیش‌نویس قابل فعال‌سازی است.',
                ]);
            }

            $employee = PayrollEmployee::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($contract->employee_id)
                ->lockForUpdate()
                ->firstOrFail();

            $isReactivation = $employee->employment_status === 'termination_scheduled';
            if ($isReactivation) {
                $scheduledLastDay = $employee->terminated_at?->toDateString();

                if ($scheduledLastDay === null || $contract->starts_on->toDateString() <= $scheduledLastDay) {
                    throw ValidationException::withMessages([
                        'starts_on' => 'برای پرسنل با خاتمه زمان‌بندی‌شده، قرارداد جدید باید پس از آخرین روز همکاری فعلی آغاز شود.',
                    ]);
                }
            } elseif ($employee->employment_status !== 'active') {
                throw ValidationException::withMessages([
                    'employee_id' => 'برای پرسنل غیرفعال یا خاتمه‌یافته قرارداد فعال نمی‌شود.',
                ]);
            }

            $this->authorization->assertBranchAccess(
                $lockedWorkspace,
                $actor,
                'payroll.manage',
                $contract->branch_id === null ? null : (int) $contract->branch_id,
                true,
            );

            $contractStart = $contract->starts_on->toDateString();
            $contractEnd = $contract->ends_on?->toDateString() ?? '9999-12-31';

            $hasOverlap = PayrollContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('employee_id', $employee->getKey())
                ->where('status', 'active')
                ->where('id', '<>', $contract->getKey())
                ->whereDate('starts_on', '<=', $contractEnd)
                ->where(function ($query) use ($contractStart): void {
                    $query->whereNull('ends_on')
                        ->orWhereDate('ends_on', '>=', $contractStart);
                })
                ->exists();

            if ($hasOverlap) {
                throw ValidationException::withMessages([
                    'starts_on' => 'بازه اعتبار این قرارداد با قرارداد فعال دیگری برای همین پرسنل تداخل دارد.',
                ]);
            }

            $contract->forceFill(['status' => 'active'])->save();

            if ($isReactivation) {
                $employee->forceFill([
                    'employment_status' => 'active',
                    'terminated_at' => null,
                ])->save();

                $this->audit->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'payroll.employee.reactivated',
                    (int) $employee->getKey(),
                    [
                        'employee_code' => $employee->employee_code,
                        'contract_id' => (int) $contract->getKey(),
                        'starts_on' => $contract->starts_on->toDateString(),
                    ],
                );
            }

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.contract.activated',
                (int) $contract->getKey(),
                [
                    'contract_number' => $contract->contract_number,
                    'effective_on' => $contractStart,
                    'has_end_date' => $contract->ends_on !== null,
                    'currency' => $contract->currency,
                ],
            );

            return $contract->refresh();
        });
    }
}
