<?php

use App\Http\Controllers\LandingController;
use App\Http\Controllers\Tenancy\SwitchCurrentTenantController;
use App\Http\Controllers\Workspaces\CreateBusinessWorkspaceController;
use App\Http\Controllers\Workspaces\DeleteBranchController;
use App\Http\Controllers\Workspaces\StoreBranchController;
use App\Http\Controllers\Workspaces\StoreBusinessWorkspaceController;
use App\Http\Controllers\Workspaces\UpdateBranchController;
use App\Http\Controllers\Workspaces\UpdateOrganizationController;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('home');

$dashboardMiddleware = app()->environment('local')
    ? ['auth', 'tenant.current']
    : ['auth', 'verified', 'tenant.current'];

Route::middleware($dashboardMiddleware)->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::post('/tenant/switch', SwitchCurrentTenantController::class)
        ->name('tenant.switch');

    Route::get('/workspaces/business', CreateBusinessWorkspaceController::class)
        ->name('workspaces.business.create');

    Route::post('/workspaces/business', StoreBusinessWorkspaceController::class)
        ->name('workspaces.business.store');

    Route::post('/workspaces/{workspace}/branches', StoreBranchController::class)
        ->name('workspaces.branches.store');

    Route::put('/branches/{branch}', UpdateBranchController::class)
        ->name('branches.update');

    Route::delete('/branches/{branch}', DeleteBranchController::class)
        ->name('branches.destroy');

    Route::put('/organizations/{organization}', UpdateOrganizationController::class)
        ->name('organizations.update');
});

require __DIR__.'/settings.php';