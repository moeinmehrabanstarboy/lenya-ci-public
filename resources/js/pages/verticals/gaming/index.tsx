import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Activity, CalendarClock, Clock3, Gamepad2, Monitor, MonitorOff, Search, ShieldAlert, TimerReset } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type StationStatus = 'آماده' | 'مشغول' | 'رزروشده' | 'خارج از سرویس';
type Station = { id: string; name: string; type: string; zone: string; status: StationStatus; session: string; elapsed: string };

const stations: Station[] = [
    { id: 'PC-01', name: 'سیستم ۱', type: 'PC', zone: 'سالن اصلی', status: 'مشغول', session: 'نشست S-104', elapsed: '۴۲ دقیقه' },
    { id: 'PC-02', name: 'سیستم ۲', type: 'PC', zone: 'سالن اصلی', status: 'آماده', session: '—', elapsed: '—' },
    { id: 'PS-01', name: 'کنسول ۱', type: 'PlayStation', zone: 'اتاق کنسول', status: 'رزروشده', session: 'رزرو R-028', elapsed: 'شروع ۱۸:۳۰' },
    { id: 'PC-03', name: 'سیستم ۳', type: 'PC', zone: 'سالن اصلی', status: 'مشغول', session: 'نشست S-105', elapsed: '۱۷ دقیقه' },
    { id: 'XB-01', name: 'کنسول ۲', type: 'Xbox', zone: 'اتاق کنسول', status: 'خارج از سرویس', session: '—', elapsed: '—' },
    { id: 'PC-04', name: 'سیستم ۴', type: 'PC', zone: 'سالن VIP', status: 'آماده', session: '—', elapsed: '—' },
];

const reservations = [
    { id: 'R-028', guest: 'مهمان نمونه', station: 'کنسول ۱', time: '۱۸:۳۰', duration: '۲ ساعت', status: 'تأییدشده' },
    { id: 'R-029', guest: 'عضو نمونه', station: 'سیستم ۲', time: '۱۹:۰۰', duration: '۱ ساعت', status: 'در انتظار' },
];

function Metric({ title, value, description, icon }: { title: string; value: string; description: string; icon: React.ReactNode }) {
    return <Card><CardContent className="flex items-center justify-between gap-3 p-5"><div><p className="text-sm text-muted-foreground">{title}</p><p className="mt-2 text-2xl font-bold tabular-nums">{value}</p><p className="mt-1 text-xs text-muted-foreground">{description}</p></div><div className="rounded-xl bg-primary/10 p-3 text-primary">{icon}</div></CardContent></Card>;
}

function statusVariant(status: StationStatus) {
    if (status === 'آماده') return 'secondary';
    if (status === 'رزروشده') return 'outline';
    if (status === 'خارج از سرویس') return 'destructive';
    return 'default';
}

