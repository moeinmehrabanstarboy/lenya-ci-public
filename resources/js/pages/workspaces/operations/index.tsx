import { Head, Link, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { useState, type ReactNode } from 'react';
import {
    Activity,
    ArrowDownUp,
    Award,
    Boxes,
    ClipboardCheck,
    ClipboardList,
    Code2,
    MessageSquareText,
    Package,
    ShoppingBag,
    ShoppingCart,
    Webhook,
} from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import { Button } from '@/components/ui/button';
import ManufacturingPrerequisiteGuideDialog, {
    type ManufacturingGuideStep,
} from '@/components/workspaces/manufacturing/prerequisite-guide-dialog';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type DashboardOrder = {
    id: number;
    party_name?: string | null;
    status?: string;
    created_at?: string | null;
};

type DashboardMovement = {
    id: number;
    product_name?: string | null;
    warehouse_name?: string | null;
    created_at?: string | null;
};

type PageProps = {
    workspace: { id: number; name: string; currency: string };
    canManage: boolean;
    canManageInventory: boolean;
    canManageCustomerModules: boolean;
    canViewApiTokens: boolean;
    metrics: {
        products: number;
        warehouses: number;
        stockLines: number;
        salesOrders: number;
        purchaseOrders: number;
    };
    guideCounts: {
        activeCatalogItems: number;
        activeInventoryProducts: number;
        activeWarehouses: number;
        activeParties: number;
    };
    recentSales: DashboardOrder[];
    recentPurchases: DashboardOrder[];
    recentMovements: DashboardMovement[];
};

const statusLabels: Record<string, string> = {
    draft: 'پیش‌نویس',
    submitted: 'ثبت‌شده',
    posted: 'نهایی‌شده',
    received: 'دریافت‌شده',
    partially_received: 'دریافت ناقص',
    completed: 'تکمیل‌شده',
    cancelled: 'لغوشده',
};

const formatDate = (value?: string | null) =>
    value ? formatPersianDateTime(value) : '—';

function MetricCard({
    title,
    value,
    detail,
    icon,
}: {
    title: string;
    value: number;
    detail: string;
    icon: ReactNode;
}) {
    return (
        <Card>
            <CardContent className="flex items-start justify-between gap-3 p-4 sm:p-5">
                <div className="min-w-0">
                    <p className="text-sm text-muted-foreground">{title}</p>
                    <p className="mt-2 text-2xl font-bold tabular-nums">
                        {value.toLocaleString('fa-IR')}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {detail}
                    </p>
                </div>
                <span className="rounded-xl bg-primary/10 p-2.5 text-primary">
                    {icon}
                </span>
            </CardContent>
        </Card>
    );
}

function OrderList({
    title,
    description,
    rows,
}: {
    title: string;
    description: string;
    rows: DashboardOrder[];
}) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>{title}</CardTitle>
                <CardDescription>{description}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                {rows.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-5 text-center text-sm text-muted-foreground">
                        هنوز سفارشی ثبت نشده است.
                    </p>
                ) : (
                    rows.map((order) => (
                        <div
                            key={order.id}
                            className="flex flex-wrap items-center justify-between gap-3 border-b pb-3 last:border-0 last:pb-0"
                        >
                            <div className="min-w-0">
                                <p className="font-medium">
                                    سفارش #{order.id.toLocaleString('fa-IR')}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {order.party_name || 'بدون طرف حساب'} ·{' '}
                                    {formatDate(order.created_at)}
                                </p>
                            </div>
                            <Badge
                                variant={
                                    order.status === 'cancelled'
                                        ? 'destructive'
                                        : 'secondary'
                                }
                            >
                                {statusLabels[order.status ?? ''] ??
                                    order.status ??
                                    'نامشخص'}
                            </Badge>
                        </div>
                    ))
                )}
            </CardContent>
        </Card>
    );
}

