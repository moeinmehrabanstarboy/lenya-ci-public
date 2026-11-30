import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { BedDouble, CalendarRange, ChartColumn, Users } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type Period = 'امروز' | '۷ روز گذشته' | '۳۰ روز گذشته';
type Snapshot = {
    capacity: string;
    occupied: string;
    arrivals: string;
    departures: string;
    states: { name: string; count: number; share: number }[];
    trend: { label: string; height: number }[];
};
const periods: Period[] = ['امروز', '۷ روز گذشته', '۳۰ روز گذشته'];
const snapshots: Record<Period, Snapshot> = {
    'امروز': {
        capacity: '۶۰ اتاق', occupied: '۳۸ اتاق', arrivals: '۷ ورود', departures: '۵ خروج',
        states: [{ name: 'اشغال', count: 38, share: 63 }, { name: 'آماده', count: 14, share: 23 }, { name: 'در حال نظافت', count: 5, share: 8 }, { name: 'خارج از سرویس', count: 3, share: 6 }],
        trend: [{ label: '۰۸', height: 48 }, { label: '۱۰', height: 55 }, { label: '۱۲', height: 63 }, { label: '۱۴', height: 70 }, { label: '۱۶', height: 74 }, { label: '۱۸', height: 82 }, { label: '۲۰', height: 76 }],
    },
    '۷ روز گذشته': {
        capacity: '۶۰ اتاق', occupied: 'میانگین ۳۶ اتاق', arrivals: '۴۲ ورود', departures: '۳۸ خروج',
        states: [{ name: 'اشغال', count: 36, share: 60 }, { name: 'آماده', count: 15, share: 25 }, { name: 'در حال نظافت', count: 6, share: 10 }, { name: 'خارج از سرویس', count: 3, share: 5 }],
        trend: [{ label: 'شنبه', height: 55 }, { label: 'یکشنبه', height: 66 }, { label: 'دوشنبه', height: 48 }, { label: 'سه‌شنبه', height: 74 }, { label: 'چهارشنبه', height: 83 }, { label: 'پنجشنبه', height: 92 }, { label: 'جمعه', height: 78 }],
    },
    '۳۰ روز گذشته': {
        capacity: '۶۰ اتاق', occupied: 'میانگین ۳۹ اتاق', arrivals: '۱۸۳ ورود', departures: '۱۷۶ خروج',
        states: [{ name: 'اشغال', count: 39, share: 65 }, { name: 'آماده', count: 12, share: 20 }, { name: 'در حال نظافت', count: 6, share: 10 }, { name: 'خارج از سرویس', count: 3, share: 5 }],
        trend: [{ label: 'هفته ۱', height: 64 }, { label: 'هفته ۲', height: 73 }, { label: 'هفته ۳', height: 82 }, { label: 'هفته ۴', height: 76 }],
    },
};

export default function HospitalityReports() {
    const [period, setPeriod] = useState<Period>('امروز');
    const report = snapshots[period];

    return (
        <>
            <Head title="گزارش اقامتگاه | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">گزارش اشغال و اقامت</h1><Badge variant="outline">نمونه نمایشی</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">وضعیت اتاق‌ها، ورود و خروج و روند اقامت</p>
                    </div>
                    <Button variant="outline" disabled title="خروجی پس از اتصال گزارش‌های سرور فعال می‌شود"><CalendarRange className="size-4" /> خروجی گزارش</Button>
                </header>

                <div role="note" className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    همه اتاق‌ها، مهمانان و شاخص‌ها ساختگی‌اند. انتخاب بازه فقط سناریوی نمونه را تغییر می‌دهد و اشغال واقعی، درآمد یا نرخ قطعی را نشان نمی‌دهد.
                </div>

                <div role="group" className="flex flex-wrap gap-2" aria-label="انتخاب بازه گزارش">
                    {periods.map((item) => <Button key={item} type="button" size="sm" variant={period === item ? 'default' : 'outline'} aria-pressed={period === item} onClick={() => setPeriod(item)}>{item}</Button>)}
                </div>

                <p className="sr-only" aria-live="polite" aria-atomic="true">گزارش اقامتگاه، بازه انتخاب‌شده: {period}</p>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['ظرفیت نمونه', report.capacity],
                        ['اتاق‌های اشغال', report.occupied],
                        ['ورودهای نمونه', report.arrivals],
                        ['خروج‌های نمونه', report.departures],
                    ].map(([label, value]) => (
                        <Card key={label}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{label}</p><p className="mt-2 text-xl font-bold">{value}</p><p className="mt-1 text-xs text-muted-foreground">{period}</p></CardContent></Card>
                    ))}
                </section>

                <section className="grid gap-4 xl:grid-cols-2">
                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><BedDouble className="size-5" /> ترکیب وضعیت اتاق‌ها</CardTitle><CardDescription>تعداد و سهم نمونه هر وضعیت برای {period}</CardDescription></CardHeader>
                        <CardContent className="space-y-4">
                            {report.states.map((state) => (
                                <div key={state.name}>
                                    <div className="mb-1 flex justify-between gap-2 text-sm"><span>{state.name} · {state.count} اتاق</span><span className="tabular-nums">{state.share}٪</span></div>
                                    <div className="h-3 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary/70" style={{ width: state.share + '%' }} /></div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><ChartColumn className="size-5" /> روند اشغال</CardTitle><CardDescription>شاخص نسبی نمونه در {period}، بدون ادعای نرخ واقعی</CardDescription></CardHeader>
                        <CardContent>
                            <div role="img" aria-label={'نمودار روند نسبی اشغال برای ' + period} className="flex h-48 items-end justify-between gap-2 border-b pb-2">
                                {report.trend.map((item) => (
                                    <div key={item.label} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-2">
                                        <div className="w-full max-w-10 rounded-t-md bg-primary/70" style={{ height: item.height + '%' }} />
                                        <span className="text-[10px] text-muted-foreground">{item.label}</span>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><Users className="size-5" /> شاخص‌های اقامت</CardTitle><CardDescription>تعریف دقیق و تجمیع نهایی باید در قرارداد API مشخص شود</CardDescription></CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-3">
                        {[
                            ['نرخ اشغال', 'اتاق‌های اشغال تقسیم بر ظرفیت قابل فروش؛ وضعیت نظافت و تعمیر باید لحاظ شود'],
                            ['میانگین مدت اقامت', 'مجموع شب اقامت تقسیم بر تعداد رزرو تکمیل‌شده'],
                            ['درآمد هر اتاق', 'فقط بر اساس سند مالی قطعی و بازه زمانی؛ در این نمونه محاسبه نمی‌شود'],
                        ].map(([title, description]) => (
                            <div key={title} className="rounded-lg border p-3"><p className="font-medium">{title}</p><p className="mt-1 text-xs leading-5 text-muted-foreground">{description}</p></div>
                        ))}
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
