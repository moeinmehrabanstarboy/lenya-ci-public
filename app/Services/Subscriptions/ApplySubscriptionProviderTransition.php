<?php

namespace App\Services\Subscriptions;

use App\Models\Subscription;
use Illuminate\Support\Facades\DB;

final class ApplySubscriptionProviderTransition
{
    public function execute(
        Subscription $subscription,
        array $attributes,
        string $eventType,
        array $metadata = [],
    ): bool {
        $before = [
            'status' => $subscription->status,
            'plan_id' => $subscription->plan_id === null ? null : (int) $subscription->plan_id,
            'starts_at' => $subscription->starts_at?->toIso8601String(),
            'ends_at' => $subscription->ends_at?->toIso8601String(),
            'cancel_at_period_end' => (bool) $subscription->cancel_at_period_end,
            'canceled_at' => $subscription->canceled_at?->toIso8601String(),
        ];

        $changes = [];

        foreach ($attributes as $key => $value) {
            $currentValue = $subscription->getAttribute($key);
            $normalizedCurrent = $currentValue instanceof \\DateTimeInterface
                ? $currentValue->format('Y-m-d H:i:s')
                : $currentValue;
            $normalizedNext = $value instanceof \\DateTimeInterface
                ? $value->format('Y-m-d H:i:s')
                : $value;

            if ($normalizedCurrent !== $normalizedNext) {
                $changes[$key] = $value;
            }
        }

        if ($changes === []) {
            return false;
        }

        $occurredAt = now();

        DB::table('subscriptions')
            ->where('tenant_id', $subscription->tenant_id)
            ->where('id', $subscription->getKey())
            ->update([...$changes, 'updated_at' => $occurredAt]);

        // Provider callbacks have no authenticated CurrentTenant session.
        // Update the already locked model snapshot without firing tenant-bound
        // Eloquent saving hooks, then append the event in this transaction.
        $subscription->forceFill($changes);

        $after = [
            'status' => $subscription->status,
            'plan_id' => $subscription->plan_id === null ? null : (int) $subscription->plan_id,
            'starts_at' => $subscription->starts_at?->toIso8601String(),
            'ends_at' => $subscription->ends_at?->toIso8601String(),
            'cancel_at_period_end' => (bool) $subscription->cancel_at_period_end,
            'canceled_at' => $subscription->canceled_at?->toIso8601String(),
        ];

        DB::table('subscription_events')->insert([
            'tenant_id' => $subscription->tenant_id,
            'subscription_id' => $subscription->getKey(),
            'event_type' => $eventType,
            'from_plan_id' => $before['plan_id'],
            'to_plan_id' => $after['plan_id'],
            'actor_user_id' => null,
            'metadata' => json_encode([
                ...$metadata,
                'from_status' => $before['status'],
                'to_status' => $after['status'],
                'before' => $before,
                'after' => $after,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'occurred_at' => $occurredAt,
            'created_at' => $occurredAt,
            'updated_at' => $occurredAt,
        ]);

        return true;
    }
}
