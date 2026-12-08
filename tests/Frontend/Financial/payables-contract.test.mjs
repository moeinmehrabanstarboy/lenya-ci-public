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
