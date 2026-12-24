# Assistant 1 — Progress and Recovery Checkpoint

**Checkpoint date:** 2026-12-07 (UTC)  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `assistant-1-compliance-operations`  
**Target branch:** `development` (Draft PR only; do not merge)  
**Baseline:** `development@d9c1f05c54cc0e32863f85e79b450eac05482c2a`  
**Latest code head:** `c0de7ffdd0ced494bedc03811764f6d49beacf11`  
**Latest comparison:** 256 commits ahead and 2 commits behind `development`, with 83 changed files. The two development-only commits add `AGENTS.md` and `docs/coordination/branch-governance.md`; they remain unreconciled pending branch-governance review.  
**Main:** untouched at `b76c84292493a9a5f5baa17396952be5247ae864`.

## Current status

- **Overall workstream estimate: 87%.** This is an implementation/readiness estimate, not a test pass rate. Official statutory-document verification, tax-provider onboarding, and owner-controlled acceptance remain external gates.
- **Latest code validation:** quality/frontend workflow, dependency security audit, and payment-gateway workflow passed on exact code head `c0de7ffdd0ced494bedc03811764f6d49beacf11`.
- **MySQL 8.4 validation:** migration to the current schema passed; the full Laravel suite is still running. The migration rollback/reapply step has not yet run. Do not mark the MySQL matrix green until the workflow completes.
- **SQLite/quality:** targeted purchase-receipt and operations regressions, SQLite migration rollback/reapply, static checks, OpenAPI lint, frontend contract tests, and frontend build passed.
- **Previous-head MySQL result:** the earlier head `40e1629d60273dd0bb92b7dbb93b8ba463048ba8` had 683 passed, 1 skipped and 13 failed. All identified failures were triaged and addressed in commits leading to current code head `c0de7ff`; current MySQL confirmation is pending.
- **PR:** Draft #70, `assistant-1-compliance-operations → development`. It remains open and unmerged.
- **No changes** have been made to `main`, `development`, or another assistant's work branch.
- **Latest code-fix commits:** `e71fa5e`, `4a60d87`, `603bc21`, `611dbfb`, `5ff81c8`, `8c45375`, `70cb68a`, `649a73f`, `ae520dd`, `0b643c8`, `c0de7ff`.
- **Local acceptance:** no local WAMP/browser verification or production backup/restore rehearsal is claimed.
- **Legal/provider gates:** unsupported 1405 rates remain inactive; the official tax-provider contract, signing/certificate requirements and authorized sandbox remain unverified, so provider transmission remains disabled.


## Assignment

Payroll, social insurance, tax administration/e-invoicing, cheque and due-date operations, bank reconciliation, liquidity, sensitive-data protection, operational recovery, and the relevant UI/access-control scope.

## Current status

- **Overall workstream estimate: 87%.** This is an implementation/readiness estimate, not a test pass rate; official statutory document verification and provider onboarding are still external gates.
- **Test/CI validation: 0%.** No local test suite, static analysis, frontend build or CI workflow has been run on this branch. The owner explicitly requested that test execution remain deferred until feature freeze.
- **Current branch CI:** no Actions run was returned for this branch during the latest inspection.
- **PR:** none opened yet. Open a Draft PR to `development` only after implementation freeze and the final validation stage.
- **No changes** have been made to `main`, `development`, or another assistant's work branch.
- **Latest checked main SHA:** `b76c84292493a9a5f5baa17396952be5247ae864`; this workstream has not written to main.
- **Latest branch SHA:** `49147b1be2e41b16036a930b53549027f1ff0ef4`.
- **GitHub Actions:** no workflow runs returned for this branch. **PR:** none exists for this branch.

## Completed implementation in this workstream

1. **Liquidity and bank reporting**
   - Added a private, no-store UTF-8 CSV export for the 180-day cash-flow forecast, including per-currency totals, daily movements, bank opening/projected balances, source counts/examples and warnings.
   - Corrected bank opening balances to exclude ledger entries later than the current instant, converting organization-local time to UTC.
   - Added regression coverage for forecast export and future-dated entries; execution is deferred.

2. **Payroll attendance and privacy**
   - Added explicit absence time-entry handling and immutable absence-minute summaries.
   - Added a fail-closed guard: approved leave, absence or overtime cannot silently affect payroll without an approved versioned policy.
   - Rejects zero-minute attendance so a daily wage cannot be generated from an attendance record with no time.
   - Fixed encrypted employee-name read models to decrypt only through scoped Eloquent reads; raw Query Builder paths retain IDs/codes.
   - Wired optional national ID, mobile, work email and birth-date fields into the employee form, using existing encrypted backend fields and field-level errors.

3. **Payroll calculation, reporting and rule integrity**
   - Payroll report currency totals now include posted correction effects for gross, deduction, tax, employee/employer insurance and net.
   - Added database-level MySQL and SQLite triggers requiring statutory rule sets to start as drafts and preventing changes/deletion after activation. Activation requires reviewer and source evidence.
   - No unsupported statutory rate, exemption, leave value, overtime premium or partial-period proration is invented; calculations remain blocked where policy evidence is absent.

4. **Tax profile and invoice snapshot protection**
   - Encrypted taxpayer identifier, terminal ID, economic code and credential reference at rest; sensitive model fields are hidden from serialization.
   - Updated Query Builder controller paths to encrypt on write, decrypt only for authorized display/snapshot, mask workspace-wide identifiers for branch-scoped users, and fail closed on invalid ciphertext.
   - Invoice snapshot generation now decrypts required seller identifiers before building the payload. The resulting Outbox payload remains encrypted and integrity-hashed.
   - **Provider remains unconfigured.** No real invoice transmission, acceptance or status polling is claimed.

5. **Payroll liability and disbursement integration**
   - Added a nullable source link from shared `financial_payables` to an individual payroll slip and a tenant/workspace-scoped append-only `payroll_payable_events` history.
   - On period lock, creates one idempotent payable per payslip using the exact effective net amount and the existing posted payroll liability journal (control account 2000). No second accrual journal or parallel ledger is created.
   - Posted Maker/Checker corrections update only an unpaid salary payable, replace the effective journal link and append a correction event.
   - Corrections are blocked where a payment remains unreversed / paid amount is non-zero, or an outgoing cheque is still registered or issued. The correction transaction rolls back its provisional reversal if a guard rejects it.
   - Added coverage for payable creation, correction synchronization and the paid-payable guard; test execution remains deferred.

6. **Queue and scheduler safety**
   - Increased default `retry_after` from 90 to 3900 seconds for database, Beanstalkd and Redis queues. This exceeds the 3600-second timeout declared by import/export jobs, with a 300-second margin.
   - Added `DB_QUEUE_RETRY_AFTER=3900` to `.env.example` and documented the corresponding Beanstalkd/Redis overrides.
   - Added a regression test asserting queue reservation expiry exceeds the longest declared import/export job timeout.
   - Reviewed scheduler declarations and the recovery commands for exports, imports, SMS, webhooks, cheque reminders and financial due reminders. The recovery paths use bounded batches and transactional row locks.

7. **Operations runbooks**
   - Added `docs/operations/queue-scheduler-runbook.md` for worker supervision, after-commit dispatch, retry/recovery, failed jobs, scheduler execution and WAMP/production operations.
   - Added `docs/operations/backup-restore-runbook.md` for MySQL 8.4 backup and an isolated restore rehearsal, including checksum verification, preservation of the original `APP_KEY`, coordinated file/database recovery and safety boundaries.
   - These are procedures, not evidence that the owner's WAMP backup, production supervisor, scheduled task or restore rehearsal has been executed.

## Existing capabilities reviewed (not newly claimed as this checkpoint's implementation)

The inherited code already includes payroll employees/contracts/periods/runs/payslips, approval and shared-ledger posting; tax invoice profiles, immutable snapshots and Outbox state; cheque books, status/event and holder history, settlement and reversal; bank CSV import/deduplication/matching; and per-currency liquidity forecasting. The work above hardens or extends those flows rather than replacing them with parallel systems.

## Completed checkpoint — reversed payment history visibility

- Audited payroll payable payment, cheque settlement/reversal and cash-flow coverage paths.
- Cheque settlement uses the shared `payPayable`/`receiveReceivable` services; reversal creates a reversal journal, stamps the original payment with `reversed_at` and `reversal_journal_entry_id`, and restores the payable/receivable paid balance within one transaction.
- The 180-day forecast subtracts linked outstanding cheque coverage from the document's uncovered balance, then forecasts the cheque separately by its own due date; coverage is grouped by document, branch and currency and warns on over-coverage or branch/currency mismatch.
- Updated `FinancialDocumentService::payablePageData()` to return payment reversal timestamp and reversal journal ID.
- Updated the shared financial payables UI to visibly label reversed payments and display the reversal time and reversal journal reference.
- Commits: `43c3ea7501a153b6a5614c22b51713b7002c867e` and `ba8f13e1fba1f4c86918b164b854b9b64ab7e3bc`.
- Tests remain deferred; this change has not been executed in a test/runtime environment.
- Current branch head before this checkpoint update: `ba8f13e1fba1f4c86918b164b854b9b64ab7e3bc`.

## Completed checkpoint — immutable payroll calculation audit trail and contract data

