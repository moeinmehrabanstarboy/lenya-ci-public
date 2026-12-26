import { useMemo, useRef, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CalendarClock,
    CheckCircle2,
    Plus,
    SlidersHorizontal,
    Wallet,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { FinancialCategoryPicker } from '@/components/verticals/personal-finance/financial-category-picker';
import { MoneyInput } from '@/components/ui/money-input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import {
    FinanceShell,
    MetricCard,
    ProgressLine,
    SectionCard,
} from '@/components/verticals/personal-finance/finance-kit';
import {
    decimalFromUnits,
    decimalUnits as toUnits,
    formatCurrencyAmountInLocale,
    percentOfAmount,
} from '@/lib/finance';
import {
    daysInPersianMonth,
    getTehranTodayPersianParts,
    persianToGregorianDate,
} from '@/lib/persian-calendar';
import {
    formatLocaleDate,
    normalizeLocale,
    translate,
    type LenyaLocale,
} from '@/lib/locale';

type Category = {
    id: number;
    name: string;
    type: 'expense';
    icon?: string | null;
    color?: string | null;
    is_system?: boolean;
};
type Budget = {
    id: number;
    name: string;
    categoryName: string;
    branchName: string | null;
    targetAmount: string;
    actualAmount: string;
    currency: string;
    startsOn: string;
    endsOn: string;
    isActive: boolean;
};
type Props = {
    workspace: { id: number; name: string };
    budgets: Budget[];
    categories: Category[];
    currencies: string[];
};

function formatDate(value: string, locale: LenyaLocale): string {
    return formatLocaleDate(value, locale);
}

