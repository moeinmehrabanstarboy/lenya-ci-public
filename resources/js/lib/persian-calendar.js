const DAY_MS = 86_400_000;

const persianPartsFormatter = new Intl.DateTimeFormat(
    'en-US-u-ca-persian-nu-latn',
    {
        year: 'numeric',
        month: 'numeric',
        day: 'numeric',
        timeZone: 'UTC',
    },
);

const tehranGregorianPartsFormatter = new Intl.DateTimeFormat(
    'en-CA-u-nu-latn',
    {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        timeZone: 'Asia/Tehran',
    },
);

const persianNumberFormatter = new Intl.NumberFormat('fa-IR-u-nu-arabext', {
    useGrouping: false,
});

function partsToObject(parts) {
    return Object.fromEntries(
        parts
            .filter((part) => part.type !== 'literal' && part.type !== 'era')
            .map((part) => [part.type, Number.parseInt(part.value, 10)]),
    );
}

function isValidGregorianDate(year, month, day) {
    if (
        !Number.isInteger(year) ||
        !Number.isInteger(month) ||
        !Number.isInteger(day) ||
        month < 1 ||
        month > 12 ||
        day < 1 ||
        day > 31
    ) {
        return false;
    }

    const date = new Date(Date.UTC(year, month - 1, day));

    return (
        date.getUTCFullYear() === year &&
        date.getUTCMonth() === month - 1 &&
        date.getUTCDate() === day
    );
}

export function toLatinDigits(value) {
    return String(value).replace(/[۰-۹٠-٩]/g, (digit) => {
        const code = digit.charCodeAt(0);
        return String(code >= 0x06f0 ? code - 0x06f0 : code - 0x0660);
    });
}

export function toPersianDigits(value) {
    return String(value).replace(/\d/g, (digit) =>
        persianNumberFormatter.format(Number(digit)),
    );
}

export function gregorianToPersianParts(value) {
    const match =
        typeof value === 'string'
            ? value.match(/^(\d{4})-(\d{2})-(\d{2})/)
            : null;

    let date;

    if (match) {
        const [, year, month, day] = match.map(Number);
        if (!isValidGregorianDate(year, month, day)) return null;
        date = new Date(Date.UTC(year, month - 1, day));
    } else if (value instanceof Date && !Number.isNaN(value.getTime())) {
        date = new Date(
            Date.UTC(
                value.getUTCFullYear(),
                value.getUTCMonth(),
                value.getUTCDate(),
            ),
        );
    } else {
        return null;
    }

    const parts = partsToObject(persianPartsFormatter.formatToParts(date));

    return {
        year: parts.year,
        month: parts.month,
        day: parts.day,
    };
}

/**
 * Converts a Solar Hijri date to the Gregorian ISO calendar date.
 * Intl supplies the official Persian calendar rules; the short bounded scan
 * avoids a second, separately maintained leap-year implementation.
 */
export function persianToGregorianDate(year, month, day) {
    if (
        !Number.isInteger(year) ||
        !Number.isInteger(month) ||
        !Number.isInteger(day) ||
        year < 1 ||
        month < 1 ||
        month > 12 ||
        day < 1 ||
        day > 31
    ) {
        return null;
    }

    const firstCandidate = Date.UTC(year + 621, 0, 1);

    for (let offset = 0; offset < 450; offset += 1) {
        const date = new Date(firstCandidate + offset * DAY_MS);
        const parts = partsToObject(persianPartsFormatter.formatToParts(date));

        if (parts.year === year && parts.month === month && parts.day === day) {
            return [
                String(date.getUTCFullYear()).padStart(4, '0'),
                String(date.getUTCMonth() + 1).padStart(2, '0'),
                String(date.getUTCDate()).padStart(2, '0'),
            ].join('-');
        }
    }

    return null;
}

export function daysInPersianMonth(year, month) {
    if (!Number.isInteger(month) || month < 1 || month > 12) return 0;

    const first = persianToGregorianDate(year, month, 1);
    const next =
        month === 12
            ? persianToGregorianDate(year + 1, 1, 1)
            : persianToGregorianDate(year, month + 1, 1);

    if (!first || !next) return 0;

    return Math.round(
        (Date.parse(next + 'T00:00:00Z') - Date.parse(first + 'T00:00:00Z')) /
            DAY_MS,
    );
}

