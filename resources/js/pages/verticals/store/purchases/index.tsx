import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ArrowDownToLine, PackageCheck, Plus, RotateCcw, Search, Truck } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type PurchaseLine = { product: string; quantity: number; received: number; returned: number };
type PurchaseState = 'در انتظار دریافت' | 'دریافت جزئی' | 'تکمیل‌شده' | 'لغوشده';
type PurchaseOrder = {
    id: string;
    supplier: string;
    date: string;
    lines: PurchaseLine[];
    state: PurchaseState;
    events: string[];
};

const initialOrders: PurchaseOrder[] = [
    { id: 'PO-204', supplier: 'تأمین‌کننده نمونه A', date: 'امروز · ۰۹:۴۰', lines: [{ product: 'قهوه آسیاب‌شده', quantity: 12, received: 0, returned: 0 }, { product: 'چای ممتاز', quantity: 8, received: 0, returned: 0 }], state: 'در انتظار دریافت', events: ['سفارش نمونه ایجاد شد'] },
    { id: 'PO-203', supplier: 'تأمین‌کننده نمونه B', date: 'دیروز · ۱۴:۱۰', lines: [{ product: 'ماگ سرامیکی', quantity: 10, received: 6, returned: 0 }, { product: 'بطری آب', quantity: 8, received: 2, returned: 0 }], state: 'دریافت جزئی', events: ['۸ قلم از مجموع ۱۸ قلم دریافت نمونه شد'] },
    { id: 'PO-202', supplier: 'تأمین‌کننده نمونه C', date: '۲۷ آبان', lines: [{ product: 'دفتر یادداشت', quantity: 20, received: 20, returned: 0 }], state: 'تکمیل‌شده', events: ['۲۰ قلم به‌طور کامل دریافت نمونه شد'] },
    { id: 'PO-201', supplier: 'تأمین‌کننده نمونه A', date: '۲۵ آبان', lines: [{ product: 'بسته‌بندی هدیه', quantity: 6, received: 0, returned: 0 }], state: 'لغوشده', events: ['سفارش نمونه لغو شد'] },
];

const suppliers = ['تأمین‌کننده نمونه A', 'تأمین‌کننده نمونه B', 'تأمین‌کننده نمونه C'];
const products = ['قهوه آسیاب‌شده', 'چای ممتاز', 'ماگ سرامیکی', 'بطری آب', 'دفتر یادداشت', 'بسته‌بندی هدیه'];
const states: Array<'همه' | PurchaseState> = ['همه', 'در انتظار دریافت', 'دریافت جزئی', 'تکمیل‌شده', 'لغوشده'];

function getState(lines: PurchaseLine[]): PurchaseState {
    const ordered = lines.reduce((sum, line) => sum + line.quantity, 0);
    const received = lines.reduce((sum, line) => sum + line.received, 0);
    if (received === 0) return 'در انتظار دریافت';
    if (received >= ordered) return 'تکمیل‌شده';
    return 'دریافت جزئی';
}

