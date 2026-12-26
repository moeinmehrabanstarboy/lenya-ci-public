import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const operationsPage = readFileSync(
    new URL(
        '../../../resources/js/components/workspaces/operations/operations-live-page.tsx',
        import.meta.url,
    ),
    'utf8',
);

const scannerStart = operationsPage.indexOf('const applyScannedLines');
const scannerEnd = operationsPage.indexOf('const cashMovementIdempotencyKey', scannerStart);
const scannerApply = operationsPage.slice(scannerStart, scannerEnd);

test('inventory adjustment and transfer scans only populate their existing forms', () => {
    assert.match(operationsPage, /setScannerTarget\('adjustment'\)/);
    assert.match(operationsPage, /setScannerTarget\('transfer'\)/);
    assert.match(scannerApply, /set\('product_id', productId\)/);
    assert.match(scannerApply, /set\('transfer_product_id', productId\)/);
    assert.match(scannerApply, /set\('transfer_quantity', quantity\)/);
    assert.match(scannerApply, /eligible\.length !== 1/);
    assert.doesNotMatch(scannerApply, /fetch\(|router\.(post|put|patch|delete)\(/);
});

test('purchase receipt scans map only to lines in the selected order', () => {
    assert.match(operationsPage, /setScannerTarget\('receipt'\)/);
    assert.match(scannerApply, /orderLines\(scannerReceiptOrderId\)/);
    assert.match(scannerApply, /Number\(line\.product_id\) === Number\(item\.productId\)/);
    assert.match(scannerApply, /Math\.min\(remainingAmount, requested\)/);
    assert.match(scannerApply, /accepted\.toFixed\(4\)/);
    assert.match(scannerApply, /if \(val\(prefix \+ '_method'\)\)/);
    assert.doesNotMatch(scannerApply, /fetch\(|router\.(post|put|patch|delete)\(/);
});

test('scanner queues never bypass the existing operation confirmation flow', () => {
    assert.match(operationsPage, /submitOperationsValidated\(/);
    assert.match(operationsPage, /confirmAndSend\(/);
    assert.match(operationsPage, /اسکن بارکد اصلی کالا/);
    assert.match(operationsPage, /تکمیل مقدار دریافت با اسکن/);
});
