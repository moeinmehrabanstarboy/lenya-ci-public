import { Activity, ArrowDownLeft, ArrowUpRight, Wallet } from 'lucide-react';
import { formatCurrencyAmount } from '@/lib/finance';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';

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

const transactionLabels: Record<Transaction['type'], string> = {
    income: 'درآمد',
    expense: 'هزینه',
    transfer: 'انتقال',
    reversal: 'برگشت',
};

const accountTypeLabels: Record<string, string> = {
    cash: 'نقدی',
    bank: 'بانکی',
    wallet: 'کیف پول',
    other: 'سایر',
};

function dateLabel(value: string): string {
    return formatPersianDate(value);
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
    return (
        <FinanceShell
            title="نمای کلی مالی"
            subtitle={
                'نمای مالی فضای شخصی «' +
                workspace.name +
                '» با احتساب درآمد و هزینه همه کسب‌وکارهای متعلق به شما'
            }
            live
        >
            <section className="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3">
                {summary.flatMap((row) => [
                    <MetricCard
                        key={row.currency + '-income'}
                        label={'درآمد ماه جاری · ' + row.currency}
                        value={formatCurrencyAmount(
                            row.incomeTotal,
                            row.currency,
                        )}
                        hint={
                            dateLabel(period.from) +
                            ' تا ' +
                            dateLabel(period.to)
                        }
                        tone="positive"
                        icon={<ArrowDownLeft className="size-5" />}
                    />,
                    <MetricCard
                        key={row.currency + '-expense'}
                        label={'هزینه ماه جاری · ' + row.currency}
                        value={formatCurrencyAmount(
                            row.expenseTotal,
                            row.currency,
                        )}
                        hint="پس از کسر برگشت‌های ثبت‌شده"
                        tone="warning"
                        icon={<ArrowUpRight className="size-5" />}
                    />,
                    <MetricCard
                        key={row.currency + '-net'}
                        label={'خالص جریان · ' + row.currency}
                        value={formatCurrencyAmount(row.netTotal, row.currency)}
                        hint="درآمد منهای هزینه"
                        icon={<Activity className="size-5" />}
                    />,
                ])}
                {summary.length === 0 && (
                    <div className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground sm:col-span-2 2xl:col-span-3">
                        هنوز تراکنش مالی در ماه جاری ثبت نشده است.
                    </div>
                )}
            </section>

            <section
                aria-label="فضاهای کاری لحاظ‌شده در نمای مالی"
                className="flex flex-wrap items-center gap-2 rounded-xl border bg-card p-4"
            >
                <span className="text-sm font-medium text-muted-foreground">
                    فضاهای لحاظ‌شده در این گزارش:
                </span>
                {includedWorkspaces.map((item) => (
                    <span
                        key={item.id}
                        className="rounded-full bg-muted px-3 py-1 text-xs font-medium"
                    >
                        {item.name}
                        {item.type === 'personal' ? ' · شخصی' : ' · کسب‌وکار'}
                    </span>
                ))}
            </section>

            <section className="grid gap-4 2xl:grid-cols-2">
                <SectionCard
                    title="حساب‌های مالی یکپارچه"
                    description="هر حساب بانکی مشترک فقط یک‌بار نمایش داده می‌شود؛ مانده از همه کسب‌وکارهای متعلق به شما محاسبه می‌شود و ارزها با هم جمع نمی‌شوند."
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
                                                {accountTypeLabels[
                                                    account.type
                                                ] ?? account.type}
                                                {account.isShared
                                                    ? ' · مشترک بین فضاها'
                                                    : ''}
                                                {!account.isActive
                                                    ? ' · غیرفعال'
                                                    : ''}
                                            </p>
                                            {account.sourceWorkspaces &&
                                                account.sourceWorkspaces.length > 0 && (
                                                    <p className="mt-1 truncate text-xs text-muted-foreground">
                                                        فضاهای متصل: {account.sourceWorkspaces.join('، ')}
                                                    </p>
                                                )}
                                        </div>
                                    </div>
                                    <span className="shrink-0 text-sm font-semibold tabular-nums">
                                        {formatCurrencyAmount(
                                            account.balance,
                                            account.currency,
                                        )}
                                    </span>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            هنوز حساب مالی ایجاد نشده است.
                        </p>
                    )}
                </SectionCard>

                <SectionCard
                    title="بودجه‌های فعال"
                    description="مصرف واقعی از تراکنش‌های دفترکل و در محدوده دوره هر بودجه محاسبه می‌شود."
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
                                            {formatCurrencyAmount(
                                                budget.actualAmount,
                                                budget.currency,
                                            )}{' '}
                                            /{' '}
                                            {formatCurrencyAmount(
                                                budget.targetAmount,
                                                budget.currency,
                                            )}
                                        </span>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {dateLabel(budget.startsOn)} تا{' '}
                                        {dateLabel(budget.endsOn)}
                                    </p>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            بودجه فعالی برای نمایش وجود ندارد.
                        </p>
                    )}
                </SectionCard>
            </section>

            <SectionCard
                title="تراکنش‌های اخیر"
                description="آخرین درآمدها و هزینه‌های ثبت‌شده در فضای شخصی و کسب‌وکارهای متعلق به شما"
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
                                            transactionLabels[transaction.type]}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {transaction.workspaceName ??
                                            'فضای شخصی'}
                                        {' · '}
                                        {transaction.categoryName ??
                                            transaction.accountName ??
                                            'بدون دسته'}
                                        {' · '}
                                        {formatPersianDateTime(
                                            transaction.occurredAt,
                                        )}
                                    </p>
                                </div>
                                <div className="flex items-center gap-3">
                                    <span className="font-semibold tabular-nums">
                                        {formatCurrencyAmount(
                                            transaction.amount,
                                            transaction.currency,
                                        )}
                                    </span>
                                    <span className="rounded-full bg-muted px-2.5 py-1 text-xs">
                                        {transactionLabels[transaction.type]}
                                    </span>
                                </div>
                            </div>
                        ))}
                    </div>
                ) : (
                    <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        هنوز تراکنشی ثبت نشده است.
                    </p>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
