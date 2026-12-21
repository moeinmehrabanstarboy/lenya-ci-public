# Financial, Commercial, Integrations and Platform — Development Checkpoint

- Updated: 2026-12-21
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-financial-commercial-platform`
- Base branch: `development`
- Branch creation base: `abdd55484c8502d63508554e6a93f324cce50d04`
- Last implementation/test commit before this checkpoint update: `f9af69394587a1b409758a301367c16259eeff48`
- Current observed `development` HEAD: `f7970193375a4309a707ed258de8392f9e247805`
- Current observed `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`
- Git comparison against current `development`: ahead 28 / behind 5.
- No merge, rebase, cherry-pick, or PR has been performed.
- No commits or file changes have been made to `development` or `main`.

## Mission progress

Progress percentages are conservative implementation estimates, not test coverage or a claim of production readiness.

| Domain | Progress | Current state |
|---|---:|---|
| Financial platform | 18% | Existing bank reconciliation/report/ledger and cheque workflows inventoried; effective-dated workspace FX policy and financial document rate resolver added; further reconciliation, reporting and reversal review remains |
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

1. Financial: inspect and complete bank reconciliation discrepancy explanations/history and statement totals, cheque clearing/return/partial settlement, AP/AR ageing/settlement, cross-currency reports and reversal audit flows.
2. Commercial: finish source-level audit of order creation, pricing/discount limits, approval policy, inventory reservation/consumption and cash shift close/reconciliation; implement only gaps not already covered by SharedOperationsService and FinancialDocumentService.
3. Integrations: complete missing data import adapters and mapping contracts, verify webhook retry/recovery scheduling and health reporting, and document email/SMS operational readiness without claiming provider connectivity absent real credentials.
4. Platform: expand plan/subscription lifecycle and organization-account summaries; review tenant/workspace storage quota reporting and retention/archival policies.
5. Once implementation is complete, execute the consolidated PHPUnit, migration, authorization/isolation, concurrency, API, frontend and defensive security test matrix and record real results.
6. Keep this checkpoint current after each logical slice and commit.

## Known constraints and coordination

- This runtime has GitHub repository file/commit operations but no checked-out project, local PHP/MySQL/Node toolchain or browser; application tests cannot be run here.
- The feature branch is currently 5 commits behind the latest `development` and 28 commits ahead. Parallel work has advanced `development` since the branch was created. The branch has deliberately **not** been rebased or merged; do not pull those changes into this branch without explicit owner instruction.
- `main` remains untouched.
- No PR exists and no merge has been performed.
- FX source labels are operator-declared metadata only. No live rate provider is connected.
- Email/SMS/webhook providers are not reported as live-connected unless configuration, credentials and a provider test establish that fact.
