<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentWebhookEvent;
use App\Models\Subscription;
use App\Services\Subscriptions\ApplySubscriptionProviderTransition;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $signature = (string) $request->header('Stripe-Signature');
        $secret = (string) config('services.stripe.webhook_secret');

        if ($secret === '' || $this->validSignature($payload, $signature, $secret) === false) {
            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        $event = json_decode($payload, true);

        if (is_array($event) === false
            || is_string($event['id'] ?? null) === false
            || trim($event['id']) === ''
            || strlen($event['id']) > 255
            || is_string($event['type'] ?? null) === false
            || trim($event['type']) === ''
            || strlen($event['type']) > 120) {
            return response()->json(['message' => 'Invalid event.'], 400);
        }

        try {
            DB::transaction(function () use ($event): void {
                $record = PaymentWebhookEvent::query()
                    ->where('provider', 'stripe')
                    ->where('event_id', $event['id'])
                    ->lockForUpdate()
                    ->first();

                // A completed event is idempotent. A legacy/incomplete event
                // is replayable only with the same signed event type.
                if ($record !== null && $record->processed_at !== null) {
                    return;
                }

                if ($record !== null && ! hash_equals((string) $record->event_type, (string) $event['type'])) {
                    throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                        400,
                        'Stripe event identity does not match the stored event envelope.',
                    );
                }

                $record ??= PaymentWebhookEvent::query()->create([
                    'provider' => 'stripe',
                    'event_id' => $event['id'],
                    'event_type' => $event['type'],
                ]);

                if ($event['type'] === 'invoice.payment_failed') {
                    $invoice = $event['data']['object'] ?? [];
                    $stripeSubscriptionId = $this->subscriptionIdFromInvoice($invoice);

                    if (is_string($stripeSubscriptionId)) {
                        $payment = Payment::query()
                            ->where('provider', 'stripe')
                            ->where('provider_subscription_id', $stripeSubscriptionId)
                            ->latest('id')
                            ->first();

                        if ($payment !== null) {
                            $invoiceId = $invoice['id'] ?? null;

                            $invoiceAmount = filter_var(
                                $invoice['amount_due'] ?? $invoice['total'] ?? null,
                                FILTER_VALIDATE_INT,
                            );
                            $invoiceCurrency = strtoupper((string) ($invoice['currency'] ?? ''));
                            $invoiceIdentityIsValid = is_string($invoiceId)
                                && $invoiceId !== ''
                                && strlen($invoiceId) <= 255;
                            $invoiceFinancialDataIsValid = $invoiceAmount !== false
                                && $invoiceAmount > 0
                                && preg_match('/^[A-Z]{3}$/', $invoiceCurrency) === 1
                                && $invoiceCurrency === strtoupper((string) $payment->currency);

                            if ($invoiceIdentityIsValid && $invoiceFinancialDataIsValid) {
                                Payment::query()->firstOrCreate(
                                    ['provider_invoice_id' => $invoiceId],
                                    [
                                        'tenant_id' => $payment->tenant_id,
                                        'subscription_id' => $payment->subscription_id,
                                        'plan_id' => $payment->plan_id,
                                        'provider' => 'stripe',
                                        'provider_subscription_id' => $stripeSubscriptionId,
                                        'status' => 'failed',
                                        'amount' => (int) $invoiceAmount,
                                        'currency' => $invoiceCurrency,
                                        'billing_interval' => $payment->billing_interval,
                                        'provider_invoice_number' => $invoice['number'] ?? null,
                                        'hosted_invoice_url' => $invoice['hosted_invoice_url'] ?? null,
                                        'invoice_pdf_url' => $invoice['invoice_pdf'] ?? null,
                                        'tax_amount' => $this->invoiceTaxAmount($invoice),
                                        'invoice_number' => 'LEN-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
                                        'tax_snapshot' => [
                                            'stripe_invoice_id' => $invoiceId,
                                            'stripe_payment_attempt_failed' => true,
                                            'attempt_count' => (int) ($invoice['attempt_count'] ?? 0),
                                        ],
                                    ],
                                );
                            } else {
                                report(new \RuntimeException(
                                    'Stripe failed invoice data does not match the stored payment currency or required amount/identifier bounds.',
                                ));
                            }

                            $subscription = Subscription::withoutGlobalScopes()
                                ->where('tenant_id', $payment->tenant_id)
                                ->where('payment_provider', 'stripe')
                                ->where('provider_subscription_id', $stripeSubscriptionId)
                                ->where('status', Subscription::STATUS_ACTIVE)
                                ->lockForUpdate()
                                ->first();

                            if ($subscription !== null) {
                                app(ApplySubscriptionProviderTransition::class)->execute(
                                    $subscription,
                                    ['status' => Subscription::STATUS_PAST_DUE],
                                    'payment_past_due',
                                    [
                                        'provider' => 'stripe',
                                        'provider_event_id' => $event['id'],
                                        'provider_event_created' => $event['created'] ?? null,
                                        'provider_subscription_id' => $stripeSubscriptionId,
                                        'invoice_id' => $invoice['id'] ?? null,
                                    ],
                                );
                            }
                        }
                    }
                }

                if ($event['type'] === 'invoice.paid') {
                    $invoice = $event['data']['object'] ?? [];
                    $stripeSubscriptionId = $this->subscriptionIdFromInvoice($invoice);
                    $paymentIntent = $this->paymentIntentFromInvoice($invoice);
                    $invoiceId = $invoice['id'] ?? null;
                    $amountPaid = filter_var($invoice['amount_paid'] ?? null, FILTER_VALIDATE_INT);
                    $amountRemaining = filter_var($invoice['amount_remaining'] ?? null, FILTER_VALIDATE_INT);
                    $invoiceCurrency = strtoupper((string) ($invoice['currency'] ?? ''));
                    $billingReason = $invoice['billing_reason'] ?? null;
                    $invoiceLines = data_get($invoice, 'lines.data', []);
                    $linesComplete = data_get($invoice, 'lines.has_more', false) === false;

                    $originalPayment = is_string($stripeSubscriptionId)
                        ? Payment::query()
                            ->where('provider', 'stripe')
                            ->where('provider_subscription_id', $stripeSubscriptionId)
                            ->latest('id')
                            ->get()
                            ->first(static fn (Payment $payment): bool => filled(
                                $payment->tax_snapshot['stripe_price_id'] ?? null,
                            ))
                        : null;

                    $expectedPriceId = $originalPayment?->tax_snapshot['stripe_price_id'] ?? null;
                    $subscriptionLines = is_array($invoiceLines)
                        ? array_values(array_filter($invoiceLines, static function ($line) use ($expectedPriceId): bool {
                            if (! is_array($line)
                                || ($line['type'] ?? null) !== 'subscription'
                                || ($line['proration'] ?? false) === true
                                || (int) ($line['quantity'] ?? 0) !== 1) {
                                return false;
                            }

                            $linePriceId = data_get($line, 'price.id')
                                ?? data_get($line, 'pricing.price_details.price');

                            return is_string($expectedPriceId)
                                && $expectedPriceId !== ''
                                && is_string($linePriceId)
                                && hash_equals($expectedPriceId, $linePriceId);
                        }))
                        : [];

                    $matchingLine = count($subscriptionLines) === 1 ? $subscriptionLines[0] : null;
                    $periodStart = $matchingLine['period']['start'] ?? null;
                    $periodEnd = $matchingLine['period']['end'] ?? null;
                    $periodStart = filter_var($periodStart, FILTER_VALIDATE_INT);
                    $periodEnd = filter_var($periodEnd, FILTER_VALIDATE_INT);

                    $invoiceIsCollected = ($invoice['status'] ?? null) === 'paid'
                        && ($invoice['paid'] ?? false) === true
                        && ($invoice['paid_out_of_band'] ?? false) !== true
                        && $amountPaid !== false
                        && $amountPaid > 0
                        && $amountRemaining === 0
                        && is_string($invoiceId)
                        && $invoiceId !== ''
                        && is_string($stripeSubscriptionId)
                        && is_string($paymentIntent)
                        && $invoiceCurrency !== ''
                        && in_array($billingReason, ['subscription_create', 'subscription_cycle'], true)
                        && $linesComplete
                        && $matchingLine !== null
                        && $periodStart !== false
                        && $periodEnd !== false
                        && $periodEnd > now()->timestamp
                        && $periodStart < $periodEnd
                        && $originalPayment !== null
                        && $originalPayment->status === 'paid'
                        && strtoupper((string) $originalPayment->currency) === $invoiceCurrency;

                    if ($invoiceIsCollected) {
                        $subscription = Subscription::withoutGlobalScopes()
                            ->where('tenant_id', $originalPayment->tenant_id)
                            ->where('payment_provider', 'stripe')
                            ->where('provider_subscription_id', $stripeSubscriptionId)
                            ->lockForUpdate()
                            ->first();

                        if ($subscription !== null) {
                            $existingPayment = Payment::query()
                                ->where('provider_payment_id', $paymentIntent)
                                ->first();

                            $invoiceAttributes = [
                                'provider_invoice_id' => $invoiceId,
                                'provider_invoice_number' => $invoice['number'] ?? null,
                                'hosted_invoice_url' => $invoice['hosted_invoice_url'] ?? null,
                                'invoice_pdf_url' => $invoice['invoice_pdf'] ?? null,
                                'tax_amount' => $this->invoiceTaxAmount($invoice),
                            ];

                            if ($existingPayment !== null) {
                                $samePaymentIdentity = (int) $existingPayment->tenant_id === (int) $originalPayment->tenant_id
                                    && $existingPayment->provider === 'stripe'
                                    && (int) $existingPayment->plan_id === (int) $originalPayment->plan_id
                                    && (int) ($existingPayment->subscription_id ?? $subscription->getKey()) === (int) $subscription->getKey()
                                    && $existingPayment->provider_subscription_id === $stripeSubscriptionId
                                    && strtoupper((string) $existingPayment->currency) === $invoiceCurrency
                                    && in_array($existingPayment->status, ['paid', 'refund_pending', 'refunded'], true)
                                    && ($existingPayment->provider_invoice_id === null
                                        || $existingPayment->provider_invoice_id === $invoiceId);

                                if ($samePaymentIdentity) {
                                    $existingPayment->forceFill([
                                        ...$invoiceAttributes,
                                        'subscription_id' => $existingPayment->subscription_id ?? $subscription->getKey(),
                                    ])->save();
                                } else {
                                    throw new \RuntimeException('Stripe invoice PaymentIntent is already linked to a different payment identity.');
                                }
                            } else {
                                $invoiceSubtotal = filter_var($invoice['subtotal'] ?? null, FILTER_VALIDATE_INT);
                                $invoiceTax = filter_var($this->invoiceTaxAmount($invoice), FILTER_VALIDATE_INT);

                                if ($invoiceSubtotal === false || $invoiceTax === false) {
                                    throw new \RuntimeException('Stripe paid invoice did not include valid subtotal/tax amounts.');
                                }

                                Payment::query()->create([
                                    'tenant_id' => $originalPayment->tenant_id,
                                    'subscription_id' => $subscription->getKey(),
                                    'plan_id' => $originalPayment->plan_id,
                                    'provider' => 'stripe',
                                    'provider_payment_id' => $paymentIntent,
                                    'provider_subscription_id' => $stripeSubscriptionId,
                                    'status' => 'paid',
                                    'amount' => (int) $amountPaid,
                                    'currency' => $invoiceCurrency,
                                    'billing_interval' => $originalPayment->billing_interval,
                                    'invoice_number' => 'LEN-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
                                    'paid_at' => is_numeric(data_get($invoice, 'status_transitions.paid_at'))
                                        ? now()->setTimestamp((int) data_get($invoice, 'status_transitions.paid_at'))
                                        : now(),
                                    'tax_snapshot' => [
                                        'stripe_invoice_id' => $invoiceId,
                                        'stripe_price_id' => $expectedPriceId,
                                        'stripe_price_amount' => $originalPayment->tax_snapshot['stripe_price_amount'] ?? null,
                                        'stripe_invoice_subtotal' => (int) $invoiceSubtotal,
                                        'stripe_invoice_tax' => (int) $invoiceTax,
                                        'stripe_charge_amount' => (int) $amountPaid,
                                        'stripe_charge_currency' => $invoiceCurrency,
                                        'stripe_billing_reason' => $billingReason,
                                        'stripe_period_start' => (int) $periodStart,
                                        'stripe_period_end' => (int) $periodEnd,
                                    ],
                                    ...$invoiceAttributes,
                                ]);
                            }

                            app(ApplySubscriptionProviderTransition::class)->execute(
                                $subscription,
                                [
                                    'status' => Subscription::STATUS_ACTIVE,
                                    'starts_at' => now()->setTimestamp((int) $periodStart),
                                    'ends_at' => now()->setTimestamp((int) $periodEnd),
                                ],
                                'renewed',
                                [
                                    'provider' => 'stripe',
                                    'provider_event_id' => $event['id'],
                                    'provider_event_created' => $event['created'] ?? null,
                                    'provider_subscription_id' => $stripeSubscriptionId,
                                    'invoice_id' => $invoiceId,
                                    'payment_intent' => $paymentIntent,
                                    'price_id' => $expectedPriceId,
                                    'amount_paid' => (int) $amountPaid,
                                    'currency' => $invoiceCurrency,
                                ],
                            );
                        }
                    }
                }

                if ($event['type'] === 'charge.refunded') {
                    $this->applyChargeRefund($event['data']['object'] ?? [], (string) $event['id']);
                }

                if ($event['type'] === 'customer.subscription.updated') {
                    $stripeSubscription = $event['data']['object'] ?? [];
                    $stripeSubscriptionId = $stripeSubscription['id'] ?? null;

                    if (is_string($stripeSubscriptionId)) {
                        $payment = Payment::query()
                            ->where('provider', 'stripe')
                            ->where('provider_subscription_id', $stripeSubscriptionId)
                            ->latest('id')
                            ->first();

                        if ($payment !== null) {
                            $providerStatus = $stripeSubscription['status'] ?? null;
                            $mappedStatus = match ($providerStatus) {
                                'active', 'trialing' => Subscription::STATUS_ACTIVE,
                                'past_due', 'unpaid', 'paused' => Subscription::STATUS_PAST_DUE,
                                'canceled', 'incomplete_expired' => Subscription::STATUS_CANCELED,
                                default => null,
                            };

                            if ($mappedStatus !== null) {
                                $subscription = Subscription::withoutGlobalScopes()
                                    ->where('tenant_id', $payment->tenant_id)
                                    ->where('payment_provider', 'stripe')
                                    ->where('provider_subscription_id', $stripeSubscriptionId)
                                    ->lockForUpdate()
                                    ->first();

                                if ($subscription !== null) {
                                    app(ApplySubscriptionProviderTransition::class)->execute(
                                        $subscription,
                                        [
                                            'status' => $mappedStatus,
                                            'cancel_at_period_end' => (bool) ($stripeSubscription['cancel_at_period_end'] ?? false),
                                            'canceled_at' => $mappedStatus === Subscription::STATUS_CANCELED ? now() : null,
                                        ],
                                        'provider_status_changed',
                                        [
                                            'provider' => 'stripe',
                                            'provider_event_id' => $event['id'],
                                            'provider_event_created' => $event['created'] ?? null,
                                            'provider_subscription_id' => $stripeSubscriptionId,
                                            'provider_status' => $providerStatus,
                                        ],
                                    );
                                }
                            }
                        }
                    }
                }

                if ($event['type'] === 'customer.subscription.deleted') {
                    $stripeSubscriptionId = data_get($event, 'data.object.id');

                    if (is_string($stripeSubscriptionId)) {
                        $payment = Payment::query()
                            ->where('provider', 'stripe')
                            ->where('provider_subscription_id', $stripeSubscriptionId)
                            ->latest('id')
                            ->first();

                        if ($payment) {
                            $subscription = Subscription::withoutGlobalScopes()
                                ->where('tenant_id', $payment->tenant_id)
                                ->where('payment_provider', 'stripe')
                                ->where('provider_subscription_id', $stripeSubscriptionId)
                                ->lockForUpdate()
                                ->first();

                            if ($subscription !== null) {
                                app(ApplySubscriptionProviderTransition::class)->execute(
                                    $subscription,
                                    [
                                        'status' => Subscription::STATUS_CANCELED,
                                        'cancel_at_period_end' => false,
                                        'canceled_at' => now(),
                                    ],
                                    'provider_canceled',
                                    [
                                        'provider' => 'stripe',
                                        'provider_event_id' => $event['id'],
                                        'provider_event_created' => $event['created'] ?? null,
                                        'provider_subscription_id' => $stripeSubscriptionId,
                                    ],
                                );
                            }
                        }
                    }
                }

                if ($event['type'] === 'checkout.session.completed') {
                    $session = $event['data']['object'] ?? [];
                    $paymentId = filter_var($session['metadata']['payment_id'] ?? null, FILTER_VALIDATE_INT);

                    if ($paymentId) {
                        $payment = Payment::query()->lockForUpdate()->find($paymentId);

                        if ($payment !== null && $payment->status === 'pending'
                            && ($session['payment_status'] ?? null) === 'paid'
                            && (int) ($session['amount_subtotal'] ?? -1) === (int) $payment->amount
                            && filter_var($session['amount_total'] ?? null, FILTER_VALIDATE_INT) !== false
                            && (int) ($session['amount_total'] ?? -1) >= (int) $payment->amount
                            && ($session['id'] ?? null) === $payment->provider_checkout_id
                            && strtolower((string) ($session['currency'] ?? '')) === strtolower($payment->currency)) {
                            $tenantId = (int) ($session['metadata']['tenant_id'] ?? 0);
                            $planId = (int) ($session['metadata']['plan_id'] ?? 0);

                            if ($tenantId === (int) $payment->tenant_id && $planId === (int) $payment->plan_id) {
                                $subscription = Subscription::withoutGlobalScopes()
                                    ->where('tenant_id', $payment->tenant_id)
                                    ->lockForUpdate()
                                    ->first();

                                if ($subscription) {
                                    app(ApplySubscriptionProviderTransition::class)->execute(
                                        $subscription,
                                        [
                                            'plan_id' => $payment->plan_id,
                                            'status' => Subscription::STATUS_ACTIVE,
                                            'starts_at' => now(),
                                            'ends_at' => now()->add($payment->billing_interval === 'year' ? '1 year' : '1 month'),
                                            'cancel_at_period_end' => false,
                                            'canceled_at' => null,
                                        ],
                                        'activated',
                                        [
                                            'provider' => 'stripe',
                                            'provider_event_id' => $event['id'],
                                            'provider_event_created' => $event['created'] ?? null,
                                            'provider_subscription_id' => $session['subscription'] ?? null,
                                            'checkout_session_id' => $session['id'] ?? null,
                                        ],
                                    );
                                }

                                if ($subscription === null) {
                                    throw new \RuntimeException('A paid checkout references a tenant without a subscription record.');
                                }

                                $invoiceId = $session['invoice'] ?? null;
                                $invoiceDetails = [];

                                if (is_string($invoiceId) && filled(config('services.stripe.secret'))) {
                                    $invoiceResponse = Http::withToken((string) config('services.stripe.secret'))
                                        ->acceptJson()
                                        ->timeout(10)
                                        ->get('https://api.stripe.com/v1/invoices/'.rawurlencode($invoiceId));

                                    if ($invoiceResponse->successful()) {
                                        $invoiceDetails = $invoiceResponse->json();
                                    }
                                }

                                $payment->forceFill([
                                    'subscription_id' => $subscription?->getKey(),
                                    'provider_payment_id' => $session['payment_intent'] ?? null,
                                    'provider_subscription_id' => $session['subscription'] ?? null,
                                    'provider_invoice_id' => $invoiceId,
                                    'provider_invoice_number' => $invoiceDetails['number'] ?? null,
                                    'hosted_invoice_url' => $invoiceDetails['hosted_invoice_url'] ?? null,
                                    'invoice_pdf_url' => $invoiceDetails['invoice_pdf'] ?? null,
                                    'tax_amount' => $this->invoiceTaxAmount($invoiceDetails),
                                    'status' => 'paid',
                                    'paid_at' => now(),
                                    'tax_snapshot' => [
                                        ...($payment->tax_snapshot ?? []),
                                        'stripe_charge_amount' => (int) $session['amount_total'],
                                        'stripe_charge_currency' => strtoupper((string) $session['currency']),
                                    ],
                                    'invoice_number' => 'LEN-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
                                ])->save();
                            }
                        }
                    }
                }

                $record->forceFill(['processed_at' => now()])->save();
            });
        } catch (QueryException $exception) {
            // A concurrent duplicate delivery is acknowledged only after the
            // winning transaction has durably marked the event complete.
            // Legacy/incomplete records must remain retryable after DB errors.
            $completed = PaymentWebhookEvent::query()
                ->where('provider', 'stripe')
                ->where('event_id', $event['id'])
                ->whereNotNull('processed_at')
                ->exists();

            if (! $completed) {
                throw $exception;
            }
        }

        return response()->json(['received' => true]);
    }

    private function applyChargeRefund(array $charge, string $eventId): void
    {
        $paymentIntent = $charge['payment_intent'] ?? null;
        $paymentIntent = is_array($paymentIntent) ? ($paymentIntent['id'] ?? null) : $paymentIntent;
        if (! is_string($paymentIntent) || $paymentIntent === '') {
            return;
        }

        $payment = Payment::query()->where('provider', 'stripe')
            ->where('provider_payment_id', $paymentIntent)->lockForUpdate()->first();
        if ($payment === null || ! in_array($payment->status, ['paid', 'refund_pending'], true)) {
            return;
        }

        $chargeAmount = filter_var($charge['amount'] ?? null, FILTER_VALIDATE_INT);
        $amountRefunded = filter_var($charge['amount_refunded'] ?? null, FILTER_VALIDATE_INT);
        $currency = strtoupper((string) ($charge['currency'] ?? ''));
        if ($chargeAmount === false || $amountRefunded === false
            || $amountRefunded < 0 || $amountRefunded > $chargeAmount
            || $currency !== strtoupper((string) $payment->currency)) {
            report(new \RuntimeException('Stripe refund event does not match the original payment amount or currency.'));

            return;
        }

        $snapshot = $payment->tax_snapshot ?? [];
        $originalChargeAmount = filter_var(
            $snapshot['stripe_charge_amount'] ?? $payment->amount,
            FILTER_VALIDATE_INT,
        );

        if ($originalChargeAmount === false || (int) $originalChargeAmount < 1
            || (int) $chargeAmount !== (int) $originalChargeAmount) {
            report(new \RuntimeException('Stripe refund event amount does not match the recorded captured amount.'));

            return;
        }

        $previous = filter_var($snapshot['stripe_amount_refunded'] ?? 0, FILTER_VALIDATE_INT);
        $previous = $previous === false ? 0 : (int) $previous;
        if ($amountRefunded === 0 || $amountRefunded <= $previous) {
            return;
        }

        $occurredAt = now();
        $chargeId = is_string($charge['id'] ?? null) ? $charge['id'] : null;
        $updatedSnapshot = [...$snapshot,
            'stripe_amount_refunded' => (int) $amountRefunded,
            'stripe_refund_charge_id' => $chargeId,
            'stripe_last_refund_event_id' => $eventId,
            'stripe_last_refund_at' => $occurredAt->toIso8601String(),
        ];

        if ((int) $amountRefunded < (int) $originalChargeAmount) {
            $payment->forceFill(['tax_snapshot' => $updatedSnapshot])->save();
            PaymentEvent::query()->create([
                'tenant_id' => $payment->tenant_id, 'payment_id' => $payment->getKey(),
                'event_type' => 'payment.partial_refunded', 'from_status' => $payment->status,
                'to_status' => $payment->status, 'provider_event_id' => $eventId,
                'metadata' => [
                    'provider' => 'stripe', 'charge_id' => $chargeId,
                    'amount_refunded' => (int) $amountRefunded, 'previous_amount_refunded' => $previous,
                    'remaining_amount' => (int) $originalChargeAmount - (int) $amountRefunded,
                    'original_amount' => (int) $originalChargeAmount, 'plan_amount' => (int) $payment->amount, 'currency' => $payment->currency,
                ],
                'created_at' => $occurredAt,
            ]);

            return;
        }

        if (($charge['refunded'] ?? false) !== true) {
            report(new \RuntimeException('Stripe refund total equals original amount without final refunded state.'));

            return;
        }

        $previousStatus = $payment->status;
        $payment->forceFill([
            'status' => 'refunded', 'refunded_at' => $occurredAt, 'tax_snapshot' => $updatedSnapshot,
        ])->save();
        PaymentEvent::query()->create([
            'tenant_id' => $payment->tenant_id, 'payment_id' => $payment->getKey(),
            'event_type' => 'payment.provider_refunded', 'from_status' => $previousStatus,
            'to_status' => 'refunded', 'provider_event_id' => $eventId,
            'metadata' => [
                'provider' => 'stripe', 'charge_id' => $chargeId,
                'amount_refunded' => (int) $amountRefunded,
                'original_amount' => (int) $originalChargeAmount, 'plan_amount' => (int) $payment->amount, 'currency' => $payment->currency,
            ],
            'created_at' => $occurredAt,
        ]);
    }

    private function subscriptionIdFromInvoice(array $invoice): ?string
    {
        $subscriptionId = data_get($invoice, 'parent.subscription_details.subscription')
            ?? ($invoice['subscription'] ?? null)
            ?? data_get($invoice, 'lines.data.0.parent.subscription_item_details.subscription')
            ?? data_get($invoice, 'lines.data.0.subscription');

        return is_string($subscriptionId) ? $subscriptionId : null;
    }

    private function paymentIntentFromInvoice(array $invoice): ?string
    {
        $paymentIntent = $invoice['payment_intent'] ?? null;

        if (is_string($paymentIntent)) {
            return $paymentIntent;
        }

        $payments = data_get($invoice, 'payments.data', []);

        foreach ($payments as $invoicePayment) {
            if (data_get($invoicePayment, 'status') !== 'paid'
                || data_get($invoicePayment, 'payment.type') !== 'payment_intent') {
                continue;
            }

            $paymentIntent = data_get($invoicePayment, 'payment.payment_intent');
            $paymentIntent = is_array($paymentIntent) ? ($paymentIntent['id'] ?? null) : $paymentIntent;

            if (is_string($paymentIntent)) {
                return $paymentIntent;
            }
        }

        $invoiceId = $invoice['id'] ?? null;
        $secret = (string) config('services.stripe.secret');

        if (is_string($invoiceId) === false || $secret === '') {
            return null;
        }

        $response = Http::withToken($secret)
            ->acceptJson()
            ->timeout(10)
            ->get('https://api.stripe.com/v1/invoices/'.rawurlencode($invoiceId).'?expand%5B%5D=payments.data.payment.payment_intent');

        if ($response->successful() === false) {
            return null;
        }

        foreach (data_get($response->json(), 'payments.data', []) as $invoicePayment) {
            if (data_get($invoicePayment, 'status') !== 'paid'
                || data_get($invoicePayment, 'payment.type') !== 'payment_intent') {
                continue;
            }

            $paymentIntent = data_get($invoicePayment, 'payment.payment_intent');
            $paymentIntent = is_array($paymentIntent) ? ($paymentIntent['id'] ?? null) : $paymentIntent;

            if (is_string($paymentIntent)) {
                return $paymentIntent;
            }
        }

        return null;
    }

    private function invoiceTaxAmount(array $invoice): int
    {
        $taxAmounts = $invoice['total_tax_amounts'] ?? $invoice['total_taxes'] ?? [];

        return (int) collect($taxAmounts)->sum('amount');
    }

    private function validSignature(string $payload, string $header, string $secret): bool
    {
        $parts = [];
        foreach (explode(',', $header) as $item) {
            [$key, $value] = array_pad(explode('=', trim($item), 2), 2, null);
            if ($key !== null && $value !== null) {
                $parts[$key][] = $value;
            }
        }

        $timestamp = filter_var($parts['t'][0] ?? null, FILTER_VALIDATE_INT);
        $signatures = $parts['v1'] ?? [];

        if ($timestamp === false || $timestamp === 0 || abs(time() - $timestamp) > 300 || $signatures === []) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        foreach ($signatures as $candidate) {
            if (is_string($candidate) && hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }
}
