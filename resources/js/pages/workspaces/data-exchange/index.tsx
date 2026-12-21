import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Input } from '@/components/ui/input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { Label } from '@/components/ui/label';
import InputError from '@/components/input-error';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';
import { formatPersianDateTime } from '@/lib/persian-calendar';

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
    rows_imported: number;
    rows_rejected: number;
    rows_skipped: number;
    created_at: string;
    completed_at: string | null;
};
type ExportRecord = {
    id: number;
    resource_key: string;
    format: string;
    status: string;
    rows_exported: number;
    created_at: string;
    completed_at: string | null;
    download_expires_at: string | null;
};
type ExportResource = {
    label: string;
    permission: string;
    columns: Record<string, string>;
};
type Branch = { id: number; name: string };

type Props = {
    workspace: { id: number; name: string };
    resources: Record<string, Resource>;
    imports: {
        data: ImportRecord[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    exports: {
        data: ExportRecord[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    exportResources: Record<string, ExportResource>;
    branches: Branch[];
    flash?: { success?: string };
    errors?: Record<string, string>;
};

const workspaceWideExportResources = new Set([
    'parties',
    'products',
    'loyalty_members',
    'loyalty_points_ledger',
    'workspace_bundle',
]);

const statusLabel: Record<string, string> = {
    uploaded: 'بارگذاری‌شده',
    validating: 'در حال Dry Run',
    validated: 'آماده تأیید',
    processing: 'در حال Import',
    completed: 'تکمیل‌شده',
    completed_errors: 'تکمیل با رد برخی ردیف‌ها',
    failed: 'ناموفق',
    pruning: 'در حال پاک‌سازی داده‌های منبع',
    expired: 'منبع پس از دوره نگهداری پاک شده',
    queued: 'در صف',
};

export default function DataExchangeIndex({
    workspace,
    resources,
    imports,
    exports,
    exportResources,
    branches,
    flash,
    errors = {},
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const form = useForm({
        resource_key: 'parties',
        file: null as File | null,
        idempotency_key: '',
    });
    const importValidation = useSmartFormValidation(
        { resource_key: form.data.resource_key },
        {
            resource_key: {
                label: translate(locale, 'dataExchange.field.resource'),
                required: true,
            },
        },
        locale,
    );
    const initialExportResource =
        exportResources.parties ?? Object.values(exportResources)[0];
    const exportForm = useForm({
        resource_key: exportResources.parties
            ? 'parties'
            : (Object.keys(exportResources)[0] ?? 'parties'),
        format: 'xlsx',
        columns: initialExportResource
            ? Object.keys(initialExportResource.columns)
            : [],
        from: '',
        to: '',
        status: '',
        branch_id: '',
        search: '',
        idempotency_key: '',
    });
    const exportValidation = useSmartFormValidation(
        exportForm.data,
        {
            resource_key: {
                label: translate(locale, 'dataExchange.field.resource'),
                required: true,
            },
            format: {
                label: translate(locale, 'dataExchange.field.format'),
                required: true,
                maxLength: 4,
            },
            from: {
                label: translate(locale, 'dataExchange.field.from'),
                type: 'date',
            },
            to: {
                label: translate(locale, 'dataExchange.field.to'),
                type: 'date',
                afterOrEqual: 'from',
            },
            status: {
                label: translate(locale, 'dataExchange.field.status'),
                maxLength: 32,
            },
            branch_id: {
                label: translate(locale, 'dataExchange.field.branch'),
                type: 'number',
                integer: true,
                min: 1,
            },
            search: {
                label: translate(locale, 'dataExchange.field.search'),
                maxLength: 120,
            },
            columns: {
                label: translate(locale, 'dataExchange.field.columns'),
                maxItems: 40,
            },
        },
        locale,
    );
    const selectedExport = exportResources[exportForm.data.resource_key];

    function getImportFileError(file: File | null): string | null {
        if (!file || file.size < 1) {
            return translate(locale, 'dataExchange.upload.required');
        }

        if (file.size > 10 * 1024 * 1024) {
            return translate(locale, 'dataExchange.upload.size');
        }

        const extension = file.name.split('.').pop()?.toLowerCase();
        if (!extension || !['csv', 'txt', 'xlsx'].includes(extension)) {
            return translate(locale, 'dataExchange.upload.format');
        }

        return null;
    }

    function focusFirstInvalid(formId: string): void {
        window.requestAnimationFrame(() => {
            document
                .querySelector<HTMLElement>(`#${formId} [aria-invalid="true"]`)
                ?.focus();
        });
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        const resourceValid = importValidation.validate();
        const fileError = getImportFileError(form.data.file);
        if (!resourceValid || fileError) {
            if (fileError) form.setError('file', fileError);
            focusFirstInvalid('data-import-upload-form');
            return;
        }

        form.clearErrors('file');
        form.transform((data) => ({
            ...data,
            idempotency_key:
                data.idempotency_key ||
                (globalThis.crypto?.randomUUID?.() ?? 'import-' + Date.now()),
        }));
        form.post('/workspaces/' + workspace.id + '/data-exchange/imports', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => importValidation.clearErrors(),
            onError: () => focusFirstInvalid('data-import-upload-form'),
        });
    }

    function submitExport(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (exportForm.processing) return;

        if (!exportValidation.validate()) {
            focusFirstInvalid('data-exchange-export-form');
            return;
        }

        exportForm.transform((data) => ({
            ...data,
            branch_id: data.branch_id ? Number(data.branch_id) : null,
            columns:
                exportForm.data.resource_key === 'workspace_bundle'
                    ? []
                    : data.columns,
            idempotency_key:
                data.idempotency_key ||
                (globalThis.crypto?.randomUUID?.() ?? 'export-' + Date.now()),
        }));
        exportForm.post(
            '/workspaces/' + workspace.id + '/data-exchange/exports',
            {
                preserveScroll: true,
                onSuccess: () => exportValidation.clearErrors(),
                onError: () => focusFirstInvalid('data-exchange-export-form'),
            },
        );
    }

    return (
        <>
            <Head title={'ورود و خروج داده ـ ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--data-exchange mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <header>
                    <h1 className="text-2xl font-bold">
                        مرکز ورود و خروج داده
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {workspace.name} · فایل‌ها در فضای خصوصی نگهداری می‌شوند.
                        فایل منبع و جزئیات ردیف‌ها حداکثر ۹۰ روز پس از تکمیل یا
                        آخرین فعالیت نگهداری و سپس خودکار پاک می‌شوند؛ خلاصه
                        تاریخچه باقی می‌ماند.
                    </p>
                </header>

                {flash?.success ? (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                    >
                        {flash.success}
                    </p>
                ) : null}
                {errors.file ? (
                    <p
                        role="alert"
                        className="rounded-lg border border-destructive/30 p-3 text-sm text-destructive"
                    >
                        {errors.file}
                    </p>
                ) : null}

                <BusinessTaskSection
                    className="min-w-0"
                    title="شروع Import"
                    description="فایل CSV یا XLSX را بارگذاری کنید؛ پیش‌نمایش و اعتبارسنجی پیش از ثبت نهایی انجام می‌شود."
                >
                    <form
                        id="data-import-upload-form"
                        noValidate
                        onSubmit={submit}
                        className="mt-4 grid gap-4 md:grid-cols-3"
                    >
                        <div>
                            <Label htmlFor="import-resource">نوع اطلاعات</Label>
                            <select
                                id="import-resource"
                                required
                                value={form.data.resource_key}
                                onChange={(event) => {
                                    form.setData(
                                        'resource_key',
                                        event.target.value,
                                    );
                                    form.clearErrors('resource_key');
                                    importValidation.clearFieldError(
                                        'resource_key',
                                    );
                                }}
                                onBlur={() =>
                                    importValidation.validateField(
                                        'resource_key',
                                    )
                                }
                                aria-invalid={Boolean(
                                    form.errors.resource_key ??
                                    importValidation.errors.resource_key,
                                )}
                                aria-describedby={
                                    form.errors.resource_key ||
                                    importValidation.errors.resource_key
                                        ? 'import-resource-error'
                                        : undefined
                                }
                                className="h-10 w-full rounded-md border bg-background px-3"
                            >
                                {Object.entries(resources).map(
                                    ([key, resource]) => (
                                        <option key={key} value={key}>
                                            {resource.label}
                                        </option>
                                    ),
                                )}
                            </select>
                            <InputError
                                id="import-resource-error"
                                role="alert"
                                message={
                                    form.errors.resource_key ??
                                    importValidation.errors.resource_key
                                }
                            />
                        </div>
                        <div>
                            <Label htmlFor="import-file">
                                فایل Excel / CSV
                            </Label>
                            <Input
                                id="import-file"
                                type="file"
                                accept=".csv,.txt,.xlsx"
                                required
                                onChange={(event) => {
                                    const selectedFile =
                                        event.target.files?.[0] ?? null;
                                    form.setData('file', selectedFile);
                                    form.clearErrors('file');
                                    const fileError = selectedFile
                                        ? getImportFileError(selectedFile)
                                        : null;
                                    if (fileError)
                                        form.setError('file', fileError);
                                }}
                                aria-invalid={Boolean(form.errors.file)}
                                aria-describedby={
                                    form.errors.file
                                        ? 'import-file-error'
                                        : undefined
                                }
                            />
                            <p className="mt-1 text-xs text-muted-foreground">
                                حداکثر ۱۰ مگابایت؛ فقط یک برگه در XLSX مجاز است
                                و Macro، Formula و پیوند خارجی پذیرفته نمی‌شود.
                            </p>
                        </div>
                        <div className="flex items-end">
                            <Button
                                type="submit"
                                disabled={form.processing || !form.data.file}
                                className="w-full"
                            >
                                {form.processing
                                    ? 'در حال بارگذاری…'
                                    : 'بارگذاری و پیش‌نمایش'}
                            </Button>
                        </div>
                    </form>
                    {form.errors.file ? (
                        <p
                            role="alert"
                            className="mt-2 text-sm text-destructive"
                        >
                            {form.errors.file}
                        </p>
                    ) : null}
                </BusinessTaskSection>

                <BusinessTaskSection
                    className="min-w-0"
                    title="ساخت خروجی Excel / CSV"
                    description="خروجی در صف ساخته می‌شود و دانلود آن تا ۲۴ ساعت و با مجوز فعال امکان‌پذیر است."
                >
                    <form
                        id="data-exchange-export-form"
                        noValidate
                        onSubmit={submitExport}
                        className="mt-4 space-y-4"
                    >
                        <div className="grid gap-3 md:grid-cols-3">
                            <label className="grid gap-1 text-sm">
                                <span>نوع اطلاعات</span>
                                <select
                                    value={exportForm.data.resource_key}
                                    onChange={(event) => {
                                        const resourceKey = event.target.value;
                                        exportForm.setData(
                                            'resource_key',
                                            resourceKey,
                                        );
                                        exportForm.setData(
                                            'columns',
                                            Object.keys(
                                                exportResources[resourceKey]
                                                    ?.columns ?? {},
                                            ),
                                        );
                                        exportForm.setData('branch_id', '');
                                        if (resourceKey === 'workspace_bundle')
                                            exportForm.setData(
                                                'format',
                                                'xlsx',
                                            );
                                    }}
                                    className="h-10 w-full rounded-md border bg-background px-3"
                                >
                                    {Object.entries(exportResources).map(
                                        ([key, resource]) => (
                                            <option key={key} value={key}>
                                                {resource.label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            <label className="grid gap-1 text-sm">
                                <span>قالب خروجی</span>
                                <select
                                    value={exportForm.data.format}
                                    onChange={(e) =>
                                        exportForm.setData(
                                            'format',
                                            e.target.value,
                                        )
                                    }
                                    disabled={
                                        exportForm.data.resource_key ===
                                        'workspace_bundle'
                                    }
                                    className="h-10 w-full rounded-md border bg-background px-3"
                                >
                                    <option value="xlsx">Excel (XLSX)</option>
                                    <option value="csv">CSV</option>
                                </select>
                            </label>
                            {workspaceWideExportResources.has(
                                exportForm.data.resource_key,
                            ) ? (
                                <div className="rounded-md border bg-muted/40 p-3 text-sm text-muted-foreground">
                                    این منبع مالکیت شعبه‌ای ندارد؛ خروجی در سطح
                                    کل فضای کاری تهیه می‌شود.
                                </div>
                            ) : (
                                <label className="grid gap-1 text-sm">
                                    <span>شعبه (اختیاری)</span>
                                    <select
                                        value={exportForm.data.branch_id}
                                        onChange={(e) =>
                                            exportForm.setData(
                                                'branch_id',
                                                e.target.value,
                                            )
                                        }
                                        className="h-10 w-full rounded-md border bg-background px-3"
                                    >
                                        <option value="">همه شعب مجاز</option>
                                        {branches.map((branch) => (
                                            <option
                                                key={branch.id}
                                                value={branch.id}
                                            >
                                                {branch.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            <label className="grid gap-1 text-sm">
                                <span>از تاریخ</span>
                                <PersianDateInput
                                    type="date"
                                    placeholder="۱۴۰۵/۰۱/۰۱"
                                    value={exportForm.data.from}
                                    onChange={(e) =>
                                        exportForm.setData(
                                            'from',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                <span>تا تاریخ</span>
                                <PersianDateInput
                                    type="date"
                                    placeholder="۱۴۰۵/۰۱/۰۱"
                                    value={exportForm.data.to}
                                    onChange={(e) =>
                                        exportForm.setData('to', e.target.value)
                                    }
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                <span>وضعیت</span>
                                <Input
                                    value={exportForm.data.status}
                                    onChange={(e) =>
                                        exportForm.setData(
                                            'status',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="مثلاً posted یا active"
                                />
                            </label>
                            <label className="grid gap-1 text-sm md:col-span-3">
                                <span>جست‌وجو</span>
                                <Input
                                    value={exportForm.data.search}
                                    onChange={(e) =>
                                        exportForm.setData(
                                            'search',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="نام، کد یا SKU"
                                />
                            </label>
                        </div>
                        {exportForm.data.resource_key !== 'workspace_bundle' ? (
                            <fieldset className="space-y-2">
                                <legend className="text-sm font-medium">
                                    ستون‌های خروجی
                                </legend>
                                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                    {Object.entries(
                                        selectedExport?.columns ?? {},
                                    ).map(([key, label]) => (
                                        <label
                                            key={key}
                                            className="flex items-center gap-2 rounded-lg border p-3 text-sm"
                                        >
                                            <input
                                                type="checkbox"
                                                checked={exportForm.data.columns.includes(
                                                    key,
                                                )}
                                                onChange={(e) =>
                                                    exportForm.setData(
                                                        'columns',
                                                        e.target.checked
                                                            ? [
                                                                  ...exportForm
                                                                      .data
                                                                      .columns,
                                                                  key,
                                                              ]
                                                            : exportForm.data.columns.filter(
                                                                  (column) =>
                                                                      column !==
                                                                      key,
                                                              ),
                                                    )
                                                }
                                            />
                                            {label}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        ) : (
                            <p className="rounded-lg border bg-muted/30 p-3 text-sm">
                                یک فایل Excel با شیت‌های طرف‌حساب، کالا، موجودی،
                                فروش، خرید و دفترکل ساخته می‌شود. دسترسی به
                                شیت‌های مالی نیازمند finance.view است.
                            </p>
                        )}
                        <Button
                            type="submit"
                            disabled={
                                exportForm.processing ||
                                (exportForm.data.resource_key !==
                                    'workspace_bundle' &&
                                    exportForm.data.columns.length === 0)
                            }
                        >
                            ساخت خروجی
                        </Button>
                    </form>
                </BusinessTaskSection>

                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b p-4">
                        <h2 className="font-semibold">تاریخچه Import</h2>
                    </div>
                    <div className="divide-y">
                        {imports.data.map((item) => (
                            <Link
                                key={item.id}
                                href={
                                    '/workspaces/' +
                                    workspace.id +
                                    '/data-exchange/imports/' +
                                    item.id
                                }
                                prefetch
                                className="flex flex-wrap items-center justify-between gap-3 p-4 transition hover:bg-muted/30"
                            >
                                <div>
                                    <p className="font-medium">
                                        {item.original_name}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {resources[item.resource_key]?.label ??
                                            item.resource_key}{' '}
                                        · {item.format.toUpperCase()} ·{' '}
                                        {formatPersianDateTime(item.created_at)}
                                    </p>
                                </div>
                                <div className="text-left text-sm">
                                    <p>
                                        {statusLabel[item.status] ??
                                            item.status}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {item.rows_imported} ثبت ·{' '}
                                        {item.rows_rejected} رد ·{' '}
                                        {item.rows_skipped} ردشده به سیاست
                                        تکراری
                                    </p>
                                </div>
                            </Link>
                        ))}
                        {!imports.data.length ? (
                            <p className="p-8 text-center text-sm text-muted-foreground">
                                هنوز فایلی Import نشده است.
                            </p>
                        ) : null}
                    </div>
                    <nav
                        aria-label="صفحه‌بندی Import"
                        className="flex flex-wrap gap-2 p-4"
                    >
                        {imports.links.map((link, index) =>
                            link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    aria-current={
                                        link.active ? 'page' : undefined
                                    }
                                    className="rounded-md border px-3 py-2 text-xs"
                                >
                                    {link.label.replace(/<[^>]*>/g, '')}
                                </Link>
                            ) : (
                                <span
                                    key={index}
                                    className="rounded-md border px-3 py-2 text-xs text-muted-foreground"
                                >
                                    {link.label.replace(/<[^>]*>/g, '')}
                                </span>
                            ),
                        )}
                    </nav>
                </section>

                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b p-4">
                        <h2 className="font-semibold">تاریخچه خروجی‌ها</h2>
                    </div>
                    <div className="divide-y">
                        {exports.data.map((item) => (
                            <div
                                key={item.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-4"
                            >
                                <div>
                                    <p className="font-medium">
                                        {exportResources[item.resource_key]
                                            ?.label ?? item.resource_key}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {item.format.toUpperCase()} ·{' '}
                                        {formatPersianDateTime(item.created_at)}
                                    </p>
                                </div>
                                <div className="flex items-center gap-3 text-sm">
                                    <span>
                                        {statusLabel[item.status] ??
                                            item.status}{' '}
                                        ·{' '}
                                        {item.rows_exported.toLocaleString(
                                            'fa-IR',
                                        )}{' '}
                                        ردیف
                                    </span>
                                    {item.status === 'completed' &&
                                    item.download_expires_at &&
                                    new Date(item.download_expires_at) >
                                        new Date() ? (
                                        <a
                                            href={
                                                '/workspaces/' +
                                                workspace.id +
                                                '/data-exchange/exports/' +
                                                item.id +
                                                '/download'
                                            }
                                            download
                                            className="underline underline-offset-4"
                                        >
                                            دانلود امن
                                        </a>
                                    ) : null}
                                </div>
                            </div>
                        ))}
                        {!exports.data.length ? (
                            <p className="p-8 text-center text-sm text-muted-foreground">
                                هنوز خروجی‌ای ساخته نشده است.
                            </p>
                        ) : null}
                    </div>
                </section>
            </div>
        </>
    );
}
