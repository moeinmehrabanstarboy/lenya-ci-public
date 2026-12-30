import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useMemo, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import type { SmartFormSchema } from '@/lib/smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';

type Resource = {
    label: string;
    fields: Record<string, string>;
    required: string[];
};
type ImportRecord = {
    id: number;
    resource_key: string;
    original_name: string;
    format: string;
    status: string;
    rows_total: number;
    rows_valid: number;
    rows_rejected: number;
    rows_imported: number;
    rows_skipped: number;
    error_message: string | null;
};
type Preview = {
    headers: string[];
    sample: string[][];
    sample_count: number;
} | null;
type ImportRow = {
    id: number;
    row_number: number;
    source_data: string;
    errors: string | null;
    status: string;
};
type Props = {
    workspace: { id: number; name: string };
    import: ImportRecord;
    preview: Preview;
    resource: Resource;
    rows: ImportRow[];
    mapping: Record<string, string>;
    options: { duplicate_policy?: string };
    flash?: { success?: string };
    errors?: Record<string, string>;
};

const statuses: Record<string, string> = {
    uploaded: 'منتظر نگاشت ستون‌ها',
    validating: 'Dry Run در صف است',
    validated: 'اعتبارسنجی تکمیل شد',
    processing: 'Import در حال اجراست',
    completed: 'تکمیل‌شده',
    completed_errors: 'تکمیل با ردیف‌های ردشده',
    failed: 'ناموفق',
    pruning: 'در حال پاک‌سازی امن داده‌های قدیمی',
    expired: 'فایل منبع پاک‌سازی شده',
    valid: 'معتبر',
    duplicate: 'تکراری',
    invalid: 'نامعتبر',
    imported: 'ثبت‌شده',
    skipped: 'ردشده طبق سیاست تکراری',
    rejected: 'ردشده',
};

