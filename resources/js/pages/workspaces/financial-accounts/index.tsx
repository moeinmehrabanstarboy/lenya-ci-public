import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { ArrowRight, Plus, Wallet } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { PageContextHeader } from '@/components/page-context-header';
import { Input } from '@/components/ui/input';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import { Label } from '@/components/ui/label';
import { formatCurrencyAmount } from '@/lib/finance';
import { normalizeLocale, translate } from '@/lib/locale';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';

type AccountType = 'cash' | 'bank' | 'wallet' | 'other';

type Account = {
    id: number;
    name: string;
    type: AccountType;
    currency: string;
    institutionName: string | null;
    referenceHint: string | null;
    branchName: string | null;
    branchId: number | null;
    sharedAccountId: number | null;
    isActive: boolean;
    hasTransactions: boolean;
    balance: string;
    isShared?: boolean;
};

type Branch = { id: number; name: string };
type SharedAccount = {
    id: number;
    name: string;
    type: AccountType;
    currency: string;
};

type Props = {
    workspace: {
        id: number;
        name: string;
        type: 'personal' | 'business';
        defaultCurrency: string | null;
    };
    accounts: Account[];
    sharedAccounts: SharedAccount[];
    branches: Branch[];
    canManage: boolean;
    reservationReturnUrl: string | null;
    createdAccountId: number | null;
};

type AccountForm = {
    name: string;
    type: AccountType;
    currency: string;
    institution_name: string;
    reference_hint: string;
    branch_id: string;
    shared_account_id: string;
};

const typeLabels: Record<AccountType, string> = {
    cash: 'صندوق نقدی',
    bank: 'حساب بانکی',
    wallet: 'کیف پول',
    other: 'سایر',
};

