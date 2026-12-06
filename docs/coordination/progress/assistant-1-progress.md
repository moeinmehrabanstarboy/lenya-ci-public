# Assistant 1 — Progress and Recovery Checkpoint

## Assignment
- Assistant: 1 — Payroll, insurance, tax, e-invoicing, cheques, due dates, bank reconciliation and liquidity
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Dedicated branch: `assistant-1-compliance-operations`
- Required baseline: `fc750dadbe363bed89bd9e4562587d311f4103ad`
- Actual branch start: `fc750dadbe363bed89bd9e4562587d311f4103ad`, based on `development@77be2108a658aa12c58c828d0fa9e76277bc105c`
- Last completed code checkpoint: `a17422167d3cc754b7daaf813889470e343542a6`
- Current branch head before this progress update: `e7574eceb16fc362e7ccfb47d1c8b0feb84b13c8`
- Status: Recovery complete. Source audit and gap remediation in progress. No tests have been executed on this branch; comprehensive tests remain deferred until feature freeze as instructed.

## Verified repository start state
- Dedicated branch existed and pointed to the requested baseline.
- Its parent was the development snapshot shown above.
- `main` was observed at `b76c84292493a9a5f5baa17396952be5247ae864`; this workstream has not changed it.
- Progress file was missing at assignment start and was created as the first checkpoint.
- Historical PR #62 (“Payroll, Tax Administration and Cheque Operations”) is already merged as `2a333f8071b78afa2e8608aa8a0cc46dcddee093`. This history is used only to avoid reimplementation; it is not proof of current completeness.
- Historical PR #62 described CI evidence on old SHA `54f4344c91bada0effe2cbd4473509d344bb2ca1` (MySQL 8.4 / SQLite, frontend and security checks). Those results are not current-branch validation.
- The current GitHub Actions run list queried for this branch returned no runs at that time. A fresh CI review is still required after implementation/PR creation.

## Capability inventory found in the inherited code
- Payroll: employee records, encrypted employee identifiers/name fields, contract create/revise/terminate and snapshots, periods/runs, components, legal rule sets, calculators, approvals, shared-ledger posting, payslips, corrections/reversals, time entries, branch reports and UI.
- Tax: tax invoice profiles, internal Maker/Checker events, immutable invoice snapshots, encrypted Outbox payloads, idempotency, append-only events, submission cancellation/history and UI.
- Cheques: checkbooks/sequencing, issue/register, holder history, status transitions, print layouts, settlement allocations and reversals, working calendar/overrides, aging and reminders.
- Banking/liquidity: bank CSV import, deduplication/fingerprints, allocations and reconciliation, opening balances from shared ledger, 180-day per-currency forecast and analytics UI.
- Major inherited components were present; this workstream is focused on verified gaps and hardening, not a second accounting ledger.

## Completed in this workstream
1. Added private, no-store UTF-8 CSV download for the existing 180-day cash-flow forecast, including per-currency totals, daily movements, bank opening/projected balances, source counts/examples and warnings. Added throttled route, analytics UI link and feature regression test. Reuses `FinancialDocumentService::analytics()` and existing authorization scope.
2. Added explicit payroll `absence` time-entry type through service, controller and RTL UI. Added immutable `absence_minutes` payslip summary column.
3. Added a common payroll calculation guard: approved leave, absence or overtime now blocks monthly/hourly/daily/weekly payroll until a versioned, approved policy exists. No unsupported deduction, premium or leave-pay value is guessed.
4. Fixed zero-minute attendance: the controller, service and UI now require at least one minute, avoiding a daily wage being calculated from a zero-minute attendance record. Added no-persistence regression coverage.
5. Fixed encrypted payroll employee-name read models: time-entry and correction pages now use scoped Eloquent reads for names so encrypted casts run; raw queries retain IDs/codes only. Added a test comparing authorized plaintext output with stored ciphertext.
6. Fixed payroll report totals: currency-level summaries now include posted correction impact deltas for gross, deduction, tax, employee/employer insurance and net, matching grouped rows. Added a realistic report test using the shared ledger and independent Maker/Checker correction workflow.
7. Added MySQL and SQLite database triggers enforcing statutory payroll rule lifecycle: inserts must be drafts; activation requires reviewer and official-source evidence; active versions cannot be updated/deleted. Added raw Query Builder regression tests.
8. Fixed current bank opening balance: shared financial analytics now excludes ledger entries with `occurred_at` after the current instant, using organization timezone converted to UTC. Added past-vs-future bank movement regression.
9. Encrypted tax profile taxpayer identifier, terminal ID, economic code and credential reference at rest. Added reversible migration widening fields to TEXT and encrypting existing data; added encrypted Eloquent casts and hidden model serialization. Raw Query Builder controller paths encrypt on write, decrypt on authorized display/snapshot and mask workspace-wide identifiers for branch-scoped users. Invalid ciphertext fails closed.
10. Fixed invoice snapshot integration after identifier encryption: `CreateSalesTaxInvoiceSnapshot` now decrypts required seller identifiers before building the snapshot, rejects corrupt ciphertext, and leaves the provider unconfigured. Outbox stores the resulting payload encrypted with SHA-256 integrity hash. Added regression assertions on decrypted payload content/hash and no external submission claim.

