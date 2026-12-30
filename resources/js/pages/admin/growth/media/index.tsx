import { Head, Link, router, useForm } from '@inertiajs/react';
import { formatPersianDate } from '@/lib/persian-calendar';
import MediaDropzone from '@/components/media/media-dropzone';

type MediaAsset = {
    id: number;
    original_name: string;
    mime_type: string;
    size_bytes: number;
    sha256: string;
    alt_text: string | null;
    caption: string | null;
    retention_until: string | null;
    created_at: string | null;
    creator: string | null;
    preview_url: string | null;
};
type PaginationLink = { url: string | null; label: string; active: boolean };
type Props = {
    assets: {
        data: MediaAsset[];
        links: PaginationLink[];
        current_page: number;
        last_page: number;
        total: number;
    };
    storageQuota: {
        limit_bytes: number;
        used_bytes: number;
        available_bytes: number;
        used_percent: number;
    };
};

function formatMiB(bytes: number): string {
    return (bytes / 1024 / 1024).toLocaleString('fa-IR', {
        maximumFractionDigits: 1,
    });
}

export default function GrowthMedia({ assets, storageQuota }: Props) {
    const form = useForm({
        files: [] as File[],
        alt_text: '',
        caption: '',
        retention_days: '365',
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        form.post('/admin/growth/media', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    function editMetadata(asset: MediaAsset) {
        const altText = window.prompt(
            'متن جایگزین (Alt):',
            asset.alt_text ?? '',
        );
        if (altText === null) return;
        const caption = window.prompt('توضیح رسانه:', asset.caption ?? '');
        if (caption === null) return;
        const retentionDays = window.prompt(
            'مهلت نگهداری از امروز (۳۰ تا ۷۳۰ روز):',
            '365',
        );
        if (retentionDays === null) return;
        const days = Number(retentionDays);
        if (!Number.isInteger(days) || days < 30 || days > 730) {
            window.alert('مهلت نگهداری باید بین ۳۰ تا ۷۳۰ روز باشد.');
            return;
        }

        router.patch(
            '/admin/growth/media/' + asset.id,
            {
                alt_text: altText,
                caption,
                retention_days: days,
            },
            { preserveScroll: true },
        );
    }

    function removeAsset(asset: MediaAsset) {
        if (
            !window.confirm(
                'رسانه «' + asset.original_name + '» و فایل خصوصی آن حذف شود؟',
            )
        )
            return;
        router.delete('/admin/growth/media/' + asset.id, {
            preserveScroll: true,
        });
    }

    return (
        <>
            <Head title="کتابخانه رسانه | Lenya Growth" />
            <div
                dir="rtl"
                className="admin-growth-page admin-growth-page--media space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header
                    className="admin-growth-page-header flex flex-wrap items-end justify-between gap-4"
                    data-lenya-tour-target="admin-growth-media-overview"
                >
                    <div>
                        <p className="text-sm font-bold text-emerald-600">
                            LENYA GROWTH / MEDIA
                        </p>
                        <h1 className="mt-2 text-3xl font-black">
                            کتابخانه رسانه
                        </h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            فایل‌های خصوصی، متادیتا، هش یکپارچگی و مهلت نگهداری.
                        </p>
                    </div>
                    <Link
                        href="/admin/growth/content"
                        className="rounded-lg border px-4 py-2 text-sm font-semibold"
                    >
                        بازگشت به استودیوی محتوا
                    </Link>
                </header>

                <section
                    aria-label="ظرفیت فضای بارگذاری سرور"
                    className="grid gap-3 rounded-2xl border bg-card p-5 sm:grid-cols-[1fr_auto]"
                >
                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-black">فضای بارگذاری سرور</h2>
                            <span className="text-sm font-bold tabular-nums">
                                {formatMiB(storageQuota.used_bytes)} از{' '}
                                {formatMiB(storageQuota.limit_bytes)} مگابایت
                            </span>
                        </div>
                        <div
                            role="progressbar"
                            aria-label="میزان مصرف فضای بارگذاری"
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-valuenow={storageQuota.used_percent}
                            className="h-2 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                className="h-full rounded-full bg-primary transition-[width]"
                                style={{
                                    width:
                                        String(
                                            Math.min(
                                                100,
                                                Math.max(
                                                    0,
                                                    storageQuota.used_percent,
                                                ),
                                            ),
                                        ) + '%',
                                }}
                            />
                        </div>
                        <p className="text-xs text-muted-foreground">
                            این سهمیه بین اسناد پروژه‌ها و رسانه‌های Growth مشترک
                            است.
                        </p>
                    </div>
                    <div className="self-center text-sm text-muted-foreground sm:text-left">
                        <span className="font-bold text-foreground">
                            {formatMiB(storageQuota.available_bytes)} مگابایت
                        </span>
                        <span className="mr-1">باقی‌مانده</span>
                    </div>
                </section>

                <form
                    onSubmit={submit}
                    data-lenya-tour-target="admin-growth-media-upload"
                    className="grid gap-4 rounded-2xl border bg-card p-5 md:grid-cols-2"
                >
                    <div className="md:col-span-2">
                        <h2 className="font-black">افزودن رسانه</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            JPG، PNG، WebP یا PDF تا ۱۰ مگابایت برای هر فایل؛
                            حداکثر ۱۰ فایل در هر نوبت، با ذخیره‌سازی خصوصی و بدون
                            URL عمومی.
                        </p>
                    </div>
                    <div className="md:col-span-2">
                        <MediaDropzone
                            title="افزودن رسانه به کتابخانه"
                            description="تصاویر و PDF را یک‌جا انتخاب کنید یا مستقیم داخل این کادر بکشید."
                            accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                            files={form.data.files}
                            onFilesChange={(files) =>
                                form.setData('files', files)
                            }
                            multiple
                            maxFiles={10}
                            maxFileSize={10 * 1024 * 1024}
                            disabled={form.processing}
                            uploading={form.processing}
                            progress={form.progress?.percentage ?? null}
                            error={
                                Object.entries(form.errors)
                                    .filter(
                                        ([field]) =>
                                            field === 'files' ||
                                            field.startsWith('files.'),
                                    )
                                    .map(([, message]) => message)[0] ?? null
                            }
                        />
                    </div>
                    <label className="grid gap-1 text-sm">
                        متن جایگزین (Alt)
                        <input
                            value={form.data.alt_text}
                            onChange={(event) =>
                                form.setData('alt_text', event.target.value)
                            }
                            maxLength={180}
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        مهلت نگهداری (روز)
                        <input
                            required
                            type="number"
                            min="30"
                            max="730"
                            value={form.data.retention_days}
                            onChange={(event) =>
                                form.setData(
                                    'retention_days',
                                    event.target.value,
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid gap-1 text-sm md:col-span-2">
                        توضیح
                        <textarea
                            value={form.data.caption}
                            onChange={(event) =>
                                form.setData('caption', event.target.value)
                            }
                            maxLength={1000}
                            rows={2}
                            className="rounded-lg border bg-background p-3"
                        />
                    </label>
                    <div className="md:col-span-2">
                        <button
                            disabled={
                                form.processing || form.data.files.length === 0
                            }
                            className="rounded-lg bg-primary px-6 py-3 font-bold text-primary-foreground disabled:opacity-40"
                        >
                            ذخیره خصوصی رسانه‌های انتخاب‌شده
                        </button>
                    </div>
                </form>

                <section
                    className="space-y-4"
                    data-lenya-tour-target="admin-growth-media-library"
                >
                    <div className="flex items-center justify-between">
                        <h2 className="font-black">رسانه‌های ثبت‌شده</h2>
                        <span className="text-sm text-muted-foreground">
                            {assets.total.toLocaleString('fa-IR')} فایل
                        </span>
                    </div>
                    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {assets.data.map((asset) => (
                            <article
                                key={asset.id}
                                className="space-y-3 rounded-2xl border bg-card p-4"
                            >
                                {asset.preview_url && (
                                    <img
                                        src={asset.preview_url}
                                        alt={
                                            asset.alt_text ||
                                            asset.original_name
                                        }
                                        loading="lazy"
                                        decoding="async"
                                        referrerPolicy="no-referrer"
                                        className="max-h-44 w-full rounded-xl border bg-muted object-contain"
                                    />
                                )}
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="font-bold break-all">
                                            {asset.original_name}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {asset.mime_type} ·{' '}
                                            {(
                                                asset.size_bytes /
                                                1024 /
                                                1024
                                            ).toLocaleString('fa-IR', {
                                                maximumFractionDigits: 2,
                                            })}{' '}
                                            مگابایت
                                        </p>
                                    </div>
                                    <span className="shrink-0 rounded-lg bg-muted px-2 py-1 text-xs">
                                        {asset.mime_type === 'application/pdf'
                                            ? 'PDF'
                                            : 'IMAGE'}
                                    </span>
                                </div>
                                <div className="space-y-1 text-xs text-muted-foreground">
                                    <p className="break-all">
                                        SHA-256: {asset.sha256}
                                    </p>
                                    <p>Alt: {asset.alt_text || 'ثبت نشده'}</p>
                                    <p>
                                        نگهداری تا:{' '}
                                        {asset.retention_until
                                            ? formatPersianDate(
                                                  asset.retention_until,
                                              )
                                            : 'بدون مهلت'}
                                    </p>
                                    <p>ثبت‌کننده: {asset.creator || '—'}</p>
                                </div>
                                {asset.caption && (
                                    <p className="text-sm">{asset.caption}</p>
                                )}
                                <div className="flex flex-wrap gap-2 border-t pt-3">
                                    <a
                                        href={
                                            '/admin/growth/media/' +
                                            asset.id +
                                            '/download'
                                        }
                                        download
                                        className="rounded-lg border px-3 py-2 text-xs font-semibold"
                                    >
                                        دریافت امن
                                    </a>
                                    <button
                                        type="button"
                                        onClick={() => editMetadata(asset)}
                                        className="rounded-lg border px-3 py-2 text-xs font-semibold"
                                    >
                                        ویرایش اطلاعات
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => removeAsset(asset)}
                                        className="rounded-lg border border-rose-500/30 px-3 py-2 text-xs font-semibold text-rose-700 dark:text-rose-400"
                                    >
                                        حذف
                                    </button>
                                </div>
                            </article>
                        ))}
                        {assets.data.length === 0 && (
                            <p className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground md:col-span-2 xl:col-span-3">
                                هنوز رسانه‌ای ثبت نشده است.
                            </p>
                        )}
                    </div>
                    {assets.last_page > 1 && (
                        <nav
                            aria-label="صفحه‌بندی رسانه"
                            className="flex flex-wrap items-center justify-center gap-2"
                        >
                            {assets.links.map((link, index) =>
                                link.url ? (
                                    <Link
                                        key={index}
                                        href={link.url}
                                        className={
                                            'rounded-lg border px-3 py-2 text-sm ' +
                                            (link.active
                                                ? 'bg-primary text-primary-foreground'
                                                : '')
                                        }
                                    >
                                        {link.label
                                            .replace('&laquo;', '‹')
                                            .replace('&raquo;', '›')}
                                    </Link>
                                ) : (
                                    <span
                                        key={index}
                                        className="rounded-lg border px-3 py-2 text-sm opacity-40"
                                    >
                                        {link.label
                                            .replace('&laquo;', '‹')
                                            .replace('&raquo;', '›')}
                                    </span>
                                ),
                            )}
                        </nav>
                    )}
                </section>
            </div>
        </>
    );
}
