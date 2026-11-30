<?php

use App\Http\Controllers\Workspaces\Operations\SharedOperationsController;
use Illuminate\Support\Facades\Route;

Route::middleware($dashboardMiddleware)->prefix('/workspaces/{workspace}/store')->group(function (): void {
    Route::get('/{page?}', [SharedOperationsController::class, 'storePage'])
        ->where('page', 'overview|products|inventory|purchases|sales|orders|customers|suppliers')
        ->name('workspaces.store.vertical');
});

Route::middleware($dashboardMiddleware)->prefix('/workspaces/{workspace}/operations')->group(function (): void {
    Route::get('/{section}', [SharedOperationsController::class, 'index'])
        ->where('section', 'parties|catalog|inventory|purchasing|sales|cash-register|pos')
        ->name('workspaces.operations.index');

    Route::post('/parties', [SharedOperationsController::class, 'storeParty'])->middleware('throttle:30,1')->name('workspaces.operations.parties.store');
    Route::patch('/parties/{party}/status', [SharedOperationsController::class, 'partyStatus'])->middleware('throttle:20,1')->name('workspaces.operations.parties.status');
    Route::post('/catalog/products', [SharedOperationsController::class, 'storeProduct'])->middleware('throttle:30,1')->name('workspaces.operations.products.store');
    Route::patch('/catalog/products/{product}/status', [SharedOperationsController::class, 'productStatus'])->middleware('throttle:20,1')->name('workspaces.operations.products.status');
    Route::post('/catalog/categories', [SharedOperationsController::class, 'storeCategory'])->middleware('throttle:20,1')->name('workspaces.operations.categories.store');
    Route::post('/inventory/warehouses', [SharedOperationsController::class, 'storeWarehouse'])->middleware('throttle:20,1')->name('workspaces.operations.warehouses.store');
    Route::post('/inventory/adjustments', [SharedOperationsController::class, 'adjustInventory'])->middleware('throttle:30,1')->name('workspaces.operations.inventory.adjust');
    Route::post('/inventory/transfers', [SharedOperationsController::class, 'transferInventory'])->middleware('throttle:30,1')->name('workspaces.operations.inventory.transfer');

    Route::post('/purchasing', [SharedOperationsController::class, 'createPurchase'])->middleware('throttle:20,1')->name('workspaces.operations.purchases.store');
    Route::post('/purchasing/{order}/receipts', [SharedOperationsController::class, 'receivePurchase'])->middleware('throttle:30,1')->name('workspaces.operations.purchases.receive');
    Route::post('/purchasing/{order}/returns', [SharedOperationsController::class, 'returnPurchase'])->middleware('throttle:20,1')->name('workspaces.operations.purchases.return');
    Route::post('/sales', [SharedOperationsController::class, 'createSale'])->middleware('throttle:30,1')->name('workspaces.operations.sales.store');
    Route::post('/sales/{order}/post', [SharedOperationsController::class, 'postSale'])->middleware('throttle:30,1')->name('workspaces.operations.sales.post');
    Route::post('/pos/sales/{order}/post', [SharedOperationsController::class, 'postPosSale'])->middleware('throttle:30,1')->name('workspaces.operations.pos.post');
    Route::post('/sales/{order}/returns', [SharedOperationsController::class, 'returnSale'])->middleware('throttle:20,1')->name('workspaces.operations.sales.return');

    Route::post('/cash-register/shifts', [SharedOperationsController::class, 'openShift'])->middleware('throttle:10,1')->name('workspaces.operations.shifts.open');
    Route::post('/cash-register/shifts/{shift}/movements', [SharedOperationsController::class, 'cashMovement'])->middleware('throttle:30,1')->name('workspaces.operations.shifts.movement');
    Route::post('/cash-register/shifts/{shift}/close', [SharedOperationsController::class, 'closeShift'])->middleware('throttle:10,1')->name('workspaces.operations.shifts.close');
});
