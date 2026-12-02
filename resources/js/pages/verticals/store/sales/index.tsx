import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { Plus, RotateCcw, Search, ShoppingCart, Trash2 } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type SaleState = 'پیش‌نویس' | 'در انتظار تحویل' | 'تحویل‌شده' | 'مرجوعی جزئی' | 'مرجوع‌شده';
type SaleLine = { productId: string; name: string; sku: string; quantity: number; returned: number };
type Sale = { id: string; customer: string; date: string; lines: SaleLine[]; state: SaleState; history: string[] };
type Product = { id: string; name: string; sku: string; category: string };
type PendingTransition = { saleId: string; next: SaleState } | null;
type PendingReturn = { saleId: string; productId: string; quantity: number; reason: string } | null;

const products: Product[] = [
    { id: 'p-01', name: 'قهوه آسیاب‌شده', sku: 'CF-204', category: 'نوشیدنی' },
    { id: 'p-02', name: 'ماگ سرامیکی', sku: 'HM-118', category: 'لوازم خانه' },
    { id: 'p-03', name: 'دفتر یادداشت', sku: 'ST-052', category: 'نوشت‌افزار' },
    { id: 'p-04', name: 'چای ممتاز', sku: 'TE-091', category: 'نوشیدنی' },
    { id: 'p-05', name: 'بطری آب', sku: 'BT-011', category: 'لوازم سفر' },
];

const initialSales: Sale[] = [
    { id: 'SO-891', customer: 'مشتری نمونه A', date: 'امروز · ۱۰:۲۵', lines: [{ productId: 'p-02', name: 'ماگ سرامیکی', sku: 'HM-118', quantity: 2, returned: 0 }, { productId: 'p-04', name: 'چای ممتاز', sku: 'TE-091', quantity: 1, returned: 0 }], state: 'تحویل‌شده', history: ['فروش نمونه ثبت شد', 'سفارش نمونه برای تحویل آماده شد', 'تحویل نمونه ثبت شد'] },
    { id: 'SO-890', customer: 'مشتری نمونه B', date: 'امروز · ۰۹:۵۰', lines: [{ productId: 'p-01', name: 'قهوه آسیاب‌شده', sku: 'CF-204', quantity: 1, returned: 0 }], state: 'پیش‌نویس', history: ['پیش‌نویس فروش نمونه ایجاد شد'] },
    { id: 'SO-889', customer: 'مشتری نمونه C', date: 'دیروز · ۱۸:۱۰', lines: [{ productId: 'p-03', name: 'دفتر یادداشت', sku: 'ST-052', quantity: 3, returned: 3 }], state: 'مرجوع‌شده', history: ['فروش نمونه ثبت شد', 'مرجوعی کامل نمونه با تأیید ثبت شد'] },
];

const filters: Array<'همه' | SaleState> = ['همه', 'پیش‌نویس', 'در انتظار تحویل', 'تحویل‌شده', 'مرجوعی جزئی', 'مرجوع‌شده'];

