import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ClipboardCheck, Search, Wrench } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const tasks = [
 { id: 'HK-021', room: '۲۰۱', title: 'نظافت کامل اتاق', assignee: 'تیم نمونه A', priority: 'عادی', state: 'در حال انجام' },
 { id: 'HK-020', room: '۱۰۱', title: 'بازرسی پس از خروج', assignee: 'تیم نمونه B', priority: 'بالا', state: 'در انتظار' },
 { id: 'MT-008', room: '۳۰۱', title: 'بررسی سیستم تهویه', assignee: 'تعمیرات نمونه', priority: 'بالا', state: 'نیازمند بررسی' },
 { id: 'HK-019', room: '۳۰۲', title: 'آماده‌سازی اتاق', assignee: 'تیم نمونه A', priority: 'عادی', state: 'تکمیل‌شده' },
];
export default function HospitalityHousekeeping() {
 const [state, setState] = useState('همه');
 const [query, setQuery] = useState('');
 const rows = useMemo(() => tasks.filter(x => (state === 'همه' || x.state === state) && (!query.trim() || [x.id,x.room,x.title,x.assignee].some(v => v.toLowerCase().includes(query.trim().toLowerCase())))), [state,query]);
 return <><Head title="خانه‌داری و نگهداری | لنیا" /><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">خانه‌داری و نگهداری</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">تابلوی کارهای نظافت، بازرسی و تعمیرات</p></div><Button disabled title="ثبت وظیفه واقعی در دسترس نیست"><ClipboardCheck className="size-4" /> وظیفه جدید</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">وظایف، کارکنان و اتاق‌ها ساختگی‌اند. تکمیل وظیفه یا تغییر وضعیت واقعی ثبت نمی‌شود.</div>
 <section className="grid gap-3 sm:grid-cols-3">{['در انتظار','در حال انجام','نیازمند بررسی'].map(x => <Card key={x}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{x}</p><p className="mt-1 text-2xl font-bold">{tasks.filter(t => t.state === x).length}</p></CardContent></Card>)}</section>
 <Card><CardHeader><CardTitle>فهرست وظایف</CardTitle><CardDescription>جست‌وجو با اتاق، شناسه یا مسئول نمونه</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی وظیفه" value={query} onChange={e => setQuery(e.target.value)} placeholder="اتاق، وظیفه یا مسئول..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm" /></div><div className="flex flex-wrap gap-2">{['همه','در انتظار','در حال انجام','نیازمند بررسی','تکمیل‌شده'].map(x => <Button key={x} size="sm" variant={state === x ? 'default' : 'outline'} aria-pressed={state === x} onClick={() => setState(x)}>{x}</Button>)}</div>{rows.length ? <div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[650px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['شناسه','اتاق','وظیفه','مسئول نمونه','اولویت','وضعیت'].map(x => <th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x => <tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td className="px-4 py-3">{x.room}</td><td className="px-4 py-3">{x.title}</td><td className="px-4 py-3">{x.assignee}</td><td className="px-4 py-3">{x.priority}</td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td></tr>)}</tbody></table></div> : <div className="rounded-lg border border-dashed p-8 text-center">وظیفه‌ای مطابق فیلترها پیدا نشد.</div>}</CardContent></Card>
 <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><Wrench className="mt-0.5 size-4 shrink-0" /><span>تخصیص نیرو، ثبت تکمیل کار و تغییر وضعیت اتاق نیازمند API، مجوز و ثبت audit در Backend هستند.</span></div>
 </main></>;
}
