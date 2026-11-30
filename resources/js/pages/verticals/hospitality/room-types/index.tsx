import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { Plus, RotateCcw, Search, Users } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type RoomType = { id: string; name: string; capacity: number; rooms: string; beds: string; amenities: string[]; state: 'فعال' | 'در انتظار بررسی' | 'غیرفعال' };
type PendingRoomType = RoomType | null;

const initialTypes: RoomType[] = [
    { id: 'RT-01', name: 'اتاق یک‌تخته', capacity: 1, rooms: '۱۲ اتاق نمونه', beds: '۱ تخت', amenities: ['میز کار', 'حمام اختصاصی'], state: 'فعال' },
    { id: 'RT-02', name: 'اتاق دو تخته', capacity: 2, rooms: '۲۴ اتاق نمونه', beds: '۲ تخت', amenities: ['تلویزیون', 'حمام اختصاصی'], state: 'فعال' },
    { id: 'RT-03', name: 'سوئیت', capacity: 3, rooms: '۱۰ اتاق نمونه', beds: '۱ تخت دو نفره، ۱ مبل تخت‌خواب‌شو', amenities: ['نشیمن', 'یخچال'], state: 'فعال' },
    { id: 'RT-04', name: 'اتاق خانوادگی', capacity: 4, rooms: '۶ اتاق نمونه', beds: '۲ تخت', amenities: ['نشیمن', 'فضای اضافه'], state: 'در انتظار بررسی' },
];

