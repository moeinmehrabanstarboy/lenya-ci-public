import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Event = {
    id: number;
    eventKey: string;
    fromStatus: string | null;
    toStatus: string;
    responseCode: string | null;
    responseSummary: string | null;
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
    cancelledAt: string | null;
    cancelledBy: number | null;
    cancelReason: string | null;
};

type FiscalAssignment = {
    id: number;
    memoryId: number;
    memoryLabel: string;
    credentialId: number;
    credentialVersion: number;
    certificateSerial: string | null;
    certificateFingerprint: string;
    createdAt: string;
};

type FiscalMemoryOption = { id: number; label: string };

type CredentialOption = {
    id: number;
    memoryId: number;
    version: number;
    certificateSerial: string | null;
};

type Props = {
    workspace: { id: number; name: string };
    submission: Submission;
    events: Event[];
    canDownloadSnapshot: boolean;
    canAssignFiscalMemory: boolean;
    fiscalAssignment: FiscalAssignment | null;
    fiscalMemoryOptions: FiscalMemoryOption[];
    credentialOptions: CredentialOption[];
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

export default function TaxInvoiceSubmissionHistoryPage() {
    const props = usePage().props as unknown as Props;
    const item = props.submission;
    const assignmentForm = useForm({
        tax_fiscal_memory_id: '',
        tax_credential_id: '',
    });
    const assignmentErrors = assignmentForm.errors as Record<
        string,
        string | undefined
    >;

    function assignFiscalMemory(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        assignmentForm.post(
            '/workspaces/' +
                props.workspace.id +
                '/tax-invoices/submissions/' +
                item.id +
                '/fiscal-assignment',
            { preserveScroll: true },
        );
    }

    function selectCredential(credentialId: string) {
        const credential = props.credentialOptions.find(
            (option) => String(option.id) === credentialId,
        );

        assignmentForm.setData({
            tax_fiscal_memory_id: credential ? String(credential.memoryId) : '',
            tax_credential_id: credentialId,
        });
    }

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
                            {item.sourceType} #{item.sourceId}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Provider
                        </p>
                        <p>{item.providerKey}</p>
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

                <section className="space-y-3 rounded-xl border p-4">
                    <div className="space-y-1">
                        <h2 className="font-semibold">
                            تخصیص حافظه مالیاتی و اعتبارنامه
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            اتصال داخلی، حافظه مالیاتی و نسخه گواهی استفاده‌شده
                            برای این Snapshot را ثبت می‌کند؛ این کار ارسال
                            صورتحساب به سامانه مؤدیان نیست.
                        </p>
                    </div>
                    {props.fiscalAssignment ? (
                        <dl className="grid gap-3 rounded-lg bg-muted/30 p-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    حافظه مالیاتی
                                </dt>
                                <dd className="font-medium">
                                    {props.fiscalAssignment.memoryLabel}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    نسخه اعتبارنامه
                                </dt>
                                <dd className="font-medium">
                                    {props.fiscalAssignment.credentialVersion}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    سریال گواهی عمومی
                                </dt>
                                <dd className="font-mono text-xs break-all">
                                    {props.fiscalAssignment.certificateSerial ??
                                        '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    زمان ثبت اتصال
                                </dt>
                                <dd>{props.fiscalAssignment.createdAt}</dd>
                            </div>
                            <div className="sm:col-span-2">
                                <dt className="text-xs text-muted-foreground">
                                    اثر انگشت گواهی
                                </dt>
                                <dd className="font-mono text-xs break-all">
                                    {
                                        props.fiscalAssignment
                                            .certificateFingerprint
                                    }
                                </dd>
                            </div>
                            <p className="text-xs text-muted-foreground sm:col-span-2">
                                اتصال ثبت‌شده تغییرپذیر نیست. برای تغییر گواهی یا
                                حافظه، Snapshot جدید باید طبق گردش داخلی جداگانه
                                ساخته شود.
                            </p>
                        </dl>
                    ) : props.canAssignFiscalMemory ? (
                        props.credentialOptions.length > 0 ? (
                            <form
                                onSubmit={assignFiscalMemory}
                                className="space-y-3"
                            >
                                <label className="block space-y-1">
                                    <span className="text-sm font-medium">
                                        اعتبارنامه فعال
                                    </span>
                                    <select
                                        required
                                        value={
                                            assignmentForm.data
                                                .tax_credential_id
                                        }
                                        onChange={(event) =>
                                            selectCredential(event.target.value)
                                        }
                                        className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                    >
                                        <option value="">
                                            انتخاب حافظه و اعتبارنامه
                                        </option>
                                        {props.credentialOptions.map(
                                            (credential) => {
                                                const memory =
                                                    props.fiscalMemoryOptions.find(
                                                        (option) =>
                                                            option.id ===
                                                            credential.memoryId,
                                                    );

                                                return (
                                                    <option
                                                        key={credential.id}
                                                        value={credential.id}
                                                    >
                                                        {(memory?.label ??
                                                            'حافظه مالیاتی') +
                                                            ' — نسخه ' +
                                                            credential.version +
                                                            (credential.certificateSerial
                                                                ? ' — گواهی ' +
                                                                  credential.certificateSerial
                                                                : '')}
                                                    </option>
                                                );
                                            },
                                        )}
                                    </select>
                                </label>
                                {assignmentForm.errors.tax_fiscal_memory_id ? (
                                    <p className="text-sm text-destructive">
                                        {
                                            assignmentForm.errors
                                                .tax_fiscal_memory_id
                                        }
                                    </p>
                                ) : null}
                                {assignmentForm.errors.tax_credential_id ? (
                                    <p className="text-sm text-destructive">
                                        {
                                            assignmentForm.errors
                                                .tax_credential_id
                                        }
                                    </p>
                                ) : null}
                                {assignmentErrors.submission ? (
                                    <p className="text-sm text-destructive">
                                        {assignmentErrors.submission}
                                    </p>
                                ) : null}
                                <button
                                    type="submit"
                                    disabled={
                                        assignmentForm.processing ||
                                        !assignmentForm.data.tax_credential_id
                                    }
                                    className="inline-flex h-10 items-center justify-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    {assignmentForm.processing
                                        ? 'در حال ثبت اتصال…'
                                        : 'ثبت اتصال داخلی'}
                                </button>
                            </form>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                برای این پروفایل، حافظه تأییدشده و اعتبارنامه
                                فعال و معتبر در دسترس نیست.
                            </p>
                        )
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            اتصال داخلی در دسترس نیست؛ ممکن است Snapshot در
                            وضعیت قابل تخصیص نباشد، سطح دسترسی کافی نباشد یا
                            ارائه‌دهنده امن کلید پیکربندی نشده باشد.
                        </p>
                    )}
                </section>

                <section className="rounded-xl border p-4 text-sm leading-7">
                    <h2 className="font-semibold">محدودیت فعلی اتصال</h2>
                    <p className="text-muted-foreground">
                        جزئیات Snapshot در این صفحه نمایش داده نمی‌شود. کاربران
                        دارای دسترسی مدیریت مالیاتی می‌توانند نسخه داخلی
                        رمزگشایی‌شده را برای بایگانی دریافت کنند؛ فایل خروجی قالب
                        رسمی تأییدشده نیست. حتی پس از تخصیص حافظه و اعتبارنامه،
                        ارسال خارجی تا زمان تأیید پروتکل جاری، پیکربندی امن کلید
                        و فعال‌سازی کنترل‌شده Provider غیرفعال می‌ماند.
                    </p>
                    {item.cancelledAt ? (
                        <section className="rounded-xl border p-4 text-sm">
                            <h2 className="font-semibold">
                                لغو Snapshot داخلی
                            </h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                زمان لغو: {item.cancelledAt}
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
                                            {event.eventKey}
                                        </p>
                                        <time className="text-xs text-muted-foreground tabular-nums">
                                            {event.occurredAt}
                                        </time>
                                    </div>
                                    <p className="mt-2 text-sm">
                                        {event.fromStatus ?? 'شروع'}{' '}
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
                                    {event.actorUserId ? (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            کاربر: #{event.actorUserId}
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
