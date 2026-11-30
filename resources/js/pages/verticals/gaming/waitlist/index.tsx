import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { Clock3, ListOrdered, Plus, RotateCcw, Search, UserCheck } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type QueueState = 'در صف' | 'آماده تخصیص' | 'تخصیص‌یافته' | 'لغوشده';
type QueueEntry = {
    id: string;
    guest: string;
    device: 'PC' | 'کنسول' | 'کنسول گروهی';
    partySize: number;
    joined: string;
    waitLabel: string;
    state: QueueState;
    station: string;
    history: string[];
};
type PendingAction = { id: string; kind: 'promote' | 'assign' | 'cancel' } | null;

const initialEntries: QueueEntry[] = [
    { id: 'WL-021', guest: 'مشتری نمونه A', device: 'PC', partySize: 1, joined: '۱۸:۰۵', waitLabel: '۱۲ دقیقه · نمونه', state: 'در صف', station: '—', history: ['ورود به صف نمونه ثبت شد'] },
    { id: 'WL-020', guest: 'مشتری نمونه B', device: 'کنسول گروهی', partySize: 3, joined: '۱۸:۰۰', waitLabel: '۱۷ دقیقه · نمونه', state: 'در صف', station: '—', history: ['ورود به صف نمونه ثبت شد'] },
    { id: 'WL-019', guest: 'مشتری نمونه C', device: 'PC', partySize: 2, joined: '۱۷:۴۰', waitLabel: '—', state: 'آماده تخصیص', station: '—', history: ['نوبت نمونه برای تخصیص آماده شد'] },
    { id: 'WL-018', guest: 'مشتری نمونه D', device: 'کنسول', partySize: 2, joined: '۱۷:۲۵', waitLabel: '—', state: 'لغوشده', station: '—', history: ['نوبت نمونه لغو شد'] },
];

const filters: Array<'همه' | QueueState> = ['همه', 'در صف', 'آماده تخصیص', 'تخصیص‌یافته', 'لغوشده'];
const stationOptions = [
    { label: 'ایستگاه ۲', device: 'PC' },
    { label: 'ایستگاه ۴', device: 'PC' },
    { label: 'کنسول ۱', device: 'کنسول' },
    { label: 'کنسول گروهی ۱', device: 'کنسول گروهی' },
] satisfies Array<{ label: string; device: QueueEntry['device'] }>;

