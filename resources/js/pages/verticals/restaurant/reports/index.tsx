import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { BarChart3, CalendarRange, Coffee, Users } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const periods=['شیفت جاری','امروز','۷ روز گذشته'];
const channels=[{name:'سالن',count:24,share:48},{name:'بیرون‌بر',count:16,share:32},{name:'ارسال',count:10,share:20}];
const popular=[{name:'لاته',count:32},{name:'اسپرسو',count:26},{name:'چیزکیک',count:18},{name:'پاستا',count:14}];
export default function RestaurantReports(){
 const [period,setPeriod]=useState(periods[0]);
 return <><Head title="گزارش شیفت رستوران | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">گزارش شیفت و خدمات</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">خلاصه سفارش‌ها، کانال فروش و اقلام محبوب</p></div><Button variant="outline" disabled><CalendarRange className="size-4"/> دریافت گزارش</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">سفارش‌ها، زمان انتظار و فروش ساختگی‌اند؛ عملکرد واقعی کارکنان یا مبالغ تسویه را نشان نمی‌دهند.</div>
 <div className="flex flex-wrap gap-2">{periods.map(p=><Button key={p} size="sm" variant={period===p?'default':'outline'} aria-pressed={period===p} onClick={()=>setPeriod(p)}>{p}</Button>)}</div>
 <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{[['سفارش ثبت‌شده','۵۰ نمونه'],['میانگین آماده‌سازی','۱۱ دقیقه نمونه'],['میزهای سرویس','۳ از ۸'],['رزروهای ثبت‌شده','۹ نمونه']].map(([a,b])=><Card key={a}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{a}</p><p className="mt-2 text-xl font-bold">{b}</p><p className="mt-1 text-xs text-muted-foreground">{period}</p></CardContent></Card>)}</section>
 <section className="grid gap-4 xl:grid-cols-2"><Card><CardHeader><CardTitle className="flex items-center gap-2"><Coffee className="size-5"/>سفارش به تفکیک کانال</CardTitle><CardDescription>تعداد و سهم نسبی نمونه</CardDescription></CardHeader><CardContent className="space-y-4">{channels.map(c=><div key={c.name}><div className="mb-1 flex justify-between text-sm"><span>{c.name} · {c.count} سفارش</span><span>{c.share}٪</span></div><div className="h-3 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary/70" style={{width:`${c.share}%`}}/></div></div>)}</CardContent></Card>
 <Card><CardHeader><CardTitle className="flex items-center gap-2"><BarChart3 className="size-5"/>اقلام محبوب منو</CardTitle><CardDescription>تعداد سفارش نمونه بر اساس قلم</CardDescription></CardHeader><CardContent className="space-y-3">{popular.map((x,i)=><div key={x.name} className="flex items-center gap-3"><span className="w-6 text-sm text-muted-foreground">{i+1}</span><span className="flex-1 text-sm">{x.name}</span><span className="text-sm font-semibold tabular-nums">{x.count}</span><div className="w-24 overflow-hidden rounded-full bg-muted"><div className="h-2 rounded-full bg-primary/70" style={{width:`${x.count/32*100}%`}}/></div></div>)}</CardContent></Card></section>
 <Card><CardHeader><CardTitle className="flex items-center gap-2"><Users className="size-5"/>شاخص‌های تجربه سرویس</CardTitle><CardDescription>برای گزارش دقیق، نیازمند تعریف شاخص در API</CardDescription></CardHeader><CardContent className="grid gap-3 sm:grid-cols-3">{[['زمان انتظار','تعریف شروع و پایان انتظار لازم است'],['زمان آماده‌سازی','از ثبت تا آماده تحویل'],['زمان اشغال میز','از شروع سرویس تا آزادسازی']].map(x=><div key={x[0]} className="rounded-lg border p-3"><p className="font-medium">{x[0]}</p><p className="mt-1 text-xs leading-5 text-muted-foreground">{x[1]}</p></div>)}</CardContent></Card>
 </main></>;
}
