<?php

use App\Http\Controllers\Workspaces\StoreCatalogExtensionController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,store'])
    ->prefix('/workspaces/{workspace}/store-catalog')
    ->group(function (): void {
        Route::get('/', [StoreCatalogExtensionController::class, 'index'])
            ->name('workspaces.store-catalog.index');
        Route::get('/data', [StoreCatalogExtensionController::class, 'data'])
            ->name('workspaces.store-catalog.data');

        Route::get('/products/{product}', [StoreCatalogExtensionController::class, 'productDetail'])
            ->name('workspaces.store-catalog.products.show');

        Route::put('/products/{product}', [StoreCatalogExtensionController::class, 'updateProduct'])
            ->middleware('throttle:20,1')->name('workspaces.store-catalog.products.update');

        Route::post('/products/{product}/variants', [StoreCatalogExtensionController::class, 'storeVariant'])
            ->middleware('throttle:20,1')->name('workspaces.store-catalog.variants.store');

        Route::put('/variants/{variant}', [StoreCatalogExtensionController::class, 'updateVariant'])
            ->middleware('throttle:20,1')->name('workspaces.store-catalog.variants.update');
        Route::patch('/variants/{variant}/status', [StoreCatalogExtensionController::class, 'variantStatus'])
            ->middleware('throttle:20,1')->name('workspaces.store-catalog.variants.status');

        Route::post('/price-lists', [StoreCatalogExtensionController::class, 'storePriceList'])
            ->middleware('throttle:20,1')->name('workspaces.store-catalog.price-lists.store');
        Route::put('/price-lists/{priceList}/products/{product}', [StoreCatalogExtensionController::class, 'setPriceListItem'])
            ->middleware('throttle:30,1')->name('workspaces.store-catalog.price-lists.items.update');

        Route::post('/sales/{order}/stock-reservations', [StoreCatalogExtensionController::class, 'reserveStock'])
            ->middleware('throttle:20,1')->name('workspaces.store-catalog.stock-reservations.store');
        Route::post('/sales/{order}/stock-reservations/release', [StoreCatalogExtensionController::class, 'releaseStock'])
            ->middleware('throttle:20,1')->name('workspaces.store-catalog.stock-reservations.release');
    });
