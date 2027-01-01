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
    assert.ok(source.includes('if (!globalThis.crypto?.subtle)'));
    assert.ok(source.includes('globalThis.crypto.subtle.digest('));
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

    assert.doesNotMatch(receivables, /const labels: Record<string, string>/);
    assert.doesNotMatch(payables, /const statusLabel: Record<string, string>/);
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

void test('cash register movements retain retry keys and localize financial confirmations', () => {
    const source = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const catalog = read(
        'app/Support/PlatformIntelligence/PlatformFeatureCatalog.php',
    );
    const locale = read('resources/js/lib/locale.ts');

    assert.ok(source.includes('lenya:cash-register-movement:'));
    assert.ok(source.includes('cashMovementIdempotencyKey('));
    assert.ok(source.includes('sessionStorage.getItem(storageKey)'));
    assert.ok(
        source.includes('sessionStorage.setItem(storageKey, idempotencyKey)'),
    );
    assert.ok(source.includes('sessionStorage.removeItem(storageKey)'));
    assert.ok(
        source.includes("errors.idempotency_key?.includes('قبلاً ثبت شده')"),
    );
    assert.ok(source.includes('operations.cash.result.alreadyRecorded'));
    assert.ok(source.includes('operations.cash.confirm.openShift'));
    assert.ok(source.includes('operations.cash.confirm.movement.in'));
    assert.ok(source.includes('operations.cash.confirm.movement.out'));
    assert.ok(source.includes('operations.cash.confirm.closeShift'));

    const featureKeys = [
        'operations.cash.shift.open',
        'operations.cash.shift.movement',
        'operations.cash.shift.close',
    ];
    for (const key of featureKeys) {
        assert.ok(catalog.includes("'" + key + "'"));
        assert.ok(source.includes("'" + key + "'"));
    }

    const localeKeys = [
        'operations.cash.confirm.openShift',
        'operations.cash.confirm.movement.in',
        'operations.cash.confirm.movement.out',
        'operations.cash.confirm.closeShift',
        'operations.cash.result.opened',
        'operations.cash.result.movement.in',
        'operations.cash.result.movement.out',
        'operations.cash.result.closed',
        'operations.cash.result.alreadyRecorded',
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
        for (const key of localeKeys) {
            assert.ok(
                dictionary.includes("'" + key + "':"),
                language + ' is missing ' + key,
            );
        }
    }
});

