import { router, usePage } from '@inertiajs/react';
import {
    Activity,
    CalendarDays,
    CalendarRange,
    Check,
    Flame,
    RefreshCw,
    X,
} from 'lucide-react';
import {
    useEffect,
    useMemo,
    useState,
    type KeyboardEvent as ReactKeyboardEvent,
} from 'react';

import '../../css/user-activity-calendar.css';
import {
    formatLocaleDate,
    localeDirection,
    normalizeLocale,
    translate,
    type LenyaLocale,
} from '@/lib/locale';
import { getActivityCalendarKeyboardTarget } from '@/lib/activity-calendar-keyboard';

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

function localeTag(locale: LenyaLocale): string {
    switch (locale) {
        case 'fa':
            return 'fa-IR';
        case 'zh':
            return 'zh-CN';
        case 'fr':
            return 'fr-FR';
        case 'ru':
            return 'ru-RU';
        default:
            return 'en-GB';
    }
}
const activityEventTypes: readonly string[] = [
    'workspace.updated',
    'workspace.archived',
    'workspace.restored',
    'workspace.organization.updated',
    'workspace.role.created',
    'workspace.role.deleted',
    'workspace.member.added',
    'workspace.member.updated',
    'workspace.member.reactivated',
    'workspace.member.removed',
    'workspace.invitation.created',
    'workspace.invitation.accepted',
    'workspace.invitation.revoked',
    'workspace.branch.created',
    'workspace.branch.updated',
    'workspace.branch.deleted',
    'financial.transaction.recorded',
    'financial.transaction.reversed',
    'financial.account.created',
    'financial.account.updated',
    'financial.budget.created',
    'financial.saving_goal.created',
    'payroll.employee.created',
    'payroll.contract.created',
    'payroll.run.approved',
    'tax_invoice.profile.saved',
    'restaurant.order.created',
    'restaurant.order.status_changed',
    'restaurant.reservation.created',
    'gaming.session.started',
    'gaming.session.ended',
    'manufacturing.production_order.created',
    'manufacturing.production_order.status_changed',
    'projects.project.created',
    'projects.progress.submitted',
    'projects.valuation.created',
];
function eventLabel(key: string, locale: LenyaLocale): string {
    if (activityEventTypes.includes(key))
        return translate(locale, 'activity.event.' + key);
    if (
        key.startsWith('financial.') ||
        key.startsWith('payroll.') ||
        key.startsWith('tax_invoice.')
    )
        return translate(locale, 'activity.category.finance');
    if (key.startsWith('workspace.') || key.startsWith('branch.'))
        return translate(locale, 'activity.category.workspace');
    if (key.startsWith('restaurant.'))
        return translate(locale, 'activity.category.restaurant');
    if (key.startsWith('gaming.'))
        return translate(locale, 'activity.category.gaming');
    if (key.startsWith('manufacturing.'))
        return translate(locale, 'activity.category.manufacturing');
    if (key.startsWith('projects.'))
        return translate(locale, 'activity.category.projects');
    return translate(locale, 'activity.category.general');
}
function weekdayLabels(locale: LenyaLocale): string[] {
    const order =
        locale === 'fa' ? [6, 0, 1, 2, 3, 4, 5] : [1, 2, 3, 4, 5, 6, 0];
    const fmt = new Intl.DateTimeFormat(localeTag(locale), {
        weekday: 'narrow',
        timeZone: 'UTC',
    });
    return order.map((d) =>
        fmt.format(new Date(Date.UTC(2024, 0, 7 + d, 12, 0, 0))),
    );
}
function calendarDateLabel(
    date: string,
    locale: LenyaLocale,
    timezone: string,
): string {
    return formatLocaleDate(date, locale, timezone);
}
function calendarMonthKey(date: string, locale: LenyaLocale): string {
    const [y, m, d] = date.split('-').map(Number),
        tag =
            localeTag(locale) +
            (locale === 'fa' ? '-u-ca-persian' : '-u-ca-gregory');
    return new Intl.DateTimeFormat(tag, {
        year: 'numeric',
        month: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(y, m - 1, d, 12, 0, 0)));
}
function calendarMonthLabel(date: string, locale: LenyaLocale): string {
    const [y, m, d] = date.split('-').map(Number),
        tag =
            localeTag(locale) +
            (locale === 'fa' ? '-u-ca-persian' : '-u-ca-gregory');
    return new Intl.DateTimeFormat(tag, {
        month: 'short',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(y, m - 1, d, 12, 0, 0)));
}
function isoDateInTimezone(timezone: string): string {
    const parts = new Intl.DateTimeFormat('en', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date());
    const part = (type: string) =>
        parts.find((item) => item.type === type)?.value ?? '';
    return part('year') + '-' + part('month') + '-' + part('day');
}

