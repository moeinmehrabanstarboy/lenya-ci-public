# Advanced Financial System — QA Handoff

Branch: \`feature/finance-system-completion\`

## Scope delivered on this branch

- Supplier payables are created from purchase receipts, posted to the shared ledger, and support partial/full payments with exchange-rate differences.
- Sales create receivables and a balanced journal entry; customer receipts support partial/full settlement.
- Purchase documents split inventory value from non-inventory expenses and credit supplier payables.
- Bank CSV import validates account ownership, currency, dates, amounts, row limits and duplicate fingerprints. Matching requires an exact account, amount, currency, direction and local transaction date match.
- Non-cash assets and liabilities create opening journal entries.
- Financial analytics include cumulative trial balance and balance sheet, period profit/loss, receivable/payable aging and cash/bank balances.
- Organization settings include timezone, currency precision and rounding mode. Existing ledger timestamps remain stored in UTC and payment history is presented in the organization timezone.
- Trial balance and profit/loss preserve separate currency totals. The balance sheet is shown in the organization's base currency; foreign-currency legacy entries are not silently summed without conversion. The base currency is locked after the first ledger entry to protect historical balances.
- The balance sheet also exposes separate asset, liability, equity and current-earnings totals per currency; unlike-currency values are never combined. Foreign-currency supplier/customer settlements use the payment-date exchange rate and record the actual cash-account currency. Foreign-currency sales may be settled into either a same-currency or base-currency account.
- New ledger lines receive their tenant/workspace-scoped chart account at insert time. Historical posted lines remain immutable; analytics resolves their chart mapping from the original financial-account/category references without rewriting the ledger.

## Important implementation notes

- The accounting chart is tenant/workspace scoped. Financial accounts and categories are mapped to separate chart accounts.
- Journal posting uses the shared append-only ledger, exact decimal arithmetic, workspace authorization and idempotency keys.
- A sale payment is posted once through the sale journal; the former second cash-income write was removed.
- The balance sheet is cumulative through the selected end date. Profit/loss is limited to the selected date range.
- Bank import accepts UTF-8/compatible CSV with required headers \`date,amount,currency\`; optional headers are \`description,reference\`. Values are comma-delimited. Maximum upload is 5 MB and 10,000 transaction rows.

## Local verification still required

GitHub Actions and local execution have not been treated as passed by this handoff. Run the migrations and verify them against the supported MySQL version before production use.

Required checks:
1. Run the full migration suite on a clean MySQL database and on a copy of an existing Lenya database.
2. Run \`php artisan test tests/Feature/Financial tests/Feature/Operations/SharedOperationsServiceTest.php tests/Unit/Financial\`.
3. Run \`npm run build\` and the frontend contract tests.
4. Verify the receivables, payables, bank reconciliation, balance items and analytics pages in a browser at desktop and mobile widths; check RTL, keyboard focus, form errors, pagination and vertical scrolling.
5. Exercise concurrent payment requests, duplicate CSV imports, cross-workspace account/ledger IDs, and bank matching races, including foreign-currency bank accounts whose ledger journal is denominated in the organization's base currency.
6. Confirm the accounting equation after opening balances, supplier bills/payments, sales/receipts, FX differences and reversals.

Do not deploy until the database migration, test suite, frontend build and browser acceptance checks pass.

## Addendum — 2026-12-03

- Bank/cash account balances must be presented in the account's own currency. For advanced journal-backed payments, use the persisted payment amount when the account currency matches the document currency, or the base amount when the account currency is the organization's base currency; do not relabel a base-currency journal amount as a foreign-currency account balance.
- The regression scenario now records a 10 USD customer receipt and a 4 USD supplier payment while the organization base currency is EUR at 0.9000, then expects a 6.0000 USD account balance.
- Balance aggregation uses the domain Decimal helper for individual movements instead of relying on SQLite floating-point SUM precision. This test remains pending execution on SQLite and MySQL 8.4; no local or Actions test pass is claimed.