export default function StorePurchases() {
    const [orders, setOrders] = useState(initialOrders);
    const [query, setQuery] = useState('');
    const [state, setState] = useState<'همه' | PurchaseState>('همه');
    const [supplier, setSupplier] = useState(suppliers[0]);
    const [draftLines, setDraftLines] = useState([{ product: products[0], quantity: '5' }]);
    const [selectedId, setSelectedId] = useState<string | null>('PO-204');
    const [receiveLineIndex, setReceiveLineIndex] = useState('0');
    const [receiveQuantity, setReceiveQuantity] = useState('1');
    const [returnLineIndex, setReturnLineIndex] = useState('0');
    const [returnQuantity, setReturnQuantity] = useState('1');
    const [returnReason, setReturnReason] = useState('');
    const [nextId, setNextId] = useState(205);
    const [notice, setNotice] = useState('همه سفارش‌ها نمونه‌اند؛ دریافت و مرجوعی هیچ تغییری در موجودی واقعی ایجاد نمی‌کند.');

    const visible = useMemo(
        () => orders.filter(order =>
            (state === 'همه' || order.state === state) &&
            (!query.trim() || [order.id, order.supplier, ...order.lines.map(line => line.product)].some(value =>
                value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
            )),
        ),
        [orders, query, state],
    );
    const selected = orders.find(order => order.id === selectedId) ?? null;
    const receiveCandidate = selected?.lines[Number(receiveLineIndex)];
    const activeReceiveLineIndex = selected && receiveCandidate && receiveCandidate.received < receiveCandidate.quantity
        ? receiveLineIndex
        : String(selected?.lines.findIndex(line => line.received < line.quantity) ?? -1);
    const returnCandidate = selected?.lines[Number(returnLineIndex)];
    const activeReturnLineIndex = selected && returnCandidate && returnCandidate.received > returnCandidate.returned
        ? returnLineIndex
        : String(selected?.lines.findIndex(line => line.received > line.returned) ?? -1);

    const createOrder = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const quantities = draftLines.map(line => Number(line.quantity));
        if (draftLines.length === 0 || draftLines.some((line, index) => !line.product || !Number.isInteger(quantities[index]) || quantities[index] < 1 || quantities[index] > 10000)) {
            setNotice('برای هر قلم، کالا و تعداد صحیح مثبت وارد کنید.');
            return;
        }

        const id = `PO-${nextId}`;
        const order: PurchaseOrder = {
            id,
            supplier,
            date: 'اکنون · نمونه',
            lines: draftLines.map(line => ({ product: line.product, quantity: Number(line.quantity), received: 0, returned: 0 })),
            state: 'در انتظار دریافت',
            events: [`سفارش نمونه با ${draftLines.length} قلم در همین صفحه ایجاد شد`],
        };
        setOrders(current => [order, ...current]);
        setSelectedId(id);
        setNextId(value => value + 1);
        setDraftLines([{ product: products[0], quantity: '5' }]);
        setState('همه');
        setQuery('');
        setNotice(`سفارش نمونه ${id} فقط به فهرست محلی اضافه شد.`);
    };

    const receiveItems = () => {
        if (!selected || selected.state === 'لغوشده') return;
        const lineIndex = Number(activeReceiveLineIndex);
        const quantity = Number(receiveQuantity);
        const line = selected.lines[lineIndex];
        if (!line || !Number.isInteger(quantity) || quantity < 1 || quantity > line.quantity - line.received) {
            setNotice('تعداد دریافت باید عدد صحیح مثبت و حداکثر برابر با مقدار باقی‌مانده همان قلم باشد.');
            return;
        }

        setOrders(current => current.map(order => {
            if (order.id !== selected.id) return order;
            const lines = order.lines.map((item, index) => index === lineIndex ? { ...item, received: item.received + quantity } : item);
            return { ...order, lines, state: getState(lines), events: [...order.events, `دریافت نمونه ${quantity} واحد از «${line.product}» ثبت شد`] };
        }));
        setNotice(`دریافت نمونه برای ${selected.id} فقط در پیش‌نمایش ثبت شد؛ موجودی تغییر نکرد.`);
        setReceiveQuantity('1');
    };

    const returnItems = () => {
        if (!selected || !returnReason.trim()) {
            setNotice('برای مرجوعی نمونه، دلیل را وارد کنید.');
            return;
        }
        const lineIndex = Number(activeReturnLineIndex);
        const quantity = Number(returnQuantity);
        const line = selected.lines[lineIndex];
        if (!line || !Number.isInteger(quantity) || quantity < 1 || quantity > line.received - line.returned) {
            setNotice('تعداد مرجوعی باید عدد صحیح مثبت و حداکثر برابر با مقدار دریافت‌شده مرجوع‌نشده باشد.');
            return;
        }

        setOrders(current => current.map(order => {
            if (order.id !== selected.id) return order;
            const lines = order.lines.map((item, index) => index === lineIndex ? { ...item, returned: item.returned + quantity } : item);
            return { ...order, lines, events: [...order.events, `مرجوعی نمونه ${quantity} واحد از «${line.product}»؛ دلیل: ${returnReason.trim()}`] };
        }));
        setNotice(`مرجوعی نمونه برای ${selected.id} فقط در تاریخچه محلی ثبت شد؛ هیچ موجودی یا پرداختی تغییر نکرد.`);
        setReturnQuantity('1');
        setReturnReason('');
    };

    const resetDemo = () => {
        setOrders(initialOrders);
        setQuery('');
        setState('همه');
        setSelectedId('PO-204');
        setReceiveLineIndex('0');
        setReceiveQuantity('1');
        setReturnLineIndex('0');
        setReturnQuantity('1');
        setReturnReason('');
        setSupplier(suppliers[0]);
        setDraftLines([{ product: products[0], quantity: '5' }]);
        setNextId(205);
        setNotice('سناریوی خرید به داده نمونه اولیه بازگشت.');
    };

    return (
        <>
            <Head title="خرید و تأمین‌کنندگان | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">خرید و تأمین‌کنندگان</h1><Badge variant="outline">نمونه نمایشی</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">ساخت سفارش، دریافت مرحله‌ای و پیگیری مرجوعی خرید</p>
                    </div>
                    <Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی سناریو</Button>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    همه سفارش‌ها و اقلام ساختگی‌اند. این صفحه مبلغ یا مالیات محاسبه نمی‌کند؛ دریافت و مرجوعی فقط تاریخچه محلی را تغییر می‌دهد و موجودی، تعهد مالی یا پرداخت واقعی ایجاد نمی‌کند.
                </div>

                <Card>
                    <CardHeader><CardTitle>ایجاد سفارش خرید نمونه</CardTitle><CardDescription>تأمین‌کننده، قلم و تعداد را انتخاب کنید؛ سفارش جدید در وضعیت انتظار دریافت ساخته می‌شود.</CardDescription></CardHeader>
                    <CardContent>
                        <form onSubmit={createOrder} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <label className="grid gap-1.5 text-sm font-medium">تأمین‌کننده نمونه
                                <select value={supplier} onChange={event => setSupplier(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{suppliers.map(option => <option key={option}>{option}</option>)}</select>
                            </label>
                            <div className="grid gap-3 sm:col-span-2 xl:col-span-3">
                                <div className="flex flex-wrap items-center justify-between gap-2"><p className="text-sm font-medium">اقلام سفارش</p><Button type="button" size="sm" variant="outline" onClick={() => setDraftLines(current => [...current, { product: products[0], quantity: '1' }])}><Plus className="size-4" /> افزودن قلم</Button></div>
                                {draftLines.map((line, index) => (
                                    <div key={index} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-[1fr_150px_auto]">
                                        <label className="grid gap-1.5 text-sm font-medium">کالا
                                            <select value={line.product} onChange={event => setDraftLines(current => current.map((item, lineIndex) => lineIndex === index ? { ...item, product: event.target.value } : item))} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{products.map(option => <option key={option}>{option}</option>)}</select>
                                        </label>
                                        <label className="grid gap-1.5 text-sm font-medium">تعداد
                                            <input type="number" min="1" max="10000" step="1" required value={line.quantity} onChange={event => setDraftLines(current => current.map((item, lineIndex) => lineIndex === index ? { ...item, quantity: event.target.value } : item))} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                                        </label>
                                        <div className="flex items-end"><Button type="button" size="sm" variant="ghost" disabled={draftLines.length === 1} onClick={() => setDraftLines(current => current.filter((_, lineIndex) => lineIndex !== index))}>حذف قلم</Button></div>
                                    </div>
                                ))}
                            </div>
                            <div className="flex items-end"><Button type="submit" className="w-full"><Plus className="size-4" /> ایجاد سفارش نمونه</Button></div>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-center justify-between gap-3"><div><CardTitle>سفارش‌های خرید</CardTitle><CardDescription>{visible.length} سفارش از {orders.length} مورد نمونه</CardDescription></div></div>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div className="relative">
                            <Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <input aria-label="جست‌وجوی سفارش خرید" value={query} onChange={event => setQuery(event.target.value)} placeholder="شماره، تأمین‌کننده یا قلم کالا..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                        </div>
                        <div className="flex flex-wrap gap-2" aria-label="فیلتر وضعیت سفارش خرید">
                            {states.map(option => <Button key={option} size="sm" variant={state === option ? 'default' : 'outline'} aria-pressed={state === option} onClick={() => setState(option)}>{option}</Button>)}
                            <Button size="sm" variant="ghost" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button>
                        </div>
                        {visible.length ? (
                            <div className="grid gap-3 lg:grid-cols-2">
                                {visible.map(order => {
                                    const ordered = order.lines.reduce((sum, line) => sum + line.quantity, 0);
                                    const received = order.lines.reduce((sum, line) => sum + line.received, 0);
                                    const returned = order.lines.reduce((sum, line) => sum + line.returned, 0);
                                    return (
                                        <button key={order.id} type="button" onClick={() => setSelectedId(order.id)} aria-pressed={selectedId === order.id} className={`rounded-xl border p-4 text-right transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${selectedId === order.id ? 'border-primary bg-muted/30' : ''}`}>
                                            <div className="flex flex-wrap items-start justify-between gap-2"><div><p dir="ltr" className="text-left text-sm font-semibold">{order.id}</p><p className="mt-1 font-medium">{order.supplier}</p></div><Badge variant="outline">{order.state}</Badge></div>
                                            <p className="mt-3 text-sm text-muted-foreground">{order.lines.map(line => line.product).join('، ')}</p>
                                            <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"><span>سفارش: {ordered}</span><span>دریافت: {received}</span><span>مرجوعی: {returned}</span><span>{order.date}</span></div>
                                        </button>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">سفارشی مطابق فیلترها پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را پاک کنید یا یک سفارش نمونه بسازید.</p></div>
                        )}
                    </CardContent>
                </Card>

                {selected && (
                    <Card>
                        <CardHeader><CardTitle>جزئیات {selected.id}</CardTitle><CardDescription>{selected.supplier} · {selected.state} · تاریخ نمونه: {selected.date}</CardDescription></CardHeader>
                        <CardContent className="space-y-5">
                            <div className="overflow-x-auto rounded-lg border">
                                <table className="w-full min-w-[560px] text-sm">
                                    <thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['قلم', 'سفارش', 'دریافت‌شده', 'مرجوع‌شده', 'باقی‌مانده دریافت'].map(label => <th key={label} className="px-4 py-3 font-medium">{label}</th>)}</tr></thead>
                                    <tbody className="divide-y">{selected.lines.map(line => <tr key={line.product}><td className="px-4 py-3 font-medium">{line.product}</td><td className="px-4 py-3 tabular-nums">{line.quantity}</td><td className="px-4 py-3 tabular-nums">{line.received}</td><td className="px-4 py-3 tabular-nums">{line.returned}</td><td className="px-4 py-3 tabular-nums">{line.quantity - line.received}</td></tr>)}</tbody>
                                </table>
                            </div>

                            {selected.state !== 'لغوشده' && selected.lines.some(line => line.received < line.quantity) && (
                                <section className="rounded-xl border p-4">
                                    <h3 className="font-semibold">ثبت دریافت جزئی یا کامل</h3>
                                    <p className="mt-1 text-xs text-muted-foreground">تعداد دریافت باید از مقدار باقی‌مانده قلم بیشتر نباشد.</p>
                                    <div className="mt-3 grid gap-3 sm:grid-cols-3">
                                        <label className="grid gap-1.5 text-sm font-medium">قلم
                                            <select value={activeReceiveLineIndex} onChange={event => setReceiveLineIndex(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal">{selected.lines.map((line, index) => <option key={line.product} value={index} disabled={line.received >= line.quantity}>{line.product} · باقی‌مانده {line.quantity - line.received}</option>)}</select>
                                        </label>
                                        <label className="grid gap-1.5 text-sm font-medium">تعداد دریافت
                                            <input type="number" min="1" step="1" value={receiveQuantity} onChange={event => setReceiveQuantity(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" />
                                        </label>
                                        <div className="flex items-end"><Button className="w-full" onClick={receiveItems}><PackageCheck className="size-4" /> ثبت دریافت نمونه</Button></div>
                                    </div>
                                </section>
                            )}

                            {selected.lines.some(line => line.received > line.returned) && (
                                <section className="rounded-xl border p-4">
                                    <h3 className="font-semibold">ثبت مرجوعی خرید نمونه</h3>
                                    <p className="mt-1 text-xs text-muted-foreground">مرجوعی فقط از تعداد دریافت‌شده و مرجوع‌نشده مجاز است؛ اثر انبار و مالی اعمال نمی‌شود.</p>
                                    <div className="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                        <label className="grid gap-1.5 text-sm font-medium">قلم
                                            <select value={activeReturnLineIndex} onChange={event => setReturnLineIndex(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal">{selected.lines.map((line, index) => <option key={line.product} value={index} disabled={line.received <= line.returned}>{line.product} · قابل مرجوعی {line.received - line.returned}</option>)}</select>
                                        </label>
                                        <label className="grid gap-1.5 text-sm font-medium">تعداد مرجوعی
                                            <input type="number" min="1" step="1" value={returnQuantity} onChange={event => setReturnQuantity(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" />
                                        </label>
                                        <label className="grid gap-1.5 text-sm font-medium sm:col-span-2">دلیل مرجوعی
                                            <input value={returnReason} onChange={event => setReturnReason(event.target.value)} maxLength={200} placeholder="مثلاً مغایرت کالای نمونه" className="h-10 rounded-md border bg-background px-3 font-normal" />
                                        </label>
                                    </div>
                                    <Button className="mt-3" variant="outline" disabled={!returnReason.trim()} onClick={returnItems}><ArrowDownToLine className="size-4" /> ثبت مرجوعی نمونه</Button>
                                </section>
                            )}

                            <section>
                                <h3 className="font-semibold">تاریخچه سفارش و دریافت</h3>
                                <ol className="mt-2 space-y-2 border-r pr-4 text-sm text-muted-foreground">{selected.events.map((event, index) => <li key={index} className="relative"><span className="absolute -right-[21px] top-1.5 size-2 rounded-full bg-muted-foreground" />{event}</li>)}</ol>
                            </section>
                        </CardContent>
                    </Card>
                )}

                <p className="rounded-lg bg-muted/40 p-3 text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">در اتصال واقعی، دریافت/مرجوعی باید در تراکنش اتمیک با قفل یا revision، کلید idempotency، مجوز مستقل و audit انجام شود. Tenant، Workspace و Branch فقط از context معتبر سمت سرور استخراج می‌شوند.</p>
            </main>
        </>
    );
}
