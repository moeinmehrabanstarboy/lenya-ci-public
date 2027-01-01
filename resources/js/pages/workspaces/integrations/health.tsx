import { Head, Link } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import {
    Activity,
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    Clock3,
    Mail,
    MessageSquare,
    RefreshCw,
    Webhook,
} from 'lucide-react';

type StatusCount = { status: string; count: number };
type QueueHealth = Record<string, number>;
type ChannelHealth = {
    provider: string;
    state:
        | 'connected'
        | 'degraded'
        | 'disconnected'
        | 'not_configured'
        | 'unknown';
    checked_at: string | null;
    reason_code: string | null;
    capabilities: string[];
};
type Props = {
    workspace: { id: number; name: string };
    webhooks: {
        allowed_hosts_configured: boolean;
        allowed_hosts_count: number;
        endpoint_count: number;
        active_endpoints: number;
        inactive_endpoints: number;
        last_success_at: string | null;
        deliveries_30d: number;
        by_status: StatusCount[];
        queue: QueueHealth;
        delivery_verified: boolean;
    };
    sms: {
        environment_enabled: boolean;
        provider: string;
        environment_configured: boolean;
        configuration_issue: string | null;
        workspace_enabled: boolean;
        transactional_enabled: boolean;
        marketing_enabled: boolean;
        sender_configured: boolean;
        daily_message_limit: number;
        messages_30d: number;
        by_status: StatusCount[];
        queue: QueueHealth;
        idempotency_supported: boolean;
        delivery_verified: boolean;
    };
    email: {
        mailer: string;
        transport: string;
        configuration_present: boolean;
        from_address_configured: boolean;
        development_transport: boolean;
        child_transports: string[];
        development_fallbacks: string[];
        incomplete_transports: string[];
        delivery_verified: boolean;
        status: string;
    };
    reservation_channels: ChannelHealth[];
    commerce_channels: ChannelHealth[];
    reservation_operations: {
        by_status: StatusCount[];
        queued_due: number;
        retrying_due: number;
        stale_processing: number;
        failed_24h: number;
    };
    commerce_operations: {
        by_status: StatusCount[];
        queued_due: number;
        retrying_due: number;
        stale_processing: number;
        failed_24h: number;
    };
    data_exchange: {
        imports: {
            by_status: StatusCount[];
            stale_processing: number;
        };
        exports: {
            by_status: StatusCount[];
            stale_queued: number;
            stale_processing: number;
        };
    };
    recovery: {
        command: string;
        scheduler_declared: boolean;
        declared_cadence: string;
        data_exchange_command: string;
        data_exchange_scheduler_declared: boolean;
        data_exchange_declared_cadence: string;
        commerce_command: string;
        commerce_scheduler_declared: boolean;
        reservation_command: string;
        reservation_scheduler_declared: boolean;
        reservation_declared_cadence: string;
        commerce_declared_cadence: string;
        runtime_verified: boolean;
        note: string;
    };
};

const statusLabels: Record<string, string> = {
    uploaded: 'بارگذاری‌شده',
    validating: 'در حال اعتبارسنجی',
    validated: 'اعتبارسنجی‌شده',
    queued: 'در صف',
    processing: 'در حال پردازش',
    pruning: 'در حال پاک‌سازی',
    completed: 'تکمیل‌شده',
    completed_errors: 'تکمیل با خطا',
    rejected: 'ردشده',
    expired: 'منقضی‌شده',
    sending: 'در حال ارسال',
    retrying: 'در انتظار تلاش مجدد',
    delivered: 'تحویل‌شده',
    sent: 'پذیرفته‌شده توسط Provider',
    failed: 'ناموفق',
    unknown: 'نتیجه ارسال نامشخص؛ نیازمند بررسی Provider',
    other: 'سایر',
    succeeded: 'موفق',
    unsupported: 'پشتیبانی‌نشده',
};

