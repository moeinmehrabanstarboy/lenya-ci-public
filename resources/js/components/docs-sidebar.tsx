import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { ChevronDown, ChevronLeft, FileText } from 'lucide-react';

export type DocsArticleSummary = {
    slug: string;
    title: string;
    excerpt: string;
    categorySlug?: string;
    category?: string;
    readingMinutes: number;
    popular?: boolean;
    searchText?: string;
    tags?: string[];
};

export type DocsCategory = {
    slug: string;
    title: string;
    description: string;
    icon: string;
    articleCount: number;
    items: DocsArticleSummary[];
};

export function DocsSidebar({
    categories,
    activeSlug,
}: {
    categories: DocsCategory[];
    activeSlug?: string;
}) {
    const activeCategory = categories.find((category) =>
        category.items.some((item) => item.slug === activeSlug),
    )?.slug;
    const [expanded, setExpanded] = useState<string[]>(
        activeCategory ? [activeCategory] : ['getting-started'],
    );
    const toggle = (slug: string) =>
        setExpanded((current) =>
            current.includes(slug)
                ? current.filter((item) => item !== slug)
                : [...current, slug],
        );

    const navigation = (
        <nav className="lenya-docs-side-groups" aria-label="دسته‌بندی راهنماها">
            {categories.map((category) => {
                const isOpen = expanded.includes(category.slug);
                const isCurrent = category.slug === activeCategory;
                return (
                    <section
                        className="lenya-docs-side-group"
                        key={category.slug}
                    >
                        <button
                            type="button"
                            className={
                                'lenya-docs-side-toggle' +
                                (isCurrent ? ' is-current' : '')
                            }
                            aria-expanded={isOpen}
                            onClick={() => toggle(category.slug)}
                        >
                            <span>{category.title}</span>
                            <span className="lenya-docs-side-count">
                                {category.articleCount}
                            </span>
                            <ChevronDown
                                className={
                                    'size-4 transition-transform' +
                                    (isOpen ? ' rotate-180' : '')
                                }
                            />
                        </button>
                        {isOpen && (
                            <ul className="lenya-docs-side-items">
                                {category.items.map((item) => (
                                    <li key={item.slug}>
                                        <Link
                                            href={'/docs/' + item.slug}
                                            prefetch
                                            aria-current={
                                                activeSlug === item.slug
                                                    ? 'page'
                                                    : undefined
                                            }
                                            className={
                                                'lenya-docs-side-link' +
                                                (activeSlug === item.slug
                                                    ? ' is-active'
                                                    : '')
                                            }
                                        >
                                            <FileText className="size-3.5 shrink-0" />
                                            <span>{item.title}</span>
                                            {activeSlug === item.slug && (
                                                <ChevronLeft className="ml-auto size-3.5 shrink-0" />
                                            )}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                );
            })}
        </nav>
    );

    return (
        <aside className="lenya-docs-sidebar">
            <div className="lenya-docs-sidebar-heading">
                <span>راهنمای محصول</span>
                <Link href="/docs" className="lenya-docs-sidebar-home">
                    همه راهنماها
                </Link>
            </div>
            <div className="lenya-docs-side-desktop">{navigation}</div>
            <details className="lenya-docs-side-mobile">
                <summary>
                    فهرست راهنماها <ChevronDown className="size-4" />
                </summary>
                {navigation}
            </details>
        </aside>
    );
}
