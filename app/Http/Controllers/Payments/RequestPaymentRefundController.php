<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payments\VandarRefundService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class RequestPaymentRefundController extends Controller
{
    public function __invoke(
        Request $request,
        Payment $payment,
        CurrentTenant $currentTenant,
        VandarRefundService $vandarRefunds,
    ): RedirectResponse
    {
        $tenantId = $currentTenant->id();
        abort_unless($tenantId && (int) $payment->tenant_id === $tenantId, 404);

        $isOwner = $request->user()->tenants()
            ->where('tenants.id', $tenantId)
            ->wherePivot('role', 'owner')
            ->exists();

        abort_unless($isOwner, 403);

        if ($payment->status !== 'paid' || ! $payment->provider_payment_id) {
            throw ValidationException::withMessages([
                'payment' => 'این پرداخت در وضعیت قابل بازپرداخت نیست.',
            ]);
        }

        if ($payment->provider === 'vandar') {
            $vandarRefunds->requestFullRefund($payment);

            return back()->with('success', 'درخواست بازپرداخت وندار ثبت شد و تا تأیید نهایی در وضعیت انتظار باقی می‌ماند.');
        }

        if ($payment->provider !== 'stripe') {
            throw ValidationException::withMessages([
                'payment' => 'درگاه این پرداخت از بازپرداخت پشتیبانی نمی‌کند.',
            ]);
        }

        $secret = (string) config('services.stripe.secret');

        if ($secret === '') {
            throw ValidationException::withMessages([
                'payment' => 'اتصال درگاه پرداخت در دسترس نیست.',
            ]);
        }

        $response = Http::asForm()
            ->withToken($secret)
            ->withHeaders(['Idempotency-Key' => 'lenya-refund-'.$payment->getKey()])
            ->timeout(15)
            ->post('https://api.stripe.com/v1/refunds', [
                'payment_intent' => $payment->provider_payment_id,
                'metadata[payment_id]' => (string) $payment->getKey(),
            ]);

        if (! $response->successful()) {
            report(new \RuntimeException('Stripe refund request failed: '.$response->status()));

            throw ValidationException::withMessages([
                'payment' => 'درخواست بازپرداخت توسط درگاه پذیرفته نشد.',
            ]);
        }

        $payment->forceFill(['status' => 'refund_pending'])->save();

        return back()->with('success', 'درخواست بازپرداخت برای بررسی درگاه ثبت شد.');
    }
}
