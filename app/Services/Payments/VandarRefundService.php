<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class VandarRefundService
{
    public function requestFullRefund(Payment $payment, int $actorId): array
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
        $lockedPayment = DB::transaction(function () use ($payment, $actorId): Payment {
            $tenantId = (int) DB::table('payments')
                ->where('id', $payment->getKey())
                ->value('tenant_id');

            if ($tenantId < 1) {
                throw new AuthorizationException('پرداخت در فضای کاری معتبر یافت نشد.');
            }

            $account = DB::table('users')
                ->where('id', $actorId)
                ->lockForUpdate()
                ->first(['disabled_at']);

            if (! $account || $account->disabled_at !== null) {
                throw new AuthorizationException('حساب فعال برای درخواست بازپرداخت لازم است.');
            }

            $tenantMembership = DB::table('tenant_user')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $actorId)
                ->where('role', 'owner')
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['user_id']);

            if (! $tenantMembership) {
                throw new AuthorizationException('مالک فعال مستأجر برای درخواست بازپرداخت لازم است.');
            }


            $locked = Payment::query()
                ->where('tenant_id', $tenantId)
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

        $normalizedRefunds = [];
        $refundedAmount = 0;
        $invalidRefundResult = false;

        foreach ($refunds as $refund) {
            if (! is_array($refund)) {
                $invalidRefundResult = true;

                break;
            }

            $refundId = $refund['id'] ?? null;
            $gatewayTransactionId = filter_var(
                $refund['gateway_transaction_id'] ?? null,
                FILTER_VALIDATE_INT,
            );
            $refundAmount = filter_var($refund['amount'] ?? null, FILTER_VALIDATE_INT);
            $refundStatus = strtoupper((string) ($refund['status'] ?? ''));

            if (! is_string($refundId)
                || $refundId === ''
                || $gatewayTransactionId === false
                || $gatewayTransactionId <= 0
                || $refundAmount === false
                || $refundAmount <= 0
                || $refundStatus !== 'PENDING') {
                $invalidRefundResult = true;

                break;
            }

            $refundedAmount += $refundAmount;
            $normalizedRefunds[] = [
                'id' => $refundId,
                'gateway_transaction_id' => (string) $gatewayTransactionId,
                'amount' => $refundAmount,
                'status' => $refundStatus,
            ];
        }

        if ($invalidRefundResult
            || $normalizedRefunds === []
            || $refundedAmount !== (int) $lockedPayment->amount) {
            $lockedPayment->forceFill([
                'tax_snapshot' => [
                    ...($lockedPayment->tax_snapshot ?? []),
                    'vandar_refund_requests' => $normalizedRefunds,
                    'refund_provider_status' => 'manual_review_required',
                    'refund_provider_total' => $refundedAmount,
                    'refund_expected_total' => (int) $lockedPayment->amount,
                    'refund_response_received_at' => now()->toIso8601String(),
                ],
            ])->save();

            report(new \RuntimeException('Vandar refund result totals or references do not match the original payment.'));

            throw ValidationException::withMessages([
                'payment' => 'مجموع و شناسه‌های بازپرداخت وندار با پرداخت اصلی مطابقت ندارد؛ وضعیت در انتظار بررسی دستی باقی ماند.',
            ]);
        }

        $lockedPayment->forceFill([
            'tax_snapshot' => [
                ...($lockedPayment->tax_snapshot ?? []),
                'vandar_refund_requests' => $normalizedRefunds,
                'refund_provider_status' => 'accepted_pending_bank',
                'refund_provider_total' => $refundedAmount,
                'refund_response_received_at' => now()->toIso8601String(),
            ],
        ])->save();

        // Vandar submits refunds asynchronously. Do not mark the payment refunded
        // until a provider-confirmed final status is available.
        return $normalizedRefunds;
    }
}
