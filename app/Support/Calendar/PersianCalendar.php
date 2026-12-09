<?php

namespace App\Support\Calendar;

use Carbon\CarbonImmutable;
use IntlCalendar;
use RuntimeException;

final class PersianCalendar
{
    /**
     * Resolve the Solar Hijri month containing a timestamp into its exact
     * local-time boundaries. The end boundary is exclusive.
     *
     * @return array{period: string, start: CarbonImmutable, end: CarbonImmutable, year: int, month: int}
     */
    public function monthBounds(
        CarbonImmutable $date,
        string $timezone,
    ): array {
        $calendar = $this->newCalendar($timezone);
        $calendar->setTime((float) $date->getTimestamp() * 1000);

        return $this->boundsFromCalendar($calendar, $timezone);
    }

    /**
     * Resolve a YYYY-MM Solar Hijri month key, or the month containing the
     * supplied fallback date when no key is provided.
     *
     * @return array{period: string, start: CarbonImmutable, end: CarbonImmutable, year: int, month: int}
     */
    public function monthBoundsForKey(
        ?string $monthKey,
        string $timezone,
        CarbonImmutable $fallbackDate,
    ): array {
        if ($monthKey === null) {
            return $this->monthBounds($fallbackDate, $timezone);
        }

        if (! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $monthKey, $matches)) {
            throw new \InvalidArgumentException('Invalid Solar Hijri month key.');
        }

        $calendar = $this->newCalendar($timezone);
        $calendar->set(IntlCalendar::FIELD_YEAR, (int) $matches[1]);
        $calendar->set(IntlCalendar::FIELD_MONTH, (int) $matches[2] - 1);
        $calendar->set(IntlCalendar::FIELD_DAY_OF_MONTH, 1);

        return $this->boundsFromCalendar($calendar, $timezone);
    }

    private function newCalendar(string $timezone): IntlCalendar
    {
        $calendar = IntlCalendar::createInstance(
            $timezone,
            'fa_IR@calendar=persian',
        );

        if (! $calendar instanceof IntlCalendar) {
            throw new RuntimeException('The PHP intl Persian calendar is required.');
        }

        return $calendar;
    }

    /**
     * @return array{period: string, start: CarbonImmutable, end: CarbonImmutable, year: int, month: int}
     */
    private function boundsFromCalendar(
        IntlCalendar $calendar,
        string $timezone,
    ): array {
        $this->setMonthStart($calendar);

        $year = $calendar->get(IntlCalendar::FIELD_YEAR);
        $month = $calendar->get(IntlCalendar::FIELD_MONTH) + 1;
        $start = CarbonImmutable::createFromTimestamp(
            (int) floor($calendar->getTime() / 1000),
            $timezone,
        );

        $nextCalendar = clone $calendar;
        $nextCalendar->add(IntlCalendar::FIELD_MONTH, 1);
        $this->setMonthStart($nextCalendar);

        $end = CarbonImmutable::createFromTimestamp(
            (int) floor($nextCalendar->getTime() / 1000),
            $timezone,
        );

        return [
            'period' => sprintf('%04d-%02d', $year, $month),
            'start' => $start,
            'end' => $end,
            'year' => $year,
            'month' => $month,
        ];
    }

    private function setMonthStart(IntlCalendar $calendar): void
    {
        $calendar->set(IntlCalendar::FIELD_DAY_OF_MONTH, 1);
        $calendar->set(IntlCalendar::FIELD_HOUR_OF_DAY, 0);
        $calendar->set(IntlCalendar::FIELD_MINUTE, 0);
        $calendar->set(IntlCalendar::FIELD_SECOND, 0);
        $calendar->set(IntlCalendar::FIELD_MILLISECOND, 0);
    }
}
