import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { CalendarRange, Search } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const rates=[
 {id:'RT-01',room:'اتاق یک‌تخته',season:'عادی',period:'۱ تا ۱۵ آذر',plan:'اقامت با صبحانه',price:'نرخ تعیین نشده',state:'پیش‌نویس'},
 {id:'RT-02',room:'اتاق دو تخته',season:'پرتردد',period:'۲۰ تا ۳۰ آذر',plan:'اقامت با صبحانه',price:'نرخ تعیین نشده',state:'نیازمند بررسی'},
 {id:'RT-03',room:'سوئیت',season:'تعطیلات',period:'۱ تا ۵ دی',plan:'اقامت بدون وعده',price:'نرخ تعیین نشده',state:'پیش‌نویس'},
 {id:'RT-04',room:'اتاق خانوادگی',season:'عادی',period:'۶ تا ۲۰ دی',plan:'اقامت با صبحانه',price:'نرخ تعیین نشده',state:'غیرفعال'},
];
export default function HospitalityRates(){
 const [query,setQuery]=useState(''); const [season,setSeason]=useState('همه فصل‌ها');
 const rows=useMemo(()=>rates.filter(x=>(season==='همه فصل‌ها'||x.season===season)&&(!query.trim()||[x.id,x.room,x.plan].some(v=>v.toLowerCase().includes(query.trim().toLowerCase())))),[query,season]);
 return <><Head title="نرخ‌ها و فصل‌ها | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">نرخ‌ها و فصل‌ها</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">برنامه نرخ‌گذاری بر اساس نوع اتاق، بازه و طرح اقامت</p></div><Button disabled title="ثبت نرخ واقعی در دسترس نیست"><CalendarRange className="size-4"/> بازه نرخ جدید</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">هیچ مبلغ یا ارز قطعی در این prototype تعریف نشده است. نرخ نهایی به تصمیم تجاری، کشور، مالیات و قرارداد مالی وابسته است.</div>
 <section className="grid gap-3 sm:grid-cols-3">{[['فصل‌های نمونه','۳'],['طرح‌های اقامت','۲'],['نرخ‌های در انتظار','۲']].map(x=><Card key={x[0]}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{x[0]}</p><p className="mt-2 text-2xl font-bold">{x[1]}</p></CardContent></Card>)}</section>
 <Card><CardHeader><CardTitle>برنامه نرخ‌ها</CardTitle><CardDescription>جست‌وجو با نوع اتاق و فیلتر فصل</CardDescription></CardHeader><CardContent className="space-y-3"><div role="group" aria-label="جست‌وجو و فیلتر نرخ‌ها" className="grid gap-3 sm:grid-cols-2"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی نرخ" value={query} onChange={e=>setQuery(e.target.value)} placeholder="نوع اتاق یا طرح اقامت..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"/></div><select aria-label="فیلتر فصل" value={season} onChange={e=>setSeason(e.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>همه فصل‌ها</option><option>عادی</option><option>پرتردد</option><option>تعطیلات</option></select></div><p className="sr-only" aria-live="polite" aria-atomic="true">{rows.length} نرخ مطابق فیلتر</p>{rows.length?<div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[700px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['نوع اتاق','فصل نمونه','بازه نمونه','طرح اقامت','نرخ','وضعیت'].map(x=><th scope="col" key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x=><tr key={x.id}><td className="px-4 py-3 font-medium">{x.room}</td><td className="px-4 py-3">{x.season}</td><td className="px-4 py-3">{x.period}</td><td className="px-4 py-3">{x.plan}</td><td className="px-4 py-3">{x.price}</td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td></tr>)}</tbody></table></div>:<div className="rounded-lg border border-dashed p-8 text-center"><p>نرخی مطابق فیلترها پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا فصل را تغییر دهید.</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setQuery(''); setSeason('همه فصل‌ها'); }}>پاک‌کردن جست‌وجو و فیلتر</Button></div>}</CardContent></Card>
 <p className="text-xs text-muted-foreground">قواعد هم‌پوشانی بازه‌ها، اولویت فصل، محدودیت لغو و ارز باید در API و هسته مالی اعتبارسنجی شوند.</p>
 </main></>;
}
