import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Clock3, Gamepad2, Search, Timer, Wallet } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type SessionState = 'در حال اجرا' | 'پایان‌یافته' | 'لغوشده';
const sessions = [
    { id: 'S-204', station: 'ایستگاه ۳', customer: 'مشتری نمونه A', tariff: 'بسته زمانی نمونه', started: '۱۶:۱۰', elapsed: '۰۰:۴۲', estimate: 'نمایش داده نمی‌شود', state: 'در حال اجرا' as SessionState },
    { id: 'S-201', station: 'ایستگاه ۱', customer: 'مشتری نمونه B', tariff: 'تعرفه نمونه PC', started: '۱۵:۲۸', elapsed: '۰۱:۲۴', estimate: 'نمایش داده نمی‌شود', state: 'در حال اجرا' as SessionState },
    { id: 'S-198', station: 'کنسول ۲', customer: 'مشتری نمونه C', tariff: 'بسته نمونه کنسول', started: '۱۴:۰۵', elapsed: '۰۱:۰۰', estimate: 'محاسبه سمت سرور', state: 'پایان‌یافته' as SessionState },
    { id: 'S-194', station: 'ایستگاه ۵', customer: '—', tariff: '—', started: '۱۳:۱۰', elapsed: '—', estimate: '—', state: 'لغوشده' as SessionState },
];
const states: Array<'همه' | SessionState> = ['همه', 'در حال اجرا', 'پایان‌یافته', 'لغوشده'];

export default function GamingSessions() {
    const [state, setState] = useState<'همه' | SessionState>('همه');
    const [query, setQuery] = useState('');
    const visible = useMemo(() => sessions.filter(s => (state === 'همه' || s.state === state) && (!query.trim() || [s.id, s.station, s.customer].some(v => v.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase())))), [state, query]);

    return (
        <>
            <Head title="نشست‌های گیم‌نت | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">نشست‌ها</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">پایش نشست‌های نمونه و زمان سپری‌شده نمایشی</p></div><Button disabled title="شروع نشست واقعی در این prototype انجام نمی‌شود"><Gamepad2 className="size-4" /> شروع نشست</Button></header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">نشست‌ها و زمان‌ها ساختگی‌اند. تایمر مرورگر مبنای هزینه نیست و هیچ نشست یا صورتحسابی ایجاد یا تسویه نمی‌شود.</div>
                <section className="grid gap-3 sm:grid-cols-3"><Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">نشست جاری</p><p className="mt-1 text-2xl font-bold">۲</p></CardContent></Card><Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">پایان‌یافته امروز</p><p className="mt-1 text-2xl font-bold">۱۴</p></CardContent></Card><Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">در انتظار تسویه</p><p className="mt-1 text-2xl font-bold">۲</p></CardContent></Card></section>
                <Card><CardHeader><CardTitle>فهرست نشست‌ها</CardTitle><CardDescription>جست‌وجو با شناسه نشست، ایستگاه یا مشتری نمونه</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی نشست" value={query} onChange={e => setQuery(e.target.value)} placeholder="شناسه، ایستگاه یا مشتری..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div><div className="flex flex-wrap gap-2">{states.map(s => <Button key={s} size="sm" variant={state === s ? 'default' : 'outline'} aria-pressed={state === s} onClick={() => setState(s)}>{s}</Button>)}</div>{visible.length ? <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[760px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['شناسه', 'ایستگاه', 'مشتری', 'تعرفه نمونه', 'شروع', 'زمان سپری‌شده', 'وضعیت'].map(x => <th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{visible.map(s => <tr key={s.id}><td dir="ltr" className="px-4 py-3 text-right font-medium">{s.id}</td><td className="px-4 py-3">{s.station}</td><td className="px-4 py-3">{s.customer}</td><td className="px-4 py-3">{s.tariff}</td><td className="px-4 py-3">{s.started}</td><td className="px-4 py-3"><span className="inline-flex items-center gap-1"><Clock3 className="size-4" />{s.elapsed}</span></td><td className="px-4 py-3"><Badge variant="outline">{s.state}</Badge></td></tr>)}</tbody></table></div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">نشستی مطابق جست‌وجو پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا وضعیت را تغییر دهید.</p><Button className="mt-4" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}</CardContent></Card>
                <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><Timer className="mt-0.5 size-4 shrink-0" /><Wallet className="mt-0.5 size-4 shrink-0" /><span>زمان مرجع، نرخ، هزینه و تسویه باید از سرویس سرور دریافت شوند؛ محاسبه مالی در مرورگر انجام نمی‌شود.</span></div>
            </main>
        </>
    );
}
