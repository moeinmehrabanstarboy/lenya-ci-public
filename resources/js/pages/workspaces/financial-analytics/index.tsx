import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatPersianDate } from '@/lib/persian-calendar';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { PageContextHeader } from '@/components/page-context-header';

type AccountRow = {
    id: number;
    code: string;
    name: string;
    type: string;
    currency: string;
    debit: string;
    credit: string;
    balance: string;
};
type Aging = {
    id: number;
    number: string;
    currency: string;
    remaining: string;
    dueDate: string;
    daysOverdue: number;
};

type CashFlowRow = {
    date: string;
    currency: string;
    incoming: string;
    outgoing: string;
    net: string;
    projectedBankBalance: string | null;
    sourceCount: number;
    documentCount: number;
    chequeCount: number;
    overdueCount: number;
    sources: { type: string; number: string; amount: string }[];
};

type CashFlowForecast = {
    asOf: string;
    horizonDays: number;
    rows: CashFlowRow[];
    currencyTotals: {
        currency: string;
        openingBankBalance: string | null;
        incoming: string;
        outgoing: string;
        net: string;
        projectedBankBalance: string | null;
        sourceCount: number;
    }[];
    issues: {
        type: string;
        documentNumber: string;
        message: string;
        currency: string;
    }[];
    counts: {
        payables: number;
        receivables: number;
        cheques: number;
        includedPayables: number;
        includedReceivables: number;
        includedCheques: number;
        unlinkedCheques: number;
        truncated: boolean;
    };
    calendarConfigured: boolean;
    datePolicy: string;
    currencyPolicy: string;
    coveragePolicy: string;
};
type Props = {
    workspace: { id: number; name: string };
    policy: {
        currency: string;
        timezone: string;
        currencyPrecision: number;
        roundingMode: string;
    };
    filters: { from: string; to: string };
    trialBalance: AccountRow[];
    profitLoss: {
        accounts: AccountRow[];
        income: string;
        expense: string;
        net: string;
        byCurrency: {
            currency: string;
            income: string;
            expense: string;
            net: string;
        }[];
        comparison: null | {
            from: string;
            to: string;
            periodDays: number;
            byCurrency: {
                currency: string;
                previousIncome: string;
                currentIncome: string;
                incomeChange: string;
                previousExpense: string;
                currentExpense: string;
                expenseChange: string;
                previousNet: string;
                currentNet: string;
                netChange: string;
            }[];
        };
    };
    balanceSheet: {
        assets: string;
        liabilities: string;
        equity: string;
        currentEarnings: string;
        liabilitiesAndEquity: string;
        byCurrency: {
            currency: string;
            assets: string;
            liabilities: string;
            equity: string;
            currentEarnings: string;
            liabilitiesAndEquity: string;
        }[];
    };
    payablesAging: Aging[];
    receivablesAging: Aging[];
    bankBalances: {
        accountId: number;
        name: string;
        currency: string;
        balance: string;
    }[];
    cashFlowForecast: CashFlowForecast;
};

