import { Activity, ArrowDownLeft, ArrowUpRight, Wallet } from 'lucide-react';
import { usePage } from '@inertiajs/react';
import { formatCurrencyAmountInLocale } from '@/lib/finance';
import {
    formatLocaleDate,
    formatLocaleDateTime,
    normalizeLocale,
    translate,
    type LenyaLocale,
} from '@/lib/locale';

import {
    FinanceShell,
    MetricCard,
    SectionCard,
} from '@/components/verticals/personal-finance/finance-kit';

type Summary = {
    currency: string;
    incomeTotal: string;
    expenseTotal: string;
    netTotal: string;
};

type Account = {
    id: number;
    name: string;
    type: string;
    currency: string;
    isActive: boolean;
    balance: string;
    isShared?: boolean;
    sourceWorkspaces?: string[];
};

type Transaction = {
    id: number;
    type: 'income' | 'expense' | 'transfer' | 'reversal';
    amount: string;
    currency: string;
    description: string | null;
    occurredAt: string;
    categoryName: string | null;
    accountName: string | null;
    workspaceName?: string | null;
};

type Budget = {
    id: number;
    name: string;
    categoryName: string;
    targetAmount: string;
    actualAmount: string;
    currency: string;
    startsOn: string;
    endsOn: string;
};

type Props = {
    workspace: { id: number; name: string };
    includedWorkspaces: {
        id: number;
        name: string;
        type: 'personal' | 'business';
    }[];
    period: { from: string; to: string };
    summary: Summary[];
    accounts: Account[];
    recentTransactions: Transaction[];
    budgets: Budget[];
};

const transactionLabelKeys: Record<Transaction['type'], string> = {
    income: 'personalFinance.overview.transactionType.income',
    expense: 'personalFinance.overview.transactionType.expense',
    transfer: 'personalFinance.overview.transactionType.transfer',
    reversal: 'personalFinance.overview.transactionType.reversal',
};

const accountTypeKeys: Record<string, string> = {
    cash: 'personalFinance.overview.accountType.cash',
    bank: 'personalFinance.overview.accountType.bank',
    wallet: 'personalFinance.overview.accountType.wallet',
    other: 'personalFinance.overview.accountType.other',
};

function dateLabel(value: string, locale: LenyaLocale): string {
    return formatLocaleDate(value, locale);
}

