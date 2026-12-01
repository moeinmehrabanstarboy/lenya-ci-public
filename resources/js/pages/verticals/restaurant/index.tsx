import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ChefHat, Clock3, Coffee, CookingPot, DoorOpen, ReceiptText, Utensils } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type OrderStatus = 'در حال آماده‌سازی' | 'آماده تحویل' | 'ثبت‌شده';
const orders = [
    { id: 'R-208', table: 'میز ۴', channel: 'سالن', items: '۲ لاته، ۱ چیزکیک', elapsed: '۱۲ دقیقه', status: 'در حال آماده‌سازی' as OrderStatus },
    { id: 'R-207', table: 'میز ۲', channel: 'بیرون‌بر', items: '۱ اسپرسو، ۲ کروسان', elapsed: '۸ دقیقه', status: 'آماده تحویل' as OrderStatus },
    { id: 'R-206', table: 'میز ۷', channel: 'سالن', items: '۱ سالاد، ۱ پاستا', elapsed: '۳ دقیقه', status: 'ثبت‌شده' as OrderStatus },
    { id: 'R-205', table: 'ارسال', channel: 'پیک', items: '۲ برگر، ۲ نوشابه', elapsed: '۱۷ دقیقه', status: 'در حال آماده‌سازی' as OrderStatus },
];
const tables = [
    { name: 'میز ۱', zone: 'سالن اصلی', seats: 2, state: 'آزاد' },
    { name: 'میز ۲', zone: 'سالن اصلی', seats: 2, state: 'در حال سرویس' },
    { name: 'میز ۳', zone: 'تراس', seats: 4, state: 'رزروشده' },
    { name: 'میز ۴', zone: 'سالن اصلی', seats: 4, state: 'در حال سرویس' },
    { name: 'میز ۵', zone: 'تراس', seats: 2, state: 'آزاد' },
    { name: 'میز ۶', zone: 'سالن اصلی', seats: 6, state: 'خارج از سرویس' },
    { name: 'میز ۷', zone: 'سالن اصلی', seats: 4, state: 'در حال سرویس' },
    { name: 'میز ۸', zone: 'تراس', seats: 2, state: 'آزاد' },
];

function SummaryCard({ title, value, hint, icon }: { title: string; value: string; hint: string; icon: React.ReactNode }) {
    return <Card><CardContent className="flex items-center justify-between gap-3 p-5"><div><p className="text-sm text-muted-foreground">{title}</p><p className="mt-2 text-2xl font-bold tabular-nums">{value}</p><p className="mt-1 text-xs text-muted-foreground">{hint}</p></div><div className="rounded-xl bg-primary/10 p-3 text-primary">{icon}</div></CardContent></Card>;
}

function tableStyle(state: string) {
    if (state === 'آزاد') return 'border-emerald-500/30 bg-emerald-500/5';
    if (state === 'در حال سرویس') return 'border-primary/30 bg-primary/5';
    if (state === 'رزروشده') return 'border-amber-500/30 bg-amber-500/5';
    return 'border-muted bg-muted/40';
}

