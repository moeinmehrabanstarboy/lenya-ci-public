<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class StripeRefundService
{
    public function requestFullRefund(Payment $payment): Payment
    {
        $secret = (string) config('services.stripe.secret');

        if ($secret === '') {
            throw ValidationException::withMessages([
                'payment' => 'اتصال بازپرداخت Stripe پیکربندی نشده است.',
            ]);
        }

        [$lockedPayment, $shouldReconcile] = DB::transaction(function () use ($payment): array {
            $locked = Payment::query()
                ->where('tenant_id', $payment->tenant_id)
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->provider !== 'stripe'
                || ! filled($locked->provider_payment_id)
                || ! in_array($locked->status, ['paid', 'refund_pending'], true)) {
                throw ValidationException::withMessages([
                    'payment' => 'این پرداخت در وضعیت قابل بازپرداخت نیست یا بازپرداخت آن قبلاً نهایی شده است.',
                ]);
            }

            $snapshot = $locked->tax_snapshot ?? [];
            $wasAlreadyPending = $locked->status === 'refund_pending';
            $idempotencyKey = (string) ($snapshot['stripe_refund_idempotency_key'] ?? '');

            if ($idempotencyKey === '') {
                $idempotencyKey = 'lenya-refund-'.$locked->getKey();
            }

            if ($locked->status === 'paid') {
                $locked->forceFill([
                    'status' => 'refund_pending',
                    'tax_snapshot' => [
                        ...$snapshot,
                        'stripe_refund_idempotency_key' => $idempotencyKey,
                        'stripe_refund_requested_at' => now()->toIso8601String(),
                    ],
                ])->save();
            }

            // Any row that was already pending predates this invocation and
            // may represent a provider request whose response was lost. Always
            // reconcile it before creating another remote refund.
            $shouldReconcile = $wasAlreadyPending
                || filled($snapshot['stripe_refund_id'] ?? null)
                || ($snapshot['stripe_refund_reconcile_required'] ?? false) === true;

            return [$locked, $shouldReconcile];
        }, attempts: 1);

        if ($shouldReconcile) {
            return $this->reconcileExistingRefund($lockedPayment, $secret);
        }

        $idempotencyKey = (string) $lockedPayment->tax_snapshot['stripe_refund_idempotency_key'];

        try {
            $response = Http::asForm()
                ->withToken($secret)
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->acceptJson()
                ->timeout(15)
                ->post('https://api.stripe.com/v1/refunds', [
                    'payment_intent' => $lockedPayment->provider_payment_id,
                    'metadata[payment_id]' => (string) $lockedPayment->getKey(),
                ]);
        } catch (ConnectionException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'payment' => 'پاسخ Stripe برای بازپرداخت دریافت نشد؛ وضعیت در انتظار باقی ماند و تلاش بعدی با همان شناسه یکتا انجام می‌شود.',
            ]);
        }

        if ($response->successful() === false || ! is_string($response->json('id'))) {
            DB::transaction(function () use ($lockedPayment, $response): void {
                $current = Payment::query()
                    ->where('tenant_id', $lockedPayment->tenant_id)
                    ->whereKey($lockedPayment->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($current->status !== 'refund_pending') {
                    return;
                }

                $snapshot = $current->tax_snapshot ?? [];
                $retryableClientResponse = $response->clientError()
                    && in_array($response->status(), [408, 409, 425, 429], true);

                if ($response->clientError() && ! $retryableClientResponse) {
                    $current->forceFill([
                        'status' => 'refund_failed',
                        'tax_snapshot' => [
                            ...$snapshot,
                            'stripe_refund_error_status' => $response->status(),
                            'stripe_refund_failed_at' => now()->toIso8601String(),
                        ],
                    ])->save();

                    return;
                }

                $current->forceFill([
                    'tax_snapshot' => [
                        ...$snapshot,
                        'stripe_refund_reconcile_required' => true,
                        'stripe_refund_reconcile_reason' => $retryableClientResponse
                            ? 'provider_retryable_client_response'
                            : 'provider_response_ambiguous',
                        'stripe_refund_error_status' => $response->status(),
                        'stripe_refund_reconcile_requested_at' => now()->toIso8601String(),
                    ],
                ])->save();
            }, attempts: 1);

            report(new \RuntimeException('Stripe refund request failed: '.$response->status()));

            throw ValidationException::withMessages([
                'payment' => 'پاسخ Stripe برای بازپرداخت قطعی نیست؛ پیش از هر تلاش مجدد، وضعیت از خود درگاه تطبیق داده می‌شود.',
            ]);
        }

        $refundId = (string) $response->json('id');
        $providerStatus = (string) $response->json('status', 'pending');
        $responseAmount = filter_var($response->json('amount'), FILTER_VALIDATE_INT);
        $responseCurrency = strtoupper((string) $response->json('currency', ''));

        if (($response->json('payment_intent') ?? null) !== $lockedPayment->provider_payment_id
            || $responseAmount === false
            || (int) $responseAmount !== (int) $lockedPayment->amount
            || $responseCurrency !== strtoupper((string) $lockedPayment->currency)) {
            $this->markRefundReconciliationRequired($lockedPayment, 'provider_response_mismatch');

            throw ValidationException::withMessages([
                'payment' => 'جزئیات بازپرداخت برگشتی از Stripe با پرداخت اصلی مطابقت ندارد؛ وضعیت در انتظار تطبیق از درگاه باقی ماند.',
            ]);
        }

        $newStatus = match ($providerStatus) {
            'succeeded' => 'refunded',
            'failed', 'canceled' => 'refund_failed',
            default => 'refund_pending',
        };

        return DB::transaction(function () use (
            $lockedPayment,
            $refundId,
            $providerStatus,
            $newStatus,
        ): Payment {
            $current = Payment::query()
                ->where('tenant_id', $lockedPayment->tenant_id)
                ->whereKey($lockedPayment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($current->status !== 'refund_pending') {
                return $current;
            }

            $current->forceFill([
                'status' => $newStatus,
                'refunded_at' => $newStatus === 'refunded' ? now() : null,
                'tax_snapshot' => [
                    ...($current->tax_snapshot ?? []),
                    'stripe_refund_id' => $refundId,
                    'stripe_refund_status' => $providerStatus,
                    'stripe_refund_response_received_at' => now()->toIso8601String(),
                    'stripe_refund_reconcile_required' => false,
                ],
            ])->save();

            return $current->fresh();
        }, attempts: 1);
    }

    private function reconcileExistingRefund(Payment $payment, string $secret): Payment
    {
        try {
            $response = Http::acceptJson()
                ->withToken($secret)
                ->timeout(15)
                ->get('https://api.stripe.com/v1/refunds', [
                    'payment_intent' => $payment->provider_payment_id,
                    'limit' => 100,
                ]);
        } catch (ConnectionException $exception) {
            report($exception);
            $this->markRefundReconciliationRequired($payment, 'provider_lookup_unavailable');

            throw ValidationException::withMessages([
                'payment' => 'استعلام بازپرداخت از Stripe ناموفق بود؛ پرداخت در انتظار تطبیق باقی ماند و درخواست تازه‌ای ارسال نشد.',
            ]);
        }

        $refunds = $response->json('data');
        if (! $response->successful()
            || ! is_array($refunds)
            || $response->json('has_more') === true) {
            $this->markRefundReconciliationRequired($payment, 'provider_lookup_incomplete');

            throw ValidationException::withMessages([
                'payment' => 'فهرست بازپرداخت‌های Stripe کامل دریافت نشد؛ وضعیت پرداخت بدون ارسال درخواست جدید در انتظار بررسی باقی ماند.',
            ]);
        }

        $matches = array_values(array_filter(
            $refunds,
            fn ($refund): bool => is_array($refund)
                && ($refund['payment_intent'] ?? null) === $payment->provider_payment_id
                && (string) data_get($refund, 'metadata.payment_id', '') === (string) $payment->getKey(),
        ));

        if (count($matches) !== 1) {
            $reason = $matches === [] ? 'provider_refund_not_found' : 'multiple_provider_refunds_found';
            $this->markRefundReconciliationRequired($payment, $reason);

            throw ValidationException::withMessages([
                'payment' => 'بازپرداخت یکتای متناظر در Stripe پیدا نشد؛ از ارسال مجدد خودکار جلوگیری شد و تطبیق دستی لازم است.',
            ]);
        }

        $refund = $matches[0];
        $refundId = $refund['id'] ?? null;
        $amount = filter_var($refund['amount'] ?? null, FILTER_VALIDATE_INT);
        $currency = strtoupper((string) ($refund['currency'] ?? ''));

        if (! is_string($refundId)
            || $refundId === ''
            || $amount === false
            || (int) $amount !== (int) $payment->amount
            || $currency !== strtoupper((string) $payment->currency)) {
            $this->markRefundReconciliationRequired($payment, 'provider_refund_details_mismatch');

            throw ValidationException::withMessages([
                'payment' => 'مبلغ یا ارز بازپرداخت بازیابی‌شده با پرداخت اصلی مطابقت ندارد؛ پرداخت برای بررسی دستی حفظ شد.',
            ]);
        }

        $providerStatus = (string) ($refund['status'] ?? '');
        if (! in_array($providerStatus, ['succeeded', 'pending', 'failed', 'canceled'], true)) {
            $this->markRefundReconciliationRequired($payment, 'provider_refund_status_unknown');

            throw ValidationException::withMessages([
                'payment' => 'وضعیت بازپرداخت بازیابی‌شده از Stripe ناشناخته است؛ وضعیت محلی تغییر نکرد.',
            ]);
        }

        $newStatus = match ($providerStatus) {
            'succeeded' => 'refunded',
            'failed', 'canceled' => 'refund_failed',
            default => 'refund_pending',
        };

        return DB::transaction(function () use (
            $payment,
            $refundId,
            $providerStatus,
            $newStatus,
        ): Payment {
            $current = Payment::query()
                ->where('tenant_id', $payment->tenant_id)
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($current->status !== 'refund_pending') {
                return $current;
            }

            $snapshot = $current->tax_snapshot ?? [];
            $snapshot['stripe_refund_id'] = $refundId;
            $snapshot['stripe_refund_status'] = $providerStatus;
            $snapshot['stripe_refund_reconciled_at'] = now()->toIso8601String();
            $snapshot['stripe_refund_reconcile_required'] = false;
            unset($snapshot['stripe_refund_reconcile_reason']);

            $current->forceFill([
                'status' => $newStatus,
                'refunded_at' => $newStatus === 'refunded' ? now() : null,
                'tax_snapshot' => $snapshot,
            ])->save();

            return $current->fresh();
        }, attempts: 1);
    }

    private function markRefundReconciliationRequired(Payment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason): void {
            $current = Payment::query()
                ->where('tenant_id', $payment->tenant_id)
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->first();

            if ($current === null || $current->status !== 'refund_pending') {
                return;
            }

            $current->forceFill([
                'tax_snapshot' => [
                    ...($current->tax_snapshot ?? []),
                    'stripe_refund_reconcile_required' => true,
                    'stripe_refund_reconcile_reason' => $reason,
                    'stripe_refund_reconcile_last_checked_at' => now()->toIso8601String(),
                ],
            ])->save();
        }, attempts: 1);
    }
}
