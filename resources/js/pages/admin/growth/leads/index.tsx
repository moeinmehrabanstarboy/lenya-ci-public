import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Input } from '@/components/ui/input';

type Lead = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    company: string | null;
    stage: string;
    status: string;
    score: number;
    source: string;
    next_follow_up_at: string | null;
    industry: string | null;
    campaign: string | null;
    assignee: string | null;
    assigned_to: number | null;
    created_at: string | null;
    paid_conversions: PaidConversion[];
};

type PaidConversion = {
    id: number;
    amount_minor: number;
    reversed_minor: number;
    remaining_minor: number;
    currency: string;
    converted_at: string | null;
    reference: string | null;
};

type LedgerDialog =
    | { mode: 'record'; lead: Lead }
    | { mode: 'reverse'; lead: Lead; conversion: PaidConversion }
    | null;

type PaginationLink = { url: string | null; label: string; active: boolean };
type AssignableUser = { id: number; name: string };
type FollowUpReminder = {
    id: string;
    title: string;
    message: string;
    lead_id: number;
    lead_name: string;
    follow_up_at: string | null;
    read_at: string | null;
    created_at: string | null;
};
type Props = {
    assignable_users: AssignableUser[];
    follow_up_reminders: FollowUpReminder[];
    leads: {
        data: Lead[];
        links: PaginationLink[];
        current_page: number;
        last_page: number;
        total: number;
    };
    kanban: Record<string, Lead[]>;
    kanban_pagination: {
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
    filters: { q?: string; stage?: string; industry_id?: number };
    stages: string[];
};
function toLocalDateTime(value: string | null): string {
    if (!value) return '';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '';
    return new Date(date.getTime() - date.getTimezoneOffset() * 60_000)
        .toISOString()
        .slice(0, 16);
}

const stageLabels: Record<string, string> = {
    new: 'جدید',
    contacted: 'تماس‌گرفته‌شده',
    qualified: 'واجد شرایط',
    demo: 'دمو',
    trial: 'آزمایشی',
    negotiation: 'مذاکره',
    won: 'موفق',
    lost: 'از دست‌رفته',
};

function PaymentLedger({
    lead,
    onRecord,
    onReverse,
}: {
    lead: Lead;
    onRecord: (lead: Lead) => void;
    onReverse: (lead: Lead, conversion: PaidConversion) => void;
}) {
    return (
        <section className="mt-4 space-y-3 rounded-2xl border border-emerald-500/20 bg-emerald-500/5 p-4">
            <div className="flex items-center justify-between gap-2">
                <span className="text-xs font-bold">دفتر پرداخت واقعی</span>
                <button
                    type="button"
                    onClick={() => onRecord(lead)}
                    className="rounded-lg border border-emerald-500/20 bg-background px-3 py-2 text-xs font-bold transition-colors hover:bg-emerald-500/5"
                >
                    ثبت پرداخت
                </button>
            </div>
            {lead.paid_conversions.length === 0 ? (
                <p className="text-xs text-muted-foreground">
                    پرداختی برای این سرنخ ثبت نشده است.
                </p>
            ) : (
                <ul className="space-y-2">
                    {lead.paid_conversions.map((payment) => (
                        <li
                            key={payment.id}
                            className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-500/15 bg-background/70 p-3 text-xs"
                        >
                            <div>
                                <p className="font-semibold tabular-nums">
                                    {payment.amount_minor.toLocaleString(
                                        'fa-IR',
                                    )}{' '}
                                    {payment.currency}
                                </p>
                                <p className="text-muted-foreground">
                                    برگشت:{' '}
                                    {payment.reversed_minor.toLocaleString(
                                        'fa-IR',
                                    )}{' '}
                                    · مانده:{' '}
                                    {payment.remaining_minor.toLocaleString(
                                        'fa-IR',
                                    )}
                                    {payment.reference
                                        ? ' · ' + payment.reference
                                        : ''}
                                </p>
                            </div>
                            {payment.remaining_minor > 0 && (
                                <button
                                    type="button"
                                    onClick={() => onReverse(lead, payment)}
                                    className="rounded-lg border border-border/70 bg-background px-3 py-2 text-xs font-semibold transition-colors hover:bg-muted"
                                >
                                    ثبت برگشت وجه
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <p className="text-[11px] leading-5 text-muted-foreground">
                فقط پنج پرداخت آخر نمایش داده می‌شود. مبلغ‌ها به واحد پایه ارز
                هستند و تبدیل ارز انجام نمی‌شود.
            </p>
        </section>
    );
}

export default function GrowthLeads({
    leads,
    kanban,
    kanban_pagination,
    filters,
    stages,
    assignable_users,
    follow_up_reminders,
}: Props) {
    const [query, setQuery] = useState(filters.q ?? '');
    const [stage, setStage] = useState(filters.stage ?? '');
    const [view, setView] = useState<'board' | 'list'>('board');
    const [draggedLeadId, setDraggedLeadId] = useState<number | null>(null);
    const [followUpValues, setFollowUpValues] = useState<
        Record<number, string>
    >({});
    const [selectedLeadIds, setSelectedLeadIds] = useState<number[]>([]);
    const [bulkAction, setBulkAction] = useState<'assign' | 'stage'>('assign');
    const [bulkAssignee, setBulkAssignee] = useState('');
    const [bulkStage, setBulkStage] = useState('contacted');
    const [ledgerDialog, setLedgerDialog] = useState<LedgerDialog>(null);
    const [ledgerAmount, setLedgerAmount] = useState('');
    const [ledgerCurrency, setLedgerCurrency] = useState('IRR');
    const [ledgerDate, setLedgerDate] = useState(
        toLocalDateTime(new Date().toISOString()),
    );
    const [ledgerReason, setLedgerReason] = useState('');
    const [ledgerReference, setLedgerReference] = useState('');
    const [ledgerIdempotencyKey, setLedgerIdempotencyKey] = useState('');
    const [ledgerError, setLedgerError] = useState('');

    function search() {
        router.get(
            '/admin/growth/leads',
            { q: query || undefined, stage: stage || undefined },
            { preserveState: true, preserveScroll: true },
        );
    }

    function changeKanbanPage(page: number) {
        router.get(
            '/admin/growth/leads',
            {
                q: filters.q,
                stage: filters.stage,
                industry_id: filters.industry_id,
                page: leads.current_page,
                kanban_page: page,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function moveLead(lead: Lead, nextStage: string) {
        const lostReason =
            nextStage === 'lost'
                ? window.prompt('دلیل از دست رفتن این سرنخ را ثبت کنید:')
                : null;
        if (nextStage === 'lost' && !lostReason?.trim()) return;
        router.patch(
            '/admin/growth/leads/' + lead.id + '/stage',
            {
                stage: nextStage,
                lost_reason: lostReason || undefined,
            },
            { preserveScroll: true },
        );
    }

    function updateAssignee(lead: Lead, value: string) {
        router.patch(
            '/admin/growth/leads/' + lead.id + '/assignment',
            {
                assigned_to: value === '' ? null : Number(value),
            },
            { preserveScroll: true },
        );
    }

    function saveFollowUp(lead: Lead) {
        const value = followUpValues[lead.id];
        if (
            value === undefined ||
            value === toLocalDateTime(lead.next_follow_up_at)
        )
            return;

        router.patch(
            '/admin/growth/leads/' + lead.id + '/follow-up',
            {
                next_follow_up_at: value ? new Date(value).toISOString() : null,
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setFollowUpValues((previous) => {
                        const next = { ...previous };
                        delete next[lead.id];
                        return next;
                    }),
            },
        );
    }

    function completeFollowUp(lead: Lead) {
        router.post(
            '/admin/growth/leads/' + lead.id + '/follow-up/complete',
            {},
            {
                preserveScroll: true,
                onSuccess: () =>
                    setFollowUpValues((previous) => {
                        const next = { ...previous };
                        delete next[lead.id];
                        return next;
                    }),
            },
        );
    }

    function toggleLeadSelection(leadId: number, checked: boolean) {
        setSelectedLeadIds((previous) =>
            checked
                ? Array.from(new Set([...previous, leadId])).slice(0, 100)
                : previous.filter((id) => id !== leadId),
        );
    }

    function selectCurrentPage(checked: boolean) {
        const pageIds = leads.data.map((lead) => lead.id);
        setSelectedLeadIds((previous) =>
            checked
                ? Array.from(new Set([...previous, ...pageIds])).slice(0, 100)
                : previous.filter((id) => !pageIds.includes(id)),
        );
    }

    function openRecordPayment(lead: Lead) {
        setLedgerDialog({ mode: 'record', lead });
        setLedgerAmount('');
        setLedgerCurrency('IRR');
        setLedgerDate(toLocalDateTime(new Date().toISOString()));
        setLedgerReason('');
        setLedgerReference('');
        setLedgerIdempotencyKey(window.crypto.randomUUID());
        setLedgerError('');
    }

    function openReversePayment(lead: Lead, conversion: PaidConversion) {
        setLedgerDialog({ mode: 'reverse', lead, conversion });
        setLedgerAmount('');
        setLedgerCurrency(conversion.currency);
        setLedgerDate(toLocalDateTime(new Date().toISOString()));
        setLedgerReason('');
        setLedgerReference('');
        setLedgerIdempotencyKey(window.crypto.randomUUID());
        setLedgerError('');
    }

    function closeLedgerDialog() {
        setLedgerDialog(null);
        setLedgerError('');
    }

    function submitLedgerAction(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!ledgerDialog) return;

        const amountMinor = Number(ledgerAmount);
        if (!Number.isSafeInteger(amountMinor) || amountMinor < 1) {
            setLedgerError('مبلغ باید عدد صحیح و بزرگ‌تر از صفر باشد.');
            return;
        }

        if (ledgerDialog.mode === 'record') {
            const convertedDate = new Date(ledgerDate);
            if (Number.isNaN(convertedDate.getTime())) {
                setLedgerError('تاریخ پرداخت معتبر نیست.');
                return;
            }

            router.post(
                '/admin/growth/leads/' + ledgerDialog.lead.id + '/conversions',
                {
                    amount_minor: amountMinor,
                    currency: ledgerCurrency,
                    converted_at: convertedDate.toISOString(),
                    reference: ledgerReference || undefined,
                    idempotency_key: ledgerIdempotencyKey,
                },
                {
                    preserveScroll: true,
                    onSuccess: closeLedgerDialog,
                    onError: () =>
                        setLedgerError(
                            'پرداخت ثبت نشد؛ اطلاعات را بررسی و دوباره تلاش کن.',
                        ),
                },
            );

            return;
        }

        if (!ledgerReason.trim()) {
            setLedgerError('برای برگشت وجه، دلیل ثبت آن الزامی است.');
            return;
        }

        if (amountMinor > ledgerDialog.conversion.remaining_minor) {
            setLedgerError('مبلغ برگشت از مانده پرداخت بیشتر است.');
            return;
        }

        router.post(
            '/admin/growth/leads/' +
                ledgerDialog.lead.id +
                '/conversions/' +
                ledgerDialog.conversion.id +
                '/reversals',
            {
                amount_minor: amountMinor,
                reason: ledgerReason,
                reference: ledgerReference || undefined,
                idempotency_key: ledgerIdempotencyKey,
            },
            {
                preserveScroll: true,
                onSuccess: closeLedgerDialog,
                onError: () =>
                    setLedgerError(
                        'برگشت وجه ثبت نشد؛ مبلغ مانده و دلیل را بررسی کن.',
                    ),
            },
        );
    }

    function runBulkAction() {
        if (selectedLeadIds.length === 0) return;
        const lostReason =
            bulkAction === 'stage' && bulkStage === 'lost'
                ? window.prompt('دلیل از دست رفتن این سرنخ‌ها را ثبت کنید:')
                : null;
        if (
            bulkAction === 'stage' &&
            bulkStage === 'lost' &&
            !lostReason?.trim()
        )
            return;

        router.post(
            '/admin/growth/leads/bulk',
            {
                lead_ids: selectedLeadIds,
                action: bulkAction,
                assigned_to:
                    bulkAction === 'assign'
                        ? bulkAssignee === ''
                            ? null
                            : Number(bulkAssignee)
                        : undefined,
                stage: bulkAction === 'stage' ? bulkStage : undefined,
                lost_reason: lostReason || undefined,
            },
            {
                preserveScroll: true,
                onSuccess: () => setSelectedLeadIds([]),
            },
        );
    }

    return (
        <>
            <Head title="مدیریت سرنخ‌ها | Lenya Growth" />
            <div
                dir="rtl"
                className="admin-growth-page admin-growth-page--leads space-y-8 px-4 py-6 sm:px-6 sm:py-8 lg:px-8"
            >
                <header
                    className="admin-growth-page-header flex flex-wrap items-end justify-between gap-5 rounded-3xl border border-border/70 bg-card p-6 shadow-sm sm:p-8"
                    data-lenya-tour-target="admin-leads-overview"
                >
                    <div>
                        <p className="text-xs font-black tracking-[0.18em] text-emerald-600">
                            LENYA GROWTH / CRM
                        </p>
                        <h1 className="mt-2 text-3xl font-black tracking-tight sm:text-4xl">
                            مدیریت سرنخ‌ها
                        </h1>
                        <p className="mt-3 max-w-2xl text-sm leading-7 text-muted-foreground">
                            اطلاعات تماس، منبع جذب و مرحله فروش را در یک نمای امن
                            مدیریت کنید.
                        </p>
                    </div>
                    <Link
                        href="/admin/growth"
                        className="rounded-xl border border-border/70 bg-background px-4 py-2.5 text-sm font-semibold transition-colors hover:bg-muted/60"
                    >
                        بازگشت به داشبورد
                    </Link>
                </header>
                {follow_up_reminders.length > 0 && (
                    <section className="space-y-4 rounded-3xl border border-border/70 bg-card p-5 shadow-sm sm:p-6">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="font-black">
                                    یادآوری‌های پیگیری
                                </h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    اعلان‌های داخلیِ سررسید که فقط به مسئول مجاز
                                    Growth تحویل شده‌اند.
                                </p>
                            </div>
                            <span className="rounded-full bg-muted px-3 py-1 text-xs font-bold">
                                {follow_up_reminders
                                    .filter((reminder) => !reminder.read_at)
                                    .length.toLocaleString('fa-IR')}{' '}
                                خوانده‌نشده
                            </span>
                        </div>
                        <div className="grid gap-2 lg:grid-cols-2">
                            {follow_up_reminders.map((reminder) => (
                                <article
                                    key={reminder.id}
                                    className={
                                        'flex flex-wrap items-center justify-between gap-4 rounded-2xl border p-4 shadow-sm ' +
                                        (reminder.read_at
                                            ? 'border-slate-200 bg-slate-50 dark:border-neutral-700 dark:bg-neutral-900/60'
                                            : 'border-amber-500/40')
                                    }
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-bold">
                                            {reminder.title}
                                        </p>
                                        <p className="growth-reminder-meta mt-1 text-xs text-muted-foreground">
                                            {reminder.message}
                                        </p>
                                        <p className="growth-reminder-meta mt-1 text-xs text-muted-foreground">
                                            {reminder.follow_up_at
                                                ? new Date(
                                                      reminder.follow_up_at,
                                                  ).toLocaleString('fa-IR')
                                                : ''}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 gap-2">
                                        <Link
                                            href={
                                                '/admin/growth/leads?q=' +
                                                encodeURIComponent(
                                                    reminder.lead_name,
                                                )
                                            }
                                            className="rounded-lg border px-3 py-2 text-xs font-bold"
                                        >
                                            مشاهده سرنخ
                                        </Link>
                                        {!reminder.read_at && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.post(
                                                        '/admin/growth/leads/reminders/' +
                                                            reminder.id +
                                                            '/read',
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                                className="rounded-lg border px-3 py-2 text-xs"
                                            >
                                                خوانده شد
                                            </button>
                                        )}
                                    </div>
                                </article>
                            ))}
                        </div>
                    </section>
                )}
                <section
                    className="flex flex-col gap-4 rounded-3xl border border-border/70 bg-card p-5 shadow-sm sm:flex-row sm:items-center sm:p-6"
                    data-lenya-tour-target="admin-leads-filters"
                >
                    <input
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        onKeyDown={(event) => event.key === 'Enter' && search()}
                        placeholder="جست‌وجوی نام، شرکت، ایمیل یا تلفن"
                        className="h-12 min-w-0 flex-1 rounded-xl border border-border/70 bg-background px-4 text-sm transition-shadow outline-none placeholder:text-muted-foreground/70 focus-visible:ring-2 focus-visible:ring-primary/25"
                    />
                    <select
                        aria-label="فیلتر بر اساس مرحله"
                        value={stage}
                        onChange={(event) => setStage(event.target.value)}
                        className="h-12 min-w-[180px] rounded-xl border border-border/70 bg-background px-4 text-sm outline-none focus-visible:ring-2 focus-visible:ring-primary/25"
                    >
                        <option value="">همه مراحل</option>
                        {stages.map((value) => (
                            <option key={value} value={value}>
                                {stageLabels[value] ?? value}
                            </option>
                        ))}
                    </select>
                    <button
                        onClick={search}
                        className="h-12 rounded-xl bg-primary px-7 text-sm font-bold text-primary-foreground shadow-sm transition-all hover:brightness-105 active:scale-[0.98] motion-reduce:transition-none"
                    >
                        جست‌وجو
                    </button>
                </section>
                <div className="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-border/70 bg-card/80 p-4 shadow-sm sm:p-5">
                    <div>
                        <h2 className="text-lg font-black">قیف فروش</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            برای مشاهده ستون‌های بیشتر، برد را به‌صورت افقی پیمایش
                            کنید.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => setView('board')}
                            aria-pressed={view === 'board'}
                            className={
                                'rounded-xl border border-border/70 px-4 py-2.5 text-sm font-semibold transition-colors ' +
                                (view === 'board'
                                    ? 'bg-primary text-primary-foreground'
                                    : '')
                            }
                        >
                            نمای کانبان
                        </button>
                        <button
                            type="button"
                            onClick={() => setView('list')}
                            aria-pressed={view === 'list'}
                            className={
                                'rounded-lg border px-3 py-2 text-sm ' +
                                (view === 'list'
                                    ? 'bg-primary text-primary-foreground'
                                    : '')
                            }
                        >
                            نمای فهرست
                        </button>
                    </div>
                </div>
                {view === 'board' && (
                    <section
                        className="-mx-1 overflow-x-auto px-1 pb-5"
                        data-lenya-tour-target="admin-leads-results"
                    >
                        <div className="grid w-max min-w-full auto-cols-[minmax(18rem,20rem)] grid-flow-col gap-4">
                            {stages.map((value) => (
                                <div
                                    key={value}
                                    onDragOver={(event) =>
                                        event.preventDefault()
                                    }
                                    onDrop={() => {
                                        const lead = Object.values(kanban)
                                            .flat()
                                            .find(
                                                (item) =>
                                                    item.id === draggedLeadId,
                                            );
                                        if (lead && lead.stage !== value)
                                            moveLead(lead, value);
                                        setDraggedLeadId(null);
                                    }}
                                    className="min-h-[28rem] rounded-2xl border border-border/70 bg-muted/20 p-3 shadow-sm sm:p-4"
                                >
                                    <div className="mb-4 flex items-center justify-between gap-3 rounded-xl border border-border/60 bg-card/80 px-3 py-3">
                                        <h3 className="text-sm font-bold">
                                            {stageLabels[value] ?? value}
                                        </h3>
                                        <span className="rounded-full bg-primary/10 px-3 py-1.5 text-xs font-bold text-primary tabular-nums">
                                            {(
                                                kanban[value] ?? []
                                            ).length.toLocaleString('fa-IR')}
                                        </span>
                                    </div>
                                    <div className="space-y-4">
                                        {(kanban[value] ?? []).map((lead) => (
                                            <article
                                                key={lead.id}
                                                draggable
                                                onDragStart={() =>
                                                    setDraggedLeadId(lead.id)
                                                }
                                                className="cursor-grab rounded-2xl border border-border/70 bg-card p-4 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-primary/30 hover:shadow-md active:cursor-grabbing motion-reduce:transform-none motion-reduce:transition-none"
                                            >
                                                <p className="text-base leading-7 font-black tracking-tight">
                                                    {lead.name}
                                                </p>
                                                {lead.company && (
                                                    <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                                        {lead.company}
                                                    </p>
                                                )}
                                                <div className="mt-3 flex flex-wrap gap-2">
                                                    <span className="rounded-full bg-muted px-3 py-1.5 text-xs font-medium text-muted-foreground">
                                                        {lead.industry ??
                                                            'بدون صنعت'}
                                                    </span>
                                                    <span className="rounded-full bg-emerald-500/10 px-3 py-1.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                                                        امتیاز{' '}
                                                        {lead.score.toLocaleString(
                                                            'fa-IR',
                                                        )}
                                                    </span>
                                                </div>
                                                <select
                                                    aria-label={
                                                        'انتقال ' + lead.name
                                                    }
                                                    value={lead.stage}
                                                    onChange={(event) =>
                                                        moveLead(
                                                            lead,
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="mt-4 h-11 w-full rounded-xl border border-border/70 bg-background px-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-primary/25"
                                                >
                                                    {stages.map((next) => (
                                                        <option
                                                            key={next}
                                                            value={next}
                                                        >
                                                            {stageLabels[
                                                                next
                                                            ] ?? next}
                                                        </option>
                                                    ))}
                                                </select>
                                                <label className="mt-4 grid gap-2 text-sm font-semibold text-muted-foreground">
                                                    مسئول پیگیری
                                                    <select
                                                        aria-label={
                                                            'مسئول پیگیری ' +
                                                            lead.name
                                                        }
                                                        value={
                                                            lead.assigned_to ??
                                                            ''
                                                        }
                                                        onChange={(event) =>
                                                            updateAssignee(
                                                                lead,
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className="h-11 rounded-xl border border-border/70 bg-background px-3 text-sm font-normal text-foreground"
                                                    >
                                                        <option value="">
                                                            بدون مسئول
                                                        </option>
                                                        {assignable_users.map(
                                                            (user) => (
                                                                <option
                                                                    key={
                                                                        user.id
                                                                    }
                                                                    value={
                                                                        user.id
                                                                    }
                                                                >
                                                                    {user.name}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </label>
                                                <label className="mt-3 grid gap-2 text-sm font-semibold text-muted-foreground">
                                                    زمان پیگیری
                                                    <Input
                                                        type="datetime-local"
                                                        aria-label={
                                                            'زمان پیگیری ' +
                                                            lead.name
                                                        }
                                                        disabled={
                                                            lead.stage ===
                                                                'won' ||
                                                            lead.stage ===
                                                                'lost'
                                                        }
                                                        value={
                                                            followUpValues[
                                                                lead.id
                                                            ] ??
                                                            toLocalDateTime(
                                                                lead.next_follow_up_at,
                                                            )
                                                        }
                                                        onChange={(event) =>
                                                            setFollowUpValues(
                                                                (previous) => ({
                                                                    ...previous,
                                                                    [lead.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        className="h-11 min-w-0 rounded-xl border border-border/70 bg-background px-3 text-sm font-normal text-foreground disabled:opacity-50"
                                                    />
                                                </label>
                                                <div className="mt-3 flex flex-wrap gap-2">
                                                    <button
                                                        type="button"
                                                        disabled={
                                                            followUpValues[
                                                                lead.id
                                                            ] === undefined ||
                                                            followUpValues[
                                                                lead.id
                                                            ] ===
                                                                toLocalDateTime(
                                                                    lead.next_follow_up_at,
                                                                )
                                                        }
                                                        onClick={() =>
                                                            saveFollowUp(lead)
                                                        }
                                                        className="min-h-10 flex-1 rounded-lg border border-border/70 px-3 py-2 text-xs font-semibold transition-colors hover:bg-muted disabled:opacity-40"
                                                    >
                                                        ثبت زمان
                                                    </button>
                                                    {lead.next_follow_up_at && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                completeFollowUp(
                                                                    lead,
                                                                )
                                                            }
                                                            className="min-h-10 rounded-lg border border-border/70 px-3 py-2 text-xs font-semibold transition-colors hover:bg-muted"
                                                        >
                                                            انجام شد
                                                        </button>
                                                    )}
                                                </div>
                                                <PaymentLedger
                                                    lead={lead}
                                                    onRecord={openRecordPayment}
                                                    onReverse={
                                                        openReversePayment
                                                    }
                                                />
                                            </article>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                        <div className="mt-5 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-border/70 bg-card/80 p-4 text-xs text-muted-foreground shadow-sm">
                            <p>
                                برای جابه‌جایی، کارت را به ستون مقصد بکشید یا از
                                فهرست مرحله داخل کارت استفاده کنید. هر صفحه شامل
                                حداکثر ۲۰۰ سرنخ است.
                            </p>
                            <nav
                                aria-label="صفحه‌بندی کانبان"
                                className="flex items-center gap-2"
                            >
                                <button
                                    type="button"
                                    disabled={
                                        kanban_pagination.current_page <= 1
                                    }
                                    onClick={() =>
                                        changeKanbanPage(
                                            kanban_pagination.current_page - 1,
                                        )
                                    }
                                    className="min-h-10 rounded-xl border border-border/70 px-4 py-2 font-semibold transition-colors hover:bg-muted disabled:opacity-40"
                                >
                                    قبلی
                                </button>
                                <span className="tabular-nums">
                                    صفحه{' '}
                                    {kanban_pagination.current_page.toLocaleString(
                                        'fa-IR',
                                    )}{' '}
                                    از{' '}
                                    {kanban_pagination.last_page.toLocaleString(
                                        'fa-IR',
                                    )}{' '}
                                    ·{' '}
                                    {kanban_pagination.total.toLocaleString(
                                        'fa-IR',
                                    )}{' '}
                                    سرنخ
                                </span>
                                <button
                                    type="button"
                                    disabled={
                                        kanban_pagination.current_page >=
                                        kanban_pagination.last_page
                                    }
                                    onClick={() =>
                                        changeKanbanPage(
                                            kanban_pagination.current_page + 1,
                                        )
                                    }
                                    className="rounded-lg border px-3 py-2 disabled:opacity-40"
                                >
                                    بعدی
                                </button>
                            </nav>
                        </div>
                    </section>
                )}
                {view === 'list' && (
                    <section
                        className="overflow-hidden rounded-3xl border border-border/70 bg-card shadow-sm"
                        data-lenya-tour-target="admin-leads-results"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-4 border-b border-border/70 bg-muted/15 p-5 sm:p-6">
                            <div>
                                <h2 className="text-lg font-black">
                                    فهرست سرنخ‌ها
                                </h2>
                                <span className="text-sm text-muted-foreground">
                                    {leads.total.toLocaleString('fa-IR')} سرنخ ·{' '}
                                    {selectedLeadIds.length.toLocaleString(
                                        'fa-IR',
                                    )}{' '}
                                    انتخاب‌شده
                                </span>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <select
                                    aria-label="نوع عملیات گروهی"
                                    value={bulkAction}
                                    onChange={(event) =>
                                        setBulkAction(
                                            event.target.value as
                                                | 'assign'
                                                | 'stage',
                                        )
                                    }
                                    className="h-10 rounded-xl border border-border/70 bg-background px-3 text-xs"
                                >
                                    <option value="assign">تغییر مسئول</option>
                                    <option value="stage">تغییر مرحله</option>
                                </select>
                                {bulkAction === 'assign' ? (
                                    <select
                                        aria-label="مسئول عملیات گروهی"
                                        value={bulkAssignee}
                                        onChange={(event) =>
                                            setBulkAssignee(event.target.value)
                                        }
                                        className="h-10 max-w-48 rounded-xl border border-border/70 bg-background px-3 text-xs"
                                    >
                                        <option value="">بدون مسئول</option>
                                        {assignable_users.map((user) => (
                                            <option
                                                key={user.id}
                                                value={user.id}
                                            >
                                                {user.name}
                                            </option>
                                        ))}
                                    </select>
                                ) : (
                                    <select
                                        aria-label="مرحله عملیات گروهی"
                                        value={bulkStage}
                                        onChange={(event) =>
                                            setBulkStage(event.target.value)
                                        }
                                        className="h-9 rounded-lg border bg-background px-2 text-xs"
                                    >
                                        {stages.map((value) => (
                                            <option key={value} value={value}>
                                                {stageLabels[value] ?? value}
                                            </option>
                                        ))}
                                    </select>
                                )}
                                <button
                                    type="button"
                                    disabled={selectedLeadIds.length === 0}
                                    onClick={runBulkAction}
                                    className="h-10 rounded-xl bg-primary px-5 text-xs font-bold text-primary-foreground shadow-sm transition-all hover:brightness-105 disabled:opacity-40"
                                >
                                    اجرای عملیات گروهی
                                </button>
                            </div>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[1360px] text-right text-sm">
                                <thead className="sticky top-0 z-10 bg-muted/70 text-muted-foreground backdrop-blur">
                                    <tr>
                                        <th className="px-5 py-5">
                                            <input
                                                type="checkbox"
                                                aria-label="انتخاب همه سرنخ‌های این صفحه"
                                                checked={
                                                    leads.data.length > 0 &&
                                                    leads.data.every((lead) =>
                                                        selectedLeadIds.includes(
                                                            lead.id,
                                                        ),
                                                    )
                                                }
                                                onChange={(event) =>
                                                    selectCurrentPage(
                                                        event.target.checked,
                                                    )
                                                }
                                            />
                                        </th>
                                        <th className="px-5 py-5">مخاطب</th>
                                        <th className="px-5 py-5">
                                            صنعت / کمپین
                                        </th>
                                        <th className="px-5 py-5">منبع</th>
                                        <th className="px-5 py-5">امتیاز</th>
                                        <th className="px-5 py-5">
                                            مرحله فروش
                                        </th>
                                        <th className="px-5 py-5">مسئول</th>
                                        <th className="px-5 py-5">پیگیری</th>
                                        <th className="px-5 py-5">پرداخت‌ها</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {leads.data.map((lead) => (
                                        <tr
                                            key={lead.id}
                                            className="border-t border-border/60 align-top transition-colors hover:bg-muted/30"
                                        >
                                            <td className="px-5 py-5">
                                                <input
                                                    type="checkbox"
                                                    aria-label={
                                                        'انتخاب ' + lead.name
                                                    }
                                                    checked={selectedLeadIds.includes(
                                                        lead.id,
                                                    )}
                                                    onChange={(event) =>
                                                        toggleLeadSelection(
                                                            lead.id,
                                                            event.target
                                                                .checked,
                                                        )
                                                    }
                                                />
                                            </td>
                                            <td className="px-5 py-5">
                                                <p className="font-bold">
                                                    {lead.name}
                                                </p>
                                                {lead.company && (
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        {lead.company}
                                                    </p>
                                                )}
                                                {lead.email && (
                                                    <p
                                                        className="mt-1 text-xs text-muted-foreground"
                                                        dir="ltr"
                                                    >
                                                        {lead.email}
                                                    </p>
                                                )}
                                                {lead.phone && (
                                                    <p
                                                        className="mt-1 text-xs text-muted-foreground"
                                                        dir="ltr"
                                                    >
                                                        {lead.phone}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-5 py-5">
                                                <p>{lead.industry ?? '—'}</p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {lead.campaign ??
                                                        'بدون کمپین'}
                                                </p>
                                            </td>
                                            <td className="px-5 py-5">
                                                {lead.source}
                                            </td>
                                            <td className="p-4 tabular-nums">
                                                {lead.score.toLocaleString(
                                                    'fa-IR',
                                                )}
                                            </td>
                                            <td className="px-5 py-5">
                                                <select
                                                    aria-label={
                                                        'مرحله فروش ' +
                                                        lead.name
                                                    }
                                                    value={lead.stage}
                                                    onChange={(event) =>
                                                        moveLead(
                                                            lead,
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-9 rounded-lg border bg-background px-2"
                                                >
                                                    {stages.map((value) => (
                                                        <option
                                                            key={value}
                                                            value={value}
                                                        >
                                                            {stageLabels[
                                                                value
                                                            ] ?? value}
                                                        </option>
                                                    ))}
                                                </select>
                                            </td>
                                            <td className="p-4 text-xs">
                                                {lead.assignee ?? 'بدون مسئول'}
                                            </td>
                                            <td className="p-4 text-xs text-muted-foreground">
                                                {lead.next_follow_up_at
                                                    ? new Date(
                                                          lead.next_follow_up_at,
                                                      ).toLocaleString('fa-IR')
                                                    : 'تنظیم نشده'}
                                            </td>
                                            <td className="min-w-64 p-3">
                                                <PaymentLedger
                                                    lead={lead}
                                                    onRecord={openRecordPayment}
                                                    onReverse={
                                                        openReversePayment
                                                    }
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {leads.data.length === 0 && (
                                <p className="py-14 text-center text-sm text-muted-foreground">
                                    هنوز سرنخی ثبت نشده است.
                                </p>
                            )}
                        </div>
                        <nav
                            aria-label="صفحه‌بندی سرنخ‌ها"
                            className="flex flex-wrap justify-center gap-2 border-t p-4"
                        >
                            {leads.links.map((link, index) =>
                                link.url ? (
                                    <button
                                        key={index}
                                        onClick={() => router.visit(link.url!)}
                                        aria-current={
                                            link.active ? 'page' : undefined
                                        }
                                        className={
                                            'rounded-lg border px-3 py-2 text-xs ' +
                                            (link.active
                                                ? 'bg-primary text-primary-foreground'
                                                : '')
                                        }
                                    >
                                        {link.label.replace(/<[^>]*>/g, '')}
                                    </button>
                                ) : (
                                    <span
                                        key={index}
                                        className="rounded-lg border px-3 py-2 text-xs opacity-40"
                                    >
                                        {link.label.replace(/<[^>]*>/g, '')}
                                    </span>
                                ),
                            )}
                        </nav>
                    </section>
                )}

                {ledgerDialog && (
                    <div className="fixed inset-0 z-[100] flex items-center justify-center overflow-y-auto bg-slate-950/60 p-4">
                        <section
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="growth-ledger-title"
                            className="my-auto w-full max-w-lg rounded-2xl border bg-card p-5 shadow-2xl sm:p-6"
                        >
                            <header className="flex items-start justify-between gap-3">
                                <div>
                                    <h2
                                        id="growth-ledger-title"
                                        className="text-lg font-black"
                                    >
                                        {ledgerDialog.mode === 'record'
                                            ? 'ثبت پرداخت واقعی مشتری'
                                            : 'ثبت برگشت وجه'}
                                    </h2>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {ledgerDialog.lead.name}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={closeLedgerDialog}
                                    className="rounded-lg border px-3 py-1.5 text-sm"
                                    aria-label="بستن پنجره"
                                >
                                    بستن
                                </button>
                            </header>
                            {ledgerDialog.mode === 'reverse' && (
                                <p className="mt-4 rounded-lg bg-muted p-3 text-xs leading-6">
                                    مبلغ اصلی:{' '}
                                    {ledgerDialog.conversion.amount_minor.toLocaleString(
                                        'fa-IR',
                                    )}{' '}
                                    {ledgerDialog.conversion.currency} · مانده
                                    قابل برگشت:{' '}
                                    {ledgerDialog.conversion.remaining_minor.toLocaleString(
                                        'fa-IR',
                                    )}{' '}
                                    {ledgerDialog.conversion.currency}
                                </p>
                            )}
                            <form
                                onSubmit={submitLedgerAction}
                                className="mt-4 space-y-4"
                            >
                                <label className="grid gap-1.5 text-sm font-semibold">
                                    مبلغ به واحد پایه ارز
                                    <input
                                        type="number"
                                        inputMode="numeric"
                                        min="1"
                                        step="1"
                                        required
                                        value={ledgerAmount}
                                        onChange={(event) =>
                                            setLedgerAmount(event.target.value)
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    />
                                </label>
                                {ledgerDialog.mode === 'record' && (
                                    <>
                                        <label className="grid gap-1.5 text-sm font-semibold">
                                            ارز
                                            <select
                                                value={ledgerCurrency}
                                                onChange={(event) =>
                                                    setLedgerCurrency(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-lg border bg-background px-3"
                                            >
                                                <option value="IRR">IRR</option>
                                                <option value="EUR">EUR</option>
                                                <option value="USD">USD</option>
                                                <option value="GBP">GBP</option>
                                            </select>
                                        </label>
                                        <label className="grid gap-1.5 text-sm font-semibold">
                                            تاریخ و ساعت پرداخت
                                            <Input
                                                type="datetime-local"
                                                required
                                                value={ledgerDate}
                                                onChange={(event) =>
                                                    setLedgerDate(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-lg border bg-background px-3"
                                            />
                                        </label>
                                    </>
                                )}
                                {ledgerDialog.mode === 'reverse' && (
                                    <label className="grid gap-1.5 text-sm font-semibold">
                                        دلیل برگشت وجه
                                        <textarea
                                            required
                                            minLength={5}
                                            maxLength={500}
                                            value={ledgerReason}
                                            onChange={(event) =>
                                                setLedgerReason(
                                                    event.target.value,
                                                )
                                            }
                                            className="min-h-24 rounded-lg border bg-background p-3"
                                        />
                                    </label>
                                )}
                                <label className="grid gap-1.5 text-sm font-semibold">
                                    مرجع / شماره رسید (اختیاری)
                                    <input
                                        maxLength={160}
                                        value={ledgerReference}
                                        onChange={(event) =>
                                            setLedgerReference(
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    />
                                </label>
                                <p className="text-xs leading-6 text-muted-foreground">
                                    مبلغ به واحد پایه ارز ثبت می‌شود؛ تبدیل ارز
                                    انجام نمی‌شود. رکورد مالی قابل ویرایش یا حذف
                                    نیست و اصلاح آن فقط با رویداد برگشت وجه انجام
                                    می‌شود.
                                </p>
                                {ledgerError && (
                                    <p
                                        role="alert"
                                        className="text-sm text-rose-600"
                                    >
                                        {ledgerError}
                                    </p>
                                )}
                                <div className="flex flex-wrap justify-end gap-2">
                                    <button
                                        type="button"
                                        onClick={closeLedgerDialog}
                                        className="rounded-lg border px-4 py-2 text-sm"
                                    >
                                        انصراف
                                    </button>
                                    <button
                                        type="submit"
                                        className="rounded-lg bg-primary px-5 py-2 text-sm font-bold text-primary-foreground"
                                    >
                                        {ledgerDialog.mode === 'record'
                                            ? 'ثبت پرداخت'
                                            : 'ثبت برگشت وجه'}
                                    </button>
                                </div>
                            </form>
                        </section>
                    </div>
                )}
            </div>
        </>
    );
}