export default function StoreSales() {
    const [sales, setSales] = useState(initialSales);
    const [query, setQuery] = useState('');
    const [state, setState] = useState<'همه' | SaleState>('همه');
    const [selectedId, setSelectedId] = useState<string | null>('SO-891');
    const [showComposer, setShowComposer] = useState(false);
    const [productQuery, setProductQuery] = useState('');
    const [cart, setCart] = useState<Array<{ productId: string; quantity: number }>>([]);
    const [customer, setCustomer] = useState('');
    const [nextId, setNextId] = useState(892);
    const [pendingTransition, setPendingTransition] = useState<PendingTransition>(null);
    const [returnProductId, setReturnProductId] = useState('');
    const [returnQuantity, setReturnQuantity] = useState('1');
    const [returnReason, setReturnReason] = useState('');
    const [pendingReturn, setPendingReturn] = useState<PendingReturn>(null);
    const [notice, setNotice] = useState('فروش‌ها ساختگی‌اند؛ مبلغ، پرداخت یا سند مالی واقعی ثبت نمی‌شود.');

    const visibleProducts = useMemo(() => products.filter(product =>
        !productQuery.trim() || [product.name, product.sku, product.category].some(value =>
            value.toLocaleLowerCase().includes(productQuery.trim().toLocaleLowerCase()),
        ),
    ), [productQuery]);

    const visibleSales = useMemo(() => sales.filter(sale =>
        (state === 'همه' || sale.state === state) &&
        (!query.trim() || [sale.id, sale.customer, ...sale.lines.map(line => line.name)].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [sales, query, state]);

    const selected = sales.find(sale => sale.id === selectedId) ?? null;
    const activeReturnProductId = selected?.lines.some(line => line.productId === returnProductId && line.returned < line.quantity)
        ? returnProductId
        : selected?.lines.find(line => line.returned < line.quantity)?.productId ?? '';
    const cartCount = cart.reduce((sum, line) => sum + line.quantity, 0);

    const addToCart = (product: Product) => {
        setCart(current => {
            const existing = current.find(line => line.productId === product.id);
            return existing
                ? current.map(line => line.productId === product.id ? { ...line, quantity: line.quantity + 1 } : line)
                : [...current, { productId: product.id, quantity: 1 }];
        });
        setNotice('قلم نمونه به سبد محلی اضافه شد؛ قیمت یا جمع مالی محاسبه نمی‌شود.');
    };

    const updateCartQuantity = (productId: string, value: string) => {
        const quantity = Number(value);
        if (!Number.isInteger(quantity) || quantity < 1 || quantity > 999) return;
        setCart(current => current.map(line => line.productId === productId ? { ...line, quantity } : line));
    };

    const createSale = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (cart.length === 0) {
            setNotice('برای ایجاد فروش نمونه، ابتدا حداقل یک قلم به سبد اضافه کنید.');
            return;
        }
        const id = 'SO-' + nextId;
        const lines: SaleLine[] = cart.map(line => {
            const product = products.find(item => item.id === line.productId);
            return { productId: line.productId, name: product?.name ?? 'قلم نمونه', sku: product?.sku ?? '—', quantity: line.quantity, returned: 0 };
        });
        const sale: Sale = {
            id,
            customer: customer.trim() || 'مشتری حضوری نمونه',
            date: 'اکنون · نمونه',
            lines,
            state: 'پیش‌نویس',
            history: ['پیش‌نویس فروش نمونه با ' + cartCount + ' واحد قلم ایجاد شد'],
        };
        setSales(current => [sale, ...current]);
        setSelectedId(id);
        setNextId(value => value + 1);
        setCart([]);
        setCustomer('');
        setProductQuery('');
        setShowComposer(false);
        setState('همه');
        setQuery('');
        setNotice('پیش‌نویس فروش نمونه ' + id + ' ایجاد شد؛ هیچ وجهی دریافت یا فاکتور مالی صادر نشد.');
    };

    const confirmTransition = () => {
        if (!pendingTransition) return;
        const sale = sales.find(item => item.id === pendingTransition.saleId);
        if (!sale) {
            setPendingTransition(null);
            return;
        }
        const allowed = (sale.state === 'پیش‌نویس' && pendingTransition.next === 'در انتظار تحویل')
            || (sale.state === 'در انتظار تحویل' && pendingTransition.next === 'تحویل‌شده');
        if (!allowed) {
            setNotice('انتقال وضعیت این فروش در سناریوی فعلی مجاز نیست.');
            setPendingTransition(null);
            return;
        }
        setSales(current => current.map(item => item.id === sale.id
            ? { ...item, state: pendingTransition.next, history: [...item.history, 'وضعیت نمونه به «' + pendingTransition.next + '» تغییر کرد'] }
            : item));
        setNotice('وضعیت فروش نمونه ' + sale.id + ' به «' + pendingTransition.next + '» تغییر کرد؛ پرداخت واقعی انجام نشد.');
        setPendingTransition(null);
    };

    const prepareReturn = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!selected || !returnReason.trim()) {
            setNotice('برای مرجوعی نمونه دلیل را وارد کنید.');
            return;
        }
        const line = selected.lines.find(item => item.productId === activeReturnProductId);
        const quantity = Number(returnQuantity);
        if (!line || !Number.isInteger(quantity) || quantity < 1 || quantity > line.quantity - line.returned) {
            setNotice('تعداد مرجوعی باید عدد صحیح مثبت و حداکثر برابر با مقدار تحویل‌شده مرجوع‌نشده باشد.');
            return;
        }
        setPendingReturn({ saleId: selected.id, productId: activeReturnProductId, quantity, reason: returnReason.trim() });
    };

    const confirmReturn = () => {
        if (!pendingReturn) return;
        const sale = sales.find(item => item.id === pendingReturn.saleId);
        const line = sale?.lines.find(item => item.productId === pendingReturn.productId);
        if (!sale || !line || pendingReturn.quantity > line.quantity - line.returned || (sale.state !== 'تحویل‌شده' && sale.state !== 'مرجوعی جزئی')) {
            setNotice('امکان تأیید مرجوعی نمونه با وضعیت فعلی وجود ندارد.');
            setPendingReturn(null);
            return;
        }
        const allReturned = sale.lines.every(item => item.returned + (item.productId === pendingReturn.productId ? pendingReturn.quantity : 0) >= item.quantity);
        const nextState: SaleState = allReturned ? 'مرجوع‌شده' : 'مرجوعی جزئی';
        setSales(current => current.map(item => item.id === sale.id
            ? {
                ...item,
                state: nextState,
                lines: item.lines.map(row => row.productId === pendingReturn.productId ? { ...row, returned: row.returned + pendingReturn.quantity } : row),
                history: [...item.history, 'مرجوعی نمونه ' + pendingReturn.quantity + ' واحد از ' + line.name + '؛ دلیل: ' + pendingReturn.reason],
            }
            : item));
        setNotice('مرجوعی نمونه ثبت شد؛ هیچ بازپرداخت، برگشت وجه یا تغییر موجودی واقعی انجام نشد.');
        setPendingReturn(null);
        setReturnQuantity('1');
        setReturnReason('');
    };

    const resetDemo = () => {
        setSales(initialSales);
        setQuery('');
        setState('همه');
        setSelectedId('SO-891');
        setShowComposer(false);
        setProductQuery('');
        setCart([]);
        setCustomer('');
        setNextId(892);
        setPendingTransition(null);
        setReturnProductId('');
        setReturnQuantity('1');
        setReturnReason('');
        setPendingReturn(null);
        setNotice('فروش‌ها به داده نمونه اولیه بازگشتند.');
    };

    const nextTransition: SaleState | null = selected?.state === 'پیش‌نویس' ? 'در انتظار تحویل'
        : selected?.state === 'در انتظار تحویل' ? 'تحویل‌شده'
        : null;

    return (
        <>
            <Head title="فروش و فاکتورها | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">فروش و فاکتورها</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">ساخت سبد، پیش‌نویس فروش، تحویل سفارش و مرجوعی اقلام</p></div>
                    <div className="flex flex-wrap gap-2"><Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی سناریو</Button><Button onClick={() => setShowComposer(value => !value)}><ShoppingCart className="size-4" /> فروش جدید</Button></div>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    همه مشتریان، اقلام، فاکتورها و وضعیت‌ها ساختگی‌اند. این جریان فقط سفارش عملیاتی نمونه را نمایش می‌دهد؛ قیمت، جمع کل، تخفیف، مالیات، دریافت وجه، چاپ رسید یا بازپرداخت واقعی انجام نمی‌شود.
                </div>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {filters.slice(1).map(value => <Card key={value}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{value}</p><p className="mt-1 text-2xl font-bold tabular-nums">{sales.filter(item => item.state === value).length}</p><p className="text-xs text-muted-foreground">فروش نمونه</p></CardContent></Card>)}
                </section>

                {showComposer ? <Card>
                    <CardHeader><CardTitle>سبد فروش نمونه</CardTitle><CardDescription>قلم‌ها را جست‌وجو و به سبد اضافه کنید؛ فقط تعداد اقلام نمایش داده می‌شود.</CardDescription></CardHeader>
                    <CardContent className="space-y-4">
                        <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی کالای فروش" value={productQuery} onChange={event => setProductQuery(event.target.value)} placeholder="نام کالا، SKU یا دسته..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                        <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            {visibleProducts.map(product => <div key={product.id} className="flex items-center justify-between gap-3 rounded-lg border p-3"><div><p className="font-medium">{product.name}</p><p dir="ltr" className="text-left text-xs text-muted-foreground">{product.sku} · {product.category}</p></div><Button size="sm" variant="outline" onClick={() => addToCart(product)}><Plus className="size-4" /> افزودن</Button></div>)}
                        </div>
                        {visibleProducts.length === 0 ? <p className="rounded-lg border border-dashed p-4 text-center text-sm text-muted-foreground">قلمی پیدا نشد.</p> : null}
                        <div className="rounded-xl border p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2"><h3 className="font-semibold">سبد فعلی</h3><Badge variant="outline">{cartCount} واحد نمونه</Badge></div>
                            {cart.length ? <div className="mt-3 space-y-2">{cart.map(line => {
                                const product = products.find(item => item.id === line.productId);
                                return <div key={line.productId} className="grid gap-2 rounded-lg bg-muted/30 p-3 sm:grid-cols-[1fr_120px_auto] sm:items-center">
                                    <div><p className="font-medium">{product?.name}</p><p dir="ltr" className="text-left text-xs text-muted-foreground">{product?.sku}</p></div>
                                    <label className="grid gap-1 text-xs text-muted-foreground">تعداد<input type="number" min="1" max="999" step="1" value={line.quantity} onChange={event => updateCartQuantity(line.productId, event.target.value)} className="h-9 rounded-md border bg-background px-3 text-sm text-foreground" /></label>
                                    <Button size="sm" variant="ghost" onClick={() => setCart(current => current.filter(item => item.productId !== line.productId))}><Trash2 className="size-4" /> حذف</Button>
                                </div>;
                            })}</div> : <p className="mt-3 rounded-lg border border-dashed p-5 text-center text-sm text-muted-foreground">سبد خالی است؛ برای شروع یک قلم اضافه کنید.</p>}
                        </div>
                        <form onSubmit={createSale} className="grid gap-3 sm:grid-cols-[1fr_auto]">
                            <label className="grid gap-1.5 text-sm font-medium">مشتری نمونه (اختیاری)
                                <input maxLength={80} value={customer} onChange={event => setCustomer(event.target.value)} placeholder="مشتری حضوری نمونه" className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                            <div className="flex items-end"><Button type="submit" disabled={cart.length === 0}>ایجاد پیش‌نویس فروش</Button></div>
                        </form>
                    </CardContent>
                </Card> : null}

                <Card>
                    <CardHeader><CardTitle>فهرست فروش‌ها</CardTitle><CardDescription>جست‌وجو با شماره، مشتری یا قلم‌های سفارش</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی فروش" value={query} onChange={event => setQuery(event.target.value)} placeholder="شماره فروش، مشتری یا قلم..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                        <div className="flex flex-wrap gap-2" aria-label="فیلتر وضعیت فروش">{filters.map(value => <Button key={value} size="sm" variant={state === value ? 'default' : 'outline'} aria-pressed={state === value} onClick={() => setState(value)}>{value}</Button>)}</div>
                        {visibleSales.length ? <div className="grid gap-3 lg:grid-cols-2">
                            {visibleSales.map(sale => <button key={sale.id} type="button" aria-pressed={selectedId === sale.id} onClick={() => { setSelectedId(sale.id); setPendingTransition(null); setPendingReturn(null); }} className={'rounded-xl border p-4 text-right transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ' + (selectedId === sale.id ? 'border-primary bg-muted/30' : '')}>
                                <div className="flex flex-wrap items-start justify-between gap-2"><div><p dir="ltr" className="text-left text-sm font-semibold">{sale.id}</p><p className="mt-1 font-medium">{sale.customer}</p></div><Badge variant="outline">{sale.state}</Badge></div>
                                <div className="mt-3 space-y-1 text-sm text-muted-foreground">{sale.lines.map(line => <p key={line.productId}>{line.name} × {line.quantity} · مرجوعی {line.returned}</p>)}</div>
                                <p className="mt-3 text-xs text-muted-foreground">{sale.date} · {sale.lines.length} قلم</p>
                            </button>)}
                        </div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">فروشی مطابق فیلترها پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را تغییر دهید یا یک فروش نمونه ایجاد کنید.</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}
                    </CardContent>
                </Card>

                {selected ? <Card>
                    <CardHeader><CardTitle>جزئیات فروش {selected.id}</CardTitle><CardDescription>{selected.customer} · {selected.date} · {selected.state}</CardDescription></CardHeader>
                    <CardContent className="space-y-4">
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full min-w-[560px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['قلم', 'SKU', 'تعداد', 'مرجوع‌شده', 'باقی‌مانده'].map(value => <th key={value} className="px-4 py-3 font-medium">{value}</th>)}</tr></thead><tbody className="divide-y">{selected.lines.map(line => <tr key={line.productId}><td className="px-4 py-3 font-medium">{line.name}</td><td dir="ltr" className="px-4 py-3 text-right">{line.sku}</td><td className="px-4 py-3 tabular-nums">{line.quantity}</td><td className="px-4 py-3 tabular-nums">{line.returned}</td><td className="px-4 py-3 tabular-nums">{line.quantity - line.returned}</td></tr>)}</tbody></table>
                        </div>

                        {nextTransition ? <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted/40 p-3"><div><p className="text-sm font-medium">مرحله بعدی فروش</p><p className="mt-1 text-xs text-muted-foreground">تغییر وضعیت به «{nextTransition}»</p></div><Button size="sm" onClick={() => setPendingTransition({ saleId: selected.id, next: nextTransition })}>{nextTransition === 'در انتظار تحویل' ? 'ارسال برای تحویل' : 'ثبت تحویل نمونه'}</Button></div> : null}
                        {pendingTransition?.saleId === selected.id ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید تغییر وضعیت فروش"><p className="text-sm">تغییر وضعیت فروش به «{pendingTransition.next}» تأیید شود؟</p><div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmTransition}>تأیید تغییر وضعیت</Button><Button size="sm" variant="outline" onClick={() => setPendingTransition(null)}>انصراف</Button></div></div> : null}

                        {(selected.state === 'تحویل‌شده' || selected.state === 'مرجوعی جزئی') && selected.lines.some(line => line.returned < line.quantity) ? <form onSubmit={prepareReturn} className="space-y-3 rounded-xl border p-4">
                            <div><h3 className="font-semibold">مرجوعی قلم نمونه</h3><p className="mt-1 text-xs text-muted-foreground">مرجوعی با دلیل ثبت می‌شود؛ هیچ بازپرداخت یا تغییر موجودی انجام نمی‌شود.</p></div>
                            <div className="grid gap-3 sm:grid-cols-3">
                                <label className="grid gap-1.5 text-sm font-medium">قلم
                                    <select value={activeReturnProductId} onChange={event => setReturnProductId(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal">{selected.lines.filter(line => line.returned < line.quantity).map(line => <option key={line.productId} value={line.productId}>{line.name} · قابل مرجوعی {line.quantity - line.returned}</option>)}</select>
                                </label>
                                <label className="grid gap-1.5 text-sm font-medium">تعداد مرجوعی
                                    <input type="number" min="1" step="1" value={returnQuantity} onChange={event => setReturnQuantity(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" />
                                </label>
                                <label className="grid gap-1.5 text-sm font-medium">دلیل
                                    <input required maxLength={240} value={returnReason} onChange={event => setReturnReason(event.target.value)} placeholder="شرح دلیل مرجوعی..." className="h-10 rounded-md border bg-background px-3 font-normal" />
                                </label>
                            </div>
                            <Button type="submit" variant="outline" disabled={!returnReason.trim()}>بازبینی مرجوعی</Button>
                        </form> : null}

                        {pendingReturn?.saleId === selected.id ? <div className="rounded-lg border border-destructive/30 bg-destructive/5 p-3" role="group" aria-label="تأیید مرجوعی نمونه">
                            <p className="text-sm font-medium">مرجوعی {pendingReturn.quantity} واحد از «{selected.lines.find(line => line.productId === pendingReturn.productId)?.name}» تأیید شود؟</p>
                            <p className="mt-1 text-xs text-muted-foreground">دلیل: {pendingReturn.reason}</p>
                            <div className="mt-3 flex flex-wrap gap-2"><Button size="sm" variant="destructive" onClick={confirmReturn}>تأیید مرجوعی نمونه</Button><Button size="sm" variant="outline" onClick={() => setPendingReturn(null)}>انصراف</Button></div>
                        </div> : null}

                        <div><h3 className="font-semibold">تاریخچه فروش</h3><ol className="mt-2 space-y-2 border-r pr-4 text-sm text-muted-foreground">{selected.history.map((entry, index) => <li key={index} className="relative"><span className="absolute -right-[21px] top-1.5 size-2 rounded-full bg-muted-foreground" />{entry}</li>)}</ol></div>
                    </CardContent>
                </Card> : null}

                <p className="rounded-lg bg-muted/40 p-3 text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">در اتصال واقعی، قیمت و مبلغ فروش فقط از Backend/هسته مالی می‌آید؛ تحویل، مرجوعی، موجودی، پرداخت و صدور رسید باید با مجوز مستقل، تراکنش اتمیک، idempotency، revision و audit در محدوده Tenant/Workspace/Branch کنترل شوند.</p>
            </main>
        </>
    );
}
