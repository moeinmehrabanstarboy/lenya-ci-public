import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useState, type FormEvent } from 'react';
import { formatPersianDate } from '@/lib/persian-calendar';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import TaskDisclosure from '@/components/workspaces/core/TaskDisclosure';

type Employee = {
    id: number;
    code: string;
    name: string;
    branchId: number | null;
};

type Period = {
    id: number;
    code: string;
    title: string;
    startsOn: string;
    endsOn: string;
};

type Entry = {
    id: number;
    periodId: number;
    employeeId: number;
    employeeCode: string;
    employeeName: string;
    branchId: number | null;
    branchName: string | null;
    type: 'attendance' | 'leave' | 'absence' | 'overtime';
    date: string;
    minutes: number;
    leaveType: string | null;
    isPaid: boolean | null;
    status: string;
    source: string;
    note: string | null;
    reviewedAt: string | null;
    reviewNote: string | null;
};

type Props = {
    workspace: { id: number; name: string };
    today: string;
    canManage: boolean;
    employees: Employee[];
    periods: Period[];
    entries: Entry[];
    flash?: { success?: string };
};

const key = () =>
    globalThis.crypto?.randomUUID?.() ??
    'time-entry-' + Date.now() + '-' + Math.random().toString(36).slice(2);

const typeLabels: Record<string, string> = {
    attendance: 'حضور',
    leave: 'مرخصی',
    absence: 'غیبت',
    overtime: 'اضافه‌کاری',
};

const statusLabels: Record<string, string> = {
    submitted: 'در انتظار تأیید',
    approved: 'تأییدشده',
    rejected: 'ردشده',
};

const leaveLabels: Record<string, string> = {
    annual: 'استحقاقی',
    sick: 'استعلاجی',
    unpaid: 'بدون حقوق',
    other: 'سایر',
};

const minutesLabel = (minutes: number) =>
    Math.floor(minutes / 60) + ' ساعت و ' + (minutes % 60) + ' دقیقه';

