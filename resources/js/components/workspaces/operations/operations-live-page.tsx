import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Boxes,
    Layers,
    Package,
    ReceiptText,
    ScanLine,
    ShoppingCart,
    Users,
    Wallet,
} from 'lucide-react';
import {
    useEffect,
    useMemo,
    useRef,
    useState,
    type FormEvent,
    type ReactNode,
} from 'react';

import LiveElapsedTime from '@/components/workspaces/core/LiveElapsedTime';
import UniversalScannerDialog, {
    type ScanQueueItem,
} from '@/components/workspaces/operations/universal-scanner-dialog';
import ProductBarcodeManager from '@/components/workspaces/operations/product-barcode-manager';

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
import ManufacturingPrerequisiteGuideDialog, {
    type ManufacturingGuideStep,
} from '@/components/workspaces/manufacturing/prerequisite-guide-dialog';
import InputError from '@/components/input-error';
import { MoneyInput } from '@/components/ui/money-input';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import type { SmartFormSchema } from '@/lib/smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';
import {
    compareDecimalAmounts,
    remainingDecimalAmount,
    sumDecimalAmounts,
} from '@/lib/finance';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import { hasGs1SupplementalMetadata } from '@/lib/universal-scanner-core.mjs';

type Section =
    | 'parties'
    | 'catalog'
    | 'inventory'
    | 'purchasing'
    | 'sales'
    | 'cash-register'
    | 'pos';
type PartyKind = 'customer' | 'supplier';
type OperationsGuideTarget =
    | 'product'
    | 'inventory-product'
    | 'warehouse'
    | 'stock'
    | 'transfer-warehouse'
    | 'party'
    | 'branch';
type Row = Record<string, unknown> & {
    id?: number | string;
    branch_id?: number | string | null;
};
type Props = {
    workspace: { id: number; name: string; currency: string; timezone: string };
    section: Section;
    canManage: boolean;
    canViewFinancials?: boolean;
    canManageFinancials?: boolean;
    canManageInventory?: boolean;
    inventoryManageBranchIds?: number[];
    records: Record<string, unknown>;
    errors?: Record<string, string>;
    flash?: { success?: string };
    locale?: string;
    filters?: { search?: string; status?: string | null };
};
type DraftLine = {
    product_id: string;
    unit_id?: string;
    quantity: string;
    unit_price: string;
    weight_method?: '' | 'gross_tare' | 'net';
    weight_unit?: string;
    gross_weight?: string;
    tare_weight?: string;
    net_weight?: string;
};
type StorePriceList = {
    id: number;
    branchId: number | null;
    code: string;
    name: string;
    currency: string;
    validFrom: string | null;
    validUntil: string | null;
    status: string;
    items: { productId: number; unitPrice: string }[];
};
type OperationPayload = NonNullable<Parameters<typeof router.post>[1]>;
const titles: Record<Section, string> = {
    parties: 'طرف‌های تجاری',
    catalog: 'کالا و خدمات',
    inventory: 'انبار و موجودی',
    purchasing: 'خرید و دریافت',
    sales: 'فروش و برگشت فروش',
    'cash-register': 'صندوق و شیفت',
    pos: 'فروش سریع (POS)',
};
const sectionMeta: Record<
    Section,
    { description: string; icon: ReactNode; shortLabel: string }
> = {
    parties: {
        description:
            'مشتری‌ها و تأمین‌کننده‌ها را یک‌جا نگه دارید؛ اطلاعات را سریع ثبت و بعداً به‌سادگی پیدا کنید.',
        icon: <Users aria-hidden="true" className="size-7" />,
        shortLabel: 'طرف حساب',
    },
    catalog: {
        description:
            'کالا و خدمات، دسته‌بندی‌ها و واحدهای اندازه‌گیری را مرتب و آماده استفاده در اسناد نگه دارید.',
        icon: <Package aria-hidden="true" className="size-7" />,
        shortLabel: 'کالا و خدمات',
    },
    inventory: {
        description:
            'مانده انبار، گردش کالا، انتقال و موجودی‌گیری را در یک نمای روشن مدیریت کنید.',
        icon: <Boxes aria-hidden="true" className="size-7" />,
        shortLabel: 'موجودی',
    },
    purchasing: {
        description:
            'سفارش خرید را با چند قلم کالا ثبت کنید و وضعیت دریافت و برگشت را پیگیری کنید.',
        icon: <ShoppingCart aria-hidden="true" className="size-7" />,
        shortLabel: 'خرید',
    },
    sales: {
        description:
            'فروش‌ها و برگشت‌ها را سریع ثبت کنید و اسناد هر سفارش را یک‌جا ببینید.',
        icon: <ReceiptText aria-hidden="true" className="size-7" />,
        shortLabel: 'فروش',
    },
    'cash-register': {
        description:
            'شیفت صندوق را باز کنید، دریافت و پرداخت را ثبت کنید و مانده را شفاف ببینید.',
        icon: <Wallet aria-hidden="true" className="size-7" />,
        shortLabel: 'صندوق',
    },
    pos: {
        description:
            'فروش حضوری را با انتخاب کالا، قیمت‌نامه و حساب دریافت در کمترین مرحله انجام دهید.',
        icon: <ScanLine aria-hidden="true" className="size-7" />,
        shortLabel: 'فروش سریع',
    },
};
const key = () =>
    globalThis.crypto?.randomUUID?.() ??
    `ops-${Date.now()}-${Math.random().toString(36).slice(2)}`;
const rows = (value: unknown): Row[] =>
    Array.isArray(value)
        ? (value as Row[])
        : value &&
            typeof value === 'object' &&
            'data' in value &&
            Array.isArray((value as { data: unknown }).data)
          ? (value as { data: Row[] }).data
          : [];
const scalarString = (value: unknown, fallback = ''): string =>
    typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : fallback;
const display = (value: unknown): string => {
    if (value === null || value === undefined || value === '') return '—';
    if (
        typeof value === 'string' ||
        typeof value === 'number' ||
        typeof value === 'boolean'
    )
        return String(value);
    return JSON.stringify(value) ?? '—';
};
const optionLabel = (item: Row): string => {
    const candidate = [item.name, item.product_name, item.code, item.id].find(
        (value): value is string | number =>
            typeof value === 'string' || typeof value === 'number',
    );
    return candidate === undefined ? '—' : String(candidate);
};
const toOptions = (items: Row[]) =>
    items.map((item) => ({ value: String(item.id), label: optionLabel(item) }));
const attributeMap = (value: unknown): Record<string, string> => {
    if (value && typeof value === 'object' && !Array.isArray(value)) {
        return Object.fromEntries(
            Object.entries(value).map(([name, item]): [string, string] => [
                name,
                String(item),
            ]),
        );
    }
    if (typeof value === 'string') {
        try {
            const parsed: unknown = JSON.parse(value);
            if (
                parsed &&
                typeof parsed === 'object' &&
                !Array.isArray(parsed)
            ) {
                return Object.fromEntries(
                    Object.entries(parsed).map(
                        ([name, item]): [string, string] => [
                            name,
                            String(item),
                        ],
                    ),
                );
            }
        } catch {
            return {};
        }
    }
    return {};
};
const parseAttributes = (value: string): Record<string, string> =>
    Object.fromEntries(
        value
            .split(/\r?\n/)
            .map((line): [string, string] => {
                const separator = line.indexOf('=');
                return separator > 0
                    ? [
                          line.slice(0, separator).trim(),
                          line.slice(separator + 1).trim(),
                      ]
                    : ['', ''];
            })
            .filter(([name, item]) => name !== '' && item !== ''),
    );
type StocktakeLine = {
    product_id: string;
    unit_id?: string;
    counted_quantity: string;
    note: string;
    lot_number: string;
    serial_numbers_text: string;
    expires_on: string;
    traceability?: {
        raw_value: string;
        quantity: string;
        format: string | null;
    }[];
    traceability_kind?: 'lot' | 'serial';
    traceability_summary?: string;
};

type ManualReservationLine = {
    key: number;
    product_id: string;
    quantity: string;
    lot_number: string;
    serial_numbers_text: string;
};

function Field({
    label,
    value,
    onChange,
    type = 'text',
    required = false,
    placeholder,
    min,
    max,
    step,
    readOnly = false,
    money = false,
    currency,
    id,
    error,
    onBlur,
    describedBy,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    type?: string;
    required?: boolean;
    placeholder?: string;
    min?: number;
    max?: number | string;
    step?: number | 'any';
    readOnly?: boolean;
    money?: boolean;
    currency?: string;
    id?: string;
    error?: string;
    onBlur?: () => void;
    describedBy?: string;
}) {
    const describedByIds =
        [describedBy, error && id ? `${id}-error` : undefined]
            .filter(Boolean)
            .join(' ') || undefined;
    return (
        <label
            htmlFor={id}
            className="operations-field grid min-w-0 gap-1.5 text-sm"
        >
            <span className="operations-field-label">
                {label}
                {required ? (
                    <span className="operations-required" aria-hidden="true">
                        {' '}
                        *
                    </span>
                ) : null}
            </span>
            {money ? (
                <MoneyInput
                    id={id}
                    value={value}
                    onValueChange={onChange}
                    onBlur={onBlur}
                    aria-invalid={Boolean(error)}
                    aria-describedby={describedByIds}
                    currency={currency}
                    min={min}
                    max={max}
                    required={required}
                    readOnly={readOnly}
                    placeholder={placeholder ?? `ورود ${label}`}
                />
            ) : (
                <Input
                    id={id}
                    type={type}
                    required={required}
                    min={min}
                    step={step}
                    inputMode={
                        type === 'number'
                            ? 'decimal'
                            : type === 'email'
                              ? 'email'
                              : undefined
                    }
                    dir={type === 'number' || type === 'email' ? 'ltr' : 'auto'}
                    className={
                        type === 'number' || type === 'email'
                            ? 'operations-field-input text-left tabular-nums'
                            : 'operations-field-input'
                    }
                    value={value}
                    placeholder={placeholder ?? `ورود ${label}`}
                    readOnly={readOnly}
                    aria-invalid={Boolean(error)}
                    aria-describedby={describedByIds}
                    onBlur={onBlur}
                    onChange={(event) => onChange(event.target.value)}
                />
            )}
            {id ? (
                <InputError id={`${id}-error`} role="alert" message={error} />
            ) : null}
        </label>
    );
}
function SelectField({
    label,
    value,
    onChange,
    options,
    required = false,
    disabled = false,
    onEmptyClick,
    id,
    error,
    onBlur,
    describedBy,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
    required?: boolean;
    disabled?: boolean;
    onEmptyClick?: () => void;
    id?: string;
    error?: string;
    onBlur?: () => void;
    describedBy?: string;
}) {
    const describedByIds =
        [describedBy, error && id ? `${id}-error` : undefined]
            .filter(Boolean)
            .join(' ') || undefined;
    return (
        <label
            htmlFor={id}
            className="operations-field grid min-w-0 gap-1.5 text-sm"
        >
            <span className="operations-field-label">
                {label}
                {required ? (
                    <span className="operations-required" aria-hidden="true">
                        {' '}
                        *
                    </span>
                ) : null}
            </span>
            <select
                id={id}
                required={required}
                disabled={disabled}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                onBlur={onBlur}
                aria-invalid={Boolean(error)}
                aria-describedby={describedByIds}
                onClick={() => {
                    if (!disabled && options.length === 0) onEmptyClick?.();
                }}
                onKeyDown={(event) => {
                    if (
                        !disabled &&
                        options.length === 0 &&
                        onEmptyClick &&
                        (event.key === 'Enter' || event.key === ' ')
                    ) {
                        event.preventDefault();
                        onEmptyClick();
                    }
                }}
                className="operations-field-select h-11 w-full rounded-xl border border-input bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
            >
                <option value="">
                    {options.length === 0 && onEmptyClick
                        ? 'موردی موجود نیست؛ برای راهنما کلیک کنید'
                        : 'انتخاب کنید…'}
                </option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
            {id ? (
                <InputError id={`${id}-error`} role="alert" message={error} />
            ) : null}
        </label>
    );
}
function DataTable({
    data,
    columns,
    empty,
}: {
    data: Row[];
    columns: { key: string; label: string; render?: (row: Row) => ReactNode }[];
    empty: string;
}) {
    if (!data.length)
        return (
            <div className="operations-empty-state rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                <span className="operations-empty-icon" aria-hidden="true">
                    <Layers className="size-6" />
                </span>
                <strong className="text-sm font-bold text-foreground">
                    {empty}
                </strong>
                <span className="text-xs">
                    وقتی موردی برای نمایش وجود داشته باشد، اطلاعات آن را اینجا
                    می‌بینید.
                </span>
            </div>
        );

    return (
        <div className="operations-data-table space-y-3">
            <div className="operations-table-summary">
                <span className="text-xs text-muted-foreground">
                    تعداد در این صفحه
                </span>
                <span className="operations-table-count">
                    {data.length.toLocaleString('fa-IR')} مورد
                </span>
            </div>
            <div className="operations-data-table-desktop hidden overflow-x-auto rounded-xl border md:block">
                <table className="w-full min-w-[640px] text-right text-sm">
                    <thead className="bg-muted/50">
                        <tr>
                            {columns.map((col) => (
                                <th
                                    key={col.key}
                                    scope="col"
                                    className="px-3 py-3 font-medium whitespace-nowrap text-muted-foreground"
                                >
                                    {col.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {data.map((row, i) => (
                            <tr key={String(row.id ?? i)}>
                                {columns.map((col) => (
                                    <td
                                        key={col.key}
                                        className="px-3 py-3 whitespace-nowrap"
                                    >
                                        {col.render
                                            ? col.render(row)
                                            : display(row[col.key])}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <div className="operations-data-table-mobile divide-y rounded-xl border md:hidden">
                {data.map((row, i) => (
                    <article
                        key={String(row.id ?? i)}
                        className="operations-record-card p-4"
                    >
                        <dl className="space-y-3">
                            {columns.map((col) => (
                                <div
                                    key={col.key}
                                    className="grid min-w-0 grid-cols-[6rem_minmax(0,1fr)] items-start gap-3"
                                >
                                    <dt className="text-xs leading-5 text-muted-foreground">
                                        {col.label}
                                    </dt>
                                    <dd className="min-w-0 text-sm break-words">
                                        {col.render
                                            ? col.render(row)
                                            : display(row[col.key])}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </article>
                ))}
            </div>
        </div>
    );
}
function safePageLabel(label: string): string {
    return label
        .replace(/<[^>]*>/g, '')
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/&amp;/g, '&');
}

function Pager({ value }: { value: unknown }) {
    if (
        !value ||
        typeof value !== 'object' ||
        !('links' in value) ||
        !Array.isArray((value as { links: unknown }).links)
    )
        return null;
    return (
        <nav aria-label="صفحه‌بندی" className="flex flex-wrap gap-2 pt-3">
            {(
                value as {
                    links: {
                        url: string | null;
                        label: string;
                        active: boolean;
                    }[];
                }
            ).links.map((link, i) =>
                link.url ? (
                    <Link
                        key={i}
                        href={link.url}
                        aria-current={link.active ? 'page' : undefined}
                        className={`rounded-md border px-3 py-1.5 text-xs ${link.active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'}`}
                    >
                        {safePageLabel(link.label)}
                    </Link>
                ) : (
                    <span
                        key={i}
                        className="rounded-md border px-3 py-1.5 text-xs text-muted-foreground"
                    >
                        {safePageLabel(link.label)}
                    </span>
                ),
            )}
        </nav>
    );
}
function Lines({
    value,
    onChange,
    products,
    priceMap = null,
    currency,
    units,
    unitConversions,
    conversionPurpose,
    allowAlternateUnits = true,
    onProductMissing,
    fieldError,
    validateField,
    clearFieldError,
    locale,
}: {
    value: DraftLine[];
    onChange: (next: DraftLine[]) => void;
    products: Row[];
    priceMap?: Record<number, string> | null;
    currency: string;
    units: Row[];
    unitConversions: Row[];
    conversionPurpose: string;
    allowAlternateUnits?: boolean;
    onProductMissing?: () => void;
    fieldError?: (field: string, serverKey: string) => string | undefined;
    validateField?: (field: string) => boolean;
    clearFieldError?: (field: string, serverKey: string) => void;
    locale: string;
}) {
    const lineLocale = normalizeLocale(locale);
    const usesPriceList = priceMap !== null;
    const availableProducts = usesPriceList
        ? products.filter(
              (product) => priceMap?.[Number(product.id)] !== undefined,
          )
        : products;
    const options = toOptions(availableProducts);

    const changeLine = (index: number, patch: Partial<DraftLine>) => {
        onChange(
            value.map((line, i) =>
                i === index ? { ...line, ...patch } : line,
            ),
        );
    };

    return (
        <div className="space-y-3">
            {value.map((line, index) => {
                const selectedProduct = availableProducts.find(
                    (product) => Number(product.id) === Number(line.product_id),
                );
                const productUnit = scalarString(
                    selectedProduct?.unit_ucum_code ?? selectedProduct?.unit,
                ).toLowerCase();
                const stockUnitId = scalarString(selectedProduct?.unit_id);
                const allowedUnitIds = new Set<string>(
                    stockUnitId ? [stockUnitId] : [],
                );
                if (selectedProduct && allowAlternateUnits) {
                    const dimension = scalarString(
                        selectedProduct.unit_dimension,
                    );
                    units.forEach((unit) => {
                        if (
                            unit.status === 'active' &&
                            dimension !== '' &&
                            dimension === scalarString(unit.dimension) &&
                            unit.factor_to_base !== null &&
                            unit.factor_to_base !== undefined
                        ) {
                            allowedUnitIds.add(String(unit.id));
                        }
                    });
                    unitConversions
                        .filter(
                            (conversion) =>
                                Number(conversion.product_id) ===
                                    Number(selectedProduct.id) &&
                                conversion.status === 'active' &&
                                (conversion.purpose === conversionPurpose ||
                                    conversion.purpose === 'all'),
                        )
                        .forEach((conversion) => {
                            const fromUnit = units.find(
                                (unit) =>
                                    Number(unit.id) ===
                                    Number(conversion.from_unit_id),
                            );
                            if (fromUnit?.status === 'active')
                                allowedUnitIds.add(
                                    String(conversion.from_unit_id),
                                );
                        });
                }
                const unitOptions = units
                    .filter(
                        (unit) =>
                            allowedUnitIds.has(String(unit.id)) &&
                            (unit.status === 'active' ||
                                String(unit.id) === stockUnitId),
                    )
                    .map((unit) => ({
                        value: String(unit.id),
                        label:
                            scalarString(unit.name) +
                            (unit.symbol
                                ? ' (' + scalarString(unit.symbol) + ')'
                                : ''),
                    }));
                const weightEnabled = ['g', 'kg'].includes(
                    productUnit.toLowerCase(),
                );
                const weightUnitOptions =
                    productUnit.toLowerCase() === 'kg'
                        ? [
                              { value: 'kg', label: 'کیلوگرم' },
                              { value: 'g', label: 'گرم' },
                          ]
                        : productUnit.toLowerCase() === 'g'
                          ? [
                                { value: 'g', label: 'گرم' },
                                { value: 'kg', label: 'کیلوگرم' },
                            ]
                          : [
                                {
                                    value: productUnit,
                                    label: productUnit || 'واحد کالا',
                                },
                            ];

                return (
                    <div
                        key={index}
                        className="operations-line-card space-y-3 rounded-xl border p-4"
                    >
                        <p
                            id={'order-' + index + '-line-guidance'}
                            role="note"
                            className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground"
                        >
                            {translate(lineLocale, 'operations.order.lineHint')}
                        </p>
                        <div className="grid gap-2 sm:grid-cols-[2fr_1fr_1fr_auto]">
                            <SelectField
                                id={'order-' + index + '-product'}
                                label={'کالا / خدمت ' + (index + 1)}
                                value={line.product_id}
                                onChange={(v) => {
                                    const product = availableProducts.find(
                                        (item) => String(item.id) === v,
                                    );
                                    changeLine(index, {
                                        product_id: v,
                                        unit_price: usesPriceList
                                            ? (priceMap?.[Number(v)] ?? '')
                                            : line.unit_price,
                                        weight_unit: scalarString(
                                            product?.unit_ucum_code ??
                                                product?.unit,
                                        ),
                                        unit_id: scalarString(product?.unit_id),
                                    });
                                    clearFieldError?.(
                                        'order.items.' + index + '.product_id',
                                        'items.' + index + '.product_id',
                                    );
                                    clearFieldError?.('order.items', 'items');
                                }}
                                onBlur={() =>
                                    validateField?.(
                                        'order.items.' + index + '.product_id',
                                    )
                                }
                                error={
                                    fieldError?.(
                                        'order.items.' + index + '.product_id',
                                        'items.' + index + '.product_id',
                                    ) ??
                                    (index === 0
                                        ? fieldError?.('order.items', 'items')
                                        : undefined)
                                }
                                options={options}
                                required
                                onEmptyClick={onProductMissing}
                                describedBy={
                                    'order-' + index + '-line-guidance'
                                }
                            />
                            {!line.weight_method ? (
                                <SelectField
                                    id={'order-' + index + '-unit'}
                                    label="واحد ورود سند"
                                    value={line.unit_id || stockUnitId}
                                    onChange={(unitId) => {
                                        changeLine(index, { unit_id: unitId });
                                        clearFieldError?.(
                                            'order.items.' + index + '.unit_id',
                                            'items.' + index + '.unit_id',
                                        );
                                    }}
                                    onBlur={() =>
                                        validateField?.(
                                            'order.items.' + index + '.unit_id',
                                        )
                                    }
                                    error={fieldError?.(
                                        'order.items.' + index + '.unit_id',
                                        'items.' + index + '.unit_id',
                                    )}
                                    options={unitOptions}
                                    required
                                    describedBy={
                                        'order-' + index + '-line-guidance'
                                    }
                                />
                            ) : null}
                            <Field
                                id={'order-' + index + '-quantity'}
                                label={
                                    line.weight_method
                                        ? 'مقدار خالص (محاسبه سرور)'
                                        : 'تعداد / مقدار'
                                }
                                type="number"
                                min={0.0001}
                                step="any"
                                value={line.weight_method ? '' : line.quantity}
                                onChange={(v) => {
                                    changeLine(index, { quantity: v });
                                    clearFieldError?.(
                                        'order.items.' + index + '.quantity',
                                        'items.' + index + '.quantity',
                                    );
                                }}
                                onBlur={() =>
                                    validateField?.(
                                        'order.items.' + index + '.quantity',
                                    )
                                }
                                error={fieldError?.(
                                    'order.items.' + index + '.quantity',
                                    'items.' + index + '.quantity',
                                )}
                                required={!line.weight_method}
                                readOnly={Boolean(line.weight_method)}
                                placeholder={
                                    line.weight_method
                                        ? 'پس از ثبت وزن محاسبه می‌شود'
                                        : undefined
                                }
                                describedBy={
                                    'order-' + index + '-line-guidance'
                                }
                            />
                            <Field
                                id={'order-' + index + '-unit-price'}
                                label={
                                    usesPriceList
                                        ? 'قیمت واحد (قیمت‌نامه)'
                                        : 'قیمت واحد (ورودی)'
                                }
                                type="number"
                                min={0}
                                money
                                currency={currency}
                                value={line.unit_price}
                                onChange={(v) => {
                                    changeLine(index, { unit_price: v });
                                    clearFieldError?.(
                                        'order.items.' + index + '.unit_price',
                                        'items.' + index + '.unit_price',
                                    );
                                }}
                                onBlur={() =>
                                    validateField?.(
                                        'order.items.' + index + '.unit_price',
                                    )
                                }
                                error={fieldError?.(
                                    'order.items.' + index + '.unit_price',
                                    'items.' + index + '.unit_price',
                                )}
                                required
                                readOnly={usesPriceList}
                                describedBy={
                                    'order-' + index + '-line-guidance'
                                }
                            />
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="self-end"
                                disabled={value.length === 1}
                                onClick={() => {
                                    value.forEach((_, lineIndex) => {
                                        [
                                            'product_id',
                                            'unit_id',
                                            'quantity',
                                            'unit_price',
                                            'weight_method',
                                            'weight_unit',
                                            'gross_weight',
                                            'tare_weight',
                                            'net_weight',
                                        ].forEach((field) =>
                                            clearFieldError?.(
                                                'order.items.' +
                                                    lineIndex +
                                                    '.' +
                                                    field,
                                                'items.' +
                                                    lineIndex +
                                                    '.' +
                                                    field,
                                            ),
                                        );
                                    });
                                    clearFieldError?.('order.items', 'items');
                                    onChange(
                                        value.filter((_, i) => i !== index),
                                    );
                                }}
                            >
                                حذف
                            </Button>
                        </div>

                        {weightEnabled ? (
                            <div className="grid gap-2 rounded-lg bg-muted/30 p-3 sm:grid-cols-4">
                                <SelectField
                                    id={'order-' + index + '-weight-method'}
                                    label="روش ثبت وزن"
                                    value={line.weight_method ?? ''}
                                    onChange={(method) => {
                                        changeLine(index, {
                                            weight_method:
                                                method as DraftLine['weight_method'],
                                            quantity: method ? '' : '1',
                                            weight_unit:
                                                line.weight_unit || productUnit,
                                            gross_weight: '',
                                            tare_weight: '',
                                            net_weight: '',
                                        });
                                        [
                                            'weight_method',
                                            'quantity',
                                            'weight_unit',
                                            'gross_weight',
                                            'tare_weight',
                                            'net_weight',
                                        ].forEach((field) =>
                                            clearFieldError?.(
                                                'order.items.' +
                                                    index +
                                                    '.' +
                                                    field,
                                                'items.' + index + '.' + field,
                                            ),
                                        );
                                    }}
                                    onBlur={() =>
                                        validateField?.(
                                            'order.items.' +
                                                index +
                                                '.weight_method',
                                        )
                                    }
                                    error={fieldError?.(
                                        'order.items.' +
                                            index +
                                            '.weight_method',
                                        'items.' + index + '.weight_method',
                                    )}
                                    options={[
                                        { value: '', label: 'بدون ثبت وزن' },
                                        {
                                            value: 'gross_tare',
                                            label: 'ناخالص و وزن ظرف',
                                        },
                                        {
                                            value: 'net',
                                            label: 'ورود مستقیم خالص',
                                        },
                                    ]}
                                    describedBy={
                                        'order-' + index + '-line-guidance'
                                    }
                                />
                                {line.weight_method ? (
                                    <SelectField
                                        id={'order-' + index + '-weight-unit'}
                                        label="واحد وزن"
                                        value={line.weight_unit || productUnit}
                                        onChange={(unit) => {
                                            changeLine(index, {
                                                weight_unit: unit,
                                            });
                                            clearFieldError?.(
                                                'order.items.' +
                                                    index +
                                                    '.weight_unit',
                                                'items.' +
                                                    index +
                                                    '.weight_unit',
                                            );
                                        }}
                                        onBlur={() =>
                                            validateField?.(
                                                'order.items.' +
                                                    index +
                                                    '.weight_unit',
                                            )
                                        }
                                        error={fieldError?.(
                                            'order.items.' +
                                                index +
                                                '.weight_unit',
                                            'items.' + index + '.weight_unit',
                                        )}
                                        options={weightUnitOptions}
                                        required
                                        describedBy={
                                            'order-' + index + '-line-guidance'
                                        }
                                    />
                                ) : null}
                                {line.weight_method === 'gross_tare' ? (
                                    <>
                                        <Field
                                            id={
                                                'order-' +
                                                index +
                                                '-gross-weight'
                                            }
                                            label="وزن ناخالص"
                                            type="number"
                                            min={0.0001}
                                            step="any"
                                            value={line.gross_weight ?? ''}
                                            onChange={(v) => {
                                                changeLine(index, {
                                                    gross_weight: v,
                                                });
                                                clearFieldError?.(
                                                    'order.items.' +
                                                        index +
                                                        '.gross_weight',
                                                    'items.' +
                                                        index +
                                                        '.gross_weight',
                                                );
                                            }}
                                            onBlur={() =>
                                                validateField?.(
                                                    'order.items.' +
                                                        index +
                                                        '.gross_weight',
                                                )
                                            }
                                            error={fieldError?.(
                                                'order.items.' +
                                                    index +
                                                    '.gross_weight',
                                                'items.' +
                                                    index +
                                                    '.gross_weight',
                                            )}
                                            required
                                            describedBy={
                                                'order-' +
                                                index +
                                                '-line-guidance'
                                            }
                                        />
                                        <Field
                                            id={
                                                'order-' +
                                                index +
                                                '-tare-weight'
                                            }
                                            label="وزن ظرف / بسته"
                                            type="number"
                                            min={0}
                                            step="any"
                                            value={line.tare_weight ?? ''}
                                            onChange={(v) => {
                                                changeLine(index, {
                                                    tare_weight: v,
                                                });
                                                clearFieldError?.(
                                                    'order.items.' +
                                                        index +
                                                        '.tare_weight',
                                                    'items.' +
                                                        index +
                                                        '.tare_weight',
                                                );
                                            }}
                                            onBlur={() =>
                                                validateField?.(
                                                    'order.items.' +
                                                        index +
                                                        '.tare_weight',
                                                )
                                            }
                                            error={fieldError?.(
                                                'order.items.' +
                                                    index +
                                                    '.tare_weight',
                                                'items.' +
                                                    index +
                                                    '.tare_weight',
                                            )}
                                            required
                                            describedBy={
                                                'order-' +
                                                index +
                                                '-line-guidance'
                                            }
                                        />
                                    </>
                                ) : null}
                                {line.weight_method === 'net' ? (
                                    <Field
                                        id={'order-' + index + '-net-weight'}
                                        label="وزن خالص"
                                        type="number"
                                        min={0.0001}
                                        step="any"
                                        value={line.net_weight ?? ''}
                                        onChange={(v) => {
                                            changeLine(index, {
                                                net_weight: v,
                                            });
                                            clearFieldError?.(
                                                'order.items.' +
                                                    index +
                                                    '.net_weight',
                                                'items.' +
                                                    index +
                                                    '.net_weight',
                                            );
                                        }}
                                        onBlur={() =>
                                            validateField?.(
                                                'order.items.' +
                                                    index +
                                                    '.net_weight',
                                            )
                                        }
                                        error={fieldError?.(
                                            'order.items.' +
                                                index +
                                                '.net_weight',
                                            'items.' + index + '.net_weight',
                                        )}
                                        required
                                        describedBy={
                                            'order-' + index + '-line-guidance'
                                        }
                                    />
                                ) : null}
                                <p className="text-xs text-muted-foreground sm:col-span-4">
                                    مقدار خالص و تبدیل g/kg در سرور محاسبه می‌شود
                                    و در مقدار واقعی سند اثر می‌گذارد.
                                </p>
                            </div>
                        ) : (
                            <p className="text-xs text-muted-foreground">
                                برای ثبت وزن، واحد کالای انتخاب‌شده باید g یا kg
                                باشد.
                            </p>
                        )}
                    </div>
                );
            })}
            <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => {
                    clearFieldError?.('order.items', 'items');
                    onChange([
                        ...value,
                        { product_id: '', quantity: '1', unit_price: '' },
                    ]);
                }}
            >
                افزودن قلم
            </Button>
        </div>
    );
}

function WeightEditCard({
    workspaceId,
    orderId,
    item,
    kind,
}: {
    workspaceId: number;
    orderId: number;
    item: Row;
    kind: 'purchase' | 'sale';
}) {
    const productUnit = scalarString(
        item.product_unit_ucum_code ?? item.product_unit,
    ).toLowerCase();
    const [expanded, setExpanded] = useState(false);
    const form = useForm({
        weight_method:
            item.weight_method === 'net'
                ? ('net' as const)
                : ('gross_tare' as const),
        weight_unit: scalarString(item.weight_unit, productUnit),
        gross_weight: scalarString(item.gross_weight),
        tare_weight: scalarString(item.tare_weight),
        net_weight: scalarString(item.net_weight),
    });
    const locale = normalizeLocale(
        (usePage().props as unknown as { locale?: string }).locale,
    );
    const weightValidationValues = {
        weight_method: form.data.weight_method,
        weight_unit: form.data.weight_unit,
        gross_weight: form.data.gross_weight,
        tare_weight: form.data.tare_weight,
        net_weight: form.data.net_weight,
    };
    const weightValidationSchema = {
        weight_method: {
            label: 'روش ثبت وزن',
            required: true,
            minLength: 3,
            maxLength: 10,
        },
        weight_unit: {
            label: 'واحد وزن',
            required: true,
            minLength: 1,
            maxLength: 12,
        },
        gross_weight: {
            label: 'وزن ناخالص',
            type: 'number' as const,
            required: form.data.weight_method === 'gross_tare',
            min: 0.0001,
            decimalPlaces: 4,
        },
        tare_weight: {
            label: 'وزن ظرف یا بسته',
            type: 'number' as const,
            required: form.data.weight_method === 'gross_tare',
            min: 0,
            decimalPlaces: 4,
        },
        net_weight: {
            label: 'وزن خالص',
            type: 'number' as const,
            required: form.data.weight_method === 'net',
            min: 0.0001,
            decimalPlaces: 4,
        },
    };
    const weightValidation = useSmartFormValidation(
        weightValidationValues,
        weightValidationSchema,
        locale,
    );
    const unitOptions =
        productUnit === 'kg'
            ? [
                  { value: 'kg', label: 'کیلوگرم' },
                  { value: 'g', label: 'گرم' },
              ]
            : [
                  { value: 'g', label: 'گرم' },
                  { value: 'kg', label: 'کیلوگرم' },
              ];
    const endpoint =
        '/workspaces/' +
        workspaceId +
        '/operations/' +
        (kind === 'purchase' ? 'purchasing' : 'sales') +
        '/' +
        orderId +
        '/items/' +
        String(item.id) +
        '/weight';

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!weightValidation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        `#weight-edit-${item.id} [aria-invalid="true"]:not([disabled])`,
                    )
                    ?.focus();
            });
            return;
        }
        form.patch(endpoint, { preserveScroll: true });
    }

    return (
        <details
            className="rounded-md border p-3"
            open={expanded}
            onToggle={(event) =>
                setExpanded((event.currentTarget as HTMLDetailsElement).open)
            }
        >
            <summary className="cursor-pointer text-sm font-medium">
                اصلاح وزن {scalarString(item.product_name, 'قلم سند')} · مقدار
                فعلی: {scalarString(item.quantity)}
            </summary>
            {expanded ? (
                <form
                    id={`weight-edit-${item.id}`}
                    noValidate
                    onSubmit={submit}
                    className="mt-3 grid gap-3 sm:grid-cols-2"
                >
                    <p
                        id={`weight-edit-${item.id}-guidance`}
                        role="note"
                        className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground sm:col-span-2"
                    >
                        {translate(locale, 'operations.order.weightEditHint')}
                    </p>
                    <SelectField
                        id={`weight-edit-${item.id}-method`}
                        label="روش ثبت وزن"
                        value={form.data.weight_method}
                        onChange={(value) => {
                            form.setData(
                                'weight_method',
                                value as 'gross_tare' | 'net',
                            );
                            weightValidation.clearErrors();
                        }}
                        onBlur={() =>
                            weightValidation.validateField('weight_method')
                        }
                        error={weightValidation.errors.weight_method}
                        options={[
                            { value: 'gross_tare', label: 'ناخالص منهای ظرف' },
                            { value: 'net', label: 'ورود مستقیم خالص' },
                        ]}
                        required
                        describedBy={`weight-edit-${item.id}-guidance`}
                    />
                    <SelectField
                        id={`weight-edit-${item.id}-unit`}
                        label="واحد ورودی"
                        value={form.data.weight_unit}
                        onChange={(value) => {
                            form.setData('weight_unit', value);
                            weightValidation.clearFieldError('weight_unit');
                        }}
                        onBlur={() =>
                            weightValidation.validateField('weight_unit')
                        }
                        error={weightValidation.errors.weight_unit}
                        options={unitOptions}
                        required
                        describedBy={`weight-edit-${item.id}-guidance`}
                    />
                    {form.data.weight_method === 'gross_tare' ? (
                        <>
                            <Field
                                id={`weight-edit-${item.id}-gross`}
                                label="وزن ناخالص"
                                type="number"
                                min={0.0001}
                                step="any"
                                value={form.data.gross_weight}
                                onChange={(value) => {
                                    form.setData('gross_weight', value);
                                    weightValidation.clearFieldError(
                                        'gross_weight',
                                    );
                                }}
                                onBlur={() =>
                                    weightValidation.validateField(
                                        'gross_weight',
                                    )
                                }
                                error={weightValidation.errors.gross_weight}
                                required
                                describedBy={`weight-edit-${item.id}-guidance`}
                            />
                            <Field
                                id={`weight-edit-${item.id}-tare`}
                                label="وزن ظرف / بسته"
                                type="number"
                                min={0}
                                step="any"
                                value={form.data.tare_weight}
                                onChange={(value) => {
                                    form.setData('tare_weight', value);
                                    weightValidation.clearFieldError(
                                        'tare_weight',
                                    );
                                }}
                                onBlur={() =>
                                    weightValidation.validateField(
                                        'tare_weight',
                                    )
                                }
                                error={weightValidation.errors.tare_weight}
                                required
                                describedBy={`weight-edit-${item.id}-guidance`}
                            />
                        </>
                    ) : (
                        <Field
                            id={`weight-edit-${item.id}-net`}
                            label="وزن خالص"
                            type="number"
                            min={0.0001}
                            step="any"
                            value={form.data.net_weight}
                            onChange={(value) => {
                                form.setData('net_weight', value);
                                weightValidation.clearFieldError('net_weight');
                            }}
                            onBlur={() =>
                                weightValidation.validateField('net_weight')
                            }
                            error={weightValidation.errors.net_weight}
                            required
                            describedBy={`weight-edit-${item.id}-guidance`}
                        />
                    )}
                    {Object.values(form.errors).length ? (
                        <p
                            className="text-sm text-destructive sm:col-span-2"
                            role="alert"
                        >
                            {Object.values(form.errors).join(' · ')}
                        </p>
                    ) : null}
                    <div className="flex flex-wrap items-center gap-2 sm:col-span-2">
                        <Button
                            type="submit"
                            size="sm"
                            disabled={form.processing}
                        >
                            ذخیره وزن و محاسبه مجدد سند
                        </Button>
                        <span className="text-xs text-muted-foreground">
                            مقدار خالص و جمع سند در سرور محاسبه و ثبت می‌شود.
                        </span>
                    </div>
                </form>
            ) : null}
        </details>
    );
}

export default function OperationsLivePage({
    section,
    partyKind,
}: {
    section: Section;
    partyKind?: PartyKind;
}) {
    const props = usePage().props as unknown as Props;
    const locale = normalizeLocale(props.locale);
    const partyTitle =
        partyKind === 'customer'
            ? 'مشتریان'
            : partyKind === 'supplier'
              ? 'تأمین‌کنندگان'
              : 'طرف‌های تجاری';
    const defaultPartyType = partyKind ?? 'customer';
    const pageTitle = section === 'parties' ? partyTitle : titles[section];
    const records = props.records ?? {};
    const salesDiscountPolicy =
        records.salesDiscountPolicy &&
        typeof records.salesDiscountPolicy === 'object'
            ? (records.salesDiscountPolicy as Row)
            : {};
    const workspaceId = props.workspace?.id;
    const base = `/workspaces/${workspaceId}/operations`;
    const partyListPage = partyKind === 'customer' ? 'customers' : 'suppliers';
    const partyListUrl = partyKind
        ? `/workspaces/${workspaceId}/store/${partyListPage}`
        : `${base}/${section}`;
    const canManage = props.canManage === true;
    const canViewFinancials = props.canViewFinancials === true;
    const canManageFinancials = props.canManageFinancials === true;
    const canManageInventory = props.canManageInventory === true;
    const inventoryManageBranchIds = Array.isArray(
        props.inventoryManageBranchIds,
    )
        ? props.inventoryManageBranchIds
        : [];
    const canManageWarehouse = (warehouse: Row) =>
        canManage ||
        (warehouse.branch_id !== null &&
            warehouse.branch_id !== undefined &&
            inventoryManageBranchIds.includes(Number(warehouse.branch_id)));
    const parties = rows(records.parties),
        products = rows(records.products),
        warehouses = rows(records.warehouses);
    const partyPagination =
        records.parties &&
        typeof records.parties === 'object' &&
        !Array.isArray(records.parties)
            ? (records.parties as Record<string, unknown>)
            : {};
    const partyTotal =
        typeof partyPagination.total === 'number'
            ? partyPagination.total
            : parties.length;
    const balances = rows(records.balances),
        traceabilityBalances = rows(records.traceabilityBalances),
        movements = rows(records.movements),
        orders = rows(records.orders),
        orderItems = rows(records.orderItems);
    const discountApprovals =
        records.discountApprovals &&
        typeof records.discountApprovals === 'object'
            ? (records.discountApprovals as Record<string, Row[]>)
            : {};
    const pendingDiscountOrders = orders.filter(
        (order) =>
            scalarString(order.discount_approval_status) === 'pending' &&
            Number(order.discount_approval_completed_level ?? 0) <
                Number(order.discount_approval_required_level ?? 0),
    );
    const shifts = rows(records.shifts),
        branches = rows(records.branches),
        accounts = rows(records.accounts);
    const supplierPayables = rows(records.supplierPayables);
    const categories = rows(records.categories),
        incomeCategories = rows(records.incomeCategories),
        expenseCategories = rows(records.expenseCategories);
    const [values, setValues] = useState<Record<string, string>>({});
    const [cashServerErrors, setCashServerErrors] = useState<
        Record<string, string>
    >({});
    const [operationServerErrors, setOperationServerErrors] = useState<
        Record<string, string>
    >({});
    const [guideTarget, setGuideTarget] =
        useState<OperationsGuideTarget | null>(null);
    const [guideOpen, setGuideOpen] = useState(false);
    const [lineItems, setLineItems] = useState<DraftLine[]>([
        { product_id: '', quantity: '1', unit_price: '' },
    ]);
    const [storePriceLists, setStorePriceLists] = useState<StorePriceList[]>(
        [],
    );
    const [storePriceListsLoaded, setStorePriceListsLoaded] = useState(false);
    const [selectedPosPriceList, setSelectedPosPriceList] = useState('');
    const [stocktakeLines, setStocktakeLines] = useState<StocktakeLine[]>([
        {
            product_id: '',
            counted_quantity: '',
            note: '',
            lot_number: '',
            serial_numbers_text: '',
            expires_on: '',
        },
    ]);
    const [manualReservationLines, setManualReservationLines] = useState<
        ManualReservationLine[]
    >([
        {
            key: 0,
            product_id: '',
            quantity: '1',
            lot_number: '',
            serial_numbers_text: '',
        },
    ]);
    const manualReservationLineKey = useRef(1);
    const [scannerOpen, setScannerOpen] = useState(false);
    const [scannerTarget, setScannerTarget] = useState<
        | 'catalog'
        | 'order'
        | 'stocktake'
        | 'adjustment'
        | 'transfer'
        | 'receipt'
    >('order');
    const [scannerReceiptOrderId, setScannerReceiptOrderId] = useState<
        number | null
    >(null);
    const [barcodeManagerProductId, setBarcodeManagerProductId] = useState<
        number | null
    >(null);
    const [barcodeManagerProductName, setBarcodeManagerProductName] =
        useState('');
    const [editingProductId, setEditingProductId] = useState<number | null>(
        null,
    );
    const [editingCategoryId, setEditingCategoryId] = useState<number | null>(
        null,
    );
    const [editingUnitId, setEditingUnitId] = useState<number | null>(null);
    const [editingWarehouseId, setEditingWarehouseId] = useState<number | null>(
        null,
    );
    const [query, setQuery] = useState(String(props.filters?.search ?? ''));
    const [editingPartyId, setEditingPartyId] = useState<number | null>(null);
    const [feedback, setFeedback] = useState('');
    const [feedbackType, setFeedbackType] = useState<'status' | 'alert'>(
        'status',
    );
    const [processing, setProcessing] = useState(false);
    const processingRef = useRef(false);
    const [discountApprovalReasons, setDiscountApprovalReasons] = useState<
        Record<number, string>
    >({});
    const [purchaseRefundReversalReasons, setPurchaseRefundReversalReasons] =
        useState<Record<number, string>>({});
    const cashMovementAttemptsRef = useRef<Record<string, string>>({});
    const cashMovementStorageKeyRef = useRef<string | null>(null);
    const val = (name: string, fallback = '') => values[name] ?? fallback;
    const set = (name: string, value: string) =>
        setValues((old) => ({ ...old, [name]: value }));

    const receiptTraceabilityFromScan = (
        item: ScanQueueItem,
    ): {
        raw_value: string;
        quantity: string;
        format: string | null;
    } | null => {
        if (!hasGs1SupplementalMetadata(item.gs1)) return null;

        const metadata = item.gs1 ?? {};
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
        const unsupportedAis = Object.keys(metadata).some(
            (ai) => !supportedAis.has(ai),
        );
        const hasProductGtin = Boolean(
            metadata['01'] || metadata['02'] || metadata['03'],
        );
        const serial = metadata['21'];
        const lot = metadata['10'];
        const rawValue =
            item.scannedCodes?.[0]?.value ?? item.lastBarcode ?? '';

        if (
            unsupportedAis ||
            (!serial && !lot) ||
            !hasProductGtin ||
            !rawValue
        ) {
            return null;
        }

        return {
            raw_value: rawValue,
            quantity: serial ? '1.0000' : String(item.quantity ?? '1'),
            format: item.scannedCodes?.[0]?.format ?? item.format ?? null,
        };
    };

    const applyScannedLines = (scanned: ScanQueueItem[]): void => {
        if (scannerTarget === 'receipt' || scannerTarget === 'stocktake') {
            const unsupportedTraceability = scanned.some(
                (item) =>
                    hasGs1SupplementalMetadata(item.gs1) &&
                    receiptTraceabilityFromScan(item) === null,
            );
            if (unsupportedTraceability) {
                setFeedbackType('alert');
                setFeedback(
                    scannerTarget === 'receipt'
                        ? 'این رسید فقط بچ (10)، سریال (21)، GTIN و تاریخ‌های پشتیبانی‌شدهٔ GS1 را ثبت می‌کند؛ برای جلوگیری از حذف داده، هیچ مقداری اعمال نشد.'
                        : 'این جرد فقط بچ (10)، سریال (21)، GTIN و تاریخ‌های پشتیبانی‌شدهٔ GS1 را ثبت می‌کند؛ هیچ مقداری اعمال نشد.',
                );
                setScannerOpen(false);
                setScannerReceiptOrderId(null);
                return;
            }
        } else if (
            scanned.some((item) => hasGs1SupplementalMetadata(item.gs1))
        ) {
            setFeedbackType('alert');
            setFeedback(
                'این فرم هنوز اطلاعات تکمیلی GS1 مانند بچ، سریال و انقضا را در گردش موجودی ثبت نمی‌کند؛ هیچ مقداری اعمال نشد.',
            );
            setScannerOpen(false);
            setScannerReceiptOrderId(null);
            return;
        }

        if (scannerTarget === 'catalog') {
            const first = scanned.find((item) => item.barcode);
            if (first) {
                set('barcode', first.barcode);
                clearOperationFieldError('catalog.product.barcode', 'barcode');
                setFeedbackType('status');
                setFeedback(
                    'بارکد اصلی برای فرم کالا آماده شد؛ پس از بازبینی فرم را ذخیره کنید.',
                );
            }
            setScannerOpen(false);
            return;
        }

        const matched = scanned.filter(
            (item) => item.status === 'matched' && item.productId,
        );
        const skipped = scanned.length - matched.length;

        if (scannerTarget === 'adjustment' || scannerTarget === 'transfer') {
            const eligible = matched.filter((item) => {
                const product = products.find(
                    (record) => Number(record.id) === Number(item.productId),
                );
                return (
                    product?.status === 'active' &&
                    product.track_inventory === true
                );
            });

            if (eligible.length !== 1) {
                setFeedbackType('alert');
                setFeedback(
                    eligible.length > 1
                        ? 'این سند فقط یک کالا می‌پذیرد؛ برای تعدیل یا انتقال، هر بار یک کالا اسکن کنید.'
                        : 'کالای قابل‌کنترل موجودی شناسایی نشد.',
                );
                setScannerOpen(false);
                return;
            }

            const item = eligible[0];
            const productId = String(item.productId);
            const product = products.find(
                (record) => Number(record.id) === Number(productId),
            );
            const quantity = Number(item.quantity) > 0 ? item.quantity : '1';

            if (scannerTarget === 'adjustment') {
                set('product_id', productId);
                set('adjustment_unit_id', scalarString(product?.unit_id));
                if (val('opening_valuation', '0') !== '1') {
                    set('quantity', quantity);
                    clearOperationFieldError(
                        'inventory.adjustment.quantity',
                        'quantity',
                    );
                }
                clearOperationFieldError(
                    'inventory.adjustment.product_id',
                    'product_id',
                );
                setFeedback(
                    'کالای اسکن‌شده به فرم تعدیل موجودی منتقل شد؛ جهت، انبار و مقدار را بازبینی کنید.',
                );
            } else {
                set('transfer_product_id', productId);
                set('transfer_unit_id', scalarString(product?.unit_id));
                set('transfer_quantity', quantity);
                clearOperationFieldError(
                    'inventory.transfer.product_id',
                    'product_id',
                );
                clearOperationFieldError(
                    'inventory.transfer.quantity',
                    'quantity',
                );
                setFeedback(
                    'کالای اسکن‌شده به فرم انتقال بین انبارها منتقل شد؛ مبدأ، مقصد و مقدار را بازبینی کنید.',
                );
            }

            setFeedbackType('status');
            if (skipped) {
                setFeedback(
                    (message) =>
                        message + ' کدهای ناشناخته یا غیرفعال وارد نشدند.',
                );
            }
            setScannerOpen(false);
            return;
        }

        if (scannerTarget === 'receipt') {
            if (scannerReceiptOrderId === null) {
                setFeedbackType('alert');
                setFeedback('سفارش دریافت برای این جلسهٔ اسکن مشخص نیست.');
                setScannerOpen(false);
                return;
            }

            const receiptLines = orderLines(scannerReceiptOrderId);
            let updatedLines = 0;
            let ignoredLines = skipped;
            let cappedLines = 0;
            let weightLines = 0;
            let traceabilityLines = 0;
            const receiptDraftValues: Record<string, string> = { ...values };
            const readReceiptDraft = (name: string, fallback = '') =>
                Object.prototype.hasOwnProperty.call(receiptDraftValues, name)
                    ? receiptDraftValues[name]
                    : fallback;
            const writeReceiptDraft = (name: string, value: string) => {
                receiptDraftValues[name] = value;
                set(name, value);
            };

            for (const item of matched) {
                const orderLine = receiptLines.find(
                    (line) =>
                        Number(line.product_id) === Number(item.productId),
                );
                if (!orderLine) {
                    ignoredLines += 1;
                    continue;
                }

                const prefix =
                    'receipt_' + scannerReceiptOrderId + '_' + orderLine.id;
                if (val(prefix + '_method')) {
                    weightLines += 1;
                    continue;
                }

                const remaining =
                    remainingDecimalAmount(
                        scalarString(orderLine.quantity),
                        scalarString(orderLine.received_quantity ?? '0'),
                    ) ?? '0.0000';
                if (compareDecimalAmounts(remaining, '0') !== 1) {
                    ignoredLines += 1;
                    continue;
                }

                const draftKey = prefix + '_quantity';
                const traceabilityKey = prefix + '_traceability';
                const existingTraceability = (() => {
                    try {
                        const parsed = JSON.parse(
                            readReceiptDraft(traceabilityKey, '[]'),
                        );
                        return Array.isArray(parsed)
                            ? (parsed as {
                                  raw_value: string;
                                  quantity: string;
                                  format: string | null;
                              }[])
                            : [];
                    } catch {
                        return [];
                    }
                })();
                const existingTraceabilityQuantity =
                    sumDecimalAmounts(
                        existingTraceability.map((entry) => entry.quantity),
                    ) ?? '0.0000';
                const traceabilityScan = receiptTraceabilityFromScan(item);
                const traceabilityKindKey = prefix + '_traceability_kind';
                const currentTraceabilityKind =
                    readReceiptDraft(traceabilityKindKey);
                const nextTraceabilityKind = item.gs1?.['21']
                    ? 'serial'
                    : 'lot';
                const entered = readReceiptDraft(draftKey, '0');
                if (
                    traceabilityScan !== null &&
                    currentTraceabilityKind !== '' &&
                    currentTraceabilityKind !== nextTraceabilityKind
                ) {
                    ignoredLines += 1;
                    continue;
                }
                if (
                    (existingTraceability.length > 0 ||
                        traceabilityScan !== null) &&
                    compareDecimalAmounts(
                        entered,
                        existingTraceabilityQuantity,
                    ) !== 0
                ) {
                    ignoredLines += 1;
                    continue;
                }
                if (
                    existingTraceability.length > 0 &&
                    traceabilityScan === null
                ) {
                    ignoredLines += 1;
                    continue;
                }
                const scannedQuantity =
                    compareDecimalAmounts(item.quantity, '0') === 1
                        ? item.quantity
                        : '1';
                const requested = sumDecimalAmounts([entered, scannedQuantity]);
                const remainingComparison =
                    requested === null
                        ? null
                        : compareDecimalAmounts(requested, remaining);
                if (requested === null || remainingComparison === null) {
                    ignoredLines += 1;
                    continue;
                }
                if (traceabilityScan !== null && remainingComparison > 0) {
                    ignoredLines += 1;
                    continue;
                }
                const accepted =
                    remainingComparison > 0 ? remaining : requested;

                if (remainingComparison > 0) cappedLines += 1;
                writeReceiptDraft(draftKey, accepted);
                if (traceabilityScan !== null) {
                    writeReceiptDraft(
                        traceabilityKey,
                        JSON.stringify([
                            ...existingTraceability,
                            traceabilityScan,
                        ]),
                    );
                    writeReceiptDraft(
                        traceabilityKindKey,
                        nextTraceabilityKind,
                    );
                    const metadata = item.gs1 ?? {};
                    const identityLabel = metadata['21']
                        ? 'سریال ' + metadata['21']
                        : 'بچ ' + metadata['10'];
                    const expiryLabel = metadata['17']
                        ? '؛ انقضا ' + metadata['17']
                        : '';
                    const previousSummary = readReceiptDraft(
                        prefix + '_traceability_summary',
                    );
                    writeReceiptDraft(
                        prefix + '_traceability_summary',
                        [previousSummary, identityLabel + expiryLabel]
                            .filter(Boolean)
                            .join('، '),
                    );
                    traceabilityLines += 1;
                }
                clearOperationFieldError(
                    'operations.receipt.' +
                        scannerReceiptOrderId +
                        '.' +
                        orderLine.id +
                        '.quantity',
                    'receipt_' + orderLine.id + '_quantity',
                );
                updatedLines += 1;
            }

            setFeedbackType(updatedLines ? 'status' : 'alert');
            setFeedback(
                updatedLines
                    ? updatedLines.toLocaleString('fa-IR') +
                          ' ردیف دریافت از روی اسکن تکمیل شد؛ مقادیر را بازبینی و دریافت را جداگانه تأیید کنید.' +
                          (cappedLines
                              ? ' مقدار اسکن‌شده به سقف باقیمانده محدود شد.'
                              : '') +
                          (ignoredLines
                              ? ' برخی کدها با اقلام این سفارش تطبیق نداشتند.'
                              : '') +
                          (weightLines
                              ? ' برای اقلام وزنی، وزن را دستی وارد کنید.'
                              : '') +
                          (traceabilityLines
                              ? ' اطلاعات بچ/سریال و تاریخ GS1 نیز به رسید متصل شد.'
                              : '')
                    : 'هیچ قلم قابل‌دریافتی با اسکن‌ها تطبیق داده نشد.' +
                          (weightLines
                              ? ' اقلام وزنی نیازمند ورود دستی وزن هستند.'
                              : ''),
            );
            setScannerOpen(false);
            setScannerReceiptOrderId(null);
            return;
        }

        if (scannerTarget === 'order') {
            setLineItems((current) => {
                const next = current.map((line) => ({ ...line }));
                for (const scannedItem of matched) {
                    const productId = String(scannedItem.productId);
                    const scannedQuantity = String(scannedItem.quantity ?? '');
                    const quantity =
                        compareDecimalAmounts(scannedQuantity, '0') === 1
                            ? scannedQuantity
                            : '1.0000';
                    const index = next.findIndex(
                        (line) => line.product_id === productId,
                    );
                    if (index >= 0) {
                        const combinedQuantity = sumDecimalAmounts([
                            next[index].quantity,
                            quantity,
                        ]);
                        if (combinedQuantity === null) continue;
                        next[index] = {
                            ...next[index],
                            quantity: combinedQuantity,
                        };
                        continue;
                    }

                    const product = products.find(
                        (item) => String(item.id) === productId,
                    );
                    const priceList = storePriceLists.find(
                        (item) => String(item.id) === selectedPosPriceList,
                    );
                    const listedPrice =
                        priceList?.items.find(
                            (item) => item.productId === Number(productId),
                        )?.unitPrice ?? '';

                    const newLine: DraftLine = {
                        product_id: productId,
                        unit_id: scalarString(product?.unit_id),
                        quantity,
                        unit_price:
                            section === 'pos' && selectedPosPriceList
                                ? listedPrice
                                : '',
                    };

                    const placeholderIndex = next.findIndex(
                        (line) => line.product_id === '',
                    );
                    if (placeholderIndex >= 0) next[placeholderIndex] = newLine;
                    else next.push(newLine);
                }
                return next.length
                    ? next
                    : [{ product_id: '', quantity: '1', unit_price: '' }];
            });
            setFeedbackType(skipped ? 'alert' : 'status');
            setFeedback(
                matched.length
                    ? matched.length.toLocaleString('fa-IR') +
                          ' قلم شناسایی‌شده به پیش‌نویس اضافه شد.' +
                          (skipped ? ' موارد ناشناخته منتقل نشدند.' : '')
                    : 'هیچ کالای شناخته‌شده‌ای به پیش‌نویس منتقل نشد.',
            );
        } else {
            const stocktakeWarehouseId = Number(val('stocktake_warehouse_id'));
            if (
                !Number.isSafeInteger(stocktakeWarehouseId) ||
                stocktakeWarehouseId < 1
            ) {
                setFeedbackType('alert');
                setFeedback(
                    'پیش از شروع شمارش با اسکنر، انبار موجودی‌گیری را انتخاب کنید.',
                );
                setScannerOpen(false);
                return;
            }
            const incomingKinds = new Map<
                number,
                Set<'plain' | 'lot' | 'serial'>
            >();
            let traceabilityConflict = false;

            for (const scannedItem of matched) {
                const productId = Number(scannedItem.productId);
                const traceabilityScan =
                    receiptTraceabilityFromScan(scannedItem);
                const scanKind: 'plain' | 'lot' | 'serial' =
                    traceabilityScan === null
                        ? 'plain'
                        : scannedItem.gs1?.['21']
                          ? 'serial'
                          : 'lot';
                const kinds =
                    incomingKinds.get(productId) ??
                    new Set<'plain' | 'lot' | 'serial'>();
                kinds.add(scanKind);
                incomingKinds.set(productId, kinds);
                if (kinds.size > 1) {
                    traceabilityConflict = true;
                    break;
                }

                const existingLine = stocktakeLines.find(
                    (line) => Number(line.product_id) === productId,
                );
                const existingTraceability = existingLine?.traceability ?? [];
                const existingTraceabilityQuantity =
                    sumDecimalAmounts(
                        existingTraceability.map((entry) => entry.quantity),
                    ) ?? '0.0000';
                const existingCountedQuantity =
                    existingLine?.counted_quantity || '0.0000';
                const hasUnmatchedManualCount =
                    compareDecimalAmounts(
                        existingCountedQuantity,
                        existingTraceabilityQuantity,
                    ) !== 0;
                const currentTraceableBalance = traceabilityBalances.some(
                    (row) =>
                        Number(row.product_id) === productId &&
                        Number(row.warehouse_id) === stocktakeWarehouseId &&
                        compareDecimalAmounts(
                            scalarString(row.on_hand_quantity),
                            '0',
                        ) === 1,
                );
                const existingKind = existingLine?.traceability_kind;

                if (
                    (scanKind === 'plain' &&
                        (existingTraceability.length > 0 ||
                            currentTraceableBalance)) ||
                    (scanKind !== 'plain' &&
                        (hasUnmatchedManualCount ||
                            (existingKind !== undefined &&
                                existingKind !== scanKind)))
                ) {
                    traceabilityConflict = true;
                    break;
                }
            }

            if (traceabilityConflict) {
                setFeedbackType('alert');
                setFeedback(
                    'شمارش عادی و بچ/سریال یا نوع‌های متفاوت ردیابی را برای یک کالا ترکیب نکنید. برای موجودی ردیابی‌شده، همه واحدها را با GS1 و به‌صورت یکپارچه اسکن کنید؛ هیچ تغییری اعمال نشد.',
                );
                setScannerOpen(false);
                return;
            }

            setStocktakeLines((current) => {
                const next = current.map((line) => ({ ...line }));
                for (const scannedItem of matched) {
                    const productId = String(scannedItem.productId);
                    const scannedQuantity = String(scannedItem.quantity ?? '');
                    const quantity =
                        compareDecimalAmounts(scannedQuantity, '0') === 1
                            ? scannedQuantity
                            : '1.0000';
                    const product = products.find(
                        (item) => String(item.id) === productId,
                    );
                    const traceabilityScan =
                        receiptTraceabilityFromScan(scannedItem);
                    const metadata = scannedItem.gs1 ?? {};
                    const traceabilityLabel = metadata['21']
                        ? 'سریال ' + metadata['21']
                        : metadata['10']
                          ? 'بچ ' + metadata['10']
                          : '';
                    const expiryLabel = metadata['17']
                        ? '؛ انقضا ' + metadata['17']
                        : '';
                    const index = next.findIndex(
                        (line) => line.product_id === productId,
                    );
                    if (index >= 0) {
                        const combinedQuantity = sumDecimalAmounts([
                            next[index].counted_quantity,
                            quantity,
                        ]);
                        if (combinedQuantity === null) continue;
                        const traceability = [
                            ...(next[index].traceability ?? []),
                        ];
                        if (traceabilityScan !== null)
                            traceability.push(traceabilityScan);
                        next[index] = {
                            ...next[index],
                            counted_quantity: combinedQuantity,
                            ...(traceabilityScan !== null
                                ? {
                                      traceability,
                                      traceability_kind: metadata['21']
                                          ? 'serial'
                                          : 'lot',
                                      traceability_summary: [
                                          next[index].traceability_summary,
                                          traceabilityLabel + expiryLabel,
                                      ]
                                          .filter(Boolean)
                                          .join('، '),
                                  }
                                : {}),
                        };
                        continue;
                    }

                    const newLine: StocktakeLine = {
                        product_id: productId,
                        unit_id: scalarString(product?.unit_id),
                        counted_quantity: quantity,
                        note: '',
                        lot_number: '',
                        serial_numbers_text: '',
                        expires_on: '',
                        ...(traceabilityScan !== null
                            ? {
                                  traceability: [traceabilityScan],
                                  traceability_kind: metadata['21']
                                      ? 'serial'
                                      : 'lot',
                                  traceability_summary:
                                      traceabilityLabel + expiryLabel,
                              }
                            : {}),
                    };
                    const placeholderIndex = next.findIndex(
                        (line) => line.product_id === '',
                    );
                    if (placeholderIndex >= 0) next[placeholderIndex] = newLine;
                    else next.push(newLine);
                }
                return next.length
                    ? next
                    : [{
                                                    product_id: '',
                                                    counted_quantity: '',
                                                    note: '',
                                                    lot_number: '',
                                                    serial_numbers_text: '',
                                                    expires_on: '',
                                                }];
            });
            setFeedbackType(skipped ? 'alert' : 'status');
            setFeedback(
                matched.length
                    ? matched.length.toLocaleString('fa-IR') +
                          ' قلم به برگه شمارش موجودی افزوده شد؛ مقادیر را بازبینی کنید.' +
                          (skipped ? ' موارد ناشناخته منتقل نشدند.' : '')
                    : 'هیچ کالای شناخته‌شده‌ای به برگه شمارش منتقل نشد.',
            );
        }
        setScannerOpen(false);
    };

    const cashMovementIdempotencyKey = (shiftId: string): string => {
        const storageKey =
            'lenya:cash-register-movement:' +
            props.workspace.id +
            ':' +
            shiftId;
        cashMovementStorageKeyRef.current = storageKey;

        let idempotencyKey: string | undefined =
            cashMovementAttemptsRef.current[storageKey];
        if (!idempotencyKey && typeof window !== 'undefined') {
            try {
                const stored = window.sessionStorage.getItem(storageKey);
                if (stored && /^[A-Za-z0-9._:-]{16,100}$/.test(stored)) {
                    idempotencyKey = stored;
                }
            } catch {
                idempotencyKey = undefined;
            }
        }

        idempotencyKey ??= key();
        cashMovementAttemptsRef.current[storageKey] = idempotencyKey;

        if (typeof window !== 'undefined') {
            try {
                window.sessionStorage.setItem(storageKey, idempotencyKey);
            } catch {
                // In-memory retries remain protected when session storage is blocked.
            }
        }

        return idempotencyKey;
    };

    const clearCashMovementIdempotencyKey = (): void => {
        const storageKey = cashMovementStorageKeyRef.current;
        if (!storageKey) return;

        delete cashMovementAttemptsRef.current[storageKey];
        if (typeof window !== 'undefined') {
            try {
                window.sessionStorage.removeItem(storageKey);
            } catch {
                // The server accepted or confirmed the movement; cleanup is best-effort.
            }
        }
        cashMovementStorageKeyRef.current = null;
    };

    const cashValidationValues = useMemo(() => {
        const current: Record<string, unknown> = {
            'cash.open.financial_account_id': values.financial_account_id ?? '',
            'cash.open.branch_id': values.branch_id ?? '',
            'cash.open.opening_amount': values.opening_amount ?? '',
            'cash.movement.shift_id': values.shift_id ?? '',
            'cash.movement.direction': values.direction ?? 'in',
            'cash.movement.amount': values.amount ?? '',
            'cash.movement.currency': values.currency ?? '',
            'cash.movement.category_id': values.category_id ?? '',
            'cash.movement.reason': values.reason ?? '',
        };

        shifts
            .filter((shift) => shift.status === 'open')
            .forEach((shift) => {
                current[`cash.close.${shift.id}.closing_amount`] =
                    values[`close_${shift.id}`] ?? '';
            });

        return current;
    }, [values, shifts]);

    const cashValidationSchema = useMemo(() => {
        const schema: SmartFormSchema<Record<string, unknown>> = {
            'cash.open.financial_account_id': {
                label: 'حساب صندوق',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'cash.open.branch_id': {
                label: 'شعبه صندوق',
                type: 'number',
                integer: true,
                min: 1,
            },
            'cash.open.opening_amount': {
                label: 'موجودی آغازین',
                type: 'number',
                required: true,
                min: 0,
                decimalPlaces: 4,
            },
            'cash.movement.shift_id': {
                label: 'شیفت باز',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'cash.movement.direction': {
                label: 'نوع گردش صندوق',
                required: true,
                minLength: 2,
                maxLength: 3,
            },
            'cash.movement.amount': {
                label: 'مبلغ گردش صندوق',
                type: 'number',
                required: true,
                min: 0.0001,
                decimalPlaces: 4,
            },
            'cash.movement.currency': {
                label: 'واحد پول',
                required: true,
                minLength: 3,
                maxLength: 3,
            },
            'cash.movement.category_id': {
                label: 'دسته مالی',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'cash.movement.reason': {
                label: 'شرح گردش صندوق',
                maxLength: 180,
            },
        };

        shifts
            .filter((shift) => shift.status === 'open')
            .forEach((shift) => {
                schema[`cash.close.${shift.id}.closing_amount`] = {
                    label: 'موجودی پایان شیفت',
                    type: 'number',
                    required: true,
                    min: 0,
                    decimalPlaces: 4,
                };
            });

        return schema;
    }, [shifts]);

    const cashValidation = useSmartFormValidation(
        cashValidationValues,
        cashValidationSchema,
        locale,
    );

    const operationsValidationValues = useMemo(
        () => ({
            'party.create.name': values.name ?? '',
            'party.create.type': values.type ?? defaultPartyType,
            'party.create.phone': values.phone ?? '',
            'party.create.email': values.email ?? '',
            'party.edit.name': values.edit_party_name ?? '',
            'party.edit.type': values.edit_party_type ?? defaultPartyType,
            'party.edit.phone': values.edit_party_phone ?? '',
            'party.edit.email': values.edit_party_email ?? '',
            'party.edit.expected_revision': values.edit_party_revision ?? '',
            'party.edit.idempotency_key':
                values.edit_party_idempotency_key ?? '',
            'catalog.unit.name': values.unit_name ?? '',
            'catalog.unit.symbol': values.unit_symbol ?? '',
            'catalog.unit.category': values.unit_category ?? 'custom',
            'catalog.unit.ucum_code': values.unit_ucum_code ?? '',
            'catalog.unit.description': values.unit_description ?? '',
            'catalog.unit.factor_to_base': values.unit_factor_to_base ?? '',
            'catalog.conversion.product_id': values.conversion_product_id ?? '',
            'catalog.conversion.from_unit_id':
                values.conversion_from_unit_id ?? '',
            'catalog.conversion.purpose':
                values.conversion_purpose ?? 'purchase',
            'catalog.conversion.factor': values.conversion_factor ?? '',
            'catalog.category.name': values.category_name ?? '',
            'catalog.product.barcode': values.barcode ?? '',
            'catalog.product.name': values.name ?? '',
            'catalog.product.description': values.description ?? '',
            'catalog.product.attributes': Object.values(
                parseAttributes(values.attributes_text ?? ''),
            ),
            'catalog.product.type': values.type ?? 'product',
            'catalog.product.unit_id': values.unit_id ?? '',
            'catalog.product.category_id': values.category_id ?? '',
            'catalog.product.track_inventory': values.track_inventory ?? '1',
            'catalog.product.tracking_mode': values.tracking_mode ?? 'none',
            'catalog.product.requires_expiry_date': values.requires_expiry_date ?? '0',
            'catalog.product.expected_revision': values.expected_revision ?? '',
            'inventory.warehouse.name': values.warehouse_name ?? '',
            'inventory.warehouse.branch_id': values.warehouse_branch_id ?? '',
            'inventory.adjustment.product_id': values.product_id ?? '',
            'inventory.adjustment.warehouse_id': values.warehouse_id ?? '',
            'inventory.adjustment.unit_id': values.adjustment_unit_id ?? '',
            'inventory.adjustment.direction': values.direction ?? 'in',
            'inventory.adjustment.opening_valuation':
                values.opening_valuation ?? '0',
            'inventory.adjustment.quantity': values.quantity ?? '',
            'inventory.adjustment.unit_cost': values.opening_unit_cost ?? '',
            'inventory.adjustment.currency': values.valuation_currency ?? '',
            'inventory.adjustment.reason': values.adjustment_reason ?? '',
            'inventory.transfer.product_id': values.transfer_product_id ?? '',
            'inventory.transfer.unit_id': values.transfer_unit_id ?? '',
            'inventory.transfer.from_warehouse_id':
                values.from_warehouse_id ?? '',
            'inventory.transfer.to_warehouse_id': values.to_warehouse_id ?? '',
            'inventory.transfer.quantity': values.transfer_quantity ?? '',
            'inventory.transfer.reason': values.transfer_reason ?? '',
            'inventory.stocktake.warehouse_id':
                values.stocktake_warehouse_id ?? '',
            'inventory.stocktake.reason': values.stocktake_reason ?? '',
            'inventory.stocktake.items': stocktakeLines,
            'order.party_id': values.party_id ?? '',
            'order.warehouse_id': values.warehouse_id ?? '',
            'order.currency': (
                values.currency ?? props.workspace.currency
            ).toUpperCase(),
            'pos.finalization.financial_account_id': values.pos_account ?? '',
            'order.items': lineItems,
            ...Object.fromEntries(
                (section === 'purchasing'
                    ? []
                    : orders.filter(
                          (order) =>
                              String(order.status) === 'draft' &&
                              scalarString(
                                  order.currency,
                                  props.workspace.currency,
                              ).toUpperCase() !==
                                  String(
                                      props.workspace.currency,
                                  ).toUpperCase(),
                      )
                ).map((order) => [
                    'sales.post.' + order.id + '.exchange_rate',
                    values['sale_post_exchange_rate_' + order.id] ?? '',
                ]),
            ),

            ...Object.fromEntries(
                stocktakeLines.flatMap((line, index) => [
                    [
                        `inventory.stocktake.items.${index}.product_id`,
                        line.product_id,
                    ],
                    [
                        `inventory.stocktake.items.${index}.counted_quantity`,
                        line.counted_quantity,
                    ],
                    [`inventory.stocktake.items.${index}.note`, line.note],
                ]),
            ),
            ...Object.fromEntries(
                lineItems.flatMap((line, index) => {
                    const prefix = 'order.items.' + index + '.';
                    return [
                        [prefix + 'product_id', line.product_id],
                        [prefix + 'unit_id', line.unit_id ?? ''],
                        [prefix + 'quantity', line.quantity ?? ''],
                        [prefix + 'unit_price', line.unit_price ?? ''],
                        [prefix + 'weight_method', line.weight_method ?? ''],
                        [prefix + 'weight_unit', line.weight_unit ?? ''],
                        [prefix + 'gross_weight', line.gross_weight ?? ''],
                        [prefix + 'tare_weight', line.tare_weight ?? ''],
                        [prefix + 'net_weight', line.net_weight ?? ''],
                    ];
                }),
            ),
            ...Object.fromEntries(
                orderItems.flatMap((line) => {
                    const orderId = Number(line.purchase_order_id);
                    if (!Number.isInteger(orderId) || orderId < 1) return [];
                    const inputPrefix = 'receipt_' + orderId + '_' + line.id;
                    const fieldPrefix =
                        'operations.receipt.' + orderId + '.' + line.id + '.';
                    return [
                        [
                            fieldPrefix + 'quantity',
                            values[inputPrefix + '_quantity'] ?? '',
                        ],
                        [
                            fieldPrefix + 'method',
                            values[inputPrefix + '_method'] ?? '',
                        ],
                        [
                            fieldPrefix + 'unit',
                            values[inputPrefix + '_unit'] ?? '',
                        ],
                        [
                            fieldPrefix + 'gross',
                            values[inputPrefix + '_gross'] ?? '',
                        ],
                        [
                            fieldPrefix + 'tare',
                            values[inputPrefix + '_tare'] ?? '',
                        ],
                        [
                            fieldPrefix + 'net',
                            values[inputPrefix + '_net'] ?? '',
                        ],
                    ];
                }),
            ),
            ...Object.fromEntries(
                orderItems.flatMap((line) => {
                    const entries: [string, unknown][] = [];
                    const purchaseOrderId = Number(line.purchase_order_id);
                    if (
                        Number.isInteger(purchaseOrderId) &&
                        purchaseOrderId > 0
                    ) {
                        const available =
                            remainingDecimalAmount(
                                scalarString(line.received_quantity ?? '0'),
                                scalarString(line.returned_quantity ?? '0'),
                            ) ?? '0.0000';
                        const inputPrefix =
                            'purchase_return_quantity_' +
                            purchaseOrderId +
                            '_' +
                            line.id;
                        const fieldPrefix =
                            'operations.purchase-return.' +
                            purchaseOrderId +
                            '.';
                        entries.push([
                            fieldPrefix + line.id + '.quantity',
                            values[inputPrefix] ?? available,
                        ]);
                        entries.push([
                            fieldPrefix + 'reason',
                            values[
                                'purchase_return_reason_' + purchaseOrderId
                            ] ?? '',
                        ]);
                        entries.push([
                            fieldPrefix + 'refund_amount',
                            values[
                                'purchase_return_refund_amount_' +
                                    purchaseOrderId
                            ] ?? '',
                        ]);
                        entries.push([
                            fieldPrefix + 'financial_account_id',
                            values[
                                'purchase_return_account_' + purchaseOrderId
                            ] ?? '',
                        ]);
                        entries.push([
                            fieldPrefix + 'category_id',
                            values[
                                'purchase_return_category_' + purchaseOrderId
                            ] ?? '',
                        ]);
                    }

                    const saleOrderId = Number(line.sale_order_id);
                    if (Number.isInteger(saleOrderId) && saleOrderId > 0) {
                        const available =
                            remainingDecimalAmount(
                                scalarString(line.quantity ?? '0'),
                                scalarString(line.returned_quantity ?? '0'),
                            ) ?? '0.0000';
                        const inputPrefix =
                            'sale_return_quantity_' +
                            saleOrderId +
                            '_' +
                            line.id;
                        const fieldPrefix =
                            'operations.sale-return.' + saleOrderId + '.';
                        entries.push([
                            fieldPrefix + line.id + '.quantity',
                            values[inputPrefix] ?? available,
                        ]);
                        entries.push([
                            fieldPrefix + 'reason',
                            values['sale_return_reason_' + saleOrderId] ?? '',
                        ]);
                        entries.push([
                            fieldPrefix + 'refund_amount',
                            values[
                                'sale_return_refund_amount_' + saleOrderId
                            ] ?? '',
                        ]);
                        entries.push([
                            fieldPrefix + 'financial_account_id',
                            values['sale_return_account_' + saleOrderId] ?? '',
                        ]);
                        entries.push([
                            fieldPrefix + 'category_id',
                            values['sale_return_category_' + saleOrderId] ?? '',
                        ]);
                    }

                    return entries;
                }),
            ),
        }),
        [
            values,
            defaultPartyType,
            stocktakeLines,
            lineItems,
            orderItems,
            orders,
            section,
            props.workspace.currency,
        ],
    );

    const operationsValidationSchema = useMemo(() => {
        const schema: SmartFormSchema<Record<string, unknown>> = {
            'party.create.name': {
                label: 'نام طرف تجاری',
                required: true,
                maxLength: 180,
            },
            'party.create.type': {
                label: 'نوع طرف تجاری',
                required: true,
                minLength: 2,
                maxLength: 8,
            },
            'party.create.phone': {
                label: 'تلفن',
                maxLength: 40,
            },
            'party.create.email': {
                label: 'ایمیل',
                type: 'email',
                maxLength: 190,
            },
            'party.edit.name': {
                label: 'نام طرف تجاری',
                required: true,
                maxLength: 180,
            },
            'party.edit.type': {
                label: 'نوع طرف تجاری',
                required: true,
                minLength: 2,
                maxLength: 8,
            },
            'party.edit.phone': {
                label: 'تلفن',
                maxLength: 40,
            },
            'party.edit.email': {
                label: 'ایمیل',
                type: 'email',
                maxLength: 190,
            },
            'party.edit.expected_revision': {
                label: 'نسخه رکورد',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'party.edit.idempotency_key': {
                label: 'شناسه جلوگیری از ثبت تکراری',
                required: true,
                minLength: 16,
                maxLength: 100,
            },
            'catalog.unit.name': {
                label: 'عنوان واحد',
                required: true,
                maxLength: 32,
            },
            'catalog.unit.symbol': {
                label: 'نماد واحد',
                maxLength: 24,
            },
            'catalog.unit.category': {
                label: 'بُعد واحد',
                required: true,
                minLength: 4,
                maxLength: 9,
            },
            'catalog.unit.ucum_code': {
                label: 'کد UCUM',
                maxLength: 32,
            },
            'catalog.unit.description': {
                label: 'توضیحات واحد',
                maxLength: 1000,
            },
            'catalog.unit.factor_to_base': {
                label: 'ضریب تبدیل به واحد پایه',
                type: 'number',
                min: 0.0001,
                decimalPlaces: 4,
            },
            'catalog.conversion.product_id': {
                label: 'کالا',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'catalog.conversion.from_unit_id': {
                label: 'واحد مبدأ',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'catalog.conversion.purpose': {
                label: 'کاربرد ضریب تبدیل',
                required: true,
                minLength: 3,
                maxLength: 11,
            },
            'catalog.conversion.factor': {
                label: 'ضریب تبدیل',
                type: 'number',
                required: true,
                min: 0.0001,
                decimalPlaces: 4,
            },
            'catalog.category.name': {
                label: 'نام دسته‌بندی',
                required: true,
                maxLength: 120,
            },
            'catalog.product.barcode': {
                label: 'بارکد',
                maxLength: 100,
            },
            'catalog.product.name': {
                label: 'نام کالا یا خدمت',
                required: true,
                maxLength: 180,
            },
            'catalog.product.description': {
                label: 'توضیحات کالا یا خدمت',
                maxLength: 5000,
            },
            'catalog.product.attributes': {
                label: 'ویژگی‌های کالا',
                maxItems: 20,
                maxItemLength: 255,
            },
            'catalog.product.type': {
                label: 'نوع قلم',
                required: true,
                minLength: 7,
                maxLength: 7,
            },
            'catalog.product.unit_id': {
                label: 'واحد پایه موجودی',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'catalog.product.category_id': {
                label: 'دسته‌بندی',
                type: 'number',
                integer: true,
                min: 1,
            },
            'catalog.product.track_inventory': {
                label: 'کنترل موجودی',
                required: true,
                minLength: 1,
                maxLength: 1,
            },
            'catalog.product.tracking_mode': {
                label: 'روش رهگیری موجودی',
                required: true,
                minLength: 3,
                maxLength: 6,
            },
            'catalog.product.requires_expiry_date': {
                label: 'الزام تاریخ انقضا',
                required: true,
                minLength: 1,
                maxLength: 1,
            },
            'catalog.product.expected_revision': {
                label: 'نسخه رکورد کالا',
                type: 'number',
                integer: true,
                required: Boolean(editingProductId),
                min: 1,
            },
            'inventory.warehouse.name': {
                label: 'نام انبار',
                required: true,
                maxLength: 150,
            },
            'inventory.warehouse.branch_id': {
                label: 'شعبه انبار',
                type: 'number',
                integer: true,
                required: !canManage,
                min: 1,
            },
            'inventory.adjustment.product_id': {
                label: 'کالای قابل انبارش',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'inventory.adjustment.warehouse_id': {
                label: 'انبار',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'inventory.adjustment.unit_id': {
                label: 'واحد مقدار',
                type: 'number',
                integer: true,
                required: values.opening_valuation !== '1',
                min: 1,
            },
            'inventory.adjustment.direction': {
                label: 'نوع گردش',
                required: true,
                minLength: 2,
                maxLength: 3,
            },
            'inventory.adjustment.opening_valuation': {
                label: 'روش ورود',
                required: true,
                minLength: 1,
                maxLength: 1,
            },
            'inventory.adjustment.quantity': {
                label: 'مقدار گردش',
                type: 'number',
                required: values.opening_valuation !== '1',
                min: 0.0001,
                decimalPlaces: 4,
            },
            'inventory.adjustment.unit_cost': {
                label: 'بهای واحد',
                type: 'number',
                required: values.opening_valuation === '1',
                min: 0.0001,
                decimalPlaces: 4,
            },
            'inventory.adjustment.currency': {
                label: 'ارز بها',
                required:
                    values.opening_valuation === '1' ||
                    Boolean(values.opening_unit_cost),
                minLength: 3,
                maxLength: 3,
            },
            'inventory.adjustment.reason': {
                label: 'دلیل تعدیل',
                required: true,
                minLength: 3,
                maxLength: 255,
            },
            'inventory.transfer.product_id': {
                label: 'کالا',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'inventory.transfer.unit_id': {
                label: 'واحد مقدار',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'inventory.transfer.from_warehouse_id': {
                label: 'انبار مبدأ',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'inventory.transfer.to_warehouse_id': {
                label: 'انبار مقصد',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
                differentFrom: 'inventory.transfer.from_warehouse_id',
            },
            'inventory.transfer.quantity': {
                label: 'مقدار انتقال',
                type: 'number',
                required: true,
                min: 0.0001,
                decimalPlaces: 4,
            },
            'inventory.transfer.reason': {
                label: 'دلیل انتقال',
                required: true,
                minLength: 3,
                maxLength: 255,
            },
            'inventory.stocktake.warehouse_id': {
                label: 'انبار موجودی‌گیری',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            'inventory.stocktake.reason': {
                label: 'علت موجودی‌گیری',
                required: true,
                minLength: 3,
                maxLength: 255,
            },
            'inventory.stocktake.items': {
                label: 'اقلام موجودی‌گیری',
                required: true,
                minItems: 1,
                maxItems: 100,
                uniqueBy: 'product_id',
            },
        };

        schema['pos.finalization.financial_account_id'] = {
            label: 'حساب دریافت POS',
            type: 'number',
            integer: true,
            required: section === 'pos' && canManageFinancials,
            min: 1,
        };

        (section === 'purchasing'
            ? []
            : orders.filter(
                  (order) =>
                      String(order.status) === 'draft' &&
                      scalarString(
                          order.currency,
                          props.workspace.currency,
                      ).toUpperCase() !==
                          String(props.workspace.currency).toUpperCase(),
              )
        ).forEach((order) => {
            schema['sales.post.' + order.id + '.exchange_rate'] = {
                label: 'نرخ تبدیل سفارش',
                type: 'number',
                required: true,
                min: 0.0001,
                decimalPlaces: 4,
            };
        });

        stocktakeLines.forEach((_, index) => {
            schema[`inventory.stocktake.items.${index}.product_id`] = {
                label: 'کالای موجودی‌گیری',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            };
            schema[`inventory.stocktake.items.${index}.counted_quantity`] = {
                label: 'مقدار شمارش‌شده',
                type: 'number',
                required: true,
                min: 0,
                decimalPlaces: 4,
            };
            schema[`inventory.stocktake.items.${index}.note`] = {
                label: 'یادداشت قلم',
                maxLength: 255,
            };
        });

        schema['order.party_id'] = {
            label: 'طرف تجاری',
            type: 'number',
            integer: true,
            min: 1,
        };
        schema['order.warehouse_id'] = {
            label: 'انبار سند',
            type: 'number',
            integer: true,
            required: true,
            min: 1,
        };
        schema['order.currency'] = {
            label: 'واحد پول',
            required: true,
            minLength: 3,
            maxLength: 3,
        };
        schema['order.items'] = {
            label: 'اقلام سند',
            required: true,
            minItems: 1,
            maxItems: 100,
        };

        lineItems.forEach((line, index) => {
            const prefix = 'order.items.' + index + '.';
            schema[prefix + 'product_id'] = {
                label: 'کالای سند',
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            };
            schema[prefix + 'unit_id'] = {
                label: 'واحد ورود سند',
                type: 'number',
                integer: true,
                min: 1,
            };
            schema[prefix + 'quantity'] = {
                label: 'تعداد یا مقدار',
                type: 'number',
                required: !line.weight_method,
                min: 0.0001,
                decimalPlaces: 4,
            };
            schema[prefix + 'unit_price'] = {
                label: 'قیمت واحد',
                type: 'number',
                required: true,
                min: 0,
                decimalPlaces: 4,
            };
            schema[prefix + 'weight_method'] = {
                label: 'روش ثبت وزن',
                maxLength: 12,
            };
            schema[prefix + 'weight_unit'] = {
                label: 'واحد وزن',
                required: Boolean(line.weight_method),
                minLength: 1,
                maxLength: 12,
            };
            schema[prefix + 'gross_weight'] = {
                label: 'وزن ناخالص',
                type: 'number',
                required: line.weight_method === 'gross_tare',
                min: 0.0001,
                decimalPlaces: 4,
            };
            schema[prefix + 'tare_weight'] = {
                label: 'وزن ظرف یا بسته',
                type: 'number',
                required: line.weight_method === 'gross_tare',
                min: 0,
                decimalPlaces: 4,
            };
            schema[prefix + 'net_weight'] = {
                label: 'وزن خالص',
                type: 'number',
                required: line.weight_method === 'net',
                min: 0.0001,
                decimalPlaces: 4,
            };
        });

        orderItems.forEach((line) => {
            const purchaseOrderId = Number(line.purchase_order_id);
            if (Number.isInteger(purchaseOrderId) && purchaseOrderId > 0) {
                const fieldPrefix =
                    'operations.purchase-return.' + purchaseOrderId + '.';
                const refundAmount = String(
                    values[
                        'purchase_return_refund_amount_' + purchaseOrderId
                    ] ?? '',
                ).trim();
                const available =
                    remainingDecimalAmount(
                        scalarString(line.received_quantity ?? '0'),
                        scalarString(line.returned_quantity ?? '0'),
                    ) ?? '0.0000';

                schema[fieldPrefix + 'reason'] = {
                    label: 'دلیل مرجوعی خرید',
                    required: true,
                    minLength: 2,
                    maxLength: 180,
                };
                schema[fieldPrefix + 'refund_amount'] = {
                    label: 'مبلغ دریافتی از تأمین‌کننده',
                    type: 'number',
                    min: 0.0001,
                    decimalPlaces: 4,
                };
                schema[fieldPrefix + 'financial_account_id'] = {
                    label: 'حساب دریافت برگشت خرید',
                    type: 'number',
                    integer: true,
                    required: Boolean(canManageFinancials && refundAmount),
                    min: 1,
                };
                schema[fieldPrefix + 'category_id'] = {
                    label: 'دسته درآمد برگشت خرید',
                    type: 'number',
                    integer: true,
                    required: Boolean(canManageFinancials && refundAmount),
                    min: 1,
                };
                schema[fieldPrefix + line.id + '.quantity'] = {
                    label: 'مقدار مرجوعی خرید',
                    type: 'number',
                    min: 0,
                    max: Number(available),
                    decimalPlaces: 4,
                };
            }

            const saleOrderId = Number(line.sale_order_id);
            if (Number.isInteger(saleOrderId) && saleOrderId > 0) {
                const fieldPrefix =
                    'operations.sale-return.' + saleOrderId + '.';
                const refundAmount = String(
                    values['sale_return_refund_amount_' + saleOrderId] ?? '',
                ).trim();
                const available =
                    remainingDecimalAmount(
                        scalarString(line.quantity ?? '0'),
                        scalarString(line.returned_quantity ?? '0'),
                    ) ?? '0.0000';

                schema[fieldPrefix + 'reason'] = {
                    label: 'دلیل مرجوعی فروش',
                    required: true,
                    minLength: 2,
                    maxLength: 180,
                };
                schema[fieldPrefix + 'refund_amount'] = {
                    label: 'مبلغ بازپرداخت به مشتری',
                    type: 'number',
                    min: 0.0001,
                    decimalPlaces: 4,
                };
                schema[fieldPrefix + 'financial_account_id'] = {
                    label: 'حساب بازپرداخت فروش',
                    type: 'number',
                    integer: true,
                    required: Boolean(canManageFinancials && refundAmount),
                    min: 1,
                };
                schema[fieldPrefix + 'category_id'] = {
                    label: 'دسته هزینه برگشت فروش',
                    type: 'number',
                    integer: true,
                    required: Boolean(canManageFinancials && refundAmount),
                    min: 1,
                };
                schema[fieldPrefix + line.id + '.quantity'] = {
                    label: 'مقدار برگشت فروش',
                    type: 'number',
                    min: 0,
                    max: Number(available),
                    decimalPlaces: 4,
                };
            }
        });

        orderItems.forEach((line) => {
            const orderId = Number(line.purchase_order_id);
            if (!Number.isInteger(orderId) || orderId < 1) return;

            const inputPrefix = 'receipt_' + orderId + '_' + line.id;
            const fieldPrefix =
                'operations.receipt.' + orderId + '.' + line.id + '.';
            const method = values[inputPrefix + '_method'] ?? '';
            const remaining =
                remainingDecimalAmount(
                    scalarString(line.quantity),
                    scalarString(line.received_quantity ?? '0'),
                ) ?? '0.0000';

            schema[fieldPrefix + 'quantity'] = {
                label: 'مقدار دریافت',
                type: 'number',
                min: 0,
                max: Number(remaining),
                decimalPlaces: 4,
            };
            schema[fieldPrefix + 'method'] = {
                label: 'روش وزن‌کشی',
                maxLength: 12,
            };
            schema[fieldPrefix + 'unit'] = {
                label: 'واحد وزن',
                required: Boolean(method),
                minLength: 1,
                maxLength: 12,
            };
            schema[fieldPrefix + 'gross'] = {
                label: 'وزن ناخالص',
                type: 'number',
                required: method === 'gross_tare',
                min: 0.0001,
                decimalPlaces: 4,
            };
            schema[fieldPrefix + 'tare'] = {
                label: 'وزن ظرف یا بسته',
                type: 'number',
                required: method === 'gross_tare',
                min: 0,
                decimalPlaces: 4,
            };
            schema[fieldPrefix + 'net'] = {
                label: 'وزن خالص',
                type: 'number',
                required: method === 'net',
                min: 0.0001,
                decimalPlaces: 4,
            };
        });

        return schema;
    }, [
        editingProductId,
        values.opening_valuation,
        values.opening_unit_cost,
        canManage,
        canManageFinancials,
        stocktakeLines.length,
        lineItems,
        orderItems,
        orders,
        section,
        values,
    ]);

    const operationsValidation = useSmartFormValidation(
        operationsValidationValues,
        operationsValidationSchema,
        locale,
    );

    const operationFieldError = (
        key: string,
        serverKey: string,
    ): string | undefined => {
        const nestedServerError = Object.entries(operationServerErrors).find(
            ([name]) => name.startsWith(`${serverKey}.`),
        )?.[1];

        return (
            operationServerErrors[serverKey] ??
            nestedServerError ??
            operationsValidation.errors[key]
        );
    };

    const clearOperationFieldError = (key: string, serverKey: string): void => {
        operationsValidation.clearFieldError(key);
        setOperationServerErrors((current) => {
            if (!(serverKey in current)) return current;
            const next = { ...current };
            delete next[serverKey];
            return next;
        });
    };

    const focusOperationFormError = (formId: string): void => {
        window.requestAnimationFrame(() => {
            document
                .querySelector<HTMLElement>(
                    `#${formId} [aria-invalid="true"]:not([disabled])`,
                )
                ?.focus();
        });
    };

    const submitOperationsValidated =
        (
            formId: string,
            fieldKeys: string[],
            path: string,
            build: () => OperationPayload,
            method: 'post' | 'patch' = 'post',
            clearDrafts = true,
            afterSuccess?: () => void,
            confirmMessage?: string,
        ) =>
        (event: FormEvent<HTMLFormElement>) => {
            event.preventDefault();
            if (processingRef.current) return;

            const valid = fieldKeys
                .map((field) => operationsValidation.validateField(field))
                .every(Boolean);

            if (!valid) {
                setFeedbackType('alert');
                setFeedback(translate(locale, 'forms.validation.summary'));
                focusOperationFormError(formId);
                return;
            }

            if (confirmMessage && !window.confirm(confirmMessage)) return;

            setOperationServerErrors({});
            send(path, build(), method, clearDrafts, afterSuccess);
        };

    const cashFieldError = (
        key: string,
        serverKey: string,
    ): string | undefined =>
        cashServerErrors[serverKey] ?? cashValidation.errors[key];

    const clearCashFieldError = (key: string, serverKey: string): void => {
        cashValidation.clearFieldError(key);
        setCashServerErrors((current) => {
            if (!(serverKey in current)) return current;
            const next = { ...current };
            delete next[serverKey];
            return next;
        });
    };

    const focusCashFormError = (formId: string): void => {
        window.requestAnimationFrame(() => {
            document
                .querySelector<HTMLElement>(
                    `#${formId} [aria-invalid="true"]:not([disabled])`,
                )
                ?.focus();
        });
    };

    const submitCashConfirmed =
        (
            formId: string,
            fieldKeys: string[],
            path: string,
            build: () => OperationPayload,
            message: string,
            afterSuccess?: () => void,
        ) =>
        (event: FormEvent<HTMLFormElement>) => {
            event.preventDefault();
            if (!canManageFinancials || processingRef.current) return;

            const valid = fieldKeys
                .map((field) => cashValidation.validateField(field))
                .every(Boolean);

            if (!valid) {
                setFeedbackType('alert');
                setFeedback(translate(locale, 'forms.validation.summary'));
                focusCashFormError(formId);
                return;
            }

            if (!window.confirm(message)) return;
            setCashServerErrors({});
            send(path, build(), 'post', false, afterSuccess);
        };

    const submitConfirmed =
        (
            path: string,
            build: () => OperationPayload,
            message: string,
            afterSuccess?: () => void,
        ) =>
        (event: FormEvent<HTMLFormElement>) => {
            event.preventDefault();
            if (processingRef.current || !window.confirm(message)) return;
            if (afterSuccess) {
                send(path, build(), 'post', false, afterSuccess);
            } else {
                send(path, build(), 'post');
            }
        };

    const closeCashShift = (shiftId: number): void => {
        if (!canManageFinancials || processingRef.current) return;
        const field = `cash.close.${shiftId}.closing_amount`;

        if (!cashValidation.validateField(field)) {
            setFeedbackType('alert');
            setFeedback(translate(locale, 'forms.validation.summary'));
            focusCashFormError(`cash-close-shift-${shiftId}`);
            return;
        }

        if (
            !window.confirm(
                translate(locale, 'operations.cash.confirm.closeShift', {
                    shift: shiftId,
                }),
            )
        )
            return;

        setCashServerErrors({});
        send(
            `/cash-register/shifts/${shiftId}/close`,
            {
                closing_amount: val(`close_${shiftId}`),
                discrepancy_reason: val(`close_reason_${shiftId}`).trim(),
            },
            'post',
            true,
            () =>
                setFeedback(translate(locale, 'operations.cash.result.closed')),
        );
    };

    const availableUnitOptions = rows(records.units).filter(
        (unit) =>
            unit.status === 'active' ||
            Number(unit.id) === Number(val('unit_id')),
    );

    const unitsForProduct = (
        productId: string,
        purpose: string,
        allowAlternates = true,
    ): Row[] => {
        const product = products.find(
            (item) => Number(item.id) === Number(productId),
        );
        if (!product) return [];
        const baseUnitId = scalarString(product.unit_id);
        const allowed = new Set<string>(baseUnitId ? [baseUnitId] : []);

        if (allowAlternates) {
            rows(records.units).forEach((unit) => {
                if (
                    unit.status === 'active' &&
                    scalarString(unit.dimension) !== '' &&
                    scalarString(unit.dimension) ===
                        scalarString(product.unit_dimension) &&
                    unit.factor_to_base !== null &&
                    unit.factor_to_base !== undefined
                ) {
                    allowed.add(String(unit.id));
                }
            });
            rows(records.unitConversions)
                .filter(
                    (conversion) =>
                        Number(conversion.product_id) === Number(product.id) &&
                        conversion.status === 'active' &&
                        (conversion.purpose === purpose ||
                            conversion.purpose === 'all'),
                )
                .forEach((conversion) =>
                    allowed.add(String(conversion.from_unit_id)),
                );
        }

        return rows(records.units).filter(
            (unit) =>
                allowed.has(String(unit.id)) &&
                (unit.status === 'active' || String(unit.id) === baseUnitId),
        );
    };

    const unitSelectOptions = (items: Row[]) =>
        optionRows(
            items.map((unit) => ({
                ...unit,
                name:
                    scalarString(unit.name) +
                    (unit.symbol ? ' (' + scalarString(unit.symbol) + ')' : ''),
            })),
        );
    // Filtering and pagination belong to the server so results are never
    // silently restricted to the currently loaded page.
    const filteredParties = parties;
    const send = (
        path: string,
        data: OperationPayload,
        method: 'post' | 'patch' = 'post',
        clearDrafts = false,
        afterSuccess?: () => void,
    ) => {
        const inventoryWrite = path.startsWith('/inventory/');
        const financePolicyWrite = path === '/sales/discount-policy';
        const discountApprovalWrite =
            /^\/sales\/\d+\/discount-approvals$/.test(path) &&
            (canManage || canManageFinancials);
        const purchaseRefundReversalWrite =
            /^\/purchasing\/\d+\/returns\/\d+\/cash-refund\/reverse$/.test(
                path,
            ) && canManageFinancials;
        const featureKey = [
            [
                path.startsWith('/inventory/adjustments'),
                'operations.inventory.adjustment',
            ],
            [
                path.startsWith('/inventory/transfers'),
                'operations.inventory.transfer',
            ],
            [
                path.startsWith('/inventory/stocktakes'),
                'operations.inventory.stocktake',
            ],
            [
                path.startsWith('/purchasing/') && path.endsWith('/receipts'),
                'operations.purchase.receive',
            ],
            [
                path.startsWith('/purchasing/') && path.endsWith('/returns'),
                'operations.purchase.return',
            ],
            [
                path.startsWith('/sales/') && path.endsWith('/returns'),
                'operations.sale.return',
            ],
            [
                path.startsWith('/sales/') && path.endsWith('/post'),
                'operations.sale.finalize',
            ],
            [
                path.startsWith('/pos/sales/') && path.endsWith('/post'),
                'operations.pos.finalize',
            ],
            [path === '/cash-register/shifts', 'operations.cash.shift.open'],
            [
                path.startsWith('/cash-register/shifts/') &&
                    path.endsWith('/movements'),
                'operations.cash.shift.movement',
            ],
            [
                path.startsWith('/cash-register/shifts/') &&
                    path.endsWith('/close'),
                'operations.cash.shift.close',
            ],
        ].find(([matches]) => matches)?.[1] as string | undefined;
        const cashRegisterWrite =
            section === 'cash-register' && canManageFinancials;
        const allowed =
            canManage ||
            (inventoryWrite && canManageInventory) ||
            cashRegisterWrite ||
            (financePolicyWrite && canManageFinancials) ||
            discountApprovalWrite ||
            purchaseRefundReversalWrite;
        if (!allowed || processingRef.current) return;

        processingRef.current = true;
        setProcessing(true);
        setFeedbackType('status');
        setFeedback(translate(locale, 'operations.result.processing'));
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setFeedbackType('status');
                setFeedback(translate(locale, 'operations.result.saved'));
                setOperationServerErrors({});
                if (featureKey) {
                    recordPlatformFeatureUse('operations', featureKey);
                }
                if (section === 'cash-register') setCashServerErrors({});
                if (clearDrafts) {
                    setValues({});
                    setLineItems([
                        { product_id: '', quantity: '1', unit_price: '' },
                    ]);
                    setSelectedPosPriceList('');
                    setStocktakeLines([
                        {
                            product_id: '',
                            counted_quantity: '',
                            note: '',
                            lot_number: '',
                            serial_numbers_text: '',
                            expires_on: '',
                        },
                    ]);
                    setEditingProductId(null);
                    setEditingCategoryId(null);
                    setEditingUnitId(null);
                    setEditingWarehouseId(null);
                }
                afterSuccess?.();
            },
            onError: (errors: Record<string, string>) => {
                setOperationServerErrors(errors);
                if (section === 'cash-register') {
                    setCashServerErrors(errors);
                }

                const movementAlreadyRecorded =
                    section === 'cash-register' &&
                    errors.idempotency_key?.includes('قبلاً ثبت شده');

                if (movementAlreadyRecorded) {
                    if (featureKey) {
                        recordPlatformFeatureUse('operations', featureKey);
                    }
                    afterSuccess?.();
                    setFeedbackType('status');
                    setFeedback(
                        translate(
                            locale,
                            'operations.cash.result.alreadyRecorded',
                        ),
                    );
                    return;
                }

                setFeedbackType('alert');
                setFeedback(
                    Object.values(errors).join(' · ') ||
                        translate(locale, 'operations.result.validationFailed'),
                );
            },
            onFinish: () => {
                processingRef.current = false;
                setProcessing(false);
            },
        };
        if (method === 'patch') router.patch(base + path, data, options);
        else router.post(base + path, data, options);
    };
    useEffect(() => {
        if (section !== 'pos' || !workspaceId) {
            setStorePriceLists([]);
            setStorePriceListsLoaded(false);
            setSelectedPosPriceList('');
            // Price-list-derived values must not silently become manual prices
            // when leaving POS or switching to a different operations section.
            setLineItems((items) =>
                items.map((item) => ({ ...item, unit_price: '' })),
            );
            return;
        }

        let active = true;
        setStorePriceListsLoaded(false);
        fetch(`/workspaces/${workspaceId}/store-catalog/data`, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (response) => {
                const payload = (await response.json()) as {
                    priceLists?: StorePriceList[];
                    message?: string;
                };
                if (!response.ok)
                    throw new Error(
                        payload.message ?? 'قیمت‌نامه‌ها دریافت نشدند.',
                    );
                if (active)
                    setStorePriceLists(
                        Array.isArray(payload.priceLists)
                            ? payload.priceLists
                            : [],
                    );
            })
            .catch((error: unknown) => {
                if (!active) return;
                setStorePriceLists([]);
                setFeedbackType('alert');
                setFeedback(
                    error instanceof Error
                        ? error.message
                        : 'دریافت قیمت‌نامه‌ها انجام نشد.',
                );
            })
            .finally(() => {
                if (active) setStorePriceListsLoaded(true);
            });

        return () => {
            active = false;
        };
    }, [section, workspaceId]);

    const approveSaleDiscount = (order: Row) => {
        const reason = (discountApprovalReasons[Number(order.id)] ?? '').trim();
        if (reason.length < 5 || reason.length > 255) {
            setFeedbackType('alert');
            setFeedback('شرح تأیید تخفیف باید بین ۵ تا ۲۵۵ نویسه باشد.');
            return;
        }

        send(
            `/sales/${order.id}/discount-approvals`,
            { reason },
            'post',
            false,
            () =>
                setDiscountApprovalReasons((current) => ({
                    ...current,
                    [Number(order.id)]: '',
                })),
        );
    };
    const confirmAndSend = (
        message: string,
        path: string,
        data: OperationPayload,
        method: 'post' | 'patch' = 'post',
        afterSuccess?: () => void,
    ) => {
        if (!window.confirm(message)) return;
        send(path, data, method, afterSuccess === undefined, afterSuccess);
    };
    let primaryPanelSpotlightAssigned = false;
    const panel = (title: string, description: string, children: ReactNode) => {
        const spotlightTarget = primaryPanelSpotlightAssigned
            ? undefined
            : `operations-${section}-primary-task`;
        primaryPanelSpotlightAssigned = true;

        return (
            <Card
                className="operations-panel"
                data-lenya-tour-target={spotlightTarget}
            >
                <CardHeader className="operations-panel-header">
                    <span className="operations-panel-icon" aria-hidden="true">
                        <Layers className="size-5" />
                    </span>
                    <div className="min-w-0 space-y-1">
                        <CardTitle>{title}</CardTitle>
                        <CardDescription>{description}</CardDescription>
                    </div>
                </CardHeader>
                <CardContent className="operations-panel-content">
                    {children}
                </CardContent>
            </Card>
        );
    };
    const optionRows = (source: Row[]) => toOptions(source);
    const inventoryWriteWarehouses = warehouses.filter(
        (warehouse) =>
            warehouse.status === 'active' && canManageWarehouse(warehouse),
    );
    const inventoryWriteBranches = branches.filter(
        (branch) =>
            canManage || inventoryManageBranchIds.includes(Number(branch.id)),
    );
    const transferSourceWarehouse = inventoryWriteWarehouses.find(
        (warehouse) => String(warehouse.id) === val('from_warehouse_id'),
    );
    const isSameBranch = (warehouse: Row) =>
        String(warehouse.branch_id ?? '') ===
        String(transferSourceWarehouse?.branch_id ?? '');
    const transferDestinationOptions = optionRows(
        inventoryWriteWarehouses.filter(
            (warehouse) =>
                String(warehouse.id) !== val('from_warehouse_id') &&
                isSameBranch(warehouse),
        ),
    );
    const openPrerequisiteGuide = (target: OperationsGuideTarget) => {
        setGuideTarget(target);
        setGuideOpen(true);
    };
    const catalogUrl = base + '/catalog';
    const inventoryUrl = base + '/inventory';
    const partiesUrl = base + '/parties';
    const inventoryProducts = products.filter(
        (product) =>
            Boolean(product.track_inventory) && product.status === 'active',
    );
    const activeCatalogItems = products.filter(
        (product) => product.status === 'active',
    );
    const activePartyOptions = parties.filter((party) => {
        if (party.status !== 'active') return false;
        if (section === 'purchasing') return party.type !== 'customer';
        if (section === 'sales' || section === 'pos')
            return party.type !== 'supplier';
        if (section === 'parties' && partyKind === 'customer')
            return party.type !== 'supplier';
        if (section === 'parties' && partyKind === 'supplier')
            return party.type !== 'customer';
        return true;
    });
    const productGuideStep: ManufacturingGuideStep = {
        id: 'operations-product',
        title: 'کالا یا خدمت فعال',
        description: canManage
            ? 'کالا یا خدمت باید در کاتالوگ همین فضای کاری ثبت و فعال شده باشد. برای کالاهای انبارگردانی، کنترل موجودی را نیز فعال کنید.'
            : 'در محدوده دسترسی فعلی کالای قابل استفاده‌ای وجود ندارد. ثبت کالا در کاتالوگ به دسترسی مدیریت عملیات نیاز دارد؛ از مالک یا مدیر فضای کاری بخواهید کالا را ایجاد یا دسترسی لازم را فعال کند.',
        status: activeCatalogItems.length > 0 ? 'ready' : 'missing',
        ...(canManage
            ? { actionLabel: 'رفتن به ساخت کالا', href: catalogUrl }
            : {}),
    };
    const inventoryProductGuideStep: ManufacturingGuideStep = {
        id: 'operations-inventory-product',
        title: 'کالای فعال با کنترل موجودی',
        description: canManage
            ? 'برای ورود، خروج، انتقال یا شمارش موجودی باید کالای فعال با امکان کنترل موجودی در کاتالوگ تعریف شده باشد.'
            : 'کالای قابل انبارگردانی در محدوده دسترسی شما وجود ندارد. ثبت کالا و فعال‌کردن کنترل موجودی به دسترسی مدیریت کاتالوگ نیاز دارد.',
        status: inventoryProducts.length > 0 ? 'ready' : 'missing',
        ...(canManage
            ? { actionLabel: 'رفتن به ساخت کالای انبارگردانی', href: catalogUrl }
            : {}),
    };
    const warehouseGuideStep: ManufacturingGuideStep = {
        id: 'operations-warehouse',
        title: 'انبار فعال و قابل مدیریت',
        description: canManageInventory
            ? 'انبار باید فعال و در محدوده شعب مجاز شما باشد. ثبت ورود، خروج، انتقال و موجودی‌گیری از همین بخش انجام می‌شود.'
            : 'انبار قابل مدیریت در محدوده شما در دسترس نیست. برای ساخت انبار یا ثبت گردش موجودی، از مالک فضای کاری بخواهید دسترسی مدیریت موجودی را فعال کند.',
        status: inventoryWriteWarehouses.length > 0 ? 'ready' : 'missing',
        ...(canManageInventory
            ? { actionLabel: 'ساخت یا بررسی انبار', href: inventoryUrl }
            : {}),
    };
    const branchGuideStep: ManufacturingGuideStep = {
        id: 'operations-branch',
        title: 'شعبه مجاز برای انبار',
        description: canManage
            ? 'انبار شعبه‌ای باید به یک شعبه فعال همین فضای کاری متصل شود. شعبه را از بخش مدیریت شعب ایجاد یا فعال کنید.'
            : 'برای ثبت انبار به یک شعبه اختصاص‌یافته نیاز است، اما شعبه‌ای در محدوده دسترسی فعلی شما موجود نیست. مالک یا مدیر فضای کاری باید شعبه را ایجاد کند یا دسترسی شما را به آن بدهد.',
        status: inventoryWriteBranches.length > 0 ? 'ready' : 'missing',
        ...(canManage
            ? {
                  actionLabel: 'مدیریت شعب',
                  href: '/workspaces/' + workspaceId + '/branches',
              }
            : {}),
    };
    const partyGuideStep: ManufacturingGuideStep = {
        id: 'operations-party',
        title: section === 'purchasing' ? 'تأمین‌کننده فعال' : 'مشتری فعال',
        description: canManage
            ? 'طرف تجاری را در دفتر طرف‌حساب‌های همین فضای کاری ثبت کنید و نوع آن را متناسب با نقش مورد استفاده انتخاب کنید.'
            : 'طرف تجاری قابل استفاده‌ای در محدوده دسترسی شما وجود ندارد. ثبت یا فعال‌سازی طرف تجاری به دسترسی مدیریت نیاز دارد.',
        status: activePartyOptions.length > 0 ? 'ready' : 'missing',
        ...(canManage
            ? { actionLabel: 'رفتن به دفتر طرف‌حساب‌ها', href: partiesUrl }
            : {}),
    };
    const transferWarehouseGuideStep: ManufacturingGuideStep = {
        id: 'transfer-destination-warehouse',
        title: 'انبار مقصد در همان شعبه',
        description:
            'انتقال موجودی فقط بین دو انبار فعال و قابل مدیریت در یک شعبه انجام می‌شود. برای تکمیل انتقال، یک انبار مقصد دیگر در همان شعبه انتخاب کنید یا بسازید.',
        status: transferDestinationOptions.length > 0 ? 'ready' : 'missing',
        ...(canManageInventory
            ? { actionLabel: 'ساخت انبار مقصد', href: inventoryUrl }
            : {}),
    };
    const guideDefinitions: Record<
        OperationsGuideTarget,
        {
            title: string;
            description: string;
            steps: ManufacturingGuideStep[];
            footerNote: string;
        }
    > = {
        product: {
            title: 'ابتدا کالا را در کاتالوگ تعریف کنید',
            description:
                'برای ادامه این عملیات، کالای فعال و قابل ردیابی باید در همین فضای کاری وجود داشته باشد. وضعیت پیش‌نیاز و مسیر ثبت آن را در ادامه ببینید.',
            steps: [productGuideStep],
            footerNote:
                'پس از ثبت کالا، به همین بخش برگردید. کالاهای غیرقابل‌ردیابی یا غیرفعال در عملیات انبار و تولید قابل انتخاب نیستند.',
        },
        warehouse: {
            title: 'ابتدا انبار قابل استفاده را آماده کنید',
            description:
                'این عملیات به یک انبار فعال و در محدوده دسترسی شما نیاز دارد. در صفحه انبار می‌توانید انبار جدید بسازید و سپس گردش موجودی را ثبت کنید.',
            steps: [warehouseGuideStep],
            footerNote:
                'برای تولید، مصرف مواد را از مسیر سفارش تولید ثبت کنید تا ارتباط خروج انبار با WIP و تاریخچه سفارش حفظ شود.',
        },
        'inventory-product': {
            title: 'ابتدا کالای قابل انبارگردانی را تعریف کنید',
            description:
                'در فهرست فعلی کالای فعال با کنترل موجودی وجود ندارد. چنین کالایی برای ثبت گردش ورود و خروج، انتقال و موجودی‌گیری لازم است.',
            steps: [inventoryProductGuideStep],
            footerNote:
                'در ساخت کالا، نوع قلم را «کالا» و کنترل موجودی را فعال کنید. خدمت یا کالای بدون کنترل موجودی در گردش انبار نمایش داده نمی‌شود.',
        },
        stock: {
            title: 'پیش‌نیازهای ثبت ورود و خروج موجودی کامل نیست',
            description:
                'ثبت گردش موجودی به کالای قابل کنترل و انبار فعال نیاز دارد. موارد ناقص را تکمیل کنید و سپس ورود، خروج، انتقال یا موجودی‌گیری را ثبت کنید.',
            steps: [inventoryProductGuideStep, warehouseGuideStep],
            footerNote:
                'فقط ورود و خروج واقعی را ثبت کنید. مصرف مواد تولیدی باید از مسیر سفارش تولید و رسید محصول نهایی از فرم رسید همان سفارش انجام شود.',
        },
        'transfer-warehouse': {
            title: 'برای انتقال، انبار مقصد در دسترس نیست',
            description:
                'سامانه مقصد را از میان انبارهای فعال همان شعبه انتخاب می‌کند. انبارهای شعبه دیگر در این انتقال نمایش داده نمی‌شوند.',
            steps: [transferWarehouseGuideStep],
            footerNote:
                'اگر فقط یک انبار دارید، انبار دوم را با همان شعبه ثبت کنید؛ انتقال بین شعب مختلف در این فرم مجاز نیست.',
        },
        party: {
            title: 'طرف تجاری موردنیاز هنوز ثبت نشده است',
            description:
                'برای ثبت سند خرید یا فروش، ابتدا طرف تجاری مناسب را در همین فضای کاری تعریف و فعال کنید.',
            steps: [partyGuideStep],
            footerNote:
                'برای خرید، نقش تأمین‌کننده و برای فروش، نقش مشتری لازم است. رکوردهای فضای کاری دیگر در این فهرست نمایش داده نمی‌شوند.',
        },
        branch: {
            title: 'برای ساخت انبار، شعبهٔ مجاز لازم است',
            description:
                'این فرم برای کاربران شعبه‌ای به انتخاب شعبه نیاز دارد. اگر هنوز شعبه‌ای ندارید یا در فهرست شما نمایش داده نمی‌شود، ابتدا آن را در محدوده فضای کاری آماده کنید.',
            steps: [branchGuideStep],
            footerNote:
                'دسترسی شعبه‌ای را نمی‌توان از این پنجره دور زد. در صورت نداشتن مجوز مدیریت شعب، از مالک فضای کاری بخواهید دسترسی مناسب را فراهم کند.',
        },
    };
    const guideContent =
        guideTarget === null ? null : guideDefinitions[guideTarget];

    const orderLines = (orderId: unknown) =>
        orderItems.filter(
            (line) =>
                Number(
                    line[
                        section === 'purchasing'
                            ? 'purchase_order_id'
                            : 'sale_order_id'
                    ],
                ) === Number(orderId),
        );
    const selectedPosWarehouse = warehouses.find(
        (warehouse) => Number(warehouse.id) === Number(val('warehouse_id')),
    );
    const localDate = new Date();
    const today = [
        localDate.getFullYear(),
        String(localDate.getMonth() + 1).padStart(2, '0'),
        String(localDate.getDate()).padStart(2, '0'),
    ].join('-');
    const availablePosPriceLists = storePriceLists.filter(
        (list) =>
            list.status === 'active' &&
            list.currency ===
                val('currency', props.workspace.currency).toUpperCase() &&
            (list.branchId === null ||
                list.branchId ===
                    Number(selectedPosWarehouse?.branch_id ?? -1)) &&
            (!list.validFrom || list.validFrom <= today) &&
            (!list.validUntil || list.validUntil >= today),
    );
    const selectedPosPriceListRecord = availablePosPriceLists.find(
        (list) => String(list.id) === selectedPosPriceList,
    );
    const selectedPosPriceMap = selectedPosPriceListRecord
        ? Object.fromEntries(
              selectedPosPriceListRecord.items.map((item) => [
                  item.productId,
                  item.unitPrice,
              ]),
          )
        : null;

    const content = (() => {
        if (section === 'parties')
            return (
                <>
                    {panel(
                        partyKind === 'customer'
                            ? 'ثبت مشتری'
                            : partyKind === 'supplier'
                              ? 'ثبت تأمین‌کننده'
                              : 'ثبت طرف تجاری',
                        partyKind === 'customer'
                            ? 'ثبت اطلاعات مشتری در محدوده همین فضای کاری.'
                            : partyKind === 'supplier'
                              ? 'ثبت اطلاعات تأمین‌کننده در محدوده همین فضای کاری.'
                              : 'مشتری و تأمین‌کننده در محدوده همین فضای کاری.',
                        <form
                            id="operations-party-create-form"
                            noValidate
                            onSubmit={submitOperationsValidated(
                                'operations-party-create-form',
                                [
                                    'party.create.name',
                                    'party.create.type',
                                    'party.create.phone',
                                    'party.create.email',
                                ],
                                '/parties',
                                () => ({
                                    ...values,
                                    type: val('type', defaultPartyType),
                                }),
                            )}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <p
                                id="operations-party-create-guidance"
                                role="note"
                                className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground md:col-span-3"
                            >
                                {translate(
                                    locale,
                                    'operations.parties.formHint',
                                )}
                            </p>
                            <Field
                                id="party-create-name"
                                label="نام"
                                value={val('name')}
                                onChange={(value) => {
                                    set('name', value);
                                    clearOperationFieldError(
                                        'party.create.name',
                                        'name',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'party.create.name',
                                    )
                                }
                                error={operationFieldError(
                                    'party.create.name',
                                    'name',
                                )}
                                required
                                describedBy="operations-party-create-guidance"
                            />
                            <SelectField
                                id="party-create-type"
                                label="نوع"
                                value={val('type', defaultPartyType)}
                                onChange={(value) => {
                                    set('type', value);
                                    clearOperationFieldError(
                                        'party.create.type',
                                        'type',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'party.create.type',
                                    )
                                }
                                error={operationFieldError(
                                    'party.create.type',
                                    'type',
                                )}
                                options={[
                                    { value: 'customer', label: 'مشتری' },
                                    { value: 'supplier', label: 'تأمین‌کننده' },
                                    { value: 'both', label: 'هر دو' },
                                ]}
                                describedBy="operations-party-create-guidance"
                            />
                            <Field
                                id="party-create-phone"
                                label="تلفن"
                                value={val('phone')}
                                onChange={(value) => {
                                    set('phone', value);
                                    clearOperationFieldError(
                                        'party.create.phone',
                                        'phone',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'party.create.phone',
                                    )
                                }
                                error={operationFieldError(
                                    'party.create.phone',
                                    'phone',
                                )}
                                describedBy="operations-party-create-guidance"
                            />
                            <Field
                                id="party-create-email"
                                label="ایمیل"
                                type="email"
                                value={val('email')}
                                onChange={(value) => {
                                    set('email', value);
                                    clearOperationFieldError(
                                        'party.create.email',
                                        'email',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'party.create.email',
                                    )
                                }
                                error={operationFieldError(
                                    'party.create.email',
                                    'email',
                                )}
                                describedBy="operations-party-create-guidance"
                            />
                            <Button
                                type="submit"
                                className="self-end"
                                disabled={!canManage || processing}
                            >
                                {partyKind === 'customer'
                                    ? 'ثبت مشتری'
                                    : partyKind === 'supplier'
                                      ? 'ثبت تأمین‌کننده'
                                      : 'ثبت طرف تجاری'}
                            </Button>
                        </form>,
                    )}
                    {panel(
                        partyTitle,
                        'جست‌وجو در نتایج صفحه جاری؛ صفحه‌بندی از سرور.',
                        <>
                            {partyKind && (
                                <p
                                    role="status"
                                    aria-live="polite"
                                    className="mb-3 rounded-lg border border-dashed p-3 text-sm text-muted-foreground"
                                >
                                    فهرست با فیلتر نوع، جست‌وجو و صفحه‌بندی سمت
                                    سرور بارگذاری می‌شود. رکوردهای «هر دو» در هر
                                    دو فهرست مشتریان و تأمین‌کنندگان نمایش داده
                                    می‌شوند.
                                </p>
                            )}
                            <div
                                role="group"
                                aria-label={
                                    partyKind === 'customer'
                                        ? 'فیلترهای مشتریان'
                                        : partyKind === 'supplier'
                                          ? 'فیلترهای تأمین‌کنندگان'
                                          : 'فیلترهای طرف‌های تجاری'
                                }
                                className="space-y-2"
                            >
                                <form
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        router.get(
                                            partyListUrl,
                                            {
                                                search: query,
                                                status: val(
                                                    'party_status',
                                                    props.filters?.status ?? '',
                                                ),
                                            },
                                            {
                                                preserveState: true,
                                                preserveScroll: true,
                                                replace: true,
                                            },
                                        );
                                    }}
                                    className="flex flex-wrap items-end gap-2"
                                >
                                    <div className="min-w-[220px] flex-1">
                                        <Input
                                            aria-label="جست‌وجوی طرف تجاری"
                                            className="focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            value={query}
                                            onChange={(e) =>
                                                setQuery(e.target.value)
                                            }
                                            placeholder="جست‌وجوی نام، کد یا تلفن..."
                                        />
                                    </div>
                                    <div className="min-w-[150px]">
                                        <SelectField
                                            label="وضعیت"
                                            value={val(
                                                'party_status',
                                                props.filters?.status ?? '',
                                            )}
                                            onChange={(v) =>
                                                set('party_status', v)
                                            }
                                            options={[
                                                {
                                                    value: 'active',
                                                    label: 'فعال',
                                                },
                                                {
                                                    value: 'inactive',
                                                    label: 'غیرفعال',
                                                },
                                            ]}
                                        />
                                    </div>
                                    <Button type="submit" variant="outline">
                                        جست‌وجو
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={
                                            !query.trim() &&
                                            !val(
                                                'party_status',
                                                props.filters?.status ?? '',
                                            )
                                        }
                                        onClick={() => {
                                            setQuery('');
                                            set('party_status', '');
                                            router.get(
                                                partyListUrl,
                                                { search: '', status: '' },
                                                {
                                                    preserveState: true,
                                                    preserveScroll: true,
                                                    replace: true,
                                                },
                                            );
                                        }}
                                    >
                                        پاک‌کردن جست‌وجو و فیلترها
                                    </Button>
                                </form>
                            </div>
                            <p
                                aria-live="polite"
                                aria-atomic="true"
                                className="text-sm text-muted-foreground"
                            >
                                نمایش {parties.length} از {partyTotal} طرف تجاری
                            </p>
                            {editingPartyId !== null
                                ? panel(
                                      'ویرایش طرف تجاری',
                                      'تغییرات با کنترل نسخه و کلید جلوگیری از ثبت تکراری در سرور ذخیره می‌شوند.',
                                      <form
                                          id="operations-party-edit-form"
                                          noValidate
                                          onSubmit={submitOperationsValidated(
                                              'operations-party-edit-form',
                                              [
                                                  'party.edit.name',
                                                  'party.edit.type',
                                                  'party.edit.phone',
                                                  'party.edit.email',
                                                  'party.edit.expected_revision',
                                                  'party.edit.idempotency_key',
                                              ],
                                              `/parties/${editingPartyId}`,
                                              () => ({
                                                  name: val('edit_party_name'),
                                                  type: val('edit_party_type'),
                                                  phone: val(
                                                      'edit_party_phone',
                                                  ),
                                                  email: val(
                                                      'edit_party_email',
                                                  ),
                                                  expected_revision: Number(
                                                      val(
                                                          'edit_party_revision',
                                                      ),
                                                  ),
                                                  idempotency_key: val(
                                                      'edit_party_idempotency_key',
                                                  ),
                                              }),
                                              'patch',
                                              false,
                                              () => {
                                                  setEditingPartyId(null);
                                                  setValues({});
                                              },
                                          )}
                                          className="grid gap-3 md:grid-cols-3"
                                      >
                                          <p
                                              id="operations-party-edit-guidance"
                                              role="note"
                                              className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground md:col-span-3"
                                          >
                                              {translate(
                                                  locale,
                                                  'operations.parties.formHint',
                                              )}
                                          </p>
                                          <Field
                                              id="party-edit-name"
                                              label="نام"
                                              value={val('edit_party_name')}
                                              onChange={(value) => {
                                                  set('edit_party_name', value);
                                                  clearOperationFieldError(
                                                      'party.edit.name',
                                                      'name',
                                                  );
                                              }}
                                              onBlur={() =>
                                                  operationsValidation.validateField(
                                                      'party.edit.name',
                                                  )
                                              }
                                              error={operationFieldError(
                                                  'party.edit.name',
                                                  'name',
                                              )}
                                              required
                                              describedBy="operations-party-edit-guidance"
                                          />
                                          <SelectField
                                              id="party-edit-type"
                                              label="نوع"
                                              value={val(
                                                  'edit_party_type',
                                                  defaultPartyType,
                                              )}
                                              onChange={(value) => {
                                                  set('edit_party_type', value);
                                                  clearOperationFieldError(
                                                      'party.edit.type',
                                                      'type',
                                                  );
                                              }}
                                              onBlur={() =>
                                                  operationsValidation.validateField(
                                                      'party.edit.type',
                                                  )
                                              }
                                              error={operationFieldError(
                                                  'party.edit.type',
                                                  'type',
                                              )}
                                              options={[
                                                  {
                                                      value: 'customer',
                                                      label: 'مشتری',
                                                  },
                                                  {
                                                      value: 'supplier',
                                                      label: 'تأمین‌کننده',
                                                  },
                                                  {
                                                      value: 'both',
                                                      label: 'هر دو',
                                                  },
                                              ]}
                                              describedBy="operations-party-edit-guidance"
                                          />
                                          <Field
                                              id="party-edit-phone"
                                              label="تلفن"
                                              value={val('edit_party_phone')}
                                              onChange={(value) => {
                                                  set(
                                                      'edit_party_phone',
                                                      value,
                                                  );
                                                  clearOperationFieldError(
                                                      'party.edit.phone',
                                                      'phone',
                                                  );
                                              }}
                                              onBlur={() =>
                                                  operationsValidation.validateField(
                                                      'party.edit.phone',
                                                  )
                                              }
                                              error={operationFieldError(
                                                  'party.edit.phone',
                                                  'phone',
                                              )}
                                              describedBy="operations-party-edit-guidance"
                                          />
                                          <Field
                                              id="party-edit-email"
                                              label="ایمیل"
                                              type="email"
                                              value={val('edit_party_email')}
                                              onChange={(value) => {
                                                  set(
                                                      'edit_party_email',
                                                      value,
                                                  );
                                                  clearOperationFieldError(
                                                      'party.edit.email',
                                                      'email',
                                                  );
                                              }}
                                              onBlur={() =>
                                                  operationsValidation.validateField(
                                                      'party.edit.email',
                                                  )
                                              }
                                              error={operationFieldError(
                                                  'party.edit.email',
                                                  'email',
                                              )}
                                              describedBy="operations-party-edit-guidance"
                                          />
                                          <div className="flex flex-wrap items-end gap-2">
                                              <Button
                                                  type="submit"
                                                  disabled={
                                                      !canManage || processing
                                                  }
                                              >
                                                  ذخیره تغییرات
                                              </Button>
                                              <Button
                                                  type="button"
                                                  variant="outline"
                                                  disabled={processing}
                                                  onClick={() => {
                                                      setEditingPartyId(null);
                                                      setValues({});
                                                      setOperationServerErrors(
                                                          {},
                                                      );
                                                      operationsValidation.clearErrors();
                                                  }}
                                              >
                                                  انصراف
                                              </Button>
                                          </div>
                                      </form>,
                                  )
                                : null}
                            <DataTable
                                data={filteredParties}
                                empty="طرف تجاری ثبت نشده است."
                                columns={[
                                    { key: 'name', label: 'نام' },
                                    { key: 'code', label: 'کد' },
                                    { key: 'type', label: 'نوع' },
                                    { key: 'phone', label: 'تلفن' },
                                    { key: 'email', label: 'ایمیل' },
                                    {
                                        key: 'status',
                                        label: 'وضعیت',
                                        render: (row) => (
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        !canManage || processing
                                                    }
                                                    onClick={() => {
                                                        setEditingPartyId(
                                                            Number(row.id),
                                                        );
                                                        setValues(
                                                            (current) => ({
                                                                ...current,
                                                                edit_party_name:
                                                                    scalarString(
                                                                        row.name,
                                                                    ),
                                                                edit_party_type:
                                                                    scalarString(
                                                                        row.type,
                                                                        defaultPartyType,
                                                                    ),
                                                                edit_party_phone:
                                                                    scalarString(
                                                                        row.phone,
                                                                    ),
                                                                edit_party_email:
                                                                    scalarString(
                                                                        row.email,
                                                                    ),
                                                                edit_party_revision:
                                                                    scalarString(
                                                                        row.revision ??
                                                                            1,
                                                                    ),
                                                                edit_party_idempotency_key:
                                                                    key(),
                                                            }),
                                                        );
                                                    }}
                                                >
                                                    ویرایش
                                                </Button>
                                                <Badge
                                                    variant={
                                                        row.status === 'active'
                                                            ? 'default'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {display(row.status)}
                                                </Badge>
                                                {canManage ? (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={processing}
                                                        onClick={() => {
                                                            setBarcodeManagerProductId(
                                                                Number(row.id),
                                                            );
                                                            setBarcodeManagerProductName(
                                                                display(
                                                                    row.name,
                                                                ),
                                                            );
                                                        }}
                                                    >
                                                        شناسه‌ها
                                                    </Button>
                                                ) : null}
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        !canManage || processing
                                                    }
                                                    onClick={() =>
                                                        confirmAndSend(
                                                            row.status ===
                                                                'active'
                                                                ? `طرف تجاری «${display(row.name)}» غیرفعال شود؟`
                                                                : `طرف تجاری «${display(row.name)}» دوباره فعال شود؟`,
                                                            `/parties/${row.id}/status`,
                                                            {
                                                                status:
                                                                    row.status ===
                                                                    'active'
                                                                        ? 'inactive'
                                                                        : 'active',
                                                            },
                                                            'patch',
                                                        )
                                                    }
                                                >
                                                    تغییر
                                                </Button>
                                            </div>
                                        ),
                                    },
                                ]}
                            />
                            <Pager value={records.parties} />
                        </>,
                    )}
                </>
            );
        if (section === 'catalog')
            return (
                <>
                    {panel(
                        'مدیریت واحدهای اندازه‌گیری',
                        'واحدها در این فضای کاری نگهداری می‌شوند. واحدهای استاندارد سیستم قابل ویرایش یا حذف نیستند و برای بسته‌بندی ضریب عمومی تعریف نمی‌شود.',
                        <>
                            <form
                                id="operations-unit-form"
                                noValidate
                                onSubmit={submitOperationsValidated(
                                    'operations-unit-form',
                                    [
                                        'catalog.unit.name',
                                        'catalog.unit.symbol',
                                        'catalog.unit.category',
                                        'catalog.unit.ucum_code',
                                        'catalog.unit.description',
                                        'catalog.unit.factor_to_base',
                                    ],
                                    editingUnitId
                                        ? '/catalog/units/' + editingUnitId
                                        : '/catalog/units',
                                    () => ({
                                        name: val('unit_name'),
                                        symbol: val('unit_symbol') || null,
                                        category: val(
                                            'unit_category',
                                            'custom',
                                        ),
                                        ucum_code:
                                            val('unit_ucum_code') || null,
                                        description:
                                            val('unit_description') || null,
                                        factor_to_base:
                                            val('unit_factor_to_base') || null,
                                    }),
                                    editingUnitId ? 'patch' : 'post',
                                    true,
                                    () => setEditingUnitId(null),
                                )}
                                className="grid animate-in gap-3 duration-300 fade-in slide-in-from-top-1 md:grid-cols-3"
                            >
                                <p
                                    id="operations-catalog-unit-guidance"
                                    role="note"
                                    className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground md:col-span-3"
                                >
                                    {translate(
                                        locale,
                                        'operations.catalog.unitFormHint',
                                    )}
                                </p>
                                <Field
                                    id="catalog-unit-name"
                                    label="عنوان واحد"
                                    value={val('unit_name')}
                                    onChange={(value) => {
                                        set('unit_name', value);
                                        clearOperationFieldError(
                                            'catalog.unit.name',
                                            'name',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.unit.name',
                                        )
                                    }
                                    error={operationFieldError(
                                        'catalog.unit.name',
                                        'name',
                                    )}
                                    required
                                    describedBy="operations-catalog-unit-guidance"
                                />
                                <Field
                                    id="catalog-unit-symbol"
                                    label="نماد یا اختصار"
                                    value={val('unit_symbol')}
                                    onChange={(value) => {
                                        set('unit_symbol', value);
                                        clearOperationFieldError(
                                            'catalog.unit.symbol',
                                            'symbol',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.unit.symbol',
                                        )
                                    }
                                    error={operationFieldError(
                                        'catalog.unit.symbol',
                                        'symbol',
                                    )}
                                    placeholder="مثلاً kg"
                                    describedBy="operations-catalog-unit-guidance"
                                />
                                <SelectField
                                    id="catalog-unit-category"
                                    label="دسته‌بندی / بُعد"
                                    value={val('unit_category', 'custom')}
                                    onChange={(value) => {
                                        set('unit_category', value);
                                        set('unit_factor_to_base', '');
                                        set('unit_ucum_code', '');
                                        clearOperationFieldError(
                                            'catalog.unit.category',
                                            'category',
                                        );
                                        clearOperationFieldError(
                                            'catalog.unit.factor_to_base',
                                            'factor_to_base',
                                        );
                                        clearOperationFieldError(
                                            'catalog.unit.ucum_code',
                                            'ucum_code',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.unit.category',
                                        )
                                    }
                                    error={operationFieldError(
                                        'catalog.unit.category',
                                        'category',
                                    )}
                                    options={[
                                        { value: 'mass', label: 'وزن / جرم' },
                                        { value: 'count', label: 'شمارشی' },
                                        {
                                            value: 'packaging',
                                            label: 'بسته‌بندی',
                                        },
                                        { value: 'volume', label: 'حجم' },
                                        { value: 'length', label: 'طول' },
                                        { value: 'area', label: 'سطح' },
                                        {
                                            value: 'custom',
                                            label: 'محلی / بدون تبدیل عمومی',
                                        },
                                    ]}
                                    describedBy="operations-catalog-unit-guidance"
                                />
                                <Field
                                    id="catalog-unit-factor"
                                    label="ضریب نسبت به واحد پایه"
                                    value={val('unit_factor_to_base')}
                                    onChange={(value) => {
                                        set('unit_factor_to_base', value);
                                        clearOperationFieldError(
                                            'catalog.unit.factor_to_base',
                                            'factor_to_base',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.unit.factor_to_base',
                                        )
                                    }
                                    error={operationFieldError(
                                        'catalog.unit.factor_to_base',
                                        'factor_to_base',
                                    )}
                                    placeholder="مثلاً 1000؛ برای فیزیکی‌ها"
                                    describedBy="operations-catalog-unit-guidance"
                                />
                                <Field
                                    id="catalog-unit-ucum"
                                    label="کد UCUM (اختیاری)"
                                    value={val('unit_ucum_code')}
                                    onChange={(value) => {
                                        set('unit_ucum_code', value);
                                        clearOperationFieldError(
                                            'catalog.unit.ucum_code',
                                            'ucum_code',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.unit.ucum_code',
                                        )
                                    }
                                    error={operationFieldError(
                                        'catalog.unit.ucum_code',
                                        'ucum_code',
                                    )}
                                    placeholder="فقط کد معتبر و هم‌بُعد"
                                    describedBy="operations-catalog-unit-guidance"
                                />
                                <Field
                                    id="catalog-unit-description"
                                    label="توضیحات (اختیاری)"
                                    value={val('unit_description')}
                                    onChange={(value) => {
                                        set('unit_description', value);
                                        clearOperationFieldError(
                                            'catalog.unit.description',
                                            'description',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.unit.description',
                                        )
                                    }
                                    error={operationFieldError(
                                        'catalog.unit.description',
                                        'description',
                                    )}
                                    describedBy="operations-catalog-unit-guidance"
                                />
                                <div className="flex items-end gap-2">
                                    <Button
                                        type="submit"
                                        disabled={!canManage || processing}
                                    >
                                        {editingUnitId
                                            ? 'ذخیره واحد'
                                            : 'ثبت واحد'}
                                    </Button>
                                    {editingUnitId ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => {
                                                setEditingUnitId(null);
                                                setValues({});
                                                operationsValidation.clearErrors();
                                                setOperationServerErrors({});
                                            }}
                                        >
                                            انصراف
                                        </Button>
                                    ) : null}
                                </div>
                            </form>
                            <div className="grid gap-3 md:grid-cols-2">
                                <Field
                                    label="جست‌وجوی واحدها"
                                    value={val('unit_search')}
                                    onChange={(v) => set('unit_search', v)}
                                    placeholder="عنوان، نماد، کد یا UCUM"
                                />
                                <SelectField
                                    label="فیلتر دسته‌بندی"
                                    value={val('unit_category_filter', 'all')}
                                    onChange={(v) =>
                                        set('unit_category_filter', v)
                                    }
                                    options={[
                                        { value: 'all', label: 'همه دسته‌ها' },
                                        { value: 'mass', label: 'وزن / جرم' },
                                        { value: 'count', label: 'شمارشی' },
                                        {
                                            value: 'packaging',
                                            label: 'بسته‌بندی',
                                        },
                                        { value: 'volume', label: 'حجم' },
                                        { value: 'length', label: 'طول' },
                                        { value: 'area', label: 'سطح' },
                                        { value: 'custom', label: 'محلی' },
                                    ]}
                                />
                            </div>
                            <DataTable
                                data={rows(records.units)
                                    .filter((unit) => {
                                        const query = val('unit_search')
                                            .trim()
                                            .toLocaleLowerCase();
                                        const category = val(
                                            'unit_category_filter',
                                            'all',
                                        );
                                        const matchesQuery =
                                            query === '' ||
                                            [
                                                unit.name,
                                                unit.symbol,
                                                unit.code,
                                                unit.ucum_code,
                                                unit.category,
                                            ].some((value) =>
                                                scalarString(value)
                                                    .toLocaleLowerCase()
                                                    .includes(query),
                                            );
                                        return (
                                            matchesQuery &&
                                            (category === 'all' ||
                                                String(unit.category) ===
                                                    category)
                                        );
                                    })
                                    .sort(
                                        (a, b) =>
                                            String(a.category).localeCompare(
                                                String(b.category),
                                            ) ||
                                            String(a.name).localeCompare(
                                                String(b.name),
                                            ),
                                    )}
                                empty="واحدی مطابق جست‌وجو پیدا نشد."
                                columns={[
                                    { key: 'name', label: 'عنوان' },
                                    { key: 'symbol', label: 'نماد' },
                                    {
                                        key: 'category',
                                        label: 'دسته',
                                        render: (row) =>
                                            ({
                                                mass: 'وزن / جرم',
                                                count: 'شمارشی',
                                                packaging: 'بسته‌بندی',
                                                volume: 'حجم',
                                                length: 'طول',
                                                area: 'سطح',
                                                custom: 'محلی',
                                            })[String(row.category)] ||
                                            String(row.category),
                                    },
                                    { key: 'ucum_code', label: 'UCUM' },
                                    { key: 'code', label: 'کد داخلی' },
                                    {
                                        key: 'is_system',
                                        label: 'منبع',
                                        render: (row) =>
                                            row.is_system
                                                ? 'پیش‌فرض سیستم'
                                                : 'سفارشی',
                                    },
                                    { key: 'status', label: 'وضعیت' },
                                    {
                                        key: 'actions',
                                        label: 'عملیات',
                                        render: (row) => (
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        !canManage ||
                                                        processing ||
                                                        Boolean(row.is_system)
                                                    }
                                                    onClick={() => {
                                                        setEditingUnitId(
                                                            Number(row.id),
                                                        );
                                                        set(
                                                            'unit_name',
                                                            display(row.name),
                                                        );
                                                        set(
                                                            'unit_symbol',
                                                            display(
                                                                row.symbol,
                                                            ) === '—'
                                                                ? ''
                                                                : display(
                                                                      row.symbol,
                                                                  ),
                                                        );
                                                        set(
                                                            'unit_category',
                                                            scalarString(
                                                                row.category,
                                                                'custom',
                                                            ),
                                                        );
                                                        set(
                                                            'unit_ucum_code',
                                                            display(
                                                                row.ucum_code,
                                                            ) === '—'
                                                                ? ''
                                                                : display(
                                                                      row.ucum_code,
                                                                  ),
                                                        );
                                                        set(
                                                            'unit_factor_to_base',
                                                            display(
                                                                row.factor_to_base,
                                                            ) === '—'
                                                                ? ''
                                                                : display(
                                                                      row.factor_to_base,
                                                                  ),
                                                        );
                                                        set(
                                                            'unit_description',
                                                            display(
                                                                row.description,
                                                            ) === '—'
                                                                ? ''
                                                                : display(
                                                                      row.description,
                                                                  ),
                                                        );
                                                    }}
                                                >
                                                    ویرایش
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        !canManage ||
                                                        processing ||
                                                        Boolean(row.is_system)
                                                    }
                                                    onClick={() =>
                                                        confirmAndSend(
                                                            'وضعیت این واحد تغییر کند؟ سابقه کالاها و اسناد حفظ می‌شود.',
                                                            '/catalog/units/' +
                                                                row.id +
                                                                '/status',
                                                            {
                                                                status:
                                                                    row.status ===
                                                                    'active'
                                                                        ? 'inactive'
                                                                        : 'active',
                                                            },
                                                            'patch',
                                                        )
                                                    }
                                                >
                                                    {row.status === 'active'
                                                        ? 'غیرفعال‌سازی'
                                                        : 'فعال‌سازی'}
                                                </Button>
                                            </div>
                                        ),
                                    },
                                ]}
                            />
                        </>,
                    )}
                    {panel(
                        'ضرایب تبدیل اختصاصی کالا',
                        'برای واحد بسته‌بندی یا محلی، ضریب به تفکیک محصول ثبت می‌شود؛ مثلاً ۱ کارتن از همین کالا = ۲۴ عدد موجودی.',
                        <>
                            <form
                                id="operations-unit-conversion-form"
                                noValidate
                                onSubmit={submitOperationsValidated(
                                    'operations-unit-conversion-form',
                                    [
                                        'catalog.conversion.product_id',
                                        'catalog.conversion.from_unit_id',
                                        'catalog.conversion.purpose',
                                        'catalog.conversion.factor',
                                    ],
                                    '/catalog/products/' +
                                        val('conversion_product_id') +
                                        '/unit-conversions',
                                    () => ({
                                        from_unit_id: Number(
                                            val('conversion_from_unit_id'),
                                        ),
                                        purpose: val(
                                            'conversion_purpose',
                                            'purchase',
                                        ),
                                        factor: val('conversion_factor'),
                                    }),
                                )}
                                className="grid gap-3 md:grid-cols-4"
                            >
                                <p
                                    id="operations-catalog-conversion-guidance"
                                    role="note"
                                    className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground md:col-span-4"
                                >
                                    {translate(
                                        locale,
                                        'operations.catalog.conversionFormHint',
                                    )}
                                </p>
                                <SelectField
                                    id="catalog-conversion-product"
                                    label="کالا"
                                    value={val('conversion_product_id')}
                                    onChange={(value) => {
                                        set('conversion_product_id', value);
                                        clearOperationFieldError(
                                            'catalog.conversion.product_id',
                                            'product_id',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.conversion.product_id',
                                        )
                                    }
                                    error={operationFieldError(
                                        'catalog.conversion.product_id',
                                        'product_id',
                                    )}
                                    options={optionRows(
                                        products.filter(
                                            (product) =>
                                                product.status === 'active' &&
                                                product.type === 'product',
                                        ),
                                    )}
                                    required
                                    describedBy="operations-catalog-conversion-guidance"
                                />
                                <SelectField
                                    id="catalog-conversion-from-unit"
                                    label="واحد مبدأ"
                                    value={val('conversion_from_unit_id')}
                                    onChange={(value) => {
                                        set('conversion_from_unit_id', value);
                                        clearOperationFieldError(
                                            'catalog.conversion.from_unit_id',
                                            'from_unit_id',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.conversion.from_unit_id',
                                        )
                                    }
                                    error={operationFieldError(
                                        'catalog.conversion.from_unit_id',
                                        'from_unit_id',
                                    )}
                                    options={unitSelectOptions(
                                        availableUnitOptions,
                                    )}
                                    required
                                    describedBy="operations-catalog-conversion-guidance"
                                />
                                <SelectField
                                    id="catalog-conversion-purpose"
                                    label="کاربرد"
                                    value={val(
                                        'conversion_purpose',
                                        'purchase',
                                    )}
                                    onChange={(value) => {
                                        set('conversion_purpose', value);
                                        clearOperationFieldError(
                                            'catalog.conversion.purpose',
                                            'purpose',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.conversion.purpose',
                                        )
                                    }
                                    error={operationFieldError(
                                        'catalog.conversion.purpose',
                                        'purpose',
                                    )}
                                    options={[
                                        { value: 'purchase', label: 'خرید' },
                                        { value: 'sales', label: 'فروش' },
                                        { value: 'consumption', label: 'مصرف' },
                                        {
                                            value: 'inventory',
                                            label: 'گردش موجودی',
                                        },
                                        { value: 'all', label: 'همه فرایندها' },
                                    ]}
                                    describedBy="operations-catalog-conversion-guidance"
                                />
                                <Field
                                    id="catalog-conversion-factor"
                                    label="تعداد واحد پایه در هر واحد مبدأ"
                                    type="number"
                                    min={0.0001}
                                    step="any"
                                    value={val('conversion_factor')}
                                    onChange={(value) => {
                                        set('conversion_factor', value);
                                        clearOperationFieldError(
                                            'catalog.conversion.factor',
                                            'factor',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.conversion.factor',
                                        )
                                    }
                                    error={operationFieldError(
                                        'catalog.conversion.factor',
                                        'factor',
                                    )}
                                    required
                                    describedBy="operations-catalog-conversion-guidance"
                                />
                                <Button
                                    type="submit"
                                    disabled={!canManage || processing}
                                >
                                    ذخیره ضریب
                                </Button>
                            </form>
                            <DataTable
                                data={rows(records.unitConversions)}
                                empty="هنوز ضریب اختصاصی ثبت نشده است."
                                columns={[
                                    { key: 'product_name', label: 'کالا' },
                                    {
                                        key: 'from_unit_name',
                                        label: 'واحد مبدأ',
                                    },
                                    { key: 'factor', label: 'ضریب' },
                                    {
                                        key: 'to_unit_name',
                                        label: 'واحد موجودی',
                                    },
                                    { key: 'purpose', label: 'کاربرد' },
                                    { key: 'status', label: 'وضعیت' },
                                ]}
                            />
                        </>,
                    )}
                    {panel(
                        'مدیریت دسته‌بندی‌ها',
                        'دسته‌بندی غیرفعال از فرم ایجاد کالا قابل انتخاب نیست؛ سابقه آن حفظ می‌شود.',
                        <>
                            <form
                                id="operations-catalog-category-form"
                                noValidate
                                onSubmit={submitOperationsValidated(
                                    'operations-catalog-category-form',
                                    ['catalog.category.name'],
                                    editingCategoryId
                                        ? '/catalog/categories/' +
                                              editingCategoryId
                                        : '/catalog/categories',
                                    () => ({ name: val('category_name') }),
                                    editingCategoryId ? 'patch' : 'post',
                                    true,
                                    () => setEditingCategoryId(null),
                                )}
                                className="flex flex-wrap items-end gap-3"
                            >
                                <div className="min-w-[220px] flex-1">
                                    <Field
                                        id="catalog-category-name"
                                        label="نام دسته"
                                        value={val('category_name')}
                                        onChange={(value) => {
                                            set('category_name', value);
                                            clearOperationFieldError(
                                                'catalog.category.name',
                                                'name',
                                            );
                                        }}
                                        onBlur={() =>
                                            operationsValidation.validateField(
                                                'catalog.category.name',
                                            )
                                        }
                                        error={operationFieldError(
                                            'catalog.category.name',
                                            'name',
                                        )}
                                        required
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={!canManage || processing}
                                >
                                    {editingCategoryId
                                        ? 'ذخیره دسته'
                                        : 'ثبت دسته'}
                                </Button>
                                {editingCategoryId ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            setEditingCategoryId(null);
                                            setValues({});
                                            operationsValidation.clearErrors();
                                            setOperationServerErrors({});
                                        }}
                                    >
                                        انصراف
                                    </Button>
                                ) : null}
                            </form>
                            <DataTable
                                data={categories}
                                empty="دسته‌بندی ثبت نشده است."
                                columns={[
                                    { key: 'name', label: 'نام' },
                                    { key: 'status', label: 'وضعیت' },
                                    {
                                        key: 'actions',
                                        label: 'عملیات',
                                        render: (row) => (
                                            <div className="flex gap-2">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        !canManage || processing
                                                    }
                                                    onClick={() => {
                                                        setEditingCategoryId(
                                                            Number(row.id),
                                                        );
                                                        set(
                                                            'category_name',
                                                            display(row.name),
                                                        );
                                                    }}
                                                >
                                                    ویرایش
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        !canManage || processing
                                                    }
                                                    onClick={() =>
                                                        confirmAndSend(
                                                            'وضعیت این دسته‌بندی تغییر کند؟',
                                                            '/catalog/categories/' +
                                                                row.id +
                                                                '/status',
                                                            {
                                                                status:
                                                                    row.status ===
                                                                    'active'
                                                                        ? 'inactive'
                                                                        : 'active',
                                                            },
                                                            'patch',
                                                        )
                                                    }
                                                >
                                                    {row.status === 'active'
                                                        ? 'غیرفعال‌سازی'
                                                        : 'فعال‌سازی'}
                                                </Button>
                                            </div>
                                        ),
                                    },
                                ]}
                            />
                        </>,
                    )}
                    {panel(
                        editingProductId
                            ? 'ویرایش کالا یا خدمت'
                            : 'ثبت کالا یا خدمت',
                        'ویژگی‌ها را هرکدام در یک خط و با قالب نام=مقدار وارد کن. قیمت و ارز پیش‌فرضی در کاتالوگ ذخیره نمی‌شود.',
                        <form
                            id="operations-catalog-product-form"
                            noValidate
                            onSubmit={submitOperationsValidated(
                                'operations-catalog-product-form',
                                [
                                    'catalog.product.barcode',
                                    'catalog.product.name',
                                    'catalog.product.description',
                                    'catalog.product.attributes',
                                    'catalog.product.type',
                                    'catalog.product.unit_id',
                                    'catalog.product.category_id',
                                    'catalog.product.track_inventory',
                                    'catalog.product.tracking_mode',
                                    'catalog.product.requires_expiry_date',
                                    'catalog.product.expected_revision',
                                ],
                                editingProductId
                                    ? '/catalog/products/' + editingProductId
                                    : '/catalog/products',
                                () => ({
                                    ...(editingProductId
                                        ? {
                                              expected_revision: Number(
                                                  val('expected_revision'),
                                              ),
                                          }
                                        : {}),
                                    barcode: val('barcode') || null,
                                    name: val('name'),
                                    idempotency_key: key(),
                                    description: val('description') || null,
                                    unit_id: Number(val('unit_id')),
                                    attributes: parseAttributes(
                                        val('attributes_text'),
                                    ),
                                    type: val('type', 'product'),
                                    category_id: val('category_id')
                                        ? Number(val('category_id'))
                                        : null,
                                    track_inventory:
                                        val('track_inventory', '1') === '1',
                                    tracking_mode:
                                        val('track_inventory', '1') === '1' &&
                                        val('type', 'product') === 'product'
                                            ? val('tracking_mode', 'none')
                                            : 'none',
                                    requires_expiry_date:
                                        val('track_inventory', '1') === '1' &&
                                        val('type', 'product') === 'product' &&
                                        val('requires_expiry_date', '0') === '1',
                                }),
                                editingProductId ? 'patch' : 'post',
                                true,
                                () => setEditingProductId(null),
                            )}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            {Object.keys(operationServerErrors).length > 0 ? (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive md:col-span-3"
                                >
                                    {Object.values(operationServerErrors).join(
                                        ' · ',
                                    )}
                                </p>
                            ) : null}
                            <p
                                id="catalog-product-guidance"
                                role="note"
                                className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground md:col-span-3"
                            >
                                {translate(
                                    locale,
                                    'operations.catalog.productFormHint',
                                )}
                            </p>
                            <Field
                                id="catalog-product-barcode"
                                label="بارکد"
                                value={val('barcode')}
                                onChange={(value) => {
                                    set('barcode', value);
                                    clearOperationFieldError(
                                        'catalog.product.barcode',
                                        'barcode',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'catalog.product.barcode',
                                    )
                                }
                                error={operationFieldError(
                                    'catalog.product.barcode',
                                    'barcode',
                                )}
                                describedBy="catalog-product-guidance"
                            />
                            {canManage ? (
                                <div className="flex items-end">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            setScannerTarget('catalog');
                                            setScannerOpen(true);
                                        }}
                                    >
                                        <ScanLine aria-hidden="true" />
                                        اسکن بارکد اصلی
                                    </Button>
                                </div>
                            ) : null}
                            <Field
                                id="catalog-product-name"
                                label="نام"
                                value={val('name')}
                                onChange={(value) => {
                                    set('name', value);
                                    clearOperationFieldError(
                                        'catalog.product.name',
                                        'name',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'catalog.product.name',
                                    )
                                }
                                error={operationFieldError(
                                    'catalog.product.name',
                                    'name',
                                )}
                                required
                                describedBy="catalog-product-guidance"
                            />
                            <SelectField
                                id="catalog-product-type"
                                label="نوع قلم"
                                value={val('type', 'product')}
                                onChange={(value) => {
                                    set('type', value);
                                    if (value === 'service') {
                                        set('track_inventory', '0');
                                        set('tracking_mode', 'none');
                                        set('requires_expiry_date', '0');
                                    }
                                    clearOperationFieldError(
                                        'catalog.product.type',
                                        'type',
                                    );
                                    clearOperationFieldError(
                                        'catalog.product.track_inventory',
                                        'track_inventory',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'catalog.product.type',
                                    )
                                }
                                error={operationFieldError(
                                    'catalog.product.type',
                                    'type',
                                )}
                                options={[
                                    { value: 'product', label: 'کالا' },
                                    { value: 'service', label: 'خدمت' },
                                ]}
                                describedBy="catalog-product-guidance"
                            />
                            <SelectField
                                id="catalog-product-unit"
                                label="واحد پایه موجودی"
                                value={val('unit_id')}
                                onChange={(value) => {
                                    set('unit_id', value);
                                    clearOperationFieldError(
                                        'catalog.product.unit_id',
                                        'unit_id',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'catalog.product.unit_id',
                                    )
                                }
                                error={operationFieldError(
                                    'catalog.product.unit_id',
                                    'unit_id',
                                )}
                                options={unitSelectOptions(
                                    availableUnitOptions,
                                )}
                                required
                                describedBy="catalog-product-guidance"
                            />
                            <SelectField
                                id="catalog-product-category"
                                label="دسته‌بندی"
                                value={val('category_id')}
                                onChange={(value) => {
                                    set('category_id', value);
                                    clearOperationFieldError(
                                        'catalog.product.category_id',
                                        'category_id',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'catalog.product.category_id',
                                    )
                                }
                                error={operationFieldError(
                                    'catalog.product.category_id',
                                    'category_id',
                                )}
                                options={optionRows(
                                    categories.filter(
                                        (category) =>
                                            category.status === 'active' ||
                                            Number(category.id) ===
                                                Number(val('category_id')),
                                    ),
                                )}
                                describedBy="catalog-product-guidance"
                            />
                            <SelectField
                                id="catalog-product-track-inventory"
                                label="کنترل موجودی"
                                value={val('track_inventory', '1')}
                                onChange={(value) => {
                                    set('track_inventory', value);
                                    if (value === '0') {
                                        set('tracking_mode', 'none');
                                        set('requires_expiry_date', '0');
                                    }
                                    clearOperationFieldError(
                                        'catalog.product.track_inventory',
                                        'track_inventory',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'catalog.product.track_inventory',
                                    )
                                }
                                error={operationFieldError(
                                    'catalog.product.track_inventory',
                                    'track_inventory',
                                )}
                                options={[
                                    { value: '1', label: 'دارد' },
                                    { value: '0', label: 'ندارد' },
                                ]}
                                describedBy="catalog-product-guidance"
                            />
                            {val('type', 'product') === 'product' &&
                            val('track_inventory', '1') === '1' ? (
                                <>
                                    <SelectField
                                        id="catalog-product-tracking-mode"
                                        label="روش رهگیری موجودی"
                                        value={val('tracking_mode', 'none')}
                                        onChange={(value) => {
                                            set('tracking_mode', value);
                                            if (value === 'none') {
                                                set('requires_expiry_date', '0');
                                            }
                                            clearOperationFieldError(
                                                'catalog.product.tracking_mode',
                                                'tracking_mode',
                                            );
                                        }}
                                        options={[
                                            { value: 'none', label: 'بدون رهگیری جزئی' },
                                            { value: 'lot', label: 'رهگیری بر اساس بچ / لات' },
                                            { value: 'serial', label: 'رهگیری شماره‌سریال' },
                                        ]}
                                        describedBy="catalog-product-guidance"
                                    />
                                    <SelectField
                                        id="catalog-product-requires-expiry-date"
                                        label="الزام ثبت تاریخ انقضا"
                                        value={val('requires_expiry_date', '0')}
                                        onChange={(value) => {
                                            set('requires_expiry_date', value);
                                            clearOperationFieldError(
                                                'catalog.product.requires_expiry_date',
                                                'requires_expiry_date',
                                            );
                                        }}
                                        options={[
                                            { value: '0', label: 'اختیاری' },
                                            { value: '1', label: 'برای هر بچ / واحد الزامی' },
                                        ]}
                                        disabled={val('tracking_mode', 'none') === 'none'}
                                        describedBy="catalog-product-guidance"
                                    />
                                </>
                            ) : null}
                            <label className="grid gap-1 text-sm md:col-span-2">
                                <span>توضیحات</span>
                                <textarea
                                    id="catalog-product-description"
                                    value={val('description')}
                                    onChange={(event) => {
                                        set('description', event.target.value);
                                        clearOperationFieldError(
                                            'catalog.product.description',
                                            'description',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.product.description',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        operationFieldError(
                                            'catalog.product.description',
                                            'description',
                                        ),
                                    )}
                                    aria-describedby={[
                                        'catalog-product-guidance',
                                        operationFieldError(
                                            'catalog.product.description',
                                            'description',
                                        )
                                            ? 'catalog-product-description-error'
                                            : undefined,
                                    ]
                                        .filter(Boolean)
                                        .join(' ')}
                                    rows={2}
                                    maxLength={5000}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                />
                                <InputError
                                    id="catalog-product-description-error"
                                    role="alert"
                                    message={operationFieldError(
                                        'catalog.product.description',
                                        'description',
                                    )}
                                />
                            </label>
                            <label className="grid gap-1 text-sm md:col-span-3">
                                <span>ویژگی‌ها (هر خط: نام=مقدار)</span>
                                <textarea
                                    id="catalog-product-attributes"
                                    value={val('attributes_text')}
                                    onChange={(event) => {
                                        set(
                                            'attributes_text',
                                            event.target.value,
                                        );
                                        clearOperationFieldError(
                                            'catalog.product.attributes',
                                            'attributes',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'catalog.product.attributes',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        operationFieldError(
                                            'catalog.product.attributes',
                                            'attributes',
                                        ),
                                    )}
                                    aria-describedby={[
                                        'catalog-product-guidance',
                                        operationFieldError(
                                            'catalog.product.attributes',
                                            'attributes',
                                        )
                                            ? 'catalog-product-attributes-error'
                                            : undefined,
                                    ]
                                        .filter(Boolean)
                                        .join(' ')}
                                    rows={3}
                                    placeholder={'رنگ=مشکی\nاندازه=متوسط'}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                />
                                <InputError
                                    id="catalog-product-attributes-error"
                                    role="alert"
                                    message={operationFieldError(
                                        'catalog.product.attributes',
                                        'attributes',
                                    )}
                                />
                            </label>
                            <div className="flex flex-wrap gap-2 md:col-span-3">
                                <Button
                                    type="submit"
                                    disabled={!canManage || processing}
                                >
                                    {editingProductId
                                        ? 'ذخیره تغییرات'
                                        : 'ثبت کالا / خدمت'}
                                </Button>
                                {editingProductId ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            setEditingProductId(null);
                                            setValues({});
                                            operationsValidation.clearErrors();
                                            setOperationServerErrors({});
                                        }}
                                    >
                                        انصراف از ویرایش
                                    </Button>
                                ) : null}
                            </div>
                        </form>,
                    )}
                    {panel(
                        'کاتالوگ',
                        'جست‌وجوی سمت سرور بر اساس نام، SKU یا بارکد.',
                        <>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    router.get(
                                        base + '/' + section,
                                        {
                                            search: query,
                                            status: val('product_status'),
                                        },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                            replace: true,
                                        },
                                    );
                                }}
                                className="flex flex-wrap items-end gap-2"
                            >
                                <div className="min-w-[220px] flex-1">
                                    <Input
                                        aria-label="جست‌وجوی کالا یا خدمت"
                                        value={query}
                                        onChange={(event) =>
                                            setQuery(event.target.value)
                                        }
                                        placeholder="جست‌وجوی نام، SKU یا بارکد..."
                                    />
                                </div>
                                <div className="min-w-[150px]">
                                    <SelectField
                                        label="وضعیت"
                                        value={val('product_status')}
                                        onChange={(v) =>
                                            set('product_status', v)
                                        }
                                        options={[
                                            { value: 'active', label: 'فعال' },
                                            {
                                                value: 'inactive',
                                                label: 'غیرفعال',
                                            },
                                        ]}
                                    />
                                </div>
                                <Button type="submit" variant="outline">
                                    جست‌وجو
                                </Button>
                            </form>
                            <DataTable
                                data={products}
                                empty="کالا یا خدمتی ثبت نشده است."
                                columns={[
                                    { key: 'sku', label: 'کد' },
                                    { key: 'barcode', label: 'بارکد' },
                                    { key: 'name', label: 'نام' },
                                    { key: 'category_name', label: 'دسته‌بندی' },
                                    { key: 'type', label: 'نوع' },
                                    {
                                        key: 'unit_name',
                                        label: 'واحد',
                                        render: (row) =>
                                            display(row.unit_name ?? row.unit),
                                    },
                                    {
                                        key: 'attributes',
                                        label: 'ویژگی‌ها',
                                        render: (row) =>
                                            Object.entries(
                                                attributeMap(row.attributes),
                                            )
                                                .map(
                                                    ([name, value]) =>
                                                        name + ': ' + value,
                                                )
                                                .join('، ') || '—',
                                    },
                                    {
                                        key: 'track_inventory',
                                        label: 'موجودی',
                                        render: (row) =>
                                            row.track_inventory
                                                ? 'کنترل می‌شود'
                                                : 'بدون موجودی',
                                    },
                                    {
                                        key: 'status',
                                        label: 'وضعیت',
                                        render: (row) => (
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge
                                                    variant={
                                                        row.status === 'active'
                                                            ? 'default'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {display(row.status)}
                                                </Badge>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        !canManage || processing
                                                    }
                                                    onClick={() => {
                                                        const attributes =
                                                            attributeMap(
                                                                row.attributes,
                                                            );
                                                        setEditingProductId(
                                                            Number(row.id),
                                                        );
                                                        set(
                                                            'barcode',
                                                            display(
                                                                row.barcode,
                                                            ) === '—'
                                                                ? ''
                                                                : display(
                                                                      row.barcode,
                                                                  ),
                                                        );
                                                        set(
                                                            'name',
                                                            display(row.name),
                                                        );
                                                        set(
                                                            'description',
                                                            display(
                                                                row.description,
                                                            ) === '—'
                                                                ? ''
                                                                : display(
                                                                      row.description,
                                                                  ),
                                                        );
                                                        set(
                                                            'expected_revision',
                                                            scalarString(
                                                                row.revision,
                                                                '1',
                                                            ),
                                                        );
                                                        set(
                                                            'attributes_text',
                                                            Object.entries(
                                                                attributes,
                                                            )
                                                                .map(
                                                                    ([
                                                                        name,
                                                                        value,
                                                                    ]) =>
                                                                        name +
                                                                        '=' +
                                                                        value,
                                                                )
                                                                .join('\n'),
                                                        );
                                                        set(
                                                            'type',
                                                            display(row.type),
                                                        );
                                                        set(
                                                            'unit_id',
                                                            display(
                                                                row.unit_id,
                                                            ) === '—'
                                                                ? ''
                                                                : display(
                                                                      row.unit_id,
                                                                  ),
                                                        );
                                                        set(
                                                            'category_id',
                                                            display(
                                                                row.category_id,
                                                            ) === '—'
                                                                ? ''
                                                                : display(
                                                                      row.category_id,
                                                                  ),
                                                        );
                                                        set(
                                                            'track_inventory',
                                                            row.track_inventory
                                                                ? '1'
                                                                : '0',
                                                        );
                                                        set(
                                                            'tracking_mode',
                                                            String(row.tracking_mode ?? 'none'),
                                                        );
                                                        set(
                                                            'requires_expiry_date',
                                                            row.requires_expiry_date === true ||
                                                            row.requires_expiry_date === 1 ||
                                                            row.requires_expiry_date === '1'
                                                                ? '1'
                                                                : '0',
                                                        );
                                                    }}
                                                >
                                                    ویرایش
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        !canManage || processing
                                                    }
                                                    onClick={() =>
                                                        confirmAndSend(
                                                            row.status ===
                                                                'active'
                                                                ? 'قلم غیرفعال شود؟ سابقه آن حفظ می‌شود.'
                                                                : 'قلم دوباره فعال شود؟',
                                                            '/catalog/products/' +
                                                                row.id +
                                                                '/status',
                                                            {
                                                                status:
                                                                    row.status ===
                                                                    'active'
                                                                        ? 'inactive'
                                                                        : 'active',
                                                            },
                                                            'patch',
                                                        )
                                                    }
                                                >
                                                    {row.status === 'active'
                                                        ? 'غیرفعال‌سازی'
                                                        : 'فعال‌سازی'}
                                                </Button>
                                            </div>
                                        ),
                                    },
                                ]}
                            />
                            <Pager value={records.products} />
                        </>,
                    )}
                </>
            );
        if (section === 'inventory')
            return (
                <>
                    {panel(
                        editingWarehouseId ? 'ویرایش انبار' : 'ایجاد انبار',
                        'انبار می‌تواند به یک شعبه فعال همین Workspace متصل شود. محل انبار پس از ثبت سابقه عملیاتی ثابت می‌ماند.',
                        <form
                            id="operations-inventory-warehouse-form"
                            noValidate
                            onSubmit={submitOperationsValidated(
                                'operations-inventory-warehouse-form',
                                [
                                    'inventory.warehouse.name',
                                    'inventory.warehouse.branch_id',
                                ],
                                editingWarehouseId
                                    ? '/inventory/warehouses/' +
                                          editingWarehouseId
                                    : '/inventory/warehouses',
                                () => ({
                                    name: val('warehouse_name'),
                                    branch_id: val('warehouse_branch_id')
                                        ? Number(val('warehouse_branch_id'))
                                        : null,
                                }),
                                editingWarehouseId ? 'patch' : 'post',
                                true,
                                () => setEditingWarehouseId(null),
                            )}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <p
                                id="inventory-warehouse-guidance"
                                role="note"
                                className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground md:col-span-3"
                            >
                                {translate(
                                    locale,
                                    'operations.inventory.warehouseHint',
                                )}
                            </p>
                            <Field
                                id="inventory-warehouse-name"
                                label="نام انبار"
                                value={val('warehouse_name')}
                                onChange={(value) => {
                                    set('warehouse_name', value);
                                    clearOperationFieldError(
                                        'inventory.warehouse.name',
                                        'name',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.warehouse.name',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.warehouse.name',
                                    'name',
                                )}
                                required
                                describedBy="inventory-warehouse-guidance"
                            />
                            <SelectField
                                id="inventory-warehouse-branch"
                                label="شعبه"
                                value={val('warehouse_branch_id')}
                                onChange={(value) => {
                                    set('warehouse_branch_id', value);
                                    clearOperationFieldError(
                                        'inventory.warehouse.branch_id',
                                        'branch_id',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.warehouse.branch_id',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.warehouse.branch_id',
                                    'branch_id',
                                )}
                                options={optionRows(inventoryWriteBranches)}
                                required={!canManage}
                                onEmptyClick={
                                    !canManage
                                        ? () => openPrerequisiteGuide('branch')
                                        : undefined
                                }
                                disabled={
                                    editingWarehouseId !== null && !canManage
                                }
                                describedBy="inventory-warehouse-guidance"
                            />
                            <div className="flex items-end gap-2">
                                <Button
                                    type="submit"
                                    disabled={!canManageInventory || processing}
                                >
                                    {editingWarehouseId
                                        ? 'ذخیره انبار'
                                        : 'ثبت انبار'}
                                </Button>
                                {editingWarehouseId ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            setEditingWarehouseId(null);
                                            setValues({});
                                            operationsValidation.clearErrors();
                                            setOperationServerErrors({});
                                        }}
                                    >
                                        انصراف
                                    </Button>
                                ) : null}
                            </div>
                        </form>,
                    )}
                    {panel(
                        'فهرست انبارها',
                        'وضعیت و شعبه متصل به هر انبار.',
                        <DataTable
                            data={warehouses}
                            empty="انباری ثبت نشده است."
                            columns={[
                                { key: 'code', label: 'کد' },
                                { key: 'name', label: 'نام انبار' },
                                { key: 'branch_name', label: 'شعبه' },
                                { key: 'status', label: 'وضعیت' },
                                {
                                    key: 'actions',
                                    label: 'عملیات',
                                    render: (row) => (
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    !canManageWarehouse(row) ||
                                                    processing
                                                }
                                                onClick={() => {
                                                    setEditingWarehouseId(
                                                        Number(row.id),
                                                    );
                                                    set(
                                                        'warehouse_name',
                                                        display(row.name),
                                                    );
                                                    set(
                                                        'warehouse_branch_id',
                                                        scalarString(
                                                            row.branch_id,
                                                        ),
                                                    );
                                                }}
                                            >
                                                ویرایش
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    !canManageWarehouse(row) ||
                                                    processing
                                                }
                                                onClick={() =>
                                                    confirmAndSend(
                                                        'وضعیت انبار تغییر کند؟',
                                                        '/inventory/warehouses/' +
                                                            row.id +
                                                            '/status',
                                                        {
                                                            status:
                                                                row.status ===
                                                                'active'
                                                                    ? 'inactive'
                                                                    : 'active',
                                                        },
                                                        'patch',
                                                    )
                                                }
                                            >
                                                {row.status === 'active'
                                                    ? 'غیرفعال‌سازی'
                                                    : 'فعال‌سازی'}
                                            </Button>
                                        </div>
                                    ),
                                },
                            ]}
                        />,
                    )}
                    {panel(
                        'ثبت گردش موجودی',
                        'هر تعدیل به همراه دلیل در دفتر گردش ثبت می‌شود؛ موجودی منفی مجاز نیست.',
                        <form
                            id="inventory-adjustment-form"
                            noValidate
                            onSubmit={submitOperationsValidated(
                                'inventory-adjustment-form',
                                [
                                    'inventory.adjustment.product_id',
                                    'inventory.adjustment.warehouse_id',
                                    ...(val('opening_valuation', '0') === '1'
                                        ? []
                                        : [
                                              'inventory.adjustment.unit_id',
                                              'inventory.adjustment.quantity',
                                          ]),
                                    'inventory.adjustment.direction',
                                    'inventory.adjustment.opening_valuation',
                                    ...(val('direction', 'in') === 'in'
                                        ? [
                                              'inventory.adjustment.unit_cost',
                                              'inventory.adjustment.currency',
                                          ]
                                        : []),
                                    'inventory.adjustment.reason',
                                ],
                                '/inventory/adjustments',
                                () => ({
                                    product_id: Number(val('product_id')),
                                    warehouse_id: Number(val('warehouse_id')),
                                    unit_id: val('adjustment_unit_id')
                                        ? Number(val('adjustment_unit_id'))
                                        : null,
                                    direction: val('direction', 'in'),
                                    opening_valuation:
                                        val('opening_valuation', '0') === '1',
                                    quantity:
                                        val('opening_valuation', '0') === '1'
                                            ? null
                                            : val('quantity'),
                                    unit_cost: val('opening_unit_cost') || null,
                                    currency: val('valuation_currency') || null,
                                    reason: val('adjustment_reason'),
                                    idempotency_key: key(),
                                }),
                                'post',
                                false,
                                undefined,
                                'گردش موجودی ثبت شود؟ مقدار موجودی همان کالا و انبار تغییر خواهد کرد.',
                            )}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <p
                                id="inventory-adjustment-guidance"
                                role="note"
                                className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground md:col-span-3"
                            >
                                {translate(
                                    locale,
                                    'operations.inventory.adjustmentHint',
                                )}
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={!canManageInventory || processing}
                                onClick={() => {
                                    setScannerTarget('adjustment');
                                    setScannerReceiptOrderId(null);
                                    setScannerOpen(true);
                                }}
                            >
                                <ScanLine aria-hidden="true" />
                                اسکن کالا
                            </Button>
                            <SelectField
                                id="inventory-adjustment-product"
                                label="کالا"
                                value={val('product_id')}
                                onChange={(v) => {
                                    set('product_id', v);
                                    const selected = products.find(
                                        (item) => Number(item.id) === Number(v),
                                    );
                                    set(
                                        'adjustment_unit_id',
                                        scalarString(selected?.unit_id),
                                    );
                                    clearOperationFieldError(
                                        'inventory.adjustment.product_id',
                                        'product_id',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.adjustment.product_id',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.adjustment.product_id',
                                    'product_id',
                                )}
                                options={optionRows(
                                    products.filter(
                                        (p) =>
                                            p.track_inventory &&
                                            p.status === 'active',
                                    ),
                                )}
                                required
                                onEmptyClick={() =>
                                    openPrerequisiteGuide('inventory-product')
                                }
                                describedBy="inventory-adjustment-guidance"
                            />
                            <SelectField
                                id="inventory-adjustment-warehouse"
                                label="انبار"
                                value={val('warehouse_id')}
                                onChange={(v) => {
                                    set('warehouse_id', v);
                                    clearOperationFieldError(
                                        'inventory.adjustment.warehouse_id',
                                        'warehouse_id',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.adjustment.warehouse_id',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.adjustment.warehouse_id',
                                    'warehouse_id',
                                )}
                                options={optionRows(inventoryWriteWarehouses)}
                                required
                                onEmptyClick={() =>
                                    openPrerequisiteGuide('warehouse')
                                }
                                describedBy="inventory-adjustment-guidance"
                            />
                            <SelectField
                                id="inventory-adjustment-direction"
                                label="نوع گردش"
                                value={val('direction', 'in')}
                                onChange={(v) => {
                                    set('direction', v);
                                    if (v === 'out')
                                        set('opening_valuation', '0');
                                    clearOperationFieldError(
                                        'inventory.adjustment.direction',
                                        'direction',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.adjustment.direction',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.adjustment.direction',
                                    'direction',
                                )}
                                options={[
                                    { value: 'in', label: 'ورود' },
                                    { value: 'out', label: 'خروج' },
                                ]}
                                describedBy="inventory-adjustment-guidance"
                            />
                            {val('direction', 'in') === 'in' && (
                                <SelectField
                                    id="inventory-adjustment-opening-valuation"
                                    label="روش ورود"
                                    value={val('opening_valuation', '0')}
                                    onChange={(v) => {
                                        set('opening_valuation', v);
                                        clearOperationFieldError(
                                            'inventory.adjustment.opening_valuation',
                                            'opening_valuation',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'inventory.adjustment.opening_valuation',
                                        )
                                    }
                                    error={operationFieldError(
                                        'inventory.adjustment.opening_valuation',
                                        'opening_valuation',
                                    )}
                                    options={[
                                        {
                                            value: '0',
                                            label: 'ورود مقدار جدید',
                                        },
                                        {
                                            value: '1',
                                            label: 'ارزش‌گذاری موجودی ثبت‌شده',
                                        },
                                    ]}
                                    describedBy="inventory-adjustment-guidance"
                                />
                            )}
                            {val('opening_valuation', '0') !== '1' && (
                                <>
                                    <SelectField
                                        id="inventory-adjustment-unit"
                                        label="واحد مقدار"
                                        value={val(
                                            'adjustment_unit_id',
                                            scalarString(
                                                products.find(
                                                    (product) =>
                                                        Number(product.id) ===
                                                        Number(
                                                            val('product_id'),
                                                        ),
                                                )?.unit_id,
                                            ),
                                        )}
                                        onChange={(v) => {
                                            set('adjustment_unit_id', v);
                                            clearOperationFieldError(
                                                'inventory.adjustment.unit_id',
                                                'unit_id',
                                            );
                                        }}
                                        onBlur={() =>
                                            operationsValidation.validateField(
                                                'inventory.adjustment.unit_id',
                                            )
                                        }
                                        error={operationFieldError(
                                            'inventory.adjustment.unit_id',
                                            'unit_id',
                                        )}
                                        options={unitSelectOptions(
                                            unitsForProduct(
                                                val('product_id'),
                                                'inventory',
                                            ),
                                        )}
                                        required
                                        describedBy="inventory-adjustment-guidance"
                                    />
                                    <Field
                                        id="inventory-adjustment-quantity"
                                        label="مقدار"
                                        type="number"
                                        min={0.0001}
                                        step="any"
                                        value={val('quantity')}
                                        onChange={(v) => {
                                            set('quantity', v);
                                            clearOperationFieldError(
                                                'inventory.adjustment.quantity',
                                                'quantity',
                                            );
                                        }}
                                        onBlur={() =>
                                            operationsValidation.validateField(
                                                'inventory.adjustment.quantity',
                                            )
                                        }
                                        error={operationFieldError(
                                            'inventory.adjustment.quantity',
                                            'quantity',
                                        )}
                                        required
                                        describedBy="inventory-adjustment-guidance"
                                    />
                                </>
                            )}
                            {val('direction', 'in') === 'in' && (
                                <>
                                    <Field
                                        id="inventory-adjustment-unit-cost"
                                        label={
                                            val('opening_valuation', '0') ===
                                            '1'
                                                ? 'بهای واحد افتتاحیه'
                                                : 'بهای واحد ورودی (اختیاری)'
                                        }
                                        type="number"
                                        min={0.0001}
                                        money
                                        currency={val(
                                            'valuation_currency',
                                            props.workspace.currency,
                                        )}
                                        value={val('opening_unit_cost')}
                                        onChange={(v) => {
                                            set('opening_unit_cost', v);
                                            clearOperationFieldError(
                                                'inventory.adjustment.unit_cost',
                                                'unit_cost',
                                            );
                                        }}
                                        onBlur={() =>
                                            operationsValidation.validateField(
                                                'inventory.adjustment.unit_cost',
                                            )
                                        }
                                        error={operationFieldError(
                                            'inventory.adjustment.unit_cost',
                                            'unit_cost',
                                        )}
                                        required={
                                            val('opening_valuation', '0') ===
                                            '1'
                                        }
                                        describedBy="inventory-adjustment-guidance"
                                    />
                                    <Field
                                        id="inventory-adjustment-currency"
                                        label="ارز بهای ورودی (سه حرف)"
                                        value={val('valuation_currency')}
                                        onChange={(v) => {
                                            set(
                                                'valuation_currency',
                                                v.toUpperCase(),
                                            );
                                            clearOperationFieldError(
                                                'inventory.adjustment.currency',
                                                'currency',
                                            );
                                        }}
                                        onBlur={() =>
                                            operationsValidation.validateField(
                                                'inventory.adjustment.currency',
                                            )
                                        }
                                        error={operationFieldError(
                                            'inventory.adjustment.currency',
                                            'currency',
                                        )}
                                        required={
                                            val('opening_valuation', '0') ===
                                            '1'
                                        }
                                        describedBy="inventory-adjustment-guidance"
                                    />
                                </>
                            )}
                            <Field
                                id="inventory-adjustment-reason"
                                label="دلیل تعدیل"
                                value={val('adjustment_reason')}
                                onChange={(v) => {
                                    set('adjustment_reason', v);
                                    clearOperationFieldError(
                                        'inventory.adjustment.reason',
                                        'reason',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.adjustment.reason',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.adjustment.reason',
                                    'reason',
                                )}
                                required
                                describedBy="inventory-adjustment-guidance"
                            />
                            <Button
                                disabled={!canManageInventory || processing}
                            >
                                ثبت گردش
                            </Button>
                        </form>,
                    )}
                    {panel(
                        'انتقال بین انبارها',
                        'انتقال دارای سند مستقل است و هر دو سمت در یک تراکنش اتمیک ثبت می‌شوند.',
                        <form
                            id="inventory-transfer-form"
                            noValidate
                            onSubmit={submitOperationsValidated(
                                'inventory-transfer-form',
                                [
                                    'inventory.transfer.product_id',
                                    'inventory.transfer.unit_id',
                                    'inventory.transfer.from_warehouse_id',
                                    'inventory.transfer.to_warehouse_id',
                                    'inventory.transfer.quantity',
                                    'inventory.transfer.reason',
                                ],
                                '/inventory/transfers',
                                () => ({
                                    product_id: Number(
                                        val('transfer_product_id'),
                                    ),
                                    unit_id: val('transfer_unit_id')
                                        ? Number(val('transfer_unit_id'))
                                        : null,
                                    from_warehouse_id: Number(
                                        val('from_warehouse_id'),
                                    ),
                                    to_warehouse_id: Number(
                                        val('to_warehouse_id'),
                                    ),
                                    quantity: val('transfer_quantity'),
                                    reason: val('transfer_reason'),
                                    idempotency_key: key(),
                                }),
                                'post',
                                false,
                                undefined,
                                'انتقال موجودی ثبت شود؟ خروج از انبار مبدأ و ورود به انبار مقصد در یک تراکنش انجام می‌شود.',
                            )}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <p
                                id="inventory-transfer-guidance"
                                role="note"
                                className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground md:col-span-3"
                            >
                                {translate(
                                    locale,
                                    'operations.inventory.transferHint',
                                )}
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={!canManageInventory || processing}
                                onClick={() => {
                                    setScannerTarget('transfer');
                                    setScannerReceiptOrderId(null);
                                    setScannerOpen(true);
                                }}
                            >
                                <ScanLine aria-hidden="true" />
                                اسکن کالا
                            </Button>
                            <SelectField
                                id="inventory-transfer-product"
                                label="کالا"
                                value={val('transfer_product_id')}
                                onChange={(v) => {
                                    set('transfer_product_id', v);
                                    const selected = products.find(
                                        (item) => Number(item.id) === Number(v),
                                    );
                                    set(
                                        'transfer_unit_id',
                                        scalarString(selected?.unit_id),
                                    );
                                    clearOperationFieldError(
                                        'inventory.transfer.product_id',
                                        'product_id',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.transfer.product_id',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.transfer.product_id',
                                    'product_id',
                                )}
                                options={optionRows(
                                    products.filter(
                                        (p) =>
                                            p.track_inventory &&
                                            p.status === 'active',
                                    ),
                                )}
                                required
                                onEmptyClick={() =>
                                    openPrerequisiteGuide('inventory-product')
                                }
                                describedBy="inventory-transfer-guidance"
                            />
                            <SelectField
                                id="inventory-transfer-source-warehouse"
                                label="از انبار"
                                value={val('from_warehouse_id')}
                                onChange={(v) => {
                                    set('from_warehouse_id', v);
                                    if (v === val('to_warehouse_id')) {
                                        set('to_warehouse_id', '');
                                        clearOperationFieldError(
                                            'inventory.transfer.to_warehouse_id',
                                            'to_warehouse_id',
                                        );
                                    }
                                    clearOperationFieldError(
                                        'inventory.transfer.from_warehouse_id',
                                        'from_warehouse_id',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.transfer.from_warehouse_id',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.transfer.from_warehouse_id',
                                    'from_warehouse_id',
                                )}
                                options={optionRows(inventoryWriteWarehouses)}
                                required
                                onEmptyClick={() =>
                                    openPrerequisiteGuide('warehouse')
                                }
                                describedBy="inventory-transfer-guidance"
                            />
                            <SelectField
                                id="inventory-transfer-destination-warehouse"
                                label="به انبار"
                                value={val('to_warehouse_id')}
                                onChange={(v) => {
                                    set('to_warehouse_id', v);
                                    clearOperationFieldError(
                                        'inventory.transfer.to_warehouse_id',
                                        'to_warehouse_id',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.transfer.to_warehouse_id',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.transfer.to_warehouse_id',
                                    'to_warehouse_id',
                                )}
                                options={transferDestinationOptions}
                                required
                                onEmptyClick={() =>
                                    openPrerequisiteGuide('transfer-warehouse')
                                }
                                describedBy="inventory-transfer-guidance"
                            />
                            <SelectField
                                id="inventory-transfer-unit"
                                label="واحد مقدار"
                                value={val(
                                    'transfer_unit_id',
                                    scalarString(
                                        products.find(
                                            (product) =>
                                                Number(product.id) ===
                                                Number(
                                                    val('transfer_product_id'),
                                                ),
                                        )?.unit_id,
                                    ),
                                )}
                                onChange={(v) => {
                                    set('transfer_unit_id', v);
                                    clearOperationFieldError(
                                        'inventory.transfer.unit_id',
                                        'unit_id',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.transfer.unit_id',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.transfer.unit_id',
                                    'unit_id',
                                )}
                                options={unitSelectOptions(
                                    unitsForProduct(
                                        val('transfer_product_id'),
                                        'inventory',
                                    ),
                                )}
                                required
                                describedBy="inventory-transfer-guidance"
                            />
                            <Field
                                id="inventory-transfer-quantity"
                                label="مقدار"
                                type="number"
                                min={0.0001}
                                step="any"
                                value={val('transfer_quantity')}
                                onChange={(v) => {
                                    set('transfer_quantity', v);
                                    clearOperationFieldError(
                                        'inventory.transfer.quantity',
                                        'quantity',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.transfer.quantity',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.transfer.quantity',
                                    'quantity',
                                )}
                                required
                                describedBy="inventory-transfer-guidance"
                            />
                            <Field
                                id="inventory-transfer-reason"
                                label="دلیل انتقال"
                                value={val('transfer_reason')}
                                onChange={(v) => {
                                    set('transfer_reason', v);
                                    clearOperationFieldError(
                                        'inventory.transfer.reason',
                                        'reason',
                                    );
                                }}
                                onBlur={() =>
                                    operationsValidation.validateField(
                                        'inventory.transfer.reason',
                                    )
                                }
                                error={operationFieldError(
                                    'inventory.transfer.reason',
                                    'reason',
                                )}
                                required
                                describedBy="inventory-transfer-guidance"
                            />
                            <Button
                                disabled={!canManageInventory || processing}
                            >
                                انتقال موجودی
                            </Button>
                        </form>,
                    )}
                    {panel(
                        'موجودی‌گیری',
                        'مقدار شمارش‌شده با مانده سیستمی مقایسه می‌شود؛ اختلاف‌ها به‌صورت گردش مستقل ثبت می‌شوند.',
                        <>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    router.get(
                                        base + '/' + section,
                                        { search: query, status: 'active' },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                            replace: true,
                                        },
                                    );
                                }}
                                className="flex flex-wrap items-end gap-2"
                            >
                                <div className="min-w-[220px] flex-1">
                                    <Input
                                        aria-label="جست‌وجوی کالای موجودی‌گیری"
                                        value={query}
                                        onChange={(event) =>
                                            setQuery(event.target.value)
                                        }
                                        placeholder="جست‌وجوی کالا، SKU یا بارکد برای افزودن به برگه..."
                                    />
                                </div>
                                <Button type="submit" variant="outline">
                                    جست‌وجوی کالا
                                </Button>
                            </form>
                            <form
                                id="inventory-stocktake-form"
                                noValidate
                                onSubmit={submitOperationsValidated(
                                    'inventory-stocktake-form',
                                    [
                                        'inventory.stocktake.warehouse_id',
                                        'inventory.stocktake.reason',
                                        'inventory.stocktake.items',
                                        ...stocktakeLines.flatMap(
                                            (_, index) => [
                                                'inventory.stocktake.items.' +
                                                    index +
                                                    '.product_id',
                                                'inventory.stocktake.items.' +
                                                    index +
                                                    '.counted_quantity',
                                                'inventory.stocktake.items.' +
                                                    index +
                                                    '.note',
                                            ],
                                        ),
                                    ],
                                    '/inventory/stocktakes',
                                    () => ({
                                        warehouse_id: Number(
                                            val('stocktake_warehouse_id'),
                                        ),
                                        reason: val('stocktake_reason'),
                                        idempotency_key: key(),
                                        items: stocktakeLines.map((line) => ({
                                            product_id: Number(line.product_id),
                                            unit_id: line.unit_id
                                                ? Number(line.unit_id)
                                                : null,
                                            counted_quantity:
                                                line.counted_quantity,
                                            note: line.note || null,
                                            ...(line.traceability
                                                ? {
                                                      traceability:
                                                          line.traceability,
                                                  }
                                                : {}),
                                        })),
                                    }),
                                    'post',
                                    false,
                                    () =>
                                        setStocktakeLines([
                                            {
                                                product_id: '',
                                                counted_quantity: '',
                                                note: '',
                                                lot_number: '',
                                                serial_numbers_text: '',
                                                expires_on: '',
                                            },
                                        ]),
                                    'موجودی‌گیری ثبت شود؟ مقادیر شمارش‌شده جایگزین مانده فعلی می‌شوند و اختلاف‌ها ثبت خواهند شد.',
                                )}
                                className="space-y-3"
                            >
                                <p
                                    id="inventory-stocktake-guidance"
                                    role="note"
                                    className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground"
                                >
                                    {translate(
                                        locale,
                                        'operations.inventory.stocktakeHint',
                                    )}
                                </p>
                                <div className="grid gap-3 md:grid-cols-2">
                                    <SelectField
                                        id="stocktake-warehouse"
                                        label="انبار"
                                        value={val('stocktake_warehouse_id')}
                                        onChange={(v) => {
                                            set('stocktake_warehouse_id', v);
                                            clearOperationFieldError(
                                                'inventory.stocktake.warehouse_id',
                                                'warehouse_id',
                                            );
                                        }}
                                        onBlur={() =>
                                            operationsValidation.validateField(
                                                'inventory.stocktake.warehouse_id',
                                            )
                                        }
                                        error={operationFieldError(
                                            'inventory.stocktake.warehouse_id',
                                            'warehouse_id',
                                        )}
                                        options={optionRows(
                                            inventoryWriteWarehouses,
                                        )}
                                        required
                                        onEmptyClick={() =>
                                            openPrerequisiteGuide('warehouse')
                                        }
                                        describedBy="inventory-stocktake-guidance"
                                    />
                                    <Field
                                        id="stocktake-reason"
                                        label="علت موجودی‌گیری"
                                        value={val('stocktake_reason')}
                                        onChange={(v) => {
                                            set('stocktake_reason', v);
                                            clearOperationFieldError(
                                                'inventory.stocktake.reason',
                                                'reason',
                                            );
                                        }}
                                        onBlur={() =>
                                            operationsValidation.validateField(
                                                'inventory.stocktake.reason',
                                            )
                                        }
                                        error={operationFieldError(
                                            'inventory.stocktake.reason',
                                            'reason',
                                        )}
                                        required
                                        describedBy="inventory-stocktake-guidance"
                                    />
                                </div>
                                {canManageInventory ? (
                                    <div className="flex justify-start">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => {
                                                setScannerTarget('stocktake');
                                                setScannerOpen(true);
                                            }}
                                        >
                                            <ScanLine aria-hidden="true" />
                                            شمارش پیوسته با اسکنر
                                        </Button>
                                    </div>
                                ) : null}
                                {stocktakeLines.map((line, index) => {
                                    const selected = stocktakeLines
                                        .filter(
                                            (item, itemIndex) =>
                                                itemIndex !== index,
                                        )
                                        .map((item) => item.product_id);
                                    const choices = products.filter(
                                        (product) =>
                                            product.status === 'active' &&
                                            product.track_inventory &&
                                            !selected.includes(
                                                String(product.id),
                                            ),
                                    );
                                    const selectedProduct = products.find(
                                        (product) =>
                                            String(product.id) ===
                                            line.product_id,
                                    );
                                    const trackingMode =
                                        selectedProduct?.tracking_mode ?? 'none';
                                    const requiresExpiryDate =
                                        selectedProduct?.requires_expiry_date === true ||
                                        selectedProduct?.requires_expiry_date === 1 ||
                                        selectedProduct?.requires_expiry_date === '1';
                                    const productFieldKey =
                                        'inventory.stocktake.items.' +
                                        index +
                                        '.product_id';
                                    const quantityFieldKey =
                                        'inventory.stocktake.items.' +
                                        index +
                                        '.counted_quantity';
                                    const noteFieldKey =
                                        'inventory.stocktake.items.' +
                                        index +
                                        '.note';
                                    const productError =
                                        operationFieldError(
                                            productFieldKey,
                                            'items.' + index + '.product_id',
                                        ) ??
                                        (index === 0
                                            ? operationsValidation.errors[
                                                  'inventory.stocktake.items'
                                              ]
                                            : undefined);
                                    return (
                                        <div
                                            key={index}
                                            className="grid gap-2 rounded-lg border p-3 md:grid-cols-[2fr_1fr_1fr_2fr_auto]"
                                        >
                                            {line.traceability_summary ? (
                                                <p className="text-xs leading-5 text-muted-foreground md:col-span-full">
                                                    بچ / سریال‌های شمارش‌شده:{' '}
                                                    {line.traceability_summary}
                                                </p>
                                            ) : null}
                                            <SelectField
                                                id={
                                                    'stocktake-' +
                                                    index +
                                                    '-product'
                                                }
                                                label="کالا"
                                                value={line.product_id}
                                                onChange={(value) => {
                                                    const selectedProduct =
                                                        products.find(
                                                            (item) =>
                                                                String(
                                                                    item.id,
                                                                ) === value,
                                                        );
                                                    setStocktakeLines((old) =>
                                                        old.map(
                                                            (item, itemIndex) =>
                                                                itemIndex ===
                                                                index
                                                                    ? {
                                                                          ...item,
                                                                          product_id:
                                                                              value,
                                                                          unit_id:
                                                                              scalarString(
                                                                                  selectedProduct?.unit_id,
                                                                              ),
                                                                          traceability:
                                                                              undefined,
                                                                          traceability_summary:
                                                                              undefined,
                                                                      }
                                                                    : item,
                                                        ),
                                                    );
                                                    clearOperationFieldError(
                                                        productFieldKey,
                                                        'items.' +
                                                            index +
                                                            '.product_id',
                                                    );
                                                    operationsValidation.clearFieldError(
                                                        'inventory.stocktake.items',
                                                    );
                                                }}
                                                onBlur={() =>
                                                    operationsValidation.validateField(
                                                        productFieldKey,
                                                    )
                                                }
                                                error={productError}
                                                options={optionRows(choices)}
                                                required
                                                onEmptyClick={() =>
                                                    openPrerequisiteGuide(
                                                        'inventory-product',
                                                    )
                                                }
                                                describedBy="inventory-stocktake-guidance"
                                            />
                                            <SelectField
                                                id={
                                                    'stocktake-' +
                                                    index +
                                                    '-unit'
                                                }
                                                describedBy="inventory-stocktake-guidance"
                                                label="واحد شمارش"
                                                value={
                                                    line.unit_id ||
                                                    scalarString(
                                                        choices.find(
                                                            (item) =>
                                                                String(
                                                                    item.id,
                                                                ) ===
                                                                line.product_id,
                                                        )?.unit_id,
                                                    )
                                                }
                                                onChange={(unitId) =>
                                                    setStocktakeLines((old) =>
                                                        old.map(
                                                            (item, itemIndex) =>
                                                                itemIndex ===
                                                                index
                                                                    ? {
                                                                          ...item,
                                                                          unit_id:
                                                                              unitId,
                                                                      }
                                                                    : item,
                                                        ),
                                                    )
                                                }
                                                options={unitSelectOptions(
                                                    unitsForProduct(
                                                        line.product_id,
                                                        'inventory',
                                                    ),
                                                )}
                                                required
                                            />
                                            <Field
                                                id={
                                                    'stocktake-' +
                                                    index +
                                                    '-quantity'
                                                }
                                                label="مقدار شمارش‌شده"
                                                type="number"
                                                min={0}
                                                step="any"
                                                value={line.counted_quantity}
                                                onChange={(value) => {
                                                    setStocktakeLines((old) =>
                                                        old.map(
                                                            (item, itemIndex) =>
                                                                itemIndex ===
                                                                index
                                                                    ? {
                                                                          ...item,
                                                                          counted_quantity:
                                                                              value,
                                                                      }
                                                                    : item,
                                                        ),
                                                    );
                                                    clearOperationFieldError(
                                                        quantityFieldKey,
                                                        'items.' +
                                                            index +
                                                            '.counted_quantity',
                                                    );
                                                }}
                                                onBlur={() =>
                                                    operationsValidation.validateField(
                                                        quantityFieldKey,
                                                    )
                                                }
                                                error={operationFieldError(
                                                    quantityFieldKey,
                                                    'items.' +
                                                        index +
                                                        '.counted_quantity',
                                                )}
                                                required
                                                describedBy="inventory-stocktake-guidance"
                                            />
                                            <Field
                                                id={
                                                    'stocktake-' +
                                                    index +
                                                    '-note'
                                                }
                                                label="یادداشت"
                                                value={line.note}
                                                onChange={(value) => {
                                                    setStocktakeLines((old) =>
                                                        old.map(
                                                            (item, itemIndex) =>
                                                                itemIndex ===
                                                                index
                                                                    ? {
                                                                          ...item,
                                                                          note: value,
                                                                      }
                                                                    : item,
                                                        ),
                                                    );
                                                    clearOperationFieldError(
                                                        noteFieldKey,
                                                        'items.' +
                                                            index +
                                                            '.note',
                                                    );
                                                }}
                                                onBlur={() =>
                                                    operationsValidation.validateField(
                                                        noteFieldKey,
                                                    )
                                                }
                                                error={operationFieldError(
                                                    noteFieldKey,
                                                    'items.' + index + '.note',
                                                )}
                                                describedBy="inventory-stocktake-guidance"
                                            />
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    stocktakeLines.length === 1
                                                }
                                                onClick={() => {
                                                    operationsValidation.clearErrors();
                                                    setOperationServerErrors(
                                                        {},
                                                    );
                                                    setStocktakeLines((old) =>
                                                        old.filter(
                                                            (_, itemIndex) =>
                                                                itemIndex !==
                                                                index,
                                                        ),
                                                    );
                                                }}
                                            >
                                                حذف
                                            </Button>
                                        </div>
                                    );
                                })}
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={stocktakeLines.length >= 100}
                                        onClick={() =>
                                            setStocktakeLines((old) => [
                                                ...old,
                                                {
                                                    product_id: '',
                                                    counted_quantity: '',
                                                    note: '',
                                                },
                                            ])
                                        }
                                    >
                                        افزودن قلم
                                    </Button>
                                    <Button
                                        disabled={
                                            !canManageInventory || processing
                                        }
                                    >
                                        ثبت موجودی‌گیری
                                    </Button>
                                </div>
                            </form>
                            <DataTable
                                data={rows(records.stocktakes)}
                                empty="موجودی‌گیری ثبت نشده است."
                                columns={[
                                    { key: 'recorded_at', label: 'زمان ثبت' },
                                    { key: 'warehouse_name', label: 'انبار' },
                                    { key: 'reason', label: 'علت' },
                                    { key: 'actor_name', label: 'ثبت‌کننده' },
                                ]}
                            />
                            <DataTable
                                data={rows(records.stocktakeItems)}
                                empty="قلمی در موجودی‌گیری‌های نمایش‌داده‌شده وجود ندارد."
                                columns={[
                                    {
                                        key: 'stocktake_id',
                                        label: 'شماره برگه',
                                    },
                                    { key: 'product_name', label: 'کالا' },
                                    {
                                        key: 'system_quantity',
                                        label: 'مانده سیستم',
                                    },
                                    {
                                        key: 'entered_quantity',
                                        label: 'مقدار ثبت‌شده',
                                        render: (row) =>
                                            display(
                                                row.entered_quantity ??
                                                    row.counted_quantity,
                                            ),
                                    },
                                    {
                                        key: 'entered_unit_name',
                                        label: 'واحد شمارش',
                                        render: (row) =>
                                            display(
                                                row.entered_unit_symbol ||
                                                    row.entered_unit_name ||
                                                    row.product_unit ||
                                                    'واحد پایه',
                                            ),
                                    },
                                    {
                                        key: 'counted_quantity',
                                        label: 'شمارش (واحد پایه)',
                                    },
                                    {
                                        key: 'difference_quantity',
                                        label: 'اختلاف (واحد پایه)',
                                    },
                                    { key: 'note', label: 'یادداشت' },
                                ]}
                            />
                        </>,
                    )}
                    {panel(
                        'مانده موجودی',
                        'موجودی به تفکیک انبار و کالا.',
                        <>
                            <DataTable
                                data={balances}
                                empty="هنوز گردش موجودی ثبت نشده است."
                                columns={[
                                    { key: 'product_name', label: 'کالا' },
                                    { key: 'sku', label: 'کد' },
                                    { key: 'warehouse_name', label: 'انبار' },
                                    { key: 'quantity', label: 'موجودی' },
                                    {
                                        key: 'unit_symbol',
                                        label: 'واحد',
                                        render: (row) =>
                                            display(
                                                row.unit_symbol ||
                                                    row.unit_name ||
                                                    '—',
                                            ),
                                    },
                                    {
                                        key: 'available_quantity',
                                        label: 'موجودی آزاد',
                                    },
                                ]}
                            />
                            <Pager value={records.balances} />
                        </>,
                    )}
                    {panel(
                        'موجودی ردیابی‌شده به تفکیک بچ و سریال',
                        'مانده فقط برای واحدهایی نمایش داده می‌شود که شناسه GS1 آن‌ها در گردش‌های ورود و انتقال ثبت شده است؛ این جدول جایگزین ماندهٔ عمومی کالا نیست.',
                        <>
                            <DataTable
                                data={traceabilityBalances}
                                empty="هنوز بچ یا سریال قابل ردیابی ثبت نشده است."
                                columns={[
                                    { key: 'product_name', label: 'کالا' },
                                    { key: 'sku', label: 'کد کالا' },
                                    { key: 'warehouse_name', label: 'انبار' },
                                    {
                                        key: 'kind',
                                        label: 'نوع شناسه',
                                        render: (row) =>
                                            row.kind === 'serial'
                                                ? 'سریال'
                                                : 'بچ',
                                    },
                                    { key: 'identifier', label: 'شناسه' },
                                    {
                                        key: 'on_hand_quantity',
                                        label: 'مانده ردیابی‌شده',
                                    },
                                    {
                                        key: 'expiry_ai',
                                        label: 'تاریخ انقضا (GS1)',
                                    },
                                    {
                                        key: 'best_before_ai',
                                        label: 'بهترین زمان مصرف (GS1)',
                                    },
                                ]}
                            />
                            <Pager value={records.traceabilityBalances} />
                        </>,
                    )}
                    {panel(
                        'رزرو مستقل موجودی',
                        'مقدار رزروشده از موجودی آزاد کسر می‌شود؛ می‌توانید بچ مشخص کنید یا شماره‌سریال دقیق را انتخاب کنید.',
                        <>
                            <form
                                onSubmit={submitConfirmed(
                                    '/inventory/reservations',
                                    () => ({
                                        warehouse_id: Number(
                                            val(
                                                'manual_reservation_warehouse_id',
                                            ),
                                        ),
                                        reference:
                                            val(
                                                'manual_reservation_reference',
                                            ) || null,
                                        reason: val(
                                            'manual_reservation_reason',
                                        ),
                                        items: manualReservationLines.map(
                                            (line) => {
                                                const trackingMode = String(
                                                    products.find(
                                                        (product) =>
                                                            Number(
                                                                product.id,
                                                            ) ===
                                                            Number(
                                                                line.product_id,
                                                            ),
                                                    )?.tracking_mode ?? 'none',
                                                );

                                                return {
                                                    product_id: Number(
                                                        line.product_id,
                                                    ),
                                                    quantity: line.quantity,
                                                    ...(trackingMode ===
                                                        'lot' &&
                                                    line.lot_number.trim() !==
                                                        ''
                                                        ? {
                                                              lot_number:
                                                                  line.lot_number.trim(),
                                                          }
                                                        : {}),
                                                    ...(trackingMode ===
                                                    'serial'
                                                        ? {
                                                              serial_numbers:
                                                                  line.serial_numbers_text
                                                                      .split(
                                                                          /[,\r\n;]+/,
                                                                      )
                                                                      .map(
                                                                          (
                                                                              serial,
                                                                          ) =>
                                                                              serial.trim(),
                                                                      )
                                                                      .filter(
                                                                          (
                                                                              serial,
                                                                          ) =>
                                                                              serial !==
                                                                              '',
                                                                      ),
                                                          }
                                                        : {}),
                                                };
                                            },
                                        ),
                                        idempotency_key: key(),
                                    }),
                                    'اقلام انتخاب‌شده از موجودی آزاد انبار رزرو شوند؟',
                                    () => {
                                        setManualReservationLines([
                                            {
                                                key: 0,
                                                product_id: '',
                                                quantity: '1',
                                                lot_number: '',
                                                serial_numbers_text: '',
                                            },
                                        ]);
                                        manualReservationLineKey.current = 1;
                                        set('manual_reservation_reference', '');
                                        set('manual_reservation_reason', '');
                                        set(
                                            'manual_reservation_warehouse_id',
                                            '',
                                        );
                                    },
                                )}
                                className="space-y-3"
                            >
                                <div className="grid gap-3 md:grid-cols-3">
                                    <SelectField
                                        label="انبار"
                                        value={val(
                                            'manual_reservation_warehouse_id',
                                        )}
                                        onChange={(value) =>
                                            set(
                                                'manual_reservation_warehouse_id',
                                                value,
                                            )
                                        }
                                        options={optionRows(
                                            inventoryWriteWarehouses,
                                        )}
                                        required
                                    />
                                    <Field
                                        label="مرجع (اختیاری)"
                                        value={val(
                                            'manual_reservation_reference',
                                        )}
                                        onChange={(value) =>
                                            set(
                                                'manual_reservation_reference',
                                                value,
                                            )
                                        }
                                    />
                                    <Field
                                        label="علت رزرو"
                                        value={val('manual_reservation_reason')}
                                        onChange={(value) =>
                                            set(
                                                'manual_reservation_reason',
                                                value,
                                            )
                                        }
                                        required
                                    />
                                </div>
                                {manualReservationLines.map((line, index) => {
                                    const selectedProductIds =
                                        manualReservationLines
                                            .filter(
                                                (other) =>
                                                    other.key !== line.key,
                                            )
                                            .map((other) => other.product_id);
                                    const eligibleProducts = products.filter(
                                        (product) =>
                                            product.status === 'active' &&
                                            product.track_inventory &&
                                            !selectedProductIds.includes(
                                                String(product.id),
                                            ),
                                    );
                                    const selectedProduct = products.find(
                                        (product) =>
                                            Number(product.id) ===
                                            Number(line.product_id),
                                    );
                                    const trackingMode = String(
                                        selectedProduct?.tracking_mode ??
                                            'none',
                                    );

                                    return (
                                        <div
                                            key={line.key}
                                            className="grid gap-3 rounded-xl border p-3 md:grid-cols-2 xl:grid-cols-[2fr_1fr_1.5fr_auto]"
                                        >
                                            <SelectField
                                                label={`کالا ${index + 1}`}
                                                value={line.product_id}
                                                onChange={(value) =>
                                                    setManualReservationLines(
                                                        (old) =>
                                                            old.map((item) =>
                                                                item.key ===
                                                                line.key
                                                                    ? {
                                                                          ...item,
                                                                          product_id:
                                                                              value,
                                                                          lot_number:
                                                                              '',
                                                                          serial_numbers_text:
                                                                              '',
                                                                      }
                                                                    : item,
                                                            ),
                                                    )
                                                }
                                                options={optionRows(
                                                    eligibleProducts,
                                                )}
                                                required
                                            />
                                            <Field
                                                label="مقدار رزرو"
                                                type="number"
                                                min={0.0001}
                                                step={0.0001}
                                                value={line.quantity}
                                                onChange={(value) =>
                                                    setManualReservationLines(
                                                        (old) =>
                                                            old.map((item) =>
                                                                item.key ===
                                                                line.key
                                                                    ? {
                                                                          ...item,
                                                                          quantity:
                                                                              value,
                                                                      }
                                                                    : item,
                                                            ),
                                                    )
                                                }
                                                required
                                            />
                                            {trackingMode === 'lot' ? (
                                                <Field
                                                    label="شماره بچ/لات (اختیاری)"
                                                    value={line.lot_number}
                                                    placeholder="در صورت خالی بودن، FEFO اعمال می‌شود"
                                                    onChange={(value) =>
                                                        setManualReservationLines(
                                                            (old) =>
                                                                old.map(
                                                                    (item) =>
                                                                        item.key ===
                                                                        line.key
                                                                            ? {
                                                                                  ...item,
                                                                                  lot_number:
                                                                                      value,
                                                                              }
                                                                            : item,
                                                                ),
                                                        )
                                                    }
                                                />
                                            ) : null}
                                            {trackingMode === 'serial' ? (
                                                <Field
                                                    label="شماره‌سریال‌ها"
                                                    value={
                                                        line.serial_numbers_text
                                                    }
                                                    placeholder="SERIAL-001, SERIAL-002"
                                                    required
                                                    onChange={(value) =>
                                                        setManualReservationLines(
                                                            (old) =>
                                                                old.map(
                                                                    (item) =>
                                                                        item.key ===
                                                                        line.key
                                                                            ? {
                                                                                  ...item,
                                                                                  serial_numbers_text:
                                                                                      value,
                                                                              }
                                                                            : item,
                                                                ),
                                                        )
                                                    }
                                                />
                                            ) : null}
                                            <div className="flex items-end">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    disabled={
                                                        manualReservationLines.length ===
                                                            1 || processing
                                                    }
                                                    onClick={() =>
                                                        setManualReservationLines(
                                                            (old) =>
                                                                old.filter(
                                                                    (item) =>
                                                                        item.key !==
                                                                        line.key,
                                                                ),
                                                        )
                                                    }
                                                >
                                                    حذف قلم
                                                </Button>
                                            </div>
                                        </div>
                                    );
                                })}
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={
                                            manualReservationLines.length >=
                                                100 || processing
                                        }
                                        onClick={() =>
                                            setManualReservationLines((old) => [
                                                ...old,
                                                {
                                                    key: manualReservationLineKey.current++,
                                                    product_id: '',
                                                    quantity: '1',
                                                    lot_number: '',
                                                    serial_numbers_text: '',
                                                },
                                            ])
                                        }
                                    >
                                        افزودن قلم
                                    </Button>
                                    <Button
                                        disabled={
                                            !canManageInventory || processing
                                        }
                                    >
                                        ثبت رزرو
                                    </Button>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    حداکثر ۱۰۰ قلم در هر درخواست. برای کالای
                                    بچ‌محور می‌توانید بچ مشخص کنید یا تخصیص FEFO
                                    را به سیستم بسپارید؛ برای کالای سریالی باید
                                    به تعداد واحدها، شماره‌سریال یکتا وارد شود.
                                </p>
                            </form>
                            <DataTable
                                data={manualReservations}
                                empty="رزرو مستقلی ثبت نشده است."
                                columns={[
                                    { key: 'created_at', label: 'زمان ثبت' },
                                    { key: 'product_name', label: 'کالا' },
                                    { key: 'sku', label: 'کد کالا' },
                                    { key: 'warehouse_name', label: 'انبار' },
                                    { key: 'reference', label: 'مرجع' },
                                    { key: 'quantity', label: 'مقدار' },
                                    {
                                        key: 'traceability_summary',
                                        label: 'شناسه رهگیری',
                                        render: (row) =>
                                            String(
                                                row.traceability_summary ??
                                                    'بدون رهگیری',
                                            ),
                                    },
                                    {
                                        key: 'status',
                                        label: 'وضعیت',
                                        render: (row) =>
                                            row.status === 'reserved'
                                                ? 'رزرو فعال'
                                                : row.status === 'consumed'
                                                  ? 'مصرف‌شده'
                                                  : 'آزادشده',
                                    },
                                    { key: 'reason', label: 'علت' },
                                    {
                                        key: 'actions',
                                        label: 'عملیات',
                                        render: (row) =>
                                            row.status === 'reserved' ? (
                                                <div className="flex flex-wrap gap-2">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            !canManageInventory ||
                                                            processing
                                                        }
                                                        onClick={() =>
                                                            confirmAndSend(
                                                                'رزرو آزاد شود و مقدار آن دوباره به موجودی آزاد برگردد؟',
                                                                '/inventory/reservations/' +
                                                                    row.id +
                                                                    '/release',
                                                                {
                                                                    idempotency_key:
                                                                        key(),
                                                                },
                                                            )
                                                        }
                                                    >
                                                        آزادسازی
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        disabled={
                                                            !canManageInventory ||
                                                            processing
                                                        }
                                                        onClick={() =>
                                                            confirmAndSend(
                                                                'رزرو مصرف شود؟ یک خروج در دفتر گردش موجودی ثبت خواهد شد.',
                                                                '/inventory/reservations/' +
                                                                    row.id +
                                                                    '/consume',
                                                                {
                                                                    idempotency_key:
                                                                        key(),
                                                                },
                                                            )
                                                        }
                                                    >
                                                        مصرف رزرو
                                                    </Button>
                                                </div>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    —
                                                </span>
                                            ),
                                    },
                                ]}
                            />
                            <Pager value={records.manualReservations} />
                        </>,
                    )}
                    {panel(
                        'اسناد انتقال انبار',
                        'هر انتقال یک سند مرجع دارد که با دو حرکت خروج و ورود در دفتر موجودی مرتبط است.',
                        <>
                            <DataTable
                                data={rows(records.transfers)}
                                empty="انتقالی ثبت نشده است."
                                columns={[
                                    { key: 'created_at', label: 'زمان' },
                                    { key: 'product_name', label: 'کالا' },
                                    { key: 'sku', label: 'کد' },
                                    {
                                        key: 'source_warehouse_name',
                                        label: 'از انبار',
                                    },
                                    {
                                        key: 'destination_warehouse_name',
                                        label: 'به انبار',
                                    },
                                    {
                                        key: 'entered_quantity',
                                        label: 'مقدار ثبت‌شده',
                                        render: (row) =>
                                            display(
                                                row.entered_quantity ??
                                                    row.quantity,
                                            ),
                                    },
                                    {
                                        key: 'entered_unit_name',
                                        label: 'واحد ورودی',
                                        render: (row) =>
                                            display(
                                                row.entered_unit_symbol ||
                                                    row.entered_unit_name ||
                                                    'واحد پایه',
                                            ),
                                    },
                                    {
                                        key: 'quantity',
                                        label: 'مقدار موجودی پایه',
                                    },
                                    { key: 'reason', label: 'دلیل' },
                                    { key: 'actor_name', label: 'ثبت‌کننده' },
                                ]}
                            />
                            <Pager value={records.transfers} />{' '}
                        </>,
                    )}
                    {panel(
                        'تاریخچه گردش موجودی',
                        'تمام ورودها، خروج‌ها، انتقال‌ها و اصلاحات ثبت‌شده در این فضای کاری.',
                        <>
                            <DataTable
                                data={movements}
                                empty="هنوز گردش موجودی ثبت نشده است."
                                columns={[
                                    { key: 'created_at', label: 'زمان' },
                                    { key: 'product_name', label: 'کالا' },
                                    { key: 'warehouse_name', label: 'انبار' },
                                    { key: 'type', label: 'نوع گردش' },
                                    {
                                        key: 'entered_quantity',
                                        label: 'مقدار ثبت‌شده',
                                        render: (row) =>
                                            display(
                                                row.entered_quantity ??
                                                    row.quantity,
                                            ),
                                    },
                                    {
                                        key: 'entered_unit_name',
                                        label: 'واحد ورودی',
                                        render: (row) =>
                                            display(
                                                row.entered_unit_symbol ||
                                                    row.entered_unit_name ||
                                                    row.stock_unit_symbol ||
                                                    row.stock_unit_name ||
                                                    row.product_unit ||
                                                    'واحد پایه',
                                            ),
                                    },
                                    {
                                        key: 'quantity',
                                        label: 'تغییر موجودی پایه',
                                    },
                                    {
                                        key: 'traceability',
                                        label: 'بچ / سریال و تاریخ GS1',
                                        render: (row) => {
                                            const traceability = Array.isArray(
                                                row.traceability,
                                            )
                                                ? (row.traceability as Record<
                                                      string,
                                                      unknown
                                                  >[])
                                                : [];
                                            return traceability.length
                                                ? traceability
                                                      .map((entry) =>
                                                          [
                                                              (entry.kind ===
                                                              'serial'
                                                                  ? 'سریال '
                                                                  : 'بچ ') +
                                                                  display(
                                                                      entry.identifier,
                                                                  ),
                                                              entry.quantity
                                                                  ? 'مقدار ' +
                                                                    display(
                                                                        entry.quantity,
                                                                    )
                                                                  : '',
                                                              entry.expiry_ai
                                                                  ? 'انقضا ' +
                                                                    display(
                                                                        entry.expiry_ai,
                                                                    )
                                                                  : '',
                                                              entry.best_before_ai
                                                                  ? 'بهترین زمان مصرف ' +
                                                                    display(
                                                                        entry.best_before_ai,
                                                                    )
                                                                  : '',
                                                          ]
                                                              .filter(Boolean)
                                                              .join('؛ '),
                                                      )
                                                      .join(' | ')
                                                : '—';
                                        },
                                    },
                                    { key: 'reason', label: 'دلیل' },
                                    {
                                        key: 'reference_type',
                                        label: 'نوع مرجع',
                                    },
                                    {
                                        key: 'reference_id',
                                        label: 'شناسه مرجع',
                                    },
                                ]}
                            />
                            <Pager value={records.movements} />
                        </>,
                    )}
                </>
            );
        if (
            section === 'purchasing' ||
            section === 'sales' ||
            section === 'pos'
        ) {
            const purchase = section === 'purchasing';
            const createPath = purchase ? '/purchasing' : '/sales';
            return (
                <>
                    {section === 'sales' && canManageFinancials
                        ? panel(
                              'سیاست تخفیف فروش',
                              'سقف تخفیف، حداقل حاشیه سود ناخالص کالاهای موجودی‌دار و آستانه‌های تأیید برای سفارش‌های جدید؛ کنترل حاشیه سود فقط با بهای میانگین معتبر و ارز یکسان سفارش انجام می‌شود.',
                              <form
                                  className="grid gap-3"
                                  onSubmit={(event) => {
                                      event.preventDefault();
                                      send(
                                          '/sales/discount-policy',
                                          {
                                              max_discount_percent: val(
                                                  'policy_max_discount_percent',
                                                  scalarString(
                                                      salesDiscountPolicy.max_discount_percent,
                                                      '0.00',
                                                  ),
                                              ),
                                              minimum_margin_percent: val(
                                                  'policy_minimum_margin_percent',
                                                  scalarString(
                                                      salesDiscountPolicy.minimum_margin_percent,
                                                      '0.00',
                                                  ),
                                              ),
                                              approval_level_1_threshold_percent:
                                                  val(
                                                      'policy_approval_level_1_threshold_percent',
                                                      scalarString(
                                                          salesDiscountPolicy.approval_level_1_threshold_percent,
                                                          '0.00',
                                                      ),
                                                  ),
                                              approval_level_2_threshold_percent:
                                                  val(
                                                      'policy_approval_level_2_threshold_percent',
                                                      scalarString(
                                                          salesDiscountPolicy.approval_level_2_threshold_percent,
                                                          '0.00',
                                                      ),
                                                  ),
                                          },
                                          'patch',
                                      );
                                  }}
                              >
                                  <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                      <Field
                                          label="حداکثر تخفیف مجاز (%)"
                                          value={val(
                                              'policy_max_discount_percent',
                                              scalarString(
                                                  salesDiscountPolicy.max_discount_percent,
                                                  '0.00',
                                              ),
                                          )}
                                          onChange={(value) =>
                                              set(
                                                  'policy_max_discount_percent',
                                                  value,
                                              )
                                          }
                                          type="number"
                                          min={0}
                                          max={100}
                                          step={0.01}
                                          required
                                      />
                                      <Field
                                          label="حداقل حاشیه سود ناخالص (%)"
                                          value={val(
                                              'policy_minimum_margin_percent',
                                              scalarString(
                                                  salesDiscountPolicy.minimum_margin_percent,
                                                  '0.00',
                                              ),
                                          )}
                                          onChange={(value) =>
                                              set(
                                                  'policy_minimum_margin_percent',
                                                  value,
                                              )
                                          }
                                          type="number"
                                          min={0}
                                          max={100}
                                          step={0.01}
                                          required
                                      />
                                      <Field
                                          label="آستانه تأیید اول (%)"
                                          value={val(
                                              'policy_approval_level_1_threshold_percent',
                                              scalarString(
                                                  salesDiscountPolicy.approval_level_1_threshold_percent,
                                                  '0.00',
                                              ),
                                          )}
                                          onChange={(value) =>
                                              set(
                                                  'policy_approval_level_1_threshold_percent',
                                                  value,
                                              )
                                          }
                                          type="number"
                                          min={0}
                                          max={100}
                                          step={0.01}
                                          required
                                      />
                                      <Field
                                          label="آستانه تأیید دوم (%)"
                                          value={val(
                                              'policy_approval_level_2_threshold_percent',
                                              scalarString(
                                                  salesDiscountPolicy.approval_level_2_threshold_percent,
                                                  '0.00',
                                              ),
                                          )}
                                          onChange={(value) =>
                                              set(
                                                  'policy_approval_level_2_threshold_percent',
                                                  value,
                                              )
                                          }
                                          type="number"
                                          min={0}
                                          max={100}
                                          step={0.01}
                                          required
                                      />
                                  </div>
                                  <div className="flex flex-wrap items-center justify-between gap-3">
                                      <p className="text-xs text-muted-foreground">
                                          {salesDiscountPolicy.configured ===
                                          true
                                              ? 'نسخه سیاست: ' +
                                                display(
                                                    salesDiscountPolicy.revision,
                                                )
                                              : 'سیاست هنوز پیکربندی نشده؛ تا زمان تعیین سقف، تخفیف فعال نیست.'}{' '}
                                          آستانه دوم باید کمتر از آستانه اول
                                          نباشد و هیچ‌کدام از سقف تخفیف بیشتر
                                          نیستند.
                                      </p>
                                      <Button
                                          type="submit"
                                          size="sm"
                                          disabled={
                                              processing || !canManageFinancials
                                          }
                                      >
                                          ذخیره سیاست تخفیف
                                      </Button>
                                  </div>
                              </form>,
                          )
                        : null}
                    {section === 'sales' && pendingDiscountOrders.length > 0
                        ? panel(
                              'تأیید تخفیف سفارش‌های فروش',
                              'سفارش‌های دارای تخفیفِ نیازمند تأیید در اینجا نمایش داده می‌شوند. مرحله دوم به مجوز مدیریت عملیات و مالی نیاز دارد و باید توسط تأییدکننده‌ای متفاوت از مرحله اول ثبت شود.',
                              <div className="space-y-3">
                                  {pendingDiscountOrders.map((order) => {
                                      const requiredLevel = Number(
                                          order.discount_approval_required_level ??
                                              0,
                                      );
                                      const completedLevel = Number(
                                          order.discount_approval_completed_level ??
                                              0,
                                      );
                                      const nextLevel = completedLevel + 1;
                                      const approvals =
                                          discountApprovals[String(order.id)] ??
                                          [];
                                      const canApprove =
                                          nextLevel === 1
                                              ? canManage
                                              : nextLevel === 2
                                                ? canManage &&
                                                  canManageFinancials
                                                : false;

                                      return (
                                          <div
                                              key={String(order.id)}
                                              className="grid gap-3 rounded-xl border p-3 lg:grid-cols-[minmax(0,1fr)_minmax(16rem,0.8fr)]"
                                          >
                                              <div className="min-w-0 space-y-1">
                                                  <div className="flex flex-wrap items-center gap-2">
                                                      <p className="font-semibold">
                                                          سفارش{' '}
                                                          {display(
                                                              order.number ??
                                                                  order.id,
                                                          )}
                                                      </p>
                                                      <Badge variant="secondary">
                                                          مرحله{' '}
                                                          {nextLevel.toLocaleString(
                                                              'fa-IR',
                                                          )}{' '}
                                                          از{' '}
                                                          {requiredLevel.toLocaleString(
                                                              'fa-IR',
                                                          )}
                                                      </Badge>
                                                  </div>
                                                  <p className="text-xs text-muted-foreground">
                                                      تخفیف{' '}
                                                      {display(
                                                          order.discount_total_amount,
                                                      )}{' '}
                                                      از مبلغ ناخالص{' '}
                                                      {display(
                                                          order.gross_total_amount,
                                                      )}{' '}
                                                      ·{' '}
                                                      {display(
                                                          order.discount_reason,
                                                      )}
                                                  </p>
                                                  {approvals.map((approval) => (
                                                      <p
                                                          key={String(
                                                              approval.id,
                                                          )}
                                                          className="text-xs text-muted-foreground"
                                                      >
                                                          مرحله{' '}
                                                          {display(
                                                              approval.approval_level,
                                                          )}{' '}
                                                          ·{' '}
                                                          {display(
                                                              approval.approver_name,
                                                          )}{' '}
                                                          ·{' '}
                                                          {display(
                                                              approval.approved_at,
                                                          )}
                                                          {approval.reason
                                                              ? ' · ' +
                                                                display(
                                                                    approval.reason,
                                                                )
                                                              : ''}
                                                      </p>
                                                  ))}
                                              </div>
                                              {canApprove ? (
                                                  <div className="flex flex-wrap items-center gap-2">
                                                      <Input
                                                          value={
                                                              discountApprovalReasons[
                                                                  Number(
                                                                      order.id,
                                                                  )
                                                              ] ?? ''
                                                          }
                                                          onChange={(event) =>
                                                              setDiscountApprovalReasons(
                                                                  (
                                                                      current,
                                                                  ) => ({
                                                                      ...current,
                                                                      [Number(
                                                                          order.id,
                                                                      )]:
                                                                          event
                                                                              .target
                                                                              .value,
                                                                  }),
                                                              )
                                                          }
                                                          placeholder="شرح تأیید تخفیف"
                                                          maxLength={255}
                                                          minLength={5}
                                                          aria-label={`شرح تأیید تخفیف سفارش ${display(order.number ?? order.id)}`}
                                                      />
                                                      <Button
                                                          type="button"
                                                          size="sm"
                                                          disabled={
                                                              processing ||
                                                              (
                                                                  discountApprovalReasons[
                                                                      Number(
                                                                          order.id,
                                                                      )
                                                                  ] ?? ''
                                                              ).trim().length <
                                                                  5
                                                          }
                                                          onClick={() =>
                                                              approveSaleDiscount(
                                                                  order,
                                                              )
                                                          }
                                                      >
                                                          تأیید مرحله{' '}
                                                          {nextLevel.toLocaleString(
                                                              'fa-IR',
                                                          )}
                                                      </Button>
                                                  </div>
                                              ) : (
                                                  <p className="self-center text-xs text-muted-foreground">
                                                      {nextLevel === 2
                                                          ? 'در انتظار مدیر مالی مجاز برای تأیید مرحله دوم'
                                                          : 'برای تأیید این سفارش، دسترسی مدیریت عملیات لازم است.'}
                                                  </p>
                                              )}
                                          </div>
                                      );
                                  })}
                              </div>,
                          )
                        : null}
                    {section === 'pos' && canManageFinancials ? (
                        accounts.length > 0 ? (
                            panel(
                                'حساب دریافت POS',
                                'حساب دریافت را انتخاب کنید؛ مبلغ برابر جمع سند خواهد بود و سرفصل درآمد مطابق کدینگ مالی Workspace ثبت می‌شود.',
                                <div
                                    id="pos-finalization-settings"
                                    className="grid gap-3"
                                    data-lenya-tour-target="pos-finalization-account"
                                >
                                    <SelectField
                                        id="pos-finalization-account"
                                        label="حساب دریافت"
                                        value={val('pos_account')}
                                        onChange={(value) => {
                                            set('pos_account', value);
                                            clearOperationFieldError(
                                                'pos.finalization.financial_account_id',
                                                'financial_account_id',
                                            );
                                        }}
                                        onBlur={() =>
                                            operationsValidation.validateField(
                                                'pos.finalization.financial_account_id',
                                            )
                                        }
                                        error={operationFieldError(
                                            'pos.finalization.financial_account_id',
                                            'financial_account_id',
                                        )}
                                        options={optionRows(
                                            accounts.filter(
                                                (account) =>
                                                    account.type === 'cash' &&
                                                    account.currency ===
                                                        props.workspace
                                                            .currency,
                                            ),
                                        )}
                                        describedBy="pos-finalization-account-hint"
                                        required
                                    />
                                    <p
                                        id="pos-finalization-account-hint"
                                        role="note"
                                        className="text-xs leading-5 text-muted-foreground"
                                    >
                                        {translate(
                                            locale,
                                            'operations.pos.receivingAccountHint',
                                        )}
                                    </p>
                                </div>,
                            )
                        ) : (
                            <p
                                role="status"
                                className="rounded-lg border bg-muted/40 p-3 text-sm"
                                data-lenya-tour-target="pos-finalization-account"
                            >
                                حساب مالی فعال و مجاز برای دریافت POS در این
                                شعبه موجود نیست. پیش از نهایی‌سازی، یک حساب مالی
                                فعال برای این شعبه تعریف کنید.
                            </p>
                        )
                    ) : section === 'pos' ? (
                        <p
                            role="status"
                            className="rounded-lg border bg-muted/40 p-3 text-sm"
                        >
                            برای نهایی‌سازی فروش POS و دریافت وجه، مجوز مدیریت
                            مالی لازم است. امکان ایجاد پیش‌نویس فروش همچنان به
                            مجوز عملیات وابسته است.
                        </p>
                    ) : null}
                    {section === 'sales' ? (
                        <p
                            role="note"
                            className="mb-3 rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground"
                        >
                            {translate(locale, 'operations.sales.draftHint')}
                        </p>
                    ) : null}
                    {panel(
                        purchase ? 'پیش‌نویس سفارش خرید' : 'پیش‌نویس سفارش فروش',
                        'چند قلم در یک سند؛ مبالغ و واحد پول فقط با ورودی صریح کاربر ثبت می‌شوند.',
                        <form
                            id="operations-order-draft-form"
                            data-lenya-tour-target={
                                section === 'purchasing' && canManage
                                    ? 'purchasing-order-draft'
                                    : section === 'pos'
                                      ? 'pos-sale-draft'
                                      : undefined
                            }
                            noValidate
                            onSubmit={submitOperationsValidated(
                                'operations-order-draft-form',
                                [
                                    'order.party_id',
                                    'order.warehouse_id',
                                    'order.currency',
                                    'order.items',
                                    ...lineItems.flatMap((_, index) => [
                                        'order.items.' + index + '.product_id',
                                        'order.items.' + index + '.unit_id',
                                        'order.items.' + index + '.quantity',
                                        'order.items.' + index + '.unit_price',
                                        'order.items.' +
                                            index +
                                            '.weight_method',
                                        'order.items.' + index + '.weight_unit',
                                        'order.items.' +
                                            index +
                                            '.gross_weight',
                                        'order.items.' + index + '.tare_weight',
                                        'order.items.' + index + '.net_weight',
                                    ]),
                                ],
                                createPath,
                                () => ({
                                    party_id: val('party_id')
                                        ? Number(val('party_id'))
                                        : null,
                                    warehouse_id: Number(val('warehouse_id')),
                                    currency: val(
                                        'currency',
                                        props.workspace.currency,
                                    ).toUpperCase(),
                                    ...(section === 'pos' &&
                                    selectedPosPriceList
                                        ? {
                                              price_list_id:
                                                  Number(selectedPosPriceList),
                                          }
                                        : {}),
                                    idempotency_key: key(),
                                    items: lineItems.map((line) => ({
                                        product_id: Number(line.product_id),
                                        unit_id: line.unit_id
                                            ? Number(line.unit_id)
                                            : null,
                                        quantity: line.weight_method
                                            ? null
                                            : line.quantity,
                                        unit_price: line.unit_price,
                                        ...(line.weight_method
                                            ? {
                                                  weight_method:
                                                      line.weight_method,
                                                  weight_unit: line.weight_unit,
                                                  gross_weight:
                                                      line.weight_method ===
                                                      'gross_tare'
                                                          ? line.gross_weight
                                                          : null,
                                                  tare_weight:
                                                      line.weight_method ===
                                                      'gross_tare'
                                                          ? line.tare_weight
                                                          : null,
                                                  net_weight:
                                                      line.weight_method ===
                                                      'net'
                                                          ? line.net_weight
                                                          : null,
                                              }
                                            : {}),
                                    })),
                                }),
                                'post',
                                true,
                            )}
                            className="space-y-4"
                        >
                            <p
                                id="operations-order-header-guidance"
                                role="note"
                                className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground"
                            >
                                {translate(
                                    locale,
                                    'operations.order.headerHint',
                                )}
                            </p>
                            {purchase ? (
                                <p
                                    role="note"
                                    className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground"
                                >
                                    {translate(
                                        locale,
                                        'operations.purchasing.draftHint',
                                    )}
                                </p>
                            ) : null}
                            {canManage ? (
                                <div className="flex justify-start">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            setScannerTarget('order');
                                            setScannerOpen(true);
                                        }}
                                    >
                                        <ScanLine aria-hidden="true" />
                                        افزودن اقلام با اسکن پیوسته
                                    </Button>
                                </div>
                            ) : null}
                            <div className="grid gap-3 md:grid-cols-3">
                                <SelectField
                                    id="operations-order-party"
                                    label={purchase ? 'تأمین‌کننده' : 'مشتری'}
                                    value={val('party_id')}
                                    onChange={(v) => {
                                        set('party_id', v);
                                        clearOperationFieldError(
                                            'order.party_id',
                                            'party_id',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'order.party_id',
                                        )
                                    }
                                    error={operationFieldError(
                                        'order.party_id',
                                        'party_id',
                                    )}
                                    options={optionRows(
                                        parties.filter(
                                            (p) =>
                                                p.status === 'active' &&
                                                (purchase
                                                    ? p.type !== 'customer'
                                                    : p.type !== 'supplier'),
                                        ),
                                    )}
                                    onEmptyClick={() =>
                                        openPrerequisiteGuide('party')
                                    }
                                    describedBy="operations-order-header-guidance"
                                />
                                <SelectField
                                    id="operations-order-warehouse"
                                    label="انبار"
                                    value={val('warehouse_id')}
                                    onChange={(v) => {
                                        if (selectedPosPriceList)
                                            setLineItems((items) =>
                                                items.map((item) => ({
                                                    ...item,
                                                    unit_price: '',
                                                })),
                                            );
                                        set('warehouse_id', v);
                                        setSelectedPosPriceList('');
                                        clearOperationFieldError(
                                            'order.warehouse_id',
                                            'warehouse_id',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'order.warehouse_id',
                                        )
                                    }
                                    error={operationFieldError(
                                        'order.warehouse_id',
                                        'warehouse_id',
                                    )}
                                    options={optionRows(
                                        warehouses.filter(
                                            (warehouse) =>
                                                warehouse.status === 'active',
                                        ),
                                    )}
                                    required
                                    onEmptyClick={() =>
                                        openPrerequisiteGuide('warehouse')
                                    }
                                    describedBy="operations-order-header-guidance"
                                />
                                <Field
                                    id="operations-order-currency"
                                    label="واحد پول (کد ISO)"
                                    value={val(
                                        'currency',
                                        props.workspace.currency,
                                    )}
                                    onChange={(v) => {
                                        if (selectedPosPriceList)
                                            setLineItems((items) =>
                                                items.map((item) => ({
                                                    ...item,
                                                    unit_price: '',
                                                })),
                                            );
                                        set('currency', v.toUpperCase());
                                        setSelectedPosPriceList('');
                                        clearOperationFieldError(
                                            'order.currency',
                                            'currency',
                                        );
                                    }}
                                    onBlur={() =>
                                        operationsValidation.validateField(
                                            'order.currency',
                                        )
                                    }
                                    error={operationFieldError(
                                        'order.currency',
                                        'currency',
                                    )}
                                    placeholder="کد مورد توافق"
                                    required
                                    describedBy="operations-order-header-guidance"
                                />
                                {null}
                            </div>
                            {section === 'pos' ? (
                                <div className="space-y-2 rounded-lg border p-3">
                                    <SelectField
                                        id="operations-order-price-list"
                                        label="قیمت‌نامه معتبر برای این انبار و ارز"
                                        value={selectedPosPriceList}
                                        onChange={(v) => {
                                            setSelectedPosPriceList(v);
                                            const list =
                                                availablePosPriceLists.find(
                                                    (item) =>
                                                        String(item.id) === v,
                                                );
                                            const prices = list
                                                ? Object.fromEntries(
                                                      list.items.map((item) => [
                                                          item.productId,
                                                          item.unitPrice,
                                                      ]),
                                                  )
                                                : {};
                                            setLineItems((current) =>
                                                current.map((line) => {
                                                    const listedPrice =
                                                        line.product_id
                                                            ? prices[
                                                                  Number(
                                                                      line.product_id,
                                                                  )
                                                              ]
                                                            : undefined;
                                                    return {
                                                        ...line,
                                                        product_id:
                                                            listedPrice ===
                                                            undefined
                                                                ? ''
                                                                : line.product_id,
                                                        unit_price:
                                                            listedPrice ?? '',
                                                    };
                                                }),
                                            );
                                        }}
                                        options={availablePosPriceLists.map(
                                            (list) => ({
                                                value: String(list.id),
                                                label:
                                                    list.name +
                                                    ' · ' +
                                                    list.currency +
                                                    (list.branchId === null
                                                        ? ' · کل فضای کاری'
                                                        : ' · شعبه'),
                                            }),
                                        )}
                                        describedBy="operations-order-header-guidance"
                                    />
                                    <p
                                        role="note"
                                        className="text-xs leading-5 text-muted-foreground"
                                    >
                                        {translate(
                                            locale,
                                            'operations.pos.priceListHint',
                                        )}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {storePriceListsLoaded
                                            ? availablePosPriceLists.length
                                                ? 'فقط قیمت‌نامه‌های فعال و منطبق با ارز و انبار انتخاب‌شده نمایش داده می‌شوند.'
                                                : 'برای این ارز و انبار قیمت‌نامه فعالی وجود ندارد؛ قیمت هر قلم را دستی وارد کنید.'
                                            : 'در حال دریافت قیمت‌نامه‌ها...'}
                                    </p>
                                </div>
                            ) : null}
                            <Lines
                                locale={locale}
                                value={lineItems}
                                onChange={setLineItems}
                                currency={props.workspace.currency}
                                products={products.filter(
                                    (p) => p.status === 'active',
                                )}
                                units={rows(records.units)}
                                unitConversions={rows(records.unitConversions)}
                                conversionPurpose={
                                    purchase ? 'purchase' : 'sales'
                                }
                                allowAlternateUnits={section !== 'pos'}
                                priceMap={
                                    section === 'pos'
                                        ? selectedPosPriceMap
                                        : null
                                }
                                onProductMissing={() =>
                                    openPrerequisiteGuide('product')
                                }
                                fieldError={operationFieldError}
                                validateField={
                                    operationsValidation.validateField
                                }
                                clearFieldError={clearOperationFieldError}
                            />
                            <Button disabled={!canManage || processing}>
                                ایجاد پیش‌نویس
                            </Button>
                        </form>,
                    )}
                    {panel(
                        'اسناد',
                        'اسناد ثبت‌شده حذف یا بازنویسی نمی‌شوند؛ اصلاح از مسیر برگشت انجام می‌شود.',
                        <div
                            data-lenya-tour-target={
                                section === 'purchasing'
                                    ? 'purchasing-orders'
                                    : section === 'pos' && canManageFinancials
                                      ? 'pos-finalization'
                                      : undefined
                            }
                        >
                            <DataTable
                                data={orders}
                                empty="سفارشی وجود ندارد."
                                columns={[
                                    { key: 'number', label: 'شماره سند' },
                                    { key: 'party_name', label: 'طرف تجاری' },
                                    { key: 'status', label: 'وضعیت' },
                                    ...(canViewFinancials
                                        ? [
                                              {
                                                  key: 'total_amount',
                                                  label: 'جمع سند',
                                              },
                                          ]
                                        : []),
                                    ...(canViewFinancials && !purchase
                                        ? [
                                              {
                                                  key: 'margin_snapshot',
                                                  label: 'بهای تمام‌شده / حاشیه سود',
                                                  render: (row: Row) => (
                                                      <div className="min-w-[13rem] space-y-2 text-xs">
                                                          {orderLines(
                                                              row.id,
                                                          ).map((line) => (
                                                              <div
                                                                  key={String(
                                                                      line.id,
                                                                  )}
                                                                  className="flex flex-wrap items-center justify-between gap-2"
                                                              >
                                                                  <span className="min-w-0 font-medium">
                                                                      {display(
                                                                          line.product_name,
                                                                      )}
                                                                  </span>
                                                                  <span className="text-muted-foreground tabular-nums">
                                                                      {line.unit_cost_snapshot ===
                                                                          null ||
                                                                      line.unit_cost_snapshot ===
                                                                          undefined
                                                                          ? 'بهای تمام‌شده ثبت نشده'
                                                                          : String(
                                                                                display(
                                                                                    line.unit_cost_snapshot,
                                                                                ),
                                                                            ) +
                                                                            ' ' +
                                                                            String(
                                                                                display(
                                                                                    line.margin_currency,
                                                                                ),
                                                                            )}
                                                                  </span>
                                                                  {line.gross_margin_percent_snapshot !==
                                                                      null &&
                                                                  line.gross_margin_percent_snapshot !==
                                                                      undefined ? (
                                                                      <span className="rounded-md bg-muted px-2 py-1 tabular-nums">
                                                                          حاشیه{' '}
                                                                          {display(
                                                                              line.gross_margin_percent_snapshot,
                                                                          )}
                                                                          ٪
                                                                      </span>
                                                                  ) : null}
                                                              </div>
                                                          ))}
                                                      </div>
                                                  ),
                                              },
                                          ]
                                        : []),
                                    { key: 'currency', label: 'واحد پول' },
                                    {
                                        key: 'actions',
                                        label: 'عملیات',
                                        render: (row) => (
                                            <div className="flex flex-wrap gap-2">
                                                {purchase &&
                                                canManageFinancials &&
                                                Array.isArray(
                                                    row.purchase_returns,
                                                ) ? (
                                                    <div className="basis-full space-y-2 rounded-md border p-2">
                                                        {(
                                                            row.purchase_returns as Row[]
                                                        ).map(
                                                            (
                                                                purchaseReturn,
                                                            ) => {
                                                                const returnId =
                                                                    Number(
                                                                        purchaseReturn.id,
                                                                    );
                                                                const refundJournalId =
                                                                    purchaseReturn.cash_refund_journal_entry_id;
                                                                if (
                                                                    !refundJournalId
                                                                )
                                                                    return null;
                                                                const reversalJournalId =
                                                                    purchaseReturn.reversal_journal_entry_id;
                                                                return (
                                                                    <div
                                                                        key={
                                                                            returnId
                                                                        }
                                                                        className="flex flex-wrap items-center gap-2 text-xs"
                                                                    >
                                                                        <span>
                                                                            بازپرداخت
                                                                            مرجوعی
                                                                            #
                                                                            {
                                                                                returnId
                                                                            }{' '}
                                                                            ·{' '}
                                                                            {display(
                                                                                purchaseReturn.cash_refund_amount,
                                                                            )}{' '}
                                                                            {display(
                                                                                purchaseReturn.cash_refund_currency,
                                                                            )}
                                                                        </span>
                                                                        {reversalJournalId ? (
                                                                            <Badge variant="outline">
                                                                                برگشت
                                                                                ثبت
                                                                                شد
                                                                                ·
                                                                                سند
                                                                                #
                                                                                {display(
                                                                                    reversalJournalId,
                                                                                )}
                                                                            </Badge>
                                                                        ) : (
                                                                            <>
                                                                                <Input
                                                                                    className="h-8 min-w-[12rem] flex-1"
                                                                                    maxLength={
                                                                                        500
                                                                                    }
                                                                                    minLength={
                                                                                        5
                                                                                    }
                                                                                    aria-label={`دلیل برگشت بازپرداخت مرجوعی ${returnId}`}
                                                                                    placeholder="دلیل برگشت بازپرداخت (حداقل ۵ نویسه)"
                                                                                    value={
                                                                                        purchaseRefundReversalReasons[
                                                                                            returnId
                                                                                        ] ??
                                                                                        ''
                                                                                    }
                                                                                    onChange={(
                                                                                        event,
                                                                                    ) =>
                                                                                        setPurchaseRefundReversalReasons(
                                                                                            (
                                                                                                current,
                                                                                            ) => ({
                                                                                                ...current,
                                                                                                [returnId]:
                                                                                                    event
                                                                                                        .target
                                                                                                        .value,
                                                                                            }),
                                                                                        )
                                                                                    }
                                                                                />
                                                                                <Button
                                                                                    type="button"
                                                                                    size="sm"
                                                                                    variant="outline"
                                                                                    disabled={
                                                                                        processing ||
                                                                                        (
                                                                                            purchaseRefundReversalReasons[
                                                                                                returnId
                                                                                            ] ??
                                                                                            ''
                                                                                        ).trim()
                                                                                            .length <
                                                                                            5
                                                                                    }
                                                                                    onClick={() => {
                                                                                        const reason =
                                                                                            (
                                                                                                purchaseRefundReversalReasons[
                                                                                                    returnId
                                                                                                ] ??
                                                                                                ''
                                                                                            ).trim();
                                                                                        confirmAndSend(
                                                                                            'برگشت کامل سند بازپرداخت نقدی در دفترکل ثبت شود؟ سابقه اصلی حفظ خواهد شد.',
                                                                                            `/purchasing/${row.id}/returns/${returnId}/cash-refund/reverse`,
                                                                                            {
                                                                                                reason,
                                                                                                idempotency_key:
                                                                                                    key(),
                                                                                            },
                                                                                            'post',
                                                                                            () =>
                                                                                                setPurchaseRefundReversalReasons(
                                                                                                    (
                                                                                                        current,
                                                                                                    ) => ({
                                                                                                        ...current,
                                                                                                        [returnId]:
                                                                                                            '',
                                                                                                    }),
                                                                                                ),
                                                                                        );
                                                                                    }}
                                                                                >
                                                                                    برگشت
                                                                                    بازپرداخت
                                                                                </Button>
                                                                            </>
                                                                        )}
                                                                        {purchaseReturn.reversal_reason ? (
                                                                            <span className="text-muted-foreground">
                                                                                {display(
                                                                                    purchaseReturn.reversal_reason,
                                                                                )}
                                                                            </span>
                                                                        ) : null}
                                                                    </div>
                                                                );
                                                            },
                                                        )}
                                                    </div>
                                                ) : null}
                                                {(purchase
                                                    ? [
                                                          'draft',
                                                          'ordered',
                                                      ].includes(
                                                          String(row.status),
                                                      )
                                                    : String(row.status) ===
                                                      'draft') &&
                                                orderLines(row.id).some(
                                                    (line) =>
                                                        ['g', 'kg'].includes(
                                                            scalarString(
                                                                line.product_unit_ucum_code ??
                                                                    line.product_unit,
                                                            ).toLowerCase(),
                                                        ),
                                                ) ? (
                                                    <details className="min-w-[18rem] rounded-lg border p-3">
                                                        <summary className="cursor-pointer text-sm font-medium">
                                                            اصلاح وزن اقلام
                                                            پیش‌نویس
                                                        </summary>
                                                        <div className="mt-3 space-y-2">
                                                            {orderLines(row.id)
                                                                .filter(
                                                                    (line) =>
                                                                        [
                                                                            'g',
                                                                            'kg',
                                                                        ].includes(
                                                                            scalarString(
                                                                                line.product_unit_ucum_code ??
                                                                                    line.product_unit,
                                                                            ).toLowerCase(),
                                                                        ),
                                                                )
                                                                .map((line) => (
                                                                    <WeightEditCard
                                                                        key={
                                                                            line.id
                                                                        }
                                                                        workspaceId={
                                                                            workspaceId
                                                                        }
                                                                        orderId={Number(
                                                                            row.id,
                                                                        )}
                                                                        item={
                                                                            line
                                                                        }
                                                                        kind={
                                                                            purchase
                                                                                ? 'purchase'
                                                                                : 'sale'
                                                                        }
                                                                    />
                                                                ))}
                                                        </div>
                                                    </details>
                                                ) : null}
                                                {purchase &&
                                                [
                                                    'draft',
                                                    'ordered',
                                                    'partially_received',
                                                ].includes(
                                                    String(row.status),
                                                ) ? (
                                                    <details
                                                        className="min-w-[18rem] rounded-lg border p-3"
                                                        data-lenya-tour-target="purchasing-receive"
                                                    >
                                                        <summary className="cursor-pointer text-sm font-medium">
                                                            ثبت دریافت و وزن
                                                            محموله
                                                        </summary>
                                                        <div
                                                            id={`purchase-receipt-${row.id}`}
                                                            className="mt-3 space-y-3"
                                                        >
                                                            <p
                                                                id={`purchase-receipt-${row.id}-guidance`}
                                                                role="note"
                                                                className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground"
                                                            >
                                                                {translate(
                                                                    locale,
                                                                    'operations.purchasing.receiptHint',
                                                                )}
                                                            </p>
                                                            {canManage ? (
                                                                <div className="flex justify-start">
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        disabled={
                                                                            processing
                                                                        }
                                                                        onClick={() => {
                                                                            setScannerReceiptOrderId(
                                                                                Number(
                                                                                    row.id,
                                                                                ),
                                                                            );
                                                                            setScannerTarget(
                                                                                'receipt',
                                                                            );
                                                                            setScannerOpen(
                                                                                true,
                                                                            );
                                                                        }}
                                                                    >
                                                                        <ScanLine aria-hidden="true" />
                                                                        تکمیل
                                                                        مقدار
                                                                        دریافت
                                                                        با اسکن
                                                                    </Button>
                                                                </div>
                                                            ) : null}
                                                            {orderLines(
                                                                row.id,
                                                            ).map((line) => {
                                                                const remaining =
                                                                    remainingDecimalAmount(
                                                                        scalarString(
                                                                            line.quantity,
                                                                        ),
                                                                        scalarString(
                                                                            line.received_quantity ??
                                                                                '0',
                                                                        ),
                                                                    ) ??
                                                                    '0.0000';
                                                                const prefix = `receipt_${row.id}_${line.id}`;
                                                                const fieldPrefix =
                                                                    'operations.receipt.' +
                                                                    row.id +
                                                                    '.' +
                                                                    line.id +
                                                                    '.';
                                                                const productUnit =
                                                                    scalarString(
                                                                        line.product_unit_ucum_code ??
                                                                            line.product_unit,
                                                                    ).toLowerCase();
                                                                const weightEnabled =
                                                                    [
                                                                        'g',
                                                                        'kg',
                                                                    ].includes(
                                                                        productUnit,
                                                                    );
                                                                const weightMethod =
                                                                    val(
                                                                        prefix +
                                                                            '_method',
                                                                    );
                                                                const unitOptions =
                                                                    productUnit ===
                                                                    'kg'
                                                                        ? [
                                                                              {
                                                                                  value: 'kg',
                                                                                  label: 'کیلوگرم',
                                                                              },
                                                                              {
                                                                                  value: 'g',
                                                                                  label: 'گرم',
                                                                              },
                                                                          ]
                                                                        : productUnit ===
                                                                            'g'
                                                                          ? [
                                                                                {
                                                                                    value: 'g',
                                                                                    label: 'گرم',
                                                                                },
                                                                                {
                                                                                    value: 'kg',
                                                                                    label: 'کیلوگرم',
                                                                                },
                                                                            ]
                                                                          : [
                                                                                {
                                                                                    value: productUnit,
                                                                                    label:
                                                                                        productUnit ||
                                                                                        'واحد کالا',
                                                                                },
                                                                            ];

                                                                return (
                                                                    <div
                                                                        key={
                                                                            line.id
                                                                        }
                                                                        className="space-y-2 rounded-md bg-muted/30 p-3"
                                                                    >
                                                                        <p className="text-sm font-medium">
                                                                            {scalarString(
                                                                                line.product_name,
                                                                                'قلم سفارش',
                                                                            )}
                                                                        </p>
                                                                        {val(
                                                                            prefix +
                                                                                '_traceability_summary',
                                                                        ) ? (
                                                                            <p className="text-xs leading-5 text-muted-foreground">
                                                                                شناسه‌های
                                                                                ردیابی:{' '}
                                                                                {val(
                                                                                    prefix +
                                                                                        '_traceability_summary',
                                                                                )}
                                                                            </p>
                                                                        ) : null}
                                                                        {weightEnabled ? (
                                                                            <div className="grid gap-2 sm:grid-cols-2">
                                                                                <SelectField
                                                                                    id={`receipt-${line.id}-method`}
                                                                                    describedBy={`purchase-receipt-${row.id}-guidance`}
                                                                                    label="روش وزن‌کشی"
                                                                                    value={
                                                                                        weightMethod
                                                                                    }
                                                                                    onChange={(
                                                                                        v,
                                                                                    ) => {
                                                                                        set(
                                                                                            prefix +
                                                                                                '_method',
                                                                                            v,
                                                                                        );
                                                                                        set(
                                                                                            prefix +
                                                                                                '_quantity',
                                                                                            '',
                                                                                        );
                                                                                        [
                                                                                            'method',
                                                                                            'unit',
                                                                                            'gross',
                                                                                            'tare',
                                                                                            'net',
                                                                                        ].forEach(
                                                                                            (
                                                                                                field,
                                                                                            ) =>
                                                                                                clearOperationFieldError(
                                                                                                    fieldPrefix +
                                                                                                        field,
                                                                                                    'receipt_' +
                                                                                                        line.id +
                                                                                                        '_' +
                                                                                                        field,
                                                                                                ),
                                                                                        );
                                                                                    }}
                                                                                    onBlur={() =>
                                                                                        operationsValidation.validateField(
                                                                                            fieldPrefix +
                                                                                                'method',
                                                                                        )
                                                                                    }
                                                                                    error={operationFieldError(
                                                                                        fieldPrefix +
                                                                                            'method',
                                                                                        'receipt_' +
                                                                                            line.id +
                                                                                            '_method',
                                                                                    )}
                                                                                    options={[
                                                                                        {
                                                                                            value: '',
                                                                                            label: 'ورود مقدار عادی',
                                                                                        },
                                                                                        {
                                                                                            value: 'gross_tare',
                                                                                            label: 'ناخالص و وزن ظرف',
                                                                                        },
                                                                                        {
                                                                                            value: 'net',
                                                                                            label: 'وزن خالص',
                                                                                        },
                                                                                    ]}
                                                                                />
                                                                                {weightMethod ? (
                                                                                    <SelectField
                                                                                        id={`receipt-${line.id}-unit`}
                                                                                        describedBy={`purchase-receipt-${row.id}-guidance`}
                                                                                        label="واحد وزن"
                                                                                        value={val(
                                                                                            prefix +
                                                                                                '_unit',
                                                                                            productUnit,
                                                                                        )}
                                                                                        onChange={(
                                                                                            v,
                                                                                        ) => {
                                                                                            set(
                                                                                                prefix +
                                                                                                    '_unit',
                                                                                                v,
                                                                                            );
                                                                                            clearOperationFieldError(
                                                                                                fieldPrefix +
                                                                                                    'unit',
                                                                                                'receipt_' +
                                                                                                    line.id +
                                                                                                    '_unit',
                                                                                            );
                                                                                        }}
                                                                                        onBlur={() =>
                                                                                            operationsValidation.validateField(
                                                                                                fieldPrefix +
                                                                                                    'unit',
                                                                                            )
                                                                                        }
                                                                                        error={operationFieldError(
                                                                                            fieldPrefix +
                                                                                                'unit',
                                                                                            'receipt_' +
                                                                                                line.id +
                                                                                                '_unit',
                                                                                        )}
                                                                                        options={
                                                                                            unitOptions
                                                                                        }
                                                                                        required
                                                                                    />
                                                                                ) : null}
                                                                                {weightMethod ===
                                                                                'gross_tare' ? (
                                                                                    <>
                                                                                        <Field
                                                                                            id={`receipt-${line.id}-gross`}
                                                                                            describedBy={`purchase-receipt-${row.id}-guidance`}
                                                                                            label="وزن ناخالص"
                                                                                            type="number"
                                                                                            min={
                                                                                                0.0001
                                                                                            }
                                                                                            step="any"
                                                                                            value={val(
                                                                                                prefix +
                                                                                                    '_gross',
                                                                                            )}
                                                                                            onChange={(
                                                                                                v,
                                                                                            ) => {
                                                                                                set(
                                                                                                    prefix +
                                                                                                        '_gross',
                                                                                                    v,
                                                                                                );
                                                                                                clearOperationFieldError(
                                                                                                    fieldPrefix +
                                                                                                        'gross',
                                                                                                    'receipt_' +
                                                                                                        line.id +
                                                                                                        '_gross',
                                                                                                );
                                                                                            }}
                                                                                            onBlur={() =>
                                                                                                operationsValidation.validateField(
                                                                                                    fieldPrefix +
                                                                                                        'gross',
                                                                                                )
                                                                                            }
                                                                                            error={operationFieldError(
                                                                                                fieldPrefix +
                                                                                                    'gross',
                                                                                                'receipt_' +
                                                                                                    line.id +
                                                                                                    '_gross',
                                                                                            )}
                                                                                            required
                                                                                        />
                                                                                        <Field
                                                                                            id={`receipt-${line.id}-tare`}
                                                                                            describedBy={`purchase-receipt-${row.id}-guidance`}
                                                                                            label="وزن ظرف / بسته"
                                                                                            type="number"
                                                                                            min={
                                                                                                0
                                                                                            }
                                                                                            step="any"
                                                                                            value={val(
                                                                                                prefix +
                                                                                                    '_tare',
                                                                                            )}
                                                                                            onChange={(
                                                                                                v,
                                                                                            ) => {
                                                                                                set(
                                                                                                    prefix +
                                                                                                        '_tare',
                                                                                                    v,
                                                                                                );
                                                                                                clearOperationFieldError(
                                                                                                    fieldPrefix +
                                                                                                        'tare',
                                                                                                    'receipt_' +
                                                                                                        line.id +
                                                                                                        '_tare',
                                                                                                );
                                                                                            }}
                                                                                            onBlur={() =>
                                                                                                operationsValidation.validateField(
                                                                                                    fieldPrefix +
                                                                                                        'tare',
                                                                                                )
                                                                                            }
                                                                                            error={operationFieldError(
                                                                                                fieldPrefix +
                                                                                                    'tare',
                                                                                                'receipt_' +
                                                                                                    line.id +
                                                                                                    '_tare',
                                                                                            )}
                                                                                            required
                                                                                        />
                                                                                    </>
                                                                                ) : null}
                                                                                {weightMethod ===
                                                                                'net' ? (
                                                                                    <Field
                                                                                        id={`receipt-${line.id}-net`}
                                                                                        describedBy={`purchase-receipt-${row.id}-guidance`}
                                                                                        label="وزن خالص"
                                                                                        type="number"
                                                                                        min={
                                                                                            0.0001
                                                                                        }
                                                                                        step="any"
                                                                                        value={val(
                                                                                            prefix +
                                                                                                '_net',
                                                                                        )}
                                                                                        onChange={(
                                                                                            v,
                                                                                        ) => {
                                                                                            set(
                                                                                                prefix +
                                                                                                    '_net',
                                                                                                v,
                                                                                            );
                                                                                            clearOperationFieldError(
                                                                                                fieldPrefix +
                                                                                                    'net',
                                                                                                'receipt_' +
                                                                                                    line.id +
                                                                                                    '_net',
                                                                                            );
                                                                                        }}
                                                                                        onBlur={() =>
                                                                                            operationsValidation.validateField(
                                                                                                fieldPrefix +
                                                                                                    'net',
                                                                                            )
                                                                                        }
                                                                                        error={operationFieldError(
                                                                                            fieldPrefix +
                                                                                                'net',
                                                                                            'receipt_' +
                                                                                                line.id +
                                                                                                '_net',
                                                                                        )}
                                                                                        required
                                                                                    />
                                                                                ) : null}
                                                                            </div>
                                                                        ) : null}
                                                                        {!weightMethod ? (
                                                                            <Field
                                                                                id={`receipt-${line.id}-quantity`}
                                                                                describedBy={`purchase-receipt-${row.id}-guidance`}
                                                                                label="مقدار دریافت"
                                                                                type="number"
                                                                                min={
                                                                                    0
                                                                                }
                                                                                step="any"
                                                                                value={val(
                                                                                    prefix +
                                                                                        '_quantity',
                                                                                    remaining,
                                                                                )}
                                                                                onChange={(
                                                                                    v,
                                                                                ) => {
                                                                                    set(
                                                                                        prefix +
                                                                                            '_quantity',
                                                                                        v,
                                                                                    );
                                                                                    clearOperationFieldError(
                                                                                        fieldPrefix +
                                                                                            'quantity',
                                                                                        'receipt_' +
                                                                                            line.id +
                                                                                            '_quantity',
                                                                                    );
                                                                                }}
                                                                                onBlur={() =>
                                                                                    operationsValidation.validateField(
                                                                                        fieldPrefix +
                                                                                            'quantity',
                                                                                    )
                                                                                }
                                                                                error={operationFieldError(
                                                                                    fieldPrefix +
                                                                                        'quantity',
                                                                                    'receipt_' +
                                                                                        line.id +
                                                                                        '_quantity',
                                                                                )}
                                                                            />
                                                                        ) : (
                                                                            <p className="text-xs text-muted-foreground">
                                                                                مقدار
                                                                                خالص
                                                                                توسط
                                                                                سرور
                                                                                محاسبه
                                                                                و
                                                                                به
                                                                                موجودی
                                                                                اضافه
                                                                                می‌شود.
                                                                            </p>
                                                                        )}
                                                                    </div>
                                                                );
                                                            })}
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={
                                                                    !canManage ||
                                                                    processing
                                                                }
                                                                onClick={() => {
                                                                    const receiptFieldKeys =
                                                                        orderLines(
                                                                            row.id,
                                                                        ).flatMap(
                                                                            (
                                                                                line,
                                                                            ) => {
                                                                                const prefix =
                                                                                    'operations.receipt.' +
                                                                                    row.id +
                                                                                    '.' +
                                                                                    line.id +
                                                                                    '.';
                                                                                const method =
                                                                                    val(
                                                                                        'receipt_' +
                                                                                            row.id +
                                                                                            '_' +
                                                                                            line.id +
                                                                                            '_method',
                                                                                    );
                                                                                return [
                                                                                    prefix +
                                                                                        'quantity',
                                                                                    prefix +
                                                                                        'method',
                                                                                    ...(method
                                                                                        ? [
                                                                                              prefix +
                                                                                                  'unit',
                                                                                          ]
                                                                                        : []),
                                                                                    ...(method ===
                                                                                    'gross_tare'
                                                                                        ? [
                                                                                              prefix +
                                                                                                  'gross',
                                                                                              prefix +
                                                                                                  'tare',
                                                                                          ]
                                                                                        : []),
                                                                                    ...(method ===
                                                                                    'net'
                                                                                        ? [
                                                                                              prefix +
                                                                                                  'net',
                                                                                          ]
                                                                                        : []),
                                                                                ];
                                                                            },
                                                                        );
                                                                    const receiptValid =
                                                                        receiptFieldKeys
                                                                            .map(
                                                                                (
                                                                                    field,
                                                                                ) =>
                                                                                    operationsValidation.validateField(
                                                                                        field,
                                                                                    ),
                                                                            )
                                                                            .every(
                                                                                Boolean,
                                                                            );
                                                                    if (
                                                                        !receiptValid
                                                                    ) {
                                                                        setFeedbackType(
                                                                            'alert',
                                                                        );
                                                                        setFeedback(
                                                                            translate(
                                                                                locale,
                                                                                'forms.validation.summary',
                                                                            ),
                                                                        );
                                                                        focusOperationFormError(
                                                                            'purchase-receipt-' +
                                                                                row.id,
                                                                        );
                                                                        return;
                                                                    }

                                                                    const lines =
                                                                        orderLines(
                                                                            row.id,
                                                                        )
                                                                            .map(
                                                                                (
                                                                                    line,
                                                                                ) => {
                                                                                    const prefix = `receipt_${row.id}_${line.id}`;
                                                                                    const method =
                                                                                        val(
                                                                                            prefix +
                                                                                                '_method',
                                                                                        );
                                                                                    const remaining =
                                                                                        remainingDecimalAmount(
                                                                                            scalarString(
                                                                                                line.quantity,
                                                                                            ),
                                                                                            scalarString(
                                                                                                line.received_quantity ??
                                                                                                    '0',
                                                                                            ),
                                                                                        ) ??
                                                                                        '0.0000';
                                                                                    const traceabilityRaw =
                                                                                        val(
                                                                                            prefix +
                                                                                                '_traceability',
                                                                                            '[]',
                                                                                        );
                                                                                    let traceability: {
                                                                                        raw_value: string;
                                                                                        quantity: string;
                                                                                        format:
                                                                                            | string
                                                                                            | null;
                                                                                    }[] =
                                                                                        [];
                                                                                    try {
                                                                                        const parsed =
                                                                                            JSON.parse(
                                                                                                traceabilityRaw,
                                                                                            );
                                                                                        if (
                                                                                            Array.isArray(
                                                                                                parsed,
                                                                                            )
                                                                                        )
                                                                                            traceability =
                                                                                                parsed;
                                                                                    } catch {
                                                                                        setFeedbackType(
                                                                                            'alert',
                                                                                        );
                                                                                        setFeedback(
                                                                                            'اطلاعات ردیابی این رسید معتبر نیست؛ دوباره اسکن کنید.',
                                                                                        );
                                                                                        return null;
                                                                                    }
                                                                                    return {
                                                                                        order_item_id:
                                                                                            Number(
                                                                                                line.id,
                                                                                            ),
                                                                                        quantity:
                                                                                            method
                                                                                                ? null
                                                                                                : val(
                                                                                                      prefix +
                                                                                                          '_quantity',
                                                                                                      remaining,
                                                                                                  ),
                                                                                        ...(traceability.length >
                                                                                        0
                                                                                            ? {
                                                                                                  traceability,
                                                                                              }
                                                                                            : {}),
                                                                                        ...(method
                                                                                            ? {
                                                                                                  weight_method:
                                                                                                      method,
                                                                                                  weight_unit:
                                                                                                      val(
                                                                                                          prefix +
                                                                                                              '_unit',
                                                                                                          scalarString(
                                                                                                              line.product_unit_ucum_code ??
                                                                                                                  line.product_unit,
                                                                                                          ),
                                                                                                      ),
                                                                                                  gross_weight:
                                                                                                      method ===
                                                                                                      'gross_tare'
                                                                                                          ? val(
                                                                                                                prefix +
                                                                                                                    '_gross',
                                                                                                            )
                                                                                                          : null,
                                                                                                  tare_weight:
                                                                                                      method ===
                                                                                                      'gross_tare'
                                                                                                          ? val(
                                                                                                                prefix +
                                                                                                                    '_tare',
                                                                                                            )
                                                                                                          : null,
                                                                                                  net_weight:
                                                                                                      method ===
                                                                                                      'net'
                                                                                                          ? val(
                                                                                                                prefix +
                                                                                                                    '_net',
                                                                                                            )
                                                                                                          : null,
                                                                                              }
                                                                                            : {}),
                                                                                    };
                                                                                },
                                                                            )
                                                                            .filter(
                                                                                (
                                                                                    line,
                                                                                ) =>
                                                                                    line !==
                                                                                        null &&
                                                                                    (compareDecimalAmounts(
                                                                                        scalarString(
                                                                                            line.quantity ??
                                                                                                '0',
                                                                                        ),
                                                                                        '0',
                                                                                    ) ===
                                                                                        1 ||
                                                                                        Boolean(
                                                                                            line.weight_method,
                                                                                        )),
                                                                            );

                                                                    if (
                                                                        lines.length
                                                                    ) {
                                                                        confirmAndSend(
                                                                            'دریافت اقلام سفارش خرید با مقدار یا وزن ثبت‌شده انجام شود؟',
                                                                            `/purchasing/${row.id}/receipts`,
                                                                            {
                                                                                idempotency_key:
                                                                                    key(),
                                                                                items: lines,
                                                                            },
                                                                        );
                                                                    } else {
                                                                        setFeedback(
                                                                            translate(
                                                                                locale,
                                                                                'operations.result.receiptMissingAmount',
                                                                            ),
                                                                        );
                                                                    }
                                                                }}
                                                            >
                                                                تأیید دریافت
                                                            </Button>
                                                        </div>
                                                    </details>
                                                ) : null}
                                                {!purchase &&
                                                row.status === 'draft' ? (
                                                    <div
                                                        id={`sale-post-${row.id}-settings`}
                                                        className="grid gap-2"
                                                    >
                                                        {section === 'sales' ? (
                                                            <p
                                                                role="note"
                                                                className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground"
                                                            >
                                                                {translate(
                                                                    locale,
                                                                    'operations.sales.postHint',
                                                                )}
                                                            </p>
                                                        ) : null}
                                                        {scalarString(
                                                            row.currency,
                                                            props.workspace
                                                                .currency,
                                                        ).toUpperCase() !==
                                                        String(
                                                            props.workspace
                                                                .currency,
                                                        ).toUpperCase() ? (
                                                            <Field
                                                                id={`sale-post-${row.id}-exchange-rate`}
                                                                label={`نرخ تبدیل هر واحد به ${props.workspace.currency}`}
                                                                type="number"
                                                                min={0.0001}
                                                                step="any"
                                                                value={val(
                                                                    'sale_post_exchange_rate_' +
                                                                        row.id,
                                                                )}
                                                                onChange={(
                                                                    value,
                                                                ) => {
                                                                    set(
                                                                        'sale_post_exchange_rate_' +
                                                                            row.id,
                                                                        value,
                                                                    );
                                                                    clearOperationFieldError(
                                                                        'sales.post.' +
                                                                            row.id +
                                                                            '.exchange_rate',
                                                                        'exchange_rate',
                                                                    );
                                                                }}
                                                                onBlur={() =>
                                                                    operationsValidation.validateField(
                                                                        'sales.post.' +
                                                                            row.id +
                                                                            '.exchange_rate',
                                                                    )
                                                                }
                                                                error={operationFieldError(
                                                                    'sales.post.' +
                                                                        row.id +
                                                                        '.exchange_rate',
                                                                    'exchange_rate',
                                                                )}
                                                                required
                                                            />
                                                        ) : null}
                                                        <Button
                                                            size="sm"
                                                            disabled={
                                                                !canManage ||
                                                                (section ===
                                                                    'pos' &&
                                                                    !canManageFinancials) ||
                                                                processing
                                                            }
                                                            onClick={() => {
                                                                const isPos =
                                                                    section ===
                                                                    'pos';
                                                                const isForeignCurrency =
                                                                    scalarString(
                                                                        row.currency,
                                                                        props
                                                                            .workspace
                                                                            .currency,
                                                                    ).toUpperCase() !==
                                                                    String(
                                                                        props
                                                                            .workspace
                                                                            .currency,
                                                                    ).toUpperCase();
                                                                const exchangeRateField =
                                                                    'sales.post.' +
                                                                    row.id +
                                                                    '.exchange_rate';
                                                                const accountValid =
                                                                    !isPos ||
                                                                    operationsValidation.validateField(
                                                                        'pos.finalization.financial_account_id',
                                                                    );
                                                                const exchangeRateValid =
                                                                    !isForeignCurrency ||
                                                                    operationsValidation.validateField(
                                                                        exchangeRateField,
                                                                    );
                                                                const paymentAmount =
                                                                    Number(
                                                                        row.total_amount,
                                                                    );

                                                                if (
                                                                    isPos &&
                                                                    (!Number.isFinite(
                                                                        paymentAmount,
                                                                    ) ||
                                                                        paymentAmount <=
                                                                            0)
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        translate(
                                                                            locale,
                                                                            'operations.result.posInvalidAmount',
                                                                        ),
                                                                    );
                                                                    return;
                                                                }

                                                                if (
                                                                    !accountValid ||
                                                                    !exchangeRateValid
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        translate(
                                                                            locale,
                                                                            'forms.validation.summary',
                                                                        ),
                                                                    );
                                                                    if (
                                                                        isPos &&
                                                                        !accountValid
                                                                    ) {
                                                                        focusOperationFormError(
                                                                            'pos-finalization-settings',
                                                                        );
                                                                    } else {
                                                                        focusOperationFormError(
                                                                            'sale-post-' +
                                                                                row.id +
                                                                                '-settings',
                                                                        );
                                                                    }
                                                                    return;
                                                                }

                                                                const exchangeRate =
                                                                    isForeignCurrency
                                                                        ? val(
                                                                              'sale_post_exchange_rate_' +
                                                                                  row.id,
                                                                          )
                                                                        : '';
                                                                const exchangeRatePayload =
                                                                    exchangeRate
                                                                        ? {
                                                                              exchange_rate:
                                                                                  exchangeRate,
                                                                          }
                                                                        : {};

                                                                return isPos
                                                                    ? confirmAndSend(
                                                                          'فروش POS و دریافت وجه به حساب انتخاب‌شده نهایی شود؟ این عملیات اثر مالی ثبت می‌کند.',
                                                                          `/pos/sales/${row.id}/post`,
                                                                          {
                                                                              payment_amount:
                                                                                  String(
                                                                                      row.total_amount,
                                                                                  ),
                                                                              financial_account_id:
                                                                                  Number(
                                                                                      val(
                                                                                          'pos_account',
                                                                                      ),
                                                                                  ),
                                                                              ...exchangeRatePayload,
                                                                          },
                                                                      )
                                                                    : confirmAndSend(
                                                                          'فروش نهایی شود؟ پس از ثبت، اصلاح آن از مسیر برگشت انجام خواهد شد.',
                                                                          `/sales/${row.id}/post`,
                                                                          exchangeRatePayload,
                                                                      );
                                                            }}
                                                        >
                                                            نهایی‌سازی{' '}
                                                            {section === 'pos'
                                                                ? 'فروش و دریافت'
                                                                : 'فروش'}
                                                        </Button>
                                                    </div>
                                                ) : null}
                                                {purchase &&
                                                [
                                                    'received',
                                                    'partially_received',
                                                ].includes(
                                                    String(row.status),
                                                ) ? (
                                                    <div
                                                        id={`purchase-return-${row.id}`}
                                                        className="flex min-w-[15rem] flex-col gap-2"
                                                    >
                                                        <div className="grid gap-2 rounded-md border p-2">
                                                            {orderLines(
                                                                row.id,
                                                            ).map(
                                                                (
                                                                    line,
                                                                    lineIndex,
                                                                ) => {
                                                                    const selectedPayable =
                                                                        supplierPayables.find(
                                                                            (
                                                                                payable,
                                                                            ) =>
                                                                                Number(
                                                                                    payable.id,
                                                                                ) ===
                                                                                Number(
                                                                                    val(
                                                                                        `purchase_return_credit_note_payable_${row.id}`,
                                                                                    ),
                                                                                ),
                                                                        );
                                                                    const selectedReceiptItem =
                                                                        rows(
                                                                            selectedPayable?.receiptItems,
                                                                        ).find(
                                                                            (
                                                                                receiptItem,
                                                                            ) =>
                                                                                Number(
                                                                                    receiptItem.orderItemId,
                                                                                ) ===
                                                                                Number(
                                                                                    line.id,
                                                                                ),
                                                                        );
                                                                    const available =
                                                                        selectedPayable
                                                                            ? scalarString(
                                                                                  selectedReceiptItem?.remainingQuantity ??
                                                                                      '0.0000',
                                                                              )
                                                                            : (remainingDecimalAmount(
                                                                                  scalarString(
                                                                                      line.received_quantity ??
                                                                                          '0',
                                                                                  ),
                                                                                  scalarString(
                                                                                      line.returned_quantity ??
                                                                                          '0',
                                                                                  ),
                                                                              ) ??
                                                                              '0.0000');
                                                                    const field = `purchase_return_quantity_${row.id}_${line.id}`;
                                                                    const validationField =
                                                                        'operations.purchase-return.' +
                                                                        row.id +
                                                                        '.' +
                                                                        line.id +
                                                                        '.quantity';
                                                                    const serverKey =
                                                                        'items.' +
                                                                        lineIndex +
                                                                        '.quantity';
                                                                    const quantityError =
                                                                        operationFieldError(
                                                                            validationField,
                                                                            serverKey,
                                                                        );

                                                                    return (
                                                                        <label
                                                                            key={
                                                                                line.id
                                                                            }
                                                                            className="grid grid-cols-[minmax(0,1fr)_7rem] items-center gap-2 text-xs"
                                                                        >
                                                                            <span>
                                                                                {display(
                                                                                    line.product_name,
                                                                                )}{' '}
                                                                                ·
                                                                                قابل
                                                                                برگشت{' '}
                                                                                {display(
                                                                                    available,
                                                                                )}
                                                                            </span>
                                                                            <Input
                                                                                id={`purchase-return-${row.id}-${line.id}-quantity`}
                                                                                type="number"
                                                                                min="0"
                                                                                max={
                                                                                    available
                                                                                }
                                                                                step="0.0001"
                                                                                aria-label={`مقدار مرجوعی ${display(line.product_name)}`}
                                                                                aria-invalid={Boolean(
                                                                                    quantityError,
                                                                                )}
                                                                                aria-describedby={[
                                                                                    `purchase-return-${row.id}-guidance`,
                                                                                    quantityError
                                                                                        ? validationField +
                                                                                          '-error'
                                                                                        : undefined,
                                                                                ]
                                                                                    .filter(
                                                                                        Boolean,
                                                                                    )
                                                                                    .join(
                                                                                        ' ',
                                                                                    )}
                                                                                value={val(
                                                                                    field,
                                                                                    available,
                                                                                )}
                                                                                disabled={
                                                                                    compareDecimalAmounts(
                                                                                        available,
                                                                                        '0',
                                                                                    ) !==
                                                                                    1
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) => {
                                                                                    set(
                                                                                        field,
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                    );
                                                                                    clearOperationFieldError(
                                                                                        validationField,
                                                                                        serverKey,
                                                                                    );
                                                                                }}
                                                                                onBlur={() =>
                                                                                    operationsValidation.validateField(
                                                                                        validationField,
                                                                                    )
                                                                                }
                                                                            />
                                                                            {quantityError ? (
                                                                                <p
                                                                                    id={
                                                                                        validationField +
                                                                                        '-error'
                                                                                    }
                                                                                    role="alert"
                                                                                    className="col-span-2 text-xs text-destructive"
                                                                                >
                                                                                    {
                                                                                        quantityError
                                                                                    }
                                                                                </p>
                                                                            ) : null}
                                                                        </label>
                                                                    );
                                                                },
                                                            )}
                                                        </div>
                                                        {canManageFinancials ? (
                                                            <div className="grid gap-2 rounded-md border p-2 sm:grid-cols-2 lg:grid-cols-4">
                                                                <p className="text-xs text-muted-foreground sm:col-span-3">
                                                                    ثبت
                                                                    بازپرداخت
                                                                    نقدی اختیاری
                                                                    است؛ سند
                                                                    متوازن با
                                                                    بهای میانگین
                                                                    موزون موجودی
                                                                    و اختلاف قیمت
                                                                    خرید ثبت
                                                                    می‌شود. اقلام
                                                                    غیرانبارگردانی
                                                                    از این مسیر
                                                                    نقدی
                                                                    پشتیبانی
                                                                    نمی‌شوند.
                                                                </p>
                                                                <label className="grid gap-1 text-xs">
                                                                    مبلغ دریافتی
                                                                    از
                                                                    تأمین‌کننده
                                                                    <MoneyInput
                                                                        id={`purchase-return-${row.id}-refund-amount`}
                                                                        aria-invalid={Boolean(
                                                                            operationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.refund_amount',
                                                                                'refund_amount',
                                                                            ),
                                                                        )}
                                                                        aria-describedby={[
                                                                            `purchase-return-${row.id}-guidance`,
                                                                            operationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.refund_amount',
                                                                                'refund_amount',
                                                                            )
                                                                                ? `purchase-return-${row.id}-refund-amount-error`
                                                                                : undefined,
                                                                        ]
                                                                            .filter(
                                                                                Boolean,
                                                                            )
                                                                            .join(
                                                                                ' ',
                                                                            )}
                                                                        onBlur={() =>
                                                                            operationsValidation.validateField(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.refund_amount',
                                                                            )
                                                                        }
                                                                        value={val(
                                                                            `purchase_return_refund_amount_${row.id}`,
                                                                        )}
                                                                        onValueChange={(
                                                                            value,
                                                                        ) => {
                                                                            set(
                                                                                `purchase_return_refund_amount_${row.id}`,
                                                                                value,
                                                                            );
                                                                            clearOperationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.refund_amount',
                                                                                'refund_amount',
                                                                            );
                                                                        }}
                                                                        currency={scalarString(
                                                                            row.currency,
                                                                            props
                                                                                .workspace
                                                                                .currency,
                                                                        )}
                                                                        min="0"
                                                                        density="compact"
                                                                    />
                                                                    {operationFieldError(
                                                                        'operations.purchase-return.' +
                                                                            row.id +
                                                                            '.refund_amount',
                                                                        'refund_amount',
                                                                    ) ? (
                                                                        <p
                                                                            id={`purchase-return-${row.id}-refund-amount-error`}
                                                                            role="alert"
                                                                            className="text-xs text-destructive"
                                                                        >
                                                                            {operationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.refund_amount',
                                                                                'refund_amount',
                                                                            )}
                                                                        </p>
                                                                    ) : null}
                                                                </label>
                                                                <label className="grid gap-1 text-xs">
                                                                    حساب مالی
                                                                    <select
                                                                        id={`purchase-return-${row.id}-account`}
                                                                        aria-invalid={Boolean(
                                                                            operationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.financial_account_id',
                                                                                'financial_account_id',
                                                                            ),
                                                                        )}
                                                                        aria-describedby={[
                                                                            `purchase-return-${row.id}-guidance`,
                                                                            operationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.financial_account_id',
                                                                                'financial_account_id',
                                                                            )
                                                                                ? `purchase-return-${row.id}-account-error`
                                                                                : undefined,
                                                                        ]
                                                                            .filter(
                                                                                Boolean,
                                                                            )
                                                                            .join(
                                                                                ' ',
                                                                            )}
                                                                        onBlur={() =>
                                                                            operationsValidation.validateField(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.financial_account_id',
                                                                            )
                                                                        }
                                                                        aria-label={`حساب دریافت برگشت خرید ${display(row.number)}`}
                                                                        value={val(
                                                                            `purchase_return_account_${row.id}`,
                                                                        )}
                                                                        onChange={(
                                                                            event,
                                                                        ) => {
                                                                            set(
                                                                                `purchase_return_account_${row.id}`,
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            );
                                                                            clearOperationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.financial_account_id',
                                                                                'financial_account_id',
                                                                            );
                                                                        }}
                                                                        className="h-9 rounded-md border bg-background px-2 text-sm"
                                                                    >
                                                                        <option value="">
                                                                            انتخاب
                                                                            حساب
                                                                        </option>
                                                                        {accounts
                                                                            .filter(
                                                                                (
                                                                                    account,
                                                                                ) =>
                                                                                    [
                                                                                        'cash',
                                                                                        'bank',
                                                                                    ].includes(
                                                                                        String(
                                                                                            account.type,
                                                                                        ).toLowerCase(),
                                                                                    ) &&
                                                                                    [
                                                                                        scalarString(
                                                                                            row.currency,
                                                                                            props
                                                                                                .workspace
                                                                                                .currency,
                                                                                        ).toUpperCase(),
                                                                                        String(
                                                                                            props
                                                                                                .workspace
                                                                                                .currency,
                                                                                        ).toUpperCase(),
                                                                                    ].includes(
                                                                                        String(
                                                                                            account.currency,
                                                                                        ).toUpperCase(),
                                                                                    ),
                                                                            )
                                                                            .map(
                                                                                (
                                                                                    account,
                                                                                ) => (
                                                                                    <option
                                                                                        key={
                                                                                            account.id
                                                                                        }
                                                                                        value={String(
                                                                                            account.id,
                                                                                        )}
                                                                                    >
                                                                                        {display(
                                                                                            account.name,
                                                                                        )}
                                                                                    </option>
                                                                                ),
                                                                            )}
                                                                    </select>
                                                                    {operationFieldError(
                                                                        'operations.purchase-return.' +
                                                                            row.id +
                                                                            '.financial_account_id',
                                                                        'financial_account_id',
                                                                    ) ? (
                                                                        <p
                                                                            id={`purchase-return-${row.id}-account-error`}
                                                                            role="alert"
                                                                            className="text-xs text-destructive"
                                                                        >
                                                                            {operationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.financial_account_id',
                                                                                'financial_account_id',
                                                                            )}
                                                                        </p>
                                                                    ) : null}
                                                                </label>
                                                                <label className="grid gap-1 text-xs sm:col-span-2">
                                                                    ثبت به‌صورت
                                                                    اعتبار
                                                                    تأمین‌کننده
                                                                    <select
                                                                        aria-label={`سند پرداختنی برای اعتبار مرجوعی ${display(row.number)}`}
                                                                        value={val(
                                                                            `purchase_return_credit_note_payable_${row.id}`,
                                                                        )}
                                                                        onChange={(
                                                                            event,
                                                                        ) => {
                                                                            const payableId =
                                                                                event
                                                                                    .target
                                                                                    .value;
                                                                            set(
                                                                                `purchase_return_credit_note_payable_${row.id}`,
                                                                                payableId,
                                                                            );
                                                                            const selectedPayable =
                                                                                supplierPayables.find(
                                                                                    (
                                                                                        payable,
                                                                                    ) =>
                                                                                        String(
                                                                                            payable.id,
                                                                                        ) ===
                                                                                        payableId,
                                                                                );
                                                                            orderLines(
                                                                                row.id,
                                                                            ).forEach(
                                                                                (
                                                                                    line,
                                                                                ) => {
                                                                                    const receiptItem =
                                                                                        rows(
                                                                                            selectedPayable?.receiptItems,
                                                                                        ).find(
                                                                                            (
                                                                                                candidate,
                                                                                            ) =>
                                                                                                Number(
                                                                                                    candidate.orderItemId,
                                                                                                ) ===
                                                                                                Number(
                                                                                                    line.id,
                                                                                                ),
                                                                                        );
                                                                                    const available =
                                                                                        selectedPayable
                                                                                            ? scalarString(
                                                                                                  receiptItem?.remainingQuantity ??
                                                                                                      '0.0000',
                                                                                              )
                                                                                            : (remainingDecimalAmount(
                                                                                                  scalarString(
                                                                                                      line.received_quantity ??
                                                                                                          '0',
                                                                                                  ),
                                                                                                  scalarString(
                                                                                                      line.returned_quantity ??
                                                                                                          '0',
                                                                                                  ),
                                                                                              ) ??
                                                                                              '0.0000');
                                                                                    set(
                                                                                        `purchase_return_quantity_${row.id}_${line.id}`,
                                                                                        available,
                                                                                    );
                                                                                },
                                                                            );
                                                                        }}
                                                                        className="h-9 rounded-md border bg-background px-2 text-sm"
                                                                    >
                                                                        <option value="">
                                                                            بازپرداخت
                                                                            نقدی
                                                                            یا
                                                                            فقط
                                                                            مرجوعی
                                                                            کالا
                                                                        </option>
                                                                        {supplierPayables
                                                                            .filter(
                                                                                (
                                                                                    payable,
                                                                                ) =>
                                                                                    Number(
                                                                                        payable.purchaseOrderId,
                                                                                    ) ===
                                                                                        Number(
                                                                                            row.id,
                                                                                        ) &&
                                                                                    String(
                                                                                        payable.currency,
                                                                                    ).toUpperCase() ===
                                                                                        String(
                                                                                            row.currency,
                                                                                        ).toUpperCase(),
                                                                            )
                                                                            .map(
                                                                                (
                                                                                    payable,
                                                                                ) => (
                                                                                    <option
                                                                                        key={
                                                                                            payable.id
                                                                                        }
                                                                                        value={String(
                                                                                            payable.id,
                                                                                        )}
                                                                                    >
                                                                                        {display(
                                                                                            payable.documentNumber,
                                                                                        )}{' '}
                                                                                        ·
                                                                                        مانده{' '}
                                                                                        {display(
                                                                                            payable.remaining,
                                                                                        )}{' '}
                                                                                        {display(
                                                                                            payable.currency,
                                                                                        )}
                                                                                    </option>
                                                                                ),
                                                                            )}
                                                                    </select>
                                                                </label>
                                                                <label className="grid gap-1 text-xs sm:col-span-2">
                                                                    ثبت به‌صورت
                                                                    اعتبار
                                                                    تأمین‌کننده
                                                                    <select
                                                                        id={`purchase-return-${row.id}-category`}
                                                                        aria-invalid={Boolean(
                                                                            operationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.category_id',
                                                                                'category_id',
                                                                            ),
                                                                        )}
                                                                        aria-describedby={[
                                                                            `purchase-return-${row.id}-guidance`,
                                                                            operationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.category_id',
                                                                                'category_id',
                                                                            )
                                                                                ? `purchase-return-${row.id}-category-error`
                                                                                : undefined,
                                                                        ]
                                                                            .filter(
                                                                                Boolean,
                                                                            )
                                                                            .join(
                                                                                ' ',
                                                                            )}
                                                                        onBlur={() =>
                                                                            operationsValidation.validateField(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.category_id',
                                                                            )
                                                                        }
                                                                        aria-label={`دسته درآمد برگشت خرید ${display(row.number)}`}
                                                                        value={val(
                                                                            `purchase_return_credit_note_payable_${row.id}`,
                                                                        )}
                                                                        onChange={(
                                                                            event,
                                                                        ) => {
                                                                            set(
                                                                                `purchase_return_category_${row.id}`,
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            );
                                                                            clearOperationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.category_id',
                                                                                'category_id',
                                                                            );
                                                                        }}
                                                                        className="h-9 rounded-md border bg-background px-2 text-sm"
                                                                    >
                                                                        <option value="">
                                                                            بازپرداخت
                                                                            نقدی
                                                                            یا
                                                                            فقط
                                                                            مرجوعی
                                                                            کالا
                                                                        </option>
                                                                        {supplierPayables
                                                                            .filter(
                                                                                (
                                                                                    payable,
                                                                                ) =>
                                                                                    Number(
                                                                                        payable.purchaseOrderId,
                                                                                    ) ===
                                                                                        Number(
                                                                                            row.id,
                                                                                        ) &&
                                                                                    String(
                                                                                        payable.currency,
                                                                                    ).toUpperCase() ===
                                                                                        String(
                                                                                            row.currency,
                                                                                        ).toUpperCase(),
                                                                            )
                                                                            .map(
                                                                                (
                                                                                    payable,
                                                                                ) => (
                                                                                    <option
                                                                                        key={
                                                                                            payable.id
                                                                                        }
                                                                                        value={String(
                                                                                            payable.id,
                                                                                        )}
                                                                                    >
                                                                                        {display(
                                                                                            payable.documentNumber,
                                                                                        )}{' '}
                                                                                        ·
                                                                                        مانده{' '}
                                                                                        {display(
                                                                                            payable.remaining,
                                                                                        )}{' '}
                                                                                        {display(
                                                                                            payable.currency,
                                                                                        )}
                                                                                    </option>
                                                                                ),
                                                                            )}
                                                                    </select>
                                                                    {operationFieldError(
                                                                        'operations.purchase-return.' +
                                                                            row.id +
                                                                            '.category_id',
                                                                        'category_id',
                                                                    ) ? (
                                                                        <p
                                                                            id={`purchase-return-${row.id}-category-error`}
                                                                            role="alert"
                                                                            className="text-xs text-destructive"
                                                                        >
                                                                            {operationFieldError(
                                                                                'operations.purchase-return.' +
                                                                                    row.id +
                                                                                    '.category_id',
                                                                                'category_id',
                                                                            )}
                                                                        </p>
                                                                    ) : null}
                                                                </label>
                                                            </div>
                                                        ) : null}
                                                        <p
                                                            id={`purchase-return-${row.id}-guidance`}
                                                            role="note"
                                                            className="mb-2 rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground"
                                                        >
                                                            {translate(
                                                                locale,
                                                                'operations.purchasing.returnHint',
                                                            )}
                                                        </p>
                                                        <Input
                                                            id={`purchase-return-${row.id}-reason`}
                                                            aria-label={`دلیل مرجوعی خرید ${display(row.number)}`}
                                                            value={val(
                                                                `purchase_return_reason_${row.id}`,
                                                            )}
                                                            onChange={(
                                                                event,
                                                            ) => {
                                                                set(
                                                                    `purchase_return_reason_${row.id}`,
                                                                    event.target
                                                                        .value,
                                                                );
                                                                clearOperationFieldError(
                                                                    'operations.purchase-return.' +
                                                                        row.id +
                                                                        '.reason',
                                                                    'reason',
                                                                );
                                                            }}
                                                            onBlur={() =>
                                                                operationsValidation.validateField(
                                                                    'operations.purchase-return.' +
                                                                        row.id +
                                                                        '.reason',
                                                                )
                                                            }
                                                            placeholder="دلیل مرجوعی خرید"
                                                            maxLength={180}
                                                            aria-required="true"
                                                            aria-invalid={Boolean(
                                                                operationFieldError(
                                                                    'operations.purchase-return.' +
                                                                        row.id +
                                                                        '.reason',
                                                                    'reason',
                                                                ),
                                                            )}
                                                            aria-describedby={[
                                                                `purchase-return-${row.id}-guidance`,
                                                                operationFieldError(
                                                                    'operations.purchase-return.' +
                                                                        row.id +
                                                                        '.reason',
                                                                    'reason',
                                                                )
                                                                    ? `purchase-return-${row.id}-reason-error`
                                                                    : undefined,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' ')}
                                                        />
                                                        {operationFieldError(
                                                            'operations.purchase-return.' +
                                                                row.id +
                                                                '.reason',
                                                            'reason',
                                                        ) ? (
                                                            <p
                                                                id={`purchase-return-${row.id}-reason-error`}
                                                                role="alert"
                                                                className="text-xs text-destructive"
                                                            >
                                                                {operationFieldError(
                                                                    'operations.purchase-return.' +
                                                                        row.id +
                                                                        '.reason',
                                                                    'reason',
                                                                )}
                                                            </p>
                                                        ) : null}
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                !canManage ||
                                                                processing ||
                                                                !val(
                                                                    `purchase_return_reason_${row.id}`,
                                                                ).trim()
                                                            }
                                                            onClick={() => {
                                                                const returnPrefix =
                                                                    'operations.purchase-return.' +
                                                                    row.id +
                                                                    '.';
                                                                const returnFieldKeys =
                                                                    [
                                                                        returnPrefix +
                                                                            'reason',
                                                                        returnPrefix +
                                                                            'refund_amount',
                                                                        returnPrefix +
                                                                            'financial_account_id',
                                                                        returnPrefix +
                                                                            'category_id',
                                                                        ...orderLines(
                                                                            row.id,
                                                                        ).map(
                                                                            (
                                                                                line,
                                                                            ) =>
                                                                                returnPrefix +
                                                                                line.id +
                                                                                '.quantity',
                                                                        ),
                                                                    ];
                                                                if (
                                                                    !returnFieldKeys
                                                                        .map(
                                                                            (
                                                                                field,
                                                                            ) =>
                                                                                operationsValidation.validateField(
                                                                                    field,
                                                                                ),
                                                                        )
                                                                        .every(
                                                                            Boolean,
                                                                        )
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        translate(
                                                                            locale,
                                                                            'forms.validation.summary',
                                                                        ),
                                                                    );
                                                                    focusOperationFormError(
                                                                        'purchase-return-' +
                                                                            row.id,
                                                                    );
                                                                    return;
                                                                }

                                                                const selectedPayableForAllocation =
                                                                    supplierPayables.find(
                                                                        (
                                                                            payable,
                                                                        ) =>
                                                                            Number(
                                                                                payable.id,
                                                                            ) ===
                                                                            Number(
                                                                                val(
                                                                                    `purchase_return_credit_note_payable_${row.id}`,
                                                                                ),
                                                                            ),
                                                                    );
                                                                const selections =
                                                                    orderLines(
                                                                        row.id,
                                                                    ).map(
                                                                        (
                                                                            line,
                                                                        ) => {
                                                                            const receiptItem =
                                                                                rows(
                                                                                    selectedPayableForAllocation?.receiptItems,
                                                                                ).find(
                                                                                    (
                                                                                        candidate,
                                                                                    ) =>
                                                                                        Number(
                                                                                            candidate.orderItemId,
                                                                                        ) ===
                                                                                        Number(
                                                                                            line.id,
                                                                                        ),
                                                                                );
                                                                            const available =
                                                                                selectedPayableForAllocation
                                                                                    ? scalarString(
                                                                                          receiptItem?.remainingQuantity ??
                                                                                              '0.0000',
                                                                                      )
                                                                                    : (remainingDecimalAmount(
                                                                                          scalarString(
                                                                                              line.received_quantity ??
                                                                                                  '0',
                                                                                          ),
                                                                                          scalarString(
                                                                                              line.returned_quantity ??
                                                                                                  '0',
                                                                                          ),
                                                                                      ) ??
                                                                                      '0.0000');
                                                                            return {
                                                                                order_item_id:
                                                                                    Number(
                                                                                        line.id,
                                                                                    ),
                                                                                purchase_receipt_item_id:
                                                                                    receiptItem
                                                                                        ? Number(
                                                                                              receiptItem.purchaseReceiptItemId,
                                                                                          )
                                                                                        : null,
                                                                                quantity:
                                                                                    val(
                                                                                        `purchase_return_quantity_${row.id}_${line.id}`,
                                                                                        available,
                                                                                    ).trim(),
                                                                                available,
                                                                            };
                                                                        },
                                                                    );
                                                                if (
                                                                    selections.some(
                                                                        (
                                                                            line,
                                                                        ) => {
                                                                            const minimum =
                                                                                compareDecimalAmounts(
                                                                                    line.quantity,
                                                                                    '0',
                                                                                );
                                                                            const maximum =
                                                                                compareDecimalAmounts(
                                                                                    line.quantity,
                                                                                    line.available,
                                                                                );

                                                                            return (
                                                                                minimum ===
                                                                                    null ||
                                                                                minimum <
                                                                                    0 ||
                                                                                maximum ===
                                                                                    null ||
                                                                                maximum >
                                                                                    0
                                                                            );
                                                                        },
                                                                    )
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        translate(
                                                                            locale,
                                                                            'operations.result.purchaseReturnInvalidQuantity',
                                                                        ),
                                                                    );
                                                                    return;
                                                                }
                                                                const lines =
                                                                    selections
                                                                        .filter(
                                                                            (
                                                                                line,
                                                                            ) =>
                                                                                compareDecimalAmounts(
                                                                                    line.quantity,
                                                                                    '0',
                                                                                ) ===
                                                                                1,
                                                                        )
                                                                        .map(
                                                                            (
                                                                                line,
                                                                            ) => ({
                                                                                order_item_id:
                                                                                    line.order_item_id,
                                                                                ...(line.purchase_receipt_item_id
                                                                                    ? {
                                                                                          purchase_receipt_item_id:
                                                                                              line.purchase_receipt_item_id,
                                                                                      }
                                                                                    : {}),
                                                                                quantity:
                                                                                    line.quantity,
                                                                            }),
                                                                        );
                                                                const refundAmount =
                                                                    val(
                                                                        `purchase_return_refund_amount_${row.id}`,
                                                                    ).trim();
                                                                const financialAccountId =
                                                                    val(
                                                                        `purchase_return_account_${row.id}`,
                                                                    );
                                                                const supplierCreditNotePayableId =
                                                                    val(
                                                                        `purchase_return_credit_note_payable_${row.id}`,
                                                                    ).trim();
                                                                if (
                                                                    refundAmount &&
                                                                    supplierCreditNotePayableId
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        'بازپرداخت نقدی و اعتبار تأمین‌کننده دو مسیر جدا هستند؛ یکی را انتخاب کنید.',
                                                                    );
                                                                    return;
                                                                }
                                                                if (
                                                                    supplierCreditNotePayableId &&
                                                                    !supplierPayables.some(
                                                                        (
                                                                            payable,
                                                                        ) =>
                                                                            Number(
                                                                                payable.id,
                                                                            ) ===
                                                                                Number(
                                                                                    supplierCreditNotePayableId,
                                                                                ) &&
                                                                            Number(
                                                                                payable.purchaseOrderId,
                                                                            ) ===
                                                                                Number(
                                                                                    row.id,
                                                                                ) &&
                                                                            String(
                                                                                payable.currency,
                                                                            ).toUpperCase() ===
                                                                                String(
                                                                                    row.currency,
                                                                                ).toUpperCase(),
                                                                    )
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        'سند پرداختنی انتخاب‌شده برای این سفارش یا ارز قابل استفاده نیست.',
                                                                    );
                                                                    return;
                                                                }
                                                                if (
                                                                    refundAmount &&
                                                                    supplierCreditNotePayableId
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        'بازپرداخت نقدی و اعتبار تأمین‌کننده دو مسیر جدا هستند؛ یکی را انتخاب کنید.',
                                                                    );
                                                                    return;
                                                                }
                                                                if (
                                                                    refundAmount &&
                                                                    (compareDecimalAmounts(
                                                                        refundAmount,
                                                                        '0',
                                                                    ) !== 1 ||
                                                                        !financialAccountId)
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        'برای ثبت بازپرداخت نقدی، مبلغ مثبت و حساب نقدی/بانکی هم‌ارز ارز مبنا را انتخاب کنید.',
                                                                    );
                                                                    return;
                                                                }
                                                                if (
                                                                    lines.length
                                                                )
                                                                    confirmAndSend(
                                                                        supplierCreditNotePayableId
                                                                            ? 'مرجوعی ثبت و اعتبار تأمین‌کننده روی سند پرداختنی انتخاب‌شده اعمال شود؟ مانده بدهی و دفترکل به‌روزرسانی می‌شود.'
                                                                            : refundAmount
                                                                              ? 'مرجوعی ثبت و بازپرداخت نقدی به بهای میانگین موزون موجودی در دفترکل ثبت شود؟'
                                                                              : 'مرجوعی اقلام این سفارش بدون عملیات مالی ثبت شود؟',
                                                                        `/purchasing/${row.id}/returns`,
                                                                        {
                                                                            idempotency_key:
                                                                                key(),
                                                                            reason: val(
                                                                                `purchase_return_reason_${row.id}`,
                                                                            ).trim(),
                                                                            items: lines,
                                                                            ...(supplierCreditNotePayableId
                                                                                ? {
                                                                                      supplier_credit_note_payable_id:
                                                                                          Number(
                                                                                              supplierCreditNotePayableId,
                                                                                          ),
                                                                                  }
                                                                                : {}),
                                                                            ...(refundAmount
                                                                                ? {
                                                                                      refund_amount:
                                                                                          refundAmount,
                                                                                      financial_account_id:
                                                                                          Number(
                                                                                              financialAccountId,
                                                                                          ),
                                                                                  }
                                                                                : {}),
                                                                            ...(supplierCreditNotePayableId
                                                                                ? {
                                                                                      supplier_credit_note_payable_id:
                                                                                          Number(
                                                                                              supplierCreditNotePayableId,
                                                                                          ),
                                                                                  }
                                                                                : {}),
                                                                        },
                                                                        'post',
                                                                        () => {
                                                                            set(
                                                                                `purchase_return_reason_${row.id}`,
                                                                                '',
                                                                            );
                                                                            set(
                                                                                `purchase_return_refund_amount_${row.id}`,
                                                                                '',
                                                                            );
                                                                            set(
                                                                                `purchase_return_account_${row.id}`,
                                                                                '',
                                                                            );
                                                                            set(
                                                                                `purchase_return_credit_note_payable_${row.id}`,
                                                                                '',
                                                                            );
                                                                            orderLines(
                                                                                row.id,
                                                                            ).forEach(
                                                                                (
                                                                                    line,
                                                                                ) =>
                                                                                    set(
                                                                                        `purchase_return_quantity_${row.id}_${line.id}`,
                                                                                        '',
                                                                                    ),
                                                                            );
                                                                        },
                                                                    );
                                                                else
                                                                    setFeedback(
                                                                        translate(
                                                                            locale,
                                                                            'operations.result.purchaseReturnNoItems',
                                                                        ),
                                                                    );
                                                            }}
                                                        >
                                                            برگشت اقلام
                                                        </Button>
                                                    </div>
                                                ) : null}
                                                {!purchase &&
                                                row.status === 'posted' ? (
                                                    <div
                                                        id={`sale-return-${row.id}`}
                                                        className="flex min-w-[15rem] flex-col gap-2"
                                                    >
                                                        <p
                                                            id={`sale-return-${row.id}-guidance`}
                                                            role="note"
                                                            className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground"
                                                        >
                                                            {translate(
                                                                locale,
                                                                'operations.sales.returnHint',
                                                            )}
                                                        </p>
                                                        <div className="grid gap-2 rounded-md border p-2">
                                                            {orderLines(
                                                                row.id,
                                                            ).map(
                                                                (
                                                                    line,
                                                                    lineIndex,
                                                                ) => {
                                                                    const available =
                                                                        remainingDecimalAmount(
                                                                            scalarString(
                                                                                line.quantity ??
                                                                                    '0',
                                                                            ),
                                                                            scalarString(
                                                                                line.returned_quantity ??
                                                                                    '0',
                                                                            ),
                                                                        ) ??
                                                                        '0.0000';
                                                                    const field = `sale_return_quantity_${row.id}_${line.id}`;
                                                                    const validationField =
                                                                        'operations.sale-return.' +
                                                                        row.id +
                                                                        '.' +
                                                                        line.id +
                                                                        '.quantity';
                                                                    const serverKey =
                                                                        'items.' +
                                                                        lineIndex +
                                                                        '.quantity';
                                                                    const quantityError =
                                                                        operationFieldError(
                                                                            validationField,
                                                                            serverKey,
                                                                        );

                                                                    return (
                                                                        <label
                                                                            key={
                                                                                line.id
                                                                            }
                                                                            className="grid grid-cols-[minmax(0,1fr)_7rem] items-center gap-2 text-xs"
                                                                        >
                                                                            <span>
                                                                                {display(
                                                                                    line.product_name,
                                                                                )}{' '}
                                                                                ·
                                                                                قابل
                                                                                برگشت{' '}
                                                                                {display(
                                                                                    available,
                                                                                )}
                                                                            </span>
                                                                            <Input
                                                                                id={`sale-return-${row.id}-${line.id}-quantity`}
                                                                                type="number"
                                                                                min="0"
                                                                                max={
                                                                                    available
                                                                                }
                                                                                step="0.0001"
                                                                                aria-label={`مقدار برگشت ${display(line.product_name)}`}
                                                                                aria-invalid={Boolean(
                                                                                    quantityError,
                                                                                )}
                                                                                aria-describedby={[
                                                                                    `sale-return-${row.id}-guidance`,
                                                                                    quantityError
                                                                                        ? validationField +
                                                                                          '-error'
                                                                                        : undefined,
                                                                                ]
                                                                                    .filter(
                                                                                        Boolean,
                                                                                    )
                                                                                    .join(
                                                                                        ' ',
                                                                                    )}
                                                                                value={val(
                                                                                    field,
                                                                                    available,
                                                                                )}
                                                                                disabled={
                                                                                    compareDecimalAmounts(
                                                                                        available,
                                                                                        '0',
                                                                                    ) !==
                                                                                    1
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) => {
                                                                                    set(
                                                                                        field,
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                    );
                                                                                    clearOperationFieldError(
                                                                                        validationField,
                                                                                        serverKey,
                                                                                    );
                                                                                }}
                                                                                onBlur={() =>
                                                                                    operationsValidation.validateField(
                                                                                        validationField,
                                                                                    )
                                                                                }
                                                                            />
                                                                            {quantityError ? (
                                                                                <p
                                                                                    id={
                                                                                        validationField +
                                                                                        '-error'
                                                                                    }
                                                                                    role="alert"
                                                                                    className="col-span-2 text-xs text-destructive"
                                                                                >
                                                                                    {
                                                                                        quantityError
                                                                                    }
                                                                                </p>
                                                                            ) : null}
                                                                        </label>
                                                                    );
                                                                },
                                                            )}
                                                        </div>
                                                        {canManageFinancials ? (
                                                            <div className="grid gap-2 rounded-md border p-2 sm:grid-cols-3">
                                                                <p className="text-xs text-muted-foreground sm:col-span-3">
                                                                    سند
                                                                    بستانکاری
                                                                    مرجوعی همیشه
                                                                    ثبت می‌شود و
                                                                    ابتدا مانده
                                                                    دریافتنی را
                                                                    کاهش می‌دهد.
                                                                    مبلغ نقدی
                                                                    اختیاری است؛
                                                                    مازاد بدون
                                                                    بازپرداخت به
                                                                    اعتبار مشتری
                                                                    تبدیل می‌شود.
                                                                </p>
                                                                <label className="grid gap-1 text-xs">
                                                                    مبلغ
                                                                    بازپرداخت به
                                                                    مشتری
                                                                    <MoneyInput
                                                                        id={`sale-return-${row.id}-refund-amount`}
                                                                        aria-invalid={Boolean(
                                                                            operationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.refund_amount',
                                                                                'refund_amount',
                                                                            ),
                                                                        )}
                                                                        aria-describedby={[
                                                                            `sale-return-${row.id}-guidance`,
                                                                            operationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.refund_amount',
                                                                                'refund_amount',
                                                                            )
                                                                                ? `sale-return-${row.id}-refund-amount-error`
                                                                                : undefined,
                                                                        ]
                                                                            .filter(
                                                                                Boolean,
                                                                            )
                                                                            .join(
                                                                                ' ',
                                                                            )}
                                                                        onBlur={() =>
                                                                            operationsValidation.validateField(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.refund_amount',
                                                                            )
                                                                        }
                                                                        value={val(
                                                                            `sale_return_refund_amount_${row.id}`,
                                                                        )}
                                                                        onValueChange={(
                                                                            value,
                                                                        ) => {
                                                                            set(
                                                                                `sale_return_refund_amount_${row.id}`,
                                                                                value,
                                                                            );
                                                                            clearOperationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.refund_amount',
                                                                                'refund_amount',
                                                                            );
                                                                        }}
                                                                        currency={scalarString(
                                                                            row.currency,
                                                                            props
                                                                                .workspace
                                                                                .currency,
                                                                        )}
                                                                        min="0"
                                                                        density="compact"
                                                                    />
                                                                    {operationFieldError(
                                                                        'operations.sale-return.' +
                                                                            row.id +
                                                                            '.refund_amount',
                                                                        'refund_amount',
                                                                    ) ? (
                                                                        <p
                                                                            id={`sale-return-${row.id}-refund-amount-error`}
                                                                            role="alert"
                                                                            className="text-xs text-destructive"
                                                                        >
                                                                            {operationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.refund_amount',
                                                                                'refund_amount',
                                                                            )}
                                                                        </p>
                                                                    ) : null}
                                                                </label>
                                                                <label className="grid gap-1 text-xs">
                                                                    حساب مالی
                                                                    <select
                                                                        id={`sale-return-${row.id}-account`}
                                                                        aria-invalid={Boolean(
                                                                            operationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.financial_account_id',
                                                                                'financial_account_id',
                                                                            ),
                                                                        )}
                                                                        aria-describedby={[
                                                                            `sale-return-${row.id}-guidance`,
                                                                            operationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.financial_account_id',
                                                                                'financial_account_id',
                                                                            )
                                                                                ? `sale-return-${row.id}-account-error`
                                                                                : undefined,
                                                                        ]
                                                                            .filter(
                                                                                Boolean,
                                                                            )
                                                                            .join(
                                                                                ' ',
                                                                            )}
                                                                        onBlur={() =>
                                                                            operationsValidation.validateField(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.financial_account_id',
                                                                            )
                                                                        }
                                                                        aria-label={`حساب بازپرداخت فروش ${display(row.number)}`}
                                                                        value={val(
                                                                            `sale_return_account_${row.id}`,
                                                                        )}
                                                                        onChange={(
                                                                            event,
                                                                        ) => {
                                                                            set(
                                                                                `sale_return_account_${row.id}`,
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            );
                                                                            clearOperationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.financial_account_id',
                                                                                'financial_account_id',
                                                                            );
                                                                        }}
                                                                        className="h-9 rounded-md border bg-background px-2 text-sm"
                                                                    >
                                                                        <option value="">
                                                                            انتخاب
                                                                            حساب
                                                                        </option>
                                                                        {accounts
                                                                            .filter(
                                                                                (
                                                                                    account,
                                                                                ) =>
                                                                                    String(
                                                                                        account.currency,
                                                                                    ).toUpperCase() ===
                                                                                    String(
                                                                                        props
                                                                                            .workspace
                                                                                            .currency,
                                                                                    ).toUpperCase(),
                                                                            )
                                                                            .map(
                                                                                (
                                                                                    account,
                                                                                ) => (
                                                                                    <option
                                                                                        key={
                                                                                            account.id
                                                                                        }
                                                                                        value={String(
                                                                                            account.id,
                                                                                        )}
                                                                                    >
                                                                                        {display(
                                                                                            account.name,
                                                                                        )}
                                                                                    </option>
                                                                                ),
                                                                            )}
                                                                    </select>
                                                                    {operationFieldError(
                                                                        'operations.sale-return.' +
                                                                            row.id +
                                                                            '.financial_account_id',
                                                                        'financial_account_id',
                                                                    ) ? (
                                                                        <p
                                                                            id={`sale-return-${row.id}-account-error`}
                                                                            role="alert"
                                                                            className="text-xs text-destructive"
                                                                        >
                                                                            {operationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.financial_account_id',
                                                                                'financial_account_id',
                                                                            )}
                                                                        </p>
                                                                    ) : null}
                                                                </label>
                                                                <label className="grid gap-1 text-xs">
                                                                    دسته هزینه
                                                                    <select
                                                                        id={`sale-return-${row.id}-category`}
                                                                        aria-invalid={Boolean(
                                                                            operationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.category_id',
                                                                                'category_id',
                                                                            ),
                                                                        )}
                                                                        aria-describedby={[
                                                                            `sale-return-${row.id}-guidance`,
                                                                            operationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.category_id',
                                                                                'category_id',
                                                                            )
                                                                                ? `sale-return-${row.id}-category-error`
                                                                                : undefined,
                                                                        ]
                                                                            .filter(
                                                                                Boolean,
                                                                            )
                                                                            .join(
                                                                                ' ',
                                                                            )}
                                                                        onBlur={() =>
                                                                            operationsValidation.validateField(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.category_id',
                                                                            )
                                                                        }
                                                                        aria-label={`دسته هزینه برگشت فروش ${display(row.number)}`}
                                                                        value={val(
                                                                            `sale_return_category_${row.id}`,
                                                                        )}
                                                                        onChange={(
                                                                            event,
                                                                        ) => {
                                                                            set(
                                                                                `sale_return_category_${row.id}`,
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            );
                                                                            clearOperationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.category_id',
                                                                                'category_id',
                                                                            );
                                                                        }}
                                                                        className="h-9 rounded-md border bg-background px-2 text-sm"
                                                                    >
                                                                        <option value="">
                                                                            انتخاب
                                                                            دسته
                                                                        </option>
                                                                        {expenseCategories.map(
                                                                            (
                                                                                category,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        category.id
                                                                                    }
                                                                                    value={String(
                                                                                        category.id,
                                                                                    )}
                                                                                >
                                                                                    {display(
                                                                                        category.name,
                                                                                    )}
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                    </select>
                                                                    {operationFieldError(
                                                                        'operations.sale-return.' +
                                                                            row.id +
                                                                            '.category_id',
                                                                        'category_id',
                                                                    ) ? (
                                                                        <p
                                                                            id={`sale-return-${row.id}-category-error`}
                                                                            role="alert"
                                                                            className="text-xs text-destructive"
                                                                        >
                                                                            {operationFieldError(
                                                                                'operations.sale-return.' +
                                                                                    row.id +
                                                                                    '.category_id',
                                                                                'category_id',
                                                                            )}
                                                                        </p>
                                                                    ) : null}
                                                                </label>
                                                            </div>
                                                        ) : null}
                                                        <Input
                                                            id={`sale-return-${row.id}-reason`}
                                                            aria-label={`دلیل مرجوعی فروش ${display(row.number)}`}
                                                            value={val(
                                                                `sale_return_reason_${row.id}`,
                                                            )}
                                                            onChange={(
                                                                event,
                                                            ) => {
                                                                set(
                                                                    `sale_return_reason_${row.id}`,
                                                                    event.target
                                                                        .value,
                                                                );
                                                                clearOperationFieldError(
                                                                    'operations.sale-return.' +
                                                                        row.id +
                                                                        '.reason',
                                                                    'reason',
                                                                );
                                                            }}
                                                            onBlur={() =>
                                                                operationsValidation.validateField(
                                                                    'operations.sale-return.' +
                                                                        row.id +
                                                                        '.reason',
                                                                )
                                                            }
                                                            placeholder="دلیل مرجوعی فروش"
                                                            maxLength={180}
                                                            aria-required="true"
                                                            aria-invalid={Boolean(
                                                                operationFieldError(
                                                                    'operations.sale-return.' +
                                                                        row.id +
                                                                        '.reason',
                                                                    'reason',
                                                                ),
                                                            )}
                                                            aria-describedby={[
                                                                `sale-return-${row.id}-guidance`,
                                                                operationFieldError(
                                                                    'operations.sale-return.' +
                                                                        row.id +
                                                                        '.reason',
                                                                    'reason',
                                                                )
                                                                    ? `sale-return-${row.id}-reason-error`
                                                                    : undefined,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' ')}
                                                        />
                                                        {operationFieldError(
                                                            'operations.sale-return.' +
                                                                row.id +
                                                                '.reason',
                                                            'reason',
                                                        ) ? (
                                                            <p
                                                                id={`sale-return-${row.id}-reason-error`}
                                                                role="alert"
                                                                className="text-xs text-destructive"
                                                            >
                                                                {operationFieldError(
                                                                    'operations.sale-return.' +
                                                                        row.id +
                                                                        '.reason',
                                                                    'reason',
                                                                )}
                                                            </p>
                                                        ) : null}
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                !canManage ||
                                                                processing ||
                                                                !val(
                                                                    `sale_return_reason_${row.id}`,
                                                                ).trim()
                                                            }
                                                            onClick={() => {
                                                                const returnPrefix =
                                                                    'operations.sale-return.' +
                                                                    row.id +
                                                                    '.';
                                                                const returnFieldKeys =
                                                                    [
                                                                        returnPrefix +
                                                                            'reason',
                                                                        returnPrefix +
                                                                            'refund_amount',
                                                                        returnPrefix +
                                                                            'financial_account_id',
                                                                        returnPrefix +
                                                                            'category_id',
                                                                        ...orderLines(
                                                                            row.id,
                                                                        ).map(
                                                                            (
                                                                                line,
                                                                            ) =>
                                                                                returnPrefix +
                                                                                line.id +
                                                                                '.quantity',
                                                                        ),
                                                                    ];
                                                                if (
                                                                    !returnFieldKeys
                                                                        .map(
                                                                            (
                                                                                field,
                                                                            ) =>
                                                                                operationsValidation.validateField(
                                                                                    field,
                                                                                ),
                                                                        )
                                                                        .every(
                                                                            Boolean,
                                                                        )
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        translate(
                                                                            locale,
                                                                            'forms.validation.summary',
                                                                        ),
                                                                    );
                                                                    focusOperationFormError(
                                                                        'sale-return-' +
                                                                            row.id,
                                                                    );
                                                                    return;
                                                                }

                                                                const selections =
                                                                    orderLines(
                                                                        row.id,
                                                                    ).map(
                                                                        (
                                                                            line,
                                                                        ) => {
                                                                            const available =
                                                                                remainingDecimalAmount(
                                                                                    scalarString(
                                                                                        line.quantity ??
                                                                                            '0',
                                                                                    ),
                                                                                    scalarString(
                                                                                        line.returned_quantity ??
                                                                                            '0',
                                                                                    ),
                                                                                ) ??
                                                                                '0.0000';
                                                                            return {
                                                                                order_item_id:
                                                                                    Number(
                                                                                        line.id,
                                                                                    ),
                                                                                quantity:
                                                                                    val(
                                                                                        `sale_return_quantity_${row.id}_${line.id}`,
                                                                                        available,
                                                                                    ).trim(),
                                                                                available,
                                                                            };
                                                                        },
                                                                    );
                                                                if (
                                                                    selections.some(
                                                                        (
                                                                            line,
                                                                        ) => {
                                                                            const minimum =
                                                                                compareDecimalAmounts(
                                                                                    line.quantity,
                                                                                    '0',
                                                                                );
                                                                            const maximum =
                                                                                compareDecimalAmounts(
                                                                                    line.quantity,
                                                                                    line.available,
                                                                                );

                                                                            return (
                                                                                minimum ===
                                                                                    null ||
                                                                                minimum <
                                                                                    0 ||
                                                                                maximum ===
                                                                                    null ||
                                                                                maximum >
                                                                                    0
                                                                            );
                                                                        },
                                                                    )
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        translate(
                                                                            locale,
                                                                            'operations.result.saleReturnInvalidQuantity',
                                                                        ),
                                                                    );
                                                                    return;
                                                                }
                                                                const lines =
                                                                    selections
                                                                        .filter(
                                                                            (
                                                                                line,
                                                                            ) =>
                                                                                compareDecimalAmounts(
                                                                                    line.quantity,
                                                                                    '0',
                                                                                ) ===
                                                                                1,
                                                                        )
                                                                        .map(
                                                                            (
                                                                                line,
                                                                            ) => ({
                                                                                order_item_id:
                                                                                    line.order_item_id,
                                                                                quantity:
                                                                                    line.quantity,
                                                                            }),
                                                                        );
                                                                const refundAmount =
                                                                    val(
                                                                        `sale_return_refund_amount_${row.id}`,
                                                                    ).trim();
                                                                const financialAccountId =
                                                                    val(
                                                                        `sale_return_account_${row.id}`,
                                                                    );

                                                                if (
                                                                    refundAmount &&
                                                                    compareDecimalAmounts(
                                                                        refundAmount,
                                                                        '0',
                                                                    ) !== 0 &&
                                                                    (compareDecimalAmounts(
                                                                        refundAmount,
                                                                        '0',
                                                                    ) !== 1 ||
                                                                        !financialAccountId)
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        'برای بازپرداخت نقدی، مبلغ مثبت و حساب پرداخت را کامل کنید.',
                                                                    );
                                                                    return;
                                                                }
                                                                if (
                                                                    lines.length
                                                                )
                                                                    confirmAndSend(
                                                                        'مرجوعی اقلام ثبت و سند بستانکاری صادر شود؟ ابتدا مانده دریافتنی کاهش می‌یابد؛ بازپرداخت نقدی فقط از اعتبار مازاد انجام می‌شود و باقی‌مانده به اعتبار مشتری تبدیل خواهد شد.',
                                                                        `/sales/${row.id}/returns`,
                                                                        {
                                                                            idempotency_key:
                                                                                key(),
                                                                            reason: val(
                                                                                `sale_return_reason_${row.id}`,
                                                                            ).trim(),
                                                                            items: lines,
                                                                            ...(refundAmount &&
                                                                            compareDecimalAmounts(
                                                                                refundAmount,
                                                                                '0',
                                                                            ) ===
                                                                                1
                                                                                ? {
                                                                                      refund_amount:
                                                                                          refundAmount,
                                                                                      financial_account_id:
                                                                                          Number(
                                                                                              financialAccountId,
                                                                                          ),
                                                                                  }
                                                                                : {}),
                                                                        },
                                                                        'post',
                                                                        () => {
                                                                            set(
                                                                                `sale_return_reason_${row.id}`,
                                                                                '',
                                                                            );
                                                                            set(
                                                                                `sale_return_refund_amount_${row.id}`,
                                                                                '',
                                                                            );
                                                                            set(
                                                                                `sale_return_account_${row.id}`,
                                                                                '',
                                                                            );
                                                                            orderLines(
                                                                                row.id,
                                                                            ).forEach(
                                                                                (
                                                                                    line,
                                                                                ) =>
                                                                                    set(
                                                                                        `sale_return_quantity_${row.id}_${line.id}`,
                                                                                        '',
                                                                                    ),
                                                                            );
                                                                        },
                                                                    );
                                                                else
                                                                    setFeedback(
                                                                        translate(
                                                                            locale,
                                                                            'operations.result.saleReturnNoItems',
                                                                        ),
                                                                    );
                                                            }}
                                                        >
                                                            برگشت اقلام
                                                        </Button>
                                                    </div>
                                                ) : null}
                                            </div>
                                        ),
                                    },
                                ]}
                            />
                            <Pager value={records.orders} />
                        </div>,
                    )}
                </>
            );
        }
        return (
            <>
                {!canViewFinancials && (
                    <p
                        role="status"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                        data-lenya-tour-target="cash-register-permission-notice"
                    >
                        برای مشاهده شیفت‌ها و گردش صندوق، مجوز مشاهده امور مالی
                        لازم است.
                    </p>
                )}
                {canViewFinancials &&
                    panel(
                        'شروع شیفت صندوق',
                        'حساب نقدیِ فعال با ارز مبنای سازمان و شعبه مجاز انتخاب کنید؛ مبنای محاسبه موجودی از دفترکل خوانده می‌شود.',
                        <form
                            id="cash-open-shift-form"
                            data-lenya-tour-target="cash-register-open-shift"
                            noValidate
                            onSubmit={submitCashConfirmed(
                                'cash-open-shift-form',
                                [
                                    'cash.open.financial_account_id',
                                    'cash.open.branch_id',
                                    'cash.open.opening_amount',
                                ],
                                '/cash-register/shifts',
                                () => ({
                                    financial_account_id: Number(
                                        val('financial_account_id'),
                                    ),
                                    branch_id: val('branch_id')
                                        ? Number(val('branch_id'))
                                        : null,
                                    opening_amount: val('opening_amount'),
                                }),
                                translate(
                                    locale,
                                    'operations.cash.confirm.openShift',
                                    {
                                        amount: val('opening_amount'),
                                        currency: props.workspace.currency,
                                    },
                                ),
                                () =>
                                    setFeedback(
                                        translate(
                                            locale,
                                            'operations.cash.result.opened',
                                        ),
                                    ),
                            )}
                            className="grid gap-3 md:grid-cols-4"
                        >
                            <p
                                id="cash-open-shift-hint"
                                role="note"
                                className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground md:col-span-4"
                            >
                                {translate(
                                    locale,
                                    'operations.cash.openShiftHint',
                                )}
                            </p>
                            <SelectField
                                id="cash-open-account"
                                label="حساب صندوق"
                                value={val('financial_account_id')}
                                onChange={(value) => {
                                    set('financial_account_id', value);
                                    clearCashFieldError(
                                        'cash.open.financial_account_id',
                                        'financial_account_id',
                                    );
                                }}
                                onBlur={() =>
                                    cashValidation.validateField(
                                        'cash.open.financial_account_id',
                                    )
                                }
                                error={cashFieldError(
                                    'cash.open.financial_account_id',
                                    'financial_account_id',
                                )}
                                options={optionRows(
                                    accounts.filter(
                                        (account) =>
                                            account.type === 'cash' &&
                                            account.currency ===
                                                props.workspace.currency,
                                    ),
                                )}
                                required
                                describedBy="cash-open-shift-hint"
                            />
                            <SelectField
                                id="cash-open-branch"
                                label="شعبه"
                                value={val('branch_id')}
                                onChange={(value) => {
                                    set('branch_id', value);
                                    clearCashFieldError(
                                        'cash.open.branch_id',
                                        'branch_id',
                                    );
                                }}
                                onBlur={() =>
                                    cashValidation.validateField(
                                        'cash.open.branch_id',
                                    )
                                }
                                error={cashFieldError(
                                    'cash.open.branch_id',
                                    'branch_id',
                                )}
                                options={optionRows(branches)}
                                describedBy="cash-open-shift-hint"
                            />
                            <Field
                                id="cash-opening-amount"
                                label="موجودی آغازین (ورودی)"
                                type="number"
                                value={val('opening_amount')}
                                onChange={(value) => {
                                    set('opening_amount', value);
                                    clearCashFieldError(
                                        'cash.open.opening_amount',
                                        'opening_amount',
                                    );
                                }}
                                onBlur={() =>
                                    cashValidation.validateField(
                                        'cash.open.opening_amount',
                                    )
                                }
                                error={cashFieldError(
                                    'cash.open.opening_amount',
                                    'opening_amount',
                                )}
                                min={0}
                                money
                                currency={props.workspace.currency}
                                required
                                describedBy="cash-open-shift-hint"
                            />
                            <Button
                                disabled={!canManageFinancials || processing}
                            >
                                شروع شیفت
                            </Button>
                        </form>,
                    )}
                {canViewFinancials &&
                    panel(
                        'ثبت دریافت / پرداخت',
                        'اثر مالی از سرویس دفترکل موجود عبور می‌کند؛ ثبت تکراری با کلید یکتا رد می‌شود.',
                        <form
                            id="cash-movement-form"
                            data-lenya-tour-target="cash-register-movement"
                            noValidate
                            onSubmit={submitCashConfirmed(
                                'cash-movement-form',
                                [
                                    'cash.movement.shift_id',
                                    'cash.movement.direction',
                                    'cash.movement.amount',
                                    'cash.movement.currency',
                                    'cash.movement.category_id',
                                    'cash.movement.reason',
                                ],
                                `/cash-register/shifts/${val('shift_id')}/movements`,
                                () => ({
                                    direction: val('direction', 'in'),
                                    amount: val('amount'),
                                    currency: props.workspace.currency,
                                    category_id: Number(val('category_id')),
                                    reason: val('reason'),
                                    idempotency_key: cashMovementIdempotencyKey(
                                        val('shift_id'),
                                    ),
                                }),
                                translate(
                                    locale,
                                    val('direction', 'in') === 'in'
                                        ? 'operations.cash.confirm.movement.in'
                                        : 'operations.cash.confirm.movement.out',
                                    {
                                        amount: val('amount'),
                                        currency: val(
                                            'currency',
                                            props.workspace.currency,
                                        ).toUpperCase(),
                                        shift: val('shift_id'),
                                    },
                                ),
                                () => {
                                    clearCashMovementIdempotencyKey();
                                    setFeedback(
                                        translate(
                                            locale,
                                            val('direction', 'in') === 'in'
                                                ? 'operations.cash.result.movement.in'
                                                : 'operations.cash.result.movement.out',
                                        ),
                                    );
                                },
                            )}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <p
                                id="cash-movement-hint"
                                role="note"
                                className="rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground md:col-span-3"
                            >
                                {translate(
                                    locale,
                                    'operations.cash.movementHint',
                                )}
                            </p>
                            <SelectField
                                id="cash-movement-shift"
                                label="شیفت باز"
                                value={val('shift_id')}
                                onChange={(value) => {
                                    set('shift_id', value);
                                    clearCashFieldError(
                                        'cash.movement.shift_id',
                                        'shift',
                                    );
                                }}
                                onBlur={() =>
                                    cashValidation.validateField(
                                        'cash.movement.shift_id',
                                    )
                                }
                                error={cashFieldError(
                                    'cash.movement.shift_id',
                                    'shift',
                                )}
                                options={optionRows(
                                    shifts.filter((s) => s.status === 'open'),
                                )}
                                required
                                describedBy="cash-movement-hint"
                            />
                            <SelectField
                                id="cash-movement-direction"
                                label="نوع"
                                value={val('direction', 'in')}
                                onChange={(value) => {
                                    set('direction', value);
                                    clearCashFieldError(
                                        'cash.movement.direction',
                                        'direction',
                                    );
                                }}
                                onBlur={() =>
                                    cashValidation.validateField(
                                        'cash.movement.direction',
                                    )
                                }
                                error={cashFieldError(
                                    'cash.movement.direction',
                                    'direction',
                                )}
                                options={[
                                    { value: 'in', label: 'دریافت' },
                                    { value: 'out', label: 'پرداخت' },
                                ]}
                                describedBy="cash-movement-hint"
                            />
                            <Field
                                id="cash-movement-amount"
                                label="مبلغ"
                                type="number"
                                value={val('amount')}
                                onChange={(value) => {
                                    set('amount', value);
                                    clearCashFieldError(
                                        'cash.movement.amount',
                                        'amount',
                                    );
                                }}
                                onBlur={() =>
                                    cashValidation.validateField(
                                        'cash.movement.amount',
                                    )
                                }
                                error={cashFieldError(
                                    'cash.movement.amount',
                                    'amount',
                                )}
                                min={0.0001}
                                money
                                currency={props.workspace.currency}
                                required
                                describedBy="cash-movement-hint"
                            />
                            <Field
                                id="cash-movement-currency"
                                label="واحد پول"
                                value={props.workspace.currency}
                                onChange={() => undefined}
                                readOnly
                                error={cashFieldError(
                                    'cash.movement.currency',
                                    'currency',
                                )}
                                describedBy="cash-movement-hint"
                            />
                            <SelectField
                                id="cash-movement-category"
                                label="دسته مالی"
                                value={val('category_id')}
                                onChange={(value) => {
                                    set('category_id', value);
                                    clearCashFieldError(
                                        'cash.movement.category_id',
                                        'category_id',
                                    );
                                }}
                                onBlur={() =>
                                    cashValidation.validateField(
                                        'cash.movement.category_id',
                                    )
                                }
                                error={cashFieldError(
                                    'cash.movement.category_id',
                                    'category_id',
                                )}
                                options={optionRows(
                                    val('direction', 'in') === 'in'
                                        ? incomeCategories
                                        : expenseCategories,
                                )}
                                required
                                describedBy="cash-movement-hint"
                            />
                            <Field
                                id="cash-movement-reason"
                                label="شرح"
                                value={val('reason')}
                                onChange={(value) => {
                                    set('reason', value);
                                    clearCashFieldError(
                                        'cash.movement.reason',
                                        'reason',
                                    );
                                }}
                                onBlur={() =>
                                    cashValidation.validateField(
                                        'cash.movement.reason',
                                    )
                                }
                                error={cashFieldError(
                                    'cash.movement.reason',
                                    'reason',
                                )}
                                describedBy="cash-movement-hint"
                            />
                            <Button
                                disabled={!canManageFinancials || processing}
                            >
                                ثبت گردش صندوق
                            </Button>
                        </form>,
                    )}
                {canViewFinancials &&
                    panel(
                        'شیفت‌ها',
                        'موجودی مورد انتظار از گردش دفترکل در بازه شیفت محاسبه می‌شود؛ اختلاف شمارش با شرح علت در تاریخچه نگهداری می‌شود.',
                        <div data-lenya-tour-target="cash-register-shifts">
                            <p
                                id="cash-close-shift-hint"
                                role="note"
                                className="mb-3 rounded-lg border border-dashed bg-muted/30 p-3 text-xs leading-5 text-muted-foreground"
                            >
                                {translate(
                                    locale,
                                    'operations.cash.closingHint',
                                )}
                            </p>
                            <DataTable
                                data={shifts}
                                empty="شیفتی ثبت نشده است."
                                columns={[
                                    { key: 'id', label: 'شناسه' },
                                    {
                                        key: 'financial_account_id',
                                        label: 'حساب مالی',
                                    },
                                    { key: 'status', label: 'وضعیت' },
                                    {
                                        key: 'elapsed_seconds',
                                        label: 'مدت شیفت',
                                        render: (row) => (
                                            <LiveElapsedTime
                                                initialSeconds={Number(
                                                    row.elapsed_seconds ?? 0,
                                                )}
                                                running={row.status === 'open'}
                                            />
                                        ),
                                    },
                                    {
                                        key: 'opening_amount',
                                        label: 'موجودی آغازین',
                                    },
                                    {
                                        key: 'closing_amount',
                                        label: 'موجودی شمارش‌شده',
                                        render: (row) =>
                                            row.closing_amount === null ||
                                            row.closing_amount === undefined
                                                ? '—'
                                                : `${display(row.closing_amount)} ${display(row.closing_currency)}`,
                                    },
                                    {
                                        key: 'expected_closing_amount',
                                        label: 'موجودی مورد انتظار',
                                        render: (row) =>
                                            row.expected_closing_amount ===
                                                null ||
                                            row.expected_closing_amount ===
                                                undefined
                                                ? '—'
                                                : `${display(row.expected_closing_amount)} ${display(row.closing_currency)}`,
                                    },
                                    {
                                        key: 'closing_difference_amount',
                                        label: 'اختلاف شمارش',
                                        render: (row) =>
                                            row.closing_difference_amount ===
                                                null ||
                                            row.closing_difference_amount ===
                                                undefined
                                                ? '—'
                                                : `${display(row.closing_difference_amount)} ${display(row.closing_currency)}`,
                                    },
                                    {
                                        key: 'discrepancy_reason',
                                        label: 'دلیل مغایرت',
                                    },
                                    {
                                        key: 'actions',
                                        label: 'عملیات',
                                        render: (row) =>
                                            row.status === 'open' ? (
                                                <div className="flex items-center gap-2">
                                                    <div
                                                        id={`cash-close-shift-${row.id}`}
                                                        className="min-w-0 space-y-1"
                                                    >
                                                        <MoneyInput
                                                            id={`cash-close-${row.id}-closing_amount`}
                                                            aria-label="موجودی پایان شیفت"
                                                            aria-invalid={Boolean(
                                                                cashFieldError(
                                                                    `cash.close.${row.id}.closing_amount`,
                                                                    'closing_amount',
                                                                ),
                                                            )}
                                                            aria-describedby={[
                                                                'cash-close-shift-hint',
                                                                cashFieldError(
                                                                    `cash.close.${row.id}.closing_amount`,
                                                                    'closing_amount',
                                                                )
                                                                    ? `cash-close-${row.id}-closing_amount-error`
                                                                    : undefined,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' ')}
                                                            onBlur={() =>
                                                                cashValidation.validateField(
                                                                    `cash.close.${row.id}.closing_amount`,
                                                                )
                                                            }
                                                            value={val(
                                                                `close_${row.id}`,
                                                            )}
                                                            onValueChange={(
                                                                value,
                                                            ) => {
                                                                set(
                                                                    `close_${row.id}`,
                                                                    value,
                                                                );
                                                                clearCashFieldError(
                                                                    `cash.close.${row.id}.closing_amount`,
                                                                    'closing_amount',
                                                                );
                                                            }}
                                                            currency={
                                                                props.workspace
                                                                    .currency
                                                            }
                                                            min="0"
                                                            density="compact"
                                                            placeholder="موجودی پایان"
                                                        />
                                                        <InputError
                                                            id={`cash-close-${row.id}-closing_amount-error`}
                                                            role="alert"
                                                            message={cashFieldError(
                                                                `cash.close.${row.id}.closing_amount`,
                                                                'closing_amount',
                                                            )}
                                                        />
                                                        <label className="grid gap-1 text-xs text-muted-foreground">
                                                            دلیل اختلاف (در صورت
                                                            مغایرت)
                                                            <Input
                                                                aria-label="دلیل اختلاف موجودی صندوق"
                                                                value={val(
                                                                    `close_reason_${row.id}`,
                                                                )}
                                                                maxLength={500}
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    set(
                                                                        `close_reason_${row.id}`,
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                            />
                                                        </label>
                                                    </div>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            !canManageFinancials ||
                                                            processing
                                                        }
                                                        onClick={() =>
                                                            closeCashShift(
                                                                Number(row.id),
                                                            )
                                                        }
                                                    >
                                                        بستن شیفت
                                                    </Button>
                                                </div>
                                            ) : (
                                                '—'
                                            ),
                                    },
                                ]}
                            />
                        </div>,
                    )}
            </>
        );
    })();

    return (
        <>
            <Head title={pageTitle} />
            <div
                dir="rtl"
                className="operations-live-page mx-auto max-w-7xl min-w-0 space-y-6 pb-10"
            >
                <header
                    className="operations-page-header space-y-4"
                    data-lenya-tour-target={`operations-${section}-overview`}
                >
                    <div className="operations-page-heading flex flex-wrap items-center justify-between gap-4">
                        <div className="min-w-0">
                            <div className="operations-page-eyebrow">
                                <span className="operations-live-indicator" />
                                مرکز عملیات روزانه{' '}
                                <span aria-hidden="true">/</span>{' '}
                                {props.workspace?.name}
                            </div>
                            <div className="mt-3 flex items-center gap-3">
                                <span
                                    className="operations-page-icon"
                                    aria-hidden="true"
                                >
                                    {sectionMeta[section].icon}
                                </span>
                                <h1 className="text-2xl font-black">
                                    {pageTitle}
                                </h1>
                            </div>
                            <p className="operations-page-description mt-2 text-sm text-muted-foreground">
                                {sectionMeta[section].description}
                            </p>
                        </div>
                        <div className="operations-page-status flex flex-wrap items-center gap-2">
                            <Button
                                size="sm"
                                type="button"
                                variant="outline"
                                asChild
                            >
                                <Link href="/dashboard">خانه Lenya</Link>
                            </Button>
                            {[
                                'catalog',
                                'inventory',
                                'parties',
                                'purchasing',
                                'sales',
                                'pos',
                            ].includes(section) && (
                                <Button
                                    size="sm"
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        openPrerequisiteGuide(
                                            section === 'catalog'
                                                ? 'product'
                                                : section === 'parties'
                                                  ? 'party'
                                                  : section === 'purchasing' ||
                                                      section === 'sales' ||
                                                      section === 'pos'
                                                    ? 'party'
                                                    : 'stock',
                                        )
                                    }
                                >
                                    راهنمای پیش‌نیازها
                                </Button>
                            )}
                            <Badge variant="outline">اطلاعات فضای کاری</Badge>
                            {branches.length > 1 && (
                                <Badge variant="secondary">
                                    نمای کلی{' '}
                                    {branches.length.toLocaleString('fa-IR')}{' '}
                                    شعبه مجاز
                                </Badge>
                            )}
                            <Badge
                                variant={
                                    canManage ||
                                    (section === 'inventory' &&
                                        canManageInventory) ||
                                    (section === 'cash-register' &&
                                        canManageFinancials)
                                        ? 'default'
                                        : 'secondary'
                                }
                            >
                                {canManage ||
                                (section === 'inventory' &&
                                    canManageInventory) ||
                                (section === 'cash-register' &&
                                    canManageFinancials)
                                    ? 'امکان ثبت عملیات'
                                    : 'دسترسی مشاهده'}
                            </Badge>
                        </div>
                    </div>
                    <nav
                        aria-label="ناوبری عملیات"
                        data-lenya-tour-target={`operations-${section}-navigation`}
                        className="operations-section-nav flex gap-1 overflow-x-auto rounded-2xl border p-1.5"
                    >
                        {(Object.keys(titles) as Section[]).map((item) => (
                            <Link
                                key={item}
                                href={`/workspaces/${workspaceId}/operations/${item}`}
                                prefetch
                                aria-current={
                                    section === item ? 'page' : undefined
                                }
                                className={`operations-section-link shrink-0 rounded-xl px-3 py-2.5 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${section === item ? 'is-active bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}
                            >
                                {sectionMeta[item].shortLabel}
                            </Link>
                        ))}
                    </nav>
                </header>
                {props.flash?.success ||
                feedback ||
                (props.errors && Object.keys(props.errors).length) ? (
                    <div
                        role={
                            Object.keys(props.errors ?? {}).length
                                ? 'alert'
                                : feedbackType
                        }
                        aria-live={
                            Object.keys(props.errors ?? {}).length ||
                            feedbackType === 'alert'
                                ? 'assertive'
                                : 'polite'
                        }
                        aria-atomic="true"
                        className={`operations-feedback rounded-xl border px-4 py-3 text-sm ${Object.keys(props.errors ?? {}).length || feedbackType === 'alert' ? 'is-error' : 'is-success'}`}
                    >
                        {feedback ||
                            props.flash?.success ||
                            Object.values(props.errors ?? {}).join(' · ')}
                    </div>
                ) : null}
                {content}
                {barcodeManagerProductId !== null ? (
                    <ProductBarcodeManager
                        open={barcodeManagerProductId !== null}
                        onOpenChange={(next) => {
                            if (!next) {
                                setBarcodeManagerProductId(null);
                                setBarcodeManagerProductName('');
                                router.reload();
                            }
                        }}
                        workspaceId={Number(workspaceId ?? 0)}
                        productId={barcodeManagerProductId}
                        productName={barcodeManagerProductName}
                        canManage={canManage}
                    />
                ) : null}
                <UniversalScannerDialog
                    open={scannerOpen}
                    onOpenChange={setScannerOpen}
                    workspaceId={Number(workspaceId ?? 0)}
                    title={
                        scannerTarget === 'catalog'
                            ? 'اسکن بارکد اصلی کالا'
                            : scannerTarget === 'stocktake'
                              ? 'شمارش پیوسته موجودی'
                              : scannerTarget === 'adjustment'
                                ? 'انتخاب کالا برای تعدیل موجودی'
                                : scannerTarget === 'transfer'
                                  ? 'انتخاب کالا برای انتقال بین انبارها'
                                  : scannerTarget === 'receipt'
                                    ? 'اسکن اقلام دریافت سفارش خرید'
                                    : 'افزودن اقلام به پیش‌نویس'
                    }
                    onApply={applyScannedLines}
                />
                {guideContent && (
                    <ManufacturingPrerequisiteGuideDialog
                        open={guideOpen}
                        onOpenChange={setGuideOpen}
                        title={guideContent.title}
                        description={guideContent.description}
                        steps={guideContent.steps}
                        footerNote={guideContent.footerNote}
                    />
                )}
            </div>
        </>
    );
}
