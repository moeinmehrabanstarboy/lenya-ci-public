import { Head } from '@inertiajs/react';
import { Activity, AlertTriangle, ArrowDownLeft, ArrowUpLeft, ClipboardList, Package, ShoppingCart, Wallet } from 'lucide-react';

import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    DataTable, MetricCard, OperationsShell, SamplePageNote, StatusBadge,
    sampleAmount, samplePurchases, sampleSales,
} from '@/components/workspaces/operations/operations-kit';

const waitingOrders = [
    { id: 'SO-5104', customer: 'مشتری نمونه ۴', items: 2, status: 'در انتظار' },
    { id: 'SO-5105', customer: 'مشتری نمونه ۵', items: 1, status: 'در انتظار' },
    { id: 'SO-5106', customer: 'مشتری نمونه ۶', items: 4, status: 'ثبت‌شده' },
];
const lowStock = [
    { id: 'SKU-1003', name: 'کالای نمونه B', warehouse: 'انبار مرکزی', quantity: 4 },
    { id: 'SKU-1010', name: 'قطعه نمونه D', warehouse: 'انبار شعبه ۱', quantity: 2 },
];

export default function OperationsDashboard() {
    return (
        <>
            <Head title="عملیات مشترک" />
            <OperationsShell active="index" title="نمای کلی عملیات" description="تصویر روزانه فعالیت‌های نمونه، صف‌های کاری و میانبرهای عملیاتی مشترک.">
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <MetricCard title="سفارش‌های در انتظار" value="۸" hint="نمونه · نیازمند پیگیری" icon={<ClipboardList className="size-5" />} tone="warning" />
                    <MetricCard title="هشدارهای موجودی" value="۲" hint="در دو محل نگهداری نمونه" icon={<AlertTriangle className="size-5" />} tone="warning" />
                    <MetricCard title="خریدهای امروز" value={samplePurchases.filter((item) => item.date === 'امروز').length} hint="پیش‌نویس و دریافت نمایشی" icon={<ShoppingCart className="size-5" />} />
                    <MetricCard title="شیفت‌های باز" value="۱" hint="صندوق نمونه · بدون وجه واقعی" icon={<Wallet className="size-5" />} />
                </section>

                <section className="grid gap-4 xl:grid-cols-3">
                    <Card className="xl:col-span-2">
                        <CardHeader><CardTitle>صف سفارش‌ها</CardTitle><CardDescription>نمونه کارهای امروز برای بررسی و پیگیری</CardDescription></CardHeader>
                        <CardContent><DataTable rows={waitingOrders} columns={[
                            { key: 'id', label: 'شناسه' }, { key: 'customer', label: 'مشتری' },
                            { key: 'items', label: 'اقلام' }, { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={String(row.status)} /> },
                        ]} /></CardContent>
                    </Card>
                    <Card>
                        <CardHeader><CardTitle>هشدار موجودی کم</CardTitle><CardDescription>نیازمند بررسی در محیط واقعی پس از اتصال</CardDescription></CardHeader>
                        <CardContent className="space-y-4">
                            {lowStock.map((item) => <div key={item.id} className="flex items-start justify-between gap-3 border-b pb-3 last:border-0"><div><p className="text-sm font-medium">{item.name}</p><p className="text-xs text-muted-foreground">{item.id} · {item.warehouse}</p></div><StatusBadge status="کمبود" /></div>)}
                        </CardContent>
                    </Card>
                </section>

                <section className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader><CardTitle>خریدهای اخیر</CardTitle></CardHeader>
                        <CardContent><div className="space-y-3">{samplePurchases.slice(0, 3).map((item) => <div key={item.id} className="flex items-center justify-between gap-3"><div><p className="text-sm font-medium">{item.id} · {item.supplier}</p><p className="text-xs text-muted-foreground">{item.date} · {item.items} قلم</p></div><span className="text-sm tabular-nums">{sampleAmount(item.total)}</span></div>)}</div></CardContent>
                    </Card>
                    <Card>
                        <CardHeader><CardTitle>فروش‌های اخیر</CardTitle></CardHeader>
                        <CardContent><div className="space-y-3">{sampleSales.slice(0, 3).map((item) => <div key={item.id} className="flex items-center justify-between gap-3"><div><p className="text-sm font-medium">{item.id} · {item.customer}</p><p className="text-xs text-muted-foreground">{item.date}</p></div><span className="text-sm tabular-nums">{sampleAmount(item.total)}</span></div>)}</div></CardContent>
                    </Card>
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        { title: 'دریافت خرید', detail: 'مرور سفارش و ثبت دریافت نمونه', href: '/workspaces/operations/purchasing', icon: <ArrowDownLeft className="size-5" /> },
                        { title: 'ثبت فروش نمونه', detail: 'بررسی فهرست و وضعیت فروش', href: '/workspaces/operations/sales', icon: <ArrowUpLeft className="size-5" /> },
                        { title: 'فروش سریع', detail: 'سبد و پیش‌نمایش رسید', href: '/workspaces/operations/pos', icon: <Activity className="size-5" /> },
                        { title: 'موجودی انبار', detail: 'گردش و جابه‌جایی نمونه', href: '/workspaces/operations/inventory', icon: <Package className="size-5" /> },
                    ].map((item) => <a key={item.title} href={item.href} className="rounded-xl border bg-card p-4 transition-colors hover:bg-muted/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"><div className="mb-3 inline-flex rounded-lg bg-primary/10 p-2 text-primary">{item.icon}</div><p className="font-semibold">{item.title}</p><p className="mt-1 text-xs text-muted-foreground">{item.detail}</p></a>)}
                </section>
                <Card><CardHeader><CardTitle>وضعیت صندوق و شیفت</CardTitle></CardHeader><CardContent className="flex flex-wrap items-center justify-between gap-3"><div><p className="font-medium">شیفت SH-071 · کاربر نمونه ۱</p><p className="text-sm text-muted-foreground">باز از ساعت ۰۸:۰۰ · مبالغ صرفاً نمونه</p></div><StatusBadge status="باز" /></CardContent></Card>
                <SamplePageNote />
            </OperationsShell>
        </>
    );
}
OperationsDashboard.layout = { breadcrumbs: [{ title: 'عملیات مشترک' }] };