export default function WorkspacePayrollTimeEntriesPage() {
    const props = usePage().props as unknown as Props;
    const today = props.today;
    const [rejectingEntryId, setRejectingEntryId] = useState<number | null>(
        null,
    );
    const rejectionForm = useForm({ reason: '' });
    const form = useForm({
        period_id: props.periods[0] ? String(props.periods[0].id) : '',
        employee_id: '',
        entry_type: 'attendance' as
            | 'attendance'
            | 'leave'
            | 'absence'
            | 'overtime',
        entry_date: today,
        minutes: '480',
        leave_type: 'annual',
        is_paid: true,
        note: '',
        idempotency_key: key(),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(
            '/workspaces/' + props.workspace.id + '/payroll/time-entries',
            {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset('minutes', 'note');
                    form.setData('idempotency_key', key());
                },
            },
        );
    }

    function approve(entry: Entry) {
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/payroll/time-entries/' +
                entry.id +
                '/approve',
            {},
            { preserveScroll: true },
        );
    }

    function reject(entry: Entry) {
        rejectionForm.post(
            '/workspaces/' +
                props.workspace.id +
                '/payroll/time-entries/' +
                entry.id +
                '/reject',
            {
                preserveScroll: true,
                onSuccess: () => {
                    setRejectingEntryId(null);
                    rejectionForm.reset();
                },
            },
        );
    }

    return (
        <>
            <Head title={'کارکرد و مرخصی ـ ' + props.workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--payroll mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                    title={<>کارکرد، مرخصی، غیبت و اضافه‌کاری</>}
                    description={
                        <>
                            ثبت و تأیید ورودی‌های زمانی پرسنل؛ این داده‌ها تا زمان
                            سیاست نسخه‌دار و تأییدشده محاسبه مرخصی، غیبت و
                            اضافه‌کاری هنوز فعال نشده است؛ وجود هرکدام از این
                            ورودی‌های تأییدشده، محاسبه دوره حقوق را متوقف می‌کند.
                        </>
                    }
                    backAction={
                        <>
                            <Link
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/payroll'
                                }
                                className="text-sm text-muted-foreground hover:underline"
                            >
                                بازگشت به حقوق و دستمزد
                            </Link>
                        </>
                    }
                ></PageContextHeader>

                {props.flash?.success && (
                    <p role="status" className="rounded-lg border p-3 text-sm">
                        {props.flash.success}
                    </p>
                )}
                {Object.values(form.errors)
                    .filter(Boolean)
                    .map((error, index) => (
                        <p
                            role="alert"
                            key={index}
                            className="text-sm text-destructive"
                        >
                            {error}
                        </p>
                    ))}

                {props.canManage && (
                    <BusinessTaskSection
                        className="payroll-time-entry-create-card"
                        title="ثبت ورودی کارکرد"
                        description="ورودی حضور، مرخصی، غیبت یا اضافه‌کاری را برای پرسنل ثبت کنید."
                    >
                        <form
                            onSubmit={submit}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <label className="space-y-1 text-sm">
                                دوره حقوق
                                <select
                                    required
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={form.data.period_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'period_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">انتخاب دوره</option>
                                    {props.periods.map((period) => (
                                        <option
                                            key={period.id}
                                            value={period.id}
                                        >
                                            {period.code} · {period.title}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                پرسنل
                                <select
                                    required
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={form.data.employee_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'employee_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">انتخاب پرسنل</option>
                                    {props.employees.map((employee) => (
                                        <option
                                            key={employee.id}
                                            value={employee.id}
                                        >
                                            {employee.code} · {employee.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                نوع ورودی
                                <select
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={form.data.entry_type}
                                    onChange={(event) =>
                                        form.setData(
                                            'entry_type',
                                            event.target.value as
                                                | 'attendance'
                                                | 'leave'
                                                | 'absence'
                                                | 'overtime',
                                        )
                                    }
                                >
                                    <option value="attendance">حضور</option>
                                    <option value="leave">مرخصی</option>
                                    <option value="absence">غیبت</option>
                                    <option value="overtime">اضافه‌کاری</option>
                                </select>
                            </label>
                            <label className="space-y-1 text-sm">
                                تاریخ
                                <PersianDateInput
                                    required
                                    type="date"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={form.data.entry_date}
                                    onChange={(event) =>
                                        form.setData(
                                            'entry_date',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                مدت (دقیقه)
                                <input
                                    required
                                    type="number"
                                    min={1}
                                    max={1440}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={form.data.minutes}
                                    onChange={(event) =>
                                        form.setData(
                                            'minutes',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            {form.data.entry_type === 'leave' && (
                                <>
                                    <label className="space-y-1 text-sm">
                                        نوع مرخصی
                                        <select
                                            className="h-11 w-full rounded-md border bg-background px-3"
                                            value={form.data.leave_type}
                                            onChange={(event) => {
                                                const leaveType =
                                                    event.target.value;
                                                form.setData((current) => ({
                                                    ...current,
                                                    leave_type: leaveType,
                                                    is_paid:
                                                        leaveType === 'unpaid'
                                                            ? false
                                                            : current.is_paid,
                                                }));
                                            }}
                                        >
                                            <option value="annual">
                                                استحقاقی
                                            </option>
                                            <option value="sick">
                                                استعلاجی
                                            </option>
                                            <option value="unpaid">
                                                بدون حقوق
                                            </option>
                                            <option value="other">سایر</option>
                                        </select>
                                    </label>
                                    <label className="flex items-center gap-2 self-end pb-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={
                                                form.data.is_paid &&
                                                form.data.leave_type !==
                                                    'unpaid'
                                            }
                                            disabled={
                                                form.data.leave_type ===
                                                'unpaid'
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'is_paid',
                                                    event.target.checked,
                                                )
                                            }
                                        />
                                        مرخصی با حقوق
                                    </label>
                                </>
                            )}
                            <label className="space-y-1 text-sm md:col-span-2">
                                توضیحات
                                <input
                                    maxLength={255}
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={form.data.note}
                                    onChange={(event) =>
                                        form.setData('note', event.target.value)
                                    }
                                />
                            </label>
                            <button
                                disabled={
                                    form.processing ||
                                    props.periods.length === 0 ||
                                    props.employees.length === 0
                                }
                                className="self-end rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                            >
                                {form.processing
                                    ? 'در حال ثبت…'
                                    : 'ثبت برای تأیید'}
                            </button>
                        </form>
                        {props.periods.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                برای ثبت کارکرد، ابتدا یک دوره حقوق پیش‌نویس
                                بسازید.
                            </p>
                        )}
                    </BusinessTaskSection>
                )}

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">سوابق کارکرد</h2>
                    {props.entries.length === 0 && (
                        <div className="rounded-xl border p-8 text-center text-sm text-muted-foreground">
                            هنوز ورودی کارکردی ثبت نشده است.
                        </div>
                    )}
                    {props.entries.map((entry) => (
                        <article
                            key={entry.id}
                            className="flex flex-col gap-3 rounded-xl border p-4 md:flex-row md:items-center md:justify-between"
                        >
                            <div className="space-y-1">
                                <p className="font-semibold">
                                    {entry.employeeCode} · {entry.employeeName}{' '}
                                    · {typeLabels[entry.type]}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {formatPersianDate(entry.date)} ·{' '}
                                    {minutesLabel(entry.minutes)}
                                    {entry.branchName
                                        ? ' · ' + entry.branchName
                                        : ''}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {entry.type === 'leave'
                                        ? leaveLabels[
                                              entry.leaveType ?? 'other'
                                          ] +
                                          (entry.isPaid
                                              ? ' · با حقوق'
                                              : ' · بدون حقوق')
                                        : ''}
                                    {' · '}
                                    {statusLabels[entry.status] ?? entry.status}
                                    {entry.note ? ' · ' + entry.note : ''}
                                </p>
                                {entry.status === 'rejected' &&
                                entry.reviewNote ? (
                                    <p className="text-sm text-destructive">
                                        دلیل رد: {entry.reviewNote}
                                    </p>
                                ) : null}
                            </div>
                            {props.canManage && entry.status === 'submitted' ? (
                                <div className="w-full space-y-3 md:max-w-sm">
                                    <div className="flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            onClick={() => approve(entry)}
                                            className="rounded-md border px-3 py-2 text-sm"
                                        >
                                            تأیید ورودی
                                        </button>
                                        <button
                                            type="button"
                                            aria-expanded={
                                                rejectingEntryId === entry.id
                                            }
                                            aria-controls={
                                                'time-entry-reject-' + entry.id
                                            }
                                            onClick={() => {
                                                setRejectingEntryId(entry.id);
                                                rejectionForm.reset();
                                            }}
                                            className="rounded-md border border-destructive/40 px-3 py-2 text-sm text-destructive"
                                        >
                                            رد ورودی
                                        </button>
                                    </div>
                                    {rejectingEntryId === entry.id ? (
                                        <TaskDisclosure
                                            title="رد ورودی کارکرد"
                                            description="دلیل رد این ورودی را برای ثبت در سابقه وارد کنید."
                                            defaultOpen
                                        >
                                            <form
                                                id={
                                                    'time-entry-reject-' +
                                                    entry.id
                                                }
                                                onSubmit={(event) => {
                                                    event.preventDefault();
                                                    reject(entry);
                                                }}
                                                className="space-y-2"
                                            >
                                                <label
                                                    htmlFor={
                                                        'time-entry-reason-' +
                                                        entry.id
                                                    }
                                                    className="block text-sm font-medium"
                                                >
                                                    دلیل رد ورودی
                                                </label>
                                                <textarea
                                                    id={
                                                        'time-entry-reason-' +
                                                        entry.id
                                                    }
                                                    value={
                                                        rejectionForm.data
                                                            .reason
                                                    }
                                                    onChange={(event) =>
                                                        rejectionForm.setData(
                                                            'reason',
                                                            event.target.value,
                                                        )
                                                    }
                                                    maxLength={500}
                                                    minLength={5}
                                                    rows={3}
                                                    required
                                                    aria-invalid={Boolean(
                                                        rejectionForm.errors
                                                            .reason,
                                                    )}
                                                    aria-describedby={
                                                        rejectionForm.errors
                                                            .reason
                                                            ? 'time-entry-reason-error-' +
                                                              entry.id
                                                            : undefined
                                                    }
                                                    className="w-full rounded-md border bg-background p-2 text-sm"
                                                />
                                                {rejectionForm.errors.reason ? (
                                                    <p
                                                        id={
                                                            'time-entry-reason-error-' +
                                                            entry.id
                                                        }
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {
                                                            rejectionForm.errors
                                                                .reason
                                                        }
                                                    </p>
                                                ) : null}
                                                <div className="flex flex-wrap gap-2">
                                                    <button
                                                        type="submit"
                                                        disabled={
                                                            rejectionForm.processing
                                                        }
                                                        className="rounded-md border px-3 py-2 text-sm disabled:opacity-50"
                                                    >
                                                        ثبت رد
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setRejectingEntryId(
                                                                null,
                                                            );
                                                            rejectionForm.reset();
                                                        }}
                                                        className="rounded-md border px-3 py-2 text-sm"
                                                    >
                                                        انصراف
                                                    </button>
                                                </div>
                                            </form>
                                        </TaskDisclosure>
                                    ) : null}
                                </div>
                            ) : null}
                        </article>
                    ))}
                </section>
            </div>
        </>
    );
}
