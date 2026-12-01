<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Restaurant\RestaurantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RestaurantController extends Controller
{
    public function show(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): Response {
        return Inertia::render(
            'verticals/restaurant/live/index',
            $restaurant->pageData($workspace, $branch, $request->user()),
        );
    }

    public function index(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): JsonResponse {
        return response()->json(
            $restaurant->pageData($workspace, $branch, $request->user()),
        );
    }

    public function storeMenuCategory(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);

        $restaurant->createMenuCategory(
            $workspace,
            $branch,
            $request->user(),
            $data['name'],
            (int) ($data['sort_order'] ?? 0),
        );

        return back()->with('status', 'restaurant-menu-category-created');
    }

    public function storeMenuItem(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
        ]);

        $restaurant->createMenuItem($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'restaurant-menu-item-created');
    }

    public function storeModifierGroup(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'min_selections' => ['required', 'integer', 'min:0', 'max:20'],
            'max_selections' => ['required', 'integer', 'min:1', 'max:20', 'gte:min_selections'],
        ]);

        $restaurant->createModifierGroup(
            $workspace,
            $branch,
            $request->user(),
            $data['name'],
            (int) $data['min_selections'],
            (int) $data['max_selections'],
        );

        return back()->with('status', 'restaurant-modifier-group-created');
    }

    public function storeModifier(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'group_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:120'],
            'price_delta' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
        ]);

        $restaurant->createModifier(
            $workspace,
            $branch,
            $request->user(),
            (int) $data['group_id'],
            $data['name'],
            (string) $data['price_delta'],
        );

        return back()->with('status', 'restaurant-modifier-created');
    }

    public function attachModifierGroup(
        Request $request,
        int $workspace,
        int $branch,
        int $menuItem,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'group_id' => ['required', 'integer', 'min:1'],
        ]);

        $restaurant->attachModifierGroup(
            $workspace,
            $branch,
            $request->user(),
            $menuItem,
            (int) $data['group_id'],
        );

        return back()->with('status', 'restaurant-modifier-group-attached');
    }

    public function storeDiningArea(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $restaurant->createDiningArea(
            $workspace,
            $branch,
            $request->user(),
            $data['name'],
        );

        return back()->with('status', 'restaurant-dining-area-created');
    }

    public function storeDiningTable(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'area_id' => ['required', 'integer', 'min:1'],
            'table_number' => ['required', 'string', 'max:32'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $restaurant->createDiningTable(
            $workspace,
            $branch,
            $request->user(),
            (int) $data['area_id'],
            $data['table_number'],
            (int) $data['capacity'],
        );

        return back()->with('status', 'restaurant-dining-table-created');
    }

    public function storeOrder(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['dine_in', 'takeaway', 'delivery'])],
            'table_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.menu_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'items.*.modifier_ids' => ['sometimes', 'array', 'max:20'],
            'items.*.modifier_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $orderId = $restaurant->createOrder(
            $workspace,
            $branch,
            $request->user(),
            $data,
        );

        return back()->with('status', 'restaurant-order-created')->with('created_order_id', $orderId);
    }

    public function settleOrder(
        Request $request,
        int $workspace,
        int $branch,
        int $order,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'category_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $restaurant->settleOrder(
            $workspace,
            $branch,
            $order,
            $request->user(),
            (int) $data['financial_account_id'],
            (int) $data['category_id'],
            $data['idempotency_key'],
        );

        return back()->with('success', 'تسویه سفارش در دفترکل ثبت شد.');
    }

    public function transitionOrder(
        Request $request,
        int $workspace,
        int $branch,
        int $order,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'expected_status' => ['required', Rule::in(['submitted', 'confirmed', 'preparing', 'ready', 'completed', 'cancelled'])],
            'next_status' => ['required', Rule::in(['confirmed', 'preparing', 'ready', 'completed', 'cancelled'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);

        $restaurant->transitionOrder(
            $workspace,
            $branch,
            $order,
            $request->user(),
            $data,
        );

        return back()->with('status', 'restaurant-order-status-updated');
    }
}
