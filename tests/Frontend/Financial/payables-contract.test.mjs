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

void test('supplier batch settlement UI restricts invoice groups and persists only an idempotency fingerprint', () => {
    const source = read(
        'resources/js/pages/workspaces/financial-payables/index.tsx',
    );

    assert.match(source, /supplierPartyId: number \| null/);
    assert.match(source, /branchId: number \| null/);
    assert.match(source, /batchGroupCompatible/);
    assert.match(source, /financial-payables\/settlements/);
    assert.match(source, /allocations,/);
    assert.match(source, /lenya:financial-supplier-settlement:/);
    assert.match(source, /sessionStorage\.getItem\(sessionKey\)/);
    assert.match(source, /idempotency_key: idempotencyKey/);
    assert.match(source, /selectedBatch\.length >= 2/);
    assert.match(
        source,
        /item\.supplierPartyId === firstBatchPayable\?\.supplierPartyId/,
    );
    assert.match(source, /item\.branchId === firstBatchPayable\?\.branchId/);
    assert.match(source, /item\.currency === firstBatchPayable\?\.currency/);
    assert.match(source, /item\.journalEntryId !== null/);

    const settlementStorageWrite = source.match(
        /window\.sessionStorage\.setItem\(\s*sessionKey,\s*JSON\.stringify\(\{\s*signatureHash,\s*idempotencyKey,?\s*\}\),\s*\)/,
    );
    assert.ok(
        settlementStorageWrite,
        'Only the fingerprint and idempotency key may be persisted for a batch settlement.',
    );
});

void test('supplier batch settlement service enforces workspace, supplier, branch, currency and idempotency guards', () => {
    const source = read('app/Services/Financial/FinancialDocumentService.php');
    const start = source.indexOf('public function settleSupplierPayables(');
    const end = source.indexOf('\n    public function recordSale(', start);

    assert.notEqual(start, -1);
    assert.ok(end > start);
    const service = source.slice(start, end);

    assert.match(service, /where\('tenant_id', \$tenant->getKey\(\)\)/);
    assert.match(service, /where\('workspace_id', \$workspace->getKey\(\)\)/);
    assert.match(service, /->lockForUpdate\(\)/);
    assert.match(service, /\$payableSupplierId !== \$supplierId/);
    assert.match(service, /\$payableBranchId !== \$branchId/);
    assert.match(service, /\$payableCurrency !== \$currency/);
    assert.match(service, /hash_equals\(/);
    assert.match(service, /Decimal::compare\(\$amount, \$remaining\)/);
    assert.match(service, /financial_supplier_settlements/);
    assert.match(service, /supplier_settlement/);
});

void test('supplier batch settlement write route is throttled and controller validates each allocation', () => {
    const routes = read('routes/advanced-finance.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/AdvancedFinancialController.php',
    );

    assert.match(
        routes,
        /financial-payables\/settlements[\s\S]{0,250}throttle:10,1/,
    );
    assert.match(
        controller,
        /'allocations\.\*\.payable_id'[\s\S]{0,120}'distinct'/,
    );
    assert.match(
        controller,
        /'allocations\.\*\.amount'[\s\S]{0,120}'decimal:0,4'/,
    );
    assert.match(controller, /'idempotency_key'[\s\S]{0,150}'regex:/);
});
