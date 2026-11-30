import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { ChefHat, Clock3, Filter, Plus, RefreshCw, Search, Play, CheckCheck, CircleCheck, X, Split } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type OrderState = 'ثبت‌شده' | 'تأییدشده' | 'در حال آماده‌سازی' | 'آماده تحویل' | 'تکمیل‌شده' | 'لغوشده';
type Order = {
    id: string;
    channel: string;
    destination: string;
    items: string;
    note: string;
    elapsed: string;
    state: OrderState;
    splitFrom?: string;
};
type PendingSplit = { orderId: string; item: string } | null;

const sampleOrders: Order[] = [
    { id: 'R-208', channel: 'سالن', destination: 'میز ۴', items: '۲ لاته، ۱ چیزکیک', note: 'شیر بدون لاکتوز', elapsed: '۱۲ دقیقه', state: 'در حال آماده‌سازی' },
    { id: 'R-207', channel: 'بیرون‌بر', destination: 'تحویل حضوری', items: '۱ اسپرسو، ۲ کروسان', note: 'بدون شکر', elapsed: '۸ دقیقه', state: 'آماده تحویل' },
    { id: 'R-206', channel: 'سالن', destination: 'میز ۷', items: '۱ سالاد، ۱ پاستا', note: 'سس جداگانه', elapsed: '۳ دقیقه', state: 'ثبت‌شده' },
    { id: 'R-205', channel: 'ارسال', destination: 'پیک نمونه', items: '۲ برگر، ۲ نوشابه', note: 'تماس پیش از تحویل', elapsed: '۱۷ دقیقه', state: 'تأییدشده' },
    { id: 'R-204', channel: 'سالن', destination: 'میز ۲', items: '۲ چای، ۱ کیک', note: '—', elapsed: '۲۵ دقیقه', state: 'تکمیل‌شده' },
    { id: 'R-203', channel: 'بیرون‌بر', destination: 'تحویل حضوری', items: '۱ آمریکانو', note: '—', elapsed: '۳۱ دقیقه', state: 'لغوشده' },
];

const states: Array<'همه' | OrderState> = ['همه', 'ثبت‌شده', 'تأییدشده', 'در حال آماده‌سازی', 'آماده تحویل', 'تکمیل‌شده', 'لغوشده'];
const nextState: Partial<Record<OrderState, OrderState>> = {
    'ثبت‌شده': 'در حال آماده‌سازی',
    'تأییدشده': 'در حال آماده‌سازی',
    'در حال آماده‌سازی': 'آماده تحویل',
    'آماده تحویل': 'تکمیل‌شده',
};

function nextAction(state: OrderState) {
    if (state === 'ثبت‌شده' || state === 'تأییدشده') return { label: 'شروع آماده‌سازی', icon: Play };
    if (state === 'در حال آماده‌سازی') return { label: 'آماده تحویل', icon: CheckCheck };
    if (state === 'آماده تحویل') return { label: 'تکمیل سفارش', icon: CircleCheck };
    return null;
}

function splitLines(value: string) {
    return value.split(/[،,]/).map(item => item.trim()).filter(Boolean);
}

