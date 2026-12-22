import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');

void test('payable payment retries reuse an idempotency key across page reloads without persisting payload data', () => {
    const source = read(
        'resources/js/pages/workspaces/financial-payables/index.tsx',
    );

    assert.match(
        source,
        /async function paymentPayloadFingerprint\(\s*payload: string,?\s*\)/s,
    );
    assert.match(
        source,
        /globalThis\.crypto\.subtle\.digest\(\s*'SHA-256',\s*bytes,?\s*\)/s,
    );
    assert.match(source, /lenya:financial-payable-payment:/);
    assert.match(source, /sessionStorage\.getItem\(sessionKey\)/);
    assert.match(source, /storedAttempt\?\.signatureHash === signatureHash/);
    assert.match(source, /sessionStorage\.setItem\(/);
    assert.match(source, /idempotency_key: idempotencyKey/);
    assert.match(source, /sessionStorage\.removeItem\(sessionKey\)/);
    assert.doesNotMatch(
        source,
        /sessionStorage\.setItem\([^;]*(?:payloadSignature|amount|note)/s,
    );
});

void test('payroll payable payments never enter the generic supplier webhook payload', () => {
    const source = read('app/Services/Financial/FinancialDocumentService.php');
    const webhookIndex = source.indexOf("'financial.payable.payment_recorded'");
    assert.notEqual(webhookIndex, -1);

    const surrounding = source.slice(webhookIndex - 500, webhookIndex + 1200);
    assert.match(surrounding, /if \(\$payable->supplier_party_id !== null\)/);
});

void test('receivable payment retries reuse an idempotency key across reloads without persisting payment details', () => {
    const source = read(
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
    );
    const service = read('app/Services/Financial/FinancialDocumentService.php');
    const methodStart = service.indexOf('public function receiveReceivable');
    const nextMethod = service.indexOf(
        '\n    public function ',
        methodStart + 1,
    );
    const receiveMethod = service.slice(
        methodStart,
        nextMethod === -1 ? undefined : nextMethod,
    );

    assert.notEqual(methodStart, -1);
    assert.ok(source.includes('async function paymentPayloadFingerprint('));
    assert.ok(source.includes('globalThis.crypto?.subtle.digest('));
    assert.ok(source.includes("'SHA-256'"));
    assert.ok(source.includes('lenya:financial-receivable-payment:'));
    assert.ok(source.includes('sessionStorage.getItem(sessionKey)'));
    assert.ok(
        source.includes('storedAttempt?.signatureHash === signatureHash'),
    );
    assert.ok(source.includes('sessionStorage.setItem('));
    assert.ok(source.includes('idempotency_key: idempotencyKey'));
    assert.ok(source.includes('sessionStorage.removeItem(sessionKey)'));
    assert.doesNotMatch(source, /idempotency_key:\s*key\(\)/);
    assert.doesNotMatch(
        source,
        /sessionStorage\.setItem\([^;]*(?:payloadSignature|amount|note)/s,
    );

    assert.ok(
        receiveMethod.includes("where('idempotency_key', $idempotencyKey)"),
    );
    assert.ok(receiveMethod.includes('hash_equals('));
    assert.ok(receiveMethod.includes('return (int) $existingPayment->id;'));
});

void test('receivable and payable statuses and payment feedback use all supported locales', () => {
    const receivables = read(
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
    );
    const payables = read(
        'resources/js/pages/workspaces/financial-payables/index.tsx',
    );
    const locale = read('resources/js/lib/locale.ts');

    assert.doesNotMatch(
        receivables,
        /const labels: Record<string, string>/,
    );
    assert.doesNotMatch(
        payables,
        /const statusLabel: Record<string, string>/,
    );
    assert.match(receivables, /financialPayment\.receivable\.status\./);
    assert.match(receivables, /financialPayment\.receivable\.received/);
    assert.match(receivables, /financialPayment\.receivable\.receiveFailed/);
    assert.match(payables, /financialPayment\.payable\.status\./);
    assert.match(payables, /financialPayment\.payable\.posted/);
    assert.match(payables, /financialPayment\.payable\.postFailed/);
    assert.match(payables, /financialPayment\.payable\.paymentRecorded/);
    assert.match(payables, /financialPayment\.payable\.paymentFailed/);

    const keys = [
        'financialPayment.receivable.status.open',
        'financialPayment.receivable.status.partiallyPaid',
        'financialPayment.receivable.status.paid',
        'financialPayment.payable.status.draft',
        'financialPayment.payable.status.open',
        'financialPayment.payable.status.partiallyPaid',
        'financialPayment.payable.status.paid',
        'financialPayment.payable.status.cancelled',
        'financialPayment.receivable.received',
        'financialPayment.receivable.receiveFailed',
        'financialPayment.payable.posted',
        'financialPayment.payable.postFailed',
        'financialPayment.payable.paymentRecorded',
        'financialPayment.payable.paymentFailed',
        'financialPayment.paymentStatus.recorded',
        'financialPayment.paymentStatus.reversed',
        'financialPayment.action.receive',
        'financialPayment.action.receiving',
        'financialPayment.action.postDocument',
        'financialPayment.action.pay',
        'financialPayment.action.processing',
    ];

    const languages = ['fa', 'en', 'zh', 'fr', 'ru'];
    for (const language of languages) {
        const start = locale.indexOf('    ' + language + ': {');
        const nextLocale = languages
            .map((candidate) =>
                locale.indexOf('    ' + candidate + ': {', start + 1),
            )
            .filter((index) => index > start)
            .sort((left, right) => left - right)[0];
        const dictionary = locale.slice(
            start,
            nextLocale === undefined ? locale.length : nextLocale,
        );

        assert.notEqual(start, -1, language + ' dictionary must exist');
        for (const key of keys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});

