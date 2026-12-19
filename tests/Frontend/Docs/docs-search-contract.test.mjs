import assert from 'node:assert/strict';
import test from 'node:test';
import {
    findDocsHighlightRanges,
    normalizeDocsText,
    searchDocsArticles,
} from '../../../resources/js/lib/docs-search.mjs';

void test('normalizes Arabic/Persian letter variants, diacritics and zero-width separators', () => {
    assert.equal(normalizeDocsText('ي كَتاب'), 'ی کتاب');
    assert.equal(normalizeDocsText('فضای‌کاری'), 'فضای کاری');
});

void test('matches all query words regardless of order or ZWNJ spelling', () => {
    const articles = [
        {
            slug: 'workspace',
            title: 'مدیریت فضای کاری',
            excerpt: 'شروع کار گروهی',
            category: 'فضای کاری و تیم',
            tags: ['عضو'],
            searchText: 'کار با چند فضای کاری',
        },
        {
            slug: 'account',
            title: 'مدیریت حساب',
            excerpt: 'تنظیمات پروفایل',
            category: 'حساب',
            tags: [],
            searchText: 'امنیت حساب کاربری',
        },
    ];
    assert.deepEqual(searchDocsArticles(articles, 'کاری فضای‌'), [articles[0]]);
    assert.deepEqual(searchDocsArticles(articles, 'حساب مدیریت'), [
        articles[1],
    ]);
    assert.deepEqual(searchDocsArticles(articles, 'فضای مشتری'), []);
});

void test('ranks title matches ahead of body-only matches', () => {
    const articles = [
        {
            slug: 'body-match',
            title: 'راهنمای عمومی',
            excerpt: 'راهنمای کار',
            category: 'شروع کار',
            tags: [],
            searchText: 'مدیریت مشتری و فروش',
        },
        {
            slug: 'title-match',
            title: 'مدیریت مشتری',
            excerpt: 'دفتر طرف‌های تجاری',
            category: 'مشتریان',
            tags: ['مشتری'],
            searchText: '',
        },
    ];
    assert.deepEqual(
        searchDocsArticles(articles, 'مشتری مدیریت').map(
            (article) => article.slug,
        ),
        ['title-match', 'body-match'],
    );
});

void test('maps highlight ranges back to the original string for Arabic-letter queries', () => {
    const value = 'پرونده مشتریان و تأمین‌کنندگان';
    const ranges = findDocsHighlightRanges(value, 'مشتريان تأمين');
    assert.deepEqual(
        ranges.map(({ start, end }) => value.slice(start, end)),
        ['مشتریان', 'تأمین'],
    );
});

void test('returns stable, non-overlapping highlight ranges for repeated terms', () => {
    const value = 'مشتری و مشتری';
    const ranges = findDocsHighlightRanges(value, 'مشتری');
    assert.deepEqual(
        ranges.map(({ start, end }) => value.slice(start, end)),
        ['مشتری', 'مشتری'],
    );
});
