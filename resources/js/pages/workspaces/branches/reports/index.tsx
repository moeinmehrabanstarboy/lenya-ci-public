import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    BarChart3,
    Boxes,
    Building2,
    ClipboardList,
    Filter,
    Gamepad2,
    Receipt,
    Users,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { Label } from '@/components/ui/label';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';

type CurrencyTotal = {
    currency: string;
    count?: number;
    amount?: string;
    income?: string;
    expense?: string;
    net?: string;
};

type BranchMetrics = {
    activeStaffAssignments: number;
    uniqueStaff: number;
    inventoryMovements: number;
    salesCount: number;
    sales: CurrencyTotal[];
    purchaseOrders: number;
    purchaseStatuses: Record<string, number>;
    restaurantOrders: number;
    restaurantStatuses: Record<string, number>;
    gamingSessions: number;
    gamingDurationSeconds: number;
    gamingStatuses: Record<string, number>;
    cashShifts: Record<string, number> | null;
    outgoingTransfers: number;
    outgoingTransferStatuses: Record<string, number>;
    incomingTransfers: number;
    incomingTransferStatuses: Record<string, number>;
    financial: CurrencyTotal[] | null;
};

type Branch = {
    id: number;
    name: string;
    code: string;
    status: 'active' | 'inactive';
    is_main: boolean;
    metrics: BranchMetrics;
};

type Page<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Summary = {
    totalBranches: number;
    activeBranches: number;
    inactiveBranches: number;
    activeStaff: number;
    salesCount: number;
    purchaseOrders: number;
    restaurantOrders: number;
    gamingSessions: number;
    inventoryMovements: number;
    incomingTransfers: number;
    outgoingTransfers: number;
    salesByCurrency: CurrencyTotal[] | null;
    financialByCurrency: CurrencyTotal[] | null;
    transfers: {
        total: number;
        completed: number;
        inProgress: number;
        rejected: number;
        cancelled: number;
    };
};

type Props = {
    workspace: { id: number; name: string };
    organization: { id: number; name: string };
    locale?: string;
    branches: Page<Branch>;
    availableBranches: {
        id: number;
        name: string;
        code: string;
        status: string;
    }[];
    summary: Summary;
    canViewFinancials: boolean;
    canManageStaff: boolean;
    filters: {
        from: string;
        to: string;
        branchIds: number[];
        search: string;
        status: 'all' | 'active' | 'inactive';
        perPage: number;
    };
};

const number = (value: number, locale = 'fa') =>
    value.toLocaleString(locale === 'fa' ? 'fa-IR' : locale);
const amount = (value: string, currency: string) => value + ' ' + currency;

function Metric({
    label,
    value,
    icon,
    locale,
}: {
    label: string;
    value: string | number;
    icon: ReactNode;
    locale: string;
}) {
    return (
        <article className="rounded-xl border bg-card p-4">
            <div className="flex items-center justify-between gap-3">
                <p className="text-sm text-muted-foreground">{label}</p>
                <span className="text-muted-foreground">{icon}</span>
            </div>
            <p className="mt-3 text-2xl font-bold tabular-nums">
                {typeof value === 'number' ? number(value, locale) : value}
            </p>
        </article>
    );
}

