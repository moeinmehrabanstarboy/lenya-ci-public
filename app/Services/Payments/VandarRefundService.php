<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\PaymentEvent;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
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

        $notifyBaseUrl = rtrim((string) config('app.url'), '/');
        $notifyPath = route('payments.vandar.refund.notify', [], false);
        $notifyUrl = $notifyBaseUrl.$notifyPath;
        $notifyParts = parse_url($notifyUrl);

        if ($notifyBaseUrl === ''
            || ! is_array($notifyParts)
            || ! in_array($notifyParts['scheme'] ?? null, ['http', 'https'], true)
            || ! is_string($notifyParts['host'] ?? null)
            || isset($notifyParts['user'])
            || isset($notifyParts['pass'])
            || isset($notifyParts['query'])
            || isset($notifyParts['fragment'])
            || strlen($notifyUrl) > 2048
            || (app()->environment('production') && ($notifyParts['scheme'] ?? null) !== 'https')) {
            throw ValidationException::withMessages([
                'payment' => 'نشانی امن و عمومی اعلان بازپرداخت وندار در APP_URL پیکربندی نشده است.',
            ]);
        }

        // Lock and transition before making the external request. Parallel requests
        // cannot submit the same refund twice.
        $lockedPayment = DB::transaction(function () use ($payment): Payment {
            $locked = Payment::query()
                ->where('tenant_id', $payment->tenant_id)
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
            $paymentNumber = 'LENYA-REFUND-'.Str::upper(Str::random(48));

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
                        'notify_url' => $notifyUrl,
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
            $retryableClientResponse = $response->clientError()
                && in_array($response->status(), [408, 409, 425, 429], true);

            if ($response->clientError() && ! $retryableClientResponse) {
                DB::transaction(function () use ($lockedPayment, $response): void {
                    $current = Payment::query()
                        ->where('tenant_id', $lockedPayment->tenant_id)
                        ->whereKey($lockedPayment->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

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
            } else {
                // A timeout/rate limit/conflict or server response may have
                // reached the provider. Keep the Payment pending and require
                // manual reconciliation; never submit another refund POST.
                DB::transaction(function () use ($lockedPayment, $response, $retryableClientResponse): void {
                    $current = Payment::query()
                        ->where('tenant_id', $lockedPayment->tenant_id)
                        ->whereKey($lockedPayment->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($current->status !== 'refund_pending') {
                        return;
                    }

                    $current->forceFill([
                        'tax_snapshot' => [
                            ...($current->tax_snapshot ?? []),
                            'refund_provider_status' => 'submission_ambiguous',
                            'refund_http_status' => $response->status(),
                            'refund_provider_manual_review_reason' => $retryableClientResponse
                                ? 'provider_retryable_client_response'
                                : 'provider_response_ambiguous',
                            'refund_reconciliation_required' => true,
                            'refund_reconciliation_requested_at' => now()->toIso8601String(),
                        ],
                    ])->save();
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
            $manualReviewReason = $invalidRefundResult
                ? 'invalid_or_incomplete_provider_result'
                : ($normalizedRefunds === []
                    ? 'empty_provider_refund_result'
                    : 'provider_refund_total_mismatch');

            DB::transaction(function () use (
                $lockedPayment,
                $normalizedRefunds,
                $refundedAmount,
                $manualReviewReason,
            ): void {
                $current = Payment::query()
                    ->where('tenant_id', $lockedPayment->tenant_id)
                    ->whereKey($lockedPayment->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($current->status !== 'refund_pending') {
                    return;
                }

                $snapshot = $current->tax_snapshot ?? [];

                $current->forceFill([
                    'status' => $current->status === 'refund_pending'
                        ? 'refund_failed'
                        : $current->status,
                    'tax_snapshot' => [
                        ...$snapshot,
                        'vandar_refund_requests' => $normalizedRefunds,
                        'refund_provider_status' => 'manual_review_required',
                        'refund_provider_total' => $refundedAmount,
                        'refund_expected_total' => (int) $current->amount,
                        'refund_provider_manual_review_reason' => $manualReviewReason,
                        'refund_response_received_at' => now()->toIso8601String(),
                    ],
                ])->save();
            }, attempts: 1);

            report(new \RuntimeException('Vandar refund result totals or references do not match the original payment.'));

            throw ValidationException::withMessages([
                'payment' => 'مجموع و شناسه‌های بازپرداخت وندار با پرداخت اصلی مطابقت ندارد؛ پرداخت برای بررسی دستی علامت‌گذاری شد.',
            ]);
        }

        DB::transaction(function () use ($lockedPayment, $normalizedRefunds, $refundedAmount): void {
            $current = Payment::query()
                ->where('tenant_id', $lockedPayment->tenant_id)
                ->whereKey($lockedPayment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // A fast provider callback may have finalized the refund before
            // this submission response is persisted. Never overwrite it.
            if ($current->status !== 'refund_pending') {
                return;
            }

            $current->forceFill([
                'tax_snapshot' => [
                    ...($current->tax_snapshot ?? []),
                    'vandar_refund_requests' => $normalizedRefunds,
                    'refund_provider_status' => 'accepted_pending_bank',
                    'refund_provider_total' => $refundedAmount,
                    'refund_response_received_at' => now()->toIso8601String(),
                ],
            ])->save();
        }, attempts: 1);

        // Vandar submits refunds asynchronously. Do not mark the payment refunded
        // until a provider-confirmed final status is available.
        return $normalizedRefunds;
    }

    /**
     * Reconcile a Vandar refund notification against the exact refund item
     * submitted for this Payment. The callback is treated as a provider hint:
     * its payment number, refund transaction ID and amount must all match the
     * previously persisted submission before any state transition is applied.
     *
     * @param  array{id:string,transaction_id:string,amount:int,status:string,payment_number:string,ref_code?:string|null}  $notification
     */
    public function reconcileNotification(array $notification): Payment
    {
        $paymentNumber = trim($notification['payment_number']);
        $callbackId = trim($notification['id']);
        $transactionId = trim($notification['transaction_id']);
        $amount = (int) $notification['amount'];
        $status = strtoupper(trim($notification['status']));

        if ($paymentNumber === '' || $callbackId === '' || $transactionId === ''
            || $amount < 1 || ! in_array($status, ['DONE', 'FAILED'], true)) {
            throw ValidationException::withMessages([
                'notification' => 'اطلاعات اعلان بازپرداخت وندار معتبر نیست.',
            ]);
        }

        return DB::transaction(function () use (
            $paymentNumber,
            $callbackId,
            $transactionId,
            $amount,
            $status,
            $notification,
        ): Payment {
            $matchingPayments = Payment::query()
                ->where('provider', 'vandar')
                ->where('tax_snapshot->vandar_refund_payment_number', $paymentNumber)
                ->limit(2)
                ->lockForUpdate()
                ->get();

            // The callback contains no tenant ID. Its random provider payment
            // number must therefore resolve to one and only one tenant record.
            if ($matchingPayments->count() !== 1) {
                throw ValidationException::withMessages([
                    'notification' => 'شناسه درخواست بازپرداخت وندار پیدا نشد یا به بیش از یک پرداخت تعلق دارد.',
                ]);
            }

            $payment = $matchingPayments->first();

            $snapshot = $payment->tax_snapshot ?? [];
            $storedPaymentNumber = (string) ($snapshot['vandar_refund_payment_number'] ?? '');

            if ($storedPaymentNumber === '' || ! hash_equals($storedPaymentNumber, $paymentNumber)) {
                throw ValidationException::withMessages([
                    'notification' => 'اعلان به درخواست بازپرداخت معتبر تعلق ندارد.',
                ]);
            }

            $eventId = 'vandar-refund:'.$payment->getKey().':'.$transactionId.':'.hash('sha256', $callbackId);
            $processedEvent = PaymentEvent::query()
                ->where('tenant_id', $payment->tenant_id)
                ->where('payment_id', $payment->getKey())
                ->where('provider_event_id', $eventId)
                ->first();

            // A provider may retry its final callback after the Payment has
            // already reached "refunded"; acknowledge only an exact replay.
            if ($processedEvent !== null) {
                $processedMetadata = $processedEvent->metadata ?? [];
                $isExactReplay = (string) ($processedMetadata['refund_transaction_id'] ?? '') === $transactionId
                    && (int) ($processedMetadata['refund_amount'] ?? 0) === $amount
                    && strtoupper((string) ($processedMetadata['refund_status'] ?? '')) === $status;

                if (! $isExactReplay) {
                    throw ValidationException::withMessages([
                        'notification' => 'شناسه اعلان قبلاً با مبلغ یا وضعیت متفاوت پردازش شده است.',
                    ]);
                }

                return $payment;
            }

            $refunds = $snapshot['vandar_refund_requests'] ?? null;
            if (! is_array($refunds) || $refunds === []) {
                throw ValidationException::withMessages([
                    'notification' => 'جزئیات بازپرداخت ثبت‌شده برای این پرداخت پیدا نشد.',
                ]);
            }

            $matchedIndex = null;
            foreach ($refunds as $index => $refund) {
                if (! is_array($refund)
                    || (string) ($refund['gateway_transaction_id'] ?? '') !== $transactionId
                    || (int) ($refund['amount'] ?? 0) !== $amount) {
                    continue;
                }

                $matchedIndex = $index;

                break;
            }

            if ($matchedIndex === null) {
                throw ValidationException::withMessages([
                    'notification' => 'شناسه تراکنش یا مبلغ اعلان با درخواست بازپرداخت ذخیره‌شده مطابقت ندارد.',
                ]);
            }

            $previousStatus = strtoupper((string) ($refunds[$matchedIndex]['status'] ?? 'PENDING'));
            if (in_array($previousStatus, ['DONE', 'FAILED'], true)) {
                if ($previousStatus !== $status) {
                    throw ValidationException::withMessages([
                        'notification' => 'وضعیت نهایی این تراکنش بازپرداخت قبلاً ثبت شده و قابل بازنویسی نیست.',
                    ]);
                }

                // A semantically identical terminal callback is a no-op even
                // when the provider retries it with a new notification ID.
                return $payment;
            }

            if (! in_array($payment->status, ['refund_pending', 'refund_failed'], true)) {
                throw ValidationException::withMessages([
                    'notification' => 'اعلان برای این پرداخت دیگر وضعیت بازپرداخت قابل تغییر ندارد.',
                ]);
            }

            $occurredAt = now();
            $refunds[$matchedIndex] = [
                ...$refunds[$matchedIndex],
                'status' => $status,
                'provider_callback_id' => $callbackId,
                'provider_ref_code' => isset($notification['ref_code']) && is_string($notification['ref_code'])
                    ? mb_substr($notification['ref_code'], 0, 100)
                    : null,
                'provider_confirmed_at' => $occurredAt->toIso8601String(),
            ];

            $completedAmount = 0;
            $failedAmount = 0;
            $completedCount = 0;
            $failedCount = 0;

            foreach ($refunds as $refund) {
                $refundStatus = strtoupper((string) ($refund['status'] ?? 'PENDING'));
                if ($refundStatus === 'DONE') {
                    $completedAmount += (int) ($refund['amount'] ?? 0);
                    $completedCount++;
                } elseif ($refundStatus === 'FAILED') {
                    $failedAmount += (int) ($refund['amount'] ?? 0);
                    $failedCount++;
                }
            }

            $allResolved = $completedCount + $failedCount === count($refunds);
            $allRefunded = $allResolved
                && $failedCount === 0
                && $completedAmount === (int) $payment->amount;
            $hasFailure = $failedCount > 0;
            $resolvedTotalMismatch = $allResolved
                && ! $hasFailure
                && $completedAmount !== (int) $payment->amount;
            $requiresManualReview = $hasFailure || $resolvedTotalMismatch;

            $nextStatus = $allRefunded
                ? 'refunded'
                : ($requiresManualReview ? 'refund_failed' : 'refund_pending');
            $providerStatus = $allRefunded
                ? 'completed'
                : ($requiresManualReview ? 'manual_review_required' : 'partially_confirmed');

            $previousPaymentStatus = (string) $payment->status;
            $updatedSnapshot = [
                ...$snapshot,
                'vandar_refund_requests' => array_values($refunds),
                'refund_provider_status' => $providerStatus,
                'refund_provider_completed_total' => $completedAmount,
                'refund_provider_failed_total' => $failedAmount,
                'refund_provider_callback_received_at' => $occurredAt->toIso8601String(),
                ...($allRefunded ? ['refund_provider_completed_at' => $occurredAt->toIso8601String()] : []),
                ...($hasFailure ? ['refund_provider_manual_review_reason' => 'one_or_more_refund_items_failed'] : []),
                ...($resolvedTotalMismatch ? ['refund_provider_manual_review_reason' => 'resolved_refund_total_mismatch'] : []),
            ];

            $payment->forceFill([
                'status' => $nextStatus,
                'refunded_at' => $allRefunded ? $occurredAt : $payment->refunded_at,
                'tax_snapshot' => $updatedSnapshot,
            ])->save();

            PaymentEvent::query()->create([
                'tenant_id' => $payment->tenant_id,
                'payment_id' => $payment->getKey(),
                'event_type' => 'payment.vandar_refund_item_updated',
                'from_status' => $previousPaymentStatus,
                'to_status' => $nextStatus,
                'provider_event_id' => $eventId,
                'metadata' => [
                    'provider' => 'vandar',
                    'refund_transaction_id' => $transactionId,
                    'refund_amount' => $amount,
                    'refund_status' => $status,
                    'completed_refund_total' => $completedAmount,
                    'failed_refund_total' => $failedAmount,
                    'expected_refund_total' => (int) $payment->amount,
                    'refund_items_completed' => $completedCount,
                    'refund_items_failed' => $failedCount,
                    'provider_ref_code' => $updatedSnapshot['vandar_refund_requests'][$matchedIndex]['provider_ref_code'],
                ],
                'created_at' => $occurredAt,
            ]);

            return $payment->fresh();
        }, attempts: 1);
    }
}
