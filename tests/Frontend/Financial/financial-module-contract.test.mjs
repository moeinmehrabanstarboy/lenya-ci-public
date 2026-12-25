import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');

const financialAccountsPage = read(
    'resources/js/pages/workspaces/financial-accounts/index.tsx',
);
const budgetsPage = read('resources/js/pages/workspaces/budgets/index.tsx');

const pages = [
    'resources/js/pages/workspaces/ledger/index.tsx',
    'resources/js/pages/workspaces/financial-receivables/index.tsx',
    'resources/js/pages/workspaces/financial-payables/index.tsx',
    'resources/js/pages/workspaces/bank-reconciliation/index.tsx',
    'resources/js/pages/workspaces/tax-invoices/index.tsx',
    'resources/js/pages/workspaces/financial-balances/index.tsx',
    'resources/js/pages/workspaces/financial-analytics/index.tsx',
];

await test('all finance pages use the shared finance command design', () => {
    for (const path of pages) {
        assert.equal(
            existsSync(resolve(root, path)),
            true,
            path + ' must exist',
        );
        assert.match(
            read(path),
            /financial-command-page/,
            path + ' must use the shared finance design',
        );
    }

    assert.match(read('resources/css/app.css'), /financial-command-page\.css/);
});

await test('business-only financial navigation follows the active workspace type', () => {
    const ledger = read('resources/js/pages/workspaces/ledger/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/WorkspaceLedgerController.php',
    );

    assert.match(controller, /'type'\s*=>\s*\$workspace->type/);
    assert.match(ledger, /workspace\.type === 'business'/);
    assert.match(ledger, /workspace\.id\s*\+\s*'\/financial-payables'/);
    assert.match(ledger, /workspace\.id\s*\+\s*'\/financial-receivables'/);
    assert.match(
        controller,
        /'canViewTaxInvoices'\s*=>\s*\$canViewTaxInvoices/,
    );
    assert.match(ledger, /canViewTaxInvoices\s*&&\s*\(/);
});

await test('ledger keeps branch-scoped accounts and transfers aligned with the selected branch', () => {
    const ledger = read('resources/js/pages/workspaces/ledger/index.tsx');

    assert.match(ledger, /account\.branch_id === null/);
    assert.match(ledger, /String\(account\.branch_id\)/);
    assert.match(ledger, /selected\?\.branch_id\s*===\s*null/);
    assert.match(
        ledger,
        /String\s*\(\s*sourceAccount\.branch_id,?\s*\)\s*!==\s*nextBranchId/,
    );
    assert.match(ledger, /financial_account_id:\s*''/);
    assert.match(ledger, /destination_account_id:\s*''/);
});

await test('ledger cost centers stay aligned with the selected branch', () => {
    const ledger = read('resources/js/pages/workspaces/ledger/index.tsx');

    assert.match(ledger, /selectedCostCenter\?\.branch_id/);
    assert.match(ledger, /center\.branch_id\s*===\s*null/);
    assert.match(ledger, /String\s*\(\s*center\.branch_id,?\s*\)\s*===/);
    assert.match(ledger, /cost_center_id:\s*''/);
});

await test('finance controls explain permission and missing-account prerequisites', () => {
    for (const path of pages.slice(0, 6)) {
        const source = read(path);
        assert.match(
            source,
            /finance-permission-notice/,
            path + ' must explain read-only access',
        );
    }

    for (const path of [
        'resources/js/pages/workspaces/ledger/index.tsx',
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
        'resources/js/pages/workspaces/financial-payables/index.tsx',
        'resources/js/pages/workspaces/bank-reconciliation/index.tsx',
    ]) {
        assert.match(
            read(path),
            /finance-prerequisite-notice/,
            path + ' must explain account prerequisites',
        );
    }
});

await test('empty receivable and payable queues link to their source workflows', () => {
    const receivables = read(
        'resources/js/pages/workspaces/financial-receivables/index.tsx',
    );
    const payables = read(
        'resources/js/pages/workspaces/financial-payables/index.tsx',
    );

    assert.match(receivables, /operations\/sales/);
    assert.match(payables, /operations\/purchasing/);
});

await test('rental fee totals use precise decimal strings and surface server-level validation errors', () => {
    const rental = read('resources/js/pages/workspaces/rental/index.tsx');
    const finance = read('resources/js/lib/finance.ts');

    assert.match(
        finance,
        /export function sumDecimalAmounts\(values: string\[\]\): string \| null/,
    );
    assert.match(rental, /sumDecimalAmounts\(\[/);
    assert.match(rental, /contract\.lateFeeAmount/);
    assert.match(rental, /contract\.damageFeeAmount/);
    assert.match(rental, /lateAndDamageAmount === null/);
    assert.doesNotMatch(rental, /Number\(contract\.lateFeeAmount\)/);
    assert.match(
        rental,
        /formErrorMessage\(\s*handover\.errors,\s*'booking',?\s*\)/,
    );
    assert.match(
        rental,
        /formErrorMessage\(\s*returnForm\.errors,\s*'contract',?\s*\)/,
    );
});

await test('payroll corrections and slips use active-locale date-time formatting', () => {
    const corrections = read(
        'resources/js/pages/workspaces/payroll/corrections/index.tsx',
    );
    const slip = read('resources/js/pages/workspaces/payroll/slips/show.tsx');

    assert.match(
        corrections,
        /import \{[\s\S]*formatPersianDateTime[\s\S]*\} from '@\/lib\/persian-calendar';/,
    );
    assert.match(
        corrections,
        /formatPersianDateTime\(value, props\.workspace\.timezone\)/,
    );
    assert.match(
        slip,
        /import \{ formatPersianDateTime \} from '@\/lib\/persian-calendar';/,
    );
    assert.match(slip, /return formatPersianDateTime\(value, timezone\);/);
    assert.doesNotMatch(corrections, /new Intl\.DateTimeFormat\('fa-IR/);
    assert.doesNotMatch(slip, /new Intl\.DateTimeFormat\('fa-IR/);
});

await test('cheque status transitions are confirmed, guarded, localized and tracked on success', async () => {
    const [page, locale, catalog, routes] = [
        read('resources/js/pages/workspaces/cheques/index.tsx'),
        read('resources/js/lib/locale.ts'),
        read('app/Support/PlatformIntelligence/PlatformFeatureCatalog.php'),
        read('routes/advanced-finance.php'),
    ];

    const transition =
        page
            .split('function transition(item: Cheque, status: string)')[1]
            ?.split('function settleCheque')[0] ?? '';

    assert.match(transition, /cheques\.confirm\.transition/);
    assert.match(transition, /transitioningChequeId !== null/);
    assert.match(transition, /setTransitioningChequeId\(item\.id\)/);
    assert.match(
        transition,
        /recordPlatformFeatureUse\([\s\S]*?workspace\.cheque\.status\.transition/,
    );
    assert.match(transition, /cheques\.status\.updated/);
    assert.match(transition, /cheques\.status\.updateFailed/);
    assert.match(routes, /\/cheques\/\{cheque\}\/transition/);
    assert.match(catalog, /'key' => 'workspace\.cheque\.status\.transition'/);

    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        const start = locale.indexOf(`    ${language}: {`);
        const nextLocale =
            ['fa', 'en', 'zh', 'fr', 'ru']
                .map((candidate) =>
                    locale.indexOf(`    ${candidate}: {`, start + 1),
                )
                .filter((index) => index > start)
                .sort((left, right) => left - right)[0] ?? locale.length;
        const dictionary = locale.slice(start, nextLocale);

        for (const key of [
            'cheques.confirm.transition',
            'cheques.status.updated',
            'cheques.status.updateFailed',
        ]) {
            assert.ok(
                dictionary.includes(`'${key}':`),
                `${language} is missing ${key}`,
            );
        }
    }
});

function buttonOpeningTag(source, markerIndex) {
    const start = source.lastIndexOf('<Button', markerIndex);
    assert.ok(start >= 0, 'small action must belong to a Button');

    let braces = 0;
    let quote = null;
    let escaped = false;
    for (let index = start; index < source.length; index += 1) {
        const character = source[index];
        if (quote !== null) {
            if (escaped) {
                escaped = false;
                continue;
            }
            if (character === '\\') {
                escaped = true;
                continue;
            }
            if (character === quote) {
                quote = null;
            }
            continue;
        }
        if (character === '"' || character === "'" || character === '`') {
            quote = character;
            continue;
        }
        if (character === '{') {
            braces += 1;
            continue;
        }
        if (character === '}') {
            braces -= 1;
            continue;
        }
        if (character === '>' && braces === 0) {
            return source.slice(start, index + 1);
        }
    }

    assert.fail('Button opening tag must terminate');
}
function assertSmallButtonsHave44pxTargets(source, expectedCount, label) {
    const markers = [...source.matchAll(/size="sm"/g)];
    assert.equal(markers.length, expectedCount, label + ' small action count');
    for (const marker of markers) {
        const openingTag = buttonOpeningTag(source, marker.index ?? 0);
        assert.match(openingTag, /className="[^"]*\bmin-h-11\b[^"]*"/);
    }
}

void test('workspace financial account actions meet 44px touch targets', () => {
    assertSmallButtonsHave44pxTargets(
        financialAccountsPage,
        2,
        'workspace financial accounts',
    );
});

await test('workspace budget drafts support bounded undo and redo before explicit validated submission', () => {
    assert.match(
        budgetsPage,
        /import \{ useUndoRedo \} from '@\/hooks\/use-undo-redo'/,
    );
    assert.match(budgetsPage, /function cloneBudgetForm\(values: BudgetForm\)/);
    assert.match(
        budgetsPage,
        /useUndoRedo\(\s*form\.data,\s*applyBudgetFormValues,\s*cloneBudgetForm,\s*20,?\s*\)/,
    );
    assert.match(
        budgetsPage,
        /budgetUndoRedo\.commit\(\{ \.\.\.form\.data, \[field\]: value \}\)/,
    );
    assert.match(budgetsPage, /budgetUndoRedo\.reset\(\)/);
    assert.match(budgetsPage, /budgetFormRef/);
    assert.match(budgetsPage, /event\.isComposing/);
    assert.match(budgetsPage, /event\.repeat/);
    assert.match(
        budgetsPage,
        /target\.closest\(\s*'input, textarea, select, \[contenteditable="true"\]'/,
    );
    assert.match(budgetsPage, /aria-keyshortcuts="Control\+Z Meta\+Z"/);
    assert.match(
        budgetsPage,
        /aria-keyshortcuts="Control\+Shift\+Z Meta\+Shift\+Z Control\+Y"/,
    );
    assert.match(budgetsPage, /className="min-h-11"/);
    assert.match(budgetsPage, /form\.post\(/);
    assert.match(budgetsPage, /budgetValidation\.validate\(\)/);
    assert.doesNotMatch(budgetsPage, /localStorage|sessionStorage/);
});
