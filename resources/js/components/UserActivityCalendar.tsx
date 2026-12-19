import { router } from '@inertiajs/react';
import {
    Activity,
    CalendarDays,
    CalendarRange,
    Check,
    Flame,
    RefreshCw,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

import '../../css/user-activity-calendar.css';

type ActivityTypeCount = {
    key: string;
    count: number;
};

type ActivityDay = {
    date: string;
    count: number;
    types: ActivityTypeCount[];
};

type ActivitySummary = {
    activeDays: number;
    totalActivities: number;
    currentStreak: number;
    longestStreak: number;
    currentMonthActivities: number;
    activeDayPercentage: number;
    rangeDays: number;
};

type CalendarResponse = {
    setupRequired: boolean;
    timezone: string;
    from?: string;
    to?: string;
    days: ActivityDay[];
    summary: ActivitySummary;
};

type DayDetails = {
    date: string;
    timezone: string;
    events: Array<{ type: string; occurredAt: string; timezone: string }>;
};

type CalendarRange = 30 | 90 | 365;

const numberFormatter = new Intl.NumberFormat('fa-IR');
const weekdayLabels = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];
const eventLabels: Record<string, string> = {
    'workspace.updated': 'ویرایش فضای کاری',
    'workspace.archived': 'بایگانی فضای کاری',
    'workspace.restored': 'بازیابی فضای کاری',
    'workspace.organization.updated': 'ویرایش اطلاعات سازمان',
    'workspace.role.created': 'ایجاد نقش جدید',
    'workspace.role.deleted': 'حذف نقش',
    'workspace.member.added': 'افزودن عضو',
    'workspace.member.updated': 'ویرایش دسترسی عضو',
    'workspace.member.reactivated': 'فعال‌سازی دوباره عضو',
    'workspace.member.removed': 'حذف عضو',
    'workspace.invitation.created': 'ارسال دعوت‌نامه',
    'workspace.invitation.accepted': 'پذیرش دعوت‌نامه',
    'workspace.invitation.revoked': 'لغو دعوت‌نامه',
    'workspace.branch.created': 'ایجاد شعبه',
    'workspace.branch.updated': 'ویرایش شعبه',
    'workspace.branch.deleted': 'حذف شعبه',
    'financial.transaction.recorded': 'ثبت تراکنش مالی',
    'financial.transaction.reversed': 'اصلاح تراکنش مالی',
    'financial.account.created': 'ایجاد حساب مالی',
    'financial.account.updated': 'ویرایش حساب مالی',
    'financial.budget.created': 'ایجاد بودجه',
    'financial.saving_goal.created': 'ایجاد هدف پس‌انداز',
    'payroll.employee.created': 'ثبت همکار جدید',
    'payroll.contract.created': 'ایجاد قرارداد',
    'payroll.run.approved': 'تأیید محاسبات حقوق',
    'tax_invoice.profile.saved': 'ذخیره تنظیمات صورتحساب',
    'restaurant.order.created': 'ثبت سفارش',
    'restaurant.order.status_changed': 'به‌روزرسانی سفارش',
    'restaurant.reservation.created': 'ثبت رزرو',
    'gaming.session.started': 'شروع جلسه',
    'gaming.session.ended': 'پایان جلسه',
    'manufacturing.production_order.created': 'ایجاد سفارش تولید',
    'manufacturing.production_order.status_changed': 'به‌روزرسانی سفارش تولید',
    'projects.project.created': 'ایجاد پروژه',
    'projects.progress.submitted': 'ثبت گزارش پیشرفت',
    'projects.valuation.created': 'ایجاد صورت‌وضعیت',
};

