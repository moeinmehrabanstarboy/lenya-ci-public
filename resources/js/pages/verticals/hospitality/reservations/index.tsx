import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Ban, CalendarDays, Check, Filter, Search, Users } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type BookingState = 'تأییدشده' | 'در حال اقامت' | 'در انتظار تأیید' | 'لغوشده';
type Booking = {
    id: string;
    guest: string;
    room: string;
    dates: string;
    guests: string;
    state: BookingState;
    source: string;
    arrivalDate: string;
    departureDate: string;
};

const initialBookings: Booking[] = [
    { id: 'BK-402', guest: 'مهمان نمونه A', room: '۱۰۱', dates: '۲۹ آبان تا ۱ آذر', guests: '۲ بزرگسال', state: 'در حال اقامت', source: 'پذیرش', arrivalDate: '2026-11-29', departureDate: '2026-12-01' },
    { id: 'BK-403', guest: 'مهمان نمونه C', room: '۱۰۲', dates: '۳۰ آبان تا ۲ آذر', guests: '۱ بزرگسال', state: 'تأییدشده', source: 'مستقیم', arrivalDate: '2026-11-30', departureDate: '2026-12-02' },
    { id: 'BK-404', guest: 'مهمان نمونه D', room: '۲۰۲', dates: '۲۹ آبان تا ۲ آذر', guests: '۲ بزرگسال، ۱ کودک', state: 'در حال اقامت', source: 'پذیرش', arrivalDate: '2026-11-29', departureDate: '2026-12-02' },
    { id: 'BK-405', guest: 'مهمان نمونه E', room: '۲۰۱', dates: '۱ تا ۳ آذر', guests: '۳ بزرگسال', state: 'در انتظار تأیید', source: 'تلفنی', arrivalDate: '2026-12-01', departureDate: '2026-12-03' },
    { id: 'BK-406', guest: 'مهمان نمونه F', room: '۳۰۲', dates: '۲ تا ۴ آذر', guests: '۲ بزرگسال', state: 'لغوشده', source: 'مستقیم', arrivalDate: '2026-12-02', departureDate: '2026-12-04' },
];

const states: Array<'همه' | BookingState> = ['همه', 'تأییدشده', 'در حال اقامت', 'در انتظار تأیید', 'لغوشده'];