- Added `payroll_slip_calculation_snapshots` with tenant/workspace composite foreign keys, one snapshot per payslip, version, encrypted payload, SHA-256 hash, run/employee/contract/branch/period scope and MySQL/SQLite triggers that reject update and delete.
- `CalculatePayrollRun` now writes the snapshot in the same transaction as the payslip. The encrypted content records period and contract terms, currency precision/rounding, source/effective dates and reviewer metadata for tax/insurance rule sets, exact rule JSON, submitted and resolved inputs (including YTD taxable income and tax paid), approved time-entry details/hash, and calculation outputs.
- Added authorized snapshot download from the payslip: requires `payroll.compensation.view` on the payslip branch, validates ciphertext/hash/schema and tenant/workspace/slip/run/employee/contract/period scope, and streams JSON with `private, no-store` and `nosniff`. The Inertia page exposes only snapshot version/hash/time, never plaintext snapshot content.
- Added test coverage for encrypted YTD inputs, snapshot/hash integrity, database update/delete rejection, replay idempotency, and branch-scoped download access. Not executed yet.
- Tightened outgoing cheque-book numbering: outgoing numbers must contain digits only and exactly match the locked next number. Added regression coverage asserting invalid alphanumeric input does not create a cheque or advance the book.
- Completed the payroll contract UI's department, weekly-hours and cost-center inputs. Contract overview now shows department/cost center; weekly hours are returned only to viewers with compensation permission.
- Added branch-safe cost-center changes to future-effective contract revisions. Workspace-wide centers are allowed; branch-specific centers must match the source contract branch. Added regression coverage for previous/replacement snapshots and rejected cross-branch changes.
- The existing `payroll_contract_revisions` migration already has append-only update/delete triggers on SQLite and MySQL; that invariant is retained.
- Commits in this checkpoint include: `b434d2de612808fc78843bb78ac2f3dbe8f92676`, `be043399038fceb52ecbe89bedcb394dd7a4b081`, `41164b9e596deb0d78dbef98f59c73287ca85bbc`, `bd59bd621d84c4c303639acd978bb0d9616edbb8`, `6d1a8db74bab2b43027397773720bc5c7b7da230`, `a76c6ae95f2fe08d30d719a6729f42a0f47ad6b5`, `dfb7d5c6dd672675b29b04871201d129a070fbf4`, `35295893b828bf83aed411a84849d14daab70159`, `d5323e9a5c36013bf6d6cb865f36be701b1f9d7f`, `eb1126fd8c7865e300df5580eb8c8ed4c1eda5dd`, `5f325bc6328c710eb32f985769147f135f8559e3`, `936d251438910853d8373a675016172462aae3cc`, `cb69735d65c1fdc8feacaa4e6cce6248a5a22a1b`, `446e87aa19e51781260c0de5d09a715638fd61bf`, `8173a69967f966ba6d30adc40036859a4bacd414`, `251b28fee3f42c60601072452b8275f580645a44`, `942aafddf74980ebfc4051d7202d90d4e52873d4`, `2d1a2cb7138d8c07ff3d9318648f69637000a18e`, `5e3b57520913b0ab2894997c459ddc73a5a38fe4`, `c8b6f3adc089cb96e7c32bbad419a839cbbcd3ee`, `51acb431cbcc8b648129018ae4f2130f61e948e9`, `24d96d4cec7b934d0f3babc30a6d75183dc04eb3`, and `fedd488b7f6d6d6a680485a83e83c8bc11461fa8`.
- All new test code remains unexecuted by design; no pass claim is made.

## Completed checkpoint — cheque reversal and bank reconciliation regression coverage

- Extended the incoming cheque lifecycle regression to cover one full accounting reversal, restoration of the receivable balance, duplicate-reversal rejection, and a later re-settlement with a new settlement sequence and idempotency key.
- Added a multi-document cheque regression: one cheque allocates to two receivables, and reversal must reverse both linked payments and restore both documents within the same transaction. The allocation and reversal histories remain append-only.
- Added bank statement import regression for duplicate rows within one CSV and the same CSV imported again. The fingerprint includes account, local date, signed exact amount, currency, description and reference; the database unique key is tenant/workspace scoped.
- Added a bank reconciliation regression for a single imported bank line allocated to two independent Ledger entries. It checks rejection of an incorrect total without partial writes, exact allocation amounts on success, and prevention of a second allocation after matching.
- Added regression coverage for outgoing cheque-book numbers containing digits only and exactly the next number. The invalid input must not advance the cheque book.
- These tests are code additions only. They remain unexecuted until the final validation stage; no passing result is claimed.

## Current legal-source verification

- The Social Security Organization's official page [دستمزد مبنای کسر حق‌بیمه سال ۱۴۰۵](https://tamin.ir/news/item/197716) is dated 1405/02/08 and was updated 1405/02/10. It lists the circular PDF and separate PDFs for fixed daily wages and occupation guidance. The primary page is verified, but the linked circular PDF was not retrievable during this review; statutory insurance values must remain inactive until the actual circular and its tables are reviewed and approved.
- A July 1405 repost describing Tax Administration invoice specification version 7.9 was found outside the official Tax Administration domain. It is not sufficient evidence for provider implementation. The provider adapter remains unconfigured, and no outbound transmission, acceptance or polling is claimed.
- Income-tax salary exemptions/brackets for 1405 still require the primary official budget/tax circulars, full applicability rules, and owner-approved interpretation. No rates are copied from secondary summaries into active rule sets.

## Completed checkpoint — scheduled due reminders and exact cash-flow coverage

- Extended the incoming cheque regression to cover settlement reversal, document balance restoration, duplicate reversal rejection and later re-settlement with a new settlement sequence. Added a multi-document cheque allocation/reversal regression that asserts every payment and receivable is reversed in one transaction.
- Added bank statement duplicate-import coverage (duplicate rows in one upload and repeated upload), exact multi-ledger allocation coverage, amount-mismatch rollback checks and prevention of matching a bank transaction twice.
- Added mid-period monthly/weekly new-hire and contract-start/end guards. Monthly/weekly full-period salary is blocked when the hire date falls after the start of the pay period until an approved proration policy exists. Time entries before the hire date are rejected both by the write service and the calculation read path.
- Unpaid leave can no longer be submitted with a paid flag; the UI forces is_paid=false and disables the checkbox for the unpaid leave type.
- Cheque reminder delivery now has a 40-minute scheduler lock for its 30-minute schedule, and test coverage for repeat command execution. The test verifies owner and assigned branch manager receive the inbox item while an unassigned workspace manager does not.
- Financial due reminders run every 15 minutes with a 14-minute overlap lock. The command gates each Workspace on its own local 08:xx hour, so half-hour timezones are covered. Added an Asia/Tehran integration test at local 08:15; it queues a consent-checked SMS and enabled-endpoint Webhook once per receivable, runs twice, and asserts idempotency. Jobs are faked; no real providers are called.
- Hardened 180-day cash-flow cheque coverage to aggregate each amount with the exact Decimal helper in PHP rather than database SUM(DECIMAL), which may become floating-point on SQLite. Added warning and count for legacy/unlinked cheques; such a cheque remains independently visible in forecast and is explicitly flagged for reconciliation.
- Added regression coverage for two fractional linked cheques (0.1000 and 0.2000) so the forecast residual plus separate cheque movements equals the original open receivable exactly. Added a regression for the unlinked-cheque warning.
- Cash-flow cheque coverage now uses row-wise `Decimal::add` rather than database `SUM(DECIMAL)`, avoiding SQLite floating-point aggregation. Unlinked-cheque count is calculated over all open cheques within the horizon, not only the included row cap; each included unlinked cheque stays in forecast and has a visible issue.
- Cash-flow forecast reports negative opening balances and the first date where projected bank balance becomes negative, with currency/date-specific warnings. Regression coverage includes an opening USD balance of 5 and an outstanding cheque of 10, plus a branch-scoped test that excludes another branch's balance.
- Financial SMS daily quota now starts at the Workspace's local midnight converted to UTC. Regression coverage crosses Asia/Tehran's midnight and asserts a new local day receives a fresh quota.
- Added tax-profile regression coverage: branch members can only create/submit their assigned branch profile; workspace-wide profiles are visible only with masked identifiers; internal Sandbox review requires a separate Owner/Admin reviewer and records the event. This is only internal approval, not approval by the Tax Administration.
- Added a scheduler regression asserting the due-reminder command is scheduled every 15 minutes with a 14-minute lock.
- Tests and UI changes are code additions only. All tests remain unexecuted pending feature freeze; no pass/build/CI result is claimed.
- These tests and code changes are committed but **not executed**. No green test/build/CI claim is made.
- Checkpoint commits: ac28a9698252bd53befbbf118071777eaf12adf0, f2aedd6ded41da50c6c4360319ac36696fb5a760, c592a397a664c9abda8dc7cf5de419a391585452, e1eab924c7e7642882ee616899e9d48a1cba500a, e534ff1b3e2b36d15406367ba0ffc2448ea056e3, ecf2ba525c3d3a7ff963f06e30aab60fca8e9ed0, eeb4e415400bbbfc3a454dd57b5e221f4910aecb.

## Completed checkpoint — tax submission history UX and accessibility data

- The tax submission detail controller now joins the event actor to the user table and returns the actor's display name, not the raw user ID.
- The submission detail page now receives the Workspace timezone, displays event timestamps and cancellation/submission milestones in the Persian calendar using the organization's timezone, and uses explicit accessible `time` elements with `dateTime`.
- Tax event keys and source/provider values used by the internal Outbox are translated into clear Persian labels. Unknown values retain a visible fallback so new event types are not hidden.
- Added a feature regression for the Inertia contract: Workspace timezone, event key, actor name, timestamp, and the unconfigured provider status must be returned correctly. This is test code only and remains unexecuted.
- The event query explicitly qualifies every selected, ordered and filtered event column after joining users, avoiding ambiguous SQL column names.
- Branch access remains checked before event retrieval; branch members can only view a branch profile matching their assigned branch, and shared workspace profiles remain hidden from the submission detail route.

## Next active checkpoint

- Finish the remaining payroll, tax and financial UI contract review: responsive/RTL layouts, accessibility, keyboard focus, date/currency formatting, sensitive data visibility and branch-filter edge cases.
- Complete final cheque/bank reconciliation edge-case review (legacy records, over-coverage, reversed settlements and unlinked sources). The code-level review and regressions are authored, but they have not been executed.
- Verify official 1405 insurance tables, salary-tax exemption/brackets, the current official Tax Administration technical contract and approved FX-rate policy. Do not invent rates or enable provider transmission from secondary sources.
- Record owner-controlled operational evidence: WAMP runtime versions, queue worker and scheduler configuration, backup encryption/retention/RPO/RTO, and isolated MySQL 8.4 restore rehearsal.
- Reach feature freeze, then execute the final validation matrix below and fix failures before opening a Draft PR to development. Never merge to main.

## Remaining engineering work

