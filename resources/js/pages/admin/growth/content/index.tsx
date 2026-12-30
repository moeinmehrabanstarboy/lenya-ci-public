import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { useState } from 'react';

type Section = {
    eyebrow?: string;
    title?: string;
    body?: string;
    media_asset_id?: number | null;
    items?: { title: string; body: string }[];
};

type LandingPage = {
    id: number;
    slug: string;
    title: string;
    meta_title: string | null;
    meta_description: string | null;
    sections: Section[];
    status: string;
    published_at: string | null;
    industry: string | null;
    versions_count: number;
    editing_content: {
        title: string;
        meta_title: string | null;
        meta_description: string | null;
        sections: Section[];
        status: string;
    };
    working_version_id: number | null;
    working_review_status: 'draft' | 'pending' | 'rejected' | null;
    working_submitted_by: number | null;
    working_can_review: boolean;
    seo_report: SeoReport;
    editing_seo_report: SeoReport;
};

type ContentVersion = {
    id: number;
    version_number: number;
    snapshot: {
        title: string;
        status: string;
        sections?: Section[];
        meta_title?: string | null;
        meta_description?: string | null;
    };
    editor: string | null;
    change_note: string | null;
    created_at: string | null;
    review_status: 'draft' | 'pending' | 'approved' | 'rejected';
    submitted_by: number | null;
    can_review: boolean;
    submitted_at: string | null;
    reviewed_by: number | null;
    reviewed_at: string | null;
    review_note: string | null;
};

type MediaAssetOption = {
    id: number;
    original_name: string;
    mime_type: string;
    alt_text: string | null;
    preview_url: string;
};
type SeoCheck = {
    key: string;
    label: string;
    status: 'good' | 'warning' | 'attention' | 'not_applicable';
    message: string;
    value: string | number | null;
};

type SeoReport = { score: number; checks: SeoCheck[]; notice: string };

type ContentSnapshot = {
    title: string;
    meta_title?: string | null;
    meta_description?: string | null;
    sections?: Section[];
    status: string;
    published_at?: string | null;
};
type Props = {
    pages: { data: LandingPage[]; total: number };
    mediaAssets: MediaAssetOption[];
};

function SeoReportPanel({
    report,
    label,
}: {
    report: SeoReport;
    label: string;
}) {
    const statusLabels: Record<SeoCheck['status'], string> = {
        good: 'مناسب',
        warning: 'نیازمند بازبینی',
        attention: 'نیاز به اصلاح',
        not_applicable: 'قابل اعمال نیست',
    };
    const statusClasses: Record<SeoCheck['status'], string> = {
        good: 'text-emerald-700',
        warning: 'text-amber-800 dark:text-amber-300',
        attention: 'text-rose-700',
        not_applicable: 'text-muted-foreground',
    };

    return (
        <section className="mt-4 rounded-xl border bg-muted/30 p-3">
            <div className="flex items-center justify-between gap-3">
                <span className="text-sm font-bold">{label}</span>
                <strong className="text-sm tabular-nums">
                    {report.score.toLocaleString('fa-IR')} از ۱۰۰
                </strong>
            </div>
            <details className="mt-2">
                <summary className="cursor-pointer text-xs font-semibold text-muted-foreground">
                    مشاهده جزئیات بررسی
                </summary>
                <ul className="mt-3 space-y-2">
                    {report.checks.map((check) => (
                        <li
                            key={check.key}
                            className="flex flex-wrap justify-between gap-2 text-xs"
                        >
                            <span>
                                {check.label}: {check.message}
                            </span>
                            <strong className={statusClasses[check.status]}>
                                {statusLabels[check.status]}
                            </strong>
                        </li>
                    ))}
                </ul>
                <p className="mt-3 text-xs leading-6 text-muted-foreground">
                    {report.notice}
                </p>
            </details>
        </section>
    );
}

