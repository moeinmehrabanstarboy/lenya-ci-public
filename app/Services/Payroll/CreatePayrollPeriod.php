<?php

namespace App\Services\Payroll;

use App\Models\PayrollPeriod;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class CreatePayrollPeriod
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(Workspace $workspace, User $actor, array $data): PayrollPeriod
    {
        $validated = Validator::make($data, [
            'period_code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'],
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'pay_frequency' => ['sometimes', 'in:monthly,weekly,daily,hourly'],
            'payable_on' => ['nullable', 'date_format:Y-m-d'],
        ])->validate();

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $validated, $tenant): PayrollPeriod {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Payroll periods are workspace-wide controls, not branch-local data.
            $this->authorization->assertBranchAccess(
                $lockedWorkspace,
                $actor,
                'payroll.manage',
                null,
                true,
            );

            $periodCode = strtoupper(trim($validated['period_code']));
            $payFrequency = $validated['pay_frequency'] ?? 'monthly';
            $utc = new \DateTimeZone('UTC');
            $periodStart = new \DateTimeImmutable($validated['starts_on'], $utc);
            $periodEnd = new \DateTimeImmutable($validated['ends_on'], $utc);
            $periodDays = (int) $periodStart->diff($periodEnd)->days + 1;

            if ($payFrequency === 'monthly' && ($periodDays < 28 || $periodDays > 31)) {
                throw ValidationException::withMessages([
                    'ends_on' => 'دوره ماهانه باید بین ۲۸ تا ۳۱ روز تقویمی باشد؛ تسهیم دوره ناقص یا چندماهه تا تعریف سیاست تأییدشده مجاز نیست.',
                ]);
            }

            if ($payFrequency === 'weekly' && $periodDays !== 7) {
                throw ValidationException::withMessages([
                    'ends_on' => 'دوره هفتگی باید دقیقاً هفت روز تقویمی داشته باشد.',
                ]);
            }

            if (PayrollPeriod::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('period_code', $periodCode)
                ->exists()) {
                throw ValidationException::withMessages([
                    'period_code' => 'شناسه دوره حقوق در این فضای کاری قبلاً ثبت شده است.',
                ]);
            }

            $overlap = PayrollPeriod::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereDate('starts_on', '<=', $validated['ends_on'])
                ->whereDate('ends_on', '>=', $validated['starts_on'])
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'starts_on' => 'بازه دوره حقوق با یک دوره ثبت‌شده دیگر هم‌پوشانی دارد.',
                ]);
            }

            $period = PayrollPeriod::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'period_code' => $periodCode,
                'title' => trim($validated['title']),
                'starts_on' => $validated['starts_on'],
                'ends_on' => $validated['ends_on'],
                'pay_frequency' => $payFrequency,
                'payable_on' => $validated['payable_on'] ?? null,
                'status' => 'draft',
                'created_by' => $actor->getKey(),
            ]);

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.period.created',
                (int) $period->getKey(),
                [
                    'period_code' => $periodCode,
                    'starts_on' => $validated['starts_on'],
                    'ends_on' => $validated['ends_on'],
                    'has_payable_date' => isset($validated['payable_on']),
                ],
            );

            return $period;
        });
    }
}
