import { useMemo, useRef, useState, type FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import {
    CalendarClock,
    CirclePause,
    CirclePlay,
    Eye,
    Pencil,
    Plus,
    Search,
    SkipForward,
    XCircle,
} from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';
import { Input } from '@/components/ui/input';
import { MoneyInput } from '@/components/ui/money-input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatCurrencyAmount } from '@/lib/finance';
import { FinancialCategoryPicker } from '@/components/verticals/personal-finance/financial-category-picker';
import { FinanceSelect } from '@/components/verticals/personal-finance/finance-select';
import {
    FinanceShell,
    SectionCard,
} from '@/components/verticals/personal-finance/finance-kit';

type RuleType = 'income' | 'expense' | 'transfer';
type Cadence = 'weekly' | 'biweekly' | 'monthly' | 'yearly';
type RuleStatus = 'active' | 'paused' | 'cancelled' | 'completed';
type OccurrenceStatus = 'reviewed' | 'skipped' | 'pending';
type Account = { id: number; name: string; currency: string; type: string };
type Category = {
    id: number;
    name: string;
    type: 'income' | 'expense';
    icon?: string | null;
    color?: string | null;
    is_system?: boolean;
};
type Rule = {
    id: number;
    title: string;
    type: RuleType;
    amount: string;
    currency: string;
    cadence: Cadence;
    startDate: string;
    nextDueDate: string;
    nextDuePreview: string | null;
    endDate: string | null;
    timezone: string;
    financialAccountId: number | null;
    destinationAccountId: number | null;
    categoryId: number | null;
    description: string | null;
    status: RuleStatus;
    revision: number;
    createdAt: string;
};
type Occurrence = {
    id: number;
    ruleId: number;
    title: string;
    type: RuleType;
    amount: string;
    currency: string;
    dueDate: string;
    status: OccurrenceStatus;
    revision: number;
    reviewedAt: string | null;
    note: string | null;
};
type Props = {
    workspace: { id: number; name: string; type: string };
    timezoneDefault: string;
    rules: Rule[];
    occurrences: Occurrence[];
    financialAccounts: Account[];
    categories: Category[];
    cadences: Cadence[];
    types: RuleType[];
    automaticPostingEnabled: false;
};
type RuleForm = {
    title: string;
    type: RuleType;
    amount: string;
    currency: string;
    cadence: Cadence;
    start_date: string;
    end_date: string;
    timezone: string;
    financial_account_id: string;
    destination_account_id: string;
    category_id: string;
    description: string;
};
type Preview = {
    rule: Rule;
    nextOccurrence: string | null;
    followingOccurrence: string | null;
    timezone: string;
    mode: 'reminder_only';
    ledgerEntryCreated: false;
    automaticPaymentEnabled: false;
};

const cadenceLabels: Record<Cadence, string> = {
    weekly: 'هفتگی',
    biweekly: 'هر دو هفته',
    monthly: 'ماهانه',
    yearly: 'سالانه',
};
const typeLabels: Record<RuleType, string> = {
    income: 'درآمد',
    expense: 'هزینه',
    transfer: 'انتقال بین حساب‌ها',
};
const statusLabels: Record<RuleStatus, string> = {
    active: 'فعال',
    paused: 'متوقف',
    cancelled: 'لغوشده',
    completed: 'تکمیل‌شده',
};
const occurrenceLabels: Record<OccurrenceStatus, string> = {
    reviewed: 'بازبینی شد',
    skipped: 'رد شد',
    pending: 'در انتظار',
};
const statusVariant: Record<
    RuleStatus,
    'secondary' | 'outline' | 'destructive'
> = {
    active: 'secondary',
    paused: 'outline',
    cancelled: 'destructive',
    completed: 'outline',
};

function today(timezone?: string): string {
    const now = new Date();
    if (timezone) {
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: timezone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).formatToParts(now);
        const part = (type: string) =>
            parts.find((item) => item.type === type)?.value ?? '';
        return part('year') + '-' + part('month') + '-' + part('day');
    }

    const localDate = new Date(now.getTime() - now.getTimezoneOffset() * 60000);
    return localDate.toISOString().slice(0, 10);
}

