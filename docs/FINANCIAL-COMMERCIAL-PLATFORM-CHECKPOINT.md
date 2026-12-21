# Financial, Commercial, Integrations and Platform — Development Checkpoint

- Updated: 2026-12-21
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-financial-commercial-platform`
- Base branch: `development`
- Branch creation base: `abdd55484c8502d63508554e6a93f324cce50d04`
- Last implementation/test commit before this checkpoint update: `e228db2befed0277c771332bda860ed141802341`
- Current observed `development` HEAD: `a3dab0011520bb971c087a87591a3b5ed4ef7752`
- Current observed `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`
- Git comparison against current `development`: ahead 60 / behind 160; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, or PR has been performed.
- No commits or file changes have been made to `development` or `main`.

## Mission progress

Progress percentages are conservative implementation estimates, not test coverage or a claim of production readiness.

| Domain | Progress | Current state |
|---|---:|---|
| Financial platform | 22% | Effective-dated Workspace FX policy, AP/AR export adapters, immutable bank period-close snapshots and statement-vs-ledger discrepancy summaries implemented; cheque reversals, AP/AR ageing depth, report completeness and additional reconciliation workflows remain |
| Commercial operations | 8% | Existing purchase/sales draft, price-list, inventory-reservation, stock and cash-shift workflows reviewed; safe source-referenced purchase/sales draft imports added; discount ceilings, approval policy and broader reconciliation remain |
| External integrations | 18% | Existing webhook/SMS retry and recovery foundations retained; AP/AR exports and source-referenced purchase/sales draft imports added; warehouse code export and field-mapping contract documented; provider health, operational email readiness and further import resources remain |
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
- `app/Services/DataExchange/OrderDraftImportAdapter.php`
- `app/Services/DataExchange/SalesOrderDraftImportAdapter.php`
- `app/Services/DataExchange/PurchaseOrderDraftImportAdapter.php`
- `app/Services/DataExchange/WarehousesExportAdapter.php`
- `database/migrations/2026_12_21_135000_add_source_references_to_operations_orders.php`
- `tests/Feature/DataExchange/OrderDraftImportAdapterTest.php`
- `docs/integrations/order-draft-import.md`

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
- `app/Services/Operations/SharedOperationsService.php`
- `app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php`
- `app/Services/DataExchange/InventoryExportAdapter.php`
- `app/Services/DataExchange/SalesExportAdapter.php`
- `app/Services/DataExchange/PurchaseExportAdapter.php`
- `app/Services/DataExchange/ImportAdapterRegistry.php`
- `app/Providers/AppServiceProvider.php`
- This checkpoint file.

## Database and migration status

- Three new migrations exist: `2026_12_21_133000_create_financial_exchange_rates.php`, `2026_12_21_134000_create_financial_bank_reconciliation_runs.php`, and `2026_12_21_135000_add_source_references_to_operations_orders.php`.
- The order migration adds nullable Tenant/Workspace-unique external source references to sales and purchase order headers; rollback refuses while source-reference evidence exists.
- No existing schema/table is destructively changed.
- Existing ledger rows are not edited or deleted.
- Exchange-rate corrections create a new revision; prior exchange-rate rows are protected from update/delete on MySQL and SQLite.
- Financial export adapters and platform capacity metrics reuse existing tables; no migration was added for these slices.

## Tests and validation

- Added but not executed:
  - `tests/Feature/Financial/FinancialExchangeRateManagementTest.php`
  - `tests/Feature/DataExchange/FinancialDocumentExportAdapterTest.php`
  - `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`
  - `tests/Feature/DataExchange/OrderDraftImportAdapterTest.php`
- No PHP, PHPUnit, Pint, MySQL, SQLite, Node, TypeScript, browser or CI pass is claimed.
- The user requested broad tests only after all four development domains are implemented; that phase remains deferred.
- GitHub source/diff inspection only has been performed in this runtime.

## Remaining implementation — next actions

1. Financial: immutable statement/ledger period-close snapshots are now implemented. Continue with cheque clearing/return/partial settlement edge handling, AP/AR ageing/settlement reporting, cross-currency translated views and reversal audit flows.
2. Commercial: finish source-level audit of order creation, pricing/discount limits, approval policy, inventory reservation/consumption and cash shift close/reconciliation; implement only gaps not already covered by SharedOperationsService and FinancialDocumentService.
3. Integrations: purchase/sales order draft imports and their mapping/export contracts are now implemented. Continue additional import resources, webhook retry/recovery health visibility, and operational email/SMS readiness without claiming provider connectivity absent real credentials.
4. Platform: expand plan/subscription lifecycle and organization-account summaries; review tenant/workspace storage quota reporting and retention/archival policies.
5. Once implementation is complete, execute the consolidated PHPUnit, migration, authorization/isolation, concurrency, API, frontend and defensive security test matrix and record real results.
6. Keep this checkpoint current after each logical slice and commit.

## Known constraints and coordination

- This runtime has GitHub repository file/commit operations but no checked-out project, local PHP/MySQL/Node toolchain or browser; application tests cannot be run here.
- The latest observed feature HEAD is `e228db2befed0277c771332bda860ed141802341`; comparison with the latest observed `development` (`a3dab0011520bb971c087a87591a3b5ed4ef7752`) is 60 commits ahead / 160 behind. The branch has deliberately **not** been rebased or merged; do not pull those changes into this branch without explicit owner instruction.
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



## External-source purchase and sales order draft imports — 2026-12-21

- Added migration `2026_12_21_135000_add_source_references_to_operations_orders.php`. Sales and purchase order headers retain an optional `source_reference`, unique within each Tenant/Workspace and order type. Rollback refuses while any source-reference evidence remains.
- Added `OrderDraftImportAdapter`, `SalesOrderDraftImportAdapter` and `PurchaseOrderDraftImportAdapter`, registered in `ImportAdapterRegistry`.
- Mapping contract uses Workspace-local identifiers instead of database IDs: `warehouse_code`, `product_sku`, optional `party_code`, plus `source_reference`, `currency`, `quantity` and `unit_price`. Each row is validated against active records inside the exact Tenant/Workspace. Numeric values are bounded to 16 integer digits and four fractional places.
- One import row creates one single-line order **draft**; it does not post a sale, purchase receipt, inventory movement, payment, receivable/payable settlement or journal entry. Multi-row grouping into a single multi-line order is not implemented.
- Duplicate policy `skip` retains and references the prior order; duplicate policy `update` is intentionally rejected to avoid silently mutating accepted orders. Same-row retries continue to use DataImport idempotency and per-row transactional processing.
- Added `WarehousesExportAdapter`, including branch-scoped warehouse codes; `InventoryExportAdapter` also emits `warehouse_code`. Product and party exports already provide SKU and party code. Purchase and sales exports now include `source_reference` for reconciliation with the source system.
- Added `docs/integrations/order-draft-import.md` with the mapping contract, duplicate behavior, non-posting guarantees and limitations.
- Added Feature regression `tests/Feature/DataExchange/OrderDraftImportAdapterTest.php` for adapter registration, sales/purchase draft creation, mapping identifiers, duplicate skip, cross-Workspace rejection and refusal to update an existing order. Tests remain authored but unexecuted.
- Principal commits: source-reference migration `df4dd040412d10b5b6b734a79a4c032cef6d0d69`; adapter base/concrete adapters `f27596857fa2e4a53545ebc60fcba51622e1f162`, `2d4fed1b439ce1a4d6982d046345a1c1d36a7060`, `98c137a0cf9565aa0f337b571ff6f608f5e5e1d3`; registry/provider `0c112a19041b5501323545dfdf10d18304d00c43`, `e597da3937a6bbfd4d371df7e5a99f1113d61c35`; order persistence/controller `9f85abe4e896a8433952c242127c45c9fc018e1f`, `9d1f160b440ecee99ae024dc1c267d09fa8d63fa`; adapter tests/refinements `bb01d088fa6cebc95f9cdfaa5d24f298ee0ac40b`, `a2fc3088d1b201470fea14f494887b4404f8416b`, `b68fdf195b499056093869567f370d457737e1c4`, `a848a336caaf9a3d0e62cfa222d0c17558dbf951`, `193cc141ccd9001c9d0be3b17c502cd65beaad92`, `5e54b0e801378ee80f07f126a89d4831015686da`; inventory/warehouse exports `a2be250a04c99d28db52ccabc4fc005b507224a1`, `afb1198793bb26b80feb9d50ba49ce2013bb6b35`, `0946f625ae7dee54d73bf9afca6bdc8dd0dec3a1`, `e228db2befed0277c771332bda860ed141802341`; integration contract doc `14136884e9a36abdd36cfc76c7635bd85ddd1fde`.
- Current feature HEAD: `e228db2befed0277c771332bda860ed141802341`; latest observed development: `a3dab0011520bb971c087a87591a3b5ed4ef7752`; main: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison with development: 60 ahead / 160 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge, rebase, cherry-pick, PR merge or protected-branch changes.
- PHPUnit, Pint, static analysis, migrations, TypeScript/build, API, concurrency, security and browser/WAMP checks have not been executed; they remain deferred to the final consolidated validation stage.

