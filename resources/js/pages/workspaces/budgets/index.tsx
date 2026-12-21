import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Plus, Target } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Input } from '@/components/ui/input';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import { FinancialCategoryPicker } from '@/components/verticals/personal-finance/financial-category-picker';
import { MoneyInput } from '@/components/ui/money-input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { Label } from '@/components/ui/label';
import { formatCurrencyAmount } from '@/lib/finance';
import { formatPersianDate } from '@/lib/persian-calendar';

type Option = { id: number; name: string };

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
    categories: Option[];
    branches: Option[];
    currencies: string[];
    canManage: boolean;
    canManageWorkspaceWide: boolean;
    today: string;
};

type BudgetForm = {
    name: string;
    category_id: string;
    target_amount: string;
    currency: string;
    starts_on: string;
    ends_on: string;
    branch_id: string;
};

export default function WorkspaceBudgets({
    workspace,
    budgets,
    categories,
    branches,
    currencies,
    canManage,
    canManageWorkspaceWide,
    today,
}: Props) {
    const statusMutationRef = useRef(false);
    const [pendingBudgetId, setPendingBudgetId] = useState<number | null>(null);
    const [statusFeedback, setStatusFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);
    const form = useForm<BudgetForm>({
        name: '',
        category_id: '',
        target_amount: '',
        currency: currencies[0] ?? '',
        starts_on: today,
        ends_on: today,
        branch_id: '',
    });

    function toggleBudgetStatus(budget: Budget) {
        if (statusMutationRef.current || pendingBudgetId !== null) return;

        const nextActive = !budget.isActive;
        const confirmation = nextActive
            ? 'بودجه «' + budget.name + '» دوباره فعال شود؟'
            : 'بودجه «' +
              budget.name +
              '» بایگانی شود؟ اطلاعات و سوابق مصرف آن حفظ می‌شوند.';

        if (!window.confirm(confirmation)) return;

        statusMutationRef.current = true;
        setPendingBudgetId(budget.id);
        setStatusFeedback({
            type: 'status',
            message: 'در حال تغییر وضعیت بودجه...',
        });
        router.patch(
            '/workspaces/' + workspace.id + '/budgets/' + budget.id,
            { is_active: nextActive },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setStatusFeedback({
                        type: 'status',
                        message: nextActive
                            ? 'بودجه با موفقیت فعال شد.'
                            : 'بودجه با موفقیت بایگانی شد.',
                    }),
                onError: () =>
                    setStatusFeedback({
                        type: 'alert',
                        message:
                            'تغییر وضعیت بودجه انجام نشد. وضعیت و مجوز دسترسی را بررسی کنید.',
                    }),
                onFinish: () => {
                    statusMutationRef.current = false;
                    setPendingBudgetId(null);
                },
            },
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/workspaces/' + workspace.id + '/budgets', {
            preserveScroll: true,
            onSuccess: () => {
                recordPlatformFeatureUse('workspace', 'financial.budget.create');
                form.reset('name', 'category_id', 'target_amount', 'branch_id');
            },
        });
    }

    return (
        <>
            <Head title={'بودجه‌بندی ـ ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--finance financial-command-page financial-command-page--budgets mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="relative isolate overflow-hidden rounded-3xl border border-slate-200/80 bg-gradient-to-br from-white via-white to-slate-50/90 p-5 shadow-sm sm:p-7 dark:border-slate-800 dark:from-slate-900 dark:via-slate-900 dark:to-slate-950">
                    <Link
                        href={
                            '/workspaces/' + workspace.id + '/financial-reports'
                        }
                        className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowRight className="size-4" />
                        بازگشت به گزارش مالی
                    </Link>
                    <h1 className="text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl dark:text-white">
                        بودجه‌بندی
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {workspace.name} ـ تعیین سقف هزینه برای دسته‌بندی‌ها و
                        بازه‌های مشخص
                    </p>
                </header>

                {statusFeedback && (
                    <p
                        role={statusFeedback.type}
                        aria-live={
                            statusFeedback.type === 'alert'
                                ? 'assertive'
                                : 'polite'
                        }
                        aria-atomic="true"
                        className="rounded-lg border bg-muted/40 px-4 py-3 text-sm"
                    >
                        {statusFeedback.message}
                    </p>
                )}
                {canManage && (
                    <BusinessTaskSection
                        className="budget-creation-panel"
                        title="تعریف بودجه جدید"
                    >
                        <form
                            onSubmit={submit}
                            className="grid gap-4 md:grid-cols-2 xl:grid-cols-3"
                        >
                            <div className="space-y-2">
                                <Label htmlFor="name">عنوان بودجه</Label>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    maxLength={120}
                                    required
                                />
                                <InputError message={form.errors.name} />
                            </div>

                            <div className="space-y-2">
                                <div className="space-y-2 sm:col-span-2">
                                    <FinancialCategoryPicker
                                        categories={categories.map(
                                            (category) => ({
                                                ...category,
                                                type: 'expense' as const,
                                            }),
                                        )}
                                        type="expense"
                                        value={form.data.category_id}
                                        onChange={(value) =>
                                            form.setData('category_id', value)
                                        }
                                        createUrl={
                                            '/workspaces/' +
                                            workspace.id +
                                            '/financial-categories'
                                        }
                                        canCreate={canManageWorkspaceWide}
                                        disabled={form.processing}
                                    />
                                </div>
                                <InputError message={form.errors.category_id} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="target_amount">سقف بودجه</Label>
                                <MoneyInput
                                    id="target_amount"
                                    value={form.data.target_amount}
                                    onValueChange={(value) =>
                                        form.setData('target_amount', value)
                                    }
                                    currency={form.data.currency}
                                    min="0.0001"
                                    required
                                    placeholder="مثلاً ۲٬۵۰۰٬۰۰۰"
                                />
                                <InputError
                                    message={form.errors.target_amount}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="currency">واحد پول</Label>
                                {currencies.length > 0 ? (
                                    <select
                                        id="currency"
                                        className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                        value={form.data.currency}
                                        onChange={(event) =>
                                            form.setData(
                                                'currency',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    >
                                        {currencies.map((currency) => (
                                            <option
                                                key={currency}
                                                value={currency}
                                            >
                                                {currency}
                                            </option>
                                        ))}
                                    </select>
                                ) : (
                                    <Input
                                        id="currency"
                                        value={form.data.currency}
                                        onChange={(event) =>
                                            form.setData(
                                                'currency',
                                                event.target.value
                                                    .toUpperCase()
                                                    .replace(/[^A-Z]/g, '')
                                                    .slice(0, 3),
                                            )
                                        }
                                        maxLength={3}
                                        placeholder="USD"
                                        required
                                    />
                                )}
                                <InputError message={form.errors.currency} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="starts_on">شروع دوره</Label>
                                <PersianDateInput
                                    id="starts_on"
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
                                <InputError message={form.errors.starts_on} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="ends_on">پایان دوره</Label>
                                <PersianDateInput
                                    id="ends_on"
                                    type="date"
                                    value={form.data.ends_on}
                                    onChange={(event) =>
                                        form.setData(
                                            'ends_on',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError message={form.errors.ends_on} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="branch_id">
                                    شعبه (اختیاری)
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
                                    {canManageWorkspaceWide && (
                                        <option value="">کل فضای کاری</option>
                                    )}
                                    {branches.map((branch) => (
                                        <option
                                            key={branch.id}
                                            value={branch.id}
                                        >
                                            {branch.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.branch_id} />
                            </div>

                            <div className="flex items-end">
                                <Button
                                    type="submit"
                                    disabled={
                                        form.processing ||
                                        categories.length === 0 ||
                                        (!canManageWorkspaceWide &&
                                            branches.length === 0)
                                    }
                                >
                                    <Plus className="ml-2 size-4" />
                                    ثبت بودجه
                                </Button>
                            </div>
                        </form>
                        {categories.length === 0 && (
                            <p className="mt-3 text-sm text-muted-foreground">
                                ابتدا در دفترکل یک دسته‌بندی هزینه ایجاد کنید.
                            </p>
                        )}
                    </BusinessTaskSection>
                )}

                <section className="space-y-3">
                    <h2 className="font-semibold">
                        بودجه‌ها ({budgets.length})
                    </h2>
                    {budgets.length === 0 ? (
                        <div className="rounded-xl border p-8 text-center">
                            <Target className="mx-auto mb-3 size-9 text-muted-foreground" />
                            <p className="font-medium">
                                هنوز بودجه‌ای تعریف نشده است.
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                با تعیین سقف هزینه، مصرف واقعی هر دسته را در
                                دوره‌ی انتخابی دنبال کنید.
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-3 md:grid-cols-2">
                            {budgets.map((budget) => (
                                <article
                                    key={budget.id}
                                    className="rounded-xl border p-4"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div>
                                            <h3
                                                className={
                                                    budget.isActive
                                                        ? 'font-semibold'
                                                        : 'font-semibold text-muted-foreground line-through'
                                                }
                                            >
                                                {budget.name}
                                            </h3>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {budget.categoryName} ·{' '}
                                                {budget.branchName ??
                                                    'کل فضای کاری'}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <span className="rounded-full bg-muted px-3 py-1 text-xs">
                                                {budget.currency}
                                            </span>
                                            <span className="rounded-full bg-muted px-3 py-1 text-xs">
                                                {budget.isActive
                                                    ? 'فعال'
                                                    : 'بایگانی‌شده'}
                                            </span>
                                        </div>
                                    </div>
                                    <div className="mt-4 grid grid-cols-2 gap-3 text-sm">
                                        <div>
                                            <p className="text-muted-foreground">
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
                                            <p className="text-muted-foreground">
                                                سقف بودجه
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {formatCurrencyAmount(
                                                    budget.targetAmount,
                                                    budget.currency,
                                                )}
                                            </p>
                                        </div>
                                    </div>
                                    <p className="mt-3 text-xs text-muted-foreground">
                                        {formatPersianDate(budget.startsOn)} تا{' '}
                                        {formatPersianDate(budget.endsOn)}
                                    </p>
                                    {canManage && (
                                        <div className="mt-3 flex justify-end">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    pendingBudgetId !== null
                                                }
                                                onClick={() =>
                                                    toggleBudgetStatus(budget)
                                                }
                                            >
                                                {pendingBudgetId === budget.id
                                                    ? 'در حال ذخیره...'
                                                    : budget.isActive
                                                      ? 'بایگانی بودجه'
                                                      : 'فعال‌سازی بودجه'}
                                            </Button>
                                        </div>
                                    )}
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                <p className="text-xs text-muted-foreground">
                    مصرف واقعی از هزینه‌های ثبت‌شده در دفترکل محاسبه می‌شود؛ ثبت‌های
                    معکوس از مصرف کسر می‌شوند.
                </p>
            </div>
        </>
    );
}
