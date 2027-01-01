import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { ArrowRight, Plus, ReceiptText } from 'lucide-react';
import type { FormEvent } from 'react';
import { useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Input } from '@/components/ui/input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import { Label } from '@/components/ui/label';
import { formatCurrencyAmount } from '@/lib/finance';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import { FinancialCategoryPicker } from '@/components/verticals/personal-finance/financial-category-picker';

type EntryType = 'income' | 'expense' | 'transfer' | 'journal' | 'reversal';
type PostableEntryType = Exclude<EntryType, 'reversal'>;

type LedgerFilters = {
    from: string;
    to: string;
    type: string;
    branch_id: string;
    account_id: string;
    search: string;
};

type Account = {
    id: number;
    name: string;
    currency: string;
    branch_id: number | null;
};
type Category = {
    id: number;
    name: string;
    type: 'income' | 'expense';
    is_active: boolean;
    icon?: string | null;
    color?: string | null;
    is_system?: boolean;
};
type CostCenter = {
    id: number;
    name: string;
    code: string;
    branch_id: number | null;
    is_active: boolean;
};
type Branch = { id: number; name: string };

type LedgerLine = {
    side: 'debit' | 'credit';
    financialAccount: string | null;
    category: string | null;
    costCenter: string | null;
    chartAccount: string | null;
};

type Entry = {
    id: number;
    type: EntryType;
    amount: string;
    currency: string;
    description: string | null;
    occurredAt: string;
    reversalOfId: number | null;
    reversedById: number | null;
    lines: LedgerLine[];
};

type Props = {
    canManage: boolean;
    canManageWorkspaceWide: boolean;
    canViewReports: boolean;
    canViewTaxInvoices: boolean;
    returnToPayroll: boolean;
    workspace: {
        id: number;
        name: string;
        type: 'personal' | 'business';
        defaultCurrency: string | null;
        timezone: string;
    };
    accounts: Account[];
    categories: Category[];
    costCenters: CostCenter[];
    branches: Branch[];
    filterBranches: Branch[];
    filterAccounts: { id: number; name: string; currency: string }[];
    filters: LedgerFilters;
    locale?: string;
    entries: {
        data: Entry[];
        current_page: number;
        last_page: number;
        total: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
};

type TransactionForm = {
    type: PostableEntryType;
    amount: string;
    currency: string;
    financial_account_id: string;
    destination_account_id: string;
    category_id: string;
    cost_center_id: string;
    branch_id: string;
    description: string;
    occurred_at: string;
    idempotency_key: string;
};

const typeLabels: Record<EntryType, string> = {
    income: 'درآمد',
    expense: 'هزینه',
    transfer: 'انتقال وجه',
    reversal: 'ثبت معکوس',
    journal: 'سند حسابداری',
};

function focusFirstInvalid(formId: string): void {
    window.requestAnimationFrame(() => {
        document
            .querySelector<HTMLElement>(`#${formId} [aria-invalid="true"]`)
            ?.focus();
    });
}

function localDateTime(timeZone: string): string {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date());
    const values = Object.fromEntries(
        parts.map(({ type, value }) => [type, value]),
    );
    return (
        values.year +
        '-' +
        values.month +
        '-' +
        values.day +
        'T' +
        values.hour +
        ':' +
        values.minute
    );
}

