import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, ClipboardList, Pencil, Plus, RefreshCw, Workflow } from 'lucide-react';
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

type DeliveryLine = {
    orderItemId: number;
    sku: string;
    productName: string;
    orderedQuantity: string;
    returnedQuantity: string;
    deliveredQuantity: string;
    deliveredElsewhereQuantity: string;
    totalDeliveredQuantity: string;
    remainingQuantity: string;
    maximumQuantity: string;
    baseUnit: string;
    baseUnitSymbol: string | null;
    enteredQuantity: string | null;
    enteredUnit: string | null;
};

type DeliveryLinesForm = {
    revision: number;
    idempotency_key: string;
    items: { order_item_id: number; quantity_delivered: string }[];
};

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
    details: { key: string; label: string; value: string | number | boolean | null }[];
    editableDetails: Record<string, string | number | boolean | null>;
    linkedProduct: {
        id: number;
        sku: string;
        name: string;
        status: string;
        unit: string;
        trackingMode: string;
        branchOnHand: string;
    } | null;
    linkedStockReservation: {
        id: number;
        reference: string;
        status: string;
        statusLabel: string;
        quantity: string;
        warehouseId: number;
        warehouseName: string | null;
    } | null;
    linkedInventoryLot: {
        matched: boolean;
        lotNumber: string;
        traceUnitCount: number;
        physicalRemaining: string;
        earliestExpiry: string | null;
        latestExpiry: string | null;
        expiredRemaining: string;
        expiredUnitCount: number;
        expiryMismatch: boolean | null;
    } | null;
    linkedInventorySerial: {
        matched: boolean;
        traceUnitCount: number;
        physicalRemaining: string;
    } | null;
    linkedSupplier: {
        id: number;
        code: string;
        name: string;
        status: string;
    } | null;
    deliveryLines: DeliveryLine[] | null;
    collectionSummary: {
        totalAmount: string;
        receivedAmount: string;
        remainingAmount: string;
        currency: string;
        status: string;
    } | null;
    canCollectPayment: boolean;
    attendanceSummary:
        | {
              limited: true;
          }
        | {
              limited: false;
              total: number;
              present: number;
              late: number;
              capacity: number | null;
              remainingCapacity: number | null;
              overCapacity: boolean;
          }
        | null;
    revision: number;
    updatedAt: string | null;
    transitions: WorkflowTransition[];
};

type CollectionAccount = { id: number; name: string; currency: string };
type AutoServiceShiftWindow = { start_time: string; end_time: string };
type AutoServiceCalendarDay = {
    weekday: number;
    is_working_day: boolean;
    capacity_minutes: number;
    shift_windows: AutoServiceShiftWindow[];
};
type AutoServiceResource = {
    id: number;
    resourceType: 'service_bay' | 'technician';
    code: string;
    name: string;
    capacityUnits: number;
    calendarConfigured: boolean;
    weeklySchedule: AutoServiceCalendarDay[];
};
type AutoServiceCalendarDayForm = {
    weekday: number;
    is_working_day: boolean;
    capacity_minutes: string;
    shift_windows: AutoServiceShiftWindow[];
};
type AutoServiceCalendarForm = { days: AutoServiceCalendarDayForm[] };

