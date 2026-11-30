import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ChefHat, Clock3, Filter, RefreshCw, Search } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type OrderState = 'ثبت‌شده' | 'تأییدشده' | 'در حال آماده‌سازی' | 'آماده تحویل' | 'تکمیل‌شده' | 'لغوشده';
type Order = { id: string; channel: string; destination: string; items: string; note: string; elapsed: string; state: OrderState };
const sampleOrders: Order[] = [
    { id: 'R-208', channel: 'سالن', destination: 'میز ۴', items: '۲ لاته، ۱ چیزکیک', note: 'شیر بدون لاکتوز', elapsed: '۱۲ دقیقه', state: 'در حال آماده‌سازی' },
    { id: 'R-207', channel: 'بیرون‌بر', destination: 'تحویل حضوری', items: '۱ اسپرسو، ۲ کروسان', note: 'بدون شکر', elapsed: '۸ دقیقه', state: 'آماده تحویل' },
    { id: 'R-206', channel: 'سالن', destination: 'میز ۷', items: '۱ سالاد، ۱ پاستا', note: 'سس جداگانه', elapsed: '۳ دقیقه', state: 'ثبت‌شده' },
    { id: 'R-205', channel: 'ارسال', destination: 'پیک نمونه', items: '۲ برگر، ۲ نوشابه', note: 'تماس پیش از تحویل', elapsed: '۱۷ دقیقه', state: 'تأییدشده' },
    { id: 'R-204', channel: 'سالن', destination: 'میز ۲', items: '۲ چای، ۱ کیک', note: '—', elapsed: '۲۵ دقیقه', state: 'تکمیل‌شده' },
    { id: 'R-203', channel: 'بیرون‌بر', destination: 'تحویل حضوری', items: '۱ آمریکانو', note: '—', elapsed: '۳۱ دقیقه', state: 'لغوشده' },
];

const states: Array<'همه' | OrderState> = ['همه', 'ثبت‌شده', 'تأییدشده', 'در حال آماده‌سازی', 'آماده تحویل', 'تکمیل‌شده', 'لغوشده'];

export default function RestaurantOrders() {
    const [state, setState] = useState<'همه' | OrderState>('همه');
    const [query, setQuery] = useState('');
    const [channel, setChannel] = useState('همه کانال‌ها');
    const visible = useMemo(() => sampleOrders.filter(order =>
        (state === 'همه' || order.state === state) &&
        (channel === 'همه کانال‌ها' || order.channel === channel) &&
        (!query.trim() || [order.id, order.destination, order.items].some(value => value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()))),
    ), [state, channel, query]);

    return (
        <>
            <Head title="سفارش‌ها و آشپزخانه | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">سفارش‌ها و صف آماده‌سازی</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">نمای تفکیک‌شده سفارش‌های سالن، بیرون‌بر و ارسال</p></div><Button variant="outline" disabled><RefreshCw className="size-4" /> تازه‌سازی از سرور</Button></header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">سفارش‌ها و زمان‌ها ساختگی هستند. هیچ وضعیت سفارش تغییر نمی‌کند و هیچ پیامی به آشپزخانه ارسال نمی‌شود.</div>
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{['ثبت‌شده', 'در حال آماده‌سازی', 'آماده تحویل', 'تکمیل‌شده'].map(s => <Card key={s}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{s}</p><p className="mt-1 text-2xl font-bold tabular-nums">{sampleOrders.filter(o => o.state === s).length}</p><p className="text-xs text-muted-foreground">سفارش نمونه</p></CardContent></Card>)}</section>
                <Card><CardHeader><CardTitle>فیلتر سفارش‌ها</CardTitle><CardDescription>جست‌وجو بر اساس شماره، مقصد یا اقلام</CardDescription></CardHeader><CardContent className="grid gap-3 sm:grid-cols-2"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی سفارش" value={query} onChange={e => setQuery(e.target.value)} placeholder="شماره، میز یا قلم سفارش..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div><select aria-label="فیلتر کانال سفارش" value={channel} onChange={e => setChannel(e.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm"><option>همه کانال‌ها</option><option>سالن</option><option>بیرون‌بر</option><option>ارسال</option></select></CardContent></Card>
                <Card><CardHeader><div className="flex flex-wrap items-center justify-between gap-3"><div><CardTitle>تابلوی سفارش‌ها</CardTitle><CardDescription>{visible.length} سفارش از {sampleOrders.length} نمونه</CardDescription></div><Button variant="ghost" size="sm" onClick={() => { setState('همه'); setChannel('همه کانال‌ها'); setQuery(''); }}><Filter className="size-4" /> پاک‌کردن فیلترها</Button></div><div className="flex flex-wrap gap-2 pt-2">{states.map(s => <Button key={s} size="sm" variant={state === s ? 'default' : 'outline'} aria-pressed={state === s} onClick={() => setState(s)}>{s}</Button>)}</div></CardHeader><CardContent>{visible.length === 0 ? <div className="rounded-lg border border-dashed p-10 text-center"><ChefHat className="mx-auto size-8 text-muted-foreground" /><p className="mt-3 font-medium">سفارشی مطابق فیلترها نیست</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را پاک کنید یا عبارت دیگری بنویسید.</p></div> : <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">{visible.map(order => <article key={order.id} className="rounded-xl border p-4"><div className="flex items-center justify-between gap-2"><span dir="ltr" className="font-semibold">{order.id}</span><Badge variant="outline">{order.channel}</Badge></div><p className="mt-3 font-medium">{order.destination}</p><p className="mt-1 text-sm text-muted-foreground">{order.items}</p><div className="mt-3 rounded-lg bg-muted/50 p-3 text-sm"><span className="text-muted-foreground">یادداشت: </span>{order.note}</div><div className="mt-3 flex items-center justify-between gap-2"><Badge>{order.state}</Badge><span className="flex items-center gap-1 text-xs text-muted-foreground"><Clock3 className="size-3.5" />{order.elapsed}</span></div><Button className="mt-4 w-full" size="sm" variant="outline" disabled title="تغییر وضعیت پس از اتصال API فعال می‌شود">تغییر وضعیت</Button></article>)}</div>}</CardContent></Card>
                <p className="text-xs leading-5 text-muted-foreground">قرارداد اتصال باید انتقال وضعیت مجاز، revision سفارش، تعارض هم‌زمانی، idempotency و محدوده شعبه را سمت سرور کنترل کند.</p>
            </main>
        </>
    );
}
