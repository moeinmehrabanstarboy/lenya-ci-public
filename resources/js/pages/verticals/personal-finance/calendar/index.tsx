import { useEffect, useMemo, useState } from 'react';
import { usePage, router } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight, Clock3 } from 'lucide-react';

import { Button } from '@/components/ui/button';
import {
    FinanceShell,
    SectionCard,
} from '@/components/verticals/personal-finance/finance-kit';
import { formatCurrencyAmountInLocale } from '@/lib/finance';
import {
    daysInPersianMonth,
    persianToGregorianDate,
} from '@/lib/persian-calendar';
import { formatLocaleDate, normalizeLocale, translate } from '@/lib/locale';

type CalendarEvent = {
    id: string;
    date: string;
    kind: 'transaction' | 'goal' | 'budget';
    type: string;
    title: string | null;
    labelKey: string | null;
    amount: string | null;
    currency: string | null;
};

const LOCALES = ['fa', 'en', 'zh', 'fr', 'ru'] as const;
type Locale = (typeof LOCALES)[number];

function parseMonth(
    month: string,
    locale: Locale,
): { year: number; month: number } {
    const match = month.match(/^(\d{4})-(\d{2})$/);
    if (!match) {
        return locale === 'fa'
            ? { year: 1404, month: 1 }
            : {
                  year: new Date().getUTCFullYear(),
                  month: new Date().getUTCMonth() + 1,
              };
    }

    const year = Number(match[1]);
    const monthNumber = Number(match[2]);
    if (monthNumber < 1 || monthNumber > 12) {
        return locale === 'fa'
            ? { year: 1404, month: 1 }
            : {
                  year: new Date().getUTCFullYear(),
                  month: new Date().getUTCMonth() + 1,
              };
    }

    return { year, month: monthNumber };
}

function monthKey(year: number, month: number): string {
    return String(year).padStart(4, '0') + '-' + String(month).padStart(2, '0');
}

function shiftMonth(month: string, offset: number, locale: Locale): string {
    const current = parseMonth(month, locale);
    const date = new Date(
        Date.UTC(current.year, current.month - 1 + offset, 1),
    );
    return monthKey(date.getUTCFullYear(), date.getUTCMonth() + 1);
}

function dateForDay(
    year: number,
    month: number,
    day: number,
    locale: Locale,
): string | null {
    if (locale === 'fa') {
        return persianToGregorianDate(year, month, day);
    }

    const date = new Date(Date.UTC(year, month - 1, day));
    return date.getUTCFullYear() === year &&
        date.getUTCMonth() === month - 1 &&
        date.getUTCDate() === day
        ? date.toISOString().slice(0, 10)
        : null;
}

function calendarDays(year: number, month: number, locale: Locale): number {
    return locale === 'fa'
        ? daysInPersianMonth(year, month)
        : new Date(Date.UTC(year, month, 0)).getUTCDate();
}

function firstWeekdayOffset(
    year: number,
    month: number,
    locale: Locale,
): number {
    const firstDate = dateForDay(year, month, 1, locale);
    if (!firstDate) return 0;

    const weekday = new Date(firstDate + 'T00:00:00Z').getUTCDay();
    return locale === 'fa' ? (weekday + 1) % 7 : weekday;
}

function weekdayLabels(locale: Locale): string[] {
    const order =
        locale === 'fa' ? [6, 0, 1, 2, 3, 4, 5] : [0, 1, 2, 3, 4, 5, 6];
    const sunday = Date.UTC(2026, 0, 4);

    return order.map((offset) =>
        new Intl.DateTimeFormat(locale, {
            weekday: 'short',
            calendar: locale === 'fa' ? 'persian' : 'gregory',
            timeZone: 'UTC',
        }).format(new Date(sunday + offset * 86400000)),
    );
}

