# Assistant 1 — Progress and Recovery Checkpoint

## Assignment
- Assistant: 1 — Payroll, insurance, tax, e-invoicing, cheques, due dates, bank reconciliation and liquidity
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Dedicated branch: `assistant-1-compliance-operations`
- Baseline commit: `fc750dadbe363bed89bd9e4562587d311f4103ad`
- Baseline parent / development snapshot: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- Last completed checkpoint commit: `cf8d5a56ebe0f6c59cbfd7c9a772d4fd61d8adea` (cash-flow CSV implementation checkpoint)
- Status: Recovery completed; initial cash-flow forecast CSV gap implemented. Source audit continues. No test suite has been run on this branch yet.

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
- Source audit found another gap: no explicit absence entry type exists in the time-entry API/UI/schema enum contract, and monthly payroll silently ignores approved leave/overtime inputs while non-monthly calculations fail closed. No approved legal/contract policy was found in the repository to value these entries.
- Before implementation: add an explicit absence time entry and immutable time-summary field, and move leave/absence/overtime fail-closed validation to a common guard across all pay frequencies. Keep raw entries recorded for audit, but do not infer deductions, premiums or paid status for absence.
- Planned files: `app/Services/Payroll/PayrollTimeEntryService.php`, `app/Http/Controllers/Workspaces/WorkspacePayrollTimeEntryController.php`, `app/Services/Payroll/CalculatePayrollRun.php`, `resources/js/pages/workspaces/payroll/time-entries/index.tsx`, `tests/Feature/Payroll/PayrollTimeEntryTest.php`, `database/migrations/2026_12_06_100000_add_absence_minutes_to_payroll_slip_time_summaries.php`.

## Remaining
- Verify all requested payroll features and policy gates, including the absence-recording/fail-closed slice now planned.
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
- Payroll/absence files are planned but not yet changed.

## Partially changed files
- None; forecast CSV slice is implemented, test added but not executed.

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
- Development completion estimate: 15% (recovery plus one discrete export gap completed; the broad mission remains under audit).

## Last successful action
- Read repository, branch, baseline commit, development tree and merged PR #62 metadata.
- Created and updated the recovery file.
- Implemented and committed the cash-flow CSV endpoint, route, UI link and regression test.
- Re-fetched the modified PHP and test ranges and confirmed corrected UTF-8/escaping literals in GitHub source.

## Last unsuccessful action
- Attempt to fetch this progress path before creation returned HTTP 404, confirming it did not yet exist.

## Exact next step
- Implement the absence entry type and common fail-closed payroll calculation guard (monthly, hourly, daily and weekly), add the absence summary migration and regression coverage, then checkpoint. Do not execute tests yet.
