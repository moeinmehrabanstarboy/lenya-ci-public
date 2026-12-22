<?php

namespace App\Services\UserActivity;

use App\Models\User;
use App\Support\Calendar\LocaleCalendar;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class BuildUserActivityCalendar
{
    public function __construct(
        private readonly ActivityStreakCalculator $streaks,
        private readonly LocaleCalendar $calendar,
        private readonly CurrentTenant $currentTenant,
    ) {}

    /**
     * @return array{
     *   days: list<array{date: string, count: int, types: list<array{key: string, count: int}>}>,
     *   summary: array{activeDays: int, totalActivities: int, currentStreak: int, longestStreak: int, currentMonthActivities: int, activeDayPercentage: float, rangeDays: int}
     * }
     */
    public function execute(
        User $user,
        int $tenantId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $timezone,
    ): array {
        if ($this->currentTenant->id() !== $tenantId) {
            throw new AuthorizationException('The active Tenant context does not match the requested activity calendar.');
        }

        $accountIsEnabled = DB::table('users')
            ->where('id', $user->getKey())
            ->whereNull('disabled_at')
            ->exists();

        $tenantMembershipIsActive = $accountIsEnabled && DB::table('tenant_user')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $tenantMembershipIsActive) {
            throw new AuthorizationException('An enabled account with active Tenant membership is required to view activity history.');
        }

        $userId = (int) $user->getKey();
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();
        $now = CarbonImmutable::now($timezone);
        $today = $now->toDateString();

        $dailyRows = DB::table('user_activity_events')
            ->where('user_id', $userId)
            ->where('tenant_id', $tenantId)
            ->whereBetween('activity_date', [$fromDate, $toDate])
            ->selectRaw('activity_date, event_key, COUNT(*) as activity_count')
            ->groupBy('activity_date', 'event_key')
            ->orderBy('activity_date')
            ->orderBy('event_key')
            ->get();

        $days = $dailyRows
            ->groupBy('activity_date')
            ->map(static function ($rows, string $date): array {
                $types = $rows->map(static fn (object $row): array => [
                    'key' => (string) $row->event_key,
                    'count' => (int) $row->activity_count,
                ])->values()->all();

                return [
                    'date' => $date,
                    'count' => array_sum(array_column($types, 'count')),
                    'types' => $types,
                ];
            })
            ->values()
            ->all();

        $allActivityDates = DB::table('user_activity_events')
            ->where('user_id', $userId)
            ->where('tenant_id', $tenantId)
            ->where('activity_date', '<=', $today)
            ->distinct()
            ->orderBy('activity_date')
            ->pluck('activity_date')
            ->map(static fn ($date): string => (string) $date)
            ->all();

        $streaks = $this->streaks->calculate($allActivityDates, $today);
        $currentMonth = $this->calendar->monthBounds(
            $now,
            $timezone,
            app()->getLocale(),
        );
        $monthStart = $currentMonth['start']->toDateString();
        $currentMonthActivities = (int) DB::table('user_activity_events')
            ->where('user_id', $userId)
            ->where('tenant_id', $tenantId)
            ->whereBetween('activity_date', [$monthStart, $today])
            ->count();

        $activeDays = count($days);
        $totalActivities = array_sum(array_column($days, 'count'));
        // Compare date-only values in UTC so a 23-hour or 25-hour local DST day
        // still represents exactly one calendar day in the selected range.
        $rangeStart = CarbonImmutable::parse($fromDate, 'UTC');
        $rangeEnd = CarbonImmutable::parse($toDate, 'UTC');
        $rangeDays = (int) $rangeStart->diffInDays($rangeEnd) + 1;

        return [
            'days' => $days,
            'summary' => [
                'activeDays' => $activeDays,
                'totalActivities' => $totalActivities,
                'currentStreak' => $streaks['current'],
                'longestStreak' => $streaks['longest'],
                'currentMonthActivities' => $currentMonthActivities,
                'activeDayPercentage' => $rangeDays > 0
                    ? round(($activeDays / $rangeDays) * 100, 1)
                    : 0.0,
                'rangeDays' => $rangeDays,
            ],
        ];
    }
}
