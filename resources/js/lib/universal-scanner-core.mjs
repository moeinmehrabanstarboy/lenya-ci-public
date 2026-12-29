const MAX_SCAN_LENGTH = 512;
const CAMERA_DEDUPE_WINDOW_MS = 850;
const MIN_HID_INTER_KEY_DELAY_MS = 20;
const MAX_HID_INTER_KEY_DELAY_MS = 1000;
const MAX_CAMERA_HISTORY_ENTRIES = 256;
const SCAN_QUANTITY_SCALE = 10000n;
const MAX_SCAN_QUANTITY_UNITS = 1000000000n * SCAN_QUANTITY_SCALE;

function scanQuantityUnits(value) {
    const match = /^(\d{1,10})(?:\.(\d{1,4}))?$/u.exec(String(value).trim());
    if (!match) return null;

    const units =
        BigInt(match[1]) * SCAN_QUANTITY_SCALE +
        BigInt((match[2] ?? '').padEnd(4, '0'));
    return units <= MAX_SCAN_QUANTITY_UNITS ? units : null;
}

function scanQuantityFromUnits(units) {
    const whole = units / SCAN_QUANTITY_SCALE;
    const fraction = (units % SCAN_QUANTITY_SCALE)
        .toString()
        .padStart(4, '0')
        .replace(/0+$/u, '');
    return whole.toString() + (fraction ? '.' + fraction : '');
}

function incrementScanQuantity(value) {
    const units = scanQuantityUnits(value);
    if (
        units === null ||
        units + SCAN_QUANTITY_SCALE > MAX_SCAN_QUANTITY_UNITS
    ) {
        return null;
    }
    return scanQuantityFromUnits(units + SCAN_QUANTITY_SCALE);
}

function containsForbiddenControlCharacters(value) {
    for (let index = 0; index < value.length; index += 1) {
        const code = value.charCodeAt(index);
        if (
            code <= 0x08 ||
            (code >= 0x0b && code <= 0x0c) ||
            (code >= 0x0e && code <= 0x1c) ||
            (code >= 0x1e && code <= 0x1f)
        ) {
            return true;
        }
    }

    return false;
}

const FORMAT_ALIASES = new Map([
    ['EAN13', 'EAN-13'],
    ['EAN8', 'EAN-8'],
    ['UPCA', 'UPC-A'],
    ['UPCE', 'UPC-E'],
    ['CODE128', 'Code 128'],
    ['CODE39', 'Code 39'],
    ['ITF', 'ITF'],
    ['ITF14', 'ITF-14'],
    ['GS1128', 'GS1-128'],
    ['GS1', 'GS1'],
    ['GS1DATAMATRIX', 'GS1 DataMatrix'],
    ['GS1QRCODE', 'GS1 QR Code'],
    ['CODE93', 'Code 93'],
    ['MICROQRCODE', 'Micro QR Code'],
    ['PDF417', 'PDF417'],
    ['AZTEC', 'Aztec'],
    ['DATABAR', 'GS1 DataBar'],
    ['GS1DATABAR', 'GS1 DataBar'],
    ['DATABAREXP', 'GS1 DataBar Expanded'],
    ['DATABAREXPANDED', 'GS1 DataBar Expanded'],
    ['GS1DATABAREXP', 'GS1 DataBar Expanded'],
    ['GS1DATABAREXPANDED', 'GS1 DataBar Expanded'],
    ['DATABARLTD', 'GS1 DataBar Limited'],
    ['DATABARLIMITED', 'GS1 DataBar Limited'],
    ['GS1DATABARLTD', 'GS1 DataBar Limited'],
    ['GS1DATABARLIMITED', 'GS1 DataBar Limited'],
    ['QRCODE', 'QR Code'],
    ['DATAMATRIX', 'Data Matrix'],
]);

const GS1_FIXED_LENGTHS = Object.freeze({
    '00': 18,
    '01': 14,
    '02': 14,
    '03': 14,
    11: 6,
    12: 6,
    13: 6,
    15: 6,
    16: 6,
    17: 6,
    20: 2,
    402: 17,
    410: 13,
    411: 13,
    412: 13,
    413: 13,
    414: 13,
    415: 13,
    416: 13,
    417: 13,
    422: 3,
    424: 3,
    425: 3,
    426: 3,
    8006: 18,
    8017: 18,
    8018: 18,
    8026: 18,
});

