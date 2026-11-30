import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { ArrowDownLeft, ArrowUpRight, Plus, Search, Warehouse } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type MovementKind = 'ورود خرید' | 'فروش' | 'انتقال' | 'تعدیل';
type Movement = { id: string; item: string; location: string; kind: MovementKind; quantity: string; date: string; reference: string; reason: string; status: 'ثبت نمونه' | 'پیش‌نویس' };
type MovementDraft = Omit<Movement, 'id' | 'date' | 'reference' | 'status'> | null;

const initialMovements: Movement[] = [
    { id: 'MV-104', item: 'قهوه آسیاب‌شده', location: 'انبار اصلی', kind: 'ورود خرید', quantity: '+۲۴ بسته', date: 'امروز · ۰۹:۴۰', reference: 'PO-204', reason: 'دریافت خرید نمونه', status: 'ثبت نمونه' },
    { id: 'MV-103', item: 'ماگ سرامیکی', location: 'شعبه مرکزی', kind: 'فروش', quantity: '−۳ عدد', date: 'امروز · ۰۹:۱۵', reference: 'SO-891', reason: 'تحویل فروش نمونه', status: 'ثبت نمونه' },
    { id: 'MV-102', item: 'چای ممتاز', location: 'انبار اصلی ← شعبه غرب', kind: 'انتقال', quantity: '−۶ بسته', date: 'دیروز · ۱۷:۲۰', reference: 'TR-018', reason: 'انتقال نمونه', status: 'ثبت نمونه' },
    { id: 'MV-101', item: 'بطری آب', location: 'انبار اصلی', kind: 'تعدیل', quantity: '+۲ عدد', date: 'دیروز · ۱۵:۰۵', reference: 'ADJ-011', reason: 'شمارش نمونه', status: 'ثبت نمونه' },
];

const products = ['قهوه آسیاب‌شده', 'ماگ سرامیکی', 'دفتر یادداشت', 'چای ممتاز', 'بطری آب'];
const warehouses = ['انبار اصلی', 'شعبه مرکزی', 'شعبه غرب'];
const kinds = ['همه', 'ورود خرید', 'فروش', 'انتقال', 'تعدیل'] as const;

