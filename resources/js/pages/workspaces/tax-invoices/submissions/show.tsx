import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import type { FormEvent } from 'react';
import { formatPersianDateTime } from '@/lib/persian-calendar';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';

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

type DispatchAttempt = {
    attemptUuid: string;
    attemptNumber: number;
    status: string;
    requestTraceId: string | null;
    providerTrackingId: string | null;
    responseCode: string | null;
    errorCode: string | null;
    errorMessage: string | null;
    claimedAt: string | null;
    leaseExpiresAt: string | null;
    dispatchedAt: string | null;
    completedAt: string | null;
    nextRetryAt: string | null;
    nextInquiryAt: string | null;
};

type Submission = {
    id: number;
    lifecycleKind: string;
    relatedSubmissionId: number | null;
    officialSubjectCode: string | null;
    nextAttemptAt: string | null;
    deadLetteredAt: string | null;
    maxAttempts: number;
    branchId: number | null;
    sourceType: string;
    sourceId: number;
    invoiceUid: string;
    payloadHash: string;
    status: string;
    providerKey: string;
    providerTrackingId: string | null;
    providerSchemaVerifiedAt: string | null;
    providerTaxId: string | null;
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
    dispatchAttempts: DispatchAttempt[];
    canDownloadSnapshot: boolean;
    canAssignFiscalMemory: boolean;
    canApproveProviderSchema: boolean;
    canReconcile: boolean;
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
    retry_scheduled: 'در انتظار تلاش مجدد',
    dead_letter: 'صف خطاهای نهایی',
    reconciliation_required: 'نیازمند تطبیق با سامانه',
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
    const schemaApprovalForm = useForm({
        provider_invoice_json: '',
        confirm_official_schema_review: false,
    });
    const lifecycleForm = useForm({
        kind: 'correction',
        original_tax_id: '',
        invoice_uid: '',
        idempotency_key: '',
        payload_json:
            '{\n  "header": { "ins": "2", "taxid": "", "irtaxid": "" },\n  "body": []\n}',
    });

    function createLifecycleRevision(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        let payload: unknown;
        try {
            payload = JSON.parse(lifecycleForm.data.payload_json);
        } catch {
            lifecycleForm.setError('payload_json', 'ساختار JSON معتبر نیست.');
            return;
        }

        if (
            typeof payload !== 'object' ||
            payload === null ||
            !('header' in payload) ||
            typeof (payload as { header?: unknown }).header !== 'object' ||
            (payload as { header?: unknown }).header === null
        ) {
            lifecycleForm.setError(
                'payload_json',
                'ساختار header صورتحساب معتبر نیست.',
            );
            return;
        }

        const subjectCodes: Record<string, string> = {
            correction: '2',
            cancellation: '3',
            return: '4',
        };
        const invoicePayload = payload as {
            header: Record<string, unknown>;
            [key: string]: unknown;
        };
        payload = {
            ...invoicePayload,
            header: {
                ...invoicePayload.header,
                ins: subjectCodes[lifecycleForm.data.kind] ?? '2',
            },
        };

        lifecycleForm.transform((data) => ({
            kind: data.kind,
            original_tax_id: data.original_tax_id,
            invoice_uid: data.invoice_uid,
            idempotency_key: data.idempotency_key,
            payload,
        }));
        lifecycleForm.post(
            '/workspaces/' +
                props.workspace.id +
                '/tax-invoices/submissions/' +
                item.id +
                '/revisions',
            {
                preserveScroll: true,
                onFinish: () => lifecycleForm.transform((data) => data),
            },
        );
    }

    function approveProviderSchema() {
        let providerInvoice: Record<string, unknown> | null = null;
        const rawInvoice = schemaApprovalForm.data.provider_invoice_json.trim();

        if (rawInvoice) {
            try {
                const parsed: unknown = JSON.parse(rawInvoice);
                if (
                    typeof parsed !== 'object' ||
                    parsed === null ||
                    Array.isArray(parsed)
                ) {
                    schemaApprovalForm.setError(
                        'provider_invoice_json',
                        'صورتحساب باید یک JSON object معتبر باشد.',
                    );
                    return;
                }
                providerInvoice = parsed as Record<string, unknown>;
            } catch {
                schemaApprovalForm.setError(
                    'provider_invoice_json',
                    'ساختار JSON معتبر نیست.',
                );
                return;
            }
        }

        schemaApprovalForm.transform((data) => ({
            provider_invoice: providerInvoice,
            confirm_official_schema_review: data.confirm_official_schema_review,
        }));
        schemaApprovalForm.post(
            '/workspaces/' +
                props.workspace.id +
                '/tax-invoices/submissions/' +
                item.id +
                '/schema-approval',
            {
                preserveScroll: true,
                onFinish: () => schemaApprovalForm.transform((data) => data),
            },
        );
    }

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
            <div
                dir="rtl"
                className="financial-command-page financial-command-page--tax-submission mx-auto max-w-5xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                                    title={<>تاریخچه صورتحساب #{item.id}</>}
                                    description={<>{props.workspace.name}</>}
                                    backAction={<>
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
                </>}
                                    actions={<>
                {props.canDownloadSnapshot ? (
                                        <a
                                            href={
                                                '/workspaces/' +
                                                props.workspace.id +
                                                '/tax-invoices/submissions/' +
                                                item.id +
                                                '/internal-snapshot'
                                            }
                                            download
                                            className="inline-flex rounded-md border px-3 py-2 text-sm hover:bg-muted"
                                        >
                                            دریافت Snapshot داخلی JSON
                                        </a>
                                    ) : null}
                </>}
                                ></PageContextHeader>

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

                {props.canApproveProviderSchema ? (
                    <section className="space-y-3 rounded-xl border p-4">
                        <div className="space-y-1">
                            <h2 className="font-semibold">
                                بازبینی و تأیید Schema صورتحساب
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                برای Snapshot اولیه، JSON رسمی V7.9 را وارد
                                کنید؛ برای سند اصلاحی، ابطالی یا برگشت از Payload
                                امن ذخیره‌شده استفاده می‌شود. اعتبارسنجی برنامه
                                فقط ساختار و فیلدها را کنترل می‌کند و جایگزین
                                محاسبه مالیات، بررسی الگوی قانونی یا آزمون رسمی
                                نیست. تیک تأیید را فقط پس از تطبیق واقعی سند با
                                ضوابط جاری رسمی ثبت کنید.
                            </p>
                        </div>
                        {item.lifecycleKind === 'original' ? (
                            <label className="block space-y-1 text-sm">
                                <span>JSON صورتحساب رسمی V7.9</span>
                                <textarea
                                    rows={12}
                                    value={
                                        schemaApprovalForm.data
                                            .provider_invoice_json
                                    }
                                    onChange={(event) =>
                                        schemaApprovalForm.setData(
                                            'provider_invoice_json',
                                            event.target.value,
                                        )
                                    }
                                    className="w-full rounded-md border bg-background p-3 font-mono text-xs"
                                    dir="ltr"
                                    spellCheck={false}
                                    placeholder='{"header":{"taxid":"...","indatim":"...","ins":"1","tins":"..."},"body":[...]}'
                                />
                            </label>
                        ) : (
                            <p className="rounded-lg bg-muted/40 p-3 text-sm">
                                Payload این سند وابسته از Snapshot رمزنگاری‌شده
                                ساخته شده است و در این مرحله قابل جایگزینی نیست.
                            </p>
                        )}
                        <label className="flex items-start gap-2 text-sm leading-6">
                            <input
                                type="checkbox"
                                checked={
                                    schemaApprovalForm.data
                                        .confirm_official_schema_review
                                }
                                onChange={(event) =>
                                    schemaApprovalForm.setData(
                                        'confirm_official_schema_review',
                                        event.target.checked,
                                    )
                                }
                                className="mt-1 size-4 rounded border"
                            />
                            <span>
                                صورتحساب را با نسخهٔ رسمی و قواعد مالیاتی مربوط
                                بررسی کرده‌ام و مسئولیت این تأیید اپراتوری را
                                می‌پذیرم.
                            </span>
                        </label>
                        {Object.entries(schemaApprovalForm.errors).map(
                            ([field, message]) => (
                                <p
                                    key={field}
                                    className="text-sm text-destructive dark:text-destructive-foreground"
                                >
                                    {field}: {message}
                                </p>
                            ),
                        )}
                        <button
                            type="button"
                            onClick={approveProviderSchema}
                            disabled={
                                schemaApprovalForm.processing ||
                                !schemaApprovalForm.data
                                    .confirm_official_schema_review
                            }
                            className="inline-flex h-11 items-center rounded-md bg-primary px-4 text-sm text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {schemaApprovalForm.processing
                                ? 'در حال ثبت تأیید…'
                                : 'ثبت بازبینی و تأیید Schema'}
                        </button>
                    </section>
                ) : item.providerSchemaVerifiedAt ? (
                    <section className="space-y-2 rounded-xl border p-4">
                        <h2 className="font-semibold">
                            Schema صورتحساب تأیید اپراتور شده است
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            زمان تأیید:{' '}
                            {formatPersianDateTime(
                                item.providerSchemaVerifiedAt,
                            )}
                        </p>
                        <p className="font-mono text-xs break-all">
                            taxid: {item.providerTaxId ?? '—'}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            این تأیید به‌تنهایی ارسال را فعال نمی‌کند؛ مجوز
                            پروتکل، اعتبارنامه و اتصال Provider همچنان لازم است.
                        </p>
                    </section>
                ) : null}

                <BusinessTaskSection
                    className="tax-fiscal-assignment-card"
                    title="تخصیص حافظه مالیاتی و اعتبارنامه"
                    description="حافظه مالیاتی و نسخه گواهی استفاده‌شده برای Snapshot را به هم متصل کنید؛ این عملیات ارسال صورتحساب نیست."
                >
                    <div className="space-y-1">
                        <p className="text-sm text-muted-foreground">
                            اتصال داخلی، حافظه مالیاتی و نسخه گواهی استفاده‌شده
                            برای این Snapshot را ثبت می‌کند؛ این کار ارسال
                            صورتحساب به سامانه مؤدیان نیست.
                        </p>
                    </div>
                    {props.fiscalAssignment ? (
                        <>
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
                                        {
                                            props.fiscalAssignment
                                                .credentialVersion
                                        }
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        سریال گواهی عمومی
                                    </dt>
                                    <dd className="font-mono text-xs break-all">
                                        {props.fiscalAssignment
                                            .certificateSerial ?? '—'}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        زمان ثبت اتصال
                                    </dt>
                                    <dd>
                                        {formatPersianDateTime(
                                            props.fiscalAssignment.createdAt,
                                        )}
                                    </dd>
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
                            </dl>
                            <p className="mt-3 text-xs leading-6 text-muted-foreground">
                                اتصال ثبت‌شده تغییرپذیر نیست. برای تغییر گواهی یا
                                حافظه، Snapshot جدید باید طبق گردش داخلی جداگانه
                                ساخته شود.
                            </p>
                        </>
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
                                        className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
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
                                    <p className="text-sm text-destructive dark:text-destructive-foreground">
                                        {
                                            assignmentForm.errors
                                                .tax_fiscal_memory_id
                                        }
                                    </p>
                                ) : null}
                                {assignmentForm.errors.tax_credential_id ? (
                                    <p className="text-sm text-destructive dark:text-destructive-foreground">
                                        {
                                            assignmentForm.errors
                                                .tax_credential_id
                                        }
                                    </p>
                                ) : null}
                                {assignmentErrors.submission ? (
                                    <p className="text-sm text-destructive dark:text-destructive-foreground">
                                        {assignmentErrors.submission}
                                    </p>
                                ) : null}
                                <button
                                    type="submit"
                                    disabled={
                                        assignmentForm.processing ||
                                        !assignmentForm.data.tax_credential_id
                                    }
                                    className="inline-flex h-11 items-center justify-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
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
                </BusinessTaskSection>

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
                                زمان لغو:{' '}
                                {formatPersianDateTime(item.cancelledAt)}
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

                <section className="space-y-3 rounded-xl border p-4">
                    <h2 className="font-semibold">تلاش‌های مستقل ارسال</h2>
                    <p className="text-sm text-muted-foreground">
                        هر تلاش شناسه، نتیجه و زمان‌بندی مستقل دارد. مالکیت قفل و
                        جزئیات حساس کلید در این صفحه افشا نمی‌شود.
                    </p>
                    {props.dispatchAttempts.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            هنوز تلاش ارسالی ثبت نشده است.
                        </p>
                    ) : (
                        <ol className="space-y-2">
                            {props.dispatchAttempts.map((attempt) => (
                                <li
                                    key={attempt.attemptUuid}
                                    className="rounded-lg border p-3 text-sm"
                                >
                                    <div className="flex flex-wrap justify-between gap-2">
                                        <strong>
                                            تلاش #{attempt.attemptNumber} —{' '}
                                            {attempt.status}
                                        </strong>
                                        <span className="text-xs text-muted-foreground">
                                            {attempt.claimedAt
                                                ? formatPersianDateTime(
                                                      attempt.claimedAt,
                                                  )
                                                : '—'}
                                        </span>
                                    </div>
                                    {attempt.requestTraceId ? (
                                        <p className="mt-1 font-mono text-xs break-all">
                                            Trace: {attempt.requestTraceId}
                                        </p>
                                    ) : null}
                                    {attempt.providerTrackingId ? (
                                        <p className="mt-1 font-mono text-xs break-all">
                                            Reference:{' '}
                                            {attempt.providerTrackingId}
                                        </p>
                                    ) : null}
                                    {attempt.errorCode ? (
                                        <p className="mt-1 text-destructive dark:text-destructive-foreground">
                                            خطا: {attempt.errorCode} —{' '}
                                            {attempt.errorMessage}
                                        </p>
                                    ) : null}
                                    {attempt.nextRetryAt ? (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            تلاش بعدی:{' '}
                                            {formatPersianDateTime(
                                                attempt.nextRetryAt,
                                            )}
                                        </p>
                                    ) : null}
                                    {attempt.completedAt ? (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            پایان:{' '}
                                            {formatPersianDateTime(
                                                attempt.completedAt,
                                            )}
                                        </p>
                                    ) : null}
                                    {attempt.nextInquiryAt ? (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            استعلام بعدی پس از:{' '}
                                            {formatPersianDateTime(
                                                attempt.nextInquiryAt,
                                            )}
                                        </p>
                                    ) : null}
                                    {props.canReconcile &&
                                    [
                                        'reconciliation_required',
                                        'succeeded',
                                    ].includes(attempt.status) &&
                                    (attempt.nextInquiryAt === null ||
                                        new Date(
                                            attempt.nextInquiryAt,
                                        ).getTime() <= Date.now()) ? (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.post(
                                                    '/workspaces/' +
                                                        props.workspace.id +
                                                        '/tax-invoices/submissions/' +
                                                        item.id +
                                                        '/reconcile',
                                                    {
                                                        attempt_uuid:
                                                            attempt.attemptUuid,
                                                    },
                                                    { preserveScroll: true },
                                                )
                                            }
                                            className="mt-3 inline-flex h-9 items-center rounded-md border px-3 text-xs font-medium hover:bg-muted"
                                        >
                                            {attempt.status ===
                                            'reconciliation_required'
                                                ? 'تطبیق تلاش مبهم'
                                                : 'استعلام پذیرش نهایی'}
                                        </button>
                                    ) : null}
                                </li>
                            ))}
                        </ol>
                    )}
                </section>

                {item.status === 'accepted' &&
                item.lifecycleKind !== 'cancellation' ? (
                    <BusinessTaskSection
                        className="tax-lifecycle-revision-card"
                        title="صورتحساب اصلاحی، ابطالی یا برگشت"
                        description="مشخصات سند جدید را وارد کنید؛ این عملیات فقط پیش‌نویس می‌سازد و ارسال خارجی انجام نمی‌دهد."
                    >
                        <p className="text-sm text-muted-foreground">
                            برای اصلاحی و برگشت، ردیف‌های سند جدید را وارد کنید؛
                            برای ابطالی، ردیف‌ها به‌صورت امن از Snapshot سند اصلی
                            برداشته می‌شوند. taxid سند جدید باید یک شناسهٔ ۲۲
                            کاراکتری hexadecimal و با شناسه سند اصلی متفاوت
                            باشد. شناسه سند اصلی در irtaxid قرار می‌گیرد. این
                            عملیات فقط پیش‌نویس می‌سازد و ارسال خارجی انجام
                            نمی‌دهد.
                        </p>
                        <form
                            onSubmit={createLifecycleRevision}
                            className="space-y-3"
                        >
                            <label className="block space-y-1 text-sm">
                                <span>نوع سند</span>
                                <select
                                    value={lifecycleForm.data.kind}
                                    onChange={(event) =>
                                        lifecycleForm.setData(
                                            'kind',
                                            event.target.value,
                                        )
                                    }
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                >
                                    <option value="correction">
                                        اصلاحی (ins=2)
                                    </option>
                                    <option value="cancellation">
                                        ابطالی (ins=3)
                                    </option>
                                    <option value="return">
                                        برگشت (ins=4)
                                    </option>
                                </select>
                            </label>
                            <label className="block space-y-1 text-sm">
                                <span>
                                    شناسه مالیاتی صورتحساب مرجع (taxid، ۲۲ رقم
                                    hexadecimal)
                                </span>
                                <input
                                    required
                                    maxLength={22}
                                    value={lifecycleForm.data.original_tax_id}
                                    onChange={(event) =>
                                        lifecycleForm.setData(
                                            'original_tax_id',
                                            event.target.value,
                                        )
                                    }
                                    className="h-11 w-full rounded-md border bg-background px-3 font-mono"
                                />
                            </label>
                            <label className="block space-y-1 text-sm">
                                <span>UID جدید صورتحساب</span>
                                <input
                                    required
                                    value={lifecycleForm.data.invoice_uid}
                                    onChange={(event) =>
                                        lifecycleForm.setData(
                                            'invoice_uid',
                                            event.target.value,
                                        )
                                    }
                                    className="h-11 w-full rounded-md border bg-background px-3 font-mono"
                                />
                            </label>
                            <label className="block space-y-1 text-sm">
                                <span>Idempotency Key</span>
                                <input
                                    required
                                    minLength={16}
                                    maxLength={100}
                                    value={lifecycleForm.data.idempotency_key}
                                    onChange={(event) =>
                                        lifecycleForm.setData(
                                            'idempotency_key',
                                            event.target.value,
                                        )
                                    }
                                    className="h-11 w-full rounded-md border bg-background px-3 font-mono"
                                />
                            </label>
                            <label className="block space-y-1 text-sm">
                                <span>Payload کامل JSON</span>
                                <textarea
                                    required
                                    rows={8}
                                    value={lifecycleForm.data.payload_json}
                                    onChange={(event) =>
                                        lifecycleForm.setData(
                                            'payload_json',
                                            event.target.value,
                                        )
                                    }
                                    className="w-full rounded-md border bg-background p-3 font-mono text-xs"
                                    dir="ltr"
                                />
                            </label>
                            {lifecycleForm.errors.payload_json ? (
                                <p className="text-sm text-destructive dark:text-destructive-foreground">
                                    {lifecycleForm.errors.payload_json}
                                </p>
                            ) : null}
                            <button
                                type="submit"
                                disabled={lifecycleForm.processing}
                                className="inline-flex h-11 items-center rounded-md bg-primary px-4 text-sm text-primary-foreground disabled:opacity-50"
                            >
                                {lifecycleForm.processing
                                    ? 'در حال ثبت…'
                                    : 'ایجاد پیش‌نویس وابسته'}
                            </button>
                        </form>
                    </BusinessTaskSection>
                ) : null}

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
                                            {formatPersianDateTime(
                                                event.occurredAt,
                                            )}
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
            </div>
        </>
    );
}