- Finish the remaining end-to-end privacy and branch-scope review for employee/contract read models, payroll reports and correction flows, tax profiles, cheques and bank accounts.
- Review monthly/weekly/daily/hourly payroll calculation boundaries and partial-period behaviour. Do not enable proration until an approved day-count and effective-date policy exists.
- Complete cheque lifecycle and bank reconciliation audit, including import edge cases, allocations, partial settlement/reversals, reminder delivery, branch scoping and export surfaces. A basic audit confirms duplicate fingerprints, exact decimal matching, and existing append-only cheque settlement allocation/reversal records; edge-case coverage is still pending.
- Finish UI/TypeScript contract review for payroll and tax pages, responsive/RTL layouts, keyboard navigation, labels/focus behaviour and accessible validation messages.
- Confirm the approved shared FX-rate contract (source, effective date, reviewer and audit trail). The existing shared FX service accepts a caller-supplied positive rate; this must not be presented as an approved rate. Coordinate before changing shared finance APIs.
- Keep provider-specific tax transmission disabled until the current official technical contract, payload/schema version, signing/certificate requirements and authorized Sandbox are verified. The current public-web search did not surface a usable authoritative 2026 specification, so no adapter behaviour or successful delivery is asserted.
- Obtain owner-approved statutory sources and policies for tax/insurance calculations, exemptions, leave, absence, overtime and proration. Do not activate unverified or stale values.

## Operational and owner-controlled gates

- Run and record a backup/restore rehearsal against a newly created disposable MySQL database only. Do not test restore against production.
- Owner must approve backup encryption/location, retention periods, off-site replication, RPO/RTO and data-category deletion policy. No automated backup or retention scheduler has been added.
- Verify actual WAMP PHP/MySQL versions, worker/scheduler process configuration and file-storage backup locations.
- Obtain the official Tax Administration documents and authorized sandbox access; confirm statutory source documents and approved FX policy.

## Final validation stage (intentionally deferred)

After feature freeze, run and fix failures in this order:

1. Migration up/down/reapply checks on SQLite and MySQL 8.4, including payroll payable and append-only trigger behaviour.
2. Focused payroll, correction, cheque, bank reconciliation, tax snapshot, queue retry/recovery, tenant isolation, branch authorization and privacy tests.
3. Full SQLite and MySQL 8.4 feature/unit suites, including concurrency and lifecycle regressions.
4. PHP formatting (Pint), PHPStan, frontend formatting/lint, TypeScript, frontend contract tests and production build.
5. Dependency/security audit and GitHub Actions CI on the exact final commit.
6. Owner's WAMP/browser acceptance and the disposable-database restore rehearsal.
7. Open a Draft PR to `development`, review the diff and checks, and wait for owner approval. Do not merge to `main`; no development integration is performed by this workstream before that approval.

## Test files changed but not executed

- `tests/Feature/Financial/FinancialReportTest.php`
- `tests/Feature/Payroll/CalculatePayrollRunTest.php`
- `tests/Feature/Payroll/PayrollRuleSetLifecycleTest.php`
- `tests/Feature/Payroll/PayrollTimeEntryTest.php`
- `tests/Feature/Payroll/WorkspacePayrollAccessTest.php`
- `tests/Feature/Payroll/RevisePayrollContractTest.php`
- `tests/Feature/Financial/ChequeManagementTest.php`
- `tests/Feature/Financial/BankReconciliationTest.php`
- `tests/Feature/Financial/FinancialDueReminderCommandTest.php`
- `tests/Feature/Integrations/SmsConsentDeliveryTest.php`
- `tests/Feature/Queue/QueueAfterCommitDispatchTest.php`
- `tests/Feature/Tax/SalesTaxInvoiceSnapshotTest.php`

## Completed checkpoint — organization-local payroll dates and audit timestamps

- Removed browser-UTC date defaults from the payroll overview, time-entry/leave page, and contract-revision page. Each page now receives its date defaults from the server using the Workspace organization's configured timezone; contract revision expiry filtering uses that same local date.
- Payroll slip pages now receive the organization timezone and render correction-posted, calculation-snapshot and payslip-issued timestamps using that timezone. Database timestamps are serialized as ISO-8601 instants before display to avoid browser-local parsing ambiguity.
- Added deterministic regression coverage for an instant that is still 2026-12-06 in UTC but already 2026-12-07 in Asia/Tehran. The payroll overview, time-entry page, and contract-revision page must expose 2026-12-07; contract revisions must expose 2026-12-08 as tomorrow. Added a payslip Inertia contract assertion for the organization's timezone.
- This is implementation and test-code evidence only. Tests, static analysis, frontend build and Actions remain intentionally unexecuted until feature freeze; no pass claim is made.
- Commits:
  - `5c40ed9353159eab10b659e07b0b89dbfff1dc31` — payroll overview now supplies organization-local `today`.
  - `b79f36f3d84b6004d042940f900f0b84159b04bf` — payroll overview form consumes the server date.
  - `90fcb6613a8a89bf7c30b7b0fe00938052b57136` — regression test for payroll overview date.
  - `db2c86c3b8b717ced960d67d9da469e1798512d1` — payslip controller supplies timezone and ISO timestamps.
  - `f5c8086ccba3a66c0c47f177c37a9e63690d46c8` — payslip audit timestamps render in organization timezone.
  - `e1e49d550de198762155f256ca3e4e6f3f511eb8` — payslip timezone contract test.
  - `16f43c660176abe3ddb14abdf4d2255bd5fca8ac` — time-entry service supplies organization-local `today`.
  - `363fa1fb54585ec8a5f957d59e970b09e3986452` — time-entry page consumes server date.
  - `3ee30139db236d4c7908159095b2b06bb0cf6b8b` — contract-revision filters and defaults use organization-local dates.
  - `0d0941e96c87120b858baaf3a8c48a8d630848fe` — contract-revision page consumes server-provided `today` / `tomorrow`.
  - `ac3546e4dc26cb1069fd77b0be1e500e283c9029` — regression assertions for local dates across payroll subpages.
- All changes are confined to `assistant-1-compliance-operations`. No development/main/other assistant branch was modified; no PR has been opened because feature freeze and final validation are still pending.

## Follow-up checkpoint — timezone-consistent audit history

- Payroll corrections now receive the organization timezone; correction lifecycle timestamps and audit-event timestamps are serialized as ISO-8601 instants and rendered with an explicit organization timezone.
- Cheque working-calendar changes and last-updated timestamps now follow the same contract: ISO-8601 from the server, organization-timezone formatting in the page. The aging report exposes the organization timezone.
- Regression assertions now cover timezone props for the payroll correction page and cheque aging page. The earlier deterministic payroll date test covers the main payroll, time-entry and contract-revision pages.
- Tests and builds remain deferred by instruction. These are authored regression assertions, not executed results.
- New commits:
  - `f567605958bf0025957650998f67f6f7db7d4b55` — correction controller emits timezone-normalized audit timestamps.
  - `42c14e9a03a764470b27c520b0290f5bf1b11085` — correction UI formats audit dates in organization timezone.
  - `fbb7f45024bfec2a44b46ceda4e629cc50ab6040` — cheque working-calendar timestamps are normalized to ISO-8601 and aging page includes timezone.
  - `2e509f564a1ac37b9d1a2e3178fb4573c1d3eac0` — cheque calendar history formats times in organization timezone.
  - `b5f40a5964577d5608b1350e0b5464119c9e4cfb` — payroll correction page timezone contract assertion.
  - `41b50dfcb05ae2d22ad034d0369447e1d917d3c6` — cheque aging timezone contract assertion.
- Primary-source legal verification remains an external gate: publicly indexed secondary summaries were found for 1405 rates, but the official source documents were not retrievable in this review. No statutory tax/insurance rates or actual tax submission provider have been activated from secondary summaries.

## Security checkpoint — branch-isolated payroll corrections

- The payroll correction page had defense-in-depth gaps: selected-run slips were fetched by tenant/workspace/run only, and correction lines were joined to employees without verifying that the line referenced that employee's immutable historical slip.
- Both data paths now fail closed for branch-scoped users: payslips are restricted by `slips.branch_id`; correction lines join the original slip on tenant, workspace, slip ID and employee ID, then restrict by `original_slips.branch_id`. Workspace-wide owner/admin access remains unchanged because its branch scope is `null`.
- Added a regression test that deliberately simulates inconsistent legacy records by attaching a foreign-branch slip/line to a visible run/correction while the draft is still mutable. The page must return only the authorized branch's slip and correction lines, with filtered snapshot totals.
- Regression test code is committed but not executed. The complete feature test suite, static analysis, frontend build and Actions remain deferred to the final validation phase.
- Commits:
  - `2e5ff3cd05a5d159abec35563a4b49a252bff4e7` — branch filtering and employee-to-slip join integrity in correction page.
  - `73c51847082dee1f222da1a75814bc4363e849e3` — cross-branch correction data leakage regression test.
- No migration/schema changes were required; current composite tenant/workspace foreign keys already support the tested fixture.
- The active branch remains separate from `development`; no PR or merge has been created. Preserve the existing branch for review and recovery.

## Security checkpoint — branch-isolated ledger, accounts and budgets