const GS1_VARIABLE_RULES = Object.freeze({
    10: { min: 1, max: 20, characterSet: 'x' },
    21: { min: 1, max: 20, characterSet: 'x' },
    22: { min: 1, max: 20, characterSet: 'x' },
    30: { min: 1, max: 8, numeric: true },
    37: { min: 1, max: 8, numeric: true },
    90: { min: 1, max: 30, characterSet: 'x' },
    91: { min: 1, max: 90, characterSet: 'x' },
    92: { min: 1, max: 90, characterSet: 'x' },
    93: { min: 1, max: 90, characterSet: 'x' },
    94: { min: 1, max: 90, characterSet: 'x' },
    95: { min: 1, max: 90, characterSet: 'x' },
    96: { min: 1, max: 90, characterSet: 'x' },
    97: { min: 1, max: 90, characterSet: 'x' },
    98: { min: 1, max: 90, characterSet: 'x' },
    99: { min: 1, max: 90, characterSet: 'x' },
    235: { min: 1, max: 28, characterSet: 'x' },
    240: { min: 1, max: 30, characterSet: 'x' },
    241: { min: 1, max: 30, characterSet: 'x' },
    242: { min: 1, max: 6, numeric: true },
    243: { min: 1, max: 20, characterSet: 'x' },
    250: { min: 1, max: 30, characterSet: 'x' },
    251: { min: 1, max: 30, characterSet: 'x' },
    253: {
        min: 13,
        max: 30,
        numericPrefix: 13,
        suffixCharacterSet: 'x',
        checkDigitLength: 13,
    },
    254: { min: 1, max: 20, characterSet: 'x' },
    255: { min: 13, max: 25, numeric: true, checkDigitLength: 13 },
    400: { min: 1, max: 30, characterSet: 'x' },
    401: { min: 1, max: 30, characterSet: 'x' },
    403: { min: 1, max: 30, characterSet: 'x' },
    420: { min: 1, max: 20, characterSet: 'x' },
    421: { min: 4, max: 12, numericPrefix: 3, suffixCharacterSet: 'x' },
    423: { min: 4, max: 15, numeric: true },
    427: { min: 1, max: 3, characterSet: 'x' },
    7003: {
        min: 10,
        max: 10,
        numeric: true,
        validLengths: [10],
        dateTime: true,
    },
    7004: { min: 0, max: 4, numeric: true },
    7005: { min: 1, max: 12, characterSet: 'x' },
    7006: { min: 6, max: 6, numeric: true, validLengths: [6], date: true },
    7007: {
        min: 6,
        max: 12,
        numeric: true,
        validLengths: [6, 12],
        datePair: true,
    },
    7008: { min: 1, max: 3, characterSet: 'x' },
    7009: { min: 1, max: 10, characterSet: 'x' },
    7010: { min: 1, max: 2, characterSet: 'x' },
    7011: {
        min: 6,
        max: 10,
        numeric: true,
        validLengths: [6, 10],
        dateTime: true,
    },
    7020: { min: 1, max: 20, characterSet: 'x' },
    7021: { min: 1, max: 20, characterSet: 'x' },
    7022: { min: 1, max: 20, characterSet: 'x' },
    8001: { min: 14, max: 14, numeric: true, validLengths: [14] },
    8002: { min: 1, max: 20, characterSet: 'x' },
    8003: {
        min: 14,
        max: 30,
        numericPrefix: 14,
        prefixStartsWith: '0',
        suffixCharacterSet: 'x',
        checkDigitLength: 14,
    },
    8004: { min: 1, max: 30, characterSet: 'x' },
    8005: { min: 6, max: 6, numeric: true, validLengths: [6] },
    8008: {
        min: 8,
        max: 12,
        numeric: true,
        validLengths: [8, 10, 12],
        dateTime: true,
    },
    8010: { min: 5, max: 30, characterSet: 'y' },
    8011: { min: 1, max: 12, numeric: true },
    8012: { min: 1, max: 20, characterSet: 'x' },
    8013: { min: 1, max: 25, characterSet: 'x' },
    8019: { min: 1, max: 10, numeric: true },
    8030: { min: 1, max: 90, characterSet: 'z' },
});

const GS1_MEASURE_AI_PREFIXES = Object.freeze([
    '310',
    '311',
    '312',
    '313',
    '314',
    '315',
    '316',
    '320',
    '321',
    '322',
    '323',
    '324',
    '325',
    '326',
    '327',
    '330',
    '331',
    '332',
    '333',
    '334',
    '335',
    '336',
    '337',
    '340',
    '341',
    '342',
    '343',
    '344',
    '345',
    '346',
    '347',
    '350',
    '351',
    '352',
    '353',
    '354',
    '355',
    '356',
    '357',
    '360',
    '361',
    '362',
    '363',
    '364',
    '365',
    '366',
    '367',
]);

