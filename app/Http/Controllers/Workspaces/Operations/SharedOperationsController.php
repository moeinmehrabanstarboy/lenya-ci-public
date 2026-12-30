<?php

namespace App\Http\Controllers\Workspaces\Operations;

use App\Http\Controllers\Controller;
use App\Services\Operations\SharedOperationsService;
use App\Support\Operations\MeasurementUnitCatalog;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceWideAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SharedOperationsController extends Controller
{
    public function __construct(
        private readonly SharedOperationsService $operations,
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly WorkspaceWideAccess $workspaceWideAccess,
    ) {}

    public function dashboard(Request $request, int $workspace): Response
    {
        $inventory = $this->operations->pageData($workspace, $request->user(), 'inventory');
        $purchasing = $this->operations->pageData($workspace, $request->user(), 'purchasing');

        $inventoryRecords = $inventory['records'];
        $purchaseOrders = $purchasing['records']['orders'];
        $salesOrders = $inventoryRecords['orders'];

        $tenant = $this->currentTenant->require();
        $role = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace)
            ->where('user_id', $request->user()->getKey())
            ->where('status', 'active')
            ->value('role');

        $canViewApiTokens = $role !== null
            && $this->permissions->allows((string) $role, 'operations.view', $workspace);
        $canManageCustomerModules = $role !== null
            && $this->permissions->allows((string) $role, 'operations.manage', $workspace);

        if ($canManageCustomerModules) {
            try {
                $this->workspaceWideAccess->assert(
                    (int) $tenant->getKey(),
                    $workspace,
                    (int) $request->user()->getKey(),
                    (string) $role,
                );
            } catch (AuthorizationException) {
                $canManageCustomerModules = false;
            }
        }

        return Inertia::render('workspaces/operations/index', [
            'workspace' => $inventory['workspace'],
            'canManage' => $inventory['canManage'],
            'canManageInventory' => $inventory['canManageInventory'],
            'guideCounts' => $inventory['guideCounts'],
            'canManageCustomerModules' => $canManageCustomerModules,
            'canViewApiTokens' => $canViewApiTokens,
            'metrics' => [
                'products' => $inventoryRecords['products']->total(),
                'warehouses' => $inventoryRecords['warehouses']->count(),
                'stockLines' => $inventoryRecords['balances']->total(),
                'salesOrders' => $salesOrders->total(),
                'purchaseOrders' => $purchaseOrders->total(),
            ],
            'recentSales' => array_slice($salesOrders->items(), 0, 5),
            'recentPurchases' => array_slice($purchaseOrders->items(), 0, 5),
            'recentMovements' => array_slice($inventoryRecords['movements']->items(), 0, 6),
        ]);
    }

    public function index(Request $request, int $workspace, string $section): Response
    {
        abort_unless(in_array($section, ['parties', 'catalog', 'inventory', 'purchasing', 'sales', 'cash-register', 'pos'], true), 404);

        return Inertia::render('workspaces/operations/'.$section.'/index',
            $this->operations->pageData($workspace, $request->user(), $section, $request->only('search', 'status')));
    }

    public function storePage(Request $request, int $workspace, ?string $page = null): Response
    {
        $pages = [
            'overview' => ['component' => 'verticals/store/live/index', 'section' => 'catalog'],
            'products' => ['component' => 'verticals/store/live/products/index', 'section' => 'catalog'],
            'inventory' => ['component' => 'verticals/store/live/inventory/index', 'section' => 'inventory'],
            'purchases' => ['component' => 'verticals/store/live/purchases/index', 'section' => 'purchasing'],
            'sales' => ['component' => 'verticals/store/live/sales/index', 'section' => 'pos'],
            'returns' => ['component' => 'verticals/store/live/sales/index', 'section' => 'sales'],
            'orders' => ['component' => 'verticals/store/live/orders/index', 'section' => 'sales'],
            'customers' => ['component' => 'verticals/store/live/customers/index', 'section' => 'parties'],
            'suppliers' => ['component' => 'verticals/store/live/suppliers/index', 'section' => 'parties'],
        ];
        $page ??= 'overview';
        abort_unless(isset($pages[$page]), 404);

        $definition = $pages[$page];
        $filters = $request->only('search', 'status');

        if ($page === 'customers') {
            $filters['party_kind'] = 'customer';
        } elseif ($page === 'suppliers') {
            $filters['party_kind'] = 'supplier';
        }

        return Inertia::render(
            $definition['component'],
            $this->operations->pageData($workspace, $request->user(), $definition['section'], $filters),
        );
    }

    public function storeParty(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'type' => ['required', Rule::in(['customer', 'supplier', 'both'])],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
        ]);
        $this->operations->storeParty($workspace, $request->user(), $data);

        return back()->with('success', 'طرف تجاری ثبت شد.');
    }

    public function updateParty(Request $request, int $workspace, int $party): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'type' => ['required', Rule::in(['customer', 'supplier', 'both'])],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $this->operations->updateParty($workspace, $party, $request->user(), $data);

        return back()->with('success', 'اطلاعات طرف تجاری به‌روزرسانی شد.');
    }

    public function partyStatus(Request $request, int $workspace, int $party): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        $this->operations->setPartyStatus($workspace, $party, $request->user(), $data['status']);

        return back()->with('success', 'وضعیت طرف تجاری تغییر کرد.');
    }

    private function productRules(): array
    {
        return [
            'barcode' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'attributes' => ['nullable', 'array', 'max:20'],
            'attributes.*' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in(['product', 'service'])],
            'unit' => ['required_without:unit_id', 'nullable', 'string', 'max:32'],
            'unit_id' => ['required_without:unit', 'nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer'],
            'track_inventory' => ['sometimes', 'boolean'],
            'tracking_mode' => ['sometimes', 'required', Rule::in(['none', 'lot', 'serial'])],
            'requires_expiry_date' => ['sometimes', 'boolean'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'expected_revision' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }

    public function storeProduct(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate($this->productRules());
        if ($data['type'] === 'service' && ($data['track_inventory'] ?? false)) {
            return back()->withErrors(['track_inventory' => 'خدمت بدون موجودی تعریف می‌شود.']);
        }
        if (
            ($data['type'] === 'service' || ! ($data['track_inventory'] ?? true))
            && (($data['tracking_mode'] ?? 'none') !== 'none' || ($data['requires_expiry_date'] ?? false))
        ) {
            return back()->withErrors(['tracking_mode' => 'خدمت یا کالای بدون کنترل موجودی نمی‌تواند رهگیری بچ/سریال داشته باشد.']);
        }
        $this->operations->storeProduct($workspace, $request->user(), $data);

        return back()->with('success', 'کالا یا خدمت ثبت شد.');
    }

    public function storeUnit(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:32'],
            'symbol' => ['nullable', 'string', 'max:24'],
            'category' => ['required', Rule::in(['mass', 'count', 'packaging', 'volume', 'length', 'area', 'custom'])],
            'ucum_code' => ['nullable', 'string', 'max:32', Rule::in(array_keys(MeasurementUnitCatalog::ucumDimensions()))],
            'description' => ['nullable', 'string', 'max:1000'],
            'factor_to_base' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);
        $this->operations->storeUnit($workspace, $request->user(), $data);

        return back()->with('success', 'واحد اندازه‌گیری ثبت شد.');
    }

    public function storeProductUnitConversion(Request $request, int $workspace, int $product): RedirectResponse
    {
        $data = $request->validate([
            'from_unit_id' => ['required', 'integer', 'min:1'],
            'purpose' => ['required', Rule::in(['purchase', 'sales', 'consumption', 'inventory', 'all'])],
            'factor' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);
        $this->operations->storeProductUnitConversion($workspace, $product, $request->user(), $data);

        return back()->with('success', 'ضریب تبدیل اختصاصی کالا ذخیره شد.');
    }

    public function updateUnit(Request $request, int $workspace, int $unit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:32'],
            'symbol' => ['nullable', 'string', 'max:24'],
            'category' => ['required', Rule::in(['mass', 'count', 'packaging', 'volume', 'length', 'area', 'custom'])],
            'ucum_code' => ['nullable', 'string', 'max:32', Rule::in(array_keys(MeasurementUnitCatalog::ucumDimensions()))],
            'description' => ['nullable', 'string', 'max:1000'],
            'factor_to_base' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);
        $this->operations->updateUnit($workspace, $unit, $request->user(), $data);

        return back()->with('success', 'واحد اندازه‌گیری به‌روزرسانی شد.');
    }

    public function unitStatus(Request $request, int $workspace, int $unit): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        $this->operations->setUnitStatus($workspace, $unit, $request->user(), $data['status']);

        return back()->with('success', 'وضعیت واحد اندازه‌گیری تغییر کرد.');
    }

    public function storeCategory(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $this->operations->storeCategory($workspace, $request->user(), $data['name']);

        return back()->with('success', 'دسته‌بندی ثبت شد.');
    }

    public function updateProduct(Request $request, int $workspace, int $product): RedirectResponse
    {
        $rules = $this->productRules();
        $rules['expected_revision'] = ['required', 'integer', 'min:1'];
        $data = $request->validate($rules);
        if ($data['type'] === 'service' && ($data['track_inventory'] ?? false)) {

            return back()->withErrors(['track_inventory' => 'خدمت بدون موجودی تعریف می‌شود.']);
        }
        $this->operations->updateProduct($workspace, $product, $request->user(), $data);

        return back()->with('success', 'اطلاعات کالا یا خدمت به‌روزرسانی شد.');
    }

    public function updateCategory(Request $request, int $workspace, int $category): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $this->operations->updateCategory($workspace, $category, $request->user(), $data['name']);

        return back()->with('success', 'دسته‌بندی به‌روزرسانی شد.');
    }

    public function categoryStatus(Request $request, int $workspace, int $category): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        $this->operations->setCategoryStatus($workspace, $category, $request->user(), $data['status']);

        return back()->with('success', 'وضعیت دسته‌بندی تغییر کرد.');
    }

    public function productStatus(Request $request, int $workspace, int $product): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        $this->operations->setProductStatus($workspace, $product, $request->user(), $data['status']);

        return back()->with('success', 'وضعیت کالا یا خدمت تغییر کرد.');
    }

    public function storeWarehouse(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $this->operations->storeWarehouse($workspace, $request->user(), $data);

        return back()->with('success', 'انبار ثبت شد.');
    }

    private function warehouseRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'branch_id' => ['nullable', 'integer'],
        ];
    }

    public function updateWarehouse(Request $request, int $workspace, int $warehouse): RedirectResponse
    {
        $this->operations->updateWarehouse($workspace, $warehouse, $request->user(), $request->validate($this->warehouseRules()));

        return back()->with('success', 'اطلاعات انبار به‌روزرسانی شد.');
    }

    public function warehouseStatus(Request $request, int $workspace, int $warehouse): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        $this->operations->setWarehouseStatus($workspace, $warehouse, $request->user(), $data['status']);

        return back()->with('success', 'وضعیت انبار تغییر کرد.');
    }

    public function storeInventoryReorderPolicy(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'product_id' => ['required', 'integer', 'min:1'],
            'minimum_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'target_quantity' => ['required', 'numeric', 'gt:minimum_quantity', 'decimal:0,4'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $this->operations->saveInventoryReorderPolicy($workspace, $request->user(), $data);
        return back()->with('success', 'سیاست هشدار سفارش مجدد ذخیره شد؛ هیچ سفارش خرید یا گردش موجودی ایجاد نشد.');
    }

    public function updateInventoryReorderPolicy(Request $request, int $workspace, int $policy): RedirectResponse
    {
        $data = $request->validate([
            'minimum_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'target_quantity' => ['required', 'numeric', 'gt:minimum_quantity', 'decimal:0,4'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $this->operations->saveInventoryReorderPolicy($workspace, $request->user(), $data, $policy);
        return back()->with('success', 'سیاست هشدار سفارش مجدد به‌روزرسانی شد.');
    }
    public function adjustInventory(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'opening_valuation' => ['sometimes', 'boolean'],
            'quantity' => ['nullable', 'required_unless:opening_valuation,1', 'numeric', 'gt:0', 'decimal:0,4'],
            'lot_number' => ['nullable', 'string', 'max:100'],
            'serial_numbers' => ['nullable', 'array', 'max:1000'],
            'serial_numbers.*' => ['required', 'string', 'min:1', 'max:100', 'distinct'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'unit_cost' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4', 'required_with:currency', 'required_if:opening_valuation,1'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/', 'required_with:unit_cost', 'required_if:opening_valuation,1'],
            'reason' => ['nullable', 'string', 'min:3', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $this->operations->adjustInventory($workspace, $request->user(), $data);

        return back()->with('success', 'گردش موجودی ثبت شد.');
    }

    public function transferInventory(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'from_warehouse_id' => ['required', 'integer'],
            'to_warehouse_id' => ['required', 'integer', 'different:from_warehouse_id'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'reason' => ['nullable', 'string', 'min:3', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $this->operations->transferInventory($workspace, $request->user(), $data);

        return back()->with('success', 'انتقال موجودی ثبت شد.');
    }

    public function reserveManualInventory(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:100'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'items.*.lot_number' => ['nullable', 'string', 'max:100'],
            'items.*.serial_numbers' => ['nullable', 'array', 'max:500'],
            'items.*.serial_numbers.*' => ['required', 'string', 'min:1', 'max:100', 'distinct'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $this->operations->reserveManualInventory($workspace, $request->user(), $data);

        return back()->with('success', 'رزرو مستقل موجودی ثبت شد.');
    }

    public function releaseManualInventoryReservation(
        Request $request,
        int $workspace,
        int $reservation,
    ): RedirectResponse {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $this->operations->releaseManualInventoryReservation(
            $workspace,
            $reservation,
            $request->user(),
            $data['idempotency_key'],
        );

        return back()->with('success', 'رزرو موجودی آزاد شد.');
    }

    public function consumeManualInventoryReservation(
        Request $request,
        int $workspace,
        int $reservation,
    ): RedirectResponse {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $this->operations->consumeManualInventoryReservation(
            $workspace,
            $reservation,
            $request->user(),
            $data['idempotency_key'],
        );

        return back()->with('success', 'رزرو موجودی مصرف و از دفتر گردش ثبت شد.');
    }

    public function exportStagedStocktakeTemplate(
        Request $request,
        int $workspace,
        int $session,
    ): StreamedResponse {
        $template = $this->operations->stagedStocktakeTemplateData($workspace, $session, $request->user());

        return response()->streamDownload(function () use ($template): void {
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

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                'product_id',
                'round_number',
                'sku',
                'product_name',
                'unit_name',
                'unit_symbol',
                'counted_quantity',
                'note',
            ]);

            foreach ($template['items'] as $item) {
                fputcsv($stream, [
                    (int) $item['productId'],
                    (int) $item['roundNumber'],
                    $safe($item['sku']),
                    $safe($item['productName']),
                    $safe($item['unitName']),
                    $safe($item['unitSymbol']),
                    '',
                    '',
                ]);
            }

            fclose($stream);
        }, 'stocktake-'.$session.'-round-'.$template['session']['activeRound'].'-template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function importStagedStocktakeCounts(Request $request, int $workspace, int $session): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $file = $request->file('file');
        $filePath = $file?->getRealPath();

        if (! is_string($filePath) || $filePath === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'file' => 'مسیر موقت فایل شمارش در دسترس نیست.',
            ]);
        }

        $format = strtolower((string) $file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $count = $this->operations->importStagedStocktakeCounts(
            $workspace,
            $session,
            $request->user(),
            $filePath,
            $format,
            $data['idempotency_key'],
        );

        return back()->with('success', $count.' قلم در دور فعال وارد شد؛ موجودی تا نهایی‌سازی مدیر تغییر نمی‌کند.');
    }

    public function previewStagedStocktakeCounts(Request $request, int $workspace, int $session): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $file = $request->file('file');
        $filePath = $file?->getRealPath();

        if (! is_string($filePath) || $filePath === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'file' => 'مسیر موقت فایل شمارش در دسترس نیست.',
            ]);
        }

        $format = strtolower((string) $file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $preview = $this->operations->importStagedStocktakeCounts(
            $workspace,
            $session,
            $request->user(),
            $filePath,
            $format,
            $data['idempotency_key'],
            true,
        );

        if (! is_array($preview)) {
            throw new \LogicException('Stocktake preview did not return a preview result.');
        }

        return back()->with('staged_stocktake_import_preview', $preview);
    }

    public function stagedStocktakes(Request $request, int $workspace): Response
    {
        return Inertia::render(
            'workspaces/operations/stocktakes/index',
            $this->operations->stagedStocktakeIndexData($workspace, $request->user()),
        );
    }

    public function showStagedStocktake(Request $request, int $workspace, int $session): Response
    {
        $filters = $request->validate([
            'scan' => ['nullable', 'string', 'max:100'],
        ]);
        $data = $this->operations->stagedStocktakeShowData(
            $workspace,
            $session,
            $request->user(),
            $filters['scan'] ?? null,
        );
        $data['importPreview'] = $request->session()->get('staged_stocktake_import_preview');

        return Inertia::render('workspaces/operations/stocktakes/show', $data);
    }

    public function storeStagedStocktake(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'rounds_required' => ['required', 'integer', Rule::in([1, 2, 3])],
            'count_basis' => ['nullable', 'string', Rule::in(['all_tracked', 'non_zero_stock'])],
            'variance_threshold_percentage' => ['nullable', 'numeric', 'gte:0', 'lte:1000', 'decimal:0,2'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $sessionId = $this->operations->createStagedStocktake($workspace, $request->user(), $data);

        return redirect()->route('workspaces.operations.inventory.stocktakes.staged.show', [
            'workspace' => $workspace,
            'session' => $sessionId,
        ])->with('success', 'جلسه شمارش مرحله‌ای ایجاد شد؛ موجودی هنوز تغییری نکرده است.');
    }

    public function recordStagedStocktakeCount(
        Request $request,
        int $workspace,
        int $session,
        int $item,
    ): RedirectResponse {
        $data = $request->validate([
            'counted_quantity' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $this->operations->recordStagedStocktakeCount($workspace, $session, $item, $request->user(), $data);

        return back()->with('success', 'شمارش این قلم ثبت شد؛ مقادیر دورهای دیگر پنهان می‌مانند.');
    }

    public function completeStagedStocktakeRound(Request $request, int $workspace, int $session): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
        ]);

        $this->operations->completeStagedStocktakeRound(
            $workspace,
            $session,
            $request->user(),
            (int) $data['revision'],
        );

        return back()->with('success', 'دور شمارش بسته شد.');
    }

    public function approveStagedStocktakeItem(
        Request $request,
        int $workspace,
        int $session,
        int $item,
    ): RedirectResponse {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'final_quantity' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
            'final_note' => ['required', 'string', 'min:3', 'max:500'],
            'lot_number' => ['nullable', 'string', 'max:100'],
            'serial_numbers' => ['nullable', 'array', 'max:1000'],
            'serial_numbers.*' => ['required', 'string', 'min:1', 'max:100', 'distinct'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $this->operations->approveStagedStocktakeItem($workspace, $session, $item, $request->user(), $data);

        return back()->with('success', 'نتیجه شمارش این قلم بازبینی و تأیید شد؛ هنوز تعدیل موجودی انجام نشده است.');
    }

    public function completeStagedStocktake(Request $request, int $workspace, int $session): RedirectResponse
    {
        $this->operations->completeStagedStocktake($workspace, $session, $request->user());

        return back()->with('success', 'تمام اختلاف‌ها در یک تراکنش نهایی و در دفتر گردش ثبت شدند.');
    }

    public function cancelStagedStocktake(Request $request, int $workspace, int $session): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $this->operations->cancelStagedStocktake($workspace, $session, $request->user(), $data['reason']);

        return back()->with('success', 'جلسه لغو شد؛ موجودی و سوابق شمارش حفظ شدند.');
    }

    public function recordStocktake(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.counted_quantity' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
            'items.*.lot_number' => ['nullable', 'string', 'max:100'],
            'items.*.serial_numbers' => ['nullable', 'array', 'max:1000'],
            'items.*.serial_numbers.*' => ['required', 'string', 'min:1', 'max:100', 'distinct'],
            'items.*.expires_on' => ['nullable', 'date_format:Y-m-d'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
        ]);
        $this->operations->recordStocktake($workspace, $request->user(), $data);

        return back()->with('success', 'موجودی‌گیری و اختلاف‌های موجودی ثبت شد.');
    }

    private function weightRules(string $prefix = 'items.*.'): array
    {
        return [
            $prefix.'weight_method' => ['nullable', Rule::in(['gross_tare', 'net'])],
            $prefix.'weight_unit' => ['nullable', 'string', 'max:12'],
            $prefix.'gross_weight' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            $prefix.'tare_weight' => ['nullable', 'numeric', 'gte:0', 'decimal:0,4'],
            $prefix.'net_weight' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
        ];
    }

    private function orderRules(): array
    {
        return [
            'party_id' => ['nullable', 'integer'],
            'warehouse_id' => ['required', 'integer'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'idempotency_key' => ['required', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required_without:items.*.weight_method', 'nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'items.*.unit_price' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
            ...$this->weightRules(),
        ];
    }

    public function updatePurchaseItemWeight(Request $request, int $workspace, int $order, int $item): RedirectResponse
    {
        $data = $request->validate([
            'weight_method' => ['required', Rule::in(['gross_tare', 'net'])],
            'weight_unit' => ['required', 'string', 'max:12'],
            'gross_weight' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'tare_weight' => ['nullable', 'numeric', 'gte:0', 'decimal:0,4'],
            'net_weight' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $this->operations->updateOrderItemWeight($workspace, $order, $item, $request->user(), 'purchase', $data);

        return back()->with('success', 'وزن قلم سفارش خرید به‌روزرسانی شد.');
    }

    public function updateSaleItemWeight(Request $request, int $workspace, int $order, int $item): RedirectResponse
    {
        $data = $request->validate([
            'weight_method' => ['required', Rule::in(['gross_tare', 'net'])],
            'weight_unit' => ['required', 'string', 'max:12'],
            'gross_weight' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'tare_weight' => ['nullable', 'numeric', 'gte:0', 'decimal:0,4'],
            'net_weight' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $this->operations->updateOrderItemWeight($workspace, $order, $item, $request->user(), 'sale', $data);

        return back()->with('success', 'وزن قلم سفارش فروش به‌روزرسانی شد.');
    }

    public function createPurchase(Request $request, int $workspace): RedirectResponse
    {
        $this->operations->createPurchase($workspace, $request->user(), $request->validate($this->orderRules()));

        return back()->with('success', 'پیش‌نویس سفارش خرید ایجاد شد.');
    }

    public function receivePurchase(Request $request, int $workspace, int $order): RedirectResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.order_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required_without:items.*.weight_method', 'nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'items.*.lot_number' => ['nullable', 'string', 'max:100'],
            'items.*.serial_numbers' => ['nullable', 'array', 'max:1000'],
            'items.*.serial_numbers.*' => ['required', 'string', 'min:1', 'max:100', 'distinct'],
            'items.*.expires_on' => ['nullable', 'date_format:Y-m-d'],
            ...$this->weightRules(),
        ]);
        $this->operations->receivePurchase($workspace, $order, $request->user(), $data);

        return back()->with('success', 'دریافت کالا ثبت شد.');
    }

    private function returnRules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'reason' => ['required', 'string', 'min:2', 'max:180'],
            'refund_amount' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['nullable', 'integer', 'required_with:refund_amount'],
            'category_id' => ['nullable', 'integer', 'required_with:refund_amount'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.order_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ];
    }

    public function returnPurchase(Request $request, int $workspace, int $order): RedirectResponse
    {
        $this->operations->returnPurchase($workspace, $order, $request->user(), $request->validate($this->returnRules()));

        return back()->with('success', 'برگشت خرید ثبت شد.');
    }

    public function returnSale(Request $request, int $workspace, int $order): RedirectResponse
    {
        $this->operations->returnSale($workspace, $order, $request->user(), $request->validate($this->returnRules()));

        return back()->with('success', 'برگشت فروش ثبت شد.');
    }

    public function createSale(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            ...$this->orderRules(),
            'price_list_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $this->operations->createSale($workspace, $request->user(), $data);

        return back()->with('success', 'پیش‌نویس فروش ایجاد شد.');
    }

    public function postSale(Request $request, int $workspace, int $order): RedirectResponse
    {
        $data = $request->validate([
            'payment_amount' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['nullable', 'integer', 'required_with:payment_amount'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'loyalty_points_redeemed' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ]);
        $this->operations->postSale($workspace, $order, $request->user(), $data);

        return back()->with('success', 'فروش نهایی شد.');
    }

    public function postPosSale(Request $request, int $workspace, int $order): RedirectResponse
    {
        $data = $request->validate([
            'payment_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['required', 'integer'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'loyalty_points_redeemed' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ]);
        $this->operations->postSale($workspace, $order, $request->user(), $data);

        return back()->with('success', 'فروش POS و دریافت آن ثبت شد.');
    }

    public function openShift(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'opening_amount' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
        ]);
        $this->operations->openShift($workspace, $request->user(), $data);

        return back()->with('success', 'شیفت صندوق آغاز شد.');
    }

    public function cashMovement(Request $request, int $workspace, int $shift): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(['in', 'out'])],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'category_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:180'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $this->operations->cashMovement($workspace, $shift, $request->user(), $data);

        return back()->with('success', 'دریافت یا پرداخت صندوق ثبت شد.');
    }

    public function closeShift(Request $request, int $workspace, int $shift): RedirectResponse
    {
        $data = $request->validate(['closing_amount' => ['required', 'numeric', 'gte:0', 'decimal:0,4']]);
        $this->operations->closeShift($workspace, $shift, $request->user(), $data);

        return back()->with('success', 'شیفت صندوق بسته شد.');
    }
}