function initialSelectedDate(
    month: string,
    events: CalendarEvent[],
    locale: Locale,
): string {
    const { year, month: monthNumber } = parseMonth(month, locale);
    const firstDay = dateForDay(year, monthNumber, 1, locale);

    const firstEventDate = events
        .map((event) => event.date)
        .filter((date) => {
            if (locale === 'fa') {
                const parts = new Intl.DateTimeFormat('en-US-u-ca-persian', {
                    timeZone: 'UTC',
                    year: 'numeric',
                    month: 'numeric',
                }).formatToParts(new Date(date + 'T12:00:00Z'));
                const eventYear = Number(
                    parts.find((part) => part.type === 'year')?.value,
                );
                const eventMonth = Number(
                    parts.find((part) => part.type === 'month')?.value,
                );
                return eventYear === year && eventMonth === monthNumber;
            }

            return date.startsWith(month + '-');
        })
        .sort()[0];

    return firstEventDate ?? firstDay ?? '';
}

function monthLabel(month: string, locale: Locale): string {
    const { year, month: monthNumber } = parseMonth(month, locale);

    if (locale === 'fa') {
        return (
            translate(
                locale,
                'personalFinance.reports.month.' +
                    String(monthNumber).padStart(2, '0'),
            ) +
            ' ' +
            new Intl.NumberFormat('fa-IR').format(year)
        );
    }

    return new Intl.DateTimeFormat(locale, {
        calendar: 'gregory',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, monthNumber - 1, 15)));
}

