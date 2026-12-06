# Assistant 1 — Progress and Recovery Checkpoint

## Assignment
- Assistant: 1 — Payroll, insurance, tax, e-invoicing, cheques, due dates, bank reconciliation and liquidity
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Dedicated branch: `assistant-1-compliance-operations`
- Baseline commit: `fc750dadbe363bed89bd9e4562587d311f4103ad`
- Baseline parent / development snapshot: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- Last completed checkpoint commit: `03f689843672742c8220987f19fd88c02aae2694` (tax profile identifier encryption and fail-closed read handling)
- Status: Recovery completed; cash-flow forecast CSV, payroll absence/fail-closed guards, zero-minute attendance validation, and encrypted employee-name read fixes implemented. Regression tests added but intentionally not executed before feature freeze.

## Verified repository state at start
- Dedicated branch exists and pointed to `fc750dadbe363bed89bd9e4562587d311f4103ad`.
- Its parent is `development@77be2108a658aa12c58c828d0fa9e76277bc105c`.
- `main` was observed at `b76c84292493a9a5f5baa17396952be5247ae864`; it is not to be changed.
- No earlier `docs/coordination/progress/assistant-1-progress.md` exists on this branch.
- Historical PR #62, “Payroll, Tax Administration and Cheque Operations”, is closed and merged (merge commit `2a333f8071b78afa2e8608aa8a0cc46dcddee093`). It is historical evidence, not proof that every current requirement is complete.
- The development tree already contains payroll, tax invoice, cheque, bank reconciliation and corresponding UI/test artifacts. These must be audited and extended rather than re-created.
- PR #62 description reported CI evidence for code commit `54f4344c91bada0effe2cbd4473509d344bb2ca1`: MySQL 8.4 with 576 passed / 1 skipped / 4,263 assertions; SQLite regressions and migration rollback/reapply; frontend checks/build; payment tests; security audit. These are historical PR-reported results, not yet re-verified against the current branch SHA.

## Capability inventory (presence discovered; behavior not yet fully audited)
- Payroll: employees, contracts and revisions/terminations, periods/runs, components, rulesets, calculator, approvals, ledger posting, slips, correction snapshots/events/reversal support, time entries, reports and workspace UI.
- Tax: tax invoice profile, snapshot creation, encrypted outbox, submission queue, profile events, cancellation support and workspace UI.
- Cheques/banking: cheque management, endorsement/custody, reminders, settlement allocations/reversals, cheque printing layouts, bank cheque reconciliation, bank transaction allocations, aging/report and UI.
- Routes/migrations/tests: `routes/payroll.php`, related workspace controllers, migrations and feature/unit suites are present.

## Completed
- Confirmed repository identity and push permission.
- Confirmed dedicated branch and exact baseline/parent SHA.
- Confirmed the branch is based directly on current `development`.
- Confirmed the progress file was missing and created this durable recovery file.
- Identified historical PR #62 and the relevant code inventory on development.
- Added a dedicated private/no-store UTF-8 CSV download for the existing 180-day cash-flow forecast.
- Reused `FinancialDocumentService::analytics()` so workspace and branch authorization remain enforced by the existing service and forecast calculations are not duplicated.
- Added a dashboard download link and a feature regression test for the CSV response headers, BOM and key forecast columns.
- Corrected PHP source escaping for the UTF-8 BOM, RuntimeException and spreadsheet-formula neutralization regex; removed an unused helper.

