import test from 'node:test';
import assert from 'node:assert/strict';

import {
    daysInPersianMonth,
    formatPersianDate,
    formatPersianDateInput,
    formatPersianDateTime,
    formatPersianTimeInput,
    getTehranTodayGregorianDate,
    getTehranNowDateTime,
    gregorianToPersianParts,
    normalizeTimeInput,
    parsePersianDateInput,
    persianToGregorianDate,
    toLatinDigits,
    toPersianDigits,
} from '../../../resources/js/lib/persian-calendar.js';

await test('Gregorian and Persian date conversion respects Nowruz boundaries', () => {
    assert.deepEqual(gregorianToPersianParts('2025-03-20'), {
        year: 1403,
        month: 12,
        day: 30,
    });
    assert.deepEqual(gregorianToPersianParts('2025-03-21'), {
        year: 1404,
        month: 1,
        day: 1,
    });
    assert.equal(persianToGregorianDate(1404, 1, 1), '2025-03-21');
    assert.equal(persianToGregorianDate(1403, 12, 30), '2025-03-20');
});

await test('Persian leap-year month lengths follow the platform Persian calendar', () => {
    assert.equal(daysInPersianMonth(1403, 12), 30);
    assert.equal(daysInPersianMonth(1404, 12), 29);
    assert.equal(persianToGregorianDate(1404, 12, 30), null);
    assert.equal(daysInPersianMonth(1404, 6), 31);
    assert.equal(daysInPersianMonth(1404, 7), 30);
});

await test('Persian date text accepts Persian, Arabic and Latin digits', () => {
    assert.equal(parsePersianDateInput('۱۴۰۴/۰۱/۰۱'), '2025-03-21');
    assert.equal(parsePersianDateInput('١٤٠٤/٠١/٠١'), '2025-03-21');
    assert.equal(parsePersianDateInput('1404-1-1'), '2025-03-21');
    assert.equal(parsePersianDateInput('2025-03-21'), null);
    assert.equal(formatPersianDateInput('2025-03-21'), '۱۴۰۴/۰۱/۰۱');
    assert.equal(parsePersianDateInput('۱۴۰۴/۱۲/۳۰'), null);
    assert.equal(parsePersianDateInput('۱۴۰۴/۱۳/۰۱'), null);
    assert.equal(parsePersianDateInput('۱۴۰۴/۰۱/۳۲'), null);
    assert.equal(parsePersianDateInput('۱۴۰۴/۰۱'), null);
});

await test('digit conversion is reversible for Persian and Arabic numerals', () => {
    assert.equal(toLatinDigits('۱۴۰۴/٠١/۰۲'), '1404/01/02');
    assert.equal(toPersianDigits('1404/01/02'), '۱۴۰۴/۰۱/۰۲');
});

await test('time input normalizes Persian digits and rejects invalid hours', () => {
    assert.equal(normalizeTimeInput('۹:۰۵'), '09:05');
    assert.equal(normalizeTimeInput('٢٣:٥٩'), '23:59');
    assert.equal(formatPersianTimeInput('09:05'), '۰۹:۰۵');
    assert.equal(normalizeTimeInput('24:00'), null);
    assert.equal(normalizeTimeInput('12:60'), null);
    assert.equal(normalizeTimeInput('12'), null);
});

await test('Tehran date boundaries are evaluated in the Iran timezone', () => {
    assert.equal(
        getTehranTodayGregorianDate(new Date('2025-03-20T20:59:00.000Z')),
        '2025-03-21',
    );
    assert.equal(
        getTehranTodayGregorianDate(new Date('2025-03-20T19:00:00.000Z')),
        '2025-03-20',
    );
});

await test('Tehran date-time defaults are generated in the Iran timezone', () => {
    assert.equal(
        getTehranNowDateTime(new Date('2025-03-20T20:59:00.000Z')),
        '2025-03-21T00:29',
    );
});

await test('date-only formatting defaults to the Tehran calendar day at midnight boundaries', () => {
    const formatted = formatPersianDate('2025-03-20T21:30:00.000Z');
    assert.match(formatted, /۱۴۰۴/);
    assert.match(formatted, /فروردین/);
    assert.doesNotMatch(formatted, /۱۴۰۳|اسفند/);
});

await test('Persian date-time formatting is explicit and timezone aware', () => {
    const formatted = formatPersianDateTime(
        '2025-03-20T21:30:00.000Z',
        'Asia/Tehran',
    );
    assert.match(formatted, /۱۴۰۴/);
    assert.match(formatted, /فروردین/);
    assert.doesNotMatch(formatted, /2025/);
    assert.equal(formatPersianDateTime('invalid-date'), '—');
});


await test('date display follows the active Lenya locale calendar across all five languages', () => {
    const previousDocument = globalThis.document;
    globalThis.document = { documentElement: { lang: 'fa-IR' } };

    try {
        const solar = formatPersianDate('2025-03-21');
        assert.match(solar, /۱۴۰۴/);
        assert.match(solar, /فروردین/);

        for (const [language, tag] of [
            ['en', 'en-GB'],
            ['zh', 'zh-CN'],
            ['fr', 'fr-FR'],
            ['ru', 'ru-RU'],
        ]) {
            globalThis.document.documentElement.lang = language;
            const formatted = formatPersianDate('2025-03-21');
            const expected = new Intl.DateTimeFormat(
                tag + '-u-ca-gregory',
                { dateStyle: 'medium', timeZone: 'Asia/Tehran' },
            ).format(new Date('2025-03-21T12:00:00Z'));

            assert.equal(formatted, expected, language + ' must use Gregorian calendar');
            assert.doesNotMatch(formatted, /۱۴۰۴|فروردین/);
        }

        globalThis.document.documentElement.lang = 'en-GB';
        const explicitSolar = formatPersianDate('2025-03-21', 'Asia/Tehran', 'fa');
        assert.match(explicitSolar, /۱۴۰۴/);
        assert.match(explicitSolar, /فروردین/);
    } finally {
        if (previousDocument === undefined) {
            delete globalThis.document;
        } else {
            globalThis.document = previousDocument;
        }
    }
});

await test('date-time display follows the active locale calendar and keeps timezone conversion', () => {
    const previousDocument = globalThis.document;
    globalThis.document = { documentElement: { lang: 'fa-IR' } };

    try {
        const solar = formatPersianDateTime(
            '2025-03-20T21:30:00.000Z',
            'Asia/Tehran',
        );
        assert.match(solar, /۱۴۰۴/);

        globalThis.document.documentElement.lang = 'fr-FR';
        const gregorian = formatPersianDateTime(
            '2025-03-20T21:30:00.000Z',
            'Asia/Tehran',
        );
        assert.match(gregorian, /2025/);
        assert.doesNotMatch(gregorian, /۱۴۰۴/);
    } finally {
        if (previousDocument === undefined) {
            delete globalThis.document;
        } else {
            globalThis.document = previousDocument;
        }
    }
});
