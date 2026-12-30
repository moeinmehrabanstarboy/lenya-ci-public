<?php

namespace App\Services\Payroll;

use App\Models\PayrollContract;
use App\Models\PayrollContractRevision;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RevisePayrollContract
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly CreatePayrollContract $createContract,
        private readonly ActivatePayrollContract $activateContract,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        int $previousContractId,
        array $data,
    ): PayrollContractRevision {
        $validated = Validator::make($data, [
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'contract_number' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'employment_type' => ['required', 'in:permanent,part_time,fixed_term,project,hourly,seasonal,internship'],
            'job_title' => ['required', 'string', 'min:2', 'max:140'],
            'department_name' => ['nullable', 'string', 'max:140'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after:effective_on'],
            'pay_frequency' => ['required', 'in:monthly,weekly,daily,hourly'],
            'base_salary' => ['required', 'string', 'regex:/^(0|[1-9][0-9]{0,15})(\.[0-9]{1,4})?$/'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'weekly_working_hours' => ['nullable', 'numeric', 'gt:0', 'lte:168'],
            'cost_center_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ])->validate();

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $previousContractId, $validated, $tenant): PayrollContractRevision {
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

            if ((string) $validated['effective_on'] <= $today) {
                throw ValidationException::withMessages([
                    'effective_on' => 'تاریخ اثر اصلاح قرارداد باید بعد از تاریخ امروز سازمان باشد.',
                ]);
            }

            $previous = PayrollContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($previousContractId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($previous->status !== 'active') {
                throw ValidationException::withMessages([
                    'contract' => 'فقط قرارداد فعال قابل اصلاح از تاریخ آینده است.',
                ]);
            }

            $effectiveOn = Carbon::createFromFormat('Y-m-d', $validated['effective_on'])->startOfDay();
            $previousStart = $previous->starts_on->copy()->startOfDay();
            if ($effectiveOn->lessThanOrEqualTo($previousStart)) {
                throw ValidationException::withMessages([
                    'effective_on' => 'تاریخ اثر اصلاح باید بعد از تاریخ شروع قرارداد فعلی باشد.',
                ]);
            }

            if ($previous->ends_on !== null && $effectiveOn->greaterThan($previous->ends_on->copy()->startOfDay())) {
                throw ValidationException::withMessages([
                    'effective_on' => 'تاریخ اثر اصلاح خارج از بازه اعتبار قرارداد فعلی است.',
                ]);
            }

            $this->authorization->assertBranchAccess(
                $lockedWorkspace,
                $actor,
                'payroll.manage',
                $previous->branch_id === null ? null : (int) $previous->branch_id,
                true,
            );

            $this->authorization->assertBranchAccess(
                $lockedWorkspace,
                $actor,
                'payroll.compensation.view',
                $previous->branch_id === null ? null : (int) $previous->branch_id,
            );

            $employee = PayrollEmployee::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($previous->employee_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($employee->employment_status !== 'active') {
                throw ValidationException::withMessages([
                    'employee_id' => 'برای پرسنل غیرفعال یا خاتمه‌یافته قرارداد اصلاحی ثبت نمی‌شود.',
                ]);
            }

            $costCenterId = array_key_exists('cost_center_id', $validated)
                ? (isset($validated['cost_center_id']) ? (int) $validated['cost_center_id'] : null)
                : ($previous->cost_center_id === null ? null : (int) $previous->cost_center_id);

            if ($costCenterId !== null) {
                $costCenter = DB::table('cost_centers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('id', $costCenterId)
                    ->where('is_active', true)
                    ->first(['branch_id']);

                if (! $costCenter) {
                    throw ValidationException::withMessages([
                        'cost_center_id' => 'مرکز هزینه فعال و متعلق به همین فضای کاری انتخاب کنید.',
                    ]);
                }

                $costCenterBranchId = $costCenter->branch_id === null ? null : (int) $costCenter->branch_id;
                $previousBranchId = $previous->branch_id === null ? null : (int) $previous->branch_id;

                if ($costCenterBranchId !== null && $costCenterBranchId !== $previousBranchId) {
                    throw ValidationException::withMessages([
                        'cost_center_id' => 'مرکز هزینه جدید باید به همان شعبه قرارداد مبنا تعلق داشته باشد.',
                    ]);
                }
            }

            $hasFinalizedRun = DB::table('payroll_runs as runs')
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
                ->where('slips.contract_id', $previous->getKey())
                ->whereIn('runs.status', ['calculated', 'approved', 'posted', 'locked'])
                ->whereDate('periods.ends_on', '>=', $effectiveOn->toDateString())
                ->exists();

            if ($hasFinalizedRun) {
                throw ValidationException::withMessages([
                    'effective_on' => 'برای بازه انتخابی اجرای محاسبه‌شده یا نهایی‌شده حقوق وجود دارد؛ ابتدا باید چرخه اصلاح حقوق معوق به‌صورت مستقل انجام شود.',
                ]);
            }

            $newContractNumber = strtoupper(trim($validated['contract_number']));
            if (DB::table('payroll_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('contract_number', $newContractNumber)
                ->exists()) {
                throw ValidationException::withMessages([
                    'contract_number' => 'شماره قرارداد جدید قبلاً در این فضای کاری استفاده شده است.',
                ]);
            }

            $priorEnd = $effectiveOn->copy()->subDay()->toDateString();
            $replacementEnd = $validated['ends_on'] ?? $previous->ends_on?->toDateString();

            $before = $this->snapshot($previous);
            $replacement = $this->createContract->execute($lockedWorkspace, $actor, [
                'employee_id' => (int) $previous->employee_id,
                'contract_number' => $newContractNumber,
                'employment_type' => $validated['employment_type'],
                'job_title' => trim($validated['job_title']),
                'department_name' => $validated['department_name'] ?? $previous->department_name,
                'starts_on' => $effectiveOn->toDateString(),
                'ends_on' => $replacementEnd,
                'pay_frequency' => $validated['pay_frequency'],
                'base_salary' => $validated['base_salary'],
                'currency' => strtoupper($validated['currency']),
                'weekly_working_hours' => $validated['weekly_working_hours'] ?? $previous->weekly_working_hours,
                'branch_id' => $previous->branch_id,
                'cost_center_id' => $costCenterId,
            ]);

            $previous->forceFill(['ends_on' => $priorEnd])->save();

            $replacement = $this->activateContract->execute(
                $lockedWorkspace,
                $actor,
                (int) $replacement->getKey(),
            );

            $revision = PayrollContractRevision::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'employee_id' => $employee->getKey(),
                'previous_contract_id' => $previous->getKey(),
                'replacement_contract_id' => $replacement->getKey(),
                'effective_on' => $effectiveOn->toDateString(),
                'reason' => trim($validated['reason']),
                'before_snapshot' => $before,
                'after_snapshot' => $this->snapshot($replacement),
                'created_by' => $actor->getKey(),
            ]);

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.contract.revised',
                (int) $revision->getKey(),
                [
                    'previous_contract_id' => (int) $previous->getKey(),
                    'replacement_contract_id' => (int) $replacement->getKey(),
                    'effective_on' => $effectiveOn->toDateString(),
                    'reason_length' => mb_strlen(trim($validated['reason'])),
                ],
            );

            return $revision->refresh();
        });
    }

    /**
     * @return array<string, int|string|null>
     */
    private function snapshot(PayrollContract $contract): array
    {
        return [
            'contract_number' => (string) $contract->contract_number,
            'employment_type' => (string) $contract->employment_type,
            'job_title' => (string) $contract->job_title,
            'department_name' => $contract->department_name,
            'starts_on' => $contract->starts_on?->toDateString(),
            'ends_on' => $contract->ends_on?->toDateString(),
            'pay_frequency' => (string) $contract->pay_frequency,
            'base_salary' => (string) $contract->base_salary,
            'currency' => (string) $contract->currency,
            'weekly_working_hours' => $contract->weekly_working_hours === null
                ? null
                : (string) $contract->weekly_working_hours,
            'branch_id' => $contract->branch_id === null ? null : (int) $contract->branch_id,
            'cost_center_id' => $contract->cost_center_id === null ? null : (int) $contract->cost_center_id,
            'status' => (string) $contract->status,
        ];
    }
}