export default function GamingCenterOverview() {
    const [filter, setFilter] = useState<'همه' | StationStatus>('همه');
    const [query, setQuery] = useState('');
    const visibleStations = useMemo(() => stations.filter((station) => {
        const matchesStatus = filter === 'همه' || station.status === filter;
        const search = query.trim().toLocaleLowerCase();
        const matchesQuery = !search || station.name.toLocaleLowerCase().includes(search) || station.id.toLocaleLowerCase().includes(search) || station.type.toLocaleLowerCase().includes(search);
        return matchesStatus && matchesQuery;
    }), [filter, query]);

    return (
        <>
            <Head title="گیم‌نت | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold tracking-tight">مدیریت گیم‌نت</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">وضعیت ایستگاه‌ها، نشست‌ها و رزروهای مرکز بازی</p></div>
                    <div className="flex flex-wrap gap-2"><Button variant="outline" disabled aria-describedby="vertical-prototype-notice"><CalendarClock className="size-4" /> تقویم رزرو</Button><Button disabled aria-describedby="vertical-prototype-notice"><Gamepad2 className="size-4" /> شروع نشست</Button></div>
                </header>

                <section id="vertical-prototype-notice" className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    این داشبورد از ایستگاه‌ها و نشست‌های ساختگی استفاده می‌کند. هیچ دستگاهی کنترل نمی‌شود، نشست واقعی آغاز نمی‌شود و مبالغ قابل تسویه نیستند. تقویم رزرو، شروع و پایان نشست، جزئیات ایستگاه و افزودن خدمت تا آماده‌شدن APIهای عملیاتی غیرفعال‌اند.
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Metric title="کل ایستگاه‌ها" value="۶" description="در نمونه این مرکز" icon={<Monitor className="size-5" />} />
                    <Metric title="مشغول" value="۲" description="نشست نمایشی فعال" icon={<Activity className="size-5" />} />
                    <Metric title="آماده استفاده" value="۲" description="قابل انتخاب در نمونه" icon={<Gamepad2 className="size-5" />} />
                    <Metric title="خارج از سرویس" value="۱" description="نیازمند بررسی تجهیزات" icon={<MonitorOff className="size-5" />} />
                </section>

                <section className="grid gap-4 xl:grid-cols-[1.4fr_1fr]">
                    <Card className="min-w-0">
                        <CardHeader className="space-y-3">
                            <div><CardTitle>ایستگاه‌ها</CardTitle><CardDescription>فیلتر و جست‌وجوی وضعیت تجهیزات نمونه</CardDescription></div>
                            <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی ایستگاه" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="نام، کد یا نوع دستگاه..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                            <div className="flex flex-wrap gap-2">{(['همه', 'آماده', 'مشغول', 'رزروشده', 'خارج از سرویس'] as const).map((item) => <Button key={item} type="button" size="sm" variant={filter === item ? 'default' : 'outline'} aria-pressed={filter === item} onClick={() => setFilter(item)}>{item}</Button>)}</div>
                        </CardHeader>
                        <CardContent>
                            {visibleStations.length === 0 ? <div className="rounded-lg border border-dashed p-8 text-center"><Gamepad2 className="mx-auto size-8 text-muted-foreground" /><p className="mt-3 font-medium">ایستگاهی پیدا نشد</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را تغییر دهید یا پاک کنید.</p><Button size="sm" variant="outline" className="mt-4" onClick={() => { setFilter('همه'); setQuery(''); }}>پاک‌کردن فیلترها</Button></div> : (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {visibleStations.map((station) => <article key={station.id} className="rounded-xl border p-4"><div className="flex items-start justify-between gap-2"><div className="flex items-center gap-3"><div className="rounded-lg bg-muted p-2"><Monitor className="size-5" /></div><div><h3 className="font-semibold">{station.name}</h3><p dir="ltr" className="text-left text-xs text-muted-foreground">{station.id} · {station.type}</p></div></div><Badge variant={statusVariant(station.status)}>{station.status}</Badge></div><div className="mt-4 space-y-1 text-sm"><p>{station.zone}</p><p className="text-muted-foreground">{station.session} · {station.elapsed}</p></div><div className="mt-4 flex gap-2"><Button size="sm" variant="outline" disabled aria-describedby="vertical-prototype-notice" className="flex-1" title="عملیات پس از اتصال API فعال می‌شود">جزئیات</Button><Button size="sm" disabled aria-describedby="vertical-prototype-notice" className="flex-1">شروع نشست</Button></div></article>)}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle>نشست‌های جاری نمونه</CardTitle><CardDescription>زمان سپری‌شده نمایشی و غیرزنده</CardDescription></CardHeader>
                        <CardContent className="space-y-3">
                            {stations.filter((station) => station.status === 'مشغول').map((station) => <div key={station.id} className="rounded-lg border p-3"><div className="flex items-center justify-between gap-2"><p className="font-medium">{station.name}</p><Badge>{station.status}</Badge></div><div className="mt-3 flex items-center justify-between text-sm"><span className="text-muted-foreground">{station.session}</span><span className="flex items-center gap-1 font-medium"><Clock3 className="size-4" />{station.elapsed}</span></div><div className="mt-3 flex gap-2"><Button size="sm" variant="outline" disabled aria-describedby="vertical-prototype-notice" className="flex-1">افزودن خدمت</Button><Button size="sm" disabled aria-describedby="vertical-prototype-notice" className="flex-1">پایان نشست</Button></div></div>)}
                            <div className="rounded-lg bg-muted/50 p-3 text-xs leading-5 text-muted-foreground"><TimerReset className="mb-1 size-4" /> زمان نشست واقعی باید از ساعت مرجع سرور دریافت شود؛ تایمر مرورگر مبنای صورتحساب نیست.</div>
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader><CardTitle>رزروهای پیش‌رو</CardTitle><CardDescription>اطلاعات ساختگی برای نمایش جریان رزرو و صف انتظار</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        {reservations.map((reservation) => <div key={reservation.id} className="flex flex-col justify-between gap-3 rounded-lg border p-4 sm:flex-row sm:items-center"><div><div className="flex flex-wrap items-center gap-2"><span dir="ltr" className="font-semibold">{reservation.id}</span><Badge variant="outline">{reservation.status}</Badge></div><p className="mt-1 text-sm">{reservation.guest} · {reservation.station}</p></div><div className="flex items-center gap-4 text-sm text-muted-foreground"><span>{reservation.time}</span><span>{reservation.duration}</span></div><Button size="sm" variant="outline" disabled aria-describedby="vertical-prototype-notice">مشاهده رزرو</Button></div>)}
                    </CardContent>
                </Card>

                <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><ShieldAlert className="mt-0.5 size-4 shrink-0" /><span>شروع/پایان نشست، تغییر تعرفه، رزرو ایستگاه و ثبت خدمات نیازمند کنترل هم‌زمانی، ثبت رویداد و محاسبه سمت سرور هستند.</span></div>
            </main>
        </>
    );
}
