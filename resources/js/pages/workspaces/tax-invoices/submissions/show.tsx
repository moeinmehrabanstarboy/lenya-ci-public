import { Head, Link, usePage } from '@inertiajs/react';

type Event = {
    id: number;
    eventKey: string;
    fromStatus: string | null;
    toStatus: string;
    responseCode: string | null;
    responseSummary: string | null;
    actorName: string | null;
    occurredAt: string;
};

type InternalDocument = {
    id: number;
    revision: number;
    uid: string;
    schemaVersion: string;
    officialSchemaVersion: string | null;
    taxpayerLegalName: string;
    fiscalMemoryLabel: string | null;
    fiscalMemoryIdentifierMasked: string | null;
};

type Submission = {
    id: number;
    branchId: number | null;
    sourceType: string;
    sourceId: number;
    invoiceUid: string;
    payloadHash: string;
    status: string;
    providerKey: string;
    providerTrackingId: string | null;
    attempts: number;
    lastErrorCode: string | null;
    createdAt: string;
    submittedAt: string | null;
    confirmedAt: string | null;
    cancelledAt: string | null;
    cancelledBy: number | null;
    cancelReason: string | null;
    internalDocument: InternalDocument | null;
};

type Props = {
    workspace: { id: number; name: string; timezone: string };
    submission: Submission;
    events: Event[];
    canDownloadSnapshot: boolean;
};

const labels: Record<string, string> = {
    awaiting_provider: 'در انتظار اتصال Provider',
    queued: 'در صف ارسال',
    submitted: 'ارسال‌شده',
    accepted: 'پذیرفته‌شده',
    rejected_by_provider: 'ردشده توسط سامانه',
    failed: 'ناموفق',
    cancelled: 'لغوشده پیش از ارسال خارجی',
};

const eventLabels: Record<string, string> = {
    snapshot_queued: 'Snapshot داخلی ثبت شد',
    internal_snapshot_downloaded: 'Snapshot داخلی برای بایگانی دریافت شد',
    submission_cancelled: 'فرایند پیش از ارسال خارجی لغو شد',
};

const sourceLabels: Record<string, string> = {
    sale_order: 'سفارش فروش',
};

const providerLabels: Record<string, string> = {
    unconfigured: 'پیکربندی نشده',
};

function formatWorkspaceDateTime(
    value: string | null,
    timezone: string,
): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timezone,
    }).format(date);
}

