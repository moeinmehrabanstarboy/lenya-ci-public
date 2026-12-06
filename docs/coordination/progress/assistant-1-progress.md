# Assistant 1 — Progress and Recovery Checkpoint

## Assignment and immutable boundaries
- Assistant: 1 — Payroll, insurance, tax, e-invoicing, cheques, due dates, bank reconciliation and liquidity
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Dedicated branch: `assistant-1-compliance-operations`
- Required baseline: `fc750dadbe363bed89bd9e4562587d311f4103ad`
- Branch origin: `development@77be2108a658aa12c58c828d0fa9e76277bc105c`
- Last implementation checkpoint before this progress-file update: `72ad3e8529ff411d782942b6034e06b33e9bda52`
- Branch was 51 commits ahead of the requested baseline before the latest cheque-test commit; no divergence from its original development base was observed.
- No changes were made to `main`, `development`, or another assistant's branch.
- No force-push, branch deletion, history rewrite, production-data operation or secret addition was performed.
- No open PR for this branch was found. GitHub Actions branch query returned zero workflow runs at the time of this checkpoint.

## Current status
- Recovery: complete; the actual current branch head was fetched and compared with this file's previous stale checkpoint.
- Development: **65% estimated**. This is a workstream-level estimate based on remaining functional scope, not commit/file count.
- Validation: **0%**. No current-branch tests, static checks, build, migration rehearsal or security workflow has been executed in this session. Comprehensive test execution remains deferred until feature freeze.
- Current focus: verify existing shared payable/cheque/bank flows, finish cheque and liquidity audit, document legal/provider/FX decision gates, then feature-freeze and validate.

## Verified baseline and inherited capabilities
- The assigned branch existed at the requested baseline and was based on `development@77be2108a658aa12c58c828d0fa9e76277bc105c`.
- `main` was previously observed at `b76c84292493a9a5f5baa17396952be5247ae864`; this workstream has not written to it.
- Historical PR #62 (Payroll, Tax Administration and Cheque Operations) was already merged as `2a333f8071b78afa2e8608aa8a0cc46dcddee093`. Its old CI evidence is not current-SHA validation.
- Existing payroll functionality includes employee records, encrypted identifiers/names, versioned contract revisions/termination snapshots, periods/runs, components, legal rule sets, calculators, approvals, shared-ledger posting, payslips, Maker/Checker corrections, reversals, time entries, branch and cost-center reports, and UI.
- Existing tax functionality includes tax profiles, internal Maker/Checker workflow, immutable invoice snapshots, encrypted Outbox payloads, idempotency, append-only events, cancellation/history and UI.
- Existing cheque functionality includes cheque books/sequencing, issue/register, holder history, status transitions, print layouts, settlement allocations/reversals, working calendar/overrides, aging and reminders.
- Existing finance functionality includes accounts, payables/receivables, partial payments, cheque settlement, bank CSV import/deduplication/allocations/reconciliation, shared-ledger opening balances and 180-day per-currency cash-flow analytics.

