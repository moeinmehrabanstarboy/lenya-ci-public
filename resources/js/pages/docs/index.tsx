import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowUpRight,
    BookOpen,
    Command,
    FileText,
    Search,
    Sparkles,
} from 'lucide-react';
import {
    Fragment,
    type FormEvent,
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import {
    findDocsHighlightRanges,
    searchDocsArticles,
} from '@/lib/docs-search.mjs';
import {
    DocsSidebar,
    type DocsArticleSummary,
    type DocsCategory,
} from '@/components/docs-sidebar';
import { markOnboardingStepCompleted } from '@/lib/onboarding-progress';

type Article = DocsArticleSummary & {
    categorySlug: string;
    category: string;
    tags: string[];
    searchText: string;
    featured?: boolean;
    updatedAt: string;
};

function Highlight({ value, query }: { value: string; query: string }) {
    const ranges = findDocsHighlightRanges(value, query);
    if (ranges.length === 0) return <>{value}</>;

    const segments: { text: string; highlighted: boolean }[] = [];
    let cursor = 0;

    for (const range of ranges) {
        if (range.start > cursor)
            segments.push({
                text: value.slice(cursor, range.start),
                highlighted: false,
            });
        segments.push({
            text: value.slice(range.start, range.end),
            highlighted: true,
        });
        cursor = range.end;
    }

    if (cursor < value.length)
        segments.push({ text: value.slice(cursor), highlighted: false });

    return (
        <>
            {segments.map((segment, index) =>
                segment.highlighted ? (
                    <mark className="lenya-docs-highlight" key={index}>
                        {segment.text}
                    </mark>
                ) : (
                    <Fragment key={index}>{segment.text}</Fragment>
                ),
            )}
        </>
    );
}

export default function DocsIndex({
    categories,
    articles,
    query = '',
}: {
    categories: DocsCategory[];
    articles: Article[];
    query?: string;
}) {
    const { auth } = usePage<{
        auth?: { user?: unknown };
    }>().props;
    const hasAuthenticatedUser = Boolean(auth?.user);
    const [search, setSearch] = useState(query);
    const searchRef = useRef<HTMLInputElement>(null);

    useEffect(() => setSearch(query), [query]);

    useEffect(() => {
        if (hasAuthenticatedUser) {
            void markOnboardingStepCompleted('learning');
        }
    }, [hasAuthenticatedUser]);

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;
            const editing =
                target?.isContentEditable ||
                ['INPUT', 'TEXTAREA', 'SELECT'].includes(target?.tagName ?? '');
            if (
                (event.key.toLowerCase() === 'k' &&
                    (event.metaKey || event.ctrlKey)) ||
                (event.key === '/' && !editing)
            ) {
                event.preventDefault();
                searchRef.current?.focus();
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const filteredArticles = useMemo(
        () => searchDocsArticles(articles, search),
        [articles, search],
    );

    const featured = articles.filter((article) => article.featured);
    const selectedGuides = articles
        .filter((article) => article.popular)
        .slice(0, 6);
    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/docs', search.trim() ? { q: search.trim() } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <>
            <Head title="راهنمای جامع لنیا | Lenya Docs">
                <meta
                    name="description"
                    content="راهنمای رسمی لنیا؛ آموزش شروع کار، فضای کاری، هوش مصنوعی، امور مالی و امکانات کسب‌وکار."
                />
            </Head>
            <div className="lenya-docs-page">
                <div className="lenya-docs-layout-grid">
                    <DocsSidebar categories={categories} />
                    <main id="docs-main" className="lenya-docs-home-main">
                        <section className="lenya-docs-hero">
                            <div className="lenya-docs-eyebrow">
                                <span className="lenya-docs-eyebrow-dot" /> مرکز
                                راهنمای رسمی لنیا
                            </div>
                            <h1>
                                هر چیزی که برای کار با <span>لنیا</span> نیاز
                                داری.
                            </h1>
                            <p>
                                از اولین ورود تا گردش‌کارهای پیشرفته، راهنماهای
                                روشن و مرحله‌به‌مرحله برای شناخت قابلیت‌های در
                                دسترس لنیا.
                            </p>
                            <form
                                className="lenya-docs-search"
                                role="search"
                                onSubmit={submitSearch}
                            >
                                <Search className="size-5 shrink-0" />
                                <input
                                    ref={searchRef}
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="در راهنماها جست‌وجو کن؛ مثلاً فضای کاری یا اشتراک..."
                                    aria-label="جست‌وجو در مستندات لنیا"
                                    autoComplete="off"
                                />
                                {search && (
                                    <button
                                        type="button"
                                        className="lenya-docs-search-clear"
                                        onClick={() => {
                                            setSearch('');
                                            router.get(
                                                '/docs',
                                                {},
                                                {
                                                    preserveState: true,
                                                    replace: true,
                                                },
                                            );
                                        }}
                                    >
                                        پاک کردن
                                    </button>
                                )}
                                <kbd>
                                    <Command className="size-3" /> K
                                </kbd>
                                <button
                                    type="submit"
                                    className="lenya-docs-search-submit"
                                >
                                    جست‌وجو
                                </button>
                            </form>
                            <div className="lenya-docs-search-hint">
                                میانبر صفحه‌کلید: <kbd>/</kbd> یا{' '}
                                <kbd>Ctrl K</kbd> · جست‌وجو در عنوان، توضیحات،
                                برچسب‌ها و متن مقاله
                            </div>
                        </section>
                        {search.trim() ? (
                            <section
                                className="lenya-docs-section"
                                aria-live="polite"
                            >
                                <div className="lenya-docs-section-heading">
                                    <div>
                                        <span className="lenya-docs-section-kicker">
                                            نتایج جست‌وجو
                                        </span>
                                        <h2>نتایج برای «{search}»</h2>
                                    </div>
                                    <span className="lenya-docs-result-count">
                                        {filteredArticles.length} راهنما
                                    </span>
                                </div>
                                {filteredArticles.length ? (
                                    <div className="lenya-docs-results">
                                        {filteredArticles.map((article) => (
                                            <Link
                                                href={'/docs/' + article.slug}
                                                className="lenya-docs-result"
                                                key={article.slug}
                                            >
                                                <span className="lenya-docs-result-icon">
                                                    <FileText className="size-5" />
                                                </span>
                                                <span className="min-w-0">
                                                    <small>
                                                        {article.category}
                                                    </small>
                                                    <strong>
                                                        <Highlight
                                                            value={
                                                                article.title
                                                            }
                                                            query={search}
                                                        />
                                                    </strong>
                                                    <span>
                                                        <Highlight
                                                            value={
                                                                article.excerpt
                                                            }
                                                            query={search}
                                                        />
                                                    </span>
                                                    <em>
                                                        {article.readingMinutes}{' '}
                                                        دقیقه مطالعه
                                                    </em>
                                                </span>
                                                <ArrowUpRight className="lenya-docs-result-arrow size-4" />
                                            </Link>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="lenya-docs-empty">
                                        <Search className="size-7" />
                                        <strong>
                                            راهنمایی با این عبارت پیدا نشد.
                                        </strong>
                                        <p>
                                            عبارت کوتاه‌تری امتحان کن یا از
                                            دسته‌بندی‌ها برای مرور محتوا استفاده
                                            کن.
                                        </p>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setSearch('');
                                                router.get(
                                                    '/docs',
                                                    {},
                                                    {
                                                        preserveState: true,
                                                        replace: true,
                                                    },
                                                );
                                            }}
                                        >
                                            نمایش همه راهنماها
                                        </button>
                                    </div>
                                )}
                            </section>
                        ) : (
                            <>
                                <section className="lenya-docs-section">
                                    <div className="lenya-docs-section-heading">
                                        <div>
                                            <span className="lenya-docs-section-kicker">
                                                برای شروع
                                            </span>
                                            <h2>مسیرهای پیشنهادی</h2>
                                        </div>
                                        <Link
                                            href="/docs/start-with-lenya"
                                            prefetch
                                            className="lenya-docs-text-link"
                                        >
                                            شروع از ابتدا{' '}
                                            <ArrowLeft className="size-4" />
                                        </Link>
                                    </div>
                                    <div className="lenya-docs-feature-grid">
                                        {featured.map((article, index) => (
                                            <Link
                                                href={'/docs/' + article.slug}
                                                prefetch
                                                className={
                                                    'lenya-docs-feature-card lenya-docs-feature-card-' +
                                                    index
                                                }
                                                key={article.slug}
                                            >
                                                <span className="lenya-docs-feature-icon">
                                                    {index === 0 ? (
                                                        <BookOpen className="size-5" />
                                                    ) : (
                                                        <Sparkles className="size-5" />
                                                    )}
                                                </span>
                                                <span className="lenya-docs-feature-category">
                                                    {article.category}
                                                </span>
                                                <strong>{article.title}</strong>
                                                <span>{article.excerpt}</span>
                                                <em>
                                                    {article.readingMinutes}{' '}
                                                    دقیقه مطالعه{' '}
                                                    <ArrowLeft className="size-4" />
                                                </em>
                                            </Link>
                                        ))}
                                    </div>
                                </section>
                                <section className="lenya-docs-section">
                                    <div className="lenya-docs-section-heading">
                                        <div>
                                            <span className="lenya-docs-section-kicker">
                                                کتابخانه راهنماها
                                            </span>
                                            <h2>بر اساس موضوع مرور کن</h2>
                                        </div>
                                    </div>
                                    <div className="lenya-docs-category-grid">
                                        {categories.map((category) => (
                                            <a
                                                href={
                                                    '#category-' + category.slug
                                                }
                                                className="lenya-docs-category-card"
                                                key={category.slug}
                                            >
                                                <span className="lenya-docs-category-icon">
                                                    {category.title.slice(0, 1)}
                                                </span>
                                                <strong>
                                                    {category.title}
                                                </strong>
                                                <span>
                                                    {category.description}
                                                </span>
                                                <em>
                                                    {category.articleCount}{' '}
                                                    راهنما{' '}
                                                    <ArrowLeft className="size-4" />
                                                </em>
                                            </a>
                                        ))}
                                    </div>
                                </section>
                                <section className="lenya-docs-section">
                                    <div className="lenya-docs-section-heading">
                                        <div>
                                            <span className="lenya-docs-section-kicker">
                                                برای مرور سریع
                                            </span>
                                            <h2>راهنماهای منتخب</h2>
                                        </div>
                                    </div>
                                    <div className="lenya-docs-popular-list">
                                        {selectedGuides.map(
                                            (article, index) => (
                                                <Link
                                                    href={
                                                        '/docs/' + article.slug
                                                    }
                                                    key={article.slug}
                                                    className="lenya-docs-popular-item"
                                                >
                                                    <span>
                                                        {String(
                                                            index + 1,
                                                        ).padStart(2, '0')}
                                                    </span>
                                                    <strong>
                                                        {article.title}
                                                    </strong>
                                                    <small>
                                                        {article.category} ·{' '}
                                                        {article.readingMinutes}{' '}
                                                        دقیقه
                                                    </small>
                                                    <ArrowLeft className="size-4" />
                                                </Link>
                                            ),
                                        )}
                                    </div>
                                </section>
                                <section className="lenya-docs-section lenya-docs-category-sections">
                                    {categories.map((category) => (
                                        <div
                                            id={'category-' + category.slug}
                                            className="lenya-docs-category-section"
                                            key={category.slug}
                                        >
                                            <div className="lenya-docs-category-section-heading">
                                                <h2>{category.title}</h2>
                                                <span>
                                                    {category.articleCount}{' '}
                                                    راهنما
                                                </span>
                                            </div>
                                            <div className="lenya-docs-category-links">
                                                {category.items.map((item) => (
                                                    <Link
                                                        href={
                                                            '/docs/' + item.slug
                                                        }
                                                        key={item.slug}
                                                    >
                                                        <FileText className="size-4" />
                                                        <span>
                                                            <strong>
                                                                {item.title}
                                                            </strong>
                                                            <small>
                                                                {item.excerpt}
                                                            </small>
                                                        </span>
                                                        <ArrowLeft className="size-4" />
                                                    </Link>
                                                ))}
                                            </div>
                                        </div>
                                    ))}
                                </section>
                            </>
                        )}
                        <div className="lenya-docs-home-help">
                            <span className="lenya-docs-help-icon">
                                <Sparkles className="size-5" />
                            </span>
                            <div>
                                <strong>پاسخ پرسشت را پیدا نکردی؟</strong>
                                <p>
                                    از بخش پشتیبانی داخل وب‌سایت لنیا برای پیگیری
                                    موضوع کمک بگیر.
                                </p>
                            </div>
                            <Link href="/" className="lenya-docs-text-link">
                                رفتن به لنیا <ArrowLeft className="size-4" />
                            </Link>
                        </div>
                    </main>
                </div>
            </div>
        </>
    );
}