type CollectionPaymentForm = {
    amount: string;
    financial_account_id: string;
    exchange_rate: string;
    note: string;
    idempotency_key: string;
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
    collectionAccounts: CollectionAccount[];
    autoServiceResources: AutoServiceResource[];
    canManageOperations: boolean;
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
    const random = typeof crypto !== 'undefined' && 'randomUUID' in crypto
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
    collectionAccounts,
}: {
    item: WorkflowItem;
    branchBase: string;
    canManage: boolean;
    privacyMode: string | null;
    fields: WorkflowField[];
    collectionAccounts: CollectionAccount[];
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

    const hasDeliveryLines = item.deliveryLines !== null && item.deliveryLines.length > 0;
    const canEditDeliveryLines = canManage
        && hasDeliveryLines
        && ['arrived', 'partially_delivered'].includes(item.status);
    const editableFields = hasDeliveryLines
        ? fields.filter((field) => field.key !== 'quantity_delivered')
        : fields;
    const deliveryLinesForm = useForm<DeliveryLinesForm>({
        revision: item.revision,
        idempotency_key: makeIdempotencyKey('distribution-delivery-lines.' + item.id),
        items: (item.deliveryLines ?? []).map((line) => ({
            order_item_id: line.orderItemId,
            quantity_delivered: line.deliveredQuantity,
        })),
    });
    const collectionPaymentForm = useForm<CollectionPaymentForm>({
        amount: '',
        financial_account_id: collectionAccounts[0] ? String(collectionAccounts[0].id) : '',
        exchange_rate: '',
        note: '',
        idempotency_key: makeIdempotencyKey('distribution-stop-payment.' + item.id),
    });

    useEffect(() => {
        deliveryLinesForm.setData({
            revision: item.revision,
            idempotency_key: makeIdempotencyKey('distribution-delivery-lines.' + item.id),
            items: (item.deliveryLines ?? []).map((line) => ({
                order_item_id: line.orderItemId,
                quantity_delivered: line.deliveredQuantity,
            })),
        });
        deliveryLinesForm.clearErrors();
    }, [item.id, item.revision, item.deliveryLines]);

    function openEditForm() {
        const details = Object.fromEntries(
            editableFields.map((field) => [
                field.key,
                field.type === 'datetime-local'
                    ? String(item.editableDetails[field.key] ?? '').replace(' ', 'T').slice(0, 16)
                    : item.editableDetails[field.key] === null || item.editableDetails[field.key] === undefined
                        ? ''
                        : String(item.editableDetails[field.key]),
            ]),
        );

        editForm.setData({
            revision: item.revision,
            idempotency_key: makeIdempotencyKey('industry-workflow-update.' + item.id),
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

    function updateDeliveryQuantity(orderItemId: number, quantity: string) {
        deliveryLinesForm.setData('items', deliveryLinesForm.data.items.map((line) => (
            line.order_item_id === orderItemId
                ? { ...line, quantity_delivered: quantity }
                : line
        )));
    }

    function submitDeliveryLines() {
        if (!canEditDeliveryLines || deliveryLinesForm.processing) return;

        deliveryLinesForm.transform((data) => ({
            ...data,
            idempotency_key: makeIdempotencyKey('distribution-delivery-lines.' + item.id),
        }));
        deliveryLinesForm.post(branchBase + '/items/' + item.id + '/delivery-lines', {
            preserveScroll: true,
        });
    }

    function submitCollectionPayment(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!item.canCollectPayment || collectionPaymentForm.processing || !item.collectionSummary) return;
        collectionPaymentForm.transform((data) => ({
            ...data,
            idempotency_key: makeIdempotencyKey('distribution-stop-payment.' + item.id),
        }));
        collectionPaymentForm.post(branchBase + '/items/' + item.id + '/collect-payment', {
            preserveScroll: true,
            onSuccess: () => {
                collectionPaymentForm.reset('amount', 'exchange_rate', 'note');
                collectionPaymentForm.setData('idempotency_key', makeIdempotencyKey('distribution-stop-payment.' + item.id));
            },
        });
    }

    function moveTo(status: string) {
        if (!canManage || processing || !item.transitions.some((option) => option.key === status)) {
            return;
        }

        setProcessing(true);
        setTransitionError('');
        router.post(
            branchBase + '/items/' + item.id + '/transition',
            {
                to_status: status,
                revision: item.revision,
                idempotency_key: makeIdempotencyKey('industry-workflow.' + item.id),
                reason,
            },
            {
                preserveScroll: true,
                onFinish: () => setProcessing(false),
                onError: (errors) => setTransitionError(
                    String(errors.to_status ?? errors.revision ?? errors.idempotency_key ?? 'تغییر وضعیت ثبت نشد؛ پرونده را تازه‌سازی کنید.'),
                ),
                onSuccess: () => setReason(''),
            },
        );
    }

    const terminal = ['cancelled', 'rejected'].includes(item.status);
    const complete = ['completed', 'delivered', 'closed', 'sold', 'settled'].includes(item.status);

    return (
        <article className="rounded-2xl border bg-card p-4 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="font-semibold">{item.title}</h3>
                        <Badge variant={terminal ? 'destructive' : complete ? 'default' : 'secondary'}>
                            {item.statusLabel}
                        </Badge>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {item.recordTypeLabel} · <span dir="ltr">{item.reference}</span>
                    </p>
                    {privacyMode !== 'administrative_only' && (
                        <p className="text-xs text-muted-foreground">
                            {item.contactName ? 'مخاطب: ' + item.contactName : 'بدون نام مخاطب'}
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
                            <dt className="text-xs text-muted-foreground">{detail.label}</dt>
                            <dd className="mt-1 break-words text-sm font-medium">{String(detail.value ?? '—')}</dd>
                        </div>
                    ))}
                </dl>
            )}

            {item.linkedProduct && (
                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-dashed p-3">
                    <div className="min-w-0">
                        <p className="text-xs text-muted-foreground">کالای متصل از فهرست Store</p>
                        <p className="mt-1 truncate text-sm font-medium">{item.linkedProduct.name}</p>
                        <p className="mt-1 text-xs text-muted-foreground" dir="ltr">{item.linkedProduct.sku}</p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            موجودی دفتری انبارهای این شعبه: <span className="font-medium tabular-nums">{item.linkedProduct.branchOnHand}</span> {item.linkedProduct.unit}
                        </p>
                        {item.recordType === 'part_request' && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                {item.linkedStockReservation
                                    ? `رزرو موجودی ${item.linkedStockReservation.statusLabel} است؛ ${item.linkedStockReservation.quantity} ${item.linkedProduct.unit} در انبار ${item.linkedStockReservation.warehouseName ?? 'انتخاب‌شده'} ثبت شده است.`
                                    : 'ثبت درخواست به‌تنهایی موجودی را رزرو نمی‌کند؛ با انتقال به وضعیت رزرو، موجودی همین شعبه در Operations رزرو می‌شود.'}
                            </p>
                        )}
                        {item.recordType === 'material_lot' && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                اتصال صرفاً برای تطبیق کالا و مشاهده موجودی دفتری همین شعبه است؛ ثبت محموله هیچ دریافت یا حرکت موجودی در Store ایجاد نمی‌کند.
                            </p>
                        )}
                        {item.recordType === 'production_batch' && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                این اتصال فقط محصول خروجی و موجودی دفتری/رهگیری بچ همین شعبه را می‌خواند؛ ثبت یا آزادسازی بچ هیچ رسید، حرکت موجودی، رزرو یا سند حسابداری در Store ایجاد نمی‌کند.
                            </p>
                        )}
                        {item.recordType === 'production_job' && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                این مرجع فقط نوع ورق و موجودی دفتری همین شعبه را تطبیق می‌دهد؛ حواله و مصرف مواد اولیه باید جداگانه در Inventory ثبت شود.
                            </p>
                        )}
                        {item.recordType === 'support_case' && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                این اتصال فقط شناسه کالای مرجع را مشخص می‌کند؛ به‌تنهایی سابقه خرید، اعتبار ضمانت یا استحقاق تعمیر را تأیید نمی‌کند و هیچ قطعه‌ای رزرو یا مصرف نمی‌شود.
                            </p>
                        )}
                    </div>
                    <Badge variant={item.linkedProduct.status === 'active' ? 'secondary' : 'outline'}>
                        {item.linkedProduct.status === 'active' ? 'فعال در Store' : 'غیرفعال در Store'}
                    </Badge>
                </div>
            )}

            {item.linkedInventoryLot && (
                <section className="mt-3 space-y-2 rounded-xl border border-dashed p-3" aria-label="تطبیق بچ با رهگیری انبار">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p className="text-xs text-muted-foreground">
                                {item.recordType === 'material_lot'
                                    ? 'تطبیق شماره بچ با رهگیری انبار همین شعبه'
                                    : item.recordType === 'production_batch'
                                        ? 'تطبیق بچ تولید با رهگیری انبار همین شعبه'
                                        : 'تطبیق شناسه محموله با رهگیری انبار همین شعبه'}
                            </p>
                            <p className="mt-1 text-sm font-medium" dir="ltr">{item.linkedInventoryLot.lotNumber}</p>
                        </div>
                        <Badge variant={item.linkedInventoryLot.matched ? 'secondary' : 'outline'}>
                            {item.linkedInventoryLot.matched ? 'رکورد رهگیری یافت شد' : 'بدون تطبیق رهگیری'}
                        </Badge>
                    </div>
                    {item.linkedInventoryLot.matched ? (
                        <>
                            {item.recordType === 'material_lot' ? (
                                <>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <p className="text-xs text-muted-foreground">مانده فیزیکی بچ</p>
                                            <p className="mt-1 text-sm font-semibold tabular-nums">
                                                {item.linkedInventoryLot.physicalRemaining} {item.linkedProduct?.unit ?? ''}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">واحدهای رهگیری</p>
                                            <p className="mt-1 text-sm font-semibold tabular-nums">
                                                {item.linkedInventoryLot.traceUnitCount}
                                            </p>
                                        </div>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        این تطبیق فقط سابقه رهگیری همان بچ در همین شعبه را می‌خواند؛ مانده فیزیکی است، نه موجودی آزاد، و هیچ دریافت یا حرکت موجودی ایجاد نمی‌کند.
                                    </p>
                                </>
                            ) : (
                                <>
                                    <div className="grid gap-3 sm:grid-cols-3">
                                        <div>
                                            <p className="text-xs text-muted-foreground">مانده فیزیکی بچ</p>
                                            <p className="mt-1 text-sm font-semibold tabular-nums">
                                                {item.linkedInventoryLot.physicalRemaining} {item.linkedProduct?.unit ?? ''}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">واحدهای رهگیری</p>
                                            <p className="mt-1 text-sm font-semibold tabular-nums">
                                                {item.linkedInventoryLot.traceUnitCount}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">باقی‌مانده منقضی</p>
                                            <p className="mt-1 text-sm font-semibold tabular-nums">
                                                {item.linkedInventoryLot.expiredRemaining} {item.linkedProduct?.unit ?? ''}
                                            </p>
                                        </div>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        تاریخ انقضای سوابق رهگیری: {item.linkedInventoryLot.earliestExpiry ?? '—'}
                                        {item.linkedInventoryLot.latestExpiry !== item.linkedInventoryLot.earliestExpiry
                                            ? ' تا ' + (item.linkedInventoryLot.latestExpiry ?? '—')
                                            : ''}
                                    </p>
                                    {item.linkedInventoryLot.expiredUnitCount > 0 && (
                                        <p className="text-xs text-destructive" role="status">
                                            {item.linkedInventoryLot.expiredUnitCount} واحد رهگیری دارای تاریخ انقضای گذشته است.
                                        </p>
                                    )}
                                    {item.linkedInventoryLot.expiryMismatch && (
                                        <p className="text-xs text-destructive" role="status">
                                            تاریخ انقضای سوابق انبار با تاریخ ثبت‌شده در محموله یکسان نیست؛ پیش از عرضه مغایرت را بررسی کنید.
                                        </p>
                                    )}
                                    <p className="text-xs text-muted-foreground">
                                        این عدد مانده فیزیکی رهگیری است، نه موجودی آزاد؛ رزروها در این خلاصه کسر نشده‌اند و این تطبیق هیچ حرکت انبار ایجاد نمی‌کند.
                                    </p>
                                </>
                            )}
                        </>
                    ) : (
                        <p className="text-xs text-muted-foreground">
                            برای کالای متصل و شناسه این محموله، رکورد بچی در انبارهای همین شعبه پیدا نشد؛ این وضعیت به‌معنای صفر بودن موجودی Store نیست.
                        </p>
                    )}
                </section>
            )}
            {item.linkedInventorySerial && (
                <section className="mt-3 space-y-2 rounded-xl border border-dashed p-3" aria-label="تطبیق شماره سریال با رهگیری انبار">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-xs text-muted-foreground">تطبیق شماره سریال با Inventory همین شعبه</p>
                        <Badge variant={item.linkedInventorySerial.matched ? 'secondary' : 'outline'}>
                            {item.linkedInventorySerial.matched
                                ? 'رکورد سریال در این شعبه یافت شد'
                                : 'رکورد سریال در این شعبه پیدا نشد'}
                        </Badge>
                    </div>
                    {item.linkedInventorySerial.matched ? (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <p className="text-xs text-muted-foreground">واحدهای رهگیری</p>
                                <p className="mt-1 text-sm font-semibold tabular-nums">
                                    {item.linkedInventorySerial.traceUnitCount.toLocaleString('fa-IR')}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">مانده فیزیکی ثبت‌شده</p>
                                <p className="mt-1 text-sm font-semibold tabular-nums">
                                    {item.linkedInventorySerial.physicalRemaining}
                                </p>
                            </div>
                        </div>
                    ) : (
                        <p className="text-xs text-muted-foreground">
                            برای این سریال در رهگیری انبارهای همین شعبه رکوردی پیدا نشد؛ این وضعیت به‌تنهایی سابقه خرید یا موجودی سایر شعب را رد نمی‌کند.
                        </p>
                    )}
                    <p className="text-xs text-muted-foreground">
                        این تطبیق فقط هویت سریال را در رهگیری انبار همین شعبه نشان می‌دهد و مدرک خرید، اعتبار ضمانت یا استحقاق تعمیر نیست؛ هیچ رزرو یا حرکت انبار ایجاد نمی‌کند.
                    </p>
                </section>
            )}

            {item.linkedSupplier && (
                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-dashed p-3">
                    <div className="min-w-0">
                        <p className="text-xs text-muted-foreground">تأمین‌کننده متصل از فهرست Operations</p>
                        <p className="mt-1 truncate text-sm font-medium">{item.linkedSupplier.name}</p>
                        {item.linkedSupplier.code && (
                            <p className="mt-1 text-xs text-muted-foreground" dir="ltr">{item.linkedSupplier.code}</p>
                        )}
                        {item.recordType === 'support_case' && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                اتصال صرفاً برای ثبت مرجع مرکز خدمات/RMA است؛ هیچ درخواست خارجی، تأیید ضمانت یا مجوز تعمیر ایجاد نمی‌کند.
                            </p>
                        )}
                    </div>
                    <Badge variant={item.linkedSupplier.status === 'active' ? 'secondary' : 'outline'}>
                        {item.linkedSupplier.status === 'active' ? 'فعال' : 'غیرفعال'}
                    </Badge>
                </div>
            )}

            {item.attendanceSummary && (
                <section className="mt-4 space-y-3 rounded-xl border bg-muted/20 p-4" aria-label="خلاصه حضور اعضای رزرو">
                    <div>
                        <h4 className="text-sm font-semibold">خلاصه حضور اعضا</h4>
                        <p className="mt-1 text-xs text-muted-foreground">
                            فقط تعداد حضورها نمایش داده می‌شود؛ شناسه اعضا در این خلاصه قرار نمی‌گیرد.
                        </p>
                    </div>
                    {item.attendanceSummary.limited ? (
                        <p className="text-sm text-muted-foreground">
                            به دلیل حجم بالای سوابق شعبه، خلاصه کامل حضور در این نما در دسترس نیست.
                        </p>
                    ) : (
                        <>
                            <div className="grid gap-3 sm:grid-cols-3">
                                <div>
                                    <p className="text-xs text-muted-foreground">ثبت حضور</p>
                                    <p className="mt-1 text-lg font-semibold tabular-nums">
                                        {item.attendanceSummary.total}
                                        {item.attendanceSummary.capacity !== null
                                            ? ' / ' + item.attendanceSummary.capacity
                                            : ''}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">حاضر</p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {item.attendanceSummary.present}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">با تأخیر</p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {item.attendanceSummary.late}
                                    </p>
                                </div>
                            </div>
                            {item.attendanceSummary.remainingCapacity !== null && (
                                <p className="text-xs text-muted-foreground">
                                    ظرفیت باقی‌مانده: {item.attendanceSummary.remainingCapacity}
                                </p>
                            )}
                            {item.attendanceSummary.overCapacity && (
                                <p className="text-xs text-destructive" role="status">
                                    تعداد حضور ثبت‌شده از ظرفیت رزرو بیشتر است؛ پیش از پایان جلسه مغایرت را بررسی کنید.
                                </p>
                            )}
                        </>
                    )}
                </section>
            )}

            {hasDeliveryLines && (
                <section className="mt-4 space-y-3 rounded-xl border bg-muted/20 p-4" aria-label="اقلام تحویل سفارش">
                    <div>
                        <h4 className="text-sm font-semibold">اقلام و مقدار تحویل سفارش</h4>
                        <p className="mt-1 text-xs leading-6 text-muted-foreground">
                            مقدارها بر اساس واحد پایه ثبت می‌شوند. مرجوعی واقعی از ستون مرجوعی فروش خوانده می‌شود؛ این بخش به‌تنهایی موجودی، برگشت فروش یا سند مالی را تغییر نمی‌دهد.
                        </p>
                    </div>
                    {item.collectionSummary && (
                        <div className="space-y-2 rounded-lg border bg-background p-3">
                            <div>
                                <p className="text-sm font-semibold">وضعیت وصول کل سفارش</p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    این ارقام از سند مطالبات مالی سفارش خوانده می‌شوند و به همین توقف یا مقدار تحویل آن منتسب نیستند.
                                </p>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-3">
                                <div>
                                    <p className="text-xs text-muted-foreground">دریافت ثبت‌شده در سند مالی</p>
                                    <p className="mt-1 font-semibold tabular-nums" dir="ltr">
                                        {item.collectionSummary.receivedAmount} {item.collectionSummary.currency}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">مانده سند دریافت</p>
                                    <p className="mt-1 font-semibold tabular-nums" dir="ltr">
                                        {item.collectionSummary.remainingAmount} {item.collectionSummary.currency}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">وضعیت وصول مالی</p>
                                    <p className="mt-1 font-semibold">
                                        {item.collectionSummary.status === 'paid'
                                            ? 'تسویه‌شده'
                                            : item.collectionSummary.status === 'partially_paid'
                                                ? 'دریافت جزئی'
                                                : item.collectionSummary.status === 'open'
                                                    ? 'در انتظار دریافت'
                                                    : item.collectionSummary.status}
                                    </p>
                                    <p className="mt-1 text-[11px] text-muted-foreground">
                                        از مجموع {item.collectionSummary.totalAmount} {item.collectionSummary.currency}
                                    </p>
                                </div>
                            </div>
                        </div>
                    )}
                    {item.canCollectPayment && item.collectionSummary && collectionAccounts.length > 0 && (
                        <form onSubmit={submitCollectionPayment} className="space-y-3 rounded-lg border bg-background p-3">
                            <div>
                                <h5 className="text-sm font-semibold">دریافت واقعی وجه در مقصد</h5>
                                <p className="mt-1 text-xs leading-5 text-muted-foreground">
                                    پرداخت به سند دریافتنی کل سفارش متصل و از مسیر دفترکل مالی ثبت می‌شود؛ این فرم وجه را بین توقف‌ها سرشکن یا موجودی را تغییر نمی‌دهد.
                                </p>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                <div className="space-y-1.5">
                                    <Label>مبلغ دریافتی ({item.collectionSummary.currency})</Label>
                                    <Input
                                        type="number"
                                        min="0.0001"
                                        max={item.collectionSummary.remainingAmount}
                                        step="0.0001"
                                        value={collectionPaymentForm.data.amount}
                                        onChange={(event) => collectionPaymentForm.setData('amount', event.target.value)}
                                        required
                                    />
                                    <InputError message={collectionPaymentForm.errors.amount} />
                                </div>
                                <div className="space-y-1.5">
                                    <Label>حساب دریافت</Label>
                                    <select
                                        className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                        value={collectionPaymentForm.data.financial_account_id}
                                        onChange={(event) => collectionPaymentForm.setData('financial_account_id', event.target.value)}
                                        required
                                    >
                                        <option value="">انتخاب حساب</option>
                                        {collectionAccounts.map((account) => (
                                            <option key={account.id} value={account.id}>{account.name} · {account.currency}</option>
                                        ))}
                                    </select>
                                    <InputError message={collectionPaymentForm.errors.financial_account_id} />
                                </div>
                                <div className="space-y-1.5">
                                    <Label>نرخ تبدیل (در صورت نیاز)</Label>
                                    <Input
                                        type="number"
                                        min="0.0001"
                                        step="0.0001"
                                        value={collectionPaymentForm.data.exchange_rate}
                                        onChange={(event) => collectionPaymentForm.setData('exchange_rate', event.target.value)}
                                    />
                                    <InputError message={collectionPaymentForm.errors.exchange_rate} />
                                </div>
                                <div className="space-y-1.5">
                                    <Label>توضیح دریافت</Label>
                                    <Input
                                        value={collectionPaymentForm.data.note}
                                        onChange={(event) => collectionPaymentForm.setData('note', event.target.value)}
                                        maxLength={255}
                                    />
                                    <InputError message={collectionPaymentForm.errors.note} />
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <p className="text-xs text-muted-foreground">مانده فعلی سفارش: {item.collectionSummary.remainingAmount} {item.collectionSummary.currency}</p>
                                <Button type="submit" disabled={collectionPaymentForm.processing || !collectionPaymentForm.data.financial_account_id || !collectionPaymentForm.data.amount}>
                                    ثبت دریافت و سند مالی
                                </Button>
                            </div>
                            <InputError message={collectionPaymentForm.errors.idempotency_key} />
                        </form>
                    )}
                    {item.canCollectPayment && collectionAccounts.length === 0 && (
                        <p className="rounded-lg border border-dashed p-3 text-xs text-muted-foreground" role="status">
                            برای دریافت در این شعبه، حساب مالی فعال و مجاز تعریف نشده است.
                        </p>
                    )}
                    <div className="space-y-3">
                        {item.deliveryLines!.map((line) => {
                            const current = deliveryLinesForm.data.items.find((entry) => entry.order_item_id === line.orderItemId);
                            const error = deliveryLinesForm.errors.items as string | undefined;

                            return (
                                <div key={line.orderItemId} className="grid gap-3 rounded-lg border bg-background p-3 sm:grid-cols-[minmax(0,1.6fr)_repeat(3,minmax(6rem,1fr))]">
                                    <div className="min-w-0">
                                        <p className="break-words text-sm font-medium">{line.productName}</p>
                                        <p className="mt-1 text-xs text-muted-foreground" dir="ltr">{line.sku}</p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            سفارش: {line.orderedQuantity} {line.baseUnitSymbol || line.baseUnit}
                                            {line.enteredQuantity && line.enteredUnit
                                                ? ' · ثبت اولیه: ' + line.enteredQuantity + ' ' + line.enteredUnit
                                                : ''}
                                        </p>
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        <p>تحویل در توقف‌های دیگر</p>
                                        <p className="mt-1 font-semibold tabular-nums text-foreground">
                                            {line.deliveredElsewhereQuantity}
                                        </p>
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        <p>مرجوعی فروش ثبت‌شده</p>
                                        <p className="mt-1 font-semibold tabular-nums text-foreground">
                                            {line.returnedQuantity}
                                        </p>
                                    </div>
                                    <Field
                                        id={'delivery-line-' + item.id + '-' + line.orderItemId}
                                        label={'تحویل این توقف (' + (line.baseUnitSymbol || line.baseUnit) + ')'}
                                        error={error}
                                    >
                                        <Input
                                            id={'delivery-line-' + item.id + '-' + line.orderItemId}
                                            type="number"
                                            min="0"
                                            max={line.maximumQuantity}
                                            step="0.0001"
                                            dir="ltr"
                                            disabled={!canEditDeliveryLines || deliveryLinesForm.processing}
                                            value={current?.quantity_delivered ?? '0.0000'}
                                            onChange={(event) => updateDeliveryQuantity(line.orderItemId, event.target.value || '0.0000')}
                                        />
                                        <p className="mt-1 text-[11px] text-muted-foreground">
                                            باقی‌مانده سفارش: {line.remainingQuantity}
                                        </p>
                                    </Field>
                                </div>
                            );
                        })}
                    </div>
                    {deliveryLinesForm.errors.revision && <InputError message={deliveryLinesForm.errors.revision} />}
                    {deliveryLinesForm.errors.idempotency_key && <InputError message={deliveryLinesForm.errors.idempotency_key} />}
                    {deliveryLinesForm.errors.items && <InputError message={String(deliveryLinesForm.errors.items)} />}
                    {canEditDeliveryLines && (
                        <div className="flex justify-end border-t pt-3">
                            <Button type="button" size="sm" disabled={deliveryLinesForm.processing} onClick={submitDeliveryLines}>
                                {deliveryLinesForm.processing ? 'در حال ثبت اقلام...' : 'ثبت مقادیر تحویل'}
                            </Button>
                        </div>
                    )}
                    {item.status === 'delivered' && (
                        <p className="text-xs text-muted-foreground">تحویل این توقف نهایی شده و ردیف‌های تحویل فقط برای مشاهده نمایش داده می‌شوند.</p>
                    )}
                </section>
            )}

            {canManage && item.transitions.length > 0 && fields.length > 0 && (
                <div className="mt-4">
                    <Button type="button" size="sm" variant="outline" onClick={openEditForm}>
                        <Pencil className="ml-2 size-4" aria-hidden="true" />
                        ویرایش اطلاعات
                    </Button>
                </div>
            )}

            {showEdit && canManage && item.transitions.length > 0 && (
                <form onSubmit={submitDetails} className="mt-4 space-y-4 rounded-xl border bg-muted/20 p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h4 className="text-sm font-semibold">به‌روزرسانی اطلاعات پرونده</h4>
                        <span className="text-xs text-muted-foreground">نسخه {item.revision}</span>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {editableFields.map((field) => {
                            const id = 'workflow-edit-' + item.id + '-' + field.key;
                            const value = editForm.data.details[field.key] ?? '';
                            const error = editForm.errors[('details.' + field.key) as keyof typeof editForm.errors] as string | undefined;

                            return (
                                <Field key={field.key} id={id} label={field.label} required={field.required} error={error}>
                                    {field.type === 'textarea' ? (
                                        <textarea
                                            id={id}
                                            value={value}
                                            onChange={(event) => updateEditableDetail(field.key, event.target.value)}
                                            required={field.required}
                                            maxLength={1500}
                                            rows={3}
                                            className="min-h-24 w-full rounded-md border bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        />
                                    ) : field.type === 'select' ? (
                                        <select
                                            id={id}
                                            value={value}
                                            onChange={(event) => updateEditableDetail(field.key, event.target.value)}
                                            required={field.required}
                                            className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                        >
                                            <option value="">انتخاب کنید</option>
                                            {(field.options ?? []).map((option) => (
                                                <option key={option.value} value={option.value}>{option.label}</option>
                                            ))}
                                        </select>
                                    ) : (
                                        <Input
                                            id={id}
                                            type={field.type}
                                            value={value}
                                            onChange={(event) => updateEditableDetail(field.key, event.target.value)}
                                            required={field.required}
                                            dir={field.type === 'number' ? 'ltr' : undefined}
                                        />
                                    )}
                                </Field>
                            );
                        })}
                    </div>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {Object.entries(editForm.errors).filter(([key]) => key.startsWith('details.')).map(([key, message]) => (
                            <InputError key={key} message={message} />
                        ))}
                        {editForm.errors.details && <InputError message={editForm.errors.details} />}
                        {editForm.errors.revision && <InputError message={editForm.errors.revision} />}
                        {editForm.errors.idempotency_key && <InputError message={editForm.errors.idempotency_key} />}
                    </div>
                    <div className="flex flex-wrap justify-end gap-2 border-t pt-4">
                        <Button type="button" size="sm" variant="outline" disabled={editForm.processing} onClick={() => setShowEdit(false)}>
                            انصراف
                        </Button>
                        <Button type="submit" size="sm" disabled={editForm.processing}>
                            {editForm.processing ? 'در حال ذخیره...' : 'ذخیره تغییرات'}
                        </Button>
                    </div>
                </form>
            )}

            {item.transitions.length > 0 && canManage && (
                <div className="mt-4 space-y-3 border-t pt-4">
                    {privacyMode !== 'administrative_only' && (
                        <Field id={'workflow-reason-' + item.id} label="یادداشت تغییر وضعیت (اختیاری)">
                            <Input
                                id={'workflow-reason-' + item.id}
                                value={reason}
                                onChange={(event) => setReason(event.target.value)}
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
                    {transitionError !== '' && <p className="text-sm text-destructive" role="alert">{transitionError}</p>}
                </div>
            )}
        </article>
    );
}

