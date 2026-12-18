import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowUpRight,
    BookOpen,
    Check,
    Eye,
    FileText,
    ImagePlus,
    PenLine,
    Plus,
    Send,
    Sparkles,
    Star,
    Tag,
    Upload,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Article = {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    body: string;
    category: string;
    tags: string[] | null;
    cover_image_url: string | null;
    is_featured: boolean;
    status: 'draft' | 'published';
    published_at: string | null;
    updated_at: string;
    reading_minutes: number;
    author: { id: number; name: string } | null;
};

type Props = {
    articles: {
        data: Article[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    stats: {
        total: number;
        published: number;
        drafts: number;
        featured: number;
    };
    setupRequired: boolean;
};

type ArticleFormData = {
    title: string;
    slug: string;
    excerpt: string;
    body: string;
    category: string;
    tags: string;
    cover_image: File | null;
    is_featured: boolean;
    status: 'draft' | 'published';
};

const emptyForm: ArticleFormData = {
    title: '',
    slug: '',
    excerpt: '',
    body: '',
    category: 'عمومی',
    tags: '',
    cover_image: null,
    is_featured: false,
    status: 'draft',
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

function InlinePreview({ value }: { value: string }) {
    return (
        <div className="min-h-64 space-y-3 rounded-2xl bg-background p-4 text-sm leading-8">
            {value.trim() ? (
                value.split('\n').map((line, index) => {
                    if (!line.trim())
                        return <div key={index} className="h-1" />;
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
                    if (line.startsWith('- ') || line.startsWith('* '))
                        return (
                            <p
                                key={index}
                                className="pr-3 before:ml-2 before:text-primary before:content-['•']"
                            >
                                {line.slice(2)}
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
    stats,
    setupRequired,
}: Props) {
    const form = useForm<ArticleFormData>(emptyForm);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [existingCoverUrl, setExistingCoverUrl] = useState<string | null>(
        null,
    );
    const [coverPreview, setCoverPreview] = useState<string | null>(null);
    const [previewOpen, setPreviewOpen] = useState(true);
    const bodyRef = useRef<HTMLTextAreaElement>(null);

    useEffect(() => {
        if (!form.data.cover_image) {
            setCoverPreview(null);
            return;
        }
        const url = URL.createObjectURL(form.data.cover_image);
        setCoverPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [form.data.cover_image]);

    function resetEditor() {
        setEditingId(null);
        setExistingCoverUrl(null);
        form.reset();
        form.clearErrors();
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        if (setupRequired) return;

        const options = {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => resetEditor(),
        };

        if (editingId) {
            form.patch('/admin/growth/articles/' + editingId, options);
        } else {
            form.post('/admin/growth/articles', options);
        }
    }

    function editArticle(article: Article) {
        setEditingId(article.id);
        setExistingCoverUrl(article.cover_image_url);
        form.setData({
            title: article.title,
            slug: article.slug,
            excerpt: article.excerpt,
            body: article.body,
            category: article.category,
            tags: (article.tags ?? []).join(', '),
            cover_image: null,
            is_featured: article.is_featured,
            status: article.status,
        });
        form.clearErrors();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function insertMarkdown(before: string, after = before) {
        const field = bodyRef.current;
        if (!field) return;
        const start = field.selectionStart ?? form.data.body.length;
        const end = field.selectionEnd ?? start;
        const selected = form.data.body.slice(start, end);
        const selectedText = selected || 'متن';
        const replacement = before + selectedText + after;
        const next =
            form.data.body.slice(0, start) +
            replacement +
            form.data.body.slice(end);
        form.setData('body', next);
        window.requestAnimationFrame(() => {
            field.focus();
            const selectionStart = start + before.length;
            field.setSelectionRange(
                selectionStart,
                selectionStart + selectedText.length,
            );
        });
    }

    function toggleStatus(article: Article) {
        router.patch(
            '/admin/growth/articles/' + article.id + '/status',
            { status: article.status === 'published' ? 'draft' : 'published' },
            { preserveScroll: true },
        );
    }

    const displayedCover = coverPreview ?? existingCoverUrl;

    return (
        <>
            <Head title="انتشار مقاله" />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-7xl space-y-7 p-4 sm:p-6 lg:p-8"
            >
                <header className="relative overflow-hidden rounded-[2rem] border bg-card p-6 shadow-sm sm:p-8">
                    <div className="pointer-events-none absolute -top-20 -left-10 size-64 rounded-full bg-primary/10 blur-3xl" />
                    <div className="relative flex flex-col justify-between gap-5 lg:flex-row lg:items-end">
                        <div className="max-w-2xl">
                            <div className="mb-3 inline-flex items-center gap-2 rounded-full border bg-background/80 px-3 py-1 text-xs font-bold text-primary">
                                <Sparkles className="size-4" /> LENYA EDITORIAL
                                STUDIO
                            </div>
                            <h1 className="text-3xl font-black tracking-tight sm:text-4xl">
                                استودیو انتشار مقاله
                            </h1>
                            <p className="mt-3 text-sm leading-7 text-muted-foreground sm:text-base">
                                ایده‌ها و تجربه‌های خود را به مقاله‌هایی خوش‌خوان
                                تبدیل کنید؛ پیش‌نویس بسازید، جلد اضافه کنید و با
                                یک کلیک منتشر کنید.
                            </p>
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
                </header>

                {setupRequired && (
                    <div
                        role="alert"
                        className="rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm leading-7"
                    >
                        جدول مقالات آماده نیست. پس از دریافت آخرین تغییرات، دستور{' '}
                        <code
                            dir="ltr"
                            className="rounded bg-background px-2 py-1"
                        >
                            php artisan migrate
                        </code>{' '}
                        را اجرا کنید.
                    </div>
                )}

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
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
                        label="منتخب مجله"
                        value={stats.featured}
                        icon={Star}
                    />
                </section>

                <section className="grid items-start gap-6 xl:grid-cols-[minmax(0,1.3fr)_minmax(19rem,0.7fr)]">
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
                                        عنوان، تصویر، خلاصه و متن اصلی را در یک
                                        محیط یکپارچه مدیریت کنید.
                                    </p>
                                </div>
                                <span className="rounded-full bg-primary/10 px-3 py-1 text-xs font-bold text-primary">
                                    {editingId
                                        ? 'در حال ویرایش'
                                        : 'ویرایشگر مقاله'}
                                </span>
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
                                        {form.errors.category && (
                                            <span className="text-xs text-destructive">
                                                {form.errors.category}
                                            </span>
                                        )}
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
                                                تیتر
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown('**', '**')
                                                }
                                            >
                                                ضخیم
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown('- ', '')
                                                }
                                            >
                                                فهرست
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    insertMarkdown('> ', '')
                                                }
                                            >
                                                نقل‌قول
                                            </Button>
                                        </div>
                                    </div>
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
                                        required
                                        minLength={60}
                                        maxLength={60000}
                                        rows={16}
                                        className="w-full resize-y rounded-2xl border bg-background p-4 font-mono text-sm leading-8 outline-none focus:border-primary focus:ring-2 focus:ring-primary/10"
                                        placeholder={
                                            'مقاله خود را بنویسید...\n\n## یک تیتر تازه\n\nمتن پاراگراف را اینجا قرار دهید.'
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
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <label className="block space-y-2">
                                        <span className="text-sm font-bold">
                                            برچسب‌ها
                                        </span>
                                        <span className="relative block">
                                            <Tag className="pointer-events-none absolute top-3 right-3 size-4 text-muted-foreground" />
                                            <input
                                                value={form.data.tags}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'tags',
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={500}
                                                className="h-11 w-full rounded-xl border bg-background pr-10 pl-3 text-sm outline-none focus:border-primary"
                                                placeholder="لنیا، آموزش، محصول"
                                            />
                                        </span>
                                        {form.errors.tags && (
                                            <span className="text-xs text-destructive">
                                                {form.errors.tags}
                                            </span>
                                        )}
                                    </label>
                                    <label className="block space-y-2">
                                        <span className="text-sm font-bold">
                                            تصویر جلد
                                        </span>
                                        <span className="flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed bg-muted/30 px-3 text-sm font-semibold transition hover:border-primary hover:bg-primary/5">
                                            <Upload className="size-4" />{' '}
                                            {form.data.cover_image?.name ??
                                                'انتخاب تصویر (حداکثر ۵ مگابایت)'}
                                            <input
                                                type="file"
                                                accept="image/jpeg,image/png,image/webp"
                                                className="sr-only"
                                                onChange={(event) =>
                                                    form.setData(
                                                        'cover_image',
                                                        event.currentTarget
                                                            .files?.[0] ?? null,
                                                    )
                                                }
                                            />
                                        </span>
                                        {form.errors.cover_image && (
                                            <span className="text-xs text-destructive">
                                                {form.errors.cover_image}
                                            </span>
                                        )}
                                    </label>
                                </div>

                                {displayedCover && (
                                    <div className="overflow-hidden rounded-2xl border">
                                        <img
                                            src={displayedCover}
                                            alt="پیش‌نمایش تصویر جلد"
                                            className="max-h-64 w-full object-cover"
                                        />
                                    </div>
                                )}

                                <div className="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-muted/45 p-4">
                                    <div className="space-y-2">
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
                                            />
                                            نمایش در بخش مقاله منتخب
                                        </label>
                                        <label className="flex items-center gap-2 text-sm font-semibold">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    form.data.status ===
                                                    'published'
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'status',
                                                        event.target.checked
                                                            ? 'published'
                                                            : 'draft',
                                                    )
                                                }
                                                className="size-4 accent-primary"
                                            />
                                            انتشار عمومی مقاله
                                        </label>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {editingId && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                onClick={resetEditor}
                                            >
                                                انصراف از ویرایش
                                            </Button>
                                        )}
                                        <Button
                                            type="submit"
                                            disabled={
                                                setupRequired ||
                                                form.processing ||
                                                form.data.title.trim().length <
                                                    4 ||
                                                form.data.excerpt.trim()
                                                    .length < 20 ||
                                                form.data.body.trim().length <
                                                    60
                                            }
                                        >
                                            {form.processing ? (
                                                'در حال ذخیره...'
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
                                {Object.entries(form.errors)
                                    .filter(
                                        ([key]) =>
                                            ![
                                                'title',
                                                'slug',
                                                'excerpt',
                                                'body',
                                                'category',
                                                'tags',
                                                'cover_image',
                                            ].includes(key),
                                    )
                                    .map(([key, error]) => (
                                        <p
                                            key={key}
                                            className="text-xs text-destructive"
                                        >
                                            {error}
                                        </p>
                                    ))}
                            </form>
                        </CardContent>
                    </Card>

                    <div className="space-y-4">
                        <Card className="overflow-hidden">
                            <CardHeader className="border-b">
                                <div className="flex items-center justify-between gap-3">
                                    <CardTitle>پیش‌نمایش زنده</CardTitle>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            setPreviewOpen((value) => !value)
                                        }
                                    >
                                        <Eye className="ml-2 size-4" />
                                        {previewOpen ? 'بستن' : 'نمایش'}
                                    </Button>
                                </div>
                            </CardHeader>
                            {previewOpen && (
                                <CardContent className="space-y-4 p-4">
                                    {displayedCover ? (
                                        <img
                                            src={displayedCover}
                                            alt=""
                                            className="aspect-[16/9] w-full rounded-xl object-cover"
                                        />
                                    ) : (
                                        <div className="grid aspect-[16/9] place-items-center rounded-xl bg-gradient-to-br from-primary/20 via-muted to-primary/5">
                                            <ImagePlus className="size-10 text-primary/70" />
                                        </div>
                                    )}
                                    <div className="flex items-center gap-2 text-xs font-bold text-primary">
                                        <span>
                                            {form.data.category || 'دسته‌بندی'}
                                        </span>
                                        <span>·</span>
                                        <span>پیش‌نمایش مقاله</span>
                                    </div>
                                    <h2 className="text-xl leading-9 font-black">
                                        {form.data.title || 'عنوان مقاله شما'}
                                    </h2>
                                    <p className="text-sm leading-7 text-muted-foreground">
                                        {form.data.excerpt ||
                                            'خلاصه مقاله در این قسمت نمایش داده می‌شود.'}
                                    </p>
                                    <div className="border-t pt-4">
                                        <InlinePreview value={form.data.body} />
                                    </div>
                                </CardContent>
                            )}
                        </Card>
                        <Card>
                            <CardContent className="space-y-3 p-4">
                                <div className="flex items-center gap-2 font-bold">
                                    <Sparkles className="size-4 text-primary" />{' '}
                                    نکته‌های انتشار
                                </div>
                                <p className="text-xs leading-6 text-muted-foreground">
                                    خلاصه مقاله در کارت‌های مجله نمایش داده می‌شود.
                                    از تصویر افقی باکیفیت استفاده کنید و برچسب‌ها
                                    را با کاما جدا کنید.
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
                                ویرایش، انتشار یا بازگرداندن مقاله به حالت
                                پیش‌نویس.
                            </p>
                        </div>
                        <span className="text-xs font-semibold text-muted-foreground">
                            {articles.total.toLocaleString('fa-IR')} مقاله
                        </span>
                    </div>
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
                                            alt=""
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
                                                        : 'bg-muted text-muted-foreground')
                                                }
                                            >
                                                {article.status === 'published'
                                                    ? 'منتشرشده'
                                                    : 'پیش‌نویس'}
                                            </span>
                                        </div>
                                        <h3 className="line-clamp-2 leading-7 font-black">
                                            {article.title}
                                        </h3>
                                        <p className="line-clamp-3 text-sm leading-6 text-muted-foreground">
                                            {article.excerpt}
                                        </p>
                                        <div className="flex items-center justify-between gap-2 border-t pt-3">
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
