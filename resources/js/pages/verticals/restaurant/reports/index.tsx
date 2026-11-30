import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { BarChart3, CalendarRange, Coffee, Users } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type Period = 'شیفت جاری' | 'امروز' | '۷ روز گذشته';
type Snapshot = {
    orders: string;
    preparation: string;
    activeTables: string;
    reservations: string;
    channels: { name: string; count: number; share: number }[];
    popular: { name: string; count: number }[];
    serviceMetrics: { name: string; description: string }[];
};

const periods: Period[] = ['شیفت جاری', 'امروز', '۷ روز گذشته'];
const snapshots: Record<Period, Snapshot> = {
    'شیفت جاری': {
        orders: '۵۰ سفارش', preparation: '۱۱ دقیقه', activeTables: '۳ از ۸ میز', reservations: '۹ رزرو',
        channels: [{ name: 'سالن', count: 24, share: 48 }, { name: 'بیرون‌بر', count: 16, share: 32 }, { name: 'ارسال', count: 10, share: 20 }],
        popular: [{ name: 'لاته', count: 32 }, { name: 'اسپرسو', count: 26 }, { name: 'چیزکیک', count: 18 }, { name: 'پاستا', count: 14 }],
        serviceMetrics: [{ name: 'زمان انتظار', description: 'از ورود مهمان تا ثبت سفارش؛ نیازمند تعریف رویداد شروع و پایان' }, { name: 'زمان آماده‌سازی', description: 'از ثبت سفارش تا آماده تحویل' }, { name: 'زمان اشغال میز', description: 'از شروع سرویس تا آزادسازی میز' }],
    },
    'امروز': {
        orders: '۸۶ سفارش', preparation: '۱۳ دقیقه', activeTables: '۵ از ۸ میز', reservations: '۱۵ رزرو',
        channels: [{ name: 'سالن', count: 42, share: 49 }, { name: 'بیرون‌بر', count: 27, share: 31 }, { name: 'ارسال', count: 17, share: 20 }],
        popular: [{ name: 'لاته', count: 48 }, { name: 'اسپرسو', count: 39 }, { name: 'چیزکیک', count: 28 }, { name: 'پاستا', count: 21 }],
        serviceMetrics: [{ name: 'زمان انتظار', description: 'نمونه امروز؛ زمان‌سنج واقعی ثبت نشده است' }, { name: 'زمان آماده‌سازی', description: 'نمونه امروز؛ از ثبت سفارش تا آماده تحویل' }, { name: 'زمان اشغال میز', description: 'نمونه امروز؛ از شروع سرویس تا آزادسازی میز' }],
    },
    '۷ روز گذشته': {
        orders: '۳۴۲ سفارش', preparation: '۱۲ دقیقه', activeTables: 'میانگین ۴ میز', reservations: '۶۸ رزرو',
        channels: [{ name: 'سالن', count: 167, share: 49 }, { name: 'بیرون‌بر', count: 106, share: 31 }, { name: 'ارسال', count: 69, share: 20 }],
        popular: [{ name: 'لاته', count: 188 }, { name: 'اسپرسو', count: 164 }, { name: 'چیزکیک', count: 120 }, { name: 'پاستا', count: 97 }],
        serviceMetrics: [{ name: 'زمان انتظار', description: 'میانگین نمونه هفتگی؛ ثبت زنده در دسترس نیست' }, { name: 'زمان آماده‌سازی', description: 'میانگین نمونه هفتگی؛ از ثبت تا آماده تحویل' }, { name: 'زمان اشغال میز', description: 'میانگین نمونه هفتگی؛ از شروع سرویس تا آزادسازی' }],
    },
};

export default function RestaurantReports() {
    const [period, setPeriod] = useState<Period>('شیفت جاری');
    const report = snapshots[period];
    const maxPopular = Math.max(...report.popular.map((item) => item.count));

    return (
        <>
            <Head title="گزارش شیفت رستوران | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">گزارش شیفت و خدمات</h1><Badge variant="outline">نمونه نمایشی</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">خلاصه سفارش‌ها، کانال ارائه خدمت و اقلام محبوب</p>
                    </div>
                    <Button variant="outline" disabled title="خروجی پس از اتصال گزارش‌های سرور فعال می‌شود"><CalendarRange className="size-4" /> دریافت گزارش</Button>
                </header>

                <div role="note" className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    همه سفارش‌ها و زمان‌ها ساختگی‌اند. انتخاب بازه فقط سناریوی نمونه را عوض می‌کند و عملکرد واقعی کارکنان، پرداخت یا تسویه را نشان نمی‌دهد.
                </div>

                <div role="group" className="flex flex-wrap gap-2" aria-label="انتخاب بازه گزارش">
                    {periods.map((item) => <Button key={item} type="button" size="sm" variant={period === item ? 'default' : 'outline'} aria-pressed={period === item} onClick={() => setPeriod(item)}>{item}</Button>)}
                </div>

                <p className="sr-only" aria-live="polite" aria-atomic="true">گزارش رستوران، بازه انتخاب‌شده: {period}</p>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['سفارش ثبت‌شده', report.orders],
                        ['میانگین آماده‌سازی', report.preparation],
                        ['میزهای فعال نمونه', report.activeTables],
                        ['رزروهای ثبت‌شده', report.reservations],
                    ].map(([label, value]) => (
                        <Card key={label}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{label}</p><p className="mt-2 text-xl font-bold">{value}</p><p className="mt-1 text-xs text-muted-foreground">{period} · مقدار نمونه</p></CardContent></Card>
                    ))}
                </section>

                <section className="grid gap-4 xl:grid-cols-2">
                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><Coffee className="size-5" /> سفارش به تفکیک کانال</CardTitle><CardDescription>تعداد و سهم نسبی برای {period}</CardDescription></CardHeader>
                        <CardContent className="space-y-4">
                            {report.channels.map((channel) => (
                                <div key={channel.name}>
                                    <div className="mb-1 flex justify-between gap-2 text-sm"><span>{channel.name} · {channel.count} سفارش نمونه</span><span className="tabular-nums">{channel.share}٪</span></div>
                                    <div className="h-3 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary/70" style={{ width: channel.share + '%' }} /></div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><BarChart3 className="size-5" /> اقلام محبوب منو</CardTitle><CardDescription>تعداد سفارش نمونه در بازه انتخابی</CardDescription></CardHeader>
                        <CardContent className="space-y-3">
                            {report.popular.map((item, index) => (
                                <div key={item.name} className="flex items-center gap-3">
                                    <span className="w-6 text-sm text-muted-foreground">{index + 1}</span>
                                    <span className="min-w-0 flex-1 text-sm">{item.name}</span>
                                    <span className="text-sm font-semibold tabular-nums">{item.count}</span>
                                    <div className="w-24 overflow-hidden rounded-full bg-muted"><div className="h-2 rounded-full bg-primary/70" style={{ width: (item.count / maxPopular * 100) + '%' }} /></div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><Users className="size-5" /> شاخص‌های تجربه سرویس</CardTitle><CardDescription>نمونه توضیحی؛ محاسبه معتبر نیازمند قرارداد رویدادهای API است</CardDescription></CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-3">
                        {report.serviceMetrics.map((metric) => (
                            <div key={metric.name} className="rounded-lg border p-3"><p className="font-medium">{metric.name}</p><p className="mt-1 text-xs leading-5 text-muted-foreground">{metric.description}</p></div>
                        ))}
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
