<?php

namespace App\Services\UserActivity;

use App\Models\User;
use App\Services\PlatformMissions\PlatformMissionActivityRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RecordUserActivityEvent
{
    /**
     * These events represent delivery/system outcomes rather than a meaningful
     * action completed by the authenticated user.
     *
     * @var list<string>
     */
    private const IGNORED_EVENT_KEYS = [
        'tenant.switched',
        'workspace.invitation.delivery_failed',
        'workspace.ownership_transfer.expired',
        'subscription.expired',
        'projects.document.integrity_failed',
        'branch.operation_transfer.rejected',
        'tax_invoice.profile.rejected',
        'payroll.run.correction.rejected',
        'projects.progress.rejected',
    ];

    public function execute(
        User $actor,
        int $tenantId,
        int $sourceAuditEventId,
        string $eventKey,
        string $subjectType,
        int $subjectId,
        \DateTimeInterface $occurredAt,
    ): void {
        if (
            $tenantId < 1
            || $sourceAuditEventId < 1
            || $subjectId < 1
            || in_array($eventKey, self::IGNORED_EVENT_KEYS, true)
            || ! Schema::hasTable('user_activity_events')
        ) {
            return;
        }

        $timezone = $this->resolveTimezone($actor->activity_timezone);
        $instant = CarbonImmutable::instance($occurredAt)->utc();
        $activityDate = $instant->setTimezone($timezone)->toDateString();
        $dedupeKey = hash('sha256', implode('|', [
            (string) $actor->getKey(),
            (string) $tenantId,
            $eventKey,
            $subjectType,
            (string) $subjectId,
            $instant->format('Y-m-d H:i:s'),
        ]));

        DB::table('user_activity_events')->insertOrIgnore([
            'user_id' => $actor->getKey(),
            'tenant_id' => $tenantId,
            'source_audit_event_id' => $sourceAuditEventId,
            'event_key' => $eventKey,
            'timezone' => $timezone,
            'activity_date' => $activityDate,
            'occurred_at' => $instant,
            'dedupe_key' => $dedupeKey,
            'created_at' => $instant,
            'updated_at' => $instant,
        ]);

        app(PlatformMissionActivityRecorder::class)->recordModuleActivity($actor, $sourceAuditEventId);
    }

    private function resolveTimezone(?string $timezone): string
    {
        $candidate = $timezone ?: (string) config('app.timezone', 'UTC');

        try {
            return (new \DateTimeZone($candidate))->getName();
        } catch (\Exception) {
            return 'UTC';
        }
    }
}
