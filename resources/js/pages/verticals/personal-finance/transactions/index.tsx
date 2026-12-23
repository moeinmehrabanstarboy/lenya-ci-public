import { useMemo, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Plus,
    Search,
    TrendingDown,
    TrendingUp,
    Undo2,
    Wallet,
} from 'lucide-react';
import { toast } from 'sonner';
import { formatCurrencyAmount } from '@/lib/finance';
import { normalizeLocale, translate } from '@/lib/locale';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import {
    FinancialCategoryPicker,
    financialCategoryColors,
    financialCategoryIconChoices,
} from '@/components/verticals/personal-finance/financial-category-picker';
import { FinanceSelect } from '@/components/verticals/personal-finance/finance-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { MoneyInput } from '@/components/ui/money-input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import {
    FinanceShell,
    SectionCard,
    TypeBadge,
} from '@/components/verticals/personal-finance/finance-kit';

type TransactionType = 'income' | 'expense' | 'transfer' | 'reversal';
type Account = { id: number; name: string; currency: string };
type Category = {
    id: number;
    name: string;
    type: 'income' | 'expense';
    icon?: string | null;
    color?: string | null;
    is_system?: boolean;
};
type Entry = {
    id: number;
    type: TransactionType;
    amount: string;
    currency: string;
    description: string | null;
    occurredAt: string;
    workspaceName?: string | null;
    accounts: string[];
    category: string | null;
    reversalOfId: number | null;
    reversedById: number | null;
    canReverse: boolean;
};
type Filters = { from: string; to: string; type: string; search: string };
type Props = {
    workspace: { id: number; name: string; timezone: string };
    accounts: Account[];
    categories: Category[];
    entries: {
        data: Entry[];
        current_page: number;
        last_page: number;
        total: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: Filters;
};

const typeLabels: Record<TransactionType, string> = {
    income: 'درآمد',
    expense: 'هزینه',
    transfer: 'انتقال',
    reversal: 'برگشت',
};

function localDateTimeValue(): string {
    const date = new Date();
    const offset = date.getTimezoneOffset() * 60000;
    return new Date(date.getTime() - offset).toISOString().slice(0, 16);
}

function formatAmount(amount: string, currency: string): string {
    return formatCurrencyAmount(amount, currency);
}

function formatDate(value: string, timezone: string): string {
    return formatPersianDateTime(value, timezone);
}

export default function PersonalFinanceTransactions({
    workspace,
    accounts,
    categories,
    entries,
    filters,
}: Props) {
    const [showForm, setShowForm] = useState(false);
    const [showCategoryForm, setShowCategoryForm] = useState(false);
    const [query, setQuery] = useState(filters.search);
    const [kind, setKind] = useState(filters.type);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [reversingId, setReversingId] = useState<number | null>(null);
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const idempotencyKey = useRef('');
    const form = useForm({
        type: 'expense' as 'income' | 'expense' | 'transfer',
        amount: '',
        currency: '',
        financial_account_id: '',
        destination_account_id: '',
        category_id: '',
        description: '',
        occurred_at: localDateTimeValue(),
        idempotency_key: '',
    });
    const reverseForm = useForm({ reason: '' });
    const categoryForm = useForm({
        type: 'expense' as 'income' | 'expense',
        name: '',
        icon: 'shapes',
        color: financialCategoryColors[0],
    });
    const transactionValidation = useSmartFormValidation(
        form.data,
        {
            amount: {
                label: translate(locale, 'forms.field.amount'),
                type: 'number',
                required: true,
                min: 0.0001,
            },
            financial_account_id: {
                label: translate(locale, 'forms.field.financialAccount'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            destination_account_id: {
                label: translate(locale, 'forms.field.destinationAccount'),
                type: 'number',
                integer: true,
                required: form.data.type === 'transfer',
                min: 1,
            },
            category_id: {
                label: translate(locale, 'forms.field.category'),
                type: 'number',
                integer: true,
                required: form.data.type !== 'transfer',
                min: 1,
            },
            currency: {
                label: translate(locale, 'forms.field.currency'),
                required: true,
                minLength: 3,
                maxLength: 3,
            },
            occurred_at: {
                label: translate(locale, 'forms.field.occurredAt'),
                type: 'date',
                required: true,
            },
            description: {
                label: translate(locale, 'forms.field.description'),
                maxLength: 255,
            },
        },
        locale,
    );
    const transactionErrorMessages = [
        ...Object.values(transactionValidation.errors).filter(
            (message): message is string => typeof message === 'string',
        ),
        ...Object.values(form.errors).filter(
            (message): message is string => typeof message === 'string',
        ),
    ];
    const transactionErrorSummaryId =
        transactionErrorMessages.length > 0
            ? 'transaction-validation-errors'
            : undefined;

    const selectedSource = useMemo(
        () =>
            accounts.find(
                (account) =>
                    String(account.id) === form.data.financial_account_id,
            ),
        [accounts, form.data.financial_account_id],
    );
    const categoriesForType = useMemo(
        () => categories.filter((category) => category.type === form.data.type),
        [categories, form.data.type],
    );
    const destinationOptions = useMemo(
        () =>
            accounts.filter(
                (account) =>
                    account.currency === selectedSource?.currency &&
                    account.id !== selectedSource?.id,
            ),
        [accounts, selectedSource],
    );

    const openCreate = () => {
        idempotencyKey.current = '';
        form.reset();
        form.setData('occurred_at', localDateTimeValue());
        form.clearErrors();
        setShowForm(true);
    };

    const applyFilters = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/personal-finance/transactions',
            {
                search: query,
                type: kind,
                from,
                to,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const submitTransaction = (event: FormEvent) => {
        event.preventDefault();

        if (!transactionValidation.validate()) {
            document
                .querySelector<HTMLElement>(
                    '[aria-invalid="true"]:not([disabled])',
                )
                ?.focus();
            return;
        }

        if (!idempotencyKey.current) {
            idempotencyKey.current = crypto.randomUUID();
        }

        form.transform((data) => ({
            ...data,
            idempotency_key: idempotencyKey.current,
            financial_account_id: data.financial_account_id || null,
            destination_account_id: data.destination_account_id || null,
            category_id: data.category_id || null,
            description: data.description.trim() || null,
            occurred_at: new Date(data.occurred_at).toISOString(),
        }));
        form.post('/personal-finance/transactions', {
            onSuccess: () => {
                recordPlatformFeatureUse(
                    'personal-finance',
                    'financial.transaction.record',
                );
                transactionValidation.clearErrors();
                idempotencyKey.current = '';
                form.reset();
                setShowForm(false);
            },
        });
    };

    const submitCategory = (event: FormEvent) => {
        event.preventDefault();
        const name = categoryForm.data.name.trim();
        const type = categoryForm.data.type;
        if (!name || categoryForm.processing) return;

        categoryForm.transform((data) => ({ ...data, name }));
        categoryForm.post('/personal-finance/categories', {
            preserveScroll: true,
            onSuccess: () => {
                recordPlatformFeatureUse(
                    'personal-finance',
                    'financial.category.create',
                );
                router.reload({
                    only: ['categories'],
                    onSuccess: (page) => {
                        const refreshed =
                            (
                                page.props as unknown as {
                                    categories?: Category[];
                                }
                            ).categories ?? [];
                        const created = refreshed.find(
                            (item) =>
                                item.type === type &&
                                item.name.toLocaleLowerCase('fa') ===
                                    name.toLocaleLowerCase('fa'),
                        );

                        if (!created) {
                            toast.error(
                                'دسته‌بندی ذخیره شد، اما در فهرست پیدا نشد. دوباره صفحه را تازه‌سازی کنید.',
                            );
                            return;
                        }

                        form.setData('category_id', String(created.id));
                        toast.success(
                            'دسته‌بندی «' +
                                created.name +
                                '» با موفقیت ساخته شد.',
                            {
                                description:
                                    'از وقتی که برای نظم مالی‌تان می‌گذارید، سپاسگزاریم.',
                            },
                        );
                        categoryForm.reset();
                        categoryForm.setData('type', type);
                        setShowCategoryForm(false);
                    },
                    onError: () => {
                        toast.error(
                            'دسته ذخیره شد، اما دریافت فهرست تازه ناموفق بود. صفحه را تازه‌سازی کنید.',
                        );
                    },
                });
            },
            onError: (errors) => {
                toast.error(
                    String(
                        Object.values(errors)[0] ?? 'ذخیره دسته‌بندی انجام نشد.',
                    ),
                );
            },
        });
    };

    const submitReverse = (event: FormEvent, entryId: number) => {
        event.preventDefault();
        reverseForm.post(
            '/personal-finance/transactions/' + entryId + '/reverse',
            {
                onSuccess: () => {
                    reverseForm.reset();
                    setReversingId(null);
                },
            },
        );
    };

    const changeType = (type: 'income' | 'expense' | 'transfer') => {
        form.setData((current) => ({
            ...current,
            type,
            category_id: '',
            destination_account_id: '',
        }));
        form.clearErrors('category_id');
        form.clearErrors('destination_account_id');
        transactionValidation.clearFieldError('category_id');
        transactionValidation.clearFieldError('destination_account_id');
    };

    return (
        <FinanceShell
            title="تراکنش‌ها"
            subtitle={
                'دفتر ثبت درآمد، هزینه و انتقال‌های فضای شخصی «' +
                workspace.name +
                '».'
            }
            active="/personal-finance/transactions"
            live
            actions={
                <>
                    <Button onClick={openCreate}>
                        <Plus className="size-4" /> ثبت تراکنش
                    </Button>
                    <Button
                        variant="outline"
                        onClick={() => setShowCategoryForm((value) => !value)}
                    >
                        افزودن دسته‌بندی
                    </Button>
                </>
            }
        >
            {showCategoryForm && (
                <SectionCard
                    title="افزودن دسته‌بندی"
                    description="نوع، نام، نماد و رنگ دسته را یک‌جا انتخاب کنید؛ پس از ذخیره، دسته فوراً به فهرست اضافه و انتخاب می‌شود."
                >
                    <form
                        onSubmit={submitCategory}
                        className="grid items-start gap-4 sm:grid-cols-2"
                    >
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            نوع دسته‌بندی
                            <FinanceSelect
                                value={categoryForm.data.type}
                                onValueChange={(value) =>
                                    categoryForm.setData(
                                        'type',
                                        value as 'income' | 'expense',
                                    )
                                }
                                ariaLabel="نوع دسته‌بندی"
                                placeholder="انتخاب نوع دسته‌بندی"
                                menuLabel="نوع دسته‌بندی را انتخاب کنید"
                                density="comfortable"
                                options={[
                                    {
                                        value: 'expense',
                                        label: 'هزینه',
                                        description: 'مخارج، خریدها و پرداخت‌ها',
                                        tone: 'rose',
                                        icon: (
                                            <TrendingDown className="size-5" />
                                        ),
                                    },
                                    {
                                        value: 'income',
                                        label: 'درآمد',
                                        description:
                                            'حقوق، فروش و سایر دریافتی‌ها',
                                        tone: 'emerald',
                                        icon: <TrendingUp className="size-5" />,
                                    },
                                ]}
                            />
                        </label>
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            نام دسته‌بندی
                            <Input
                                value={categoryForm.data.name}
                                onChange={(event) =>
                                    categoryForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                                maxLength={120}
                                required
                                placeholder="مثلاً خوراک یا حقوق"
                            />
                        </label>
                        <div className="space-y-2 sm:col-span-2">
                            <p className="text-sm font-medium">نماد دسته‌بندی</p>
                            <div
                                className="flex flex-wrap gap-2"
                                aria-label="انتخاب آیکون"
                            >
                                {financialCategoryIconChoices.map(
                                    ([name, Icon]) => (
                                        <button
                                            key={name}
                                            type="button"
                                            onClick={() =>
                                                categoryForm.setData(
                                                    'icon',
                                                    name,
                                                )
                                            }
                                            aria-label={'انتخاب آیکون ' + name}
                                            aria-pressed={
                                                categoryForm.data.icon === name
                                            }
                                            className={
                                                'flex size-9 items-center justify-center rounded-lg border transition-colors focus-visible:ring-2 focus-visible:ring-ring ' +
                                                (categoryForm.data.icon === name
                                                    ? 'border-primary bg-primary/10 text-primary'
                                                    : 'hover:bg-muted')
                                            }
                                        >
                                            <Icon className="size-4" />
                                        </button>
                                    ),
                                )}
                            </div>
                        </div>
                        <div className="space-y-2 sm:col-span-2">
                            <p className="text-sm font-medium">رنگ دسته‌بندی</p>
                            <div
                                className="flex flex-wrap items-center gap-3"
                                aria-label="انتخاب رنگ"
                            >
                                {financialCategoryColors.map((color) => (
                                    <button
                                        key={color}
                                        type="button"
                                        onClick={() =>
                                            categoryForm.setData('color', color)
                                        }
                                        aria-label={'انتخاب رنگ ' + color}
                                        aria-pressed={
                                            categoryForm.data.color === color
                                        }
                                        className={
                                            'size-8 rounded-full border-2 transition-transform focus-visible:ring-2 focus-visible:ring-ring ' +
                                            (categoryForm.data.color === color
                                                ? 'scale-110 border-foreground'
                                                : 'border-transparent')
                                        }
                                        style={{ backgroundColor: color }}
                                    />
                                ))}
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center gap-2 sm:col-span-2">
                            <Button
                                type="submit"
                                disabled={
                                    categoryForm.processing ||
                                    !categoryForm.data.name.trim()
                                }
                            >
                                {categoryForm.processing
                                    ? 'در حال ذخیره…'
                                    : 'ساخت و افزودن دسته'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setShowCategoryForm(false)}
                            >
                                انصراف
                            </Button>
                        </div>
                        {Object.values(categoryForm.errors).length > 0 && (
                            <p
                                role="alert"
                                className="text-sm text-destructive sm:col-span-2"
                            >
                                {Object.values(categoryForm.errors).join(' · ')}
                            </p>
                        )}
                    </form>
                </SectionCard>
            )}

            {showForm && (
                <SectionCard
                    title="ثبت تراکنش جدید"
                    description="ثبت نهایی در دفترکل دوطرفه انجام می‌شود و پس از ثبت قابل ویرایش یا حذف نیست؛ اصلاح با ثبت معکوس انجام می‌شود."
                >
                    <form
                        onSubmit={submitTransaction}
                        className="grid grid-cols-1 items-start gap-4 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        {transactionErrorMessages.length > 0 ? (
                            <ul
                                id="transaction-validation-errors"
                                role="alert"
                                className="grid gap-1 rounded-xl border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive sm:col-span-2 lg:col-span-3"
                            >
                                {transactionErrorMessages.map(
                                    (message, index) => (
                                        <li key={index}>{message}</li>
                                    ),
                                )}
                            </ul>
                        ) : null}
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            نوع تراکنش
                            <FinanceSelect
                                value={form.data.type}
                                onValueChange={(value) =>
                                    changeType(
                                        value as
                                            | 'income'
                                            | 'expense'
                                            | 'transfer',
                                    )
                                }
                                ariaLabel="نوع تراکنش"
                                placeholder="انتخاب نوع تراکنش"
                                menuLabel="نوع حرکت مالی"
                                density="comfortable"
                                options={[
                                    {
                                        value: 'expense',
                                        label: 'هزینه',
                                        description: 'ثبت پرداخت‌ها و مخارج',
                                        tone: 'rose',
                                        icon: (
                                            <TrendingDown className="size-5" />
                                        ),
                                    },
                                    {
                                        value: 'income',
                                        label: 'درآمد',
                                        description: 'ثبت دریافتی‌ها و ورودی‌ها',
                                        tone: 'emerald',
                                        icon: <TrendingUp className="size-5" />,
                                    },
                                    {
                                        value: 'transfer',
                                        label: 'انتقال بین حساب‌ها',
                                        description:
                                            'جابجایی وجه بدون ثبت درآمد یا هزینه',
                                        tone: 'sky',
                                        icon: (
                                            <ArrowLeftRight className="size-5" />
                                        ),
                                    },
                                ]}
                            />
                        </label>
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            مبلغ
                            <MoneyInput
                                id="transaction-amount"
                                className="w-full"
                                value={form.data.amount}
                                aria-invalid={Boolean(
                                    transactionValidation.errors.amount ||
                                    form.errors.amount,
                                )}
                                aria-describedby={transactionErrorSummaryId}
                                onBlur={() =>
                                    transactionValidation.validateField(
                                        'amount',
                                    )
                                }
                                onValueChange={(value) => {
                                    form.setData('amount', value);
                                    form.clearErrors('amount');
                                    transactionValidation.clearFieldError(
                                        'amount',
                                    );
                                }}
                                currency={form.data.currency}
                                min="0.0001"
                                required
                            />
                        </label>
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            حساب مبدا
                            <FinanceSelect
                                value={form.data.financial_account_id}
                                onValueChange={(value) => {
                                    const account = accounts.find(
                                        (item) => String(item.id) === value,
                                    );
                                    form.setData((current) => ({
                                        ...current,
                                        financial_account_id: value,
                                        currency: account?.currency ?? '',
                                        destination_account_id: '',
                                    }));
                                    form.clearErrors('financial_account_id');
                                    form.clearErrors('destination_account_id');
                                    form.clearErrors('currency');
                                    transactionValidation.clearFieldError(
                                        'financial_account_id',
                                    );
                                    transactionValidation.clearFieldError(
                                        'destination_account_id',
                                    );
                                    transactionValidation.clearFieldError(
                                        'currency',
                                    );
                                }}
                                ariaLabel="حساب مبدا"
                                ariaInvalid={Boolean(
                                    transactionValidation.errors
                                        .financial_account_id ||
                                    form.errors.financial_account_id,
                                )}
                                ariaDescribedBy={transactionErrorSummaryId}
                                placeholder="انتخاب حساب مبدا"
                                menuLabel="حساب‌های شما"
                                emptyLabel="ابتدا یک حساب فعال ایجاد کنید."
                                required
                                density="comfortable"
                                options={accounts.map((account) => ({
                                    value: String(account.id),
                                    label: account.name,
                                    description:
                                        'حساب فعال · واحد پول ' +
                                        account.currency,
                                    metadata: account.currency,
                                    tone: 'sky',
                                    icon: <Wallet className="size-5" />,
                                }))}
                            />
                        </label>
                        {form.data.type === 'transfer' ? (
                            <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                                حساب مقصد
                                <FinanceSelect
                                    value={form.data.destination_account_id}
                                    onValueChange={(value) => {
                                        form.setData(
                                            'destination_account_id',
                                            value,
                                        );
                                        form.clearErrors(
                                            'destination_account_id',
                                        );
                                        transactionValidation.clearFieldError(
                                            'destination_account_id',
                                        );
                                    }}
                                    ariaLabel="حساب مقصد"
                                    ariaInvalid={Boolean(
                                        transactionValidation.errors
                                            .destination_account_id ||
                                        form.errors.destination_account_id,
                                    )}
                                    ariaDescribedBy={transactionErrorSummaryId}
                                    placeholder="انتخاب حساب مقصد"
                                    menuLabel="حساب‌های هم‌واحد"
                                    emptyLabel="حسابی با واحد پول مشابه موجود نیست."
                                    required
                                    density="comfortable"
                                    options={destinationOptions.map(
                                        (account) => ({
                                            value: String(account.id),
                                            label: account.name,
                                            description:
                                                'حساب مقصد · واحد پول ' +
                                                account.currency,
                                            metadata: account.currency,
                                            tone: 'violet',
                                            icon: <Wallet className="size-5" />,
                                        }),
                                    )}
                                />
                            </label>
                        ) : (
                            <div
                                className="min-w-0 sm:col-span-2 lg:col-span-3"
                                role="group"
                                tabIndex={-1}
                                aria-label="دسته‌بندی"
                                aria-invalid={Boolean(
                                    transactionValidation.errors.category_id ||
                                    form.errors.category_id,
                                )}
                                aria-describedby={transactionErrorSummaryId}
                            >
                                <FinancialCategoryPicker
                                    categories={categoriesForType}
                                    type={form.data.type}
                                    value={form.data.category_id}
                                    onChange={(value) => {
                                        form.setData('category_id', value);
                                        form.clearErrors('category_id');
                                        transactionValidation.clearFieldError(
                                            'category_id',
                                        );
                                    }}
                                    disabled={form.processing}
                                />
                                {!form.data.category_id && (
                                    <span className="mt-1 block text-xs text-muted-foreground">
                                        برای ثبت درآمد یا هزینه، یک دسته انتخاب
                                        کنید.
                                    </span>
                                )}
                            </div>
                        )}
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            واحد پول
                            <Input
                                id="transaction-currency"
                                value={form.data.currency}
                                readOnly
                                aria-invalid={Boolean(
                                    transactionValidation.errors.currency ||
                                    form.errors.currency,
                                )}
                                aria-describedby={transactionErrorSummaryId}
                                placeholder="با انتخاب حساب تعیین می‌شود"
                                required
                            />
                        </label>
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            تاریخ و زمان
                            <PersianDateInput
                                id="transaction-occurred-at"
                                type="datetime-local"
                                value={form.data.occurred_at}
                                aria-invalid={Boolean(
                                    transactionValidation.errors.occurred_at ||
                                    form.errors.occurred_at,
                                )}
                                aria-describedby={transactionErrorSummaryId}
                                onBlur={() =>
                                    transactionValidation.validateField(
                                        'occurred_at',
                                    )
                                }
                                onChange={(event) => {
                                    form.setData(
                                        'occurred_at',
                                        event.target.value,
                                    );
                                    form.clearErrors('occurred_at');
                                    transactionValidation.clearFieldError(
                                        'occurred_at',
                                    );
                                }}
                                required
                            />
                        </label>
                        <label className="space-y-1 text-sm sm:col-span-2 lg:col-span-3">
                            شرح (اختیاری)
                            <Input
                                id="transaction-description"
                                value={form.data.description}
                                aria-invalid={Boolean(
                                    transactionValidation.errors.description ||
                                    form.errors.description,
                                )}
                                aria-describedby={transactionErrorSummaryId}
                                onBlur={() =>
                                    transactionValidation.validateField(
                                        'description',
                                    )
                                }
                                onChange={(event) => {
                                    form.setData(
                                        'description',
                                        event.target.value,
                                    );
                                    form.clearErrors('description');
                                    transactionValidation.clearFieldError(
                                        'description',
                                    );
                                }}
                                maxLength={255}
                                placeholder="شرح کوتاه تراکنش"
                            />
                        </label>
                        <div className="flex items-center gap-2 sm:col-span-2 lg:col-span-3">
                            <Button
                                type="submit"
                                disabled={
                                    form.processing || accounts.length === 0
                                }
                            >
                                {form.processing
                                    ? 'در حال ثبت…'
                                    : 'ثبت در دفتر مالی'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setShowForm(false)}
                            >
                                انصراف
                            </Button>
                            {accounts.length === 0 && (
                                <span className="text-xs text-muted-foreground">
                                    ابتدا یک حساب فعال ایجاد کنید.
                                </span>
                            )}
                        </div>
                    </form>
                </SectionCard>
            )}

            <SectionCard
                title="دفتر تراکنش‌ها"
                description={String(entries.total) + ' ثبت مالی در فضای شخصی'}
            >
                <form
                    onSubmit={applyFilters}
                    data-lenya-tour-target="finance-transactions"
                    className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-5"
                >
                    <div className="relative lg:col-span-2">
                        <Search className="absolute top-3 right-3 size-4 text-muted-foreground" />
                        <Input
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            className="pr-9"
                            placeholder="جست‌وجوی شرح، حساب یا دسته…"
                            aria-label="جست‌وجوی تراکنش"
                        />
                    </div>
                    <FinanceSelect
                        value={kind || 'all'}
                        onValueChange={(value) =>
                            setKind(value === 'all' ? '' : value)
                        }
                        ariaLabel="فیلتر نوع تراکنش"
                        placeholder="همه انواع"
                        menuLabel="نمایش تراکنش‌ها"
                        density="compact"
                        options={[
                            {
                                value: 'all',
                                label: 'همه',
                                description: 'نمایش تمام تراکنش‌ها',
                                tone: 'slate',
                            },
                            {
                                value: 'income',
                                label: 'درآمد',
                                description: 'دریافتی‌ها و ورودی‌ها',
                                tone: 'emerald',
                                icon: <TrendingUp className="size-4" />,
                            },
                            {
                                value: 'expense',
                                label: 'هزینه',
                                description: 'پرداخت‌ها و مخارج',
                                tone: 'rose',
                                icon: <TrendingDown className="size-4" />,
                            },
                            {
                                value: 'transfer',
                                label: 'انتقال',
                                description: 'جابجایی بین حساب‌ها',
                                tone: 'sky',
                                icon: <ArrowLeftRight className="size-4" />,
                            },
                            {
                                value: 'reversal',
                                label: 'برگشت',
                                description: 'تراکنش‌های معکوس‌شده',
                                tone: 'amber',
                            },
                        ]}
                    />
                    <PersianDateInput
                        type="date"
                        value={from}
                        onChange={(event) => setFrom(event.target.value)}
                        aria-label="از تاریخ"
                    />
                    <PersianDateInput
                        type="date"
                        value={to}
                        onChange={(event) => setTo(event.target.value)}
                        aria-label="تا تاریخ"
                    />
                    <div className="flex gap-2 sm:col-span-2 lg:col-span-5">
                        <Button type="submit" size="sm">
                            اعمال فیلتر
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                setQuery('');
                                setKind('');
                                setFrom('');
                                setTo('');
                                router.get('/personal-finance/transactions');
                            }}
                        >
                            پاک کردن فیلترها
                        </Button>
                    </div>
                </form>

                {entries.data.length > 0 ? (
                    <div className="space-y-3">
                        {entries.data.map((entry) => (
                            <article
                                key={entry.id}
                                className="rounded-xl border p-4"
                            >
                                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                    <div className="min-w-0 space-y-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <TypeBadge
                                                type={typeLabels[entry.type]}
                                            />
                                            <span className="text-xs text-muted-foreground">
                                                #{entry.id}
                                            </span>
                                            {entry.reversedById && (
                                                <span className="rounded-full bg-muted px-2 py-1 text-xs">
                                                    برگشت خورده
                                                </span>
                                            )}
                                            {entry.reversalOfId && (
                                                <span className="rounded-full bg-muted px-2 py-1 text-xs">
                                                    برگشت ثبت #
                                                    {entry.reversalOfId}
                                                </span>
                                            )}
                                        </div>
                                        <p className="font-medium">
                                            {entry.description || 'بدون شرح'}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {[entry.category, ...entry.accounts]
                                                .filter(Boolean)
                                                .join(' · ') ||
                                                'بدون دسته‌بندی'}{' '}
                                            ·{' '}
                                            {entry.workspaceName ?? 'فضای شخصی'}
                                            ·{' '}
                                            {formatDate(
                                                entry.occurredAt,
                                                workspace.timezone,
                                            )}
                                        </p>
                                    </div>
                                    <p
                                        className="shrink-0 text-lg font-bold tabular-nums"
                                        dir="ltr"
                                    >
                                        {formatAmount(
                                            entry.amount,
                                            entry.currency,
                                        )}
                                    </p>
                                </div>
                                {entry.canReverse && (
                                    <div className="mt-3 border-t pt-3">
                                        {reversingId === entry.id ? (
                                            <form
                                                onSubmit={(event) =>
                                                    submitReverse(
                                                        event,
                                                        entry.id,
                                                    )
                                                }
                                                className="flex flex-col gap-2 sm:flex-row"
                                            >
                                                <Input
                                                    value={
                                                        reverseForm.data.reason
                                                    }
                                                    onChange={(event) =>
                                                        reverseForm.setData(
                                                            'reason',
                                                            event.target.value,
                                                        )
                                                    }
                                                    maxLength={255}
                                                    placeholder="دلیل برگشت (اختیاری)"
                                                />
                                                <Button
                                                    size="sm"
                                                    type="submit"
                                                    disabled={
                                                        reverseForm.processing
                                                    }
                                                >
                                                    <Undo2 className="size-4" />{' '}
                                                    تأیید برگشت
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    type="button"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setReversingId(null)
                                                    }
                                                >
                                                    انصراف
                                                </Button>
                                            </form>
                                        ) : (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                    reverseForm.reset();
                                                    reverseForm.clearErrors();
                                                    setReversingId(entry.id);
                                                }}
                                            >
                                                <Undo2 className="size-4" />{' '}
                                                برگشت تراکنش
                                            </Button>
                                        )}
                                        {Object.values(reverseForm.errors)
                                            .length > 0 &&
                                            reversingId === entry.id && (
                                                <p
                                                    role="alert"
                                                    className="mt-2 text-sm text-destructive"
                                                >
                                                    {Object.values(
                                                        reverseForm.errors,
                                                    ).join(' · ')}
                                                </p>
                                            )}
                                    </div>
                                )}
                            </article>
                        ))}
                    </div>
                ) : (
                    <div className="rounded-xl border border-dashed p-8 text-center">
                        <ArrowLeftRight className="mx-auto size-7 text-muted-foreground" />
                        <p className="mt-3 font-medium">
                            تراکنشی برای نمایش وجود ندارد.
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            با ثبت اولین درآمد، هزینه یا انتقال، دفتر مالی شخصی
                            شما تکمیل می‌شود.
                        </p>
                    </div>
                )}

                {entries.last_page > 1 && (
                    <nav
                        aria-label="صفحه‌بندی تراکنش‌ها"
                        className="mt-5 flex flex-wrap items-center justify-center gap-1"
                    >
                        {entries.links.map((link, index) => {
                            const label = link.label
                                .replace('&laquo;', '«')
                                .replace('&raquo;', '»');
                            return (
                                <Button
                                    key={index}
                                    size="sm"
                                    variant={
                                        link.active ? 'default' : 'outline'
                                    }
                                    disabled={!link.url}
                                    onClick={() =>
                                        link.url && router.visit(link.url)
                                    }
                                >
                                    {label}
                                </Button>
                            );
                        })}
                    </nav>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
