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
- Latest development SHA verified: `42ef004bf5506ff8800042a2e076b19af8dfeeb0`
- Latest branch code SHA before this checkpoint update: `ee3aeee3748bcc3488d05056f3e012912e5f962b`
- Draft PR for CI/review: [#62](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/62)
- PR remains Draft and explicitly marked DO NOT MERGE. No PR merge, force push, branch deletion, or changes to main/development were performed.
- Development sync commits on this branch: `8a4bdc1`, `7ca47d4`, `e0e6218`, `2d340db` (all merge commits preserving branch history).

## Real progress

| Workstream | Progress | Current evidence |
|---|---:|---|
| Payroll, tax and insurance | 10% | Tenant/workspace/branch-scoped schema and models; private employee creation flow, isolated permissions and initial security tests. Contracts management, calculation, official legal rules, period workflow, payslip UI/reporting and Ledger posting remain incomplete. |
| Tax Administration invoices | 0% | No invoice aggregate or official production adapter committed yet. |
| Cheques and cheque books | 0% | No cheque/checkbook state machine committed yet. |
| Weighted maturity and liquidity | 0% | No calculator or report committed yet. |
| Overall mission | 2% | Only the first payroll foundation slice is implemented; all other workstreams remain outstanding. |

Percentages are conservative implementation estimates, not test-completion claims. The work is far from complete.

## Implemented files / current design

### Permissions
- `app/Support/Workspaces/WorkspacePermission.php`
- `app/Support/Workspaces/WorkspacePermissionCatalog.php`
- `tests/Unit/Workspaces/WorkspacePermissionTest.php`

Dedicated permission pairs were added:
- `payroll.view/manage`
- `tax_invoices.view/manage`
- `cheques.view/manage`

Built-in owner/admin can manage these modules. Manager has tax-invoice and cheque access but no Payroll access by default; regular members have no access. Custom roles can be granted module-specific permissions. Backend checks remain mandatory.

### Payroll foundation
- `database/migrations/2026_12_04_100000_create_payroll_foundation_tables.php`
- `app/Models/PayrollEmployee.php`
- `app/Models/PayrollContract.php`
- `app/Models/PayrollRuleSet.php`
- `app/Models/PayrollPeriod.php`
- `app/Models/PayrollRun.php`
- `app/Models/PayrollSlip.php`
- `app/Models/PayrollSlipLine.php`
- `app/Services/Payroll/PayrollAuthorization.php`
- `app/Services/Payroll/CreatePayrollEmployee.php`
- `app/Services/Audit/RecordAuditEvent.php`
- `tests/Feature/Payroll/PayrollFoundationSchemaTest.php`
- `tests/Feature/Payroll/CreatePayrollEmployeeTest.php`

The initial schema consists of seven Tenant/Workspace-scoped tables: employees, contracts, statutory rule sets, periods, payroll runs, payslips and payslip lines. Composite foreign keys scope employee, branch, cost center, period and ledger references. Payroll run revisions are unique per Workspace and period, avoiding nullable-branch uniqueness gaps on MySQL.

The employee creation service validates Workspace/Branch/Cost Center ownership, verifies active tenant/workspace membership and `payroll.manage`, checks write entitlement, enforces optional branch membership scope, prevents duplicate employee codes and HMAC-fingerprints national identifiers. Full name, national ID, mobile and email are encrypted at rest; sensitive employee, salary, run-total and payslip values are hidden from default model serialization. Employee creation uses the append-only audit service and keeps PII out of Audit metadata.

### Existing shared infrastructure to reuse
- `PostFinancialJournalEntry` for balanced, idempotent Ledger journals and financial Audit.
- `RecordFinancialTransaction` for shared-bank/cash receipt/payment integration where appropriate.
- `FinancialAccount`, `LedgerEntry/LedgerLine`, `FinancialChartAccount`, cost centers and bank reconciliation.
- `RecordAuditEvent` for append-only Audit.
- `CurrentTenant`, `WorkspacePermission`, memberships and entitlement enforcement.
- `Decimal` and `CurrencyPolicy` for exact amounts and currency precision.

Direct writes to LedgerEntry/LedgerLine remain forbidden. Posted accounting entries are immutable; corrections must use reversal/replacement. Payroll should post through `PostFinancialJournalEntry` after payroll chart-account mapping and finance permission checks are designed.

## Statutory-source and production-integration gate

Current statutory rates and ceilings have NOT been hardcoded. Initial research did not yield sufficient authoritative, current primary-source documentation from the relevant Iranian authorities. Third-party reproductions are not an acceptable basis for activating statutory rules.

Rule sets default to Draft. Before activating any tax/insurance rule, record the issuing authority, official document number, official URL, publication/document date, effective range, version, reviewer and approval timestamp. No tax calculation is production-ready until those rules are backed by official evidence and tested.

The Tax Administration connector must be implemented behind a versioned adapter interface. Real certificates/private keys/tokens must be obtained only from runtime Secret storage; they must never be written to Git, fixtures, logs or ordinary application records. Keep a deterministic Mock/sandbox adapter for tests until the official current technical contract and approved credentials are confirmed. No claim of live production connectivity is made.

## CI / test checkpoint

CI was triggered through the draft PR. At the first observed PR run for commit `b9b435d`:
- `payment-gateway`: success
- `security-audit`: success
- `tests`: failed at `composer ci:check:static` because Pint reported three formatting issues in `WorkspacePermissionCatalog.php`, `PayrollFoundationSchemaTest.php` and `WorkspacePermissionTest.php`.
- `operations-mysql`: cancelled during application install, before MySQL migrations or suite execution.

Those reported formatting issues were corrected in later commits. The employee authorization, creation, and Audit files were added afterward. No workflow run for the latest branch SHA `ee3aeee3748bcc3488d05056f3e012912e5f962b` had yet appeared at the last query. Therefore no passing CI or MySQL test result is claimed for the latest code. Local PHP/MySQL execution is not available in this session.

## Last completed work

- Re-synced the branch with the latest known `development` changes without rewriting history.
- Added specialist permission pairs and role coverage.
- Added Payroll foundation schema/models and initial privacy/schema tests.
- Added employee creation authorization, branch validation, encrypted personal data, duplicate identity fingerprinting, and minimal PII-safe Audit.
- Opened draft PR #62 to exercise CI; it remains unmerged and must remain unmerged.
- Corrected the initial Pint formatting failures after inspecting the actual Actions logs.

## Blockers / outstanding decisions

- No authoritative current official tax/insurance rule sources have yet been verified.
- Official current Tax Administration API contract, approved transport/provider and sandbox credentials are not yet established.
- HR privacy policy / permissions for viewing full employee name and compensation need explicit endpoints/DTOs; default serialization is intentionally restrictive.
- Need a product decision for workday/leave/holiday treatment and payroll proration; no inferred holiday treatment is to be applied.
- Payroll accounting account mapping must be confirmed against existing chart-of-accounts APIs before posting.
- Need agreement for cheque lifecycle transitions, endorsement/assignment rights, currency/FX behavior and partial settlement allocations.

## NEXT ACTION

1. Poll PR #62 Actions for the latest commit, fix actual failures and obtain successful MySQL 8.4 migration/test evidence.
2. Add and test employee/contract lifecycle services, branch-isolation and sensitive-field authorization.
3. Add a versioned statutory rule engine with draft-only rules until supported by authoritative current documents; then build exact payroll calculation and payslip snapshots.
4. Add payroll approval/lock, correction history and balanced Ledger journal posting.
5. Continue with tax invoice adapter/Mock and then cheque/checkbook lifecycle and weighted maturity.
6. Implement React/Inertia pages, reports, audit timelines, documentation and full regression/security coverage.