export function parsePersianDateInput(value) {
    const normalized = toLatinDigits(value).trim();
    if (!normalized) return '';

    const match = normalized.match(
        /^(\d{3,4})\s*[/.-]\s*(\d{1,2})\s*[/.-]\s*(\d{1,2})$/,
    );

    if (!match) return null;

    const [, year, month, day] = match.map(Number);

    // Keep user-entered years within the supported Solar Hijri range;
    // this also prevents ISO/Gregorian years from being reinterpreted as Jalali.
    if (year < 1200 || year > 1599) return null;

    const result = persianToGregorianDate(year, month, day);

    if (!result) return null;

    const roundTrip = gregorianToPersianParts(result);

    return roundTrip?.year === year &&
        roundTrip.month === month &&
        roundTrip.day === day
        ? result
        : null;
}

export function formatPersianDateInput(gregorianDate) {
    const parts = gregorianToPersianParts(gregorianDate);
    if (!parts) return '';

    return [
        toPersianDigits(String(parts.year)),
        toPersianDigits(String(parts.month).padStart(2, '0')),
        toPersianDigits(String(parts.day).padStart(2, '0')),
    ].join('/');
}

export function getTehranTodayGregorianDate(now = new Date()) {
    const parts = partsToObject(
        tehranGregorianPartsFormatter.formatToParts(now),
    );

    return [
        String(parts.year).padStart(4, '0'),
        String(parts.month).padStart(2, '0'),
        String(parts.day).padStart(2, '0'),
    ].join('-');
}

export function getTehranTodayPersianParts(now = new Date()) {
    return gregorianToPersianParts(getTehranTodayGregorianDate(now));
}

export function getTehranNowDateTime(now = new Date()) {
    const formatter = new Intl.DateTimeFormat('en-CA-u-nu-latn', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone: 'Asia/Tehran',
    });
    const parts = partsToObject(formatter.formatToParts(now));

    return (
        String(parts.year).padStart(4, '0') +
        '-' +
        String(parts.month).padStart(2, '0') +
        '-' +
        String(parts.day).padStart(2, '0') +
        'T' +
        String(parts.hour).padStart(2, '0') +
        ':' +
        String(parts.minute).padStart(2, '0')
    );
}

export function normalizeTimeInput(value) {
    const normalized = toLatinDigits(value).trim();
    if (!normalized) return '';

    const match = normalized.match(/^(\d{1,2}):(\d{2})$/);
    if (!match) return null;

    const hours = Number(match[1]);
    const minutes = Number(match[2]);

    if (hours > 23 || minutes > 59) return null;

    return (
        String(hours).padStart(2, '0') + ':' + String(minutes).padStart(2, '0')
    );
}

export function formatPersianTimeInput(value) {
    const normalized = normalizeTimeInput(value);
    return normalized ? toPersianDigits(normalized) : '';
}

const supportedDisplayLocales = ['fa', 'en', 'zh', 'fr', 'ru'];

function activeDisplayLocale(locale) {
    const candidate =
        locale ??
        (typeof document !== 'undefined'
            ? document.documentElement?.lang
            : null) ??
        'fa';
    const language = String(candidate).trim().toLowerCase().split(/[-_]/)[0];

    return supportedDisplayLocales.includes(language) ? language : 'fa';
}

function displayLocaleTag(locale) {
    switch (activeDisplayLocale(locale)) {
        case 'en':
            return 'en-GB';
        case 'zh':
            return 'zh-CN';
        case 'fr':
            return 'fr-FR';
        case 'ru':
            return 'ru-RU';
        default:
            return 'fa-IR';
    }
}

/**
 * Legacy name retained for existing call sites. Calendar selection follows
 * the active Lenya interface language: Solar Hijri for fa and Gregorian for
 * en, zh, fr and ru. Values remain canonical Gregorian ISO dates.
 */
export function formatPersianDate(value, timeZone = 'Asia/Tehran', locale) {
    if (!value) return '—';

    const date =
        typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
            ? new Date(value + 'T12:00:00Z')
            : new Date(value);

    if (Number.isNaN(date.getTime())) return '—';

    const language = activeDisplayLocale(locale);
    const calendar = language === 'fa' ? 'persian' : 'gregory';

    return new Intl.DateTimeFormat(
        displayLocaleTag(language) + '-u-ca-' + calendar,
        {
            dateStyle: 'medium',
            timeZone,
        },
    ).format(date);
}

/**
 * Legacy name retained for existing call sites. The active language controls
 * the calendar while the supplied IANA timezone controls the displayed time.
 */
export function formatPersianDateTime(
    value,
    timeZone = 'Asia/Tehran',
    locale,
) {
    if (!value) return '—';

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';

    const language = activeDisplayLocale(locale);
    const calendar = language === 'fa' ? 'persian' : 'gregory';

    return new Intl.DateTimeFormat(
        displayLocaleTag(language) + '-u-ca-' + calendar,
        {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone,
        },
    ).format(date);
}
