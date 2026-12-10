import { useMemo, useRef, useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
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
    formatCurrencyAmount,
    percentOfAmount,
} from '@/lib/finance';
import {
    daysInPersianMonth,
    formatPersianDate,
    getTehranTodayPersianParts,
    persianToGregorianDate,
} from '@/lib/persian-calendar';

type Category = { id: number; name: string };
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

function formatDate(value: string): string {
    return formatPersianDate(value);
}

function monthStart(): string {
    const current = getTehranTodayPersianParts();
    return current
        ? (persianToGregorianDate(current.year, current.month, 1) ?? '')
        : '';
}

function monthEnd(): string {
    const current = getTehranTodayPersianParts();
    if (!current) return '';
    const lastDay = daysInPersianMonth(current.year, current.month);
    return persianToGregorianDate(current.year, current.month, lastDay) ?? '';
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
        starts_on: monthStart(),
        ends_on: monthEnd(),
    });

    const openForm = () => {
        form.reset();
        form.setData({
            name: '',
            category_id: '',
            target_amount: '',
            currency: currencies[0] ?? '',
            starts_on: monthStart(),
            ends_on: monthEnd(),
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

        const message = budget.isActive
            ? 'بودجه «' +
              budget.name +
              '» بایگانی شود؟ داده‌های مصرف و سابقه آن حفظ می‌شوند.'
            : 'بودجه «' + budget.name + '» دوباره فعال شود؟';

        if (!window.confirm(message)) return;

        statusMutationRef.current = true;
        setUpdatingBudgetId(budget.id);
        setStatusFeedback({
            type: 'status',
            message: 'در حال تغییر وضعیت بودجه…',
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
                            ? 'بودجه بایگانی شد.'
                            : 'بودجه دوباره فعال شد.',
                    }),
                onError: () =>
                    setStatusFeedback({
                        type: 'alert',
                        message:
                            'تغییر وضعیت بودجه انجام نشد. وضعیت و دسترسی را بررسی کنید.',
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
            title="بودجه‌بندی"
            subtitle={
                'بودجه‌های فضای شخصی «' +
                workspace.name +
                '» با مصرف محاسبه‌شده از دفترکل.'
            }
            active="/personal-finance/budgets"
            live
            actions={
                <Button onClick={openForm}>
                    <Plus className="size-4" /> بودجه جدید
                </Button>
            }
        >
            <section className="grid gap-3 sm:grid-cols-3">
                <MetricCard
                    label="کل بودجه‌ها"
                    value={String(budgets.length)}
                    hint="بودجه‌های ثبت‌شده"
                    icon={<SlidersHorizontal className="size-5" />}
                />
                <MetricCard
                    label="بودجه‌های فعال"
                    value={String(activeBudgets.length)}
                    hint="در حال پایش"
                    tone="positive"
                    icon={<CheckCircle2 className="size-5" />}
                />
                <MetricCard
                    label="عبور از سقف"
                    value={String(exceededBudgets.length)}
                    hint="نیازمند بازبینی"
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
                    title="ساخت بودجه جدید"
                    description="مصرف بودجه از تراکنش‌های هزینه در دسته و بازه انتخابی محاسبه می‌شود؛ ارزهای متفاوت با هم جمع نمی‌شوند."
                >
                    {categories.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-5 text-sm text-muted-foreground">
                            هنوز دسته‌بندی هزینه فعالی ندارید. ابتدا در{' '}
                            <Link
                                className="font-medium text-primary underline"
                                href="/personal-finance/transactions"
                            >
                                صفحه تراکنش‌ها
                            </Link>{' '}
                            یک دسته هزینه ایجاد کنید.
                        </div>
                    ) : (
                        <form
                            onSubmit={submit}
                            className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                        >
                            <label className="space-y-1 text-sm">
                                عنوان بودجه
                                <Input
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    maxLength={120}
                                    required
                                    placeholder="مثلاً هزینه‌های خانه"
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                دسته هزینه
                                <select
                                    className="h-10 w-full rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    value={form.data.category_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'category_id',
                                            event.target.value,
                                        )
                                    }
                                    required
                                >
                                    <option value="">انتخاب دسته</option>
                                    {categories.map((category) => (
                                        <option
                                            key={category.id}
                                            value={category.id}
                                        >
                                            {category.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                سقف بودجه
                                <Input
                                    type="number"
                                    inputMode="decimal"
                                    min="0.0001"
                                    step="0.0001"
                                    value={form.data.target_amount}
                                    onChange={(event) =>
                                        form.setData(
                                            'target_amount',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    placeholder="0.00"
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                واحد پول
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
                                شروع دوره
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
                                پایان دوره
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
                                        ? 'در حال ذخیره…'
                                        : 'ذخیره بودجه'}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setShowForm(false)}
                                >
                                    انصراف
                                </Button>
                            </div>
                        </form>
                    )}
                </SectionCard>
            )}

            <SectionCard
                title="بودجه‌های شخصی"
                description={
                    budgets.length + ' بودجه ثبت‌شده · مبالغ به تفکیک ارز'
                }
            >
                {budgets.length > 0 ? (
                    <div className="space-y-4">
                        {budgets.map((budget) => {
                            const percent = usagePercent(
                                budget.actualAmount,
                                budget.targetAmount,
                            );
                            const remaining =
                                toUnits(budget.targetAmount) -
                                toUnits(budget.actualAmount);
                            const exceeded = remaining < 0n;
                            const remainingText = formatCurrencyAmount(
                                decimalFromUnits(
                                    exceeded ? -remaining : remaining,
                                ),
                                budget.currency,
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
                                                        ? 'فعال'
                                                        : 'بایگانی‌شده'}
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
                                                {formatDate(budget.startsOn)} تا{' '}
                                                {formatDate(budget.endsOn)}
                                            </p>
                                        </div>
                                        <div className="text-left">
                                            <p
                                                className="text-lg font-bold tabular-nums"
                                                dir="ltr"
                                            >
                                                {new Intl.NumberFormat(
                                                    'fa-IR',
                                                    {
                                                        maximumFractionDigits: 1,
                                                    },
                                                ).format(percent)}
                                                ٪
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {budget.isActive
                                                    ? 'مصرف بودجه'
                                                    : 'آخرین مصرف ثبت‌شده'}
                                            </p>
                                        </div>
                                    </div>
                                    <ProgressLine
                                        value={percent}
                                        label={'مصرف بودجه ' + budget.name}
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
                                                مصرف واقعی
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatCurrencyAmount(
                                                    budget.actualAmount,
                                                    budget.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                سقف تعیین‌شده
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatCurrencyAmount(
                                                    budget.targetAmount,
                                                    budget.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                {exceeded
                                                    ? 'بیش از سقف'
                                                    : 'باقی‌مانده'}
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
                                                ? 'در حال ذخیره…'
                                                : budget.isActive
                                                  ? 'بایگانی بودجه'
                                                  : 'فعال‌سازی مجدد'}
                                        </Button>
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                ) : (
                    <div className="rounded-xl border border-dashed p-8 text-center">
                        <SlidersHorizontal className="mx-auto size-7 text-muted-foreground" />
                        <p className="mt-3 font-medium">
                            هنوز بودجه‌ای ثبت نشده است.
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            برای شروع، یک دسته هزینه و سقف بودجه آن را انتخاب
                            کنید.
                        </p>
                        <Button className="mt-4" onClick={openForm}>
                            <Plus className="size-4" /> ساخت اولین بودجه
                        </Button>
                    </div>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
