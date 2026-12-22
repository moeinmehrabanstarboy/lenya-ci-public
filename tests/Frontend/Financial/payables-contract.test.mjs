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
    const service = read(
        'app/Services/Financial/FinancialDocumentService.php',
    );
    const methodStart = service.indexOf('public function receiveReceivable');
    const nextMethod = service.indexOf(
        '\\n    public function ',
        methodStart + 1,
    );
    const receiveMethod = service.slice(
        methodStart,
        nextMethod === -1 ? undefined : nextMethod,
    );

    assert.notEqual(methodStart, -1);
    assert.match(
        source,
        /async function paymentPayloadFingerprint\\(\\s*payload: string,?\\s*\\)/s,
    );
    assert.match(
        source,
        /globalThis\\.crypto\\.subtle\\.digest\\(\\s*'SHA-256',\\s*bytes,?\\s*\\)/s,
    );
    assert.match(source, /lenya:financial-receivable-payment:/);
    assert.match(source, /sessionStorage\\.getItem\\(sessionKey\\)/);
    assert.match(source, /storedAttempt\\?\\.signatureHash === signatureHash/);
    assert.match(source, /sessionStorage\\.setItem\\(/);
    assert.match(source, /idempotency_key: idempotencyKey/);
    assert.match(source, /sessionStorage\\.removeItem\\(sessionKey\\)/);
    assert.doesNotMatch(source, /idempotency_key:\\s*key\\(\\)/);
    assert.doesNotMatch(
        source,
        /sessionStorage\\.setItem\\([^;]*(?:payloadSignature|amount|note)/s,
    );

    assert.match(
        receiveMethod,
        /where\\('idempotency_key', \\$idempotencyKey\\)/,
    );
    assert.match(receiveMethod, /hash_equals\\(/);
    assert.match(
        receiveMethod,
        /return \\(int\\) \\$existingPayment->id;/,
    );
});

