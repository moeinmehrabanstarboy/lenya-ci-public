import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { BarChart3, CalendarRange, Package, TrendingUp } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type Period = '۷ روز گذشته' | '۳۰ روز گذشته' | 'این فصل';
type Snapshot = {
    orders: string;
    lowStock: string;
    averageOrder: string;
    bars: { label: string; height: number; value: string }[];
    categories: { name: string; share: number }[];
    stock: { title: string; value: string; hint: string }[];
};

const periods: Period[] = ['۷ روز گذشته', '۳۰ روز گذشته', 'این فصل'];
const snapshots: Record<Period, Snapshot> = {
    '۷ روز گذشته': {
        orders: '۳۸ سفارش', lowStock: '۷ قلم', averageOrder: 'مبلغ تعیین نشده',
        bars: [
            { label: 'شنبه', height: 42, value: '۴٫۲' }, { label: 'یکشنبه', height: 68, value: '۶٫۸' },
            { label: 'دوشنبه', height: 54, value: '۵٫۴' }, { label: 'سه‌شنبه', height: 82, value: '۸٫۲' },
            { label: 'چهارشنبه', height: 62, value: '۶٫۲' }, { label: 'پنجشنبه', height: 94, value: '۹٫۴' },
            { label: 'جمعه', height: 73, value: '۷٫۳' },
        ],
        categories: [{ name: 'نوشیدنی', share: 42 }, { name: 'لوازم خانه', share: 28 }, { name: 'نوشت‌افزار', share: 18 }, { name: 'سایر', share: 12 }],
        stock: [{ title: 'کم‌موجودی', value: '۷ قلم', hint: 'بازبینی آستانه سفارش' }, { title: 'ناموجود', value: '۲ قلم', hint: 'بررسی امکان تأمین' }, { title: 'گردش بالا', value: '۵ قلم', hint: 'بازبینی موجودی شعب' }],
    },
    '۳۰ روز گذشته': {
        orders: '۱۵۶ سفارش', lowStock: '۱۱ قلم', averageOrder: 'مبلغ تعیین نشده',
        bars: [
            { label: 'هفته ۱', height: 52, value: '۵٫۲' }, { label: 'هفته ۲', height: 76, value: '۷٫۶' },
            { label: 'هفته ۳', height: 63, value: '۶٫۳' }, { label: 'هفته ۴', height: 91, value: '۹٫۱' },
        ],
        categories: [{ name: 'نوشیدنی', share: 36 }, { name: 'لوازم خانه', share: 31 }, { name: 'نوشت‌افزار', share: 21 }, { name: 'سایر', share: 12 }],
        stock: [{ title: 'کم‌موجودی', value: '۱۱ قلم', hint: 'بازبینی سفارش‌های تأمین' }, { title: 'ناموجود', value: '۴ قلم', hint: 'بررسی جایگزین کالا' }, { title: 'گردش بالا', value: '۹ قلم', hint: 'بازبینی چیدمان انبار' }],
    },
    'این فصل': {
        orders: '۵۱۲ سفارش', lowStock: '۱۸ قلم', averageOrder: 'مبلغ تعیین نشده',
        bars: [
            { label: 'ماه ۱', height: 61, value: '۶٫۱' }, { label: 'ماه ۲', height: 83, value: '۸٫۳' },
            { label: 'ماه ۳', height: 74, value: '۷٫۴' },
        ],
        categories: [{ name: 'نوشیدنی', share: 39 }, { name: 'لوازم خانه', share: 25 }, { name: 'نوشت‌افزار', share: 23 }, { name: 'سایر', share: 13 }],
        stock: [{ title: 'کم‌موجودی', value: '۱۸ قلم', hint: 'بازبینی سطح تأمین فصلی' }, { title: 'ناموجود', value: '۶ قلم', hint: 'بررسی اقلام متوقف‌شده' }, { title: 'گردش بالا', value: '۱۴ قلم', hint: 'برنامه‌ریزی replenishment' }],
    },
};

