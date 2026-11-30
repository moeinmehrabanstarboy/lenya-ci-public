import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { CalendarClock, RotateCcw, Search, Users } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type ReservationState = 'در انتظار' | 'تأییدشده' | 'حاضر' | 'لغوشده';
type Reservation = { id: string; guest: string; station: string; device: 'PC' | 'کنسول' | 'کنسول گروهی'; date: string; duration: number; party: number; state: ReservationState; history: string[] };
type PendingAction = { id: string; action: 'approve' | 'arrive' | 'cancel'; reason?: string } | null;

const initialReservations: Reservation[] = [
    { id: 'GR-018', guest: 'مشتری نمونه A', station: 'کنسول ۱', device: 'کنسول', date: 'امروز · ۱۸:۳۰', duration: 90, party: 2, state: 'تأییدشده', history: ['رزرو نمونه تأیید شد'] },
    { id: 'GR-017', guest: 'مشتری نمونه B', station: 'ایستگاه ۲', device: 'PC', date: 'امروز · ۱۹:۰۰', duration: 60, party: 1, state: 'در انتظار', history: ['درخواست رزرو نمونه ثبت شد'] },
    { id: 'GR-016', guest: 'مشتری نمونه C', station: 'هر ایستگاه PC', device: 'PC', date: 'امروز · ۲۰:۰۰', duration: 120, party: 3, state: 'لغوشده', history: ['رزرو نمونه لغو شد'] },
];

const filters: Array<'همه' | ReservationState> = ['همه', 'در انتظار', 'تأییدشده', 'حاضر', 'لغوشده'];