export default function PersonalFinanceDashboard({
    workspace,
    includedWorkspaces,
    period,
    summary,
    accounts,
    recentTransactions,
    budgets,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const t = (
        key: string,
        replacements?: Readonly<Record<string, string | number>>,
    ) => translate(locale, key, replacements);

    return (
        <FinanceShell
            title={t('personalFinance.overview.title')}
            subtitle={t('personalFinance.overview.subtitle', {
                workspace: workspace.name,
            })}
            live
        >
            <section
                className="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3"
                data-lenya-tour-target="finance-overview"
            >
                {summary.flatMap((row) => [
                    <MetricCard
                        key={row.currency + '-income'}
                        label={t('personalFinance.overview.income', {
                            currency: row.currency,
                        })}
                        value={formatCurrencyAmountInLocale(
                            row.incomeTotal,
                            row.currency,
                            locale,
                        )}
                        hint={t('personalFinance.overview.period', {
                            from: dateLabel(period.from, locale),
                            to: dateLabel(period.to, locale),
                        })}
                        tone="positive"
                        icon={<ArrowDownLeft className="size-5" />}
                    />,
                    <MetricCard
                        key={row.currency + '-expense'}
                        label={t('personalFinance.overview.expense', {
                            currency: row.currency,
                        })}
                        value={formatCurrencyAmountInLocale(
                            row.expenseTotal,
                            row.currency,
                            locale,
                        )}
                        hint={t('personalFinance.overview.refundHint')}
                        tone="warning"
                        icon={<ArrowUpRight className="size-5" />}
                    />,
                    <MetricCard
                        key={row.currency + '-net'}
                        label={t('personalFinance.overview.net', {
                            currency: row.currency,
                        })}
                        value={formatCurrencyAmountInLocale(
                            row.netTotal,
                            row.currency,
                            locale,
                        )}
                        hint={t('personalFinance.overview.netHint')}
                        icon={<Activity className="size-5" />}
                    />,
                ])}
                {summary.length === 0 && (
                    <div className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground sm:col-span-2 2xl:col-span-3">
                        {t('personalFinance.overview.emptyMonth')}
                    </div>
                )}
            </section>

            <section
                aria-label={t('personalFinance.overview.workspacesAria')}
                className="flex flex-wrap items-center gap-2 rounded-xl border bg-card p-4"
            >
                <span className="text-sm font-medium text-muted-foreground">
                    {t('personalFinance.overview.workspacesHeading')}
                </span>
                {includedWorkspaces.map((item) => (
                    <span
                        key={item.id}
                        className="rounded-full bg-muted px-3 py-1 text-xs font-medium"
                    >
                        {item.name}
                        {' · ' +
                            t(
                                item.type === 'personal'
                                    ? 'personalFinance.overview.workspacePersonal'
                                    : 'personalFinance.overview.workspaceBusiness',
                            )}
                    </span>
                ))}
            </section>

            <section className="grid gap-4 2xl:grid-cols-2">
                <SectionCard
                    title={t('personalFinance.overview.accountsTitle')}
                    description={t(
                        'personalFinance.overview.accountsDescription',
                    )}
                >
                    {accounts.length ? (
                        <div className="divide-y">
                            {accounts.map((account) => (
                                <div
                                    key={account.id}
                                    className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                                >
                                    <div className="flex min-w-0 items-center gap-3">
                                        <div className="rounded-lg bg-primary/10 p-2 text-primary">
                                            <Wallet className="size-4" />
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate font-medium">
                                                {account.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {accountTypeKeys[account.type]
                                                    ? t(
                                                          accountTypeKeys[
                                                              account.type
                                                          ],
                                                      )
                                                    : account.type}
                                                {account.isShared
                                                    ? ' · ' +
                                                      t(
                                                          'personalFinance.overview.accountShared',
                                                      )
                                                    : ''}
                                                {!account.isActive
                                                    ? ' · ' +
                                                      t(
                                                          'personalFinance.overview.accountInactive',
                                                      )
                                                    : ''}
                                            </p>
                                            {account.sourceWorkspaces &&
                                                account.sourceWorkspaces
                                                    .length > 0 && (
                                                    <p className="mt-1 truncate text-xs text-muted-foreground">
                                                        {t(
                                                            'personalFinance.overview.accountSourceWorkspaces',
                                                            {
                                                                workspaces:
                                                                    new Intl.ListFormat(
                                                                        locale,
                                                                    ).format(
                                                                        account.sourceWorkspaces,
                                                                    ),
                                                            },
                                                        )}
                                                    </p>
                                                )}
                                        </div>
                                    </div>
                                    <span className="shrink-0 text-sm font-semibold tabular-nums">
                                        {formatCurrencyAmountInLocale(
                                            account.balance,
                                            account.currency,
                                            locale,
                                        )}
                                    </span>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            {t('personalFinance.overview.accountsEmpty')}
                        </p>
                    )}
                </SectionCard>

                <SectionCard
                    title={t('personalFinance.overview.budgetsTitle')}
                    description={t(
                        'personalFinance.overview.budgetsDescription',
                    )}
                >
                    {budgets.length ? (
                        <div className="divide-y">
                            {budgets.map((budget) => (
                                <div
                                    key={budget.id}
                                    className="space-y-2 py-3 first:pt-0 last:pb-0"
                                >
                                    <div className="flex items-center justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="truncate font-medium">
                                                {budget.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {budget.categoryName}
                                            </p>
                                        </div>
                                        <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                            {formatCurrencyAmountInLocale(
                                                budget.actualAmount,
                                                budget.currency,
                                                locale,
                                            )}{' '}
                                            /{' '}
                                            {formatCurrencyAmountInLocale(
                                                budget.targetAmount,
                                                budget.currency,
                                                locale,
                                            )}
                                        </span>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {t(
                                            'personalFinance.overview.budgetPeriod',
                                            {
                                                from: dateLabel(
                                                    budget.startsOn,
                                                    locale,
                                                ),
                                                to: dateLabel(
                                                    budget.endsOn,
                                                    locale,
                                                ),
                                            },
                                        )}
                                    </p>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            {t('personalFinance.overview.budgetsEmpty')}
                        </p>
                    )}
                </SectionCard>
            </section>

            <SectionCard
                title={t('personalFinance.overview.transactionsTitle')}
                description={t(
                    'personalFinance.overview.transactionsDescription',
                )}
            >
                {recentTransactions.length ? (
                    <div className="divide-y">
                        {recentTransactions.map((transaction) => (
                            <div
                                key={transaction.id}
                                className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium">
                                        {transaction.description ||
                                            t(
                                                transactionLabelKeys[
                                                    transaction.type
                                                ],
                                            )}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {transaction.workspaceName ??
                                            t(
                                                'personalFinance.overview.transactionWorkspacePersonal',
                                            )}
                                        {' · '}
                                        {transaction.categoryName ??
                                            transaction.accountName ??
                                            t(
                                                'personalFinance.overview.transactionCategoryUncategorized',
                                            )}
                                        {' · '}
                                        {formatLocaleDateTime(
                                            transaction.occurredAt,
                                            locale,
                                        )}
                                    </p>
                                </div>
                                <div className="flex items-center gap-3">
                                    <span className="font-semibold tabular-nums">
                                        {formatCurrencyAmountInLocale(
                                            transaction.amount,
                                            transaction.currency,
                                            locale,
                                        )}
                                    </span>
                                    <span className="rounded-full bg-muted px-2.5 py-1 text-xs">
                                        {t(
                                            transactionLabelKeys[
                                                transaction.type
                                            ],
                                        )}
                                    </span>
                                </div>
                            </div>
                        ))}
                    </div>
                ) : (
                    <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        {t('personalFinance.overview.transactionsEmpty')}
                    </p>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
