import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { Filter, PackagePlus, Plus, Search, SlidersHorizontal } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type ProductState = 'فعال' | 'کم‌موجودی' | 'ناموجود' | 'غیرفعال';
type Product = {
    id: string;
    name: string;
    sku: string;
    barcode: string;
    category: string;
    kind: 'کالا' | 'خدمت';
    stock: number;
    unit: string;
    price: string;
    state: ProductState;
    variants: string[];
};

const initialProducts: Product[] = [
    { id: 'p-01', name: 'قهوه آسیاب‌شده', sku: 'CF-204', barcode: '6260000002041', category: 'نوشیدنی', kind: 'کالا', stock: 8, unit: 'بسته', price: '۳۸۵٬۰۰۰ · نمونه', state: 'کم‌موجودی', variants: ['۲۵۰ گرم', '۵۰۰ گرم'] },
    { id: 'p-02', name: 'ماگ سرامیکی', sku: 'HM-118', barcode: '6260000001183', category: 'لوازم خانه', kind: 'کالا', stock: 42, unit: 'عدد', price: '۲۴۰٬۰۰۰ · نمونه', state: 'فعال', variants: ['سفید', 'آبی'] },
    { id: 'p-03', name: 'دفتر یادداشت', sku: 'ST-052', barcode: '6260000000520', category: 'نوشت‌افزار', kind: 'کالا', stock: 0, unit: 'عدد', price: '۹۵٬۰۰۰ · نمونه', state: 'ناموجود', variants: ['خط‌دار', 'بدون خط'] },
    { id: 'p-04', name: 'چای ممتاز', sku: 'TE-091', barcode: '6260000000919', category: 'نوشیدنی', kind: 'کالا', stock: 16, unit: 'بسته', price: '۱۸۰٬۰۰۰ · نمونه', state: 'فعال', variants: ['۱۰۰ گرم'] },
    { id: 'p-05', name: 'بطری آب', sku: 'BT-011', barcode: '6260000000118', category: 'لوازم سفر', kind: 'کالا', stock: 5, unit: 'عدد', price: '۱۲۵٬۰۰۰ · نمونه', state: 'کم‌موجودی', variants: ['۵۰۰ میلی‌لیتر', '۱ لیتر'] },
    { id: 'p-06', name: 'بسته‌بندی هدیه', sku: 'SV-014', barcode: '—', category: 'خدمات', kind: 'خدمت', stock: 0, unit: 'سفارش', price: '۵۰٬۰۰۰ · نمونه', state: 'غیرفعال', variants: [] },
];

const categories = ['نوشیدنی', 'لوازم خانه', 'نوشت‌افزار', 'لوازم سفر', 'خدمات'];
const stateVariant = (state: ProductState) => state === 'فعال' ? 'secondary' : state === 'ناموجود' ? 'destructive' : 'outline';

