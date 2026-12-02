<?php

namespace App\Http\Controllers\Workspaces\Operations;

use App\Http\Controllers\Controller;
use App\Services\Operations\SharedOperationsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SharedOperationsController extends Controller
{
    public function __construct(private readonly SharedOperationsService $operations) {}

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
            'orders' => ['component' => 'verticals/store/live/orders/index', 'section' => 'sales'],
            'customers' => ['component' => 'verticals/store/live/customers/index', 'section' => 'parties'],
            'suppliers' => ['component' => 'verticals/store/live/suppliers/index', 'section' => 'parties'],
        ];
        $page ??= 'overview';
        abort_unless(isset($pages[$page]), 404);

        $definition = $pages[$page];

        return Inertia::render(
            $definition['component'],
            $this->operations->pageData($workspace, $request->user(), $definition['section'], $request->only('search', 'status')),
        );
    }

    public function storeParty(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'code' => ['nullable', 'string', 'max:64'],
            'type' => ['required', Rule::in(['customer', 'supplier', 'both'])],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
        ]);
        $this->operations->storeParty($workspace, $request->user(), $data);
        return back()->with('success', 'طرف تجاری ثبت شد.');
    }

    public function partyStatus(Request $request, int $workspace, int $party): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        $this->operations->setPartyStatus($workspace, $party, $request->user(), $data['status']);
        return back()->with('success', 'وضعیت طرف تجاری تغییر کرد.');
    }

    public function storeProduct(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:180'],
            'type' => ['required', Rule::in(['product', 'service'])],
            'unit' => ['required', 'string', 'max:32'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'attributes' => ['sometimes', 'array', 'max:20'],
            'attributes.*' => ['required'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'track_inventory' => ['sometimes', 'boolean'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        if ($data['type'] === 'service' && ($data['track_inventory'] ?? false)) {
            return back()->withErrors(['track_inventory' => 'خدمت بدون موجودی تعریف می‌شود.']);
        }
        $productId = $this->operations->storeProduct($workspace, $request->user(), $data);
        return back()->with('success', 'کالا یا خدمت ثبت شد.')->with('created_product_id', $productId);
    }

    public function storeCategory(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $this->operations->storeCategory($workspace, $request->user(), $data['name']);
        return back()->with('success', 'دسته‌بندی ثبت شد.');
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
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $this->operations->storeWarehouse($workspace, $request->user(), $data);
        return back()->with('success', 'انبار ثبت شد.');
    }

    public function adjustInventory(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $this->operations->adjustInventory($workspace, $request->user(), $data);
        return back()->with('success', 'گردش موجودی ثبت شد.');
    }

    public function transferInventory(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'from_warehouse_id' => ['required', 'integer'],
            'to_warehouse_id' => ['required', 'integer', 'different:from_warehouse_id'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $this->operations->transferInventory($workspace, $request->user(), $data);
        return back()->with('success', 'انتقال موجودی ثبت شد.');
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
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'items.*.unit_price' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
        ];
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
            'items.*.order_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);
        $this->operations->receivePurchase($workspace, $order, $request->user(), $data);
        return back()->with('success', 'دریافت کالا ثبت شد.');
    }


    private function returnRules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:180'],
            'refund_amount' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['nullable', 'integer', 'required_with:refund_amount'],
            'category_id' => ['nullable', 'integer', 'required_with:refund_amount'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.order_item_id' => ['required', 'integer'],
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
            'category_id' => ['nullable', 'integer', 'required_with:payment_amount'],
        ]);
        $this->operations->postSale($workspace, $order, $request->user(), $data);
        return back()->with('success', 'فروش نهایی شد.');
    }

    public function postPosSale(Request $request, int $workspace, int $order): RedirectResponse
    {
        $data = $request->validate([
            'payment_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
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
            'idempotency_key' => ['required', 'string', 'max:100'],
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
