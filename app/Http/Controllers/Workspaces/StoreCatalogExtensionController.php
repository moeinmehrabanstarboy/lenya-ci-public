<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Operations\StoreCatalogExtensionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StoreCatalogExtensionController extends Controller
{
    public function index(
        Request $request,
        int $workspace,
        StoreCatalogExtensionService $store,
    ): Response {
        return Inertia::render(
            'verticals/store/variants/index',
            $store->catalogData($workspace, $request->user()),
        );
    }

    public function data(
        Request $request,
        int $workspace,
        StoreCatalogExtensionService $store,
    ): JsonResponse {
        return response()->json($store->catalogData($workspace, $request->user()));
    }

    public function storeVariant(
        Request $request,
        int $workspace,
        int $product,
        StoreCatalogExtensionService $store,
    ): RedirectResponse {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sku' => ['required', 'string', 'max:100'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'attributes' => ['sometimes', 'array', 'max:20'],
            'attributes.*' => ['required'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $id = $store->createVariant($workspace, $product, $request->user(), $data);

        return back()->with('status', 'store-product-variant-created')
            ->with('created_variant_id', $id);
    }

    public function variantStatus(
        Request $request,
        int $workspace,
        int $variant,
        StoreCatalogExtensionService $store,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $store->setVariantStatus(
            $workspace,
            $variant,
            $request->user(),
            (int) $data['expected_revision'],
            $data['status'],
        );

        return back()->with('status', 'store-product-variant-status-updated');
    }

    public function storePriceList(
        Request $request,
        int $workspace,
        StoreCatalogExtensionService $store,
    ): RedirectResponse {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:2', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:150'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $id = $store->createPriceList($workspace, $request->user(), $data);

        return back()->with('status', 'store-price-list-created')
            ->with('created_price_list_id', $id);
    }

    public function setPriceListItem(
        Request $request,
        int $workspace,
        int $priceList,
        int $product,
        StoreCatalogExtensionService $store,
    ): RedirectResponse {
        $data = $request->validate([
            'unit_price' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $store->setPriceListItem(
            $workspace,
            $priceList,
            $product,
            $request->user(),
            (string) $data['unit_price'],
        );

        return back()->with('status', 'store-price-list-item-saved');
    }

    public function reserveStock(
        Request $request,
        int $workspace,
        int $order,
        StoreCatalogExtensionService $store,
    ): RedirectResponse {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $reservations = $store->reserveSaleOrder(
            $workspace,
            $order,
            $request->user(),
            $data['idempotency_key'],
        );

        return back()->with('status', 'store-stock-reservations-created')
            ->with('stock_reservation_count', count($reservations));
    }

    public function releaseStock(
        Request $request,
        int $workspace,
        int $order,
        StoreCatalogExtensionService $store,
    ): RedirectResponse {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $store->releaseSaleOrderReservations(
            $workspace,
            $order,
            $request->user(),
            $data['idempotency_key'],
        );

        return back()->with('status', 'store-stock-reservations-released');
    }
}