## Completed in this workstream
1. Added private, no-store UTF-8 CSV export for the 180-day cash-flow forecast, including per-currency totals, daily movements, bank opening/projected balances, source counts/examples and warnings; added throttled route, UI link and feature regression coverage.
2. Added an explicit payroll `absence` time-entry type through service, controller and RTL UI; added immutable absence-minute payslip summary.
3. Added a fail-closed payroll time-policy guard: approved leave, absence or overtime cannot be calculated until the applicable versioned approved policy exists.
4. Rejected zero-minute attendance at controller/service/UI boundaries to prevent accidental daily-wage calculations; added regression coverage.
5. Fixed encrypted payroll employee-name read models using scoped Eloquent reads; raw queries retain identifiers/codes only.
6. Fixed payroll report currency totals to include posted correction deltas for gross, deductions, tax, employee/employer insurance and net.
7. Added MySQL and SQLite triggers for statutory payroll rule-set lifecycle: draft-only insertion, evidence/reviewer requirements for activation, and immutable active versions.
8. Fixed bank opening balances to exclude future-dated ledger entries using organization-local time converted to UTC.
9. Encrypted tax-profile taxpayer identifier, terminal ID, economic code and credential reference at rest; added reversible migration, encrypted casts, hidden serialization, explicit encryption/decryption in raw-query paths, branch-scoped masking and fail-closed corrupt-ciphertext handling.
10. Fixed tax invoice snapshot creation to decrypt required seller identifiers only for the authorized snapshot, reject corrupt ciphertext and retain an unconfigured provider; Outbox payload remains encrypted and integrity-hashed.
11. Wired optional national ID, mobile, work email and birth date into the payroll employee registration form with field-level errors and existing encrypted backend fields.
12. Integrated payroll liabilities with the existing shared `financial_payables` table:
    - Nullable supplier/order/receipt links and unique tenant/workspace/payroll-slip link added by `2026_12_06_130000_add_payroll_slip_payables.php`.
    - A single payable is created for each issued payslip during period lock; it references the already-posted payroll accrual/replacement journal and does not create a second accrual or ledger.
    - The service verifies complete payslip counts, run/slip/currency/branch consistency, latest posted correction journal, and account 2000 credits against corrected net totals.
    - Payable creation is idempotent and emits append-only `payroll_payable_events`; SQLite/MySQL triggers prohibit update/delete of those events.
    - Existing shared payable UI exposes payroll employee/period context and uses the existing payment/bank/cheque flows.
13. Updated payroll correction posting to adjust the existing unpaid payroll payable and append a correction event; it rejects correction posting while any payment is unreversed or an outgoing cheque remains registered/issued. Original payslips and journal history remain immutable; reversal/replacement journals are used.
14. Added regression coverage for payroll payable creation on lock, correction-driven payable adjustment, paid-state blocking and queue reservation safety.
15. Added queue/scheduler and backup/restore runbooks; adjusted database queue reservation timeout to align with long-running jobs and added queue reservation regression coverage.
16. Fixed a known timezone-flaky cheque-aging regression fixture: date inputs and expected weighted maturity now derive from the organization's own timezone, matching the service's documented day-count basis. Commit: `72ad3e8529ff411d782942b6034e06b33e9bda52`. This is a test-code correction only; it has not yet been executed.

## Current changed files of note
- `docs/coordination/progress/assistant-1-progress.md` — this recovery checkpoint.
- `app/Services/Payroll/CreatePayrollDisbursements.php`
- `app/Services/Payroll/LockPayrollPeriod.php`
- `app/Services/Payroll/PayrollRunCorrectionService.php`
- `database/migrations/2026_12_06_130000_add_payroll_slip_payables.php`
- `resources/js/pages/workspaces/financial-payables/index.tsx`
- `tests/Feature/Payroll/WorkspacePayrollAccessTest.php`
- `tests/Feature/Financial/ChequeManagementTest.php`
- Payroll, tax-profile, cash-flow, queue and operations files enumerated in the branch diff from the baseline.

## In progress / remaining engineering work
- Complete end-to-end audit of shared payroll payable lifecycle through partial payment, outgoing cheque issue/settlement/reversal, bank reconciliation and 180-day cash forecast; prove each outflow is counted once.
- Review cheque/checkbook sequencing, uniqueness, state transitions, holder transfer, printing, allocations, bank matching, return/void/reversal, reminders and pagination.
- Review bank import and reconciliation idempotency, duplicate fingerprints, sign/direction, currency precision, partial allocations, cheque matching and CSV formula-injection safety.
- Review due-date weighted maturity, working-day calendar overrides, timezone boundaries, forecast source de-duplication, opening balances, cheque coverage caps, negative balances and per-currency isolation.
- Review employee/contract/department/cost-center privacy end-to-end, including branch access in both controller and service, payroll reports, correction history, exported files and logs.
- Review payroll monthly/weekly/daily/hourly calculation and historical contract snapshots. Partial-period contracts currently fail closed because a verified, owner-approved proration/day-count policy is not available.
- Review all active payroll/tax/insurance rule-set source metadata and enforce that no unsupported or unapproved rule can become effective.
- Review tax profile versioning, snapshot immutability, Outbox encryption/hash, event history, idempotency and retry/recovery. Live provider integration remains disabled until its official current contract, schemas, signing/certificate requirements and authorized Sandbox are verified.
- Establish an explicit owner-approved leave/absence/overtime/proration policy and supply dated authoritative statutory insurance/tax sources, including jurisdiction and effective dates. Do not invent rates or policies.
- Shared FX rate governance is not yet present: current `FinancialDocumentService::fxRate()` accepts a caller-supplied positive rate without an approval registry. This is shared infrastructure; coordinate the approved source/effective-date/reviewer/audit API before changing shared code. Never present caller-supplied rates as independently approved.
- Review responsive/RTL/keyboard accessibility and frontend contracts for payroll and tax pages.

