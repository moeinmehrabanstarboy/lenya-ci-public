import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Gamepad2, Monitor, MonitorOff, RotateCcw, Search, ShieldAlert, SlidersHorizontal, Wrench } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type StationState = 'آماده' | 'مشغول' | 'رزروشده' | 'نیازمند بررسی' | 'خارج از سرویس';
type Station = { id: string; name: string; type: string; zone: string; state: StationState; session: string; elapsed: string; history: string[] };
const initialStations: Station[] = [
    { id: 'PC-01', name: 'ایستگاه ۱', type: 'PC', zone: 'سالن اصلی', state: 'مشغول', session: 'نشست نمونه S-201', elapsed: '۰۱:۲۴', history: ['نشست نمونه فعال است'] },
    { id: 'PC-02', name: 'ایستگاه ۲', type: 'PC', zone: 'سالن اصلی', state: 'آماده', session: '—', elapsed: '—', history: ['آماده به کار در داده نمونه'] },
    { id: 'PS-01', name: 'کنسول ۱', type: 'PlayStation', zone: 'اتاق کنسول', state: 'رزروشده', session: 'رزرو نمونه R-18', elapsed: 'شروع ۱۸:۳۰', history: ['رزرو نمونه به ایستگاه متصل است'] },
    { id: 'PC-03', name: 'ایستگاه ۳', type: 'PC', zone: 'سالن اصلی', state: 'مشغول', session: 'نشست نمونه S-204', elapsed: '۰۰:۴۲', history: ['نشست نمونه فعال است'] },
    { id: 'XB-01', name: 'کنسول ۲', type: 'Xbox', zone: 'اتاق کنسول', state: 'نیازمند بررسی', session: '—', elapsed: '—', history: ['گزارش نمونه نیاز به بررسی تجهیز'] },
    { id: 'PC-04', name: 'ایستگاه ۴', type: 'PC', zone: 'سالن VIP', state: 'خارج از سرویس', session: '—', elapsed: '—', history: ['خارج از سرویس در داده نمونه'] },
];
const stationStates: StationState[] = ['آماده', 'مشغول', 'رزروشده', 'نیازمند بررسی', 'خارج از سرویس'];
const filters: Array<'همه' | StationState> = ['همه', ...stationStates];

