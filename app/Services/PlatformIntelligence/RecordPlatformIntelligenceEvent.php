<?php

namespace App\Services\PlatformIntelligence;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class RecordPlatformIntelligenceEvent
{
    private const EVENT_NAMES = [
        'user.registered',
        'workspace.created',
        'module.viewed',
        'feature.used',
        'workflow.started',
        'workflow.completed',
        'workflow.failed',
        'plan.comparison.viewed',
        'checkout.started',
        'subscription.activated',
        'subscription.upgraded',
        'subscription.cancelled',
        'flame.action.completed',
        'support.requested',
    ];

    private const MODULES = [
        'auth', 'dashboard', 'subscriptions', 'growth', 'personal-finance',
        'workspace', 'projects', 'store', 'operations', 'manufacturing',
        'restaurant', 'hospitality', 'gaming', 'payroll', 'reports',
        'settings', 'members', 'integrations', 'flame',
    ];

    /**
     * @param  array<string, scalar|null>  $properties
     */
    public function record(
        string $eventName,
        ?int $userId,
        ?int $tenantId,
        ?int $workspaceId,
        ?string $module,
        array $properties = [],
        string $source = 'server',
        ?string $sessionFingerprint = null,
        ?string $eventUuid = null,
        ?\DateTimeInterface $occurredAt = null,
    ): bool {
        if (! in_array($eventName, self::EVENT_NAMES, true)) {
            throw new InvalidArgumentException('Unsupported platform intelligence event.');
        }

        if ($module !== null && ! in_array($module, self::MODULES, true)) {
            throw new InvalidArgumentException('Unsupported platform intelligence module.');
        }

        if (! in_array($source, ['server', 'web'], true)) {
            throw new InvalidArgumentException('Unsupported platform intelligence source.');
        }

        if ($eventName === 'feature.used' && ! isset($properties['feature_key'])) {
            throw new InvalidArgumentException('Feature usage requires a structured feature key.');
        }

        if ($eventName === 'workspace.created'
            && ($userId === null || $tenantId === null || $workspaceId === null)) {
            throw new InvalidArgumentException('Workspace creation events require a verified actor and scope.');
        }

        $requiredProperty = match ($eventName) {
            'workflow.started', 'workflow.completed', 'workflow.failed' => 'workflow_key',
            'checkout.started', 'subscription.activated', 'subscription.upgraded' => 'plan_code',
            'flame.action.completed' => 'tool_key',
            'support.requested' => 'support_category',
            default => null,
        };

        if ($requiredProperty !== null && empty($properties[$requiredProperty])) {
            throw new InvalidArgumentException('The event requires its structured '.$requiredProperty.' property.');
        }

        if ($eventName === 'workflow.completed' && ($properties['outcome'] ?? null) !== 'success') {
            throw new InvalidArgumentException('Completed workflow events require a successful outcome.');
        }

        if ($eventName === 'workflow.failed' && ($properties['outcome'] ?? null) !== 'failed') {
            throw new InvalidArgumentException('Failed workflow events require a failed outcome.');
        }

        $safeProperties = [];
        $featureKey = null;

        foreach ($properties as $key => $value) {
            if ($key === 'feature_key'
                && is_string($value)
                && preg_match('/^[a-z][a-z0-9._-]{0,79}$/', $value) === 1) {
                $featureKey = $value;

                continue;
            }

            if ($key === 'workspace_type'
                && in_array($value, ['personal', 'business'], true)) {
                $safeProperties[$key] = $value;

                continue;
            }

            if (in_array($key, ['workflow_key', 'plan_code', 'tool_key'], true)
                && is_string($value)
                && preg_match('/^[a-z][a-z0-9._-]{0,99}$/', $value) === 1) {
                $safeProperties[$key] = $value;

                continue;
            }

            if ($key === 'billing_interval' && in_array($value, ['month', 'year'], true)) {
                $safeProperties[$key] = $value;

                continue;
            }

            if ($key === 'outcome' && in_array($value, ['success', 'failed'], true)) {
                $safeProperties[$key] = $value;

                continue;
            }

            if ($key === 'support_category' && $value === 'support') {
                $safeProperties[$key] = $value;

                continue;
            }

            throw new InvalidArgumentException('Unsupported platform intelligence property.');
        }

        if ($sessionFingerprint !== null
            && preg_match('/^[a-f0-9]{64}$/', $sessionFingerprint) !== 1) {
            throw new InvalidArgumentException('Session fingerprint must be a SHA-256 HMAC.');
        }

        if ($eventUuid !== null && ! Str::isUuid($eventUuid)) {
            throw new InvalidArgumentException('Event UUID is invalid.');
        }

        if ($userId === null) {
            return false;
        }

        $eventOccurredAt = $occurredAt ?? now();

        try {
            return DB::transaction(function () use (
                $eventName,
                $userId,
                $tenantId,
                $workspaceId,
                $module,
                $safeProperties,
                $featureKey,
                $source,
                $sessionFingerprint,
                $eventUuid,
                $eventOccurredAt,
            ): bool {
                // Lock in the same order used by consent withdrawal: user first, then events.
                $consent = DB::table('users')
                    ->where('id', $userId)
                    ->lockForUpdate()
                    ->first(['disabled_at', 'intelligence_analytics_consent_at']);

                if (
                    $consent === null
                    || $consent->disabled_at !== null
                    || $consent->intelligence_analytics_consent_at === null
                ) {
                    return false;
                }

                DB::table('platform_intelligence_events')->insertOrIgnore([
                    'event_uuid' => strtolower($eventUuid ?? (string) Str::uuid()),
                    'event_name' => $eventName,
                    'user_id' => $userId,
                    'tenant_id' => $tenantId,
                    'workspace_id' => $workspaceId,
                    'module' => $module,
                    'feature_key' => $featureKey,
                    'source' => $source,
                    'session_fingerprint' => $sessionFingerprint,
                    'properties' => $safeProperties === []
                        ? null
                        : json_encode($safeProperties, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'schema_version' => 1,
                    'occurred_at' => $eventOccurredAt,
                    'created_at' => $eventOccurredAt,
                    'updated_at' => $eventOccurredAt,
                ]);

                return true;
            });
        } catch (\Throwable $exception) {
            Log::warning('Platform intelligence event persistence failed.', [
                'event_name' => $eventName,
                'exception_class' => $exception::class,
            ]);

            return false;
        }
    }
}
