<?php

namespace App\Services\UserActivity;

use DateTimeImmutable;

final class ActivityStreakCalculator
{
    /**
     * @param  list<string>  $activityDates  Unique or repeated ISO dates, in any order.
     * @return array{current: int, longest: int}
     */
    public function calculate(array $activityDates, string $today): array
    {
        $dates = array_values(array_unique(array_filter(
            $activityDates,
            static fn (string $date): bool => $date <= $today,
        )));
        sort($dates);

        $longest = 0;
        $run = 0;
        $previous = null;

        foreach ($dates as $date) {
            $current = new DateTimeImmutable($date);
            $expected = $previous?->modify('+1 day')->format('Y-m-d');

            $run = $expected === $date ? $run + 1 : 1;
            $longest = max($longest, $run);
            $previous = $current;
        }

        $dateSet = array_fill_keys($dates, true);
        $cursor = isset($dateSet[$today])
            ? new DateTimeImmutable($today)
            : (new DateTimeImmutable($today))->modify('-1 day');
        $currentStreak = 0;

        while (isset($dateSet[$cursor->format('Y-m-d')])) {
            $currentStreak++;
            $cursor = $cursor->modify('-1 day');
        }

        return [
            'current' => $currentStreak,
            'longest' => $longest,
        ];
    }
}
