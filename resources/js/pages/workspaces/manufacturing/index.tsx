import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { ArrowRight, Boxes, Factory, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { default as Card } from '@/components/workspaces/core/BusinessTaskCard';
import {
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';
import { Label } from '@/components/ui/label';
import ManufacturingPrerequisiteGuideDialog, {
    type ManufacturingGuideStep,
} from '@/components/workspaces/manufacturing/prerequisite-guide-dialog';

type Product = {
    id: number;
    sku: string;
    name: string;
    unit: string | null;
    unit_id: number | null;
};
type Warehouse = {
    id: number;
    code: string;
    name: string;
    branch_id: number | null;
};
type BranchOption = {
    id: number;
    code: string;
    name: string;
};
type WorkCenterCapacityDay = {
    date: string;
    weekday: number;
    is_working_day: boolean;
    capacity_minutes: string;
    used_minutes: string;
    remaining_minutes: string;
    utilization_percent: number;
    is_over_capacity: boolean;
};
type WorkCenter = {
    id: number;
    code: string;
    name: string;
    branch_id: number | null;
    minutes_per_shift: number;
    shifts_per_day: number;
    calendar_configured_at: string | null;
    daily_capacity_minutes: number;
    planned_backlog_minutes: string;
    estimated_capacity_days: number | null;
    capacity_forecast: WorkCenterCapacityDay[];
};
type WorkStation = {
    id: number;
    code: string;
    name: string;
    work_center_id: number;
};
type ShiftWindow = {
    start_time: string;
    end_time: string;
};
type WorkCenterCalendarDay = {
    work_center_id: number;
    weekday: number;
    is_working_day: boolean;
    capacity_minutes: number;
    shift_windows: ShiftWindow[];
};
type WorkCenterDateOverride = {
    id: number;
    work_center_id: number;
    calendar_date: string;
    is_working_day: boolean;
    capacity_minutes: number;
    shift_windows: ShiftWindow[] | null;
    note: string | null;
};
type Bom = {
    id: number;
    product_id: number;
    version: number;
    status: string;
    output_quantity: string;
    yield_percent: string;
    allowed_scrap_percent: string;
    valid_from: string | null;
    valid_until: string | null;
    product_name: string;
    sku: string;
};
type BomItemOption = {
    id: number;
    bom_id: number;
    product_id: number;
    unit_id: number;
    quantity: string;
    scrap_percent: string;
    supply_mode: 'stock' | 'manufacture' | 'explode';
    line_number: number;
    version: number;
    bom_status: string;
    output_product_id: number;
    component_name: string;
    component_sku: string;
    component_unit: string;
};
type BomAlternativeOption = {
    id: number;
    bom_item_id: number;
    product_id: number;
    quantity_factor: string;
    notes: string | null;
    product_name: string;
    sku: string;
};
type BomOperation = {
    id: number;
    bom_id: number;
    work_center_id: number;
    work_station_id: number | null;
    sequence: number;
    name: string;
    standard_minutes: string;
    work_center_name: string;
    work_station_name: string | null;
    labor_rate: string | null;
    overhead_rate: string | null;
};
type ProductionOrder = {
    id: number;
    order_number: string;
    product_id: number;
    planned_quantity: string;
    produced_quantity: string;
    status: string;
    planned_start_on: string | null;
    planned_finish_on: string | null;
    schedule_status:
        | 'not_scheduled'
        | 'late'
        | 'early'
        | 'on_time'
        | 'overdue'
        | 'on_track';
    schedule_variance_days: number | null;
    product_name: string;
    warehouse_name: string;
};
type PageProps = {
    workspace: { id: number; name: string };
    asOfDate: string;
    canManage: boolean;
    canViewFinance: boolean;
    canManageFinance: boolean;
    canApproveCostingPolicy: boolean;
    canManageAllBranches: boolean;
    branches: BranchOption[];
    products: Product[];
    warehouses: Warehouse[];
    workCenters: WorkCenter[];
    workStations: WorkStation[];
    workCenterCalendars: WorkCenterCalendarDay[];
    workCenterDateOverrides: WorkCenterDateOverride[];
    boms: Bom[];
    bomItems: BomItemOption[];
    bomAlternatives: BomAlternativeOption[];
    bomOperations: BomOperation[];
    orders: {
        data: ProductionOrder[];
        current_page: number;
        last_page: number;
        total: number;
    };
    scheduleSummary: {
        active: number;
        overdue: number;
        due_soon: number;
        completed_late: number;
        completed_on_time: number;
    };
    conversionCostSummary: {
        currency: string;
        planned_labor: string;
        planned_overhead: string;
        planned_total: string;
        actual_labor: string;
        actual_overhead: string;
        actual_operation: string;
        actual_total: string;
        variance: string;
    } | null;
    costingPolicy: {
        inventory_valuation_method: string;
        selected_at: string | null;
    };
    costingNotice: string;
    canManageLedgerAccountMappings: boolean;
    ledgerAssetAccounts: { id: number; code: string; name: string }[];
    ledgerExpenseAccounts: { id: number; code: string; name: string }[];
    ledgerEquityAccounts: { id: number; code: string; name: string }[];
    ledgerAccountMappings: {
        id: number;
        mapping_role:
            | 'inventory_asset'
            | 'work_in_progress_asset'
            | 'cost_of_goods_sold_expense'
            | 'opening_balance_equity'
            | 'wip_variance_expense';
        revision: number;
        chart_account_id: number;
        reason: string;
        mapped_at: string;
        account_code: string;
        account_name: string;
        is_current: number;
    }[];
    flash?: { success?: string };
};
type BomItem = {
    product_id: string;
    unit_id: string;
    quantity: string;
    scrap_percent: string;
    supply_mode: 'stock' | 'manufacture' | 'explode';
    notes: string;
};
type CenterForm = {
    name: string;
    branch_id: string;
    minutes_per_shift: string;
    shifts_per_day: string;
    idempotency_key: string;
};
type BomForm = {
    product_id: string;
    output_quantity: string;
    yield_percent: string;
    allowed_scrap_percent: string;
    valid_from: string;
    valid_until: string;
    notes: string;
    items: BomItem[];
    idempotency_key: string;
};
type BomOperationFormPayload = {
    work_center_id: string;
    work_station_id: string | null;
    name: string;
    standard_minutes: string;
    labor_rate: string;
    overhead_rate: string;
    idempotency_key: string;
};
type GuideTarget =
    | 'finished-product'
    | 'material'
    | 'approved-bom'
    | 'warehouse'
    | 'work-center'
    | 'work-station';

type OrderForm = {
    product_id: string;
    bom_id: string;
    warehouse_id: string;
    work_center_id: string;
    planned_quantity: string;
    planned_start_on: string;
    planned_finish_on: string;
    notes: string;
    alternatives: Record<string, string>;
    idempotency_key: string;
};

const key = (prefix: string) =>
    globalThis.crypto?.randomUUID?.() ??
    prefix + '-' + Date.now() + '-' + Math.random().toString(36).slice(2);
const statusLabels: Record<string, string> = {
    draft: 'پیش‌نویس',
    approved: 'تأییدشده',
    planned: 'برنامه‌ریزی‌شده',
    reserved: 'مواد رزروشده',
    in_progress: 'در حال تولید',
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
    max,
    step,
    disabled = false,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    type?: string;
    required?: boolean;
    min?: string;
    max?: string;
    step?: string;
    disabled?: boolean;
}) {
    return (
        <label className="grid min-w-0 gap-1.5 text-sm">
            <span className="font-medium">{label}</span>
            {type === 'date' || type === 'datetime-local' || type === 'time' ? (
                <PersianDateInput
                    type={type as 'date' | 'datetime-local' | 'time'}
                    required={required}
                    disabled={disabled}
                    min={min}
                    max={max}
                    step={step}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                />
            ) : (
                <Input
                    type={type as 'date' | 'datetime-local' | 'time'}
                    required={required}
                    disabled={disabled}
                    min={min}
                    max={max}
                    step={step}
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

export default function ManufacturingIndex() {
    const props = usePage().props as unknown as PageProps;
    const { workspace } = props;
    const base = '/workspaces/' + workspace.id + '/manufacturing';
    const costingPolicyForm = useForm({ reason: '' });
    const ledgerAccountMappingForm = useForm({
        mapping_role: 'inventory_asset',
        chart_account_id: '',
        reason: '',
        idempotency_key: key('mfg-ledger-mapping'),
    });
    const isExpenseMapping = [
        'cost_of_goods_sold_expense',
        'wip_variance_expense',
    ].includes(ledgerAccountMappingForm.data.mapping_role);
    const isOpeningBalanceEquityMapping =
        ledgerAccountMappingForm.data.mapping_role === 'opening_balance_equity';
    const availableLedgerAssetAccounts = props.ledgerAssetAccounts.filter(
        (account) =>
            !props.ledgerAccountMappings.some(
                (mapping) =>
                    mapping.is_current === 1 &&
                    mapping.chart_account_id === account.id,
            ),
    );
    const availableLedgerExpenseAccounts = props.ledgerExpenseAccounts.filter(
        (account) =>
            !props.ledgerAccountMappings.some(
                (mapping) =>
                    mapping.is_current === 1 &&
                    mapping.chart_account_id === account.id,
            ),
    );
    const availableLedgerEquityAccounts = props.ledgerEquityAccounts.filter(
        (account) =>
            !props.ledgerAccountMappings.some(
                (mapping) =>
                    mapping.is_current === 1 &&
                    mapping.chart_account_id === account.id,
            ),
    );
    const availableLedgerMappingAccounts = isExpenseMapping
        ? availableLedgerExpenseAccounts
        : isOpeningBalanceEquityMapping
          ? availableLedgerEquityAccounts
          : availableLedgerAssetAccounts;

    function submitLedgerAccountMapping(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        ledgerAccountMappingForm.post(base + '/ledger-account-mappings', {
            preserveScroll: true,
            onSuccess: () => {
                ledgerAccountMappingForm.reset('chart_account_id', 'reason');
                ledgerAccountMappingForm.setData(
                    'idempotency_key',
                    key('mfg-ledger-mapping'),
                );
            },
        });
    }

    function submitCostingPolicy(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        costingPolicyForm.post(base + '/costing-policy/approve', {
            preserveScroll: true,
            onSuccess: () => costingPolicyForm.reset(),
        });
    }
    const [activeTab, setActiveTab] = useState<'orders' | 'boms' | 'centers'>(
        'orders',
    );
    const [guideTarget, setGuideTarget] = useState<GuideTarget | null>(null);
    const [guideOpen, setGuideOpen] = useState(false);
    const [guideWorkCenterId, setGuideWorkCenterId] = useState<number | null>(
        null,
    );
    const [selectedCenter, setSelectedCenter] = useState('');
    const [calendarDrafts, setCalendarDrafts] = useState<
        Record<number, WorkCenterCalendarDay[]>
    >({});
    const [overrideDrafts, setOverrideDrafts] = useState<
        Record<
            number,
            {
                calendar_date: string;
                is_working_day: boolean;
                capacity_minutes: number;
                shift_windows: ShiftWindow[] | null;
                note: string;
            }
        >
    >({});
    const [operationCenterValues, setOperationCenterValues] = useState<
        Record<number, string>
    >({});
    const [operationErrors, setOperationErrors] = useState<
        Record<string, string>
    >({});
    const [alternativeErrors, setAlternativeErrors] = useState<
        Record<number, Record<string, string>>
    >({});
    const alternativeKeys = useRef<Record<number, string>>({});
    const operationKeys = useRef<Record<number, string>>({});

    function alternativeKey(bomItemId: number) {
        alternativeKeys.current[bomItemId] ??= key(
            'mfg-alternative-' + bomItemId,
        );
        return alternativeKeys.current[bomItemId];
    }

    function submitAlternative(
        event: FormEvent<HTMLFormElement>,
        bomItemId: number,
    ) {
        event.preventDefault();
        const formElement = event.currentTarget;
        // Keep one stable request key until the server confirms the alternative was saved and validated.
        const productId =
            formElement.querySelector<HTMLSelectElement>(
                'select[name="product_id"]',
            )?.value ?? '';
        const quantityFactor =
            formElement.querySelector<HTMLInputElement>(
                'input[name="quantity_factor"]',
            )?.value ?? '1';
        const notes =
            formElement.querySelector<HTMLInputElement>('input[name="notes"]')
                ?.value ?? '';
        router.post(
            base + '/bom-items/' + bomItemId + '/alternatives',
            {
                product_id: productId,
                quantity_factor: quantityFactor,
                notes,
                idempotency_key: alternativeKey(bomItemId),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    delete alternativeKeys.current[bomItemId];
                    setAlternativeErrors((current) => {
                        const next = { ...current };
                        delete next[bomItemId];
                        return next;
                    });
                    formElement.reset();
                },
                onError: (errors) => {
                    setAlternativeErrors((current) => ({
                        ...current,
                        [bomItemId]: errors as Record<string, string>,
                    }));
                },
            },
        );
    }

    function submitBomOperation(
        event: FormEvent<HTMLFormElement>,
        bomId: number,
    ) {
        event.preventDefault();
        const formElement = event.currentTarget;
        const formData = new FormData(formElement);
        const stringField = (name: string, fallback = ''): string => {
            const value = formData.get(name);

            return typeof value === 'string' ? value : fallback;
        };
        const payload: BomOperationFormPayload = {
            work_center_id: stringField('work_center_id'),
            work_station_id: stringField('work_station_id') || null,
            name: stringField('name'),
            standard_minutes: stringField('standard_minutes', '0'),
            labor_rate: props.canManageFinance
                ? stringField('labor_rate', '0')
                : '0',
            overhead_rate: props.canManageFinance
                ? stringField('overhead_rate', '0')
                : '0',
            idempotency_key:
                operationKeys.current[bomId] ??
                (operationKeys.current[bomId] = key('mfg-operation-' + bomId)),
        };

        setOperationErrors({});
        router.post(base + '/boms/' + bomId + '/operations', payload, {
            preserveScroll: true,
            onSuccess: () => {
                delete operationKeys.current[bomId];
                setOperationErrors({});
                formElement.reset();
                setOperationCenterValues((current) => ({
                    ...current,
                    [bomId]: '',
                }));
            },
            onError: (errors) =>
                setOperationErrors(errors as Record<string, string>),
        });
    }

    const centerForm = useForm<CenterForm>({
        name: '',
        branch_id: '',
        minutes_per_shift: '480',
        shifts_per_day: '1',
        idempotency_key: key('mfg-center'),
    });
    const stationForm = useForm({
        name: '',
        idempotency_key: key('mfg-station'),
    });
    const bomForm = useForm<BomForm>({
        product_id: '',
        output_quantity: '1',
        yield_percent: '100',
        allowed_scrap_percent: '0',
        valid_from: '',
        valid_until: '',
        notes: '',
        items: [
            {
                product_id: '',
                unit_id: '',
                quantity: '1',
                scrap_percent: '0',
                supply_mode: 'stock',
                notes: '',
            },
        ],
        idempotency_key: key('mfg-bom'),
    });
    const orderForm = useForm<OrderForm>({
        product_id: '',
        bom_id: '',
        warehouse_id: '',
        work_center_id: '',
        planned_quantity: '1',
        planned_start_on: '',
        planned_finish_on: '',
        notes: '',
        alternatives: {},
        idempotency_key: key('mfg-order'),
    });

    const approvedBoms = useMemo(
        () =>
            props.boms
                .filter(
                    (bom) =>
                        bom.status === 'approved' &&
                        (!bom.valid_from || bom.valid_from <= props.asOfDate) &&
                        (!bom.valid_until || bom.valid_until >= props.asOfDate),
                )
                .sort((a, b) => b.version - a.version),
        [props.asOfDate, props.boms],
    );
    const openPrerequisiteGuide = (
        target: GuideTarget,
        workCenterId?: number,
    ) => {
        setGuideTarget(target);
        setGuideWorkCenterId(workCenterId ?? null);
        setGuideOpen(true);
    };
    const catalogUrl = '/workspaces/' + workspace.id + '/operations/catalog';
    const inventoryUrl =
        '/workspaces/' + workspace.id + '/operations/inventory';
    const matchingApprovedBoms = approvedBoms.filter(
        (bom) =>
            !orderForm.data.product_id ||
            bom.product_id === Number(orderForm.data.product_id),
    );
    const matchingDraftBoms = props.boms.filter(
        (bom) =>
            bom.status === 'draft' &&
            (!orderForm.data.product_id ||
                bom.product_id === Number(orderForm.data.product_id)),
    );
    const productStep: ManufacturingGuideStep = {
        id: 'inventory-product',
        title: 'کالای قابل ردیابی در موجودی',
        description:
            'محصول نهایی و مواد اولیه باید به‌عنوان کالای فعال با واحد اندازه‌گیری و امکان کنترل موجودی در کاتالوگ همین فضای کاری ثبت شده باشند.',
        status: props.products.length > 0 ? 'ready' : 'missing',
        actionLabel: 'رفتن به ساخت کالا',
        href: catalogUrl,
    };
    const materialCandidates = props.products.filter(
        (product) =>
            !bomForm.data.product_id ||
            product.id !== Number(bomForm.data.product_id),
    );
    const materialStep: ManufacturingGuideStep = {
        id: 'manufacturing-material',
        title: 'کالای ماده اولیه یا نیمه‌ساخته',
        description:
            'مواد فرمول باید جدا از محصول خروجی، به‌عنوان کالای فعال با واحد اندازه‌گیری معتبر و کنترل موجودی تعریف شده باشند.',
        status: materialCandidates.length > 0 ? 'ready' : 'missing',
        actionLabel: 'رفتن به ساخت کالای ماده اولیه',
        href: catalogUrl,
    };
    const warehouseStep: ManufacturingGuideStep = {
        id: 'warehouse',
        title: 'انبار فعال در محدوده مجاز',
        description:
            'برای ثبت سفارش تولید، یک انبار فعال و قابل دسترس در همین فضای کاری و محدوده شعبه لازم است. ورود و خروج تولید به گردش همین انبار متصل می‌شود.',
        status: props.warehouses.length > 0 ? 'ready' : 'missing',
        actionLabel: 'ساخت یا بررسی انبار',
        href: inventoryUrl,
    };
    const approvedBomStep: ManufacturingGuideStep = {
        id: 'approved-bom',
        title: 'نسخه معتبر و تأییدشده فرمول',
        description:
            matchingDraftBoms.length > 0
                ? 'نسخه پیش‌نویس برای این محصول وجود دارد. آن را در بخش فرمول‌های تولید بازبینی و پس از تکمیل اقلام و مراحل لازم تأیید کنید.'
                : 'برای این محصول نسخه فرمول تأییدشده و دارای بازه اعتبار جاری وجود ندارد. ابتدا نسخه فرمول را بسازید، مواد و مقدار خروجی را تکمیل و سپس آن را تأیید کنید.',
        status: matchingApprovedBoms.length > 0 ? 'ready' : 'missing',
        actionLabel:
            matchingDraftBoms.length > 0
                ? 'بازبینی و تأیید نسخه'
                : 'ساخت نسخه فرمول',
        onAction: () => setActiveTab('boms'),
    };
    const workCenterStep: ManufacturingGuideStep = {
        id: 'work-center',
        title: 'خط یا مرکز کاری',
        description:
            'خط تولید برای تعریف مراحل استاندارد فرمول و زمان‌بندی ظرفیت لازم است؛ اما در فرم ایجاد سفارش، انتخاب خط اختیاری است و نبود آن مانع ثبت سفارش نمی‌شود.',
        status: props.workCenters.length > 0 ? 'ready' : 'recommended',
        actionLabel: 'مدیریت خطوط تولید',
        onAction: () => setActiveTab('centers'),
    };
    const guideDefinitions: Record<
        GuideTarget,
        {
            title: string;
            description: string;
            steps: ManufacturingGuideStep[];
        }
    > = {
        'finished-product': {
            title: 'ابتدا محصول نهایی را در کاتالوگ بسازید',
            description:
                'هنوز کالای قابل انتخابی در محدوده دسترسی شما وجود ندارد. برای اینکه فرمول و سفارش تولید به یک محصول واقعی متصل شوند، آن را یک‌بار در کاتالوگ ثبت کنید.',
            steps: [productStep],
        },
        material: {
            title: 'برای فرمول، کالای ماده اولیه تعریف نشده است',
            description:
                'هر ردیف فرمول باید به یک کالای واقعی با واحد اندازه‌گیری مشخص و مستقل از محصول خروجی متصل باشد. وضعیت گزینه‌های قابل انتخاب را بررسی کنید.',
            steps: [materialStep],
        },
        'approved-bom': {
            title: 'پیش‌نیازهای ثبت سفارش تولید کامل نیست',
            description:
                'سفارش تولید فقط با محصول معتبر، نسخه فرمول تأییدشده و انبار فعال قابل ثبت است. وضعیت هر مورد را در ادامه ببینید و فقط موارد ناقص را تکمیل کنید.',
            steps: [
                productStep,
                approvedBomStep,
                warehouseStep,
                workCenterStep,
            ],
        },
        warehouse: {
            title: 'قبل از ادامه، انبار تولید را تعریف کنید',
            description:
                'برای ثبت سفارش و ردیابی دقیق مصرف مواد و رسید محصول نهایی، باید یک انبار فعال و در دسترس برای این فضای کاری وجود داشته باشد.',
            steps: [warehouseStep],
        },
        'work-center': {
            title: 'خط تولید در این فضا تعریف نشده است',
            description:
                'برای افزودن مراحل عملیاتی به فرمول و زمان‌بندی ظرفیت، یک خط تولید بسازید. توجه کنید انتخاب خط در فرم سفارش اختیاری است.',
            steps: [workCenterStep],
        },
        'work-station': {
            title: 'ابتدا خط تولید و ایستگاه کاری را آماده کنید',
            description:
                'ایستگاه کاری زیرمجموعه یک خط تولید است. ابتدا خط را بسازید و سپس ایستگاه‌های همان خط را ثبت کنید.',
            steps: [
                workCenterStep,
                {
                    id: 'work-station',
                    title: 'ایستگاه کاری',
                    description:
                        'بعد از ایجاد خط، از کارت همان خط یک ایستگاه جدید بسازید.',
                    status: props.workStations.some(
                        (station) =>
                            guideWorkCenterId === null ||
                            station.work_center_id === guideWorkCenterId,
                    )
                        ? 'ready'
                        : 'missing',
                    actionLabel: 'رفتن به خطوط و ایستگاه‌ها',
                    onAction: () => {
                        const targetCenterId =
                            guideWorkCenterId ??
                            (selectedCenter ? Number(selectedCenter) : null) ??
                            props.workCenters[0]?.id ??
                            null;
                        setSelectedCenter(
                            targetCenterId === null
                                ? ''
                                : String(targetCenterId),
                        );
                        setActiveTab('centers');
                    },
                },
            ],
        },
    };
    const guideContent =
        guideTarget === null ? null : guideDefinitions[guideTarget];

    const selectableBomItems = useMemo(() => {
        const result: Array<{ item: BomItemOption; depth: number }> = [];
        const visitedBomIds = new Set<number>();

        const visitBom = (bomId: number, depth: number) => {
            if (depth > 12 || visitedBomIds.has(bomId)) return;
            visitedBomIds.add(bomId);

            const items = props.bomItems.filter(
                (item) => item.bom_id === bomId,
            );
            for (const item of items) {
                const alternatives = props.bomAlternatives.filter(
                    (alternative) => alternative.bom_item_id === item.id,
                );
                if (alternatives.length > 0) {
                    result.push({ item, depth });
                }

                if (!['explode', 'manufacture'].includes(item.supply_mode))
                    continue;

                const selectedProductId = Number(
                    orderForm.data.alternatives[String(item.id)] ??
                        item.product_id,
                );
                const nestedBom = approvedBoms.find(
                    (bom) => bom.product_id === selectedProductId,
                );
                if (nestedBom) visitBom(nestedBom.id, depth + 1);
            }
        };

        const rootBomId = Number(orderForm.data.bom_id);
        if (rootBomId > 0) visitBom(rootBomId, 0);

        return result;
    }, [
        approvedBoms,
        orderForm.data.alternatives,
        orderForm.data.bom_id,
        props.bomAlternatives,
        props.bomItems,
    ]);
    const statusCounts = useMemo(
        () =>
            props.orders.data.reduce<Record<string, number>>((acc, order) => {
                acc[order.status] = (acc[order.status] ?? 0) + 1;
                return acc;
            }, {}),
        [props.orders.data],
    );

    const weekdayLabels: Record<number, string> = {
        1: 'دوشنبه',
        2: 'سه‌شنبه',
        3: 'چهارشنبه',
        4: 'پنجشنبه',
        5: 'جمعه',
        6: 'شنبه',
        7: 'یکشنبه',
    };

    function calendarFor(centerId: number): WorkCenterCalendarDay[] {
        return (
            calendarDrafts[centerId] ??
            Array.from({ length: 7 }, (_, index) => {
                const weekday = index + 1;
                const saved = props.workCenterCalendars.find(
                    (day) =>
                        day.work_center_id === centerId &&
                        day.weekday === weekday,
                );
                const center = props.workCenters.find(
                    (item) => item.id === centerId,
                );
                return (
                    saved ?? {
                        work_center_id: centerId,
                        weekday,
                        is_working_day: true,
                        capacity_minutes:
                            (center?.minutes_per_shift ?? 480) *
                            (center?.shifts_per_day ?? 1),
                        shift_windows: [
                            { start_time: '00:00', end_time: '24:00' },
                        ],
                    }
                );
            })
        );
    }

    function changeCalendarDay(
        centerId: number,
        weekday: number,
        patch: Partial<WorkCenterCalendarDay>,
    ) {
        const fallbackDays = calendarFor(centerId);
        setCalendarDrafts((current) => ({
            ...current,
            [centerId]: (current[centerId] ?? fallbackDays).map((day) =>
                day.weekday === weekday ? { ...day, ...patch } : day,
            ),
        }));
    }

    function overrideFor(centerId: number) {
        return (
            overrideDrafts[centerId] ?? {
                calendar_date: '',
                is_working_day: false,
                capacity_minutes: 0,
                shift_windows: null,
                note: '',
            }
        );
    }

    function saveWeeklyCalendar(
        event: FormEvent<HTMLFormElement>,
        centerId: number,
    ) {
        event.preventDefault();
        router.post(
            base + '/work-centers/' + centerId + '/weekly-calendar',
            {
                days: [...calendarFor(centerId)].sort(
                    (a, b) => a.weekday - b.weekday,
                ),
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setCalendarDrafts((current) => {
                        const next = { ...current };
                        delete next[centerId];
                        return next;
                    }),
            },
        );
    }

    function saveDateOverride(
        event: FormEvent<HTMLFormElement>,
        centerId: number,
    ) {
        event.preventDefault();
        const draft = overrideFor(centerId);
        router.post(
            base + '/work-centers/' + centerId + '/date-overrides',
            draft,
            {
                preserveScroll: true,
                onSuccess: () =>
                    setOverrideDrafts((current) => ({
                        ...current,
                        [centerId]: {
                            calendar_date: '',
                            is_working_day: false,
                            capacity_minutes: 0,
                            shift_windows: null,
                            note: '',
                        },
                    })),
            },
        );
    }

    function clearDateOverride(centerId: number, calendarDate: string) {
        router.post(
            base + '/work-centers/' + centerId + '/date-overrides/clear',
            { calendar_date: calendarDate },
            { preserveScroll: true },
        );
    }

    function submitCenter(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        centerForm.post(base + '/work-centers', {
            preserveScroll: true,
            onSuccess: () => {
                centerForm.reset(
                    'name',
                    'branch_id',
                    'minutes_per_shift',
                    'shifts_per_day',
                );
                centerForm.setData('minutes_per_shift', '480');
                centerForm.setData('shifts_per_day', '1');
                centerForm.setData('idempotency_key', key('mfg-center'));
            },
        });
    }

    function updateBomItem(index: number, patch: Partial<BomItem>) {
        bomForm.setData(
            'items',
            bomForm.data.items.map((item, itemIndex) =>
                itemIndex === index ? { ...item, ...patch } : item,
            ),
        );
    }

    function submitBom(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bomForm.post(base + '/boms', {
            preserveScroll: true,
            onSuccess: () => {
                bomForm.reset();
                bomForm.setData('output_quantity', '1');
                bomForm.setData('yield_percent', '100');
                bomForm.setData('allowed_scrap_percent', '0');
                bomForm.setData('items', [
                    {
                        product_id: '',
                        unit_id: '',
                        quantity: '1',
                        scrap_percent: '0',
                        supply_mode: 'stock',
                        notes: '',
                    },
                ]);
                bomForm.setData('idempotency_key', key('mfg-bom'));
            },
        });
    }

    function submitOrder(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const selectableItemIds = new Set(
            selectableBomItems.map(({ item }) => String(item.id)),
        );
        orderForm.transform((data) => ({
            ...data,
            alternatives: Object.fromEntries(
                Object.entries(data.alternatives).filter(
                    ([itemId, alternativeId]) =>
                        selectableItemIds.has(itemId) && alternativeId !== '',
                ),
            ),
        }));
        orderForm.post(base + '/orders', {
            preserveScroll: true,
            onSuccess: () => {
                orderForm.reset(
                    'product_id',
                    'bom_id',
                    'warehouse_id',
                    'work_center_id',
                    'planned_start_on',
                    'planned_finish_on',
                    'notes',
                    'alternatives',
                );
                orderForm.setData('idempotency_key', key('mfg-order'));
            },
        });
    }

    const orderStatuses = Object.entries(statusCounts).map(
        ([status, count]) => ({ status, count }),
    );

    return (
        <>
            <Head title={'تولید و کارخانه · ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--manufacturing mx-auto max-w-7xl min-w-0 space-y-6 p-4 pb-12 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                                    title={<>تولید و مدیریت کارخانه</>}
                                    description={<>{workspace.name} · فرمول‌ها، خطوط تولید، سفارش‌ها و
                                            گردش واقعی انبار</>}
                                    backAction={<>
                <Link
                                            href="/dashboard"
                                            className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                        >
                                            <ArrowRight className="size-4" />
                                            بازگشت به فضاهای کاری
                                        </Link>
                </>}
                                    dataTourTarget="manufacturing-overview"
                                    actions={<>
                <div className="space-y-2">
                                        
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Factory className="size-6 text-primary" />
                                            
                                            <Badge
                                                variant={
                                                    props.canManage ? 'default' : 'secondary'
                                                }
                                            >
                                                {props.canManage
                                                    ? 'دسترسی مدیریت'
                                                    : 'فقط مشاهده'}
                                            </Badge>
                                        </div>
                                        
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                openPrerequisiteGuide('approved-bom')
                                            }
                                        >
                                            راهنمای پیش‌نیازها
                                        </Button>
                                        <Badge variant="outline">
                                            {props.orders.total.toLocaleString('fa-IR')} سفارش
                                        </Badge>
                                        <Badge variant="outline">
                                            {props.boms.length.toLocaleString('fa-IR')} نسخه
                                            فرمول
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

                <Card
                    className={
                        props.costingPolicy.inventory_valuation_method ===
                        'moving_weighted_average'
                            ? 'border-emerald-500/30'
                            : 'border-amber-500/30'
                    }
                >
                    <CardHeader className="pb-2">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Boxes className="size-4" />
                            وضعیت بهای تمام‌شده
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        <p>{props.costingNotice}</p>
                        <p className="text-muted-foreground">
                            روش ارزش‌گذاری:{' '}
                            <strong>
                                {props.costingPolicy
                                    .inventory_valuation_method ===
                                'moving_weighted_average'
                                    ? 'میانگین موزون متحرک دائمی'
                                    : props.costingPolicy
                                            .inventory_valuation_method ===
                                        'unselected'
                                      ? 'در انتظار تصویب مدیر مالی'
                                      : 'روش ثبت‌شده پشتیبانی نمی‌شود'}
                            </strong>
                        </p>
                        {props.canApproveCostingPolicy &&
                            props.costingPolicy.inventory_valuation_method ===
                                'unselected' && (
                                <form
                                    onSubmit={submitCostingPolicy}
                                    className="grid gap-3 border-t pt-3"
                                >
                                    <p className="text-muted-foreground">
                                        سیاست مصوب سامانه فقط «میانگین موزون
                                        متحرک دائمی» است. با ثبت علت، آن را برای
                                        این فضای کاری تأیید کنید.
                                    </p>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="costing-policy-reason">
                                            علت تصویب
                                        </Label>
                                        <Input
                                            id="costing-policy-reason"
                                            value={
                                                costingPolicyForm.data.reason
                                            }
                                            onChange={(event) =>
                                                costingPolicyForm.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                            minLength={10}
                                            maxLength={255}
                                            required
                                            disabled={
                                                costingPolicyForm.processing
                                            }
                                            placeholder="علت و مستند تصویب سیاست را بنویسید"
                                        />
                                        <InputError
                                            message={
                                                costingPolicyForm.errors.reason
                                            }
                                        />
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={
                                            costingPolicyForm.processing ||
                                            costingPolicyForm.data.reason.trim()
                                                .length < 10
                                        }
                                    >
                                        {costingPolicyForm.processing
                                            ? 'در حال ثبت...'
                                            : 'تصویب سیاست ارزش‌گذاری'}
                                    </Button>
                                </form>
                            )}
                    </CardContent>
                </Card>

                {props.canManageLedgerAccountMappings && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                نگاشت حساب موجودی، WIP و بهای تمام‌شده فروش
                            </CardTitle>
                            <CardDescription>
                                حساب‌ها باید از قبل در سرفصل‌های مالی همین فضای
                                کاری تعریف و فعال شده باشند. این تنظیم فقط نگاشت
                                حساب را نسخه‌بندی می‌کند و به‌تنهایی هیچ سند
                                دفترکلی صادر نمی‌کند.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {availableLedgerMappingAccounts.length > 0 ? (
                                <form
                                    onSubmit={submitLedgerAccountMapping}
                                    className="grid gap-3 rounded-xl border p-4 lg:grid-cols-2"
                                >
                                    <SelectField
                                        label="نوع نگاشت"
                                        value={
                                            ledgerAccountMappingForm.data
                                                .mapping_role
                                        }
                                        onChange={(value) => {
                                            ledgerAccountMappingForm.setData(
                                                'mapping_role',
                                                value,
                                            );
                                            ledgerAccountMappingForm.setData(
                                                'chart_account_id',
                                                '',
                                            );
                                        }}
                                        required
                                        options={[
                                            {
                                                value: 'inventory_asset',
                                                label: 'دارایی موجودی کالا',
                                            },
                                            {
                                                value: 'work_in_progress_asset',
                                                label: 'دارایی تولید در جریان ساخت (WIP)',
                                            },
                                            {
                                                value: 'cost_of_goods_sold_expense',
                                                label: 'هزینه بهای تمام‌شده کالای فروش‌رفته (COGS)',
                                            },
                                            {
                                                value: 'opening_balance_equity',
                                                label: 'حساب مقابل افتتاحیه موجودی (حقوق مالکانه)',
                                            },
                                            {
                                                value: 'wip_variance_expense',
                                                label: 'هزینه واریانس مجاز تولید (WIP)',
                                            },
                                        ]}
                                    />
                                    <SelectField
                                        label={
                                            isExpenseMapping
                                                ? ledgerAccountMappingForm.data
                                                      .mapping_role ===
                                                  'wip_variance_expense'
                                                    ? 'حساب معین هزینه واریانس تولید'
                                                    : 'حساب معین هزینه بهای تمام‌شده'
                                                : isOpeningBalanceEquityMapping
                                                  ? 'حساب معین حقوق مالکانه بستانکار'
                                                  : 'حساب معین دارایی'
                                        }
                                        value={
                                            ledgerAccountMappingForm.data
                                                .chart_account_id
                                        }
                                        onChange={(value) =>
                                            ledgerAccountMappingForm.setData(
                                                'chart_account_id',
                                                value,
                                            )
                                        }
                                        required
                                        options={availableLedgerMappingAccounts.map(
                                            (account) => ({
                                                value: String(account.id),
                                                label:
                                                    account.code +
                                                    ' — ' +
                                                    account.name,
                                            }),
                                        )}
                                    />
                                    <div className="grid gap-1.5 lg:col-span-2">
                                        <Label htmlFor="ledger-mapping-reason">
                                            علت و مستند تغییر نگاشت
                                        </Label>
                                        <Input
                                            id="ledger-mapping-reason"
                                            value={
                                                ledgerAccountMappingForm.data
                                                    .reason
                                            }
                                            onChange={(event) =>
                                                ledgerAccountMappingForm.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                            minLength={10}
                                            maxLength={255}
                                            required
                                            disabled={
                                                ledgerAccountMappingForm.processing
                                            }
                                            placeholder="علت انتخاب یا اصلاح حساب را بنویسید"
                                        />
                                        <InputError
                                            message={
                                                ledgerAccountMappingForm.errors
                                                    .reason
                                            }
                                        />
                                        <InputError
                                            message={
                                                ledgerAccountMappingForm.errors
                                                    .chart_account_id
                                            }
                                        />
                                        <InputError
                                            message={
                                                ledgerAccountMappingForm.errors
                                                    .mapping_role
                                            }
                                        />
                                    </div>
                                    <div className="lg:col-span-2">
                                        <Button
                                            type="submit"
                                            disabled={
                                                ledgerAccountMappingForm.processing ||
                                                ledgerAccountMappingForm.data
                                                    .chart_account_id === '' ||
                                                ledgerAccountMappingForm.data.reason.trim()
                                                    .length < 10
                                            }
                                        >
                                            {ledgerAccountMappingForm.processing
                                                ? 'در حال ثبت نسخه...'
                                                : 'ثبت نسخه جدید نگاشت'}
                                        </Button>
                                    </div>
                                </form>
                            ) : (
                                <Empty>
                                    {(isExpenseMapping
                                        ? 'حساب معین هزینه فعال و مستقلی برای این نگاشت وجود ندارد. ابتدا یک سرفصل هزینه بدهکار و مستقل در کدینگ مالی همین فضای کاری تعریف کنید.'
                                        : isOpeningBalanceEquityMapping
                                          ? 'حساب معین حقوق مالکانه فعال و مستقلی برای افتتاحیه وجود ندارد. ابتدا یک سرفصل حقوق مالکانه بستانکار و مستقل تعریف کنید.'
                                          : 'حساب دارایی فعال و مستقلی برای نگاشت جدید وجود ندارد. ابتدا یک سرفصل دارایی مستقل در کدینگ مالی همین فضای کاری تعریف کنید.') +
                                        ' هیچ حسابی خودکار انتخاب نمی‌شود.'}
                                </Empty>
                            )}

                            {props.ledgerAccountMappings.length > 0 ? (
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[720px] text-sm">
                                        <thead>
                                            <tr className="border-b text-right text-muted-foreground">
                                                <th className="px-2 py-2 font-medium">
                                                    نقش
                                                </th>
                                                <th className="px-2 py-2 font-medium">
                                                    حساب معین
                                                </th>
                                                <th className="px-2 py-2 font-medium">
                                                    نسخه
                                                </th>
                                                <th className="px-2 py-2 font-medium">
                                                    تاریخ ثبت
                                                </th>
                                                <th className="px-2 py-2 font-medium">
                                                    علت
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {props.ledgerAccountMappings.map(
                                                (mapping) => (
                                                    <tr
                                                        key={mapping.id}
                                                        className="border-b last:border-0"
                                                    >
                                                        <td className="px-2 py-3">
                                                            {mapping.mapping_role ===
                                                            'inventory_asset'
                                                                ? 'موجودی کالا'
                                                                : mapping.mapping_role ===
                                                                    'work_in_progress_asset'
                                                                  ? 'تولید در جریان ساخت (WIP)'
                                                                  : mapping.mapping_role ===
                                                                      'cost_of_goods_sold_expense'
                                                                    ? 'بهای تمام‌شده کالای فروش‌رفته'
                                                                    : mapping.mapping_role ===
                                                                        'opening_balance_equity'
                                                                      ? 'حساب مقابل افتتاحیه موجودی'
                                                                      : 'هزینه واریانس تولید (WIP)'}
                                                            {mapping.is_current ===
                                                                1 && (
                                                                <Badge className="mr-2">
                                                                    جاری
                                                                </Badge>
                                                            )}
                                                        </td>
                                                        <td className="px-2 py-3">
                                                            <span className="font-medium">
                                                                {
                                                                    mapping.account_code
                                                                }
                                                            </span>
                                                            <span className="mr-2 text-muted-foreground">
                                                                {
                                                                    mapping.account_name
                                                                }
                                                            </span>
                                                        </td>
                                                        <td className="px-2 py-3 tabular-nums">
                                                            {mapping.revision.toLocaleString(
                                                                'fa-IR',
                                                            )}
                                                        </td>
                                                        <td className="px-2 py-3 whitespace-nowrap">
                                                            {formatPersianDateTime(
                                                                mapping.mapped_at,
                                                            )}
                                                        </td>
                                                        <td className="px-2 py-3">
                                                            {mapping.reason}
                                                        </td>
                                                    </tr>
                                                ),
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            ) : (
                                <Empty>
                                    هنوز نگاشت حساب موجودی یا WIP تصویب نشده
                                    است.
                                </Empty>
                            )}
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-3 sm:grid-cols-3">
                    {orderStatuses.map(({ status, count }) => (
                        <Card key={status}>
                            <CardContent className="flex items-center justify-between p-4">
                                <span className="text-sm text-muted-foreground">
                                    {statusLabels[status] ?? status}
                                </span>
                                <strong className="text-xl tabular-nums">
                                    {count.toLocaleString('fa-IR')}
                                </strong>
                            </CardContent>
                        </Card>
                    ))}
                    {orderStatuses.length === 0 && (
                        <Card className="sm:col-span-3">
                            <CardContent className="p-4 text-sm text-muted-foreground">
                                هنوز سفارشی برای نمایش وجود ندارد.
                            </CardContent>
                        </Card>
                    )}
                </div>

                <section
                    aria-label="خلاصه زمان‌بندی تولید"
                    data-lenya-tour-target="manufacturing-schedule"
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5"
                >
                    {[
                        {
                            key: 'active',
                            label: 'سفارش باز',
                            value: props.scheduleSummary.active,
                            warning: false,
                        },
                        {
                            key: 'overdue',
                            label: 'عقب‌افتاده',
                            value: props.scheduleSummary.overdue,
                            warning: true,
                        },
                        {
                            key: 'due_soon',
                            label: 'سررسید تا ۷ روز',
                            value: props.scheduleSummary.due_soon,
                            warning: false,
                        },
                        {
                            key: 'completed_on_time',
                            label: 'اتمام به‌موقع',
                            value: props.scheduleSummary.completed_on_time,
                            warning: false,
                        },
                        {
                            key: 'completed_late',
                            label: 'اتمام با تأخیر',
                            value: props.scheduleSummary.completed_late,
                            warning: true,
                        },
                    ].map((item) => (
                        <Card key={item.key}>
                            <CardContent className="flex items-center justify-between gap-2 p-4">
                                <span className="text-sm text-muted-foreground">
                                    {item.label}
                                </span>
                                <strong
                                    className={
                                        item.warning && item.value > 0
                                            ? 'text-xl text-destructive tabular-nums'
                                            : 'text-xl tabular-nums'
                                    }
                                >
                                    {item.value.toLocaleString('fa-IR')}
                                </strong>
                            </CardContent>
                        </Card>
                    ))}
                </section>

                {props.canViewFinance && props.conversionCostSummary && (
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base">
                                انحراف هزینه تبدیل تولید
                            </CardTitle>
                            <CardDescription>
                                جمع سفارش‌های همین فضای کاری و محدوده شعب قابل
                                مشاهده؛ بدون ارزش مواد و WIP
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {[
                                {
                                    label: 'برنامه‌ای · نیروی کار',
                                    value: props.conversionCostSummary
                                        .planned_labor,
                                },
                                {
                                    label: 'برنامه‌ای · سربار',
                                    value: props.conversionCostSummary
                                        .planned_overhead,
                                },
                                {
                                    label: 'جمع برنامه‌ای',
                                    value: props.conversionCostSummary
                                        .planned_total,
                                },
                                {
                                    label: 'واقعی · نیروی کار',
                                    value: props.conversionCostSummary
                                        .actual_labor,
                                },
                                {
                                    label: 'واقعی · سربار',
                                    value: props.conversionCostSummary
                                        .actual_overhead,
                                },
                                {
                                    label: 'واقعی · عملیات',
                                    value: props.conversionCostSummary
                                        .actual_operation,
                                },
                                {
                                    label: 'جمع واقعی',
                                    value: props.conversionCostSummary
                                        .actual_total,
                                },
                                {
                                    label: 'انحراف از برنامه',
                                    value: props.conversionCostSummary.variance,
                                },
                            ].map((item) => (
                                <div
                                    key={item.label}
                                    className="min-w-0 rounded-lg border p-3"
                                >
                                    <p className="text-xs text-muted-foreground">
                                        {item.label}
                                    </p>
                                    <p
                                        className="mt-1 text-lg font-semibold break-all tabular-nums"
                                        dir="ltr"
                                    >
                                        {item.value}{' '}
                                        {props.conversionCostSummary?.currency}
                                    </p>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                <div
                    className="flex flex-wrap gap-2 border-b pb-3"
                    data-lenya-tour-target="manufacturing-navigation"
                >
                    {(
                        [
                            ['orders', 'سفارش‌های تولید'],
                            ['boms', 'فرمول‌های تولید'],
                            ['centers', 'خط و ایستگاه کاری'],
                        ] as const
                    ).map(([tab, label]) => (
                        <Button
                            key={tab}
                            type="button"
                            size="sm"
                            variant={activeTab === tab ? 'default' : 'outline'}
                            onClick={() => setActiveTab(tab)}
                        >
                            {label}
                        </Button>
                    ))}
                </div>

                {activeTab === 'orders' && (
                    <section className="space-y-5">
                        {props.canManage && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2">
                                        <Plus className="size-4" />
                                        ایجاد سفارش تولید
                                    </CardTitle>
                                    <CardDescription>
                                        سفارش به نسخه تأییدشده BOM و انبار فعال
                                        متصل می‌شود. مواد در مرحله رزرو از موجودی
                                        واقعی کنترل خواهند شد.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={submitOrder}
                                        className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
                                    >
                                        <SelectField
                                            label="محصول نهایی"
                                            value={orderForm.data.product_id}
                                            onChange={(v) => {
                                                orderForm.setData(
                                                    (current) => ({
                                                        ...current,
                                                        product_id: v,
                                                        bom_id: '',
                                                        alternatives: {},
                                                    }),
                                                );
                                            }}
                                            required
                                            onEmptyClick={() =>
                                                openPrerequisiteGuide(
                                                    'finished-product',
                                                )
                                            }
                                            options={props.products.map(
                                                (item) => ({
                                                    value: String(item.id),
                                                    label:
                                                        item.name +
                                                        (item.sku
                                                            ? ' · ' + item.sku
                                                            : ''),
                                                }),
                                            )}
                                        />
                                        <SelectField
                                            label="نسخه فرمول تأییدشده"
                                            value={orderForm.data.bom_id}
                                            onChange={(v) =>
                                                orderForm.setData(
                                                    (current) => ({
                                                        ...current,
                                                        bom_id: v,
                                                        alternatives: {},
                                                    }),
                                                )
                                            }
                                            required
                                            onEmptyClick={() =>
                                                openPrerequisiteGuide(
                                                    'approved-bom',
                                                )
                                            }
                                            options={approvedBoms
                                                .filter(
                                                    (bom) =>
                                                        !orderForm.data
                                                            .product_id ||
                                                        bom.product_id ===
                                                            Number(
                                                                orderForm.data
                                                                    .product_id,
                                                            ),
                                                )
                                                .map((bom) => ({
                                                    value: String(bom.id),
                                                    label:
                                                        bom.product_name +
                                                        ' · نسخه ' +
                                                        bom.version,
                                                }))}
                                        />
                                        <SelectField
                                            label="انبار خروج و ورود"
                                            value={orderForm.data.warehouse_id}
                                            onChange={(v) =>
                                                orderForm.setData(
                                                    'warehouse_id',
                                                    v,
                                                )
                                            }
                                            required
                                            onEmptyClick={() =>
                                                openPrerequisiteGuide(
                                                    'warehouse',
                                                )
                                            }
                                            options={props.warehouses.map(
                                                (item) => ({
                                                    value: String(item.id),
                                                    label:
                                                        item.name +
                                                        (item.code
                                                            ? ' · ' + item.code
                                                            : ''),
                                                }),
                                            )}
                                        />
                                        <SelectField
                                            label="خط تولید (اختیاری)"
                                            value={
                                                orderForm.data.work_center_id
                                            }
                                            onChange={(v) =>
                                                orderForm.setData(
                                                    'work_center_id',
                                                    v,
                                                )
                                            }
                                            onEmptyClick={() =>
                                                openPrerequisiteGuide(
                                                    'work-center',
                                                )
                                            }
                                            options={props.workCenters.map(
                                                (item) => ({
                                                    value: String(item.id),
                                                    label: item.name,
                                                }),
                                            )}
                                        />
                                        {selectableBomItems.length > 0 && (
                                            <div className="space-y-3 rounded-xl border p-3 sm:col-span-2 lg:col-span-3">
                                                <p className="text-sm font-semibold">
                                                    انتخاب مواد جایگزین
                                                    (اختیاری)
                                                </p>
                                                {selectableBomItems.map(
                                                    ({ item, depth }) => (
                                                        <SelectField
                                                            key={item.id}
                                                            label={
                                                                (depth > 0
                                                                    ? '└ '
                                                                    : '') +
                                                                item.component_name +
                                                                (depth > 0
                                                                    ? ' · زیر‌فرمول'
                                                                    : ' · جایگزین اختیاری')
                                                            }
                                                            value={
                                                                orderForm.data
                                                                    .alternatives[
                                                                    String(
                                                                        item.id,
                                                                    )
                                                                ] ?? ''
                                                            }
                                                            onChange={(value) =>
                                                                orderForm.setData(
                                                                    'alternatives',
                                                                    (() => {
                                                                        const next =
                                                                            {
                                                                                ...orderForm
                                                                                    .data
                                                                                    .alternatives,
                                                                            };
                                                                        if (
                                                                            value
                                                                        )
                                                                            next[
                                                                                String(
                                                                                    item.id,
                                                                                )
                                                                            ] =
                                                                                value;
                                                                        else
                                                                            delete next[
                                                                                String(
                                                                                    item.id,
                                                                                )
                                                                            ];
                                                                        return next;
                                                                    })(),
                                                                )
                                                            }
                                                            options={[
                                                                {
                                                                    value: '',
                                                                    label:
                                                                        'استفاده از ماده اصلی · ' +
                                                                        item.component_name,
                                                                },
                                                                ...props.bomAlternatives
                                                                    .filter(
                                                                        (
                                                                            alternative,
                                                                        ) =>
                                                                            alternative.bom_item_id ===
                                                                            item.id,
                                                                    )
                                                                    .map(
                                                                        (
                                                                            alternative,
                                                                        ) => ({
                                                                            value: String(
                                                                                alternative.product_id,
                                                                            ),
                                                                            label:
                                                                                alternative.product_name +
                                                                                ' · ضریب ' +
                                                                                alternative.quantity_factor,
                                                                        }),
                                                                    ),
                                                            ]}
                                                        />
                                                    ),
                                                )}
                                                <p className="text-xs text-muted-foreground">
                                                    انتخاب جایگزین در زیر‌فرمول‌ها
                                                    فقط برای مسیر ساخت انتخاب‌شده
                                                    اعمال می‌شود. ضریب مقدار هر
                                                    جایگزین روی همان ردیف اثر
                                                    می‌گذارد و واحد پایه باید
                                                    یکسان باشد.
                                                </p>
                                            </div>
                                        )}
                                        <Field
                                            label="تعداد برنامه‌ریزی‌شده"
                                            type="number"
                                            min="0.0001"
                                            step="0.0001"
                                            required
                                            value={
                                                orderForm.data.planned_quantity
                                            }
                                            onChange={(v) =>
                                                orderForm.setData(
                                                    'planned_quantity',
                                                    v,
                                                )
                                            }
                                        />
                                        <Field
                                            label="شروع برنامه‌ریزی"
                                            type="date"
                                            value={
                                                orderForm.data.planned_start_on
                                            }
                                            onChange={(v) =>
                                                orderForm.setData(
                                                    'planned_start_on',
                                                    v,
                                                )
                                            }
                                        />
                                        <Field
                                            label="پایان برنامه‌ریزی"
                                            type="date"
                                            value={
                                                orderForm.data.planned_finish_on
                                            }
                                            onChange={(v) =>
                                                orderForm.setData(
                                                    'planned_finish_on',
                                                    v,
                                                )
                                            }
                                        />
                                        <div className="sm:col-span-2 lg:col-span-3">
                                            <Label htmlFor="order-notes">
                                                توضیحات
                                            </Label>
                                            <Input
                                                id="order-notes"
                                                value={orderForm.data.notes}
                                                onChange={(event) =>
                                                    orderForm.setData(
                                                        'notes',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                        <InputError
                                            message={
                                                orderForm.errors.product_id ||
                                                orderForm.errors.bom_id ||
                                                orderForm.errors.warehouse_id ||
                                                orderForm.errors
                                                    .planned_quantity ||
                                                orderForm.errors
                                                    .idempotency_key ||
                                                orderForm.errors.alternatives
                                            }
                                        />
                                        <div className="sm:col-span-2 lg:col-span-3">
                                            <Button
                                                disabled={orderForm.processing}
                                            >
                                                {orderForm.processing
                                                    ? 'در حال ثبت…'
                                                    : 'ثبت سفارش تولید'}
                                            </Button>
                                        </div>
                                    </form>
                                </CardContent>
                            </Card>
                        )}
                        <Card>
                            <CardHeader>
                                <CardTitle>سفارش‌های تولید</CardTitle>
                                <CardDescription>
                                    برای مدیریت رزرو مواد، مراحل، مصرف و رسید
                                    محصول وارد جزئیات سفارش شوید.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {props.orders.data.length === 0 ? (
                                    <Empty>
                                        سفارشی وجود ندارد. ابتدا یک فرمول
                                        تأییدشده بسازید و سپس سفارش تولید ایجاد
                                        کنید.
                                    </Empty>
                                ) : (
                                    <div className="overflow-x-auto rounded-lg border">
                                        <table className="w-full min-w-[760px] text-right text-sm">
                                            <thead className="bg-muted/50">
                                                <tr>
                                                    {[
                                                        'شماره',
                                                        'محصول',
                                                        'مقدار برنامه',
                                                        'مقدار تولید',
                                                        'انبار',
                                                        'وضعیت',
                                                        'زمان‌بندی',
                                                        '',
                                                    ].map((h) => (
                                                        <th
                                                            key={h}
                                                            className="px-3 py-3 font-medium text-muted-foreground"
                                                        >
                                                            {h}
                                                        </th>
                                                    ))}
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {props.orders.data.map(
                                                    (order) => (
                                                        <tr key={order.id}>
                                                            <td className="px-3 py-3 font-medium">
                                                                {
                                                                    order.order_number
                                                                }
                                                            </td>
                                                            <td className="px-3 py-3">
                                                                {
                                                                    order.product_name
                                                                }
                                                            </td>
                                                            <td className="px-3 py-3 tabular-nums">
                                                                {
                                                                    order.planned_quantity
                                                                }
                                                            </td>
                                                            <td className="px-3 py-3 tabular-nums">
                                                                {
                                                                    order.produced_quantity
                                                                }
                                                            </td>
                                                            <td className="px-3 py-3">
                                                                {
                                                                    order.warehouse_name
                                                                }
                                                            </td>
                                                            <td className="px-3 py-3">
                                                                <Badge
                                                                    variant={
                                                                        order.status ===
                                                                        'completed'
                                                                            ? 'default'
                                                                            : 'secondary'
                                                                    }
                                                                >
                                                                    {statusLabels[
                                                                        order
                                                                            .status
                                                                    ] ??
                                                                        order.status}
                                                                </Badge>
                                                            </td>
                                                            <td className="px-3 py-3">
                                                                <div className="flex flex-col gap-1">
                                                                    <Badge
                                                                        variant={
                                                                            order.schedule_status ===
                                                                                'late' ||
                                                                            order.schedule_status ===
                                                                                'overdue'
                                                                                ? 'destructive'
                                                                                : order.schedule_status ===
                                                                                        'early' ||
                                                                                    order.schedule_status ===
                                                                                        'on_time'
                                                                                  ? 'default'
                                                                                  : 'secondary'
                                                                        }
                                                                    >
                                                                        {
                                                                            {
                                                                                not_scheduled:
                                                                                    'بدون موعد',
                                                                                late: 'اتمام با تأخیر',
                                                                                early: 'اتمام زودتر',
                                                                                on_time:
                                                                                    'اتمام به‌موقع',
                                                                                overdue:
                                                                                    'عقب‌افتاده',
                                                                                on_track:
                                                                                    'طبق برنامه',
                                                                            }[
                                                                                order
                                                                                    .schedule_status
                                                                            ]
                                                                        }
                                                                    </Badge>
                                                                    {order.schedule_variance_days !==
                                                                        null && (
                                                                        <span className="text-xs text-muted-foreground tabular-nums">
                                                                            {order.schedule_variance_days ===
                                                                            0
                                                                                ? 'بدون انحراف'
                                                                                : order.schedule_variance_days >
                                                                                    0
                                                                                  ? order.schedule_variance_days.toLocaleString(
                                                                                        'fa-IR',
                                                                                    ) +
                                                                                    ' روز تأخیر'
                                                                                  : Math.abs(
                                                                                        order.schedule_variance_days,
                                                                                    ).toLocaleString(
                                                                                        'fa-IR',
                                                                                    ) +
                                                                                    ' روز زودتر'}
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            </td>
                                                            <td className="px-3 py-3">
                                                                <Button
                                                                    asChild
                                                                    size="sm"
                                                                    variant="outline"
                                                                >
                                                                    <Link
                                                                        href={
                                                                            base +
                                                                            '/orders/' +
                                                                            order.id
                                                                        }
                                                                    >
                                                                        جزئیات
                                                                    </Link>
                                                                </Button>
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                                <p className="mt-3 text-xs text-muted-foreground">
                                    مجموع{' '}
                                    {props.orders.total.toLocaleString('fa-IR')}{' '}
                                    سفارش · صفحه{' '}
                                    {props.orders.current_page.toLocaleString(
                                        'fa-IR',
                                    )}{' '}
                                    از{' '}
                                    {props.orders.last_page.toLocaleString(
                                        'fa-IR',
                                    )}
                                </p>
                            </CardContent>
                        </Card>
                    </section>
                )}

                {activeTab === 'boms' && (
                    <section className="space-y-5">
                        {!props.canManageAllBranches && (
                            <div
                                role="status"
                                className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-4 text-sm"
                            >
                                فرمول‌ها، جایگزین مواد و مراحل استاندارد در سطح
                                کل فضای کاری مشترک‌اند؛ ایجاد یا تصویب آن‌ها فقط
                                برای مدیر فضای کاری مجاز است. شما می‌توانید
                                نسخه‌های تأییدشده را برای سفارش شعبه خود مشاهده و
                                استفاده کنید.
                            </div>
                        )}
                        {props.canManage && props.canManageAllBranches && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        تعریف نسخه فرمول تولید (BOM)
                                    </CardTitle>
                                    <CardDescription>
                                        برای هر محصول نسخه مستقل بسازید. پس از
                                        تأیید، نسخه قفل می‌شود و تغییرات در نسخه
                                        بعدی انجام می‌گیرد.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={submitBom}
                                        className="space-y-5"
                                    >
                                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                            <SelectField
                                                label="محصول نهایی"
                                                required
                                                value={bomForm.data.product_id}
                                                onChange={(v) =>
                                                    bomForm.setData(
                                                        'product_id',
                                                        v,
                                                    )
                                                }
                                                onEmptyClick={() =>
                                                    openPrerequisiteGuide(
                                                        'finished-product',
                                                    )
                                                }
                                                options={props.products.map(
                                                    (item) => ({
                                                        value: String(item.id),
                                                        label: item.name,
                                                    }),
                                                )}
                                            />
                                            <Field
                                                label="مقدار خروجی مرجع"
                                                value={
                                                    bomForm.data.output_quantity
                                                }
                                                onChange={(v) =>
                                                    bomForm.setData(
                                                        'output_quantity',
                                                        v,
                                                    )
                                                }
                                                type="number"
                                                min="0.0001"
                                                step="0.0001"
                                                required
                                            />
                                            <Field
                                                label="بازده تولید (%)"
                                                value={
                                                    bomForm.data.yield_percent
                                                }
                                                onChange={(v) =>
                                                    bomForm.setData(
                                                        'yield_percent',
                                                        v,
                                                    )
                                                }
                                                type="number"
                                                min="0.0001"
                                                max="100"
                                                step="0.0001"
                                                required
                                            />
                                            <Field
                                                label="ضایعات مجاز کل (%)"
                                                value={
                                                    bomForm.data
                                                        .allowed_scrap_percent
                                                }
                                                onChange={(v) =>
                                                    bomForm.setData(
                                                        'allowed_scrap_percent',
                                                        v,
                                                    )
                                                }
                                                type="number"
                                                min="0"
                                                max="100"
                                                step="0.0001"
                                            />
                                            <Field
                                                label="شروع اعتبار"
                                                type="date"
                                                value={bomForm.data.valid_from}
                                                onChange={(v) =>
                                                    bomForm.setData(
                                                        'valid_from',
                                                        v,
                                                    )
                                                }
                                            />
                                            <Field
                                                label="پایان اعتبار"
                                                type="date"
                                                value={bomForm.data.valid_until}
                                                onChange={(v) =>
                                                    bomForm.setData(
                                                        'valid_until',
                                                        v,
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="space-y-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <h3 className="font-semibold">
                                                    مواد اولیه و نیمه‌ساخته
                                                </h3>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        bomForm.setData(
                                                            'items',
                                                            [
                                                                ...bomForm.data
                                                                    .items,
                                                                {
                                                                    product_id:
                                                                        '',
                                                                    unit_id: '',
                                                                    quantity:
                                                                        '1',
                                                                    scrap_percent:
                                                                        '0',
                                                                    supply_mode:
                                                                        'stock',
                                                                    notes: '',
                                                                },
                                                            ],
                                                        )
                                                    }
                                                >
                                                    افزودن قلم
                                                </Button>
                                            </div>
                                            {bomForm.data.items.map(
                                                (item, index) => (
                                                    <div
                                                        key={index}
                                                        className="grid gap-3 rounded-xl border p-3 sm:grid-cols-2 lg:grid-cols-5"
                                                    >
                                                        <SelectField
                                                            label="کالا"
                                                            required
                                                            value={
                                                                item.product_id
                                                            }
                                                            onChange={(v) => {
                                                                const selected =
                                                                    props.products.find(
                                                                        (
                                                                            product,
                                                                        ) =>
                                                                            product.id ===
                                                                            Number(
                                                                                v,
                                                                            ),
                                                                    );
                                                                updateBomItem(
                                                                    index,
                                                                    {
                                                                        product_id:
                                                                            v,
                                                                        unit_id:
                                                                            selected?.unit_id
                                                                                ? String(
                                                                                      selected.unit_id,
                                                                                  )
                                                                                : '',
                                                                    },
                                                                );
                                                            }}
                                                            onEmptyClick={() =>
                                                                openPrerequisiteGuide(
                                                                    'material',
                                                                )
                                                            }
                                                            options={props.products
                                                                .filter(
                                                                    (product) =>
                                                                        product.id !==
                                                                        Number(
                                                                            bomForm
                                                                                .data
                                                                                .product_id,
                                                                        ),
                                                                )
                                                                .map(
                                                                    (
                                                                        product,
                                                                    ) => ({
                                                                        value: String(
                                                                            product.id,
                                                                        ),
                                                                        label: product.name,
                                                                    }),
                                                                )}
                                                        />
                                                        <Field
                                                            label="مقدار"
                                                            required
                                                            type="number"
                                                            min="0.0001"
                                                            step="0.0001"
                                                            value={
                                                                item.quantity
                                                            }
                                                            onChange={(v) =>
                                                                updateBomItem(
                                                                    index,
                                                                    {
                                                                        quantity:
                                                                            v,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                        <Field
                                                            label="ضایعات جزء (%)"
                                                            type="number"
                                                            min="0"
                                                            max="100"
                                                            step="0.0001"
                                                            value={
                                                                item.scrap_percent
                                                            }
                                                            onChange={(v) =>
                                                                updateBomItem(
                                                                    index,
                                                                    {
                                                                        scrap_percent:
                                                                            v,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                        <SelectField
                                                            label="شیوه تأمین"
                                                            value={
                                                                item.supply_mode
                                                            }
                                                            onChange={(v) =>
                                                                updateBomItem(
                                                                    index,
                                                                    {
                                                                        supply_mode:
                                                                            v as BomItem['supply_mode'],
                                                                    },
                                                                )
                                                            }
                                                            options={[
                                                                {
                                                                    value: 'stock',
                                                                    label: 'مصرف از انبار',
                                                                },
                                                                {
                                                                    value: 'manufacture',
                                                                    label: 'نیمه‌ساخته با BOM',
                                                                },
                                                                {
                                                                    value: 'explode',
                                                                    label: 'بازکردن چندسطحی',
                                                                },
                                                            ]}
                                                        />
                                                        <div className="flex items-end gap-2">
                                                            <Button
                                                                type="button"
                                                                variant="destructive"
                                                                size="sm"
                                                                disabled={
                                                                    bomForm.data
                                                                        .items
                                                                        .length ===
                                                                    1
                                                                }
                                                                onClick={() =>
                                                                    bomForm.setData(
                                                                        'items',
                                                                        bomForm.data.items.filter(
                                                                            (
                                                                                _,
                                                                                itemIndex,
                                                                            ) =>
                                                                                itemIndex !==
                                                                                index,
                                                                        ),
                                                                    )
                                                                }
                                                            >
                                                                حذف قلم
                                                            </Button>
                                                            <span className="text-xs text-muted-foreground">
                                                                واحد:{' '}
                                                                {props.products.find(
                                                                    (product) =>
                                                                        product.id ===
                                                                        Number(
                                                                            item.product_id,
                                                                        ),
                                                                )?.unit ?? '—'}
                                                            </span>
                                                        </div>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                        <InputError
                                            message={
                                                bomForm.errors.items ||
                                                bomForm.errors.product_id ||
                                                bomForm.errors.yield_percent ||
                                                bomForm.errors.idempotency_key
                                            }
                                        />
                                        <Button disabled={bomForm.processing}>
                                            {bomForm.processing
                                                ? 'در حال ذخیره…'
                                                : 'ثبت نسخه پیش‌نویس فرمول'}
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        )}
                        <Card>
                            <CardHeader>
                                <CardTitle>نسخه‌های فرمول</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {props.boms.length === 0 ? (
                                    <Empty>هنوز فرمولی ثبت نشده است.</Empty>
                                ) : (
                                    props.boms.map((bom) => (
                                        <div
                                            key={bom.id}
                                            className="space-y-4 rounded-lg border p-4"
                                        >
                                            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                                <div className="min-w-0 space-y-1">
                                                    <p className="font-semibold">
                                                        {bom.product_name} ·
                                                        نسخه{' '}
                                                        {bom.version.toLocaleString(
                                                            'fa-IR',
                                                        )}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        خروجی مرجع{' '}
                                                        {bom.output_quantity} ·
                                                        بازده{' '}
                                                        {bom.yield_percent}% ·
                                                        ضایعات مجاز{' '}
                                                        {
                                                            bom.allowed_scrap_percent
                                                        }
                                                        % · اعتبار{' '}
                                                        {bom.valid_from ??
                                                            'بدون شروع'}{' '}
                                                        تا{' '}
                                                        {bom.valid_until ??
                                                            'بدون پایان'}
                                                    </p>
                                                </div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Badge
                                                        variant={
                                                            bom.status ===
                                                            'approved'
                                                                ? 'default'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {statusLabels[
                                                            bom.status
                                                        ] ?? bom.status}
                                                    </Badge>
                                                    {props.canManage &&
                                                        props.canManageAllBranches &&
                                                        bom.status ===
                                                            'draft' && (
                                                            <Button
                                                                size="sm"
                                                                onClick={() => {
                                                                    if (
                                                                        window.confirm(
                                                                            'تأیید فرمول باعث قفل شدن این نسخه می‌شود. ادامه می‌دهید؟',
                                                                        )
                                                                    ) {
                                                                        router.post(
                                                                            base +
                                                                                '/boms/' +
                                                                                bom.id +
                                                                                '/approve',
                                                                            {},
                                                                            {
                                                                                preserveScroll: true,
                                                                            },
                                                                        );
                                                                    }
                                                                }}
                                                            >
                                                                تأیید نسخه
                                                            </Button>
                                                        )}
                                                </div>
                                            </div>
                                            <div className="space-y-3 rounded-lg bg-muted/20 p-3">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <h3 className="font-semibold">
                                                        مراحل استاندارد خط تولید
                                                    </h3>
                                                    <Badge variant="outline">
                                                        {props.bomOperations
                                                            .filter(
                                                                (operation) =>
                                                                    operation.bom_id ===
                                                                    bom.id,
                                                            )
                                                            .length.toLocaleString(
                                                                'fa-IR',
                                                            )}{' '}
                                                        مرحله
                                                    </Badge>
                                                </div>
                                                {props.bomOperations.filter(
                                                    (operation) =>
                                                        operation.bom_id ===
                                                        bom.id,
                                                ).length === 0 ? (
                                                    <Empty>
                                                        برای این نسخه مرحله
                                                        عملیاتی تعریف نشده است.
                                                    </Empty>
                                                ) : (
                                                    <div className="grid gap-2 sm:grid-cols-2">
                                                        {props.bomOperations
                                                            .filter(
                                                                (operation) =>
                                                                    operation.bom_id ===
                                                                    bom.id,
                                                            )
                                                            .map(
                                                                (operation) => (
                                                                    <div
                                                                        key={
                                                                            operation.id
                                                                        }
                                                                        className="rounded-lg border bg-background p-3 text-sm"
                                                                    >
                                                                        <p className="font-medium">
                                                                            {operation.sequence.toLocaleString(
                                                                                'fa-IR',
                                                                            )}
                                                                            .{' '}
                                                                            {
                                                                                operation.name
                                                                            }
                                                                        </p>
                                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                                            {
                                                                                operation.work_center_name
                                                                            }
                                                                            {operation.work_station_name
                                                                                ? ' · ' +
                                                                                  operation.work_station_name
                                                                                : ''}
                                                                            {' · زمان استاندارد ' +
                                                                                operation.standard_minutes +
                                                                                ' دقیقه'}
                                                                        </p>
                                                                        {props.canViewFinance &&
                                                                            operation.labor_rate !==
                                                                                null &&
                                                                            operation.overhead_rate !==
                                                                                null && (
                                                                                <p className="mt-1 text-xs text-muted-foreground">
                                                                                    نرخ
                                                                                    دستمزد
                                                                                    /
                                                                                    دقیقه{' '}
                                                                                    {
                                                                                        operation.labor_rate
                                                                                    }{' '}
                                                                                    ·
                                                                                    نرخ
                                                                                    سربار
                                                                                    /
                                                                                    دقیقه{' '}
                                                                                    {
                                                                                        operation.overhead_rate
                                                                                    }
                                                                                </p>
                                                                            )}
                                                                    </div>
                                                                ),
                                                            )}
                                                    </div>
                                                )}
                                                {props.canManage &&
                                                    props.canManageAllBranches &&
                                                    bom.status === 'draft' && (
                                                        <form
                                                            onSubmit={(event) =>
                                                                submitBomOperation(
                                                                    event,
                                                                    bom.id,
                                                                )
                                                            }
                                                            className="grid gap-3 border-t pt-3 sm:grid-cols-2 lg:grid-cols-3"
                                                        >
                                                            <SelectField
                                                                label="مرکز کاری"
                                                                required
                                                                value={
                                                                    operationCenterValues[
                                                                        bom.id
                                                                    ] ?? ''
                                                                }
                                                                onChange={(
                                                                    value,
                                                                ) => {
                                                                    setOperationCenterValues(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [bom.id]:
                                                                                value,
                                                                        }),
                                                                    );
                                                                }}
                                                                onEmptyClick={() =>
                                                                    openPrerequisiteGuide(
                                                                        'work-center',
                                                                    )
                                                                }
                                                                options={props.workCenters.map(
                                                                    (
                                                                        center,
                                                                    ) => ({
                                                                        value: String(
                                                                            center.id,
                                                                        ),
                                                                        label:
                                                                            center.name +
                                                                            ' · ' +
                                                                            center.code,
                                                                    }),
                                                                )}
                                                            />
                                                            <label className="grid min-w-0 gap-1.5 text-sm">
                                                                <span className="font-medium">
                                                                    ایستگاه کاری
                                                                    (اختیاری)
                                                                </span>
                                                                <select
                                                                    name="work_station_id"
                                                                    defaultValue=""
                                                                    disabled={
                                                                        !operationCenterValues[
                                                                            bom
                                                                                .id
                                                                        ]
                                                                    }
                                                                    onClick={() => {
                                                                        const centerId =
                                                                            Number(
                                                                                operationCenterValues[
                                                                                    bom
                                                                                        .id
                                                                                ],
                                                                            );
                                                                        if (
                                                                            centerId >
                                                                                0 &&
                                                                            !props.workStations.some(
                                                                                (
                                                                                    station,
                                                                                ) =>
                                                                                    station.work_center_id ===
                                                                                    centerId,
                                                                            )
                                                                        ) {
                                                                            openPrerequisiteGuide(
                                                                                'work-station',
                                                                                centerId,
                                                                            );
                                                                        }
                                                                    }}
                                                                    onKeyDown={(
                                                                        event,
                                                                    ) => {
                                                                        const centerId =
                                                                            Number(
                                                                                operationCenterValues[
                                                                                    bom
                                                                                        .id
                                                                                ],
                                                                            );
                                                                        if (
                                                                            centerId >
                                                                                0 &&
                                                                            (event.key ===
                                                                                'Enter' ||
                                                                                event.key ===
                                                                                    ' ') &&
                                                                            !props.workStations.some(
                                                                                (
                                                                                    station,
                                                                                ) =>
                                                                                    station.work_center_id ===
                                                                                    centerId,
                                                                            )
                                                                        ) {
                                                                            event.preventDefault();
                                                                            openPrerequisiteGuide(
                                                                                'work-station',
                                                                                centerId,
                                                                            );
                                                                        }
                                                                    }}
                                                                    className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                                                                >
                                                                    <option value="">
                                                                        بدون
                                                                        ایستگاه
                                                                        مشخص
                                                                    </option>
                                                                    {props.workStations
                                                                        .filter(
                                                                            (
                                                                                station,
                                                                            ) =>
                                                                                station.work_center_id ===
                                                                                Number(
                                                                                    operationCenterValues[
                                                                                        bom
                                                                                            .id
                                                                                    ],
                                                                                ),
                                                                        )
                                                                        .map(
                                                                            (
                                                                                station,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        station.id
                                                                                    }
                                                                                    value={
                                                                                        station.id
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        station.name
                                                                                    }{' '}
                                                                                    ·{' '}
                                                                                    {
                                                                                        station.code
                                                                                    }
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                </select>
                                                            </label>
                                                            <label className="grid min-w-0 gap-1.5 text-sm">
                                                                <span className="font-medium">
                                                                    عنوان مرحله
                                                                </span>
                                                                <Input
                                                                    name="name"
                                                                    required
                                                                    maxLength={
                                                                        160
                                                                    }
                                                                    placeholder="مثلاً برش، مونتاژ یا کنترل کیفیت"
                                                                    aria-label="عنوان مرحله عملیاتی"
                                                                />
                                                            </label>
                                                            <label className="grid min-w-0 gap-1.5 text-sm">
                                                                <span className="font-medium">
                                                                    زمان
                                                                    استاندارد
                                                                    (دقیقه)
                                                                </span>
                                                                <Input
                                                                    name="standard_minutes"
                                                                    type="number"
                                                                    min="0"
                                                                    step="0.0001"
                                                                    defaultValue="0"
                                                                    required
                                                                />
                                                            </label>
                                                            {props.canManage &&
                                                                props.canManageFinance && (
                                                                    <>
                                                                        <p className="text-xs text-muted-foreground sm:col-span-2">
                                                                            نرخ
                                                                            دستمزد
                                                                            و
                                                                            سربار
                                                                            بر
                                                                            مبنای
                                                                            هر
                                                                            دقیقه
                                                                            زمان
                                                                            استاندارد
                                                                            و با
                                                                            ارز
                                                                            سازمان
                                                                            ثبت
                                                                            می‌شود.
                                                                        </p>
                                                                        <label className="grid min-w-0 gap-1.5 text-sm">
                                                                            <span className="font-medium">
                                                                                نرخ
                                                                                دستمزد
                                                                                /
                                                                                دقیقه
                                                                            </span>
                                                                            <Input
                                                                                name="labor_rate"
                                                                                type="number"
                                                                                min="0"
                                                                                step="0.0001"
                                                                                defaultValue="0"
                                                                            />
                                                                        </label>
                                                                        <label className="grid min-w-0 gap-1.5 text-sm">
                                                                            <span className="font-medium">
                                                                                نرخ
                                                                                سربار
                                                                                /
                                                                                دقیقه
                                                                            </span>
                                                                            <Input
                                                                                name="overhead_rate"
                                                                                type="number"
                                                                                min="0"
                                                                                step="0.0001"
                                                                                defaultValue="0"
                                                                            />
                                                                        </label>
                                                                    </>
                                                                )}
                                                            <div className="flex items-end">
                                                                <Button
                                                                    type="submit"
                                                                    disabled={
                                                                        !operationCenterValues[
                                                                            bom
                                                                                .id
                                                                        ]
                                                                    }
                                                                >
                                                                    افزودن مرحله
                                                                    به مسیر
                                                                    تولید
                                                                </Button>
                                                            </div>
                                                            <div className="sm:col-span-2 lg:col-span-3">
                                                                <InputError
                                                                    message={
                                                                        operationErrors.work_center_id ||
                                                                        operationErrors.work_station_id ||
                                                                        operationErrors.name ||
                                                                        operationErrors.standard_minutes ||
                                                                        operationErrors.labor_rate ||
                                                                        operationErrors.overhead_rate ||
                                                                        operationErrors.idempotency_key
                                                                    }
                                                                />
                                                            </div>
                                                        </form>
                                                    )}
                                            </div>
                                            <div className="space-y-3">
                                                {props.bomItems.filter(
                                                    (item) =>
                                                        item.bom_id === bom.id,
                                                ).length === 0 ? (
                                                    <Empty>
                                                        جزء یا ماده‌ای در این
                                                        نسخه ثبت نشده است.
                                                    </Empty>
                                                ) : (
                                                    props.bomItems
                                                        .filter(
                                                            (item) =>
                                                                item.bom_id ===
                                                                bom.id,
                                                        )
                                                        .map((item) => (
                                                            <div
                                                                key={item.id}
                                                                className="space-y-2 rounded-lg bg-muted/30 p-3"
                                                            >
                                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                                    <div>
                                                                        <p className="text-sm font-medium">
                                                                            {item.line_number.toLocaleString(
                                                                                'fa-IR',
                                                                            )}
                                                                            .{' '}
                                                                            {
                                                                                item.component_name
                                                                            }{' '}
                                                                            <span className="text-xs text-muted-foreground">
                                                                                {
                                                                                    item.component_sku
                                                                                }
                                                                            </span>
                                                                        </p>
                                                                        <p className="text-xs text-muted-foreground">
                                                                            مقدار{' '}
                                                                            {
                                                                                item.quantity
                                                                            }{' '}
                                                                            {item.component_unit ??
                                                                                ''}{' '}
                                                                            ·
                                                                            ضایعات{' '}
                                                                            {
                                                                                item.scrap_percent
                                                                            }
                                                                            % ·{' '}
                                                                            {item.supply_mode ===
                                                                            'stock'
                                                                                ? 'مصرف از انبار'
                                                                                : item.supply_mode ===
                                                                                    'manufacture'
                                                                                  ? 'تأمین نیمه‌ساخته'
                                                                                  : 'بازکردن چندسطحی'}
                                                                        </p>
                                                                    </div>
                                                                    <div className="flex flex-wrap gap-1">
                                                                        {props.bomAlternatives
                                                                            .filter(
                                                                                (
                                                                                    alternative,
                                                                                ) =>
                                                                                    alternative.bom_item_id ===
                                                                                    item.id,
                                                                            )
                                                                            .map(
                                                                                (
                                                                                    alternative,
                                                                                ) => (
                                                                                    <Badge
                                                                                        key={
                                                                                            alternative.id
                                                                                        }
                                                                                        variant="outline"
                                                                                    >
                                                                                        {
                                                                                            alternative.product_name
                                                                                        }{' '}
                                                                                        ·
                                                                                        ×
                                                                                        {
                                                                                            alternative.quantity_factor
                                                                                        }
                                                                                    </Badge>
                                                                                ),
                                                                            )}
                                                                    </div>
                                                                </div>
                                                                {props.canManage &&
                                                                    props.canManageAllBranches &&
                                                                    bom.status ===
                                                                        'draft' && (
                                                                        <form
                                                                            onSubmit={(
                                                                                event,
                                                                            ) =>
                                                                                submitAlternative(
                                                                                    event,
                                                                                    item.id,
                                                                                )
                                                                            }
                                                                            className="grid gap-2 sm:grid-cols-[1.4fr_0.7fr_1.2fr_auto]"
                                                                        >
                                                                            <select
                                                                                name="product_id"
                                                                                required
                                                                                defaultValue=""
                                                                                className="h-11 min-w-0 rounded-md border border-input bg-background px-3 text-sm"
                                                                            >
                                                                                <option value="">
                                                                                    کالای
                                                                                    جایگزین
                                                                                </option>
                                                                                {props.products
                                                                                    .filter(
                                                                                        (
                                                                                            product,
                                                                                        ) =>
                                                                                            product.id !==
                                                                                                item.product_id &&
                                                                                            product.unit_id ===
                                                                                                item.unit_id,
                                                                                    )
                                                                                    .map(
                                                                                        (
                                                                                            product,
                                                                                        ) => (
                                                                                            <option
                                                                                                key={
                                                                                                    product.id
                                                                                                }
                                                                                                value={
                                                                                                    product.id
                                                                                                }
                                                                                            >
                                                                                                {
                                                                                                    product.name
                                                                                                }{' '}
                                                                                                ·{' '}
                                                                                                {
                                                                                                    product.sku
                                                                                                }
                                                                                            </option>
                                                                                        ),
                                                                                    )}
                                                                            </select>
                                                                            <Input
                                                                                name="quantity_factor"
                                                                                type="number"
                                                                                min="0.0001"
                                                                                step="0.0001"
                                                                                defaultValue="1"
                                                                                required
                                                                                aria-label="ضریب مقدار جایگزین"
                                                                            />
                                                                            <Input
                                                                                name="notes"
                                                                                placeholder="توضیح (اختیاری)"
                                                                                aria-label="توضیح جایگزین"
                                                                            />
                                                                            <Button
                                                                                size="sm"
                                                                                type="submit"
                                                                            >
                                                                                افزودن
                                                                                جایگزین
                                                                            </Button>
                                                                            <div className="sm:col-span-4">
                                                                                <InputError
                                                                                    message={
                                                                                        alternativeErrors[
                                                                                            item
                                                                                                .id
                                                                                        ]
                                                                                            ?.product_id ||
                                                                                        alternativeErrors[
                                                                                            item
                                                                                                .id
                                                                                        ]
                                                                                            ?.quantity_factor ||
                                                                                        alternativeErrors[
                                                                                            item
                                                                                                .id
                                                                                        ]
                                                                                            ?.notes ||
                                                                                        alternativeErrors[
                                                                                            item
                                                                                                .id
                                                                                        ]
                                                                                            ?.bom_item_id ||
                                                                                        alternativeErrors[
                                                                                            item
                                                                                                .id
                                                                                        ]
                                                                                            ?.bom ||
                                                                                        alternativeErrors[
                                                                                            item
                                                                                                .id
                                                                                        ]
                                                                                            ?.idempotency_key
                                                                                    }
                                                                                />
                                                                            </div>
                                                                        </form>
                                                                    )}
                                                            </div>
                                                        ))
                                                )}
                                            </div>
                                        </div>
                                    ))
                                )}
                            </CardContent>
                        </Card>
                    </section>
                )}

                {activeTab === 'centers' && (
                    <section className="space-y-5">
                        {props.canManage && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>ایجاد خط تولید</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={submitCenter}
                                        className="grid gap-4 sm:grid-cols-2 lg:grid-cols-6"
                                    >
                                        <Field
                                            label="عنوان خط"
                                            value={centerForm.data.name}
                                            onChange={(v) =>
                                                centerForm.setData('name', v)
                                            }
                                            required
                                        />
                                        <SelectField
                                            label={
                                                props.canManageAllBranches
                                                    ? 'شعبه (خالی = سطح کل فضای کاری)'
                                                    : 'شعبه'
                                            }
                                            value={centerForm.data.branch_id}
                                            onChange={(value) =>
                                                centerForm.setData(
                                                    'branch_id',
                                                    value,
                                                )
                                            }
                                            required={
                                                !props.canManageAllBranches
                                            }
                                            options={props.branches.map(
                                                (branch) => ({
                                                    value: String(branch.id),
                                                    label:
                                                        branch.name +
                                                        ' · ' +
                                                        branch.code,
                                                }),
                                            )}
                                        />
                                        <Field
                                            label="دقیقه هر شیفت"
                                            type="number"
                                            min="1"
                                            max="1440"
                                            value={
                                                centerForm.data
                                                    .minutes_per_shift
                                            }
                                            onChange={(v) =>
                                                centerForm.setData(
                                                    'minutes_per_shift',
                                                    v,
                                                )
                                            }
                                            required
                                        />
                                        <Field
                                            label="تعداد شیفت روزانه"
                                            type="number"
                                            min="1"
                                            max="4"
                                            value={
                                                centerForm.data.shifts_per_day
                                            }
                                            onChange={(v) =>
                                                centerForm.setData(
                                                    'shifts_per_day',
                                                    v,
                                                )
                                            }
                                            required
                                        />
                                        <div className="flex items-end">
                                            <Button
                                                disabled={centerForm.processing}
                                            >
                                                {centerForm.processing
                                                    ? 'در حال ثبت…'
                                                    : 'ثبت خط تولید'}
                                            </Button>
                                        </div>
                                        <InputError
                                            message={
                                                centerForm.errors.name ||
                                                centerForm.errors.branch_id ||
                                                centerForm.errors
                                                    .minutes_per_shift ||
                                                centerForm.errors
                                                    .shifts_per_day ||
                                                centerForm.errors
                                                    .idempotency_key
                                            }
                                        />
                                    </form>
                                </CardContent>
                            </Card>
                        )}
                        <Card>
                            <CardHeader>
                                <CardTitle>خطوط تولید و ایستگاه‌ها</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {props.workCenters.length === 0 ? (
                                    <Empty>خط تولیدی تعریف نشده است.</Empty>
                                ) : (
                                    props.workCenters.map((center) => (
                                        <div
                                            key={center.id}
                                            className="space-y-3 rounded-xl border p-4"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div>
                                                    <p className="font-semibold">
                                                        {center.name}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        کد {center.code}
                                                    </p>
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        ظرفیت متوسط روز کاری{' '}
                                                        {(
                                                            center.daily_capacity_minutes /
                                                            60
                                                        ).toLocaleString(
                                                            'fa-IR',
                                                            {
                                                                maximumFractionDigits: 1,
                                                            },
                                                        )}{' '}
                                                        ساعت · بار برنامه‌ریزی‌شده{' '}
                                                        {(
                                                            Number(
                                                                center.planned_backlog_minutes,
                                                            ) / 60
                                                        ).toLocaleString(
                                                            'fa-IR',
                                                            {
                                                                maximumFractionDigits: 1,
                                                            },
                                                        )}{' '}
                                                        ساعت · برآورد بار به روز
                                                        کاری{' '}
                                                        {center.estimated_capacity_days?.toLocaleString(
                                                            'fa-IR',
                                                        ) ?? '—'}{' '}
                                                        روز
                                                    </p>
                                                </div>
                                                <Badge
                                                    variant={
                                                        center.calendar_configured_at
                                                            ? 'default'
                                                            : 'destructive'
                                                    }
                                                >
                                                    {center.calendar_configured_at
                                                        ? 'تقویم تأیید شده'
                                                        : 'تقویم نیازمند تأیید'}
                                                </Badge>
                                                <Badge variant="outline">
                                                    {props.workStations
                                                        .filter(
                                                            (station) =>
                                                                station.work_center_id ===
                                                                center.id,
                                                        )
                                                        .length.toLocaleString(
                                                            'fa-IR',
                                                        )}{' '}
                                                    ایستگاه
                                                </Badge>
                                            </div>
                                            <details className="rounded-lg border p-3">
                                                <summary className="cursor-pointer text-sm font-medium">
                                                    پیش‌بینی ظرفیت ۱۴ روز آینده
                                                </summary>
                                                <div className="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                                                    {center.capacity_forecast.map(
                                                        (day) => (
                                                            <div
                                                                key={day.date}
                                                                className="min-w-0 rounded-md bg-muted/30 p-2"
                                                            >
                                                                <div className="flex items-center justify-between gap-1">
                                                                    <span className="text-xs font-medium">
                                                                        {
                                                                            weekdayLabels[
                                                                                day
                                                                                    .weekday
                                                                            ]
                                                                        }
                                                                    </span>
                                                                    <span className="text-[11px] text-muted-foreground tabular-nums">
                                                                        {day.date.slice(
                                                                            5,
                                                                        )}
                                                                    </span>
                                                                </div>
                                                                <Badge
                                                                    className="mt-2"
                                                                    variant={
                                                                        day.is_over_capacity
                                                                            ? 'destructive'
                                                                            : !day.is_working_day
                                                                              ? 'outline'
                                                                              : day.utilization_percent >=
                                                                                  80
                                                                                ? 'secondary'
                                                                                : 'default'
                                                                    }
                                                                >
                                                                    {day.is_over_capacity
                                                                        ? 'بیش‌ازظرفیت'
                                                                        : !day.is_working_day
                                                                          ? 'تعطیل'
                                                                          : day.utilization_percent >=
                                                                              80
                                                                            ? 'ظرفیت فشرده'
                                                                            : 'ظرفیت آزاد'}
                                                                </Badge>
                                                                <p className="mt-2 text-[11px] text-muted-foreground tabular-nums">
                                                                    مصرف{' '}
                                                                    {Number(
                                                                        day.used_minutes,
                                                                    ).toLocaleString(
                                                                        'fa-IR',
                                                                    )}{' '}
                                                                    از{' '}
                                                                    {Number(
                                                                        day.capacity_minutes,
                                                                    ).toLocaleString(
                                                                        'fa-IR',
                                                                    )}{' '}
                                                                    دقیقه
                                                                </p>
                                                                <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-muted">
                                                                    <div
                                                                        className={
                                                                            day.is_over_capacity
                                                                                ? 'h-full rounded-full bg-destructive'
                                                                                : 'h-full rounded-full bg-primary'
                                                                        }
                                                                        style={{
                                                                            width:
                                                                                Math.min(
                                                                                    100,
                                                                                    day.utilization_percent,
                                                                                ) +
                                                                                '%',
                                                                        }}
                                                                    />
                                                                </div>
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            </details>
                                            {props.canManage && (
                                                <div className="space-y-4 rounded-lg bg-muted/30 p-3">
                                                    <form
                                                        onSubmit={(event) =>
                                                            saveWeeklyCalendar(
                                                                event,
                                                                center.id,
                                                            )
                                                        }
                                                        className="space-y-3"
                                                    >
                                                        <h4 className="text-sm font-semibold">
                                                            الگوی روزهای کاری و
                                                            ظرفیت هفتگی
                                                        </h4>
                                                        {!center.calendar_configured_at && (
                                                            <p
                                                                role="status"
                                                                className="text-xs text-amber-700 dark:text-amber-300"
                                                            >
                                                                مقادیر اولیه فقط
                                                                پیش‌فرض هستند؛ با
                                                                ذخیره صریح این
                                                                تقویم، مرکز برای
                                                                زمان‌بندی سفارش‌ها
                                                                فعال می‌شود.
                                                            </p>
                                                        )}
                                                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                                            {calendarFor(
                                                                center.id,
                                                            ).map((day) => (
                                                                <div
                                                                    key={
                                                                        day.weekday
                                                                    }
                                                                    className="rounded-md border bg-background p-2"
                                                                >
                                                                    <label className="flex items-center gap-2 text-sm font-medium">
                                                                        <input
                                                                            type="checkbox"
                                                                            checked={
                                                                                day.is_working_day
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                changeCalendarDay(
                                                                                    center.id,
                                                                                    day.weekday,
                                                                                    {
                                                                                        is_working_day:
                                                                                            event
                                                                                                .target
                                                                                                .checked,
                                                                                        capacity_minutes:
                                                                                            event
                                                                                                .target
                                                                                                .checked
                                                                                                ? Math.min(
                                                                                                      1440,
                                                                                                      Math.max(
                                                                                                          day.capacity_minutes,
                                                                                                          center.minutes_per_shift *
                                                                                                              center.shifts_per_day,
                                                                                                      ),
                                                                                                  )
                                                                                                : 0,
                                                                                        shift_windows:
                                                                                            event
                                                                                                .target
                                                                                                .checked
                                                                                                ? day
                                                                                                      .shift_windows
                                                                                                      .length >
                                                                                                  0
                                                                                                    ? day.shift_windows
                                                                                                    : [
                                                                                                          {
                                                                                                              start_time:
                                                                                                                  '00:00',
                                                                                                              end_time:
                                                                                                                  '24:00',
                                                                                                          },
                                                                                                      ]
                                                                                                : [],
                                                                                    },
                                                                                )
                                                                            }
                                                                        />
                                                                        {
                                                                            weekdayLabels[
                                                                                day
                                                                                    .weekday
                                                                            ]
                                                                        }
                                                                    </label>
                                                                    <label className="mt-2 grid gap-1 text-xs text-muted-foreground">
                                                                        ظرفیت
                                                                        روزانه
                                                                        (دقیقه)
                                                                        <Input
                                                                            type="number"
                                                                            min="0"
                                                                            max="1440"
                                                                            disabled={
                                                                                !day.is_working_day
                                                                            }
                                                                            value={String(
                                                                                day.capacity_minutes,
                                                                            )}
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                changeCalendarDay(
                                                                                    center.id,
                                                                                    day.weekday,
                                                                                    {
                                                                                        capacity_minutes:
                                                                                            Number(
                                                                                                event
                                                                                                    .target
                                                                                                    .value,
                                                                                            ),
                                                                                    },
                                                                                )
                                                                            }
                                                                        />
                                                                    </label>
                                                                    <div className="mt-3 space-y-2 border-t pt-2">
                                                                        <p className="text-xs font-medium text-muted-foreground">
                                                                            بازه‌های
                                                                            زمانی
                                                                            شیفت
                                                                        </p>
                                                                        {day.shift_windows.map(
                                                                            (
                                                                                window,
                                                                                windowIndex,
                                                                            ) => (
                                                                                <div
                                                                                    key={
                                                                                        windowIndex
                                                                                    }
                                                                                    className="grid grid-cols-[1fr_1fr_auto] items-end gap-1"
                                                                                >
                                                                                    <label className="grid gap-1 text-[11px] text-muted-foreground">
                                                                                        شروع
                                                                                        <PersianDateInput
                                                                                            type="time"
                                                                                            disabled={
                                                                                                !day.is_working_day
                                                                                            }
                                                                                            value={
                                                                                                window.start_time
                                                                                            }
                                                                                            onChange={(
                                                                                                event,
                                                                                            ) =>
                                                                                                changeCalendarDay(
                                                                                                    center.id,
                                                                                                    day.weekday,
                                                                                                    {
                                                                                                        shift_windows:
                                                                                                            day.shift_windows.map(
                                                                                                                (
                                                                                                                    item,
                                                                                                                    index,
                                                                                                                ) =>
                                                                                                                    index ===
                                                                                                                    windowIndex
                                                                                                                        ? {
                                                                                                                              ...item,
                                                                                                                              start_time:
                                                                                                                                  event
                                                                                                                                      .target
                                                                                                                                      .value,
                                                                                                                          }
                                                                                                                        : item,
                                                                                                            ),
                                                                                                    },
                                                                                                )
                                                                                            }
                                                                                        />
                                                                                    </label>
                                                                                    <label className="grid gap-1 text-[11px] text-muted-foreground">
                                                                                        پایان
                                                                                        <Input
                                                                                            type="text"
                                                                                            disabled={
                                                                                                !day.is_working_day
                                                                                            }
                                                                                            placeholder="مثلاً 16:00 یا 24:00"
                                                                                            value={
                                                                                                window.end_time
                                                                                            }
                                                                                            onChange={(
                                                                                                event,
                                                                                            ) =>
                                                                                                changeCalendarDay(
                                                                                                    center.id,
                                                                                                    day.weekday,
                                                                                                    {
                                                                                                        shift_windows:
                                                                                                            day.shift_windows.map(
                                                                                                                (
                                                                                                                    item,
                                                                                                                    index,
                                                                                                                ) =>
                                                                                                                    index ===
                                                                                                                    windowIndex
                                                                                                                        ? {
                                                                                                                              ...item,
                                                                                                                              end_time:
                                                                                                                                  event
                                                                                                                                      .target
                                                                                                                                      .value,
                                                                                                                          }
                                                                                                                        : item,
                                                                                                            ),
                                                                                                    },
                                                                                                )
                                                                                            }
                                                                                        />
                                                                                    </label>
                                                                                    <button
                                                                                        type="button"
                                                                                        disabled={
                                                                                            !day.is_working_day ||
                                                                                            day
                                                                                                .shift_windows
                                                                                                .length <
                                                                                                2
                                                                                        }
                                                                                        className="rounded-md px-2 py-2 text-xs text-destructive disabled:opacity-40"
                                                                                        onClick={() =>
                                                                                            changeCalendarDay(
                                                                                                center.id,
                                                                                                day.weekday,
                                                                                                {
                                                                                                    shift_windows:
                                                                                                        day.shift_windows.filter(
                                                                                                            (
                                                                                                                _,
                                                                                                                index,
                                                                                                            ) =>
                                                                                                                index !==
                                                                                                                windowIndex,
                                                                                                        ),
                                                                                                },
                                                                                            )
                                                                                        }
                                                                                    >
                                                                                        حذف
                                                                                    </button>
                                                                                </div>
                                                                            ),
                                                                        )}
                                                                        <button
                                                                            type="button"
                                                                            disabled={
                                                                                !day.is_working_day ||
                                                                                day
                                                                                    .shift_windows
                                                                                    .length >=
                                                                                    4 ||
                                                                                day
                                                                                    .shift_windows[
                                                                                    day
                                                                                        .shift_windows
                                                                                        .length -
                                                                                        1
                                                                                ]
                                                                                    ?.end_time ===
                                                                                    '24:00' ||
                                                                                day
                                                                                    .shift_windows[
                                                                                    day
                                                                                        .shift_windows
                                                                                        .length -
                                                                                        1
                                                                                ]
                                                                                    ?.end_time ===
                                                                                    '23:59'
                                                                            }
                                                                            className="text-xs font-medium text-primary underline-offset-4 hover:underline disabled:opacity-40"
                                                                            onClick={() => {
                                                                                const lastWindow =
                                                                                    day
                                                                                        .shift_windows[
                                                                                        day
                                                                                            .shift_windows
                                                                                            .length -
                                                                                            1
                                                                                    ];
                                                                                if (
                                                                                    !lastWindow
                                                                                )
                                                                                    return;
                                                                                changeCalendarDay(
                                                                                    center.id,
                                                                                    day.weekday,
                                                                                    {
                                                                                        shift_windows:
                                                                                            [
                                                                                                ...day.shift_windows,
                                                                                                {
                                                                                                    start_time:
                                                                                                        lastWindow.end_time,
                                                                                                    end_time:
                                                                                                        '23:59',
                                                                                                },
                                                                                            ],
                                                                                    },
                                                                                );
                                                                            }}
                                                                        >
                                                                            افزودن
                                                                            شیفت
                                                                        </button>
                                                                        <p className="text-[11px] text-muted-foreground">
                                                                            برای
                                                                            تعریف
                                                                            چند
                                                                            شیفت،
                                                                            پایان
                                                                            بازه
                                                                            قبلی
                                                                            را
                                                                            کوتاه
                                                                            کنید؛
                                                                            بازه‌ها
                                                                            نباید
                                                                            هم‌پوشانی
                                                                            داشته
                                                                            باشند.
                                                                        </p>
                                                                    </div>
                                                                </div>
                                                            ))}
                                                        </div>
                                                        <Button
                                                            type="submit"
                                                            size="sm"
                                                        >
                                                            ذخیره الگوی هفتگی
                                                        </Button>
                                                    </form>
                                                    <form
                                                        onSubmit={(event) =>
                                                            saveDateOverride(
                                                                event,
                                                                center.id,
                                                            )
                                                        }
                                                        className="grid gap-3 border-t pt-3 sm:grid-cols-2 lg:grid-cols-4"
                                                    >
                                                        <Field
                                                            label="تاریخ استثنا"
                                                            type="date"
                                                            value={
                                                                overrideFor(
                                                                    center.id,
                                                                ).calendar_date
                                                            }
                                                            onChange={(v) => {
                                                                const existing =
                                                                    props.workCenterDateOverrides.find(
                                                                        (
                                                                            item,
                                                                        ) =>
                                                                            item.work_center_id ===
                                                                                center.id &&
                                                                            item.calendar_date ===
                                                                                v,
                                                                    );
                                                                setOverrideDrafts(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [center.id]:
                                                                            existing
                                                                                ? {
                                                                                      calendar_date:
                                                                                          v,
                                                                                      is_working_day:
                                                                                          existing.is_working_day,
                                                                                      capacity_minutes:
                                                                                          existing.capacity_minutes,
                                                                                      shift_windows:
                                                                                          existing.shift_windows,
                                                                                      note:
                                                                                          existing.note ??
                                                                                          '',
                                                                                  }
                                                                                : {
                                                                                      calendar_date:
                                                                                          v,
                                                                                      is_working_day: false,
                                                                                      capacity_minutes: 0,
                                                                                      shift_windows:
                                                                                          null,
                                                                                      note: '',
                                                                                  },
                                                                    }),
                                                                );
                                                            }}
                                                            required
                                                        />
                                                        <label className="flex items-center gap-2 text-sm">
                                                            <input
                                                                type="checkbox"
                                                                checked={
                                                                    overrideFor(
                                                                        center.id,
                                                                    )
                                                                        .is_working_day
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setOverrideDrafts(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [center.id]:
                                                                                {
                                                                                    ...overrideFor(
                                                                                        center.id,
                                                                                    ),
                                                                                    is_working_day:
                                                                                        event
                                                                                            .target
                                                                                            .checked,
                                                                                    capacity_minutes:
                                                                                        event
                                                                                            .target
                                                                                            .checked
                                                                                            ? Math.min(
                                                                                                  1440,
                                                                                                  Math.max(
                                                                                                      1,
                                                                                                      center.minutes_per_shift *
                                                                                                          center.shifts_per_day,
                                                                                                  ),
                                                                                              )
                                                                                            : 0,
                                                                                    shift_windows:
                                                                                        event
                                                                                            .target
                                                                                            .checked
                                                                                            ? overrideFor(
                                                                                                  center.id,
                                                                                              )
                                                                                                  .shift_windows
                                                                                            : null,
                                                                                },
                                                                        }),
                                                                    )
                                                                }
                                                            />
                                                            این روز کاری است
                                                        </label>
                                                        <Field
                                                            label="ظرفیت روز (دقیقه)"
                                                            type="number"
                                                            min="0"
                                                            max="1440"
                                                            disabled={
                                                                !overrideFor(
                                                                    center.id,
                                                                ).is_working_day
                                                            }
                                                            value={String(
                                                                overrideFor(
                                                                    center.id,
                                                                )
                                                                    .capacity_minutes,
                                                            )}
                                                            onChange={(v) =>
                                                                setOverrideDrafts(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [center.id]:
                                                                            {
                                                                                ...overrideFor(
                                                                                    center.id,
                                                                                ),
                                                                                capacity_minutes:
                                                                                    Number(
                                                                                        v,
                                                                                    ),
                                                                            },
                                                                    }),
                                                                )
                                                            }
                                                        />
                                                        <div className="space-y-2 rounded-md border p-3 sm:col-span-2 lg:col-span-4">
                                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                                <label className="flex items-center gap-2 text-sm font-medium">
                                                                    <input
                                                                        type="checkbox"
                                                                        checked={
                                                                            overrideFor(
                                                                                center.id,
                                                                            )
                                                                                .shift_windows !==
                                                                            null
                                                                        }
                                                                        disabled={
                                                                            !overrideFor(
                                                                                center.id,
                                                                            )
                                                                                .is_working_day
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setOverrideDrafts(
                                                                                (
                                                                                    current,
                                                                                ) => ({
                                                                                    ...current,
                                                                                    [center.id]:
                                                                                        {
                                                                                            ...overrideFor(
                                                                                                center.id,
                                                                                            ),
                                                                                            shift_windows:
                                                                                                event
                                                                                                    .target
                                                                                                    .checked
                                                                                                    ? overrideFor(
                                                                                                          center.id,
                                                                                                      )
                                                                                                          .shift_windows
                                                                                                          ?.length
                                                                                                        ? overrideFor(
                                                                                                              center.id,
                                                                                                          )
                                                                                                              .shift_windows
                                                                                                        : [
                                                                                                              {
                                                                                                                  start_time:
                                                                                                                      '00:00',
                                                                                                                  end_time:
                                                                                                                      '24:00',
                                                                                                              },
                                                                                                          ]
                                                                                                    : null,
                                                                                        },
                                                                                }),
                                                                            )
                                                                        }
                                                                    />
                                                                    ساعات
                                                                    اختصاصی برای
                                                                    این تاریخ
                                                                </label>
                                                                <button
                                                                    type="button"
                                                                    className="text-xs text-muted-foreground underline-offset-4 hover:underline"
                                                                    onClick={() =>
                                                                        setOverrideDrafts(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [center.id]:
                                                                                    {
                                                                                        ...overrideFor(
                                                                                            center.id,
                                                                                        ),
                                                                                        shift_windows:
                                                                                            null,
                                                                                    },
                                                                            }),
                                                                        )
                                                                    }
                                                                >
                                                                    استفاده از
                                                                    الگوی هفتگی
                                                                </button>
                                                            </div>
                                                            {overrideFor(
                                                                center.id,
                                                            ).shift_windows !==
                                                                null && (
                                                                <div className="space-y-2">
                                                                    {overrideFor(
                                                                        center.id,
                                                                    ).shift_windows?.map(
                                                                        (
                                                                            window,
                                                                            windowIndex,
                                                                        ) => (
                                                                            <div
                                                                                key={
                                                                                    windowIndex
                                                                                }
                                                                                className="grid grid-cols-[1fr_1fr_auto] items-end gap-2"
                                                                            >
                                                                                <label className="grid gap-1 text-[11px] text-muted-foreground">
                                                                                    شروع
                                                                                    شیفت
                                                                                    <PersianDateInput
                                                                                        type="time"
                                                                                        disabled={
                                                                                            !overrideFor(
                                                                                                center.id,
                                                                                            )
                                                                                                .is_working_day
                                                                                        }
                                                                                        value={
                                                                                            window.start_time
                                                                                        }
                                                                                        onChange={(
                                                                                            event,
                                                                                        ) =>
                                                                                            setOverrideDrafts(
                                                                                                (
                                                                                                    current,
                                                                                                ) => ({
                                                                                                    ...current,
                                                                                                    [center.id]:
                                                                                                        {
                                                                                                            ...overrideFor(
                                                                                                                center.id,
                                                                                                            ),
                                                                                                            shift_windows:
                                                                                                                overrideFor(
                                                                                                                    center.id,
                                                                                                                ).shift_windows?.map(
                                                                                                                    (
                                                                                                                        item,
                                                                                                                        index,
                                                                                                                    ) =>
                                                                                                                        index ===
                                                                                                                        windowIndex
                                                                                                                            ? {
                                                                                                                                  ...item,
                                                                                                                                  start_time:
                                                                                                                                      event
                                                                                                                                          .target
                                                                                                                                          .value,
                                                                                                                              }
                                                                                                                            : item,
                                                                                                                ) ??
                                                                                                                null,
                                                                                                        },
                                                                                                }),
                                                                                            )
                                                                                        }
                                                                                    />
                                                                                </label>
                                                                                <label className="grid gap-1 text-[11px] text-muted-foreground">
                                                                                    پایان
                                                                                    شیفت
                                                                                    <Input
                                                                                        type="text"
                                                                                        disabled={
                                                                                            !overrideFor(
                                                                                                center.id,
                                                                                            )
                                                                                                .is_working_day
                                                                                        }
                                                                                        placeholder="مثلاً 16:00 یا 24:00"
                                                                                        value={
                                                                                            window.end_time
                                                                                        }
                                                                                        onChange={(
                                                                                            event,
                                                                                        ) =>
                                                                                            setOverrideDrafts(
                                                                                                (
                                                                                                    current,
                                                                                                ) => ({
                                                                                                    ...current,
                                                                                                    [center.id]:
                                                                                                        {
                                                                                                            ...overrideFor(
                                                                                                                center.id,
                                                                                                            ),
                                                                                                            shift_windows:
                                                                                                                overrideFor(
                                                                                                                    center.id,
                                                                                                                ).shift_windows?.map(
                                                                                                                    (
                                                                                                                        item,
                                                                                                                        index,
                                                                                                                    ) =>
                                                                                                                        index ===
                                                                                                                        windowIndex
                                                                                                                            ? {
                                                                                                                                  ...item,
                                                                                                                                  end_time:
                                                                                                                                      event
                                                                                                                                          .target
                                                                                                                                          .value,
                                                                                                                              }
                                                                                                                            : item,
                                                                                                                ) ??
                                                                                                                null,
                                                                                                        },
                                                                                                }),
                                                                                            )
                                                                                        }
                                                                                    />
                                                                                </label>
                                                                                <button
                                                                                    type="button"
                                                                                    disabled={
                                                                                        (overrideFor(
                                                                                            center.id,
                                                                                        )
                                                                                            .shift_windows
                                                                                            ?.length ??
                                                                                            0) <
                                                                                        2
                                                                                    }
                                                                                    className="rounded-md px-2 py-2 text-xs text-destructive disabled:opacity-40"
                                                                                    onClick={() =>
                                                                                        setOverrideDrafts(
                                                                                            (
                                                                                                current,
                                                                                            ) => ({
                                                                                                ...current,
                                                                                                [center.id]:
                                                                                                    {
                                                                                                        ...overrideFor(
                                                                                                            center.id,
                                                                                                        ),
                                                                                                        shift_windows:
                                                                                                            overrideFor(
                                                                                                                center.id,
                                                                                                            ).shift_windows?.filter(
                                                                                                                (
                                                                                                                    _,
                                                                                                                    index,
                                                                                                                ) =>
                                                                                                                    index !==
                                                                                                                    windowIndex,
                                                                                                            ) ??
                                                                                                            null,
                                                                                                    },
                                                                                            }),
                                                                                        )
                                                                                    }
                                                                                >
                                                                                    حذف
                                                                                </button>
                                                                            </div>
                                                                        ),
                                                                    )}
                                                                    <button
                                                                        type="button"
                                                                        disabled={
                                                                            (overrideFor(
                                                                                center.id,
                                                                            )
                                                                                .shift_windows
                                                                                ?.length ??
                                                                                0) >=
                                                                                4 ||
                                                                            [
                                                                                '24:00',
                                                                                '23:59',
                                                                            ].includes(
                                                                                overrideFor(
                                                                                    center.id,
                                                                                )
                                                                                    .shift_windows?.[
                                                                                    overrideFor(
                                                                                        center.id,
                                                                                    )
                                                                                        .shift_windows!
                                                                                        .length -
                                                                                        1
                                                                                ]
                                                                                    ?.end_time ??
                                                                                    '',
                                                                            )
                                                                        }
                                                                        className="text-xs font-medium text-primary underline-offset-4 hover:underline disabled:opacity-40"
                                                                        onClick={() => {
                                                                            const windows =
                                                                                overrideFor(
                                                                                    center.id,
                                                                                )
                                                                                    .shift_windows ??
                                                                                [];
                                                                            const last =
                                                                                windows[
                                                                                    windows.length -
                                                                                        1
                                                                                ];
                                                                            if (
                                                                                !last
                                                                            )
                                                                                return;
                                                                            setOverrideDrafts(
                                                                                (
                                                                                    current,
                                                                                ) => ({
                                                                                    ...current,
                                                                                    [center.id]:
                                                                                        {
                                                                                            ...overrideFor(
                                                                                                center.id,
                                                                                            ),
                                                                                            shift_windows:
                                                                                                [
                                                                                                    ...windows,
                                                                                                    {
                                                                                                        start_time:
                                                                                                            last.end_time,
                                                                                                        end_time:
                                                                                                            '23:59',
                                                                                                    },
                                                                                                ],
                                                                                        },
                                                                                }),
                                                                            );
                                                                        }}
                                                                    >
                                                                        افزودن
                                                                        بازه
                                                                        شیفت
                                                                    </button>
                                                                </div>
                                                            )}
                                                        </div>
                                                        <Field
                                                            label="دلیل استثنا"
                                                            value={
                                                                overrideFor(
                                                                    center.id,
                                                                ).note
                                                            }
                                                            onChange={(v) =>
                                                                setOverrideDrafts(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [center.id]:
                                                                            {
                                                                                ...overrideFor(
                                                                                    center.id,
                                                                                ),
                                                                                note: v,
                                                                            },
                                                                    }),
                                                                )
                                                            }
                                                        />
                                                        <div className="sm:col-span-2 lg:col-span-4">
                                                            <Button
                                                                type="submit"
                                                                size="sm"
                                                            >
                                                                ثبت استثنای
                                                                تاریخ
                                                            </Button>
                                                        </div>
                                                    </form>
                                                    {props.workCenterDateOverrides.filter(
                                                        (item) =>
                                                            item.work_center_id ===
                                                            center.id,
                                                    ).length > 0 && (
                                                        <div className="space-y-1 border-t pt-3 text-xs">
                                                            <p className="font-semibold">
                                                                استثناهای ۳۰ روز
                                                                آینده
                                                            </p>
                                                            {props.workCenterDateOverrides
                                                                .filter(
                                                                    (item) =>
                                                                        item.work_center_id ===
                                                                        center.id,
                                                                )
                                                                .map((item) => (
                                                                    <div
                                                                        key={
                                                                            item.id
                                                                        }
                                                                        className="flex flex-wrap items-center justify-between gap-2"
                                                                    >
                                                                        <p className="text-muted-foreground">
                                                                            {formatPersianDate(
                                                                                item.calendar_date,
                                                                            )}{' '}
                                                                            ·{' '}
                                                                            {item.is_working_day
                                                                                ? item.capacity_minutes.toLocaleString(
                                                                                      'fa-IR',
                                                                                  ) +
                                                                                  ' دقیقه ظرفیت'
                                                                                : 'تعطیل'}
                                                                            {item.note
                                                                                ? ' · ' +
                                                                                  item.note
                                                                                : ''}
                                                                        </p>
                                                                        <Button
                                                                            type="button"
                                                                            size="sm"
                                                                            variant="ghost"
                                                                            onClick={() =>
                                                                                clearDateOverride(
                                                                                    center.id,
                                                                                    item.calendar_date,
                                                                                )
                                                                            }
                                                                        >
                                                                            بازگشت
                                                                            به
                                                                            الگو
                                                                        </Button>
                                                                    </div>
                                                                ))}
                                                        </div>
                                                    )}
                                                </div>
                                            )}
                                            <ul className="flex flex-wrap gap-2">
                                                {props.workStations
                                                    .filter(
                                                        (station) =>
                                                            station.work_center_id ===
                                                            center.id,
                                                    )
                                                    .map((station) => (
                                                        <li
                                                            key={station.id}
                                                            className="rounded-md bg-muted px-3 py-1 text-xs"
                                                        >
                                                            {station.name} ·{' '}
                                                            {station.code}
                                                        </li>
                                                    ))}
                                            </ul>
                                            {props.canManage && (
                                                <form
                                                    onSubmit={(event) => {
                                                        event.preventDefault();
                                                        stationForm.post(
                                                            base +
                                                                '/work-centers/' +
                                                                center.id +
                                                                '/stations',
                                                            {
                                                                preserveScroll: true,
                                                                onSuccess:
                                                                    () => {
                                                                        stationForm.reset(
                                                                            'name',
                                                                        );
                                                                        stationForm.setData(
                                                                            'idempotency_key',
                                                                            key(
                                                                                'mfg-station',
                                                                            ),
                                                                        );
                                                                    },
                                                            },
                                                        );
                                                    }}
                                                    className="grid gap-3 sm:grid-cols-[1fr_1fr_auto]"
                                                >
                                                    <Field
                                                        label="عنوان ایستگاه جدید"
                                                        value={
                                                            selectedCenter ===
                                                            String(center.id)
                                                                ? stationForm
                                                                      .data.name
                                                                : ''
                                                        }
                                                        onChange={(v) => {
                                                            setSelectedCenter(
                                                                String(
                                                                    center.id,
                                                                ),
                                                            );
                                                            stationForm.setData(
                                                                'name',
                                                                v,
                                                            );
                                                        }}
                                                        required
                                                    />
                                                    <div className="flex items-end">
                                                        <Button
                                                            size="sm"
                                                            disabled={
                                                                stationForm.processing
                                                            }
                                                        >
                                                            افزودن ایستگاه
                                                        </Button>
                                                    </div>
                                                </form>
                                            )}
                                        </div>
                                    ))
                                )}
                            </CardContent>
                        </Card>
                    </section>
                )}
                {guideContent && (
                    <ManufacturingPrerequisiteGuideDialog
                        open={guideOpen}
                        onOpenChange={setGuideOpen}
                        title={guideContent.title}
                        description={guideContent.description}
                        steps={guideContent.steps}
                        footerNote="پس از ساخت هر مورد، به همین فضای کاری برگردید. اطلاعات و مجوزها دوباره از سرور بارگذاری می‌شوند؛ هیچ داده‌ای به‌صورت خودکار یا خارج از محدوده دسترسی شما ساخته نمی‌شود."
                    />
                )}
            </div>
        </>
    );
}
