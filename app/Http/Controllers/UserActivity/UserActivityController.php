<?php

namespace App\Http\Controllers\UserActivity;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserActivity\BuildUserActivityCalendar;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class UserActivityController extends Controller
{
    public function index(
        Request $request,
        BuildUserActivityCalendar $calendar,
        CurrentTenant $currentTenant,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $tenantId = $currentTenant->id();
        abort_unless($tenantId !== null, 403);

        $timezone = $this->timezone($user->activity_timezone);
        $today = CarbonImmutable::now($timezone)->startOfDay();

        if (! Schema::hasTable('user_activity_events')) {
            return response()->json([
                'setupRequired' => true,
                'timezone' => $timezone,
                'days' => [],
                'summary' => $this->emptySummary(),
            ])->header('Cache-Control', 'private, no-store');
        }

        $validated = $request->validate([
            'from' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'required', 'date_format:Y-m-d'],
        ]);

        $to = isset($validated['to'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['to'], $timezone)
            : $today;
        $from = isset($validated['from'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['from'], $timezone)
            : $to->subDays(364);

        if (
            $from === false
            || $to === false
            || $from->greaterThan($to)
            || $to->greaterThan($today)
            || $from->diffInDays($to) >= 366
        ) {
            throw ValidationException::withMessages([
                'from' => 'بازه انتخاب‌شده معتبر نیست.',
            ]);
        }

        return response()->json([
            'setupRequired' => false,
            'timezone' => $timezone,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            ...$calendar->execute($user, $tenantId, $from, $to, $timezone),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function showDay(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $tenantId = $currentTenant->id();
        abort_unless($tenantId !== null, 403);

        $timezone = $this->timezone($user->activity_timezone);
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        if (! Schema::hasTable('user_activity_events')) {
            return response()->json(['date' => $validated['date'], 'events' => []]);
        }

        $events = DB::table('user_activity_events')
            ->where('user_id', $user->getKey())
            ->where('tenant_id', $tenantId)
            ->where('activity_date', $validated['date'])
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->limit(100)
            ->get(['event_key', 'occurred_at', 'timezone'])
            ->map(function (object $event) use ($timezone): array {
                $eventTimezone = $this->timezone($event->timezone ?: $timezone);

                return [
                    'type' => (string) $event->event_key,
                    'timezone' => $eventTimezone,
                    'occurredAt' => CarbonImmutable::parse($event->occurred_at, 'UTC')
                        ->setTimezone($eventTimezone)
                        ->toIso8601String(),
                ];
            })
            ->values();

        return response()->json([
            'date' => $validated['date'],
            'timezone' => $timezone,
            'events' => $events,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function timezone(?string $timezone): string
    {
        $candidate = $timezone ?: (string) config('app.timezone', 'UTC');

        try {
            return (new \DateTimeZone($candidate))->getName();
        } catch (\Exception) {
            return 'UTC';
        }
    }

    /**
     * @return array{activeDays: int, totalActivities: int, currentStreak: int, longestStreak: int, currentMonthActivities: int, activeDayPercentage: float, rangeDays: int}
     */
    private function emptySummary(): array
    {
        return [
            'activeDays' => 0,
            'totalActivities' => 0,
            'currentStreak' => 0,
            'longestStreak' => 0,
            'currentMonthActivities' => 0,
            'activeDayPercentage' => 0.0,
            'rangeDays' => 365,
        ];
    }
}
