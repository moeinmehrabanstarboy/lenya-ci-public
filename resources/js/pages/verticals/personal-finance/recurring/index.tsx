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
import { Button } from '@/components/ui/button';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';
import { Input } from '@/components/ui/input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatCurrencyAmount } from '@/lib/finance';
import {
    FinanceShell,
    SectionCard,
} from '@/components/verticals/personal-finance/finance-kit';

type RuleType = 'income' | 'expense' | 'transfer';
type Cadence = 'weekly' | 'biweekly' | 'monthly' | 'yearly';
type RuleStatus = 'active' | 'paused' | 'cancelled' | 'completed';
type OccurrenceStatus = 'reviewed' | 'skipped' | 'pending' | 'posted';
type Account = { id: number; name: string; currency: string; type: string };
type Category = { id: number; name: string; type: 'income' | 'expense' };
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
    dueTime: string;
    endDate: string | null;
    timezone: string;
    financialAccountId: number | null;
    destinationAccountId: number | null;
    categoryId: number | null;
    description: string | null;
    status: RuleStatus;
    automaticPostingEnabled: boolean;
    revision: number;
    createdAt: string;
};
type RecurringNotification = {
    id: number;
    eventKey: string;
    title: string;
    message: string;
    occurredAt: string;
    timezone: string;
    readAt: string | null;
    occurrenceId: number;
};
type Occurrence = {
    id: number;
    ruleId: number;
    title: string;
    type: RuleType;
    amount: string;
    currency: string;
    dueDate: string;
    dueTime: string;
    status: OccurrenceStatus;
    revision: number;
    reviewedAt: string | null;
    note: string | null;
    ledgerEntryId: number | null;
    postingStatus: string;
    postingAttempts: number;
    lastPostingError: string | null;
    postedAt: string | null;
};
type Props = {
    workspace: { id: number; name: string; type: string };
    timezoneDefault: string;
    rules: Rule[];
    occurrences: Occurrence[];
    notifications: RecurringNotification[];
    unreadNotificationCount: number;
    financialAccounts: Account[];
    categories: Category[];
    cadences: Cadence[];
    types: RuleType[];
    automaticPostingEnabled: false;
    automaticPostingFeatureEnabled: boolean;
};
type RuleForm = {
    title: string;
    type: RuleType;
    amount: string;
    currency: string;
    cadence: Cadence;
    start_date: string;
    end_date: string;
    due_time: string;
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
    posted: 'در دفترکل ثبت شد',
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

function isDueAtLocalTime(
    date: string | null,
    time: string,
    timezone: string,
): boolean {
    if (!date) return false;

    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date());
    const part = (type: string) =>
        parts.find((item) => item.type === type)?.value ?? '';
    const localNow =
        part('year') +
        '-' +
        part('month') +
        '-' +
        part('day') +
        ' ' +
        part('hour') +
        ':' +
        part('minute');

    return date + ' ' + time <= localNow;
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
        due_time: '09:00',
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

    const markNotificationRead = (notificationId: number) => {
        router.patch(
            '/personal-finance/recurring/notifications/' +
                notificationId +
                '/read',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice('اعلان به‌عنوان خوانده‌شده ثبت شد.');
                    setNoticeIsError(false);
                },
                onError: () => {
                    setNotice('به‌روزرسانی وضعیت اعلان انجام نشد.');
                    setNoticeIsError(true);
                },
            },
        );
    };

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
            isDueAtLocalTime(rule.nextDuePreview, rule.dueTime, rule.timezone),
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
            due_time: rule.dueTime || '00:00',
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
        if (
            actionLock.current ||
            busyRuleId !== null ||
            !isDueAtLocalTime(rule.nextDuePreview, rule.dueTime, rule.timezone)
        )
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

    const changeAutomaticPosting = (rule: Rule, enabled: boolean) => {
        if (actionLock.current || busyRuleId !== null) return;
        if (enabled && rule.status !== 'active') return;

        const message = enabled
            ? 'با فعال‌سازی این گزینه، در موعدهای بعدی یک سند حسابداری درآمد، هزینه یا انتقال در دفترکل ثبت می‌شود. این عملیات پرداخت بانکی نیست. آیا رضایت می‌دهید؟'
            : 'ثبت خودکار این قانون متوقف شود؟ موعدهای بعدی فقط یادآوری خواهند بود.';

        if (!window.confirm(message)) return;

        actionLock.current = true;
        setBusyRuleId(rule.id);
        router.patch(
            '/personal-finance/recurring/' + rule.id + '/automatic-posting',
            {
                enabled,
                consent: true,
                idempotency_key: crypto.randomUUID(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        enabled
                            ? 'رضایت ثبت شد؛ ثبت دفترکل برای موعدهای آینده فعال شد. پرداخت بانکی انجام نمی‌شود.'
                            : 'ثبت خودکار غیرفعال شد؛ قاعده به حالت یادآوری برگشت.',
                    );
                    setNoticeIsError(false);
                },
                onError: () => {
                    setNotice(
                        'تغییر ثبت خودکار انجام نشد؛ وضعیت Feature Flag، مجوز و رضایت را بررسی کنید.',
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
                <Button onClick={openCreate}>
                    <Plus className="size-4" /> قانون جدید
                </Button>
            }
        >
            <div
                role="note"
                className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground"
            >
                <strong className="font-semibold text-foreground">
                    {props.automaticPostingFeatureEnabled
                        ? 'یادآوری با انتخاب اختیاری ثبت خودکار:'
                        : 'حالت یادآوری دستی:'}
                </strong>{' '}
                {props.automaticPostingFeatureEnabled
                    ? 'هر قانون به‌صورت پیش‌فرض فقط یادآوری است. پس از رضایت صریح شما، سند حسابداری نوبت از سرویس دفترکل ثبت می‌شود؛ هیچ پرداخت واقعی بانکی انجام نمی‌شود.'
                    : 'قواعد و موعدها ذخیره می‌شوند، اما ثبت خودکار در این محیط خاموش است و هیچ سند یا پرداختی ساخته نمی‌شود.'}
            </div>
            <SectionCard
                title="اعلان‌های مالی شخصی"
                description="وضعیت ثبت دفترکل، تلاش مجدد و موعدهای نیازمند بررسی فقط برای صاحب فضای شخصی نمایش داده می‌شود."
            >
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-muted-foreground">
                        {props.unreadNotificationCount > 0
                            ? props.unreadNotificationCount + ' اعلان خوانده‌نشده'
                            : 'همه اعلان‌ها خوانده شده‌اند'}
                    </p>
                    <Badge
                        variant={
                            props.unreadNotificationCount > 0
                                ? 'secondary'
                                : 'outline'
                        }
                    >
                        {props.notifications.length} اعلان اخیر
                    </Badge>
                </div>
                {props.notifications.length > 0 ? (
                    <ul
                        className="space-y-2"
                        aria-label="فهرست اعلان‌های مالی شخصی"
                    >
                        {props.notifications.map((notification) => (
                            <li
                                key={notification.id}
                                className={
                                    'flex flex-col gap-3 rounded-lg border p-3 sm:flex-row sm:items-start sm:justify-between ' +
                                    (notification.readAt === null
                                        ? 'bg-muted/30'
                                        : '')
                                }
                            >
                                <div className="min-w-0 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-medium">
                                            {notification.title}
                                        </p>
                                        {notification.readAt === null && (
                                            <Badge variant="secondary">
                                                خوانده‌نشده
                                            </Badge>
                                        )}
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        {notification.message}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {formatPersianDateTime(
                                            notification.occurredAt,
                                            notification.timezone,
                                        )}
                                        {' · '}موعد #{notification.occurrenceId}
                                    </p>
                                </div>
                                {notification.readAt === null && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="shrink-0"
                                        onClick={() =>
                                            markNotificationRead(
                                                notification.id,
                                            )
                                        }
                                    >
                                        خواندم
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                ) : (
                    <div className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        هنوز اعلانی برای تراکنش‌های تکرارشونده ثبت نشده است.
                    </div>
                )}
            </SectionCard>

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
                            <select
                                className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                value={form.data.type}
                                onChange={(event) =>
                                    form.setData((current) => ({
                                        ...current,
                                        type: event.target.value as RuleType,
                                        category_id: '',
                                        destination_account_id: '',
                                    }))
                                }
                            >
                                {props.types.map((type) => (
                                    <option key={type} value={type}>
                                        {typeLabels[type]}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            مبلغ
                            <Input
                                inputMode="decimal"
                                value={form.data.amount}
                                maxLength={21}
                                required
                                onChange={(event) =>
                                    form.setData('amount', event.target.value)
                                }
                                placeholder="مثلاً 2500000"
                            />
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            ارز
                            <select
                                className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                value={form.data.currency}
                                required
                                onChange={(event) =>
                                    form.setData('currency', event.target.value)
                                }
                            >
                                <option value="">انتخاب ارز</option>
                                {[
                                    ...new Set(
                                        props.financialAccounts.map(
                                            (account) => account.currency,
                                        ),
                                    ),
                                ]
                                    .sort()
                                    .map((currency) => (
                                        <option key={currency} value={currency}>
                                            {currency}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            تناوب
                            <select
                                className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                value={form.data.cadence}
                                onChange={(event) =>
                                    form.setData(
                                        'cadence',
                                        event.target.value as Cadence,
                                    )
                                }
                            >
                                {props.cadences.map((cadence) => (
                                    <option key={cadence} value={cadence}>
                                        {cadenceLabels[cadence]}
                                    </option>
                                ))}
                            </select>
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
                            ساعت اجرا در منطقه زمانی قاعده
                            <Input
                                type="time"
                                step={60}
                                value={form.data.due_time}
                                required
                                aria-describedby="recurring-due-time-help"
                                onChange={(event) =>
                                    form.setData('due_time', event.target.value)
                                }
                            />
                            <p
                                id="recurring-due-time-help"
                                className="text-xs font-normal text-muted-foreground"
                            >
                                ساعت بر اساس منطقه زمانی انتخاب‌شده محاسبه می‌شود.
                            </p>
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
                            <select
                                className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                value={form.data.financial_account_id}
                                required
                                onChange={(event) => {
                                    const account =
                                        props.financialAccounts.find(
                                            (item) =>
                                                String(item.id) ===
                                                event.target.value,
                                        );
                                    form.setData((current) => ({
                                        ...current,
                                        financial_account_id:
                                            event.target.value,
                                        currency:
                                            account?.currency ??
                                            current.currency,
                                        destination_account_id: '',
                                    }));
                                }}
                            >
                                <option value="">انتخاب حساب</option>
                                {props.financialAccounts
                                    .filter(
                                        (account) =>
                                            account.currency ===
                                                form.data.currency ||
                                            !form.data.currency,
                                    )
                                    .map((account) => (
                                        <option
                                            key={account.id}
                                            value={account.id}
                                        >
                                            {account.name} · {account.currency}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        {form.data.type === 'transfer' ? (
                            <label className="grid gap-1.5 text-sm font-medium">
                                حساب مقصد
                                <select
                                    className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    value={form.data.destination_account_id}
                                    required
                                    onChange={(event) =>
                                        form.setData(
                                            'destination_account_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">انتخاب حساب مقصد</option>
                                    {destinationAccounts.map((account) => (
                                        <option
                                            key={account.id}
                                            value={account.id}
                                        >
                                            {account.name} · {account.currency}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        ) : (
                            <label className="grid gap-1.5 text-sm font-medium">
                                دسته‌بندی
                                <select
                                    className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    value={form.data.category_id}
                                    required
                                    onChange={(event) =>
                                        form.setData(
                                            'category_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">انتخاب دسته‌بندی</option>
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
                        <span>
                            ساعت موعد: {preview.rule.dueTime} · منطقه زمانی:{' '}
                            {preview.timezone} · حالت یادآوری دستی بدون ثبت
                            دفترکل
                        </span>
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
                    <select
                        aria-label="فیلتر وضعیت قانون"
                        className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        value={statusFilter}
                        onChange={(event) =>
                            setStatusFilter(
                                event.target.value as 'all' | RuleStatus,
                            )
                        }
                    >
                        <option value="all">همه وضعیت‌ها</option>
                        <option value="active">فعال</option>
                        <option value="paused">متوقف</option>
                        <option value="cancelled">لغوشده</option>
                        <option value="completed">تکمیل‌شده</option>
                    </select>
                </div>
                {visibleRules.length ? (
                    <div className="grid gap-3 lg:grid-cols-2">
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
                                            {props.automaticPostingFeatureEnabled && (
                                                <Badge
                                                    variant={
                                                        rule.automaticPostingEnabled
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                >
                                                    {rule.automaticPostingEnabled
                                                        ? 'ثبت خودکار فعال'
                                                        : 'فقط یادآوری'}
                                                </Badge>
                                            )}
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
                                            {rule.status === 'active'
                                                ? ' · ساعت ' + rule.dueTime
                                                : ''}
                                        </p>
                                    </div>
                                </div>
                                {rule.status === 'active' &&
                                    rule.nextDuePreview &&
                                    !rule.automaticPostingEnabled && (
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
                                                        busyRuleId !== null ||
                                                        !isDueAtLocalTime(
                                                            rule.nextDuePreview,
                                                            rule.dueTime,
                                                            rule.timezone,
                                                        )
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
                                                        busyRuleId !== null ||
                                                        !isDueAtLocalTime(
                                                            rule.nextDuePreview,
                                                            rule.dueTime,
                                                            rule.timezone,
                                                        )
                                                    }
                                                >
                                                    <SkipForward className="size-4" />{' '}
                                                    رد موعد
                                                </Button>
                                            </div>
                                        </div>
                                    )}
                                <div className="mt-4 flex flex-wrap justify-end gap-2">
                                    {props.automaticPostingFeatureEnabled &&
                                        ['active', 'paused'].includes(
                                            rule.status,
                                        ) && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant={
                                                    rule.automaticPostingEnabled
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                onClick={() =>
                                                    changeAutomaticPosting(
                                                        rule,
                                                        !rule.automaticPostingEnabled,
                                                    )
                                                }
                                                disabled={
                                                    busyRuleId !== null ||
                                                    (rule.status !== 'active' &&
                                                        !rule.automaticPostingEnabled)
                                                }
                                            >
                                                {rule.automaticPostingEnabled
                                                    ? 'توقف ثبت خودکار'
                                                    : 'فعال‌سازی ثبت خودکار'}
                                            </Button>
                                        )}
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
                    <div className="rounded-xl border border-dashed p-8 text-center">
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
                title="سوابق اجرا و بازبینی موعدها"
                description="تاریخچه بازبینی دستی، ثبت سند دفترکل، تلاش مجدد و موارد نیازمند بررسی را نگه می‌دارد."
            >
                {props.occurrences.length ? (
                    <div
                        className="overflow-x-auto rounded-xl border"
                        role="region"
                        aria-label="جدول سوابق اجرا و بازبینی موعدها"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[820px] text-right text-sm">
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
                                        وضعیت دفترکل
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
                                            {displayDate(item.dueDate)} · ساعت{' '}
                                            {item.dueTime}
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
                                        <td className="px-4 py-3">
                                            {item.postingStatus === 'posted'
                                                ? 'سند ثبت شد · ' +
                                                  (item.ledgerEntryId ?? '—')
                                                : item.postingStatus ===
                                                    'retry_scheduled'
                                                  ? 'در صف تلاش مجدد (' +
                                                    item.postingAttempts +
                                                    ')'
                                                  : item.postingStatus ===
                                                      'needs_review'
                                                    ? 'نیازمند بررسی دستی'
                                                    : 'فقط یادآوری / بازبینی'}
                                            {item.lastPostingError && (
                                                <p className="mt-1 text-xs text-destructive">
                                                    {item.lastPostingError}
                                                </p>
                                            )}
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
