<?php

namespace App\Services\Payroll;

use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

final class PostPayrollRunToLedger
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly PostFinancialJournalEntry $journal,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * All chart account mappings are explicit, tenant/workspace-local IDs.
     * Each non-tax/non-insurance deduction component must map to its own
     * account so an advance, garnishment or other deduction is not silently
     * posted to an arbitrary liability bucket.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws JsonException
     */
    public function execute(Workspace $workspace, User $actor, int $runId, array $data): PayrollRun
    {
        $validated = Validator::make($data, [
            'chart_accounts' => ['required', 'array'],
            'chart_accounts.payroll_expense' => ['required', 'integer', 'min:1'],
            'chart_accounts.employer_insurance_expense' => ['required', 'integer', 'min:1'],
            'chart_accounts.net_payable' => ['required', 'integer', 'min:1'],
            'chart_accounts.income_tax_payable' => ['required', 'integer', 'min:1'],
            'chart_accounts.employee_insurance_payable' => ['required', 'integer', 'min:1'],
            'chart_accounts.employer_insurance_payable' => ['required', 'integer', 'min:1'],
            'chart_accounts.deduction_accounts' => ['present', 'array', 'max:34'],
            'chart_accounts.deduction_accounts.*' => ['required', 'integer', 'min:1'],
        ])->validate();

        $mapping = $validated['chart_accounts'];
        $deductionAccounts = [];
        foreach ($mapping['deduction_accounts'] as $code => $accountId) {
            if (! is_string($code) || preg_match('/^[A-Za-z0-9._-]{1,48}$/', $code) !== 1) {
                throw ValidationException::withMessages([
                    'chart_accounts.deduction_accounts' => 'کد یکی از اقلام کسور معتبر نیست.',
                ]);
            }

            $deductionAccounts[strtoupper($code)] = (int) $accountId;
        }
        ksort($deductionAccounts);

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $workspace,
            $actor,
            $runId,
            $mapping,
            $deductionAccounts,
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

            if (in_array($run->status, ['posted', 'locked'], true) && $run->journal_entry_id !== null) {
                return $run;
            }

            if ($run->status !== 'approved') {
                throw ValidationException::withMessages([
                    'run' => 'ثبت سند حقوق در دفترکل فقط پس از تأیید اجرا مجاز است.',
                ]);
            }

            $period = PayrollPeriod::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($run->period_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($period->status === 'locked') {
                throw ValidationException::withMessages([
                    'period_id' => 'دوره حقوق قفل شده و امکان ثبت سند جدید ندارد.',
                ]);
            }

            $slipCount = $run->slips()->count();
            if ($slipCount !== (int) $run->employee_count || $slipCount < 1) {
                throw ValidationException::withMessages([
                    'run' => 'تعداد فیش‌های حقوق با تعداد پرسنل اجرای تأییدشده برابر نیست.',
                ]);
            }

            $deductionTotals = [];
            $deductionLines = DB::table('payroll_slip_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('slip_id', $run->slips()->select('id'))
                ->where('line_type', 'deduction')
                ->whereNotIn('component_code', ['TAX_WITHHELD', 'EMPLOYEE_INSURANCE'])
                ->orderBy('component_code')
                ->orderBy('id')
                ->cursor();

            foreach ($deductionLines as $line) {
                $code = strtoupper((string) $line->component_code);
                $deductionTotals[$code] = Decimal::add(
                    $deductionTotals[$code] ?? '0.0000',
                    (string) $line->amount,
                );
            }

            $requiredDeductionCodes = array_keys(array_filter(
                $deductionTotals,
                static fn (string $total): bool => Decimal::compare($total, '0') > 0,
            ));

            $missingMappings = array_values(array_diff($requiredDeductionCodes, array_keys($deductionAccounts)));
            $extraMappings = array_values(array_diff(array_keys($deductionAccounts), $requiredDeductionCodes));
            if ($missingMappings !== [] || $extraMappings !== []) {
                throw ValidationException::withMessages([
                    'chart_accounts.deduction_accounts' => 'برای تمام اقلام کسور دارای مبلغ باید دقیقاً یک حساب دفترکل تعیین شود و نگاشت اضافه پذیرفته نیست.',
                ]);
            }

            $accountIds = collect([
                $mapping['payroll_expense'],
                $mapping['employer_insurance_expense'],
                $mapping['net_payable'],
                $mapping['income_tax_payable'],
                $mapping['employee_insurance_payable'],
                $mapping['employer_insurance_payable'],
                ...array_values($deductionAccounts),
            ])->map(static fn ($id): int => (int) $id)->unique()->values();

            $chartAccounts = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('id', $accountIds)
                ->where('is_active', true)
                ->get(['id', 'account_type', 'normal_side'])
                ->keyBy('id');

            if ($chartAccounts->count() !== $accountIds->count()) {
                throw ValidationException::withMessages([
                    'chart_accounts' => 'همه حساب‌های انتخاب‌شده باید فعال و متعلق به همین فضای کاری باشند.',
                ]);
            }

            $payableControlAccountId = (int) DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('code', '2000')
                ->where('is_active', true)
                ->value('id');

            if ($payableControlAccountId < 1
                || (int) $mapping['net_payable'] !== $payableControlAccountId) {
                throw ValidationException::withMessages([
                    'chart_accounts.net_payable' => 'بدهی خالص فیش باید به حساب کنترل پرداختنی مشترک ۲۰۰۰ متصل باشد تا پرداخت بانکی و چک همان بدهی را تسویه کنند.',
                ]);
            }

            foreach (['payroll_expense', 'employer_insurance_expense'] as $key) {
                $account = $chartAccounts[(int) $mapping[$key]];
                if ($account->account_type !== 'expense' || $account->normal_side !== 'debit') {
                    throw ValidationException::withMessages([
                        'chart_accounts.'.$key => 'حساب هزینه حقوق و بیمه کارفرما باید از نوع هزینه و با ماهیت بدهکار باشد.',
                    ]);
                }
            }

            foreach ([
                'net_payable',
                'income_tax_payable',
                'employee_insurance_payable',
                'employer_insurance_payable',
            ] as $key) {
                $account = $chartAccounts[(int) $mapping[$key]];
                if ($account->account_type !== 'liability' || $account->normal_side !== 'credit') {
                    throw ValidationException::withMessages([
                        'chart_accounts.'.$key => 'حساب پرداختنی حقوق، مالیات و بیمه باید از نوع بدهی و با ماهیت بستانکار باشد.',
                    ]);
                }
            }

            foreach ($deductionAccounts as $code => $accountId) {
                $account = $chartAccounts[$accountId];
                if (! in_array($account->account_type, ['asset', 'liability'], true)) {
                    throw ValidationException::withMessages([
                        'chart_accounts.deduction_accounts.'.$code => 'حساب کسورات باید از نوع دارایی یا بدهی باشد.',
                    ]);
                }
            }

            $lines = [];
            $this->appendLine($lines, (int) $mapping['payroll_expense'], 'debit', (string) $run->gross_total);
            $this->appendLine(
                $lines,
                (int) $mapping['employer_insurance_expense'],
                'debit',
                (string) $run->employer_insurance_total,
            );
            $this->appendLine($lines, (int) $mapping['net_payable'], 'credit', (string) $run->net_total);
            $this->appendLine($lines, (int) $mapping['income_tax_payable'], 'credit', (string) $run->tax_total);
            $this->appendLine(
                $lines,
                (int) $mapping['employee_insurance_payable'],
                'credit',
                (string) $run->employee_insurance_total,
            );
            $this->appendLine(
                $lines,
                (int) $mapping['employer_insurance_payable'],
                'credit',
                (string) $run->employer_insurance_total,
            );

            foreach ($deductionLines as $deductionLine) {
                $code = strtoupper((string) $deductionLine->component_code);
                $this->appendLine(
                    $lines,
                    $deductionAccounts[$code],
                    'credit',
                    (string) $deductionLine->total_amount,
                );
            }

            if (count($lines) < 2 || count($lines) > 40) {
                throw ValidationException::withMessages([
                    'chart_accounts' => 'برای ثبت سند متوازن، تعداد ردیف‌های دفترکل باید بین دو تا چهل باشد.',
                ]);
            }

            $debit = '0.0000';
            $credit = '0.0000';
            foreach ($lines as $line) {
                if ($line['side'] === 'debit') {
                    $debit = Decimal::add($debit, $line['amount']);
                } else {
                    $credit = Decimal::add($credit, $line['amount']);
                }
            }

            if (Decimal::compare($debit, $credit) !== 0 || Decimal::compare($debit, '0') <= 0) {
                throw ValidationException::withMessages([
                    'chart_accounts' => 'نگاشت حساب‌ها یا مبالغ اجرای حقوق متوازن نیست؛ هیچ سندی ثبت نشد.',
                ]);
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['currency']);

            if (! $organization || strtoupper((string) $organization->currency) !== strtoupper((string) $run->currency)) {
                throw ValidationException::withMessages([
                    'currency' => 'ارز اجرای حقوق باید با ارز مبنای سازمان یکسان باشد تا به دفترکل مشترک ثبت شود.',
                ]);
            }

            $payableDate = $period->payable_on?->toDateString() ?? $period->ends_on->toDateString();
            $idempotencyKey = 'payroll-run:'.$run->getKey().':revision:'.$run->revision;

            $entryId = $this->journal->execute($lockedWorkspace, $actor, [
                'currency' => (string) $run->currency,
                'branch_id' => $branchId,
                'occurred_at' => $payableDate,
                'description' => 'سند حقوق و دستمزد دوره '.$period->period_code.' نسخه '.$run->revision,
                'source_type' => 'payroll_run',
                'source_id' => (int) $run->getKey(),
                'idempotency_key' => $idempotencyKey,
                'lines' => $lines,
            ]);

            $run->forceFill([
                'journal_entry_id' => $entryId,
                'status' => 'posted',
            ])->save();

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.run.ledger_posted',
                (int) $run->getKey(),
                [
                    'journal_entry_id' => $entryId,
                    'revision' => (int) $run->revision,
                    'currency' => (string) $run->currency,
                ],
            );

            return $run->refresh();
        });
    }

    /**
     * @param  array<int, array{chart_account_id: int, side: string, amount: string}>  $lines
     */
    private function appendLine(array &$lines, int $accountId, string $side, string $amount): void
    {
        if (Decimal::compare($amount, '0') <= 0) {
            return;
        }

        $lines[] = [
            'chart_account_id' => $accountId,
            'side' => $side,
            'amount' => $amount,
        ];
    }
}