export default function GamingStations() {
    const [stations, setStations] = useState(initialStations);
    const [filter, setFilter] = useState<'همه' | StationState>('همه');
    const [query, setQuery] = useState('');
    const [zone, setZone] = useState('همه ناحیه‌ها');
    const [selectedId, setSelectedId] = useState<string | null>('XB-01');
    const [targetState, setTargetState] = useState<StationState | null>(null);
    const [reason, setReason] = useState('');
    const [notice, setNotice] = useState('وضعیت تجهیزات ساختگی است؛ هیچ سخت‌افزاری کنترل نمی‌شود.');

    const visible = useMemo(() => stations.filter(item =>
        (filter === 'همه' || item.state === filter) &&
        (zone === 'همه ناحیه‌ها' || item.zone === zone) &&
        (!query.trim() || [item.name, item.id, item.type].some(value => value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()))),
    ), [filter, query, zone, stations]);
    const selected = stations.find(item => item.id === selectedId) ?? null;

    const countFor = (value: StationState) => stations.filter(item => item.state === value).length;

    const allowedTargets = (station: Station): StationState[] => {
        if (station.state === 'آماده') return ['نیازمند بررسی'];
        if (station.state === 'نیازمند بررسی') return ['آماده', 'خارج از سرویس'];
        if (station.state === 'خارج از سرویس') return ['آماده'];
        return [];
    };

    const confirmChange = () => {
        if (!selected || !targetState || !reason.trim() || !allowedTargets(selected).includes(targetState)) {
            setNotice('تغییر وضعیت مجاز نیست یا دلیل آن وارد نشده است.');
            return;
        }

        const message = 'تغییر وضعیت نمونه از «' + selected.state + '» به «' + targetState + '»؛ دلیل: ' + reason.trim();
        setStations(current => current.map(item => item.id === selected.id
            ? { ...item, state: targetState, history: [...item.history, message] }
            : item));
        setNotice(message + ' (فقط محلی)');
        setTargetState(null);
        setReason('');
    };

    const resetDemo = () => {
        setStations(initialStations);
        setFilter('همه');
        setQuery('');
        setZone('همه ناحیه‌ها');
        setSelectedId('XB-01');
        setTargetState(null);
        setReason('');
        setNotice('وضعیت ایستگاه‌ها به داده نمونه اولیه بازگشت.');
    };

    return (
        <>
            <Head title="ایستگاه‌ها | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">ایستگاه‌ها و تجهیزات</h1><Badge variant="outline">نمونه نمایشی</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">پایش وضعیت عملیاتی و ثبت دلیل تغییر وضعیت نمونه</p>
                    </div>
                    <Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی سناریو</Button>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    وضعیت دستگاه‌ها ساختگی است. این صفحه به سخت‌افزار، شبکه محلی یا نشست واقعی متصل نیست؛ تغییرها فقط state محلی را به‌روز می‌کنند.
                </div>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" aria-label="خلاصه وضعیت ایستگاه‌ها">
                    {stationStates.map(option => <Card key={option}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{option}</p><p className="mt-1 text-2xl font-bold tabular-nums">{countFor(option)}</p><p className="text-xs text-muted-foreground">ایستگاه نمونه</p></CardContent></Card>)}
                </section>

                <Card>
                    <CardHeader><div className="flex items-center gap-2"><SlidersHorizontal className="size-4" /><CardTitle>جست‌وجو و فیلتر</CardTitle></div><CardDescription>فهرست نمونه ایستگاه‌ها</CardDescription></CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-2">
                        <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی ایستگاه" value={query} onChange={event => setQuery(event.target.value)} placeholder="نام، کد یا نوع دستگاه..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                        <select aria-label="فیلتر ناحیه" value={zone} onChange={event => setZone(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>همه ناحیه‌ها</option><option>سالن اصلی</option><option>اتاق کنسول</option><option>سالن VIP</option></select>
                        <div className="flex flex-wrap gap-2 sm:col-span-2">{filters.map(option => <Button key={option} size="sm" variant={filter === option ? 'default' : 'outline'} aria-pressed={filter === option} onClick={() => setFilter(option)}>{option}</Button>)}</div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><div className="flex flex-wrap items-center justify-between gap-3"><div><CardTitle>فهرست ایستگاه‌ها</CardTitle><CardDescription>{visible.length} مورد از {stations.length} ایستگاه نمونه</CardDescription></div><Button variant="ghost" size="sm" onClick={() => { setFilter('همه'); setQuery(''); setZone('همه ناحیه‌ها'); }}>پاک‌کردن فیلترها</Button></div></CardHeader>
                    <CardContent>
                        {visible.length ? (
                            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                {visible.map(item => <button key={item.id} type="button" aria-pressed={selectedId === item.id} onClick={() => { setSelectedId(item.id); setTargetState(null); setReason(''); }} className={'rounded-xl border p-4 text-right transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ' + (selectedId === item.id ? 'border-primary bg-muted/30' : '')}>
                                    <div className="flex items-start justify-between gap-3"><div className="flex items-center gap-3"><div className="rounded-lg bg-muted p-2">{item.type === 'PC' ? <Monitor className="size-5" /> : <Gamepad2 className="size-5" />}</div><div><h3 className="font-semibold">{item.name}</h3><p dir="ltr" className="text-left text-xs text-muted-foreground">{item.id} · {item.type}</p></div></div><Badge variant={item.state === 'آماده' ? 'secondary' : item.state === 'خارج از سرویس' ? 'destructive' : 'outline'}>{item.state}</Badge></div>
                                    <p className="mt-4 text-sm text-muted-foreground">{item.zone}</p><div className="mt-3 rounded-lg bg-muted/50 p-3 text-sm"><p>{item.session}</p><p className="mt-1 text-xs text-muted-foreground">{item.elapsed}</p></div>
                                </button>)}
                            </div>
                        ) : (
                            <div className="rounded-lg border border-dashed p-10 text-center"><Monitor className="mx-auto size-8 text-muted-foreground" /><p className="mt-3 font-medium">ایستگاهی پیدا نشد</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را تغییر دهید.</p></div>
                        )}
                    </CardContent>
                </Card>

                {selected && (
                    <Card>
                        <CardHeader><CardTitle>جزئیات {selected.name}</CardTitle><CardDescription>{selected.id} · {selected.zone} · وضعیت: {selected.state}</CardDescription></CardHeader>
                        <CardContent className="space-y-4">
                            {selected.state === 'مشغول' || selected.state === 'رزروشده' ? (
                                <div className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground">تغییر وضعیت این ایستگاه تا پایان نشست یا تعیین تکلیف رزرو مجاز نیست. وضعیت نشست و رزرو باید از سرویس مربوطه دریافت شود.</div>
                            ) : (
                                <div className="space-y-3">
                                    <div className="flex flex-wrap gap-2">
                                        {allowedTargets(selected).map(target => <Button key={target} size="sm" variant={target === 'خارج از سرویس' ? 'destructive' : 'outline'} onClick={() => { setTargetState(target); setReason(''); }}><Wrench className="size-4" /> {target === 'نیازمند بررسی' ? 'ثبت نیاز به بررسی' : target === 'خارج از سرویس' ? 'خارج از سرویس کردن' : 'بازگشت به آماده'}</Button>)}
                                    </div>
                                    {targetState && (
                                        <div className="rounded-lg border border-primary/30 bg-muted/40 p-4">
                                            <label className="grid gap-1.5 text-sm font-medium">دلیل تغییر وضعیت
                                                <input required maxLength={240} value={reason} onChange={event => setReason(event.target.value)} placeholder="شرح کوتاه خرابی، بررسی یا تعمیر..." className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                                            </label>
                                            <div className="mt-3 flex flex-wrap gap-2"><Button size="sm" disabled={!reason.trim()} variant={targetState === 'خارج از سرویس' ? 'destructive' : 'default'} onClick={confirmChange}>تأیید تغییر به «{targetState}»</Button><Button size="sm" variant="outline" onClick={() => { setTargetState(null); setReason(''); }}>انصراف</Button></div>
                                        </div>
                                    )}
                                </div>
                            )}

                            <section><h3 className="font-semibold">تاریخچه وضعیت نمونه</h3><ol className="mt-2 space-y-2 border-r pr-4 text-sm text-muted-foreground">{selected.history.map((entry, index) => <li key={index} className="relative"><span className="absolute -right-[21px] top-1.5 size-2 rounded-full bg-muted-foreground" />{entry}</li>)}</ol></section>
                        </CardContent>
                    </Card>
                )}

                <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><ShieldAlert className="mt-0.5 size-4 shrink-0" /><span><MonitorOff className="inline size-4" /> تغییر وضعیت عملیاتی نیازمند مجوز، دلیل، ثبت audit و کنترل هم‌زمانی سمت سرور است؛ هیچ فرمانی به دستگاه واقعی ارسال نمی‌شود.</span></div>
                <p className="rounded-lg bg-muted/40 p-3 text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
            </main>
        </>
    );
}
