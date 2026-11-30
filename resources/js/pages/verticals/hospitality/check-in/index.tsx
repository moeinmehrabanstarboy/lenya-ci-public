import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { DoorOpen, KeyRound, LogIn, LogOut, RotateCcw, Search } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type ArrivalKind = 'ورود' | 'خروج';
type StayState = 'منتظر پذیرش' | 'در حال اقامت' | 'خروج تکمیل‌شده';
type Arrival = {
    id: string;
    guest: string;
    room: string;
    time: string;
    kind: ArrivalKind;
    state: StayState;
};

const initialArrivals: Arrival[] = [
    { id: 'BK-403', guest: 'مهمان نمونه C', room: '۱۰۲', time: 'ورود · ۱۵:۰۰', kind: 'ورود', state: 'منتظر پذیرش' },
    { id: 'BK-402', guest: 'مهمان نمونه A', room: '۱۰۱', time: 'خروج · ۱۲:۰۰', kind: 'خروج', state: 'در حال اقامت' },
    { id: 'BK-407', guest: 'مهمان نمونه G', room: '۳۰۲', time: 'ورود · ۱۷:۳۰', kind: 'ورود', state: 'منتظر پذیرش' },
    { id: 'BK-404', guest: 'مهمان نمونه D', room: '۲۰۲', time: 'خروج · فردا ۱۱:۰۰', kind: 'خروج', state: 'در حال اقامت' },
];

type PendingOperation = { id: string; kind: 'check-in' | 'check-out' } | null;

