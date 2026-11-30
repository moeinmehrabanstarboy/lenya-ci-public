import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { DoorOpen, KeyRound, LogIn, LogOut, Search } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const arrivals = [
 {id:'BK-403',guest:'مهمان نمونه C',room:'۱۰۲',time:'ورود · ۱۵:۰۰',kind:'ورود',state:'در انتظار'},
 {id:'BK-402',guest:'مهمان نمونه A',room:'۱۰۱',time:'خروج · ۱۲:۰۰',kind:'خروج',state:'در حال اقامت'},
 {id:'BK-407',guest:'مهمان نمونه G',room:'۳۰۲',time:'ورود · ۱۷:۳۰',kind:'ورود',state:'تأییدشده'},
 {id:'BK-404',guest:'مهمان نمونه D',room:'۲۰۲',time:'خروج · فردا ۱۱:۰۰',kind:'خروج',state:'در حال اقامت'},
];
export default function HospitalityCheckIn(){
 const [kind,setKind]=useState('همه'); const [query,setQuery]=useState('');
 const rows=useMemo(()=>arrivals.filter(x=>(kind==='همه'||x.kind===kind)&&(!query.trim()||[x.id,x.guest,x.room].some(v=>v.toLowerCase().includes(query.trim().toLowerCase())))),[kind,query]);
 return <><Head title="ورود و خروج مهمانان | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-wrap items-center justify-between gap-3"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">ورود و خروج مهمانان</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">فهرست پذیرش‌ها و خروج‌های پیش‌رو</p></div><Button disabled title="پذیرش واقعی در دسترس نیست"><KeyRound className="size-4"/> پذیرش مهمان</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">رزروها، اتاق‌ها و اسامی مهمانان ساختگی‌اند. ورود، خروج، تخصیص اتاق یا تسویه ثبت نمی‌شود.</div>
 <section className="grid gap-3 sm:grid-cols-2"><Card><CardContent className="flex items-center gap-3 p-4"><LogIn className="size-5 text-muted-foreground"/><div><p className="text-sm text-muted-foreground">ورودهای نمونه امروز</p><p className="text-2xl font-bold">۷</p></div></CardContent></Card><Card><CardContent className="flex items-center gap-3 p-4"><LogOut className="size-5 text-muted-foreground"/><div><p className="text-sm text-muted-foreground">خروج‌های نمونه امروز</p><p className="text-2xl font-bold">۵</p></div></CardContent></Card></section>
 <Card><CardHeader><CardTitle>برنامه پذیرش</CardTitle><CardDescription>جست‌وجو با کد رزرو، مهمان نمونه یا اتاق</CardDescription></CardHeader><CardContent className="space-y-3"><div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="جست‌وجوی پذیرش" value={query} onChange={e=>setQuery(e.target.value)} placeholder="کد رزرو، نام مهمان یا اتاق..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm"/></div><div className="flex flex-wrap gap-2">{['همه','ورود','خروج'].map(x=><Button key={x} size="sm" variant={kind===x?'default':'outline'} aria-pressed={kind===x} onClick={()=>setKind(x)}>{x}</Button>)}</div>{rows.length?<div className="overflow-x-auto rounded-lg border"><table className="w-full min-w-[650px] text-sm"><thead className="bg-muted/60 text-right text-muted-foreground"><tr>{['رزرو','مهمان نمونه','اتاق','نوع عملیات','زمان نمونه','وضعیت','عملیات'].map(x=><th key={x} className="px-4 py-3 font-medium">{x}</th>)}</tr></thead><tbody className="divide-y">{rows.map(x=><tr key={x.id}><td dir="ltr" className="px-4 py-3 text-right">{x.id}</td><td className="px-4 py-3">{x.guest}</td><td className="px-4 py-3">{x.room}</td><td className="px-4 py-3">{x.kind}</td><td className="px-4 py-3">{x.time}</td><td className="px-4 py-3"><Badge variant="outline">{x.state}</Badge></td><td className="px-4 py-3"><Button size="sm" variant="outline" disabled><DoorOpen className="size-4"/> جزئیات</Button></td></tr>)}</tbody></table></div>:<div className="rounded-lg border border-dashed p-8 text-center">رکوردی مطابق فیلترها نیست.</div>}</CardContent></Card>
 <p className="text-xs text-muted-foreground">تأیید هویت مهمان، دسترس‌پذیری، تخصیص اتاق و تسویه فقط با قرارداد و مجوزهای سمت سرور انجام می‌شوند.</p>
 </main></>;
}