export default function GamingReservations() {
    const [reservations, setReservations] = useState(initialReservations);
    const [state, setState] = useState<'همه' | ReservationState>('همه');
    const [query, setQuery] = useState('');
    const [showForm, setShowForm] = useState(false);
    const [guest, setGuest] = useState('');
    const [device, setDevice] = useState<Reservation['device']>('PC');
    const [station, setStation] = useState('هر ایستگاه سازگار');
    const [date, setDate] = useState('');
    const [time, setTime] = useState('19:00');
    const [duration, setDuration] = useState('60');
    const [party, setParty] = useState('1');
    const [nextId, setNextId] = useState(19);
    const [selectedId, setSelectedId] = useState<string | null>('GR-018');
    const [pendingAction, setPendingAction] = useState<PendingAction>(null);
    const [cancelReason, setCancelReason] = useState('');
    const [notice, setNotice] = useState('رزروها و اطلاعات مشتری ساختگی‌اند؛ هیچ دستگاهی رزرو یا قفل نمی‌شود.');

    const rows = useMemo(() => reservations.filter(item =>
        (state === 'همه' || item.state === state) &&
        (!query.trim() || [item.id, item.guest, item.station, item.device].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [reservations, state, query]);
    const selected = reservations.find(item => item.id === selectedId) ?? null;

    const createReservation = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const durationValue = Number(duration);
        const partyValue = Number(party);
        if (!guest.trim() || !date || !time || !Number.isInteger(durationValue) || durationValue < 1 || durationValue > 1440 || !Number.isInteger(partyValue) || partyValue < 1 || partyValue > 12) {
            setNotice('نام نمایشی، تاریخ، زمان، مدت صحیح و تعداد نفرات معتبر را وارد کنید.');
            return;
        }
        const id = 'GR-' + String(nextId).padStart(3, '0');
        const row: Reservation = {
            id,
            guest: guest.trim(),
            station: station.trim() || 'هر ایستگاه سازگار',
            device,
            date: date + ' · ' + time,
            duration: durationValue,
            party: partyValue,
            state: 'در انتظار',
            history: ['درخواست رزرو نمونه ثبت شد'],
        };
        setReservations(current => [row, ...current]);
        setSelectedId(id);
        setNextId(value => value + 1);
        setGuest('');
        setDate('');
        setTime('19:00');
        setDuration('60');
        setParty('1');
        setShowForm(false);
        setState('همه');
        setQuery('');
        setNotice('درخواست رزرو نمونه ' + id + ' ثبت شد؛ دسترس‌پذیری ایستگاه بررسی نشده است.');
    };

    const confirmAction = () => {
        if (!pendingAction) return;
        const row = reservations.find(item => item.id === pendingAction.id);
        if (!row) {
            setPendingAction(null);
            return;
        }
        const transitions: Record<PendingAction extends null ? never : 'approve' | 'arrive' | 'cancel', ReservationState> = {
            approve: 'تأییدشده',
            arrive: 'حاضر',
            cancel: 'لغوشده',
        };
        const allowed = (pendingAction.action === 'approve' && row.state === 'در انتظار')
            || (pendingAction.action === 'arrive' && row.state === 'تأییدشده')
            || (pendingAction.action === 'cancel' && (row.state === 'در انتظار' || row.state === 'تأییدشده') && Boolean(pendingAction.reason?.trim()));
        if (!allowed) {
            setNotice('وضعیت رزرو برای این عملیات معتبر نیست.');
            setPendingAction(null);
            return;
        }
        const next = transitions[pendingAction.action];
        const event = pendingAction.action === 'cancel'
            ? 'رزرو نمونه لغو شد؛ دلیل: ' + pendingAction.reason
            : pendingAction.action === 'arrive' ? 'حضور مشتری نمونه ثبت شد' : 'رزرو نمونه تأیید شد';
        setReservations(current => current.map(item => item.id === row.id ? { ...item, state: next, history: [...item.history, event] } : item));
        setNotice('وضعیت رزرو نمونه ' + row.id + ' به «' + next + '» تغییر کرد؛ ایستگاه یا نشست واقعی تغییر نکرد.');
        setPendingAction(null);
        setCancelReason('');
    };

    const resetDemo = () => {
        setReservations(initialReservations);
        setState('همه');
        setQuery('');
        setShowForm(false);
        setGuest('');
        setDevice('PC');
        setStation('هر ایستگاه سازگار');
        setDate('');
        setTime('19:00');
        setDuration('60');
        setParty('1');
        setNextId(19);
        setSelectedId('GR-018');
        setPendingAction(null);
        setCancelReason('');
        setNotice('رزروها به داده نمونه اولیه بازگشتند.');
    };

    const counts = filters.slice(1).map(value => ({ label: value, count: reservations.filter(item => item.state === value).length }));

    return (
        <>
            <Head title="رزرو گیم‌نت | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">رزرو و صف انتظار</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">ثبت درخواست رزرو، تأیید و اعلام حضور مشتری</p></div><div className="flex flex-wrap gap-2"><Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی نمونه</Button><Button onClick={() => setShowForm(value => !value)}><CalendarClock className="size-4" /> رزرو جدید</Button></div></header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">رزروها و اطلاعات مشتری ساختگی‌اند. هیچ ایستگاهی قفل یا رزرو قطعی نمی‌شود، پیام دعوتی ارسال نمی‌شود و زمان انتظار/هزینه محاسبه نمی‌شود.</div>
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{counts.map(item => <Card key={item.label}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{item.label}</p><p className="mt-1 text-2xl font-bold tabular-nums">{item.count}</p><p className="text-xs text-muted-foreground">رزرو نمونه</p></CardContent></Card>)}</section>

                {showForm ? <Card><CardHeader><CardTitle>درخواست رزرو جدید</CardTitle><CardDescription>نوع دستگاه، ایستگاه ترجیحی و بازه زمانی را وارد کنید؛ تأیید به معنی رزرو قطعی نیست.</CardDescription></CardHeader><CardContent>
                    <form onSubmit={createReservation} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <label className="grid gap-1.5 text-sm font-medium">مشتری نمونه<input required maxLength={80} value={guest} onChange={event => setGuest(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">نوع دستگاه<select value={device} onChange={event => setDevice(event.target.value as Reservation['device'])} className="h-10 rounded-md border bg-background px-3 font-normal"><option>PC</option><option>کنسول</option><option>کنسول گروهی</option></select></label>
                        <label className="grid gap-1.5 text-sm font-medium">ایستگاه ترجیحی (اختیاری)<input maxLength={80} value={station} onChange={event => setStation(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">تعداد نفرات<input type="number" min="1" max="12" step="1" value={party} onChange={event => setParty(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">تاریخ<input type="date" required value={date} onChange={event => setDate(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">زمان<input type="time" required value={time} onChange={event => setTime(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">مدت نمونه (دقیقه)<input type="number" min="1" max="1440" step="1" value={duration} onChange={event => setDuration(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" /></label>
                        <div className="flex items-end justify-end gap-2"><Button type="button" variant="outline" onClick={() => setShowForm(false)}>انصراف</Button><Button type="submit">ثبت درخواست نمونه</Button></div>
                    </form>
                </CardContent></Card> : null}

                <Card><CardHeader><CardTitle>فهرست رزروها</CardTitle><CardDescription>جست‌وجو با کد رزرو، مشتری نمونه یا ایستگاه</CardDescription></CardHeader><CardContent className="space-y-3">
                    <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی رزرو" value={query} onChange={event => setQuery(event.target.value)} placeholder="کد، مشتری یا ایستگاه..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div>
                    <div className="flex flex-wrap gap-2">{filters.map(value => <Button key={value} size="sm" variant={state === value ? 'default' : 'outline'} aria-pressed={state === value} onClick={() => setState(value)}>{value}</Button>)}</div>
                    {rows.length ? <div className="grid gap-3 md:grid-cols-2">{rows.map(row => <button key={row.id} type="button" aria-pressed={selectedId === row.id} onClick={() => { setSelectedId(row.id); setPendingAction(null); setCancelReason(''); }} className={'rounded-xl border p-4 text-right transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ' + (selectedId === row.id ? 'border-primary bg-muted/30' : '')}>
                        <div className="flex flex-wrap items-start justify-between gap-2"><div><p dir="ltr" className="text-left text-sm font-semibold">{row.id}</p><p className="mt-1 font-medium">{row.guest}</p></div><Badge variant="outline">{row.state}</Badge></div>
                        <div className="mt-3 grid grid-cols-2 gap-3 text-sm"><div><p className="text-xs text-muted-foreground">ایستگاه</p><p className="mt-1">{row.station}</p></div><div><p className="text-xs text-muted-foreground">نوع دستگاه</p><p className="mt-1">{row.device}</p></div><div><p className="text-xs text-muted-foreground">زمان</p><p className="mt-1">{row.date}</p></div><div><p className="text-xs text-muted-foreground">مدت / نفرات</p><p className="mt-1">{row.duration} دقیقه · <Users className="inline size-3.5" /> {row.party}</p></div></div>
                    </button>)}</div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">رزروی مطابق فیلترها پیدا نشد.</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}
                </CardContent></Card>

                {selected ? <Card><CardHeader><CardTitle>جزئیات {selected.id}</CardTitle><CardDescription>{selected.guest} · {selected.state}</CardDescription></CardHeader><CardContent className="space-y-4">
                    <div><h3 className="font-semibold">تاریخچه رزرو</h3><ol className="mt-2 space-y-2 border-r pr-4 text-sm text-muted-foreground">{selected.history.map((entry, index) => <li key={index} className="relative"><span className="absolute -right-[21px] top-1.5 size-2 rounded-full bg-muted-foreground" />{entry}</li>)}</ol></div>
                    <div className="flex flex-wrap gap-2">
                        {selected.state === 'در انتظار' ? <Button size="sm" onClick={() => setPendingAction({ id: selected.id, action: 'approve' })}>بازبینی تأیید رزرو</Button> : null}
                        {selected.state === 'تأییدشده' ? <Button size="sm" onClick={() => setPendingAction({ id: selected.id, action: 'arrive' })}>بازبینی اعلام حضور</Button> : null}
                        {(selected.state === 'در انتظار' || selected.state === 'تأییدشده') ? <Button size="sm" variant="outline" onClick={() => { setCancelReason(''); setPendingAction({ id: selected.id, action: 'cancel' }); }}>لغو رزرو</Button> : null}
                    </div>
                    {pendingAction?.id === selected.id ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید عملیات رزرو"><p className="text-sm font-medium">{pendingAction.action === 'approve' ? 'تأیید رزرو نمونه انجام شود؟' : pendingAction.action === 'arrive' ? 'حضور مشتری نمونه ثبت شود؟' : 'لغو رزرو نمونه تأیید شود؟'}</p>{pendingAction.action === 'cancel' ? <label className="mt-2 grid gap-1 text-sm">دلیل لغو نمونه<input maxLength={180} value={cancelReason} onChange={event => setCancelReason(event.target.value)} className="h-10 rounded-md border bg-background px-3" /></label> : null}<div className="mt-3 flex flex-wrap gap-2"><Button size="sm" variant={pendingAction.action === 'cancel' ? 'destructive' : 'default'} disabled={pendingAction.action === 'cancel' && !cancelReason.trim()} onClick={() => setPendingAction(current => current ? { ...current, reason: current.action === 'cancel' ? cancelReason.trim() : 'تأیید نهایی' } : current)}>بازبینی نهایی</Button><Button size="sm" variant="outline" onClick={() => setPendingAction(null)}>انصراف</Button></div>{pendingAction.reason ? <div className="mt-2 rounded-lg border p-2"><p className="text-xs">تأیید نهایی: {pendingAction.reason}</p><Button size="sm" className="mt-2" onClick={confirmAction}>تأیید عملیات نمونه</Button></div> : null}</div> : null}
                </CardContent></Card> : null}
                <p className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">تعارض رزرو، سازگاری و ظرفیت ایستگاه، قفل هم‌زمانی و شروع نشست باید در سرور بررسی شوند. تأیید این صفحه فقط وضعیت درخواست نمونه را تغییر می‌دهد.</p>
            </main>
        </>
    );
}
