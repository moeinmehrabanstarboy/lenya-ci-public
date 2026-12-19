<?php

namespace Tests\Unit\UserActivity;

use App\Services\UserActivity\ActivityStreakCalculator;
use PHPUnit\Framework\TestCase;

class ActivityStreakCalculatorTest extends TestCase
{
    public function test_it_calculates_current_and_longest_streak_across_month_and_year_boundaries(): void
    {
        $result = (new ActivityStreakCalculator())->calculate([
            '2026-12-18',
            '2026-12-17',
            '2026-12-15',
            '2026-12-14',
            '2026-12-13',
            '2026-12-13',
            '2026-11-30',
        ], '2026-12-18');

        $this->assertSame([
            'current' => 2,
            'longest' => 3,
        ], $result);
    }

    public function test_it_keeps_yesterdays_streak_alive_for_a_day_with_no_activity_yet(): void
    {
        $result = (new ActivityStreakCalculator())->calculate([
            '2026-12-16',
            '2026-12-17',
            '2026-12-19',
        ], '2026-12-18');

        $this->assertSame([
            'current' => 2,
            'longest' => 2,
        ], $result);
    }

    public function test_it_resets_current_streak_after_a_full_inactive_day_and_ignores_future_dates(): void
    {
        $result = (new ActivityStreakCalculator())->calculate([
            '2026-12-12',
            '2026-12-13',
            '2026-12-16',
            '2026-12-19',
        ], '2026-12-18');

        $this->assertSame([
            'current' => 0,
            'longest' => 2,
        ], $result);
    }

    public function test_empty_history_has_no_current_or_longest_streak(): void
    {
        $this->assertSame([
            'current' => 0,
            'longest' => 0,
        ], (new ActivityStreakCalculator())->calculate([], '2026-12-18'));
    }
}
