<?php

namespace App\Http\Controllers\Manufacturing;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Manufacturing\ManufacturingLedgerAccountMappingService;
use App\Services\Manufacturing\ManufacturingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ManufacturingController extends Controller
{
    public function __construct(
        private readonly ManufacturingService $manufacturing,
        private readonly ManufacturingLedgerAccountMappingService $ledgerAccountMappings,
    ) {}

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    public function index(Request $request, int $workspace): Response
    {
        return Inertia::render('workspaces/manufacturing/index', $this->manufacturing->pageData($workspace, $this->actor($request)));
    }

    public function createLedgerAccountMapping(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'mapping_role' => ['required', 'in:inventory_asset,work_in_progress_asset,cost_of_goods_sold_expense,opening_balance_equity,wip_variance_expense'],
            'chart_account_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:10', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);

        $this->ledgerAccountMappings->createRevision($workspace, $this->actor($request), $data);

        return back()->with('success', 'نسخه جدید نگاشت حساب با سابقه و Audit ثبت شد؛ هیچ سند دفترکلی ایجاد نشده است.');
    }

    public function approveCostingPolicy(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:255'],
        ]);

        $this->manufacturing->approveCostingPolicy($workspace, $this->actor($request), $data);

        return back()->with('success', 'سیاست میانگین موزون متحرک دائمی برای این فضای کاری تصویب شد.');
    }

    public function showOrder(Request $request, int $workspace, int $order): Response
    {
        return Inertia::render('workspaces/manufacturing/order', [
            'workspaceId' => $workspace,
            ...$this->manufacturing->orderDetails($workspace, $order, $this->actor($request)),
        ]);
    }

    public function storeWorkCenter(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'minutes_per_shift' => ['required', 'integer', 'min:1', 'max:1440'],
            'shifts_per_day' => ['required', 'integer', 'min:1', 'max:4'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->manufacturing->storeWorkCenter($workspace, $this->actor($request), $data);

        return back()->with('success', 'مرکز کاری ثبت شد.');
    }

    public function updateWorkCenterWeeklyCalendar(Request $request, int $workspace, int $center): RedirectResponse
    {
        $data = $request->validate([
            'days' => ['required', 'array', 'size:7'],
            'days.*.weekday' => ['required', 'integer', 'between:1,7'],
            'days.*.is_working_day' => ['required', 'boolean'],
            'days.*.capacity_minutes' => ['required', 'integer', 'between:0,1440'],
            'days.*.shift_windows' => ['nullable', 'array', 'max:4'],
            'days.*.shift_windows.*.start_time' => ['required', 'string', 'regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/'],
            'days.*.shift_windows.*.end_time' => ['required', 'string', 'regex:/^(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)$/'],
        ]);

        $this->manufacturing->updateWorkCenterWeeklyCalendar($workspace, $center, $this->actor($request), $data);

        return back()->with('success', 'تقویم هفتگی خط تولید ذخیره شد.');
    }

    public function setWorkCenterDateOverride(Request $request, int $workspace, int $center): RedirectResponse
    {
        $data = $request->validate([
            'calendar_date' => ['required', 'date'],
            'is_working_day' => ['required', 'boolean'],
            'capacity_minutes' => ['required', 'integer', 'between:0,1440'],
            'shift_windows' => ['nullable', 'array', 'max:4'],
            'shift_windows.*.start_time' => ['required', 'string', 'regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/'],
            'shift_windows.*.end_time' => ['required', 'string', 'regex:/^(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)$/'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->manufacturing->setWorkCenterDateOverride($workspace, $center, $this->actor($request), $data);

        return back()->with('success', 'استثنای ظرفیت تاریخ ذخیره شد.');
    }

    public function storeWorkStation(Request $request, int $workspace, int $center): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->manufacturing->storeWorkStation($workspace, $center, $this->actor($request), $data);

        return back()->with('success', 'ایستگاه کاری ثبت شد.');
    }

    public function storeBom(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'output_quantity' => ['required', 'numeric', 'gt:0'],
            'yield_percent' => ['required', 'numeric', 'gt:0', 'lte:100'],
            'allowed_scrap_percent' => ['required', 'numeric', 'between:0,100'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.unit_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.scrap_percent' => ['nullable', 'numeric', 'between:0,100'],
            'items.*.supply_mode' => ['required', 'in:stock,manufacture,explode'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $id = $this->manufacturing->storeBom($workspace, $this->actor($request), $data);

        return back()->with('success', 'نسخه پیش‌نویس فرمول تولید ثبت شد.')->with('createdBomId', $id);
    }

    public function addBomAlternative(Request $request, int $workspace, int $bomItem): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'quantity_factor' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->manufacturing->addBomAlternative($workspace, $bomItem, $this->actor($request), $data);

        return back()->with('success', 'ماده جایگزین ثبت شد.');
    }

    public function addBomOperation(Request $request, int $workspace, int $bom): RedirectResponse
    {
        $data = $request->validate([
            'work_center_id' => ['required', 'integer', 'min:1'],
            'work_station_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:160'],
            'standard_minutes' => ['required', 'numeric', 'gte:0'],
            'labor_rate' => ['required', 'numeric', 'gte:0'],
            'overhead_rate' => ['required', 'numeric', 'gte:0'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->manufacturing->addBomOperation($workspace, $this->actor($request), $bom, $data);

        return back()->with('success', 'مرحله عملیاتی فرمول اضافه شد.');
    }

    public function approveBom(Request $request, int $workspace, int $bom): RedirectResponse
    {
        $this->manufacturing->approveBom($workspace, $this->actor($request), $bom);

        return back()->with('success', 'نسخه فرمول تأیید شد و قابل استفاده در سفارش تولید است.');
    }

    public function createOrder(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'bom_id' => ['required', 'integer', 'min:1'],
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'work_center_id' => ['nullable', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'planned_quantity' => ['required', 'numeric', 'gt:0'],
            'planned_start_on' => ['nullable', 'date'],
            'planned_finish_on' => ['nullable', 'date', 'after_or_equal:planned_start_on'],
            'alternatives' => ['nullable', 'array', 'max:100'],
            'alternatives.*' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $id = $this->manufacturing->createProductionOrder($workspace, $this->actor($request), $data);

        return back()->with('success', 'سفارش تولید ایجاد شد.')->with('createdOrderId', $id);
    }

    public function clearWorkCenterDateOverride(Request $request, int $workspace, int $center): RedirectResponse
    {
        $data = $request->validate([
            'calendar_date' => ['required', 'date'],
        ]);

        $this->manufacturing->clearWorkCenterDateOverride(
            $workspace,
            $center,
            $this->actor($request),
            $data['calendar_date'],
        );

        return back()->with('success', 'استثنای تاریخ حذف شد و الگوی هفتگی دوباره اعمال می‌شود.');
    }

    public function planOrderSchedule(Request $request, int $workspace, int $order): RedirectResponse
    {
        $data = $request->validate([
            'start_on' => ['nullable', 'date'],
            'start_time' => ['nullable', 'string', 'regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);

        $revision = $this->manufacturing->planOrderSchedule($workspace, $order, $this->actor($request), $data);

        return back()->with('success', 'برنامه عملیات بر اساس تقویم و ظرفیت آزاد خطوط ثبت شد.')
            ->with('scheduleRevision', $revision);
    }

    public function clearOrderSchedule(Request $request, int $workspace, int $order): RedirectResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);

        $revision = $this->manufacturing->clearOrderSchedule(
            $workspace,
            $order,
            $this->actor($request),
            $data,
        );

        return back()->with('success', 'برنامه ظرفیت آزاد شد؛ سفارش تولید، رزروهای انبار و تاریخچه برنامه‌ها حفظ شدند.')
            ->with('scheduleRevision', $revision);
    }

    public function reserveMaterials(Request $request, int $workspace, int $order): RedirectResponse
    {
        $data = $request->validate(['idempotency_key' => ['required', 'string', 'min:16', 'max:100']]);
        $this->manufacturing->reserveMaterials($workspace, $order, $this->actor($request), $data);

        return back()->with('success', 'مواد موردنیاز از موجودی آزاد رزرو شد.');
    }

    public function transitionOrder(Request $request, int $workspace, int $order, string $action): RedirectResponse
    {
        abort_unless(in_array($action, ['start', 'pause', 'resume', 'complete', 'cancel'], true), 404);
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
            'wip_variance_reason' => ['nullable', 'string', 'min:3', 'max:255'],
        ]);
        $this->manufacturing->transitionOrder($workspace, $order, $this->actor($request), $action, $data);

        return back()->with('success', 'وضعیت سفارش تولید تغییر کرد.');
    }

    public function resolveMaterialScan(Request $request, int $workspace, int $order): JsonResponse
    {
        $data = $request->validate([
            'value' => ['required', 'string', 'max:512'],
            'format' => ['nullable', 'string', 'max:32'],
        ]);

        return response()->json(
            $this->manufacturing->resolveOrderMaterialScan(
                $workspace,
                $order,
                $this->actor($request),
                $data['value'],
                $data['format'] ?? null,
            ),
        );
    }

    public function resolveOutputScan(Request $request, int $workspace, int $order): JsonResponse
    {
        $data = $request->validate([
            'value' => ['required', 'string', 'max:512'],
            'format' => ['nullable', 'string', 'max:32'],
        ]);

        return response()->json(
            $this->manufacturing->resolveOrderOutputScan(
                $workspace,
                $order,
                $this->actor($request),
                $data['value'],
                $data['format'] ?? null,
            ),
        );
    }

    public function consumeMaterial(Request $request, int $workspace, int $order, int $material): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0'],
            'scrap_quantity' => ['nullable', 'numeric', 'gte:0'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->manufacturing->consumeMaterial($workspace, $order, $material, $this->actor($request), $data);

        return back()->with('success', 'مصرف مواد در گردش موجودی ثبت شد.');
    }

    public function reverseWipEntry(Request $request, int $workspace, int $order, int $entry): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'amount' => ['nullable', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'min:10', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);

        $this->manufacturing->reverseWipEntry($workspace, $order, $entry, $this->actor($request), $data);

        return back()->with('success', 'برگشت منبع WIP، موجودی و سند دفترکل به‌صورت اتمیک ثبت شد.');
    }

    public function recordOutput(Request $request, int $workspace, int $order): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0'],
            'scrap_quantity' => ['nullable', 'numeric', 'gte:0'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'traceability' => ['sometimes', 'array', 'max:100'],
            'traceability.*' => ['required', 'array:raw_value,quantity,format'],
            'traceability.*.raw_value' => ['required', 'string', 'max:512'],
            'traceability.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'traceability.*.format' => ['nullable', 'string', 'max:32'],
        ]);
        $this->manufacturing->recordOutput($workspace, $order, $this->actor($request), $data);

        return back()->with('success', 'رسید محصول نهایی در گردش موجودی ثبت شد.');
    }

    public function updateOperation(Request $request, int $workspace, int $order, int $operation, string $action): RedirectResponse
    {
        abort_unless(in_array($action, ['start', 'complete'], true), 404);
        $data = $request->validate(['idempotency_key' => ['required', 'string', 'min:16', 'max:100']]);
        $this->manufacturing->updateOperationStatus($workspace, $order, $operation, $this->actor($request), $action, $data);

        return back()->with('success', 'وضعیت مرحله تولید ثبت شد.');
    }

    public function recordOperationTime(Request $request, int $workspace, int $order, int $operation): RedirectResponse
    {
        $data = $request->validate([
            'operator_user_id' => ['nullable', 'integer', 'min:1'],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after:started_at'],
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->manufacturing->recordOperationTime($workspace, $order, $operation, $this->actor($request), $data);

        return back()->with('success', 'زمان و اپراتور مرحله ثبت شد.');
    }

    public function recordDirectCost(Request $request, int $workspace, int $order): RedirectResponse
    {
        $data = $request->validate([
            'cost_type' => ['required', 'in:labor,overhead,operation,scrap,other'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', 'string', 'size:3'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'category_id' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:500'],
            'occurred_at' => ['required', 'date'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->manufacturing->recordDirectCost($workspace, $order, $this->actor($request), $data);

        return back()->with('success', 'هزینه مستقیم سفارش از طریق دفترکل مشترک ثبت شد.');
    }
}
