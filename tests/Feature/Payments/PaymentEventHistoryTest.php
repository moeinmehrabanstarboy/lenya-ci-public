<?php

namespace Tests\Feature\Payments;

use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class PaymentEventHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_creation_and_status_transitions_are_recorded_in_append_only_history(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Payment history tenant',
            'created_by' => $user->getKey(),
        ]);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();

        $payment = Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'stripe',
            'status' => 'pending',
            'amount' => 1299,
            'currency' => 'EUR',
            'billing_interval' => 'month',
        ]);

        $created = PaymentEvent::query()
            ->where('payment_id', $payment->getKey())
            ->sole();

        $this->assertSame('payment.created', $created->event_type);
        $this->assertNull($created->from_status);
        $this->assertSame('pending', $created->to_status);
        $this->assertSame(1299, $created->metadata['amount']);
        $this->assertSame('EUR', $created->metadata['currency']);

        $payment->forceFill([
            'status' => 'paid',
            'provider_payment_id' => 'pi_history_test',
            'paid_at' => now(),
        ])->save();

        $events = PaymentEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('payment_id', $payment->getKey())
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $events);
        $this->assertSame('payment.status_changed', $events[1]->event_type);
        $this->assertSame('pending', $events[1]->from_status);
        $this->assertSame('paid', $events[1]->to_status);

        DB::table('payments')
            ->where('id', $payment->getKey())
            ->update(['status' => 'failed']);

        $events = PaymentEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('payment_id', $payment->getKey())
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $events);
        $this->assertSame('payment.status_changed', $events[2]->event_type);
        $this->assertSame('paid', $events[2]->from_status);
        $this->assertSame('failed', $events[2]->to_status);

        try {
            $payment->forceFill(['amount' => 1])->save();
            $this->fail('A Payment amount must not be mutable.');
        } catch (ValidationException) {
            $this->assertSame(1299, $payment->fresh()->amount);
        }

        try {
            DB::table('payments')
                ->where('id', $payment->getKey())
                ->update(['amount' => 1]);
            $this->fail('Direct SQL must not mutate a Payment amount.');
        } catch (QueryException) {
            $this->assertDatabaseHas('payments', [
                'id' => $payment->getKey(),
                'amount' => 1299,
            ]);
        }

        try {
            $events[1]->forceFill(['to_status' => 'refunded'])->save();
            $this->fail('A payment event must not be mutable.');
        } catch (LogicException) {
            $this->assertSame('paid', $events[1]->fresh()->to_status);
        }

        try {
            DB::table('payment_events')
                ->where('id', $events[1]->getKey())
                ->update(['to_status' => 'refunded']);
            $this->fail('Direct SQL must not mutate payment history.');
        } catch (QueryException) {
            $this->assertDatabaseHas('payment_events', [
                'id' => $events[1]->getKey(),
                'to_status' => 'paid',
            ]);
        }

        try {
            DB::table('payment_events')
                ->where('id', $events[1]->getKey())
                ->delete();
            $this->fail('Direct SQL must not delete payment history.');
        } catch (QueryException) {
            $this->assertDatabaseCount('payment_events', 3);
        }

        try {
            $payment->delete();
            $this->fail('A recorded payment must not be deleted.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('payments', ['id' => $payment->getKey()]);
        }

        try {
            DB::table('payments')->where('id', $payment->getKey())->delete();
            $this->fail('Direct SQL must not delete a payment.');
        } catch (QueryException) {
            $this->assertDatabaseHas('payments', ['id' => $payment->getKey()]);
            $this->assertDatabaseCount('payment_events', 3);
        }
    }
}
