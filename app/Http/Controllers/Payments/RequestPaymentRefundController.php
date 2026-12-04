<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payments\StripeRefundService;
use App\Services\Payments\VandarRefundService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RequestPaymentRefundController extends Controller
{
    public function __invoke(
        Request $request,
        Payment $payment,
        CurrentTenant $currentTenant,
        VandarRefundService $vandarRefunds,
        StripeRefundService $stripeRefunds,
    ): RedirectResponse {
        $tenantId = $currentTenant->id();
        abort_unless($tenantId && (int) $payment->tenant_id === $tenantId, 404);

        $isOwner = $request->user()->tenants()
            ->where('tenants.id', $tenantId)
            ->wherePivot('role', 'owner')
            ->exists();

        abort_unless($isOwner, 403);

        if ($payment->provider === 'vandar') {
            if ($payment->status !== 'paid' || ! filled($payment->provider_payment_id)) {
                throw ValidationException::withMessages([
                    'payment' => 'این پرداخت در وضعیت قابل بازپرداخت نیست.',
                ]);
            }

            $vandarRefunds->requestFullRefund($payment);

            return back()->with('success', 'درخواست بازپرداخت وندار ثبت شد و تا تأیید نهایی در وضعیت انتظار باقی می‌ماند.');
        }

        if ($payment->provider !== 'stripe') {
            throw ValidationException::withMessages([
                'payment' => 'درگاه این پرداخت از بازپرداخت پشتیبانی نمی‌کند.',
            ]);
        }

        $refundedPayment = $stripeRefunds->requestFullRefund($payment);

        return back()->with(
            'success',
            $refundedPayment->status === 'refunded'
                ? 'بازپرداخت توسط Stripe تأیید شد.'
                : 'درخواست بازپرداخت برای بررسی نهایی درگاه ثبت شد.',
        );
    }
}
