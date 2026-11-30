import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Search, Truck } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const orders = [
 {id:'PO-204',supplier:'تأمین‌کننده نمونه A',date:'امروز · ۰۹:۴۰',lines:'قهوه آسیاب‌شده، چای ممتاز',status:'در انتظار دریافت',total:'نمونه: ۸٬۴۰۰٬۰۰۰'},
 {id:'PO-203',supplier:'تأمین‌کننده نمونه B',date:'دیروز · ۱۴:۱۰',lines:'ماگ سرامیکی، بطری آب',status:'دریافت جزئی',total:'نمونه: ۵٬۲۰۰٬۰۰۰'},
 {id:'PO-202',supplier:'تأمین‌کننده نمونه C',date:'۲۷ آبان',lines:'دفتر یادداشت',status:'تکمیل‌شده',total:'نمونه: ۲٬۱۰۰٬۰۰۰'},
 {id:'PO-201',supplier:'تأمین‌کننده نمونه A',date:'۲۵ آبان',lines:'بسته‌بندی هدیه',status:'لغوشده',total:'نمونه: ۹۰۰٬۰۰۰'},
];
const states=['همه','در انتظار دریافت','دریافت جزئی','تکمیل‌شده','لغوشده'];
export default function StorePurchases(){
 const [query,setQuery]=useState(''); const [state,setState]=useState('همه');
 const rows=useMemo(()=>orders.filter(x=>(state==='همه'||x.status===state)&&(!query.trim()||[x.id,x.supplier,x.lines].some(v=>v.toLowerCase().includes(query.trim().toLowerCase())))),[query,state]);
 return <><Head title="خرید و تأمین‌کنندگان | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">خرید و تأمین‌کنندگان</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">پیگیری سفارش خرید و دریافت کالا</p></div><Button disabled title="ایجاد سفارش واقعی غیرفعال است"><Truck className="size-4"/> سفارش خرید جدید</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">سفارش‌ها، تأمین‌کنندگان و مبالغ ساختگی‌اند؛ هیچ تعهد خرید یا ورود موجودی ایجاد نمی‌شود.</div>
 <Card><CardHeader><CardTitle>سفارش‌های خرید</CardTitle><CardDescription>جست‌وجو با شماره، تأمین‌کننده یا اقلام</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی سفارش خرید" value={query} onChange={e=>setQuery(e.target.value)} placeholder="شماره سفارش یا تأمین‌کننده..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm"/></div><div className="flex flex-wrap gap-2">{states.map(x=><Button key={x} size="sm" variant={state===x?'default':'outline'} aria-pressed={state===x} onClick={()=>setState(x)}>{x}</Button>)}</div>{rows.length?<div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[720px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['شماره','تأمین‌کننده','تاریخ نمونه','اقلام','جمع نمونه','وضعیت','عملیات'].map(x=><th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x=><tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td className="px-4 py-3">{x.supplier}</td><td className="px-4 py-3">{x.date}</td><td className="px-4 py-3">{x.lines}</td><td className="px-4 py-3">{x.total}</td><td className="px-4 py-3"><Badge variant="outline">{x.status}</Badge></td><td className="px-4 py-3"><Button size="sm" variant="outline" disabled>جزئیات</Button></td></tr>)}</tbody></table></div>:<div className="rounded-lg border border-dashed p-8 text-center">سفارشی مطابق فیلترها پیدا نشد.</div>}</CardContent></Card>
 <p className="text-xs text-muted-foreground">ثبت دریافت، مغایرت اقلام، اثر موجودی و مانده تأمین‌کننده باید از API معتبر دریافت و audit شوند.</p>
 </main></>;
}
