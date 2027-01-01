<?php

namespace Tests\Unit\Calendar;

use App\Support\Calendar\LocaleCalendar;
use App\Support\Calendar\PersianCalendar;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class LocaleCalendarTest extends TestCase
{
    public function test_non_persian_locales_use_gregorian_months_with_workspace_timezone(): void
    {
        $calendar = app(LocaleCalendar::class);
        $date = CarbonImmutable::parse('2026-03-31 16:30:00', 'Europe/Paris');

        foreach (['en', 'zh', 'fr', 'ru'] as $locale) {
            $bounds = $calendar->monthBounds($date, 'Europe/Paris', $locale);

            $this->assertSame('2026-03', $bounds['period']);
            $this->assertSame('2026-03-01 00:00:00', $bounds['start']->format('Y-m-d H:i:s'));
            $this->assertSame('+01:00', $bounds['start']->format('P'));
            $this->assertSame('2026-04-01 00:00:00', $bounds['end']->format('Y-m-d H:i:s'));
            $this->assertSame('+02:00', $bounds['end']->format('P'));
            $this->assertSame(2026, $bounds['year']);
            $this->assertSame(3, $bounds['month']);
        }
    }

    public function test_persian_locale_preserves_existing_solar_hijri_month_bounds(): void
    {
        $persianCalendar = app(PersianCalendar::class);
        $calendar = app(LocaleCalendar::class);
        $date = CarbonImmutable::parse('2026-03-25 11:00:00', 'Asia/Tehran');

        $expected = $persianCalendar->monthBounds($date, 'Asia/Tehran');
        $actual = $calendar->monthBounds($date, 'Asia/Tehran', 'fa');

        $this->assertSame($expected['period'], $actual['period']);
        $this->assertTrue($expected['start']->equalTo($actual['start']));
        $this->assertTrue($expected['end']->equalTo($actual['end']));
    }

    public function test_gregorian_month_keys_are_resolved_in_the_workspace_timezone(): void
    {
        $calendar = app(LocaleCalendar::class);
        $fallback = CarbonImmutable::parse('2026-04-15 12:00:00', 'Europe/Paris');

        foreach (['en', 'zh', 'fr', 'ru'] as $locale) {
            $bounds = $calendar->monthBoundsForKey(
                '2026-03',
                'Europe/Paris',
                $fallback,
                $locale,
            );

            $this->assertSame('2026-03', $bounds['period']);
            $this->assertSame('2026-03-01 00:00:00', $bounds['start']->format('Y-m-d H:i:s'));
            $this->assertSame('2026-04-01 00:00:00', $bounds['end']->format('Y-m-d H:i:s'));
        }
    }

    public function test_persian_month_keys_keep_the_solar_hijri_calendar(): void
    {
        $persian = app(PersianCalendar::class);
        $calendar = app(LocaleCalendar::class);
        $fallback = CarbonImmutable::parse('2026-08-12 08:00:00', 'UTC');

        $expected = $persian->monthBoundsForKey('1405-05', 'Asia/Tehran', $fallback);
        $actual = $calendar->monthBoundsForKey('1405-05', 'Asia/Tehran', $fallback, 'fa');

        $this->assertSame($expected['period'], $actual['period']);
        $this->assertTrue($expected['start']->equalTo($actual['start']));
        $this->assertTrue($expected['end']->equalTo($actual['end']));
    }

    public function test_unsupported_locales_fall_back_to_the_default_persian_calendar(): void
    {
        $calendar = app(LocaleCalendar::class);
        $persianCalendar = app(PersianCalendar::class);
        $date = CarbonImmutable::parse('2026-08-12 08:00:00', 'UTC');

        $this->assertSame(
            $persianCalendar->monthBounds($date, 'UTC')['period'],
            $calendar->monthBounds($date, 'UTC', 'de')['period'],
        );
    }
}