function eventLabel(key: string): string {
    if (eventLabels[key]) return eventLabels[key];
    if (key.startsWith('financial.') || key.startsWith('payroll.') || key.startsWith('tax_invoice.')) {
        return 'فعالیت مالی و حسابداری';
    }
    if (key.startsWith('workspace.') || key.startsWith('branch.')) {
        return 'مدیریت فضای کاری';
    }
    if (key.startsWith('restaurant.')) return 'مدیریت رستوران';
    if (key.startsWith('gaming.')) return 'مدیریت گیم‌نت';
    if (key.startsWith('manufacturing.')) return 'مدیریت تولید';
    if (key.startsWith('projects.')) return 'مدیریت پروژه';
    return 'فعالیت در لنیا';
}

function isoDateInTimezone(timezone: string): string {
    const parts = new Intl.DateTimeFormat('en', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date());
    const part = (type: string) => parts.find((item) => item.type === type)?.value ?? '';
    return part('year') + '-' + part('month') + '-' + part('day');
}

function shiftIsoDate(date: string, days: number): string {
    const [year, month, day] = date.split('-').map(Number);
    const value = new Date(year, month - 1, day, 12, 0, 0);
    value.setDate(value.getDate() + days);
    return [
        value.getFullYear(),
        String(value.getMonth() + 1).padStart(2, '0'),
        String(value.getDate()).padStart(2, '0'),
    ].join('-');
}

function weekdayRow(date: string): number {
    const [year, month, day] = date.split('-').map(Number);
    return (new Date(year, month - 1, day, 12, 0, 0).getDay() + 1) % 7;
}

function persianDateLabel(date: string, timezone: string, options?: Intl.DateTimeFormatOptions): string {
    const [year, month, day] = date.split('-').map(Number);
    return new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        ...options,
        timeZone: timezone,
    }).format(new Date(year, month - 1, day, 12, 0, 0));
}

function calendarThresholds(byDate: Map<string, ActivityDay>): [number, number, number] {
    const activeCounts = Array.from(byDate.values())
        .map((day) => day.count)
        .filter((count) => count > 0)
        .sort((left, right) => left - right);
    const quartile = (position: number) =>
        activeCounts[Math.floor((activeCounts.length - 1) * position)] ?? 0;

    return [quartile(0.25), quartile(0.5), quartile(0.75)];
}

function calendarLevel(count: number, thresholds: [number, number, number]): number {
    if (count < 1) return 0;
    if (count <= thresholds[0]) return 1;
    if (count <= thresholds[1]) return 2;
    if (count <= thresholds[2]) return 3;
    return 4;
}

function activityIntensityLabel(level: number): string {
    return ['بدون فعالیت', 'کم', 'متوسط', 'زیاد', 'بسیار زیاد'][level] ?? 'بدون فعالیت';
}

function buildWeeks(from: string, to: string, byDate: Map<string, ActivityDay>) {
    const start = shiftIsoDate(from, -weekdayRow(from));
    const end = shiftIsoDate(to, 6 - weekdayRow(to));
    const thresholds = calendarThresholds(byDate);
    const weeks: Array<Array<{ date: string; inRange: boolean; count: number; level: number; types: ActivityTypeCount[] }>> = [];

    for (let weekStart = start; weekStart <= end; weekStart = shiftIsoDate(weekStart, 7)) {
        const week = Array.from({ length: 7 }, (_, row) => {
            const date = shiftIsoDate(weekStart, row);
            const day = byDate.get(date);
            const inRange = date >= from && date <= to;
            const count = inRange ? (day?.count ?? 0) : 0;
            return {
                date,
                inRange,
                count,
                level: calendarLevel(count, thresholds),
                types: day?.types ?? [],
            };
        });
        weeks.push(week);
    }

    return weeks;
}

function persianDayOfMonth(date: string, timezone: string): string {
    const [year, month, day] = date.split('-').map(Number);
    return new Intl.DateTimeFormat('en-u-ca-persian', {
        day: 'numeric',
        timeZone: timezone,
    }).format(new Date(year, month - 1, day, 12, 0, 0));
}

function persianMonthLabel(date: string, timezone: string): string {
    const [year, month, day] = date.split('-').map(Number);
    return new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
        month: 'short',
        timeZone: timezone,
    }).format(new Date(year, month - 1, day, 12, 0, 0));
}

