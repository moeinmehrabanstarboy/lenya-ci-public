<?php

namespace App\Services\Financial;

use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReverseFinancialTransaction
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
        private readonly AssertBankAccountingPeriodOpen $bankPeriodGuard,
        private readonly AssertFinancialAccountingPeriodOpen $accountingPeriodGuard,
    ) {}

    public function execute(
        Workspace $workspace,
        LedgerEntry $entry,
        User $actor,
        ?string $reason = null,
        bool $allowFinancialDocumentPayment = false,
        bool $allowPayrollRunCorrection = false,
        bool $allowChequeSettlementReversal = false,
        bool $allowCustomerCreditRefundReversal = false,
        bool $allowSupplierCreditNoteReversal = false,
        bool $allowPurchaseReturnCashRefundReversal = false,
        bool $allowCustomerCreditNoteReversal = false,
        bool $allowBusinessPurchasePaymentReversal = false,
    ): LedgerEntry {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $entry,
            $actor,
            $reason,
            $allowFinancialDocumentPayment,
            $allowPayrollRunCorrection,
            $allowChequeSettlementReversal,
            $allowCustomerCreditRefundReversal,
            $allowCustomerCreditNoteReversal,
            $allowBusinessPurchasePaymentReversal,
            $allowSupplierCreditNoteReversal,
            $allowPurchaseReturnCashRefundReversal,
        ): LedgerEntry {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor);

            $original = LedgerEntry::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($entry->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanAccessBranch(
                $lockedWorkspace,
                $tenant,
                $actor,
                $original->branch_id === null ? null : (int) $original->branch_id,
            );

            $isDocumentPayment = DB::table('financial_payable_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('journal_entry_id', $original->getKey())
                ->exists()
                || DB::table('financial_receivable_payments')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('journal_entry_id', $original->getKey())
                    ->exists();

            if ($isDocumentPayment && ! $allowFinancialDocumentPayment) {
                throw ValidationException::withMessages([
                    'entry' => 'پرداخت بدهی/طلب باید از مسیر برگشت اختصاصی همان سند مالی معکوس شود.',
                ]);
            }

            // Specialized subledgers maintain additional immutable balances,
            // source references and downstream reconciliation evidence. A
            // generic journal reversal would leave those records inconsistent.
            $immutableEvidenceTables = [
                'financial_payables' => ['journal_entry_id'],
                'financial_receivables' => ['journal_entry_id'],
                'payroll_payable_events' => ['journal_entry_id'],
                'financial_payable_credit_notes' => ['journal_entry_id'],
                'financial_receivable_credit_notes' => ['journal_entry_id'],
                'financial_receivable_credit_note_applications' => ['journal_entry_id'],
                'financial_receivable_credit_note_refunds' => ['journal_entry_id'],
                'financial_receivable_credit_note_refund_reversals' => [
                    'original_journal_entry_id',
                    'reversal_journal_entry_id',
                ],
                'financial_receivable_credit_note_reversals' => [
                    'original_journal_entry_id',
                    'reversal_journal_entry_id',
                ],
                'financial_payable_credit_note_reversals' => [
                    'original_journal_entry_id',
                    'reversal_journal_entry_id',
                ],
                'financial_purchase_return_refunds' => ['journal_entry_id'],
                'financial_cheque_settlement_allocations' => ['journal_entry_id'],
                'financial_bank_transaction_allocations' => ['journal_entry_id'],
                'financial_bank_cheque_reconciliation_items' => ['journal_entry_id'],
                'financial_bank_transactions' => ['matched_ledger_entry_id'],
                'financial_balance_items' => ['journal_entry_id'],
                'payroll_runs' => ['journal_entry_id'],
                'payroll_run_corrections' => [
                    'original_journal_entry_id',
                    'journal_entry_id',
                    'reversal_journal_entry_id',
                ],
                'manufacturing_cost_ledger_links' => ['ledger_entry_id'],
                'operations_inventory_cost_journal_links' => ['ledger_entry_id'],
                'operations_cash_movements' => ['ledger_entry_id'],
                'operations_sales_orders' => ['ledger_entry_id'],
                'operations_sales_returns' => ['ledger_entry_id'],
                'operations_purchase_returns' => ['ledger_entry_id'],
                'operations_purchase_payments' => ['ledger_entry_id'],
            ];

            foreach ($immutableEvidenceTables as $table => $entryColumns) {
                // Payroll corrections use this same reversal service as part of
                // their independently reviewed posting workflow. Only that
                // internal caller may bypass the payroll-source guards.
                if ($allowPayrollRunCorrection
                    && in_array($table, [
                        'financial_payables',
                        'payroll_payable_events',
                        'payroll_runs',
                        'payroll_run_corrections',
                    ], true)) {
                    continue;
                }

                // ChequeManagementService owns the settlement-reversal workflow:
                // it records per-allocation reversal evidence, restores each
                // payable/receivable, updates cheque state and audits the event.
                // No generic caller can opt into this bypass.
                if ($allowChequeSettlementReversal && in_array($table, [
                    'financial_cheque_settlement_allocations',
                    'financial_bank_cheque_reconciliation_items',
                ], true)) {
                    // These rows are the immutable match history for the cheque
                    // settlement being reversed. The dedicated cheque workflow
                    // writes a separate reversal event and retains this history.
                    continue;
                }

                // Customer-credit payouts have their own compensation workflow.
                // Only that workflow may reverse the payout journal while
                // retaining the immutable refund evidence row.
                if ($allowCustomerCreditRefundReversal
                    && $table === 'financial_receivable_credit_note_refunds') {
                    continue;
                }

                // A customer credit note is reversed only through its dedicated
                // receivable/subledger compensation workflow.
                if ($allowCustomerCreditNoteReversal && in_array($table, [
                    'financial_receivable_credit_notes',
                    'operations_sales_returns',
                ], true)) {
                    // The dedicated receivable workflow validates the credit-note
                    // source return before reversing the journal. Both immutable
                    // rows remain untouched and are retained as audit evidence.
                    continue;
                }

                // A supplier credit note is referenced by both its immutable
                // subledger row and the purchase-return source row. The
                // dedicated payable workflow validates both before reversal.
                if ($allowSupplierCreditNoteReversal && in_array($table, [
                    'financial_payable_credit_notes',
                    'operations_purchase_returns',
                ], true)) {
                    continue;
                }

                // Purchase-return cash refunds retain immutable refund/source-return
                // evidence and any original bank-statement match. The dedicated
                // compensation workflow posts a separate reversal; it never rewrites
                // the original reconciliation record.
                if ($allowPurchaseReturnCashRefundReversal && in_array($table, [
                    'financial_purchase_return_refunds',
                    'financial_bank_transactions',
                    'operations_purchase_returns',
                ], true)) {
                    continue;
                }

                // Business purchase payments have a dedicated reversal path
                // which persists the matching subledger reversal evidence.
                if ($allowBusinessPurchasePaymentReversal
                    && $table === 'operations_purchase_payments') {
                    continue;
                }

                $hasEvidence = DB::table($table)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where(function ($query) use ($entryColumns, $original): void {
                        foreach ($entryColumns as $index => $entryColumn) {
                            if ($index === 0) {
                                $query->where($entryColumn, $original->getKey());
                            } else {
                                $query->orWhere($entryColumn, $original->getKey());
                            }
                        }
                    })
                    ->exists();

                if ($hasEvidence
                    && $allowFinancialDocumentPayment
                    && $table === 'financial_bank_transactions'
                    && $this->isChequeSettlementBankMatch(
                        (int) $tenant->getKey(),
                        (int) $lockedWorkspace->getKey(),
                        $original,
                    )) {
                    // Only the exact bank transaction linked to this settled
                    // cheque payment is bypassed. All ordinary matches stay immutable.
                    continue;
                }

                if ($hasEvidence) {
                    throw ValidationException::withMessages([
                        'entry' => 'این ثبت به سابقه تغییرناپذیر یک زیرسیستم مالی، حقوق‌ودستمزد، تولید، انبار یا تطبیق بانکی متصل است؛ برگشت عمومی آن مجاز نیست.',
                    ]);
                }
            }

            if ($original->type === 'reversal') {
                throw ValidationException::withMessages([
                    'entry' => 'یک ثبت معکوس را نمی‌توان دوباره معکوس کرد.',
                ]);
            }

            $existingReversal = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('reversal_of_id', $original->getKey())
                ->lockForUpdate()
                ->first();

            if ($existingReversal) {
                throw ValidationException::withMessages([
                    'entry' => 'این ثبت قبلاً برگشت داده شده است.',
                ]);
            }

            $lines = $original->lines()
                ->orderBy('line_number')
                ->lockForUpdate()
                ->get();
            $debitTotal = '0.0000';
            $creditTotal = '0.0000';
            foreach ($lines as $line) {
                if ($line->side === 'debit') {
                    $debitTotal = Decimal::add($debitTotal, (string) $line->amount);
                } elseif ($line->side === 'credit') {
                    $creditTotal = Decimal::add($creditTotal, (string) $line->amount);
                }
            }

            if (
                $lines->count() < 2
                || Decimal::compare($debitTotal, $creditTotal) !== 0
                || Decimal::compare($debitTotal, '0') <= 0
            ) {
                throw ValidationException::withMessages([
                    'entry' => 'ساختار ثبت اصلی متوازن نیست و امکان برگشت امن آن وجود ندارد.',
                ]);
            }

            $description = 'برگشت ثبت #'.$original->getKey();
            $reason = trim((string) $reason);

            if ($reason !== '') {
                $separator = ' — ';
                $remainingLength = max(0, 255 - mb_strlen($description) - mb_strlen($separator));
                $description .= $separator.mb_substr($reason, 0, $remainingLength);
            }

            $timestamp = now()->utc();
            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['timezone']);

            // Personal workspaces intentionally have no organization row.
            // Financial-period checks still run against the same tenant/workspace;
            // the application timezone is only used for calendar interpretation.
            $timezone = (string) ($organization->timezone ?? config('app.timezone', 'UTC'));

            $occurredAt = $timestamp->toDateTimeString();
            $this->accountingPeriodGuard->assertOpen(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $occurredAt,
                $timezone,
            );

            // Keep the period-close result deterministic for backdated attempts:
            // permission is checked first, period policy next, and plan write
            // entitlement still runs before any reversal row is persisted.
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $financialAccountIds = $lines
                ->pluck('financial_account_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values();

            $bankAccountIds = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('id', $financialAccountIds)
                ->where('type', 'bank')
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();

            $this->bankPeriodGuard->assertOpen(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $bankAccountIds,
                $occurredAt,
                $timezone,
            );

            $reversalId = (int) DB::table('ledger_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $original->branch_id,
                'type' => 'reversal',
                'amount' => $original->amount,
                'currency' => $original->currency,
                'base_currency' => $original->base_currency,
                'exchange_rate' => $original->exchange_rate,
                'base_amount' => $original->base_amount,
                'description' => $description,
                'occurred_at' => $timestamp,
                'created_by' => $actor->getKey(),
                'reversal_of_id' => $original->getKey(),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            $reversal = LedgerEntry::query()
                ->whereKey($reversalId)
                ->firstOrFail();

            $reversalLines = [];

            foreach ($lines as $index => $line) {
                $reversalLines[] = [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'ledger_entry_id' => $reversal->getKey(),
                    'financial_account_id' => $line->financial_account_id,
                    'category_id' => $line->category_id,
                    'cost_center_id' => $line->cost_center_id,
                    'chart_account_id' => $line->chart_account_id,
                    'line_number' => $index + 1,
                    'side' => $line->side === 'debit' ? 'credit' : 'debit',
                    'amount' => $line->amount,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }

            DB::table('ledger_lines')->insert($reversalLines);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.transaction.reversed',
                (int) $reversal->getKey(),
                [
                    'currency' => $reversal->currency,
                    'base_currency' => $reversal->base_currency,
                    'exchange_rate' => $reversal->exchange_rate,
                    'base_amount' => $reversal->base_amount,
                    'reversal_of_id' => (int) $original->getKey(),
                ],
            );

            return $reversal->load([
                'lines.financialAccount',
                'lines.category',
                'lines.costCenter',
            ]);
        });
    }

    /**
     * A single-cheque bank match points directly at its payable/receivable
     * payment journal entry. Only treat that matched bank row as historical
     * cheque evidence when the exact payment, cheque event, account, reference,
     * currency, amount and direction all agree. Ordinary bank matches remain
     * protected from journal-only reversal.
     */
    private function isChequeSettlementBankMatch(
        int $tenantId,
        int $workspaceId,
        LedgerEntry $original,
    ): bool {
        $bankTransactions = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('matched_ledger_entry_id', $original->getKey())
            ->where('status', 'matched')
            ->get([
                'financial_account_id',
                'amount',
                'currency',
                'external_reference',
            ]);

        if ($bankTransactions->isEmpty()) {
            return false;
        }

        $paymentSources = [
            [
                'table' => 'financial_payable_payments',
                'direction' => 'outgoing',
                'document_column' => 'payable_id',
            ],
            [
                'table' => 'financial_receivable_payments',
                'direction' => 'incoming',
                'document_column' => 'receivable_id',
            ],
        ];

        foreach ($paymentSources as $source) {
            $payments = DB::table($source['table'])
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('journal_entry_id', $original->getKey())
                ->whereNull('reversed_at')
                ->get([
                    'id',
                    $source['document_column'],
                    'financial_account_id',
                    'amount',
                    'base_amount',
                    'currency',
                    'account_currency',
                    'account_amount',
                ]);

            foreach ($payments as $payment) {
                $documentId = (int) ($payment->{$source['document_column']} ?? 0);
                if ($documentId < 1) {
                    continue;
                }

                $paymentCurrency = strtoupper((string) $payment->currency);
                $accountCurrency = strtoupper((string) ($payment->account_currency ?? $paymentCurrency));
                $accountAmount = $payment->account_amount !== null
                    ? (string) $payment->account_amount
                    : ($paymentCurrency === $accountCurrency
                        ? (string) $payment->amount
                        : (string) $payment->base_amount);

                if (Decimal::compare($accountAmount, '0') <= 0) {
                    continue;
                }

                // Bank outflows are signed negatives; Decimal::subtract rejects negative results.
                $expectedBankAmount = $source['direction'] === 'outgoing'
                    ? Decimal::add('0.0000', '-'.$accountAmount)
                    : $accountAmount;

                foreach ($bankTransactions as $bankTransaction) {
                    if ((int) $bankTransaction->financial_account_id !== (int) $payment->financial_account_id
                        || strtoupper((string) $bankTransaction->currency) !== $accountCurrency
                        || ! is_string($bankTransaction->external_reference)
                        || trim($bankTransaction->external_reference) === ''
                        || Decimal::compare((string) $bankTransaction->amount, $expectedBankAmount) !== 0) {
                        continue;
                    }

                    $hasMatchingChequeEvent = DB::table('financial_cheques as cheques')
                        ->join('financial_cheque_events as events', function ($join): void {
                            $join->on('events.cheque_id', '=', 'cheques.id')
                                ->on('events.tenant_id', '=', 'cheques.tenant_id')
                                ->on('events.workspace_id', '=', 'cheques.workspace_id');
                        })
                        ->where('cheques.tenant_id', $tenantId)
                        ->where('cheques.workspace_id', $workspaceId)
                        ->where('cheques.direction', $source['direction'])
                        ->where('cheques.status', 'cleared')
                        ->where('cheques.financial_account_id', $payment->financial_account_id)
                        ->where('cheques.cheque_number', trim($bankTransaction->external_reference))
                        ->where('cheques.' . $source['document_column'], $documentId)
                        ->where('events.event_key', 'settled')
                        ->where('events.note', 'payment_id:' . (int) $payment->id)
                        ->exists();

                    if ($hasMatchingChequeEvent) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
