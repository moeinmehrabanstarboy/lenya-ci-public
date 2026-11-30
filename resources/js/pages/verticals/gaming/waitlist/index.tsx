import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Clock3, ListOrdered, Search } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const entries=[
 {id:'WL-021',guest:'مشتری نمونه A',device:'PC',party:'۱ نفر',joined:'۱۸:۰۵',wait:'۱۲ دقیقه',state:'در صف'},
 {id:'WL-020',guest:'مشتری نمونه B',device:'کنسول گروهی',party:'۳ نفر',joined:'۱۸:۰۰',wait:'۱۷ دقیقه',state:'در صف'},
 {id:'WL-019',guest:'مشتری نمونه C',device:'PC',party:'۲ نفر',joined:'۱۷:۴۰',wait:'تخصیص‌یافته',state:'آماده تخصیص'},
 {id:'WL-018',guest:'مشتری نمونه D',device:'کنسول',party:'۲ نفر',joined:'۱۷:۲۵',wait:'—',state:'لغوشده'},
];
export default function GamingWaitlist(){
 const [state,setState]=useState('همه'); const [query,setQuery]=useState('');
 const rows = useMemo(
  () => entries.filter((row) => {
   const matchesState = state === 'همه' || row.state === state;
   const search = query.trim().toLowerCase();
   const matchesQuery = !search || [row.id, row.guest, row.device].some((value) => value.toLowerCase().includes(search));
   return matchesState && matchesQuery;
  }),
  [state, query],
 );
 return <><Head title="صف انتظار گیم‌نت | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">صف انتظار حضوری</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">مراجعه‌کنندگان بدون رزرو و ترتیب تخصیص ایستگاه</p></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">صف و زمان‌ها ساختگی‌اند؛ جایگاه واقعی رزرو یا نوبت قطعی ایجاد نمی‌شود.</div>
 <section className="grid gap-3 sm:grid-cols-3">{[['در صف','۲ نفر نمونه'],['آماده تخصیص','۱ نفر نمونه'],['لغوشده','۱ مورد نمونه']].map(x=><Card key={x[0]}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{x[0]}</p><p className="mt-2 text-xl font-bold">{x[1]}</p></CardContent></Card>)}</section>
 <Card><CardHeader><CardTitle className="flex items-center gap-2"><ListOrdered className="size-5"/>نوبت‌ها</CardTitle><CardDescription>جست‌وجو با شناسه، نام نمونه یا نوع دستگاه</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی صف انتظار" value={query} onChange={e=>setQuery(e.target.value)} placeholder="شناسه، نام یا دستگاه..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"/></div><div className="flex flex-wrap gap-2">{['همه','در صف','آماده تخصیص','لغوشده'].map(x=><Button key={x} size="sm" variant={state===x?'default':'outline'} aria-pressed={state===x} onClick={()=>setState(x)}>{x}</Button>)}</div>{rows.length?<div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[680px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['شناسه','مشتری نمونه','دستگاه درخواستی','تعداد نفر','زمان ورود','انتظار نمونه','وضعیت'].map(x=><th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x=><tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td className="px-4 py-3">{x.guest}</td><td className="px-4 py-3">{x.device}</td><td className="px-4 py-3">{x.party}</td><td className="px-4 py-3">{x.joined}</td><td className="px-4 py-3"><span className="inline-flex items-center gap-1"><Clock3 className="size-4"/>{x.wait}</span></td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td></tr>)}</tbody></table></div>:<div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">موردی در صف پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا وضعیت را تغییر دهید.</p><Button className="mt-4" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}</CardContent></Card>
 <p className="text-xs text-muted-foreground">اولویت نوبت، زمان انتظار، تخصیص ایستگاه و اطلاع‌رسانی باید از سرویس سرور و سیاست کسب‌وکار بیاید.</p>
 </main></>;
}
