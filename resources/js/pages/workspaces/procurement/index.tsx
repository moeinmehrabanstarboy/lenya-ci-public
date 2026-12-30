import { Head, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import {
    CalendarDays,
    ClipboardCheck,
    FileClock,
    FilePlus2,
    GitBranch,
    Package,
    Plus,
    Send,
    ShieldCheck,
    ShoppingCart,
    Trash2,
    Truck,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import InputError from '@/components/input-error';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatCurrencyAmount } from '@/lib/finance';
import { normalizeLocale, translate } from '@/lib/locale';

type Option = { id: number; name: string };
type ProductOption = Option & {
    sku: string | null;
    unit_id: number;
    unit_name: string;
};
type BudgetOption = Option & {
    currency: string;
    starts_on: string;
    ends_on: string;
    branch_id: number | null;
};
type ApprovalRole = { role: string; name: string };
type PermissionSet = {
    canRequest: boolean;
    canApprove: boolean;
    canEvaluate: boolean;
    canManage: boolean;
    canConvert: boolean;
    canManagePolicy: boolean;
};
type RequestItem = {
    productId: number;
    productName: string;
    sku: string | null;
    unitId: number;
    quantity: string;
    estimatedUnitPrice: string;
    stockOnHand: string;
    stockReserved: string;
    stockCheckedAt: string | null;
    notes: string | null;
};
type ApprovalStep = {
    round: number;
    sequence: number;
    role: string;
    status: 'pending' | 'approved' | 'rejected' | 'returned';
    decidedBy: number | null;
    reason: string | null;
};
type QuoteItem = {
    productId: number;
    productName: string;
    sku: string | null;
    unitId: number;
    unitName: string;
    quantity: string;
    unitPrice: string;
    lineTotal: string;
};
type SupplierQuote = {
    id: number;
    supplierName: string;
    reference: string;
    currency: string;
    validUntil: string;
    deliveryLeadDays: number | null;
    totalAmount: string;
    priceScore: string | null;
    qualityScore: string | null;
    deliveryScore: string | null;
    status: string;
    evaluationNotes: string | null;
    awardReason: string | null;
    items: QuoteItem[];
};
type RequestEvent = {
    type: string;
    fromStatus: string | null;
    toStatus: string | null;
    payload: Record<string, unknown>;
    createdAt: string;
    actorName: string;
};
type BudgetCommitment = {
    amount: string;
    currency: string;
    status: 'held' | 'ordered' | 'released' | 'reconciled';
    purchaseOrderId: number | null;
    releaseReason: string | null;
    releasedAt: string | null;
    reconciledAmount: string;
    reconciliationVariance: string;
    reconciledAt: string | null;
    reconciledBy: number | null;
    reconciliationReason: string | null;
};
type ProcurementRequest = {
    id: number;
    number: string;
    status: string;
    requiredBy: string;
    currency: string;
    department: string | null;
    purpose: string;
    justification: string;
    estimatedTotal: string;
    revision: number;
    approvalRound: number;
    selectedQuoteId: number | null;
    requesterId: number;
    requesterName: string;
    warehouseId: number;
    warehouseName: string;
    branchName: string | null;
    budgetId: number | null;
    budgetName: string | null;
    budgetCommitment: BudgetCommitment | null;
    purchaseOrderId: number | null;
    isMine: boolean;
    items: RequestItem[];
    approvalSteps: ApprovalStep[];
    quotes: SupplierQuote[];
    events: RequestEvent[];
};
type Props = {
    workspace: { id: number; name: string; currency: string };
    requests: ProcurementRequest[];
    warehouses: Array<Option & { branch_id: number | null }>;
    products: ProductOption[];
    suppliers: Option[];
    budgets: BudgetOption[];
    policy: {
        version: number;
        approvalSteps: string[];
        requireBudget: boolean;
    } | null;
    approvalRoles: ApprovalRole[];
    permissions: PermissionSet;
    currentUserId: number;
    currentRole: string;
};

type RequestLineForm = {
    product_id: string;
    unit_id: string;
    quantity: string;
    estimated_unit_price: string;
    notes: string;
};
type RequestFormData = {
    revision?: number;
    warehouse_id: string;
    budget_id: string;
    required_by: string;
    department: string;
    purpose: string;
    justification: string;
    idempotency_key: string;
    items: RequestLineForm[];
};
type QuoteLineForm = {
    product_id: string;
    unit_id: string;
    quantity: string;
    unit_price: string;
};
type QuoteFormData = {
    supplier_party_id: string;
    quote_reference: string;
    currency: string;
    valid_until: string;
    delivery_lead_days: string;
    price_score: string;
    quality_score: string;
    delivery_score: string;
    evaluation_notes: string;
    items: QuoteLineForm[];
};

const statusLabels: Record<string, string> = {
    draft: 'پیش‌نویس',
    submitted: 'ارسال‌شده',
    awaiting_approval: 'در انتظار تأیید',
    approved: 'تأییدشده',
    sourcing: 'دریافت پیشنهاد',
    awarded: 'تأمین‌کننده منتخب',
    converted: 'تبدیل به سفارش',
    rejected: 'ردشده',
    returned: 'نیازمند اصلاح',
    cancelled: 'لغوشده',
};
const eventLabels: Record<string, string> = {
    created: 'ثبت پیش‌نویس',
    revised: 'اصلاح درخواست',
    stock_snapshot_refreshed: 'به‌روزرسانی تصویر موجودی پیش از ارسال',
    submitted: 'ارسال برای تأیید',
    approval_approved: 'تأیید مرحله',
    approval_rejected: 'رد درخواست',
    approval_returned: 'بازگشت برای اصلاح',
    sourcing_started: 'آغاز دریافت پیشنهاد',
    quote_submitted: 'ثبت پیشنهاد تأمین‌کننده',
    quote_awarded: 'انتخاب تأمین‌کننده',
    purchase_order_created: 'ایجاد سفارش خرید',
    cancelled: 'لغو درخواست',
    budget_commitment_held: 'رزرو تعهد بودجه',
    budget_commitment_adjusted: 'اصلاح مبلغ تعهد',
    budget_commitment_reheld: 'فعال‌سازی دوباره تعهد',
    budget_commitment_released: 'آزادسازی تعهد بودجه',
    budget_commitment_reconciled: 'تطبیق تعهد با اسناد مالی ثبت‌شده',
};
const commitmentStatusLabels: Record<string, string> = {
    held: 'تعهد نگه‌داشته‌شده',
    ordered: 'متصل به سفارش خرید',
    released: 'تعهد آزادشده',
    reconciled: 'تطبیق‌شده با سند مالی',
};
const quoteStatusLabels: Record<string, string> = {
    submitted: 'دریافت‌شده',
    awarded: 'منتخب',
    not_selected: 'انتخاب‌نشده',
};

function statusVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (['approved', 'awarded', 'converted'].includes(status)) return 'default';
    if (['rejected', 'cancelled'].includes(status)) return 'destructive';
    if (['awaiting_approval', 'sourcing', 'returned'].includes(status))
        return 'secondary';
    return 'outline';
}

function StatusBadge({ status }: { status: string }) {
    return (
        <Badge variant={statusVariant(status)}>
            {statusLabels[status] ?? status}
        </Badge>
    );
}

function FieldError({ message }: { message?: string }) {
    return <InputError message={message} />;
}

function SectionHint({ children }: { children: ReactNode }) {
    return (
        <p className="text-xs leading-5 text-muted-foreground">{children}</p>
    );
}