export default function StoreProducts() {
    const [products, setProducts] = useState(initialProducts);
    const [query, setQuery] = useState('');
    const [state, setState] = useState<'همه' | ProductState>('همه');
    const [category, setCategory] = useState('همه دسته‌ها');
    const [kind, setKind] = useState<'همه' | Product['kind']>('همه');
    const [selectedId, setSelectedId] = useState<string | null>('p-01');
    const [showCreate, setShowCreate] = useState(false);
    const [name, setName] = useState('');
    const [sku, setSku] = useState('');
    const [barcode, setBarcode] = useState('');
    const [newCategory, setNewCategory] = useState(categories[0]);
    const [newKind, setNewKind] = useState<Product['kind']>('کالا');
    const [unit, setUnit] = useState('عدد');
    const [priceLabel, setPriceLabel] = useState('نمونه · واحد نامشخص');
    const [pendingProduct, setPendingProduct] = useState<Product | null>(null);
    const [pendingStatus, setPendingStatus] = useState<string | null>(null);
    const [variantInput, setVariantInput] = useState('');
    const [pendingVariant, setPendingVariant] = useState<string | null>(null);
    const [notice, setNotice] = useState('کالاها، SKU، بارکد، قیمت و تنوع‌ها نمونه‌اند و فقط در همین صفحه نگهداری می‌شوند.');
    const [nextId, setNextId] = useState(7);

    const filtered = useMemo(() => {
        const q = query.trim().toLocaleLowerCase();
        return products.filter(item =>
            (!q || [item.name, item.sku, item.barcode, ...item.variants].some(value => value.toLocaleLowerCase().includes(q))) &&
            (state === 'همه' || item.state === state) &&
            (category === 'همه دسته‌ها' || item.category === category) &&
            (kind === 'همه' || item.kind === kind),
        );
    }, [products, query, state, category, kind]);

    const selected = products.find(item => item.id === selectedId) ?? null;
    const counts = {
        active: products.filter(item => item.state === 'فعال').length,
        low: products.filter(item => item.state === 'کم‌موجودی').length,
        unavailable: products.filter(item => item.state === 'ناموجود').length,
    };

    const prepareProduct = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!name.trim() || !sku.trim() || !unit.trim()) {
            setNotice('نام، SKU و واحد اندازه‌گیری را وارد کنید.');
            return;
        }
        const normalizedSku = sku.trim().toLocaleLowerCase();
        const normalizedBarcode = barcode.trim();
        if (products.some(item => item.sku.toLocaleLowerCase() === normalizedSku)) {
            setNotice('SKU تکراری است؛ یک شناسه نمونه متفاوت وارد کنید.');
            return;
        }
        if (normalizedBarcode && normalizedBarcode !== '—' && products.some(item => item.barcode === normalizedBarcode)) {
            setNotice('بارکد تکراری است؛ بارکد دیگری وارد کنید.');
            return;
        }
        const item: Product = {
            id: 'p-new-' + nextId,
            name: name.trim(),
            sku: sku.trim(),
            barcode: normalizedBarcode || '—',
            category: newCategory,
            kind: newKind,
            stock: 0,
            unit: unit.trim(),
            price: priceLabel.trim() || 'نمونه · واحد نامشخص',
            state: 'ناموجود',
            variants: [],
        };
        setPendingProduct(item);
        setNotice('پیش‌نویس کالا آماده بازبینی است؛ هنوز به کاتالوگ اضافه نشده است.');
    };

    const confirmProduct = () => {
        if (!pendingProduct) return;
        setProducts(current => [pendingProduct, ...current]);
        setSelectedId(pendingProduct.id);
        setNextId(value => value + 1);
        setPendingProduct(null);
        setShowCreate(false);
        setName('');
        setSku('');
        setBarcode('');
        setPriceLabel('نمونه · واحد نامشخص');
        setNotice('کالای نمونه پس از تأیید به کاتالوگ محلی افزوده شد؛ ذخیره سروری انجام نشد.');
    };

    const confirmStatus = () => {
        if (!pendingStatus) return;
        const item = products.find(row => row.id === pendingStatus);
        if (!item) {
            setPendingStatus(null);
            return;
        }
        const next: ProductState = item.state === 'غیرفعال' ? 'فعال' : 'غیرفعال';
        setProducts(current => current.map(row => row.id === item.id ? { ...row, state: next } : row));
        setPendingStatus(null);
        setNotice('وضعیت «' + item.name + '» فقط در کاتالوگ نمونه به «' + next + '» تغییر کرد.');
    };

    const prepareVariant = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!selected || !variantInput.trim()) return;
        if (selected.variants.some(value => value.toLocaleLowerCase() === variantInput.trim().toLocaleLowerCase())) {
            setNotice('این ویژگی/تنوع قبلاً در نمونه ثبت شده است.');
            return;
        }
        setPendingVariant(variantInput.trim());
    };

    const confirmVariant = () => {
        if (!selected || !pendingVariant) return;
        setProducts(current => current.map(item => item.id === selected.id
            ? { ...item, variants: [...item.variants, pendingVariant] }
            : item));
        setVariantInput('');
        setPendingVariant(null);
        setNotice('تنوع نمونه به مشخصات کالا افزوده شد؛ SKU و بارکد مستقل تنوع هنوز تعریف نشده است.');
    };

    const reset = () => {
        setProducts(initialProducts);
        setQuery('');
        setState('همه');
        setCategory('همه دسته‌ها');
        setKind('همه');
        setSelectedId('p-01');
        setShowCreate(false);
        setName('');
        setSku('');
        setBarcode('');
        setNewCategory(categories[0]);
        setNewKind('کالا');
        setUnit('عدد');
        setPriceLabel('نمونه · واحد نامشخص');
        setPendingProduct(null);
        setPendingStatus(null);
        setVariantInput('');
        setPendingVariant(null);
        setNextId(7);
        setNotice('کاتالوگ به داده نمونه اولیه بازگشت.');
    };

    return (
        <>
            <Head title="کالاها و خدمات فروشگاه | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">کالاها و خدمات</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">کاتالوگ، SKU، بارکد، واحد اندازه‌گیری و ویژگی‌های تنوع</p></div>
                    <div className="flex flex-wrap gap-2"><Button variant="outline" onClick={reset}>بازنشانی نمونه</Button><Button onClick={() => { setShowCreate(value => !value); setPendingProduct(null); }}><PackagePlus className="size-4" /> کالای جدید</Button></div>
                </header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">تمام رکوردها ساختگی‌اند. ساخت و تغییر وضعیت/تنوع فقط در حافظه همین صفحه انجام می‌شود؛ قیمت‌ها واحد پول ندارند و موجودی قابل فروش محاسبه نمی‌شود.</div>
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">همه موارد</p><p className="mt-1 text-2xl font-bold">{products.length}</p><p className="text-xs text-muted-foreground">رکورد نمونه</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">فعال</p><p className="mt-1 text-2xl font-bold">{counts.active}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">کم‌موجودی</p><p className="mt-1 text-2xl font-bold">{counts.low}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">ناموجود</p><p className="mt-1 text-2xl font-bold">{counts.unavailable}</p></CardContent></Card>
                </section>

                {showCreate ? <Card><CardHeader><CardTitle>ایجاد قلم کاتالوگ نمونه</CardTitle><CardDescription>SKU و بارکد در این فرم صرفاً برای نمایش یکتایی محلی استفاده می‌شوند.</CardDescription></CardHeader><CardContent>
                    <form onSubmit={prepareProduct} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <label className="grid gap-1.5 text-sm font-medium">نام قلم<input required maxLength={100} value={name} onChange={event => setName(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">SKU نمونه<input required maxLength={40} value={sku} onChange={event => setSku(event.target.value)} dir="ltr" className="h-10 rounded-md border bg-background px-3 text-left font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">بارکد نمونه (اختیاری)<input maxLength={64} value={barcode} onChange={event => setBarcode(event.target.value)} dir="ltr" className="h-10 rounded-md border bg-background px-3 text-left font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">دسته<select value={newCategory} onChange={event => setNewCategory(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{categories.map(value => <option key={value}>{value}</option>)}</select></label>
                        <label className="grid gap-1.5 text-sm font-medium">نوع<select value={newKind} onChange={event => setNewKind(event.target.value as Product['kind'])} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>کالا</option><option>خدمت</option></select></label>
                        <label className="grid gap-1.5 text-sm font-medium">واحد اندازه‌گیری<input required maxLength={30} value={unit} onChange={event => setUnit(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <label className="grid gap-1.5 text-sm font-medium sm:col-span-2">برچسب قیمت نمونه (واحد نامشخص)<input maxLength={80} value={priceLabel} onChange={event => setPriceLabel(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <div className="flex items-end justify-end gap-2 sm:col-span-2 xl:col-span-4"><Button type="button" variant="outline" onClick={() => setShowCreate(false)}>انصراف</Button><Button type="submit">بازبینی کالا</Button></div>
                    </form>
                </CardContent></Card> : null}

                {pendingProduct ? <Card className="border-primary/40"><CardHeader><CardTitle>بازبینی قلم</CardTitle><CardDescription>قبل از افزودن به کاتالوگ نمونه بررسی کنید.</CardDescription></CardHeader><CardContent className="space-y-3">
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4 text-sm">
                        <div><p className="text-muted-foreground">نام</p><p className="font-medium">{pendingProduct.name}</p></div>
                        <div><p className="text-muted-foreground">SKU</p><p dir="ltr" className="text-left font-medium">{pendingProduct.sku}</p></div>
                        <div><p className="text-muted-foreground">بارکد</p><p dir="ltr" className="text-left font-medium">{pendingProduct.barcode}</p></div>
                        <div><p className="text-muted-foreground">دسته / واحد</p><p className="font-medium">{pendingProduct.category} · {pendingProduct.unit}</p></div>
                    </div>
                    <div className="flex flex-wrap justify-end gap-2"><Button variant="outline" onClick={() => setPendingProduct(null)}>لغو پیش‌نویس</Button><Button onClick={confirmProduct}>تأیید و افزودن محلی</Button></div>
                </CardContent></Card> : null}

                <Card>
                    <CardHeader><div className="flex items-center gap-2"><SlidersHorizontal className="size-4" /><CardTitle>جست‌وجو و فیلتر</CardTitle></div><CardDescription>جست‌وجو در نام، SKU، بارکد و ویژگی‌های تنوع</CardDescription></CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی نام، SKU، بارکد یا تنوع" value={query} onChange={event => setQuery(event.target.value)} placeholder="نام، SKU، بارکد یا تنوع..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                        <select aria-label="فیلتر دسته‌بندی" value={category} onChange={event => setCategory(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>همه دسته‌ها</option>{categories.map(value => <option key={value}>{value}</option>)}</select>
                        <select aria-label="فیلتر نوع" value={kind} onChange={event => setKind(event.target.value as typeof kind)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option value="همه">کالا و خدمت</option><option value="کالا">کالا</option><option value="خدمت">خدمت</option></select>
                        <select aria-label="فیلتر وضعیت" value={state} onChange={event => setState(event.target.value as typeof state)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{['همه', 'فعال', 'کم‌موجودی', 'ناموجود', 'غیرفعال'].map(value => <option key={value}>{value}</option>)}</select>
                    </CardContent>
                </Card>

                <Card><CardHeader><div className="flex items-center justify-between gap-3"><div><CardTitle>فهرست کالاها</CardTitle><CardDescription>{filtered.length} نتیجه از {products.length} رکورد نمونه</CardDescription></div><Button variant="ghost" size="sm" onClick={() => { setQuery(''); setState('همه'); setCategory('همه دسته‌ها'); setKind('همه'); }}><Filter className="size-4" /> پاک‌کردن فیلتر</Button></div></CardHeader>
                    <CardContent>{filtered.length === 0 ? <div className="rounded-lg border border-dashed p-10 text-center"><p className="font-medium">موردی پیدا نشد</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا فیلترها را تغییر دهید.</p><Button variant="outline" size="sm" className="mt-4" onClick={() => { setQuery(''); setState('همه'); setCategory('همه دسته‌ها'); setKind('همه'); }}>نمایش همه</Button></div> :
                        <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[820px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['نام', 'SKU / بارکد', 'دسته', 'نوع', 'موجودی نمونه', 'قیمت نمونه', 'تنوع', 'وضعیت', 'جزئیات'].map(value => <th key={value} className="px-4 py-3 font-medium">{value}</th>)}</tr></thead><tbody className="divide-y">{filtered.map(item => <tr key={item.id}><td className="px-4 py-3 font-medium">{item.name}</td><td className="px-4 py-3"><span dir="ltr" className="block text-left">{item.sku}</span><span dir="ltr" className="block text-left text-xs text-muted-foreground">{item.barcode}</span></td><td className="px-4 py-3">{item.category}</td><td className="px-4 py-3">{item.kind}</td><td className="px-4 py-3 tabular-nums">{item.kind === 'کالا' ? item.stock + ' ' + item.unit : '—'}</td><td className="px-4 py-3 tabular-nums">{item.price}</td><td className="px-4 py-3">{item.variants.length}</td><td className="px-4 py-3"><Badge variant={stateVariant(item.state)}>{item.state}</Badge></td><td className="px-4 py-3"><Button size="sm" variant="outline" aria-pressed={selectedId === item.id} onClick={() => { setSelectedId(item.id); setPendingStatus(null); setPendingVariant(null); }}>جزئیات</Button></td></tr>)}</tbody></table></div>}
                    </CardContent>
                </Card>

                {selected ? <Card><CardHeader><CardTitle>جزئیات {selected.name}</CardTitle><CardDescription>{selected.sku} · {selected.category} · {selected.kind}</CardDescription></CardHeader><CardContent className="space-y-4">
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4 text-sm">
                        <div className="rounded-lg bg-muted/40 p-3"><p className="text-xs text-muted-foreground">SKU</p><p dir="ltr" className="mt-1 text-left font-medium">{selected.sku}</p></div>
                        <div className="rounded-lg bg-muted/40 p-3"><p className="text-xs text-muted-foreground">بارکد</p><p dir="ltr" className="mt-1 text-left font-medium">{selected.barcode}</p></div>
                        <div className="rounded-lg bg-muted/40 p-3"><p className="text-xs text-muted-foreground">واحد</p><p className="mt-1 font-medium">{selected.unit}</p></div>
                        <div className="rounded-lg bg-muted/40 p-3"><p className="text-xs text-muted-foreground">قیمت نمونه</p><p className="mt-1 font-medium">{selected.price}</p></div>
                    </div>
                    <section className="space-y-2"><div className="flex flex-wrap items-center justify-between gap-2"><h3 className="font-semibold">ویژگی‌ها و تنوع‌ها</h3><Badge variant="outline">{selected.variants.length} مورد نمونه</Badge></div>
                        {selected.variants.length ? <ul className="flex flex-wrap gap-2">{selected.variants.map(value => <li key={value} className="rounded-full border px-3 py-1.5 text-sm">{value}</li>)}</ul> : <p className="text-sm text-muted-foreground">تنوعی برای این قلم تعریف نشده است.</p>}
                        {selected.kind === 'کالا' ? <form onSubmit={prepareVariant} className="grid gap-2 sm:grid-cols-[1fr_auto]"><label className="grid gap-1 text-sm font-medium">افزودن ویژگی/تنوع<input maxLength={80} value={variantInput} onChange={event => setVariantInput(event.target.value)} placeholder="مثلاً رنگ مشکی یا سایز بزرگ" className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label><div className="flex items-end"><Button type="submit" disabled={!variantInput.trim()}><Plus className="size-4" /> بازبینی تنوع</Button></div></form> : null}
                        {pendingVariant ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید تنوع"><p className="text-sm">ویژگی «{pendingVariant}» به «{selected.name}» اضافه شود؟</p><div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmVariant}>تأیید تنوع محلی</Button><Button size="sm" variant="outline" onClick={() => setPendingVariant(null)}>انصراف</Button></div></div> : null}
                    </section>
                    <div className="flex flex-wrap gap-2"><Button size="sm" variant="outline" onClick={() => setPendingStatus(selected.id)}>درخواست تغییر فعال/غیرفعال</Button><Button size="sm" variant="ghost" onClick={() => { setSelectedId(null); setPendingStatus(null); }}>بستن جزئیات</Button></div>
                    {pendingStatus === selected.id ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید تغییر وضعیت کالا"><p className="text-sm">وضعیت «{selected.name}» از «{selected.state}» به «{selected.state === 'غیرفعال' ? 'فعال' : 'غیرفعال'}» تغییر کند؟</p><div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmStatus}>تأیید تغییر وضعیت</Button><Button size="sm" variant="outline" onClick={() => setPendingStatus(null)}>انصراف</Button></div></div> : null}
                </CardContent></Card> : null}
                <p className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">SKU و بارکد، واریانت‌های واقعی، مقدار موجودی، قیمت و واحد پولی باید از قرارداد معتبر Backend بیایند. یکتایی و مجوز تغییر وضعیت در محصول نهایی سمت سرور enforce می‌شوند.</p>
            </main>
        </>
    );
}