export default function RestaurantOverview() {
    const [orderFilter, setOrderFilter] = useState<'همه' | OrderStatus>('همه');
    const [selectedZone, setSelectedZone] = useState('همه سالن‌ها');
    const visibleOrders = useMemo(() => orders.filter((order) => orderFilter === 'همه' || order.status === orderFilter), [orderFilter]);
    const visibleTables = useMemo(() => tables.filter((table) => selectedZone === 'همه سالن‌ها' || table.zone === selectedZone), [selectedZone]);

    return (
        <>
            <Head title="کافه و رستوران | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold tracking-tight">عملیات کافه و رستوران</h1><Badge variant="outline">نمونه نمایشی</Badge></div><p className="mt-2 text-sm text-muted-foreground">مدیریت سالن، سفارش‌ها و صف آماده‌سازی</p></div>
                    <div className="flex flex-wrap gap-2"><Button variant="outline" disabled aria-describedby="vertical-prototype-notice"><ReceiptText className="size-4" /> گزارش شیفت</Button><Button disabled aria-describedby="vertical-prototype-notice"><Utensils className="size-4" /> ثبت سفارش جدید</Button></div>
                </header>

                <section id="vertical-prototype-notice" className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    این صفحه با داده‌های ساختگی کار می‌کند. تغییر میز، ثبت سفارش، ارسال به آشپزخانه و تسویه واقعی نیستند. دکمه‌های گزارش شیفت و ثبت سفارش جدید تا آماده‌شدن APIهای عملیاتی غیرفعال‌اند.
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <SummaryCard title="سفارش‌های باز" value="۱۲" hint="مجموع نمایشی سفارش‌ها" icon={<ReceiptText className="size-5" />} />
                    <SummaryCard title="میزهای در سرویس" value="۳ از ۸" hint="وضعیت نمونه سالن" icon={<Coffee className="size-5" />} />
                    <SummaryCard title="در صف آماده‌سازی" value="۵" hint="نیازمند اقدام آشپزخانه" icon={<CookingPot className="size-5" />} />
                    <SummaryCard title="میانگین انتظار" value="۱۱ دقیقه" hint="زمان نمایشی، نه زمان زنده" icon={<Clock3 className="size-5" />} />
                </section>

                <section className="grid gap-4 xl:grid-cols-[1.25fr_1fr]">
                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-3"><div><CardTitle>نقشه میزها</CardTitle><CardDescription>وضعیت نمونه میزها به تفکیک سالن</CardDescription></div><select aria-label="انتخاب سالن" value={selectedZone} onChange={(event) => setSelectedZone(event.target.value)} className="h-9 rounded-md border bg-background px-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><option>همه سالن‌ها</option><option>سالن اصلی</option><option>تراس</option></select></CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                {visibleTables.length === 0 ? <p className="col-span-full rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">میزی در این سالن ثبت نشده است.</p> : visibleTables.map((table) => (
                                    <div key={table.name} role="group" aria-label={`${table.name}، ${table.state}، ظرفیت ${table.seats} نفر`} className={`min-h-24 rounded-xl border p-3 text-right ${tableStyle(table.state)}`}>
                                        <div className="flex items-center justify-between"><Utensils className="size-4 text-muted-foreground" /><span className="text-xs text-muted-foreground">{table.seats} نفر</span></div>
                                        <p className="mt-3 font-semibold">{table.name}</p>
                                        <p className="mt-1 text-xs text-muted-foreground">{table.state}</p>
                                    </div>
                                ))}
                            </div>
                            <div className="flex flex-wrap gap-3 text-xs text-muted-foreground"><span>● آزاد</span><span>● در حال سرویس</span><span>● رزروشده</span><span>● خارج از سرویس</span></div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle>صف آماده‌سازی (KDS)</CardTitle><CardDescription>کارت‌های سفارش نمونه برای آشپزخانه</CardDescription></CardHeader>
                        <CardContent className="space-y-3">
                            {orders.map((order) => (
                                <div key={order.id} className="rounded-lg border p-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2"><div className="flex items-center gap-2"><span className="font-semibold" dir="ltr">{order.id}</span><Badge variant="outline">{order.channel}</Badge></div><span className="text-xs text-muted-foreground">{order.elapsed}</span></div>
                                    <p className="mt-2 text-sm">{order.items}</p>
                                    <div className="mt-3 flex items-center justify-between gap-2"><span className="text-xs text-muted-foreground">{order.table}</span><Badge variant={order.status === 'آماده تحویل' ? 'secondary' : order.status === 'ثبت‌شده' ? 'outline' : 'default'}>{order.status}</Badge></div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader><div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"><div><CardTitle>سفارش‌های فعال</CardTitle><CardDescription>فیلتر وضعیت سفارش‌های نمونه</CardDescription></div><div className="flex flex-wrap gap-2">{(['همه', 'ثبت‌شده', 'در حال آماده‌سازی', 'آماده تحویل'] as const).map((filter) => <Button key={filter} size="sm" type="button" variant={orderFilter === filter ? 'default' : 'outline'} aria-pressed={orderFilter === filter} onClick={() => setOrderFilter(filter)}>{filter}</Button>)}</div></div></CardHeader>
                    <CardContent>
                        {visibleOrders.length === 0 ? <div className="rounded-lg border border-dashed p-8 text-center"><ChefHat className="mx-auto size-8 text-muted-foreground" /><p className="mt-3 font-medium">سفارشی در این وضعیت نیست</p><p className="mt-1 text-sm text-muted-foreground">فیلتر دیگری انتخاب کنید.</p></div> : (
                            <>
                            <div className="grid gap-3 md:hidden">
                                {visibleOrders.map((order) => (
                                    <article key={order.id} className="rounded-xl border p-4">
                                        <div className="flex items-center justify-between gap-3">
                                            <span dir="ltr" className="font-semibold">{order.id}</span>
                                            <Badge variant="outline">{order.status}</Badge>
                                        </div>
                                        <p className="mt-3 text-sm font-medium">{order.table} · {order.channel}</p>
                                        <p className="mt-1 text-sm text-muted-foreground">{order.items}</p>
                                        <p className="mt-3 text-xs text-muted-foreground">زمان نمونه: {order.elapsed}</p>
                                    </article>
                                ))}
                            </div>
                            <div className="hidden overflow-x-auto rounded-lg border md:block">
                                <table className="w-full min-w-[620px] text-sm">
                                    <thead className="bg-muted/60 text-right text-muted-foreground">
                                        <tr>
                                            <th scope="col" className="px-4 py-3 font-medium">شماره</th>
                                            <th scope="col" className="px-4 py-3 font-medium">مقصد</th>
                                            <th scope="col" className="px-4 py-3 font-medium">کانال</th>
                                            <th scope="col" className="px-4 py-3 font-medium">اقلام</th>
                                            <th scope="col" className="px-4 py-3 font-medium">زمان نمونه</th>
                                            <th scope="col" className="px-4 py-3 font-medium">وضعیت</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {visibleOrders.map((order) => (
                                            <tr key={order.id}>
                                                <td dir="ltr" className="px-4 py-3 font-medium text-right">{order.id}</td>
                                                <td className="px-4 py-3">{order.table}</td>
                                                <td className="px-4 py-3">{order.channel}</td>
                                                <td className="px-4 py-3">{order.items}</td>
                                                <td className="px-4 py-3">{order.elapsed}</td>
                                                <td className="px-4 py-3"><Badge variant="outline">{order.status}</Badge></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            </>
                        )}
                    </CardContent>
                </Card>

                <div className="flex flex-wrap items-center gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><DoorOpen className="size-4" /><span>وضعیت سالن و سفارش‌ها نمونه است؛ رزرو میز و تغییر وضعیت عملیاتی پس از تعریف قرارداد API فعال خواهند شد.</span></div>
            </main>
        </>
    );
}
