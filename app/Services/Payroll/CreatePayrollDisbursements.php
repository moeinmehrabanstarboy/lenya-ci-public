<?php

namespace App\Services\Payroll;

use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreatePayrollDisbursements
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * Create one shared financial payable for each immutable payslip. The
     * existing payroll accrual journal remains the source of the liability;
     * this service never posts a second journal or duplicates the accrual.
     *
     * @param  Collection<int, PayrollRun>  $runs
     */
    public function execute(
        Workspace $workspace,
        User $actor,
        PayrollPeriod $period,
        Collection $runs,
    ): int {
        $tenant = $this->currentTenant->require();
        $runIds = $runs->modelKeys();

        if ($runIds === []) {
            throw ValidationException::withMessages([
                'period' => 'برای ایجاد پرداختنی حقوق، اجرای ثبت‌شده‌ای در دوره وجود ندارد.',
            ]);
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency', 'timezone']);

        if (! $organization) {
            throw ValidationException::withMessages([
                'workspace' => 'تنظیمات مالی سازمان برای ایجاد پرداختنی حقوق پیدا نشد.',
            ]);
        }

        $slips = DB::table('payroll_slips')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('run_id', $runIds)
            ->orderBy('run_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get([
                'id',
                'run_id',
                'employee_id',
                'branch_id',
                'currency',
                'net_amount',
            ]);

        $expectedSlipCount = (int) $runs->sum('employee_count');
        if ($slips->isEmpty() || $slips->count() !== $expectedSlipCount) {
            throw ValidationException::withMessages([
                'period' => 'تعداد فیش‌های حقوق با تعداد پرسنل اجراهای دوره یکسان نیست؛ پرداختنی حقوق ساخته نشد.',
            ]);
        }

        // Aggregate money in PHP using the integer-backed Decimal helper.
        // SQL SUM over DECIMAL-like SQLite values coerces them to floating point
        // (for example 0.1 + 0.2 can become 0.30000000000000004).
        $netCorrectionDeltas = [];
        $postedCorrectionLines = DB::table('payroll_run_correction_lines as lines')
            ->join('payroll_run_corrections as corrections', function ($join): void {
                $join->on('corrections.id', '=', 'lines.correction_id')
                    ->on('corrections.tenant_id', '=', 'lines.tenant_id')
                    ->on('corrections.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('corrections.tenant_id', $tenant->getKey())
            ->where('corrections.workspace_id', $workspace->getKey())
            ->whereIn('corrections.original_run_id', $runIds)
            ->where('corrections.status', 'posted')
            ->orderBy('lines.id')
            ->get(['lines.original_slip_id', 'lines.correction_type', 'lines.amount_delta']);

        foreach ($postedCorrectionLines as $line) {
            $amount = (string) $line->amount_delta;
            $netImpact = match ((string) $line->correction_type) {
                'earning' => $amount,
                'deduction', 'tax', 'insurance' => Decimal::multiply($amount, '-1'),
                default => '0.0000',
            };
            $slipId = (int) $line->original_slip_id;
            $netCorrectionDeltas[$slipId] = Decimal::add(
                $netCorrectionDeltas[$slipId] ?? '0.0000',
                $netImpact,
            );
        }

        $latestCorrectionEntries = [];
        DB::table('payroll_run_corrections')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('original_run_id', $runIds)
            ->where('status', 'posted')
            ->orderBy('id')
            ->get(['original_run_id', 'journal_entry_id'])
            ->each(function (object $correction) use (&$latestCorrectionEntries): void {
                if ($correction->journal_entry_id === null) {
                    throw ValidationException::withMessages([
                        'period' => 'یکی از اصلاحیه‌های حقوق فاقد سند جایگزین دفترکل است.',
                    ]);
                }

                $latestCorrectionEntries[(int) $correction->original_run_id] = (int) $correction->journal_entry_id;
            });

        $runsById = $runs->keyBy('id');
        $slipsByRun = $slips->groupBy('run_id');
        $createdCount = 0;

        foreach ($runsById as $runId => $run) {
            if ($run->status !== 'posted' || $run->journal_entry_id === null) {
                throw ValidationException::withMessages([
                    'period' => 'تمام اجراهای حقوق باید پیش از ایجاد پرداختنی در دفترکل ثبت شده باشند.',
                ]);
            }

            if (strtoupper((string) $run->currency) !== strtoupper((string) $organization->currency)) {
                throw ValidationException::withMessages([
                    'currency' => 'پرداخت حقوق فقط با ارز مبنای سازمان قابل اتصال به دفترکل و حساب بانکی است.',
                ]);
            }

            $effectiveJournalId = $latestCorrectionEntries[(int) $runId] ?? (int) $run->journal_entry_id;
            $journal = DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $effectiveJournalId)
                ->where('type', 'journal')
                ->first(['id', 'branch_id', 'currency']);

            if (! $journal
                || strtoupper((string) $journal->currency) !== strtoupper((string) $run->currency)
                || (int) ($journal->branch_id ?? 0) !== (int) ($run->branch_id ?? 0)) {
                throw ValidationException::withMessages([
                    'journal_entry_id' => 'سند مؤثر حقوق با اجرا، شعبه یا ارز آن سازگار نیست.',
                ]);
            }

            $runSlips = $slipsByRun->get($runId, collect());
            if ($runSlips->count() !== (int) $run->employee_count) {
                throw ValidationException::withMessages([
                    'period' => 'فهرست فیش‌های حقوق یک اجرا کامل نیست.',
                ]);
            }

            $runNetTotal = '0.0000';
            $preparedSlips = [];
            foreach ($runSlips as $slip) {
                if (strtoupper((string) $slip->currency) !== strtoupper((string) $run->currency)) {
                    throw ValidationException::withMessages([
                        'currency' => 'ارز یکی از فیش‌ها با ارز اجرای حقوق یکسان نیست.',
                    ]);
                }

                $delta = (string) ($netCorrectionDeltas->get($slip->id)?->net_delta ?? '0.0000');
                $netAmount = Decimal::add((string) $slip->net_amount, $delta);
                if (Decimal::compare($netAmount, '0') < 0) {
                    throw ValidationException::withMessages([
                        'payroll_slip' => 'اصلاحیه ثبت‌شده باعث منفی‌شدن خالص یکی از فیش‌ها شده است.',
                    ]);
                }

                $runNetTotal = Decimal::add($runNetTotal, $netAmount);
                $preparedSlips[] = [
                    'id' => (int) $slip->id,
                    'employee_id' => (int) $slip->employee_id,
                    'branch_id' => $slip->branch_id === null ? null : (int) $slip->branch_id,
                    'currency' => strtoupper((string) $slip->currency),
                    'net_amount' => $netAmount,
                ];
            }

            $controlCredits = DB::table('ledger_lines as lines')
                ->join('financial_chart_accounts as accounts', function ($join): void {
                    $join->on('accounts.id', '=', 'lines.chart_account_id')
                        ->on('accounts.tenant_id', '=', 'lines.tenant_id')
                        ->on('accounts.workspace_id', '=', 'lines.workspace_id');
                })
                ->where('lines.tenant_id', $tenant->getKey())
                ->where('lines.workspace_id', $workspace->getKey())
                ->where('lines.ledger_entry_id', $effectiveJournalId)
                ->where('accounts.code', '2000')
                ->where('lines.side', 'credit')
                ->orderBy('lines.id')
                ->get(['lines.amount']);

            $controlCreditTotal = '0.0000';
            foreach ($controlCredits as $line) {
                $controlCreditTotal = Decimal::add($controlCreditTotal, (string) $line->amount);
            }

            if (Decimal::compare($controlCreditTotal, $runNetTotal) !== 0) {
                throw ValidationException::withMessages([
                    'journal_entry_id' => 'مانده بستانکار حساب کنترل پرداختنی ۲۰۰۰ با خالص فیش‌های اجرا برابر نیست؛ پرداختنی حقوق ساخته نشد.',
                ]);
            }

            foreach ($preparedSlips as $slip) {
                $dueDate = $period->payable_on?->toDateString() ?? $period->ends_on->toDateString();
                $documentNumber = 'SAL-'.$runId.'-'.$slip['id'];
                $idempotencyKey = 'payroll-slip-payable:'.$slip['id'];
                $status = Decimal::compare($slip['net_amount'], '0') > 0 ? 'open' : 'cancelled';
                $payloadHash = hash('sha256', json_encode([
                    'payroll_slip_id' => $slip['id'],
                    'run_id' => (int) $runId,
                    'employee_id' => $slip['employee_id'],
                    'branch_id' => $slip['branch_id'],
                    'journal_entry_id' => $effectiveJournalId,
                    'currency' => $slip['currency'],
                    'net_amount' => $slip['net_amount'],
                    'due_date' => $dueDate,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

                $existing = DB::table('financial_payables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('payroll_slip_id', $slip['id'])
                    ->lockForUpdate()
                    ->first(['id', 'payload_hash']);

                if ($existing) {
                    if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                        throw ValidationException::withMessages([
                            'payroll_slip' => 'برای این فیش پرداختنی با محتوای متفاوت قبلاً ثبت شده است؛ تطبیق دستی لازم است.',
                        ]);
                    }

                    continue;
                }

                $payableId = (int) DB::table('financial_payables')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $slip['branch_id'],
                    'supplier_party_id' => null,
                    'purchase_order_id' => null,
                    'purchase_receipt_id' => null,
                    'payroll_slip_id' => $slip['id'],
                    'journal_entry_id' => $effectiveJournalId,
                    'document_number' => $documentNumber,
                    'issue_date' => $period->ends_on->toDateString(),
                    'due_date' => $dueDate,
                    'currency' => $slip['currency'],
                    'exchange_rate' => '1.0000',
                    'total_amount' => $slip['net_amount'],
                    'base_total' => $slip['net_amount'],
                    'paid_amount' => '0.0000',
                    'status' => $status,
                    'idempotency_key' => $idempotencyKey,
                    'payload_hash' => $payloadHash,
                    'created_by' => $actor->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('payroll_payable_events')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'payable_id' => $payableId,
                    'payroll_slip_id' => $slip['id'],
                    'event_type' => 'created',
                    'from_amount' => null,
                    'to_amount' => $slip['net_amount'],
                    'from_status' => null,
                    'to_status' => $status,
                    'journal_entry_id' => $effectiveJournalId,
                    'actor_user_id' => $actor->getKey(),
                    'reason' => 'period_locked',
                    'occurred_at' => now(),
                    'created_at' => now(),
                ]);

                $createdCount++;
            }

            $this->audit->execute(
                $tenant,
                $workspace,
                $actor,
                'payroll.disbursement.payables_created',
                (int) $runId,
                [
                    'period_id' => (int) $period->getKey(),
                    'journal_entry_id' => $effectiveJournalId,
                    'employee_count' => count($preparedSlips),
                    'payable_count' => $runSlips->count(),
                    'currency' => (string) $run->currency,
                ],
            );
        }

        return $createdCount;
    }
}
