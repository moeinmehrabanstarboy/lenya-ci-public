const ARABIC_DIACRITICS = /[\u064B-\u065F\u0670\u0640]/gu;
const FORMAT_CONTROLS = /[\u200B-\u200F\u202A-\u202E\u2066-\u2069]/gu;
const SEPARATORS = /[\s\p{P}\p{S}]/u;

function normalizeWithOffsets(value) {
    const source = String(value ?? '');
    let normalized = '';
    const starts = [];
    const ends = [];
    let sourceOffset = 0;

    for (const originalCharacter of source) {
        const start = sourceOffset;
        sourceOffset += originalCharacter.length;

        const chunk = originalCharacter
            .normalize('NFKC')
            .toLocaleLowerCase()
            .replace(/[يى]/gu, 'ی')
            .replace(/[ك]/gu, 'ک')
            .replace(ARABIC_DIACRITICS, '')
            .replace(FORMAT_CONTROLS, ' ');

        for (const normalizedCharacter of chunk) {
            const outputCharacter = SEPARATORS.test(normalizedCharacter)
                ? ' '
                : normalizedCharacter;

            for (let offset = 0; offset < outputCharacter.length; offset += 1) {
                const character = outputCharacter[offset];

                if (character === ' ' && normalized.endsWith(' ')) {
                    ends[ends.length - 1] = sourceOffset;
                    continue;
                }

                normalized += character;
                starts.push(start);
                ends.push(sourceOffset);
            }
        }
    }

    let first = 0;
    let last = normalized.length;
    while (first < last && normalized[first] === ' ') first += 1;
    while (last > first && normalized[last - 1] === ' ') last -= 1;

    return {
        text: normalized.slice(first, last),
        starts: starts.slice(first, last),
        ends: ends.slice(first, last),
    };
}

export function normalizeDocsText(value) {
    return normalizeWithOffsets(value).text;
}

function queryTokens(query) {
    return [...new Set(normalizeDocsText(query).split(' ').filter(Boolean))];
}

function articleFields(article) {
    return {
        title: normalizeDocsText(article.title),
        excerpt: normalizeDocsText(article.excerpt),
        category: normalizeDocsText(article.category),
        tags: normalizeDocsText((article.tags ?? []).join(' ')),
        body: normalizeDocsText(article.searchText ?? article.bodyText ?? ''),
    };
}

export function searchDocsArticles(articles, query) {
    const tokens = queryTokens(query);
    if (tokens.length === 0) return articles;

    return articles
        .map((article, index) => {
            const fields = articleFields(article);
            const searchable = Object.values(fields).join(' ');
            if (!tokens.every((token) => searchable.includes(token)))
                return null;

            let score = 0;
            for (const token of tokens) {
                if (fields.title.includes(token)) score += 12;
                if (fields.excerpt.includes(token)) score += 6;
                if (fields.tags.includes(token)) score += 5;
                if (fields.category.includes(token)) score += 3;
                if (fields.body.includes(token)) score += 1;
            }

            if (fields.title === normalizeDocsText(query)) score += 20;
            return { article, index, score };
        })
        .filter(Boolean)
        .sort(
            (left, right) =>
                right.score - left.score || left.index - right.index,
        )
        .map((entry) => entry.article);
}

export function findDocsHighlightRanges(value, query) {
    const tokens = queryTokens(query);
    if (tokens.length === 0) return [];

    const normalized = normalizeWithOffsets(value);
    const ranges = [];

    for (const token of tokens) {
        let searchFrom = 0;
        while (searchFrom < normalized.text.length) {
            const index = normalized.text.indexOf(token, searchFrom);
            if (index < 0) break;

            const start = normalized.starts[index];
            const end = normalized.ends[index + token.length - 1];
            if (Number.isInteger(start) && Number.isInteger(end) && end > start)
                ranges.push({ start, end });
            searchFrom = index + Math.max(1, token.length);
        }
    }

    ranges.sort(
        (left, right) => left.start - right.start || left.end - right.end,
    );
    return ranges.reduce((merged, range) => {
        const previous = merged[merged.length - 1];
        if (previous && range.start <= previous.end)
            previous.end = Math.max(previous.end, range.end);
        else merged.push({ ...range });
        return merged;
    }, []);
}