export default function RestaurantOrders() {
    const [orders, setOrders] = useState(sampleOrders);
    const [state, setState] = useState<'همه' | OrderState>('همه');
    const [query, setQuery] = useState('');
    const [channel, setChannel] = useState('همه کانال‌ها');
    const [pendingCancel, setPendingCancel] = useState<string | null>(null);
    const [showCreate, setShowCreate] = useState(false);
    const [draftChannel, setDraftChannel] = useState('سالن');
    const [draftDestination, setDraftDestination] = useState('میز ۸');
    const [draftItems, setDraftItems] = useState('');
    const [draftNote, setDraftNote] = useState('');
    const [nextId, setNextId] = useState(209);
    const [splitOrderId, setSplitOrderId] = useState<string | null>(null);
    const [splitChoice, setSplitChoice] = useState('');
    const [pendingSplit, setPendingSplit] = useState<PendingSplit>(null);
    const [notice, setNotice] = useState('سفارش‌ها و تغییر وضعیت‌ها فقط در پیش‌نمایش همین صفحه انجام می‌شوند.');

    const visible = useMemo(() => orders.filter(order =>
        (state === 'همه' || order.state === state) &&
        (channel === 'همه کانال‌ها' || order.channel === channel) &&
        (!query.trim() || [order.id, order.destination, order.items].some(value => value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()))),
    ), [orders, state, channel, query]);

    const advanceOrder = (orderId: string) => {
        const currentOrder = orders.find(order => order.id === orderId);
        const next = currentOrder ? nextState[currentOrder.state] : undefined;
        if (!next) return;
        setOrders(current => current.map(order => order.id === orderId ? { ...order, state: next } : order));
        setNotice('وضعیت نمونه سفارش ' + orderId + ' به «' + next + '» تغییر کرد.');
    };

    const cancelOrder = (orderId: string) => {
        setOrders(current => current.map(order => order.id === orderId ? { ...order, state: 'لغوشده' } : order));
        setPendingCancel(null);
        setNotice('سفارش نمونه ' + orderId + ' در پیش‌نمایش لغو شد؛ هیچ پیام یا درخواست سروری ارسال نشد.');
    };

    const createOrder = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!draftDestination.trim() || !draftItems.trim()) {
            setNotice('مقصد/میز و حداقل یک قلم سفارش نمونه را وارد کنید.');
            return;
        }
        const id = 'R-' + nextId;
        const order: Order = {
            id,
            channel: draftChannel,
            destination: draftDestination.trim(),
            items: draftItems.trim(),
            note: draftNote.trim() || '—',
            elapsed: 'اکنون · نمونه',
            state: 'ثبت‌شده',
        };
        setOrders(current => [order, ...current]);
        setNextId(value => value + 1);
        setDraftDestination(draftChannel === 'سالن' ? 'میز ۸' : draftChannel === 'بیرون‌بر' ? 'تحویل حضوری' : 'پیک نمونه');
        setDraftItems('');
        setDraftNote('');
        setShowCreate(false);
        setState('همه');
        setChannel('همه کانال‌ها');
        setQuery('');
        setNotice('سفارش نمونه ' + id + ' به صف محلی افزوده شد؛ چاپ، ارسال به آشپزخانه یا تخصیص پیک انجام نشد.');
    };

    const prepareSplit = (order: Order) => {
        if (order.state !== 'ثبت‌شده' && order.state !== 'تأییدشده') {
            setNotice('تفکیک فقط برای سفارش نمونه‌ای که هنوز آماده‌سازی آن شروع نشده مجاز است.');
            return;
        }
        const lines = splitLines(order.items);
        if (lines.length < 2) {
            setNotice('برای تفکیک نمونه، سفارش باید دست‌کم دو قلم جداشده داشته باشد.');
            return;
        }
        setSplitOrderId(order.id);
        setSplitChoice(lines[0]);
        setPendingSplit(null);
    };

    const reviewSplit = (order: Order) => {
        const lines = splitLines(order.items);
        if (lines.length < 2 || !lines.includes(splitChoice)) {
            setNotice('برای تفکیک، یک قلم معتبر از سفارش انتخاب کنید.');
            return;
        }
        setPendingSplit({ orderId: order.id, item: splitChoice });
    };

    const confirmSplit = () => {
        if (!pendingSplit) return;
        const order = orders.find(item => item.id === pendingSplit.orderId);
        if (!order || (order.state !== 'ثبت‌شده' && order.state !== 'تأییدشده')) {
            setNotice('وضعیت سفارش تغییر کرده است؛ تفکیک نمونه انجام نشد.');
            setPendingSplit(null);
            setSplitOrderId(null);
            return;
        }
        const lines = splitLines(order.items);
        if (!lines.includes(pendingSplit.item) || lines.length < 2) {
            setNotice('اقلام سفارش برای تفکیک معتبر نیستند.');
            setPendingSplit(null);
            setSplitOrderId(null);
            return;
        }
        const remainingLines = lines.filter((item, index) => index !== lines.indexOf(pendingSplit.item));
        const childId = 'R-' + nextId;
        const child: Order = {
            ...order,
            id: childId,
            items: pendingSplit.item,
            note: order.note,
            elapsed: 'اکنون · تفکیک نمونه',
            state: 'ثبت‌شده',
            splitFrom: order.id,
        };
        setOrders(current => [
            child,
            ...current.map(item => item.id === order.id ? { ...item, items: remainingLines.join('، ') } : item),
        ]);
        setNextId(value => value + 1);
        setPendingSplit(null);
        setSplitOrderId(null);
        setNotice('قلم انتخاب‌شده به سفارش نمونه ' + childId + ' جدا شد؛ هر دو سفارش فقط در حافظه صفحه باقی می‌مانند.');
    };

    const resetDemo = () => {
        setOrders(sampleOrders);
        setState('همه');
        setQuery('');
        setChannel('همه کانال‌ها');
        setPendingCancel(null);
        setShowCreate(false);
        setDraftChannel('سالن');
        setDraftDestination('میز ۸');
        setDraftItems('');
        setDraftNote('');
        setNextId(209);
        setSplitOrderId(null);
        setSplitChoice('');
        setPendingSplit(null);
        setNotice('صف سفارش‌ها به داده نمونه اولیه بازگشت.');
    };

    return (
        <>
            <Head title="سفارش‌ها و آشپزخانه | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-bold">سفارش‌ها و صف آماده‌سازی</h1>
                            <Badge variant="outline">نمونه نمایشی</Badge>
                        </div>
                        <p className="mt-2 text-sm text-muted-foreground">ثبت سفارش سالن/بیرون‌بر/ارسال، تفکیک اقلام و مدیریت صف آماده‌سازی</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" onClick={resetDemo}><RefreshCw className="size-4" /> بازنشانی نمونه</Button>
                        <Button onClick={() => setShowCreate(value => !value)}><Plus className="size-4" /> سفارش جدید</Button>
                    </div>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    سفارش‌ها، زمان‌ها و اقلام ساختگی هستند. ثبت و تفکیک فقط در حافظه همین صفحه انجام می‌شود؛ هیچ پیامی به آشپزخانه، مشتری یا پیک ارسال نمی‌شود و با بارگذاری مجدد صفحه از بین می‌رود.
                </div>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="خلاصه سفارش‌های نمونه">
                    {['ثبت‌شده', 'در حال آماده‌سازی', 'آماده تحویل', 'تکمیل‌شده'].map(s => (
                        <Card key={s}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{s}</p><p className="mt-1 text-2xl font-bold tabular-nums">{orders.filter(order => order.state === s).length}</p><p className="text-xs text-muted-foreground">سفارش نمونه</p></CardContent></Card>
                    ))}
                </section>

                {showCreate ? <Card>
                    <CardHeader><CardTitle>ثبت سفارش جدید نمونه</CardTitle><CardDescription>کانال سفارش، مقصد، اقلام و یادداشت را وارد کنید؛ سفارش در صف محلی با وضعیت ثبت‌شده قرار می‌گیرد.</CardDescription></CardHeader>
                    <CardContent>
                        <form onSubmit={createOrder} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <label className="grid gap-1.5 text-sm font-medium">کانال سفارش
                                <select value={draftChannel} onChange={event => {
                                    const value = event.target.value;
                                    setDraftChannel(value);
                                    setDraftDestination(value === 'سالن' ? 'میز ۸' : value === 'بیرون‌بر' ? 'تحویل حضوری' : 'پیک نمونه');
                                }} className="h-10 rounded-md border bg-background px-3 font-normal"><option>سالن</option><option>بیرون‌بر</option><option>ارسال</option></select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">مقصد / میز
                                <input required maxLength={80} value={draftDestination} onChange={event => setDraftDestination(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium sm:col-span-2">اقلام سفارش (با ویرگول جدا کنید)
                                <input required maxLength={240} value={draftItems} onChange={event => setDraftItems(event.target.value)} placeholder="مثلاً ۲ لاته، ۱ چیزکیک" className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium sm:col-span-2 xl:col-span-3">یادداشت آشپزخانه (اختیاری)
                                <input maxLength={180} value={draftNote} onChange={event => setDraftNote(event.target.value)} placeholder="یادداشت نمونه..." className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                            <div className="flex items-end justify-end gap-2"><Button type="button" variant="outline" onClick={() => setShowCreate(false)}>انصراف</Button><Button type="submit">افزودن سفارش نمونه</Button></div>
                        </form>
                    </CardContent>
                </Card> : null}

                <Card>
                    <CardHeader><CardTitle>جست‌وجو و فیلتر</CardTitle><CardDescription>شماره سفارش، مقصد، اقلام یا کانال ثبت را پیدا کنید.</CardDescription></CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-2">
                        <div className="relative">
                            <Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <input aria-label="جست‌وجوی سفارش" value={query} onChange={event => setQuery(event.target.value)} placeholder="شماره، میز یا قلم سفارش..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                        </div>
                        <select aria-label="فیلتر کانال سفارش" value={channel} onChange={event => setChannel(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                            <option>همه کانال‌ها</option><option>سالن</option><option>بیرون‌بر</option><option>ارسال</option>
                        </select>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div><CardTitle>تابلوی سفارش‌ها</CardTitle><CardDescription>{visible.length} سفارش از {orders.length} نمونه</CardDescription></div>
                            <Button variant="ghost" size="sm" onClick={() => { setState('همه'); setChannel('همه کانال‌ها'); setQuery(''); }}><Filter className="size-4" /> پاک‌کردن فیلترها</Button>
                        </div>
                        <div className="flex flex-wrap gap-2 pt-2" aria-label="فیلتر وضعیت سفارش">
                            {states.map(s => <Button key={s} size="sm" variant={state === s ? 'default' : 'outline'} aria-pressed={state === s} onClick={() => setState(s)}>{s}</Button>)}
                        </div>
                    </CardHeader>
                    <CardContent>
                        {visible.length === 0 ? (
                            <div className="rounded-lg border border-dashed p-10 text-center">
                                <ChefHat className="mx-auto size-8 text-muted-foreground" />
                                <p className="mt-3 font-medium">سفارشی مطابق فیلترها نیست</p>
                                <p className="mt-1 text-sm text-muted-foreground">فیلترها را پاک کنید یا سفارش نمونه جدید بسازید.</p>
                            </div>
                        ) : (
                            <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                {visible.map(order => {
                                    const action = nextAction(order.state);
                                    const ActionIcon = action?.icon;
                                    const lines = splitLines(order.items);
                                    return (
                                        <article key={order.id} className="rounded-xl border p-4">
                                            <div className="flex items-center justify-between gap-2"><span dir="ltr" className="font-semibold">{order.id}</span><Badge variant="outline">{order.channel}</Badge></div>
                                            <p className="mt-3 font-medium">{order.destination}</p>
                                            <p className="mt-1 text-sm text-muted-foreground">{order.items}</p>
                                            {order.splitFrom ? <p className="mt-1 text-xs text-muted-foreground">تفکیک‌شده از {order.splitFrom}</p> : null}
                                            <div className="mt-3 rounded-lg bg-muted/50 p-3 text-sm"><span className="text-muted-foreground">یادداشت آشپزخانه: </span>{order.note}</div>
                                            <div className="mt-3 flex items-center justify-between gap-2"><Badge>{order.state}</Badge><span className="flex items-center gap-1 text-xs text-muted-foreground"><Clock3 className="size-3.5" />{order.elapsed}</span></div>
                                            {pendingCancel === order.id ? (
                                                <div className="mt-4 rounded-lg border border-destructive/40 bg-destructive/5 p-3" role="group" aria-label={'تأیید لغو سفارش ' + order.id}>
                                                    <p className="text-sm font-medium">لغو این سفارش نمونه را تأیید می‌کنید؟</p>
                                                    <div className="mt-3 flex gap-2"><Button size="sm" variant="destructive" onClick={() => cancelOrder(order.id)}>تأیید لغو</Button><Button size="sm" variant="outline" onClick={() => setPendingCancel(null)}>انصراف</Button></div>
                                                </div>
                                            ) : (
                                                <div className="mt-4 flex flex-wrap gap-2">
                                                    {action && <Button className="flex-1" size="sm" onClick={() => advanceOrder(order.id)}>{ActionIcon && <ActionIcon className="size-4" />}{action.label}</Button>}
                                                    {(order.state === 'ثبت‌شده' || order.state === 'تأییدشده') && lines.length > 1 ? <Button size="sm" variant="outline" onClick={() => prepareSplit(order)}><Split className="size-4" /> تفکیک</Button> : null}
                                                    {(order.state === 'ثبت‌شده' || order.state === 'تأییدشده') && <Button size="sm" variant="outline" onClick={() => setPendingCancel(order.id)}><X className="size-4" /> لغو</Button>}
                                                    {!action && <span className="flex-1 self-center text-center text-xs text-muted-foreground">{order.state === 'تکمیل‌شده' ? 'این سفارش تکمیل شده است' : 'این سفارش لغو شده است'}</span>}
                                                </div>
                                            )}
                                            {splitOrderId === order.id && !pendingSplit ? <div className="mt-3 space-y-2 rounded-lg border border-dashed p-3">
                                                <label className="grid gap-1 text-xs font-medium">قلمی که به سفارش جداگانه منتقل شود
                                                    <select value={splitChoice} onChange={event => setSplitChoice(event.target.value)} className="h-9 rounded-md border bg-background px-3 text-sm">{lines.map((line, index) => <option key={index} value={line}>{line}</option>)}</select>
                                                </label>
                                                <div className="flex flex-wrap justify-end gap-2"><Button size="sm" variant="outline" onClick={() => setSplitOrderId(null)}>انصراف</Button><Button size="sm" onClick={() => reviewSplit(order)}>بازبینی تفکیک</Button></div>
                                            </div> : null}
                                            {pendingSplit?.orderId === order.id ? <div className="mt-3 rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید تفکیک سفارش">
                                                <p className="text-sm font-medium">قلم «{pendingSplit.item}» به سفارش مستقل منتقل شود؟</p>
                                                <p className="mt-1 text-xs text-muted-foreground">سفارش اصلی باقی اقلام را نگه می‌دارد؛ هر دو سفارش با وضعیت ثبت‌شده نمونه باقی می‌مانند.</p>
                                                <div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmSplit}>تأیید تفکیک نمونه</Button><Button size="sm" variant="outline" onClick={() => setPendingSplit(null)}>انصراف</Button></div>
                                            </div> : null}
                                        </article>
                                    );
                                })}
                            </div>
                        )}
                    </CardContent>
                </Card>
                <p className="rounded-lg bg-muted/40 p-3 text-xs leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">در اتصال واقعی، ایجاد، تفکیک و انتقال وضعیت باید با کنترل مجوز، revision سفارش، تعارض هم‌زمانی، idempotency، ثبت رویداد و محدوده Tenant/Workspace/Branch در سمت سرور انجام شود.</p>
            </main>
        </>
    );
}
