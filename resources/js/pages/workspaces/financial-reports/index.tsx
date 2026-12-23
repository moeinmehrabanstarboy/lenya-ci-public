import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Wallet } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { Label } from '@/components/ui/label';
import { formatCurrencyAmount } from '@/lib/finance';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';

type Branch = { id: number; name: string };

type Filters = {
    from: string;
    to: string;
    branch_id: string;
};

type Summary = {
    currency: string;
    incomeTotal: string;
    expenseTotal: string;
    netTotal: string;
};

type BaseSummary = {
    baseCurrency: string;
    incomeTotal: string;
    expenseTotal: string;
    netTotal: string;
    missingConversionCount: number;
    assumedBaseCurrencyCount: number;
};

type CategoryTotal = {
    id: number;
    name: string;
    type: 'income' | 'expense';
    currency: string;
    total: string;
};

type ChartAccountTotal = {
    id: number;
    code: string;
    name: string;
    type: 'income' | 'expense';
    currency: string;
    total: string;
};

type Props = {
    workspace: {
        id: number;
        name: string;
        defaultCurrency: string | null;
        isBusiness: boolean;
    };
    filters: {
        from: string;
        to: string;
        branchId: number | null;
    };
    branches: Branch[];
    summary: Summary[];
    baseSummaries: BaseSummary[];
    categories: CategoryTotal[];
    chartAccounts: ChartAccountTotal[];
};

