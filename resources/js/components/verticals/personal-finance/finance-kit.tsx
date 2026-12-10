import type { ReactNode } from 'react';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    CalendarDays,
    ChartNoAxesCombined,
    CircleHelp,
    Goal,
    LayoutDashboard,
    ListChecks,
    Repeat2,
    Wallet,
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

export const demoNotice =
    'داده‌ها و مبالغ این محیط کاملاً ساختگی‌اند. هیچ تراکنش، پرداخت، انتقال یا تغییری ذخیره نمی‌شود.';
export const navItems = [
    { href: '/personal-finance', label: 'نمای کلی', icon: LayoutDashboard },
    {
        href: '/personal-finance/accounts',
        label: 'حساب‌ها و دارایی‌ها',
        icon: Wallet,
    },
    {
        href: '/personal-finance/transactions',
        label: 'تراکنش‌ها',
        icon: ArrowLeftRight,
    },
    { href: '/personal-finance/budgets', label: 'بودجه‌بندی', icon: ListChecks },
    { href: '/personal-finance/goals', label: 'اهداف پس‌انداز', icon: Goal },
    {
        href: '/personal-finance/recurring',
        label: 'تکرارشونده‌ها',
        icon: Repeat2,
    },
    {
        href: '/personal-finance/calendar',
        label: 'تقویم مالی',
        icon: CalendarDays,
    },
    {
        href: '/personal-finance/reports',
        label: 'گزارش‌ها',
        icon: ChartNoAxesCombined,
    },
];

export function FinanceShell({
    title,
    subtitle,
    children,
    active = '/personal-finance',
    actions,
    live = false,
}: {
    title: string;
    subtitle: string;
    children: ReactNode;
    active?: string;
    actions?: ReactNode;
    live?: boolean;
}) {
    return (
        <>
            <Head title={title + ' | امور مالی شخصی لنیا'} />
            <main
                dir="rtl"
                className="mx-auto grid max-w-[1500px] gap-6 p-4 md:p-7 xl:grid-cols-[230px_minmax(0,1fr)]"
            >
                <aside className="space-y-4 xl:sticky xl:top-6 xl:h-fit">
                    <div className="flex items-center gap-3 rounded-2xl border bg-card p-4">
                        <div className="flex size-11 items-center justify-center rounded-xl bg-primary text-primary-foreground">
                            <Wallet className="size-5" />
                        </div>
                        <div>
                            <p className="font-bold">لنیا</p>
                            <p className="text-xs text-muted-foreground">
                                امور مالی شخصی
                            </p>
                        </div>
                    </div>
                    <nav
                        aria-label="ناوبری امور مالی شخصی"
                        className="grid grid-cols-2 gap-1 rounded-2xl border bg-card p-2 sm:grid-cols-4 xl:grid-cols-1"
                    >
                        {navItems.map((item) => {
                            const Icon = item.icon;
                            const selected = active === item.href;
                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    aria-current={selected ? 'page' : undefined}
                                    className={
                                        'flex min-h-11 items-center gap-2 rounded-xl px-3 py-2 text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ' +
                                        (selected
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground')
                                    }
                                >
                                    <Icon className="size-4 shrink-0" />
                                    <span>{item.label}</span>
                                </Link>
                            );
                        })}
                    </nav>
                    <div
                        className="hidden rounded-2xl border bg-muted/30 p-4 text-xs leading-6 text-muted-foreground xl:block"
                        role="note"
                    >
                        <div className="mb-2 flex items-center gap-2 font-medium text-foreground">
                            <CircleHelp className="size-4" />
                            {live ? 'اتصال به دفتر مالی' : 'محیط آزمایشی'}
                        </div>
                        {live
                            ? 'اطلاعات این بخش از دفتر مالی فضای شخصی دریافت می‌شود. مبالغ هر ارز جداگانه نمایش داده می‌شوند.'
                            : 'اعداد و رویدادهای این بخش نمونه‌اند و نماینده وضعیت مالی واقعی نیستند.'}
                    </div>
                </aside>
                <section className="min-w-0 space-y-6">
                    <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-2xl font-bold tracking-tight">
                                    {title}
                                </h1>
                                <Badge variant="outline">
                                    {live
                                        ? 'متصل به دفتر مالی'
                                        : 'نمونه نمایشی'}
                                </Badge>
                            </div>
                            <p className="mt-2 text-sm text-muted-foreground">
                                {subtitle}
                            </p>
                        </div>
                        {actions ? (
                            <div className="flex flex-wrap gap-2">
                                {actions}
                            </div>
                        ) : null}
                    </header>
                    {!live && (
                        <div
                            role="note"
                            className="rounded-xl border border-dashed bg-muted/30 px-4 py-3 text-sm leading-6 text-muted-foreground"
                        >
                            {demoNotice}
                        </div>
                    )}
                    {children}
                    <footer className="border-t pt-4 text-xs leading-6 text-muted-foreground">
                        {live
                            ? 'اطلاعات این صفحه از دفترکل و حساب‌های فضای شخصی شما خوانده می‌شود.'
                            : 'نسخه نمایشی Personal Finance · مبالغ بدون تعیین ارز · اتصال به هسته مالی هنوز انجام نشده است.'}
                    </footer>
                </section>
            </main>
        </>
    );
}