export default function FinancialAnalyticsPage() {
    const props = usePage().props as unknown as Props;
    const form = useForm({ from: props.filters.from, to: props.filters.to });
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.get('/workspaces/' + props.workspace.id + '/financial-analytics', {
            preserveScroll: true,
            preserveState: true,
        });
    }
    const money = (value: string, currency = props.policy.currency) =>
        value + ' ' + currency;
    return (
        <>
            <Head title={'تحلیل مالی ـ ' + props.workspace.name} />
            <div
                dir="rtl"
                className="financial-command-page financial-command-page--analytics mx-auto max-w-7xl space-y-5 px-4 pt-3 pb-4 md:px-8 md:pt-5 md:pb-8"
            >
                <PageContextHeader
                    title="گزارش‌های تحلیلی مالی"
                    description={
                        props.workspace.name +
                        ' · منطقه زمانی ' +
                        props.policy.timezone +
                        ' · ارز مبنا ' +
                        props.policy.currency
                    }
                    backHref={'/workspaces/' + props.workspace.id + '/ledger'}
                    backLabel="بازگشت به دفترکل"
                    actions={
                        <Link
                            href={
                                '/workspaces/' +
                                props.workspace.id +
                                '/exchange-rates'
                            }
                            className="inline-flex min-h-10 items-center rounded-xl border px-3 text-sm font-semibold text-primary transition hover:bg-muted"
                        >
                            مدیریت نرخ‌های تبدیل ارز
                        </Link>
                    }
                />
                <BusinessTaskSection
                    className="financial-analytics-filter-card"
                    title="فیلتر گزارش‌های تحلیلی"
                    description="بازه زمانی تحلیل مالی را انتخاب کنید."
                >
                    <form
                        onSubmit={submit}
                        className="flex flex-wrap items-end gap-3"
                    >
                        <label className="space-y-1 text-sm">
                            از تاریخ
                            <PersianDateInput
                                type="date"
                                className="block h-11 rounded-md border bg-background px-3"
                                value={form.data.from}
                                onChange={(e) =>
                                    form.setData('from', e.target.value)
                                }
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            تا تاریخ
                            <PersianDateInput
                                type="date"
                                className="block h-11 rounded-md border bg-background px-3"
                                value={form.data.to}
                                onChange={(e) =>
                                    form.setData('to', e.target.value)
                                }
                            />
                        </label>
                        <button
                            disabled={form.processing}
                            className="h-11 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground"
                        >
                            اعمال بازه
                        </button>
                    </form>
                </BusinessTaskSection>
                <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            درآمد دوره · ارز مبنا
                        </p>
                        <p className="mt-1 text-xl font-semibold tabular-nums">
                            {money(props.profitLoss.income)}
                        </p>
                    </div>
                    <div className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            هزینه دوره · ارز مبنا
                        </p>
                        <p className="mt-1 text-xl font-semibold tabular-nums">
                            {money(props.profitLoss.expense)}
                        </p>
                    </div>
                    <div className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            سود / زیان دوره · ارز مبنا
                        </p>
                        <p className="mt-1 text-xl font-semibold tabular-nums">
                            {money(props.profitLoss.net)}
                        </p>
                    </div>
                    <div className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            دارایی تا تاریخ پایان
                        </p>
                        <p className="mt-1 text-xl font-semibold tabular-nums">
                            {money(props.balanceSheet.assets)}
                        </p>
                    </div>
                </section>
                <section className="space-y-3 rounded-xl border p-4">
                    <h2 className="text-lg font-semibold">
                        عملکرد دوره به تفکیک ارز
                    </h2>
                    <div
                        role="region"
                        aria-label="جدول عملکرد دوره به تفکیک ارز؛ پیمایش افقی"
                        tabIndex={0}
                        className="overflow-x-auto"
                    >
                        <table className="w-full min-w-[520px] text-sm">
                            <thead>
                                <tr className="border-b text-right">
                                    <th className="p-2">ارز</th>
                                    <th className="p-2">درآمد</th>
                                    <th className="p-2">هزینه</th>
                                    <th className="p-2">سود / زیان</th>
                                </tr>
                            </thead>
                            <tbody>
                                {props.profitLoss.byCurrency.map((row) => (
                                    <tr key={row.currency} className="border-b">
                                        <td className="p-2 font-medium">
                                            {row.currency}
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {row.income}
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {row.expense}
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {row.net}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
                {props.profitLoss.comparison ? (
                    <section className="space-y-3 rounded-xl border p-4">
                        <div>
                            <h2 className="text-lg font-semibold">
                                مقایسه سود و زیان با دوره قبل
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                دوره فعلی با بازه هم‌طول قبلی مقایسه شده است؛
                                محاسبات برای هر ارز جداگانه انجام می‌شود و تبدیل
                                ارزی ضمنی ندارد.
                            </p>
                            <p className="text-xs text-muted-foreground">
                                دوره قبل:{' '}
                                {formatPersianDate(
                                    props.profitLoss.comparison.from,
                                )}{' '}
                                تا{' '}
                                {formatPersianDate(
                                    props.profitLoss.comparison.to,
                                )}{' '}
                                · {props.profitLoss.comparison.periodDays} روز
                            </p>
                        </div>
                        <div
                            role="region"
                            aria-label="مقایسه سود و زیان با دوره قبل؛ پیمایش افقی"
                            tabIndex={0}
                            className="overflow-x-auto"
                        >
                            <table className="w-full min-w-[980px] text-sm">
                                <thead>
                                    <tr className="border-b text-right">
                                        <th className="p-2">ارز</th>
                                        <th className="p-2">درآمد دوره قبل</th>
                                        <th className="p-2">درآمد فعلی</th>
                                        <th className="p-2">تغییر درآمد</th>
                                        <th className="p-2">هزینه دوره قبل</th>
                                        <th className="p-2">هزینه فعلی</th>
                                        <th className="p-2">تغییر هزینه</th>
                                        <th className="p-2">خالص دوره قبل</th>
                                        <th className="p-2">خالص فعلی</th>
                                        <th className="p-2">تغییر خالص</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.profitLoss.comparison.byCurrency.map(
                                        (row) => (
                                            <tr
                                                key={row.currency}
                                                className="border-b"
                                            >
                                                <td className="p-2 font-medium">
                                                    {row.currency}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {money(
                                                        row.previousIncome,
                                                        row.currency,
                                                    )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {money(
                                                        row.currentIncome,
                                                        row.currency,
                                                    )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {money(
                                                        row.incomeChange,
                                                        row.currency,
                                                    )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {money(
                                                        row.previousExpense,
                                                        row.currency,
                                                    )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {money(
                                                        row.currentExpense,
                                                        row.currency,
                                                    )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {money(
                                                        row.expenseChange,
                                                        row.currency,
                                                    )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {money(
                                                        row.previousNet,
                                                        row.currency,
                                                    )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {money(
                                                        row.currentNet,
                                                        row.currency,
                                                    )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {money(
                                                        row.netChange,
                                                        row.currency,
                                                    )}
                                                </td>
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>
                ) : null}
                <section className="space-y-3 rounded-xl border p-4">
                    <h2 className="text-lg font-semibold">
                        ترازنامه تا تاریخ پایان · ارز مبنا (
                        {props.policy.currency})
                    </h2>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <p className="text-xs text-muted-foreground">
                                بدهی‌ها
                            </p>
                            <p className="font-semibold tabular-nums">
                                {money(props.balanceSheet.liabilities)}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">
                                حقوق مالکانه
                            </p>
                            <p className="font-semibold tabular-nums">
                                {money(props.balanceSheet.equity)}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">
                                سود انباشته / جاری محاسبه‌شده
                            </p>
                            <p className="font-semibold tabular-nums">
                                {money(props.balanceSheet.currentEarnings)}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">
                                بدهی و حقوق مالکانه
                            </p>
                            <p className="font-semibold tabular-nums">
                                {money(props.balanceSheet.liabilitiesAndEquity)}
                            </p>
                        </div>
                    </div>
                </section>
                <section className="space-y-3 rounded-xl border p-4">
                    <h2 className="text-lg font-semibold">
                        ترازنامه به تفکیک ارز (بدون جمع‌زدن ارزهای متفاوت)
                    </h2>
                    <div
                        role="region"
                        aria-label="جدول ترازنامه به تفکیک ارز؛ پیمایش افقی"
                        tabIndex={0}
                        className="overflow-x-auto"
                    >
                        <table className="w-full min-w-[760px] text-sm">
                            <thead>
                                <tr className="border-b text-right">
                                    <th className="p-2">ارز</th>
                                    <th className="p-2">دارایی</th>
                                    <th className="p-2">بدهی</th>
                                    <th className="p-2">حقوق مالکانه</th>
                                    <th className="p-2">سود جاری</th>
                                    <th className="p-2">بدهی و حقوق مالکانه</th>
                                </tr>
                            </thead>
                            <tbody>
                                {props.balanceSheet.byCurrency.map((row) => (
                                    <tr key={row.currency} className="border-b">
                                        <td className="p-2 font-medium">
                                            {row.currency}
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {row.assets}
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {row.liabilities}
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {row.equity}
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {row.currentEarnings}
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {row.liabilitiesAndEquity}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
                <section className="space-y-3 rounded-xl border p-4">
                    <h2 className="text-lg font-semibold">
                        تراز آزمایشی تجمعی
                    </h2>
                    <div
                        role="region"
                        aria-label="جدول تراز آزمایشی؛ پیمایش افقی"
                        tabIndex={0}
                        className="overflow-x-auto"
                    >
                        <table className="w-full min-w-[700px] text-sm">
                            <thead>
                                <tr className="border-b text-right">
                                    <th className="p-2">کد</th>
                                    <th className="p-2">حساب</th>
                                    <th className="p-2">ارز</th>
                                    <th className="p-2">بدهکار</th>
                                    <th className="p-2">بستانکار</th>
                                    <th className="p-2">مانده</th>
                                </tr>
                            </thead>
                            <tbody>
                                {props.trialBalance.map((row) => (
                                    <tr
                                        key={row.id + '-' + row.currency}
                                        className="border-b"
                                    >
                                        <td className="p-2">{row.code}</td>
                                        <td className="p-2">{row.name}</td>
                                        <td className="p-2">{row.currency}</td>
                                        <td className="p-2 tabular-nums">
                                            {row.debit}
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {row.credit}
                                        </td>
                                        <td className="p-2 tabular-nums">
                                            {row.balance}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
                <section className="grid gap-4 lg:grid-cols-2">
                    <div className="space-y-3 rounded-xl border p-4">
                        <h2 className="font-semibold">سررسید پرداختنی‌ها</h2>
                        {props.payablesAging.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                موردی وجود ندارد.
                            </p>
                        ) : (
                            props.payablesAging.map((item) => (
                                <div
                                    key={item.id}
                                    className="flex justify-between gap-2 border-b pb-2 text-sm"
                                >
                                    <span>
                                        {item.number} ·{' '}
                                        {formatPersianDate(item.dueDate)}
                                        {item.daysOverdue
                                            ? ' · ' +
                                              item.daysOverdue +
                                              ' روز معوق'
                                            : ''}
                                    </span>
                                    <span className="tabular-nums">
                                        {money(item.remaining, item.currency)}
                                    </span>
                                </div>
                            ))
                        )}
                    </div>
                    <div className="space-y-3 rounded-xl border p-4">
                        <h2 className="font-semibold">سررسید دریافتنی‌ها</h2>
                        {props.receivablesAging.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                موردی وجود ندارد.
                            </p>
                        ) : (
                            props.receivablesAging.map((item) => (
                                <div
                                    key={item.id}
                                    className="flex justify-between gap-2 border-b pb-2 text-sm"
                                >
                                    <span>
                                        {item.number} ·{' '}
                                        {formatPersianDate(item.dueDate)}
                                        {item.daysOverdue
                                            ? ' · ' +
                                              item.daysOverdue +
                                              ' روز معوق'
                                            : ''}
                                    </span>
                                    <span className="tabular-nums">
                                        {money(item.remaining, item.currency)}
                                    </span>
                                </div>
                            ))
                        )}
                    </div>
                </section>
                <section className="space-y-4 rounded-xl border p-4">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-lg font-semibold">
                                پیش‌بینی جریان نقدی تا ۱۸۰ روز آینده
                            </h2>
                            <div className="flex flex-wrap items-center gap-3">
                                <Link
                                    href={
                                        '/workspaces/' +
                                        props.workspace.id +
                                        '/cheques/aging'
                                    }
                                    className="text-xs text-muted-foreground underline"
                                >
                                    تنظیم تقویم کاری و مشاهده سررسید چک‌ها
                                </Link>
                                <a
                                    href={
                                        '/workspaces/' +
                                        props.workspace.id +
                                        '/financial-analytics/cash-flow/export'
                                    }
                                    className="text-xs text-muted-foreground underline"
                                    download
                                >
                                    دریافت CSV پیش‌بینی نقدینگی
                                </a>
                            </div>
                        </div>
                        <p className="text-sm leading-6 text-muted-foreground">
                            پیش‌بینی بر پایه مانده اسناد دریافتنی و پرداختنی باز
                            و چک‌های فعال است. چک‌های متصل از مانده سند کسر می‌شوند
                            تا دو بار شمرده نشوند. مبالغ هر ارز جدا هستند و هیچ
                            نرخ تبدیل فرضی استفاده نمی‌شود.
                        </p>
                        <p className="text-xs text-muted-foreground">
                            تاریخ مبنا: {props.cashFlowForecast.asOf} · تقویم
                            کاری{' '}
                            {props.cashFlowForecast.calendarConfigured
                                ? 'تنظیم‌شده'
                                : 'تنظیم‌نشده؛ همه روزها کاری فرض شده‌اند'}{' '}
                            · {props.cashFlowForecast.counts.includedPayables}{' '}
                            از {props.cashFlowForecast.counts.payables}{' '}
                            پرداختنی،{' '}
                            {props.cashFlowForecast.counts.includedReceivables}{' '}
                            از {props.cashFlowForecast.counts.receivables}{' '}
                            دریافتنی و{' '}
                            {props.cashFlowForecast.counts.includedCheques} از{' '}
                            {props.cashFlowForecast.counts.cheques} چک ·{' '}
                            {props.cashFlowForecast.counts.unlinkedCheques} چک
                            بدون پیوند
                        </p>
                    </div>

                    {props.cashFlowForecast.counts.truncated ? (
                        <p className="rounded-lg bg-muted/40 p-3 text-xs leading-5 text-muted-foreground">
                            برای حفظ کارایی، تعداد اسناد در هر دسته محدود شده
                            است. این پیش‌بینی ممکن است همه اسناد باز را پوشش
                            ندهد؛ قبل از تصمیم مالی، فیلترها و فهرست کامل اسناد
                            را بررسی کنید.
                        </p>
                    ) : null}

                    {props.cashFlowForecast.currencyTotals.length > 0 ? (
                        <div
                            role="region"
                            aria-label="جدول پیش‌بینی جریان نقدی به تفکیک ارز؛ پیمایش افقی"
                            tabIndex={0}
                            className="overflow-x-auto"
                        >
                            <table className="w-full min-w-[36rem] text-sm">
                                <thead>
                                    <tr className="border-b text-right">
                                        <th className="p-2">ارز</th>
                                        <th className="p-2">
                                            ورودی مورد انتظار
                                        </th>
                                        <th className="p-2">
                                            خروجی مورد انتظار
                                        </th>
                                        <th className="p-2">خالص حرکت</th>
                                        <th className="p-2">مانده آغاز دوره</th>
                                        <th className="p-2">
                                            مانده پیش‌بینی‌شده پایان
                                        </th>
                                        <th className="p-2">تعداد منابع</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.cashFlowForecast.currencyTotals.map(
                                        (total) => (
                                            <tr
                                                key={total.currency}
                                                className="border-b last:border-0"
                                            >
                                                <td className="p-2 font-semibold">
                                                    {total.currency}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {money(
                                                        total.incoming,
                                                        total.currency,
                                                    )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {money(
                                                        total.outgoing,
                                                        total.currency,
                                                    )}
                                                </td>
                                                <td className="p-2 font-semibold tabular-nums">
                                                    {money(
                                                        total.net,
                                                        total.currency,
                                                    )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {total.openingBankBalance ===
                                                    null
                                                        ? '—'
                                                        : money(
                                                              total.openingBankBalance,
                                                              total.currency,
                                                          )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {total.projectedBankBalance ===
                                                    null
                                                        ? '—'
                                                        : money(
                                                              total.projectedBankBalance,
                                                              total.currency,
                                                          )}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {total.sourceCount}
                                                </td>
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                            سند باز یا چک فعالی در افق پیش‌بینی پیدا نشد.
                        </p>
                    )}

                    {props.cashFlowForecast.rows.length > 0 ? (
                        <div
                            role="region"
                            aria-label="جدول ردیف‌های پیش‌بینی جریان نقدی؛ پیمایش افقی"
                            tabIndex={0}
                            className="overflow-x-auto"
                        >
                            <table className="w-full min-w-[46rem] text-sm">
                                <thead>
                                    <tr className="border-b text-right">
                                        <th className="p-2">تاریخ کاری</th>
                                        <th className="p-2">ارز</th>
                                        <th className="p-2">ورودی</th>
                                        <th className="p-2">خروجی</th>
                                        <th className="p-2">خالص</th>
                                        <th className="p-2">
                                            مانده پیش‌بینی‌شده
                                        </th>
                                        <th className="p-2">اسناد / چک‌ها</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.cashFlowForecast.rows.map((row) => (
                                        <tr
                                            key={row.date + ':' + row.currency}
                                            className="border-b last:border-0"
                                        >
                                            <td className="p-2 tabular-nums">
                                                {row.date}
                                                {row.overdueCount > 0 ? (
                                                    <span className="mr-2 text-xs text-amber-700 dark:text-amber-400">
                                                        {row.overdueCount} مورد
                                                        معوق
                                                    </span>
                                                ) : null}
                                            </td>
                                            <td className="p-2">
                                                {row.currency}
                                            </td>
                                            <td className="p-2 tabular-nums">
                                                {row.incoming}
                                            </td>
                                            <td className="p-2 tabular-nums">
                                                {row.outgoing}
                                            </td>
                                            <td className="p-2 font-medium tabular-nums">
                                                {row.net}
                                            </td>
                                            <td className="p-2 tabular-nums">
                                                {row.projectedBankBalance ===
                                                null
                                                    ? '—'
                                                    : money(
                                                          row.projectedBankBalance,
                                                          row.currency,
                                                      )}
                                            </td>
                                            <td className="p-2 text-xs">
                                                {row.documentCount} سند ·{' '}
                                                {row.chequeCount} چک
                                                {row.sources.length > 0 ? (
                                                    <details className="mt-1">
                                                        <summary className="cursor-pointer underline">
                                                            جزئیات
                                                        </summary>
                                                        <ul className="mt-1 space-y-1">
                                                            {row.sources.map(
                                                                (
                                                                    source,
                                                                    index,
                                                                ) => (
                                                                    <li
                                                                        key={
                                                                            source.type +
                                                                            ':' +
                                                                            source.number +
                                                                            ':' +
                                                                            index
                                                                        }
                                                                    >
                                                                        {source.type ===
                                                                        'payable'
                                                                            ? 'پرداختنی'
                                                                            : source.type ===
                                                                                'receivable'
                                                                              ? 'دریافتنی'
                                                                              : source.type ===
                                                                                  'incoming_cheque'
                                                                                ? 'چک دریافتی'
                                                                                : 'چک صادره'}{' '}
                                                                        ·{' '}
                                                                        {
                                                                            source.number
                                                                        }{' '}
                                                                        ·{' '}
                                                                        {
                                                                            source.amount
                                                                        }{' '}
                                                                        {
                                                                            row.currency
                                                                        }
                                                                    </li>
                                                                ),
                                                            )}
                                                        </ul>
                                                    </details>
                                                ) : null}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : null}

                    {props.cashFlowForecast.issues.length > 0 ? (
                        <div className="space-y-2 rounded-lg border border-amber-500/30 p-3">
                            <h3 className="text-sm font-semibold">
                                موارد نیازمند بررسی پوشش چک و سند
                            </h3>
                            {props.cashFlowForecast.issues.map(
                                (issue, index) => (
                                    <p
                                        key={
                                            issue.type +
                                            ':' +
                                            issue.documentNumber +
                                            ':' +
                                            index
                                        }
                                        className="text-xs leading-5 text-muted-foreground"
                                    >
                                        {issue.documentNumber} ·{' '}
                                        {issue.currency} · {issue.message}
                                    </p>
                                ),
                            )}
                        </div>
                    ) : null}
                </section>

                <section className="space-y-3 rounded-xl border p-4">
                    <h2 className="font-semibold">
                        مانده حساب‌های نقدی و بانکی
                    </h2>
                    {props.bankBalances.map((item) => (
                        <div
                            key={item.accountId}
                            className="flex justify-between border-b pb-2 text-sm"
                        >
                            <span>{item.name}</span>
                            <span className="tabular-nums">
                                {money(item.balance, item.currency)}
                            </span>
                        </div>
                    ))}
                </section>
            </div>
        </>
    );
}
