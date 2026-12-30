import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import {
    ArrowDownLeft,
    ArrowUpRight,
    BookOpen,
    CalendarClock,
    Check,
    ChevronDown,
    Code2,
    Copy,
    Eye,
    FileText,
    History,
    ImagePlus,
    Italic,
    Link2,
    List,
    ListOrdered,
    Minus,
    PenLine,
    Plus,
    Quote,
    Send,
    Sparkles,
    Star,
    Table2,
    Type,
    Upload,
    WandSparkles,
    Bold,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import MediaDropzone from '@/components/media/media-dropzone';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';

type ArticleStatus = 'draft' | 'published' | 'scheduled';
type MediaAsset = {
    id: number;
    original_name: string;
    mime_type: string;
    alt_text: string | null;
    caption: string | null;
    preview_url: string;
};
type Article = {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    body: string;
    category: string;
    tags: string[] | null;
    cover_image_url: string | null;
    cover_image_alt: string;
    cover_caption: string | null;
    cover_media_asset_id: number | null;
    cover_alt_text: string | null;
    seo_title: string | null;
    seo_description: string | null;
    social_title: string | null;
    social_description: string | null;
    canonical_url: string | null;
    is_featured: boolean;
    status: ArticleStatus;
    scheduled_at: string | null;
    published_at: string | null;
    updated_at: string;
    reading_minutes: number;
    revisions_count: number;
    author: { id: number; name: string } | null;
};
type Revision = {
    id: number;
    revision_number: number;
    created_at: string | null;
    editor: string | null;
    title: string | null;
};
type Props = {
    articles: {
        data: Article[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    mediaAssets: MediaAsset[];
    stats: {
        total: number;
        published: number;
        drafts: number;
        scheduled: number;
        featured: number;
    };
    filters: { search: string; status: 'all' | ArticleStatus };
    setupRequired: boolean;
};
type ArticleFormData = {
    title: string;
    slug: string;
    excerpt: string;
    body: string;
    category: string;
    tags: string;
    cover_media_asset_id: number | null;
    cover_alt_text: string;
    cover_caption: string;
    remove_cover_image: boolean;
    seo_title: string;
    seo_description: string;
    social_title: string;
    social_description: string;
    canonical_url: string;
    is_featured: boolean;
    status: ArticleStatus;
    scheduled_at: string;
};
type UploadedMedia = MediaAsset & { public_url: string };

function toLocalDateTimeInput(value: string | Date): string {
    const date = value instanceof Date ? value : new Date(value);
    const localDate = new Date(
        date.getTime() - date.getTimezoneOffset() * 60_000,
    );
    return localDate.toISOString().slice(0, 16);
}

const emptyForm: ArticleFormData = {
    title: '',
    slug: '',
    excerpt: '',
    body: '',
    category: 'عمومی',
    tags: '',
    cover_media_asset_id: null,
    cover_alt_text: '',
    cover_caption: '',
    remove_cover_image: false,
    seo_title: '',
    seo_description: '',
    social_title: '',
    social_description: '',
    canonical_url: '',
    is_featured: false,
    status: 'draft',
    scheduled_at: '',
};

function Metric({
    label,
    value,
    icon: Icon,
}: {
    label: string;
    value: number;
    icon: LucideIcon;
}) {
    return (
        <Card className="overflow-hidden">
            <CardContent className="flex items-center justify-between gap-3 p-4 sm:p-5">
                <div>
                    <p className="text-xs font-semibold text-muted-foreground">
                        {label}
                    </p>
                    <p className="mt-2 text-2xl font-black tabular-nums">
                        {value.toLocaleString('fa-IR')}
                    </p>
                </div>
                <span className="grid size-11 place-items-center rounded-2xl bg-primary/10 text-primary">
                    <Icon className="size-5" />
                </span>
            </CardContent>
        </Card>
    );
}

function MarkdownPreview({ value }: { value: string }) {
    return (
        <div className="min-h-64 w-full max-w-full min-w-0 space-y-3 overflow-hidden rounded-2xl bg-background p-4 text-sm leading-8 [overflow-wrap:anywhere] break-words">
            {value.trim() ? (
                value.split('\n').map((line, index) => {
                    if (!line.trim())
                        return <div key={index} className="h-1" />;
                    const image = line.match(
                        /^!\[([^\]]*)\]\((\S+?)(?:\s+"([^"]*)")?\)$/,
                    );
                    if (image) {
                        const previewUrl = image[2].replace(
                            /\/growth\/media\/(\d+)\/published-preview$/,
                            '/admin/growth/media/$1/preview',
                        );
                        return (
                            <figure key={index} className="space-y-2">
                                <img
                                    src={previewUrl}
                                    alt={image[1]}
                                    className="max-h-72 w-full max-w-full rounded-xl object-contain"
                                />
                                {image[3] && (
                                    <figcaption className="text-center text-xs text-muted-foreground">
                                        {image[3]}
                                    </figcaption>
                                )}
                            </figure>
                        );
                    }
                    if (line.startsWith('### '))
                        return (
                            <h3 key={index} className="text-base font-black">
                                {line.slice(4)}
                            </h3>
                        );
                    if (line.startsWith('## '))
                        return (
                            <h2 key={index} className="text-lg font-black">
                                {line.slice(3)}
                            </h2>
                        );
                    if (line.startsWith('# '))
                        return (
                            <h1 key={index} className="text-xl font-black">
                                {line.slice(2)}
                            </h1>
                        );
                    if (line.startsWith('> '))
                        return (
                            <blockquote
                                key={index}
                                className="border-r-2 border-primary pr-3 text-muted-foreground"
                            >
                                {line.slice(2)}
                            </blockquote>
                        );
                    if (line.startsWith('|'))
                        return (
                            <div
                                key={index}
                                className="overflow-hidden rounded-lg border px-3 py-1 font-mono text-xs"
                            >
                                {line}
                            </div>
                        );
                    if (/^(-{3,}|\*{3,})$/.test(line.trim()))
                        return <hr key={index} className="border-border" />;
                    if (/^(\d+\.|-|\*)\s/.test(line))
                        return (
                            <p
                                key={index}
                                className="pr-3 before:ml-2 before:text-primary before:content-['•']"
                            >
                                {line.replace(/^(\d+\.|-|\*)\s/, '')}
                            </p>
                        );
                    return (
                        <p key={index} className="text-muted-foreground">
                            {line}
                        </p>
                    );
                })
            ) : (
                <div className="grid min-h-56 place-items-center text-center text-muted-foreground">
                    <div>
                        <BookOpen className="mx-auto mb-3 size-8 opacity-35" />
                        <p>پیش‌نمایش مقاله اینجا نمایش داده می‌شود.</p>
                    </div>
                </div>
            )}
        </div>
    );
}

export default function AdminArticlesIndex({
    articles,
    mediaAssets: initialMediaAssets,
    stats,
    filters,
    setupRequired,
}: Props) {
    const form = useForm<ArticleFormData>(emptyForm);
    const [mediaAssets, setMediaAssets] = useState(initialMediaAssets);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [existingCoverUrl, setExistingCoverUrl] = useState<string | null>(
        null,
    );
    const [previewOpen, setPreviewOpen] = useState(true);
    const [isUploading, setIsUploading] = useState(false);
    const [uploadError, setUploadError] = useState<string | null>(null);
    const [pendingInlineFiles, setPendingInlineFiles] = useState<File[]>([]);
    const [pendingCoverFiles, setPendingCoverFiles] = useState<File[]>([]);
    const [inlineUploadProgress, setInlineUploadProgress] = useState<
        number | null
    >(null);
    const [historyArticle, setHistoryArticle] = useState<number | null>(null);
    const [historyItems, setHistoryItems] = useState<Revision[]>([]);
    const [historyLoading, setHistoryLoading] = useState(false);
    const [mediaLibraryOpen, setMediaLibraryOpen] = useState(false);
    const [mediaQuery, setMediaQuery] = useState('');
    const [articleSearch, setArticleSearch] = useState(filters.search);
    const [articleStatus, setArticleStatus] = useState(filters.status);
    const [autoSaveState, setAutoSaveState] = useState<
        'idle' | 'saving' | 'saved' | 'error'
    >('idle');
    const [lastAutoSavedAt, setLastAutoSavedAt] = useState<string | null>(null);
    const lastAutoSavedDraft = useRef<string | null>(null);
    const bodyRef = useRef<HTMLTextAreaElement>(null);

    useEffect(() => {
        if (
            !editingId ||
            form.data.status !== 'draft' ||
            form.processing ||
            isUploading
        ) {
            return;
        }

        const snapshot = JSON.stringify(form.data);
        if (lastAutoSavedDraft.current === snapshot) return;

        const readyToSave =
            form.data.title.trim().length >= 4 &&
            form.data.excerpt.trim().length >= 20 &&
            form.data.body.trim().length >= 60 &&
            form.data.category.trim().length > 0;
        if (!readyToSave) return;

        const controller = new AbortController();
        const timeout = window.setTimeout(async () => {
            setAutoSaveState('saving');
            try {
                const csrf =
                    document.querySelector<HTMLMetaElement>(
                        'meta[name="csrf-token"]',
                    )?.content ?? '';
                const response = await fetch(
                    '/admin/growth/articles/' + editingId + '/autosave',
                    {
                        method: 'PATCH',
                        credentials: 'same-origin',
                        signal: controller.signal,
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: snapshot,
                    },
                );
                const result = (await response.json()) as {
                    saved_at?: string;
                    message?: string;
                    errors?: Record<string, string[]>;
                };
                if (!response.ok) {
                    throw new Error(
                        Object.values(result.errors ?? {}).flat()[0] ||
                            result.message ||
                            'ذخیره خودکار پیش‌نویس انجام نشد.',
                    );
                }
                lastAutoSavedDraft.current = snapshot;
                setLastAutoSavedAt(result.saved_at ?? null);
                setAutoSaveState('saved');
            } catch (error) {
                if (controller.signal.aborted) return;
                setAutoSaveState('error');
                setUploadError(
                    error instanceof Error
                        ? error.message
                        : 'ذخیره خودکار پیش‌نویس ناموفق بود.',
                );
            }
        }, 1600);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [editingId, form.data, form.processing, isUploading]);

    function resetEditor() {
        setEditingId(null);
        setExistingCoverUrl(null);
        setUploadError(null);
        lastAutoSavedDraft.current = null;
        setAutoSaveState('idle');
        setLastAutoSavedAt(null);
        form.reset();
        form.clearErrors();
        setPendingInlineFiles([]);
        setPendingCoverFiles([]);
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        if (setupRequired || isUploading) return;
        form.transform((data) => ({
            ...data,
            scheduled_at: data.scheduled_at
                ? new Date(data.scheduled_at).toISOString()
                : '',
        }));
        const options = {
            preserveScroll: true,
            onSuccess: () => resetEditor(),
        };
        if (editingId)
            form.patch('/admin/growth/articles/' + editingId, options);
        else form.post('/admin/growth/articles', options);
    }

    function editArticle(article: Article) {
        setEditingId(article.id);
        setExistingCoverUrl(article.cover_image_url);
        const articleFormData: ArticleFormData = {
            title: article.title,
            slug: article.slug,
            excerpt: article.excerpt,
            body: article.body,
            category: article.category,
            tags: (article.tags ?? []).join(', '),
            cover_media_asset_id: article.cover_media_asset_id,
            cover_alt_text:
                article.cover_alt_text ?? article.cover_image_alt ?? '',
            cover_caption: article.cover_caption ?? '',
            remove_cover_image: false,
            seo_title: article.seo_title ?? '',
            seo_description: article.seo_description ?? '',
            social_title: article.social_title ?? '',
            social_description: article.social_description ?? '',
            canonical_url: article.canonical_url ?? '',
            is_featured: article.is_featured,
            status: article.status,
            scheduled_at: article.scheduled_at
                ? toLocalDateTimeInput(article.scheduled_at)
                : '',
        };
        lastAutoSavedDraft.current = JSON.stringify(articleFormData);
        setAutoSaveState(article.status === 'draft' ? 'saved' : 'idle');
        setLastAutoSavedAt(article.updated_at);
        form.setData(articleFormData);
        form.clearErrors();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function insertText(text: string) {
        const field = bodyRef.current;
        if (!field) {
            form.setData(
                'body',
                form.data.body + (form.data.body ? '\n\n' : '') + text,
            );
            return;
        }
        const start = field.selectionStart ?? form.data.body.length;
        const end = field.selectionEnd ?? start;
        form.setData(
            'body',
            form.data.body.slice(0, start) + text + form.data.body.slice(end),
        );
        window.requestAnimationFrame(() => {
            field.focus();
            const cursor = start + text.length;
            field.setSelectionRange(cursor, cursor);
        });
    }

    function insertMarkdown(before: string, after = before) {
        const field = bodyRef.current;
        if (!field) return;
        const start = field.selectionStart ?? form.data.body.length;
        const end = field.selectionEnd ?? start;
        const selected = form.data.body.slice(start, end);
        const selectedText = selected || 'متن';
        const replacement = before + selectedText + after;
        form.setData(
            'body',
            form.data.body.slice(0, start) +
                replacement +
                form.data.body.slice(end),
        );
        window.requestAnimationFrame(() => {
            field.focus();
            const selectionStart = start + before.length;
            field.setSelectionRange(
                selectionStart,
                selectionStart + selectedText.length,
            );
        });
    }

    async function uploadImage(
        file: File,
        target: 'cover' | 'inline',
        askDetails = true,
        manageLoading = true,
    ): Promise<boolean> {
        if (manageLoading) setIsUploading(true);
        setUploadError(null);
        try {
            const payload = new FormData();
            const altText =
                target === 'cover'
                    ? form.data.cover_alt_text || form.data.title || file.name
                    : askDetails
                      ? (window.prompt(
                            'متن جایگزین تصویر برای دسترس‌پذیری:',
                            form.data.title || file.name,
                        ) ?? '')
                      : file.name;
            const caption =
                target === 'cover'
                    ? form.data.cover_caption
                    : askDetails
                      ? (window.prompt('توضیح کوتاه تصویر (اختیاری):', '') ??
                        '')
                      : '';
            payload.append('file', file);
            payload.append('alt_text', altText);
            payload.append('caption', caption);
            const csrf =
                document.querySelector<HTMLMetaElement>(
                    'meta[name="csrf-token"]',
                )?.content ?? '';
            const response = await fetch('/admin/growth/articles/media', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf,
                },
                body: payload,
            });
            const result = (await response.json()) as UploadedMedia & {
                message?: string;
                errors?: Record<string, string[]>;
            };
            if (!response.ok)
                throw new Error(
                    Object.values(result.errors ?? {}).flat()[0] ||
                        result.message ||
                        'بارگذاری تصویر انجام نشد.',
                );
            const asset: MediaAsset = {
                id: result.id,
                original_name: result.original_name,
                mime_type: result.mime_type,
                alt_text: result.alt_text,
                caption: result.caption,
                preview_url: result.preview_url,
            };
            setMediaAssets((current) => [
                asset,
                ...current.filter((item) => item.id !== asset.id),
            ]);
            if (target === 'cover') {
                form.setData((current) => ({
                    ...current,
                    cover_media_asset_id: result.id,
                    cover_alt_text: altText,
                    cover_caption: caption,
                    remove_cover_image: false,
                }));
                setExistingCoverUrl(result.preview_url);
            } else {
                const markdownAlt = altText.replace(/\]/g, '\\]');
                const markdownCaption = caption.replace(/"/g, "'");
                insertText(
                    '\n\n![' +
                        markdownAlt +
                        '](' +
                        result.public_url +
                        ' "' +
                        markdownCaption +
                        '")\n\n',
                );
            }
            return true;
        } catch (error) {
            setUploadError(
                error instanceof Error
                    ? error.message
                    : 'بارگذاری تصویر ناموفق بود.',
            );
            return false;
        } finally {
            if (manageLoading) setIsUploading(false);
        }
    }

    async function uploadInlineFiles(files: File[]) {
        const supported = files.filter((file) =>
            ['image/jpeg', 'image/png', 'image/webp'].includes(file.type),
        );
        if (supported.length === 0) {
            setUploadError('فرمت تصویر باید JPG، PNG یا WebP باشد.');
            return;
        }

        setPendingInlineFiles(supported);
        setInlineUploadProgress(0);
        setIsUploading(true);
        try {
            for (let index = 0; index < supported.length; index += 1) {
                const file = supported[index];
                const uploaded = await uploadImage(
                    file,
                    'inline',
                    supported.length === 1,
                    false,
                );
                if (!uploaded) {
                    setPendingInlineFiles(supported.slice(index));
                    return;
                }
                setPendingInlineFiles(supported.slice(index + 1));
                setInlineUploadProgress(
                    Math.round(((index + 1) / supported.length) * 100),
                );
            }
        } finally {
            setIsUploading(false);
            setInlineUploadProgress(null);
        }
    }

    async function uploadCoverFile() {
        const file = pendingCoverFiles[0];
        if (!file) return;
        const uploaded = await uploadImage(file, 'cover', false);
        if (uploaded) setPendingCoverFiles([]);
    }

    function insertLibraryImage(asset: MediaAsset) {
        const altText = (asset.alt_text || asset.original_name).replace(
            /\]/g,
            '\\]',
        );
        const caption = (asset.caption || '').replace(/"/g, "'");
        insertText(
            '\n\n![' +
                altText +
                '](/growth/media/' +
                asset.id +
                '/published-preview "' +
                caption +
                '")\n\n',
        );
        setMediaLibraryOpen(false);
    }

    function duplicateArticle(article: Article) {
        setEditingId(null);
        setExistingCoverUrl(article.cover_image_url);
        form.setData({
            title: article.title + ' (نسخه جدید)',
            slug: '',
            excerpt: article.excerpt,
            body: article.body,
            category: article.category,
            tags: (article.tags ?? []).join(', '),
            cover_media_asset_id: article.cover_media_asset_id,
            cover_alt_text:
                article.cover_alt_text ?? article.cover_image_alt ?? '',
            cover_caption: article.cover_caption ?? '',
            remove_cover_image: false,
            seo_title: article.seo_title ?? '',
            seo_description: article.seo_description ?? '',
            social_title: article.social_title ?? '',
            social_description: article.social_description ?? '',
            canonical_url: '',
            is_featured: false,
            status: 'draft',
            scheduled_at: '',
        });
        form.clearErrors();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function applyArticleFilters(event: FormEvent) {
        event.preventDefault();
        router.get(
            '/admin/growth/articles',
            {
                search: articleSearch.trim() || undefined,
                status: articleStatus === 'all' ? undefined : articleStatus,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    const editorialChecks = [
        {
            label: 'عنوان روشن و کامل',
            done: form.data.title.trim().length >= 8,
        },
        { label: 'خلاصه مقاله', done: form.data.excerpt.trim().length >= 40 },
        { label: 'محتوای اصلی', done: form.data.body.trim().length >= 300 },
        {
            label: 'دسته‌بندی و برچسب‌ها',
            done:
                form.data.category.trim().length > 0 &&
                form.data.tags.trim().length > 0,
        },
        {
            label: 'تصویر شاخص و متن جایگزین',
            done:
                form.data.cover_media_asset_id !== null &&
                form.data.cover_alt_text.trim().length > 0,
        },
        {
            label: 'اطلاعات SEO',
            done:
                (form.data.seo_title || form.data.title).trim().length > 0 &&
                (form.data.seo_description || form.data.excerpt).trim().length >
                    0,
        },
    ];
    const readiness = Math.round(
        (editorialChecks.filter((item) => item.done).length /
            editorialChecks.length) *
            100,
    );
    const readingMinutes = Math.max(
        1,
        Math.ceil(
            form.data.body.trim().split(/\s+/).filter(Boolean).length / 220,
        ),
    );

    function toggleStatus(article: Article) {
        router.patch(
            '/admin/growth/articles/' + article.id + '/status',
            { status: article.status === 'published' ? 'draft' : 'published' },
            { preserveScroll: true },
        );
    }

    async function loadRevisions(article: Article) {
        if (historyArticle === article.id) {
            setHistoryArticle(null);
            return;
        }
        setHistoryArticle(article.id);
        setHistoryLoading(true);
        setHistoryItems([]);
        try {
            const response = await fetch(
                '/admin/growth/articles/' + article.id + '/revisions',
                {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                },
            );
            if (!response.ok) throw new Error('تاریخچه نسخه‌ها دریافت نشد.');
            const result = (await response.json()) as { revisions: Revision[] };
            setHistoryItems(result.revisions);
        } catch (error) {
            setUploadError(
                error instanceof Error
                    ? error.message
                    : 'دریافت تاریخچه ناموفق بود.',
            );
        } finally {
            setHistoryLoading(false);
        }
    }

    function restoreRevision(article: Article, revision: Revision) {
        if (
            !window.confirm(
                'نسخه ' +
                    revision.revision_number.toLocaleString('fa-IR') +
                    ' بازیابی شود؟ وضعیت انتشار مقاله تغییر نمی‌کند.',
            )
        )
            return;
        router.post(
            '/admin/growth/articles/' +
                article.id +
                '/revisions/' +
                revision.id +
                '/restore',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setHistoryArticle(null);
                    if (editingId === article.id) router.reload();
                },
            },
        );
    }

    const displayedCover = existingCoverUrl;

    return (
        <>
            <Head title="استودیو انتشار مقاله" />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-7xl space-y-7 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                                    title={<>استودیو انتشار مقاله</>}
                                    description={<>یک فضای یکپارچه برای نوشتن، مدیریت رسانه،
                                                بهینه‌سازی جست‌وجو، بازبینی نسخه‌ها و انتشار دقیق
                                                مقاله‌ها.</>}
                                >
                                    <div className="relative overflow-hidden rounded-[2rem] border bg-card p-6 shadow-sm sm:p-8">
                <div className="pointer-events-none absolute -top-20 -left-10 size-64 rounded-full bg-primary/10 blur-3xl" />
                                    <div className="relative flex flex-col justify-between gap-5 lg:flex-row lg:items-end">
                                        <div className="max-w-2xl">
                                            <div className="mb-3 inline-flex items-center gap-2 rounded-full border bg-background/80 px-3 py-1 text-xs font-bold text-primary">
                                                <Sparkles className="size-4" /> LENYA EDITORIAL
                                                STUDIO
                                            </div>
                                            
                                            
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={resetEditor}
                                            >
                                                <Plus className="ml-2 size-4" /> مقاله تازه
                                            </Button>
                                            <Button asChild variant="secondary">
                                                <Link
                                                    href="/articles"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    <ArrowUpRight className="ml-2 size-4" />{' '}
                                                    مشاهده مجله
                                                </Link>
                                            </Button>
                                        </div>
                                    </div>
                                    </div>
                                </PageContextHeader>

                {setupRequired && (
                    <div
                        role="alert"
                        className="rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm leading-7"
                    >
                        برای فعال شدن کتابخانه خصوصی رسانه و امکانات تازه مقاله،
                        دستور{' '}
                        <code
                            dir="ltr"
                            className="rounded bg-background px-2 py-1"
                        >
                            php artisan migrate
                        </code>{' '}
                        را اجرا کنید.
                    </div>
                )}

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    <Metric
                        label="همه مقاله‌ها"
                        value={stats.total}
                        icon={FileText}
                    />
                    <Metric
                        label="منتشرشده"
                        value={stats.published}
                        icon={BookOpen}
                    />
                    <Metric
                        label="پیش‌نویس‌ها"
                        value={stats.drafts}
                        icon={PenLine}
                    />
                    <Metric
                        label="زمان‌بندی‌شده"
                        value={stats.scheduled}
                        icon={CalendarClock}
                    />
                    <Metric
                        label="منتخب مجله"
                        value={stats.featured}
                        icon={Star}
                    />
                </section>

                <section className="grid items-start gap-6 xl:grid-cols-[minmax(0,1.35fr)_minmax(19rem,0.65fr)]">
                    <Card className="overflow-hidden">
                        <CardHeader className="border-b bg-muted/25">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <CardTitle>
                                        {editingId
                                            ? 'ویرایش مقاله'
                                            : 'نوشتن مقاله جدید'}
                                    </CardTitle>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        محتوا و تنظیمات انتشار را بدون خروج از
                                        این محیط مدیریت کنید.
                                    </p>
                                </div>
                                <span className="rounded-full bg-primary/10 px-3 py-1 text-xs font-bold text-primary">
                                    {editingId
                                        ? 'در حال ویرایش'
                                        : 'ویرایشگر مقاله'}
                                </span>
                                {editingId && form.data.status === 'draft' && (
                                    <span
                                        role="status"
                                        className="text-xs text-muted-foreground"
                                    >
                                        {autoSaveState === 'saving'
                                            ? 'در حال ذخیره خودکار…'
                                            : autoSaveState === 'saved'
                                              ? 'پیش‌نویس ذخیره شد'
                                              : autoSaveState === 'error'
                                                ? 'ذخیره خودکار ناموفق'
                                                : 'ذخیره خودکار فعال'}
                                        {lastAutoSavedAt &&
                                            autoSaveState === 'saved' && (
                                                <span className="mr-1 tabular-nums">
                                                    ·{' '}
                                                    {new Date(
                                                        lastAutoSavedAt,
                                                    ).toLocaleTimeString(
                                                        'fa-IR',
                                                        {
                                                            hour: '2-digit',
                                                            minute: '2-digit',
                                                        },
                                                    )}
                                                </span>
                                            )}
                                    </span>
                                )}
                            </div>
                        </CardHeader>
                        <CardContent className="p-4 sm:p-6">
                            <form onSubmit={submit} className="space-y-5">
                                <label className="block space-y-2">
                                    <span className="text-sm font-bold">
                                        عنوان مقاله
                                    </span>
                                    <input
                                        value={form.data.title}
                                        onChange={(event) =>
                                            form.setData(
                                                'title',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={180}
                                        required
                                        className="h-12 w-full rounded-xl border bg-background px-4 text-base font-bold transition outline-none focus:border-primary focus:ring-2 focus:ring-primary/15"
                                        placeholder="عنوانی روشن و جذاب بنویسید"
                                    />
                                    {form.errors.title && (
                                        <span className="text-xs text-destructive">
                                            {form.errors.title}
                                        </span>
                                    )}
                                </label>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <label className="block space-y-2">
                                        <span className="text-sm font-bold">
                                            نشانی مقاله (اختیاری)
                                        </span>
                                        <input
                                            dir="ltr"
                                            value={form.data.slug}
                                            onChange={(event) =>
                                                form.setData(
                                                    'slug',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={180}
                                            className="h-11 w-full rounded-xl border bg-background px-3 text-left text-sm outline-none focus:border-primary"
                                            placeholder="my-first-article"
                                        />
                                        {form.errors.slug && (
                                            <span className="text-xs text-destructive">
                                                {form.errors.slug}
                                            </span>
                                        )}
                                    </label>
                                    <label className="block space-y-2">
                                        <span className="text-sm font-bold">
                                            دسته‌بندی
                                        </span>
                                        <input
                                            value={form.data.category}
                                            onChange={(event) =>
                                                form.setData(
                                                    'category',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={80}
                                            required
                                            className="h-11 w-full rounded-xl border bg-background px-3 text-sm outline-none focus:border-primary"
                                            placeholder="محصول، آموزش، تجربه..."
                                        />
                                    </label>
                                </div>

                                <label className="block space-y-2">
                                    <span className="text-sm font-bold">
                                        خلاصه مقاله
                                    </span>
                                    <textarea
                                        value={form.data.excerpt}
                                        onChange={(event) =>
                                            form.setData(
                                                'excerpt',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={320}
                                        minLength={20}
                                        required
                                        rows={2}
                                        className="w-full resize-y rounded-xl border bg-background p-3 text-sm leading-7 outline-none focus:border-primary"
                                        placeholder="در چند جمله بگویید این مقاله چه ارزشی برای خواننده دارد."
                                    />
                                    <span className="flex justify-between text-xs text-muted-foreground">
                                        <span>{form.errors.excerpt ?? ''}</span>
                                        <span>
                                            {form.data.excerpt.length.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            / ۳۲۰
                                        </span>
                                    </span>
                                </label>

                                <div className="space-y-2">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <label
                                            htmlFor="article-body"
                                            className="text-sm font-bold"
                                        >
                                            متن مقاله
                                        </label>
                                        <div className="flex flex-wrap gap-1">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown('## ', '')
                                                }
                                            >
                                                <Type className="ml-1 size-3.5" />{' '}
                                                تیتر
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown('### ', '')
                                                }
                                            >
                                                H3
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown('**', '**')
                                                }
                                            >
                                                <Bold className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown('*', '*')
                                                }
                                            >
                                                <Italic className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown('~~', '~~')
                                                }
                                            >
                                                S
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown('- ', '')
                                                }
                                            >
                                                <List className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown('1. ', '')
                                                }
                                            >
                                                <ListOrdered className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown('> ', '')
                                                }
                                            >
                                                <Quote className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertText(
                                                        '[متن لینک](https://example.com)',
                                                    )
                                                }
                                            >
                                                <Link2 className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertText(
                                                        '\n- [ ] کار اول\n- [ ] کار دوم\n',
                                                    )
                                                }
                                            >
                                                <Check className="size-3.5" />{' '}
                                                چک‌لیست
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertText(
                                                        '\n| ستون اول | ستون دوم |\n| --- | --- |\n| داده | داده |\n',
                                                    )
                                                }
                                            >
                                                <Table2 className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown(
                                                        String.fromCharCode(
                                                            96,
                                                        ).repeat(3) + 'text\n',
                                                        '\n' +
                                                            String.fromCharCode(
                                                                96,
                                                            ).repeat(3),
                                                    )
                                                }
                                            >
                                                <Code2 className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertText('\n---\n')
                                                }
                                            >
                                                <Minus className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertText(
                                                        '\n\n> **نکته مهم:** متن راهنما را اینجا بنویسید.\n\n',
                                                    )
                                                }
                                            >
                                                <Quote className="size-3.5" />{' '}
                                                نکته
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertText(
                                                        '\n\n> **دعوت به اقدام**\n>\n> توضیح کوتاه برای اقدام بعدی بنویسید.\n>\n> [مشاهده جزئیات](https://example.com)\n\n',
                                                    )
                                                }
                                            >
                                                <Plus className="size-3.5" />{' '}
                                                CTA
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant={
                                                    mediaLibraryOpen
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                                onClick={() =>
                                                    setMediaLibraryOpen(
                                                        (open) => !open,
                                                    )
                                                }
                                            >
                                                <ImagePlus className="size-3.5" />{' '}
                                                کتابخانه رسانه
                                            </Button>
                                        </div>
                                    </div>
                                    <MediaDropzone
                                        title="افزودن تصاویر به متن مقاله"
                                        description="چند تصویر را با هم انتخاب کنید؛ پس از پیش‌نمایش، آن‌ها به ترتیب داخل متن درج می‌شوند."
                                        accept="image/jpeg,image/png,image/webp"
                                        files={pendingInlineFiles}
                                        onFilesChange={setPendingInlineFiles}
                                        multiple
                                        maxFiles={10}
                                        maxFileSize={10 * 1024 * 1024}
                                        disabled={isUploading}
                                        uploading={isUploading}
                                        progress={inlineUploadProgress}
                                        error={uploadError}
                                    />
                                    <div className="flex justify-end">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={
                                                isUploading ||
                                                pendingInlineFiles.length === 0
                                            }
                                            onClick={() =>
                                                void uploadInlineFiles(
                                                    pendingInlineFiles,
                                                )
                                            }
                                        >
                                            <ImagePlus className="ml-2 size-4" />
                                            بارگذاری و درج تصاویر انتخاب‌شده
                                        </Button>
                                    </div>
                                    {mediaLibraryOpen && (
                                        <div className="space-y-3 rounded-xl border bg-muted/20 p-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <strong className="text-sm">
                                                    کتابخانه تصاویر
                                                </strong>
                                                <input
                                                    value={mediaQuery}
                                                    onChange={(event) =>
                                                        setMediaQuery(
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-9 min-w-48 rounded-lg border bg-background px-3 text-xs"
                                                    placeholder="جست‌وجوی نام یا توضیح تصویر..."
                                                />
                                            </div>
                                            {mediaAssets.filter((asset) =>
                                                (
                                                    asset.original_name +
                                                    ' ' +
                                                    (asset.alt_text ?? '') +
                                                    ' ' +
                                                    (asset.caption ?? '')
                                                )
                                                    .toLocaleLowerCase()
                                                    .includes(
                                                        mediaQuery.toLocaleLowerCase(),
                                                    ),
                                            ).length ? (
                                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                                    {mediaAssets
                                                        .filter((asset) =>
                                                            (
                                                                asset.original_name +
                                                                ' ' +
                                                                (asset.alt_text ??
                                                                    '') +
                                                                ' ' +
                                                                (asset.caption ??
                                                                    '')
                                                            )
                                                                .toLocaleLowerCase()
                                                                .includes(
                                                                    mediaQuery.toLocaleLowerCase(),
                                                                ),
                                                        )
                                                        .map((asset) => (
                                                            <button
                                                                key={asset.id}
                                                                type="button"
                                                                onClick={() =>
                                                                    insertLibraryImage(
                                                                        asset,
                                                                    )
                                                                }
                                                                className="overflow-hidden rounded-xl border bg-background text-right transition hover:border-primary"
                                                            >
                                                                <img
                                                                    src={
                                                                        asset.preview_url
                                                                    }
                                                                    alt={
                                                                        asset.alt_text ||
                                                                        asset.original_name
                                                                    }
                                                                    loading="lazy"
                                                                    decoding="async"
                                                                    className="aspect-video w-full object-cover"
                                                                />
                                                                <span className="block truncate p-2 text-[11px] font-semibold">
                                                                    {
                                                                        asset.original_name
                                                                    }
                                                                </span>
                                                            </button>
                                                        ))}
                                                </div>
                                            ) : (
                                                <p className="text-xs text-muted-foreground">
                                                    تصویری با این مشخصات پیدا
                                                    نشد. ابتدا تصویر را بارگذاری
                                                    کنید.
                                                </p>
                                            )}
                                        </div>
                                    )}
                                    <textarea
                                        id="article-body"
                                        ref={bodyRef}
                                        value={form.data.body}
                                        onChange={(event) =>
                                            form.setData(
                                                'body',
                                                event.target.value,
                                            )
                                        }
                                        onPaste={(event) => {
                                            const pastedFiles = Array.from(
                                                event.clipboardData.items,
                                            )
                                                .filter(
                                                    (item) =>
                                                        item.kind === 'file',
                                                )
                                                .map((item) => item.getAsFile())
                                                .filter(
                                                    (file): file is File =>
                                                        file !== null &&
                                                        file.type.startsWith(
                                                            'image/',
                                                        ),
                                                );
                                            if (pastedFiles.length) {
                                                event.preventDefault();
                                                void uploadInlineFiles(
                                                    pastedFiles,
                                                );
                                            }
                                        }}
                                        onDragOver={(event) =>
                                            event.preventDefault()
                                        }
                                        onDrop={(event) => {
                                            event.preventDefault();
                                            void uploadInlineFiles(
                                                Array.from(
                                                    event.dataTransfer.files,
                                                ),
                                            );
                                        }}
                                        required
                                        minLength={60}
                                        maxLength={60000}
                                        rows={18}
                                        className="w-full resize-y rounded-2xl border bg-background p-4 font-mono text-sm leading-8 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10"
                                        placeholder={
                                            'مقاله خود را بنویسید...\n\n## یک تیتر تازه\n\nمتن پاراگراف را اینجا قرار دهید.\n\nتصویر را در این کادر بچسبانید یا رها کنید.'
                                        }
                                    />
                                    <div className="flex flex-wrap justify-between gap-2 text-xs text-muted-foreground">
                                        <span>{form.errors.body ?? ''}</span>
                                        <span>
                                            {form.data.body.length.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            نویسه
                                        </span>
                                    </div>
                                    {isUploading && (
                                        <p className="text-xs text-primary">
                                            در حال بارگذاری و آماده‌سازی رسانه...
                                        </p>
                                    )}
                                    {uploadError && (
                                        <p
                                            role="alert"
                                            className="text-xs text-destructive"
                                        >
                                            {uploadError}
                                        </p>
                                    )}
                                </div>

                                <section className="space-y-3 rounded-2xl border p-4">
                                    <div className="flex items-center justify-between gap-3">
                                        <h3 className="font-black">
                                            تصویر شاخص مقاله
                                        </h3>
                                        <span className="text-xs text-muted-foreground">
                                            کتابخانه خصوصی رسانه
                                        </span>
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                                        <label className="grid gap-2 text-sm">
                                            انتخاب از کتابخانه
                                            <select
                                                value={
                                                    form.data.cover_media_asset_id?.toString() ??
                                                    ''
                                                }
                                                onChange={(event) => {
                                                    const id = event.target
                                                        .value
                                                        ? Number(
                                                              event.target
                                                                  .value,
                                                          )
                                                        : null;
                                                    const selected =
                                                        mediaAssets.find(
                                                            (asset) =>
                                                                asset.id === id,
                                                        );
                                                    form.setData((current) => ({
                                                        ...current,
                                                        cover_media_asset_id:
                                                            id,
                                                        cover_alt_text:
                                                            selected?.alt_text ??
                                                            current.cover_alt_text,
                                                        cover_caption:
                                                            selected?.caption ??
                                                            current.cover_caption,
                                                        remove_cover_image:
                                                            id === null,
                                                    }));
                                                    setExistingCoverUrl(
                                                        selected?.preview_url ??
                                                            (id === null
                                                                ? null
                                                                : existingCoverUrl),
                                                    );
                                                }}
                                                className="h-11 w-full rounded-xl border bg-background px-3"
                                            >
                                                <option value="">
                                                    بدون تصویر جدید
                                                </option>
                                                {mediaAssets.map((asset) => (
                                                    <option
                                                        key={asset.id}
                                                        value={asset.id}
                                                    >
                                                        {asset.original_name} ·
                                                        #{asset.id}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <div className="space-y-2 sm:col-span-2">
                                            <MediaDropzone
                                                title="تصویر جلد مقاله"
                                                description="تصویر شاخص را انتخاب کنید یا داخل این کادر رها کنید."
                                                accept="image/jpeg,image/png,image/webp"
                                                files={pendingCoverFiles}
                                                onFilesChange={
                                                    setPendingCoverFiles
                                                }
                                                maxFiles={1}
                                                maxFileSize={10 * 1024 * 1024}
                                                disabled={isUploading}
                                                uploading={isUploading}
                                                error={uploadError}
                                            />
                                            <div className="flex justify-end">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    disabled={
                                                        isUploading ||
                                                        pendingCoverFiles.length ===
                                                            0
                                                    }
                                                    onClick={() =>
                                                        void uploadCoverFile()
                                                    }
                                                >
                                                    <Upload className="ml-2 size-4" />
                                                    بارگذاری تصویر جلد
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <label className="grid gap-1 text-sm">
                                            متن جایگزین تصویر (Alt)
                                            <input
                                                value={form.data.cover_alt_text}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'cover_alt_text',
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={180}
                                                className="h-11 rounded-lg border bg-background px-3"
                                                placeholder="توصیف قابل فهم تصویر"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            زیرنویس تصویر
                                            <input
                                                value={form.data.cover_caption}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'cover_caption',
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={1000}
                                                className="h-11 rounded-lg border bg-background px-3"
                                                placeholder="توضیحی که زیر تصویر دیده می‌شود"
                                            />
                                        </label>
                                    </div>
                                    {displayedCover && (
                                        <div className="overflow-hidden rounded-xl border bg-muted/20">
                                            <img
                                                src={displayedCover}
                                                alt={
                                                    form.data.cover_alt_text ||
                                                    form.data.title
                                                }
                                                className="max-h-64 w-full object-contain"
                                            />
                                            {form.data.cover_caption && (
                                                <p className="p-3 text-center text-xs text-muted-foreground">
                                                    {form.data.cover_caption}
                                                </p>
                                            )}
                                        </div>
                                    )}
                                    {(form.data.cover_media_asset_id ||
                                        displayedCover) && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => {
                                                form.setData((current) => ({
                                                    ...current,
                                                    cover_media_asset_id: null,
                                                    remove_cover_image: true,
                                                }));
                                                setExistingCoverUrl(null);
                                            }}
                                        >
                                            حذف تصویر شاخص
                                        </Button>
                                    )}
                                </section>

                                <section className="rounded-2xl border p-4">
                                    <details>
                                        <summary className="cursor-pointer list-none font-black">
                                            <span className="inline-flex items-center gap-2">
                                                <WandSparkles className="size-4 text-primary" />{' '}
                                                بهینه‌سازی موتور جست‌وجو و
                                                اشتراک‌گذاری
                                            </span>
                                            <p className="mt-1 text-xs font-normal text-muted-foreground">
                                                عنوان و توضیح نتایج جست‌وجو، لینک
                                                canonical و کارت شبکه‌های
                                                اجتماعی.
                                            </p>
                                        </summary>
                                        <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                            <label className="grid gap-1 text-sm sm:col-span-2">
                                                عنوان SEO
                                                <input
                                                    value={form.data.seo_title}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'seo_title',
                                                            event.target.value,
                                                        )
                                                    }
                                                    maxLength={180}
                                                    className="h-11 rounded-lg border bg-background px-3"
                                                    placeholder={
                                                        form.data.title ||
                                                        'عنوان برای موتورهای جست‌وجو'
                                                    }
                                                />
                                                <span className="text-left text-[11px] text-muted-foreground">
                                                    {form.data.seo_title.length}
                                                    /۱۸۰
                                                </span>
                                            </label>
                                            <label className="grid gap-1 text-sm sm:col-span-2">
                                                توضیح SEO
                                                <textarea
                                                    value={
                                                        form.data
                                                            .seo_description
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'seo_description',
                                                            event.target.value,
                                                        )
                                                    }
                                                    maxLength={320}
                                                    rows={2}
                                                    className="rounded-lg border bg-background p-3"
                                                    placeholder={
                                                        form.data.excerpt ||
                                                        'توضیح نتیجه جست‌وجو'
                                                    }
                                                />
                                                <span className="text-left text-[11px] text-muted-foreground">
                                                    {
                                                        form.data
                                                            .seo_description
                                                            .length
                                                    }
                                                    /۳۲۰
                                                </span>
                                            </label>
                                            <label className="grid gap-1 text-sm sm:col-span-2">
                                                نشانی canonical
                                                <input
                                                    dir="ltr"
                                                    type="url"
                                                    value={
                                                        form.data.canonical_url
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'canonical_url',
                                                            event.target.value,
                                                        )
                                                    }
                                                    maxLength={1000}
                                                    className="h-11 rounded-lg border bg-background px-3 text-left"
                                                    placeholder="https://example.com/original-article"
                                                />
                                            </label>
                                            <label className="grid gap-1 text-sm">
                                                عنوان کارت شبکه اجتماعی
                                                <input
                                                    value={
                                                        form.data.social_title
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'social_title',
                                                            event.target.value,
                                                        )
                                                    }
                                                    maxLength={180}
                                                    className="h-11 rounded-lg border bg-background px-3"
                                                    placeholder={
                                                        form.data.title
                                                    }
                                                />
                                            </label>
                                            <label className="grid gap-1 text-sm">
                                                توضیح کارت شبکه اجتماعی
                                                <textarea
                                                    value={
                                                        form.data
                                                            .social_description
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'social_description',
                                                            event.target.value,
                                                        )
                                                    }
                                                    maxLength={320}
                                                    rows={2}
                                                    className="rounded-lg border bg-background p-3"
                                                    placeholder={
                                                        form.data.excerpt
                                                    }
                                                />
                                            </label>
                                        </div>
                                    </details>
                                </section>

                                <div className="grid gap-3 rounded-2xl bg-muted/45 p-4 sm:grid-cols-2">
                                    <label className="flex items-center gap-2 text-sm font-semibold">
                                        <input
                                            type="checkbox"
                                            checked={form.data.is_featured}
                                            onChange={(event) =>
                                                form.setData(
                                                    'is_featured',
                                                    event.target.checked,
                                                )
                                            }
                                            className="size-4 accent-primary"
                                        />{' '}
                                        نمایش در بخش مقاله منتخب
                                    </label>
                                    <label className="grid gap-1 text-sm font-semibold">
                                        وضعیت انتشار
                                        <select
                                            value={form.data.status}
                                            onChange={(event) =>
                                                form.setData(
                                                    'status',
                                                    event.target
                                                        .value as ArticleStatus,
                                                )
                                            }
                                            className="h-11 rounded-lg border bg-background px-3"
                                        >
                                            <option value="draft">
                                                پیش‌نویس
                                            </option>
                                            <option value="published">
                                                انتشار فوری
                                            </option>
                                            <option value="scheduled">
                                                زمان‌بندی انتشار
                                            </option>
                                        </select>
                                    </label>
                                    {form.data.status === 'scheduled' && (
                                        <label className="grid gap-1 text-sm font-semibold sm:col-span-2">
                                            تاریخ و ساعت انتشار
                                            <Input
                                                type="datetime-local"
                                                value={form.data.scheduled_at}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'scheduled_at',
                                                        event.target.value,
                                                    )
                                                }
                                                required
                                                min={toLocalDateTimeInput(
                                                    new Date(
                                                        Date.now() + 60_000,
                                                    ),
                                                )}
                                                className="h-11 rounded-lg border bg-background px-3"
                                            />
                                            <span className="text-xs font-normal text-muted-foreground">
                                                مقاله تا زمان تعیین‌شده عمومی
                                                نخواهد شد.
                                            </span>
                                        </label>
                                    )}
                                    <div className="flex flex-wrap justify-end gap-2 sm:col-span-2">
                                        {editingId && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                onClick={resetEditor}
                                            >
                                                انصراف از ویرایش
                                            </Button>
                                        )}
                                        {editingId && (
                                            <Button
                                                asChild
                                                type="button"
                                                variant="outline"
                                            >
                                                <Link
                                                    href={
                                                        '/admin/growth/articles/' +
                                                        editingId +
                                                        '/preview'
                                                    }
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    <Eye className="ml-2 size-4" />
                                                    پیش‌نمایش کامل
                                                </Link>
                                            </Button>
                                        )}
                                        <Button
                                            type="submit"
                                            disabled={
                                                setupRequired ||
                                                form.processing ||
                                                isUploading ||
                                                form.data.title.trim().length <
                                                    4 ||
                                                form.data.excerpt.trim()
                                                    .length < 20 ||
                                                form.data.body.trim().length <
                                                    60 ||
                                                (form.data.status ===
                                                    'scheduled' &&
                                                    !form.data.scheduled_at)
                                            }
                                        >
                                            {form.processing ? (
                                                'در حال ذخیره...'
                                            ) : form.data.status ===
                                              'scheduled' ? (
                                                <>
                                                    <CalendarClock className="ml-2 size-4" />{' '}
                                                    ذخیره زمان‌بندی
                                                </>
                                            ) : form.data.status ===
                                              'published' ? (
                                                <>
                                                    <Send className="ml-2 size-4" />{' '}
                                                    ذخیره و انتشار
                                                </>
                                            ) : (
                                                <>
                                                    <FileText className="ml-2 size-4" />{' '}
                                                    ذخیره پیش‌نویس
                                                </>
                                            )}
                                        </Button>
                                    </div>
                                </div>
                                {Object.entries(form.errors).map(
                                    ([key, error]) => (
                                        <p
                                            key={key}
                                            className="text-xs text-destructive"
                                        >
                                            {error}
                                        </p>
                                    ),
                                )}
                            </form>
                        </CardContent>
                    </Card>

                    <div className="space-y-4">
                        <Collapsible
                            open={previewOpen}
                            onOpenChange={setPreviewOpen}
                            className="min-w-0"
                        >
                            <Card className="min-w-0 overflow-hidden">
                                <CardHeader className="border-b px-0 py-0">
                                    <CollapsibleTrigger asChild>
                                        <button
                                            type="button"
                                            className="lenya-task-disclosure__trigger group flex min-h-20 w-full min-w-0 items-center gap-3 p-4 text-start transition-colors duration-300 ease-out hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset motion-reduce:transition-none"
                                        >
                                            <span className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary ring-1 ring-primary/10 transition-[transform,background-color] duration-300 ease-out ring-inset group-hover:scale-[1.04] group-active:scale-[0.98] motion-reduce:transition-none">
                                                <Eye className="size-5" />
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block text-sm font-semibold sm:text-base">
                                                    پیش‌نمایش زنده
                                                </span>
                                                <span className="mt-1 block text-xs leading-5 text-muted-foreground">
                                                    تغییرات مقاله را هم‌زمان در
                                                    این بخش ببینید.
                                                </span>
                                            </span>
                                            <span className="inline-flex shrink-0 items-center gap-2 text-muted-foreground">
                                                <span className="hidden text-xs font-medium sm:inline">
                                                    {previewOpen
                                                        ? 'بستن'
                                                        : 'نمایش'}
                                                </span>
                                                <span className="flex size-8 items-center justify-center rounded-full bg-muted transition-colors">
                                                    <ChevronDown className="lenya-task-disclosure__chevron size-4" />
                                                </span>
                                            </span>
                                        </button>
                                    </CollapsibleTrigger>
                                </CardHeader>
                                <CollapsibleContent
                                    forceMount
                                    aria-hidden={!previewOpen}
                                    inert={!previewOpen}
                                    className="lenya-task-disclosure__content overflow-hidden"
                                >
                                    <CardContent className="min-w-0 space-y-4 p-4 [overflow-wrap:anywhere]">
                                        {displayedCover ? (
                                            <img
                                                src={displayedCover}
                                                alt={
                                                    form.data.cover_alt_text ||
                                                    form.data.title
                                                }
                                                className="aspect-[16/9] w-full rounded-xl object-cover"
                                            />
                                        ) : (
                                            <div className="grid aspect-[16/9] place-items-center rounded-xl bg-gradient-to-br from-primary/20 via-muted to-primary/5">
                                                <ImagePlus className="size-10 text-primary/70" />
                                            </div>
                                        )}
                                        <div className="flex items-center gap-2 text-xs font-bold text-primary">
                                            <span>
                                                {form.data.category ||
                                                    'دسته‌بندی'}
                                            </span>
                                            <span>·</span>
                                            <span>پیش‌نمایش مقاله</span>
                                        </div>
                                        <h2 className="max-w-full min-w-0 text-xl leading-9 font-black [overflow-wrap:anywhere] break-words">
                                            {form.data.title ||
                                                'عنوان مقاله شما'}
                                        </h2>
                                        <p className="max-w-full min-w-0 text-sm leading-7 [overflow-wrap:anywhere] break-words text-muted-foreground">
                                            {form.data.excerpt ||
                                                'خلاصه مقاله در این قسمت نمایش داده می‌شود.'}
                                        </p>
                                        <div className="border-t pt-4">
                                            <MarkdownPreview
                                                value={form.data.body}
                                            />
                                        </div>
                                    </CardContent>
                                </CollapsibleContent>
                            </Card>
                        </Collapsible>
                        <Card>
                            <CardContent className="space-y-3 p-4">
                                <div className="flex items-center justify-between gap-2">
                                    <strong className="font-black">
                                        آمادگی انتشار
                                    </strong>
                                    <span className="text-sm font-black tabular-nums">
                                        {readiness.toLocaleString('fa-IR')}٪
                                    </span>
                                </div>
                                <div className="h-2 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className="h-full rounded-full bg-primary transition-all"
                                        style={{ width: readiness + '%' }}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    {editorialChecks.map((item) => (
                                        <div
                                            key={item.label}
                                            className="flex items-center gap-2 text-xs"
                                        >
                                            <Check
                                                className={
                                                    'size-4 ' +
                                                    (item.done
                                                        ? 'text-emerald-600'
                                                        : 'text-muted-foreground/35')
                                                }
                                            />
                                            <span
                                                className={
                                                    item.done
                                                        ? 'text-foreground'
                                                        : 'text-muted-foreground'
                                                }
                                            >
                                                {item.label}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    زمان مطالعه تقریبی:{' '}
                                    {readingMinutes.toLocaleString('fa-IR')}{' '}
                                    دقیقه
                                </p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="space-y-3 p-4">
                                <strong className="font-black">
                                    پیش‌نمایش نتیجه جست‌وجو
                                </strong>
                                <div className="rounded-xl border bg-background p-3">
                                    <p
                                        className="truncate text-xs text-emerald-700"
                                        dir="ltr"
                                    >
                                        lenya.local › articles ›{' '}
                                        {form.data.slug || 'article-slug'}
                                    </p>
                                    <p className="mt-1 line-clamp-2 text-base font-semibold text-blue-700">
                                        {form.data.seo_title ||
                                            form.data.title ||
                                            'عنوان مقاله'}
                                    </p>
                                    <p className="mt-1 line-clamp-3 text-xs leading-6 text-muted-foreground">
                                        {form.data.seo_description ||
                                            form.data.excerpt ||
                                            'توضیح مقاله در نتایج جست‌وجو نمایش داده می‌شود.'}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="space-y-3 p-4">
                                <div className="flex items-center gap-2 font-bold">
                                    <Sparkles className="size-4 text-primary" />{' '}
                                    نکته‌های انتشار
                                </div>
                                <p className="text-xs leading-6 text-muted-foreground">
                                    از تیترهای کوتاه، پاراگراف‌های خوانا، تصویر
                                    باکیفیت، متن جایگزین و توضیح اختصاصی برای
                                    شبکه‌های اجتماعی استفاده کنید.
                                </p>
                                <div className="flex items-center justify-between text-xs text-muted-foreground">
                                    <span>نشانی عمومی مجله</span>
                                    <Link
                                        href="/articles"
                                        className="font-bold text-primary"
                                    >
                                        /articles
                                    </Link>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </section>

                <section className="space-y-4">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="text-xl font-black">
                                کتابخانه مقاله‌ها
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                پیش‌نویس‌ها، زمان‌بندی‌ها، نسخه‌های منتشرشده و
                                تاریخچه ویرایش.
                            </p>
                        </div>
                        <span className="text-xs font-semibold text-muted-foreground">
                            {articles.total.toLocaleString('fa-IR')} مقاله
                        </span>
                    </div>
                    <form
                        onSubmit={applyArticleFilters}
                        className="flex flex-col gap-2 rounded-2xl border bg-card p-3 sm:flex-row"
                    >
                        <input
                            value={articleSearch}
                            onChange={(event) =>
                                setArticleSearch(event.target.value)
                            }
                            className="h-11 min-w-0 flex-1 rounded-xl border bg-background px-3 text-sm"
                            placeholder="جست‌وجو در عنوان، نشانی یا خلاصه مقاله..."
                        />
                        <select
                            value={articleStatus}
                            onChange={(event) =>
                                setArticleStatus(
                                    event.target
                                        .value as Props['filters']['status'],
                                )
                            }
                            className="h-11 rounded-xl border bg-background px-3 text-sm"
                        >
                            <option value="all">همه وضعیت‌ها</option>
                            <option value="draft">پیش‌نویس‌ها</option>
                            <option value="published">منتشرشده‌ها</option>
                            <option value="scheduled">زمان‌بندی‌شده‌ها</option>
                        </select>
                        <Button type="submit" variant="secondary">
                            اعمال فیلتر
                        </Button>
                        {(filters.search || filters.status !== 'all') && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    setArticleSearch('');
                                    setArticleStatus('all');
                                    router.get('/admin/growth/articles');
                                }}
                            >
                                پاک‌کردن
                            </Button>
                        )}
                    </form>
                    {articles.data.length ? (
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {articles.data.map((article) => (
                                <article
                                    key={article.id}
                                    className="overflow-hidden rounded-2xl border bg-card transition hover:-translate-y-0.5 hover:shadow-lg"
                                >
                                    {article.cover_image_url ? (
                                        <img
                                            src={article.cover_image_url}
                                            alt={article.cover_image_alt}
                                            className="aspect-[16/9] w-full object-cover"
                                        />
                                    ) : (
                                        <div className="grid aspect-[16/9] place-items-center bg-gradient-to-br from-muted to-primary/10">
                                            <BookOpen className="size-9 text-primary/60" />
                                        </div>
                                    )}
                                    <div className="space-y-3 p-4">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="rounded-full bg-primary/10 px-3 py-1 text-[11px] font-bold text-primary">
                                                {article.category}
                                            </span>
                                            <span
                                                className={
                                                    'rounded-full px-3 py-1 text-[11px] font-bold ' +
                                                    (article.status ===
                                                    'published'
                                                        ? 'bg-emerald-500/10 text-emerald-700'
                                                        : article.status ===
                                                            'scheduled'
                                                          ? 'bg-sky-500/10 text-sky-700'
                                                          : 'bg-muted text-muted-foreground')
                                                }
                                            >
                                                {article.status === 'published'
                                                    ? 'منتشرشده'
                                                    : article.status ===
                                                        'scheduled'
                                                      ? 'زمان‌بندی‌شده'
                                                      : 'پیش‌نویس'}
                                            </span>
                                        </div>
                                        <h3 className="line-clamp-2 leading-7 font-black">
                                            {article.title}
                                        </h3>
                                        <p className="line-clamp-3 text-sm leading-6 text-muted-foreground">
                                            {article.excerpt}
                                        </p>
                                        {article.status === 'scheduled' &&
                                            article.scheduled_at && (
                                                <p className="text-xs font-semibold text-sky-700">
                                                    انتشار در{' '}
                                                    {new Date(
                                                        article.scheduled_at,
                                                    ).toLocaleString('fa-IR')}
                                                </p>
                                            )}
                                        <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                                            <div className="flex gap-1">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        editArticle(article)
                                                    }
                                                >
                                                    <PenLine className="ml-1 size-3.5" />
                                                    ویرایش
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        duplicateArticle(
                                                            article,
                                                        )
                                                    }
                                                >
                                                    <Copy className="ml-1 size-3.5" />
                                                    تکثیر
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        void loadRevisions(
                                                            article,
                                                        )
                                                    }
                                                >
                                                    <History className="ml-1 size-3.5" />
                                                    {article.revisions_count.toLocaleString(
                                                        'fa-IR',
                                                    )}
                                                </Button>
                                            </div>
                                            <div className="flex items-center gap-1">
                                                {article.status ===
                                                    'published' && (
                                                    <Button
                                                        asChild
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                    >
                                                        <Link
                                                            href={
                                                                '/articles/' +
                                                                article.slug
                                                            }
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                        >
                                                            <ArrowUpRight className="size-4" />
                                                        </Link>
                                                    </Button>
                                                )}
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    disabled={form.processing}
                                                    onClick={() =>
                                                        toggleStatus(article)
                                                    }
                                                >
                                                    {article.status ===
                                                    'published' ? (
                                                        <>
                                                            <ArrowDownLeft className="ml-1 size-4" />
                                                            پیش‌نویس
                                                        </>
                                                    ) : (
                                                        <>
                                                            <Check className="ml-1 size-4" />
                                                            انتشار
                                                        </>
                                                    )}
                                                </Button>
                                            </div>
                                        </div>
                                        {historyArticle === article.id && (
                                            <div className="space-y-2 rounded-xl bg-muted/50 p-3">
                                                <div className="flex justify-between">
                                                    <strong className="text-sm">
                                                        تاریخچه نسخه‌ها
                                                    </strong>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setHistoryArticle(
                                                                null,
                                                            )
                                                        }
                                                        className="text-xs text-muted-foreground"
                                                    >
                                                        بستن
                                                    </button>
                                                </div>
                                                {historyLoading ? (
                                                    <p className="text-xs text-muted-foreground">
                                                        در حال دریافت...
                                                    </p>
                                                ) : historyItems.length ? (
                                                    historyItems.map(
                                                        (revision) => (
                                                            <div
                                                                key={
                                                                    revision.id
                                                                }
                                                                className="flex items-center justify-between gap-2 text-xs"
                                                            >
                                                                <span>
                                                                    <strong>
                                                                        نسخه{' '}
                                                                        {revision.revision_number.toLocaleString(
                                                                            'fa-IR',
                                                                        )}
                                                                    </strong>{' '}
                                                                    ·{' '}
                                                                    {
                                                                        revision.title
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {revision.editor ??
                                                                        'ادمین'}{' '}
                                                                    ·{' '}
                                                                    {revision.created_at
                                                                        ? new Date(
                                                                              revision.created_at,
                                                                          ).toLocaleString(
                                                                              'fa-IR',
                                                                          )
                                                                        : ''}
                                                                </span>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() =>
                                                                        restoreRevision(
                                                                            article,
                                                                            revision,
                                                                        )
                                                                    }
                                                                >
                                                                    بازیابی
                                                                </Button>
                                                            </div>
                                                        ),
                                                    )
                                                ) : (
                                                    <p className="text-xs text-muted-foreground">
                                                        هنوز نسخه‌ی قبلی ثبت نشده
                                                        است.
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </article>
                            ))}
                        </div>
                    ) : (
                        <Card>
                            <CardContent className="grid min-h-44 place-items-center p-8 text-center">
                                <div>
                                    <BookOpen className="mx-auto mb-3 size-8 text-muted-foreground/50" />
                                    <h3 className="font-bold">
                                        هنوز مقاله‌ای ثبت نشده است
                                    </h3>
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        اولین مقاله لنیا را از ویرایشگر بالا
                                        بنویسید.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    )}
                    {articles.links.length > 3 && (
                        <nav className="flex justify-center gap-2">
                            {articles.links
                                .filter((link) => link.url)
                                .map((link) => (
                                    <Button
                                        key={link.label}
                                        type="button"
                                        size="sm"
                                        variant={
                                            link.active ? 'default' : 'outline'
                                        }
                                        onClick={() =>
                                            link.url && router.visit(link.url)
                                        }
                                    >
                                        {link.label
                                            .replace('&laquo;', '‹')
                                            .replace('&raquo;', '›')}
                                    </Button>
                                ))}
                        </nav>
                    )}
                </section>
            </main>
        </>
    );
}
