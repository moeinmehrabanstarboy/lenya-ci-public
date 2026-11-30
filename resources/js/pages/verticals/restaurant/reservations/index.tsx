import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { CalendarClock, Check, RotateCcw, Search, Users } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type ReservationState = 'تأییدشده' | 'در انتظار' | 'حاضر' | 'لغوشده';
type Reservation = { id: string; guest: string; date: string; time: string; party: number; zone: string; state: ReservationState; source: string; history: string[] };
type PendingAction = { id: string; kind: 'confirm' | 'arrive' | 'cancel' } | null;

const initialReservations: Reservation[] = [
    { id: 'RS-091', guest: 'مهمان نمونه A', date: 'امروز', time: '۱۹:۰۰', party: 4, zone: 'سالن اصلی', state: 'تأییدشده', source: 'تلفنی', history: ['رزرو نمونه تأیید شد'] },
    { id: 'RS-090', guest: 'مهمان نمونه B', date: 'امروز', time: '۱۹:۳۰', party: 2, zone: 'تراس', state: 'در انتظار', source: 'حضوری', history: ['درخواست رزرو نمونه ثبت شد'] },
    { id: 'RS-089', guest: 'مهمان نمونه C', date: 'امروز', time: '۲۰:۰۰', party: 3, zone: 'سالن اصلی', state: 'حاضر', source: 'تلفنی', history: ['مهمان نمونه اعلام حضور کرد'] },
    { id: 'RS-088', guest: 'مهمان نمونه D', date: 'فردا', time: '۱۲:۳۰', party: 5, zone: 'تراس', state: 'لغوشده', source: 'مستقیم', history: ['رزرو نمونه لغو شد'] },
];

const filters: Array<'همه' | ReservationState> = ['همه', 'تأییدشده', 'در انتظار', 'حاضر', 'لغوشده'];
const zones = ['سالن اصلی', 'تراس', 'سالن خصوصی'];