export default function OrganizationBranchReport({
    workspace,
    organization,
    branches,
    availableBranches,
    summary,
    canViewFinancials,
    canManageStaff,
    filters,
    locale: localePreference,
}: Props) {
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const formatNumber = (value: number) => formatNumber(value, locale);
    const form = useForm({
        from: filters.from,
        to: filters.to,
        branch_ids: filters.branchIds.map(String),
        search: filters.search,
        status: filters.status,
        per_page: String(filters.perPage),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.get('/workspaces/' + workspace.id + '/branch-reports', {
            preserveScroll: true,
            preserveState: true,
        });
    }

    function clearFilters() {
        form.setData({
            from: '',
            to: '',
            branch_ids: [],
            search: '',
            status: 'all',
            per_page: '15',
        });
        router.get(
            '/workspaces/' + workspace.id + '/branch-reports',
            {},
            {
                preserveScroll: true,
            },
        );
    }

    return (
        <>
            <Head
                title={
                    translate(locale, 'branch.report.pageTitle') +
                    ' · ' +
                    organization.name
                }
            />
            <div
                dir={direction}
                className="workspace-branch-reports-page mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <header className="workspace-branch-reports-header space-y-3">
                    <Link
                        href={'/workspaces/' + workspace.id + '/branches'}
                        className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowRight aria-hidden="true" className="size-4" />
                        {translate(locale, 'branch.report.back')}
                    </Link>
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p className="text-sm text-muted-foreground">
                                {workspace.name}
                            </p>
                            <h1 className="text-2xl font-bold">
                                {translate(locale, 'branch.report.heading')}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'branch.report.description',
                                    { organization: organization.name },
                                )}
                            </p>
                        </div>
                        <Button type="button" variant="outline" asChild>
                            <Link
                                href={
                                    '/workspaces/' + workspace.id + '/branches'
                                }
                            >
                                <Building2
                                    aria-hidden="true"
                                    className="ml-2 size-4"
                                />
                                مدیریت شعب
                            </Link>
                        </Button>
                    </div>
                </header>

                <BusinessTaskSection
                    className="branch-report-filters-card"
                    title={translate(locale, 'branch.report.filterTitle')}
                    description={translate(
                        locale,
                        'branch.report.filterDescription',
                    )}
                >
                    <div className="mb-4 flex items-center gap-2">
                        <Filter
                            aria-hidden="true"
                            className="size-4 text-muted-foreground"
                        />
                    </div>
                    <form
                        onSubmit={submit}
                        className="grid gap-4 md:grid-cols-2 xl:grid-cols-6"
                    >
                        <div className="space-y-2">
                            <Label htmlFor="branch-report-from">
                                {translate(locale, 'branch.report.fromDate')}
                            </Label>
                            {locale === 'fa' ? (
                                <PersianDateInput
                                    id="branch-report-from"
                                    type="date"
                                    value={form.data.from}
                                    onChange={(event) =>
                                        form.setData('from', event.target.value)
                                    }
                                />
                            ) : (
                                <Input
                                    id="branch-report-from"
                                    type="date"
                                    value={form.data.from}
                                    onChange={(event) =>
                                        form.setData('from', event.target.value)
                                    }
                                />
                            )}
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="branch-report-to">
                                {translate(locale, 'branch.report.toDate')}
                            </Label>
                            {locale === 'fa' ? (
                                <PersianDateInput
                                    id="branch-report-to"
                                    type="date"
                                    value={form.data.to}
                                    onChange={(event) =>
                                        form.setData('to', event.target.value)
                                    }
                                />
                            ) : (
                                <Input
                                    id="branch-report-to"
                                    type="date"
                                    value={form.data.to}
                                    onChange={(event) =>
                                        form.setData('to', event.target.value)
                                    }
                                />
                            )}
                        </div>
                        <div className="space-y-2 xl:col-span-2">
                            <Label htmlFor="branch-report-branches">
                                {translate(locale, 'branch.report.branches')}
                            </Label>
                            <select
                                id="branch-report-branches"
                                multiple
                                value={form.data.branch_ids}
                                onChange={(event) =>
                                    form.setData(
                                        'branch_ids',
                                        Array.from(
                                            event.target.selectedOptions,
                                            (option) => option.value,
                                        ),
                                    )
                                }
                                className="min-h-10 w-full rounded-md border bg-background px-3 py-2 text-sm"
                                aria-describedby="branch-report-branches-help"
                            >
                                {availableBranches.map((branch) => (
                                    <option key={branch.id} value={branch.id}>
                                        {branch.name} ({branch.code})
                                    </option>
                                ))}
                            </select>
                            <p
                                id="branch-report-branches-help"
                                className="text-xs text-muted-foreground"
                            >
                                {translate(locale, 'branch.report.branchHelp')}
                            </p>
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="branch-report-search">
                                {translate(locale, 'branch.report.search')}
                            </Label>
                            <Input
                                id="branch-report-search"
                                value={form.data.search}
                                onChange={(event) =>
                                    form.setData('search', event.target.value)
                                }
                                placeholder={translate(
                                    locale,
                                    'branch.report.searchPlaceholder',
                                )}
                            />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="branch-report-status">
                                {translate(locale, 'branch.report.status')}
                            </Label>
                            <select
                                id="branch-report-status"
                                value={form.data.status}
                                onChange={(event) =>
                                    form.setData(
                                        'status',
                                        event.target
                                            .value as typeof form.data.status,
                                    )
                                }
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="all">
                                    {translate(locale, 'branch.report.all')}
                                </option>
                                <option value="active">
                                    {translate(locale, 'branch.report.active')}
                                </option>
                                <option value="inactive">
                                    {translate(
                                        locale,
                                        'branch.report.inactive',
                                    )}
                                </option>
                            </select>
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="branch-report-per-page">
                                {translate(locale, 'branch.report.pageSize')}
                            </Label>
                            <select
                                id="branch-report-per-page"
                                value={form.data.per_page}
                                onChange={(event) =>
                                    form.setData('per_page', event.target.value)
                                }
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="15">{formatNumber(15)}</option>
                                <option value="30">{formatNumber(30)}</option>
                                <option value="50">{formatNumber(50)}</option>
                            </select>
                        </div>
                        <div className="flex items-end gap-2 xl:col-span-2">
                            <Button type="submit" disabled={form.processing}>
                                {translate(locale, 'branch.report.apply')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.processing}
                                onClick={clearFilters}
                            >
                                {translate(locale, 'branch.report.clear')}
                            </Button>
                        </div>
                    </form>
                </BusinessTaskSection>

                <section className="workspace-branch-reports-section space-y-3">
                    <h2 className="font-semibold">
                        خلاصه سازمان در محدوده انتخاب‌شده
                    </h2>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <Metric
                            locale={locale}
                            label="کل شعب"
                            value={summary.totalBranches}
                            icon={<Building2 className="size-4" />}
                        />
                        <Metric
                            locale={locale}
                            label="شعب فعال"
                            value={summary.activeBranches}
                            icon={<Building2 className="size-4" />}
                        />
                        <Metric
                            locale={locale}
                            label="شعب غیرفعال"
                            value={summary.inactiveBranches}
                            icon={<Building2 className="size-4" />}
                        />
                        <Metric
                            locale={locale}
                            label="کارکنان یکتا"
                            value={summary.activeStaff}
                            icon={<Users className="size-4" />}
                        />
                        <Metric
                            locale={locale}
                            label="سفارش‌های فروش ثبت‌شده"
                            value={summary.salesCount}
                            icon={<Receipt className="size-4" />}
                        />
                        <Metric
                            locale={locale}
                            label="سفارش‌های خرید"
                            value={summary.purchaseOrders}
                            icon={<ClipboardList className="size-4" />}
                        />
                        <Metric
                            locale={locale}
                            label="سفارش‌های رستوران"
                            value={summary.restaurantOrders}
                            icon={<ClipboardList className="size-4" />}
                        />
                        <Metric
                            locale={locale}
                            label="نشست‌های گیم‌نت"
                            value={summary.gamingSessions}
                            icon={<Gamepad2 className="size-4" />}
                        />
                        <Metric
                            locale={locale}
                            label="گردش‌های انبار"
                            value={summary.inventoryMovements}
                            icon={<Boxes className="size-4" />}
                        />
                        <Metric
                            locale={locale}
                            label="انتقال‌های خروجی"
                            value={summary.outgoingTransfers}
                            icon={<BarChart3 className="size-4" />}
                        />
                        <Metric
                            locale={locale}
                            label="انتقال‌های ورودی"
                            value={summary.incomingTransfers}
                            icon={<BarChart3 className="size-4" />}
                        />
                        <Metric
                            locale={locale}
                            label="انتقال‌های تکمیل‌شده"
                            value={summary.transfers.completed}
                            icon={<BarChart3 className="size-4" />}
                        />
                    </div>

                    <div className="rounded-xl border bg-card p-4">
                        <h3 className="font-semibold">وضعیت گردش انتقال‌ها</h3>
                        <div className="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-5">
                            <div>
                                <p className="text-muted-foreground">کل</p>
                                <p className="mt-1 font-semibold tabular-nums">
                                    {formatNumber(summary.transfers.total)}
                                </p>
                            </div>
                            <div>
                                <p className="text-muted-foreground">
                                    در جریان
                                </p>
                                <p className="mt-1 font-semibold tabular-nums">
                                    {formatNumber(summary.transfers.inProgress)}
                                </p>
                            </div>
                            <div>
                                <p className="text-muted-foreground">
                                    تکمیل‌شده
                                </p>
                                <p className="mt-1 font-semibold tabular-nums">
                                    {formatNumber(summary.transfers.completed)}
                                </p>
                            </div>
                            <div>
                                <p className="text-muted-foreground">ردشده</p>
                                <p className="mt-1 font-semibold tabular-nums">
                                    {formatNumber(summary.transfers.rejected)}
                                </p>
                            </div>
                            <div>
                                <p className="text-muted-foreground">لغوشده</p>
                                <p className="mt-1 font-semibold tabular-nums">
                                    {formatNumber(summary.transfers.cancelled)}
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                {canViewFinancials && (
                    <section className="workspace-branch-reports-grid grid gap-4 xl:grid-cols-2">
                        <div className="rounded-xl border bg-card p-4">
                            <h2 className="font-semibold">
                                مبلغ ناخالص اسناد فروش به تفکیک ارز
                            </h2>
                            {!summary.salesByCurrency?.length ? (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    سند فروش نهایی‌شده‌ای برای این فیلتر وجود
                                    ندارد.
                                </p>
                            ) : (
                                <div className="mt-3 space-y-3">
                                    {summary.salesByCurrency.map((item) => (
                                        <div
                                            key={item.currency}
                                            className="flex items-center justify-between gap-4 border-b pb-3 last:border-0 last:pb-0"
                                        >
                                            <div>
                                                <p className="font-medium">
                                                    {item.currency}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {formatNumber(
                                                        item.count ?? 0,
                                                    )}{' '}
                                                    سند ثبت‌شده
                                                </p>
                                            </div>
                                            <p className="font-semibold tabular-nums">
                                                {amount(
                                                    item.amount ?? '0',
                                                    item.currency,
                                                )}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                        <div className="rounded-xl border bg-card p-4">
                            <h2 className="font-semibold">
                                دفترکل به تفکیک ارز
                            </h2>
                            {!summary.financialByCurrency?.length ? (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    ثبت مالی شعبه‌ای برای این فیلتر وجود ندارد.
                                </p>
                            ) : (
                                <div className="mt-3 space-y-3">
                                    {summary.financialByCurrency.map((item) => (
                                        <div
                                            key={item.currency}
                                            className="border-b pb-3 last:border-0 last:pb-0"
                                        >
                                            <p className="font-semibold">
                                                {item.currency}
                                            </p>
                                            <dl className="mt-2 grid grid-cols-3 gap-2 text-sm">
                                                <div>
                                                    <dt className="text-xs text-muted-foreground">
                                                        درآمد
                                                    </dt>
                                                    <dd className="mt-1 tabular-nums">
                                                        {item.income}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs text-muted-foreground">
                                                        هزینه
                                                    </dt>
                                                    <dd className="mt-1 tabular-nums">
                                                        {item.expense}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-xs text-muted-foreground">
                                                        خالص
                                                    </dt>
                                                    <dd className="mt-1 font-semibold tabular-nums">
                                                        {item.net}
                                                    </dd>
                                                </div>
                                            </dl>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </section>
                )}

                <section className="workspace-branch-reports-section space-y-3">
                    <div className="flex items-end justify-between gap-3">
                        <div>
                            <h2 className="font-semibold">مقایسه عملکرد شعب</h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                نمایش {formatNumber(branches.from ?? 0)} تا{' '}
                                {formatNumber(branches.to ?? 0)} از{' '}
                                {formatNumber(branches.total)} شعبه مجاز
                            </p>
                        </div>
                    </div>
                    {branches.data.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-8 text-center">
                            <BarChart3 className="mx-auto size-8 text-muted-foreground" />
                            <p className="mt-3 font-medium">
                                شعبه‌ای برای نمایش پیدا نشد.
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                فیلترها یا محدوده دسترسی را بررسی کنید.
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-3">
                            {branches.data.map((branch) => (
                                <article
                                    key={branch.id}
                                    className="space-y-4 rounded-xl border bg-card p-4 sm:p-5"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="font-semibold">
                                                    {branch.name}
                                                </h3>
                                                {branch.is_main && (
                                                    <span className="rounded-full bg-primary/10 px-2 py-1 text-xs text-primary">
                                                        شعبه اصلی
                                                    </span>
                                                )}
                                                <span className="rounded-full bg-muted px-2 py-1 text-xs text-muted-foreground">
                                                    {branch.status === 'active'
                                                        ? 'فعال'
                                                        : 'غیرفعال'}
                                                </span>
                                            </div>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                کد شعبه: {branch.code}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {canManageStaff && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    asChild
                                                >
                                                    <Link
                                                        href={
                                                            '/branches/' +
                                                            branch.id +
                                                            '/members'
                                                        }
                                                    >
                                                        کارکنان شعبه
                                                    </Link>
                                                </Button>
                                            )}
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                asChild
                                            >
                                                <Link
                                                    href={
                                                        '/branches/' +
                                                        branch.id +
                                                        '/transfers'
                                                    }
                                                >
                                                    انتقال‌ها
                                                </Link>
                                            </Button>
                                        </div>
                                    </div>

                                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                کارکنان فعال
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatNumber(
                                                    branch.metrics.uniqueStaff,
                                                )}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                عضویت فعال:{' '}
                                                {formatNumber(
                                                    branch.metrics
                                                        .activeStaffAssignments,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                فروش ناخالص (پیش از مرجوعی)
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatNumber(
                                                    branch.metrics.salesCount,
                                                )}
                                            </p>
                                            {canViewFinancials &&
                                                branch.metrics.sales.map(
                                                    (item) => (
                                                        <p
                                                            key={item.currency}
                                                            className="mt-1 text-xs tabular-nums"
                                                        >
                                                            {amount(
                                                                item.amount ??
                                                                    '0',
                                                                item.currency,
                                                            )}
                                                        </p>
                                                    ),
                                                )}
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                سفارش خرید
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatNumber(
                                                    branch.metrics
                                                        .purchaseOrders,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                سفارش رستوران
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatNumber(
                                                    branch.metrics
                                                        .restaurantOrders,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                نشست گیم‌نت
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatNumber(
                                                    branch.metrics
                                                        .gamingSessions,
                                                )}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                مدت ثبت‌شده:{' '}
                                                {formatNumber(
                                                    branch.metrics
                                                        .gamingDurationSeconds,
                                                )}{' '}
                                                ثانیه
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                گردش انبار
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatNumber(
                                                    branch.metrics
                                                        .inventoryMovements,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                انتقال خروجی
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatNumber(
                                                    branch.metrics
                                                        .outgoingTransfers,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                انتقال ورودی
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatNumber(
                                                    branch.metrics
                                                        .incomingTransfers,
                                                )}
                                            </p>
                                        </div>
                                    </div>

                                    {canViewFinancials &&
                                        branch.metrics.financial &&
                                        branch.metrics.financial.length > 0 && (
                                            <div className="rounded-lg border p-3">
                                                <h4 className="text-sm font-semibold">
                                                    دفترکل شعبه به تفکیک ارز
                                                </h4>
                                                <div className="mt-2 grid gap-2 sm:grid-cols-2">
                                                    {branch.metrics.financial.map(
                                                        (item) => (
                                                            <div
                                                                key={
                                                                    item.currency
                                                                }
                                                                className="rounded-md bg-muted/30 p-3 text-sm"
                                                            >
                                                                <p className="font-medium">
                                                                    {
                                                                        item.currency
                                                                    }
                                                                </p>
                                                                <p className="mt-1 text-xs text-muted-foreground">
                                                                    درآمد:{' '}
                                                                    {amount(
                                                                        item.income ??
                                                                            '0',
                                                                        item.currency,
                                                                    )}
                                                                </p>
                                                                <p className="text-xs text-muted-foreground">
                                                                    هزینه:{' '}
                                                                    {amount(
                                                                        item.expense ??
                                                                            '0',
                                                                        item.currency,
                                                                    )}
                                                                </p>
                                                                <p className="mt-1 font-semibold">
                                                                    خالص:{' '}
                                                                    {amount(
                                                                        item.net ??
                                                                            '0',
                                                                        item.currency,
                                                                    )}
                                                                </p>
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                </article>
                            ))}
                        </div>
                    )}

                    {branches.last_page > 1 && (
                        <div className="flex items-center justify-between border-t pt-4">
                            <p className="text-sm text-muted-foreground">
                                صفحه {formatNumber(branches.current_page)} از{' '}
                                {formatNumber(branches.last_page)}
                            </p>
                            <div className="flex gap-2">
                                {branches.prev_page_url && (
                                    <Link
                                        href={branches.prev_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm"
                                    >
                                        صفحه قبل
                                    </Link>
                                )}
                                {branches.next_page_url && (
                                    <Link
                                        href={branches.next_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm"
                                    >
                                        صفحه بعد
                                    </Link>
                                )}
                            </div>
                        </div>
                    )}
                </section>

                <p className="text-xs text-muted-foreground">
                    مبالغ فقط برای نقش‌های دارای مجوز مالی نمایش داده می‌شوند؛
                    ارزهای متفاوت جدا نگه داشته شده‌اند. مبلغ اسناد فروش، ناخالص
                    و پیش از مرجوعی است؛ مانده خالص مالی از دفترکل محاسبه می‌شود.
                    سفارش‌های خرید به‌صورت تعداد و وضعیت گزارش می‌شوند و مقدار آن‌ها
                    به‌عنوان هزینه قطعی تلقی نشده است.
                </p>
            </div>
        </>
    );
}
