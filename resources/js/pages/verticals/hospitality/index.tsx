import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { BedDouble, CalendarDays, CalendarRange, CheckCircle2, ClipboardList, DoorClosed, DoorOpen, KeyRound, Wrench } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type RoomState = 'آماده' | 'اشغال' | 'در حال نظافت' | 'خارج از سرویس';
type Room = { id: string; name: string; type: string; floor: string; state: RoomState; guest: string; checkout: string };

const rooms: Room[] = [
    { id: '101', name: 'اتاق ۱۰۱', type: 'دو تخته', floor: 'طبقه اول', state: 'اشغال', guest: 'مهمان نمونه A', checkout: 'امروز · ۱۲:۰۰' },
    { id: '102', name: 'اتاق ۱۰۲', type: 'یک تخته', floor: 'طبقه اول', state: 'آماده', guest: '—', checkout: '—' },
    { id: '201', name: 'اتاق ۲۰۱', type: 'سوئیت', floor: 'طبقه دوم', state: 'در حال نظافت', guest: '—', checkout: '—' },
    { id: '202', name: 'اتاق ۲۰۲', type: 'دو تخته', floor: 'طبقه دوم', state: 'اشغال', guest: 'مهمان نمونه B', checkout: 'فردا · ۱۱:۰۰' },
    { id: '301', name: 'اتاق ۳۰۱', type: 'خانوادگی', floor: 'طبقه سوم', state: 'خارج از سرویس', guest: '—', checkout: '—' },
    { id: '302', name: 'اتاق ۳۰۲', type: 'سوئیت', floor: 'طبقه سوم', state: 'آماده', guest: '—', checkout: '—' },
];

const stays = [
    { id: 'BK-402', guest: 'مهمان نمونه A', room: '۱۰۱', dates: '۲۹ آبان تا ۱ آذر', state: 'در حال اقامت', kind: 'خروج امروز' },
    { id: 'BK-403', guest: 'مهمان نمونه C', room: '۱۰۲', dates: '۳۰ آبان تا ۲ آذر', state: 'تأییدشده', kind: 'ورود امروز' },
    { id: 'BK-404', guest: 'مهمان نمونه D', room: '۲۰۲', dates: '۲۹ آبان تا ۲ آذر', state: 'در حال اقامت', kind: 'خروج فردا' },
];

function Metric({ title, value, hint, icon }: { title: string; value: string; hint: string; icon: React.ReactNode }) {
    return <Card><CardContent className="flex items-center justify-between gap-3 p-5"><div><p className="text-sm text-muted-foreground">{title}</p><p className="mt-2 text-2xl font-bold tabular-nums">{value}</p><p className="mt-1 text-xs text-muted-foreground">{hint}</p></div><div className="rounded-xl bg-primary/10 p-3 text-primary">{icon}</div></CardContent></Card>;
}

function roomVariant(state: RoomState) {
    if (state === 'آماده') return 'secondary';
    if (state === 'در حال نظافت') return 'outline';
    if (state === 'خارج از سرویس') return 'destructive';
    return 'default';
}