## In progress
- Audit of inherited payroll, tax outbox, cheque, working-calendar, bank-allocation and forecast implementation continues; presence of code is not treated as full verification.
- Payroll privacy defect fixed: employee names now pass through the encrypted Eloquent cast on time-entry and correction review read models; regression assertions added.
- Fixed payroll report currency totals to add the same posted correction impact deltas (gross, deduction, tax, employee/employer insurance and net) already used by grouped rows; the existing one-row-per-slip join is reused.
- Extended the branch-scoped finalized payroll report test to create, submit, independently approve and post a valid correction through `PayrollRunCorrectionService`, using the shared ledger. It asserts grouped and currency totals both include the same correction deltas.
- Test added but not executed, per the feature-before-testing sequence.
- Legal-rule audit confirms active rule sets require an HTTPS URL on a type-specific allowlist, source authority/reference/document date, non-overlapping effective dates, and a recorded reviewer. Payroll runs persist rule-set IDs and the calculator rejects a run spanning a rule-set boundary.
- Closed the defense-in-depth gap: new MySQL and SQLite triggers require statutory rule sets to be inserted as drafts; permit draft-to-active only with review metadata and official source fields; and prohibit updates/deletes after activation.
- Added `PayrollRuleSetLifecycleTest` regressions for raw-query direct activation without evidence, direct active inserts, and raw updates/deletes of active rows. They are committed but not executed pending feature freeze.
- Audited tax profile internal review: submission writes an append-only event; only owner/admin can approve; approval requires the latest submitter to be a different user; rejection has the same independence check and records reason/events. Approval is explicitly only `ready_for_sandbox`, not official tax approval.
- Audited e-invoice outbox: encrypted payload, SHA-256 integrity hash, unique invoice UID/idempotency key, append-only events, provider key hard-coded `unconfigured`, and no live dispatch path was found. Existing queue code explicitly says it does not send anything.
- Cheque/bank source audit confirms workspace+branch scoping is enforced in services for book registration, cheque creation, lifecycle transitions, holder transfers, settlement/reversal, reminders, bank CSV imports and transaction matching/allocations. Cheque issuance uses workspace locking for checkbook numbering and duplicate idempotency keys; settlement allocations enforce same branch/currency and exact cheque-total balance.
- Shared cross-module dependency identified: `FinancialDocumentService::fxRate()` accepts a caller-supplied positive rate and immediately converts to base currency; no approved FX-rate registry or maker/checker source record exists. Cheque registration stores that caller rate and settlement forwards it. Do not rely on it as approved. This affects shared AP/AR/sales/cheque posting and needs a single shared FX-rate contract before any foreign-currency base-ledger conversion may continue. Current 180-day forecast keeps currencies separated and performs no FX conversion.
- Fixed future-dated balance pollution: the shared analytics bank-balance query now filters `entries.occurred_at <= CarbonImmutable::now(organization_timezone)->utc()`, so forecast opening balances only include posted journals as of the current instant.
- Added `FinancialReportTest::test_cash_flow_opening_bank_balance_excludes_future_dated_ledger_entries`: posts a past and future cash movement and asserts only the past movement appears in the current bank balance/opening forecast. Test added but not executed.
- Payroll/liquidity dependency confirmed: the tree has no payroll payment/disbursement model, migration, service or UI. `PostPayrollRunToLedger` posts payroll expense and net/tax/insurance liabilities only; no immutable payment allocation is linked to a run. Forecasting all posted payroll net totals would double-count after actual salary payment, so a dedicated idempotent payroll disbursement lifecycle is required before including salary outflows in cash-flow forecast. This is a separate implementation slice after the opening-balance fix.
- Completed explicit absence support in time-entry service, controller and RTL UI; absence has minutes and optional note, with no paid/unpaid classification or deduction guessed.
- Added `absence_minutes` to immutable payslip time summaries through an additive migration.
- Added a common calculator guard across monthly/hourly/daily/weekly runs; any approved leave, absence or overtime blocks payroll until a versioned approved valuation policy exists.
- Added regression coverage for absence create/approval and monthly fail-closed behavior for leave, absence and overtime.
- Corrected zero-minute attendance: service, controller and UI all require at least one minute; separate absence type records missed time. Added no-persistence regression coverage.
- Corrected encrypted employee-name reads in `PayrollTimeEntryService::pageData()` and `WorkspacePayrollCorrectionController`: raw queries now fetch employee IDs/codes only, and scoped `PayrollEmployee` Eloquent queries decrypt names before Inertia mapping.
- Added assertions that time-entry DTOs contain plaintext employee names and do not equal the stored ciphertext.
- No tests executed yet; testing remains deferred to feature freeze as instructed.

## Remaining
- Verify all requested payroll features and policy gates; absence recording and common fail-closed payroll behavior are implemented but pending test execution.
- Verify official insurance/tax sources and legally versioned rule-set architecture; do not activate unapproved rates.
- Verify official electronic tax invoice provider contract and authorized sandbox; leave provider unconfigured without them.
- Verify complete cheque/checkbook lifecycle, printing, CSV exports and due-date calendar; initial source audit is in progress.
- Verify 180-day liquidity forecast, opening bank balances, currencies and no double counting; current bank opening balance must exclude future-dated ledger entries.
- Design and implement a payroll disbursement/payment lifecycle that links immutable run liabilities to bank ledger payments so forecasts count unpaid salary once and remove it after payment.
- Review security/privacy, tenant/workspace/branch authorization, audit and data retention; encrypted employee-name reads and tax-profile identifier encryption need test execution.
- Complete UI accessibility/RTL/responsive review and wiring.
- Feature freeze, run comprehensive SQLite and MySQL 8.4 test suites, migration rollback/reapply, static/frontend/security/build checks; fix and rerun failures.
- Create/update a Draft PR to `development`; do not merge it.

