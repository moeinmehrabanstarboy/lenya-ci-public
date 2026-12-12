import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/layouts/app-layout';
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
};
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
        <AppLayout
            breadcrumbs={[
                { title: 'رشد لنیا', href: '/admin/growth' },
                { title: 'مدیریت سرنخ‌ها', href: '/admin/growth/leads' },
            ]}
        >
            <Head title="مدیریت سرنخ‌ها | Lenya Growth" />
            <main dir="rtl" className="space-y-6 p-4 sm:p-6 lg:p-8">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p className="text-sm font-bold text-emerald-600">
                            LENYA GROWTH / CRM
                        </p>
                        <h1 className="mt-2 text-3xl font-black">
                            مدیریت سرنخ‌ها
                        </h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            اطلاعات تماس، منبع جذب و مرحله فروش را در یک نمای امن
                            مدیریت کنید.
                        </p>
                    </div>
                    <Link
                        href="/admin/growth"
                        className="rounded-lg border px-4 py-2 text-sm font-semibold"
                    >
                        بازگشت به داشبورد
                    </Link>
                </header>
                {follow_up_reminders.length > 0 && (
                    <section className="space-y-3 rounded-2xl border bg-card p-4 sm:p-5">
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
                                        'flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3 ' +
                                        (reminder.read_at
                                            ? 'opacity-70'
                                            : 'border-amber-500/40')
                                    }
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-bold">
                                            {reminder.title}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {reminder.message}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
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
                <section className="flex flex-col gap-3 rounded-2xl border bg-card p-4 sm:flex-row">
                    <input
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        onKeyDown={(event) => event.key === 'Enter' && search()}
                        placeholder="جست‌وجوی نام، شرکت، ایمیل یا تلفن"
                        className="h-11 flex-1 rounded-lg border bg-background px-3 text-sm"
                    />
                    <select
                        value={stage}
                        onChange={(event) => setStage(event.target.value)}
                        className="h-11 rounded-lg border bg-background px-3 text-sm"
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
                        className="rounded-lg bg-primary px-6 py-2 text-sm font-bold text-primary-foreground"
                    >
                        جست‌وجو
                    </button>
                </section>
                <div className="flex items-center justify-between gap-3">
                    <h2 className="font-bold">قیف فروش</h2>
                    <div className="flex gap-2">
                        <button
                            type="button"
                            onClick={() => setView('board')}
                            aria-pressed={view === 'board'}
                            className={
                                'rounded-lg border px-3 py-2 text-sm ' +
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
                    <section className="overflow-x-auto pb-3">
                        <div className="grid min-w-[1100px] grid-cols-4 gap-3 xl:grid-cols-8">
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
                                    className="min-h-64 rounded-xl border bg-muted/20 p-2"
                                >
                                    <div className="mb-3 flex items-center justify-between gap-2 px-1">
                                        <h3 className="text-sm font-bold">
                                            {stageLabels[value] ?? value}
                                        </h3>
                                        <span className="rounded-full bg-background px-2 py-1 text-xs tabular-nums">
                                            {(
                                                kanban[value] ?? []
                                            ).length.toLocaleString('fa-IR')}
                                        </span>
                                    </div>
                                    <div className="space-y-2">
                                        {(kanban[value] ?? []).map((lead) => (
                                            <article
                                                key={lead.id}
                                                draggable
                                                onDragStart={() =>
                                                    setDraggedLeadId(lead.id)
                                                }
                                                className="cursor-grab rounded-lg border bg-card p-3 shadow-sm active:cursor-grabbing"
                                            >
                                                <p className="text-sm font-bold">
                                                    {lead.name}
                                                </p>
                                                {lead.company && (
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        {lead.company}
                                                    </p>
                                                )}
                                                <p className="mt-2 text-xs text-muted-foreground">
                                                    {lead.industry ??
                                                        'بدون صنعت'}{' '}
                                                    · امتیاز{' '}
                                                    {lead.score.toLocaleString(
                                                        'fa-IR',
                                                    )}
                                                </p>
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
                                                    className="mt-3 h-8 w-full rounded-md border bg-background px-2 text-xs"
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
                                                <label className="mt-3 grid gap-1 text-xs text-muted-foreground">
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
                                                        className="h-8 rounded-md border bg-background px-2 text-foreground"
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
                                                <label className="mt-2 grid gap-1 text-xs text-muted-foreground">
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
                                                        className="h-8 min-w-0 rounded-md border bg-background px-2 text-foreground disabled:opacity-50"
                                                    />
                                                </label>
                                                <div className="mt-2 flex gap-2">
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
                                                        className="flex-1 rounded-md border px-2 py-1 text-xs disabled:opacity-40"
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
                                                            className="rounded-md border px-2 py-1 text-xs"
                                                        >
                                                            انجام شد
                                                        </button>
                                                    )}
                                                </div>
                                            </article>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 text-xs text-muted-foreground">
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
                                    className="rounded-lg border px-3 py-2 disabled:opacity-40"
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
                    <section className="overflow-hidden rounded-2xl border bg-card">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b p-4">
                            <div>
                                <h2 className="font-bold">فهرست سرنخ‌ها</h2>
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
                                    className="h-9 rounded-lg border bg-background px-2 text-xs"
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
                                        className="h-9 max-w-44 rounded-lg border bg-background px-2 text-xs"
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
                                    className="h-9 rounded-lg bg-primary px-4 text-xs font-bold text-primary-foreground disabled:opacity-40"
                                >
                                    اجرای عملیات گروهی
                                </button>
                            </div>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[900px] text-right text-sm">
                                <thead className="bg-muted/40 text-muted-foreground">
                                    <tr>
                                        <th className="p-4">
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
                                        <th className="p-4">مخاطب</th>
                                        <th className="p-4">صنعت / کمپین</th>
                                        <th className="p-4">منبع</th>
                                        <th className="p-4">امتیاز</th>
                                        <th className="p-4">مرحله فروش</th>
                                        <th className="p-4">مسئول</th>
                                        <th className="p-4">پیگیری</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {leads.data.map((lead) => (
                                        <tr
                                            key={lead.id}
                                            className="border-t align-top hover:bg-muted/20"
                                        >
                                            <td className="p-4">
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
                                            <td className="p-4">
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
                                            <td className="p-4">
                                                <p>{lead.industry ?? '—'}</p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {lead.campaign ??
                                                        'بدون کمپین'}
                                                </p>
                                            </td>
                                            <td className="p-4">
                                                {lead.source}
                                            </td>
                                            <td className="p-4 tabular-nums">
                                                {lead.score.toLocaleString(
                                                    'fa-IR',
                                                )}
                                            </td>
                                            <td className="p-4">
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
            </main>
        </AppLayout>
    );
}
