import { useState, type FormEvent } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
    BarChart3,
    CalendarRange,
    ChartNoAxesCombined,
    Coins,
    Package,
    Search,
    Clock3,
    Gamepad2,
    History,
    Monitor,
} from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { VerticalHomeLink } from '@/components/verticals/vertical-home-link';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatCurrencyAmount } from '@/lib/finance';
import { formatPersianDateTime } from '@/lib/persian-calendar';

export type ReportMetric = { label: string; value: string; hint: string };
export type ReportRow = { name: string; quantity: string };
export type ReportTrend = { label: string; count: number };
export type ReportTotal = { currency: string; amount: string; count: number };
export type OperationalReportProps = {
    title: string;
    subtitle: string;
    contextualTour?: 'store' | 'restaurant' | 'gaming' | 'hospitality';
    workspace: { id: number; name: string };
    branch: { id: number; name: string } | null;
    filters: { from: string; to: string; session_limit?: string };
    gamingSessionHistory?: {
        id: number;
        stationName: string;
        startedAt: string;
        endedAt: string;
        durationSeconds: number | null;
        chargeAmount: string | null;
        currency: string | null;
    }[];
    sessionHistoryCount?: number;
    stationEvents?: {
        id: number;
        stationId: number;
        stationName: string;
        fromStatus: string | null;
        toStatus: string;
        reason: string | null;
        actorName: string | null;
        occurredAt: string;
    }[];
    sessionEvents?: {
        id: number;
        sessionId: number;
        fromStatus: string | null;
        toStatus: string;
        reason: string | null;
        actorName: string | null;
        occurredAt: string;
    }[];
    verticalHomeUrl?: string;
    verticalHomeLabel?: string;
    reportUrl: string;
    canViewFinancials: boolean;
    errors?: Record<string, string>;
    financialNote?: string;
    metrics: ReportMetric[];
    financialTotals: ReportTotal[];
    trend: ReportTrend[];
    breakdown: ReportRow[];
    breakdownTitle: string;
    details?: ReportRow[];
    detailsTitle?: string;
};

