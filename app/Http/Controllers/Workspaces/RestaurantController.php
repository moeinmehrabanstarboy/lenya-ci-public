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
    public function workspaceEntry(
        Request $request,
        int $workspace,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $branchId = $restaurant->workspaceEntryBranchId($workspace, $request->user());

        if ($branchId === null) {
            return redirect()->route('workspaces.branches.index', [
                'workspace' => $workspace,
            ]);
        }

        return redirect()->route('workspaces.restaurant.show', [
            'workspace' => $workspace,
            'branch' => $branchId,
        ]);
    }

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

    public function menuPage(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): Response {
        return Inertia::render(
            'verticals/restaurant/menu/index',
            array_merge($restaurant->pageData($workspace, $branch, $request->user()), [
                'pageMode' => 'menu',
            ]),
        );
    }

    public function floorPage(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): Response {
        return Inertia::render(
            'verticals/restaurant/floor/index',
            array_merge($restaurant->pageData($workspace, $branch, $request->user()), [
                'pageMode' => 'floor',
            ]),
        );
    }

    public function billingPage(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): Response {
        return Inertia::render(
            'verticals/restaurant/billing/index',
            array_merge($restaurant->pageData($workspace, $branch, $request->user()), [
                'pageMode' => 'billing',
            ]),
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

    public function updateMenuEntity(
        Request $request,
        int $workspace,
        int $branch,
        string $subject,
        int $subjectId,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $subjectType = match ($subject) {
            'categories' => 'menu_category',
            'items' => 'menu_item',
            'modifier-groups' => 'modifier_group',
            'modifiers' => 'modifier',
            default => abort(404),
        };

        $rules = match ($subjectType) {
            'menu_category' => [
                'name' => ['required', 'string', 'max:120'],
                'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            ],
            'menu_item' => [
                'category_id' => ['required', 'integer', 'min:1'],
                'name' => ['required', 'string', 'max:160'],
                'description' => ['nullable', 'string', 'max:2000'],
                'price' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
            ],
            'modifier_group' => [
                'name' => ['required', 'string', 'max:120'],
                'min_selections' => ['required', 'integer', 'min:0', 'max:20'],
                'max_selections' => ['required', 'integer', 'min:1', 'max:20'],
            ],
            'modifier' => [
                'group_id' => ['required', 'integer', 'min:1'],
                'name' => ['required', 'string', 'max:120'],
                'price_delta' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
            ],
        };

        $data = $request->validate([
            ...$rules,
            'expected_revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $restaurant->updateMenuEntity(
            $workspace,
            $branch,
            $request->user(),
            $subjectType,
            $subjectId,
            (int) $data['expected_revision'],
            $data,
        );

        return back()->with('status', 'restaurant-menu-entity-updated');
    }

    public function updateDiningTable(
        Request $request,
        int $workspace,
        int $branch,
        int $table,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'area_id' => ['required', 'integer', 'min:1'],
            'table_number' => ['required', 'string', 'max:32'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $restaurant->updateDiningTable(
            $workspace,
            $branch,
            $table,
            $request->user(),
            (int) $data['expected_revision'],
            $data,
        );

        return back()->with('status', 'restaurant-dining-table-updated');
    }

    public function transitionMenuState(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'subject_type' => ['required', Rule::in(['menu_category', 'menu_item', 'modifier_group', 'modifier'])],
            'subject_id' => ['required', 'integer', 'min:1'],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'next_state' => ['required', Rule::in(['active', 'inactive', 'available', 'unavailable'])],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $restaurant->transitionMenuState(
            $workspace,
            $branch,
            $request->user(),
            $data['subject_type'],
            (int) $data['subject_id'],
            (int) $data['expected_revision'],
            $data['next_state'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'restaurant-menu-state-updated');
    }

    public function transitionDiningTableStatus(
        Request $request,
        int $workspace,
        int $branch,
        int $table,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'next_status' => ['required', Rule::in(['available', 'out_of_service'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $restaurant->transitionDiningTableStatus(
            $workspace,
            $branch,
            $table,
            $request->user(),
            (int) $data['expected_revision'],
            $data['next_status'],
            $data['idempotency_key'],
            $data['reason'] ?? null,
        );

        return back()->with('status', 'restaurant-dining-table-status-updated');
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

    public function saveInventoryWarehouse(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'min:1'],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $restaurant->setInventoryWarehouse(
            $workspace,
            $branch,
            $request->user(),
            (int) $data['warehouse_id'],
            (int) $data['expected_revision'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'restaurant-inventory-warehouse-assigned');
    }

    public function previewMenuItemRecipeAvailability(
        Request $request,
        int $workspace,
        int $branch,
        int $menuItem,
        RestaurantService $restaurant,
    ): JsonResponse {
        $data = $request->validate([
            'servings' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);

        return response()->json($restaurant->previewMenuItemRecipeAvailability(
            $workspace,
            $branch,
            $menuItem,
            (int) $data['servings'],
            $request->user(),
        ));
    }

    public function saveMenuItemRecipe(
        Request $request,
        int $workspace,
        int $branch,
        int $menuItem,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:0'],
            'is_active' => ['required', 'boolean'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'ingredients' => ['required', 'array', 'max:50'],
            'ingredients.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'ingredients.*.quantity_per_serving' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $restaurant->saveMenuItemRecipe(
            $workspace,
            $branch,
            $menuItem,
            $request->user(),
            $data,
        );

        return back()->with('status', 'restaurant-menu-recipe-saved');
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
            'reservation_id' => ['nullable', 'integer', 'min:1'],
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

    public function createBills(
        Request $request,
        int $workspace,
        int $branch,
        int $order,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'bills' => ['required', 'array', 'min:1', 'max:50'],
            'bills.*.label' => ['required', 'string', 'max:100'],
            'bills.*.discount_type' => ['required', Rule::in(['none', 'fixed', 'percent'])],
            'bills.*.discount_value' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
            'bills.*.tax_rate' => ['required', 'numeric', 'gte:0', 'lte:100', 'decimal:0,4'],
            'bills.*.items' => ['required', 'array', 'min:1', 'max:100'],
            'bills.*.items.*.order_item_id' => ['required', 'integer', 'min:1'],
            'bills.*.items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $restaurant->createBillBatch($workspace, $branch, $order, $request->user(), $data);

        return back()->with('success', 'فاکتورهای تفکیکی با مبلغ تخفیف و مالیات ثبت‌شده صادر شدند.');
    }

    public function payBill(
        Request $request,
        int $workspace,
        int $branch,
        int $order,
        int $bill,
        RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'category_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $restaurant->settleBill(
            $workspace,
            $branch,
            $order,
            $bill,
            $request->user(),
            (int) $data['financial_account_id'],
            (int) $data['category_id'],
            (string) $data['amount'],
            $data['idempotency_key'],
        );

        return back()->with('success', 'پرداخت فاکتور در دفترکل ثبت شد.');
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

    public function ordersPage(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): Response {
        return Inertia::render(
            'verticals/restaurant/orders/index',
            $restaurant->kitchenQueueData($workspace, $branch, $request->user()),
        );
    }

    public function kitchenQueue(
        Request $request,
        int $workspace,
        int $branch,
        RestaurantService $restaurant,
    ): JsonResponse {
        return response()->json(
            $restaurant->kitchenQueueData($workspace, $branch, $request->user()),
        );
    }

    public function reservationsPage(
        Request $request, int $workspace, int $branch, RestaurantService $restaurant,
    ): Response {
        return Inertia::render(
            'verticals/restaurant/reservations/index',
            $restaurant->reservationsData($workspace, $branch, $request->user()),
        );
    }

    public function reservationsData(
        Request $request, int $workspace, int $branch, RestaurantService $restaurant,
    ): JsonResponse {
        return response()->json($restaurant->reservationsData($workspace, $branch, $request->user()));
    }

    public function storeReservation(
        Request $request, int $workspace, int $branch, RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'guest_name' => ['required', 'string', 'max:180'],
            'contact' => ['nullable', 'string', 'max:100'],
            'party_size' => ['required', 'integer', 'min:1', 'max:100'],
            'area_id' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'source' => ['sometimes', Rule::in(['direct', 'phone', 'walk_in', 'online'])],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $id = $restaurant->createReservation($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'restaurant-reservation-created')->with('created_reservation_id', $id);
    }

    public function confirmReservation(
        Request $request, int $workspace, int $branch, int $reservation, RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'table_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $restaurant->confirmReservation(
            $workspace, $branch, $reservation, $request->user(),
            (int) $data['expected_revision'], (int) $data['table_id'], $data['idempotency_key'],
        );

        return back()->with('status', 'restaurant-reservation-confirmed');
    }

    public function transitionReservation(
        Request $request, int $workspace, int $branch, int $reservation, RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'next_status' => ['required', Rule::in(['arrived', 'cancelled', 'no_show'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $restaurant->transitionReservation(
            $workspace, $branch, $reservation, $request->user(),
            (int) $data['expected_revision'], $data['next_status'],
            (string) ($data['reason'] ?? ''), $data['idempotency_key'],
        );

        return back()->with('status', 'restaurant-reservation-status-updated');
    }

    public function waitlistData(
        Request $request, int $workspace, int $branch, RestaurantService $restaurant,
    ): JsonResponse {
        return response()->json($restaurant->waitlistData($workspace, $branch, $request->user()));
    }

    public function storeWaitlistEntry(
        Request $request, int $workspace, int $branch, RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'guest_name' => ['required', 'string', 'max:180'],
            'contact' => ['nullable', 'string', 'max:100'],
            'party_size' => ['required', 'integer', 'min:1', 'max:100'],
            'area_id' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $id = $restaurant->createWaitlistEntry($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'restaurant-waitlist-entry-created')->with('created_waitlist_entry_id', $id);
    }

    public function transitionWaitlistEntry(
        Request $request, int $workspace, int $branch, int $entry, RestaurantService $restaurant,
    ): RedirectResponse {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'next_status' => ['required', Rule::in(['ready', 'cancelled'])],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $restaurant->transitionWaitlistEntry(
            $workspace, $branch, $entry, $request->user(),
            (int) $data['expected_revision'], $data['next_status'],
            (string) ($data['reason'] ?? ''), $data['idempotency_key'],
        );

        return back()->with('status', 'restaurant-waitlist-entry-updated');
    }
}