## Changed files
- `docs/coordination/progress/assistant-1-progress.md` — durable recovery state and implementation checkpoints.
- `app/Http/Controllers/Workspaces/AdvancedFinancialController.php` — secure forecast CSV response.
- `routes/advanced-finance.php` — throttled export route.
- `resources/js/pages/workspaces/financial-analytics/index.tsx` — forecast CSV download link.
- `tests/Feature/Financial/FinancialReportTest.php` — CSV response and future-dated opening-balance regressions.
- `app/Models/TaxInvoiceProfile.php` — encrypted casts and hidden sensitive fields.
- `app/Http/Controllers/Workspaces/WorkspaceTaxInvoiceController.php` — explicit encryption/decryption and fail-closed behavior around raw queries.
- `database/migrations/2026_12_06_120000_encrypt_tax_invoice_profile_identifiers.php` — reversible at-rest migration.
- `tests/Feature/Tax/SalesTaxInvoiceSnapshotTest.php` — ciphertext storage and authorized plaintext display regression.
- `app/Services/Payroll/PayrollTimeEntryService.php` — explicit absence record.
- `app/Http/Controllers/Workspaces/WorkspacePayrollTimeEntryController.php` — accepts absence type.
- `app/Services/Payroll/CalculatePayrollRun.php` — absence summary and common fail-closed guard.
- `resources/js/pages/workspaces/payroll/time-entries/index.tsx` — absence UI and policy warning.
- `tests/Feature/Payroll/PayrollTimeEntryTest.php` — absence, zero-minute attendance and encrypted-name regressions.
- `app/Http/Controllers/Workspaces/WorkspacePayrollCorrectionController.php` — employee names read through encrypted Eloquent casts.
- `app/Http/Controllers/Workspaces/WorkspacePayrollReportController.php` — currency totals include posted correction deltas.
- `tests/Feature/Payroll/WorkspacePayrollAccessTest.php` — realistic maker/checker correction integration in report totals regression.
- `database/migrations/2026_12_06_110000_enforce_payroll_rule_set_immutability.php` — MySQL/SQLite database-level rule lifecycle triggers.
- `tests/Feature/Payroll/CalculatePayrollRunTest.php` — monthly leave/absence/overtime fail-closed regression.
- `database/migrations/2026_12_06_100000_add_absence_minutes_to_payroll_slip_time_summaries.php` — additive summary column.

## Partially changed files
- No partial working-tree files; implementation slices are committed. Regression tests have not been executed.

## Technical decisions
- Shared accounting must use the existing shared ledger posting service. Do not create a parallel ledger.
- Statutory rates, tax/insurance exemptions, leave, absence, overtime and proration require authoritative dated sources and explicit owner approval; otherwise fail closed / remain unconfigured.
- A web search did not surface a usable current primary-source publication for Iranian statutory rates or the tax API; third-party/historical figures are not used.
- Preserve historical payroll, invoice and cheque events; corrections use reversal/replacement records, never overwrite posted history.
- Currency forecasts remain separated by currency unless an explicitly approved conversion rate is available.
- Provider submissions must be idempotent and recoverable; no live-delivery claim until contract, credentials/certificate and authorized sandbox are verified.
- No changes to `main`, `development`, other workstream branches, or unrelated shared files. Shared financial service changes require a single approved FX-rate contract and explicit workstream coordination.

## External dependencies / blockers
- Owner approval and official current-source references for statutory rules and policies.
- Official current tax administration API/technical contract, schemas, signing/certificate requirements and authorized sandbox/credentials.
- No live provider access has been established.
- Owner's local WAMP/browser acceptance is not available from GitHub CI and remains an external final gate.

## Tests and validation
- Local tests: not run; no repository checkout/runtime is available in this GitHub-API session.
- Historical PR #62 CI evidence: see above; it must not be described as a current-SHA rerun.
- Last validation SHA: none for this new workstream yet.
- Validation percentage: 0% (current branch SHA has not been tested or linted).
- Development completion estimate: 47% (cash opening-balance defect fixed, payroll proration remains policy-gated; payroll settlement/cheque linkage and approved-FX API remain major gaps).
- Validation completion remains 0%; no tests have been executed.
- Current branch head before this progress checkpoint: `cb8828bee43e40a1cd7d0cb90df8613455bb0081`.

## Last successful action
- Read repository, branch, baseline commit, development tree and merged PR #62 metadata.
- Created and updated the recovery file.
- Implemented and committed the cash-flow CSV endpoint, route, UI link and regression test.
- Re-fetched the modified PHP and test ranges and confirmed corrected UTF-8/escaping literals in GitHub source.
- Implemented and committed absence records, UI/controller/service contract, immutable summary column, fail-closed payroll guard and regression tests.
- Rejected zero-minute attendance in all input layers and added a no-persistence regression test.
- Replaced raw encrypted employee-name outputs with Eloquent-decrypted values in time-entry and correction read models; added a regression assertion comparing decoded values to stored ciphertext.
- Updated payroll currency summary aggregation to include posted correction deltas; added end-to-end correction workflow coverage for grouped-vs-currency-total parity.
- Added current-instant, organization-timezone-aware ledger date filter to bank balances used by cashflow forecast; added future-dated journal regression.

## Last unsuccessful action
- Attempt to fetch this progress path before creation returned HTTP 404, confirming it did not yet exist.

## Exact next step
- Inspect current payroll/financial-account permissions and the shared journal reversal contract before deciding the smallest safe payroll settlement integration. In particular, determine how to link payroll liability lines to immutable payment records and open cheques without counting the same obligation twice in the 180-day forecast. Do not invent a payment model that cannot reconcile existing cheque clearing or tax/insurance liabilities. Continue remaining cheque, bank and UI source audits. Do not execute tests before feature freeze.
