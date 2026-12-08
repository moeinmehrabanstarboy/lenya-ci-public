<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Financial\FinancialDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdvancedFinancialController extends Controller
{
    public function payables(Workspace $workspace, Request $request, FinancialDocumentService $documents): Response
    {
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
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->payPayable((int) $workspace->getKey(), $payable, $request->user(), $data);

        return back()->with('success', 'پرداخت تأمین‌کننده و سند تسویه ثبت شد.');
    }

    public function receivables(Workspace $workspace, Request $request, FinancialDocumentService $documents): Response
    {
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
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $documents->receiveReceivable((int) $workspace->getKey(), $receivable, $request->user(), $data);

        return back()->with('success', 'دریافت از مشتری و سند تسویه ثبت شد.');
    }

    public function bankReconciliation(Workspace $workspace, Request $request, FinancialDocumentService $documents): Response
    {
        $filters = $request->validate([
            'account_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['unmatched', 'matched', 'ignored'])],
        ]);

        return Inertia::render(
            'workspaces/bank-reconciliation/index',
            $documents->bankPageData((int) $workspace->getKey(), $request->user(), $filters),
        );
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

    public function balances(Workspace $workspace, Request $request, FinancialDocumentService $documents): Response
    {
        return Inertia::render(
            'workspaces/financial-balances/index',
            $documents->balanceItemsPageData((int) $workspace->getKey(), $request->user()),
        );
    }

    public function storeBalance(Workspace $workspace, Request $request, FinancialDocumentService $documents): RedirectResponse
    {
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

    public function analytics(Workspace $workspace, Request $request, FinancialDocumentService $documents): Response
    {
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
}
