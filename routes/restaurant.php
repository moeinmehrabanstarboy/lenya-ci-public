<?php

use App\Http\Controllers\Workspaces\RestaurantController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,restaurant'])
    ->get('/workspaces/{workspace}/restaurant', [RestaurantController::class, 'workspaceEntry'])
    ->name('workspaces.restaurant.entry');

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,restaurant'])
    ->prefix('/workspaces/{workspace}/branches/{branch}/restaurant')
    ->group(function (): void {
        Route::get('/', [RestaurantController::class, 'show'])
            ->name('workspaces.restaurant.show');

        Route::get('/data', [RestaurantController::class, 'index'])
            ->name('workspaces.restaurant.data');

        // Dedicated legacy routes render server-backed modules with branch-scoped data.
        Route::get('/menu', [RestaurantController::class, 'menuPage'])->name('workspaces.restaurant.menu');
        Route::get('/floor', [RestaurantController::class, 'floorPage'])->name('workspaces.restaurant.floor');
        Route::get('/billing', [RestaurantController::class, 'billingPage'])->name('workspaces.restaurant.billing');

        Route::get('/kitchen/queue', [RestaurantController::class, 'kitchenQueue'])
            ->name('workspaces.restaurant.kitchen.queue');
        Route::get('/orders', [RestaurantController::class, 'ordersPage'])
            ->name('workspaces.restaurant.orders.page');
        Route::patch('/kitchen/orders/{order}/status', [RestaurantController::class, 'transitionOrder'])
            ->middleware('throttle:30,1')->name('workspaces.restaurant.kitchen.orders.status');

        Route::get('/reservations', [RestaurantController::class, 'reservationsPage'])
            ->name('workspaces.restaurant.reservations.page');
        Route::get('/reservations/data', [RestaurantController::class, 'reservationsData'])
            ->name('workspaces.restaurant.reservations.data');
        Route::post('/reservations', [RestaurantController::class, 'storeReservation'])
            ->middleware('throttle:20,1')->name('workspaces.restaurant.reservations.store');
        Route::post('/reservations/{reservation}/confirm', [RestaurantController::class, 'confirmReservation'])
            ->middleware('throttle:20,1')->name('workspaces.restaurant.reservations.confirm');
        Route::patch('/reservations/{reservation}/status', [RestaurantController::class, 'transitionReservation'])
            ->middleware('throttle:20,1')->name('workspaces.restaurant.reservations.status');

        Route::get('/waitlist/data', [RestaurantController::class, 'waitlistData'])
            ->name('workspaces.restaurant.waitlist.data');
        Route::post('/waitlist', [RestaurantController::class, 'storeWaitlistEntry'])
            ->middleware('throttle:20,1')->name('workspaces.restaurant.waitlist.store');
        Route::patch('/waitlist/{entry}/status', [RestaurantController::class, 'transitionWaitlistEntry'])
            ->middleware('throttle:20,1')->name('workspaces.restaurant.waitlist.status');

        Route::patch('/menu/state', [RestaurantController::class, 'transitionMenuState'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.menu.state');

        Route::put('/menu/{subject}/{subjectId}', [RestaurantController::class, 'updateMenuEntity'])
            ->whereIn('subject', ['categories', 'items', 'modifier-groups', 'modifiers'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.menu.entities.update');

        Route::post('/menu/categories', [RestaurantController::class, 'storeMenuCategory'])
            ->middleware('throttle:20,1')
            ->name('workspaces.restaurant.menu-categories.store');

        Route::post('/menu/items', [RestaurantController::class, 'storeMenuItem'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.menu-items.store');

        Route::post('/menu/modifier-groups', [RestaurantController::class, 'storeModifierGroup'])
            ->middleware('throttle:20,1')
            ->name('workspaces.restaurant.modifier-groups.store');

        Route::post('/menu/modifiers', [RestaurantController::class, 'storeModifier'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.modifiers.store');

        Route::put('/inventory/warehouse', [RestaurantController::class, 'saveInventoryWarehouse'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.inventory.warehouse');

        Route::get('/menu/items/{menuItem}/recipe/preview', [RestaurantController::class, 'previewMenuItemRecipeAvailability'])
            ->whereNumber('menuItem')
            ->middleware('throttle:60,1')
            ->name('workspaces.restaurant.menu-items.recipe.preview');

        Route::post('/menu/items/{menuItem}/recipe', [RestaurantController::class, 'saveMenuItemRecipe'])
            ->whereNumber('menuItem')
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.menu-items.recipe');
        Route::post('/menu/items/{menuItem}/modifier-groups', [RestaurantController::class, 'attachModifierGroup'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.menu-items.modifier-groups.store');

        Route::post('/dining/areas', [RestaurantController::class, 'storeDiningArea'])
            ->middleware('throttle:20,1')
            ->name('workspaces.restaurant.dining-areas.store');

        Route::post('/dining/tables', [RestaurantController::class, 'storeDiningTable'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.dining-tables.store');

        Route::patch('/dining/tables/{table}/status', [RestaurantController::class, 'transitionDiningTableStatus'])
            ->middleware('throttle:20,1')
            ->name('workspaces.restaurant.dining-tables.status');

        Route::put('/dining/tables/{table}', [RestaurantController::class, 'updateDiningTable'])
            ->middleware('throttle:20,1')
            ->name('workspaces.restaurant.dining-tables.update');

        Route::post('/orders', [RestaurantController::class, 'storeOrder'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.orders.store');

        Route::post('/orders/{order}/settlement', [RestaurantController::class, 'settleOrder'])
            ->middleware('throttle:20,1')
            ->name('workspaces.restaurant.orders.settlement');

        Route::post('/orders/{order}/bills', [RestaurantController::class, 'createBills'])
            ->middleware('throttle:20,1')
            ->name('workspaces.restaurant.orders.bills.store');

        Route::post('/orders/{order}/bills/{bill}/payments', [RestaurantController::class, 'payBill'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.orders.bills.payments.store');

        Route::patch('/orders/{order}/status', [RestaurantController::class, 'transitionOrder'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.orders.status');
    });