- Added shared branch-scope authorization to the finance authorization support. Workspace owners/admins retain workspace-wide access; branch-scoped users are limited to active branch memberships. Empty branch scope fails closed.
- Financial account index now limits account names, branch options and balances to assigned branches. Balances are aggregated from ledger lines joined to their owning ledger entries and filtered by the entry branch; workspace-wide accounts are not exposed to branch users. Account create/update/status services now enforce both current and target account branch access.
- Financial reports now apply the same branch scope to all summary/category aggregates, reject explicitly selected unauthorized branches, and only return assigned branches in filters. The same service guard also protects export.
- Ledger read now scopes entries, account filters, branch filters, accounts, cost centers and branch selectors. It hides shared/foreign account names from line details and search, and branch-scoped users cannot select unassigned branch/account filters. Reversal is restricted to the original entry's branch.
- Ledger writes enforce branch access for the target branch and every financial account. Branch users cannot post to another branch or use workspace-wide accounts. Cost-center create/status operations are branch scoped; workspace-wide category create/status changes are reserved for workspace owners/admins.
- Budgets are limited to assigned branches in list, branch selectors, currency choices, create and status services. Workspace-wide and other-branch budgets are hidden and cannot be changed by branch members. Budget form date default now comes from the organization's timezone; users without a branch cannot submit unusable forms.
- Added regression coverage for account/balance/report isolation, ledger read/search/post/reversal and shared reference permissions, and budget visibility/create/status boundaries. This is test-code coverage only; test execution, PHP static analysis, TypeScript checks, frontend build and Actions remain intentionally deferred until final validation.
- Relevant commits:
  - `cb6fcf8281a8939dbfbc8414d19dbc429eb4c932`, `8312dc3923dbccb131d627c85d55c59ad4184777`, `869c7fd3ba895261b04985e46538ac7031bb62e8` — financial account authorization, branch-only listings/balances and cleanup.
  - `cce08ca12444594f9ea913d446cdf3c92f802a82`, `50fae8a395d1ee345e43c2d87769230c65b0be7f` — financial report data and branch-filter authorization.
  - `f582e385aaeee849ce6e8ffbe3c82a02c267c89d`, `460c71affafc38a90befcfd1ddcf315f91379e7a`, `a2558c9acc727da35fe825c46c08be842ae07a7b` — financial account create/update/status branch guards.
  - `a93369f4010b93f313c92a32a7011d16d3f9470d` — account/report cross-branch regression test.
  - `90a9b41f2e70f7cfc202e4f818a83689c66705c5`, `1be82038a51b9f7556788085310efaed4d6607d6`, `a9b2efa5a7ef55a21b81d45f32ed4fd8fc4affc3` — workspace-wide reference guard, ledger posting scope and reversal scope.
  - `82376f4f123fda3f60831961681f0c66bb69bcae`, `d06786994bc1bd283f0064126950eed1e0cf0284`, `b3986905935da91ed0263ae4bc5231c9e4d1c42e` — cost-center and category mutation boundaries.
  - `dd65c54b18ff2aafeaab26fde745c88a90cf7df1`, `285efb874dc7e7fa74c6134e4f4af711d31397c7`, `582d8db270219d438a85341a4a65af0fe6d630d9` — budget create/status/list branch scope.
  - `86ec9a011f9ce1aa9615608ca27225c9ca0b157f`, `6a1c55c2dcd9dd46b608af9551fe2f3c7468499f`, `e434909bea617bd92db5dfaf746e65cc04fd3fa1` — budget selectors, organization-local date default and UI scope.
  - `e26da8a15f487f9020fd89f806c42a302cacb49c`, `3bba9bea87c1ad02ad6e9b3bf0416708f2f10894`, `2e6d5ccfe2ea4d0b9d23cd67f80d5a729e47706f`, `6621b364636fc2a2a33f2da79b22f79ea3e32597` — ledger read scope, permission props, UI controls and scoped search.
  - `bd5281fea4be23b7d46e47af9ea907e48dcbeac1`, `ab3e5fc9a3cf08a41f62c2c30830ba5e5db659b8`, `ededa69af943c55e9ada78401cf1f20ae7f5426c`, `5030766229b5a89cf4437e6c2f3c5d13499eae93` — regression tests and no-branch UX guards.
- All changes remain on `assistant-1-compliance-operations`. `development`, `main`, historical branches and the other assistants' branches were not modified. No PR was opened; feature freeze and final validation are still required.

## Follow-up — ledger search and budget-date regression

- Ledger search now limits financial-account matches to branch accounts the user may see; cost-center search is limited to shared or assigned-branch centers. Hidden account/cost-center labels can no longer be inferred by searching.
- Workspace budget date defaults now use the organization's timezone, and the UI hides workspace-wide budget scope from branch-scoped users. Budget creation is disabled when the member has no assigned branch.
- Added deterministic budget-date regression coverage for UTC 2026-12-06 21:00 with organization timezone Asia/Tehran (local date 2026-12-07).
- Added ledger tests for branch-only result sets, denied foreign branch/account filters, allowed posting into the assigned branch, denied posting to another branch or shared account, denied foreign-branch reversals, and denial of workspace-wide category mutations.
- Follow-up commits: `b53478e4c0a81d235a5f26fd01dcb3f2110950bf`, `af717a70ec31f0c4521cc038d82c42fd7273db08`, `5030766229b5a89cf4437e6c2f3c5d13499eae93`, `6621b364636fc2a2a33f2da79b22f79ea3e32597`, `ab3e5fc9a3cf08a41f62c2c30830ba5e5db659b8`.
- Tests remain authored but not executed; final PHPUnit, PHP static analysis, TypeScript, build, security workflows and MySQL Actions are still pending.

## Payroll calculation hardening — decimal inputs and legal rule evidence

- Variable payroll component amounts now require an explicit decimal string or integer and a present `amount` field. PHP floating-point values are rejected before component resolution, preventing binary float representations from entering payroll arithmetic.
- Added a regression test for float input and a missing amount key; the run must remain draft and no payslip may be persisted. The test is authored but intentionally not executed.
- Review of statutory rule engine confirms tax/insurance rates are not hardcoded: active rules are effective-dated, sourced to allowlisted HTTPS official domains, require a recorded reviewer/source-document identity, are immutable after activation at application and database layers, and are embedded in encrypted payslip calculation snapshots. No 1405 statutory rates were populated from unverified secondary sources.
- Reminder audit confirms cheque notifications are branch-scoped and idempotent; due receivable/payable SMS/webhook dispatch remains consent-/workspace-setting-gated and uses stable event keys.
- Commits:
  - `32f9727816c280b65c85e12e6b2c82e28d22fecc` — reject floating-point and missing variable payroll amounts.
  - `6a421bd58c3355f5c1f580f35428a731d6494c0e` — regression test for exact decimal inputs.
- PHPUnit, PHP static analysis, TypeScript, frontend build and Actions remain deferred to the final validation stage.

## Recovery instructions for a restarted assistant

1. Re-read this file and `docs/coordination/assigned-workstreams/assistant-1-compliance-operations.md`.
2. Query current `development`, `main` and `assistant-1-compliance-operations` refs and compare the work branch against development; never rely only on the SHAs in this checkpoint.
3. Work only on `assistant-1-compliance-operations`; preserve all other branches and PRs.
4. Keep test/CI execution deferred until feature freeze unless the owner explicitly changes that instruction.
5. Resume from: **finish the remaining payroll/tax/financial UI and branch-scope review, then feature-freeze and run final validation**.

## Priority reset — owner instruction (2026-12-07)

The owner has explicitly reprioritized the workstream: **finish all non-Moadian responsibilities first; defer implementation of the Tax Administration / Moadian integration until a later instruction.** This checkpoint supersedes earlier NEXT ACTION entries that treated live Moadian integration as an immediate task.

### Active scope (in priority order)
1. Payroll, salary tax and social-insurance correctness, including legal-rule evidence and all supported calculation boundaries.
2. Cheque books, cheque lifecycle, maturity dates, working-calendar behavior, reminders, settlement and reversal.
3. Bank-statement import, allocations, reconciliation, cash-flow forecasts and approved FX-rate contract.
4. Tenant/Workspace/Branch authorization, privacy, sensitive-data protection and security review across the above features.
5. Payroll/cheque/tax-profile UI contract review (excluding live Moadian integration), RTL, accessibility, keyboard navigation, responsive behavior and organization-local date/currency formatting.
6. Queue, scheduler, retry/recovery, backup/restore, retention and operational runbooks.
7. Feature freeze followed by final validation, remediation and exact-commit CI.

### Explicitly deferred
- Do not implement the live Self-TSP API, provider adapter, JWT authentication, official Moadian signing/encryption transport, live submission, or polling during this phase.
- Preserve the existing encrypted tax-profile, snapshot, Outbox and event-history safeguards. Keep external provider dispatch disabled and do not claim official submission or acceptance.
- Moadian work may resume only after the owner asks for it.

### Current Git checkpoint
- Work branch: `assistant-1-compliance-operations`
- Branch HEAD observed: `3d9eaa9eaf3e2a3981d1eda80e5f67c3f0af1381`
- `main`: `b76c84292493a9a5f5baa17396952be5247ae864` (unchanged)
- `development`: `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98` (not modified by this workstream)
- Current comparison reports the work branch has diverged from `development`; do not merge, rebase or force-push as part of this task. Branch reconciliation remains coordinator-owned.
- PR #70 remains Draft/open/unmerged. Do not merge it.

### Existing Actions evidence on HEAD 3d9eaa9
- `security-audit`: success
- `payment-gateway`: success
- `tests`: success
- `operations-mysql`: failure
These workflows were already triggered by the existing PR/push activity; no new test run is being initiated during the implementation phase. Preserve the MySQL failure for diagnosis during the final validation/remediation stage, unless a concrete implementation finding requires a narrowly scoped non-suite check.

### Implementation discipline
- Continue code review and implementation on this branch only.
- Do not activate salary-tax or insurance rates from secondary sources or unreviewed summaries.
- Do not invent leave, overtime, holiday, proration or FX policies. Keep unsupported calculations fail-closed until authoritative rules and owner-approved interpretation are recorded.
- Distinguish code implementation, authored tests, executed tests and owner-controlled local acceptance.
- Update this file after each substantial implementation checkpoint. Each update must include the exact current branch HEAD and a concrete NEXT ACTION.

### NEXT ACTION
Perform a focused implementation-only review of payroll calculation boundaries and correction flows, then cheque maturity/settlement/reminder and bank-reconciliation edge cases. Fix concrete defects found without running the full test suite. Continue with branch-level privacy/authorization and UI/operations gaps. Only after all non-Moadian implementation work is frozen, run the final full validation matrix and remediate every actionable failure.

## Non-Moadian implementation continuation — 2026-12-07

- Owner priority reaffirmed: finish payroll, social insurance/salary-tax infrastructure, cheque lifecycle/maturity, bank reconciliation/liquidity, security, UI/accessibility and operations first. Live Moadian Self-TSP work remains deferred. Existing tax-profile/snapshot/Outbox code stays protected and external provider dispatch remains disabled.
- Latest branch HEAD: `d382e44ff597371b21204d11e79b494a2ff39169`.
- `main` remains `b76c84292493a9a5f5baa17396952be5247ae864`; `development` remains `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`. Neither was modified. PR #70 remains Draft/open/unmerged and coordinator-owned.
- `8fc51bf8f20be5ff774ed8a36dce85d2ed8a89c4`: fixed a mismatch between cheque registration and settlement currency rules. Registration permitted either cheque-currency or workspace-base-currency bank accounts, while both settlement paths required exact cheque currency. Registration now canonicalizes and validates a positive FX rate; single and multi-document settlement use the same allowed bank-account currency contract and verify the stored exchange-rate snapshot. Automated tests are deliberately deferred to final validation.
- `b3c78fa093f640c06832179fb717ec241863502b`: payroll contract termination now validates the selected last working day against the Workspace organization's local date, rather than the application/server date. Immediate termination state uses the same local-date boundary.
- `d382e44ff597371b21204d11e79b494a2ff39169`: scheduled contract-termination finalization now calculates eligibility and current/future contract coverage using each Workspace's timezone. Its bounded candidate window includes the possible next UTC date for positive-offset timezones, then rechecks eligibility against the actual local date inside the transaction. Candidate ordering is by oldest termination date first to avoid starvation.
- These are implementation commits only; no tests, formatter, static analysis, build or local runtime execution is claimed. Final validation remains deferred until the remaining implementation review reaches feature freeze.
- Known external/owner gates are unchanged: official current insurance tables and approved application rules; full authoritative interpretation of the current salary-tax provisions; approved policies for leave, absence, overtime and partial-period calculation; an approved FX source/provenance contract; operational decisions and a disposable-DB backup/restore rehearsal; local WAMP/browser acceptance.
- Moadian integration is explicitly not part of this active continuation.

