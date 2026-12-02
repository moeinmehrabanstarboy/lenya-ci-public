import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Clock3, Gamepad2, Play, Plus, RotateCcw, Search, Square, Timer, Wallet } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type SessionState = 'در حال اجرا' | 'پایان‌یافته' | 'لغوشده';
type Session = {
    id: string;
    station: string;
    customer: string;
    tariff: string;
    started: string;
    elapsed: string;
    state: SessionState;
    services: string[];
};

const initialSessions: Session[] = [
    { id: 'S-204', station: 'ایستگاه ۳', customer: 'مشتری نمونه A', tariff: 'بسته زمانی نمونه', started: '۱۶:۱۰', elapsed: '۰۰:۴۲', state: 'در حال اجرا', services: [] },
    { id: 'S-201', station: 'ایستگاه ۱', customer: 'مشتری نمونه B', tariff: 'تعرفه نمونه PC', started: '۱۵:۲۸', elapsed: '۰۱:۲۴', state: 'در حال اجرا', services: [] },
    { id: 'S-198', station: 'کنسول ۲', customer: 'مشتری نمونه C', tariff: 'بسته نمونه کنسول', started: '۱۴:۰۵', elapsed: '۰۱:۰۰', state: 'پایان‌یافته', services: ['خوراکی نمونه'] },
    { id: 'S-194', station: 'ایستگاه ۵', customer: '—', tariff: '—', started: '۱۳:۱۰', elapsed: '—', state: 'لغوشده', services: [] },
];

const stationOptions = ['ایستگاه ۲', 'ایستگاه ۴', 'کنسول ۱'];
const tariffOptions = ['بسته زمانی نمونه', 'تعرفه نمونه PC', 'بسته نمونه کنسول'];
const serviceOptions = ['نوشیدنی نمونه', 'خوراکی نمونه', 'لوازم جانبی نمونه'];
const states: Array<'همه' | SessionState> = ['همه', 'در حال اجرا', 'پایان‌یافته', 'لغوشده'];

