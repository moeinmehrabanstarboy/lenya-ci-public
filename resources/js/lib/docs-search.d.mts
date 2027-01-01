export type DocsSearchArticle = {
    title: string;
    excerpt: string;
    category: string;
    tags?: string[];
    searchText?: string;
    bodyText?: string;
};
export type DocsHighlightRange = { start: number; end: number };
export function normalizeDocsText(value: string): string;
export function searchDocsArticles<T extends DocsSearchArticle>(articles: T[], query: string): T[];
export function findDocsHighlightRanges(value: string, query: string): DocsHighlightRange[];