export default function WorkspaceLedger({
    canManage,
    canManageWorkspaceWide,
    canViewReports,
    canViewTaxInvoices,
    returnToPayroll,
    workspace,
    accounts,
    categories,
    costCenters,
    branches,
    filterBranches,
    filterAccounts,
    filters,
    entries,
    locale: localePreference,
}: Props) {
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const [categoryType, setCategoryType] = useState<'income' | 'expense'>(
        'expense',
    );
    const [ledgerFilters, setLedgerFilters] = useState<LedgerFilters>(filters);
    const statusMutationRef = useRef(false);
    const [pendingStatusKey, setPendingStatusKey] = useState<string | null>(
        null,
    );
    const [statusFeedback, setStatusFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);
    const reverseMutationRef = useRef(false);
    const [pendingReverseId, setPendingReverseId] = useState<number | null>(
        null,
    );
    const [reverseFeedback, setReverseFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);

    function toggleFinancialSetting(
        kind: 'category' | 'cost-center',
        id: number,
        name: string,
        isActive: boolean,
    ) {
        if (statusMutationRef.current) return;

        const nextActive = !isActive;
        const settingName = kind === 'category' ? 'دسته مالی' : 'مرکز هزینه';
        const confirmation = nextActive
            ? settingName + ' «' + name + '» دوباره فعال شود؟'
            : settingName +
              ' «' +
              name +
              '» غیرفعال شود؟ سوابق قبلی دفترکل حفظ می‌شوند.';

        if (!window.confirm(confirmation)) return;

        const key = kind + ':' + id;
        const endpoint =
            kind === 'category'
                ? '/workspaces/' + workspace.id + '/financial-categories/' + id
                : '/workspaces/' + workspace.id + '/cost-centers/' + id;

        statusMutationRef.current = true;
        setPendingStatusKey(key);
        setStatusFeedback({
            type: 'status',
            message: 'در حال تغییر وضعیت ' + settingName + '...',
        });

        router.patch(
            endpoint,
            { is_active: nextActive },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setStatusFeedback({
                        type: 'status',
                        message:
                            settingName +
                            (nextActive ? ' فعال شد.' : ' غیرفعال شد.'),
                    }),
                onError: () =>
                    setStatusFeedback({
                        type: 'alert',
                        message:
                            'تغییر وضعیت ' +
                            settingName +
                            ' انجام نشد. مجوز و وضعیت فعلی را بررسی کنید.',
                    }),
                onFinish: () => {
                    statusMutationRef.current = false;
                    setPendingStatusKey(null);
                },
            },
        );
    }

    function reverseEntry(entry: Entry) {
        if (
            reverseMutationRef.current ||
            entry.type === 'reversal' ||
            entry.reversedById
        )
            return;
        if (
            !window.confirm(
                'این تراکنش با یک ثبت معکوس اصلاح شود؟ سابقه اصلی حذف نخواهد شد.',
            )
        )
            return;

        reverseMutationRef.current = true;
        setPendingReverseId(entry.id);
        setReverseFeedback({
            type: 'status',
            message: 'در حال ثبت برگشت تراکنش…',
        });

        router.post(
            '/workspaces/' + workspace.id + '/ledger/' + entry.id + '/reverse',
            { reason: 'اصلاح ثبت مالی' },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setReverseFeedback({
                        type: 'status',
                        message: 'ثبت معکوس تراکنش با موفقیت انجام شد.',
                    }),
                onError: () =>
                    setReverseFeedback({
                        type: 'alert',
                        message:
                            'برگشت تراکنش انجام نشد. وضعیت ثبت و مجوز دسترسی را بررسی کنید.',
                    }),
                onFinish: () => {
                    reverseMutationRef.current = false;
                    setPendingReverseId(null);
                },
            },
        );
    }

    function submitLedgerFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get('/workspaces/' + workspace.id + '/ledger', ledgerFilters, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    function clearLedgerFilters() {
        const cleared: LedgerFilters = {
            from: '',
            to: '',
            type: '',
            branch_id: '',
            account_id: '',
            search: '',
        };
        setLedgerFilters(cleared);
        router.get(
            '/workspaces/' + workspace.id + '/ledger',
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }
    const transaction = useForm<TransactionForm>({
        type: 'expense',
        amount: '',
        currency: workspace.defaultCurrency ?? accounts[0]?.currency ?? '',
        financial_account_id: '',
        destination_account_id: '',
        category_id: '',
        cost_center_id: '',
        branch_id: '',
        description: '',
        occurred_at: localDateTime(workspace.timezone),
        idempotency_key: crypto.randomUUID(),
    });
    const category = useForm({
        type: 'expense' as 'income' | 'expense',
        name: '',
    });
    const costCenter = useForm({ name: '', branch_id: '' });
    const transactionValidation = useSmartFormValidation(
        transaction.data,
        {
            type: {
                label: translate(locale, 'ledger.field.type'),
                required: true,
            },
            amount: {
                label: translate(locale, 'ledger.field.amount'),
                type: 'number',
                required: true,
                min: 0.0001,
                maxIntegerDigits: 16,
                decimalPlaces: 4,
            },
            currency: {
                label: translate(locale, 'ledger.field.currency'),
                required: true,
                minLength: 3,
                maxLength: 3,
            },
            financial_account_id: {
                label: translate(locale, 'ledger.field.account'),
                type: 'number',
                integer: true,
                min: 1,
                required: true,
            },
            destination_account_id: {
                label: translate(locale, 'ledger.field.destinationAccount'),
                type: 'number',
                integer: true,
                min: 1,
                required: transaction.data.type === 'transfer',
            },
            category_id: {
                label: translate(locale, 'ledger.field.category'),
                type: 'number',
                integer: true,
                min: 1,
                required: transaction.data.type !== 'transfer',
            },
            branch_id: {
                label: translate(locale, 'ledger.field.branch'),
                type: 'number',
                integer: true,
                min: 1,
            },
            cost_center_id: {
                label: translate(locale, 'ledger.field.costCenter'),
                type: 'number',
                integer: true,
                min: 1,
            },
            occurred_at: {
                label: translate(locale, 'ledger.field.occurredAt'),
                type: 'date',
                required: true,
            },
            description: {
                label: translate(locale, 'ledger.field.description'),
                maxLength: 255,
            },
        },
        locale,
    );
    const categoryValidation = useSmartFormValidation(
        category.data,
        {
            type: {
                label: translate(locale, 'ledger.field.type'),
                required: true,
            },
            name: {
                label: translate(locale, 'ledger.field.categoryName'),
                required: true,
                maxLength: 120,
            },
        },
        locale,
    );
    const costCenterValidation = useSmartFormValidation(
        costCenter.data,
        {
            name: {
                label: translate(locale, 'ledger.field.costCenterName'),
                required: true,
                maxLength: 120,
            },
            branch_id: {
                label: translate(locale, 'ledger.field.branch'),
                type: 'number',
                integer: true,
                min: 1,
            },
        },
        locale,
    );

    const visibleCategories = categories.filter(
        (item) => item.is_active && item.type === transaction.data.type,
    );
    const sourceAccount = accounts.find(
        (account) =>
            String(account.id) === transaction.data.financial_account_id,
    );
    const selectedCostCenter = costCenters.find(
        (center) => String(center.id) === transaction.data.cost_center_id,
    );
    const currencyAccounts =
        transaction.data.type === 'transfer'
            ? accounts.filter(
                  (account) =>
                      account.currency === sourceAccount?.currency &&
                      account.id !== sourceAccount?.id &&
                      (account.branch_id === null ||
                          (transaction.data.branch_id !== '' &&
                              String(account.branch_id) ===
                                  transaction.data.branch_id)),
              )
            : accounts;

    function submitTransaction(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (transaction.processing) return;
        if (!transactionValidation.validate()) {
            setStatusFeedback({
                type: 'alert',
                message: translate(locale, 'ledger.validation.fixErrors'),
            });
            focusFirstInvalid('ledger-transaction-form');
            return;
        }
        transaction.post('/workspaces/' + workspace.id + '/ledger', {
            preserveScroll: true,
            onSuccess: () => {
                recordPlatformFeatureUse(
                    'workspace',
                    'workspace.ledger.transaction.record',
                );
                transaction.reset(
                    'amount',
                    'financial_account_id',
                    'destination_account_id',
                    'category_id',
                    'cost_center_id',
                    'description',
                );
                transaction.setData('idempotency_key', crypto.randomUUID());
                transactionValidation.clearErrors();
                setStatusFeedback(null);
            },
            onError: () =>
                setStatusFeedback({
                    type: 'alert',
                    message: translate(locale, 'ledger.validation.fixErrors'),
                }),
        });
    }

    function submitCategory(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (category.processing) return;
        if (!categoryValidation.validate()) {
            setStatusFeedback({
                type: 'alert',
                message: translate(locale, 'ledger.validation.fixErrors'),
            });
            focusFirstInvalid('ledger-category-form');
            return;
        }
        category.post('/workspaces/' + workspace.id + '/financial-categories', {
            preserveScroll: true,
            onSuccess: () => {
                recordPlatformFeatureUse(
                    'workspace',
                    'workspace.financial-category.create',
                );
                category.reset('name');
                categoryValidation.clearErrors();
                setStatusFeedback(null);
            },
            onError: () =>
                setStatusFeedback({
                    type: 'alert',
                    message: translate(locale, 'ledger.validation.fixErrors'),
                }),
        });
    }

    function submitCostCenter(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (costCenter.processing) return;
        if (!costCenterValidation.validate()) {
            setStatusFeedback({
                type: 'alert',
                message: translate(locale, 'ledger.validation.fixErrors'),
            });
            focusFirstInvalid('ledger-cost-center-form');
            return;
        }
        const costCenterEndpoint =
            '/workspaces/' +
            workspace.id +
            '/cost-centers' +
            (returnToPayroll ? '?return=payroll' : '');

        costCenter.post(costCenterEndpoint, {
            preserveScroll: true,
            onSuccess: () => {
                recordPlatformFeatureUse(
                    'workspace',
                    'workspace.cost-center.create',
                );
                costCenter.reset();
                costCenterValidation.clearErrors();
                setStatusFeedback(null);
            },
            onError: () =>
                setStatusFeedback({
                    type: 'alert',
                    message: translate(locale, 'ledger.validation.fixErrors'),
                }),
        });
    }

    return (
        <>
            <Head title={'دفترکل ـ ' + workspace.name} />
            <div
                dir={direction}
                className="financial-command-page financial-command-page--ledger mx-auto max-w-6xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                    title={<>دفترکل و تراکنش‌ها</>}
                    description={
                        <>
                            {workspace.name} ـ ثبت دوطرفه درآمد، هزینه و انتقال
                            وجه
                        </>
                    }
                    backAction={
                        <>
                            {returnToPayroll ? (
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/payroll#payroll-section-people'
                                    }
                                    className="mb-3 inline-flex min-h-10 items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium hover:bg-muted"
                                >
                                    <ArrowRight className="size-4" />
                                    بازگشت به ثبت پرسنل
                                </Link>
                            ) : (
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/financial-accounts'
                                    }
                                    className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                >
                                    <ArrowRight className="size-4" />
                                    بازگشت به حساب‌های مالی
                                </Link>
                            )}
                        </>
                    }
                    actions={
                        <>
                            {canViewReports &&
                                workspace.type === 'business' && (
                                    <Link
                                        href={
                                            '/workspaces/' +
                                            workspace.id +
                                            '/financial-reports'
                                        }
                                        className="mt-3 inline-flex text-sm text-primary hover:underline"
                                    >
                                        مشاهده گزارش مالی
                                    </Link>
                                )}
                            {workspace.type === 'business' && (
                                <nav
                                    aria-label="بخش‌های تکمیلی مالی"
                                    className="mt-4 flex flex-wrap gap-2 text-sm"
                                >
                                    <Link
                                        className="rounded-md border px-3 py-2 hover:bg-muted"
                                        href={
                                            '/workspaces/' +
                                            workspace.id +
                                            '/financial-payables'
                                        }
                                    >
                                        پرداختنی‌ها و تأمین‌کنندگان
                                    </Link>
                                    <Link
                                        className="rounded-md border px-3 py-2 hover:bg-muted"
                                        href={
                                            '/workspaces/' +
                                            workspace.id +
                                            '/financial-receivables'
                                        }
                                    >
                                        دریافتنی‌ها
                                    </Link>
                                    <Link
                                        className="rounded-md border px-3 py-2 hover:bg-muted"
                                        href={
                                            '/workspaces/' +
                                            workspace.id +
                                            '/bank-reconciliation'
                                        }
                                    >
                                        تطبیق بانکی
                                    </Link>
                                    {canViewTaxInvoices && (
                                        <Link
                                            className="rounded-md border px-3 py-2 hover:bg-muted"
                                            href={
                                                '/workspaces/' +
                                                workspace.id +
                                                '/tax-invoices'
                                            }
                                        >
                                            صورتحساب الکترونیکی
                                        </Link>
                                    )}
                                    <Link
                                        className="rounded-md border px-3 py-2 hover:bg-muted"
                                        href={
                                            '/workspaces/' +
                                            workspace.id +
                                            '/financial-balances'
                                        }
                                    >
                                        دارایی‌ها و بدهی‌ها
                                    </Link>
                                    {canViewReports && (
                                        <Link
                                            className="rounded-md border px-3 py-2 hover:bg-muted"
                                            href={
                                                '/workspaces/' +
                                                workspace.id +
                                                '/financial-analytics'
                                            }
                                        >
                                            تحلیل مالی
                                        </Link>
                                    )}
                                </nav>
                            )}
                        </>
                    }
                />
                {!canManage && (
                    <p className="finance-permission-notice" role="status">
                        دفترکل در حالت فقط‌خواندنی است. برای ثبت، برگشت یا مدیریت
                        دسته‌ها، نقش شما باید مجوز مدیریت مالی داشته باشد و فضای
                        کاری امکان ثبت اطلاعات را داشته باشد.
                    </p>
                )}
                {canManage && accounts.length === 0 && (
                    <div className="finance-prerequisite-notice" role="status">
                        <div>
                            <p className="font-semibold">
                                برای ثبت تراکنش ابتدا یک حساب مالی بسازید.
                            </p>
                            <p className="mt-1 text-sm">
                                بدون حساب فعال، ثبت درآمد، هزینه و انتقال وجه
                                ممکن نیست.
                            </p>
                        </div>
                        <Link
                            className="finance-prerequisite-link"
                            href={
                                '/workspaces/' +
                                workspace.id +
                                '/financial-accounts'
                            }
                        >
                            مدیریت حساب‌های مالی
                        </Link>
                    </div>
                )}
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
                    <>
                        <BusinessTaskSection
                            className="ledger-transaction-create-card"
                            title="ثبت تراکنش جدید"
                            description="نوع تراکنش، حساب، مبلغ و اطلاعات لازم را وارد کنید."
                        >
                            <form
                                id="ledger-transaction-form"
                                noValidate
                                onSubmit={submitTransaction}
                                className="grid gap-4 md:grid-cols-2"
                            >
                                <div className="space-y-2">
                                    <Label htmlFor="type">
                                        {translate(locale, 'ledger.field.type')}
                                    </Label>
                                    <select
                                        id="type"
                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        value={transaction.data.type}
                                        required
                                        aria-invalid={Boolean(
                                            transaction.errors.type ??
                                            transactionValidation.errors.type,
                                        )}
                                        onBlur={() =>
                                            transactionValidation.validateField(
                                                'type',
                                            )
                                        }
                                        onChange={(event) => {
                                            const type = event.target
                                                .value as PostableEntryType;
                                            transaction.setData((data) => ({
                                                ...data,
                                                type,
                                                category_id: '',
                                                destination_account_id: '',
                                                cost_center_id: '',
                                            }));
                                            transaction.clearErrors(
                                                'type',
                                                'category_id',
                                                'destination_account_id',
                                                'cost_center_id',
                                            );
                                            transactionValidation.clearFieldError(
                                                'type',
                                            );
                                            transactionValidation.clearFieldError(
                                                'category_id',
                                            );
                                            transactionValidation.clearFieldError(
                                                'destination_account_id',
                                            );
                                            transactionValidation.clearFieldError(
                                                'cost_center_id',
                                            );
                                        }}
                                    >
                                        {(
                                            [
                                                'income',
                                                'expense',
                                                'transfer',
                                            ] as const
                                        ).map((value) => (
                                            <option key={value} value={value}>
                                                {translate(
                                                    locale,
                                                    'ledger.type.' + value,
                                                )}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        role="alert"
                                        message={
                                            transaction.errors.type ??
                                            transactionValidation.errors.type
                                        }
                                    />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="amount">
                                        {translate(
                                            locale,
                                            'ledger.field.amount',
                                        )}
                                    </Label>
                                    <Input
                                        id="amount"
                                        dir="ltr"
                                        inputMode="decimal"
                                        value={transaction.data.amount}
                                        onChange={(event) => {
                                            transaction.setData(
                                                'amount',
                                                event.target.value,
                                            );
                                            transaction.clearErrors('amount');
                                            transactionValidation.clearFieldError(
                                                'amount',
                                            );
                                        }}
                                        onBlur={() =>
                                            transactionValidation.validateField(
                                                'amount',
                                            )
                                        }
                                        placeholder="مثلاً 1250.00"
                                        maxLength={21}
                                        required
                                        aria-invalid={Boolean(
                                            transaction.errors.amount ??
                                            transactionValidation.errors.amount,
                                        )}
                                    />
                                    <InputError
                                        role="alert"
                                        message={
                                            transaction.errors.amount ??
                                            transactionValidation.errors.amount
                                        }
                                    />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="currency">
                                        {translate(
                                            locale,
                                            'ledger.field.currency',
                                        )}
                                    </Label>
                                    <Input
                                        id="currency"
                                        dir="ltr"
                                        value={transaction.data.currency}
                                        onChange={(event) => {
                                            transaction.setData(
                                                'currency',
                                                event.target.value
                                                    .toUpperCase()
                                                    .replace(/[^A-Z]/g, '')
                                                    .slice(0, 3),
                                            );
                                            transaction.clearErrors('currency');
                                            transactionValidation.clearFieldError(
                                                'currency',
                                            );
                                        }}
                                        onBlur={() =>
                                            transactionValidation.validateField(
                                                'currency',
                                            )
                                        }
                                        maxLength={3}
                                        required
                                        aria-invalid={Boolean(
                                            transaction.errors.currency ??
                                            transactionValidation.errors
                                                .currency,
                                        )}
                                    />
                                    <InputError
                                        role="alert"
                                        message={
                                            transaction.errors.currency ??
                                            transactionValidation.errors
                                                .currency
                                        }
                                    />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="financial_account_id">
                                        {translate(
                                            locale,
                                            transaction.data.type === 'transfer'
                                                ? 'ledger.field.sourceAccount'
                                                : 'ledger.field.account',
                                        )}
                                    </Label>
                                    <select
                                        id="financial_account_id"
                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        value={
                                            transaction.data
                                                .financial_account_id
                                        }
                                        required
                                        aria-invalid={Boolean(
                                            transaction.errors
                                                .financial_account_id ??
                                            transactionValidation.errors
                                                .financial_account_id,
                                        )}
                                        onBlur={() =>
                                            transactionValidation.validateField(
                                                'financial_account_id',
                                            )
                                        }
                                        onChange={(event) => {
                                            const selected = accounts.find(
                                                (account) =>
                                                    String(account.id) ===
                                                    event.target.value,
                                            );
                                            transaction.setData((data) => ({
                                                ...data,
                                                financial_account_id:
                                                    event.target.value,
                                                currency:
                                                    selected?.currency ??
                                                    data.currency,
                                                branch_id:
                                                    event.target.value === ''
                                                        ? ''
                                                        : selected?.branch_id ===
                                                                null ||
                                                            selected?.branch_id ===
                                                                undefined
                                                          ? data.branch_id
                                                          : String(
                                                                selected.branch_id,
                                                            ),
                                                destination_account_id: '',
                                            }));
                                            transaction.clearErrors(
                                                'financial_account_id',
                                                'currency',
                                                'branch_id',
                                                'destination_account_id',
                                            );
                                            transactionValidation.clearFieldError(
                                                'financial_account_id',
                                            );
                                            transactionValidation.clearFieldError(
                                                'currency',
                                            );
                                            transactionValidation.clearFieldError(
                                                'branch_id',
                                            );
                                            transactionValidation.clearFieldError(
                                                'destination_account_id',
                                            );
                                        }}
                                    >
                                        <option value="">انتخاب حساب</option>
                                        {accounts.map((account) => (
                                            <option
                                                key={account.id}
                                                value={account.id}
                                            >
                                                {account.name} ـ{' '}
                                                {account.currency}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        role="alert"
                                        message={
                                            transaction.errors
                                                .financial_account_id ??
                                            transactionValidation.errors
                                                .financial_account_id
                                        }
                                    />
                                </div>

                                {transaction.data.type === 'transfer' ? (
                                    <div className="space-y-2">
                                        <Label htmlFor="destination_account_id">
                                            {translate(
                                                locale,
                                                'ledger.field.destinationAccount',
                                            )}
                                        </Label>
                                        <select
                                            id="destination_account_id"
                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                            value={
                                                transaction.data
                                                    .destination_account_id
                                            }
                                            required
                                            aria-invalid={Boolean(
                                                transaction.errors
                                                    .destination_account_id ??
                                                transactionValidation.errors
                                                    .destination_account_id,
                                            )}
                                            onBlur={() =>
                                                transactionValidation.validateField(
                                                    'destination_account_id',
                                                )
                                            }
                                            onChange={(event) => {
                                                transaction.setData(
                                                    'destination_account_id',
                                                    event.target.value,
                                                );
                                                transaction.clearErrors(
                                                    'destination_account_id',
                                                );
                                                transactionValidation.clearFieldError(
                                                    'destination_account_id',
                                                );
                                            }}
                                        >
                                            <option value="">
                                                انتخاب حساب مقصد
                                            </option>
                                            {currencyAccounts.map((account) => (
                                                <option
                                                    key={account.id}
                                                    value={account.id}
                                                >
                                                    {account.name} ـ{' '}
                                                    {account.currency}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            role="alert"
                                            message={
                                                transaction.errors
                                                    .destination_account_id ??
                                                transactionValidation.errors
                                                    .destination_account_id
                                            }
                                        />
                                    </div>
                                ) : (
                                    <div className="space-y-2">
                                        <FinancialCategoryPicker
                                            categories={visibleCategories}
                                            type={
                                                transaction.data.type ===
                                                'income'
                                                    ? 'income'
                                                    : 'expense'
                                            }
                                            value={transaction.data.category_id}
                                            onChange={(value) => {
                                                transaction.setData(
                                                    'category_id',
                                                    value,
                                                );
                                                transaction.clearErrors(
                                                    'category_id',
                                                );
                                                transactionValidation.clearFieldError(
                                                    'category_id',
                                                );
                                            }}
                                            id="ledger-category-picker"
                                            ariaLabel={translate(
                                                locale,
                                                'ledger.field.category',
                                            )}
                                            label={translate(
                                                locale,
                                                'ledger.field.category',
                                            )}
                                            ariaInvalid={Boolean(
                                                transaction.errors
                                                    .category_id ??
                                                transactionValidation.errors
                                                    .category_id,
                                            )}
                                            ariaDescribedBy="ledger-category-error"
                                            onBlur={() =>
                                                transactionValidation.validateField(
                                                    'category_id',
                                                )
                                            }
                                            createUrl={
                                                '/workspaces/' +
                                                workspace.id +
                                                '/financial-categories'
                                            }
                                            canCreate={canManageWorkspaceWide}
                                            disabled={transaction.processing}
                                        />
                                        <InputError
                                            id="ledger-category-error"
                                            role="alert"
                                            message={
                                                transaction.errors
                                                    .category_id ??
                                                transactionValidation.errors
                                                    .category_id
                                            }
                                        />
                                    </div>
                                )}

                                <div className="space-y-2">
                                    <Label htmlFor="branch_id">
                                        {translate(
                                            locale,
                                            'ledger.field.branch',
                                        )}
                                    </Label>
                                    <select
                                        id="branch_id"
                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                        value={transaction.data.branch_id}
                                        aria-invalid={Boolean(
                                            transaction.errors.branch_id ??
                                            transactionValidation.errors
                                                .branch_id,
                                        )}
                                        onBlur={() =>
                                            transactionValidation.validateField(
                                                'branch_id',
                                            )
                                        }
                                        onChange={(event) => {
                                            const nextBranchId =
                                                event.target.value;
                                            const sourceAccountHasAnotherBranch =
                                                sourceAccount?.branch_id !==
                                                    null &&
                                                sourceAccount?.branch_id !==
                                                    undefined &&
                                                String(
                                                    sourceAccount.branch_id,
                                                ) !== nextBranchId;
                                            const costCenterHasAnotherBranch =
                                                selectedCostCenter?.branch_id !==
                                                    null &&
                                                selectedCostCenter?.branch_id !==
                                                    undefined &&
                                                String(
                                                    selectedCostCenter.branch_id,
                                                ) !== nextBranchId;

                                            transaction.setData((data) => ({
                                                ...data,
                                                branch_id: nextBranchId,
                                                ...(sourceAccountHasAnotherBranch
                                                    ? {
                                                          financial_account_id:
                                                              '',
                                                          destination_account_id:
                                                              '',
                                                      }
                                                    : {}),
                                                ...(costCenterHasAnotherBranch
                                                    ? { cost_center_id: '' }
                                                    : {}),
                                            }));
                                            transaction.clearErrors(
                                                'branch_id',
                                                'financial_account_id',
                                                'destination_account_id',
                                                'cost_center_id',
                                            );
                                            transactionValidation.clearFieldError(
                                                'branch_id',
                                            );
                                            transactionValidation.clearFieldError(
                                                'financial_account_id',
                                            );
                                            transactionValidation.clearFieldError(
                                                'destination_account_id',
                                            );
                                            transactionValidation.clearFieldError(
                                                'cost_center_id',
                                            );
                                        }}
                                    >
                                        <option value="">
                                            بدون محدودیت شعبه
                                        </option>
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
                                        role="alert"
                                        message={
                                            transaction.errors.branch_id ??
                                            transactionValidation.errors
                                                .branch_id
                                        }
                                    />
                                </div>

                                {transaction.data.type !== 'transfer' && (
                                    <div className="space-y-2">
                                        <Label htmlFor="cost_center_id">
                                            {translate(
                                                locale,
                                                'ledger.field.costCenter',
                                            )}
                                        </Label>
                                        <select
                                            id="cost_center_id"
                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                            value={
                                                transaction.data.cost_center_id
                                            }
                                            aria-invalid={Boolean(
                                                transaction.errors
                                                    .cost_center_id ??
                                                transactionValidation.errors
                                                    .cost_center_id,
                                            )}
                                            onBlur={() =>
                                                transactionValidation.validateField(
                                                    'cost_center_id',
                                                )
                                            }
                                            onChange={(event) => {
                                                transaction.setData(
                                                    'cost_center_id',
                                                    event.target.value,
                                                );
                                                transaction.clearErrors(
                                                    'cost_center_id',
                                                );
                                                transactionValidation.clearFieldError(
                                                    'cost_center_id',
                                                );
                                            }}
                                        >
                                            <option value="">
                                                بدون مرکز هزینه
                                            </option>
                                            {costCenters
                                                .filter(
                                                    (center) =>
                                                        center.is_active &&
                                                        (center.branch_id ===
                                                            null ||
                                                            (transaction.data
                                                                .branch_id !==
                                                                '' &&
                                                                String(
                                                                    center.branch_id,
                                                                ) ===
                                                                    transaction
                                                                        .data
                                                                        .branch_id)),
                                                )
                                                .map((center) => (
                                                    <option
                                                        key={center.id}
                                                        value={center.id}
                                                    >
                                                        {center.code} ـ{' '}
                                                        {center.name}
                                                    </option>
                                                ))}
                                        </select>
                                        <InputError
                                            role="alert"
                                            message={
                                                transaction.errors
                                                    .cost_center_id ??
                                                transactionValidation.errors
                                                    .cost_center_id
                                            }
                                        />
                                    </div>
                                )}

                                <div className="space-y-2">
                                    <Label htmlFor="occurred_at">
                                        {translate(
                                            locale,
                                            'ledger.field.occurredAt',
                                        )}
                                    </Label>
                                    <PersianDateInput
                                        id="occurred_at"
                                        type="datetime-local"
                                        value={transaction.data.occurred_at}
                                        onChange={(event) => {
                                            transaction.setData(
                                                'occurred_at',
                                                event.target.value,
                                            );
                                            transaction.clearErrors(
                                                'occurred_at',
                                            );
                                            transactionValidation.clearFieldError(
                                                'occurred_at',
                                            );
                                        }}
                                        onBlur={() =>
                                            transactionValidation.validateField(
                                                'occurred_at',
                                            )
                                        }
                                        required
                                        aria-invalid={Boolean(
                                            transaction.errors.occurred_at ??
                                            transactionValidation.errors
                                                .occurred_at,
                                        )}
                                    />
                                    <InputError
                                        role="alert"
                                        message={
                                            transaction.errors.occurred_at ??
                                            transactionValidation.errors
                                                .occurred_at
                                        }
                                    />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="description">
                                        {translate(
                                            locale,
                                            'ledger.field.description',
                                        )}
                                    </Label>
                                    <Input
                                        id="description"
                                        value={transaction.data.description}
                                        onChange={(event) => {
                                            transaction.setData(
                                                'description',
                                                event.target.value,
                                            );
                                            transaction.clearErrors(
                                                'description',
                                            );
                                            transactionValidation.clearFieldError(
                                                'description',
                                            );
                                        }}
                                        onBlur={() =>
                                            transactionValidation.validateField(
                                                'description',
                                            )
                                        }
                                        maxLength={255}
                                        aria-invalid={Boolean(
                                            transaction.errors.description ??
                                            transactionValidation.errors
                                                .description,
                                        )}
                                    />
                                    <InputError
                                        role="alert"
                                        message={
                                            transaction.errors.description ??
                                            transactionValidation.errors
                                                .description
                                        }
                                    />
                                </div>

                                {(Object.keys(transaction.errors).length > 0 ||
                                    Object.keys(transactionValidation.errors)
                                        .length > 0) && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive md:col-span-2"
                                    >
                                        {translate(
                                            locale,
                                            'ledger.validation.fixErrors',
                                        )}
                                    </p>
                                )}
                                <div className="md:col-span-2">
                                    <Button
                                        type="submit"
                                        disabled={
                                            transaction.processing ||
                                            accounts.length === 0
                                        }
                                    >
                                        <Plus className="ml-2 size-4" />
                                        ثبت و ارسال به دفترکل
                                    </Button>
                                </div>
                            </form>
                        </BusinessTaskSection>

                        <section className="grid gap-4 lg:grid-cols-2">
                            <BusinessTaskSection
                                className="ledger-category-create-card"
                                title="مدیریت دسته‌بندی‌ها"
                                description="دسته‌بندی‌های مالی فضای کاری را ایجاد یا مدیریت کنید."
                            >
                                {canManageWorkspaceWide && (
                                    <form
                                        id="ledger-category-form"
                                        noValidate
                                        onSubmit={submitCategory}
                                        className="grid gap-3 sm:grid-cols-[1fr_1fr_auto]"
                                    >
                                        <div className="space-y-2">
                                            <Label htmlFor="category_type">
                                                {translate(
                                                    locale,
                                                    'ledger.field.type',
                                                )}
                                            </Label>
                                            <select
                                                id="category_type"
                                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                value={categoryType}
                                                aria-invalid={Boolean(
                                                    category.errors.type ??
                                                    categoryValidation.errors
                                                        .type,
                                                )}
                                                onBlur={() =>
                                                    categoryValidation.validateField(
                                                        'type',
                                                    )
                                                }
                                                onChange={(event) => {
                                                    const value = event.target
                                                        .value as
                                                        | 'income'
                                                        | 'expense';
                                                    setCategoryType(value);
                                                    category.setData(
                                                        'type',
                                                        value,
                                                    );
                                                    category.clearErrors(
                                                        'type',
                                                    );
                                                    categoryValidation.clearFieldError(
                                                        'type',
                                                    );
                                                }}
                                            >
                                                <option value="income">
                                                    {translate(
                                                        locale,
                                                        'ledger.type.income',
                                                    )}
                                                </option>
                                                <option value="expense">
                                                    {translate(
                                                        locale,
                                                        'ledger.type.expense',
                                                    )}
                                                </option>
                                            </select>
                                            <InputError
                                                role="alert"
                                                message={
                                                    category.errors.type ??
                                                    categoryValidation.errors
                                                        .type
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="category_name">
                                                {translate(
                                                    locale,
                                                    'ledger.field.categoryName',
                                                )}
                                            </Label>
                                            <Input
                                                id="category_name"
                                                value={category.data.name}
                                                onChange={(event) => {
                                                    category.setData(
                                                        'name',
                                                        event.target.value,
                                                    );
                                                    category.clearErrors(
                                                        'name',
                                                    );
                                                    categoryValidation.clearFieldError(
                                                        'name',
                                                    );
                                                }}
                                                onBlur={() =>
                                                    categoryValidation.validateField(
                                                        'name',
                                                    )
                                                }
                                                maxLength={120}
                                                required
                                                aria-invalid={Boolean(
                                                    category.errors.name ??
                                                    categoryValidation.errors
                                                        .name,
                                                )}
                                            />
                                            <InputError
                                                role="alert"
                                                message={
                                                    category.errors.name ??
                                                    categoryValidation.errors
                                                        .name
                                                }
                                            />
                                        </div>
                                        {(Object.keys(category.errors).length >
                                            0 ||
                                            Object.keys(
                                                categoryValidation.errors,
                                            ).length > 0) && (
                                            <p
                                                role="alert"
                                                className="text-sm text-destructive sm:col-span-3"
                                            >
                                                {translate(
                                                    locale,
                                                    'ledger.validation.fixErrors',
                                                )}
                                            </p>
                                        )}
                                        <div className="flex items-end">
                                            <Button
                                                type="submit"
                                                disabled={category.processing}
                                            >
                                                افزودن
                                            </Button>
                                        </div>
                                    </form>
                                )}
                                <div className="mt-4 space-y-2">
                                    {categories.map((item) => (
                                        <div
                                            key={item.id}
                                            className="flex items-center justify-between gap-3 rounded-lg border px-3 py-2"
                                        >
                                            <span
                                                className={
                                                    item.is_active
                                                        ? 'text-sm'
                                                        : 'text-sm text-muted-foreground line-through'
                                                }
                                            >
                                                {item.type === 'income'
                                                    ? 'درآمد'
                                                    : 'هزینه'}
                                                : {item.name}
                                            </span>
                                            {item.is_system ? (
                                                <span className="shrink-0 rounded-full bg-primary/10 px-2.5 py-1 text-[11px] font-medium text-primary">
                                                    پیش‌فرض سامانه · همیشه فعال
                                                </span>
                                            ) : canManageWorkspaceWide ? (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        pendingStatusKey !==
                                                        null
                                                    }
                                                    onClick={() =>
                                                        toggleFinancialSetting(
                                                            'category',
                                                            item.id,
                                                            item.name,
                                                            item.is_active,
                                                        )
                                                    }
                                                >
                                                    {pendingStatusKey ===
                                                    'category:' + item.id
                                                        ? 'در حال ذخیره...'
                                                        : item.is_active
                                                          ? 'غیرفعال‌سازی'
                                                          : 'فعال‌سازی'}
                                                </Button>
                                            ) : null}
                                        </div>
                                    ))}
                                </div>
                            </BusinessTaskSection>

                            <BusinessTaskSection
                                id="cost-centers"
                                className="ledger-cost-center-create-card"
                                title="مراکز هزینه"
                                description="مرکز هزینه جدید ایجاد کنید؛ شناسه به‌صورت خودکار تولید می‌شود."
                            >
                                <form
                                    id="ledger-cost-center-form"
                                    noValidate
                                    onSubmit={submitCostCenter}
                                    className="grid gap-3 sm:grid-cols-2"
                                >
                                    <p className="text-sm text-muted-foreground">
                                        شناسه مرکز هزینه پس از ثبت به‌صورت خودکار
                                        تولید می‌شود.
                                    </p>
                                    <div className="space-y-2">
                                        <Label htmlFor="cost_name">
                                            {translate(
                                                locale,
                                                'ledger.field.costCenterName',
                                            )}
                                        </Label>
                                        <Input
                                            id="cost_name"
                                            value={costCenter.data.name}
                                            onChange={(event) => {
                                                costCenter.setData(
                                                    'name',
                                                    event.target.value,
                                                );
                                                costCenter.clearErrors('name');
                                                costCenterValidation.clearFieldError(
                                                    'name',
                                                );
                                            }}
                                            onBlur={() =>
                                                costCenterValidation.validateField(
                                                    'name',
                                                )
                                            }
                                            maxLength={120}
                                            required
                                            aria-invalid={Boolean(
                                                costCenter.errors.name ??
                                                costCenterValidation.errors
                                                    .name,
                                            )}
                                        />
                                        <InputError
                                            role="alert"
                                            message={
                                                costCenter.errors.name ??
                                                costCenterValidation.errors.name
                                            }
                                        />
                                    </div>
                                    <div className="space-y-2 sm:col-span-2">
                                        <Label htmlFor="cost_branch">
                                            {translate(
                                                locale,
                                                'ledger.field.branch',
                                            )}
                                        </Label>
                                        <select
                                            id="cost_branch"
                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                            value={costCenter.data.branch_id}
                                            aria-invalid={Boolean(
                                                costCenter.errors.branch_id ??
                                                costCenterValidation.errors
                                                    .branch_id,
                                            )}
                                            onBlur={() =>
                                                costCenterValidation.validateField(
                                                    'branch_id',
                                                )
                                            }
                                            onChange={(event) => {
                                                costCenter.setData(
                                                    'branch_id',
                                                    event.target.value,
                                                );
                                                costCenter.clearErrors(
                                                    'branch_id',
                                                );
                                                costCenterValidation.clearFieldError(
                                                    'branch_id',
                                                );
                                            }}
                                        >
                                            {canManageWorkspaceWide && (
                                                <option value="">
                                                    مشترک در فضای کاری
                                                </option>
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
                                            role="alert"
                                            message={
                                                costCenter.errors.branch_id ??
                                                costCenterValidation.errors
                                                    .branch_id
                                            }
                                        />
                                    </div>
                                    {(Object.keys(costCenter.errors).length >
                                        0 ||
                                        Object.keys(costCenterValidation.errors)
                                            .length > 0) && (
                                        <p
                                            role="alert"
                                            className="text-sm text-destructive sm:col-span-2"
                                        >
                                            {translate(
                                                locale,
                                                'ledger.validation.fixErrors',
                                            )}
                                        </p>
                                    )}
                                    <div className="sm:col-span-2">
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={
                                                costCenter.processing ||
                                                (!canManageWorkspaceWide &&
                                                    branches.length === 0)
                                            }
                                        >
                                            ثبت مرکز هزینه
                                        </Button>
                                    </div>
                                </form>
                                <div className="mt-4 space-y-2">
                                    {costCenters.map((center) => (
                                        <div
                                            key={center.id}
                                            className="flex items-center justify-between gap-3 rounded-lg border px-3 py-2"
                                        >
                                            <span
                                                className={
                                                    center.is_active
                                                        ? 'text-sm'
                                                        : 'text-sm text-muted-foreground line-through'
                                                }
                                            >
                                                {center.code}: {center.name}
                                            </span>
                                            {(canManageWorkspaceWide ||
                                                (center.branch_id !== null &&
                                                    branches.some(
                                                        (branch) =>
                                                            branch.id ===
                                                            center.branch_id,
                                                    ))) && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        pendingStatusKey !==
                                                        null
                                                    }
                                                    onClick={() =>
                                                        toggleFinancialSetting(
                                                            'cost-center',
                                                            center.id,
                                                            center.name,
                                                            center.is_active,
                                                        )
                                                    }
                                                >
                                                    {pendingStatusKey ===
                                                    'cost-center:' + center.id
                                                        ? 'در حال ذخیره...'
                                                        : center.is_active
                                                          ? 'غیرفعال‌سازی'
                                                          : 'فعال‌سازی'}
                                                </Button>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </BusinessTaskSection>
                        </section>
                    </>
                )}
                <section className="space-y-3">
                    <div className="flex items-center justify-between gap-3">
                        <h2 className="font-semibold">گردش دفترکل</h2>
                        <span className="text-sm text-muted-foreground">
                            {entries.total} تراکنش
                        </span>
                    </div>
                    <form
                        onSubmit={submitLedgerFilters}
                        className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <div className="space-y-1">
                            <Label htmlFor="ledger-search">
                                جست‌وجو در شرح و طرف حساب
                            </Label>
                            <Input
                                id="ledger-search"
                                value={ledgerFilters.search}
                                onChange={(event) =>
                                    setLedgerFilters((current) => ({
                                        ...current,
                                        search: event.target.value,
                                    }))
                                }
                                maxLength={120}
                                placeholder="عبارت موردنظر"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="ledger-from">از تاریخ</Label>
                            <PersianDateInput
                                id="ledger-from"
                                type="date"
                                value={ledgerFilters.from}
                                onChange={(event) =>
                                    setLedgerFilters((current) => ({
                                        ...current,
                                        from: event.target.value,
                                    }))
                                }
                            />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="ledger-to">تا تاریخ</Label>
                            <PersianDateInput
                                id="ledger-to"
                                type="date"
                                value={ledgerFilters.to}
                                onChange={(event) =>
                                    setLedgerFilters((current) => ({
                                        ...current,
                                        to: event.target.value,
                                    }))
                                }
                            />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="ledger-type">نوع تراکنش</Label>
                            <select
                                id="ledger-type"
                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                value={ledgerFilters.type}
                                onChange={(event) =>
                                    setLedgerFilters((current) => ({
                                        ...current,
                                        type: event.target.value,
                                    }))
                                }
                            >
                                <option value="">همه انواع</option>
                                {Object.entries(typeLabels).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="ledger-account">حساب مالی</Label>
                            <select
                                id="ledger-account"
                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                value={ledgerFilters.account_id}
                                onChange={(event) =>
                                    setLedgerFilters((current) => ({
                                        ...current,
                                        account_id: event.target.value,
                                    }))
                                }
                            >
                                <option value="">همه حساب‌ها</option>
                                {filterAccounts.map((account) => (
                                    <option key={account.id} value={account.id}>
                                        {account.name} ـ {account.currency}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="ledger-branch">شعبه</Label>
                            <select
                                id="ledger-branch"
                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                value={ledgerFilters.branch_id}
                                onChange={(event) =>
                                    setLedgerFilters((current) => ({
                                        ...current,
                                        branch_id: event.target.value,
                                    }))
                                }
                            >
                                <option value="">همه شعبه‌ها</option>
                                {filterBranches.map((branch) => (
                                    <option key={branch.id} value={branch.id}>
                                        {branch.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="flex flex-wrap items-end gap-2 sm:col-span-2 lg:col-span-3">
                            <Button type="submit">اعمال فیلترها</Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={clearLedgerFilters}
                            >
                                حذف فیلترها
                            </Button>
                        </div>
                    </form>
                    {entries.data.length === 0 ? (
                        <div className="rounded-xl border p-8 text-center">
                            <ReceiptText className="mx-auto mb-3 size-9 text-muted-foreground" />
                            <p className="font-medium">
                                هنوز تراکنشی ثبت نشده است.
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                اولین درآمد، هزینه یا انتقال وجه را ثبت کنید.
                            </p>
                        </div>
                    ) : (
                        <>
                            {reverseFeedback && (
                                <p
                                    role={reverseFeedback.type}
                                    aria-live={
                                        reverseFeedback.type === 'alert'
                                            ? 'assertive'
                                            : 'polite'
                                    }
                                    aria-atomic="true"
                                    className="mb-3 rounded-lg border bg-muted/40 px-4 py-3 text-sm"
                                >
                                    {reverseFeedback.message}
                                </p>
                            )}
                            <div className="space-y-3 md:hidden">
                                {entries.data.map((entry) => (
                                    <article
                                        key={entry.id}
                                        className="rounded-xl border p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p className="text-xs text-muted-foreground">
                                                    {formatPersianDateTime(
                                                        entry.occurredAt,
                                                        workspace.timezone,
                                                    )}
                                                </p>
                                                <p className="mt-1 font-medium">
                                                    {typeLabels[entry.type]}
                                                </p>
                                            </div>
                                            <p
                                                className="font-semibold tabular-nums"
                                                dir="ltr"
                                            >
                                                {formatCurrencyAmount(
                                                    entry.amount,
                                                    entry.currency,
                                                )}
                                            </p>
                                        </div>
                                        <p className="mt-3 text-sm leading-6">
                                            {entry.description || '—'}
                                        </p>
                                        <dl className="mt-3 grid gap-3 border-t pt-3 text-sm sm:grid-cols-2">
                                            <div>
                                                <dt className="text-xs text-muted-foreground">
                                                    بدهکار
                                                </dt>
                                                <dd className="mt-1 break-words">
                                                    {entry.lines.find(
                                                        (line) =>
                                                            line.side ===
                                                            'debit',
                                                    )?.chartAccount ||
                                                        entry.lines.find(
                                                            (line) =>
                                                                line.side ===
                                                                'debit',
                                                        )?.financialAccount ||
                                                        entry.lines.find(
                                                            (line) =>
                                                                line.side ===
                                                                'debit',
                                                        )?.category ||
                                                        '—'}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt className="text-xs text-muted-foreground">
                                                    بستانکار
                                                </dt>
                                                <dd className="mt-1 break-words">
                                                    {entry.lines.find(
                                                        (line) =>
                                                            line.side ===
                                                            'credit',
                                                    )?.chartAccount ||
                                                        entry.lines.find(
                                                            (line) =>
                                                                line.side ===
                                                                'credit',
                                                        )?.financialAccount ||
                                                        entry.lines.find(
                                                            (line) =>
                                                                line.side ===
                                                                'credit',
                                                        )?.category ||
                                                        '—'}
                                                </dd>
                                            </div>
                                        </dl>
                                        <div className="mt-3">
                                            {canManage &&
                                            entry.type !== 'reversal' &&
                                            !entry.reversedById ? (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        pendingReverseId !==
                                                        null
                                                    }
                                                    onClick={() =>
                                                        reverseEntry(entry)
                                                    }
                                                >
                                                    {pendingReverseId ===
                                                    entry.id
                                                        ? 'در حال ثبت…'
                                                        : 'برگشت ثبت'}
                                                </Button>
                                            ) : entry.reversedById ? (
                                                <span className="text-xs text-muted-foreground">
                                                    برگشت‌شده
                                                </span>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    ثبت معکوس
                                                </span>
                                            )}
                                        </div>
                                    </article>
                                ))}
                            </div>
                            <div className="hidden overflow-x-auto rounded-xl border md:block">
                                <table className="w-full min-w-[680px] text-right text-sm">
                                    <thead className="bg-muted/50">
                                        <tr>
                                            <th scope="col" className="p-3">
                                                تاریخ
                                            </th>
                                            <th scope="col" className="p-3">
                                                نوع
                                            </th>
                                            <th scope="col" className="p-3">
                                                شرح
                                            </th>
                                            <th scope="col" className="p-3">
                                                بدهکار
                                            </th>
                                            <th scope="col" className="p-3">
                                                بستانکار
                                            </th>
                                            <th scope="col" className="p-3">
                                                مبلغ
                                            </th>
                                            <th scope="col" className="p-3">
                                                عملیات
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {entries.data.map((entry) => (
                                            <tr
                                                key={entry.id}
                                                className="border-t"
                                            >
                                                <td className="p-3 whitespace-nowrap">
                                                    {formatPersianDateTime(
                                                        entry.occurredAt,
                                                        workspace.timezone,
                                                    )}
                                                </td>
                                                <td className="p-3">
                                                    {typeLabels[entry.type]}
                                                </td>
                                                <td className="p-3">
                                                    {entry.description || '—'}
                                                </td>
                                                <td className="p-3">
                                                    {entry.lines.find(
                                                        (line) =>
                                                            line.side ===
                                                            'debit',
                                                    )?.chartAccount ||
                                                        entry.lines.find(
                                                            (line) =>
                                                                line.side ===
                                                                'debit',
                                                        )?.financialAccount ||
                                                        entry.lines.find(
                                                            (line) =>
                                                                line.side ===
                                                                'debit',
                                                        )?.category ||
                                                        '—'}
                                                </td>
                                                <td className="p-3">
                                                    {entry.lines.find(
                                                        (line) =>
                                                            line.side ===
                                                            'credit',
                                                    )?.chartAccount ||
                                                        entry.lines.find(
                                                            (line) =>
                                                                line.side ===
                                                                'credit',
                                                        )?.financialAccount ||
                                                        entry.lines.find(
                                                            (line) =>
                                                                line.side ===
                                                                'credit',
                                                        )?.category ||
                                                        '—'}
                                                </td>
                                                <td className="p-3 font-medium whitespace-nowrap tabular-nums">
                                                    {formatCurrencyAmount(
                                                        entry.amount,
                                                        entry.currency,
                                                    )}
                                                </td>
                                                <td className="p-3 whitespace-nowrap">
                                                    {canManage &&
                                                    entry.type !== 'reversal' &&
                                                    !entry.reversedById ? (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                pendingReverseId !==
                                                                null
                                                            }
                                                            onClick={() =>
                                                                reverseEntry(
                                                                    entry,
                                                                )
                                                            }
                                                        >
                                                            {pendingReverseId ===
                                                            entry.id
                                                                ? 'در حال ثبت…'
                                                                : 'برگشت ثبت'}
                                                        </Button>
                                                    ) : entry.reversedById ? (
                                                        <span className="text-xs text-muted-foreground">
                                                            برگشت‌شده
                                                        </span>
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">
                                                            ثبت معکوس
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                    <div className="flex flex-wrap gap-2">
                        {entries.links.map((link, index) =>
                            link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    preserveScroll
                                    className={
                                        link.active
                                            ? 'rounded-md bg-primary px-3 py-2 text-sm text-primary-foreground'
                                            : 'rounded-md border px-3 py-2 text-sm'
                                    }
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ) : (
                                <span
                                    key={index}
                                    className="rounded-md border px-3 py-2 text-sm text-muted-foreground"
                                >
                                    {link.label.replace(/&laquo;|&raquo;/g, '')}
                                </span>
                            ),
                        )}
                    </div>
                </section>
            </div>
        </>
    );
}
