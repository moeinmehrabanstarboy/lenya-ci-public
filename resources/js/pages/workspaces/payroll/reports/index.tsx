import { Form, Head, Link } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { ArrowRight, FileSpreadsheet, ShieldCheck } from 'lucide-react';

import { formatCurrencyAmount } from '@/lib/finance';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';

type Branch = { id: number; name: string };
type CostCenter = { id: number; name: string; branch_id: number | null };
type GroupBy = 'workspace' | 'branch' | 'cost_center';

type Filters = {
    from: string;
    to: string;
    groupBy: GroupBy;
    branchId: number | null;
    costCenterId: number | null;
};

type Totals = {
    currency: string;
    slipCount: number;
    employeeCount: number;
    grossTotal: string;
    deductionTotal: string;
    taxTotal: string;
    employeeInsuranceTotal: string;
    employerInsuranceTotal: string;
    netTotal: string;
};

type ReportRow = Totals & {
    dimensionType: string;
    dimensionId: number | null;
    dimensionName: string;
};

type Props = {
    workspace: { id: number; name: string; currency: string | null };
    filters: Filters;
    branches: Branch[];
    costCenters: CostCenter[];
    rows: ReportRow[];
    currencyTotals: Totals[];
    finalizedOnly: boolean;
    postedCorrectionsIncluded: boolean;
};

const amount = (value: string, currency: string) =>
    formatCurrencyAmount(value, currency);

const amountColumns = [
    { key: 'grossTotal', label: 'ناخالص' },
    { key: 'deductionTotal', label: 'کسورات' },
    { key: 'taxTotal', label: 'مالیات' },
    { key: 'employeeInsuranceTotal', label: 'بیمه سهم کارمند' },
    { key: 'employerInsuranceTotal', label: 'بیمه سهم کارفرما' },
    { key: 'netTotal', label: 'خالص پرداختی' },
] as const;

