import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { ArrowRight, Plus, Redo2, Target, Undo2 } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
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
import { normalizeLocale, translate } from '@/lib/locale';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { useUndoRedo } from '@/hooks/use-undo-redo';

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

function cloneBudgetForm(values: BudgetForm): BudgetForm {
    return { ...values };
}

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
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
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
    const budgetFormRef = useRef<HTMLFormElement | null>(null);
    const budgetValidation = useSmartFormValidation(
        form.data,
        {
            name: {
                label: translate(locale, 'forms.field.budgetName'),
                required: true,
                maxLength: 120,
            },
            category_id: {
                label: translate(locale, 'forms.field.category'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            target_amount: {
                label: translate(locale, 'forms.field.budgetCeiling'),
                type: 'number',
                required: true,
                min: 0.0001,
                maxIntegerDigits: 16,
                decimalPlaces: 4,
            },
            currency: {
                label: translate(locale, 'forms.field.currency'),
                required: true,
                minLength: 3,
                maxLength: 3,
            },
            starts_on: {
                label: translate(locale, 'forms.field.periodStart'),
                type: 'date',
                required: true,
            },
            ends_on: {
                label: translate(locale, 'forms.field.periodEnd'),
                type: 'date',
                required: true,
                afterOrEqual: 'starts_on',
            },
            branch_id: {
                label: translate(locale, 'forms.field.branch'),
                type: 'number',
                integer: true,
                min: 1,
            },
        },
        locale,
    );

    const applyBudgetFormValues = useCallback(
        (nextValues: BudgetForm) => {
            const changedFields = (
                Object.keys(nextValues) as (keyof BudgetForm)[]
            ).filter((field) => form.data[field] !== nextValues[field]);

            form.setData(nextValues);
            for (const field of changedFields) {
                form.clearErrors(field);
                budgetValidation.clearFieldError(field);
            }

            // The end date is dependent on the start date.
            if (changedFields.includes('starts_on')) {
                form.clearErrors('ends_on');
                budgetValidation.clearFieldError('ends_on');
            }
        },
        [
            form.data,
            form.setData,
            form.clearErrors,
            budgetValidation.clearFieldError,
        ],
    );
    const budgetUndoRedo = useUndoRedo(
        form.data,
        applyBudgetFormValues,
        cloneBudgetForm,
        20,
    );

    useEffect(() => {
        const formElement = budgetFormRef.current;
        if (!formElement) return;

        const handleHistoryShortcut = (event: KeyboardEvent) => {
            const key = event.key.toLowerCase();
            const modifier = (event.ctrlKey || event.metaKey) && !event.altKey;
            const undoShortcut = modifier && key === 'z' && !event.shiftKey;
            const redoShortcut =
                modifier &&
                ((key === 'z' && event.shiftKey) ||
                    (event.ctrlKey && key === 'y' && !event.shiftKey));

            if (
                (!undoShortcut && !redoShortcut) ||
                form.processing ||
                event.defaultPrevented ||
                event.repeat ||
                event.isComposing
            ) {
                return;
            }

            const target = event.target;
            if (
                target instanceof HTMLElement &&
                (target.isContentEditable ||
                    target.closest(
                        'input, textarea, select, [contenteditable="true"]',
                    ))
            ) {
                return;
            }

            if (redoShortcut) {
                if (!budgetUndoRedo.canRedo) return;
                event.preventDefault();
                budgetUndoRedo.redo();
                return;
            }

            if (!budgetUndoRedo.canUndo) return;
            event.preventDefault();
            budgetUndoRedo.undo();
        };

        formElement.addEventListener('keydown', handleHistoryShortcut);
        return () =>
            formElement.removeEventListener('keydown', handleHistoryShortcut);
    }, [
        budgetUndoRedo.canRedo,
        budgetUndoRedo.canUndo,
        budgetUndoRedo.redo,
        budgetUndoRedo.undo,
        form.processing,
    ]);

    function setBudgetField<K extends keyof BudgetForm>(
        field: K,
        value: BudgetForm[K],
    ) {
        budgetUndoRedo.commit({ ...form.data, [field]: value });
        form.clearErrors(field);
        budgetValidation.clearFieldError(field);
        if (field === 'starts_on') {
            form.clearErrors('ends_on');
            budgetValidation.clearFieldError('ends_on');
        }
    }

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

    function focusBudgetInvalid(): void {
        window.requestAnimationFrame(() => {
            document
                .querySelector<HTMLElement>(
                    '#workspace-budget-create-form [aria-invalid="true"]:not([disabled])',
                )
                ?.focus();
        });
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        if (!budgetValidation.validate()) {
            focusBudgetInvalid();
            return;
        }

        form.post('/workspaces/' + workspace.id + '/budgets', {
            preserveScroll: true,
            onSuccess: () => {
                recordPlatformFeatureUse(
                    'workspace',
                    'financial.budget.create',
                );
                form.reset('name', 'category_id', 'target_amount', 'branch_id');
                budgetUndoRedo.reset();
                budgetValidation.clearErrors();
            },
            onError: focusBudgetInvalid,
        });
    }

    return (
        <>
            <Head title={'بودجه‌بندی ـ ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--finance financial-command-page financial-command-page--budgets mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>بودجه‌بندی</>}
                    description={
                        <>
                            {workspace.name} ـ تعیین سقف هزینه برای دسته‌بندی‌ها و
                            بازه‌های مشخص
                        </>
                    }
                    backAction={
                        <>
                            <Link
                                href={
                                    '/workspaces/' +
                                    workspace.id +
                                    '/financial-reports'
                                }
                                className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                            >
                                <ArrowRight className="size-4" />
                                بازگشت به گزارش مالی
                            </Link>
                        </>
                    }
                ></PageContextHeader>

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
                            ref={budgetFormRef}
                            id="workspace-budget-create-form"
                            onSubmit={submit}
                            className="grid gap-4 md:grid-cols-2 xl:grid-cols-3"
                            noValidate
                        >
                            <div className="space-y-2">
                                <Label htmlFor="name">عنوان بودجه</Label>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    aria-invalid={Boolean(
                                        budgetValidation.errors.name ||
                                        form.errors.name,
                                    )}
                                    aria-describedby={
                                        budgetValidation.errors.name ||
                                        form.errors.name
                                            ? 'budget-name-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        budgetValidation.validateField('name')
                                    }
                                    onChange={(event) =>
                                        setBudgetField(
                                            'name',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={120}
                                    required
                                />
                                <InputError
                                    id="budget-name-error"
                                    message={
                                        budgetValidation.errors.name ??
                                        form.errors.name
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <div
                                    className="space-y-2 sm:col-span-2"
                                    role="group"
                                    tabIndex={-1}
                                    aria-label="دسته‌بندی بودجه"
                                    aria-invalid={Boolean(
                                        budgetValidation.errors.category_id ||
                                        form.errors.category_id,
                                    )}
                                    aria-describedby={
                                        budgetValidation.errors.category_id ||
                                        form.errors.category_id
                                            ? 'budget-category-error'
                                            : undefined
                                    }
                                >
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
                                            setBudgetField('category_id', value)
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
                                <InputError
                                    id="budget-category-error"
                                    message={
                                        budgetValidation.errors.category_id ??
                                        form.errors.category_id
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="target_amount">سقف بودجه</Label>
                                <MoneyInput
                                    id="target_amount"
                                    value={form.data.target_amount}
                                    aria-invalid={Boolean(
                                        budgetValidation.errors.target_amount ||
                                        form.errors.target_amount,
                                    )}
                                    aria-describedby={
                                        budgetValidation.errors.target_amount ||
                                        form.errors.target_amount
                                            ? 'budget-target-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        budgetValidation.validateField(
                                            'target_amount',
                                        )
                                    }
                                    onValueChange={(value) =>
                                        setBudgetField('target_amount', value)
                                    }
                                    currency={form.data.currency}
                                    min="0.0001"
                                    required
                                    placeholder="مثلاً ۲٬۵۰۰٬۰۰۰"
                                />
                                <InputError
                                    id="budget-target-error"
                                    message={
                                        budgetValidation.errors.target_amount ??
                                        form.errors.target_amount
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="currency">واحد پول</Label>
                                {currencies.length > 0 ? (
                                    <select
                                        id="currency"
                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        value={form.data.currency}
                                        aria-invalid={Boolean(
                                            budgetValidation.errors.currency ||
                                            form.errors.currency,
                                        )}
                                        aria-describedby={
                                            budgetValidation.errors.currency ||
                                            form.errors.currency
                                                ? 'budget-currency-error'
                                                : undefined
                                        }
                                        onBlur={() =>
                                            budgetValidation.validateField(
                                                'currency',
                                            )
                                        }
                                        onChange={(event) =>
                                            setBudgetField(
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
                                        aria-invalid={Boolean(
                                            budgetValidation.errors.currency ||
                                            form.errors.currency,
                                        )}
                                        aria-describedby={
                                            budgetValidation.errors.currency ||
                                            form.errors.currency
                                                ? 'budget-currency-error'
                                                : undefined
                                        }
                                        onBlur={() =>
                                            budgetValidation.validateField(
                                                'currency',
                                            )
                                        }
                                        onChange={(event) =>
                                            setBudgetField(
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
                                <InputError
                                    id="budget-currency-error"
                                    message={
                                        budgetValidation.errors.currency ??
                                        form.errors.currency
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="starts_on">شروع دوره</Label>
                                <PersianDateInput
                                    id="starts_on"
                                    type="date"
                                    value={form.data.starts_on}
                                    aria-invalid={Boolean(
                                        budgetValidation.errors.starts_on ||
                                        form.errors.starts_on,
                                    )}
                                    aria-describedby={
                                        budgetValidation.errors.starts_on ||
                                        form.errors.starts_on
                                            ? 'budget-start-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        budgetValidation.validateField(
                                            'starts_on',
                                        )
                                    }
                                    onChange={(event) => {
                                        setBudgetField(
                                            'starts_on',
                                            event.target.value,
                                        );
                                        budgetValidation.clearFieldError(
                                            'ends_on',
                                        );
                                    }}
                                    required
                                />
                                <InputError
                                    id="budget-start-error"
                                    message={
                                        budgetValidation.errors.starts_on ??
                                        form.errors.starts_on
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="ends_on">پایان دوره</Label>
                                <PersianDateInput
                                    id="ends_on"
                                    type="date"
                                    value={form.data.ends_on}
                                    aria-invalid={Boolean(
                                        budgetValidation.errors.ends_on ||
                                        form.errors.ends_on,
                                    )}
                                    aria-describedby={
                                        budgetValidation.errors.ends_on ||
                                        form.errors.ends_on
                                            ? 'budget-end-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        budgetValidation.validateField(
                                            'ends_on',
                                        )
                                    }
                                    onChange={(event) =>
                                        setBudgetField(
                                            'ends_on',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError
                                    id="budget-end-error"
                                    message={
                                        budgetValidation.errors.ends_on ??
                                        form.errors.ends_on
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="branch_id">
                                    شعبه (اختیاری)
                                </Label>
                                <select
                                    id="branch_id"
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.branch_id}
                                    aria-invalid={Boolean(
                                        budgetValidation.errors.branch_id ||
                                        form.errors.branch_id,
                                    )}
                                    aria-describedby={
                                        budgetValidation.errors.branch_id ||
                                        form.errors.branch_id
                                            ? 'budget-branch-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        budgetValidation.validateField(
                                            'branch_id',
                                        )
                                    }
                                    onChange={(event) =>
                                        setBudgetField(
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
                                <InputError
                                    id="budget-branch-error"
                                    message={
                                        budgetValidation.errors.branch_id ??
                                        form.errors.branch_id
                                    }
                                />
                            </div>

                            <div className="flex flex-wrap items-end gap-2 md:col-span-2 xl:col-span-3">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="min-h-11"
                                    disabled={
                                        !budgetUndoRedo.canUndo ||
                                        form.processing
                                    }
                                    onClick={budgetUndoRedo.undo}
                                    aria-keyshortcuts="Control+Z Meta+Z"
                                >
                                    <Undo2
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    {translate(locale, 'dashboard.layout.undo')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="min-h-11"
                                    disabled={
                                        !budgetUndoRedo.canRedo ||
                                        form.processing
                                    }
                                    onClick={budgetUndoRedo.redo}
                                    aria-keyshortcuts="Control+Shift+Z Meta+Shift+Z Control+Y"
                                >
                                    <Redo2
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    {translate(locale, 'dashboard.layout.redo')}
                                </Button>
                                <Button
                                    type="submit"
                                    className="min-h-11"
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
