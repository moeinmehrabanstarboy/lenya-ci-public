import assert from 'node:assert/strict';
import test from 'node:test';
import {
    caretAfterMoneyTokens,
    countMoneyTokens,
    formatMoneyInput,
    formatRialAsToman,
    normalizeMoneyInput,
} from '../../../resources/js/lib/money-format.js';

void test('normalizes Persian, Arabic and Latin digits into a clean numeric payload', () => {
    assert.equal(normalizeMoneyInput('۱٬۰۰۰٬۰۰۰'), '1000000');
    assert.equal(normalizeMoneyInput('١٬٢٣٤٬٥٦٧٫٥٠'), '1234567.50');
    assert.equal(normalizeMoneyInput('1,234,567.25'), '1234567.25');
});

void test('formats large values with Persian three-digit grouping while typing', () => {
    assert.equal(formatMoneyInput('1000000'), '۱٬۰۰۰٬۰۰۰');
    assert.equal(formatMoneyInput('1234567.50'), '۱٬۲۳۴٬۵۶۷٫۵۰');
    assert.equal(formatMoneyInput('1000.'), '۱٬۰۰۰٫');
});

void test('converts rial to toman exactly without floating-point precision loss', () => {
    assert.equal(formatRialAsToman('1000000'), '۱۰۰٬۰۰۰');
    assert.equal(formatRialAsToman('1000005'), '۱۰۰٬۰۰۰٫۵');
    assert.equal(formatRialAsToman('10000000.25'), '۱٬۰۰۰٬۰۰۰٫۰۳');
    assert.equal(formatRialAsToman('9007199254740993000'), '۹۰۰٬۷۱۹٬۹۲۵٬۴۷۴٬۰۹۹٬۳۰۰');
});

void test('keeps the cursor anchored to entered digits when grouping marks are inserted', () => {
    assert.equal(countMoneyTokens('۱۲٬۳'), 3);
    assert.equal(caretAfterMoneyTokens('۱۲۳٬۴۵۶', 3), 4);
    assert.equal(caretAfterMoneyTokens('۱۲۳٬۴۵۶', 0), 0);
});

void test('limits fractional digits and ignores unsupported characters', () => {
    assert.equal(normalizeMoneyInput('ریال ۱۲۳۴٫۵۶۷۸۹ تومان', 4), '1234.5678');
    assert.equal(normalizeMoneyInput('abc'), '');
});

void test('money input component exposes accessible live toman preview and reduced-motion styling', async () => {
    const { readFile } = await import('node:fs/promises');
    const { resolve } = await import('node:path');
    const component = await readFile(resolve(process.cwd(), 'resources/js/components/ui/money-input.tsx'), 'utf8');
    const styles = await readFile(resolve(process.cwd(), 'resources/css/money-input.css'), 'utf8');
    assert.match(component, /نمایش به تومان/);
    assert.match(component, /aria-live="polite"/);
    assert.match(component, /setCustomValidity/);
    assert.match(styles, /prefers-reduced-motion/);
});
