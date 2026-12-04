# Assistant 1 — Payroll, Tax Invoicing, Cheques and Weighted Maturity

## Mission scope

The full specialist mission was received on 2026-12-04 and remains in scope:
1. Payroll, personnel, contracts, attendance inputs, statutory tax/insurance, payslips, period approval/lock, reports and Ledger journals.
2. Iran Tax Administration electronic invoices, taxpayer/branch profiles, official adapter, delivery status, corrections/cancellations, idempotency, history and Mock/sandbox.
3. Cheque books, issued/received cheques, controlled lifecycle, transfers, partial/full collection, returns, voids, custody, reminders, printable layouts and Audit.
4. Weighted cheque maturity, separate incoming/outgoing totals, currency isolation, outstanding balances, details and liquidity forecasting.

## Repository, branch and coordination

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `assistant-1-payroll-tax-banking`
- Integration target: `development` (only the coordinator may merge)
- Latest development SHA verified: `af759f0ccc532f7d31e05bef6b98a4aa0976b537`
- Latest workstream sync commit before this checkpoint update: `f2620b7135954f722cd383f3bfed497b17716e15`
- Previous code/tested commit: `4a7f6862cef035da3cff3383b79a90ed18dee8ef`
- Draft PR for CI/review: [#62](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/62)
- PR remains Draft and explicitly marked DO NOT MERGE. No PR merge, force push, branch deletion, or changes to main/development were performed.
- All development syncs were non-destructive merge commits preserving both histories.

## Real progress

| Workstream | Progress | Current evidence |
|---|---:|---|
| Payroll, tax and insurance | 18% | Tenant/workspace/branch-scoped schema, private employee create, contract create and activation, period/rule/run/slip foundation, dedicated permissions, PII-safe Audit and tested contract overlap prevention. Calculation, actual statutory rule activation, leave/attendance, payroll components, payslip UI, approval/lock, retro corrections, reports and Ledger posting remain incomplete. |
| Tax Administration invoices | 0% | No invoice aggregate or official production adapter committed yet. |
| Cheques and cheque books | 0% | No cheque/checkbook state machine committed yet. |
| Weighted maturity and liquidity | 0% | No calculator or report committed yet. |
| Overall mission | 4.5% | Only the first payroll foundation/lifecycle slice is implemented; the other workstreams remain outstanding. |

Percentages are conservative implementation estimates, not test-completion claims. The overall mission is far from complete.

## Implemented files / current design

### Permissions
- `app/Support/Workspaces/WorkspacePermission.php`
- `app/Support/Workspaces/WorkspacePermissionCatalog.php`
- `tests/Unit/Workspaces/WorkspacePermissionTest.php`

Dedicated permission pairs:
- `payroll.view/manage`
- `tax_invoices.view/manage`
- `cheques.view/manage`

Built-in owner/admin can manage these modules. Manager has tax-invoice and cheque access but no Payroll access by default; regular members have no access. Custom roles can receive module-specific permissions. Backend checks remain mandatory.

### Payroll schema and models
- `database/migrations/2026_12_04_100000_create_payroll_foundation_tables.php`
- `app/Models/PayrollEmployee.php`
- `app/Models/PayrollContract.php`
- `app/Models/PayrollRuleSet.php`
- `app/Models/PayrollPeriod.php`
- `app/Models/PayrollRun.php`
- `app/Models/PayrollSlip.php`
- `app/Models/PayrollSlipLine.php`
- `tests/Feature/Payroll/PayrollFoundationSchemaTest.php`

Seven Tenant/Workspace-scoped tables exist: employees, contracts, statutory rule sets, periods, payroll runs, payslips and payslip lines. Composite foreign keys scope employee, branch, cost center, period and ledger references. Payroll run revisions are unique per Workspace and period, avoiding nullable-branch uniqueness gaps on MySQL.

Sensitive fields are encrypted at rest (employee name, national ID, mobile and email). National-ID duplicate matching uses a keyed HMAC fingerprint. Personal/salary values, run totals, hashes/idempotency data and payslip values are hidden from default model serialization. Authorized UI/API endpoints must explicitly return only permitted fields.

### Employee lifecycle foundation
- `app/Services/Payroll/PayrollAuthorization.php`
- `app/Services/Payroll/CreatePayrollEmployee.php`
- `app/Services/Audit/RecordAuditEvent.php`
- `tests/Feature/Payroll/CreatePayrollEmployeeTest.php`

Employee creation validates Workspace/Branch/Cost Center ownership, verifies active tenant/workspace membership, Payroll permission and write entitlement, enforces branch membership, prevents duplicate employee codes and HMAC-fingerprints national identifiers. Audit is append-only and excludes PII. Custom Payroll operators with no active branch membership fail closed. Only owner/admin have workspace-wide branch access by default.

### Contract lifecycle foundation
- `app/Services/Payroll/CreatePayrollContract.php`
- `app/Services/Payroll/ActivatePayrollContract.php`
- `tests/Feature/Payroll/CreatePayrollContractTest.php`
- `tests/Feature/Payroll/ActivatePayrollContractTest.php`

Contract creation validates employee/workspace/branch/cost-center scope, dates, currency, precision and positive salary. Contracts are created as Draft. Currency normalization is checked for silent value changes; an amount that would be rounded to a different value is rejected rather than silently altering contractual salary.

Activation locks Workspace, employee and contract rows, verifies the active employee and Payroll permission, prevents overlapping active contract date ranges, updates status and writes an Audit event. Contract created/activated events log only minimal non-sensitive metadata. More contract history/revision/termination functions are still outstanding.

### Shared financial infrastructure to reuse
- `PostFinancialJournalEntry` for balanced, idempotent Ledger journals and financial Audit.
- `RecordFinancialTransaction` for bank/cash receipt/payment integration where appropriate.
- `FinancialAccount`, `LedgerEntry/LedgerLine`, `FinancialChartAccount`, cost centers and bank reconciliation.
- `RecordAuditEvent` for append-only Audit.
- `CurrentTenant`, `WorkspacePermission`, memberships and entitlement enforcement.
- `Decimal` and `CurrencyPolicy` for exact amounts and currency precision.

Direct writes to LedgerEntry/LedgerLine remain forbidden. Posted accounting entries are immutable; corrections must use reversal/replacement. Payroll should post through `PostFinancialJournalEntry` after payroll chart-account mapping and finance permission checks are designed.

## Statutory-source and production-integration gate

Current statutory rates and ceilings have NOT been hardcoded. Current web research has not yet verified authoritative official source documents and their effective dates from the responsible Iranian authorities. Search results found third-party reproductions and news summaries, but these are not an acceptable basis for activating statutory rules.

Rule sets default to Draft. Before activating any tax/insurance rule, record the issuing authority, official document number, official URL, publication/document date, effective range, version, reviewer and approval timestamp. No tax calculation is production-ready until those rules are backed by official evidence and tested.

The Tax Administration connector must be implemented behind a versioned adapter interface. Real certificates/private keys/tokens must be obtained only from runtime Secret storage; they must never be written to Git, fixtures, logs or ordinary application records. Keep a deterministic Mock/sandbox adapter for tests until the official current technical contract and approved credentials are confirmed. No claim of live production connectivity is made.

## CI / test checkpoint

For commit `8ec62e511a6ef69b626fe201d1f40e70fa60886a`, all four workflows completed successfully:
- `tests`: success (PHP static quality, frontend contract tests and frontend build included).
- `operations-mysql`: success (MySQL 8.4 migrations and complete Laravel suite).
- `security-audit`: success (Composer and npm dependency audits).
- `payment-gateway`: success (migration, Vandar tests and payment formatting).

For commit `4a7f6862cef035da3cff3383b79a90ed18dee8ef`, all four workflows also completed successfully:
- PHP static quality, frontend contract tests and Vite build: success.
- MySQL 8.4 migrations and complete Laravel suite: success.
- Composer/npm security audit: success.
- Vandar payment tests and formatting: success.

The latest branch sync commit `f2620b7135954f722cd383f3bfed497b17716e15` imports the subsequently updated development workflow/documentation files without overlapping Payroll source files. A new CI run is required for this exact merge commit plus this checkpoint update. Local PHP/MySQL execution is not available in this session.

## Last completed work

- Re-synced the branch with `development` through `af759f0...` without rewriting history or changing shared branches.
- Added dedicated Payroll, tax-invoice and cheque permission pairs.
- Added Payroll foundation schema/models and initial privacy/schema tests.
- Added secure employee creation, branch-scoped authorization, encrypted personal data, duplicate identity fingerprinting and PII-safe Audit.
- Added contract creation and Draft status, currency precision loss rejection, and contract activation with overlap prevention and Audit.
- Corrected earlier Pint/Audit-normalizer failures and corrected the IRR precision test failure.
- Opened draft PR #62 to exercise CI; it remains unmerged and must remain unmerged.

## Blockers / outstanding decisions

- No authoritative current official tax/insurance rule sources have yet been verified.
- Official current Tax Administration API contract, approved transport/provider and sandbox credentials are not yet established.
- HR privacy policy / permissions for viewing full employee name and compensation need explicit endpoints/DTOs; default serialization is intentionally restrictive.
- Need a product decision for workday/leave/holiday treatment and payroll proration; no inferred holiday treatment is to be applied.
- Payroll accounting account mapping must be confirmed against existing chart-of-accounts APIs before posting.
- Need agreement for cheque lifecycle transitions, endorsement/assignment rights, currency/FX behavior and partial settlement allocations.

## NEXT ACTION

1. Poll CI for the latest branch sync/checkpoint commit and fix any actual failures.
2. Add employee/contract updates, termination, immutable revision history, branch-scoped listing and explicit authorized DTOs.
3. Add configurable benefits, deductions, overtime, advances and attendance/leave inputs with auditable snapshots.
4. Build versioned tax/insurance rules that remain Draft/inactive until backed by authoritative official documents; then build deterministic payroll calculation and payslip snapshots.
5. Add payroll period calculation, approval/lock, retroactive correction history and balanced Ledger journal posting.
6. Implement React/Inertia screens and reports.
7. Continue with tax invoice adapter/Mock and then cheque/checkbook lifecycle and weighted maturity, with full integration/security/regression tests.
