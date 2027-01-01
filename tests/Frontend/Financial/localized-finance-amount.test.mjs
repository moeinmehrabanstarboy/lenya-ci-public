import assert from 'node:assert/strict';
import test from 'node:test';

import {
    formatCurrencyAmountInLocale,
    formatDecimalAmountInLocale,
} from '../../../resources/js/lib/finance.ts';

void test('formats ledger amounts with locale separators and digits', () => {
    assert.equal(
        formatDecimalAmountInLocale('1234567.5000', 'fa'),
        '۱٬۲۳۴٬۵۶۷٫۵',
    );
    assert.equal(
        formatDecimalAmountInLocale('1234567.5000', 'en'),
        '1,234,567.5',
    );
    assert.equal(
        formatDecimalAmountInLocale('1234567.5000', 'zh'),
        '1,234,567.5',
    );
    assert.equal(
        formatDecimalAmountInLocale('1234567.5000', 'fr'),
        '1\u202f234\u202f567,5',
    );
    assert.equal(
        formatDecimalAmountInLocale('1234567.5000', 'ru'),
        '1\u00a0234\u00a0567,5',
    );
});

void test('preserves exact precision for large amounts and currency labels', () => {
    assert.equal(
        formatCurrencyAmountInLocale('9007199254740993000.1250', 'USD', 'en'),
        '9,007,199,254,740,993,000.125 USD',
    );
    assert.equal(
        formatCurrencyAmountInLocale('-1234.5', 'EUR', 'fr'),
        '−1\u202f234,5 EUR',
    );
});

void test('returns an invalid decimal payload unchanged instead of coercing it', () => {
    assert.equal(
        formatDecimalAmountInLocale('not-an-amount', 'en'),
        'not-an-amount',
    );
});
