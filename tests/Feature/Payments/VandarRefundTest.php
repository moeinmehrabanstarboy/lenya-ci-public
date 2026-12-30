<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\VandarRefundService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VandarRefundTest extends TestCase
{
    use RefreshDatabase;

    public function test_vandar_full_refund_sums_all_provider_refund_entries_and_waits_for_reconciliation(): void
    {
        config([
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_payment_id' => 'vandar-transaction-123',
            'status' => 'paid',
            'amount' => 300000000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        Http::fake([
            'api.vandar.io/v3/business/lenya/transaction/vandar-transaction-123/refund' => Http::response([
                'status' => 1,
                'data' => ['results' => [
                    [
                        'id' => 'refund-123',
                        'gateway_transaction_id' => '162203075684',
                        'status' => 'PENDING',
                        'amount' => '150000000',
                    ],
                    [
                        'id' => 'refund-124',
                        'gateway_transaction_id' => '162203075685',
                        'status' => 'PENDING',
                        'amount' => '150000000',
                    ],
                ]],
            ], 200),
        ]);

        $service = app(VandarRefundService::class);
        $refunds = $service->requestFullRefund($payment);

        $this->assertCount(2, $refunds);
        $this->assertSame('refund-123', $refunds[0]['id']);
        $this->assertSame(300000000, $payment->fresh()->tax_snapshot['refund_provider_total']);
        $this->assertSame('refund_pending', $payment->fresh()->status);
        $paymentNumber = (string) $payment->fresh()->tax_snapshot['vandar_refund_payment_number'];
        $this->assertMatchesRegularExpression('/^LENYA-REFUND-[A-Z0-9]{48}$/', $paymentNumber);

        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer vandar_subscription_test')
            && $request->url() === 'https://api.vandar.io/v3/business/lenya/transaction/vandar-transaction-123/refund'
            && $request['payment_number'] === $paymentNumber
            && $request['notify_url'] === rtrim((string) config('app.url'), '/').route('payments.vandar.refund.notify', [], false)
            && ! isset($request['amount']));

        try {
            $service->requestFullRefund($payment->fresh());
            $this->fail('A pending refund must not be submitted a second time.');
        } catch (ValidationException) {
            Http::assertSentCount(1);
        }
    }

    public function test_vandar_refund_request_cannot_lock_a_payment_through_another_tenant_reference(): void
    {
        config([
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);
        app(CurrentTenant::class)->set($tenant);

        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_payment_id' => 'vandar-tenant-scope-refund-001',
            'status' => 'paid',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        $forgedReference = clone $payment;
        $forgedReference->setAttribute('tenant_id', $otherTenant->getKey());
        Http::fake();

        try {
            app(VandarRefundService::class)->requestFullRefund($forgedReference);
            $this->fail('A Payment ID must not be sufficient when its Tenant reference does not match.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseHas('payments', [
                'id' => $payment->getKey(),
                'tenant_id' => $tenant->getKey(),
                'status' => 'paid',
            ]);
        }

        Http::assertNothingSent();
        $this->assertSame('paid', $payment->fresh()->status);
    }

    public function test_vandar_refund_callback_rejects_a_payment_number_shared_across_tenants(): void
    {
        $firstOwner = User::factory()->create();
        $secondOwner = User::factory()->create();
        $firstTenant = app(ProvisionPersonalTenant::class)->execute($firstOwner);
        $secondTenant = app(ProvisionPersonalTenant::class)->execute($secondOwner);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $paymentNumber = 'LENYA-REFUND-DUPLICATE-CROSS-TENANT-001';

        $payments = collect([
            [$firstTenant, 'vandar-refund-duplicate-tenant-a'],
            [$secondTenant, 'vandar-refund-duplicate-tenant-b'],
        ])->map(function (array $entry) use ($plan, $paymentNumber): Payment {
            $tenant = $entry[0];
            app(CurrentTenant::class)->set($tenant);

            return Payment::query()->create([
                'tenant_id' => $tenant->getKey(),
                'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
                'plan_id' => $plan->getKey(),
                'provider' => 'vandar',
                'provider_payment_id' => $entry[1],
                'status' => 'refund_pending',
                'amount' => 1200000,
                'currency' => 'IRR',
                'billing_interval' => 'month',
                'tax_snapshot' => [
                    'vandar_flow' => 'ipg',
                    'vandar_refund_payment_number' => $paymentNumber,
                    'refund_provider_status' => 'accepted_pending_bank',
                    'vandar_refund_requests' => [[
                        'id' => 'refund-duplicate-item',
                        'gateway_transaction_id' => '192203075699',
                        'amount' => 1200000,
                        'status' => 'PENDING',
                    ]],
                ],
            ]);
        });

        $this->post(route('payments.vandar.refund.notify'), [
            'id' => 'vandar-refund-duplicate-callback',
            'transaction_id' => '192203075699',
            'amount' => '1200000',
            'payment_number' => $paymentNumber,
            'status' => 'DONE',
        ])->assertStatus(422);

        foreach ($payments as $payment) {
            $fresh = $payment->fresh();
            $this->assertSame('refund_pending', $fresh->status);
            $this->assertSame('PENDING', $fresh->tax_snapshot['vandar_refund_requests'][0]['status']);
        }

        $this->assertSame(0, PaymentEvent::query()
            ->whereIn('payment_id', $payments->pluck('id'))
            ->where('event_type', 'payment.vandar_refund_item_updated')
            ->count());
    }

    public function test_vandar_retryable_http_response_stays_pending_and_cannot_be_submitted_again(): void
    {
        config([
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_payment_id' => 'vandar-refund-rate-limit-001',
            'status' => 'paid',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        Http::fake([
            'api.vandar.io/v3/business/lenya/transaction/vandar-refund-rate-limit-001/refund' => Http::response([
                'status' => 0,
                'message' => 'rate limited',
            ], 429),
        ]);

        $service = app(VandarRefundService::class);

        try {
            $service->requestFullRefund($payment);
            $this->fail('A retryable provider response must remain ambiguous, not a confirmed rejection.');
        } catch (ValidationException) {
            $pending = $payment->fresh();
            $this->assertSame('refund_pending', $pending->status);
            $this->assertSame('submission_ambiguous', $pending->tax_snapshot['refund_provider_status']);
            $this->assertSame(429, $pending->tax_snapshot['refund_http_status']);
            $this->assertSame(
                'provider_retryable_client_response',
                $pending->tax_snapshot['refund_provider_manual_review_reason'],
            );
            $this->assertTrue($pending->tax_snapshot['refund_reconciliation_required']);
        }

        try {
            $service->requestFullRefund($payment->fresh());
            $this->fail('A pending Vandar refund must never be resubmitted automatically.');
        } catch (ValidationException) {
            Http::assertSentCount(1);
            $this->assertSame('refund_pending', $payment->fresh()->status);
        }
    }

    public function test_vandar_refund_notifications_complete_all_refund_items_idempotently(): void
    {
        config([
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_payment_id' => 'vandar-refund-callback-transaction',
            'status' => 'paid',
            'amount' => 300000000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        Http::fake([
            'api.vandar.io/v3/business/lenya/transaction/vandar-refund-callback-transaction/refund' => Http::response([
                'status' => 1,
                'data' => ['results' => [
                    [
                        'id' => 'refund-callback-item-1',
                        'gateway_transaction_id' => '172203075684',
                        'status' => 'PENDING',
                        'amount' => '150000000',
                    ],
                    [
                        'id' => 'refund-callback-item-2',
                        'gateway_transaction_id' => '172203075685',
                        'status' => 'PENDING',
                        'amount' => '150000000',
                    ],
                ]],
            ], 200),
        ]);

        app(VandarRefundService::class)->requestFullRefund($payment);
        $stored = $payment->fresh();
        $paymentNumber = (string) $stored->tax_snapshot['vandar_refund_payment_number'];

        $firstNotification = [
            'id' => 'vandar-refund-notification-1',
            'transaction_id' => '172203075684',
            'amount' => '150000000',
            'payment_number' => $paymentNumber,
            'status' => 'DONE',
            'ref_code' => 'REF-CODE-001',
        ];

        $this->post(route('payments.vandar.refund.notify'), $firstNotification)
            ->assertOk()
            ->assertJson([
                'received' => true,
                'payment_status' => 'refund_pending',
            ]);

        $afterFirst = $payment->fresh();
        $this->assertSame('refund_pending', $afterFirst->status);
        $this->assertSame(150000000, $afterFirst->tax_snapshot['refund_provider_completed_total']);
        $this->assertSame('DONE', $afterFirst->tax_snapshot['vandar_refund_requests'][0]['status']);

        $conflictingReplay = [
            ...$firstNotification,
            'amount' => '149999999',
        ];
        $this->post(route('payments.vandar.refund.notify'), $conflictingReplay)
            ->assertStatus(422);

        $this->assertSame(1, PaymentEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('payment_id', $payment->getKey())
            ->where('event_type', 'payment.vandar_refund_item_updated')
            ->count());

        $this->post(route('payments.vandar.refund.notify'), $firstNotification)
            ->assertOk()
            ->assertJson([
                'received' => true,
                'payment_status' => 'refund_pending',
            ]);

        $this->assertSame(1, PaymentEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('payment_id', $payment->getKey())
            ->where('event_type', 'payment.vandar_refund_item_updated')
            ->count());

        $secondNotification = [
            'id' => 'vandar-refund-notification-2',
            'transaction_id' => '172203075685',
            'amount' => '150000000',
            'payment_number' => $paymentNumber,
            'status' => 'DONE',
            'ref_code' => 'REF-CODE-002',
        ];

        $this->post(route('payments.vandar.refund.notify'), $secondNotification)
            ->assertOk()
            ->assertJson([
                'received' => true,
                'payment_status' => 'refunded',
            ]);

        // Providers may retry the same terminal refund item with a new callback ID.
        $secondNotificationReplay = [
            ...$secondNotification,
            // Exercise the bounded provider_event_id representation even for
            // the maximum callback ID length accepted by the controller.
            'id' => str_repeat('R', 255),
        ];
        $this->post(route('payments.vandar.refund.notify'), $secondNotificationReplay)
            ->assertOk()
            ->assertJson([
                'received' => true,
                'payment_status' => 'refunded',
            ]);

        $completed = $payment->fresh();
        $this->assertSame('refunded', $completed->status);
        $this->assertNotNull($completed->refunded_at);
        $this->assertSame('completed', $completed->tax_snapshot['refund_provider_status']);
        $this->assertSame(300000000, $completed->tax_snapshot['refund_provider_completed_total']);
        $this->assertSame(0, $completed->tax_snapshot['refund_provider_failed_total']);
        $this->assertSame('DONE', $completed->tax_snapshot['vandar_refund_requests'][1]['status']);
        $refundEvents = PaymentEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('payment_id', $payment->getKey())
            ->where('event_type', 'payment.vandar_refund_item_updated')
            ->get();
        $this->assertCount(2, $refundEvents);
        $this->assertLessThanOrEqual(
            160,
            max($refundEvents->map(static fn (PaymentEvent $event): int => strlen((string) $event->provider_event_id))->all()),
        );
        $this->assertDatabaseHas('payment_events', [
            'tenant_id' => $tenant->getKey(),
            'payment_id' => $payment->getKey(),
            'event_type' => 'payment.status_changed',
            'from_status' => 'refund_pending',
            'to_status' => 'refunded',
        ]);
        Http::assertSentCount(1);
    }

    public function test_failed_vandar_refund_item_requires_manual_review_even_when_other_items_complete(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $paymentNumber = 'LENYA-REFUND-FAILED-ITEM-TEST-001';
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_payment_id' => 'vandar-refund-failed-item',
            'status' => 'refund_pending',
            'amount' => 300000000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => [
                'vandar_flow' => 'ipg',
                'vandar_refund_payment_number' => $paymentNumber,
                'refund_provider_status' => 'accepted_pending_bank',
                'vandar_refund_requests' => [
                    [
                        'id' => 'refund-failed-item-1',
                        'gateway_transaction_id' => '182203075681',
                        'amount' => 150000000,
                        'status' => 'PENDING',
                    ],
                    [
                        'id' => 'refund-failed-item-2',
                        'gateway_transaction_id' => '182203075682',
                        'amount' => 150000000,
                        'status' => 'PENDING',
                    ],
                ],
            ],
        ]);

        $this->post(route('payments.vandar.refund.notify'), [
            'id' => 'vandar-refund-failed-callback',
            'transaction_id' => '182203075681',
            'amount' => '150000000',
            'payment_number' => $paymentNumber,
            'status' => 'FAILED',
        ])->assertOk()->assertJson([
            'received' => true,
            'payment_status' => 'refund_failed',
        ]);

        $this->post(route('payments.vandar.refund.notify'), [
            'id' => 'vandar-refund-success-callback',
            'transaction_id' => '182203075682',
            'amount' => '150000000',
            'payment_number' => $paymentNumber,
            'status' => 'DONE',
        ])->assertOk()->assertJson([
            'received' => true,
            'payment_status' => 'refund_failed',
        ]);

        $updated = $payment->fresh();
        $this->assertSame('refund_failed', $updated->status);
        $this->assertNull($updated->refunded_at);
        $this->assertSame('manual_review_required', $updated->tax_snapshot['refund_provider_status']);
        $this->assertSame(150000000, $updated->tax_snapshot['refund_provider_completed_total']);
        $this->assertSame(150000000, $updated->tax_snapshot['refund_provider_failed_total']);
        $this->assertSame('FAILED', $updated->tax_snapshot['vandar_refund_requests'][0]['status']);
        $this->assertSame('DONE', $updated->tax_snapshot['vandar_refund_requests'][1]['status']);
        $this->assertSame(2, PaymentEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('payment_id', $payment->getKey())
            ->where('event_type', 'payment.vandar_refund_item_updated')
            ->count());
        $this->assertDatabaseMissing('payment_events', [
            'tenant_id' => $tenant->getKey(),
            'payment_id' => $payment->getKey(),
            'event_type' => 'payment.status_changed',
            'to_status' => 'refunded',
        ]);
    }

    public function test_vandar_refund_notifications_reject_unmatched_transaction_amount_without_changing_payment(): void
    {
        config([
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_payment_id' => 'vandar-refund-notify-mismatch',
            'status' => 'refund_pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => [
                'vandar_flow' => 'ipg',
                'vandar_refund_payment_number' => 'LENYA-REFUND-TEST-UNIQUE-001',
                'refund_provider_status' => 'accepted_pending_bank',
                'vandar_refund_requests' => [[
                    'id' => 'refund-mismatch-id',
                    'gateway_transaction_id' => '172203075699',
                    'amount' => 1200000,
                    'status' => 'PENDING',
                ]],
            ],
        ]);

        $this->post(route('payments.vandar.refund.notify'), [
            'id' => 'vandar-refund-notification-mismatch',
            'transaction_id' => '172203075699',
            'amount' => '1199999',
            'payment_number' => 'LENYA-REFUND-TEST-UNIQUE-001',
            'status' => 'DONE',
        ])->assertStatus(422);

        $this->assertSame('refund_pending', $payment->fresh()->status);
        $this->assertSame('PENDING', $payment->fresh()->tax_snapshot['vandar_refund_requests'][0]['status']);
        $this->assertSame(0, PaymentEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('payment_id', $payment->getKey())
            ->where('event_type', 'payment.vandar_refund_item_updated')
            ->count());
    }

    public function test_invalid_vandar_refund_callback_origin_does_not_transition_payment(): void
    {
        config([
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
            'app.url' => 'not-a-valid-origin',
        ]);
        Http::fake();

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_payment_id' => 'vandar-invalid-notify-origin',
            'status' => 'paid',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        try {
            app(VandarRefundService::class)->requestFullRefund($payment);
            $this->fail('A refund must not start without a valid public callback origin.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        // A syntactically valid but overlong callback URL must also fail
        // before the Payment is transitioned or an external request is sent.
        config(['app.url' => 'https://example.com/'.str_repeat('a', 2048)]);

        try {
            app(VandarRefundService::class)->requestFullRefund($payment->fresh());
            $this->fail('An overlong Vandar callback URL must not start a refund.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $fresh = $payment->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertArrayNotHasKey('vandar_refund_payment_number', $fresh->tax_snapshot);
        Http::assertNothingSent();
    }

    public function test_vandar_refund_with_mismatched_total_requires_manual_review_and_is_not_resubmitted(): void
    {
        config([
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $tenant->subscription()->firstOrFail()->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_payment_id' => 'vandar-transaction-mismatch',
            'status' => 'paid',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => ['vandar_flow' => 'ipg'],
        ]);

        Http::fake([
            'api.vandar.io/v3/business/lenya/transaction/vandar-transaction-mismatch/refund' => Http::response([
                'status' => 1,
                'data' => ['results' => [[
                    'id' => 'refund-short',
                    'gateway_transaction_id' => '162203075699',
                    'status' => 'PENDING',
                    'amount' => '1100000',
                ]]],
            ], 200),
        ]);

        $service = app(VandarRefundService::class);

        try {
            $service->requestFullRefund($payment);
            $this->fail('A partial provider refund must not be accepted as a full refund.');
        } catch (ValidationException) {
            $pending = $payment->fresh();
            $this->assertSame('refund_failed', $pending->status);
            $this->assertSame('manual_review_required', $pending->tax_snapshot['refund_provider_status']);
            $this->assertSame('provider_refund_total_mismatch', $pending->tax_snapshot['refund_provider_manual_review_reason']);
            $this->assertSame(1100000, $pending->tax_snapshot['refund_provider_total']);
            $this->assertSame(1200000, $pending->tax_snapshot['refund_expected_total']);
        }

        try {
            $service->requestFullRefund($payment->fresh());
            $this->fail('A refund requiring manual review must not be submitted again.');
        } catch (ValidationException) {
            Http::assertSentCount(1);
        }
    }
}
