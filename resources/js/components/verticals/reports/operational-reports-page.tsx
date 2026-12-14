import { useState, type FormEvent } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
    BarChart3,
    CalendarRange,
    ChartNoAxesCombined,
    Coins,
    Package,
    Search,
} from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatCurrencyAmount } from '@/lib/finance';

export type ReportMetric = { label: string; value: string; hint: string };
export type ReportRow = { name: string; quantity: string };
export type ReportTrend = { label: string; count: number };
export type ReportTotal = { currency: string; amount: string; count: number };
export type OperationalReportProps = {
    title: string;
    subtitle: string;
    workspace: { id: number; name: string };
    branch: { id: number; name: string } | null;
    filters: { from: string; to: string };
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

    const submitFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            props.reportUrl,
            { from: from || undefined, to: to || undefined },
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
            <main dir="rtl" className="workspace-command-page workspace-command-page--reports mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <p className="sr-only" aria-live="polite" aria-atomic="true">
                    {announcement}
                </p>
                <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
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
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <ChartNoAxesCombined className="size-5" />
                            <span>گزارش بر اساس سوابق ثبت‌شده</span>
                        </div>
                    </div>
                </header>

                <Card>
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

                <section className="grid min-w-0 gap-4 xl:grid-cols-[1.4fr_1fr]">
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
                                <div className="overflow-x-auto rounded-xl border">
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
