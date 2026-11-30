import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { AlertTriangle, ArrowDownToLine, Boxes, CircleDollarSign, Package, Search, ShoppingCart, Truck } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type ProductStatus = 'فعال' | 'کم‌موجودی' | 'ناموجود';
type Product = { id: number; name: string; sku: string; category: string; stock: number; unit: string; price: string; status: ProductStatus };

const sampleProducts: Product[] = [
    { id: 1, name: 'قهوه آسیاب‌شده', sku: 'CF-204', category: 'نوشیدنی', stock: 8, unit: 'بسته', price: '۳۸۵٬۰۰۰', status: 'کم‌موجودی' },
    { id: 2, name: 'ماگ سرامیکی', sku: 'HM-118', category: 'لوازم خانه', stock: 42, unit: 'عدد', price: '۲۴۰٬۰۰۰', status: 'فعال' },
    { id: 3, name: 'دفتر یادداشت', sku: 'ST-052', category: 'نوشت‌افزار', stock: 0, unit: 'عدد', price: '۹۵٬۰۰۰', status: 'ناموجود' },
    { id: 4, name: 'چای ممتاز', sku: 'TE-091', category: 'نوشیدنی', stock: 16, unit: 'بسته', price: '۱۸۰٬۰۰۰', status: 'فعال' },
    { id: 5, name: 'بطری آب', sku: 'BT-011', category: 'لوازم سفر', stock: 5, unit: 'عدد', price: '۱۲۵٬۰۰۰', status: 'کم‌موجودی' },
];

function Metric({ title, value, detail, icon }: { title: string; value: string; detail: string; icon: React.ReactNode }) {
    return (
        <Card>
            <CardContent className="flex items-start justify-between gap-3 p-5">
                <div className="min-w-0">
                    <p className="text-sm text-muted-foreground">{title}</p>
                    <p className="mt-2 text-2xl font-bold tabular-nums">{value}</p>
                    <p className="mt-1 text-xs text-muted-foreground">{detail}</p>
                </div>
                <div className="rounded-xl bg-primary/10 p-3 text-primary">{icon}</div>
            </CardContent>
        </Card>
    );
}

function StatusBadge({ status }: { status: ProductStatus }) {
    const variant = status === 'فعال' ? 'secondary' : status === 'کم‌موجودی' ? 'outline' : 'destructive';
    return <Badge variant={variant}>{status}</Badge>;
}

