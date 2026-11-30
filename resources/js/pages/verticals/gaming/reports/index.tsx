import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Activity, BarChart3, CalendarRange, Gamepad2 } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type Period = 'امروز' | '۷ روز گذشته' | '۳۰ روز گذشته';
type Snapshot = {
    sessions: string;
    totalUse: string;
    average: string;
    peakLabel: string;
    stations: { name: string; hours: string; share: number }[];
    peak: { time: string; level: number }[];
};
const periods: Period[] = ['امروز', '۷ روز گذشته', '۳۰ روز گذشته'];
const snapshots: Record<Period, Snapshot> = {
    'امروز': {
        sessions: '۲۸ نشست', totalUse: '۳۶ ساعت', average: '۷۴ دقیقه', peakLabel: '۱۸ تا ۲۰',
        stations: [{ name: 'PC-01', hours: '۶٫۲', share: 82 }, { name: 'PC-03', hours: '۵٫۴', share: 72 }, { name: 'PS-01', hours: '۴٫۱', share: 55 }, { name: 'XB-01', hours: '۲٫۸', share: 37 }],
        peak: [{ time: '۱۰–۱۲', level: 35 }, { time: '۱۲–۱۴', level: 52 }, { time: '۱۴–۱۶', level: 68 }, { time: '۱۶–۱۸', level: 91 }, { time: '۱۸–۲۰', level: 100 }, { time: '۲۰–۲۲', level: 76 }],
    },
    '۷ روز گذشته': {
        sessions: '۱۹۶ نشست', totalUse: '۲۵۴ ساعت', average: '۷۸ دقیقه', peakLabel: '۱۶ تا ۲۰',
        stations: [{ name: 'PC-01', hours: '۴۱٫۵', share: 88 }, { name: 'PC-03', hours: '۳۶٫۲', share: 77 }, { name: 'PS-01', hours: '۲۸٫۴', share: 61 }, { name: 'XB-01', hours: '۱۹٫۸', share: 42 }],
        peak: [{ time: '۱۰–۱۲', level: 43 }, { time: '۱۲–۱۴', level: 59 }, { time: '۱۴–۱۶', level: 73 }, { time: '۱۶–۱۸', level: 94 }, { time: '۱۸–۲۰', level: 100 }, { time: '۲۰–۲۲', level: 82 }],
    },
    '۳۰ روز گذشته': {
        sessions: '۸۱۰ نشست', totalUse: '۱٬۰۳۴ ساعت', average: '۷۶ دقیقه', peakLabel: '۱۸ تا ۲۲',
        stations: [{ name: 'PC-01', hours: '۱۶۸', share: 84 }, { name: 'PC-03', hours: '۱۵۲', share: 76 }, { name: 'PS-01', hours: '۱۱۸', share: 59 }, { name: 'XB-01', hours: '۸۳', share: 42 }],
        peak: [{ time: '۱۰–۱۲', level: 38 }, { time: '۱۲–۱۴', level: 56 }, { time: '۱۴–۱۶', level: 71 }, { time: '۱۶–۱۸', level: 89 }, { time: '۱۸–۲۰', level: 100 }, { time: '۲۰–۲۲', level: 92 }],
    },
};

export default function GamingReports() {
    const [period, setPeriod] = useState<Period>('امروز');
    const report = snapshots[period];

    return (
        <>
            <Head title="گزارش گیم‌نت | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">گزارش استفاده و عملکرد</h1><Badge variant="outline">نمونه نمایشی</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">استفاده از ایستگاه‌ها، بازه‌های پرترافیک و نشست‌ها</p>
                    </div>
                    <Button variant="outline" disabled title="خروجی پس از اتصال گزارش‌های سرور فعال می‌شود"><CalendarRange className="size-4" /> خروجی گزارش</Button>
                </header>

                <div role="note" className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    همه داده‌ها ساختگی‌اند و فقط با انتخاب بازه، سناریوی نمونه عوض می‌شود. ساعت استفاده و اشغال واقعی مرکز یا درآمد قطعی را نشان نمی‌دهند؛ تعرفه و تسویه نیز محاسبه نمی‌شود.
                </div>

                <div role="group" className="flex flex-wrap gap-2" aria-label="انتخاب بازه گزارش">
                    {periods.map((item) => <Button key={item} type="button" size="sm" variant={period === item ? 'default' : 'outline'} aria-pressed={period === item} onClick={() => setPeriod(item)}>{item}</Button>)}
                </div>

                <p className="sr-only" aria-live="polite" aria-atomic="true">گزارش گیم‌نت، بازه انتخاب‌شده: {period}</p>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['نشست‌های نمونه', report.sessions],
                        ['زمان استفاده', report.totalUse],
                        ['میانگین مدت نشست', report.average],
                        ['بازه پرترافیک', report.peakLabel],
                    ].map(([label, value]) => (
                        <Card key={label}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{label}</p><p className="mt-2 text-xl font-bold">{value}</p><p className="mt-1 text-xs text-muted-foreground">{period}</p></CardContent></Card>
                    ))}
                </section>

                <section className="grid gap-4 xl:grid-cols-2">
                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><Gamepad2 className="size-5" /> استفاده به تفکیک ایستگاه</CardTitle><CardDescription>ساعت استفاده و نرخ نسبی نمونه برای {period}</CardDescription></CardHeader>
                        <CardContent className="space-y-4">
                            {report.stations.map((station) => (
                                <div key={station.name}>
                                    <div className="mb-1 flex justify-between gap-2 text-sm"><span dir="ltr">{station.name}</span><span className="tabular-nums">{station.hours} ساعت · {station.share}٪</span></div>
                                    <div className="h-3 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary/70" style={{ width: station.share + '%' }} /></div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><BarChart3 className="size-5" /> بازه‌های پرترافیک</CardTitle><CardDescription>شاخص نسبی استفاده در بازه انتخابی</CardDescription></CardHeader>
                        <CardContent>
                            <div role="img" aria-label={'نمودار بازه‌های پرترافیک برای ' + period} className="flex h-48 items-end justify-between gap-2 border-b pb-2">
                                {report.peak.map((item) => (
                                    <div key={item.time} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-2">
                                        <div className="w-full max-w-10 rounded-t-md bg-primary/70" style={{ height: item.level + '%' }} />
                                        <span className="text-[10px] text-muted-foreground">{item.time}</span>
                                    </div>
                                ))}
                            </div>
                            <p className="mt-3 text-xs text-muted-foreground">مقیاس نسبی نمونه است و جایگزین ثبت شروع و پایان نشست در سرور نیست.</p>
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><Activity className="size-5" /> تعریف شاخص‌ها</CardTitle><CardDescription>پیش‌نیاز گزارش دقیق و قابل اتصال</CardDescription></CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-3">
                        {[
                            ['نرخ اشغال', 'زمان استفاده تقسیم بر زمان قابل ارائه هر ایستگاه'],
                            ['مدت نشست', 'فاصله شروع و پایان با ساعت مرجع سرور'],
                            ['درآمد ایستگاه', 'دریافتی قطعی از دفترکل و تسویه؛ در این نمونه محاسبه نمی‌شود'],
                        ].map(([title, description]) => (
                            <div key={title} className="rounded-lg border p-3"><p className="font-medium">{title}</p><p className="mt-1 text-xs leading-5 text-muted-foreground">{description}</p></div>
                        ))}
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
