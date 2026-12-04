import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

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
};
type Props = {
    workspace: { id: number; name: string };
    resources: Record<string, Resource>;
    imports: { data: ImportRecord[]; links: { url: string | null; label: string; active: boolean }[] };
    exports: { data: ExportRecord[]; links: { url: string | null; label: string; active: boolean }[] };
    flash?: { success?: string };
    errors?: Record<string, string>;
};

const statusLabel: Record<string, string> = {
    uploaded: 'بارگذاری‌شده',
    validating: 'در حال Dry Run',
    validated: 'آماده تأیید',
    processing: 'در حال Import',
    completed: 'تکمیل‌شده',
    completed_errors: 'تکمیل با رد برخی ردیف‌ها',
    failed: 'ناموفق',
    queued: 'در صف',
};

export default function DataExchangeIndex({ workspace, resources, imports, exports, flash, errors = {} }: Props) {
    const form = useForm({ resource_key: 'parties', file: null as File | null, idempotency_key: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            idempotency_key: data.idempotency_key || (globalThis.crypto?.randomUUID?.() ?? 'import-' + Date.now()),
        })).post('/workspaces/' + workspace.id + '/data-exchange/imports', {
            forceFormData: true,
            preserveScroll: true,
        });
    }

    return (
        <>
            <Head title={'ورود و خروج داده ـ ' + workspace.name} />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header>
                    <h1 className="text-2xl font-bold">مرکز ورود و خروج داده</h1>
                    <p className="mt-1 text-sm text-muted-foreground">{workspace.name} · فایل‌ها در فضای خصوصی نگهداری می‌شوند.</p>
                </header>

                {flash?.success ? <p role="status" aria-live="polite" className="rounded-lg border bg-muted/40 p-3 text-sm">{flash.success}</p> : null}
                {errors.file ? <p role="alert" className="rounded-lg border border-destructive/30 p-3 text-sm text-destructive">{errors.file}</p> : null}

                <section className="rounded-xl border p-5">
                    <h2 className="font-semibold">شروع Import</h2>
                    <p className="mt-1 text-sm text-muted-foreground">فایل CSV یا XLSX را انتخاب کنید. ابتدا فقط پیش‌نمایش و اعتبارسنجی اجرا می‌شود؛ ثبت اطلاعات پس از تأیید شما انجام خواهد شد.</p>
                    <form onSubmit={submit} className="mt-4 grid gap-4 md:grid-cols-3">
                        <div>
                            <Label htmlFor="import-resource">نوع اطلاعات</Label>
                            <select id="import-resource" value={form.data.resource_key} onChange={(e) => form.setData('resource_key', e.target.value)} className="h-10 w-full rounded-md border bg-background px-3">
                                {Object.entries(resources).map(([key, resource]) => <option key={key} value={key}>{resource.label}</option>)}
                            </select>
                        </div>
                        <div>
                            <Label htmlFor="import-file">فایل Excel / CSV</Label>
                            <Input id="import-file" type="file" accept=".csv,.txt,.xlsx" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} required />
                            <p className="mt-1 text-xs text-muted-foreground">حداکثر ۱۰ مگابایت؛ Macro و Formula ورودی پذیرفته نمی‌شود.</p>
                        </div>
                        <div className="flex items-end">
                            <Button type="submit" disabled={form.processing || !form.data.file} className="w-full">{form.processing ? 'در حال بارگذاری…' : 'بارگذاری و پیش‌نمایش'}</Button>
                        </div>
                    </form>
                    {form.errors.file ? <p role="alert" className="mt-2 text-sm text-destructive">{form.errors.file}</p> : null}
                </section>

                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b p-4"><h2 className="font-semibold">تاریخچه Import</h2></div>
                    <div className="divide-y">
                        {imports.data.map((item) => (
                            <a key={item.id} href={'/workspaces/' + workspace.id + '/data-exchange/imports/' + item.id} className="flex flex-wrap items-center justify-between gap-3 p-4 transition hover:bg-muted/30">
                                <div><p className="font-medium">{item.original_name}</p><p className="text-xs text-muted-foreground">{resources[item.resource_key]?.label ?? item.resource_key} · {item.format.toUpperCase()} · {item.created_at}</p></div>
                                <div className="text-left text-sm"><p>{statusLabel[item.status] ?? item.status}</p><p className="text-xs text-muted-foreground">{item.rows_imported} ثبت · {item.rows_rejected} رد · {item.rows_skipped} ردشده به سیاست تکراری</p></div>
                            </a>
                        ))}
                        {!imports.data.length ? <p className="p-8 text-center text-sm text-muted-foreground">هنوز فایلی Import نشده است.</p> : null}
                    </div>
                    <nav aria-label="صفحه‌بندی Import" className="flex flex-wrap gap-2 p-4">{imports.links.map((link, index) => link.url ? <a key={index} href={link.url} aria-current={link.active ? 'page' : undefined} className="rounded-md border px-3 py-2 text-xs">{link.label.replace(/<[^>]*>/g, '')}</a> : <span key={index} className="rounded-md border px-3 py-2 text-xs text-muted-foreground">{link.label.replace(/<[^>]*>/g, '')}</span>)}</nav>
                </section>

                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b p-4"><h2 className="font-semibold">تاریخچه خروجی‌ها</h2></div>
                    <div className="divide-y">
                        {exports.data.map((item) => (
                            <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 p-4">
                                <div><p className="font-medium">{resources[item.resource_key]?.label ?? item.resource_key}</p><p className="text-xs text-muted-foreground">{item.format.toUpperCase()} · {item.created_at}</p></div>
                                <div className="text-sm">{statusLabel[item.status] ?? item.status} · {item.rows_exported.toLocaleString('fa-IR')} ردیف</div>
                            </div>
                        ))}
                        {!exports.data.length ? <p className="p-8 text-center text-sm text-muted-foreground">هنوز خروجی‌ای ساخته نشده است.</p> : null}
                    </div>
                </section>
            </main>
        </>
    );
}
