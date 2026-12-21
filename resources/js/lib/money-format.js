const PERSIAN_DIGITS = '۰۱۲۳۴۵۶۷۸۹';
const ARABIC_DIGITS = '٠١٢٣٤٥٦٧٨٩';
const SUPPORTED_LOCALES = ['fa', 'en', 'zh', 'fr', 'ru'];

function normalizeLocale(locale = 'fa') {
    return SUPPORTED_LOCALES.includes(locale) ? locale : 'fa';
}

function localeTag(locale) {
    switch (normalizeLocale(locale)) {
        case 'fa':
            return 'fa-IR';
        case 'zh':
            return 'zh-CN';
        case 'fr':
            return 'fr-FR';
        case 'ru':
            return 'ru-RU';
        default:
            return 'en-GB';
    }
}

function localeSeparators(locale = 'fa') {
    const tag = localeTag(locale);
    const parts = new Intl.NumberFormat(tag).formatToParts(12345.6);
    return {
        group: parts.find((part) => part.type === 'group')?.value ?? ',',
        decimal: parts.find((part) => part.type === 'decimal')?.value ?? '.',
    };
}

function toAsciiDigit(character) {
    const persianIndex = PERSIAN_DIGITS.indexOf(character);
    if (persianIndex >= 0) return String(persianIndex);

    const arabicIndex = ARABIC_DIGITS.indexOf(character);
    if (arabicIndex >= 0) return String(arabicIndex);

    return character;
}

function isMoneyDigit(character) {
    return /[0-9۰-۹٠-٩]/.test(character);
}

function isDecimalToken(character, locale, decimalSeparator) {
    return (
        character === decimalSeparator ||
        character === '٫' ||
        (normalizeLocale(locale) === 'fa' && character === '.')
    );
}

export function normalizeMoneyInput(value, maximumFractionDigits = 4, locale = 'fa') {
    const normalizedLocale = normalizeLocale(locale);
    const { decimal: decimalSeparator } = localeSeparators(normalizedLocale);
    const fractionLimit = Math.max(0, Math.floor(maximumFractionDigits));
    let whole = '';
    let fraction = '';
    let hasDecimal = false;

    for (const originalCharacter of String(value)) {
        const character = toAsciiDigit(originalCharacter);

        if (/^\d$/.test(character)) {
            if (hasDecimal) {
                if (fraction.length < fractionLimit) fraction += character;
            } else {
                whole += character;
            }
            continue;
        }

        if (isDecimalToken(character, normalizedLocale, decimalSeparator)) {
            if (!hasDecimal && fractionLimit > 0) hasDecimal = true;
            continue;
        }

        // All supported locale grouping marks are discarded, never treated as decimals.
        if (
            character === localeSeparators(normalizedLocale).group ||
            character === ',' ||
            character === '.' ||
            character === '٬' ||
            character === '،' ||
            character === ' ' ||
            character === '\u00a0' ||
            character === '\u202f'
        ) {
            continue;
        }
    }

    whole = whole.replace(/^0+(?=\d)/, '');

    if (whole === '' && (hasDecimal || fraction !== '')) whole = '0';
    if (whole === '' && !hasDecimal) return '';

    return whole + (hasDecimal && fractionLimit > 0 ? '.' + fraction : '');
}

export function formatMoneyInput(value, maximumFractionDigits = 4, locale = 'fa') {
    const normalizedLocale = normalizeLocale(locale);
    const normalized = normalizeMoneyInput(value, maximumFractionDigits, normalizedLocale);
    if (normalized === '') return '';

    const [whole = '0', fraction] = normalized.split('.');
    const tag = localeTag(normalizedLocale);
    const grouped = new Intl.NumberFormat(tag, {
        maximumFractionDigits: 0,
    }).format(BigInt(whole || '0'));
    const decimalSeparator = localeSeparators(normalizedLocale).decimal;
    const digitFormatter = new Intl.NumberFormat(tag, {
        useGrouping: false,
        maximumFractionDigits: 0,
    });
    const localizedFraction = fraction?.replace(/\d/g, (digit) =>
        digitFormatter.format(Number(digit)),
    );

    return fraction === undefined
        ? grouped
        : grouped + decimalSeparator + (localizedFraction ?? '');
}

export function formatRialAsToman(value, locale = 'fa') {
    const normalized = normalizeMoneyInput(value, 4, locale);
    if (!normalized) return '';

    const [whole = '0', fraction = ''] = normalized.split('.');
    const rialUnits =
        BigInt(whole || '0') * 10000n + BigInt((fraction + '0000').slice(0, 4));

    // Two decimal places in toman; round half up without floating-point loss.
    const tomanHundredths = (rialUnits + 500n) / 1000n;
    const tomanWhole = tomanHundredths / 100n;
    const tomanFraction = (tomanHundredths % 100n)
        .toString()
        .padStart(2, '0')
        .replace(/0+$/, '');
    const canonical = tomanWhole.toString() + (tomanFraction ? '.' + tomanFraction : '');

    return formatMoneyInput(canonical, 2, locale);
}

export function countMoneyTokens(value, locale = 'fa') {
    const normalizedLocale = normalizeLocale(locale);
    const decimalSeparator = localeSeparators(normalizedLocale).decimal;
    return Array.from(String(value)).filter((character) =>
        isMoneyDigit(character) ||
        isDecimalToken(character, normalizedLocale, decimalSeparator),
    ).length;
}

export function caretAfterMoneyTokens(formattedValue, tokenCount, locale = 'fa') {
    if (tokenCount <= 0) return 0;

    const normalizedLocale = normalizeLocale(locale);
    const { group, decimal } = localeSeparators(normalizedLocale);
    let seen = 0;

    for (let index = 0; index < formattedValue.length; index += 1) {
        const character = formattedValue[index];
        if (
            isMoneyDigit(character) ||
            character === decimal ||
            character === '٫' ||
            (normalizedLocale === 'fa' && character === '.')
        ) {
            seen += 1;
            if (seen >= tokenCount) {
                while (
                    formattedValue[index + 1] === group ||
                    formattedValue[index + 1] === '٬'
                ) {
                    index += 1;
                }
                return index + 1;
            }
        }
    }

    return formattedValue.length;
}
