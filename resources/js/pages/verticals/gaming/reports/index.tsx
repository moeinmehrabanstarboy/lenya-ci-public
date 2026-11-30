import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Activity, BarChart3, CalendarRange, Gamepad2 } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const periods=['امروز','۷ روز گذشته','۳۰ روز گذشته'];
const stationUse=[{name:'PC-01',hours:'۶٫۲',share:82},{name:'PC-03',hours:'۵٫۴',share:72},{name:'PS-01',hours:'۴٫۱',share:55},{name:'XB-01',hours:'۲٫۸',share:37}];
const peak=[{time:'۱۰–۱۲',level:35},{time:'۱۲–۱۴',level:52},{time:'۱۴–۱۶',level:68},{time:'۱۶–۱۸',level:91},{time:'۱۸–۲۰',level:100},{time:'۲۰–۲۲',level:76}];
export default function GamingReports(){
 const [period,setPeriod]=useState(periods[0]);
 return <><Head title="گزارش گیم‌نت | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"><div><div className="flex items-center gap-2"><h1 className="text-2xl font-bold">گزارش استفاده و عملکرد</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">استفاده از ایستگاه‌ها، بازه‌های پرترافیک و نشست‌ها</p></div><Button variant="outline" disabled><CalendarRange className="size-4"/> خروجی گزارش</Button></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">داده‌ها ساختگی‌اند؛ ساعت استفاده، اشغال و درآمد واقعی مرکز را نشان نمی‌دهند. واحد پول یا محاسبه تعرفه تعیین نشده است.</div>
 <div className="flex flex-wrap gap-2">{periods.map(p=><Button key={p} size="sm" variant={period===p?'default':'outline'} aria-pressed={period===p} onClick={()=>setPeriod(p)}>{p}</Button>)}</div>
 <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{[['نشست‌های نمونه','۲۸'],['زمان استفاده','۳۶ ساعت'],['میانگین مدت','۷۴ دقیقه'],['بازه پرترافیک','۱۸ تا ۲۰']].map(([a,b])=><Card key={a}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{a}</p><p className="mt-2 text-xl font-bold">{b}</p><p className="mt-1 text-xs text-muted-foreground">{period}</p></CardContent></Card>)}</section>
 <section className="grid gap-4 xl:grid-cols-2"><Card><CardHeader><CardTitle className="flex items-center gap-2"><Gamepad2 className="size-5"/>استفاده به تفکیک ایستگاه</CardTitle><CardDescription>ساعت و نرخ اشغال نمونه</CardDescription></CardHeader><CardContent className="space-y-4">{stationUse.map(s=><div key={s.name}><div className="mb-1 flex justify-between text-sm"><span dir="ltr">{s.name}</span><span>{s.hours} ساعت · {s.share}٪</span></div><div className="h-3 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary/70" style={{width:`${s.share}%`}}/></div></div>)}</CardContent></Card>
 <Card><CardHeader><CardTitle className="flex items-center gap-2"><BarChart3 className="size-5"/>بازه‌های پرترافیک</CardTitle><CardDescription>شاخص نسبی حجم استفاده، داده نمونه</CardDescription></CardHeader><CardContent><div className="flex h-48 items-end justify-between gap-2 border-b pb-2">{peak.map(x=><div key={x.time} className="flex h-full flex-1 flex-col items-center justify-end gap-2"><div className="w-full max-w-10 rounded-t-md bg-primary/70" style={{height:`${x.level}%`}}/><span className="text-[10px] text-muted-foreground">{x.time}</span></div>)}</div></CardContent></Card></section>
 <Card><CardHeader><CardTitle className="flex items-center gap-2"><Activity className="size-5"/>تعریف شاخص‌ها</CardTitle><CardDescription>پیش‌نیاز گزارش دقیق و قابل اتصال</CardDescription></CardHeader><CardContent className="grid gap-3 sm:grid-cols-3">{[['نرخ اشغال','زمان استفاده تقسیم بر زمان قابل ارائه'],['مدت نشست','فاصله شروع و پایان با ساعت مرجع سرور'],['درآمد ایستگاه','دریافتی قطعی از دفترکل و تسویه']].map(x=><div key={x[0]} className="rounded-lg border p-3"><p className="font-medium">{x[0]}</p><p className="mt-1 text-xs leading-5 text-muted-foreground">{x[1]}</p></div>)}</CardContent></Card>
 </main></>;
}
