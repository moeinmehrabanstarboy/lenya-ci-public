import { Head, Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { ArrowRight, Layers3, PackageCheck, Plus, RefreshCw, Warehouse } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type Product = {
    id: number; parent_product_id: number | null; sku: string; barcode: string | null;
    name: string; type: string; unit: string; attributes: string | Record<string, unknown> | null;
    track_inventory: boolean; status: string; revision: number;
};
type Branch = { id: number; name: string };
type Balance = {
    id: number; productId: number; branchId: number | null; productName: string;
    sku: string; barcode: string | null; warehouseName: string;
    quantity: string; reservedQuantity: string; availableQuantity: string;
};
type PriceItem = { productId: number; unitPrice: string };
type PriceList = {
    id: number; branchId: number | null; code: string; name: string; currency: string;
    validFrom: string | null; validUntil: string | null; status: string; items: PriceItem[];
};
type Reservation = {
    id: number; productId: number; productName: string; sku: string; quantity: string;
    status: string; createdAt: string; releasedAt: string | null; consumedAt: string | null;
};
type SaleOrder = {
    id: number; number: string; status: string; totalAmount: string; currency: string;
    warehouseName: string; branchId: number | null; customerName: string | null;
    canManageStock: boolean; reservations: Reservation[];
};
type Props = {
    workspace: { id: number; name: string };
    canManageCatalog: boolean;
    branches: Branch[];
    products: Product[];
    balances: Balance[];
    priceLists: PriceList[];
    salesOrders: SaleOrder[];
    errors?: Record<string, string>;
};

const makeKey = () => globalThis.crypto?.randomUUID?.() ?? ('store-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2));
const labels: Record<string, string> = { active: 'فعال', inactive: 'غیرفعال', draft: 'پیش‌نویس', posted: 'نهایی‌شده', reserved: 'رزروشده', released: 'آزادشده', consumed: 'مصرف‌شده' };
const money = (amount: string, currency: string) => amount + ' ' + currency;

function attributesText(value: Product['attributes']): string {
    if (!value) return '—';
    try {
        const parsed = typeof value === 'string' ? JSON.parse(value) : value;
        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return '—';
        const entries = Object.entries(parsed as Record<string, unknown>);
        return entries.length ? entries.map(([key, item]) => key + ': ' + String(item)).join(' · ') : '—';
    } catch {
        return typeof value === 'string' ? value : '—';
    }
}

export default function StoreCatalogExtensions() {
    const props = usePage().props as unknown as Props;
    const base = '/workspaces/' + props.workspace.id + '/store-catalog';
    const [query, setQuery] = useState('');
    const [parentId, setParentId] = useState('');
    const [variantName, setVariantName] = useState('');
    const [variantSku, setVariantSku] = useState('');
    const [barcode, setBarcode] = useState('');
    const [attributes, setAttributes] = useState('');
    const [listCode, setListCode] = useState('');
    const [listName, setListName] = useState('');
    const [currency, setCurrency] = useState('');
    const [listBranch, setListBranch] = useState('');
    const [validFrom, setValidFrom] = useState('');
    const [validUntil, setValidUntil] = useState('');
    const [itemProducts, setItemProducts] = useState<Record<number, string>>({});
    const [itemPrices, setItemPrices] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState('');
    const errors = Object.values(props.errors ?? {}).filter(Boolean);
    const roots = props.products.filter((item) => item.parent_product_id === null);
    const variants = props.products.filter((item) => item.parent_product_id !== null);
    const productNames = useMemo(() => new Map(props.products.map((item) => [item.id, item.name])), [props.products]);
    const visibleVariants = useMemo(() => variants.filter((item) => {
        const text = [item.name, item.sku, item.barcode ?? '', productNames.get(item.parent_product_id ?? 0) ?? '', attributesText(item.attributes)]
            .join(' ').toLocaleLowerCase();
        return !query.trim() || text.includes(query.trim().toLocaleLowerCase());
    }), [variants, productNames, query]);
    const balances = props.balances.filter((item) => Number(item.quantity) !== 0 || Number(item.reservedQuantity) !== 0);

    function post(path: string, data: Record<string, unknown>, success: string, reset?: () => void) {
        if (busy) return;
        setBusy(true);
        router.post(base + path, data, {
            preserveScroll: true,
            onSuccess: () => { setNotice(success); reset?.(); },
            onError: () => setNotice('عملیات انجام نشد؛ دسترسی، وضعیت داده و خطاهای اعتبارسنجی را بررسی کنید.'),
            onFinish: () => setBusy(false),
        });
    }

    function createVariant(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const values: Record<string, string> = {};
        for (const raw of attributes.split(/[,،\n]/)) {
            const entry = raw.trim();
            if (!entry) continue;
            const pivot = entry.indexOf('=');
            if (pivot < 1 || pivot === entry.length - 1) {
                setNotice('ویژگی‌ها را به شکل «نام=مقدار» وارد کنید.');
                return;
            }
            const key = entry.slice(0, pivot).trim();
            const value = entry.slice(pivot + 1).trim();
            if (!key || !value || key.length > 60 || value.length > 100) {
                setNotice('نام یا مقدار یکی از ویژگی‌ها معتبر نیست.');
                return;
            }
            values[key] = value;
        }
        if (Object.keys(values).length > 20) {
            setNotice('حداکثر ۲۰ ویژگی برای هر تنوع قابل ثبت است.');
            return;
        }
        post('/products/' + parentId + '/variants', {
            name: variantName,
            sku: variantSku,
            barcode: barcode || null,
            attributes: values,
            idempotency_key: makeKey(),
        }, 'تنوع کالا ثبت شد.', () => {
            setParentId(''); setVariantName(''); setVariantSku(''); setBarcode(''); setAttributes('');
        });
    }

    function changeVariantStatus(product: Product) {
        const status = product.status === 'active' ? 'inactive' : 'active';
        if (!window.confirm('وضعیت «' + product.name + '» به «' + labels[status] + '» تغییر کند؟')) return;
        setBusy(true);
        router.patch(base + '/variants/' + product.id + '/status', {
            expected_revision: product.revision,
            status,
        }, {
            preserveScroll: true,
            onSuccess: () => setNotice('وضعیت تنوع کالا تغییر کرد.'),
            onError: () => setNotice('تغییر وضعیت رد شد؛ ممکن است نسخه کالا تغییر کرده باشد.'),
            onFinish: () => setBusy(false),
        });
    }

    function createPriceList(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!/^[A-Za-z]{3}$/.test(currency.trim())) {
            setNotice('کد سه‌حرفی ارز قیمت‌نامه را وارد کنید.');
            return;
        }
        if (!props.canManageCatalog && !listBranch) {
            setNotice('مدیر شعبه باید قیمت‌نامه را برای یکی از شعب مجاز خود ایجاد کند.');
            return;
        }
        post('/price-lists', {
            code: listCode,
            name: listName,
            currency: currency.toUpperCase(),
            branch_id: listBranch ? Number(listBranch) : null,
            valid_from: validFrom || null,
            valid_until: validUntil || null,
            idempotency_key: makeKey(),
        }, 'قیمت‌نامه ثبت شد.', () => {
            setListCode(''); setListName(''); setCurrency(''); setListBranch(''); setValidFrom(''); setValidUntil('');
        });
    }

    function savePrice(list: PriceList) {
        const productId = Number(itemProducts[list.id] ?? 0);
        const unitPrice = itemPrices[list.id] ?? '';
        if (!productId || !unitPrice) {
            setNotice('کالا و قیمت واحد را انتخاب کنید.');
            return;
        }
        setBusy(true);
        router.put(base + '/price-lists/' + list.id + '/products/' + productId, {
            unit_price: unitPrice,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setNotice('قیمت کالا در قیمت‌نامه ذخیره شد.');
                setItemPrices((old) => ({ ...old, [list.id]: '' }));
            },
            onError: () => setNotice('قیمت ذخیره نشد؛ مقدار، وضعیت قیمت‌نامه و دسترسی را بررسی کنید.'),
            onFinish: () => setBusy(false),
        });
    }

    function reserve(order: SaleOrder) {
        if (!order.canManageStock || busy || !window.confirm('موجودی آزاد انبار «' + order.warehouseName + '» برای سفارش ' + order.number + ' رزرو شود؟')) return;
        post('/sales/' + order.id + '/stock-reservations', { idempotency_key: makeKey() }, 'موجودی سفارش رزرو شد.');
    }

    function release(order: SaleOrder) {
        if (!order.canManageStock || busy || !window.confirm('رزرو فعال موجودی سفارش ' + order.number + ' آزاد شود؟')) return;
        post('/sales/' + order.id + '/stock-reservations/release', { idempotency_key: makeKey() }, 'رزرو موجودی آزاد شد.');
    }

    return (
        <>
            <Head title={'تنوع، قیمت‌نامه و رزرو موجودی | ' + props.workspace.name + ' | لنیا'} />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <Link href={'/workspaces/' + props.workspace.id + '/store'} className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"><ArrowRight className="size-4" /> بازگشت به عملیات فروشگاه</Link>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold tracking-tight">کاتالوگ پیشرفته و موجودی رزروشده</h1><Badge variant="outline">داده واقعی Backend</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">{props.workspace.name} · تنوع، SKU، بارکد، قیمت‌نامه و نگهداشت موجودی</p>
                    </div>
                    <Button type="button" variant="outline" onClick={() => router.reload({ preserveScroll: true })}><RefreshCw className="size-4" /> تازه‌سازی</Button>
                </header>

                {notice && <p role="status" aria-live="polite" className="rounded-lg border bg-muted/40 p-3 text-sm">{notice}</p>}
                {errors.length > 0 && <div role="alert" className="rounded-lg border border-destructive/40 p-3 text-sm text-destructive">{errors.map((error, index) => <p key={index}>{error}</p>)}</div>}

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">کالاهای پایه</p><p className="mt-1 text-2xl font-bold">{roots.length.toLocaleString('fa-IR')}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">تنوع‌های ثبت‌شده</p><p className="mt-1 text-2xl font-bold">{variants.length.toLocaleString('fa-IR')}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">قیمت‌نامه‌ها</p><p className="mt-1 text-2xl font-bold">{props.priceLists.length.toLocaleString('fa-IR')}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">سفارش‌های فروش</p><p className="mt-1 text-2xl font-bold">{props.salesOrders.length.toLocaleString('fa-IR')}</p></CardContent></Card>
                </div>

                <div className="rounded-xl border border-dashed p-4 text-sm leading-6 text-muted-foreground">
                    موجودی آزاد برابر موجودی کل منهای مقدار رزروشده است. بارکد در این قرارداد ذخیره و برای جست‌وجو استفاده می‌شود، اما چون سیاست یکتایی آن هنوز تعیین نشده، به‌عنوان قید یکتا اعمال نمی‌شود.
                </div>

                <section className="grid gap-4 xl:grid-cols-2">
                    <Card>
                        <CardHeader><CardTitle><Layers3 className="ml-2 inline size-5" />ایجاد تنوع کالا</CardTitle><CardDescription>تنوع به کالای پایه متصل می‌شود و SKU مستقل دارد.</CardDescription></CardHeader>
                        <CardContent>
                            <form onSubmit={createVariant} className="grid gap-3 sm:grid-cols-2">
                                <label className="grid gap-1 text-sm sm:col-span-2">کالای پایه<select required value={parentId} onChange={(event) => setParentId(event.target.value)} className="h-10 rounded-md border bg-background px-3"><option value="">انتخاب کالای پایه فعال</option>{roots.filter((product) => product.status === 'active').map((product) => <option key={product.id} value={product.id}>{product.name} · {product.sku}</option>)}</select></label>
                                <label className="grid gap-1 text-sm">نام تنوع<input required maxLength={120} value={variantName} onChange={(event) => setVariantName(event.target.value)} className="h-10 rounded-md border bg-background px-3" /></label>
                                <label className="grid gap-1 text-sm">SKU مستقل<input required maxLength={100} dir="ltr" value={variantSku} onChange={(event) => setVariantSku(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-left" /></label>
                                <label className="grid gap-1 text-sm sm:col-span-2">بارکد (اختیاری)<input maxLength={100} dir="ltr" value={barcode} onChange={(event) => setBarcode(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-left" /></label>
                                <label className="grid gap-1 text-sm sm:col-span-2">ویژگی‌ها<input maxLength={1800} value={attributes} onChange={(event) => setAttributes(event.target.value)} placeholder="رنگ=مشکی، اندازه=M، جنس=پنبه" className="h-10 rounded-md border bg-background px-3" /><span className="text-xs text-muted-foreground">ویژگی‌ها را با ویرگول جدا کنید و به شکل نام=مقدار بنویسید؛ حداکثر ۲۰ مورد.</span></label>
                                <Button type="submit" disabled={busy || !props.canManageCatalog || roots.length === 0} className="sm:col-span-2"><Plus className="size-4" /> ثبت تنوع</Button>
                                {!props.canManageCatalog && <p className="text-xs text-muted-foreground sm:col-span-2">تغییر کاتالوگ سراسری فقط برای نقش دارای مجوز مدیریت عملیات فعال است.</p>}
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle>ایجاد قیمت‌نامه</CardTitle><CardDescription>قیمت‌ها با ارز مشخص ثبت می‌شوند؛ قیمت هنگام ایجاد سفارش در سرور اعمال و Snapshot می‌شود.</CardDescription></CardHeader>
                        <CardContent>
                            <form onSubmit={createPriceList} className="grid gap-3 sm:grid-cols-2">
                                <label className="grid gap-1 text-sm">کد قیمت‌نامه<input required minLength={2} maxLength={64} pattern="[A-Za-z0-9._-]+" dir="ltr" value={listCode} onChange={(event) => setListCode(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-left" /></label>
                                <label className="grid gap-1 text-sm">نام قیمت‌نامه<input required maxLength={150} value={listName} onChange={(event) => setListName(event.target.value)} className="h-10 rounded-md border bg-background px-3" /></label>
                                <label className="grid gap-1 text-sm">ارز (کد ISO)<input required minLength={3} maxLength={3} pattern="[A-Za-z]{3}" dir="ltr" value={currency} onChange={(event) => setCurrency(event.target.value.toUpperCase())} placeholder="مثلاً EUR" className="h-10 rounded-md border bg-background px-3 text-left" /></label>
                                <label className="grid gap-1 text-sm">محدوده شعبه<select value={listBranch} onChange={(event) => setListBranch(event.target.value)} className="h-10 rounded-md border bg-background px-3"><option value="">کل Workspace</option>{props.branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</select></label>
                                <label className="grid gap-1 text-sm">شروع اعتبار<input type="date" value={validFrom} onChange={(event) => setValidFrom(event.target.value)} className="h-10 rounded-md border bg-background px-3" /></label>
                                <label className="grid gap-1 text-sm">پایان اعتبار<input type="date" min={validFrom || undefined} value={validUntil} onChange={(event) => setValidUntil(event.target.value)} className="h-10 rounded-md border bg-background px-3" /></label>
                                <Button type="submit" disabled={busy || (!props.canManageCatalog && props.branches.length === 0)} className="sm:col-span-2"><Plus className="size-4" /> ایجاد قیمت‌نامه</Button>
                                {!props.canManageCatalog && <p className="text-xs text-muted-foreground sm:col-span-2">قیمت‌نامه باید به یکی از شعب مجاز شما متصل شود.</p>}
                            </form>
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader><CardTitle>تنوع‌های ثبت‌شده</CardTitle><CardDescription>فهرست از کاتالوگ Workspace و موجودی از انبارهای مجاز خوانده می‌شود.</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        <input aria-label="جست‌وجوی تنوع" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="جست‌وجوی کالا، SKU، بارکد یا ویژگی" className="h-10 w-full rounded-md border bg-background px-3 text-sm" />
                        {visibleVariants.length === 0 ? <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">تنوعی برای نمایش وجود ندارد.</p> : <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[850px] text-sm"><thead className="bg-muted/50 text-right text-muted-foreground"><tr>{['کالا و پایه','SKU','بارکد','ویژگی‌ها','موجودی کل / رزرو','وضعیت','عملیات'].map((label) => <th key={label} className="px-3 py-3 font-medium">{label}</th>)}</tr></thead><tbody className="divide-y">{visibleVariants.map((variant) => {
                            const rows = balances.filter((balance) => balance.productId === variant.id);
                            const total = rows.reduce((sum, item) => sum + Number(item.quantity), 0);
                            const reserved = rows.reduce((sum, item) => sum + Number(item.reservedQuantity), 0);
                            return <tr key={variant.id}>
                                <td className="px-3 py-3"><p className="font-medium">{variant.name}</p><p className="text-xs text-muted-foreground">{productNames.get(variant.parent_product_id ?? 0) ?? 'کالای پایه'}</p></td>
                                <td dir="ltr" className="px-3 py-3 text-right">{variant.sku}</td>
                                <td dir="ltr" className="px-3 py-3 text-right">{variant.barcode ?? '—'}</td>
                                <td className="px-3 py-3">{attributesText(variant.attributes)}</td>
                                <td className="px-3 py-3 tabular-nums">{total.toLocaleString('fa-IR')} {variant.unit}<p className="text-xs text-muted-foreground">رزروشده: {reserved.toLocaleString('fa-IR')}</p></td>
                                <td className="px-3 py-3"><Badge variant={variant.status === 'active' ? 'secondary' : 'outline'}>{labels[variant.status] ?? variant.status}</Badge></td>
                                <td className="px-3 py-3"><Button size="sm" variant="outline" disabled={busy || !props.canManageCatalog} onClick={() => changeVariantStatus(variant)}>{variant.status === 'active' ? 'غیرفعال‌سازی' : 'فعال‌سازی'}</Button></td>
                            </tr>;
                        })}</tbody></table></div>}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle>قیمت‌نامه‌ها و قیمت کالا</CardTitle><CardDescription>قیمت هر محصول در هر قیمت‌نامه مستقل ذخیره می‌شود؛ سفارش فقط از قیمت‌نامه معتبر همان شعبه و ارز استفاده می‌کند.</CardDescription></CardHeader>
                    <CardContent className="space-y-4">
                        {props.priceLists.length === 0 ? <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">قیمت‌نامه‌ای ثبت نشده است.</p> : props.priceLists.map((list) => {
                            const canEdit = props.canManageCatalog || (list.branchId !== null && props.branches.some((branch) => branch.id === list.branchId));
                            return <article key={list.id} className="space-y-3 rounded-xl border p-4">
                                <div className="flex flex-wrap items-start justify-between gap-2"><div><h3 className="font-semibold">{list.name}</h3><p className="text-xs text-muted-foreground">{list.code} · {list.branchId ? props.branches.find((branch) => branch.id === list.branchId)?.name ?? 'شعبه محدود' : 'کل Workspace'} · {list.validFrom ?? 'بدون شروع'} تا {list.validUntil ?? 'بدون پایان'}</p></div><Badge variant="outline">{list.currency} · {labels[list.status] ?? list.status}</Badge></div>
                                <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[520px] text-sm"><thead className="bg-muted/40 text-right text-muted-foreground"><tr><th className="px-3 py-2">کالا</th><th className="px-3 py-2">قیمت واحد</th></tr></thead><tbody className="divide-y">{list.items.map((item) => <tr key={item.productId}><td className="px-3 py-2">{productNames.get(item.productId) ?? ('کالا #' + item.productId)}</td><td className="px-3 py-2 tabular-nums">{money(item.unitPrice, list.currency)}</td></tr>)}</tbody></table></div>
                                {list.status === 'active' && canEdit && <form onSubmit={(event) => { event.preventDefault(); savePrice(list); }} className="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                                    <select required value={itemProducts[list.id] ?? ''} onChange={(event) => setItemProducts((old) => ({ ...old, [list.id]: event.target.value }))} className="h-10 rounded-md border bg-background px-3 text-sm"><option value="">انتخاب کالا</option>{props.products.filter((product) => product.status === 'active').map((product) => <option key={product.id} value={product.id}>{product.name} · {product.sku}</option>)}</select>
                                    <input required type="number" min="0.0001" step="0.0001" value={itemPrices[list.id] ?? ''} onChange={(event) => setItemPrices((old) => ({ ...old, [list.id]: event.target.value }))} placeholder={'قیمت واحد ' + list.currency} className="h-10 rounded-md border bg-background px-3 text-sm" />
                                    <Button type="submit" size="sm" disabled={busy}><Plus className="size-4" /> ذخیره قیمت</Button>
                                </form>}
                            </article>;
                        })}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle><Warehouse className="ml-2 inline size-5" />مانده موجودی، رزروشده و آزاد</CardTitle><CardDescription>اطلاعات به تفکیک انبار مجاز نمایش داده می‌شود.</CardDescription></CardHeader>
                    <CardContent>
                        {balances.length === 0 ? <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">مانده‌ای برای انبارهای مجاز ثبت نشده است.</p> : <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[780px] text-sm"><thead className="bg-muted/50 text-right text-muted-foreground"><tr>{['کالا','SKU / بارکد','انبار','موجودی کل','رزروشده','آزاد'].map((label) => <th key={label} className="px-3 py-3 font-medium">{label}</th>)}</tr></thead><tbody className="divide-y">{balances.map((balance) => <tr key={balance.id}><td className="px-3 py-3 font-medium">{balance.productName}</td><td dir="ltr" className="px-3 py-3 text-right"><p>{balance.sku}</p><p className="text-xs text-muted-foreground">{balance.barcode ?? '—'}</p></td><td className="px-3 py-3">{balance.warehouseName}</td><td className="px-3 py-3 tabular-nums">{balance.quantity}</td><td className="px-3 py-3 tabular-nums">{balance.reservedQuantity}</td><td className="px-3 py-3 font-semibold tabular-nums">{balance.availableQuantity}</td></tr>)}</tbody></table></div>}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle><PackageCheck className="ml-2 inline size-5" />رزرو موجودی سفارش‌های فروش</CardTitle><CardDescription>رزرو فقط برای پیش‌نویس انجام می‌شود؛ نهایی‌سازی سفارش در Shared Operations رزروها را مصرف می‌کند.</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        {props.salesOrders.length === 0 ? <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">سفارش فروشی در محدوده مجاز وجود ندارد.</p> : props.salesOrders.map((order) => {
                            const active = order.reservations.filter((reservation) => reservation.status === 'reserved');
                            return <article key={order.id} className="space-y-3 rounded-xl border p-4">
                                <div className="flex flex-wrap items-start justify-between gap-3"><div><h3 className="font-semibold">{order.number}</h3><p className="text-xs text-muted-foreground">{order.customerName ?? 'بدون مشتری'} · {order.warehouseName} · {order.branchId ? props.branches.find((branch) => branch.id === order.branchId)?.name ?? 'شعبه' : 'بدون شعبه'}</p><p className="mt-1 text-sm tabular-nums">{money(order.totalAmount, order.currency)}</p></div><Badge variant="outline">{labels[order.status] ?? order.status}</Badge></div>
                                {order.reservations.length > 0 && <div className="space-y-2">{order.reservations.map((reservation) => <div key={reservation.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-muted/30 p-3 text-sm"><span>{reservation.productName} · {reservation.sku} × {reservation.quantity}</span><Badge variant={reservation.status === 'reserved' ? 'secondary' : 'outline'}>{labels[reservation.status] ?? reservation.status}</Badge></div>)}</div>}
                                {order.canManageStock && order.status === 'draft' && <div className="flex flex-wrap gap-2">
                                    {active.length === 0 ? <Button type="button" size="sm" disabled={busy} onClick={() => reserve(order)}><PackageCheck className="size-4" /> رزرو موجودی آزاد</Button> : <Button type="button" size="sm" variant="outline" disabled={busy} onClick={() => release(order)}>آزادسازی رزرو</Button>}
                                </div>}
                            </article>;
                        })}
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