export default function HospitalityRoomTypes() {
    const [types, setTypes] = useState(initialTypes);
    const [query, setQuery] = useState('');
    const [state, setState] = useState<'همه' | RoomType['state']>('همه');
    const [selectedId, setSelectedId] = useState<string | null>('RT-01');
    const [showForm, setShowForm] = useState(false);
    const [name, setName] = useState('');
    const [capacity, setCapacity] = useState('2');
    const [beds, setBeds] = useState('۱ تخت');
    const [amenities, setAmenities] = useState('');
    const [pendingType, setPendingType] = useState<PendingRoomType>(null);
    const [pendingStatus, setPendingStatus] = useState<string | null>(null);
    const [nextId, setNextId] = useState(5);
    const [notice, setNotice] = useState('انواع اتاق و امکانات ساختگی‌اند؛ نرخ و ظرفیت دسترس‌پذیر واقعی محاسبه نمی‌شود.');

    const rows = useMemo(() => types.filter(item =>
        (state === 'همه' || item.state === state) &&
        (!query.trim() || [item.id, item.name, ...item.amenities].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [types, query, state]);
    const selected = types.find(item => item.id === selectedId) ?? null;

    const prepareType = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const capacityValue = Number(capacity);
        if (!name.trim() || !Number.isInteger(capacityValue) || capacityValue < 1 || capacityValue > 20 || !beds.trim()) {
            setNotice('نام، تعداد نفرات صحیح بین ۱ تا ۲۰ و مشخصات تخت لازم است.');
            return;
        }
        const item: RoomType = {
            id: 'RT-' + String(nextId).padStart(2, '0'),
            name: name.trim(),
            capacity: capacityValue,
            rooms: 'تعداد اتاق تعیین نشده',
            beds: beds.trim(),
            amenities: amenities.split(/[،,]/).map(value => value.trim()).filter(Boolean),
            state: 'در انتظار بررسی',
        };
        setPendingType(item);
    };

    const confirmType = () => {
        if (!pendingType) return;
        setTypes(current => [pendingType, ...current]);
        setSelectedId(pendingType.id);
        setNextId(value => value + 1);
        setPendingType(null);
        setShowForm(false);
        setName('');
        setCapacity('2');
        setBeds('۱ تخت');
        setAmenities('');
        setNotice('نوع اتاق نمونه با وضعیت در انتظار بررسی به فهرست محلی اضافه شد؛ اتاقی ایجاد یا تخصیص نیافت.');
    };

    const confirmStatus = () => {
        if (!pendingStatus) return;
        const item = types.find(value => value.id === pendingStatus);
        if (!item) {
            setPendingStatus(null);
            return;
        }
        const next: RoomType['state'] = item.state === 'فعال' ? 'غیرفعال' : 'فعال';
        setTypes(current => current.map(value => value.id === item.id ? { ...value, state: next } : value));
        setPendingStatus(null);
        setNotice('وضعیت نوع اتاق فقط در پیش‌نمایش تغییر کرد؛ دسترس‌پذیری اتاق‌ها تغییر نکرد.');
    };

    const resetDemo = () => {
        setTypes(initialTypes);
        setQuery('');
        setState('همه');
        setSelectedId('RT-01');
        setShowForm(false);
        setName('');
        setCapacity('2');
        setBeds('۱ تخت');
        setAmenities('');
        setPendingType(null);
        setPendingStatus(null);
        setNextId(5);
        setNotice('انواع اتاق به داده نمونه اولیه بازگشتند.');
    };

    const counts = {
        active: types.filter(item => item.state === 'فعال').length,
        review: types.filter(item => item.state === 'در انتظار بررسی').length,
        disabled: types.filter(item => item.state === 'غیرفعال').length,
    };

    return (
        <>
            <Head title="انواع اتاق و ظرفیت | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">انواع اتاق و ظرفیت</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">تعریف گروه اتاق‌ها، ظرفیت، تخت و امکانات</p></div><div className="flex flex-wrap gap-2"><Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی نمونه</Button><Button onClick={() => { setShowForm(value => !value); setPendingType(null); }}><Plus className="size-4" /> نوع اتاق جدید</Button></div></header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">انواع، تعداد و امکانات ساختگی‌اند. تعریف نوع اتاق در این صفحه اتاق واقعی ایجاد نمی‌کند و نرخ، ظرفیت موجود یا دسترس‌پذیری را تعیین نمی‌کند.</div>
                <section className="grid gap-3 sm:grid-cols-3">
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">همه انواع</p><p className="mt-1 text-2xl font-bold">{types.length}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">فعال</p><p className="mt-1 text-2xl font-bold">{counts.active}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">در انتظار بررسی</p><p className="mt-1 text-2xl font-bold">{counts.review}</p></CardContent></Card>
                </section>

                {showForm ? <Card><CardHeader><CardTitle>تعریف نوع اتاق نمونه</CardTitle><CardDescription>ظرفیت و امکانات معرفی می‌شوند؛ تعداد اتاق و نرخ در این مرحله مشخص نمی‌شوند.</CardDescription></CardHeader><CardContent>
                    <form onSubmit={prepareType} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <label className="grid gap-1.5 text-sm font-medium">نام نوع اتاق<input required maxLength={80} value={name} onChange={event => setName(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">ظرفیت نفرات<input required type="number" min="1" max="20" step="1" value={capacity} onChange={event => setCapacity(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <label className="grid gap-1.5 text-sm font-medium">تخت‌ها<input required maxLength={120} value={beds} onChange={event => setBeds(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <label className="grid gap-1.5 text-sm font-medium sm:col-span-2 xl:col-span-2">امکانات (با ویرگول جدا کنید)<input maxLength={240} value={amenities} onChange={event => setAmenities(event.target.value)} placeholder="مثلاً حمام اختصاصی، یخچال" className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></label>
                        <div className="flex items-end justify-end gap-2 sm:col-span-2 xl:col-span-4"><Button type="button" variant="outline" onClick={() => setShowForm(false)}>انصراف</Button><Button type="submit">بازبینی نوع اتاق</Button></div>
                    </form>
                </CardContent></Card> : null}

                {pendingType ? <Card className="border-primary/40"><CardHeader><CardTitle>بازبینی نوع اتاق</CardTitle><CardDescription>نوع اتاق جدید پس از تأیید به فهرست محلی افزوده می‌شود.</CardDescription></CardHeader><CardContent className="space-y-3"><div className="grid gap-3 sm:grid-cols-3 text-sm"><div><p className="text-muted-foreground">نام</p><p className="font-medium">{pendingType.name}</p></div><div><p className="text-muted-foreground">ظرفیت</p><p className="font-medium">{pendingType.capacity} نفر</p></div><div><p className="text-muted-foreground">تخت</p><p className="font-medium">{pendingType.beds}</p></div><div className="sm:col-span-3"><p className="text-muted-foreground">امکانات</p><p>{pendingType.amenities.join('، ') || 'هنوز تعریف نشده'}</p></div></div><div className="flex flex-wrap justify-end gap-2"><Button variant="outline" onClick={() => setPendingType(null)}>لغو پیش‌نویس</Button><Button onClick={confirmType}>تأیید و افزودن محلی</Button></div></CardContent></Card> : null}

                <Card><CardHeader><CardTitle>گروه‌های اتاق</CardTitle><CardDescription>جست‌وجو در نام، شناسه یا امکانات نمونه</CardDescription></CardHeader><CardContent className="space-y-3">
                    <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی نوع اتاق" value={query} onChange={event => setQuery(event.target.value)} placeholder="نام نوع یا امکانات..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                    <div className="flex flex-wrap gap-2">{(['همه', 'فعال', 'در انتظار بررسی', 'غیرفعال'] as const).map(value => <Button key={value} size="sm" variant={state === value ? 'default' : 'outline'} aria-pressed={state === value} onClick={() => setState(value)}>{value}</Button>)}</div>
                    {rows.length ? <div className="grid gap-3 sm:grid-cols-2">{rows.map(item => <article key={item.id} className="rounded-xl border p-4"><div className="flex items-start justify-between gap-2"><div><h3 className="font-semibold">{item.name}</h3><p className="mt-1 text-xs text-muted-foreground">{item.id} · {item.rooms}</p></div><Badge variant="outline">{item.state}</Badge></div><div className="mt-4 flex flex-wrap gap-3 text-sm text-muted-foreground"><span className="inline-flex items-center gap-1"><Users className="size-4" />{item.capacity} نفر</span><span>{item.beds}</span></div><div className="mt-3 rounded-lg bg-muted/50 p-3 text-sm"><span className="text-muted-foreground">امکانات نمونه: </span>{item.amenities.join('، ') || 'تعریف نشده'}</div><div className="mt-4 flex flex-wrap gap-2"><Button size="sm" variant="outline" aria-pressed={selectedId === item.id} onClick={() => setSelectedId(item.id)}>جزئیات</Button><Button size="sm" variant="ghost" onClick={() => setPendingStatus(item.id)}>تغییر وضعیت</Button></div>{pendingStatus === item.id ? <div className="mt-3 rounded-lg border p-3" role="group" aria-label="تأیید تغییر وضعیت نوع اتاق"><p className="text-sm">وضعیت نوع «{item.name}» تغییر کند؟</p><div className="mt-2 flex gap-2"><Button size="sm" onClick={confirmStatus}>تأیید تغییر وضعیت</Button><Button size="sm" variant="outline" onClick={() => setPendingStatus(null)}>انصراف</Button></div></div> : null}</article>)}</div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">نوع اتاقی پیدا نشد.</p><Button size="sm" variant="outline" className="mt-3" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}
                </CardContent></Card>
                {selected ? <Card><CardHeader><CardTitle>جزئیات {selected.name}</CardTitle><CardDescription>{selected.id} · {selected.capacity} نفر ظرفیت نمونه</CardDescription></CardHeader><CardContent className="space-y-2 text-sm"><p><strong>تخت‌ها: </strong>{selected.beds}</p><p><strong>امکانات: </strong>{selected.amenities.join('، ') || 'تعریف نشده'}</p><p><strong>تعداد اتاق منتسب: </strong>{selected.rooms}</p><p className="text-xs text-muted-foreground">تخصیص اتاق به این نوع و تعداد واقعی واحدهای اقامتی از این صفحه انجام نمی‌شود.</p></CardContent></Card> : null}
                <p className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs text-muted-foreground">ظرفیت نهایی، محدودیت نفرات، نرخ فصلی و سیاست تخصیص باید در قرارداد Backend مشخص شوند.</p>
            </main>
        </>
    );
}
