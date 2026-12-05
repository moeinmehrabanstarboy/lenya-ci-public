import { Head, Link, usePage } from '@inertiajs/react';

type Event = {
    id: number;
    eventKey: string;
    fromStatus: string | null;
    toStatus: string;
    responseCode: string | null;
    actorUserId: number | null;
    occurredAt: string;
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
};

type Props = {
    workspace: { id: number; name: string };
    submission: Submission;
    events: Event[];
};

const labels: Record<string, string> = {
    awaiting_provider: 'در انتظار اتصال Provider',
    queued: 'در صف ارسال',
    submitted: 'ارسال‌شده',
    accepted: 'پذیرفته‌شده',
    rejected_by_provider: 'ردشده توسط سامانه',
    failed: 'ناموفق',
};

export default function TaxInvoiceSubmissionHistoryPage() {
    const props = usePage().props as unknown as Props;
    const item = props.submission;

    return (
        <>
            <Head title={'پیگیری صورتحساب #' + item.id} />
            <main dir="rtl" className="mx-auto max-w-5xl space-y-6 p-4 md:p-8">
                <header className="space-y-2">
                    <Link
                        href={'/workspaces/' + props.workspace.id + '/tax-invoices'}
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        بازگشت به صورتحساب‌های مالیاتی
                    </Link>
                    <h1 className="text-2xl font-bold md:text-3xl">تاریخچه صورتحساب #{item.id}</h1>
                    <p className="text-sm text-muted-foreground">{props.workspace.name}</p>
                </header>

                <section className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2">
                    <div><p className="text-xs text-muted-foreground">شناسه یکتای صورتحساب</p><p className="break-all font-mono text-sm">{item.invoiceUid}</p></div>
                    <div><p className="text-xs text-muted-foreground">وضعیت فعلی</p><p className="font-semibold">{labels[item.status] ?? item.status}</p></div>
                    <div><p className="text-xs text-muted-foreground">سند مبدأ</p><p>{item.sourceType} #{item.sourceId}</p></div>
                    <div><p className="text-xs text-muted-foreground">Provider</p><p>{item.providerKey}</p></div>
                    <div><p className="text-xs text-muted-foreground">کد پیگیری</p><p>{item.providerTrackingId ?? 'هنوز تخصیص نیافته'}</p></div>
                    <div><p className="text-xs text-muted-foreground">تعداد تلاش</p><p className="tabular-nums">{item.attempts}</p></div>
                    <div className="sm:col-span-2"><p className="text-xs text-muted-foreground">هش رمزنگاری‌شده Snapshot</p><p className="break-all font-mono text-xs">{item.payloadHash}</p></div>
                    {item.lastErrorCode ? <div><p className="text-xs text-muted-foreground">کد خطای آخر</p><p>{item.lastErrorCode}</p></div> : null}
                </section>

                <section className="rounded-xl border p-4 text-sm leading-7">
                    <h2 className="font-semibold">محدودیت فعلی اتصال</h2>
                    <p className="text-muted-foreground">
                        جزئیات Snapshot و محتوای صورتحساب در این صفحه نمایش داده نمی‌شود.
                        Provider این رکورد هنوز پیکربندی نشده؛ بنابراین این وضعیت به معنی ارسال یا تأیید
                        در سامانه مودیان نیست.
                    </p>
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">رویدادهای تغییر وضعیت</h2>
                    {props.events.length === 0 ? (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">رویدادی ثبت نشده است.</p>
                    ) : (
                        <ol className="space-y-3">
                            {props.events.map((event) => (
                                <li key={event.id} className="rounded-xl border p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p className="font-semibold">{event.eventKey}</p>
                                        <time className="text-xs tabular-nums text-muted-foreground">{event.occurredAt}</time>
                                    </div>
                                    <p className="mt-2 text-sm">
                                        {event.fromStatus ?? 'شروع'} <span aria-hidden="true">←</span> {labels[event.toStatus] ?? event.toStatus}
                                    </p>
                                    {event.responseCode ? <p className="mt-1 text-xs text-muted-foreground">کد پاسخ: {event.responseCode}</p> : null}
                                    {event.actorUserId ? <p className="mt-1 text-xs text-muted-foreground">کاربر: #{event.actorUserId}</p> : null}
                                </li>
                            ))}
                        </ol>
                    )}
                </section>
            </main>
        </>
    );
}