function RequestCard({
    request,
    workspaceId,
    warehouses,
    products,
    suppliers,
    budgets,
    permissions,
    currentRole,
    currentUserId,
}: {
    request: ProcurementRequest;
    workspaceId: number;
    warehouses: Props['warehouses'];
    products: ProductOption[];
    suppliers: Option[];
    budgets: BudgetOption[];
    permissions: PermissionSet;
    currentRole: string;
    currentUserId: number;
}) {
    const base = '/workspaces/' + workspaceId + '/operations/procurement';
    const editable =
        ['draft', 'returned'].includes(request.status) &&
        (request.isMine || permissions.canManage);
    const approvableStep = request.approvalSteps.find(
        (step) =>
            step.round === request.approvalRound && step.status === 'pending',
    );
    const canDecide =
        permissions.canApprove &&
        !request.isMine &&
        request.requesterId !== currentUserId &&
        request.status === 'awaiting_approval' &&
        approvableStep?.role === currentRole;
    const canQuote =
        permissions.canEvaluate &&
        ['approved', 'sourcing'].includes(request.status);
    const submittedQuotes = request.quotes.filter(
        (quote) => quote.status === 'submitted',
    );
    const canCancel =
        (request.isMine || permissions.canManage) &&
        !['converted', 'cancelled', 'rejected'].includes(request.status);

    const updateForm = useForm<RequestFormData>({
        revision: request.revision,
        warehouse_id: String(request.warehouseId),
        budget_id: request.budgetId ? String(request.budgetId) : '',
        required_by: request.requiredBy,
        department: request.department ?? '',
        purpose: request.purpose,
        justification: request.justification,
        idempotency_key: '',
        items: request.items.map((item) => ({
            product_id: String(item.productId),
            unit_id: String(item.unitId),
            quantity: item.quantity,
            estimated_unit_price: item.estimatedUnitPrice,
            notes: item.notes ?? '',
        })),
    });
    const [updateOpen, setUpdateOpen] = useState(false);
    const [actionsOpen, setActionsOpen] = useState(false);
    const decisionForm = useForm({ decision: 'approve', reason: '' });
    const cancelForm = useForm({ reason: '' });
    const submitForm = useForm({});
    const convertForm = useForm({});
    const quoteForm = useForm<QuoteFormData>({
        supplier_party_id: '',
        quote_reference: '',
        currency: request.currency,
        valid_until: new Date().toISOString().slice(0, 10),
        delivery_lead_days: '',
        price_score: '',
        quality_score: '',
        delivery_score: '',
        evaluation_notes: '',
        items: request.items.map((item) => ({
            product_id: String(item.productId),
            unit_id: String(item.unitId),
            quantity: item.quantity,
            unit_price: item.estimatedUnitPrice,
        })),
    });
    const awardForm = useForm({ quote_id: '', reason: '' });

    function submitUpdate(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        updateForm.patch(base + '/requests/' + request.id, {
            preserveScroll: true,
            onSuccess: () => {
                updateForm.setData(
                    'revision',
                    (updateForm.data.revision ?? request.revision) + 1,
                );
                setUpdateOpen(false);
            },
        });
    }
    function submitDecision(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        decisionForm.post(base + '/requests/' + request.id + '/decision', {
            preserveScroll: true,
            onSuccess: () => decisionForm.reset('reason'),
        });
    }
    function submitQuote(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        quoteForm.post(base + '/requests/' + request.id + '/quotes', {
            preserveScroll: true,
            onSuccess: () =>
                quoteForm.reset(
                    'quote_reference',
                    'delivery_lead_days',
                    'price_score',
                    'quality_score',
                    'delivery_score',
                    'evaluation_notes',
                ),
        });
    }
    function submitAward(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        awardForm.post(
            base +
                '/requests/' +
                request.id +
                '/quotes/' +
                awardForm.data.quote_id +
                '/award',
            {
                preserveScroll: true,
                onSuccess: () => awardForm.reset('quote_id', 'reason'),
            },
        );
    }
    function submitCancel(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        cancelForm.post(base + '/requests/' + request.id + '/cancel', {
            preserveScroll: true,
            onSuccess: () => cancelForm.reset('reason'),
        });
    }
    function submitForApproval() {
        submitForm.post(base + '/requests/' + request.id + '/submit', {
            preserveScroll: true,
        });
    }
    function convertToPurchaseOrder() {
        if (window.confirm('درخواست به سفارش خرید تبدیل شود؟')) {
            convertForm.post(base + '/requests/' + request.id + '/convert', {
                preserveScroll: true,
            });
        }
    }

    return (
        <article className="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-4 border-b bg-muted/20 p-4 sm:p-5">
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-mono text-xs font-semibold tracking-wide text-muted-foreground">
                            {request.number}
                        </span>
                        <StatusBadge status={request.status} />
                        <Badge variant="outline">
                            ویرایش {request.revision}
                        </Badge>
                    </div>
                    <h3 className="mt-2 text-base leading-7 font-semibold">
                        {request.purpose}
                    </h3>
                    <p className="mt-1 text-xs text-muted-foreground">
                        درخواست‌دهنده: {request.requesterName}
                        {request.department ? ' · ' + request.department : ''}
                        {request.branchName ? ' · ' + request.branchName : ''}
                    </p>
                </div>
                <div className="min-w-[150px] text-left" dir="ltr">
                    <p className="text-lg font-bold tabular-nums">
                        {formatCurrencyAmount(
                            request.estimatedTotal,
                            request.currency,
                        )}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        برآورد درخواست
                    </p>
                </div>
            </div>

            <div className="space-y-4 p-4 sm:p-5">
                <div className="grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-xl border p-3">
                        <p className="text-xs text-muted-foreground">
                            انبار دریافت
                        </p>
                        <p className="mt-1 font-medium">
                            {request.warehouseName}
                        </p>
                    </div>
                    <div className="rounded-xl border p-3">
                        <p className="text-xs text-muted-foreground">
                            تاریخ موردنیاز
                        </p>
                        <p className="mt-1 flex items-center gap-2 font-medium">
                            <CalendarDays className="size-4 text-muted-foreground" />
                            {new Date(
                                request.requiredBy + 'T00:00:00',
                            ).toLocaleDateString('fa-IR')}
                        </p>
                    </div>
                    <div className="rounded-xl border p-3">
                        <p className="text-xs text-muted-foreground">
                            بودجه و تعهد
                        </p>
                        <p className="mt-1 font-medium">
                            {request.budgetName ?? 'بدون بودجه مشخص'}
                        </p>
                        {request.budgetCommitment && (
                            <div className="mt-2 space-y-1">
                                <Badge
                                    variant={
                                        request.budgetCommitment.status ===
                                        'released'
                                            ? 'secondary'
                                            : 'outline'
                                    }
                                >
                                    {commitmentStatusLabels[
                                        request.budgetCommitment.status
                                    ] ?? request.budgetCommitment.status}
                                </Badge>
                                <p
                                    className="text-xs font-semibold tabular-nums"
                                    dir="ltr"
                                >
                                    {formatCurrencyAmount(
                                        request.budgetCommitment.amount,
                                        request.budgetCommitment.currency,
                                    )}
                                </p>
                                {request.budgetCommitment.purchaseOrderId && (
                                    <p className="text-xs text-muted-foreground">
                                        سفارش مرتبط:{' '}
                                        {
                                            request.budgetCommitment
                                                .purchaseOrderId
                                        }
                                    </p>
                                )}
                                {request.budgetCommitment.releaseReason && (
                                    <p className="text-xs text-muted-foreground">
                                        {request.budgetCommitment.releaseReason}
                                    </p>
                                )}
                                {request.budgetCommitment.status ===
                                    'reconciled' && (
                                    <div className="mt-2 border-t pt-2 text-xs">
                                        <p className="text-muted-foreground">
                                            مبلغ بدهی ثبت‌شده در دفترکل
                                        </p>
                                        <p
                                            className="mt-1 font-semibold tabular-nums"
                                            dir="ltr"
                                        >
                                            {formatCurrencyAmount(
                                                request.budgetCommitment
                                                    .reconciledAmount,
                                                request.budgetCommitment
                                                    .currency,
                                            )}
                                        </p>
                                        <p className="mt-1 text-muted-foreground">
                                            اختلاف با تعهد اولیه
                                        </p>
                                        <p
                                            className="font-semibold tabular-nums"
                                            dir="ltr"
                                        >
                                            {formatCurrencyAmount(
                                                request.budgetCommitment
                                                    .reconciliationVariance,
                                                request.budgetCommitment
                                                    .currency,
                                            )}
                                        </p>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                    <div className="rounded-xl border p-3">
                        <p className="text-xs text-muted-foreground">
                            سفارش خرید
                        </p>
                        <p className="mt-1 font-medium">
                            {request.purchaseOrderId
                                ? 'شماره ' + request.purchaseOrderId
                                : 'هنوز تبدیل نشده'}
                        </p>
                    </div>
                </div>

                <div className="space-y-2">
                    <div className="flex items-center justify-between gap-3">
                        <h4 className="flex items-center gap-2 text-sm font-semibold">
                            <Package className="size-4 text-muted-foreground" />
                            اقلام درخواستی
                        </h4>
                        <SectionHint>
                            {request.items.length} قلم · موجودی هنگام ثبت
                            پیش‌نویس و هر ارسال تازه می‌شود؛ رزرو واقعی نیست
                        </SectionHint>
                    </div>
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full min-w-[680px] text-sm">
                            <thead className="bg-muted/40 text-right text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2.5 font-medium">
                                        کالا
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        تعداد
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        قیمت تخمینی
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        موجودی
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        رزروشده
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {request.items.map((item) => (
                                    <tr
                                        key={item.productId}
                                        className="border-t"
                                    >
                                        <td className="px-3 py-3">
                                            <p className="font-medium">
                                                {item.productName}
                                            </p>
                                            {item.sku && (
                                                <p className="mt-0.5 font-mono text-xs text-muted-foreground">
                                                    {item.sku}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-3 py-3 tabular-nums">
                                            {item.quantity}
                                        </td>
                                        <td
                                            className="px-3 py-3 tabular-nums"
                                            dir="ltr"
                                        >
                                            {formatCurrencyAmount(
                                                item.estimatedUnitPrice,
                                                request.currency,
                                            )}
                                        </td>
                                        <td className="px-3 py-3 tabular-nums">
                                            {item.stockOnHand}
                                        </td>
                                        <td className="px-3 py-3 tabular-nums">
                                            {item.stockReserved}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="rounded-xl border border-dashed p-3">
                    <p className="text-xs font-semibold text-muted-foreground">
                        توجیه و توضیحات درخواست
                    </p>
                    <p className="mt-1 text-sm leading-6 whitespace-pre-wrap">
                        {request.justification}
                    </p>
                </div>

                {request.approvalSteps.length > 0 && (
                    <section className="space-y-2">
                        <h4 className="flex items-center gap-2 text-sm font-semibold">
                            <GitBranch className="size-4 text-muted-foreground" />
                            زنجیرهٔ تأیید
                        </h4>
                        <div className="flex flex-wrap gap-2">
                            {request.approvalSteps.map((step) => (
                                <div
                                    key={step.round + '-' + step.sequence}
                                    className="min-w-[145px] rounded-xl border p-3"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-xs text-muted-foreground">
                                            دور {step.round} · گام{' '}
                                            {step.sequence}
                                        </span>
                                        <Badge
                                            variant={
                                                step.status === 'approved'
                                                    ? 'default'
                                                    : step.status === 'rejected'
                                                      ? 'destructive'
                                                      : 'secondary'
                                            }
                                        >
                                            {step.status === 'approved'
                                                ? 'تأیید'
                                                : step.status === 'rejected'
                                                  ? 'رد'
                                                  : step.status === 'returned'
                                                    ? 'بازگشت'
                                                    : 'در انتظار'}
                                        </Badge>
                                    </div>
                                    <p className="mt-2 text-sm font-semibold">
                                        {step.role}
                                    </p>
                                    {step.reason && (
                                        <p className="mt-1 text-xs leading-5 text-muted-foreground">
                                            {step.reason}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                {request.quotes.length > 0 && (
                    <section className="space-y-3">
                        <h4 className="flex items-center gap-2 text-sm font-semibold">
                            <Truck className="size-4 text-muted-foreground" />
                            مقایسه پیشنهادهای تأمین‌کنندگان
                        </h4>
                        <div className="grid gap-3 xl:grid-cols-2">
                            {request.quotes.map((quote) => (
                                <div
                                    key={quote.id}
                                    className="rounded-xl border p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <p className="font-semibold">
                                                {quote.supplierName}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                شناسه پیشنهاد: {quote.reference}
                                            </p>
                                        </div>
                                        <Badge
                                            variant={
                                                quote.status === 'awarded'
                                                    ? 'default'
                                                    : quote.status ===
                                                        'not_selected'
                                                      ? 'secondary'
                                                      : 'outline'
                                            }
                                        >
                                            {quoteStatusLabels[quote.status] ??
                                                quote.status}
                                        </Badge>
                                    </div>
                                    <div className="mt-3 grid grid-cols-2 gap-2 text-sm">
                                        <div className="rounded-lg bg-muted/40 p-2">
                                            <p className="text-xs text-muted-foreground">
                                                مبلغ کل
                                            </p>
                                            <p
                                                className="mt-1 font-semibold tabular-nums"
                                                dir="ltr"
                                            >
                                                {formatCurrencyAmount(
                                                    quote.totalAmount,
                                                    quote.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-2">
                                            <p className="text-xs text-muted-foreground">
                                                اعتبار تا
                                            </p>
                                            <p className="mt-1 font-semibold">
                                                {new Date(
                                                    quote.validUntil +
                                                        'T00:00:00',
                                                ).toLocaleDateString('fa-IR')}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-2">
                                            <p className="text-xs text-muted-foreground">
                                                تحویل
                                            </p>
                                            <p className="mt-1 font-semibold">
                                                {quote.deliveryLeadDays === null
                                                    ? 'نامشخص'
                                                    : quote.deliveryLeadDays +
                                                      ' روز'}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-2">
                                            <p className="text-xs text-muted-foreground">
                                                امتیازهای جداگانه
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                قیمت {quote.priceScore ?? '—'} ·
                                                کیفیت{' '}
                                                {quote.qualityScore ?? '—'} ·
                                                تحویل{' '}
                                                {quote.deliveryScore ?? '—'}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="mt-3 overflow-x-auto">
                                        <table className="w-full min-w-[420px] text-xs">
                                            <thead className="text-right text-muted-foreground">
                                                <tr>
                                                    <th className="py-2 font-medium">
                                                        قلم
                                                    </th>
                                                    <th className="py-2 font-medium">
                                                        تعداد
                                                    </th>
                                                    <th className="py-2 font-medium">
                                                        واحد
                                                    </th>
                                                    <th className="py-2 font-medium">
                                                        قیمت واحد
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {quote.items.map((item) => (
                                                    <tr
                                                        key={item.productId}
                                                        className="border-t"
                                                    >
                                                        <td className="py-2">
                                                            {item.productName}
                                                        </td>
                                                        <td className="py-2 tabular-nums">
                                                            {item.quantity}
                                                        </td>
                                                        <td className="py-2">
                                                            {item.unitName}
                                                        </td>
                                                        <td
                                                            className="py-2 tabular-nums"
                                                            dir="ltr"
                                                        >
                                                            {formatCurrencyAmount(
                                                                item.unitPrice,
                                                                quote.currency,
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                    {quote.evaluationNotes && (
                                        <p className="mt-2 text-xs leading-5 text-muted-foreground">
                                            {quote.evaluationNotes}
                                        </p>
                                    )}
                                    {quote.awardReason && (
                                        <p className="mt-2 text-xs leading-5 text-muted-foreground">
                                            دلیل انتخاب: {quote.awardReason}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                <div className="flex flex-wrap items-center gap-2 border-t pt-4">
                    {editable && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setUpdateOpen((open) => !open)}
                        >
                            {updateOpen ? 'بستن ویرایش' : 'ویرایش درخواست'}
                        </Button>
                    )}
                    {['draft', 'returned'].includes(request.status) &&
                        (request.isMine || permissions.canManage) && (
                            <Button
                                size="sm"
                                onClick={submitForApproval}
                                disabled={submitForm.processing}
                            >
                                <Send className="size-4" />
                                ارسال برای تأیید
                            </Button>
                        )}
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setActionsOpen((open) => !open)}
                    >
                        {actionsOpen ? 'بستن عملیات' : 'عملیات و تاریخچه'}
                    </Button>
                    {request.status === 'converted' &&
                        request.purchaseOrderId && (
                            <Badge variant="default" className="gap-1">
                                <ShoppingCart className="size-3" /> سفارش{' '}
                                {request.purchaseOrderId}
                            </Badge>
                        )}
                </div>

                {updateOpen && editable && (
                    <form
                        onSubmit={submitUpdate}
                        className="space-y-4 rounded-xl border bg-muted/10 p-4"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <h4 className="font-semibold">
                                اصلاح پیش‌نویس / درخواست برگشتی
                            </h4>
                            <Badge variant="outline">
                                نسخه بعدی: {request.revision + 1}
                            </Badge>
                        </div>
                        <FieldError message={updateForm.errors.revision} />
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <div className="space-y-1.5">
                                <Label>انبار دریافت</Label>
                                <select
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                    value={updateForm.data.warehouse_id}
                                    onChange={(event) =>
                                        updateForm.setData(
                                            'warehouse_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">انتخاب انبار</option>
                                    {warehouses.map((warehouse) => (
                                        <option
                                            key={warehouse.id}
                                            value={warehouse.id}
                                        >
                                            {warehouse.name}
                                        </option>
                                    ))}
                                </select>
                                <FieldError
                                    message={updateForm.errors.warehouse_id}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label>بودجه</Label>
                                <select
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                    value={updateForm.data.budget_id}
                                    onChange={(event) =>
                                        updateForm.setData(
                                            'budget_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">بدون بودجه</option>
                                    {budgets.map((budget) => (
                                        <option
                                            key={budget.id}
                                            value={budget.id}
                                        >
                                            {budget.name} · {budget.currency}
                                        </option>
                                    ))}
                                </select>
                                <FieldError
                                    message={updateForm.errors.budget_id}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label>تاریخ موردنیاز</Label>
                                <Input
                                    type="date"
                                    value={updateForm.data.required_by}
                                    onChange={(event) =>
                                        updateForm.setData(
                                            'required_by',
                                            event.target.value,
                                        )
                                    }
                                />
                                <FieldError
                                    message={updateForm.errors.required_by}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label>واحد سازمانی</Label>
                                <Input
                                    value={updateForm.data.department}
                                    onChange={(event) =>
                                        updateForm.setData(
                                            'department',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={120}
                                />
                            </div>
                        </div>
                        <div className="space-y-1.5">
                            <Label>هدف خرید</Label>
                            <Input
                                value={updateForm.data.purpose}
                                onChange={(event) =>
                                    updateForm.setData(
                                        'purpose',
                                        event.target.value,
                                    )
                                }
                                maxLength={180}
                                required
                            />
                            <FieldError message={updateForm.errors.purpose} />
                        </div>
                        <div className="space-y-1.5">
                            <Label>توجیه و توضیحات</Label>
                            <textarea
                                className="min-h-20 w-full rounded-md border bg-background px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                value={updateForm.data.justification}
                                onChange={(event) =>
                                    updateForm.setData(
                                        'justification',
                                        event.target.value,
                                    )
                                }
                                maxLength={5000}
                                required
                            />
                            <FieldError
                                message={updateForm.errors.justification}
                            />
                        </div>
                        <div className="space-y-3">
                            <div className="flex items-center justify-between gap-2">
                                <Label>اقلام اصلاح‌شده</Label>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        updateForm.setData('items', [
                                            ...updateForm.data.items,
                                            {
                                                product_id: '',
                                                unit_id: '',
                                                quantity: '1',
                                                estimated_unit_price: '0',
                                                notes: '',
                                            },
                                        ])
                                    }
                                >
                                    <Plus className="size-4" /> افزودن قلم
                                </Button>
                            </div>
                            {updateForm.data.items.map((item, index) => {
                                const selected = products.find(
                                    (product) =>
                                        String(product.id) === item.product_id,
                                );
                                return (
                                    <div
                                        key={request.id + '-edit-' + index}
                                        className="grid gap-2 rounded-lg border p-3 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_1fr_auto]"
                                    >
                                        <div className="space-y-1">
                                            <Label>کالا</Label>
                                            <select
                                                className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                                value={item.product_id}
                                                onChange={(event) => {
                                                    const product =
                                                        products.find(
                                                            (option) =>
                                                                String(
                                                                    option.id,
                                                                ) ===
                                                                event.target
                                                                    .value,
                                                        );
                                                    updateForm.setData(
                                                        'items',
                                                        updateForm.data.items.map(
                                                            (line, lineIndex) =>
                                                                lineIndex ===
                                                                index
                                                                    ? {
                                                                          ...line,
                                                                          product_id:
                                                                              event
                                                                                  .target
                                                                                  .value,
                                                                          unit_id:
                                                                              product
                                                                                  ? String(
                                                                                        product.unit_id,
                                                                                    )
                                                                                  : '',
                                                                      }
                                                                    : line,
                                                        ),
                                                    );
                                                }}
                                            >
                                                <option value="">
                                                    انتخاب کالا
                                                </option>
                                                {products.map((product) => (
                                                    <option
                                                        key={product.id}
                                                        value={product.id}
                                                    >
                                                        {product.name}{' '}
                                                        {product.sku
                                                            ? '(' +
                                                              product.sku +
                                                              ')'
                                                            : ''}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <div className="space-y-1">
                                            <Label>تعداد</Label>
                                            <Input
                                                type="number"
                                                min="0.0001"
                                                step="0.0001"
                                                value={item.quantity}
                                                onChange={(event) =>
                                                    updateForm.setData(
                                                        'items',
                                                        updateForm.data.items.map(
                                                            (line, lineIndex) =>
                                                                lineIndex ===
                                                                index
                                                                    ? {
                                                                          ...line,
                                                                          quantity:
                                                                              event
                                                                                  .target
                                                                                  .value,
                                                                      }
                                                                    : line,
                                                        ),
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label>قیمت تخمینی واحد</Label>
                                            <Input
                                                type="number"
                                                min="0"
                                                step="0.0001"
                                                value={
                                                    item.estimated_unit_price
                                                }
                                                onChange={(event) =>
                                                    updateForm.setData(
                                                        'items',
                                                        updateForm.data.items.map(
                                                            (line, lineIndex) =>
                                                                lineIndex ===
                                                                index
                                                                    ? {
                                                                          ...line,
                                                                          estimated_unit_price:
                                                                              event
                                                                                  .target
                                                                                  .value,
                                                                      }
                                                                    : line,
                                                        ),
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label>واحد</Label>
                                            <Input
                                                value={
                                                    selected?.unit_name ??
                                                    'واحد کالا'
                                                }
                                                disabled
                                            />
                                        </div>
                                        <div className="flex items-end">
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                aria-label="حذف قلم"
                                                disabled={
                                                    updateForm.data.items
                                                        .length <= 1
                                                }
                                                onClick={() =>
                                                    updateForm.setData(
                                                        'items',
                                                        updateForm.data.items.filter(
                                                            (_, lineIndex) =>
                                                                lineIndex !==
                                                                index,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                    </div>
                                );
                            })}
                            <FieldError message={updateForm.errors.items} />
                        </div>
                        <div className="flex justify-end gap-2">
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setUpdateOpen(false)}
                            >
                                انصراف
                            </Button>
                            <Button
                                type="submit"
                                disabled={updateForm.processing}
                            >
                                ذخیره نسخه جدید
                            </Button>
                        </div>
                    </form>
                )}

                {actionsOpen && (
                    <div className="space-y-4 rounded-xl border bg-muted/10 p-4">
                        {canDecide && (
                            <form
                                onSubmit={submitDecision}
                                className="space-y-3 rounded-xl border bg-background p-4"
                            >
                                <h4 className="flex items-center gap-2 font-semibold">
                                    <ClipboardCheck className="size-4" /> تصمیم
                                    مرحلهٔ جاری
                                </h4>
                                <p className="text-xs text-muted-foreground">
                                    این گام برای نقش «{currentRole}» تعریف شده
                                    است. درخواست‌دهنده مجاز به تأیید درخواست خودش
                                    نیست.
                                </p>
                                <div className="grid gap-3 sm:grid-cols-[1fr_2fr_auto]">
                                    <div className="space-y-1.5">
                                        <Label>تصمیم</Label>
                                        <select
                                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                            value={decisionForm.data.decision}
                                            onChange={(event) =>
                                                decisionForm.setData(
                                                    'decision',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="approve">
                                                تأیید مرحله
                                            </option>
                                            <option value="return">
                                                بازگرداندن برای اصلاح
                                            </option>
                                            <option value="reject">
                                                رد درخواست
                                            </option>
                                        </select>
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label>دلیل تصمیم</Label>
                                        <Input
                                            value={decisionForm.data.reason}
                                            onChange={(event) =>
                                                decisionForm.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={500}
                                            required
                                        />
                                        <FieldError
                                            message={decisionForm.errors.reason}
                                        />
                                    </div>
                                    <div className="flex items-end">
                                        <Button
                                            type="submit"
                                            disabled={decisionForm.processing}
                                        >
                                            ثبت تصمیم
                                        </Button>
                                    </div>
                                </div>
                            </form>
                        )}

                        {canQuote && (
                            <form
                                onSubmit={submitQuote}
                                className="space-y-3 rounded-xl border bg-background p-4"
                            >
                                <h4 className="flex items-center gap-2 font-semibold">
                                    <Truck className="size-4" /> ثبت پیشنهاد
                                    تأمین‌کننده
                                </h4>
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                    <div className="space-y-1.5">
                                        <Label>تأمین‌کننده</Label>
                                        <select
                                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                            value={
                                                quoteForm.data.supplier_party_id
                                            }
                                            onChange={(event) =>
                                                quoteForm.setData(
                                                    'supplier_party_id',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        >
                                            <option value="">
                                                انتخاب تأمین‌کننده
                                            </option>
                                            {suppliers.map((supplier) => (
                                                <option
                                                    key={supplier.id}
                                                    value={supplier.id}
                                                >
                                                    {supplier.name}
                                                </option>
                                            ))}
                                        </select>
                                        <FieldError
                                            message={
                                                quoteForm.errors
                                                    .supplier_party_id
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label>شماره پیشنهاد</Label>
                                        <Input
                                            value={
                                                quoteForm.data.quote_reference
                                            }
                                            onChange={(event) =>
                                                quoteForm.setData(
                                                    'quote_reference',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={100}
                                            required
                                        />
                                        <FieldError
                                            message={
                                                quoteForm.errors.quote_reference
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label>اعتبار تا</Label>
                                        <Input
                                            type="date"
                                            value={quoteForm.data.valid_until}
                                            onChange={(event) =>
                                                quoteForm.setData(
                                                    'valid_until',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <FieldError
                                            message={
                                                quoteForm.errors.valid_until
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label>زمان تحویل (روز)</Label>
                                        <Input
                                            type="number"
                                            min="0"
                                            max="3650"
                                            value={
                                                quoteForm.data
                                                    .delivery_lead_days
                                            }
                                            onChange={(event) =>
                                                quoteForm.setData(
                                                    'delivery_lead_days',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <FieldError
                                            message={
                                                quoteForm.errors
                                                    .delivery_lead_days
                                            }
                                        />
                                    </div>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-3">
                                    <div className="space-y-1.5">
                                        <Label>امتیاز قیمت (۰ تا ۱۰۰)</Label>
                                        <Input
                                            type="number"
                                            min="0"
                                            max="100"
                                            step="0.01"
                                            value={quoteForm.data.price_score}
                                            onChange={(event) =>
                                                quoteForm.setData(
                                                    'price_score',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label>امتیاز کیفیت (۰ تا ۱۰۰)</Label>
                                        <Input
                                            type="number"
                                            min="0"
                                            max="100"
                                            step="0.01"
                                            value={quoteForm.data.quality_score}
                                            onChange={(event) =>
                                                quoteForm.setData(
                                                    'quality_score',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label>امتیاز تحویل (۰ تا ۱۰۰)</Label>
                                        <Input
                                            type="number"
                                            min="0"
                                            max="100"
                                            step="0.01"
                                            value={
                                                quoteForm.data.delivery_score
                                            }
                                            onChange={(event) =>
                                                quoteForm.setData(
                                                    'delivery_score',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                </div>
                                <div className="space-y-1.5">
                                    <Label>ملاحظات ارزیابی</Label>
                                    <textarea
                                        className="min-h-16 w-full rounded-md border bg-background px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        value={quoteForm.data.evaluation_notes}
                                        onChange={(event) =>
                                            quoteForm.setData(
                                                'evaluation_notes',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={5000}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <p className="text-sm font-medium">
                                        قیمت اقلام
                                    </p>
                                    {quoteForm.data.items.map((item, index) => {
                                        const line = request.items[index];
                                        return (
                                            <div
                                                key={
                                                    request.id +
                                                    '-quote-' +
                                                    index
                                                }
                                                className="grid items-center gap-2 rounded-lg border p-3 sm:grid-cols-[2fr_1fr_1fr]"
                                            >
                                                <p className="text-sm font-medium">
                                                    {line?.productName ??
                                                        'قلم درخواست'}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    تعداد: {item.quantity} ·
                                                    واحد ثابت
                                                </p>
                                                <div className="space-y-1">
                                                    <Label>قیمت واحد</Label>
                                                    <Input
                                                        type="number"
                                                        min="0"
                                                        step="0.0001"
                                                        value={item.unit_price}
                                                        onChange={(event) =>
                                                            quoteForm.setData(
                                                                'items',
                                                                quoteForm.data.items.map(
                                                                    (
                                                                        current,
                                                                        lineIndex,
                                                                    ) =>
                                                                        lineIndex ===
                                                                        index
                                                                            ? {
                                                                                  ...current,
                                                                                  unit_price:
                                                                                      event
                                                                                          .target
                                                                                          .value,
                                                                              }
                                                                            : current,
                                                                ),
                                                            )
                                                        }
                                                    />
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                                <div className="flex justify-end">
                                    <Button
                                        type="submit"
                                        disabled={
                                            quoteForm.processing ||
                                            suppliers.length === 0
                                        }
                                    >
                                        ثبت پیشنهاد
                                    </Button>
                                </div>
                            </form>
                        )}

                        {permissions.canManage &&
                            submittedQuotes.length > 0 &&
                            ['approved', 'sourcing'].includes(
                                request.status,
                            ) && (
                                <form
                                    onSubmit={submitAward}
                                    className="grid gap-3 rounded-xl border bg-background p-4 sm:grid-cols-[1fr_2fr_auto]"
                                >
                                    <div className="space-y-1.5">
                                        <Label>پیشنهاد منتخب</Label>
                                        <select
                                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                            value={awardForm.data.quote_id}
                                            onChange={(event) =>
                                                awardForm.setData(
                                                    'quote_id',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        >
                                            <option value="">
                                                انتخاب پیشنهاد
                                            </option>
                                            {submittedQuotes.map((quote) => (
                                                <option
                                                    key={quote.id}
                                                    value={quote.id}
                                                >
                                                    {quote.supplierName} ·{' '}
                                                    {formatCurrencyAmount(
                                                        quote.totalAmount,
                                                        quote.currency,
                                                    )}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label>دلیل انتخاب</Label>
                                        <Input
                                            value={awardForm.data.reason}
                                            onChange={(event) =>
                                                awardForm.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={500}
                                            required
                                        />
                                        <FieldError
                                            message={awardForm.errors.reason}
                                        />
                                    </div>
                                    <div className="flex items-end">
                                        <Button
                                            type="submit"
                                            disabled={
                                                awardForm.processing ||
                                                !awardForm.data.quote_id
                                            }
                                        >
                                            ثبت انتخاب
                                        </Button>
                                    </div>
                                </form>
                            )}

                        {permissions.canConvert &&
                            request.status === 'awarded' && (
                                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-primary/20 bg-primary/5 p-4">
                                    <div>
                                        <p className="font-semibold">
                                            پیشنهاد منتخب آمادهٔ تبدیل است
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            سفارش خرید با سرویس موجود ایجاد
                                            می‌شود؛ دریافت و ثبت موجودی در همان
                                            جریان فعلی انجام خواهد شد.
                                        </p>
                                    </div>
                                    <Button
                                        onClick={convertToPurchaseOrder}
                                        disabled={convertForm.processing}
                                    >
                                        <ShoppingCart className="size-4" />
                                        ایجاد سفارش خرید
                                    </Button>
                                </div>
                            )}

                        {canCancel && (
                            <form
                                onSubmit={submitCancel}
                                className="grid gap-3 rounded-xl border bg-background p-4 sm:grid-cols-[1fr_auto]"
                            >
                                <div className="space-y-1.5">
                                    <Label>علت لغو درخواست</Label>
                                    <Input
                                        value={cancelForm.data.reason}
                                        onChange={(event) =>
                                            cancelForm.setData(
                                                'reason',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={500}
                                        required
                                    />
                                    <FieldError
                                        message={cancelForm.errors.reason}
                                    />
                                </div>
                                <div className="flex items-end">
                                    <Button
                                        variant="destructive"
                                        type="submit"
                                        disabled={cancelForm.processing}
                                    >
                                        لغو درخواست
                                    </Button>
                                </div>
                            </form>
                        )}

                        <div className="space-y-2">
                            <h4 className="flex items-center gap-2 text-sm font-semibold">
                                <FileClock className="size-4" /> تاریخچهٔ
                                رویدادها
                            </h4>
                            {request.events.length === 0 ? (
                                <p className="rounded-lg border border-dashed p-4 text-center text-xs text-muted-foreground">
                                    رویدادی برای نمایش وجود ندارد.
                                </p>
                            ) : (
                                <ol className="space-y-2">
                                    {request.events.map((event, index) => (
                                        <li
                                            key={
                                                event.type +
                                                '-' +
                                                event.createdAt +
                                                '-' +
                                                index
                                            }
                                            className="flex gap-3 rounded-lg border p-3"
                                        >
                                            <span className="mt-1 size-2 shrink-0 rounded-full bg-primary" />
                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <p className="text-sm font-medium">
                                                        {eventLabels[
                                                            event.type
                                                        ] ?? event.type}
                                                    </p>
                                                    <time
                                                        className="text-xs text-muted-foreground"
                                                        dateTime={
                                                            event.createdAt
                                                        }
                                                    >
                                                        {new Date(
                                                            event.createdAt,
                                                        ).toLocaleString(
                                                            'fa-IR',
                                                        )}
                                                    </time>
                                                </div>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {event.actorName}
                                                </p>
                                                {typeof event.payload.reason ===
                                                    'string' && (
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        {event.payload.reason}
                                                    </p>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </article>
    );
}

export default function WorkspaceProcurement({
    workspace,
    requests,
    warehouses,
    products,
    suppliers,
    budgets,
    policy,
    approvalRoles,
    permissions,
    currentUserId,
    currentRole,
}: Props) {
    const locale = normalizeLocale(
        (usePage().props as unknown as { locale?: string }).locale,
    );
    const procurementHint = (
        key:
            | 'draftHint'
            | 'warehouseHint'
            | 'budgetRequiredHint'
            | 'budgetOptionalHint',
    ) => translate(locale, 'operations.procurement.' + key);
    const budgetRequired = policy?.requireBudget === true;
    const base = '/workspaces/' + workspace.id + '/operations/procurement';
    const firstApprovalRole =
        approvalRoles.find((role) => role.role !== currentRole)?.role ??
        'manager';
    const [statusFilter, setStatusFilter] = useState('all');
    const [showNewRequest, setShowNewRequest] = useState(false);
    const [showPolicy, setShowPolicy] = useState(false);
    const requestForm = useForm<RequestFormData>({
        warehouse_id: warehouses[0] ? String(warehouses[0].id) : '',
        budget_id: '',
        required_by: new Date(Date.now() + 7 * 86400000)
            .toISOString()
            .slice(0, 10),
        department: '',
        purpose: '',
        justification: '',
        idempotency_key: '',
        items: [
            {
                product_id: '',
                unit_id: '',
                quantity: '1',
                estimated_unit_price: '0',
                notes: '',
            },
        ],
    });
    const policyForm = useForm({
        approval_steps: (policy?.approvalSteps ?? [firstApprovalRole]).map(
            (role) => ({ role }),
        ),
        require_budget: policy?.requireBudget ?? false,
    });
    const visibleRequests = useMemo(
        () =>
            statusFilter === 'all'
                ? requests
                : requests.filter((request) => request.status === statusFilter),
        [requests, statusFilter],
    );
    const statusCounts = useMemo(
        () =>
            requests.reduce<Record<string, number>>((counts, request) => {
                counts[request.status] = (counts[request.status] ?? 0) + 1;
                return counts;
            }, {}),
        [requests],
    );

    function setRequestLine(index: number, patch: Partial<RequestLineForm>) {
        requestForm.setData(
            'items',
            requestForm.data.items.map((line, lineIndex) =>
                lineIndex === index ? { ...line, ...patch } : line,
            ),
        );
    }
    function submitRequest(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        requestForm.post(base + '/requests', {
            preserveScroll: true,
            onSuccess: () => {
                requestForm.reset();
                setShowNewRequest(false);
            },
        });
    }
    function submitPolicy(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        policyForm.put(base + '/policy', {
            preserveScroll: true,
            onSuccess: () => setShowPolicy(false),
        });
    }

    return (
        <>
            <Head title={'تدارکات سازمانی ـ ' + workspace.name} />
            <main
                dir="rtl"
                className="workspace-command-page mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                                    title={<>تدارکات سازمانی</>}
                                    description={<>درخواست واحدها، تأیید مرحله‌ای، مقایسهٔ مستند
                                                پیشنهادها و تبدیل کنترل‌شده به سفارش خرید در{' '}
                                                {workspace.name}.</>}
                                    dataTourTarget="procurement-overview"
                                >
                                    <div className="relative isolate overflow-hidden rounded-3xl border border-slate-200/80 bg-gradient-to-br from-white via-white to-slate-50 p-5 shadow-sm sm:p-7 dark:border-slate-800 dark:from-slate-900 dark:via-slate-900 dark:to-slate-950">
                <div className="absolute -top-16 -left-12 size-56 rounded-full bg-primary/5 blur-3xl" />
                                    <div className="relative flex flex-wrap items-start justify-between gap-5">
                                        <div className="max-w-3xl">
                                            <Badge
                                                variant="outline"
                                                className="mb-3 rounded-full px-3 py-1"
                                            >
                                                زنجیرهٔ تأمین و خرید
                                            </Badge>
                                            
                                            
                                        </div>
                                        <div className="grid min-w-[210px] grid-cols-2 gap-2 rounded-2xl border bg-background/70 p-3 backdrop-blur">
                                            <div>
                                                <p className="text-xs text-muted-foreground">
                                                    درخواست‌ها
                                                </p>
                                                <p className="mt-1 text-xl font-bold tabular-nums">
                                                    {requests.length}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-muted-foreground">
                                                    در انتظار تأیید
                                                </p>
                                                <p className="mt-1 text-xl font-bold tabular-nums">
                                                    {statusCounts.awaiting_approval ?? 0}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-muted-foreground">
                                                    تأییدشده
                                                </p>
                                                <p className="mt-1 text-xl font-bold tabular-nums">
                                                    {statusCounts.approved ?? 0}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-muted-foreground">
                                                    تبدیل‌شده
                                                </p>
                                                <p className="mt-1 text-xl font-bold tabular-nums">
                                                    {statusCounts.converted ?? 0}
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                    <div
                                        className="relative mt-5 flex flex-wrap items-center gap-2"
                                        data-lenya-tour-target="procurement-create"
                                    >
                                        {permissions.canRequest && (
                                            <Button
                                                onClick={() =>
                                                    setShowNewRequest((visible) => !visible)
                                                }
                                            >
                                                <FilePlus2 className="size-4" />
                                                {showNewRequest
                                                    ? 'بستن فرم درخواست'
                                                    : 'ثبت درخواست خرید'}
                                            </Button>
                                        )}
                                        {permissions.canManagePolicy && (
                                            <Button
                                                variant="outline"
                                                onClick={() =>
                                                    setShowPolicy((visible) => !visible)
                                                }
                                            >
                                                <ShieldCheck className="size-4" />
                                                {showPolicy
                                                    ? 'بستن سیاست تأیید'
                                                    : 'تنظیم زنجیرهٔ تأیید'}
                                            </Button>
                                        )}
                                        <span className="text-xs text-muted-foreground">
                                            ارز پایه: {workspace.currency || 'تعریف‌نشده'} · نقش
                                            شما: {currentRole}
                                        </span>
                                    </div>
                                    </div>
                                </PageContextHeader>

                {showPolicy && permissions.canManagePolicy && (
                    <BusinessTaskSection
                        title="سیاست مرحله‌ای تأیید"
                        description="هر نسخه از سیاست برای درخواست‌های بعدی اعمال می‌شود؛ نسخهٔ ذخیره‌شدهٔ درخواست‌های قبلی تغییر نمی‌کند."
                    >
                        <form onSubmit={submitPolicy} className="space-y-4">
                            <div className="space-y-3">
                                {policyForm.data.approval_steps.map(
                                    (step, index) => {
                                        const usedRoles =
                                            policyForm.data.approval_steps
                                                .filter(
                                                    (_, roleIndex) =>
                                                        roleIndex !== index,
                                                )
                                                .map((other) => other.role);
                                        return (
                                            <div
                                                key={'approval-role-' + index}
                                                className="grid items-end gap-2 sm:grid-cols-[1fr_auto]"
                                            >
                                                <div className="space-y-1.5">
                                                    <Label>
                                                        مرحلهٔ {index + 1}
                                                    </Label>
                                                    <select
                                                        className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                                        value={step.role}
                                                        onChange={(event) =>
                                                            policyForm.setData(
                                                                'approval_steps',
                                                                policyForm.data.approval_steps.map(
                                                                    (
                                                                        current,
                                                                        roleIndex,
                                                                    ) =>
                                                                        roleIndex ===
                                                                        index
                                                                            ? {
                                                                                  role: event
                                                                                      .target
                                                                                      .value,
                                                                              }
                                                                            : current,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        {approvalRoles
                                                            .filter(
                                                                (role) =>
                                                                    !usedRoles.includes(
                                                                        role.role,
                                                                    ) ||
                                                                    role.role ===
                                                                        step.role,
                                                            )
                                                            .map((role) => (
                                                                <option
                                                                    key={
                                                                        role.role
                                                                    }
                                                                    value={
                                                                        role.role
                                                                    }
                                                                >
                                                                    {role.name}
                                                                </option>
                                                            ))}
                                                    </select>
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="حذف مرحله"
                                                    disabled={
                                                        policyForm.data
                                                            .approval_steps
                                                            .length <= 1
                                                    }
                                                    onClick={() =>
                                                        policyForm.setData(
                                                            'approval_steps',
                                                            policyForm.data.approval_steps.filter(
                                                                (
                                                                    _,
                                                                    roleIndex,
                                                                ) =>
                                                                    roleIndex !==
                                                                    index,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        );
                                    },
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={
                                        policyForm.data.approval_steps.length >=
                                            8 ||
                                        approvalRoles.length <=
                                            policyForm.data.approval_steps
                                                .length
                                    }
                                    onClick={() =>
                                        policyForm.setData('approval_steps', [
                                            ...policyForm.data.approval_steps,
                                            {
                                                role:
                                                    approvalRoles.find(
                                                        (role) =>
                                                            !policyForm.data.approval_steps.some(
                                                                (step) =>
                                                                    step.role ===
                                                                    role.role,
                                                            ),
                                                    )?.role ??
                                                    firstApprovalRole,
                                            },
                                        ])
                                    }
                                >
                                    <Plus className="size-4" />
                                    افزودن مرحله
                                </Button>
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="size-4 rounded border"
                                        checked={policyForm.data.require_budget}
                                        onChange={(event) =>
                                            policyForm.setData(
                                                'require_budget',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    انتخاب بودجه پیش از ارسال الزامی باشد
                                </label>
                                <span className="text-xs text-muted-foreground">
                                    نسخهٔ فعلی:{' '}
                                    {policy?.version ?? 'هنوز تنظیم نشده'}
                                </span>
                            </div>
                            <FieldError
                                message={policyForm.errors.approval_steps}
                            />
                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={
                                        policyForm.processing ||
                                        approvalRoles.length === 0
                                    }
                                >
                                    ذخیره نسخهٔ جدید سیاست
                                </Button>
                            </div>
                        </form>
                    </BusinessTaskSection>
                )}

                {showNewRequest && permissions.canRequest && (
                    <BusinessTaskSection
                        title="درخواست خرید جدید"
                        description="درخواست ابتدا به‌صورت پیش‌نویس ثبت می‌شود. با ارسال آن، نسخهٔ فعلی زنجیرهٔ تأیید و در صورت انتخاب بودجه، تعهد مالی ثبت خواهد شد."
                    >
                        <div data-lenya-tour-target="procurement-request-form">
                            {warehouses.length === 0 ||
                            products.length === 0 ? (
                                <div className="rounded-xl border border-dashed p-6 text-center">
                                    <Package className="mx-auto mb-2 size-7 text-muted-foreground" />
                                    <p className="font-semibold">
                                        اطلاعات پایهٔ خرید کامل نیست.
                                    </p>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        برای درخواست خرید باید دست‌کم یک انبار
                                        فعال و یک کالای موجودی‌پذیر داشته باشید.
                                    </p>
                                </div>
                            ) : (
                                <form
                                    onSubmit={submitRequest}
                                    className="space-y-4"
                                >
                                    <p
                                        id="procurement-request-draft-guidance"
                                        role="note"
                                        dir="auto"
                                        className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground"
                                    >
                                        {procurementHint('draftHint')}
                                    </p>
                                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="procurement-request-warehouse">
                                                انبار دریافت
                                            </Label>
                                            <select
                                                id="procurement-request-warehouse"
                                                aria-describedby="procurement-warehouse-guidance"
                                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                                value={
                                                    requestForm.data
                                                        .warehouse_id
                                                }
                                                onChange={(event) =>
                                                    requestForm.setData(
                                                        'warehouse_id',
                                                        event.target.value,
                                                    )
                                                }
                                                required
                                            >
                                                <option value="">
                                                    انتخاب انبار
                                                </option>
                                                {warehouses.map((warehouse) => (
                                                    <option
                                                        key={warehouse.id}
                                                        value={warehouse.id}
                                                    >
                                                        {warehouse.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <p
                                                id="procurement-warehouse-guidance"
                                                role="note"
                                                dir="auto"
                                                className="text-xs leading-5 text-muted-foreground"
                                            >
                                                {procurementHint(
                                                    'warehouseHint',
                                                )}
                                            </p>
                                            <FieldError
                                                message={
                                                    requestForm.errors
                                                        .warehouse_id
                                                }
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="procurement-request-budget">
                                                بودجه مرتبط
                                            </Label>
                                            <select
                                                id="procurement-request-budget"
                                                aria-describedby="procurement-budget-guidance"
                                                required={budgetRequired}
                                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                                value={
                                                    requestForm.data.budget_id
                                                }
                                                onChange={(event) =>
                                                    requestForm.setData(
                                                        'budget_id',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    بدون بودجه
                                                </option>
                                                {budgets.map((budget) => (
                                                    <option
                                                        key={budget.id}
                                                        value={budget.id}
                                                    >
                                                        {budget.name} ·{' '}
                                                        {budget.currency}
                                                    </option>
                                                ))}
                                            </select>
                                            <p
                                                id="procurement-budget-guidance"
                                                role="note"
                                                dir="auto"
                                                className="text-xs leading-5 text-muted-foreground"
                                            >
                                                {procurementHint(
                                                    budgetRequired
                                                        ? 'budgetRequiredHint'
                                                        : 'budgetOptionalHint',
                                                )}
                                            </p>
                                            <FieldError
                                                message={
                                                    requestForm.errors.budget_id
                                                }
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label>تاریخ موردنیاز</Label>
                                            <Input
                                                type="date"
                                                value={
                                                    requestForm.data.required_by
                                                }
                                                onChange={(event) =>
                                                    requestForm.setData(
                                                        'required_by',
                                                        event.target.value,
                                                    )
                                                }
                                                required
                                            />
                                            <FieldError
                                                message={
                                                    requestForm.errors
                                                        .required_by
                                                }
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label>
                                                واحد سازمانی / دپارتمان
                                            </Label>
                                            <Input
                                                value={
                                                    requestForm.data.department
                                                }
                                                onChange={(event) =>
                                                    requestForm.setData(
                                                        'department',
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={120}
                                                placeholder="مثلاً فناوری اطلاعات"
                                            />
                                            <FieldError
                                                message={
                                                    requestForm.errors
                                                        .department
                                                }
                                            />
                                        </div>
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label>هدف خرید</Label>
                                        <Input
                                            value={requestForm.data.purpose}
                                            onChange={(event) =>
                                                requestForm.setData(
                                                    'purpose',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={180}
                                            required
                                            placeholder="عنوان کوتاه درخواست"
                                        />
                                        <FieldError
                                            message={requestForm.errors.purpose}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label>توجیه و ضرورت</Label>
                                        <textarea
                                            className="min-h-20 w-full rounded-md border bg-background px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            value={
                                                requestForm.data.justification
                                            }
                                            onChange={(event) =>
                                                requestForm.setData(
                                                    'justification',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={5000}
                                            required
                                            placeholder="نیاز عملیاتی، دلیل خرید و توضیحات..."
                                        />
                                        <FieldError
                                            message={
                                                requestForm.errors.justification
                                            }
                                        />
                                    </div>
                                    <div className="space-y-3">
                                        <div className="flex items-center justify-between gap-2">
                                            <h3 className="font-semibold">
                                                اقلام موردنیاز
                                            </h3>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    requestForm.setData(
                                                        'items',
                                                        [
                                                            ...requestForm.data
                                                                .items,
                                                            {
                                                                product_id: '',
                                                                unit_id: '',
                                                                quantity: '1',
                                                                estimated_unit_price:
                                                                    '0',
                                                                notes: '',
                                                            },
                                                        ],
                                                    )
                                                }
                                            >
                                                <Plus className="size-4" />{' '}
                                                افزودن قلم
                                            </Button>
                                        </div>
                                        {requestForm.data.items.map(
                                            (item, index) => {
                                                const product = products.find(
                                                    (candidate) =>
                                                        String(candidate.id) ===
                                                        item.product_id,
                                                );
                                                return (
                                                    <div
                                                        key={
                                                            'new-item-' + index
                                                        }
                                                        className="grid gap-2 rounded-xl border p-3 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_1fr_auto]"
                                                    >
                                                        <div className="space-y-1">
                                                            <Label>کالا</Label>
                                                            <select
                                                                className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                                                value={
                                                                    item.product_id
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) => {
                                                                    const selected =
                                                                        products.find(
                                                                            (
                                                                                candidate,
                                                                            ) =>
                                                                                String(
                                                                                    candidate.id,
                                                                                ) ===
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        );
                                                                    setRequestLine(
                                                                        index,
                                                                        {
                                                                            product_id:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            unit_id:
                                                                                selected
                                                                                    ? String(
                                                                                          selected.unit_id,
                                                                                      )
                                                                                    : '',
                                                                        },
                                                                    );
                                                                }}
                                                            >
                                                                <option value="">
                                                                    انتخاب کالا
                                                                </option>
                                                                {products.map(
                                                                    (
                                                                        candidate,
                                                                    ) => (
                                                                        <option
                                                                            key={
                                                                                candidate.id
                                                                            }
                                                                            value={
                                                                                candidate.id
                                                                            }
                                                                        >
                                                                            {
                                                                                candidate.name
                                                                            }{' '}
                                                                            {candidate.sku
                                                                                ? '(' +
                                                                                  candidate.sku +
                                                                                  ')'
                                                                                : ''}
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </div>
                                                        <div className="space-y-1">
                                                            <Label>تعداد</Label>
                                                            <Input
                                                                type="number"
                                                                min="0.0001"
                                                                step="0.0001"
                                                                value={
                                                                    item.quantity
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setRequestLine(
                                                                        index,
                                                                        {
                                                                            quantity:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </div>
                                                        <div className="space-y-1">
                                                            <Label>
                                                                قیمت تخمینی واحد
                                                                (
                                                                {
                                                                    workspace.currency
                                                                }
                                                                )
                                                            </Label>
                                                            <Input
                                                                type="number"
                                                                min="0"
                                                                step="0.0001"
                                                                value={
                                                                    item.estimated_unit_price
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setRequestLine(
                                                                        index,
                                                                        {
                                                                            estimated_unit_price:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </div>
                                                        <div className="space-y-1">
                                                            <Label>واحد</Label>
                                                            <Input
                                                                value={
                                                                    product?.unit_name ??
                                                                    'واحد پیش‌فرض کالا'
                                                                }
                                                                disabled
                                                            />
                                                        </div>
                                                        <div className="flex items-end">
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label="حذف قلم"
                                                                disabled={
                                                                    requestForm
                                                                        .data
                                                                        .items
                                                                        .length <=
                                                                    1
                                                                }
                                                                onClick={() =>
                                                                    requestForm.setData(
                                                                        'items',
                                                                        requestForm.data.items.filter(
                                                                            (
                                                                                _,
                                                                                lineIndex,
                                                                            ) =>
                                                                                lineIndex !==
                                                                                index,
                                                                        ),
                                                                    )
                                                                }
                                                            >
                                                                <Trash2 className="size-4" />
                                                            </Button>
                                                        </div>
                                                    </div>
                                                );
                                            },
                                        )}
                                        <FieldError
                                            message={requestForm.errors.items}
                                        />
                                    </div>
                                    <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                                        <SectionHint>
                                            قیمت واردشده فقط برآورد اولیه است؛
                                            مبلغ قطعی پس از دریافت پیشنهاد
                                            تأمین‌کننده مشخص می‌شود.
                                        </SectionHint>
                                        <Button
                                            type="submit"
                                            disabled={
                                                requestForm.processing ||
                                                !requestForm.data
                                                    .warehouse_id ||
                                                requestForm.data.items.some(
                                                    (item) =>
                                                        !item.product_id ||
                                                        !item.unit_id,
                                                )
                                            }
                                        >
                                            <FilePlus2 className="size-4" />
                                            ثبت پیش‌نویس
                                        </Button>
                                    </div>
                                </form>
                            )}
                        </div>
                    </BusinessTaskSection>
                )}

                <BusinessTaskSection
                    title="فهرست درخواست‌ها"
                    description="درخواست‌های محدودهٔ دسترسی شما به همراه تأییدها، پیشنهادها و تاریخچه نمایش داده می‌شود."
                >
                    <div data-lenya-tour-target="procurement-requests">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap gap-2">
                                {[
                                    ['all', 'همه'],
                                    ['draft', 'پیش‌نویس'],
                                    ['awaiting_approval', 'در انتظار تأیید'],
                                    ['approved', 'تأییدشده'],
                                    ['sourcing', 'دریافت پیشنهاد'],
                                    ['awarded', 'منتخب'],
                                    ['converted', 'تبدیل‌شده'],
                                ].map(([value, label]) => (
                                    <Button
                                        key={value}
                                        type="button"
                                        size="sm"
                                        variant={
                                            statusFilter === value
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() => setStatusFilter(value)}
                                    >
                                        {label}
                                        {value === 'all'
                                            ? ' (' + requests.length + ')'
                                            : ' (' +
                                              (statusCounts[value] ?? 0) +
                                              ')'}
                                    </Button>
                                ))}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                ۱۰۰ درخواست اخیر در این فهرست بارگذاری می‌شود.
                            </p>
                        </div>
                        {visibleRequests.length === 0 ? (
                            <div className="rounded-2xl border border-dashed p-8 text-center">
                                <ClipboardCheck className="mx-auto mb-3 size-8 text-muted-foreground" />
                                <p className="font-semibold">
                                    درخواستی برای نمایش وجود ندارد.
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    با ثبت درخواست جدید، گردش تدارکات از همین‌جا
                                    آغاز می‌شود.
                                </p>
                            </div>
                        ) : (
                            <div className="space-y-4">
                                {visibleRequests.map((request) => (
                                    <RequestCard
                                        key={request.id}
                                        request={request}
                                        workspaceId={workspace.id}
                                        warehouses={warehouses}
                                        products={products}
                                        suppliers={suppliers}
                                        budgets={budgets}
                                        permissions={permissions}
                                        currentRole={currentRole}
                                        currentUserId={currentUserId}
                                    />
                                ))}
                            </div>
                        )}
                    </div>
                </BusinessTaskSection>

                <footer className="flex flex-wrap items-start gap-3 rounded-2xl border border-amber-500/20 bg-amber-500/5 p-4">
                    <ShieldCheck className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                    <div>
                        <p className="text-sm font-semibold">
                            کنترل بودجه و موجودی
                        </p>
                        <p className="mt-1 text-xs leading-6 text-muted-foreground">
                            تصویر موجودی در زمان ثبت درخواست فقط اطلاع‌رسانی است و
                            موجودی را رزرو یا تغییر نمی‌دهد. تعهد بودجه از هزینهٔ
                            واقعی دفترکل جداست و به‌تنهایی سند حسابداری تولید
                            نمی‌کند. دریافت کالا، ارزش‌گذاری موجودی و ثبت‌های مالی
                            پس از تبدیل، همچنان توسط سرویس سفارش خرید موجود
                            انجام می‌شوند.
                        </p>
                    </div>
                </footer>
            </main>
        </>
    );
}
