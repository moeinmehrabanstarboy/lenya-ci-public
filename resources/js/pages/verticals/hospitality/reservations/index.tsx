import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { CalendarDays, Filter, Search, Users } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type BookingState = 'تأییدشده' | 'در حال اقامت' | 'در انتظار تأیید' | 'لغوشده';
const bookings = [
    { id: 'BK-402', guest: 'مهمان نمونه A', room: '۱۰۱', dates: '۲۹ آبان تا ۱ آذر', guests: '۲ بزرگسال', state: 'در حال اقامت' as BookingState, source: 'پذیرش' },
    { id: 'BK-403', guest: 'مهمان نمونه C', room: '۱۰۲', dates: '۳۰ آبان تا ۲ آذر', guests: '۱ بزرگسال', state: 'تأییدشده' as BookingState, source: 'مستقیم' },
    { id: 'BK-404', guest: 'مهمان نمونه D', room: '۲۰۲', dates: '۲۹ آبان تا ۲ آذر', guests: '۲ بزرگسال، ۱ کودک', state: 'در حال اقامت' as BookingState, source: 'پذیرش' },
    { id: 'BK-405', guest: 'مهمان نمونه E', room: '۲۰۱', dates: '۱ تا ۳ آذر', guests: '۳ بزرگسال', state: 'در انتظار تأیید' as BookingState, source: 'تلفنی' },
    { id: 'BK-406', guest: 'مهمان نمونه F', room: '۳۰۲', dates: '۲ تا ۴ آذر', guests: '۲ بزرگسال', state: 'لغوشده' as BookingState, source: 'مستقیم' },
];
const states: Array<'همه' | BookingState> = ['همه', 'تأییدشده', 'در حال اقامت', 'در انتظار تأیید', 'لغوشده'];

export default function HospitalityReservations() {
    const [state, setState] = useState<'همه' | BookingState>('همه');
    const [query, setQuery] = useState('');
    const visible = useMemo(() => bookings.filter(b => (state === 'همه' || b.state === state) && (!query.trim() || [b.id, b.guest, b.room].some(v => v.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase())))), [state, query]);

    return (
        <>
            <Head title="رزروهای اقامتگاه | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">رزروها و پذیرش</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">فهرست رزروهای نمونه، ورود و خروج و وضعیت اقامت</p></div><Button disabled title="ثبت رزرو پس از اتصال Backend فعال می‌شود"><CalendarDays className="size-4" /> رزرو جدید</Button></header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">اطلاعات مهمانان، تاریخ‌ها و رزروها ساختگی‌اند. هیچ اتاقی تخصیص نمی‌یابد و رزرو، ورود یا خروج واقعی ثبت نمی‌شود.</div>
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{states.slice(1).map(s => <Card key={s}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{s}</p><p className="mt-1 text-2xl font-bold">{bookings.filter(b => b.state === s).length}</p><p className="text-xs text-muted-foreground">رزرو نمونه</p></CardContent></Card>)}</section>
                <Card><CardHeader><CardTitle>جست‌وجو و وضعیت رزرو</CardTitle><CardDescription>جست‌وجو با کد رزرو، نام مهمان نمونه یا شماره اتاق</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی رزرو" value={query} onChange={e => setQuery(e.target.value)} placeholder="کد رزرو، مهمان یا اتاق..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div><div className="flex flex-wrap gap-2">{states.map(s => <Button key={s} size="sm" variant={state === s ? 'default' : 'outline'} aria-pressed={state === s} onClick={() => setState(s)}>{s}</Button>)}</div><Button size="sm" variant="ghost" onClick={() => { setState('همه'); setQuery(''); }}><Filter className="size-4" /> پاک‌کردن فیلترها</Button></CardContent></Card>
                <Card><CardHeader><CardTitle>فهرست رزروها</CardTitle><CardDescription>{visible.length} رزرو از {bookings.length} مورد نمونه</CardDescription></CardHeader><CardContent>{visible.length ? <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[760px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['کد رزرو', 'مهمان', 'اتاق', 'بازه اقامت نمونه', 'تعداد نفرات', 'کانال', 'وضعیت'].map(x => <th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{visible.map(b => <tr key={b.id}><td dir="ltr" className="px-4 py-3 text-right font-medium">{b.id}</td><td className="px-4 py-3">{b.guest}</td><td className="px-4 py-3">{b.room}</td><td className="px-4 py-3">{b.dates}</td><td className="px-4 py-3"><span className="inline-flex items-center gap-1"><Users className="size-4" />{b.guests}</span></td><td className="px-4 py-3">{b.source}</td><td className="px-4 py-3"><Badge variant="outline">{b.state}</Badge></td></tr>)}</tbody></table></div> : <div className="rounded-lg border border-dashed p-8 text-center">رزروی مطابق فیلترها پیدا نشد.</div>}</CardContent></Card>
                <p className="text-xs leading-5 text-muted-foreground">دسترس‌پذیری، تخصیص اتاق، جلوگیری از رزرو هم‌پوشان، نرخ و تغییر وضعیت فقط باید با پاسخ قطعی سرور نمایش داده شوند.</p>
            </main>
        </>
    );
}