function AutoServiceCapacityPanel({
    branchBase,
    resources,
    canManageOperations,
}: {
    branchBase: string;
    resources: AutoServiceResource[];
    canManageOperations: boolean;
}) {
    const [showCreate, setShowCreate] = useState(false);
    const [calendarResourceId, setCalendarResourceId] = useState<number | null>(null);
    const createForm = useForm({ resource_type: 'service_bay', code: '', name: '', capacity_units: '1' });
    const calendarForm = useForm<AutoServiceCalendarForm>({
        days: Array.from({ length: 7 }, (_, index) => ({
            weekday: index + 1,
            is_working_day: false,
            capacity_minutes: '0',
            shift_windows: [],
        })),
    });
    const weekdayLabels = ['دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه', 'یکشنبه'];

    function startCalendar(resource: AutoServiceResource) {
        const saved = new Map(resource.weeklySchedule.map((day) => [day.weekday, day]));
        calendarForm.setData({
            days: Array.from({ length: 7 }, (_, index) => {
                const weekday = index + 1;
                const current = saved.get(weekday);
                return {
                    weekday,
                    is_working_day: current?.is_working_day ?? false,
                    capacity_minutes: String(current?.capacity_minutes ?? 0),
                    shift_windows: current?.shift_windows ?? [],
                };
            }),
        });
        calendarForm.clearErrors();
        setCalendarResourceId(resource.id);
    }

    function updateDay(index: number, patch: Partial<AutoServiceCalendarDayForm>) {
        calendarForm.setData('days', calendarForm.data.days.map((day, dayIndex) => (
            dayIndex === index ? { ...day, ...patch } : day
        )));
    }

    function submitCreate(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        createForm.post(branchBase + '/auto-service/resources', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
                setShowCreate(false);
            },
        });
    }

    function submitCalendar(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (calendarResourceId === null) return;
        calendarForm.put(branchBase + '/auto-service/resources/' + calendarResourceId + '/calendar', {
            preserveScroll: true,
            onSuccess: () => setCalendarResourceId(null),
        });
    }

    if (!canManageOperations && resources.length === 0) return null;

    return (
        <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="font-semibold">ظرفیت کارگاه و تقویم شیفت</h2>
                    <p className="mt-1 max-w-3xl text-xs leading-6 text-muted-foreground">
                        باکس سرویس و تکنسین را برای همین شعبه تعریف کنید. رزرو فقط در تقویم صریح منبع انجام می‌شود.
                    </p>
                </div>
                {canManageOperations && (
                    <Button type="button" size="sm" variant="outline" onClick={() => setShowCreate((value) => !value)}>
                        <Plus className="ml-2 size-4" aria-hidden="true" />
                        {showCreate ? 'بستن فرم منبع' : 'افزودن منبع ظرفیت'}
                    </Button>
                )}
            </div>

            {showCreate && canManageOperations && (
                <form onSubmit={submitCreate} className="grid gap-3 rounded-xl border bg-muted/20 p-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Field id="auto-resource-type" label="نوع منبع" required error={createForm.errors.resource_type}>
                        <select id="auto-resource-type" className="h-10 w-full rounded-md border bg-background px-3 text-sm" value={createForm.data.resource_type} onChange={(event) => createForm.setData('resource_type', event.target.value)}>
                            <option value="service_bay">باکس سرویس</option>
                            <option value="technician">تکنسین</option>
                        </select>
                    </Field>
                    <Field id="auto-resource-code" label="کد منبع" required error={createForm.errors.code}>
                        <Input id="auto-resource-code" value={createForm.data.code} onChange={(event) => createForm.setData('code', event.target.value.toUpperCase())} maxLength={64} dir="ltr" required />
                    </Field>
                    <Field id="auto-resource-name" label="نام نمایشی" required error={createForm.errors.name}>
                        <Input id="auto-resource-name" value={createForm.data.name} onChange={(event) => createForm.setData('name', event.target.value)} maxLength={120} required />
                    </Field>
                    <Field id="auto-resource-capacity" label="ظرفیت هم‌زمان" required error={createForm.errors.capacity_units}>
                        <Input id="auto-resource-capacity" type="number" min="1" max="20" step="1" value={createForm.data.capacity_units} onChange={(event) => createForm.setData('capacity_units', event.target.value)} required />
                    </Field>
                    <div className="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 lg:col-span-4">
                        <p className="text-xs text-muted-foreground">منبع جدید تا زمان ثبت تقویم هفتگی قابل رزرو نیست.</p>
                        <Button type="submit" size="sm" disabled={createForm.processing}>ثبت منبع</Button>
                    </div>
                </form>
            )}

            {resources.length === 0 ? (
                <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                    هنوز منبعی برای این شعبه ثبت نشده است؛ سازگاری با برنامه‌ریزی قدیمی حفظ می‌شود.
                </p>
            ) : (
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    {resources.map((resource) => (
                        <article key={resource.id} className="space-y-3 rounded-xl border p-3">
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="font-medium">{resource.name}</p>
                                    <p className="mt-1 text-xs text-muted-foreground" dir="ltr">
                                        {resource.code} · {resource.resourceType === 'service_bay' ? 'باکس سرویس' : 'تکنسین'}
                                    </p>
                                </div>
                                <Badge variant={resource.calendarConfigured ? 'default' : 'outline'}>
                                    {resource.calendarConfigured ? 'تقویم تنظیم‌شده' : 'بدون تقویم'}
                                </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">ظرفیت هم‌زمان: {resource.capacityUnits}</p>
                            {canManageOperations && (
                                <Button type="button" size="sm" variant="outline" className="w-full" onClick={() => startCalendar(resource)}>
                                    تنظیم تقویم هفتگی
                                </Button>
                            )}
                        </article>
                    ))}
                </div>
            )}

            {calendarResourceId !== null && canManageOperations && (
                <form onSubmit={submitCalendar} className="space-y-4 rounded-xl border bg-muted/10 p-3 sm:p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h3 className="font-semibold">تقویم شیفت: {resources.find((resource) => resource.id === calendarResourceId)?.name}</h3>
                        <Button type="button" size="sm" variant="ghost" onClick={() => setCalendarResourceId(null)}>بستن</Button>
                    </div>
                    <p className="text-xs leading-6 text-muted-foreground">
                        هر روز کاری می‌تواند تا چهار بازهٔ غیرهم‌پوشان داشته باشد. رزروهای آینده بیرون از ساعات جدید یا بالاتر از ظرفیت روزانه باشند، ذخیرهٔ تقویم رد می‌شود.
                    </p>
                    <div className="space-y-3">
                        {calendarForm.data.days.map((day, index) => (
                            <div key={day.weekday} className="space-y-3 rounded-lg border bg-background p-3">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <label className="inline-flex items-center gap-2 text-sm font-medium">
                                        <input
                                            type="checkbox"
                                            className="size-4 rounded border"
                                            checked={day.is_working_day}
                                            onChange={(event) => updateDay(index, {
                                                is_working_day: event.target.checked,
                                                capacity_minutes: event.target.checked ? (day.capacity_minutes === '0' ? '480' : day.capacity_minutes) : '0',
                                                shift_windows: event.target.checked ? day.shift_windows : [],
                                            })}
                                        />
                                        {weekdayLabels[index]}
                                    </label>
                                    <div className="flex items-center gap-2">
                                        <Label htmlFor={'auto-day-capacity-' + day.weekday}>ظرفیت روز (دقیقه)</Label>
                                        <Input id={'auto-day-capacity-' + day.weekday} className="w-24" type="number" min="0" max="1440" step="1" disabled={!day.is_working_day} value={day.capacity_minutes} onChange={(event) => updateDay(index, { capacity_minutes: event.target.value })} />
                                    </div>
                                </div>
                                {day.is_working_day && (
                                    <div className="space-y-2">
                                        {day.shift_windows.map((window, windowIndex) => (
                                            <div key={windowIndex} className="grid items-end gap-2 sm:grid-cols-[1fr_1fr_auto]">
                                                <Field id={'auto-day-' + day.weekday + '-start-' + windowIndex} label="شروع شیفت">
                                                    <Input id={'auto-day-' + day.weekday + '-start-' + windowIndex} type="time" value={window.start_time} onChange={(event) => updateDay(index, {
                                                        shift_windows: day.shift_windows.map((current, position) => position === windowIndex ? { ...current, start_time: event.target.value } : current),
                                                    })} />
                                                </Field>
                                                <Field id={'auto-day-' + day.weekday + '-end-' + windowIndex} label="پایان شیفت">
                                                    <Input id={'auto-day-' + day.weekday + '-end-' + windowIndex} type="time" value={window.end_time} onChange={(event) => updateDay(index, {
                                                        shift_windows: day.shift_windows.map((current, position) => position === windowIndex ? { ...current, end_time: event.target.value } : current),
                                                    })} />
                                                </Field>
                                                <Button type="button" size="sm" variant="ghost" disabled={day.shift_windows.length <= 1} onClick={() => updateDay(index, {
                                                    shift_windows: day.shift_windows.filter((_, position) => position !== windowIndex),
                                                })}>حذف بازه</Button>
                                            </div>
                                        ))}
                                        <Button type="button" size="sm" variant="outline" disabled={day.shift_windows.length >= 4} onClick={() => updateDay(index, {
                                            shift_windows: [...day.shift_windows, { start_time: '13:00', end_time: '17:00' }],
                                        })}>
                                            <Plus className="ml-1 size-3" aria-hidden="true" />
                                            افزودن بازه شیفت
                                        </Button>
                                        {day.shift_windows.length === 0 && (
                                            <p className="text-xs text-amber-700 dark:text-amber-300">برای روز کاری دست‌کم یک بازه شیفت اضافه کنید.</p>
                                        )}
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                    <InputError message={calendarForm.errors.days as string | undefined} />
                    <div className="flex flex-wrap justify-end gap-2 border-t pt-3">
                        <Button type="button" size="sm" variant="outline" onClick={() => setCalendarResourceId(null)}>انصراف</Button>
                        <Button type="submit" size="sm" disabled={calendarForm.processing}>ذخیره تقویم</Button>
                    </div>
                </form>
            )}
        </section>
    );
}

export default function IndustryWorkflowsIndex({
    workspace,
    branch,
    collectionAccounts,
    autoServiceResources,
    canManageOperations,
    definition,
    items,
    events,
    filters,
    pagination,
    canManage,
}: Props) {
    const firstRecordType = definition.recordTypes[0];
    const [searchValue, setSearchValue] = useState(filters.q);
    const [recordTypeFilter, setRecordTypeFilter] = useState(filters.record_type);
    const [statusFilter, setStatusFilter] = useState(filters.status);
    const [showForm, setShowForm] = useState(false);

    useEffect(() => {
        setSearchValue(filters.q);
        setRecordTypeFilter(filters.record_type);
        setStatusFilter(filters.status);
    }, [filters.q, filters.record_type, filters.status]);
    const [recordType, setRecordType] = useState(firstRecordType?.key ?? '');
    const selectedRecordType = useMemo(
        () => definition.recordTypes.find((option) => option.key === recordType) ?? firstRecordType,
        [definition.recordTypes, firstRecordType, recordType],
    );
    const isSportsAttendanceEntry = definition.key === 'sports_facility' && selectedRecordType?.key === 'attendance_entry';
    const isAutoServicePartRequest = definition.key === 'auto_service' && selectedRecordType?.key === 'part_request';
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
        idempotency_key: makeIdempotencyKey('industry-workflow.' + definition.key),
    });
    const branchBase = '/workspaces/' + workspace.id + '/branches/' + branch.id + '/industry-workflows';

    function chooseRecordType(value: string) {
        setRecordType(value);
        form.setData('record_type', value);
        form.setData('details', {});
        if (
            (definition.key === 'sports_facility' && value === 'attendance_entry')
            || (definition.key === 'auto_service' && value === 'part_request')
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
                    idempotency_key: makeIdempotencyKey('industry-workflow.' + definition.key),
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
                        <p className="text-xs font-medium text-muted-foreground">Lenya · {definition.workflowTitle}</p>
                        <h1 className="text-2xl font-bold">{definition.title}</h1>
                        <p className="text-sm leading-7 text-muted-foreground">{definition.description}</p>
                        <p className="text-xs text-muted-foreground">{workspace.name} · {branch.name}</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={branchBase + '/reports'}>
                                <ClipboardList className="ml-2 size-4" aria-hidden="true" />
                                گزارش عملیاتی
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href="/dashboard">
                                <ArrowRight className="ml-2 size-4" aria-hidden="true" />
                                بازگشت به داشبورد
                            </Link>
                        </Button>
                    </div>
                </header>

                {definition.key === 'auto_service' && (
                    <AutoServiceCapacityPanel
                        branchBase={branchBase}
                        resources={autoServiceResources}
                        canManageOperations={canManageOperations}
                    />
                )}

                {!canManage && (
                    <div className="rounded-xl border bg-muted/40 p-4 text-sm leading-6 text-muted-foreground" role="status">
                        دسترسی شما فقط برای مشاهده این گردش‌کار است. برای ثبت یا تغییر پرونده با مدیر فضای کاری تماس بگیرید.
                    </div>
                )}

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-2xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">کل پرونده‌ها</p>
                        <p className="mt-2 text-2xl font-bold tabular-nums">{definition.total}</p>
                    </div>
                    {Object.entries(definition.statuses).slice(0, 3).map(([status, count]) => (
                        <div key={status} className="rounded-2xl border bg-card p-4">
                            <p className="text-xs text-muted-foreground">{definition.statusLabels[status] ?? status.replaceAll('_', ' ')}</p>
                            <p className="mt-2 text-2xl font-bold tabular-nums">{count}</p>
                        </div>
                    ))}
                </section>

                <section className="rounded-2xl border bg-card p-4 sm:p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <span className="flex size-10 items-center justify-center rounded-xl border bg-muted/40">
                                <ClipboardList className="size-5" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="font-semibold">پرونده‌های {definition.title}</h2>
                                <p className="text-xs text-muted-foreground">
                                    {pagination.total} پرونده در نتیجه فیلترها؛ شاخص‌ها بر اساس کل شعبه محاسبه می‌شوند.
                                </p>
                            </div>
                        </div>
                        {canManage && (
                            <Button type="button" onClick={() => setShowForm((value) => !value)}>
                                <Plus className="ml-2 size-4" aria-hidden="true" />
                                {showForm ? 'بستن فرم' : 'ثبت پرونده'}
                            </Button>
                        )}
                    </div>

                    <form onSubmit={applyFilters} className="mt-5 grid gap-3 rounded-xl border bg-muted/20 p-3 sm:grid-cols-2 lg:grid-cols-[minmax(12rem,2fr)_minmax(10rem,1fr)_minmax(10rem,1fr)_auto]">
                        <Field id="workflow-search" label="جست‌وجو در عنوان یا شناسه پرونده">
                            <Input
                                id="workflow-search"
                                value={searchValue}
                                onChange={(event) => setSearchValue(event.target.value)}
                                maxLength={100}
                                placeholder="عنوان یا شناسه پرونده"
                            />
                        </Field>
                        <Field id="workflow-filter-record-type" label="نوع پرونده">
                            <select
                                id="workflow-filter-record-type"
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={recordTypeFilter}
                                onChange={(event) => setRecordTypeFilter(event.target.value)}
                            >
                                <option value="">همه انواع</option>
                                {definition.recordTypes.map((option) => (
                                    <option key={option.key} value={option.key}>{option.label}</option>
                                ))}
                            </select>
                        </Field>
                        <Field id="workflow-filter-status" label="وضعیت">
                            <select
                                id="workflow-filter-status"
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={statusFilter}
                                onChange={(event) => setStatusFilter(event.target.value)}
                            >
                                <option value="">همه وضعیت‌ها</option>
                                {Object.entries(definition.statusLabels).map(([key, label]) => (
                                    <option key={key} value={key}>{label}</option>
                                ))}
                            </select>
                        </Field>
                        <div className="flex items-end gap-2">
                            <Button type="submit" className="flex-1">اعمال فیلتر</Button>
                            <Button type="button" variant="outline" onClick={clearFilters}>پاک‌کردن</Button>
                        </div>
                    </form>

                    {showForm && canManage && selectedRecordType && (
                        <form onSubmit={submit} className="mt-5 space-y-4 rounded-xl border bg-muted/20 p-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field id="workflow-record-type" label="نوع پرونده" required error={form.errors.record_type}>
                                    <select
                                        id="workflow-record-type"
                                        className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                        value={recordType}
                                        onChange={(event) => chooseRecordType(event.target.value)}
                                    >
                                        {definition.recordTypes.map((option) => (
                                            <option key={option.key} value={option.key}>{option.label}</option>
                                        ))}
                                    </select>
                                </Field>
                                {definition.privacyMode === 'administrative_only' ? (
                                    <div className="rounded-lg border border-dashed bg-muted/30 p-3 text-sm leading-6 text-muted-foreground" role="note">
                                        عنوان این نوبت به‌صورت خودکار «نوبت اداری» ثبت می‌شود. نام، شماره تماس، تشخیص و یادداشت بالینی را در این گردش‌کار وارد نکنید.
                                    </div>
                                ) : isSportsAttendanceEntry ? (
                                    <div className="rounded-lg border border-dashed bg-muted/30 p-3 text-sm leading-6 text-muted-foreground" role="note">
                                        عنوان حضور به‌صورت خودکار ثبت می‌شود. برای حفظ حریم خصوصی، فقط شناسه عضویت، مرجع رزرو، تاریخ و وضعیت حضور را وارد کنید؛ نام یا شماره تماس ثبت نمی‌شود.
                                    </div>
                                ) : isAutoServicePartRequest ? (
                                    <div className="rounded-lg border border-dashed bg-muted/30 p-3 text-sm leading-6 text-muted-foreground" role="note">
                                        عنوان درخواست قطعه به‌صورت خودکار ثبت می‌شود. این رکورد فقط درخواست عملیاتی است و به‌تنهایی رزرو، خرید، خروج موجودی یا ثبت مالی ایجاد نمی‌کند.
                                    </div>
                                ) : (
                                    <Field id="workflow-title" label="عنوان پرونده" required error={form.errors.title}>
                                        <Input
                                            id="workflow-title"
                                            value={form.data.title}
                                            onChange={(event) => form.setData('title', event.target.value)}
                                            maxLength={180}
                                            required
                                        />
                                    </Field>
                                )}
                                {definition.privacyMode !== 'administrative_only' && !isSportsAttendanceEntry && !isAutoServicePartRequest && (
                                    <>
                                        <Field id="workflow-contact-name" label="نام مخاطب" error={form.errors.contact_name}>
                                            <Input id="workflow-contact-name" value={form.data.contact_name} onChange={(event) => form.setData('contact_name', event.target.value)} maxLength={180} />
                                        </Field>
                                        <Field id="workflow-contact-phone" label="تلفن مخاطب" error={form.errors.contact_phone}>
                                            <Input id="workflow-contact-phone" value={form.data.contact_phone} onChange={(event) => form.setData('contact_phone', event.target.value)} maxLength={40} dir="ltr" />
                                        </Field>
                                    </>
                                )}
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {selectedRecordType.fields.map((field) => {
                                    const id = 'workflow-detail-' + field.key;
                                    const value = form.data.details[field.key] ?? '';
                                    const error = form.errors[('details.' + field.key) as keyof typeof form.errors] as string | undefined;

                                    return (
                                        <Field key={field.key} id={id} label={field.label} required={field.required} error={error}>
                                            {field.type === 'textarea' ? (
                                                <textarea
                                                    id={id}
                                                    value={value}
                                                    onChange={(event) => updateDetail(field.key, event.target.value)}
                                                    required={field.required}
                                                    maxLength={1500}
                                                    rows={3}
                                                    className="min-h-24 w-full rounded-md border bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                />
                                            ) : field.type === 'select' ? (
                                                <select
                                                    id={id}
                                                    value={value}
                                                    onChange={(event) => updateDetail(field.key, event.target.value)}
                                                    required={field.required}
                                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                                >
                                                    <option value="">انتخاب کنید</option>
                                                    {(field.options ?? []).map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                                                </select>
                                            ) : (
                                                <Input
                                                    id={id}
                                                    type={field.type}
                                                    value={value}
                                                    onChange={(event) => updateDetail(field.key, event.target.value)}
                                                    required={field.required}
                                                    dir={field.type === 'number' ? 'ltr' : undefined}
                                                />
                                            )}
                                        </Field>
                                    );
                                })}
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                                <p className="text-xs text-muted-foreground">پس از ثبت، سابقه تغییرات و نسخه پرونده ذخیره می‌شود.</p>
                                <div className="flex gap-2">
                                    <Button type="button" variant="outline" disabled={form.processing} onClick={() => setShowForm(false)}>انصراف</Button>
                                    <Button type="submit" disabled={form.processing || !canManage}>
                                        <Plus className="ml-2 size-4" aria-hidden="true" />
                                        {form.processing ? 'در حال ثبت...' : 'ثبت پرونده'}
                                    </Button>
                                </div>
                            </div>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {Object.entries(form.errors).filter(([key]) => key.startsWith('details.')).map(([key, message]) => (
                                    <InputError key={key} message={message} />
                                ))}
                            </div>
                        </form>
                    )}

                    <div className="mt-5 grid gap-3">
                        {items.length > 0 ? items.map((item) => (
                            <ItemCard
                                key={item.id}
                                item={item}
                                branchBase={branchBase}
                                canManage={canManage}
                                privacyMode={definition.privacyMode}
                                fields={definition.recordTypes.find((option) => option.key === item.recordType)?.fields ?? []}
                                collectionAccounts={collectionAccounts}
                            />
                        )) : (
                            <div className="rounded-xl border border-dashed p-8 text-center">
                                <Workflow className="mx-auto size-8 text-muted-foreground" aria-hidden="true" />
                                <h3 className="mt-3 font-semibold">هنوز پرونده‌ای ثبت نشده است</h3>
                                <p className="mt-1 text-sm text-muted-foreground">با ثبت اولین پرونده، گردش‌کار این شغل در همین صفحه قابل پیگیری می‌شود.</p>
                            </div>
                        )}
                    </div>

                    <div className="mt-5 flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                        <p className="text-xs text-muted-foreground">
                            نمایش {pagination.from} تا {pagination.to} از {pagination.total}
                        </p>
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={pagination.currentPage <= 1}
                                onClick={() => visitPage(pagination.currentPage - 1)}
                            >
                                قبلی
                            </Button>
                            <span className="text-xs tabular-nums text-muted-foreground">
                                صفحه {pagination.currentPage} از {pagination.lastPage}
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={pagination.currentPage >= pagination.lastPage}
                                onClick={() => visitPage(pagination.currentPage + 1)}
                            >
                                بعدی
                            </Button>
                        </div>
                    </div>
                </section>

                <section className="rounded-2xl border bg-card p-4 sm:p-5">
                    <div className="flex items-center gap-2">
                        <RefreshCw className="size-4 text-muted-foreground" aria-hidden="true" />
                        <h2 className="font-semibold">آخرین رویدادها</h2>
                    </div>
                    {events.length > 0 ? (
                        <ol className="mt-4 divide-y">
                            {events.map((event) => (
                                <li key={event.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                    <div>
                                        <p className="font-medium">
                                            {event.eventType === 'created'
                                                ? 'پرونده ثبت شد'
                                                : event.eventType === 'delivery_lines_updated'
                                                ? 'اقلام تحویل ثبت یا اصلاح شد'
                                                : event.eventType === 'details_updated'
                                                    ? 'اطلاعات پرونده به‌روزرسانی شد'
                                                    : event.eventType === 'payment_collected'
                                                        ? 'دریافت وجه در محل ثبت شد'
                                                        : 'وضعیت پرونده تغییر کرد'}
                                            {' · '}
                                            <span className="text-muted-foreground">{event.actor}</span>
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {event.eventType === 'details_updated' || event.eventType === 'delivery_lines_updated'
                                                ? 'موارد ثبت‌شده: ' + (event.changedFields ?? []).join('، ')
                                                : (event.fromStatusLabel ? event.fromStatusLabel + ' ← ' : '') + event.toStatusLabel}
                                            {' · '}{event.itemTitle ?? 'پرونده'} · نسخه {event.revision}
                                        </p>
                                    </div>
                                    <time className="text-xs text-muted-foreground" dir="ltr">{event.createdAt ?? '—'}</time>
                                </li>
                            ))}
                        </ol>
                    ) : (
                        <p className="mt-3 text-sm text-muted-foreground">رویدادی برای نمایش وجود ندارد.</p>
                    )}
                </section>
            </main>
        </>
    );
}