function displayDate(value: string | null, timezone?: string): string {
    if (!value) return '—';
    const isCalendarDate = /^\d{4}-\d{2}-\d{2}$/.test(value);
    return isCalendarDate
        ? formatPersianDate(value)
        : formatPersianDateTime(value, timezone || 'Asia/Tehran');
}

function emptyForm(timezone: string): RuleForm {
    return {
        title: '',
        type: 'expense',
        amount: '',
        currency: '',
        cadence: 'monthly',
        start_date: today(timezone),
        end_date: '',
        timezone,
        financial_account_id: '',
        destination_account_id: '',
        category_id: '',
        description: '',
    };
}

export default function PersonalFinanceRecurring(props: Props) {
    const [query, setQuery] = useState('');
    const [statusFilter, setStatusFilter] = useState<'all' | RuleStatus>('all');
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<Rule | null>(null);
    const [preview, setPreview] = useState<Preview | null>(null);
    const [previewingId, setPreviewingId] = useState<number | null>(null);
    const [busyRuleId, setBusyRuleId] = useState<number | null>(null);
    const [notice, setNotice] = useState('');
    const [noticeIsError, setNoticeIsError] = useState(false);
    const previewAbort = useRef<AbortController | null>(null);
    const actionLock = useRef(false);
    const form = useForm<RuleForm>(emptyForm(props.timezoneDefault));

    const visibleRules = useMemo(() => {
        const normalized = query.trim().toLocaleLowerCase();

        return props.rules.filter((rule) => {
            const values = [
                rule.title,
                rule.type,
                rule.currency,
                cadenceLabels[rule.cadence],
            ];
            const matchesQuery =
                !normalized ||
                values.some((value) =>
                    value.toLocaleLowerCase().includes(normalized),
                );

            return (
                matchesQuery &&
                (statusFilter === 'all' || rule.status === statusFilter)
            );
        });
    }, [props.rules, query, statusFilter]);

    const activeCount = props.rules.filter(
        (rule) => rule.status === 'active',
    ).length;
    const reviewCount = props.rules.filter(
        (rule) =>
            rule.status === 'active' &&
            rule.nextDuePreview !== null &&
            rule.nextDuePreview <= today(rule.timezone),
    ).length;
    const nextDue =
        props.rules
            .filter((rule) => rule.status === 'active' && rule.nextDuePreview)
            .sort((a, b) =>
                String(a.nextDuePreview).localeCompare(
                    String(b.nextDuePreview),
                ),
            )[0] ?? null;
    const categories = props.categories.filter(
        (category) => category.type === form.data.type,
    );
    const sourceAccount = props.financialAccounts.find(
        (account) => String(account.id) === form.data.financial_account_id,
    );
    const destinationAccounts = props.financialAccounts.filter(
        (account) =>
            account.id !== sourceAccount?.id &&
            account.currency ===
                (sourceAccount?.currency ?? form.data.currency),
    );

    const openCreate = () => {
        setEditing(null);
        setPreview(null);
        form.clearErrors();
        form.setData(emptyForm(props.timezoneDefault));
        setFormOpen(true);
    };

    const openEdit = (rule: Rule) => {
        setEditing(rule);
        setPreview(null);
        form.clearErrors();
        form.setData({
            title: rule.title,
            type: rule.type,
            amount: rule.amount,
            currency: rule.currency,
            cadence: rule.cadence,
            start_date: rule.startDate,
            end_date: rule.endDate ?? '',
            timezone: rule.timezone,
            financial_account_id: rule.financialAccountId
                ? String(rule.financialAccountId)
                : '',
            destination_account_id: rule.destinationAccountId
                ? String(rule.destinationAccountId)
                : '',
            category_id: rule.categoryId ? String(rule.categoryId) : '',
            description: rule.description ?? '',
        });
        setFormOpen(true);
    };

    const closeForm = () => {
        setFormOpen(false);
        setEditing(null);
        form.reset();
        form.clearErrors();
    };

    const submitRule = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (form.processing) return;

        form.transform((data) => ({
            ...data,
            end_date: data.end_date || null,
            financial_account_id: data.financial_account_id || null,
            destination_account_id:
                data.type === 'transfer'
                    ? data.destination_account_id || null
                    : null,
            category_id:
                data.type === 'transfer' ? null : data.category_id || null,
            description: data.description.trim() || null,
            ...(editing ? { expected_revision: editing.revision } : {}),
            idempotency_key: crypto.randomUUID(),
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setNotice(
                    editing
                        ? 'قاعده تکرارشونده به‌روزرسانی شد.'
                        : 'قاعده جدید ذخیره شد؛ موعدها فقط یادآوری هستند.',
                );
                setNoticeIsError(false);
                setFormOpen(false);
                setEditing(null);
                form.reset();
            },
            onError: () => {
                setNotice(
                    'ذخیره انجام نشد؛ خطاهای فرم یا مجوز دسترسی را بررسی کنید.',
                );
                setNoticeIsError(true);
            },
        };

        if (editing) {
            form.put('/personal-finance/recurring/' + editing.id, options);
        } else {
            form.post('/personal-finance/recurring', options);
        }
    };

    const showPreview = async (rule: Rule) => {
        previewAbort.current?.abort();
        const controller = new AbortController();
        previewAbort.current = controller;
        setPreviewingId(rule.id);
        setPreview(null);
        setNotice('');

        try {
            const response = await fetch(
                '/personal-finance/recurring/' + rule.id + '/preview',
                {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: controller.signal,
                },
            );

            if (!response.ok) throw new Error('preview_failed');
            setPreview((await response.json()) as Preview);
        } catch (error) {
            if (
                !(error instanceof DOMException && error.name === 'AbortError')
            ) {
                setNotice(
                    'پیش‌نمایش موعد دریافت نشد؛ اتصال و دسترسی را بررسی کنید.',
                );
                setNoticeIsError(true);
            }
        } finally {
            if (!controller.signal.aborted) setPreviewingId(null);
        }
    };

    const changeStatus = (
        rule: Rule,
        action: 'pause' | 'resume' | 'cancel',
    ) => {
        if (actionLock.current || busyRuleId !== null) return;

        let reason = '';
        if (action === 'cancel') {
            reason =
                window.prompt('دلیل لغو این قاعده را وارد کنید:')?.trim() ?? '';
            if (
                !reason ||
                !window.confirm(
                    'قاعده «' +
                        rule.title +
                        '» لغو شود؟ این تغییر قابل بازگشت نیست.',
                )
            )
                return;
        } else {
            const label = action === 'pause' ? 'مکث' : 'فعال‌سازی دوباره';
            if (
                !window.confirm('قاعده «' + rule.title + '» ' + label + ' شود؟')
            )
                return;
        }

        actionLock.current = true;
        setBusyRuleId(rule.id);

        router.patch(
            '/personal-finance/recurring/' + rule.id + '/status',
            {
                expected_revision: rule.revision,
                action,
                reason,
                idempotency_key: crypto.randomUUID(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        action === 'cancel'
                            ? 'قاعده لغو شد.'
                            : action === 'pause'
                              ? 'یادآوری متوقف شد.'
                              : 'یادآوری دوباره فعال شد.',
                    );
                    setNoticeIsError(false);
                },
                onError: () => {
                    setNotice(
                        'تغییر وضعیت انجام نشد؛ ممکن است قاعده در نشست دیگری تغییر کرده باشد.',
                    );
                    setNoticeIsError(true);
                },
                onFinish: () => {
                    actionLock.current = false;
                    setBusyRuleId(null);
                },
            },
        );
    };

    const reviewNextOccurrence = (
        rule: Rule,
        action: 'reviewed' | 'skipped',
    ) => {
        if (actionLock.current || busyRuleId !== null || !rule.nextDuePreview)
            return;

        const label = action === 'reviewed' ? 'بازبینی و تأیید' : 'ردکردن';
        if (
            !window.confirm(
                'موعد ' +
                    displayDate(rule.nextDuePreview, rule.timezone) +
                    ' برای «' +
                    rule.title +
                    '» ' +
                    label +
                    ' شود؟ هیچ تراکنش مالی ثبت نمی‌شود.',
            )
        )
            return;
        const note = window.prompt('یادداشت اختیاری برای سابقه بازبینی:') ?? '';

        actionLock.current = true;
        setBusyRuleId(rule.id);

        router.post(
            '/personal-finance/recurring/' + rule.id + '/occurrences',
            {
                due_date: rule.nextDuePreview,
                action,
                note,
                idempotency_key: crypto.randomUUID(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        action === 'reviewed'
                            ? 'موعد بازبینی شد؛ موعد بعدی به‌روزرسانی شد و پرداختی انجام نشد.'
                            : 'موعد رد شد؛ موعد بعدی به‌روزرسانی شد و پرداختی انجام نشد.',
                    );
                    setNoticeIsError(false);
                },
                onError: () => {
                    setNotice(
                        'ثبت بازبینی انجام نشد؛ وضعیت قاعده و موعد بعدی را بررسی کنید.',
                    );
                    setNoticeIsError(true);
                },
                onFinish: () => {
                    actionLock.current = false;
                    setBusyRuleId(null);
                },
            },
        );
    };

    return (
        <FinanceShell
            title="تراکنش‌های تکرارشونده"
            subtitle={
                'مدیریت یادآوری‌های دوره‌ای فضای شخصی «' +
                props.workspace.name +
                '»؛ هر موعد به تأیید دستی شما نیاز دارد.'
            }
            active="/personal-finance/recurring"
            live
            actions={
                <Button
                    onClick={openCreate}
                    data-lenya-tour-target="finance-recurring-create"
                >
                    <Plus className="size-4" /> قانون جدید
                </Button>
            }
        >
            <div
                role="note"
                className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground"
            >
                <strong className="font-semibold text-foreground">
                    حالت یادآوری دستی:
                </strong>{' '}
                قواعد و موعدها در پایگاه داده ذخیره می‌شوند، اما هیچ پرداخت،
                انتقال، ثبت دفترکل یا اجرای خودکاری انجام نمی‌شود. ثبت هر موعد
                فقط سابقه بازبینی شما را نگه می‌دارد.
            </div>
            {notice && (
                <div
                    role={noticeIsError ? 'alert' : 'status'}
                    aria-live={noticeIsError ? 'assertive' : 'polite'}
                    aria-atomic="true"
                    className="rounded-lg border px-4 py-3 text-sm"
                >
                    {notice}
                </div>
            )}

            <section
                className="grid gap-3 sm:grid-cols-3"
                data-lenya-tour-target="finance-recurring-overview"
                aria-label="خلاصه قواعد تکرارشونده"
            >
                <div className="rounded-xl border p-4">
                    <p className="text-sm text-muted-foreground">قواعد فعال</p>
                    <p className="mt-2 text-2xl font-bold tabular-nums">
                        {activeCount}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        یادآوری بدون پرداخت خودکار
                    </p>
                </div>
                <div className="rounded-xl border p-4">
                    <p className="text-sm text-muted-foreground">
                        موعد فعال بعدی
                    </p>
                    <p className="mt-2 text-xl font-bold">
                        {nextDue
                            ? displayDate(
                                  nextDue.nextDuePreview,
                                  nextDue.timezone,
                              )
                            : '—'}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {nextDue?.title ?? 'موعد فعالی ثبت نشده است'}
                    </p>
                </div>
                <div className="rounded-xl border p-4">
                    <p className="text-sm text-muted-foreground">
                        موعدهای رسیده برای بازبینی
                    </p>
                    <p className="mt-2 text-2xl font-bold tabular-nums">
                        {reviewCount}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        نیازمند تصمیم دستی
                    </p>
                </div>
            </section>

            {formOpen && (
                <SectionCard
                    title={
                        editing
                            ? 'ویرایش قاعده تکرارشونده'
                            : 'تعریف قاعده تکرارشونده'
                    }
                    description="این قاعده فقط یادآوری ایجاد می‌کند؛ ثبت هر تراکنش مالی به‌صورت مستقل و دستی انجام می‌شود."
                >
                    <form
                        onSubmit={submitRule}
                        className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                    >
                        <label className="grid gap-1.5 text-sm font-medium">
                            عنوان
                            <Input
                                value={form.data.title}
                                maxLength={180}
                                required
                                onChange={(event) =>
                                    form.setData('title', event.target.value)
                                }
                                placeholder="مثلاً اجاره ماهانه"
                            />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            نوع
                            <FinanceSelect
                                value={form.data.type}
                                onValueChange={(value) =>
                                    form.setData((current) => ({
                                        ...current,
                                        type: value as RuleType,
                                        category_id: '',
                                        destination_account_id: '',
                                    }))
                                }
                                ariaLabel="نوع قانون دوره‌ای"
                                placeholder="انتخاب نوع"
                                menuLabel="نوع جریان مالی"
                                density="compact"
                                options={props.types.map((type) => ({
                                    value: type,
                                    label: typeLabels[type],
                                    description:
                                        type === 'income'
                                            ? 'دریافتی‌ها و درآمدهای تکرارشونده'
                                            : type === 'expense'
                                              ? 'پرداخت‌ها و مخارج تکرارشونده'
                                              : 'جابجایی وجه بین حساب‌ها',
                                    tone:
                                        type === 'income'
                                            ? 'emerald'
                                            : type === 'expense'
                                              ? 'rose'
                                              : 'sky',
                                }))}
                            />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            مبلغ
                            <MoneyInput
                                value={form.data.amount}
                                onValueChange={(value) =>
                                    form.setData('amount', value)
                                }
                                currency={form.data.currency}
                                maximumFractionDigits={4}
                                maxLength={26}
                                required
                                placeholder="مثلاً ۲٬۵۰۰٬۰۰۰"
                            />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            ارز
                            <FinanceSelect
                                value={form.data.currency}
                                onValueChange={(value) =>
                                    form.setData('currency', value)
                                }
                                ariaLabel="واحد پول"
                                placeholder="انتخاب ارز"
                                menuLabel="واحد پول را انتخاب کنید"
                                density="compact"
                                required
                                options={[
                                    ...new Set(
                                        props.financialAccounts.map(
                                            (account) => account.currency,
                                        ),
                                    ),
                                ]
                                    .sort()
                                    .map((currency) => ({
                                        value: currency,
                                        label: currency,
                                        description: 'واحد پول حساب‌های فعال',
                                        metadata: currency,
                                        tone: 'sky',
                                    }))}
                            />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            تناوب
                            <FinanceSelect
                                value={form.data.cadence}
                                onValueChange={(value) =>
                                    form.setData('cadence', value as Cadence)
                                }
                                ariaLabel="تناوب"
                                placeholder="انتخاب تناوب"
                                menuLabel="زمان‌بندی تکرار را انتخاب کنید"
                                density="compact"
                                options={props.cadences.map((cadence) => ({
                                    value: cadence,
                                    label: cadenceLabels[cadence],
                                    description:
                                        cadence === 'weekly'
                                            ? 'تکرار در هر هفته'
                                            : cadence === 'biweekly'
                                              ? 'تکرار هر دو هفته'
                                              : cadence === 'monthly'
                                                ? 'تکرار در هر ماه'
                                                : 'تکرار سالانه',
                                    tone: 'violet',
                                }))}
                            />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            تاریخ شروع
                            <PersianDateInput
                                type="date"
                                value={form.data.start_date}
                                required
                                disabled={Boolean(editing)}
                                onChange={(event) =>
                                    form.setData(
                                        'start_date',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            تاریخ پایان (اختیاری)
                            <PersianDateInput
                                type="date"
                                value={form.data.end_date}
                                min={form.data.start_date}
                                onChange={(event) =>
                                    form.setData('end_date', event.target.value)
                                }
                            />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            منطقه زمانی
                            <Input
                                value={form.data.timezone}
                                maxLength={64}
                                required
                                onChange={(event) =>
                                    form.setData('timezone', event.target.value)
                                }
                                placeholder="Europe/Berlin"
                            />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            حساب مبدا
                            <FinanceSelect
                                value={form.data.financial_account_id}
                                onValueChange={(value) => {
                                    const account =
                                        props.financialAccounts.find(
                                            (item) => String(item.id) === value,
                                        );
                                    form.setData((current) => ({
                                        ...current,
                                        financial_account_id: value,
                                        currency:
                                            account?.currency ??
                                            current.currency,
                                        destination_account_id: '',
                                    }));
                                }}
                                ariaLabel="حساب مبدا"
                                placeholder="انتخاب حساب مبدا"
                                menuLabel="حساب مبدا را انتخاب کنید"
                                density="compact"
                                required
                                options={props.financialAccounts
                                    .filter(
                                        (account) =>
                                            account.currency ===
                                                form.data.currency ||
                                            !form.data.currency,
                                    )
                                    .map((account) => ({
                                        value: String(account.id),
                                        label: account.name,
                                        description:
                                            'حساب مبدا · واحد پول ' +
                                            account.currency,
                                        metadata: account.currency,
                                        tone: 'sky',
                                    }))}
                            />
                        </label>
                        {form.data.type === 'transfer' ? (
                            <label className="grid gap-1.5 text-sm font-medium">
                                حساب مقصد
                                <FinanceSelect
                                    value={form.data.destination_account_id}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'destination_account_id',
                                            value,
                                        )
                                    }
                                    ariaLabel="حساب مقصد"
                                    placeholder="انتخاب حساب مقصد"
                                    menuLabel="حساب مقصد را انتخاب کنید"
                                    density="compact"
                                    required
                                    options={destinationAccounts.map(
                                        (account) => ({
                                            value: String(account.id),
                                            label: account.name,
                                            description:
                                                'حساب مقصد · واحد پول ' +
                                                account.currency,
                                            metadata: account.currency,
                                            tone: 'violet',
                                        }),
                                    )}
                                />
                            </label>
                        ) : (
                            <div className="sm:col-span-2 xl:col-span-3">
                                <FinancialCategoryPicker
                                    categories={categories}
                                    type={form.data.type}
                                    value={form.data.category_id}
                                    onChange={(value) =>
                                        form.setData('category_id', value)
                                    }
                                    disabled={form.processing}
                                />
                                <InputError message={form.errors.category_id} />
                            </div>
                        )}
                        <label className="grid gap-1.5 text-sm font-medium sm:col-span-2 xl:col-span-3">
                            توضیحات
                            <Input
                                value={form.data.description}
                                maxLength={255}
                                onChange={(event) =>
                                    form.setData(
                                        'description',
                                        event.target.value,
                                    )
                                }
                                placeholder="توضیح اختیاری"
                            />
                        </label>
                        {Object.keys(form.errors).length > 0 && (
                            <p
                                role="alert"
                                className="text-sm text-destructive sm:col-span-2 xl:col-span-3"
                            >
                                {Object.values(form.errors).join(' · ')}
                            </p>
                        )}
                        <div className="flex flex-wrap items-end gap-2 sm:col-span-2 xl:col-span-3">
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'در حال ذخیره…'
                                    : editing
                                      ? 'ذخیره تغییرات'
                                      : 'ثبت قاعده'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={closeForm}
                            >
                                انصراف
                            </Button>
                        </div>
                    </form>
                </SectionCard>
            )}

            {preview && (
                <SectionCard
                    title="پیش‌نمایش موعدها"
                    description="تاریخ‌ها بر اساس منطقه زمانی قاعده محاسبه شده‌اند؛ پیش‌نمایش هیچ سند مالی نمی‌سازد."
                >
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="rounded-lg bg-muted/40 p-3">
                            <p className="text-xs text-muted-foreground">
                                قاعده
                            </p>
                            <p className="mt-1 font-semibold">
                                {preview.rule.title}
                            </p>
                        </div>
                        <div className="rounded-lg bg-muted/40 p-3">
                            <p className="text-xs text-muted-foreground">
                                موعد بعدی
                            </p>
                            <p className="mt-1 font-semibold">
                                {displayDate(
                                    preview.nextOccurrence,
                                    preview.timezone,
                                )}
                            </p>
                        </div>
                        <div className="rounded-lg bg-muted/40 p-3">
                            <p className="text-xs text-muted-foreground">
                                موعد پس از آن
                            </p>
                            <p className="mt-1 font-semibold">
                                {displayDate(
                                    preview.followingOccurrence,
                                    preview.timezone,
                                )}
                            </p>
                        </div>
                    </div>
                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
                        <span>حالت یادآوری دستی · بدون ثبت دفترکل</span>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setPreview(null)}
                        >
                            <XCircle className="size-4" /> بستن پیش‌نمایش
                        </Button>
                    </div>
                </SectionCard>
            )}

            <SectionCard
                title="قواعد دوره‌ای"
                description="جست‌وجو، فیلتر و تغییر وضعیت روی قواعد ذخیره‌شده انجام می‌شود."
            >
                <div className="mb-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_220px]">
                    <div className="relative">
                        <Search className="absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            aria-label="جست‌وجوی قانون تکرارشونده"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder="عنوان، نوع، ارز یا تناوب..."
                            className="pr-9 focus-visible:ring-2"
                        />
                    </div>
                    <FinanceSelect
                        value={statusFilter}
                        onValueChange={(value) =>
                            setStatusFilter(value as 'all' | RuleStatus)
                        }
                        ariaLabel="فیلتر وضعیت قانون"
                        placeholder="همه وضعیت‌ها"
                        menuLabel="وضعیت قواعد دوره‌ای"
                        density="compact"
                        options={[
                            {
                                value: 'all',
                                label: 'همه وضعیت‌ها',
                                description: 'نمایش همه قواعد',
                                tone: 'slate',
                            },
                            {
                                value: 'active',
                                label: 'فعال',
                                description: 'قواعد فعال و در جریان',
                                tone: 'emerald',
                            },
                            {
                                value: 'paused',
                                label: 'متوقف',
                                description: 'قواعد موقتاً متوقف‌شده',
                                tone: 'amber',
                            },
                            {
                                value: 'cancelled',
                                label: 'لغوشده',
                                description: 'قواعد لغوشده',
                                tone: 'rose',
                            },
                            {
                                value: 'completed',
                                label: 'تکمیل‌شده',
                                description: 'قواعد به پایان رسیده',
                                tone: 'sky',
                            },
                        ]}
                    />
                </div>
                {visibleRules.length ? (
                    <div
                        className="grid gap-3 lg:grid-cols-2"
                        data-lenya-tour-target="finance-recurring-list"
                    >
                        {visibleRules.map((rule) => (
                            <article
                                key={rule.id}
                                className="min-w-0 rounded-xl border p-4"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h3 className="font-semibold">
                                                {rule.title}
                                            </h3>
                                            <Badge
                                                variant={
                                                    statusVariant[rule.status]
                                                }
                                            >
                                                {statusLabels[rule.status]}
                                            </Badge>
                                        </div>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {typeLabels[rule.type]} ·{' '}
                                            {cadenceLabels[rule.cadence]} ·{' '}
                                            {rule.currency}
                                        </p>
                                    </div>
                                    <CalendarClock className="size-5 shrink-0 text-muted-foreground" />
                                </div>
                                <div className="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-muted/30 p-3 text-sm">
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            مبلغ
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {formatCurrencyAmount(
                                                rule.amount,
                                                rule.currency,
                                            )}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            موعد بعدی
                                        </p>
                                        <p className="mt-1 font-semibold">
                                            {rule.status === 'active'
                                                ? displayDate(
                                                      rule.nextDuePreview,
                                                      rule.timezone,
                                                  )
                                                : '—'}
                                        </p>
                                    </div>
                                </div>
                                {rule.status === 'active' &&
                                    rule.nextDuePreview && (
                                        <div className="mt-3 rounded-lg border border-dashed p-3">
                                            <p className="text-sm">
                                                موعد یادآوری:{' '}
                                                <strong>
                                                    {displayDate(
                                                        rule.nextDuePreview,
                                                        rule.timezone,
                                                    )}
                                                </strong>
                                            </p>
                                            <div className="mt-2 flex flex-wrap gap-2">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    onClick={() =>
                                                        reviewNextOccurrence(
                                                            rule,
                                                            'reviewed',
                                                        )
                                                    }
                                                    disabled={
                                                        busyRuleId !== null
                                                    }
                                                >
                                                    <CalendarClock className="size-4" />{' '}
                                                    بازبینی موعد
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        reviewNextOccurrence(
                                                            rule,
                                                            'skipped',
                                                        )
                                                    }
                                                    disabled={
                                                        busyRuleId !== null
                                                    }
                                                >
                                                    <SkipForward className="size-4" />{' '}
                                                    رد موعد
                                                </Button>
                                            </div>
                                        </div>
                                    )}
                                <div className="mt-4 flex flex-wrap justify-end gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => showPreview(rule)}
                                        disabled={previewingId !== null}
                                    >
                                        <Eye className="size-4" />{' '}
                                        {previewingId === rule.id
                                            ? 'در حال دریافت…'
                                            : 'پیش‌نمایش'}
                                    </Button>
                                    {['active', 'paused'].includes(
                                        rule.status,
                                    ) && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => openEdit(rule)}
                                            disabled={busyRuleId !== null}
                                        >
                                            <Pencil className="size-4" /> ویرایش
                                        </Button>
                                    )}
                                    {rule.status === 'active' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                changeStatus(rule, 'pause')
                                            }
                                            disabled={busyRuleId !== null}
                                        >
                                            <CirclePause className="size-4" />{' '}
                                            مکث
                                        </Button>
                                    )}
                                    {rule.status === 'paused' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                changeStatus(rule, 'resume')
                                            }
                                            disabled={busyRuleId !== null}
                                        >
                                            <CirclePlay className="size-4" />{' '}
                                            فعال‌سازی
                                        </Button>
                                    )}
                                    {['active', 'paused'].includes(
                                        rule.status,
                                    ) && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            className="text-destructive"
                                            onClick={() =>
                                                changeStatus(rule, 'cancel')
                                            }
                                            disabled={busyRuleId !== null}
                                        >
                                            <XCircle className="size-4" /> لغو
                                        </Button>
                                    )}
                                </div>
                            </article>
                        ))}
                    </div>
                ) : (
                    <div
                        className="rounded-xl border border-dashed p-8 text-center"
                        data-lenya-tour-target="finance-recurring-list"
                    >
                        <p className="font-medium">قاعده‌ای پیدا نشد</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            برای شروع یک یادآوری جدید بسازید یا فیلترها را تغییر
                            دهید.
                        </p>
                        <Button
                            className="mt-4"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                setQuery('');
                                setStatusFilter('all');
                            }}
                        >
                            پاک‌کردن فیلترها
                        </Button>
                    </div>
                )}
            </SectionCard>

            <SectionCard
                title="سوابق بازبینی موعدها"
                description="تاریخچه فقط تأیید یا رد یادآوری را ثبت می‌کند؛ هیچ ردیف آن تراکنش مالی نیست."
            >
                {props.occurrences.length ? (
                    <div
                        role="region"
                        aria-label="سوابق بازبینی موعدها"
                        tabIndex={0}
                        className="overflow-x-auto rounded-xl border"
                    >
                        <table className="w-full min-w-[680px] text-right text-sm">
                            <thead className="bg-muted/60 text-muted-foreground">
                                <tr>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 font-medium"
                                    >
                                        قاعده
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 font-medium"
                                    >
                                        موعد
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 font-medium"
                                    >
                                        مبلغ
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 font-medium"
                                    >
                                        نتیجه
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 font-medium"
                                    >
                                        یادداشت
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {props.occurrences.map((item) => (
                                    <tr key={item.id}>
                                        <td className="px-4 py-3">
                                            {item.title}
                                        </td>
                                        <td className="px-4 py-3">
                                            {displayDate(item.dueDate)}
                                        </td>
                                        <td className="px-4 py-3 tabular-nums">
                                            {formatCurrencyAmount(
                                                item.amount,
                                                item.currency,
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    item.status === 'reviewed'
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                            >
                                                {occurrenceLabels[item.status]}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {item.note || '—'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                        هنوز موعدی بازبینی نشده است.
                    </div>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
