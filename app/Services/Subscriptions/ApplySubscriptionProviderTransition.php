<?php

namespace App\Services\Subscriptions;

use App\Models\Subscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ApplySubscriptionProviderTransition
{
    private const ALLOWED_ATTRIBUTES = [
        'plan_id',
        'status',
        'payment_provider',
        'provider_subscription_id',
        'provider_event_created_at',
        'provider_event_id',
        'starts_at',
        'ends_at',
        'cancel_at_period_end',
        'canceled_at',
    ];

    private const ALLOWED_STATUSES = [
        Subscription::STATUS_ACTIVE,
        Subscription::STATUS_CANCELED,
        Subscription::STATUS_EXPIRED,
        Subscription::STATUS_PAST_DUE,
        Subscription::STATUS_SUSPENDED,
    ];

    public function execute(
        Subscription $subscription,
        array $attributes,
        string $eventType,
        array $metadata = [],
    ): bool {
        if (array_diff(array_keys($attributes), self::ALLOWED_ATTRIBUTES) !== []) {
            throw new \InvalidArgumentException('Provider transitions cannot modify protected subscription attributes.');
        }

        if (isset($attributes['status']) && ! in_array($attributes['status'], self::ALLOWED_STATUSES, true)) {
            throw new \InvalidArgumentException('Provider transition status is invalid.');
        }

        if (isset($attributes['payment_provider'])
            && ! in_array($attributes['payment_provider'], ['stripe', 'vandar'], true)) {
            throw new \InvalidArgumentException('Provider transition payment provider is invalid.');
        }

        if (array_key_exists('plan_id', $attributes)
            && $attributes['plan_id'] !== null
            && (! is_numeric($attributes['plan_id']) || (int) $attributes['plan_id'] < 1)) {
            throw new \InvalidArgumentException('Provider transition plan ID is invalid.');
        }

        $providerEventCreated = filter_var(
            $metadata['provider_event_created'] ?? null,
            FILTER_VALIDATE_INT,
        );

        if (($metadata['provider'] ?? null) === 'stripe'
            && $providerEventCreated !== false
            && $providerEventCreated > 0) {
            $lastProviderTimestamp = $subscription->provider_event_created_at?->getTimestamp();

            if ($lastProviderTimestamp !== null && $providerEventCreated < $lastProviderTimestamp) {
                return false;
            }

            $attributes['provider_event_created_at'] = Carbon::createFromTimestampUTC((int) $providerEventCreated);

            if (is_string($metadata['provider_event_id'] ?? null)) {
                $attributes['provider_event_id'] = $metadata['provider_event_id'];
            }
        }

        $before = [
            'status' => $subscription->status,
            'plan_id' => $subscription->plan_id === null ? null : (int) $subscription->plan_id,
            'payment_provider' => $subscription->payment_provider,
            'provider_subscription_id' => $subscription->provider_subscription_id,
            'starts_at' => $subscription->starts_at?->toIso8601String(),
            'ends_at' => $subscription->ends_at?->toIso8601String(),
            'cancel_at_period_end' => (bool) $subscription->cancel_at_period_end,
            'canceled_at' => $subscription->canceled_at?->toIso8601String(),
        ];

        $changes = [];

        foreach ($attributes as $key => $value) {
            $currentValue = $subscription->getAttribute($key);
            $normalizedCurrent = $currentValue instanceof \DateTimeInterface
                ? $currentValue->format('Y-m-d H:i:s')
                : $currentValue;
            $normalizedNext = $value instanceof \DateTimeInterface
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
        $subscription->forceFill([...$changes, 'updated_at' => $occurredAt]);

        $after = [
            'status' => $subscription->status,
            'plan_id' => $subscription->plan_id === null ? null : (int) $subscription->plan_id,
            'payment_provider' => $subscription->payment_provider,
            'provider_subscription_id' => $subscription->provider_subscription_id,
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
