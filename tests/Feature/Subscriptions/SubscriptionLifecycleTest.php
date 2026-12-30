<?php

namespace Tests\Feature\Subscriptions;

use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\VandarSubscriptionBillingService;
use App\Services\Subscriptions\ManageSubscriptionCancellation;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SubscriptionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_owner_can_schedule_cancellation_at_period_end(): void
    {
        [$owner, $tenant, $subscription] = $this->createFiniteSubscription();
        app(CurrentTenant::class)->set($tenant);

        $updated = app(ManageSubscriptionCancellation::class)->schedule($tenant, $owner);

        $this->assertTrue($updated->cancel_at_period_end);
        $this->assertSame('active', $updated->status);
        $this->assertNull($updated->canceled_at);
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'event_type' => 'cancellation_scheduled',
            'actor_user_id' => $owner->id,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->id,
            'event_key' => 'subscription.cancellation_scheduled',
            'subject_id' => $subscription->id,
            'actor_user_id' => $owner->id,
        ]);
    }

    public function test_scheduling_cancellation_twice_is_idempotent(): void
    {
        [$owner, $tenant, $subscription] = $this->createFiniteSubscription();
        app(CurrentTenant::class)->set($tenant);
        $service = app(ManageSubscriptionCancellation::class);

        $service->schedule($tenant, $owner);
        $service->schedule($tenant, $owner);

        $this->assertSame(
            1,
            $subscription->events()->where('event_type', 'cancellation_scheduled')->count(),
        );
        $this->assertSame(
            1,
            $subscription->fresh()->events()->where('event_type', 'cancellation_scheduled')->count(),
        );
    }

    public function test_tenant_owner_can_resume_a_scheduled_cancellation_before_period_end(): void
    {
        [$owner, $tenant, $subscription] = $this->createFiniteSubscription();
        app(CurrentTenant::class)->set($tenant);
        $service = app(ManageSubscriptionCancellation::class);

        $service->schedule($tenant, $owner);
        $updated = $service->resume($tenant, $owner);

        $this->assertFalse($updated->cancel_at_period_end);
        $this->assertSame('active', $updated->status);
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'event_type' => 'cancellation_resumed',
            'actor_user_id' => $owner->id,
        ]);
    }

    public function test_scheduling_cancellation_is_synchronized_with_stripe(): void
    {
        [$owner, $tenant, $subscription] = $this->createFiniteSubscription();
        app(CurrentTenant::class)->set($tenant);

        config(['services.stripe.secret' => 'sk_test_fake']);
        Payment::query()->create([
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'plan_id' => $subscription->plan_id,
            'provider' => 'stripe',
            'provider_subscription_id' => 'sub_test_123',
            'status' => 'paid',
            'amount' => 1000,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_test_123' => Http::response([
                'id' => 'sub_test_123',
                'cancel_at_period_end' => true,
            ], 200),
        ]);

        app(ManageSubscriptionCancellation::class)->schedule($tenant, $owner);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.stripe.com/v1/subscriptions/sub_test_123' && $request['cancel_at_period_end'] === 'true');
        $this->assertTrue($subscription->fresh()->cancel_at_period_end);
    }

    public function test_stripe_cancellation_cycle_uses_a_fresh_idempotency_key_after_resuming(): void
    {
        [$owner, $tenant, $subscription] = $this->createFiniteSubscription();
        app(CurrentTenant::class)->set($tenant);

        config(['services.stripe.secret' => 'sk_test_fake']);
        Payment::query()->create([
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'plan_id' => $subscription->plan_id,
            'provider' => 'stripe',
            'provider_subscription_id' => 'sub_test_cycle_123',
            'status' => 'paid',
            'amount' => 1000,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        $idempotencyKeys = [];
        Http::fake(function ($request) use (&$idempotencyKeys) {
            $idempotencyKeys[] = $request->header('Idempotency-Key');

            $cancelAtPeriodEnd = $request['cancel_at_period_end'] === 'true';

            return Http::response([
                'id' => 'sub_test_cycle_123',
                'cancel_at_period_end' => $cancelAtPeriodEnd,
            ], 200);
        });

        $service = app(ManageSubscriptionCancellation::class);
        $service->schedule($tenant, $owner);
        $service->resume($tenant, $owner);
        $service->schedule($tenant, $owner);

        $this->assertCount(3, $idempotencyKeys);
        $this->assertNotSame($idempotencyKeys[0], $idempotencyKeys[1]);
        $this->assertNotSame($idempotencyKeys[1], $idempotencyKeys[2]);
        $this->assertNotSame(
            $idempotencyKeys[0],
            $idempotencyKeys[2],
            'A new cancellation after a resume must not reuse Stripe’s cached first cancellation response.',
        );
        $this->assertTrue($subscription->fresh()->cancel_at_period_end);
        $this->assertSame(2, $subscription->fresh()->events()->where('event_type', 'cancellation_scheduled')->count());
        $this->assertSame(1, $subscription->fresh()->events()->where('event_type', 'cancellation_resumed')->count());
    }

    public function test_external_subscription_without_a_supported_provider_identity_cannot_change_local_cancellation(): void
    {
        foreach ([
            ['stripe', null],
            ['unsupported_gateway', 'remote-subscription-123'],
        ] as [$provider, $providerSubscriptionId]) {
            [$owner, $tenant, $subscription] = $this->createFiniteSubscription();
            app(CurrentTenant::class)->set($tenant);

            $subscription->forceFill([
                'payment_provider' => $provider,
                'provider_subscription_id' => $providerSubscriptionId,
            ])->save();

            try {
                app(ManageSubscriptionCancellation::class)->schedule($tenant, $owner);
                $this->fail('An incomplete or unsupported billing provider must not be changed locally.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('subscription', $exception->errors());
            }

            $this->assertFalse($subscription->fresh()->cancel_at_period_end);
            $this->assertSame(0, $subscription->fresh()->events()
                ->where('event_type', 'cancellation_scheduled')
                ->count());
            $this->assertSame(0, DB::table('audit_events')
                ->where('tenant_id', $tenant->id)
                ->where('event_key', 'subscription.cancellation_scheduled')
                ->where('subject_id', $subscription->id)
                ->count());
        }
    }

    public function test_vandar_resume_fails_closed_when_only_a_payment_row_has_the_provider_identity(): void
    {
        [$owner, $tenant, $subscription] = $this->createFiniteSubscription(cancelAtPeriodEnd: true);
        app(CurrentTenant::class)->set($tenant);

        Payment::query()->create([
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'plan_id' => $subscription->plan_id,
            'provider' => 'vandar',
            'provider_subscription_id' => 'authorization-payment-only-123',
            'status' => 'paid',
            'amount' => 1000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
        ]);

        try {
            app(ManageSubscriptionCancellation::class)->resume($tenant, $owner);
            $this->fail('Vandar renewal cannot resume without the provider identity on the subscription itself.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('subscription', $exception->errors());
        }

        $this->assertTrue($subscription->fresh()->cancel_at_period_end);
        $this->assertSame(0, $subscription->fresh()->events()
            ->where('event_type', 'cancellation_resumed')
            ->count());
    }

    public function test_vandar_resume_keeps_cancellation_when_next_renewal_cannot_be_scheduled(): void
    {
        [$owner, $tenant, $subscription] = $this->createFiniteSubscription(cancelAtPeriodEnd: true);
        app(CurrentTenant::class)->set($tenant);

        $subscription->forceFill([
            'payment_provider' => 'vandar',
            'provider_subscription_id' => 'authorization-resume-null-001',
        ])->save();

        $billing = \Mockery::mock(VandarSubscriptionBillingService::class);
        $billing->shouldReceive('scheduleNextRenewal')
            ->once()
            ->withArgs(fn ($candidate, $allow): bool => (int) $candidate->getKey() === (int) $subscription->getKey() && $allow === true)
            ->andReturn(null);
        app()->instance(VandarSubscriptionBillingService::class, $billing);

        try {
            app(ManageSubscriptionCancellation::class)->resume($tenant, $owner);
            $this->fail('A resumed cancellation must not be persisted when Vandar cannot prepare the next renewal.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('subscription', $exception->errors());
        }

        $this->assertTrue($subscription->fresh()->cancel_at_period_end);
        $this->assertSame(0, $subscription->fresh()->events()
            ->where('event_type', 'cancellation_resumed')
            ->count());
        $this->assertSame(0, DB::table('audit_events')
            ->where('tenant_id', $tenant->id)
            ->where('event_key', 'subscription.cancellation_resumed')
            ->where('subject_id', $subscription->id)
            ->count());
    }

    public function test_cancellation_does_not_infer_provider_from_an_unlinked_paid_payment(): void
    {
        [$owner, $tenant, $subscription] = $this->createFiniteSubscription();
        app(CurrentTenant::class)->set($tenant);

        config(['services.stripe.secret' => 'sk_test_fake']);
        Payment::query()->create([
            'tenant_id' => $tenant->id,
            'subscription_id' => null,
            'plan_id' => $subscription->plan_id,
            'provider' => 'stripe',
            'provider_subscription_id' => 'sub_unlinked_stale_123',
            'status' => 'paid',
            'amount' => 1000,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        Http::fake();

        $updated = app(ManageSubscriptionCancellation::class)->schedule($tenant, $owner);

        Http::assertNothingSent();
        $this->assertTrue($updated->fresh()->cancel_at_period_end);
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'event_type' => 'cancellation_scheduled',
            'actor_user_id' => $owner->id,
        ]);
    }

    public function test_stripe_cancel_state_is_not_saved_when_provider_returns_a_mismatched_subscription_response(): void
    {
        [$owner, $tenant, $subscription] = $this->createFiniteSubscription();
        app(CurrentTenant::class)->set($tenant);

        config(['services.stripe.secret' => 'sk_test_fake']);
        Payment::query()->create([
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'plan_id' => $subscription->plan_id,
            'provider' => 'stripe',
            'provider_subscription_id' => 'sub_expected_123',
            'status' => 'paid',
            'amount' => 1000,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_expected_123' => Http::response([
                'id' => 'sub_other_456',
                'cancel_at_period_end' => true,
            ], 200),
        ]);

        try {
            app(ManageSubscriptionCancellation::class)->schedule($tenant, $owner);
            $this->fail('A 2xx response for another Stripe subscription must not change local cancellation state.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('subscription', $exception->errors());
        }

        $this->assertFalse($subscription->fresh()->cancel_at_period_end);
        $this->assertSame(
            0,
            DB::table('subscription_events')
                ->where('tenant_id', $tenant->id)
                ->where('subscription_id', $subscription->id)
                ->where('event_type', 'cancellation_scheduled')
                ->count(),
        );
        $this->assertSame(
            0,
            DB::table('audit_events')
                ->where('tenant_id', $tenant->id)
                ->where('event_key', 'subscription.cancellation_scheduled')
                ->where('subject_id', $subscription->id)
                ->count(),
        );
    }

    public function test_non_owner_cannot_manage_subscription_cancellation(): void
    {
        [, $tenant] = $this->createFiniteSubscription();
        $member = User::factory()->create();
        $tenant->users()->attach($member->id, ['role' => 'member']);
        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);

        app(ManageSubscriptionCancellation::class)->schedule($tenant, $member);
    }

    public function test_subscription_without_a_billing_period_cannot_be_canceled_at_period_end(): void
    {
        [$owner, $tenant] = $this->createTenant();
        app(CurrentTenant::class)->set($tenant);

        $this->expectException(ValidationException::class);

        app(ManageSubscriptionCancellation::class)->schedule($tenant, $owner);
    }

    public function test_expired_subscription_is_marked_expired_once_and_audited(): void
    {
        [, $tenant, $subscription] = $this->createFiniteSubscription(endsAt: now()->subMinute());

        $exitCode = Artisan::call('subscriptions:expire');

        $this->assertSame(0, $exitCode);
        $this->assertSame('expired', DB::table('subscriptions')->where('id', $subscription->id)->value('status'));
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'event_type' => 'expired',
            'actor_user_id' => null,
            'metadata->source' => 'subscriptions:expire',
            'metadata->before->status' => 'active',
            'metadata->after->status' => 'expired',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->id,
            'event_key' => 'subscription.expired',
            'subject_id' => $subscription->id,
            'actor_user_id' => null,
        ]);

        Artisan::call('subscriptions:expire');

        $this->assertSame(
            1,
            DB::table('subscription_events')->where('subscription_id', $subscription->id)->where('event_type', 'expired')->count(),
        );
    }

    public function test_expired_subscription_with_scheduled_cancellation_becomes_canceled(): void
    {
        [, $tenant, $subscription] = $this->createFiniteSubscription(
            endsAt: now()->subMinute(),
            cancelAtPeriodEnd: true,
        );

        Artisan::call('subscriptions:expire');

        $this->assertSame('canceled', DB::table('subscriptions')->where('id', $subscription->id)->value('status'));
        $this->assertNotNull(DB::table('subscriptions')->where('id', $subscription->id)->value('canceled_at'));
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'event_type' => 'canceled',
        ]);
    }

    private function createTenant(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        return [$owner, $tenant];
    }

    private function createFiniteSubscription(
        mixed $endsAt = null,
        bool $cancelAtPeriodEnd = false,
    ): array {
        [$owner, $tenant] = $this->createTenant();
        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->forceFill([
            'ends_at' => $endsAt ?? now()->addMonth(),
            'cancel_at_period_end' => $cancelAtPeriodEnd,
        ])->save();

        return [$owner, $tenant, $subscription->fresh()];
    }

    public function test_past_due_subscription_expires_after_its_existing_period_end_and_is_audited_once(): void
    {
        [, $tenant, $subscription] = $this->createFiniteSubscription(endsAt: now()->subMinute());
        DB::table('subscriptions')
            ->where('tenant_id', $tenant->getKey())
            ->where('id', $subscription->getKey())
            ->update(['status' => 'past_due']);

        $exitCode = Artisan::call('subscriptions:expire');

        $this->assertSame(0, $exitCode);
        $this->assertSame(
            'expired',
            DB::table('subscriptions')->where('id', $subscription->getKey())->value('status'),
        );
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'event_type' => 'expired',
            'metadata->source' => 'subscriptions:expire',
            'metadata->before->status' => 'past_due',
            'metadata->after->status' => 'expired',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'event_key' => 'subscription.expired',
            'subject_id' => $subscription->getKey(),
        ]);

        Artisan::call('subscriptions:expire');

        $this->assertSame(
            1,
            DB::table('subscription_events')
                ->where('subscription_id', $subscription->getKey())
                ->where('event_type', 'expired')
                ->count(),
        );
    }

    public function test_past_due_subscription_with_scheduled_cancellation_becomes_canceled_after_period_end(): void
    {
        [, $tenant, $subscription] = $this->createFiniteSubscription(
            endsAt: now()->subMinute(),
            cancelAtPeriodEnd: true,
        );
        DB::table('subscriptions')
            ->where('tenant_id', $tenant->getKey())
            ->where('id', $subscription->getKey())
            ->update(['status' => 'past_due']);

        $exitCode = Artisan::call('subscriptions:expire');

        $stored = DB::table('subscriptions')->where('id', $subscription->getKey())->firstOrFail();
        $this->assertSame(0, $exitCode);
        $this->assertSame('canceled', $stored->status);
        $this->assertNotNull($stored->canceled_at);
        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'event_type' => 'canceled',
            'metadata->source' => 'subscriptions:expire',
            'metadata->before->status' => 'past_due',
            'metadata->after->status' => 'canceled',
            'metadata->scheduled_cancellation' => true,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'event_key' => 'subscription.canceled',
            'subject_id' => $subscription->getKey(),
        ]);
    }

    public function test_past_due_subscription_is_not_expired_before_its_paid_period_ends(): void
    {
        [, $tenant, $subscription] = $this->createFiniteSubscription(endsAt: now()->addDay());
        DB::table('subscriptions')
            ->where('tenant_id', $tenant->getKey())
            ->where('id', $subscription->getKey())
            ->update(['status' => 'past_due']);

        $exitCode = Artisan::call('subscriptions:expire');

        $this->assertSame(0, $exitCode);
        $this->assertSame(
            'past_due',
            DB::table('subscriptions')->where('id', $subscription->getKey())->value('status'),
        );
        $this->assertSame(
            0,
            DB::table('subscription_events')
                ->where('subscription_id', $subscription->getKey())
                ->whereIn('event_type', ['expired', 'canceled'])
                ->count(),
        );
        $this->assertSame(
            0,
            DB::table('audit_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('subject_id', $subscription->getKey())
                ->whereIn('event_key', ['subscription.expired', 'subscription.canceled'])
                ->count(),
        );
    }

    public function test_subscription_event_history_cannot_be_updated_or_deleted_through_raw_queries(): void
    {
        [$owner, $tenant, $subscription] = $this->createFiniteSubscription();
        $event = $subscription->events()->create([
            'event_type' => 'audit_integrity_test',
            'from_plan_id' => $subscription->plan_id,
            'to_plan_id' => $subscription->plan_id,
            'actor_user_id' => $owner->getKey(),
            'metadata' => ['source' => 'regression_test'],
            'occurred_at' => now(),
        ]);

        try {
            DB::table('subscription_events')->where('id', $event->getKey())->update([
                'event_type' => 'tampered',
            ]);
            $this->fail('Raw SQL must not update immutable subscription history.');
        } catch (QueryException) {
            $this->assertDatabaseHas('subscription_events', [
                'id' => $event->getKey(),
                'event_type' => 'audit_integrity_test',
            ]);
        }

        try {
            DB::table('subscription_events')->where('id', $event->getKey())->delete();
            $this->fail('Raw SQL must not delete immutable subscription history.');
        } catch (QueryException) {
            $this->assertDatabaseHas('subscription_events', ['id' => $event->getKey()]);
        }

        try {
            DB::table('subscriptions')->where('id', $subscription->getKey())->delete();
            $this->fail('A subscription with audit history must not be deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('subscriptions', ['id' => $subscription->getKey()]);
            $this->assertDatabaseHas('subscription_events', ['id' => $event->getKey()]);
        }
    }
}