### NEXT ACTION
Continue implementation-only review of payroll rule lifecycle, payroll run/period semantics, contract reactivation/termination races, cheque transitions and settlement/reversal edge cases, bank reconciliation import/matching, and branch-scoped read/download surfaces. Fix concrete defects with focused commits. Then complete UI/accessibility and operations gaps. Keep the final test matrix deferred until implementation freeze.

## Organization-local date consistency — follow-up fixes (2026-12-07)

- `cf79cc9bfee2fc7aa2202a26f80901cddcb467e4`: future-effective payroll contract revisions now validate `effective_on` against the Workspace organization's local date instead of the PHP/server `today`.
- `477afe1ab7835e7ad5cbed76ccc98a9ac599a34c`: removed the conflicting controller-level server-date check for cheque reminders. The service remains the single authoritative validation point and checks `remind_on` against the organization's local date.
- These follow-up changes close two more server-vs-Workspace date-boundary inconsistencies. No tests or builds have been run; final tests remain reserved for feature freeze.
- Current code head after these changes: `477afe1ab7835e7ad5cbed76ccc98a9ac599a34c`.

### NEXT ACTION
Continue checking other payroll and cheque date-only validations for server-time assumptions, then complete payroll lifecycle and bank/cheque reconciliation edge-case review. Preserve the final test deferral and do not start Self-TSP implementation.

## Payroll time-entry review lifecycle — 2026-12-07

- Owner priority remains non-Moadian completion; live Self-TSP work is deferred.
- Latest implementation head before this checkpoint: `292f39f06b86d25311ceccdb8463efec708d440d`.
- `1a0227559761e01a654d4da3045de228c5d98c1b`: added `review_note` and replaced the global unique employee/date/type key with a searchable attempt index. The rollback explicitly refuses to restore the old unique key if multiple historical attempts exist, preventing destructive loss.
- `c8c9fd1e3bc2148cc1f4bf31f29269d9cecf5bd7`: added service-level rejection for submitted time entries, with reviewer, timestamp, reason and an audit event. Rejected attempts remain historical records; a fresh submission can be made for the same employee/date/type.
- `a2be03b586aec1d32bbf6477eed42d8d0837c202` and `d2564115147321450afc228428e964a7399b3bfb`: exposed the rejection action through a validated controller endpoint and throttled route.
- `7fa982f1d4ba7e908e6f514d8a132e7c2e4f2d8c`: payroll calculation now fails closed while any in-scope time entry in the period is unresolved; only approved or explicitly rejected entries allow the run to proceed.
- `292f39f06b86d25311ceccdb8463efec708d440d`: added an accessible RTL rejection-reason form and displays the recorded reason on rejected entries.
- Creation now prevents concurrent duplicate active entries for the same employee/date/type; the employee row lock serializes submissions, while rejected attempts remain available as history.
- No tests, migrations, formatter, static analysis or frontend build have been executed; all validation remains deferred to feature freeze. Migration rollback is designed to stop safely if the new historical-attempt model has accumulated duplicate date/type attempts.
- Existing legal gates remain unchanged: do not activate unverified tax/insurance rules or guess leave, absence, overtime or proration calculations.

### NEXT ACTION
Continue payroll lifecycle/security review, including period-frequency and contract-effective-date boundaries; then review cheque status/settlement/reversal and bank import/reconciliation edge cases. Keep Moadian deferred and final tests unexecuted until non-Moadian implementation is frozen.

## Non-Moadian cheque and bank-reconciliation continuation — 2026-12-07

- Owner priority remains: complete payroll, social insurance/salary-tax infrastructure, cheques, due dates, liquidity, bank reconciliation, security, UI and operations first. Moadian Self-TSP implementation remains explicitly deferred.
- Latest branch code head at this checkpoint: `88104273cd24c72b5f4489004b2a3393e1ee8e24`.
- `main` remains `b76c84292493a9a5f5baa17396952be5247ae864`; `development` remains `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`. Neither branch was changed. PR #70 remains Draft/open/unmerged and mergeable status is false; do not reconcile or merge from this workstream.
- Cheque date validation: `c131720a6e95fe3ac2a19d2606e9b4f1ba9b8aef` adds service-level strict date parsing and rejects a due date before issue date. Validated date-only values are used both in the idempotency hash and persistence; no server timezone conversion is applied.
- Bank CSV integrity: `912ba2448596a526433debb5624e7d3b1807d335` rejects invalid UTF-8 headers/row cells and row widths that differ from the header, reporting the offending transaction row. This avoids silently discarding surplus CSV columns.
- Bank transaction ignore lifecycle:
  - `470c27f0805ba7d01ef7019767cb4ad9259a5888` adds last-ignore actor/time/reason fields with user FK.
  - `1018dbc3d7d4582237321032719ca377cbfb5bec` adds service operations to ignore only unmatched/unlinked transactions and restore ignored transactions; both use row locks, Workspace/Tenant scope, branch authorization and Audit events.
  - `61cf9957ff61e8918c5efa717eaacdb2b3ee4303` adds validated controller actions; `beeb3e48e13a195c0352ea12d36e75af09d59919` registers throttled routes.
  - `88104273cd24c72b5f4489004b2a3393e1ee8e24` adds RTL UI controls, required reason entry, displays the last reason and permits restoration to the unmatched queue.
- These implementation commits have not been tested or built. No PHPUnit, migration, Pint, PHPStan, TypeScript, lint or frontend build run is claimed; all final validation remains deferred to feature freeze.
- Tax salary source research: located a copy of the signed Tax Administration circular 200/100/5 dated 1405/01/31, hosted outside the official domain. The copy states an annual Article 84 exemption of 4,800 million IRR and progressive salary-income brackets at 10%, 15%, 20%, 25% and 30%, and a separate 10% line for faculty/judges. The cover carries the official Intamedia address, but the original file was not retrieved from an official host, and applicability/interactions must still be reviewed; do not activate rule sets from this copy alone. Source copy URL: `https://taxiniran.com/wp-content/uploads/2026/09/%D8%A8%D8%AE%D8%B4%D9%86%D8%A7%D9%85%D9%87-%D8%A7%D8%AD%DA%A9%D8%A7%D9%85-%D9%85%D8%A7%D9%84%DB%8C%D8%A7%D8%AA%DB%8C-%D9%82%D8%A7%D9%86%D9%88%D9%86-%D8%A8%D9%88%D8%AF%D8%AC%D9%87-%D8%B3%D8%A7%D9%84-%DB%B1%DB%B4%DB%B0۵-%DA%A9%D9%84-%DA%A9%D8%B4%D9%88%D8%B1.pdf`.
- Social insurance gate: official Tamin item `https://tamin.ir/news/item/197716` could not be retrieved by the current research tool. Do not activate 1405 insurance tables until the original circular and its tables are actually inspected. No rates are added to code.
- Other external/owner gates remain: approved leave/absence/overtime/proration policies; approved FX source/provenance; backup retention/RPO/RTO sign-off; actual disposable-MySQL backup/restore rehearsal; local WAMP/browser acceptance.
- Moadian integration remains deferred and must not be started in this continuation.

### NEXT ACTION
Continue implementation-only review of the financial bank reconciliation paths (single match, multi-allocation, cheque matching, reversal interaction and branch boundaries), then finish payroll lifecycle/accessibility review and cheque reminder/print/working-calendar edges. Add final regression tests to the test suite but do not execute the test matrix until implementation freeze. Keep Moadian deferred.

## Payroll YTD and bank reconciliation hardening — 2026-12-07

- Owner priority remains non-Moadian completion. No Self-TSP/API integration has been started; existing taxpayer profile, snapshots and Outbox remain internal-only with provider dispatch disabled.
- Latest implementation branch HEAD: 7e18b78dfc53bbc86233bffb8611641f7898128e.
- main: b76c84292493a9a5f5baa17396952be5247ae864 (unchanged); development: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98 (not modified). PR #70 remains open, Draft=true, merged=false; it has not been merged or reconciled.
- Bank audit history: fe866e1e75ae48a926cafc1374fe904ade5faa85 stores the complete ignore reason and prior ignore metadata in audit events for both ignore and restore, so a later ignore decision cannot erase the previous explanation from the audit trail.
- Bank reconciliation scalability: af996092c6390c019df3aca3473e582e6556ade8 changed auto-match candidate loading to fetch only settled cheques whose cheque numbers occur in the current 50-row bank transaction page, rather than loading every settled cheque in the entire Workspace on every visit.
- The new bank query was source-reviewed immediately after the change; the Throwable namespace escape introduced in the new closure was corrected in 9e9bc653f37a2d8bdc8f4403e6ee23540d62c7e3. No test/build/formatter was run.
- Payroll YTD withholding: 9b2dc8158f3ff27d4dde530e06e7dba5b60f7ec6 now requires both taxable_income_ytd and tax_paid_ytd explicitly when tax basis is year_to_date. Missing prior tax paid can no longer silently default to zero and cause repeat withholding. An actual zero must be explicitly provided.
- Payroll UI documentation: 7e18b78dfc53bbc86233bffb8611641f7898128e explains that taxable_income_ytd includes the current period and tax_paid_ytd covers tax withheld in earlier periods of the same year; missing either blocks calculation.
- Legal gate: a secondary-hosted copy and official social-media index indicate the 1405 Social Security wage circular was issued (number 6682 dated 1405/01/31; follow-up circular 5000/1405/168 dated 1405/02/02 for fixed daily wages), and the main circular has a detailed 1405/02/07 text copy. The official download page https://tamin.ir/news/item/197716 and official news page https://news.tamin.ir/News/Item/197732 were still inaccessible to retrieval. Do not activate any legal insurance rules from the secondary copy alone; verify official original and applicable employment/activity categories first.
- The latest official Social Security index points to separate fixed-wage schedules for specific activities, including a six-month second-half schedule dated 1405/08/19. This reinforces that special categories must not be collapsed into a single universal wage base. No fixed-wage rules are added or activated in code.
- Automated tests, migrations, formatter, static analysis, frontend build and Actions remain deliberately deferred until non-Moadian implementation reaches feature freeze. No pass claim is made.
- Local WAMP/browser acceptance and the disposable MySQL backup/restore rehearsal remain owner-controlled gates. Legal source/interpretation, approved leave/overtime/proration policies, and approved FX source/provenance remain open.

