import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { BedDouble, CalendarRange, Filter, Search, Wrench } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type RoomState = 'آماده' | 'اشغال' | 'در حال نظافت' | 'خارج از سرویس';
type Room = { id: string; type: string; floor: string; capacity: string; state: RoomState; guest: string; checkout: string; nextBooking: string };
const sampleRooms: Room[] = [
    { id: '۱۰۱', type: 'دو تخته', floor: 'طبقه اول', capacity: '۲ نفر', state: 'اشغال', guest: 'مهمان نمونه A', checkout: 'امروز · ۱۲:۰۰', nextBooking: 'رزرو نمونه BK-402' },
    { id: '۱۰۲', type: 'یک تخته', floor: 'طبقه اول', capacity: '۱ نفر', state: 'آماده', guest: '—', checkout: '—', nextBooking: 'ورود نمونه ساعت ۱۵:۰۰' },
    { id: '۲۰۱', type: 'سوئیت', floor: 'طبقه دوم', capacity: '۳ نفر', state: 'در حال نظافت', guest: '—', checkout: '—', nextBooking: 'رزرو نمونه BK-405' },
    { id: '۲۰۲', type: 'دو تخته', floor: 'طبقه دوم', capacity: '۲ نفر', state: 'اشغال', guest: 'مهمان نمونه B', checkout: 'فردا · ۱۱:۰۰', nextBooking: '—' },
    { id: '۳۰۱', type: 'خانوادگی', floor: 'طبقه سوم', capacity: '۴ نفر', state: 'خارج از سرویس', guest: '—', checkout: '—', nextBooking: 'بدون رزرو' },
    { id: '۳۰۲', type: 'سوئیت', floor: 'طبقه سوم', capacity: '۳ نفر', state: 'آماده', guest: '—', checkout: '—', nextBooking: 'بدون رزرو' },
];
const states: Array<'همه' | RoomState> = ['همه', 'آماده', 'اشغال', 'در حال نظافت', 'خارج از سرویس'];

export default function HospitalityRooms() {
    const [state, setState] = useState<'همه' | RoomState>('همه');
    const [floor, setFloor] = useState('همه طبقات');
    const [query, setQuery] = useState('');
    const visible = useMemo(() => sampleRooms.filter(room =>
        (state === 'همه' || room.state === state) &&
        (floor === 'همه طبقات' || room.floor === floor) &&
        (!query.trim() || [room.id, room.type, room.guest].some(value => value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()))),
    ), [state, floor, query]);

    return (
        <>
            <Head title="اتاق‌ها | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">اتاق‌ها و وضعیت اقامت</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">تفکیک وضعیت عملیاتی اتاق از رزرو و دسترس‌پذیری</p></div><Button variant="outline" disabled><CalendarRange className="size-4" /> تقویم دسترس‌پذیری</Button></header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">اتاق‌ها، مهمانان و رزروها ساختگی‌اند. آزاد بودن اتاق در این فهرست به معنی دسترس‌پذیری قطعی برای بازه رزرو نیست.</div>
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{states.slice(1).map(s => <Card key={s}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{s}</p><p className="mt-1 text-2xl font-bold tabular-nums">{sampleRooms.filter(x => x.state === s).length}</p><p className="text-xs text-muted-foreground">اتاق نمونه</p></CardContent></Card>)}</section>
                <Card><CardHeader><div className="flex items-center gap-2"><Filter className="size-4" /><CardTitle>فیلتر اتاق‌ها</CardTitle></div><CardDescription>جست‌وجوی شماره اتاق، نوع یا نام مهمان نمونه</CardDescription></CardHeader><CardContent className="grid gap-3 sm:grid-cols-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی اتاق" value={query} onChange={e => setQuery(e.target.value)} placeholder="شماره، نوع یا مهمان..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div><select aria-label="فیلتر طبقه" value={floor} onChange={e => setFloor(e.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm"><option>همه طبقات</option><option>طبقه اول</option><option>طبقه دوم</option><option>طبقه سوم</option></select><select aria-label="فیلتر وضعیت اتاق" value={state} onChange={e => setState(e.target.value as typeof state)} className="h-10 rounded-md border bg-background px-3 text-sm">{states.map(s => <option key={s}>{s}</option>)}</select></CardContent></Card>
                <Card><CardHeader><div className="flex items-center justify-between gap-3"><div><CardTitle>فهرست اتاق‌ها</CardTitle><CardDescription>{visible.length} مورد از {sampleRooms.length} اتاق نمونه</CardDescription></div><Button variant="ghost" size="sm" onClick={() => { setState('همه'); setFloor('همه طبقات'); setQuery(''); }}>پاک‌کردن فیلترها</Button></div></CardHeader><CardContent>{visible.length === 0 ? <div className="rounded-lg border border-dashed p-10 text-center"><BedDouble className="mx-auto size-8 text-muted-foreground" /><p className="mt-3 font-medium">اتاقی پیدا نشد</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را تغییر دهید.</p></div> : <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{visible.map(room => <article key={room.id} className="rounded-xl border p-4"><div className="flex items-start justify-between gap-2"><div><h3 className="text-lg font-semibold">اتاق {room.id}</h3><p className="mt-1 text-xs text-muted-foreground">{room.type} · {room.floor} · {room.capacity}</p></div><Badge variant={room.state === 'آماده' ? 'secondary' : room.state === 'خارج از سرویس' ? 'destructive' : 'outline'}>{room.state}</Badge></div><div className="mt-4 space-y-2 text-sm"><p>{room.guest}</p><p className="text-xs text-muted-foreground">خروج: {room.checkout}</p><div className="rounded-lg bg-muted/50 p-3 text-xs text-muted-foreground">{room.nextBooking}</div></div><Button className="mt-4 w-full" size="sm" variant="outline" disabled>جزئیات و عملیات اتاق</Button></article>)}</div>}</CardContent></Card>
                <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><Wrench className="mt-0.5 size-4 shrink-0" /><span>تخصیص اتاق، ورود/خروج، تغییر وضعیت نظافت و محاسبه دسترس‌پذیری باید در Backend و با کنترل هم‌زمانی انجام شوند.</span></div>
            </main>
        </>
    );
}
