<?php

namespace App\Services\Payroll;

use App\Models\PayrollContract;
use App\Models\PayrollContractTermination;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class TerminatePayrollContract
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        int $contractId,
        array $data,
    ): PayrollContractTermination {
        $validated = Validator::make($data, [
            'last_working_day' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ])->validate();

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $contractId, $validated, $tenant): PayrollContractTermination {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['timezone']);

            abort_unless($organization, 404);
            $timezone = filled($organization->timezone)
                ? (string) $organization->timezone
                : (string) config('app.timezone', 'UTC');
            $today = Carbon::now($timezone)->toDateString();

            if ((string) $validated['last_working_day'] < $today) {
                throw ValidationException::withMessages([
                    'last_working_day' => 'آخرین روز همکاری نمی‌تواند در گذشته باشد.',
                ]);
            }

            $contract = PayrollContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($contractId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($contract->status !== 'active') {
                throw ValidationException::withMessages([
                    'contract' => 'فقط قرارداد فعال قابل خاتمه است.',
                ]);
            }

            $lastWorkingDay = Carbon::createFromFormat('Y-m-d', $validated['last_working_day'])->startOfDay();
            $contractStart = $contract->starts_on->copy()->startOfDay();

            if ($lastWorkingDay->lessThan($contractStart)) {
                throw ValidationException::withMessages([
                    'last_working_day' => 'آخرین روز همکاری نمی‌تواند قبل از شروع قرارداد باشد.',
                ]);
            }

            if ($contract->ends_on !== null
                && $lastWorkingDay->greaterThan($contract->ends_on->copy()->startOfDay())) {
                throw ValidationException::withMessages([
                    'last_working_day' => 'آخرین روز همکاری نمی‌تواند بعد از پایان ثبت‌شده قرارداد باشد.',
                ]);
            }

            $branchId = $contract->branch_id === null ? null : (int) $contract->branch_id;
            $this->authorization->assertBranchAccess(
                $lockedWorkspace,
                $actor,
                'payroll.manage',
                $branchId,
                true,
            );
            $this->authorization->assertBranchAccess(
                $lockedWorkspace,
                $actor,
                'payroll.compensation.view',
                $branchId,
            );

            $employee = PayrollEmployee::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($contract->employee_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($employee->employment_status === 'terminated') {
                throw ValidationException::withMessages([
                    'employee_id' => 'وضعیت این پرسنل قبلاً خاتمه‌یافته است.',
                ]);
            }

            $employeeBefore = $this->employeeSnapshot($employee);

            $alreadyTerminated = PayrollContractTermination::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('contract_id', $contract->getKey())
                ->exists();

            if ($alreadyTerminated) {
                throw ValidationException::withMessages([
                    'contract' => 'برای این قرارداد قبلاً خاتمه ثبت شده است.',
                ]);
            }

            $hasCalculatedRun = DB::table('payroll_runs as runs')
                ->join('payroll_periods as periods', function ($join): void {
                    $join->on('periods.id', '=', 'runs.period_id')
                        ->on('periods.tenant_id', '=', 'runs.tenant_id')
                        ->on('periods.workspace_id', '=', 'runs.workspace_id');
                })
                ->join('payroll_slips as slips', function ($join): void {
                    $join->on('slips.run_id', '=', 'runs.id')
                        ->on('slips.tenant_id', '=', 'runs.tenant_id')
                        ->on('slips.workspace_id', '=', 'runs.workspace_id');
                })
                ->where('runs.tenant_id', $tenant->getKey())
                ->where('runs.workspace_id', $lockedWorkspace->getKey())
                ->where('slips.employee_id', $employee->getKey())
                ->where('slips.contract_id', $contract->getKey())
                ->whereIn('runs.status', ['calculated', 'approved', 'posted', 'locked'])
                ->whereDate('periods.ends_on', '>=', $lastWorkingDay->toDateString())
                ->exists();

            if ($hasCalculatedRun) {
                throw ValidationException::withMessages([
                    'last_working_day' => 'برای این بازه اجرای محاسبه‌شده یا نهایی‌شده حقوق وجود دارد؛ ابتدا چرخه اصلاح حقوق معوق باید مستقل طراحی و اجرا شود.',
                ]);
            }

            $before = $this->snapshot($contract);
            $contract->forceFill([
                'ends_on' => $lastWorkingDay->toDateString(),
            ])->save();

            $after = $this->snapshot($contract->refresh());

            $hasContinuingContract = PayrollContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('employee_id', $employee->getKey())
                ->whereKeyNot($contract->getKey())
                ->where('status', 'active')
                ->where(function ($query) use ($lastWorkingDay): void {
                    $query->whereNull('ends_on')
                        ->orWhereDate('ends_on', '>=', $lastWorkingDay->toDateString());
                })
                ->exists();

            if (! $hasContinuingContract) {
                $isEffectiveToday = $lastWorkingDay->toDateString() <= $today;

                $employee->forceFill([
                    'employment_status' => $isEffectiveToday ? 'terminated' : 'termination_scheduled',
                    'terminated_at' => $lastWorkingDay->toDateString(),
                ])->save();
            }

            $employeeAfter = $this->employeeSnapshot($employee->refresh());

            $termination = PayrollContractTermination::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'employee_id' => $employee->getKey(),
                'contract_id' => $contract->getKey(),
                'last_working_day' => $lastWorkingDay->toDateString(),
                'reason' => trim($validated['reason']),
                'before_snapshot' => $before,
                'after_snapshot' => $after,
                'employee_before_snapshot' => $employeeBefore,
                'employee_after_snapshot' => $employeeAfter,
                'created_by' => $actor->getKey(),
            ]);

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.contract.terminated',
                (int) $termination->getKey(),
                [
                    'contract_id' => (int) $contract->getKey(),
                    'employee_id' => (int) $employee->getKey(),
                    'last_working_day' => $lastWorkingDay->toDateString(),
                    'reason_length' => mb_strlen(trim($validated['reason'])),
                ],
            );

            return $termination->refresh();
        });
    }

    /**
     * @return array<string, int|string|null>
     */
    private function employeeSnapshot(PayrollEmployee $employee): array
    {
        return [
            'employment_status' => (string) $employee->employment_status,
            'hired_at' => $employee->hired_at?->toDateString(),
            'terminated_at' => $employee->terminated_at?->toDateString(),
            'branch_id' => $employee->branch_id === null ? null : (int) $employee->branch_id,
            'cost_center_id' => $employee->cost_center_id === null ? null : (int) $employee->cost_center_id,
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    private function snapshot(PayrollContract $contract): array
    {
        return [
            'contract_number' => (string) $contract->contract_number,
            'employee_id' => (int) $contract->employee_id,
            'employment_type' => (string) $contract->employment_type,
            'job_title' => (string) $contract->job_title,
            'department_name' => $contract->department_name,
            'starts_on' => $contract->starts_on?->toDateString(),
            'ends_on' => $contract->ends_on?->toDateString(),
            'pay_frequency' => (string) $contract->pay_frequency,
            'base_salary' => (string) $contract->base_salary,
            'currency' => (string) $contract->currency,
            'branch_id' => $contract->branch_id === null ? null : (int) $contract->branch_id,
            'cost_center_id' => $contract->cost_center_id === null ? null : (int) $contract->cost_center_id,
            'status' => (string) $contract->status,
        ];
    }
}
