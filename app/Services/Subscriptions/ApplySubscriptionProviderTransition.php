<?php

namespace App\Services\Subscriptions;

use App\Models\Plan;
use App\Models\Subscription;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

        if (
            array_key_exists('plan_id', $changes)
            && (int) $before['plan_id'] !== (int) $subscription->plan_id
        ) {
            $this->reconcileWritableWorkspaceSelections(
                (int) $subscription->tenant_id,
                (int) $subscription->getKey(),
                (int) $before['plan_id'],
                (int) $subscription->plan_id,
            );
        }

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

        DB::afterCommit(function () use ($subscription, $before, $after): void {
            $ownerId = DB::table('tenant_user')
                ->where('tenant_id', $subscription->tenant_id)
                ->where('role', 'owner')
                ->value('user_id');

            if (! is_numeric($ownerId)) {
                return;
            }

            $eventName = null;
            if ($before['status'] !== Subscription::STATUS_ACTIVE
                && $after['status'] === Subscription::STATUS_ACTIVE) {
                $eventName = 'subscription.activated';
            } elseif ($before['status'] !== Subscription::STATUS_CANCELED
                && $after['status'] === Subscription::STATUS_CANCELED) {
                $eventName = 'subscription.cancelled';
            } elseif ($before['plan_id'] !== null
                && $after['plan_id'] !== null
                && (int) $before['plan_id'] !== (int) $after['plan_id']) {
                $fromPlan = Plan::query()->find((int) $before['plan_id']);
                $toPlan = Plan::query()->find((int) $after['plan_id']);

                if ($fromPlan !== null && $toPlan !== null
                    && ! app(EntitlementService::class)->isPlanDowngrade($fromPlan, $toPlan)) {
                    $eventName = 'subscription.upgraded';
                }
            }

            if ($eventName === null) {
                return;
            }

            $planCode = $after['plan_id'] === null
                ? null
                : Plan::query()->whereKey((int) $after['plan_id'])->value('code');

            if (in_array($eventName, ['subscription.activated', 'subscription.upgraded'], true)
                && (! is_string($planCode)
                    || preg_match('/^[a-z][a-z0-9._-]{0,99}$/', $planCode) !== 1)) {
                return;
            }

            $properties = is_string($planCode) && $planCode !== ''
                ? ['plan_code' => $planCode]
                : [];

            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: $eventName,
                userId: (int) $ownerId,
                tenantId: (int) $subscription->tenant_id,
                workspaceId: null,
                module: 'subscriptions',
                properties: $properties,
            );
        });

        return true;
    }

    /**
     * A provider-confirmed capacity increase preserves the owner's current
     * writable set and fills newly available slots in stable workspace order.
     * A provider callback is never allowed to make a capacity downgrade,
     * because that requires an explicit owner selection through the downgrade
     * endpoint.
     */
    private function reconcileWritableWorkspaceSelections(
        int $tenantId,
        int $subscriptionId,
        int $fromPlanId,
        int $toPlanId,
    ): void {
        $plans = Plan::query()
            ->with('entitlements')
            ->whereIn('id', [$fromPlanId, $toPlanId])
            ->get()
            ->keyBy('id');

        $currentPlan = $plans->get($fromPlanId);
        $targetPlan = $plans->get($toPlanId);

        if (! $currentPlan || ! $targetPlan) {
            throw new \RuntimeException('Subscription plan transition references a missing plan.');
        }

        $entitlements = app(EntitlementService::class);
        $currentQuota = $entitlements->workspaceQuotaDefinition($currentPlan);
        $targetQuota = $entitlements->workspaceQuotaDefinition($targetPlan);

        $workspaceIds = DB::table('workspaces')
            ->where('tenant_id', $tenantId)
            ->where('type', 'business')
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values();

        $targetLimit = $targetQuota['limit'];
        $usage = $workspaceIds->count();

        $selectionQuery = DB::table('subscription_workspace_selections')
            ->where('tenant_id', $tenantId)
            ->where('subscription_id', $subscriptionId);
        $previousSelectionRows = (clone $selectionQuery)
            ->get(['workspace_id', 'is_writable', 'selected_by_user_id', 'selected_at'])
            ->keyBy('workspace_id');
        $hasExplicitSelection = $previousSelectionRows->isNotEmpty();

        if ($hasExplicitSelection) {
            $previousWritableIds = $previousSelectionRows
                ->filter(static fn (object $row): bool => (bool) $row->is_writable)
                ->keys()
                ->map(static fn ($id): int => (int) $id)
                ->filter(static fn (int $id): bool => $workspaceIds->contains($id))
                ->values();
        } else {
            $previousWritableIds = $currentQuota['mode'] === 'multi'
                ? $workspaceIds
                : $workspaceIds->take($currentQuota['limit'] ?? 0)->values();
        }

        // A provider callback must not silently decide which spaces become
        // read-only. Checkout routes already reject downgrades; this additional
        // server-side guard protects old pending payments and forged callbacks.
        $isPlanDowngrade = $entitlements->isPlanDowngrade($currentPlan, $targetPlan);

        if ($isPlanDowngrade || (
            $targetLimit !== null && $previousWritableIds->count() > $targetLimit
        )) {
            throw ValidationException::withMessages([
                'plan' => 'افزایش یا کاهش ظرفیت این اشتراک باید از مسیر انتخاب فضاهای کاری انجام شود.',
            ]);
        }

        $nextWritableIds = $previousWritableIds;

        if ($targetQuota['mode'] === 'multi') {
            $nextWritableIds = $workspaceIds;
        } elseif ($targetLimit !== null) {
            $additionalCapacity = max(0, $targetLimit - $nextWritableIds->count());
            $additionalIds = $workspaceIds
                ->reject(static fn (int $id): bool => $nextWritableIds->contains($id))
                ->take($additionalCapacity);
            $nextWritableIds = $nextWritableIds->merge($additionalIds)->unique()->values();
        }

        // No override is necessary when every workspace fits. Deleting the
        // selection restores the ordinary quota-derived writable set.
        if ($targetLimit === null || $usage <= $targetLimit) {
            $selectionQuery->delete();

            return;
        }

        $selectedAt = now();
        $writableLookup = $nextWritableIds->flip();
        $rows = $workspaceIds
            ->map(function (int $workspaceId) use (
                $tenantId,
                $subscriptionId,
                $writableLookup,
                $previousSelectionRows,
                $selectedAt,
            ): array {
                $previousSelection = $previousSelectionRows->get($workspaceId);
                $wasWritable = $previousSelection !== null
                    && (bool) $previousSelection->is_writable;

                return [
                    'tenant_id' => $tenantId,
                    'subscription_id' => $subscriptionId,
                    'workspace_id' => $workspaceId,
                    'is_writable' => $writableLookup->has($workspaceId),
                    'selected_by_user_id' => $wasWritable
                        ? $previousSelection->selected_by_user_id
                        : null,
                    'selected_at' => $wasWritable
                        ? ($previousSelection->selected_at ?? $selectedAt)
                        : $selectedAt,
                    'created_at' => $selectedAt,
                    'updated_at' => $selectedAt,
                ];
            })
            ->all();

        $selectionQuery->delete();

        if ($rows !== []) {
            DB::table('subscription_workspace_selections')->insert($rows);
        }
    }
}