### NEXT ACTION
Continue final implementation-only review of payroll rule source/effective-date lifecycle and YTD snapshot provenance, then cheques' print and maturity presentation, reminder lifecycle, bank transaction reversal/ignore audit interactions, and operational backup/restore/worker runbooks. Fix concrete defects and update this checkpoint. Keep the final test matrix deferred and do not start Moadian Self-TSP.


## Non-Moadian hardening continuation — 2026-12-07 UTC

- Owner's current priority is explicit: complete every non-Moadian item first. Self-TSP implementation is deferred and must not be started in this phase.
- Latest branch HEAD: 2ac90c1c1e43ad61367d5278a591b03a7ca1eb0a.
- main remains b76c84292493a9a5f5baa17396952be5247ae864; development is 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98. Neither branch was changed.
- PR #70 remains open, Draft, unmerged, and non-mergeable. It currently targets the older development SHA d9c1f05c54cc0e32863f85e79b450eac05482c2a. Current branch comparison against development reports 316 commits ahead and 163 behind from common base 77be2108a658aa12c58c828d0fa9e76277bc105c. Do not merge/rebase automatically; coordinator decision is required.
- MySQL CI issue found on prior PR merge commit 3d9eaa9eaf3e2a3981d1eda80e5f67c3f0af1381: 693 tests passed, 1 skipped, 3 failed because payroll disbursement audit metadata lacked a dedicated normalizer. Commit 6eebf1bdc257029c506bfa43b6d8771bd1133ae2 adds an explicit event normalizer and ensures employee/payable counts match. This fix has not yet been rerun in CI.
- Payroll rule integrity:
  - 87425d2728b91c5bd7a41ddb4bc32217c0f5a5d2 rejects unsupported or misspelled tax/insurance keys, including unknown progressive-bracket fields.
  - 5949bab4fa05130df350245814fb086cf6f7b1bf adds regression coverage for unsupported keys.
  - 7b01d0bd68d7d0f2802b6916862348dac599a932 prevents a rule creator from activating their own statutory set.
  - c8e4692c73556d9984cc80537ba30c5fcb14ef21 adds MySQL/SQLite database-trigger enforcement against self-approval bypass.
  - 4800bb346560d87531a7e52bba9eefab780b04a1, ba8a5bf8b5cc46c21c1d59f54f42684b66541159, 67ea82aca7e4a2d48aa9fc3cc295cbd3232ba95b and 687394500824f3cf2f9a5343960ce6659e5b15a2 update lifecycle, resolver, calculation and access test fixtures to use an independent reviewer; 1fd0dfd4a94218009face9e207728cd4b9e42769 explains the rule-review requirement in Persian UI.
  - 2ac90c1c1e43ad61367d5278a591b03a7ca1eb0a adds the payroll statutory source register and explicitly records legal inputs that are still unverified.
- Cheques and finance:
  - 1cd6e4f9f3299023df3121d90646b0d11911b797 adds a timezone-aware working-day maturity regression scenario with a Saturday due date, Mon–Fri calendar and a Monday holiday override. The expected following working day is Tuesday 2026-03-24.
  - e70d0b808fde4e307dd0bf4e56acd2db911d1b67 adds end-to-end coverage for matching an imported bank row to a multi-allocation cheque settlement and confirms historical reconciliation records remain intact after a later settlement reversal.
  - 1433afac49a0a8fa4b8630e030ec240b260db43a adds ignore/restore audit-history coverage for bank transactions and verifies that an already-matched row cannot be ignored.
- Operations:
  - a19f141fc3ad72e5e0eaab8880124d772ab51e80 rewrites the corrupted MySQL backup/restore runbook. Restore is explicitly limited to a separately named disposable database. It has not been run on the owner's WAMP host.
  - 8730f2c5877c21c633d381dbf3859f8a9d9b070a corrects scheduler timings in the runbook to match routes/console.php.
- Legal/source gates remain: primary 1405 Social Security wage circulars and fixed-wage schedules not yet retrieved from the issuing authority; the original 1405 salary-tax circular has not been retrieved from an official host; no rates may be activated from secondary copies. Work-time/leave/overtime/night work/weekly rest/partial-period rules remain blocked pending an explicit reviewed policy with official evidence. The financial cheque calendar must not be reused as an employee work calendar.
- No tests, migrations, formatter, static analysis or frontend build have been run in this continuation, honoring the requested final-test phase. The latest branch status endpoint has no check runs and is pending; there is no evidence that the commits above passed CI.
- Local WAMP/browser acceptance and the disposable MySQL backup/restore rehearsal remain external owner-environment gates.

### NEXT ACTION
Inspect the full payroll calculation/contract coverage for partial periods, approved leave, absence and overtime. Do not implement guessed wage divisors or special-category treatment. Complete the remaining bank/cheque branch-scope and immutable-history review, then review queue recovery, sensitive download/export access and frontend keyboard/RTL behavior. After implementation freeze, run the full SQLite and MySQL 8.4 test workflows, static analysis, formatting, TypeScript, lint, build and security/dependency audits; fix failures and rerun. Keep PR #70 Draft and do not touch development or main.

## Final CI validation — 2026-12-07 UTC

- Owner explicitly requested the final test run. A temporary verification ref was used so the actual checks could run without changing `development` or `main`.
- First verification ref: `verify/assistant-1-final-2026-12-07`, based on code HEAD `015754d76a59b20d1672fd5731fea25a8492e697`. It triggered:
  - SQLite/Frontend workflow run `47756116559`.
  - MySQL 8.4 workflow run `47756124431`.
  - Dependency audit run `47756130505`.
- The first SQLite job stopped before test assertions, because migrations failed during test database bootstrap. Exact cause: `2026_12_06_160000_allow_rejected_payroll_time_entry_replacement.php` ran before `2026_12_07_100000_add_payroll_time_entry_review_and_retries.php`; the former removed `pay_time_employee_date_type_unique`, then the latter attempted to drop that same index.
- Corrective migration change committed to `assistant-1-compliance-operations`:
  - Removed the incorrectly ordered `2026_12_06_160000...` migration.
  - Added `2026_12_07_130000_allow_rejected_payroll_time_entry_replacement.php`, after the review schema migration.
  - The new migration now adds only the generated conditional key and unique index; it does not drop an index that has already been dropped.
  - Rollback removes only the conditional index/column; the preceding review migration owns restoration of the original all-status unique index. Rollback refuses to remove replacement history.
- The MySQL run and dependency audit were still in progress at the time of this checkpoint. No final green CI claim is made.
- Next: create a fresh `verify/**` branch from the corrected Assistant 1 HEAD; rerun SQLite, MySQL 8.4 and security audit; inspect logs for every failure; patch Assistant 1 branch and repeat until green. Do not start Moadian Self-TSP.
- The current Assistant 1 branch remains divergent from current `development` (372 commits ahead / 163 behind before the migration correction); do not merge or rebase automatically. PR #70 remains Draft and unmerged.


### Final CI validation retry 1 — 2026-12-07 UTC

- Verification branch: `verify/assistant-1-final-retry-2026-12-07`, based on Assistant 1 HEAD before this section's fixes.
- Security audit run `47756366806` passed (Composer and npm audit steps both succeeded).
- SQLite regression workflow run `47756355991`: initial receipt tests passed; the complete configured SQLite workflow regression group passed; the migration rollback/reapply step failed.
- MySQL 8.4 workflow run `47756361349`: the full database migration installation passed; the full Laravel suite was still running when recorded.
- Exact SQLite rollback failure: `2026_12_07_110000_add_bank_transaction_ignore_history.php` used `dropForeign('fin_bank_tx_last_ignored_by_fk')`. Laravel's SQLite grammar rejects name-only FK drops. The migration is now amended to drop `['last_ignored_by']` on SQLite (column-based table rebuild), while retaining the named constraint drop on MySQL.
- Next: trigger a new full verification run from the amended branch head; inspect the MySQL full-suite outcome from run `47756361349`; continue fixing real failures and rerun. No green/full-release claim yet.


## Final verification — 2026-12-07 UTC — SUCCESS

### Verified commit and CI evidence

- Final Assistant 1 source HEAD: `36966a0fff9ef05ff934d4f6e2319e46f6d71fb3`.
- Verification ref: `verify/assistant-1-final-retry8-2026-12-07`, based exactly on the above source HEAD. Workflow-only comments were added on the verification ref to trigger the repository's existing `verify/**` push CI filters; no application source was altered there.
- SQLite/Frontend workflow: `47759968433` — SUCCESS:
  - SQLite purchase-receipt integrity tests: passed.
  - SQLite workflow regression group: passed.
  - SQLite migrations rollback/reapply: passed.
  - Wayfinder TypeScript generation: passed.
  - Static quality checks: passed.
  - Public OpenAPI lint: passed.
  - Frontend contract tests: passed.
  - Frontend production build: passed.
- MySQL 8.4 workflow: `47759973908` — SUCCESS:
  - MySQL 8.4 migrations: passed.
  - Complete Laravel suite: **720 passed, 1 skipped, 5,675 assertions**.
  - Latest MySQL migrations rollback/reapply: passed.
- Security audit workflow: `47759978589` — SUCCESS:
  - `composer audit --locked`: passed.
  - `npm audit --audit-level=high`: passed.
