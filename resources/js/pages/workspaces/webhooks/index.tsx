import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useEffect, useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Endpoint = {
    id: number;
    name: string;
    url: string;
    events: string[];
    is_active: boolean;
    max_attempts: number;
    timeout_seconds: number;
    last_success_at: string | null;
    disabled_at: string | null;
    created_at: string;
};
type Delivery = {
    id: number;
    endpoint_id: number;
    endpoint_name: string | null;
    event_key: string;
    status: string;
    attempts: number;
    manual_retry_count: number;
    response_status: number | null;
    last_error: string | null;
    next_attempt_at: string | null;
    delivered_at: string | null;
    created_at: string;
};
type Props = {
    workspace: { id: number; name: string };
    endpoints: Endpoint[];
    deliveries: Delivery[];
    events: string[];
    allowedHostsConfigured: boolean;
    createdSecret: string | null;
    flash?: { success?: string };
};

const eventLabels: Record<string, string> = {
    'sale.posted': 'فروش قطعی شد',
    'sale.returned': 'مرجوعی فروش ثبت شد',
    'purchase.received': 'دریافت خرید ثبت شد',
    'financial.receivable.payment_recorded': 'دریافت وجه از مشتری',
    'financial.payable.payment_recorded': 'پرداخت به تأمین‌کننده',
    'financial.receivable.due_reminder': 'سررسید مطالبات مشتری',
    'financial.payable.due_reminder': 'سررسید بدهی تأمین‌کننده',
    'hospitality.reservation.confirmed': 'تأیید رزرو اقامت',
    'hospitality.reservation.cancelled': 'لغو رزرو اقامت',
    'hospitality.reservation.updated': 'تغییر تاریخ رزرو',
    'hospitality.stay.checked_in': 'پذیرش مهمان',
    'hospitality.stay.checked_out': 'خروج مهمان',
    'hospitality.folio.payment_recorded': 'دریافت وجه اقامت',
    'loyalty.member.enrolled': 'عضویت در باشگاه مشتریان',
    'loyalty.member.reactivated': 'فعال‌سازی مجدد عضویت باشگاه',
    'loyalty.member.deactivated': 'غیرفعال‌سازی عضویت باشگاه',
    'loyalty.points.earned': 'کسب امتیاز وفاداری',
    'loyalty.points.redeemed': 'مصرف امتیاز وفاداری',
    'loyalty.return.adjusted': 'اصلاح امتیاز به‌علت مرجوعی',
};
const statusLabels: Record<string, string> = {
    queued: 'در صف',
    sending: 'در حال ارسال',
    retrying: 'تلاش مجدد زمان‌بندی‌شده',
    delivered: 'تحویل‌شده',
    failed: 'ناموفق',
};