export default function GamingWaitlist() {
    const [entries, setEntries] = useState(initialEntries);
    const [state, setState] = useState<'همه' | QueueState>('همه');
    const [query, setQuery] = useState('');
    const [showForm, setShowForm] = useState(false);
    const [guest, setGuest] = useState('');
    const [device, setDevice] = useState<QueueEntry['device']>('PC');
    const [partySize, setPartySize] = useState('1');
    const [note, setNote] = useState('');
    const [nextId, setNextId] = useState(22);
    const [selectedId, setSelectedId] = useState<string | null>('WL-021');
    const [station, setStation] = useState(stationOptions[0].label);
    const [pendingAction, setPendingAction] = useState<PendingAction>(null);
    const [cancelReason, setCancelReason] = useState('');
    const [notice, setNotice] = useState('صف، زمان انتظار و ایستگاه‌ها ساختگی‌اند؛ هیچ دستگاهی رزرو یا کنترل نمی‌شود.');

    const rows = useMemo(() => entries.filter(item =>
        (state === 'همه' || item.state === state) &&
        (!query.trim() || [item.id, item.guest, item.device, item.station].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [entries, query, state]);

    const selected = entries.find(item => item.id === selectedId) ?? null;
    const usedStations = entries.filter(item => item.state === 'تخصیص‌یافته').map(item => item.station);
    const availableStations = stationOptions.filter(item => item.device === selected?.device && !usedStations.includes(item.label));
    const counts = filters.slice(1).map(value => ({ label: value, count: entries.filter(item => item.state === value).length }));

    const createEntry = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const size = Number(partySize);
        if (!guest.trim() || !Number.isInteger(size) || size < 1 || size > 12) {
            setNotice('نام نمایشی و تعداد صحیح و مثبت نفرات را وارد کنید.');
            return;
        }
        const id = 'WL-' + String(nextId).padStart(3, '0');
        const entry: QueueEntry = {
            id,
            guest: guest.trim(),
            device,
            partySize: size,
            joined: 'اکنون · نمونه',
            waitLabel: 'در صف · زمان نامشخص',
            state: 'در صف',
            station: '—',
            history: ['ورود به صف نمونه ثبت شد', ...(note.trim() ? ['یادداشت: ' + note.trim()] : [])],
        };
        setEntries(current => [...current, entry]);
        setSelectedId(id);
        setNextId(value => value + 1);
        setGuest('');
        setPartySize('1');
        setNote('');
        setShowForm(false);
        setState('همه');
        setQuery('');
        setNotice('نوبت نمونه ' + id + ' به انتهای صف محلی افزوده شد؛ زمان انتظار واقعی برآورد نشده است.');
    };

    const confirmAction = () => {
        if (!pendingAction) return;
        const entry = entries.find(item => item.id === pendingAction.id);
        if (!entry) {
            setPendingAction(null);
            return;
        }

        if (pendingAction.kind === 'promote' && entry.state === 'در صف') {
            setEntries(current => current.map(item => item.id === entry.id
                ? { ...item, state: 'آماده تخصیص', history: [...item.history, 'نوبت نمونه برای تخصیص آماده شد'] }
                : item));
            setNotice('نوبت نمونه ' + entry.id + ' به وضعیت آماده تخصیص رفت.');
        } else if (pendingAction.kind === 'assign' && entry.state === 'آماده تخصیص' && availableStations.some(item => item.label === station)) {
            setEntries(current => current.map(item => item.id === entry.id
                ? { ...item, state: 'تخصیص‌یافته', station, history: [...item.history, 'ایستگاه نمونه ' + station + ' به نوبت متصل شد'] }
                : item));
            setNotice('ایستگاه ' + station + ' فقط در پیش‌نمایش به نوبت ' + entry.id + ' تخصیص یافت؛ نشست یا کنترل دستگاه آغاز نشد.');
        } else if (pendingAction.kind === 'cancel' && (entry.state === 'در صف' || entry.state === 'آماده تخصیص') && cancelReason.trim()) {
            setEntries(current => current.map(item => item.id === entry.id
                ? { ...item, state: 'لغوشده', history: [...item.history, 'لغو نمونه؛ دلیل: ' + cancelReason.trim()] }
                : item));
            setNotice('نوبت نمونه ' + entry.id + ' لغو شد؛ هیچ جایگاه یا هزینه واقعی آزاد/محاسبه نشد.');
            setCancelReason('');
        } else {
            setNotice('عملیات برای وضعیت فعلی نوبت یا ایستگاه انتخاب‌شده مجاز نیست.');
        }
        setPendingAction(null);
    };

    const resetDemo = () => {
        setEntries(initialEntries);
        setState('همه');
        setQuery('');
        setShowForm(false);
        setGuest('');
        setDevice('PC');
        setPartySize('1');
        setNote('');
        setNextId(22);
        setSelectedId('WL-021');
        setStation(stationOptions[0].label);
        setPendingAction(null);
        setCancelReason('');
        setNotice('صف انتظار به داده نمونه اولیه بازگشت.');
    };

    return (
        <>
            <Head title="صف انتظار گیم‌نت | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">صف انتظار حضوری</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">ثبت نوبت، آماده‌سازی، تخصیص ایستگاه و لغو</p></div>
                    <div className="flex flex-wrap gap-2"><Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی سناریو</Button><Button onClick={() => setShowForm(value => !value)}><Plus className="size-4" /> ورود به صف</Button></div>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    صف، زمان‌ها و ایستگاه‌ها ساختگی‌اند. تخصیص فقط در state محلی نمایش داده می‌شود و هیچ نشست، رزرو قطعی، تایمر، دریافت وجه یا فرمانی به دستگاه واقعی ایجاد نمی‌کند.
                </div>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="خلاصه صف نمونه">
                    {counts.map(item => <Card key={item.label}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{item.label}</p><p className="mt-1 text-2xl font-bold tabular-nums">{item.count}</p><p className="text-xs text-muted-foreground">نوبت نمونه</p></CardContent></Card>)}
                </section>

                {showForm ? <Card>
                    <CardHeader><CardTitle>ثبت ورود به صف</CardTitle><CardDescription>نوع تجهیز و تعداد مراجعه‌کنندگان را ثبت کنید؛ زمان انتظار از سرور در محصول واقعی محاسبه می‌شود.</CardDescription></CardHeader>
                    <CardContent>
                        <form onSubmit={createEntry} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <label className="grid gap-1.5 text-sm font-medium">نام نمایشی مشتری
                                <input required maxLength={80} value={guest} onChange={event => setGuest(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">نوع دستگاه
                                <select value={device} onChange={event => setDevice(event.target.value as QueueEntry['device'])} className="h-10 rounded-md border bg-background px-3 font-normal"><option>PC</option><option>کنسول</option><option>کنسول گروهی</option></select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">تعداد نفرات
                                <input type="number" min="1" max="12" step="1" required value={partySize} onChange={event => setPartySize(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">یادداشت (اختیاری)
                                <input maxLength={180} value={note} onChange={event => setNote(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                            <div className="flex justify-end gap-2 sm:col-span-2 xl:col-span-4"><Button type="button" variant="outline" onClick={() => setShowForm(false)}>انصراف</Button><Button type="submit">افزودن به صف نمونه</Button></div>
                        </form>
                    </CardContent>
                </Card> : null}

                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><ListOrdered className="size-5" /> نوبت‌ها</CardTitle><CardDescription>جست‌وجو با شناسه، نام، نوع دستگاه یا ایستگاه تخصیص‌یافته</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی صف انتظار" value={query} onChange={event => setQuery(event.target.value)} placeholder="شناسه، نام یا دستگاه..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                        <div className="flex flex-wrap gap-2" aria-label="فیلتر وضعیت صف">{filters.map(value => <Button key={value} size="sm" variant={state === value ? 'default' : 'outline'} aria-pressed={state === value} onClick={() => setState(value)}>{value}</Button>)}</div>
                        {rows.length ? <div className="grid gap-3 lg:grid-cols-2">
                            {rows.map(item => <button key={item.id} type="button" aria-pressed={selectedId === item.id} onClick={() => { setSelectedId(item.id); setPendingAction(null); setCancelReason(''); }} className={'rounded-xl border p-4 text-right transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ' + (selectedId === item.id ? 'border-primary bg-muted/30' : '')}>
                                <div className="flex flex-wrap items-start justify-between gap-2"><div><p dir="ltr" className="text-left text-sm font-semibold">{item.id}</p><p className="mt-1 font-medium">{item.guest}</p></div><Badge variant="outline">{item.state}</Badge></div>
                                <div className="mt-3 grid grid-cols-2 gap-3 text-sm">
                                    <div><p className="text-xs text-muted-foreground">دستگاه درخواستی</p><p className="mt-1">{item.device}</p></div>
                                    <div><p className="text-xs text-muted-foreground">تعداد نفرات</p><p className="mt-1">{item.partySize}</p></div>
                                    <div><p className="text-xs text-muted-foreground">زمان ورود</p><p className="mt-1">{item.joined}</p></div>
                                    <div><p className="text-xs text-muted-foreground">ایستگاه</p><p className="mt-1">{item.station}</p></div>
                                </div>
                                <p className="mt-3 inline-flex items-center gap-1 text-xs text-muted-foreground"><Clock3 className="size-3.5" /> {item.waitLabel}</p>
                            </button>)}
                        </div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">موردی در صف پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا وضعیت را تغییر دهید.</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}
                    </CardContent>
                </Card>

                {selected ? <Card>
                    <CardHeader><CardTitle>جزئیات نوبت {selected.id}</CardTitle><CardDescription>{selected.guest} · {selected.device} · {selected.state}</CardDescription></CardHeader>
                    <CardContent className="space-y-4">
                        {selected.state === 'در صف' ? <Button size="sm" onClick={() => setPendingAction({ id: selected.id, kind: 'promote' })}>آماده تخصیص کردن نوبت</Button> : null}
                        {selected.state === 'آماده تخصیص' ? <div className="grid gap-2 sm:grid-cols-[1fr_auto]">
                            <label className="grid gap-1.5 text-sm font-medium">ایستگاه آزاد نمونه
                                <select value={station} onChange={event => setStation(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal">{availableStations.map(item => <option key={item.label} value={item.label}>{item.label}</option>)}</select>
                            </label>
                            <div className="flex items-end"><Button size="sm" disabled={availableStations.length === 0} onClick={() => setPendingAction({ id: selected.id, kind: 'assign' })}><UserCheck className="size-4" /> بازبینی تخصیص</Button></div>
                            {availableStations.length === 0 ? <p className="text-xs text-muted-foreground">در گزینه‌های فعلی ایستگاه آزاد نمونه‌ای وجود ندارد.</p> : null}
                        </div> : null}
                        {(selected.state === 'در صف' || selected.state === 'آماده تخصیص') ? <div className="space-y-2 rounded-lg border p-3">
                            <p className="text-sm font-medium">لغو نوبت</p>
                            <input maxLength={180} value={cancelReason} onChange={event => setCancelReason(event.target.value)} placeholder="دلیل لغو نمونه..." className="h-10 w-full rounded-md border bg-background px-3 text-sm" />
                            <Button size="sm" variant="outline" disabled={!cancelReason.trim()} onClick={() => setPendingAction({ id: selected.id, kind: 'cancel' })}>بازبینی لغو</Button>
                        </div> : null}
                        {pendingAction?.id === selected.id ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید عملیات صف">
                            <p className="text-sm font-medium">{pendingAction.kind === 'promote' ? 'این نوبت به وضعیت آماده تخصیص برود؟' : pendingAction.kind === 'assign' ? 'ایستگاه ' + station + ' به این نوبت تخصیص داده شود؟' : 'لغو این نوبت نمونه تأیید شود؟'}</p>
                            <div className="mt-3 flex flex-wrap gap-2"><Button size="sm" variant={pendingAction.kind === 'cancel' ? 'destructive' : 'default'} onClick={confirmAction}>تأیید عملیات نمونه</Button><Button size="sm" variant="outline" onClick={() => setPendingAction(null)}>انصراف</Button></div>
                        </div> : null}
                        <div><h3 className="font-semibold">تاریخچه نوبت</h3><ol className="mt-2 space-y-2 border-r pr-4 text-sm text-muted-foreground">{selected.history.map((item, index) => <li key={index} className="relative"><span className="absolute -right-[21px] top-1.5 size-2 rounded-full bg-muted-foreground" />{item}</li>)}</ol></div>
                    </CardContent>
                </Card> : null}

                <p className="rounded-lg bg-muted/40 p-3 text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">در اتصال واقعی، ترتیب صف، زمان انتظار، تطبیق نوع/ظرفیت ایستگاه، رزرو و شروع نشست باید از سرور دریافت شوند. تخصیص نیازمند قفل هم‌زمانی، idempotency، مجوز، revision و audit در محدوده Tenant/Workspace/Branch است.</p>
            </main>
        </>
    );
}
