const DIGIT_MAP = '۰۱۲۳۴۵۶۷۸۹';
const DECIMAL_SCALE = 10000n;

function parseFixedDecimalUnits(value: string): bigint | null {
    const match = /^(0|[1-9][0-9]{0,15})(?:\.([0-9]{1,4}))?$/.exec(
        value.trim(),
    );

    if (!match) {
        return null;
    }

    return (
        BigInt(match[1]) * DECIMAL_SCALE +
        BigInt((match[2] ?? '').padEnd(4, '0'))
    );
}

export function compareDecimalAmounts(
    left: string,
    right: string,
): number | null {
    const leftUnits = parseFixedDecimalUnits(left);
    const rightUnits = parseFixedDecimalUnits(right);

    if (leftUnits === null || rightUnits === null) {
        return null;
    }

    return leftUnits === rightUnits ? 0 : leftUnits < rightUnits ? -1 : 1;
}

export function remainingDecimalAmount(
    total: string,
    consumed: string,
): string | null {
    const totalUnits = parseFixedDecimalUnits(total);
    const consumedUnits = parseFixedDecimalUnits(consumed);

    if (totalUnits === null || consumedUnits === null) {
        return null;
    }

    return decimalFromUnits(
        totalUnits > consumedUnits ? totalUnits - consumedUnits : 0n,
    );
}

export function sumDecimalAmounts(values: string[]): string | null {
    let totalUnits = 0n;

    for (const value of values) {
        const units = parseFixedDecimalUnits(value);

        if (units === null) {
            return null;
        }

        totalUnits += units;
    }

    const maximumUnits = 9999999999999999n * DECIMAL_SCALE + 9999n;

    return totalUnits > maximumUnits ? null : decimalFromUnits(totalUnits);
}

export function decimalUnits(value: string): bigint {
    const match = /^(-?)(\d+)(?:\.(\d{1,4}))?$/.exec(value.trim());

    if (!match) {
        return 0n;
    }

    const [, sign, whole, fraction = ''] = match;
    const absolute =
        BigInt(whole) * DECIMAL_SCALE + BigInt((fraction + '0000').slice(0, 4));

    return sign === '-' ? -absolute : absolute;
}

export function decimalFromUnits(value: bigint): string {
    const negative = value < 0n;
    const absolute = negative ? -value : value;

    return (
        (negative ? '-' : '') +
        (absolute / DECIMAL_SCALE).toString() +
        '.' +
        (absolute % DECIMAL_SCALE).toString().padStart(4, '0')
    );
}

export function formatDecimalAmount(value: string): string {
    const normalized = value.trim();

    if (!/^-?\d+(?:\.\d{1,4})?$/.test(normalized)) {
        return value;
    }

    const units = decimalUnits(normalized);
    const negative = units < 0n;
    const absolute = negative ? -units : units;
    const whole = absolute / DECIMAL_SCALE;
    const fraction = (absolute % DECIMAL_SCALE)
        .toString()
        .padStart(4, '0')
        .replace(/0+$/, '');
    const formattedWhole = new Intl.NumberFormat('fa-IR').format(whole);
    const formattedFraction = fraction.replace(
        /\d/g,
        (digit) => DIGIT_MAP[Number(digit)],
    );

    return (
        (negative ? '−' : '') +
        formattedWhole +
        (formattedFraction ? '٫' + formattedFraction : '')
    );
}

export function formatCurrencyAmount(value: string, currency: string): string {
    return formatDecimalAmount(value) + ' ' + currency;
}

export function percentOfAmount(value: string, total: string): number {
    const totalUnits = decimalUnits(total);

    if (totalUnits <= 0n) {
        return 0;
    }

    return Number((decimalUnits(value) * 10000n) / totalUnits) / 100;
}

export function percentOfMaximum(value: string, maximum: string): number {
    const maximumUnits = decimalUnits(maximum);
    const valueUnits = decimalUnits(value);

    if (maximumUnits <= 0n || valueUnits <= 0n) {
        return 0;
    }

    return Number((valueUnits * 10000n) / maximumUnits) / 100;
}


type FinanceLocale = 'fa' | 'en' | 'zh' | 'fr' | 'ru';

function financeLocaleTag(locale: FinanceLocale): string {
    switch (locale) {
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

/**
 * Formats a decimal string without converting the amount to a JavaScript
 * floating-point number. This preserves exact cents/fractions for large
 * ledger values while following the selected locale's grouping and digits.
 */
export function formatDecimalAmountInLocale(
    value: string,
    locale: FinanceLocale,
): string {
    const normalized = value.trim();

    if (!/^-?\d+(?:\.\d{1,4})?$/.test(normalized)) {
        return value;
    }

    const units = decimalUnits(normalized);
    const negative = units < 0n;
    const absolute = negative ? -units : units;
    const whole = absolute / DECIMAL_SCALE;
    const fraction = (absolute % DECIMAL_SCALE)
        .toString()
        .padStart(4, '0')
        .replace(/0+$/, '');
    const tag = financeLocaleTag(locale);
    const wholeText = new Intl.NumberFormat(tag, {
        maximumFractionDigits: 0,
    }).format(whole);
    const digitFormatter = new Intl.NumberFormat(tag, {
        useGrouping: false,
        maximumFractionDigits: 0,
    });
    const localizedFraction = fraction.replace(
        /\d/g,
        (digit) => digitFormatter.format(Number(digit)),
    );
    const decimalSeparator =
        new Intl.NumberFormat(tag, {
            minimumFractionDigits: 1,
            maximumFractionDigits: 1,
        })
            .formatToParts(1.1)
            .find((part) => part.type === 'decimal')?.value ?? '.';

    return (
        (negative ? '−' : '') +
        wholeText +
        (localizedFraction ? decimalSeparator + localizedFraction : '')
    );
}

export function formatCurrencyAmountInLocale(
    value: string,
    currency: string,
    locale: FinanceLocale,
): string {
    return formatDecimalAmountInLocale(value, locale) + ' ' + currency;
}