export default function WebhooksIndex({
    workspace,
    endpoints,
    deliveries,
    events,
    allowedHostsConfigured,
    createdSecret,
    flash,
}: Props) {
    const [secretVisible, setSecretVisible] = useState(Boolean(createdSecret));

    useEffect(() => {
        if (createdSecret) setSecretVisible(true);
    }, [createdSecret]);
    const form = useForm({
        name: '',
        url: '',
        events: ['sale.posted'],
        max_attempts: '6',
        timeout_seconds: '10',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            max_attempts: Number(data.max_attempts),
            timeout_seconds: Number(data.timeout_seconds),
        }));
        form.post('/workspaces/' + workspace.id + '/webhooks', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <>
            <Head title={'Webhookهای خروجی ـ ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--webhooks mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                    title={<>اتصال‌های Webhook خروجی</>}
                    description={
                        <>
                            {workspace.name} · ارسال رویدادهای امضاشده به
                            نرم‌افزارهای خارجی
                        </>
                    }
                    actions={
                        <>
                            <Link
                                href={
                                    '/workspaces/' +
                                    workspace.id +
                                    '/integrations/health'
                                }
                                className="inline-flex items-center rounded-lg border px-3 py-2 text-sm hover:bg-muted"
                            >
                                سلامت یکپارچگی‌ها
                            </Link>
                        </>
                    }
                ></PageContextHeader>

                {flash?.success ? (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                    >
                        {flash.success}
                    </p>
                ) : null}
                {!allowedHostsConfigured ? (
                    <p
                        role="alert"
                        className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm"
                    >
                        فهرست مقصدهای مجاز روی سرور خالی است؛ برای فعال‌کردن
                        خروجی باید API_WEBHOOK_ALLOWED_HOSTS را در Environment
                        تنظیم کنید.
                    </p>
                ) : null}

                {createdSecret && secretVisible ? (
                    <section className="space-y-3 rounded-xl border p-5">
                        <div className="flex items-center justify-between gap-3">
                            <h2 className="font-semibold">Secret امضای جدید</h2>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setSecretVisible(false)}
                            >
                                بستن
                            </Button>
                        </div>
                        <code
                            dir="ltr"
                            className="block overflow-x-auto rounded-lg bg-muted p-3 text-sm"
                        >
                            {createdSecret}
                        </code>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                navigator.clipboard.writeText(createdSecret)
                            }
                        >
                            کپی Secret
                        </Button>
                        <p className="text-xs text-muted-foreground">
                            این مقدار فقط همین‌بار قابل مشاهده است. آن را در
                            Secret Store نرم‌افزار مقصد ذخیره کنید.
                        </p>
                    </section>
                ) : null}

                <section className="space-y-3">
                    <BusinessTaskSection
                        className="webhook-endpoint-create-card"
                        title="تعریف Endpoint جدید"
                        description="مقصد باید HTTPS/443 و دامنه آن در فهرست مجاز سرور باشد. آدرس‌های داخلی، IP خصوصی و ریدایرکت پذیرفته نمی‌شوند."
                    >
                        <form onSubmit={submit} className="mt-4 space-y-4">
                            <div className="grid gap-3 md:grid-cols-2">
                                <div>
                                    <Label htmlFor="webhook-name">
                                        نام اتصال
                                    </Label>
                                    <Input
                                        id="webhook-name"
                                        value={form.data.name}
                                        onChange={(e) =>
                                            form.setData('name', e.target.value)
                                        }
                                        maxLength={100}
                                        required
                                    />
                                    {form.errors.name ? (
                                        <p className="mt-1 text-sm text-destructive">
                                            {form.errors.name}
                                        </p>
                                    ) : null}
                                </div>
                                <div>
                                    <Label htmlFor="webhook-url">
                                        URL مقصد
                                    </Label>
                                    <Input
                                        id="webhook-url"
                                        dir="ltr"
                                        inputMode="url"
                                        type="url"
                                        placeholder="https://integration.example.com/lenya/events"
                                        value={form.data.url}
                                        onChange={(e) =>
                                            form.setData('url', e.target.value)
                                        }
                                        required
                                    />
                                    {form.errors.url ? (
                                        <p className="mt-1 text-sm text-destructive">
                                            {form.errors.url}
                                        </p>
                                    ) : null}
                                </div>
                                <div>
                                    <Label htmlFor="webhook-attempts">
                                        حداکثر تلاش خودکار
                                    </Label>
                                    <Input
                                        id="webhook-attempts"
                                        type="number"
                                        min="1"
                                        max="12"
                                        value={form.data.max_attempts}
                                        onChange={(e) =>
                                            form.setData(
                                                'max_attempts',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="webhook-timeout">
                                        مهلت پاسخ (ثانیه)
                                    </Label>
                                    <Input
                                        id="webhook-timeout"
                                        type="number"
                                        min="3"
                                        max="30"
                                        value={form.data.timeout_seconds}
                                        onChange={(e) =>
                                            form.setData(
                                                'timeout_seconds',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                            <fieldset className="space-y-2">
                                <legend className="text-sm font-medium">
                                    رویدادهای قابل ارسال
                                </legend>
                                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                    {events.map((eventKey) => (
                                        <label
                                            key={eventKey}
                                            className="flex items-center gap-2 rounded-lg border p-3 text-sm"
                                        >
                                            <input
                                                type="checkbox"
                                                checked={form.data.events.includes(
                                                    eventKey,
                                                )}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'events',
                                                        e.target.checked
                                                            ? [
                                                                  ...form.data
                                                                      .events,
                                                                  eventKey,
                                                              ]
                                                            : form.data.events.filter(
                                                                  (v) =>
                                                                      v !==
                                                                      eventKey,
                                                              ),
                                                    )
                                                }
                                            />
                                            {eventLabels[eventKey] ?? eventKey}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            {form.errors.events ? (
                                <p className="text-sm text-destructive">
                                    {form.errors.events}
                                </p>
                            ) : null}
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    !allowedHostsConfigured ||
                                    form.data.events.length === 0
                                }
                            >
                                ایجاد اتصال
                            </Button>
                        </form>
                    </BusinessTaskSection>
                </section>

                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b p-4">
                        <h2 className="font-semibold">Endpointهای ثبت‌شده</h2>
                    </div>
                    <div className="divide-y">
                        {endpoints.map((endpoint) => (
                            <article
                                key={endpoint.id}
                                className="space-y-2 p-4"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <p className="font-medium">
                                            {endpoint.name}
                                        </p>
                                        <p
                                            dir="ltr"
                                            className="text-xs break-all text-muted-foreground"
                                        >
                                            {endpoint.url}
                                        </p>
                                    </div>
                                    <span className="text-xs">
                                        {endpoint.is_active
                                            ? 'فعال'
                                            : 'غیرفعال'}
                                    </span>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    رویدادها:{' '}
                                    {endpoint.events
                                        .map((key) => eventLabels[key] ?? key)
                                        .join('، ')}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    حداکثر تلاش: {endpoint.max_attempts} ·
                                    Timeout: {endpoint.timeout_seconds} ثانیه ·
                                    آخرین تحویل موفق:{' '}
                                    {endpoint.last_success_at ??
                                        'هنوز تحویل موفق ندارد'}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => {
                                            if (
                                                window.confirm(
                                                    'Secret فعلی فوراً جایگزین می‌شود. Secret جدید فقط یک‌بار نمایش داده می‌شود و باید در مقصد نیز به‌روزرسانی شود. ادامه می‌دهید؟',
                                                )
                                            ) {
                                                router.post(
                                                    '/workspaces/' +
                                                        workspace.id +
                                                        '/webhooks/' +
                                                        endpoint.id +
                                                        '/rotate-secret',
                                                    {},
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                    >
                                        تعویض Secret
                                    </Button>
                                    {endpoint.is_active ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        'این Endpoint غیرفعال شود؟ تحویل‌های قبلی نگهداری می‌شوند.',
                                                    )
                                                ) {
                                                    router.delete(
                                                        '/workspaces/' +
                                                            workspace.id +
                                                            '/webhooks/' +
                                                            endpoint.id,
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    );
                                                }
                                            }}
                                        >
                                            غیرفعال‌سازی
                                        </Button>
                                    ) : (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        'مقصد Endpoint دوباره از نظر HTTPS و فهرست میزبان‌های مجاز بررسی و سپس فعال می‌شود. ادامه می‌دهید؟',
                                                    )
                                                ) {
                                                    router.post(
                                                        '/workspaces/' +
                                                            workspace.id +
                                                            '/webhooks/' +
                                                            endpoint.id +
                                                            '/activate',
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    );
                                                }
                                            }}
                                        >
                                            فعال‌سازی مجدد
                                        </Button>
                                    )}
                                </div>
                            </article>
                        ))}
                        {!endpoints.length ? (
                            <p className="p-8 text-center text-sm text-muted-foreground">
                                هنوز اتصال Webhook تعریف نشده است.
                            </p>
                        ) : null}
                    </div>
                </section>

                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b p-4">
                        <h2 className="font-semibold">گزارش تحویل رویدادها</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            آخرین ۱۰۰ تلاش یا نتیجه تحویل
                        </p>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[820px] text-right text-sm">
                            <thead className="bg-muted/50">
                                <tr>
                                    {[
                                        'Endpoint',
                                        'رویداد',
                                        'وضعیت',
                                        'تلاش',
                                        'HTTP',
                                        'خطا',
                                        'زمان',
                                        'عملیات',
                                    ].map((h) => (
                                        <th key={h} className="px-3 py-3">
                                            {h}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {deliveries.map((delivery) => (
                                    <tr key={delivery.id}>
                                        <td className="px-3 py-3">
                                            {delivery.endpoint_name ??
                                                'Endpoint حذف‌شده'}
                                        </td>
                                        <td className="px-3 py-3">
                                            {eventLabels[delivery.event_key] ??
                                                delivery.event_key}
                                        </td>
                                        <td className="px-3 py-3">
                                            {statusLabels[delivery.status] ??
                                                delivery.status}
                                        </td>
                                        <td className="px-3 py-3">
                                            {delivery.attempts} /{' '}
                                            {delivery.manual_retry_count} دستی
                                        </td>
                                        <td className="px-3 py-3">
                                            {delivery.response_status ?? '—'}
                                        </td>
                                        <td className="max-w-56 px-3 py-3 text-xs">
                                            {delivery.last_error ?? '—'}
                                        </td>
                                        <td className="px-3 py-3">
                                            {delivery.delivered_at ??
                                                delivery.next_attempt_at ??
                                                delivery.created_at}
                                        </td>
                                        <td className="px-3 py-3">
                                            {delivery.status === 'failed' &&
                                            delivery.manual_retry_count < 3 ? (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(
                                                            '/workspaces/' +
                                                                workspace.id +
                                                                '/webhooks/deliveries/' +
                                                                delivery.id +
                                                                '/retry',
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    ارسال مجدد
                                                </Button>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {!deliveries.length ? (
                                    <tr>
                                        <td
                                            colSpan={8}
                                            className="p-8 text-center text-muted-foreground"
                                        >
                                            هنوز رویدادی ارسال نشده است.
                                        </td>
                                    </tr>
                                ) : null}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </>
    );
}
