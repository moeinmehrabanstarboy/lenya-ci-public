import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import {
    ArrowRight,
    Boxes,
    Clock3,
    Factory,
    PackageCheck,
    ReceiptText,
    ScanLine,
} from 'lucide-react';
import { useState } from 'react';
import { hasGs1SupplementalMetadata } from '@/lib/universal-scanner-core.mjs';

import LiveElapsedTime from '@/components/workspaces/core/LiveElapsedTime';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    formatPersianDate,
    formatPersianDateTime,
    getTehranNowDateTime,
} from '@/lib/persian-calendar';
import { default as Card } from '@/components/workspaces/core/BusinessTaskCard';
import {
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import ManufacturingPrerequisiteGuideDialog, {
    type ManufacturingGuideStep,
} from '@/components/workspaces/manufacturing/prerequisite-guide-dialog';
import UniversalScannerDialog, {
    type ScanQueueItem,
} from '@/components/workspaces/operations/universal-scanner-dialog';

type Order = {
    id: number;
    order_number: string;
    product_id: number;
    product_name: string;
    planned_quantity: string;
    produced_quantity: string;
    allowed_scrap_percent: string;
    status: string;
    planned_start_on: string | null;
    planned_finish_on: string | null;
    started_at: string | null;
    completed_at: string | null;
    branch_id: number | null;
    schedule_status:
        | 'not_scheduled'
        | 'late'
        | 'early'
        | 'on_time'
        | 'overdue'
        | 'on_track';
    schedule_variance_days: number | null;
    schedule_revision: number;
    schedule_planned_at: string | null;
};
type ScheduleAllocation = {
    id: number;
    allocation_date: string;
    allocation_start_at: string | null;
    allocation_end_at: string | null;
    planned_minutes: string;
    sequence: number;
    operation_name: string;
    work_center_name: string;
};
type ScheduleRevision = {
    schedule_revision: number;
    action: 'planned' | 'cleared';
    planned_start_on: string | null;
    planned_finish_on: string | null;
    first_start_at: string | null;
    last_end_at: string | null;
    created_at: string;
    total_planned_minutes: string;
    allocation_count: number;
};
type Material = {
    id: number;
    product_id: number;
    product_name: string;
    sku: string;
    required_quantity: string;
    base_required_quantity: string;
    allowed_scrap_quantity: string;
    reserved_quantity: string;
    consumed_quantity: string;
    remaining_required_quantity: string;
    remaining_consumption_allowance: string;
    over_consumed_quantity: string;
    remaining_scrap_allowance: string;
    scrap_quantity: string;
    bom_level: number;
    supply_mode: 'stock' | 'manufacture';
    child_order_number: string | null;
    child_order_status: string | null;
};
type Operation = {
    id: number;
    sequence: number;
    name: string;
    status: string;
    planned_minutes: string;
    actual_minutes: string;
    elapsed_seconds: number | null;
    started_at: string | null;
    completed_at: string | null;
    work_station_id: number | null;
};
type EventRow = {
    id: number;
    event_key: string;
    from_status: string | null;
    to_status: string | null;
    occurred_at: string;
    metadata: unknown;
};
type TimeLog = {
    id: number;
    operator_user_id: number;
    operator_name: string;
    started_at: string;
    ended_at: string;
    minutes: string;
    note: string | null;
};
type OperatorOption = {
    id: number;
    name: string;
};
type OutputRow = {
    id: number;
    quantity: string;
    scrap_quantity: string;
    created_at: string;
};
type ManufacturingTraceabilityScan = {
    raw_value: string;
    quantity: string;
    format: string | null;
};
type IssueRow = {
    id: number;
    product_id: number;
    quantity: string;
    created_at: string;
};
type CostRow = {
    id: number;
    cost_type: string;
    amount: string;
    currency: string;
    ledger_entry_id: number;
    created_at: string;
};
type WipEntry = {
    id: number;
    entry_type: 'debit' | 'credit';
    quantity: string;
    unit_cost: string;
    amount: string;
    currency: string;
    source_type: string;
    source_id: number;
    ledger_entry_id: number | null;
    issue_allocation_history_complete: boolean | number | null;
    reversed_quantity: string;
    reversed_amount: string;
    remaining_reversible_quantity: string;
    remaining_reversible_amount: string;
    created_at: string;
};
type Props = {
    workspaceId: number;
    canManage: boolean;
    canViewFinance: boolean;
    canManageFinance: boolean;
    canManageFinancialReferences: boolean;
    directCostTotal: string | null;
    directCostByType: Record<string, string>;
    plannedLaborCost: string | null;
    plannedOverheadCost: string | null;
    plannedConversionCost: string | null;
    actualConversionCost: string | null;
    conversionCostVariance: string | null;
    currency: string;
    financialAccounts: { id: number; name: string; currency: string }[];
    expenseCategories: { id: number; name: string; type: string }[];
    order: Order;
    scheduleAllocations: ScheduleAllocation[];
    scheduleHistory: ScheduleRevision[];
    materials: Material[];
    events: EventRow[];
    operations: Operation[];
    operators: OperatorOption[];
    timeLogs: TimeLog[];
    outputs: OutputRow[];
    issues: IssueRow[];
    costs: CostRow[];
    wipEntries: WipEntry[];
    wipDebitTotal: string | null;
    wipCreditTotal: string | null;
    wipBalance: string | null;
    flash?: { success?: string };
};
type KeyForm = {
    idempotency_key: string;
    quantity?: string;
    warehouse_id?: string;
    product_id?: string;
};
const key = (prefix: string) =>
    globalThis.crypto?.randomUUID?.() ??
    prefix + '-' + Date.now() + '-' + Math.random().toString(36).slice(2);
const wipSourceLabels: Record<string, string> = {
    material_issue: 'مصرف مواد اولیه',
    production_output: 'دریافت محصول نهایی',
    direct_cost: 'هزینه مستقیم واقعی',
    wip_variance: 'واریانس تأییدشده WIP',
    wip_reversal: 'برگشت منبع WIP',
};

const statusLabels: Record<string, string> = {
    planned: 'برنامه‌ریزی‌شده',
    reserved: 'مواد رزروشده',
    in_progress: 'در حال اجرا',
    paused: 'متوقف',
    completed: 'تکمیل‌شده',
    cancelled: 'لغوشده',
};

function Field({
    label,
    value,
    onChange,
    type = 'text',
    required = false,
    min,
    step,
    placeholder,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    type?: string;
    required?: boolean;
    min?: string;
    step?: string;
    placeholder?: string;
}) {
    return (
        <label className="grid min-w-0 gap-1.5 text-sm">
            <span className="font-medium">{label}</span>
            {type === 'date' || type === 'datetime-local' || type === 'time' ? (
                <PersianDateInput
                    type={type as 'date' | 'datetime-local' | 'time'}
                    required={required}
                    min={min}
                    step={step}
                    placeholder={placeholder}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                />
            ) : (
                <Input
                    type={type as 'date' | 'datetime-local' | 'time'}
                    required={required}
                    min={min}
                    step={step}
                    placeholder={placeholder}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                />
            )}
        </label>
    );
}
function SelectField({
    label,
    value,
    onChange,
    options,
    required = false,
    onEmptyClick,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
    required?: boolean;
    onEmptyClick?: () => void;
}) {
    return (
        <label className="grid min-w-0 gap-1.5 text-sm">
            <span className="font-medium">{label}</span>
            <select
                required={required}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                onClick={() => {
                    if (options.length === 0) onEmptyClick?.();
                }}
                onKeyDown={(event) => {
                    if (
                        options.length === 0 &&
                        onEmptyClick &&
                        (event.key === 'Enter' || event.key === ' ')
                    ) {
                        event.preventDefault();
                        onEmptyClick();
                    }
                }}
                className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                <option value="">
                    {options.length === 0 && onEmptyClick
                        ? 'موردی ثبت نشده؛ برای راهنما کلیک کنید'
                        : 'انتخاب کنید'}
                </option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    );
}
function Empty({ children }: { children: string }) {
    return (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
            {children}
        </p>
    );
}
function sendAction(
    url: string,
    prefix: string,
    message: string,
    extraData: Record<string, string> = {},
) {
    router.post(
        url,
        { idempotency_key: key(prefix), ...extraData },
        {
            preserveScroll: true,
            onError: () => window.alert(message),
        },
    );
}

export default function ManufacturingOrderPage() {
    const props = usePage().props as unknown as Props;
    const { order } = props;
    const [wipVarianceReason, setWipVarianceReason] = useState('');
    const [stockGuideOpen, setStockGuideOpen] = useState(false);
    const [costPrerequisiteGuideOpen, setCostPrerequisiteGuideOpen] =
        useState(false);
    const [stockGuideMessage, setStockGuideMessage] = useState(
        'برای رزرو مواد، موجودی آزاد کافی در انبار سفارش ثبت نشده است.',
    );
    const [selectedWipEntryId, setSelectedWipEntryId] = useState<number | null>(
        null,
    );
    const [materialScannerOpen, setMaterialScannerOpen] = useState(false);
    const [scannerMode, setScannerMode] = useState<'material' | 'output'>(
        'material',
    );
    const [materialScanFeedback, setMaterialScanFeedback] = useState('');
    const [outputScanFeedback, setOutputScanFeedback] = useState('');
    const [outputTraceabilityKind, setOutputTraceabilityKind] = useState<
        'lot' | 'serial' | null
    >(null);
    const base = '/workspaces/' + props.workspaceId + '/manufacturing';
    const orderUrl = base + '/orders/' + order.id;

    const reserveForm = useForm<KeyForm>({
        idempotency_key: key('mfg-reserve'),
    });
    const scheduleForm = useForm({
        start_on: order.planned_start_on ?? '',
        start_time: '08:00',
        idempotency_key: key('mfg-schedule'),
    });
    const clearScheduleForm = useForm<KeyForm>({
        idempotency_key: key('mfg-schedule-clear'),
    });
    const materialForm = useForm({
        material_id: '',
        quantity: '',
        scrap_quantity: '0',
        note: '',
        idempotency_key: key('mfg-issue'),
    });
    const outputForm = useForm({
        quantity: '',
        scrap_quantity: '0',
        note: '',
        traceability: [] as ManufacturingTraceabilityScan[],
        idempotency_key: key('mfg-output'),
    });
    const operationForm = useForm({
        operation_id: '',
        action: 'start',
        idempotency_key: key('mfg-operation'),
    });
    const timeForm = useForm({
        operation_id: '',
        operator_user_id: '',
        started_at: '',
        ended_at: '',
        note: '',
        idempotency_key: key('mfg-time'),
    });
    const costForm = useForm({
        cost_type: 'labor',
        amount: '',
        financial_account_id: '',
        category_id: '',
        description: '',
        occurred_at: getTehranNowDateTime(),
        currency: props.currency,
        idempotency_key: key('mfg-cost'),
    });
    const wipReversalForm = useForm({
        quantity: '',
        amount: '',
        reason: '',
        idempotency_key: key('mfg-wip-reversal'),
    });
    const costPrerequisiteSteps: ManufacturingGuideStep[] = [
        {
            id: 'production-cost-account',
            title: 'حساب مالی فعال با ارز سفارش',
            description:
                'برای ثبت هزینه دستمزد یا سربار، حسابی فعال با ارز ' +
                props.currency +
                ' و در محدوده مجاز شعبه این سفارش لازم است. حساب نامرتبط با ارز یا شعبه در این فرم نمایش داده نمی‌شود.',
            status: props.financialAccounts.length > 0 ? 'ready' : 'missing',
            ...(props.canManageFinance && props.canViewFinance
                ? {
                      actionLabel: 'ساخت یا بررسی حساب مالی',
                      href:
                          '/workspaces/' +
                          props.workspaceId +
                          '/financial-accounts',
                  }
                : {}),
        },
        {
            id: 'production-expense-category',
            title: 'دسته هزینه فعال',
            description: props.canManageFinancialReferences
                ? 'دسته هزینه از مراجع مالی سراسری فضای کاری انتخاب می‌شود. در صورت نبود دسته فعال، آن را در دفترکل ایجاد و سپس به سفارش برگردید.'
                : 'دسته‌های مالی مرجع مشترک همه شعب هستند و ایجاد آن‌ها فقط با مجوز مالک یا مدیر فضای کاری انجام می‌شود. از مدیر بخواهید یک دسته هزینه فعال ایجاد کند.',
            status: props.expenseCategories.length > 0 ? 'ready' : 'missing',
            ...(props.canManageFinancialReferences
                ? {
                      actionLabel: 'ساخت یا بررسی دسته هزینه',
                      href: '/workspaces/' + props.workspaceId + '/ledger',
                  }
                : {}),
        },
    ];

    function planSchedule(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        scheduleForm.post(orderUrl + '/schedule', {
            preserveScroll: true,
            onSuccess: () =>
                scheduleForm.setData('idempotency_key', key('mfg-schedule')),
        });
    }

    function clearSchedule(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (
            !window.confirm(
                'برنامه این سفارش لغو شود؟ ظرفیت خطوط آزاد می‌شود؛ سفارش تولید و رزروهای انبار دست‌نخورده می‌مانند و تاریخچه برنامه‌ها حفظ می‌شود.',
            )
        ) {
            return;
        }

        clearScheduleForm.post(orderUrl + '/schedule/clear', {
            preserveScroll: true,
            onSuccess: () =>
                clearScheduleForm.setData(
                    'idempotency_key',
                    key('mfg-schedule-clear'),
                ),
        });
    }

    function reserve(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        reserveForm.post(orderUrl + '/reserve', {
            preserveScroll: true,
            onSuccess: () =>
                reserveForm.setData('idempotency_key', key('mfg-reserve')),
            onError: (errors) => {
                const message = Object.values(errors)
                    .map((value) => String(value))
                    .join(' ');
                if (
                    /موجودی ثبت‌شده|موجودی آزاد|کالا یا انبار فعال|محدوده شعبه/.test(
                        message,
                    )
                ) {
                    setStockGuideMessage(message);
                    setStockGuideOpen(true);
                }
            },
        });
    }
    function consume(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!materialForm.data.material_id) return;
        materialForm.post(
            orderUrl +
                '/materials/' +
                materialForm.data.material_id +
                '/consume',
            {
                preserveScroll: true,
                onSuccess: () => {
                    materialForm.reset('material_id', 'quantity', 'note');
                    materialForm.setData('scrap_quantity', '0');
                    materialForm.setData('idempotency_key', key('mfg-issue'));
                },
            },
        );
    }
    function recordOutput(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        outputForm.post(orderUrl + '/outputs', {
            preserveScroll: true,
            onSuccess: () => {
                outputForm.reset('quantity', 'note');
                outputForm.setData('scrap_quantity', '0');
                outputForm.setData('traceability', []);
                setOutputTraceabilityKind(null);
                setOutputScanFeedback('');
                outputForm.setData('idempotency_key', key('mfg-output'));
            },
        });
    }
    function reverseWipSource(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (selectedWipEntryId === null) return;

        wipReversalForm.post(
            orderUrl + '/wip-entries/' + selectedWipEntryId + '/reverse',
            {
                preserveScroll: true,
                onSuccess: () => {
                    wipReversalForm.reset('quantity', 'amount', 'reason');
                    wipReversalForm.setData(
                        'idempotency_key',
                        key('mfg-wip-reversal'),
                    );
                    setSelectedWipEntryId(null);
                },
            },
        );
    }

    function selectWipReversal(entry: WipEntry) {
        setSelectedWipEntryId(entry.id);
        wipReversalForm.setData(
            'quantity',
            ['production_output', 'material_issue'].includes(entry.source_type)
                ? entry.remaining_reversible_quantity
                : '',
        );
        wipReversalForm.setData(
            'amount',
            entry.source_type === 'direct_cost'
                ? entry.remaining_reversible_amount
                : '',
        );
        wipReversalForm.setData('reason', '');
        wipReversalForm.setData('idempotency_key', key('mfg-wip-reversal'));
    }
    function updateOperation(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!operationForm.data.operation_id) return;
        router.post(
            orderUrl +
                '/operations/' +
                operationForm.data.operation_id +
                '/status/' +
                operationForm.data.action,
            { idempotency_key: operationForm.data.idempotency_key },
            {
                preserveScroll: true,
                onSuccess: () => {
                    operationForm.setData(
                        'idempotency_key',
                        key('mfg-operation'),
                    );
                    operationForm.setData('operation_id', '');
                },
            },
        );
    }
    function recordTime(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!timeForm.data.operation_id) return;
        timeForm.post(
            orderUrl + '/operations/' + timeForm.data.operation_id + '/time',
            {
                preserveScroll: true,
                onSuccess: () => {
                    timeForm.reset(
                        'operation_id',
                        'operator_user_id',
                        'started_at',
                        'ended_at',
                        'note',
                    );
                    timeForm.setData('idempotency_key', key('mfg-time'));
                },
            },
        );
    }
    function recordCost(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        costForm.post(orderUrl + '/direct-costs', {
            preserveScroll: true,
            onSuccess: () => {
                costForm.reset('amount', 'description');
                costForm.setData('idempotency_key', key('mfg-cost'));
            },
        });
    }

    const remaining = (material: Material) =>
        material.remaining_consumption_allowance;

    const quantityUnits = (value: string): number => {
        const normalized = value.trim();
        if (!/^\d+(?:\.\d{1,4})?$/u.test(normalized)) return 0;
        const [whole, fraction = ''] = normalized.split('.');
        return Number(whole) * 10000 + Number((fraction + '0000').slice(0, 4));
    };

    const formatQuantityUnits = (value: number): string => {
        const safe = Math.max(0, Math.floor(value));
        return (
            Math.floor(safe / 10000) +
            '.' +
            String(safe % 10000).padStart(4, '0')
        );
    };

    function applyScannedMaterials(items: ScanQueueItem[]): void {
        if (items.some((item) => hasGs1SupplementalMetadata(item.gs1))) {
            setMaterialScanFeedback(
                'این اسکن داده تکمیلی GS1 مانند بچ، سریال یا تاریخ انقضا دارد؛ فرم مصرف فعلی آن را ذخیره نمی‌کند و هیچ مقداری اعمال نشد.',
            );
            setMaterialScannerOpen(false);
            return;
        }

        const matches = new Map<number, ScanQueueItem>();
        for (const item of items) {
            if (item.status !== 'matched' || !item.productId) continue;
            const materialId = Number(item.productId);
            if (Number.isSafeInteger(materialId) && materialId > 0) {
                matches.set(materialId, item);
            }
        }

        if (matches.size !== 1) {
            setMaterialScanFeedback(
                matches.size > 1
                    ? 'فرم مصرف هر بار یک ماده را ثبت می‌کند. مواد متفاوت را جداگانه اسکن و ثبت کنید.'
                    : 'هیچ ماده قابل‌مصرفی در همین سفارش شناسایی نشد.',
            );
            setMaterialScannerOpen(false);
            return;
        }

        const [materialId, scanned] = [...matches.entries()][0];
        const material = props.materials.find((row) => row.id === materialId);
        if (!material || material.supply_mode !== 'stock') {
            setMaterialScanFeedback(
                'این ماده از نوع تأمین انباریِ قابل برداشت در این سفارش نیست.',
            );
            setMaterialScannerOpen(false);
            return;
        }

        const remainingAllowance = quantityUnits(
            material.remaining_consumption_allowance,
        );
        const remainingReserved = quantityUnits(material.reserved_quantity);
        const latestRemaining = scanned.remainingQuantity
            ? quantityUnits(scanned.remainingQuantity)
            : remainingAllowance;
        const available = Math.min(
            remainingAllowance,
            remainingReserved,
            latestRemaining,
        );
        const requested = quantityUnits(scanned.quantity) || 10000;
        const accepted = Math.min(requested, available);

        if (accepted <= 0) {
            setMaterialScanFeedback(
                'برای این ماده رزرو قابل‌مصرفی باقی نمانده است.',
            );
            setMaterialScannerOpen(false);
            return;
        }

        materialForm.setData('material_id', String(material.id));
        materialForm.setData('quantity', formatQuantityUnits(accepted));
        setMaterialScanFeedback(
            'ماده «' +
                material.product_name +
                '» به فرم مصرف منتقل شد. مقدار از مانده رزرو و سقف مصوب بیشتر نمی‌شود؛ ضایعات و یادداشت را بازبینی و مصرف را جداگانه ثبت کنید.' +
                (accepted < requested
                    ? ' مقدار اسکن‌شده به سقف مجاز محدود شد.'
                    : ''),
        );
        setMaterialScannerOpen(false);
    }

    function applyScannedOutputTraceability(items: ScanQueueItem[]): void {
        const supportedAis = new Set([
            '01',
            '02',
            '03',
            '10',
            '11',
            '13',
            '15',
            '16',
            '17',
            '21',
        ]);
        const additions: ManufacturingTraceabilityScan[] = [];
        const kinds = new Set<'lot' | 'serial'>();
        let invalid = 0;

        for (const item of items) {
            if (
                item.status !== 'matched' ||
                Number(item.productId) !== Number(order.product_id)
            ) {
                invalid += 1;
                continue;
            }

            const gs1 = item.gs1 ?? {};
            const hasGtin = Boolean(gs1['01'] || gs1['02'] || gs1['03']);
            const hasLotOrSerial = Boolean(gs1['10'] || gs1['21']);
            const hasUnsupportedAi = Object.keys(gs1).some(
                (ai) => !supportedAis.has(ai),
            );
            const rawValue =
                item.scannedCodes?.[0]?.value ?? item.lastBarcode ?? '';
            if (!hasGtin || !hasLotOrSerial || hasUnsupportedAi || !rawValue) {
                invalid += 1;
                continue;
            }

            const serial = typeof gs1['21'] === 'string' && gs1['21'] !== '';
            kinds.add(serial ? 'serial' : 'lot');
            additions.push({
                raw_value: rawValue,
                quantity: serial ? '1.0000' : String(item.quantity || '1.0000'),
                format: item.scannedCodes?.[0]?.format ?? item.format ?? null,
            });
        }

        if (
            invalid > 0 ||
            additions.length !== items.length ||
            additions.length === 0 ||
            kinds.size !== 1 ||
            (outputTraceabilityKind !== null &&
                !kinds.has(outputTraceabilityKind))
        ) {
            setOutputScanFeedback(
                'همه اسکن‌ها باید محصول نهایی همین سفارش و شناسه GS1 دارای GTIN و بچ یا سریال هم‌نوع باشند؛ هیچ تغییری اعمال نشد.',
            );
            setMaterialScannerOpen(false);
            return;
        }

        const combined = [...outputForm.data.traceability, ...additions];
        const quantity = combined.reduce(
            (sum, item) => sum + quantityUnits(item.quantity),
            0,
        );
        const remaining = Math.max(
            0,
            quantityUnits(order.planned_quantity) -
                quantityUnits(order.produced_quantity),
        );
        if (quantity <= 0 || quantity > remaining) {
            setOutputScanFeedback(
                'جمع مقدار بچ‌ها و سریال‌های اسکن‌شده از مانده قابل تولید سفارش بیشتر است؛ هیچ مقداری اعمال نشد.',
            );
            setMaterialScannerOpen(false);
            return;
        }

        outputForm.setData('traceability', combined);
        setOutputTraceabilityKind([...kinds][0]);
        outputForm.setData('quantity', formatQuantityUnits(quantity));
        setOutputScanFeedback(
            additions.length.toLocaleString('fa-IR') +
                ' شناسه بچ/سریال به رسید محصول نهایی اضافه شد. مقدار با جمع اسکن‌ها هماهنگ شد؛ رسید را بازبینی و جداگانه ثبت کنید.',
        );
        setMaterialScannerOpen(false);
    }

    const totalProduced = Number(order.produced_quantity);
    const planned = Number(order.planned_quantity);
    const progress =
        planned > 0 ? Math.min(100, (totalProduced / planned) * 100) : 0;

    return (
        <>
            <Head title={'سفارش تولید ' + order.order_number} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--manufacturing mx-auto max-w-7xl min-w-0 space-y-6 p-4 pb-12 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                                    title={<>{order.order_number}</>}
                                    description={<>{order.product_name} · سفارش برنامه‌ریزی‌شده برای{' '}
                                        {order.planned_quantity}</>}
                                    backAction={<>
                <Link
                                        href={base}
                                        className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                    >
                                        <ArrowRight className="size-4" />
                                        بازگشت به تولید
                                    </Link>
                </>}
                                    dataTourTarget="manufacturing-order-overview"
                                    actions={<>
                <div className="flex flex-wrap items-center gap-2">
                                        <Factory className="size-6 text-primary" />
                                        
                                        <Badge
                                            variant={
                                                order.status === 'completed'
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {statusLabels[order.status] ?? order.status}
                                        </Badge>
                                    </div>
                </>}
                                ></PageContextHeader>

                {props.flash?.success && (
                    <p
                        role="status"
                        className="rounded-lg border border-emerald-500/30 bg-emerald-500/5 px-4 py-3 text-sm"
                    >
                        {props.flash.success}
                    </p>
                )}

                <div
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    data-lenya-tour-target="manufacturing-order-progress"
                >
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                برنامه تولید
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {order.planned_quantity}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                تولید ثبت‌شده
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {order.produced_quantity}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                وضعیت زمان‌بندی
                            </p>
                            <Badge
                                className="mt-2"
                                variant={
                                    order.schedule_status === 'late' ||
                                    order.schedule_status === 'overdue'
                                        ? 'destructive'
                                        : order.schedule_status === 'early' ||
                                            order.schedule_status === 'on_time'
                                          ? 'default'
                                          : 'secondary'
                                }
                            >
                                {
                                    {
                                        not_scheduled: 'بدون موعد',
                                        late: 'اتمام با تأخیر',
                                        early: 'اتمام زودتر',
                                        on_time: 'اتمام به‌موقع',
                                        overdue: 'عقب‌افتاده',
                                        on_track: 'طبق برنامه',
                                    }[order.schedule_status]
                                }
                            </Badge>
                            {order.schedule_variance_days !== null && (
                                <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                    {order.schedule_variance_days === 0
                                        ? 'بدون انحراف'
                                        : order.schedule_variance_days > 0
                                          ? order.schedule_variance_days.toLocaleString(
                                                'fa-IR',
                                            ) + ' روز تأخیر'
                                          : Math.abs(
                                                order.schedule_variance_days,
                                            ).toLocaleString('fa-IR') +
                                            ' روز زودتر'}
                                </p>
                            )}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                پیشرفت تعداد
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {progress.toLocaleString('fa-IR', {
                                    maximumFractionDigits: 1,
                                })}
                                %
                            </p>
                            <div className="mt-2 h-2 overflow-hidden rounded-full bg-muted">
                                <div
                                    className="h-full rounded-full bg-primary"
                                    style={{ width: progress + '%' }}
                                />
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <Card data-lenya-tour-target="manufacturing-order-schedule">
                    <CardHeader>
                        <CardTitle>برنامه عملیات بر اساس تقویم ظرفیت</CardTitle>
                        <CardDescription>
                            هر عملیات به ترتیب گردش تولید، روی روزهای کاری و
                            ظرفیت آزاد مرکز مربوط تخصیص می‌یابد. برنامه قبلی
                            به‌صورت نسخه تاریخی حفظ می‌شود.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {order.schedule_revision > 0 && (
                            <div className="space-y-1">
                                <p className="text-xs text-muted-foreground">
                                    نسخه برنامه{' '}
                                    {order.schedule_revision.toLocaleString(
                                        'fa-IR',
                                    )}
                                    {order.schedule_planned_at
                                        ? ' · آخرین تغییر ' +
                                          formatPersianDateTime(
                                              order.schedule_planned_at,
                                          )
                                        : ''}
                                    {order.planned_finish_on
                                        ? ' · پایان برنامه‌ای ' +
                                          formatPersianDate(
                                              order.planned_finish_on,
                                          )
                                        : ''}
                                </p>
                                {props.scheduleHistory.find(
                                    (revision) =>
                                        revision.schedule_revision ===
                                        order.schedule_revision,
                                )?.action === 'cleared' && (
                                    <Badge variant="outline">
                                        برنامه لغو شده و ظرفیت خطوط آزاد است
                                    </Badge>
                                )}
                            </div>
                        )}
                        {props.canManage &&
                            ['planned', 'reserved'].includes(order.status) && (
                                <form
                                    onSubmit={planSchedule}
                                    className="flex flex-wrap items-end gap-3"
                                >
                                    <div className="w-full max-w-xs">
                                        <Field
                                            label="شروع برنامه"
                                            type="date"
                                            value={scheduleForm.data.start_on}
                                            onChange={(value) =>
                                                scheduleForm.setData(
                                                    'start_on',
                                                    value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div className="w-full max-w-[10rem]">
                                        <Field
                                            label="ساعت شروع"
                                            type="time"
                                            value={scheduleForm.data.start_time}
                                            onChange={(value) =>
                                                scheduleForm.setData(
                                                    'start_time',
                                                    value,
                                                )
                                            }
                                        />
                                    </div>
                                    <Button
                                        disabled={
                                            scheduleForm.processing ||
                                            props.operations.length === 0
                                        }
                                    >
                                        {scheduleForm.processing
                                            ? 'در حال برنامه‌ریزی…'
                                            : order.schedule_revision > 0
                                              ? 'بازبرنامه‌ریزی با ظرفیت فعلی'
                                              : 'تخصیص عملیات به ظرفیت خطوط'}
                                    </Button>
                                    <InputError
                                        message={
                                            scheduleForm.errors.start_on ||
                                            scheduleForm.errors.start_time ||
                                            (
                                                scheduleForm.errors as unknown as Record<
                                                    string,
                                                    string | undefined
                                                >
                                            ).schedule ||
                                            (
                                                scheduleForm.errors as unknown as Record<
                                                    string,
                                                    string | undefined
                                                >
                                            ).operations ||
                                            scheduleForm.errors.idempotency_key
                                        }
                                    />
                                </form>
                            )}
                        {props.canManage &&
                            ['planned', 'reserved'].includes(order.status) &&
                            props.scheduleAllocations.length > 0 && (
                                <form
                                    onSubmit={clearSchedule}
                                    className="flex flex-wrap items-center gap-2"
                                >
                                    <Button
                                        type="submit"
                                        size="sm"
                                        variant="outline"
                                        disabled={clearScheduleForm.processing}
                                    >
                                        {clearScheduleForm.processing
                                            ? 'در حال آزادسازی…'
                                            : 'لغو برنامه و آزادسازی ظرفیت خطوط'}
                                    </Button>
                                    <InputError
                                        message={
                                            clearScheduleForm.errors
                                                .idempotency_key ||
                                            (
                                                clearScheduleForm.errors as unknown as Record<
                                                    string,
                                                    string | undefined
                                                >
                                            ).schedule ||
                                            (
                                                clearScheduleForm.errors as unknown as Record<
                                                    string,
                                                    string | undefined
                                                >
                                            ).order
                                        }
                                    />
                                </form>
                            )}
                        {props.scheduleAllocations.length === 0 ? (
                            <Empty>
                                برای این سفارش هنوز برنامه ظرفیت ثبت نشده است.
                            </Empty>
                        ) : (
                            <div
                                role="region"
                                aria-label="جدول‌های برنامه و مواد سفارش تولید؛ پیمایش افقی"
                                tabIndex={0}
                                className="overflow-x-auto"
                            >
                                <table className="w-full min-w-[560px] text-sm">
                                    <thead className="bg-muted/50 text-right">
                                        <tr>
                                            <th className="px-3 py-2">تاریخ</th>
                                            <th className="px-3 py-2">
                                                عملیات
                                            </th>
                                            <th className="px-3 py-2">
                                                مرکز تولید
                                            </th>
                                            <th className="px-3 py-2">
                                                زمان تخصیص‌یافته
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {props.scheduleAllocations.map(
                                            (allocation) => (
                                                <tr key={allocation.id}>
                                                    <td className="px-3 py-2 tabular-nums">
                                                        <span>
                                                            {
                                                                allocation.allocation_date
                                                            }
                                                        </span>
                                                        {allocation.allocation_start_at &&
                                                            allocation.allocation_end_at && (
                                                                <span
                                                                    className="block text-xs text-muted-foreground"
                                                                    dir="ltr"
                                                                >
                                                                    {allocation.allocation_start_at.slice(
                                                                        11,
                                                                        16,
                                                                    )}
                                                                    {' – '}
                                                                    {allocation.allocation_end_at.slice(
                                                                        11,
                                                                        16,
                                                                    )}
                                                                </span>
                                                            )}
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        {allocation.sequence.toLocaleString(
                                                            'fa-IR',
                                                        )}{' '}
                                                        ·{' '}
                                                        {
                                                            allocation.operation_name
                                                        }
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        {
                                                            allocation.work_center_name
                                                        }
                                                    </td>
                                                    <td className="px-3 py-2 tabular-nums">
                                                        {Number(
                                                            allocation.planned_minutes,
                                                        ).toLocaleString(
                                                            'fa-IR',
                                                        )}{' '}
                                                        دقیقه
                                                    </td>
                                                </tr>
                                            ),
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        {props.scheduleHistory.length > 1 && (
                            <details className="rounded-lg border p-3">
                                <summary className="cursor-pointer text-sm font-medium">
                                    مشاهده تاریخچه بازبرنامه‌ریزی‌ها (
                                    {(
                                        props.scheduleHistory.length - 1
                                    ).toLocaleString('fa-IR')}{' '}
                                    نسخه پیشین)
                                </summary>
                                <div className="mt-3 space-y-2">
                                    {props.scheduleHistory
                                        .filter(
                                            (revision) =>
                                                revision.schedule_revision !==
                                                order.schedule_revision,
                                        )
                                        .map((revision) => (
                                            <div
                                                key={revision.schedule_revision}
                                                className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-muted/30 p-3 text-xs"
                                            >
                                                <span className="font-medium">
                                                    نسخه{' '}
                                                    {revision.schedule_revision.toLocaleString(
                                                        'fa-IR',
                                                    )}
                                                    {' · '}
                                                    {revision.action ===
                                                    'cleared'
                                                        ? 'برنامه لغو و ظرفیت آزاد شد'
                                                        : (revision.planned_start_on
                                                              ? formatPersianDate(
                                                                    revision.planned_start_on,
                                                                )
                                                              : '—') +
                                                          ' تا ' +
                                                          (revision.planned_finish_on
                                                              ? formatPersianDate(
                                                                    revision.planned_finish_on,
                                                                )
                                                              : '—')}
                                                    {revision.first_start_at &&
                                                        revision.last_end_at && (
                                                            <span
                                                                className="block pt-1 text-[11px] text-muted-foreground"
                                                                dir="ltr"
                                                            >
                                                                {revision.first_start_at.slice(
                                                                    11,
                                                                    16,
                                                                )}
                                                                {' – '}
                                                                {revision.last_end_at.slice(
                                                                    11,
                                                                    16,
                                                                )}
                                                            </span>
                                                        )}
                                                </span>
                                                <span className="text-muted-foreground tabular-nums">
                                                    {Number(
                                                        revision.total_planned_minutes,
                                                    ).toLocaleString(
                                                        'fa-IR',
                                                    )}{' '}
                                                    دقیقه
                                                    {' · '}
                                                    {revision.allocation_count.toLocaleString(
                                                        'fa-IR',
                                                    )}{' '}
                                                    تخصیص
                                                    {' · '}
                                                    {formatPersianDateTime(
                                                        revision.created_at,
                                                    )}
                                                </span>
                                            </div>
                                        ))}
                                </div>
                            </details>
                        )}
                    </CardContent>
                </Card>

                {props.canManage &&
                    order.status !== 'completed' &&
                    order.status !== 'cancelled' && (
                        <Card>
                            <CardHeader>
                                <CardTitle>گردش وضعیت سفارش</CardTitle>
                                <CardDescription>
                                    هر انتقال وضعیت دارای شناسه یکتا است و سوابق
                                    قبلی سفارش حذف نمی‌شوند.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="flex flex-wrap gap-2">
                                {order.status === 'planned' && (
                                    <form
                                        onSubmit={reserve}
                                        className="flex flex-wrap items-center gap-2"
                                    >
                                        <Button
                                            disabled={reserveForm.processing}
                                        >
                                            رزرو مواد از موجودی واقعی
                                        </Button>
                                        <InputError
                                            message={
                                                reserveForm.errors.quantity ||
                                                reserveForm.errors
                                                    .warehouse_id ||
                                                reserveForm.errors.product_id ||
                                                reserveForm.errors
                                                    .idempotency_key
                                            }
                                        />
                                    </form>
                                )}
                                {order.status === 'reserved' && (
                                    <Button
                                        onClick={() =>
                                            sendAction(
                                                orderUrl + '/status/start',
                                                'mfg-start',
                                                'شروع سفارش انجام نشد.',
                                            )
                                        }
                                    >
                                        شروع تولید
                                    </Button>
                                )}
                                {order.status === 'in_progress' && (
                                    <>
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                sendAction(
                                                    orderUrl + '/status/pause',
                                                    'mfg-pause',
                                                    'توقف سفارش انجام نشد.',
                                                )
                                            }
                                        >
                                            توقف موقت
                                        </Button>
                                        {props.canManageFinance &&
                                            Number(props.wipBalance ?? '0') >
                                                0 && (
                                                <div className="w-full max-w-xl">
                                                    <Field
                                                        label="دلیل تسویه واریانس WIP"
                                                        value={
                                                            wipVarianceReason
                                                        }
                                                        onChange={
                                                            setWipVarianceReason
                                                        }
                                                        placeholder="مثلاً مصرف مازاد مواد پس از خروجی نهایی"
                                                        required
                                                    />
                                                </div>
                                            )}
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                sendAction(
                                                    orderUrl +
                                                        '/status/complete',
                                                    'mfg-complete',
                                                    'تکمیل سفارش انجام نشد.',
                                                    {
                                                        wip_variance_reason:
                                                            wipVarianceReason,
                                                    },
                                                )
                                            }
                                        >
                                            تکمیل سفارش
                                        </Button>
                                    </>
                                )}
                                {order.status === 'paused' && (
                                    <Button
                                        onClick={() =>
                                            sendAction(
                                                orderUrl + '/status/resume',
                                                'mfg-resume',
                                                'ادامه سفارش انجام نشد.',
                                            )
                                        }
                                    >
                                        ادامه تولید
                                    </Button>
                                )}
                                {[
                                    'planned',
                                    'reserved',
                                    'in_progress',
                                    'paused',
                                ].includes(order.status) && (
                                    <Button
                                        variant="destructive"
                                        onClick={() => {
                                            if (
                                                window.confirm(
                                                    'سفارش لغو و رزروهای باقی‌مانده آزاد شود؟',
                                                )
                                            )
                                                sendAction(
                                                    orderUrl + '/status/cancel',
                                                    'mfg-cancel',
                                                    'لغو سفارش انجام نشد.',
                                                );
                                        }}
                                    >
                                        لغو سفارش
                                    </Button>
                                )}
                            </CardContent>
                        </Card>
                    )}

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Boxes className="size-4" />
                            مواد موردنیاز و مصرف واقعی
                        </CardTitle>
                        <CardDescription>
                            نیاز خالص از فرمول محاسبه می‌شود؛ سقف برداشت شامل
                            ضایعات مجاز است و مانده رزروشده پس از تکمیل آزاد
                            می‌شود.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {props.materials.length === 0 ? (
                            <Empty>مواد این سفارش ثبت نشده‌اند.</Empty>
                        ) : (
                            <div
                                role="region"
                                aria-label="جدول‌های برنامه و مواد سفارش تولید 2؛ پیمایش افقی"
                                tabIndex={0}
                                className="overflow-x-auto rounded-lg border"
                            >
                                <table className="w-full min-w-[800px] text-right text-sm">
                                    <thead className="bg-muted/50">
                                        <tr>
                                            {[
                                                'ماده',
                                                'روش تأمین / سفارش فرزند',
                                                'سطح BOM',
                                                'نیاز خالص',
                                                'رزرو مانده',
                                                'برداشت از انبار',
                                                'مانده / مازاد',
                                                'ضایعات',
                                            ].map((v) => (
                                                <th
                                                    key={v}
                                                    className="px-3 py-3 font-medium text-muted-foreground"
                                                >
                                                    {v}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {props.materials.map((material) => (
                                            <tr key={material.id}>
                                                <td className="px-3 py-3">
                                                    <strong>
                                                        {material.product_name}
                                                    </strong>
                                                    <span className="mr-2 text-xs text-muted-foreground">
                                                        {material.sku}
                                                    </span>
                                                </td>
                                                <td className="px-3 py-3">
                                                    {material.supply_mode ===
                                                    'manufacture' ? (
                                                        <div className="space-y-1">
                                                            <Badge variant="outline">
                                                                ساخت داخل
                                                            </Badge>
                                                            <p className="text-xs text-muted-foreground">
                                                                {material.child_order_number ??
                                                                    'سفارش فرزند ثبت نشده'}
                                                                {material.child_order_status
                                                                    ? ` · ${statusLabels[material.child_order_status] ?? material.child_order_status}`
                                                                    : ''}
                                                            </p>
                                                        </div>
                                                    ) : (
                                                        <Badge variant="secondary">
                                                            تأمین از انبار
                                                        </Badge>
                                                    )}
                                                </td>
                                                <td className="px-3 py-3">
                                                    {material.bom_level.toLocaleString(
                                                        'fa-IR',
                                                    )}
                                                </td>
                                                <td className="px-3 py-3 tabular-nums">
                                                    <div>
                                                        {
                                                            material.base_required_quantity
                                                        }
                                                    </div>
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        سقف برداشت:{' '}
                                                        {
                                                            material.required_quantity
                                                        }
                                                    </p>
                                                </td>
                                                <td className="px-3 py-3 tabular-nums">
                                                    {material.reserved_quantity}
                                                </td>
                                                <td className="px-3 py-3 tabular-nums">
                                                    {material.consumed_quantity}
                                                </td>
                                                <td className="px-3 py-3">
                                                    {material.over_consumed_quantity !==
                                                    '0.0000' ? (
                                                        <Badge variant="destructive">
                                                            مازاد{' '}
                                                            {
                                                                material.over_consumed_quantity
                                                            }
                                                        </Badge>
                                                    ) : (
                                                        <span className="text-muted-foreground">
                                                            {
                                                                material.remaining_required_quantity
                                                            }
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-3 py-3 tabular-nums">
                                                    <div>
                                                        {
                                                            material.scrap_quantity
                                                        }{' '}
                                                        /{' '}
                                                        {
                                                            material.allowed_scrap_quantity
                                                        }
                                                    </div>
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        مانده مجاز:{' '}
                                                        {
                                                            material.remaining_scrap_allowance
                                                        }
                                                    </p>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        {materialScanFeedback ? (
                            <p
                                role="status"
                                aria-live="polite"
                                className="rounded-lg border bg-muted/40 p-3 text-sm"
                            >
                                {materialScanFeedback}
                            </p>
                        ) : null}
                        {props.canManage && order.status === 'in_progress' && (
                            <form
                                onSubmit={consume}
                                className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-5"
                            >
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="sm:col-span-2 lg:col-span-5"
                                    disabled={
                                        materialForm.processing ||
                                        props.materials.length === 0
                                    }
                                    onClick={() => {
                                        setScannerMode('material');
                                        setMaterialScanFeedback('');
                                        setMaterialScannerOpen(true);
                                    }}
                                >
                                    <ScanLine aria-hidden="true" />
                                    انتخاب ماده و مقدار با اسکن پیوسته
                                </Button>
                                <SelectField
                                    label="ماده مصرف‌شده"
                                    required
                                    value={materialForm.data.material_id}
                                    onChange={(v) =>
                                        materialForm.setData('material_id', v)
                                    }
                                    options={props.materials
                                        .filter((m) => Number(remaining(m)) > 0)
                                        .map((m) => ({
                                            value: String(m.id),
                                            label:
                                                m.product_name +
                                                ' · سقف برداشت باقی‌مانده ' +
                                                remaining(m),
                                        }))}
                                />
                                <Field
                                    label="مقدار مصرف"
                                    type="number"
                                    required
                                    min="0.0001"
                                    step="0.0001"
                                    value={materialForm.data.quantity}
                                    onChange={(v) =>
                                        materialForm.setData('quantity', v)
                                    }
                                />
                                <Field
                                    label="ضایعات از مقدار مصرف"
                                    type="number"
                                    min="0"
                                    step="0.0001"
                                    value={materialForm.data.scrap_quantity}
                                    onChange={(v) =>
                                        materialForm.setData(
                                            'scrap_quantity',
                                            v,
                                        )
                                    }
                                />
                                <Field
                                    label="یادداشت"
                                    value={materialForm.data.note}
                                    onChange={(v) =>
                                        materialForm.setData('note', v)
                                    }
                                />
                                <div className="flex items-end">
                                    <Button
                                        disabled={
                                            materialForm.processing ||
                                            props.materials.length === 0
                                        }
                                    >
                                        ثبت مصرف مواد
                                    </Button>
                                </div>
                                <InputError
                                    message={
                                        materialForm.errors.quantity ||
                                        materialForm.errors.scrap_quantity ||
                                        materialForm.errors.idempotency_key
                                    }
                                />
                            </form>
                        )}
                    </CardContent>
                </Card>

                <div className="grid gap-5 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <PackageCheck className="size-4" />
                                رسید محصول نهایی
                            </CardTitle>
                            <CardDescription>
                                رسید تولید به‌صورت حرکت ورودی موجودی ثبت می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {props.outputs.length === 0 ? (
                                <Empty>هنوز رسید محصولی ثبت نشده است.</Empty>
                            ) : (
                                props.outputs.map((output) => (
                                    <div
                                        key={output.id}
                                        className="flex justify-between gap-3 border-b py-2 text-sm"
                                    >
                                        <span>
                                            {formatPersianDateTime(
                                                output.created_at,
                                            )}
                                        </span>
                                        <strong>
                                            مقدار {output.quantity} · ضایعات{' '}
                                            {output.scrap_quantity}
                                        </strong>
                                    </div>
                                ))
                            )}
                            {props.canManage &&
                                order.status === 'in_progress' && (
                                    <form
                                        onSubmit={recordOutput}
                                        className="grid gap-3 sm:grid-cols-2"
                                    >
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="sm:col-span-2"
                                            disabled={outputForm.processing}
                                            onClick={() => {
                                                setScannerMode('output');
                                                setOutputScanFeedback('');
                                                setMaterialScannerOpen(true);
                                            }}
                                        >
                                            <ScanLine aria-hidden="true" />
                                            اسکن بچ و سریال محصول نهایی
                                        </Button>
                                        {outputScanFeedback ? (
                                            <p
                                                role="status"
                                                aria-live="polite"
                                                className="rounded-lg border bg-muted/40 p-3 text-sm sm:col-span-2"
                                            >
                                                {outputScanFeedback}
                                            </p>
                                        ) : null}
                                        <Field
                                            label="مقدار محصول سالم"
                                            value={outputForm.data.quantity}
                                            onChange={(v) =>
                                                outputForm.setData(
                                                    'quantity',
                                                    v,
                                                )
                                            }
                                            type="number"
                                            min="0.0001"
                                            step="0.0001"
                                            required
                                        />
                                        <Field
                                            label="ضایعات محصول"
                                            value={
                                                outputForm.data.scrap_quantity
                                            }
                                            onChange={(v) =>
                                                outputForm.setData(
                                                    'scrap_quantity',
                                                    v,
                                                )
                                            }
                                            type="number"
                                            min="0"
                                            step="0.0001"
                                        />
                                        <div className="sm:col-span-2">
                                            <Field
                                                label="یادداشت"
                                                value={outputForm.data.note}
                                                onChange={(v) =>
                                                    outputForm.setData(
                                                        'note',
                                                        v,
                                                    )
                                                }
                                            />
                                        </div>
                                        <Button
                                            disabled={outputForm.processing}
                                        >
                                            ثبت رسید تولید
                                        </Button>
                                        <InputError
                                            message={
                                                outputForm.errors.quantity ||
                                                outputForm.errors
                                                    .idempotency_key
                                            }
                                        />
                                    </form>
                                )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <WorkflowIcon />
                                مراحل خط تولید
                            </CardTitle>
                            <CardDescription>
                                ثبت شروع، پایان و زمان واقعی هر ایستگاه کاری.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {props.operations.length === 0 ? (
                                <Empty>
                                    برای نسخه فرمول، مرحله عملیاتی تعریف نشده
                                    است.
                                </Empty>
                            ) : (
                                props.operations.map((operation) => (
                                    <div
                                        key={operation.id}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                {operation.sequence.toLocaleString(
                                                    'fa-IR',
                                                )}
                                                . {operation.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                برنامه{' '}
                                                {operation.planned_minutes}{' '}
                                                دقیقه · واقعی{' '}
                                                {operation.actual_minutes} دقیقه
                                            </p>
                                            {operation.elapsed_seconds !==
                                                null && (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    زمان سپری‌شده:{' '}
                                                    <LiveElapsedTime
                                                        initialSeconds={
                                                            operation.elapsed_seconds
                                                        }
                                                        running={
                                                            operation.status ===
                                                                'in_progress' &&
                                                            order.status ===
                                                                'in_progress'
                                                        }
                                                    />
                                                </p>
                                            )}
                                        </div>
                                        <Badge
                                            variant={
                                                operation.status === 'completed'
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {statusLabels[operation.status] ??
                                                operation.status}
                                        </Badge>
                                    </div>
                                ))
                            )}
                            {props.canManage &&
                                order.status === 'in_progress' &&
                                props.operations.some(
                                    (operation) =>
                                        operation.status === 'planned' ||
                                        operation.status === 'in_progress',
                                ) && (
                                    <>
                                        <form
                                            onSubmit={updateOperation}
                                            className="grid gap-3 sm:grid-cols-3"
                                        >
                                            <SelectField
                                                label="مرحله"
                                                required
                                                value={
                                                    operationForm.data
                                                        .operation_id
                                                }
                                                onChange={(v) =>
                                                    operationForm.setData(
                                                        'operation_id',
                                                        v,
                                                    )
                                                }
                                                options={props.operations
                                                    .filter(
                                                        (op) =>
                                                            op.status !==
                                                            'completed',
                                                    )
                                                    .map((op) => ({
                                                        value: String(op.id),
                                                        label:
                                                            op.sequence +
                                                            ' · ' +
                                                            op.name,
                                                    }))}
                                            />
                                            <SelectField
                                                label="عملیات"
                                                value={
                                                    operationForm.data.action
                                                }
                                                onChange={(v) =>
                                                    operationForm.setData(
                                                        'action',
                                                        v,
                                                    )
                                                }
                                                options={[
                                                    {
                                                        value: 'start',
                                                        label: 'شروع مرحله',
                                                    },
                                                    {
                                                        value: 'complete',
                                                        label: 'اتمام مرحله',
                                                    },
                                                ]}
                                            />
                                            <div className="flex items-end">
                                                <Button
                                                    disabled={
                                                        operationForm.processing
                                                    }
                                                >
                                                    ثبت وضعیت مرحله
                                                </Button>
                                            </div>
                                        </form>
                                        <form
                                            onSubmit={recordTime}
                                            className="grid gap-3 border-t pt-4 sm:grid-cols-2"
                                        >
                                            <SelectField
                                                label="مرحله برای ثبت زمان"
                                                required
                                                value={
                                                    timeForm.data.operation_id
                                                }
                                                onChange={(v) =>
                                                    timeForm.setData(
                                                        'operation_id',
                                                        v,
                                                    )
                                                }
                                                options={props.operations
                                                    .filter(
                                                        (op) =>
                                                            op.status ===
                                                                'in_progress' ||
                                                            op.status ===
                                                                'completed',
                                                    )
                                                    .map((op) => ({
                                                        value: String(op.id),
                                                        label: op.name,
                                                    }))}
                                            />
                                            <SelectField
                                                label="اپراتور"
                                                required
                                                value={
                                                    timeForm.data
                                                        .operator_user_id
                                                }
                                                onChange={(v) =>
                                                    timeForm.setData(
                                                        'operator_user_id',
                                                        v,
                                                    )
                                                }
                                                options={props.operators.map(
                                                    (operator) => ({
                                                        value: String(
                                                            operator.id,
                                                        ),
                                                        label: operator.name,
                                                    }),
                                                )}
                                            />
                                            <Field
                                                label="زمان شروع"
                                                value={timeForm.data.started_at}
                                                onChange={(v) =>
                                                    timeForm.setData(
                                                        'started_at',
                                                        v,
                                                    )
                                                }
                                                type="datetime-local"
                                                required
                                            />
                                            <Field
                                                label="زمان پایان"
                                                value={timeForm.data.ended_at}
                                                onChange={(v) =>
                                                    timeForm.setData(
                                                        'ended_at',
                                                        v,
                                                    )
                                                }
                                                type="datetime-local"
                                                required
                                            />
                                            <div className="sm:col-span-2">
                                                <Field
                                                    label="یادداشت"
                                                    value={timeForm.data.note}
                                                    onChange={(v) =>
                                                        timeForm.setData(
                                                            'note',
                                                            v,
                                                        )
                                                    }
                                                />
                                            </div>
                                            <Button
                                                disabled={timeForm.processing}
                                            >
                                                ثبت زمان اپراتور
                                            </Button>
                                        </form>
                                    </>
                                )}
                        </CardContent>
                    </Card>
                </div>

                {props.canManageFinance && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <ReceiptText className="size-4" />
                                ثبت هزینه مستقیم سفارش
                            </CardTitle>
                            <CardDescription>
                                هزینه دستمزد و سربار از طریق دفترکل مشترک Lenya
                                ثبت می‌شود. ارزش مواد و WIP به روش ارزش‌گذاری
                                تصویب‌نشده وابسته است.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {(props.financialAccounts.length === 0 ||
                                props.expenseCategories.length === 0) && (
                                <div className="flex flex-col gap-2 rounded-xl border border-dashed bg-muted/30 p-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                                    <p className="leading-6 text-muted-foreground">
                                        پیش‌نیاز ثبت هزینه کامل نیست. فهرست خالی
                                        حساب یا دسته هزینه را انتخاب کنید تا
                                        راهنمای ساخت آن باز شود.
                                    </p>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setCostPrerequisiteGuideOpen(true)
                                        }
                                    >
                                        راهنمای پیش‌نیازها
                                    </Button>
                                </div>
                            )}
                            <form
                                onSubmit={recordCost}
                                className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                            >
                                <SelectField
                                    label="نوع هزینه"
                                    value={costForm.data.cost_type}
                                    onChange={(v) =>
                                        costForm.setData('cost_type', v)
                                    }
                                    options={[
                                        {
                                            value: 'labor',
                                            label: 'دستمزد مستقیم',
                                        },
                                        {
                                            value: 'overhead',
                                            label: 'سربار تولید',
                                        },
                                        {
                                            value: 'operation',
                                            label: 'هزینه مرحله',
                                        },
                                        {
                                            value: 'scrap',
                                            label: 'هزینه ضایعات',
                                        },
                                        {
                                            value: 'other',
                                            label: 'سایر هزینه‌ها',
                                        },
                                    ]}
                                />
                                <Field
                                    label="مبلغ"
                                    type="number"
                                    min="0.0001"
                                    step="0.0001"
                                    required
                                    value={costForm.data.amount}
                                    onChange={(v) =>
                                        costForm.setData('amount', v)
                                    }
                                />
                                <SelectField
                                    label="حساب مالی"
                                    required
                                    value={costForm.data.financial_account_id}
                                    onChange={(v) =>
                                        costForm.setData(
                                            'financial_account_id',
                                            v,
                                        )
                                    }
                                    options={props.financialAccounts.map(
                                        (account) => ({
                                            value: String(account.id),
                                            label: account.name,
                                        }),
                                    )}
                                    onEmptyClick={() =>
                                        setCostPrerequisiteGuideOpen(true)
                                    }
                                />
                                <SelectField
                                    label="دسته هزینه"
                                    required
                                    value={costForm.data.category_id}
                                    onChange={(v) =>
                                        costForm.setData('category_id', v)
                                    }
                                    options={props.expenseCategories.map(
                                        (category) => ({
                                            value: String(category.id),
                                            label: category.name,
                                        }),
                                    )}
                                    onEmptyClick={() =>
                                        setCostPrerequisiteGuideOpen(true)
                                    }
                                />
                                <Field
                                    label="شرح"
                                    required
                                    value={costForm.data.description}
                                    onChange={(v) =>
                                        costForm.setData('description', v)
                                    }
                                />
                                <Field
                                    label="تاریخ"
                                    type="datetime-local"
                                    required
                                    value={costForm.data.occurred_at}
                                    onChange={(v) =>
                                        costForm.setData('occurred_at', v)
                                    }
                                />
                                <div className="flex items-end">
                                    <Button
                                        disabled={
                                            costForm.processing ||
                                            props.financialAccounts.length ===
                                                0 ||
                                            props.expenseCategories.length === 0
                                        }
                                    >
                                        ثبت هزینه در دفترکل
                                    </Button>
                                </div>
                                <InputError
                                    message={
                                        costForm.errors.amount ||
                                        costForm.errors.financial_account_id ||
                                        costForm.errors.category_id ||
                                        costForm.errors.idempotency_key
                                    }
                                />
                            </form>
                        </CardContent>
                    </Card>
                )}

                {props.canViewFinance && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <ReceiptText className="size-4" />
                                هزینه‌های ثبت‌شده در دفترکل
                            </CardTitle>
                            <CardDescription>
                                مواد مصرف‌شده و هزینه‌های واقعی تأییدشده در دفتر
                                WIP ثبت می‌شوند؛ خروجی محصول نهایی بهای متناسب را
                                از WIP به موجودی محصول منتقل می‌کند.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <section
                                className="space-y-3 rounded-lg border p-4"
                                aria-label="انحراف هزینه تبدیل تولید"
                            >
                                <div>
                                    <p className="font-medium">
                                        برآورد و انحراف هزینه تبدیل
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        برنامه بر پایه زمان استاندارد عملیات و
                                        نرخ دستمزد/سربار BOM است؛ واقعی فقط
                                        هزینه‌های دستمزد، سربار و عملیات ثبت‌شده
                                        در دفترکل را جمع می‌زند. بهای مواد و
                                        هزینه‌های تأییدشده در مانده WIP جداگانه
                                        نمایش داده می‌شوند.
                                    </p>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                    <div className="rounded-md bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            دستمزد برنامه‌ای
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {props.plannedLaborCost ?? '—'}{' '}
                                            {props.currency}
                                        </p>
                                    </div>
                                    <div className="rounded-md bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            سربار برنامه‌ای
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {props.plannedOverheadCost ?? '—'}{' '}
                                            {props.currency}
                                        </p>
                                    </div>
                                    <div className="rounded-md bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            کل تبدیل برنامه‌ای
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {props.plannedConversionCost ?? '—'}{' '}
                                            {props.currency}
                                        </p>
                                    </div>
                                    <div className="rounded-md bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            تبدیل واقعی ثبت‌شده
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {props.actualConversionCost ?? '—'}{' '}
                                            {props.currency}
                                        </p>
                                    </div>
                                    <div className="rounded-md bg-muted/40 p-3 sm:col-span-2">
                                        <p className="text-xs text-muted-foreground">
                                            انحراف هزینه تبدیل (واقعی منهای
                                            برنامه‌ای)
                                        </p>
                                        <p className="mt-1 text-lg font-bold tabular-nums">
                                            {props.conversionCostVariance !==
                                                null &&
                                            Number(
                                                props.conversionCostVariance,
                                            ) > 0
                                                ? '+'
                                                : ''}
                                            {props.conversionCostVariance ??
                                                '—'}{' '}
                                            {props.currency}
                                        </p>
                                    </div>
                                </div>
                            </section>
                            <section
                                className="space-y-3 rounded-lg border p-4"
                                aria-label="دفتر کالای در جریان ساخت"
                            >
                                <div>
                                    <p className="font-medium">
                                        دفتر کالای در جریان ساخت (WIP)
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        بدهکار شامل بهای واقعی مواد و هزینه‌های
                                        تبدیل تأییدشده است؛ بستانکار، بهای محصول
                                        نهایی دریافت‌شده را نشان می‌دهد.
                                    </p>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-3">
                                    <div className="rounded-md bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            جمع بدهکار WIP
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {props.wipDebitTotal ?? '—'}{' '}
                                            {props.currency}
                                        </p>
                                    </div>
                                    <div className="rounded-md bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            جمع بستانکار WIP
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {props.wipCreditTotal ?? '—'}{' '}
                                            {props.currency}
                                        </p>
                                    </div>
                                    <div className="rounded-md bg-muted/40 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            مانده WIP
                                        </p>
                                        <p className="mt-1 text-lg font-bold tabular-nums">
                                            {props.wipBalance ?? '—'}{' '}
                                            {props.currency}
                                        </p>
                                    </div>
                                </div>
                                {props.wipEntries.length === 0 ? (
                                    <Empty>
                                        برای این سفارش هنوز گردش WIP ثبت نشده
                                        است.
                                    </Empty>
                                ) : (
                                    props.wipEntries.map((entry) => (
                                        <div
                                            key={entry.id}
                                            className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3 text-sm"
                                        >
                                            <div>
                                                <p className="font-medium">
                                                    {entry.entry_type ===
                                                    'debit'
                                                        ? 'بدهکار WIP'
                                                        : 'بستانکار WIP'}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {wipSourceLabels[
                                                        entry.source_type
                                                    ] ?? 'گردش WIP'}{' '}
                                                    ·{' '}
                                                    {formatPersianDateTime(
                                                        entry.created_at,
                                                    )}
                                                </p>
                                                {entry.ledger_entry_id ? (
                                                    <p className="mt-1 text-[11px] text-muted-foreground">
                                                        سند دفترکل #
                                                        {entry.ledger_entry_id}
                                                    </p>
                                                ) : (
                                                    <p className="mt-1 text-[11px] text-amber-700 dark:text-amber-300">
                                                        نیازمند تطبیق مالی؛ سند
                                                        دفترکل متصل نیست
                                                    </p>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <p className="font-semibold tabular-nums">
                                                    {entry.amount}{' '}
                                                    {entry.currency}
                                                </p>
                                                {props.canManage &&
                                                props.canManageFinance &&
                                                [
                                                    'production_output',
                                                    'material_issue',
                                                    'direct_cost',
                                                ].includes(entry.source_type) &&
                                                (entry.source_type !==
                                                    'material_issue' ||
                                                    Boolean(
                                                        entry.issue_allocation_history_complete,
                                                    )) &&
                                                Number(
                                                    entry.remaining_reversible_amount,
                                                ) > 0 &&
                                                [
                                                    'in_progress',
                                                    'paused',
                                                ].includes(order.status) ? (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            selectWipReversal(
                                                                entry,
                                                            )
                                                        }
                                                    >
                                                        برگشت منبع
                                                    </Button>
                                                ) : null}
                                            </div>
                                        </div>
                                    ))
                                )}
                                {selectedWipEntryId !== null ? (
                                    <form
                                        onSubmit={reverseWipSource}
                                        className="mt-4 grid gap-3 rounded-lg border p-4"
                                    >
                                        <p className="text-sm font-semibold">
                                            اصلاح منبع WIP #{selectedWipEntryId}
                                        </p>
                                        {(() => {
                                            const selected =
                                                props.wipEntries.find(
                                                    (entry) =>
                                                        entry.id ===
                                                        selectedWipEntryId,
                                                );
                                            if (!selected) return null;
                                            return selected.source_type ===
                                                'direct_cost' ? (
                                                <Field
                                                    label="مبلغ برگشت هزینه سرمایه‌ای"
                                                    type="number"
                                                    min="0.0001"
                                                    step="0.0001"
                                                    value={
                                                        wipReversalForm.data
                                                            .amount
                                                    }
                                                    onChange={(value) =>
                                                        wipReversalForm.setData(
                                                            'amount',
                                                            value,
                                                        )
                                                    }
                                                    required
                                                />
                                            ) : (
                                                <Field
                                                    label={
                                                        selected.source_type ===
                                                        'material_issue'
                                                            ? 'مقدار کامل برگشت مصرف مواد'
                                                            : 'مقدار برگشت محصول'
                                                    }
                                                    type="number"
                                                    min="0.0001"
                                                    step="0.0001"
                                                    value={
                                                        wipReversalForm.data
                                                            .quantity
                                                    }
                                                    onChange={(value) =>
                                                        wipReversalForm.setData(
                                                            'quantity',
                                                            value,
                                                        )
                                                    }
                                                    required
                                                />
                                            );
                                        })()}
                                        {props.wipEntries.some(
                                            (entry) =>
                                                entry.id ===
                                                    selectedWipEntryId &&
                                                entry.source_type ===
                                                    'material_issue',
                                        ) ? (
                                            <p className="text-xs text-muted-foreground">
                                                برگشت مصرف مواد فقط برای کل سند
                                                اصلی انجام می‌شود و موجودی
                                                رزروشده، مقدار مصرف و ضایعات
                                                همان تخصیص‌ها را بازمی‌گرداند.
                                            </p>
                                        ) : null}
                                        <Field
                                            label="دلیل و مستند اصلاح"
                                            value={wipReversalForm.data.reason}
                                            onChange={(value) =>
                                                wipReversalForm.setData(
                                                    'reason',
                                                    value,
                                                )
                                            }
                                            required
                                            placeholder="علت برگشت منبع اصلی را ثبت کنید"
                                        />
                                        <InputError
                                            message={
                                                wipReversalForm.errors
                                                    .quantity ||
                                                wipReversalForm.errors.amount ||
                                                wipReversalForm.errors.reason
                                            }
                                        />
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="submit"
                                                disabled={
                                                    wipReversalForm.processing ||
                                                    wipReversalForm.data.reason.trim()
                                                        .length < 10 ||
                                                    (wipReversalForm.data
                                                        .quantity === '' &&
                                                        wipReversalForm.data
                                                            .amount === '')
                                                }
                                            >
                                                {wipReversalForm.processing
                                                    ? 'در حال ثبت برگشت...'
                                                    : 'ثبت برگشت اتمیک'}
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={
                                                    wipReversalForm.processing
                                                }
                                                onClick={() =>
                                                    setSelectedWipEntryId(null)
                                                }
                                            >
                                                انصراف
                                            </Button>
                                        </div>
                                    </form>
                                ) : null}
                            </section>
                            <div className="rounded-lg border p-4">
                                <p className="text-sm text-muted-foreground">
                                    جمع هزینه‌های مستقیم واقعی
                                </p>
                                <p className="mt-1 text-2xl font-bold tabular-nums">
                                    {props.directCostTotal ?? '—'}{' '}
                                    {props.currency}
                                </p>
                            </div>
                            {props.costs.length === 0 ? (
                                <Empty>
                                    هزینه مستقیمی برای این سفارش ثبت نشده است.
                                </Empty>
                            ) : (
                                props.costs.map((cost) => (
                                    <div
                                        key={cost.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3 text-sm"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                {cost.cost_type === 'labor'
                                                    ? 'دستمزد مستقیم'
                                                    : cost.cost_type ===
                                                        'overhead'
                                                      ? 'سربار تولید'
                                                      : cost.cost_type ===
                                                          'operation'
                                                        ? 'هزینه مرحله'
                                                        : cost.cost_type ===
                                                            'scrap'
                                                          ? 'هزینه ضایعات'
                                                          : 'سایر هزینه‌ها'}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                سند دفترکل #
                                                {cost.ledger_entry_id.toLocaleString(
                                                    'fa-IR',
                                                )}{' '}
                                                ·{' '}
                                                {formatPersianDateTime(
                                                    cost.created_at,
                                                )}
                                            </p>
                                        </div>
                                        <strong className="tabular-nums">
                                            {cost.amount} {cost.currency}
                                        </strong>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Clock3 className="size-4" />
                            تاریخچه سفارش و زمان‌سنجی
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        <div className="space-y-2">
                            <h3 className="font-semibold">رویدادها</h3>
                            {props.events.length === 0 ? (
                                <Empty>رویدادی ثبت نشده است.</Empty>
                            ) : (
                                props.events.map((event) => (
                                    <div
                                        key={event.id}
                                        className="rounded-lg border p-3 text-sm"
                                    >
                                        <p className="font-medium">
                                            {event.event_key}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {event.from_status ?? '—'} →{' '}
                                            {event.to_status ?? '—'} ·{' '}
                                            {formatPersianDateTime(
                                                event.occurred_at,
                                            )}
                                        </p>
                                    </div>
                                ))
                            )}
                        </div>
                        <div className="space-y-2">
                            <h3 className="font-semibold">زمان اپراتورها</h3>
                            {props.timeLogs.length === 0 ? (
                                <Empty>زمانی ثبت نشده است.</Empty>
                            ) : (
                                props.timeLogs.map((log) => (
                                    <div
                                        key={log.id}
                                        className="rounded-lg border p-3 text-sm"
                                    >
                                        <p className="font-medium">
                                            {log.operator_name} · {log.minutes}{' '}
                                            دقیقه
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {formatPersianDateTime(
                                                log.started_at,
                                            )}{' '}
                                            تا{' '}
                                            {formatPersianDateTime(
                                                log.ended_at,
                                            )}
                                        </p>
                                    </div>
                                ))
                            )}
                        </div>
                    </CardContent>
                </Card>
                <UniversalScannerDialog
                    open={materialScannerOpen}
                    onOpenChange={setMaterialScannerOpen}
                    workspaceId={props.workspaceId}
                    title={
                        scannerMode === 'output'
                            ? 'اسکن بچ و سریال محصول نهایی'
                            : 'اسکن ماده اولیه برای مصرف سفارش'
                    }
                    entityLabel={
                        scannerMode === 'output' ? 'محصول نهایی' : 'ماده اولیه'
                    }
                    resolveEndpoint={
                        orderUrl +
                        (scannerMode === 'output'
                            ? '/output-scanner/resolve'
                            : '/scanner/resolve')
                    }
                    duplicatePolicy="increment"
                    quantityEnabled
                    onApply={
                        scannerMode === 'output'
                            ? applyScannedOutputTraceability
                            : applyScannedMaterials
                    }
                />
                <ManufacturingPrerequisiteGuideDialog
                    open={stockGuideOpen}
                    onOpenChange={setStockGuideOpen}
                    title="برای رزرو مواد، موجودی انبار کافی نیست"
                    description={
                        'سفارش و فرمول شما ثبت شده‌اند، اما رزرو فقط وقتی انجام می‌شود که موجودی آزاد مواد در انبار انتخاب‌شده کافی باشد. علت شناسایی‌شده: ' +
                        stockGuideMessage
                    }
                    steps={[
                        {
                            id: 'material-stock-in',
                            title: 'ثبت ورود مواد اولیه در انبار سفارش',
                            description:
                                'از صفحه انبار، همان کالای ماده اولیه و انبار سفارش را انتخاب و مقدار دریافتی واقعی را با جهت «ورود» ثبت کنید. اگر ردیف موجودی وجود ندارد، ثبت اولین ورود آن را ایجاد می‌کند.',
                            status: 'missing',
                            actionLabel: 'رفتن به ورود و خروج انبار',
                            href:
                                '/workspaces/' +
                                props.workspaceId +
                                '/operations/inventory',
                        },
                        {
                            id: 'reserve-again',
                            title: 'بازگشت و رزرو دوباره مواد',
                            description:
                                'پس از ثبت ورود، به همین سفارش برگردید و «رزرو مواد از موجودی واقعی» را دوباره اجرا کنید. سامانه فقط مقدار آزاد پس از کسر رزروهای قبلی را محاسبه می‌کند.',
                            status: 'recommended',
                        },
                        {
                            id: 'production-issue',
                            title: 'ثبت خروج مواد از مسیر تولید',
                            description:
                                'برای مواد مصرف‌شده، از فرم «ثبت مصرف مواد» همین سفارش استفاده کنید؛ خروج دستی انبار، رویداد مصرف و بهای ساخت در جریان (WIP) را به سفارش تولید متصل نمی‌کند.',
                            status: 'ready',
                        },
                        {
                            id: 'finished-output',
                            title: 'ثبت ورود محصول نهایی',
                            description:
                                'پس از تولید، رسید محصول نهایی را از بخش مربوط در همین سفارش ثبت کنید تا ورود کالای ساخته‌شده و گردش WIP با هم ثبت شوند.',
                            status: 'recommended',
                        },
                    ]}
                    footerNote="راهنما به انبار همین فضای کاری هدایت می‌کند. کالا، انبار و مقدار را کنترل کنید و فقط موجودی واقعی را ثبت کنید؛ سپس به سفارش برگردید."
                />
                <ManufacturingPrerequisiteGuideDialog
                    open={costPrerequisiteGuideOpen}
                    onOpenChange={setCostPrerequisiteGuideOpen}
                    title="پیش‌نیازهای ثبت هزینه تولید کامل نیست"
                    description="ثبت هزینه واقعی سفارش علاوه بر دسترسی مالی، به حساب فعال با ارز و شعبه مناسب و یک دسته هزینه فعال نیاز دارد. وضعیت هر مرجع و مسیر آماده‌سازی آن را در ادامه بررسی کنید."
                    steps={costPrerequisiteSteps}
                    footerNote="بعد از ایجاد یا فعال‌سازی منابع، دوباره به سفارش تولید برگردید. حساب مالی باید با ارز سفارش سازگار باشد؛ دسته هزینه مرجع سراسری است و دسترسی شعبه‌ای اجازه ساخت یا تغییر آن را نمی‌دهد."
                />
            </div>
        </>
    );
}

function WorkflowIcon() {
    return <Factory className="size-4" />;
}
