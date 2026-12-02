import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type Section = 'parties' | 'catalog' | 'inventory' | 'purchasing' | 'sales' | 'cash-register' | 'pos';
type Row = Record<string, unknown> & { id?: number | string };
type Props = {
    workspace: { id: number; name: string };
    section: Section;
    canManage: boolean;
    records: Record<string, unknown>;
    errors?: Record<string, string>;
    flash?: { success?: string };
};
type DraftLine = { product_id: string; quantity: string; unit_price: string };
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
    parties: 'طرف‌های تجاری', catalog: 'کالا و خدمات', inventory: 'انبار و موجودی',
    purchasing: 'خرید و دریافت', sales: 'فروش و برگشت فروش',
    'cash-register': 'صندوق و شیفت', pos: 'فروش سریع (POS)',
};
const key = () => globalThis.crypto?.randomUUID?.() ?? `ops-${Date.now()}-${Math.random().toString(36).slice(2)}`;
const rows = (value: unknown): Row[] => Array.isArray(value) ? value as Row[] : value && typeof value === 'object' && 'data' in value && Array.isArray((value as { data: unknown }).data) ? (value as { data: Row[] }).data : [];
const display = (value: unknown): string => {
    if (value === null || value === undefined || value === '') return '—';
    if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') return String(value);
    return JSON.stringify(value) ?? '—';
};
const optionLabel = (item: Row): string => {
    const candidate = [item.name, item.product_name, item.code, item.id]
        .find((value): value is string | number => typeof value === 'string' || typeof value === 'number');
    return candidate === undefined ? '—' : String(candidate);
};
const toOptions = (items: Row[]) => items.map((item) => ({ value: String(item.id), label: optionLabel(item) }));

