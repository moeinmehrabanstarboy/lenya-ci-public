import { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight, Clock3 } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { FinanceShell, SectionCard } from '@/components/verticals/personal-finance/finance-kit';

type CalendarEvent = {
    id: string;
    date: string;
    kind: 'transaction' | 'goal' | 'budget';
    type: string;
    title: string;
    amount: string | null;
    currency: string | null;
};

const weekdays = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];

function initialSelectedDate(month: string, events: CalendarEvent[]): string {
    const firstEventDate = events
        .map((event) => event.date)
        .filter((date) => date.startsWith(month + '-'))
        .sort()[0];

    return firstEventDate ?? month + '-01';
}

function toMonthDate(month: string): Date {
    return new Date(month + '-01T12:00:00');
}

function shiftMonth(month: string, offset: number): string {
    const date = toMonthDate(month);
    date.setMonth(date.getMonth() + offset);
    return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0');
}

function persianDate(date: Date, options: Intl.DateTimeFormatOptions = {}): string {
    return new Intl.DateTimeFormat('fa-IR-u-ca-persian', options).format(date);
}

function amount(value: string, currency: string): string {
    return new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 4 }).format(Number(value)) + ' ' + currency;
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
    const [selectedDate, setSelectedDate] = useState(() => initialSelectedDate(month, events));
    useEffect(() => setSelectedDate(initialSelectedDate(month, events)), [month, events]);

    const firstDay = useMemo(() => toMonthDate(month), [month]);
    const daysInMonth = new Date(firstDay.getFullYear(), firstDay.getMonth() + 1, 0).getDate();
    const offset = (firstDay.getDay() + 1) % 7;
    const eventMap = useMemo(() => {
        const map = new Map<string, CalendarEvent[]>();
        for (const event of events) {
            map.set(event.date, [...(map.get(event.date) ?? []), event]);
        }
        return map;
    }, [events]);
    const selectedEvents = eventMap.get(selectedDate) ?? [];

    function navigate(nextMonth: string) {
        router.get('/personal-finance/calendar', { month: nextMonth }, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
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
                description="تراکنش‌ها، مهلت اهداف پس‌انداز و تاریخ شروع یا پایان بودجه‌های فعال."
                action={
                    <div className="flex items-center gap-2">
                        <Button size="icon" variant="outline" aria-label="ماه قبل" onClick={() => navigate(shiftMonth(month, -1))}>
                            <ChevronRight className="size-4" />
                        </Button>
                        <span className="min-w-32 text-center text-sm font-semibold">
                            {persianDate(firstDay, { year: 'numeric', month: 'long' })}
                        </span>
                        <Button size="icon" variant="outline" aria-label="ماه بعد" onClick={() => navigate(shiftMonth(month, 1))}>
                            <ChevronLeft className="size-4" />
                        </Button>
                    </div>
                }
            >
                <div className="grid grid-cols-7 gap-1 sm:gap-2">
                    {weekdays.map(day => (
                        <div key={day} className="py-2 text-center text-xs font-medium text-muted-foreground">{day}</div>
                    ))}
                    {Array.from({ length: offset }, (_, index) => (
                        <div key={'empty-' + index} aria-hidden="true" className="min-h-16 sm:min-h-20" />
                    ))}
                    {Array.from({ length: daysInMonth }, (_, index) => {
                        const day = index + 1;
                        const date = month + '-' + String(day).padStart(2, '0');
                        const count = eventMap.get(date)?.length ?? 0;
                        return (
                            <button
                                key={date}
                                type="button"
                                onClick={() => setSelectedDate(date)}
                                aria-pressed={selectedDate === date}
                                aria-label={persianDate(toMonthDate(date), { day: 'numeric', month: 'long', year: 'numeric' }) + (count ? '، ' + count + ' رویداد' : '')}
                                className={'min-h-16 rounded-xl border p-1 text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:min-h-20 sm:p-2 ' + (selectedDate === date ? 'border-primary bg-primary/10' : 'hover:bg-muted/50')}
                            >
                                <span className="font-medium tabular-nums">{persianDate(toMonthDate(date), { day: 'numeric' })}</span>
                                {count > 0 && (
                                    <span className="mx-auto mt-2 flex items-center justify-center gap-1">
                                        <span className="size-1.5 rounded-full bg-primary" />
                                        <span className="text-[10px] text-muted-foreground">{count}</span>
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>
            </SectionCard>

            <SectionCard
                title={'رویدادهای ' + persianDate(toMonthDate(selectedDate), { day: 'numeric', month: 'long' })}
                description="اطلاعات از دفترکل، اهداف پس‌انداز و بودجه‌های فعال خوانده می‌شود."
            >
                {selectedEvents.length ? (
                    <div className="space-y-3" aria-live="polite" aria-atomic="true">
                        {selectedEvents.map(event => (
                            <div key={event.id} className="flex items-center gap-3 rounded-xl border p-4">
                                <div className="rounded-lg bg-muted p-2"><CalendarDays className="size-4" /></div>
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">{event.title}</p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {event.kind === 'transaction' ? 'تراکنش ثبت‌شده' : event.kind === 'goal' ? 'مهلت هدف پس‌انداز' : 'بازه بودجه'}
                                        {event.amount && event.currency ? ' · ' + amount(event.amount, event.currency) : ''}
                                    </p>
                                </div>
                                <span className="text-xs text-muted-foreground">
                                    {persianDate(toMonthDate(event.date), { day: 'numeric', month: 'short' })}
                                </span>
                            </div>
                        ))}
                    </div>
                ) : (
                    <div className="rounded-xl border border-dashed p-8 text-center">
                        <Clock3 className="mx-auto size-7 text-muted-foreground" />
                        <p className="mt-2 font-medium">برای این روز رویدادی ثبت نشده است</p>
                        <p className="mt-1 text-sm text-muted-foreground">رویدادهای ماه را با جابه‌جایی بین ماه‌ها مرور کنید.</p>
                    </div>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