export default function StoreInventory() {
    const [movements, setMovements] = useState(initialMovements);
    const [kind, setKind] = useState<typeof kinds[number]>('همه');
    const [query, setQuery] = useState('');
    const [warehouse, setWarehouse] = useState('همه محل‌ها');
    const [showForm, setShowForm] = useState(false);
    const [product, setProduct] = useState(products[0]);
    const [movementKind, setMovementKind] = useState<MovementKind>('انتقال');
    const [quantity, setQuantity] = useState('1');
    const [source, setSource] = useState(warehouses[0]);
    const [destination, setDestination] = useState(warehouses[1]);
    const [adjustmentDirection, setAdjustmentDirection] = useState<'افزایش' | 'کاهش'>('افزایش');
    const [reason, setReason] = useState('');
    const [pending, setPending] = useState<MovementDraft>(null);
    const [notice, setNotice] = useState('گردش‌ها ساختگی‌اند؛ هیچ مانده یا موجودی قابل فروش محاسبه و تغییر داده نمی‌شود.');
    const [nextId, setNextId] = useState(105);

    const rows = useMemo(() => movements.filter(row =>
        (kind === 'همه' || row.kind === kind) &&
        (warehouse === 'همه محل‌ها' || row.location.includes(warehouse)) &&
        (!query.trim() || [row.id, row.item, row.reference, row.location, row.reason].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [movements, kind, query, warehouse]);

    const prepareMovement = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const amount = Number(quantity);
        if (!Number.isInteger(amount) || amount < 1 || amount > 10000 || !reason.trim()) {
            setNotice('تعداد باید عدد صحیح مثبت و حداکثر ۱۰۰۰۰ باشد و دلیل گردش نیز لازم است.');
            return;
        }
        if (movementKind === 'انتقال' && source === destination) {
            setNotice('انبار مبدأ و مقصد انتقال باید متفاوت باشند.');
            return;
        }
        const isOutgoing = movementKind === 'انتقال' || movementKind === 'فروش'
            || (movementKind === 'تعدیل' && adjustmentDirection === 'کاهش');
        const signed = (isOutgoing ? '−' : '+') + amount;
        const unit = product === 'قهوه آسیاب‌شده' || product === 'چای ممتاز' ? 'بسته' : 'عدد';
        const location = movementKind === 'انتقال' ? source + ' ← ' + destination : movementKind === 'فروش' ? 'شعبه مرکزی' : movementKind === 'ورود خرید' ? destination : source;
        const finalKind: MovementKind = movementKind === 'تعدیل' ? 'تعدیل' : movementKind;
        setPending({
            item: product,
            location,
            kind: finalKind,
            quantity: signed + ' ' + unit,
            reason: reason.trim(),
        });
        setNotice('پیش‌نویس گردش آماده بازبینی است؛ هنوز به فهرست اضافه نشده است.');
    };

    const confirmMovement = () => {
        if (!pending) return;
        const row: Movement = {
            ...pending,
            id: 'MV-' + nextId,
            date: 'اکنون · نمونه',
            reference: 'LOCAL-' + nextId,
            status: 'ثبت نمونه',
        };
        setMovements(current => [row, ...current]);
        setNextId(value => value + 1);
        setPending(null);
        setReason('');
        setQuantity('1');
        setShowForm(false);
        setKind('همه');
        setWarehouse('همه محل‌ها');
        setQuery('');
        setNotice('گردش نمونه به فهرست محلی اضافه شد؛ هیچ موجودی واقعی تغییر نکرد.');
    };

    const resetDemo = () => {
        setMovements(initialMovements);
        setKind('همه');
        setQuery('');
        setWarehouse('همه محل‌ها');
        setShowForm(false);
        setProduct(products[0]);
        setMovementKind('انتقال');
        setQuantity('1');
        setSource(warehouses[0]);
        setDestination(warehouses[1]);
        setAdjustmentDirection('افزایش');
        setReason('');
        setPending(null);
        setNextId(105);
        setNotice('گردش انبار به داده نمونه اولیه بازگشت.');
    };

    return (
        <>
            <Head title="موجودی و گردش انبار | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">موجودی و گردش انبار</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">گردش‌های نمونه، محل نگهداری و ثبت پیش‌نویس انتقال یا تعدیل</p></div>
                    <div className="flex flex-wrap gap-2"><Button variant="outline" onClick={resetDemo}>بازنشانی نمونه</Button><Button onClick={() => { setShowForm(value => !value); setPending(null); }}><Plus className="size-4" /> گردش جدید</Button></div>
                </header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">مقادیر و گردش‌ها ساختگی‌اند. این صفحه دفتر موجودی نیست و مانده، رزرو، موجودی در راه یا موجودی قابل فروش را محاسبه و تغییر نمی‌دهد.</div>
                <section className="grid gap-3 sm:grid-cols-3">
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">انبارهای نمونه</p><p className="mt-1 text-2xl font-bold">۳</p><p className="text-xs text-muted-foreground">دو شعبه و یک انبار مرکزی</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">اقلام کم‌موجودی</p><p className="mt-1 text-2xl font-bold">۷</p><p className="text-xs text-muted-foreground">عدد نمونه؛ آستانه تعریف نشده</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">گردش‌های امروز</p><p className="mt-1 text-2xl font-bold">{movements.filter(row => row.date.startsWith('امروز') || row.date.startsWith('اکنون')).length}</p><p className="text-xs text-muted-foreground">رویداد نمونه</p></CardContent></Card>
                </section>

                {showForm ? <Card><CardHeader><CardTitle>ثبت گردش نمونه</CardTitle><CardDescription>انتقال و تعدیل ابتدا پیش‌نویس می‌شوند و فقط پس از تأیید به فهرست محلی می‌روند.</CardDescription></CardHeader><CardContent>
                    <form onSubmit={prepareMovement} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <label className="grid gap-1.5 text-sm font-medium">نوع گردش
                            <select value={movementKind} onChange={event => setMovementKind(event.target.value as MovementKind)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>انتقال</option><option>ورود خرید</option><option>فروش</option><option>تعدیل</option></select>
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">کالا
                            <select value={product} onChange={event => setProduct(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{products.map(value => <option key={value}>{value}</option>)}</select>
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">تعداد
                            <input type="number" min="1" max="10000" step="1" required value={quantity} onChange={event => setQuantity(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                        </label>
                        {movementKind === 'انتقال' ? <>
                            <label className="grid gap-1.5 text-sm font-medium">انبار مبدأ
                                <select value={source} onChange={event => setSource(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{warehouses.map(value => <option key={value}>{value}</option>)}</select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">انبار مقصد
                                <select value={destination} onChange={event => setDestination(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{warehouses.map(value => <option key={value}>{value}</option>)}</select>
                            </label>
                        </> : movementKind === 'تعدیل' ? <>
                            <label className="grid gap-1.5 text-sm font-medium">انبار
                                <select value={source} onChange={event => setSource(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{warehouses.map(value => <option key={value}>{value}</option>)}</select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">جهت تعدیل
                                <select value={adjustmentDirection} onChange={event => setAdjustmentDirection(event.target.value as 'افزایش' | 'کاهش')} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>افزایش</option><option>کاهش</option></select>
                            </label>
                        </> : <label className="grid gap-1.5 text-sm font-medium">انبار مقصد
                            <select value={destination} onChange={event => setDestination(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{warehouses.map(value => <option key={value}>{value}</option>)}</select>
                        </label>}
                        <label className="grid gap-1.5 text-sm font-medium sm:col-span-2 xl:col-span-4">دلیل گردش
                            <input required maxLength={240} value={reason} onChange={event => setReason(event.target.value)} placeholder="شرح دلیل ورود، خروج، انتقال یا شمارش..." className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                        </label>
                        <div className="flex flex-wrap justify-end gap-2 sm:col-span-2 xl:col-span-4"><Button type="button" variant="outline" onClick={() => { setShowForm(false); setPending(null); }}>انصراف</Button><Button type="submit">بازبینی گردش</Button></div>
                    </form>
                </CardContent></Card> : null}

                {pending ? <Card className="border-primary/40"><CardHeader><CardTitle>بازبینی گردش</CardTitle><CardDescription>قبل از افزودن به تاریخچه نمونه، مسیر و مقدار را کنترل کنید.</CardDescription></CardHeader><CardContent className="space-y-3">
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4 text-sm">
                        <div><p className="text-muted-foreground">کالا</p><p className="font-medium">{pending.item}</p></div>
                        <div><p className="text-muted-foreground">نوع</p><p className="font-medium">{pending.kind}</p></div>
                        <div><p className="text-muted-foreground">مقدار</p><p className="font-medium">{pending.quantity}</p></div>
                        <div><p className="text-muted-foreground">محل / مسیر</p><p className="font-medium">{pending.location}</p></div>
                        <div className="sm:col-span-2 xl:col-span-4"><p className="text-muted-foreground">دلیل</p><p className="font-medium">{pending.reason}</p></div>
                    </div>
                    <div className="flex flex-wrap justify-end gap-2"><Button variant="outline" onClick={() => setPending(null)}>لغو پیش‌نویس</Button><Button onClick={confirmMovement}>تأیید گردش نمونه</Button></div>
                </CardContent></Card> : null}

                <Card><CardHeader><CardTitle>گردش موجودی</CardTitle><CardDescription>جست‌وجو در کالا، محل، شناسه رویداد یا سند مرجع</CardDescription></CardHeader><CardContent className="space-y-3">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی گردش" value={query} onChange={event => setQuery(event.target.value)} placeholder="جست‌وجو..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                        <select aria-label="فیلتر محل" value={warehouse} onChange={event => setWarehouse(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>همه محل‌ها</option>{warehouses.map(value => <option key={value}>{value}</option>)}</select>
                    </div>
                    <div className="flex flex-wrap gap-2">{kinds.map(value => <Button key={value} size="sm" variant={kind === value ? 'default' : 'outline'} aria-pressed={kind === value} onClick={() => setKind(value)}>{value}</Button>)}</div>
                    {rows.length ? <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[780px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['رویداد', 'کالا', 'محل', 'نوع', 'مقدار نمونه', 'زمان', 'سند مرجع', 'وضعیت'].map(value => <th key={value} className="px-4 py-3 font-medium">{value}</th>)}</tr></thead><tbody className="divide-y">{rows.map(row => <tr key={row.id}><td dir="ltr" className="px-4 py-3 text-right">{row.id}</td><td className="px-4 py-3 font-medium">{row.item}</td><td className="px-4 py-3">{row.location}</td><td className="px-4 py-3"><Badge variant="outline">{row.kind}</Badge></td><td className="px-4 py-3"><span className="inline-flex items-center gap-1">{row.quantity.startsWith('+') ? <ArrowDownLeft className="size-4" /> : <ArrowUpRight className="size-4" />}{row.quantity}</span></td><td className="px-4 py-3">{row.date}</td><td dir="ltr" className="px-4 py-3 text-right">{row.reference}</td><td className="px-4 py-3"><Badge variant="outline">{row.status}</Badge></td></tr>)}</tbody></table></div> :
                        <div className="rounded-lg border border-dashed p-8 text-center"><Warehouse className="mx-auto size-7 text-muted-foreground" /><p className="mt-2 font-medium">گردشی پیدا نشد</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را تغییر دهید یا گردش نمونه بسازید.</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setKind('همه'); setQuery(''); setWarehouse('همه محل‌ها'); }}>پاک‌کردن فیلترها</Button></div>}
                </CardContent></Card>
                <p className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">انتقال و تعدیل واقعی نیازمند بررسی موجودی قابل انتقال، واحد، انبار مجاز، revision، idempotency، تراکنش اتمیک و audit در محدوده Tenant/Workspace/Branch است.</p>
            </main>
        </>
    );
}
