import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Armchair, Coffee, Search, Utensils } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type TableState = 'آزاد' | 'رزروشده' | 'در حال سرویس' | 'منتظر تسویه' | 'خارج از سرویس';
const tables = [
    { id: 'T-01', name: 'میز ۱', zone: 'سالن اصلی', seats: 2, state: 'آزاد' as TableState, order: '—', elapsed: '—' },
    { id: 'T-02', name: 'میز ۲', zone: 'سالن اصلی', seats: 2, state: 'در حال سرویس' as TableState, order: 'R-207', elapsed: '۲۲ دقیقه' },
    { id: 'T-03', name: 'میز ۳', zone: 'تراس', seats: 4, state: 'رزروشده' as TableState, order: 'رزرو نمونه', elapsed: 'ساعت ۱۹:۰۰' },
    { id: 'T-04', name: 'میز ۴', zone: 'سالن اصلی', seats: 4, state: 'منتظر تسویه' as TableState, order: 'R-208', elapsed: '۴۰ دقیقه' },
    { id: 'T-05', name: 'میز ۵', zone: 'تراس', seats: 2, state: 'آزاد' as TableState, order: '—', elapsed: '—' },
    { id: 'T-06', name: 'میز ۶', zone: 'سالن اصلی', seats: 6, state: 'خارج از سرویس' as TableState, order: '—', elapsed: '—' },
];
const filters: Array<'همه' | TableState> = ['همه', 'آزاد', 'رزروشده', 'در حال سرویس', 'منتظر تسویه', 'خارج از سرویس'];

export default function RestaurantFloor() {
    const [state, setState] = useState<'همه' | TableState>('همه');
    const [zone, setZone] = useState('همه سالن‌ها');
    const [query, setQuery] = useState('');
    const visible = useMemo(() => tables.filter(t => (state === 'همه' || t.state === state) && (zone === 'همه سالن‌ها' || t.zone === zone) && (!query.trim() || [t.name, t.id, t.order].some(v => v.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase())))), [state, zone, query]);

    return (
        <>
            <Head title="سالن و میزها | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">سالن و میزها</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">وضعیت سرویس میزها و سفارش‌های مرتبط</p></header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">میزها و سفارش‌ها ساختگی‌اند. جابه‌جایی میز، آزادسازی و تسویه واقعی انجام نمی‌شود.</div>
                <Card><CardHeader><CardTitle>فیلتر سالن</CardTitle><CardDescription>فهرست میزهای نمونه در زون‌های مختلف</CardDescription></CardHeader><CardContent className="space-y-3"><div className="grid gap-3 sm:grid-cols-2"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی میز" value={query} onChange={e => setQuery(e.target.value)} placeholder="نام میز یا سفارش..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div><select aria-label="انتخاب سالن" value={zone} onChange={e => setZone(e.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm"><option>همه سالن‌ها</option><option>سالن اصلی</option><option>تراس</option></select></div><div className="flex flex-wrap gap-2">{filters.map(f => <Button key={f} size="sm" variant={state === f ? 'default' : 'outline'} aria-pressed={state === f} onClick={() => setState(f)}>{f}</Button>)}</div></CardContent></Card>
                <Card><CardHeader><div className="flex items-center justify-between gap-3"><div><CardTitle>نقشه عملیاتی</CardTitle><CardDescription>{visible.length} میز از {tables.length} میز نمونه</CardDescription></div><Button size="sm" variant="ghost" onClick={() => { setState('همه'); setZone('همه سالن‌ها'); setQuery(''); }}>پاک‌کردن فیلترها</Button></div></CardHeader><CardContent>{visible.length ? <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{visible.map(t => <article key={t.id} className="rounded-xl border p-4"><div className="flex items-start justify-between gap-2"><div className="flex items-center gap-3"><div className="rounded-lg bg-muted p-2"><Armchair className="size-5" /></div><div><h3 className="font-semibold">{t.name}</h3><p className="text-xs text-muted-foreground">{t.zone} · {t.seats} نفر</p></div></div><Badge variant={t.state === 'آزاد' ? 'secondary' : t.state === 'خارج از سرویس' ? 'destructive' : 'outline'}>{t.state}</Badge></div><div className="mt-4 rounded-lg bg-muted/50 p-3 text-sm"><div className="flex items-center gap-2"><Coffee className="size-4 text-muted-foreground" />{t.order}</div><p className="mt-2 text-xs text-muted-foreground">{t.elapsed}</p></div><Button className="mt-4 w-full" size="sm" variant="outline" disabled><Utensils className="size-4" /> مشاهده میز</Button></article>)}</div> : <div className="rounded-lg border border-dashed p-8 text-center">میزی با این فیلترها پیدا نشد.</div>}</CardContent></Card>
                <p className="text-xs leading-5 text-muted-foreground">تغییر وضعیت میز و سفارش باید با revision، کنترل تعارض و ثبت audit سمت سرور انجام شود. وضعیت رنگی به‌تنهایی معنا ندارد و با متن نیز نمایش داده شده است.</p>
            </main>
        </>
    );
}