export function MetricCard({
    label,
    value,
    hint,
    icon,
    tone = 'default',
}: {
    label: string;
    value: string;
    hint: string;
    icon: ReactNode;
    tone?: 'default' | 'positive' | 'warning';
}) {
    return (
        <Card className="min-w-0">
            <CardContent className="flex items-start justify-between gap-3 p-4 sm:p-5">
                <div className="min-w-0">
                    <p className="text-sm text-muted-foreground">{label}</p>
                    <p className="mt-2 text-2xl font-bold break-words tabular-nums">
                        {value}
                    </p>
                    <p className="mt-1 text-xs leading-5 text-muted-foreground">
                        {hint}
                    </p>
                </div>
                <div
                    className={
                        'rounded-xl p-3 ' +
                        (tone === 'positive'
                            ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                            : tone === 'warning'
                              ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300'
                              : 'bg-primary/10 text-primary')
                    }
                >
                    {icon}
                </div>
            </CardContent>
        </Card>
    );
}

export function SectionCard({
    title,
    description,
    children,
    action,
}: {
    title: string;
    description?: string;
    children: ReactNode;
    action?: ReactNode;
}) {
    return (
        <Card className="min-w-0">
            <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3 space-y-0">
                <div>
                    <CardTitle className="text-base">{title}</CardTitle>
                    {description ? (
                        <CardDescription className="mt-1">
                            {description}
                        </CardDescription>
                    ) : null}
                </div>
                {action}
            </CardHeader>
            <CardContent>{children}</CardContent>
        </Card>
    );
}

