import { Head, Link, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import {
    Boxes,
    Barcode,
    ChartNoAxesCombined,
    CreditCard,
    Package,
    ShoppingCart,
    Truck,
    Users,
    Warehouse,
} from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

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
    {
        href: 'products',
        title: 'کالا و خدمات',
        description: 'کاتالوگ و وضعیت کالاها',
        icon: Package,
    },
    {
        href: 'inventory',
        title: 'انبار و موجودی',
        description: 'مانده، گردش و انتقال کالا',
        icon: Warehouse,
    },
    {
        href: 'purchases',
        title: 'خرید و دریافت',
        description: 'سفارش خرید، دریافت کالا و مرجوعی خرید',
        icon: Truck,
    },
    {
        href: 'sales',
        title: 'فروش سریع و تسویه',
        description: 'فروش POS و ثبت درآمد در دفترکل',
        icon: ShoppingCart,
    },
    {
        href: 'orders',
        title: 'سفارش‌های فروش',
        description: 'پیش‌نویس، نهایی‌سازی و مرجوعی فروش',
        icon: ShoppingCart,
    },
    {
        href: 'customers',
        title: 'مشتریان',
        description: 'طرف‌های تجاری و مشتریان',
        icon: Users,
    },
    {
        href: 'suppliers',
        title: 'تأمین‌کنندگان',
        description: 'مدیریت تأمین‌کنندگان',
        icon: Boxes,
    },
    {
        href: 'purchase-payments',
        title: 'پرداخت‌های خرید',
        description: 'ثبت پرداخت جزئی و پیگیری مانده بدهی در دفترکل',
        icon: CreditCard,
    },
    {
        href: 'catalog-extensions',
        title: 'تنوع و قیمت‌نامه',
        description: 'SKU، بارکد، ویژگی‌ها، قیمت‌نامه و رزرو موجودی',
        icon: Barcode,
        external: true,
    },
    {
        href: 'reports',
        title: 'گزارش‌های فروشگاه',
        description: 'فروش ناخالص، خرید، گردش و مانده واقعی موجودی',
        icon: ChartNoAxesCombined,
    },
] as const;

function count(record?: PageRecord): number {
    return typeof record?.total === 'number' ? record.total : 0;
}

export default function StoreOperationsOverview() {
    const { workspace, records } = usePage().props as unknown as StorePageProps;
    const base = `/workspaces/${workspace.id}/store`;

    return (
        <>
            <Head title={`عملیات فروشگاه | ${workspace.name} | لنیا`} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--store mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                                    title={<>عملیات فروشگاه</>}
                                    description={<>{workspace.name} · متصل به عملیات و حسابداری مشترک</>}
                                    dataTourTarget="store-overview"
                                    actions={<>
                <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            
                                            <Badge variant="outline">
                                                داده واقعی فضای کاری
                                            </Badge>
                                        </div>
                                        
                                    </div>
                                    <Button type="button" variant="outline" asChild>
                                        <Link href="/dashboard">خانه Lenya</Link>
                                    </Button>
                </>}
                                ></PageContextHeader>

                <section
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                    aria-label="خلاصه عملیات فروشگاه"
                    data-lenya-tour-target="store-metrics"
                >
                    {[
                        {
                            label: 'کالا و خدمات',
                            value: count(records.products),
                        },
                        {
                            label: 'مانده‌های انبار',
                            value: count(records.balances),
                        },
                        {
                            label: 'سفارش‌های فروش',
                            value: count(records.orders),
                        },
                        {
                            label: 'طرف‌های تجاری',
                            value: count(records.parties),
                        },
                    ].map((metric) => (
                        <Card key={metric.label}>
                            <CardContent className="p-5">
                                <p className="text-sm text-muted-foreground">
                                    {metric.label}
                                </p>
                                <p className="mt-2 text-2xl font-bold tabular-nums">
                                    {metric.value.toLocaleString('fa-IR')}
                                </p>
                            </CardContent>
                        </Card>
                    ))}
                </section>

                <section
                    className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                    aria-label="بخش‌های فروشگاه"
                    data-lenya-tour-target="store-sections"
                >
                    {sections.map((section) => {
                        const Icon = section.icon;

                        return (
                            <Link
                                key={section.href}
                                href={
                                    section.href === 'catalog-extensions'
                                        ? `/workspaces/${workspace.id}/store-catalog`
                                        : `${base}/${section.href}`
                                }
                                className="rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <Card className="h-full transition-colors hover:border-primary/50">
                                    <CardHeader className="flex flex-row items-start justify-between gap-3">
                                        <div className="space-y-1">
                                            <CardTitle className="text-base">
                                                {section.title}
                                            </CardTitle>
                                            <CardDescription>
                                                {section.description}
                                            </CardDescription>
                                        </div>
                                        <span className="rounded-lg bg-primary/10 p-2 text-primary">
                                            <Icon className="size-5" />
                                        </span>
                                    </CardHeader>
                                </Card>
                            </Link>
                        );
                    })}
                </section>
            </div>
        </>
    );
}
