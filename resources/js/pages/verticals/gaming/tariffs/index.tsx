import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { Gamepad2, Plus, RotateCcw, Search, Timer, Wallet } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type DeviceType = 'PC' | 'کنسول' | 'کنسول گروهی';
type Tariff = { id: string; name: string; duration: number; device: DeviceType; note: string; state: 'فعال' | 'غیرفعال' };
type PendingTariff = Tariff | null;

const initialTariffs: Tariff[] = [
    { id: 'TF-01', name: 'بسته کوتاه', duration: 30, device: 'PC', note: 'برای استفاده کوتاه', state: 'فعال' },
    { id: 'TF-02', name: 'بسته استاندارد', duration: 60, device: 'PC', note: 'بازه زمانی متداول', state: 'فعال' },
    { id: 'TF-03', name: 'بسته گروهی', duration: 120, device: 'کنسول گروهی', note: 'برای چند نفر', state: 'فعال' },
];

export default function GamingTariffs() {
    const [tariffs, setTariffs] = useState(initialTariffs);
    const [query, setQuery] = useState('');
    const [deviceFilter, setDeviceFilter] = useState<'همه' | DeviceType>('همه');
    const [stateFilter, setStateFilter] = useState<'همه' | 'فعال' | 'غیرفعال'>('همه');
    const [showForm, setShowForm] = useState(false);
    const [name, setName] = useState('');
    const [duration, setDuration] = useState('60');
    const [device, setDevice] = useState<DeviceType>('PC');
    const [note, setNote] = useState('');
    const [pendingTariff, setPendingTariff] = useState<PendingTariff>(null);
    const [pendingStatus, setPendingStatus] = useState<string | null>(null);
    const [selectedId, setSelectedId] = useState<string | null>('TF-01');
    const [nextId, setNextId] = useState(4);
    const [notice, setNotice] = useState('تعرفه و بسته‌ها نمونه‌اند؛ هیچ قیمت، مالیات یا قاعده گردکردنی تعریف نشده است.');

    const rows = useMemo(() => tariffs.filter(item =>
        (deviceFilter === 'همه' || item.device === deviceFilter) &&
        (stateFilter === 'همه' || item.state === stateFilter) &&
        (!query.trim() || [item.id, item.name, item.note, item.device].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [tariffs, query, deviceFilter, stateFilter]);
    const prepareTariff = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const minutes = Number(duration);
        if (!name.trim() || !Number.isInteger(minutes) || minutes < 1 || minutes > 1440) {
            setNotice('نام بسته و مدت صحیح بین ۱ تا ۱۴۴۰ دقیقه لازم است.');
            return;
        }
        const item: Tariff = {
            id: 'TF-' + String(nextId).padStart(2, '0'),
            name: name.trim(),
            duration: minutes,
            device,
            note: note.trim() || 'بدون توضیح',
            state: 'فعال',
        };
        setPendingTariff(item);
    };

    const confirmTariff = () => {
        if (!pendingTariff) return;
        setTariffs(current => [pendingTariff, ...current]);
        setSelectedId(pendingTariff.id);
        setNextId(value => value + 1);
        setPendingTariff(null);
        setShowForm(false);
        setName('');
        setDuration('60');
        setNote('');
        setNotice('بسته زمانی نمونه به فهرست محلی افزوده شد؛ قیمت یا سیاست تجاری تعیین نشده است.');
    };

    const confirmStatus = () => {
        if (!pendingStatus) return;
        const item = tariffs.find(value => value.id === pendingStatus);
        if (!item) {
            setPendingStatus(null);
            return;
        }
        const next = item.state === 'فعال' ? 'غیرفعال' : 'فعال';
        setTariffs(current => current.map(value => value.id === item.id ? { ...value, state: next } : value));
        setPendingStatus(null);
        setNotice('وضعیت بسته «' + item.name + '» فقط در پیش‌نمایش به «' + next + '» تغییر کرد.');
    };

    const resetDemo = () => {
        setTariffs(initialTariffs);
        setQuery('');
        setDeviceFilter('همه');
        setStateFilter('همه');
        setShowForm(false);
        setName('');
        setDuration('60');
        setDevice('PC');
        setNote('');
        setPendingTariff(null);
        setPendingStatus(null);
        setSelectedId('TF-01');
        setNextId(4);
        setNotice('تعرفه‌ها به داده نمونه اولیه بازگشتند.');
    };

    return (
        <>
            <Head title="تعرفه‌ها و بسته‌ها | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">تعرفه‌ها و بسته‌های زمانی</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">مدیریت ساختار مدت و سازگاری بسته با نوع دستگاه</p></div>
                    <div className="flex flex-wrap gap-2"><Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی نمونه</Button><Button onClick={() => { setShowForm(value => !value); setPendingTariff(null); }}><Plus className="size-4" /> بسته جدید</Button></div>
                </header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">این بسته‌ها نمونه مفهومی‌اند. قیمت، ارز، مالیات، حداقل زمان، گردکردن و هزینه اضافه از سوی این صفحه تعیین نمی‌شود؛ تعرفه واقعی باید از هسته محصول و مالی بیاید.</div>
                <section className="grid gap-3 sm:grid-cols-3">
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">همه بسته‌ها</p><p className="mt-1 text-2xl font-bold">{tariffs.length}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">فعال</p><p className="mt-1 text-2xl font-bold">{tariffs.filter(item => item.state === 'فعال').length}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">غیرفعال</p><p className="mt-1 text-2xl font-bold">{tariffs.filter(item => item.state === 'غیرفعال').length}</p></CardContent></Card>
                </section>

                {showForm ? <Card><CardHeader><CardTitle>تعریف بسته زمانی نمونه</CardTitle><CardDescription>فقط نام، مدت و نوع دستگاه ثبت می‌شود؛ مبلغی وارد نمی‌شود.</CardDescription></CardHeader><CardContent>
                    <form onSubmit={prepareTariff} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <label className="grid gap-1.5 text-sm font-medium">نام بسته<input required maxLength={80} value={name} onChange={event => setName(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">مدت (دقیقه)<input required type="number" min="1" max="1440" step="1" value={duration} onChange={event => setDuration(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">نوع دستگاه<select value={device} onChange={event => setDevice(event.target.value as DeviceType)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>PC</option><option>کنسول</option><option>کنسول گروهی</option></select></label>
                        <label className="grid gap-1.5 text-sm font-medium">توضیح اختیاری<input maxLength={180} value={note} onChange={event => setNote(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <div className="flex flex-wrap justify-end gap-2 sm:col-span-2 xl:col-span-4"><Button type="button" variant="outline" onClick={() => setShowForm(false)}>انصراف</Button><Button type="submit">بازبینی بسته</Button></div>
                    </form>
                </CardContent></Card> : null}

                {pendingTariff ? <Card className="border-primary/40"><CardHeader><CardTitle>بازبینی بسته زمانی</CardTitle><CardDescription>پیش از افزودن به فهرست نمونه بررسی کنید.</CardDescription></CardHeader><CardContent className="space-y-3"><div className="grid gap-3 sm:grid-cols-3 text-sm"><div><p className="text-muted-foreground">نام</p><p className="font-medium">{pendingTariff.name}</p></div><div><p className="text-muted-foreground">مدت</p><p className="font-medium">{pendingTariff.duration} دقیقه</p></div><div><p className="text-muted-foreground">نوع دستگاه</p><p className="font-medium">{pendingTariff.device}</p></div></div><div className="flex flex-wrap justify-end gap-2"><Button variant="outline" onClick={() => setPendingTariff(null)}>لغو پیش‌نویس</Button><Button onClick={confirmTariff}>تأیید و افزودن محلی</Button></div></CardContent></Card> : null}

                <Card><CardHeader><CardTitle>فهرست بسته‌ها</CardTitle><CardDescription>جست‌وجو و فیلتر بر اساس دستگاه و وضعیت</CardDescription></CardHeader><CardContent className="space-y-3">
                    <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی بسته زمانی" value={query} onChange={event => setQuery(event.target.value)} placeholder="نام، شناسه یا توضیح..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                    <div className="grid gap-3 sm:grid-cols-2"><select aria-label="فیلتر نوع دستگاه" value={deviceFilter} onChange={event => setDeviceFilter(event.target.value as typeof deviceFilter)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>همه</option><option>PC</option><option>کنسول</option><option>کنسول گروهی</option></select><select aria-label="فیلتر وضعیت" value={stateFilter} onChange={event => setStateFilter(event.target.value as typeof stateFilter)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>همه</option><option>فعال</option><option>غیرفعال</option></select></div>
                    {rows.length ? <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{rows.map(item => <article key={item.id} className="rounded-xl border p-4"><div className="flex items-start justify-between gap-2"><div><h3 className="font-semibold">{item.name}</h3><p className="mt-1 text-xs text-muted-foreground">{item.id} · {item.device}</p></div><Badge variant="outline">{item.state}</Badge></div><div className="mt-4 flex items-center gap-2 rounded-lg bg-muted/50 p-3"><Timer className="size-5 text-muted-foreground" /><span className="font-semibold">{item.duration} دقیقه</span></div><p className="mt-3 text-sm text-muted-foreground">{item.note}</p><p className="mt-3 flex items-center gap-2 text-xs text-muted-foreground"><Wallet className="size-4" /> قیمت: فقط از سرویس مصوب دریافت می‌شود</p><div className="mt-4 flex flex-wrap gap-2"><Button size="sm" variant="outline" aria-pressed={selectedId === item.id} onClick={() => { setSelectedId(item.id); setNotice('بسته برای بررسی در پیش‌نمایش انتخاب شد؛ نشست یا هزینه‌ای ایجاد نشده است.'); }}><Gamepad2 className="size-4" /> انتخاب نمونه</Button><Button size="sm" variant="ghost" onClick={() => setPendingStatus(item.id)}>تغییر وضعیت</Button></div>{pendingStatus === item.id ? <div className="mt-3 rounded-lg border p-3" role="group" aria-label="تأیید تغییر وضعیت بسته"><p className="text-sm">وضعیت بسته به {item.state === 'فعال' ? 'غیرفعال' : 'فعال'} تغییر کند؟</p><div className="mt-2 flex gap-2"><Button size="sm" onClick={confirmStatus}>تأیید تغییر وضعیت</Button><Button size="sm" variant="outline" onClick={() => setPendingStatus(null)}>انصراف</Button></div></div> : null}</article>)}</div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">بسته‌ای پیدا نشد.</p><Button size="sm" variant="outline" className="mt-3" onClick={() => { setQuery(''); setDeviceFilter('همه'); setStateFilter('همه'); }}>پاک‌کردن فیلترها</Button></div>}
                </CardContent></Card>
                <p className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs text-muted-foreground">انتخاب بسته در این صفحه فقط نمایشی است؛ شروع نشست، رزرو ایستگاه و محاسبه هزینه انجام نمی‌شود.</p>
            </main>
        </>
    );
}