export function SampleTable({
    headers,
    rows,
    empty = 'موردی برای نمایش وجود ندارد.',
}: {
    headers: string[];
    rows: ReactNode[][];
    empty?: string;
}) {
    return rows.length ? (
        <div
            className="overflow-x-auto rounded-xl border"
            role="region"
            aria-label="جدول داده‌های مالی"
            tabIndex={0}
        >
            <table className="w-full min-w-[650px] text-right text-sm">
                <thead className="bg-muted/60 text-muted-foreground">
                    <tr>
                        {headers.map((h) => (
                            <th
                                key={h}
                                scope="col"
                                className="px-4 py-3 font-medium"
                            >
                                {h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {rows.map((row, i) => (
                        <tr key={i} className="hover:bg-muted/30">
                            {row.map((cell, j) => (
                                <td key={j} className="px-4 py-3 align-middle">
                                    {cell}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    ) : (
        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
            {empty}
        </div>
    );
}

export function ProgressLine({
    value,
    color = 'bg-primary',
    label = 'پیشرفت',
}: {
    value: number;
    color?: string;
    label?: string;
}) {
    const bounded = Math.max(0, Math.min(100, value));
    return (
        <div
            className="h-2 overflow-hidden rounded-full bg-muted"
            role="progressbar"
            aria-label={label}
            aria-valuenow={bounded}
            aria-valuemin={0}
            aria-valuemax={100}
        >
            <div
                className={'h-full rounded-full ' + color}
                style={{ width: bounded + '%' }}
            />
        </div>
    );
}

export function CashflowChart() {
    const income = [38, 52, 45, 66, 58, 76, 68, 86, 74, 91, 82, 100];
    const expense = [28, 35, 42, 32, 48, 44, 53, 46, 60, 55, 63, 58];
    const points = (values: number[]) =>
        values.map((v, i) => i * 60 + ',' + (128 - v)).join(' ');
    return (
        <div className="space-y-3">
            <div className="flex flex-wrap gap-4 text-xs text-muted-foreground">
                <span className="flex items-center gap-2">
                    <i className="size-2 rounded-full bg-primary" /> درآمد نمونه
                </span>
                <span className="flex items-center gap-2">
                    <i className="size-2 rounded-full bg-amber-500" /> هزینه
                    نمونه
                </span>
            </div>
            <svg
                viewBox="0 0 660 140"
                role="img"
                aria-label="نمودار نمونه روند درآمد و هزینه در دوازده بازه"
                className="h-44 w-full overflow-visible"
            >
                {[25, 60, 95, 130].map((y) => (
                    <line
                        key={y}
                        x1="0"
                        x2="660"
                        y1={y}
                        y2={y}
                        stroke="currentColor"
                        opacity=".10"
                        strokeDasharray="4 5"
                    />
                ))}
                <polyline
                    points={points(income)}
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="3"
                    className="text-primary"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                />
                <polyline
                    points={points(expense)}
                    fill="none"
                    stroke="#d97706"
                    strokeWidth="3"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                />
            </svg>
            <div className="flex justify-between text-[11px] text-muted-foreground">
                <span>ابتدای دوره</span>
                <span>میانه دوره</span>
                <span>پایان دوره</span>
            </div>
        </div>
    );
}

export const sampleAccounts = [
    {
        id: 'AC-01',
        name: 'حساب روزمره',
        type: 'بانکی',
        balance: '۴۸٬۲۵۰٬۰۰۰',
        detail: 'حساب اصلی · نمونه',
    },
    {
        id: 'AC-02',
        name: 'کیف پول نقدی',
        type: 'نقدی',
        balance: '۳٬۸۰۰٬۰۰۰',
        detail: 'موجودی دستی · نمونه',
    },
    {
        id: 'AC-03',
        name: 'پس‌انداز',
        type: 'پس‌انداز',
        balance: '۲۶٬۰۰۰٬۰۰۰',
        detail: 'حساب هدف‌محور · نمونه',
    },
    {
        id: 'AC-04',
        name: 'کیف پول دیجیتال',
        type: 'کیف پول',
        balance: '۵٬۴۰۰٬۰۰۰',
        detail: 'ارائه‌دهنده فرضی · نمونه',
    },
];

export const sampleTransactions = [
    {
        id: 'TX-2048',
        title: 'حقوق ماهانه',
        category: 'درآمد شغلی',
        account: 'حساب روزمره',
        date: 'امروز · ۰۹:۲۰',
        amount: '۳۵٬۰۰۰٬۰۰۰',
        type: 'درآمد',
    },
    {
        id: 'TX-2047',
        title: 'خرید مواد غذایی',
        category: 'خوراک',
        account: 'حساب روزمره',
        date: 'امروز · ۰۸:۱۰',
        amount: '۱٬۲۸۰٬۰۰۰',
        type: 'هزینه',
    },
    {
        id: 'TX-2046',
        title: 'اشتراک اینترنت',
        category: 'قبوض و خدمات',
        account: 'کیف پول نقدی',
        date: 'دیروز · ۱۹:۴۰',
        amount: '۶۵۰٬۰۰۰',
        type: 'هزینه',
    },
    {
        id: 'TX-2045',
        title: 'واریز به پس‌انداز',
        category: 'انتقال داخلی',
        account: 'حساب روزمره',
        date: 'دیروز · ۱۶:۰۰',
        amount: '۲٬۰۰۰٬۰۰۰',
        type: 'انتقال',
    },
    {
        id: 'TX-2044',
        title: 'بازپرداخت',
        category: 'سایر درآمدها',
        account: 'کیف پول دیجیتال',
        date: '۲ روز پیش',
        amount: '۴۲۰٬۰۰۰',
        type: 'درآمد',
    },
];

export function TypeBadge({ type }: { type: string }) {
    const variant =
        type === 'درآمد'
            ? 'secondary'
            : type === 'هزینه'
              ? 'destructive'
              : 'outline';
    const Icon =
        type === 'درآمد'
            ? ArrowDownLeft
            : type === 'هزینه'
              ? ArrowUpRight
              : ArrowLeftRight;
    return (
        <Badge variant={variant} className="gap-1">
            <Icon className="size-3" />
            {type}
        </Badge>
    );
}

export function DisabledAction({ children }: { children: ReactNode }) {
    return (
        <Button disabled title="پس از اتصال هسته مالی فعال می‌شود">
            {children}
        </Button>
    );
}