function ContentSnapshotPanel({
    label,
    snapshot,
    mediaAssets,
}: {
    label: string;
    snapshot: ContentSnapshot;
    mediaAssets: MediaAssetOption[];
}) {
    return (
        <article className="min-w-0 rounded-xl border p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="font-black">{label}</h3>
                <span className="rounded-full bg-muted px-3 py-1 text-xs">
                    {snapshot.status === 'published' ? 'منتشرشده' : 'پیش‌نویس'}
                </span>
            </div>
            <dl className="mt-4 space-y-3 text-sm">
                <div>
                    <dt className="text-xs text-muted-foreground">
                        عنوان صفحه
                    </dt>
                    <dd className="mt-1 font-bold break-words">
                        {snapshot.title || 'ثبت نشده'}
                    </dd>
                </div>
                <div>
                    <dt className="text-xs text-muted-foreground">
                        Meta Title
                    </dt>
                    <dd className="mt-1 break-words">
                        {snapshot.meta_title ||
                            'عنوان صفحه به‌عنوان جایگزین استفاده می‌شود.'}
                    </dd>
                </div>
                <div>
                    <dt className="text-xs text-muted-foreground">
                        Meta Description
                    </dt>
                    <dd className="mt-1 leading-7 break-words whitespace-pre-line">
                        {snapshot.meta_description || 'ثبت نشده'}
                    </dd>
                </div>
            </dl>
            <div className="mt-4 space-y-3">
                <h4 className="text-xs font-bold text-muted-foreground">
                    ساختار بخش‌ها
                </h4>
                {(snapshot.sections ?? []).map((section, index) => {
                    const asset = mediaAssets.find(
                        (item) => item.id === section.media_asset_id,
                    );
                    return (
                        <section
                            key={index}
                            className="rounded-lg bg-muted/40 p-3"
                        >
                            <p className="text-sm font-bold">
                                {section.title ||
                                    section.eyebrow ||
                                    'بخش بدون عنوان'}
                            </p>
                            {section.body && (
                                <p className="mt-2 text-xs leading-6 whitespace-pre-line text-muted-foreground">
                                    {section.body}
                                </p>
                            )}
                            {asset && (
                                <div className="mt-3 flex items-center gap-3">
                                    <img
                                        src={asset.preview_url}
                                        alt={
                                            asset.alt_text ||
                                            asset.original_name
                                        }
                                        className="size-12 rounded-lg border object-cover"
                                    />
                                    <div className="min-w-0">
                                        <p className="truncate text-xs font-semibold">
                                            {asset.original_name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {asset.alt_text ||
                                                'متن جایگزین ثبت نشده'}
                                        </p>
                                    </div>
                                </div>
                            )}
                            {section.items?.length ? (
                                <ul className="mt-2 space-y-1">
                                    {section.items.map((item, itemIndex) => (
                                        <li
                                            key={itemIndex}
                                            className="text-xs leading-6"
                                        >
                                            <strong>{item.title}</strong>:{' '}
                                            {item.body}
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                        </section>
                    );
                })}
            </div>
        </article>
    );
}

export default function GrowthContent({ pages, mediaAssets }: Props) {
    const [selected, setSelected] = useState<LandingPage | null>(null);
    const [sectionsJson, setSectionsJson] = useState('');
    const [jsonError, setJsonError] = useState('');
    const [versionHistory, setVersionHistory] = useState<
        ContentVersion[] | null
    >(null);
    const [versionHistoryPage, setVersionHistoryPage] = useState<number | null>(
        null,
    );
    const [versionError, setVersionError] = useState('');
    const [historyLoading, setHistoryLoading] = useState(false);
    const [currentSnapshot, setCurrentSnapshot] =
        useState<ContentSnapshot | null>(null);
    const [comparisonVersionId, setComparisonVersionId] = useState<
        number | null
    >(null);
    const [historyMediaAssets, setHistoryMediaAssets] = useState<
        MediaAssetOption[]
    >([]);
    const form = useForm({
        title: '',
        meta_title: '',
        meta_description: '',
        sections: [] as Section[],
        status: 'draft',
    });

    const parsedSections = (() => {
        try {
            const value = JSON.parse(sectionsJson) as Section[];
            return Array.isArray(value) ? value : [];
        } catch {
            return [];
        }
    })();

    function setSectionMedia(sectionIndex: number, mediaId: string) {
        try {
            const sections = JSON.parse(sectionsJson) as Section[];
            if (!Array.isArray(sections) || !sections[sectionIndex]) {
                throw new Error('Invalid sections');
            }

            sections[sectionIndex] = {
                ...sections[sectionIndex],
                media_asset_id: mediaId ? Number(mediaId) : null,
            };
            setSectionsJson(JSON.stringify(sections, null, 2));
            setJsonError('');
        } catch {
            setJsonError(
                'ابتدا ساختار JSON بخش‌ها را اصلاح کنید؛ سپس رسانه را انتخاب کنید.',
            );
        }
    }

    async function showVersions(page: LandingPage) {
        setVersionHistoryPage(page.id);
        setVersionHistory([]);
        setCurrentSnapshot(null);
        setComparisonVersionId(null);
        setHistoryMediaAssets([]);
        setVersionError('');
        setHistoryLoading(true);

        try {
            const response = await fetch(
                '/admin/growth/content/' + page.id + '/versions',
                {
                    headers: { Accept: 'application/json' },
                },
            );

            if (!response.ok) {
                throw new Error('history_unavailable');
            }

            const data = (await response.json()) as {
                versions: ContentVersion[];
                current_snapshot: ContentSnapshot;
                media_assets: MediaAssetOption[];
            };
            setVersionHistory(data.versions);
            setCurrentSnapshot(data.current_snapshot);
            setHistoryMediaAssets(data.media_assets ?? []);
        } catch {
            setVersionHistory([]);
            setVersionError('دریافت تاریخچه نسخه‌ها ناموفق بود.');
        } finally {
            setHistoryLoading(false);
        }
    }

    function closeHistory() {
        setVersionHistory(null);
        setVersionHistoryPage(null);
        setVersionError('');
        setCurrentSnapshot(null);
        setComparisonVersionId(null);
        setHistoryMediaAssets([]);
    }

    function edit(page: LandingPage) {
        const draft = page.editing_content;
        setSelected(page);
        form.setData({
            title: draft.title,
            meta_title: draft.meta_title ?? '',
            meta_description: draft.meta_description ?? '',
            sections: draft.sections,
            status: draft.status,
        });
        setSectionsJson(JSON.stringify(draft.sections, null, 2));
        setJsonError('');
        form.clearErrors();
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();

        if (!selected) {
            return;
        }

        try {
            const sections = JSON.parse(sectionsJson) as Section[];

            if (!Array.isArray(sections)) {
                throw new Error('Invalid sections');
            }

            form.setData('sections', sections);
            setJsonError('');
            form.patch('/admin/growth/content/' + selected.id, {
                preserveScroll: true,
                onSuccess: () => setSelected(null),
            });
        } catch {
            setJsonError('ساختار محتوا معتبر نیست؛ آرایه JSON را بررسی کنید.');
        }
    }

    function submitVersion(pageId: number, versionId: number) {
        if (!window.confirm('این نسخه برای بررسی مدیر دوم ارسال شود؟')) {
            return;
        }

        router.post(
            '/admin/growth/content/' +
                pageId +
                '/versions/' +
                versionId +
                '/submit',
            {},
            {
                preserveScroll: true,
            },
        );
    }

    function reviewVersion(
        pageId: number,
        versionId: number,
        decision: 'approve' | 'reject',
    ) {
        const reviewNote =
            decision === 'reject'
                ? window.prompt('دلیل رد نسخه را بنویسید:')
                : '';

        if (decision === 'reject' && !reviewNote?.trim()) {
            return;
        }

        const confirmed =
            decision === 'approve'
                ? window.confirm('نسخه تأیید و محتوای عمومی به‌روزرسانی شود؟')
                : true;

        if (!confirmed) {
            return;
        }

        router.patch(
            '/admin/growth/content/' +
                pageId +
                '/versions/' +
                versionId +
                '/review',
            {
                decision,
                review_note: reviewNote || undefined,
            },
            {
                preserveScroll: true,
            },
        );
    }

    function restoreVersion(pageId: number, versionId: number) {
        const confirmed = window.confirm(
            'این نسخه به‌صورت پیش‌نویس بازیابی می‌شود و انتشار عمومی نخواهد شد. ادامه می‌دهید؟',
        );

        if (!confirmed) {
            return;
        }

        router.post(
            '/admin/growth/content/' +
                pageId +
                '/versions/' +
                versionId +
                '/restore',
            {},
            {
                preserveScroll: true,
                onSuccess: closeHistory,
            },
        );
    }

    const comparisonVersion =
        versionHistory?.find((version) => version.id === comparisonVersionId) ??
        null;

    return (
        <>
            <Head title="مدیریت محتوای بازاریابی | Lenya Growth" />

            <div
                dir="rtl"
                className="admin-growth-page admin-growth-page--content space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                                    title={<>استودیوی محتوای بازاریابی</>}
                                    description={<>ویرایش عنوان، SEO، بخش‌های صفحه و پیش‌نمایش پیش از
                                            انتشار.</>}
                                    backAction={<>
                                        <Link
                                            href="/admin/growth"
                                            className="rounded-lg border px-4 py-2 text-sm"
                                        >
                                            بازگشت به داشبورد
                                        </Link>
                                    </>}
                                    eyebrow={<>LENYA GROWTH / CONTENT STUDIO</>}
                                    dataTourTarget="admin-growth-content-overview"
                                    actions={<>
                                        <div className="flex flex-wrap gap-2">
                                        <Link
                                            href="/admin/growth/media"
                                            className="rounded-lg border px-4 py-2 text-sm"
                                        >
                                            کتابخانه رسانه
                                        </Link>
                                        
                                    </div>
                                    </>}
                                ></PageContextHeader>

                <section
                    className="grid gap-3 md:grid-cols-2 xl:grid-cols-3"
                    data-lenya-tour-target="admin-growth-content-pages"
                >
                    {pages.data.map((page) => (
                        <article
                            key={page.id}
                            className="rounded-2xl border bg-card p-5"
                        >
                            <div className="flex items-center justify-between gap-3">
                                <span className="text-xs font-bold text-emerald-700 dark:text-emerald-300">
                                    {page.industry ?? 'بدون صنعت'}
                                </span>
                                <span className="rounded-full bg-muted px-3 py-1 text-xs">
                                    {page.status === 'published'
                                        ? 'منتشرشده'
                                        : 'پیش‌نویس'}
                                </span>
                            </div>
                            <h2 className="mt-3 text-lg font-black">
                                {page.title}
                            </h2>
                            <p
                                className="mt-2 text-xs text-muted-foreground"
                                dir="ltr"
                            >
                                /solutions/{page.slug}
                            </p>
                            <p className="mt-3 line-clamp-2 text-sm leading-7 text-muted-foreground">
                                {page.meta_description}
                            </p>
                            <p className="mt-3 text-xs text-muted-foreground">
                                {page.versions_count.toLocaleString('fa-IR')}{' '}
                                نسخه ذخیره‌شده
                            </p>
                            <SeoReportPanel
                                report={page.editing_seo_report}
                                label="ارزیابی نسخه کاری"
                            />
                            {page.status === 'published' && (
                                <SeoReportPanel
                                    report={page.seo_report}
                                    label="ارزیابی نسخه منتشرشده"
                                />
                            )}

                            {page.working_review_status && (
                                <p className="mt-2 text-xs font-semibold text-amber-800 dark:text-amber-300">
                                    {page.working_review_status === 'pending'
                                        ? 'نسخه‌ای در انتظار تأیید مدیر دوم است'
                                        : page.working_review_status ===
                                            'rejected'
                                          ? 'آخرین نسخه رد شده و آماده اصلاح است'
                                          : 'پیش‌نویس ذخیره‌شده؛ هنوز ارسال نشده است'}
                                </p>
                            )}

                            <div className="mt-5 flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    data-lenya-tour-target="admin-growth-content-edit"
                                    onClick={() => edit(page)}
                                    className="flex-1 rounded-lg bg-primary px-4 py-2 text-sm font-bold text-primary-foreground"
                                >
                                    ویرایش محتوا
                                </button>

                                {page.working_version_id &&
                                    page.working_review_status === 'draft' && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                submitVersion(
                                                    page.id,
                                                    page.working_version_id!,
                                                )
                                            }
                                            className="rounded-lg border px-3 py-2 text-xs font-bold"
                                        >
                                            ارسال برای تأیید
                                        </button>
                                    )}

                                {page.working_version_id &&
                                    page.working_review_status === 'pending' &&
                                    page.working_can_review && (
                                        <>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    reviewVersion(
                                                        page.id,
                                                        page.working_version_id!,
                                                        'approve',
                                                    )
                                                }
                                                className="rounded-lg border px-3 py-2 text-xs font-bold"
                                            >
                                                تأیید و انتشار
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    reviewVersion(
                                                        page.id,
                                                        page.working_version_id!,
                                                        'reject',
                                                    )
                                                }
                                                className="rounded-lg border px-3 py-2 text-xs"
                                            >
                                                رد نسخه
                                            </button>
                                        </>
                                    )}

                                {page.working_version_id &&
                                    page.working_review_status === 'pending' &&
                                    !page.working_can_review && (
                                        <span className="basis-full text-xs text-muted-foreground">
                                            این نسخه باید توسط مدیر مستقلی غیر
                                            از ویرایشگر و ارسال‌کننده بررسی شود.
                                        </span>
                                    )}
                                <button
                                    type="button"
                                    onClick={() => showVersions(page)}
                                    className="rounded-lg border px-3 py-2 text-sm"
                                >
                                    تاریخچه
                                </button>
                                <a
                                    href={
                                        '/admin/growth/content/' +
                                        page.id +
                                        '/preview'
                                    }
                                    target="_blank"
                                    rel="noreferrer"
                                    className="rounded-lg border px-3 py-2 text-sm"
                                >
                                    پیش‌نمایش
                                </a>
                                {page.status === 'published' && (
                                    <>
                                        <a
                                            href={
                                                '/admin/growth/content/' +
                                                page.id +
                                                '/artifacts/poster'
                                            }
                                            target="_blank"
                                            rel="noreferrer"
                                            className="rounded-lg border px-3 py-2 text-sm"
                                        >
                                            ساخت پوستر
                                        </a>
                                        <a
                                            href={
                                                '/admin/growth/content/' +
                                                page.id +
                                                '/artifacts/catalog'
                                            }
                                            target="_blank"
                                            rel="noreferrer"
                                            className="rounded-lg border px-3 py-2 text-sm"
                                        >
                                            ساخت کاتالوگ
                                        </a>
                                    </>
                                )}
                            </div>
                        </article>
                    ))}
                </section>

                {versionHistory !== null && (
                    <section className="rounded-2xl border bg-card p-5">
                        <div className="flex items-center justify-between">
                            <h2 className="font-black">
                                تاریخچه نسخه‌های محتوا
                            </h2>
                            <button
                                type="button"
                                onClick={closeHistory}
                                className="text-sm text-muted-foreground"
                            >
                                بستن
                            </button>
                        </div>

                        {versionError && (
                            <p
                                role="alert"
                                className="mt-3 text-sm text-rose-600"
                            >
                                {versionError}
                            </p>
                        )}
                        {historyLoading && (
                            <p className="mt-3 text-sm text-muted-foreground">
                                در حال دریافت تاریخچه…
                            </p>
                        )}

                        {comparisonVersion && currentSnapshot && (
                            <section className="mt-4 space-y-3 rounded-xl border p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <h3 className="font-black">
                                            مقایسه نسخه{' '}
                                            {comparisonVersion.version_number.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            با محتوای فعلی
                                        </h3>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            محتوای فعلی در سمت راست و نسخه
                                            انتخاب‌شده در سمت چپ نمایش داده
                                            می‌شود.
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setComparisonVersionId(null)
                                        }
                                        className="rounded-lg border px-3 py-2 text-xs"
                                    >
                                        بستن مقایسه
                                    </button>
                                </div>
                                <div className="grid gap-4 xl:grid-cols-2">
                                    <ContentSnapshotPanel
                                        label={
                                            currentSnapshot.status ===
                                            'published'
                                                ? 'محتوای فعلی منتشرشده'
                                                : 'محتوای فعلی ذخیره‌شده'
                                        }
                                        snapshot={currentSnapshot}
                                        mediaAssets={historyMediaAssets}
                                    />
                                    <ContentSnapshotPanel
                                        label={
                                            'نسخه پیشنهادی ' +
                                            comparisonVersion.version_number.toLocaleString(
                                                'fa-IR',
                                            )
                                        }
                                        snapshot={comparisonVersion.snapshot}
                                        mediaAssets={historyMediaAssets}
                                    />
                                </div>
                            </section>
                        )}

                        <div className="mt-4 space-y-2">
                            {versionHistory.map((version) => (
                                <article
                                    key={version.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3"
                                >
                                    <div>
                                        <div className="flex flex-wrap justify-between gap-2">
                                            <strong>
                                                نسخه{' '}
                                                {version.version_number.toLocaleString(
                                                    'fa-IR',
                                                )}{' '}
                                                — {version.snapshot.title}
                                            </strong>
                                            <span className="text-xs text-muted-foreground">
                                                {version.created_at
                                                    ? new Date(
                                                          version.created_at,
                                                      ).toLocaleString('fa-IR')
                                                    : ''}
                                            </span>
                                        </div>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            ویرایشگر:{' '}
                                            {version.editor ?? 'کاربر حذف‌شده'} ·{' '}
                                            {version.change_note ??
                                                'بدون توضیح'}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            وضعیت بررسی:{' '}
                                            {version.review_status ===
                                            'approved'
                                                ? 'تأییدشده'
                                                : version.review_status ===
                                                    'pending'
                                                  ? 'در انتظار بررسی'
                                                  : version.review_status ===
                                                      'rejected'
                                                    ? 'ردشده'
                                                    : 'پیش‌نویس'}
                                            {version.review_note
                                                ? ' · ' + version.review_note
                                                : ''}
                                        </p>
                                    </div>

                                    <div className="flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setComparisonVersionId(
                                                    version.id,
                                                )
                                            }
                                            className="rounded-lg border px-3 py-2 text-xs font-bold"
                                        >
                                            مقایسه با نسخه فعلی
                                        </button>
                                        {(version.review_status === 'draft' ||
                                            version.review_status ===
                                                'rejected') && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    versionHistoryPage !==
                                                        null &&
                                                    submitVersion(
                                                        versionHistoryPage,
                                                        version.id,
                                                    )
                                                }
                                                className="rounded-lg border px-3 py-2 text-xs font-bold"
                                            >
                                                ارسال برای تأیید
                                            </button>
                                        )}

                                        {version.review_status === 'pending' &&
                                            version.can_review &&
                                            versionHistoryPage !== null && (
                                                <>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            reviewVersion(
                                                                versionHistoryPage,
                                                                version.id,
                                                                'approve',
                                                            )
                                                        }
                                                        className="rounded-lg border px-3 py-2 text-xs font-bold"
                                                    >
                                                        تأیید
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            reviewVersion(
                                                                versionHistoryPage,
                                                                version.id,
                                                                'reject',
                                                            )
                                                        }
                                                        className="rounded-lg border px-3 py-2 text-xs"
                                                    >
                                                        رد
                                                    </button>
                                                </>
                                            )}

                                        {version.review_status === 'pending' &&
                                            !version.can_review && (
                                                <span className="basis-full text-xs text-muted-foreground">
                                                    این نسخه باید توسط مدیر
                                                    مستقلی غیر از ویرایشگر و
                                                    ارسال‌کننده بررسی شود.
                                                </span>
                                            )}
                                        <button
                                            type="button"
                                            onClick={() =>
                                                versionHistoryPage !== null &&
                                                restoreVersion(
                                                    versionHistoryPage,
                                                    version.id,
                                                )
                                            }
                                            className="rounded-lg border px-3 py-2 text-xs font-bold"
                                        >
                                            بازیابی به‌صورت پیش‌نویس
                                        </button>
                                    </div>
                                </article>
                            ))}

                            {versionHistory.length === 0 &&
                                !historyLoading &&
                                !versionError && (
                                    <p className="text-sm text-muted-foreground">
                                        نسخه‌ای برای این صفحه ثبت نشده است.
                                    </p>
                                )}
                        </div>
                    </section>
                )}

                {selected && (
                    <form
                        onSubmit={submit}
                        className="space-y-4 rounded-2xl border bg-card p-5 sm:p-7"
                    >
                        <div className="flex items-center justify-between">
                            <div>
                                <p className="text-xs font-bold text-emerald-700 dark:text-emerald-300">
                                    {selected.industry}
                                </p>
                                <h2 className="mt-1 text-xl font-black">
                                    ویرایش صفحه: {selected.title}
                                </h2>
                            </div>
                            <button
                                type="button"
                                onClick={() => setSelected(null)}
                                className="text-sm text-muted-foreground"
                            >
                                بستن
                            </button>
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
                            <label className="grid gap-1 text-sm">
                                عنوان صفحه
                                <input
                                    value={form.data.title}
                                    onChange={(event) =>
                                        form.setData(
                                            'title',
                                            event.target.value,
                                        )
                                    }
                                    className="h-11 rounded-lg border bg-background px-3"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                وضعیت انتشار در صورت تأیید
                                <select
                                    value={form.data.status}
                                    onChange={(event) =>
                                        form.setData(
                                            'status',
                                            event.target.value,
                                        )
                                    }
                                    className="h-11 rounded-lg border bg-background px-3"
                                >
                                    <option value="draft">پیش‌نویس</option>
                                    <option value="published">
                                        انتشار عمومی پس از تأیید مدیر دوم
                                    </option>
                                </select>
                            </label>
                            <label className="grid gap-1 text-sm">
                                Meta Title
                                <input
                                    value={form.data.meta_title}
                                    onChange={(event) =>
                                        form.setData(
                                            'meta_title',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={180}
                                    className="h-11 rounded-lg border bg-background px-3"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                Meta Description
                                <textarea
                                    rows={2}
                                    value={form.data.meta_description}
                                    onChange={(event) =>
                                        form.setData(
                                            'meta_description',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={320}
                                    className="rounded-lg border bg-background p-3"
                                />
                            </label>
                        </div>

                        <label className="grid gap-2 text-sm">
                            ساختار بخش‌های صفحه (JSON)
                            <textarea
                                dir="ltr"
                                spellCheck={false}
                                rows={22}
                                value={sectionsJson}
                                onChange={(event) =>
                                    setSectionsJson(event.target.value)
                                }
                                className="rounded-xl border bg-slate-950 p-4 font-mono text-xs leading-6 text-emerald-100"
                            />
                            <span className="text-xs text-muted-foreground">
                                هر بخش می‌تواند eyebrow، title، body و items شامل
                                title و body داشته باشد.
                            </span>
                        </label>

                        <section className="space-y-3 rounded-xl border p-4">
                            <div>
                                <h3 className="font-bold">
                                    اتصال تصویر به بخش‌های صفحه
                                </h3>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    تصویر انتخاب‌شده فقط پس از تأیید مدیر دوم و
                                    انتشار صفحه از مسیر عمومی قابل مشاهده می‌شود.
                                </p>
                            </div>
                            {parsedSections.map((section, index) => {
                                const selectedMedia = mediaAssets.find(
                                    (asset) =>
                                        asset.id === section.media_asset_id,
                                );
                                return (
                                    <div
                                        key={index}
                                        className="grid gap-3 rounded-lg bg-muted/40 p-3 sm:grid-cols-[1fr_2fr] sm:items-center"
                                    >
                                        <div className="min-w-0">
                                            <p className="text-sm font-semibold">
                                                بخش {index + 1}:{' '}
                                                {section.title ||
                                                    section.eyebrow ||
                                                    'بدون عنوان'}
                                            </p>
                                            {selectedMedia && (
                                                <p className="mt-1 truncate text-xs text-muted-foreground">
                                                    {
                                                        selectedMedia.original_name
                                                    }
                                                </p>
                                            )}
                                        </div>
                                        <div className="flex items-center gap-3">
                                            {selectedMedia && (
                                                <img
                                                    src={
                                                        selectedMedia.preview_url
                                                    }
                                                    alt={
                                                        selectedMedia.alt_text ||
                                                        selectedMedia.original_name
                                                    }
                                                    className="size-14 rounded-lg border object-cover"
                                                />
                                            )}
                                            <select
                                                aria-label={
                                                    'رسانه بخش ' + (index + 1)
                                                }
                                                value={
                                                    section.media_asset_id ?? ''
                                                }
                                                onChange={(event) =>
                                                    setSectionMedia(
                                                        index,
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 min-w-0 flex-1 rounded-lg border bg-background px-3 text-sm"
                                            >
                                                <option value="">
                                                    بدون تصویر
                                                </option>
                                                {mediaAssets.map((asset) => (
                                                    <option
                                                        key={asset.id}
                                                        value={asset.id}
                                                    >
                                                        {asset.original_name}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    </div>
                                );
                            })}
                            {mediaAssets.length === 0 && (
                                <p className="text-xs text-muted-foreground">
                                    ابتدا از کتابخانه رسانه یک تصویر بارگذاری
                                    کنید.
                                </p>
                            )}
                        </section>

                        {jsonError && (
                            <p role="alert" className="text-sm text-rose-600">
                                {jsonError}
                            </p>
                        )}
                        {Object.values(form.errors).length > 0 && (
                            <p className="text-sm text-rose-600">
                                {Object.values(form.errors).join(' · ')}
                            </p>
                        )}

                        <button
                            disabled={form.processing}
                            className="rounded-lg bg-primary px-6 py-3 font-bold text-primary-foreground"
                        >
                            {form.processing
                                ? 'در حال ذخیره…'
                                : 'ذخیره پیش‌نویس'}
                        </button>
                        <p className="text-xs text-muted-foreground">
                            ذخیره محتوا نسخه عمومی را تغییر نمی‌دهد. برای انتشار،
                            این نسخه را برای بررسی مدیر دوم ارسال کنید.
                        </p>
                    </form>
                )}
            </div>
        </>
    );
}
