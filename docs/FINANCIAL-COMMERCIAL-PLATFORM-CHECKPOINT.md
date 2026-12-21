# Financial, Commercial, Integrations and Platform — Development Checkpoint

- Updated: 2026-12-21
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-financial-commercial-platform`
- Base branch: `development`
- Branch creation base: `abdd55484c8502d63508554e6a93f324cce50d04`
- Last implementation/test commit before this checkpoint update: `4f2a15df41752209361fa4f7faedb1d4cf8b77d6`
- Current observed `development` HEAD: `04a83d78c4ebfdc5565c5422987aab166c6bd98c`
- Current observed `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`
- Git comparison against current `development`: ahead 37 / behind 148; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, or PR has been performed.
- No commits or file changes have been made to `development` or `main`.

## Mission progress

Progress percentages are conservative implementation estimates, not test coverage or a claim of production readiness.

| Domain | Progress | Current state |
|---|---:|---|
| Financial platform | 22% | Effective-dated Workspace FX policy, AP/AR export adapters, immutable bank period-close snapshots and statement-vs-ledger discrepancy summaries implemented; cheque reversals, AP/AR ageing depth, report completeness and additional reconciliation workflows remain |
| Commercial operations | 5% | Existing SharedOperationsService, cash-shift and inventory workflows inspected; discount approvals, pricing policy and complete commercial coverage still need implementation review |
| External integrations | 12% | Existing webhook/SMS, data exchange and delivery recovery foundations inspected; payables/receivables export adapters added; financial imports, email readiness and integration-health reporting remain |
| Platform management | 15% | Existing subscription/entitlement/storage systems inspected; platform-admin capacity metrics for subscriptions, workspace memberships and tenant storage added; lifecycle and broader reporting remain |

## Implemented

### Workspace exchange-rate policy

- Added migration `2026_12_21_133000_create_financial_exchange_rates.php`: tenant/workspace-scoped currency pairs, exact decimal rate, effective date, optional expiry, revision, stated source, recorder identity, and MySQL/SQLite append-only update/delete guards.
- Added `ManageWorkspaceExchangeRates`: tenant/workspace membership, finance-management authorization, workspace-wide-only mutation, positive decimal validation, date validation, revision sequencing under a workspace lock, and audit event recording.
- Added `ResolveFinancialExchangeRate`: selects the latest applicable rate for the exact tenant/workspace and currency pair on or before the requested date, excluding expired records.
- Connected missing-rate fallback in `FinancialDocumentService`. Payable posting uses the payable issue date; remaining existing payment/sale flows use the organization's current date when no explicit conversion rate is supplied. Explicit document-level rates remain supported for backward compatibility.
- Added `WorkspaceExchangeRateController`, GET/POST routes guarded by the finance module middleware, and the RTL page `resources/js/pages/workspaces/exchange-rates/index.tsx`.
- Added a navigation link from financial analytics.
- Extended `RecordAuditEvent` with an explicitly scoped `financial.exchange_rate.recorded` subject/event and strict metadata validation.
- Documented rate direction, effective dates, immutable revisions, manual references and the absence of live provider verification in `docs/payments.md`.

### Financial document exports

- Added `FinancialPayablesExportAdapter` and `FinancialReceivablesExportAdapter` to the shared ExportAdapter registry.
- Exports contain document number, counterparty, status, issue/due dates, currency, total/settled/remaining amounts, recorded base total and exchange rate, and branch name.
- Queries are tenant/workspace scoped and respect allowed branch IDs, date, status and search filters.
- Both adapters require `finance.view`; export history is hidden from users without the finance permission.
- Added registry coverage in `FinancialDocumentExportAdapterTest`.

### Platform administration capacity signals

- Added `PlatformAdminCapacityMetrics`, used only by the platform-admin dashboard protected by `EnsureGrowthPlatformAdmin`.
- Reports effective active subscriptions, scheduled cancellations, past-due/suspended/canceled/expired statuses, active Workspace memberships, and aggregate tenant storage consumption.
- Storage figures use persisted `tenant_storage_files` rows in `stored` and `reserved` state and the existing plan/tenant quota definitions. The report does not expose tenant names, file paths, secrets, or contents.
- Added subscription, storage and Workspace-membership metrics to the platform-admin dashboard UI.
- Added `PlatformAdminCapacityMetricsTest` for stored/reserved usage and over-quota calculations.

## Files created

- `app/Services/Financial/ManageWorkspaceExchangeRates.php`
- `app/Services/Financial/ResolveFinancialExchangeRate.php`
- `app/Http/Controllers/Workspaces/WorkspaceExchangeRateController.php`
- `resources/js/pages/workspaces/exchange-rates/index.tsx`
- `database/migrations/2026_12_21_133000_create_financial_exchange_rates.php`
- `app/Services/DataExchange/FinancialPayablesExportAdapter.php`
- `app/Services/DataExchange/FinancialReceivablesExportAdapter.php`
- `tests/Feature/Financial/FinancialExchangeRateManagementTest.php`
- `tests/Feature/DataExchange/FinancialDocumentExportAdapterTest.php`
- `app/Services/PlatformAdmin/PlatformAdminCapacityMetrics.php`
- `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`

## Existing files changed

- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- `docs/payments.md`
- `app/Services/Financial/FinancialDocumentService.php`
- `app/Services/Audit/RecordAuditEvent.php`
- `routes/advanced-finance.php`
- `resources/js/pages/workspaces/financial-analytics/index.tsx`
- `app/Providers/AppServiceProvider.php`
- `app/Services/DataExchange/DataExportService.php`
- `app/Http/Controllers/PlatformAdmin/PlatformAdminDashboardController.php`
- `resources/js/pages/admin/dashboard.tsx`
- This checkpoint file.

## Database and migration status

- One new migration exists: `2026_12_21_133000_create_financial_exchange_rates.php`.
- No existing schema/table is destructively changed.
- Existing ledger rows are not edited or deleted.
- Exchange-rate corrections create a new revision; prior exchange-rate rows are protected from update/delete on MySQL and SQLite.
- Financial export adapters and platform capacity metrics reuse existing tables; no migration was added for these slices.

## Tests and validation

- Added but not executed:
  - `tests/Feature/Financial/FinancialExchangeRateManagementTest.php`
  - `tests/Feature/DataExchange/FinancialDocumentExportAdapterTest.php`
  - `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`
- No PHP, PHPUnit, Pint, MySQL, SQLite, Node, TypeScript, browser or CI pass is claimed.
- The user requested broad tests only after all four development domains are implemented; that phase remains deferred.
- GitHub source/diff inspection only has been performed in this runtime.

## Remaining implementation — next actions

1. Financial: immutable statement/ledger period-close snapshots are now implemented. Continue with cheque clearing/return/partial settlement edge handling, AP/AR ageing/settlement reporting, cross-currency translated views and reversal audit flows.
2. Commercial: finish source-level audit of order creation, pricing/discount limits, approval policy, inventory reservation/consumption and cash shift close/reconciliation; implement only gaps not already covered by SharedOperationsService and FinancialDocumentService.
3. Integrations: complete missing data import adapters and mapping contracts, verify webhook retry/recovery scheduling and health reporting, and document email/SMS operational readiness without claiming provider connectivity absent real credentials.
4. Platform: expand plan/subscription lifecycle and organization-account summaries; review tenant/workspace storage quota reporting and retention/archival policies.
5. Once implementation is complete, execute the consolidated PHPUnit, migration, authorization/isolation, concurrency, API, frontend and defensive security test matrix and record real results.
6. Keep this checkpoint current after each logical slice and commit.

## Known constraints and coordination

- This runtime has GitHub repository file/commit operations but no checked-out project, local PHP/MySQL/Node toolchain or browser; application tests cannot be run here.
- The latest observed feature HEAD is `4f2a15df41752209361fa4f7faedb1d4cf8b77d6`; comparison with the latest observed `development` (`04a83d78c4ebfdc5565c5422987aab166c6bd98c`) is 37 commits ahead / 148 behind. The branch has deliberately **not** been rebased or merged; do not pull those changes into this branch without explicit owner instruction.
- `main` remains untouched.
- No PR exists and no merge has been performed.
- FX source labels are operator-declared metadata only. No live rate provider is connected.
- Email/SMS/webhook providers are not reported as live-connected unless configuration, credentials and a provider test establish that fact.


## Bank statement and ledger period close — 2026-12-21

- Implementation commits: migration `d146d184e3fdac514a6b94392e2eec4d5f9668e0`; service calculation and immutable snapshot `cdb0c24821ab747fbae24406106277bbf26ca2a0`; controller `cbced80c0c92fc03bbb1fff2eb253847217eb782`; route `34c7399a48431cf7b985f8cd6fdc56785f33ac82`; RTL UI and period history `bbc7103781a904e95e9007a83d2c2ac66d29551e`; feature tests `31c3555a7779726061241b07196735e3da4f37dd); overlapping period guard `07e5b3c0019792495405c8e0242bdfe4530ad8b8`; overlapping-period regression `4f2a15df41752209361fa4f7faedb1d4cf8b77d6`.
- Added migration: `database/migrations/2026_12_21_134000_create_financial_bank_reconciliation_runs.php`.
- Added test file: `tests/Feature/Financial/BankReconciliationPeriodCloseTest.php`.
- Each closed run snapshots the account, branch, currency, period, opening statement balance, imported statement movement, calculated statement close, supplied close, statement difference, ledger close, ledger difference, total/matched/unmatched/ignored counts, actor, explanation, idempotency hash and close timestamp.
- A discrepancy reason is mandatory when the statement close differs from opening plus imported movement, when statement close differs from the ledger close, or when any unmatched/ignored row exists. A run is labelled `closed_balanced` only when all these checks pass.
- The ledger closing calculation is scoped to the account and permitted branch and uses the organization's timezone. AP/AR payment and reversal entries use actual bank-account-currency amounts when they differ from the document currency.
- Closed snapshots are immutable in SQLite/MySQL. Overlapping account periods are rejected; same-key/same-payload requests replay the existing run; same-key/different-payload requests fail.
- Tests are authored but not executed, by the requested end-of-mission test sequence. No passing result is claimed.
- Latest feature HEAD at this checkpoint update: `4f2a15df41752209361fa4f7faedb1d4cf8b77d6`. Latest observed `development`: `04a83d78c4ebfdc5565c5422987aab166c6bd98c`. Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison against development: 37 ahead / 148 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase, merge, cherry-pick or PR creation was performed. `main` and `development` were not modified by this work.