function monthStart(locale: LenyaLocale): string {
    if (locale === 'fa') {
        const current = getTehranTodayPersianParts();
        return current
            ? (persianToGregorianDate(current.year, current.month, 1) ?? '')
            : '';
    }

    const today = new Date();
    const date = new Date(today.getFullYear(), today.getMonth(), 1);
    return [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');
}

function monthEnd(locale: LenyaLocale): string {
    if (locale === 'fa') {
        const current = getTehranTodayPersianParts();
        if (!current) return '';
        const lastDay = daysInPersianMonth(current.year, current.month);
        return (
            persianToGregorianDate(current.year, current.month, lastDay) ?? ''
        );
    }

    const today = new Date();
    const date = new Date(today.getFullYear(), today.getMonth() + 1, 0);
    return [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');
}

function usagePercent(actual: string, target: string): number {
    return percentOfAmount(actual, target);
}

export default function PersonalFinanceBudgets({
    workspace,
    budgets,
    categories,
    currencies,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const t = (
        key: string,
        replacements?: Readonly<Record<string, string | number>>,
    ) => translate(locale, key, replacements);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const percentFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
        {
            style: 'percent',
            maximumFractionDigits: 1,
        },
    );
    const [showForm, setShowForm] = useState(false);
    const [updatingBudgetId, setUpdatingBudgetId] = useState<number | null>(
        null,
    );
    const statusMutationRef = useRef(false);
    const [statusFeedback, setStatusFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);
    const activeBudgets = useMemo(
        () => budgets.filter((budget) => budget.isActive),
        [budgets],
    );
    const exceededBudgets = useMemo(
        () =>
            activeBudgets.filter(
                (budget) =>
                    toUnits(budget.actualAmount) > toUnits(budget.targetAmount),
            ),
        [activeBudgets],
    );
    const form = useForm({
        name: '',
        category_id: '',
        target_amount: '',
        currency: currencies[0] ?? '',
        starts_on: monthStart(locale),
        ends_on: monthEnd(locale),
    });

    const openForm = () => {
        form.reset();
        form.setData({
            name: '',
            category_id: '',
            target_amount: '',
            currency: currencies[0] ?? '',
            starts_on: monthStart(locale),
            ends_on: monthEnd(locale),
        });
        form.clearErrors();
        setShowForm(true);
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            category_id: Number(data.category_id),
            currency: data.currency.trim().toUpperCase(),
        }));
        form.post('/personal-finance/budgets', {
            onSuccess: () => {
                form.reset();
                setShowForm(false);
            },
        });
    };

    const toggleStatus = (budget: Budget) => {
        if (statusMutationRef.current) return;

        const message = t(
            budget.isActive
                ? 'personalFinance.budgets.status.confirmArchive'
                : 'personalFinance.budgets.status.confirmReactivate',
            { name: budget.name },
        );

        if (!window.confirm(message)) return;

        statusMutationRef.current = true;
        setUpdatingBudgetId(budget.id);
        setStatusFeedback({
            type: 'status',
            message: t('personalFinance.budgets.status.pending'),
        });
        router.patch(
            '/personal-finance/budgets/' + budget.id + '/status',
            {
                is_active: !budget.isActive,
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setStatusFeedback({
                        type: 'status',
                        message: budget.isActive
                            ? t('personalFinance.budgets.status.archived')
                            : t('personalFinance.budgets.status.reactivated'),
                    }),
                onError: () =>
                    setStatusFeedback({
                        type: 'alert',
                        message: t('personalFinance.budgets.status.error'),
                    }),
                onFinish: () => {
                    statusMutationRef.current = false;
                    setUpdatingBudgetId(null);
                },
            },
        );
    };

    return (
        <FinanceShell
            title={t('personalFinance.budgets.title')}
            subtitle={t('personalFinance.budgets.subtitle', {
                workspace: workspace.name,
            })}
            active="/personal-finance/budgets"
            live
            actions={
                <Button
                    onClick={openForm}
                    data-lenya-tour-target="finance-budgets-create"
                >
                    <Plus className="size-4" />{' '}
                    {t('personalFinance.budgets.action.create')}
                </Button>
            }
        >
            <section
                className="grid gap-3 sm:grid-cols-3"
                data-lenya-tour-target="finance-budgets-overview"
            >
                <MetricCard
                    label={t('personalFinance.budgets.metric.total')}
                    value={String(budgets.length)}
                    hint={t('personalFinance.budgets.metric.totalHint')}
                    icon={<SlidersHorizontal className="size-5" />}
                />
                <MetricCard
                    label={t('personalFinance.budgets.metric.active')}
                    value={String(activeBudgets.length)}
                    hint={t('personalFinance.budgets.metric.activeHint')}
                    tone="positive"
                    icon={<CheckCircle2 className="size-5" />}
                />
                <MetricCard
                    label={t('personalFinance.budgets.metric.exceeded')}
                    value={String(exceededBudgets.length)}
                    hint={t('personalFinance.budgets.metric.exceededHint')}
                    tone={exceededBudgets.length > 0 ? 'warning' : 'default'}
                    icon={<AlertTriangle className="size-5" />}
                />
            </section>

            {statusFeedback && (
                <p
                    role={statusFeedback.type}
                    aria-live={
                        statusFeedback.type === 'alert' ? 'assertive' : 'polite'
                    }
                    aria-atomic="true"
                    className="rounded-lg border bg-muted/40 px-4 py-3 text-sm"
                >
                    {statusFeedback.message}
                </p>
            )}

            {showForm && (
                <SectionCard
                    title={t('personalFinance.budgets.form.createTitle')}
                    description={t('personalFinance.budgets.form.description')}
                >
                    {categories.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-5 text-sm text-muted-foreground">
                            {t(
                                'personalFinance.budgets.form.noExpenseCategories',
                            )}{' '}
                            <Link
                                className="font-medium text-primary underline"
                                href="/personal-finance/transactions"
                            >
                                {t(
                                    'personalFinance.budgets.form.noExpenseCategoriesLink',
                                )}
                            </Link>{' '}
                            {t(
                                'personalFinance.budgets.form.noExpenseCategoriesHint',
                            )}
                        </div>
                    ) : (
                        <form
                            onSubmit={submit}
                            className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                        >
                            <label className="space-y-1 text-sm">
                                {t('personalFinance.budgets.field.name')}
                                <Input
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    maxLength={120}
                                    required
                                    placeholder={t(
                                        'personalFinance.budgets.field.namePlaceholder',
                                    )}
                                />
                            </label>
                            <div className="sm:col-span-2 lg:col-span-3">
                                <FinancialCategoryPicker
                                    categories={categories}
                                    type="expense"
                                    value={form.data.category_id}
                                    onChange={(value) =>
                                        form.setData('category_id', value)
                                    }
                                    disabled={form.processing}
                                />
                            </div>
                            <label className="space-y-1 text-sm">
                                {t('personalFinance.budgets.field.target')}
                                <MoneyInput
                                    value={form.data.target_amount}
                                    onValueChange={(value) =>
                                        form.setData('target_amount', value)
                                    }
                                    currency={form.data.currency}
                                    min="0.0001"
                                    required
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                {t('personalFinance.budgets.field.currency')}
                                <Input
                                    value={form.data.currency}
                                    onChange={(event) =>
                                        form.setData(
                                            'currency',
                                            event.target.value
                                                .toUpperCase()
                                                .slice(0, 3),
                                        )
                                    }
                                    maxLength={3}
                                    minLength={3}
                                    required
                                    placeholder={currencies[0] ?? 'EUR'}
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                {t('personalFinance.budgets.field.startDate')}
                                <PersianDateInput
                                    type="date"
                                    value={form.data.starts_on}
                                    onChange={(event) =>
                                        form.setData(
                                            'starts_on',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                {t('personalFinance.budgets.field.endDate')}
                                <PersianDateInput
                                    type="date"
                                    min={form.data.starts_on}
                                    value={form.data.ends_on}
                                    onChange={(event) =>
                                        form.setData(
                                            'ends_on',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                            </label>
                            {Object.values(form.errors).length > 0 && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive sm:col-span-2 lg:col-span-3"
                                >
                                    {Object.values(form.errors).join(' · ')}
                                </p>
                            )}
                            <div className="flex items-end gap-2 sm:col-span-2 lg:col-span-3">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    {form.processing
                                        ? t(
                                              'personalFinance.budgets.form.saving',
                                          )
                                        : t(
                                              'personalFinance.budgets.form.save',
                                          )}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setShowForm(false)}
                                >
                                    {t('personalFinance.budgets.form.cancel')}
                                </Button>
                            </div>
                        </form>
                    )}
                </SectionCard>
            )}

            <SectionCard
                title={t('personalFinance.budgets.list.title')}
                description={t('personalFinance.budgets.list.description', {
                    count: numberFormatter.format(budgets.length),
                })}
            >
                {budgets.length > 0 ? (
                    <div
                        className="space-y-4"
                        data-lenya-tour-target="finance-budgets-list"
                    >
                        {budgets.map((budget) => {
                            const percent = usagePercent(
                                budget.actualAmount,
                                budget.targetAmount,
                            );
                            const remaining =
                                toUnits(budget.targetAmount) -
                                toUnits(budget.actualAmount);
                            const exceeded = remaining < 0n;
                            const remainingText = formatCurrencyAmountInLocale(
                                decimalFromUnits(
                                    exceeded ? -remaining : remaining,
                                ),
                                budget.currency,
                                locale,
                            );
                            return (
                                <article
                                    key={budget.id}
                                    className="space-y-3 rounded-xl border p-4"
                                >
                                    <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="font-semibold">
                                                    {budget.name}
                                                </h3>
                                                <span className="rounded-full bg-muted px-2.5 py-1 text-xs">
                                                    {budget.isActive
                                                        ? t(
                                                              'personalFinance.budgets.status.active',
                                                          )
                                                        : t(
                                                              'personalFinance.budgets.status.inactive',
                                                          )}
                                                </span>
                                            </div>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {budget.categoryName}
                                                {budget.branchName
                                                    ? ' · ' + budget.branchName
                                                    : ''}
                                            </p>
                                            <p className="mt-1 flex items-center gap-1 text-xs text-muted-foreground">
                                                <CalendarClock className="size-3.5" />{' '}
                                                {t(
                                                    'personalFinance.budgets.period',
                                                    {
                                                        from: formatDate(
                                                            budget.startsOn,
                                                            locale,
                                                        ),
                                                        to: formatDate(
                                                            budget.endsOn,
                                                            locale,
                                                        ),
                                                    },
                                                )}
                                            </p>
                                        </div>
                                        <div className="text-left">
                                            <p
                                                className="text-lg font-bold tabular-nums"
                                                dir="ltr"
                                            >
                                                {percentFormatter.format(
                                                    percent / 100,
                                                )}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {budget.isActive
                                                    ? t(
                                                          'personalFinance.budgets.usage.active',
                                                      )
                                                    : t(
                                                          'personalFinance.budgets.usage.archived',
                                                      )}
                                            </p>
                                        </div>
                                    </div>
                                    <ProgressLine
                                        value={percent}
                                        label={t(
                                            'personalFinance.budgets.usage.progress',
                                            { name: budget.name },
                                        )}
                                        color={
                                            exceeded
                                                ? 'bg-destructive'
                                                : percent >= 80
                                                  ? 'bg-amber-500'
                                                  : 'bg-primary'
                                        }
                                    />
                                    <div className="grid gap-2 text-sm sm:grid-cols-3">
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                {t(
                                                    'personalFinance.budgets.amount.actual',
                                                )}
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatCurrencyAmountInLocale(
                                                    budget.actualAmount,
                                                    budget.currency,
                                                    locale,
                                                )}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                {t(
                                                    'personalFinance.budgets.amount.target',
                                                )}
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatCurrencyAmountInLocale(
                                                    budget.targetAmount,
                                                    budget.currency,
                                                    locale,
                                                )}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                {exceeded
                                                    ? t(
                                                          'personalFinance.budgets.amount.exceeded',
                                                      )
                                                    : t(
                                                          'personalFinance.budgets.amount.remaining',
                                                      )}
                                            </p>
                                            <p
                                                className={
                                                    'mt-1 font-semibold tabular-nums ' +
                                                    (exceeded
                                                        ? 'text-destructive'
                                                        : 'text-foreground')
                                                }
                                            >
                                                {remainingText}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex justify-end border-t pt-3">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={updatingBudgetId !== null}
                                            onClick={() => toggleStatus(budget)}
                                        >
                                            <Wallet className="size-4" />{' '}
                                            {updatingBudgetId === budget.id
                                                ? t(
                                                      'personalFinance.budgets.action.saving',
                                                  )
                                                : budget.isActive
                                                  ? t(
                                                        'personalFinance.budgets.action.archive',
                                                    )
                                                  : t(
                                                        'personalFinance.budgets.action.reactivate',
                                                    )}
                                        </Button>
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                ) : (
                    <div
                        className="rounded-xl border border-dashed p-8 text-center"
                        data-lenya-tour-target="finance-budgets-list"
                    >
                        <SlidersHorizontal className="mx-auto size-7 text-muted-foreground" />
                        <p className="mt-3 font-medium">
                            {t('personalFinance.budgets.empty.title')}
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('personalFinance.budgets.empty.description')}
                        </p>
                        <Button className="mt-4" onClick={openForm}>
                            <Plus className="size-4" />{' '}
                            {t('personalFinance.budgets.empty.action')}
                        </Button>
                    </div>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
