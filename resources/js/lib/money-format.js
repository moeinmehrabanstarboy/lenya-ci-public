const PERSIAN_DIGITS = '۰۱۲۳۴۵۶۷۸۹';
const ARABIC_DIGITS = '٠١٢٣٤٥٦٧٨٩';

function toAsciiDigit(character) {
    const persianIndex = PERSIAN_DIGITS.indexOf(character);
    if (persianIndex >= 0) return String(persianIndex);

    const arabicIndex = ARABIC_DIGITS.indexOf(character);
    if (arabicIndex >= 0) return String(arabicIndex);

    return character;
}

function toPersianDigits(value) {
    return value.replace(/\d/g, (digit) => PERSIAN_DIGITS[Number(digit)]);
}

export function normalizeMoneyInput(value, maximumFractionDigits = 4) {
    let whole = '';
    let fraction = '';
    let hasDecimal = false;

    for (const originalCharacter of String(value)) {
        const character = toAsciiDigit(originalCharacter);

        if (/^\d$/.test(character)) {
            if (hasDecimal) {
                if (fraction.length < maximumFractionDigits)
                    fraction += character;
            } else {
                whole += character;
            }
            continue;
        }

        if (
            (character === '.' || character === '٫' || character === '．') &&
            !hasDecimal
        ) {
            hasDecimal = true;
            continue;
        }

        // Commas and Arabic thousands separators are grouping marks, not decimals.
        if (
            character === ',' ||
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

    return (
        whole + (hasDecimal && maximumFractionDigits > 0 ? '.' + fraction : '')
    );
}

export function formatMoneyInput(value, maximumFractionDigits = 4) {
    const normalized = normalizeMoneyInput(value, maximumFractionDigits);
    if (normalized === '') return '';

    const [whole, fraction] = normalized.split('.');
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '٬');
    const formattedWhole = toPersianDigits(grouped);

    return fraction === undefined
        ? formattedWhole
        : formattedWhole + '٫' + toPersianDigits(fraction);
}

export function formatRialAsToman(value) {
    const normalized = normalizeMoneyInput(value, 4);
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
    const groupedWhole = tomanWhole
        .toString()
        .replace(/\B(?=(\d{3})+(?!\d))/g, '٬');

    return (
        toPersianDigits(groupedWhole) +
        (tomanFraction ? '٫' + toPersianDigits(tomanFraction) : '')
    );
}

export function countMoneyTokens(value) {
    return (String(value).match(/[0-9۰-۹٠-٩]|[.٫．]/g) ?? []).length;
}

export function caretAfterMoneyTokens(formattedValue, tokenCount) {
    if (tokenCount <= 0) return 0;

    let seen = 0;
    for (let index = 0; index < formattedValue.length; index += 1) {
        if (/[۰-۹]|٫/.test(formattedValue[index])) {
            seen += 1;
            if (seen >= tokenCount) {
                while (formattedValue[index + 1] === '٬') index += 1;
                return index + 1;
            }
        }
    }

    return formattedValue.length;
}
