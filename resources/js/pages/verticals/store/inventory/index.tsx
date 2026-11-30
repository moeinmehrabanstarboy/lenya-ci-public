import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ArrowDownLeft, ArrowUpRight, Boxes, Search, Warehouse } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type Movement = { id: string; item: string; location: string; kind: 'ورود خرید' | 'فروش' | 'انتقال' | 'تعدیل'; quantity: string; date: string; reference: string };
const sample: Movement[] = [
    { id: 'MV-104', item: 'قهوه آسیاب‌شده', location: 'انبار اصلی', kind: 'ورود خرید', quantity: '+۲۴ بسته', date: 'امروز · ۰۹:۴۰', reference: 'PO-204' },
    { id: 'MV-103', item: 'ماگ سرامیکی', location: 'شعبه مرکزی', kind: 'فروش', quantity: '−۳ عدد', date: 'امروز · ۰۹:۱۵', reference: 'SO-891' },
    { id: 'MV-102', item: 'چای ممتاز', location: 'انبار اصلی ← شعبه غرب', kind: 'انتقال', quantity: '−۶ بسته', date: 'دیروز · ۱۷:۲۰', reference: 'TR-018' },
    { id: 'MV-101', item: 'بطری آب', location: 'انبار اصلی', kind: 'تعدیل', quantity: '+۲ عدد', date: 'دیروز · ۱۵:۰۵', reference: 'ADJ-011' },
];
const kinds = ['همه', 'ورود خرید', 'فروش', 'انتقال', 'تعدیل'] as const;

export default function StoreInventory() {
    const [kind, setKind] = useState<typeof kinds[number]>('همه');
    const [query, setQuery] = useState('');
    const rows = useMemo(() => sample.filter(row => (kind === 'همه' || row.kind === kind) && (!query.trim() || [row.item, row.id, row.reference, row.location].some(x => x.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase())))), [kind, query]);

    return (
        <>
            <Head title="موجودی و گردش انبار | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"><div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">موجودی و گردش انبار</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">نمایش مانده‌ها و رویدادهای نمونه کالا در محل‌های مختلف</p></div><Button disabled title="ثبت گردش واقعی نیازمند API است"><Boxes className="size-4" /> ثبت تعدیل</Button></header>
                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">مقادیر و گردش‌ها ساختگی‌اند. هیچ انتقال یا تعدیل واقعی موجودی انجام نمی‌شود.</div>
                <section className="grid gap-3 sm:grid-cols-3"><Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">انبارهای نمونه</p><p className="mt-1 text-2xl font-bold">۳</p></CardContent></Card><Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">اقلام کم‌موجودی</p><p className="mt-1 text-2xl font-bold">۷</p></CardContent></Card><Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">گردش‌های امروز</p><p className="mt-1 text-2xl font-bold">۱۲</p></CardContent></Card></section>
                <Card><CardHeader><CardTitle>گردش موجودی</CardTitle><CardDescription>جست‌وجو در کالا، محل، شناسه رویداد یا سند مرجع</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی گردش" value={query} onChange={e => setQuery(e.target.value)} placeholder="جست‌وجو..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div><div className="flex flex-wrap gap-2">{kinds.map(k => <Button key={k} size="sm" variant={kind === k ? 'default' : 'outline'} aria-pressed={kind === k} onClick={() => setKind(k)}>{k}</Button>)}</div>{rows.length ? <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[680px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['رویداد', 'کالا', 'محل', 'نوع', 'مقدار نمونه', 'زمان', 'سند مرجع'].map(x => <th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(row => <tr key={row.id}><td dir="ltr" className="px-4 py-3 text-right">{row.id}</td><td className="px-4 py-3 font-medium">{row.item}</td><td className="px-4 py-3">{row.location}</td><td className="px-4 py-3"><Badge variant="outline">{row.kind}</Badge></td><td className="px-4 py-3"><span className="inline-flex items-center gap-1">{row.quantity.startsWith('+') ? <ArrowDownLeft className="size-4" /> : <ArrowUpRight className="size-4" />}{row.quantity}</span></td><td className="px-4 py-3">{row.date}</td><td dir="ltr" className="px-4 py-3 text-right">{row.reference}</td></tr>)}</tbody></table></div> : <div className="rounded-lg border border-dashed p-8 text-center"><Warehouse className="mx-auto size-7 text-muted-foreground" /><p className="mt-2 font-medium">گردشی پیدا نشد</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setKind('همه'); setQuery(''); }}>پاک‌کردن فیلترها</Button></div>}</CardContent></Card>
                <p className="text-xs leading-5 text-muted-foreground">موجودی قابل فروش، رزروشده و در راه باید از API دریافت شود. تعدیل و انتقال نیازمند مجوز، تأیید اثر، کنترل هم‌زمانی و audit هستند.</p>
            </main>
        </>
    );
}