## Technical decisions and safety rules
- Shared accounting only through existing shared ledger and financial document services. No parallel ledger or alternate payment table.
- Payroll accrual journals are not duplicated by payable creation; payment uses the existing payable/cheque/bank ledger lifecycle.
- No payroll correction may silently rewrite a paid payable or an outgoing cheque obligation. Reverse/settle through the official lifecycle first.
- Original payroll, invoice, cheque and journal records are immutable; use auditable reversal/replacement or append-only event records.
- Statutory rates, tax/insurance exemptions, leave, absence, overtime and proration require authoritative dated sources and owner-approved policies; otherwise calculations remain blocked/unconfigured.
- Forecasts are separated by currency; no foreign exchange conversion without an explicitly approved rate source and effective date.
- Tax provider remains `unconfigured`; no live submission, acceptance, polling or successful external validation is claimed.
- Database lifecycle triggers supplement service-level authorization and Eloquent hooks.
- No production records, credentials, secrets or customer PII may be used for testing or committed.

## External dependencies / blockers
- Owner-approved jurisdiction, leave/absence/overtime/proration and statutory rule policy.
- Official current tax administration API contract, schema, signing/certificate requirements and authorized Sandbox credentials.
- Approved shared foreign-exchange-rate registry/contract and reviewer policy.
- Owner's local WAMP/MySQL/browser acceptance; it cannot be performed through the current GitHub API-only session.

## Tests and validation
- Regression test code exists for payroll calculations, employee privacy, absence, rule lifecycle, report corrections, tax snapshot encryption, payroll disbursement/correction, cheque aging and queue reservation.
- Current-branch test suites: **not run**.
- SQLite/MySQL 8.4 migrations, rollback/reapply and feature suites: **not run**.
- TypeScript, lint/format, static analysis, production build and dependency/security audits: **not run**.
- GitHub Actions for this branch: no run found in the branch run-list query. No PR exists yet, so no PR-triggered CI evidence is available.
- Last validation SHA: none.
- Validation completion: **0%**.
- Do not interpret historical PR #62 or another assistant's PR test report as current-branch validation.

## Last successful action
- Made the cheque-aging test fixture derive its issue/due dates and expected weighted date from the organization's configured timezone, removing dependence on the server's default timezone near midnight.
- Committed as `72ad3e8529ff411d782942b6034e06b33e9bda52`.

## Last unsuccessful action
- A GitHub file lookup used a guessed controller path and returned 404; no repository write occurred. The actual payroll payable read/write flow was located in the shared financial service and the actual controller path was recovered from the branch tree.
- Earlier failed source insertion attempt for the tax snapshot helper was already recovered and committed; no uncommitted partial file state is known.

## Exact next step
1. Inspect the shared payable payment, cheque settlement/reversal and bank reconciliation paths as one lifecycle; trace forecast inclusion and cheque coverage by exact IDs and currencies.
2. Inspect the current payroll payable read model's branch scoping and employee-name privacy.
3. Inspect the full cheque aging test and cheque lifecycle for additional CI-reported regressions; keep test date logic aligned with organization timezone.
4. Continue remaining code/UI gaps and update this file before starting another large feature.
5. Only after feature freeze, execute the complete SQLite and MySQL 8.4, migration, authorization/privacy, TypeScript, build and dependency/security validation matrix; fix and rerun failures.
6. Create/update a Draft PR targeting `development`; never merge it and never change `main`.