export default function PersonalFinanceCalendar({
    workspace,
    month,
    events,
}: {
    workspace: { id: number; name: string };
    month: string;
    events: CalendarEvent[];
}) {
    const locale = normalizeLocale(
        usePage<{ locale?: string }>().props.locale,
    ) as Locale;
    const t = (
        key: string,
        replacements?: Readonly<Record<string, string | number>>,
    ) => translate(locale, 'personalFinance.calendar.' + key, replacements);
    const weekdays = useMemo(() => weekdayLabels(locale), [locale]);
    const [selectedDate, setSelectedDate] = useState(() =>
        initialSelectedDate(month, events, locale),
    );

    useEffect(() => {
        setSelectedDate(initialSelectedDate(month, events, locale));
    }, [month, events, locale]);

    const { year, month: monthNumber } = parseMonth(month, locale);
    const daysInMonth = calendarDays(year, monthNumber, locale);
    const firstDayOffset = firstWeekdayOffset(year, monthNumber, locale);
    const eventMap = useMemo(() => {
        const map = new Map<string, CalendarEvent[]>();

        for (const event of events) {
            map.set(event.date, [...(map.get(event.date) ?? []), event]);
        }

        return map;
    }, [events]);
    const selectedEvents = eventMap.get(selectedDate) ?? [];

    function navigate(nextMonth: string) {
        router.get(
            '/personal-finance/calendar',
            { month: nextMonth },
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    }

    function eventTitle(event: CalendarEvent): string {
        if (event.labelKey) {
            return t(event.labelKey.replace('calendar.', ''), {
                name: event.title ?? '',
            });
        }

        return event.title ?? t('event.transaction.default');
    }

    return (
        <FinanceShell
            title={t('title')}
            subtitle={t('subtitle', { workspace: workspace.name })}
            active="/personal-finance/calendar"
            live
        >
            <SectionCard
                title={t('month.title')}
                description={t('month.description')}
                className="personal-finance-calendar-glass"
                action={
                    <div className="flex items-center gap-2">
                        <Button
                            size="icon"
                            variant="outline"
                            aria-label={t('previousMonth')}
                            onClick={() =>
                                navigate(shiftMonth(month, -1, locale))
                            }
                        >
                            <ChevronLeft className="size-4" />
                        </Button>
                        <span className="min-w-36 text-center text-sm font-semibold">
                            {monthLabel(month, locale)}
                        </span>
                        <Button
                            size="icon"
                            variant="outline"
                            aria-label={t('nextMonth')}
                            onClick={() =>
                                navigate(shiftMonth(month, 1, locale))
                            }
                        >
                            <ChevronRight className="size-4" />
                        </Button>
                    </div>
                }
            >
                <div
                    className="personal-finance-calendar-grid grid grid-cols-7 gap-1 sm:gap-2"
                    data-lenya-tour-target="finance-calendar-month"
                >
                    {weekdays.map((day) => (
                        <div
                            key={day}
                            className="personal-finance-calendar-weekday py-2 text-center text-xs font-medium text-muted-foreground"
                        >
                            {day}
                        </div>
                    ))}
                    {Array.from({ length: firstDayOffset }, (_, index) => (
                        <div
                            key={'empty-' + index}
                            aria-hidden="true"
                            className="min-h-16 sm:min-h-20"
                        />
                    ))}
                    {Array.from({ length: daysInMonth }, (_, index) => {
                        const day = index + 1;
                        const date = dateForDay(year, monthNumber, day, locale);
                        if (!date) return null;

                        const count = eventMap.get(date)?.length ?? 0;
                        const selected = selectedDate === date;
                        const dayNumber = new Intl.NumberFormat(locale).format(
                            day,
                        );
                        const dayLabel = count
                            ? formatLocaleDate(date, locale) +
                              ', ' +
                              t('dayEventCount', {
                                  count: new Intl.NumberFormat(locale).format(
                                      count,
                                  ),
                              })
                            : formatLocaleDate(date, locale);

                        return (
                            <button
                                key={date}
                                type="button"
                                onClick={() => setSelectedDate(date)}
                                aria-pressed={selected}
                                aria-label={dayLabel}
                                className={
                                    'personal-finance-calendar-day min-h-16 rounded-xl border p-1 text-sm tabular-nums transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-20 sm:p-2 ' +
                                    (selected
                                        ? 'border-primary bg-primary/10'
                                        : 'hover:bg-muted/50')
                                }
                            >
                                <span className="font-medium">{dayNumber}</span>
                                {count > 0 && (
                                    <span className="mx-auto mt-2 flex items-center justify-center gap-1">
                                        <span className="size-1.5 rounded-full bg-primary" />
                                        <span className="text-[10px] text-muted-foreground">
                                            {new Intl.NumberFormat(
                                                locale,
                                            ).format(count)}
                                        </span>
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>
            </SectionCard>

            <SectionCard
                title={t('eventsFor', {
                    date: selectedDate
                        ? formatLocaleDate(selectedDate, locale)
                        : monthLabel(month, locale),
                })}
                description={t('eventsDescription')}
            >
                {selectedEvents.length ? (
                    <div
                        className="space-y-3"
                        data-lenya-tour-target="finance-calendar-events"
                        aria-live="polite"
                        aria-atomic="true"
                    >
                        {selectedEvents.map((event) => (
                            <div
                                key={event.id}
                                className="flex items-center gap-3 rounded-xl border p-4"
                            >
                                <div className="rounded-lg bg-muted p-2">
                                    <CalendarDays className="size-4" />
                                </div>
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">
                                        {eventTitle(event)}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {t('eventType.' + event.kind)}
                                        {event.amount && event.currency
                                            ? ' · ' +
                                              formatCurrencyAmountInLocale(
                                                  event.amount,
                                                  event.currency,
                                                  locale,
                                              )
                                            : ''}
                                    </p>
                                </div>
                                <span className="text-xs text-muted-foreground">
                                    {formatLocaleDate(event.date, locale)}
                                </span>
                            </div>
                        ))}
                    </div>
                ) : (
                    <div
                        className="rounded-xl border border-dashed p-8 text-center"
                        data-lenya-tour-target="finance-calendar-events"
                    >
                        <Clock3 className="mx-auto size-7 text-muted-foreground" />
                        <p className="mt-2 font-medium">{t('empty.title')}</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('empty.description')}
                        </p>
                    </div>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
