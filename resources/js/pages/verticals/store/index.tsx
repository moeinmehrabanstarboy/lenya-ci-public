import { Head, Link, usePage } from '@inertiajs/react';
import { Boxes, Package, ShoppingCart, Truck, Users, Warehouse } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type PageRecord = { total?: number; data?: unknown[] };
type StorePageProps = {
    workspace: { id: number; name: string };
    records: {
        products?: PageRecord;
        balances?: PageRecord;
        orders?: PageRecord;
        parties?: PageRecord;
    };
};

const sections = [
    { href: 'products', title: 'کالا و خدمات', description: 'کاتالوگ، شناسه کالا و وضعیت فعال بودن', icon: Package },
    { href: 'inventory', title: 'انبار و موجودی', description: 'مانده انبار، گردش و انتقال کالا', icon: Warehouse },
    { href: 'purchases', title: 'خرید و دریافت', description: 'سفارش خرید، دریافت جزئی و برگشت', icon: Truck },
    { href: 'sales', title: 'فروش سریع و تسویه', description: 'ثبت فروش POS و ایجاد سند درآمد در دفترکل', icon: ShoppingCart },
    { href: 'orders', title: 'سفارش‌های فروش', description: 'پیش‌نویس، نهایی‌سازی و برگشت فروش', icon: ShoppingCart },
    { href: 'customers', title: 'مشتریان', description: 'فهرست طرف‌های تجاری و مشتریان', icon: Users },
    { href: 'suppliers', title: 'تأمین‌کنندگان', description: 'مدیریت تأمین‌کنندگان در فضای کاری', icon: Boxes },
] as const;

function count(record?: PageRecord): number {
    return typeof record?.total === 'number' ? record.total : 0;
}

export default function StoreOverview() {
    const { workspace, records } = usePage().props as unknown as StorePageProps;
    const base = `/workspaces/${workspace.id}/store`;

    return (
        <>
            <Head title={`فروشگاه | ${workspace.name} | لنیا`} />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-bold tracking-tight">فروشگاه</h1>
                            <Badge variant="outline">داده واقعی فضای کاری</Badge>
                        </div>
                        <p className="mt-2 text-sm text-muted-foreground">{workspace.name} · عملیات متصل به حسابداری مشترک</p>
                    </div>
                </header>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="خلاصه عملیات فروشگاه">
                    {[
                        { label: 'کالا و خدمات', value: count(records.products), detail: 'رکورد کاتالوگ' },
                        { label: 'مانده‌های انبار', value: count(records.balances), detail: 'ردیف موجودی ثبت‌شده' },
                        { label: 'سفارش‌های فروش', value: count(records.orders), detail: 'سفارش‌های قابل مشاهده' },
                        { label: 'طرف‌های تجاری', value: count(records.parties), detail: 'مشتری و تأمین‌کننده' },
                    ].map((metric) => (
                        <Card key={metric.label}>
                            <CardContent className="p-5">
                                <p className="text-sm text-muted-foreground">{metric.label}</p>
                                <p className="mt-2 text-2xl font-bold tabular-nums">{metric.value.toLocaleString('fa-IR')}</p>
                                <p className="mt-1 text-xs text-muted-foreground">{metric.detail}</p>
                            </CardContent>
                        </Card>
                    ))}
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="بخش‌های فروشگاه">
                    {sections.map((section) => {
                        const Icon = section.icon;
                        return (
                            <Link key={section.href} href={`${base}/${section.href}`} className="rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                <Card className="h-full transition-colors hover:border-primary/50">
                                    <CardHeader className="flex flex-row items-start justify-between gap-3">
                                        <div className="space-y-1">
                                            <CardTitle className="text-base">{section.title}</CardTitle>
                                            <CardDescription>{section.description}</CardDescription>
                                        </div>
                                        <span className="rounded-lg bg-primary/10 p-2 text-primary"><Icon className="size-5" /></span>
                                    </CardHeader>
                                </Card>
                            </Link>
                        );
                    })}
                </section>
            </main>
        </>
    );
}
