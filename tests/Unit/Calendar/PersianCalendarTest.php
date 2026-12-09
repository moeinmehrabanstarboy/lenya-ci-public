<?php

namespace Tests\Unit\Calendar;

use App\Support\Calendar\PersianCalendar;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class PersianCalendarTest extends TestCase
{
    public function test_it_resolves_nowruz_and_the_first_solar_hijri_month_boundary(): void
    {
        $calendar = app(PersianCalendar::class);

        $lastDayOf1403 = $calendar->monthBounds(
            CarbonImmutable::parse('2025-03-20 12:00:00', 'UTC'),
            'UTC',
        );
        $firstDayOf1404 = $calendar->monthBounds(
            CarbonImmutable::parse('2025-03-21 12:00:00', 'UTC'),
            'UTC',
        );

        $this->assertSame('1403-12', $lastDayOf1403['period']);
        $this->assertSame('2025-02-19 00:00:00', $lastDayOf1403['start']->format('Y-m-d H:i:s'));
        $this->assertSame('2025-03-21 00:00:00', $lastDayOf1403['end']->format('Y-m-d H:i:s'));

        $this->assertSame('1404-01', $firstDayOf1404['period']);
        $this->assertSame('2025-03-21 00:00:00', $firstDayOf1404['start']->format('Y-m-d H:i:s'));
        $this->assertSame('2025-04-21 00:00:00', $firstDayOf1404['end']->format('Y-m-d H:i:s'));
    }

    public function test_it_uses_the_correct_leap_and_common_esfand_boundaries(): void
    {
        $calendar = app(PersianCalendar::class);
        $fallback = CarbonImmutable::parse('2026-12-09 12:00:00', 'UTC');

        $leapEsfand = $calendar->monthBoundsForKey('1403-12', 'UTC', $fallback);
        $commonEsfand = $calendar->monthBoundsForKey('1404-12', 'UTC', $fallback);

        $this->assertSame('2025-02-19 00:00:00', $leapEsfand['start']->format('Y-m-d H:i:s'));
        $this->assertSame('2025-03-21 00:00:00', $leapEsfand['end']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-02-20 00:00:00', $commonEsfand['start']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-21 00:00:00', $commonEsfand['end']->format('Y-m-d H:i:s'));
    }

    public function test_it_resolves_a_requested_solar_hijri_month_key_in_the_workspace_timezone(): void
    {
        $bounds = app(PersianCalendar::class)->monthBoundsForKey(
            '1404-01',
            'Asia/Tehran',
            CarbonImmutable::parse('2026-12-09 12:00:00', 'Asia/Tehran'),
        );

        $this->assertSame('1404-01', $bounds['period']);
        $this->assertSame('2025-03-21 00:00:00', $bounds['start']->format('Y-m-d H:i:s'));
        $this->assertSame('Asia/Tehran', $bounds['start']->timezoneName);
        $this->assertSame('2025-03-20 20:30:00', $bounds['start']->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2025-04-21 00:00:00', $bounds['end']->format('Y-m-d H:i:s'));
    }
}
