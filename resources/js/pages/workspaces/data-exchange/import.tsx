import { Head, Link, router, useForm } from '@inertiajs/react';
import { useMemo, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';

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
    const form = useForm({
        mapping: initialMapping,
        duplicate_policy: options.duplicate_policy ?? 'skip',
    });

    function submitMapping(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.patch(
            '/workspaces/' +
                workspace.id +
                '/data-exchange/imports/' +
                record.id +
                '/mapping',
            { preserveScroll: true },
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
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold">
                            بازبینی فایل ورودی
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {record.original_name} · {resource.label} ·{' '}
                            {preview?.headers.length ?? 0} ستون
                        </p>
                    </div>
                    <Link
                        href={'/workspaces/' + workspace.id + '/data-exchange'}
                        className="text-sm underline underline-offset-4"
                    >
                        بازگشت به مرکز داده
                    </Link>
                </header>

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
                        className="rounded-lg border border-destructive/30 p-3 text-sm text-destructive"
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
                                                value={
                                                    form.data.mapping[field] ??
                                                    ''
                                                }
                                                onChange={(e) =>
                                                    form.setData('mapping', {
                                                        ...form.data.mapping,
                                                        [field]: e.target.value,
                                                    })
                                                }
                                                className="h-10 w-full rounded-md border bg-background px-3"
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
                                        </label>
                                    ),
                                )}
                            </div>
                            <label className="grid gap-1 text-sm sm:max-w-sm">
                                <span>سیاست داده تکراری</span>
                                <select
                                    value={form.data.duplicate_policy}
                                    onChange={(e) =>
                                        form.setData(
                                            'duplicate_policy',
                                            e.target.value,
                                        )
                                    }
                                    className="h-10 w-full rounded-md border bg-background px-3"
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
                            </label>
                            {Object.entries(errors).map(([field, message]) => (
                                <p
                                    key={field}
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {message}
                                </p>
                            ))}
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
                                                    className="text-xs text-destructive"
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
