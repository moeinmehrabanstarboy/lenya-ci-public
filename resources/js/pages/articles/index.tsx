import { Head, Link } from '@inertiajs/react';
import { formatPersianDate } from '@/lib/persian-calendar';
import { ArrowLeft, BookOpen, Clock3, Sparkles } from 'lucide-react';
import { useState } from 'react';

type ArticleCard = {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    category: string;
    cover_image_url: string | null;
    cover_image_alt: string;
    cover_caption: string | null;
    published_at: string;
    reading_minutes: number;
    author: { id: number; name: string } | null;
    tags: string[] | null;
};

type Props = {
    featuredArticle: ArticleCard | null;
    articles: {
        data: ArticleCard[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
};

function ArticleCardView({ article }: { article: ArticleCard }) {
    const [coverFailed, setCoverFailed] = useState(false);

    return (
        <article className="group overflow-hidden rounded-[1.6rem] border bg-card transition duration-300 hover:-translate-y-1 hover:shadow-xl">
            <Link href={'/articles/' + article.slug} className="block">
                {article.cover_image_url && !coverFailed ? (
                    <img
                        src={article.cover_image_url}
                        alt={article.cover_image_alt}
                        loading="lazy"
                        decoding="async"
                        onError={() => setCoverFailed(true)}
                        className="aspect-[16/9] w-full object-cover transition duration-500 group-hover:scale-[1.03]"
                    />
                ) : (
                    <div className="grid aspect-[16/9] place-items-center bg-gradient-to-br from-primary/15 via-muted to-primary/5">
                        <BookOpen className="size-10 text-primary/50" />
                    </div>
                )}
                {article.cover_image_url && article.cover_caption && (
                    <p className="px-5 pt-3 text-center text-xs text-muted-foreground">
                        {article.cover_caption}
                    </p>
                )}
                <div className="space-y-3 p-5">
                    <span className="inline-flex rounded-full bg-primary/10 px-3 py-1 text-xs font-bold text-primary">
                        {article.category}
                    </span>
                    <h2 className="text-xl leading-8 font-black transition group-hover:text-primary">
                        {article.title}
                    </h2>
                    <p className="line-clamp-3 text-sm leading-7 text-muted-foreground">
                        {article.excerpt}
                    </p>
                    <div className="flex flex-wrap items-center gap-3 border-t pt-3 text-xs text-muted-foreground">
                        <span>{article.author?.name ?? 'تیم لنیا'}</span>
                        <span className="inline-flex items-center gap-1">
                            <Clock3 className="size-3.5" />
                            {article.reading_minutes} دقیقه مطالعه
                        </span>
                        <time dateTime={article.published_at}>
                            {formatPersianDate(article.published_at)}
                        </time>
                    </div>
                </div>
            </Link>
        </article>
    );
}

export default function ArticlesIndex({ featuredArticle, articles }: Props) {
    return (
        <>
            <Head title="مجله لنیا" />
            <main
                dir="rtl"
                className="mx-auto max-w-7xl space-y-12 px-4 py-10 sm:px-6 lg:px-8"
            >
                <section className="relative overflow-hidden rounded-[2.2rem] bg-slate-950 px-6 py-12 text-white sm:px-10 lg:px-14">
                    <div className="pointer-events-none absolute -top-24 -left-20 size-80 rounded-full bg-cyan-400/20 blur-3xl" />
                    <div className="pointer-events-none absolute right-1/4 -bottom-28 size-80 rounded-full bg-indigo-500/20 blur-3xl" />
                    <div className="relative max-w-2xl">
                        <span className="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-xs font-bold text-cyan-200">
                            <Sparkles className="size-4" /> LENYA JOURNAL
                        </span>
                        <h1 className="mt-5 text-4xl leading-tight font-black sm:text-5xl">
                            ایده‌هایی برای ساختن{' '}
                            <span className="text-cyan-300">بهتر</span>
                        </h1>
                        <p className="mt-4 max-w-xl text-sm leading-8 text-slate-300 sm:text-base">
                            داستان‌ها، آموزش‌ها و تجربه‌هایی که مسیر کار و زندگی را
                            روشن‌تر می‌کنند.
                        </p>
                    </div>
                </section>

                {featuredArticle && (
                    <section>
                        <div className="mb-4 flex items-center gap-2 text-sm font-black text-primary">
                            <Sparkles className="size-4" /> مقاله منتخب
                        </div>
                        <Link
                            href={'/articles/' + featuredArticle.slug}
                            className="group grid overflow-hidden rounded-[2rem] border bg-card shadow-sm transition hover:shadow-xl lg:grid-cols-[1.1fr_0.9fr]"
                        >
                            {featuredArticle.cover_image_url ? (
                                <img
                                    src={featuredArticle.cover_image_url}
                                    alt={featuredArticle.cover_image_alt}
                                    className="h-full min-h-64 w-full object-cover"
                                />
                            ) : (
                                <div className="grid min-h-64 place-items-center bg-gradient-to-br from-primary/20 to-muted">
                                    <BookOpen className="size-14 text-primary/60" />
                                </div>
                            )}
                            <div className="flex flex-col justify-center p-6 sm:p-9">
                                <span className="text-xs font-bold text-primary">
                                    {featuredArticle.category}
                                </span>
                                <h2 className="mt-3 text-2xl leading-10 font-black sm:text-3xl">
                                    {featuredArticle.title}
                                </h2>
                                <p className="mt-3 text-sm leading-8 text-muted-foreground">
                                    {featuredArticle.excerpt}
                                </p>
                                <span className="mt-6 inline-flex items-center gap-2 font-bold text-primary">
                                    مطالعه مقاله{' '}
                                    <ArrowLeft className="size-4 transition group-hover:-translate-x-1" />
                                </span>
                            </div>
                        </Link>
                        {featuredArticle.cover_caption && (
                            <p className="mt-2 text-center text-xs text-muted-foreground">
                                {featuredArticle.cover_caption}
                            </p>
                        )}
                    </section>
                )}

                <section className="space-y-5">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="text-2xl font-black">
                                تازه‌ترین نوشته‌ها
                            </h2>
                            <p className="mt-2 text-sm text-muted-foreground">
                                جدیدترین مطالب منتشرشده در مجله لنیا
                            </p>
                        </div>
                        <span className="text-xs font-semibold text-muted-foreground">
                            {articles.total.toLocaleString('fa-IR')} مقاله
                        </span>
                    </div>
                    {articles.data.length ? (
                        <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                            {articles.data.map((article) => (
                                <ArticleCardView
                                    key={article.id}
                                    article={article}
                                />
                            ))}
                        </div>
                    ) : (
                        <div className="grid min-h-56 place-items-center rounded-[1.8rem] border border-dashed bg-card text-center">
                            <div>
                                <BookOpen className="mx-auto mb-3 size-9 text-muted-foreground/40" />
                                <p className="font-bold">
                                    هنوز نوشته‌ای منتشر نشده است.
                                </p>
                                <p className="mt-2 text-sm text-muted-foreground">
                                    به‌زودی مقاله‌های تازه در اینجا قرار می‌گیرند.
                                </p>
                            </div>
                        </div>
                    )}
                    {articles.links.length > 3 && (
                        <nav className="flex justify-center gap-2">
                            {articles.links
                                .filter((link) => link.url)
                                .map((link) => (
                                    <Link
                                        key={link.label}
                                        href={link.url!}
                                        className={
                                            'rounded-xl border px-4 py-2 text-sm font-bold ' +
                                            (link.active
                                                ? 'bg-primary text-primary-foreground'
                                                : 'bg-card hover:bg-muted')
                                        }
                                    >
                                        {link.label
                                            .replace('&laquo;', '‹')
                                            .replace('&raquo;', '›')}
                                    </Link>
                                ))}
                        </nav>
                    )}
                </section>
            </main>
        </>
    );
}
