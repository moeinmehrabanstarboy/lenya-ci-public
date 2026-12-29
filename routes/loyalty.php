<?php

use App\Http\Controllers\Workspaces\LoyaltyController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'workspace.module:operations'])->prefix('/workspaces/{workspace}/loyalty')->group(function (): void {
    Route::get('/', [LoyaltyController::class, 'index'])->name('workspaces.loyalty.index');
    Route::patch('/program', [LoyaltyController::class, 'configure'])->middleware('throttle:10,1')->name('workspaces.loyalty.program.update');
    Route::post('/tiers', [LoyaltyController::class, 'storeTier'])->middleware('throttle:20,1')->name('workspaces.loyalty.tiers.store');
    Route::post('/memberships', [LoyaltyController::class, 'enroll'])->middleware('throttle:20,1')->name('workspaces.loyalty.memberships.store');
    Route::patch('/memberships/{membership}/status', [LoyaltyController::class, 'setMembershipStatus'])->middleware('throttle:20,1')->name('workspaces.loyalty.memberships.status');
    Route::get('/members/{membership}', [LoyaltyController::class, 'member'])->name('workspaces.loyalty.members.show');
    Route::post('/rewards', [LoyaltyController::class, 'storeReward'])->middleware('throttle:10,1')->name('workspaces.loyalty.rewards.store');
    Route::patch('/rewards/{reward}/status', [LoyaltyController::class, 'setRewardStatus'])->middleware('throttle:20,1')->name('workspaces.loyalty.rewards.status');
    Route::post('/campaigns', [LoyaltyController::class, 'storeCampaign'])->middleware('throttle:10,1')->name('workspaces.loyalty.campaigns.store');
    Route::post('/campaigns/{campaign}/activate', [LoyaltyController::class, 'activateCampaign'])->middleware('throttle:5,1')->name('workspaces.loyalty.campaigns.activate');
    Route::post('/campaigns/{campaign}/cancel', [LoyaltyController::class, 'cancelCampaign'])->middleware('throttle:5,1')->name('workspaces.loyalty.campaigns.cancel');
    Route::post('/sales/{sale}/rewards/redeem', [LoyaltyController::class, 'redeemReward'])->middleware('throttle:10,1')->name('workspaces.loyalty.sales.rewards.redeem');
});