export default function StoreReports() {
    const [period, setPeriod] = useState<Period>('۷ روز گذشته');
    const report = snapshots[period];

    return (
        <>
            <Head title="گزارش فروشگاه | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">گزارش‌های فروشگاه</h1><Badge variant="outline">نمونه نمایشی</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">روند سفارش‌ها، دسته‌های پرفروش و وضعیت موجودی نمونه</p>
                    </div>
                    <Button variant="outline" disabled title="خروجی فقط پس از اتصال گزارش‌های سرور فعال می‌شود"><CalendarRange className="size-4" /> خروجی گزارش</Button>
                </header>

                <div role="note" className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    همه شاخص‌ها و نمودارها ساختگی‌اند و فقط با انتخاب بازه، سناریوی نمونه عوض می‌شود. هیچ داده فروش، موجودی، مالیات یا مبلغ قطعی از این صفحه قابل استنتاج نیست.
                </div>

                <div role="group" className="flex flex-wrap gap-2" aria-label="انتخاب بازه گزارش">
                    {periods.map((item) => <Button key={item} type="button" size="sm" variant={period === item ? 'default' : 'outline'} aria-pressed={period === item} onClick={() => setPeriod(item)}>{item}</Button>)}
                </div>

                <p className="sr-only" aria-live="polite" aria-atomic="true">گزارش فروشگاه، بازه انتخاب‌شده: {period}</p>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        { title: 'فروش ناخالص', value: 'مبلغ تعیین نشده', hint: period + ' · مقدار مالی ارائه نشده' },
                        { title: 'تعداد سفارش', value: report.orders, hint: 'تعداد نمونه در بازه انتخابی' },
                        { title: 'میانگین سفارش', value: report.averageOrder, hint: 'برای محاسبه به داده مالی معتبر نیاز است' },
                        { title: 'اقلام کم‌موجودی', value: report.lowStock, hint: 'عدد نمونه؛ آستانه تعریف نشده' },
                    ].map((item) => (
                        <Card key={item.title}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{item.title}</p><p className="mt-2 break-words text-xl font-bold">{item.value}</p><p className="mt-1 text-xs text-muted-foreground">{item.hint}</p></CardContent></Card>
                    ))}
                </section>

                <section className="grid gap-4 xl:grid-cols-[1.4fr_1fr]">
                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><BarChart3 className="size-5" /> روند سفارش‌ها</CardTitle><CardDescription>{period} · شاخص نسبی نمونه، نه مبلغ فروش</CardDescription></CardHeader>
                        <CardContent>
                            <div role="img" aria-label={'نمودار روند نسبی سفارش‌ها برای ' + period} className="flex h-52 items-end justify-between gap-2 border-b px-2 pb-2">
                                {report.bars.map((bar) => (
                                    <div key={bar.label} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-2">
                                        <span className="text-xs tabular-nums text-muted-foreground">{bar.value}</span>
                                        <div className="w-full max-w-12 rounded-t-md bg-primary/70" style={{ height: bar.height + '%' }} />
                                        <span className="text-[11px] text-muted-foreground">{bar.label}</span>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><TrendingUp className="size-5" /> ترکیب سفارش نمونه</CardTitle><CardDescription>سهم دسته‌ها در سناریوی انتخاب‌شده</CardDescription></CardHeader>
                        <CardContent className="space-y-4">
                            {report.categories.map((category) => (
                                <div key={category.name}>
                                    <div className="mb-1 flex justify-between gap-2 text-sm"><span>{category.name}</span><span className="tabular-nums">{category.share}٪</span></div>
                                    <div className="h-2 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary/70" style={{ width: category.share + '%' }} /></div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><Package className="size-5" /> توجه‌های موجودی</CardTitle><CardDescription>موارد نمونه برای پیگیری انبار در {period}</CardDescription></CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-3">
                        {report.stock.map((item) => (
                            <div key={item.title} className="rounded-lg border p-3"><p className="text-sm text-muted-foreground">{item.title}</p><p className="mt-1 text-xl font-bold">{item.value}</p><p className="mt-1 text-xs text-muted-foreground">{item.hint}</p></div>
                        ))}
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
