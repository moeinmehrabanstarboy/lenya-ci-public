<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class StripeRefundService
{
    public function requestFullRefund(Payment $payment, int $actorId): Payment
    {
        $secret = (string) config('services.stripe.secret');

        if ($secret === '') {
            throw ValidationException::withMessages([
                'payment' => 'اتصال بازپرداخت Stripe پیکربندی نشده است.',
            ]);
        }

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

            if ($locked->provider !== 'stripe'
                || ! filled($locked->provider_payment_id)
                || ! in_array($locked->status, ['paid', 'refund_pending'], true)) {
                throw ValidationException::withMessages([
                    'payment' => 'این پرداخت در وضعیت قابل بازپرداخت نیست یا بازپرداخت آن قبلاً نهایی شده است.',
                ]);
            }

            $snapshot = $locked->tax_snapshot ?? [];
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

            return $locked;
        }, attempts: 1);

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
            if ($response->clientError()) {
                DB::transaction(function () use ($lockedPayment, $response): void {
                    $current = Payment::query()->lockForUpdate()->findOrFail($lockedPayment->getKey());

                    if ($current->status === 'refund_pending') {
                        $current->forceFill([
                            'status' => 'refund_failed',
                            'tax_snapshot' => [
                                ...($current->tax_snapshot ?? []),
                                'stripe_refund_error_status' => $response->status(),
                                'stripe_refund_failed_at' => now()->toIso8601String(),
                            ],
                        ])->save();
                    }
                }, attempts: 1);
            }

            report(new \RuntimeException('Stripe refund request failed: '.$response->status()));

            throw ValidationException::withMessages([
                'payment' => 'درخواست بازپرداخت توسط Stripe پذیرفته نشد؛ وضعیت آن را در پنل درگاه بررسی کنید.',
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
            throw ValidationException::withMessages([
                'payment' => 'جزئیات بازپرداخت برگشتی از Stripe با مبلغ و ارز پرداخت اصلی مطابقت ندارد؛ وضعیت در انتظار بررسی باقی ماند.',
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
            $current = Payment::query()->lockForUpdate()->findOrFail($lockedPayment->getKey());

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
                ],
            ])->save();

            return $current->fresh();
        }, attempts: 1);
    }
}
