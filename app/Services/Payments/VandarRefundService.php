<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class VandarRefundService
{
    public function requestFullRefund(Payment $payment): array
    {
        $token = (string) config('services.vandar.subscription_token');
        $business = (string) config('services.vandar.business');

        if ($token === '' || $business === '') {
            throw ValidationException::withMessages([
                'payment' => 'اتصال بازپرداخت وندار پیکربندی نشده است.',
            ]);
        }

        // Lock and transition before making the external request. Parallel requests
        // cannot submit the same refund twice.
        $lockedPayment = DB::transaction(function () use ($payment): Payment {
            $locked = Payment::query()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->provider !== 'vandar'
                || $locked->status !== 'paid'
                || ! filled($locked->provider_payment_id)
                || ($locked->tax_snapshot['vandar_flow'] ?? null) !== 'ipg') {
                throw ValidationException::withMessages([
                    'payment' => 'این پرداخت برای بازپرداخت وندار آماده نیست یا درخواست بازپرداخت آن قبلاً ثبت شده است.',
                ]);
            }

            $snapshot = $locked->tax_snapshot ?? [];
            $paymentNumber = 'LENYA-REFUND-'.$locked->getKey();

            $locked->forceFill([
                'status' => 'refund_pending',
                'tax_snapshot' => [
                    ...$snapshot,
                    'vandar_refund_payment_number' => $paymentNumber,
                    'refund_requested_at' => now()->toIso8601String(),
                    'refund_provider_status' => 'submission_pending',
                ],
            ])->save();

            return $locked;
        }, attempts: 1);

        $paymentNumber = (string) $lockedPayment->tax_snapshot['vandar_refund_payment_number'];

        try {
            $response = Http::acceptJson()
                ->withToken($token)
                ->timeout(15)
                ->post(
                    'https://api.vandar.io/v3/business/'.rawurlencode($business).'/transaction/'
                        .rawurlencode((string) $lockedPayment->provider_payment_id).'/refund',
                    [
                        'payment_number' => $paymentNumber,
                        'description' => 'Lenya subscription payment refund '.$lockedPayment->getKey(),
                    ],
                );
        } catch (ConnectionException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'payment' => 'وضعیت درخواست بازپرداخت نامشخص است؛ درخواست تکراری ارسال نکنید و وضعیت را از پنل وندار بررسی کنید.',
            ]);
        }

        $refunds = $response->json('data.results');

        if ($response->successful() === false || $response->json('status') !== 1 || ! is_array($refunds)) {
            // A 4xx response is an explicit rejection; 5xx may be ambiguous.
            if ($response->clientError()) {
                DB::transaction(function () use ($lockedPayment, $response): void {
                    $current = Payment::query()->lockForUpdate()->findOrFail($lockedPayment->getKey());
                    if ($current->status === 'refund_pending') {
                        $current->forceFill([
                            'status' => 'refund_failed',
                            'tax_snapshot' => [
                                ...($current->tax_snapshot ?? []),
                                'refund_provider_status' => 'rejected',
                                'refund_http_status' => $response->status(),
                                'refund_failed_at' => now()->toIso8601String(),
                            ],
                        ])->save();
                    }
                }, attempts: 1);
            }

            report(new \RuntimeException('Vandar refund request failed: '.$response->status()));

            throw ValidationException::withMessages([
                'payment' => 'درخواست بازپرداخت توسط وندار تأیید نشد؛ وضعیت آن را در پنل پذیرنده بررسی کنید.',
            ]);
        }

        $lockedPayment->forceFill([
            'tax_snapshot' => [
                ...($lockedPayment->tax_snapshot ?? []),
                'vandar_refund_requests' => $refunds,
                'refund_provider_status' => 'accepted_pending_bank',
                'refund_response_received_at' => now()->toIso8601String(),
            ],
        ])->save();

        // Vandar submits refunds asynchronously. Do not mark the payment refunded
        // until a provider-confirmed final status is available.
        return $refunds;
    }
}