export default function StoreOverview() {
    const [query, setQuery] = useState('');
    const [status, setStatus] = useState<'همه' | ProductStatus>('همه');

    const filteredProducts = useMemo(() => {
        const normalized = query.trim().toLocaleLowerCase();
        return sampleProducts.filter((product) => {
            const matchesQuery = !normalized || product.name.toLocaleLowerCase().includes(normalized) || product.sku.toLocaleLowerCase().includes(normalized);
            return matchesQuery && (status === 'همه' || product.status === status);
        });
    }, [query, status]);

    return (
        <>
            <Head title="فروشگاه | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-bold tracking-tight">نمای کلی فروشگاه</h1>
                            <Badge variant="outline">نمونه نمایشی</Badge>
                        </div>
                        <p className="mt-2 text-sm text-muted-foreground">نمای عملیاتی کالا، موجودی و فروش روزانه</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" disabled aria-describedby="vertical-prototype-notice" title="اتصال به API هنوز انجام نشده است"><ArrowDownToLine className="size-4" /> دریافت گزارش</Button>
                        <Button disabled aria-describedby="vertical-prototype-notice" title="ثبت واقعی کالا پس از اتصال Backend فعال می‌شود"><Package className="size-4" /> افزودن کالا</Button>
                    </div>
                </header>

                <section id="vertical-prototype-notice" className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    تمام اطلاعات این صفحه ساختگی و صرفاً برای ارزیابی تجربه کاربری هستند. هیچ موجودی، سفارش یا مبلغی ذخیره نمی‌شود. دکمه‌های دریافت گزارش، افزودن کالا و مشاهده همه کارها تا اتصال API مربوط غیرفعال‌اند.
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="شاخص‌های نمونه فروشگاه">
                    <Metric title="فروش امروز" value="۱۲٬۸۵۰٬۰۰۰" detail="مبلغ نمونه · واحد پول تعیین نشده" icon={<CircleDollarSign className="size-5" />} />
                    <Metric title="سفارش‌های امروز" value="۳۸" detail="بازه نمایشی امروز" icon={<ShoppingCart className="size-5" />} />
                    <Metric title="اقلام کم‌موجودی" value="۷" detail="نیازمند بررسی موجودی" icon={<AlertTriangle className="size-5" />} />
                    <Metric title="سفارش‌های خرید" value="۴" detail="۲ مورد در انتظار دریافت" icon={<Truck className="size-5" />} />
                </section>

                <section className="grid gap-4 xl:grid-cols-[1.6fr_1fr]">
                    <Card className="min-w-0">
                        <CardHeader className="gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div><CardTitle>کالاها و موجودی</CardTitle><CardDescription>فهرست نمونه برای نمایش جست‌وجو و فیلتر</CardDescription></div>
                            <div className="relative w-full sm:max-w-xs">
                                <Search className="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                <input aria-label="جست‌وجوی کالا" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="نام کالا یا SKU..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="flex flex-wrap gap-2" aria-label="فیلتر وضعیت کالا">
                                {(['همه', 'فعال', 'کم‌موجودی', 'ناموجود'] as const).map((item) => (
                                    <Button key={item} type="button" size="sm" variant={status === item ? 'default' : 'outline'} aria-pressed={status === item} onClick={() => setStatus(item)}>{item}</Button>
                                ))}
                            </div>
                            {filteredProducts.length === 0 ? (
                                <div className="rounded-lg border border-dashed p-8 text-center">
                                    <Boxes className="mx-auto size-8 text-muted-foreground" />
                                    <p className="mt-3 font-medium">کالایی پیدا نشد</p>
                                    <p className="mt-1 text-sm text-muted-foreground">عبارت جست‌وجو یا فیلتر وضعیت را تغییر دهید.</p>
                                    <Button className="mt-4" size="sm" variant="outline" onClick={() => { setQuery(''); setStatus('همه'); }}>پاک‌کردن فیلترها</Button>
                                </div>
                            ) : (
                                <div className="overflow-x-auto rounded-lg border">
                                    <table className="w-full min-w-[620px] text-sm">
                                        <thead className="bg-muted/60 text-right text-muted-foreground"><tr><th className="px-4 py-3 font-medium">کالا</th><th className="px-4 py-3 font-medium">دسته</th><th className="px-4 py-3 font-medium">موجودی نمونه</th><th className="px-4 py-3 font-medium">قیمت نمونه</th><th className="px-4 py-3 font-medium">وضعیت</th></tr></thead>
                                        <tbody className="divide-y">
                                            {filteredProducts.map((product) => (
                                                <tr key={product.id} className="hover:bg-muted/30">
                                                    <td className="px-4 py-3"><p className="font-medium">{product.name}</p><p dir="ltr" className="mt-1 text-left text-xs text-muted-foreground">{product.sku}</p></td>
                                                    <td className="px-4 py-3 text-muted-foreground">{product.category}</td>
                                                    <td className="px-4 py-3 tabular-nums">{product.stock} {product.unit}</td>
                                                    <td className="px-4 py-3 tabular-nums">{product.price}</td>
                                                    <td className="px-4 py-3"><StatusBadge status={product.status} /></td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                            <p className="text-xs text-muted-foreground">نمایش {filteredProducts.length} مورد از {sampleProducts.length} کالای نمونه</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader><CardTitle>کارهای نیازمند پیگیری</CardTitle><CardDescription>نمونه‌ای از اولویت‌های عملیاتی</CardDescription></CardHeader>
                        <CardContent className="space-y-3">
                            {[
                                { title: 'بررسی موجودی قهوه آسیاب‌شده', detail: 'موجودی نمونه کمتر از آستانه نمایشی', icon: AlertTriangle },
                                { title: 'دریافت سفارش خرید PO-204', detail: '۳ قلم در انتظار دریافت', icon: Truck },
                                { title: 'بازبینی گزارش فروش', detail: 'گزارش هفتگی نمونه', icon: ShoppingCart },
                            ].map((task) => {
                                const Icon = task.icon;
                                return <div key={task.title} className="flex gap-3 rounded-lg border p-3"><div className="mt-0.5 rounded-lg bg-muted p-2"><Icon className="size-4" /></div><div className="min-w-0"><p className="text-sm font-medium">{task.title}</p><p className="mt-1 text-xs text-muted-foreground">{task.detail}</p></div></div>;
                            })}
                            <Button variant="outline" className="w-full" disabled aria-describedby="vertical-prototype-notice" title="این عملیات پس از اتصال Backend فعال می‌شود">مشاهده همه کارها</Button>
                        </CardContent>
                    </Card>
                </section>
            </main>
        </>
    );
}