export default function WorkspacePayrollReportsIndex({
    workspace,
    filters,
    branches,
    costCenters,
    rows,
    currencyTotals,
    postedCorrectionsIncluded,
}: Props) {
    const reportUrl = '/workspaces/' + workspace.id + '/payroll/reports';

    return (
        <>
            <Head title={'گزارش حقوق و دستمزد ـ ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--payroll mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                                    title={<>گزارش حقوق و دستمزد</>}
                                    description={<>{workspace.name} · گزارش نهایی به تفکیک ارز و مرکز
                                            سازمانی</>}
                                    backAction={<>
                <Link
                                            href={'/workspaces/' + workspace.id + '/payroll'}
                                            className="inline-flex items-center gap-2 text-sm text-primary hover:underline"
                                        >
                                            <ArrowRight className="size-4" />
                                            بازگشت به حقوق و دستمزد
                                        </Link>
                </>}
                                    dataTourTarget="payroll-report-overview"
                                >
                                    <div className="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                <div className="flex items-center gap-2 rounded-xl border px-3 py-2 text-sm text-muted-foreground">
                                        <ShieldCheck className="size-4 text-emerald-600" />
                                        فقط فیش‌های صادرشده و دوره‌های قفل‌شده
                                    </div>
                                    </div>
                                </PageContextHeader>

                <div data-lenya-tour-target="payroll-report-filters">
                    <BusinessTaskSection
                        className="payroll-report-filters-card"
                        title="فیلترهای گزارش حقوق"
                        description="بازه زمانی و نحوه تجمیع گزارش را مشخص کنید."
                    >
                        <Form
                            method="get"
                            action={reportUrl}
                            options={{
                                preserveScroll: true,
                                preserveState: true,
                            }}
                            className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5"
                        >
                            <label className="space-y-2 text-sm">
                                <span className="font-medium">از تاریخ</span>
                                <PersianDateInput
                                    type="date"
                                    name="from"
                                    defaultValue={filters.from}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                />
                            </label>
                            <label className="space-y-2 text-sm">
                                <span className="font-medium">تا تاریخ</span>
                                <PersianDateInput
                                    type="date"
                                    name="to"
                                    defaultValue={filters.to}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                />
                            </label>
                            <label className="space-y-2 text-sm">
                                <span className="font-medium">نوع تجمیع</span>
                                <select
                                    name="group_by"
                                    defaultValue={filters.groupBy}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                >
                                    <option value="workspace">
                                        کل فضای کاری
                                    </option>
                                    <option value="branch">
                                        به تفکیک شعبه
                                    </option>
                                    <option value="cost_center">
                                        به تفکیک مرکز هزینه
                                    </option>
                                </select>
                            </label>
                            <label className="space-y-2 text-sm">
                                <span className="font-medium">شعبه</span>
                                <select
                                    name="branch_id"
                                    defaultValue={filters.branchId ?? ''}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                >
                                    <option value="">همه شعب مجاز</option>
                                    {branches.map((branch) => (
                                        <option
                                            key={branch.id}
                                            value={branch.id}
                                        >
                                            {branch.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="space-y-2 text-sm">
                                <span className="font-medium">مرکز هزینه</span>
                                <select
                                    name="cost_center_id"
                                    defaultValue={filters.costCenterId ?? ''}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                >
                                    <option value="">همه مراکز مجاز</option>
                                    {costCenters.map((center) => (
                                        <option
                                            key={center.id}
                                            value={center.id}
                                        >
                                            {center.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <div className="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-5">
                                <button
                                    type="submit"
                                    className="inline-flex h-11 items-center justify-center gap-2 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:opacity-90"
                                >
                                    <FileSpreadsheet className="size-4" />
                                    اعمال فیلتر
                                </button>
                                <Link
                                    href={reportUrl}
                                    className="inline-flex h-11 items-center justify-center rounded-md border px-4 text-sm hover:bg-accent"
                                >
                                    پاک‌کردن فیلترها
                                </Link>
                            </div>
                        </Form>
                    </BusinessTaskSection>
                </div>

                {postedCorrectionsIncluded ? (
                    <p className="rounded-lg border p-3 text-xs leading-6 text-muted-foreground">
                        مبالغ این گزارش علاوه بر فیش‌های اصلی، اصلاحیه‌هایی را هم
                        دربرمی‌گیرد که به‌طور مستقل تأیید و در دفترکل ثبت شده‌اند.
                        نسخه اصلی فیش و اجرای حقوق دست‌نخورده باقی می‌مانند؛ جمع‌ها
                        بر مبنای نسخه مؤثر اصلاح‌شده محاسبه شده‌اند.
                    </p>
                ) : null}

                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="font-semibold">خلاصه به تفکیک ارز</h2>
                        <p className="text-xs text-muted-foreground">
                            مبالغ ارزهای مختلف با یکدیگر جمع نشده‌اند.
                        </p>
                    </div>
                    {currencyTotals.length === 0 ? (
                        <p className="rounded-xl border p-5 text-sm text-muted-foreground">
                            برای فیلترهای انتخاب‌شده فیش نهایی صادرشده‌ای وجود
                            ندارد.
                        </p>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {currencyTotals.map((total) => (
                                <article
                                    key={total.currency}
                                    className="space-y-3 rounded-xl border p-4"
                                >
                                    <div className="flex items-center justify-between">
                                        <h3 className="font-semibold">
                                            {total.currency}
                                        </h3>
                                        <span className="text-xs text-muted-foreground">
                                            {total.slipCount.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            فیش ·{' '}
                                            {total.employeeCount.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            پرسنل
                                        </span>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            خالص پرداختی
                                        </p>
                                        <p className="mt-1 text-xl font-bold tabular-nums">
                                            {amount(
                                                total.netTotal,
                                                total.currency,
                                            )}
                                        </p>
                                    </div>
                                    <div className="grid grid-cols-2 gap-3 border-t pt-3 text-sm">
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                ناخالص
                                            </p>
                                            <p className="mt-1 font-medium tabular-nums">
                                                {amount(
                                                    total.grossTotal,
                                                    total.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                کسورات
                                            </p>
                                            <p className="mt-1 font-medium tabular-nums">
                                                {amount(
                                                    total.deductionTotal,
                                                    total.currency,
                                                )}
                                            </p>
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                <section
                    data-lenya-tour-target="payroll-report-results"
                    className="space-y-3"
                >
                    <h2 className="font-semibold">
                        {filters.groupBy === 'workspace'
                            ? 'گزارش فضای کاری'
                            : filters.groupBy === 'branch'
                              ? 'گزارش شعب'
                              : 'گزارش مراکز هزینه'}
                    </h2>
                    <div
                        role="region"
                        aria-label="جدول تفصیلی گزارش حقوق و دستمزد؛ پیمایش افقی"
                        tabIndex={0}
                        className="overflow-x-auto rounded-xl border"
                    >
                        <table className="w-full min-w-[1050px] text-sm">
                            <thead className="bg-muted/50 text-right">
                                <tr>
                                    <th className="p-3 font-semibold">عنوان</th>
                                    <th className="p-3 font-semibold">
                                        تعداد فیش
                                    </th>
                                    <th className="p-3 font-semibold">
                                        تعداد پرسنل
                                    </th>
                                    {amountColumns.map((column) => (
                                        <th
                                            key={column.key}
                                            className="p-3 text-left font-semibold"
                                        >
                                            {column.label}
                                        </th>
                                    ))}
                                    <th className="p-3 font-semibold">ارز</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={10}
                                            className="p-6 text-center text-muted-foreground"
                                        >
                                            داده‌ای برای نمایش وجود ندارد.
                                        </td>
                                    </tr>
                                ) : (
                                    rows.map((row) => (
                                        <tr
                                            key={[
                                                row.dimensionType,
                                                row.dimensionId ?? 'none',
                                                row.currency,
                                            ].join('-')}
                                            className="border-t"
                                        >
                                            <td className="p-3 font-medium">
                                                {row.dimensionName}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {row.slipCount.toLocaleString(
                                                    'fa-IR',
                                                )}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {row.employeeCount.toLocaleString(
                                                    'fa-IR',
                                                )}
                                            </td>
                                            {amountColumns.map((column) => (
                                                <td
                                                    key={column.key}
                                                    className="p-3 text-left tabular-nums"
                                                >
                                                    {amount(
                                                        row[column.key],
                                                        row.currency,
                                                    )}
                                                </td>
                                            ))}
                                            <td className="p-3">
                                                {row.currency}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        این گزارش فقط اسناد نهایی‌شده را نشان می‌دهد. اجرای
                        پیش‌نویس، محاسبه‌شده، تأییدشده اما ثبت‌نشده در دفترکل و فیش
                        صادرنشده در مبالغ گزارش لحاظ نمی‌شود.
                    </p>
                </section>
            </div>
        </>
    );
}