const GS1_X82_REGEX = /^[!%-?A-Z_a-z"]+$/u;
const GS1_Y_REGEX = /^[A-Z0-9/#-]{5,30}$/u;
const GS1_Z_REGEX = /^[0-9A-Za-z_-]{1,90}$/u;
const GS1_DATE_AIS = new Set(['11', '12', '13', '15', '16', '17']);
const GS1_TRACEABILITY_AIS = Object.freeze([
    '00',
    '10',
    '11',
    '13',
    '15',
    '16',
    '17',
    '20',
    '21',
    '22',
    '250',
    '7003',
    '7004',
    '7005',
    '7006',
    '7007',
    '7008',
    '7009',
    '7010',
    '7011',
    '7020',
    '7021',
    '7022',
    '8001',
    '8002',
    '8003',
    '8004',
    '8005',
    '8006',
    '8008',
    '8010',
    '8011',
    '8012',
    '8013',
    '8017',
    '8018',
    '8019',
    '8026',
    '8030',
    '90',
    '91',
    '92',
    '93',
    '94',
    '95',
    '96',
    '97',
    '98',
    '99',
]);

const GS1_SERIAL_AIS = new Set([
    '21',
    '250',
    '8002',
    '8004',
    '8006',
    '8011',
    '8026',
]);
const GS1_INTERNAL_AIS = new Set([
    '90',
    '91',
    '92',
    '93',
    '94',
    '95',
    '96',
    '97',
    '98',
    '99',
]);

const GS1_CHECK_DIGIT_AIS = new Set([
    '00',
    '01',
    '02',
    '03',
    '402',
    '410',
    '411',
    '412',
    '413',
    '414',
    '415',
    '416',
    '417',
    '8017',
    '8018',
]);

function gs1KnownAis() {
    const values = [
        ...Object.keys(GS1_FIXED_LENGTHS),
        ...Object.keys(GS1_VARIABLE_RULES),
    ];

    for (const prefix of GS1_MEASURE_AI_PREFIXES) {
        for (let decimal = 0; decimal <= 5; decimal += 1) {
            values.push(prefix + decimal);
        }
    }

    for (const prefix of ['390', '391', '392', '393']) {
        for (let decimal = 0; decimal <= 9; decimal += 1) {
            values.push(prefix + decimal);
        }
    }

    return [...new Set(values)].sort(
        (left, right) => right.length - left.length,
    );
}

const GS1_KNOWN_AIS = Object.freeze(gs1KnownAis());
const GS1_PARSE_ENTRIES = Symbol('gs1-parse-entries');

export function normalizeScanValue(input) {
    if (typeof input !== 'string')
        throw new TypeError('Barcode values must be strings.');
    return input.replace(/(?:\r\n|[\r\n])+$/u, '');
}

export function isGs1InternalAi(ai) {
    return GS1_INTERNAL_AIS.has(String(ai));
}

/**
 * Returns true when a GS1 scan carries data beyond the product GTIN.
 * Product/quantity-only draft adapters must not silently discard supplemental
 * lot, expiry, serial, logistics, measurement, or organization-private fields.
 */
const GS1_PRIMARY_IDENTIFIER_AIS = new Set(['01', '02', '03']);

export function hasGs1SupplementalMetadata(gs1) {
    if (!gs1 || typeof gs1 !== 'object' || Array.isArray(gs1)) return false;

    return Object.entries(gs1).some(
        ([ai, value]) =>
            !GS1_PRIMARY_IDENTIFIER_AIS.has(ai) &&
            typeof value === 'string' &&
            value.length > 0,
    );
}

export function canonicalBarcodeFormat(format) {
    if (typeof format !== 'string' || format.trim() === '') return null;
    const key = format.toUpperCase().replace(/[^A-Z0-9]/gu, '');
    return FORMAT_ALIASES.get(key) ?? null;
}

export function looksLikeGs1(input, format = null) {
    if (typeof input !== 'string') return false;
    const canonical = canonicalBarcodeFormat(format);

    return (
        [
            'GS1',
            'GS1-128',
            'GS1 DataMatrix',
            'GS1 QR Code',
            'GS1 DataBar',
            'GS1 DataBar Expanded',
            'GS1 DataBar Limited',
        ].includes(canonical) ||
        [']C1', ']d2', ']Q3', ']e0'].some((prefix) =>
            input.startsWith(prefix),
        ) ||
        /^\(\d{2,4}\)/u.test(input) ||
        input.includes('\x1d')
    );
}

export function hasValidMod10CheckDigit(value) {
    if (!/^\d+$/u.test(value) || value.length < 2) return false;
    const body = value.slice(0, -1);
    const expected = Number(value.at(-1));
    let sum = 0;
    let weight = 3;
    for (let index = body.length - 1; index >= 0; index -= 1) {
        sum += Number(body[index]) * weight;
        weight = weight === 3 ? 1 : 3;
    }
    return (10 - (sum % 10)) % 10 === expected;
}

function isValidUpcE(value) {
    if (!/^[01]\d{7}$/u.test(value)) return false;
    const numberSystem = value[0];
    const digits = value.slice(1, 7);
    const [d1, d2, d3, d4, d5, d6] = digits;
    const expanded =
        Number(d6) <= 2
            ? numberSystem + d1 + d2 + d6 + '0000' + d3 + d4 + d5
            : Number(d6) === 3
              ? numberSystem + d1 + d2 + d3 + '00000' + d4 + d5
              : Number(d6) === 4
                ? numberSystem + d1 + d2 + d3 + d4 + '00000' + d5
                : numberSystem + d1 + d2 + d3 + d4 + d5 + '0000' + d6;
    return hasValidMod10CheckDigit(expanded + value[7]);
}

function gs1Metadata(ai) {
    if (Object.hasOwn(GS1_FIXED_LENGTHS, ai)) {
        const fixed = GS1_FIXED_LENGTHS[ai];
        return {
            fixed,
            min: fixed,
            max: fixed,
            numeric: true,
            numericPrefix: 0,
            characterSet: null,
            suffixCharacterSet: null,
            checkDigitLength:
                ai === '8006' || ai === '8026'
                    ? 14
                    : GS1_CHECK_DIGIT_AIS.has(ai)
                      ? fixed
                      : 0,
            date: GS1_DATE_AIS.has(ai),
            prefixStartsWith: null,
            validLengths: null,
            dateTime: false,
            datePair: false,
        };
    }

    const rule = GS1_VARIABLE_RULES[ai];
    if (rule) {
        return {
            fixed: null,
            min: rule.min,
            max: rule.max,
            numeric: rule.numeric === true,
            numericPrefix: rule.numericPrefix ?? 0,
            characterSet: rule.characterSet ?? null,
            suffixCharacterSet: rule.suffixCharacterSet ?? null,
            checkDigitLength: rule.checkDigitLength ?? 0,
            date: rule.date === true,
            prefixStartsWith: rule.prefixStartsWith ?? null,
            validLengths: rule.validLengths ?? null,
            dateTime: rule.dateTime === true,
            datePair: rule.datePair === true,
            noLeadingZero: rule.noLeadingZero === true,
        };
    }

    if (
        GS1_MEASURE_AI_PREFIXES.some(
            (prefix) =>
                ai.startsWith(prefix) &&
                /^[0-5]$/u.test(ai.slice(prefix.length)),
        )
    ) {
        return {
            fixed: 6,
            min: 6,
            max: 6,
            numeric: true,
            numericPrefix: 0,
            characterSet: null,
            suffixCharacterSet: null,
            checkDigitLength: 0,
            date: false,
            prefixStartsWith: null,
            validLengths: null,
            dateTime: false,
            datePair: false,
        };
    }

    if (/^39[02]\d$/u.test(ai)) {
        return {
            fixed: null,
            min: 1,
            max: 15,
            numeric: true,
            numericPrefix: 0,
            characterSet: null,
            suffixCharacterSet: null,
            checkDigitLength: 0,
            date: false,
            prefixStartsWith: null,
            validLengths: null,
            dateTime: false,
            datePair: false,
        };
    }

    if (/^39[13]\d$/u.test(ai)) {
        return {
            fixed: null,
            min: 4,
            max: 18,
            numeric: true,
            numericPrefix: 3,
            characterSet: null,
            suffixCharacterSet: null,
            checkDigitLength: 0,
            date: false,
            prefixStartsWith: null,
            validLengths: null,
            dateTime: false,
            datePair: false,
        };
    }

    throw new Error('Unsupported GS1 application identifier: ' + ai);
}

function resolveGs1CalendarYear(twoDigitYear, currentYear) {
    const currentTwoDigitYear = currentYear % 100;
    const difference = twoDigitYear - currentTwoDigitYear;
    let year = Math.floor(currentYear / 100) * 100 + twoDigitYear;

    // GS1 General Specifications §7.12: the two-digit year is interpreted
    // relative to the current year, within a 49-year past / 50-year future
    // window. A difference of +51..+99 means previous century; -50..-99
    // means next century.
    if (difference >= 51) year -= 100;
    else if (difference <= -50) year += 100;

    return year;
}

function isValidGs1Date(value, currentYear) {
    if (!/^\d{6}$/u.test(value)) return false;
    const year = resolveGs1CalendarYear(Number(value.slice(0, 2)), currentYear);
    const month = Number(value.slice(2, 4));
    const day = Number(value.slice(4, 6));
    if (month < 1 || month > 12 || day > 31) return false;
    if (day === 0) return true;
    const date = new Date(Date.UTC(year, month - 1, day));
    return (
        date.getUTCFullYear() === year &&
        date.getUTCMonth() === month - 1 &&
        date.getUTCDate() === day
    );
}

function gs1DateSortKey(value, currentYear) {
    const year = resolveGs1CalendarYear(Number(value.slice(0, 2)), currentYear);
    const month = Number(value.slice(2, 4));
    const day = Number(value.slice(4, 6));
    const calendarDay =
        day === 0 ? new Date(Date.UTC(year, month, 0)).getUTCDate() : day;
    return Date.UTC(year, month - 1, calendarDay);
}

function validateGs1Data(ai, value, metadata, currentYear) {
    const length = value.length;
    if (
        length < metadata.min ||
        length > metadata.max ||
        (metadata.fixed !== null && length !== metadata.fixed)
    ) {
        throw new Error(
            'Invalid GS1 data length for application identifier: ' + ai,
        );
    }

    if (metadata.numeric && value !== '' && !/^\d+$/u.test(value)) {
        throw new Error('GS1 numeric data contains non-digits: ' + ai);
    }

    if (metadata.numericPrefix > 0) {
        const prefix = value.slice(0, metadata.numericPrefix);
        if (
            metadata.prefixStartsWith &&
            !prefix.startsWith(metadata.prefixStartsWith)
        ) {
            throw new Error('Invalid GS1 identifier prefix: ' + ai);
        }
        if (
            !new RegExp('^\\d{' + metadata.numericPrefix + '}$', 'u').test(
                prefix,
            )
        ) {
            throw new Error('Invalid GS1 numeric prefix: ' + ai);
        }
        const suffix = value.slice(metadata.numericPrefix);
        if (
            metadata.suffixCharacterSet === 'x' &&
            suffix !== '' &&
            !GS1_X82_REGEX.test(suffix)
        ) {
            throw new Error('Invalid GS1 alphanumeric suffix: ' + ai);
        }
    } else if (metadata.characterSet === 'x' && !GS1_X82_REGEX.test(value)) {
        throw new Error('Invalid GS1 alphanumeric data: ' + ai);
    } else if (metadata.characterSet === 'y' && !GS1_Y_REGEX.test(value)) {
        throw new Error('Invalid GS1 component/part identifier: ' + ai);
    } else if (metadata.characterSet === 'z' && !GS1_Z_REGEX.test(value)) {
        throw new Error('Invalid GS1 digital signature encoding: ' + ai);
    }

    if (metadata.noLeadingZero && value.length > 1 && value.startsWith('0')) {
        throw new Error(
            'GS1 component/part serial numbers must not start with zero: ' + ai,
        );
    }

    // AI 8001 N13 is restricted to face-out (0), face-in (1) or undefined (9).
    if (ai === '8001' && !['0', '1', '9'].includes(value[12])) {
        throw new Error('GS1 roll winding direction must be 0, 1 or 9.');
    }

    if (
        metadata.checkDigitLength > 0 &&
        !hasValidMod10CheckDigit(value.slice(0, metadata.checkDigitLength))
    ) {
        throw new Error('Invalid GS1 check digit: ' + ai);
    }

    if (metadata.date && !isValidGs1Date(value, currentYear)) {
        throw new Error('Invalid GS1 calendar date: ' + ai);
    }

    if (metadata.datePair) {
        const dates =
            length === 12 ? [value.slice(0, 6), value.slice(6, 12)] : [value];
        if (dates.some((date) => !isValidGs1Date(date, currentYear))) {
            throw new Error('Invalid GS1 date range: ' + ai);
        }
        if (
            dates.length === 2 &&
            gs1DateSortKey(dates[1], currentYear) <=
                gs1DateSortKey(dates[0], currentYear)
        ) {
            throw new Error('GS1 date range end must follow its start: ' + ai);
        }
    }

    if (metadata.validLengths && !metadata.validLengths.includes(length)) {
        throw new Error('Invalid GS1 optional-field length: ' + ai);
    }

    if (metadata.dateTime) {
        const hour = Number(value.slice(6, 8));
        const minute = length >= 10 ? Number(value.slice(8, 10)) : 0;
        const second = length >= 12 ? Number(value.slice(10, 12)) : 0;
        if (
            !isValidGs1Date(value.slice(0, 6), currentYear) ||
            hour > 23 ||
            minute > 59 ||
            second > 59
        ) {
            throw new Error('Invalid GS1 production date/time: ' + ai);
        }
    }
}

function validateGs1Associations(parsed) {
    const hasTradeItemKey =
        Object.hasOwn(parsed, '01') !== Object.hasOwn(parsed, '8006');
    const hasGtin = Object.hasOwn(parsed, '01') !== Object.hasOwn(parsed, '02');

    for (const ai of [
        '7003',
        '7005',
        '7006',
        '7007',
        '7008',
        '7009',
        '7010',
        '7011',
    ]) {
        if (Object.hasOwn(parsed, ai) && !hasGtin) {
            throw new Error(
                'This GS1 attribute requires a GTIN or logistic-unit content identifier.',
            );
        }
    }

    if (
        Object.hasOwn(parsed, '7004') &&
        (!Object.hasOwn(parsed, '01') || !Object.hasOwn(parsed, '10'))
    ) {
        throw new Error(
            'GS1 active potency requires a GTIN and batch or lot number.',
        );
    }

    if (
        Object.hasOwn(parsed, '7020') &&
        (!Object.hasOwn(parsed, '416') || !hasTradeItemKey)
    ) {
        throw new Error(
            'GS1 refurbishment lot requires a production location and trade item identifier.',
        );
    }

    if (Object.hasOwn(parsed, '7021') && !hasTradeItemKey) {
        throw new Error(
            'GS1 functional status requires a trade item identifier.',
        );
    }

    if (
        Object.hasOwn(parsed, '7022') &&
        (!Object.hasOwn(parsed, '7021') || !hasTradeItemKey)
    ) {
        throw new Error(
            'GS1 revision status requires functional status and a trade item identifier.',
        );
    }

    if (Object.hasOwn(parsed, '8001') && !Object.hasOwn(parsed, '01')) {
        throw new Error('GS1 roll dimensions require a GTIN.');
    }

    if (Object.hasOwn(parsed, '8005') && !hasGtin) {
        throw new Error(
            'GS1 price per unit requires a GTIN or logistic-unit content identifier.',
        );
    }

    if (Object.hasOwn(parsed, '8011') && !Object.hasOwn(parsed, '8010')) {
        throw new Error(
            'GS1 component/part serial requires its component/part identifier.',
        );
    }

    if (Object.hasOwn(parsed, '8012') && !hasTradeItemKey) {
        throw new Error(
            'GS1 software version requires a GTIN or ITIP identifier.',
        );
    }

    if (
        Object.hasOwn(parsed, '8019') &&
        Object.hasOwn(parsed, '8017') === Object.hasOwn(parsed, '8018')
    ) {
        throw new Error(
            'GS1 service relation instance number requires a provider or recipient GSRN.',
        );
    }

    if (
        Object.hasOwn(parsed, '8026') &&
        (!Object.hasOwn(parsed, '00') ||
            !Object.hasOwn(parsed, '37') ||
            Object.hasOwn(parsed, '02') ||
            Object.hasOwn(parsed, '8006'))
    ) {
        throw new Error(
            'GS1 ITIP content requires SSCC and count, and cannot be paired with AI02 or AI8006.',
        );
    }

    if (Object.hasOwn(parsed, '8030')) {
        const signatureAssociations = [
            Object.hasOwn(parsed, '01') && Object.hasOwn(parsed, '21'),
            Object.hasOwn(parsed, '8006') && Object.hasOwn(parsed, '21'),
            Object.hasOwn(parsed, '8010') && Object.hasOwn(parsed, '8011'),
            ...['8003', '8004', '8017', '8018', '00', '253', '255'].map((ai) =>
                Object.hasOwn(parsed, ai),
            ),
        ];
        if (signatureAssociations.filter(Boolean).length !== 1) {
            throw new Error(
                'GS1 digital signature requires exactly one supported object identifier association.',
            );
        }
    }
}

export function parseGs1ElementString(
    input,
    { currentYear = new Date().getUTCFullYear() } = {},
) {
    let value = normalizeScanValue(input);
    for (const prefix of [']C1', ']d2', ']Q3', ']e0']) {
        if (value.startsWith(prefix)) {
            value = value.slice(3);
            break;
        }
    }
    if (value.length === 0) throw new Error('Empty GS1 element string.');

    const result = {};
    const orderedEntries = [];
    const finalize = () => {
        Object.defineProperty(result, GS1_PARSE_ENTRIES, {
            value: orderedEntries,
        });
        return finalize();
    };
    const addElement = (ai, data) => {
        if (Object.hasOwn(result, ai)) {
            throw new Error('Duplicate GS1 application identifier: ' + ai);
        }
        validateGs1Data(ai, data, gs1Metadata(ai), currentYear);
        result[ai] = data;
        orderedEntries.push([ai, data]);
    };

    if (value.startsWith('(')) {
        let offset = 0;
        while (offset < value.length) {
            const match = /^\((\d{2,4})\)/u.exec(value.slice(offset));
            if (!match)
                throw new Error('Malformed parenthesized GS1 element string.');
            const ai = match[1];
            offset += match[0].length;
            const next = value.indexOf('(', offset);
            const end = next === -1 ? value.length : next;
            const data = value.slice(offset, end);
            addElement(ai, data);
            offset = end;
        }
        validateGs1Associations(result);
        return finalize();
    }

    let offset = 0;
    while (offset < value.length) {
        if (value[offset] === '\x1d') {
            if (
                offset === 0 ||
                offset === value.length - 1 ||
                value[offset + 1] === '\x1d'
            ) {
                throw new Error('Unexpected GS1 group separator.');
            }
            offset += 1;
            continue;
        }

        const ai = GS1_KNOWN_AIS.find((candidate) =>
            value.startsWith(candidate, offset),
        );
        if (!ai) throw new Error('Unsupported GS1 application identifier.');

        offset += ai.length;
        const metadata = gs1Metadata(ai);
        let data;
        if (metadata.fixed !== null) {
            data = value.slice(offset, offset + metadata.fixed);
            if (data.length !== metadata.fixed) {
                throw new Error('Incomplete fixed-length GS1 element.');
            }
            offset += metadata.fixed;
        } else {
            const separator = value.indexOf('\x1d', offset);
            const end = separator === -1 ? value.length : separator;
            data = value.slice(offset, end);
            offset = end;
        }

        addElement(ai, data);
    }
    validateGs1Associations(result);
    return finalize();
}

export function prepareGs1ResolverValue(input, format = null) {
    if (!looksLikeGs1(input, format)) {
        return { isGs1: false, resolverValue: input, internalAis: [] };
    }

    let parsed;
    try {
        parsed = parseGs1ElementString(input);
    } catch (error) {
        const canonical = canonicalBarcodeFormat(format);
        const isDataBar =
            [
                'GS1 DataBar',
                'GS1 DataBar Expanded',
                'GS1 DataBar Limited',
            ].includes(canonical) || input.startsWith(']e0');
        const bareGtin = input.startsWith(']e0') ? input.slice(3) : input;
        if (
            isDataBar &&
            /^\d{14}$/u.test(bareGtin) &&
            hasValidMod10CheckDigit(bareGtin)
        ) {
            return {
                isGs1: true,
                resolverValue: '(01)' + bareGtin,
                internalAis: [],
            };
        }
        throw error;
    }
    const entries = parsed[GS1_PARSE_ENTRIES] ?? Object.entries(parsed);
    const internalAis = entries
        .filter(([ai]) => isGs1InternalAi(ai))
        .map(([ai]) => ai);

    if (internalAis.length === 0) {
        return { isGs1: true, resolverValue: input, internalAis: [] };
    }

    const publicEntries = entries.filter(([ai]) => !isGs1InternalAi(ai));
    const resolverValue = publicEntries
        .map(([ai, data], index) => {
            const needsSeparator =
                gs1Metadata(ai).fixed === null &&
                index < publicEntries.length - 1;
            return ai + data + (needsSeparator ? String.fromCharCode(29) : '');
        })
        .join('');

    return {
        isGs1: true,
        resolverValue: resolverValue || null,
        internalAis,
    };
}

export function validateScanValue(input, format = null) {
    const value = normalizeScanValue(input);
    const canonical = canonicalBarcodeFormat(format);
    if (
        value.length < 1 ||
        value.length > MAX_SCAN_LENGTH ||
        containsForbiddenControlCharacters(value)
    ) {
        throw new Error('Invalid, empty, or excessively long scan value.');
    }
    if (format && !canonical) throw new Error('Unsupported barcode format.');

    let valid = true;
    switch (canonical) {
        case 'EAN-13':
            valid = /^\d{13}$/u.test(value) && hasValidMod10CheckDigit(value);
            break;
        case 'EAN-8':
            valid = /^\d{8}$/u.test(value) && hasValidMod10CheckDigit(value);
            break;
        case 'UPC-A':
            valid = /^\d{12}$/u.test(value) && hasValidMod10CheckDigit(value);
            break;
        case 'UPC-E':
            valid = isValidUpcE(value);
            break;
        case 'Code 128':
            valid =
                /^[\x20-\x7e]{1,128}$/u.test(value) || value.includes('\x1d');
            break;
        case 'Code 39':
            valid = /^[0-9A-Z ./+\-$%]{1,80}$/u.test(value);
            break;
        case 'Code 93':
            valid = /^[\x20-\x7e]{1,128}$/u.test(value);
            break;
        case 'ITF':
            valid = /^\d{2,80}$/u.test(value) && value.length % 2 === 0;
            break;
        case 'ITF-14':
            valid = /^\d{14}$/u.test(value) && hasValidMod10CheckDigit(value);
            break;
        case 'GS1':
        case 'GS1-128':
        case 'GS1 DataMatrix':
        case 'GS1 QR Code':
            try {
                valid = Object.keys(parseGs1ElementString(value)).length > 0;
            } catch {
                valid = false;
            }
            break;
        case 'QR Code':
        case 'Micro QR Code':
        case 'Data Matrix':
        case 'PDF417':
        case 'Aztec':
        case 'GS1 DataBar':
        case 'GS1 DataBar Expanded':
        case 'GS1 DataBar Limited':
        case null:
            break;
        default:
            valid = false;
    }
    if (!valid)
        throw new Error(
            'The scanned value does not match the detected format.',
        );
    return {
        value,
        format: canonical,
        kind: [
            'QR Code',
            'Micro QR Code',
            'Data Matrix',
            'PDF417',
            'Aztec',
        ].includes(canonical)
            ? 'opaque-payload'
            : 'product-code',
    };
}

function cloneLine(line) {
    return {
        ...line,
        scannedValues: Array.isArray(line.scannedValues)
            ? [...line.scannedValues]
            : [],
        scannedCodes: Array.isArray(line.scannedCodes)
            ? line.scannedCodes.map((code) => ({ ...code }))
            : [],
        gs1: line.gs1 && typeof line.gs1 === 'object' ? { ...line.gs1 } : null,
    };
}

export class MultiScanSession {
    constructor({
        duplicatePolicy = 'increment',
        maxEntries = 2000,
        historyLimit = 100,
        dedupeWindowMs = CAMERA_DEDUPE_WINDOW_MS,
    } = {}) {
        if (!['increment', 'separate', 'ignore'].includes(duplicatePolicy)) {
            throw new TypeError('Unknown duplicate scan policy.');
        }
        this.duplicatePolicy = duplicatePolicy;
        this.maxEntries = Math.max(
            1,
            Math.min(Number(maxEntries) || 2000, 10000),
        );
        this.historyLimit = Math.max(
            1,
            Math.min(Number(historyLimit) || 100, 500),
        );
        this.dedupeWindowMs = Math.max(0, Number(dedupeWindowMs) || 0);
        this.status = 'running';
        this.lines = [];
        this.scannedCount = 0;
        this.sequence = 0;
        this.history = [];
        this.recentCameraValues = new Map();
    }

    get totalQuantity() {
        const totalUnits = this.lines.reduce(
            (total, line) => total + (scanQuantityUnits(line.quantity) ?? 0n),
            0n,
        );
        return scanQuantityFromUnits(totalUnits);
    }
    get uniqueCount() {
        return this.lines.length;
    }
    get queue() {
        return this.lines.map(cloneLine);
    }

    snapshot() {
        this.history.push({
            lines: this.lines.map(cloneLine),
            scannedCount: this.scannedCount,
            sequence: this.sequence,
        });
        if (this.history.length > this.historyLimit) this.history.shift();
    }

    add(result, match = null, now = Date.now()) {
        if (this.status !== 'running') return { status: 'inactive' };
        const normalized = validateScanValue(result.value, result.format);
        const source = result.source ?? 'camera';

        if (source === 'camera' && this.dedupeWindowMs > 0) {
            const cameraIdentity =
                normalized.format + '\u0000' + normalized.value;
            const previous = this.recentCameraValues.get(cameraIdentity);
            if (
                previous !== undefined &&
                now >= previous &&
                now - previous < this.dedupeWindowMs
            ) {
                return { status: 'duplicate-frame' };
            }
            this.recentCameraValues.delete(cameraIdentity);
            this.recentCameraValues.set(cameraIdentity, now);
            while (this.recentCameraValues.size > MAX_CAMERA_HISTORY_ENTRIES) {
                const oldestIdentity = this.recentCameraValues
                    .keys()
                    .next().value;
                if (oldestIdentity === undefined) break;
                this.recentCameraValues.delete(oldestIdentity);
            }
        }

        const matchedProduct =
            match?.status === 'matched' ? (match.product ?? match) : null;
        const lineStatus = matchedProduct
            ? 'matched'
            : match && match.status !== 'unknown'
              ? 'error'
              : 'unknown';

        const serverGs1 =
            matchedProduct?.gs1 && typeof matchedProduct.gs1 === 'object'
                ? matchedProduct.gs1
                : {};
        // Internal company AIs are trusted only from the locally scanned value,
        // never from a resolver response or cached server-side metadata.
        let gs1 = Object.fromEntries(
            Object.entries(serverGs1).filter(([ai]) => !isGs1InternalAi(ai)),
        );
        const isGs1Value = looksLikeGs1(normalized.value, normalized.format);
        if (isGs1Value) {
            try {
                // Prefer the scanned element string as the complete source of
                // truth; resolver responses may deliberately omit private AIs.
                gs1 = { ...gs1, ...parseGs1ElementString(normalized.value) };
            } catch {
                const canonical = canonicalBarcodeFormat(normalized.format);
                const isDataBar =
                    [
                        'GS1 DataBar',
                        'GS1 DataBar Expanded',
                        'GS1 DataBar Limited',
                    ].includes(canonical) || normalized.value.startsWith(']e0');
                const bareGtin = normalized.value.startsWith(']e0')
                    ? normalized.value.slice(3)
                    : normalized.value;
                if (
                    isDataBar &&
                    /^\d{14}$/u.test(bareGtin) &&
                    hasValidMod10CheckDigit(bareGtin)
                ) {
                    gs1 = { ...gs1, '01': bareGtin };
                }
                // Invalid GS1 values remain visible as raw scans without
                // inventing traceability metadata.
            }
        }
        if (Object.keys(gs1).length === 0) gs1 = null;

        const traceability = gs1
            ? GS1_TRACEABILITY_AIS.flatMap((ai) =>
                  typeof gs1[ai] === 'string' ? [ai, gs1[ai]] : [],
              )
            : [];
        const graiHasSerial =
            typeof gs1?.['8003'] === 'string' && gs1['8003'].length > 14;
        const serialized = Boolean(
            gs1 &&
            ([...GS1_SERIAL_AIS].some(
                (ai) => typeof gs1[ai] === 'string' && gs1[ai] !== '',
            ) ||
                graiHasSerial),
        );
        const baseIdentity = matchedProduct
            ? 'product:' +
              matchedProduct.id +
              (traceability.length
                  ? ':gs1:' + JSON.stringify(traceability)
                  : '')
            : 'unknown:' + normalized.value;
        const existing = this.lines.find(
            (line) => (line.dedupeIdentity ?? line.identity) === baseIdentity,
        );

        // A serial-numbered trade item is a unique unit, not an incrementable
        // quantity. Keep the first scan and report repeats without changing it.
        if (existing && (serialized || existing.serialized)) {
            return { status: 'duplicate-ignored', line: cloneLine(existing) };
        }
        if (existing && this.duplicatePolicy === 'ignore') {
            return { status: 'duplicate-ignored', line: cloneLine(existing) };
        }
        if (!existing && this.lines.length >= this.maxEntries) {
            return { status: 'queue-limit' };
        }
        const incrementedQuantity =
            existing && this.duplicatePolicy === 'increment'
                ? incrementScanQuantity(existing.quantity)
                : null;
        if (
            existing &&
            this.duplicatePolicy === 'increment' &&
            incrementedQuantity === null
        ) {
            return { status: 'quantity-limit', line: cloneLine(existing) };
        }

        this.snapshot();
        this.sequence += 1;
        this.scannedCount += 1;
        if (existing && this.duplicatePolicy === 'increment') {
            existing.quantity = incrementedQuantity;
            existing.lastScannedAt = now;
            existing.lastBarcode = normalized.value;
            if (matchedProduct?.remaining_quantity !== undefined) {
                existing.remainingQuantity = matchedProduct.remaining_quantity;
            }
            if (gs1) existing.gs1 = { ...gs1 };
            if (match?.matched_by) existing.matchedBy = match.matched_by;
            existing.scannedValues ??= [existing.barcode];
            if (!existing.scannedValues.includes(normalized.value)) {
                existing.scannedValues.push(normalized.value);
            }
            existing.scannedCodes ??= [
                { value: existing.barcode, format: existing.format ?? null },
            ];
            if (
                !existing.scannedCodes.some(
                    (item) => item.value === normalized.value,
                )
            ) {
                existing.scannedCodes.push({
                    value: normalized.value,
                    format: normalized.format,
                });
            }
            return { status: 'incremented', line: cloneLine(existing) };
        }

        const line = {
            id: 'scan-' + this.sequence,
            identity:
                this.duplicatePolicy === 'separate'
                    ? baseIdentity + ':' + this.sequence
                    : baseIdentity,
            dedupeIdentity: baseIdentity,
            productId: matchedProduct ? String(matchedProduct.id) : null,
            sku: matchedProduct?.sku ?? null,
            name: matchedProduct?.name ?? null,
            barcode: normalized.value,
            lastBarcode: normalized.value,
            scannedValues: [normalized.value],
            scannedCodes: [
                { value: normalized.value, format: normalized.format },
            ],
            remainingQuantity: matchedProduct?.remaining_quantity ?? null,
            gs1: gs1 ? { ...gs1 } : null,
            serialized,
            matchedBy: match?.matched_by ?? null,
            format: normalized.format,
            source,
            status: lineStatus,
            error:
                lineStatus === 'error'
                    ? (match?.message ??
                      match?.status ??
                      'Product could not be resolved.')
                    : null,
            quantity: '1',
            firstScannedAt: now,
            lastScannedAt: now,
        };
        this.lines.push(line);
        return {
            status: lineStatus === 'matched' ? 'added' : lineStatus,
            line: cloneLine(line),
        };
    }

    setQuantity(lineId, quantity) {
        const line = this.lines.find((item) => item.id === lineId);
        if (!line) return false;
        if (line.serialized && String(quantity) !== '1') {
            throw new RangeError(
                'Serialized items must keep a quantity of one.',
            );
        }
        const units = scanQuantityUnits(quantity);
        if (units === null || units <= 0n) {
            throw new RangeError(
                'Quantity must be positive and no greater than one billion.',
            );
        }
        this.snapshot();
        line.quantity = String(quantity);
        return true;
    }

    remove(lineId) {
        const index = this.lines.findIndex((line) => line.id === lineId);
        if (index < 0) return false;
        this.snapshot();
        this.lines.splice(index, 1);
        return true;
    }

    removeMany(lineIds) {
        const selected = new Set(lineIds);
        const next = this.lines.filter((line) => selected.has(line.id));
        if (next.length === 0) return 0;
        this.snapshot();
        this.lines = this.lines.filter((line) => !selected.has(line.id));
        return next.length;
    }

    undo() {
        const previous = this.history.pop();
        if (!previous) return false;
        this.lines = previous.lines.map(cloneLine);
        this.scannedCount = previous.scannedCount;
        this.sequence = previous.sequence;
        return true;
    }

    pause() {
        if (this.status !== 'running') return false;
        this.status = 'paused';
        return true;
    }

    resume() {
        if (this.status !== 'paused') return false;
        this.status = 'running';
        this.recentCameraValues.clear();
        return true;
    }

    cancel() {
        if (this.status === 'completed' || this.status === 'cancelled')
            return false;
        this.status = 'cancelled';
        this.lines = [];
        this.scannedCount = 0;
        this.history = [];
        this.recentCameraValues.clear();
        return true;
    }

    complete() {
        if (this.status !== 'running' && this.status !== 'paused') return null;
        const result = this.queue;
        this.status = 'completed';
        this.recentCameraValues.clear();
        this.history = [];
        return result;
    }
}
/**
 * Keyboard-wedge scanner adapter for USB and Bluetooth readers that emulate
 * a keyboard. It is intentionally attached only to a dedicated scanner input.
 */
export class KeyboardWedgeAdapter {
    constructor({
        minLength = 1,
        maxLength = MAX_SCAN_LENGTH,
        maxInterKeyDelayMs = 100,
        terminators = ['Enter', 'Tab'],
    } = {}) {
        // Keep both bounds inside the global payload limit, even when a
        // caller supplies an oversized minimum length.
        this.minLength = Math.min(
            MAX_SCAN_LENGTH,
            Math.max(1, Math.floor(Number(minLength) || 1)),
        );
        const requestedMaxLength = Math.floor(
            Number(maxLength) || MAX_SCAN_LENGTH,
        );
        this.maxLength = Math.max(
            this.minLength,
            Math.min(requestedMaxLength, MAX_SCAN_LENGTH),
        );
        const requestedInterKeyDelayMs = Number(maxInterKeyDelayMs);
        this.maxInterKeyDelayMs = Number.isFinite(requestedInterKeyDelayMs)
            ? Math.min(
                  MAX_HID_INTER_KEY_DELAY_MS,
                  Math.max(
                      MIN_HID_INTER_KEY_DELAY_MS,
                      requestedInterKeyDelayMs || 100,
                  ),
              )
            : 100;
        this.terminators = new Set(terminators);
        this.buffer = '';
        this.lastKeyAt = 0;
    }

    reset() {
        this.buffer = '';
        this.lastKeyAt = 0;
    }

    push(key, timestamp = Date.now(), modifiers = {}) {
        if (!Number.isFinite(timestamp) || timestamp < 0) {
            this.reset();
            return { handled: true, buffer: '', scan: null };
        }

        // Ignore OS key-repeat events from a held key. A keyboard-wedge scan
        // is a sequence of discrete key presses; auto-repeat is not new data.
        if (modifiers.repeat) {
            this.reset();
            return { handled: true, buffer: '', scan: null };
        }

        // GS1 keyboard-wedge readers can emit FNC1 as Ctrl+]. Recognize
        // only that exact chord in the dedicated scanner field; keep all
        // other control/meta/alt shortcuts blocked.
        const gs1SeparatorChord = Boolean(modifiers.ctrlKey && key === ']');
        const blocked = Boolean(
            (modifiers.ctrlKey && !gs1SeparatorChord) ||
            modifiers.metaKey ||
            modifiers.altKey ||
            modifiers.isComposing,
        );

        if (blocked) {
            this.reset();
            return { handled: false, buffer: '', scan: null };
        }

        if (gs1SeparatorChord) {
            key = '\x1d';
        }

        if (key === 'Escape') {
            this.reset();
            return { handled: true, buffer: '', scan: null };
        }

        if (this.terminators.has(key)) {
            const scan =
                this.buffer.length >= this.minLength ? this.buffer : null;
            this.reset();
            return { handled: true, buffer: '', scan };
        }

        if (key === 'Backspace' || key === 'Delete') {
            this.reset();
            return { handled: true, buffer: '', scan: null };
        }

        if (typeof key !== 'string' || key.length !== 1) {
            return { handled: false, buffer: this.buffer, scan: null };
        }

        if (
            this.lastKeyAt > 0 &&
            (timestamp < this.lastKeyAt ||
                timestamp - this.lastKeyAt > this.maxInterKeyDelayMs)
        ) {
            this.buffer = '';
        }

        this.lastKeyAt = timestamp;
        this.buffer += key;

        if (this.buffer.length > this.maxLength) {
            this.reset();
            return { handled: true, buffer: '', scan: null, overflow: true };
        }

        return { handled: true, buffer: this.buffer, scan: null };
    }
}
