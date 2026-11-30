import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { BedDouble, CalendarRange, Filter, Search, Wrench } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type RoomState = 'آماده' | 'اشغال' | 'در حال نظافت' | 'خارج از سرویس';
type Room = { id: string; type: string; floor: string; capacity: string; state: RoomState; guest: string; checkout: string; nextBooking: string };
type RoomTask = { id: string; roomId: string; kind: 'نظافت' | 'نگهداری'; description: string; createdAt: string };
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
    const [selectedRoomId, setSelectedRoomId] = useState<string | null>(null);
    const [showAvailability, setShowAvailability] = useState(false);
    const [arrival, setArrival] = useState('');
    const [departure, setDeparture] = useState('');
    const [availabilityNotice, setAvailabilityNotice] = useState('');
    const [taskKind, setTaskKind] = useState<'نظافت' | 'نگهداری'>('نظافت');
    const [taskDescription, setTaskDescription] = useState('');
    const [roomTasks, setRoomTasks] = useState<RoomTask[]>([]);
    const [notice, setNotice] = useState('اتاق‌ها و وضعیت‌ها نمونه‌اند؛ هیچ تخصیص یا تغییر عملیاتی واقعی انجام نمی‌شود.');
    const visible = useMemo(() => sampleRooms.filter(room =>
        (state === 'همه' || room.state === state) &&
        (floor === 'همه طبقات' || room.floor === floor) &&
        (!query.trim() || [room.id, room.type, room.guest].some(value => value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()))),
    ), [state, floor, query]);

    const selectedRoom = sampleRooms.find(room => room.id === selectedRoomId) ?? null;

    const checkAvailabilityPreview = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!arrival || !departure || arrival >= departure) {
            setAvailabilityNotice('تاریخ خروج باید بعد از تاریخ ورود باشد.');
            return;
        }
        setAvailabilityNotice('بازه نمونه ثبت شد؛ دسترس‌پذیری، ظرفیت و هم‌پوشانی در این Prototype قابل بررسی نیست و نتیجه‌ای به‌عنوان آزاد/رزروشدنی اعلام نمی‌شود.');
    };

    const createRoomTask = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!selectedRoom || !taskDescription.trim()) {
            setNotice('برای درخواست نمونه، اتاق و شرح کار را مشخص کنید.');
            return;
        }
        const id = 'RM-' + String(roomTasks.length + 1).padStart(3, '0');
        setRoomTasks(current => [{ id, roomId: selectedRoom.id, kind: taskKind, description: taskDescription.trim(), createdAt: 'اکنون · نمونه' }, ...current]);
        setTaskDescription('');
        setNotice('درخواست نمونه ' + id + ' ثبت محلی شد؛ وضعیت اتاق یا تخصیص نیروی واقعی تغییر نکرد.');
    };

    return (
        <>
            <Head title="اتاق‌ها | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">اتاق‌ها و وضعیت اقامت</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">تفکیک وضعیت عملیاتی اتاق از رزرو و دسترس‌پذیری</p></div><Button variant="outline" aria-expanded={showAvailability} onClick={() => setShowAvailability(value => !value)}><CalendarRange className="size-4" /> تقویم و بازه نمونه</Button></header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">اتاق‌ها، مهمانان و رزروها ساختگی‌اند. آزاد بودن اتاق در این فهرست به معنی دسترس‌پذیری قطعی برای بازه رزرو نیست.</div>
                {showAvailability ? <Card>
                    <CardHeader><CardTitle>بررسی بازه دسترس‌پذیری — نمونه</CardTitle><CardDescription>انتخاب بازه فقط یک پیش‌نمایش تعاملی است؛ نتیجه ظرفیت از سرور دریافت نمی‌شود.</CardDescription></CardHeader>
                    <CardContent>
                        <form onSubmit={checkAvailabilityPreview} className="grid gap-3 sm:grid-cols-3">
                            <label className="grid gap-1.5 text-sm font-medium">تاریخ ورود
                                <input type="date" required value={arrival} onChange={event => setArrival(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">تاریخ خروج
                                <input type="date" required min={arrival || undefined} value={departure} onChange={event => setDeparture(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <div className="flex items-end"><Button type="submit">بازبینی بازه نمونه</Button></div>
                        </form>
                        {availabilityNotice ? <p role="status" aria-live="polite" className="mt-3 rounded-lg bg-muted p-3 text-sm">{availabilityNotice}</p> : null}
                    </CardContent>
                </Card> : null}
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{states.slice(1).map(s => <Card key={s}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{s}</p><p className="mt-1 text-2xl font-bold tabular-nums">{sampleRooms.filter(x => x.state === s).length}</p><p className="text-xs text-muted-foreground">اتاق نمونه</p></CardContent></Card>)}</section>
                <Card><CardHeader><div className="flex items-center gap-2"><Filter className="size-4" /><CardTitle>فیلتر اتاق‌ها</CardTitle></div><CardDescription>جست‌وجوی شماره اتاق، نوع یا نام مهمان نمونه</CardDescription></CardHeader><CardContent className="grid gap-3 sm:grid-cols-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی اتاق" value={query} onChange={e => setQuery(e.target.value)} placeholder="شماره، نوع یا مهمان..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div><select aria-label="فیلتر طبقه" value={floor} onChange={e => setFloor(e.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>همه طبقات</option><option>طبقه اول</option><option>طبقه دوم</option><option>طبقه سوم</option></select><select aria-label="فیلتر وضعیت اتاق" value={state} onChange={e => setState(e.target.value as typeof state)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">{states.map(s => <option key={s}>{s}</option>)}</select></CardContent></Card>
                <Card><CardHeader><div className="flex items-center justify-between gap-3"><div><CardTitle>فهرست اتاق‌ها</CardTitle><CardDescription>{visible.length} مورد از {sampleRooms.length} اتاق نمونه</CardDescription></div><Button variant="ghost" size="sm" onClick={() => { setState('همه'); setFloor('همه طبقات'); setQuery(''); }}>پاک‌کردن فیلترها</Button></div></CardHeader><CardContent>{visible.length === 0 ? <div className="rounded-lg border border-dashed p-10 text-center"><BedDouble className="mx-auto size-8 text-muted-foreground" /><p className="mt-3 font-medium">اتاقی پیدا نشد</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را تغییر دهید.</p></div> : <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{visible.map(room => <article key={room.id} className="rounded-xl border p-4"><div className="flex items-start justify-between gap-2"><div><h3 className="text-lg font-semibold">اتاق {room.id}</h3><p className="mt-1 text-xs text-muted-foreground">{room.type} · {room.floor} · {room.capacity}</p></div><Badge variant={room.state === 'آماده' ? 'secondary' : room.state === 'خارج از سرویس' ? 'destructive' : 'outline'}>{room.state}</Badge></div><div className="mt-4 space-y-2 text-sm"><p>{room.guest}</p><p className="text-xs text-muted-foreground">خروج: {room.checkout}</p><div className="rounded-lg bg-muted/50 p-3 text-xs text-muted-foreground">{room.nextBooking}</div></div><Button className="mt-4 w-full" size="sm" variant="outline" aria-pressed={selectedRoomId === room.id} onClick={() => setSelectedRoomId(current => current === room.id ? null : room.id)}>جزئیات و درخواست کار</Button></article>)}</div>}</CardContent></Card>
                {selectedRoom ? <Card>
                    <CardHeader><CardTitle>جزئیات اتاق {selectedRoom.id}</CardTitle><CardDescription>{selectedRoom.type} · {selectedRoom.floor} · {selectedRoom.capacity}</CardDescription></CardHeader>
                    <CardContent className="grid gap-4 lg:grid-cols-2">
                        <div className="space-y-2 text-sm">
                            <p><span className="text-muted-foreground">وضعیت عملیاتی: </span><strong>{selectedRoom.state}</strong></p>
                            <p><span className="text-muted-foreground">مهمان فعلی: </span>{selectedRoom.guest}</p>
                            <p><span className="text-muted-foreground">زمان خروج: </span>{selectedRoom.checkout}</p>
                            <p><span className="text-muted-foreground">رزرو بعدی: </span>{selectedRoom.nextBooking}</p>
                            <p className="rounded-lg bg-muted/40 p-3 text-xs leading-5 text-muted-foreground">جزئیات نمونه است؛ آزاد یا آماده بودن اتاق، مجوز تخصیص یا دسترس‌پذیری آن در بازه آینده را تضمین نمی‌کند.</p>
                        </div>
                        <form onSubmit={createRoomTask} className="space-y-3 rounded-lg border p-3">
                            <h3 className="font-semibold">درخواست کار نمونه برای اتاق</h3>
                            <label className="grid gap-1.5 text-sm font-medium">نوع درخواست
                                <select value={taskKind} onChange={event => setTaskKind(event.target.value as 'نظافت' | 'نگهداری')} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>نظافت</option><option>نگهداری</option></select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">شرح کار
                                <input required maxLength={240} value={taskDescription} onChange={event => setTaskDescription(event.target.value)} placeholder="شرح درخواست نمونه..." className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <Button type="submit" size="sm">ثبت درخواست محلی</Button>
                        </form>
                    </CardContent>
                </Card> : null}
                {roomTasks.length ? <Card><CardHeader><CardTitle>درخواست‌های ثبت‌شده نمونه</CardTitle><CardDescription>فقط مواردی که در این صفحه ایجاد شده‌اند.</CardDescription></CardHeader><CardContent className="space-y-2">
                    {roomTasks.map(task => <div key={task.id} className="flex flex-wrap items-start justify-between gap-2 rounded-lg border p-3 text-sm"><div><p className="font-medium">{task.id} · اتاق {task.roomId} · {task.kind}</p><p className="mt-1 text-muted-foreground">{task.description}</p></div><span className="text-xs text-muted-foreground">{task.createdAt}</span></div>)}
                </CardContent></Card> : null}
                <p role="status" aria-live="polite" className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground">{notice}</p>
                <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><Wrench className="mt-0.5 size-4 shrink-0" /><span>تخصیص اتاق، ورود/خروج، تغییر وضعیت نظافت و محاسبه دسترس‌پذیری باید در Backend و با کنترل هم‌زمانی انجام شوند.</span></div>
            </main>
        </>
    );
}
