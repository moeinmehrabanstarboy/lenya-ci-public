<?php

namespace App\Services\Payroll;

use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

final class CreatePayrollRun
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @throws JsonException
     */
    public function execute(Workspace $workspace, User $actor, array $data): PayrollRun
    {
        $validated = Validator::make($data, [
            'period_id' => ['required', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ])->validate();

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $validated, $tenant): PayrollRun {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $period = PayrollPeriod::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey((int) $validated['period_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;

            $this->authorization->assertBranchAccess(
                $lockedWorkspace,
                $actor,
                'payroll.manage',
                $branchId,
                true,
            );

            $currency = $this->currencyPolicy->assertCurrency((string) $validated['currency']);
            $runScopeKey = $branchId === null
                ? 'workspace:'.$currency
                : 'branch:'.$branchId.':'.$currency;

            $payloadHash = hash('sha256', json_encode([
                'period_id' => (int) $period->getKey(),
                'branch_id' => $branchId,
                'currency' => $currency,
                'run_scope_key' => $runScopeKey,
            ], JSON_THROW_ON_ERROR));

            $idempotencyKey = trim($validated['idempotency_key']);
            $existing = PayrollRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (hash_equals((string) $existing->idempotency_hash, $payloadHash)) {
                    return $existing;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'این کلید قبلاً برای یک اجرای حقوق با ورودی متفاوت استفاده شده است.',
                ]);
            }

            if ($period->status !== 'draft') {
                throw ValidationException::withMessages([
                    'period_id' => 'فقط برای دوره پیش‌نویس می‌توان اجرای حقوق جدید ساخت.',
                ]);
            }

            // A workspace-wide run includes employees from every branch.
            // It must never coexist with branch-level runs for the same
            // period and currency, otherwise those employees could be paid twice.
            $conflictingScopeExists = PayrollRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('period_id', $period->getKey())
                ->where('currency', $currency)
                ->where(function ($query) use ($branchId): void {
                    if ($branchId === null) {
                        $query->whereNotNull('branch_id');

                        return;
                    }

                    $query->whereNull('branch_id');
                })
                ->lockForUpdate()
                ->exists();

            if ($conflictingScopeExists) {
                throw ValidationException::withMessages([
                    'branch_id' => $branchId === null
                        ? 'برای این دوره و ارز اجرای شعبه‌ای ثبت شده است؛ اجرای کل فضای کاری با آن قابل ترکیب نیست.'
                        : 'برای این دوره و ارز اجرای کل فضای کاری ثبت شده است؛ اجرای شعبه‌ای با آن قابل ترکیب نیست.',
                ]);
            }

            $revision = (int) PayrollRun::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('period_id', $period->getKey())
                ->where('run_scope_key', $runScopeKey)
                ->max('revision') + 1;

            $run = PayrollRun::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'period_id' => $period->getKey(),
                'branch_id' => $branchId,
                'run_scope_key' => $runScopeKey,
                'revision' => $revision,
                'status' => 'draft',
                'currency' => $currency,
                'employee_count' => 0,
                'gross_total' => '0.0000',
                'deduction_total' => '0.0000',
                'tax_total' => '0.0000',
                'employee_insurance_total' => '0.0000',
                'employer_insurance_total' => '0.0000',
                'net_total' => '0.0000',
                'idempotency_key' => $idempotencyKey,
                'idempotency_hash' => $payloadHash,
                'generated_by' => $actor->getKey(),
            ]);

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.run.created',
                (int) $run->getKey(),
                [
                    'period_id' => (int) $period->getKey(),
                    'branch_id' => $branchId,
                    'revision' => $revision,
                    'currency' => $currency,
                ],
            );

            return $run;
        });
    }
}