function monthLabel(week: Array<{ date: string }>, index: number, timezone: string): string {
    const firstOfMonth = week.find((day) => persianDayOfMonth(day.date, timezone) === '1');
    if (firstOfMonth) return persianMonthLabel(firstOfMonth.date, timezone);
    return index === 0 ? persianMonthLabel(week[0].date, timezone) : '';
}

function useActivityTimezone(initialTimezone: string): { timezone: string; ready: boolean } {
    const [timezone, setTimezone] = useState(initialTimezone || 'UTC');
    const [ready, setReady] = useState(false);

    useEffect(() => {
        let browserTimezone = initialTimezone || 'UTC';
        try {
            browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone || browserTimezone;
        } catch {
            // Keep the server-provided IANA timezone when Intl is unavailable.
        }

        if (browserTimezone === timezone) {
            setReady(true);
            return;
        }

        setTimezone(browserTimezone);
        router.patch('/dashboard/activity/timezone', { timezone: browserTimezone }, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => setReady(true),
            onError: () => {
                setTimezone(initialTimezone || 'UTC');
                setReady(true);
            },
            onCancel: () => {
                setTimezone(initialTimezone || 'UTC');
                setReady(true);
            },
        });
    // The preference is synchronized once per server-provided timezone value.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [initialTimezone]);

    return { timezone, ready };
}

export default function UserActivityCalendar({ initialTimezone }: { initialTimezone: string }) {
    const { timezone, ready } = useActivityTimezone(initialTimezone);
    const [range, setRange] = useState<CalendarRange>(365);
    const [calendar, setCalendar] = useState<CalendarResponse | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(false);
    const [retry, setRetry] = useState(0);
    const [selectedDate, setSelectedDate] = useState<string | null>(null);
    const [details, setDetails] = useState<DayDetails | null>(null);
    const [detailsLoading, setDetailsLoading] = useState(false);
    const [detailsError, setDetailsError] = useState(false);

    const dates = useMemo(() => {
        const to = isoDateInTimezone(timezone);
        return { to, from: shiftIsoDate(to, -(range - 1)) };
    }, [range, timezone]);

    useEffect(() => {
        if (!ready) return;

        const controller = new AbortController();
        const query = new URLSearchParams({ from: dates.from, to: dates.to });
        setLoading(true);
        setError(false);

        fetch('/dashboard/activity?' + query.toString(), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: controller.signal,
        })
            .then(async (response) => {
                if (!response.ok) throw new Error('activity_request_failed');
                return (await response.json()) as CalendarResponse;
            })
            .then((data) => {
                setCalendar(data);
                setError(false);
            })
            .catch((cause: unknown) => {
                if (cause instanceof DOMException && cause.name === 'AbortError') return;
                setError(true);
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });

        return () => controller.abort();
    }, [dates.from, dates.to, ready, retry]);

    useEffect(() => {
        if (!ready || !selectedDate) return;

        const controller = new AbortController();
        setDetailsLoading(true);
        setDetailsError(false);
        setDetails(null);

        fetch('/dashboard/activity/day?date=' + encodeURIComponent(selectedDate), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: controller.signal,
        })
            .then(async (response) => {
                if (!response.ok) throw new Error('activity_day_request_failed');
                return (await response.json()) as DayDetails;
            })
            .then(setDetails)
            .catch((cause: unknown) => {
                if (cause instanceof DOMException && cause.name === 'AbortError') return;
                setDetailsError(true);
            })
            .finally(() => {
                if (!controller.signal.aborted) setDetailsLoading(false);
            });

        return () => controller.abort();
    }, [ready, selectedDate]);

    const byDate = useMemo(
        () => new Map((calendar?.days ?? []).map((day) => [day.date, day] as const)),
        [calendar?.days],
    );
    const weeks = useMemo(
        () => buildWeeks(dates.from, dates.to, byDate),
        [dates.from, dates.to, byDate],
    );
    const summary = calendar?.summary;
    const empty = !loading && !error && !calendar?.setupRequired && (summary?.totalActivities ?? 0) === 0;

    return (
        <section className="uac-card" aria-labelledby="uac-title" aria-busy={loading || !ready} data-dashboard-reveal>
            <div className="uac-heading">
                <div className="min-w-0">
                    <div className="uac-kicker">
                        <Activity aria-hidden="true" className="size-4" />
                        مسیر فعالیت من
                    </div>
                    <h2 id="uac-title">ردپای فعالیت شما در لنیا</h2>
                    <p>کارهای واقعی ثبت‌شده در حساب شما، روزبه‌روز و در یک نگاه.</p>
                </div>
                <div className="uac-heading-mark" aria-hidden="true">
                    <CalendarDays className="size-6" />
                </div>
            </div>

            <div className="uac-stats" aria-label="آمار فعالیت در بازه انتخاب‌شده">
                <div className="uac-stat">
                    <span>روزهای فعال</span>
                    <strong>{numberFormatter.format(summary?.activeDays ?? 0)}</strong>
                </div>
                <div className="uac-stat">
                    <span>فعالیت‌های ثبت‌شده</span>
                    <strong>{numberFormatter.format(summary?.totalActivities ?? 0)}</strong>
                </div>
                <div className="uac-stat">
                    <span>توالی فعلی</span>
                    <strong>{numberFormatter.format(summary?.currentStreak ?? 0)} <small>روز</small></strong>
                </div>
                <div className="uac-stat">
                    <span>بهترین توالی</span>
                    <strong>{numberFormatter.format(summary?.longestStreak ?? 0)} <small>روز</small></strong>
                </div>
                <div className="uac-stat">
                    <span>فعالیت ماه جاری</span>
                    <strong>{numberFormatter.format(summary?.currentMonthActivities ?? 0)}</strong>
                </div>
                <div className="uac-stat">
                    <span>روزهای فعال از بازه</span>
                    <strong>{numberFormatter.format(summary?.activeDayPercentage ?? 0)}<small>٪</small></strong>
                </div>
            </div>

            <div className="uac-toolbar">
                <div>
                    <h3>تقویم مشارکت</h3>
                    <p>
                        {numberFormatter.format(summary?.totalActivities ?? 0)} فعالیت در{' '}
                        {numberFormatter.format(range)} روز گذشته
                    </p>
                </div>
                <div className="uac-range-picker" role="group" aria-label="بازه زمانی نمودار">
                    {([30, 90, 365] as const).map((value) => (
                        <button
                            key={value}
                            type="button"
                            aria-pressed={range === value}
                            onClick={() => {
                                setRange(value);
                                setSelectedDate(null);
                            }}
                        >
                            {value === 365 ? '۱۲ ماه' : numberFormatter.format(value) + ' روز'}
                        </button>
                    ))}
                </div>
            </div>

            {loading && !calendar ? (
                <div className="uac-skeleton" aria-label="در حال بارگذاری تقویم فعالیت">
                    <span />
                    <span />
                    <span />
                    <span />
                    <span />
                </div>
            ) : error ? (
                <div className="uac-state uac-state--error" role="alert">
                    <p>بارگذاری تاریخچه فعالیت انجام نشد.</p>
                    <button type="button" onClick={() => setRetry((value) => value + 1)}>
                        <RefreshCw aria-hidden="true" className="size-4" />
                        تلاش دوباره
                    </button>
                </div>
            ) : calendar?.setupRequired ? (
                <div className="uac-state" role="status">
                    <CalendarRange aria-hidden="true" className="size-6" />
                    <p>ثبت تاریخچه فعالیت پس از به‌روزرسانی پایگاه داده فعال می‌شود.</p>
                </div>
            ) : (
                <>
                    <div className="uac-calendar-scroll" aria-label="تقویم روزهای فعالیت">
                        <div className="uac-calendar-grid" dir="ltr">
                            <div className="uac-weekday-labels" aria-hidden="true">
                                <span />
                                {weekdayLabels.map((label) => <span key={label}>{label.slice(0, 1)}</span>)}
                            </div>
                            <div className="uac-weeks">
                                {weeks.map((week, index) => (
                                    <div className="uac-week" key={week[0].date}>
                                        <span className="uac-month-label">{monthLabel(week, index, timezone)}</span>
                                        <div className="uac-week-days">
                                            {week.map((day) => (
                                                <button
                                                    key={day.date}
                                                    type="button"
                                                    className="uac-day"
                                                    data-level={day.level}
                                                    data-outside={!day.inRange ? 'true' : undefined}
                                                    data-selected={selectedDate === day.date ? 'true' : undefined}
                                                    disabled={!day.inRange || calendar?.setupRequired === true}
                                                    aria-pressed={selectedDate === day.date}
                                                    aria-label={day.inRange
                                                        ? persianDateLabel(day.date, timezone) + '، ' + numberFormatter.format(day.count) + ' فعالیت، شدت ' + activityIntensityLabel(day.level) + '، ' + (day.types.map((item) => eventLabel(item.key)).join('، ') || 'بدون فعالیت')
                                                        : 'خارج از بازه انتخاب‌شده'}
                                                    title={day.inRange
                                                        ? persianDateLabel(day.date, timezone) + ' · ' + numberFormatter.format(day.count) + ' فعالیت · شدت ' + activityIntensityLabel(day.level) + ' · ' + (day.types.map((item) => eventLabel(item.key)).join('، ') || 'بدون فعالیت')
                                                        : undefined}
                                                    onClick={() => setSelectedDate(day.date)}
                                                />
                                            ))}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>

                    <div className="uac-legend">
                        <span>کمتر</span>
                        {[0, 1, 2, 3, 4].map((level) => <span key={level} className="uac-legend-cell" data-level={level} />)}
                        <span>بیشتر</span>
                    </div>

                    {empty && (
                        <div className="uac-empty-note" role="status">
                            <Flame aria-hidden="true" className="size-5" />
                            هنوز فعالیت معناداری در این بازه ثبت نشده است. با انجام کارهای واقعی در لنیا، این تقویم به‌روزرسانی می‌شود.
                        </div>
                    )}
                </>
            )}

            {selectedDate && !calendar?.setupRequired && (
                <div className="uac-detail" aria-live="polite">
                    <div className="uac-detail-heading">
                        <div>
                            <span>جزئیات روز انتخاب‌شده</span>
                            <strong>{persianDateLabel(selectedDate, timezone)}</strong>
                        </div>
                        <button type="button" aria-label="بستن جزئیات روز" onClick={() => setSelectedDate(null)}>
                            <X aria-hidden="true" className="size-4" />
                        </button>
                    </div>
                    {detailsLoading ? (
                        <p className="uac-muted">در حال دریافت فعالیت‌های این روز…</p>
                    ) : detailsError ? (
                        <p className="uac-muted" role="alert">دریافت جزئیات این روز ممکن نشد.</p>
                    ) : details && details.events.length > 0 ? (
                        <ul className="uac-event-list">
                            {details.events.map((event, index) => (
                                <li key={event.type + '-' + event.occurredAt + '-' + index}>
                                    <span className="uac-event-dot" aria-hidden="true" />
                                    <span>{eventLabel(event.type)}</span>
                                    <time dateTime={event.occurredAt}>
                                        {new Intl.DateTimeFormat('fa-IR', { hour: '2-digit', minute: '2-digit', timeZone: event.timezone }).format(new Date(event.occurredAt))}
                                    </time>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="uac-muted">در این روز فعالیت ثبت‌شده‌ای وجود ندارد.</p>
                    )}
                </div>
            )}

            <div className="uac-footnote">
                <span><Check aria-hidden="true" className="size-3.5" /> فقط اقدامات واقعی و موفق</span>
                <span><Activity aria-hidden="true" className="size-3.5" /> بدون احتساب ورود و بازدید صفحه</span>
            </div>
        </section>
    );
}