export default function DataImportReview({
    workspace,
    import: record,
    preview,
    resource,
    rows,
    mapping,
    options,
    flash,
    errors = {},
}: Props) {
    const initialMapping = useMemo(
        () =>
            Object.fromEntries(
                Object.entries(resource.fields).map(([field]) => [
                    field,
                    mapping[field] ?? '',
                ]),
            ),
        [resource.fields, mapping],
    );
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const form = useForm({
        mapping: initialMapping,
        duplicate_policy: options.duplicate_policy ?? 'skip',
    });
    const mappingSchema = useMemo(
        () =>
            Object.fromEntries(
                Object.entries(resource.fields).map(([field, label]) => [
                    field,
                    {
                        label,
                        required: resource.required.includes(field),
                        maxLength: 180,
                    },
                ]),
            ) as SmartFormSchema<Record<string, string>>,
        [resource.fields, resource.required],
    );
    const mappingValidation = useSmartFormValidation(
        form.data.mapping,
        mappingSchema,
        locale,
    );
    const duplicatePolicyValidation = useSmartFormValidation(
        { duplicate_policy: form.data.duplicate_policy },
        {
            duplicate_policy: {
                label: translate(locale, 'dataExchange.field.duplicatePolicy'),
                required: true,
                maxLength: 16,
            },
        },
        locale,
    );
    const mappingServerErrors = form.errors as Record<
        string,
        string | undefined
    >;

    function submitMapping(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        const mappingIsValid = mappingValidation.validate();
        const policyIsValid = duplicatePolicyValidation.validate();
        if (!mappingIsValid || !policyIsValid) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#data-import-mapping-form [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }

        form.transform((data) => ({
            ...data,
            // Optional target fields may remain unmapped; required ones
            // are enforced by the shared schema and again by the server.
            mapping: Object.fromEntries(
                Object.entries(data.mapping).filter(
                    ([, sourceColumn]) => sourceColumn.trim() !== '',
                ),
            ),
        }));
        form.patch(
            '/workspaces/' +
                workspace.id +
                '/data-exchange/imports/' +
                record.id +
                '/mapping',
            {
                preserveScroll: true,
                onSuccess: () => {
                    mappingValidation.clearErrors();
                    duplicatePolicyValidation.clearErrors();
                },
                onError: () => {
                    window.requestAnimationFrame(() => {
                        document
                            .querySelector<HTMLElement>(
                                '#data-import-mapping-form [aria-invalid="true"]',
                            )
                            ?.focus();
                    });
                },
            },
        );
    }

    const canConfigure =
        preview !== null &&
        ['uploaded', 'validated', 'failed'].includes(record.status);
    const canConfirm = record.status === 'validated' && record.rows_valid > 0;

    return (
        <>
            <Head title={'بازبینی Import ـ ' + record.original_name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--data-exchange-import mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                    title={<>بازبینی فایل ورودی</>}
                    description={
                        <>
                            {record.original_name} · {resource.label} ·{' '}
                            {preview?.headers.length ?? 0} ستون
                        </>
                    }
                    backAction={
                        <>
                            <Link
                                href={
                                    '/workspaces/' +
                                    workspace.id +
                                    '/data-exchange'
                                }
                                className="text-sm underline underline-offset-4"
                            >
                                بازگشت به مرکز داده
                            </Link>
                        </>
                    }
                ></PageContextHeader>

                {flash?.success ? (
                    <p
                        role="status"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                    >
                        {flash.success}
                    </p>
                ) : null}
                {record.error_message ? (
                    <p
                        role="alert"
                        className="rounded-lg border border-destructive/30 p-3 text-sm text-destructive dark:text-destructive-foreground"
                    >
                        {record.error_message}
                    </p>
                ) : null}

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <article className="rounded-xl border p-4">
                        <p className="text-xs text-muted-foreground">وضعیت</p>
                        <p className="mt-2 font-semibold">
                            {statuses[record.status] ?? record.status}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-xs text-muted-foreground">
                            کل ردیف‌ها
                        </p>
                        <p className="mt-2 text-xl font-semibold">
                            {record.rows_total.toLocaleString('fa-IR')}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-xs text-muted-foreground">
                            معتبر / قابل پردازش
                        </p>
                        <p className="mt-2 text-xl font-semibold">
                            {record.rows_valid.toLocaleString('fa-IR')}
                        </p>
                    </article>
                    <article className="rounded-xl border p-4">
                        <p className="text-xs text-muted-foreground">ردشده</p>
                        <p className="mt-2 text-xl font-semibold">
                            {record.rows_rejected.toLocaleString('fa-IR')}
                        </p>
                    </article>
                </section>

                {preview ? (
                    <section className="rounded-xl border p-5">
                        <h2 className="font-semibold">
                            ستون‌های فایل و پیش‌نمایش
                        </h2>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {preview.headers.map((header) => (
                                <span
                                    key={header}
                                    className="rounded-md bg-muted px-3 py-1.5 text-xs"
                                >
                                    {header}
                                </span>
                            ))}
                        </div>
                        <div className="mt-4 overflow-x-auto rounded-lg border">
                            <table className="w-full min-w-[640px] text-right text-sm">
                                <thead className="bg-muted/50">
                                    <tr>
                                        {preview.headers.map((header) => (
                                            <th
                                                key={header}
                                                className="px-3 py-2"
                                            >
                                                {header}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {preview.sample.map((row, index) => (
                                        <tr key={index}>
                                            {preview.headers.map(
                                                (header, i) => (
                                                    <td
                                                        key={header}
                                                        className="px-3 py-2"
                                                    >
                                                        {row[i] ?? ''}
                                                    </td>
                                                ),
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                ) : (
                    <section className="rounded-xl border p-5" role="status">
                        <h2 className="font-semibold">
                            دوره نگهداری داده منبع پایان یافته است
                        </h2>
                        <p className="mt-2 text-sm text-muted-foreground">
                            فایل اصلی و ردیف‌های جزئی این Import پس از ۹۰ روز از
                            ذخیره‌سازی خصوصی پاک شده‌اند. خلاصه وضعیت و شمارنده‌های
                            پردازش برای سابقه عملیاتی حفظ شده‌اند.
                        </p>
                    </section>
                )}

                {canConfigure ? (
                    <BusinessTaskSection
                        className="data-import-mapping-card"
                        title="نگاشت ستون‌ها و سیاست داده تکراری"
                        description="ستون‌های فایل را به فیلدهای سیستم نگاشت کنید؛ ابتدا Dry Run اجرا می‌شود و داده‌ای در جداول اصلی ثبت نخواهد شد."
                    >
                        <form
                            id="data-import-mapping-form"
                            noValidate
                            onSubmit={submitMapping}
                            className="mt-4 space-y-4"
                        >
                            <div className="grid gap-3 sm:grid-cols-2">
                                {Object.entries(resource.fields).map(
                                    ([field, label]) => (
                                        <label
                                            key={field}
                                            className="grid gap-1 text-sm"
                                        >
                                            <span>
                                                {label}
                                                {resource.required.includes(
                                                    field,
                                                )
                                                    ? ' *'
                                                    : ''}
                                            </span>
                                            <select
                                                id={`mapping-${field}`}
                                                required={resource.required.includes(
                                                    field,
                                                )}
                                                value={
                                                    form.data.mapping[field] ??
                                                    ''
                                                }
                                                onChange={(event) => {
                                                    form.setData('mapping', {
                                                        ...form.data.mapping,
                                                        [field]:
                                                            event.target.value,
                                                    });
                                                    form.clearErrors();
                                                    mappingValidation.clearFieldError(
                                                        field,
                                                    );
                                                }}
                                                onBlur={() =>
                                                    mappingValidation.validateField(
                                                        field,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    mappingServerErrors[
                                                        `mapping.${field}`
                                                    ] ??
                                                    mappingValidation.errors[
                                                        field
                                                    ],
                                                )}
                                                aria-describedby={
                                                    mappingServerErrors[
                                                        `mapping.${field}`
                                                    ] ||
                                                    mappingValidation.errors[
                                                        field
                                                    ]
                                                        ? `mapping-${field}-error`
                                                        : undefined
                                                }
                                                className="h-11 w-full rounded-md border bg-background px-3"
                                            >
                                                <option value="">
                                                    عدم نگاشت
                                                </option>
                                                {preview.headers.map(
                                                    (header) => (
                                                        <option
                                                            key={header}
                                                            value={header}
                                                        >
                                                            {header}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                            <InputError
                                                id={`mapping-${field}-error`}
                                                role="alert"
                                                message={
                                                    mappingServerErrors[
                                                        `mapping.${field}`
                                                    ] ??
                                                    mappingValidation.errors[
                                                        field
                                                    ]
                                                }
                                            />
                                        </label>
                                    ),
                                )}
                            </div>
                            <label className="grid gap-1 text-sm sm:max-w-sm">
                                <span>
                                    {translate(
                                        locale,
                                        'dataExchange.field.duplicatePolicy',
                                    )}
                                </span>
                                <select
                                    id="duplicate-policy"
                                    required
                                    value={form.data.duplicate_policy}
                                    onChange={(event) => {
                                        form.setData(
                                            'duplicate_policy',
                                            event.target.value,
                                        );
                                        form.clearErrors('duplicate_policy');
                                        duplicatePolicyValidation.clearFieldError(
                                            'duplicate_policy',
                                        );
                                    }}
                                    onBlur={() =>
                                        duplicatePolicyValidation.validateField(
                                            'duplicate_policy',
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.duplicate_policy ??
                                        duplicatePolicyValidation.errors
                                            .duplicate_policy,
                                    )}
                                    aria-describedby={
                                        form.errors.duplicate_policy ||
                                        duplicatePolicyValidation.errors
                                            .duplicate_policy
                                            ? 'duplicate-policy-error'
                                            : undefined
                                    }
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                >
                                    <option value="skip">
                                        رد کردن و حفظ رکورد موجود
                                    </option>
                                    <option value="update">
                                        به‌روزرسانی رکورد موجود
                                    </option>
                                    <option value="reject">
                                        رد کردن به‌عنوان خطا
                                    </option>
                                </select>
                                <InputError
                                    id="duplicate-policy-error"
                                    role="alert"
                                    message={
                                        form.errors.duplicate_policy ??
                                        duplicatePolicyValidation.errors
                                            .duplicate_policy
                                    }
                                />
                            </label>
                            <InputError
                                role="alert"
                                message={form.errors.mapping}
                            />
                            {Object.entries(errors).map(([field, message]) => (
                                <p
                                    key={field}
                                    role="alert"
                                    className="text-sm text-destructive dark:text-destructive-foreground"
                                >
                                    {message}
                                </p>
                            ))}
                            {(Object.keys(form.errors).length > 0 ||
                                Object.keys(mappingValidation.errors).length >
                                    0 ||
                                Object.keys(duplicatePolicyValidation.errors)
                                    .length > 0) && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive dark:text-destructive-foreground"
                                >
                                    {translate(
                                        locale,
                                        'forms.validation.summary',
                                    )}
                                </p>
                            )}
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'در حال ثبت…'
                                    : 'ذخیره نگاشت و اجرای Dry Run'}
                            </Button>
                        </form>
                    </BusinessTaskSection>
                ) : null}

                {record.status === 'validated' ? (
                    <section className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-5">
                        <div>
                            <h2 className="font-semibold">
                                تأیید نهایی Import
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                ثبت واقعی فقط برای{' '}
                                {record.rows_valid.toLocaleString('fa-IR')} ردیف
                                معتبر و تکراریِ قابل پردازش شروع می‌شود.
                            </p>
                        </div>
                        <Button
                            disabled={!canConfirm}
                            onClick={() => {
                                if (
                                    window.confirm(
                                        'Import اجرا شود؟ این عملیات رکوردهای معتبر را در Workspace ثبت می‌کند.',
                                    )
                                ) {
                                    router.post(
                                        '/workspaces/' +
                                            workspace.id +
                                            '/data-exchange/imports/' +
                                            record.id +
                                            '/confirm',
                                        {},
                                        { preserveScroll: true },
                                    );
                                }
                            }}
                        >
                            تأیید و اجرای Import
                        </Button>
                    </section>
                ) : null}

                {preview !== null &&
                ['failed', 'completed', 'completed_errors'].includes(
                    record.status,
                ) ? (
                    <section className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-5">
                        <div>
                            <h2 className="font-semibold">نتیجه پردازش</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {record.rows_imported} ثبت‌شده ·{' '}
                                {record.rows_skipped} ردشده طبق سیاست ·{' '}
                                {record.rows_rejected} ناموفق
                            </p>
                        </div>
                        <a
                            href={
                                '/workspaces/' +
                                workspace.id +
                                '/data-exchange/imports/' +
                                record.id +
                                '/errors'
                            }
                            download
                            className="rounded-md border px-4 py-2 text-sm"
                        >
                            دانلود گزارش خطاها (CSV)
                        </a>
                    </section>
                ) : null}

                {rows.length ? (
                    <section className="overflow-hidden rounded-xl border">
                        <div className="border-b p-4">
                            <h2 className="font-semibold">
                                گزارش ردیف‌ها (حداکثر ۱۰۰ مورد اخیر)
                            </h2>
                        </div>
                        <div className="divide-y">
                            {rows.map((row) => {
                                const source = JSON.parse(
                                    row.source_data,
                                ) as Record<string, string>;
                                const rowErrors = row.errors
                                    ? (JSON.parse(row.errors) as Record<
                                          string,
                                          string[]
                                      >)
                                    : {};
                                return (
                                    <article
                                        key={row.id}
                                        className="space-y-2 p-4"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p className="font-medium">
                                                ردیف {row.row_number}
                                            </p>
                                            <span className="text-xs">
                                                {statuses[row.status] ??
                                                    row.status}
                                            </span>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            {Object.entries(source)
                                                .map(
                                                    ([key, value]) =>
                                                        key + ': ' + value,
                                                )
                                                .join(' · ')}
                                        </p>
                                        {Object.entries(rowErrors).map(
                                            ([field, messages]) => (
                                                <p
                                                    key={field}
                                                    className="text-xs text-destructive dark:text-destructive-foreground"
                                                >
                                                    {field}:{' '}
                                                    {messages.join('، ')}
                                                </p>
                                            ),
                                        )}
                                    </article>
                                );
                            })}
                        </div>
                    </section>
                ) : null}
            </div>
        </>
    );
}
