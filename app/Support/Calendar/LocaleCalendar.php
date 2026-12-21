<?php

namespace App\Support\Calendar;

use Carbon\CarbonImmutable;

/**
 * Selects the calendar system used by a localized reporting surface.
 *
 * Persian users keep Solar Hijri reporting periods. All other supported
 * product locales use Gregorian calendar months. Bounds are local to the
 * workspace timezone and the end timestamp is exclusive.
 */
final class LocaleCalendar
{
    private const SUPPORTED_LOCALES = ['fa', 'en', 'zh', 'fr', 'ru'];

    public function __construct(
        private readonly PersianCalendar $persianCalendar,
    ) {
    }

    /**
     * Resolve a locale-specific YYYY-MM month key. Persian keys are Solar Hijri;
     * other supported locale keys are Gregorian. The end boundary is exclusive.
     *
     * @return array{period: string, start: CarbonImmutable, end: CarbonImmutable, year: int, month: int}
     */
    public function monthBoundsForKey(
        ?string $monthKey,
        string $timezone,
        CarbonImmutable $fallbackDate,
        string $locale,
    ): array {
        if (! in_array($locale, self::SUPPORTED_LOCALES, true)) {
            $locale = 'fa';
        }

        if ($monthKey === null) {
            return $this->monthBounds($fallbackDate, $timezone, $locale);
        }

        if (! preg_match('/^(\\d{4})-(0[1-9]|1[0-2])$/', $monthKey, $matches)) {
            throw new \\InvalidArgumentException('Invalid calendar month key.');
        }

        if ($locale === 'fa') {
            return $this->persianCalendar->monthBoundsForKey(
                $monthKey,
                $timezone,
                $fallbackDate,
            );
        }

        $start = CarbonImmutable::create(
            (int) $matches[1],
            (int) $matches[2],
            1,
            0,
            0,
            0,
            $timezone,
        );
        if (! $start instanceof CarbonImmutable) {
            throw new \\InvalidArgumentException('Invalid Gregorian month key.');
        }

        $end = $start->addMonth();

        return [
            'period' => $start->format('Y-m'),
            'start' => $start,
            'end' => $end,
            'year' => (int) $start->format('Y'),
            'month' => (int) $start->format('m'),
        ];
    }

    /**
     * @return array{period: string, start: CarbonImmutable, end: CarbonImmutable, year: int, month: int}
     */
    public function monthBounds(
        CarbonImmutable $date,
        string $timezone,
        string $locale,
    ): array {
        if (! in_array($locale, self::SUPPORTED_LOCALES, true)) {
            $locale = 'fa';
        }

        if ($locale === 'fa') {
            return $this->persianCalendar->monthBounds(
                $date->setTimezone($timezone),
                $timezone,
            );
        }

        $start = $date
            ->setTimezone($timezone)
            ->startOfMonth()
            ->startOfDay();
        $end = $start->addMonth();

        return [
            'period' => $start->format('Y-m'),
            'start' => $start,
            'end' => $end,
            'year' => (int) $start->format('Y'),
            'month' => (int) $start->format('m'),
        ];
    }
}
