import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { CalendarClock, Search, Users } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const sample = [
 {id:'RS-091',guest:'مهمان نمونه A',time:'امروز · ۱۹:۰۰',party:'۴ نفر',zone:'سالن اصلی',state:'تأییدشده'},
 {id:'RS-090',guest:'مهمان نمونه B',time:'امروز · ۱۹:۳۰',party:'۲ نفر',zone:'تراس',state:'در انتظار'},
 {id:'RS-089',guest:'مهمان نمونه C',time:'امروز · ۲۰:۰۰',party:'۳ نفر',zone:'سالن اصلی',state:'حاضر'},
 {id:'RS-088',guest:'مهمان نمونه D',time:'فردا · ۱۲:۳۰',party:'۵ نفر',zone:'تراس',state:'لغوشده'},
];
const states=['همه','تأییدشده','در انتظار','حاضر','لغوشده'];
export default function RestaurantReservations(){
 const [state,setState]=useState('همه'); const [query,setQuery]=useState('');
 const rows=useMemo(()=>sample.filter(x=>(state==='همه'||x.state===state)&&(!query.trim()||[x.id,x.guest,x.zone].some(v=>v.toLowerCase().includes(query.trim().toLowerCase())))),[state,query]);
 return <><Head title="رزرو میز و انتظار | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">رزرو میز و صف انتظار</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">برنامه ورود مهمانان و رزروهای سالن</p></div><Button disabled title="ثبت رزرو واقعی غیرفعال است"><CalendarClock className="size-4"/> رزرو جدید</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">مهمانان، زمان‌ها و ظرفیت‌ها نمونه هستند. میز تضمین یا رزرو واقعی ثبت نمی‌شود.</div>
 <Card><CardHeader><CardTitle>رزروها</CardTitle><CardDescription>جست‌وجو با کد، نام نمونه یا سالن</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی رزرو" value={query} onChange={e=>setQuery(e.target.value)} placeholder="کد رزرو یا نام مهمان..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm"/></div><div className="flex flex-wrap gap-2">{states.map(x=><Button key={x} size="sm" variant={state===x?'default':'outline'} aria-pressed={state===x} onClick={()=>setState(x)}>{x}</Button>)}</div>{rows.length?<div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[640px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['کد','مهمان نمونه','زمان','تعداد نفر','سالن','وضعیت'].map(x=><th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x=><tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td className="px-4 py-3">{x.guest}</td><td className="px-4 py-3">{x.time}</td><td className="px-4 py-3"><span className="inline-flex items-center gap-1"><Users className="size-4"/>{x.party}</span></td><td className="px-4 py-3">{x.zone}</td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td></tr>)}</tbody></table></div>:<div className="rounded-lg border border-dashed p-8 text-center">رزروی با این فیلتر پیدا نشد.</div>}</CardContent></Card>
 <p className="text-xs text-muted-foreground">ظرفیت، تعارض زمانی، تخصیص میز و اطلاعات تماس باید با کنترل سرور و حداقل‌سازی داده شخصی مدیریت شوند.</p>
 </main></>;
}
