<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Financial\FinancialDocumentService;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdvancedFinancialController extends Controller
{
    public function payables(
        Workspace $workspace,
        Request $request,
        FinancialDocumentService $documents,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): Response {
        if ($unavailable = $this->unavailablePage(
            $workspace,
            $request,
            $currentTenant,
            $authorization,
            'حساب‌های پرداختنی',
        )) {
            return $unavailable;
        }

        return Inertia::render(
            'workspaces/financial-payables/index',
            $documents->payablePageData((int) $workspace->getKey(), $request->user()),
        );
    }

    public function postPayable(Workspace $workspace, int $payable, Request $request, FinancialDocumentService $documents): RedirectResponse
    {
        $data = $request->validate([
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $documents->postPayable((int) $workspace->getKey(), $payable, $request->user(), $data);

        return back()->with('success', 'سند بدهی تأمین‌کننده در دفترکل ثبت شد.');
    }

    public function payPayable(Workspace $workspace, int $payable, Request $request, FinancialDocumentService $documents): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'account_amount' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'account_exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'paid_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->payPayable((int) $workspace->getKey(), $payable, $request->user(), $data);

        return back()->with('success', 'پرداخت تأمین‌کننده و سند تسویه ثبت شد.');
    }

    public function receivables(
        Workspace $workspace,
        Request $request,
        FinancialDocumentService $documents,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): Response {
        if ($unavailable = $this->unavailablePage(
            $workspace,
            $request,
            $currentTenant,
            $authorization,
            'حساب‌های دریافتنی',
        )) {
            return $unavailable;
        }

        return Inertia::render(
            'workspaces/financial-receivables/index',
            $documents->receivablePageData((int) $workspace->getKey(), $request->user()),
        );
    }

    public function receiveReceivable(Workspace $workspace, int $receivable, Request $request, FinancialDocumentService $documents): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'account_amount' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'account_exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'received_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->receiveReceivable((int) $workspace->getKey(), $receivable, $request->user(), $data);

        return back()->with('success', 'دریافت از مشتری و سند تسویه ثبت شد.');
    }

    public function reversePayablePayment(
        Workspace $workspace,
        int $payable,
        int $payment,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->reversePayablePayment(
            (int) $workspace->getKey(),
            $payable,
            $payment,
            $request->user(),
            $data['reason'],
            $data['idempotency_key'],
        );

        return back()->with('success', 'برگشت پرداخت بدهی در دفترکل ثبت شد.');
    }

    public function reverseReceivablePayment(
        Workspace $workspace,
        int $receivable,
        int $payment,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->reverseReceivablePayment(
            (int) $workspace->getKey(),
            $receivable,
            $payment,
            $request->user(),
            $data['reason'],
            $data['idempotency_key'],
        );

        return back()->with('success', 'برگشت دریافت مشتری در دفترکل ثبت شد.');
    }

    public function applyCustomerCreditNote(
        Workspace $workspace,
        int $receivable,
        int $creditNote,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->applyCustomerCreditNote(
            (int) $workspace->getKey(),
            $creditNote,
            $receivable,
            $request->user(),
            $data,
        );

        return back()->with('success', 'اعتبار مشتری با فاکتور دریافتنی تهاتر شد و سند حسابداری ثبت شد.');
    }

    public function reverseCustomerCreditNote(
        Workspace $workspace,
        int $receivable,
        int $creditNote,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->reverseCustomerCreditNote(
            (int) $workspace->getKey(),
            $receivable,
            $creditNote,
            $request->user(),
            $data,
        );

        return back()->with('success', 'برگشت اعتبار مشتری در دفترکل ثبت شد و مانده دریافتنی بازیابی شد.');
    }

    public function refundCustomerCreditNote(
        Workspace $workspace,
        int $receivable,
        int $creditNote,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->refundCustomerCreditNote(
            (int) $workspace->getKey(),
            $receivable,
            $creditNote,
            $request->user(),
            $data,
        );

        return back()->with('success', 'بازپرداخت اعتبار مشتری در حساب صندوق/بانک و دفترکل ثبت شد.');
    }

    public function reverseCustomerCreditNoteRefund(
        Workspace $workspace,
        int $receivable,
        int $creditNote,
        int $refund,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->reverseCustomerCreditNoteRefund(
            (int) $workspace->getKey(),
            $receivable,
            $creditNote,
            $refund,
            $request->user(),
            $data,
        );

        return back()->with('success', 'برگشت بازپرداخت اعتبار مشتری در دفترکل ثبت شد و مانده اعتبار بازیابی شد.');
    }

    public function reversePurchaseReturnCashRefund(
        Workspace $workspace,
        int $purchaseOrder,
        int $purchaseReturn,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->reversePurchaseReturnCashRefund(
            (int) $workspace->getKey(),
            $purchaseOrder,
            $purchaseReturn,
            $request->user(),
            $data,
        );

        return back()->with('success', 'برگشت بازپرداخت نقدی مرجوعی خرید در دفترکل ثبت شد.');
    }

    public function reverseSupplierCreditNote(
        Workspace $workspace,
        int $payable,
        int $creditNote,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->reverseSupplierCreditNote(
            (int) $workspace->getKey(),
            $payable,
            $creditNote,
            $request->user(),
            $data,
        );

        return back()->with('success', 'برگشت اعتبار تأمین‌کننده ثبت شد و مانده پرداختنی بازیابی شد.');
    }

    public function bankReconciliation(
        Workspace $workspace,
        Request $request,
        FinancialDocumentService $documents,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): Response {
        if ($unavailable = $this->unavailablePage(
            $workspace,
            $request,
            $currentTenant,
            $authorization,
            'تطبیق بانکی',
        )) {
            return $unavailable;
        }

        $filters = $request->validate([
            'account_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['unmatched', 'matched', 'ignored'])],
        ]);

        return Inertia::render(
            'workspaces/bank-reconciliation/index',
            $documents->bankPageData((int) $workspace->getKey(), $request->user(), $filters),
        );
    }

    public function closeBankReconciliationRun(
        Workspace $workspace,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'opening_statement_balance' => ['required', 'numeric', 'decimal:0,4'],
            'closing_statement_balance' => ['required', 'numeric', 'decimal:0,4'],
            'discrepancy_reason' => ['nullable', 'string', 'min:10', 'max:1000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $runId = $documents->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $request->user(),
            $data,
        );

        return back()->with('success', 'دوره تطبیق بانکی ثبت شد. شناسه گزارش: '.$runId);
    }

    public function importBankTransactions(Workspace $workspace, Request $request, FinancialDocumentService $documents): RedirectResponse
    {
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt'],
        ]);

        $result = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $request->user(),
            $data['file'],
            (int) $data['financial_account_id'],
        );

        return back()->with('success', "ورود فایل انجام شد: {$result['imported']} تراکنش جدید و {$result['duplicates']} مورد تکراری.");
    }

    public function matchBankTransaction(Workspace $workspace, int $transaction, Request $request, FinancialDocumentService $documents): RedirectResponse
    {
        $data = $request->validate([
            'ledger_entry_id' => ['required', 'integer', 'min:1'],
        ]);

        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            $transaction,
            (int) $data['ledger_entry_id'],
            $request->user(),
        );

        return back()->with('success', 'تراکنش بانکی با ثبت دفترکل تطبیق داده شد.');
    }

    public function allocateBankTransaction(
        Workspace $workspace,
        int $transaction,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'allocations' => ['required', 'array', 'min:2', 'max:20'],
            'allocations.*.ledger_entry_id' => ['required', 'integer', 'min:1', 'distinct'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $count = $documents->allocateBankTransaction(
            (int) $workspace->getKey(),
            $transaction,
            $request->user(),
            $data['allocations'],
        );

        return back()->with(
            'success',
            'تراکنش بانکی با '.$count.' سند دفترکل مستقل و با تطبیق دقیق مبلغ ثبت شد.',
        );
    }

    public function matchBankCheque(
        Workspace $workspace,
        int $transaction,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $documents->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $transaction,
            $request->user(),
        );

        return back()->with('success', 'تراکنش بانکی با تسویه چک مرتبط تطبیق داده شد.');
    }

    public function ignoreBankTransaction(
        Workspace $workspace,
        int $transaction,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $documents->ignoreBankTransaction(
            (int) $workspace->getKey(),
            $transaction,
            $request->user(),
            $data['reason'],
        );

        return back()->with('success', 'تراکنش بانکی با ثبت دلیل از صف تطبیق خارج شد.');
    }

    public function restoreIgnoredBankTransaction(
        Workspace $workspace,
        int $transaction,
        Request $request,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $documents->restoreIgnoredBankTransaction(
            (int) $workspace->getKey(),
            $transaction,
            $request->user(),
        );

        return back()->with('success', 'تراکنش بانکی به صف تطبیق بازگردانده شد.');
    }

    public function balances(
        Workspace $workspace,
        Request $request,
        FinancialDocumentService $documents,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): Response {
        if ($unavailable = $this->unavailablePage(
            $workspace,
            $request,
            $currentTenant,
            $authorization,
            'دارایی‌ها و بدهی‌ها',
        )) {
            return $unavailable;
        }

        return Inertia::render(
            'workspaces/financial-balances/index',
            $documents->balanceItemsPageData((int) $workspace->getKey(), $request->user()),
        );
    }

    public function storeBalance(Workspace $workspace, Request $request, FinancialDocumentService $documents): RedirectResponse
    {
        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw ValidationException::withMessages([
                'workspace' => 'ثبت دارایی و بدهی افتتاحیه فقط در فضای کاری کسب‌وکار مجاز است.',
            ]);
        }

        $data = $request->validate([
            'kind' => ['required', Rule::in(['asset', 'liability'])],
            'name' => ['required', 'string', 'max:180'],
            'reference' => ['nullable', 'string', 'max:100'],
            'account_id' => ['required', 'integer', 'min:1'],
            'counter_chart_account_id' => ['required', 'integer', 'different:account_id', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->createBalanceItem((int) $workspace->getKey(), $request->user(), $data);

        return back()->with('success', 'دارایی یا بدهی و سند افتتاحیه آن ثبت شد.');
    }

    public function exportCashFlowForecast(
        Workspace $workspace,
        Request $request,
        FinancialDocumentService $documents,
    ): StreamedResponse {
        $forecast = $documents->analytics(
            (int) $workspace->getKey(),
            $request->user(),
        )['cashFlowForecast'];

        $filename = 'cash-flow-forecast-'.$workspace->getKey().'-'.$forecast['asOf'].'.csv';
        $safeCsvText = static function (string $value): string {
            return preg_match('/^[\s\p{Z}]*[=+\-@]/u', $value) === 1
                ? "'".$value
                : $value;
        };

        return response()->streamDownload(function () use ($forecast, $safeCsvText): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new \RuntimeException('Unable to open CSV output stream.');
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                'row_type',
                'as_of',
                'movement_date',
                'currency',
                'incoming',
                'outgoing',
                'net',
                'opening_bank_balance',
                'projected_bank_balance',
                'source_count',
                'document_count',
                'cheque_count',
                'overdue_count',
                'source_examples_max_10',
                'truncated',
                'issue_type',
                'issue_message',
            ], ',', '"', '');

            $truncated = $forecast['counts']['truncated'] ? 'yes' : 'no';

            foreach ($forecast['currencyTotals'] as $total) {
                fputcsv($stream, [
                    'currency_total',
                    $forecast['asOf'],
                    '',
                    $safeCsvText((string) $total['currency']),
                    $total['incoming'],
                    $total['outgoing'],
                    $total['net'],
                    $total['openingBankBalance'] ?? '',
                    $total['projectedBankBalance'] ?? '',
                    $total['sourceCount'],
                    '',
                    '',
                    '',
                    '',
                    $truncated,
                    '',
                    '',
                ], ',', '"', '');
            }

            foreach ($forecast['rows'] as $row) {
                $sourceExamples = implode(' | ', array_map(
                    static fn (array $source): string => (string) $source['type'].' '.(string) $source['number'].' '.(string) $source['amount'],
                    $row['sources'],
                ));

                fputcsv($stream, [
                    'daily_movement',
                    $forecast['asOf'],
                    $row['date'],
                    $safeCsvText((string) $row['currency']),
                    $row['incoming'],
                    $row['outgoing'],
                    $row['net'],
                    '',
                    $row['projectedBankBalance'] ?? '',
                    $row['sourceCount'],
                    $row['documentCount'],
                    $row['chequeCount'],
                    $row['overdueCount'],
                    $safeCsvText($sourceExamples),
                    $truncated,
                    '',
                    '',
                ], ',', '"', '');
            }

            foreach ($forecast['issues'] as $issue) {
                fputcsv($stream, [
                    'warning',
                    $forecast['asOf'],
                    '',
                    $safeCsvText((string) $issue['currency']),
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    $truncated,
                    $safeCsvText((string) $issue['type']),
                    $safeCsvText((string) $issue['message']),
                ], ',', '"', '');
            }

            fclose($stream);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function analytics(
        Workspace $workspace,
        Request $request,
        FinancialDocumentService $documents,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
    ): Response {
        if ($unavailable = $this->unavailablePage(
            $workspace,
            $request,
            $currentTenant,
            $authorization,
            'تحلیل مالی',
            'reports.view',
        )) {
            return $unavailable;
        }

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if (! empty($filters['from']) && ! empty($filters['to']) && $filters['from'] > $filters['to']) {
            return back()->withErrors(['to' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.']);
        }

        return Inertia::render(
            'workspaces/financial-analytics/index',
            $documents->analytics((int) $workspace->getKey(), $request->user(), $filters),
        );
    }

    private function unavailablePage(
        Workspace $workspace,
        Request $request,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        string $moduleTitle,
        ?string $additionalPermission = null,
    ): ?Response {
        $tenant = $currentTenant->require();
        $authorizedWorkspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->firstOrFail();

        $authorization->assertCanView(
            $authorizedWorkspace,
            $tenant,
            $request->user(),
            $additionalPermission,
        );

        $hasOrganization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $authorizedWorkspace->getKey())
            ->exists();

        if ($authorizedWorkspace->isBusiness() && $hasOrganization) {
            return null;
        }

        $isPersonal = $authorizedWorkspace->isPersonal();

        return Inertia::render('workspaces/financial-module-unavailable', [
            'workspace' => [
                'id' => $authorizedWorkspace->getKey(),
                'name' => $authorizedWorkspace->name,
                'type' => $authorizedWorkspace->type,
            ],
            'moduleTitle' => $moduleTitle,
            'message' => $isPersonal
                ? 'این بخش برای عملیات مالی یک کسب‌وکار طراحی شده است. فضای کاری شخصی مسیر مالی جداگانه‌ای دارد؛ برای استفاده از این ماژول، یک فضای کسب‌وکار را انتخاب کنید.'
                : 'برای این فضای کاری، اطلاعات سازمان ثبت نشده است. ابتدا مشخصات سازمان را تکمیل کنید تا ماژول مالی فعال شود.',
            'actionUrl' => $isPersonal
                ? '/personal-finance'
                : '/workspaces/'.$authorizedWorkspace->getKey().'/organization',
            'actionLabel' => $isPersonal
                ? 'رفتن به امور مالی شخصی'
                : 'تکمیل اطلاعات سازمان',
        ]);
    }
}