export default function RestaurantReservations() {
    const [reservations, setReservations] = useState(initialReservations);
    const [state, setState] = useState<'همه' | ReservationState>('همه');
    const [query, setQuery] = useState('');
    const [guest, setGuest] = useState('');
    const [date, setDate] = useState('');
    const [time, setTime] = useState('19:00');
    const [party, setParty] = useState('2');
    const [zone, setZone] = useState(zones[0]);
    const [nextId, setNextId] = useState(92);
    const [pendingAction, setPendingAction] = useState<PendingAction>(null);
    const [cancelReason, setCancelReason] = useState('');
    const [notice, setNotice] = useState('رزروها و زمان‌ها نمونه‌اند؛ میز یا ظرفیت قطعی تخصیص داده نمی‌شود.');

    const visible = useMemo(() => reservations.filter(item =>
        (state === 'همه' || item.state === state) &&
        (!query.trim() || [item.id, item.guest, item.zone, item.time].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [reservations, state, query]);

    const counts = filters.slice(1).map(value => ({ label: value, count: reservations.filter(item => item.state === value).length }));

    const createReservation = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const guests = Number(party);
        if (!guest.trim() || !date || !time || !Number.isInteger(guests) || guests < 1) {
            setNotice('نام مهمان، تاریخ و زمان و تعداد صحیح و مثبت نفرات را وارد کنید.');
            return;
        }
        const id = 'RS-' + String(nextId).padStart(3, '0');
        const draft: Reservation = {
            id, guest: guest.trim(), date, time, party: guests, zone,
            state: 'در انتظار', source: 'پیش‌نمایش',
            history: ['درخواست رزرو در پیش‌نمایش ایجاد شد'],
        };
        setReservations(current => [draft, ...current]);
        setNextId(value => value + 1);
        setGuest('');
        setDate('');
        setTime('19:00');
        setParty('2');
        setState('همه');
        setQuery('');
        setNotice('درخواست نمونه ' + id + ' به فهرست محلی اضافه شد؛ دسترس‌پذیری میز بررسی نشده است.');
    };

    const confirmAction = () => {
        if (!pendingAction) return;
        const item = reservations.find(row => row.id === pendingAction.id);
        if (!item) {
            setPendingAction(null);
            return;
        }
        if (pendingAction.kind === 'confirm' && item.state === 'در انتظار') {
            setReservations(current => current.map(row => row.id === item.id ? { ...row, state: 'تأییدشده', history: [...row.history, 'رزرو نمونه تأیید شد'] } : row));
            setNotice('رزرو نمونه ' + item.id + ' تأیید شد؛ میز قطعی تخصیص نیافت.');
        } else if (pendingAction.kind === 'arrive' && item.state === 'تأییدشده') {
            setReservations(current => current.map(row => row.id === item.id ? { ...row, state: 'حاضر', history: [...row.history, 'حضور مهمان در سناریوی نمونه ثبت شد'] } : row));
            setNotice('حضور مهمان نمونه ' + item.id + ' فقط در پیش‌نمایش ثبت شد.');
        } else if (pendingAction.kind === 'cancel' && (item.state === 'در انتظار' || item.state === 'تأییدشده') && cancelReason.trim()) {
            setReservations(current => current.map(row => row.id === item.id ? { ...row, state: 'لغوشده', history: [...row.history, 'لغو نمونه؛ دلیل: ' + cancelReason.trim()] } : row));
            setNotice('رزرو نمونه ' + item.id + ' لغو شد؛ سیاست لغو یا جریمه اعمال نشده است.');
            setCancelReason('');
        }
        setPendingAction(null);
    };

    const resetDemo = () => {
        setReservations(initialReservations);
        setState('همه');
        setQuery('');
        setGuest('');
        setDate('');
        setTime('19:00');
        setParty('2');
        setZone(zones[0]);
        setNextId(92);
        setPendingAction(null);
        setCancelReason('');
        setNotice('رزروها به داده نمونه اولیه بازگشتند.');
    };

    return (
        <>
            <Head title="رزرو میز و انتظار | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">رزرو میز و صف انتظار</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">ثبت درخواست، تأیید رزرو و پیگیری حضور مهمانان</p></div>
                    <Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی سناریو</Button>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    نام‌ها، تاریخ‌ها و زمان‌ها ساختگی‌اند. این Prototype ظرفیت سالن، هم‌پوشانی رزروها یا تخصیص میز را بررسی نمی‌کند و هیچ میز قطعی یا پیام واقعی برای مهمان ایجاد نمی‌شود.
                </div>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="خلاصه رزروهای نمونه">
                    {counts.map(item => <Card key={item.label}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{item.label}</p><p className="mt-1 text-2xl font-bold tabular-nums">{item.count}</p><p className="text-xs text-muted-foreground">رزرو نمونه</p></CardContent></Card>)}
                </section>

                <Card>
                    <CardHeader><CardTitle>درخواست رزرو جدید</CardTitle><CardDescription>فرم محلی درخواست؛ تأیید نهایی و بررسی ظرفیت در سیستم واقعی به سرور وابسته است.</CardDescription></CardHeader>
                    <CardContent>
                        <form onSubmit={createReservation} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                            <label className="grid gap-1.5 text-sm font-medium sm:col-span-2 xl:col-span-1">نام مهمان نمونه
                                <input required maxLength={80} value={guest} onChange={event => setGuest(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">تاریخ
                                <input type="date" required value={date} onChange={event => setDate(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">زمان
                                <input type="time" required value={time} onChange={event => setTime(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">تعداد نفرات
                                <input type="number" min="1" step="1" required value={party} onChange={event => setParty(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">زون ترجیحی
                                <select value={zone} onChange={event => setZone(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal">{zones.map(value => <option key={value}>{value}</option>)}</select>
                            </label>
                            <div className="flex items-end sm:col-span-2 xl:col-span-5"><Button type="submit"><CalendarClock className="size-4" /> افزودن درخواست نمونه</Button></div>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle>فهرست رزروها</CardTitle><CardDescription>جست‌وجو با کد، نام مهمان یا سالن</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی رزرو" value={query} onChange={event => setQuery(event.target.value)} placeholder="کد رزرو، نام مهمان یا سالن..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                        <div className="flex flex-wrap gap-2" aria-label="فیلتر وضعیت رزرو">{filters.map(value => <Button key={value} size="sm" variant={state === value ? 'default' : 'outline'} aria-pressed={state === value} onClick={() => setState(value)}>{value}</Button>)}</div>
                        {visible.length ? <div className="grid gap-3 md:grid-cols-2">
                            {visible.map(item => <article key={item.id} className="rounded-xl border p-4">
                                <div className="flex items-start justify-between gap-2"><div><p dir="ltr" className="text-left text-sm font-semibold">{item.id}</p><h3 className="mt-1 font-medium">{item.guest}</h3></div><Badge variant="outline">{item.state}</Badge></div>
                                <div className="mt-3 grid grid-cols-2 gap-3 text-sm">
                                    <div><p className="text-xs text-muted-foreground">زمان</p><p className="mt-1">{item.date} · {item.time}</p></div>
                                    <div><p className="text-xs text-muted-foreground">تعداد نفرات</p><p className="mt-1 inline-flex items-center gap-1"><Users className="size-3.5" />{item.party} نفر</p></div>
                                    <div><p className="text-xs text-muted-foreground">زون ترجیحی</p><p className="mt-1">{item.zone}</p></div>
                                    <div><p className="text-xs text-muted-foreground">کانال</p><p className="mt-1">{item.source}</p></div>
                                </div>
                                <div className="mt-3 border-t pt-3"><p className="text-xs font-medium text-muted-foreground">تاریخچه نمونه</p><ul className="mt-1 space-y-1 text-xs text-muted-foreground">{item.history.map((entry, index) => <li key={index}>{entry}</li>)}</ul></div>
                                {pendingAction?.id === item.id ? (
                                    <div className="mt-3 rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید عملیات رزرو">
                                        <p className="text-sm font-medium">{pendingAction.kind === 'confirm' ? 'تأیید این رزرو نمونه؟' : pendingAction.kind === 'arrive' ? 'حضور مهمان نمونه ثبت شود؟' : 'لغو رزرو نمونه را تأیید می‌کنید؟'}</p>
                                        {pendingAction.kind === 'cancel' ? <label className="mt-2 grid gap-1 text-sm">دلیل لغو نمونه<input value={cancelReason} onChange={event => setCancelReason(event.target.value)} maxLength={240} className="h-9 rounded-md border bg-background px-3" /></label> : null}
                                        <div className="mt-3 flex flex-wrap gap-2"><Button size="sm" variant={pendingAction.kind === 'cancel' ? 'destructive' : 'default'} disabled={pendingAction.kind === 'cancel' && !cancelReason.trim()} onClick={confirmAction}>تأیید نمونه</Button><Button size="sm" variant="outline" onClick={() => { setPendingAction(null); setCancelReason(''); }}>انصراف</Button></div>
                                    </div>
                                ) : (
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        {item.state === 'در انتظار' && <Button size="sm" onClick={() => setPendingAction({ id: item.id, kind: 'confirm' })}>تأیید رزرو</Button>}
                                        {item.state === 'تأییدشده' && <Button size="sm" onClick={() => setPendingAction({ id: item.id, kind: 'arrive' })}>ثبت حضور</Button>}
                                        {(item.state === 'در انتظار' || item.state === 'تأییدشده') && <Button size="sm" variant="outline" onClick={() => { setCancelReason(''); setPendingAction({ id: item.id, kind: 'cancel' }); }}>لغو رزرو</Button>}
                                        {item.state === 'حاضر' && <span className="self-center text-xs text-muted-foreground">مهمان در سناریوی نمونه حاضر است.</span>}
                                        {item.state === 'لغوشده' && <span className="self-center text-xs text-muted-foreground">رزرو لغو شده است.</span>}
                                    </div>
                                )}
                            </article>)}
                        </div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">رزروی با این فیلتر پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را تغییر دهید یا درخواست نمونه بسازید.</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}
                    </CardContent>
                </Card>

                <p className="rounded-lg bg-muted/40 p-3 text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">در اتصال واقعی، ظرفیت، تعارض زمانی، تخصیص میز، timezone و پیام‌رسانی باید سمت سرور و در محدوده Tenant/Workspace/Branch کنترل شوند؛ ایجاد و تغییر وضعیت به idempotency، revision، مجوز و audit نیاز دارند.</p>
            </main>
        </>
    );
}
