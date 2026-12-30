import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    ClipboardList,
    Pencil,
    Plus,
    RefreshCw,
    Workflow,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type WorkflowField = {
    key: string;
    label: string;
    type: 'text' | 'number' | 'date' | 'datetime-local' | 'textarea' | 'select';
    required: boolean;
    options?: { value: string; label: string }[];
};

type RecordTypeOption = {
    key: string;
    label: string;
    initialStatus: string;
    fields: WorkflowField[];
};

type WorkflowTransition = { key: string; label: string };

type WorkflowItem = {
    id: number;
    reference: string;
    recordType: string;
    recordTypeLabel: string;
    title: string;
    contactName: string | null;
    contactPhone: string | null;
    scheduledAt: string | null;
    dueOn: string | null;
    quantity: string | null;
    unit: string | null;
    amount: string | null;
    currency: string | null;
    status: string;
    statusLabel: string;
    details: {
        key: string;
        label: string;
        value: string | number | boolean | null;
    }[];
    editableDetails: Record<string, string | number | boolean | null>;
    revision: number;
    updatedAt: string | null;
    transitions: WorkflowTransition[];
};

type WorkflowDetailsForm = {
    revision: number;
    idempotency_key: string;
    details: Record<string, string>;
};

type WorkflowEvent = {
    id: number;
    itemId: number;
    revision: number;
    changedFields: string[];
    eventType: string;
    fromStatus: string | null;
    fromStatusLabel: string | null;
    toStatus: string;
    toStatusLabel: string;
    itemTitle: string | null;
    actor: string;
    createdAt: string | null;
};

type WorkflowFilters = {
    q: string;
    record_type: string;
    status: string;
};

type WorkflowPagination = {
    currentPage: number;
    lastPage: number;
    perPage: number;
    total: number;
    from: number;
    to: number;
};

type Props = {
    workspace: { id: number; name: string; profileId: string };
    branch: { id: number; name: string };
    definition: {
        key: string;
        title: string;
        workflowTitle: string;
        description: string;
        privacyMode: string | null;
        recordTypes: RecordTypeOption[];
        statuses: Record<string, number>;
        statusLabels: Record<string, string>;
        total: number;
    };
    items: WorkflowItem[];
    events: WorkflowEvent[];
    filters: WorkflowFilters;
    pagination: WorkflowPagination;
    canManage: boolean;
};

type WorkflowForm = {
    record_type: string;
    title: string;
    contact_name: string;
    contact_phone: string;
    scheduled_at: string;
    due_on: string;
    quantity: string;
    unit: string;
    amount: string;
    currency: string;
    details: Record<string, string>;
    idempotency_key: string;
};

function makeIdempotencyKey(prefix: string): string {
    const random =
        typeof crypto !== 'undefined' && 'randomUUID' in crypto
            ? crypto.randomUUID()
            : Math.random().toString(16).slice(2, 18);

    return prefix + '.' + Date.now() + '.' + random;
}