function shiftIsoDate(date: string, days: number): string {
    const [year, month, day] = date.split('-').map(Number);
    const value = new Date(Date.UTC(year, month - 1, day + days, 12, 0, 0));
    return [
        value.getUTCFullYear(),
        String(value.getUTCMonth() + 1).padStart(2, '0'),
        String(value.getUTCDate()).padStart(2, '0'),
    ].join('-');
}

function weekdayRow(date: string, locale: LenyaLocale): number {
    const [y, m, d] = date.split('-').map(Number),
        w = new Date(Date.UTC(y, m - 1, d, 12, 0, 0)).getUTCDay();
    return locale === 'fa' ? (w + 1) % 7 : (w + 6) % 7;
}

function calendarThresholds(
    byDate: Map<string, ActivityDay>,
): [number, number, number] {
    const activeCounts = Array.from(byDate.values())
        .map((day) => day.count)
        .filter((count) => count > 0)
        .sort((left, right) => left - right);
    const quartile = (position: number) =>
        activeCounts[Math.floor((activeCounts.length - 1) * position)] ?? 0;

    return [quartile(0.25), quartile(0.5), quartile(0.75)];
}

function calendarLevel(
    count: number,
    thresholds: [number, number, number],
): number {
    if (count < 1) return 0;
    if (count <= thresholds[0]) return 1;
    if (count <= thresholds[1]) return 2;
    if (count <= thresholds[2]) return 3;
    return 4;
}

function activityIntensityLabel(level: number, locale: LenyaLocale): string {
    const keys = [
        'activity.intensity.none',
        'activity.intensity.low',
        'activity.intensity.medium',
        'activity.intensity.high',
        'activity.intensity.veryHigh',
    ];
    return translate(locale, keys[level] ?? keys[0]);
}