const smsIssueLabels: Record<string, string> = {
    provider_disabled: 'ارسال پیامک در Environment غیرفعال است.',
    api_key_missing: 'کلید API پیامک در Environment تنظیم نشده است.',
    https_host_not_allowlisted:
        'نشانی Provider باید HTTPS باشد و میزبان دقیق آن در SMS_ALLOWED_HOSTS قرار گیرد.',
    provider_adapter_not_registered:
        'Adapter مربوط به Provider انتخاب‌شده ثبت نشده است.',
};

function Status({
    ok,
    good = 'پیکربندی موجود',
    bad = 'نیازمند بررسی',
}: {
    ok: boolean;
    good?: string;
    bad?: string;
}) {
    return (
        <span
            className={
                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ' +
                (ok
                    ? 'border-emerald-500/30 bg-emerald-500/5 text-emerald-700 dark:text-emerald-300'
                    : 'border-amber-500/30 bg-amber-500/5 text-amber-800 dark:text-amber-300')
            }
        >
            {ok ? (
                <CheckCircle2 className="size-3.5" />
            ) : (
                <AlertTriangle className="size-3.5" />
            )}
            {ok ? good : bad}
        </span>
    );
}

function Metric({
    label,
    value,
    note,
}: {
    label: string;
    value: string | number;
    note?: string;
}) {
    return (
        <div className="min-w-0 rounded-lg border bg-background p-3">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 text-xl font-semibold tabular-nums">{value}</p>
            {note ? (
                <p className="mt-1 text-xs text-muted-foreground">{note}</p>
            ) : null}
        </div>
    );
}

function StatusRows({ rows }: { rows: StatusCount[] }) {
    return (
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
            {rows.map((row) => (
                <Metric
                    key={row.status}
                    label={statusLabels[row.status] ?? row.status}
                    value={row.count.toLocaleString('fa-IR')}
                />
            ))}
        </div>
    );
}

const channelStateLabels: Record<ChannelHealth['state'], string> = {
    connected: 'اتصال تأییدشده',
    degraded: 'اتصال با اختلال',
    disconnected: 'قطع‌شده',
    not_configured: 'پیکربندی‌نشده',
    unknown: 'وضعیت نامشخص',
};

function ChannelRows({
    title,
    rows,
}: {
    title: string;
    rows: ChannelHealth[];
}) {
    return (
        <section className="space-y-3 rounded-xl border p-4">
            <div className="flex items-center justify-between gap-2">
                <h2 className="font-semibold">{title}</h2>
                <span className="text-xs text-muted-foreground">
                    {rows.length.toLocaleString('fa-IR')} ارائه‌دهنده
                </span>
            </div>
            {rows.length === 0 ? (
                <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
                    هیچ ارائه‌دهنده‌ای پیکربندی نشده است. وضعیت اتصال خارجی فعال
                    گزارش نمی‌شود.
                </p>
            ) : (
                <div className="grid gap-3 md:grid-cols-2">
                    {rows.map((channel) => (
                        <article
                            key={channel.provider}
                            className="space-y-2 rounded-lg border p-3"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="font-medium">
                                    {channel.provider}
                                </span>
                                <Status
                                    ok={channel.state === 'connected'}
                                    good={channelStateLabels[channel.state]}
                                    bad={channelStateLabels[channel.state]}
                                />
                            </div>
                            <p className="text-xs text-muted-foreground">
                                قابلیت‌ها:{' '}
                                {channel.capabilities.length > 0
                                    ? channel.capabilities.join('، ')
                                    : 'اعلام نشده'}
                            </p>
                            {channel.checked_at ? (
                                <p className="text-xs text-muted-foreground">
                                    آخرین بررسی: {channel.checked_at}
                                </p>
                            ) : null}
                            {channel.reason_code ? (
                                <p className="text-xs text-muted-foreground">
                                    کد وضعیت: {channel.reason_code}
                                </p>
                            ) : null}
                        </article>
                    ))}
                </div>
            )}
        </section>
    );
}