function Field({ label, value, onChange, type = 'text', required = false, placeholder, min, step, readOnly = false }: { label: string; value: string; onChange: (value: string) => void; type?: string; required?: boolean; placeholder?: string; min?: number; step?: number | 'any'; readOnly?: boolean }) {
    return <label className="grid gap-1 text-sm"><span>{label}</span><Input type={type} required={required} min={min} step={step} value={value} placeholder={placeholder} readOnly={readOnly} onChange={(event) => onChange(event.target.value)} /></label>;
}
function SelectField({ label, value, onChange, options, required = false }: { label: string; value: string; onChange: (value: string) => void; options: { value: string; label: string }[]; required?: boolean }) {
    return <label className="grid gap-1 text-sm"><span>{label}</span><select required={required} value={value} onChange={(event) => onChange(event.target.value)} className="h-10 w-full rounded-md border border-input bg-background px-3 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option value="">انتخاب کنید</option>{options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</select></label>;
}
function DataTable({ data, columns, empty }: { data: Row[]; columns: { key: string; label: string; render?: (row: Row) => ReactNode }[]; empty: string }) {
    if (!data.length) return <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">{empty}</div>;

    return (
        <>
            <div className="hidden overflow-x-auto rounded-xl border md:block">
                <table className="w-full min-w-[640px] text-right text-sm">
                    <thead className="bg-muted/50">
                        <tr>
                            {columns.map((col) => (
                                <th key={col.key} scope="col" className="whitespace-nowrap px-3 py-3 font-medium text-muted-foreground">
                                    {col.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {data.map((row, i) => (
                            <tr key={String(row.id ?? i)}>
                                {columns.map((col) => (
                                    <td key={col.key} className="whitespace-nowrap px-3 py-3">
                                        {col.render ? col.render(row) : display(row[col.key])}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <div className="divide-y rounded-xl border md:hidden">
                {data.map((row, i) => (
                    <article key={String(row.id ?? i)} className="p-4">
                        <dl className="space-y-3">
                            {columns.map((col) => (
                                <div key={col.key} className="grid min-w-0 grid-cols-[6rem_minmax(0,1fr)] items-start gap-3">
                                    <dt className="text-xs leading-5 text-muted-foreground">{col.label}</dt>
                                    <dd className="min-w-0 break-words text-sm">
                                        {col.render ? col.render(row) : display(row[col.key])}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </article>
                ))}
            </div>
        </>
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
    if (!value || typeof value !== 'object' || !('links' in value) || !Array.isArray((value as { links: unknown }).links)) return null;
    return <nav aria-label="صفحه‌بندی" className="flex flex-wrap gap-2 pt-3">{((value as { links: { url: string | null; label: string; active: boolean }[] }).links).map((link, i) => link.url
        ? <a key={i} href={link.url} aria-current={link.active ? 'page' : undefined} className={`rounded-md border px-3 py-1.5 text-xs ${link.active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'}`}>{safePageLabel(link.label)}</a>
        : <span key={i} className="rounded-md border px-3 py-1.5 text-xs text-muted-foreground">{safePageLabel(link.label)}</span>)}</nav>;
}
function Lines({ value, onChange, products, priceMap = null }: { value: DraftLine[]; onChange: (next: DraftLine[]) => void; products: Row[]; priceMap?: Record<number, string> | null }) {
    const options = toOptions(products);
    const usesPriceList = priceMap !== null;
    return <div className="space-y-3">{value.map((line, index) => <div key={index} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-[2fr_1fr_1fr_auto]">
        <SelectField label={`کالا / خدمت ${index + 1}`} value={line.product_id} onChange={(v) => onChange(value.map((x, i) => i === index ? { ...x, product_id: v, unit_price: usesPriceList ? (priceMap[Number(v)] ?? '') : x.unit_price } : x))} options={options} required />
        <Field label="تعداد" type="number" min={0.0001} step="any" value={line.quantity} onChange={(v) => onChange(value.map((x, i) => i === index ? { ...x, quantity: v } : x))} required />
        <Field label={usesPriceList ? "قیمت واحد (قیمت‌نامه)" : "قیمت واحد (ورودی)"} type="number" min={0} step="any" value={line.unit_price} onChange={(v) => onChange(value.map((x, i) => i === index ? { ...x, unit_price: v } : x))} required readOnly={usesPriceList} />
        <Button type="button" size="sm" variant="outline" className="self-end" disabled={value.length === 1} onClick={() => onChange(value.filter((_, i) => i !== index))}>حذف</Button>
    </div>)}<Button type="button" size="sm" variant="outline" onClick={() => onChange([...value, { product_id: '', quantity: '1', unit_price: '' }])}>افزودن قلم</Button></div>;
}

export default function OperationsLivePage({ section }: { section: Section }) {
    const props = usePage().props as unknown as Props;
    const records = props.records ?? {};
    const workspaceId = props.workspace?.id;
    const base = `/workspaces/${workspaceId}/operations`;
    const canManage = props.canManage === true;
    const parties = rows(records.parties), products = rows(records.products), warehouses = rows(records.warehouses);
    const balances = rows(records.balances), movements = rows(records.movements), orders = rows(records.orders), orderItems = rows(records.orderItems);
    const shifts = rows(records.shifts), branches = rows(records.branches), accounts = rows(records.accounts);
    const categories = rows(records.categories), incomeCategories = rows(records.incomeCategories), expenseCategories = rows(records.expenseCategories);
    const [values, setValues] = useState<Record<string, string>>({});
    const [lineItems, setLineItems] = useState<DraftLine[]>([{ product_id: '', quantity: '1', unit_price: '' }]);
    const [storePriceLists, setStorePriceLists] = useState<StorePriceList[]>([]);
    const [storePriceListsLoaded, setStorePriceListsLoaded] = useState(false);
    const [selectedPosPriceList, setSelectedPosPriceList] = useState('');
    const [query, setQuery] = useState('');
    const [feedback, setFeedback] = useState('');
    const [feedbackType, setFeedbackType] = useState<'status' | 'alert'>('status');
    const [processing, setProcessing] = useState(false);
    const processingRef = useRef(false);
    const val = (name: string, fallback = '') => values[name] ?? fallback;
    const set = (name: string, value: string) => setValues((old) => ({ ...old, [name]: value }));
    const filteredParties = useMemo(() => parties.filter((row) => [row.name, row.code, row.phone].some((v) => display(v).toLocaleLowerCase('fa').includes(query.toLocaleLowerCase('fa')))), [parties, query]);
    const send = (
        path: string,
        data: OperationPayload,
        method: 'post' | 'patch' = 'post',
        clearDrafts = false,
    ) => {
        if (!canManage || processingRef.current) return;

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
                    setLineItems([{ product_id: '', quantity: '1', unit_price: '' }]);
                    setSelectedPosPriceList('');
                }
            },
            onError: (errors: Record<string, string>) => {
                setFeedbackType('alert');
                setFeedback(Object.values(errors).join(' · ') || 'اعتبارسنجی انجام نشد.');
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
            return;
        }

        let active = true;
        setStorePriceListsLoaded(false);
        fetch(`/workspaces/${workspaceId}/store-catalog/data`, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(async (response) => {
                const payload = await response.json() as { priceLists?: StorePriceList[]; message?: string };
                if (!response.ok) throw new Error(payload.message ?? 'قیمت‌نامه‌ها دریافت نشدند.');
                if (active) setStorePriceLists(Array.isArray(payload.priceLists) ? payload.priceLists : []);
            })
            .catch((error: unknown) => {
                if (!active) return;
                setStorePriceLists([]);
                setFeedbackType('alert');
                setFeedback(error instanceof Error ? error.message : 'دریافت قیمت‌نامه‌ها انجام نشد.');
            })
            .finally(() => {
                if (active) setStorePriceListsLoaded(true);
            });

        return () => { active = false; };
    }, [section, workspaceId]);

    const submit = (path: string, build: () => OperationPayload) => (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        send(path, build(), 'post', true);
    };
    const submitConfirmed = (
        path: string,
        build: () => OperationPayload,
        message: string,
    ) => (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!window.confirm(message)) return;
        send(path, build(), 'post');
    };
    const confirmAndSend = (
        message: string,
        path: string,
        data: OperationPayload,
        method: 'post' | 'patch' = 'post',
    ) => {
        if (!window.confirm(message)) return;
        send(path, data, method);
    };
    const panel = (title: string, description: string, children: ReactNode) => <Card><CardHeader><CardTitle>{title}</CardTitle><CardDescription>{description}</CardDescription></CardHeader><CardContent className="space-y-4">{children}</CardContent></Card>;
    const optionRows = (source: Row[]) => toOptions(source);
    const transferDestinationOptions = optionRows(warehouses.filter((warehouse) => String(warehouse.id) !== val('from_warehouse_id')));
    const orderLines = (orderId: unknown) => orderItems.filter((line) => Number(line[section === 'purchasing' ? 'purchase_order_id' : 'sale_order_id']) === Number(orderId));
    const selectedPosWarehouse = warehouses.find((warehouse) => Number(warehouse.id) === Number(val('warehouse_id')));
    const availablePosPriceLists = storePriceLists.filter((list) =>
        list.status === 'active'
        && list.currency === val('currency').toUpperCase()
        && (list.branchId === null || list.branchId === Number(selectedPosWarehouse?.branch_id ?? -1))
        && (!list.validFrom || list.validFrom <= new Date().toISOString().slice(0, 10))
        && (!list.validUntil || list.validUntil >= new Date().toISOString().slice(0, 10)),
    );
    const selectedPosPriceListRecord = availablePosPriceLists.find((list) => String(list.id) === selectedPosPriceList);
    const selectedPosPriceMap = selectedPosPriceListRecord
        ? Object.fromEntries(selectedPosPriceListRecord.items.map((item) => [item.productId, item.unitPrice]))
        : null;

    const content = (() => {
        if (section === 'parties') return <>
            {panel('ثبت طرف تجاری', 'مشتری و تأمین‌کننده در محدوده همین فضای کاری.', <form onSubmit={submit('/parties', () => ({ ...values, type: val('type', 'customer') }))} className="grid gap-3 md:grid-cols-3">
                <Field label="نام" value={val('name')} onChange={(v) => set('name', v)} required />
                <Field label="کد / شناسه" value={val('code')} onChange={(v) => set('code', v)} />
                <SelectField label="نوع" value={val('type', 'customer')} onChange={(v) => set('type', v)} options={[{ value: 'customer', label: 'مشتری' }, { value: 'supplier', label: 'تأمین‌کننده' }, { value: 'both', label: 'هر دو' }]} />
                <Field label="تلفن" value={val('phone')} onChange={(v) => set('phone', v)} />
                <Field label="ایمیل" type="email" value={val('email')} onChange={(v) => set('email', v)} />
                <Button type="submit" className="self-end" disabled={!canManage || processing}>ثبت طرف تجاری</Button>
            </form>)}
            {panel('فهرست طرف‌های تجاری', 'جست‌وجو در نتایج صفحه جاری؛ صفحه‌بندی از سرور.', <><form onSubmit={(event) => { event.preventDefault(); router.get(`${base}/${section}`, { search: query, status: val('party_status') }, { preserveState: true, preserveScroll: true, replace: true }); }} className="flex flex-wrap items-end gap-2"><div className="min-w-[220px] flex-1"><Input aria-label="جست‌وجوی طرف تجاری" value={query} onChange={(e) => setQuery(e.target.value)} placeholder="جست‌وجوی نام، کد یا تلفن..." /></div><div className="min-w-[150px]"><SelectField label="وضعیت" value={val('party_status')} onChange={(v) => set('party_status', v)} options={[{ value: 'active', label: 'فعال' }, { value: 'inactive', label: 'غیرفعال' }]} /></div><Button type="submit" variant="outline">جست‌وجو</Button></form><DataTable data={filteredParties} empty="طرف تجاری ثبت نشده است." columns={[
                { key: 'name', label: 'نام' }, { key: 'code', label: 'کد' }, { key: 'type', label: 'نوع' }, { key: 'phone', label: 'تلفن' }, { key: 'email', label: 'ایمیل' },
                { key: 'status', label: 'وضعیت', render: (row) => <div className="flex items-center gap-2"><Badge variant={row.status === 'active' ? 'default' : 'secondary'}>{display(row.status)}</Badge><Button size="sm" variant="outline" disabled={!canManage || processing} onClick={() => confirmAndSend(row.status === 'active' ? `طرف تجاری «${display(row.name)}» غیرفعال شود؟` : `طرف تجاری «${display(row.name)}» دوباره فعال شود؟`, `/parties/${row.id}/status`, { status: row.status === 'active' ? 'inactive' : 'active' }, 'patch')}>تغییر</Button></div> },
            ]} /><Pager value={records.parties} /></>)}
        </>;
        if (section === 'catalog') return <>
            {panel('دسته‌بندی', 'نام دسته در همین Workspace یکتا است.', <form onSubmit={submit('/catalog/categories', () => ({ name: val('category_name') }))} className="flex flex-wrap items-end gap-3"><div className="min-w-[220px] flex-1"><Field label="نام دسته" value={val('category_name')} onChange={(v) => set('category_name', v)} required /></div><Button disabled={!canManage || processing}>ثبت دسته</Button></form>)}
            {panel('ثبت کالا یا خدمت', 'قیمت یا ارز پیش‌فرضی اعمال نمی‌شود؛ خدمات بدون موجودی هستند.', <form onSubmit={submit('/catalog/products', () => ({ sku: val('sku'), name: val('name'), type: val('type', 'product'), unit: val('unit', 'عدد'), category_id: val('category_id') ? Number(val('category_id')) : null, track_inventory: val('track_inventory', '1') === '1' }))} className="grid gap-3 md:grid-cols-3">
                <Field label="کد کالا (SKU)" value={val('sku')} onChange={(v) => set('sku', v)} required /><Field label="نام" value={val('name')} onChange={(v) => set('name', v)} required />
                <SelectField label="نوع" value={val('type', 'product')} onChange={(v) => { set('type', v); if (v === 'service') set('track_inventory', '0'); }} options={[{ value: 'product', label: 'کالا' }, { value: 'service', label: 'خدمت' }]} />
                <Field label="واحد" value={val('unit', 'عدد')} onChange={(v) => set('unit', v)} required />
                <SelectField label="دسته‌بندی" value={val('category_id')} onChange={(v) => set('category_id', v)} options={optionRows(categories)} />
                <SelectField label="کنترل موجودی" value={val('track_inventory', '1')} onChange={(v) => set('track_inventory', v)} options={[{ value: '1', label: 'دارد' }, { value: '0', label: 'ندارد' }]} />
                <Button className="md:col-span-3" disabled={!canManage || processing}>ثبت کالا / خدمت</Button>
            </form>)}
            {panel('کاتالوگ', 'اقلام فعال و غیرفعال همین فضا.', <><form onSubmit={(event) => { event.preventDefault(); router.get(`${base}/${section}`, { search: query, status: val('product_status') }, { preserveState: true, preserveScroll: true, replace: true }); }} className="flex flex-wrap items-end gap-2"><div className="min-w-[220px] flex-1"><Input aria-label="جست‌وجوی کالا یا خدمت" value={query} onChange={(e) => setQuery(e.target.value)} placeholder="جست‌وجوی نام یا SKU..." /></div><div className="min-w-[150px]"><SelectField label="وضعیت" value={val('product_status')} onChange={(v) => set('product_status', v)} options={[{ value: 'active', label: 'فعال' }, { value: 'inactive', label: 'غیرفعال' }]} /></div><Button type="submit" variant="outline">جست‌وجو</Button></form><DataTable data={products} empty="کالا یا خدمتی ثبت نشده است." columns={[{ key: 'sku', label: 'کد' }, { key: 'name', label: 'نام' }, { key: 'type', label: 'نوع' }, { key: 'unit', label: 'واحد' }, { key: 'track_inventory', label: 'موجودی', render: (r) => r.track_inventory ? 'کنترل می‌شود' : 'بدون موجودی' }, { key: 'status', label: 'وضعیت', render: (row) => <div className="flex items-center gap-2"><Badge variant={row.status === 'active' ? 'default' : 'secondary'}>{display(row.status)}</Badge><Button size="sm" variant="outline" disabled={!canManage || processing} onClick={() => confirmAndSend(row.status === 'active' ? `قلم «${display(row.name)}» از کاتالوگ غیرفعال شود؟` : `قلم «${display(row.name)}» دوباره فعال شود؟`, `/catalog/products/${row.id}/status`, { status: row.status === 'active' ? 'inactive' : 'active' }, 'patch')}>تغییر</Button></div> }]} /><Pager value={records.products} /></>)}
        </>;
        if (section === 'inventory') return <>
            {panel('ایجاد انبار', 'انبار می‌تواند به یک شعبه فعال همین Workspace متصل شود.', <form onSubmit={submit('/inventory/warehouses', () => ({ code: val('code'), name: val('name'), branch_id: val('branch_id') ? Number(val('branch_id')) : null }))} className="grid gap-3 md:grid-cols-3">
                <Field label="کد انبار" value={val('code')} onChange={(v) => set('code', v)} required /><Field label="نام انبار" value={val('name')} onChange={(v) => set('name', v)} required />
                <SelectField label="شعبه" value={val('branch_id')} onChange={(v) => set('branch_id', v)} options={optionRows(branches)} /><Button disabled={!canManage || processing}>ثبت انبار</Button>
            </form>)}
            {panel('ثبت گردش موجودی', 'ورود و خروج با قفل ردیف موجودی و جلوگیری از موجودی منفی.', <form onSubmit={submitConfirmed('/inventory/adjustments', () => ({ product_id: Number(val('product_id')), warehouse_id: Number(val('warehouse_id')), direction: val('direction', 'in'), quantity: val('quantity'), idempotency_key: key() }), 'گردش موجودی ثبت شود؟ مقدار موجودی همان کالا و انبار تغییر خواهد کرد.')} className="grid gap-3 md:grid-cols-4">
                <SelectField label="کالا" value={val('product_id')} onChange={(v) => set('product_id', v)} options={optionRows(products.filter((p) => p.track_inventory && p.status === 'active'))} required />
                <SelectField label="انبار" value={val('warehouse_id')} onChange={(v) => set('warehouse_id', v)} options={optionRows(warehouses)} required />
                <SelectField label="نوع گردش" value={val('direction', 'in')} onChange={(v) => set('direction', v)} options={[{ value: 'in', label: 'ورود' }, { value: 'out', label: 'خروج' }]} />
                <Field label="مقدار" type="number" min={0.0001} step="any" value={val('quantity')} onChange={(v) => set('quantity', v)} required /><Button disabled={!canManage || processing}>ثبت گردش</Button>
            </form>)}
            {panel('انتقال بین انبارها', 'انتقال خروج و ورود در یک تراکنش اتمیک انجام می‌شود.', <form onSubmit={submitConfirmed('/inventory/transfers', () => ({ product_id: Number(val('transfer_product_id')), from_warehouse_id: Number(val('from_warehouse_id')), to_warehouse_id: Number(val('to_warehouse_id')), quantity: val('transfer_quantity'), idempotency_key: key() }), 'انتقال موجودی ثبت شود؟ خروج از انبار مبدأ و ورود به انبار مقصد در یک تراکنش انجام می‌شود.')} className="grid gap-3 md:grid-cols-4">
                <SelectField label="کالا" value={val('transfer_product_id')} onChange={(v) => set('transfer_product_id', v)} options={optionRows(products.filter((p) => p.track_inventory))} required />
                <SelectField label="از انبار" value={val('from_warehouse_id')} onChange={(v) => { set('from_warehouse_id', v); if (v === val('to_warehouse_id')) set('to_warehouse_id', ''); }} options={optionRows(warehouses)} required />
                <SelectField label="به انبار" value={val('to_warehouse_id')} onChange={(v) => set('to_warehouse_id', v)} options={transferDestinationOptions} required />
                <Field label="مقدار" type="number" min={0.0001} step="any" value={val('transfer_quantity')} onChange={(v) => set('transfer_quantity', v)} required /><Button disabled={!canManage || processing}>انتقال موجودی</Button>
            </form>)}
            {panel('مانده موجودی', 'موجودی به تفکیک انبار و کالا.', <><DataTable data={balances} empty="هنوز گردش موجودی ثبت نشده است." columns={[{ key: 'product_name', label: 'کالا' }, { key: 'sku', label: 'کد' }, { key: 'warehouse_name', label: 'انبار' }, { key: 'quantity', label: 'موجودی' }]} /><Pager value={records.balances} /></>)}
            {panel('تاریخچه گردش موجودی', 'تمام ورودها، خروج‌ها و انتقال‌های ثبت‌شده در این فضای کاری.', <><DataTable data={movements} empty="هنوز گردش موجودی ثبت نشده است." columns={[{ key: 'created_at', label: 'زمان' }, { key: 'product_name', label: 'کالا' }, { key: 'warehouse_name', label: 'انبار' }, { key: 'type', label: 'نوع گردش' }, { key: 'quantity', label: 'تغییر مقدار' }, { key: 'reference_type', label: 'مرجع' }]} /><Pager value={records.movements} /></>)}
        </>;
        if (section === 'purchasing' || section === 'sales' || section === 'pos') {
            const purchase = section === 'purchasing';
            const createPath = purchase ? '/purchasing' : '/sales';
            return <>
                {section === 'pos' ? panel('حساب و دسته دریافت POS', 'برای ثبت فروش از صندوق، حساب مالی و دسته درآمد را انتخاب کنید؛ مبلغ دقیقاً برابر جمع سند خواهد بود.', <div className="grid gap-3 md:grid-cols-2"><SelectField label="حساب دریافت" value={val('pos_account')} onChange={(v) => set('pos_account', v)} options={optionRows(accounts)} required /><SelectField label="دسته درآمد" value={val('pos_category')} onChange={(v) => set('pos_category', v)} options={optionRows(incomeCategories)} required /></div>) : null}
                {panel(purchase ? 'پیش‌نویس سفارش خرید' : 'پیش‌نویس سفارش فروش', 'چند قلم در یک سند؛ مبالغ و واحد پول فقط با ورودی صریح کاربر ثبت می‌شوند.', <form onSubmit={submit(createPath, () => ({ party_id: val('party_id') ? Number(val('party_id')) : null, warehouse_id: Number(val('warehouse_id')), currency: val('currency').toUpperCase(), ...(section === 'pos' && selectedPosPriceList ? { price_list_id: Number(selectedPosPriceList) } : {}), idempotency_key: key(), items: lineItems.map((line) => ({ product_id: Number(line.product_id), quantity: line.quantity, unit_price: line.unit_price })) }))} className="space-y-4">
                    <div className="grid gap-3 md:grid-cols-3"><SelectField label={purchase ? 'تأمین‌کننده' : 'مشتری'} value={val('party_id')} onChange={(v) => set('party_id', v)} options={optionRows(parties.filter((p) => p.status === 'active' && (purchase ? p.type !== 'customer' : p.type !== 'supplier')))} />
                    <SelectField label="انبار" value={val('warehouse_id')} onChange={(v) => { set('warehouse_id', v); setSelectedPosPriceList(''); }} options={optionRows(warehouses)} required />
                    <Field label="واحد پول (کد ISO)" value={val('currency')} onChange={(v) => { set('currency', v.toUpperCase()); setSelectedPosPriceList(''); }} placeholder="کد مورد توافق" required /></div>
                    {section === 'pos' ? <div className="space-y-2 rounded-lg border p-3">
                        <SelectField label="قیمت‌نامه معتبر برای این انبار و ارز" value={selectedPosPriceList} onChange={(v) => {
                            setSelectedPosPriceList(v);
                            const list = availablePosPriceLists.find((item) => String(item.id) === v);
                            const prices = list ? Object.fromEntries(list.items.map((item) => [item.productId, item.unitPrice])) : {};
                            setLineItems((current) => current.map((line) => ({ ...line, unit_price: line.product_id ? (prices[Number(line.product_id)] ?? '') : '' })));
                        }} options={availablePosPriceLists.map((list) => ({ value: String(list.id), label: list.name + ' · ' + list.currency + (list.branchId === null ? ' · کل فضای کاری' : ' · شعبه') }))} />
                        <p className="text-xs text-muted-foreground">{storePriceListsLoaded
                            ? selectedPosPriceListRecord
                                ? 'قیمت هر قلم از قیمت‌نامه انتخاب‌شده Snapshot می‌شود و در فرم قابل تغییر نیست.'
                                : 'با انتخاب انبار و ارز، فقط قیمت‌نامه‌های فعال و معتبر همان محدوده نمایش داده می‌شوند.'
                            : 'در حال دریافت قیمت‌نامه‌های مجاز...'}</p>
                    </div> : null}
                    <Lines value={lineItems} onChange={setLineItems} products={products.filter((p) => p.status === 'active')} priceMap={section === 'pos' ? selectedPosPriceMap : null} />
                    <Button disabled={!canManage || processing}>ایجاد پیش‌نویس</Button>
                </form>)}
                {panel('اسناد', 'اسناد ثبت‌شده حذف یا بازنویسی نمی‌شوند؛ اصلاح از مسیر برگشت انجام می‌شود.', <><DataTable data={orders} empty="سفارشی وجود ندارد." columns={[
                    { key: 'number', label: 'شماره سند' }, { key: 'party_name', label: 'طرف تجاری' }, { key: 'status', label: 'وضعیت' }, { key: 'total_amount', label: 'جمع سند' }, { key: 'currency', label: 'واحد پول' },
                    { key: 'actions', label: 'عملیات', render: (row) => <div className="flex flex-wrap gap-2">
                        {purchase && ['draft', 'ordered', 'partially_received'].includes(String(row.status)) ? <Button size="sm" variant="outline" disabled={!canManage || processing} onClick={() => { const lines = orderLines(row.id).map((line) => ({ order_item_id: Number(line.id), quantity: Math.max(0, Number(line.quantity) - Number(line.received_quantity ?? 0)).toFixed(4) })).filter((line) => Number(line.quantity) > 0); if (lines.length) confirmAndSend('دریافت اقلام سفارش خرید انجام شود؟ با تأیید، موجودی انبار به‌روزرسانی می‌شود.', `/purchasing/${row.id}/receipts`, { idempotency_key: key(), items: lines }); else setFeedback('قلمی برای دریافت وجود ندارد.'); }}>دریافت همه اقلام</Button> : null}
                        {!purchase && row.status === 'draft' ? <Button size="sm" disabled={!canManage || processing} onClick={() => section === 'pos' ? confirmAndSend('فروش POS و دریافت وجه به حساب انتخاب‌شده نهایی شود؟ این عملیات اثر مالی ثبت می‌کند.', `/pos/sales/${row.id}/post`, { payment_amount: String(row.total_amount), financial_account_id: Number(val('pos_account')), category_id: Number(val('pos_category')) }) : confirmAndSend('فروش نهایی شود؟ پس از ثبت، اصلاح آن از مسیر برگشت انجام خواهد شد.', `/sales/${row.id}/post`, {})}>نهایی‌سازی {section === 'pos' ? 'فروش و دریافت' : 'فروش'}</Button> : null}
                        {purchase && ['received', 'partially_received'].includes(String(row.status)) ? <div className="flex min-w-[15rem] flex-col gap-2">
                            <Input aria-label={`دلیل مرجوعی خرید ${display(row.number)}`} value={val(`purchase_return_reason_${row.id}`)} onChange={(event) => set(`purchase_return_reason_${row.id}`, event.target.value)} placeholder="دلیل مرجوعی خرید" maxLength={255} aria-required="true" aria-invalid={!val(`purchase_return_reason_${row.id}`).trim()} />
                            <Button size="sm" variant="outline" disabled={!canManage || processing || !val(`purchase_return_reason_${row.id}`).trim()} onClick={() => { const lines = orderLines(row.id).map((line) => ({ order_item_id: Number(line.id), quantity: Math.max(0, Number(line.received_quantity ?? 0) - Number(line.returned_quantity ?? 0)).toFixed(4) })).filter((line) => Number(line.quantity) > 0); if (lines.length) confirmAndSend('مرجوعی اقلام این سفارش ثبت شود؟ اثر موجودی و سوابق مالی مرتبط طبق پاسخ سرور انجام می‌شوند.', `/purchasing/${row.id}/returns`, { idempotency_key: key(), reason: val(`purchase_return_reason_${row.id}`).trim(), items: lines }); else setFeedback('قلمی برای مرجوعی وجود ندارد.'); }}>برگشت اقلام</Button>
                        </div> : null}
                        {!purchase && row.status === 'posted' ? <div className="flex min-w-[15rem] flex-col gap-2">
                            <Input aria-label={`دلیل مرجوعی فروش ${display(row.number)}`} value={val(`sale_return_reason_${row.id}`)} onChange={(event) => set(`sale_return_reason_${row.id}`, event.target.value)} placeholder="دلیل مرجوعی فروش" maxLength={255} aria-required="true" aria-invalid={!val(`sale_return_reason_${row.id}`).trim()} />
                            <Button size="sm" variant="outline" disabled={!canManage || processing || !val(`sale_return_reason_${row.id}`).trim()} onClick={() => { const lines = orderLines(row.id).map((line) => ({ order_item_id: Number(line.id), quantity: Math.max(0, Number(line.quantity) - Number(line.returned_quantity ?? 0)).toFixed(4) })).filter((line) => Number(line.quantity) > 0); if (lines.length) confirmAndSend('مرجوعی اقلام این فروش ثبت شود؟ اثر بازپرداخت و موجودی طبق پاسخ سرور انجام می‌شود.', `/sales/${row.id}/returns`, { idempotency_key: key(), reason: val(`sale_return_reason_${row.id}`).trim(), items: lines }); else setFeedback('قلمی برای مرجوعی وجود ندارد.'); }}>برگشت اقلام</Button>
                        </div> : null}
                    </div> },
                ]} /><Pager value={records.orders} /></>)}
            </>;
        }
        return <>
            {panel('شروع شیفت صندوق', 'حساب مالی و شعبه باید متعلق به همین Workspace باشند.', <form onSubmit={submitConfirmed('/cash-register/shifts', () => ({ financial_account_id: Number(val('financial_account_id')), branch_id: val('branch_id') ? Number(val('branch_id')) : null, opening_amount: val('opening_amount') }), 'شیفت صندوق با موجودی آغازین واردشده باز شود؟')} className="grid gap-3 md:grid-cols-4">
                <SelectField label="حساب صندوق" value={val('financial_account_id')} onChange={(v) => set('financial_account_id', v)} options={optionRows(accounts)} required />
                <SelectField label="شعبه" value={val('branch_id')} onChange={(v) => set('branch_id', v)} options={optionRows(branches)} />
                <Field label="موجودی آغازین (ورودی)" type="number" value={val('opening_amount')} onChange={(v) => set('opening_amount', v)} required /><Button disabled={!canManage || processing}>شروع شیفت</Button>
            </form>)}
            {panel('ثبت دریافت / پرداخت', 'اثر مالی از سرویس دفترکل موجود عبور می‌کند؛ ثبت تکراری با کلید یکتا رد می‌شود.', <form onSubmit={submitConfirmed(`/cash-register/shifts/${val('shift_id')}/movements`, () => ({ direction: val('direction', 'in'), amount: val('amount'), currency: val('currency').toUpperCase(), category_id: Number(val('category_id')), reason: val('reason'), idempotency_key: key() }), val('direction', 'in') === 'in' ? 'دریافت وجه در این شیفت ثبت شود؟' : 'پرداخت وجه از این شیفت ثبت شود؟')} className="grid gap-3 md:grid-cols-3">
                <SelectField label="شیفت باز" value={val('shift_id')} onChange={(v) => set('shift_id', v)} options={optionRows(shifts.filter((s) => s.status === 'open'))} required />
                <SelectField label="نوع" value={val('direction', 'in')} onChange={(v) => set('direction', v)} options={[{ value: 'in', label: 'دریافت' }, { value: 'out', label: 'پرداخت' }]} />
                <Field label="مبلغ" type="number" value={val('amount')} onChange={(v) => set('amount', v)} required />
                <Field label="واحد پول" value={val('currency')} onChange={(v) => set('currency', v.toUpperCase())} required />
                <SelectField label="دسته مالی" value={val('category_id')} onChange={(v) => set('category_id', v)} options={optionRows(val('direction', 'in') === 'in' ? incomeCategories : expenseCategories)} required />
                <Field label="شرح" value={val('reason')} onChange={(v) => set('reason', v)} /><Button disabled={!canManage || processing}>ثبت گردش صندوق</Button>
            </form>)}
            {panel('شیفت‌ها', 'بستن شیفت ثبت تاریخی ایجاد می‌کند و رکوردهای مالی را حذف نمی‌کند.', <DataTable data={shifts} empty="شیفتی ثبت نشده است." columns={[
                { key: 'id', label: 'شناسه' }, { key: 'financial_account_id', label: 'حساب مالی' }, { key: 'status', label: 'وضعیت' }, { key: 'opening_amount', label: 'موجودی آغازین' }, { key: 'closing_amount', label: 'موجودی پایان' },
                { key: 'actions', label: 'عملیات', render: (row) => row.status === 'open' ? <div className="flex items-center gap-2"><Input aria-label="موجودی پایان شیفت" type="number" value={val(`close_${row.id}`)} onChange={(e) => set(`close_${row.id}`, e.target.value)} placeholder="موجودی پایان" /><Button size="sm" variant="outline" disabled={!canManage || processing || !val(`close_${row.id}`)} onClick={() => confirmAndSend('شیفت صندوق بسته شود؟ شمارش نهایی و اختلاف موجودی به‌عنوان سابقه ثبت می‌شود.', `/cash-register/shifts/${row.id}/close`, { closing_amount: val(`close_${row.id}`) })}>بستن شیفت</Button></div> : '—' },
            ]} />)}
        </>;
    })();

    return <><Head title={titles[section]} /><div dir="rtl" className="mx-auto min-w-0 max-w-7xl space-y-6 pb-10">
        <header className="space-y-4"><div className="flex flex-wrap items-center justify-between gap-3"><div><h1 className="text-2xl font-bold">{titles[section]}</h1><p className="text-sm text-muted-foreground">{props.workspace?.name} · عملیات مشترک فضای کاری</p></div><Badge variant="outline">داده واقعی فضای کاری</Badge></div>
            <nav aria-label="ناوبری عملیات" className="flex gap-1 overflow-x-auto rounded-xl border p-1">{(Object.keys(titles) as Section[]).map((item) => <a key={item} href={`/workspaces/${workspaceId}/operations/${item}`} aria-current={section === item ? 'page' : undefined} className={`shrink-0 rounded-lg px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${section === item ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}>{titles[item]}</a>)}</nav></header>
        {props.flash?.success || feedback || props.errors && Object.keys(props.errors).length ? (
            <div
                role={Object.keys(props.errors ?? {}).length ? 'alert' : feedbackType}
                aria-live={Object.keys(props.errors ?? {}).length || feedbackType === 'alert' ? 'assertive' : 'polite'}
                aria-atomic="true"
                className="rounded-lg border bg-muted/50 px-4 py-3 text-sm"
            >
                {feedback || props.flash?.success || Object.values(props.errors ?? {}).join(' · ')}
            </div>
        ) : null}
        {content}
    </div></>;
}