export default function GamingSessions() {
    const [sessions, setSessions] = useState(initialSessions);
    const [state, setState] = useState<'همه' | SessionState>('همه');
    const [query, setQuery] = useState('');
    const [station, setStation] = useState(stationOptions[0]);
    const [tariff, setTariff] = useState(tariffOptions[0]);
    const [customer, setCustomer] = useState('');
    const [pendingEnd, setPendingEnd] = useState<string | null>(null);
    const [serviceSessionId, setServiceSessionId] = useState<string | null>(null);
    const [serviceChoice, setServiceChoice] = useState(serviceOptions[0]);
    const [pendingService, setPendingService] = useState<{ sessionId: string; name: string } | null>(null);
    const [nextId, setNextId] = useState(205);
    const [notice, setNotice] = useState('همه نشست‌ها نمونه‌اند و هیچ کنترل یا ثبت واقعی انجام نمی‌شود.');

    const visible = useMemo(
        () => sessions.filter(session =>
            (state === 'همه' || session.state === state) &&
            (!query.trim() || [session.id, session.station, session.customer].some(value =>
                value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
            )),
        ),
        [sessions, state, query],
    );

    const usedStations = sessions.filter(session => session.state === 'در حال اجرا').map(session => session.station);
    const availableStations = stationOptions.filter(option => !usedStations.includes(option));

    const startSession = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (usedStations.includes(station)) {
            setNotice('این ایستگاه در داده نمونه مشغول است؛ ایستگاه دیگری انتخاب کنید.');
            return;
        }

        const id = `S-${nextId}`;
        setSessions(current => [{
            id,
            station,
            customer: customer.trim() || 'مشتری نمونه جدید',
            tariff,
            started: 'اکنون · نمونه',
            elapsed: 'زمان سرور پس از اتصال',
            state: 'در حال اجرا',
            services: [],
        }, ...current]);
        setNextId(value => value + 1);
        setCustomer('');
        setNotice(`نشست نمونه ${id} در همین پیش‌نمایش آغاز شد؛ هیچ دستگاهی کنترل نشد.`);
    };

    const endSession = (sessionId: string) => {
        setSessions(current => current.map(session =>
            session.id === sessionId && session.state === 'در حال اجرا'
                ? { ...session, state: 'پایان‌یافته' }
                : session,
        ));
        setPendingEnd(null);
        setNotice(`پایان نشست نمونه ${sessionId} فقط در پیش‌نمایش ثبت شد؛ هیچ صورتحسابی محاسبه یا تسویه نشد.`);
    };

    const prepareService = (sessionId: string) => {
        const session = sessions.find(item => item.id === sessionId);
        if (!session || session.state !== 'در حال اجرا') {
            setNotice('خدمت جانبی فقط برای نشست فعال نمونه قابل انتخاب است.');
            return;
        }
        if (session.services.includes(serviceChoice)) {
            setNotice('این خدمت قبلاً به نشست نمونه افزوده شده است.');
            return;
        }
        setPendingService({ sessionId, name: serviceChoice });
    };

    const confirmService = () => {
        if (!pendingService) return;
        const session = sessions.find(item => item.id === pendingService.sessionId);
        if (!session || session.state !== 'در حال اجرا' || session.services.includes(pendingService.name)) {
            setNotice('نشست در فاصله بازبینی تغییر کرده یا خدمت تکراری است.');
            setPendingService(null);
            return;
        }
        setSessions(current => current.map(item => item.id === session.id
            ? { ...item, services: [...item.services, pendingService.name] }
            : item));
        setNotice('خدمت جانبی فقط به نشست نمونه افزوده شد؛ مبلغ، بدهی یا پرداختی ثبت نشد.');
        setPendingService(null);
        setServiceSessionId(null);
    };

    const resetDemo = () => {
        setSessions(initialSessions);
        setState('همه');
        setQuery('');
        setStation(stationOptions[0]);
        setTariff(tariffOptions[0]);
        setCustomer('');
        setPendingEnd(null);
        setServiceSessionId(null);
        setServiceChoice(serviceOptions[0]);
        setPendingService(null);
        setNextId(205);
        setNotice('سناریوی نشست‌ها به داده نمونه اولیه بازگشت.');
    };

    return (
        <>
            <Head title="نشست‌های گیم‌نت | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-bold">نشست‌ها</h1>
                            <Badge variant="outline">نمونه نمایشی</Badge>
                        </div>
                        <p className="mt-2 text-sm text-muted-foreground">انتخاب ایستگاه، شروع نشست و پایان کنترل‌شده در سناریوی نمونه</p>
                    </div>
                    <Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی نمونه</Button>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    نشست‌ها، زمان‌ها و بسته‌ها ساختگی‌اند. تایمر مرجع یا هزینه در مرورگر محاسبه نمی‌شود؛ شروع/پایان فقط state محلی را تغییر می‌دهد و هیچ دستگاه، سرویس یا صورتحساب واقعی تحت تأثیر قرار نمی‌گیرد.
                </div>

                <section className="grid gap-3 sm:grid-cols-3" aria-label="خلاصه نشست‌های نمونه">
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">نشست‌های جاری</p><p className="mt-1 text-2xl font-bold tabular-nums">{sessions.filter(session => session.state === 'در حال اجرا').length}</p><p className="text-xs text-muted-foreground">از داده نمونه محلی</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">پایان‌یافته</p><p className="mt-1 text-2xl font-bold tabular-nums">{sessions.filter(session => session.state === 'پایان‌یافته').length}</p><p className="text-xs text-muted-foreground">بدون تسویه واقعی</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">ایستگاه آزاد در سناریو</p><p className="mt-1 text-2xl font-bold tabular-nums">{availableStations.length}</p><p className="text-xs text-muted-foreground">از گزینه‌های قابل انتخاب نمونه</p></CardContent></Card>
                </section>

                <Card>
                    <CardHeader><CardTitle>شروع نشست نمونه</CardTitle><CardDescription>یک ایستگاه آزاد و بسته نمایشی انتخاب کنید؛ ثبت فقط محلی است.</CardDescription></CardHeader>
                    <CardContent>
                        <form onSubmit={startSession} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <label className="grid gap-1.5 text-sm font-medium">
                                ایستگاه
                                <select value={station} onChange={event => setStation(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                    {stationOptions.map(option => <option key={option} value={option} disabled={usedStations.includes(option)}>{option}{usedStations.includes(option) ? ' · مشغول در نمونه' : ''}</option>)}
                                </select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                بسته یا تعرفه
                                <select value={tariff} onChange={event => setTariff(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                    {tariffOptions.map(option => <option key={option}>{option}</option>)}
                                </select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                شناسه نمایشی مشتری (اختیاری)
                                <input value={customer} onChange={event => setCustomer(event.target.value)} maxLength={60} placeholder="مثلاً مشتری نمونه D" className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <div className="flex items-end">
                                <Button type="submit" className="w-full" disabled={availableStations.length === 0}><Play className="size-4" /> شروع نشست نمونه</Button>
                            </div>
                        </form>
                        {availableStations.length === 0 && <p className="mt-3 text-xs text-muted-foreground">در گزینه‌های فعلی ایستگاه آزاد باقی نمانده است.</p>}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle>فهرست نشست‌ها</CardTitle><CardDescription>جست‌وجو با شناسه نشست، ایستگاه یا مشتری نمونه</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        <div className="relative">
                            <Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <input aria-label="جست‌وجوی نشست" value={query} onChange={event => setQuery(event.target.value)} placeholder="شناسه، ایستگاه یا مشتری..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {states.map(option => <Button key={option} size="sm" variant={state === option ? 'default' : 'outline'} aria-pressed={state === option} onClick={() => setState(option)}>{option}</Button>)}
                        </div>
                        {visible.length ? (
                            <div className="overflow-x-auto rounded-lg border">
                                <table className="w-full min-w-[820px] text-sm">
                                    <thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['شناسه', 'ایستگاه', 'مشتری', 'بسته نمونه', 'خدمات جانبی', 'شروع', 'زمان', 'وضعیت', 'عملیات'].map(label => <th key={label} className="px-4 py-3 font-medium">{label}</th>)}</tr></thead>
                                    <tbody className="divide-y">
                                        {visible.map(session => (
                                            <tr key={session.id}>
                                                <td dir="ltr" className="px-4 py-3 text-right font-medium">{session.id}</td>
                                                <td className="px-4 py-3">{session.station}</td>
                                                <td className="px-4 py-3">{session.customer}</td>
                                                <td className="px-4 py-3">{session.tariff}</td>
                                                <td className="px-4 py-3">{session.services.length ? session.services.join('، ') : 'بدون خدمت نمونه'}</td>
                                                <td className="px-4 py-3">{session.started}</td>
                                                <td className="px-4 py-3"><span className="inline-flex items-center gap-1"><Clock3 className="size-4" />{session.elapsed}</span></td>
                                                <td className="px-4 py-3"><Badge variant="outline">{session.state}</Badge></td>
                                                <td className="px-4 py-3">
                                                    {session.state === 'در حال اجرا'
                                                        ? <div className="flex gap-1"><Button size="sm" variant="outline" onClick={() => { setServiceSessionId(session.id); setPendingService(null); }}><Plus className="size-3.5" /> خدمات</Button><Button size="sm" variant="outline" onClick={() => setPendingEnd(session.id)}><Square className="size-3.5" /> پایان نشست</Button></div>
                                                        : <span className="text-xs text-muted-foreground">بدون عملیات</span>}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <div className="rounded-lg border border-dashed p-8 text-center">
                                <Gamepad2 className="mx-auto size-8 text-muted-foreground" />
                                <p className="mt-3 font-medium">نشستی مطابق جست‌وجو پیدا نشد.</p>
                                <p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا وضعیت را تغییر دهید.</p>
                                <Button className="mt-4" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {pendingEnd && (
                    <Card className="border-destructive/40">
                        <CardHeader><CardTitle>تأیید پایان نشست نمونه</CardTitle><CardDescription>پایان نشست {pendingEnd} فقط در سناریوی فعلی نمایش داده می‌شود. هیچ هزینه یا پرداختی انجام نمی‌شود.</CardDescription></CardHeader>
                        <CardContent className="flex flex-wrap gap-2">
                            <Button variant="destructive" onClick={() => endSession(pendingEnd)}>تأیید پایان نمونه</Button>
                            <Button variant="outline" onClick={() => setPendingEnd(null)}>انصراف</Button>
                        </CardContent>
                    </Card>
                )}

                {serviceSessionId ? <Card><CardHeader><CardTitle>خدمت جانبی برای نشست {serviceSessionId}</CardTitle><CardDescription>انتخاب خدمت فقط به فهرست محلی نشست اضافه می‌شود؛ قیمت یا هزینه‌ای محاسبه نمی‌شود.</CardDescription></CardHeader><CardContent className="space-y-3">
                    <label className="grid max-w-md gap-1.5 text-sm font-medium">خدمت نمونه
                        <select value={serviceChoice} onChange={event => setServiceChoice(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal">{serviceOptions.map(value => <option key={value}>{value}</option>)}</select>
                    </label>
                    <div className="flex flex-wrap gap-2"><Button size="sm" onClick={() => prepareService(serviceSessionId)}>بازبینی خدمت</Button><Button size="sm" variant="outline" onClick={() => setServiceSessionId(null)}>انصراف</Button></div>
                    {pendingService?.sessionId === serviceSessionId ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید خدمت جانبی"><p className="text-sm">«{pendingService.name}» به نشست نمونه اضافه شود؟</p><p className="mt-1 text-xs text-muted-foreground">این اقدام هیچ هزینه، بدهی یا تراکنشی ایجاد نمی‌کند.</p><div className="mt-3 flex gap-2"><Button size="sm" onClick={confirmService}>تأیید افزودن خدمت نمونه</Button><Button size="sm" variant="outline" onClick={() => setPendingService(null)}>انصراف</Button></div></div> : null}
                </CardContent></Card> : null}
                <p className="rounded-lg bg-muted/40 p-3 text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><Timer className="mt-0.5 size-4 shrink-0" /><Wallet className="mt-0.5 size-4 shrink-0" /><span>زمان مرجع، نرخ، هزینه و تسویه باید از سرویس سرور دریافت شوند؛ محاسبه مالی در مرورگر انجام نمی‌شود.</span></div>
            </main>
        </>
    );
}
