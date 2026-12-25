import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Wallet } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { Label } from '@/components/ui/label';
import { formatCurrencyAmountInLocale } from '@/lib/finance';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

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

type CategoryTotal = {
    id: number;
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
    };
    filters: {
        from: string;
        to: string;
        branchId: number | null;
    };
    branches: Branch[];
    summary: Summary[];
    categories: CategoryTotal[];
};

export default function WorkspaceFinancialReport({
    workspace,
    filters,
    branches,
    summary,
    categories,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const formatReportAmount = (value: string, currency: string) =>
        formatCurrencyAmountInLocale(value, currency, locale);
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
            <Head
                title={translate(
                    locale,
                    'workspace.financialReport.page.title',
                    {
                        name: workspace.name,
                    },
                )}
            />
            <div
                dir={direction}
                className="workspace-command-page workspace-command-page--reports financial-command-page financial-command-page--reports mx-auto max-w-6xl space-y-6 p-4 md:p-8"
            >
                <header>
                    <Link
                        href={'/workspaces/' + workspace.id + '/ledger'}
                        className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                    >
                        {direction === 'rtl' ? (
                            <ArrowRight aria-hidden="true" className="size-4" />
                        ) : (
                            <ArrowLeft aria-hidden="true" className="size-4" />
                        )}
                        {translate(
                            locale,
                            'workspace.financialReport.backToLedger',
                        )}
                    </Link>
                    <h1
                         data-lenya-tour-target="financial-reports-overview"
                         className="text-2xl font-bold"
                     >
                        {translate(locale, 'workspace.financialReport.heading')}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {translate(
                            locale,
                            'workspace.financialReport.description',
                            {
                                name: workspace.name,
                            },
                        )}
                    </p>
                    <div className="mt-3 flex flex-wrap gap-4">
                        <Link
                            href={'/workspaces/' + workspace.id + '/budgets'}
                            className="inline-flex text-sm text-primary hover:underline"
                        >
                            {translate(
                                locale,
                                'workspace.financialReport.manageBudgets',
                            )}
                        </Link>
                        <Link
                            href={
                                '/workspaces/' + workspace.id + '/fixed-assets'
                            }
                            className="inline-flex text-sm text-primary hover:underline"
                        >
                            {translate(
                                locale,
                                'workspace.financialReport.manageFixedAssets',
                            )}
                        </Link>
                    </div>
                </header>

                <BusinessTaskSection
                    className="financial-report-filters-card"
                    title={translate(
                        locale,
                        'workspace.financialReport.filters.title',
                    )}
                    description={translate(
                        locale,
                        'workspace.financialReport.filters.description',
                    )}
                >
                    <form
                        data-lenya-tour-target="financial-reports-filters"
                        onSubmit={submit}
                        className="grid gap-4 md:grid-cols-4"
                    >
                        <div className="space-y-2">
                            <Label htmlFor="from">
                                {translate(
                                    locale,
                                    'workspace.financialReport.date.from',
                                )}
                            </Label>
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
                            <Label htmlFor="to">
                                {translate(
                                    locale,
                                    'workspace.financialReport.date.to',
                                )}
                            </Label>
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
                            <Label htmlFor="branch_id">
                                {translate(
                                    locale,
                                    'workspace.financialReport.branch.label',
                                )}
                            </Label>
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
                                <option value="">
                                    {translate(
                                        locale,
                                        'workspace.financialReport.branch.all',
                                    )}
                                </option>
                                {branches.map((branch) => (
                                    <option key={branch.id} value={branch.id}>
                                        {branch.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="flex items-end gap-2">
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? translate(
                                          locale,
                                          'workspace.financialReport.filters.applying',
                                      )
                                    : translate(
                                          locale,
                                          'workspace.financialReport.filters.apply',
                                      )}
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
                                {translate(
                                    locale,
                                    'workspace.financialReport.filters.clear',
                                )}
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
                                {translate(
                                    locale,
                                    'workspace.financialReport.exportCsv',
                                )}
                            </a>
                        </div>
                    </form>
                </BusinessTaskSection>

                <section className="space-y-3">
                    <h2 className="font-semibold">
                        {translate(
                            locale,
                            'workspace.financialReport.summary.title',
                        )}
                    </h2>
                    {summary.length === 0 ? (
                        <div className="rounded-xl border p-8 text-center">
                            <Wallet className="mx-auto mb-3 size-9 text-muted-foreground" />
                            <p className="font-medium">
                                {translate(
                                    locale,
                                    'workspace.financialReport.summary.empty.title',
                                )}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'workspace.financialReport.summary.empty.description',
                                )}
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
                                                    {translate(
                                                        locale,
                                                        'workspace.financialReport.summary.incomeNet',
                                                    )}
                                                </dt>
                                                <dd className="font-medium tabular-nums">
                                                    {formatReportAmount(
                                                        item.incomeTotal,
                                                        item.currency,
                                                    )}
                                                </dd>
                                            </div>
                                            <div className="flex items-center justify-between gap-4">
                                                <dt className="text-muted-foreground">
                                                    {translate(
                                                        locale,
                                                        'workspace.financialReport.summary.expenseNet',
                                                    )}
                                                </dt>
                                                <dd className="font-medium tabular-nums">
                                                    {formatReportAmount(
                                                        item.expenseTotal,
                                                        item.currency,
                                                    )}
                                                </dd>
                                            </div>
                                            <div className="flex items-center justify-between gap-4 border-t pt-3">
                                                <dt className="font-semibold">
                                                    {translate(
                                                        locale,
                                                        'workspace.financialReport.summary.net',
                                                    )}
                                                </dt>
                                                <dd className="font-bold tabular-nums">
                                                    {formatReportAmount(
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
                    <h2
                        id="financial-report-categories-heading"
                        data-lenya-tour-target="financial-reports-results"
                        className="font-semibold"
                    >
                        {translate(
                            locale,
                            'workspace.financialReport.categories.title',
                        )}
                    </h2>
                    {categories.length === 0 ? (
                        <div className="rounded-xl border p-6 text-center text-sm text-muted-foreground">
                            {translate(
                                locale,
                                'workspace.financialReport.categories.empty',
                            )}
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
                                                    {translate(
                                                        locale,
                                                        'workspace.financialReport.item.type',
                                                    )}
                                                </dt>
                                                <dd className="mt-1">
                                                    {translate(
                                                        locale,
                                                        item.type === 'income'
                                                            ? 'workspace.financialReport.item.income'
                                                            : 'workspace.financialReport.item.expense',
                                                    )}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt className="text-xs text-muted-foreground">
                                                    {translate(
                                                        locale,
                                                        'workspace.financialReport.item.currency',
                                                    )}
                                                </dt>
                                                <dd className="mt-1">
                                                    {item.currency}
                                                </dd>
                                            </div>
                                            <div className="col-span-2 rounded-lg bg-muted/40 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    {translate(
                                                        locale,
                                                        'workspace.financialReport.item.netAmount',
                                                    )}
                                                </dt>
                                                <dd className="mt-1 font-semibold tabular-nums">
                                                    {formatReportAmount(
                                                        item.total,
                                                        item.currency,
                                                    )}
                                                </dd>
                                            </div>
                                        </dl>
                                    </article>
                                ))}
                            </div>
                            <div className="hidden max-h-[34rem] overflow-auto rounded-xl border md:block">
                                <table
                                    aria-labelledby="financial-report-categories-heading"
                                    className="w-full min-w-[520px] text-start text-sm"
                                >
                                    <thead className="sticky top-0 z-10 bg-muted/50">
                                        <tr>
                                            <th scope="col" className="p-3">
                                                {translate(
                                                    locale,
                                                    'workspace.financialReport.table.category',
                                                )}
                                            </th>
                                            <th scope="col" className="p-3">
                                                {translate(
                                                    locale,
                                                    'workspace.financialReport.item.type',
                                                )}
                                            </th>
                                            <th scope="col" className="p-3">
                                                {translate(
                                                    locale,
                                                    'workspace.financialReport.item.currency',
                                                )}
                                            </th>
                                            <th scope="col" className="p-3">
                                                {translate(
                                                    locale,
                                                    'workspace.financialReport.item.netAmount',
                                                )}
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
                                                    {translate(
                                                        locale,
                                                        item.type === 'income'
                                                            ? 'workspace.financialReport.item.income'
                                                            : 'workspace.financialReport.item.expense',
                                                    )}
                                                </td>
                                                <td className="p-3">
                                                    {item.currency}
                                                </td>
                                                <td className="p-3 font-medium tabular-nums">
                                                    {formatReportAmount(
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

                <p className="text-xs leading-6 text-muted-foreground">
                    {translate(locale, 'workspace.financialReport.note')}
                </p>
            </div>
        </>
    );
}
