<?php

use App\Http\Controllers\Payments\CreateCheckoutController;
use App\Http\Controllers\Payments\CreateStripeCheckoutController;
use App\Http\Controllers\Payments\CreateVandarDirectDebitAuthorizationController;
use App\Http\Controllers\Payments\RequestPaymentRefundController;
use App\Http\Controllers\Payments\StripeWebhookController;
use App\Http\Controllers\Payments\VandarAuthorizationCallbackController;
use App\Http\Controllers\Payments\VandarPaymentCallbackController;
use App\Http\Controllers\Payments\VandarRefundNotifyController;
use App\Http\Controllers\Payments\VandarWithdrawalNotifyController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/stripe', StripeWebhookController::class)
    ->middleware('throttle:120,1')
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('webhooks.stripe');

Route::get('/payments/vandar/callback', VandarPaymentCallbackController::class)
    ->middleware('throttle:30,1')
    ->name('payments.vandar.callback');

Route::get('/payments/vandar/authorization/callback', VandarAuthorizationCallbackController::class)
    ->middleware('throttle:30,1')
    ->name('payments.vandar.authorization.callback');

Route::post('/payments/vandar/withdrawal/notify', VandarWithdrawalNotifyController::class)
    ->middleware('throttle:120,1')
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('payments.vandar.withdrawal.notify');

Route::post('/payments/vandar/refund/notify', VandarRefundNotifyController::class)
    ->middleware('throttle:120,1')
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('payments.vandar.refund.notify');

Route::middleware($dashboardMiddleware)->group(function (): void {
    Route::post('/payments/{payment}/refund', RequestPaymentRefundController::class)
        ->middleware('throttle:3,60')
        ->name('payments.refund');

    Route::post('/plans/checkout', CreateCheckoutController::class)
        ->middleware('throttle:5,1')
        ->name('payments.checkout');

    Route::post('/plans/checkout/stripe', CreateStripeCheckoutController::class)
        ->middleware('throttle:5,1')
        ->name('payments.stripe.checkout');

    Route::post('/plans/checkout/direct-debit', CreateVandarDirectDebitAuthorizationController::class)
        ->middleware('throttle:5,1')
        ->name('payments.vandar.direct-debit.checkout');

    Route::get('/payments/success', fn () => redirect()->route('plans.index'))
        ->name('payments.success');
});
