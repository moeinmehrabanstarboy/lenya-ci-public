<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class VandarRefundService
{
    public function requestFullRefund(Payment $payment): array
    {
        $token = (string) config('services.vandar.subscription_token');
        $business = (string) config('services.vandar.business');

        if ($token === '' || $business === '' || $payment->provider !== 'vandar'
            || $payment->status !== 'paid' || ! filled($payment->provider_payment_id)
            || ($payment->tax_snapshot['vandar_flow'] ?? null) !== 'ipg') {
            throw ValidationException::withMessages([
                'payment' => 'این پرداخت برای بازپرداخت وندار آماده نیست.',
            ]);
        }

        $snapshot = $payment->tax_snapshot ?? [];
        $paymentNumber = $snapshot['vandar_refund_payment_number'] ?? 'LENYA-REFUND-'.$payment->getKey();

        $payment->forceFill([
            'status' => 'refund_pending',
            'tax_snapshot' => [
                ...$snapshot,
                'vandar_refund_payment_number' => $paymentNumber,
                'refund_requested_at' => now()->toIso8601String(),
            ],
        ])->save();

        try {
            $response = Http::acceptJson()
                ->withToken($token)
                ->timeout(15)
                ->post(
                    'https://api.vandar.io/v3/business/'.rawurlencode($business).'/transaction/'
                        .rawurlencode((string) $payment->provider_payment_id).'/refund',
                    [
                        'payment_number' => $paymentNumber,
                        'description' => 'Lenya subscription payment refund '.$payment->getKey(),
                    ],
                );
        } catch (ConnectionException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'payment' => 'وضعیت درخواست بازپرداخت نامشخص است؛ از ارسال درخواست دوم خودداری کنید و وضعیت را از پنل وندار بررسی کنید.',
            ]);
        }

        $refunds = $response->json('data.results');

        if ($response->successful() === false || $response->json('status') !== 1 || is_array($refunds) === false) {
            $payment->forceFill(['status' => 'paid'])->save();

            report(new \RuntimeException('Vandar refund request failed: '.$response->status()));

            throw ValidationException::withMessages([
                'payment' => 'درخواست بازپرداخت توسط وندار پذیرفته نشد.',
            ]);
        }

        $payment->forceFill([
            'tax_snapshot' => [
                ...($payment->tax_snapshot ?? []),
                'vandar_refund_requests' => $refunds,
            ],
        ])->save();

        return $refunds;
    }
}
