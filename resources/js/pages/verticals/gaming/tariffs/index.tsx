import { Head } from '@inertiajs/react';
import { Gamepad2, Timer, Wallet } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const tariffs = [
 {id:'TF-01',name:'بسته کوتاه',duration:'۳۰ دقیقه',device:'PC',price:'قیمت نمونه: نامشخص',note:'برای استفاده کوتاه'},
 {id:'TF-02',name:'بسته استاندارد',duration:'۶۰ دقیقه',device:'PC و کنسول',price:'قیمت نمونه: نامشخص',note:'بازه زمانی متداول'},
 {id:'TF-03',name:'بسته گروهی',duration:'۱۲۰ دقیقه',device:'کنسول گروهی',price:'قیمت نمونه: نامشخص',note:'برای چند نفر'},
];
export default function GamingTariffs(){
 return <><Head title="تعرفه‌ها و بسته‌ها | لنیا"/><main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
 <header><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">تعرفه‌ها و بسته‌های زمانی</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">ساختار پیشنهادی تعرفه بر اساس نوع دستگاه و مدت</p></header>
 <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">این بسته‌ها نمونه مفهومی‌اند. هیچ قیمت، مالیات، حداقل زمان یا قاعده گردکردنی تعیین نشده است.</div>
 <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{tariffs.map(t=><Card key={t.id}><CardHeader><div className="flex items-start justify-between gap-2"><div><CardTitle>{t.name}</CardTitle><CardDescription className="mt-1">{t.id} · {t.device}</CardDescription></div><Badge variant="outline">نمونه</Badge></div></CardHeader><CardContent className="space-y-4"><div className="flex items-center gap-2 rounded-lg bg-muted/50 p-3"><Timer className="size-5 text-muted-foreground"/><span className="font-semibold">{t.duration}</span></div><p className="text-sm text-muted-foreground">{t.note}</p><div className="flex items-center gap-2 text-sm"><Wallet className="size-4"/>{t.price}</div><Button className="w-full" variant="outline" disabled title="تعرفه پس از تعریف قرارداد هسته قابل انتخاب است"><Gamepad2 className="size-4"/> انتخاب بسته</Button></CardContent></Card>)}</section>
 <p className="text-xs text-muted-foreground">قیمت‌گذاری و صورتحساب از هسته مالی و بر مبنای زمان مرجع سرور می‌آید؛ محاسبه مبلغ در UI انجام نمی‌شود.</p>
 </main></>;
}
