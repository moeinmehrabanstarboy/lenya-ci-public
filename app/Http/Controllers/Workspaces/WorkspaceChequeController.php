<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Financial\ChequeManagementService;
use App\Services\Financial\FinancialDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WorkspaceChequeController extends Controller
{
    public function index(Workspace $workspace, Request $request, ChequeManagementService $cheques): Response
    {
        $filters = $request->validate([
            'direction' => ['nullable', Rule::in(['incoming', 'outgoing'])],
            'status' => ['nullable', Rule::in(['registered', 'deposited', 'issued', 'cleared', 'returned', 'voided'])],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', Rule::in([25, 50])],
        ]);

        return Inertia::render(
            'workspaces/cheques/index',
            $cheques->pageData((int) $workspace->getKey(), $request->user(), $filters),
        );
    }

    public function print(Workspace $workspace, int $cheque, Request $request, ChequeManagementService $cheques): Response
    {
        return Inertia::render(
            'workspaces/cheques/print',
            $cheques->printData((int) $workspace->getKey(), $cheque, $request->user()),
        );
    }

    public function aging(Workspace $workspace, Request $request, ChequeManagementService $cheques): Response
    {
        return Inertia::render(
            'workspaces/cheques/aging',
            $cheques->agingData((int) $workspace->getKey(), $request->user()),
        );
    }

    public function savePrintLayout(
        Workspace $workspace,
        Request $request,
        ChequeManagementService $cheques,
    ): RedirectResponse {
        $data = $request->validate([
            'template_name' => ['required', 'string', 'min:1', 'max:80'],
            'paper_size' => ['required', Rule::in(['A4', 'A5', 'LETTER'])],
            'header_text' => ['nullable', 'string', 'max:180'],
            'footer_text' => ['nullable', 'string', 'max:500'],
            'show_branch' => ['required', 'boolean'],
            'show_bank_account' => ['required', 'boolean'],
            'show_reference' => ['required', 'boolean'],
            'show_notes' => ['required', 'boolean'],
            'show_status_history' => ['required', 'boolean'],
            'show_holder_history' => ['required', 'boolean'],
            'show_settlement_allocations' => ['required', 'boolean'],
            'show_reversals' => ['required', 'boolean'],
            'show_bank_reconciliation' => ['required', 'boolean'],
        ]);

        $cheques->savePrintLayout(
            (int) $workspace->getKey(),
            $request->user(),
            $data,
        );

        return back()->with('success', 'قالب چاپ چک‌ها برای کل فضای کاری ذخیره شد.');
    }

    public function saveWorkingCalendar(
        Workspace $workspace,
        Request $request,
        ChequeManagementService $cheques,
    ): RedirectResponse {
        $data = $request->validate([
            'working_days' => ['required', 'array', 'min:1', 'max:7'],
            'working_days.*' => ['required', 'integer', 'between:1,7', 'distinct'],
        ]);

        $cheques->saveWorkingDays(
            (int) $workspace->getKey(),
            $request->user(),
            $data['working_days'],
        );

        return back()->with('success', 'روزهای کاری فضای کاری ذخیره شد؛ سررسیدهای غیرکاری از این پس به اولین روز کاری بعد منتقل می‌شوند.');
    }

    public function saveWorkingCalendarOverride(
        Workspace $workspace,
        Request $request,
        ChequeManagementService $cheques,
    ): RedirectResponse {
        $data = $request->validate([
            'calendar_date' => ['required', 'date_format:Y-m-d'],
            'is_working_day' => ['required', 'boolean'],
            'label' => ['required', 'string', 'min:1', 'max:120'],
        ]);

        $override = $cheques->saveCalendarOverride(
            (int) $workspace->getKey(),
            $request->user(),
            $data,
        );

        return back()->with('success', 'استثنای تقویم ذخیره شد. شناسه سابقه #'.$override);
    }

    public function disableWorkingCalendarOverride(
        Workspace $workspace,
        int $override,
        Request $request,
        ChequeManagementService $cheques,
    ): RedirectResponse {
        $cheques->disableCalendarOverride(
            (int) $workspace->getKey(),
            $override,
            $request->user(),
        );

        return back()->with('success', 'استثنای تقویم غیرفعال شد و سابقه آن حفظ شد.');
    }

    public function exportAging(
        Workspace $workspace,
        Request $request,
        ChequeManagementService $cheques,
    ): StreamedResponse {
        $report = $cheques->agingData((int) $workspace->getKey(), $request->user());
        $filename = 'cheque-aging-'.$report['asOf'].'.csv';

        return response()->streamDownload(static function () use ($report): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                return;
            }

            fwrite($output, "\xEF\xBB\xBF");
            $writeRow = static function ($stream, array $fields): void {
                $safeFields = array_map(static function (mixed $value): mixed {
                    if (! is_string($value)) {
                        return $value;
                    }

                    $trimmed = preg_replace('/\A[\s\p{Z}]+/u', '', $value) ?? $value;
                    $isNumericLiteral = preg_match('/\A-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?\z/D', $trimmed) === 1;
                    $startsWithFormulaPrefix = preg_match('/\A[\s\p{Z}]*[=+@]/u', $value) === 1
                        || (preg_match('/\A[\s\p{Z}]*-/u', $value) === 1 && ! $isNumericLiteral);

                    return $startsWithFormulaPrefix ? "'".$value : $value;
                }, $fields);

                fputcsv($stream, $safeFields, ',', '"', '', "\r\n");
            };

            $writeRow($output, [
                'گزارش',
                'جهت',
                'ارز',
                'وضعیت',
                'بازه سررسید',
                'تعداد',
                'مبلغ',
                'فاصله راس وزنی (روز)',
                'تاریخ راس وزنی',
                'تاریخ سررسید کاری',
                'فاصله کاری',
                'تعدیل تقویم',
            ]);

            foreach ($report['buckets'] as $row) {
                $writeRow($output, [
                    'سررسید',
                    $row['direction'] === 'incoming' ? 'دریافتی' : 'صادره',
                    $row['currency'],
                    $row['status'],
                    $row['bucket'],
                    $row['count'],
                    $row['amount'],
                    '',
                    '',
                    '',
                    '',
                    '',
                ]);
            }

            foreach ($report['weightedMaturities'] as $row) {
                $writeRow($output, [
                    'راس وزنی تقویمی',
                    $row['direction'] === 'incoming' ? 'دریافتی' : 'صادره',
                    $row['currency'],
                    'باز',
                    '',
                    $row['count'],
                    $row['amount'],
                    $row['weightedDayOffset'],
                    $row['weightedDate'],
                    '',
                    '',
                    '',
                ]);
            }

            foreach ($report['adjustedMaturities']['rows'] as $row) {
                $writeRow($output, [
                    'سررسید تعدیل‌شده کاری',
                    $row['direction'] === 'incoming' ? 'دریافتی' : 'صادره',
                    $row['currency'],
                    'باز',
                    '',
                    $row['count'],
                    $row['amount'],
                    '',
                    '',
                    $row['adjustedDueDate'],
                    $row['businessDayOffset'],
                    $row['shiftedCount'].' چک',
                ]);
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function reminders(Workspace $workspace, Request $request, ChequeManagementService $cheques): Response
    {
        return Inertia::render(
            'workspaces/cheques/reminders',
            $cheques->remindersPageData((int) $workspace->getKey(), $request->user()),
        );
    }

    public function storeReminder(Workspace $workspace, Request $request, ChequeManagementService $cheques): RedirectResponse
    {
        $data = $request->validate([
            'cheque_id' => ['required', 'integer', 'min:1'],
            'remind_on' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $cheques->createReminder(
            (int) $workspace->getKey(),
            (int) $data['cheque_id'],
            $request->user(),
            $data['remind_on'],
            $data['note'] ?? null,
        );

        return back()->with('success', 'یادآوری سررسید در صندوق داخلی برنامه ثبت شد.');
    }

    public function completeReminder(Workspace $workspace, int $reminder, Request $request, ChequeManagementService $cheques): RedirectResponse
    {
        $cheques->changeReminderStatus(
            (int) $workspace->getKey(),
            $reminder,
            $request->user(),
            'completed',
        );

        return back()->with('success', 'یادآوری انجام‌شده ثبت شد.');
    }

    public function cancelReminder(Workspace $workspace, int $reminder, Request $request, ChequeManagementService $cheques): RedirectResponse
    {
        $cheques->changeReminderStatus(
            (int) $workspace->getKey(),
            $reminder,
            $request->user(),
            'cancelled',
        );

        return back()->with('success', 'یادآوری لغو شد؛ سابقه آن حفظ شده است.');
    }

    public function markReminderRead(Workspace $workspace, int $inbox, Request $request, ChequeManagementService $cheques): RedirectResponse
    {
        $cheques->markReminderInboxRead(
            (int) $workspace->getKey(),
            $inbox,
            $request->user(),
        );

        return back()->with('success', 'اعلان به‌عنوان خوانده‌شده علامت خورد.');
    }

    public function storeBook(Workspace $workspace, Request $request, ChequeManagementService $cheques): RedirectResponse
    {
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'bank_name' => ['required', 'string', 'max:120'],
            'account_reference' => ['required', 'string', 'max:80'],
            'series' => ['nullable', 'string', 'max:40'],
            'first_number' => ['required', 'integer', 'min:1'],
            'last_number' => ['required', 'integer', 'gte:first_number', 'max:999999999999'],
        ]);

        $cheques->createBook((int) $workspace->getKey(), $request->user(), $data);

        return back()->with('success', 'دسته‌چک با بازه شماره کنترل‌شده ثبت شد.');
    }

    public function store(Workspace $workspace, Request $request, ChequeManagementService $cheques): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(['incoming', 'outgoing'])],
            'cheque_book_id' => ['nullable', 'integer', 'min:1', 'required_if:direction,outgoing'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'cheque_number' => ['required', 'string', 'max:80', 'regex:/^[0-9A-Za-z-]+$/'],
            'bank_name' => ['required', 'string', 'max:120'],
            'party_name' => ['required', 'string', 'max:180'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'currency' => ['required', 'string', 'size:3'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'issue_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'payable_id' => ['nullable', 'integer', 'min:1'],
            'receivable_id' => ['nullable', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        if (empty($data['payable_id']) && empty($data['receivable_id'])) {
            $data['payable_id'] = null;
            $data['receivable_id'] = null;
        }

        $cheques->register((int) $workspace->getKey(), $request->user(), $data);

        return back()->with('success', 'چک در دفتر چک‌ها ثبت شد.');
    }

    public function transferHolder(Workspace $workspace, int $cheque, Request $request, ChequeManagementService $cheques): RedirectResponse
    {
        $data = $request->validate([
            'to_holder_name' => ['required', 'string', 'max:180'],
            'to_holder_reference' => ['nullable', 'string', 'max:120'],
            'transfer_type' => ['required', Rule::in(['endorsement', 'custody'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $cheques->transferHolder(
            (int) $workspace->getKey(),
            $cheque,
            $request->user(),
            $data['to_holder_name'],
            $data['to_holder_reference'] ?? null,
            $data['transfer_type'],
            $data['note'] ?? null,
        );

        return back()->with('success', 'انتقال دارنده و سابقه ظهرنویسی ثبت شد.');
    }

    public function settle(Workspace $workspace, int $cheque, Request $request, ChequeManagementService $cheques, FinancialDocumentService $documents): RedirectResponse
    {
        $data = $request->validate([
            'account_amount' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'account_exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $cheques->settle(
            (int) $workspace->getKey(),
            $cheque,
            $request->user(),
            $documents,
            $data,
        );

        return back()->with('success', 'تسویه چک از مسیر سند مالی و دفترکل ثبت شد.');
    }

    public function settleAllocations(
        Workspace $workspace,
        int $cheque,
        Request $request,
        ChequeManagementService $cheques,
        FinancialDocumentService $documents,
    ): RedirectResponse {
        $data = $request->validate([
            'allocations' => ['required', 'array', 'min:2', 'max:20'],
            'allocations.*.document_id' => ['required', 'integer', 'min:1', 'distinct'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'allocations.*.account_amount' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'allocations.*.account_exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $allocationIds = $cheques->settleWithAllocations(
            (int) $workspace->getKey(),
            $cheque,
            $request->user(),
            $data['allocations'],
            $documents,
        );

        return back()->with(
            'success',
            'چک در '.$allocationIds.' تخصیص مستقل و با اسناد دفترکل متوازن تسویه شد.',
        );
    }

    public function reverseSettlement(
        Workspace $workspace,
        int $cheque,
        Request $request,
        ChequeManagementService $cheques,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $reversalId = $cheques->reverseSettlement(
            (int) $workspace->getKey(),
            $cheque,
            $request->user(),
            $data['reason'],
        );

        return back()->with('success', 'تسویه با ثبت سند معکوس در دفترکل برگشت داده شد؛ شناسه برگشت #'.$reversalId);
    }

    public function transition(Workspace $workspace, int $cheque, Request $request, ChequeManagementService $cheques): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['deposited', 'issued', 'cleared', 'returned', 'voided'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $cheques->transition(
            (int) $workspace->getKey(),
            $cheque,
            $request->user(),
            $data['status'],
            $data['note'] ?? null,
        );

        return back()->with('success', 'وضعیت چک همراه با تاریخچه ثبت شد.');
    }
}
