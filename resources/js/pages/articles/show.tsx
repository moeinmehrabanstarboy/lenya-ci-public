import { Head, Link } from '@inertiajs/react';
import { ArrowRight, BookOpen, Clock3 } from 'lucide-react';
import { useState } from 'react';

type Article = {
    title: string;
    slug: string;
    excerpt: string;
    category: string;
    tags: string[] | null;
    cover_image_alt: string;
    cover_caption: string | null;
    cover_image_absolute_url: string | null;
    seo_title: string | null;
    seo_description: string | null;
    social_title: string | null;
    social_description: string | null;
    canonical_url: string | null;
    cover_image_url: string | null;
    published_at: string;
    reading_minutes: number;
    author: { id: number; name: string } | null;
    bodyHtml: string;
};

export default function ArticleShow({
    article,
    isPreview = false,
}: {
    article: Article;
    isPreview?: boolean;
}) {
    const [coverFailed, setCoverFailed] = useState(false);

    return (
        <>
            <Head title={article.seo_title || article.title}>
                <meta
                    name="description"
                    content={article.seo_description || article.excerpt}
                />
                {isPreview && <meta name="robots" content="noindex,nofollow" />}
                <meta property="og:type" content="article" />
                <meta
                    property="og:title"
                    content={
                        article.social_title ||
                        article.seo_title ||
                        article.title
                    }
                />
                <meta
                    property="og:description"
                    content={
                        article.social_description ||
                        article.seo_description ||
                        article.excerpt
                    }
                />
                <meta
                    property="og:image"
                    content={article.cover_image_absolute_url || ''}
                />
                <meta
                    property="og:image:alt"
                    content={article.cover_image_alt}
                />
                <meta
                    name="twitter:card"
                    content={
                        article.cover_image_url
                            ? 'summary_large_image'
                            : 'summary'
                    }
                />
                {!isPreview && article.canonical_url && (
                    <link rel="canonical" href={article.canonical_url} />
                )}
            </Head>
            <main
                dir="rtl"
                className="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:py-14"
            >
                {isPreview && (
                    <div
                        role="status"
                        className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm"
                    >
                        <span className="font-semibold">
                            پیش‌نمایش خصوصی؛ این نسخه هنوز در مجله عمومی منتشر
                            نشده است.
                        </span>
                        <Link
                            href="/admin/growth/articles"
                            className="font-bold text-primary"
                        >
                            بازگشت به مدیریت مقاله‌ها
                        </Link>
                    </div>
                )}
                <nav className="mb-7 flex items-center gap-2 text-sm text-muted-foreground">
                    <Link
                        href="/articles"
                        className="font-semibold hover:text-primary"
                    >
                        مجله لنیا
                    </Link>
                    <span>/</span>
                    <span className="truncate text-foreground">
                        {article.title}
                    </span>
                </nav>
                <article>
                    <header className="space-y-5">
                        <span className="inline-flex rounded-full bg-primary/10 px-3 py-1 text-xs font-bold text-primary">
                            {article.category}
                        </span>
                        <h1 className="text-3xl leading-[1.5] font-black tracking-tight sm:text-5xl">
                            {article.title}
                        </h1>
                        <p className="text-base leading-9 text-muted-foreground sm:text-lg">
                            {article.excerpt}
                        </p>
                        <div className="flex flex-wrap items-center gap-4 border-y py-4 text-xs text-muted-foreground">
                            <span className="font-bold text-foreground">
                                {article.author?.name ?? 'تیم لنیا'}
                            </span>
                            <time dateTime={article.published_at}>
                                {new Date(
                                    article.published_at,
                                ).toLocaleDateString('fa-IR')}
                            </time>
                            <span className="inline-flex items-center gap-1">
                                <Clock3 className="size-4" />
                                {article.reading_minutes} دقیقه مطالعه
                            </span>
                        </div>
                    </header>
                    {article.cover_image_url && !coverFailed && (
                        <img
                            src={article.cover_image_url}
                            alt={article.cover_image_alt}
                            loading="eager"
                            decoding="async"
                            onError={() => setCoverFailed(true)}
                            className="mt-8 aspect-[16/9] w-full rounded-[1.8rem] object-cover shadow-lg"
                        />
                    )}
                    {article.cover_image_url && coverFailed && (
                        <div
                            role="status"
                            className="mt-8 grid aspect-[16/9] place-items-center rounded-[1.8rem] bg-muted text-sm text-muted-foreground"
                        >
                            <BookOpen className="mb-2 size-8" />
                            تصویر این مقاله در دسترس نیست.
                        </div>
                    )}
                    {article.cover_caption && (
                        <p className="mt-2 text-center text-xs text-muted-foreground">
                            {article.cover_caption}
                        </p>
                    )}
                    <div
                        className="lenya-article-body mt-10 text-base leading-9"
                        dangerouslySetInnerHTML={{ __html: article.bodyHtml }}
                    />
                    {article.tags && article.tags.length > 0 && (
                        <div className="mt-10 flex flex-wrap gap-2 border-t pt-6">
                            {article.tags.map((tag) => (
                                <span
                                    key={tag}
                                    className="rounded-full bg-muted px-3 py-1.5 text-xs font-semibold text-muted-foreground"
                                >
                                    #{tag}
                                </span>
                            ))}
                        </div>
                    )}
                    <div className="mt-12 rounded-[1.6rem] bg-muted/60 p-6 sm:p-8">
                        <div className="flex items-center gap-3">
                            <span className="grid size-11 place-items-center rounded-2xl bg-primary/10 text-primary">
                                <BookOpen className="size-5" />
                            </span>
                            <div>
                                <h2 className="font-black">
                                    نوشته‌های بیشتر در مجله لنیا
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    مطالب تازه را دنبال کنید و ایده‌های جدید پیدا
                                    کنید.
                                </p>
                            </div>
                        </div>
                        <Link
                            href="/articles"
                            className="mt-5 inline-flex items-center gap-2 font-bold text-primary"
                        >
                            بازگشت به فهرست مقاله‌ها{' '}
                            <ArrowRight className="size-4" />
                        </Link>
                    </div>
                </article>
            </main>
        </>
    );
}
