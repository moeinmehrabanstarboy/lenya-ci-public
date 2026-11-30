import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Gamepad2, Monitor, MonitorOff, Search, ShieldAlert, SlidersHorizontal } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type StationState = 'آماده' | 'مشغول' | 'رزروشده' | 'نیازمند بررسی' | 'خارج از سرویس';
type Station = { id: string; name: string; type: string; zone: string; state: StationState; session: string; elapsed: string };
const sampleStations: Station[] = [
    { id: 'PC-01', name: 'ایستگاه ۱', type: 'PC', zone: 'سالن اصلی', state: 'مشغول', session: 'نشست نمونه S-201', elapsed: '۰۱:۲۴' },
    { id: 'PC-02', name: 'ایستگاه ۲', type: 'PC', zone: 'سالن اصلی', state: 'آماده', session: '—', elapsed: '—' },
    { id: 'PS-01', name: 'کنسول ۱', type: 'PlayStation', zone: 'اتاق کنسول', state: 'رزروشده', session: 'رزرو نمونه R-18', elapsed: 'شروع ۱۸:۳۰' },
    { id: 'PC-03', name: 'ایستگاه ۳', type: 'PC', zone: 'سالن اصلی', state: 'مشغول', session: 'نشست نمونه S-204', elapsed: '۰۰:۴۲' },
    { id: 'XB-01', name: 'کنسول ۲', type: 'Xbox', zone: 'اتاق کنسول', state: 'نیازمند بررسی', session: '—', elapsed: '—' },
    { id: 'PC-04', name: 'ایستگاه ۴', type: 'PC', zone: 'سالن VIP', state: 'خارج از سرویس', session: '—', elapsed: '—' },
];
const filters: Array<'همه' | StationState> = ['همه', 'آماده', 'مشغول', 'رزروشده', 'نیازمند بررسی', 'خارج از سرویس'];

export default function GamingStations() {
    const [filter, setFilter] = useState<'همه' | StationState>('همه');
    const [query, setQuery] = useState('');
    const [zone, setZone] = useState('همه ناحیه‌ها');
    const visible = useMemo(() => sampleStations.filter(item =>
        (filter === 'همه' || item.state === filter) &&
        (zone === 'همه ناحیه‌ها' || item.zone === zone) &&
        (!query.trim() || [item.name, item.id, item.type].some(value => value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()))),
    ), [filter, query, zone]);

    return (
        <>
            <Head title="ایستگاه‌ها | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">ایستگاه‌ها و تجهیزات</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">نمای وضعیت PCها و کنسول‌ها به تفکیک ناحیه</p></div><Button disabled title="تغییر وضعیت پس از اتصال Backend فعال می‌شود"><Gamepad2 className="size-4" /> افزودن ایستگاه</Button></header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">وضعیت دستگاه‌ها ساختگی است. این صفحه به سخت‌افزار، شبکه محلی یا نشست‌های واقعی متصل نیست.</div>
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">{filters.slice(1).map(s => <Card key={s}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{s}</p><p className="mt-1 text-2xl font-bold tabular-nums">{sampleStations.filter(x => x.state === s).length}</p><p className="text-xs text-muted-foreground">ایستگاه نمونه</p></CardContent></Card>)}</section>
                <Card><CardHeader><div className="flex items-center gap-2"><SlidersHorizontal className="size-4" /><CardTitle>جست‌وجو و فیلتر</CardTitle></div><CardDescription>فهرست نمونه ایستگاه‌ها</CardDescription></CardHeader><CardContent className="grid gap-3 sm:grid-cols-2"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی ایستگاه" value={query} onChange={e => setQuery(e.target.value)} placeholder="نام، کد یا نوع دستگاه..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div><select aria-label="فیلتر ناحیه" value={zone} onChange={e => setZone(e.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm"><option>همه ناحیه‌ها</option><option>سالن اصلی</option><option>اتاق کنسول</option><option>سالن VIP</option></select></CardContent></Card>
                <Card><CardHeader><div className="flex flex-wrap items-center justify-between gap-3"><div><CardTitle>فهرست ایستگاه‌ها</CardTitle><CardDescription>{visible.length} مورد از {sampleStations.length} ایستگاه نمونه</CardDescription></div><Button variant="ghost" size="sm" onClick={() => { setFilter('همه'); setQuery(''); setZone('همه ناحیه‌ها'); }}>پاک‌کردن فیلترها</Button></div><div className="flex flex-wrap gap-2 pt-2">{filters.map(s => <Button key={s} size="sm" variant={filter === s ? 'default' : 'outline'} aria-pressed={filter === s} onClick={() => setFilter(s)}>{s}</Button>)}</div></CardHeader><CardContent>{visible.length === 0 ? <div className="rounded-lg border border-dashed p-10 text-center"><Monitor className="mx-auto size-8 text-muted-foreground" /><p className="mt-3 font-medium">ایستگاهی پیدا نشد</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را تغییر دهید.</p></div> : <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{visible.map(item => <article key={item.id} className="rounded-xl border p-4"><div className="flex items-start justify-between gap-3"><div className="flex items-center gap-3"><div className="rounded-lg bg-muted p-2">{item.type === 'PC' ? <Monitor className="size-5" /> : <Gamepad2 className="size-5" />}</div><div><h3 className="font-semibold">{item.name}</h3><p dir="ltr" className="text-left text-xs text-muted-foreground">{item.id} · {item.type}</p></div></div><Badge variant={item.state === 'آماده' ? 'secondary' : item.state === 'خارج از سرویس' ? 'destructive' : 'outline'}>{item.state}</Badge></div><p className="mt-4 text-sm text-muted-foreground">{item.zone}</p><div className="mt-3 rounded-lg bg-muted/50 p-3 text-sm"><p>{item.session}</p><p className="mt-1 text-xs text-muted-foreground">{item.elapsed}</p></div><Button className="mt-4 w-full" size="sm" variant="outline" disabled>جزئیات و تغییر وضعیت</Button></article>)}</div>}</CardContent></Card>
                <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><ShieldAlert className="mt-0.5 size-4 shrink-0" /><span><MonitorOff className="inline size-4" /> تغییر وضعیت، شروع نشست و کنترل تجهیزات نیازمند API امن، ثبت audit و کنترل هم‌زمانی سمت سرور هستند.</span></div>
            </main>
        </>
    );
}