export default function WorkspaceFinancialAccounts({
    workspace,
    accounts,
    sharedAccounts,
    branches,
    canManage,
    reservationReturnUrl,
    createdAccountId,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const createdAccount = accounts.find(
        (account) => account.id === createdAccountId,
    );
    const reservationReturnHref = reservationReturnUrl
        ? reservationReturnUrl +
          (createdAccount ? '&created_account_id=' + createdAccount.id : '')
        : null;
    const [editingAccountId, setEditingAccountId] = useState<number | null>(
        null,
    );
    const statusMutationRef = useRef(false);
    const [pendingAccountId, setPendingAccountId] = useState<number | null>(
        null,
    );
    const [statusFeedback, setStatusFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);
    const editForm = useForm<AccountForm>({
        name: '',
        type: 'cash',
        currency: '',
        institution_name: '',
        reference_hint: '',
        branch_id: '',
        shared_account_id: '',
    });

    const form = useForm<AccountForm>({
        name: '',
        type: 'cash',
        currency: workspace.defaultCurrency ?? '',
        institution_name: '',
        reference_hint: '',
        branch_id: '',
        shared_account_id: '',
    });
    const accountValidation = useSmartFormValidation(
        form.data,
        {
            name: {
                label: translate(locale, 'forms.field.accountName'),
                required: true,
                maxLength: 120,
            },
            type: {
                label: translate(locale, 'forms.field.accountType'),
                required: true,
            },
            currency: {
                label: translate(locale, 'forms.field.currency'),
                required: true,
                minLength: 3,
                maxLength: 3,
            },
            institution_name: {
                label: translate(locale, 'forms.field.bankInstitution'),
                maxLength: 120,
            },
            reference_hint: {
                label: translate(locale, 'forms.field.referenceHint'),
                maxLength: 32,
            },
            branch_id: {
                label: translate(locale, 'forms.field.branch'),
                type: 'number',
                integer: true,
                min: 1,
            },
            shared_account_id: {
                label: translate(locale, 'forms.field.sharedAccount'),
                type: 'number',
                integer: true,
                min: 1,
            },
        },
        locale,
    );
    const editValidation = useSmartFormValidation(
        editForm.data,
        {
            name: {
                label: translate(locale, 'forms.field.accountName'),
                required: true,
                maxLength: 120,
            },
            type: {
                label: translate(locale, 'forms.field.accountType'),
                required: true,
            },
            currency: {
                label: translate(locale, 'forms.field.currency'),
                required: true,
                minLength: 3,
                maxLength: 3,
            },
            institution_name: {
                label: translate(locale, 'forms.field.bankInstitution'),
                maxLength: 120,
            },
            reference_hint: {
                label: translate(locale, 'forms.field.referenceHint'),
                maxLength: 32,
            },
            branch_id: {
                label: translate(locale, 'forms.field.branch'),
                type: 'number',
                integer: true,
                min: 1,
            },
            shared_account_id: {
                label: translate(locale, 'forms.field.sharedAccount'),
                type: 'number',
                integer: true,
                min: 1,
            },
        },
        locale,
    );

    function setAccountField<K extends keyof AccountForm>(
        field: K,
        value: AccountForm[K],
    ) {
        form.setData((current) => {
            const next = { ...current };
            next[field] = value;
            return next;
        });
        form.clearErrors(field);
        accountValidation.clearFieldError(field);

        if (field === 'type' || field === 'currency') {
            form.setData('shared_account_id', '');
            form.clearErrors('shared_account_id');
            accountValidation.clearFieldError('shared_account_id');
        }
    }

    function setEditAccountField<K extends keyof AccountForm>(
        field: K,
        value: AccountForm[K],
    ) {
        editForm.setData((current) => {
            const next = { ...current };
            next[field] = value;
            return next;
        });
        editForm.clearErrors(field);
        editValidation.clearFieldError(field);

        if (field === 'type' || field === 'currency') {
            editForm.setData('shared_account_id', '');
            editForm.clearErrors('shared_account_id');
            editValidation.clearFieldError('shared_account_id');
        }
    }

    function startEditing(account: Account) {
        setEditingAccountId(account.id);
        editForm.setData({
            name: account.name,
            type: account.type,
            currency: account.currency,
            institution_name: account.institutionName ?? '',
            reference_hint: account.referenceHint ?? '',
            branch_id: account.branchId ? String(account.branchId) : '',
            shared_account_id: account.sharedAccountId
                ? String(account.sharedAccountId)
                : '',
        });
        editForm.clearErrors();
        editValidation.clearErrors();
    }

    function submitEdit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (editingAccountId === null || editForm.processing) return;

        if (!editValidation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        `#edit-financial-account-form-${editingAccountId} [aria-invalid="true"]`,
                    )
                    ?.focus();
            });
            return;
        }

        editForm.patch(
            '/workspaces/' +
                workspace.id +
                '/financial-accounts/' +
                editingAccountId,
            {
                preserveScroll: true,
                onSuccess: () => {
                    editValidation.clearErrors();
                    setEditingAccountId(null);
                },
                onError: () => {
                    window.requestAnimationFrame(() => {
                        document
                            .querySelector<HTMLElement>(
                                `#edit-financial-account-form-${editingAccountId} [aria-invalid="true"]`,
                            )
                            ?.focus();
                    });
                },
            },
        );
    }

    function toggleAccountStatus(account: Account) {
        if (statusMutationRef.current || pendingAccountId !== null) return;

        const nextActive = !account.isActive;
        const confirmation = nextActive
            ? 'حساب «' + account.name + '» دوباره فعال شود؟'
            : 'حساب «' +
              account.name +
              '» غیرفعال شود؟ ثبت‌های قبلی حفظ می‌شوند و تا فعال‌سازی مجدد، امکان استفاده در ثبت‌های جدید نخواهد بود.';

        if (!window.confirm(confirmation)) return;

        statusMutationRef.current = true;
        setPendingAccountId(account.id);
        setStatusFeedback({
            type: 'status',
            message: 'در حال تغییر وضعیت حساب...',
        });
        router.patch(
            '/workspaces/' + workspace.id + '/financial-accounts/' + account.id,
            { is_active: nextActive },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setStatusFeedback({
                        type: 'status',
                        message: nextActive
                            ? 'حساب با موفقیت فعال شد.'
                            : 'حساب با موفقیت غیرفعال شد.',
                    }),
                onError: () =>
                    setStatusFeedback({
                        type: 'alert',
                        message:
                            'تغییر وضعیت حساب انجام نشد. وضعیت حساب و مجوز دسترسی را بررسی کنید.',
                    }),
                onFinish: () => {
                    statusMutationRef.current = false;
                    setPendingAccountId(null);
                },
            },
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!accountValidation.validate()) {
            const firstValidationError = Object.values(
                accountValidation.errors,
            ).find(
                (message) =>
                    typeof message === 'string' && message.trim().length > 0,
            );

            toast.error('ساخت حساب انجام نشد', {
                description:
                    firstValidationError ??
                    'اطلاعات حساب را بررسی کنید و دوباره تلاش کنید.',
            });
            document
                .querySelector<HTMLElement>(
                    '[aria-invalid="true"]:not([disabled])',
                )
                ?.focus();
            return;
        }

        const returnTo = new URLSearchParams(window.location.search).get(
            'return_to',
        );
        const returnQuery = returnTo
            ? '?return_to=' + encodeURIComponent(returnTo)
            : '';
        let submissionFeedbackHandled = false;

        form.post(
            '/workspaces/' + workspace.id + '/financial-accounts' + returnQuery,
            {
                preserveScroll: true,
                onSuccess: () => {
                    submissionFeedbackHandled = true;
                    const accountName = form.data.name.trim();

                    toast.success('حساب جدید ساخته شد', {
                        description:
                            'حساب «' + accountName + '» با موفقیت ثبت شد.',
                    });
                    recordPlatformFeatureUse(
                        'workspace',
                        'financial.account.create',
                    );
                    form.reset(
                        'name',
                        'institution_name',
                        'reference_hint',
                        'branch_id',
                        'shared_account_id',
                    );
                    accountValidation.clearErrors();
                },
                onError: (errors) => {
                    submissionFeedbackHandled = true;
                    const firstServerError = Object.values(errors).find(
                        (message) =>
                            typeof message === 'string' &&
                            message.trim().length > 0,
                    );

                    toast.error('ساخت حساب انجام نشد', {
                        description:
                            firstServerError ??
                            'ثبت حساب انجام نشد. اطلاعات و مجوز دسترسی را بررسی کنید.',
                    });
                },
                onCancel: () => {
                    submissionFeedbackHandled = true;
                    toast.error('ثبت حساب لغو شد', {
                        description:
                            'درخواست پیش از تکمیل ثبت لغو شد. در صورت نیاز دوباره تلاش کنید.',
                    });
                },
                onFinish: () => {
                    if (!submissionFeedbackHandled) {
                        toast.error('ساخت حساب انجام نشد', {
                            description:
                                'ارتباط با سرور برقرار نشد یا پاسخ ثبت حساب کامل نبود. دوباره تلاش کنید.',
                        });
                    }
                },
            },
        );
    }

    return (
        <>
            <Head title={'حساب‌های مالی ـ ' + workspace.name} />

            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--finance financial-command-page financial-command-page--accounts mx-auto w-full max-w-7xl space-y-5 px-4 pt-3 pb-4 sm:px-6 sm:pt-4 sm:pb-6 lg:px-8 lg:pt-5 lg:pb-8"
            >
                <PageContextHeader
                    title="حساب‌های مالی"
                    description={
                        workspace.name + ' ـ مدیریت صندوق‌ها، حساب‌ها و کیف پول‌ها'
                    }
                    backHref="/dashboard"
                    backLabel="بازگشت به داشبورد"
                    dataTourTarget="financial-accounts-overview"
                    actions={
                        <Link
                            href={'/workspaces/' + workspace.id + '/ledger'}
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border px-3 text-sm font-semibold text-primary transition hover:bg-muted"
                        >
                            مشاهده دفترکل و ثبت تراکنش‌ها
                        </Link>
                    }
                />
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

                {reservationReturnHref && (
                    <section className="relative isolate overflow-hidden rounded-3xl border border-primary/20 bg-gradient-to-br from-primary/10 via-background to-background p-5 shadow-sm sm:p-6">
                        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div className="space-y-1">
                                {!canManage && (
                                    <p className="text-sm leading-6 text-muted-foreground">
                                        برای ساخت حساب مالی، از مالک فضای کاری
                                        درخواست دسترسی مدیریت حساب‌ها کنید.
                                    </p>
                                )}
                                <p className="text-base font-semibold">
                                    {createdAccount
                                        ? 'حساب مالی با موفقیت ایجاد شد'
                                        : 'بازگشت به ثبت رزرو هتل'}
                                </p>
                                <p className="text-sm leading-6 text-muted-foreground">
                                    {createdAccount
                                        ? 'حساب «' +
                                          createdAccount.name +
                                          '» آماده انتخاب است. با بازگشت، پیش‌نویس رزرو بازیابی می‌شود.'
                                        : 'پیش‌نویس رزرو در همین نشست نگهداری شده است؛ بعد از ساخت حساب به فرم رزرو برگردید.'}
                                </p>
                            </div>
                            <Link
                                href={reservationReturnHref}
                                className="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground shadow-sm transition hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                            >
                                <ArrowRight className="size-4" />
                                بازگشت به فرم رزرو
                            </Link>
                        </div>
                    </section>
                )}

                {canManage && (
                    <BusinessTaskSection
                        className="financial-account-create-card"
                        title="تعریف حساب جدید"
                        description="حساب مالی جدید را با نوع، ارز و اطلاعات بانکی ثبت کنید."
                    >
                        <form
                            data-lenya-tour-target="financial-accounts-create"
                            onSubmit={submit}
                            className="grid gap-4 md:grid-cols-2"
                            noValidate
                        >
                            <div className="space-y-2">
                                <Label htmlFor="name">نام حساب</Label>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    aria-invalid={Boolean(
                                        accountValidation.errors.name ||
                                        form.errors.name,
                                    )}
                                    aria-describedby={
                                        accountValidation.errors.name ||
                                        form.errors.name
                                            ? 'financial-account-name-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        accountValidation.validateField('name')
                                    }
                                    onChange={(event) =>
                                        setAccountField(
                                            'name',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={120}
                                    required
                                />
                                <InputError
                                    id="financial-account-name-error"
                                    message={
                                        accountValidation.errors.name ??
                                        form.errors.name
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="type">نوع حساب</Label>
                                <select
                                    id="type"
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.type}
                                    aria-invalid={Boolean(
                                        accountValidation.errors.type ||
                                        form.errors.type,
                                    )}
                                    aria-describedby={
                                        accountValidation.errors.type ||
                                        form.errors.type
                                            ? 'financial-account-type-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        accountValidation.validateField('type')
                                    }
                                    onChange={(event) =>
                                        setAccountField(
                                            'type',
                                            event.target.value as AccountType,
                                        )
                                    }
                                >
                                    {Object.entries(typeLabels).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError
                                    id="financial-account-type-error"
                                    message={
                                        accountValidation.errors.type ??
                                        form.errors.type
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="currency">
                                    کد ارز (سه حرف انگلیسی)
                                </Label>
                                <Input
                                    id="currency"
                                    value={form.data.currency}
                                    aria-invalid={Boolean(
                                        accountValidation.errors.currency ||
                                        form.errors.currency,
                                    )}
                                    aria-describedby={
                                        accountValidation.errors.currency ||
                                        form.errors.currency
                                            ? 'financial-account-currency-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        accountValidation.validateField(
                                            'currency',
                                        )
                                    }
                                    onChange={(event) =>
                                        setAccountField(
                                            'currency',
                                            event.target.value
                                                .toUpperCase()
                                                .replace(/[^A-Z]/g, '')
                                                .slice(0, 3),
                                        )
                                    }
                                    maxLength={3}
                                    placeholder="مانند USD یا IRR"
                                    required
                                />
                                <InputError
                                    id="financial-account-currency-error"
                                    message={
                                        accountValidation.errors.currency ??
                                        form.errors.currency
                                    }
                                />
                            </div>

                            {workspace.type === 'business' &&
                                sharedAccounts.length > 0 && (
                                    <div className="space-y-2 md:col-span-2">
                                        <Label htmlFor="shared_account_id">
                                            اتصال به حساب شخصی
                                        </Label>
                                        <select
                                            id="shared_account_id"
                                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                            value={form.data.shared_account_id}
                                            aria-invalid={Boolean(
                                                accountValidation.errors
                                                    .shared_account_id ||
                                                form.errors.shared_account_id,
                                            )}
                                            aria-describedby={
                                                accountValidation.errors
                                                    .shared_account_id ||
                                                form.errors.shared_account_id
                                                    ? 'financial-account-shared-error'
                                                    : undefined
                                            }
                                            onBlur={() =>
                                                accountValidation.validateField(
                                                    'shared_account_id',
                                                )
                                            }
                                            onChange={(event) =>
                                                setAccountField(
                                                    'shared_account_id',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                حساب مستقل برای این فضای کاری
                                            </option>
                                            {sharedAccounts
                                                .filter(
                                                    (account) =>
                                                        account.type ===
                                                            form.data.type &&
                                                        account.currency ===
                                                            form.data.currency,
                                                )
                                                .map((account) => (
                                                    <option
                                                        key={account.id}
                                                        value={account.id}
                                                    >
                                                        {account.name} ·{' '}
                                                        {account.currency}
                                                    </option>
                                                ))}
                                        </select>
                                        <p className="text-xs leading-5 text-muted-foreground">
                                            با انتخاب یک حساب شخصی، این حساب در
                                            کسب‌وکار فقط به‌عنوان مسیر ثبت دفترکل
                                            استفاده می‌شود و موجودی آن در نمای
                                            مالی شخصی یکپارچه خواهد بود.
                                        </p>
                                        <InputError
                                            id="financial-account-shared-error"
                                            message={
                                                accountValidation.errors
                                                    .shared_account_id ??
                                                form.errors.shared_account_id
                                            }
                                        />
                                    </div>
                                )}

                            <div className="space-y-2">
                                <Label htmlFor="institution_name">
                                    نام بانک یا مؤسسه (اختیاری)
                                </Label>
                                <Input
                                    id="institution_name"
                                    value={form.data.institution_name}
                                    aria-invalid={Boolean(
                                        accountValidation.errors
                                            .institution_name ||
                                        form.errors.institution_name,
                                    )}
                                    aria-describedby={
                                        accountValidation.errors
                                            .institution_name ||
                                        form.errors.institution_name
                                            ? 'financial-account-institution-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        accountValidation.validateField(
                                            'institution_name',
                                        )
                                    }
                                    onChange={(event) =>
                                        setAccountField(
                                            'institution_name',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={120}
                                />
                                <InputError
                                    id="financial-account-institution-error"
                                    message={
                                        accountValidation.errors
                                            .institution_name ??
                                        form.errors.institution_name
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="reference_hint">
                                    شناسه نمایشی یا چهار رقم پایانی (اختیاری)
                                </Label>
                                <Input
                                    id="reference_hint"
                                    value={form.data.reference_hint}
                                    aria-invalid={Boolean(
                                        accountValidation.errors
                                            .reference_hint ||
                                        form.errors.reference_hint,
                                    )}
                                    aria-describedby={
                                        accountValidation.errors
                                            .reference_hint ||
                                        form.errors.reference_hint
                                            ? 'financial-account-reference-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        accountValidation.validateField(
                                            'reference_hint',
                                        )
                                    }
                                    onChange={(event) =>
                                        setAccountField(
                                            'reference_hint',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={32}
                                />
                                <InputError
                                    id="financial-account-reference-error"
                                    message={
                                        accountValidation.errors
                                            .reference_hint ??
                                        form.errors.reference_hint
                                    }
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="branch_id">شعبه</Label>
                                <select
                                    id="branch_id"
                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.branch_id}
                                    aria-invalid={Boolean(
                                        accountValidation.errors.branch_id ||
                                        form.errors.branch_id,
                                    )}
                                    aria-describedby={
                                        accountValidation.errors.branch_id ||
                                        form.errors.branch_id
                                            ? 'financial-account-branch-error'
                                            : undefined
                                    }
                                    onBlur={() =>
                                        accountValidation.validateField(
                                            'branch_id',
                                        )
                                    }
                                    onChange={(event) =>
                                        setAccountField(
                                            'branch_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">
                                        مشترک در کل فضای کاری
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
                                    id="financial-account-branch-error"
                                    message={
                                        accountValidation.errors.branch_id ??
                                        form.errors.branch_id
                                    }
                                />
                            </div>

                            <div className="flex items-center gap-3 md:col-span-2">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    <Plus className="ml-2 size-4" />
                                    ثبت حساب
                                </Button>
                            </div>
                        </form>
                    </BusinessTaskSection>
                )}

                <section className="space-y-3">
                    <h2 className="font-semibold">
                        فهرست حساب‌ها ({accounts.length})
                    </h2>
                    {accounts.length === 0 ? (
                        <div
                            data-lenya-tour-target="financial-accounts-list"
                            className="rounded-xl border p-8 text-center"
                        >
                            <Wallet className="mx-auto mb-3 size-9 text-muted-foreground" />
                            <p className="font-medium">
                                هنوز حسابی تعریف نشده است.
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                اولین صندوق یا حساب مالی این فضای کاری را ثبت
                                کنید.
                            </p>
                        </div>
                    ) : (
                        <div
                            data-lenya-tour-target="financial-accounts-list"
                            className="grid gap-3 md:grid-cols-2"
                        >
                            {accounts.map((account) => (
                                <article
                                    key={account.id}
                                    className="rounded-xl border p-4"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div>
                                            <h3 className="font-semibold">
                                                {account.name}
                                            </h3>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {typeLabels[account.type]} ·{' '}
                                                {account.currency}
                                                {account.isShared
                                                    ? ' · پیوند به حساب شخصی'
                                                    : ''}
                                            </p>
                                        </div>
                                        <span className="rounded-full bg-muted px-3 py-1 text-xs">
                                            {account.isActive
                                                ? 'فعال'
                                                : 'غیرفعال'}
                                        </span>
                                    </div>
                                    <div className="mt-3 space-y-1 text-sm text-muted-foreground">
                                        <p className="font-medium text-foreground">
                                            مانده محاسبه‌شده:{' '}
                                            <span className="tabular-nums">
                                                {formatCurrencyAmount(
                                                    account.balance,
                                                    account.currency,
                                                )}
                                            </span>
                                        </p>
                                        <p>
                                            شعبه:{' '}
                                            {account.branchName ??
                                                'مشترک در فضای کاری'}
                                        </p>
                                        {account.institutionName && (
                                            <p>
                                                مؤسسه: {account.institutionName}
                                            </p>
                                        )}
                                        {account.referenceHint && (
                                            <p>
                                                شناسه: {account.referenceHint}
                                            </p>
                                        )}
                                    </div>
                                    {canManage &&
                                        editingAccountId === account.id && (
                                            <form
                                                id={`edit-financial-account-form-${account.id}`}
                                                noValidate
                                                onSubmit={submitEdit}
                                                className="mt-4 grid gap-3 rounded-lg border bg-muted/20 p-3 sm:grid-cols-2"
                                            >
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={
                                                            'edit-name-' +
                                                            account.id
                                                        }
                                                    >
                                                        نام حساب
                                                    </Label>
                                                    <Input
                                                        id={
                                                            'edit-name-' +
                                                            account.id
                                                        }
                                                        value={
                                                            editForm.data.name
                                                        }
                                                        onChange={(event) =>
                                                            setEditAccountField(
                                                                'name',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        onBlur={() =>
                                                            editValidation.validateField(
                                                                'name',
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            editForm.errors
                                                                .name ??
                                                            editValidation
                                                                .errors.name,
                                                        )}
                                                        aria-describedby={
                                                            editForm.errors
                                                                .name ||
                                                            editValidation
                                                                .errors.name
                                                                ? `edit-account-name-error-${account.id}`
                                                                : undefined
                                                        }
                                                        maxLength={120}
                                                        required
                                                    />
                                                    <InputError
                                                        id={`edit-account-name-error-${account.id}`}
                                                        role="alert"
                                                        message={
                                                            editForm.errors
                                                                .name ??
                                                            editValidation
                                                                .errors.name
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={
                                                            'edit-type-' +
                                                            account.id
                                                        }
                                                    >
                                                        نوع حساب
                                                    </Label>
                                                    <select
                                                        id={
                                                            'edit-type-' +
                                                            account.id
                                                        }
                                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                        value={
                                                            editForm.data.type
                                                        }
                                                        onChange={(event) =>
                                                            setEditAccountField(
                                                                'type',
                                                                event.target
                                                                    .value as AccountType,
                                                            )
                                                        }
                                                        onBlur={() =>
                                                            editValidation.validateField(
                                                                'type',
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            editForm.errors
                                                                .type ??
                                                            editValidation
                                                                .errors.type,
                                                        )}
                                                        aria-describedby={
                                                            editForm.errors
                                                                .type ||
                                                            editValidation
                                                                .errors.type
                                                                ? `edit-account-type-error-${account.id}`
                                                                : undefined
                                                        }
                                                        disabled={
                                                            account.hasTransactions
                                                        }
                                                    >
                                                        {Object.entries(
                                                            typeLabels,
                                                        ).map(
                                                            ([
                                                                value,
                                                                label,
                                                            ]) => (
                                                                <option
                                                                    key={value}
                                                                    value={
                                                                        value
                                                                    }
                                                                >
                                                                    {label}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    <InputError
                                                        id={`edit-account-type-error-${account.id}`}
                                                        role="alert"
                                                        message={
                                                            editForm.errors
                                                                .type ??
                                                            editValidation
                                                                .errors.type
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={
                                                            'edit-currency-' +
                                                            account.id
                                                        }
                                                    >
                                                        واحد پول
                                                    </Label>
                                                    <Input
                                                        id={
                                                            'edit-currency-' +
                                                            account.id
                                                        }
                                                        value={
                                                            editForm.data
                                                                .currency
                                                        }
                                                        onChange={(event) =>
                                                            setEditAccountField(
                                                                'currency',
                                                                event.target.value
                                                                    .toUpperCase()
                                                                    .replace(
                                                                        /[^A-Z]/g,
                                                                        '',
                                                                    )
                                                                    .slice(
                                                                        0,
                                                                        3,
                                                                    ),
                                                            )
                                                        }
                                                        onBlur={() =>
                                                            editValidation.validateField(
                                                                'currency',
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            editForm.errors
                                                                .currency ??
                                                            editValidation
                                                                .errors
                                                                .currency,
                                                        )}
                                                        aria-describedby={
                                                            editForm.errors
                                                                .currency ||
                                                            editValidation
                                                                .errors.currency
                                                                ? `edit-account-currency-error-${account.id}`
                                                                : undefined
                                                        }
                                                        maxLength={3}
                                                        disabled={
                                                            account.hasTransactions
                                                        }
                                                        required
                                                    />
                                                    <InputError
                                                        id={`edit-account-currency-error-${account.id}`}
                                                        role="alert"
                                                        message={
                                                            editForm.errors
                                                                .currency ??
                                                            editValidation
                                                                .errors.currency
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={
                                                            'edit-branch-' +
                                                            account.id
                                                        }
                                                    >
                                                        شعبه
                                                    </Label>
                                                    <select
                                                        id={
                                                            'edit-branch-' +
                                                            account.id
                                                        }
                                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                        value={
                                                            editForm.data
                                                                .branch_id
                                                        }
                                                        onChange={(event) =>
                                                            setEditAccountField(
                                                                'branch_id',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        onBlur={() =>
                                                            editValidation.validateField(
                                                                'branch_id',
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            editForm.errors
                                                                .branch_id ??
                                                            editValidation
                                                                .errors
                                                                .branch_id,
                                                        )}
                                                        aria-describedby={
                                                            editForm.errors
                                                                .branch_id ||
                                                            editValidation
                                                                .errors
                                                                .branch_id
                                                                ? `edit-account-branch-error-${account.id}`
                                                                : undefined
                                                        }
                                                        disabled={
                                                            account.hasTransactions
                                                        }
                                                    >
                                                        <option value="">
                                                            کل فضای کاری
                                                        </option>
                                                        {branches.map(
                                                            (branch) => (
                                                                <option
                                                                    key={
                                                                        branch.id
                                                                    }
                                                                    value={
                                                                        branch.id
                                                                    }
                                                                >
                                                                    {
                                                                        branch.name
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    <InputError
                                                        id={`edit-account-branch-error-${account.id}`}
                                                        role="alert"
                                                        message={
                                                            editForm.errors
                                                                .branch_id ??
                                                            editValidation
                                                                .errors
                                                                .branch_id
                                                        }
                                                    />
                                                </div>
                                                {workspace.type ===
                                                    'business' &&
                                                    sharedAccounts.length >
                                                        0 && (
                                                        <div className="space-y-2 sm:col-span-2">
                                                            <Label
                                                                htmlFor={
                                                                    'edit-shared-account-' +
                                                                    account.id
                                                                }
                                                            >
                                                                اتصال به حساب
                                                                شخصی
                                                            </Label>
                                                            <select
                                                                id={
                                                                    'edit-shared-account-' +
                                                                    account.id
                                                                }
                                                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                                value={
                                                                    editForm
                                                                        .data
                                                                        .shared_account_id
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setEditAccountField(
                                                                        'shared_account_id',
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                                onBlur={() =>
                                                                    editValidation.validateField(
                                                                        'shared_account_id',
                                                                    )
                                                                }
                                                                aria-invalid={Boolean(
                                                                    editForm
                                                                        .errors
                                                                        .shared_account_id ??
                                                                    editValidation
                                                                        .errors
                                                                        .shared_account_id,
                                                                )}
                                                                aria-describedby={
                                                                    editForm
                                                                        .errors
                                                                        .shared_account_id ||
                                                                    editValidation
                                                                        .errors
                                                                        .shared_account_id
                                                                        ? `edit-account-shared-error-${account.id}`
                                                                        : undefined
                                                                }
                                                            >
                                                                <option value="">
                                                                    بدون پیوند ·
                                                                    حساب مستقل
                                                                </option>
                                                                {sharedAccounts
                                                                    .filter(
                                                                        (
                                                                            sharedAccount,
                                                                        ) =>
                                                                            sharedAccount.type ===
                                                                                editForm
                                                                                    .data
                                                                                    .type &&
                                                                            sharedAccount.currency ===
                                                                                editForm
                                                                                    .data
                                                                                    .currency,
                                                                    )
                                                                    .map(
                                                                        (
                                                                            sharedAccount,
                                                                        ) => (
                                                                            <option
                                                                                key={
                                                                                    sharedAccount.id
                                                                                }
                                                                                value={
                                                                                    sharedAccount.id
                                                                                }
                                                                            >
                                                                                {
                                                                                    sharedAccount.name
                                                                                }{' '}
                                                                                ·{' '}
                                                                                {
                                                                                    sharedAccount.currency
                                                                                }
                                                                            </option>
                                                                        ),
                                                                    )}
                                                            </select>
                                                            <InputError
                                                                id={`edit-account-shared-error-${account.id}`}
                                                                role="alert"
                                                                message={
                                                                    editForm
                                                                        .errors
                                                                        .shared_account_id ??
                                                                    editValidation
                                                                        .errors
                                                                        .shared_account_id
                                                                }
                                                            />
                                                        </div>
                                                    )}
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={
                                                            'edit-institution-' +
                                                            account.id
                                                        }
                                                    >
                                                        بانک یا مؤسسه
                                                    </Label>
                                                    <Input
                                                        id={
                                                            'edit-institution-' +
                                                            account.id
                                                        }
                                                        value={
                                                            editForm.data
                                                                .institution_name
                                                        }
                                                        onChange={(event) =>
                                                            setEditAccountField(
                                                                'institution_name',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        onBlur={() =>
                                                            editValidation.validateField(
                                                                'institution_name',
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            editForm.errors
                                                                .institution_name ??
                                                            editValidation
                                                                .errors
                                                                .institution_name,
                                                        )}
                                                        aria-describedby={
                                                            editForm.errors
                                                                .institution_name ||
                                                            editValidation
                                                                .errors
                                                                .institution_name
                                                                ? `edit-account-institution-error-${account.id}`
                                                                : undefined
                                                        }
                                                        maxLength={120}
                                                    />
                                                    <InputError
                                                        id={`edit-account-institution-error-${account.id}`}
                                                        role="alert"
                                                        message={
                                                            editForm.errors
                                                                .institution_name ??
                                                            editValidation
                                                                .errors
                                                                .institution_name
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-2">
                                                    <Label
                                                        htmlFor={
                                                            'edit-reference-' +
                                                            account.id
                                                        }
                                                    >
                                                        شناسه نمایشی
                                                    </Label>
                                                    <Input
                                                        id={
                                                            'edit-reference-' +
                                                            account.id
                                                        }
                                                        value={
                                                            editForm.data
                                                                .reference_hint
                                                        }
                                                        onChange={(event) =>
                                                            setEditAccountField(
                                                                'reference_hint',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        onBlur={() =>
                                                            editValidation.validateField(
                                                                'reference_hint',
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            editForm.errors
                                                                .reference_hint ??
                                                            editValidation
                                                                .errors
                                                                .reference_hint,
                                                        )}
                                                        aria-describedby={
                                                            editForm.errors
                                                                .reference_hint ||
                                                            editValidation
                                                                .errors
                                                                .reference_hint
                                                                ? `edit-account-reference-error-${account.id}`
                                                                : undefined
                                                        }
                                                        maxLength={32}
                                                    />
                                                    <InputError
                                                        id={`edit-account-reference-error-${account.id}`}
                                                        role="alert"
                                                        message={
                                                            editForm.errors
                                                                .reference_hint ??
                                                            editValidation
                                                                .errors
                                                                .reference_hint
                                                        }
                                                    />
                                                </div>
                                                {account.hasTransactions && (
                                                    <p className="text-xs text-muted-foreground sm:col-span-2">
                                                        این حساب سابقه مالی
                                                        دارد؛ نوع، ارز و شعبه
                                                        قفل هستند و فقط مشخصات
                                                        نمایشی قابل ویرایش‌اند.
                                                    </p>
                                                )}
                                                {(Object.keys(editForm.errors)
                                                    .length > 0 ||
                                                    Object.keys(
                                                        editValidation.errors,
                                                    ).length > 0) && (
                                                    <p
                                                        role="alert"
                                                        className="text-sm text-destructive sm:col-span-2"
                                                    >
                                                        {translate(
                                                            locale,
                                                            'forms.validation.summary',
                                                        )}
                                                    </p>
                                                )}
                                                <div className="flex justify-end sm:col-span-2">
                                                    <Button
                                                        type="submit"
                                                        disabled={
                                                            editForm.processing
                                                        }
                                                    >
                                                        ذخیره تغییرات
                                                    </Button>
                                                </div>
                                            </form>
                                        )}
                                    {canManage && (
                                        <div className="mt-4 flex justify-end gap-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    editingAccountId ===
                                                    account.id
                                                        ? setEditingAccountId(
                                                              null,
                                                          )
                                                        : startEditing(account)
                                                }

                                                className="min-h-11"
                                            >
                                                {editingAccountId === account.id
                                                    ? 'بستن ویرایش'
                                                    : 'ویرایش'}
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant={
                                                    account.isActive
                                                        ? 'outline'
                                                        : 'default'
                                                }
                                                disabled={
                                                    pendingAccountId !== null
                                                }
                                                onClick={() =>
                                                    toggleAccountStatus(account)
                                                }

                                                className="min-h-11"
                                            >
                                                {pendingAccountId === account.id
                                                    ? 'در حال ذخیره...'
                                                    : account.isActive
                                                      ? 'غیرفعال‌کردن حساب'
                                                      : 'فعال‌کردن حساب'}
                                            </Button>
                                        </div>
                                    )}
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                <p className="text-xs text-muted-foreground">
                    در این مرحله فقط مشخصات حساب ثبت می‌شود؛ موجودی و گردش مالی
                    پس از راه‌اندازی دفترکل محاسبه خواهد شد.
                </p>
            </div>
        </>
    );
}
