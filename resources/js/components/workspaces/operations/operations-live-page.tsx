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
    useRef,
    useState,
    type FormEvent,
    type ReactNode,
} from 'react';

import LiveElapsedTime from '@/components/workspaces/core/LiveElapsedTime';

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
import { MoneyInput } from '@/components/ui/money-input';
import { compareDecimalAmounts, remainingDecimalAmount } from '@/lib/finance';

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
}) {
    return (
        <label className="operations-field grid min-w-0 gap-1.5 text-sm">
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
                    value={value}
                    onValueChange={onChange}
                    currency={currency}
                    min={min}
                    max={max}
                    required={required}
                    readOnly={readOnly}
                    placeholder={placeholder ?? `ورود ${label}`}
                />
            ) : (
                <Input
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
    disabled = false,
    onEmptyClick,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
    required?: boolean;
    disabled?: boolean;
    onEmptyClick?: () => void;
}) {
    return (
        <label className="operations-field grid min-w-0 gap-1.5 text-sm">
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
                required={required}
                disabled={disabled}
                value={value}
                onChange={(event) => onChange(event.target.value)}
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
}) {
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
                        <div className="grid gap-2 sm:grid-cols-[2fr_1fr_1fr_auto]">
                            <SelectField
                                label={`کالا / خدمت ${index + 1}`}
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
                                }}
                                options={options}
                                required
                                onEmptyClick={onProductMissing}
                            />
                            {!line.weight_method ? (
                                <SelectField
                                    label="واحد ورود سند"
                                    value={line.unit_id || stockUnitId}
                                    onChange={(unitId) =>
                                        changeLine(index, { unit_id: unitId })
                                    }
                                    options={unitOptions}
                                    required
                                />
                            ) : null}
                            <Field
                                label={
                                    line.weight_method
                                        ? 'مقدار خالص (محاسبه سرور)'
                                        : 'تعداد / مقدار'
                                }
                                type="number"
                                min={0.0001}
                                step="any"
                                value={line.weight_method ? '' : line.quantity}
                                onChange={(v) =>
                                    changeLine(index, { quantity: v })
                                }
                                required={!line.weight_method}
                                readOnly={Boolean(line.weight_method)}
                                placeholder={
                                    line.weight_method
                                        ? 'پس از ثبت وزن محاسبه می‌شود'
                                        : undefined
                                }
                            />
                            <Field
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
                                onChange={(v) =>
                                    changeLine(index, { unit_price: v })
                                }
                                required
                                readOnly={usesPriceList}
                            />
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="self-end"
                                disabled={value.length === 1}
                                onClick={() =>
                                    onChange(
                                        value.filter((_, i) => i !== index),
                                    )
                                }
                            >
                                حذف
                            </Button>
                        </div>

                        {weightEnabled ? (
                            <div className="grid gap-2 rounded-lg bg-muted/30 p-3 sm:grid-cols-4">
                                <SelectField
                                    label="روش ثبت وزن"
                                    value={line.weight_method ?? ''}
                                    onChange={(method) =>
                                        changeLine(index, {
                                            weight_method:
                                                method as DraftLine['weight_method'],
                                            quantity: method ? '' : '1',
                                            weight_unit:
                                                line.weight_unit || productUnit,
                                            gross_weight: '',
                                            tare_weight: '',
                                            net_weight: '',
                                        })
                                    }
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
                                />
                                {line.weight_method ? (
                                    <SelectField
                                        label="واحد وزن"
                                        value={line.weight_unit || productUnit}
                                        onChange={(unit) =>
                                            changeLine(index, {
                                                weight_unit: unit,
                                            })
                                        }
                                        options={weightUnitOptions}
                                        required
                                    />
                                ) : null}
                                {line.weight_method === 'gross_tare' ? (
                                    <>
                                        <Field
                                            label="وزن ناخالص"
                                            type="number"
                                            min={0.0001}
                                            step="any"
                                            value={line.gross_weight ?? ''}
                                            onChange={(v) =>
                                                changeLine(index, {
                                                    gross_weight: v,
                                                })
                                            }
                                            required
                                        />
                                        <Field
                                            label="وزن ظرف / بسته"
                                            type="number"
                                            min={0}
                                            step="any"
                                            value={line.tare_weight ?? ''}
                                            onChange={(v) =>
                                                changeLine(index, {
                                                    tare_weight: v,
                                                })
                                            }
                                            required
                                        />
                                    </>
                                ) : null}
                                {line.weight_method === 'net' ? (
                                    <Field
                                        label="وزن خالص"
                                        type="number"
                                        min={0.0001}
                                        step="any"
                                        value={line.net_weight ?? ''}
                                        onChange={(v) =>
                                            changeLine(index, { net_weight: v })
                                        }
                                        required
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
                onClick={() =>
                    onChange([
                        ...value,
                        { product_id: '', quantity: '1', unit_price: '' },
                    ])
                }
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
                    onSubmit={submit}
                    className="mt-3 grid gap-3 sm:grid-cols-2"
                >
                    <SelectField
                        label="روش ثبت وزن"
                        value={form.data.weight_method}
                        onChange={(value) =>
                            form.setData(
                                'weight_method',
                                value as 'gross_tare' | 'net',
                            )
                        }
                        options={[
                            { value: 'gross_tare', label: 'ناخالص منهای ظرف' },
                            { value: 'net', label: 'ورود مستقیم خالص' },
                        ]}
                        required
                    />
                    <SelectField
                        label="واحد ورودی"
                        value={form.data.weight_unit}
                        onChange={(value) => form.setData('weight_unit', value)}
                        options={unitOptions}
                        required
                    />
                    {form.data.weight_method === 'gross_tare' ? (
                        <>
                            <Field
                                label="وزن ناخالص"
                                type="number"
                                min={0.0001}
                                step="any"
                                value={form.data.gross_weight}
                                onChange={(value) =>
                                    form.setData('gross_weight', value)
                                }
                                required
                            />
                            <Field
                                label="وزن ظرف / بسته"
                                type="number"
                                min={0}
                                step="any"
                                value={form.data.tare_weight}
                                onChange={(value) =>
                                    form.setData('tare_weight', value)
                                }
                                required
                            />
                        </>
                    ) : (
                        <Field
                            label="وزن خالص"
                            type="number"
                            min={0.0001}
                            step="any"
                            value={form.data.net_weight}
                            onChange={(value) =>
                                form.setData('net_weight', value)
                            }
                            required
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
        { product_id: '', counted_quantity: '', note: '' },
    ]);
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
    const val = (name: string, fallback = '') => values[name] ?? fallback;
    const set = (name: string, value: string) =>
        setValues((old) => ({ ...old, [name]: value }));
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
        const allowed =
            canManage ||
            (inventoryWrite && canManageInventory) ||
            (financePolicyWrite && canManageFinancials) ||
            discountApprovalWrite ||
            purchaseRefundReversalWrite;
        if (!allowed || processingRef.current) return;

        processingRef.current = true;
        setProcessing(true);
        setFeedbackType('status');
        setFeedback('در حال ثبت عملیات...');
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setFeedbackType('status');
                setFeedback('عملیات با موفقیت ثبت شد.');
                if (clearDrafts) {
                    setValues({});
                    setLineItems([
                        { product_id: '', quantity: '1', unit_price: '' },
                    ]);
                    setSelectedPosPriceList('');
                    setStocktakeLines([
                        { product_id: '', counted_quantity: '', note: '' },
                    ]);
                    setEditingProductId(null);
                    setEditingCategoryId(null);
                    setEditingUnitId(null);
                    setEditingWarehouseId(null);
                }
                afterSuccess?.();
            },
            onError: (errors: Record<string, string>) => {
                setFeedbackType('alert');
                setFeedback(
                    Object.values(errors).join(' · ') ||
                        'اعتبارسنجی انجام نشد.',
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

    const submit =
        (path: string, build: () => OperationPayload) =>
        (event: FormEvent<HTMLFormElement>) => {
            event.preventDefault();
            send(path, build(), 'post', true);
        };
    const submitConfirmed =
        (path: string, build: () => OperationPayload, message: string) =>
        (event: FormEvent<HTMLFormElement>) => {
            event.preventDefault();
            if (!window.confirm(message)) return;
            send(path, build(), 'post');
        };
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
    const submitConfirmedAndClear =
        (path: string, build: () => OperationPayload, message: string) =>
        (event: FormEvent<HTMLFormElement>) => {
            event.preventDefault();
            if (!window.confirm(message)) return;
            send(path, build(), 'post', false, () => {
                setStocktakeLines([
                    { product_id: '', counted_quantity: '', note: '' },
                ]);
            });
        };
    const panel = (title: string, description: string, children: ReactNode) => (
        <Card className="operations-panel">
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
                            onSubmit={submit('/parties', () => ({
                                ...values,
                                type: val('type', defaultPartyType),
                            }))}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <Field
                                label="نام"
                                value={val('name')}
                                onChange={(v) => set('name', v)}
                                required
                            />

                            <SelectField
                                label="نوع"
                                value={val('type', defaultPartyType)}
                                onChange={(v) => set('type', v)}
                                options={[
                                    { value: 'customer', label: 'مشتری' },
                                    { value: 'supplier', label: 'تأمین‌کننده' },
                                    { value: 'both', label: 'هر دو' },
                                ]}
                            />
                            <Field
                                label="تلفن"
                                value={val('phone')}
                                onChange={(v) => set('phone', v)}
                            />
                            <Field
                                label="ایمیل"
                                type="email"
                                value={val('email')}
                                onChange={(v) => set('email', v)}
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
                                          onSubmit={(event) => {
                                              event.preventDefault();
                                              send(
                                                  `/parties/${editingPartyId}`,
                                                  {
                                                      name: val(
                                                          'edit_party_name',
                                                      ),
                                                      type: val(
                                                          'edit_party_type',
                                                      ),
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
                                                  },
                                                  'patch',
                                                  false,
                                                  () => {
                                                      setEditingPartyId(null);
                                                      setValues({});
                                                  },
                                              );
                                          }}
                                          className="grid gap-3 md:grid-cols-3"
                                      >
                                          <Field
                                              label="نام"
                                              value={val('edit_party_name')}
                                              onChange={(value) =>
                                                  set('edit_party_name', value)
                                              }
                                              required
                                          />

                                          <SelectField
                                              label="نوع"
                                              value={val(
                                                  'edit_party_type',
                                                  defaultPartyType,
                                              )}
                                              onChange={(value) =>
                                                  set('edit_party_type', value)
                                              }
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
                                          />
                                          <Field
                                              label="تلفن"
                                              value={val('edit_party_phone')}
                                              onChange={(value) =>
                                                  set('edit_party_phone', value)
                                              }
                                          />
                                          <Field
                                              label="ایمیل"
                                              type="email"
                                              value={val('edit_party_email')}
                                              onChange={(value) =>
                                                  set('edit_party_email', value)
                                              }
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
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    send(
                                        editingUnitId
                                            ? '/catalog/units/' + editingUnitId
                                            : '/catalog/units',
                                        {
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
                                                val('unit_factor_to_base') ||
                                                null,
                                        },
                                        editingUnitId ? 'patch' : 'post',
                                        true,
                                    );
                                }}
                                className="grid animate-in gap-3 duration-300 fade-in slide-in-from-top-1 md:grid-cols-3"
                            >
                                <Field
                                    label="عنوان واحد"
                                    value={val('unit_name')}
                                    onChange={(v) => set('unit_name', v)}
                                    required
                                />
                                <Field
                                    label="نماد یا اختصار"
                                    value={val('unit_symbol')}
                                    onChange={(v) => set('unit_symbol', v)}
                                    placeholder="مثلاً kg"
                                />
                                <SelectField
                                    label="دسته‌بندی / بُعد"
                                    value={val('unit_category', 'custom')}
                                    onChange={(v) => {
                                        set('unit_category', v);
                                        set('unit_factor_to_base', '');
                                        set('unit_ucum_code', '');
                                    }}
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
                                />
                                <Field
                                    label="ضریب نسبت به واحد پایه"
                                    value={val('unit_factor_to_base')}
                                    onChange={(v) =>
                                        set('unit_factor_to_base', v)
                                    }
                                    placeholder="مثلاً 1000؛ برای فیزیکی‌ها"
                                />
                                <Field
                                    label="کد UCUM (اختیاری)"
                                    value={val('unit_ucum_code')}
                                    onChange={(v) => set('unit_ucum_code', v)}
                                    placeholder="فقط کد معتبر و هم‌بُعد"
                                />
                                <Field
                                    label="توضیحات (اختیاری)"
                                    value={val('unit_description')}
                                    onChange={(v) => set('unit_description', v)}
                                />
                                <div className="flex items-end gap-2">
                                    <Button disabled={!canManage || processing}>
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
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    send(
                                        '/catalog/products/' +
                                            val('conversion_product_id') +
                                            '/unit-conversions',
                                        {
                                            from_unit_id: Number(
                                                val('conversion_from_unit_id'),
                                            ),
                                            purpose: val(
                                                'conversion_purpose',
                                                'purchase',
                                            ),
                                            factor: val('conversion_factor'),
                                        },
                                        'post',
                                        true,
                                    );
                                }}
                                className="grid gap-3 md:grid-cols-4"
                            >
                                <SelectField
                                    label="کالا"
                                    value={val('conversion_product_id')}
                                    onChange={(v) =>
                                        set('conversion_product_id', v)
                                    }
                                    options={optionRows(
                                        products.filter(
                                            (product) =>
                                                product.status === 'active' &&
                                                product.type === 'product',
                                        ),
                                    )}
                                    required
                                />
                                <SelectField
                                    label="واحد مبدأ"
                                    value={val('conversion_from_unit_id')}
                                    onChange={(v) =>
                                        set('conversion_from_unit_id', v)
                                    }
                                    options={unitSelectOptions(
                                        availableUnitOptions,
                                    )}
                                    required
                                />
                                <SelectField
                                    label="کاربرد"
                                    value={val(
                                        'conversion_purpose',
                                        'purchase',
                                    )}
                                    onChange={(v) =>
                                        set('conversion_purpose', v)
                                    }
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
                                />
                                <Field
                                    label="تعداد واحد پایه در هر واحد مبدأ"
                                    type="number"
                                    min={0.0001}
                                    step="any"
                                    value={val('conversion_factor')}
                                    onChange={(v) =>
                                        set('conversion_factor', v)
                                    }
                                    required
                                />
                                <Button
                                    disabled={
                                        !canManage ||
                                        processing ||
                                        !val('conversion_product_id')
                                    }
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
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    send(
                                        editingCategoryId
                                            ? '/catalog/categories/' +
                                                  editingCategoryId
                                            : '/catalog/categories',
                                        { name: val('category_name') },
                                        editingCategoryId ? 'patch' : 'post',
                                        true,
                                    );
                                }}
                                className="flex flex-wrap items-end gap-3"
                            >
                                <div className="min-w-[220px] flex-1">
                                    <Field
                                        label="نام دسته"
                                        value={val('category_name')}
                                        onChange={(v) =>
                                            set('category_name', v)
                                        }
                                        required
                                    />
                                </div>
                                <Button disabled={!canManage || processing}>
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
                            onSubmit={(event) => {
                                event.preventDefault();
                                const data = {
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
                                };
                                send(
                                    editingProductId
                                        ? '/catalog/products/' +
                                              editingProductId
                                        : '/catalog/products',
                                    data,
                                    editingProductId ? 'patch' : 'post',
                                    true,
                                );
                            }}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <Field
                                label="بارکد"
                                value={val('barcode')}
                                onChange={(v) => set('barcode', v)}
                            />
                            <Field
                                label="نام"
                                value={val('name')}
                                onChange={(v) => set('name', v)}
                                required
                            />
                            <SelectField
                                label="نوع قلم"
                                value={val('type', 'product')}
                                onChange={(v) => {
                                    set('type', v);
                                    if (v === 'service')
                                        set('track_inventory', '0');
                                }}
                                options={[
                                    { value: 'product', label: 'کالا' },
                                    { value: 'service', label: 'خدمت' },
                                ]}
                            />
                            <SelectField
                                label="واحد پایه موجودی"
                                value={val('unit_id')}
                                onChange={(v) => set('unit_id', v)}
                                options={unitSelectOptions(
                                    availableUnitOptions,
                                )}
                                required
                            />
                            <SelectField
                                label="دسته‌بندی"
                                value={val('category_id')}
                                onChange={(v) => set('category_id', v)}
                                options={optionRows(
                                    categories.filter(
                                        (category) =>
                                            category.status === 'active' ||
                                            Number(category.id) ===
                                                Number(val('category_id')),
                                    ),
                                )}
                            />
                            <SelectField
                                label="کنترل موجودی"
                                value={val('track_inventory', '1')}
                                onChange={(v) => set('track_inventory', v)}
                                options={[
                                    { value: '1', label: 'دارد' },
                                    { value: '0', label: 'ندارد' },
                                ]}
                            />
                            <label className="grid gap-1 text-sm md:col-span-2">
                                <span>توضیحات</span>
                                <textarea
                                    value={val('description')}
                                    onChange={(event) =>
                                        set('description', event.target.value)
                                    }
                                    rows={2}
                                    maxLength={5000}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                />
                            </label>
                            <label className="grid gap-1 text-sm md:col-span-3">
                                <span>ویژگی‌ها (هر خط: نام=مقدار)</span>
                                <textarea
                                    value={val('attributes_text')}
                                    onChange={(event) =>
                                        set(
                                            'attributes_text',
                                            event.target.value,
                                        )
                                    }
                                    rows={3}
                                    placeholder={'رنگ=مشکی\nاندازه=متوسط'}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                />
                            </label>
                            <div className="flex flex-wrap gap-2 md:col-span-3">
                                <Button disabled={!canManage || processing}>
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
                            onSubmit={(event) => {
                                event.preventDefault();
                                const data = {
                                    name: val('warehouse_name'),
                                    branch_id: val('warehouse_branch_id')
                                        ? Number(val('warehouse_branch_id'))
                                        : null,
                                };
                                send(
                                    editingWarehouseId
                                        ? '/inventory/warehouses/' +
                                              editingWarehouseId
                                        : '/inventory/warehouses',
                                    data,
                                    editingWarehouseId ? 'patch' : 'post',
                                    true,
                                );
                            }}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <Field
                                label="نام انبار"
                                value={val('warehouse_name')}
                                onChange={(v) => set('warehouse_name', v)}
                                required
                            />
                            <SelectField
                                label="شعبه"
                                value={val('warehouse_branch_id')}
                                onChange={(v) => set('warehouse_branch_id', v)}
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
                            />
                            <div className="flex items-end gap-2">
                                <Button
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
                            onSubmit={submitConfirmed(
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
                                'گردش موجودی ثبت شود؟ مقدار موجودی همان کالا و انبار تغییر خواهد کرد.',
                            )}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <SelectField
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
                                }}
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
                            />
                            <SelectField
                                label="انبار"
                                value={val('warehouse_id')}
                                onChange={(v) => set('warehouse_id', v)}
                                options={optionRows(inventoryWriteWarehouses)}
                                required
                                onEmptyClick={() =>
                                    openPrerequisiteGuide('warehouse')
                                }
                            />
                            <SelectField
                                label="نوع گردش"
                                value={val('direction', 'in')}
                                onChange={(v) => {
                                    set('direction', v);
                                    if (v === 'out')
                                        set('opening_valuation', '0');
                                }}
                                options={[
                                    { value: 'in', label: 'ورود' },
                                    { value: 'out', label: 'خروج' },
                                ]}
                            />
                            {val('direction', 'in') === 'in' && (
                                <SelectField
                                    label="روش ورود"
                                    value={val('opening_valuation', '0')}
                                    onChange={(v) =>
                                        set('opening_valuation', v)
                                    }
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
                                />
                            )}
                            {val('opening_valuation', '0') !== '1' && (
                                <>
                                    <SelectField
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
                                        onChange={(v) =>
                                            set('adjustment_unit_id', v)
                                        }
                                        options={unitSelectOptions(
                                            unitsForProduct(
                                                val('product_id'),
                                                'inventory',
                                            ),
                                        )}
                                        required
                                    />
                                    <Field
                                        label="مقدار"
                                        type="number"
                                        min={0.0001}
                                        step="any"
                                        value={val('quantity')}
                                        onChange={(v) => set('quantity', v)}
                                        required
                                    />
                                </>
                            )}
                            {val('direction', 'in') === 'in' && (
                                <>
                                    <Field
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
                                        onChange={(v) =>
                                            set('opening_unit_cost', v)
                                        }
                                        required={
                                            val('opening_valuation', '0') ===
                                            '1'
                                        }
                                    />
                                    <Field
                                        label="ارز بهای ورودی (سه حرف)"
                                        value={val('valuation_currency')}
                                        onChange={(v) =>
                                            set(
                                                'valuation_currency',
                                                v.toUpperCase(),
                                            )
                                        }
                                        required={
                                            val('opening_valuation', '0') ===
                                            '1'
                                        }
                                    />
                                </>
                            )}
                            <Field
                                label="دلیل تعدیل"
                                value={val('adjustment_reason')}
                                onChange={(v) => set('adjustment_reason', v)}
                                required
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
                            onSubmit={submitConfirmed(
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
                                'انتقال موجودی ثبت شود؟ خروج از انبار مبدأ و ورود به انبار مقصد در یک تراکنش انجام می‌شود.',
                            )}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <SelectField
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
                                }}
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
                            />
                            <SelectField
                                label="از انبار"
                                value={val('from_warehouse_id')}
                                onChange={(v) => {
                                    set('from_warehouse_id', v);
                                    if (v === val('to_warehouse_id'))
                                        set('to_warehouse_id', '');
                                }}
                                options={optionRows(inventoryWriteWarehouses)}
                                required
                                onEmptyClick={() =>
                                    openPrerequisiteGuide('warehouse')
                                }
                            />
                            <SelectField
                                label="به انبار"
                                value={val('to_warehouse_id')}
                                onChange={(v) => set('to_warehouse_id', v)}
                                options={transferDestinationOptions}
                                required
                                onEmptyClick={() =>
                                    openPrerequisiteGuide('transfer-warehouse')
                                }
                            />
                            <SelectField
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
                                onChange={(v) => set('transfer_unit_id', v)}
                                options={unitSelectOptions(
                                    unitsForProduct(
                                        val('transfer_product_id'),
                                        'inventory',
                                    ),
                                )}
                                required
                            />
                            <Field
                                label="مقدار"
                                type="number"
                                min={0.0001}
                                step="any"
                                value={val('transfer_quantity')}
                                onChange={(v) => set('transfer_quantity', v)}
                                required
                            />
                            <Field
                                label="دلیل انتقال"
                                value={val('transfer_reason')}
                                onChange={(v) => set('transfer_reason', v)}
                                required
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
                                onSubmit={submitConfirmedAndClear(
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
                                        })),
                                    }),
                                    'موجودی‌گیری ثبت شود؟ مقادیر شمارش‌شده جایگزین مانده فعلی می‌شوند و اختلاف‌ها ثبت خواهند شد.',
                                )}
                                className="space-y-3"
                            >
                                <div className="grid gap-3 md:grid-cols-2">
                                    <SelectField
                                        label="انبار"
                                        value={val('stocktake_warehouse_id')}
                                        onChange={(v) =>
                                            set('stocktake_warehouse_id', v)
                                        }
                                        options={optionRows(
                                            inventoryWriteWarehouses,
                                        )}
                                        required
                                        onEmptyClick={() =>
                                            openPrerequisiteGuide('warehouse')
                                        }
                                    />
                                    <Field
                                        label="علت موجودی‌گیری"
                                        value={val('stocktake_reason')}
                                        onChange={(v) =>
                                            set('stocktake_reason', v)
                                        }
                                        required
                                    />
                                </div>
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
                                    return (
                                        <div
                                            key={index}
                                            className="grid gap-2 rounded-lg border p-3 md:grid-cols-[2fr_1fr_1fr_2fr_auto]"
                                        >
                                            <SelectField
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
                                                                      }
                                                                    : item,
                                                        ),
                                                    );
                                                }}
                                                options={optionRows(choices)}
                                                required
                                                onEmptyClick={() =>
                                                    openPrerequisiteGuide(
                                                        'inventory-product',
                                                    )
                                                }
                                            />
                                            <SelectField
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
                                                label="مقدار شمارش‌شده"
                                                type="number"
                                                min={0}
                                                step="any"
                                                value={line.counted_quantity}
                                                onChange={(value) =>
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
                                                    )
                                                }
                                                required
                                            />
                                            <Field
                                                label="یادداشت"
                                                value={line.note}
                                                onChange={(value) =>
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
                                                    )
                                                }
                                            />
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    stocktakeLines.length === 1
                                                }
                                                onClick={() =>
                                                    setStocktakeLines((old) =>
                                                        old.filter(
                                                            (_, itemIndex) =>
                                                                itemIndex !==
                                                                index,
                                                        ),
                                                    )
                                                }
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
                                <div className="grid gap-3">
                                    <SelectField
                                        label="حساب دریافت"
                                        value={val('pos_account')}
                                        onChange={(v) => set('pos_account', v)}
                                        options={optionRows(
                                            accounts.filter(
                                                (account) =>
                                                    account.type === 'cash' &&
                                                    account.currency ===
                                                        props.workspace
                                                            .currency,
                                            ),
                                        )}
                                        required
                                    />
                                </div>,
                            )
                        ) : (
                            <p
                                role="status"
                                className="rounded-lg border bg-muted/40 p-3 text-sm"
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
                    {panel(
                        purchase ? 'پیش‌نویس سفارش خرید' : 'پیش‌نویس سفارش فروش',
                        'چند قلم در یک سند؛ مبالغ و واحد پول فقط با ورودی صریح کاربر ثبت می‌شوند.',
                        <form
                            onSubmit={submit(createPath, () => ({
                                party_id: val('party_id')
                                    ? Number(val('party_id'))
                                    : null,
                                warehouse_id: Number(val('warehouse_id')),
                                currency: val(
                                    'currency',
                                    props.workspace.currency,
                                ).toUpperCase(),
                                ...(section === 'pos' && selectedPosPriceList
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
                                              weight_method: line.weight_method,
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
                                                  line.weight_method === 'net'
                                                      ? line.net_weight
                                                      : null,
                                          }
                                        : {}),
                                })),
                            }))}
                            className="space-y-4"
                        >
                            <div className="grid gap-3 md:grid-cols-3">
                                <SelectField
                                    label={purchase ? 'تأمین‌کننده' : 'مشتری'}
                                    value={val('party_id')}
                                    onChange={(v) => set('party_id', v)}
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
                                />
                                <SelectField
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
                                    }}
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
                                />
                                <Field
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
                                    }}
                                    placeholder="کد مورد توافق"
                                    required
                                />
                                {section !== 'purchasing' &&
                                    val(
                                        'currency',
                                        props.workspace.currency,
                                    ).toUpperCase() !==
                                        props.workspace.currency && (
                                        <Field
                                            label={`نرخ تبدیل هر واحد به ${props.workspace.currency}`}
                                            value={val('exchange_rate')}
                                            onChange={(v) =>
                                                set('exchange_rate', v)
                                            }
                                            placeholder="مثلاً 42000"
                                            required
                                        />
                                    )}
                            </div>
                            {section === 'pos' ? (
                                <div className="space-y-2 rounded-lg border p-3">
                                    <SelectField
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
                                    />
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
                            />
                            <Button disabled={!canManage || processing}>
                                ایجاد پیش‌نویس
                            </Button>
                        </form>,
                    )}
                    {panel(
                        'اسناد',
                        'اسناد ثبت‌شده حذف یا بازنویسی نمی‌شوند؛ اصلاح از مسیر برگشت انجام می‌شود.',
                        <>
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
                                                    <details className="min-w-[18rem] rounded-lg border p-3">
                                                        <summary className="cursor-pointer text-sm font-medium">
                                                            ثبت دریافت و وزن
                                                            محموله
                                                        </summary>
                                                        <div className="mt-3 space-y-3">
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
                                                                        {weightEnabled ? (
                                                                            <div className="grid gap-2 sm:grid-cols-2">
                                                                                <SelectField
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
                                                                                    }}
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
                                                                                        label="واحد وزن"
                                                                                        value={val(
                                                                                            prefix +
                                                                                                '_unit',
                                                                                            productUnit,
                                                                                        )}
                                                                                        onChange={(
                                                                                            v,
                                                                                        ) =>
                                                                                            set(
                                                                                                prefix +
                                                                                                    '_unit',
                                                                                                v,
                                                                                            )
                                                                                        }
                                                                                        options={
                                                                                            unitOptions
                                                                                        }
                                                                                    />
                                                                                ) : null}
                                                                                {weightMethod ===
                                                                                'gross_tare' ? (
                                                                                    <>
                                                                                        <Field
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
                                                                                            ) =>
                                                                                                set(
                                                                                                    prefix +
                                                                                                        '_gross',
                                                                                                    v,
                                                                                                )
                                                                                            }
                                                                                        />
                                                                                        <Field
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
                                                                                            ) =>
                                                                                                set(
                                                                                                    prefix +
                                                                                                        '_tare',
                                                                                                    v,
                                                                                                )
                                                                                            }
                                                                                        />
                                                                                    </>
                                                                                ) : null}
                                                                                {weightMethod ===
                                                                                'net' ? (
                                                                                    <Field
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
                                                                                        ) =>
                                                                                            set(
                                                                                                prefix +
                                                                                                    '_net',
                                                                                                v,
                                                                                            )
                                                                                        }
                                                                                    />
                                                                                ) : null}
                                                                            </div>
                                                                        ) : null}
                                                                        {!weightMethod ? (
                                                                            <Field
                                                                                label="مقدار دریافت"
                                                                                type="number"
                                                                                min={
                                                                                    0.0001
                                                                                }
                                                                                step="any"
                                                                                value={val(
                                                                                    prefix +
                                                                                        '_quantity',
                                                                                    remaining,
                                                                                )}
                                                                                onChange={(
                                                                                    v,
                                                                                ) =>
                                                                                    set(
                                                                                        prefix +
                                                                                            '_quantity',
                                                                                        v,
                                                                                    )
                                                                                }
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
                                                                                    compareDecimalAmounts(
                                                                                        scalarString(
                                                                                            line.quantity ??
                                                                                                '0',
                                                                                        ),
                                                                                        '0',
                                                                                    ) ===
                                                                                        1 ||
                                                                                    Boolean(
                                                                                        line.weight_method,
                                                                                    ),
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
                                                                            'مقدار یا وزن قابل دریافت وارد نشده است.',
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
                                                    <Button
                                                        size="sm"
                                                        disabled={
                                                            !canManage ||
                                                            (section ===
                                                                'pos' &&
                                                                (!canManageFinancials ||
                                                                    !val(
                                                                        'pos_account',
                                                                    ))) ||
                                                            processing
                                                        }
                                                        onClick={() =>
                                                            section === 'pos'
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
                                                                          ...(val(
                                                                              'exchange_rate',
                                                                          )
                                                                              ? {
                                                                                    exchange_rate:
                                                                                        val(
                                                                                            'exchange_rate',
                                                                                        ),
                                                                                }
                                                                              : {}),
                                                                      },
                                                                  )
                                                                : confirmAndSend(
                                                                      'فروش نهایی شود؟ پس از ثبت، اصلاح آن از مسیر برگشت انجام خواهد شد.',
                                                                      `/sales/${row.id}/post`,
                                                                      val(
                                                                          'exchange_rate',
                                                                      )
                                                                          ? {
                                                                                exchange_rate:
                                                                                    val(
                                                                                        'exchange_rate',
                                                                                    ),
                                                                            }
                                                                          : {},
                                                                  )
                                                        }
                                                    >
                                                        نهایی‌سازی{' '}
                                                        {section === 'pos'
                                                            ? 'فروش و دریافت'
                                                            : 'فروش'}
                                                    </Button>
                                                ) : null}
                                                {purchase &&
                                                [
                                                    'received',
                                                    'partially_received',
                                                ].includes(
                                                    String(row.status),
                                                ) ? (
                                                    <div className="flex min-w-[15rem] flex-col gap-2">
                                                        <div className="grid gap-2 rounded-md border p-2">
                                                            {orderLines(
                                                                row.id,
                                                            ).map((line) => {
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
                                                                            type="number"
                                                                            min="0"
                                                                            max={
                                                                                available
                                                                            }
                                                                            step="0.0001"
                                                                            aria-label={`مقدار مرجوعی ${display(line.product_name)}`}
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
                                                                            ) =>
                                                                                set(
                                                                                    field,
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                                )
                                                                            }
                                                                        />
                                                                    </label>
                                                                );
                                                            })}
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
                                                                        value={val(
                                                                            `purchase_return_refund_amount_${row.id}`,
                                                                        )}
                                                                        onValueChange={(
                                                                            value,
                                                                        ) =>
                                                                            set(
                                                                                `purchase_return_refund_amount_${row.id}`,
                                                                                value,
                                                                            )
                                                                        }
                                                                        currency={scalarString(
                                                                            row.currency,
                                                                            props
                                                                                .workspace
                                                                                .currency,
                                                                        )}
                                                                        min="0"
                                                                        density="compact"
                                                                    />
                                                                </label>
                                                                <label className="grid gap-1 text-xs">
                                                                    حساب مالی
                                                                    <select
                                                                        aria-label={`حساب دریافت برگشت خرید ${display(row.number)}`}
                                                                        value={val(
                                                                            `purchase_return_account_${row.id}`,
                                                                        )}
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            set(
                                                                                `purchase_return_account_${row.id}`,
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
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
                                                            </div>
                                                        ) : null}
                                                        <Input
                                                            aria-label={`دلیل مرجوعی خرید ${display(row.number)}`}
                                                            value={val(
                                                                `purchase_return_reason_${row.id}`,
                                                            )}
                                                            onChange={(event) =>
                                                                set(
                                                                    `purchase_return_reason_${row.id}`,
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            placeholder="دلیل مرجوعی خرید"
                                                            maxLength={180}
                                                            aria-required="true"
                                                            aria-invalid={
                                                                !val(
                                                                    `purchase_return_reason_${row.id}`,
                                                                ).trim()
                                                            }
                                                        />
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
                                                                        'مقدار مرجوعی باید عدد معتبر و بین صفر و مقدار قابل برگشت هر قلم باشد.',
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
                                                                        'قلمی برای مرجوعی انتخاب نشده است.',
                                                                    );
                                                            }}
                                                        >
                                                            برگشت اقلام
                                                        </Button>
                                                    </div>
                                                ) : null}
                                                {!purchase &&
                                                row.status === 'posted' ? (
                                                    <div className="flex min-w-[15rem] flex-col gap-2">
                                                        <div className="grid gap-2 rounded-md border p-2">
                                                            {orderLines(
                                                                row.id,
                                                            ).map((line) => {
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
                                                                            type="number"
                                                                            min="0"
                                                                            max={
                                                                                available
                                                                            }
                                                                            step="0.0001"
                                                                            aria-label={`مقدار برگشت ${display(line.product_name)}`}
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
                                                                            ) =>
                                                                                set(
                                                                                    field,
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                                )
                                                                            }
                                                                        />
                                                                    </label>
                                                                );
                                                            })}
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
                                                                        value={val(
                                                                            `sale_return_refund_amount_${row.id}`,
                                                                        )}
                                                                        onValueChange={(
                                                                            value,
                                                                        ) =>
                                                                            set(
                                                                                `sale_return_refund_amount_${row.id}`,
                                                                                value,
                                                                            )
                                                                        }
                                                                        currency={scalarString(
                                                                            row.currency,
                                                                            props
                                                                                .workspace
                                                                                .currency,
                                                                        )}
                                                                        min="0"
                                                                        density="compact"
                                                                    />
                                                                </label>
                                                                <label className="grid gap-1 text-xs">
                                                                    حساب مالی
                                                                    <select
                                                                        aria-label={`حساب بازپرداخت فروش ${display(row.number)}`}
                                                                        value={val(
                                                                            `sale_return_account_${row.id}`,
                                                                        )}
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            set(
                                                                                `sale_return_account_${row.id}`,
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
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
                                                                </label>
                                                            </div>
                                                        ) : null}
                                                        <Input
                                                            aria-label={`دلیل مرجوعی فروش ${display(row.number)}`}
                                                            value={val(
                                                                `sale_return_reason_${row.id}`,
                                                            )}
                                                            onChange={(event) =>
                                                                set(
                                                                    `sale_return_reason_${row.id}`,
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            placeholder="دلیل مرجوعی فروش"
                                                            maxLength={180}
                                                            aria-required="true"
                                                            aria-invalid={
                                                                !val(
                                                                    `sale_return_reason_${row.id}`,
                                                                ).trim()
                                                            }
                                                        />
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
                                                                        'مقدار برگشت باید عدد معتبر و بین صفر و مقدار قابل برگشت هر قلم باشد.',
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
                                                                        'قلمی برای برگشت انتخاب نشده است.',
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
                        </>,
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
                            onSubmit={submitConfirmed(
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
                                'شیفت صندوق با موجودی آغازین واردشده باز شود؟',
                            )}
                            className="grid gap-3 md:grid-cols-4"
                        >
                            <SelectField
                                label="حساب صندوق"
                                value={val('financial_account_id')}
                                onChange={(v) => set('financial_account_id', v)}
                                options={optionRows(
                                    accounts.filter(
                                        (account) =>
                                            account.type === 'cash' &&
                                            account.currency ===
                                                props.workspace.currency,
                                    ),
                                )}
                                required
                            />
                            <SelectField
                                label="شعبه"
                                value={val('branch_id')}
                                onChange={(v) => set('branch_id', v)}
                                options={optionRows(branches)}
                            />
                            <Field
                                label="موجودی آغازین (ورودی)"
                                type="number"
                                value={val('opening_amount')}
                                onChange={(v) => set('opening_amount', v)}
                                min={0}
                                money
                                currency={props.workspace.currency}
                                required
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
                            onSubmit={submitConfirmed(
                                `/cash-register/shifts/${val('shift_id')}/movements`,
                                () => ({
                                    direction: val('direction', 'in'),
                                    amount: val('amount'),
                                    currency: props.workspace.currency,
                                    category_id: Number(val('category_id')),
                                    reason: val('reason'),
                                    idempotency_key: key(),
                                }),
                                val('direction', 'in') === 'in'
                                    ? 'دریافت وجه در این شیفت ثبت شود؟'
                                    : 'پرداخت وجه از این شیفت ثبت شود؟',
                            )}
                            className="grid gap-3 md:grid-cols-3"
                        >
                            <SelectField
                                label="شیفت باز"
                                value={val('shift_id')}
                                onChange={(v) => set('shift_id', v)}
                                options={optionRows(
                                    shifts.filter((s) => s.status === 'open'),
                                )}
                                required
                            />
                            <SelectField
                                label="نوع"
                                value={val('direction', 'in')}
                                onChange={(v) => set('direction', v)}
                                options={[
                                    { value: 'in', label: 'دریافت' },
                                    { value: 'out', label: 'پرداخت' },
                                ]}
                            />
                            <Field
                                label="مبلغ"
                                type="number"
                                value={val('amount')}
                                onChange={(v) => set('amount', v)}
                                min={0.0001}
                                money
                                currency={props.workspace.currency}
                                required
                            />
                            <Field
                                label="واحد پول"
                                value={props.workspace.currency}
                                onChange={() => undefined}
                                readOnly
                            />
                            <SelectField
                                label="دسته مالی"
                                value={val('category_id')}
                                onChange={(v) => set('category_id', v)}
                                options={optionRows(
                                    val('direction', 'in') === 'in'
                                        ? incomeCategories
                                        : expenseCategories,
                                )}
                                required
                            />
                            <Field
                                label="شرح"
                                value={val('reason')}
                                onChange={(v) => set('reason', v)}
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
                                        row.expected_closing_amount === null ||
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
                                            <div className="flex min-w-[22rem] flex-col gap-2">
                                                <MoneyInput
                                                    aria-label="موجودی پایان شیفت"
                                                    value={val(
                                                        `close_${row.id}`,
                                                    )}
                                                    onValueChange={(value) =>
                                                        set(
                                                            `close_${row.id}`,
                                                            value,
                                                        )
                                                    }
                                                    currency={
                                                        props.workspace.currency
                                                    }
                                                    min="0"
                                                    density="compact"
                                                    placeholder="موجودی پایان"
                                                />
                                                <label className="grid gap-1 text-xs text-muted-foreground">
                                                    دلیل اختلاف (در صورت مغایرت)
                                                    <Input
                                                        aria-label="دلیل اختلاف موجودی صندوق"
                                                        value={val(
                                                            `close_reason_${row.id}`,
                                                        )}
                                                        maxLength={500}
                                                        onChange={(event) =>
                                                            set(
                                                                `close_reason_${row.id}`,
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                </label>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        !canManageFinancials ||
                                                        processing ||
                                                        !val(`close_${row.id}`)
                                                    }
                                                    onClick={() =>
                                                        confirmAndSend(
                                                            'موجودی پایان با دفترکل تطبیق داده و شیفت با حفظ سابقه بسته شود؟ برای اختلاف باید علت ثبت شده باشد.',
                                                            `/cash-register/shifts/${row.id}/close`,
                                                            {
                                                                closing_amount:
                                                                    val(
                                                                        `close_${row.id}`,
                                                                    ),
                                                                discrepancy_reason:
                                                                    val(
                                                                        `close_reason_${row.id}`,
                                                                    ),
                                                            },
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
                        />,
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
                <header className="operations-page-header space-y-4">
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
