import { useMemo, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Plus,
    Search,
    Tag,
    TrendingDown,
    TrendingUp,
    Undo2,
    Wallet,
} from 'lucide-react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatCurrencyAmount } from '@/lib/finance';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import {
    FinanceShell,
    SectionCard,
    TypeBadge,
} from '@/components/verticals/personal-finance/finance-kit';

type TransactionType = 'income' | 'expense' | 'transfer' | 'reversal';
type Account = { id: number; name: string; currency: string };
type Category = { id: number; name: string; type: 'income' | 'expense' };
type Entry = {
    id: number;
    type: TransactionType;
    amount: string;
    currency: string;
    description: string | null;
    occurredAt: string;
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

const typeFilterOptions = [
    { value: '', label: 'همه' },
    { value: 'income', label: 'درآمد' },
    { value: 'expense', label: 'هزینه' },
    { value: 'transfer', label: 'انتقال' },
    { value: 'reversal', label: 'برگشت' },
];

const selectTriggerClass =
    'h-11 w-full rounded-xl border-border/70 bg-background/80 shadow-sm transition-all duration-200 hover:border-primary/40 hover:shadow-md focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/20';
const selectMenuClass =
    'rounded-2xl border-border/70 bg-popover/95 p-1.5 shadow-xl ring-1 ring-border/50 backdrop-blur-xl';
const selectItemClass =
    'min-h-10 rounded-xl px-3 py-2.5 pr-9 text-right transition-colors duration-150 focus:bg-accent/70 focus:text-accent-foreground data-[state=checked]:bg-primary/10 data-[state=checked]:text-foreground';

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
    });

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
                idempotencyKey.current = '';
                form.reset();
                setShowForm(false);
            },
        });
    };

    const submitCategory = (event: FormEvent) => {
        event.preventDefault();
        categoryForm.post('/personal-finance/categories', {
            onSuccess: () => {
                categoryForm.reset();
                setShowCategoryForm(false);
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
                    description="دسته‌بندی‌ها برای تفکیک درآمدها و هزینه‌ها استفاده می‌شوند."
                >
                    <form
                        onSubmit={submitCategory}
                        className="grid gap-3 sm:grid-cols-3"
                    >
                        <label className="space-y-1 text-sm">
                            نوع دسته‌بندی
                            <Select
                                dir="rtl"
                                value={categoryForm.data.type}
                                onValueChange={(value) =>
                                    categoryForm.setData(
                                        'type',
                                        value as 'income' | 'expense',
                                    )
                                }
                            >
                                <SelectTrigger
                                    aria-label="نوع دسته‌بندی"
                                    className="h-[68px] w-full rounded-2xl border-border/70 bg-gradient-to-l from-background to-muted/40 px-3 py-2 text-right shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md focus-visible:ring-2 focus-visible:ring-primary/20"
                                >
                                    <span className="flex min-w-0 flex-1 items-center gap-3 text-right">
                                        <span
                                            className={
                                                categoryForm.data.type ===
                                                'expense'
                                                    ? 'grid size-10 shrink-0 place-items-center rounded-xl bg-rose-500/10 text-rose-600'
                                                    : 'grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-500/10 text-emerald-600'
                                            }
                                        >
                                            {categoryForm.data.type ===
                                            'expense' ? (
                                                <TrendingDown className="size-5" />
                                            ) : (
                                                <TrendingUp className="size-5" />
                                            )}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-semibold">
                                                {categoryForm.data.type ===
                                                'expense'
                                                    ? 'هزینه'
                                                    : 'درآمد'}
                                            </span>
                                            <span className="mt-0.5 block text-[11px] text-muted-foreground">
                                                {categoryForm.data.type ===
                                                'expense'
                                                    ? 'برای مخارج و پرداخت‌های شما'
                                                    : 'برای دریافتی‌ها و منابع درآمد'}
                                            </span>
                                        </span>
                                    </span>
                                </SelectTrigger>
                                <SelectContent
                                    align="start"
                                    sideOffset={8}
                                    className={selectMenuClass}
                                >
                                    <SelectLabel className="px-3 py-2 text-[11px] font-semibold text-muted-foreground">
                                        نوع دسته‌بندی را انتخاب کنید
                                    </SelectLabel>
                                    <SelectItem
                                        value="expense"
                                        className={selectItemClass}
                                    >
                                        <span className="flex w-full items-center gap-3">
                                            <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-rose-500/10 text-rose-600">
                                                <TrendingDown className="size-4" />
                                            </span>
                                            <span className="grid gap-0.5 text-right">
                                                <span className="font-semibold">
                                                    هزینه
                                                </span>
                                                <span className="text-[11px] text-muted-foreground">
                                                    مخارج، خریدها و پرداخت‌ها
                                                </span>
                                            </span>
                                        </span>
                                    </SelectItem>
                                    <SelectItem
                                        value="income"
                                        className={selectItemClass}
                                    >
                                        <span className="flex w-full items-center gap-3">
                                            <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-emerald-500/10 text-emerald-600">
                                                <TrendingUp className="size-4" />
                                            </span>
                                            <span className="grid gap-0.5 text-right">
                                                <span className="font-semibold">
                                                    درآمد
                                                </span>
                                                <span className="text-[11px] text-muted-foreground">
                                                    حقوق، فروش و سایر دریافتی‌ها
                                                </span>
                                            </span>
                                        </span>
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </label>
                        <label className="space-y-1 text-sm">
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
                        <div className="flex items-end gap-2">
                            <Button
                                type="submit"
                                disabled={categoryForm.processing}
                            >
                                {categoryForm.processing
                                    ? 'در حال ذخیره…'
                                    : 'ذخیره دسته'}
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
                                className="text-sm text-destructive sm:col-span-3"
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
                        className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <label className="space-y-1 text-sm">
                            نوع تراکنش
                            <Select
                                dir="rtl"
                                value={form.data.type}
                                onValueChange={(value) =>
                                    changeType(
                                        value as
                                            | 'income'
                                            | 'expense'
                                            | 'transfer',
                                    )
                                }
                            >
                                <SelectTrigger className="h-[68px] w-full rounded-2xl border-border/70 bg-gradient-to-l from-background to-muted/40 px-3 py-2 text-right shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md focus-visible:ring-2 focus-visible:ring-primary/20">
                                    <span className="flex min-w-0 flex-1 items-center gap-3 text-right">
                                        <span
                                            className={
                                                form.data.type === 'expense'
                                                    ? 'grid size-10 shrink-0 place-items-center rounded-xl bg-rose-500/10 text-rose-600'
                                                    : form.data.type ===
                                                        'income'
                                                      ? 'grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-500/10 text-emerald-600'
                                                      : 'grid size-10 shrink-0 place-items-center rounded-xl bg-sky-500/10 text-sky-600'
                                            }
                                        >
                                            {form.data.type === 'expense' ? (
                                                <TrendingDown className="size-5" />
                                            ) : form.data.type === 'income' ? (
                                                <TrendingUp className="size-5" />
                                            ) : (
                                                <ArrowLeftRight className="size-5" />
                                            )}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-semibold">
                                                {form.data.type === 'expense'
                                                    ? 'هزینه'
                                                    : form.data.type ===
                                                        'income'
                                                      ? 'درآمد'
                                                      : 'انتقال بین حساب‌ها'}
                                            </span>
                                            <span className="mt-0.5 block text-[11px] text-muted-foreground">
                                                {form.data.type === 'expense'
                                                    ? 'ثبت پرداخت‌ها و مخارج'
                                                    : form.data.type ===
                                                        'income'
                                                      ? 'ثبت دریافتی‌ها و درآمدها'
                                                      : 'جابجایی وجه بین حساب‌های شما'}
                                            </span>
                                        </span>
                                    </span>
                                </SelectTrigger>
                                <SelectContent
                                    align="start"
                                    sideOffset={8}
                                    className={selectMenuClass}
                                >
                                    <SelectLabel className="px-3 py-2 text-[11px] font-semibold text-muted-foreground">
                                        نوع حرکت مالی
                                    </SelectLabel>
                                    <SelectItem
                                        value="expense"
                                        className={selectItemClass}
                                    >
                                        <span className="flex w-full items-center gap-3">
                                            <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-rose-500/10 text-rose-600">
                                                <TrendingDown className="size-4" />
                                            </span>
                                            <span className="grid gap-0.5 text-right">
                                                <span className="font-semibold">
                                                    هزینه
                                                </span>
                                                <span className="text-[11px] text-muted-foreground">
                                                    پرداخت‌ها و مخارج
                                                </span>
                                            </span>
                                        </span>
                                    </SelectItem>
                                    <SelectItem
                                        value="income"
                                        className={selectItemClass}
                                    >
                                        <span className="flex w-full items-center gap-3">
                                            <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-emerald-500/10 text-emerald-600">
                                                <TrendingUp className="size-4" />
                                            </span>
                                            <span className="grid gap-0.5 text-right">
                                                <span className="font-semibold">
                                                    درآمد
                                                </span>
                                                <span className="text-[11px] text-muted-foreground">
                                                    دریافتی‌ها و ورودی‌ها
                                                </span>
                                            </span>
                                        </span>
                                    </SelectItem>
                                    <SelectItem
                                        value="transfer"
                                        className={selectItemClass}
                                    >
                                        <span className="flex w-full items-center gap-3">
                                            <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-sky-500/10 text-sky-600">
                                                <ArrowLeftRight className="size-4" />
                                            </span>
                                            <span className="grid gap-0.5 text-right">
                                                <span className="font-semibold">
                                                    انتقال بین حساب‌ها
                                                </span>
                                                <span className="text-[11px] text-muted-foreground">
                                                    جابجایی وجه بدون ثبت درآمد
                                                    یا هزینه
                                                </span>
                                            </span>
                                        </span>
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </label>
                        <label className="space-y-1 text-sm">
                            مبلغ
                            <Input
                                type="number"
                                inputMode="decimal"
                                min="0.0001"
                                step="0.0001"
                                value={form.data.amount}
                                onChange={(event) =>
                                    form.setData('amount', event.target.value)
                                }
                                placeholder="0.00"
                                required
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            حساب مبدا
                            <Select
                                dir="rtl"
                                required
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
                                }}
                            >
                                <SelectTrigger
                                    aria-label="حساب مبدا"
                                    className={selectTriggerClass}
                                >
                                    <SelectValue placeholder="انتخاب حساب مبدا" />
                                </SelectTrigger>
                                <SelectContent
                                    align="start"
                                    sideOffset={6}
                                    className={selectMenuClass}
                                >
                                    <SelectLabel className="px-3 py-2 text-[11px] font-semibold text-muted-foreground">
                                        حساب‌های شما
                                    </SelectLabel>
                                    {accounts.length > 0 ? (
                                        accounts.map((account) => (
                                            <SelectItem
                                                key={account.id}
                                                value={String(account.id)}
                                                className={selectItemClass}
                                            >
                                                <span className="flex w-full min-w-0 items-center gap-2.5">
                                                    <Wallet className="size-4 shrink-0 text-muted-foreground" />
                                                    <span className="min-w-0 flex-1 truncate">
                                                        {account.name}
                                                    </span>
                                                    <span className="rounded-full bg-muted px-2 py-0.5 text-[10px] font-medium text-muted-foreground tabular-nums">
                                                        {account.currency}
                                                    </span>
                                                </span>
                                            </SelectItem>
                                        ))
                                    ) : (
                                        <SelectItem
                                            value="__no-accounts__"
                                            disabled
                                            className={selectItemClass}
                                        >
                                            ابتدا یک حساب فعال ایجاد کنید.
                                        </SelectItem>
                                    )}
                                </SelectContent>
                            </Select>
                        </label>
                        {form.data.type === 'transfer' ? (
                            <label className="space-y-1 text-sm">
                                حساب مقصد
                                <Select
                                    dir="rtl"
                                    required
                                    value={form.data.destination_account_id}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'destination_account_id',
                                            value,
                                        )
                                    }
                                >
                                    <SelectTrigger
                                        aria-label="حساب مقصد"
                                        className={selectTriggerClass}
                                    >
                                        <SelectValue placeholder="انتخاب حساب مقصد" />
                                    </SelectTrigger>
                                    <SelectContent
                                        align="start"
                                        sideOffset={6}
                                        className={selectMenuClass}
                                    >
                                        <SelectLabel className="px-3 py-2 text-[11px] font-semibold text-muted-foreground">
                                            حساب‌های هم‌واحد
                                        </SelectLabel>
                                        {destinationOptions.length > 0 ? (
                                            destinationOptions.map(
                                                (account) => (
                                                    <SelectItem
                                                        key={account.id}
                                                        value={String(
                                                            account.id,
                                                        )}
                                                        className={
                                                            selectItemClass
                                                        }
                                                    >
                                                        <span className="flex w-full min-w-0 items-center gap-2.5">
                                                            <Wallet className="size-4 shrink-0 text-muted-foreground" />
                                                            <span className="min-w-0 flex-1 truncate">
                                                                {account.name}
                                                            </span>
                                                            <span className="rounded-full bg-muted px-2 py-0.5 text-[10px] font-medium text-muted-foreground tabular-nums">
                                                                {
                                                                    account.currency
                                                                }
                                                            </span>
                                                        </span>
                                                    </SelectItem>
                                                ),
                                            )
                                        ) : (
                                            <SelectItem
                                                value="__no-destination__"
                                                disabled
                                                className={selectItemClass}
                                            >
                                                حسابی با واحد پول مشابه موجود
                                                نیست.
                                            </SelectItem>
                                        )}
                                    </SelectContent>
                                </Select>
                            </label>
                        ) : (
                            <label className="space-y-1 text-sm">
                                دسته‌بندی
                                <Select
                                    dir="rtl"
                                    required
                                    value={form.data.category_id}
                                    onValueChange={(value) =>
                                        form.setData('category_id', value)
                                    }
                                >
                                    <SelectTrigger
                                        aria-label="دسته‌بندی تراکنش"
                                        className={selectTriggerClass}
                                    >
                                        <SelectValue placeholder="انتخاب دسته‌بندی" />
                                    </SelectTrigger>
                                    <SelectContent
                                        align="start"
                                        sideOffset={6}
                                        className={selectMenuClass}
                                    >
                                        <SelectLabel className="px-3 py-2 text-[11px] font-semibold text-muted-foreground">
                                            {form.data.type === 'income'
                                                ? 'دسته‌های درآمد'
                                                : 'دسته‌های هزینه'}
                                        </SelectLabel>
                                        {categoriesForType.length > 0 ? (
                                            categoriesForType.map(
                                                (category) => (
                                                    <SelectItem
                                                        key={category.id}
                                                        value={String(
                                                            category.id,
                                                        )}
                                                        className={
                                                            selectItemClass
                                                        }
                                                    >
                                                        <span className="flex w-full items-center gap-2.5">
                                                            <Tag className="size-4 shrink-0 text-muted-foreground" />
                                                            <span className="truncate">
                                                                {category.name}
                                                            </span>
                                                        </span>
                                                    </SelectItem>
                                                ),
                                            )
                                        ) : (
                                            <SelectItem
                                                value="__no-categories__"
                                                disabled
                                                className={selectItemClass}
                                            >
                                                برای این نوع هنوز دسته‌ای ساخته
                                                نشده است.
                                            </SelectItem>
                                        )}
                                    </SelectContent>
                                </Select>
                            </label>
                        )}
                        <label className="space-y-1 text-sm">
                            واحد پول
                            <Input
                                value={form.data.currency}
                                readOnly
                                placeholder="با انتخاب حساب تعیین می‌شود"
                                required
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            تاریخ و زمان
                            <PersianDateInput
                                type="datetime-local"
                                value={form.data.occurred_at}
                                onChange={(event) =>
                                    form.setData(
                                        'occurred_at',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                        </label>
                        <label className="space-y-1 text-sm sm:col-span-2 lg:col-span-3">
                            شرح (اختیاری)
                            <Input
                                value={form.data.description}
                                onChange={(event) =>
                                    form.setData(
                                        'description',
                                        event.target.value,
                                    )
                                }
                                maxLength={255}
                                placeholder="شرح کوتاه تراکنش"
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
                    <Select
                        dir="rtl"
                        value={kind || 'all'}
                        onValueChange={(value) =>
                            setKind(value === 'all' ? '' : value)
                        }
                    >
                        <SelectTrigger
                            aria-label="فیلتر نوع تراکنش"
                            className={selectTriggerClass}
                        >
                            <SelectValue placeholder="همه انواع" />
                        </SelectTrigger>
                        <SelectContent
                            align="start"
                            sideOffset={6}
                            className={selectMenuClass}
                        >
                            <SelectLabel className="px-3 py-2 text-[11px] font-semibold text-muted-foreground">
                                نمایش تراکنش‌ها
                            </SelectLabel>
                            {typeFilterOptions.map((option) => (
                                <SelectItem
                                    key={option.value || 'all'}
                                    value={option.value || 'all'}
                                    className={selectItemClass}
                                >
                                    {option.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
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
