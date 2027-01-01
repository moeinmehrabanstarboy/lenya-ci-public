<?php

use App\Http\Controllers\Workspaces\Operations\SharedOperationsController;
use App\Http\Controllers\Workspaces\Operations\UniversalScannerController;
use App\Http\Controllers\Workspaces\WorkspaceProcurementController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,store'])->prefix('/workspaces/{workspace}/store')->group(function (): void {
    Route::get('/{page?}', [SharedOperationsController::class, 'storePage'])
        ->where('page', 'overview|products|inventory|purchases|sales|returns|orders|customers|suppliers')
        ->name('workspaces.store.vertical');
});

Route::middleware([...$dashboardMiddleware, 'workspace.profile:*'])->prefix('/workspaces/{workspace}/operations')->group(function (): void {
    // The party directory is shared with project accounting for contracting profiles.
    // No other Operations/Inventory route is opened by this exception.
    Route::middleware('workspace.profile:*,projects|operations|inventory')->group(function (): void {
        Route::get('/parties', [SharedOperationsController::class, 'index'])
            ->defaults('section', 'parties')
            ->name('workspaces.operations.parties.index');
        Route::post('/parties', [SharedOperationsController::class, 'storeParty'])->middleware('throttle:30,1')->name('workspaces.operations.parties.store');
        Route::patch('/parties/{party}', [SharedOperationsController::class, 'updateParty'])->middleware('throttle:20,1')->name('workspaces.operations.parties.update');
        Route::patch('/parties/{party}/status', [SharedOperationsController::class, 'partyStatus'])->middleware('throttle:20,1')->name('workspaces.operations.parties.status');
    });

    Route::middleware('workspace.profile:*,operations|inventory')->group(function (): void {
        Route::post('/scanner/resolve', [UniversalScannerController::class, 'resolve'])
            ->middleware('throttle:120,1')
            ->name('workspaces.operations.scanner.resolve');
        Route::get('/catalog/products/{product}/barcodes', [UniversalScannerController::class, 'index'])
            ->whereNumber('product')
            ->middleware('throttle:60,1')
            ->name('workspaces.operations.product-barcodes.index');
        Route::post('/catalog/products/{product}/barcodes', [UniversalScannerController::class, 'store'])
            ->whereNumber('product')
            ->middleware('throttle:30,1')
            ->name('workspaces.operations.product-barcodes.store');
        Route::delete('/catalog/products/{product}/barcodes/{barcode}', [UniversalScannerController::class, 'destroy'])
            ->whereNumber('product')
            ->whereNumber('barcode')
            ->middleware('throttle:20,1')
            ->name('workspaces.operations.product-barcodes.destroy');
        Route::get('/', [SharedOperationsController::class, 'dashboard'])
            ->name('workspaces.operations.dashboard');

        Route::get('/{section}', [SharedOperationsController::class, 'index'])
            ->where('section', 'catalog|inventory|purchasing|sales|cash-register|pos')
            ->name('workspaces.operations.index');
        Route::post('/catalog/units', [SharedOperationsController::class, 'storeUnit'])->middleware('throttle:20,1')->name('workspaces.operations.units.store');
        Route::patch('/catalog/units/{unit}', [SharedOperationsController::class, 'updateUnit'])->middleware('throttle:20,1')->name('workspaces.operations.units.update');
        Route::patch('/catalog/units/{unit}/status', [SharedOperationsController::class, 'unitStatus'])->middleware('throttle:20,1')->name('workspaces.operations.units.status');
        Route::post('/catalog/products', [SharedOperationsController::class, 'storeProduct'])->middleware('throttle:30,1')->name('workspaces.operations.products.store');
        Route::patch('/catalog/products/{product}', [SharedOperationsController::class, 'updateProduct'])->middleware('throttle:20,1')->name('workspaces.operations.products.update');
        Route::patch('/catalog/products/{product}/status', [SharedOperationsController::class, 'productStatus'])->middleware('throttle:20,1')->name('workspaces.operations.products.status');
        Route::post('/catalog/products/{product}/unit-conversions', [SharedOperationsController::class, 'storeProductUnitConversion'])->middleware('throttle:20,1')->name('workspaces.operations.products.unit-conversions.store');
        Route::post('/catalog/categories', [SharedOperationsController::class, 'storeCategory'])->middleware('throttle:20,1')->name('workspaces.operations.categories.store');
        Route::patch('/catalog/categories/{category}', [SharedOperationsController::class, 'updateCategory'])->middleware('throttle:20,1')->name('workspaces.operations.categories.update');
        Route::patch('/catalog/categories/{category}/status', [SharedOperationsController::class, 'categoryStatus'])->middleware('throttle:20,1')->name('workspaces.operations.categories.status');
        Route::post('/inventory/warehouses', [SharedOperationsController::class, 'storeWarehouse'])->middleware('throttle:20,1')->name('workspaces.operations.warehouses.store');
        Route::patch('/inventory/warehouses/{warehouse}', [SharedOperationsController::class, 'updateWarehouse'])->middleware('throttle:20,1')->name('workspaces.operations.warehouses.update');
        Route::patch('/inventory/warehouses/{warehouse}/status', [SharedOperationsController::class, 'warehouseStatus'])->middleware('throttle:20,1')->name('workspaces.operations.warehouses.status');
        Route::post('/inventory/adjustments', [SharedOperationsController::class, 'adjustInventory'])->middleware('throttle:30,1')->name('workspaces.operations.inventory.adjust');
        Route::post('/inventory/transfers', [SharedOperationsController::class, 'transferInventory'])->middleware('throttle:30,1')->name('workspaces.operations.inventory.transfer');
        Route::post('/inventory/stocktakes', [SharedOperationsController::class, 'recordStocktake'])->middleware('throttle:10,1')->name('workspaces.operations.inventory.stocktakes');

        Route::post('/purchasing', [SharedOperationsController::class, 'createPurchase'])->middleware('throttle:20,1')->name('workspaces.operations.purchases.store');
        Route::post('/purchasing/{order}/receipts', [SharedOperationsController::class, 'receivePurchase'])->middleware('throttle:30,1')->name('workspaces.operations.purchases.receive');
        Route::patch('/purchasing/{order}/items/{item}/weight', [SharedOperationsController::class, 'updatePurchaseItemWeight'])->middleware('throttle:20,1')->name('workspaces.operations.purchases.items.weight');
        Route::post('/purchasing/{order}/returns', [SharedOperationsController::class, 'returnPurchase'])->middleware('throttle:20,1')->name('workspaces.operations.purchases.return');
        Route::post('/sales', [SharedOperationsController::class, 'createSale'])->middleware('throttle:30,1')->name('workspaces.operations.sales.store');
        Route::patch('/sales/discount-policy', [SharedOperationsController::class, 'updateSalesDiscountPolicy'])->middleware('throttle:20,1')->name('workspaces.operations.sales.discount-policy.update');
        Route::post('/sales/{order}/discount-approvals', [SharedOperationsController::class, 'approveSaleOrderDiscount'])->middleware('throttle:30,1')->whereNumber('order')->name('workspaces.operations.sales.discount-approvals.store');
        Route::patch('/sales/{order}/items/{item}/weight', [SharedOperationsController::class, 'updateSaleItemWeight'])->middleware('throttle:20,1')->name('workspaces.operations.sales.items.weight');
        Route::post('/sales/{order}/post', [SharedOperationsController::class, 'postSale'])->middleware('throttle:30,1')->name('workspaces.operations.sales.post');
        Route::post('/pos/sales/{order}/post', [SharedOperationsController::class, 'postPosSale'])->middleware('throttle:30,1')->name('workspaces.operations.pos.post');
        Route::post('/sales/{order}/returns', [SharedOperationsController::class, 'returnSale'])->middleware('throttle:20,1')->name('workspaces.operations.sales.return');

        Route::post('/cash-register/shifts', [SharedOperationsController::class, 'openShift'])->middleware('throttle:10,1')->name('workspaces.operations.shifts.open');
        Route::post('/cash-register/shifts/{shift}/movements', [SharedOperationsController::class, 'cashMovement'])->middleware('throttle:30,1')->name('workspaces.operations.shifts.movement');
        Route::post('/cash-register/shifts/{shift}/close', [SharedOperationsController::class, 'closeShift'])->middleware('throttle:10,1')->name('workspaces.operations.shifts.close');

        Route::middleware('workspace.module:operations|inventory')->prefix('/procurement')->group(function (): void {
            Route::get('/', [WorkspaceProcurementController::class, 'index'])
                ->name('workspaces.procurement.index');
            Route::put('/policy', [WorkspaceProcurementController::class, 'configurePolicy'])
                ->middleware('throttle:10,1')
                ->name('workspaces.procurement.policy.update');
            Route::post('/requests', [WorkspaceProcurementController::class, 'storeRequest'])
                ->middleware('throttle:15,1')
                ->name('workspaces.procurement.requests.store');
            Route::patch('/requests/{requisition}', [WorkspaceProcurementController::class, 'updateRequest'])
                ->middleware('throttle:15,1')
                ->name('workspaces.procurement.requests.update');
            Route::post('/requests/{requisition}/submit', [WorkspaceProcurementController::class, 'submitRequest'])
                ->middleware('throttle:15,1')
                ->name('workspaces.procurement.requests.submit');
            Route::post('/requests/{requisition}/decision', [WorkspaceProcurementController::class, 'decideRequest'])
                ->middleware('throttle:20,1')
                ->name('workspaces.procurement.requests.decide');
            Route::post('/requests/{requisition}/cancel', [WorkspaceProcurementController::class, 'cancelRequest'])
                ->middleware('throttle:15,1')
                ->name('workspaces.procurement.requests.cancel');
            Route::post('/requests/{requisition}/quotes', [WorkspaceProcurementController::class, 'addQuote'])
                ->middleware('throttle:20,1')
                ->name('workspaces.procurement.quotes.store');
            Route::post('/requests/{requisition}/quotes/{quote}/award', [WorkspaceProcurementController::class, 'awardQuote'])
                ->middleware('throttle:15,1')
                ->name('workspaces.procurement.quotes.award');
            Route::post('/requests/{requisition}/convert', [WorkspaceProcurementController::class, 'convertRequest'])
                ->middleware('throttle:10,1')
                ->name('workspaces.procurement.requests.convert');
        });
    });
});

require __DIR__.'/vertical-reports.php';
