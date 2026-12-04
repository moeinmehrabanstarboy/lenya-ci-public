import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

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
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="space-y-2">
                    <Link
                        href={'/workspaces/' + props.workspace.id + '/ledger'}
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        بازگشت به دفترکل
                    </Link>
                    <h1 className="text-2xl font-bold">گزارش‌های تحلیلی مالی</h1>
                    <p className="text-sm text-muted-foreground">
                        {props.workspace.name} · منطقه زمانی{' '}
                        {props.policy.timezone} · ارز مبنا{' '}
                        {props.policy.currency}
                    </p>
                </header>
                <form
                    onSubmit={submit}
                    className="flex flex-wrap items-end gap-3 rounded-xl border p-4"
                >
                    <label className="space-y-1 text-sm">
                        از تاریخ
                        <input
                            type="date"
                            className="block h-10 rounded-md border bg-background px-3"
                            value={form.data.from}
                            onChange={(e) =>
                                form.setData('from', e.target.value)
                            }
                        />
                    </label>
                    <label className="space-y-1 text-sm">
                        تا تاریخ
                        <input
                            type="date"
                            className="block h-10 rounded-md border bg-background px-3"
                            value={form.data.to}
                            onChange={(e) => form.setData('to', e.target.value)}
                        />
                    </label>
                    <button
                        disabled={form.processing}
                        className="h-10 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground"
                    >
                        اعمال بازه
                    </button>
                </form>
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
                    <div className="overflow-x-auto">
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
                    <div className="overflow-x-auto">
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
                    <div className="overflow-x-auto">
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
                                        {item.number} · {item.dueDate}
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
                                        {item.number} · {item.dueDate}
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
            </main>
        </>
    );
}