export default function HospitalityOverview() {
    const [roomFilter, setRoomFilter] = useState<'همه' | RoomState>('همه');
    const [floorFilter, setFloorFilter] = useState('همه طبقات');
    const visibleRooms = useMemo(() => rooms.filter((room) => (roomFilter === 'همه' || room.state === roomFilter) && (floorFilter === 'همه طبقات' || room.floor === floorFilter)), [roomFilter, floorFilter]);

    return (
        <>
            <Head title="هتل و اقامتگاه | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold tracking-tight">مدیریت هتل و اقامتگاه</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">نمای عملیاتی اتاق‌ها، رزروها، ورود و خروج مهمانان</p></div>
                    <div className="flex flex-wrap gap-2"><Button variant="outline" disabled aria-describedby="vertical-prototype-notice"><CalendarRange className="size-4" /> تقویم دسترس‌پذیری</Button><Button disabled aria-describedby="vertical-prototype-notice"><CalendarDays className="size-4" /> ثبت رزرو</Button></div>
                </header>

                <section id="vertical-prototype-notice" className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    همه اتاق‌ها، مهمانان، تاریخ‌ها و رزروهای این صفحه نمونه هستند. هیچ رزرو واقعی ایجاد نمی‌شود و دسترس‌پذیری یا نرخ قطعی از این Prototype قابل استنتاج نیست. تقویم دسترس‌پذیری و ثبت رزرو تا آماده‌شدن APIهای رزرو و تخصیص اتاق غیرفعال‌اند.
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Metric title="کل اتاق‌ها" value="۶۰" hint="ظرفیت نمونه اقامتگاه" icon={<BedDouble className="size-5" />} />
                    <Metric title="اشغال" value="۳۸" hint="وضعیت نمونه روز جاری" icon={<DoorClosed className="size-5" />} />
                    <Metric title="ورودهای امروز" value="۷" hint="رزروهای نمایشی" icon={<KeyRound className="size-5" />} />
                    <Metric title="خروج‌های امروز" value="۵" hint="نیازمند بررسی پذیرش" icon={<DoorOpen className="size-5" />} />
                </section>

                <section className="grid gap-4 xl:grid-cols-[1.5fr_1fr]">
                    <Card className="min-w-0">
                        <CardHeader className="space-y-3">
                            <div><CardTitle>وضعیت اتاق‌ها</CardTitle><CardDescription>وضعیت عملیاتی نمونه؛ مستقل از وضعیت رزرو</CardDescription></div>
                            <div className="flex flex-wrap gap-2">
                                <select aria-label="فیلتر طبقه" value={floorFilter} onChange={(event) => setFloorFilter(event.target.value)} className="h-9 rounded-md border bg-background px-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>همه طبقات</option><option>طبقه اول</option><option>طبقه دوم</option><option>طبقه سوم</option></select>
                                {(['همه', 'آماده', 'اشغال', 'در حال نظافت', 'خارج از سرویس'] as const).map((item) => <Button key={item} type="button" size="sm" variant={roomFilter === item ? 'default' : 'outline'} aria-pressed={roomFilter === item} onClick={() => setRoomFilter(item)}>{item}</Button>)}
                            </div>
                        </CardHeader>
                        <CardContent>
                            {visibleRooms.length === 0 ? <div className="rounded-lg border border-dashed p-8 text-center"><BedDouble className="mx-auto size-8 text-muted-foreground" /><p className="mt-3 font-medium">اتاقی با این مشخصات پیدا نشد</p><p className="mt-1 text-sm text-muted-foreground">فیلتر طبقه یا وضعیت را تغییر دهید.</p><Button size="sm" variant="outline" className="mt-4" onClick={() => { setRoomFilter('همه'); setFloorFilter('همه طبقات'); }}>پاک‌کردن فیلترها</Button></div> : (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {visibleRooms.map((room) => <article key={room.id} className="rounded-xl border p-4"><div className="flex items-start justify-between gap-2"><div><h3 className="font-semibold">{room.name}</h3><p className="mt-1 text-xs text-muted-foreground">{room.type} · {room.floor}</p></div><Badge variant={roomVariant(room.state)}>{room.state}</Badge></div><div className="mt-4 space-y-1 text-sm"><p>{room.guest}</p><p className="text-xs text-muted-foreground">{room.checkout !== '—' ? `تاریخ خروج: ${room.checkout}` : 'بدون اقامت فعال در نمونه'}</p></div><Button className="mt-4 w-full" size="sm" variant="outline" disabled aria-describedby="vertical-prototype-notice" title="جزئیات پس از اتصال Backend فعال می‌شود">جزئیات اتاق</Button></article>)}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle>کارهای خانه‌داری و نگهداری</CardTitle><CardDescription>فهرست نمونه وظایف روزانه</CardDescription></CardHeader>
                        <CardContent className="space-y-3">
                            {[
                                { title: 'نظافت اتاق ۲۰۱', detail: 'اولویت عادی · مسئول: تیم A', state: 'در حال انجام', icon: ClipboardList },
                                { title: 'بازرسی اتاق ۱۰۱', detail: 'پس از خروج مهمان', state: 'در انتظار', icon: CheckCircle2 },
                                { title: 'بررسی سیستم تهویه ۳۰۱', detail: 'اتاق خارج از سرویس', state: 'نیازمند بررسی', icon: Wrench },
                            ].map((task) => { const Icon = task.icon; return <div key={task.title} className="flex gap-3 rounded-lg border p-3"><div className="rounded-lg bg-muted p-2"><Icon className="size-4" /></div><div className="min-w-0 flex-1"><p className="text-sm font-medium">{task.title}</p><p className="mt-1 text-xs text-muted-foreground">{task.detail}</p><Badge className="mt-2" variant="outline">{task.state}</Badge></div></div>; })}
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader><CardTitle>ورود و خروج‌های پیش‌رو</CardTitle><CardDescription>نمونه رزروها و وضعیت اقامت مهمانان</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        {stays.map((stay) => <div key={stay.id} className="flex flex-col justify-between gap-3 rounded-lg border p-4 sm:flex-row sm:items-center"><div><div className="flex flex-wrap items-center gap-2"><span dir="ltr" className="font-semibold">{stay.id}</span><Badge variant="outline">{stay.state}</Badge></div><p className="mt-1 text-sm">{stay.guest} · اتاق {stay.room}</p><p className="mt-1 text-xs text-muted-foreground">{stay.dates}</p></div><div className="flex items-center gap-3"><span className="text-sm text-muted-foreground">{stay.kind}</span><Button size="sm" variant="outline" disabled aria-describedby="vertical-prototype-notice">مشاهده</Button></div></div>)}
                    </CardContent>
                </Card>

                <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><Wrench className="mt-0.5 size-4 shrink-0" /><span>وضعیت عملیاتی اتاق، وضعیت رزرو و دسترس‌پذیری باید در قراردادهای Backend مستقل تعریف شوند؛ داده نمونه این صفحه مرجع عملیات واقعی نیست.</span></div>
            </main>
        </>
    );
}