## In progress
- Payroll registration UI gap completed: optional national ID, mobile phone, work email and birth date now flow through existing encrypted backend fields with field-level errors.
- Architecture confirmed: the existing `financial_payables` / `financial_payable_payments` subsystem already posts to shared account 2000, supports partial/multiple payment and connects to outgoing cheque settlement/reversal. The 180-day forecast already includes open/partially-paid payables and subtracts outstanding cheque coverage, so linking each payroll slip to an existing payable avoids a parallel payment ledger and double counting.
- Planned implementation slice: add nullable payroll-slip source link to shared `financial_payables`, create one payable per locked payslip using the exact current net amount, use the same posted payroll liability journal as provenance (not a second accrual), enforce that payroll net payable maps to shared chart account `2000`, show payroll documents in the existing payable UI, and synchronize unpaid payables after posted corrections. Corrections must stop when the payable has already been paid or has an outstanding issued cheque; a reversal/settlement must happen first.
- Planned files: additive migration for payroll slip link and append-only payable event history; `app/Services/Payroll/CreatePayrollDisbursements.php`; `app/Services/Payroll/LockPayrollPeriod.php`; `app/Services/Payroll/PostPayrollRunToLedger.php`; `app/Services/Payroll/PayrollRunCorrectionService.php`; `app/Services/Financial/FinancialDocumentService.php`; `resources/js/pages/workspaces/financial-payables/index.tsx`; payroll/financial feature regression files.
- Completed the payroll employee form gap: optional national ID, mobile phone, work email and birth date are now controlled form fields with HTML validation/autocomplete, RTL labels, and field-level errors. They use the existing `CreatePayrollEmployee` keys and `PayrollEmployee` encrypted casts; no new PII logging or plaintext client-side persistence was added.
- Assess safe payroll disbursement and cheque linkage. No payroll payment/disbursement model, migration, service or UI exists. `PostPayrollRunToLedger` posts payroll expense plus net/tax/insurance liabilities only. Without a distinct immutable payment allocation linked to the liability and cheque lifecycle, cash forecasts could count unpaid salary twice or continue counting already paid salary. Do not add a parallel ledger or a simplistic “paid” flag.
- Verify cash-flow source de-duplication, opening-balance currency boundaries, linked cheque coverage and forecast warnings.
- Review CSV formula injection, UI access scoping, pagination, route throttles and responsive/RTL states.
- Confirm all direct reads/writes of encrypted tax-profile fields have been migrated; the sales invoice snapshot reader was one such path and is now fixed.

## Remaining
- Verify employee/contract/department/cost-center and branch-scoped privacy end-to-end.
- Verify monthly, weekly, daily and hourly calculations. Partial-period contracts currently fail closed because only contracts spanning the full period are eligible; no approved proration/day-count policy is available.
- Obtain owner-approved leave/absence/overtime/proration policies and authoritative dated insurance/tax source documents. Do not activate invented or historical rates.
- Verify payroll correction/reversal behavior, ledger posting, branch reports and cost-center reports.
- Complete payroll disbursement integration with existing payables/cheques/shared ledger: create per-slip obligations on period lock, keep the same payable account/journal linkage, support partial/multiple payments and cheque settlement, and safely update unpaid obligations after corrections with append-only history.
- Define a shared approved-FX-rate contract with source, effective date, reviewer and audit trail. Current `FinancialDocumentService::fxRate()` accepts a caller-supplied positive rate without an approval registry. This is shared infrastructure used beyond this workstream; do not silently change other modules or continue to present caller rates as approved.
- Obtain official current tax administration API/technical contract, schemas, signing/certificate requirements and authorized Sandbox. Until then Provider remains `unconfigured`; no real sending/acceptance/status lookup can be claimed.
- Finish cheque/checkbook and bank reconciliation audit, including CSV imports/exports, weighted maturity, settlement/reversal and reminder calendar.
- Finish UI/TypeScript contract review and security/privacy review; personnel identity fields are now wired but need final frontend build validation.
- Feature freeze, run complete SQLite and MySQL 8.4 test suites, migrations rollback/reapply, static analysis, TypeScript, production build and dependency security checks. Fix and rerun failures.
- Create or update a Draft PR to `development`. Do not merge it.

