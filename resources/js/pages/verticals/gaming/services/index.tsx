import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Coffee, Gamepad2, Search } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const services=[
 {id:'SV-01',name:'نوشیدنی نمونه',category:'خوراکی و نوشیدنی',unit:'عدد',price:'قیمت مصوب نشده',state:'فعال'},
 {id:'SV-02',name:'میان‌وعده نمونه',category:'خوراکی و نوشیدنی',unit:'بسته',price:'قیمت مصوب نشده',state:'فعال'},
 {id:'SV-03',name:'اجاره دسته اضافه',category:'تجهیزات',unit:'ساعت',price:'قیمت مصوب نشده',state:'فعال'},
 {id:'SV-04',name:'خدمات ویژه',category:'سایر',unit:'خدمت',price:'قیمت مصوب نشده',state:'غیرفعال'},
];
export default function GamingServices(){
 const [category,setCategory]=useState('همه'); const [query,setQuery]=useState('');
 const rows=useMemo(()=>services.filter((item)=>(category==='همه'||item.category===category)&&(!query.trim()||[item.id,item.name].some(value=>value.toLowerCase().includes(query.trim().toLowerCase())))),[category,query]);
 return <><Head title="خدمات جانبی گیم‌نت | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">خدمات جانبی</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">کاتالوگ خوراکی، نوشیدنی و خدمات مرتبط با نشست</p></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">اقلام و قیمت‌ها نمونه هستند. هیچ موردی به نشست یا صورتحساب واقعی اضافه نمی‌شود.</div>
 <Card><CardHeader><CardTitle>کاتالوگ خدمات</CardTitle><CardDescription>فیلتر و جست‌وجوی اقلام نمایشی</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی خدمت" value={query} onChange={e=>setQuery(e.target.value)} placeholder="نام خدمت یا شناسه..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"/></div><div role="group" aria-label="فیلتر دسته خدمات" className="flex flex-wrap gap-2">{['همه','خوراکی و نوشیدنی','تجهیزات','سایر'].map(x=><Button key={x} size="sm" variant={category===x?'default':'outline'} aria-pressed={category===x} onClick={()=>setCategory(x)}>{x}</Button>)}</div><p className="sr-only" aria-live="polite" aria-atomic="true">{rows.length} خدمت مطابق فیلتر</p>{rows.length?<div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{rows.map(x=><article key={x.id} className="rounded-xl border p-4"><div className="flex items-start justify-between"><div className="flex items-center gap-2"><div className="rounded-lg bg-muted p-2">{x.category==='تجهیزات'?<Gamepad2 className="size-5"/>:<Coffee className="size-5"/>}</div><div><h3 className="font-semibold">{x.name}</h3><p className="text-xs text-muted-foreground">{x.id} · {x.category}</p></div></div><Badge variant="outline">{x.state}</Badge></div><div className="mt-4 flex justify-between text-sm"><span className="text-muted-foreground">واحد: {x.unit}</span><span>{x.price}</span></div><Button className="mt-4 w-full" size="sm" variant="outline" disabled>جزئیات خدمت</Button></article>)}</div>:<div className="rounded-lg border border-dashed p-8 text-center"><p>خدمتی پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا دسته را تغییر دهید.</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setQuery(''); setCategory('همه'); }}>پاک‌کردن جست‌وجو و فیلترها</Button></div>}</CardContent></Card>
 <p className="text-xs text-muted-foreground">قیمت‌گذاری و ثبت هزینه در نشست وابسته به قرارداد مالی و مجوز سمت سرور است.</p>
 </main></>;
}
