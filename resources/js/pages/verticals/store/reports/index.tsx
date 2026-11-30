import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { BarChart3, CalendarRange, Package, TrendingUp } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const periods = ['۷ روز گذشته', '۳۰ روز گذشته', 'این فصل'];
const bars = [{day:'شنبه',height:42,value:'۴٫۲'},{day:'یکشنبه',height:68,value:'۶٫۸'},{day:'دوشنبه',height:54,value:'۵٫۴'},{day:'سه‌شنبه',height:82,value:'۸٫۲'},{day:'چهارشنبه',height:62,value:'۶٫۲'},{day:'پنجشنبه',height:94,value:'۹٫۴'},{day:'جمعه',height:73,value:'۷٫۳'}];
const categories = [{name:'نوشیدنی',share:42},{name:'لوازم خانه',share:28},{name:'نوشت‌افزار',share:18},{name:'سایر',share:12}];
export default function StoreReports(){
 const [period,setPeriod]=useState(periods[0]);
 return <><Head title="گزارش فروشگاه | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">گزارش‌های فروشگاه</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">روند فروش، دسته‌های پرفروش و وضعیت موجودی</p></div><Button variant="outline" disabled><CalendarRange className="size-4"/> خروجی گزارش</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">تمام ارقام و نمودارها داده ثابت نمونه‌اند؛ واحد پول، مالیات و گزارش مالی قطعی از این صفحه قابل استنتاج نیست.</div>
 <div className="flex flex-wrap gap-2">{periods.map(p=><Button key={p} size="sm" variant={period===p?'default':'outline'} aria-pressed={period===p} onClick={()=>setPeriod(p)}>{p}</Button>)}</div>
 <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{[['فروش ناخالص','مبلغ نمونه'],['تعداد فاکتور','۳۸ مورد نمونه'],['میانگین سفارش','مبلغ نمونه'],['اقلام کم‌موجودی','۷ قلم نمونه']].map(([title,value])=><Card key={title}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{title}</p><p className="mt-2 text-xl font-bold">{value}</p><p className="mt-1 text-xs text-muted-foreground">{period} · نمایشی</p></CardContent></Card>)}</section>
 <section className="grid gap-4 xl:grid-cols-[1.4fr_1fr]"><Card><CardHeader><CardTitle className="flex items-center gap-2"><BarChart3 className="size-5"/>روند فروش روزانه</CardTitle><CardDescription>مقیاس نسبی و مقادیر نمونه، بدون واحد پول</CardDescription></CardHeader><CardContent><div className="flex h-52 items-end justify-between gap-2 border-b px-2 pb-2">{bars.map(b=><div key={b.day} className="flex h-full flex-1 flex-col items-center justify-end gap-2"><span className="text-xs text-muted-foreground">{b.value}</span><div className="w-full max-w-10 rounded-t-md bg-primary/70" style={{height:`${b.height}%`}}/><span className="text-xs text-muted-foreground">{b.day}</span></div>)}</div></CardContent></Card>
 <Card><CardHeader><CardTitle className="flex items-center gap-2"><TrendingUp className="size-5"/>ترکیب فروش نمونه</CardTitle><CardDescription>سهم نمایشی دسته‌ها</CardDescription></CardHeader><CardContent className="space-y-4">{categories.map(c=><div key={c.name}><div className="mb-1 flex justify-between text-sm"><span>{c.name}</span><span className="tabular-nums">{c.share}٪</span></div><div className="h-2 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary/70" style={{width:`${c.share}%`}}/></div></div>)}</CardContent></Card></section>
 <Card><CardHeader><CardTitle className="flex items-center gap-2"><Package className="size-5"/>توجه‌های موجودی</CardTitle><CardDescription>موارد نمونه برای پیگیری انبار</CardDescription></CardHeader><CardContent className="grid gap-3 sm:grid-cols-3">{[['کم‌موجودی','۷ قلم','بازبینی آستانه سفارش'],['ناموجود','۲ قلم','بررسی امکان تأمین'],['گردش بالا','۵ قلم','بازبینی موجودی شعب']].map(x=><div key={x[0]} className="rounded-lg border p-3"><p className="text-sm text-muted-foreground">{x[0]}</p><p className="mt-1 text-xl font-bold">{x[1]}</p><p className="mt-1 text-xs text-muted-foreground">{x[2]}</p></div>)}</CardContent></Card>
 </main></>;
}