export default function OperationsDashboard() {
    const props = usePage().props as unknown as PageProps;
    const [guideOpen, setGuideOpen] = useState(false);
    const {
        workspace,
        metrics,
        recentSales,
        recentPurchases,
        recentMovements,
    } = props;
    const workspaceBase = '/workspaces/' + workspace.id;
    const base = workspaceBase + '/operations';
    const prerequisiteSteps: ManufacturingGuideStep[] = [
        {
            id: 'catalog-items',
            title: 'کالا و خدمات فعال',
            description: props.canManage
                ? 'اقلامی که در خرید، فروش و عملیات روزانه انتخاب می‌کنید باید ابتدا در کاتالوگ همین فضای کاری ثبت و فعال شده باشند.'
                : 'کالای فعال قابل استفاده‌ای وجود ندارد. ایجاد یا فعال‌سازی اقلام به مجوز مدیریت کاتالوگ نیاز دارد؛ از مالک یا مدیر فضای کاری درخواست دسترسی کنید.',
            status:
                props.guideCounts.activeCatalogItems > 0 ? 'ready' : 'missing',
            ...(props.canManage
                ? {
                      actionLabel: 'رفتن به مدیریت کالا و خدمات',
                      href: base + '/catalog',
                  }
                : {}),
        },
        {
            id: 'inventory-products',
            title: 'کالای قابل انبارگردانی',
            description: props.canManage
                ? 'برای ثبت ورود، خروج، انتقال و موجودی‌گیری، دست‌کم یک کالای فعال از نوع کالا با کنترل موجودی لازم است؛ خدمت یا کالای بدون کنترل موجودی در گردش انبار ظاهر نمی‌شود.'
                : 'کالای فعالِ قابل انبارگردانی وجود ندارد. برای ساخت کالا یا فعال‌کردن کنترل موجودی، از مالک یا مدیر فضای کاری مجوز مدیریت کاتالوگ بخواهید.',
            status:
                props.guideCounts.activeInventoryProducts > 0
                    ? 'ready'
                    : 'missing',
            ...(props.canManage
                ? {
                      actionLabel: 'ساخت یا بررسی کالای انبارگردانی',
                      href: base + '/catalog',
                  }
                : {}),
        },
        {
            id: 'active-warehouse',
            title: 'انبار فعال و در دسترس',
            description: props.canManageInventory
                ? 'گردش موجودی فقط در انبار فعال و در محدوده شعب مجاز شما ثبت می‌شود. در صفحه انبار می‌توانید انبار مناسب را بسازید یا وضعیت آن را بررسی کنید.'
                : 'انبار قابل مدیریت در محدوده دسترسی شما وجود ندارد. برای ایجاد انبار یا ثبت گردش موجودی، از مالک یا مدیر فضای کاری دسترسی مدیریت موجودی بخواهید.',
            status:
                props.guideCounts.activeWarehouses > 0 ? 'ready' : 'missing',
            ...(props.canManageInventory
                ? {
                      actionLabel: 'رفتن به مدیریت انبارها',
                      href: base + '/inventory',
                  }
                : {}),
        },
        {
            id: 'active-party',
            title: 'مشتری و تأمین‌کننده',
            description: props.canManage
                ? 'برای خرید و فروش باید طرف تجاری متناسب با نقش سند در دفتر طرف‌حساب‌ها تعریف و فعال باشد. این مورد برای ثبت گردش ساده انبار اجباری نیست.'
                : 'طرف تجاری در فهرست فعلی موجود نیست. برای ثبت مشتری یا تأمین‌کننده، از مالک یا مدیر فضای کاری مجوز مدیریت عملیات بخواهید.',
            status:
                props.guideCounts.activeParties > 0 ? 'ready' : 'recommended',
            ...(props.canManage
                ? {
                      actionLabel: 'رفتن به دفتر طرف‌حساب‌ها',
                      href: base + '/parties',
                  }
                : {}),
        },
    ];

    const shortcuts = [
        {
            title: 'کالا و خدمات',
            detail: 'مدیریت کاتالوگ و واحدها',
            href: base + '/catalog',
            icon: <Package className="size-5" />,
        },
        {
            title: 'موجودی انبار',
            detail: 'موجودی، گردش و انتقال‌ها',
            href: base + '/inventory',
            icon: <Boxes className="size-5" />,
        },
        {
            title: 'خرید',
            detail: 'سفارش‌ها و دریافت خرید',
            href: base + '/purchasing',
            icon: <ShoppingCart className="size-5" />,
        },
        {
            title: 'فروش',
            detail: 'سفارش‌ها و برگشت فروش',
            href: base + '/sales',
            icon: <ShoppingBag className="size-5" />,
        },
        {
            title: 'فروش سریع',
            detail: 'ثبت فروش و دریافت وجه',
            href: base + '/pos',
            icon: <Activity className="size-5" />,
        },
        {
            title: 'طرف حساب‌ها',
            detail: 'مشتریان و تأمین‌کنندگان',
            href: base + '/parties',
            icon: <ClipboardList className="size-5" />,
        },
    ];

    const integrationShortcuts = [
        {
            title: 'باشگاه مشتریان',
            detail: 'مدیریت امتیازها، سطح‌ها و پاداش‌ها',
            available: props.canManageCustomerModules,
            href: workspaceBase + '/loyalty',
            icon: <Award className="size-5" />,
        },
        {
            title: 'پیامک',
            detail: 'قالب‌ها، رضایت و گزارش ارسال',
            available: props.canManageCustomerModules,
            href: workspaceBase + '/sms',
            icon: <MessageSquareText className="size-5" />,
        },
        {
            title: 'وب‌هوک‌ها',
            detail: 'اتصال امن سرویس‌های بیرونی',
            available: props.canManageCustomerModules,
            href: workspaceBase + '/webhooks',
            icon: <Webhook className="size-5" />,
        },
        {
            title: 'تبادل داده',
            detail: 'ورود و خروج فایل‌های CSV و XLSX',
            available: props.canManageCustomerModules,
            href: workspaceBase + '/data-exchange',
            icon: <ArrowDownUp className="size-5" />,
        },
        {
            title: 'توکن‌های API',
            detail: 'مدیریت دسترسی برنامه‌های متصل',
            available: props.canViewApiTokens,
            href: workspaceBase + '/api-tokens',
            icon: <Code2 className="size-5" />,
        },
    ];

    return (
        <>
            <Head title="نمای کلی عملیات" />
            <div
                dir="rtl"
                className="operations-dashboard-page mx-auto max-w-7xl min-w-0 space-y-6 pb-10"
            >
                <PageContextHeader
                                    title={<>نمای کلی عملیات</>}
                                    description={<>{workspace.name} · داده‌های واقعی فضای کاری با رعایت
                                            دسترسی شعب</>}
                                    dataTourTarget="operations-overview-overview"
                                    actions={<>
                <div className="space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            
                                            <Badge variant="secondary">
                                                {props.canManage
                                                    ? 'دسترسی مدیریت'
                                                    : 'فقط مشاهده'}
                                            </Badge>
                                            {props.canManageInventory && (
                                                <Badge variant="outline">مدیریت موجودی</Badge>
                                            )}
                                        </div>
                                        
                                    </div>
                                    <Badge variant="outline">
                                        اتصال زنده به عملیات Workspace
                                    </Badge>
                </>}
                                ></PageContextHeader>

                <Card
                    className="operations-dashboard-guide overflow-hidden"
                    data-lenya-tour-target="operations-overview-primary-task"
                >
                    <CardContent className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                        <div className="flex min-w-0 items-start gap-3">
                            <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-primary/10 text-primary">
                                <ClipboardCheck className="size-5" />
                            </span>
                            <div className="min-w-0 space-y-1">
                                <h2 className="font-semibold">
                                    برای شروع عملیات، پیش‌نیازها را آماده کنید
                                </h2>
                                <p className="max-w-3xl text-sm leading-6 text-muted-foreground">
                                    کالا، موجودی قابل ردیابی، انبار و طرف‌های
                                    تجاری را از همین‌جا بررسی کنید. اگر موردی ثبت
                                    نشده باشد، راهنما شما را مستقیم به صفحه ساخت
                                    آن می‌برد.
                                </p>
                            </div>
                        </div>
                        <Button
                            type="button"
                            className="shrink-0"
                            onClick={() => setGuideOpen(true)}
                        >
                            بررسی پیش‌نیازها
                            <ClipboardCheck className="mr-2 size-4" />
                        </Button>
                    </CardContent>
                </Card>

                <section
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5"
                    data-lenya-tour-target="operations-overview-metrics"
                >
                    <MetricCard
                        title="کالا و خدمات"
                        value={metrics.products}
                        detail="تعداد رکوردهای کاتالوگ"
                        icon={<Package className="size-5" />}
                    />
                    <MetricCard
                        title="انبارها"
                        value={metrics.warehouses}
                        detail="انبارهای قابل مشاهده"
                        icon={<Boxes className="size-5" />}
                    />
                    <MetricCard
                        title="ردیف‌های موجودی"
                        value={metrics.stockLines}
                        detail="رکوردهای دارای موجودی"
                        icon={<Activity className="size-5" />}
                    />
                    <MetricCard
                        title="سفارش‌های فروش"
                        value={metrics.salesOrders}
                        detail="در محدوده دسترسی شما"
                        icon={<ShoppingBag className="size-5" />}
                    />
                    <MetricCard
                        title="سفارش‌های خرید"
                        value={metrics.purchaseOrders}
                        detail="در محدوده دسترسی شما"
                        icon={<ShoppingCart className="size-5" />}
                    />
                </section>

                <section className="grid gap-4 xl:grid-cols-2">
                    <OrderList
                        title="فروش‌های اخیر"
                        description="آخرین سفارش‌های فروش قابل مشاهده"
                        rows={recentSales}
                    />
                    <OrderList
                        title="خریدهای اخیر"
                        description="آخرین سفارش‌های خرید قابل مشاهده"
                        rows={recentPurchases}
                    />
                </section>

                <section className="grid gap-4 lg:grid-cols-[1.2fr_1fr]">
                    <Card>
                        <CardHeader>
                            <CardTitle>گردش‌های اخیر موجودی</CardTitle>
                            <CardDescription>
                                آخرین رویدادهای ثبت‌شده در انبارهای قابل مشاهده
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {recentMovements.length === 0 ? (
                                <p className="rounded-lg border border-dashed p-5 text-center text-sm text-muted-foreground">
                                    هنوز گردش موجودی ثبت نشده است.
                                </p>
                            ) : (
                                recentMovements.map((movement) => (
                                    <div
                                        key={movement.id}
                                        className="flex flex-wrap items-center justify-between gap-3 border-b pb-3 last:border-0 last:pb-0"
                                    >
                                        <div>
                                            <p className="text-sm font-medium">
                                                {movement.product_name ||
                                                    'کالای نامشخص'}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {movement.warehouse_name ||
                                                    'انبار نامشخص'}{' '}
                                                · #{movement.id}
                                            </p>
                                        </div>
                                        <time className="text-xs text-muted-foreground">
                                            {formatDate(movement.created_at)}
                                        </time>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>دسترسی سریع</CardTitle>
                            <CardDescription>
                                رفتن به گردش‌کارهای عملیاتی متصل به Workspace
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-2 sm:grid-cols-2 lg:grid-cols-1">
                            {shortcuts.map((item) => (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    className="flex items-center gap-3 rounded-lg border p-3 transition-colors hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    <span className="rounded-lg bg-primary/10 p-2 text-primary">
                                        {item.icon}
                                    </span>
                                    <span className="min-w-0">
                                        <span className="block text-sm font-medium">
                                            {item.title}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {item.detail}
                                        </span>
                                    </span>
                                </Link>
                            ))}
                        </CardContent>
                    </Card>
                </section>

                {(props.canManageCustomerModules || props.canViewApiTokens) && (
                    <section className="space-y-4">
                        <div className="space-y-1">
                            <h2 className="text-lg font-semibold">
                                باشگاه مشتریان و یکپارچه‌سازی
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                ابزارهای مدیریتی و اتصال سیستم‌های بیرونی این
                                فضای کاری
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {integrationShortcuts
                                .filter((item) => item.available)
                                .map((item) => (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        className="flex items-center gap-3 rounded-xl border bg-card p-4 transition-colors hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        <span className="rounded-lg bg-primary/10 p-2.5 text-primary">
                                            {item.icon}
                                        </span>
                                        <span className="min-w-0">
                                            <span className="block text-sm font-medium">
                                                {item.title}
                                            </span>
                                            <span className="mt-1 block text-xs text-muted-foreground">
                                                {item.detail}
                                            </span>
                                        </span>
                                    </Link>
                                ))}
                        </div>
                    </section>
                )}

                <ManufacturingPrerequisiteGuideDialog
                    open={guideOpen}
                    onOpenChange={setGuideOpen}
                    title="پیش از شروع، منابع عملیاتی را آماده کنید"
                    description="وضعیت هر پیش‌نیاز از داده‌های واقعی همین فضای کاری و محدوده دسترسی شما محاسبه شده است. مورد ناقص را انتخاب کنید تا صفحه ساخت یا مدیریت آن باز شود."
                    steps={prerequisiteSteps}
                    footerNote="پس از ثبت هر مورد، به همین داشبورد برگردید. اطلاعات و مجوزها دوباره از سرور دریافت می‌شوند؛ هیچ کالا، انبار یا طرف‌حسابی به‌صورت خودکار و بدون ثبت شما ساخته نخواهد شد."
                />
                <p className="text-xs text-muted-foreground">
                    آمار این صفحه فقط رکوردهای مجاز در Tenant، Workspace و شعب
                    قابل دسترسی را نمایش می‌دهد؛ عملیات مالی و تغییرات وضعیت از
                    صفحه تخصصی هر بخش انجام می‌شود.
                </p>
            </div>
        </>
    );
}

OperationsDashboard.layout = { breadcrumbs: [{ title: 'عملیات مشترک' }] };
