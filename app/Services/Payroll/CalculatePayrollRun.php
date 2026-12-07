<?php

namespace App\Services\Payroll;

use App\Models\PayrollComponent;
use App\Models\PayrollContract;
use App\Models\PayrollEmployee;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

final class CalculatePayrollRun
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly ResolveActivePayrollRules $rulesResolver,
        private readonly CalculatePayrollAmounts $calculator,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * Calculate a complete run from active contracts and explicit variable pay inputs.
     * Contracts crossing the period boundary are rejected until proration is configured.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws JsonException
     */
    public function execute(Workspace $workspace, User $actor, int $runId, array $data = []): PayrollRun
    {
        $validated = Validator::make($data, [
            'employee_inputs' => ['sometimes', 'array', 'max:500'],
            'employee_inputs.*.employee_id' => ['required', 'integer', 'min:1'],
            'employee_inputs.*.earnings' => ['sometimes', 'array', 'max:100'],
            'employee_inputs.*.deductions' => ['sometimes', 'array', 'max:100'],
            'employee_inputs.*.taxable_income_ytd' => ['sometimes', 'nullable', 'string', 'regex:/^(0|[1-9][0-9]{0,15})(\.[0-9]{1,4})?$/'],
            'employee_inputs.*.tax_paid_ytd' => ['sometimes', 'nullable', 'string', 'regex:/^(0|[1-9][0-9]{0,15})(\.[0-9]{1,4})?$/'],
        ])->validate();

        $inputRows = $validated['employee_inputs'] ?? [];
        if (! is_array($inputRows) || ! array_is_list($inputRows)) {
            throw ValidationException::withMessages([
                'employee_inputs' => 'ورودی پرسنل باید یک فهرست معتبر باشد.',
            ]);
        }

        $inputsByEmployee = [];
        foreach ($inputRows as $row) {
            $employeeId = (int) $row['employee_id'];
            if (isset($inputsByEmployee[$employeeId])) {
                throw ValidationException::withMessages([
                    'employee_inputs' => 'برای هر پرسنل فقط یک مجموعه ورودی مجاز است.',
                ]);
            }

            $inputsByEmployee[$employeeId] = [
                'earnings' => $row['earnings'] ?? [],
                'deductions' => $row['deductions'] ?? [],
                'taxable_income_ytd' => $row['taxable_income_ytd'] ?? null,
                'tax_paid_ytd' => $row['tax_paid_ytd'] ?? null,
            ];
        }
        ksort($inputsByEmployee);

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $workspace,
            $actor,
            $runId,
            $inputsByEmployee,
            $tenant,
        ): PayrollRun {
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

            $period = PayrollPeriod::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($run->period_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($period->status !== 'draft') {
                throw ValidationException::withMessages([
                    'period_id' => 'محاسبه فقط در دوره حقوق پیش‌نویس مجاز است.',
                ]);
            }

            $utc = new \DateTimeZone('UTC');
            $periodStart = new \DateTimeImmutable($period->starts_on->toDateString(), $utc);
            $periodEnd = new \DateTimeImmutable($period->ends_on->toDateString(), $utc);
            $periodDays = (int) $periodStart->diff($periodEnd)->days + 1;
            if ($period->pay_frequency === 'monthly' && ($periodDays < 28 || $periodDays > 31)) {
                throw ValidationException::withMessages([
                    'period_id' => 'دوره ماهانه باید بین ۲۸ تا ۳۱ روز باشد؛ دوره ناقص یا چندماهه بدون سیاست تسهیم تأییدشده قابل محاسبه نیست.',
                ]);
            }

            if ($period->pay_frequency === 'weekly' && $periodDays !== 7) {
                throw ValidationException::withMessages([
                    'period_id' => 'دوره هفتگی باید دقیقاً هفت روز تقویمی داشته باشد.',
                ]);
            }

            if ($run->status !== 'draft' && $run->status !== 'calculated') {
                throw ValidationException::withMessages([
                    'run' => 'وضعیت فعلی اجرای حقوق اجازه محاسبه مجدد نمی‌دهد.',
                ]);
            }

            $rulesAtStart = $this->rulesResolver->execute(
                $lockedWorkspace,
                $actor,
                $period->starts_on->toDateString(),
                $branchId,
            );
            $rulesAtEnd = $this->rulesResolver->execute(
                $lockedWorkspace,
                $actor,
                $period->ends_on->toDateString(),
                $branchId,
            );

            if ($rulesAtStart['tax_rule_set']->getKey() !== $rulesAtEnd['tax_rule_set']->getKey()
                || $rulesAtStart['insurance_rule_set']->getKey() !== $rulesAtEnd['insurance_rule_set']->getKey()) {
                throw ValidationException::withMessages([
                    'rules' => 'در بازه دوره، نسخه قواعد مالیات یا بیمه تغییر می‌کند؛ دوره را به بازه‌های معتبر جداگانه تقسیم کنید.',
                ]);
            }

            $calculationHash = hash('sha256', json_encode([
                'run_id' => (int) $run->getKey(),
                'period_id' => (int) $period->getKey(),
                'branch_id' => $branchId,
                'currency' => $run->currency,
                'tax_rule_set_id' => (int) $rulesAtStart['tax_rule_set']->getKey(),
                'insurance_rule_set_id' => (int) $rulesAtStart['insurance_rule_set']->getKey(),
                'employee_inputs' => $inputsByEmployee,
            ], JSON_THROW_ON_ERROR));

            if ($run->status === 'calculated') {
                if (hash_equals((string) $run->calculation_hash, $calculationHash)) {
                    return $run->refresh();
                }

                throw ValidationException::withMessages([
                    'run' => 'این اجرا قبلاً با ورودی متفاوت محاسبه شده است؛ برای اصلاح، اجرای بازنگری‌شده جدید بسازید.',
                ]);
            }

            $employeesQuery = PayrollEmployee::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('employment_status', ['active', 'termination_scheduled', 'terminated'])
                ->whereDate('hired_at', '<=', $period->ends_on->toDateString())
                ->where(function ($query) use ($period): void {
                    $query->whereNull('terminated_at')
                        ->orWhereDate('terminated_at', '>=', $period->starts_on->toDateString());
                })
                ->orderBy('id')
                ->lockForUpdate();

            if ($branchId !== null) {
                $employeesQuery->where('branch_id', $branchId);
            }

            $employees = $employeesQuery->get();
            if ($employees->isEmpty()) {
                throw ValidationException::withMessages([
                    'employee_inputs' => 'برای این اجرا هیچ پرسنل فعال واجد شرایطی پیدا نشد.',
                ]);
            }

            $employeeIds = $employees->modelKeys();
            $unknownInputIds = array_diff(array_keys($inputsByEmployee), $employeeIds);
            if ($unknownInputIds !== []) {
                throw ValidationException::withMessages([
                    'employee_inputs' => 'یکی از شناسه‌های پرسنل خارج از محدوده همین اجرا یا فضای کاری است.',
                ]);
            }

            $unresolvedTimeEntries = DB::table('payroll_time_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('period_id', $period->getKey())
                ->whereIn('employee_id', $employeeIds)
                ->whereBetween('entry_date', [
                    $period->starts_on->toDateString(),
                    $period->ends_on->toDateString(),
                ])
                ->whereNotIn('status', ['approved', 'rejected'])
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
                ->exists();

            if ($unresolvedTimeEntries) {
                throw ValidationException::withMessages([
                    'time_entries' => 'تا تعیین تکلیف همه ورودی‌های کارکرد در انتظار بررسی، محاسبه حقوق مجاز نیست؛ ابتدا ورودی‌ها را تأیید یا با ذکر دلیل رد کنید.',
                ]);
            }

            $contracts = PayrollContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('employee_id', $employeeIds)
                ->where('status', 'active')
                ->whereDate('starts_on', '<=', $period->starts_on->toDateString())
                ->where(function ($query) use ($period): void {
                    $query->whereNull('ends_on')
                        ->orWhereDate('ends_on', '>=', $period->ends_on->toDateString());
                })
                ->orderBy('employee_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->groupBy('employee_id');

            $approvedTimeEntries = DB::table('payroll_time_entries as entries')
                ->join('payroll_employees as employees', function ($join): void {
                    $join->on('employees.id', '=', 'entries.employee_id')
                        ->on('employees.tenant_id', '=', 'entries.tenant_id')
                        ->on('employees.workspace_id', '=', 'entries.workspace_id');
                })
                ->where('entries.tenant_id', $tenant->getKey())
                ->where('entries.workspace_id', $lockedWorkspace->getKey())
                ->where('entries.period_id', $period->getKey())
                ->whereIn('entries.employee_id', $employeeIds)
                ->where('entries.status', 'approved')
                ->whereBetween('entries.entry_date', [
                    $period->starts_on->toDateString(),
                    $period->ends_on->toDateString(),
                ])
                ->when($branchId !== null, fn ($query) => $query->where('entries.branch_id', $branchId))
                ->orderBy('entries.employee_id')
                ->orderBy('entries.entry_date')
                ->orderBy('entries.id')
                ->lockForUpdate()
                ->get([
                    'entries.id',
                    'entries.employee_id',
                    'entries.branch_id',
                    'entries.entry_type',
                    'entries.entry_date',
                    'entries.minutes',
                    'entries.leave_type',
                    'entries.is_paid',
                    'employees.hired_at as employee_hired_at',
                ]);

            $timeSummaries = [];
            foreach ($approvedTimeEntries as $entry) {
                if ((string) $entry->entry_date < (string) $entry->employee_hired_at) {
                    throw ValidationException::withMessages([
                        'time_entries' => 'یک ورودی کارکرد پیش از تاریخ شروع همکاری پرسنل ثبت شده است؛ محاسبه برای حفظ صحت حقوق متوقف شد.',
                    ]);
                }

                $employeeId = (int) $entry->employee_id;
                $timeSummaries[$employeeId] ??= [
                    'attendance_minutes' => 0,
                    'attendance_days' => 0,
                    'attendance_dates' => [],
                    'absence_minutes' => 0,
                    'paid_leave_minutes' => 0,
                    'unpaid_leave_minutes' => 0,
                    'overtime_minutes' => 0,
                    'approved_entry_count' => 0,
                    'entries' => [],
                ];

                $minutes = (int) $entry->minutes;
                if ($entry->entry_type === 'attendance') {
                    $timeSummaries[$employeeId]['attendance_minutes'] += $minutes;
                    $attendanceDate = (string) $entry->entry_date;

                    if (! isset($timeSummaries[$employeeId]['attendance_dates'][$attendanceDate])) {
                        $timeSummaries[$employeeId]['attendance_dates'][$attendanceDate] = true;
                        $timeSummaries[$employeeId]['attendance_days']++;
                    }
                } elseif ($entry->entry_type === 'absence') {
                    $timeSummaries[$employeeId]['absence_minutes'] += $minutes;
                } elseif ($entry->entry_type === 'overtime') {
                    $timeSummaries[$employeeId]['overtime_minutes'] += $minutes;
                } elseif ($entry->entry_type === 'leave' && (bool) $entry->is_paid) {
                    $timeSummaries[$employeeId]['paid_leave_minutes'] += $minutes;
                } elseif ($entry->entry_type === 'leave') {
                    $timeSummaries[$employeeId]['unpaid_leave_minutes'] += $minutes;
                }

                $timeSummaries[$employeeId]['approved_entry_count']++;
                $timeSummaries[$employeeId]['entries'][] = [
                    'id' => (int) $entry->id,
                    'branch_id' => $entry->branch_id === null ? null : (int) $entry->branch_id,
                    'type' => (string) $entry->entry_type,
                    'date' => (string) $entry->entry_date,
                    'minutes' => $minutes,
                    'leave_type' => $entry->leave_type,
                    'is_paid' => $entry->is_paid === null ? null : (bool) $entry->is_paid,
                ];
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

            $currency = $this->currencyPolicy->assertCurrency((string) $run->currency);
            $isBaseCurrency = $currency === strtoupper((string) $organization->currency);
            $precision = $isBaseCurrency
                ? (int) $organization->currency_precision
                : $this->currencyPolicy->precision($currency);
            $roundingMode = $isBaseCurrency
                ? (string) $organization->rounding_mode
                : 'half_up';

            $totals = [
                'gross_total' => '0.0000',
                'deduction_total' => '0.0000',
                'tax_total' => '0.0000',
                'employee_insurance_total' => '0.0000',
                'employer_insurance_total' => '0.0000',
                'net_total' => '0.0000',
            ];

            foreach ($employees as $employee) {
                $employeeContracts = $contracts->get($employee->getKey(), collect());
                if ($employeeContracts->count() !== 1) {
                    throw ValidationException::withMessages([
                        'employee_inputs' => $employeeContracts->isEmpty()
                            ? 'برای یکی از پرسنل در تمام بازه دوره قرارداد فعال معتبر وجود ندارد.'
                            : 'برای یکی از پرسنل بیش از یک قرارداد فعال در بازه دوره پیدا شد.',
                    ]);
                }

                /** @var PayrollContract $contract */
                $contract = $employeeContracts->first();
                if ($contract->pay_frequency !== $period->pay_frequency
                    || ! in_array($period->pay_frequency, ['monthly', 'hourly', 'daily', 'weekly'], true)) {
                    throw ValidationException::withMessages([
                        'pay_frequency' => 'دوره پرداخت اجرای حقوق باید با قرارداد یکسان باشد و فقط یکی از حالت‌های ماهانه، ساعتی، روزانه یا هفتگی انتخاب شود.',
                    ]);
                }

                if ($contract->pay_frequency === 'daily') {
                    throw ValidationException::withMessages([
                        'pay_frequency' => 'محاسبه قرارداد روزانه تا تعریف سیاست تأییدشده برای حداقل مدت حضور روزانه، نیم‌روز و کسر کار غیبت غیرفعال است؛ هیچ روزی صرفاً با ثبت یک دقیقه حضور، روز کامل محاسبه نمی‌شود.',
                    ]);
                }

                if (strtoupper((string) $contract->currency) !== $currency) {
                    throw ValidationException::withMessages([
                        'currency' => 'ارز قرارداد تمام پرسنل باید با ارز اجرای حقوق یکسان باشد.',
                    ]);
                }

                $hiredOn = $employee->hired_at?->toDateString();
                if (in_array($contract->pay_frequency, ['monthly', 'weekly'], true)
                    && $hiredOn !== null
                    && $hiredOn > $period->starts_on->toDateString()) {
                    throw ValidationException::withMessages([
                        'hired_at' => 'استخدام در میانه دوره ماهانه یا هفتگی است. تا تأیید سیاست رسمی تسهیم حقوق دوره ناقص، محاسبه متوقف می‌شود.',
                    ]);
                }

                $employeeInput = $inputsByEmployee[$employee->getKey()] ?? [
                    'earnings' => [],
                    'deductions' => [],
                    'taxable_income_ytd' => null,
                    'tax_paid_ytd' => null,
                ];

                $employeeInput['earnings'] = $this->resolveComponentLines(
                    $employeeInput['earnings'],
                    'earning',
                    $tenant->getKey(),
                    $lockedWorkspace->getKey(),
                    $employee->branch_id === null ? null : (int) $employee->branch_id,
                );
                $employeeInput['deductions'] = $this->resolveComponentLines(
                    $employeeInput['deductions'],
                    'deduction',
                    $tenant->getKey(),
                    $lockedWorkspace->getKey(),
                    $employee->branch_id === null ? null : (int) $employee->branch_id,
                );

                $baseSalaryAmount = (string) $contract->base_salary;
                $timeSummary = $timeSummaries[$employee->getKey()] ?? [
                    'attendance_minutes' => 0,
                    'attendance_days' => 0,
                    'absence_minutes' => 0,
                    'paid_leave_minutes' => 0,
                    'unpaid_leave_minutes' => 0,
                    'overtime_minutes' => 0,
                    'approved_entry_count' => 0,
                    'entries' => [],
                ];

                if ($timeSummary['absence_minutes'] > 0
                    || $timeSummary['paid_leave_minutes'] > 0
                    || $timeSummary['unpaid_leave_minutes'] > 0
                    || $timeSummary['overtime_minutes'] > 0) {
                    throw ValidationException::withMessages([
                        'time_entries' => 'این دوره دارای مرخصی، غیبت یا اضافه‌کاری تأییدشده است. تا ثبت و فعال‌سازی سیاست نسخه‌دار و تأییدشده محاسبه این موارد، محاسبه حقوق برای همه دوره‌های پرداخت متوقف می‌شود.',
                    ]);
                }

                if ($contract->pay_frequency === 'hourly') {
                    if ($timeSummary['attendance_minutes'] < 1) {
                        throw ValidationException::withMessages([
                            'time_entries' => 'برای محاسبه قرارداد ساعتی، حضور تأییدشده در بازه دوره الزامی است.',
                        ]);
                    }

                    if ($timeSummary['paid_leave_minutes'] > 0
                        || $timeSummary['unpaid_leave_minutes'] > 0
                        || $timeSummary['overtime_minutes'] > 0) {
                        throw ValidationException::withMessages([
                            'time_entries' => 'این دوره دارای مرخصی یا اضافه‌کاری است. تا زمان تأیید سیاست قراردادی/قانونی مربوط، محاسبه ساعتی از این موارد عبور نمی‌کند.',
                        ]);
                    }

                    $baseSalaryAmount = $this->currencyPolicy->normalize(
                        Decimal::divideByInteger(
                            Decimal::multiply(
                                (string) $contract->base_salary,
                                (string) $timeSummary['attendance_minutes'],
                            ),
                            60,
                        ),
                        $precision,
                        $roundingMode,
                    );
                } elseif ($contract->pay_frequency === 'daily') {
                    if ($timeSummary['attendance_days'] < 1) {
                        throw ValidationException::withMessages([
                            'time_entries' => 'برای قرارداد روزانه، حداقل یک روز حضور تأییدشده در بازه دوره لازم است.',
                        ]);
                    }

                    if ($timeSummary['paid_leave_minutes'] > 0
                        || $timeSummary['unpaid_leave_minutes'] > 0
                        || $timeSummary['overtime_minutes'] > 0) {
                        throw ValidationException::withMessages([
                            'time_entries' => 'این دوره دارای مرخصی یا اضافه‌کاری است. تا تأیید سیاست قانونی و قراردادی، محاسبه روزانه از این موارد عبور نمی‌کند.',
                        ]);
                    }

                    $baseSalaryAmount = $this->currencyPolicy->normalize(
                        Decimal::multiply(
                            (string) $contract->base_salary,
                            (string) $timeSummary['attendance_days'],
                        ),
                        $precision,
                        $roundingMode,
                    );
                } elseif ($contract->pay_frequency === 'weekly') {
                    if ($periodDays !== 7) {
                        throw ValidationException::withMessages([
                            'period' => 'دوره هفتگی باید دقیقاً هفت روز تقویمی باشد؛ تسهیم دوره ناقص تا تعریف سیاست معتبر غیرفعال است.',
                        ]);
                    }

                    if ($timeSummary['paid_leave_minutes'] > 0
                        || $timeSummary['unpaid_leave_minutes'] > 0
                        || $timeSummary['overtime_minutes'] > 0) {
                        throw ValidationException::withMessages([
                            'time_entries' => 'این دوره دارای مرخصی یا اضافه‌کاری است. تا تأیید سیاست قانونی و قراردادی، محاسبه هفتگی از این موارد عبور نمی‌کند.',
                        ]);
                    }

                    // Weekly base_salary is a fixed rate for one complete
                    // seven-calendar-day period; no partial-week proration.
                    $baseSalaryAmount = $this->currencyPolicy->normalize(
                        (string) $contract->base_salary,
                        $precision,
                        $roundingMode,
                    );
                }

                $calculationInput = [
                    'currency' => $currency,
                    'precision' => $precision,
                    'rounding_mode' => $roundingMode,
                    'base_salary' => $baseSalaryAmount,
                    'earnings' => $employeeInput['earnings'],
                    'deductions' => $employeeInput['deductions'],
                    'tax_rules' => $rulesAtStart['tax_rules'],
                    'insurance_rules' => $rulesAtStart['insurance_rules'],
                ];

                if ($employeeInput['taxable_income_ytd'] !== null) {
                    $calculationInput['taxable_income_ytd'] = $employeeInput['taxable_income_ytd'];
                }
                if ($employeeInput['tax_paid_ytd'] !== null) {
                    $calculationInput['tax_paid_ytd'] = $employeeInput['tax_paid_ytd'];
                }

                $calculation = $this->calculator->execute($calculationInput);
                $calculation['lines'][0]['description'] = match ($contract->pay_frequency) {
                    'hourly' => 'حقوق پایه ساعتی',
                    'daily' => 'حقوق پایه روزانه',
                    'weekly' => 'حقوق پایه هفتگی',
                    default => $calculation['lines'][0]['description'],
                };

                $slip = $run->slips()->create([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'employee_id' => $employee->getKey(),
                    'contract_id' => $contract->getKey(),
                    'branch_id' => $employee->branch_id,
                    'cost_center_id' => $contract->cost_center_id ?? $employee->cost_center_id,
                    'currency' => $currency,
                    'gross_amount' => $calculation['gross_total'],
                    'deduction_amount' => $calculation['deduction_total'],
                    'tax_amount' => $calculation['tax_total'],
                    'employee_insurance_amount' => $calculation['employee_insurance_total'],
                    'employer_insurance_amount' => $calculation['employer_insurance_total'],
                    'net_amount' => $calculation['net_total'],
                    'status' => 'draft',
                ]);

                $timeSummary = $timeSummaries[$employee->getKey()] ?? [
                    'attendance_minutes' => 0,
                    'attendance_days' => 0,
                    'absence_minutes' => 0,
                    'paid_leave_minutes' => 0,
                    'unpaid_leave_minutes' => 0,
                    'overtime_minutes' => 0,
                    'approved_entry_count' => 0,
                    'entries' => [],
                ];

                DB::table('payroll_slip_time_summaries')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'slip_id' => $slip->getKey(),
                    'run_id' => $run->getKey(),
                    'employee_id' => $employee->getKey(),
                    'branch_id' => $employee->branch_id,
                    'period_id' => $period->getKey(),
                    'attendance_minutes' => $timeSummary['attendance_minutes'],
                    'attendance_days' => $timeSummary['attendance_days'],
                    'absence_minutes' => $timeSummary['absence_minutes'],
                    'paid_leave_minutes' => $timeSummary['paid_leave_minutes'],
                    'unpaid_leave_minutes' => $timeSummary['unpaid_leave_minutes'],
                    'overtime_minutes' => $timeSummary['overtime_minutes'],
                    'approved_entry_count' => $timeSummary['approved_entry_count'],
                    'snapshot_hash' => hash(
                        'sha256',
                        json_encode($timeSummary['entries'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    ),
                    'period_starts_on' => $period->starts_on->toDateString(),
                    'period_ends_on' => $period->ends_on->toDateString(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $displayOrder = 0;
                foreach ($calculation['lines'] as $line) {
                    $isBaseSalaryLine = (string) $line['component_code'] === 'BASE_SALARY';
                    $baseSalaryQuantity = match ($contract->pay_frequency) {
                        'hourly' => Decimal::divideByInteger((string) $timeSummary['attendance_minutes'], 60),
                        'daily' => (string) $timeSummary['attendance_days'],
                        default => '1.0000',
                    };
                    $baseSalaryUnitRate = in_array($contract->pay_frequency, ['hourly', 'daily', 'weekly'], true)
                        ? (string) $contract->base_salary
                        : (string) $line['amount'];

                    $this->createSlipLine(
                        $slip->getKey(),
                        $tenant->getKey(),
                        $lockedWorkspace->getKey(),
                        (string) $line['component_code'],
                        (string) $line['line_type'],
                        (string) $line['description'],
                        (string) $line['amount'],
                        (bool) $line['is_taxable'],
                        (bool) $line['is_insurable'],
                        false,
                        ++$displayOrder,
                        $isBaseSalaryLine ? $baseSalaryQuantity : '1.0000',
                        $isBaseSalaryLine ? $baseSalaryUnitRate : (string) $line['amount'],
                    );
                }

                foreach ([
                    ['TAX_WITHHELD', 'deduction', 'مالیات حقوق', $calculation['tax_total'], false],
                    ['EMPLOYEE_INSURANCE', 'deduction', 'سهم بیمه کارمند', $calculation['employee_insurance_total'], false],
                    ['EMPLOYER_INSURANCE', 'employer_cost', 'سهم بیمه کارفرما', $calculation['employer_insurance_total'], true],
                ] as [$code, $lineType, $description, $amount, $employerCost]) {
                    if (Decimal::compare((string) $amount, '0') > 0) {
                        $this->createSlipLine(
                            $slip->getKey(),
                            $tenant->getKey(),
                            $lockedWorkspace->getKey(),
                            $code,
                            $lineType,
                            $description,
                            (string) $amount,
                            false,
                            false,
                            $employerCost,
                            ++$displayOrder,
                        );
                    }
                }

                $capturedAt = now();
                $taxRuleSet = $rulesAtStart['tax_rule_set'];
                $insuranceRuleSet = $rulesAtStart['insurance_rule_set'];
                $originalEmployeeInput = $inputsByEmployee[$employee->getKey()] ?? [
                    'earnings' => [],
                    'deductions' => [],
                    'taxable_income_ytd' => null,
                    'tax_paid_ytd' => null,
                ];

                $calculationSnapshot = [
                    'schema' => 'lenya.payroll.calculation.v1',
                    'generated_at' => $capturedAt->toIso8601String(),
                    'scope' => [
                        'tenant_id' => (int) $tenant->getKey(),
                        'workspace_id' => (int) $lockedWorkspace->getKey(),
                        'run_id' => (int) $run->getKey(),
                        'slip_id' => (int) $slip->getKey(),
                        'employee_id' => (int) $employee->getKey(),
                        'contract_id' => (int) $contract->getKey(),
                        'branch_id' => $employee->branch_id === null ? null : (int) $employee->branch_id,
                        'cost_center_id' => $contract->cost_center_id === null ? null : (int) $contract->cost_center_id,
                        'period_id' => (int) $period->getKey(),
                    ],
                    'period' => [
                        'code' => (string) $period->period_code,
                        'starts_on' => $period->starts_on->toDateString(),
                        'ends_on' => $period->ends_on->toDateString(),
                        'pay_frequency' => (string) $period->pay_frequency,
                        'payable_on' => $period->payable_on?->toDateString(),
                    ],
                    'contract' => [
                        'id' => (int) $contract->getKey(),
                        'contract_number' => (string) $contract->contract_number,
                        'employment_type' => (string) $contract->employment_type,
                        'job_title' => (string) $contract->job_title,
                        'department_name' => $contract->department_name,
                        'starts_on' => $contract->starts_on?->toDateString(),
                        'ends_on' => $contract->ends_on?->toDateString(),
                        'pay_frequency' => (string) $contract->pay_frequency,
                        'base_salary' => (string) $contract->base_salary,
                        'weekly_working_hours' => $contract->weekly_working_hours === null
                            ? null
                            : (string) $contract->weekly_working_hours,
                        'currency' => strtoupper((string) $contract->currency),
                        'branch_id' => $contract->branch_id === null ? null : (int) $contract->branch_id,
                        'cost_center_id' => $contract->cost_center_id === null ? null : (int) $contract->cost_center_id,
                    ],
                    'currency_policy' => [
                        'currency' => $currency,
                        'precision' => $precision,
                        'rounding_mode' => $roundingMode,
                        'organization_currency' => strtoupper((string) $organization->currency),
                        'organization_precision' => (int) $organization->currency_precision,
                        'organization_rounding_mode' => (string) $organization->rounding_mode,
                    ],
                    'rules' => [
                        'income_tax' => [
                            'rule_set_id' => (int) $taxRuleSet->getKey(),
                            'version' => (string) $taxRuleSet->version,
                            'effective_from' => $taxRuleSet->effective_from?->toDateString(),
                            'effective_to' => $taxRuleSet->effective_to?->toDateString(),
                            'source_authority' => $taxRuleSet->source_authority,
                            'source_reference' => $taxRuleSet->source_reference,
                            'source_document_date' => $taxRuleSet->source_document_date?->toDateString(),
                            'source_url' => $taxRuleSet->source_url,
                            'reviewed_by' => $taxRuleSet->reviewed_by === null ? null : (int) $taxRuleSet->reviewed_by,
                            'reviewed_at' => $taxRuleSet->reviewed_at?->toIso8601String(),
                            'rules' => $rulesAtStart['tax_rules'],
                        ],
                        'social_insurance' => [
                            'rule_set_id' => (int) $insuranceRuleSet->getKey(),
                            'version' => (string) $insuranceRuleSet->version,
                            'effective_from' => $insuranceRuleSet->effective_from?->toDateString(),
                            'effective_to' => $insuranceRuleSet->effective_to?->toDateString(),
                            'source_authority' => $insuranceRuleSet->source_authority,
                            'source_reference' => $insuranceRuleSet->source_reference,
                            'source_document_date' => $insuranceRuleSet->source_document_date?->toDateString(),
                            'source_url' => $insuranceRuleSet->source_url,
                            'reviewed_by' => $insuranceRuleSet->reviewed_by === null ? null : (int) $insuranceRuleSet->reviewed_by,
                            'reviewed_at' => $insuranceRuleSet->reviewed_at?->toIso8601String(),
                            'rules' => $rulesAtStart['insurance_rules'],
                        ],
                    ],
                    'inputs' => [
                        'submitted' => $originalEmployeeInput,
                        'resolved' => [
                            'base_salary_amount' => $baseSalaryAmount,
                            'earnings' => $employeeInput['earnings'],
                            'deductions' => $employeeInput['deductions'],
                            'taxable_income_ytd' => $employeeInput['taxable_income_ytd'],
                            'tax_paid_ytd' => $employeeInput['tax_paid_ytd'],
                        ],
                    ],
                    'time' => [
                        'attendance_minutes' => (int) $timeSummary['attendance_minutes'],
                        'attendance_days' => (int) $timeSummary['attendance_days'],
                        'absence_minutes' => (int) $timeSummary['absence_minutes'],
                        'paid_leave_minutes' => (int) $timeSummary['paid_leave_minutes'],
                        'unpaid_leave_minutes' => (int) $timeSummary['unpaid_leave_minutes'],
                        'overtime_minutes' => (int) $timeSummary['overtime_minutes'],
                        'approved_entry_count' => (int) $timeSummary['approved_entry_count'],
                        'entries' => $timeSummary['entries'],
                        'entries_hash' => hash(
                            'sha256',
                            json_encode($timeSummary['entries'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        ),
                    ],
                    'result' => [
                        'gross_total' => (string) $calculation['gross_total'],
                        'deduction_total' => (string) $calculation['deduction_total'],
                        'tax_total' => (string) $calculation['tax_total'],
                        'employee_insurance_total' => (string) $calculation['employee_insurance_total'],
                        'employer_insurance_total' => (string) $calculation['employer_insurance_total'],
                        'net_total' => (string) $calculation['net_total'],
                        'taxable_income' => (string) $calculation['taxable_income'],
                        'insurable_income' => (string) $calculation['insurable_income'],
                        'employer_total_cost' => (string) $calculation['employer_total_cost'],
                        'lines' => $calculation['lines'],
                    ],
                ];

                $snapshotJson = json_encode(
                    $calculationSnapshot,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                );

                DB::table('payroll_slip_calculation_snapshots')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'slip_id' => $slip->getKey(),
                    'run_id' => $run->getKey(),
                    'employee_id' => $employee->getKey(),
                    'contract_id' => $contract->getKey(),
                    'branch_id' => $employee->branch_id,
                    'period_id' => $period->getKey(),
                    'snapshot_version' => 'lenya.payroll.calculation.v1',
                    'snapshot_ciphertext' => Crypt::encryptString($snapshotJson),
                    'snapshot_hash' => hash('sha256', $snapshotJson),
                    'captured_at' => $capturedAt,
                    'created_at' => $capturedAt,
                    'updated_at' => $capturedAt,
                ]);

                foreach (array_keys($totals) as $totalKey) {
                    $totals[$totalKey] = Decimal::add($totals[$totalKey], $calculation[$totalKey]);
                }
            }

            $run->forceFill([
                'tax_rule_set_id' => $rulesAtStart['tax_rule_set']->getKey(),
                'insurance_rule_set_id' => $rulesAtStart['insurance_rule_set']->getKey(),
                'employee_count' => $employees->count(),
                'gross_total' => $totals['gross_total'],
                'deduction_total' => $totals['deduction_total'],
                'tax_total' => $totals['tax_total'],
                'employee_insurance_total' => $totals['employee_insurance_total'],
                'employer_insurance_total' => $totals['employer_insurance_total'],
                'net_total' => $totals['net_total'],
                'calculation_hash' => $calculationHash,
                'status' => 'calculated',
            ])->save();

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.run.calculated',
                (int) $run->getKey(),
                [
                    'employee_count' => $employees->count(),
                    'revision' => (int) $run->revision,
                    'currency' => $currency,
                    'tax_rule_version' => (string) $rulesAtStart['tax_rule_set']->version,
                    'insurance_rule_version' => (string) $rulesAtStart['insurance_rule_set']->version,
                ],
            );

            return $run->refresh();
        });
    }

    /**
     * Resolve user-entered variable pay lines against the approved workspace
     * catalogue. Tax and insurance treatment is never trusted from the request.
     *
     * @param  array<mixed>  $lines
     * @return list<array{code: string, description: string, amount: string, is_taxable: bool, is_insurable: bool}>
     */
    private function resolveComponentLines(
        array $lines,
        string $expectedType,
        int|string $tenantId,
        int|string $workspaceId,
        ?int $branchId,
    ): array {
        if (count($lines) > 100) {
            throw ValidationException::withMessages([
                'employee_inputs' => 'تعداد مولفه‌های متغیر حقوق از حد مجاز بیشتر است.',
            ]);
        }

        $resolved = [];
        foreach (array_values($lines) as $index => $line) {
            if (! is_array($line)
                || ! is_string($line['code'] ?? null)
                || ! preg_match('/^[A-Z][A-Z0-9_]{0,47}$/', $line['code'])
                || ! array_key_exists('amount', $line)
                || (! is_string($line['amount']) && ! is_int($line['amount']))) {
                throw ValidationException::withMessages([
                    'employee_inputs' => 'هر مولفه متغیر باید کد معتبر و مبلغ مشخص داشته باشد.',
                ]);
            }

            $component = PayrollComponent::query()
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $line['code'])
                ->where('is_active', true)
                ->where(function ($query) use ($branchId): void {
                    $query->whereNull('branch_id');
                    if ($branchId !== null) {
                        $query->orWhere('branch_id', $branchId);
                    }
                })
                ->lockForUpdate()
                ->first();

            if (! $component || $component->line_type !== $expectedType) {
                throw ValidationException::withMessages([
                    'employee_inputs' => 'مولفه '.$line['code'].' فعال نیست یا از نوع مجاز این بخش نیست.',
                ]);
            }

            $resolved[] = [
                'code' => (string) $component->code,
                'description' => (string) $component->name,
                'amount' => (string) $line['amount'],
                'is_taxable' => (bool) $component->is_taxable,
                'is_insurable' => (bool) $component->is_insurable,
            ];
        }

        return $resolved;
    }

    private function createSlipLine(
        int|string $slipId,
        int|string $tenantId,
        int|string $workspaceId,
        string $code,
        string $lineType,
        string $description,
        string $amount,
        bool $taxable,
        bool $insurable,
        bool $employerCost,
        int $displayOrder,
        string $quantity = '1.0000',
        ?string $unitRate = null,
    ): void {
        DB::table('payroll_slip_lines')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'slip_id' => $slipId,
            'component_code' => $code,
            'line_type' => $lineType,
            'description' => $description,
            'quantity' => $quantity,
            'unit_rate' => $unitRate ?? $amount,
            'amount' => $amount,
            'is_taxable' => $taxable,
            'is_insurable' => $insurable,
            'is_employer_cost' => $employerCost,
            'display_order' => $displayOrder,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