- The MySQL suite's single skipped test remains skipped by the existing suite configuration; it is not reported as a pass.

### Fixes made during the final verification cycle

- Migration ordering for rejected payroll time-entry replacements was corrected; conditional generated key/index is applied after the review-state migration. It now rolls back/reapplies on both SQLite and MySQL 8.4.
- SQLite rollback for bank transaction ignore-history handles the foreign key by column during SQLite's table rebuild, while MySQL keeps named-constraint handling.
- Independent payroll rule-set reviewer is enforced in service and DB triggers; audit event normalizers, payroll correction workspace timezone and lifecycle test imports were corrected.
- Cheque/finance payroll privacy controls were applied across registration, settlement, reversal, transfer, list, report, aging, print and reminders; salary-linked items are filtered unless the actor has compensation visibility in the same Branch.
- Incoming cheque settlement no longer selects the payable-only payroll slip column from the receivables table.
- Tax credential registration uses native immutable date values and the model's datetime casts; Audit allow-lists include fiscal-memory creation, credential revocation and credential-reference registration with redacted metadata only.
- Test coverage for rejected time-entry replacement, direct DB duplicate protection, daily payroll fail-closed behavior, salary-payable cheque confidentiality, cheque-bank matching, and maturity calendar behavior is included.

### Repository / merge state

- `main` remains `b76c84292493a9a5f5baa17396952be5247ae864`.
- `development` remains `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`.
- PR #70 remains open, Draft, unmerged and not mergeable: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/70
- The source branch currently compares to `development` as 420 commits ahead and 163 behind from merge base `77be2108a658aa12c58c828d0fa9e76277bc105c`. Do not merge or rebase automatically; resolve divergence through coordinator review.
- No changes were made to `main` or `development`. Verification branches have not been deleted.

### Remaining release gates (not a CI failure)

- The official original 1405 salary-tax, general wage/social-insurance and activity-specific fixed-wage schedules have not all been obtained and independently verified from issuing authorities. No unverified values are activated.
- Work-time policy for daily minimum payable duration, partial days, approved leave, absence, overtime, night work, weekly rest and partial-period proration remains a fail-closed legal/product gate pending authoritative rules and approval.
- Local WAMP/MySQL/browser acceptance and the disposable-database backup/restore rehearsal still require the owner's environment; GitHub Actions cannot certify those local checks.
- Samane Moadian Self-TSP remains explicitly deferred and was not implemented or enabled.

### NEXT ACTION

Keep PR #70 Draft and do not touch `main` or `development`. Hand the final verification summary to the coordinator. The remaining non-Moadian release gates are authoritative payroll rule approval and owner-controlled WAMP/browser/backup acceptance. Start the Moadian phase only after it is separately assigned.


## Non-Moadian continuation and isolated MySQL restore rehearsal — 2026-12-07 UTC

### Scope and branch safety

- The active assignment was re-read. Owner priority remains: finish the non-Moadian Assistant 1 work before starting Self-TSP. The authoritative override is in `docs/coordination/assigned-workstreams/assistant-1-compliance-operations.md`; `docs/coordination/assistant-1-moadian-self-tsp.md` now explicitly supersedes its older implementation NEXT ACTION.
- Work branch: `assistant-1-compliance-operations`.
- Application/script code head used for this checkpoint: `151b59e733078fe984f965c9ab8df513fcba85a6`.
- Checkpoint-only documentation commits follow that code head; they do not alter application behavior.
- `main` remains `b76c84292493a9a5f5baa17396952be5247ae864`; `development` remains `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`. Neither branch was changed.
- PR #70 remains Draft/open/unmerged and unmergeable. It still points at the older development base; no merge, rebase or retarget was performed. Source/development divergence is substantial (424 commits ahead, 163 behind from the previously confirmed common base); coordinator reconciliation is still required.
- No branch was deleted, force-pushed, or rewritten.

### Changes in this continuation

- `4b4c5831c3f1ffcc5f6d7934196f5b18a97c464e`: added `scripts/ci/mysql-backup-restore-smoke.sh`, a synthetic fixture-based MySQL backup/restore rehearsal.
- `9b184281fc8f83645b770ea601b57c94d7bf4b2d`: added `.github/workflows/backup-restore-rehearsal.yml`, using an isolated MySQL 8.4 service container.
- `151b59e733078fe984f965c9ab8df513fcba85a6`: hardened the script by using explicit `--database` selection for each fixture operation, separating DDL steps and checking fixture tables before seeding.
- `760025c586b6f7c5ef6171bc066e963612bbae4a`: updated the backup/restore runbook with the actual CI evidence and the remaining owner-host gates.
- `d3ef566effdfc9e4d46083c33c7745c8ee7a6a10`: made the non-Moadian owner-priority override explicit in the Self-TSP state document.

### Backup/restore test evidence

- Initial run `47786294828` on commit `9b184281fc8f83645b770ea601b57c94d7bf4b2d` failed during source fixture creation because the expected fixture table was not present when the batch reached it. This failure was not hidden or reported as a pass.
- The script was hardened and rerun. Workflow `backup-restore-rehearsal`, run `47786644757`, on commit `151b59e733078fe984f965c9ab8df513fcba85a6`: **SUCCESS** using MySQL `8.4.13`.
- The successful log confirms:
  - Two separate disposable CI databases were created.
  - A logical backup was generated and restored into the second database.
  - The two original rows and exact `DECIMAL(20,4)` values were preserved.
  - The audit trigger's existing rows and post-restore execution were verified.
  - The foreign key metadata and rejection of an invalid parent were verified.
  - The stored procedure executed and the scheduled event metadata was present.
- The script printed `PASS: MySQL 8.4 backup/restore rehearsal completed using two disposable databases.`
- Only synthetic fixtures were used. The workflow did not read or modify WAMP, production, or user databases; its dump and service container are ephemeral.
- This is not a full restore of Lenya's real application database or uploaded storage, and it does not replace the owner's isolated WAMP restore rehearsal.

### Validation status and release gates

- Existing application CI evidence remains tied to code head `36966a0fff9ef05ff934d4f6e2319e46f6d71fb3`: SQLite/frontend checks passed; MySQL 8.4 full suite passed (720 passed, 1 skipped, 5,675 assertions) with latest migration rollback/reapply; dependency security audit passed. The skipped test remains skipped, not passed.
- New backup/restore CI evidence is tied to `151b59e733078fe984f965c9ab8df513fcba85a6`. The app test matrix was not rerun by this documentation/CI-script-only change.
- Workstream estimate remains approximately **87%**. This is a scope estimate, not a test percentage. It is not marked 100% because the legal/policy and owner-environment acceptance gates remain open.
- No WAMP local smoke test, browser acceptance, owner-host disposable restore rehearsal, backup retention approval, RPO/RTO sign-off, production backup storage validation, or production secrets recovery rehearsal is claimed.
- 1405 income-tax and social-insurance circulars and relevant fixed-wage schedules still require verification from their original issuing authorities; secondary copies remain leads only. Leave, absence, overtime, night work, weekly rest and partial-period calculation policies remain fail-closed pending authoritative evidence and owner approval. No unverified rates are activated.
- Self-TSP remains deferred. Taxpayer registry/outbox remains internal-only and provider dispatch remains disabled.

### CURRENT NEXT ACTION

1. Continue the remaining non-Moadian implementation review: payroll and cheque UI keyboard/RTL/responsive behavior, sensitive download/export boundaries, queue recovery and branch-scoped report privacy.
2. Keep uncertain statutory inputs and unsupported attendance policies fail-closed; do not activate rates or infer wage divisors.
3. At implementation freeze, rerun the complete SQLite/Frontend, MySQL 8.4, static/format, build and dependency/security workflows against the final source SHA; triage every failure and repeat.
4. Complete the owner's local WAMP/browser acceptance and isolated disposable-database restore rehearsal. Do not touch the live database.
5. Keep PR #70 Draft and unresolved for coordinator review. Do not modify `development` or `main`; start Self-TSP only after a separate assignment.

## Non-Moadian implementation update — 2026-12-07 UTC

- Branch: assistant-1-compliance-operations.
- Current implementation HEAD at this checkpoint: eb4bfb9d5d52e4c663cb0b58fb15170761ed1493.
- Bank CSV import:
  - Explicit empty CSV escape parameter for PHP 8.4 compatibility (5036a02).
  - Deterministic occurrence fingerprints preserve identical-looking independent rows within one statement (108c7f6).
  - Accessible names added to bank account/status filters (78280ca).
- Payroll reports:
  - Moved report and currency totals away from SQL DECIMAL-affinity SUM into exact Decimal aggregation in bounded 500-slip batches (3d676bb, eb4bfb9).
  - Posted corrections are incorporated using the same earning/deduction/tax/insurance sign rules as payroll disbursement.
  - Existing workspace, branch, cost-center, period and finalized-only constraints are retained.
- Test execution remains intentionally deferred to the final implementation stage at the user's request. No current-HEAD tests, migrations, formatting, static analysis, frontend build or CI success is claimed.
- The mission branch is excluded from automatic push triggers for tests, operations-mysql and security-audit until final validation. Earlier already-started Actions runs are not treated as validation of this checkpoint.
- Overall workstream estimate remains approximately 87% (scope estimate, not a test percentage). Legal/source approval and owner-host acceptance still prevent a 100% completion claim.
- 1405 statutory research found official Tamin Media references to news.tamin.ir/News/Item/197732 and https://tamin.ir/news/item/197716, but the issuing-authority page/PDF could not be retrieved. Secondary copies do not authorize activating wage, insurance, tax, leave or overtime rules.
- main and development remain untouched; PR #70 remains Draft/open/unmerged; branch divergence remains coordinator-owned; no branch was deleted or rewritten.
- Self-TSP remains deferred by the assignment priority and no external tax transmission is enabled.

### NEXT ACTION

Continue non-Moadian implementation review of payroll reports/disbursements, bank import/reconciliation, cheque reminder delivery and print/export privacy, queue recovery, and RTL/accessibility. Defer all executable testing until the final implementation freeze, then execute the complete validation matrix and resolve every failure. Do not merge or rebase this branch automatically.
## Further finance output hardening — 2026-12-07 UTC