function QueueWarnings({
    title,
    queue,
    keys,
}: {
    title: string;
    queue: QueueHealth;
    keys: { key: string; label: string }[];
}) {
    const items = keys.map((item) => ({
        ...item,
        count: Number(queue[item.key] ?? 0),
    }));
    return (
        <div className="space-y-2">
            <h3 className="text-sm font-medium">{title}</h3>
            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                {items.map((item) => (
                    <Metric
                        key={item.key}
                        label={item.label}
                        value={item.count.toLocaleString('fa-IR')}
                        note={
                            item.count > 0
                                ? 'نیازمند پایش Worker یا صف'
                                : 'مورد معطل‌شده‌ای شناسایی نشد'
                        }
                    />
                ))}
            </div>
        </div>
    );
}

function dateLabel(value: string | null): string {
    if (!value) return 'هنوز تحویل موفقی ثبت نشده است.';
    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime())
        ? value
        : parsed.toLocaleString('fa-IR');
}

export default function IntegrationHealth({
    workspace,
    webhooks,
    sms,
    email,
    data_exchange,
    reservation_channels,
    commerce_channels,
    reservation_operations,
    commerce_operations,
    recovery,
}: Props) {
    const webhookWarnings =
        Number(webhooks.queue.retry_due ?? 0) +
        Number(webhooks.queue.stale_queued ?? 0) +
        Number(webhooks.queue.stale_sending ?? 0);
    const smsWarnings =
        Number(sms.queue.stale_queued ?? 0) +
        Number(sms.queue.stale_sending ?? 0) +
        Number(sms.queue.stale_retrying ?? 0) +
        Number(sms.queue.unknown_outcome ?? 0);

    return (
        <>
            <Head title={'سلامت یکپارچگی‌ها ـ ' + workspace.name} />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <PageContextHeader
                    title={<>سلامت یکپارچگی‌ها</>}
                    description={
                        <>
                            وضعیت پیکربندی و سلامت صف‌های Webhook، پیامک، ایمیل و
                            تبادل فایل/داده. این گزارش هیچ کلید، Secret، نام
                            فایل یا محتوای ردیف‌ها را نمایش نمی‌دهد.
                        </>
                    }
                    eyebrow={<>{workspace.name}</>}
                    actions={
                        <>
                            <div className="flex flex-wrap gap-2">
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/integrations/credentials'
                                    }
                                    className="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm hover:bg-muted"
                                >
                                    مدیریت کلیدهای اتصال
                                    <ArrowLeft className="size-4" />
                                </Link>
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/integrations/commerce-settlements'
                                    }
                                    className="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm hover:bg-muted"
                                >
                                    سوابق تسویه کانال فروش
                                    <ArrowLeft className="size-4" />
                                </Link>
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/webhooks'
                                    }
                                    className="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm hover:bg-muted"
                                >
                                    مدیریت Webhookها
                                    <ArrowLeft className="size-4" />
                                </Link>
                            </div>
                        </>
                    }
                ></PageContextHeader>

                <section className="grid gap-3 md:grid-cols-3">
                    <article className="rounded-xl border p-4">
                        <div className="flex items-center gap-2 font-semibold">
                            <Webhook className="size-5" />
                            Webhook
                        </div>
                        <div className="mt-3 space-y-2">
                            <Status
                                ok={webhooks.allowed_hosts_configured}
                                good="میزبان‌های مجاز تنظیم شده‌اند"
                                bad="فهرست میزبان‌های مجاز خالی است"
                            />
                            <p className="text-xs text-muted-foreground">
                                {webhooks.allowed_hosts_count.toLocaleString(
                                    'fa-IR',
                                )}{' '}
                                میزبان مجاز در Environment
                            </p>
                            <p className="text-sm">
                                {webhooks.active_endpoints.toLocaleString(
                                    'fa-IR',
                                )}{' '}
                                از{' '}
                                {webhooks.endpoint_count.toLocaleString(
                                    'fa-IR',
                                )}{' '}
                                Endpoint فعال است.
                            </p>
                            <p className="text-xs text-muted-foreground">
                                آخرین تحویل موفق:{' '}
                                {dateLabel(webhooks.last_success_at)}
                            </p>
                            <Status
                                ok={webhooks.delivery_verified}
                                good="حداقل یک تحویل موفق ثبت شده"
                                bad="هنوز تحویل موفقی ثبت نشده"
                            />
                        </div>
                    </article>

                    <article className="rounded-xl border p-4">
                        <div className="flex items-center gap-2 font-semibold">
                            <MessageSquare className="size-5" />
                            پیامک
                        </div>
                        <div className="mt-3 space-y-2">
                            <Status
                                ok={sms.environment_configured}
                                good="پیکربندی Environment کامل است"
                                bad="پیکربندی Provider کامل نیست"
                            />
                            <p className="text-xs text-muted-foreground">
                                Provider: {sms.provider} · محیط:{' '}
                                {sms.environment_enabled ? 'فعال' : 'غیرفعال'}
                            </p>
                            <p className="text-sm">
                                Workspace:{' '}
                                {sms.workspace_enabled ? 'فعال' : 'غیرفعال'} ·
                                تراکنشی:{' '}
                                {sms.transactional_enabled ? 'فعال' : 'غیرفعال'}{' '}
                                · بازاریابی:{' '}
                                {sms.marketing_enabled ? 'فعال' : 'غیرفعال'}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                شناسه ارسال‌کننده:{' '}
                                {sms.sender_configured
                                    ? 'تنظیم شده'
                                    : 'تنظیم نشده'}{' '}
                                · سقف روزانه:{' '}
                                {sms.daily_message_limit.toLocaleString(
                                    'fa-IR',
                                )}{' '}
                                پیام
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {smsIssueLabels[
                                    sms.configuration_issue ?? ''
                                ] ??
                                    (sms.environment_configured
                                        ? 'اطلاعات پیکربندی وجود دارد؛ اتصال واقعی آزمایش نشده است.'
                                        : 'تنظیمات Provider را بررسی کنید.')}
                            </p>
                            <Status
                                ok={sms.idempotency_supported}
                                good="پشتیبانی Idempotency توسط تنظیمات اعلام شده"
                                bad="پشتیبانی Provider تأیید نشده؛ نتیجه مبهم خودکار ارسال مجدد نمی‌شود"
                            />
                            <p className="text-xs text-muted-foreground">
                                این گزینه صرفاً اعلام پیکربندی مالک است و جایگزین
                                تأیید قرارداد واقعی Provider یا آزمون Sandbox
                                نیست.
                            </p>
                            <Status
                                ok={sms.delivery_verified}
                                good="اتصال واقعی تأیید شده"
                                bad="اتصال واقعی به Provider آزمایش نشده"
                            />
                        </div>
                    </article>

                    <article className="rounded-xl border p-4">
                        <div className="flex items-center gap-2 font-semibold">
                            <Mail className="size-5" />
                            ایمیل
                        </div>
                        <div className="mt-3 space-y-2">
                            <p className="text-sm">
                                Mailer: {email.mailer} · Transport:{' '}
                                {email.transport}
                            </p>
                            <Status
                                ok={email.configuration_present}
                                good="تنظیمات Environment موجود است"
                                bad={
                                    email.development_transport
                                        ? 'Transport توسعه‌ای؛ ارسال واقعی انجام نمی‌شود'
                                        : 'تنظیمات ناقص است'
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                آدرس فرستنده:{' '}
                                {email.from_address_configured
                                    ? 'تنظیم شده'
                                    : 'تنظیم نشده'}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                مسیرهای ارسال:{' '}
                                {email.child_transports.length > 0
                                    ? email.child_transports.join('، ')
                                    : email.transport}
                            </p>
                            {email.development_fallbacks.length > 0 ? (
                                <p className="text-xs text-amber-700 dark:text-amber-300">
                                    مسیرهای توسعه‌ای Failover:{' '}
                                    {email.development_fallbacks.join('، ')}
                                </p>
                            ) : null}
                            {email.incomplete_transports.length > 0 ? (
                                <p className="text-xs text-amber-700 dark:text-amber-300">
                                    مسیرهای ناقص:{' '}
                                    {email.incomplete_transports.join('، ')}
                                </p>
                            ) : null}
                            {email.status === 'partially_configured' ? (
                                <p className="text-xs text-amber-700 dark:text-amber-300">
                                    بخشی از مسیرهای Failover پیکربندی نشده‌اند؛
                                    مسیرهای تنظیم‌شده به‌معنای تأیید تحویل واقعی
                                    نیستند.
                                </p>
                            ) : null}
                            <Status
                                ok={email.delivery_verified}
                                good="ارسال واقعی آزمایش شده"
                                bad="ارسال واقعی آزمایش نشده"
                            />
                        </div>
                    </article>
                </section>

                <section className="space-y-3 rounded-xl border p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2 font-semibold">
                            <Activity className="size-5" />
                            تحویل‌های اخیر Webhook
                        </div>
                        <span className="text-xs text-muted-foreground">
                            ۳۰ روز اخیر ·{' '}
                            {webhooks.deliveries_30d.toLocaleString('fa-IR')}{' '}
                            تحویل
                        </span>
                    </div>
                    <StatusRows rows={webhooks.by_status} />
                    <QueueWarnings
                        title="صف و بازیابی"
                        queue={webhooks.queue}
                        keys={[
                            { key: 'queued', label: 'در صف' },
                            { key: 'retrying', label: 'در انتظار تلاش مجدد' },
                            { key: 'retry_due', label: 'تلاش مجدد سررسیدشده' },
                            {
                                key: 'stale_queued',
                                label: 'صف قدیمی‌تر از ۱۵ دقیقه',
                            },
                            {
                                key: 'stale_sending',
                                label: 'ارسال متوقف‌شده بیش از ۱۵ دقیقه',
                            },
                        ]}
                    />
                    {webhookWarnings > 0 ? (
                        <p className="text-sm text-amber-700 dark:text-amber-300">
                            بخشی از تحویل‌ها نیازمند بررسی صف یا Worker است.
                        </p>
                    ) : null}
                </section>

                <section className="space-y-3 rounded-xl border p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2 font-semibold">
                            <MessageSquare className="size-5" />
                            وضعیت ارسال پیامک
                        </div>
                        <span className="text-xs text-muted-foreground">
                            ۳۰ روز اخیر ·{' '}
                            {sms.messages_30d.toLocaleString('fa-IR')} پیام
                        </span>
                    </div>
                    <StatusRows rows={sms.by_status} />
                    <QueueWarnings
                        title="صف و بازیابی"
                        queue={sms.queue}
                        keys={[
                            { key: 'queued', label: 'در صف' },
                            { key: 'sending', label: 'در حال ارسال' },
                            { key: 'retrying', label: 'در تلاش مجدد' },
                            {
                                key: 'stale_queued',
                                label: 'صف قدیمی‌تر از ۱۵ دقیقه',
                            },
                            {
                                key: 'stale_sending',
                                label: 'ارسال متوقف‌شده بیش از ۱۵ دقیقه',
                            },
                            {
                                key: 'stale_retrying',
                                label: 'تلاش مجدد قدیمی‌تر از ۸۰ دقیقه',
                            },
                            {
                                key: 'unknown_outcome',
                                label: 'نتیجه نامشخص؛ نیازمند بررسی Provider',
                            },
                        ]}
                    />
                    {smsWarnings > 0 ? (
                        <p className="text-sm text-amber-700 dark:text-amber-300">
                            پیام‌های معطل‌شده یا دارای نتیجه نامشخص مشاهده شده‌اند؛
                            پیش از تلاش مجدد، وضعیت آن‌ها را در Provider بررسی
                            کنید.
                        </p>
                    ) : null}
                </section>

                <section className="space-y-4 rounded-xl border p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 className="font-semibold">تبادل داده و فایل</h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                فقط تعداد وضعیت‌ها و پردازش‌های متوقف‌شده نمایش
                                داده می‌شود؛ اطلاعات فایل و ردیف‌ها در این داشبورد
                                خوانده نمی‌شود.
                            </p>
                        </div>
                        <span className="text-xs text-muted-foreground">
                            Tenant و Workspace جاری
                        </span>
                    </div>
                    <div className="grid gap-4 lg:grid-cols-2">
                        <article className="space-y-3 rounded-lg border p-3">
                            <h3 className="font-medium">ورودی‌ها (Import)</h3>
                            <StatusRows
                                rows={data_exchange.imports.by_status}
                            />
                            <Metric
                                label="پردازش متوقف‌شده بیش از ۱ ساعت"
                                value={data_exchange.imports.stale_processing.toLocaleString(
                                    'fa-IR',
                                )}
                                note={
                                    data_exchange.imports.stale_processing > 0
                                        ? 'نیازمند بررسی Queue Worker یا فرمان بازیابی'
                                        : 'پردازش متوقف‌شده‌ای شناسایی نشد'
                                }
                            />
                        </article>
                        <article className="space-y-3 rounded-lg border p-3">
                            <h3 className="font-medium">خروجی‌ها (Export)</h3>
                            <StatusRows
                                rows={data_exchange.exports.by_status}
                            />
                            <div className="grid gap-2 sm:grid-cols-2">
                                <Metric
                                    label="صف قدیمی‌تر از ۱ ساعت"
                                    value={data_exchange.exports.stale_queued.toLocaleString(
                                        'fa-IR',
                                    )}
                                    note={
                                        data_exchange.exports.stale_queued > 0
                                            ? 'نیازمند بررسی Queue Worker'
                                            : 'مورد معطل‌شده‌ای شناسایی نشد'
                                    }
                                />
                                <Metric
                                    label="پردازش متوقف‌شده بیش از ۱ ساعت"
                                    value={data_exchange.exports.stale_processing.toLocaleString(
                                        'fa-IR',
                                    )}
                                    note={
                                        data_exchange.exports.stale_processing >
                                        0
                                            ? 'نیازمند بررسی Queue Worker'
                                            : 'پردازش متوقف‌شده‌ای شناسایی نشد'
                                    }
                                />
                            </div>
                        </article>
                    </div>
                </section>

                <div className="grid gap-4 xl:grid-cols-2">
                    <ChannelRows
                        title="کانال‌های رزرو و هتل (OTA)"
                        rows={reservation_channels}
                    />
                    <ChannelRows
                        title="کانال‌های فروش و Marketplace"
                        rows={commerce_channels}
                    />
                </div>

                <section className="space-y-3 rounded-xl border p-4">
                    <div>
                        <h2 className="font-semibold">
                            عملیات کانال‌های رزرو و هتل
                        </h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            آمار صف عملیات رزرو در محدوده Workspace؛ بدون نمایش
                            Payload، اطلاعات مهمان یا شناسه‌های خصوصی Provider.
                        </p>
                    </div>
                    <StatusRows rows={reservation_operations.by_status} />
                    <QueueWarnings
                        title="صف و بازیابی عملیات رزرو"
                        queue={{
                            queued_due: reservation_operations.queued_due,
                            retrying_due: reservation_operations.retrying_due,
                            stale_processing:
                                reservation_operations.stale_processing,
                            failed_24h: reservation_operations.failed_24h,
                        }}
                        keys={[
                            { key: 'queued_due', label: 'عملیات آماده ارسال' },
                            {
                                key: 'retrying_due',
                                label: 'تلاش مجدد سررسیدشده',
                            },
                            {
                                key: 'stale_processing',
                                label: 'پردازش متوقف‌شده بیش از ۱۵ دقیقه',
                            },
                            {
                                key: 'failed_24h',
                                label: 'شکست قطعی در ۲۴ ساعت اخیر',
                            },
                        ]}
                    />
                    <p className="text-xs text-muted-foreground">
                        صف پایدار و بازیابی داخلی فعال است؛ تا زمانی که Adapter،
                        اعتبارنامه و آزمون Sandbox یک Provider واقعی تکمیل
                        نشوند، اتصال زنده فرض نمی‌شود.
                    </p>
                </section>

                <section className="space-y-3 rounded-xl border p-4">
                    <div>
                        <h2 className="font-semibold">عملیات کانال‌های فروش</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            آمار صف و تلاش‌های ثبت‌شده در Workspace؛ بدون نمایش
                            Payload، اطلاعات سفارش یا شناسه‌های خصوصی Provider.
                        </p>
                    </div>
                    <StatusRows rows={commerce_operations.by_status} />
                    <QueueWarnings
                        title="صف و بازیابی عملیات"
                        queue={{
                            queued_due: commerce_operations.queued_due,
                            retrying_due: commerce_operations.retrying_due,
                            stale_processing:
                                commerce_operations.stale_processing,
                            failed_24h: commerce_operations.failed_24h,
                        }}
                        keys={[
                            { key: 'queued_due', label: 'عملیات آماده ارسال' },
                            {
                                key: 'retrying_due',
                                label: 'تلاش مجدد سررسیدشده',
                            },
                            {
                                key: 'stale_processing',
                                label: 'پردازش متوقف‌شده بیش از ۱۵ دقیقه',
                            },
                            {
                                key: 'failed_24h',
                                label: 'شکست قطعی در ۲۴ ساعت اخیر',
                            },
                        ]}
                    />
                    <p className="text-xs text-muted-foreground">
                        ثبت عملیات و Worker داخلی آماده است؛ تا زمانی که Adapter
                        و اعتبارنامهٔ معتبر Provider پیکربندی و آزمایش نشوند، هیچ
                        اتصال زنده‌ای فرض نمی‌شود.
                    </p>
                </section>

                <section className="rounded-xl border p-4">
                    <div className="flex items-center gap-2 font-semibold">
                        <RefreshCw className="size-5" />
                        بازیابی خودکار تحویل‌ها
                    </div>
                    <div className="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-6">
                        <Metric
                            label="فرمان بازیابی"
                            value={recovery.command}
                            note="برای SMS، Webhook و Import"
                        />
                        <Metric
                            label="بازه تعریف‌شده"
                            value="هر ۱۵ دقیقه"
                            note={
                                recovery.scheduler_declared
                                    ? 'بازیابی SMS، Webhook و Import در Scheduler ثبت شده است.'
                                    : 'زمان‌بندی بازیابی Integration ثبت نشده است.'
                            }
                        />
                        <Metric
                            label="فرمان بازیابی Export"
                            value={recovery.data_exchange_command}
                            note={
                                recovery.data_exchange_scheduler_declared
                                    ? 'بازه طبق Scheduler: ' +
                                      (recovery.data_exchange_declared_cadence ===
                                      'everyFifteenMinutes'
                                          ? 'هر ۱۵ دقیقه'
                                          : recovery.data_exchange_declared_cadence) +
                                      '؛ اجرای زنده تأیید نشده است.'
                                    : 'زمان‌بندی بازیابی خروجی‌ها ثبت نشده است.'
                            }
                        />
                        <Metric
                            label="فرمان بازیابی کانال رزرو"
                            value={recovery.reservation_command}
                            note={
                                recovery.reservation_scheduler_declared
                                    ? 'بازیابی صف هر ۵ دقیقه زمان‌بندی شده است.'
                                    : 'زمان‌بندی بازیابی کانال رزرو ثبت نشده است.'
                            }
                        />
                        <Metric
                            label="فرمان بازیابی کانال فروش"
                            value={recovery.commerce_command}
                            note={
                                recovery.commerce_scheduler_declared
                                    ? 'بازیابی صف هر ۵ دقیقه زمان‌بندی شده است.'
                                    : 'زمان‌بندی بازیابی کانال فروش ثبت نشده است.'
                            }
                        />
                        <Metric
                            label="وضعیت اجرای زنده"
                            value="قابل تأیید نیست"
                            note="فعال‌بودن Scheduler و Queue Worker باید در محیط اجرا بررسی شود."
                        />
                    </div>
                    <p className="mt-3 flex items-start gap-2 text-xs text-muted-foreground">
                        <Clock3 className="mt-0.5 size-4 shrink-0" />
                        {recovery.note}
                    </p>
                    <p className="mt-2 text-xs text-muted-foreground">
                        گزارش صف بر اساس رکوردهای ذخیره‌شده محاسبه می‌شود؛ دسترسی
                        به وضعیت پردازشگر Queue یا اتصال واقعی Provider از این
                        صفحه وجود ندارد.
                    </p>
                </section>
            </main>
        </>
    );
}
