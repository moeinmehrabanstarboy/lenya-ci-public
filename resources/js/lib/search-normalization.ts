/**
 * Normalize user-entered search text while preserving ordinary word boundaries.
 *
 * The mapping keeps Arabic-script keyboard variants and invisible formatting
 * characters from making otherwise identical Persian search terms diverge.
 */
export function normalizeSearchText(value: string, locale: string): string {
    return value
        .normalize('NFKC')
        .replace(/[\u064A\u0649]/g, '\u06CC')
        .replace(/\u0643/g, '\u06A9')
        .replace(/\u0640/g, '')
        .replace(/[\u064B-\u065F\u0670\u06D6-\u06ED]/g, '')
        .replace(/[\u200B-\u200F\u202A-\u202E\uFEFF]/g, '')
        .normalize('NFKD')
        .replace(/\p{M}/gu, '')
        .trim()
        .toLocaleLowerCase(locale === 'fa' ? 'fa-IR' : locale);
}