- 7ff712a5340d5eb4f27859db1fb7001451bf7f8b: cheque-aging CSV export now neutralizes formula-like text fields before writing the download while retaining strict numeric literals.
- Static review confirmed the payroll report's Inertia output keys remain aligned with the existing frontend types and tables after exact Decimal aggregation.
- Tests and all final validation remain deferred until the implementation phase is frozen. No current-HEAD validation result is claimed.
## Implementation continuation — accounting precision and reminder isolation — 2026-12-07 UTC

- 97ba6fa: payroll slip correction effects now use the shared exact Decimal helper and fetch correction lines once.
- 9784c43: trial balance/period account totals now stream ledger lines in 500-row batches and add debit/credit amounts exactly, avoiding SQLite floating SUM artifacts.
- 82014d3 / 2e3117c: cheque reminder delivery, listing, inbox reading and status changes verify reminder/cheque branch equality; mismatches fail closed and the worker records cancellation instead of sending.
- 9578ce1: cheque aging bucket totals and weighted maturity amounts use Decimal cursor accumulation. SQL still computes the rounded weighted day offset; final precision validation remains pending.
- d652b80 / 011caf4 / f2ce9e8: the three validation workflows are gated off mission-branch pushes and skip Draft PR validation until the final PR is ready for review.
- Test, migration, formatting, static-analysis, build and CI execution remain intentionally deferred until implementation freeze. No current-HEAD validation result is claimed.
- Branch boundaries are unchanged: no merge/rebase to development, no change to main, no branch deletion or rewriting; PR #70 remains coordinator-owned.
## Payroll ledger exact aggregation — 2026-12-07 UTC

- 28080c4: `PostPayrollRunToLedger` now totals deduction components with Decimal over a cursor rather than SQL SUM, so chart-account mapping requirements do not rely on SQLite floating-point aggregation.
- The remaining financial cash movement subqueries aggregate payment rows grouped by journal entry/account; each payment is individually journaled. Displayed cash balances are summed separately with Decimal in PHP.
- Cheque weighted-day offsets remain SQL date/weighted-average expressions; exact monetary totals are accumulated with Decimal. Final SQLite/MySQL comparison is still pending by request.
- No tests, static checks or CI validation have been run in this implementation phase.
## Implementation status — privacy, accessibility and final workflow gating — 2026-12-07 UTC

- 01239aa: cheque reminder inbox reads now enforce payroll compensation visibility and reminder/cheque branch equality.
- 0be2501: reminder delivery now applies payroll view/compensation permission and salary-linked branch access before creating inbox items.
- ad318f9: payroll section controls now have accessible control-to-panel relationships.
- d147d75: weighted maturity row ordering remains deterministic.
- ae97e27: cheque-aging CSV formula protection handles Unicode whitespace and text prefixes without altering numeric negatives.
- 0e4fd1c: posted payroll correction timestamps are converted from storage timezone to Workspace timezone.
- c6c7ba5: payment-gateway workflow skips Draft PR execution until ready_for_review; f3c72cd removes mission-branch auto-trigger from backup/restore rehearsal.
- Earlier `tests`, `operations-mysql`, and `security-audit` workflow runs failed on older source SHAs before the test-deferral gate was completed. These failures have not been investigated yet and are reserved for the final validation stage.
- No tests/build/lint/migrations/CI were executed on current HEAD. The deferral remains intentional.
## Test deferral enforcement — 2026-12-07 UTC

- e315d76 removes the mission branch from automatic push triggers for `assistant1-non-moadian-review`; that comprehensive SQLite/MySQL suite is now manual-dispatch only.
- A run on old SHA `0be2501c0db20a30b37df13a470d1fda1d6851a5` started before the trigger was removed and cannot be cancelled through available GitHub controls. It is not evidence for the current branch.
- All known automatic CI/test triggers for this workstream have now been gated or removed. No test suite was deliberately started by this continuation.
## Official statutory source update — 2026-12-07 UTC

- Located the Social Security Organization's official 1405 wage/insurance page: `https://tamin.ir/news/item/197716` (published 1405/02/08, updated 1405/02/10; article code 197716).
- Reviewed the two attachments that are readable from the official Tamin host: the 207-page occupation-specific fixed-wage schedule (`726824`) and the 17-page activity guide (`726823`). They are scoped to listed activities/occupations and cannot be generalized as a universal wage rule.
- The main circular attachment (`726293`) is listed by the official page but could not be retrieved by the current research tool. The general Ministry of Labour wage circular and 1405 salary-tax circular still need full authoritative review.
- `docs/payroll/statutory-rules.md` was updated. No statutory figure was activated or written to production rule defaults; attendance/leave/overtime/partial-period assumptions remain blocked pending source evidence and owner approval.
## Weighted maturity exact arithmetic — 2026-12-07 UTC

- d9b319f adds exact Decimal division rounded directly to a whole integer using quotient and remainder.
- fc56a9a removes the remaining SQL weighted-average `SUM()` from cheque maturity. Both total amounts and amount×day-offset products are accumulated through a cursor with Decimal; the final whole-day offset uses exact half-up integer division.
- Final tests still need edge cases for overdue/negative offsets, exact half-day and values immediately below/above half-day, on both SQLite and MySQL. No tests were run in this implementation stage.
## Bank reconciliation UX and payroll notification isolation — 2026-12-07 UTC

- 632ba4f: bank reconciliation action buttons now have transaction-specific accessible names for screen readers; explicit button types prevent accidental submit behavior.
- bc4efd3: `SendFinancialDueReminders` excludes payables linked to payroll slips, preventing employee salary obligations from being handled by generic supplier SMS/webhook reminders.
- No executable validation was run; test suites remain deferred until implementation freeze.
## Statutory rule owner-approval enforcement — 2026-12-07 UTC

- 4108500: activating an income-tax or social-insurance rule set now requires the reviewer to be an active workspace `owner`, distinct from the creator. Existing payroll permission, official HTTPS source-host, source metadata and effective-date overlap checks remain in place.
- This closes the gap between a generic independent reviewer and the assignment's explicit owner-approval requirement. No statutory rate was activated.
- Final tests required: owner allowed, admin/non-owner denied, creator denied, and membership scope isolation.

## Owner directive — workstream boundary and latest validation checkpoint (2026-12-07 UTC)

- The owner has assigned Moadian Self-TSP implementation to a separate assistant. Assistant 1's active responsibility is limited to this branch's non-Moadian scope: payroll/contracts/time entries/corrections/disbursements, statutory payroll-rule governance, cheques, bank import/reconciliation, shared finance access control, queue/scheduler/recovery, backup/restore documentation, and related RTL/accessibility.
- Do not implement or modify Moadian protocol research, provider transport, taxpayer credential signing/dispatch, official invoice mapping, or the separate Self-TSP workstream. Preserve existing internal-only tax/outbox foundations and keep provider dispatch disabled. This boundary does not authorize deleting files, commits, branches, or PRs owned by another workstream.
- Current branch checkpoint before this note: `2391565d119d70412b6723c154db25e38b9d7407`.
- On that SHA, GitHub Actions run `47821576078` (general tests workflow) failed in Tax feature tests: `SalesTaxInvoiceSnapshotTest` reported an `ArgumentCountError`, and `TaxCredentialSigningServiceTest` reported a signing-rejection failure. These are outside the newly assigned Moadian implementation scope and must be routed to its owner; they are not represented as passing.
- An earlier non-Moadian review run on SHA `0e78a1595f4dbcee83a8edb41c77e1d31a70f370` exposed a missing `Decimal` import in `CalculatePayrollRunTest`. The current branch version of that test includes the import, but the non-Moadian feature matrix still requires a fresh exact-head run.
- Dependency security audit passed on the earlier SHA `0e78a1595f4dbcee83a8edb41c77e1d31a70f370`; it is not evidence for the current head.
- PR #70 remains Draft/open/unmerged. The current branch comparison reports 698 commits ahead and 163 behind `development`, and GitHub reports the PR as not mergeable. Do not automatically rebase, reset, force-push, or merge; coordinator-owned drift reconciliation is required before merge readiness can be claimed.
- `development` and `main` were not modified by this checkpoint. No branch was deleted or rewritten.
- Next: finish non-Moadian implementation review, rerun the scoped SQLite/MySQL 8.4 validation on a stable exact SHA, resolve all in-scope failures, and prepare the PR for coordinator review. Do not claim 100% or merge readiness until checks and branch reconciliation are complete.


## Branch-scope hardening continuation — 2026-12-24 UTC

- Reviewed the payroll overview contract query against `PayrollAuthorization::branchScope()` and the existing branch-scoped employee query.
- Fixed a cross-branch visibility gap in `WorkspacePayrollController::index()`: a member assigned to Branch A could previously receive contract metadata for an employee in Branch A even when that specific contract explicitly belonged to Branch B. Contract rows are now restricted to the member's permitted branches; contracts with a null branch continue to inherit the already-scoped employee branch.
- Commit: `a273b84ed019e27c54bc419eac47bccdb8eb426c`.
- Validation: reviewed the exact before/after query and confirmed the update was committed on `assistant-1-compliance-operations`. No automated tests were run in this implementation stage; test deferral remains in force. A focused regression test is still required before final validation.
- Current branch head must be re-read after this checkpoint write. `development` and `main` were not targeted. No merge, rebase, reset, or force-push performed.


## Bank reconciliation concurrency hardening — 2026-12-24 UTC

- Reviewed bank import, matching, ignore/restore flows and their tenant/workspace/branch guards.
- Updated `FinancialDocumentService` so bank-account rows are locked with `lockForUpdate()` while matching, ignoring, or restoring imported bank transactions. This serializes these operations against concurrent account-branch reassignment/deactivation updates and ensures the authorization decision is made against the locked account state for the duration of the transaction.
- Import already locked the selected bank account; no behavior change was needed there.
- Commit: `24f2de28177c7ed4b618c409df93366360e6564f`.
- Tests remain intentionally deferred until implementation freeze. No test, migration, static-analysis, or CI result is claimed for this change; add concurrency regression coverage to the final validation stage.
- Branch boundaries remain unchanged: work stays on `assistant-1-compliance-operations`; `development` and `main` were not modified. No merge, rebase, reset, or force-push was performed.

### NEXT ACTION

Continue review of payroll sensitive exports and branch-scoped read models, then queue/worker recovery paths. At implementation freeze, run the focused bank concurrency and payroll branch-isolation regressions plus the complete deferred validation matrix.
