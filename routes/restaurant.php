<?php

use App\Http\Controllers\Workspaces\RestaurantController;
use Illuminate\Support\Facades\Route;

Route::middleware($dashboardMiddleware)
    ->prefix('/workspaces/{workspace}/branches/{branch}/restaurant')
    ->group(function (): void {
        Route::get('/', [RestaurantController::class, 'show'])
            ->name('workspaces.restaurant.show');

        Route::get('/data', [RestaurantController::class, 'index'])
            ->name('workspaces.restaurant.data');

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

        Route::post('/menu/items/{menuItem}/modifier-groups', [RestaurantController::class, 'attachModifierGroup'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.menu-items.modifier-groups.store');

        Route::post('/dining/areas', [RestaurantController::class, 'storeDiningArea'])
            ->middleware('throttle:20,1')
            ->name('workspaces.restaurant.dining-areas.store');

        Route::post('/dining/tables', [RestaurantController::class, 'storeDiningTable'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.dining-tables.store');

        Route::post('/orders', [RestaurantController::class, 'storeOrder'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.orders.store');

        Route::post('/orders/{order}/settlement', [RestaurantController::class, 'settleOrder'])
            ->middleware('throttle:20,1')
            ->name('workspaces.restaurant.orders.settlement');

        Route::patch('/orders/{order}/status', [RestaurantController::class, 'transitionOrder'])
            ->middleware('throttle:30,1')
            ->name('workspaces.restaurant.orders.status');
    });