export default function HospitalityReservations() {
    const [bookings, setBookings] = useState(initialBookings);
    const [state, setState] = useState<'همه' | BookingState>('همه');
    const [query, setQuery] = useState('');
    const [guestName, setGuestName] = useState('');
    const [arrival, setArrival] = useState('');
    const [departure, setDeparture] = useState('');
    const [guestCount, setGuestCount] = useState('2');
    const [nextId, setNextId] = useState(407);
    const [pendingCancel, setPendingCancel] = useState<string | null>(null);
    const [cancelReason, setCancelReason] = useState('');
    const [pendingAction, setPendingAction] = useState<{ id: string; action: 'approve' | 'check-in' } | null>(null);
    const [editor, setEditor] = useState<{ id: string; mode: 'change' | 'extend' } | null>(null);
    const [editArrival, setEditArrival] = useState('');
    const [editDeparture, setEditDeparture] = useState('');
    const [pendingEdit, setPendingEdit] = useState<{ id: string; mode: 'change' | 'extend'; arrival: string; departure: string } | null>(null);
    const [notice, setNotice] = useState('رزروها نمونه‌اند؛ هیچ اتاقی واقعاً رزرو یا تخصیص داده نمی‌شود.');

    const visible = useMemo(
        () => bookings.filter(booking =>
            (state === 'همه' || booking.state === state) &&
            (!query.trim() || [booking.id, booking.guest, booking.room].some(value =>
                value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
            )),
        ),
        [bookings, state, query],
    );

    const createBooking = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const parsedGuestCount = Number(guestCount);
        if (!guestName.trim() || !arrival || !departure || arrival >= departure
            || !Number.isInteger(parsedGuestCount) || parsedGuestCount < 1 || parsedGuestCount > 20) {
            setNotice('نام مهمان، بازه اقامت معتبر و تعداد صحیح مهمان بین ۱ تا ۲۰ را وارد کنید.');
            return;
        }

        const id = `BK-${nextId}`;
        const booking: Booking = {
            id,
            guest: guestName.trim(),
            room: 'در انتظار تخصیص',
            dates: `${arrival} تا ${departure}`,
            guests: `${guestCount} نفر`,
            state: 'در انتظار تأیید',
            source: 'پیش‌نمایش',
            arrivalDate: arrival,
            departureDate: departure,
        };
        setBookings(current => [booking, ...current]);
        setNextId(value => value + 1);
        setGuestName('');
        setArrival('');
        setDeparture('');
        setGuestCount('2');
        setState('همه');
        setQuery('');
        setNotice(`رزرو نمونه ${id} فقط به فهرست محلی اضافه شد و دسترس‌پذیری اتاق بررسی نشده است.`);
    };

    const confirmBooking = (bookingId: string) => {
        setPendingAction({ id: bookingId, action: 'approve' });
    };

    const checkInBooking = (bookingId: string) => {
        setPendingAction({ id: bookingId, action: 'check-in' });
    };

    const applyPendingAction = () => {
        if (!pendingAction) return;
        const booking = bookings.find(item => item.id === pendingAction.id);
        const expectedState = pendingAction.action === 'approve' ? 'در انتظار تأیید' : 'تأییدشده';
        if (!booking || booking.state !== expectedState) {
            setNotice('وضعیت رزرو تغییر کرده است؛ فهرست را دوباره بررسی کنید.');
            setPendingAction(null);
            return;
        }
        const nextState: BookingState = pendingAction.action === 'approve' ? 'تأییدشده' : 'در حال اقامت';
        setBookings(current => current.map(item => item.id === booking.id ? { ...item, state: nextState } : item));
        setNotice(pendingAction.action === 'approve'
            ? 'رزرو نمونه تأیید شد؛ ظرفیت و تخصیص اتاق هنوز بررسی نشده‌اند.'
            : 'ورود مهمان نمونه فقط در این صفحه ثبت شد؛ پذیرش واقعی انجام نشد.');
        setPendingAction(null);
    };

    const beginEdit = (booking: Booking, mode: 'change' | 'extend') => {
        setEditor({ id: booking.id, mode });
        setEditArrival(booking.arrivalDate);
        setEditDeparture(booking.departureDate);
        setPendingEdit(null);
    };

    const prepareBookingChange = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!editor) return;
        const booking = bookings.find(item => item.id === editor.id);
        if (!booking
            || (editor.mode === 'extend' && booking.state !== 'در حال اقامت')
            || (editor.mode === 'change' && booking.state !== 'در انتظار تأیید' && booking.state !== 'تأییدشده')
            || !editArrival || !editDeparture || editArrival >= editDeparture
            || (editor.mode === 'extend' && (editArrival !== booking.arrivalDate || editDeparture <= booking.departureDate))) {
            setNotice(editor.mode === 'extend'
                ? 'برای تمدید، اقامت باید فعال باشد؛ تاریخ ورود ثابت بماند و تاریخ خروج بعد از خروج فعلی باشد.'
                : 'فقط رزرو در انتظار تأیید یا تأییدشده قابل تغییر است و تاریخ خروج باید بعد از ورود باشد.');
            return;
        }
        setPendingEdit({ id: editor.id, mode: editor.mode, arrival: editArrival, departure: editDeparture });
        setEditor(null);
    };

    const confirmBookingChange = () => {
        if (!pendingEdit) return;
        const booking = bookings.find(item => item.id === pendingEdit.id);
        if (!booking
            || (pendingEdit.mode === 'extend' && booking.state !== 'در حال اقامت')
            || (pendingEdit.mode === 'change' && booking.state !== 'در انتظار تأیید' && booking.state !== 'تأییدشده')
            || !pendingEdit.arrival || !pendingEdit.departure || pendingEdit.arrival >= pendingEdit.departure
            || (pendingEdit.mode === 'extend' && (pendingEdit.arrival !== booking.arrivalDate || pendingEdit.departure <= booking.departureDate))) {
            setNotice('وضعیت یا بازه رزرو در فاصله بازبینی تغییر کرده است؛ دوباره بررسی کنید.');
            setPendingEdit(null);
            return;
        }
        setBookings(current => current.map(item => item.id === pendingEdit.id
            ? { ...item, arrivalDate: pendingEdit.arrival, departureDate: pendingEdit.departure, dates: pendingEdit.arrival + ' تا ' + pendingEdit.departure }
            : item));
        setNotice(pendingEdit.mode === 'extend'
            ? 'تمدید اقامت فقط در نمونه ثبت شد؛ ظرفیت تاریخ جدید بررسی نشده است.'
            : 'تغییر بازه رزرو فقط در نمونه ثبت شد؛ تعارض و دسترس‌پذیری بررسی نشده است.');
        setPendingEdit(null);
    };

    const cancelBooking = (bookingId: string) => {
        const booking = bookings.find(item => item.id === bookingId);
        if (!booking || (booking.state !== 'در انتظار تأیید' && booking.state !== 'تأییدشده')) {
            setPendingCancel(null);
            setCancelReason('');
            setNotice('وضعیت این رزرو دیگر قابل لغو نیست؛ فهرست را دوباره بررسی کنید.');
            return;
        }
        if (!cancelReason.trim()) {
            setNotice('برای لغو نمونه، دلیل را وارد کنید.');
            return;
        }
        setBookings(current => current.map(item => item.id === bookingId ? { ...item, state: 'لغوشده' } : item));
        setPendingCancel(null);
        setCancelReason('');
        setNotice(`رزرو نمونه ${bookingId} در پیش‌نمایش لغو شد؛ دلیل فقط محلی است: ${cancelReason.trim()}`);
    };

    const resetDemo = () => {
        setBookings(initialBookings);
        setState('همه');
        setQuery('');
        setGuestName('');
        setArrival('');
        setDeparture('');
        setGuestCount('2');
        setNextId(407);
        setPendingCancel(null);
        setCancelReason('');
        setPendingAction(null);
        setEditor(null);
        setEditArrival('');
        setEditDeparture('');
        setPendingEdit(null);
        setNotice('سناریوی رزروها به داده نمونه اولیه بازگشت.');
    };

    return (
        <>
            <Head title="رزروهای اقامتگاه | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">رزروها و پذیرش</h1><Badge variant="outline">نمونه نمایشی</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">ثبت درخواست، تأیید رزرو و پیگیری ورود مهمان</p>
                    </div>
                    <Button variant="outline" onClick={resetDemo}><Filter className="size-4" /> بازنشانی سناریو</Button>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    نام‌ها، تاریخ‌ها و رزروها ساختگی‌اند. این Prototype موجودی اتاق و هم‌پوشانی تاریخ‌ها را بررسی نمی‌کند؛ هیچ اتاقی تخصیص نمی‌یابد و رزرو، ورود یا خروج واقعی ثبت نمی‌شود.
                </div>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="خلاصه رزروهای نمونه">
                    {states.slice(1).map(option => <Card key={option}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{option}</p><p className="mt-1 text-2xl font-bold tabular-nums">{bookings.filter(booking => booking.state === option).length}</p><p className="text-xs text-muted-foreground">رزرو نمونه</p></CardContent></Card>)}
                </section>

                <Card>
                    <CardHeader><CardTitle>ایجاد درخواست رزرو نمونه</CardTitle><CardDescription>درخواست با وضعیت «در انتظار تأیید» ساخته می‌شود؛ ظرفیت و نرخ بررسی نمی‌شود.</CardDescription></CardHeader>
                    <CardContent>
                        <form onSubmit={createBooking} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                            <label className="grid gap-1.5 text-sm font-medium sm:col-span-2 xl:col-span-1">
                                نام نمایشی مهمان
                                <input required maxLength={80} value={guestName} onChange={event => setGuestName(event.target.value)} placeholder="مهمان نمونه" className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                تاریخ ورود
                                <input required type="date" value={arrival} onChange={event => setArrival(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                تاریخ خروج
                                <input required type="date" min={arrival || undefined} value={departure} onChange={event => setDeparture(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                تعداد مهمان
                                <input required type="number" min="1" max="20" step="1" value={guestCount} onChange={event => setGuestCount(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <div className="flex items-end"><Button type="submit" className="w-full"><CalendarDays className="size-4" /> افزودن درخواست نمونه</Button></div>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>جست‌وجو و وضعیت رزرو</CardTitle>
                        <CardDescription>جست‌وجو با کد رزرو، نام مهمان نمونه یا شماره اتاق</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div className="relative">
                            <Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <input aria-label="جست‌وجوی رزرو" value={query} onChange={event => setQuery(event.target.value)} placeholder="کد رزرو، مهمان یا اتاق..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                        </div>
                        <div className="flex flex-wrap gap-2" aria-label="فیلتر وضعیت رزرو">
                            {states.map(option => <Button key={option} size="sm" variant={state === option ? 'default' : 'outline'} aria-pressed={state === option} onClick={() => setState(option)}>{option}</Button>)}
                            <Button size="sm" variant="ghost" onClick={() => { setState('همه'); setQuery(''); }}>پاک‌کردن فیلترها</Button>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle>فهرست رزروها</CardTitle><CardDescription>{visible.length} رزرو از {bookings.length} مورد نمونه</CardDescription></CardHeader>
                    <CardContent>
                        {visible.length ? (
                            <div className="grid gap-3 lg:grid-cols-2">
                                {visible.map(booking => (
                                    <article key={booking.id} className="rounded-xl border p-4">
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div><p dir="ltr" className="text-left text-sm font-semibold">{booking.id}</p><h3 className="mt-1 font-semibold">{booking.guest}</h3></div>
                                            <Badge variant="outline">{booking.state}</Badge>
                                        </div>
                                        <div className="mt-4 grid grid-cols-2 gap-3 text-sm">
                                            <div><p className="text-xs text-muted-foreground">اتاق</p><p className="mt-1">{booking.room}</p></div>
                                            <div><p className="text-xs text-muted-foreground">مهمانان</p><p className="mt-1 inline-flex items-center gap-1"><Users className="size-3.5" />{booking.guests}</p></div>
                                            <div><p className="text-xs text-muted-foreground">بازه اقامت</p><p className="mt-1">{booking.dates}</p></div>
                                            <div><p className="text-xs text-muted-foreground">کانال ثبت</p><p className="mt-1">{booking.source}</p></div>
                                        </div>

                                        {editor?.id === booking.id ? (
                                            <form onSubmit={prepareBookingChange} className="mt-4 space-y-3 rounded-lg border border-dashed p-3">
                                                <p className="text-sm font-semibold">{editor.mode === 'extend' ? 'تمدید اقامت نمونه' : 'تغییر بازه رزرو نمونه'}</p>
                                                <div className="grid gap-3 sm:grid-cols-2">
                                                    <label className="grid gap-1.5 text-xs font-medium">تاریخ ورود
                                                        <input type="date" required disabled={editor.mode === 'extend'} value={editArrival} onChange={event => setEditArrival(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                                                    </label>
                                                    <label className="grid gap-1.5 text-xs font-medium">تاریخ خروج جدید
                                                        <input type="date" required min={editArrival || undefined} value={editDeparture} onChange={event => setEditDeparture(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                                                    </label>
                                                </div>
                                                <div className="flex flex-wrap justify-end gap-2">
                                                    <Button size="sm" type="button" variant="outline" onClick={() => setEditor(null)}>انصراف</Button>
                                                    <Button size="sm" type="submit">بازبینی تغییر</Button>
                                                </div>
                                            </form>
                                        ) : null}

                                        {pendingEdit?.id === booking.id ? (
                                            <div className="mt-4 rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید تغییر بازه رزرو">
                                                <p className="text-sm font-semibold">{pendingEdit.mode === 'extend' ? 'تمدید اقامت' : 'تغییر تاریخ رزرو'} تأیید شود؟</p>
                                                <p className="mt-1 text-xs text-muted-foreground">{pendingEdit.arrival} تا {pendingEdit.departure}</p>
                                                <p className="mt-1 text-xs text-muted-foreground">ظرفیت، نرخ و تعارض زمانی هنوز بررسی نشده‌اند.</p>
                                                <div className="mt-3 flex flex-wrap gap-2">
                                                    <Button size="sm" onClick={confirmBookingChange}>تأیید تغییر نمونه</Button>
                                                    <Button size="sm" variant="outline" onClick={() => setPendingEdit(null)}>انصراف</Button>
                                                </div>
                                            </div>
                                        ) : null}

                                        {pendingAction?.id === booking.id ? (
                                            <div className="mt-4 rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید عملیات رزرو">
                                                <p className="text-sm font-semibold">{pendingAction.action === 'approve' ? 'تأیید درخواست رزرو' : 'ثبت ورود مهمان'} انجام شود؟</p>
                                                <p className="mt-1 text-xs text-muted-foreground">عملیات فقط در پیش‌نمایش ثبت می‌شود و اتاق یا هویت مهمان بررسی واقعی نمی‌شود.</p>
                                                <div className="mt-3 flex flex-wrap gap-2">
                                                    <Button size="sm" onClick={applyPendingAction}>تأیید عملیات نمونه</Button>
                                                    <Button size="sm" variant="outline" onClick={() => setPendingAction(null)}>انصراف</Button>
                                                </div>
                                            </div>
                                        ) : null}

                                        {pendingCancel === booking.id ? (
                                            <div className="mt-4 rounded-lg border border-destructive/40 bg-destructive/5 p-3" role="group" aria-label={'تأیید لغو رزرو ' + booking.id}>
                                                <label className="grid gap-1.5 text-sm font-medium">
                                                    دلیل لغو نمونه
                                                    <input value={cancelReason} onChange={event => setCancelReason(event.target.value)} maxLength={240} placeholder="دلیل را وارد کنید..." className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                                                </label>
                                                <div className="mt-3 flex flex-wrap gap-2">
                                                    <Button size="sm" variant="destructive" disabled={!cancelReason.trim()} onClick={() => cancelBooking(booking.id)}><Ban className="size-4" /> تأیید لغو</Button>
                                                    <Button size="sm" variant="outline" onClick={() => { setPendingCancel(null); setCancelReason(''); }}>انصراف</Button>
                                                </div>
                                            </div>
                                        ) : (
                                            <div className="mt-4 flex flex-wrap gap-2">
                                                {booking.state === 'در انتظار تأیید' && <Button size="sm" onClick={() => confirmBooking(booking.id)}><Check className="size-4" /> تأیید نمونه</Button>}
                                                {booking.state === 'تأییدشده' && <Button size="sm" onClick={() => checkInBooking(booking.id)}>ثبت ورود نمونه</Button>}
                                                {(booking.state === 'در انتظار تأیید' || booking.state === 'تأییدشده') && <Button size="sm" variant="outline" onClick={() => beginEdit(booking, 'change')}>تغییر بازه</Button>}
                                                {booking.state === 'در حال اقامت' && <Button size="sm" variant="outline" onClick={() => beginEdit(booking, 'extend')}>تمدید اقامت</Button>}
                                                {(booking.state === 'در انتظار تأیید' || booking.state === 'تأییدشده') && <Button size="sm" variant="outline" onClick={() => { setPendingCancel(booking.id); setCancelReason(''); }}>لغو رزرو</Button>}
                                                {booking.state === 'در حال اقامت' && <span className="self-center text-xs text-muted-foreground">خروج مهمان در صفحه ورود و خروج پیگیری می‌شود.</span>}
                                                {booking.state === 'لغوشده' && <span className="self-center text-xs text-muted-foreground">رزرو لغو شده است</span>}
                                            </div>
                                        )}
                                    </article>
                                ))}
                            </div>
                        ) : (
                            <div className="rounded-lg border border-dashed p-8 text-center">
                                <p className="font-medium">رزروی مطابق فیلترها پیدا نشد.</p>
                                <p className="mt-1 text-sm text-muted-foreground">فیلترها را پاک کنید یا یک درخواست نمونه ایجاد کنید.</p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <p className="rounded-lg bg-muted/40 p-3 text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">در اتصال واقعی، ظرفیت و هم‌پوشانی تاریخ‌ها باید سمت سرور و در محدوده Tenant/Workspace/Branch کنترل شوند. تأیید، لغو و ورود مهمان نیازمند مجوز، idempotency، کنترل revision و audit هستند.</p>
            </main>
        </>
    );
}
