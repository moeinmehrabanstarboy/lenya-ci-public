<?php

namespace App\Services\Payroll;

use App\Models\PayrollContract;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreatePayrollContract
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(Workspace $workspace, User $actor, array $data): PayrollContract
    {
        $data['employment_type'] = $data['employment_type'] ?? 'permanent';
        $data['job_title'] = filled($data['job_title'] ?? null) ? $data['job_title'] : 'همکار';
        $data['starts_on'] = filled($data['starts_on'] ?? null) ? $data['starts_on'] : now()->toDateString();
        $data['pay_frequency'] = $data['pay_frequency'] ?? 'monthly';

        $validated = Validator::make($data, [
            'employee_id' => ['required', 'integer', 'min:1'],
            'contract_number' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'employment_type' => ['required', 'in:permanent,part_time,fixed_term,project,hourly,seasonal,internship'],
            'job_title' => ['required', 'string', 'min:2', 'max:140'],
            'department_name' => ['nullable', 'string', 'max:140'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after:starts_on'],
            'pay_frequency' => ['required', 'in:monthly,weekly,daily,hourly'],
            'base_salary' => ['required', 'string', 'regex:/^(0|[1-9][0-9]{0,15})(\.[0-9]{1,4})?$/'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'weekly_working_hours' => ['nullable', 'numeric', 'gt:0', 'lte:168'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'cost_center_id' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $validated, $tenant): PayrollContract {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $employee = PayrollEmployee::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey((int) $validated['employee_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $startsOn = (string) $validated['starts_on'];

            if ($employee->employment_status === 'termination_scheduled') {
                $scheduledLastDay = $employee->terminated_at?->toDateString();

                if ($scheduledLastDay === null || $startsOn <= $scheduledLastDay) {
                    throw ValidationException::withMessages([
                        'starts_on' => 'برای پرسنل با خاتمه زمان‌بندی‌شده، قرارداد جدید باید بعد از آخرین روز همکاری فعلی شروع شود.',
                    ]);
                }
            } elseif ($employee->employment_status !== 'active') {
                throw ValidationException::withMessages([
                    'employee_id' => 'برای پرسنل غیرفعال یا خاتمه‌یافته قرارداد جدید ثبت نمی‌شود.',
                ]);
            }

            $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;
            $employeeBranchId = $employee->branch_id === null ? null : (int) $employee->branch_id;

            if ($branchId !== null && $employeeBranchId !== null && $branchId !== $employeeBranchId) {
                throw ValidationException::withMessages([
                    'branch_id' => 'شعبه قرارداد باید با شعبه پرونده پرسنل یکسان باشد.',
                ]);
            }

            $branchId ??= $employeeBranchId;
            $costCenterId = isset($validated['cost_center_id']) ? (int) $validated['cost_center_id'] : null;

            if ($branchId !== null && ! DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $branchId)
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages([
                    'branch_id' => 'شعبه فعال و متعلق به همین فضای کاری انتخاب کنید.',
                ]);
            }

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
                if ($branchId !== null && $costCenterBranchId !== null && $branchId !== $costCenterBranchId) {
                    throw ValidationException::withMessages([
                        'cost_center_id' => 'مرکز هزینه انتخاب‌شده متعلق به شعبه دیگری است.',
                    ]);
                }

                $branchId ??= $costCenterBranchId;
            }

            $this->authorization->assertBranchAccess(
                $lockedWorkspace,
                $actor,
                'payroll.manage',
                $branchId,
                true,
            );

            $requestedContractNumber = filled($validated['contract_number'] ?? null)
                ? strtoupper(trim((string) $validated['contract_number']))
                : null;
            $contractNumber = $requestedContractNumber;

            if ($contractNumber === null) {
                do {
                    $contractNumber = 'CTR-'.Str::upper(Str::random(10));
                } while (DB::table('payroll_contracts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('contract_number', $contractNumber)
                    ->exists());
            } elseif (DB::table('payroll_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('contract_number', $contractNumber)
                ->exists()) {
                throw ValidationException::withMessages([
                    'contract_number' => 'شماره قرارداد در این فضای کاری قبلاً استفاده شده است.',
                ]);
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode']);

            if (! $organization) {
                throw ValidationException::withMessages([
                    'workspace' => 'تنظیمات مالی سازمان یافت نشد.',
                ]);
            }

            $currency = $this->currencyPolicy->assertCurrency((string) ($validated['currency'] ?? $organization->currency));
            $isBaseCurrency = $currency === strtoupper((string) $organization->currency);
            $precision = $isBaseCurrency
                ? (int) $organization->currency_precision
                : $this->currencyPolicy->precision($currency);
            $roundingMode = $isBaseCurrency ? (string) $organization->rounding_mode : 'half_up';
            $baseSalary = $this->currencyPolicy->normalize(
                (string) $validated['base_salary'],
                $precision,
                $roundingMode,
            );

            if (Decimal::compare((string) $validated['base_salary'], $baseSalary) !== 0) {
                throw ValidationException::withMessages([
                    'base_salary' => 'حقوق پایه با دقت مجاز ارز سازمان سازگار نیست و نباید با گردکردن تغییر کند.',
                ]);
            }

            if (Decimal::compare($baseSalary, '0') <= 0) {
                throw ValidationException::withMessages([
                    'base_salary' => 'حقوق پایه باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $contract = PayrollContract::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'employee_id' => $employee->getKey(),
                'branch_id' => $branchId,
                'cost_center_id' => $costCenterId,
                'contract_number' => $contractNumber,
                'employment_type' => $validated['employment_type'],
                'job_title' => trim($validated['job_title']),
                'department_name' => isset($validated['department_name'])
                    ? trim($validated['department_name'])
                    : null,
                'starts_on' => $validated['starts_on'],
                'ends_on' => $validated['ends_on'] ?? null,
                'pay_frequency' => $validated['pay_frequency'],
                'base_salary' => $baseSalary,
                'currency' => $currency,
                'weekly_working_hours' => $validated['weekly_working_hours'] ?? null,
                'status' => 'draft',
                'created_by' => $actor->getKey(),
            ]);

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.contract.created',
                (int) $contract->getKey(),
                [
                    'contract_number' => $contractNumber,
                    'employee_id' => (int) $employee->getKey(),
                    'starts_on' => $validated['starts_on'],
                    'has_end_date' => isset($validated['ends_on']),
                    'currency' => $currency,
                    'branch_id' => $branchId,
                ],
            );

            return $contract;
        });
    }
}
