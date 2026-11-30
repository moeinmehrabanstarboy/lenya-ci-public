import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { BedDouble, Search, Users } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const types=[
 {id:'RT-01',name:'اتاق یک‌تخته',capacity:'۱ نفر',rooms:'۱۲ اتاق نمونه',beds:'۱ تخت',amenities:'میز کار، حمام اختصاصی',state:'فعال'},
 {id:'RT-02',name:'اتاق دو تخته',capacity:'۲ نفر',rooms:'۲۴ اتاق نمونه',beds:'۲ تخت',amenities:'تلویزیون، حمام اختصاصی',state:'فعال'},
 {id:'RT-03',name:'سوئیت',capacity:'۳ نفر',rooms:'۱۰ اتاق نمونه',beds:'۱ تخت دو نفره، ۱ مبل تخت‌خواب‌شو',amenities:'نشیمن، یخچال',state:'فعال'},
 {id:'RT-04',name:'اتاق خانوادگی',capacity:'۴ نفر',rooms:'۶ اتاق نمونه',beds:'۲ تخت',amenities:'نشیمن، فضای اضافه',state:'در انتظار بررسی'},
];
export default function HospitalityRoomTypes(){
 const [query,setQuery]=useState(''); const [state,setState]=useState('همه');
 const rows=useMemo(()=>types.filter(x=>(state==='همه'||x.state===state)&&(!query.trim()||[x.id,x.name,x.amenities].some(v=>v.toLowerCase().includes(query.trim().toLowerCase())))),[query,state]);
 return <><Head title="انواع اتاق و ظرفیت | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">انواع اتاق و ظرفیت</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">تعریف گروه اتاق‌ها، ظرفیت و امکانات</p></div><Button disabled title="تعریف نوع اتاق واقعی در دسترس نیست"><BedDouble className="size-4"/> نوع اتاق جدید</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">انواع، تعداد و امکانات ساختگی‌اند. نرخ و دسترس‌پذیری واقعی در این صفحه تعیین نمی‌شوند.</div>
 <Card><CardHeader><CardTitle>گروه‌های اتاق</CardTitle><CardDescription>جست‌وجو در نام، شناسه یا امکانات نمونه</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی نوع اتاق" value={query} onChange={e=>setQuery(e.target.value)} placeholder="نام نوع یا امکانات..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm"/></div><div className="flex flex-wrap gap-2">{['همه','فعال','در انتظار بررسی'].map(x=><Button key={x} size="sm" variant={state===x?'default':'outline'} aria-pressed={state===x} onClick={()=>setState(x)}>{x}</Button>)}</div>{rows.length?<div className="grid gap-3 sm:grid-cols-2">{rows.map(x=><article key={x.id} className="rounded-xl border p-4"><div className="flex items-start justify-between gap-2"><div><h3 className="font-semibold">{x.name}</h3><p className="mt-1 text-xs text-muted-foreground">{x.id} · {x.rooms}</p></div><Badge variant="outline">{x.state}</Badge></div><div className="mt-4 flex flex-wrap gap-3 text-sm text-muted-foreground"><span className="inline-flex items-center gap-1"><Users className="size-4"/>{x.capacity}</span><span>{x.beds}</span></div><div className="mt-3 rounded-lg bg-muted/50 p-3 text-sm"><span className="text-muted-foreground">امکانات نمونه: </span>{x.amenities}</div><Button className="mt-4 w-full" size="sm" variant="outline" disabled>جزئیات نوع اتاق</Button></article>)}</div>:<div className="rounded-lg border border-dashed p-8 text-center">نوع اتاقی پیدا نشد.</div>}</CardContent></Card>
 <p className="text-xs text-muted-foreground">ظرفیت نهایی، محدودیت نفرات، نرخ فصلی و سیاست تخصیص باید در قرارداد Backend مشخص شوند.</p>
 </main></>;
}
