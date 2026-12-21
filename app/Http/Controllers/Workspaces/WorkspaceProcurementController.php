<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Procurement\WorkspaceProcurementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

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
