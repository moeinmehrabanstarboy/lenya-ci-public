<?php

namespace App\Services\UserActivity;

use App\Models\User;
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

        DB::transaction(function () use (
            $actor,
            $tenantId,
            $sourceAuditEventId,
            $eventKey,
            $subjectType,
            $subjectId,
            $occurredAt,
        ): void {
            $account = DB::table('users')
                ->where('id', $actor->getKey())
                ->lockForUpdate()
                ->first(['disabled_at', 'activity_timezone', 'email']);

            if ($account === null || $account->disabled_at !== null) {
                return;
            }

            $sourceAuditEventExists = DB::table('audit_events')
                ->where('id', $sourceAuditEventId)
                ->where('tenant_id', $tenantId)
                ->where('actor_user_id', $actor->getKey())
                ->where('event_key', $eventKey)
                ->where('subject_type', $subjectType)
                ->where('subject_id', $subjectId)
                ->exists();

            if (! $sourceAuditEventExists) {
                return;
            }

            $hasActiveTenantMembership = DB::table('tenant_user')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();

            $isOwnDeclinedInvitation = $eventKey === 'workspace.invitation.declined'
                && DB::table('workspace_invitations')
                    ->where('id', $subjectId)
                    ->where('tenant_id', $tenantId)
                    ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim((string) $account->email))])
                    ->whereNotNull('declined_at')
                    ->exists();

            if (! $hasActiveTenantMembership && ! $isOwnDeclinedInvitation) {
                return;
            }

            $timezone = $this->resolveTimezone($account->activity_timezone);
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
        }, 3);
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