void test('store purchase payment confirmation and feedback use all supported locales', () => {
    const source = read(
        'resources/js/pages/verticals/store/live/purchase-payments/index.tsx',
    );
    const locale = read('resources/js/lib/locale.ts');

    assert.match(source, /financialPayment\.purchase\.confirm/);
    assert.match(source, /financialPayment\.purchase\.result\.saved/);
    assert.match(source, /financialPayment\.purchase\.result\.failed/);
    assert.match(source, /window\.confirm\(/);
    assert.match(source, /idempotency_key: requestKey\(\)/);

    const keys = [
        'financialPayment.purchase.confirm',
        'financialPayment.purchase.result.saved',
        'financialPayment.purchase.result.failed',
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

void test('payable and receivable payment reversal forms are accessible, idempotent and cheque-aware', () => {
    const payables = read(
        'resources/js/pages/workspaces/financial-payables/index.tsx',
    );
    const receivables = read(
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
    );
    const service = read('app/Services/Financial/FinancialDocumentService.php');
    const routes = read('routes/advanced-finance.php');
    const locale = read('resources/js/lib/locale.ts');

    for (const [source] of [
        [payables, 'payable'],
        [receivables, 'receivable'],
    ]) {
        assert.match(source, /reversalReasons/);
        assert.match(source, /reversalErrors/);
        assert.match(source, /reversingPaymentId/);
        assert.match(source, /reversalAttempts/);
        assert.match(source, /payment\.chequeLinked/);
        assert.match(source, /!payment\.reversedAt/);
        assert.match(source, /!payment\.chequeLinked/);
        assert.match(source, /financialPayment\.field\.reversalReason/);
        assert.match(source, /financialPayment\.action\.reversePayment/);
        assert.match(source, /financialPayment\.action\.reversingPayment/);
        assert.match(
            source,
            /aria-invalid=\{Boolean\(\s*reversalErrors\[\s*payment\s*\.id\s*\],?\s*\)\}/,
        );
        assert.match(source, /maxLength=\{\s*500\s*\}/);
        assert.match(source, /minLength=\{\s*5\s*\}/);
        assert.match(source, /getFinancialPaymentReversalAttempt\(/);
    }

    assert.match(payables, /\/financial-payables\/['\s\S]*?\/reverse/);
    assert.match(receivables, /\/financial-receivables\/['\s\S]*?\/reverse/);
    assert.match(service, /public function reversePayablePayment\(/);
    assert.match(service, /public function reverseReceivablePayment\(/);
    assert.match(
        routes,
        /financial-payables\/\{payable\}\/payments\/\{payment\}\/reverse/,
    );
    assert.match(
        routes,
        /financial-receivables\/\{receivable\}\/payments\/\{payment\}\/reverse/,
    );

    const keys = [
        'financialPayment.field.reversalReason',
        'financialPayment.action.reversePayment',
        'financialPayment.action.reversingPayment',
        'financialPayment.payment.reversalReason',
        'financialPayment.payment.chequeLinked',
        'financialPayment.payment.reversedSuccess',
        'financialPayment.payment.reverseFailed',
        'financialPayment.validation.reversalReason',
        'financialPayment.confirm.reversePayment',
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

void test('payment reversal retries keep an idempotency key across reloads without storing the reason', () => {
    const payables = read(
        'resources/js/pages/workspaces/financial-payables/index.tsx',
    );
    const receivables = read(
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
    );
    const helper = read(
        'resources/js/lib/financial-payment-reversal-attempt.ts',
    );

    for (const [source, kind] of [
        [payables, 'payable'],
        [receivables, 'receivable'],
    ]) {
        assert.match(source, /getFinancialPaymentReversalAttempt\(/);
        assert.match(
            source,
            new RegExp('lenya:financial-' + kind + '-reversal:'),
        );
        assert.match(source, /clearFinancialPaymentReversalAttempt\(/);
        assert.match(source, /reversalSubmissionLock\.current/);
    }

    assert.match(helper, /crypto\?\.subtle/);
    assert.match(helper, /subtle\.digest\(/);
    assert.match(helper, /'SHA-256'/);
    assert.match(helper, /sessionStorage\.getItem\(storageKey\)/);
    assert.match(helper, /sessionStorage\.setItem\(/);
    assert.match(helper, /storedAttempt\?\.signatureHash === signatureHash/);
    assert.match(helper, /sessionStorage\.removeItem\(storageKey\)/);
    assert.doesNotMatch(helper, /JSON\.stringify\(\{[^}]*reason\s*:/s);
});

void test('payable and receivable settlement expose explicit third-currency account values', () => {
    const payables = read(
        'resources/js/pages/workspaces/financial-payables/index.tsx',
    );
    const receivables = read(
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
    );
    const service = read('app/Services/Financial/FinancialDocumentService.php');

    for (const source of [payables, receivables]) {
        assert.match(source, /account_amount/);
        assert.match(source, /account_exchange_rate/);
        assert.match(source, /accountAmounts/);
        assert.match(source, /accountExchangeRates/);
        assert.match(source, /financialPayment\.field\.accountAmount/);
        assert.match(source, /financialPayment\.field\.accountExchangeRate/);
        assert.match(source, /financialPayment\.payment\.accountAmount/);
    }

    assert.match(service, /resolvePaymentAccountAmounts\(/);
    assert.match(service, /account_amount/);
    assert.match(service, /account_exchange_rate/);
    assert.match(service, /payment->account_amount !== null/);
});
