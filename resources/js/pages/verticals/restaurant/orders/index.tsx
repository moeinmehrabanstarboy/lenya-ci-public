import { Head, Link, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { useEffect, useRef, useState } from 'react';

import LiveElapsedTime from '@/components/workspaces/core/LiveElapsedTime';
import {
    ChefHat,
    CheckCheck,
    CircleCheck,
    Clock3,
    Play,
    RefreshCw,
    XCircle,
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

type OrderItem = {
    id: number;
    name: string;
    quantity: string;
    notes: string | null;
    modifiers: string[];
    ingredients: {
        name: string;
        quantity: string;
        unit: string;
        status: 'reserved' | 'consumed' | 'released';
    }[];
};
type Order = {
    id: number;
    tableId: number | null;
    channel: string;
    status: string;
    revision: number;
    notes: string | null;
    createdAt: string;
    updatedAt: string;
    statusElapsedSeconds: number;
    items: OrderItem[];
};
type Props = {
    workspace: { id: number; name: string };
    branch: { id: number; name: string };
    serverTime: string;
    canManage: boolean;
    inventoryConfigured: boolean;
    orders: Order[];
    errors?: Record<string, string>;
};

const statusLabel: Record<string, string> = {
    submitted: 'ثبت‌شده',
    confirmed: 'تأییدشده',
    preparing: 'در حال آماده‌سازی',
    ready: 'آماده تحویل',
    completed: 'تکمیل‌شده',
    cancelled: 'لغوشده',
};
const ingredientStatusLabel: Record<string, string> = {
    reserved: 'رزرو شده',
    consumed: 'مصرف شده',
    released: 'آزاد شده',
};
const channelLabel: Record<string, string> = {
    dine_in: 'سالن',
    takeaway: 'بیرون‌بر',
    delivery: 'ارسال',
};
const nextTransition: Record<
    string,
    { status: string; label: string; icon: typeof Play }
> = {
    submitted: { status: 'confirmed', label: 'تأیید سفارش', icon: CheckCheck },
    confirmed: { status: 'preparing', label: 'شروع آماده‌سازی', icon: Play },
    preparing: { status: 'ready', label: 'آماده تحویل', icon: CheckCheck },
    ready: { status: 'completed', label: 'تکمیل سفارش', icon: CircleCheck },
};
const requestKey = () =>
    globalThis.crypto?.randomUUID?.() ??
    'restaurant-kds-' +
        Date.now().toString(36) +
        '-' +
        Math.random().toString(36).slice(2);

export default function RestaurantOrders() {
    const props = usePage().props as unknown as Props;
    const base =
        '/workspaces/' +
        props.workspace.id +
        '/branches/' +
        props.branch.id +
        '/restaurant';
    const [busyOrder, setBusyOrder] = useState<number | null>(null);
    const [reasons, setReasons] = useState<Record<number, string>>({});
    const [notice, setNotice] = useState('');
    const [filter, setFilter] = useState('active');
    const pollingRef = useRef(false);

    useEffect(() => {
        const refreshQueue = () => {
            if (document.visibilityState !== 'visible' || pollingRef.current) {
                return;
            }

            pollingRef.current = true;
            router.reload({
                only: ['orders', 'serverTime'],
                onFinish: () => {
                    pollingRef.current = false;
                },
            });
        };

        const interval = window.setInterval(refreshQueue, 4000);
        const handleVisibilityChange = () => {
            if (document.visibilityState === 'visible') {
                refreshQueue();
            }
        };

        document.addEventListener('visibilitychange', handleVisibilityChange);

        return () => {
            window.clearInterval(interval);
            document.removeEventListener(
                'visibilitychange',
                handleVisibilityChange,
            );
        };
    }, []);

    const visibleOrders = props.orders.filter(
        (order) =>
            filter === 'all' ||
            (filter === 'active'
                ? !['completed', 'cancelled'].includes(order.status)
                : order.status === filter),
    );

    function transition(order: Order, nextStatus: string, reason = '') {
        if (busyOrder !== null) return;
        if (nextStatus === 'cancelled' && !reason.trim()) {
            setNotice('برای لغو سفارش ثبت دلیل الزامی است.');
            return;
        }
        setBusyOrder(order.id);
        router.patch(
            base + '/orders/' + order.id + '/status',
            {
                expected_revision: order.revision,
                expected_status: order.status,
                next_status: nextStatus,
                reason: reason.trim() || null,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        'وضعیت سفارش به‌روزرسانی شد و رویداد آن در تاریخچه ثبت شد.',
                    );
                    setReasons((current) => ({ ...current, [order.id]: '' }));
                },
                onError: () =>
                    setNotice(
                        'تغییر وضعیت رد شد؛ ممکن است سفارش هم‌زمان توسط کاربر دیگری تغییر کرده باشد.',
                    ),
                onFinish: () => setBusyOrder(null),
            },
        );
    }

    return (
        <>
            <Head
                title={'صف آماده‌سازی | ' + props.workspace.name + ' | لنیا'}
            />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--restaurant mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                                    title={<>صف آماده‌سازی سفارش‌ها</>}
                                    description={<>{props.workspace.name} · {props.branch.name} · زمان
                                            سرور:{' '}
                                            {new Date(props.serverTime).toLocaleString('fa-IR')}</>}
                                    backAction={<>
                <Link
                                            href={base}
                                            className="mb-3 inline-flex text-sm text-muted-foreground hover:text-foreground"
                                        >
                                            بازگشت به عملیات رستوران
                                        </Link>
                </>}
                                    dataTourTarget="restaurant-orders-overview"
                                    actions={<>
                <div>
                                        
                                        <div className="flex flex-wrap items-center gap-2">
                                            
                                            <Badge variant="outline">
                                                {props.canManage
                                                    ? 'به‌روزرسانی خودکار · دسترسی عملیاتی'
                                                    : 'به‌روزرسانی خودکار · فقط مشاهده'}
                                            </Badge>
                                        </div>
                                        
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            صف در حالت فعال هر ۴ ثانیه بازخوانی می‌شود؛ با پنهان
                                            شدن زبانه، بازخوانی متوقف خواهد شد.
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => router.reload()}
                                    >
                                        <RefreshCw className="size-4" /> تازه‌سازی صف
                                    </Button>
                </>}
                                ></PageContextHeader>

                {props.inventoryConfigured ? (
                    <p className="rounded-lg border border-emerald-500/30 bg-emerald-500/5 p-3 text-sm">
                        مواد اولیه سفارش از انبار مشترک همین شعبه رزرو می‌شود؛ با
                        تکمیل سفارش، مصرف انبار به‌صورت خودکار و ثبت‌شده انجام
                        خواهد شد.
                    </p>
                ) : (
                    <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
                        هنوز انبار مواد اولیه به این شعبه متصل نشده است؛ گردش
                        KDS بدون رزرو مواد اولیه اجرا می‌شود.
                    </p>
                )}
                {notice && (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                    >
                        {notice}
                    </p>
                )}
                {Object.values(props.errors ?? {})
                    .filter(Boolean)
                    .map((error, index) => (
                        <p
                            key={index}
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {error}
                        </p>
                    ))}

                <div className="flex flex-wrap gap-2">
                    {[
                        ['active', 'سفارش‌های باز'],
                        ['submitted', 'ثبت‌شده'],
                        ['confirmed', 'تأییدشده'],
                        ['preparing', 'در حال آماده‌سازی'],
                        ['ready', 'آماده تحویل'],
                        ['all', 'همه وضعیت‌های فعال'],
                    ].map(([value, label]) => (
                        <Button
                            key={value}
                            type="button"
                            size="sm"
                            variant={filter === value ? 'default' : 'outline'}
                            aria-pressed={filter === value}
                            onClick={() => setFilter(value)}
                        >
                            {label}
                        </Button>
                    ))}
                </div>

                <section
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                    data-lenya-tour-target="restaurant-orders-status"
                >
                    {['submitted', 'confirmed', 'preparing', 'ready'].map(
                        (status) => (
                            <Card key={status}>
                                <CardContent className="p-4">
                                    <p className="text-sm text-muted-foreground">
                                        {statusLabel[status]}
                                    </p>
                                    <p className="mt-1 text-2xl font-bold tabular-nums">
                                        {props.orders
                                            .filter(
                                                (order) =>
                                                    order.status === status,
                                            )
                                            .length.toLocaleString('fa-IR')}
                                    </p>
                                </CardContent>
                            </Card>
                        ),
                    )}
                </section>

                <Card data-lenya-tour-target="restaurant-orders-queue">
                    <CardHeader>
                        <CardTitle>
                            <ChefHat className="ml-2 inline size-5" />
                            سفارش‌های صف
                        </CardTitle>
                        <CardDescription>
                            انتقال وضعیت با نسخه مورد انتظار و کلید تکرار انجام
                            می‌شود؛ لغو نیازمند دلیل است.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {visibleOrders.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                سفارشی در این فیلتر وجود ندارد.
                            </p>
                        ) : (
                            visibleOrders.map((order) => {
                                const next = nextTransition[order.status];
                                const NextIcon = next?.icon ?? Clock3;
                                return (
                                    <article
                                        key={order.id}
                                        className="space-y-3 rounded-xl border p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <h3 className="font-semibold">
                                                    سفارش #
                                                    {order.id.toLocaleString(
                                                        'fa-IR',
                                                    )}
                                                </h3>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {channelLabel[
                                                        order.channel
                                                    ] ?? order.channel}{' '}
                                                    ·{' '}
                                                    {order.tableId
                                                        ? 'میز #' +
                                                          order.tableId
                                                        : 'بدون میز'}{' '}
                                                    · ثبت{' '}
                                                    {new Date(
                                                        order.createdAt,
                                                    ).toLocaleString('fa-IR')}
                                                </p>
                                                <p className="mt-1 flex flex-wrap items-center gap-1 text-xs text-muted-foreground">
                                                    مدت وضعیت فعلی:{' '}
                                                    <LiveElapsedTime
                                                        initialSeconds={
                                                            order.statusElapsedSeconds
                                                        }
                                                        running
                                                    />
                                                </p>
                                            </div>
                                            <Badge
                                                variant={
                                                    order.status === 'ready'
                                                        ? 'default'
                                                        : order.status ===
                                                            'cancelled'
                                                          ? 'destructive'
                                                          : 'outline'
                                                }
                                            >
                                                {statusLabel[order.status] ??
                                                    order.status}
                                            </Badge>
                                        </div>
                                        <div className="divide-y rounded-lg bg-muted/20">
                                            {order.items.map((item) => (
                                                <div
                                                    key={item.id}
                                                    className="space-y-1 p-3 text-sm"
                                                >
                                                    <div className="flex justify-between gap-2">
                                                        <span className="font-medium">
                                                            {item.name}
                                                        </span>
                                                        <span className="tabular-nums">
                                                            × {item.quantity}
                                                        </span>
                                                    </div>
                                                    {item.modifiers.length >
                                                        0 && (
                                                        <p className="text-xs text-muted-foreground">
                                                            افزودنی‌ها:{' '}
                                                            {item.modifiers.join(
                                                                '، ',
                                                            )}
                                                        </p>
                                                    )}
                                                    {item.ingredients.length >
                                                        0 && (
                                                        <div className="rounded-md border border-dashed p-2">
                                                            <p className="text-xs font-semibold">
                                                                مواد اولیه
                                                            </p>
                                                            <ul className="mt-1 grid gap-1 sm:grid-cols-2">
                                                                {item.ingredients.map(
                                                                    (
                                                                        ingredient,
                                                                        index,
                                                                    ) => (
                                                                        <li
                                                                            key={
                                                                                index
                                                                            }
                                                                            className="flex flex-wrap items-center justify-between gap-2 text-xs"
                                                                        >
                                                                            <span>
                                                                                {
                                                                                    ingredient.name
                                                                                }{' '}
                                                                                ·{' '}
                                                                                {
                                                                                    ingredient.quantity
                                                                                }{' '}
                                                                                {
                                                                                    ingredient.unit
                                                                                }
                                                                            </span>
                                                                            <Badge
                                                                                variant={
                                                                                    ingredient.status ===
                                                                                    'reserved'
                                                                                        ? 'secondary'
                                                                                        : 'outline'
                                                                                }
                                                                            >
                                                                                {ingredientStatusLabel[
                                                                                    ingredient
                                                                                        .status
                                                                                ] ??
                                                                                    ingredient.status}
                                                                            </Badge>
                                                                        </li>
                                                                    ),
                                                                )}
                                                            </ul>
                                                        </div>
                                                    )}
                                                    {item.notes && (
                                                        <p className="text-xs text-muted-foreground">
                                                            یادداشت قلم:{' '}
                                                            {item.notes}
                                                        </p>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                        {order.notes && (
                                            <p className="rounded-md border border-dashed p-2 text-sm">
                                                یادداشت سفارش: {order.notes}
                                            </p>
                                        )}
                                        <div className="flex flex-wrap items-end gap-2">
                                            {next && props.canManage && (
                                                <Button
                                                    type="button"
                                                    disabled={
                                                        busyOrder !== null
                                                    }
                                                    onClick={() =>
                                                        transition(
                                                            order,
                                                            next.status,
                                                        )
                                                    }
                                                >
                                                    <NextIcon className="size-4" />
                                                    {next.label}
                                                </Button>
                                            )}
                                            {props.canManage &&
                                                ![
                                                    'completed',
                                                    'cancelled',
                                                ].includes(order.status) && (
                                                    <div className="flex min-w-[15rem] flex-1 gap-2">
                                                        <input
                                                            maxLength={500}
                                                            value={
                                                                reasons[
                                                                    order.id
                                                                ] ?? ''
                                                            }
                                                            onChange={(event) =>
                                                                setReasons(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [order.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                            placeholder="دلیل لغو سفارش"
                                                            aria-label={
                                                                'دلیل لغو سفارش ' +
                                                                order.id
                                                            }
                                                            className="h-9 min-w-0 flex-1 rounded-md border bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                        />
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                busyOrder !==
                                                                    null ||
                                                                !(
                                                                    reasons[
                                                                        order.id
                                                                    ] ?? ''
                                                                ).trim()
                                                            }
                                                            onClick={() =>
                                                                transition(
                                                                    order,
                                                                    'cancelled',
                                                                    reasons[
                                                                        order.id
                                                                    ] ?? '',
                                                                )
                                                            }
                                                        >
                                                            <XCircle className="size-4" />
                                                            لغو
                                                        </Button>
                                                    </div>
                                                )}
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            نسخه {order.revision} · آخرین تغییر{' '}
                                            {new Date(
                                                order.updatedAt,
                                            ).toLocaleString('fa-IR')}
                                        </p>
                                    </article>
                                );
                            })
                        )}
                    </CardContent>
                </Card>
                <p className="text-xs leading-5 text-muted-foreground">
                    این صفحه فقط وضعیت آماده‌سازی را مدیریت می‌کند؛ ثبت سفارش،
                    تغییر قیمت، تسویه و ثبت درآمد در جریان‌های مستقل خود انجام
                    می‌شوند.
                </p>
            </div>
        </>
    );
}
