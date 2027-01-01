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
import { formatCurrencyAmountInLocale } from '@/lib/finance';
import { formatLocaleDateTime, normalizeLocale, translate } from '@/lib/locale';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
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

const typeLabelKeys: Record<TransactionType, string> = {
    income: 'personalFinance.overview.transactionType.income',
    expense: 'personalFinance.overview.transactionType.expense',
    transfer: 'personalFinance.overview.transactionType.transfer',
    reversal: 'personalFinance.overview.transactionType.reversal',
};

function localDateTimeValue(): string {
    const date = new Date();
    const offset = date.getTimezoneOffset() * 60000;
    return new Date(date.getTime() - offset).toISOString().slice(0, 16);
}

function formatAmount(
    amount: string,
    currency: string,
    locale: ReturnType<typeof normalizeLocale>,
): string {
    return formatCurrencyAmountInLocale(amount, currency, locale);
}

function formatDate(
    value: string,
    timezone: string,
    locale: ReturnType<typeof normalizeLocale>,
): string {
    return formatLocaleDateTime(value, locale, timezone);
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
    const t = (
        key: string,
        replacements?: Readonly<Record<string, string | number>>,
    ) => translate(locale, 'personalFinance.transactions.' + key, replacements);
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
                            toast.error(t('category.toast.notFound'));
                            return;
                        }

                        form.setData('category_id', String(created.id));
                        toast.success(
                            t('category.toast.created', { name: created.name }),
                            {
                                description: t(
                                    'category.toast.createdDescription',
                                ),
                            },
                        );
                        categoryForm.reset();
                        categoryForm.setData('type', type);
                        setShowCategoryForm(false);
                    },
                    onError: () => {
                        toast.error(t('category.toast.refreshFailed'));
                    },
                });
            },
            onError: (errors) => {
                toast.error(
                    String(
                        Object.values(errors)[0] ??
                            t('category.toast.saveFailed'),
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
            title={t('title')}
            subtitle={t('subtitle', { workspace: workspace.name })}
            active="/personal-finance/transactions"
            live
            actions={
                <>
                    <Button
                        onClick={openCreate}
                        data-lenya-tour-target="finance-transactions-create"
                    >
                        <Plus className="size-4" /> {t('actions.create')}
                    </Button>
                    <Button
                        variant="outline"
                        onClick={() => setShowCategoryForm((value) => !value)}
                    >
                        {t('actions.addCategory')}
                    </Button>
                </>
            }
        >
            {showCategoryForm && (
                <SectionCard
                    title={t('category.title')}
                    description={t('category.description')}
                >
                    <form
                        onSubmit={submitCategory}
                        className="grid items-start gap-4 sm:grid-cols-2"
                    >
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            {t('category.type')}
                            <FinanceSelect
                                value={categoryForm.data.type}
                                onValueChange={(value) =>
                                    categoryForm.setData(
                                        'type',
                                        value as 'income' | 'expense',
                                    )
                                }
                                ariaLabel={t('category.type')}
                                placeholder={t('category.typePlaceholder')}
                                menuLabel={t('category.typeMenu')}
                                density="comfortable"
                                options={[
                                    {
                                        value: 'expense',
                                        label: translate(
                                            locale,
                                            'personalFinance.overview.transactionType.expense',
                                        ),
                                        description: t(
                                            'category.expenseDescription',
                                        ),
                                        tone: 'rose',
                                        icon: (
                                            <TrendingDown className="size-5" />
                                        ),
                                    },
                                    {
                                        value: 'income',
                                        label: translate(
                                            locale,
                                            'personalFinance.overview.transactionType.income',
                                        ),
                                        description: t(
                                            'category.incomeDescription',
                                        ),
                                        tone: 'emerald',
                                        icon: <TrendingUp className="size-5" />,
                                    },
                                ]}
                            />
                        </label>
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            {t('category.name')}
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
                                placeholder={t('category.namePlaceholder')}
                            />
                        </label>
                        <div className="space-y-2 sm:col-span-2">
                            <p className="text-sm font-medium">
                                {t('category.iconLabel')}
                            </p>
                            <div
                                className="flex flex-wrap gap-2"
                                aria-label={t('category.iconSelect')}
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
                                            aria-label={t(
                                                'category.iconOption',
                                                { name },
                                            )}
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
                            <p className="text-sm font-medium">
                                {t('category.colorLabel')}
                            </p>
                            <div
                                className="flex flex-wrap items-center gap-3"
                                aria-label={t('category.colorSelect')}
                            >
                                {financialCategoryColors.map((color) => (
                                    <button
                                        key={color}
                                        type="button"
                                        onClick={() =>
                                            categoryForm.setData('color', color)
                                        }
                                        aria-label={t('category.colorOption', {
                                            color,
                                        })}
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
                                    ? t('category.saving')
                                    : t('category.create')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setShowCategoryForm(false)}
                            >
                                {t('actions.cancel')}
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
                    title={t('form.title')}
                    description={t('form.description')}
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
                            {t('form.type')}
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
                                ariaLabel={t('form.type')}
                                placeholder={t('form.typePlaceholder')}
                                menuLabel={t('form.typeMenu')}
                                density="comfortable"
                                options={[
                                    {
                                        value: 'expense',
                                        label: translate(
                                            locale,
                                            'personalFinance.overview.transactionType.expense',
                                        ),
                                        description: t(
                                            'form.expenseDescription',
                                        ),
                                        tone: 'rose',
                                        icon: (
                                            <TrendingDown className="size-5" />
                                        ),
                                    },
                                    {
                                        value: 'income',
                                        label: translate(
                                            locale,
                                            'personalFinance.overview.transactionType.income',
                                        ),
                                        description: t(
                                            'form.incomeDescription',
                                        ),
                                        tone: 'emerald',
                                        icon: <TrendingUp className="size-5" />,
                                    },
                                    {
                                        value: 'transfer',
                                        label: t('form.transferLabel'),
                                        description: t(
                                            'form.transferDescription',
                                        ),
                                        tone: 'sky',
                                        icon: (
                                            <ArrowLeftRight className="size-5" />
                                        ),
                                    },
                                ]}
                            />
                        </label>
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            {t('form.amount')}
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
                            {t('form.sourceAccount')}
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
                                ariaLabel={t('form.sourceAccount')}
                                ariaInvalid={Boolean(
                                    transactionValidation.errors
                                        .financial_account_id ||
                                    form.errors.financial_account_id,
                                )}
                                ariaDescribedBy={transactionErrorSummaryId}
                                placeholder={t('form.sourceAccountPlaceholder')}
                                menuLabel={t('form.sourceAccountMenu')}
                                emptyLabel={t('form.sourceAccountEmpty')}
                                required
                                density="comfortable"
                                options={accounts.map((account) => ({
                                    value: String(account.id),
                                    label: account.name,
                                    description: t('form.sourceAccountHint', {
                                        currency: account.currency,
                                    }),
                                    metadata: account.currency,
                                    tone: 'sky',
                                    icon: <Wallet className="size-5" />,
                                }))}
                            />
                        </label>
                        {form.data.type === 'transfer' ? (
                            <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                                {t('form.destinationAccount')}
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
                                    ariaLabel={t('form.destinationAccount')}
                                    ariaInvalid={Boolean(
                                        transactionValidation.errors
                                            .destination_account_id ||
                                        form.errors.destination_account_id,
                                    )}
                                    ariaDescribedBy={transactionErrorSummaryId}
                                    placeholder={t(
                                        'form.destinationAccountPlaceholder',
                                    )}
                                    menuLabel={t('form.destinationAccountMenu')}
                                    emptyLabel={t(
                                        'form.destinationAccountEmpty',
                                    )}
                                    required
                                    density="comfortable"
                                    options={destinationOptions.map(
                                        (account) => ({
                                            value: String(account.id),
                                            label: account.name,
                                            description: t(
                                                'form.destinationAccountHint',
                                                { currency: account.currency },
                                            ),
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
                                aria-label={t('form.categoryAria')}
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
                                        {t('form.categoryRequired')}
                                    </span>
                                )}
                            </div>
                        )}
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            {t('form.currency')}
                            <Input
                                id="transaction-currency"
                                value={form.data.currency}
                                readOnly
                                aria-invalid={Boolean(
                                    transactionValidation.errors.currency ||
                                    form.errors.currency,
                                )}
                                aria-describedby={transactionErrorSummaryId}
                                placeholder={t('form.currencyPlaceholder')}
                                required
                            />
                        </label>
                        <label className="grid min-w-0 content-start gap-1.5 text-sm font-medium">
                            {t('form.dateTime')}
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
                            {t('form.descriptionLabel')}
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
                                placeholder={t('form.descriptionPlaceholder')}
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
                                    ? t('form.saving')
                                    : t('form.submit')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setShowForm(false)}
                            >
                                {t('actions.cancel')}
                            </Button>
                            {accounts.length === 0 && (
                                <span className="text-xs text-muted-foreground">
                                    {t('form.accountRequired')}
                                </span>
                            )}
                        </div>
                    </form>
                </SectionCard>
            )}

            <SectionCard
                title={t('ledger.title')}
                description={t('ledger.description', { count: entries.total })}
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
                            placeholder={t('ledger.searchPlaceholder')}
                            aria-label={t('ledger.searchAria')}
                        />
                    </div>
                    <FinanceSelect
                        value={kind || 'all'}
                        onValueChange={(value) =>
                            setKind(value === 'all' ? '' : value)
                        }
                        ariaLabel={t('ledger.typeFilterAria')}
                        placeholder={t('ledger.typeFilterPlaceholder')}
                        menuLabel={t('ledger.typeFilterMenu')}
                        density="compact"
                        options={[
                            {
                                value: 'all',
                                label: t('ledger.all'),
                                description: t('ledger.allDescription'),
                                tone: 'slate',
                            },
                            {
                                value: 'income',
                                label: translate(
                                    locale,
                                    'personalFinance.overview.transactionType.income',
                                ),
                                description: t('ledger.incomeDescription'),
                                tone: 'emerald',
                                icon: <TrendingUp className="size-4" />,
                            },
                            {
                                value: 'expense',
                                label: translate(
                                    locale,
                                    'personalFinance.overview.transactionType.expense',
                                ),
                                description: t('ledger.expenseDescription'),
                                tone: 'rose',
                                icon: <TrendingDown className="size-4" />,
                            },
                            {
                                value: 'transfer',
                                label: translate(
                                    locale,
                                    'personalFinance.overview.transactionType.transfer',
                                ),
                                description: t('ledger.transferDescription'),
                                tone: 'sky',
                                icon: <ArrowLeftRight className="size-4" />,
                            },
                            {
                                value: 'reversal',
                                label: translate(
                                    locale,
                                    'personalFinance.overview.transactionType.reversal',
                                ),
                                description: t('ledger.reversalDescription'),
                                tone: 'amber',
                            },
                        ]}
                    />
                    <PersianDateInput
                        type="date"
                        value={from}
                        onChange={(event) => setFrom(event.target.value)}
                        aria-label={translate(
                            locale,
                            'personalFinance.reports.filter.from',
                        )}
                    />
                    <PersianDateInput
                        type="date"
                        value={to}
                        onChange={(event) => setTo(event.target.value)}
                        aria-label={translate(
                            locale,
                            'personalFinance.reports.filter.to',
                        )}
                    />
                    <div className="flex gap-2 sm:col-span-2 lg:col-span-5">
                        <Button type="submit" size="sm" className="min-h-11">
                            {t('ledger.apply')}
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

                            className="min-h-11"
                        >
                            {t('ledger.clear')}
                        </Button>
                    </div>
                </form>

                {entries.data.length > 0 ? (
                    <div
                        className="space-y-3"
                        data-lenya-tour-target="finance-transactions-results"
                    >
                        {entries.data.map((entry) => (
                            <article
                                key={entry.id}
                                className="rounded-xl border p-4"
                            >
                                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                    <div className="min-w-0 space-y-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <TypeBadge
                                                type={translate(
                                                    locale,
                                                    typeLabelKeys[entry.type],
                                                )}
                                            />
                                            <span className="text-xs text-muted-foreground">
                                                #{entry.id}
                                            </span>
                                            {entry.reversedById && (
                                                <span className="rounded-full bg-muted px-2 py-1 text-xs">
                                                    {t('entry.reversed')}
                                                </span>
                                            )}
                                            {entry.reversalOfId && (
                                                <span className="rounded-full bg-muted px-2 py-1 text-xs">
                                                    {t('entry.reversalOf', {
                                                        id: entry.reversalOfId,
                                                    })}
                                                </span>
                                            )}
                                        </div>
                                        <p className="font-medium">
                                            {entry.description ||
                                                t('entry.noDescription')}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {[entry.category, ...entry.accounts]
                                                .filter(Boolean)
                                                .join(' · ') ||
                                                translate(
                                                    locale,
                                                    'personalFinance.overview.transactionCategoryUncategorized',
                                                )}{' '}
                                            ·{' '}
                                            {entry.workspaceName ??
                                                translate(
                                                    locale,
                                                    'personalFinance.overview.transactionWorkspacePersonal',
                                                )}
                                            ·{' '}
                                            {formatDate(
                                                entry.occurredAt,
                                                workspace.timezone,
                                                locale,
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
                                            locale,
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
                                                    placeholder={t(
                                                        'reverse.reasonPlaceholder',
                                                    )}
                                                />
                                                <Button
                                                    size="sm"
                                                    type="submit"
                                                    disabled={
                                                        reverseForm.processing
                                                    }

                                                    className="min-h-11"
                                                >
                                                    <Undo2 className="size-4" />{' '}
                                                    {t('reverse.confirm')}
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    type="button"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setReversingId(null)
                                                    }

                                                    className="min-h-11"
                                                >
                                                    {t('actions.cancel')}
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

                                                className="min-h-11"
                                            >
                                                <Undo2 className="size-4" />{' '}
                                                {t('reverse.action')}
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
                    <div
                        className="rounded-xl border border-dashed p-8 text-center"
                        data-lenya-tour-target="finance-transactions-results"
                    >
                        <ArrowLeftRight className="mx-auto size-7 text-muted-foreground" />
                        <p className="mt-3 font-medium">{t('empty.title')}</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('empty.description')}
                        </p>
                    </div>
                )}

                {entries.last_page > 1 && (
                    <nav
                        aria-label={t('pagination')}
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

                                    className="min-h-11"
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
