import { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight, Clock3 } from 'lucide-react';

import { Button } from '@/components/ui/button';
import {
    FinanceShell,
    SectionCard,
} from '@/components/verticals/personal-finance/finance-kit';
import { formatCurrencyAmount } from '@/lib/finance';
import {
    daysInPersianMonth,
    formatPersianDate,
    gregorianToPersianParts,
    persianToGregorianDate,
    toPersianDigits,
} from '@/lib/persian-calendar';

type CalendarEvent = {
    id: string;
    date: string;
    kind: 'transaction' | 'goal' | 'budget';
    type: string;
    title: string;
    amount: string | null;
    currency: string | null;
};

const weekdays = [
    'شنبه',
    'یکشنبه',
    'دوشنبه',
    'سه‌شنبه',
    'چهارشنبه',
    'پنجشنبه',
    'جمعه',
];

const monthNames = [
    'فروردین',
    'اردیبهشت',
    'خرداد',
    'تیر',
    'مرداد',
    'شهریور',
    'مهر',
    'آبان',
    'آذر',
    'دی',
    'بهمن',
    'اسفند',
];

function parsePersianMonth(month: string): { year: number; month: number } {
    const match = month.match(/^(\d{4})-(\d{2})$/);
    if (!match) return { year: 1404, month: 1 };

    const year = Number(match[1]);
    const monthNumber = Number(match[2]);

    if (monthNumber < 1 || monthNumber > 12) {
        return { year: 1404, month: 1 };
    }

    return { year, month: monthNumber };
}

function monthKey(year: number, month: number): string {
    return String(year).padStart(4, '0') + '-' + String(month).padStart(2, '0');
}

function shiftPersianMonth(month: string, offset: number): string {
    const current = parsePersianMonth(month);
    let nextYear = current.year;
    let nextMonth = current.month + offset;

    while (nextMonth < 1) {
        nextMonth += 12;
        nextYear -= 1;
    }

    while (nextMonth > 12) {
        nextMonth -= 12;
        nextYear += 1;
    }

    return monthKey(nextYear, nextMonth);
}

function initialSelectedDate(month: string, events: CalendarEvent[]): string {
    const { year, month: monthNumber } = parsePersianMonth(month);
    const firstDay = persianToGregorianDate(year, monthNumber, 1);

    const firstEventDate = events
        .map((event) => event.date)
        .filter((date) => {
            const parts = gregorianToPersianParts(date);
            return parts?.year === year && parts.month === monthNumber;
        })
        .sort()[0];

    return firstEventDate ?? firstDay ?? '';
}

function amount(value: string, currency: string): string {
    return formatCurrencyAmount(value, currency);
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
    const [selectedDate, setSelectedDate] = useState(() =>
        initialSelectedDate(month, events),
    );

    useEffect(() => {
        setSelectedDate(initialSelectedDate(month, events));
    }, [month, events]);

    const { year, month: monthNumber } = parsePersianMonth(month);
    const daysInMonth = daysInPersianMonth(year, monthNumber);
    const firstGregorian = persianToGregorianDate(year, monthNumber, 1);
    const firstWeekdayOffset = firstGregorian
        ? (new Date(firstGregorian + 'T00:00:00Z').getUTCDay() + 1) % 7
        : 0;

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

    return (
        <FinanceShell
            title="تقویم مالی"
            subtitle={'رویدادهای واقعی مالی فضای شخصی «' + workspace.name + '»'}
            active="/personal-finance/calendar"
            live
        >
            <SectionCard
                title="برنامه ماهانه"
                description="تقویم خورشیدی تراکنش‌ها، مهلت اهداف پس‌انداز و تاریخ شروع یا پایان بودجه‌های فعال."
                action={
                    <div className="flex items-center gap-2">
                        <Button
                            size="icon"
                            variant="outline"
                            aria-label="ماه قبل"
                            onClick={() =>
                                navigate(shiftPersianMonth(month, -1))
                            }
                        >
                            <ChevronRight className="size-4" />
                        </Button>
                        <span className="min-w-36 text-center text-sm font-semibold">
                            {monthNames[monthNumber - 1]}{' '}
                            {toPersianDigits(year)}
                        </span>
                        <Button
                            size="icon"
                            variant="outline"
                            aria-label="ماه بعد"
                            onClick={() =>
                                navigate(shiftPersianMonth(month, 1))
                            }
                        >
                            <ChevronLeft className="size-4" />
                        </Button>
                    </div>
                }
            >
                <div className="grid grid-cols-7 gap-1 sm:gap-2">
                    {weekdays.map((day) => (
                        <div
                            key={day}
                            className="py-2 text-center text-xs font-medium text-muted-foreground"
                        >
                            {day}
                        </div>
                    ))}
                    {Array.from({ length: firstWeekdayOffset }, (_, index) => (
                        <div
                            key={'empty-' + index}
                            aria-hidden="true"
                            className="min-h-16 sm:min-h-20"
                        />
                    ))}
                    {Array.from({ length: daysInMonth }, (_, index) => {
                        const day = index + 1;
                        const date = persianToGregorianDate(
                            year,
                            monthNumber,
                            day,
                        );
                        if (!date) return null;

                        const count = eventMap.get(date)?.length ?? 0;
                        const selected = selectedDate === date;

                        return (
                            <button
                                key={date}
                                type="button"
                                onClick={() => setSelectedDate(date)}
                                aria-pressed={selected}
                                aria-label={
                                    formatPersianDate(date) +
                                    (count
                                        ? '، ' +
                                          toPersianDigits(count) +
                                          ' رویداد'
                                        : '')
                                }
                                className={
                                    'min-h-16 rounded-xl border p-1 text-sm tabular-nums transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-20 sm:p-2 ' +
                                    (selected
                                        ? 'border-primary bg-primary/10'
                                        : 'hover:bg-muted/50')
                                }
                            >
                                <span className="font-medium">
                                    {toPersianDigits(day)}
                                </span>
                                {count > 0 && (
                                    <span className="mx-auto mt-2 flex items-center justify-center gap-1">
                                        <span className="size-1.5 rounded-full bg-primary" />
                                        <span className="text-[10px] text-muted-foreground">
                                            {toPersianDigits(count)}
                                        </span>
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>
            </SectionCard>

            <SectionCard
                title={
                    'رویدادهای ' +
                    (selectedDate
                        ? formatPersianDate(selectedDate)
                        : monthNames[monthNumber - 1])
                }
                description="اطلاعات از دفترکل، اهداف پس‌انداز و بودجه‌های فعال خوانده می‌شود."
            >
                {selectedEvents.length ? (
                    <div
                        className="space-y-3"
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
                                    <p className="font-medium">{event.title}</p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {event.kind === 'transaction'
                                            ? 'تراکنش ثبت‌شده'
                                            : event.kind === 'goal'
                                              ? 'مهلت هدف پس‌انداز'
                                              : 'بازه بودجه'}
                                        {event.amount && event.currency
                                            ? ' · ' +
                                              amount(
                                                  event.amount,
                                                  event.currency,
                                              )
                                            : ''}
                                    </p>
                                </div>
                                <span className="text-xs text-muted-foreground">
                                    {formatPersianDate(event.date)}
                                </span>
                            </div>
                        ))}
                    </div>
                ) : (
                    <div className="rounded-xl border border-dashed p-8 text-center">
                        <Clock3 className="mx-auto size-7 text-muted-foreground" />
                        <p className="mt-2 font-medium">
                            برای این روز رویدادی ثبت نشده است
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            رویدادهای ماه را با جابه‌جایی بین ماه‌ها مرور کنید.
                        </p>
                    </div>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
