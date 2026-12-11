import { Head, router, useForm, usePage } from '@inertiajs/react';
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

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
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
    step,
    readOnly = false,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    type?: string;
    required?: boolean;
    placeholder?: string;
    min?: number;
    step?: number | 'any';
    readOnly?: boolean;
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
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
    required?: boolean;
    disabled?: boolean;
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
                className="operations-field-select h-11 w-full rounded-xl border border-input bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
            >
                <option value="">انتخاب کنید…</option>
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
                    <a
                        key={i}
                        href={link.url}
                        aria-current={link.active ? 'page' : undefined}
                        className={`rounded-md border px-3 py-1.5 text-xs ${link.active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'}`}
                    >
                        {safePageLabel(link.label)}
                    </a>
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
}: {
    value: DraftLine[];
    onChange: (next: DraftLine[]) => void;
    products: Row[];
    priceMap?: Record<number, string> | null;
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
                const productUnit = scalarString(selectedProduct?.unit);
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
                                            product?.unit,
                                        ),
                                    });
                                }}
                                options={options}
                                required
                            />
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
                                step="any"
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
    const productUnit = scalarString(item.product_unit).toLowerCase();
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
    const shifts = rows(records.shifts),
        branches = rows(records.branches),
        accounts = rows(records.accounts);
    const categories = rows(records.categories),
        incomeCategories = rows(records.incomeCategories),
        expenseCategories = rows(records.expenseCategories);
    const [values, setValues] = useState<Record<string, string>>({});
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
    const val = (name: string, fallback = '') => values[name] ?? fallback;
    const set = (name: string, value: string) =>
        setValues((old) => ({ ...old, [name]: value }));
    const availableUnitOptions = rows(records.units).filter(
        (unit) =>
            unit.status === 'active' ||
            Number(unit.id) === Number(val('unit_id')),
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
        const allowed = canManage || (inventoryWrite && canManageInventory);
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
    const supplierPayablesByOrder =
        records.supplierPayablesByOrder &&
        typeof records.supplierPayablesByOrder === 'object'
            ? (records.supplierPayablesByOrder as Record<string, unknown>)
            : {};
    const supplierPayablesForOrder = (orderId: unknown): Row[] =>
        rows(supplierPayablesByOrder[String(orderId)]);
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
                            <Field
                                label="کد / شناسه"
                                value={val('code')}
                                onChange={(v) => set('code', v)}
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
                                                      code: val(
                                                          'edit_party_code',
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
                                          <Field
                                              label="کد / شناسه"
                                              value={val('edit_party_code')}
                                              onChange={(value) =>
                                                  set('edit_party_code', value)
                                              }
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
                                                                edit_party_code:
                                                                    scalarString(
                                                                        row.code,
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
                        'واحدها در همین Workspace تعریف می‌شوند؛ کد پس از استفاده در کالا قابل تغییر نیست.',
                        <>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    send(
                                        editingUnitId
                                            ? '/catalog/units/' + editingUnitId
                                            : '/catalog/units',
                                        {
                                            code: val('unit_code'),
                                            name: val('unit_name'),
                                        },
                                        editingUnitId ? 'patch' : 'post',
                                        true,
                                    );
                                }}
                                className="grid gap-3 md:grid-cols-3"
                            >
                                <Field
                                    label="کد واحد"
                                    value={val('unit_code')}
                                    onChange={(v) => set('unit_code', v)}
                                    required
                                    placeholder="مثلاً pcs یا kg"
                                />
                                <Field
                                    label="نام واحد"
                                    value={val('unit_name')}
                                    onChange={(v) => set('unit_name', v)}
                                    required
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
                            <DataTable
                                data={rows(records.units)}
                                empty="واحدی ثبت نشده است."
                                columns={[
                                    { key: 'code', label: 'کد' },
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
                                                        setEditingUnitId(
                                                            Number(row.id),
                                                        );
                                                        set(
                                                            'unit_code',
                                                            display(row.code),
                                                        );
                                                        set(
                                                            'unit_name',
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
                                                            'وضعیت این واحد تغییر کند؟',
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
                                    sku: val('sku'),
                                    barcode: val('barcode') || null,
                                    name: val('name'),
                                    idempotency_key: key(),
                                    description: val('description') || null,
                                    ...(val('unit_name').trim()
                                        ? { unit: val('unit_name').trim() }
                                        : { unit_id: Number(val('unit_id')) }),
                                    attributes: parseAttributes(
                                        val('attributes_text'),
                                    ),
                                    type: val('type', 'product'),
                                    unit_id: Number(val('unit_id')),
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
                                label="کد کالا (SKU)"
                                value={val('sku')}
                                onChange={(v) => set('sku', v)}
                                required
                            />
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
                            {availableUnitOptions.length > 0 ? (
                                <SelectField
                                    label="واحد اندازه‌گیری"
                                    value={val('unit_id')}
                                    onChange={(v) => {
                                        set('unit_id', v);
                                        set('unit_name', '');
                                    }}
                                    options={optionRows(availableUnitOptions)}
                                    required={!val('unit_name').trim()}
                                />
                            ) : null}
                            <Field
                                label={
                                    availableUnitOptions.length > 0
                                        ? 'واحد جدید (اختیاری)'
                                        : 'واحد اندازه‌گیری'
                                }
                                value={val('unit_name')}
                                onChange={(v) => {
                                    set('unit_name', v);
                                    if (v.trim() !== '') set('unit_id', '');
                                }}
                                required={availableUnitOptions.length === 0}
                                placeholder="مثلاً عدد، کیلوگرم یا بسته"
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
                                                            'sku',
                                                            display(row.sku),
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
                                    code: val('warehouse_code'),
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
                                label="کد انبار"
                                value={val('warehouse_code')}
                                onChange={(v) => set('warehouse_code', v)}
                                required
                            />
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
                                                        'warehouse_code',
                                                        display(row.code),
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
                                onChange={(v) => set('product_id', v)}
                                options={optionRows(
                                    products.filter(
                                        (p) =>
                                            p.track_inventory &&
                                            p.status === 'active',
                                    ),
                                )}
                                required
                            />
                            <SelectField
                                label="انبار"
                                value={val('warehouse_id')}
                                onChange={(v) => set('warehouse_id', v)}
                                options={optionRows(inventoryWriteWarehouses)}
                                required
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
                                <Field
                                    label="مقدار"
                                    type="number"
                                    min={0.0001}
                                    step="any"
                                    value={val('quantity')}
                                    onChange={(v) => set('quantity', v)}
                                    required
                                />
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
                                        step="any"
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
                                onChange={(v) => set('transfer_product_id', v)}
                                options={optionRows(
                                    products.filter(
                                        (p) =>
                                            p.track_inventory &&
                                            p.status === 'active',
                                    ),
                                )}
                                required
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
                            />
                            <SelectField
                                label="به انبار"
                                value={val('to_warehouse_id')}
                                onChange={(v) => set('to_warehouse_id', v)}
                                options={transferDestinationOptions}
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
                                            className="grid gap-2 rounded-lg border p-3 md:grid-cols-[2fr_1fr_2fr_auto]"
                                        >
                                            <SelectField
                                                label="کالا"
                                                value={line.product_id}
                                                onChange={(value) =>
                                                    setStocktakeLines((old) =>
                                                        old.map(
                                                            (item, itemIndex) =>
                                                                itemIndex ===
                                                                index
                                                                    ? {
                                                                          ...item,
                                                                          product_id:
                                                                              value,
                                                                      }
                                                                    : item,
                                                        ),
                                                    )
                                                }
                                                options={optionRows(choices)}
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
                                        key: 'counted_quantity',
                                        label: 'شمارش واقعی',
                                    },
                                    {
                                        key: 'difference_quantity',
                                        label: 'اختلاف',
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
                                    { key: 'quantity', label: 'مقدار' },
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
                                    { key: 'quantity', label: 'تغییر مقدار' },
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
                                        options={optionRows(accounts)}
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
                                products={products.filter(
                                    (p) => p.status === 'active',
                                )}
                                priceMap={
                                    section === 'pos'
                                        ? selectedPosPriceMap
                                        : null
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
                                    { key: 'currency', label: 'واحد پول' },
                                    {
                                        key: 'actions',
                                        label: 'عملیات',
                                        render: (row) => (
                                            <div className="flex flex-wrap gap-2">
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
                                                                const available =
                                                                    remainingDecimalAmount(
                                                                        scalarString(
                                                                            line.received_quantity ??
                                                                                '0',
                                                                        ),
                                                                        scalarString(
                                                                            line.returned_quantity ??
                                                                                '0',
                                                                        ),
                                                                    ) ??
                                                                    '0.0000';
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
                                                            <div className="space-y-3 rounded-md border p-3">
                                                                <p className="text-xs leading-5 text-muted-foreground">
                                                                    مبلغ برگشت
                                                                    را میان
                                                                    اعتبار
                                                                    فاکتورهای
                                                                    باز و
                                                                    بازپرداخت
                                                                    نقدی تقسیم
                                                                    کنید. جمع هر
                                                                    دو باید
                                                                    دقیقاً با
                                                                    ارزش اقلام
                                                                    مرجوعی برابر
                                                                    باشد.
                                                                    بازپرداخت
                                                                    نقدی فقط به
                                                                    حساب
                                                                    بانکی/صندوق
                                                                    با ارز مبنای
                                                                    Workspace و
                                                                    تا سقف
                                                                    پرداخت‌های
                                                                    قبلی همان
                                                                    تأمین‌کننده
                                                                    مجاز است.
                                                                </p>
                                                                {supplierPayablesForOrder(
                                                                    row.id,
                                                                ).length > 0 ? (
                                                                    <div className="space-y-2">
                                                                        <h3 className="text-xs font-semibold">
                                                                            تخصیص
                                                                            اعتبار
                                                                            به
                                                                            فاکتورهای
                                                                            باز
                                                                        </h3>
                                                                        {supplierPayablesForOrder(
                                                                            row.id,
                                                                        ).map(
                                                                            (
                                                                                payable,
                                                                            ) => (
                                                                                <label
                                                                                    key={String(
                                                                                        payable.id,
                                                                                    )}
                                                                                    className="grid grid-cols-[minmax(0,1fr)_8rem] items-center gap-2 text-xs"
                                                                                >
                                                                                    <span className="min-w-0">
                                                                                        <span className="block font-medium">
                                                                                            فاکتور{' '}
                                                                                            {display(
                                                                                                payable.number,
                                                                                            )}
                                                                                        </span>
                                                                                        <span className="text-muted-foreground">
                                                                                            مانده:{' '}
                                                                                            {display(
                                                                                                payable.remaining,
                                                                                            )}{' '}
                                                                                            {display(
                                                                                                payable.currency,
                                                                                            )}
                                                                                        </span>
                                                                                    </span>
                                                                                    <Input
                                                                                        type="number"
                                                                                        min="0"
                                                                                        max={scalarString(
                                                                                            payable.remaining,
                                                                                            '0',
                                                                                        )}
                                                                                        step="0.0001"
                                                                                        aria-label={`اعتبار برگشت برای فاکتور ${display(payable.number)}`}
                                                                                        value={val(
                                                                                            `purchase_return_credit_${row.id}_${payable.id}`,
                                                                                        )}
                                                                                        onChange={(
                                                                                            event,
                                                                                        ) =>
                                                                                            set(
                                                                                                `purchase_return_credit_${row.id}_${payable.id}`,
                                                                                                event
                                                                                                    .target
                                                                                                    .value,
                                                                                            )
                                                                                        }
                                                                                    />
                                                                                </label>
                                                                            ),
                                                                        )}
                                                                    </div>
                                                                ) : (
                                                                    <p
                                                                        role="status"
                                                                        className="rounded-md border border-dashed p-3 text-xs text-muted-foreground"
                                                                    >
                                                                        فاکتور
                                                                        بدهکارِ
                                                                        قابل
                                                                        تخصیص
                                                                        برای این
                                                                        سفارش
                                                                        پیدا
                                                                        نشد؛ در
                                                                        صورت
                                                                        وجود
                                                                        پرداخت
                                                                        قبلی،
                                                                        می‌توانید
                                                                        بازپرداخت
                                                                        نقدی را
                                                                        ثبت
                                                                        کنید.
                                                                    </p>
                                                                )}
                                                                <div className="grid gap-2 border-t pt-3 sm:grid-cols-2">
                                                                    <label className="grid gap-1 text-xs">
                                                                        مبلغ
                                                                        بازپرداخت
                                                                        نقدی
                                                                        <Input
                                                                            type="number"
                                                                            min="0"
                                                                            step="0.0001"
                                                                            aria-label={`مبلغ بازپرداخت نقدی برگشت خرید ${display(row.number)}`}
                                                                            value={val(
                                                                                `purchase_return_refund_amount_${row.id}`,
                                                                            )}
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                set(
                                                                                    `purchase_return_refund_amount_${row.id}`,
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                                )
                                                                            }
                                                                        />
                                                                    </label>
                                                                    <label className="grid gap-1 text-xs">
                                                                        حساب
                                                                        بانکی یا
                                                                        صندوق
                                                                        <select
                                                                            aria-label={`حساب بازپرداخت نقدی برگشت خرید ${display(row.number)}`}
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
                                                                                        String(
                                                                                            account.currency,
                                                                                        ).toUpperCase() ===
                                                                                            String(
                                                                                                props
                                                                                                    .workspace
                                                                                                    .currency,
                                                                                            ).toUpperCase() &&
                                                                                        [
                                                                                            'bank',
                                                                                            'cash',
                                                                                        ].includes(
                                                                                            String(
                                                                                                account.type,
                                                                                            ),
                                                                                        ),
                                                                                )
                                                                                .map(
                                                                                    (
                                                                                        account,
                                                                                    ) => (
                                                                                        <option
                                                                                            key={String(
                                                                                                account.id,
                                                                                            )}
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
                                                                                        line.received_quantity ??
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
                                                                                quantity:
                                                                                    line.quantity,
                                                                            }),
                                                                        );
                                                                const supplierCreditAllocations =
                                                                    supplierPayablesForOrder(
                                                                        row.id,
                                                                    )
                                                                        .map(
                                                                            (
                                                                                payable,
                                                                            ) => ({
                                                                                payable_id:
                                                                                    Number(
                                                                                        payable.id,
                                                                                    ),
                                                                                amount: val(
                                                                                    `purchase_return_credit_${row.id}_${payable.id}`,
                                                                                ).trim(),
                                                                            }),
                                                                        )
                                                                        .filter(
                                                                            (
                                                                                allocation,
                                                                            ) =>
                                                                                allocation.amount !==
                                                                                '',
                                                                        );
                                                                const cashRefundAmount =
                                                                    val(
                                                                        `purchase_return_refund_amount_${row.id}`,
                                                                    ).trim();
                                                                const cashAccountId =
                                                                    val(
                                                                        `purchase_return_account_${row.id}`,
                                                                    );

                                                                if (
                                                                    supplierPayablesForOrder(
                                                                        row.id,
                                                                    ).length >
                                                                        0 &&
                                                                    supplierCreditAllocations.length ===
                                                                        0 &&
                                                                    !cashRefundAmount
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        'برای سفارش دارای بدهی باز، اعتبار فاکتور یا بازپرداخت نقدی مجاز را مشخص کنید.',
                                                                    );
                                                                    return;
                                                                }
                                                                if (
                                                                    supplierCreditAllocations.some(
                                                                        (
                                                                            allocation,
                                                                        ) =>
                                                                            compareDecimalAmounts(
                                                                                allocation.amount,
                                                                                '0',
                                                                            ) !==
                                                                            1,
                                                                    )
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        'مبلغ هر اعتبار باید عددی معتبر و بزرگ‌تر از صفر باشد.',
                                                                    );
                                                                    return;
                                                                }
                                                                if (
                                                                    (cashRefundAmount !==
                                                                        '' &&
                                                                        (compareDecimalAmounts(
                                                                            cashRefundAmount,
                                                                            '0',
                                                                        ) !==
                                                                            1 ||
                                                                            !cashAccountId)) ||
                                                                    (cashRefundAmount ===
                                                                        '' &&
                                                                        cashAccountId !==
                                                                            '')
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        'برای بازپرداخت نقدی، مبلغ مثبت و حساب بانکی یا صندوق معتبر را هم‌زمان وارد کنید.',
                                                                    );
                                                                    return;
                                                                }
                                                                if (
                                                                    lines.length
                                                                )
                                                                    confirmAndSend(
                                                                        supplierCreditAllocations.length >
                                                                            0 &&
                                                                            cashRefundAmount !==
                                                                                ''
                                                                            ? 'مرجوعی اقلام با ترکیب اعتبار فاکتورها و بازپرداخت نقدی ثبت شود؟ جمع دو مبلغ باید برابر ارزش اقلام برگشتی باشد.'
                                                                            : supplierCreditAllocations.length >
                                                                                0
                                                                              ? 'مرجوعی اقلام و اعتبار تخصیص‌یافته به فاکتورهای تأمین‌کننده ثبت شود؟'
                                                                              : cashRefundAmount !==
                                                                                  ''
                                                                                ? 'مرجوعی اقلام و بازپرداخت نقدی ثبت شود؟ مبلغ نقدی از پرداخت قبلی تأمین‌کننده کسر خواهد شد.'
                                                                                : 'فقط برگشت فیزیکی اقلام ثبت شود؟ هیچ تغییری در مانده مالی تأمین‌کننده ایجاد نمی‌شود.',
                                                                        `/purchasing/${row.id}/returns`,
                                                                        {
                                                                            idempotency_key:
                                                                                key(),
                                                                            reason: val(
                                                                                `purchase_return_reason_${row.id}`,
                                                                            ).trim(),
                                                                            items: lines,
                                                                            ...(supplierCreditAllocations.length >
                                                                            0
                                                                                ? {
                                                                                      supplier_credit_allocations:
                                                                                          supplierCreditAllocations,
                                                                                  }
                                                                                : {}),
                                                                            ...(cashRefundAmount !==
                                                                            ''
                                                                                ? {
                                                                                      refund_amount:
                                                                                          cashRefundAmount,
                                                                                      financial_account_id:
                                                                                          Number(
                                                                                              cashAccountId,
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
                                                                            supplierPayablesForOrder(
                                                                                row.id,
                                                                            ).forEach(
                                                                                (
                                                                                    payable,
                                                                                ) =>
                                                                                    set(
                                                                                        `purchase_return_credit_${row.id}_${payable.id}`,
                                                                                        '',
                                                                                    ),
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
                                                                    بازپرداخت
                                                                    مالی اختیاری
                                                                    است؛ مبلغ
                                                                    باید برابر
                                                                    ارزش اقلام
                                                                    برگشتی باشد.
                                                                    بدون مبلغ،
                                                                    فقط برگشت
                                                                    کالا ثبت
                                                                    می‌شود.
                                                                </p>
                                                                <label className="grid gap-1 text-xs">
                                                                    مبلغ
                                                                    بازپرداخت به
                                                                    مشتری
                                                                    <Input
                                                                        type="number"
                                                                        min="0"
                                                                        step="0.0001"
                                                                        value={val(
                                                                            `sale_return_refund_amount_${row.id}`,
                                                                        )}
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            set(
                                                                                `sale_return_refund_amount_${row.id}`,
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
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
                                                                <label className="grid gap-1 text-xs">
                                                                    دسته هزینه
                                                                    <select
                                                                        aria-label={`دسته هزینه برگشت فروش ${display(row.number)}`}
                                                                        value={val(
                                                                            `sale_return_category_${row.id}`,
                                                                        )}
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            set(
                                                                                `sale_return_category_${row.id}`,
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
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
                                                                const categoryId =
                                                                    val(
                                                                        `sale_return_category_${row.id}`,
                                                                    );
                                                                if (
                                                                    refundAmount &&
                                                                    (compareDecimalAmounts(
                                                                        refundAmount,
                                                                        '0',
                                                                    ) !== 1 ||
                                                                        !financialAccountId ||
                                                                        !categoryId)
                                                                ) {
                                                                    setFeedbackType(
                                                                        'alert',
                                                                    );
                                                                    setFeedback(
                                                                        'برای ثبت بازپرداخت مالی، مبلغ مثبت، حساب و دسته هزینه را کامل کنید.',
                                                                    );
                                                                    return;
                                                                }
                                                                if (
                                                                    lines.length
                                                                )
                                                                    confirmAndSend(
                                                                        'مرجوعی اقلام این فروش ثبت شود؟ در صورت واردکردن مبلغ و داشتن مجوز، بازپرداخت مالی نیز ثبت می‌شود؛ در غیر این صورت فقط برگشت کالا ثبت خواهد شد.',
                                                                        `/sales/${row.id}/returns`,
                                                                        {
                                                                            idempotency_key:
                                                                                key(),
                                                                            reason: val(
                                                                                `sale_return_reason_${row.id}`,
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
                                                                                      category_id:
                                                                                          Number(
                                                                                              categoryId,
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
                                                                            set(
                                                                                `sale_return_category_${row.id}`,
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
                        'حساب مالی و شعبه باید متعلق به همین Workspace باشند.',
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
                                options={optionRows(accounts)}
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
                                step={0.0001}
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
                                    currency: val('currency').toUpperCase(),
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
                                step={0.0001}
                                required
                            />
                            <Field
                                label="واحد پول"
                                value={val('currency')}
                                onChange={(v) =>
                                    set('currency', v.toUpperCase())
                                }
                                required
                            />
                            <SelectField
                                label="دسته مالی"
                                value={val('category_id')}
                                onChange={(v) => set('category_id', v)}
                                options={
                                    val('direction', 'in') === 'in'
                                        ? incomeCategories.map((category) => ({
                                              value: String(category.id),
                                              label: optionLabel(category),
                                          }))
                                        : expenseCategories.map((category) => ({
                                              value: String(category.id),
                                              label: optionLabel(category),
                                          }))
                                }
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
                        'بستن شیفت ثبت تاریخی ایجاد می‌کند و رکوردهای مالی را حذف نمی‌کند.',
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
                                    key: 'opening_amount',
                                    label: 'موجودی آغازین',
                                },
                                {
                                    key: 'closing_amount',
                                    label: 'موجودی پایان',
                                },
                                {
                                    key: 'actions',
                                    label: 'عملیات',
                                    render: (row) =>
                                        row.status === 'open' ? (
                                            <div className="flex items-center gap-2">
                                                <Input
                                                    aria-label="موجودی پایان شیفت"
                                                    type="number"
                                                    min="0"
                                                    step="0.0001"
                                                    value={val(
                                                        `close_${row.id}`,
                                                    )}
                                                    onChange={(e) =>
                                                        set(
                                                            `close_${row.id}`,
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="موجودی پایان"
                                                />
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
                                                            'شیفت صندوق بسته شود؟ شمارش نهایی و اختلاف موجودی به‌عنوان سابقه ثبت می‌شود.',
                                                            `/cash-register/shifts/${row.id}/close`,
                                                            {
                                                                closing_amount:
                                                                    val(
                                                                        `close_${row.id}`,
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
                            <Badge variant="outline">اطلاعات فضای کاری</Badge>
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
                            <a
                                key={item}
                                href={`/workspaces/${workspaceId}/operations/${item}`}
                                aria-current={
                                    section === item ? 'page' : undefined
                                }
                                className={`operations-section-link shrink-0 rounded-xl px-3 py-2.5 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${section === item ? 'is-active bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}
                            >
                                {sectionMeta[item].shortLabel}
                            </a>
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
            </div>
        </>
    );
}
