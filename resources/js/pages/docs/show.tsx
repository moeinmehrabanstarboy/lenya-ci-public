import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    BookOpen,
    Check,
    Clock3,
    FileText,
    MessageCircle,
    ThumbsDown,
    ThumbsUp,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    DocsSidebar,
    type DocsArticleSummary,
    type DocsCategory,
} from '@/components/docs-sidebar';

type Article = DocsArticleSummary & {
    categorySlug: string;
    category: string;
    tags: string[];
    publishedAt: string;
    updatedAt: string;
    status: string;
    access: string;
    level: string;
    bodyHtml: string;
    toc: { id: string; title: string; level: number }[];
    feedback: 'yes' | 'no' | null;
};

export default function DocsShow({
    categories,
    article,
    relatedArticles,
    previousArticle,
    nextArticle,
}: {
    categories: DocsCategory[];
    article: Article;
    relatedArticles: DocsArticleSummary[];
    previousArticle: DocsArticleSummary | null;
    nextArticle: DocsArticleSummary | null;
}) {
    const articleRef = useRef<HTMLElement>(null);
    const [activeHeading, setActiveHeading] = useState(
        article.toc[0]?.id ?? '',
    );
    const [feedback, setFeedback] = useState<'yes' | 'no' | null>(
        article.feedback,
    );
    const [feedbackBusy, setFeedbackBusy] = useState(false);
    const [feedbackError, setFeedbackError] = useState('');

    useEffect(() => {
        setFeedback(article.feedback);
    }, [article.slug, article.feedback]);

    useEffect(() => {
        const root = articleRef.current;
        if (!root) return;
        const headings = Array.from(
            root.querySelectorAll<HTMLElement>('h2[id], h3[id]'),
        );
        if (!headings.length) return;
        const observer = new IntersectionObserver(
            (entries) => {
                const visible = entries
                    .filter((entry) => entry.isIntersecting)
                    .sort(
                        (a, b) =>
                            a.boundingClientRect.top - b.boundingClientRect.top,
                    );
                if (visible[0])
                    setActiveHeading((visible[0].target as HTMLElement).id);
            },
            { rootMargin: '-15% 0px -70% 0px', threshold: [0, 1] },
        );
        headings.forEach((heading) => observer.observe(heading));
        return () => observer.disconnect();
    }, [article.slug, article.bodyHtml]);

    useEffect(() => {
        const root = articleRef.current;
        if (!root) return;
        root.querySelectorAll('pre').forEach((block) => {
            if (block.querySelector('.lenya-docs-copy-code')) return;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'lenya-docs-copy-code';
            button.setAttribute('aria-label', 'کپی کردن کد');
            button.textContent = 'کپی';
            button.addEventListener('click', async () => {
                const code =
                    block.querySelector('code')?.textContent ??
                    block.textContent ??
                    '';
                try {
                    await navigator.clipboard.writeText(code);
                    button.textContent = 'کپی شد';
                } catch {
                    button.textContent = 'کپی ناموفق';
                }
            });
            block.appendChild(button);
        });
    }, [article.slug, article.bodyHtml]);

    const submitFeedback = (value: 'yes' | 'no') => {
        if (feedbackBusy || feedback) return;

        setFeedbackBusy(true);
        setFeedbackError('');

        router.post(
            '/docs/' + article.slug + '/feedback',
            { helpful: value === 'yes' },
            {
                preserveScroll: true,
                onSuccess: () => setFeedback(value),
                onError: () =>
                    setFeedbackError('ثبت بازخورد انجام نشد. دوباره تلاش کن.'),
                onFinish: () => setFeedbackBusy(false),
            },
        );
    };

    return (
        <>
            <Head title={article.title + ' | Lenya Docs'}>
                <meta name="description" content={article.excerpt} />
                <meta property="og:type" content="article" />
                <meta property="og:title" content={article.title} />
                <meta property="og:description" content={article.excerpt} />
            </Head>
            <div className="lenya-docs-page lenya-docs-article-page">
                <div className="lenya-docs-article-grid">
                    <DocsSidebar
                        categories={categories}
                        activeSlug={article.slug}
                    />
                    <main id="docs-main" className="lenya-docs-article-main">
                        <nav
                            className="lenya-docs-breadcrumb"
                            aria-label="مسیر صفحه"
                        >
                            <Link href="/docs">مستندات</Link>
                            <span>/</span>
                            <span>{article.category}</span>
                            <span>/</span>
                            <strong>{article.title}</strong>
                        </nav>
                        <header className="lenya-docs-article-heading">
                            <span className="lenya-docs-article-category">
                                {article.category}
                            </span>
                            <h1>{article.title}</h1>
                            <p>{article.excerpt}</p>
                            <div className="lenya-docs-article-meta">
                                <span>
                                    <Clock3 className="size-4" />{' '}
                                    {article.readingMinutes} دقیقه مطالعه
                                </span>
                                <span>
                                    <FileText className="size-4" /> سطح{' '}
                                    {article.level}
                                </span>
                                <span>
                                    انتشار:{' '}
                                    {new Date(
                                        article.publishedAt + 'T12:00:00',
                                    ).toLocaleDateString('fa-IR')}
                                </span>
                                <span>
                                    به‌روزرسانی:{' '}
                                    {new Date(
                                        article.updatedAt + 'T12:00:00',
                                    ).toLocaleDateString('fa-IR')}
                                </span>
                            </div>
                        </header>
                        <div className="lenya-docs-article-note">
                            <BookOpen className="size-5" />
                            <span>
                                این راهنما بر اساس مسیرها و قابلیت‌های قابل
                                مشاهده در نسخه فعلی لنیا نوشته شده است. دسترسی
                                بعضی عملیات به نقش و پلن فعال وابسته است.
                            </span>
                        </div>
                        <article
                            ref={articleRef}
                            className="lenya-docs-prose"
                            dangerouslySetInnerHTML={{
                                __html: article.bodyHtml,
                            }}
                        />
                        {article.tags.length > 0 && (
                            <div className="lenya-docs-tags">
                                {article.tags.map((tag) => (
                                    <span key={tag}>#{tag}</span>
                                ))}
                            </div>
                        )}
                        <section
                            className="lenya-docs-feedback"
                            aria-live="polite"
                        >
                            <div>
                                <strong>این راهنما برایت مفید بود؟</strong>
                                <span>
                                    بازخورد بدون ثبت شناسه حساب یا نشانی IP
                                    ذخیره می‌شود.
                                </span>
                            </div>
                            {feedback ? (
                                <span className="lenya-docs-feedback-thanks">
                                    <Check className="size-4" />
                                    ممنون از بازخوردت
                                </span>
                            ) : (
                                <div className="lenya-docs-feedback-actions">
                                    <button
                                        type="button"
                                        disabled={feedbackBusy}
                                        onClick={() => submitFeedback('yes')}
                                    >
                                        <ThumbsUp className="size-4" />
                                        {feedbackBusy ? 'در حال ثبت…' : 'بله'}
                                    </button>
                                    <button
                                        type="button"
                                        disabled={feedbackBusy}
                                        onClick={() => submitFeedback('no')}
                                    >
                                        <ThumbsDown className="size-4" />
                                        {feedbackBusy ? 'در حال ثبت…' : 'نه'}
                                    </button>
                                </div>
                            )}
                            {feedbackError ? (
                                <p
                                    className="lenya-docs-feedback-error"
                                    role="alert"
                                >
                                    {feedbackError}
                                </p>
                            ) : null}
                        </section>
                        {(previousArticle || nextArticle) && (
                            <nav
                                className="lenya-docs-pagination"
                                aria-label="ناوبری مقاله"
                            >
                                {previousArticle ? (
                                    <Link
                                        href={'/docs/' + previousArticle.slug}
                                        prefetch
                                    >
                                        <small>
                                            <ArrowRight className="size-4" />{' '}
                                            مقاله قبلی
                                        </small>
                                        <strong>{previousArticle.title}</strong>
                                    </Link>
                                ) : (
                                    <span />
                                )}
                                {nextArticle ? (
                                    <Link href={'/docs/' + nextArticle.slug} prefetch>
                                        <small>
                                            مقاله بعدی{' '}
                                            <ArrowLeft className="size-4" />
                                        </small>
                                        <strong>{nextArticle.title}</strong>
                                    </Link>
                                ) : (
                                    <span />
                                )}
                            </nav>
                        )}
                        {relatedArticles.length > 0 && (
                            <section className="lenya-docs-related">
                                <h2>راهنماهای مرتبط</h2>
                                <div>
                                    {relatedArticles.map((item) => (
                                        <Link
                                            href={'/docs/' + item.slug}
                                            prefetch
                                            key={item.slug}
                                        >
                                            <FileText className="size-4" />
                                            <span>{item.title}</span>
                                            <ArrowLeft className="size-4" />
                                        </Link>
                                    ))}
                                </div>
                            </section>
                        )}
                        <div className="lenya-docs-support">
                            <MessageCircle className="size-5" />
                            <span>
                                <strong>هنوز به کمک نیاز داری؟</strong>
                                <small>
                                    برای پیگیری، به وب‌سایت لنیا برگرد و از
                                    مسیرهای پشتیبانی محصول استفاده کن.
                                </small>
                            </span>
                            <Link href="/">
                                رفتن به لنیا <ArrowLeft className="size-4" />
                            </Link>
                        </div>
                    </main>
                    <aside className="lenya-docs-toc">
                        <strong>در این مقاله</strong>
                        {article.toc.length ? (
                            <nav aria-label="فهرست مطالب">
                                {article.toc.map((item) => (
                                    <a
                                        href={'#' + item.id}
                                        key={item.id}
                                        className={
                                            (item.level === 3
                                                ? 'is-nested '
                                                : '') +
                                            (activeHeading === item.id
                                                ? 'is-active'
                                                : '')
                                        }
                                        aria-current={
                                            activeHeading === item.id
                                                ? 'location'
                                                : undefined
                                        }
                                    >
                                        {item.title}
                                    </a>
                                ))}
                            </nav>
                        ) : (
                            <p>این راهنما فهرست بخش‌بندی‌شده ندارد.</p>
                        )}
                        <Link href="/docs" className="lenya-docs-toc-back">
                            همه راهنماها <ArrowLeft className="size-4" />
                        </Link>
                    </aside>
                </div>
            </div>
        </>
    );
}