function Field({
    id,
    label,
    required,
    error,
    children,
}: {
    id: string;
    label: string;
    required?: boolean;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={id}>
                {label}
                {required ? ' *' : ''}
            </Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

function ItemCard({
    item,
    branchBase,
    canManage,
    privacyMode,
    fields,
}: {
    item: WorkflowItem;
    branchBase: string;
    canManage: boolean;
    privacyMode: string | null;
    fields: WorkflowField[];
}) {
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);
    const [transitionError, setTransitionError] = useState('');
    const [showEdit, setShowEdit] = useState(false);
    const editForm = useForm<WorkflowDetailsForm>({
        revision: item.revision,
        idempotency_key: '',
        details: {},
    });

    function openEditForm() {
        const details = Object.fromEntries(
            fields.map((field) => [
                field.key,
                field.type === 'datetime-local'
                    ? String(item.editableDetails[field.key] ?? '')
                          .replace(' ', 'T')
                          .slice(0, 16)
                    : item.editableDetails[field.key] === null ||
                        item.editableDetails[field.key] === undefined
                      ? ''
                      : String(item.editableDetails[field.key]),
            ]),
        );

        editForm.setData({
            revision: item.revision,
            idempotency_key: makeIdempotencyKey(
                'industry-workflow-update.' + item.id,
            ),
            details,
        });
        editForm.clearErrors();
        setShowEdit(true);
    }

    function updateEditableDetail(key: string, value: string) {
        editForm.setData('details', {
            ...editForm.data.details,
            [key]: value,
        });
    }

    function submitDetails(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canManage || editForm.processing) return;

        editForm.patch(branchBase + '/items/' + item.id + '/details', {
            preserveScroll: true,
            onSuccess: () => setShowEdit(false),
        });
    }

    function moveTo(status: string) {
        if (
            !canManage ||
            processing ||
            !item.transitions.some((option) => option.key === status)
        ) {
            return;
        }

        setProcessing(true);
        setTransitionError('');
        router.post(
            branchBase + '/items/' + item.id + '/transition',
            {
                to_status: status,
                revision: item.revision,
                idempotency_key: makeIdempotencyKey(
                    'industry-workflow.' + item.id,
                ),
                reason,
            },
            {
                preserveScroll: true,
                onFinish: () => setProcessing(false),
                onError: (errors) =>
                    setTransitionError(
                        String(
                            errors.to_status ??
                                errors.revision ??
                                errors.idempotency_key ??
                                'تغییر وضعیت ثبت نشد؛ پرونده را تازه‌سازی کنید.',
                        ),
                    ),
                onSuccess: () => setReason(''),
            },
        );
    }

    const terminal = ['cancelled', 'rejected'].includes(item.status);
    const complete = [
        'completed',
        'delivered',
        'closed',
        'sold',
        'settled',
    ].includes(item.status);

    return (
        <article className="rounded-2xl border bg-card p-4 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="font-semibold">{item.title}</h3>
                        <Badge
                            variant={
                                terminal
                                    ? 'destructive'
                                    : complete
                                      ? 'default'
                                      : 'secondary'
                            }
                        >
                            {item.statusLabel}
                        </Badge>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {item.recordTypeLabel} ·{' '}
                        <span dir="ltr">{item.reference}</span>
                    </p>
                    {privacyMode !== 'administrative_only' && (
                        <p className="text-xs text-muted-foreground">
                            {item.contactName
                                ? 'مخاطب: ' + item.contactName
                                : 'بدون نام مخاطب'}
                            {item.contactPhone ? ' · ' + item.contactPhone : ''}
                        </p>
                    )}
                </div>
                <div className="text-left text-xs text-muted-foreground">
                    <p>نسخه {item.revision}</p>
                    <p dir="ltr">{item.updatedAt ?? '—'}</p>
                </div>
            </div>

            {item.details.length > 0 && (
                <dl className="mt-4 grid gap-3 rounded-xl bg-muted/40 p-3 sm:grid-cols-2 lg:grid-cols-3">
                    {item.details.map((detail) => (
                        <div key={detail.key} className="min-w-0">
                            <dt className="text-xs text-muted-foreground">
                                {detail.label}
                            </dt>
                            <dd className="mt-1 text-sm font-medium break-words">
                                {String(detail.value ?? '—')}
                            </dd>
                        </div>
                    ))}
                </dl>
            )}

            {canManage && item.transitions.length > 0 && fields.length > 0 && (
                <div className="mt-4">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={openEditForm}
                    >
                        <Pencil className="ml-2 size-4" aria-hidden="true" />
                        ویرایش اطلاعات
                    </Button>
                </div>
            )}

            {showEdit && canManage && item.transitions.length > 0 && (
                <form
                    onSubmit={submitDetails}
                    className="mt-4 space-y-4 rounded-xl border bg-muted/20 p-4"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h4 className="text-sm font-semibold">
                            به‌روزرسانی اطلاعات پرونده
                        </h4>
                        <span className="text-xs text-muted-foreground">
                            نسخه {item.revision}
                        </span>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {fields.map((field) => {
                            const id =
                                'workflow-edit-' + item.id + '-' + field.key;
                            const value =
                                editForm.data.details[field.key] ?? '';
                            const error = editForm.errors[
                                ('details.' +
                                    field.key) as keyof typeof editForm.errors
                            ] as string | undefined;

                            return (
                                <Field
                                    key={field.key}
                                    id={id}
                                    label={field.label}
                                    required={field.required}
                                    error={error}
                                >
                                    {field.type === 'textarea' ? (
                                        <textarea
                                            id={id}
                                            value={value}
                                            onChange={(event) =>
                                                updateEditableDetail(
                                                    field.key,
                                                    event.target.value,
                                                )
                                            }
                                            required={field.required}
                                            maxLength={1500}
                                            rows={3}
                                            className="min-h-24 w-full rounded-md border bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        />
                                    ) : field.type === 'select' ? (
                                        <select
                                            id={id}
                                            value={value}
                                            onChange={(event) =>
                                                updateEditableDetail(
                                                    field.key,
                                                    event.target.value,
                                                )
                                            }
                                            required={field.required}
                                            className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                        >
                                            <option value="">
                                                انتخاب کنید
                                            </option>
                                            {(field.options ?? []).map(
                                                (option) => (
                                                    <option
                                                        key={option.value}
                                                        value={option.value}
                                                    >
                                                        {option.label}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    ) : (
                                        <Input
                                            id={id}
                                            type={field.type}
                                            value={value}
                                            onChange={(event) =>
                                                updateEditableDetail(
                                                    field.key,
                                                    event.target.value,
                                                )
                                            }
                                            required={field.required}
                                            dir={
                                                field.type === 'number'
                                                    ? 'ltr'
                                                    : undefined
                                            }
                                        />
                                    )}
                                </Field>
                            );
                        })}
                    </div>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {Object.entries(editForm.errors)
                            .filter(([key]) => key.startsWith('details.'))
                            .map(([key, message]) => (
                                <InputError key={key} message={message} />
                            ))}
                        {editForm.errors.details && (
                            <InputError message={editForm.errors.details} />
                        )}
                        {editForm.errors.revision && (
                            <InputError message={editForm.errors.revision} />
                        )}
                        {editForm.errors.idempotency_key && (
                            <InputError
                                message={editForm.errors.idempotency_key}
                            />
                        )}
                    </div>
                    <div className="flex flex-wrap justify-end gap-2 border-t pt-4">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={editForm.processing}
                            onClick={() => setShowEdit(false)}
                        >
                            انصراف
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={editForm.processing}
                        >
                            {editForm.processing
                                ? 'در حال ذخیره...'
                                : 'ذخیره تغییرات'}
                        </Button>
                    </div>
                </form>
            )}

            {item.transitions.length > 0 && canManage && (
                <div className="mt-4 space-y-3 border-t pt-4">
                    {privacyMode !== 'administrative_only' && (
                        <Field
                            id={'workflow-reason-' + item.id}
                            label="یادداشت تغییر وضعیت (اختیاری)"
                        >
                            <Input
                                id={'workflow-reason-' + item.id}
                                value={reason}
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                                maxLength={1000}
                                placeholder="توضیح کوتاه برای سابقه پرونده"
                            />
                        </Field>
                    )}
                    <div className="flex flex-wrap gap-2">
                        {item.transitions.map((option) => (
                            <Button
                                key={option.key}
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={processing}
                                onClick={() => moveTo(option.key)}
                            >
                                {processing ? 'در حال ثبت...' : option.label}
                            </Button>
                        ))}
                    </div>
                    {transitionError !== '' && (
                        <p className="text-sm text-destructive" role="alert">
                            {transitionError}
                        </p>
                    )}
                </div>
            )}
        </article>
    );
}

export default function IndustryWorkflowsIndex({
    workspace,
    branch,
    definition,
    items,
    events,
    filters,
    pagination,
    canManage,
}: Props) {
    const firstRecordType = definition.recordTypes[0];
    const [searchValue, setSearchValue] = useState(filters.q);
    const [recordTypeFilter, setRecordTypeFilter] = useState(
        filters.record_type,
    );
    const [statusFilter, setStatusFilter] = useState(filters.status);
    const [showForm, setShowForm] = useState(false);

    useEffect(() => {
        setSearchValue(filters.q);
        setRecordTypeFilter(filters.record_type);
        setStatusFilter(filters.status);
    }, [filters.q, filters.record_type, filters.status]);
    const [recordType, setRecordType] = useState(firstRecordType?.key ?? '');
    const selectedRecordType = useMemo(
        () =>
            definition.recordTypes.find(
                (option) => option.key === recordType,
            ) ?? firstRecordType,
        [definition.recordTypes, firstRecordType, recordType],
    );
    const isSportsAttendanceEntry =
        definition.key === 'sports_facility' &&
        selectedRecordType?.key === 'attendance_entry';
    const isAutoServiceLaborEntry =
        definition.key === 'auto_service' &&
        selectedRecordType?.key === 'labor_entry';
    const form = useForm<WorkflowForm>({
        record_type: recordType,
        title: '',
        contact_name: '',
        contact_phone: '',
        scheduled_at: '',
        due_on: '',
        quantity: '',
        unit: '',
        amount: '',
        currency: '',
        details: {},
        idempotency_key: makeIdempotencyKey(
            'industry-workflow.' + definition.key,
        ),
    });
    const branchBase =
        '/workspaces/' +
        workspace.id +
        '/branches/' +
        branch.id +
        '/industry-workflows';

    function chooseRecordType(value: string) {
        setRecordType(value);
        form.setData('record_type', value);
        form.setData('details', {});
        if (
            (definition.key === 'sports_facility' &&
                value === 'attendance_entry') ||
            (definition.key === 'auto_service' && value === 'labor_entry')
        ) {
            form.setData('title', '');
            form.setData('contact_name', '');
            form.setData('contact_phone', '');
        }
        form.clearErrors();
    }

    function applyFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            branchBase,
            {
                q: searchValue || undefined,
                record_type: recordTypeFilter || undefined,
                status: statusFilter || undefined,
                page: 1,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function visitPage(page: number) {
        router.get(
            branchBase,
            {
                q: filters.q || undefined,
                record_type: filters.record_type || undefined,
                status: filters.status || undefined,
                page,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function clearFilters() {
        setSearchValue('');
        setRecordTypeFilter('');
        setStatusFilter('');
        router.get(
            branchBase,
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canManage || form.processing || !selectedRecordType) return;

        form.setData('record_type', selectedRecordType.key);
        form.post(branchBase + '/items', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                form.setData({
                    record_type: selectedRecordType.key,
                    title: '',
                    contact_name: '',
                    contact_phone: '',
                    scheduled_at: '',
                    due_on: '',
                    quantity: '',
                    unit: '',
                    amount: '',
                    currency: '',
                    details: {},
                    idempotency_key: makeIdempotencyKey(
                        'industry-workflow.' + definition.key,
                    ),
                });
                setShowForm(false);
            },
        });
    }

    function updateDetail(key: string, value: string) {
        form.setData('details', {
            ...form.data.details,
            [key]: value,
        });
    }

    return (
        <>
            <Head title={definition.title} />
            <main
                dir="rtl"
                className="workspace-command-page mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-2">
                        <p className="text-xs font-medium text-muted-foreground">
                            Lenya · {definition.workflowTitle}
                        </p>
                        <h1 className="text-2xl font-bold">
                            {definition.title}
                        </h1>
                        <p className="text-sm leading-7 text-muted-foreground">
                            {definition.description}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {workspace.name} · {branch.name}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href={`/workspaces/${workspace.id}/branches/${branch.id}/industry-workflows/reports`}>
                                گزارش‌های عملیاتی
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href="/dashboard">
                            <ArrowRight
                                className="ml-2 size-4"
                                aria-hidden="true"
                            />
                            بازگشت به داشبورد
                        </Link>
                        </Button>
                    </div>
                </header>

                {!canManage && (
                    <div
                        className="rounded-xl border bg-muted/40 p-4 text-sm leading-6 text-muted-foreground"
                        role="status"
                    >
                        دسترسی شما فقط برای مشاهده این گردش‌کار است. برای ثبت یا
                        تغییر پرونده با مدیر فضای کاری تماس بگیرید.
                    </div>
                )}

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-2xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">
                            کل پرونده‌ها
                        </p>
                        <p className="mt-2 text-2xl font-bold tabular-nums">
                            {definition.total}
                        </p>
                    </div>
                    {Object.entries(definition.statuses)
                        .slice(0, 3)
                        .map(([status, count]) => (
                            <div
                                key={status}
                                className="rounded-2xl border bg-card p-4"
                            >
                                <p className="text-xs text-muted-foreground">
                                    {definition.statusLabels[status] ??
                                        status.replaceAll('_', ' ')}
                                </p>
                                <p className="mt-2 text-2xl font-bold tabular-nums">
                                    {count}
                                </p>
                            </div>
                        ))}
                </section>

                <section className="rounded-2xl border bg-card p-4 sm:p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <span className="flex size-10 items-center justify-center rounded-xl border bg-muted/40">
                                <ClipboardList
                                    className="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <div>
                                <h2 className="font-semibold">
                                    پرونده‌های {definition.title}
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    {pagination.total} پرونده در نتیجه فیلترها؛
                                    شاخص‌ها بر اساس کل شعبه محاسبه می‌شوند.
                                </p>
                            </div>
                        </div>
                        {canManage && (
                            <Button
                                type="button"
                                onClick={() => setShowForm((value) => !value)}
                            >
                                <Plus
                                    className="ml-2 size-4"
                                    aria-hidden="true"
                                />
                                {showForm ? 'بستن فرم' : 'ثبت پرونده'}
                            </Button>
                        )}
                    </div>

                    <form
                        onSubmit={applyFilters}
                        className="mt-5 grid gap-3 rounded-xl border bg-muted/20 p-3 sm:grid-cols-2 lg:grid-cols-[minmax(12rem,2fr)_minmax(10rem,1fr)_minmax(10rem,1fr)_auto]"
                    >
                        <Field
                            id="workflow-search"
                            label="جست‌وجو در عنوان یا شناسه پرونده"
                        >
                            <Input
                                id="workflow-search"
                                value={searchValue}
                                onChange={(event) =>
                                    setSearchValue(event.target.value)
                                }
                                maxLength={100}
                                placeholder="عنوان یا شناسه پرونده"
                            />
                        </Field>
                        <Field
                            id="workflow-filter-record-type"
                            label="نوع پرونده"
                        >
                            <select
                                id="workflow-filter-record-type"
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={recordTypeFilter}
                                onChange={(event) =>
                                    setRecordTypeFilter(event.target.value)
                                }
                            >
                                <option value="">همه انواع</option>
                                {definition.recordTypes.map((option) => (
                                    <option key={option.key} value={option.key}>
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field id="workflow-filter-status" label="وضعیت">
                            <select
                                id="workflow-filter-status"
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={statusFilter}
                                onChange={(event) =>
                                    setStatusFilter(event.target.value)
                                }
                            >
                                <option value="">همه وضعیت‌ها</option>
                                {Object.entries(definition.statusLabels).map(
                                    ([key, label]) => (
                                        <option key={key} value={key}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </Field>
                        <div className="flex items-end gap-2">
                            <Button type="submit" className="flex-1">
                                اعمال فیلتر
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={clearFilters}
                            >
                                پاک‌کردن
                            </Button>
                        </div>
                    </form>

                    {showForm && canManage && selectedRecordType && (
                        <form
                            onSubmit={submit}
                            className="mt-5 space-y-4 rounded-xl border bg-muted/20 p-4"
                        >
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    id="workflow-record-type"
                                    label="نوع پرونده"
                                    required
                                    error={form.errors.record_type}
                                >
                                    <select
                                        id="workflow-record-type"
                                        className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                        value={recordType}
                                        onChange={(event) =>
                                            chooseRecordType(event.target.value)
                                        }
                                    >
                                        {definition.recordTypes.map(
                                            (option) => (
                                                <option
                                                    key={option.key}
                                                    value={option.key}
                                                >
                                                    {option.label}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                </Field>
                                {definition.privacyMode ===
                                    'administrative_only' ||
                                isSportsAttendanceEntry ||
                                isAutoServiceLaborEntry ? (
                                    <div
                                        className="rounded-lg border border-dashed bg-muted/30 p-3 text-sm leading-6 text-muted-foreground"
                                        role="note"
                                    >
                                        {isSportsAttendanceEntry
                                            ? 'عنوان ثبت حضور به‌صورت خودکار ثبت می‌شود؛ نام و شماره تماس عضو در این گردش‌کار ذخیره نمی‌شود.'
                                            : isAutoServiceLaborEntry
                                              ? 'عنوان ثبت زمان کار به‌صورت خودکار تعیین می‌شود؛ نام و شماره تماس مشتری در این پرونده ذخیره نمی‌شود.'
                                              : 'عنوان این نوبت به‌صورت خودکار «نوبت اداری» ثبت می‌شود. نام، شماره تماس، تشخیص و یادداشت بالینی را در این گردش‌کار وارد نکنید.'}
                                    </div>
                                ) : (
                                    <Field
                                        id="workflow-title"
                                        label="عنوان پرونده"
                                        required
                                        error={form.errors.title}
                                    >
                                        <Input
                                            id="workflow-title"
                                            value={form.data.title}
                                            onChange={(event) =>
                                                form.setData(
                                                    'title',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={180}
                                            required
                                        />
                                    </Field>
                                )}
                                {definition.privacyMode !==
                                    'administrative_only' &&
                                    !isSportsAttendanceEntry &&
                                    !isAutoServiceLaborEntry && (
                                        <>
                                            <Field
                                                id="workflow-contact-name"
                                                label="نام مخاطب"
                                                error={form.errors.contact_name}
                                            >
                                                <Input
                                                    id="workflow-contact-name"
                                                    value={
                                                        form.data.contact_name
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'contact_name',
                                                            event.target.value,
                                                        )
                                                    }
                                                    maxLength={180}
                                                />
                                            </Field>
                                            <Field
                                                id="workflow-contact-phone"
                                                label="تلفن مخاطب"
                                                error={
                                                    form.errors.contact_phone
                                                }
                                            >
                                                <Input
                                                    id="workflow-contact-phone"
                                                    value={
                                                        form.data.contact_phone
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'contact_phone',
                                                            event.target.value,
                                                        )
                                                    }
                                                    maxLength={40}
                                                    dir="ltr"
                                                />
                                            </Field>
                                        </>
                                    )}
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {selectedRecordType.fields.map((field) => {
                                    const id = 'workflow-detail-' + field.key;
                                    const value =
                                        form.data.details[field.key] ?? '';
                                    const error = form.errors[
                                        ('details.' +
                                            field.key) as keyof typeof form.errors
                                    ] as string | undefined;

                                    return (
                                        <Field
                                            key={field.key}
                                            id={id}
                                            label={field.label}
                                            required={field.required}
                                            error={error}
                                        >
                                            {field.type === 'textarea' ? (
                                                <textarea
                                                    id={id}
                                                    value={value}
                                                    onChange={(event) =>
                                                        updateDetail(
                                                            field.key,
                                                            event.target.value,
                                                        )
                                                    }
                                                    required={field.required}
                                                    maxLength={1500}
                                                    rows={3}
                                                    className="min-h-24 w-full rounded-md border bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                />
                                            ) : field.type === 'select' ? (
                                                <select
                                                    id={id}
                                                    value={value}
                                                    onChange={(event) =>
                                                        updateDetail(
                                                            field.key,
                                                            event.target.value,
                                                        )
                                                    }
                                                    required={field.required}
                                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                                >
                                                    <option value="">
                                                        انتخاب کنید
                                                    </option>
                                                    {(field.options ?? []).map(
                                                        (option) => (
                                                            <option
                                                                key={
                                                                    option.value
                                                                }
                                                                value={
                                                                    option.value
                                                                }
                                                            >
                                                                {option.label}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            ) : (
                                                <Input
                                                    id={id}
                                                    type={field.type}
                                                    value={value}
                                                    onChange={(event) =>
                                                        updateDetail(
                                                            field.key,
                                                            event.target.value,
                                                        )
                                                    }
                                                    required={field.required}
                                                    dir={
                                                        field.type === 'number'
                                                            ? 'ltr'
                                                            : undefined
                                                    }
                                                />
                                            )}
                                        </Field>
                                    );
                                })}
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                                <p className="text-xs text-muted-foreground">
                                    پس از ثبت، سابقه تغییرات و نسخه پرونده ذخیره
                                    می‌شود.
                                </p>
                                <div className="flex gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={form.processing}
                                        onClick={() => setShowForm(false)}
                                    >
                                        انصراف
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={form.processing || !canManage}
                                    >
                                        <Plus
                                            className="ml-2 size-4"
                                            aria-hidden="true"
                                        />
                                        {form.processing
                                            ? 'در حال ثبت...'
                                            : 'ثبت پرونده'}
                                    </Button>
                                </div>
                            </div>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {Object.entries(form.errors)
                                    .filter(([key]) =>
                                        key.startsWith('details.'),
                                    )
                                    .map(([key, message]) => (
                                        <InputError
                                            key={key}
                                            message={message}
                                        />
                                    ))}
                            </div>
                        </form>
                    )}

                    <div className="mt-5 grid gap-3">
                        {items.length > 0 ? (
                            items.map((item) => (
                                <ItemCard
                                    key={item.id}
                                    item={item}
                                    branchBase={branchBase}
                                    canManage={canManage}
                                    privacyMode={definition.privacyMode}
                                    fields={
                                        definition.recordTypes.find(
                                            (option) =>
                                                option.key === item.recordType,
                                        )?.fields ?? []
                                    }
                                />
                            ))
                        ) : (
                            <div className="rounded-xl border border-dashed p-8 text-center">
                                <Workflow
                                    className="mx-auto size-8 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <h3 className="mt-3 font-semibold">
                                    هنوز پرونده‌ای ثبت نشده است
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    با ثبت اولین پرونده، گردش‌کار این شغل در همین
                                    صفحه قابل پیگیری می‌شود.
                                </p>
                            </div>
                        )}
                    </div>

                    <div className="mt-5 flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                        <p className="text-xs text-muted-foreground">
                            نمایش {pagination.from} تا {pagination.to} از{' '}
                            {pagination.total}
                        </p>
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={pagination.currentPage <= 1}
                                onClick={() =>
                                    visitPage(pagination.currentPage - 1)
                                }
                            >
                                قبلی
                            </Button>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                صفحه {pagination.currentPage} از{' '}
                                {pagination.lastPage}
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={
                                    pagination.currentPage >=
                                    pagination.lastPage
                                }
                                onClick={() =>
                                    visitPage(pagination.currentPage + 1)
                                }
                            >
                                بعدی
                            </Button>
                        </div>
                    </div>
                </section>

                <section className="rounded-2xl border bg-card p-4 sm:p-5">
                    <div className="flex items-center gap-2">
                        <RefreshCw
                            className="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2 className="font-semibold">آخرین رویدادها</h2>
                    </div>
                    {events.length > 0 ? (
                        <ol className="mt-4 divide-y">
                            {events.map((event) => (
                                <li
                                    key={event.id}
                                    className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {event.eventType === 'created'
                                                ? 'پرونده ثبت شد'
                                                : event.eventType ===
                                                    'details_updated'
                                                  ? 'اطلاعات پرونده به‌روزرسانی شد'
                                                  : 'وضعیت پرونده تغییر کرد'}
                                            {' · '}
                                            <span className="text-muted-foreground">
                                                {event.actor}
                                            </span>
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {event.eventType ===
                                            'details_updated'
                                                ? 'فیلدهای به‌روزشده: ' +
                                                  (
                                                      event.changedFields ?? []
                                                  ).join('، ')
                                                : (event.fromStatusLabel
                                                      ? event.fromStatusLabel +
                                                        ' ← '
                                                      : '') +
                                                  event.toStatusLabel}
                                            {' · '}
                                            {event.itemTitle ?? 'پرونده'} · نسخه{' '}
                                            {event.revision}
                                        </p>
                                    </div>
                                    <time
                                        className="text-xs text-muted-foreground"
                                        dir="ltr"
                                    >
                                        {event.createdAt ?? '—'}
                                    </time>
                                </li>
                            ))}
                        </ol>
                    ) : (
                        <p className="mt-3 text-sm text-muted-foreground">
                            رویدادی برای نمایش وجود ندارد.
                        </p>
                    )}
                </section>
            </main>
        </>
    );
}
