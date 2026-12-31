<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Procurement\WorkspaceProcurementService;
use App\Support\Operations\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WorkspaceProcurementController extends Controller
{
    public function index(
        Workspace $workspace,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): Response {
        return Inertia::render('workspaces/procurement/index', $procurement->pageData(
            $workspace,
            $request->user(),
        ));
    }

    public function exportRequests(
        Workspace $workspace,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): StreamedResponse {
        $export = $procurement->reportExportData($workspace, $request->user());

        if ($export['count'] > 5000) {
            throw ValidationException::withMessages([
                'export' => 'تعداد درخواست‌ها از سقف ۵۰۰۰ ردیف بیشتر است؛ گزارش را از طریق محدوده شعبه‌ای کوچک‌تر دریافت کنید.',
            ]);
        }

        return response()->streamDownload(function () use ($export): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            $safe = static function (mixed $value): string {
                $text = (string) ($value ?? '');

                return preg_match('/^[\\t\\r\\n ]*[=+\\-@]/u', $text) === 1
                    ? "'".$text
                    : $text;
            };
            $statusLabel = static fn (string $status): string => match ($status) {
                'draft' => 'پیش‌نویس',
                'awaiting_approval' => 'در انتظار تأیید',
                'approved' => 'تأییدشده',
                'sourcing' => 'در حال تأمین',
                'awarded' => 'پیشنهاد منتخب',
                'converted' => 'تبدیل‌شده به سفارش خرید',
                'rejected' => 'ردشده',
                'returned' => 'بازگشت برای اصلاح',
                'cancelled' => 'لغوشده',
                default => $status,
            };
            $commitmentLabel = static fn (?string $status): string => match ($status) {
                'held' => 'رزروشده',
                'ordered' => 'سفارش‌شده',
                'released' => 'آزادشده',
                'reconciled' => 'تطبیق‌شده',
                default => 'بدون تعهد بودجه',
            };

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                'شماره درخواست',
                'وضعیت',
                'تاریخ موردنیاز',
                'شعبه',
                'انبار',
                'تعداد اقلام',
                'مراحل تأیید جاری',
                'مراحل تأییدشده',
                'تعداد پیشنهادهای تأمین‌کننده',
                'پیشنهاد منتخب',
                'سفارش خرید ایجاد شده',
                'وضعیت تعهد بودجه',
                'نسخه درخواست',
                'تاریخ ثبت',
                'آخرین تغییر',
            ]);

            foreach ($export['query']->cursor() as $row) {
                fputcsv($stream, [
                    $safe($row->request_number),
                    $safe($statusLabel((string) $row->status)),
                    $safe($row->required_by),
                    $safe($row->branch_name),
                    $safe($row->warehouse_name),
                    (int) $row->item_count,
                    (int) $row->approval_step_count,
                    (int) $row->approved_step_count,
                    (int) $row->quote_count,
                    $row->selected_quote_id !== null ? 'بله' : 'خیر',
                    $row->purchase_order_id !== null ? 'بله' : 'خیر',
                    $safe($commitmentLabel($row->commitment_status === null ? null : (string) $row->commitment_status)),
                    (int) $row->revision,
                    $safe($row->created_at),
                    $safe($row->updated_at),
                ]);
            }

            fclose($stream);
        }, 'procurement-request-register.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportReceiptInspections(
        Workspace $workspace,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): StreamedResponse {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'inspection_status' => ['nullable', 'in:accepted,accepted_with_discrepancy,rejected_for_followup'],
            'resolution_status' => ['nullable', 'in:open,supplier_contacted,return_recorded,credit_recorded,closed'],
        ]);

        $hasFrom = filled($filters['from'] ?? null);
        $hasTo = filled($filters['to'] ?? null);
        if ($hasFrom !== $hasTo) {
            throw ValidationException::withMessages([
                'from' => 'برای فیلتر زمانی، تاریخ شروع و پایان را با هم مشخص کنید.',
                'to' => 'برای فیلتر زمانی، تاریخ شروع و پایان را با هم مشخص کنید.',
            ]);
        }

        if ($hasFrom && $hasTo) {
            $fromDate = CarbonImmutable::createFromFormat('!Y-m-d', $filters['from']);
            $toDate = CarbonImmutable::createFromFormat('!Y-m-d', $filters['to']);
            if (! $fromDate || ! $toDate || $fromDate->diffInDays($toDate) > 366) {
                throw ValidationException::withMessages([
                    'to' => 'بازه گزارش بازرسی حداکثر ۳۶۶ روز است.',
                ]);
            }
        }

        $export = $procurement->receiptInspectionExportData($workspace, $request->user(), $filters);

        if ($export['count'] > 25000) {
            throw ValidationException::withMessages([
                'export' => 'تعداد ردیف‌های بازرسی از سقف ۵۰۰۰ مورد بیشتر است؛ گزارش را در محدوده شعبه‌ای کوچک‌تر دریافت کنید.',
            ]);
        }

        return response()->streamDownload(function () use ($export): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            $safe = static function (mixed $value): string {
                $text = (string) ($value ?? '');

                return preg_match('/^[\\t\\r\\n ]*[=+\\-@]/u', $text) === 1
                    ? "'".$text
                    : $text;
            };
            $inspectionLabel = static fn (string $status): string => match ($status) {
                'accepted' => 'پذیرفته‌شده',
                'accepted_with_discrepancy' => 'پذیرفته‌شده با مغایرت',
                'rejected_for_followup' => 'نیازمند پیگیری تأمین‌کننده',
                default => $status,
            };
            $discrepancyLabel = static fn (?string $type): string => match ($type) {
                'quantity_shortage' => 'کسری مقدار',
                'damage' => 'آسیب فیزیکی',
                'quality' => 'عدم انطباق کیفیت',
                'wrong_item' => 'کالای اشتباه',
                'documentation' => 'مغایرت مستندات',
                'other' => 'سایر',
                default => 'بدون مغایرت',
            };
            $resolutionLabel = static fn (string $status): string => match ($status) {
                'open' => 'باز',
                'supplier_contacted' => 'تأمین‌کننده مطلع شده',
                'return_recorded' => 'برگشت ثبت شده',
                'credit_recorded' => 'اصلاحیه ثبت شده',
                'closed' => 'بسته‌شده',
                default => $status,
            };

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                'شماره درخواست',
                'شماره سفارش خرید',
                'شناسه رسید',
                'تاریخ دریافت',
                'شعبه',
                'انبار',
                'کالا',
                'شناسه کالا',
                'مقدار دریافت‌شده',
                'نتیجه بازرسی',
                'نوع مغایرت',
                'مقدار مغایرت',
                'وضعیت پیگیری',
                'نسخه بازرسی',
                'زمان بازرسی',
                'آخرین تغییر',
            ]);

            foreach ($export['query']->cursor() as $row) {
                fputcsv($stream, [
                    $safe($row->request_number),
                    $safe($row->purchase_order_number),
                    (int) $row->receipt_id,
                    $safe($row->received_at),
                    $safe($row->branch_name),
                    $safe($row->warehouse_name),
                    $safe($row->product_name),
                    $safe($row->sku),
                    $safe(Decimal::add((string) $row->received_quantity, '0')),
                    $safe($inspectionLabel((string) $row->inspection_status)),
                    $safe($discrepancyLabel($row->discrepancy_type === null ? null : (string) $row->discrepancy_type)),
                    $safe(Decimal::add((string) $row->discrepancy_quantity, '0')),
                    $safe($resolutionLabel((string) $row->resolution_status)),
                    (int) $row->revision,
                    $safe($row->inspected_at),
                    $safe($row->updated_at),
                ]);
            }

            fclose($stream);
        }, 'procurement-receipt-inspections'.($filters['from'] ?? '').'-'.($filters['to'] ?? '').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function configurePolicy(
        Workspace $workspace,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate([
            'approval_steps' => ['required', 'array', 'min:1', 'max:8'],
            'approval_steps.*' => ['required', 'array:role'],
            'approval_steps.*.role' => ['required', 'string', 'max:80', 'distinct'],
            'require_budget' => ['sometimes', 'boolean'],
        ]);

        $version = $procurement->configurePolicy($workspace, $request->user(), $validated);

        return back()->with('success', "نسخهٔ {$version} از سیاست تأیید تدارکات ذخیره شد.");
    }

    public function storeRequest(
        Workspace $workspace,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate($this->requestRules());

        $id = $procurement->createDraft($workspace, $request->user(), $validated);

        return back()->with('success', "درخواست خرید با شناسهٔ {$id} به‌صورت پیش‌نویس ثبت شد.");
    }

    public function updateRequest(
        Workspace $workspace,
        int $requisition,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate($this->requestRules(updating: true));

        $procurement->updateDraft($workspace, $requisition, $request->user(), $validated);

        return back()->with('success', 'نسخهٔ جدید درخواست خرید ذخیره شد.');
    }

    public function submitRequest(
        Workspace $workspace,
        int $requisition,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $procurement->submit($workspace, $requisition, $request->user());

        return back()->with('success', 'درخواست برای زنجیرهٔ تأیید ارسال شد.');
    }

    public function decideRequest(
        Workspace $workspace,
        int $requisition,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject,return'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $procurement->decide(
            $workspace,
            $requisition,
            $request->user(),
            $validated['decision'],
            $validated['reason'],
        );

        return back()->with('success', match ($validated['decision']) {
            'approve' => 'تصمیم تأیید ثبت شد.',
            'reject' => 'درخواست رد و تعهد فعال آن آزاد شد.',
            default => 'درخواست برای اصلاح بازگردانده شد.',
        });
    }

    public function addQuote(
        Workspace $workspace,
        int $requisition,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate([
            'supplier_party_id' => ['required', 'integer', 'min:1'],
            'quote_reference' => ['required', 'string', 'max:100'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/D'],
            'valid_until' => ['required', 'date', 'after_or_equal:today'],
            'delivery_lead_days' => ['nullable', 'integer', 'between:0,3650'],
            'price_score' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'quality_score' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'delivery_score' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'evaluation_notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:product_id,unit_id,quantity,unit_price'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.unit_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
        ]);

        $id = $procurement->addQuote($workspace, $requisition, $request->user(), $validated);

        return back()->with('success', "پیشنهاد تأمین‌کننده با شناسهٔ {$id} ثبت شد.");
    }

    public function awardQuote(
        Workspace $workspace,
        int $requisition,
        int $quote,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $procurement->awardQuote(
            $workspace,
            $requisition,
            $quote,
            $request->user(),
            $validated['reason'],
        );

        return back()->with('success', 'پیشنهاد منتخب ثبت شد.');
    }

    public function inspectReceiptItem(
        Workspace $workspace,
        int $receipt,
        int $item,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'inspection_status' => ['required', 'in:accepted,accepted_with_discrepancy,rejected_for_followup'],
            'discrepancy_type' => ['required_unless:inspection_status,accepted', 'nullable', 'in:quantity_shortage,damage,quality,wrong_item,documentation,other'],
            'discrepancy_quantity' => ['required_unless:inspection_status,accepted', 'nullable', 'numeric', 'gte:0', 'decimal:0,4'],
            'reason' => ['required_unless:inspection_status,accepted', 'nullable', 'string', 'min:2', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $procurement->inspectReceiptItem($workspace, $receipt, $item, $request->user(), $validated);

        return back()->with('success', 'نتیجه بازرسی کیفیت رسید ثبت شد.');
    }

    public function resolveReceiptInspection(
        Workspace $workspace,
        int $receipt,
        int $item,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'resolution_status' => ['required', 'in:supplier_contacted,return_recorded,credit_recorded,closed'],
            'resolution_reference' => ['required_if:resolution_status,return_recorded,credit_recorded', 'nullable', 'string', 'max:150'],
            'resolution_note' => ['required', 'string', 'min:2', 'max:1000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $procurement->resolveReceiptInspection($workspace, $receipt, $item, $request->user(), $validated);

        return back()->with('success', 'پیگیری مغایرت رسید به‌روزرسانی شد.');
    }

    public function consolidateRequests(
        Workspace $workspace,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate([
            'request_ids' => ['required', 'array', 'min:2', 'max:25'],
            'request_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $orderId = $procurement->consolidateToPurchaseOrder(
            $workspace,
            $validated['request_ids'],
            $request->user(),
        );

        return back()->with('success', "درخواست‌های منتخب در سفارش خرید شمارهٔ {$orderId} تجمیع شدند.");
    }

    public function storeDeliverySchedule(
        Workspace $workspace,
        int $purchaseOrder,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate([
            'expected_delivery_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'supplier_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9._:-]{16,100}$/'],
        ]);

        $scheduleId = $procurement->createDeliverySchedule(
            $workspace,
            $purchaseOrder,
            $request->user(),
            $validated,
        );

        return back()->with('success', "برنامه تحویل شمارهٔ {$scheduleId} ثبت شد؛ این ثبت به‌معنای دریافت کالا نیست.");
    }

    public function transitionDeliverySchedule(
        Workspace $workspace,
        int $schedule,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:confirmed,delayed,cancelled'],
            'reason' => ['nullable', 'string', 'max:500', 'required_if:status,delayed,cancelled'],
        ]);

        $procurement->transitionDeliverySchedule($workspace, $schedule, $request->user(), $validated);

        return back()->with('success', 'وضعیت برنامه تحویل به‌روزرسانی شد.');
    }

    public function convertRequest(
        Workspace $workspace,
        int $requisition,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $orderId = $procurement->convertToPurchaseOrder($workspace, $requisition, $request->user());

        return back()->with('success', "درخواست به سفارش خرید شمارهٔ {$orderId} تبدیل شد.");
    }

    public function cancelRequest(
        Workspace $workspace,
        int $requisition,
        Request $request,
        WorkspaceProcurementService $procurement,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $procurement->cancel($workspace, $requisition, $request->user(), $validated['reason']);

        return back()->with('success', 'درخواست لغو و تعهد فعال بودجه آزاد شد.');
    }

    /** @return array<string, array<int, string>> */
    private function requestRules(bool $updating = false): array
    {
        $rules = [
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'budget_id' => ['nullable', 'integer', 'min:1'],
            'cost_center_id' => ['nullable', 'integer', 'min:1'],
            'required_by' => ['required', 'date', 'after_or_equal:today'],
            'department' => ['nullable', 'string', 'max:120'],
            'purpose' => ['required', 'string', 'min:3', 'max:180'],
            'justification' => ['required', 'string', 'min:3', 'max:5000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:product_id,unit_id,quantity,estimated_unit_price,notes'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.unit_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'items.*.estimated_unit_price' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ];

        if ($updating) {
            $rules['revision'] = ['required', 'integer', 'min:1'];
        }

        return $rules;
    }
}