export function OperationalReportsPage(props: OperationalReportProps) {
    const [from, setFrom] = useState(props.filters.from);
    const [to, setTo] = useState(props.filters.to);
    const [announcement, setAnnouncement] = useState('');
    const maximum = Math.max(1, ...props.trend.map((item) => item.count));
    const sessionLimit = props.filters.session_limit ?? '5';
    const sessionHistory = props.gamingSessionHistory ?? [];
    const sessionHistoryCount = props.sessionHistoryCount ?? 0;
    const stationEvents = props.stationEvents ?? [];
    const sessionEvents = props.sessionEvents ?? [];
    const reportTourTarget = (
        step: 'overview' | 'filters' | 'results',
    ): string | undefined =>
        props.contextualTour
            ? props.contextualTour + '-reports-' + step
            : undefined;
    const displayTimezone =
        Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
    const formatEventDateTime = (value: string) =>
        formatPersianDateTime(value, displayTimezone);

    const changeSessionLimit = (nextLimit: string) => {
        router.get(
            props.reportUrl,
            {
                from: from || undefined,
                to: to || undefined,
                session_limit: nextLimit,
            },
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
                onSuccess: () =>
                    setAnnouncement(
                        nextLimit === 'all'
                            ? 'تمام نشست‌های تکمیل‌شده بارگذاری شدند.'
                            : '۱۰ نشست قبلی بارگذاری شد.',
                    ),
                onError: () =>
                    setAnnouncement('بارگذاری تاریخچه نشست‌ها انجام نشد.'),
            },
        );
    };

    const formatSessionDuration = (seconds: number | null) => {
        if (seconds === null) return 'مدت ثبت نشده';
        const totalMinutes = Math.floor(Math.max(0, seconds) / 60);
        const hours = Math.floor(totalMinutes / 60);
        const minutes = totalMinutes % 60;
        return hours > 0
            ? hours + ' ساعت و ' + minutes + ' دقیقه'
            : totalMinutes + ' دقیقه';
    };

    const sessionStatusLabel = (status: string | null) =>
        status === 'active'
            ? 'فعال'
            : status === 'completed'
              ? 'پایان‌یافته'
              : (status ?? '—');

    const stationStatusLabel = (status: string | null) =>
        status === null
            ? 'ایجاد'
            : ((
                  {
                      available: 'آماده',
                      busy: 'مشغول',
                      needs_review: 'نیازمند بررسی',
                      out_of_service: 'خارج از سرویس',
                  } as Record<string, string>
              )[status] ?? status);

    const submitFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            props.reportUrl,
            {
                from: from || undefined,
                to: to || undefined,
                session_limit: sessionLimit,
            },
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
                onSuccess: () => setAnnouncement('بازه گزارش به‌روزرسانی شد.'),
                onError: (errors) =>
                    setAnnouncement(
                        errors.from ??
                            errors.to ??
                            'بارگذاری گزارش با خطا روبه‌رو شد.',
                    ),
            },
        );
    };

    return (
        <>
            <Head title={props.title + ' | لنیا'} />
            <main
                dir="rtl"
                className="workspace-command-page workspace-command-page--reports mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <p className="sr-only" aria-live="polite" aria-atomic="true">
                    {announcement}
                </p>
                <header
                    className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"
                    data-lenya-tour-target={reportTourTarget('overview')}
                >
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-bold">
                                {props.title}
                            </h1>
                            <Badge variant="outline">
                                متصل به داده‌های عملیاتی
                            </Badge>
                            {props.branch && (
                                <Badge variant="secondary">
                                    {props.branch.name}
                                </Badge>
                            )}
                        </div>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {props.subtitle} · {props.workspace.name}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            asChild
                        >
                            <Link href="/dashboard">خانه Lenya</Link>
                        </Button>
                        {props.verticalHomeUrl && props.verticalHomeLabel && (
                            <VerticalHomeLink
                                href={props.verticalHomeUrl}
                                label={props.verticalHomeLabel}
                            />
                        )}
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <ChartNoAxesCombined className="size-5" />
                            <span>گزارش بر اساس سوابق ثبت‌شده</span>
                        </div>
                    </div>
                </header>

                <Card data-lenya-tour-target={reportTourTarget('filters')}>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <CalendarRange className="size-4" /> بازه گزارش
                        </CardTitle>
                        <CardDescription>
                            فیلتر تاریخ روی داده‌های ذخیره‌شده اعمال می‌شود.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div role="group" aria-label="انتخاب بازه گزارش">
                            <form
                                onSubmit={submitFilters}
                                className="grid gap-3 sm:grid-cols-[1fr_1fr_auto_auto] sm:items-end"
                            >
                                <label className="grid gap-1.5 text-sm">
                                    از تاریخ
                                    <PersianDateInput
                                        type="date"
                                        value={from}
                                        max={to || undefined}
                                        aria-invalid={Boolean(
                                            props.errors?.from,
                                        )}
                                        aria-describedby={
                                            props.errors?.from
                                                ? 'report-from-error'
                                                : undefined
                                        }
                                        onChange={(event) =>
                                            setFrom(event.target.value)
                                        }
                                    />
                                    {props.errors?.from ? (
                                        <span
                                            id="report-from-error"
                                            role="alert"
                                            className="text-xs text-destructive"
                                        >
                                            {props.errors.from}
                                        </span>
                                    ) : null}
                                </label>
                                <label className="grid gap-1.5 text-sm">
                                    تا تاریخ
                                    <PersianDateInput
                                        type="date"
                                        value={to}
                                        min={from || undefined}
                                        aria-invalid={Boolean(props.errors?.to)}
                                        aria-describedby={
                                            props.errors?.to
                                                ? 'report-to-error'
                                                : undefined
                                        }
                                        onChange={(event) =>
                                            setTo(event.target.value)
                                        }
                                    />
                                    {props.errors?.to ? (
                                        <span
                                            id="report-to-error"
                                            role="alert"
                                            className="text-xs text-destructive"
                                        >
                                            {props.errors.to}
                                        </span>
                                    ) : null}
                                </label>
                                <Button type="submit">
                                    <Search className="size-4" /> اعمال بازه
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => {
                                        setFrom('');
                                        setTo('');
                                        router.get(
                                            props.reportUrl,
                                            {},
                                            {
                                                preserveScroll: true,
                                                preserveState: false,
                                                replace: true,
                                                onSuccess: () =>
                                                    setAnnouncement(
                                                        'فیلتر تاریخ حذف شد.',
                                                    ),
                                                onError: () =>
                                                    setAnnouncement(
                                                        'حذف فیلتر تاریخ انجام نشد.',
                                                    ),
                                            },
                                        );
                                    }}
                                >
                                    حذف فیلتر
                                </Button>
                            </form>
                        </div>
                    </CardContent>
                </Card>

                <section
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                    aria-label="شاخص‌های گزارش"
                >
                    {props.metrics.map((metric) => (
                        <Card key={metric.label} className="min-w-0">
                            <CardContent className="p-4">
                                <p className="text-sm text-muted-foreground">
                                    {metric.label}
                                </p>
                                <p className="mt-2 text-2xl font-bold break-words tabular-nums">
                                    {metric.value}
                                </p>
                                <p className="mt-1 text-xs leading-5 text-muted-foreground">
                                    {metric.hint}
                                </p>
                            </CardContent>
                        </Card>
                    ))}
                </section>

                {props.gamingSessionHistory !== undefined && (
                    <section
                        className="grid min-w-0 gap-4 xl:grid-cols-[1.35fr_1fr]"
                        aria-label="تاریخچه عملیات گیم‌نت"
                    >
                        <Card className="min-w-0">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Gamepad2 className="size-4" />
                                    تاریخچه نشست‌ها
                                </CardTitle>
                                <CardDescription>
                                    نشست‌های پایان‌یافته بر اساس جدیدترین زمان
                                    اتمام مرتب شده‌اند.
                                    {sessionHistoryCount > 0
                                        ? ' ' +
                                          sessionHistoryCount +
                                          ' نشست در این بازه ثبت شده است.'
                                        : ''}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {sessionHistory.length ? (
                                    <ol className="space-y-2">
                                        {sessionHistory.map(
                                            (session, index) => (
                                                <li
                                                    key={session.id}
                                                    className="rounded-xl border p-3"
                                                >
                                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                                        <div className="min-w-0">
                                                            <p className="font-semibold">
                                                                {
                                                                    session.stationName
                                                                }
                                                            </p>
                                                            <p className="mt-1 text-xs text-muted-foreground">
                                                                نشست #
                                                                {session.id}
                                                                {index === 0
                                                                    ? ' · آخرین نشست'
                                                                    : ''}
                                                            </p>
                                                        </div>
                                                        <Badge variant="secondary">
                                                            پایان‌یافته
                                                        </Badge>
                                                    </div>
                                                    <div className="mt-3 grid gap-2 text-xs text-muted-foreground sm:grid-cols-2">
                                                        <p className="flex items-center gap-2">
                                                            <Clock3 className="size-3.5 shrink-0" />
                                                            پایان:
                                                            <span className="font-medium text-foreground">
                                                                {formatEventDateTime(
                                                                    session.endedAt,
                                                                )}
                                                            </span>
                                                        </p>
                                                        <p className="flex items-center gap-2">
                                                            <History className="size-3.5 shrink-0" />
                                                            مدت:
                                                            <span className="font-medium text-foreground">
                                                                {formatSessionDuration(
                                                                    session.durationSeconds,
                                                                )}
                                                            </span>
                                                        </p>
                                                    </div>
                                                    {props.canViewFinancials &&
                                                        session.chargeAmount !==
                                                            null &&
                                                        session.currency !==
                                                            null && (
                                                            <p className="mt-2 text-sm font-semibold tabular-nums">
                                                                مبلغ ثبت‌شده:{' '}
                                                                {formatCurrencyAmount(
                                                                    session.chargeAmount,
                                                                    session.currency,
                                                                )}
                                                            </p>
                                                        )}
                                                </li>
                                            ),
                                        )}
                                    </ol>
                                ) : (
                                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                                        نشست تکمیل‌شده‌ای در این بازه وجود ندارد.
                                    </p>
                                )}

                                {sessionHistoryCount >
                                    sessionHistory.length && (
                                    <div className="flex flex-wrap items-center gap-2 border-t pt-3">
                                        {sessionLimit !== 'all' && (
                                            <>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        changeSessionLimit(
                                                            String(
                                                                Math.min(
                                                                    10000,
                                                                    (Number(
                                                                        sessionLimit,
                                                                    ) || 5) +
                                                                        10,
                                                                ),
                                                            ),
                                                        )
                                                    }
                                                >
                                                    ۱۰ نشست قبلی
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        changeSessionLimit(
                                                            'all',
                                                        )
                                                    }
                                                >
                                                    تمام نشست‌ها
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                )}
                                {sessionLimit === 'all' &&
                                    sessionHistoryCount > 5 && (
                                        <div className="border-t pt-3">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    changeSessionLimit('5')
                                                }
                                            >
                                                نمایش ۵ نشست اخیر
                                            </Button>
                                        </div>
                                    )}

                                {sessionEvents.length > 0 && (
                                    <details className="rounded-xl border px-3 py-2">
                                        <summary className="cursor-pointer list-inside text-sm font-medium">
                                            رویدادهای تغییر وضعیت نشست‌ها
                                            <span className="mr-2 text-xs font-normal text-muted-foreground">
                                                {sessionEvents.length} رویداد
                                                اخیر
                                            </span>
                                        </summary>
                                        <div className="mt-3 max-h-64 space-y-2 overflow-y-auto pe-1">
                                            {sessionEvents.map((event) => (
                                                <div
                                                    key={event.id}
                                                    className="rounded-lg bg-muted/40 p-3 text-xs"
                                                >
                                                    <p className="font-medium">
                                                        نشست #{event.sessionId}{' '}
                                                        ·{' '}
                                                        {sessionStatusLabel(
                                                            event.fromStatus,
                                                        )}{' '}
                                                        ←{' '}
                                                        {sessionStatusLabel(
                                                            event.toStatus,
                                                        )}
                                                    </p>
                                                    <p className="mt-1 text-muted-foreground">
                                                        {formatEventDateTime(
                                                            event.occurredAt,
                                                        )}
                                                        {' · '}
                                                        {event.actorName ??
                                                            'کاربر'}
                                                    </p>
                                                    {event.reason && (
                                                        <p className="mt-1 text-muted-foreground">
                                                            دلیل: {event.reason}
                                                        </p>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    </details>
                                )}
                            </CardContent>
                        </Card>

                        <Card className="min-w-0">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Monitor className="size-4" />
                                    تاریخچه ایستگاه‌ها
                                </CardTitle>
                                <CardDescription>
                                    آخرین تغییر وضعیت‌های ثبت‌شده در این شعبه
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {stationEvents.length ? (
                                    <div className="max-h-[28rem] space-y-2 overflow-y-auto pe-1">
                                        {stationEvents.map((event) => (
                                            <div
                                                key={event.id}
                                                className="rounded-lg border p-3 text-sm"
                                            >
                                                <p className="font-medium">
                                                    {event.stationName} ·{' '}
                                                    {stationStatusLabel(
                                                        event.fromStatus,
                                                    )}{' '}
                                                    ←{' '}
                                                    {stationStatusLabel(
                                                        event.toStatus,
                                                    )}
                                                </p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {formatEventDateTime(
                                                        event.occurredAt,
                                                    )}
                                                    {' · '}
                                                    {event.actorName ?? 'کاربر'}
                                                </p>
                                                {event.reason && (
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        دلیل: {event.reason}
                                                    </p>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                                        تغییری برای ایستگاه‌های این شعبه ثبت نشده
                                        است.
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    </section>
                )}

                {props.canViewFinancials && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Coins className="size-4" /> مبالغ مالی ثبت‌شده
                            </CardTitle>
                            <CardDescription>
                                {props.financialNote ??
                                    'مبالغ به تفکیک ارز نمایش داده می‌شوند و با یکدیگر جمع نشده‌اند.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {props.financialTotals.length ? (
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                    {props.financialTotals.map((total) => (
                                        <div
                                            key={total.currency}
                                            className="rounded-xl border p-4"
                                        >
                                            <p className="text-xs text-muted-foreground">
                                                {total.currency} · {total.count}{' '}
                                                سند
                                            </p>
                                            <p className="mt-2 text-xl font-bold break-words tabular-nums">
                                                {formatCurrencyAmount(
                                                    total.amount,
                                                    total.currency,
                                                )}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                                    در این بازه سند مالی ثبت‌شده‌ای وجود ندارد.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                )}

                <section
                    className="grid min-w-0 gap-4 xl:grid-cols-[1.4fr_1fr]"
                    data-lenya-tour-target={reportTourTarget('results')}
                >
                    <Card className="min-w-0">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <BarChart3 className="size-4" /> روند فعالیت
                            </CardTitle>
                            <CardDescription>
                                تعداد اسناد یا عملیات ثبت‌شده در هر روز
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {props.trend.length ? (
                                <div className="space-y-3">
                                    {props.trend.map((item) => (
                                        <div
                                            key={item.label}
                                            className="grid grid-cols-[90px_minmax(0,1fr)_42px] items-center gap-3 text-sm"
                                        >
                                            <span
                                                className="text-muted-foreground"
                                                dir="ltr"
                                            >
                                                {item.label}
                                            </span>
                                            <div className="h-3 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className="h-full rounded-full bg-primary/75"
                                                    style={{
                                                        width:
                                                            (item.count /
                                                                maximum) *
                                                                100 +
                                                            '%',
                                                    }}
                                                />
                                            </div>
                                            <span className="text-left font-medium tabular-nums">
                                                {item.count}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                                    در بازه انتخاب‌شده داده‌ای برای نمودار وجود
                                    ندارد.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="min-w-0">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Package className="size-4" />{' '}
                                {props.breakdownTitle}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {props.breakdown.length ? (
                                <div className="space-y-3">
                                    {props.breakdown.map((item) => (
                                        <div
                                            key={item.name}
                                            className="flex items-center justify-between gap-3 border-b pb-2 last:border-0"
                                        >
                                            <span className="min-w-0 truncate text-sm">
                                                {item.name}
                                            </span>
                                            <Badge
                                                variant="secondary"
                                                className="shrink-0 tabular-nums"
                                            >
                                                {item.quantity}
                                            </Badge>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                                    رکوردی برای نمایش وجود ندارد.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </section>

                {props.detailsTitle && props.details && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                {props.detailsTitle}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {props.details.length ? (
                                <div
                                    role="region"
                                    aria-label="جدول جزئیات گزارش؛ پیمایش افقی"
                                    tabIndex={0}
                                    className="overflow-x-auto rounded-xl border"
                                >
                                    <table className="w-full min-w-[420px] text-right text-sm">
                                        <thead className="bg-muted/60 text-muted-foreground">
                                            <tr>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    عنوان
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-medium"
                                                >
                                                    تعداد
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {props.details.map((item) => (
                                                <tr key={item.name}>
                                                    <td className="px-4 py-3">
                                                        {item.name}
                                                    </td>
                                                    <td className="px-4 py-3 tabular-nums">
                                                        {item.quantity}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            ) : (
                                <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                                    داده‌ای برای نمایش وجود ندارد.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                )}
            </main>
        </>
    );
}
