import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Search, Truck } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const suppliers=[
 {id:'SU-014',name:'تأمین‌کننده نمونه A',category:'نوشیدنی',orders:'۸',delivery:'معمولاً ۲ روز',state:'فعال'},
 {id:'SU-013',name:'تأمین‌کننده نمونه B',category:'لوازم خانه',orders:'۵',delivery:'معمولاً ۳ روز',state:'فعال'},
 {id:'SU-012',name:'تأمین‌کننده نمونه C',category:'نوشت‌افزار',orders:'۲',delivery:'نامشخص',state:'در انتظار بررسی'},
 {id:'SU-011',name:'تأمین‌کننده نمونه D',category:'بسته‌بندی',orders:'۰',delivery:'—',state:'غیرفعال'},
];
export default function StoreSuppliers(){
 const [query,setQuery]=useState(''); const [state,setState]=useState('همه');
 const rows=useMemo(()=>suppliers.filter(x=>(state==='همه'||x.state===state)&&(!query.trim()||[x.id,x.name,x.category].some(v=>v.toLowerCase().includes(query.trim().toLowerCase())))),[query,state]);
 return <><Head title="تأمین‌کنندگان فروشگاه | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">تأمین‌کنندگان</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">دفتر تأمین‌کنندگان و سابقه سفارش خرید</p></div><Button disabled title="ثبت تأمین‌کننده واقعی غیرفعال است"><Truck className="size-4"/> تأمین‌کننده جدید</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">اطلاعات و سوابق تأمین‌کنندگان ساختگی‌اند و تعهد خرید یا مانده مالی واقعی نمایش داده نمی‌شود.</div>
 <Card><CardHeader><CardTitle>فهرست تأمین‌کنندگان</CardTitle><CardDescription>جست‌وجو با شناسه، نام یا دسته تأمین</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی تأمین‌کننده" value={query} onChange={e=>setQuery(e.target.value)} placeholder="نام یا دسته..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"/></div><div role="group" aria-label="فیلتر وضعیت تأمین‌کنندگان" className="flex flex-wrap gap-2">{['همه','فعال','در انتظار بررسی','غیرفعال'].map(x=><Button key={x} size="sm" variant={state===x?'default':'outline'} aria-pressed={state===x} onClick={()=>setState(x)}>{x}</Button>)}</div><p className="sr-only" aria-live="polite" aria-atomic="true">{rows.length} مورد تأمین‌کنندگان مطابق فیلتر</p>{rows.length?<div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[650px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['شناسه','تأمین‌کننده نمونه','دسته','سفارش‌های خرید نمونه','زمان تحویل نمایشی','وضعیت'].map(x=><th scope="col" key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x=><tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td className="px-4 py-3 font-medium">{x.name}</td><td className="px-4 py-3">{x.category}</td><td className="px-4 py-3">{x.orders}</td><td className="px-4 py-3">{x.delivery}</td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td></tr>)}</tbody></table></div>:<div className="rounded-lg border border-dashed p-8 text-center"><p>تأمین‌کننده‌ای با این فیلتر پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا وضعیت را تغییر دهید.</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن جست‌وجو و فیلترها</Button></div>}</CardContent></Card>
 <p className="text-xs text-muted-foreground">شرایط تجاری، مانده حساب و اطلاعات تماس فقط از API مجاز دریافت خواهند شد؛ تسویه و پرداخت در این صفحه وجود ندارد.</p>
 </main></>;
}