export default function HospitalityCheckIn() {
    const [arrivals, setArrivals] = useState(initialArrivals);
    const [kind, setKind] = useState<'همه' | ArrivalKind>('همه');
    const [query, setQuery] = useState('');
    const [pending, setPending] = useState<PendingOperation>(null);
    const [notice, setNotice] = useState('پذیرش و خروج فقط در این سناریوی نمونه نمایش داده می‌شوند.');

    const rows = useMemo(
        () => arrivals.filter(item =>
            (kind === 'همه' || item.kind === kind) &&
            (!query.trim() || [item.id, item.guest, item.room].some(value =>
                value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
            )),
        ),
        [arrivals, kind, query],
    );

    const checkInCount = arrivals.filter(item => item.kind === 'ورود' && item.state === 'منتظر پذیرش').length;
    const stayCount = arrivals.filter(item => item.state === 'در حال اقامت').length;
    const checkedOutCount = arrivals.filter(item => item.state === 'خروج تکمیل‌شده').length;

    const confirmOperation = () => {
        if (!pending) return;
        const target = arrivals.find(item => item.id === pending.id);
        if (!target) {
            setPending(null);
            return;
        }

        if (pending.kind === 'check-in' && target.kind === 'ورود' && target.state === 'منتظر پذیرش') {
            setArrivals(current => current.map(item => item.id === pending.id ? { ...item, state: 'در حال اقامت' } : item));
            setNotice('پذیرش نمونه ' + pending.id + ' فقط در پیش‌نمایش ثبت شد؛ هیچ اتاقی تخصیص واقعی نگرفت.');
        } else if (pending.kind === 'check-out' && target.kind === 'خروج' && target.state === 'در حال اقامت') {
            setArrivals(current => current.map(item => item.id === pending.id ? { ...item, state: 'خروج تکمیل‌شده' } : item));
            setNotice('خروج نمونه ' + pending.id + ' فقط در پیش‌نمایش تکمیل شد؛ اتاق صرفاً در سناریو به صف نظافت می‌رود.');
        }
        setPending(null);
    };

    const resetDemo = () => {
        setArrivals(initialArrivals);
        setKind('همه');
        setQuery('');
        setPending(null);
        setNotice('برنامه پذیرش به داده نمونه اولیه بازگشت.');
    };

    return (
        <>
            <Head title="ورود و خروج مهمانان | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">ورود و خروج مهمانان</h1><Badge variant="outline">نمونه نمایشی</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">بررسی برنامه روزانه و اجرای مرحله‌ای پذیرش و خروج</p>
                    </div>
                    <Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی سناریو</Button>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    همه رزروها و مهمانان ساختگی‌اند. تأییدها فقط state محلی را تغییر می‌دهند؛ احراز هویت، تخصیص اتاق، کلید دیجیتال، صورتحساب و وضعیت واقعی نظافت انجام نمی‌شود.
                </div>

                <section className="grid gap-3 sm:grid-cols-3" aria-label="خلاصه پذیرش نمونه">
                    <Card><CardContent className="flex items-center gap-3 p-4"><LogIn className="size-5 text-muted-foreground" /><div><p className="text-sm text-muted-foreground">منتظر پذیرش</p><p className="text-2xl font-bold tabular-nums">{checkInCount}</p></div></CardContent></Card>
                    <Card><CardContent className="flex items-center gap-3 p-4"><DoorOpen className="size-5 text-muted-foreground" /><div><p className="text-sm text-muted-foreground">در حال اقامت</p><p className="text-2xl font-bold tabular-nums">{stayCount}</p></div></CardContent></Card>
                    <Card><CardContent className="flex items-center gap-3 p-4"><LogOut className="size-5 text-muted-foreground" /><div><p className="text-sm text-muted-foreground">خروج تکمیل‌شده</p><p className="text-2xl font-bold tabular-nums">{checkedOutCount}</p></div></CardContent></Card>
                </section>

                <Card>
                    <CardHeader><CardTitle>برنامه پذیرش</CardTitle><CardDescription>جست‌وجو با کد رزرو، مهمان نمونه یا اتاق</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        <div className="relative">
                            <Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <input aria-label="جست‌وجوی پذیرش" value={query} onChange={event => setQuery(event.target.value)} placeholder="کد رزرو، نام مهمان یا اتاق..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                        </div>
                        <div className="flex flex-wrap gap-2" aria-label="فیلتر نوع برنامه">
                            {(['همه', 'ورود', 'خروج'] as const).map(option => <Button key={option} size="sm" variant={kind === option ? 'default' : 'outline'} aria-pressed={kind === option} onClick={() => setKind(option)}>{option}</Button>)}
                            <Button size="sm" variant="ghost" onClick={() => { setKind('همه'); setQuery(''); }}>پاک‌کردن فیلترها</Button>
                        </div>
                        {rows.length ? (
                            <div className="grid gap-3 md:grid-cols-2">
                                {rows.map(item => {
                                    const canCheckIn = item.kind === 'ورود' && item.state === 'منتظر پذیرش';
                                    const canCheckOut = item.kind === 'خروج' && item.state === 'در حال اقامت';
                                    return (
                                        <article key={item.id} className="rounded-xl border p-4">
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div><p dir="ltr" className="text-left text-sm font-semibold">{item.id}</p><h3 className="mt-1 font-medium">{item.guest}</h3></div>
                                                <Badge variant="outline">{item.state}</Badge>
                                            </div>
                                            <div className="mt-4 grid grid-cols-2 gap-3 text-sm">
                                                <div><p className="text-xs text-muted-foreground">اتاق نمونه</p><p className="mt-1">{item.room}</p></div>
                                                <div><p className="text-xs text-muted-foreground">برنامه</p><p className="mt-1">{item.time}</p></div>
                                            </div>
                                            {pending?.id === item.id ? (
                                                <div className="mt-4 rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید عملیات پذیرش">
                                                    <p className="text-sm font-medium">{pending.kind === 'check-in' ? 'پذیرش این مهمان نمونه را تأیید می‌کنید؟' : 'خروج این مهمان نمونه را تأیید می‌کنید؟'}</p>
                                                    <p className="mt-1 text-xs text-muted-foreground">این تأیید فقط در پیش‌نمایش اعمال می‌شود.</p>
                                                    <div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmOperation}>تأیید نمونه</Button><Button size="sm" variant="outline" onClick={() => setPending(null)}>انصراف</Button></div>
                                                </div>
                                            ) : (
                                                <div className="mt-4 flex flex-wrap gap-2">
                                                    {canCheckIn && <Button size="sm" onClick={() => setPending({ id: item.id, kind: 'check-in' })}><KeyRound className="size-4" /> پذیرش مهمان</Button>}
                                                    {canCheckOut && <Button size="sm" variant="outline" onClick={() => setPending({ id: item.id, kind: 'check-out' })}><LogOut className="size-4" /> ثبت خروج</Button>}
                                                    {!canCheckIn && !canCheckOut && <span className="self-center text-xs text-muted-foreground">{item.state === 'خروج تکمیل‌شده' ? 'خروج این رزرو تکمیل شده است' : 'عملیات فعالی برای این ردیف وجود ندارد'}</span>}
                                                </div>
                                            )}
                                        </article>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="rounded-lg border border-dashed p-8 text-center">
                                <p className="font-medium">موردی مطابق فیلترها وجود ندارد.</p>
                                <p className="mt-1 text-sm text-muted-foreground">فیلترها را پاک کنید تا برنامه کامل نمونه را ببینید.</p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <p className="rounded-lg bg-muted/40 p-3 text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">در اتصال واقعی، پذیرش و خروج باید با کنترل مجوز، revision، idempotency، ثبت audit و بررسی رابطه رزرو/اقامت و اتاق در محدوده Tenant/Workspace/Branch انجام شوند.</p>
            </main>
        </>
    );
}
