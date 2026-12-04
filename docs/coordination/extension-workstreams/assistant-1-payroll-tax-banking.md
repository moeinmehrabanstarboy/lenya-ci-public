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
- Latest development SHA verified: `1490a1d7103208a0c05395bb77f25f925656c031`
- Latest sync commit on this workstream: `e1faf6d1521e63c592990eb463ef3b428dc97726`
- Latest tested code commit: `ddc95af00faf12d89d558fd24f893b628bc4bcdd`
- Draft PR for CI/review: [#62](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/62)
- PR remains Draft and explicitly marked DO NOT MERGE. No PR merge, force push, branch deletion, or changes to main/development were performed.
- All development syncs were non-destructive merge commits preserving both histories.

## Real progress

| Workstream | Progress | Current evidence |
|---|---:|---|
| Payroll, tax and insurance | 29% | Tenant/workspace/branch-scoped schema, employee create, contract create/activation, period creation, branch/currency-scoped payroll-run creation, idempotency, Audit and CI coverage. Components/attendance inputs, statutory computation, payslips, approval/lock, retro corrections, reports and Ledger posting remain incomplete. |
| Tax Administration invoices | 0% | No invoice aggregate or official production adapter committed yet. |
| Cheques and cheque books | 0% | No cheque/checkbook state machine committed yet. |
| Weighted maturity and liquidity | 0% | No calculator or report committed yet. |
| Overall mission | 7.25% | The first Payroll foundation and period/run lifecycle slices are implemented; the other workstreams remain outstanding. |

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
- `database/migrations/2026_12_04_120000_add_payroll_run_scope_key.php`
- `app/Models/PayrollEmployee.php`
- `app/Models/PayrollContract.php`
- `app/Models/PayrollRuleSet.php`
- `app/Models/PayrollPeriod.php`
- `app/Models/PayrollRun.php`
- `app/Models/PayrollSlip.php`
- `app/Models/PayrollSlipLine.php`
- `tests/Feature/Payroll/PayrollFoundationSchemaTest.php`

Seven Tenant/Workspace-scoped tables exist: employees, contracts, statutory rule sets, periods, payroll runs, payslips and payslip lines. Composite foreign keys scope employee, branch, cost center, period and ledger references. A follow-up migration adds `run_scope_key` to PayrollRun and replaces the old period-wide revision key with a unique key across Tenant, Workspace, period, branch/currency scope and revision. Existing rows are backfilled to a stable scope. Rollback refuses to erase branch-scoped distinctions if they exist.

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

### Payroll periods and runs
- `app/Services/Payroll/CreatePayrollPeriod.php`
- `app/Services/Payroll/CreatePayrollRun.php`
- `tests/Feature/Payroll/PayrollPeriodAndRunCreationTest.php`

Payroll periods are Workspace-wide Draft records; creation requires Payroll manage permission and a workspace-wide role. Duplicate codes and intersecting date ranges are rejected, including a shared boundary day. Period creation is audited without personal information.

Payroll runs are isolated by branch and currency scope. Each run has a per-scope revision and a persisted idempotency key/hash. Replaying a request with the same key and identical canonical payload returns the original run; reusing the key for a different period/branch/currency is rejected. Run creation validates period and branch scope, membership/permission, write entitlement and currency code. Payroll period and run Audit events validate Tenant/Workspace subject ownership and whitelist metadata.

The payroll run is only an empty Draft at this stage; no gross/net calculation is claimed yet.

### Shared financial infrastructure to reuse
- `PostFinancialJournalEntry` for balanced, idempotent Ledger journals and financial Audit.
- `RecordFinancialTransaction` for bank/cash receipt/payment integration where appropriate.
- `FinancialAccount`, `LedgerEntry/LedgerLine`, `FinancialChartAccount`, cost centers and bank reconciliation.
- `RecordAuditEvent` for append-only Audit.
- `CurrentTenant`, `WorkspacePermission`, memberships and entitlement enforcement.
- `Decimal` and `CurrencyPolicy` for exact amounts and currency precision.

Direct writes to LedgerEntry/LedgerLine remain forbidden. Posted accounting entries are immutable; corrections must use reversal/replacement. Payroll should post through `PostFinancialJournalEntry` after payroll chart-account mapping and finance permission checks are designed.

## Statutory-source and production-integration gate

Current statutory rates and ceilings have NOT been hardcoded. Current research has not yet verified authoritative official source documents and their effective dates from the responsible Iranian authorities. Search results found third-party reproductions and news summaries, but these are not an acceptable basis for activating statutory rules.

Rule sets default to Draft. Before activating any tax/insurance rule, record the issuing authority, official document number, official URL, publication/document date, effective range, version, reviewer and approval timestamp. No tax calculation is production-ready until those rules are backed by official evidence and tested.

The Tax Administration connector must be implemented behind a versioned adapter interface. Real certificates/private keys/tokens must be obtained only from runtime Secret storage; they must never be written to Git, fixtures, logs or ordinary application records. Keep a deterministic Mock/sandbox adapter for tests until the official current technical contract and approved credentials are confirmed. No claim of live production connectivity is made.

## CI / test checkpoint

For commit `ddc95af00faf12d89d558fd24f893b628bc4bcdd`, all four workflows completed successfully:
- `tests`: success; PHP static quality, SQLite-specific checks, Frontend Contract tests and Vite Build all passed.
- `operations-mysql`: success; MySQL 8.4 migrations, complete Laravel suite and MySQL migration rollback/reapply all passed.
- `security-audit`: success; Composer and npm dependency audits passed.
- `payment-gateway`: success; payment migrations, Vandar tests and payment formatting passed.

For earlier code commits `8ec62e5...`, `4a7f686...` and `2df0a7a...`, the full workflow set was also green. Local PHP/MySQL execution is not available in this session; CI is the executed validation evidence.

## Last completed work

- Re-synced the branch with `development` through `1490a1d...` without rewriting history or changing shared branches.
- Added dedicated Payroll, tax-invoice and cheque permission pairs.
- Added Payroll foundation schema/models and privacy/schema tests.
- Added secure employee creation, branch-scoped authorization, encrypted personal data, duplicate identity fingerprinting and PII-safe Audit.
- Added contract creation and Draft status, exact currency precision handling, and contract activation with overlap prevention and Audit.
- Added Payroll period creation with overlap prevention and Audit.
- Added Payroll run creation with branch/currency-specific revisions, idempotency and Audit.
- Fixed Audit normalizer placement and confirmed all four CI workflows green on `ddc95af...`.
- Opened draft PR #62 to exercise CI; it remains unmerged and must remain unmerged.

## Blockers / outstanding decisions

- No authoritative current official tax/insurance rule sources have yet been verified.
- Official current Tax Administration API contract, approved transport/provider and sandbox credentials are not yet established.
- HR privacy policy / permissions for viewing full employee name and compensation need explicit endpoints/DTOs; default serialization is intentionally restrictive.
- Need a product decision for workday/leave/holiday treatment and payroll proration; no inferred holiday treatment is to be applied.
- Payroll accounting account mapping must be confirmed against existing chart-of-accounts APIs before posting.
- Need agreement for cheque lifecycle transitions, endorsement/assignment rights, currency/FX behavior and partial settlement allocations.

## NEXT ACTION

1. Implement payroll component definitions and per-run employee inputs for base pay, benefits, overtime, deductions, advances and approved attendance/leave data; persist exact Decimal amounts and tax/insurance flags without applying unverified statutory rates.
2. Add update/termination and immutable contract revision history; add branch-scoped employee/contract listing with explicit authorized DTOs.
3. Add a versioned statutory rule engine that remains Draft/inactive until backed by authoritative official documents; then build deterministic gross/net computation and payslip snapshots.
4. Add payroll period calculation, approval/lock, retroactive correction history and balanced Ledger journal posting.
5. Implement React/Inertia screens and reports.
6. Continue with tax invoice adapter/Mock and then cheque/checkbook lifecycle and weighted maturity, with full integration/security/regression tests.


## Latest checkpoint — Payroll components and run inputs

- Branch head before this checkpoint commit: `8a7ff1d8252ecc16d0ca1f08304ae68ea6e92e31`
- Current development SHA observed: `0954ce8b2361cff90d4f73d68df87af0f5d53bd1`
- CI status on the exact branch head: security-audit: completed/success; tests: completed/failure; payment-gateway: completed/success; operations-mysql: completed/success
- No production tax or insurance rate has been activated.

### New Payroll files

- `database/migrations/2026_12_04_150000_create_payroll_components_and_run_inputs.php`
- `app/Models/PayrollComponent.php`
- `app/Models/PayrollRunInput.php`
- `app/Services/Payroll/CreatePayrollComponent.php`
- `app/Services/Payroll/ActivatePayrollComponent.php`
- `app/Services/Payroll/CreatePayrollRunInput.php`
- `tests/Feature/Payroll/PayrollComponentAndRunInputTest.php`

### Component and input behavior

- Component definitions are versioned by code and Workspace, have effective dates, start as Draft, and require explicit activation.
- Activating a component version is rejected when another active version of the same code has an overlapping effective range.
- Run input rows snapshot component code/version/name/type, currency, quantity, unit rate, amount, taxable/insurable/employer-cost flags, source and branch/cost-center attribution.
- Run input creation requires an active employee, active contract, active component, valid period overlap, matching currency, scope/permission/entitlement, and a Draft run/period.
- Run input requests are idempotent. Exact replay returns the prior row; a reused key with a different payload is rejected.
- When a Payroll run is Workspace-wide, the input row resolves and retains the employee/contract/cost-center branch. Conflicting branch identities are rejected.
- Amounts use exact decimal string multiplication and CurrencyPolicy normalization; no floating-point arithmetic is used. Unit tests cover signed/fractional multiplication and zero.
- Audit metadata for component and run-input changes excludes amounts and source references. Default model serialization hides run-input quantity, rate, amount and idempotency fields.

### Validation / limitations

- The previous commit `ddc95af00faf12d89d558fd24f893b628bc4bcdd` passed all four workflows, including MySQL 8.4 and the full Laravel suite.
- That prior green result does not certify the newly added component/run-input code. The exact-head CI state is recorded above and must be green before this slice is marked validated.
- Local PHP/MySQL execution is not available in this session; use GitHub Actions for repository-side validation.
- Statutory tax/insurance calculation, finalized gross/net, payslips, approval/lock, retroactive corrections, and Ledger posting remain incomplete.
- Tax Administration, cheques/checkbooks and weighted maturity are still at 0% implementation.

## Updated NEXT ACTION

1. Complete CI on the latest component/run-input commit; fix any Pint, PHP, SQLite, MySQL 8.4, migration rollback/reapply or security failure.
2. Finish the deterministic payroll calculation pipeline using the existing `CalculatePayrollAmounts` / `ProgressiveTaxCalculator` building blocks, with official statutory rule sets remaining inactive until source verification.
3. Add rule-source provenance and independent review for each tax/insurance ruleset; add payslip snapshots and payroll approval/lock.
4. Implement contract revisions/termination, retroactive adjustment history, authorized HR DTOs and branch/workspace/cost-center reports.
5. Post approved payroll through the shared `PostFinancialJournalEntry` service only; do not write directly to Ledger tables.
6. Implement Tax Administration profile/invoice/Mock adapter, then cheque/checkbook state machine and weighted maturity, with full integration/security tests.
