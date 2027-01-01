<?php

namespace App\Services\Payroll;

use App\Models\PayrollEmployee;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

final class CreatePayrollEmployee
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(Workspace $workspace, User $actor, array $data): PayrollEmployee
    {
        $data['hired_at'] = filled($data['hired_at'] ?? null) ? $data['hired_at'] : now()->toDateString();

        $validated = Validator::make($data, [
            'employee_code' => ['nullable', 'string', 'max:48', 'regex:/^[A-Za-z0-9._-]+$/'],
            'full_name' => ['required', 'string', 'min:2', 'max:180'],
            'national_id' => ['nullable', 'string', 'max:64'],
            'mobile_phone' => ['nullable', 'string', 'max:64'],
            'work_email' => ['nullable', 'email', 'max:180'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:hired_at'],
            'hired_at' => ['required', 'date'],
            'terminated_at' => ['nullable', 'date', 'after_or_equal:hired_at'],
            'employment_status' => ['sometimes', 'in:active,on_leave,suspended,terminated'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'cost_center_id' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $requestedEmployeeCode = filled($validated['employee_code'] ?? null) ? trim((string) $validated['employee_code']) : null;
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $validated, $tenant, $requestedEmployeeCode): PayrollEmployee {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;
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
                    ->first(['id', 'branch_id']);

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

            if ($requestedEmployeeCode !== null && PayrollEmployee::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('employee_code', $requestedEmployeeCode)
                ->exists()) {
                throw ValidationException::withMessages([
                    'employee_code' => 'کد پرسنلی در این فضای کاری قبلاً ثبت شده است.',
                ]);
            }

            $nationalId = isset($validated['national_id']) ? trim($validated['national_id']) : '';
            $fingerprint = null;

            if ($nationalId !== '') {
                $applicationKey = (string) config('app.key');
                if ($applicationKey === '') {
                    throw new LogicException('APP_KEY must be configured before storing employee identity data.');
                }

                $normalizedIdentity = preg_replace('/\s+/u', '', $nationalId) ?? $nationalId;
                $fingerprint = hash_hmac('sha256', mb_strtolower($normalizedIdentity), $applicationKey);

                if (PayrollEmployee::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('national_id_fingerprint', $fingerprint)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'national_id' => 'این شناسه هویتی قبلاً در همین فضای کاری ثبت شده است.',
                    ]);
                }
            }

            $employee = PayrollEmployee::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'cost_center_id' => $costCenterId,
                'employee_code' => $requestedEmployeeCode ?? ('TMP-'.Str::upper(Str::random(32))),
                'full_name' => trim($validated['full_name']),
                'national_id' => $nationalId !== '' ? $nationalId : null,
                'national_id_fingerprint' => $fingerprint,
                'mobile_phone' => isset($validated['mobile_phone']) ? trim($validated['mobile_phone']) : null,
                'work_email' => isset($validated['work_email']) ? mb_strtolower(trim($validated['work_email'])) : null,
                'birth_date' => $validated['birth_date'] ?? null,
                'hired_at' => $validated['hired_at'],
                'terminated_at' => $validated['terminated_at'] ?? null,
                'employment_status' => $validated['employment_status'] ?? 'active',
                'created_by' => $actor->getKey(),
            ]);

            if ($requestedEmployeeCode === null) {
                $baseGeneratedCode = 'EMP-'.str_pad((string) $employee->getKey(), 6, '0', STR_PAD_LEFT);
                $generatedCode = $baseGeneratedCode;
                $suffix = 1;

                while (PayrollEmployee::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('employee_code', $generatedCode)
                    ->where('id', '<>', $employee->getKey())
                    ->exists()) {
                    $generatedCode = $baseGeneratedCode.'-'.$suffix;
                    $suffix++;
                }

                $employee->forceFill(['employee_code' => $generatedCode])->save();
            }

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.employee.created',
                (int) $employee->getKey(),
                [
                    'employee_code' => $employee->employee_code,
                    'branch_id' => $branchId,
                    'cost_center_id' => $costCenterId,
                    'has_national_id' => $nationalId !== '',
                ],
            );

            return $employee;
        });
    }
}
