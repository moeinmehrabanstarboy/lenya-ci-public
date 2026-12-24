<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\VandarSubscriptionBillingService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VandarSubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_late_failed_vandar_withdrawal_from_an_older_period_does_not_regress_current_subscription(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $currentPeriodEnd = now()->addMonths(2);
        $oldPeriodEnd = now()->subDay();

        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-late-failure',
            'starts_at' => now()->subMonth(),
            'ends_at' => $currentPeriodEnd,
        ])->save();

        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_subscription_id' => 'authorization-late-failure',
            'provider_withdrawal_id' => 'withdrawal-old-period-failed',
            'billing_period_key' => 'vandar:subscription:'.$subscription->getKey().':old-period',
            'billing_attempt' => 1,
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => [
                'vandar_flow' => 'direct_debit_renewal',
                'period_start' => now()->subMonths(2)->toIso8601String(),
                'period_end' => $oldPeriodEnd->toIso8601String(),
                'vandar_track_id' => 'lenya-old-period-failure',
            ],
        ]);

        Http::fake([
            'api.vandar.io/v3/business/lenya/subscription/withdrawal/withdrawal-old-period-failed' => Http::response([
                'result' => ['withdrawal' => [
                    'id' => 'withdrawal-old-period-failed',
                    'authorization_id' => 'authorization-late-failure',
                    'track_id' => 'lenya-old-period-failure',
                    'amount' => 1200000,
                    'status' => 'FAILED',
                    'error_code' => 'BANK_DECLINED',
                ]],
            ], 200),
        ]);

        $updated = app(VandarSubscriptionBillingService::class)->reconcileWithdrawal(
            'withdrawal-old-period-failed',
            'authorization-late-failure',
        );

        $this->assertSame('failed', $updated->status);
        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertSame(
            $currentPeriodEnd->toDateTimeString(),
            $subscription->fresh()->ends_at->toDateTimeString(),
        );
        $this->assertSame(
            0,
            DB::table('subscription_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('subscription_id', $subscription->getKey())
                ->where('event_type', 'payment_past_due')
                ->count(),
        );
        $this->assertDatabaseHas('payment_events', [
            'tenant_id' => $tenant->getKey(),
            'payment_id' => $payment->getKey(),
            'event_type' => 'payment.status_changed',
            'from_status' => 'pending',
            'to_status' => 'failed',
        ]);
    }

    public function test_late_successful_vandar_withdrawal_from_an_older_period_is_recorded_without_regressing_subscription(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $currentPeriodEnd = now()->addMonths(2);
        $oldPeriodEnd = now()->subDay();

        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-late-success',
            'starts_at' => now()->subMonth(),
            'ends_at' => $currentPeriodEnd,
        ])->save();

        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_subscription_id' => 'authorization-late-success',
            'provider_withdrawal_id' => 'withdrawal-old-period-success',
            'billing_period_key' => 'vandar:subscription:'.$subscription->getKey().':old-period-success',
            'billing_attempt' => 1,
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => [
                'vandar_flow' => 'direct_debit_renewal',
                'period_start' => now()->subMonths(2)->toIso8601String(),
                'period_end' => $oldPeriodEnd->toIso8601String(),
                'vandar_track_id' => 'lenya-old-period-success',
            ],
        ]);

        Http::fake([
            'api.vandar.io/v3/business/lenya/subscription/withdrawal/withdrawal-old-period-success' => Http::response([
                'result' => ['withdrawal' => [
                    'id' => 'withdrawal-old-period-success',
                    'authorization_id' => 'authorization-late-success',
                    'track_id' => 'lenya-old-period-success',
                    'amount' => 1200000,
                    'status' => 'DONE',
                    'gateway_transaction_id' => 'gateway-txn-old-period-success',
                    'payment_number' => 'payment-number-old-period-success',
                ]],
            ], 200),
        ]);

        $updated = app(VandarSubscriptionBillingService::class)->reconcileWithdrawal(
            'withdrawal-old-period-success',
            'authorization-late-success',
        );

        $this->assertSame('paid', $updated->status);
        $this->assertSame('gateway-txn-old-period-success', $updated->provider_payment_id);
        $this->assertSame(
            'stale_or_mismatched_period',
            $updated->tax_snapshot['vandar_subscription_transition_skipped'],
        );
        $this->assertSame(1, Http::recorded()->count());

        $freshSubscription = $subscription->fresh();
        $this->assertSame(Subscription::STATUS_ACTIVE, $freshSubscription->status);
        $this->assertSame(
            $currentPeriodEnd->toDateTimeString(),
            $freshSubscription->ends_at->toDateTimeString(),
        );
        $this->assertSame((int) $plan->getKey(), (int) $freshSubscription->plan_id);
        $this->assertSame(0, DB::table('subscription_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('subscription_id', $subscription->getKey())
            ->where('event_type', 'renewed')
            ->count());
        $this->assertDatabaseHas('payment_events', [
            'tenant_id' => $tenant->getKey(),
            'payment_id' => $payment->getKey(),
            'event_type' => 'payment.status_changed',
            'from_status' => 'pending',
            'to_status' => 'paid',
        ]);
    }

    public function test_late_refunded_vandar_withdrawal_from_an_older_period_does_not_regress_current_subscription(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $currentPeriodEnd = now()->addMonths(2);
        $oldPeriodEnd = now()->subDay();

        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-late-refund',
            'starts_at' => now()->subMonth(),
            'ends_at' => $currentPeriodEnd,
        ])->save();

        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_subscription_id' => 'authorization-late-refund',
            'provider_withdrawal_id' => 'withdrawal-old-period-refund',
            'billing_period_key' => 'vandar:subscription:'.$subscription->getKey().':old-period-refund',
            'billing_attempt' => 1,
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => [
                'vandar_flow' => 'direct_debit_renewal',
                'period_start' => now()->subMonths(2)->toIso8601String(),
                'period_end' => $oldPeriodEnd->toIso8601String(),
                'vandar_track_id' => 'lenya-old-period-refund',
            ],
        ]);

        Http::fake([
            'api.vandar.io/v3/business/lenya/subscription/withdrawal/withdrawal-old-period-refund' => Http::response([
                'result' => ['withdrawal' => [
                    'id' => 'withdrawal-old-period-refund',
                    'authorization_id' => 'authorization-late-refund',
                    'track_id' => 'lenya-old-period-refund',
                    'amount' => 1200000,
                    'status' => 'REFUND',
                ]],
            ], 200),
        ]);

        $updated = app(VandarSubscriptionBillingService::class)->reconcileWithdrawal(
            'withdrawal-old-period-refund',
            'authorization-late-refund',
        );

        $this->assertSame('refunded', $updated->status);
        $this->assertSame('REFUND', $updated->tax_snapshot['vandar_withdrawal_status']);
        $this->assertSame(1, Http::recorded()->count());

        $freshSubscription = $subscription->fresh();
        $this->assertSame(Subscription::STATUS_ACTIVE, $freshSubscription->status);
        $this->assertSame(
            $currentPeriodEnd->toDateTimeString(),
            $freshSubscription->ends_at->toDateTimeString(),
        );
        $this->assertSame((int) $plan->getKey(), (int) $freshSubscription->plan_id);
        $this->assertSame(0, DB::table('subscription_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('subscription_id', $subscription->getKey())
            ->where('event_type', 'payment_refunded')
            ->count());
        $this->assertDatabaseHas('payment_events', [
            'tenant_id' => $tenant->getKey(),
            'payment_id' => $payment->getKey(),
            'event_type' => 'payment.status_changed',
            'from_status' => 'pending',
            'to_status' => 'refunded',
        ]);
    }

    public function test_successful_vandar_renewal_for_previous_plan_cannot_overwrite_current_plan(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $previousPlan = Plan::query()->where('code', 'business')->firstOrFail();
        $currentPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $currentPeriodStart = now()->addMonth();
        $paymentPeriodEnd = $currentPeriodStart->copy()->addMonth();

        $subscription->forceFill([
            'plan_id' => $currentPlan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-plan-change-race',
            'starts_at' => now(),
            'ends_at' => $currentPeriodStart,
        ])->save();

        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $previousPlan->getKey(),
            'provider' => 'vandar',
            'provider_subscription_id' => 'authorization-plan-change-race',
            'provider_withdrawal_id' => 'withdrawal-previous-plan',
            'billing_period_key' => 'vandar:subscription:'.$subscription->getKey().':previous-plan-period',
            'billing_attempt' => 1,
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => [
                'vandar_flow' => 'direct_debit_renewal',
                'period_start' => $currentPeriodStart->toIso8601String(),
                'period_end' => $paymentPeriodEnd->toIso8601String(),
                'vandar_track_id' => 'lenya-previous-plan-period',
            ],
        ]);

        Http::fake([
            'api.vandar.io/v3/business/lenya/subscription/withdrawal/withdrawal-previous-plan' => Http::response([
                'result' => ['withdrawal' => [
                    'id' => 'withdrawal-previous-plan',
                    'authorization_id' => 'authorization-plan-change-race',
                    'track_id' => 'lenya-previous-plan-period',
                    'amount' => 1200000,
                    'status' => 'DONE',
                    'gateway_transaction_id' => 'gateway-txn-previous-plan',
                ]],
            ], 200),
        ]);

        $updated = app(VandarSubscriptionBillingService::class)->reconcileWithdrawal(
            'withdrawal-previous-plan',
            'authorization-plan-change-race',
        );

        $this->assertSame('paid', $updated->status);
        $this->assertSame(
            'stale_or_mismatched_period',
            $updated->tax_snapshot['vandar_subscription_transition_skipped'],
        );
        $this->assertSame(1, Http::recorded()->count());

        $freshSubscription = $subscription->fresh();
        $this->assertSame((int) $currentPlan->getKey(), (int) $freshSubscription->plan_id);
        $this->assertSame(
            $currentPeriodStart->toDateTimeString(),
            $freshSubscription->ends_at->toDateTimeString(),
        );
        $this->assertSame(0, DB::table('subscription_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('subscription_id', $subscription->getKey())
            ->where('event_type', 'renewed')
            ->count());
        $this->assertDatabaseHas('payment_events', [
            'tenant_id' => $tenant->getKey(),
            'payment_id' => $payment->getKey(),
            'event_type' => 'payment.status_changed',
            'from_status' => 'pending',
            'to_status' => 'paid',
        ]);
    }

    public function test_scheduled_cancellation_can_be_resumed_without_reusing_the_cancelled_withdrawal(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.tax_policy_confirmed' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $plan->forceFill([
            'price_amount' => 1200000,
            'price_currency' => 'IRR',
            'billing_interval' => 'month',
            'is_active' => true,
            'is_published' => true,
        ])->save();

        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => 'active',
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-456',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
            'cancel_at_period_end' => false,
        ])->save();

        $periodStart = $subscription->ends_at->copy();
        $periodEnd = $periodStart->copy()->addMonth();
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_subscription_id' => 'authorization-456',
            'provider_withdrawal_id' => 'withdrawal-old',
            'billing_period_key' => 'vandar:subscription:'.$subscription->getKey().':'.$periodStart->format('Ymd'),
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'billing_attempt' => 1,
            'tax_snapshot' => [
                'vandar_flow' => 'direct_debit_renewal',
                'period_start' => $periodStart->toIso8601String(),
                'period_end' => $periodEnd->toIso8601String(),
                'vandar_track_id' => 'lenya-renewal-old',
            ],
        ]);

        Http::fake(function ($request) {
            if ($request->method() === 'PUT') {
                return Http::response(['status' => 1], 200);
            }

            if (str_contains($request->url(), '/subscription/withdrawal/track-id/')) {
                return Http::response([], 404);
            }

            if (str_ends_with($request->url(), '/subscription/withdrawal/store')) {
                return Http::response([
                    'result' => ['withdrawal' => [
                        'id' => 'withdrawal-new',
                        'authorization_id' => 'authorization-456',
                        'track_id' => $request['track_id'],
                        'amount' => 1200000,
                        'status' => 'PENDING',
                    ]],
                ], 200);
            }

            return Http::response([], 500);
        });

        $billing = app(VandarSubscriptionBillingService::class);
        $billing->cancelScheduledRenewal($subscription);
        $subscription->forceFill(['cancel_at_period_end' => true])->save();

        $resumedPayment = $billing->scheduleNextRenewal($subscription, allowWhenCancellationResumed: true);

        $this->assertSame('canceled', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->provider_withdrawal_id);
        $this->assertSame('withdrawal-old', $payment->fresh()->tax_snapshot['vandar_cancelled_withdrawal_id']);
        $this->assertSame('pending', $resumedPayment->status);
        $this->assertSame('withdrawal-new', $resumedPayment->provider_withdrawal_id);
        $this->assertSame(2, $resumedPayment->billing_attempt);
        $this->assertSame(
            'vandar:subscription:'.$subscription->getKey().':'.$periodStart->format('Ymd').':attempt:2',
            $resumedPayment->billing_period_key,
        );
        $this->assertNotSame('lenya-renewal-old', $resumedPayment->tax_snapshot['vandar_track_id']);
        $this->assertDatabaseCount('payments', 2);
    }

    public function test_cancellation_during_withdrawal_creation_cancels_the_returned_provider_withdrawal(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.tax_policy_confirmed' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $plan->forceFill([
            'price_amount' => 1200000,
            'price_currency' => 'IRR',
            'billing_interval' => 'month',
            'is_active' => true,
            'is_published' => true,
        ])->save();

        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => 'active',
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-race-001',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
            'cancel_at_period_end' => false,
        ])->save();

        $billing = app(VandarSubscriptionBillingService::class);
        $cancelledWithdrawalId = null;

        Http::fake(function ($request) use ($billing, $subscription, &$cancelledWithdrawalId) {
            if ($request->method() === 'GET'
                && str_contains($request->url(), '/subscription/withdrawal/track-id/')) {
                return Http::response([], 404);
            }

            if ($request->method() === 'POST'
                && str_ends_with($request->url(), '/subscription/withdrawal/store')) {
                // Simulate cancellation after the local renewal row exists but
                // before the provider returns the new withdrawal ID.
                $billing->cancelScheduledRenewal($subscription);
                $subscription->forceFill(['cancel_at_period_end' => true])->save();

                return Http::response([
                    'result' => ['withdrawal' => [
                        'id' => 'withdrawal-race-001',
                        'authorization_id' => 'authorization-race-001',
                        'track_id' => $request['track_id'],
                        'amount' => 1200000,
                        'status' => 'PENDING',
                    ]],
                ], 200);
            }

            if ($request->method() === 'PUT'
                && str_ends_with($request->url(), '/subscription/withdrawal/withdrawal-race-001')) {
                $cancelledWithdrawalId = 'withdrawal-race-001';

                return Http::response(['status' => 1], 200);
            }

            return Http::response([], 500);
        });

        $payment = $billing->scheduleNextRenewal($subscription);

        $this->assertNotNull($payment);
        $this->assertSame('withdrawal-race-001', $cancelledWithdrawalId);
        $this->assertSame('canceled', $payment->status);
        $this->assertNull($payment->provider_withdrawal_id);
        $this->assertSame(
            'withdrawal-race-001',
            $payment->tax_snapshot['vandar_cancelled_withdrawal_id'],
        );
        $this->assertSame('CANCELED', $payment->tax_snapshot['vandar_withdrawal_status']);
        $this->assertNull($payment->tax_snapshot['vandar_track_id']);
        $this->assertArrayNotHasKey('vandar_cancel_requested', $payment->tax_snapshot);
    }

    public function test_reconciliation_retries_a_pending_vandar_renewal_cancellation(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => 'active',
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-cancel-retry-001',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
            'cancel_at_period_end' => true,
        ])->save();

        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_subscription_id' => 'authorization-cancel-retry-001',
            'provider_withdrawal_id' => 'withdrawal-cancel-retry-001',
            'billing_period_key' => 'vandar:subscription:'.$subscription->getKey().':'.now()->addMonth()->format('Ymd'),
            'billing_attempt' => 1,
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => [
                'vandar_flow' => 'direct_debit_renewal',
                'vandar_track_id' => 'lenya-renewal-cancel-retry-001',
                'vandar_cancel_requested' => true,
                'vandar_cancel_requested_at' => now()->subMinutes(2)->toIso8601String(),
            ],
        ]);

        $cancelAttempts = 0;
        Http::fake(function ($request) use (&$cancelAttempts) {
            if ($request->method() === 'PUT'
                && str_ends_with($request->url(), '/subscription/withdrawal/withdrawal-cancel-retry-001')) {
                $cancelAttempts++;

                return $cancelAttempts === 1
                    ? Http::response([], 500)
                    : Http::response(['status' => 1], 200);
            }

            return Http::response([], 500);
        });

        $billing = app(VandarSubscriptionBillingService::class);
        $firstProcessed = $billing->reconcilePendingWithdrawals();
        $payment->refresh();
        $this->assertSame(0, $firstProcessed);
        $this->assertSame('pending', $payment->status);
        $this->assertTrue($payment->tax_snapshot['vandar_cancel_requested']);

        $processed = $billing->reconcilePendingWithdrawals();

        $payment->refresh();
        $this->assertSame(1, $processed);
        $this->assertSame(2, $cancelAttempts);
        $this->assertSame('canceled', $payment->status);
        $this->assertNull($payment->provider_withdrawal_id);
        $this->assertSame(
            'withdrawal-cancel-retry-001',
            $payment->tax_snapshot['vandar_cancelled_withdrawal_id'],
        );
        $this->assertSame('CANCELED', $payment->tax_snapshot['vandar_withdrawal_status']);
        $this->assertArrayNotHasKey('vandar_cancel_requested', $payment->tax_snapshot);
    }

    public function test_direct_debit_cannot_start_without_explicit_customer_consent(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.tax_policy_confirmed' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $plan->forceFill([
            'price_amount' => 1200000,
            'price_currency' => 'IRR',
            'billing_interval' => 'month',
            'is_active' => true,
        ])->save();

        try {
            app(VandarSubscriptionBillingService::class)->beginAuthorization(
                $tenant,
                $plan,
                $user,
                '012',
                '09120000000',
                false,
                null,
                null,
            );

            $this->fail('A mandate must not be created without explicit consent.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('payments', 0);
            $this->assertDatabaseCount('vandar_direct_debit_consents', 0);
            Http::assertNothingSent();
        }
    }

    public function test_customer_authorizes_bank_debit_and_successful_first_charge_schedules_the_next_period(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.tax_policy_confirmed' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $plan->forceFill([
            'price_amount' => 1200000,
            'price_currency' => 'IRR',
            'billing_interval' => 'month',
            'is_active' => true,
            'is_published' => true,
        ])->save();

        $initialTrackId = null;

        Http::fake(function ($request) use (&$initialTrackId) {
            $url = $request->url();

            if (str_ends_with($url, '/subscription/authorization/store')) {
                return Http::response([
                    'result' => ['authorization' => ['token' => 'authorization-token-1']],
                ], 200);
            }

            if (str_ends_with($url, '/subscription/authorization/authorization-123/verify')) {
                return Http::response(['status' => 1], 200);
            }

            if (str_contains($url, '/subscription/withdrawal/track-id/lenya-initial-payment-')) {
                return Http::response([], 404);
            }

            if (str_ends_with($url, '/subscription/withdrawal/store')) {
                $trackId = $request['track_id'];

                if (str_contains($trackId, 'initial')) {
                    $initialTrackId = $trackId;
                }

                return Http::response([
                    'result' => ['withdrawal' => [
                        'id' => str_contains($trackId, 'initial') ? 'withdrawal-initial' : 'withdrawal-renewal',
                        'authorization_id' => 'authorization-123',
                        'track_id' => $trackId,
                        'amount' => 1200000,
                        'status' => 'PENDING',
                    ]],
                ], 200);
            }

            if (str_ends_with($url, '/subscription/withdrawal/withdrawal-initial')) {
                return Http::response([
                    'result' => ['withdrawal' => [
                        'id' => 'withdrawal-initial',
                        'authorization_id' => 'authorization-123',
                        'track_id' => $initialTrackId,
                        'amount' => 1200000,
                        'gateway_transaction_id' => 123456789,
                        'status' => 'DONE',
                    ]],
                ], 200);
            }

            if (str_contains($url, '/subscription/withdrawal/track-id/lenya-renewal-')) {
                return Http::response([], 404);
            }

            return Http::response(['message' => 'Unexpected Vandar request.'], 500);
        });

        $billing = app(VandarSubscriptionBillingService::class);
        $checkoutUrl = $billing->beginAuthorization(
            $tenant,
            $plan,
            $user,
            '012',
            '09120000000',
            true,
            hash('sha256', '127.0.0.1'),
            hash('sha256', 'test-agent'),
        );

        $payment = Payment::query()->sole();
        $this->assertDatabaseHas('vandar_direct_debit_consents', [
            'tenant_id' => $tenant->getKey(),
            'payment_id' => $payment->getKey(),
            'user_id' => $user->getKey(),
            'consent_version' => 'lenya-vandar-direct-debit-v1',
            'bank_code' => '012',
        ]);
        $consent = DB::table('vandar_direct_debit_consents')
            ->where('payment_id', $payment->getKey())
            ->first();
        $this->assertSame(
            hash_hmac('sha256', '09120000000', (string) config('app.key')),
            $consent->mobile_sha256,
        );
        $this->assertStringNotContainsString('09120000000', json_encode($consent, JSON_THROW_ON_ERROR));
        $this->assertSame(
            'https://subscription.vandar.io/authorizations/authorization-token-1',
            $checkoutUrl,
        );

        $pending = $billing->completeAuthorization(
            'authorization-token-1',
            'SUCCEED',
            'authorization-123',
        );

        $this->assertSame('withdrawal-initial', $pending->provider_withdrawal_id);
        $this->assertSame('pending', $pending->status);

        $paid = $billing->reconcileWithdrawal('withdrawal-initial', 'authorization-123');

        $this->assertSame('paid', $paid->status);
        $this->assertSame('123456789', $paid->provider_payment_id);
        $subscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->firstOrFail();
        $this->assertSame('vandar', $subscription->payment_provider);
        $this->assertSame('authorization-123', $subscription->provider_subscription_id);
        $this->assertSame(2, Payment::query()->count());

        $renewal = Payment::query()->whereNotNull('billing_period_key')->sole();
        $this->assertSame('pending', $renewal->status);
        $this->assertSame('withdrawal-renewal', $renewal->provider_withdrawal_id);
    }

    public function test_expired_vandar_mandate_revocation_records_an_immutable_subscription_event(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'status' => Subscription::STATUS_CANCELED,
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-revoke-1',
            'cancel_at_period_end' => false,
            'canceled_at' => now()->subDay(),
        ])->save();

        Http::fake(fn () => Http::response([], 200));

        $processed = app(VandarSubscriptionBillingService::class)->revokeExpiredMandates();

        $this->assertSame(1, $processed);
        $this->assertNull($subscription->fresh()->provider_subscription_id);
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'event_type' => 'provider_mandate_revoked',
        ]);
    }
    public function test_cancellation_recovers_and_cancels_remote_withdrawal_when_local_id_was_lost(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-lost-response-001',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
            'cancel_at_period_end' => true,
        ])->save();

        $trackId = 'lenya-renewal-lost-response-001';
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_subscription_id' => 'authorization-lost-response-001',
            'provider_withdrawal_id' => null,
            'billing_period_key' => 'vandar:subscription:'.$subscription->getKey().':'.now()->addMonth()->format('Ymd'),
            'billing_attempt' => 1,
            'status' => 'gateway_unknown',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => [
                'vandar_flow' => 'direct_debit_renewal',
                'vandar_track_id' => $trackId,
            ],
        ]);

        $billing = app(VandarSubscriptionBillingService::class);
        $billing->cancelScheduledRenewal($subscription);
        $payment->refresh();
        $this->assertTrue($payment->tax_snapshot['vandar_cancel_requested']);
        $this->assertSame('gateway_unknown', $payment->status);

        $snapshot = $payment->tax_snapshot;
        $snapshot['vandar_cancel_requested_at'] = now()->subMinutes(31)->toIso8601String();
        $payment->forceFill(['tax_snapshot' => $snapshot])->save();

        $cancelledIds = [];
        Http::fake(function ($request) use ($trackId, &$cancelledIds) {
            if ($request->method() === 'GET'
                && str_ends_with($request->url(), '/subscription/withdrawal/track-id/'.$trackId)) {
                return Http::response([
                    'result' => ['withdrawal' => [
                        'id' => 'withdrawal-lost-response-001',
                        'authorization_id' => 'authorization-lost-response-001',
                        'track_id' => $trackId,
                        'amount' => 1200000,
                        'status' => 'PENDING',
                    ]],
                ], 200);
            }

            if ($request->method() === 'PUT'
                && str_ends_with($request->url(), '/subscription/withdrawal/withdrawal-lost-response-001')) {
                $cancelledIds[] = 'withdrawal-lost-response-001';

                return Http::response(['status' => 1], 200);
            }

            return Http::response([], 500);
        });

        $processed = $billing->reconcilePendingWithdrawals();

        $payment->refresh();
        $this->assertSame(1, $processed);
        $this->assertSame(['withdrawal-lost-response-001'], $cancelledIds);
        $this->assertSame('canceled', $payment->status);
        $this->assertNull($payment->provider_withdrawal_id);
        $this->assertSame('withdrawal-lost-response-001', $payment->tax_snapshot['vandar_cancelled_withdrawal_id']);
        $this->assertSame($trackId, $payment->tax_snapshot['vandar_cancelled_track_id']);
        $this->assertArrayNotHasKey('vandar_cancel_requested', $payment->tax_snapshot);
    }

    public function test_reconciliation_requires_two_spaced_track_id_not_found_checks_before_local_finalization(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-confirmed-absent-001',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
            'cancel_at_period_end' => true,
        ])->save();

        $trackId = 'lenya-renewal-confirmed-absent-001';
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'provider_subscription_id' => 'authorization-confirmed-absent-001',
            'provider_withdrawal_id' => null,
            'billing_period_key' => 'vandar:subscription:'.$subscription->getKey().':'.now()->addMonth()->format('Ymd'),
            'billing_attempt' => 1,
            'status' => 'pending',
            'amount' => 1200000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => [
                'vandar_flow' => 'direct_debit_renewal',
                'vandar_track_id' => $trackId,
            ],
        ]);

        $billing = app(VandarSubscriptionBillingService::class);
        $billing->cancelScheduledRenewal($subscription);
        $snapshot = $payment->refresh()->tax_snapshot;
        $snapshot['vandar_cancel_requested_at'] = now()->subMinutes(31)->toIso8601String();
        $payment->forceFill(['tax_snapshot' => $snapshot])->save();

        Http::fake(function ($request) {
            if ($request->method() === 'GET'
                && str_contains($request->url(), '/subscription/withdrawal/track-id/')) {
                return Http::response([], 404);
            }

            return Http::response([], 500);
        });

        $firstProcessed = $billing->reconcilePendingWithdrawals();
        $payment->refresh();
        $this->assertSame(0, $firstProcessed);
        $this->assertSame('pending', $payment->status);
        $this->assertTrue($payment->tax_snapshot['vandar_cancel_requested']);
        $this->assertNotEmpty($payment->tax_snapshot['vandar_cancel_track_not_found_at']);

        $snapshot = $payment->tax_snapshot;
        $snapshot['vandar_cancel_track_not_found_at'] = now()->subMinutes(16)->toIso8601String();
        $payment->forceFill(['tax_snapshot' => $snapshot])->save();

        $secondProcessed = $billing->reconcilePendingWithdrawals();
        $payment->refresh();
        $this->assertSame(1, $secondProcessed);
        $this->assertSame('canceled', $payment->status);
        $this->assertNull($payment->provider_withdrawal_id);
        $this->assertSame($trackId, $payment->tax_snapshot['vandar_cancelled_track_id']);
        $this->assertArrayNotHasKey('vandar_cancel_requested', $payment->tax_snapshot);
        $this->assertArrayNotHasKey('vandar_cancel_track_not_found_at', $payment->tax_snapshot);
    }

    public function test_cancellation_marks_and_cancels_all_pending_vandar_renewal_attempts(): void
    {
        config([
            'services.vandar.direct_debit_enabled' => true,
            'services.vandar.subscription_token' => 'vandar_subscription_test',
            'services.vandar.business' => 'lenya',
        ]);

        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();
        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-multiple-cancel-001',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
            'cancel_at_period_end' => true,
        ])->save();

        $paymentIds = [];
        foreach ([
            ['status' => 'pending', 'withdrawal' => 'withdrawal-multi-cancel-001', 'attempt' => 1],
            ['status' => 'gateway_unknown', 'withdrawal' => 'withdrawal-multi-cancel-002', 'attempt' => 2],
        ] as $item) {
            $payment = Payment::query()->create([
                'tenant_id' => $tenant->getKey(),
                'subscription_id' => $subscription->getKey(),
                'plan_id' => $plan->getKey(),
                'provider' => 'vandar',
                'provider_subscription_id' => 'authorization-multiple-cancel-001',
                'provider_withdrawal_id' => $item['withdrawal'],
                'billing_period_key' => 'vandar:subscription:'.$subscription->getKey().':multi:'.$item['attempt'],
                'billing_attempt' => $item['attempt'],
                'status' => $item['status'],
                'amount' => 1200000,
                'currency' => 'IRR',
                'billing_interval' => 'month',
                'tax_snapshot' => [
                    'vandar_flow' => 'direct_debit_renewal',
                    'vandar_track_id' => 'lenya-renewal-multi-cancel-'.$item['attempt'],
                ],
            ]);
            $paymentIds[] = (int) $payment->getKey();
        }

        $cancelledIds = [];
        Http::fake(function ($request) use (&$cancelledIds) {
            if ($request->method() === 'PUT'
                && preg_match('~/subscription/withdrawal/(withdrawal-multi-cancel-[0-9]+)$~', $request->url(), $matches) === 1) {
                $cancelledIds[] = $matches[1];

                return Http::response(['status' => 1], 200);
            }

            return Http::response([], 500);
        });

        app(VandarSubscriptionBillingService::class)->cancelScheduledRenewal($subscription);

        sort($cancelledIds);
        $this->assertSame([
            'withdrawal-multi-cancel-001',
            'withdrawal-multi-cancel-002',
        ], $cancelledIds);

        $payments = Payment::query()->whereIn('id', $paymentIds)->orderBy('id')->get();
        $this->assertCount(2, $payments);
        foreach ($payments as $payment) {
            $this->assertSame('canceled', $payment->status);
            $this->assertNull($payment->provider_withdrawal_id);
            $this->assertSame('CANCELED', $payment->tax_snapshot['vandar_withdrawal_status']);
            $this->assertArrayNotHasKey('vandar_cancel_requested', $payment->tax_snapshot);
        }
    }

}