export default function TaxInvoiceSubmissionHistoryPage() {
    const props = usePage().props as unknown as Props;
    const item = props.submission;

    return (
        <>
            <Head title={'پیگیری صورتحساب #' + item.id} />
            <main dir="rtl" className="mx-auto max-w-5xl space-y-6 p-4 md:p-8">
                <header className="space-y-2">
                    <Link
                        href={
                            '/workspaces/' +
                            props.workspace.id +
                            '/tax-invoices'
                        }
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        بازگشت به صورتحساب‌های مالیاتی
                    </Link>
                    <h1 className="text-2xl font-bold md:text-3xl">
                        تاریخچه صورتحساب #{item.id}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {props.workspace.name}
                    </p>
                    {props.canDownloadSnapshot ? (
                        <a
                            href={
                                '/workspaces/' +
                                props.workspace.id +
                                '/tax-invoices/submissions/' +
                                item.id +
                                '/internal-snapshot'
                            }
                            className="inline-flex rounded-md border px-3 py-2 text-sm hover:bg-muted"
                        >
                            دریافت Snapshot داخلی JSON
                        </a>
                    ) : null}
                </header>

                <section className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2">
                    <div>
                        <p className="text-xs text-muted-foreground">
                            شناسه یکتای صورتحساب
                        </p>
                        <p className="font-mono text-sm break-all">
                            {item.invoiceUid}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            وضعیت فعلی
                        </p>
                        <p className="font-semibold">
                            {labels[item.status] ?? item.status}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            سند مبدأ
                        </p>
                        <p>
                            {sourceLabels[item.sourceType] ?? item.sourceType} #
                            {item.sourceId}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Provider
                        </p>
                        <p>
                            {providerLabels[item.providerKey] ??
                                item.providerKey}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            کد پیگیری
                        </p>
                        <p>{item.providerTrackingId ?? 'هنوز تخصیص نیافته'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            تعداد تلاش
                        </p>
                        <p className="tabular-nums">{item.attempts}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            زمان ثبت Snapshot
                        </p>
                        <time
                            dateTime={item.createdAt}
                            className="text-sm tabular-nums"
                        >
                            {formatWorkspaceDateTime(
                                item.createdAt,
                                props.workspace.timezone,
                            )}
                        </time>
                    </div>
                    {item.submittedAt ? (
                        <div>
                            <p className="text-xs text-muted-foreground">
                                زمان ارسال بیرونی
                            </p>
                            <time
                                dateTime={item.submittedAt}
                                className="text-sm tabular-nums"
                            >
                                {formatWorkspaceDateTime(
                                    item.submittedAt,
                                    props.workspace.timezone,
                                )}
                            </time>
                        </div>
                    ) : null}
                    {item.confirmedAt ? (
                        <div>
                            <p className="text-xs text-muted-foreground">
                                زمان تأیید Provider
                            </p>
                            <time
                                dateTime={item.confirmedAt}
                                className="text-sm tabular-nums"
                            >
                                {formatWorkspaceDateTime(
                                    item.confirmedAt,
                                    props.workspace.timezone,
                                )}
                            </time>
                        </div>
                    ) : null}
                    <div className="sm:col-span-2">
                        <p className="text-xs text-muted-foreground">
                            هش رمزنگاری‌شده Snapshot
                        </p>
                        <p className="font-mono text-xs break-all">
                            {item.payloadHash}
                        </p>
                    </div>
                    {item.lastErrorCode ? (
                        <div>
                            <p className="text-xs text-muted-foreground">
                                کد خطای آخر
                            </p>
                            <p>{item.lastErrorCode}</p>
                        </div>
                    ) : null}
                </section>

                {item.internalDocument ? (
                    <section className="space-y-3 rounded-xl border p-4">
                        <div>
                            <h2 className="font-semibold">سند داخلی نسخه‌دار</h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                این شناسه و نسخه متعلق به ساختار داخلی لنیاست و شماره رسمی صورتحساب مالیاتی نیست.
                            </p>
                        </div>
                        <dl className="grid gap-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="text-xs text-muted-foreground">نسخه</dt>
                                <dd className="tabular-nums">{item.internalDocument.revision}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">شناسه داخلی سند</dt>
                                <dd className="break-all font-mono text-xs">{item.internalDocument.uid}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">نام حقوقی مؤدی</dt>
                                <dd>{item.internalDocument.taxpayerLegalName || '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">حافظه مالیاتی</dt>
                                <dd>
                                    {item.internalDocument.fiscalMemoryLabel || 'بدون عنوان'} ·{' '}
                                    {item.internalDocument.fiscalMemoryIdentifierMasked || 'شناسه محفوظ'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">نسخه ساختار داخلی</dt>
                                <dd className="font-mono text-xs">{item.internalDocument.schemaVersion}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">نسخه قالب رسمی</dt>
                                <dd>{item.internalDocument.officialSchemaVersion ?? 'تطبیق رسمی انجام نشده'}</dd>
                            </div>
                        </dl>
                    </section>
                ) : null}

                <section className="rounded-xl border p-4 text-sm leading-7">
                    <h2 className="font-semibold">محدودیت فعلی اتصال</h2>
                    <p className="text-muted-foreground">
                        جزئیات Snapshot در این صفحه نمایش داده نمی‌شود. کاربران
                        دارای دسترسی مدیریت مالیاتی می‌توانند نسخه داخلی
                        رمزگشایی‌شده را برای بایگانی دریافت کنند؛ فایل خروجی قالب
                        رسمی تأییدشده نیست. Provider این رکورد هنوز پیکربندی
                        نشده؛ بنابراین وضعیت فعلی به معنی ارسال یا تأیید در
                        سامانه مؤدیان نیست.
                    </p>
                    {item.cancelledAt ? (
                        <section className="rounded-xl border p-4 text-sm">
                            <h2 className="font-semibold">
                                لغو Snapshot داخلی
                            </h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                زمان لغو:{' '}
                                {formatWorkspaceDateTime(
                                    item.cancelledAt,
                                    props.workspace.timezone,
                                )}
                            </p>
                            {item.cancelledBy ? (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    ثبت‌کننده: #{item.cancelledBy}
                                </p>
                            ) : null}
                            {item.cancelReason ? (
                                <p className="mt-2 rounded-lg bg-muted/40 p-3 whitespace-pre-wrap">
                                    {item.cancelReason}
                                </p>
                            ) : null}
                        </section>
                    ) : null}
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        رویدادهای تغییر وضعیت
                    </h2>
                    {props.events.length === 0 ? (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                            رویدادی ثبت نشده است.
                        </p>
                    ) : (
                        <ol className="space-y-3">
                            {props.events.map((event) => (
                                <li
                                    key={event.id}
                                    className="rounded-xl border p-4"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p className="font-semibold">
                                            {eventLabels[event.eventKey] ??
                                                event.eventKey}
                                        </p>
                                        <time
                                            dateTime={event.occurredAt}
                                            className="text-xs text-muted-foreground tabular-nums"
                                        >
                                            {formatWorkspaceDateTime(
                                                event.occurredAt,
                                                props.workspace.timezone,
                                            )}
                                        </time>
                                    </div>
                                    <p className="mt-2 text-sm">
                                        {event.fromStatus
                                            ? (labels[event.fromStatus] ??
                                              event.fromStatus)
                                            : 'شروع'}{' '}
                                        <span aria-hidden="true">←</span>{' '}
                                        {labels[event.toStatus] ??
                                            event.toStatus}
                                    </p>
                                    {event.responseCode ? (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            کد پاسخ: {event.responseCode}
                                        </p>
                                    ) : null}
                                    {event.responseSummary ? (
                                        <p className="mt-1 text-xs leading-5 text-muted-foreground">
                                            {event.responseSummary}
                                        </p>
                                    ) : null}
                                    {event.actorName ? (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            ثبت‌کننده: {event.actorName}
                                        </p>
                                    ) : null}
                                </li>
                            ))}
                        </ol>
                    )}
                </section>
            </main>
        </>
    );
}