export default function WorkspaceFinancialReport({
    workspace,
    filters,
    branches,
    summary,
    baseSummaries,
    categories,
    chartAccounts,
}: Props) {
    const exportQuery = new URLSearchParams({
        from: filters.from,
        to: filters.to,
        branch_id: filters.branchId ? String(filters.branchId) : '',
    }).toString();
    const form = useForm<Filters>({
        from: filters.from,
        to: filters.to,
        branch_id: filters.branchId ? String(filters.branchId) : '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.get('/workspaces/' + workspace.id + '/financial-reports', {
            preserveScroll: true,
            preserveState: true,
        });
    }

    return (
        <>
            <Head title={'گزارش مالی ـ ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--reports financial-command-page financial-command-page--reports mx-auto max-w-6xl space-y-6 p-4 md:p-8"
            >
                <header>
                    <Link
                        href={'/workspaces/' + workspace.id + '/ledger'}
                        className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowRight className="size-4" />
                        بازگشت به دفترکل
                    </Link>
                    <h1 className="text-2xl font-bold">گزارش مالی</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {workspace.name} ـ گزارش درآمد و هزینه بر پایه ثبت‌های
                        دفترکل
                    </p>
                    <div className="mt-3 flex flex-wrap gap-4">
                        <Link
                            href={'/workspaces/' + workspace.id + '/budgets'}
                            className="inline-flex text-sm text-primary hover:underline"
                        >
                            مدیریت بودجه‌ها
                        </Link>
                        <Link
                            href={
                                '/workspaces/' + workspace.id + '/fixed-assets'
                            }
                            className="inline-flex text-sm text-primary hover:underline"
                        >
                            مدیریت دارایی‌های ثابت
                        </Link>
                        {workspace.isBusiness ? (
                            <>
                                <Link
                                    href={'/workspaces/' + workspace.id + '/financial-periods'}
                                    className="inline-flex text-sm text-primary hover:underline"
                                >
                                    بستن دوره حسابداری
                                </Link>
                                <Link
                                    href={'/workspaces/' + workspace.id + '/financial-legacy-fx'}
                                    className="inline-flex text-sm text-primary hover:underline"
                                >
                                    تکمیل نرخ ارز ثبت‌های تاریخی
                                </Link>
                            </>
                        ) : null}
                    </div>
                </header>

                <BusinessTaskSection
                    className="financial-report-filters-card"
                    title="فیلتر گزارش"
                    description="بازه زمانی و شعبه موردنظر را برای تهیه گزارش انتخاب کنید."
                >
                    <form
                        onSubmit={submit}
                        className="grid gap-4 md:grid-cols-4"
                    >
                        <div className="space-y-2">
                            <Label htmlFor="from">از تاریخ</Label>
                            <PersianDateInput
                                id="from"
                                type="date"
                                value={form.data.from}
                                onChange={(event) =>
                                    form.setData('from', event.target.value)
                                }
                            />
                            <InputError message={form.errors.from} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="to">تا تاریخ</Label>
                            <PersianDateInput
                                id="to"
                                type="date"
                                value={form.data.to}
                                onChange={(event) =>
                                    form.setData('to', event.target.value)
                                }
                            />
                            <InputError message={form.errors.to} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="branch_id">شعبه</Label>
                            <select
                                id="branch_id"
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={form.data.branch_id}
                                onChange={(event) =>
                                    form.setData(
                                        'branch_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">همه شعب</option>
                                {branches.map((branch) => (
                                    <option key={branch.id} value={branch.id}>
                                        {branch.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="flex items-end gap-2">
                            <Button type="submit" disabled={form.processing}>
                                اعمال فیلتر
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.processing}
                                onClick={() => {
                                    form.setData({
                                        from: '',
                                        to: '',
                                        branch_id: '',
                                    });
                                    router.get(
                                        '/workspaces/' +
                                            workspace.id +
                                            '/financial-reports',
                                        {},
                                        {
                                            preserveScroll: true,
                                        },
                                    );
                                }}
                            >
                                پاک‌کردن
                            </Button>
                            <a
                                href={
                                    '/workspaces/' +
                                    workspace.id +
                                    '/financial-reports/export?' +
                                    exportQuery
                                }
                                download
                                className="inline-flex h-10 items-center justify-center rounded-md border px-4 text-sm font-medium transition-colors hover:bg-accent"
                            >
                                دریافت CSV گزارش فعلی
                            </a>
                        </div>
                    </form>
                </BusinessTaskSection>

                <section className="space-y-3">
                    <h2 className="font-semibold">خلاصه بر اساس ارز</h2>
                    {summary.length === 0 ? (
                        <div className="rounded-xl border p-8 text-center">
                            <Wallet className="mx-auto mb-3 size-9 text-muted-foreground" />
                            <p className="font-medium">
                                برای این بازه تراکنشی پیدا نشد.
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                بازه‌ی زمانی یا شعبه‌ی انتخاب‌شده را بررسی کنید.
                            </p>
                        </div>
                    ) : (
                        <>
                            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                {summary.map((item) => (
                                    <article
                                        key={item.currency}
                                        className="rounded-xl border p-5"
                                    >
                                        <h3 className="font-semibold">
                                            {item.currency}
                                        </h3>
                                        <dl className="mt-4 space-y-3 text-sm">
                                            <div className="flex items-center justify-between gap-4">
                                                <dt className="text-muted-foreground">
                                                    درآمد خالص‌شده
                                                </dt>
                                                <dd className="font-medium tabular-nums">
                                                    {formatCurrencyAmount(
                                                        item.incomeTotal,
                                                        item.currency,
                                                    )}
                                                </dd>
                                            </div>
                                            <div className="flex items-center justify-between gap-4">
                                                <dt className="text-muted-foreground">
                                                    هزینه خالص‌شده
                                                </dt>
                                                <dd className="font-medium tabular-nums">
                                                    {formatCurrencyAmount(
                                                        item.expenseTotal,
                                                        item.currency,
                                                    )}
                                                </dd>
                                            </div>
                                            <div className="flex items-center justify-between gap-4 border-t pt-3">
                                                <dt className="font-semibold">
                                                    سود / زیان خالص
                                                </dt>
                                                <dd className="font-bold tabular-nums">
                                                    {formatCurrencyAmount(
                                                        item.netTotal,
                                                        item.currency,
                                                    )}
                                                </dd>
                                            </div>
                                        </dl>
                                    </article>
                                ))}
                            </div>
                        </>
                    )}
                </section>

                <section className="space-y-3">
                    <div className="space-y-1">
                        <h2 className="font-semibold">
                            سود و زیان تجمیعی بر اساس ارز مبنای Workspace
                        </h2>
                        <p className="text-xs leading-6 text-muted-foreground">
                            هر Workspace با ارز مبنای ثبت‌شده خودش محاسبه می‌شود. تبدیل فقط از Snapshot تاریخی دفترکل انجام می‌شود؛ نرخ امروز برای بازنویسی تراکنش‌های قدیمی استفاده نمی‌شود.
                        </p>
                    </div>
                    {baseSummaries.length === 0 ? (
                        <div className="rounded-xl border p-5 text-sm text-muted-foreground">
                            برای این بازه، خلاصه‌ای با ارز مبنای قابل‌شناسایی وجود ندارد.
                        </div>
                    ) : (
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {baseSummaries.map((item) => (
                                <article
                                    key={item.baseCurrency}
                                    className="rounded-xl border p-5"
                                >
                                    <h3 className="font-semibold">
                                        ارز مبنا: {item.baseCurrency}
                                    </h3>
                                    <dl className="mt-4 space-y-3 text-sm">
                                        <div className="flex items-center justify-between gap-4">
                                            <dt className="text-muted-foreground">درآمد تجمیعی</dt>
                                            <dd className="font-medium tabular-nums">
                                                {formatCurrencyAmount(item.incomeTotal, item.baseCurrency)}
                                            </dd>
                                        </div>
                                        <div className="flex items-center justify-between gap-4">
                                            <dt className="text-muted-foreground">هزینه تجمیعی</dt>
                                            <dd className="font-medium tabular-nums">
                                                {formatCurrencyAmount(item.expenseTotal, item.baseCurrency)}
                                            </dd>
                                        </div>
                                        <div className="flex items-center justify-between gap-4 border-t pt-3">
                                            <dt className="font-semibold">سود / زیان خالص</dt>
                                            <dd className="font-bold tabular-nums">
                                                {formatCurrencyAmount(item.netTotal, item.baseCurrency)}
                                            </dd>
                                        </div>
                                    </dl>
                                    {item.missingConversionCount > 0 && (
                                        <p
                                            role="status"
                                            className="mt-4 rounded-lg border border-amber-500/40 p-3 text-xs leading-6 text-muted-foreground"
                                        >
                                            {item.missingConversionCount.toLocaleString('fa-IR')} تراکنش ارزی قدیمی فاقد Snapshot نرخ تاریخی است و در جمع این ارز مبنا لحاظ نشده است.
                                        </p>
                                    )}
                                    {item.assumedBaseCurrencyCount > 0 && (
                                        <p className="mt-3 text-xs leading-6 text-muted-foreground">
                                            ارز مبنای {item.assumedBaseCurrencyCount.toLocaleString('fa-IR')} ثبت قدیمی از تنظیم فعلی Workspace استنباط شده است؛ مبالغ هم‌ارز همان ارز بدون تبدیل شمرده شده‌اند.
                                        </p>
                                    )}
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                <section className="space-y-3">
                    <div className="space-y-1">
                        <h2 className="font-semibold">
                            عملکرد حساب‌های درآمد و هزینه در دفترکل
                        </h2>
                        <p className="text-xs text-muted-foreground">
                            ثبت‌های روزنامه‌ای دوطرفه و برگشت‌های آن‌ها بر اساس ماهیت بدهکار/بستانکار حساب محاسبه شده‌اند؛ هر ارز جداگانه نمایش داده می‌شود.
                        </p>
                    </div>
                    {chartAccounts.length === 0 ? (
                        <div className="rounded-xl border p-5 text-sm text-muted-foreground">
                            در این بازه ثبت روزنامه‌ای درآمد یا هزینه‌ای برای نمایش وجود ندارد.
                        </div>
                    ) : (
                        <>
                            <div className="space-y-3 md:hidden">
                                {chartAccounts.map((item) => (
                                    <article
                                        key={item.id + '-' + item.currency}
                                        className="rounded-xl border p-4"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div>
                                                <p className="text-xs text-muted-foreground">
                                                    {item.code}
                                                </p>
                                                <h3 className="mt-1 font-semibold">
                                                    {item.name}
                                                </h3>
                                            </div>
                                            <span className="shrink-0 rounded-full bg-muted px-2 py-1 text-xs">
                                                {item.type === 'income' ? 'درآمد' : 'هزینه'}
                                            </span>
                                        </div>
                                        <p className="mt-3 font-semibold tabular-nums">
                                            {formatCurrencyAmount(item.total, item.currency)}
                                        </p>
                                    </article>
                                ))}
                            </div>
                            <div className="hidden overflow-x-auto rounded-xl border md:block">
                                <table className="w-full min-w-[620px] text-right text-sm">
                                    <thead className="bg-muted/50">
                                        <tr>
                                            <th scope="col" className="p-3">کد حساب</th>
                                            <th scope="col" className="p-3">عنوان حساب</th>
                                            <th scope="col" className="p-3">ماهیت</th>
                                            <th scope="col" className="p-3">واحد پول</th>
                                            <th scope="col" className="p-3">مانده خالص دوره</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {chartAccounts.map((item) => (
                                            <tr
                                                key={item.id + '-' + item.currency}
                                                className="border-t"
                                            >
                                                <td className="p-3 font-mono">{item.code}</td>
                                                <td className="p-3 font-medium">{item.name}</td>
                                                <td className="p-3">
                                                    {item.type === 'income' ? 'درآمد' : 'هزینه'}
                                                </td>
                                                <td className="p-3">{item.currency}</td>
                                                <td className="p-3 font-semibold tabular-nums">
                                                    {formatCurrencyAmount(item.total, item.currency)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="font-semibold">عملکرد دسته‌بندی‌ها</h2>
                    {categories.length === 0 ? (
                        <div className="rounded-xl border p-6 text-center text-sm text-muted-foreground">
                            در فیلتر انتخاب‌شده دسته‌بندی مالی ثبت نشده است.
                        </div>
                    ) : (
                        <>
                            <div className="space-y-3 md:hidden">
                                {categories.map((item) => (
                                    <article
                                        key={item.id + '-' + item.currency}
                                        className="rounded-xl border p-4"
                                    >
                                        <h3 className="font-semibold">
                                            {item.name}
                                        </h3>
                                        <dl className="mt-3 grid grid-cols-2 gap-3 text-sm">
                                            <div>
                                                <dt className="text-xs text-muted-foreground">
                                                    نوع
                                                </dt>
                                                <dd className="mt-1">
                                                    {item.type === 'income'
                                                        ? 'درآمد'
                                                        : 'هزینه'}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt className="text-xs text-muted-foreground">
                                                    واحد پول
                                                </dt>
                                                <dd className="mt-1">
                                                    {item.currency}
                                                </dd>
                                            </div>
                                            <div className="col-span-2 rounded-lg bg-muted/40 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    مبلغ خالص
                                                </dt>
                                                <dd className="mt-1 font-semibold tabular-nums">
                                                    {formatCurrencyAmount(
                                                        item.total,
                                                        item.currency,
                                                    )}
                                                </dd>
                                            </div>
                                        </dl>
                                    </article>
                                ))}
                            </div>
                            <div className="hidden overflow-x-auto rounded-xl border md:block">
                                <table className="w-full min-w-[520px] text-right text-sm">
                                    <thead className="bg-muted/50">
                                        <tr>
                                            <th scope="col" className="p-3">
                                                دسته‌بندی
                                            </th>
                                            <th scope="col" className="p-3">
                                                نوع
                                            </th>
                                            <th scope="col" className="p-3">
                                                واحد پول
                                            </th>
                                            <th scope="col" className="p-3">
                                                مبلغ خالص
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {categories.map((item) => (
                                            <tr
                                                key={
                                                    item.id +
                                                    '-' +
                                                    item.currency
                                                }
                                                className="border-t"
                                            >
                                                <td className="p-3 font-medium">
                                                    {item.name}
                                                </td>
                                                <td className="p-3">
                                                    {item.type === 'income'
                                                        ? 'درآمد'
                                                        : 'هزینه'}
                                                </td>
                                                <td className="p-3">
                                                    {item.currency}
                                                </td>
                                                <td className="p-3 font-medium tabular-nums">
                                                    {formatCurrencyAmount(
                                                        item.total,
                                                        item.currency,
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                </section>

                <p className="text-xs text-muted-foreground">
                    مبالغ از دفترکل محاسبه می‌شوند. ثبت‌های معکوس از جمع دسته‌بندی
                    و خلاصه‌ی درآمد/هزینه کسر می‌شوند؛ ارزهای متفاوت جداگانه نمایش
                    داده می‌شوند.
                </p>
            </div>
        </>
    );
}
