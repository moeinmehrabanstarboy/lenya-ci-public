# Assistant 1 — Progress and Recovery Checkpoint

## Assignment
- Assistant: 1 — Payroll, insurance, tax, e-invoicing, cheques, due dates, bank reconciliation and liquidity
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Dedicated branch: `assistant-1-compliance-operations`
- Baseline commit: `fc750dadbe363bed89bd9e4562587d311f4103ad`
- Baseline parent / development snapshot: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- Last completed checkpoint commit: `326b9d70832a16e878928b95ed7dc0de919a2bf6` (progress checkpoint after zero-minute attendance hardening)
- Status: Recovery completed; cash-flow forecast CSV and absence/fail-closed payroll slice implemented. Regression tests added but intentionally not executed before feature freeze.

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
- Privacy defect confirmed: `PayrollEmployee` encrypts `full_name` with an Eloquent cast, but raw Query Builder joins in `PayrollTimeEntryService::pageData()` and `WorkspacePayrollCorrectionController` selected that column directly, bypassing decryption. This risks sending ciphertext to the authorized UI.
- Next slice: keep tenant/workspace/branch filters in the raw scoped queries, fetch only referenced employee IDs through `PayrollEmployee` Eloquent (so casts decrypt), and map names into time-entry/correction DTOs. Add regression assertions for plaintext names and ensure no ciphertext leaks into Inertia props.
- Corrected the zero-minute attendance issue: controller validation, service validation and UI now require at least one minute for all time-entry types; the separate `absence` type records missed time.
- Added regression coverage to reject zero-minute attendance and assert no entry is persisted.
- Source audit found another gap: no explicit absence entry type exists in the time-entry API/UI/schema enum contract, and monthly payroll silently ignores approved leave/overtime inputs while non-monthly calculations fail closed. No approved legal/contract policy was found in the repository to value these entries.
- Added `absence` to the time-entry service, controller validation and RTL UI. Absence is recorded with minutes and optional note; no paid/unpaid classification or deduction is guessed.
- Added `absence_minutes` to immutable payroll slip time summaries through an additive migration.
- Added a common calculator guard across monthly/hourly/daily/weekly runs; any approved leave, absence or overtime blocks payroll until a versioned approved valuation policy exists.
- Added regression coverage for absence record/approval and for monthly runs failing closed for each of leave, absence and overtime.
- Rejected zero-minute attendance in controller/service/UI and added a regression test proving no row is persisted.
- No tests executed yet; testing remains deferred to feature freeze as instructed.

## Remaining
- Verify all requested payroll features and policy gates; absence recording and common fail-closed payroll behavior are implemented but pending test execution.
- Verify official insurance/tax sources and legally versioned rule-set architecture; do not activate unapproved rates.
- Verify official electronic tax invoice provider contract and authorized sandbox; leave provider unconfigured without them.
- Verify complete cheque/checkbook lifecycle, printing, CSV exports and due-date calendar.
- Verify 180-day liquidity forecast, opening bank balances, currencies and no double counting.
- Review security/privacy, tenant/workspace/branch authorization, audit and data retention.
- Complete UI accessibility/RTL/responsive review and wiring.
- Feature freeze, run comprehensive SQLite and MySQL 8.4 test suites, migration rollback/reapply, static/frontend/security/build checks; fix and rerun failures.
- Create/update a Draft PR to `development`; do not merge it.

## Changed files
- `docs/coordination/progress/assistant-1-progress.md` — durable recovery state and implementation checkpoints.
- `app/Http/Controllers/Workspaces/AdvancedFinancialController.php` — secure forecast CSV response.
- `routes/advanced-finance.php` — throttled export route.
- `resources/js/pages/workspaces/financial-analytics/index.tsx` — forecast CSV download link.
- `tests/Feature/Financial/FinancialReportTest.php` — CSV response regression test.
- `app/Services/Payroll/PayrollTimeEntryService.php` — explicit absence record.
- `app/Http/Controllers/Workspaces/WorkspacePayrollTimeEntryController.php` — accepts absence type.
- `app/Services/Payroll/CalculatePayrollRun.php` — absence summary and common fail-closed guard.
- `resources/js/pages/workspaces/payroll/time-entries/index.tsx` — absence UI and policy warning.
- `tests/Feature/Payroll/PayrollTimeEntryTest.php` — absence and zero-minute attendance regressions.
- Planned privacy fix: `app/Services/Payroll/PayrollTimeEntryService.php`, `app/Http/Controllers/Workspaces/WorkspacePayrollCorrectionController.php`, and the corresponding feature tests.
- `tests/Feature/Payroll/CalculatePayrollRunTest.php` — monthly leave/absence/overtime fail-closed regression.
- `database/migrations/2026_12_06_100000_add_absence_minutes_to_payroll_slip_time_summaries.php` — additive summary column.

## Partially changed files
- No partial working-tree files; both feature slices are committed. Regression tests have not been executed.

## Technical decisions
- Shared accounting must use the existing shared ledger posting service. Do not create a parallel ledger.
- Statutory rates, tax/insurance exemptions, leave, absence, overtime and proration require authoritative dated sources and explicit owner approval; otherwise fail closed / remain unconfigured.
- A web search did not surface a usable current primary-source publication for Iranian statutory rates or the tax API; third-party/historical figures are not used.
- Preserve historical payroll, invoice and cheque events; corrections use reversal/replacement records, never overwrite posted history.
- Currency forecasts remain separated by currency unless an explicitly approved conversion rate is available.
- Provider submissions must be idempotent and recoverable; no live-delivery claim until contract, credentials/certificate and authorized sandbox are verified.
- No changes to `main`, `development`, other workstream branches, or unrelated shared files. The forecast CSV will extend only the existing financial analytics controller/route/UI contracts.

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
- Development completion estimate: 25% (three concrete gaps closed; inherited modules and legal/policy gates remain under source audit).
- Current branch head before privacy fix: `326b9d70832a16e878928b95ed7dc0de919a2bf6`.

## Last successful action
- Read repository, branch, baseline commit, development tree and merged PR #62 metadata.
- Created and updated the recovery file.
- Implemented and committed the cash-flow CSV endpoint, route, UI link and regression test.
- Re-fetched the modified PHP and test ranges and confirmed corrected UTF-8/escaping literals in GitHub source.
- Implemented and committed absence records, UI/controller/service contract, immutable summary column, fail-closed payroll guard and regression tests.
- Rejected zero-minute attendance in all input layers and added a no-persistence regression test.

## Last unsuccessful action
- Attempt to fetch this progress path before creation returned HTTP 404, confirming it did not yet exist.

## Exact next step
- Replace raw encrypted employee-name reads with tenant/workspace-scoped Eloquent model retrieval in time-entry and correction pages, add plaintext/ciphertext regression assertions, and commit the privacy fix. Continue to defer test execution until feature freeze.
