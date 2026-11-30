import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Search, Users } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const contacts=[
 {id:'CU-031',name:'مشتری نمونه A',type:'حقیقی',orders:'۱۲',last:'امروز',state:'فعال'},
 {id:'CU-030',name:'مشتری نمونه B',type:'حقوقی',orders:'۸',last:'دیروز',state:'فعال'},
 {id:'CU-029',name:'مشتری نمونه C',type:'حقیقی',orders:'۳',last:'۲۷ آبان',state:'فعال'},
 {id:'CU-028',name:'مشتری نمونه D',type:'حقوقی',orders:'۰',last:'—',state:'غیرفعال'},
];
export default function StoreCustomers(){
 const [query,setQuery]=useState(''); const [state,setState]=useState('همه');
 const rows=useMemo(()=>contacts.filter(x=>(state==='همه'||x.state===state)&&(!query.trim()||[x.id,x.name].some(v=>v.toLowerCase().includes(query.trim().toLowerCase())))),[query,state]);
 return <><Head title="مشتریان فروشگاه | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">مشتریان</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">دفتر مشتریان و سابقه تعامل فروشگاهی</p></div><Button disabled title="ایجاد مشتری واقعی غیرفعال است"><Users className="size-4"/> مشتری جدید</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">همه اشخاص و سوابق ساختگی هستند؛ این صفحه اطلاعات مشتری واقعی ذخیره نمی‌کند.</div>
 <section className="grid gap-3 sm:grid-cols-3">{[['کل مشتریان','۴ نمونه'],['مشتریان فعال','۳ نمونه'],['مشتریان جدید','۱ نمونه']].map(x=><Card key={x[0]}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{x[0]}</p><p className="mt-2 text-xl font-bold">{x[1]}</p></CardContent></Card>)}</section>
 <Card><CardHeader><CardTitle>دفتر مشتریان</CardTitle><CardDescription>جست‌وجو با نام نمایشی یا شناسه مشتری</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی مشتری" value={query} onChange={e=>setQuery(e.target.value)} placeholder="نام یا شناسه..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"/></div><div role="group" aria-label="فیلتر وضعیت مشتریان" className="flex flex-wrap gap-2">{['همه','فعال','غیرفعال'].map(x=><Button key={x} size="sm" variant={state===x?'default':'outline'} aria-pressed={state===x} onClick={()=>setState(x)}>{x}</Button>)}</div><p className="sr-only" aria-live="polite" aria-atomic="true">{rows.length} مورد مشتریان مطابق فیلتر</p>{rows.length?<div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[620px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['شناسه','نام نمونه','نوع','تعداد سفارش نمونه','آخرین تعامل','وضعیت','جزئیات'].map(x=><th scope="col" key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x=><tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td className="px-4 py-3 font-medium">{x.name}</td><td className="px-4 py-3">{x.type}</td><td className="px-4 py-3">{x.orders}</td><td className="px-4 py-3">{x.last}</td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td><td className="px-4 py-3"><Button size="sm" variant="outline" disabled>مشاهده</Button></td></tr>)}</tbody></table></div>:<div className="rounded-lg border border-dashed p-8 text-center"><p>مشتری مطابق جست‌وجو پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا وضعیت را تغییر دهید.</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن جست‌وجو و فیلترها</Button></div>}</CardContent></Card>
 <p className="text-xs text-muted-foreground">دامنه یکتایی شناسه، اطلاعات تماس، نگهداری داده و مجوز مشاهده سوابق باید توسط Backend تعیین شوند.</p>
 </main></>;
}