function buildWeeks(
    from: string,
    to: string,
    byDate: Map<string, ActivityDay>,
    locale: LenyaLocale,
) {
    const start = shiftIsoDate(from, -weekdayRow(from, locale));
    const end = shiftIsoDate(to, 6 - weekdayRow(to, locale));
    const thresholds = calendarThresholds(byDate);
    const weeks: Array<
        Array<{
            date: string;
            inRange: boolean;
            count: number;
            level: number;
            types: ActivityTypeCount[];
        }>
    > = [];

    for (
        let weekStart = start;
        weekStart <= end;
        weekStart = shiftIsoDate(weekStart, 7)
    ) {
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

function monthLabel(
    week: Array<{ date: string }>,
    index: number,
    locale: LenyaLocale,
): string {
    const first = week.find(
        (d) =>
            calendarMonthKey(d.date, locale) !==
            calendarMonthKey(shiftIsoDate(d.date, -1), locale),
    );
    if (first) return calendarMonthLabel(first.date, locale);
    return index === 0 ? calendarMonthLabel(week[0].date, locale) : '';
}

function useActivityTimezone(initialTimezone: string): {
    timezone: string;
    ready: boolean;
} {
    const [timezone, setTimezone] = useState(initialTimezone || 'UTC');
    const [ready, setReady] = useState(false);

    useEffect(() => {
        let browserTimezone = initialTimezone || 'UTC';
        try {
            browserTimezone =
                Intl.DateTimeFormat().resolvedOptions().timeZone ||
                browserTimezone;
        } catch {
            // Keep the server-provided IANA timezone when Intl is unavailable.
        }

        if (browserTimezone === timezone) {
            setReady(true);
            return;
        }

        setTimezone(browserTimezone);
        router.patch(
            '/dashboard/activity/timezone',
            { timezone: browserTimezone },
            {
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
            },
        );
        // The preference is synchronized once per server-provided timezone value.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [initialTimezone]);

    return { timezone, ready };
}

export default function UserActivityCalendar({
    initialTimezone,
}: {
    initialTimezone: string;
}) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const numberFormatter = new Intl.NumberFormat(localeTag(locale));
    const percentFormatter = new Intl.NumberFormat(localeTag(locale), {
        style: 'percent',
        maximumFractionDigits: 0,
    });
    const weekdays = weekdayLabels(locale);
    const { timezone, ready } = useActivityTimezone(initialTimezone);
    const [range, setRange] = useState<CalendarRange>(365);
    const [calendar, setCalendar] = useState<CalendarResponse | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(false);
    const [retry, setRetry] = useState(0);
    const [selectedDate, setSelectedDate] = useState<string | null>(null);
    const [focusedDate, setFocusedDate] = useState<string | null>(null);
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
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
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
                if (
                    cause instanceof DOMException &&
                    cause.name === 'AbortError'
                )
                    return;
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

        fetch(
            '/dashboard/activity/day?date=' + encodeURIComponent(selectedDate),
            {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: controller.signal,
            },
        )
            .then(async (response) => {
                if (!response.ok)
                    throw new Error('activity_day_request_failed');
                return (await response.json()) as DayDetails;
            })
            .then(setDetails)
            .catch((cause: unknown) => {
                if (
                    cause instanceof DOMException &&
                    cause.name === 'AbortError'
                )
                    return;
                setDetailsError(true);
            })
            .finally(() => {
                if (!controller.signal.aborted) setDetailsLoading(false);
            });

        return () => controller.abort();
    }, [ready, selectedDate]);

    const byDate = useMemo(
        () =>
            new Map(
                (calendar?.days ?? []).map((day) => [day.date, day] as const),
            ),
        [calendar?.days],
    );
    const weeks = useMemo(
        () => buildWeeks(dates.from, dates.to, byDate, locale),
        [dates.from, dates.to, byDate, locale],
    );
    const calendarTabStopDate =
        focusedDate !== null &&
        focusedDate >= dates.from &&
        focusedDate <= dates.to
            ? focusedDate
            : selectedDate !== null &&
                selectedDate >= dates.from &&
                selectedDate <= dates.to
              ? selectedDate
              : dates.to;

    const handleCalendarDayKeyDown = (
        event: ReactKeyboardEvent<HTMLButtonElement>,
        dayDate: string,
    ) => {
        if (event.altKey || event.ctrlKey || event.metaKey) return;

        const targetDate = getActivityCalendarKeyboardTarget(
            dayDate,
            event.key,
            locale,
            dates.from,
            dates.to,
        );
        if (targetDate === null) return;

        event.preventDefault();
        if (targetDate === dayDate) return;

        setFocusedDate(targetDate);
        document.getElementById(`uac-day-${targetDate}`)?.focus();
    };
    const summary = calendar?.summary;
    const empty =
        !loading &&
        !error &&
        !calendar?.setupRequired &&
        (summary?.totalActivities ?? 0) === 0;

    return (
        <section
            dir={direction}
            className="uac-card"
            aria-labelledby="uac-title"
            aria-busy={loading || !ready}
            data-dashboard-reveal
        >
            <div className="uac-heading">
                <div className="min-w-0">
                    <div className="uac-kicker">
                        <Activity aria-hidden="true" className="size-4" />
                        {translate(locale, 'activity.title')}
                    </div>
                    <h2 id="uac-title">
                        {translate(locale, 'activity.heading')}
                    </h2>
                    <p>{translate(locale, 'activity.description')}</p>
                </div>
                <div className="uac-heading-mark" aria-hidden="true">
                    <CalendarDays className="size-6" />
                </div>
            </div>

            <div
                className="uac-stats"
                role="group"
                aria-label={translate(locale, 'activity.stats.aria')}
            >
                <div className="uac-stat">
                    <span>
                        {translate(locale, 'activity.stats.activeDays')}
                    </span>
                    <strong>
                        {numberFormatter.format(summary?.activeDays ?? 0)}
                    </strong>
                </div>
                <div className="uac-stat">
                    <span>
                        {translate(locale, 'activity.stats.totalActivities')}
                    </span>
                    <strong>
                        {numberFormatter.format(summary?.totalActivities ?? 0)}
                    </strong>
                </div>
                <div className="uac-stat">
                    <span>
                        {translate(locale, 'activity.stats.currentStreak')}
                    </span>
                    <strong>
                        {numberFormatter.format(summary?.currentStreak ?? 0)}{' '}
                        <small>{translate(locale, 'activity.unit.days')}</small>
                    </strong>
                </div>
                <div className="uac-stat">
                    <span>
                        {translate(locale, 'activity.stats.longestStreak')}
                    </span>
                    <strong>
                        {numberFormatter.format(summary?.longestStreak ?? 0)}{' '}
                        <small>{translate(locale, 'activity.unit.days')}</small>
                    </strong>
                </div>
                <div className="uac-stat">
                    <span>
                        {translate(locale, 'activity.stats.currentMonth')}
                    </span>
                    <strong>
                        {numberFormatter.format(
                            summary?.currentMonthActivities ?? 0,
                        )}
                    </strong>
                </div>
                <div className="uac-stat">
                    <span>
                        {translate(locale, 'activity.stats.activePercentage')}
                    </span>
                    <strong>
                        {percentFormatter.format(
                            (summary?.activeDayPercentage ?? 0) / 100,
                        )}
                    </strong>
                </div>
            </div>

            <div className="uac-toolbar">
                <div>
                    <h3>{translate(locale, 'activity.calendar.title')}</h3>
                    <p>
                        {translate(locale, 'activity.calendar.totalCount', {
                            count: numberFormatter.format(
                                summary?.totalActivities ?? 0,
                            ),
                            range: numberFormatter.format(range),
                        })}
                    </p>
                </div>
                <div
                    className="uac-range-picker"
                    role="group"
                    aria-label={translate(
                        locale,
                        'activity.calendar.range.aria',
                    )}
                >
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
                            {translate(
                                locale,
                                value === 30
                                    ? 'activity.calendar.range.30'
                                    : value === 90
                                      ? 'activity.calendar.range.90'
                                      : 'activity.calendar.range.365',
                            )}
                        </button>
                    ))}
                </div>
            </div>

            {loading && !calendar ? (
                <div
                    className="uac-skeleton"
                    aria-label={translate(locale, 'activity.calendar.loading')}
                >
                    <span />
                    <span />
                    <span />
                    <span />
                    <span />
                </div>
            ) : error ? (
                <div className="uac-state uac-state--error" role="alert">
                    <p>{translate(locale, 'activity.calendar.error')}</p>
                    <button
                        type="button"
                        onClick={() => setRetry((value) => value + 1)}
                    >
                        <RefreshCw aria-hidden="true" className="size-4" />
                        {translate(locale, 'activity.calendar.retry')}
                    </button>
                </div>
            ) : calendar?.setupRequired ? (
                <div className="uac-state" role="status">
                    <CalendarRange aria-hidden="true" className="size-6" />
                    <p>
                        {translate(locale, 'activity.calendar.setupRequired')}
                    </p>
                </div>
            ) : (
                <>
                    <div
                        className="uac-calendar-scroll"
                        role="group"
                        aria-label={translate(locale, 'activity.calendar.aria')}
                        aria-describedby="uac-calendar-keyboard-help"
                    >
                        <span
                            id="uac-calendar-keyboard-help"
                            className="sr-only"
                        >
                            {translate(
                                locale,
                                'activity.calendar.keyboardInstructions',
                            )}
                        </span>
                        <div className="uac-calendar-grid" dir="ltr">
                            <div
                                className="uac-weekday-labels"
                                aria-hidden="true"
                            >
                                <span />
                                {weekdays.map((label, index) => (
                                    <span key={index}>{label}</span>
                                ))}
                            </div>
                            <div className="uac-weeks">
                                {weeks.map((week, index) => (
                                    <div
                                        className="uac-week"
                                        key={week[0].date}
                                    >
                                        <span className="uac-month-label">
                                            {monthLabel(week, index, locale)}
                                        </span>
                                        <div className="uac-week-days">
                                            {week.map((day) => (
                                                <button
                                                    key={day.date}
                                                    id={`uac-day-${day.date}`}
                                                    type="button"
                                                    className="uac-day"
                                                    tabIndex={
                                                        day.inRange &&
                                                        calendar?.setupRequired !==
                                                            true &&
                                                        calendarTabStopDate ===
                                                            day.date
                                                            ? 0
                                                            : -1
                                                    }
                                                    aria-keyshortcuts="ArrowLeft ArrowRight ArrowUp ArrowDown Home End"
                                                    onFocus={() =>
                                                        setFocusedDate(day.date)
                                                    }
                                                    onKeyDown={(event) =>
                                                        handleCalendarDayKeyDown(
                                                            event,
                                                            day.date,
                                                        )
                                                    }
                                                    data-level={day.level}
                                                    data-outside={
                                                        !day.inRange
                                                            ? 'true'
                                                            : undefined
                                                    }
                                                    data-selected={
                                                        selectedDate ===
                                                        day.date
                                                            ? 'true'
                                                            : undefined
                                                    }
                                                    disabled={
                                                        !day.inRange ||
                                                        calendar?.setupRequired ===
                                                            true
                                                    }
                                                    aria-pressed={
                                                        selectedDate ===
                                                        day.date
                                                    }
                                                    aria-label={
                                                        day.inRange
                                                            ? translate(
                                                                  locale,
                                                                  'activity.calendar.dayDescription',
                                                                  {
                                                                      date: calendarDateLabel(
                                                                          day.date,
                                                                          locale,
                                                                          timezone,
                                                                      ),
                                                                      count: numberFormatter.format(
                                                                          day.count,
                                                                      ),
                                                                      level: activityIntensityLabel(
                                                                          day.level,
                                                                          locale,
                                                                      ),
                                                                      types:
                                                                          day.types
                                                                              .map(
                                                                                  (
                                                                                      item,
                                                                                  ) =>
                                                                                      eventLabel(
                                                                                          item.key,
                                                                                          locale,
                                                                                      ),
                                                                              )
                                                                              .join(
                                                                                  ', ',
                                                                              ) ||
                                                                          translate(
                                                                              locale,
                                                                              'activity.calendar.noActivity',
                                                                          ),
                                                                  },
                                                              )
                                                            : translate(
                                                                  locale,
                                                                  'activity.calendar.outsideRange',
                                                              )
                                                    }
                                                    title={
                                                        day.inRange
                                                            ? translate(
                                                                  locale,
                                                                  'activity.calendar.dayDescription',
                                                                  {
                                                                      date: calendarDateLabel(
                                                                          day.date,
                                                                          locale,
                                                                          timezone,
                                                                      ),
                                                                      count: numberFormatter.format(
                                                                          day.count,
                                                                      ),
                                                                      level: activityIntensityLabel(
                                                                          day.level,
                                                                          locale,
                                                                      ),
                                                                      types:
                                                                          day.types
                                                                              .map(
                                                                                  (
                                                                                      item,
                                                                                  ) =>
                                                                                      eventLabel(
                                                                                          item.key,
                                                                                          locale,
                                                                                      ),
                                                                              )
                                                                              .join(
                                                                                  ', ',
                                                                              ) ||
                                                                          translate(
                                                                              locale,
                                                                              'activity.calendar.noActivity',
                                                                          ),
                                                                  },
                                                              )
                                                            : undefined
                                                    }
                                                    onClick={() => {
                                                        setFocusedDate(
                                                            day.date,
                                                        );
                                                        setSelectedDate(
                                                            day.date,
                                                        );
                                                    }}
                                                />
                                            ))}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>

                    <div className="uac-legend">
                        <span>{translate(locale, 'activity.legend.less')}</span>
                        {[0, 1, 2, 3, 4].map((level) => (
                            <span
                                key={level}
                                className="uac-legend-cell"
                                data-level={level}
                            />
                        ))}
                        <span>{translate(locale, 'activity.legend.more')}</span>
                    </div>

                    {empty && (
                        <div className="uac-empty-note" role="status">
                            <Flame aria-hidden="true" className="size-5" />
                            {translate(locale, 'activity.empty')}
                        </div>
                    )}
                </>
            )}

            {selectedDate && !calendar?.setupRequired && (
                <div className="uac-detail" aria-live="polite">
                    <div className="uac-detail-heading">
                        <div>
                            <span>
                                {translate(locale, 'activity.details.title')}
                            </span>
                            <strong>
                                {calendarDateLabel(
                                    selectedDate,
                                    locale,
                                    timezone,
                                )}
                            </strong>
                        </div>
                        <button
                            type="button"
                            aria-label={translate(
                                locale,
                                'activity.details.close',
                            )}
                            onClick={() => setSelectedDate(null)}
                        >
                            <X aria-hidden="true" className="size-4" />
                        </button>
                    </div>
                    {detailsLoading ? (
                        <p className="uac-muted">
                            {translate(locale, 'activity.details.loading')}
                        </p>
                    ) : detailsError ? (
                        <p className="uac-muted" role="alert">
                            {translate(locale, 'activity.details.error')}
                        </p>
                    ) : details && details.events.length > 0 ? (
                        <ul className="uac-event-list">
                            {details.events.map((event, index) => (
                                <li
                                    key={
                                        event.type +
                                        '-' +
                                        event.occurredAt +
                                        '-' +
                                        index
                                    }
                                >
                                    <span
                                        className="uac-event-dot"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        {eventLabel(event.type, locale)}
                                    </span>
                                    <time dateTime={event.occurredAt}>
                                        {new Intl.DateTimeFormat(
                                            localeTag(locale),
                                            {
                                                hour: '2-digit',
                                                minute: '2-digit',
                                                timeZone: event.timezone,
                                            },
                                        ).format(new Date(event.occurredAt))}
                                    </time>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="uac-muted">
                            {translate(locale, 'activity.details.none')}
                        </p>
                    )}
                </div>
            )}

            <div className="uac-footnote">
                <span>
                    <Check aria-hidden="true" className="size-3.5" />{' '}
                    {translate(locale, 'activity.footnote.validActions')}
                </span>
                <span>
                    <Activity aria-hidden="true" className="size-3.5" />{' '}
                    {translate(locale, 'activity.footnote.excludesViews')}
                </span>
            </div>
        </section>
    );
}
