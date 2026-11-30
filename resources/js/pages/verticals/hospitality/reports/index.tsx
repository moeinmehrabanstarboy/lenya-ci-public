import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { BedDouble, CalendarRange, ChartColumn, Users } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const periods=['امروز','۷ روز گذشته','۳۰ روز گذشته'];
const roomStates=[{name:'اشغال',count:38,share:63},{name:'آماده',count:14,share:23},{name:'در حال نظافت',count:5,share:8},{name:'خارج از سرویس',count:3,share:6}];
const weekly=[{day:'شنبه',height:55},{day:'یکشنبه',height:66},{day:'دوشنبه',height:48},{day:'سه‌شنبه',height:74},{day:'چهارشنبه',height:83},{day:'پنجشنبه',height:92},{day:'جمعه',height:78}];
export default function HospitalityReports(){
 const [period,setPeriod]=useState(periods[0]);
 return <><Head title="گزارش اقامتگاه | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">گزارش اشغال و اقامت</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">وضعیت اتاق‌ها، ورود و خروج و روند اقامت</p></div><Button variant="outline" disabled><CalendarRange className="size-4"/> خروجی گزارش</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">اتاق‌ها، تعداد مهمان و شاخص‌ها ساختگی‌اند؛ اشغال واقعی، درآمد یا نرخ قطعی را نشان نمی‌دهند.</div>
 <div className="flex flex-wrap gap-2">{periods.map(p=><Button key={p} size="sm" variant={period===p?'default':'outline'} aria-pressed={period===p} onClick={()=>setPeriod(p)}>{p}</Button>)}</div>
 <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{[['ظرفیت نمونه','۶۰ اتاق'],['اتاق‌های اشغال','۳۸'],['ورودهای نمونه','۷'],['خروج‌های نمونه','۵']].map(([a,b])=><Card key={a}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{a}</p><p className="mt-2 text-xl font-bold">{b}</p><p className="mt-1 text-xs text-muted-foreground">{period}</p></CardContent></Card>)}</section>
 <section className="grid gap-4 xl:grid-cols-2"><Card><CardHeader><CardTitle className="flex items-center gap-2"><BedDouble className="size-5"/>ترکیب وضعیت اتاق‌ها</CardTitle><CardDescription>تعداد و سهم نمونه هر وضعیت</CardDescription></CardHeader><CardContent className="space-y-4">{roomStates.map(s=><div key={s.name}><div className="mb-1 flex justify-between text-sm"><span>{s.name} · {s.count} اتاق</span><span>{s.share}٪</span></div><div className="h-3 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary/70" style={{width:`${s.share}%`}}/></div></div>)}</CardContent></Card>
 <Card><CardHeader><CardTitle className="flex items-center gap-2"><ChartColumn className="size-5"/>روند اشغال هفتگی</CardTitle><CardDescription>شاخص نسبی داده نمونه، بدون ادعای نرخ واقعی</CardDescription></CardHeader><CardContent><div className="flex h-48 items-end justify-between gap-2 border-b pb-2">{weekly.map(x=><div key={x.day} className="flex h-full flex-1 flex-col items-center justify-end gap-2"><div className="w-full max-w-10 rounded-t-md bg-primary/70" style={{height:`${x.height}%`}}/><span className="text-[10px] text-muted-foreground">{x.day}</span></div>)}</div></CardContent></Card></section>
 <Card><CardHeader><CardTitle className="flex items-center gap-2"><Users className="size-5"/>شاخص‌های اقامت</CardTitle><CardDescription>تعریف دقیق و تجمیع نهایی باید در قرارداد API مشخص شود</CardDescription></CardHeader><CardContent className="grid gap-3 sm:grid-cols-3">{[['نرخ اشغال','اتاق‌های اشغال تقسیم بر ظرفیت قابل فروش'],['میانگین مدت اقامت','مجموع شب اقامت تقسیم بر تعداد رزرو تکمیل‌شده'],['درآمد هر اتاق','فقط بر اساس سند مالی قطعی و بازه زمانی']].map(x=><div key={x[0]} className="rounded-lg border p-3"><p className="font-medium">{x[0]}</p><p className="mt-1 text-xs leading-5 text-muted-foreground">{x[1]}</p></div>)}</CardContent></Card>
 </main></>;
}
