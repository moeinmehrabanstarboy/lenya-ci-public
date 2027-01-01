<?php

use App\Http\Controllers\Manufacturing\ManufacturingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'tenant.current', 'workspace.profile:industrial,manufacturing'])
    ->prefix('workspaces/{workspace}/manufacturing')
    ->name('workspaces.manufacturing.')
    ->group(function (): void {
        Route::get('/', [ManufacturingController::class, 'index'])->name('index');
        Route::post('/costing-policy/approve', [ManufacturingController::class, 'approveCostingPolicy'])
            ->middleware('throttle:10,1')->name('costing-policy.approve');
        Route::post('/ledger-account-mappings', [ManufacturingController::class, 'createLedgerAccountMapping'])
            ->middleware('throttle:10,1')->name('ledger-account-mappings.store');
        Route::get('/orders/{order}', [ManufacturingController::class, 'showOrder'])->whereNumber('order')->name('orders.show');

        Route::post('/work-centers', [ManufacturingController::class, 'storeWorkCenter'])->name('work-centers.store');
        Route::post('/work-centers/{center}/weekly-calendar', [ManufacturingController::class, 'updateWorkCenterWeeklyCalendar'])
            ->whereNumber('center')->name('work-centers.weekly-calendar.update');
        Route::post('/work-centers/{center}/date-overrides', [ManufacturingController::class, 'setWorkCenterDateOverride'])
            ->whereNumber('center')->name('work-centers.date-overrides.store');
        Route::post('/work-centers/{center}/date-overrides/clear', [ManufacturingController::class, 'clearWorkCenterDateOverride'])
            ->whereNumber('center')->name('work-centers.date-overrides.clear');
        Route::post('/work-centers/{center}/stations', [ManufacturingController::class, 'storeWorkStation'])->whereNumber('center')->name('work-stations.store');

        Route::post('/boms', [ManufacturingController::class, 'storeBom'])->name('boms.store');
        Route::post('/boms/{bom}/approve', [ManufacturingController::class, 'approveBom'])->whereNumber('bom')->name('boms.approve');
        Route::post('/boms/{bom}/operations', [ManufacturingController::class, 'addBomOperation'])->whereNumber('bom')->name('boms.operations.store');
        Route::post('/bom-items/{bomItem}/alternatives', [ManufacturingController::class, 'addBomAlternative'])->whereNumber('bomItem')->name('bom-items.alternatives.store');

        Route::post('/orders', [ManufacturingController::class, 'createOrder'])->name('orders.store');
        Route::post('/orders/{order}/reserve', [ManufacturingController::class, 'reserveMaterials'])->whereNumber('order')->name('orders.reserve');
        Route::post('/orders/{order}/schedule', [ManufacturingController::class, 'planOrderSchedule'])
            ->whereNumber('order')->name('orders.schedule');
        Route::post('/orders/{order}/schedule/clear', [ManufacturingController::class, 'clearOrderSchedule'])
            ->whereNumber('order')->name('orders.schedule.clear');
        Route::post('/orders/{order}/status/{action}', [ManufacturingController::class, 'transitionOrder'])
            ->whereNumber('order')->whereIn('action', ['start', 'pause', 'resume', 'complete', 'cancel'])->name('orders.transition');
        Route::post('/orders/{order}/scanner/resolve', [ManufacturingController::class, 'resolveMaterialScan'])
            ->whereNumber('order')
            ->middleware('throttle:120,1')
            ->name('orders.scanner.resolve');
        Route::post('/orders/{order}/output-scanner/resolve', [ManufacturingController::class, 'resolveOutputScan'])
            ->whereNumber('order')
            ->middleware('throttle:120,1')
            ->name('orders.output-scanner.resolve');
        Route::post('/orders/{order}/materials/{material}/consume', [ManufacturingController::class, 'consumeMaterial'])
            ->whereNumber('order')->whereNumber('material')->name('orders.materials.consume');
        Route::post('/orders/{order}/outputs', [ManufacturingController::class, 'recordOutput'])->whereNumber('order')->name('orders.outputs.store');
        Route::post('/orders/{order}/wip-entries/{entry}/reverse', [ManufacturingController::class, 'reverseWipEntry'])
            ->whereNumber('order')->whereNumber('entry')->middleware('throttle:10,1')->name('orders.wip-entries.reverse');
        Route::post('/orders/{order}/operations/{operation}/status/{action}', [ManufacturingController::class, 'updateOperation'])
            ->whereNumber('order')->whereNumber('operation')->whereIn('action', ['start', 'complete'])->name('orders.operations.status');
        Route::post('/orders/{order}/operations/{operation}/time', [ManufacturingController::class, 'recordOperationTime'])
            ->whereNumber('order')->whereNumber('operation')->name('orders.operations.time');
        Route::post('/orders/{order}/direct-costs', [ManufacturingController::class, 'recordDirectCost'])
            ->whereNumber('order')->name('orders.direct-costs.store');
    });