## Changed files
- `docs/coordination/progress/assistant-1-progress.md` — durable state/checkpoints.
- `app/Http/Controllers/Workspaces/AdvancedFinancialController.php` — cash-flow CSV response.
- `routes/advanced-finance.php` — throttled cash-flow CSV route.
- `resources/js/pages/workspaces/financial-analytics/index.tsx` — CSV download link.
- `app/Services/Financial/FinancialDocumentService.php` — current-instant filter for bank opening balance.
- `tests/Feature/Financial/FinancialReportTest.php` — cash-flow CSV and future-dated balance tests.
- `app/Services/Payroll/PayrollTimeEntryService.php` — absence and positive-minute validation; encrypted name read model.
- `app/Http/Controllers/Workspaces/WorkspacePayrollTimeEntryController.php` — absence and positive-minute validation.
- `app/Services/Payroll/CalculatePayrollRun.php` — absence summary and fail-closed time policy guard.
- `resources/js/pages/workspaces/payroll/time-entries/index.tsx` — absence UI/guard communication and minimum minutes.
- `database/migrations/2026_12_06_100000_add_absence_minutes_to_payroll_slip_time_summaries.php` — additive summary field.
- `tests/Feature/Payroll/PayrollTimeEntryTest.php` — absence, zero-minute and encrypted-name regressions.
- `tests/Feature/Payroll/CalculatePayrollRunTest.php` — monthly leave/absence/overtime fail-closed regression.
- `app/Http/Controllers/Workspaces/WorkspacePayrollCorrectionController.php` — encrypted employee-name read model.
- `app/Http/Controllers/Workspaces/WorkspacePayrollReportController.php` — correction-aware currency totals.
- `tests/Feature/Payroll/WorkspacePayrollAccessTest.php` — Maker/Checker correction/report parity regression.
- `database/migrations/2026_12_06_110000_enforce_payroll_rule_set_immutability.php` — MySQL/SQLite database triggers.
- `tests/Feature/Payroll/PayrollRuleSetLifecycleTest.php` — DB-level immutable rule lifecycle regressions.
- `app/Models/TaxInvoiceProfile.php` — encrypted casts and hidden sensitive fields.
- `app/Http/Controllers/Workspaces/WorkspaceTaxInvoiceController.php` — explicit encrypt/decrypt, masking and fail-closed invalid ciphertext.
- `database/migrations/2026_12_06_120000_encrypt_tax_invoice_profile_identifiers.php` — reversible at-rest encryption migration.
- `app/Services/Tax/CreateSalesTaxInvoiceSnapshot.php` — decrypts encrypted seller identifiers before snapshot creation.
- `tests/Feature/Tax/SalesTaxInvoiceSnapshotTest.php` — at-rest encryption and encrypted-Outbox snapshot integration assertions.

## Partially changed files
- None known. All listed code changes are committed. Regression tests are added but have not been executed.

## Technical decisions
- Shared accounting only through existing shared ledger services. No parallel ledger.
- Statutory rates, tax/insurance exemptions, leave, absence, overtime and proration require authoritative dated sources and owner-approved policy; otherwise calculation remains blocked/unconfigured.
- Preserve historical payroll, invoice and cheque events. Correct with reversal/replacement records, never overwrite posted history.
- Forecast currencies separately; never convert without an approved exchange-rate source/rule.
- Provider submission stays disabled until official current contract, schemas, certificates/credentials and authorized Sandbox are verified.
- Database-level triggers supplement Eloquent lifecycle hooks for statutory rule sets.
- No changes to `main`, `development` or other workstream branches. Shared FX service changes require prior API contract coordination.

## External dependencies / blockers
- Owner approval and official current-source references for statutory rules and policies.
- Official current tax administration API technical contract, signing/certificate requirements and authorized Sandbox/credentials.
- Approved shared foreign-exchange-rate registry/contract.
- Agreed payroll disbursement and cheque-linkage contract so salary outflows are not double-counted.
- Owner's local WAMP/browser acceptance is not available from GitHub API and remains an external final gate.

## Tests and validation
- Local test execution: not available in this GitHub-API-only session; no repository checkout/runtime has been provided.
- Current-branch test suites: **not run** (the task order requires feature completion before comprehensive testing).
- CI: no current workflow run has yet been confirmed for this branch; inspect after feature freeze/PR creation.
- Historical PR #62 CI evidence is not current-SHA validation.
- Last validation SHA: none.
- Validation completion: **0%** (tests and CI intentionally held until Feature Freeze).
- Development completion estimate: **53%** (payroll form gap and previous security, reporting and forecast fixes complete; integrated payroll payment, approved FX, legal/provider gates and final validation remain).
- Current branch head before this payroll settlement checkpoint: `dcde972f52267a36cac96584f2bea476e6e4db33`.

## Last successful action
- Verified the snapshot reader was still selecting encrypted profile fields through Query Builder, which would have copied ciphertext into the invoice payload.
- Updated the snapshot service to decrypt required identifiers and reject invalid ciphertext.
- Extended the sales invoice feature regression to restore the correctly linked sales ledger entry, create an encrypted approved-for-sandbox profile, build the snapshot and verify identifier plaintext, payload hash and unconfigured-provider state.
- Re-fetched modified service and test ranges from GitHub to verify the changes are present.

## Last unsuccessful action
- Initial attempt to insert the snapshot helper by matching the closing class brace failed because the source ends with a trailing newline. No repository write occurred from that failed attempt; the insertion was retried using the final class-brace position and committed successfully.

## Exact next step
- Implement the migration for nullable legacy supplier/order/receipt references plus `financial_payables.payroll_slip_id` and append-only payroll payable adjustment events. Then implement the period-lock service that creates/validates one idempotent payable per payslip from corrected net snapshots. Keep current CI/test execution deferred until all development is feature-frozen.
