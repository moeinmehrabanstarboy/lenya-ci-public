# Financial, Commercial, Integrations and Platform — Development Checkpoint

- Updated: 2026-12-29
- Repository: `https://github.com/moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-financial-commercial-platform`
- Intended base branch: `development`
- Branch creation base: `abdd55484c8502d63508554e6a93f324cce50d04`
- Latest application/test implementation commit: `1b80ee0d3564c84a0055cba8d361222cb5d8b1cc` (AP/AR concurrency and reversal-evidence regressions, with branch payment retry fixture correction).
- Latest branch HEAD before this checkpoint update: `1b80ee0d3564c84a0055cba8d361222cb5d8b1cc`.
- Current observed `development` HEAD: `1bdb40f769169109ce6d9c141a4af888b702b05b`.
- Current observed `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs `development` at this snapshot: **1827 ahead / 1793 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains open and unmerged, currently targets `main` rather than the intended `development`; no retarget or merge has been performed.
- No commit, push or file change has been made to `development` or `main`.
- No merge, rebase, cherry-pick or force-push has been performed.

## Latest verified status — 2026-12-26

- Repository: `moeinmehrabanstarboy/lenya-ci-public`; active branch: `feature/lenya-financial-commercial-platform`; latest implementation HEAD: `ad2ee2e4e94b43c26bf18d3f285815ca79dd3461`.
- Current `development` HEAD at verification: `7afbe548b7a334da3656e74c33e969d4cf385331`; current `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison against current `development`: **1,582 commits ahead / 1,454 behind**, status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`; GitHub comparison reports 300 changed files. No merge/rebase/cherry-pick/PR has been performed; neither protected branch was changed.
- Latest exact-HEAD CI for `ad2ee2e4`: Security Audit **success** (run `51959869015`); SQLite Tests workflow `51959868994` is queued/in progress at PHP setup (no test result available yet); MySQL 8.4 workflow `51959869027` has completed dependency installation and migrations successfully and is running the full Laravel suite. No current-HEAD PHPUnit/MySQL pass is claimed yet.
- A previous MySQL run was cancelled during the initial full migration. Its rollback/reapply then encountered the partially created `platform_missions` table. This is treated as an interrupted-run artefact, not as a valid clean migration pass or a confirmed fresh-install defect; the current exact-HEAD MySQL run completed the initial migrations and is now in PHPUnit.
- Latest implementation addition: platform-admin queue telemetry now follows configured database queue/failed-job connections and table names, validates table identifiers, checks configured connection names before opening them, and fails closed to unavailable/null metrics on schema/query errors. It exposes counts and timestamps only; job payloads, exception bodies, UUIDs, IDs and tenant metadata are not returned. Tests cover custom tables and unavailable connection names.
- Conservative implementation estimates: Financial **97%**, Commercial **68%**, Integrations **92%**, Platform **42%**, Overall **75%**. These are engineering estimates, not test coverage or production/merge readiness.
- Remaining: obtain full exact-HEAD SQLite and MySQL results including migration rollback/reapply; confirm the MySQL-only procurement budget concurrency regression; finish remaining cash/POS/supplier/channel settlement cases; validate external Providers only with official API/Sandbox credentials; owner/legal retention, production restore/RPO/RTO and support/SLA decisions remain owner-gated.
- Next action: fix only reproduced exact-HEAD failures, complete cross-engine and frontend/API/build validation, then re-check branch divergence. Keep `main` and `development` untouched and do not merge without explicit permission.

## Mission progress

Progress percentages are conservative implementation estimates, not test coverage or a claim of production readiness.

| Domain | Progress | Current state |
|---|---:|---|
| Financial platform | 97% | Bank reconciliation now covers direct, multi-document, customer/supplier refund and reversal flows; FX account-balance snapshots are reversal-aware. Commerce settlement evidence imports, exact decimal checks, order/credit-note/refund/bank links and read-only reports now tie provider payouts to the bank without duplicate ledger posting. Remaining: local/statutory accounting policy and legacy FX reporting edge cases |
| Commercial operations | 68% | Sales, purchase, returns, WAC and source-reference flows are implemented; immutable commerce settlement batches now reconcile source-order sales/refunds and exact net payouts against bank rows, with idempotent imports and branch restrictions. Remaining: broader cash/POS/supplier/channel settlement matrix and final concurrency suite |
| External integrations | 92% | Commerce and reservation workers use tenant-scoped encrypted credentials; health probes fail closed without credentials; reservation payload integrity is verified; `settlements.pull` hands normalized batches to the financial evidence service. Remaining: concrete Provider adapters, verified Sandbox/live delivery and alerting |
| Platform management | 42% | Subscription/Workspace quotas, archive lifecycle, privacy-safe capacity/retention telemetry, recovery controls and synthetic MySQL backup rehearsal are implemented. Remaining: owner/legal retention decisions, production restore/RPO/RTO evidence and support/SLA policy |
| **Overall** | **75%** | Weighted implementation estimate across the four mission areas; not a test pass, production-readiness claim or merge approval |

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
- `app/Services/Integrations/WorkspaceIntegrationHealthService.php`
- `app/Http/Controllers/Workspaces/WorkspaceIntegrationHealthController.php`
- `routes/integration-health.php`
- `resources/js/pages/workspaces/integrations/health.tsx`
- `tests/Feature/Integrations/WorkspaceIntegrationHealthTest.php`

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
- `routes/web.php`
- `resources/js/pages/workspaces/webhooks/index.tsx`
- `resources/js/pages/workspaces/sms/index.tsx`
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
  - `tests/Feature/Integrations/WorkspaceIntegrationHealthTest.php`
- No PHP, PHPUnit, Pint, MySQL, SQLite, Node, TypeScript, browser or CI pass is claimed.
- The user requested broad tests only after all four development domains are implemented; that phase remains deferred.
- GitHub source/diff inspection only has been performed in this runtime.

## Remaining implementation — next actions

1. Financial: general accounting-period closure and ledger/reversal guards are now implemented with immutable per-currency snapshots; continue bank/cheque edge cases, legacy FX migration strategy and currency-safe/statutory reporting policy. Do not activate depreciation, revaluation, impairment or disposal journal formulas without approved accounting policy.
2. Commercial: policy, stock locking, margin controls, returns and cash-shift ledger snapshots exist. MySQL concurrency regressions now cover sale posting, purchase receipt, exact sale/purchase-return replay, cash movement versus shift close, payable payment versus cash-shift close and payable payment versus accounting-period close. Continue the cross-module reconciliation matrix for sale/POS receivable and COGS, purchase receipt/payable, supplier refund and cash-shift count/ledger consistency.
3. Integrations: Stripe duplicate-event acknowledgement now requires a durable `processed_at` marker; pre-existing incomplete records remain retryable after DB errors. Continue only provider contracts with verifiable official specifications and genuine sandbox/configuration evidence. OTA/marketplace adapters and live email/SMS delivery verification remain unimplemented/unverified; current mailer checks report configuration only.
4. Platform: subscription lifecycle/capacity, storage quotas, archive lifecycle, Growth retention observability and aggregate payment/Webhook health are present. Complete the isolated backup/restore rehearsal and finalize retention/archival decisions only with approved legal/product policy.
5. After implementation is complete, run the consolidated PHPUnit/Pest, PHP lint/format, migration, MySQL 8.4 + SQLite, authorization/tenant isolation, concurrency, API, TypeScript/frontend build, browser and defensive-security matrix; record actual results and resolve every failure.
6. Before requesting merge approval, refresh and review the large divergence against current `development`; do not rebase, merge, cherry-pick or create a PR without explicit owner approval.

## Known constraints and coordination

- This runtime has GitHub repository file/commit operations but no checked-out project, local PHP/MySQL/Node toolchain or browser; application tests cannot be run here.
- The latest observed feature HEAD is `72f9f23373033ce4385a34b44489baad9c010d40`; comparison with the latest observed `development` (`3de7b7a0db2b9ff52c42d961b1594a646e9c93ea`) is 73 commits ahead / 172 behind. The branch has deliberately **not** been rebased or merged; do not pull those changes into this branch without explicit owner instruction.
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
- The new integration-health regression is authored, not executed. PHPUnit, Pint, static analysis, migrations, TypeScript/build, API, concurrency, security and browser/WAMP checks have not been executed; they remain deferred to the final consolidated validation stage.



## Workspace integration health visibility — 2026-12-21

- Added `WorkspaceIntegrationHealthService`, `WorkspaceIntegrationHealthController`, `routes/integration-health.php` and the RTL page `resources/js/pages/workspaces/integrations/health.tsx`. The route is registered through `routes/web.php`; Webhook and SMS management pages link to the dashboard.
- Uses the existing Workspace-scoped `WebhookService::assistantDeliveryStatusSummary` and `SmsService::assistantDeliveryStatusSummary` methods as authorization and recent-status boundaries. Additional queue queries are explicitly filtered by the current tenant and Workspace.
- Reports active/inactive Webhook endpoints, the last success among active endpoints, host allowlist presence/count, 30-day delivery counts and queue rows awaiting/requiring retry, queued for more than 15 minutes or stuck in sending for more than 15 minutes.
- Reports SMS Environment setting presence (enabled state, provider name, API-key presence and exact HTTPS host allowlist validation without exposing values), Workspace enablement, transactional/marketing flags, sender presence, daily quota, 30-day status counts and queue rows stale for the existing 15-minute/80-minute recovery thresholds.
- Reports email mailer/transport and configuration presence for configured SMTP, Sendmail, SES, Postmark or Resend transports. The default `log`/`array` transports are clearly identified as non-delivery transports. No probe email is sent.
- Scheduler cadence is shown as declared in Laravel (`integrations:recover-stuck-deliveries`, every 15 minutes); actual Scheduler and Queue Worker runtime remain explicitly unverified.
- The page and service do not expose provider API keys, Webhook URLs/secrets, message recipients, SMS bodies or raw provider errors. SMS and email delivery verification remain false unless a future real provider test records evidence; current work does not claim live connectivity.
- Added `tests/Feature/Integrations/WorkspaceIntegrationHealthTest.php` for Workspace-scoped queue counts, stale status handling, configuration checks, and sensitive-field omission. It also distinguishes configured mail/SMS transports from verified delivery. Test remains authored but unexecuted.
- Implementation commits: service `6ffcdad060ba7e4f5e8d46dca6a5a2cea4a54dec`; controller `092d844a9e5076479b40da6a780509d0d9fdb0ed`; route `cbee928dfee1b6f6d181f1821d49e7cfff78ca20`; route registration `e9dadf59522678435d06b95188aaf26458b31404`; health UI `cee40bd24d6aa294a98d722ff63de2bc6515f981`; active-endpoint status correction `2e6cf03534988e608fc4a8371f95ff103024cce5`; Webhook/SMS navigation links `cda006944e29d62062de05f5783e5ad50e1e8f7d`, `71e3813c2fe7abb72c64940112e35c7abf504a65`; regression test `ddd5c4248dbf50a01074023f342526669e337bcc`; SMS sender/daily-quota UI and test `ce992abfc488b70a125db7003e599ef920a47405`, `2f698da021ce20ed172c54b5eddcd9c02351375a`; mail/SMS verification boundary regression `72f9f23373033ce4385a34b44489baad9c010d40`.
- Current feature HEAD at this checkpoint update: `72f9f23373033ce4385a34b44489baad9c010d40`; observed `development`: `3de7b7a0db2b9ff52c42d961b1594a646e9c93ea`; `main`: `0339f608ea3055254128e7008210a1311838a14d`. Compare: 73 ahead / 172 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge, rebase, cherry-pick, PR or protected-branch change was performed.
- No tests, migrations, formatter, static analysis, frontend build, browser check or local deployment were run.



## Current continuation — AP/AR ageing and cash-shift reconciliation — 2026-12-21

### AP/AR ageing summaries

- Updated `app/Services/Financial/FinancialDocumentService.php` with a shared SQL aggregation for outstanding payables and receivables. The report uses the organization's local date and buckets balances into not-due, 1–30, 31–60, 61–90 and over-90-day groups.
- Local values remain separate by document currency. Base-currency values use the immutable `base_total` document snapshot less non-reversed payment `base_amount` snapshots; the service does not revalue historic documents using today's FX rate.
- Missing historical base snapshots are counted and shown as a warning rather than fabricated. Branch filtering and payroll-specific branch visibility are preserved for payables.
- Added the ageing summary to `resources/js/pages/workspaces/financial-payables/index.tsx` and `resources/js/pages/workspaces/financial-receivables/index.tsx`.

### Cash-shift ledger reconciliation

- Added `database/migrations/2026_12_21_141000_add_cash_shift_reconciliation_snapshots.php` with nullable closing currency, expected closing amount, counted-vs-expected difference and discrepancy reason. Existing shift history is retained; historical rows are not backfilled with invented values.
- `SharedOperationsService::openShift` now accepts only active cash accounts in the Workspace base currency and enforces the organization's currency precision without silent rounding.
- `SharedOperationsService::closeShift` locks the shift/account and mapped chart account, calculates expected closing cash from the opening float plus debit-minus-credit movements in the same account, currency, branch and shift creation-time window, then stores a closing snapshot.
- The difference is counted cash minus expected ledger cash. Any non-zero difference requires a 10–500 character reason. Audit metadata records opening, expected, counted, difference, currency and reason. A closed shift cannot be re-closed or have its snapshot overwritten.
- Controller validation and the Operations UI now carry the discrepancy reason and show counted, expected and variance values in shift history. The shift-opening selector is restricted to cash accounts in the Workspace base currency.
- Foreign-currency cash shifts are intentionally not offered in this reconciliation flow because the advanced journal stores cash-account chart balances in organization base currency; mixing those base amounts with foreign cash counts would create a false reconciliation. Foreign-currency account settlement remains in the financial modules and needs a currency-aware cash drawer ledger before it can be safely enabled.

### Files changed in this continuation

- Updated: `app/Services/Financial/FinancialDocumentService.php`
- Updated: `resources/js/pages/workspaces/financial-payables/index.tsx`
- Updated: `resources/js/pages/workspaces/financial-receivables/index.tsx`
- Created: `database/migrations/2026_12_21_141000_add_cash_shift_reconciliation_snapshots.php`
- Updated: `app/Services/Operations/SharedOperationsService.php`
- Updated: `app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php`
- Updated: `resources/js/components/workspaces/operations/operations-live-page.tsx`
- Updated: this checkpoint.

### Commits in this continuation

- AP/AR ageing service: `1eb95f77b11068c7837963633da4c9a3cbcd8ca6`
- Payables ageing UI: `7fe8f12185b9b4684198c1a16f25b60953b01fc0`
- Receivables ageing UI: `3ed41dfb949089deeed32c50b384518d7c05020a`
- Cash-shift reconciliation migration: `f319834e1d96d2b0c69b3c31888209b3a801bf21`
- Cash-shift service: `add73a26559d1cca87c316318bb87e773240c131`
- Controller validation: `7ea19312b0c9951188db555a7b1938f2947eef51`
- Initial cash-shift UI: `1ad097a9389a0475133d1857a18a516328150d93`
- Cash account/currency selector correction: `e524a9d612c304269d5fead4a2c67c94dd39a864`
- Discrepancy reason UI placement correction: `a79d4497ca12e59d79526c90ca9fc960a282dd5f`

### Validation state and remaining risks

- No PHPUnit/Pest, PHP lint, Pint, database migration, TypeScript, frontend build, browser, concurrency or security test has been executed for these new changes. The consolidated test phase remains deferred until the four mission domains are developed.
- GitHub file reads and source-level review were performed. This runtime does not provide a checked-out project or local PHP/MySQL/Node runtime.
- Required regression coverage for AP/AR ageing buckets, reversed-payment exclusion, foreign-currency base snapshots, branch/payroll isolation, cash expected-balance calculation, discrepancy-reason enforcement, account currency restriction and concurrent ledger writes remains pending for the final test stage.
- Current feature HEAD before this checkpoint commit: `d8a0fe63d7c8448fe8a4bb3fe0ce64645fc46a8a`.
- Current observed `development`: `59b61fcf7a35dbc86ad57e7b36f9bbbfa68faae8`; current observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Current compare against `development`: 98 commits ahead / 257 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Existing mission-branch history and all other assistant changes remain untouched; no rebase, merge, cherry-pick, PR, push to `development` or change to `main` was performed.
- Next implementation: finish financial cheque lifecycle/reversal edge cases and reporting gaps; then continue commercial stock/order concurrency, integration coverage, and platform lifecycle/retention. Run the entire end-stage test matrix only after implementation across all four domains is complete.


## AP/AR ageing FX carrying-value correction — 2026-12-21

- Source review of `payPayable` and `receiveReceivable` confirmed that payment `base_amount` records the bank/cash value at the settlement rate and can include realized FX gains/losses. It is not the carrying amount removed from the original AP/AR document.
- Replaced the initial ageing query's subtraction of summed payment `base_amount` with a chunked, tenant/workspace-scoped traversal of outstanding documents. Local balances use current document settled amounts; foreign-currency base balances use the unpaid local amount multiplied through the immutable original document exchange-rate snapshot and the organization's currency precision/rounding policy.
- Base-currency documents use their local remaining balance directly. Legacy foreign-currency rows without a valid positive `base_total` and exchange-rate snapshot remain visible in local currency and increment an explicit missing-base-snapshot warning; no current rate is fabricated.
- This keeps realized payment FX differences out of the remaining document carrying value and preserves the original issue-date valuation.
- Updated both AP and AR report descriptions to explain the historical-rate basis.

### Files and commits

- Updated `app/Services/Financial/FinancialDocumentService.php` — `ca25f7d2de72c9aa668b61192d11d6fe45156bcc`.
- Updated `resources/js/pages/workspaces/financial-payables/index.tsx` — `4255d4663f787eece4d2c4f10f6b6adeef7970e8`.
- Updated `resources/js/pages/workspaces/financial-receivables/index.tsx` — `d8a0fe63d7c8448fe8a4bb3fe0ce64645fc46a8a`.

### Cheque lifecycle source review

- Reviewed cheque registration, status transitions, one-/multi-document settlement, settlement reversal, allocation/reversal immutable tables, branch/payroll scope enforcement, same-currency allocation guards, cheque settlement account currency rules and audit/event records.
- Existing code already restricts manual status transitions from bypassing the accounting settlement step; the transition table does not permit direct `cleared` status. No redundant rewrite was made.
- Required final tests include repeated settlement and reversal, partial and multi-document allocation sums, same-branch/currency checks, payroll access isolation, re-settlement sequence increments, payment idempotency and rollback of all allocations when any payment fails.

### Validation and current refs

- No automated tests or local runtime validation were performed. The entire requested test matrix remains deferred until the four domains are developed.
- Latest feature implementation HEAD before this checkpoint update: `6c6fb7ed2d54cf92d7d24cf440fab69529deb732`.
- Observed `development`: `068f4232bb70515b52580d3080e217dbf28adb80`; observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature is 103 commits ahead / 262 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch has been changed; no rebase, merge, cherry-pick, or PR has been made.
- Next: complete financial report and cheque reconciliation gaps, then continue commercial concurrency/pricing, integration adapters/recovery and platform subscription/retention lifecycle.



## Commercial guard and concurrent reservation hardening — 2026-12-21

- `SharedOperationsService::cashMovement` now validates `direction` and `reason` at the service boundary (not only in the HTTP controller), canonicalizes the reason, and rejects unsupported directions or oversized/non-text descriptions before posting.
- The same service flow already added in the preceding commit locks the active cash account, verifies the linked cash account is base-currency and branch-compatible with the shift, and normalizes/rejects cash movement amounts outside organization currency precision.
- `StoreCatalogExtensionService::reserveSaleOrder` now requires the linked warehouse to be active and locks product rows while validating that the requested order contains no inventory-tracked service items. This serializes reservation checks against concurrent product deactivation and catalog updates.
- `SharedOperationsService::approveSaleOrderDiscount` now prevents the order creator from approving their own discounted order at either approval level. Level two additionally remains finance-manage-only and requires a different approver from level one. Approval rows remain immutable and unique per order/level.
- Relevant routes already existed under `routes/store-catalog.php`; controller validation, branch membership context, tenant/workspace filters and reservation idempotency/event records were reviewed. No duplicate routes or service rewrite was added.

### Additional files and commits

- Updated `app/Services/Operations/SharedOperationsService.php` — `eb7fbcfce8dd2449fb2972da959474d00c13acf8`.
- Updated `app/Services/Operations/StoreCatalogExtensionService.php` — `f12412707ec3cf4db3f3afacd03b039a2a7dcd10`.
- Updated `app/Services/Operations/SharedOperationsService.php` — `6c6fb7ed2d54cf92d7d24cf440fab69529deb732`.

### Validation status

- Static source review only. Automated tests, migrations, PHP lint, frontend typecheck/build, race-condition tests and end-to-end flows have not been executed. Keep them in the final consolidated test stage.
- Required regression coverage includes product deactivation racing reservation, reservation replay with changed payload, simultaneous reservations against one stock balance, creator self-approval rejection, distinct level-two approval, service-level invalid cash direction/reason, currency/precision mismatch, and cash movement vs shift closing.
- Latest implementation HEAD before this checkpoint update: `6c6fb7ed2d54cf92d7d24cf440fab69529deb732`.
- Current observed refs at checkpoint: feature `6c6fb7ed2d54cf92d7d24cf440fab69529deb732`, development `068f4232bb70515b52580d3080e217dbf28adb80`, main `0339f608ea3055254128e7008210a1311838a14d`.
- Compare: 103 commits ahead / 262 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- Next: inspect and close any remaining financial reporting/reconciliation gaps, then expand integration recovery/import/export adapters and subscription/retention lifecycle.



## Bank posting freeze, integrations and platform retention — 2026-12-21

### Immutable bank reconciliation period guard

- The bank statement importer rejects a genuinely new imported fingerprint when its transaction date is inside an immutable closed reconciliation period. An exact previously imported fingerprint remains an idempotent duplicate and is skipped without changing the snapshot.
- The period-close service locks the bank account and imported statement rows while calculating immutable statement and ledger snapshots. New journal postings must acquire the same linked `financial_accounts` row locks before posting, in ascending account ID order.
- Added `AssertBankAccountingPeriodOpen`, called from both `RecordFinancialTransaction` and `PostFinancialJournalEntry`. It converts UTC `occurred_at` to the Workspace timezone and rejects new bank-account journal entries backdated into any closed period.
- Advanced journal posting locks mapped financial accounts before chart-account mapping rows, verifies mappings remain stable, checks linked account activity/branch/currency, and then checks the immutable closed-period guard. The lock order is aligned with the legacy financial transaction and reconciliation flows.
- This closes the gap where a ledger transaction could otherwise be added after a bank statement period was closed and silently make the historical ledger comparison stale.
- New helper: `app/Services/Financial/AssertBankAccountingPeriodOpen.php`.
- Updated: `app/Services/Financial/RecordFinancialTransaction.php` and `app/Services/Financial/PostFinancialJournalEntry.php`.
- Commits: `e4fef0ae982bb6bef7942a0f2d55c4a79a5f9ce6`, `8d6ca377a765bde362ac5fc6a6eb19366643b4ee`, `55e127c8abde85de748e9b350cc2394083e3ff03`, `061d11d87d7202977044dfa3368cd0cc36c16c89`.

### External integration readiness

- Added `docs/integrations/hospitality-channel-provider-contract.md`. It specifies Provider-neutral mapping for Property/Workspace/Branch, Room Type, Rate Plan, availability, reservation, stay/folio, deposits, cancellations, idempotency, Inbox/Outbox, webhook signatures, retry, conflict handling and security boundaries.
- The document explicitly states that a live OTA/Channel Manager or Marketplace connection is not implemented or verified. There is no Provider-specific adapter, external reservation mapping table, OTA Inbox/Outbox schema, Sandbox contract or credentials. A Provider and its approved test contract are prerequisites before live integration work can be completed.
- Existing adapters remain draft/import/export flows; current sales order draft import is one draft per source row and is not a full multi-line Marketplace order/settlement integration.
- Existing Webhook/SMS/DataImport recovery command `integrations:recover-stuck-deliveries` was verified; no duplicate recovery command was added.

### Platform capacity and data retention

- Added base-plan business Workspace capacity reporting to `PlatformAdminCapacityMetrics` and `resources/js/pages/admin/dashboard.tsx`, grouped by plan with over-quota and unconfigured counts. The report intentionally excludes temporary entitlement reward grants and is labelled a base-plan baseline, not a live Workspace write ACL.
- Added `PruneGrowthTrackingEvents` and scheduled it daily at 03:25; the command uses the `growth.tracking.retention_days` setting, clamps the value to 30–730 days and removes pseudonymous events in batches.
- Added `docs/platform/data-retention-and-archival-policy.md`, inventorying current Import/Export, SMS delivery, API idempotency, AI memory, private media, platform intelligence, Growth tracking and mission-evidence retention behavior.
- Core accounting, ledger, tax, invoice, guest/reservation/Folio, inventory and audit records are not automatically deleted by this policy. Their retention periods require market/legal approval and hold/archive workflows.
- Backup/snapshot retention, restore verification, RPO/RTO and storage-provider lifecycle policies could not be established from the repository and remain infrastructure operations work.
- Relevant commits: `02ce38342f0b62ae3e4f68f2db05b01f201be4b7`, `cdd64f3a718e70d3bc2e179f90a0ba9a9425335c`, `07d9426518cf57cbd4e6e2b626339a5ce538f0a9`, `84867b087aefec095105bcae53004fb3eb248428`, `2c7aba4062a28565ef483b6e11a97eba79c24cb3`, `049929607833e5353eaab6eddf6025a4380d47ef`, `56b999efe60edd7475128eb331f54ea5cbd79215`, `c4793d339a574d31184cda8d088b131532b48acb`, `0d85ea2f0490eb3e67d4e235ea0a05979ff2909a`.

### Existing tests found; execution deliberately deferred

The feature branch contains these new tests from the existing mission work:
- `tests/Feature/Financial/BankReconciliationPeriodCloseTest.php`
- `tests/Feature/Financial/FinancialExchangeRateManagementTest.php`
- `tests/Feature/DataExchange/FinancialDocumentExportAdapterTest.php`
- `tests/Feature/DataExchange/OrderDraftImportAdapterTest.php`
- `tests/Feature/Integrations/WorkspaceIntegrationHealthTest.php`
- `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`

No tests have been executed in this session. Final regression coverage still includes backdated legacy/advanced journal rejection in closed bank periods, importer-vs-period-close concurrency, AP/AR aging FX carrying-value correctness and branch/payroll isolation, cash-shift snapshot/concurrency, stock reservation races, discount approval self-review, Growth tracking pruning and scheduled-command registration, and UI/API authorization boundaries.

### Latest branch state

- Latest implementation commit before this checkpoint update: `061d11d87d7202977044dfa3368cd0cc36c16c89`.
- Observed `development`: `249699eddb0dac8040ef5297f6516f10bda7e7a7`.
- Observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison: 124 commits ahead / 300 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR, push to a protected branch or change to `main`/`development` was performed.
- Next: verify pricing/margin controls and order accounting snapshots; then expand remaining integration adapters, recovery, platform archive lifecycle and the final consolidated test matrix.


## Advanced-journal financial reporting and sales discount policy UI — 2026-12-21

### Advanced P&L journal reporting

- Found and fixed a report defect: `BuildFinancialReport` previously summarized legacy `income`/`expense` ledger entries but omitted double-entry `journal` rows. Revenue and COGS journals generated for finalized sales could therefore be absent from the report summary.
- Added a tenant/workspace-scoped aggregate over `ledger_lines`, `ledger_entries` and `financial_chart_accounts`. It includes journal entries and reversals whose original entry is a journal, then derives each income/expense account's net movement using its configured normal side.
- Reversal entries are included with their posted opposite-side lines; legacy income/expense entries are not duplicated. Existing branch/date filters are applied to the journal query using the same Workspace-local date boundaries.
- Merged advanced-journal income and expense totals into the existing per-currency summary and recomputed net P&L. Added a per-account breakdown keyed by account/currency.
- Added responsive account-detail UI (mobile cards and desktop table) to `resources/js/pages/workspaces/financial-reports/index.tsx` and CSV rows for chart-account detail to `WorkspaceFinancialReportController`.
- Updated UI label from "net income" to "net profit/loss".
- Commits:
  - `app/Services/Financial/BuildFinancialReport.php`: `2e8a4444d9fc6c945aaecd99411f3f5f7118231d`
  - `resources/js/pages/workspaces/financial-reports/index.tsx`: `d6d69bc3f481557f0a07f09cfd75d01d4e74e35d`
  - `app/Http/Controllers/Workspaces/WorkspaceFinancialReportController.php`: `703f5b49756cd13bf2c78753b2c4e131f4a1cb0e`

### Sales discount policy settings

- The Workspace sales discount policy already had backend persistence, validation and a PATCH route, but the Operations sales screen did not expose a configuration surface.
- Added a policy panel to the sales page for maximum discount percentage and two approval thresholds. The form submits through the existing Workspace-scoped PATCH endpoint and retains the backend's revisioned policy/audit behavior.
- Updated the shared Operations submit guard so a policy change can be submitted by a user with `canManageFinancials` even when the broader operations-management permission is absent; the server still independently enforces the finance-write permission.
- Sales policy configuration data is now included in page props only for users who can view financials. Non-finance viewers receive null rather than policy thresholds.
- Commits:
  - `app/Services/Operations/SharedOperationsService.php`: `a03aceb89afd3d26ae21667e726c275e8e520f01`
  - `resources/js/components/workspaces/operations/operations-live-page.tsx`: `061d11d87d7202977044dfa3368cd0cc36c16c89`

### Source review and pending validation

- Verified the report component imports and uses `formatCurrencyAmount`, receives the new `chartAccounts` prop, and contains both mobile and desktop presentation. Verified the CSV exporter applies its existing safe-text prefixing to account code/name values.
- No local PHP, database or Node runtime is available through the GitHub-only execution context. No PHPUnit/Pest, PHP lint/Pint, TypeScript, Vite build, migration, browser or concurrency test has been executed.
- Final regression cases required: advanced journal vs legacy no-double-count; credit/debit normal-side handling; journal reversal signs; branch/date/timezone filter parity; multi-currency totals; zero/negative net account rows; CSV formula-safety and data export authorization; sales policy validation/access; policy revision snapshot for existing orders; threshold sequencing and approval workflow.
- Files changed in this section:
  - `app/Services/Financial/BuildFinancialReport.php`
  - `resources/js/pages/workspaces/financial-reports/index.tsx`
  - `app/Http/Controllers/Workspaces/WorkspaceFinancialReportController.php`
  - `app/Services/Operations/SharedOperationsService.php`
  - `resources/js/components/workspaces/operations/operations-live-page.tsx`
- No schema migration was needed for these report/UI changes; the prior discount-policy migration already exists.

### Latest branch state

- Feature HEAD before checkpoint commit: `061d11d87d7202977044dfa3368cd0cc36c16c89`.
- Development HEAD observed: `249699eddb0dac8040ef5297f6516f10bda7e7a7`.
- Main HEAD observed: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature compare: 124 commits ahead / 300 behind development; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`.
- Branch remains intentionally divergent. No merge, rebase, cherry-pick, PR, push to a protected branch or change to `main`/`development` was performed.
- Next: verify pricing/margin controls and order accounting snapshots; then expand remaining integration adapters, recovery, platform archive lifecycle and the final consolidated test matrix.


## Resume audit — 2026-12-21

- Active branch: `feature/lenya-financial-commercial-platform`.
- Current feature HEAD: `a5b36182c5f2eb5c6a10de6b30e9d4afea79a91a`.
- Current observed development HEAD: `c68dc27f60586a9eb0616b7d853198147b1f0837`.
- Current observed main HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare with development: 157 commits ahead / 316 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- Checkpoint's previously recorded implementation HEAD: `061d11d87d7202977044dfa3368cd0cc36c16c89`.
- Commits now visible at the feature branch tip:
- `75cac21caafb` feat(operations): display finance-only cost and margin snapshots
- `f37bf77edaa7` feat(operations): scope sales margin snapshots to finance views
- `a61ab2e17d1d` fix(store): retain branch scope in stock reservation audit
- `9599247f94f3` fix(operations): preserve valuation snapshots when current cost is absent
- `6740ec15b8a5` fix(store): align stock reservation locks with inventory posting
- `4e4474cd07e3` fix(operations): align order stock lock ordering
- `84068ba6fa7c` feat(operations): expose gross margin threshold in sales policy UI
- `f2f368761912` feat(operations): validate minimum margin policy input
- `d6487ad3efa4` fix(operations): revalidate discounted gross margin before sale posting
- `03a04bd6d281` feat(operations): enforce minimum margin on inventory sales
- `e8d6ab6d5504` feat(operations): add minimum gross margin snapshots
- `a0d6ca36aeb5` fix(operations): lock catalog and warehouse rows for sales orders
- `963591daf81b` feat(finance): audit preserved FX snapshots on reversals
- `7d2713017bf8` feat(finance): audit journal base currency snapshot
- `38bf2ace3d69` feat(finance): audit ledger FX conversion snapshots
- `78200ecf34fc` fix(finance): include legacy journal FX assumptions in reports
- Changed files since the recorded implementation HEAD:
modified: `app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php` (+2/-1)
modified: `app/Http/Controllers/Workspaces/WorkspaceFinancialReportController.php` (+8/-0)
modified: `app/Models/LedgerEntry.php` (+5/-0)
modified: `app/Services/Financial/BuildFinancialReport.php` (+122/-0)
modified: `app/Services/Financial/PostFinancialJournalEntry.php` (+6/-0)
modified: `app/Services/Financial/RecordFinancialTransaction.php` (+25/-0)
modified: `app/Services/Financial/ReverseFinancialTransaction.php` (+6/-0)
modified: `app/Services/Operations/SharedOperationsService.php` (+252/-2)
modified: `app/Services/Operations/StoreCatalogExtensionService.php` (+64/-25)
added: `database/migrations/2026_12_21_142000_add_ledger_entry_fx_snapshots.php` (+24/-0)
added: `database/migrations/2026_12_21_143000_add_sales_margin_controls.php` (+63/-0)
modified: `docs/FINANCIAL-COMMERCIAL-PLATFORM-CHECKPOINT.md` (+58/-10)
modified: `resources/js/components/workspaces/operations/operations-live-page.tsx` (+60/-2)
modified: `resources/js/pages/workspaces/financial-reports/index.tsx` (+73/-0)
- This resume audit does not modify `main`, `development`, or any other branch; no merge, rebase, cherry-pick or PR was performed.
- Tests remain unexecuted in this GitHub-only environment. Keep the end-stage test matrix deferred until implementation is complete.
- Next implementation focus: complete only safe, source-linked financial import coverage; do not create standalone receivables or post financial entries directly from external files.


## Continuation — ledger FX exports, margin controls and inventory serialization — 2026-12-22

### Financial FX snapshots and reporting

- New migration `database/migrations/2026_12_21_142000_add_ledger_entry_fx_snapshots.php` adds nullable `base_currency`, `exchange_rate` and `base_amount` to `ledger_entries`. Historical rows are left null when their original conversion cannot be proven; no current-rate backfill is fabricated.
- `RecordFinancialTransaction` now resolves the effective Workspace exchange rate for the transaction's local occurrence date and persists base currency/rate/base amount. Same-currency rows use a 1:1 snapshot.
- `PostFinancialJournalEntry` stores base-currency journal snapshots; `ReverseFinancialTransaction` preserves the exact original base currency, rate and base amount. Audit metadata carries the same conversion values.
- `BuildFinancialReport` now provides per-base-currency consolidated P&L summaries from legacy entries with snapshots plus advanced journal income/expense normal-side balances. Reversals are signed against their original transaction type. Old foreign-currency entries without a historical base snapshot are excluded from converted totals and counted; old same-currency amounts are treated as equal to their currency and surfaced as assumed-base-currency records.
- The financial report UI and CSV include consolidated base-currency totals and missing/assumed conversion counts.
- `LedgerExportAdapter` now exports `base_currency`, `exchange_rate` and `base_amount` alongside original transaction amount/currency. It remains finance.view-only and keeps tenant/workspace/branch scoping.
- AP/AR export adapters already export document base totals and document exchange-rate snapshots. Their outstanding base amounts are carried at original document rate; settlement FX differences are not subtracted from document principal.

### Commercial margin and concurrency controls

- New migration `database/migrations/2026_12_21_143000_add_sales_margin_controls.php` adds Workspace minimum gross-margin policy, an order-time policy snapshot, and per-line cost/margin/currency snapshots. Rollback is blocked when retained margin policy or line snapshots exist.
- Sales policy update now includes a 0–100% minimum gross-margin value, validates it server-side, revisions and audits it, and exposes it only to finance managers in the Operations UI.
- Sales draft creation loads tracked inventory balances under stable product ordering. For tracked goods with a valid weighted-average cost in the exact order currency, the system snapshots the cost and computes gross margin on net unit price after line discount. When a non-zero minimum margin policy is active, missing/incompatible valuation or a below-threshold margin rejects the draft.
- Sale posting rechecks the current weighted-average cost/currency against the order's immutable minimum-margin threshold before releasing/consuming reservations and creating financial documents. Updated cost/margin snapshots are retained on the order lines. Services and non-inventory items are intentionally outside this inventory-cost margin policy; no cost is fabricated for them.
- Product, warehouse and stock-balance locking in order creation, stock reservation and sale posting was aligned to a stable sequence. Reservation audit events retain the resolved branch scope. This is source-level concurrency hardening only; no race test has been run.

### External data exchange

- `LedgerExportAdapter` now includes historical FX snapshots for downstream accounting export.
- Existing generic Import/Export registries were reviewed. Safe external order import continues to create unposted, one-line drafts with source references and Workspace-local SKU/warehouse/party mapping. It does not create receivables, payments, journal entries or posted inventory transactions directly.
- Multi-line grouping for repeated external order references remains unimplemented. Existing adapters explicitly treat each input row as one single-line order draft; it must not be advertised as a complete Marketplace/ERP order integration.
- No OTA, Channel Manager, Marketplace, SMS or email provider is newly connected or verified by this continuation. Provider credentials, sandbox contracts and live delivery confirmation remain external prerequisites.

### Files changed in this continuation

- Updated: `database/migrations/2026_12_21_142000_add_ledger_entry_fx_snapshots.php`
- Updated: `app/Services/Financial/RecordFinancialTransaction.php`
- Updated: `app/Services/Financial/PostFinancialJournalEntry.php`
- Updated: `app/Services/Financial/ReverseFinancialTransaction.php`
- Updated: `app/Models/LedgerEntry.php`
- Updated: `app/Services/Financial/BuildFinancialReport.php`
- Updated: `app/Http/Controllers/Workspaces/WorkspaceFinancialReportController.php`
- Updated: `resources/js/pages/workspaces/financial-reports/index.tsx`
- Updated: `app/Services/Operations/SharedOperationsService.php`
- Updated: `app/Services/Operations/StoreCatalogExtensionService.php`
- Updated: `app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php`
- Updated: `resources/js/components/workspaces/operations/operations-live-page.tsx`
- Created: `database/migrations/2026_12_21_143000_add_sales_margin_controls.php`
- Updated: `app/Services/DataExchange/LedgerExportAdapter.php`

### Implementation commits

- Ledger FX export: `a5b36182c5f2eb5c6a10de6b30e9d4afea79a91a`
- Finance-only margin UI type correction: `09d082cef41ea4dc7ccc9e85e0e1b359b73f5d71`
- Finance-only margin snapshot display: `75cac21caafb1b06975dac6e25ab8e6a786dc1f5`
- Sales margin policy projection: `f37bf77edaa72c41c3995c9435cb1340733c484d`
- Reservation branch audit scope: `a61ab2e17d1dd1bfe77c6d07e5c458ed9c18b1b1`
- Preserve draft cost snapshot when current valuation is absent: `9599247f94f35dcfd97c981ef5e86fbbad032127`
- Reservation lock sequence: `6740ec15b8a576c02c13b5ec2981873c4caf4f27`
- Sales order lock sequence: `4e4474cd07e3482c8888ec29dc8852d112286e2f`
- Margin threshold UI: `84068ba6fa7c4037fbb165cc440cfbd0dcd201ab`
- Server-side margin policy validation: `f2f368761912c46ff5766dde813d3fa7581aaec5`
- Posting-time margin validation: `d6487ad3efa4703d6a26ee310d1124e39820d527`
- Margin enforcement and snapshots: `03a04bd6d28117ea0f24fce2dc4c5797ec22bafe`
- Margin schema: `e8d6ab6d550427b853b3bd0f947d6d4a157cffb7`

### Validation state and remaining work

- No migrations, PHPUnit/Pest, PHP lint/Pint, TypeScript check, frontend build, browser test, concurrency test or security test has been run in this GitHub-only environment. The requested consolidated final test stage remains deferred.
- Final regression coverage must include: new ledger FX snapshots and reversal parity; old foreign-ledger missing-rate handling; multi-base-currency P&L aggregation and CSV safety; AP/AR original-rate carrying value; finance-only export field visibility; sales discount plus post-discount margin threshold; weighted-average inventory currency mismatch; posting-time margin recheck; reservation-vs-sale stock race; product/warehouse deactivation race; tenant/workspace/branch isolation; and migration rollback protections.
- Financial import policy remains intentionally conservative: do not import standalone AP/AR documents, payments or posted journal transactions from flat files. The safe current path is source-referenced unposted sales/purchase drafts and bank statement reconciliation under its dedicated guarded workflow. Additional financial import requires a source-linked document contract and duplicate/reversal/approval policy first.
- Latest feature HEAD before this checkpoint update: `7e54e6609e7f69170061f3331f8935e0af089100`.
- Current observed `development`: `dc52a718e37a85482d9e4fc565cade5939ac1cc0`; current observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature compare: 160 commits ahead / 319 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. The mission branch remains intentionally divergent; no merge, rebase, cherry-pick or PR was performed.
- Next implementation: audit cross-workspace and branch authorization for margin snapshots and ledger exports; continue provider-neutral integration recovery/health gaps and platform archive lifecycle policy; run the consolidated test stage only after all four mission domains are implemented.


## Privacy and integration-retention hardening — 2026-12-21

- Confirmed `PruneGrowthTrackingEvents` is registered by command auto-discovery and scheduled in `routes/console.php` at 03:25 daily, separately from Growth media and platform intelligence cleanup. The command clamps retention to 30–730 days, defaults to configured 365 days, and deletes only rows older than the `occurred_at` cutoff in bounded batches.
- `GrowthTrackingController` previously accepted arbitrary strings in public `utm` and `properties` arrays despite the pseudonymous-only contract. It now restricts UTM keys to `source`, `medium`, `campaign`; restricts properties to `page_type`, `page_key`, `cta_key`, `placement`, `experiment_key`, `variant_key`, `scenario_key`, `plan_code`, `billing_interval`, `module_key`; and limits values to short ASCII token identifiers rather than free-form labels or contact data.
- `page_path` is restricted to a relative internal route token, with no query string, fragment, URL or arbitrary user text. Referrer is reduced to hostname only. Visitor/session keys remain HMAC-pseudonymized.
- Updated `docs/platform/data-retention-and-archival-policy.md` to record payload-minimization rules. Existing retention durations remain implementation defaults, not a statement of statutory requirements.
- The Integration Health dashboard and recovery service were source-reviewed again. The dashboard deliberately marks SMS/email delivery and Scheduler/Worker runtime as unverified; it exposes queue age/counts without Secrets or payloads. `RecoverStuckCustomerIntegrations` is present and scheduled; no duplicate command or unsupported provider adapter was added.

### Files and commits

- Updated `app/Services/DataExchange/LedgerExportAdapter.php` — `a5b36182c5f2eb5c6a10de6b30e9d4afea79a91a` (exports `base_currency`, `exchange_rate`, `base_amount` under `finance.view` authorization).
- Updated `app/Http/Controllers/Growth/GrowthTrackingController.php` — `06672fbf522cc22d1e1142a96d5e99ee4f685c3b`.
- Updated `docs/platform/data-retention-and-archival-policy.md` — `b0b725a099a726c9129d065b566c53e159a61d9a`.

### Validation and remaining risks

- Source review confirmed the Growth cleanup Scheduler entry at 03:25. Runtime execution cannot be verified from GitHub source; no live Scheduler/Worker status is claimed.
- No tests or local runtime checks were run for this privacy hardening. Final regression coverage must include rejected unknown keys, rejected free-form/URL/contact-like metadata, accepted allowlisted tokens, relative-only page paths, HMAC identifiers and retention cutoff boundaries.
- No telemetry client implementation was found in the current repository tree. Any external client sending properties outside this now-explicit allowlist must be versioned to the token-only contract before production rollout.
- Latest feature HEAD before this checkpoint update: `7e54e6609e7f69170061f3331f8935e0af089100`.
- Current observed refs: `development` `0a8cdcbb783e67ff36559d4d9f87f7f66677c0bc`; `main` `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 174 ahead / 326 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch changed; no merge, rebase, cherry-pick or PR was performed.
- Next: continue financial/commercial authorization and integration health/reporting review; implement platform archive read-only lifecycle only where schema and ownership rules support it. Keep the consolidated test matrix deferred until implementation across all four domains is complete.



## Workspace archive enforcement, SMS failure classification and rollback safety — 2026-12-22

### Workspace archive authorization

- `EntitlementService::assertCanWriteBusinessWorkspace` now denies writes to archived business Workspaces centrally, in addition to plan-quota read-only enforcement.
- It checks the persisted `workspaces.archived_at` value scoped by both Tenant and Workspace ID rather than trusting only the caller's in-memory model; this prevents a stale route-bound/cached Workspace model from writing after a concurrent archive.
- Existing archive/restore lifecycle remains owner-only, preserves business/financial data, revokes pending invitations and cancels pending ownership transfers, and restore checks the current plan's writable Workspace selection. Archived Workspaces continue to count against plan quota.
- Read visibility remains subject to existing Workspace authorization routes; the new central entitlement guard specifically blocks writes. Direct regression tests for service-level writes using a stale model remain pending.

### SMS Provider failure classification

- Added `SmsProviderException` with explicit `retryable`, `errorCode` and optional `httpStatus`.
- Added `UnconfiguredSmsProvider` so unknown/unregistered SMS drivers resolve to a provider object that fails as a permanent delivery error. This avoids a container-resolution exception that would otherwise prevent the message row from being claimed and could cause repeated recovery attempts.
- `HttpSmsProvider` now reports configuration/URL allowlist/DNS pinning failures as permanent, network `ConnectionException` as transient, and HTTP 408/425/429/5xx as retryable. Other non-success HTTP responses are permanent. Provider body/credentials are not included in error messages.
- `SmsService::deliver` now moves permanent errors directly to `failed`, records an audit event with error code/status/retryability and returns without queueing another retry. Transient errors continue through the existing four-attempt queue/backoff path; the final attempt is marked failed. Existing attempt-token fencing still prevents stale workers from changing a newer attempt.
- The SMS health dashboard continues to distinguish Environment configuration from actual delivery verification; no live Provider connection is claimed.

### Migration rollback protection

- `2026_12_21_142000_add_ledger_entry_fx_snapshots.php` now checks whether any ledger rows contain `base_currency`, `exchange_rate` or `base_amount`; if so, `down()` throws instead of deleting retained accounting valuation snapshots.
- `2026_12_21_141000_add_cash_shift_reconciliation_snapshots.php` now checks whether any cash shift contains closing currency, expected balance, difference or discrepancy reason; if so, `down()` throws instead of deleting operational reconciliation history.
- The sales margin migration already blocks rollback where policies/order/line margin snapshots are retained.

### Files and commits in this continuation

- Updated `app/Services/Subscriptions/EntitlementService.php` — `0cab339efeb8043a91ecfb406d742a15661c9dc4`; persisted archive state check — `57d216c0fe2d81d9f139360134a8bb0299e202d6`; docblock — `f0e1cdf0035aa50179fcc826aba254a8a89eaabe`.
- Created `app/Services/Integrations/SmsProviderException.php` — `fcb1adfec26ef8652f786303647f0b4ae0414cf5`.
- Created `app/Services/Integrations/UnconfiguredSmsProvider.php` — `64290bd2929bb441c86445dce6208d29463ede6f`; safe driver message — `cb80c6bd51ca59c6c5baefd5866ce74b060d975a`.
- Updated `app/Services/Integrations/HttpSmsProvider.php` — `6726340edfd1ae08abd7126b8b3ef06af07917b2`.
- Updated `app/Providers/AppServiceProvider.php` — `432c2c2d778f156e3df620c24588ac3156360f24`.
- Updated `app/Services/Integrations/SmsService.php` — `36968776e530a379addde4e3a645bacc5d3c6b53`.
- Updated `database/migrations/2026_12_21_142000_add_ledger_entry_fx_snapshots.php` — `fb91615cc8aeae7c39faad47374927ff69545a1f`.
- Updated `database/migrations/2026_12_21_141000_add_cash_shift_reconciliation_snapshots.php` — `847ec70be0b2d1b87cc525e6ac0e49eca9d4e82c`.

### Validation status

- Source review was performed on the SMS exception, fallback adapter, HTTP adapter, service catch/attempt logic, queue Job and AppServiceProvider binding.
- No PHP lint/Pint, migrations, PHPUnit/Pest, TypeScript/build, browser, queue worker, DNS/HTTP Provider or concurrency tests were run. The complete test matrix remains deferred to the final phase.
- Final SMS tests must cover permanent 4xx/configuration/unknown driver (no retry), transient timeout/408/425/429/5xx (retry), repeated idempotency key, exhausted four attempts, stale worker fencing and delivery report reconciliation.
- Final archive tests must cover direct service writes with a stale model after archive, archived quota counting, explicit owner restore, non-owner denial and invitation/ownership-transfer behavior.
- Final migration tests must prove rollback is refused after ledger FX/cash shift snapshots exist, and remains possible on a clean empty schema.
- Current feature HEAD before this checkpoint update: `4ccc3d34964db8e4c68c408da3da999476190508`.
- Current observed `development`: `dc52a718e37a85482d9e4fc565cade5939ac1cc0`; current observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 174 ahead / 326 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch was changed. No merge, rebase, cherry-pick or PR was made.
- Next implementation: continue auditing provider-neutral Webhook delivery classification and financial/branch authorization paths; then complete remaining platform archival/read-only behavior. Do not begin the consolidated test phase until the four domains' remaining implementations are complete.


## Webhook permanent/transient retry separation — 2026-12-22

- `WebhookService::deliver` now treats deterministic `ValidationException` failures from URL/payload policy as permanent. It records the delivery as failed, writes the failure audit event and does not schedule repeated retries for an unsafe or invalid destination.
- HTTP response classification now retries 408, 425, 429 and 5xx responses. Other non-success responses (including redirects and ordinary 4xx) are terminal. Existing per-Endpoint maximum attempt count, bounded backoff, manual retry generation and stale-worker fencing remain intact.
- Network/TLS/connection exceptions remain retryable within the configured attempt ceiling. The URL policy's exact-host allowlist, HTTPS-only destination, public IPv4 validation, DNS pinning, disabled redirects and proxy bypass were source-reviewed and unchanged.
- `SendWebhookDeliveryJob` remains bounded to six queue attempts; the durable delivery record remains authoritative for the Endpoint's own maximum attempt count and retry schedule.

### File and commit

- Updated `app/Services/Integrations/WebhookService.php` — `3b90b1a40877044f08f63eb1268ebf38e2bb1478`.

### Validation state

- Source inspection only. No automated Webhook delivery tests, HTTP fake tests, queue worker or DNS/network tests were executed. Add final regression coverage for 400/401/403/404 permanent, 408/425/429/5xx transient, unsafe DNS/URL permanent, network/TLS transient, manual retry generation fencing, six-attempt endpoint cap and queue recovery.
- Latest feature HEAD before this checkpoint update: `7e54e6609e7f69170061f3331f8935e0af089100`.
- Current observed `development`: `dc52a718e37a85482d9e4fc565cade5939ac1cc0`; current observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 177 ahead / 328 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch changed; no merge, rebase, cherry-pick or PR was performed.
- Next: continue reviewing financial/commercial cross-Workspace and branch access plus export/import authorization; complete remaining platform/integration implementation before the consolidated test stage.



## Webhook retry scheduling audit trail — 2026-12-22

- Extended `WebhookService::recordFailure` to append an Audit event for both retry scheduling and terminal failure. Retry events use `webhook.delivery.retry_scheduled`; terminal events continue to use `webhook.delivery.failed`.
- Audit metadata records attempt number, HTTP status, whether a retry was actually scheduled, whether the underlying provider response was retryable, the next attempt timestamp and a bounded generic failure reason. The same computed `next_attempt_at` is persisted and audited.
- This distinguishes a transient Provider error that has reached the Endpoint's maximum attempt limit from a retry that is genuinely scheduled. No payload, endpoint URL, signing secret or raw network exception is added to Audit metadata.

### Files and commits

- Updated `app/Services/Integrations/WebhookService.php` — retry audit event — `bd475e5dabdc6315dff83bb26d9ac1885a29514d`; audit retryability semantics — `7e54e6609e7f69170061f3331f8935e0af089100`.

### Validation

- Source review only. No automated tests or queue runtime executed. Add final cases to assert the audit event name/metadata for scheduled 408/429/5xx/network retries, permanent 4xx/validation failures, and retryable errors at the final configured attempt.
- Current feature HEAD before this checkpoint update: `4ccc3d34964db8e4c68c408da3da999476190508`.
- Current observed `development`: `15b0b84bdf9513797ca22b0085b08532cb0b55f2`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 179 ahead / 330 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge, rebase, cherry-pick or PR was performed.



## Data Export archive race protection — 2026-12-22

- `DataExportService::create` now locks the Workspace row and reads persisted `archived_at` before inserting an export record or dispatching the Job.
- It rejects archived workspaces and invokes `EntitlementService::assertCanWriteBusinessWorkspace($tenant, $workspace, true)` inside the transaction before idempotency lookup/insert. This serializes new export creation against concurrent Workspace archive and plan-quota changes.
- `DataImportService::upload` was source-reviewed and already invokes the same central write-entitlement guard after locking the Workspace row in its upload transaction; no duplicate guard was added.
- Existing queued/completed Export records and stored Export files are not deleted or rewritten by this change.

### File and commit

- Updated `app/Services/DataExchange/DataExportService.php` — `203fe2eb55bd7b120c12f889a1b1f2ecf42266fe`.

### Validation

- Source review only. No HTTP, race, queue or storage-quota tests were executed. Add regression coverage for archiving between context resolution and transaction lock, verifying no new `data_exports` row/Job is created, and confirming prior export records/files remain intact.
- Latest feature HEAD before this checkpoint update: `203fe2eb55bd7b120c12f889a1b1f2ecf42266fe`.
- Current observed `development`: `15b0b84bdf9513797ca22b0085b08532cb0b55f2`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 182 ahead / 330 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch changed; no merge, rebase, cherry-pick or PR was performed.
- Next: continue archive/write race review across remaining integration and platform operations, then finalize the remaining implementation before the consolidated test stage.



## AP/AR export historical outstanding base-currency values — 2026-12-22

- `FinancialPayablesExportAdapter` and `FinancialReceivablesExportAdapter` now export Workspace base currency and outstanding balance in that base currency, in addition to document currency, total, settled amount, local remaining amount, document base total, historical rate and branch.
- Each adapter loads the Workspace's organization currency/precision/rounding policy using a tenant+workspace scoped join. For same-currency documents, remaining amount is 1:1 in base currency. For foreign documents, the export uses the document's own exchange-rate snapshot; where only a historical base-total exists it proportionally carries the remaining local amount against that snapshot. No current FX rate is used.
- Foreign documents without either an immutable positive exchange-rate snapshot or a base-total snapshot export an empty base-remaining value rather than a fabricated amount. All output continues to use finance.view permission and branch filtering passed from `DataExportService`.
- Both adapters are container-constructed through `ExportAdapterRegistry`; `CurrencyPolicy` is constructor-injected by Laravel.

### Files and commits

- Updated `app/Services/DataExchange/FinancialPayablesExportAdapter.php` — `15a9b74142196d300efe954ea40452ed99d060ec`.
- Updated `app/Services/DataExchange/FinancialReceivablesExportAdapter.php` — `4ccc3d34964db8e4c68c408da3da999476190508`.

### Validation

- Source review only. No CSV/XLSX runtime export or decimal/currency tests were run. Add final tests for same-currency legacy documents, historical foreign rates, partial settlement, reversed settlement reducing settled amount, missing historical FX, currency-specific precision, organization rounding mode, and branch/Tenant/Workspace isolation.
- Latest feature HEAD before this checkpoint update: `4ccc3d34964db8e4c68c408da3da999476190508`.
- Current observed `development`: `15b0b84bdf9513797ca22b0085b08532cb0b55f2`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 182 ahead / 330 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch was changed; no merge, rebase, cherry-pick or PR was made.
- Next: continue checking commercial branch authorization and Workspace archive/read-only enforcement in remaining mutation services; then complete remaining platform/integration work before the consolidated test stage.



## Integration Health — Data Exchange Import/Export queues — 2026-12-22

- Extended `WorkspaceIntegrationHealthService::dashboard` with aggregate Data Exchange queue health, scoped only by the active Tenant and requested Workspace. It reads status/count aggregates from `data_imports` and `data_exports`; it does not fetch filenames, file paths, raw rows, payloads, customer details or financial document values.
- Import status counts include the persisted statuses (for example uploaded, validating, validated, processing, completed, completed_errors, failed, expired and pruning). A separate stale-worker count covers validating/processing leases older than one hour.
- Export status counts include queued, processing, completed, failed and expired. Stale queued counts only unclaimed rows (`processing_token IS NULL`) older than one hour; stale processing counts expired processing leases older than one hour, including older rows whose `processing_at` is null but `updated_at` proves the lease stale.
- The one-hour health threshold matches the recovery commands: `integrations:recover-stuck-deliveries` recovers SMS, Webhook, Import and pending SMS delivery reports; `data-exchange:recover-stuck-exports` recovers queued/processing Export jobs. Both are declared every fifteen minutes in Laravel Scheduler. Live Scheduler/Worker execution remains unverified.
- Updated `resources/js/pages/workspaces/integrations/health.tsx` with Import and Export status summaries, stale-processing/queued counters and separate recovery command/cadence declarations. The page caption now includes Data Exchange and explicitly says no file/row data is displayed.

### Files and commits

- Updated `app/Services/Integrations/WorkspaceIntegrationHealthService.php` — initial aggregate `64ae639a0a392662bf395ae682e0f906ffba19f7`; align lease threshold `6715270bab4e916972de8846510dd36d5f531b08`; capture correction `4ff7110d91a53c1c0ff64ae32ca4215ec71e4b71`; export recovery-condition alignment `ad0cc08a2edba67532462c962d25cc3c36a85469`.
- Updated `resources/js/pages/workspaces/integrations/health.tsx` — initial Data Exchange panels `d34997284d1c2a8b03303eb873132f7dcc1e16d6`; recovery grid/cadence/status labels `8198e35cdf730d3930a08cb98c3e1f7d7b3a6630`; Data Exchange prop binding `74e1a24bc8440723c6da14226018a22126773bb0`; one-hour lease label correction `ada94b87fdbef797eff3086b26e5785143dfceea`.

### Validation

- Source review verified the recovery command's actual one-hour thresholds and the Scheduler declarations. The health queries now use matching one-hour conditions and Workspace/Tenant filters.
- No automated integration-health tests, queue simulation, SQL execution, TypeScript check, browser test or runtime Scheduler/Worker check was run. Final tests must assert Tenant/Workspace isolation, all supported status counts, the exact one-hour boundary, processing rows without a processing_at timestamp, and absence of file/payload/Secret fields in the response.
- Latest feature HEAD before this checkpoint update: `ada94b87fdbef797eff3086b26e5785143dfceea`.
- Current observed `development`: `c6c9c38bf502998fc86063fce16d12005a1c0ac6`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 192 ahead / 333 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch changed; no merge, rebase, cherry-pick or PR was performed.
- Next: continue platform control-plane and financial/commercial authorization audits. Preserve the instruction to run the consolidated tests only after implementation of all four domains is complete.



## Integration health — Import/Export queue visibility and branch-scope protection — 2026-12-22

- Added Workspace-scoped aggregate status counts for `data_imports` and `data_exports` to `WorkspaceIntegrationHealthService`. Responses include only statuses and integer counts; they do not select file names, storage paths, import row payloads, export payloads, Secrets or document contents.
- Import stalled-worker detection matches the recovery command's one-hour lease window and checks both `processing_at` and the fallback `updated_at` case for stale `validating`/`processing` rows.
- Export stalled-worker detection matches `RecoverStuckDataExports`: stale unclaimed `queued` rows require `processing_token IS NULL`, and stale `processing` rows use `processing_at` or fallback `updated_at`, all after one hour.
- Confirmed Scheduler declares both `integrations:recover-stuck-deliveries` (SMS, Webhook, Import and pending SMS delivery reports) and `data-exchange:recover-stuck-exports` every 15 minutes. Runtime execution remains unverified.
- UI displays Import/Export status aggregates and one-hour stale counters. Recovery controls show the separate commands and declared cadence, while clearly stating that live Scheduler/Queue Worker health is not verified from this screen.
- Confirmed `WebhookService::assistantDeliveryStatusSummary` and `SmsService::assistantDeliveryStatusSummary` call `WorkspaceWideAccess::assert`. The new Data Exchange aggregates execute only after these context checks; users with active branch-only assignments are denied workspace-wide aggregate views unless their role has owner/admin/manager full-workspace access. This prevents branch-restricted staff from reading cross-branch queue counts.

### Files and commits

- Updated `app/Services/Integrations/WorkspaceIntegrationHealthService.php` — aggregate Import/Export status counts `64ae639a0a392662bf395ae682e0f906ffba19f7`; use the one-hour recovery window `6715270bab4e916972de8846510dd36d5f531b08`; correct nested cutoff capture `4ff7110d91a53c1c0ff64ae32ca4215ec71e4b71`; match export recovery conditions `ad0cc08a2edba67532462c962d25cc3c36a85469`.
- Updated `resources/js/pages/workspaces/integrations/health.tsx` — Data Exchange panels `d34997284d1c2a8b03303eb873132f7dcc1e16d6`; recovery layout/status labels `8198e35cdf730d3930a08cb98c3e1f7d7b3a6630`; typed props binding `74e1a24bc8440723c6da14226018a22126773bb0`; one-hour threshold labels `ada94b87fdbef797eff3086b26e5785143dfceea`.

### Validation

- Source review confirmed the recovery command and scheduler thresholds and that all new aggregate queries are Tenant+Workspace-scoped.
- No runtime SQL, automated tests, TypeScript checks, frontend build, browser checks or live Scheduler/Worker verification were run. Final tests should cover no cross-Tenant/Workspace leakage, branch-only access denial, all Import/Export states, one-hour boundaries, null processing timestamps, null export tokens and the exact no-file-content response contract.
- Latest feature HEAD before this checkpoint update: `cf2db65dd605a0e4089c06b419ba69d4544d25b4`.
- Current observed `development`: `96f0c501fe05f650dbc23b50f427153a7721f0b8`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 193 ahead / 333 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch changed; no merge, rebase, cherry-pick or PR was performed.
- Next: continue platform subscription/capacity/archival and financial/branch authorization audits, while keeping the consolidated test phase deferred until all four implementation domains are complete.



## Platform capacity dashboard data binding correction — 2026-12-22

- During the platform-admin subscription/capacity audit, source review found that `PlatformAdminCapacityMetrics::overview()` correctly returned `workspace_capacity` and the Admin Dashboard UI consumed it, but `PlatformAdminDashboardController` did not pass that key through the Inertia props.
- Added `workspace_capacity` to the Controller's `overview` payload. The per-plan capacity cards, over-quota summary, unconfigured-plan count and no-active-subscription notice now receive the service data rather than relying on an absent prop.
- Source-level contract was checked after the change: Controller contains the `workspace_capacity` binding and the UI reads `overview.workspace_capacity`. No runtime Inertia render or TypeScript test was executed.

### File and commit

- Updated `app/Http/Controllers/PlatformAdmin/PlatformAdminDashboardController.php` — `70af72a14facfd3466c1aec46190dbfaa573882a`.

### Validation

- Source inspection only. Add a final Feature test asserting that a configured tenant's workspace quota metrics are present in the Admin Dashboard response and grouped by plan; add cases for unconfigured entitlement, no active subscription, archived Workspace quota counting and reward-grant exclusion.
- Latest feature HEAD before this checkpoint update: `39b788abc09fd9f1616b8e8b79c0dbc6d89a7fec`.
- Current observed `development`: `96f0c501fe05f650dbc23b50f427153a7721f0b8`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 199 ahead / 333 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch changed; no merge, rebase, cherry-pick or PR was performed.



## Purchase/sales return payload idempotency — 2026-12-22

- Existing purchase/sales return endpoints rejected every repeated idempotency key, even when the client was retrying the exact same request after an uncertain network outcome. They also did not persist a request fingerprint, so the service could not distinguish an exact retry from a changed request reusing the key.
- Added nullable `request_payload_hash` snapshots to both return headers in an additive migration. Existing historical return rows remain intact and are not assigned invented hashes.
- Added a canonical request hash that includes order, actor, reason, sorted order-item IDs and normalized quantities, optional refund amount, financial account and category. Reordering identical item lines does not change the fingerprint; changing any stock or financial effect changes it.
- Purchase and sales return services now lock and inspect an existing idempotency record. An exact matching request is treated as an already-committed success with no second stock movement, refund posting, loyalty reversal, webhook or SMS event. Reuse with a different payload is rejected. A legacy return whose hash is null is also rejected for replay, requiring a new key rather than guessing what the original payload contained.
- The existing Tenant/Workspace context, branch permission, order and order-line locks remain in place; the unique scoped idempotency constraint remains the database backstop.

### Files and commits

- Created `database/migrations/2026_12_21_150000_add_request_payload_hash_to_operations_returns.php` — `48296cc5c2b22d3586d283208a7f31a0e6665a9c`.
- Updated `app/Services/Operations/SharedOperationsService.php` — `dfa6e0882c1ee3ec9ea5473e1f9c7bbd9b61e179`.

### Validation

- Source-level review confirmed both return services store and compare request fingerprints and that the migration only adds nullable columns. No automated test, PHP lint, database migration, concurrency test or browser test was run; those remain deferred to the final consolidated test phase.
- Add final tests for exact repeated purchase/sales return retry (single header, item, stock movement, journal/refund, loyalty/webhook/SMS side effects), changed quantity/reason/refund/account/category with same key (rejected), reordered identical lines (accepted), concurrent identical submissions (single committed result), and legacy null-hash rows (safe conflict).
- Latest feature HEAD before this checkpoint update: `dfa6e0882c1ee3ec9ea5473e1f9c7bbd9b61e179`.
- Current observed `development`: `96f0c501fe05f650dbc23b50f427153a7721f0b8`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 201 commits ahead / 335 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge, rebase, cherry-pick or PR has been performed; `development` and `main` remain untouched.
- Next: continue financial multi-branch/reconciliation authorization and integration-provider lifecycle audits; then complete remaining platform retention/account lifecycle work before the final test matrix.



## Price-list currency precision and audit no-op correction — 2026-12-22

- `StoreCatalogExtensionService::setPriceListItem` now applies the canonical `CurrencyPolicy::precision()` for the price-list currency before persisting a unit price.
- It rejects values that would require rounding to the currency's allowed precision; values are never silently rounded. Examples include zero-decimal currencies such as IRR/JPY and standard two-decimal currencies.
- Re-submitting the exact existing unit price now returns without updating timestamps or creating a false `operations.price_list.item_set` audit event. Genuine create/update operations retain the previous and new unit-price snapshot, product ID, list currency, branch and change type.
- Injected the existing `CurrencyPolicy` service through Laravel's container; repository search found no direct construction of `StoreCatalogExtensionService`.

### File and commit

- Updated `app/Services/Operations/StoreCatalogExtensionService.php` — `39b788abc09fd9f1616b8e8b79c0dbc6d89a7fec`.

### Validation

- Source review confirmed the precision check occurs after the active price list is locked and before the product/item mutation. Currency-specific normalization is compared against the original value and mismatch is rejected. No runtime test, PHP lint or currency-specific feature test was executed; add those to the final consolidated test stage.
- Required tests: IRR/JPY zero-decimal exact acceptance and fractional rejection; USD/EUR two-decimal exact acceptance and third-decimal rejection; supported three-decimal currencies; no-op update produces no row timestamp/audit change; real change records old/new price; branch-only users cannot modify another branch's list.
- Latest feature HEAD before this checkpoint update: `2e76946e916d083e47b7c3b9fbd07bd3b125d222`.
- Current observed `development`: `5e54f2da5ea519692bcbdd8ef3d26386f3599a8f`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 229 commits ahead / 353 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge, rebase, cherry-pick or PR has been performed; protected branches remain untouched.
- Next: continue financial multi-branch/reconciliation authorization and integration-provider lifecycle audits; then complete remaining platform retention/account lifecycle work before the final test matrix.



## SMS uncertain-outcome protection and audited manual reconciliation — 2026-12-22

### Provider outcome and retry policy

- Extended `SmsProviderException` with an explicit `outcomeUnknown` classification. The generic HTTP adapter marks network disconnects, HTTP 408/425 and 5xx as potentially accepted by the Provider; HTTP 429 remains an explicit rate-limit refusal eligible for controlled retry.
- Added `SMS_PROVIDER_IDEMPOTENCY_SUPPORTED=false` to the default service configuration and `.env.example`. A stable request header alone is not treated as proof that the Provider honours idempotency. The flag may only be enabled after official provider-contract review and Sandbox evidence that repeated/concurrent create requests with the same key produce one external message for the full retry/unique-job window.
- `SmsService::deliver` now moves uncertain outcomes to `unknown` when Provider idempotency is not declared, records an audit event and returns without throwing a queue retry. A successful HTTP response that lacks a durable Provider message ID is also quarantined even when idempotency is enabled, because delivery callbacks could not be correlated.
- Stale `queued` messages remain safe to dispatch because they have not crossed the Provider boundary. Stale `sending`/`retrying` messages are only requeued when the capability flag is explicitly enabled; otherwise they move to `unknown` after a second locked stale-window check. The recovery command's structured result was corrected to return `?array` rather than `?int`.
- Webhook behavior is unchanged: outbound Webhooks remain at-least-once and carry a stable Idempotency-Key for receiver-side deduplication. This is not conflated with SMS provider guarantees.

### Visibility and manual resolution

- Added `unknown_outcome` counters to Workspace Integration Health, the SMS summary and delivery-by-category analytics. The health page clearly labels the Idempotency flag as an owner-declared configuration, not independent Provider verification.
- Added a dedicated `unknown` status label and an inline result-resolution form to the Workspace SMS page.
- Added an audited `PATCH /workspaces/{workspace}/sms/messages/{message}/outcome` action, protected by the existing Tenant/Workspace membership, `operations.manage` and Workspace-wide-access checks. It accepts only `sent`, `delivered` or `failed`, requires a 10–500 character reason, requires a Provider message ID for sent/delivered, and rejects IDs already attached to another message.
- Manual resolution updates the existing message and Audit Event only; it never dispatches an SMS Job. The provider identifier is retained on the message for any later signed DLR; a known DLR can also transition an `unknown` message. A missing external ID still requires a human to inspect the Provider console and supply the correct reference.
- The SMS Provider contract document now describes the default-off capability flag, ambiguous HTTP/network outcomes, the manual-review path and the distinction between SMS and Webhook retry semantics.

### Tests added (not executed)

- `tests/Feature/Integrations/SmsConsentDeliveryTest.php`: ambiguous provider response is quarantined when idempotency is not confirmed; explicit idempotency enables retry; successful response without Provider message ID goes to manual review; DLR can resolve an unknown message; Workspace owner can manually resolve an unknown message without resending.
- `tests/Feature/Integrations/CustomerIntegrationFailureStateTest.php`: the existing stale-worker recovery case explicitly enables Provider idempotency for safe retries; a new case asserts stale sending/retrying rows are quarantined while fresh workers are untouched.
- `tests/Feature/Integrations/WorkspaceIntegrationHealthTest.php`: asserts unknown SMS outcomes and the default-off idempotency flag are reported.
- No PHPUnit/Pest, PHP lint, migration, TypeScript, frontend build, browser, live Provider or Sandbox test has been executed. These source additions are queued for the final consolidated test phase.

### Main files and commits in this continuation

- `app/Services/Integrations/SmsProviderException.php` — `e50f8472acf40b89b4071b1f7e85b86a4e35de4c`.
- `app/Services/Integrations/HttpSmsProvider.php` — `5fccfed9d3e9f4f9186cfed72ca386d0682d314a`.
- `config/services.php` — `e4447a272ad23c4c7a8b904cdc785713c6861812`.
- `.env.example` — `3e420b64c3b26ce95de14dbd919c27afc3651738`.
- `app/Services/Integrations/SmsService.php` — `c86b3dd18694db9e167bec6594b904e984057872`, `5c5420d357e7f48db9c189827109a34c866fa0d2`, `734fbc787f2948c565c25837fda5139b51aefecb`, `d07e3d2671cbf2e7b60c09476a5f99544368a127`, `fabe2b82407ddef63b3c0d08f095aeff9d281dba`, `37fa8bafc25b8f61b3f08050295ef343906478a6`.
- `app/Console/Commands/RecoverStuckCustomerIntegrations.php` — `8e37871b1c3abdcbe42287057894e84003843bbc`, `2e76946e916d083e47b7c3b9fbd07bd3b125d222`.
- `app/Services/Integrations/WorkspaceIntegrationHealthService.php` — `e8428fa4a22812358a5c7d4f99dbb535e8f223dc`.
- `resources/js/pages/workspaces/integrations/health.tsx` — `b9700000f0eb6cceb10a8a559f5cd8107ebd22af`.
- `resources/js/pages/workspaces/sms/index.tsx` — `2bde6cddbb40313f1b3d0bfb05af8ae1ce17bddf`, `b3c1f35e542683f7d8c9c4c585ff2097ee775df4`, `bcce8ae3376fa7d81ec5f614679f6566135eb34a`.
- `app/Http/Controllers/Workspaces/SmsController.php` — `21ac05bd59c0fa0a5a117f2b3a7efc2db8dcebfc`.
- `routes/sms.php` — `39744a63470d898ee9c876ba8c068f182529c2a7`.
- `docs/integrations/sms-provider-contract.md` — `8630126a4315a26229f364f2134faae5252c94c4`, `065c1df94d7ab6e84159df6e08c79881c8100be2`.
- Tests: `f78964c9e92d37f5dfcec3b3ddf224a74287e06d`, `b32a0d29984bf415a7b9232b2a0b181e164b8300`, `6995b932a0ad4d09c2b1791c4b227302a3f0ea8e`, `3157177f0c54bc117fbf8b69bfd0a60aada7eed2`, `1dd30481e316e256a3a231007261c951cfbe2d67`, `31a7fcd2fefc1e69892915fe70ad92c728e180b4`.

### Remaining integration work

- `SMS_PROVIDER_IDEMPOTENCY_SUPPORTED` remains false until a concrete Provider is selected and its contract/Sandbox proves the behavior. No live Provider credentials or end-to-end delivery verification are available.
- An uncertain send whose Provider response and message ID are both lost cannot be automatically correlated to a DLR. The manual reconciliation form is the safe fallback; provider-specific status lookup adapters remain unimplemented.
- Email remains configuration-only until a real transport is configured and a controlled delivery verification is available. OTA/Channel Manager and marketplace adapters remain contracts only, with no claims of external connectivity.
- Next: continue the financial reporting/reconciliation and commercial concurrency gaps, then finish remaining integration adapter/import and platform lifecycle controls before the final test matrix.

### Current refs

- Latest feature HEAD before this checkpoint update: `8868b3bb4f47290a505eff16c9e5029867de68cf`.
- Current observed `development`: `07293e6627cf90f207c569b90cca96a5247e3721`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature is 242 commits ahead / 362 behind `development`; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. `development` and `main` remain untouched.



## Grouped multi-line sales/purchase draft import — 2026-12-22

### Implementation

- Added additive migration `2026_12_22_090000_add_group_key_to_data_import_rows.php`: nullable 64-character SHA-256 group key plus a tenant/workspace/import/group/status index. Existing rows retain null and continue through the old per-row processing path.
- Added optional `BatchImportAdapter` contract for adapters that combine file rows into a single domain document. The normal `ImportAdapter::importRow` contract remains intact for other resources and legacy rows.
- Updated `OrderDraftImportAdapter` to implement the batch contract for both sales and purchase drafts. Rows sharing `source_reference` are grouped; party, warehouse, currency and source reference must be consistent; SKU, quantity and unit price are validated per line.
- Maximum group size is 100 order lines. Group size is counted before loading the full group into memory; oversize groups are rejected without materializing their payloads.
- DataImport preparation stores the group key on each row. During processing, all rows from one group are locked and revalidated together. If any row was invalid in Dry Run or becomes invalid before processing, all otherwise-valid siblings are rejected and no order is created.
- Successful group creation calls the regular `SharedOperationsService::createSale/createPurchase` once with all order items, inside the same DB transaction that updates each Import row. Each successful row points to the same order ID. The order remains a Draft: this import does not post sales, receive purchases, reserve stock or write ledger entries.
- Duplicate policy is applied once to the group: `skip` links every line to the existing order; `reject` rejects the group; `update` remains intentionally unsupported. Stable group idempotency protects retries.
- Sales and purchase adapter labels and `docs/integrations/order-draft-import.md` now describe the multi-line contract and backward compatibility.

### Files and commits

- Created `database/migrations/2026_12_22_090000_add_group_key_to_data_import_rows.php` — `e6ff698d3a87b773f7398c1f79a3b593d0c5b22d`.
- Created `app/Services/DataExchange/BatchImportAdapter.php` — `5675817b89ac86df0e237873787a93d64e5f2328`.
- Updated `app/Services/DataExchange/OrderDraftImportAdapter.php` — `f499b4fdcc98b374d3f9e0531b628dea56718b96`.
- Updated `app/Services/DataExchange/DataImportService.php` — `ad56ab167e14bd8f0475f7be863d6da83fab5c56`, `96bd0bda45f2f5ceea40759dfbf5fe8f64393e6b`, `bcb60ade33e1df6f1b58dd92ef9c430cee38c6d2`.
- Updated sales/purchase adapter labels — `b1863a7c9e0fc01d86df6cf94c1fa173119f2429`, `4822069486497146d8eb8c3eeb3a30ecc8a0ffba`.
- Updated `docs/integrations/order-draft-import.md` — `5f8f72d098ddb23be97ccad4c4bf845119188b89`.

### Regression coverage added (not executed)

- `tests/Feature/DataExchange/OrderDraftImportAdapterTest.php` — direct multi-line sales and purchase draft creation, line totals/item count, shared group key, duplicate skip, inconsistent group currency, and 101-line rejection. Commit: `b1e04d153607e3e788dfb97da0bb3b2352a62f07`.
- `tests/Feature/DataExchange/DataExchangeWorkflowTest.php` — upload/Dry Run/confirm/process of a two-line sale into one draft, both Import rows linking to the same order ID, and rejection of the whole group when one line has an unknown SKU. Commit: `0104a631f70111f661ed5cd292cdd6a61b50d5a8`.
- Tests are source additions only. PHPUnit/Pest, migrations, PHP lint, TypeScript, frontend build and E2E have not been run. They remain scheduled for the final consolidated test stage.
- Source review fixed two processing hazards before checkpoint: invalid-only groups are excluded from the pending group selection to avoid a non-terminating loop; oversize group counting happens before fetching group payloads to bound memory.

### Remaining constraints

- Imports create Drafts only. Taxes, discounts, foreign exchange conversion, stock reservation/receipt, fulfilment, payment and accounting posting remain owned by the regular order workflows.
- Provider/Marketplace connections remain inactive unless a concrete provider is selected and its official contract/Sandbox is available. No external sales channel connectivity is claimed.
- Next implementation: finish remaining import/export adapters and financial/commercial lifecycle gaps, then platform lifecycle/retention before the final test matrix.

### Validation and current refs

- No automated test or database migration was run in this continuation; no local checkout/runtime is attached to this session.
- Latest feature HEAD before this checkpoint commit: `5f8f72d098ddb23be97ccad4c4bf845119188b89`.
- Observed `development`: `e1b5df985950aeebbf35e8fd6d325bcd3da8deda`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature is 250 commits ahead / 367 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR has been performed. `development` and `main` remain untouched.



## Workspace-scoped Warehouse Import adapter — 2026-12-22

### Implementation

- Added `WarehouseImportAdapter` with catalog key `warehouses`, registered in the Laravel ImportAdapter registry and visible through the existing dynamic Data Exchange resource catalog.
- Accepted fields are `name` (required, up to 180 characters) and optional `branch_code`. Branch codes must resolve to an active Branch belonging to the current Tenant and Workspace.
- New warehouses are created via `SharedOperationsService::storeWarehouse`, preserving its operations permission, branch authorization, internal code generation and Audit trail. Lenya generates the immutable internal warehouse code; an imported file cannot overwrite or forge it.
- Duplicate detection uses name plus branch scope, so equal names in separate branches do not collide. Existing active warehouses are skipped for both skip/update policies (the import schema has no mutable fields beyond the duplicate identity); reject policy rejects them. An inactive same-name warehouse is rejected for manual review rather than silently reactivated.
- If a branch becomes inactive or disappears between Dry Run and processing, the row is rejected. The second lookup is Tenant/Workspace-scoped before calling the domain service.
- Import only creates Warehouse master data; it does not create opening stock, inventory movements, transfers, orders or financial entries. Those remain separate business workflows.
- Added `docs/integrations/warehouse-import.md` documenting mapping, permissions, duplicate policies and limits.

### Files and commits

- Created `app/Services/DataExchange/WarehouseImportAdapter.php` — `08bf1a10c65f445a20ab74708ce89fc8f4c02af7`.
- Scoped the post-Dry-Run branch lookup to the active Tenant — `60b0adc0ecc578ace417593d97898b1222d11820`.
- Registered the adapter in `app/Providers/AppServiceProvider.php` — `5806749a4820d0ad496e14aaca1e307d856ef5db`.
- Added the registry label in `app/Services/DataExchange/ImportAdapterRegistry.php` — `213f8a0ab11b5c0ba62d5c97ea26bd7d908bd355`.
- Added `tests/Feature/DataExchange/WarehouseImportAdapterTest.php` — `8783b813fc45e6cd28450beab0050527c284c056`; updated it to resolve the adapter through the real registry — `e0c5b7553179347189357c5f8f166305d63e9d91`.
- Created `docs/integrations/warehouse-import.md` — `8868b3bb4f47290a505eff16c9e5029867de68cf`.

### Validation

- Source review confirms Tenant/Workspace branch resolution and use of the existing domain service. No PHPUnit/Pest, PHP lint, migration, authorization integration test or end-to-end Import UI test was executed; all remain deferred to the final consolidated test stage.
- Regression cases added for new Workspace-wide Warehouse creation, internal code generation, duplicate skip/reject/update behavior, active-branch mapping, invalid branch rejection and service registration.
- No live WMS/provider connection is claimed. External warehouse codes are not persisted; the Import uses the source file only to resolve branch mapping and create a Lenya-generated internal code. A future external-code mapping table can be added when a concrete WMS contract is selected.

### Current refs

- Latest feature HEAD before this checkpoint update: `8868b3bb4f47290a505eff16c9e5029867de68cf`.
- Observed `development`: `e1b5df985950aeebbf35e8fd6d325bcd3da8deda`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: 254 commits ahead / 369 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR has been performed. `development` and `main` remain untouched.



## Closed bank statement row immutability — 2026-12-22

- Closed bank reconciliation runs were already immutable at the database layer, and new ledger postings were blocked from changing balances inside closed periods. A remaining gap allowed imported statement rows to be matched, allocated, ignored or restored after the period snapshot had been closed.
- Added a server-side closed-period guard to all five mutation paths in `FinancialDocumentService`: `ignoreBankTransaction`, `restoreIgnoredBankTransaction`, `matchBankTransaction`, `allocateBankTransaction` and `matchBankTransactionToCheque`.
- The guard scopes by Tenant, Workspace, bank account and transaction date; any row covered by an immutable reconciliation run is rejected with a validation error. Existing row status and audit history remain unchanged.
- Added a feature regression covering all five mutation paths after close, including cheque matching and preserving the pre-close ignored/unmatched statuses.
- Files changed: `app/Services/Financial/FinancialDocumentService.php`; `tests/Feature/Financial/BankReconciliationPeriodCloseTest.php`.
- Source-level checks: verified all four mutation paths call the guard and the regression method is present. No PHPUnit/Pest, PHP lint, migration, TypeScript or browser tests were run; all remain deferred to the consolidated final test stage.
- Implementation commits: `de5969ee4febb3bd8ebbf3b25bab275cb4325910`, `44149ed752d3d3c533c58f2b5bb79a9b1c234704`.
- Current observed `development` HEAD at this checkpoint: `79d0fbe0c7ade2ebcb3019c9c6da342c2d6083d0`; `main` HEAD remains `0339f608ea3055254128e7008210a1311838a14d`.
- The mission branch remains independent. No merge, rebase, cherry-pick, PR, or writes to `development` / `main` were performed.
- Next: continue closing financial reconciliation and cheque lifecycle gaps, then complete commercial, integration and platform lifecycle implementation before running the final consolidated test matrix.


## Cheque reconciliation period guard — 2026-12-22

- Extended the closed-period protection to `matchBankTransactionToCheque`; cheque matching can no longer mutate the status of a bank statement row after its reconciliation snapshot is closed.
- Expanded the existing regression to cover cheque matching alongside direct matching, multi-entry allocation, ignore and restore.
- Files changed: `app/Services/Financial/FinancialDocumentService.php`; `tests/Feature/Financial/BankReconciliationPeriodCloseTest.php`.
- Commits: `9f62060aa085673c361f95061d681df65381adf3`, `3827fab1c1768128b5c3ba541e2bb5e535b1c9eb`.
- Validation remains source-only; PHPUnit/Pest and PHP lint are still deferred to the final consolidated test stage.


## Price-list import duplicate-race hardening — 2026-12-22

- Source review found that the duplicate lookup performed during Dry Run could become stale before a grouped price-list Import was processed. A second Import could create the same `source_reference` in the meantime, causing policy handling to be skipped and the unique constraint to fail late.
- `PriceListImportAdapter::importGroup` now locks the current Workspace and re-queries `operations_price_lists` using the exact Tenant/Workspace/source reference before applying duplicate policy. The current record—not the Dry Run snapshot—drives `skip`, `update` or `reject`.
- `StoreCatalogExtensionService::createPriceList` now rejects an existing source reference with a field-level validation error before attempting insert; the database unique constraint remains the final integrity guard. Idempotent replay is checked first and remains supported.
- Added regressions for a stale Dry Run snapshot followed by a newly-created duplicate, including `skip` preserving the prior unit price and `update` changing it; added direct-create duplicate-reference validation. Existing tests also cover branch-scoped price export, supported currency precision, grouped item validation and source-reference round-trip.
- Added concurrency behavior to `docs/integrations/price-list-import-export.md`.
- Files changed: `app/Services/Operations/StoreCatalogExtensionService.php`, `app/Services/DataExchange/PriceListImportAdapter.php`, `tests/Feature/DataExchange/PriceListImportAdapterTest.php`, `docs/integrations/price-list-import-export.md`.
- Commits: `4025c063b5787e4d020df549c01f1b55062452a7`, `29b9cca147734ebbab126624de002e017a92788c`, `ebbe30d36dfffe877556443d4d0281b753e330cd`, `9755ef024b28cb362b6caa76556e3ea8a99da2fa`.
- Source-level verification only. PHPUnit/Pest, PHP lint, migration execution, TypeScript/build and browser checks remain unexecuted for the requested final validation phase. No CI status is claimed.
- At the time of this update, feature HEAD was `9755ef024b28cb362b6caa76556e3ea8a99da2fa`, `development` HEAD was `b6f367eb334d606a029fa108dac18cc1d3c3471a`, and `main` HEAD was `0339f608ea3055254128e7008210a1311838a14d`. The branch compare before this checkpoint commit was 277 ahead / 378 behind with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue financial reconciliation and commercial audit/concurrency gaps; proceed through integration and platform lifecycle work before the consolidated test matrix.


## Minimum sales gross-margin regression coverage — 2026-12-22

- Source review confirmed that the Workspace minimum gross-margin policy is enforced when a sale draft is created and revalidated at posting against the then-current weighted-average inventory cost. Existing operation feature tests had no direct regression coverage for either branch.
- Added shared test helpers to configure a 20% minimum gross-margin policy and receive valued USD stock using purchase/receipt workflows.
- Added `test_minimum_sales_margin_rejects_below_margin_draft_without_changing_inventory`: a sale priced below the required gross margin is rejected before a sales order is persisted; the valued stock quantity and average cost remain unchanged.
- Added `test_posting_revalidates_minimum_sales_margin_against_latest_weighted_average_cost`: a draft is valid at the original weighted-average cost; a later purchase receipt raises the current average cost and reduces the current margin below policy; posting is rejected and the order remains draft, with no receivable created and stock untouched by the failed post.
- File changed: `tests/Feature/Operations/SharedOperationsServiceTest.php`.
- Commit: `c9ae6f03c3a357ee11cb8550081671e8c29e29c6`.
- These are test additions only; PHPUnit/Pest, PHP lint, migration execution and the broader suite remain deferred and have not been run. No pass result is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `c9ae6f03c3a357ee11cb8550081671e8c29e29c6`; `development` HEAD was `dfc7c38a6d0f32ad0e981514fd74ef14851af5c2`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 279 ahead / 380 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: extend the financial reconciliation coverage and close remaining commercial return/audit edge cases; keep full validation for the final consolidated test phase.


## Foreign-currency cheque settlement FX snapshot coverage — 2026-12-22

- Added an integration regression in `tests/Feature/Financial/ChequeManagementTest.php` for an organization whose base currency is EUR, a USD receivable, a USD bank account and a USD incoming cheque.
- The scenario books the receivable at 1.2500, settles a partial USD cheque at its own recorded 1.5000 rate, and asserts the payment retains the cheque's exchange-rate snapshot and base amount (6.0000 EUR). It also checks the base-currency journal composition: cash debit 6.0000, receivable credit 5.0000, and realized FX gain credit 1.0000.
- The test then reverses the cheque settlement and verifies that the receivable balance is restored, the cheque is returned, and the original payment retains its FX/base-amount snapshot with reversal references.
- The existing Growth tracking retention test added in commit `88384099b98ee5374887cb5de09c2ba2984318b6` verifies the exact configured retention boundary and the 30-day minimum override behavior.
- Files changed since the previous checkpoint: `tests/Feature/Growth/GrowthPublicAcquisitionTest.php` (latest owner commit); `tests/Feature/Financial/ChequeManagementTest.php`.
- Commits: `88384099b98ee5374887cb5de09c2ba2984318b6`, `1759bd08dfa891e1e492214401ca737947b5c9e0`, `46632b6e919aa678a2db55a31c79aac82b96a647`.
- Source inspection verified that cheque registration stores a normalized FX rate and settlement passes that stored value into the existing receivable payment flow. Tests were added but not executed. PHPUnit/Pest, PHP lint, migrations and the consolidated test suite remain deferred; no test or CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `46632b6e919aa678a2db55a31c79aac82b96a647`; `development` HEAD was `8bf095ea953e404b672797701b43a2b81efe8bf4`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 283 ahead / 386 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue financial bank/cheque concurrency and FX reporting coverage, then close remaining commercial return/audit and integration/platform lifecycle gaps before the final consolidated test stage.


## Legacy FX report warning classification — 2026-12-22

- Corrected `BuildFinancialReport` so `assumedBaseCurrencyCount` counts only legacy entries whose own currency equals the Workspace base currency and whose immutable `base_currency` snapshot is absent.
- Foreign-currency legacy rows without `base_amount` remain excluded from base-currency totals and contribute to `missingConversionCount`; they are no longer also described as safely assumed base-currency entries.
- Added `test_base_report_distinguishes_legacy_base_entries_from_unconvertible_foreign_entries`, which simulates a legacy USD entry and an old EUR entry without FX snapshots. It asserts that only the USD face amount is consolidated, the EUR entry is counted as missing conversion, and the safe-assumption counter is one.
- Files changed: `app/Services/Financial/BuildFinancialReport.php`, `tests/Feature/Financial/FinancialReportTest.php`.
- Commits: `c6652eeef92cb5e856d57966dbc0aa6ae47609e0`, `bb188ff21499492fa398b06971965d43219e4a47`.
- Source inspection only. Tests, PHP lint, migrations and CI remain unexecuted as part of the final consolidated validation stage.
- At this checkpoint, feature HEAD before this checkpoint commit was `bb188ff21499492fa398b06971965d43219e4a47`; `development` HEAD was `8bf095ea953e404b672797701b43a2b81efe8bf4`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 286 ahead / 386 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue financial bank/cheque concurrency and multi-currency report coverage, then close remaining commercial return/audit and integration/platform lifecycle gaps before the final consolidated test stage.


## FX warning classification and sales return idempotency boundaries — 2026-12-22

- Corrected the legacy FX reporting warning count in `BuildFinancialReport`: `assumedBaseCurrencyCount` now counts only no-snapshot rows where the source currency is the Workspace base currency. Foreign legacy rows without `base_amount` remain excluded from consolidated totals and counted only under `missingConversionCount`.
- Added a regression with a legacy USD row and a legacy EUR row without FX snapshots; it verifies that only the USD face amount is included, with one missing-conversion warning and one safe legacy-base assumption.
- Added `test_sale_return_idempotency_allows_exact_replay_and_rejects_changed_payload`: an identical return request replay is a no-op, while reusing its idempotency key with a changed return quantity is rejected. It asserts no duplicate return row, stock movement, returned quantity, stock adjustment or audit event.
- Files changed: `app/Services/Financial/BuildFinancialReport.php`, `tests/Feature/Financial/FinancialReportTest.php`, `tests/Feature/Operations/SharedOperationsServiceTest.php`.
- Commits: `c6652eeef92cb5e856d57966dbc0aa6ae47609e0`, `bb188ff21499492fa398b06971965d43219e4a47`, `efc67d6e1d3b55f8367de335a00aefa97f9f5919`.
- Tests and PHP lint were not run; the consolidated test matrix remains deferred. No CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `efc67d6e1d3b55f8367de335a00aefa97f9f5919`; `development` HEAD was `6061d1a870ccc8345c40d98b9db9ce28a811b842`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 288 ahead / 387 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: improve the return/payment audit trail and broaden financial period-close/report regression coverage, then continue external integration and platform lifecycle work before final validation.


## Purchase return idempotency and refund linkage coverage — 2026-12-22

- Added `test_purchase_return_idempotency_replays_once_and_rejects_changed_financial_payload` in `tests/Feature/Operations/SharedOperationsServiceTest.php`.
- The test receives inventory against a USD purchase order, returns one of two units with a matching supplier refund, and replays the exact request. It asserts a single return document, one stock return movement, one returned-quantity increment, a linked financial ledger entry and one audit event.
- Reusing the same idempotency key with a changed income category is rejected before any second return or financial movement can be created. Stock, return quantity and audit count remain unchanged.
- File changed: `tests/Feature/Operations/SharedOperationsServiceTest.php`.
- Commit: `cebd343a276cd1790f7760abf053cef7972ecca7`.
- Test, PHP lint, migration and CI execution remain deferred to final consolidated validation; no pass result is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `cebd343a276cd1790f7760abf053cef7972ecca7`; `development` HEAD was `6061d1a870ccc8345c40d98b9db9ce28a811b842`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 290 ahead / 387 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: review payment/refund reversal audit integrity and expand financial period-close edge coverage, followed by remaining integration and platform lifecycle gaps before final validation.


## Sale margin snapshot audit trail — 2026-12-22

- Extended the immutable `operations.sale.posted` AuditEvent metadata with the sale currency, gross/discount totals, policy revision, approval levels/status, minimum-margin policy and whether enforcement was active.
- The same event now records one compact margin snapshot reference per inventory-tracked sale line: order-item ID, product ID, gross-margin percentage and valuation currency. It records valued/unvalued counts without duplicating raw unit-cost values into the audit metadata; the cost snapshot remains on the corresponding order item.
- Added `test_posted_sale_audit_records_policy_and_inventory_margin_snapshots`. It configures a 20% minimum margin, receives inventory at USD 8, posts a USD 12 sale, and checks the persisted unit-cost/margin snapshots and matching append-only audit metadata.
- Files changed: `app/Services/Operations/SharedOperationsService.php`, `tests/Feature/Operations/SharedOperationsServiceTest.php`.
- Commits: `28ce7c6fb29e99a6952e914789031f0740d19ac5`, `1c3cc46342e2b8b3346b68e6e5795f48a48bb632`.
- This is source-level verification only; PHPUnit/Pest and PHP lint have not been run. No CI success is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `1c3cc46342e2b8b3346b68e6e5795f48a48bb632`; `development` HEAD was `151d6c75194a1079f219c94f91e36967cb116197`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 293 ahead / 390 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue commercial refund/return audit integrity and financial bank period-close edge coverage, then proceed through external integration and platform lifecycle gaps before final validation.


## Return audit and financial-entry linkage — 2026-12-22

- Expanded both `operations.purchase.returned` and `operations.sale.returned` audit metadata with the final return amount, document currency, returned item count, whether a financial entry was created, and the linked refund/receipt ledger-entry ID (or null where no financial leg exists).
- The audit event now gives reviewers a direct reconciliation pointer to the created financial entry while retaining item-level quantity details in the return document/return-item records.
- Extended the purchase and sale return idempotency regressions to assert amount/currency/item-count metadata, financial-entry presence and the exact linked ledger ID; unchanged replays must still produce only one audit event.
- Files changed: `app/Services/Operations/SharedOperationsService.php`, `tests/Feature/Operations/SharedOperationsServiceTest.php`.
- Commits: `8f6da0eb8cdd2f49a4f2815ef3b9be777a60019c`, `1fad5d5c1a85b56c90838b54d96cf4626b7f87cd`.
- Source-level inspection only. PHPUnit/Pest and PHP lint remain deferred to final consolidated validation; no CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `1fad5d5c1a85b56c90838b54d96cf4626b7f87cd`; `development` HEAD was `151d6c75194a1079f219c94f91e36967cb116197`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 296 ahead / 390 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: inspect bank reconciliation overlapping-period and exact re-import boundaries, then continue remaining integration recovery and platform lifecycle improvements before final validation.


## Closed-period bank CSV re-import boundary — 2026-12-22

- Added `test_closed_period_allows_exact_statement_reimport_but_rejects_new_rows_atomically` in `tests/Feature/Financial/BankReconciliationPeriodCloseTest.php`.
- The scenario imports two identical-looking statement rows before close, relying on deterministic occurrence fingerprints, then closes their period with an explained ledger discrepancy.
- Re-importing the exact same file after close must count both rows as duplicates, create no new bank transaction and persist an import summary with zero imported rows/two duplicates.
- A mixed file containing an existing row plus a new transaction dated inside the closed period must be rejected. The test asserts the whole import transaction rolls back: no third import record, no third bank transaction and no partial new reference.
- File changed: `tests/Feature/Financial/BankReconciliationPeriodCloseTest.php`.
- Commit: `9e0e1695a669c7b0a4a44b55eb4b84a1475b2650`.
- Test, PHP lint and migration execution remain deferred to final consolidated validation; no pass result is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `9e0e1695a669c7b0a4a44b55eb4b84a1475b2650`; `development` HEAD was `151d6c75194a1079f219c94f91e36967cb116197`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 298 ahead / 390 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue integration retry/audit gaps and platform lifecycle controls, retaining all database, PHP and browser checks for the final validation stage.


## Webhook DNS pinning hostname canonicalization — 2026-12-22

- Hardened `WebhookUrlPolicy::resolve` so the normalized hostname is used both in the final HTTPS request URL and the `CURLOPT_RESOLVE` pin. The request path is retained, and an empty path is normalized to `/`.
- This closes a hostname-normalization mismatch for fully-qualified hostnames written with a trailing dot: the host checked against the allowlist and resolved to a public IPv4 address now matches the host actually passed to libcurl.
- Added `test_trailing_dot_host_is_canonicalized_to_the_dns_pinned_hostname`, using a local hostname and a controlled public-address predicate to assert the canonical URL, pinned host and port.
- Files changed: `app/Services/Integrations/WebhookUrlPolicy.php`, `tests/Unit/Integrations/WebhookUrlPolicyTest.php`.
- Commits: `dd1425311ae2a0e4d5c615dd7ea421495baf20ac`, `3af03c14680792bbbb900a829240b16d6acb1a9f`.
- Source inspection only; PHPUnit/Pest and PHP lint remain deferred to final consolidated validation. No CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `3af03c14680792bbbb900a829240b16d6acb1a9f`; `development` HEAD was `a58c52b5bda57c96c8ddb829d261b3eb20485a7e`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 301 ahead / 391 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue integration recovery/error-state audit and platform lifecycle controls before final consolidated tests.


## Platform workspace capacity and webhook retry-backoff regressions — 2026-12-22

- Added `test_workspace_capacity_metrics_report_multi_limited_and_unsubscribed_tenants_without_double_counting` in `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`.
- It creates two business Workspaces under the Growth multi-workspace entitlement, verifies both are within capacity, then simulates a legacy over-quota state after switching to the one-Workspace Business plan. It verifies one Workspace within the plan limit and one over quota, including the per-plan breakdown. It finally expires the subscription and verifies both Workspaces remain visible as usage with an explicit no-active-subscription count rather than being dropped from platform totals.
- Extended `test_stale_sms_webhook_and_import_workers_are_requeued_without_replaying_fresh_workers` in `tests/Feature/Integrations/CustomerIntegrationFailureStateTest.php` with a stale-looking Webhook already in `retrying` whose `next_attempt_at` is still in the future. Recovery must not dispatch it early or change its due timestamp/status.
- Files changed: `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`, `tests/Feature/Integrations/CustomerIntegrationFailureStateTest.php`.
- Commits: `58801ab2ffa18edbf8b0b3c08a85cc23431e1f9e`, `f7496ecba68fdc35e1ee13469427e0f930c8d5e7`.
- These are regression-test additions only. PHPUnit/Pest and PHP lint have not been run; full validation remains deferred. No CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `f7496ecba68fdc35e1ee13469427e0f930c8d5e7`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 304 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue platform lifecycle observability and external integration recovery safeguards; keep test execution for the final consolidated phase.


## Platform capacity and Webhook backoff regression coverage — 2026-12-22

- Added platform-admin workspace-capacity coverage for the Growth `multi` entitlement, the Business one-Workspace limit, an existing over-quota state after a plan downgrade, and an expired subscription. The assertions confirm old Workspaces remain visible in platform totals and are not silently treated as within capacity or dropped.
- Added a Webhook recovery edge case to `CustomerIntegrationFailureStateTest`: a retrying delivery whose `next_attempt_at` is still in the future must not be dispatched by stale-worker recovery, even when its `updated_at` is old. The existing due retry and stale sending scenarios remain covered.
- Files changed: `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`, `tests/Feature/Integrations/CustomerIntegrationFailureStateTest.php`.
- Commits: `58801ab2ffa18edbf8b0b3c08a85cc23431e1f9e`, `f7496ecba68fdc35e1ee13469427e0f930c8d5e7`.
- These are regression-test additions only. PHPUnit/Pest, PHP lint and browser/build tests have not been run; they remain deferred to the final consolidated validation phase. No CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `ba0e062b148078c9ad9527aaa822548c9a4d1ed2`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 305 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue financial reporting, payment integration and platform lifecycle coverage before the final consolidated test matrix.


## Vandar late renewal, refund and plan-change callback fencing — 2026-12-22

- Successful Vandar renewal reconciliation now verifies that the payment belongs to the current subscription record, authorization, plan and a strictly later billing period before applying a subscription transition. A confirmed debit from an older, duplicate or mismatched-plan period is still recorded as a paid Payment with its provider transaction ID and an explicit `stale_or_mismatched_period` skip reason, but cannot move the current subscription dates or plan backwards.
- The same current-period and plan validation is used for late Vandar refund callbacks before applying `past_due`; the old Payment is still recorded as refunded while a newer subscription period remains active.
- Post-reconciliation scheduling is skipped for successful Payments whose subscription transition was deliberately fenced, so a stale event cannot generate an additional renewal attempt.
- Added regressions for an older successful withdrawal, an older refunded withdrawal, and a successful payment created under the previous plan arriving after the subscription has moved to a newer plan. The existing late-failure regression remains in place.
- Files changed: `app/Services/Payments/VandarSubscriptionBillingService.php`, `tests/Feature/Payments/VandarSubscriptionBillingTest.php`.
- Implementation/test commits: `66d3624ef2e10dc5a5f1e45c2f277a2cb4aed6ac`, `39c9bfef6139c354d6a63eb0f10301ada3918880`, `6992226102ee5fb451f87bde75153fdc035ae9c4`, `51b30a9b33b6448cf31c80d9182f00cd12396475`, `ab0279ee28686e32c8a691cc20237a2422bbfe95`, `c4d4c3a1da0587e62531af212a61b847c139ca9d`, `2b58cfb85370a8861013a671b54a52517562d6e5`, `7dbb716b8ad197812d8090a7ae70f6b03712314a`. One duplicate test definition created during iteration was removed; the current test file has unique test method names.
- Source verification confirmed the stale-period guard exists in both successful and refund branches. PHPUnit/Pest, PHP lint and provider integration tests have not been run; all remain deferred to the final consolidated validation phase. No CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `7dbb716b8ad197812d8090a7ae70f6b03712314a`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 314 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: inspect Vandar refund reconciliation and provider event boundaries, then continue payment/integration lifecycle hardening before final validation.


## Vandar IPG refund notification reconciliation — 2026-12-22

- Implemented the documented Vandar refund `notify_url` callback at `POST /payments/vandar/refund/notify`. The callback is rate-limited, excluded from browser CSRF middleware, accepts form-data, and returns explicit JSON responses even when the provider does not send an `Accept: application/json` header.
- Refund submissions now include the callback URL derived from the configured `APP_URL`; production requires an HTTPS origin. The per-refund `payment_number` is a high-entropy random correlation token rather than a predictable Payment ID.
- The callback is not described as a signed webhook because the reviewed Vandar refund contract does not document a signature header. Instead, the notification is treated as a correlated provider hint: the opaque payment number, exact stored refund gateway transaction ID, and exact amount must all match before processing. This validation is backed by a Payment row lock and append-only provider event history.
- Each callback item is recorded idempotently with a provider event key scoped by Payment, refund transaction and callback ID. The Payment moves to `refunded` only after every requested item reaches `DONE` and the completed sum exactly equals the original Payment amount.
- Any failed refund item or fully resolved amount mismatch moves the Payment to `refund_failed` with `manual_review_required`; there is no automatic resubmission. Partial success remains visible in the stored refund item statuses and totals.
- Added regressions for multi-item completion, duplicate callback replay, mismatched transaction amount, and one failed item alongside a successful item requiring manual review. Existing refund request coverage now asserts the opaque token and configured callback URL.
- Files changed: `app/Services/Payments/VandarRefundService.php`, `app/Http/Controllers/Payments/VandarRefundNotifyController.php`, `routes/payments.php`, `tests/Feature/Payments/VandarRefundTest.php`, `docs/payments.md`.
- Implementation/test/doc commits: `9e7e276c3ceb20f33bbbabe7970ac5b2c36887cd`, `bf33dfcd055bfa3e8560f26c4c11620a973df1b4`, `9d9a1e77c1038782e45e5723f09588c0983fbade`, `372735d02f2d61df6c719f32d87a6dc7fb5ff7e3`, `c8050bc5b5438f9073adb7a958a176b20225110c`, `b3b2c7bb9b49fe9717cfb80f208143fc20c4adae`, `c9388f6fa49520cdc0995e42d71d79cb02d082de`, `86ac176d3b2e7b5af2d6efdbd882d203ea8d9433`, `d04d4fd4c4ce23bb19fba8faad12defdded55c4f`, `b83fa218487a3ef384e4542b666bb1e9f8f9cb75`, `6d7e4c6f44e52ee0c1edd733d90fbcee6fc2fda6`, `2709d6633e10b2e02f4863f9a2544fc5b0b5ef13`, `8334917d395704353d809b8fd4ab8e516af3b3a8`, `1868c8bceda5c757e0936192474ce55df85d53a86`.
- Provider reference: [Vandar refund API documentation](https://vandarpay.github.io/docs/refund/). It describes the optional notification URL and form-data callback after the refund result is determined. The provider docs do not describe a cryptographic webhook signature, so this implementation does not claim signature verification.
- Source inspection confirmed the route, HTTPS production URL gate, opaque random payment number, exact per-item correlation and unique test names. PHPUnit/Pest, PHP lint, migration and live/sandbox provider checks have not been run; they remain deferred to the final consolidated validation stage. No CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `1868c8bceda5c757e0936192474ce55df85d53a86`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 329 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue Vandar refund/manual-review lifecycle and financial integration edge cases, then complete remaining commercial/platform items before the final consolidated test matrix.


## Vandar refund callback replay, bounds and payment-history UX — 2026-12-22

- Final callback replay is now a semantic no-op even when the provider retries the same terminal refund item with a different callback ID. A conflicting terminal status for the same refund transaction remains rejected; duplicate processing does not append another provider event.
- Provider event identifiers are now bounded: the callback ID is SHA-256 hashed before composition with Payment and refund transaction IDs. A maximum-length callback identifier cannot overflow the `payment_events.provider_event_id` column.
- Callback URL preflight now rejects URLs longer than 2,048 characters, plus credentials, query strings and fragments, before the Payment is changed to `refund_pending` or any HTTP request is sent.
- Added regression coverage for a 255-character callback ID, semantic replay with a different callback ID, provider event-ID length bounds, and an overlong callback URL leaving Payment status and external request count unchanged.
- Updated the Plans payment-history labels for `refund_pending` and `refund_failed`, and expanded the owner-only payment-history test to verify these two states are shown distinctly rather than as unknown.
- Files changed: `app/Services/Payments/VandarRefundService.php`, `tests/Feature/Payments/VandarRefundTest.php`, `app/Http/Controllers/Plans/ShowPlansController.php`, `tests/Feature/Plans/PlansPageTest.php`.
- Commits: `291ba6d49136833471df9b6c4a1f5749c1525881`, `49c053744889342e64e2cd10826e8aba5684e05a`, `e7a0c2f1741991b36bc9a8d4b55f29a10a6e57b8`, `3c77c0abbe895ab147853c3b0448fc3059b8c050`, `6a4540bf674358469797630e63bb419defeade78`, `114f998ba828c28617342d1e3891a07cbdf24b91`.
- Source review confirmed the callback and UI mappings are present, and the Vandar refund test file currently has unique test method names. PHPUnit/Pest, PHP lint and provider sandbox checks remain unexecuted; final consolidated validation is still pending. No CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `3c77c0abbe895ab147853c3b0448fc3059b8c050`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 340 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue financial/payment integration hardening and the remaining commercial/platform lifecycle gaps before final consolidated validation.


## Vandar refund replay payload validation and manual-review state consistency — 2026-12-22

- A callback reusing an existing provider event ID is now accepted only when its refund transaction ID, amount and terminal status exactly match the stored PaymentEvent metadata. Reusing an event ID with a changed amount or status returns a validation error without changing the refund total or appending an event.
- Provider event IDs remain bounded with a SHA-256 digest of the callback ID, scoped by Payment and refund transaction. The regression suite exercises the maximum callback ID length and verifies the stored event identifier remains within the database column limit.
- A successful Vandar refund API response whose result rows are malformed, incomplete or do not sum exactly to the original Payment amount now moves the Payment from `refund_pending` to `refund_failed` while persisting the provider response and a `manual_review_required` marker under a row lock. The owner-facing payment history already maps this state to “بازپرداخت نیازمند بررسی”; it no longer misleadingly appears as an ordinary pending refund.
- Updated the mismatch-response regression to assert the manual-review Payment state and verify that a second request is rejected without another Vandar HTTP submission.
- Files changed: `app/Services/Payments/VandarRefundService.php`, `tests/Feature/Payments/VandarRefundTest.php`.
- Commits: `d6c64b89520b53327887655bb4f192590615851b`, `673a725104bf572d9fbf29d5b6bdc2ae4ca7111d`, `ed657011d7cde40968c036f212155c066b4466fc`, `c981f9ae20c742d1ba62674a6fe599d9e9b2024c`.
- Source-level inspection confirmed exact replay payload checks, bounded event IDs, the manual-review state transition and a unique set of Vandar refund test method names. PHPUnit/Pest, PHP lint, migrations and Vandar sandbox callbacks remain unexecuted and are reserved for final consolidated validation. No test or CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `c981f9ae20c742d1ba62674a6fe599d9e9b2024c`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 345 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue hardening payment reconciliation and the remaining commercial/platform lifecycle gaps before final consolidated validation.


## Vandar refund submission mismatch reason — 2026-12-22

- The initial Vandar refund submission response is now classified with a stable manual-review reason before persisting the returned rows: `invalid_or_incomplete_provider_result`, `empty_provider_refund_result`, or `provider_refund_total_mismatch`.
- When the response is malformed, empty or does not total the original Payment amount, the service reloads and locks the Payment, records the exact response summary and changes `refund_pending` to `refund_failed` (manual review) rather than leaving the owner-facing history in a misleading ordinary pending state.
- The change keeps the retry guard intact: a Payment marked for manual review cannot be submitted as a fresh full refund by calling the request operation again.
- Updated the existing partial/mismatched provider-response regression to assert the `refund_failed` status, `manual_review_required` provider state and explicit `provider_refund_total_mismatch` reason.
- Files changed: `app/Services/Payments/VandarRefundService.php`, `tests/Feature/Payments/VandarRefundTest.php`.
- Commits: `5a6273f68c0d037e67d7778b0e68f88c073f9e71`, `46770b02fcfd455e404ce76d2558dae886b6147a`.
- Source inspection confirmed the persisted reason and updated regression. PHPUnit/Pest, PHP lint and provider sandbox calls remain unexecuted; final consolidated validation remains pending.
- At this checkpoint, feature HEAD before this checkpoint commit was `46770b02fcfd455e404ce76d2558dae886b6147a`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 348 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue the remaining payment, financial-reporting and platform lifecycle gaps before final consolidated validation.


## Growth Tracking retention dry-run mode — 2026-12-22

- Added `--dry-run` to `growth:tracking-prune-events`. It uses the same retention-day clamp and cutoff as the real command, reports the eligible candidate count, and exits without deleting or mutating records.
- The normal prune path remains batch-limited and rechecks `occurred_at < cutoff` before deleting each selected ID. No purge command was executed during this work.
- Added `test_growth_tracking_retention_dry_run_reports_candidates_without_deleting_events`: an event older than the configured cutoff is reported, the exact-boundary event is not reported, and both database rows remain present after dry-run.
- Updated `docs/platform/data-retention-and-archival-policy.md` with safe preview commands and the existing 30–730 day / 100–5,000 batch bounds.
- Files changed: `app/Console/Commands/PruneGrowthTrackingEvents.php`, `tests/Feature/Growth/GrowthPublicAcquisitionTest.php`, `docs/platform/data-retention-and-archival-policy.md`.
- Commits: `bcab79596e9797e6a669bda86bc714e36ea819b0`, `e12bdcf72f4d22d94c564c19c230dd439011a4de`, `1c1835eba7b7714c4ead93a8c8089fa00be3b0ee`.
- Source inspection confirmed the dry-run branch returns before the delete loop. Tests, PHP lint and scheduler execution remain deferred to final consolidated validation; no pass result is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `1c1835eba7b7714c4ead93a8c8089fa00be3b0ee`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 352 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue platform retention safety, subscription lifecycle observability and remaining commercial integration gaps before final consolidated validation.


## Growth private media retention dry-run mode — 2026-12-22

- Added `--dry-run` to `growth:media-prune`. The preview uses the same expired-asset selection and batch limit as the actual command but performs no file deletion, database mutation or audit write.
- The eligible count excludes assets referenced by published Growth landing pages, current or revisioned platform articles, and assets stored outside the private `local/growth/media/` directory.
- Added `test_growth_media_prune_dry_run_counts_only_unreferenced_private_assets_without_mutating_data`. It creates one expired unreferenced asset and one expired asset referenced by a published landing page, expects only one eligible candidate, and asserts both files and rows remain present with no prune audit record.
- Updated `docs/platform/data-retention-and-archival-policy.md` with the preview command and its non-destructive behavior.
- Files changed: `app/Console/Commands/PruneGrowthMediaAssets.php`, `tests/Feature/Growth/GrowthMediaLibraryTest.php`, `docs/platform/data-retention-and-archival-policy.md`.
- Commits: `a42098f569c1a7f5055c92fb382b8c0036c9435e`, `732b84e31788ab6f89fa0b2faa635512daffc5fb`, `436be2827ee577688d3f9650aec1ee3c734275e9`.
- Source inspection confirmed both retention commands expose non-destructive dry-run paths and their tests assert no data/files are removed. No prune command, PHPUnit/Pest, PHP lint or scheduler was executed; final consolidated validation remains pending.
- At this checkpoint, feature HEAD before this checkpoint commit was `436be2827ee577688d3f9650aec1ee3c734275e9`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 356 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue platform retention observability and remaining payment/integration lifecycle gaps before final consolidated validation.


## Aggregate Growth retention observability in platform admin — 2026-12-22

- Added privacy-safe aggregate retention metrics to `PlatformAdminCapacityMetrics::overview()`, with schema guards for deployments where Growth tables have not yet migrated.
- Tracking summary exposes only configured retention days, calculated cutoff timestamp, total event count and events strictly older than the cutoff. The exact-boundary event is not counted as expired, matching the pruning command's `occurred_at < cutoff` condition.
- Media summary exposes total registered assets and assets whose `retention_until <= now()`. It is explicitly a date-based count rather than a claim that all are deletable; published landing pages and article/revision references may still block pruning.
- The dashboard controller passes this aggregate object to the admin page, and two cards display expired tracking events and media past their policy date. No Tenant IDs, visitor/session keys, file paths, hashes or media content are exposed.
- Added `test_growth_retention_overview_reports_aggregate_cutoff_counts_without_private_identifiers`: verifies old/boundary/recent event counts, expired/future/no-expiry media counts, the configured retention cutoff, and that only approved aggregate keys are returned.
- Files changed: `app/Services/PlatformAdmin/PlatformAdminCapacityMetrics.php`, `app/Http/Controllers/PlatformAdmin/PlatformAdminDashboardController.php`, `resources/js/pages/admin/dashboard.tsx`, `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`.
- Commits: `ebfff59c6f3dc4948a1af4ed80bc8e23e610b9bc`, `7ff023c456c3577fd6fa12c8a825a5919a012c3d`, `ded1034dff946eefed64d807426daa916ae2d419`, `0f7ef66c4c0ae95455d66bda10ab5190b90a35f8`.
- Source inspection verified the aggregate service method, controller binding, dashboard types/cards and a unique regression method name. PHPUnit/Pest, PHP lint, TypeScript/build and browser checks remain unexecuted and deferred to final consolidated validation; no CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `0f7ef66c4c0ae95455d66bda10ab5190b90a35f8`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 361 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue the remaining platform lifecycle, financial reporting and payment integration edge cases before final consolidated validation.


## Retention command execution observability — 2026-12-22

- Added the `platform_retention_status` operational ledger, with one summary row per Growth retention job. It stores the latest run mode/status, start/finish timestamps, selected/eligible/affected counts, last successful run and last failure timestamp/type.
- Added `RecordRetentionRunStatus` to record start, completion and failure transitions. Failure messages are deliberately not persisted because they may contain private storage paths, provider values or other sensitive fragments; only the exception class is retained.
- Both `growth:tracking-prune-events` and `growth:media-prune` now record dry-run and actual execution outcomes. Failures are marked and rethrown; the commands retain their existing retention cutoffs, batch limits and published-reference safeguards.
- Platform-admin capacity overview now includes the latest retention run summary for tracking and media. The dashboard displays the latest run status/time, last successful execution, affected counts and last failure type alongside aggregate expired-data counts. No tenant IDs, visitor identifiers, file paths or media hashes are exposed.
- Added `RetentionRunStatusTest` to verify successful and failed transitions, preservation of the last known successful run after a later failure, and exclusion of exception messages. Extended both Growth dry-run tests to assert the persisted run mode and candidate/affected counts.
- Files changed: `database/migrations/2026_12_22_120000_create_platform_retention_status_table.php`, `app/Services/PlatformAdmin/RecordRetentionRunStatus.php`, `app/Console/Commands/PruneGrowthTrackingEvents.php`, `app/Console/Commands/PruneGrowthMediaAssets.php`, `app/Services/PlatformAdmin/PlatformAdminCapacityMetrics.php`, `app/Http/Controllers/PlatformAdmin/PlatformAdminDashboardController.php`, `resources/js/pages/admin/dashboard.tsx`, `tests/Feature/PlatformAdmin/RetentionRunStatusTest.php`, `tests/Feature/Growth/GrowthPublicAcquisitionTest.php`, `tests/Feature/Growth/GrowthMediaLibraryTest.php`, `docs/platform/data-retention-and-archival-policy.md`.
- Source inspection confirmed both commands report run outcomes, the metrics expose aggregate-only fields and the dashboard displays success/failure status. Migration execution, PHPUnit/Pest, PHP lint, TypeScript/build and browser checks have not been run and remain deferred to the final consolidated validation phase. No CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `196faaae31837f60ec3b136b7b61afd3d325bbb2`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD was `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 379 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue payment/financial reconciliation and platform lifecycle gaps before final consolidated validation.


## Growth retention execution status ledger — 2026-12-22

- Added `platform_retention_status`, a bounded status ledger with one row per Growth retention job (`growth_tracking_events` and `growth_media_assets`). It tracks last-run mode/status, start and finish times, selected/eligible/affected counts, last successful run and last failure.
- Added `RecordRetentionRunStatus` to persist command start, completion and failure states. Failure metadata stores only the exception class, not the exception message, so private paths, tokens and provider payloads are not copied into platform-wide status.
- Both retention commands now record dry-run and actual outcomes; failures are marked and rethrown. Dry-run mode still does not delete or mutate Growth events, media assets or their audit rows.
- The admin capacity overview exposes the per-job latest-run summaries. The dashboard now shows last-run status and time, selected/eligible/affected counts, last successful timestamp and last failure type alongside privacy-safe aggregate retention counts.
- Added `RetentionRunStatusTest` for success/failure transitions, last-success preservation and safe failure metadata; extended the Growth tracking/media dry-run regressions to assert run status and counts; extended the admin metrics regression to verify run summaries are visible without sensitive values.
- Files changed: `database/migrations/2026_12_22_120000_create_platform_retention_status_table.php`, `app/Services/PlatformAdmin/RecordRetentionRunStatus.php`, `app/Console/Commands/PruneGrowthTrackingEvents.php`, `app/Console/Commands/PruneGrowthMediaAssets.php`, `app/Services/PlatformAdmin/PlatformAdminCapacityMetrics.php`, `app/Http/Controllers/PlatformAdmin/PlatformAdminDashboardController.php`, `resources/js/pages/admin/dashboard.tsx`, `tests/Feature/PlatformAdmin/RetentionRunStatusTest.php`, `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`, `tests/Feature/Growth/GrowthPublicAcquisitionTest.php`, `tests/Feature/Growth/GrowthMediaLibraryTest.php`, `docs/platform/data-retention-and-archival-policy.md`.
- Source-level verification passed for the schema fields, start/complete/fail wiring in both commands, admin controller/view binding, aggregate-only metrics and regression assertions. PHPUnit/Pest, migration execution, PHP lint, TypeScript/build and browser tests have not been run; no test or CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `fb9ec39c5d350e6166a6ff666d1b7d39222dc978`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD was `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 384 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue the remaining financial/payment integration and platform lifecycle gaps before final consolidated validation.


## Retention run-state history and administrator observability — 2026-12-22

- Added the `platform_retention_status` table and `RecordRetentionRunStatus` service. Each Growth retention job has one bounded operational summary row containing the current run status/mode, start/finish times, selected and eligible counts, affected count, last success and last failure type.
- Both Growth retention commands now register their run before querying, persist dry-run/execute results and mark failures before rethrowing. Dry-run records its own execution summary while leaving Growth Tracking rows, media files, media records and prune audit records untouched.
- Only exception class names are retained; exception messages are deliberately omitted to avoid storing filesystem paths, tokens or provider response fragments in global platform status.
- The platform capacity service returns the last-run/last-success/last-failure summary for each job, the admin controller passes it to the page, and the dashboard shows execution mode/status, timestamps, selected/eligible/affected counts and the last failure type beside aggregate retention counts.
- Extended both Growth dry-run tests to assert the persisted run status and counts. Added `RetentionRunStatusTest` to verify a later failure does not erase the last successful run and that exception message content is not persisted. Extended the capacity metrics test to verify the run summaries are exposed as aggregate-only data.
- Files changed: `database/migrations/2026_12_22_120000_create_platform_retention_status_table.php`, `app/Services/PlatformAdmin/RecordRetentionRunStatus.php`, `app/Console/Commands/PruneGrowthTrackingEvents.php`, `app/Console/Commands/PruneGrowthMediaAssets.php`, `app/Services/PlatformAdmin/PlatformAdminCapacityMetrics.php`, `app/Http/Controllers/PlatformAdmin/PlatformAdminDashboardController.php`, `resources/js/pages/admin/dashboard.tsx`, `tests/Feature/PlatformAdmin/RetentionRunStatusTest.php`, `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`, `tests/Feature/Growth/GrowthPublicAcquisitionTest.php`, `tests/Feature/Growth/GrowthMediaLibraryTest.php`, `docs/platform/data-retention-and-archival-policy.md`.
- Source-level verification confirmed schema fields, recorder methods, both command integrations, dashboard binding, failure-type-only storage and regression assertions. Migration execution, PHPUnit/Pest, PHP lint, TypeScript/build, browser and scheduler tests were not run and remain deferred to final consolidated validation. No CI pass is claimed.
- At this checkpoint, feature HEAD before this checkpoint commit was `aad19afcb0228ec537591763f56e27320d6ee177`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD was `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 385 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue payment integration and financial reconciliation edge cases before final consolidated validation.


## Stalled retention run alert — 2026-12-22

- The platform-admin retention summary now marks a job as `is_stale` when its most recent run remains in `running` for more than 30 minutes. The dashboard distinguishes this from an actively running command with a “متوقف‌مانده” label.
- This is observational only: it does not kill the process, retry the command, or mutate any Growth asset/event. The last-run record remains available for operational investigation.
- Added a regression verifying that a run older than 30 minutes is reported stale while a newly started run remains active; both database rows remain in `running`.
- Updated `docs/platform/data-retention-and-archival-policy.md` to document the threshold and non-intervention behavior.
- Files changed: `app/Services/PlatformAdmin/PlatformAdminCapacityMetrics.php`, `resources/js/pages/admin/dashboard.tsx`, `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`, `docs/platform/data-retention-and-archival-policy.md`.
- Source-level verification only. PHPUnit/Pest, migration, PHP lint, TypeScript/build and browser tests remain unexecuted and deferred to final consolidated validation.
- At this checkpoint, feature HEAD before this checkpoint commit was `ca6bd8c00757d9f2b09ce2643d837e4079e9b8ae`; `development` HEAD was `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main` HEAD was `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 389 ahead / 394 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or changes to `development` / `main` were performed.
- Next: continue the remaining payment/financial reconciliation and commercial integration items before final consolidated validation.


## Stripe failed-invoice validation and bounded webhook metadata — 2026-12-22

- Hardened `/webhooks/stripe` before event persistence: event IDs must be non-empty and fit the 255-character database column; event types must be non-empty and fit the 120-character column. Invalid signed envelopes receive HTTP 400 and are not written to the event ledger.
- The `invoice.payment_failed` handler now writes a failed-invoice Payment only when the invoice identifier is non-empty and bounded, amount due (or the documented total fallback) is a positive integer, and the provider currency is a three-letter code matching the existing subscription payment currency.
- Inconsistent invoice financial data is reported without creating a misleading Payment record. The valid, signed provider signal still transitions the linked subscription to `past_due`; no payment amount is inferred or converted.
- The positive-amount guard also avoids recording zero-amount invoice balances as failed Payment documents. Stripe documents that `amount_due` can be zero when customer credit or balance covers the invoice: https://docs.stripe.com/api/invoices/object.
- Added regressions for oversized event ID/type values, currency mismatch and zero amount; the existing valid failed-invoice behavior remains covered.
- Files changed: `app/Http/Controllers/Payments/StripeWebhookController.php`, `tests/Feature/Payments/StripeWebhookTest.php`, `docs/payments.md`, and this checkpoint.
- Source-level verification only: confirmed the bounded-envelope checks, strict amount/currency/identifier guard, unchanged signature verification and subscription transition path, and the new regression definitions. PHPUnit/Pest, PHP lint, migrations, frontend build and browser validation were not run; they remain deferred to the final consolidated validation phase.
- At this checkpoint, feature HEAD before this checkpoint commit was `bb8c4a83612e7d5c1712517d2e20cb124c2a526b`; the latest implementation/test commit was `cce94f3a93e55fb22f15cf73fe39de6241f67a11`. Current observed `development` HEAD was `bed9fd2f2080f869312f0d7791c8cd110b1a792c`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison before this checkpoint commit was 394 ahead / 399 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit or file change was made to `development` or `main`.
- Next: continue financial reconciliation/report completeness and commercial lifecycle/approval controls; retain final consolidated tests and Build for the final mission stage.


## Branch coordination refresh — 2026-12-22

- Re-read the live GitHub refs after the Stripe webhook hardening. The dedicated feature branch remains at `db32dcf8add4f211715ae7c14097e809f55fa2df` before this metadata-only checkpoint update.
- `development` advanced independently from the previously observed `bed9fd2f2080f869312f0d7791c8cd110b1a792c` to `b1492c57417eb785f23aeda8f03610291b8d3415`. This is parallel work; this branch has not fetched/rebased/merged it.
- Current comparison before this checkpoint update: 395 commits ahead / 400 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No work has been pushed to or committed on `main` or `development` by this mission.
- No implementation files changed in this refresh; no tests were run. Continue on the dedicated feature branch without integrating the independently moving `development` ref.


## Journal category snapshots and complete P&L category reporting — 2026-12-22

- `PostFinancialJournalEntry` now stores the mapped `financial_category_id` into each newly posted `ledger_lines.category_id`. The chart-account category mapping is read before locking and rechecked after locking; a concurrent mapping change rejects the full journal transaction rather than recording an inconsistent category snapshot.
- `BuildFinancialReport` now includes double-entry `journal` entries and reversals in category totals. Income uses credit-positive/debit-negative and expense uses debit-positive/credit-negative; because reversal lines swap their original sides, reversed journal values reduce the same category total.
- Historical journal rows with a null line-level category retain a non-mutating fallback through their chart account's current category mapping. New entries no longer depend on a future chart-account remapping for their category identity.
- Added `test_report_category_totals_include_journal_entries_and_their_reversals` with income/expense journal postings and a reversed expense journal. It asserts persisted category snapshots and the final category totals alongside the existing currency summary.
- Files changed: `app/Services/Financial/PostFinancialJournalEntry.php`, `app/Services/Financial/BuildFinancialReport.php`, `tests/Feature/Financial/FinancialReportTest.php`, `docs/architecture/financial-ledger-contract.md`, and this checkpoint.
- Source-level verification confirmed mapping snapshot persistence, revalidation under lock, journal/reversal branches in category aggregation, category fallback for prior entries, and the new regression definition. No PHPUnit/Pest, PHP lint, migration, frontend build or browser test was run; consolidated validation remains deferred until all four mission domains are implemented.
- At this checkpoint, feature HEAD before this checkpoint commit was `619750f0c18ab6ad0505560828a711c7ed988d82` and latest implementation/test commit was `767d6e983ac580bc6a716c6a0fe5c1e8bad9698a`. Current observed `development` HEAD was `1bfcc41596e9c4c7cb97d5091bdb507d3756f36c`; `main` HEAD remained `0339f608ea3055254128e7008210a1311838a14d`. The comparison before this checkpoint commit was 400 ahead / 408 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit was made to `development` or `main`; `development` continued advancing independently.
- Next: continue financial cheque/reconciliation and reporting edge cases, then close remaining commercial, external integration and platform lifecycle scope before final consolidated tests and merge-readiness review.


## Financial category snapshots and P&L reporting completeness — 2026-12-22

- `PostFinancialJournalEntry` now persists the selected chart account's `financial_category_id` into `ledger_lines.category_id`. It reads and rechecks both financial-account and financial-category mappings after row locks; a mapping race aborts the journal transaction instead of producing a mismatched category snapshot.
- `BuildFinancialReport` category totals now include double-entry `journal` rows and journal reversals. Income is credit-positive/debit-negative; expense is debit-positive/credit-negative. Reversal entries reduce the original category through their flipped sides.
- Historical journal rows without a line-level category continue using a non-mutating fallback through the chart-account category mapping.
- Regression `test_report_category_totals_include_journal_entries_and_their_reversals` covers income, expense, reversal, persisted category snapshots and report totals.
- Contract documentation updated: `docs/architecture/financial-ledger-contract.md`.
- Commits: journal snapshot `81333a69d7860bef61ba3150cae16683e24a3254`; category reporting `cdd72abc713335eabbb1875fcfd3ea9cbe5da689`; regression `767d6e983ac580bc6a716c6a0fe5c1e8bad9698a`; contract `619750f0c18ab6ad0505560828a711c7ed988d82`.

## Financial reference Data Exchange and domain permission fencing — 2026-12-22

- Added `PermissionAwareImportAdapter`; finance reference imports require both the standard Data Exchange `operations.manage` permission and `finance.manage`.
- Financial category, cost center, budget and exchange-rate Import adapters now use this permission contract. The Data Import catalog and history hide inaccessible resources. Permission is checked at upload, detail/status/preview, mapping, confirmation, error-report retrieval and queued execution; upload/mapping/confirm recheck it inside locked transactions. Worker execution rechecks at start and for each individual/grouped processing unit while locking the active membership row.
- Added a regression proving that a queued finance import, already confirmed while authorized, is failed without creating the financial category after its user loses the finance grant before the worker starts.
- Financial Categories: import through `CreateFinancialCategory` with duplicate recheck under Workspace lock; export is finance-only and Workspace-wide, never exposed to branch-only roles.
- Cost Centers: import through `CreateCostCenter`, resolves active branches by code and retains Lenya-generated center codes; apply rechecks stale Dry Run data. Export applies branch restrictions. The Adapter also requires `finance.manage`.
- Financial Budgets: import through `CreateFinancialBudget`, resolves active expense categories by name, validates amount/currency/dates and rejects active overlapping budget periods; an identical overlap can be skipped, while automatic update of an approved budget is not permitted. Export filters active state, currency, category name, date overlap and permitted branch.
- Exchange-rate history: Import/Export preserves base/quote currency, rate, effective/expiry dates, immutable revision, operator-declared source and source reference. The Import file must include `base_currency`, which is checked against the current Workspace base currency during both Dry Run and Apply. If that currency changes between the two stages, the row is rejected. Exact duplicate rows are idempotent no-ops; changed rates append a new revision. Import runs through `ManageWorkspaceExchangeRates::record`; no prior rate is updated/deleted and no live rate provider is invoked.
- Exchange-rate exports are finance-only and Workspace-wide; branch-restricted roles cannot list, create or download them. Direct API requests using a branch filter are rejected. The UI hides unsupported status/date controls for finance reference resources and exposes only the relevant filters.
- Data Export now validates and persists only resource-specific filters. UI, controller and adapters align for category type/active state, cost-center active state, budget currency/category/date/branch, and exchange-rate base/quote/source/date filters.
- Documentation added/updated: `docs/integrations/financial-category-import.md`, `docs/integrations/cost-center-import.md`, `docs/integrations/financial-budget-data-exchange.md`, `docs/integrations/financial-budget-export.md`, `docs/integrations/financial-exchange-rates-data-exchange.md`.
- New/extended regression files: `tests/Feature/DataExchange/FinancialCategoryImportAdapterTest.php`, `CostCenterImportAdapterTest.php`, `FinancialDocumentExportAdapterTest.php`, `FinancialExchangeRateDataExchangeTest.php`, and `DataExchangeWorkflowTest.php`.
- Source-level verification only: confirmed adapter registration, filter propagation, permission gates, worker fencing and branch-scope filters. PHPUnit/Pest, PHP lint, migrations, frontend TypeScript/build, browser validation and CI have not been run; they remain deferred to the final consolidated validation phase.
- No live payment, exchange-rate, SMS, email, marketplace or banking-provider connection is claimed from configuration or Import metadata alone.

## Current branch coordination and next steps — 2026-12-22

- Feature branch HEAD before this checkpoint update: `e1aaadb6879ad41757d4861ee2adf500b31d8210`.
- Current observed `development` HEAD: `2cd77c09b42db2908939e24f5d85e1c58ca09a47`; current `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Current GitHub comparison before this checkpoint commit: 470 commits ahead / 444 behind `development`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. The branch remains intentionally diverged; do not reconcile or rebase it without explicit authorization.
- No merge, rebase, cherry-pick or PR was performed. No commit/file changes were made to `development` or `main`; `development` advanced independently.
- No tests, migrations, PHP lint, frontend build or CI were executed in this continuation. No passing result is claimed.
- Next: continue closing financial bank/cheque/report gaps, commercial lifecycle and return controls, provider-independent integration recovery and platform subscription/backup/retention operations. When implementation scope is complete, run the consolidated test/migration/lint/build/security matrix, correct failures, refresh this checkpoint and only then request the owner's explicit merge permission.


## Privacy-safe cheque register Data Exchange — 2026-12-22

- Added `FinancialChequesExportAdapter`, resource key `financial_cheques`, with permission `cheques.view`. It is registered in the shared ExportAdapter registry and exposed in the Data Exchange catalog for users whose workspace role grants this specific capability.
- Export rows are tenant/workspace-scoped and honor branch membership, selected branch, direction (`incoming` / `outgoing`), currency, cheque status, due-date range and server-side search.
- The export contains cheque direction/number, bank and counterparty names, account label (not account number/reference), branch code/name, amount/currency/recorded FX rate, issue/due dates, status, external reference and creation timestamp.
- It deliberately omits database IDs, linked payable/receivable IDs, current-holder reference, internal note and private bank-account references.
- Payroll privacy is enforced independently of payroll-view permissions for this general export: cheques are excluded when their direct `payable_id` points to a payable with `payroll_slip_id`, and also when any immutable cheque-settlement allocation links the cheque to a payroll payable. This covers the legacy primary-payable link and allocation-only multi-document settlements.
- Added the direction filter end-to-end: Data Export filter normalization and enum validation, controller request validation/payload, UI direction and currency controls, and resource registration. Date/status/branch filters use the existing shared export pipeline.
- Added `tests/Feature/DataExchange/FinancialChequesExportTest.php` covering registry permission, branch filtering, direction/currency/status filtering, permitted account label and absence of sensitive fields, exclusion of primary payroll-linked cheques, and exclusion of payroll cheques reachable only through a settlement allocation.
- Added `docs/integrations/financial-cheque-export.md` defining fields, filters, branch rules and payroll privacy boundary.
- Files changed: `app/Services/DataExchange/FinancialChequesExportAdapter.php`, `app/Providers/AppServiceProvider.php`, `app/Services/DataExchange/DataExportService.php`, `app/Http/Controllers/Workspaces/DataExchangeController.php`, `resources/js/pages/workspaces/data-exchange/index.tsx`, `tests/Feature/DataExchange/FinancialChequesExportTest.php`, and `docs/integrations/financial-cheque-export.md`.
- Source-level verification confirmed adapter registration, `cheques.view` permission selection, tenant/workspace/branch scoping, both payroll exclusion subqueries, filter propagation and regression method definition. PHPUnit/Pest, PHP lint, migrations, frontend TypeScript/build, browser checks and CI were not run; they remain deferred to the final consolidated validation phase.
- At this checkpoint, feature HEAD before the checkpoint update was `87a24f8751f4013b419cdd4cca17ce1ee1ca5401`. Current observed `development` HEAD was `75ae76f43a4f78a9464c0bcf04f1ce94a6721653`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 479 ahead / 452 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit or file change was made to `development` or `main`.
- Next: continue cheques/bank reconciliation lifecycle and financial report gaps, then finish the commercial, provider-independent integration recovery and platform administration items before final consolidated tests and explicit merge-readiness review.


## Bank reconciliation transaction Data Exchange export — 2026-12-22

- Added `FinancialBankTransactionsExportAdapter` under resource key `financial_bank_transactions`, permission `finance.view`, and registered it in `AppServiceProvider`.
- Export rows are tenant/workspace-scoped and filtered through the owning bank account's branch. Branch-restricted users can export only accounts assigned to their allowed branches; an empty branch scope returns no rows. Workspace/branch names are joined with tenant/workspace keys.
- Safe fields include transaction date, internal account label, branch code/name, signed statement amount, currency, statement description, external reference, reconciliation status, derived match type (`ledger`, `allocation`, `cheque`, `ignored`, `unmatched`), allocation count and import timestamp. Internal row/account/ledger IDs, fingerprints, matcher identity and private ignore reason are not exported.
- Added resource-specific currency filter and strict `unmatched`/`matched`/`ignored` status validation. Existing date, branch and server-side search filters are applied to statement rows. The Data Exchange UI now provides bank-status and currency controls; cheque direction remains exclusive to cheque exports.
- Export history is hidden from users without `finance.view`; branch-scoped users retain access only to branch-owned account transactions. No financial row status, reconciliation allocation or closed-period snapshot is mutated by export.
- Added `tests/Feature/DataExchange/FinancialBankTransactionsExportTest.php` for multi-branch import/export, signed amount preservation, tenant/branch scope, private metadata omission, status/currency/date/search filters, persisted filter normalization and invalid filter rejection. Added `docs/integrations/financial-bank-transaction-export.md` with field, permission and privacy contract.
- Files changed: `app/Services/DataExchange/FinancialBankTransactionsExportAdapter.php`, `app/Providers/AppServiceProvider.php`, `app/Services/DataExchange/DataExportService.php`, `resources/js/pages/workspaces/data-exchange/index.tsx`, `tests/Feature/DataExchange/FinancialBankTransactionsExportTest.php`, and `docs/integrations/financial-bank-transaction-export.md`.
- Source-level verification confirmed adapter registration, `finance.view`, tenant/workspace/branch query predicates, safe selected columns, match-type calculation, currency/status handling and UI binding. PHPUnit/Pest, PHP lint, migrations, frontend TypeScript/build, browser validation and CI were not run; they remain deferred to the final consolidated validation phase.
- At this checkpoint, feature HEAD before the checkpoint update was `20a1f465dd9f4d9a18f2691cad4dc34fd7cbb7b8`; latest implementation commit was `92165d21903369e62f4232a851e6878d6443bd6c`. Current observed `development` HEAD was `52080f44ae158444d64427269e52daff393a27bf`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 488 ahead / 469 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue remaining cheque/bank reconciliation history and financial report coverage, then proceed through commercial lifecycle, integration recovery and platform administration gaps before final consolidated tests and explicit merge-readiness review.


## Immutable bank reconciliation period-close Data Exchange export — 2026-12-22

- Added `FinancialBankReconciliationRunsExportAdapter` under resource key `financial_bank_reconciliation_runs`, permission `finance.view`, and registered it in the shared ExportAdapter catalog.
- The export reads only immutable closed-period snapshots and includes account/branch labels, period, currency, opening balance, statement movement/calculated/closing balance, statement and ledger differences, matching counters, terminal close status, discrepancy reason and closed timestamp.
- Tenant and Workspace are always scoped. Branch-restricted users see only runs with a branch inside their allowed branch IDs; Workspace-wide (`branch_id = null`) close records are not exposed to branch-only users. An empty branch scope returns no rows.
- Internal run ID, `idempotency_key`, `payload_hash`, and creator ID are omitted. The export does not recalculate or mutate any snapshot, statement row, ledger entry, allocation or period state.
- Added currency and terminal-status filters (`closed_balanced`, `closed_with_discrepancy`), period-overlap date filtering, branch and account-label search; Data Exchange UI exposes the matching status and currency controls. Finance export history is hidden from users without `finance.view`.
- Added `tests/Feature/DataExchange/FinancialBankReconciliationRunsExportTest.php` for balanced and discrepant close snapshots, tenant/workspace/branch scope, immutable value preservation, omission of internal keys, currency/status/date/search filters and invalid-filter rejection. Added `docs/integrations/financial-bank-reconciliation-export.md` with the contract.
- Files changed: `app/Services/DataExchange/FinancialBankReconciliationRunsExportAdapter.php`, `app/Providers/AppServiceProvider.php`, `app/Services/DataExchange/DataExportService.php`, `resources/js/pages/workspaces/data-exchange/index.tsx`, `tests/Feature/DataExchange/FinancialBankReconciliationRunsExportTest.php`, and `docs/integrations/financial-bank-reconciliation-export.md`.
- Source-level verification confirmed adapter registration, `finance.view`, tenant/workspace/branch predicates, snapshot field projection, status/currency filters, UI controls and regression definitions. PHPUnit/Pest, PHP lint, migrations, frontend TypeScript/build, browser validation and CI were not run; they remain deferred to the final consolidated validation phase.
- At this checkpoint, feature HEAD before the checkpoint update was `97192d3683f322e9f915b1d5ac2373b9a9e5c8e2`; latest implementation commit was `111fff03ebf95232ec4e67a6094fd255ecf63ba0`. Current observed `development` HEAD was `27999b07408fcdf8beaadc6061ac4cb80ea20c3d`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 495 ahead / 471 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue financial cheque and multi-currency reporting completeness, then remaining commercial lifecycle, integration recovery and platform administration scope before the final consolidated validation and explicit merge-readiness decision.


## Fixed asset register Data Exchange export — 2026-12-22

- Added `FixedAssetsExportAdapter` under resource key `fixed_assets`, permission `finance.view`, and registered it in the shared ExportAdapter catalog.
- Export rows are tenant/workspace-scoped and respect the asset's branch. Branch-restricted users see only assets assigned to their allowed branch IDs; Workspace-wide (`branch_id = null`) assets are not exposed to branch-only users. An empty branch scope returns no rows.
- Safe fields include asset code, name/category, manufacturer/model/serial, acquisition date/cost/currency, source reference, branch code/name, custodian display name, location, lifecycle status, disposed date, revision and last-update time.
- Internal database ID, creator ID, numeric custodian ID, private notes and disposal reason text are omitted. Only a boolean `has_disposal_reason` is exported to show whether the disposal record carries a reason without exposing its contents.
- Added currency and strict lifecycle status filters (`active`, `idle`, `maintenance`, `disposed`), acquisition-date range, branch and server-side search. Data Export history is hidden from users without `finance.view`.
- Added `tests/Feature/DataExchange/FixedAssetsExportTest.php` for multi-branch register export, disposed lifecycle snapshot, privacy field omission, status/currency/date/search filters, branch-only scope, persisted filter normalization and invalid-filter rejection. Added `docs/integrations/fixed-assets-export.md` with the field, permission and privacy contract.
- Files changed: `app/Services/DataExchange/FixedAssetsExportAdapter.php`, `app/Providers/AppServiceProvider.php`, `app/Services/DataExchange/DataExportService.php`, `resources/js/pages/workspaces/data-exchange/index.tsx`, `tests/Feature/DataExchange/FixedAssetsExportTest.php`, and `docs/integrations/fixed-assets-export.md`.
- Source-level verification confirmed adapter registration, `finance.view`, tenant/workspace/branch query predicates, safe export projection, privacy boolean for disposal reason, UI filters and regression definitions. PHPUnit/Pest, PHP lint, migrations, frontend TypeScript/build, browser validation and CI were not run; they remain deferred to the final consolidated validation phase.
- At this checkpoint, feature HEAD before the checkpoint update was `5f253857cc915128d614e9fa51eaaf07e10cb5c8`; latest implementation commit was `276f7b4751bac17364c170ac6011be4490266c29`. Current observed `development` HEAD was `638a9fe8a3b3842e665880959674c76c9afccedb`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 502 ahead / 476 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue financial cheque/reconciliation and reporting completeness, then close remaining commercial order lifecycle, provider-independent integration recovery and platform subscription/backup/retention tasks before consolidated tests and explicit merge-readiness review.


## Fixed asset register Data Exchange import and export — 2026-12-22

- Added `FixedAssetImportAdapter` and registered it alongside the `FixedAssetsExportAdapter` under the shared resource key `fixed_assets`. Import explicitly requires `finance.manage` in addition to the Data Exchange `operations.manage` gate; `DataImportService` rechecks the adapter permission before processing and again while each row is applied.
- Import uses `WorkspaceFixedAssetService::create`, preserving active Tenant/Workspace membership, finance entitlement, branch access, initial `registered` event and revision. It accepts a workspace-local asset code, name/category, manufacturer/model/serial, acquisition date/cost/currency, source reference, branch code and location. It does not accept internal database IDs, custodian IDs, notes, disposal reason, disposal state or a caller-supplied lifecycle history.
- Dry Run duplicate findings are advisory; the importer locks the Workspace and rescans the normalized asset code before applying the row. `skip` preserves the existing record. `update`/`reject` do not overwrite existing fixed-asset history. A branch deactivated after Dry Run is rejected at apply time.
- Added `tests/Feature/DataExchange/FixedAssetImportAdapterTest.php` for domain permission declaration, registration event creation, row-level duplicate recheck, no-update semantics, invalid source values and branch deactivation between Dry Run and apply. Added `docs/integrations/fixed-asset-import.md` with field map, lifecycle boundary and financial non-posting guarantees.
- Export and Import share the key `fixed_assets` in their separate registries. Export is `finance.view`-only and branch scoped; it omits database IDs, creator/custodian numeric IDs, private notes and disposal reason text (only a boolean presence marker is included). The Data Exchange docs separately define Import and Export contracts.
- Files changed for Import: `app/Services/DataExchange/FixedAssetImportAdapter.php`, `app/Providers/AppServiceProvider.php`, `app/Services/DataExchange/ImportAdapterRegistry.php`, `tests/Feature/DataExchange/FixedAssetImportAdapterTest.php`, and `docs/integrations/fixed-asset-import.md`.
- Source-level verification confirmed adapter registration, exactly one Import catalog label, `finance.manage` enforcement by `DataImportService`, Workspace lock and duplicate rescan, reuse of the domain service, branch-code revalidation, and regression definitions. PHPUnit/Pest, PHP lint, migrations, frontend TypeScript/build, browser validation and CI were not run; they remain deferred to the final consolidated validation phase.
- At this checkpoint, feature HEAD before the checkpoint update was `ac465583ffd5e44599cb22518beb4e32fc56aebb`; latest implementation commit was `3829aeb3592c82bf1a3886d4a1fc201c7705aa99`. Current observed `development` HEAD was `0057f073dc6f3618dd2169c210da485fc83587be`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 510 ahead / 480 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue financial cheque/reconciliation and reporting completeness, then remaining commercial order lifecycle, provider-independent integration recovery and platform subscription/backup/retention tasks before consolidated tests and explicit merge-readiness review.


## Financial opening-balance Data Exchange import and export — 2026-12-22

- Added `FinancialBalanceItemImportAdapter` and `FinancialBalanceItemsExportAdapter` under resource key `financial_balance_items`; both are registered in the separate Import/Export registries.
- Import requires `finance.manage` in addition to the standard `operations.manage` permission. `DataImportService` checks the PermissionAware adapter before processing and again in each row transaction.
- Import fields are `kind` (`asset`/`liability`), name, required source reference, active main/counter Chart Account codes, positive amount, effective date and optional active branch code. The currency is the Organization's base currency and amount normalization follows its currency precision/rounding policy; the file cannot choose an FX rate or internal account/branch IDs.
- Import locks the Workspace and chart accounts, re-resolves branch code and rescans the source reference after Dry Run. It creates the item through `FinancialDocumentService::createBalanceItem`, which posts a balanced double-entry journal and the linked balance item plus audit in the same transaction. The internal idempotency key is deterministically derived from Tenant, Workspace and source reference.
- Exact duplicate payload with `skip` is a no-op; an altered payload under the same source reference and all `update`/`reject` duplicate policies are rejected. A branch deactivated after Dry Run is rejected before any financial write.
- Export requires `finance.view`, is tenant/workspace and branch scoped, and includes type/name/reference, both account codes and labels, amount/base currency, effective date, branch labels and status. Internal balance-item ID, journal-entry ID, creator, idempotency key and payload hash are not exported. Export has kind/currency/date/branch/search filters.
- Added `tests/Feature/DataExchange/FinancialBalanceItemsDataExchangeTest.php` for balanced journal posting, audit evidence, exact replay, changed-payload rejection, invalid code/date/amount, inactive-branch rejection, tenant/branch-scoped export, private-field omission and filter persistence. Added `docs/integrations/financial-opening-balance-import-export.md`.
- Files changed: `app/Services/DataExchange/FinancialBalanceItemImportAdapter.php`, `app/Services/DataExchange/FinancialBalanceItemsExportAdapter.php`, `app/Providers/AppServiceProvider.php`, `app/Services/DataExchange/ImportAdapterRegistry.php`, `app/Services/DataExchange/DataExportService.php`, `app/Http/Controllers/Workspaces/DataExchangeController.php`, `resources/js/pages/workspaces/data-exchange/index.tsx`, `tests/Feature/DataExchange/FinancialBalanceItemsDataExchangeTest.php`, and `docs/integrations/financial-opening-balance-import-export.md`.
- Source-level verification confirmed adapter registration, exactly one Import catalog label, finance.manage checks at job and per-row stages, chart/branch scoping, stable reference idempotency, domain-service journal posting, finance.view export access, private projection and UI/controller filter binding. PHPUnit/Pest, PHP lint, migrations, frontend TypeScript/build, browser validation and CI were not run; they remain deferred to the final consolidated validation phase.
- At this checkpoint, feature HEAD before this checkpoint update was `4e3411d1a3809672b53626515415068491bb1524`; latest implementation/test commit was `351cf2becf30808dd2420ecf5b2c13e78eb0acb7`. Current observed `development` HEAD was `81259fed4efaf20ca2e87646f01a0de46d3828e5`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 521 ahead / 486 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue financial cheque/reconciliation and reporting completeness, then remaining commercial order lifecycle, provider-independent integration recovery and platform subscription/backup/retention tasks before consolidated tests and explicit merge-readiness review.


## Procurement quote integrity revalidation at award and order conversion — 2026-12-22

- `WorkspaceProcurementService::awardQuote` and `convertToPurchaseOrder` now share `assertQuoteStillMatchesRequest`; the checks run inside the same transaction that awards or creates the purchase order.
- The helper revalidates the quote validity date, quote/request currency, current supplier active state and supplier type, full one-to-one product coverage, unique product rows, current product active/inventory status, exact requested unit and quantity, unit-to-stock conversion, each line total and the overall quote total. Supplier, request/quote items and products are locked before the final decisions.
- Purchase-order conversion now locks the selected awarded quote and retains a Collection of validated quote lines for the existing purchase creation mapping. Failed validation leaves the request awarded and does not create a purchase order.
- Extended the end-to-end procurement workflow regression in `tests/Feature/Procurement/ProcurementPolicyTest.php`: it now deactivates the supplier after quote submission, mutates quote currency and quantity before award, deactivates the supplier after award, and mutates an awarded line before conversion. Each case must fail without advancing status or creating a purchase order; the restored valid snapshot then converts using the existing flow.
- Added `docs/integrations/procurement-quote-integrity.md` describing the revalidation points, fields and failure semantics.
- Files changed: `app/Services/Procurement/WorkspaceProcurementService.php`, `tests/Feature/Procurement/ProcurementPolicyTest.php`, and `docs/integrations/procurement-quote-integrity.md`.
- Source-level verification confirmed both award and conversion call the shared helper, conversion preserves the required collection type, supplier/currency/products/quantities/line totals/quote total are rechecked, and regression cases preserve the no-purchase-order invariant. PHPUnit/Pest, PHP lint, migrations, frontend build and CI remain unexecuted and deferred to the final validation stage.
- At this checkpoint, feature HEAD before the checkpoint update was `c8de984e68cd9131b0f120d1542d994de234d383`; latest implementation/test commit was `9b98f12a2d5e888f8736f2f942d9474616d8b3eb`. Current observed `development` HEAD was `c1f53e1fc1af25ea70e70797c07748381360e1bd`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 527 ahead / 491 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue cheque/bank reconciliation completeness, procurement/operations lifecycle edges, integration recovery and platform subscription/backup/retention gaps before final consolidated tests and explicit merge-readiness decision.


## Financial account directory Data Exchange import and export — 2026-12-22

- Added `FinancialAccountImportAdapter` and `FinancialAccountsExportAdapter` under resource key `financial_accounts`, registered through the shared ImportAdapterRegistry and ExportAdapterRegistry.
- Import requires `finance.manage` in addition to the generic Data Exchange `operations.manage` permission. It accepts only account display name, account type (`cash`, `bank`, `wallet`, `other`), three-letter currency and optional active branch code. Account creation reuses `CreateFinancialAccount`, preserving Workspace/branch authorization, Chart of Accounts mapping and audit evidence.
- Duplicate identity is case-insensitive name + type + currency + branch scope, rechecked after locking the Workspace at apply time. `skip` preserves the existing record; `update`/`reject` do not overwrite an existing account. A branch deactivated after Dry Run is rejected.
- Import intentionally excludes account numbers, bank reference hints, institution names, personal-workspace account IDs and `shared_account_id`; it never auto-links a business account to a personal account. Shared-account identity remains an explicit finance workflow.
- Export requires `finance.view`, is tenant/workspace/branch scoped, and includes only account display name, type, currency, branch labels, active status, boolean shared-identity marker and creation time. Internal account IDs, shared_account_id, institution name, reference hint and account-number data are not selected or exported. Filters include currency, active/inactive status, creation date, branch and server-side search.
- Added `tests/Feature/DataExchange/FinancialAccountsDataExchangeTest.php` for chart mapping and audit, duplicate recheck, update/reject semantics, invalid values, deactivated-branch protection, branch-scoped export, private bank-reference omission, persisted filters and invalid status/currency rejection. Added `docs/integrations/financial-account-import-export.md`.
- Files changed: `app/Services/DataExchange/FinancialAccountImportAdapter.php`, `app/Services/DataExchange/FinancialAccountsExportAdapter.php`, `app/Providers/AppServiceProvider.php`, `app/Services/DataExchange/ImportAdapterRegistry.php`, `app/Services/DataExchange/DataExportService.php`, `resources/js/pages/workspaces/data-exchange/index.tsx`, `tests/Feature/DataExchange/FinancialAccountsDataExchangeTest.php`, and `docs/integrations/financial-account-import-export.md`.
- Source-level verification confirmed adapter registration, exactly one Import catalog label, finance.manage filtering via PermissionAwareImportAdapter and DataImportService, finance.view export gate, tenant/workspace/branch predicates, date/currency/status handling, exclusion of internal/bank reference fields and regression definitions. PHPUnit/Pest, PHP lint, migrations, frontend TypeScript/build, browser validation and CI were not run; they remain deferred to the final consolidated validation phase.
- At this checkpoint, feature HEAD before the checkpoint update was `8cbd00ce2a8d4aecc22024ef306da45fa21799f5`; latest implementation/test commit was `8cbd00ce2a8d4aecc22024ef306da45fa21799f5`. Current observed `development` HEAD was `28963ffd8bde9b7f43364c3dcbbdc990180eed5b`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 540 ahead / 494 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue cheque/bank reconciliation completeness, financial lifecycle/reporting edge cases, remaining commercial approvals/returns, integration recovery and platform subscription/backup/retention gaps before final validation and explicit merge-readiness decision.


## Independent MySQL concurrency coverage for sales, receipts and returns — 2026-12-22

- Extended `tests/Support/OperationsMutationWorker.php` with independent-worker scenarios for `sale-post`, `purchase-receipt`, `sale-return` and `purchase-return`. Existing worker barriers ensure the requests enter their mutation paths concurrently using separate Laravel application processes and database connections.
- Added `test_concurrent_sale_posting_depletes_inventory_and_posts_cost_once`: races two finalizations of the same draft; asserts exactly one success and one expected conflict, the sale reaches `posted`, one sale stock movement and one COGS journal link exist, and on-hand quantity is reduced once.
- Added `test_concurrent_purchase_receipt_does_not_duplicate_receipt_stock_or_payable`: races the same full receipt; asserts one success/one conflict, one receipt header/item, one supplier payable and exactly one inventory receipt quantity.
- Added `test_concurrent_exact_sale_return_replay_creates_one_return_and_one_stock_movement` and `test_concurrent_exact_purchase_return_replay_creates_one_return_and_one_stock_movement`: two identical concurrent return requests must both complete as safe idempotent replays while creating one return document, one line/movement, a single returned-quantity increase and one audit event.
- Files changed: `tests/Support/OperationsMutationWorker.php`, `tests/Feature/Operations/OperationsConcurrencyTest.php`.
- These concurrency tests are explicitly MySQL-only in the existing test fixture and require `proc_open`; they skip on other drivers. They have been authored but not executed. No PHPUnit/Pest, PHP lint, database migration, frontend build or CI result is claimed.
- At this checkpoint, feature HEAD before this checkpoint update was `4fe57697c5d51ae55fc37b46fcdadb27e427331f`; observed `development` HEAD was `cab273f5710d954be0c2368115066faba1be21c3`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 572 ahead / 505 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue closing the cross-module sales/purchase/cash/ledger reconciliation matrix and the remaining integration/platform lifecycle work before the final test matrix and explicit merge-readiness decision.


## Cash-shift ledger reconciliation and concurrent close boundary — 2026-12-22

- Added `test_cash_shift_close_reconciles_direct_movements_and_advanced_journals` to `tests/Feature/Operations/SharedOperationsServiceTest.php`. It posts normal cash-in/cash-out movements and advanced journal debits/credits to the cash account, verifies the expected ledger close is 13.0000, rejects a differing cash count without a reason, then closes with an explicit discrepancy reason and snapshots the -1.0000 difference.
- Extended `tests/Support/OperationsMutationWorker.php` and `tests/Feature/Operations/OperationsConcurrencyTest.php` with a mixed-scenario worker run to race a cash movement against shift close. The assertion verifies the shared shift-row lock produces one of two consistent outcomes: the movement commits before close and is included in expected closing balance, or close commits first and the movement is rejected.
- Files changed: `tests/Feature/Operations/SharedOperationsServiceTest.php`, `tests/Support/OperationsMutationWorker.php`, `tests/Feature/Operations/OperationsConcurrencyTest.php`.
- Source inspection verified both mixed-scenario workers use the same readiness barrier and distinct operation dispatch, the close uses an explicit discrepancy reason, and the resulting expected balance assertion is conditional on the single movement's final state. These tests are written but not executed; final MySQL 8.4 concurrency validation remains pending.
- At this checkpoint, feature HEAD before this checkpoint update was `d3acf959fa404559b2cea3730554c6fc079daa53`; observed `development` HEAD was `cab273f5710d954be0c2368115066faba1be21c3`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 577 ahead / 505 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue closing sales/purchase/payment and cash-shift reconciliation edge cases, then complete integrations/platform operational work before the final test matrix and explicit merge-readiness decision.


## Immutable general accounting-period close and Stripe incomplete-event retry hardening — 2026-12-22

### General accounting-period close

- Added `financial_accounting_period_closures` with tenant/workspace-scoped date range, per-currency debit/credit totals, entry/line counts, SHA-256 snapshot hash, close actor/time and idempotency evidence. SQLite/MySQL triggers block update/delete; rollback refuses while closure evidence exists.
- Added `CloseFinancialAccountingPeriod` and `AssertFinancialAccountingPeriodOpen`. Closing is limited to active business Workspaces and Workspace-wide finance managers. Dates use the Organization timezone; only completed periods (end date before local today) are eligible. Overlapping periods and changed-payload idempotency replays are rejected.
- The close transaction locks the Workspace and validates every entry in the period has at least two valid positive debit/credit lines and exact per-entry balance. It calculates exact decimal totals by currency, verifies every entry has lines, stores the immutable snapshot and writes audit evidence.
- The period guard is connected to ordinary financial transactions, advanced journal postings and ledger reversals. Reversals of old entries are still allowed when posted in a currently open period; a reversal timestamp inside a closed period is rejected. Existing bank reconciliation guards remain independent and both apply where relevant.
- Added a Persian RTL page at `/workspaces/{workspace}/financial-periods`, route/controller, a conditional link from business Workspace financial reports, and a read-only snapshot list. Personal financial aggregate reports do not offer a Workspace-level close action. Branch-only finance viewers can access the page only with reports.view, but receive no Workspace-wide snapshot totals and cannot close a period.
- Added finance-only Data Exchange export resource `financial_accounting_periods`. It streams immutable per-currency snapshot rows, hides internal IDs/idempotency/payload hashes, is restricted to Tenant/Workspace, and is unavailable to branch-only users. CSV/XLSX formula neutralization is inherited from the shared SpreadsheetWriter.
- Added regression coverage in `tests/Feature/Financial/FinancialAccountingPeriodCloseTest.php` and `tests/Feature/DataExchange/FinancialAccountingPeriodsExportTest.php` for balanced snapshot, immutable DB guards, exact replay, no overlap, malformed/unbalanced legacy entries, current/future period rejection, backdated transaction/journal/reversal rejection, current-open-period reversal behavior, branch privacy and safe export.
- Documentation: `docs/architecture/financial-ledger-contract.md`, `docs/integrations/financial-accounting-period-export.md`.
- Follow-up source review found and fixed test defects before execution: removed a duplicate PHP test method and corrected a fixture helper that referenced an undefined variable. The period export query now uses a database cursor instead of materializing all closures.
- Implementation commits include migration `e1d72f99a802ea50b7aae949e6d42eb07e2424de`; close/guard services `ac7d1edf4d5f64e18e80d9406f2909568bc00df7`, `02feb5e38781d688b2ef952bd1e75ee843682ee0`; journal/transaction/reversal integration `0d316ba049932acfcf9006dfdedbc9d2b9da4bde`, `26810b9b11629633cd32dce32ebe7b7003c6706e`, `e5367190e619baa79bbc7352c81e6e31b82fb88d`; UI/routes `ebc99462482c42ed7c7342fb19d829299b7b9ab5`, `2169451e52883382f56b2fd8de733f968ebc2b35`, `0800a1a0318c8b149415feb5d64ec9e5146d23d6`; Data Exchange `84083a2b5f857772dead0ffc5ad3edcd1d884960`, `989a6ca4776e454baaa56789937fc5c97e567b8d`, `05168297e759a8027ec0365585ae7d71fdee79bc`.

### Stripe incomplete event recovery

- `StripeWebhookController` previously acknowledged any `QueryException` when a row with the same event ID existed, even if a legacy/incomplete event still had `processed_at = null`. That could strand an event instead of allowing Stripe to retry.
- The catch path now acknowledges a duplicate only if the matching Stripe event is durably marked processed. A DB failure during replay of an incomplete event is rethrown, leaving it eligible for another signed delivery.
- Added `test_incomplete_stripe_event_is_not_acknowledged_when_processing_fails` using a SQLite trigger to simulate failure when writing `processed_at`; asserts the request fails and the incomplete row remains. Updated `docs/payments.md` with the retry contract.
- Files changed: `app/Http/Controllers/Payments/StripeWebhookController.php`, `tests/Feature/Payments/StripeWebhookTest.php`, `docs/payments.md`.
- Commits: controller `e2a1835e4dc670ffb64c04028f98a2d30326cbf5`; regression `c381e06c7d9d3dfb4e72eb40070b6bfec3969c6e`; documentation `8139a7a459d4a20ee4c6f934214fb8be7c0bac59`.

### Validation and branch state

- Source-level verification confirmed period guards, UTC/local-date conversion, Workspace-wide authorization, immutable snapshot triggers, exact decimal comparisons, branch-snapshot privacy, streaming Data Exchange export, Stripe `processed_at` acknowledgement, and unique test method declarations.
- PHPUnit/Pest, PHP lint, migrations, MySQL 8.4 concurrency tests, TypeScript/frontend build, browser validation and CI were **not run**. All remain part of the final consolidated validation phase; no passing result is claimed.
- At this checkpoint, feature HEAD before this metadata commit was `8139a7a459d4a20ee4c6f934214fb8be7c0bac59`; latest observed `development` HEAD was `1bdffe2ba645dedf63c0100cd1b362553c1ffed7`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Compare before this checkpoint commit: 626 ahead / 521 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue cross-module sale/purchase/cash/ledger reconciliation and the remaining integration/platform lifecycle work before final validation and an explicit merge-approval request.


## MySQL race coverage for general accounting-period close versus ledger posting — 2026-12-22

- Added the `accounting-period-close` independent process scenario to `tests/Support/OperationsMutationWorker.php`, reusing the existing readiness barrier and independent Laravel/MySQL connections.
- Added `test_accounting_period_close_serializes_with_a_concurrent_ledger_transaction` in `tests/Feature/Operations/OperationsConcurrencyTest.php`. One worker posts a backdated financial transaction while another closes that completed period.
- The test asserts the close always commits, the posting either commits before close or is rejected by the closed-period guard, and the final immutable closure's entry/line counts match the persisted ledger for the entire date range. If the post won the Workspace lock first, the snapshot contains both entries and the larger balanced amount; if close won first, the competing post is absent and the original snapshot amount remains. It also checks per-currency debit/credit totals stay balanced.
- Both ledger posting and period close lock the same Workspace row before writing/closing, so this test specifically verifies their shared serialization boundary under two real connections. The regression is MySQL-only under the existing concurrency test setup and requires `proc_open`.
- Files changed: `tests/Support/OperationsMutationWorker.php`, `tests/Feature/Operations/OperationsConcurrencyTest.php`.
- Commits: worker scenario `456e53b4592cb6805d85c5a6a6da62034abd57a4`; race regression `63cc8cce316552da8792b026b619bb7426851569`; outcome assertions and raw idempotency key check `1db74598f2c03c6c0bfa4f53596a0b5852e7bb0f`, `cd1103922f6b996c71f95d6846fbcfec1890cc30`, `30dbecb38f95f6e15df1903f05d951a7c0c291f2`.
- Source-level verification confirmed the worker dispatch is registered, the test method name is unique, its posting/close payloads target the same completed UTC period, the idempotency lookup uses the actual stored raw key contract, and it checks both legal outcomes against the final closure snapshot. MySQL concurrency execution has not been run; no pass is claimed.
- Current feature HEAD before this checkpoint update was `30dbecb38f95f6e15df1903f05d951a7c0c291f2`; `development` was `7a3eb0192a6e35a883a13a0677dcedf6b877352b`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Compare before checkpoint commit: 637 ahead / 524 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue cross-module sale/purchase/cash/ledger reconciliation and remaining integration/platform lifecycle work before final validation and an explicit merge-approval request.


## Accounting snapshot integrity, AP/AR lock order and terminal Export failures — 2026-12-22

### Accounting-period snapshot integrity
- Added `FinancialAccountingPeriodSnapshotHash` with a canonical SHA-256 contract over Tenant/Workspace IDs, period dates, entry/line counts and sorted currency totals. Currency totals are normalized to uppercase three-letter codes, integer counters and fixed four-decimal debit/credit strings.
- `CloseFinancialAccountingPeriod` now uses the shared hash service when persisting a close. The close history read model verifies every saved snapshot before showing totals; if verification fails, the UI receives `integrityValid=false` and an empty currency-total collection.
- `FinancialAccountingPeriodsExportAdapter` verifies each stored snapshot before yielding any row; a mismatch raises a permanent ValidationException and prevents corrupted close data from being exported.
- Extended `FinancialAccountingPeriodsExportTest` to seed a deliberately mismatched hash, assert close history hides its totals and assert Export rejects the corrupted row.
- Files changed: `app/Services/Financial/FinancialAccountingPeriodSnapshotHash.php`, `app/Services/Financial/CloseFinancialAccountingPeriod.php`, `app/Services/DataExchange/FinancialAccountingPeriodsExportAdapter.php`, `resources/js/pages/workspaces/financial-periods/index.tsx`, `tests/Feature/DataExchange/FinancialAccountingPeriodsExportTest.php`, `docs/integrations/financial-accounting-period-export.md`.

### AP/AR payment lock ordering and concurrency
- `FinancialDocumentService::payPayable` and `receiveReceivable` now lock the Tenant-scoped Workspace row before payable/receivable, financial-account and journal rows. This matches the global order used by accounting close, cash-shift close and journal posting and avoids reverse lock acquisition around payment operations.
- Added a concurrent worker dispatch for payable payments. Regression coverage races payable payment against cash-shift close and against accounting-period close. For the accounting-period race, the payment carries an explicit `paid_at` inside the prior closed-date candidate: either the payment commits first and appears in the immutable currency snapshot, or the close commits first and the payment is rejected with no payment/ledger row.
- Existing accounting-close-versus-ledger-posting test now asserts the closure snapshot's currency totals remain balanced and that the observed worker outcome matches whether the transaction record exists.
- Files changed: `app/Services/Financial/FinancialDocumentService.php`, `tests/Support/OperationsMutationWorker.php`, `tests/Feature/Operations/OperationsConcurrencyTest.php`.

### Permanent data-export validation failures
- `DataExportService::build` now classifies both AuthorizationException and ValidationException as terminal failures. It removes any partial output file, marks the owned export row failed, clears the processing lease and does not enqueue a retry. Unexpected operational exceptions retain the existing retry/recovery path.
- Added `test_permanent_snapshot_validation_failure_marks_export_failed_and_removes_partial_file`, using an adapter that emits one partial row and then raises ValidationException. It asserts the persisted Export is failed, no processing lease or file path remains, partial Storage output is removed and a failure Audit event is present.
- Files changed: `app/Services/DataExchange/DataExportService.php`, `tests/Feature/DataExchange/DataExportPermanentFailureTest.php`.

### Validation status and branch coordination
- Source inspection only: verified canonical snapshot generation and verifier usage in close, history and Export; branch-only snapshot suppression; Workspace-first payment locks; worker dispatch and assertions for both AP/AR concurrency races; and the terminal-validation versus transient-error branch in DataExportService.
- No PHPUnit/Pest, PHP lint/Pint, migration, MySQL 8.4/SQLite, TypeScript/build, browser test or CI run has been executed. The new and existing regressions remain pending final consolidated validation.
- Latest feature HEAD before this checkpoint update: `01246815b2e425d2fab70e5f024f46ae0b449bff`. Current observed `development`: `04fdea6535af415259ae90285947a9f98d39acf8`; `main`: `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 646 ahead / 527 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue cross-module payment/refund/reconciliation coverage, then complete all remaining integration/platform operations, run the consolidated test matrix and perform a final divergence/merge-readiness review before requesting explicit owner permission.


## Legacy FX review permission-aware UI — 2026-12-22

- Branch: `feature/lenya-financial-commercial-platform`.
- Base HEAD before this slice: `e7f689c83f9608ae4825514185967e055b7d8e6e`.
- Implementation commit: `a96eba4713be3dc04e29a32c2c4c83520518493d`.
- Frontend contract commit: `2c774795233e82044cd8aa523e83c516c3f9eb93`.
- The legacy ledger FX review page now renders the Snapshot submission form only when the server-provided `canManage` capability is true. Users with report-view permission but without workspace-wide finance management retain the historical-entry read view and receive a read-only status notice; they no longer see a mutation control that the backend would reject.
- Passed the same server capability from `ListLegacyLedgerFxEntries` to each entry card. The mutation service continues to independently re-check `finance.manage` and workspace-wide scope; UI state is not treated as an authorization boundary.
- Added frontend contract assertions for the conditional form, the read-only status message, and the backend workspace-wide authorization guard. The contract test is already included by `npm run test:frontend:contracts`.
- Files changed: `resources/js/pages/workspaces/financial-legacy-fx/index.tsx`, `tests/Frontend/Financial/financial-module-contract.test.mjs`, and this checkpoint.
- Verification: GitHub source inspection confirmed the page prop is wired through and the backend continues to enforce workspace-wide finance authorization. The frontend contract was added but **not executed** in this GitHub-only environment. No typecheck, browser, PHP, database or CI pass is claimed.
- Latest observed development HEAD: `212bdb0343b8ad1115d6cd4039fa17b55c13509c`; main HEAD: `0339f608ea3055254128e7008210a1311838a14d` (main unchanged by this work).
- Current comparison against development: ahead `674`, behind `541`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase, merge or PR was performed.
- Next: continue cross-module financial/commercial reconciliation and complete the remaining integration/platform lifecycle requirements. Run the consolidated test matrix only after implementation is complete.


## AP/AR effective payment timestamp normalization and idempotency hardening — 2026-12-22

- `FinancialDocumentService::payPayable` and `receiveReceivable` now normalize optional `paid_at` / `received_at` values in the Workspace timezone, produce canonical UTC instants for idempotency and payment-row persistence, and pass normalized Workspace-local timestamps into journal posting so UTC conversion happens consistently once.
- The AP/AR request payload hashes now include an explicitly supplied effective UTC timestamp. Different ISO offsets that identify the same instant are treated as the same replay; a different instant under the same idempotency key is rejected before any second Payment or ledger entry is created.
- When the caller omits the effective date, the server still records a concrete `now` timestamp in the Payment row and journal but hashes the input date as null. This preserves exact retries after time advances. Legacy payment rows whose prior payload hash omitted the date are accepted only for no-date retries; they cannot bypass a replay containing a supplied date.
- `AdvancedFinancialController` now validates optional `paid_at` and `received_at` with the date rule for AP/AR payment endpoints.
- Added `test_ap_ar_payment_idempotency_includes_normalized_effective_timestamp` in `tests/Feature/Financial/FinancialAccountTest.php`. It covers equivalent offsets, different timestamp rejection, no-date replay after time advances, simulated legacy payload hashes, and the persisted UTC timestamp for both payable and receivable payments.
- Files changed: `app/Services/Financial/FinancialDocumentService.php`, `app/Http/Controllers/Workspaces/AdvancedFinancialController.php`, `tests/Feature/Financial/FinancialAccountTest.php`, `docs/architecture/financial-ledger-contract.md`, and this checkpoint.
- Source-level verification confirmed both payment methods hash and persist canonical UTC dates, the controller accepts the optional date field, the legacy fallback is restricted to no-date retries, and the new regression method is unique. PHPUnit/Pest, PHP lint and database tests were not run; they remain deferred to final consolidated validation.
- Implementation/test commits: service normalization and persistence `25c0e066c56dd1e6761dd0aba3383647f7104512`, namespace correction `4156135bb59c532ac13f7af44ad70f9529534941`, no-date retry compatibility `b8b75a96a5a8e550638d0f43b4d5b919e380b797`, legacy replay fallback `e7f689c83f9608ae4825514185967e055b7d8e6e`; controller `e21a94e8ddb9c443b499aaac84d28cb1335dca2b`; regression `736bf6eb4ed39e30b8fb84804ac21bf36b7bacc9`, default/legacy replay coverage `282177cbfd6fc9b83e8b322236497aa2efacebd0`, `9544222b3ea117d10967480054541cfff98f6c5c`; documentation `212e49e786154791fcf988920587841de70494c9`.
- At this checkpoint, feature HEAD before this metadata commit was `9544222b3ea117d10967480054541cfff98f6c5c`; latest observed `development` HEAD was `212bdb0343b8ad1115d6cd4039fa17b55c13509c`; `main` remained `0339f608ea3055254128e7008210a1311838a14d`. Comparison before this checkpoint commit: 676 ahead / 541 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: continue cross-module settlement/refund/reconciliation gaps and remaining external/platform operational work; run consolidated validation only after all implementation domains are complete.


## CSV export formula-injection regression, security dependency remediation, and CI syntax repair — 2026-12-22

- Active branch: `feature/lenya-financial-commercial-platform`; branch HEAD immediately before this checkpoint update: `6e66c7edac5904d648fd2adce7ac4ee3f3a70afc`.
- Updated `tests/Feature/DataExchange/SpreadsheetWriterSecurityTest.php` to use the exact PSR-4 namespace `Tests\\Feature\\DataExchange`; CI had warned that the first version's over-escaped namespace was not autoloadable. The corrected file verifies that the shared CSV writer prefixes formula-like text in headers and cells (including leading whitespace/tab) while preserving ordinary negative decimals, numeric values and SKU-like strings. This is a regression test for the existing `SpreadsheetWriter::safeRow` defense; the implementation itself already neutralizes formula starters for CSV and XLSX output.
- Added test initially in commit `4d269b822381002d62148b498f74ac0f754395bf`; corrected namespace and tab string in `48e9a543c2a58e9388a5d5e2ecb520a53ae4696d`.
- Resolved two Composer advisories discovered by CI. `composer.lock` now records `laravel/fortify v1.45.0` (previously v1.44.0; fixed package commit `d798e92bf0ff36e230e2d4c522517d8794678bd7`) and `league/commonmark 2.11.1` (previously 2.10.11; fixed package commit `8e4f42619bc20a38add5d6b901420d5fea19b98d`). Both updated package manifests were checked against their tagged Composer metadata; dependency requirements remain unchanged. Root `composer.json` was not changed and the lock content hash remains `909637882e66ae0e15f08643aa653618`.
- Lockfile security remediation commit: `628e48b69cd374c032f8e5b8cfa2432f0a72b63f`.
- Fixed an independent syntax error exposed by the prior full-suite CI run: `tests/Feature/DataExchange/FinancialDocumentExportAdapterTest.php` started a new public test method before closing the preceding method. Added only the missing method terminator, preserving the tests and statements already present. Commit: `f4451a662a9464d02bd3dd2142c3cfd8ab06cedc`.
- Prior CI evidence: run `51210164971` (commit `48e9a543...`) failed the SQLite PHPUnit suite with `syntax error, unexpected token "public"` at `FinancialDocumentExportAdapterTest.php:49`; that defect was fixed in `f4451a662a9464d02bd3dd2142c3cfd8ab06cedc`. Run `51210164953` was the Security Audit for the pre-lock-update commit `48e9a543...`, so its findings for Fortify 1.44.0 and CommonMark 2.10.11 do not assess the updated lockfile.
- Latest CI for `f4451a662a9464d02bd3dd2142c3cfd8ab06cedc` at checkpoint time: `tests` run `51210407991` = in progress; `operations-mysql` run `51210408018` = in progress; `security-audit` run `51210408108` = queued. No success is claimed until these complete. No local PHPUnit, Composer audit, migration, frontend or browser test was run in this GitHub-only environment.
- Files changed in this slice: `tests/Feature/DataExchange/SpreadsheetWriterSecurityTest.php`, `composer.lock`, `tests/Feature/DataExchange/FinancialDocumentExportAdapterTest.php`.
- Current observed `development` HEAD: `42628a6da5feebf95560c5a3c9337096279b65a5`; current observed `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`. Comparison at this snapshot: ahead `685`, behind `544`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No changes were made to `development` or `main`; no merge, rebase, cherry-pick or PR was performed. No database or production data was touched.
- Next: inspect the CI results for the current HEAD; fix any confirmed failures, then continue the remaining financial/commercial and platform coverage. Keep the consolidated mission-wide test matrix until implementation of all four domains is complete.


## AP/AR payment reversal implementation, integration boundaries, and CI remediation — 2026-12-22

### Financial payment reversals
- Added generic payable/receivable payment reversal application methods in `FinancialDocumentService`, workspace-scoped POST actions in `AdvancedFinancialController`, and throttled routes under `/financial-payables/{payable}/payments/{payment}/reverse` and `/financial-receivables/{receivable}/payments/{payment}/reverse`.
- Reversal uses workspace/document/payment locks, tenant/workspace scoping, branch and payroll boundaries, a compensating journal entry, decimal-safe restoration of `paid_amount` / `received_amount`, document status recalculation, a reason, an idempotency key and payload hash, and an Audit event. Same-request replay returns the original reversal journal; key reuse with a changed payload and duplicate reversal are rejected.
- Direct reversal detects cheque-linked payments through the legacy settled-cheque event and immutable settlement-allocation table, and requires the cheque-specific reversal path. The cheque service now opts into the dedicated AP/AR reversal guard and records actor, reason, deterministic settlement/payment idempotency key and payload hash for every affected payment.
- Added payment-history UI actions and display of reversal timestamps, journal references and reasons to AP/AR pages. The UI is permission-gated; the backend remains authoritative.
- Added feature and frontend contract coverage for direct AR reversal, balance restoration, audit metadata, idempotent replay, different-payload rejection and cheque-flow isolation. A longer reversal reason is accepted by the payment API and retained in payment-level evidence, while only a 255-character-safe preview is written into the ledger description.
- Relevant commits: `6e66c7edac5904d648fd2adce7ac4ee3f3a70afc` (payment audit metadata), `0235abc2c6a493c06e0c91fb031c3efe97c4bcc3` (migration overlap correction), `48f30a74aac483c54d3c3165f4127e2036c2d7ad` (cheque reversal metadata), `b816c659cf83a039ca017e0c4a19a9dca3216b82` (AP/AR reversal service and endpoints), `33b9893d1dab375d95fa129b1aea36758f487d61` (AP/AR UI), `6287fba03b208ef85d8ea7720fb2695a2eab6988` (feature regressions), and `ced562b5d973891e6cb782bd5b41d788d9ebbb43` (ledger description length guard).
- Remaining financial gap: purchase-return inventory value and supplier Credit Note/payable adjustment are not yet bound by one canonical accounting workflow. Do not invent a journal entry until the policy for purchase-price variance, inventory valuation, supplier credit and settlement is explicit. Financial reports, bank reconciliation, FX policies, cheque lifecycle and accounting-period snapshots already have substantial implementation and require full final coverage.

### Integration architecture
- Added the provider-neutral hotel reservation adapter boundary: immutable normalized operations (pull reservations, publish availability/rates, cancel reservation), scoped idempotency inputs, safe result and health states, explicit provider registry and an empty-by-default provider configuration. Provider health exceptions return `unknown`; no external OTA provider is configured or claimed connected.
- Added `docs/EXTERNAL-INTEGRATION-CONTRACTS.md`, the registry feature test, and corrected the HospitalityService context return annotation. Commit: `25ee52f6f72cd88743e6f56a9bcb4de01558784f`.
- External marketplace/social-commerce channels still have no independent provider adapter contract or provider implementation. OTA credentials, workspace-scoped secret storage, webhook verification, provider field mapping, sandbox tests and actual provider credentials remain blockers for any real connection.

### Security and CI fixes
- Added a CSV formula-injection regression test for formula-like headers/cells while retaining ordinary numeric and SKU values. Updated locked `laravel/fortify` to `v1.45.0` and `league/commonmark` to `2.11.1` after the dependency audit flagged the previous pinned versions; the Security Audit on the current validation commit is successful.
- Corrected the missing and excess braces in `tests/Feature/DataExchange/FinancialDocumentExportAdapterTest.php`.
- The new payment-reversal migration initially duplicated `reversed_at` and `reversal_journal_entry_id`, which were already created by the earlier cheque-settlement migration. It now reuses those fields and adds only actor, reason, idempotency and payload-hash evidence. MySQL 8.4 migration application passed after this correction.
- Fixed a 255-character ledger-description column overflow by limiting the journal description preview while keeping the full payment reversal reason in the payment evidence fields. Added a dedicated ledger regression test.
- CI validation evidence for HEAD `ced562b5d973891e6cb782bd5b41d788d9ebbb43`:
  - `security-audit` run `51213516392`: **completed / success**.
  - `operations-mysql` run `51213516349`: migrations against MySQL 8.4 **completed / success**; complete Laravel suite **still in progress**; rollback/reapply check pending. The 30-minute workflow timeout has not been reached in the last observed status.
  - `tests` run `51213516384`: **pending**, no test result yet.
  - This execution environment has not run local PHP, Composer, npm, TypeScript, browser or database commands. Do not infer success from source inspection.

### Current Git state and next actions
- Active branch: `feature/lenya-financial-commercial-platform`; latest implementation HEAD before this checkpoint commit: `ced562b5d973891e6cb782bd5b41d788d9ebbb43`.
- Latest observed `development` HEAD: `e6040c43bad70cbbc39256e4be0737fb428ef4bf`; `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison at this snapshot: feature ahead `695` / behind `551`; status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. The branch is not fast-forward or merge-ready relative to current development. Do not rebase or merge without explicit owner approval.
- Files changed in the implementation slices recorded above include `app/Services/Financial/FinancialDocumentService.php`, `app/Services/Financial/ChequeManagementService.php`, `app/Services/Financial/ReverseFinancialTransaction.php`, `app/Http/Controllers/Workspaces/AdvancedFinancialController.php`, `routes/advanced-finance.php`, `resources/js/pages/workspaces/financial-payables/index.tsx`, `resources/js/pages/workspaces/financial-receivables/index.tsx`, the two financial feature-test files, `tests/Frontend/Financial/financial-module-contract.test.mjs`, `database/migrations/2026_12_22_200000_add_financial_document_payment_reversals.php`, `composer.lock`, the CSV and Export test files, the OTA adapter/config/test/doc files, and this checkpoint.
- No changes were made to `development` or `main`; no merge, rebase, cherry-pick or PR was performed. No live external provider was connected, and no production data or secrets were used.
- Next: wait for the in-flight CI for this exact HEAD to finish; inspect and fix any confirmed test failures. Then align AP/AR reversal UI capability with the backend's workspace-wide restriction and hide cheque-linked payments from direct reversal UI; implement the separate commerce-channel adapter contract (catalog, inventory, orders and settlements) without claiming a live provider; complete purchase-return/AP credit-note accounting only after its accounting policy is explicit; then complete remaining platform lifecycle/reporting checks and run the consolidated test matrix.


## Purchase-return supplier-credit and SMS callback identity boundaries — 2026-12-23

### Financial and commercial return settlement
- Active branch: `feature/lenya-financial-commercial-platform`.
- Removed a duplicated supplier-credit-note branch in `SharedOperationsService::returnPurchase`.
- The purchase-page supplier-payable projection now shows a credit-note candidate only when the purchase has exactly one receipt and exactly one posted non-payroll payable. It joins the payable to the purchase by Tenant, Workspace, currency and supplier, and to the warehouse branch; existing branch visibility and status/balance filters remain active.
- `FinancialDocumentService::postPurchaseReturnSupplierCreditNote` now independently rejects a payable whose supplier or branch does not match the purchase order and its warehouse. Backend validation remains authoritative if a stale or tampered UI payload is submitted.
- Added feature coverage for the WAC return accounting: a return with purchase value 4.00 and inventory cost 5.00 reduces the supplier payable from 8.00 to 4.00 and posts balanced lines (debit AP 4.00, credit inventory 5.00, debit purchase-price variance 1.00). The regression also verifies replay idempotency, payable binding, audit evidence and rejection of changed payable selection.
- Added coverage that the supplier-credit selector is hidden for multi-receipt orders and for payables tied to a different supplier.
- The supplier credit-note evidence table now has SQLite and MySQL BEFORE UPDATE / BEFORE DELETE triggers. Its rollback refuses to remove evidence-bearing rows and drops the triggers only when the table is empty.

### SMS integration identity and callback isolation
- The DLR payload contains a provider message ID but no Tenant/Workspace selector. Applying a delivery report now locks and accepts only exactly one matching outbound SMS record; zero or multiple matches remain unapplied instead of changing an arbitrary Workspace message.
- The stuck-delivery recovery command now requeues a report only when its provider ID has exactly one matching outbound message.
- The repository already has `2026_12_04_118000_enforce_global_sms_provider_message_ids.php`, which preflights duplicate non-null provider IDs and adds the required global unique index. An additional duplicate migration was briefly introduced during this slice, then removed after MySQL CI identified the duplicate index name; the original global uniqueness constraint remains the authoritative migration.
- When a Provider returns an ID already assigned to another message, Lenya records the new message as `unknown`, emits an Audit event, does not persist the colliding ID and does not retry the external send automatically. The global unique index also closes the race between the application preflight and concurrent Workspace sends.
- Updated `docs/integrations/sms-provider-contract.md` to require provider message IDs to be globally unique for the configured provider account and to document the manual-review outcome for collisions.

### Files changed in this slice
- `app/Services/Operations/SharedOperationsService.php`
- `app/Services/Financial/FinancialDocumentService.php`
- `database/migrations/2026_12_23_000100_create_financial_payable_credit_notes.php`
- `app/Services/Integrations/SmsService.php`
- `app/Console/Commands/RecoverStuckCustomerIntegrations.php`
- `tests/Feature/Operations/SharedOperationsServiceTest.php`
- `tests/Feature/Integrations/SmsConsentDeliveryTest.php`
- `docs/integrations/sms-provider-contract.md`
- This checkpoint.

### Validation status
- Added feature regressions:
  - `test_purchase_return_supplier_credit_note_reduces_the_matching_payable_and_posts_wac_journal_once`
  - `test_purchase_return_hides_supplier_credit_note_selection_for_multi_receipt_orders`
  - `test_purchase_return_credit_note_rejects_a_payable_from_another_supplier`
  - `test_provider_message_id_collision_cannot_cross_workspace_sms_messages`
  - The supplier credit-note regression also verifies direct database UPDATE and DELETE are rejected on SQLite/MySQL.
- GitHub Actions for code commit `3569269d4bb0ca1a5c4f8f69c329132283e2b284`:
  - Security Audit run `51302623542`: **completed / success**.
  - Operations MySQL run `51302623493`: **in progress** at the last observation.
  - Tests run `51302623471`: **pending** at the last observation.
  - The subsequent branch commit `4388f790b79fdb4a33d4275113eac6bf5fb62355` only updates the SMS integration contract documentation and did not produce new CI runs.
- No local PHP/Pint, PHPUnit, MySQL/SQLite migration execution, TypeScript, frontend contract, browser, or performance tests were run in this GitHub-only environment. Source inspection is not counted as a passing test; all new regressions remain pending CI.
- The global SMS ID migration has not been run against the user's live/local database. Its duplicate-ID preflight must pass before deployment; if it fails, ambiguous legacy records require manual reconciliation first.

### Current progress and remaining work
- Conservative implementation estimates at this checkpoint: Financial **73%**, Commercial **43%**, External Integrations **68%**, Platform **36%**. These are implementation estimates, not test coverage or production-readiness claims.
- Still outstanding: final cross-module financial report reconciliation and statutory/local FX policy; remaining purchase/sale/stock/cash and multi-branch reconciliation; actual SMS/email provider configuration and sandbox verification; OTA/marketplace/channel providers and workspace-scoped live credentials; infrastructure backup/restore verification and RPO/RTO; final subscription/Workspace lifecycle and support-policy review.
- No live provider credentials were supplied or configured. No claim is made that SMS, email, OTA or marketplace delivery is connected to a production provider.
- Current observed refs before this checkpoint commit: feature branch `4388f790b79fdb4a33d4275113eac6bf5fb62355`; development `ab1f4349d812991fb8d63ea90ae448574d273c74`; main `0339f608ea3055254128e7008210a1311838a14d`. Compare against development: ahead **763**, behind **572**, status **diverged**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit or file change was made to `development` or `main`.
- Next action: continue the platform-management audit (capacity/quota reporting, Workspace/plan lifecycle and retention execution signals), then continue remaining financial and commercial gaps. Run the consolidated mission-wide validation only after all implementation domains are complete.


## Financial evidence rollback protection — 2026-12-23

- Audited financial bank reconciliation and cheque settlement history migrations. Three migrations had immutable-record UPDATE/DELETE triggers but their `down()` methods still dropped tables containing accounting evidence.
- Added fail-closed rollback guards to:
  - `database/migrations/2026_12_05_290000_create_financial_bank_transaction_allocations.php`
  - `database/migrations/2026_12_05_282000_create_financial_bank_cheque_reconciliations.php`
  - `database/migrations/2026_12_05_280000_create_financial_cheque_settlement_allocations.php`
- The migration rollback now checks whether immutable allocation/reconciliation rows exist and throws `RuntimeException` before dropping triggers, altering indexes or dropping tables. Empty tables can still be rolled back in dependency order.
- Added regression assertions in `tests/Feature/Financial/BankReconciliationTest.php` and `tests/Feature/Financial/ChequeManagementTest.php` to invoke each migration's `down()` while evidence rows exist and verify the evidence remains.
- Implementation commits: bank allocation guard `bc0a04c0ff1e4d00bc11737c0f6b3de4b56e63ad`; cheque reconciliation guard `0906441558865e55580eb61613ff9b72bf47f4cb`; cheque settlement guard `b3e04ea8861594044fd011b40946441fc95dad7a`; bank rollback regression `b1f7b67ca042f16709304be02a3c83d40afffa46`; cheque rollback regressions `a1d2afcb4ee7e0a8b17c821d723d99c227808b18`.
- Tests are authored, not executed in this runtime. No migration rollback, PHPUnit/Pest, SQLite, MySQL, PHP lint or Pint test has run. The direct migration invocation assertions will be verified in the final consolidated suite.
- Latest branch HEAD before this checkpoint update: `a1d2afcb4ee7e0a8b17c821d723d99c227808b18`. Latest observed `development`: `eb3f679664a184c25d626a4517a130293417ceee`. Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison against `development`: 769 ahead / 574 behind; status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch was changed; no rebase, merge, cherry-pick or PR was performed.
- GitHub Actions for latest code commit `a1d2afcb4ee7e0a8b17c821d723d99c227808b18` at last observation: Security Audit `51303682763` pending; Tests `51303682860` pending; Operations MySQL `51303683445` queued. No test pass is claimed.
- Next: continue verifying financial report conversion semantics and cross-module ledger reconciliation before the one-shot comprehensive test stage.


## Customer sales-return credit notes and net receivables — 2026-12-23

### Accounting behavior
- Replaced the previous customer-refund-as-operating-expense path in `SharedOperationsService::returnSale` with `FinancialDocumentService::recordSaleReturnCreditNote`.
- A posted sale return now creates an immutable customer credit-note journal when the sale has a receivable document. The return debits sales revenue/contra revenue (chart 4000), credits the outstanding receivable first (1100), posts any remaining customer credit to customer advances/deposits (2200), and credits the selected cash/bank account only for an explicitly requested refund.
- A cash refund is restricted to the excess returned credit after the receivable has been settled; it cannot bypass an outstanding receivable. Any unrefunded excess remains as a linked customer liability with the source sale, return and receivable retained in the immutable note.
- The service validates Workspace, branch, currency, customer receivable linkage, original FX snapshot, active cash account, cash-account currency and branch; it locks Workspace/order/return/receivable/account records, uses exact Decimal arithmetic and a deterministic return idempotency key.
- Foreign-currency returns retain the original invoice exchange-rate snapshot. A cash refund records the rate used at refund time; resulting realized FX differences post to the configured gain/loss accounts (7000/7100). No implicit currency conversion is used in the comparative P&L report.
- Anonymous sales may settle a return against their outstanding receivable or be fully refunded, but cannot leave an unassigned residual customer-credit liability. Legacy sales without receivable documents can still be returned without automatic financial posting; any attempt to auto-refund them is rejected for manual reconciliation.

### Receivable lifecycle and visibility
- Added `credited_amount` to `financial_receivables` using migration `2026_12_23_000300_add_credited_amount_to_financial_receivables.php`. Rollback is blocked while any credit balance has been applied.
- Added immutable `financial_receivable_credit_notes` using migration `2026_12_23_000400_create_financial_receivable_credit_notes.php`, with scoped foreign keys to Workspace, branch, receivable, sale return, journal, optional refund account and creator; uniqueness for return/document/idempotency; original/refund FX snapshots; applied, refund, customer-credit and before/after receivable balances; payload hash and reason; SQLite/MySQL update/delete triggers; rollback blocked while evidence exists.
- Updated payment allocation and receivable status logic so outstanding balance is `total_amount - received_amount - credited_amount`. Applied credits count toward settlement; additional collection cannot exceed the remaining balance.
- Updated receivable detail data and UI to show applied credits and an auditable history of credit-note amounts, cash refunds, residual customer credits, reasons and journal references.
- Updated aging summaries, outstanding receivable aggregation, cashflow forecasts and `FinancialReceivablesExportAdapter` to subtract and export applied credits. The export now includes a dedicated `credited_amount` column and its base-currency remaining amount is derived from the net receivable balance.

### Tests authored (not yet run)
- `test_sale_return_applies_receivable_before_customer_credit_and_cash_refund`: partial payment, AR-first credit, customer liability, partial cash refund, balanced journal lines, cash account link, DB immutability and migration rollback guards.
- `test_anonymous_sale_return_cannot_create_an_unassigned_customer_credit`: verifies failed anonymous residual-credit posting rolls the return and stock changes back.
- `test_sale_return_idempotency_allows_exact_replay_and_rejects_changed_payload`: updated to verify a single immutable credit note, reduced AR balance and collection capped to the remaining balance after credit.
- `test_pos_sale_and_sale_refund_use_the_existing_financial_ledger`: updated to verify the refund is a sales-return journal / credit note rather than an operating expense.
- `test_receivables_export_subtracts_applied_customer_credit_notes_from_balance`: verifies export totals, received, credited, remaining and base-currency remaining.
- Financial analytics comparison regression covers equal-length adjacent periods across the Europe/Berlin daylight-saving transition.
- Existing purchase-return and SMS regressions, and financial-evidence migration rollback regressions, remain in the suite.
- No local PHP, Pint, PHPUnit/Pest, SQLite/MySQL migration, TypeScript, browser or performance tests ran in this GitHub-only environment. All listed tests are authored and awaiting CI execution; no passing result is claimed.

### Files changed in this slice
- `app/Services/Financial/FinancialDocumentService.php`
- `app/Services/Operations/SharedOperationsService.php`
- `app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php`
- `app/Services/DataExchange/FinancialReceivablesExportAdapter.php`
- `database/migrations/2026_12_23_000300_add_credited_amount_to_financial_receivables.php`
- `database/migrations/2026_12_23_000400_create_financial_receivable_credit_notes.php`
- `resources/js/components/workspaces/operations/operations-live-page.tsx`
- `resources/js/pages/workspaces/financial-receivables/index.tsx`
- `tests/Feature/Operations/SharedOperationsServiceTest.php`
- `tests/Feature/DataExchange/FinancialDocumentExportAdapterTest.php`

### Current verification and remaining issues
- Latest code commit before this checkpoint update: `19760a4f9b3447c0c56165cfa1b6ae3a81c50e30`.
- At last observation, GitHub Actions for that commit: operations-mysql run `51307734996` queued; security-audit run `51307734856` queued; tests run `51307734982` queued.
- Current observed refs before this checkpoint commit: feature `19760a4f9b3447c0c56165cfa1b6ae3a81c50e30`; development `bcb3f0da01fcbb4ab02b60e9060e76a2119c43ef`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison against current development: ahead **799**, behind **578**, status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. The branch has not been rebased or synchronized because the mission prohibits rebasing and changes on other assistant branches must not be overwritten.
- Customer credit now has separate immutable workflows for application to a later same-customer/same-currency receivable and payout to a cash/bank account. Customer-credit balance is reduced by either activity and cannot be consumed twice. Cross-currency future-invoice applications and broader statutory FX policy still need product/accounting review.
- Foreign-currency refund posting records original and refund rates and posts the difference, but the platform-wide authoritative/statutory FX source and local compliance policy remain unresolved.
- Before final readiness, review multi-currency reports, cross-branch cash and cheque reconciliation, customer-credit cross-currency policy, real provider sandbox delivery, retention/backup operations, and cross-module security/performance.
- No live provider credentials have been configured or verified. No integration to OTA/marketplace has been represented as live.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: build customer-credit application/settlement against future receivables, complete remaining financial/report reconciliation, then run the consolidated test and security stage after the implementation scope is complete.


## Customer credit application workflow — 2026-12-23

### Implemented
- Added `database/migrations/2026_12_23_000500_create_financial_receivable_credit_note_applications.php`: scoped application records reference the source credit note, target receivable, target branch, journal entry and actor; amounts and both FX snapshots are retained. SQLite/MySQL update/delete triggers protect application evidence; rollback refuses to remove evidence-bearing rows.
- Added `FinancialDocumentService::applyCustomerCreditNote`: finance-write permission, Workspace and branch checks; source credit must belong to the same customer and currency; source note must match the source receivable's branch and posted journal; source and target receivables are locked in stable order; same source invoice cannot receive its own excess credit.
- Available balance is derived from immutable application rows using Decimal arithmetic. The application cannot exceed remaining source credit or target receivable balance. Journal posts debit customer-advance liability (2200), credit target receivable (1100), and FX gain/loss when source and target base values differ. The receivable credited balance/status and an Audit event are updated transactionally.
- Exact idempotent retries return the existing application; reusing the key with a changed payload rejects. The credit note lock serializes competing applications, and target receivable lock serializes against concurrent collection/application.
- Added authenticated, throttled route and controller validation: `POST /workspaces/{workspace}/financial-receivables/{receivable}/credit-notes/{creditNote}/apply`.
- Receivables page data now lists same-customer/same-currency eligible credit notes, max applicable amount, available credit, and historical applications with target invoice and FX/journal references. The UI provides credit selection, amount, reason and submission with retry-safe idempotency key.
- Sales-return posting now additionally rejects a positive receivable-applied, cash-refund or customer-credit component if its base-currency value rounds to zero, avoiding an unbalanced or missing journal line at small values.

### Regression coverage authored (not yet confirmed passing)
- Extended `test_sale_return_applies_receivable_before_customer_credit_and_cash_refund` to verify eligible credit display, cross-customer application rejection, successful application to another invoice, exact replay, changed-payload rejection, over-application rejection, base amounts, AR remaining/status, journal debit/credit, audit trail, application history, DB immutability and rollback protection.
- Existing purchase-return, SMS provider-ID collision, immutable financial evidence rollback, sales-return, P&L period-comparison, and receivable export regressions remain.
- `MoneyInput` prop compatibility, `Decimal::multiplyDivide` implementation, route, controller, scoped queries and service transaction code were inspected. No local PHP/Pint/PHPUnit/MySQL/SQLite/TypeScript/browser test was executed.

### Current CI observation
- Workflow `security-audit` run `51310651688`: **completed / success** (head `unknown`).
- Workflow `tests` run `51310651597`: **completed / failure** (head `unknown`).
- Workflow `operations-mysql` run `51310651614`: **completed / failure** (head `unknown`).
- Failure detail — run `51310651597`, job `quality`, failed step(s): Run full SQLite PHPUnit suite.
  2026-12-23T10:34:37.7291890Z   - Downloading symfony/error-handler (v8.2.2)
  2026-12-23T10:34:40.5627770Z   - Installing symfony/error-handler (v8.2.2): Extracting archive
  2026-12-23T10:34:43.6230397Z (node:3160) [DEP0169] DeprecationWarning: `url.parse()` behavior is not standardized and prone to errors that have security implications. Use the WHATWG URL API instead. CVEs are not issued for `url.parse()` vulnerabilities.
  2026-12-23T10:34:44.0648976Z No syntax errors detected in scripts/qa/seed-ai-load-users.php
  2026-12-23T10:34:54.0095092Z An error occurred inside PHPUnit.
  2026-12-23T10:34:54.0095560Z Message:  syntax error, unexpected token "\"
  2026-12-23T10:34:54.0188200Z ##[error]Process completed with exit code 255.
- Failure detail — run `51310651614`, job `mysql`, failed step(s): Run migrations against MySQL 8.4, Verify latest MySQL migrations roll back and reapply.
  2026-12-23T10:34:58.7933935Z   - Downloading symfony/error-handler (v8.2.2)
  2026-12-23T10:35:03.2894554Z   - Installing symfony/error-handler (v8.2.2): Extracting archive
  2026-12-23T10:35:06.1478019Z    ErrorException 
  2026-12-23T10:35:06.1481006Z   The use statement with non-compound name 'RuntimeException' has no effect
  2026-12-23T10:35:06.1494800Z   ➜   7▕ use RuntimeException;
  2026-12-23T10:35:06.1565810Z ##[error]Process completed with exit code 1.
  2026-12-23T10:35:06.4927005Z    ErrorException 
  2026-12-23T10:35:06.4927428Z   The use statement with non-compound name 'RuntimeException' has no effect
  2026-12-23T10:35:06.4931503Z   ➜   7▕ use RuntimeException;
  2026-12-23T10:35:06.4998314Z ##[error]Process completed with exit code 1.
- This status is based on GitHub Actions only. An unavailable or pending job is not counted as passed.

### Git and checkpoint state
- Previous recorded feature head: `19760a4f9b3447c0c56165cfa1b6ae3a81c50e30`.
- New feature HEAD before this checkpoint commit: `b4d851bfb0e2a58d7a1c429651a9db537fcd17ff`.
- Current `development`: `bcb3f0da01fcbb4ab02b60e9060e76a2119c43ef`; current `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare with development: ahead `814`, behind `578`, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- All writes in this work remain on `feature/lenya-financial-commercial-platform`; no merge, rebase, cherry-pick or PR was performed. No change was made to `development` or `main`.
- Financial capability coverage is still incomplete: customer-credit cash-out as a later independent workflow, authoritative platform FX source/statutory policy, full reconciliation across branches, cheque/cash concurrent settlement, and final multi-currency report verification remain.
- Next: use the CI failure log (if present) to identify and correct regressions; then complete remaining financial and commercial edge cases before one consolidated validation stage.


## Customer credit payout and CI correction — 2026-12-23

### Standalone customer-credit payout
- Added `database/migrations/2026_12_23_000600_create_financial_receivable_credit_note_refunds.php`. It stores Workspace/branch-scoped credit-note refunds, selected bank/cash account, original and refund FX snapshots, source and paid base amounts, realized FX difference, journal, reason, creator, payload hash and idempotency key. SQLite/MySQL UPDATE/DELETE triggers protect the evidence; rollback fails closed while rows exist.
- Added `FinancialDocumentService::refundCustomerCreditNote`. It locks the Workspace, source credit note, source receivable and financial account; verifies that the route's receivable is the credit note's source document; verifies customer, source branch, branch access, active cash/bank account, account currency, and source FX snapshot; validates exact amount and idempotency; calculates the unused balance after earlier applications and refunds using `Decimal`; and rejects any payout greater than the unconsumed customer credit.
- The journal debits customer advances/deposits (2200), credits the selected financial account, and posts a realized FX gain/loss for the difference between the source book value and settlement-time base value. The refund is idempotent and emits `financial.receivable.credit_note.refunded` Audit evidence.
- Customer-credit applications now also subtract earlier cash refunds, and receivable projections show remaining credit after both application and payout. The source credit-note history includes refund amount, base values, FX difference, settlement account name, journal ID and timestamp.
- Added throttled authenticated route/controller and receivables UI for the payout workflow. Authorized users can select an eligible bank/cash account in document or organization base currency, set amount/reason, submit with retry-safe idempotency, and review immutable refund history.
- Added `test_customer_credit_can_be_paid_out_once_and_only_remaining_value_can_be_applied`: creates an overpaid sales return, pays out part of the customer credit, verifies journal lines and audit, verifies exact replay and changed-payload rejection, confirms the remainder is still eligible for later invoice application, blocks over-application, verifies history/UI data, database immutability and rollback protection.

### CI diagnosis and corrections
- The earlier SQLite job (run `51310651597`) failed during PHPUnit bootstrap with PHP parse error `unexpected token "\\"`. The affected regression tests had malformed double-backslash `catch (\\RuntimeException)` clauses in `tests/Feature/Financial/BankReconciliationTest.php` and `tests/Feature/Financial/ChequeManagementTest.php`. Corrected them to valid fully-qualified `catch (\RuntimeException)`.
- The earlier MySQL job (run `51310651614`) initially failed because global-namespace migrations imported `RuntimeException`, which PHP reports as a no-effect use statement under the project's warning-to-exception policy. Removed those imports from the affected 2026-12-23 migrations. The new payout migration is authored without that import.
- The subsequent MySQL run (`51337731747`) exposed a duplicate index error: `sms_provider_message_global_unique` already exists. Inspection identified the earlier, existing migration `2026_12_04_118000_enforce_global_sms_provider_message_ids.php`. Removed the redundant new migration `2026_12_23_000200_enforce_global_sms_provider_message_ids.php`; the original global uniqueness constraint remains in place. SMS callback ambiguity checks and recovery guards remain active.
- For latest code commit `ad381ffc5423156fbb06c43e49a70adb3abccfe4`, at last observation: Security Audit run `51338976495` **completed / success**; Operations MySQL run `51338976447` **in progress** (container initialization); Tests run `51338976404` **pending** (job not yet materialized). No new refund test pass is claimed.
- The full SQLite suite for the previous code head remained in progress at the last query; no result is assumed. The MySQL run for the previous head remains recorded as failed due to the now-removed duplicate migration. Only the exact latest-head workflow results can establish readiness.
- No local PHP, Pint, PHPUnit, MySQL/SQLite migration execution, TypeScript, browser or performance tests ran in this GitHub-only environment.

### Files changed in this slice
- `database/migrations/2026_12_23_000600_create_financial_receivable_credit_note_refunds.php`
- `app/Services/Financial/FinancialDocumentService.php`
- `app/Http/Controllers/Workspaces/AdvancedFinancialController.php`
- `routes/advanced-finance.php`
- `resources/js/pages/workspaces/financial-receivables/index.tsx`
- `tests/Feature/Operations/SharedOperationsServiceTest.php`
- `database/migrations/2026_12_23_000200_enforce_global_sms_provider_message_ids.php` was removed because the repository's older migration already enforces this index; no SMS identity safeguard was removed.
- This checkpoint.

### Current Git state and remaining work
- Latest code HEAD before this checkpoint update: `ad381ffc5423156fbb06c43e49a70adb3abccfe4`.
- Current observed `development`: `581fc531182c8603296bb3a7259496e93e9cbb73`; current `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison against current development: ahead **833**, behind **581**, status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. The branch has not been rebased/synchronized because the mission prohibits rebase and must not overwrite parallel work.
- No merge, rebase, cherry-pick or PR was performed. No commit or file change was made to `development` or `main`.
- Remaining financial items: source-of-truth FX policy/statutory reporting; cross-currency customer-credit application policy; cross-branch cash/cheque reconciliation and settlement edge cases; additional cashflow and multi-currency report verification; consolidated test/security/performance run.
- Remaining commercial/platform/integration items are unchanged: broader multi-step purchase/sale/stock/cash reconciliation, provider sandbox delivery and actual configured email/SMS validation, OTA/marketplace adapters, statutory data retention and backup/restore rehearsal.
- Next: use the latest-head CI runs to fix confirmed regressions; continue remaining financial and commercial edge cases; run the comprehensive test matrix only once implementation scope is complete.


## Bank reconciliation for customer credit refunds and formal FX policy — 2026-12-23

### Customer credit payout connected to bank accounting
- Persisted `account_currency` on immutable `financial_receivable_credit_note_refunds` records. The refund retains document currency and the account's own currency separately, so a foreign-currency receivable refunded to a base-currency bank account can be reconciled in the bank statement's currency without substituting document amount.
- `FinancialDocumentService::matchBankTransaction` now recognizes a customer-credit refund as an eligible cash/bank withdrawal only when the refund row matches the posted journal ID and financial account. It compares exact document amount when account currency equals document currency; otherwise it compares the recorded refund base amount. It also checks account currency and local effective date, and leaves mismatched rows unmatched.
- The account balance as-of query and analytics bank-balance projection now include immutable customer-credit refund movements, using the account's original currency snapshot. Cash-shift close already derives movement from ledger lines for the mapped cash account, so it includes these postings without a second/manual cash movement.
- Expanded the payout regression to exercise EUR credit refunded into a USD bank account at a workspace rate of 1.1000. It verifies source and refund base values, account currency, rejection of a bank statement amount of USD 1.11, acceptance of USD 1.10, analytics bank balance of USD 1.10 after the original USD 2.20 receipt, and the bank period's ledger snapshot including the USD refund.

### Exchange-rate policy and evidence retention
- Defined the official in-product conversion rule in `docs/integrations/financial-exchange-rates-data-exchange.md`: `base_currency` is the Workspace's organization currency; `quote_currency` is the document/transaction currency; the rate means base-currency units per one unit of quote currency. The effective date selects the latest active revision at/before the document date; expired or missing rates stop the transaction. No implicit reverse/inverse conversion or current-rate fallback is assumed.
- Documented source limits: `manual` is Workspace-maintained; central-bank/licensed-provider/contractual source labels and references are metadata declarations only. No live external source is considered authoritative until an actual adapter, credential and environment validation are provided. This branch does not claim a live central-bank feed.
- Migration `2026_12_21_133000_create_financial_exchange_rates.php` now refuses rollback while any append-only exchange-rate revision exists. This prevents a migration rollback from removing the historic rates used by posted documents and their audit records.
- Added a regression to `FinancialExchangeRateManagementTest` that invokes the migration rollback while immutable rate rows exist and verifies rollback is blocked while the original rate remains.

### Files changed in this slice
- `app/Services/Financial/FinancialDocumentService.php`
- `database/migrations/2026_12_23_000600_create_financial_receivable_credit_note_refunds.php`
- `tests/Feature/Operations/SharedOperationsServiceTest.php`
- `database/migrations/2026_12_21_133000_create_financial_exchange_rates.php`
- `tests/Feature/Financial/FinancialExchangeRateManagementTest.php`
- `docs/integrations/financial-exchange-rates-data-exchange.md`
- This checkpoint.

### Validation status
- Added/extended regression coverage for account-currency snapshots, exact bank reconciliation, bank balance analytics and bank period ledger snapshot for EUR-to-USD customer credit refund; the same workflow checks an incorrect statement amount is rejected.
- Added FX migration rollback regression for nonempty append-only exchange-rate history.
- No local PHP/Pint/PHPUnit/MySQL/SQLite/TypeScript/browser test was executed in this GitHub-only environment.
- Latest branch code HEAD before this checkpoint update: `108e7fe8f540a2ed70e79eeafc1bfebbe96500bc`.
- GitHub Actions for that HEAD at the last observation: Security Audit `51341914446` **completed / success**; Tests `51341914458` **pending** (no job materialized yet); Operations MySQL `51341914395` **in progress** (container initialization). These are the latest-head results observed; no test pass is claimed.
- This remains separate from the prior failed MySQL run `51338976447`; no conclusion is inferred from that earlier run.
- Latest observed `development`: `3910f6049534b65a74ee5217e4c051202e8f9064`; `main`: `0339f608ea3055254128e7008210a1311838a14d`. Comparison: ahead **844**, behind **583**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Remaining policy work: multi-currency statutory reports and local source requirements must be reviewed with the actual deployment jurisdiction/accounting rules. Workspace source references are not treated as verified external source feeds.
- Next: resolve latest-head CI results; continue cross-branch bank/cheque settlement and multi-currency financial reports before the final consolidated validation run.


## Financial subledger protection and cheque/customer-credit consistency — 2026-12-23

### Reversal consistency
- Generic `ReverseFinancialTransaction` now refuses journal entries already referenced by specialized immutable financial/subledger evidence. The guard checks supplier/customer credit notes, customer-credit applications, customer-credit cash refunds, cheque settlement allocations, bank transaction allocations, bank-cheque reconciliation items, and inventory-cost journal links.
- The evidence table lookup is column-aware: most subledgers reference `journal_entry_id`; `operations_inventory_cost_journal_links` references `ledger_entry_id`. This was verified against their migrations before the guard was committed.
- This prevents a user from reversing a credit-note/application/refund or inventory-cost journal directly while leaving the corresponding receivable, payable, customer-credit, cheque, bank reconciliation or stock-cost record unchanged. Those postings require a dedicated compensating workflow rather than an untracked ledger-only reversal.
- Added a regression proving a customer sales-return credit-note journal cannot be generically reversed, the receivable's credited balance remains intact and no reversal entry is created.
- Extended customer-credit payout/application regression coverage to verify both customer-credit refund and application journals are rejected by generic reversal and retain their original evidence.
- Added a separate reversal regression covering customer-credit notes plus receipt reversal: after the original cash receipt is reversed, the receivable retains its credited amount and its status/remaining balance are recalculated correctly.
- Corrected cheque workflows so multi-document settlement allocation checks the receivable's net balance `total_amount - received_amount - credited_amount`; single and multi-allocation cheque reversal restore receivable status using both received and credited amounts, rather than only the cash-received column.
- Added regressions for cheque reversal after a customer credit has been posted and for rejecting an allocation that exceeds the net receivable balance after customer credit. Existing cheque allocation and reversal histories remain immutable.

### Files changed in this slice
- `app/Services/Financial/ReverseFinancialTransaction.php`
- `app/Services/Financial/FinancialDocumentService.php`
- `app/Services/Financial/ChequeManagementService.php`
- `tests/Feature/Financial/LedgerTransactionTest.php`
- `tests/Feature/Operations/SharedOperationsServiceTest.php`
- `tests/Feature/Financial/ChequeManagementTest.php`
- This checkpoint.

### Validation status
- Regression tests authored for generic credit-note reversal, generic application/refund reversal, ordinary receivable payment reversal with a customer credit, cheque settlement reversal with a customer credit, and multi-document cheque allocation against net receivable balance.
- No local PHP/Pint/PHPUnit/MySQL/SQLite/TypeScript/browser test was executed. These tests are written but must be verified by GitHub Actions on this head.
- Latest branch HEAD before this checkpoint update: `b47c17d5077ed27fa44aba79d429a1a943f38e00`.
- GitHub Actions at last observation for this exact HEAD:
  - Tests run `51397093657`: **in_progress**; jobs: `[{"id":158808014611,"name":"quality","status":"in_progress","conclusion":null,"failedSteps":[]},{"id":158808014651,"name":"assistant4-browser","status":"completed","conclusion":"skipped","failedSteps":[]},{"id":158808016065,"name":"Gated authenticated AI staging load","status":"completed","conclusion":"skipped","failedSteps":[]},{"id":158808016459,"name":"format-commit","status":"completed","conclusion":"skipped","failedSteps":[]},{"id":158808080896,"name":"Live Persian Piper and Faster-Whisper round trip","status":"completed","conclusion":"skipped","failedSteps":[]},{"id":158808113138,"name":"Live Qwen3.5 Persian inference and tool calls","status":"completed","conclusion":"skipped","failedSteps":[]},{"id":158808131516,"name":"format","status":"completed","conclusion":"skipped","failedSteps":[]}]`.
  - Operations MySQL run `51397093670`: **in_progress**; jobs: `[{"id":158806639719,"name":"mysql","status":"in_progress","conclusion":null,"failedSteps":[]}]`.
  - Security Audit run `51397093897`: **completed / success**.
- A queued/pending workflow is not a pass. No test success is claimed before the job concludes.

### Remaining work and next step
- Financial: statutory/country-specific multi-currency reports; complete cross-branch bank/cheque settlement cases; validate customer-credit and supplier-credit reversal paths through purpose-built compensating operations; run full AP/AR, fixed-asset, opening-balance and report reconciliation matrix.
- Commercial: remaining end-to-end sales, purchase, inventory reservation/consumption, cash movement and multi-level approvals; validate all return paths and concurrent branch operations.
- Integrations: live provider sandbox checks only after real credentials and external service access exist; OTA/marketplace contract adapters remain unverified/not claimed as connected.
- Platform management: backup/restore rehearsal, operational retention policy approvals and service-support SLA/availability verification remain.
- Current observed `development`: `7ecc2cfb79853b5c0275d7ed306f528edf94b765`; current `main`: `0339f608ea3055254128e7008210a1311838a14d`. Comparison: ahead **988**, behind **613**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: use the latest-head CI outcome to address confirmed regressions; continue the remaining commercial and financial workflows, then run one final consolidated validation only after implementation scope is complete.


## Cash-shift idempotency and latest CI state — 2026-12-23

### Cash movement retry behavior
- `SharedOperationsService::cashMovement` now allows exact idempotent retry: same Workspace/shift, actor, direction, exact amount, reason and category recorded in the original journal returns without a second ledger, movement or audit record.
- Reusing a cash-movement key with different values is rejected. A previously committed exact retry can still succeed after the shift is closed; new movements remain blocked on closed shifts and inactive accounts.
- Concurrency remains serialized by the shift row lock. The unique idempotency constraint remains the final database-level duplicate guard.
- Extended regressions verify exact replay, no duplicate ledger/movement/audit rows, changed-amount rejection and replay after successful shift close.

### Files changed
- `app/Services/Operations/SharedOperationsService.php`
- `tests/Feature/Operations/SharedOperationsServiceTest.php`
- This checkpoint.

### Latest branch validation state
- Latest implementation HEAD before this checkpoint update: `9d96806d8baab2878edc44ab9f9cc1b5cf33f2d8`.
- Tests run `51398480964`: **pending**; jobs `[]`.
- Operations MySQL run `51398481108`: **in_progress**; jobs `[{"id":158811295530,"name":"mysql","status":"in_progress","conclusion":null,"failedSteps":[]}]`.
- Security Audit run `51398480924`: **completed / success**.
- A running or pending suite is not a pass. No local PHP, Pint, PHPUnit, MySQL or SQLite command has been executed through this GitHub-only environment.

### Current branch separation
- Current observed `development`: `bb393d74d81ba1ef04658720fe975d10c7c167a4`; current `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development: ahead **993**, behind **615**, status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: address confirmed CI failures, then continue remaining branch-scoped bank/cheque reconciliation, commercial order/inventory workflows, integration verification and platform backup/retention tasks.


## Immediate sales-return refund reconciliation and account-currency reporting — 2026-12-23

### Implemented
- Added `refund_account_currency CHAR(3) NULL` to `financial_receivable_credit_notes` in the feature migration. Immediate sales-return refunds now snapshot the exact currency of the selected cash/bank account as an immutable part of the issued customer credit note.
- `FinancialDocumentService::recordSaleReturnCreditNote` now initializes the optional account safely, requires an active `cash` or `bank` account, and restricts it to the invoice currency or Workspace base currency. Branch access and branch equality checks remain in place.
- `matchBankTransaction` now recognizes a withdrawal against the original sales-return credit-note journal by exact Workspace, journal, and financial account. It compares the bank amount in the account's currency (refund amount when document and account currencies match; otherwise the booked base-currency amount), plus exact decimal value and local transaction date. Immediate refunds and later standalone customer-credit payouts use separate evidence rows.
- Both balance projections now include immediate credit-note refunds:
  - `accountBalanceAsOf` (used when closing a bank reconciliation period)
  - analytics `bankBalances`
  They choose the actual account-currency amount from the saved currency snapshot and retain the existing separate projection for later refunds.
- Receivable detail data now exposes `refundAccountCurrency` and `refundAccountAmount`; the UI distinguishes the original invoice-currency refund from the amount actually posted to the bank/cash account.
- Extended `test_sale_return_applies_receivable_before_customer_credit_and_cash_refund` into a multi-currency bank reconciliation scenario: EUR sale/receivable, EUR bank account, USD Workspace base currency, 1.1000 FX snapshot, immediate 1.0000 EUR refund / 1.1000 USD booked credit. It rejects a -1.0100 EUR bank row, matches -1.0000 EUR, asserts the analytics EUR bank balance remains 1.0000, and closes the period with a 1.0000 EUR ledger snapshot while retaining one declared discrepancy row.
- The same test asserts the credit-note history returns the account-currency snapshot and account-currency refund amount.

### Files changed
- `database/migrations/2026_12_23_000400_create_financial_receivable_credit_notes.php`
- `app/Services/Financial/FinancialDocumentService.php`
- `resources/js/pages/workspaces/financial-receivables/index.tsx`
- `tests/Feature/Operations/SharedOperationsServiceTest.php`
- This checkpoint.

### Validation status
- The regression is authored but has not yet run to completion on GitHub Actions. No local PHP, Pint, PHPUnit, MySQL or SQLite command was executed in this GitHub-only environment.
- Latest implementation HEAD before this checkpoint update: `af8c4b7319f2e9c528239fb05223eea91f3f2024`.
- Tests run `51402217666`: **pending**; jobs `[]`.
- Operations MySQL run `51402217533`: **pending**; jobs `[{"id":158824397272,"name":"mysql","status":"in_progress","conclusion":null,"failedSteps":[],"inProgress":["Stop containers"]}]`.
- Security Audit run `51402217613`: **completed / success**.
- A queued workflow or initializing container is not a pass. No PHPUnit/MySQL success is claimed.

### Branch separation and next work
- Current observed `development`: `2641ab061968686dc66ae07e84854eea30f2e020`; current `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development: ahead **1008**, behind **620**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: verify this regression in the current CI run, address any exact failing logs, then continue cross-branch bank/cheque settlement, broader commercial purchase/sale/stock reconciliation, external integration verification, and platform backup/retention operations.


## CI regression corrections and supplier credit-note page contract — 2026-12-23

### Confirmed fixes from the previous full SQLite suite
- Added the missing `App\Models\LedgerEntry` import to `CalculatePayrollRunTest`; the earlier model lookup error is corrected.
- Corrected the unbalanced-legacy-journal period-close fixture to close exactly the workspace-local completed date range containing the malformed journal, rather than a host-timezone date that could exclude it.
- Corrected customer-credit application expectations to preserve the original and target receivable exchange-rate snapshots: a 1.0000 EUR application at 1.1000 USD/EUR records 1.1000 USD on both source and target; the corresponding liability/receivable journal lines use the base amount while the subledger credited amount remains 1.0000 EUR.
- Normalized supplier credit-note page amounts, historical exchange rate, inventory valuation, price variance and payable before/after balances to stable four-decimal strings in `payablePageData`, independent of SQLite/MySQL decimal result formatting.
- These edits address the full test result at previous HEAD `705e209782de6132449dcef5263b3f92b2348b28`: 2,049 tests executed, 1 error and 3 failures. The previous failure list included the payroll model import, unbalanced period fixture, FX source-base amount expectation and page amount precision; the errors are now corrected in this branch and are awaiting a fresh complete run.

### Supplier credit-note history UI
- The payable page now renders the immutable supplier credit-note history for the related payable, including issue time, return id, credit-note number, document-currency amount, payable balance before/after, inventory cost and variance in Workspace base currency, historical FX rate, base amount, reason and journal id.
- The payable page contract test asserts the returned history data. Frontend formatting distinguishes invoice currency from Workspace base currency.

### Current CI result and outstanding blocker
- Latest implementation HEAD before this checkpoint update: `f69c51f684cbf7e7f0a9aed9e1b9838c70e63165`.
- SQLite/tests workflow `51457113300`: **pending**; jobs `[]`.
- Operations MySQL workflow `51457113360`: **in_progress**; jobs `[{"id":159012858084,"name":"mysql","status":"in_progress","conclusion":null,"failedSteps":[],"inProgress":["Run complete Laravel suite against MySQL 8.4"]}]`.
- Security Audit `51457113289`: **completed / failure**. Confirmed cause: Composer audit reports `spomky-labs/pki-framework 1.6.4`, medium advisory `PKSA-5fcg-ymjr-sx1z`, affected `>=1.6.2,<1.6.5`. Audit ran on 2026-12-23 and still reports the package in the locked install.
- Packagist metadata available during this work still lists 1.6.4 as the latest stable and shows its last package update on 2026-12-12. The advisory was reported 2026-12-23. Do not mask the audit or claim remediation; await/verify an upstream fixed stable release or an explicitly reviewed compatible replacement. Current dependency chain includes `web-auth/cose-lib 4.9.0` and `web-auth/webauthn-lib 5.3.18` used through Laravel Passkeys/Fortify.
- No local PHP/Pint/PHPUnit/MySQL command was run in this GitHub-only environment. Only GitHub Actions provides test execution evidence.

### Changed files in this slice
- `tests/Feature/Payroll/CalculatePayrollRunTest.php`
- `tests/Feature/Financial/FinancialAccountingPeriodCloseTest.php`
- `tests/Feature/Operations/SharedOperationsServiceTest.php`
- `app/Services/Financial/FinancialDocumentService.php`
- This checkpoint.

### Branch separation and next steps
- Current observed `development`: `7417283fb9cf78f97c7c730996f7bb26ede1bd19`; current `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development: ahead **1048**, behind **661**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Next: verify current SQLite and MySQL run outcomes; fix only confirmed remaining failures. Keep the Composer advisory visible until upstream supplies an audited fixed stable release; do not suppress the audit finding or introduce an unverified development dependency.


## Supplier refund reconciliation, cash-shift snapshot correction and latest CI — 2026-12-24

### Supplier cash refund evidence
- Added `database/migrations/2026_12_23_000900_create_financial_purchase_return_refunds.php`. It stores one immutable, tenant/workspace/branch-scoped record per purchase return with supplier return, financial account, journal entry, invoice/account currencies, refund/base amounts, historical inventory cost, price variance, reason, idempotency key and payload hash. Foreign keys and unique constraints prevent cross-Workspace references and duplicate refunds; SQLite/MySQL update/delete triggers protect accounting evidence and rollback refuses to remove evidence-bearing history.
- `postPurchaseReturnCashRefund` inserts evidence in the same transaction as the journal. Exact retries require a matching original journal and refund evidence; inconsistent/missing history fails closed. Generic journal reversal is blocked for these records.
- Bank reconciliation accepts only a positive statement deposit against the original supplier-refund journal and exact same account, date and amount. Invalid amount is rejected.
- Both account-balance projections (`accountBalanceAsOf` and analytics `bankBalances`) now include these purchase-return refunds; query joins have unique aliases and are present in both projections.
- `test_purchase_return_idempotency_replays_once_and_rejects_changed_financial_payload` now checks immutable evidence, positive supplier-refund bank matching, rejection of a mismatched deposit, analytics balance, bank-period closing snapshot, generic-reversal rejection and migration rollback protection.

### Cash-shift concurrency correction
- Previous MySQL run `51472004228` executed 2,045 tests with 24,143 assertions, 3 skipped and 1 failure: `cash shift close serializes with a concurrent cash movement`. Sale posting, purchase receipt, sale/purchase return replay, inventory adjustments, cash-shift payment and accounting-period concurrency tests passed.
- Root cause in the snapshot calculation: direct shift cash movements were inferred only from `ledger_entries.created_at` time-window filtering. This was not a reliable source of truth for the shift-specific movement under MySQL concurrency.
- `SharedOperationsService::closeShift` now sums direct movements by the explicit `operations_cash_movements.shift_id` and direction. It excludes those same journal entries from the generic time-window account-ledger sum to prevent double counting, while continuing to include AP/AR, cheque and other advanced financial journal legs in the snapshot.
- The MySQL concurrency regression remains strict: a successful movement must be reflected in the shift's expected closing amount; if close wins the lock, the movement is rejected and neither ledger nor movement is recorded.

### Static check correction
- Latest previous tests workflow `51472004221` completed the full SQLite test suite: **2,049 tests and 24,718 assertions** with 22 skips; it then failed the changed-file style check because `Branch` and `LedgerEntry` imports were out of alphabetical order in `CalculatePayrollRunTest`.
- Import order was corrected in `593b91ba654fd50ec2b0279113e7fb9852a2527a`.

### Security audit finding remains open
- Composer audit on the previous CI run `51472004240` still reports medium advisory `PKSA-5fcg-ymjr-sx1z` for `spomky-labs/pki-framework 1.6.4`, affected versions `>=1.6.2,<1.6.5`. It is not marked resolved.
- Packagist currently lists 1.6.4 as the latest stable version; a newer stable fixed version is not available in the checked registry metadata. Do not mask the audit or pin to an unverified development branch.
- The installed dependency chain is used by Laravel Passkeys/Fortify. Upgrade/replacement needs an audited compatible stable release and full WebAuthn/Passkeys regression validation.

### Changed files since the prior checkpoint
- `database/migrations/2026_12_23_000900_create_financial_purchase_return_refunds.php`
- `app/Services/Financial/FinancialDocumentService.php`
- `app/Services/Financial/ReverseFinancialTransaction.php`
- `app/Services/Operations/SharedOperationsService.php`
- `tests/Feature/Operations/SharedOperationsServiceTest.php`
- `tests/Feature/Payroll/CalculatePayrollRunTest.php`
- This checkpoint.

### Validation on latest implementation HEAD
- Latest implementation HEAD before this checkpoint update: `b0310bd5e1b3e1369f432d09593df88cc9fa7a41`.
- Tests workflow `51561877136`: **pending**.
- Operations MySQL workflow `51561877050`: **in_progress**.
- Security audit workflow `51561877006`: **completed / failure**.
- Previous MySQL concurrency failure is fixed in implementation but awaits this new run. No success is claimed before the latest suites conclude.
- No local PHP, Pint, PHPUnit, MySQL or SQLite command has been executed through this GitHub-only environment.

### Current branch separation and remaining mission
- Current observed `development`: `15342412dc0c3247b0129762f9ffbe7bd190100c`; current `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development: ahead **1053**, behind **723**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR was performed. No commit/file change was made to `development` or `main`.
- Remaining financial work: statutory/local multi-currency reports, legacy FX policy, broader cheque/branch settlement matrix, and dedicated compensating workflows for specialized credit and inventory evidence.
- Remaining commercial work: end-to-end sales/purchase/cash/stock reconciliation under multi-branch concurrency, approval edge cases and import/export round trips.
- Remaining integrations: live provider sandbox verification plus OTA/marketplace contract/credential verification; none are claimed live without credentials and real endpoint checks.
- Remaining platform work: backup/restore rehearsal, operational retention policy approvals and support/SLA validation.
- Next: verify current MySQL/SQLite runs on this HEAD, fix only confirmed failures and keep the Composer advisory visible until a fixed, compatible stable release is available.


## Continuation — MySQL cash-shift snapshot race and CI repair — 2026-12-24

- Active branch: `feature/lenya-financial-commercial-platform`.
- Implementation commits:
  - `84ea9cf4a91288a49a7663f0f8c21ed96d5fd795`: fixed stale cash-shift close snapshots under MySQL REPEATABLE READ.
  - `4c5c23df5f4b7738a25f48ef4425d73914ff334c`: sorted imports in `OperationsConcurrencyTest.php` to satisfy the changed-file PHP formatter.
- Root cause from exact-head MySQL run `51562492317`: `cash shift close serializes with a concurrent cash movement` observed one persisted movement but an expected closing amount of `0.0000` instead of `15.0000`. The close transaction made non-locking permission/branch reads before acquiring the Workspace lock. Under MySQL REPEATABLE READ those reads established a snapshot older than the movement commit, so the later explicit shift-movement query still read stale data despite lock serialization.
- Correction: `assertFinanceWritePermission` now performs a `lockForUpdate` membership read; `closeShift` acquires the Workspace row lock before its first consistent branch read, matching the Workspace-first write-lock order used by cash movements. The existing concurrency regression remains unchanged and continues to assert both persisted movement evidence and the exact shift snapshot.
- Exact-head CI evidence before these two corrective commits (candidate `bd3935920cf4cd86421c850953a22e49396d47d8`):
  - SQLite full suite: **2,049 tests, 24,718 assertions, 22 skipped**, passed.
  - Changed-file static quality: failed only because imports in `OperationsConcurrencyTest.php` were not alphabetically ordered; corrected in `4c5c23d`.
  - MySQL 8.4 full suite: **2,045 passed, 1 failed, 3 skipped, 24,149 assertions**. Sole failure was the cash-shift stale-snapshot race described above; corrected in `84ea9cf`.
  - Security Audit: failed because Composer still reports medium advisory `PKSA-5fcg-ymjr-sx1z` for `spomky-labs/pki-framework 1.6.4`, affected range `>=1.6.2,<1.6.5`. No suppression or unverified dependency replacement was made.
  - Frontend contracts/build and downstream quality steps were skipped after static quality failed. No pass is claimed for the two corrective commits until exact-head CI reruns.
- CI run IDs on candidate `bd393592`: Tests `51562492336`; Operations MySQL `51562492317`; Security Audit `51562492369`.
- Current observed `development` HEAD: `4df708536053c194cbe4ce9e8aeec3c5b2d1ca27`; `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development after implementation commits: ahead **1057**, behind **729**, status `diverged`; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. No merge, rebase, cherry-pick or PR. `main` and `development` were not modified.
- Validation limitation: no local PHP/MySQL/Node runtime is available in this GitHub-only environment. Only GitHub Actions provides executable test evidence.
- Next: verify current feature HEAD, then continue remaining supplier/customer-credit compensation, branch-level bank/cheque settlement and sale/purchase/stock reconciliation. Keep the final broad test matrix deferred until implementation scope is complete; run targeted CI after this confirmed concurrency repair. Keep the Composer advisory visible until an audited stable fix is available.


## Lock-order hardening follow-up — 2026-12-24

- Follow-up commit: `69eb1671c13ac51233ab06dea90f3708abe7b5f0`.
- The first concurrency patch identified the stale MySQL consistent-read view but did not yet put the Workspace lock ahead of every read in the close path. The final correction centralizes `lockWorkspaceForFinanceOperation` and applies it before permission/membership and branch reads in `openShift`, `cashMovement`, and `closeShift`.
- The finance permission lookup uses a locking read after the Workspace lock. This keeps a single lock order — Workspace, membership/permission, shift, then account — and avoids introducing a membership-first/workspace-second inversion against sale posting and other Workspace-first writers.
- `closeShift` now waits for the Workspace serialization lock before its first consistent read. When a concurrent movement commits first, the subsequent branch lookup and direct movement snapshot are read from a current transaction view; when close wins first, the movement observes the closed shift and is rejected.
- This is an implementation correction based on the exact MySQL failure, not a verified test pass. Re-run the unchanged `OperationsConcurrencyTest::test_cash_shift_close_serializes_with_a_concurrent_cash_movement` on MySQL 8.4 and SQLite at the new exact head.
- Latest implementation commit: `69eb1671c13ac51233ab06dea90f3708abe7b5f0`. The checkpoint itself is updated in the following documentation commit.


## Customer-credit refund compensation — 2026-12-24

- Implementation at candidate `f202631eb2ff9c6c607eae4cf769df35b8a9bc46`:
  - Added migration `2026_12_24_000100_create_financial_receivable_credit_note_refund_reversals.php` and immutable, append-only reversal evidence with workspace/branch/refund/journal foreign keys, one-to-one uniqueness, idempotency uniqueness, and rollback protection.
  - Added `FinancialDocumentService::reverseCustomerCreditNoteRefund`. It validates tenant/workspace/source document/refund/branch relationships, uses the standard accounting and bank-period guards through `ReverseFinancialTransaction`, creates a balanced journal reversal, stores immutable compensation evidence, and writes a dedicated audit event. The original refund record is never updated or deleted.
  - Generic journal reversal remains blocked for customer-credit refund evidence. Only the dedicated workflow can pass the narrowly scoped bypass; the reversal evidence itself is included in the generic immutable-evidence guard.
  - Reversed payouts are excluded from active-refund totals in both credit application and payout calculations. Available customer credit is restored; receivables UI now shows reversal date, reason and reversal journal ID and offers a reason-required reversal action to authorized managers.
  - Added feature coverage for pre/post reversal balances, idempotent replay and changed-payload rejection, exact opposite journal lines, matching both the original refund and reversal against bank statement rows, immutable evidence, audit history, and protected migration rollback.
- Files changed in this section: `app/Services/Financial/FinancialDocumentService.php`, `app/Services/Financial/ReverseFinancialTransaction.php`, `app/Http/Controllers/Workspaces/AdvancedFinancialController.php`, `routes/advanced-finance.php`, `resources/js/pages/workspaces/financial-receivables/index.tsx`, `database/migrations/2026_12_24_000100_create_financial_receivable_credit_note_refund_reversals.php`, `tests/Feature/Operations/SharedOperationsServiceTest.php`.
- Validation on candidate `f202631`:
  - `operations-mysql` workflow `51580175605`: in progress; migration/test steps not yet completed when checkpoint was written.
  - `tests` workflow `51580175467`: pending.
  - `security-audit` workflow `51580175456`: failed on the existing Composer advisory `PKSA-5fcg-ymjr-sx1z` affecting `spomky-labs/pki-framework 1.6.4` (`>=1.6.2,<1.6.5`). The lockfile's transitive constraint from `web-auth/cose-lib 4.9.0` allows the fixed minor patch, but no stable `1.6.5` release is currently available in the package registry. Do not pin an unverified development branch or suppress the advisory; re-evaluate when a stable fixed release is published.
  - These workflows are attached to the candidate commit before this checkpoint-only commit. No pass is claimed until the final feature head is re-run.
- Updated progress estimate: Financial **87%**, Commercial **48%**, Integrations **70%**, Platform **36%**, overall **60%**. The increase reflects the dedicated customer-credit refund reversal path only; supplier purchase-return refund compensation remains a separate open item.
- Git protection: current `development` HEAD observed as `eb0106222a9d41042275a789f0174855bdecc7c2`; `main` HEAD remains `0339f608ea3055254128e7008210a1311838a14d`. Feature branch remains diverged (ahead **1074**, behind **735**) from `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge/rebase/cherry-pick/PR; neither protected branch was modified.
- Next: collect the pending SQLite/MySQL workflow results for the new reversal path, fix any exact-head regressions, then continue supplier refund/credit compensation and remaining branch settlement cases. Preserve the final broad test stage until the four implementation areas are otherwise complete.


## Bank reconciliation for customer-credit refund reversals — 2026-12-24

- Follow-up commit: `07a1aa7bda356509a4f91e551042c4df28124459`.
- Bank statement matching now recognizes the positive cash movement from a customer-credit refund reversal by joining the immutable reversal evidence to its original refund. Matching validates account currency, exact account-currency/base amount, local transaction date, Workspace and branch through the existing bank matching guards.
- The reversal journal remains a normal balanced reversal entry; the bank balance snapshot reads its reversed debit line while the original refund keeps its original immutable cash-out movement. The feature test now exercises matching both the original refund and its reversal.
- Current CI for candidate `07a1aa7`: MySQL workflow `51580369925` in progress (container initialization); SQLite/full tests `51580369876` pending; security audit `51580369951` failed on the same published medium advisory for `spomky-labs/pki-framework 1.6.4`. No test pass is claimed yet.
- Current feature implementation commit: `07a1aa7bda356509a4f91e551042c4df28124459`. Current observed `development` HEAD remains `eb0106222a9d41042275a789f0174855bdecc7c2`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. Feature branch is ahead **1076**, behind **735**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Protected branches remain untouched.
- Next: collect the exact-head CI result for the bank-reversal matcher, then proceed to supplier-return/credit compensation and remaining financial/commercial integration gaps. Do not treat the current candidate as fully tested.


## Supplier credit-note compensation — 2026-12-24

- Implementation at candidate `831cbec6a494fbc32dfd5d81f495e8e4186b2ac7`:
  - Added `2026_12_24_000200_create_financial_payable_credit_note_reversals.php` with tenant/workspace/branch and credit-note/journal foreign keys, one-to-one/idempotency uniqueness, immutable database triggers, and rollback protection.
  - Added `FinancialDocumentService::reverseSupplierCreditNote`. It validates the payable, supplier, purchase order, return, branch and exchange-rate relationships; creates the exact journal reversal through the guarded reversal service; restores payable total/base total without changing paid amount; recalculates payable status; persists immutable evidence and a dedicated audit event.
  - Generic reversal remains blocked. Only this specialized workflow bypasses the immutable supplier-credit-note and purchase-return source references after verifying their relationship; the reversal evidence remains protected by the generic evidence guard.
  - Payables page/API now expose reversal date, reason and reversal journal ID, with a reason-required action for authorized managers.
  - Extended supplier credit-note feature coverage for idempotent replay, changed-payload rejection, exact opposite journal lines, restored payable balances/status, audit evidence, immutability and protected migration rollback.
- Files changed in this section: `app/Services/Financial/FinancialDocumentService.php`, `app/Services/Financial/ReverseFinancialTransaction.php`, `app/Http/Controllers/Workspaces/AdvancedFinancialController.php`, `routes/advanced-finance.php`, `resources/js/pages/workspaces/financial-payables/index.tsx`, `database/migrations/2026_12_24_000200_create_financial_payable_credit_note_reversals.php`, `tests/Feature/Operations/SharedOperationsServiceTest.php`.
- Validation on candidate `831cbec`: `operations-mysql` workflow `51581043217` is in progress (container initialization; migrations not yet started); `tests` workflow `51581043218` is pending; `security-audit` workflow `51581043208` failed on the existing Composer advisory `PKSA-5fcg-ymjr-sx1z`. No test pass is claimed for this candidate.
- Updated progress estimate: Financial **89%**, Commercial **48%**, Integrations **70%**, Platform **36%**, overall **61%**. Supplier credit-note compensation is now implemented; supplier cash-refund compensation and remaining branch settlement cases are still open.
- Git state at candidate: `development` HEAD `5c4b5926b5c6e0d93928e56c2cfec90c1c5c58a0`; `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`; feature ahead **1086**, behind **737**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge/rebase/cherry-pick/PR; protected branches remain untouched.
- Next: collect the exact-head CI results for both compensation workflows, fix any failures, then continue supplier cash-refund compensation, cheque/bank branch settlement and remaining commercial/integration/platform gaps.


## MySQL migration identifier correction — 2026-12-24

- Exact MySQL 8.4 failure on candidate `831cbec6`: migration `2026_12_24_000100_create_financial_receivable_credit_note_refund_reversals.php` generated an overlong default FK name for `created_by` (`financial_receivable_credit_note_refund_reversals_created_by_foreign`; MySQL error 1059). The migration stopped after table creation, so the subsequent rollback/reapply step also encountered the unrecorded partial table.
- Corrected both new reversal migrations to use explicit short FK names:
  - `fin_credit_refund_rev_created_by_fk`
  - `fin_payable_credit_rev_created_by_fk`
- Fix commits: `dc3bb805319860d6e111612cc35be0bbb3e25eb9` and `db52c20a0cfff2035b3c94e2b9e95c0513945e0a`.
- Candidate `db52c20a` CI: Operations MySQL `51581471581` queued; full tests `51581471603` pending; security audit `51581471489` in progress. No successful migration/test result is claimed until these complete.
- Current observed `development` HEAD: `5c4b5926b5c6e0d93928e56c2cfec90c1c5c58a0`; `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`. Feature branch remains isolated and diverged (ahead **1090**, behind **737** at this candidate); no merge, rebase, cherry-pick or PR.
- Next: verify MySQL migrations complete cleanly on a fresh runner, then review the SQLite/MySQL feature test results and repair any additional issues before continuing.


## Sales discount approval UI and coverage — 2026-12-24

- Implementation candidate: `7524154e8d783e19f4fbc9d89c1350ded85351a7`.
- Exposed the existing two-level sales discount approval workflow in the operations sales page:
  - Pending discounted orders show the required/completed level, discount amount/reason and approval history.
  - Level one requires operations management; level two requires both operations and finance management. The backend still enforces a different approver for each level and prevents the creator from approving their own order.
  - Approval reasons are required and validated; the UI submits through the existing throttled route and follows the backend permission boundary.
- Added `test_sales_discount_requires_two_distinct_approvals_before_posting`: covers creator self-approval rejection, posting blocked before approval, level-one approval, same-user level-two rejection, level-two finance approval, final approval state and audit count.
- Existing purchase approval path was rechecked: `WorkspaceProcurementService` already provides the staged procurement request/evaluation/approval flow and dedicated feature tests; no duplicate purchase-approval engine was introduced.
- CI status:
  - MySQL migration and rollback/reapply steps passed on candidate `db52c20a`; the full Laravel suite was cancelled by a newer push before completion. The cancelled MySQL job `51581471581` was queued for rerun.
  - Quality/frontend workflow `51582344223` is running on candidate `5020c70b`; it includes the sales approval UI but predates the new sales approval feature test and the final permission-gate adjustment.
  - Security audit `51582344350` failed on the known Composer advisory `PKSA-5fcg-ymjr-sx1z`; no dependency downgrade or advisory suppression was applied.
  - No exact-head full test pass is claimed for `7524154`.
- Updated progress estimate: Financial **89%**, Commercial **50%**, Integrations **70%**, Platform **36%**, overall **61%**.
- Git state at this implementation candidate: `development` HEAD `5c4b5926b5c6e0d93928e56c2cfec90c1c5c58a0`; `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`; feature ahead **1095**, behind **737**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch was modified; no merge/rebase/cherry-pick/PR.
- Next: complete the queued MySQL rerun, obtain an exact-head quality/test run after the current workflow queue clears, and fix any failures. Then continue the supplier cash-refund compensation gap and the remaining integration/platform work.


## MySQL concurrency regression — 2026-12-24

- MySQL 8.4 run `51581471581` completed with migrations and rollback/reapply **passing**, but the full Laravel suite reported **2045 passed, 1 failed, 3 skipped** (24,206 assertions).
- Sole failure: `OperationsConcurrencyTest::test_cash_shift_close_serializes_with_a_concurrent_cash_movement`; one cash movement and its ledger entry existed, but the closed shift retained `expected_closing_amount=0.0000` instead of `15.0000`.
- Root cause: `lockWorkspaceForFinanceOperation()` called `CurrentTenant::require()` before acquiring the workspace row lock. `require()` performs a tenant SELECT, which could establish a stale MySQL REPEATABLE READ snapshot before waiting for the workspace lock.
- Fix commit `77f95cdd6a3fc6d6afa84cfd679054a7f8c76cbe`: resolve the already-established tenant ID via `CurrentTenant::id()` (no database read), then acquire the workspace `FOR UPDATE` lock before any consistent read. Existing cash-shift concurrency test is the regression guard.
- New MySQL 8.4 validation run `51584801302` is queued for the fix. Do not mark the concurrency case passed until this run completes.
- Latest implementation commit: `77f95cdd6a3fc6d6afa84cfd679054a7f8c76cbe`; current `development` HEAD `c0a8d6dea7ec45fb08408ee22372f93c4a2cf4fe`; current `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`; feature ahead **1097**, behind **739**. Main and development remain untouched.
- The sales discount approval feature test added after the earlier MySQL candidate still awaits an exact-head test run.
- Next: verify MySQL concurrency regression fix; if green, run/review the full current-head quality and test matrix, then continue remaining supplier refund, platform account lifecycle and support SLA gaps.


## Regression test assertion correction — 2026-12-24

- Latest completed CI for the preceding candidate `77f95cdd6a3fc6d6afa84cfd679054a7f8c76cbe`:
  - SQLite full suite: **2050 tests, 24,794 assertions, 1 failure, 22 skipped**.
  - The sole failure was `SharedOperationsServiceTest::test_purchase_return_supplier_credit_note_reduces_the_matching_payable_and_posts_wac_journal_once`, at the payable-card serialization assertion. The API card serializes its total as `"8"`, while the test incorrectly expected `"8.0000"`; persisted database amount/base total assertions remain fixed-scale and are unchanged.
  - Corrected only the card serialization expectation to `"8"` in commit `7c0fea6c3d155d6a3582f168f66c4ade2667ef82`. No production behavior was changed for this test-only mismatch.
  - MySQL 8.4 run `51584801302`: migrations passed; rollback/reapply passed; full suite was cancelled by a newer push before completion. It is not a pass.
  - Security audit `51584801293` failed on the previously recorded Composer advisory `PKSA-5fcg-ymjr-sx1z`; no suppression or unsafe dependency change was made.
- Latest implementation commit: `7c0fea6c3d155d6a3582f168f66c4ade2667ef82`. Latest observed `development` HEAD: `87ccc61f4bcbd6d82d56509c2615be65af158e83`; feature ahead **1100**, behind **742**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. `main` was not modified. No merge/rebase/cherry-pick/PR.
- Validation for `7c0fea6`: workflow run has not appeared in the Actions listing at checkpoint update time; no passing result is claimed.
- Next: verify CI for `7c0fea6` including the full SQLite and MySQL suites, then continue remaining supplier cash-refund compensation and integration/platform gaps. Preserve the existing failing advisory as an explicit release blocker until resolved safely.


## Supplier cash-refund compensation and operations UI — 2026-12-24

- Implementation candidate: `2a7b43cf740c40dc068d38626dc26e64d114ba63`.
- Completed the dedicated compensation path for a supplier cash refund created by a purchase return:
  - New migration `2026_12_24_000300_create_financial_purchase_return_refund_reversals.php` stores immutable, tenant/workspace/branch-scoped reversal evidence, unique per original refund and idempotency key, with SQLite/MySQL update/delete triggers and rollback protection.
  - `FinancialDocumentService::reversePurchaseReturnCashRefund` validates the purchase order, return, refund evidence, branch, original journal, account type/currency, reason and idempotency payload; posts the exact opposite journal through the guarded reversal service; retains the original return/refund rows; and records an audit event.
  - `ReverseFinancialTransaction` permits bypass of the purchase-return source/refund guards only for this dedicated compensation workflow. Generic journal reversal remains blocked.
  - Added a throttled workspace route and controller action.
  - Operations data now includes purchase-return cash refund/reversal history. The purchasing document UI shows the amount/currency, reversal status and a reason-required compensation action. The action's client permission gate explicitly allows finance managers without granting broader operations write access.
  - Added feature coverage for exact opposite journal lines, replay idempotency, changed-payload rejection, immutable evidence, protected migration rollback and generic-reversal rejection.
- Other fixes in this work interval:
  - Corrected the supplier-credit payable-card test's decimal serialization expectation (`"8"`, not `"8.0000"`) without changing production amount precision.
  - Corrected a test-only PHP namespace escaping error discovered by CI.
  - Corrected the cash-refund reversal UI to accept shared cash accounts with a null branch, consistent with the original refund posting policy.
- Files changed for this section: `app/Services/Financial/FinancialDocumentService.php`, `app/Services/Financial/ReverseFinancialTransaction.php`, `app/Http/Controllers/Workspaces/AdvancedFinancialController.php`, `routes/advanced-finance.php`, `database/migrations/2026_12_24_000300_create_financial_purchase_return_refund_reversals.php`, `tests/Feature/Operations/SharedOperationsServiceTest.php`, `app/Services/Operations/SharedOperationsService.php`, `resources/js/components/workspaces/operations/operations-live-page.tsx`.
- CI and validation:
  - MySQL 8.4 migration step passed on run `51607787907`; the full Laravel suite was still running when recorded.
  - SQLite full PHPUnit suite on run `51607787927` was still running when recorded. Its earlier candidate `e489ce7` failed before tests executed due to the test-only PHP namespace escaping typo; fixed in `65e8826`.
  - Latest exact-head tests run `51608168691` for `2a7b43c` was queued/pending at checkpoint time. No full-suite pass is claimed.
  - Security audit `51608168674` continues to fail on medium advisory `PKSA-5fcg-ymjr-sx1z` affecting `spomky-labs/pki-framework` 1.6.4 (affected `>=1.6.2,<1.6.5)); three abandoned-package notices also remain. No advisory suppression or lockfile hand-edit was applied.
- Progress estimate: Financial **90%**, Commercial **50%**, Integrations **70%**, Platform **36%**, overall **62%**. Remaining major work includes bank/branch settlement edge cases, commercial purchase/sales concurrency and approval coverage, integration recovery/configuration gaps, and platform lifecycle/retention/support gaps.
- Git state before checkpoint commit: `development` HEAD `b60f3521d32763beb023669ca9e39fd13d446035`; `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`; feature ahead **1113**, behind **744**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Only the dedicated feature branch was changed; no merge/rebase/cherry-pick/PR.
- Next: collect the exact-head SQLite, MySQL and frontend results; fix any regressions. Then continue the remaining commercial and integration/platform work. Keep the Composer advisory visible as a release blocker until a compatible patched dependency resolution is verified.


## Bank-linked purchase refund reversal guard and dependency advisory closure — 2026-12-24

- Implementation candidate: `97289981199e75613f3ab1d511784da8356c0f33`.
- The first SQLite execution of the new purchase-return cash refund compensation test identified one more immutable reference: `financial_bank_transactions.matched_ledger_entry_id`. The dedicated compensation path now preserves that original bank-statement match without rewriting it, while recording a separate reversal journal and immutable compensation evidence. Generic reversal remains blocked.
- Removed the temporary diagnostic detail from the generic reversal validation message.
- Corrected the supplier-credit payable-card amount assertion to compare numeric decimal equality, avoiding backend-specific serialization differences (`8` versus `8.0000`).
- Dependency security fix:
  - Official `spomky-labs/pki-framework` tag `1.6.5` is signature-verified and is outside the advisory's affected range `>=1.6.2,<1.6.5`.
  - Updated only the package metadata/reference in `composer.lock` to signed release commit `4f6f5a392a0175e7a2dd90c040325b669bbcfd1f`. Its new `symfony/polyfill-intl-normalizer ^1.20` requirement is already present in the lockfile at `v1.43.0`; dependent constraints `^1.6.2` and `^1.0` accept 1.6.5.
  - Security audit `51609860113` passed both Composer and npm dependency audit steps on candidate `9728998`. No advisory suppression was used.
- CI:
  - On candidate `82db2f4`, the full SQLite suite is still running in workflow `51609817089`; its previous candidate `b006800` reported the missing bank-transaction guard before this fix. No pass is claimed yet.
  - On candidate `9728998`, MySQL 8.4 migrations passed in workflow `51609860035`; full MySQL suite is running. The exact-head general tests workflow `51609860068` is pending.
  - Migration rollback/reapply and frontend/static checks still require exact-head completion.
- Latest observed Git state: `development` HEAD `ec5be7c45d51b31f9507259f443c72db13dfd275`; `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`; feature ahead **1118**, behind **745**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Main/development remain untouched; no merge/rebase/cherry-pick/PR.
- Progress estimate unchanged: Financial **90%**, Commercial **50%**, Integrations **70%**, Platform **36%**, overall **62%**. Next: finish exact-head SQLite/MySQL/frontend validation and resolve any new failures, then continue remaining commercial, integration and platform gaps.


## Closed-period test fixture correction — 2026-12-24

- The SQLite suite on candidate `82db2f4` advanced past the immutable bank-match guard and exposed the expected accounting-period protection: the test had already closed the same bank period in which it then attempted to reverse the refund. Production guard behavior is correct; reversal must post in an open period.
- Updated the feature test to post the original bank refund in the prior period, match its bank-statement row on that original transaction date, close that prior period, then submit the compensation in the current open period. The source bank match remains immutable.
- Latest code candidate: `413030b033302e8ad23e89cc1966ee3a93826240`.
- Security audit on `413030b` passed Composer and npm audit steps (`51610758845`). The PKI framework 1.6.5 patch removes the previously reported Composer advisory.
- CI on `413030b`: tests `51610758956` pending; MySQL 8.4 workflow `51610758849` running (migration stage not yet reported complete at this checkpoint); no exact-head full-suite pass claimed.
- The previous `9728998` SQLite run was still running when this checkpoint was updated; its test fixture predates the prior-period adjustment and is not the final candidate.
- Latest observed Git state: `development` HEAD `ec5be7c45d51b31f9507259f443c72db13dfd275`; `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`; feature ahead **1120**, behind **745**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch was changed; no merge/rebase/cherry-pick/PR.
- Next: finish SQLite/MySQL and frontend checks on `413030b`, resolve failures, then continue remaining commercial, integration and platform gaps. Progress estimate remains Financial **90%**, Commercial **50%**, Integrations **70%**, Platform **36%**, overall **62%**.


## Exact-head CI failure triage and regression corrections — 2026-12-24

- Baseline candidate inspected: `413030b033302e8ad23e89cc1966ee3a93826240`.
- Exact candidate CI:
  - Security audit run `51610758845`: **passed** (Composer and npm audit).
  - SQLite full suite run `51610758956`: **failed with 2 errors** across 2,050 tests (24,732 assertions; 22 skipped):
    1. `SharedOperationsServiceTest::test_customer_credit_can_be_paid_out_once_and_only_remaining_value_can_be_applied`: undefined `$return` while calculating the bank statement date. The correct source record is the already-loaded customer credit refund `$refund`.
    2. `SharedOperationsServiceTest::test_purchase_return_idempotency_replays_once_and_rejects_changed_financial_payload`: the test moved the frozen clock to the day before subscription `starts_at`, so the active subscription disappeared and the correct quota guard made the Workspace read-only.
  - MySQL 8.4 run `51610758849`: migrations passed; migration rollback/reapply passed; full Laravel suite **failed 4 tests** (2,043 passed, 4 failed, 3 skipped):
    1. The receivable-payment/cash-shift assertion omitted the 2.00 opening balance; correct expected closing amount is 4.00 when the 2.00 receivable payment commits before close, or 2.00 when it commits after close.
    2. The same-key cash movement test incorrectly expected an idempotent identical replay to raise a conflict. The service correctly acknowledges the replay as success while persisting one movement and one journal.
    3–4. The two SQLite errors above.
- Corrective test-only commits on the dedicated feature branch:
  - `3b9fd8f67b2a82bee686be66e55f20a59046c928`: use `$refund->created_at` for customer credit refund bank date; move subscription `starts_at` two days earlier before freezing the historical posting clock.
  - `546bde30341d514e3490105bf76e364f297133a0`: align receivable/cash-shift expected balance and assert two successful acknowledgements (one idempotent replay) with exactly one persisted movement.
- No production code was changed in this triage. The concurrency service's Workspace-first lock and idempotent replay behavior remain intact; no race fix is claimed from the prior test output.
- CI for the first corrective commit `3b9fd8f` queued MySQL run `51613728178`, security audit `51613728107` (in progress at inspection), and tests run `51613728116` (queued). These runs were created before the second correction commit and are **not exact-head validation** for `546bde3`.
- Current implementation progress remains Financial **90%**, Commercial **50%**, Integrations **70%**, Platform **36%**, overall **62%**. The corrections are test-fixture/assertion changes only.
- Latest observed `development` HEAD during triage: `8baa9002d5d875c211b6001f7f8d715ef3ecbd33`; latest observed `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`. Branch remains diverged; no merge, rebase, cherry-pick, PR, or protected-branch update.
- Next: trigger/collect exact-head CI for the combined branch state after `546bde3`; resolve all remaining test failures. Then continue the outstanding financial FX/statutory policy, commercial reconciliation, provider adapter/recovery, and platform lifecycle/backup/support work before the final comprehensive validation phase.


## Legacy FX review completion and pagination — 2026-12-24

- Repaired the legacy FX review React page, which was malformed JSX and could not build:
  - Restored the amount/header container and valid permission-conditional form structure.
  - Restored the idempotency_key validation error display and added explicit no-valid-rate disabled state.
  - Kept the form bound to the existing same-Workspace rate options and existing server-side validation; no client-supplied rate value is trusted by the backend.
- Completed the legacy FX backlog navigation:
  - ListLegacyLedgerFxEntries::pageData now accepts a bounded page number, uses stable occurred_at/id ordering and 200-row offset pages, and returns page metadata plus hasMore.
  - Controller passes the integer query value from page.
  - RTL page exposes previous/next navigation, so entries beyond the first 200 can be reviewed.
  - Added test_legacy_fx_review_backlog_is_paginated_without_skipping_rows with 201 historical entries and first/second page assertions.
- Commits:
  - ba75778f40332480cfb860052f3231a3c5903ecd: repair malformed legacy FX review JSX.
  - e8d62988b5fae31a1ff1db077fb76ce69bd17656: add service-side pagination.
  - 0a52f074210ece99fd5e471dd0ac1227b133d47e: pass page parameter from controller.
  - deb624ccf2102fa5fdc53baceecfe80e0b1f69ba: add RTL previous/next navigation.
  - ff146bec0780cc2dd7e15708ff340c471b425479: add 201-row pagination regression.
- No database migration or production ledger mutation was introduced in this slice.
- Validation:
  - Security audit run 51614174026 on exact code/test candidate ff146bec: passed (Composer and npm).
  - Tests run 51614174031: pending at checkpoint update.
  - MySQL 8.4 run 51614173997: queued/in progress at checkpoint update; no migration or suite result claimed yet.
  - Earlier baseline run 51613961885 on ba75778 was cancelled after a newer push; it is not a pass.
  - No local PHP, PHPUnit, TypeScript or browser execution is available in this runtime.
- Current implementation estimate: Financial 91%, Commercial 50%, Integrations 70%, Platform 36%, overall 63%. The increase reflects the repaired, paginated legacy FX remediation path; it does not represent test completion.
- Latest observed development HEAD: ea7ad70ae1a10c969ecfb37a6803ffde57e875c1; main remains 0339f608ea3055254128e7008210a1311838a14d. Feature comparison immediately before this checkpoint commit: 1129 ahead / 747 behind, diverged from merge base abdd55484c8502d63508554e6a93f324cce50d04.
- Protected branches remain unchanged by this mission. No merge, rebase, cherry-pick or PR was performed.
- Next: collect exact-head tests/MySQL results, resolve failures, then continue the cross-module commercial reconciliation matrix, integration provider recovery/adapter gaps and platform subscription/retention/backup/support gaps. Do not claim external provider connectivity without actual credentials and sandbox evidence.


## Repository coordination refresh — 2026-12-24

- Current code/test candidate remains `ff146bec0780cc2dd7e15708ff340c471b425479`; latest docs/checkpoint commit before this refresh was `ff93626e82ab45964b86c632d35d4a2c3d7c7513`.
- During this work, `development` advanced from the previously observed `ea7ad70ae1a10c969ecfb37a6803ffde57e875c1` to `75c02bfdfb8fa90d30cc9a60952d2c3bd8daf07b`. Current comparison: feature is **1130 ahead / 748 behind**, diverged from merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; comparison confirms `development` is 4102 commits ahead of `main`. No protected branch was written by this mission.
- Exact code/test candidate CI:
  - Security audit `51614174026`: **success**.
  - SQLite tests `51614174031`: full PHPUnit suite still running; later static/frontend/migration stages not yet reached.
  - MySQL 8.4 `51614173997`: migrations **success**; full Laravel suite still running; rollback/reapply not yet reached.
- The checkpoint-only commit is intentionally not treated as a tested code change. Do not mark the branch merge-ready until exact-head test, MySQL suite/rollback, static checks and frontend build all finish successfully, and the large development divergence is addressed only through a separately approved integration plan.


## Accelerated integration recovery and adapter hardening — 2026-12-24

- Added regression coverage for the existing SMS delivery-report recovery path in `CustomerIntegrationFailureStateTest`:
  - A received, unapplied report with exactly one matching SMS message is requeued.
  - An already-applied report is not requeued.
  - An orphan provider message reference is retained for review and is not dispatched.
  - The test uses `Bus::fake()`; it does not call an external SMS provider or mutate delivery outcomes.
- Hardened `ReservationChannelRegistry` to require adapter capability declarations to be a proper zero-based list, matching the stricter Commerce Channel registry contract. Associative capability maps are rejected instead of being silently accepted.
- Added a regression test proving malformed associative reservation capability declarations fail closed with `LogicException`.
- Commits:
  - `7f43458838ea43d97b81fa425aee486761f1dbe3`: SMS delivery report recovery regression.
  - `c644e83a5dadd489ac0b42ed7d75f7bc841339c4`: reservation capability list validation.
  - `6a57914b02173bb77a3582050603b0d53247a975`: malformed capability regression.
- No migration, live provider request, or production data mutation was introduced.
- Validation: source review completed; GitHub Actions for the latest source commit have been triggered by the push and are not yet reported green. No local PHP/PHPUnit runtime is available in this session.
- The branch head before this update was `81e82e8ddc3275ad6d98f66ea235ac40dded875b`; `development` was `75c02bfdfb8fa90d30cc9a60952d2c3bd8daf07b`. This feature remains isolated; do not merge/rebase/cherry-pick or write to protected branches.
- Progress estimate remains Financial **91%**, Commercial **50%**, Integrations **72%**, Platform **36%**, overall **64%**. The increase is limited to tested-source coverage/hardening and is not a claim that external reservation connectivity exists.
- Next: build the missing durable reservation-channel operation lifecycle (scope revalidation, encrypted payload, idempotency, bounded retry, worker fencing and audit) or document provider-specific blockers; then continue commercial settlement reconciliation and platform support/retention operations.


## Platform workspace lifecycle visibility — 2026-12-24

- Platform Admin dashboard now explicitly reports archived Workspace count in addition to total and active counts.
- Archived Workspace count is derived from the same existing `archived_at` capability check used for active count; it does not change subscription entitlements, quota calculations, or archive state.
- The UI labels archived workspaces as still consuming capacity, consistent with the entitlement model.
- Added a Feature regression that creates one personal and two business workspaces, archives one business workspace, and asserts total=3, active=2, archived=1, business=2, personal=1.
- Commits:
  - `dc547a648f87ed429349fb58aa06cb74d9a272d1`: expose archived count from platform dashboard controller.
  - `68ebc80dc66a02f5ca3e5c7a64fee87fcb998ee5`: display archived count in admin dashboard.
  - `bb2897f71a08eae001cd0ba12a1f099c01946df3` and `dc0ea5a5fe20c4d9d47b0c71d13ffd7f42d5bd45`: add archived capacity regression and its dependencies.
- No migration or destructive action was introduced. Test execution is pending GitHub Actions for the latest source candidate; no pass is claimed yet.
- Latest observed branch head: `dc0ea5a5fe20c4d9d47b0c71d13ffd7f42d5bd45`. Latest observed `development` head: `9fd4fe441f03fe96304ff5b2cdf95bdfb1724433`; feature comparison: **1139 ahead / 749 behind**. The merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch changes or history rewrites.
- Current implementation estimate: Financial **91%**, Commercial **50%**, Integrations **72%**, Platform **38%**, overall **65%**. This increase covers archived Workspace reporting only; broader platform lifecycle, support and retention gaps remain.
- Next: collect exact-head tests/security/MySQL results, then continue with the persistent reservation operation lifecycle and commercial settlement/reconciliation coverage. Branch is not merge-ready while validation is pending and the divergence remains unresolved.


## Latest SQLite CI failure correction — 2026-12-24

- Exact SQLite workflow `51614174031` completed with **1 error / 2,051 tests / 24,802 assertions / 22 skipped**. The only error was in `SharedOperationsServiceTest::test_purchase_return_idempotency_replays_once_and_rejects_changed_financial_payload`.
- Root cause was a test fixture date mismatch, not a production accounting defect: the supplier refund journal was intentionally posted under a frozen clock in the prior open period, but the imported bank statement row was dated today. Bank matching correctly rejected the mismatch.
- Corrected the test to derive `bankDate` from the immutable `financial_purchase_return_refunds.created_at` timestamp in the Organization timezone, matching the original refund posting date. This preserves the closed-period and immutable bank-match invariants.
- Test-only correction commit: `d113ea6d9ba4502ec7d51560da5d52e328971bf4`.
- Security audit `51615513811` on prior source candidate `dc0ea5a`: **success**. The corresponding SQLite run `51615513770` was still pending and MySQL run `51615513823` was in progress at the last inspection; they are superseded by the new test-only commit and must not be reported as exact-head passes.
- Next: collect exact-head Actions for `d113ea6`; verify the purchase-refund bank match and archived Workspace regression, then resolve any remaining failures. Production code was not changed in this correction.


## Current coordination and CI snapshot — 2026-12-24

- Current branch HEAD before this checkpoint commit: `a2b740347f8316b01c795e8f38f49d3c9202ee37`.
- Current source/test candidate: `d113ea6d9ba4502ec7d51560da5d52e328971bf4`.
- Exact source candidate CI:
  - Security audit `51615765297`: **success**.
  - SQLite full suite `51615765288`: **in progress** (quality job has started; full suite not yet reported).
  - MySQL 8.4 `51615765210`: **in progress** (container initialization stage at last inspection).
- The prior SQLite failure on `ff146bec` is corrected by aligning the imported purchase-refund bank row with the original immutable refund timestamp. The latest candidate is pending confirmation; do not mark the suite green yet.
- Latest observed `development` HEAD: `83b9f26b53eae0c1650e766d72e1208531d91cc4`; latest observed `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Current feature comparison: **1142 ahead / 750 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Development continues advancing independently; no rebase, merge, cherry-pick, PR, or protected branch update was performed.
- Overall implementation estimate remains **65%**: Financial 91%, Commercial 50%, Integrations 72%, Platform 38%. These are implementation estimates, not validation completion.
- Next: collect exact candidate CI, resolve any failures, then implement the persistent reservation-channel operation lifecycle and continue commercial settlement and platform lifecycle/support gaps. Branch is not yet ready for integration review because final CI is pending and the branch is significantly behind current development.


## PHPUnit bootstrap syntax defect found and corrected — 2026-12-24

- The exact candidate `d113ea6d9ba4502ec7d51560da5d52e328971bf4` failed both SQLite and MySQL test jobs before PHPUnit could load the suite.
- Root cause: an extra literal backslash in the newly added `ReservationChannelRegistryTest::test_registry_rejects_associative_capability_maps` exception expectation caused a PHP parse error at line 118. This prevented the full suite from bootstrapping; it was not a runtime database failure.
- Corrected the malformed exception class reference and verified the committed file line contains a single namespace separator.
- Fix commits: `0491f07348f04a960aa511f5f83eaf41e95aa1e3` (initial correction attempt) and `7b93d0d81989af22a31949019f15fc02f6145ab1` (corrected the intended test line after re-reading the exact committed file).
- Exact-head CI for `7b93d0d` has not yet been returned by the workflow API at checkpoint time. Do not claim PHPUnit success until SQLite and MySQL both complete on this candidate.
- Other validation from the failed run: runtime route inventory reported 751 routes and 0 unresolved controller targets; AI load tooling Node suite passed 11/11; migrations and MySQL rollback/reapply completed successfully; security audit on prior candidate `d113ea6` passed. Full PHP suite remains unvalidated after the syntax fix.
- Latest branch comparison observed before this checkpoint: feature was 1144 ahead / 753 behind current development, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Protected branches remain untouched.
- Immediate next action: obtain exact-head CI for `7b93d0d`, fix all resulting suite failures, and then address the large development divergence under an owner-approved integration strategy. Do not rewrite history or merge automatically.


## Post-fix validation queued — 2026-12-24

- Latest code fix: `7b93d0d81989af22a31949019f15fc02f6145ab1`; verified the malformed test line is now exactly `$this->expectException(\\LogicException::class);` (one namespace separator).
- GitHub Actions for that code candidate:
  - Tests run `51616791799`: queued at last inspection.
  - MySQL 8.4 run `51616791855`: queued at last inspection.
  - Security audit `51616791886`: in progress.
- Checkpoint-only branch head: `c26b1ff529e4d0e6104a8c78fc2ad90ffc8a52aa`.
- Current feature comparison: **1146 ahead / 754 behind**; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. Latest observed development SHA at the previous comparison was `e7a0693212bf73ccf303334161870fa8ad7af7c4`; main remains `0339f608ea3055254128e7008210a1311838a14d`.
- The failed run on `d113ea6` exposed only the PHPUnit parse error during suite bootstrap; migration rollback/reapply and the Node AI-load tooling checks passed. Full PHP assertions have not yet been rerun successfully after this correction.
- Integration architecture review confirms the commerce channel already has a durable operation service with encrypted payload, scoped authorization revalidation, idempotency, retry limits and worker fencing. Reservation channels currently have a registry/adapter contract but no equivalent persisted operation lifecycle. Avoid duplicating provider execution machinery without extracting shared primitives; next implementation should reuse the established commerce lifecycle patterns while preserving the separate reservation contract.
- No changes to `main` or `development`; no PR, merge, rebase or cherry-pick.


## Reservation registry CI assertion correction — 2026-12-24

- Exact CI for code candidate `7b93d0d81989af22a31949019f15fc02f6145ab1` completed with Security Audit **success**, SQLite Tests **failure**, and MySQL 8.4 **failure**.
- Both database jobs reached the PHP suite; the only reported failure was `ReservationChannelRegistryTest::test_empty_provider_configuration_does_not_claim_any_channel_is_connected`. The test expected `LogicException`, but `ReservationChannelRegistry::get()` intentionally throws the domain exception `ReservationChannelNotConfigured` (which extends RuntimeException).
- Corrected the assertion to expect the already-imported `ReservationChannelNotConfigured::class`; no production behavior was changed. Correction commit: `cfa0b8002588d524d5786cc23032ded47bf1cce9`.
- The prior jobs reported SQLite: 2,054 tests / 24,853 assertions / 1 failure / 22 skipped; MySQL: 2,050 passed / 1 failed / 3 skipped. No suite is marked green until exact-head CI for `cfa0b800` completes.
- Security audit `51616791886` succeeded. The failed test and MySQL job were `51616791799` and `51616791855` respectively.
- Current compare after correction: feature **1148 ahead / 762 behind** `development`; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`; observed development base SHA `4113fc5464aa78e12fb6424bf3ca3039ddceb9ac`. This is a material divergence and has not been reconciled because no rebase/merge/cherry-pick authorization exists.
- No changes to `main` or `development`; no PR, merge, rebase or cherry-pick.
- Next: collect CI for `cfa0b800`; continue the reservation durable operation lifecycle and the remaining commercial reconciliation/platform gaps. The application test suite remains pending.


## Reservation registry CI formatting correction — 2026-12-24

- Rechecked the dedicated feature branch and latest comparison before continuing: branch exists; feature was 1149 commits ahead and 980 behind `development`, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`; observed development HEAD `539135f12cade5e0b3141231bb5f27ff482d13f5`.
- Exact candidate `cfa0b8002588d524d5786cc23032ded47bf1cce9` had PHPUnit pass (2,054 tests, 24,853 assertions, 22 skipped); workflow failed only because `scripts/check-changed-php-format.php` found formatting issues in `ReservationChannelRegistryTest.php`. Security audit and Operations MySQL job succeeded.
- Corrected anonymous-class brace formatting and removed trailing blank lines in test file. Commit: `694175ac3b695b090c5d1041257d71af6ad2c77f`.
- No production code, migrations, external provider calls, or protected branches changed.
- Next: trigger and inspect exact-head CI for `694175a`; then continue the durable reservation operation lifecycle using the existing commerce operation primitives without duplicating or weakening scope checks, encrypted payload handling, idempotency, bounded retries, audit, or worker fencing.
- Branch remains diverged and is not integration-ready. No merge, rebase, cherry-pick, or PR was performed.


## Durable reservation channel operation lifecycle — 2026-12-24

- Added `reservation_channel_operations` with tenant/workspace/branch/requester foreign keys, scoped idempotency uniqueness, due/status indexes, encrypted payload storage, payload hash, attempt tracking, worker lease/token, safe external reference, encrypted cursor, retry metadata and retained-history rollback guard.
- Added `ReservationChannelOperationService` based on the established commerce operation lifecycle while retaining the reservation adapter contract:
  - validates provider/type/idempotency key and bounded JSON payload;
  - checks active Tenant/Workspace/Branch membership and module permissions before queueing and again immediately before provider execution;
  - encrypts payload and cursor, hashes canonical payload, rejects changed-payload idempotency replay;
  - claims with a processing token, enforces a 15-minute lease and 8-attempt ceiling, schedules bounded exponential retries, fences stale worker results, sanitizes provider metadata and audits lifecycle transitions.
- Added unique queued worker `ProcessReservationChannelOperation` and bounded recovery command `reservation-channels:recover-operations` for due and stale operations.
- Added `ReservationChannelOperationServiceTest` coverage for encrypted scoped persistence, idempotent replay/conflict, membership revocation before provider call, successful result/cursor persistence and due/stale recovery selection.
- Implementation commits (feature branch only): migration `8487ad8d0fdc4913edc9ac616927df2ad21c1353`; service `57cec3c544d7e81f393135b52eb510592d74f95b` plus audit/terminology corrections `4b042039c080588ed75122b34b860af93be773ea`, `a4ffa796973744602278e322dc0510b757770fe9`; worker `d0ea2b2ce12401a215e927ec87c007f23db4e6ce`; recovery command `4c70ef86ca13dc254dce9f6c9fbe8e26fb571baf` plus namespace correction `f82f193649aa7dc0e1a9c2290206624a74800a1d`; tests `6ec46d7e78f892799e261f455e6146e2947dd2e`, `961a262ab2d927003ec4f688bd8f19bc29fd9366`, `c060c16bb0c575629d3ef89c5e201908f2cda32a`, `c5d784506523525abcbc7365856933be915992a8`.
- Exact branch HEAD after these source changes: `a4ffa796973744602278e322dc0510b757770fe9`. GitHub Actions lookup for this exact head returned no workflow runs/status records at inspection; no CI pass is claimed. No local PHP/PHPUnit runtime is available in this session, so the new migration and tests remain pending execution.
- Latest observed `development` HEAD: `1bc7c80394d711b2139415651cbb87d882e933d7`; feature comparison: **1162 ahead / 984 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. The branch remains materially diverged and must not be rebased or merged without explicit owner approval.
- No production provider is registered by default; no live provider call, credential, external side effect, or protected branch update was made.
- Next: obtain exact-head CI by verifying the Actions trigger configuration/run history; fix any migration, formatting or test failures; then continue commercial settlement reconciliation and platform subscription/retention/backup/support gaps.


## CI status for reservation lifecycle candidate — 2026-12-24

- Source candidate `a4ffa796973744602278e322dc0510b757770fe9`:
  - Security Audit run `51654358640`: **success**.
  - Tests run `51654358637`: pending/queued; no job result yet.
  - MySQL 8.4 run `51654358679`: job `159667956432` in progress; migration and suite results not yet available.
- Earlier runs for intermediate commits were cancelled by newer pushes and are not validation evidence for the final source candidate.
- Current branch head at CI start: `a4ffa796973744602278e322dc0510b757770fe9`. Checkpoint update is documentation-only and does not change the source candidate.
- Do not claim the new reservation lifecycle is tested until SQLite/PHPUnit and MySQL 8.4 jobs finish successfully, including rollback/reapply and static/frontend stages.


## Final coordination refresh — 2026-12-24

- Latest feature branch HEAD (including this checkpoint history): `abe259d6ca08aaec224baee1155243e41f04a5e0`.
- Latest observed protected refs: `development` = `6458f8baa0285a3010afda4a199c993748154393`; `main` = `0339f608ea3055254128e7008210a1311838a14d`.
- Latest compare: feature **1164 ahead / 989 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Development advanced during this work; no protected ref was written.
- Exact source candidate CI remains tied to `a4ffa796973744602278e322dc0510b757770fe9`: security audit success; tests queued/pending; MySQL 8.4 migration step in progress. No suite or migration pass is claimed yet.
- No merge, rebase, cherry-pick or PR. Branch remains isolated and not ready for integration while CI is incomplete and divergence is unresolved.


## Scheduled reservation recovery hardening — 2026-12-24

- Found an operational gap during scheduler review: reservation operations had a recovery Artisan command but it was not registered in the production scheduler. Added a five-minute schedule with overlap protection, matching the existing commerce recovery cadence.
- Added a safe no-op guard when the reservation operation table is not installed, so deployments that have not migrated do not fail the scheduler.
- Expanded stale lease detection to recover legacy/incomplete `processing` rows with a null `processing_at` using their `updated_at` timestamp, while retaining the 15-minute threshold.
- Added a feature test asserting the recovery command is scheduled every five minutes.
- Changed files: `app/Console/Commands/RecoverReservationChannelOperations.php`, `routes/console.php`, `tests/Feature/Integrations/ReservationChannelOperationServiceTest.php`.
- Commits: command hardening `f359c30fb4ab1fa9230a1f7dde138b426bd722b9`; scheduler `0fee817eb6b5bfec11585502582464828d7922d9`; test `68c540197641dc3904e52fa3c5fdae2214e4c3c7`; Schema facade import correction `4b6822dec648d2e53b9fe084b62023a17eca715c`.
- Exact candidate `4b6822dec648d2e53b9fe084b62023a17eca715c` triggered CI: tests pending, security audit and MySQL jobs in progress at checkpoint time. Earlier intermediate CI runs were cancelled by later pushes and are not validation evidence.
- Next: await exact-head test/MySQL/security results, fix any failures, then move to commercial settlement reconciliation and operational backup/support readiness gaps.


## Reservation channel profile authorization and worker failure-path coverage — 2026-12-24

- Corrected reservation channel authorization to use the Workspace profile's actual `primary_module` instead of treating every non-retail business as `operations`. This enables the correct module permission/entitlement gate for hospitality, restaurant, rental, retail, gaming and industry-workflow profiles. The integration feature test now provisions a Hotel workspace so the hospitality path is exercised.
- Added reservation worker tests for bounded transient retry, stale worker fencing against a newer processing token, and fail-closed behavior after the eight-attempt ceiling. Existing membership-revocation test name was corrected so it does not claim to test fencing.
- Added test adapter callback solely to simulate a concurrent newer lease; no real provider integration is enabled.
- Relevant commits: profile authorization `6c8dc749260077cb7a213242934c9844bca4db30`; hospitality fixture `fae88af70be7a4aba33259f7ac7ce0864037f63c`; retry/fencing/exhaustion tests `6f701082f4c1c206ed846286f99d0e276c284c13`; test namespace syntax correction `061bc0dd663d1915530851b255dfbf849d5b2a55`; queue assertion robustness `b4c7a57f5c2cb0d0d70ccf147c893d2a1ee6cefc`.
- CI for candidate `fae88af` exposed a PHP syntax error in the newly added test's fully-qualified Schedule/Closure names (escaped backslashes); this was fixed. The same run's Node load-tool tests passed 11/11; PHPUnit did not start because of the syntax error. Its MySQL run was cancelled by subsequent pushes, so it is not evidence.
- Candidate `b4c7a57` is the current code-validation target; exact-head Actions results must be checked before declaring these tests green.
- Current integration risk: branch divergence from development continues to grow as development advances. No history rewrite or protected-branch change is authorized by this task; readiness for merge requires a separately approved integration strategy after the feature code and CI are stable.


## Retention safeguards for channel operation history — 2026-12-24

- Extended `docs/platform/data-retention-and-archival-policy.md` to cover the new commerce and reservation operation ledgers.
- Explicitly documented that operation history and encrypted payload/cursor are not currently auto-purged; rollback is blocked when history exists; no raw provider payload is written to Audit; future retention must preserve idempotency, dispute/chargeback windows and legal holds.
- Documentation commit: `ffd2a66179a76e1dc64c7a3a990b2c5b530c9374`.
- Validation candidate `b4c7a57f5c2cb0d0d70ccf147c893d2a1ee6cefc`: security audit success; test workflow queued behind earlier in-progress suite; MySQL workflow in progress. The previous `061bc0d` suite remains running and is not yet a final pass/fail.
- No retention purge, backup mutation, provider connection, merge, rebase or protected branch update was performed.


## Reservation cancellation financial authorization — 2026-12-24

- Reservation cancellation can trigger deposit/refund effects at a provider. The service now requires both the Workspace profile's primary-module manage permission and `finance.manage` for `reservation.cancel`; read/publish availability/rate operations retain the profile-module gate.
- Added a custom-role regression test proving a hospitality operator with `hospitality.manage` but without `finance.manage` cannot queue cancellation and creates no operation row.
- Commits: service authorization `69683c680aca36bb4e90c566e24daac79e111d97`; test `81435fd11b55a18b9d5f48c384f6d0a57cd00d14`; exception reference correction `9e636fd883933ae827f683ab9cfda967d498f4ec`.
- Exact candidate `9e636fd883933ae827f683ab9cfda967d498f4ec` has fresh Tests, MySQL and Security workflows queued/pending at checkpoint time. Prior candidate test failure was only a test-file syntax error, now corrected; no green status is claimed for this candidate yet.


## Merge-readiness overlap audit — 2026-12-24

- Compared both branch change sets from merge base `abdd55484c8502d63508554e6a93f324cce50d04`: feature changes 255 files; current development changes 290 files; **35 paths overlap**.
- High-risk overlapping paths include `app/Services/Financial/FinancialDocumentService.php`, `app/Services/Operations/SharedOperationsService.php`, `resources/js/components/workspaces/operations/operations-live-page.tsx`, `app/Services/DataExchange/DataImportService.php`, `app/Services/Financial/ChequeManagementService.php`, `app/Services/Integrations/SmsService.php`, `app/Services/Procurement/WorkspaceProcurementService.php`, `routes/web.php`, `composer.lock`, and related financial/operations tests.
- This is a path-overlap risk inventory, not proof of textual conflicts. No mergeability/conflict resolution is claimed.
- Because development is more than 1,000 commits ahead and many core files overlap, synchronizing histories is a high-impact integration operation. No merge/rebase/cherry-pick was performed; explicit owner approval is required before changing feature history or integrating development.


## Commerce channel worker reliability regression coverage — 2026-12-24

- Added feature tests for bounded transient retry scheduling, worker-token fencing when a newer lease replaces the current token during provider execution, and fail-closed behavior at the eight-attempt ceiling.
- Extended recovery coverage for legacy/incomplete `processing` rows whose `processing_at` is null; these must be redispatched as stale rather than stranded indefinitely.
- The test adapter now supports a deterministic callback to simulate a newer worker lease; no live provider call or external side effect is involved.
- Changed file: `tests/Feature/Integrations/CommerceChannelOperationServiceTest.php`.
- Commits: worker retry/fencing/exhaustion coverage `cb54cdbb7f0ca3a8f416c01079efbc860dd28035`; legacy null-lease recovery coverage `7ed9e9b5a950c2e9810de120e244ed0e20e711f0`.
- Tests are authored but not executed in this runtime. Exact-head GitHub Actions for `7ed9e9b5a950c2e9810de120e244ed0e20e711f0`: Tests pending, MySQL workflow pending, Security Audit queued at the time of checkpoint update. No passing result is claimed.
- Current observed refs: feature `7ed9e9b5a950c2e9810de120e244ed0e20e711f0`; development `6e157ec2fe81d6390f86ddb4af2203e501b68054`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Current compare: feature 1186 ahead / 1009 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. The branch remains isolated and is not integration-ready. No merge, rebase, cherry-pick or PR was performed; protected refs remain untouched.
- Next: inspect exact-head CI results, resolve failures, then continue the cross-module sales/purchase/refund/settlement reconciliation and platform operational-readiness gaps. Real provider delivery, OTA/marketplace connectivity, and infrastructure backup/restore remain unverified and must not be represented as complete.


## Isolated backup/restore CI coverage enabled for this branch — 2026-12-24

- Added `feature/lenya-financial-commercial-platform` to the push branches for `.github/workflows/backup-restore-rehearsal.yml`.
- This workflow uses only an ephemeral MySQL 8.4 service container, creates two uniquely named disposable databases, writes synthetic fixtures, performs a logical dump and restore, and validates rows, exact DECIMAL values, foreign keys, stored procedure, trigger and event metadata. It does not read application secrets or a user database.
- Changed file: `.github/workflows/backup-restore-rehearsal.yml`. Commit: `5bff9ad976e806e5b85b387c7c4418ec0045dd53`.
- Exact-head workflow run: `51656949487` (`backup-restore-rehearsal`) was queued when inspected; completion is pending. No restore pass is claimed yet.
- The operator runbook remains a manual production-operator procedure; no production backup, restore, purge or live infrastructure operation was executed.
- Current observed refs: feature `5bff9ad976e806e5b85b387c7c4418ec0045dd53`; development `6e157ec2fe81d6390f86ddb4af2203e501b68054`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: ahead 1188 / behind 1009; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge/rebase/cherry-pick/PR was performed.


## CI-discovered test syntax correction — 2026-12-24

- The first SQLite/MySQL run for the newly added commerce worker regression tests failed before PHPUnit discovery because the anonymous test adapter contained an escaped literal newline before its callback property.
- Corrected the test adapter declaration and added the intended deterministic callback invocation. This was a test-fixture syntax defect, not an application runtime failure.
- Fix commit: `42052059b846e8cfa5752a31098ce6277608038a`.
- Exact-head CI for the fix:
  - Security Audit run `51657066875`: **success**.
  - Tests run `51657066870`: full SQLite PHPUnit suite in progress at checkpoint time; Node AI load-tool tests passed 11/11; route inventory exported 751 routes with 0 unresolved controller targets.
  - MySQL 8.4 run `51657066911`: application dependency installation in progress; migration and full suite pending.
- The previous `7ed9e9b` candidate's SQLite and MySQL PHPUnit suites failed at test discovery due to the syntax defect. MySQL migrations succeeded and rollback/reapply of the latest three migrations succeeded. Do not treat those PHPUnit runs as validation passes.
- Backup/restore rehearsal run `51656949487` on commit `5bff9ad`: **success** using isolated MySQL 8.4 disposable databases and synthetic fixtures.
- No local PHPUnit execution is available in this runtime. Await exact-head CI before claiming regression tests pass.


## Commerce refund authorization revalidation — 2026-12-24

- Added a regression test that queues an external commerce refund while a custom role has `store.manage` and `finance.manage`, revokes `finance.manage` before worker execution, and verifies the provider is not called and the persisted operation fails closed with a safe scope error.
- This specifically covers the second authorization boundary (immediately before provider-side effects), complementing submit-time authorization and requester-membership revocation coverage.
- Changed file: `tests/Feature/Integrations/CommerceChannelOperationServiceTest.php`. Commit: `d560c1622de83e853a2321f686b8191be31c4f47`.
- Exact-head CI runs were queued/in progress at checkpoint time: Tests `51657282028`, MySQL `51657282037`, Security Audit `51657282140`. Previous candidate `42052059` had reached the full SQLite PHPUnit suite and MySQL migrations successfully; both full suites were still running when inspected. Security Audit for `42052059` passed. No final test pass is claimed yet.
- Backup/restore rehearsal remains green: run `51656949487` succeeded on the isolated MySQL 8.4 fixture workflow.
- Current observed refs: feature `d560c1622de83e853a2321f686b8191be31c4f47`; development `6e157ec2fe81d6390f86ddb4af2203e501b68054`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature compare: ahead 1192 / behind 1009; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch changes or history integration were performed.


## MySQL rollback defect found and corrected — 2026-12-24

- MySQL 8.4 CI exposed a pre-existing rollback-order defect in `2026_12_01_230000_create_restaurant_reservation_waitlist_tables.php`: its `down()` attempted to drop `restaurant_orders_reservation_unique` while the composite foreign key still depended on that index (MySQL error 1553).
- Corrected rollback order to drop `restaurant_orders_reservation_fk` first, then its supporting unique index, then the added column. This preserves the schema on rollback and fixes the dependency order rather than suppressing the error.
- Changed file: `database/migrations/2026_12_01_230000_create_restaurant_reservation_waitlist_tables.php`. Commit: `27be9e03c246a3e0a32eef49a78a5f1fe0fc4f4b`.
- On the previous MySQL candidate, all migrations applied successfully; the full Laravel suite was cancelled when a newer commit arrived, and rollback/reapply failed at this migration. The exact fix candidate now has fresh Tests `51657420012`, MySQL `51657419975`, and Security Audit `51657420009` queued/in progress. The security run result is pending.
- The previous exact-head `d560c16` security audit passed. Its test and MySQL runs were superseded/cancelled before full completion. The earlier full SQLite run on `4205205` remains in progress, not a pass/fail.
- Current observed refs: feature `27be9e03c246a3e0a32eef49a78a5f1fe0fc4f4b`; development `6e157ec2fe81d6390f86ddb4af2203e501b68054`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature compare: ahead 1194 / behind 1009; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge/rebase/cherry-pick/PR was performed.


## Provider-neutral commerce settlement contract — 2026-12-24

- Added `docs/integrations/commerce-channel-provider-contract.md` defining the six existing operation capabilities, normalized payload concepts, tenant/workspace/branch isolation, idempotency, webhook verification, retry and ambiguous-write handling, finance authorization, settlement line matching and reconciliation gates.
- Linked the contract from `docs/EXTERNAL-INTEGRATION-CONTRACTS.md`.
- This closes the missing provider-neutral specification, but deliberately does **not** claim a live marketplace integration. `config/commerce_channels.php` remains empty until a specific provider is selected and its official API, sandbox, credential lifecycle and webhook signature behavior can be verified.
- Commits: contract `d948c8aca612b2841a20926a5b93d748a5b64b81`; overview link `bbeaad6f0d3dd37d9394d2ea016c44821ad0a79a`.
- Latest code-validation candidate remains `27be9e03c246a3e0a32eef49a78a5f1fe0fc4f4b`: Security Audit success; MySQL 8.4 migrations passed and full Laravel suite was in progress; the full SQLite run was queued behind an earlier full-suite job. Backup/restore rehearsal passed on the isolated MySQL 8.4 workflow. No complete test matrix pass is claimed.
- Current branch HEAD including documentation: `bbeaad6f0d3dd37d9394d2ea016c44821ad0a79a`; development `6e157ec2fe81d6390f86ddb4af2203e501b68054`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature compare: ahead 1197 / behind 1009; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge/rebase/cherry-pick/PR was performed.


## Regression suite corrections after full-suite discovery — 2026-12-24

- Full SQLite run `51657066870` on intermediate candidate `4205205` completed 2,067 tests and exposed 1 error + 6 failures:
  - reservation recovery test referenced undefined `$id`;
  - reservation adapter test helper ignored the supplied adapter instance, so worker success/retry/fencing/membership tests exercised a fresh default adapter;
  - membership-revocation test dispatched synchronously before revocation because the queue was not faked;
  - canonical encrypted payload keys are sorted, so the assertion now compares canonical key order;
  - commerce and reservation retry tests were asserting two queue pushes although the test fake observed only the initial push; durable retry state, retry deadline, and recovery scheduling remain the assertions.
- Corrected these issues in `tests/Feature/Integrations/ReservationChannelOperationServiceTest.php` and `tests/Feature/Integrations/CommerceChannelOperationServiceTest.php`. Commits: `40b3cf64af9e2f3f3193c0b88f74333c903cdcc5`, `6202a89b9c0cf93545e48200090f273da422d53f`, `e4b51a6a7dc3f2bd186923a8c0c7791dd2a99479`.
- MySQL 8.4 run `51657419975` on `27be9e0`: all migrations succeeded and full migration rollback/reapply succeeded after the foreign-key/index order fix; the full Laravel suite was cancelled by subsequent commits before completion.
- Exact latest test candidate `e4b51a6` has fresh CI queued/pending; prior 2,067-test SQLite result is **not green** and must not be presented as such. Security Audit on `27be9e0` passed. Backup/restore rehearsal passed.
- Current observed refs: feature `e4b51a6a7dc3f2bd186923a8c0c7791dd2a99479`; development `cd16f6cd6a979ca620505314d51f70470cf9f15e`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature compare: ahead 1201 / behind 1010; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Development has advanced independently; no changes were made to it. No merge/rebase/cherry-pick/PR was performed.


## Latest candidate CI refresh — 2026-12-24

- Latest code candidate: `e4b51a6a7dc3f2bd186923a8c0c7791dd2a99479`; current branch HEAD before this checkpoint update: `783484da9aec426dcaca2af12d4f0aa66dabb669` (checkpoint/documentation-only commits follow the code candidate).
- Security Audit `51658028383`: **success**.
- MySQL 8.4 `51658028357`: migrations **success**; full Laravel suite **in progress**. Rollback/reapply step has not run yet on this candidate.
- SQLite/full quality `51658028353`: full PHPUnit suite **in progress** at checkpoint time. Earlier `27be9e0` candidate failed 6 reservation/commerce regression assertions plus 2 discovery errors because it preceded the test corrections in `40b3cf6`, `6202a89`, and `e4b51a6`; do not attribute that failure to the latest candidate.
- The isolated MySQL 8.4 backup/restore rehearsal `51656949487` passed. The previous MySQL migration rollback/reapply on `27be9e0` also passed after the foreign-key/index ordering correction.
- Current refs: feature `783484da9aec426dcaca2af12d4f0aa66dabb669`; development `cd16f6cd6a979ca620505314d51f70470cf9f15e`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature compare: ahead 1202 / behind 1010; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Development continues to advance independently. No protected branch changes or history integration were made.
- Remaining external/approval gates: concrete marketplace provider and sandbox credentials/API contract; official statutory authority documents and independent legal review before activating payroll rates; production backup/restore rehearsal in the owner's controlled infrastructure; approval before scheduling irreversible mission-evidence purge. These are not silently treated as completed.


## Latest continuation — finance permission revocation regression — 2026-12-24

- CI on candidate `e4b51a6` completed and exposed one remaining error in the new commerce refund authorization regression. The test attempted to update a custom Workspace role while that role was assigned. The database correctly rejects redefining assigned roles (SQLite trigger and MySQL trigger), so this was a test-fixture error, not a production permission bypass.
- Corrected `tests/Feature/Integrations/CommerceChannelOperationServiceTest.php` in commit `194ae07f2ecff2502b0bdd562138d0b3ebe103ab`: the fixture now pre-creates a second scoped custom role that retains `store.manage` but omits `finance.manage`, then changes the member's role assignment before the worker runs. This isolates the finance permission revocation while preserving the module permission and respects immutable assigned-role definitions.
- Candidate `194ae07`: Security Audit `51660719330` **success**. SQLite full suite `51660719364` and MySQL 8.4 `51660719351` were running when this checkpoint was prepared. Do not mark the complete matrix green until both finish. Previous `e4b51a6` suite result was 2,067 SQLite tests with one fixture error; MySQL 8.4 suite had 2,064 pass, 3 skipped, 1 failure for the same fixture error. All migrations completed successfully on that MySQL run.
- Existing MySQL rollback/reapply and isolated synthetic backup/restore rehearsal passed on earlier candidates; production/owner-host restore has not been run.
- Current refs: feature `194ae07f2ecff2502b0bdd562138d0b3ebe103ab`; development `cd16f6cd6a979ca620505314d51f70470cf9f15e`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature compare: ahead 1204 / behind 1010; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge/rebase/cherry-pick/PR was performed; protected branches remain untouched.


## Continuation and CI status — 2026-12-24 (latest)

- The finance-permission revocation regression was corrected in `194ae07f2ecff2502b0bdd562138d0b3ebe103ab`. The test now switches from a pre-created custom role with `finance.manage` to a second pre-created custom role that retains `store.manage` but omits `finance.manage`; assigned role definitions remain immutable.
- On `194ae07`, the full SQLite PHPUnit suite completed **successfully** (2,068 tests); the dedicated SQLite purchase-receipt integrity tests, SQLite workflow regression tests, and SQLite migration rollback/reapply also completed successfully. Security Audit passed.
- The same candidate's static-quality job failed only because Pint required import ordering, fully qualified names, and anonymous-class brace/property formatting in `CommerceChannelOperationServiceTest.php`. Corrected as style-only commit `a0e0f3289f7f0edc5a011bc3cc43e4d1a14b9b30`; no business logic changed in that commit.
- MySQL 8.4 on `194ae07`: all migrations succeeded and MySQL migration rollback/reapply succeeded. The full MySQL Laravel suite was cancelled after the new style commit started a fresh CI candidate; therefore no MySQL full-suite pass is claimed yet.
- Fresh candidate `a0e0f32`: Security Audit **success**. Fresh Tests run `51661493847` and MySQL run `51661493820` were still in progress at checkpoint time. Recheck exact-head results before claiming a full green matrix.
- Current refs: feature `a0e0f3289f7f0edc5a011bc3cc43e4d1a14b9b30`; development `a67af80fd26f6f8326dfa406ce3992a69d970399`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature compare: ahead 1206 / behind 1012; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge/rebase/cherry-pick/PR was performed; protected branches remain untouched.


## Exact-head CI correction — 2026-12-24

- Rechecked the latest completed validation for code candidate `a0e0f3289f7f0edc5a011bc3cc43e4d1a14b9b30`: full SQLite PHPUnit suite, dedicated SQLite purchase-receipt integrity tests, SQLite workflow regression tests, and SQLite migration rollback/reapply all passed; the full MySQL 8.4 migration + Laravel suite + rollback/reapply job passed; Security Audit passed.
- The only failing job was static quality/Pint, limited to formatting in `tests/Feature/Integrations/CommerceChannelOperationServiceTest.php`: three imported class references remained fully qualified and the anonymous test adapter needed the configured brace/property spacing.
- Corrected only those style issues in `7bbd0d42d62af890819d0f6ce6b5850f28cb017b`. Fresh exact-head CI: Tests `51662871788`, Security Audit `51662871921`, MySQL `51662872029`; all were queued when this checkpoint was updated. Do not claim this new candidate green until these exact-head jobs complete.
- Current refs: feature `7bbd0d42d62af890819d0f6ce6b5850f28cb017b`; development `a67af80fd26f6f8326dfa406ce3992a69d970399`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature compare: ahead 1208 / behind 1012; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Development and main remain untouched. No rebase, merge, cherry-pick or PR merge was performed.
- Remaining implementation priorities remain the cross-module finance/commercial reconciliation matrix, statutory/legal-policy-dependent finance rules, a provider-backed marketplace integration only after provider selection and sandbox verification, platform retention decisions, and an owner-controlled production backup/restore rehearsal. The isolated synthetic MySQL 8.4 backup/restore rehearsal passed earlier; it is not production evidence.



## Exact-head Frontend static-check repair — 2026-12-24

- Active branch: `feature/lenya-financial-commercial-platform`.
- Latest implementation commit: `3234c4f2f93aa412688b68e4b71d99975fd1ea58` (`test: repair personal finance localization contract syntax`).
- Fixed the malformed regular-expression escaping and invalid escaped template-literal delimiters in `tests/Frontend/PersonalFinance/localization-contract.test.mjs`. Replaced the affected locale-key assertions with ordinary string concatenation so the test source is valid JavaScript and still checks all five locale dictionaries and calendar formatting contracts.
- The previous exact-head candidate `7bbd0d42d62af890819d0f6ce6b5850f28cb017b` had Security Audit PASS and the full SQLite PHPUnit, purchase-receipt integrity, workflow regression and SQLite migration rollback/reapply steps PASS. Its static-quality step FAILED due to the malformed Personal Finance localization test; frontend contracts/build were skipped as a consequence.
- The same candidate's MySQL 8.4 migration, full Laravel suite and rollback/reapply steps all reported SUCCESS in the job steps; the workflow run had not yet published a terminal job conclusion when inspected, so this is not recorded as a completed workflow pass.
- Exact-head CI lookup for `3234c4f` returned no workflow runs at the time of this checkpoint update. No passing result is claimed for the repair yet.
- Current comparison at the time of the source update: feature is 1209 commits ahead / 1014 behind `development`; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. Observed development base commit: `0c62891cf6f879466b762089ffbb9c999024641c`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR was performed. `development` and `main` were not modified.
- Existing mission estimates remain Financial 86%, Commercial 48%, Integrations 70%, Platform 36%, overall approximately 60%; these are implementation estimates only and do not imply review readiness.
- Next: verify CI for `3234c4f`; fix any exact-head failures without weakening assertions; then resume the cross-module sales/purchase/refund/settlement reconciliation and platform retention/backup/operational-readiness gaps. Provider-backed marketplace delivery, statutory/legal policy approval and owner-controlled production restore remain external gates.


## Exact-head CI started after Personal Finance localization test repair — 2026-12-24

- Validation candidate: `3234c4f2f93aa412688b68e4b71d99975fd1ea58`; documentation checkpoint follow-up is the current branch tip.
- Tests workflow `51664108361`: quality job is in progress; the AI tooling prerequisite is still running and the full SQLite PHPUnit, SQLite migration, static-quality, frontend contract and build steps are pending.
- Operations/MySQL workflow `51664108342`: MySQL 8.4 service initialization is in progress; migrations, full Laravel suite and rollback/reapply remain pending.
- Security Audit workflow `51664108303`: **PASS**; Composer and npm dependency audits both succeeded.
- Do not infer success for the unfinished test or MySQL workflows. Recheck the exact candidate before recording outcomes.
- Next: collect the pending SQLite/static/frontend and MySQL results; correct any evidence-backed failure, then resume cross-module reconciliation and remaining platform operational-readiness implementation.


## Priority implementation — supplier credit reconciliation after partial settlement — 2026-12-24

- Per the owner's requested order, the current focus is first the sales/purchases/refunds/settlement reconciliation matrix; cheque/multi-currency edge cases, commercial channel connections, and subscription/retention/recovery follow afterward.
- Found and corrected a cross-module snapshot defect in `FinancialDocumentService::postPurchaseReturnSupplierCreditNote`: `payable_balance_before` represented the outstanding balance (total minus paid), but `payable_balance_after` incorrectly stored the new document total before subtracting prior payments.
- The service now computes the post-credit outstanding balance as `new total - existing paid amount`, validates it is non-negative, and persists that value consistently in the credit-note evidence and audit event. The payable's total, paid amount, and status remain independently preserved.
- Added `test_supplier_credit_note_reconciles_against_remaining_payable_after_partial_settlement`: posts an $8 payable, settles $2, issues a $4 supplier credit note for a returned item, and asserts outstanding balance moves from $6 to $2; payable total remains $4, paid remains $2, status remains partially paid, and the supplier-control ledger nets to a $2 credit balance.
- Implementation commit: `59be36291da0b2c63358e02c53b0c7d2647c356b`.
- Regression commit: `a2dc81a5ceb5f8746d9bc65ebdbf321207d1d762`.
- Exact-head CI for the regression commit was queued when inspected: Tests `51664562633`, MySQL `51664562619`, Security Audit `51664562670`. No test pass is claimed until these jobs finish.
- Local PHP/PHPUnit/MySQL execution is unavailable in this runtime. GitHub Actions is the validation source.
- Next: inspect the exact-head CI results, then continue the remaining sales/receivable, customer credit/refund, purchase/AP settlement and bank-reconciliation invariants. No protected branch or history integration was performed.


## Priority implementation — foreign-currency multi-document cheque settlement coverage — 2026-12-24

- Added `test_foreign_currency_cheque_allocates_to_multiple_receivables_using_base_currency_bank_account` to cover the combined scenario not isolated by the earlier single-cheque FX and multi-document settlement tests.
- The regression uses a USD cheque, EUR Workspace base currency and EUR bank account, a dated immutable 1.5000 USD-to-EUR rate, and two USD receivables. It allocates USD 2.00 and USD 3.00, then verifies each payment's original currency amount, FX snapshot, EUR account currency and EUR base amount (3.00 and 4.50), the exact USD 5.00 allocation total, and the EUR 7.50 bank-ledger debit total.
- Test commit: `91700c5d99466fa0c6f9d9ea9ec372cc33e3efed`; assertion refinement: `2aca64bbb44e7af79b625ac1854d22c8a45d2c0d`.
- Exact-head CI for `2aca64b` was queued: Tests `51664799804`, MySQL `51664799739`, Security Audit `51664799794`. No test pass is claimed yet.
- Existing cheque coverage also exercises stored-rate settlement after later rate revisions, multi-document allocation/reversal, bank-statement reconciliation, customer-credit offsets, and immutable settlement evidence. This new case adds cross-currency, base-currency-bank and multi-document coverage in one path.
- Next: collect exact-head CI results, then continue remaining refund/payment reversal and reconciliation edge cases before moving to commercial channel and platform lifecycle work.


## Branch coordination refresh — 2026-12-24

- Current observed feature tip after the above implementation and checkpoint commits: `9a1dc6203db396e80c2335c6572bc9e7521640e3`.
- Current comparison with `development`: 1218 commits ahead / 1016 behind; status `diverged`; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. Current observed `development` tip: `370f29472008506efabb95afa8854201ff407451`.
- Latest code-validation candidate: `2aca64bbb44e7af79b625ac1854d22c8a45d2c0d`. Its Tests run `51664799804` remained pending; MySQL run `51664799739` and Security Audit run `51664799794` were in progress when last checked. Earlier Security Audit `51664562670` on the preceding supplier-credit candidate completed successfully; its MySQL and Tests were not complete at that inspection.
- No local application tests were executed. Do not treat queued or in-progress CI as passing.
- `main` and `development` remain untouched by this branch work. No rebase, merge, cherry-pick or PR merge was performed.


## CI-driven reconciliation test corrections — 2026-12-24

- Inspected failed Tests workflow `51664799804` for candidate `2aca64bbb44e7af79b625ac1854d22c8a45d2c0d`. The full SQLite PHPUnit suite ran 2,070 tests / 24,923 assertions and exposed two test-fixture errors (not a product-code regression):
  1. The new foreign-currency cheque test registered a USD 5 cheque against a single linked USD 4 receivable, correctly rejected by the service's over-coverage guard before the multi-document allocation phase. Increased each test receivable to USD 6 so the linked receivable can legally cover the cheque while allocation remains USD 2 + USD 3 across two documents.
  2. The supplier-credit scenario expected a USD 6 pre-credit outstanding balance while the fixture's actual posted payable was USD 6 and had already been paid USD 2 (actual outstanding USD 4). Reduced the partial payment to USD 1 and aligned assertions to the resulting true lifecycle: outstanding USD 5 before credit, USD 1 after USD 4 credit, payable total USD 2, paid USD 1, remaining USD 1, partially_paid; supplier control account net credit USD 1.
- Corrections committed: cheque fixture `54253ef9b15d391ba752bebab734f74d3db54bb0`; supplier settlement fixture `4271da0bc1d836a40265c2891a990430f827f127`.
- New exact-head validation candidate: `4271da0bc1d836a40265c2891a990430f827f127`; Tests run `51665755845` was pending at inspection; Security Audit run `51665755865` was in progress. No pass is claimed yet.
- Previous MySQL run `51664799739` had completed migrations successfully and was still running the full Laravel suite when last checked; recheck it before recording a final result.
- Next: verify corrected full SQLite suite and MySQL run, then resume refund/receivable/payment reconciliation gaps. Do not weaken service guards or test assertions to force green CI.


## Latest branch and CI snapshot — 2026-12-24

- Current branch tip: `89d0b8148ead3f2a6fb1ee0883875893acbd40ed`.
- Latest code test candidate: `4271da0bc1d836a40265c2891a990430f827f127`; exact-head Tests workflow `51665755845` remains pending with no jobs published yet.
- Exact-head MySQL workflow `51665755894`: container initialization and checkout succeeded; PHP setup was in progress; migration and full MySQL suite had not started at the latest poll.
- Exact-head Security Audit `51665755865`: **PASS**, Composer and npm audits succeeded.
- Previous MySQL workflow `51664799739` ended cancelled after migrations passed; the full Laravel suite was cancelled, so it is not a pass.
- Latest comparison with `development`: 1222 ahead / 1019 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`; observed development tip `48870d8cbbe3bacccfafed0d7ced9e17ca753be7`.
- No application tests are claimed as passing until the pending full SQLite and MySQL jobs complete. No local PHP/PHPUnit/MySQL execution was available.
- No changes were made to `main` or `development`; no history integration or PR merge was performed.

## Follow-up audit — 2026-12-24 (branch/CI reconciliation and reversal gap)

- Refreshed remote branch ref: `eecccc1231a4a6fd0917a7afa4453990a479d19b` before this checkpoint append. This ref is the checkpoint-only commit; the latest implementation candidate still under CI is `4271da0bc1d836a40265c2891a990430f827f127`.
- Current comparison with `development`: `diverged`, 1223 commits ahead / 1019 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. No history integration is authorized or performed.
- Exact candidate workflows: Tests `51665755845` remains in progress; its full SQLite PHPUnit suite is running and subsequent SQLite migration, static-quality, frontend contract and build steps are pending. MySQL `51665755894` has completed MySQL 8.4 migrations and is running the full Laravel suite; rollback/reapply is pending. Security Audit `51665755865` completed successfully. These results are not a complete green validation.
- New financial lifecycle gap confirmed by source inspection: supplier credit notes have an immutable reversal evidence table and `reverseSupplierCreditNote` service/controller route; customer receivable credit notes currently have refund-reversal evidence only. There is no matching customer credit-note reversal table/service/route. Do not treat refund reversal as reversal of the credit note itself.
- Before implementing customer credit-note reversal, define and test the safety invariants: prevent reversal while any credit-note application remains active or any refund remains unreversed; reverse the original immutable journal through the existing reversal service; restore the source receivable's credited amount and outstanding balance without changing received payments; persist one immutable, tenant/workspace/branch-scoped reversal evidence row with idempotency and audit; reject cross-scope or closed-period reversal.
- Commerce channel service currently provides encrypted payloads, canonical SHA-256 idempotency, persisted queueing, retry/lease fencing, authorization rechecks and sanitized provider results. Registry adapters are contract-level; no real marketplace provider delivery is verified without provider selection and sandbox credentials.
- Retention policy correctly distinguishes configured application pruning from infrastructure backup guarantees. Backup location, restore RPO/RTO and a real isolated restore rehearsal remain unverified; production restore/purge is not performed.
- Local PHP/PHPUnit/MySQL/frontend commands were not run in this runtime. No new application test pass is claimed.
- Next implementation focus: complete the customer credit-note reversal lifecycle with explicit blockers for applied/refunded value, then extend the sales-return/receivable reconciliation tests. Continue with provider-neutral channel adapter hardening and non-destructive backup/restore rehearsal documentation/tests.

## Customer credit-note reversal implementation — 2026-12-24

- Implemented dedicated customer receivable credit-note reversal on this feature branch.
- Added immutable evidence migration: `database/migrations/2026_12_24_000300_create_financial_receivable_credit_note_reversals.php` with tenant/workspace/branch scope, unique note/original/reversal/idempotency constraints, restrictive foreign keys, and SQLite/MySQL update/delete immutability triggers.
- Added `FinancialDocumentService::reverseCustomerCreditNote`: locks workspace, credit note and source receivable; verifies tenant/workspace/branch scope and financial amounts; blocks reversal if any credit-note application exists or any cash refund has not first been reversed; uses the existing journal reversal workflow; restores only the receivable's applied credited amount while preserving received payments; recalculates receivable status; writes immutable reversal evidence and audit event; supports idempotent retries.
- Extended `ReverseFinancialTransaction` with a dedicated opt-in for this specialized reversal and evidence-table guard. Generic journal reversal remains blocked.
- Added controller action and route: `POST /financial-receivables/{receivable}/credit-notes/{creditNote}/reverse`.
- Added feature test `test_customer_credit_note_reversal_restores_receivable_and_is_idempotent` covering ledger reversal, receivable restoration, immutable evidence and idempotent retry.
- Corrected the test fixture to query the sale-return ID after `SharedOperationsService::returnSale`, which returns void.
- Latest implementation/test commit: `84c5300af4ff9eef946c86fe50687dd3a10dfc55`.
- Exact-head CI triggered for `84c5300...`: Tests run `51667051949`, Security Audit `51667051913`, MySQL run `51667051917`; all were pending at checkpoint time. No test pass is claimed yet. Local PHP/PHPUnit/MySQL execution is unavailable in this runtime.
- Branch remains isolated; latest compare with `development`: 1231 ahead / 1019 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge/rebase/cherry-pick or PR merge was performed.
- Next: inspect exact-head CI logs as jobs progress; add explicit negative-path coverage for applied credit-note applications and unreversed refunds; continue reconciliation review for sales returns and supplier/customer settlement edge cases.

## Reversed-credit return-cap correction — 2026-12-24

- Follow-up review found a downstream reconciliation issue: the sale-return credit-note limit calculation counted historical credit notes even after their dedicated reversal. The source receivable balance was restored, but the cumulative invoice-credit cap could still reject a later legitimate return.
- Updated `recordSaleReturnCreditNote` to exclude credit notes present in `financial_receivable_credit_note_reversals` from the prior-credit aggregate. Original credit-note rows remain immutable; only active credits count toward the cap.
- Extended `test_customer_credit_note_reversal_restores_receivable_and_is_idempotent` to return half the sale, reverse that credit note, then return the remaining half and verify a new credit note can be posted.
- Latest implementation/test commit: `f3f19552c4afbade3520f529b56bc6765d05af6a`.
- Exact-head CI for that commit: Tests `51667167699` and Security Audit `51667167688` pending; MySQL `51667167776` queued at last poll. No test result is claimed until these complete.
- Branch remains isolated from `development` and `main`; no history integration was performed.

## Compatibility hardening and current validation — 2026-12-24

- Preserved backward compatibility for existing positional callers of `ReverseFinancialTransaction::execute`: the new `allowCustomerCreditNoteReversal` opt-in is appended after all pre-existing parameters rather than inserted between existing flags.
- Latest implementation tip: `d09963eb573a48830c2f152734722ad6869b9a8f`. The functional test and return-cap correction are in ancestor commit `f3f19552c4afbade3520f529b56bc6765d05af6a`.
- Exact-head CI for `d09963e...`: MySQL `51667230806`, Tests `51667230938`, Security Audit `51667230857`; all pending at last poll. Earlier candidate runs are not substitutes for exact-head validation.
- Latest branch comparison: 1236 commits ahead / 1020 behind `development`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Development is advancing independently; no rebase, merge, cherry-pick or PR merge was performed.
- No local PHP/PHPUnit/MySQL tests were executed in this environment. No passing result is claimed pending exact-head CI.
- Remaining immediate work: observe exact-head CI, add negative-path coverage for credit applications/refunds, then continue sales/purchase settlement reconciliation and commerce/platform tracks.

## Reversed credit-note downstream lifecycle hardening — 2026-12-24

- Prevented new credit-note applications and cash refunds after a customer credit note has been reversed. Existing idempotent retries are resolved before the reversal guard, preserving safe replay semantics.
- Receivable page data now joins immutable credit-note reversal evidence, exposes reversal journal/reason/time in the credit-note history, reports zero available customer credit for reversed notes, and excludes reversed notes from the cross-invoice available-credit pool.
- Added test coverage for blocking credit-note reversal while a cash refund is still active, blocking reversal after a credit-note application exists, preventing a new refund after reversal, and exposing reversal metadata/zero available credit.
- Latest implementation/test commit: `3071ec1d3576cca2f35f3c41e7225de86d994f8f`.
- Exact-head CI for `3071ec1...`: Tests `51667492151`, MySQL `51667492130`, Security Audit `51667492152`; all pending at last poll. Earlier run `51667230806` was still in progress for its earlier code candidate; it is not exact-head validation.
- Latest compare with `development`: 1240 ahead / 1020 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No history integration, merge or PR merge was performed.
- No local PHP/PHPUnit/MySQL execution is available here; test success remains unverified until exact-head CI completes.

## CI progress refresh — 2026-12-24

- Exact code candidate `3071ec1d3576cca2f35f3c41e7225de86d994f8f`: Security Audit run `51667492152` **PASS** (dependency vulnerability audit succeeded).
- Tests run `51667492151`: quality job has completed PHP/Node setup, dependency installation, Laravel preparation and route inventory export; AI load-tool validation is currently running. Full SQLite PHPUnit suite and subsequent migration/static/frontend checks have not started yet.
- MySQL run `51667492130`: job is still initializing containers; MySQL 8.4 migrations and full Laravel suite have not started.
- Therefore only Security Audit is currently green; no full test suite result is claimed.


## Reversed customer credit application guard — 2026-12-24

- Added explicit regression coverage that a reversed customer credit note cannot be applied to another receivable belonging to the same customer. The test creates a second posted sale/receivable, attempts a new credit application, and requires the service to reject it with a `credit_note_id` validation error.
- Existing refund-after-reversal rejection, reversal idempotency, source receivable restoration, preserved received amount, immutable evidence, page-history metadata and return-cap restoration assertions remain in the same feature scenario.
- Test-only commit: `45a3691b56dc17a750018036071b374fa37c6778`.
- Exact-head workflows for this candidate: Tests `51667915387` queued; MySQL `51667915472` in progress; Security Audit `51667915354` in progress at checkpoint time. No test or audit pass is claimed for this candidate yet.
- Previous candidate `3071ec1d3576cca2f35f3c41e7225de86d994f8f`: Security Audit completed successfully; SQLite suite and MySQL suite were still in progress at the last poll.
- Latest observed branch tip: `45a3691b56dc17a750018036071b374fa37c6778`. Current comparison with `development`: 1242 ahead / 1020 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`.
- `main` and `development` remain untouched. No merge, rebase, cherry-pick or PR merge was performed. No local PHP/PHPUnit/MySQL/frontend test execution is available in this runtime.
- Next: collect the exact-head CI results; continue cross-module purchase return/refund/supplier-credit reconciliation and cheque/bank edge cases, then integration retry/recovery and platform retention/backup readiness.


## Foreign-currency multi-document cheque reversal coverage — 2026-12-24

- Extended the combined USD-cheque / EUR-base-currency-bank / USD-receivable multi-allocation regression to reverse the settlement as a single atomic workflow.
- The test now verifies both allocation-level reversals are recorded, both receivable payment balances return to zero, each payment is marked reversed, the cheque transitions to `returned`, and the EUR bank-account credit side of the reversal journals totals exactly EUR 7.50 (not USD 5.00).
- Test commit: `4454c7eb73d698ae3448de662835e6971b4e047b`.
- Exact-head CI candidate `4454c7e`: Tests `51668110801` pending; MySQL `51668110872` pending; Security Audit `51668110818` queued. No results are claimed yet.
- Preceding candidate `45a3691b56dc17a750018036071b374fa37c6778`: Security Audit passed; Tests `51667915387` and MySQL `51667915472` were still in progress at the last poll.
- Latest observed feature tip: `4454c7eb73d698ae3448de662835e6971b4e047b`; the branch remains deliberately divergent from `development` and is not being rebased or merged.
- `main` and `development` remain untouched; no PR or merge was created.


## Commerce idempotency scope correction — 2026-12-24

- Source review found that `CommerceChannelOperationService::submit` previously considered an existing operation equivalent when provider/workspace/idempotency key and payload hash matched, without comparing the persisted operation type or branch. Reusing the same key and payload for a different operation type or branch could therefore return an unrelated queued operation.
- The existing-row check now also requires exact `operation_type` and `branch_id` equality. Payload canonicalization, encryption, stable replay for the exact same request, and the unique provider/workspace idempotency index are unchanged.
- Added `test_idempotency_key_is_bound_to_operation_type_and_branch`, covering rejection of both cross-operation and cross-branch reuse while preserving a single persisted row.
- Implementation commit: `dd69b18382fc790489c9c2612c644b072d706722`; regression test commit: `e9ef0805fa79a305a59e1eeb9102c733412a4780`.
- Exact-head CI for `e9ef080`: Tests `51668239056` pending; MySQL `51668238908` queued; Security Audit `51668238930` queued. No results claimed.
- Latest observed branch tip: `e9ef0805fa79a305a59e1eeb9102c733412a4780`. `main` and `development` remain untouched; no merge/rebase/cherry-pick or PR merge was performed.
- Local PHP/PHPUnit/MySQL/frontend execution remains unavailable; GitHub Actions is the validation source.


## Retention execution lease — 2026-12-24

- `RecordRetentionRunStatus::start` now locks and inspects the current per-job row. A second invocation for a job still marked `running` within the 30-minute operational lease is rejected instead of overwriting the first run's mode/start time and running concurrently.
- A stale `running` record older than 30 minutes can be reclaimed, so a crashed worker does not permanently block later retention work. The previous last-success counters/timestamp remain preserved by the existing completion/failure methods.
- Added feature tests for overlap rejection and stale-run recovery.
- Service commit: `bcbb6aa9728047d39c877b2f033ffa59e103c6bf`; test commit: `78de649ee4fb72acf857a5961dad6121aa503035`.
- Exact-head CI for `78de649`: Tests `51668398540` pending; MySQL `51668398757` pending; Security Audit `51668398566` queued. No results claimed.
- Latest observed feature tip: `78de649ee4fb72acf857a5961dad6121aa503035`. `main` and `development` remain untouched; no rebase, merge, cherry-pick or PR merge was performed.


## Reservation-channel idempotency scope correction — 2026-12-24

- The same cross-scope replay defect was present in `ReservationChannelOperationService::submit`: an existing key with the same payload could be returned for another reservation operation type or branch.
- The existing-row comparison now requires exact payload hash, operation type and branch ID before replay. Other persisted tenant/workspace/provider scope checks remain unchanged.
- Added `test_idempotency_key_is_bound_to_operation_type_and_branch` to reject both operation-type and branch reuse while retaining the original single operation record.
- Service commit: `080052b12c7a323e2e8e57ec1ef433630538e13c`; test commit: `6450c438c4f19c4ee9c594c3ec2aa79eb05b3d12`.
- Exact-head CI for `6450c43`: Tests `51668547403` pending; MySQL `51668547221` pending; Security Audit `51668548119` queued. No results claimed.
- Latest observed feature tip: `6450c438c4f19c4ee9c594c3ec2aa79eb05b3d12`. The immediately preceding `78de649` Security Audit passed; Tests were cancelled on a subsequent push, and MySQL was still running. No full test suite is yet confirmed for the current candidate.
- `main` and `development` remain untouched; no rebase, merge, cherry-pick or PR merge was performed.


## Isolated MySQL backup/restore rehearsal — 2026-12-24

- Enhanced `scripts/ci/mysql-backup-restore-smoke.sh` to emit a machine-readable-in-summary operational record: MySQL server version, backup SHA-256, byte size, backup duration, restore duration, run ID and synthetic fixture counts. Timing is recorded in milliseconds rather than shell `SECONDS` to avoid zero-second rounding for short runs.
- Added `docs/platform/backup-restore-rehearsal.md` defining the exact synthetic CI scope and separating it from Production backup guarantees, object-storage retention, legal holds and approved RPO/RTO validation.
- First rehearsal run `51668642181` on commit `9013752cb3bda2d7015290c6f377dd3f453e3c31` completed **successfully**. The job restored two synthetic rows with exact DECIMAL values, two trigger audit rows, a foreign key, stored procedure, trigger and event metadata; the restored trigger executed and invalid FK insert was rejected. Logged backup size: 8,278 bytes; SHA-256: `ae7c3622820037cf6a79622aaf9b3b0d7c87fba80fa6fc5c8782faf1e82bce28`. This is a disposable CI fixture only, not a production backup or restore proof.
- Follow-up commit `5a3e261ff7ed3d7e69a87ca9191ab20d694c9066` adds explicit MySQL version log output and millisecond timing. Exact-script rehearsal run `51668797506` was queued at the last poll; its final result is still pending.
- Latest observed feature tip: `5a3e261ff7ed3d7e69a87ca9191ab20d694c9066`. Latest comparison with `development`: 1257 commits ahead / 1021 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. No history integration was performed.
- `main` and `development` remain untouched. No PR or merge was created. Local PHP/PHPUnit/MySQL/frontend tests were not run in this runtime.


## Vandar renewal cancellation race and retry safety — 2026-12-24

- Fixed the race where a scheduled Vandar renewal could be created remotely while cancellation was being processed locally, before the provider withdrawal ID had been persisted.
- Cancellation now records a durable `vandar_cancel_requested` marker even when there is no provider withdrawal ID yet. When the in-flight provider call returns, the service re-locks the subscription and payment, validates provider authorization/plan/period/cancellation state, and cancels the returned withdrawal instead of leaving it pending.
- Added a retry path for provider cancellation failures. Marked terminal rows remain eligible for reconciliation until the provider confirms cancellation; non-marked canceled rows are skipped.
- Added regression coverage for cancellation injected during provider withdrawal creation and for the first provider-cancel attempt failing before a subsequent reconciliation succeeds.
- Relevant service commits: `9f760172cd39a27f1570fd55ba82fbe96f1cf7e7`, `19c95ee5c4b922bdb6828fde2d344cded4ba9f3a`, `1d3e4dc47391e4462c830528dbd6aaf9bc9d64e0`. Regression test commits: `fda8e171525f4e409d30ddb925223ba889e2d19c`, `de4bba2b8ed3d0be514cea0a11139d765b79b7d4`, `aff80fe247a84159371cd59033c2c35bd50e4914`, `a4935d5a742a223d136cdde47323bf2064686292`.
- On the pre-reward-quota candidate `1d3e4dc`, Security Audit run `51669688954` completed successfully; Tests run `51669688972` had not started its jobs at the last poll; MySQL run `51669688982` remained in progress. No full-suite pass is claimed.

## Temporary reward plan quota snapshot consistency — 2026-12-24

- Temporary reward grants previously snapshotted feature entitlements only. Per-workspace member and branch quotas remained live reads from `plan_quotas`, so changing a plan quota during the reward period could retroactively change the temporary entitlement.
- New migration `2026_12_24_000400_add_quota_snapshots_to_subscription_reward_grants.php` adds `quota_snapshot`, backfills existing grants from the quota definitions available at migration time, and creates MySQL/SQLite triggers preventing direct mutation of either `entitlement_snapshot` or `quota_snapshot`. Rollback refuses to drop non-empty quota evidence.
- `RewardRedemptionService` snapshots plan quotas at issuance; `SubscriptionRewardGrant` rejects Eloquent snapshot updates; `EntitlementService` resolves member/branch quotas from the higher-level reward grant snapshot, and fails closed if that snapshot is missing or malformed. The base paid plan remains authoritative when it is stronger.
- Regression test changes quota catalogue rows after redemption and verifies effective member/branch limits remain frozen, while both model-level and direct-SQL snapshot mutation are rejected.
- Relevant commits: reward service `5022f016340b108f5cbd155bcc1f721bd57c4378`; model guard `e56a2c7e20c07c88c706deb4ee55883b675e7ffa`; initial quota resolver `e066f9b1293cb0292b576cb7467df69fa3e683b9`; regression test `497b481996576495c9500102a73ee8ead02c43ef`; migration `aa533b98ba40915d34cb88ad2ac3e5de391f1d8e`; fail-closed resolver `66c155afde70fec8969f515703bae36c0640f9d4`; documentation `2dbd9a6f2087be004c6dcc5181836fa130796f07`.
- Existing grants are backfilled from the `plan_quotas` values current at migration time. Previous historical quota values cannot be reconstructed if they had already changed before snapshot support.

## Corrected backup/restore rehearsal result — 2026-12-24

- The earlier `5a3e261` note said the exact-script rehearsal was still pending. It subsequently completed successfully: workflow run `51668797506`, job `159715749843`.
- Verified log output: MySQL server `8.4.13`; backup size `8,278` bytes; SHA-256 `cdda6fbdaaff41847338bd17dffd963c3f108a0f691ae3bea0d2e81a74757687`; backup `63 ms`; restore `78 ms`; all disposable fixture checks passed. This remains a synthetic CI rehearsal, not proof of production backup coverage or recovery targets.

## Latest branch and CI snapshot — 2026-12-24

- Latest observed branch tip: `2dbd9a6f2087be004c6dcc5181836fa130796f07`.
- Latest comparison against `development`: 1,274 commits ahead / 1,023 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase or history integration is planned without explicit permission.
- Exact code candidate before documentation-only checkpoint updates: `66c155afde70fec8969f515703bae36c0640f9d4`. Its GitHub Actions runs: Tests `51670394541` pending/queued (jobs not yet exposed); MySQL `51670394598` in progress; Security Audit `51670394560` queued. No results are claimed for tests or MySQL yet.
- No local PHP/PHPUnit/MySQL/frontend runner is available in this runtime. GitHub Actions remains the validation source.
- `main` and `development` remain untouched; no merge, rebase, cherry-pick or PR merge was performed.


## Vandar lost-response recovery and multi-attempt cancellation — 2026-12-24

- Hardened cancellation when a provider request times out before a withdrawal ID is persisted. Reconciliation now looks up the remote withdrawal by the stored stable `vandar_track_id`, validates its authorization ID, track ID and amount against the local payment, then cancels the returned provider withdrawal.
- A single Provider 404 is no longer treated as proof that no remote withdrawal exists. The service records the first not-found lookup and only finalizes locally after a second independent 404 at least 15 minutes later. Provider errors leave the durable cancellation marker available for retry.
- Cancellation now marks and processes **all** pending and `gateway_unknown` renewal attempts for the subscription, not just the latest one. A `gateway_unknown` payment can also be finalized after the remote withdrawal is canceled.
- Added tests for lost provider withdrawal IDs recovered by track ID, the two-spaced-404 absence confirmation, and cancellation of multiple pending/gateway-unknown attempts.
- Service commits: `5ec5ea0a76c18f48f98a3f9b2088c1af8c757d19`, `3e9b99ab00074385558f6244e5b70f5641e541a6`, `d0e30303580bd15ea916d2d6f928d383286e1def`. Regression test commits: `f9ff5ac9c59e84136250121a22f15e2ef27c615a`, `2397dfeea4b66eb04bacf4a0d663176fea043372`.
- Latest feature tip at checkpoint: `2397dfeea4b66eb04bacf4a0d663176fea043372`.

## Latest CI and branch state — 2026-12-24 (updated)

- Exact-head GitHub Actions for `2397dfe`: Tests `51671185599` pending with no job exposed yet; MySQL `51671185509` in progress, container setup succeeded and PHP application install was in progress; Security Audit `51671185561` pending. No full test or MySQL pass is claimed.
- The security audit for the earlier Vandar-only candidate `1d3e4dc` passed (run `51669688954`). The latest quota snapshot and multi-path Vandar changes still require their own completed CI result.
- Latest branch comparison against `development`: 1,281 commits ahead / 1,023 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`.
- Observed refs: `development` = `d70be403e6c9e28d45d99a219b9f1347f85b8788`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed by this work.
- No local PHP/PHPUnit/MySQL/frontend runner is available. No merge, rebase, cherry-pick or PR merge was performed.


## Purchase-return settlement validation and CI regression fixes — 2026-12-24

- `SharedOperationsService::returnPurchase` now requires `refund_amount` and `financial_account_id` together. Supplying only one is rejected before the inventory-return transaction begins; supplier credit note and cash refund remain mutually exclusive.
- Removed a duplicated `supplier_credit_note_payable_id` key from the canonical purchase-return payload hash.
- Added regression assertions for cash-refund amount without account, account without amount, and no stock/return mutation after invalid payloads.
- Relevant operations commits: `44ee1d4c5b87f8582a336583cecac70ff22a6bb9`; regression test: `52acdc7c2e1adee60fe193941604aceea7818d63`.

## Full SQLite suite failure diagnosis and corrections — 2026-12-24

- Tests run `51671185599` completed with 2,080 tests, 25,004 assertions, 1 error and 2 failures. This was not a passing suite.
- Error: the dedicated customer-credit-note reversal was blocked by the generic immutable-source guard on `operations_sales_returns`. The specialized `ReverseFinancialTransaction` opt-in now bypasses only the source-return row after the dedicated receivable workflow validates its linkage; both the source return and credit note stay immutable. Commit: `5f880739a37c3ad869fbd82f6e086cf68fc94ba6`.
- Failure: supplier-credit partial-settlement expectations were inconsistent with the fixture's USD 8 payable, USD 1 payment and USD 4 credit. Correct remaining payable is USD 3 (balance before credit USD 7, after credit USD 3; ledger control credits USD 8/debits USD 5). Updated assertions without weakening the financial controls. Commit: `12b786ac53f04a737e787f59e45db7d453421ad8`.
- Failure: SQLite returned numeric scalar types for cheque allocation amounts, while the test compared raw values to formatted strings. The assertions now normalize via `Decimal::add` before comparison. Commit: `ed8f47279a213653fd4a7741a1244faace4f6699`.
- Exact-head CI for `ed8f472`: Tests `51672049679` pending; MySQL `51672049746` pending; Security Audit `51672049827` queued. The immediately prior candidate `52acdc7` Security Audit passed (run `51671770888`); Tests were cancelled by the subsequent pushes; MySQL remained in progress. No full-suite pass is claimed yet.
- Latest observed branch tip: `ed8f47279a213653fd4a7741a1244faace4f6699`. `main` and `development` remain untouched; no merge/rebase/cherry-pick or PR merge was performed.


## Current CI progress and final validation guard — 2026-12-24

- Tightened the dynamic validation-error key expression in the cash refund pair guard for parser clarity. Commit: `343008ff18985bf8d41bd2dba0fddcf9f53c6bc2`.
- Exact-head workflows for `343008f`: Security Audit run `51672221090` passed. SQLite Tests run `51672221052`: full PHPUnit suite in progress; setup, dependency install, Laravel environment and route inventory steps passed. MySQL run `51672221053`: MySQL 8.4 container initialization, PHP application install, and all migrations passed; complete Laravel suite in progress; migration rollback/reapply pending. No full test-suite pass is claimed yet.
- The previous failed run `51671185599` exposed one customer reversal error and two existing fixture/assertion mismatches; all three have been corrected in commits `5f880739`, `12b786a`, and `ed8f472`. The current run is the first candidate exercising those fixes together.
- Latest observed branch tip: `343008ff18985bf8d41bd2dba0fddcf9f53c6bc2`. main and development remain untouched. No merge, rebase, cherry-pick or PR merge was performed.


## Payable settlement test journal identifier correction — 2026-12-24

- Follow-up diagnosis of the sole failure in SQLite run `51672221052`: `FinancialDocumentService::payPayable` returns the primary key of `financial_payable_payments`, not the ledger journal ID. The test had used that payment-row ID in the `ledger_entry_id` filter, omitting the USD 1.00 payable debit. The financial assertion was correct; the fixture now resolves the actual `journal_entry_id` from the payment row before inspecting ledger lines.
- Correction commit: `cea415a07cdf256213189c7637e54d797a6c41b4`.
- Exact-head workflows for `cea415a`: Tests `51673203967` in progress; MySQL `51673203922` in progress; Security Audit `51673203996` in progress. No results claimed yet.
- Previous exact-head SQLite run `51672221052` executed all 2,080 tests / 25,043 assertions with exactly one failure (the test identifier issue above); all other assertions passed. MySQL run `51672221053` was cancelled by the subsequent push after migrations passed and while the full MySQL suite was running. Security Audit `51672221090` passed.
- Latest feature tip: `cea415a07cdf256213189c7637e54d797a6c41b4`. Latest compare against development: 1,291 ahead / 1,025 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. main and development are untouched.


## Retention run heartbeat for long-running batches — 2026-12-24

- Replaced stale-run detection based solely on `last_run_started_at` with the operational freshness of `updated_at`. The original start timestamp is preserved for audit/history.
- Added `RecordRetentionRunStatus::heartbeat()` that refreshes `updated_at` only while the same run remains `running`.
- `PruneGrowthTrackingEvents` now counts eligible rows in bounded `chunkById` batches and refreshes the lease after each count batch and each deletion batch. Dry-run still performs no deletes. Abandoned workers remain reclaimable after the 30-minute heartbeat lease expires.
- Updated stale-run recovery test to age `updated_at`, and added a regression test that a heartbeat preserves the original start time while preventing a competing run from reclaiming the lease.
- Service commit: `702e0b687619061beb56ea0a9298b809f5a2b84e`; command commit: `2c48e36b3c7484447b68f0d7b78f81f985cae728`; tests: `2ad4f514e3b5f3b103fd129567bc2838416991a5`.
- Exact-head workflows for `2ad4f51`: Tests `51673543183` pending; MySQL `51673543218` pending; Security Audit `51673543203` queued. No results claimed.
- Previous exact candidate `cea415a` Security Audit passed (`51673203996`); SQLite and MySQL workflows were still running at the last poll.
- Latest feature tip: `2ad4f514e3b5f3b103fd129567bc2838416991a5`. Comparison against development: 1,295 ahead / 1,025 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. main and development are untouched.


## Retention worker fencing tokens — 2026-12-24

- Added migration `2026_12_24_000500_add_run_token_to_platform_retention_status.php`: nullable unique 36-character `run_token`, with UUID backfill for any currently running row. Finished runs clear the token.
- `RecordRetentionRunStatus::start()` now returns a fresh UUID for each start/reclaim. `heartbeat()`, `complete()` and `fail()` are fenced by both the token and `running` status. A stale heartbeat throws a stable, non-sensitive exception so the old command stops before its next destructive batch; stale completion/failure calls become no-ops.
- `PruneGrowthTrackingEvents` checks ownership before each deletion batch and holds the retention status-row write lock in the same DB transaction as that batch delete, preventing a reclaim from replacing the token mid-delete.
- `PruneGrowthMediaAssets` heartbeats during dry-run iteration, before each live item, and again inside the asset transaction immediately before deleting a private file. The status-row lock remains held through that asset transaction.
- Added regression test `test_stale_worker_token_cannot_mutate_a_reclaimed_retention_run`: an old worker's heartbeat is rejected, and its complete/fail operations cannot overwrite the new worker's token/status/counters. Updated stale-reclaim and heartbeat tests to assert distinct tokens and query the token rather than the reused status-row ID.
- Commits: service fencing `0b5d8c2c25a03df28426063b2ce6bc4a51851468`; tracking command token wiring `508418b5cc5cec556d849168044194fdbf0f0454`; media heartbeat wiring `a973f93c2c87d061e39e006412a17741c6e0827e`; migration `c5e35fcee4580f8011ee2cb9cc50b955095c28f5`; stale-worker test `d62530f30c7ecd34759b2c425b5e9abdc1509106`; heartbeat ownership guard `7554b91335e4eb1dae7723d8ad95dedf16ea3a5e`; tracking batch transaction `287de31c1b84c6a517875c24af63b94fd6e50256`. Namespace cleanup commits: `b2bc8867961a9985e27982652998f593029d7ffe` and `b30938553292e0f75769a60a9427c30438b8641b`.
- Exact-head CI for `287de31`: Tests `51674388019` pending; MySQL `51674388050` queued; Security Audit `51674388041` pending. No test or audit pass is claimed yet. Candidate `b309385` jobs were superseded/cancelled by the immediately following code push.
- Latest observed feature tip: `287de31c1b84c6a517875c24af63b94fd6e50256`. Comparison against `development`: 1,308 ahead / 1,034 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. No merge/rebase/cherry-pick/PR merge was performed; main and development remain untouched.


## Retention fencing follow-up: same-second MySQL heartbeats — 2026-12-24

- `RecordRetentionRunStatus::heartbeat` now tolerates MySQL reporting zero changed rows when repeated heartbeats land within the same stored DATETIME second. It confirms the exact `run_token` + `running` owner exists before deciding the worker has lost its lease; a replaced/finished token still throws and stops the stale worker.
- Added repeated-heartbeat coverage to the long-run lease test.
- Commits: service `9dde687400d5da1ce52d4667fa833a97b94faca8`; test `87f3448ba85ac30c0aa425ca6299c80076e217ef`.
- Latest code candidate `87f3448`: Security Audit run `51674778453` passed; SQLite Tests run `51674778287` queued/pending with no job exposed; MySQL run `51674778471` in progress. No suite pass claimed yet.
- Latest branch comparison: 1,311 ahead / 1,035 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. `main` and `development` remain untouched; no merge/rebase/cherry-pick/PR merge was performed.

## Supplier credit reversal after partial settlement — 2026-12-24

- Extended `tests/Feature/Operations/SharedOperationsServiceTest.php` in `test_supplier_credit_note_reconciles_against_remaining_payable_after_partial_settlement`.
- The scenario now issues a supplier credit note after a 1.00 USD partial payment, reverses that credit note, and verifies exact idempotent replay, payable total/base total restoration to 8.00 USD, preservation of the 1.00 USD payment and its journal ID, `partially_paid` status and 7.00 USD remaining balance.
- The payable control-account reconciliation now includes the reversal journal and asserts 5.00 USD debits, 12.00 USD credits and a 7.00 USD net payable balance. It also checks immutable reversal evidence and the read-model reversal metadata.
- Test commit: `2a852e7b12708d25c0905236fc9ab27f257fd55d`; formatting follow-up: `4fa19ebb1e6eeb43513673291dc7f80c23d01018`.
- Exact-head CI for `4fa19eb`: Tests run `51675114600` quality job in progress; MySQL 8.4 run `51675114601` container initialization in progress; Security Audit run `51675114586` in progress. No PHPUnit, MySQL-suite or security pass is claimed yet. Earlier candidate runs were cancelled by the follow-up commit.
- Latest observed feature tip: `4fa19ebb1e6eeb43513673291dc7f80c23d01018`. Comparison against current `development`: 1,314 ahead / 1,039 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `055d5dc19288903c1e2a4a1ebd1fb8160ad36da3`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick, PR merge, or changes to `development` or `main` were performed.

## Cheque settlement reversal idempotency — 2026-12-24

- Fixed retry handling in `ChequeManagementService::reverseSettlement()`: after a successful reversal moves a cheque to `returned`, an exact replay now returns the original reversal evidence ID instead of incorrectly failing on status.
- Replay is fail-closed: it verifies the settlement revision, number of reversals versus allocations, full expected payment-ID set, payment rows marked reversed with reversal journals, the immutable reversal actor/reason on each evidence row, and the matching settlement-reversed event. A changed reason, incomplete evidence, or mismatched allocation/payment set is still rejected.
- Added regression assertions to `tests/Feature/Financial/ChequeManagementTest.php` in `test_foreign_currency_cheque_allocates_to_multiple_receivables_using_base_currency_bank_account`: repeat the same multi-document USD cheque reversal and assert the same result; attempt the same reversal with a different reason and assert a validation rejection; preserve the existing two-row reversal and EUR ledger assertions.
- Service commit: `f7243c55ceac79e06b62f319469afa6ffeb6dfbc`; regression test commit: `1c657bfa3af82d0c67e536e81150c30045becb43`.
- Exact-head CI for `1c657bf`: Security Audit run `51675476063` was queued at the last poll. Tests/MySQL runs were not yet visible at that poll. Previous service-only candidate `f7243c5` Security Audit passed (`51675382185`), while its Tests and MySQL runs were cancelled by the subsequent test push. No new test-suite pass is claimed.
- Latest observed feature tip: `1c657bfa3af82d0c67e536e81150c30045becb43`. Comparison against `development`: 1,317 ahead / 1,042 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `a360f69a3c90b87442ea1e1dd0eb1b0bc64c7462`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR merge was performed; `development` and `main` remain untouched.

## Cheque reversal retry coverage: multi-document and legacy single-document paths — 2026-12-24

- Completed a regression test for the legacy single-document cheque settlement path in `test_incoming_cheque_partially_settles_receivable_once_through_the_ledger`. It now verifies one successful reversal, exact replay returning the same evidence ID, changed-reason replay rejection, reversal metadata on the payment, returned cheque state, restored receivable balance/status, and exactly one additional reversal journal.
- Together with the multi-document FX test added immediately before it, both reversal modes now cover idempotent retry and changed-payload rejection.
- Commits: service fix `f7243c55ceac79e06b62f319469afa6ffeb6dfbc`; multi-document FX retry regression `1c657bfa3af82d0c67e536e81150c30045becb43`; single-document regression `2dc0e63664233feb0b3eaa2fae3080402934e55e`; formatting follow-up `574cf316228854e40b07bef8fc80d38ea9384c6c`.
- Exact-head workflows for `574cf31`: Tests `51675662919` pending; MySQL 8.4 `51675662854` initializing; Security Audit `51675662958` initializing. No tests have completed on this exact head at this checkpoint update. Earlier 2dc0e test workflow was superseded by the formatting-only follow-up before its suite began.
- Latest observed feature tip: `574cf316228854e40b07bef8fc80d38ea9384c6c`. Comparison against `development`: 1,320 ahead / 1,042 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `a360f69a3c90b87442ea1e1dd0eb1b0bc64c7462`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR merge was performed; `development` and `main` remain untouched.

## Commerce operation payload integrity before provider execution — 2026-12-24

- Hardened `CommerceChannelOperationService::process()`: after decrypting the persisted payload and before invoking a provider adapter, it canonicalizes and re-encodes the payload and verifies SHA-256 against the stored request hash.
- A non-array payload now fails permanently with `stored_payload_invalid`; a hash mismatch fails permanently with `stored_payload_integrity_mismatch`. In either case the external adapter is not called, the operation token is cleared through the normal fenced result persistence path, and a safe audit event is recorded.
- Added `test_worker_rejects_a_persisted_payload_hash_mismatch_before_provider_execution`: mutate only the stored hash after queueing, run the worker, assert the adapter receives no operation, operation reaches failed with the stable mismatch code, attempt count remains one, processing token is cleared and failure audit is present.
- Service commit: `56450be900f50a58ca8541dea8f6b6eaedefdec2`; regression test commit: `1a11cb192116d32aea94439486fb01a2f8a7be3d`.
- Exact-head CI for `1a11cb1`: Tests `51675973995` pending; Security Audit `51675973958` pending; MySQL 8.4 `51675973976` queued. The service-only candidate's runs were superseded by the test push; no test-suite or audit pass is claimed yet.
- Latest observed feature tip: `1a11cb192116d32aea94439486fb01a2f8a7be3d`. Comparison against `development`: 1,323 ahead / 1,044 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `0142a5f8ad5e504450d8be08cc6faef0b6d80b17`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR merge was performed; `development` and `main` remain untouched.

## Persisted commerce payload corruption handling — 2026-12-24

- Extended the channel worker's fail-closed behavior: authenticated decryption failures and invalid JSON are now classified as permanent `stored_payload_unreadable` failures instead of consuming transient retry attempts. The worker does not call the external adapter for either condition.
- Regression test `test_worker_fails_permanently_on_unreadable_persisted_payloads_without_provider_call` covers both invalid ciphertext and successfully decrypted but malformed JSON, including one-attempt termination, cleared processing tokens and durable failure audit events.
- Commits: unreadable-payload service handling `bb21488cb36e99376b8a23cc237b2b8095ee1ad8`; regression tests `11f69c405e79cdbca97c94e39046fdad1f8ac3d7`. Payload hash verification and its mismatch regression remain in `56450be900f50a58ca8541dea8f6b6eaedefdec2` and `1a11cb192116d32aea94439486fb01a2f8a7be3d`.
- Exact-head CI for `11f69c4`: Tests `51676151278` pending; MySQL 8.4 `51676151327` pending; Security Audit `51676151314` queued. The preceding service-only candidate was superseded by the test push. No new test-suite pass is claimed.
- Latest observed feature tip: `11f69c405e79cdbca97c94e39046fdad1f8ac3d7`. Comparison against `development`: 1,326 ahead / 1,045 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `8cb97c86368dac324c09c7633cac487e399d163a`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR merge was performed; `development` and `main` remain untouched.

## Queue-isolated corruption regression tests — 2026-12-24

- Corrected the two new commerce payload-corruption tests to call `Queue::fake()` before submitting work. This keeps the queued worker from running synchronously before the test mutates the persisted ciphertext/hash, so each test exercises the intended pre-provider integrity path deterministically.
- Test commit: `4ac149cce8f0f951b1777d515cacebbfd887c8ba`.
- Exact-head CI for `4ac149c`: Tests `51676266161` pending; MySQL 8.4 `51676266099` pending; Security Audit `51676266227` pending. Previous candidate runs were superseded by this test-isolation commit; no new pass is claimed.
- Latest observed feature tip: `4ac149cce8f0f951b1777d515cacebbfd887c8ba`. Comparison against `development`: 1,330 ahead / 1,045 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `8cb97c86368dac324c09c7633cac487e399d163a`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR merge was performed; `development` and `main` remain untouched.

## Supplier cash-refund reversal bank reconciliation — 2026-12-24

- Extended `FinancialDocumentService::matchBankTransaction()` with an explicit negative-bank-amount candidate for supplier/purchase-return cash-refund reversals. It joins immutable reversal evidence to the original refund using tenant/workspace scope, matches the original bank account, uses the reversal evidence timestamp, and applies the same exact decimal, currency/base-currency and local-date checks as other payment rows.
- Added end-to-end feature coverage in `tests/Feature/Financial/BankReconciliationTest.php`: creates a real supplier purchase, receives inventory, records a cash refund for a purchase return, reverses that refund through the specialized reversal workflow, imports the corresponding negative USD bank-statement row, matches it to the reversal journal, and verifies matched status plus immutable reversal evidence.
- Service commit: `0fe1efb8fda22501357c56d91bfe524d3883fd75`; end-to-end test commit: `350fb6968d2fe10bfd5645f68c908cde42e061e5`; fixture branch alignment and class-formatting follow-up: `2c04c79e312f67493f89426fa36269398ab41c23`, `600e7cf8b1b5f1edf8e76590f64d2c2eb4be4bbf`.
- Exact-head CI for `600e7cf`: Tests `51676865000` pending; MySQL 8.4 `51676865114` initializing containers; Security Audit `51676865010` in progress (dependency setup). No full-suite or MySQL pass is claimed yet. Earlier candidate runs were superseded by test/format commits.
- Latest observed feature tip: `600e7cf8b1b5f1edf8e76590f64d2c2eb4be4bbf`. Comparison against `development`: 1,335 ahead / 1,047 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `36c213874715120ecaaf4baa8cf3a572b78777bb`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR merge was performed; `development` and `main` remain untouched.

## Bank reconciliation for reversed document payments — 2026-12-24

- Extended `matchBankTransaction()` with two additional source-aware candidates:
  - Reversed supplier/payable payments match positive bank movements using `financial_payable_payments.reversal_journal_entry_id`, account, original/account-currency amounts and `reversed_at`.
  - Reversed customer/receivable payments match negative bank movements using the equivalent receivable payment fields.
- Together with the preceding purchase-return refund reversal mapping, the reconciler now explicitly handles all three reversal origins: supplier cash refunds (negative), supplier payments (positive), and customer receipts (negative). Original payment rows remain unchanged except for their existing reversal metadata.
- Service commit for document-payment reversal mapping: `4ee356edea0ada770aa37e1b5623a1ecdde5c540`; supplier-payment inflow regression: `14d398b34e2ec78f692a838c8e9b35185bba607b`; receivable-payment outflow regression: `de670ce9c738013a56f16c2effd24bec7f679cd2`; test formatting follow-up: `398dda507e0a87691485c525b0ba9c738cd57f91`.
- Purchase-return cash refund reversal mapping and end-to-end bank matching: service `0fe1efb8fda22501357c56d91bfe524d3883fd75`, test `350fb6968d2fe10bfd5645f68c908cde42e061e5`, fixture/style commits `2c04c79e312f67493f89426fa36269398ab41c23` and `600e7cf8b1b5f1edf8e76590f64d2c2eb4be4bbf`.
- Exact-head CI for `398dda5`: Tests `51677207736` quality job in progress (environment setup; full SQLite suite pending); MySQL 8.4 `51677207822` container initialization in progress; Security Audit `51677207804` setup in progress. No suite or migration pass is claimed yet.
- Latest observed feature tip: `398dda507e0a87691485c525b0ba9c738cd57f91`. Comparison against `development`: 1,340 ahead / 1,049 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `6f6a4d9f294100f119a9e9ca579f74a5e2f11187`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR merge was performed; `development` and `main` remain untouched.

## Reversal-aware matching for payable and receivable payments — 2026-12-24

- `matchBankTransaction()` now recognizes reversal journal IDs on original payment rows:
  - Supplier/payable payment reversals are positive bank inflows; they use the original payment currency/account currency/amount/base amount and reversal timestamp.
  - Customer/receivable payment reversals are negative bank outflows and follow the same exact decimal, currency and local-date validation.
- Added real workflow coverage:
  - `BankReconciliationTest::test_reversed_supplier_payment_can_be_matched_to_a_bank_inflow` creates a purchase, receipt, posted payable, bank payment and its specialized reversal, then imports and matches the positive bank row.
  - Existing `SharedOperationsServiceTest::test_receivable_payment_reversal_preserves_status_from_customer_credit_notes` now posts through a bank account, reverses the customer receipt, imports the negative bank row and verifies it reconciles while preserving the original credit-note balance.
- Commits: service mapping `4ee356edea0ada770aa37e1b5623a1ecdde5c540`; supplier payment test `14d398b34e2ec78f692a838c8e9b35185bba607b`; receivable test `de670ce9c738013a56f16c2effd24bec7f679cd2`; test layout/whitespace follow-ups `398dda507e0a87691485c525b0ba9c738cd57f91` and `fda6c49f16c43da8ef4fde3e408e063db21fc1d1`.
- Exact-head CI for `fda6c49`: Tests `51677357862` queued; MySQL 8.4 `51677357780` queued; Security Audit `51677357837` in progress (Composer audit passed, npm audit running). No full test-suite or MySQL pass is claimed.
- Latest observed feature tip: `fda6c49f16c43da8ef4fde3e408e063db21fc1d1`. Comparison against `development`: 1,342 ahead / 1,049 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `6f6a4d9f294100f119a9e9ca579f74a5e2f11187`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR merge was performed; `development` and `main` remain untouched.

## Past-due subscription terminalization at the paid period boundary — 2026-12-24

- Fixed `subscriptions:expire` to process both `active` and `past_due` subscriptions only when their existing `ends_at` is due. This does not invent or extend a grace period: existing paid-period end remains authoritative, and entitlement checks continue to fail closed while status is `past_due`.
- Processing remains transactionally locked and goes through `ApplySubscriptionProviderTransition`. A past-due subscription becomes `expired` at period end, or `canceled` when `cancel_at_period_end` was already selected. Subscription event metadata and audit events now preserve the actual prior status instead of always reporting `active`.
- Added lifecycle regressions:
  - `test_past_due_subscription_expires_after_its_existing_period_end_and_is_audited_once`
  - `test_past_due_subscription_with_scheduled_cancellation_becomes_canceled_after_period_end`
  - `test_past_due_subscription_is_not_expired_before_its_paid_period_ends`
- Implementation commit: `effd2333049ce268ac367465f69903317c829597`; tests: `4ce8b746ae6dc78048cc864a91eeeba86fc8ccbe` and `e32d637f923c0282c137c15da4a08a4d9a0f95c3`.
- Exact-head CI for `e32d637`: Tests `51677848132` pending; MySQL 8.4 `51677848240` queued; Security Audit `51677848120` pending. Previous `effd233` candidate runs were superseded by the additional negative-path test. No test-suite or MySQL pass is claimed yet.
- Latest observed feature tip: `e32d637f923c0282c137c15da4a08a4d9a0f95c3`. Comparison against `development`: 1,346 ahead / 1,049 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `6f6a4d9f294100f119a9e9ca579f74a5e2f11187`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR merge was performed; `development` and `main` remain untouched.

## Past-due entitlement boundary coverage — 2026-12-24

- Added `EntitlementTest::test_past_due_subscription_fails_closed_for_workspace_creation_and_snapshot_entitlements`. It verifies a past-due subscription cannot create another business workspace, its snapshot reports `is_effective=false`, exposes no writable business workspaces, and does not create data.
- The combined expiry coverage now verifies: period-end transition to expired, period-end scheduled cancellation to canceled, no early transition while the paid period remains open, idempotent subsequent command execution, append-only transition history and audit evidence.
- Entitlement test commit: `65da5d0224a14a7368c9636954341080c882adf6`. Expiry implementation: `effd2333049ce268ac367465f69903317c829597`; lifecycle tests: `4ce8b746ae6dc78048cc864a91eeeba86fc8ccbe`, `e32d637f923c0282c137c15da4a08a4d9a0f95c3`.
- Exact-head CI for `65da5d0`: Tests `51677936925` pending; MySQL 8.4 `51677936897` queued; Security Audit `51677936898` queued. Earlier `e32d637` test suite was in progress but superseded by this entitlement regression before completion. No test-suite or MySQL pass is claimed.
- Latest observed feature tip: `65da5d0224a14a7368c9636954341080c882adf6`. Comparison against `development`: 1,348 ahead / 1,049 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `6f6a4d9f294100f119a9e9ca579f74a5e2f11187`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR merge was performed; `development` and `main` remain untouched.

## Validation refresh after past-due lifecycle coverage — 2026-12-24

- Checkpoint refreshed after the added fail-closed entitlement regression. Latest implementation/test commit remains `65da5d0224a14a7368c9636954341080c882adf6`; latest branch tip at observation is documentation-only `c2cff4afc7a40f491a98f304fad7770f6fe4adfb`.
- Exact implementation-head CI (`65da5d0`): Security Audit `51677936898` completed **success** (Composer and npm audit steps both passed). MySQL 8.4 `51677936897` completed container, checkout, PHP setup and dependency install; migrations were still running at last poll; full suite and rollback/reapply remain pending. Tests `51677936925` remained pending with no job output published. No PHPUnit, migration or MySQL-suite pass is claimed yet.
- Current branch comparison remains against the same merge base `abdd55484c8502d63508554e6a93f324cce50d04`; at the observation immediately before this note, feature was 1,348 ahead / 1,049 behind, `development` `6f6a4d9f294100f119a9e9ca579f74a5e2f11187`, `main` `0339f608ea3055254128e7008210a1311838a14d`.
- No protected branch was changed and no history integration was performed.

## Delayed sale return preserves original cost snapshot after WAC changes — 2026-12-24

- Extended `SharedOperationsServiceTest::test_sale_finalization_is_single_use_and_sale_return_restores_stock`.
- After posting a 2-unit sale from stock valued at 2.00 USD/unit, the test adds one new unit at 10.00 USD, moving current WAC to 4.00 USD. It then deactivates the product and returns one unit from the historical sale.
- Assertions verify return COGS remains the original sale snapshot of 2.00 USD (not the newer 4.00 USD WAC), original inventory/cost ledger accounts remain paired, on-hand quantity becomes 5, and the remaining stock WAC becomes 3.60 USD from the mathematically weighted value (16 + 2) / 5.
- Test commits: initial delayed-return scenario `4fd5dd8b9f788455a2dfe3dba7146cc5fb28e74d`; corrected four-decimal WAC expectation `46dba45ae403c5187a9712a3a718ecbafcb472c4`.
- Exact-head CI for `46dba45`: Tests `51678327222` pending; MySQL 8.4 `51678327207` in progress; Security Audit `51678327212` in progress. No suite or migration pass is claimed yet. Previous test-only candidate was canceled by the corrected expectation commit.
- Latest observed feature tip: `46dba45ae403c5187a9712a3a718ecbafcb472c4`. Comparison against `development`: 1,352 ahead / 1,049 behind; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`. At this observation, `development` was `6f6a4d9f294100f119a9e9ca579f74a5e2f11187`, and `main` was `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, cherry-pick or PR merge was performed; `development` and `main` remain untouched.



## Financial, commercial and integration hardening — 2026-12-24 (current branch state)

### Latest implementation state
- Active branch: `feature/lenya-financial-commercial-platform`.
- Latest code commit: `ace69003b0b8cd3c412a22a9a30689f553f9027c`.
- Latest changes since the prior checkpoint refresh:
  - `acab9e18fc3db7e42d6df53ebbd93ce665659290` — scope credential HMAC fingerprints to Tenant, Workspace, Provider and credential key; identical secrets across workspaces no longer yield correlatable fingerprints.
  - `b3fc973fe1be7f00abdb4ace52e24fce6233a83f` — correct the multi-tenant test context for fingerprint-isolation coverage.
  - `d1e7852c9dd720857e394da9cf90e006279bde20` — remove the duplicate CurrentTenant import discovered by MySQL PHPUnit startup.
  - `ace69003b0b8cd3c412a22a9a30689f553f9027c` — recognize immediate customer-credit refund reversals in direct and multi-document bank matching, and include the reversal cash movement in account-currency ledger-period snapshots.
- Financial change files: `app/Services/Financial/FinancialDocumentService.php`; `tests/Feature/Financial/BankReconciliationTest.php`.
- Credential vault files: `app/Services/Integrations/WorkspaceIntegrationCredentialService.php`; `app/Http/Controllers/Workspaces/WorkspaceIntegrationCredentialsController.php`; `database/migrations/2026_12_24_001000_create_workspace_integration_credentials.php`; `resources/js/pages/workspaces/integrations/credentials.tsx`; `tests/Feature/Integrations/WorkspaceIntegrationCredentialServiceTest.php`; `app/Support/Workspaces/WorkspacePermission.php`; `app/Support/Workspaces/WorkspacePermissionCatalog.php`; `routes/integration-health.php`.
- Reservation channel changes: `app/Services/Integrations/ReservationChannelOperationService.php`; `tests/Feature/Integrations/ReservationChannelOperationServiceTest.php`; `app/Services/Integrations/WorkspaceIntegrationHealthService.php`; `tests/Feature/Integrations/WorkspaceIntegrationHealthTest.php`; `resources/js/pages/workspaces/integrations/health.tsx`.
- No new production credentials, live provider requests, production data changes or external side effects were performed.

### Regression coverage added
- Multi-document supplier cash-refund matching: invalid per-document allocations are rejected atomically; an exact two-refund total is then allocated and matched.
- Supplier cash-refund reversal: original and reversed bank movements are individually matched; a foreign-currency bank period closes with exact zero statement and ledger balances.
- Immediate customer-credit refund reversal: a customer-credit note containing an immediate EUR refund is reversed; the original negative bank movement and reversal positive bank movement are matched; the EUR account period closes at an exact zero balance despite the USD workspace base currency.
- Reservation worker persisted-payload regressions: unreadable ciphertext/JSON and SHA-256 mismatch fail permanently before Adapter execution; no unbounded retry or provider call is made and Audit evidence is preserved.
- Reservation integration health regression: queued/retrying/stale/failed counts are exposed without payload ciphertext or private Provider references.
- Credential-vault regressions: encryption at rest, write-only metadata projection, idempotent rotation, audited revocation, manager read-only authorization, active-Tenant resolver enforcement and non-correlatable per-Workspace HMAC fingerprints.

### Validation at this checkpoint
- Exact code HEAD `ace69003b0b8cd3c412a22a9a30689f553f9027c` triggered:
  - Tests workflow `51683969391`: in progress/queued; no final result yet.
  - MySQL 8.4 workflow `51683969339`: in progress during container initialization; migration and suite results not yet available.
  - Security Audit workflow `51683969421`: **success**.
- Previous exact-head MySQL run on `d1e7852` completed all migrations successfully; the full suite was cancelled after the new code commit started a fresh candidate. It is not a full MySQL suite pass.
- A previous MySQL run failed at PHPUnit startup because the new credential test had a duplicate `CurrentTenant` import. The duplicate was removed in `d1e7852`; the migration phase had succeeded and its rollback/reapply step was still pending when superseded.
- No local PHP/PHPUnit/MySQL/Node/browser runtime is available in this session. No current-head application suite, frontend build or browser pass is claimed.
- The isolated synthetic MySQL 8.4 backup/restore rehearsal documented above is successful CI evidence only; it is not production backup/restore evidence.

### Current risks, external gates and next actions
- Current observed refs before this checkpoint commit: feature `ace69003b0b8cd3c412a22a9a30689f553f9027c`; development `34743a1820dfcaf9cda623914abf5006773f776e`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison against current `development`: ahead **1371** / behind **1062**, status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. The branch is **not merge-ready**. Do not rebase, merge, cherry-pick or retarget this history without explicit owner approval; no PR has been opened.
- Neither `development` nor `main` was changed by this mission. `main` remains at `0339f608ea3055254128e7008210a1311838a14d`.
- The credential vault is tenant/workspace-bound and available to internal adapters, but no concrete OTA/marketplace Provider currently consumes it. No external service is represented as live-connected.
- Still open: exact-head PHPUnit/MySQL/static/frontend results and any fixes; broader sales/POS/COGS, purchase/AP, supplier refund, cash shift and channel-settlement cross-module reconciliation; statutory/local accounting approval and source-backed FX policy; provider selection plus official API/Sandbox verification; legal/owner retention decisions; production backup/restore and approved RPO/RTO evidence; support/SLA ownership.
- Next action: finish exact-head CI for `ace69003`, repair any evidence-backed failures, then continue remaining commercial settlement and platform readiness without rewriting shared history.
- Updated implementation estimates: Financial **95%**, Commercial **52%**, Integrations **85%**, Platform **38%**, overall **68%**. These percentages are implementation estimates only, not test coverage, production readiness or permission to merge.


## Commerce settlement integration and financial evidence — 2026-12-24

### Latest code state
- Active branch: `feature/lenya-financial-commercial-platform`.
- Code HEAD before this checkpoint commit: `500bacc7910297b49e9d0bbff051740e1c3dae95`.
- Current observed `development`: `dbf7d45768232b26b79ba5b5fb508702380e2fc7`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison with `development`: ahead **1395**, behind **1116**, status `diverged`. The branch remains diverged and is **not merge-ready**. No rebase, merge, cherry-pick or PR was performed.
- New immutable migration: `database/migrations/2026_12_24_001100_create_financial_commerce_settlement_evidence.php`, creating settlement batch, line, source-match and bank-match evidence tables with tenant/workspace composite keys, uniqueness, append-only triggers and guarded rollback.
- Settlement service: `app/Services/Financial/WorkspaceCommerceSettlementService.php` supports normalized provider-batch ingestion, exact decimal reconciliation, idempotency, exact source-reference sale matching, customer credit-note/refund-record matching and exact bank payout linking. It does not create duplicate revenue/expense/refund/journal postings.
- API and UI: `app/Http/Controllers/Workspaces/WorkspaceCommerceSettlementController.php`, `routes/integration-health.php`, and `resources/js/pages/workspaces/integrations/settlements.tsx` provide guarded ingestion/match endpoints and branch-scoped read-only history requiring `finance.view`.
- Integration handoff: `CommerceChannelOperationResult::settlementBatch` is memory-only; `CommerceChannelOperationService` accepts it only for successful `settlements.pull` results whose Provider exactly matches the persisted operation, then imports evidence. The raw batch is not saved to the durable operation row, cursor or audit metadata.
- API hardening: settlement payloads and nested lines allow only known fields; decimal amounts are strings with four-decimal precision; Provider, dates, idempotency and line-count bounds are validated.
- Regression suite: `tests/Feature/Financial/CommerceSettlementReconciliationTest.php` covers import idempotency, changed-payload rejection, arithmetic mismatch, mixed line-type rejection, exact sale source-reference match, credit-note refund match, exact bank payout link with no ledger posting, read-only summary and finance.view denial.
- Settlement overview counters are scoped to the entire authorized Tenant/Workspace/branch range, while the UI limits detailed batches to the latest 100. Aggregate subqueries are constrained to the active Tenant and Workspace.

### Validation status
- operations-mysql: `in_progress/pending` (run `51690014063`, SHA `500bacc79102`).
- security-audit: `completed/success` (run `51690014079`, SHA `500bacc79102`).
- tests: `in_progress/pending` (run `51690014051`, SHA `500bacc79102`).
- A previous MySQL 8.4 run confirmed migrations completed; a later rollback/reapply attempt did not produce a usable final result in the available log capture. Do not treat it as a pass. The current exact-HEAD workflow results above are the source of truth.
- No live commerce/OTA Provider has been configured or verified. The Provider registry remains fail-closed; provider-neutral contracts do not imply live connectivity.
- No production credentials, provider side effects, destructive database operation or live data mutation was performed.

### Remaining work and next step
- Complete `orders.pull` handoff from normalized Provider rows into local unposted sales Drafts using the existing `SalesOrderDraftImportAdapter`; keep duplicate handling idempotent and do not post finance automatically.
- Finish exact-HEAD SQLite and MySQL PHPUnit runs, frontend TypeScript/build, and resolve any evidence-backed failures.
- Continue wider cross-module reconciliation for POS/cash shifts, supplier settlements and partial commercial settlement edge cases.
- Complete concrete Provider onboarding only after official API contract, account mapping, credential scopes and sandbox verification are available.
- Platform gates still needing owner/legal/production evidence: retention policy decisions, restore rehearsal against production-like encrypted backup, approved RPO/RTO and support/SLA policy.
- Estimates are implementation estimates only: Financial **97%**, Commercial **63%**, Integrations **89%**, Platform **38%**, Overall **72%**.


## Checkpoint refresh — 2026-12-24 (latest repository verification)

- Branch HEAD before this docs-only checkpoint commit: `bc32de479ea39d81899067337f835eaf1cd5cfa3`.
- Latest code commit observed: `500bacc7910297b49e9d0bbff051740e1c3dae95` — `perf(finance): scope settlement overview aggregate queries`.
- `development` HEAD: `ed3a7d7856dd3571007b87b4e3be471d9ab4f9af`; `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: ahead **1396** / behind **1118**; merge status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- Current branch CI observations:
- operations-mysql: `in_progress/pending` — run `51690014063`, SHA `500bacc79102`.
- security-audit: `completed/success` — run `51690014079`, SHA `500bacc79102`.
- tests: `completed/failure` — run `51690014051`, SHA `500bacc79102`.
- operations-mysql: `completed/cancelled` — run `51689822484`, SHA `4d30ffa07e14`.
- security-audit: `completed/success` — run `51689822464`, SHA `4d30ffa07e14`.
- tests: `completed/cancelled` — run `51689822480`, SHA `4d30ffa07e14`.
- security-audit: `completed/success` — run `51689723856`, SHA `1d31e55af910`.
- operations-mysql: `completed/cancelled` — run `51689723840`, SHA `1d31e55af910`.
- Remaining implementation focus: connect `orders.pull` to the existing `SalesOrderDraftImportAdapter` as unposted, idempotent local Drafts; complete broader POS/cash-shift and supplier/channel settlement reconciliation; close platform retention/production-restore and support/SLA owner gates.
- Do not claim provider connectivity without a configured official Provider and verified sandbox. No merge, rebase, PR merge or changes to `development`/`main` were performed.
- Current implementation estimates remain Financial **97%**, Commercial **63%**, Integrations **89%**, Platform **38%**, Overall **72%**. The estimates are not test or production-readiness claims.


## Verification refresh — 2026-12-24 (settlement hardening)

- Code HEAD immediately before this checkpoint update: `e089dffdc8b41fdac99d2838c8205fc18d3f24c7`.
- Latest branch commit observed: `e089dffdc8b41fdac99d2838c8205fc18d3f24c7` — `fix(finance): enforce unique settlement refund and payout evidence`.
- Financial settlement hardening now rejects a credit note settlement match when a separate immutable refund record exists, and prevents that refund record from being matched after the same credit note was already matched. This avoids counting one cash refund twice across separate provider lines.
- Provider payout linking now requires an exact bank `external_reference` whenever the settlement batch supplies a payout reference; amount-only or missing-reference matching is rejected.
- Regression coverage added for a bank row with the exact payout amount but a missing Provider reference; it must fail before the correctly referenced payout row is linked.
- Exact-HEAD CI observations:
- security-audit: `in_progress/pending` — run `51692342261`.
- tests: `pending/pending` — run `51692342369`.
- operations-mysql: `queued/pending` — run `51692342279`.
- Branch comparison against current `development`: ahead **1399** / behind **1122**, status `diverged`. The branch remains diverged and is not merge-ready.
- `development` remains `94830299b5b83d7e808fe5e03030c2fee2742903`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No changes were made to either branch.
- Next implementation focus remains the safe handoff of `orders.pull` to `SalesOrderDraftImportAdapter` as unposted, idempotent drafts; this is intentionally not claimed complete until the adapter row/group contract is verified and covered.
- Progress estimates unchanged: Financial **97%**, Commercial **63%**, Integrations **89%**, Platform **38%**, Overall **72%**. These are implementation estimates, not test or production-readiness claims.


## Verification and implementation refresh — 2026-12-25 (commerce order pull)

### Git state
- Active branch: `feature/lenya-financial-commercial-platform`.
- Latest code commit: `57edb5b3fbcadf20998d370bea8fe401207f4efe` — `feat(integrations): import pulled commerce orders as scoped drafts`.
- Latest observed `development`: `38c6802798c868963ffd865c2261e17d53714f07`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Comparison against current `development`: ahead **1402** / behind **1146**, status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, branch retarget, or PR creation/merge was performed. No changes were made to `development` or `main`. The branch is not merge-ready while its history is this far diverged.

### Implementation in this commit
- Added `salesOrderDraftRows` as a memory-only normalized result payload on `CommerceChannelOperationResult`.
- Connected successful `orders.pull` results to `CommerceOrderDraftImportService`, reusing the existing grouped `SalesOrderDraftImportAdapter` contract.
- Provider rows are bounded to 1000 per page, strictly whitelisted to adapter fields, and monetary/quantity data must be strings or integers (no binary floating-point conversion).
- Rows are validated before persistence, grouped by source reference, limited by the existing 100-line order bound, and imported in one database transaction.
- Each order's active warehouse must belong to the exact operation branch; Tenant, Workspace and active-organization scope are rechecked.
- Duplicate source orders are skipped; operation/group idempotency keys protect safe replay. A successful pull produces local unposted sales Drafts only; this handoff does not post a sale, reserve inventory, create a receivable or write a journal entry.
- Audit metadata records the count of newly imported Draft orders without storing provider rows or credentials.
- Added a feature regression covering multi-line grouping, branch scope, Draft state, absence of ledger posting and repeated processing.
- Corrected earlier SQLite regressions: USD fixture precision is explicitly 2; the refund test records a real receivable payment before requesting a cash refund; registry health tests use real Workspace-scoped encrypted credentials; decimal amount assertions compare exact numeric values without assuming SQLite returns a padded string.
- Changed files:
  - `app/Data/Integrations/CommerceChannelOperationResult.php`
  - `app/Services/Integrations/CommerceChannelOperationService.php`
  - `app/Services/Integrations/CommerceOrderDraftImportService.php` (new)
  - `tests/Feature/Financial/CommerceSettlementReconciliationTest.php`
  - `tests/Feature/Integrations/CommerceChannelOperationServiceTest.php`
  - `tests/Feature/Integrations/CommerceChannelRegistryTest.php`
- No migration or database schema change was required.

### Exact-HEAD validation
- Current Commit `57edb5b3fbcadf20998d370bea8fe401207f4efe`:
  - SQLite/quality tests: run `51779851904`, currently `in_progress`.
  - MySQL 8.4: run `51779851855`, currently `queued`.
  - Security Audit: run `51779851858`, currently `in_progress`.
  - No exact-HEAD final pass is claimed yet.
- Previous exact-HEAD SQLite run on `a4893fe2347d3b1cf15bbd36fba3c8422a1f6d93`: `2109 tests, 25281 assertions, 2 errors, 2 failures, 22 skipped`. The four failure causes are addressed by the corrections listed above; they still require confirmation on the new exact HEAD.
- The MySQL run on `a4893fe` completed its migration step successfully but was automatically cancelled when the next branch commit triggered a replacement workflow. Its migration rollback/reapply step did not complete; no full MySQL result is claimed for `a4893fe`.
- Security Audit on `a4893fe`: success. Current-HEAD audit remains in progress.

### Remaining work and next action
- Finish and inspect every exact-HEAD CI job; fix any newly reported failure and rerun the affected full suite.
- Continue the broader commercial reconciliation matrix: POS/cash-shift to sales/receivable/COGS, purchase receipt to payable, supplier refunds and branch cash-count evidence.
- Finish integrations only against published Provider contracts and real sandbox evidence. No marketplace, hotel OTA or other external Provider is currently represented as live-connected.
- Platform gates remain: legal/product-approved retention policy for core business records, production-like encrypted backup/restore evidence with approved RPO/RTO, and support/SLA ownership.
- Implementation estimates after the scoped `orders.pull` handoff: Financial **97%**, Commercial **66%**, Integrations **92%**, Platform **38%**, overall **73%**. These are implementation estimates, not test coverage, production readiness or merge approval.


## Verification refresh — 2026-12-25 (Pint and order-pull negative tests)

### Git state
- Code commit: `5dce1b0aee1b775571db6e90fd43fb5536188fbb` — `test(integrations): cover atomic and branch-safe commerce order imports`.
- Branch head at this checkpoint update: `5dce1b0aee1b775571db6e90fd43fb5536188fbb`.
- Latest observed `development`: `a0c1fe529ef2e785bb43d8ce324d0e5c3e7a80d5`; latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison at this point: ahead **1405** / behind **1150**, status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- Neither `development` nor `main` was changed. No rebase, merge, cherry-pick or PR was performed.

### Commit contents
- Addressed all six changed-file formatting issues reported by `scripts/check-changed-php-format.php`: class-constant separation, import ordering, catch type imports/union formatting, PHPDoc parameter alignment and anonymous-class formatting.
- Added three negative feature tests:
  - A provider order referencing a warehouse belonging to a different branch is rejected and creates no Draft.
  - The entire provider page is validated before any Draft is persisted; a later float-valued quantity rejects the whole page.
  - A provider response cannot report `orders.pull` as succeeded without normalized order rows.
- No migration or database schema change.

### Exact-HEAD CI evidence
- Previous code SHA `57edb5b3fbcadf20998d370bea8fe401207f4efe`:
  - Full SQLite PHPUnit suite: **success**.
  - SQLite purchase-receipt integrity tests: **success**.
  - SQLite workflow regression tests: **success**.
  - SQLite migration rollback/reapply: **success**.
  - Static Quality: **failure**, limited to six PHP formatting issues. Those six findings are corrected in `5dce1b0`; they have not yet been rerun on the new exact HEAD.
  - MySQL 8.4 run `51779851855`: automatically cancelled by the subsequent push. Migrations succeeded and the full Laravel suite had started, but no final MySQL suite or rollback/reapply result is claimed.
- Current code SHA `5dce1b0aee1b775571db6e90fd43fb5536188fbb`:
  - Tests run `51780847507`: `in_progress`.
  - Security Audit run `51780847436`: `in_progress`.
  - MySQL 8.4 run `51780847500`: `queued`.
  - No exact-HEAD full pass is claimed yet.

### Current implementation estimates and gates
- Financial **97%**, Commercial **66%**, Integrations **92%**, Platform **38%**, overall **73%**.
- External provider adapters remain contract-driven; no real Marketplace/OTA account or verified sandbox is configured, so no live connection is claimed.
- Platform completion still depends on legal/product retention decisions and production-like encrypted backup/restore evidence with approved RPO/RTO and support/SLA ownership.
- The branch remains non-merge-ready while it is deeply diverged from `development`; owner approval is required before any history reconciliation. No PR was created.


## Verification refresh — 2026-12-25 (exact HEAD e24e20f)

### Git and branch safety
- Code commit: `e24e20f46b342ccee12e1c599ae8fd0adee71c38` — `test(integrations): verify idempotent order-pull lease recovery`.
- Branch head before this documentation commit: `e24e20f46b342ccee12e1c599ae8fd0adee71c38`.
- Current observed `development`: `6446cc173319e513d861700e9bb946fa62db9ea2`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare: `diverged`; ahead **1407**, behind **1153**, 285 changed files; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No write, merge, rebase or cherry-pick on `development` or `main`. No PR created.

### Latest code changes
- Added Symfony `HttpException` import and short-name union catch to satisfy Pint's last remaining style finding from exact HEAD `5dce1b0`.
- Extended `orders.pull` worker test to simulate a stale worker losing its processing token after draft creation, then re-claim the expired lease and replay the response. The existing source-reference/idempotency behaviour must keep exactly one Draft.
- The previous exact-head `5dce1b0` run had successful SQLite full PHPUnit, purchase-receipt integrity, workflow regression and SQLite migration rollback/reapply; its static quality step reported one Pint-only issue, addressed in `e24e20f`.
- No migration or database schema change in `e24e20f).

### CI for exact code HEAD e24e20f
- Tests run `51781513175`: in progress; the full SQLite PHPUnit suite is running. Setup, dependency install and environment preparation succeeded. Static quality and later front-end/API steps have not yet run.
- MySQL 8.4 run `51781513142`: in progress; migration step succeeded; complete Laravel suite running; rollback/reapply has not run yet.
- Security audit run `51781513081`: **success** (Composer and npm dependency audits).
- No exact-HEAD full test pass or MySQL full pass is claimed yet.

### Remaining controls / integration gates
- `orders.pull` now creates unposted branch-scoped local Drafts using validated normalized provider rows; it does not claim a concrete live provider connection.
- Inventory purchases are paid through the financial payable lifecycle (`financial_payables`); the separate purchase-expense payment path intentionally refuses inventory-tracked orders to avoid misclassifying inventory assets as operating expense.
- Concrete marketplace/OTA provider adapters and live delivery still require official provider contracts and credentials/sandbox evidence.
- Platform gates remain: legal/product-approved retention policy for core records, production-like encrypted backup/restore evidence with approved RPO/RTO, and support/SLA ownership.
- Estimates remain Financial **97%**, Commercial **66%**, Integrations **92%**, Platform **38%**, overall **73%**. These are implementation estimates only.
- Merge-readiness is blocked by severe branch divergence (1407 ahead / 1153 behind and 285 changed files). Do not merge or rewrite history without explicit owner approval.


## Verification refresh — 2026-12-25 (exact frontend HEAD f2fabb4)

### Latest implementation commit
- Commit: `f2fabb416938ef5319c780659ef4d329f908eac8` — `fix(frontend): clear static quality warnings in existing pages`.
- Removed two genuinely unused React/Persian-calendar imports.
- Narrowed `workspace_capacity.basis` to the only value currently emitted by the platform metrics service (`base_plan_entitlement`).
- Replaced direct `String(approval.reason)` on an unknown API value with the existing safe formatter `display(approval.reason)`.
- Changed files:
  - `resources/js/pages/workspaces/members/index.tsx`
  - `resources/js/pages/verticals/personal-finance/calendar/index.tsx`
  - `resources/js/pages/admin/dashboard.tsx`
  - `resources/js/components/workspaces/operations/operations-live-page.tsx`

### Exact-HEAD CI
- Security Audit `51782644215`: **success**.
- Tests `51782644224`: **in progress**; environment, Composer install, route inventory export/upload and AI load-test-tooling validation succeeded. The complete SQLite PHPUnit suite is running; Pint/TypeScript static quality and frontend build have not yet completed.
- MySQL 8.4 run `51781513142` is still running against the preceding backend code commit `e24e20f`; migrations succeeded and the full Laravel suite is running. No MySQL full-suite or rollback/reapply result yet.
- The backend change set is unchanged between `e24e20f` and `f2fabb4`; `f2fabb4` contains frontend-only static-quality fixes.

### Current branch comparison
- Latest observed `development`: `6446cc173319e513d861700e9bb946fa62db9ea2`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs `development`: `diverged`; ahead **1409**, behind **1153**, **287 changed files**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No PR, merge, rebase or history rewrite performed.
- Current implementation estimates remain Financial **97%**, Commercial **66%**, Integrations **92%**, Platform **38%**, overall **73%**. The branch is not merge-ready until exact-head CI is complete and the significant divergence is safely resolved.


## Verification update — 2026-12-25 (Oxfmt and TypeScript quality)

### Repository state
- Active branch: `feature/lenya-financial-commercial-platform`.
- Branch HEAD observed during this checkpoint update: `6537f7ced1b9efbefd29ea43ba393dcaf5c42695`.
- Current `development`: `3e3ab949b743f5b9b2e4c30fdbc157d9b211608e`.
- Current `main`: `0339f608ea3055254128e7008210a1311838a14d` (not modified).
- Compare to `development`: `diverged`, ahead **1412**, behind **1160**, changed files **288**; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR action was performed.

### Exact code commit tested
- Canonical Oxfmt completed successfully on commit `6537f7ced1b9efbefd29ea43ba393dcaf5c42695`; formatter run `51783589459` succeeded and created that style-only commit.
- Security Audit `51783696590`: **success** for `6537f7c`.
- SQLite Tests run `51783691254`: **failure** for `6537f7c`. PHPUnit and migration checks passed earlier in this run; static TypeScript checking failed with 15 errors in existing navigation, operations table, profile form, budget/account/project forms, financial FX/period forms, integrations pages and SMS page. Therefore no full green Tests result is claimed.
- MySQL 8.4 run `51783693570`: **success** for `6537f7c`; the last confirmed state had migrations successful and the Laravel suite in progress. Do not treat this as a completed MySQL pass without refreshed status.
- A TypeScript remediation batch was prepared against the reported diagnostics, but no successful exact-HEAD TypeScript check has been confirmed here. The next step is to verify the current branch head, validate any newer commit if present, rerun `vp check --no-fmt` / frontend build and both database workflows, and address only the remaining reported failures.

### Merge readiness
- The feature branch remains **not merge-ready** until exact-HEAD TypeScript/static quality and final frontend build pass, MySQL suite and rollback/reapply finish successfully, and the large branch divergence is reconciled with owner approval.
- Implementation estimate remains Financial **97%**, Commercial **66%**, Integrations **92%**, Platform **38%**, overall **73%**. These are implementation estimates, not test coverage or production-readiness claims.


---

## Continuation — supplier partial-payment / cash-shift reconciliation — 2026-12-25

### Git state
- Active branch: `feature/lenya-financial-commercial-platform`.
- Latest implementation commit: `138a9917fed5cd067a76e3a113a9f8061d913a41` — `test(operations): reconcile supplier partial payment with cash shift`.
- Latest observed `development`: `dd11e70fbf8bd303b3291dee2407b883ae937f29`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Current comparison: `diverged`, ahead **1423**, behind **1232**; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick, PR creation or history rewrite was performed. No changes were made to `development` or `main`.

### Delivered
- Added `test_supplier_payable_partial_cash_payment_reconciles_to_open_cash_shift` to `tests/Feature/Operations/SharedOperationsServiceTest.php`.
- The scenario creates a supplier purchase and receipt, posts its payable, opens a cash shift with 10.0000 USD, records a partial supplier payment of 1.5000 USD from the same cash account, and closes the shift at 8.5000 USD.
- Assertions verify the payable remains partially paid, the payment journal credits the selected cash account exactly once, and the cash-shift expected/actual closing balances reconcile with zero difference.
- This adds a cross-module regression for the supplier-payable-to-cash-shift leg; it does not claim the broader supplier settlement matrix is complete.

### Exact-HEAD validation
- Security Audit run `51843403768`: in progress at last poll.
- Tests run `51843403807`: pending at last poll.
- MySQL 8.4 run `51843403845`: pending at last poll.
- Earlier exact-HEAD run `e7b388a22a35e2e36a56329d943271ef758428f5` had Security Audit success; SQLite and MySQL jobs were still running when the next implementation commit superseded it.
- No pass is claimed for the new exact HEAD. CI must validate the new regression and full suites.

### Next
1. Inspect exact-HEAD CI; fix only evidence-backed failures and rerun affected workflows.
2. Continue supplier settlement edge cases (partial payment replay, refunds/credit notes and branch restrictions) and the remaining POS/channel settlement matrix.
3. Continue provider work only against official API contracts and verified sandbox evidence.
4. Close legal/product retention, production-like encrypted restore, approved RPO/RTO and support/SLA ownership gates.
5. Keep the branch separate until its substantial divergence is reconciled under an explicitly approved plan; do not merge or rewrite history.


### Follow-up regression — supplier payment replay safety
- Latest code commit: `a62fb8d7d5325877bc304268031be517e8c475f4`.
- Extended the supplier-payable/cash-shift scenario to replay the same payment request with the same idempotency key.
- The test now asserts the retry returns the original payment ID and persists exactly one payment row; the subsequent cash-shift close still expects the original 8.5000 balance.
- Exact-HEAD validation is pending for this follow-up commit; no test result is claimed.


---

## Continuation — supplier overpayment and payment reversal — 2026-12-25

### Git state
- Implementation commit: `ae91f65c058d9401e33afbb9a5d8536e3ea9018d` — `test(finance): cover supplier overpayment and payment reversal`.
- Active branch remains `feature/lenya-financial-commercial-platform`.
- No merge, rebase, cherry-pick or PR action.

### Regression coverage added
- The supplier partial-payment/cash-shift scenario now asserts that replaying the same idempotency key returns the original payment and creates no second payment row.
- A second payment request above the remaining payable balance is rejected; the test verifies no additional ledger entry is persisted and the payable remains partially paid at 1.5000.
- The first cash shift closes at the reconciled balance of 8.5000.
- A second shift begins at 8.5000, reverses the supplier payment through `reversePayablePayment`, and retries the same reversal request.
- The test verifies one reversal journal only, restored payable state (`open`, `paid_amount=0.0000`), and a second cash-shift close at 10.0000 with zero difference.
- This is source-level regression coverage only until exact-HEAD SQLite and MySQL workflows complete.

### Validation
- New exact-HEAD workflows are triggered by `ae91f65c058d9401e33afbb9a5d8536e3ea9018d`; final results are not yet available.
- Previous exact tested code `a62fb8d7d5325877bc304268031be517e8c475f4`: Security Audit succeeded; Tests and MySQL 8.4 were still in progress at the last poll and were superseded by this new commit. No full pass is claimed.

### Next
1. Inspect CI for `ae91f65`; fix only failures supported by exact logs.
2. Expand branch-scoped supplier payment reversal and settlement scenarios.
3. Continue provider adapter work only with official API contracts and sandbox validation.
4. Address platform legal-retention, production restore/RPO/RTO and support/SLA owner gates.


### Source review correction — cash-shift test isolation
- Rebuilt the supplier settlement regression as one single flow and removed an accidentally duplicated trailing assertion block before accepting its results.
- The second cash shift now advances the test clock by two seconds, inside a try/finally reset, so the prior payment journal cannot be included in the second shift's timestamp-bounded ledger snapshot.
- Corrective implementation commit: `768bd26b0935550c7aa0df1c5e3db8b493186321`.
- Exact-HEAD CI runs for this corrective commit: tests `51844182852` pending, security audit `51844182923` queued, MySQL `51844183026` pending at the last poll. No result is claimed.


---

## Continuation — branch-scoped supplier payment authorization — 2026-12-25

### Git state
- Implementation commit: `0edb8182279e18d158ee71a1d24dedcf1157e346` — `test(finance): enforce branch-scoped supplier payments`.
- Active branch remains `feature/lenya-financial-commercial-platform`.
- Latest observed `development`: `2799da039e3de9252869d566e6545036962ae664`; latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Current comparison: diverged, ahead **1435**, behind **1246**, 300 changed files; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR action.

### Regression coverage added
- Added a finance-enabled branch manager scoped only to branch A.
- The test creates supplier payables and bank accounts for branches A and B.
- A payment from the authorized branch-A account to the branch-A payable succeeds.
- Paying the branch-B payable is rejected with HTTP 403.
- Paying the branch-A payable from the branch-B account is rejected with HTTP 403.
- The test confirms the rejected attempts create no extra payment row and leave the branch-B payable open and unpaid.
- This is a regression test for existing tenant/workspace and branch guards; it does not weaken permissions or alter application financial logic.

### Exact-HEAD CI
- Tests run `51844454638`: pending.
- MySQL 8.4 run `51844454637`: pending.
- Security Audit run `51844454824`: queued.
- Prior exact-head tests/MySQL for `768bd26` were still in progress at the last poll; security audit succeeded. No complete test or MySQL pass is claimed.

### Next
1. Inspect exact-HEAD CI for the supplier cash-shift and branch-scope tests.
2. Continue remaining payment reversal/refund and commercial settlement cross-module coverage.
3. Continue provider integrations only against official API contracts and sandbox verification.
4. Keep retention, production restore/RPO/RTO and support/SLA decisions as explicit owner gates.


---

## Continuation — idempotent and exclusive commerce payout linking — 2026-12-25

### Git state
- Implementation commits:
  - `ee3f05319a44ff4aa2ae56ad1ff1e797e14c1847` — `fix(finance): make settlement bank payout linking idempotent`.
  - `a8668c98547435fc63b6378dd5503b635fa0746d` — `test(finance): cover idempotent and exclusive bank payout links`.
- Active branch remains `feature/lenya-financial-commercial-platform`; no merge or history rewrite.

### Delivered
- `linkBankPayout` now returns the existing immutable match ID when the same settlement batch and same bank transaction are replayed with matching account, currency and amount.
- A batch already linked to another payout is rejected with a domain validation error.
- A bank transaction already assigned to another settlement batch is rejected with a domain validation error before the database unique constraint can surface as an unhandled exception.
- Added regression coverage for exact replay and attempted reuse of one bank transaction by a second settlement batch.
- The feature remains evidence-only: matching the payout does not post an extra ledger journal or rewrite the imported bank transaction.

### Validation
- New exact-HEAD CI was triggered by the implementation/test commits; final workflow results must be checked before claiming a pass.
- Existing unique database constraints remain the final concurrency guard for one payout per batch and one batch per bank transaction.
- No live provider credentials, external payout or production financial side effect was used.

### Next
1. Inspect exact-HEAD CI after the bank payout idempotency change.
2. Continue cross-module settlement and branch-control cases.
3. Keep provider connectivity and platform governance gates explicit and evidence-based.


---

## Continuation — idempotent commerce line matches and refund-record correction — 2026-12-25

### Git state
- Implementation commits:
  - `fc76c38d931179d556f0cc8bd20fd53a907b40db` — `fix(finance): make commerce settlement line matching idempotent`.
  - `dc113cfad97781bb1c884e2d6f6c44df40964a05` — `test(finance): verify idempotent commerce refund matching`.
- Active branch remains `feature/lenya-financial-commercial-platform`.
- No merge, rebase, cherry-pick or PR action.

### Delivered
- Exact retry of a sale settlement-line match now returns the existing immutable match ID.
- Exact retry of a direct credit-note refund match returns the existing immutable match ID.
- Exact retry of a separately recorded cash-refund match returns the existing immutable match ID.
- A retry that changes batch, source type, linked sale/credit-note/refund, source reference or matched amount is rejected with a domain validation error.
- Removed the generic early rejection from the locked-line resolver; each matching path now performs an exact-source idempotency check before applying the separate cross-line uniqueness rules.
- Fixed the refund-record join projection to select `refunds.credit_note_id`, which is required by the existing safeguard preventing one credit note from being matched both directly and through a separate refund record.
- Extended sale and credit-note regression tests for exact retry and added a full refund-record settlement regression covering source-order reference, immutable refund record linkage and exact replay.
- Settlement evidence remains append-only and evidence-only; matching does not post duplicate accounting journals or mutate the source bank transaction.

### Validation
- New exact-HEAD CI was triggered by `dc113cfad97781bb1c884e2d6f6c44df40964a05`; inspect SQLite, MySQL 8.4 and Security Audit before claiming results.
- Previous exact-head audit for `a8668c98547435fc63b6378dd5503b635fa0746d` succeeded. SQLite full PHPUnit and MySQL full Laravel suite were still in progress at the last poll and were superseded by this matching change. No full pass is claimed.

### Next
1. Inspect exact-HEAD CI for all settlement-line retry cases and branch-scoped supplier-payment tests.
2. Continue cross-module FX, partial supplier payment, refund and branch-level settlement cases.
3. Keep production-provider onboarding, legal retention, production restore/RPO/RTO and support/SLA decisions owner-gated.


### Validation refresh — CI evidence after payout idempotency tranche
- Previous exact tested code HEAD `a8668c98547435fc63b6378dd5503b635fa0746d`:
  - Full SQLite PHPUnit suite: **success**.
  - SQLite purchase-receipt integrity tests: **success**.
  - SQLite workflow regression tests: **success**.
  - SQLite migration rollback/reapply: **success**.
  - Security Audit: **success**.
  - Static quality checks were still running at last poll; OpenAPI lint, frontend contracts, production build and loyalty regression steps had not started.
  - MySQL 8.4 migrations: **success**; migration rollback/reapply: **success**; complete Laravel suite: **cancelled** by a later branch push. No full MySQL suite pass is claimed.
- Current matching code HEAD `dc113cfad97781bb1c884e2d6f6c44df40964a05`:
  - Security Audit run `51845164005`: **success**.
  - Tests run `51845164236`: queued/pending at last poll.
  - MySQL 8.4 run `51845164006`: in progress; environment setup and checkout succeeded, PHP application installation was in progress; migrations and full Laravel suite had not started.
- No current-HEAD test or MySQL pass is claimed.


---

## Continuation — supplier payable FX snapshot regression — 2026-12-25

### Git state
- Implementation commit: `b2a0153546a9ca94c35da1de0d55d4641efe0625` — `test(finance): verify supplier payable payment FX snapshots`.
- Active branch remains `feature/lenya-financial-commercial-platform`.
- Latest observed `development`: `db2c64a336b1eb624729fb997a62b218f977c076`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Compare: diverged, ahead **1448**, behind **1264**, 300 changed files; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR action.

### Regression coverage added
- Records a dated EUR→USD document rate of 1.1000 and posts a supplier payable of EUR 10.0000, snapshotting USD 11.0000.
- Records a later revision at 1.2000 without rewriting the posted payable's original rate/base total.
- Pays EUR 4.0000 from a USD bank account at the payment-date rate; the payment snapshot must be USD 4.8000.
- Asserts the payable remains partially paid at EUR 4.0000 while preserving its historical 1.1000 document rate and USD 11.0000 base total.
- Asserts the payment journal debits payable control by USD 4.4000, debits FX loss by USD 0.4000, and credits the USD bank account by USD 4.8000.
- Replays the same payment idempotency key and verifies only one payment record exists.

### Exact-HEAD validation
- Current code HEAD `b2a0153546a9ca94c35da1de0d55d4641efe0625`:
  - Tests run `51845359704`: pending at last poll.
  - MySQL 8.4 run `51845359881`: pending at last poll.
  - Security Audit run `51845359712`: queued at last poll.
- Prior exact test HEAD `dc113cfad97781bb1c884e2d6f6c44df40964a05`: Security Audit succeeded; Tests and MySQL remained in progress at the last poll. No complete test or MySQL pass is claimed for that HEAD.

### Next
1. Inspect exact-HEAD CI for supplier FX snapshots and commerce settlement line retry cases.
2. Continue supplier payment reversal/refund and commercial settlement branch/concurrency coverage.
3. Keep production integrations, legal retention, production restore/RPO/RTO and support/SLA decisions owner-gated.


---

## Continuation — FX-stable idempotent receivable/payable retries — 2026-12-25

### Git state
- Implementation commits:
  - `c1199d60c7a4f950ed4bccb2eb6c1ca97d327694` — `fix(finance): preserve original FX rate on payment retries`.
  - `06e74131e3f937149c730756a6d3babc0efa4d1e` — `test(finance): verify FX payment replays survive new revisions`.
  - `c50ec15d1f89e7131df6c2051dd185fd6c7381e0` — isolate the receivable FX test on a non-inventory service fixture.
- Latest observed `development`: `6b11f11771cfd9f2f64179ab2c8b0c9df190244c`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Current comparison: diverged, ahead **1453**, behind **1272**, 300 changed files; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- No merge, rebase, cherry-pick or PR action.

### Delivered
- Receivable collection and payable payment now look up an existing idempotency record before resolving the current default FX rate.
- When no explicit rate override is supplied on a replay, the original persisted payment rate is used to verify the request hash and return the original record. An explicit caller-supplied rate remains part of the idempotency comparison and changed request data is rejected.
- This prevents a later effective-dated FX revision from making an otherwise identical retry look like a different payment, while preserving the original journal and immutable FX evidence.
- Supplier FX regression now records a third rate revision after the initial payment but before retry; retry must retain the payment's 1.2000 rate and one payment row.
- Added matching customer-receivable regression: partial EUR collection into USD bank at 1.2000, followed by a 1.3000 revision, must replay the original payment ID/rate/base amount.
- The receivable test uses a service product to isolate the FX lifecycle from inventory-cost behavior.

### Exact-HEAD validation
- Current code HEAD `c50ec15d1f89e7131df6c2051dd185fd6c7381e0`:
  - Tests run `51845693692`: pending at last poll.
  - MySQL 8.4 run `51845693691`: pending at last poll.
  - Security Audit run `51845693687`: queued at last poll.
- Earlier runs for intermediate FX commits were superseded by subsequent pushes. No pass is claimed for the new FX-idempotency changes.

### Next
1. Inspect exact-HEAD SQLite and MySQL tests for the FX replay change.
2. Continue commercial settlement and cheque/payment concurrency cases.
3. Keep provider onboarding, legal retention, production restore/RPO/RTO and support/SLA decisions owner-gated.


### Validation / static contract correction — 2026-12-25
- Exact test HEAD `dc113cfad97781bb1c884e2d6f6c44df40964a05`:
  - Full SQLite PHPUnit suite and the targeted purchase-receipt, workflow-regression and migration rollback/reapply steps completed successfully.
  - Frontend contract suite completed with **587 passing / 1 failing**. The sole failure was a stale assertion in `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`: it expected a standalone conditional spread for `unit_price`, while the service now places `entered_unit_price`, `unit_price` and related details in one finance-permission-gated projection. The implementation still omits those fields when `finance.view` is absent.
- Corrected the contract to assert that `unit_price` remains inside the complete `$canViewFinancials` conditional projection regardless of the internal grouping: `39395f09d1c6230056b0478ff39785882f6fb3ba`.
- On exact code HEAD `c50ec15d1f89e7131df6c2051dd185fd6c7381e0`, Security Audit succeeded; SQLite PHPUnit was still running. The MySQL run was cancelled during its migration step by the later test-contract update; no full MySQL suite pass is claimed.
- New exact-HEAD validation for `39395f0`: Tests run `51845902797` pending, MySQL run `51845902823` pending, Security Audit run `51845902863` in progress at last poll.



## Continuation — idempotent bank reconciliation evidence — 2026-12-25

- Added exact retry handling for direct bank-to-ledger matching and multi-document bank allocations.
- Direct match retries succeed only for the already-linked ledger entry; changed journal references remain rejected.
- Multi-document retries compare the complete immutable set by ledger-entry ID and decimal amount, ignoring only submitted row order. Changed amounts or entry IDs are rejected, even if the altered amounts still sum to the bank transaction total.
- Regressions verify one Audit event per successful direct or allocated match, exact retry without duplicate rows, changed-payload rejection, and reordered multi-document replay.
- Implementation: `401f72eb5106b0c0c661a6bb255a07c4e2fbd26d`, `1fede78e11d8671e81b14d4b74d8dfb98d193952`. Test additions: `a61eb3b7dce8c38fe898565b0d45aa6aa5cbc21d`, `adbff6f93a0e7174e539da09ddd8a2894467e12d`.
- Validation for the FX-fix candidate `dfd26763`: Security Audit succeeded; SQLite Tests were still in progress and the MySQL 8.4 full suite was cancelled after migrations succeeded and suite execution started.
- Exact code/test HEAD `adbff6f93a0e7174e539da09ddd8a2894467e12d`: Tests `51867250544` pending; MySQL 8.4 `51867250468` in progress; Security Audit `51867250472` in progress. No exact-HEAD pass is claimed yet.
- The previous multi-currency receipt changes are retained: foreign-currency receipt cost snapshots remain in order currency while stock movement is valued in the Workspace base currency at the approved effective-dated rate.
- Next: inspect exact-HEAD CI; then continue remaining supplier/customer refund settlement and channel/branch reconciliation cases. Live Provider delivery, retention policy, restore RPO/RTO and support/SLA remain evidence/owner-gated.
- No changes to `development` or `main`; no history integration.



## Continuation — supplier purchase refund and cash-shift reconciliation — 2026-12-25

- Added `test_supplier_purchase_cash_refund_reconciles_to_open_cash_shift_and_retries_once`.
- Scenario: receive and post a USD 4.00 purchase; open a cash shift at USD 5.00; pay the supplier payable in full for USD 4.00; return one inventory unit and receive the exact USD 2.00 supplier cash refund; replay the same return request; and close the shift at USD 3.00.
- Assertions cover the original payable remaining paid, refund and return journal linkage, exact cash-account debit/credit lines, one immutable refund row, one return stock movement in addition to the purchase receipt, one refund Audit event, and rejection of changed refund payload under the same idempotency key.
- Test commits: `c538645ed5960e827ad167a2891981e46f5aed7d`, `de0dd0c603ee9a438438ef2e97fa18495104fd38`.
- Exact code/test HEAD `de0dd0c603ee9a438438ef2e97fa18495104fd38`: Tests `51867470076`, MySQL 8.4 `51867470056`, Security Audit `51867470081` are pending at the latest check. No validation pass is claimed.
- Next: collect exact-head tests and MySQL evidence, then continue remaining refund/bank/branch reconciliation cases. Live provider delivery, retention/legal decisions, isolated restore RPO/RTO and support/SLA remain owner-gated.
- No changes to `main` or `development`; no history integration.



## Continuation — historical bank-cheque reconciliation retries — 2026-12-26

- Exact code/test HEAD: `b674c57768850c0f3beedc6fffa3bc46e4a260b9`.
- Single-payment bank/cheque match retries now resolve only the same cheque via the immutable settlement event and original payment row, then verify the exact original journal, account currency, amount or base amount, Workspace-local payment date and branch.
- Multi-document retries require the existing immutable bank-cheque reconciliation header and exact settlement sequence, allocation IDs, journal entries, original payment values, FX/base amounts, timestamps, branch IDs, and the complete bank-currency amount total.
- Both paths allow a valid historical retry after later settlement reversal without changing the original bank statement or audit/reconciliation evidence. A missing, changed, ambiguous or incomplete source record is rejected.
- Tests cover exact retry before and after single/multi settlement reversal and assert the single matching Audit record and stable immutable reconciliation/item counts.
- Implementation commits: `39273caae42d8db6dea7ef5a8e47290502c20e76`, `80f1b3cee06512241b552f55d623b78bc2a04802`, `b295e456fa216fa79d31f040aeee63de66ee580e`, `b674c57768850c0f3beedc6fffa3bc46e4a260b9`. Test commits: `c803f4a1891d6f8a5b9b009320a1777044765c71`, `08a06a1d2d377ad130c1a8d446e71985d0a93263`.
- Exact code/test CI: Security Audit `51868054966` **success**; Tests `51868054956` **pending**; MySQL 8.4 `51868054951` **in progress** (migrations running at latest inspection). No SQLite/full-suite or MySQL suite pass is claimed yet.
- Next: inspect exact-head CI and repair only reproduced failures, then continue remaining supplier/customer refund settlement and channel/branch reconciliation cases. Live provider delivery, retention/legal decisions, isolated restore RPO/RTO and support/SLA remain owner-gated.
- No changes to `main` or `development`; no history integration.



## Continuation — exact cumulative sale settlement arithmetic — 2026-12-26

- In `WorkspaceCommerceSettlementService::matchSaleLine()`, replaced database `SUM(matched_amount)` with a deterministic ordered fold through `Decimal::add`. This prevents SQLite numeric-affinity/floating-point aggregation from changing a cumulative cap decision relative to MySQL.
- Added `test_partial_sale_settlement_matches_accumulate_exactly_across_batches`: a posted USD 10.0000 sale is matched across two immutable provider batches (USD 4.0000 + USD 6.0000), both exact retries return their original match IDs, and a further USD 0.0001 is rejected. It also checks exactly two match rows and two Audit events.
- Implementation commit: `2787a108e16de8133a4cbba8b4c04518e845de38`; test commit: `399f2fee009ee607b654197291128d79671d5dd2`.
- Exact code/test HEAD `399f2fee`: Tests `51868478002` pending; MySQL 8.4 `51868477990` queued; Security Audit `51868478049` in progress. No pass is claimed yet.
- Previous cheque bank retry HEAD `b674c577`: Security Audit succeeded; SQLite suite still running; MySQL suite was cancelled by this newer push.
- Next: inspect the exact-head CI results, then continue provider settlement import retry/concurrency and cross-branch/channel settlement coverage. Live provider connectivity, retention/legal policy, production restore RPO/RTO and support/SLA remain owner-gated.
- No changes to `main` or `development`; no history integration.


## Continuation — cheque direction validation and isolated bank retry regression — 2026-12-26

- Exact code/test HEAD: 27c93a4262694601918058820708f1a588ab1548.
- Fixed the multi-document cheque replay direction comparison: persisted incoming/outgoing values are normalized to lowercase before comparing with the expected direction. This resolves the actual SQLite error from the previous full suite.
- Kept the general immutable-bank-match guard intact. A bank statement row already matched to a cheque payment must not be bypassed by reversing the linked ledger journal. Refactored regression coverage so the single cheque reversal scenario does not first match its journal to a bank statement.
- Added a separate single-cheque bank match retry test: same statement row is matched twice and must retain the exact payment journal link, one reconciliation header, one Audit event and one ledger payment.
- Implementation commit: 3b20a8d1170249cab59649ff47f6c8c9c38e4d8e; test commit: 27c93a4262694601918058820708f1a588ab1548.
- Previous SQLite candidate b674c577: 2,119 tests / 25,366 assertions / 2 errors / 22 skipped. The two exact error causes above have been addressed; no fresh pass is claimed.
- Exact-head CI: Security Audit 51869214809 **success**; Tests 51869214815 **in progress** (full SQLite PHPUnit suite); MySQL 8.4 51869214731 **in progress** (migrations succeeded; full Laravel suite running). No full-suite pass is claimed yet.
- Next: verify current SQLite and MySQL suite results; complete exact-head Security Audit; continue remaining refund/settlement and branch/channel reconciliation gaps. Live provider connectivity, retention/legal decisions, isolated restore RPO/RTO and support/SLA remain owner-gated.
- No changes to main or development; no branch integration.



## Continuation — single-allocation cheque reconciliation replay — 2026-12-26

- Exact code/test HEAD: af69bad0ca7a51f547d1efc84d788c751c99c2ad.
- Confirmed that ChequeManagementService writes a settlement allocation even for a single-payment cheque. Initial matching therefore writes one bank-cheque reconciliation header and emits financial.bank.cheque_reconciled; it does not use the legacy direct bank-to-ledger event for this case.
- Fixed the previously over-restrictive replay allocation count lower bound from 2 to 1. All source evidence checks remain enforced.
- Adjusted the single-cheque retry regression to assert one immutable reconciliation header with allocation_count=1 and one financial.bank.cheque_reconciled Audit event.
- Implementation commit: 863e39a7b41e9cd9ac19095abec5bea330c56bc3; test commit: af69bad0ca7a51f547d1efc84d788c751c99c2ad.
- Exact-head CI: Security Audit 51870004854 SUCCESS; Tests 51870004951 pending (no job exposed yet); MySQL 8.4 51870005008 in progress (migrations running; suite and rollback/reapply pending). No full test or MySQL pass is claimed yet.
- Next: inspect exact-head CI and repair only reproduced failures, then continue remaining payment/settlement and branch/channel coverage. Owner-gated external provider, retention/legal, production restore RPO/RTO and support/SLA tasks remain explicitly out of scope until authorized/evidenced.
- No changes to main or development; development advanced through parallel work but was not modified or integrated by this mission.



## Continuation — customer refund settlement de-duplication guards — 2026-12-26

- Added regression coverage to `CommerceSettlementReconciliationTest` for one customer credit note/refund value being represented only once in Provider settlement evidence.
- A whole credit note already linked to one Provider refund line cannot be linked again from another batch/line.
- When a credit note has a separately recorded immutable cash refund, the same value cannot also be matched as a whole-credit-note refund.
- A specific immutable cash-refund record already linked to one Provider line cannot be linked again from another batch/line. Tests assert a single match row remains for each source record.
- Production service already enforced these rules; this commit makes the anti-double-count behavior explicit in feature tests.
- Test commit: `f6a831dbeb3516615732e4dc9cd08e460a0ad96c`.
- Exact-head CI: Tests `51870359980` pending; MySQL 8.4 `51870359982` queued; Security Audit `51870360024` queued at latest poll. No pass claimed.
- The previous exact code/test candidate `af69bad0` had Security Audit success; full SQLite and MySQL runs remained in progress and were superseded by this test-only push.
- Next: collect exact-head tests/MySQL/security evidence; then continue provider ingestion retry/concurrency and cross-branch settlement coverage. Live provider connectivity, retention/legal decisions, isolated restore RPO/RTO and support/SLA remain externally gated.
- No changes to `main` or `development`; no history integration.



## Continuation — exact decimal aggregation across purchasing, returns and cash shifts — 2026-12-26

- Replaced purchase receipt quantity `SUM()` decision paths (partial-receipt overrun and received-order status) with an ordered `Decimal::add` fold.
- Replaced purchase-return received-quantity aggregation with the same exact fold.
- Replaced cumulative sales-return order-discount and returned-item discount aggregations with exact decimal folds.
- Replaced cash-shift ledger movement SQL `SUM(CASE ...)` with ordered ledger-line retrieval and exact debit-add / credit-subtract Decimal accumulation.
- Replaced cumulative sale-return COGS SQL `SUM(amount)` with exact accumulation of stored journal-link amount strings.
- Tests: fractional partial purchase receipts `0.1000 + 0.2000 + 0.0001 = 0.3001` and fractional cash ledger movements resulting in expected shift balance `13.3000` / difference `-1.3000`.
- Implementation: `475c492b55fec2b1cdd5d18e4f8a53040b4dcb1c` (operations), `32d774ebafbf4daf9ef4694298821928530318f2` (finance COGS). Test: `33ec4cbbfc770738cd4e90f802551c8b3dded19d`.
- Exact-head CI: Tests `51870801112`, MySQL 8.4 `51870801100`, Security Audit `51870801105` pending at latest inspection. No pass claimed.
- Next: inspect the exact-head suite for precision, formatting, migration or provider regressions; then continue remaining sales-return COGS, purchase supplier credit/refund and cross-branch settlement edge cases.
- External provider connectivity, legal retention choices, production backup restore RPO/RTO and support/SLA remain owner/evidence-gated.
- No changes to `main` or `development`; no history integration.



## Continuation — partial purchase receipt and return quantity reconciliation — 2026-12-26

- Extended `test_partial_purchase_receipt_caps_use_exact_decimal_accumulation` to cover the return side as well as receiving:
  - Received the order in immutable rows `0.1000 + 0.2000 + 0.0001 = 0.3001`.
  - Returned the same source item in three separate operations `0.1000 + 0.2000 + 0.0001`.
  - Asserted cumulative returned quantity `0.3001`, exactly three return-item rows and zero remaining stock.
  - A fourth `0.0001` return is rejected with a quantity validation error.
- This exercises the exact aggregation of received receipt quantities while validating the cumulative purchase-return cap; no snapshot or receipt history is mutated.
- Test commit: `d3b67cd580b9623f7d4ccd6ad5df485577e10d96`.
- Exact-head CI: Tests `51870924233` pending; MySQL 8.4 `51870924213` pending; Security Audit `51870924209` in progress (Node setup at last poll). No result claimed yet.
- Previous exact code/test candidate `33ec4cbb`: Security Audit passed; Tests and MySQL suites were still in progress when superseded by this regression extension.
- Next: collect exact-head full SQLite and MySQL runs; repair only reproduced failures, then continue sales-return COGS and branch/channel settlement edge coverage.
- No changes to `main` or `development`; no history integration.



## Continuation — multiple partial sales returns and exact COGS cap — 2026-12-26

- Added `test_partial_sale_return_cogs_accumulates_exact_decimal_cost_across_returns`.
- Scenario: post a four-unit sale with immutable COGS `0.4000`; return one, then two, then one units across three separate return records.
- Asserts the three immutable `sale_return_cogs` links are exactly `0.1000`, `0.2000`, `0.1000`; their Decimal-folded total exactly equals the original `0.4000` COGS, returned quantity is `4.0000`, and stock returns to `4.0000`.
- This exercises the cumulative prior-return COGS calculation that now uses ordered Decimal accumulation rather than SQL `SUM()`.
- Test commit: `15df2bf413b3d91d43aa6eeba9690f23b8638435`.
- Exact-head CI: Tests `51871038439` pending; MySQL 8.4 `51871038359` in progress; Security Audit `51871038374` in progress at latest poll. No pass claimed.
- Next: collect full exact-head SQLite/MySQL/security results, then continue remaining refund / payout / bank reconciliation and cross-branch settlement cases.
- Live Provider connectivity, retention/legal decisions, isolated restore RPO/RTO and support/SLA remain owner/evidence-gated.
- No changes to `main` or `development`; no history integration.



## Continuation — branch-scoped commerce settlement import protection — 2026-12-26

- Added `test_branch_finance_manager_cannot_ingest_settlement_for_an_unassigned_bank_account`.
- Test fixture creates a branch-finance manager with `finance.manage` in the Workspace but an active branch membership only in branch A. The manager attempts to import a valid, balanced Provider settlement batch into a bank account belonging to branch B.
- Expected result is `AuthorizationException`; the test verifies the active branch membership remains correctly scoped and that no settlement batch, settlement line or `financial.commerce.settlement.imported` Audit event is written.
- This explicitly covers the account-branch check during evidence ingestion, not merely the overview read-permission gate.
- Test commit: `8e422a961eaf30f9f8748e7dcd521444bd276872`.
- Exact-head CI: Tests `51871290246` pending; MySQL 8.4 `51871290289` pending; Security Audit `51871290260` queued at latest inspection. No result claimed.
- Previous candidate `15df2bf`: Security Audit passed; Tests were cancelled by the follow-up commit; MySQL remained in progress, therefore no full-suite/MySQL pass is claimed.
- Next: collect exact-head tests/MySQL/security, then continue bank payout cross-account/reuse and settlement-line cross-branch negative coverage.
- No changes to `main` or `development`; no history integration.



## Continuation — cross-branch commerce settlement matching and payout rejection — 2026-12-26

- Added `test_branch_finance_manager_cannot_ingest_settlement_for_an_unassigned_bank_account`: a user with Workspace `manager`/finance.manage access, assigned only to branch A, cannot ingest a settlement for a branch B bank account. The request creates no batch, lines or import Audit event.
- Added `test_settlement_line_and_bank_payout_cannot_cross_account_branches`: an owner attempts to reconcile a branch-A provider batch to a sale in branch B and to a matching amount/reference bank row from branch B. Sale mapping is rejected by source warehouse branch and payout linking is rejected by exact financial-account identity. No line/bank match evidence or duplicate ledger posting is created; bank transaction remains unmatched.
- Production service already enforces these boundaries; these regressions make the cross-branch refusal contract explicit.
- Test commit: `97b66bc1c04836cb02df471bdd67866764d4b068`.
- Exact-head CI: Tests `51871380090` pending; MySQL 8.4 `51871380097` pending; Security Audit `51871380115` queued at latest inspection. No result claimed.
- Previous candidate `8e422a96`: Security Audit passed; Tests were cancelled and MySQL was still running when superseded.
- Next: collect exact-head tests/MySQL/security, then audit concurrent import idempotency and duplicate payout references without weakening immutable evidence or branch checks.
- No changes to `main` or `development`; no history integration.



## Continuation — commerce settlement idempotency scope and Provider reference uniqueness tests — 2026-12-26

- Extended the settlement ingestion idempotency regression to verify that the same idempotency key cannot be reused with a second bank account/branch; the account and branch fields are included in the canonical payload hash.
- Added a second negative assertion that a Provider settlement reference already present in the Workspace cannot be re-imported under a different idempotency key.
- The regression verifies the first immutable batch remains the sole batch after both failures.
- Production guards already existed; this commit makes their API contract explicit.
- Test commit: `343d65ddfaa9d3088f55e3bcd3801612dc67c915`.
- Exact-head CI: Tests `51871530959` pending; MySQL 8.4 `51871530940` pending; Security Audit `51871531028` queued at latest inspection. No result claimed.
- Previous candidate `97b66bc1`: Security Audit succeeded; Tests and MySQL remained in progress at last poll.
- Next: collect exact-head tests/MySQL/security, then audit remaining platform life-cycle and operational-readiness evidence without running destructive cleanup or production restore operations.
- No changes to `main` or `development`; no history integration.



## Continuation — concurrent Provider settlement import conflict recovery — 2026-12-26

- Added safe recovery for concurrent settlement imports racing on Workspace-scoped unique idempotency keys or Provider settlement references when requests lock different bank-account rows.
- Captures the normalized payload hash before insert; after a recognized unique-index violation, resolves the committed row in the same Tenant/Workspace:
  - Exact committed idempotency hash: returns the existing batch with `replayed=true`.
  - Same idempotency key with changed account/branch/payload: rejects with `idempotency_key`.
  - Same Provider and settlement reference under another key: rejects with `settlement_reference`.
  - Unrelated FK, connection, timeout or other SQL errors remain unmodified and are rethrown.
- Recognition is limited to MySQL duplicate-entry code, SQLite UNIQUE-constraint code/message, and PostgreSQL unique-violation code; generic integrity/foreign-key violations are not reclassified.
- Existing feature tests verify sequential exact replay, changed account/branch under one key and duplicate Provider reference under a new key. The race fallback itself has not yet been reproduced with a real concurrent two-connection feature test; it remains a CI/code-review item.
- Implementation commits: `634b9759a220f41ce2cd1e595095003b45b41886`, `36f7e3b51b6c9868801e11e71a6d65da15fc704c`, `78706941b267a3b4d4600b062626e0835bd2ee00`.
- Exact-head CI: Tests `51871935563` running full SQLite PHPUnit; MySQL 8.4 `51871935546` at dependency setup completed, migrations pending; Security Audit `51871935579` success. No complete suite pass claimed.
- Next: collect the exact-head full SQLite and MySQL/rollback results; then continue refund-to-provider settlement concurrency and platform operational-readiness evidence.
- No changes to `main` or `development`; no history integration.

## Continuation — exact procurement budget expense and commitment arithmetic — 2026-12-26

- Replaced the two SQL `SUM()` decision paths in `WorkspaceProcurementService::holdBudgetCommitment()` with exact Decimal accumulation.
- Actual expense uses ordered/chunked ledger lines: expense debits increase net actual; credit lines of reversals whose original entry is an expense reduce it.
- Commitments use ordered immutable rows; reconciled amount is selected only for reconciled rows with a reconciliation timestamp, while held/ordered rows use their current amount.
- Signed available balance is computed by `Decimal::subtractSigned`, retaining a negative remainder and correctly rejecting positive commitments when budget is already overrun.
- Extended `test_budget_commitment_uses_net_ledger_expenses_after_reversals`: separate expenses `0.1000` and `0.2000`; a `0.3001` commitment rejected against budget `0.6000`; reverse `0.1000`; accept `0.3001` and `0.0999` commitments exactly; reject an additional `0.0001`. The over-budget request stays Draft and receives no commitment row.
- Implementation: `bf287c57c75a4ba10c1cf6b481d43290daf41b20`, `9a37c2ca3fa377ed121af6e620420ce345908431`. Test refinements: `c369e779abe498c2bc5dd04f3c05ba2e87a25c0f`, `ff901624c99b45c47634144e11b9063c4000d332`.
- Exact final code/test SHA `ff901624` has no completed exact-head CI: its first test/MySQL/security workflows were cancelled by the subsequent push. Preceding SHA `9a37c2c`: Tests `51872474404` pending, MySQL `51872474417` running full Laravel suite, Security Audit `51872474352` passed. A fresh exact-HEAD full test/MySQL/security run is required; no pass is inferred from the preceding SHA.
- Next: verify CI for `ff901624`, fix only reproduced failures, then resume bank-account ledger-movement aggregation and platform readiness gaps. Backup/restore RPO/RTO, legal retention decisions and support/SLA remain evidence/owner-gated.
- No changes to `main` or `development`; no history integration.


## Continuation — exact bank account balance from payment/refund source rows — 2026-12-26

- Removed SQL `SUM(account_amount)` from the bank-ledger balance decision path. The five movement source classes are now projected as raw `amount`, `base_amount`, document `currency` and `account_currency`, scoped to the exact Tenant/Workspace/account/date/branch, then folded per journal/account key with Decimal.
- Sources include AP payments and reversals, AR payments and reversals, separately recorded customer credit-note refunds and reversals, immediate credit-note refunds and reversals, and supplier purchase-return refunds and reversals.
- Existing source precedence is preserved where a journal/account has multiple possible movement sources. Currency selection remains: use original amount when document currency equals account currency; otherwise use the stored base/account-currency amount.
- Added regression `test_bank_ledger_balance_sums_multiple_payment_rows_for_one_journal_with_exact_decimals`: two USD receivable payment source rows (`0.1000` and `0.2000`) tied to the same journal/account are accumulated as exactly USD `0.3000`. Against a USD `100.0000` opening balance the run records USD `99.7000` ledger balance and zero ledger difference for the statement's USD `-0.3000` movement.
- Implementation: `ae0d38ebae8cfe9d76ee810e664186b5d882aec4`, `cb0a1d76d41b41f16f0187393f61e7fbd2b5d652`, `70f916ed47727ceae79476488882d7b57c445781`; test: `38ecd4e7be4a16541e14155a9b46232813f07a66`.
- Exact-head CI: Tests `51873787342` in progress (dependency setup); MySQL 8.4 `51873787365` in progress (migrations); Security Audit `51873787312` passed. No full test-suite pass is claimed.
- Next: inspect the full SQLite and MySQL results, fix only reproduced failures, then resume the remaining customer/supplier settlement and platform operational-readiness evidence.
- Backup/restore RPO/RTO, legal retention choices and support/SLA remain owner/evidence-gated. No production restore or destructive cleanup was run.
- No changes to `main` or `development`; no history integration.


## Continuation — exact decimal analytics cash/bank balances — 2026-12-26

- Active branch: `feature/lenya-financial-commercial-platform`.
- Latest implementation/test HEAD: `3e267f421e387d307072c2a5a1261e190bcc73d3`.
- This tranche identified that the workspace financial analytics endpoint still had five SQL `SUM(account_amount)` source subqueries, even though the bank-period close path had already moved to exact Decimal folding. This could reintroduce SQLite floating-point residue in the dashboard balance.
- Replaced the analytics SQL aggregation joins with tenant/workspace/date/branch-scoped source-row reads and a shared exact Decimal fold keyed by journal entry + financial account. The implementation preserves source precedence (AP, AR, customer credit refunds, immediate credit-note refunds, supplier purchase-return refunds, then ledger-line fallback), reads original decimal columns, accounts for recorded reversal journals, and applies the same account-currency selection rule.
- The scoped raw movement reader uses a correlated ledger-line existence check to avoid materializing source rows unrelated to an actual cash/bank ledger line; it streams rows with a LazyCollection before folding the per-key decimal map.
- Extended `test_bank_ledger_balance_sums_multiple_payment_rows_for_one_journal_with_exact_decimals`: in addition to the closed bank reconciliation snapshot asserting `99.7000`, it now calls financial analytics and asserts that `bankBalances` reports the same exact `99.7000` account balance from the two source payment rows (`0.1000 + 0.2000`).
- Changed files in this tranche:
  - `app/Services/Financial/FinancialDocumentService.php`
  - `tests/Feature/Financial/BankReconciliationPeriodCloseTest.php`
  - This checkpoint.
- Commits: analytics exact-decimal implementation `f473ca4fa1ff1c67ba2e9388b3d42448b07f4dfd`; regression extension `3e267f421e387d307072c2a5a1261e190bcc73d3`.
- Static source review confirms no SQL `SUM(` remains in the `analytics()` method's bank-balance calculation. The change has not yet been executed locally; this runtime has no checked-out working tree or PHP/MySQL/SQLite toolchain.
- Exact-head GitHub Actions for `3e267f421e387d307072c2a5a1261e190bcc73d3` at latest poll:
  - Tests run `51943838543`: pending.
  - MySQL 8.4 run `51943838519`: in progress.
  - Security audit run `51943838573`: queued.
  No passing result is claimed.
- Current observed `development` HEAD: `ee725d29b6c7ec5c4555c88f5de0d0ab3bac111b`; current observed `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Current feature-vs-development comparison is still heavily diverged (feature 1541 ahead / 1379 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`). No rebase, merge, cherry-pick or PR was performed. Neither `development` nor `main` was changed.
- Overall mission estimate remains at the last documented 73%; it is not recomputed from this single tranche and is not a test/readiness percentage.
- Next: collect exact-head SQLite/MySQL/security results, repair only reproduced failures, then continue remaining customer/supplier settlement cross-module cases and platform-readiness evidence. Live provider connectivity, legal retention policy, production restore RPO/RTO and support/SLA remain evidence- or owner-gated.


## Continuation — database-level uniqueness for settlement refund sources — 2026-12-26

- Active branch: `feature/lenya-financial-commercial-platform`.
- Latest implementation/test HEAD at this checkpoint: `2d0f787f9502e8420a2abbe52a92365dd8bb3286`.
- Hardened immutable settlement matching against cross-batch races. Added migration `2026_12_26_000100_add_unique_commerce_settlement_refund_source_matches.php` with Workspace-scoped unique indexes for `credit_note_id` and `credit_note_refund_id` on `financial_commerce_settlement_line_matches`.
- Migration checks for pre-existing duplicate source evidence before adding indexes and fails safely with an explicit reconciliation message; it does not delete or rewrite historical evidence. Nullable source columns preserve multiple unrelated/sale matches.
- Extended both whole-credit-note and separate-refund-record settlement tests to attempt a raw second insert from a different batch/line and assert that the database rejects it, in addition to the service-level validation checks.
- Changed files:
  - `database/migrations/2026_12_26_000100_add_unique_commerce_settlement_refund_source_matches.php` (new)
  - `tests/Feature/Financial/CommerceSettlementReconciliationTest.php`
  - This checkpoint.
- Commits: migration `67c570b579ed4b147abbcfe0c9d2eb9993d10b97`; duplicate-source regressions `c58ef3fbad4c2701d4bd236db99256aed560d51f`; correction to fully qualified QueryException catches `2d0f787f9502e8420a2abbe52a92365dd8bb3286`.
- Exact-head GitHub Actions for `2d0f787f9502e8420a2abbe52a92365dd8bb3286` at latest poll:
  - Tests run `51944070750`: pending.
  - MySQL 8.4 run `51944070752`: in progress.
  - Security audit run `51944070766`: in progress.
  No passing result is claimed yet; the previous code/test candidate's workflows were superseded by these commits.
- Current observed `development` HEAD: `ee725d29b6c7ec5c4555c88f5de0d0ab3bac111b`; current observed `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature-vs-development comparison: diverged, feature 1547 ahead / 1379 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`, 300 changed files. No rebase, merge, cherry-pick or PR was performed. Neither `development` nor `main` was changed.
- Next: collect the exact-head SQLite/MySQL/security results, fix only reproduced failures, then continue the remaining cross-module supplier/customer settlement and operational-readiness evidence. External provider connectivity, legal retention choices, production backup restore RPO/RTO and support/SLA remain evidence- or owner-gated.


## Continuation — commerce settlement detail and financial reconciliation hardening — 2026-12-26

- Active branch: feature/lenya-financial-commercial-platform.
- Implementation HEAD before this checkpoint commit: 6c128888292eb96a0d73a7df9ba0ec7b68acfe2a.
- Delivered a business-Workspace settlement detail screen and show route. The service now returns tenant/workspace/branch-scoped sale, customer credit-note/refund, and bank payout candidates. Candidate matching uses source references, currencies, exact Decimal amount/remaining balance, branch scope and current match evidence; the UI exposes the matching actions only to users with manage permission.
- Added database uniqueness for settlement matching against immutable customer credit-note and separate refund-record sources. Migration refuses to proceed when historical duplicates exist; no existing financial evidence is rewritten or deleted.
- Reworked analytics bank/cash balances to use exact Decimal folding on raw payment/refund rows. Journal/account movement source amounts are applied once per journal/account group, avoiding the prior repeated application when a journal contains multiple lines.
- Added reversal source rows to analytics for immediate customer credit-note refunds. New EUR test evidence uses a USD-base Workspace at 1.1000 FX: balance is 6.5000 EUR after a 7.0000 receipt and 0.5000 immediate refund, then 7.0000 EUR after the credit-note reversal; this checks account-currency amounts rather than base-currency fallback.
- Replaced signed cash-shift outflow arithmetic with subtractSigned so valid negative movement totals do not throw Negative decimal result. Procurement budget actual expense accumulation now streams exact ledger rows rather than relying on chunkById over the joined query.
- Single-payment cheque settlement now persists the same immutable settlement allocation evidence as multi-document settlement. Bank matching and reversal accept a one-row allocation whose original event note is payment_id:N, while reversal retries return the existing reversal and do not duplicate compensation records.
- Security dependency: composer.lock upgrades nesbot/carbon from 3.15.2 to 3.17.0, addressing the previously observed Carbon vulnerability warnings. Security Audit passed on implementation HEAD 6c128888292eb96a0d73a7df9ba0ec7b68acfe2a.
- Settlement detail frontend route is included in the repository Oxfmt workflow; formatter completed successfully in the preceding workflow run. The detail page and list link remain part of the feature branch only.
- Files changed since checkpoint baseline 2d0f787:
  - .github/workflows/financial-commercial-frontend-format.yml
  - app/Http/Controllers/Workspaces/WorkspaceCommerceSettlementController.php
  - app/Services/Financial/ChequeManagementService.php
  - app/Services/Financial/FinancialDocumentService.php
  - app/Services/Financial/WorkspaceCommerceSettlementService.php
  - app/Services/Operations/SharedOperationsService.php
  - app/Services/Procurement/WorkspaceProcurementService.php
  - composer.lock
  - database/migrations/2026_12_26_000100_add_unique_commerce_settlement_refund_source_matches.php
  - resources/js/pages/workspaces/integrations/settlement-detail.tsx (new)
  - resources/js/pages/workspaces/integrations/settlements.tsx
  - routes/integration-health.php
  - tests/Feature/Financial/BankReconciliationPeriodCloseTest.php
  - tests/Feature/Financial/ChequeManagementTest.php
  - tests/Feature/Financial/CommerceSettlementReconciliationTest.php
  - tests/Feature/Operations/SharedOperationsServiceTest.php
- Exact-head GitHub Actions for implementation HEAD 6c128888292eb96a0d73a7df9ba0ec7b68acfe2a at latest poll:
  - Security Audit run 51947956341: success.
  - SQLite quality/tests run 51947956194: in progress; PHP dependency installation had completed and full PHPUnit was pending at the previous poll.
  - MySQL 8.4 run 51947956220: in progress; PHP setup was underway at the previous poll.
  No complete SQLite or MySQL suite pass is claimed.
- Current observed development HEAD: aca8d4fd747254aec4c3be0e743e2958db087b67. Current observed main HEAD: 0339f608ea3055254128e7008210a1311838a14d. Neither branch was changed by this work.
- Feature-vs-development comparison is diverged: feature 1,567 commits ahead and 1,385 behind, merge base abdd55484c8502d63508554e6a93f324cce50d04, API compare reports 300 changed files. No rebase, merge, cherry-pick or PR was performed. No promotion was attempted.
- Mission progress estimate is approximately 78%, up from the previous documented 73%; this is a scope estimate, not a test pass rate or merge-readiness claim.
- Next: collect the exact final SQLite/MySQL/rollback results for the latest checkpoint HEAD; fix only reproducible failures. Continue remaining supplier/customer settlement edge cases and platform operational-readiness evidence. External provider connectivity requires real credentials; legal retention decisions, production restore RPO/RTO and support/SLA remain owner/evidence-gated.


## Continuation — CI regression triage and expense recognition — 2026-12-26

- Starting checkpoint HEAD: `8169cab22ead2d89e23403dfdd409a7d63d09d6b`; starting code/test tree: `6c128888292eb96a0d73a7df9ba0ec7b68acfe2a`.
- Exact-head CI reviewed: SQLite failed with 8 failures (2,126 tests, 25,377 assertions); MySQL 8.4 failed with 6 failures (2,117 passed, 3 skipped); Security Audit passed. MySQL schema migrations and migration rollback/reapply succeeded.
- Fixed the procurement actual-expense query to include ordinary generic journal entries when their ledger line is tagged with an expense category. Valid reversal credits reduce the accumulated actual by exact signed Decimal arithmetic. Removed the incorrect reliance on the journal entry's generic type being `expense`.
- Corrected tests: imported positive deposit CSV amount is asserted as positive; single cheque-bank match is asserted through the immutable reconciliation header and item/allocation evidence (bank row has no direct matched-ledger pointer for this allocation-backed path).
- Remaining analytics failures are explicitly open: FX bank balance 5.4000/6.0000; customer-credit refund balance 4.4000/2.2000; initial sale-return refund balance 0.0000/1.0000; supplier purchase-return refund balance 3.0000/2.0000; customer credit-note reversal balance 6.6000/6.5000. Do not mark the branch integration-ready until these are traced and cross-engine tests pass.
- Current branch head before commit: `8169cab22ead2d89e23403dfdd409a7d63d09d6b`. `main` and `development` remain untouched; no merge/rebase/cherry-pick/PR.
- Next: obtain exact-head CI for this patch, then correct the remaining account-currency movement evidence and re-run complete SQLite/MySQL suites, migration rollback/reapply, frontend build/contracts, and security audit.


## Continuation — regression evidence diagnostics — 2026-12-26

- Starting HEAD: `1e7b285e8b75eb0777225790e519cf58714d202d`.
- SQLite CI on that HEAD: 2,126 tests / 25,383 assertions / 7 failures / 22 skipped. Cheque evidence tests pass; positive CSV import assertion passes, but the analytics balance assertion now fails (100.3000 expected, 102.0000 actual).
- Security audit passed. MySQL full suite remains in progress; migrations succeeded.
- Added temporary test-only stderr diagnostics for bank analytics source rows, foreign-currency payment mappings, customer credit refunds/reversals and procurement expense lines. These are fixture-only and will be removed after root-cause analysis; they are not production logging.
- Do not interpret the branch as merge-ready. Five analytics mismatches and budget recognition still need exact source-row diagnosis and complete cross-engine verification.
- `main` and `development` remain untouched; no merge/rebase/cherry-pick/PR.


## Continuation — decimal analytics tracing and test precision — 2026-12-26

- Starting HEAD: `2bfe5c758048a6a8801ad246a8fcd7b73337fc63`.
- SQLite suite: 2,126 tests / 25,383 assertions / 7 failures / 22 skipped. Exact budget diagnostics showed the fixture used IRR with precision 0 while expecting fractional four-decimal costs. The fixture now switches to USD precision 2 so it exercises the intended budget boundary.
- Added test-gated analytics trace output for the six remaining balance regressions, capturing exact source maps and per-journal/account fold values. The trace is inactive unless the affected tests explicitly set the environment flag and will be removed after diagnosis.
- Security audit passed; MySQL 8.4 full suite is still in progress.
- Outstanding balance mismatches at prior HEAD: 100.3000/102.0000, 6.0000/5.4000, 2.2000/4.4000, 1.0000/0.0000, 2.0000/3.0000, and 6.5000/6.6000.
- No integration readiness claim. `main` and `development` untouched; no merge/rebase/cherry-pick/PR.


## Continuation — bank movement join collision fix — 2026-12-26

- Starting HEAD: `d543a07abfd43921aa4562252a8552e5ece45f73`. SQLite suite: 2,126 tests / 25,390 assertions / 6 failures, all six in bank/cash balance analytics. The procurement budget test was cleared by setting its fixture currency to USD precision 2 (its fractional expense scenario had previously been rounded to zero by IRR precision 0).
- Root cause: `ledger_entries` has `amount` and `currency` columns. The workspace-scoped source movement reader joined it to payment/refund source rows but returned default `SELECT *`; duplicate field names shadowed the original source amount/currency. That caused incorrect FX conversion and substituted journal aggregate amounts for the immutable payment/refund values.
- Fixed by explicitly selecting only `movement_rows.*` field equivalents needed by the movement map: tenant/workspace, journal/account IDs, document/account currency, source amount and base amount. Removed temporary tracing from the service and tests; existing end-to-end regression assertions are retained.
- Prior MySQL 8.4 full suite was still in progress at last observation after successful migrations; no completed MySQL result is claimed. This commit requires a fresh full SQLite/MySQL/security run and migration rollback/reapply validation.
- Not integration-ready. No merge, rebase, cherry-pick or PR. `main` and `development` remain untouched.


## Continuation — final analytics regression fixture alignment — 2026-12-26

- Exact-head SQLite CI for `d05e997c513527af7f320a25b7203e1865592b01`: 2,126 tests / 25,485 assertions / 1 failure / 22 skipped. The single failing test was the customer-credit-note reversal scenario.
- Its target sale fixture used USD even though the source reversed credit note was EUR. Currency validation correctly ran before the reversed-note check, so the test was asserting the wrong validation path. Updated the target sale fixture to EUR to reach and assert the intended `credit_note_id` reversal guard. Production logic unchanged.
- All six previously failing bank/cash analytics regressions now pass after the movement-source column collision fix. Security audit passed. MySQL 8.4 suite for the previous HEAD was still running after migrations succeeded; no MySQL pass claimed.
- Next: exact-head SQLite/MySQL/security and migration rollback/reapply, then frontend contract/type/build checks and remaining concurrency validation. Not merge-ready until those complete.


## Continuation — platform background queue observability — 2026-12-26

- Added aggregate platform-admin visibility for the database queue: ready jobs, ready jobs waiting over 15 minutes, reserved jobs, delayed jobs, failed-job total, and failures in the last 24 hours.
- Only counts and a last-failure timestamp are returned. Job payloads, exception bodies, UUIDs, job IDs and tenant details are never selected. Redis/other external queue drivers return null for database backlog metrics rather than a misleading zero.
- Added service/controller/UI support and tests for queue-state boundaries and sensitive-field omission. No queue work was dispatched/retried, no failed jobs were deleted, and no scheduler configuration was changed.
- Validation pending on the resulting branch HEAD; no merge-readiness claim. main/development remain untouched.


## Continuation — queue dashboard imports and test formatter — 2026-12-26

- Fixed the changed-file style gate by importing Symfony HttpException once and replacing the two fully-qualified catches in SharedOperationsServiceTest.
- Added the Clock3 icon import required by the database queue metrics cards.
- Fresh CI on the resulting HEAD is required for SQLite/MySQL, static quality, frontend contracts/build and security audit. No passing result is carried forward from an earlier HEAD.
- main and development remain untouched; no merge/rebase/cherry-pick/PR.


## Continuation — whitespace-only PHP format follow-up — 2026-12-26

- Starting HEAD: `f6186d584ae227a3472fde50906b13f5f7271069`. Symfony HttpException imports/catches were corrected in the preceding commit; the remaining formatter diff was limited to two extra blank-line gaps between tests.
- Removed the two triple-blank gaps in `tests/Feature/Operations/SharedOperationsServiceTest.php`; no behavior or assertions changed.
- Parent HEAD's frontend-format and Security Audit jobs succeeded, but SQLite and MySQL jobs were cancelled after another concurrent commit. The resulting latest HEAD must receive fresh complete SQLite/MySQL/static/frontend/security validation.
- Not integration-ready. No merge/rebase/cherry-pick/PR; `main` and `development` untouched.


## Continuation — procurement budget concurrency regression — 2026-12-26

- Starting HEAD: `dea8f3928c805f75234b991fc0ca650f20bc949e`. The branch already serializes procurement submission through the locked Workspace row and locks the shared budget while computing held commitments. Added an independent-process MySQL regression to prove the invariant under contention.
- Two distinct drafts are submitted simultaneously against a shared 100-unit budget, each requesting 60. Exactly one worker should succeed and hold one 60-unit commitment; the other must receive the explicit `budget_id` rejection and stay in draft. Test also checks the held total and request states.
- Added a dedicated `procurement-submit` scenario to `tests/Support/OperationsMutationWorker.php`; unexpected validation errors are treated as failures, not expected conflicts.
- This is test-only coverage; no production budget/ledger behavior changed. Exact-head full SQLite/MySQL 8.4 and all other CI checks are pending.
- Not integration-ready. Protected branches untouched; no merge/rebase/cherry-pick/PR.


## Continuation — procurement concurrency fixture closure correction — 2026-12-26

- Starting HEAD: `6996463f130d96bdb38e534ae6bb758f93391bf6`.
- Corrected the new concurrency test's local draft-builder from a static arrow to a capturing arrow; it needs the test fixture's Workspace, actor, budget and product identifiers. This is a test-only fix, with no production behavior change.
- The new concurrency test and worker scenario still require exact-head MySQL validation. No test result is claimed for this test until CI completes.
- Not integration-ready. Protected branches untouched; no merge/rebase/cherry-pick/PR.


## Continuation — static quality cleanup — 2026-12-26

- Exact-head CI for `b029ab4579651f38d66dc96a5b24bb10c690f343`: full SQLite PHPUnit passed **2,129 tests / 25,511 assertions / 23 skipped**; purchase-receipt integrity passed; workflow regression passed; SQLite migration rollback/reapply passed; Security Audit passed.
- Static quality failed only because `CloseFinancialAccountingPeriod` was imported but unused in `tests/Feature/Operations/OperationsConcurrencyTest.php`. Removed that single unused import; concurrency assertions and production source are unchanged.
- MySQL 8.4 migrations passed; the complete MySQL Laravel suite was still active and no final MySQL result is claimed. The procurement concurrency test is part of that MySQL-only suite.
- Next: exact-head SQLite/MySQL/security after format cleanup, inspect the new concurrency regression, verify MySQL rollback/reapply and frontend contracts/build. Not merge-ready until all checks pass and divergence is reviewed.
- Protected branches untouched; no merge/rebase/cherry-pick/PR.


## Continuation — configured queue backend metrics correctness — 2026-12-26

- Queue observability now follows the configured database queue connection/table and failed-job database/table rather than assuming `jobs` and `failed_jobs` on the default connection.
- Added safe queue table-name validation and schema/required-column checks; unsupported external queue/failed-job drivers report unavailable rather than a false zero.
- Added a regression using custom queue and failed-job table names, configured SQLite connection, and payload/exception privacy assertions.
- Prior HEAD `0aea9fb2` passed SQLite full tests (2,129 / 25,511 assertions / 23 skipped), integrity, workflow regression, SQLite migration rollback/reapply, static quality, OpenAPI, frontend contracts/build and Security Audit. MySQL 8.4 suite remains in progress; no completion claim.
- Exact-head revalidation remains pending. Protected branches unchanged; no merge/rebase/cherry-pick/PR.


## Continuation — fail-closed invalid queue connection handling — 2026-12-26

- Queue and failed-job telemetry now validate configured DB connection names before creating a schema/query connection. Unknown connection names and query/schema failures are isolated to the optional metric and return unavailable/null values rather than causing the platform-admin dashboard to fail.
- Custom connection/table support and identifier validation remain in place. Added a test for unavailable queue and failed-job connections.
- Exact-head CI is pending for this commit. No production queue messages were read beyond aggregate count queries; no dispatch/retry/delete action occurred.
- No changes to main/development; no merge/rebase/cherry-pick/PR.


## Continuation — non-negative physical cash shift balances — 2026-12-26

- `openShift` now rejects negative opening float amounts; `closeShift` rejects negative physical closing counts. Zero remains valid. No rounding behavior was changed, and rejected operations leave the shift state unchanged.
- Added feature coverage for negative opening/no row creation, negative closing/shift remains open, and zero-balance close success.
- Prior exact-code HEAD `ad2ee2e4`: Security Audit successful; SQLite PHPUnit was running; MySQL 8.4 initial migrations succeeded and its full Laravel suite was running. Those in-flight runs are superseded by this code commit; fresh CI on this exact HEAD is required.
- No changes to `main` or `development`; no merge/rebase/cherry-pick/PR.

## Continuation — exact decimal financial report aggregation — 2026-12-26

- Starting implementation HEAD verified from the branch checkpoint: `ad2ee2e4e94b43c26bf18d3f285815ca79dd3461`.
- Updated `app/Services/Financial/BuildFinancialReport.php`: the legacy income/expense summary now reads raw DECIMAL amount strings and folds them with the shared `Decimal` helper instead of depending on SQL `SUM()` coercion. Currency grouping, tenant/workspace scope, branch/date filters and reversal semantics are preserved; net totals are calculated with signed Decimal subtraction.
- Added `test_report_folds_fractional_amounts_without_driver_float_drift` in `tests/Feature/Financial/FinancialReportTest.php`, asserting exact `0.1000 + 0.2000 = 0.3000`.
- Commits: `7ebb52e2b112d94911cb095e67ee2933fe2e4ab8` (implementation), `76bdbd93660d598f51bfbef834457da5d0c9ecc5` (regression test).
- No local PHP runtime is available in this GitHub-only execution environment; the new test has not been run locally. Exact-HEAD SQLite/MySQL CI must be checked after this commit. No test pass is claimed.
- Current observed development HEAD at the preceding compare: `44f4e5497835ca1988d66edef4dbea1db6753432`; current main remains `0339f608ea3055254128e7008210a1311838a14d`.
- The preceding exact-HEAD Security Audit passed, but SQLite and MySQL jobs were cancelled; MySQL initial migrations passed and rollback/reapply step failed after cancellation. Re-run all checks on the latest HEAD.
- Branch remains heavily diverged from development; do not merge/rebase/cherry-pick or create a PR without explicit approval. `main` and `development` remain untouched.
- Next: extend raw-row Decimal folding to base-currency summary and category/journal account reports, add fractional regression coverage, then proceed to personal monthly and period-close snapshots. After implementation, run full cross-engine tests and review divergence.

## Continuation — category report exact Decimal folding — 2026-12-26

- Extended `BuildFinancialReport` category aggregation to fetch raw ledger-line amounts and fold them with `Decimal::add` / `Decimal::subtractSigned` in PHP. Existing category type, journal/reversal side rules, currency grouping, branch/date filters and tenant/workspace constraints are preserved.
- Extended the fractional regression to assert both summary and category totals are exactly `0.3000` for `0.1000 + 0.2000`.
- Additional commits: `d946a0566182497919e5d0edc3ffa6a53866a7f7` (category folding), `0eeb6834d1cdb632e44a2967ed7b1be1dc77cb4e` (category assertion).
- No CI runs were returned for the preceding checkpoint-only commit; exact-head CI results are not yet available for these code changes. No local PHP runtime is available here, so no local test pass is claimed.
- Current comparison against development: `1589` ahead / `1463` behind, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Current observed development HEAD: `44f4e5497835ca1988d66edef4dbea1db6753432`. Main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Next: migrate base-currency and journal-account report folds away from SQL aggregates, then personal monthly and period-close snapshots; run exact-head CI and full integration checks before any merge-readiness decision.

## Continuation — exact Decimal aggregation for journal and base-currency reports — 2026-12-26

- Re-verified the live feature branch before editing. The branch had continued moving independently since the previous checkpoint; the report service and period-close services were read from the current branch tip, not assumed from the earlier local checkpoint.
- Reworked journal-account report aggregation to fetch individual ledger-line DECIMAL strings and fold them with the shared Decimal helper according to each account's normal side. Reversal journal lines retain their naturally reversed debit/credit side semantics.
- Reworked base-currency report aggregation to fold immutable transaction/FX snapshot values in PHP. Missing-conversion and assumed-base-currency counters are preserved; legacy foreign-currency entries without a historical snapshot remain excluded from converted totals. Journal account balances are added to the base-currency totals.
- Extended the fractional regression to verify exact `0.1000 + 0.2000 = 0.3000` for legacy summary, category, base-currency summary and journal-account totals, and the combined legacy+journal total.
- Commits in this continuation: `02e2f70c582baccb2fd820fafc3ae2e25cf370f9`, `098d611784d115211cf622050fc84f6e8a356cc6`, `559d22db7c727d2f669582fda58b355d4ce8f5f4`, `34501e5914a4d2b875e8d07e39d6fde127fbd78b`, `89dfaf20670acb649cfc2c6dd43676592ccd48f2`.
- Tests have been added/extended but not executed locally in this GitHub-only environment. Exact-head CI is required; no test pass is claimed yet.
- Current compare against development: `1595` ahead / `1475` behind, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Observed development HEAD: `5fcdf5beea64800ebc333c1337f0152ed5d8afce`. Main remains untouched.
- Next: inspect and strengthen period-close snapshot integrity/coverage, run exact-head SQLite/MySQL/security CI, and continue remaining financial/commercial integration gaps. No merge, rebase, cherry-pick or PR without explicit authorization.

## Continuation — exact-decimal accounting-period closure — 2026-12-26

- Replaced period-close SQL `SUM()` validation and snapshot totals with raw ledger-line retrieval and exact `Decimal` folding per entry and currency. Every entry must contain at least two valid positive debit/credit lines and balance exactly before a closure can be recorded.
- The period snapshot still records immutable per-currency entry/line counts and debit/credit totals; the existing SHA-256 integrity hash, idempotency, overlap prevention, audit event and backdated-posting guards remain in place.
- Extended the closure regression with three fractional entries (`0.1000`, `0.2000`, `0.3000`) and exact expected per-currency totals `0.6000`, including exact entry/line counts.
- Commits: `1f0817567da81b81c4fefbdd34a4b843a9edd628` (exact close validation/snapshot fold), `0e62c4034d8417e11be3e7da7a48291c4663ea58` (fractional snapshot regression).
- Local PHPUnit is unavailable in this GitHub-only runtime. CI from prior exact HEAD `89dfaf20670acb649cfc2c6dd43676592ccd48f2` had tests pending, MySQL initializing containers, and Security Audit in progress; these runs do not validate the later period-close changes. Fresh exact-HEAD CI is required.
- Current compare against development: `1598` ahead / `1475` behind, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Observed development HEAD: `5fcdf5beea64800ebc333c1337f0152ed5d8afce`.
- Next: verify current workflow results and close any remaining financial/commercial integration gaps. Do not merge/rebase/cherry-pick or create a PR without explicit authorization; keep main/development untouched.

## Continuation — exact bank reconciliation assistant summary — 2026-12-26

- Replaced the remaining `SUM(ABS(amount))` in the privacy-preserving assistant bank-reconciliation overview with raw amount retrieval and exact Decimal absolute-value folding per currency. The aggregate response shape and privacy boundary are unchanged; no transaction descriptions, IDs or references are exposed.
- Commit: `5b63a60681a1e4681e50d25935872ef7e66b1614`.
- Exact-HEAD CI runs for this commit: Tests `51981843308` pending; MySQL `51981843303` queued; Security Audit `51981843298` in progress. No pass is claimed.
- Local PHP/PHPUnit/MySQL execution is unavailable in this GitHub-only environment.
- Current comparison against development: `1600` ahead / `1475` behind, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Observed development HEAD: `5fcdf5beea64800ebc333c1337f0152ed5d8afce`.
- Next: wait for exact-HEAD CI and continue remaining provider/platform tasks only where they can be completed without external credentials or owner/legal policy decisions. Do not merge/rebase/cherry-pick/create PR without explicit approval.

## Continuation — streaming ledger rows during period close — 2026-12-26

- Period-close validation/snapshot folding now streams ordered raw ledger rows with the query cursor rather than materializing every line in memory. Per-entry exact balance checks and per-currency totals remain unchanged, reducing peak memory use for large accounting periods.
- Commit: `7bb30c85808ba1d1ee03ac86f0e804c70a9a7af2`.
- Exact-HEAD CI: tests `51981843308` pending; MySQL `51981843303` still initializing containers at last inspection; Security Audit `51981843298` passed. Those runs predate this streaming commit and do not validate it. Fresh CI is required.
- Local PHP/PHPUnit/MySQL is unavailable in this GitHub-only environment.
- Current comparison: `1602` ahead / `1475` behind `diverged`; observed development HEAD `5fcdf5beea64800ebc333c1337f0152ed5d8afce`. Main remains untouched.
- Remaining owner-gated items: approved statutory/accounting policies, genuine provider sandbox credentials and production restore/RPO/RTO plus legal retention/support decisions. Do not mark the mission fully complete until implementation and verifiable validation are complete; no merge/rebase/cherry-pick/PR without explicit approval.

## Continuation verification — 2026-12-26 (latest)

- Verified feature branch ref: `2357e0326d94a06204e2443fd8be9f6f353d163c` (checkpoint-only commit; parent/code HEAD: `7bb30c85808ba1d1ee03ac86f0e804c70a9a7af2`).
- Verified current `development` ref: `5fcdf5beea64800ebc333c1337f0152ed5d8afce`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Fresh comparison: feature is **1,603 commits ahead / 1,475 behind**, status `diverged`, 300 changed files, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No branch synchronization or merge was attempted.
- Exact code-HEAD CI for `7bb30c85`: Security Audit **success** (run `51981978858`); SQLite suite run `51981978813` still **in progress** at full PHPUnit suite; MySQL 8.4 run `51981978839` still **in progress** at full Laravel suite after successful environment setup, dependency installation and initial migrations. Migration rollback/reapply and frontend/static checks are still pending in those workflows. No full test pass is claimed.
- The current branch tip is a documentation checkpoint; no workflow run is attached to `2357e032`. The implementation under validation remains `7bb30c85`.
- Source inspection reconfirmed that commerce settlement import/matching is implemented in `WorkspaceCommerceSettlementService`; current tests cover exact payout amount/reference/account/currency matching, source-order matching, immutable idempotent imports and branch authorization. The broader cash/POS, supplier refund and channel reconciliation matrix remains open as recorded above.
- Runtime limitation remains: repository GitHub operations only; no local PHP/Composer/PHPUnit/MySQL/Node/browser runtime. Do not mark tests passed without completed CI evidence.
- Next implementation focus: complete cross-module commercial reconciliation assertions for cash/POS, supplier refund and settlement-to-ledger consistency, then review only reproduced CI failures. Keep `main` and `development` untouched; no PR, rebase, cherry-pick or merge without explicit approval.

## CI regression follow-up — 2026-12-26

- Exact-head SQLite suite for implementation commit `7bb30c85808ba1d1ee03ac86f0e804c70a9a7af2` completed with 2,133 tests, 25,542 assertions, 23 skipped and one test error. The only reported error was in the newly added `FinancialReportTest::test_report_folds_fractional_amounts_without_driver_float_drift`: the test reused `$category` for the report-array row and later called model method `getKey()` on that array (line 144).
- Corrected the test fixture by preserving the model ID as `$categoryId` and using a distinct `$categoryReport` variable. No production service code was changed in this fix.
- Fix commit: `867827b36d71685532e9aef251d1bb50cb7e52e2`.
- Fresh push workflows were not yet visible when this checkpoint was written. Recheck exact-head CI before claiming the regression is resolved. MySQL 8.4 run `51981978839` was still running at its full Laravel suite; initial MySQL migrations had succeeded. Security Audit `51981978858` succeeded.
- No local PHP/PHPUnit/MySQL runtime is available here. Do not claim test pass until fresh SQLite and MySQL runs finish successfully.
- Next: verify CI for `867827b3`, then address any remaining reproduced failure. Keep all work on this feature branch; do not merge, rebase, cherry-pick or create a PR without explicit permission. `development` and `main` remain untouched.

## CI failure analysis and corrective commits — 2026-12-26

- Inspected full logs for SQLite test run `51981978813`: 2,133 tests / 25,542 assertions / 23 skipped; one error was caused by the new fractional-report test shadowing its `FinancialCategory` model with an array. Fixed by retaining `$categoryId` and using `$categoryReport` for the report result. Commit: `867827b36d71685532e9aef251d1bb50cb7e52e2`.
- Inspected MySQL 8.4 run `51981978839`: initial migrations succeeded; the full Laravel suite was later cancelled after the concurrent quality workflow failed. The rollback/reapply step then exposed a real migration defect: MySQL error 1553 because the unique index `fin_com_settle_refund_record_uq` also served as the supporting index for the composite refund foreign key.
- Fixed migration `2026_12_26_000100_add_unique_commerce_settlement_refund_source_matches.php`: rollback now creates a temporary non-unique composite FK support index before dropping the unique index; migrate-up removes that temporary index after restoring the unique guard. This supports repeated rollback/reapply cycles without leaving duplicate indexes. Commit: `58f6ccdfea8bf401ad017de6d665175c2d6f7831`.
- Latest code changes on branch: test fixture fix `867827b3`, MySQL migration rollback fix `58f6ccdf`. Documentation checkpoint is updated separately.
- Fresh exact-head workflow runs for `58f6ccdf` were not yet visible at inspection time. Recheck them; neither correction is marked validated until CI completes. Previous Security Audit `51981978858` succeeded, but its head predates these fixes.
- Current compare against live `development`: `1607` ahead / `1476` behind, status `diverged`, 300 changed files. No synchronization was attempted. Main and development remain untouched.
- Next: verify fresh CI; if migration rollback/reapply still fails, inspect the new logs and correct the exact failure. Then continue the remaining commercial reconciliation coverage. No merge, rebase, cherry-pick or PR without explicit approval.

## Latest branch and CI poll — 2026-12-26

- Latest implementation commit under validation: `58f6ccdfea8bf401ad017de6d665175c2d6f7831`; latest checkpoint/code-branch tip before this note: `6f8e831c6ecc1a3cb3027bb647eac01549db3a38`.
- Fresh exact-implementation-head workflows: Security Audit `51982934958` **success**; Tests `51982935254` **pending / runner not yet assigned**; MySQL 8.4 `51982934964` **in progress but runner had not yet begun migration setup** at latest poll. No suite or migration rollback pass is claimed.
- Live `development` advanced to `7d01396d1d35f17e5bd5dbb640165c14df31f57e`. Current compare: feature `1608` ahead / `1476` behind, `diverged`, 300 changed files. No synchronization or merge performed.
- Continue waiting for the fresh exact-head checks and inspect their logs. The earlier SQLite fixture error and MySQL rollback index defect are corrected in the branch but not yet CI-verified.


## Continuation — MySQL concurrency and queue-test fixes — 2026-12-26

- Verified implementation branch: `feature/lenya-financial-commercial-platform`; latest code commit under validation: `ad8eb19eb3bd1272e875cac25b644725a04c3718`.
- Corrected the MySQL procurement budget race in `app/Services/Procurement/WorkspaceProcurementService.php`. The service already locks the shared `financial_budgets` row before checking commitments. Under InnoDB REPEATABLE READ, the later plain commitment scan could still read an older transaction snapshot established during stock refresh. The commitment scan now uses `lockForUpdate()` as a current read after the budget lock, so a waiter sees the previously committed reservation before checking the remaining budget.
- Corrected the custom queue metrics regression fixture in `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`. It now switches the dedicated SQLite connection to `:memory:` and purges the cached connection before creating its custom tables. This isolates the test from the MySQL CI environment's `DB_DATABASE=lenya`.
- Commits: `e86657b96eabff2bc951fe9e105ff13544f089f2` (current-read locking fix); `ad8eb19eb3bd1272e875cac25b644725a04c3718` (SQLite test isolation).
- Previous MySQL 8.4 run `51982934964` on code commit `58f6ccdfea8b` had two reproduced failures: concurrent procurement submissions both succeeded against a shared budget, and the custom SQLite queue metrics test inherited the MySQL database name. The migration rollback/reapply step in that run succeeded.
- Exact-head security audit for `ad8eb19`: **success** (run `52010022800`; a second duplicate audit run `52010018296` also succeeded).
- Exact-head MySQL 8.4 run `52010018316`: initial migrations succeeded; the complete Laravel suite was still running at the last poll. Migration rollback/reapply had not run yet. No MySQL pass is claimed.
- Exact-head SQLite/full quality workflow `52010018373`: pending at the last poll. An older full quality run `52010013788` for `e86657b` was in progress but does not validate the queue fixture fix in `ad8eb19`.
- Current observed `development` HEAD: `9ecb3524429eb27f8c1d07bc9c8f6eaaef0c6921`; current `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`. Neither protected branch was modified.
- Current compare against `development`: **1,611 commits ahead / 1,480 behind**, status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`; GitHub comparison exposes 300 changed files. No rebase, merge, cherry-pick or force-push was attempted.
- Existing PR `#180` is open and targets `main` (not `development`). It was not edited, retargeted, closed or merged. Its current reported mergeability is not evidence that it is the requested safe integration path.
- Conservative implementation estimates remain Financial **97%**, Commercial **68%**, Integrations **92%**, Platform **42%**, Overall **75%**. These are engineering estimates, not test coverage or production/merge readiness.
- Remaining external/owner gates include official and applicable tax protocol/rulebook/test-vector approval, actual provider Sandbox credentials and live verification, customer HSM/KMS integration, approved retention/legal policy, real production backup/restore evidence with RPO/RTO, and support/SLA decisions. Do not invent tax or provider rules, or mark mocked/local checks as external conformance.
- Runtime limitation: no checked-out local application, PHP/Composer/PHPUnit/MySQL/Node or browser runtime is available in this session. Validation evidence must come from completed GitHub Actions or a separately run local handoff.
- Next: collect exact-head MySQL and SQLite/quality results, including the migration rollback/reapply step; fix only any newly reproduced failure; refresh Git comparison and report the existing PR target as an owner decision. Keep `main` and `development` untouched; no merge or PR-target mutation without explicit permission.


## Continuation — isolated queue metrics test and mixed-settlement arithmetic — 2026-12-26

- Current implementation branch: `feature/lenya-financial-commercial-platform`; verified code/test HEAD at this checkpoint: `20dda4e894f6f7d8880e279c7c7b432790d4b887`.
- The MySQL 8.4 full Laravel run for `ad8eb19eb3bd` completed successfully (run `52010018316`): **2,130 passed, 3 skipped, 24,958 assertions**. The concurrent procurement budget overcommit regression passed. The initial migrations and rollback/reapply of the latest three migrations also passed.
- The SQLite full suite for `ad8eb19` exposed a test-fixture regression (run `52010018373`): purging the default `sqlite` connection during an active `RefreshDatabase` transaction detached the managed PDO and caused 528 downstream transaction errors. This was a fixture issue, not 528 independent application failures.
- The first follow-up commit `bdb0767f39a3` removed the unsafe purge but left the fixture bound to the generic `sqlite` connection. It was superseded by `5e15e9a0a9ce`, which uses a dedicated `queue_metrics_test` in-memory SQLite connection for schema creation, queue configuration and inserts. The default `sqlite` connection is no longer purged or mutated.
- Formatting fixes in `app/Services/Procurement/WorkspaceProcurementService.php` are in `71c340922345`: Pint-required blank lines before the two budget-commitment returns and the line-list PHPDoc moved to `normalizeLines()`. The MySQL current-read locking logic remains unchanged.
- Mixed commercial settlement regression added in `20dda4e894f6`: six line types/entries (sale after discount, refund, chargeback, fee, positive adjustment and negative adjustment) must net to exactly `5.8000`; stored batch totals and each signed line are asserted with four-decimal precision; importing settlement evidence must not add another ledger entry.
- Exact-head security audits for `71c3409` and `20dda4e` succeeded (runs `52011534912` and `52011787992`; duplicate run `52011784428` also succeeded).
- Exact-head MySQL run `52011784430` for `20dda4e` was in progress at checkpoint time, after runner initialization/checkout/setup and during PHP dependency installation or MySQL migration setup. Do not mark the suite or rollback/reapply complete until its job ends successfully.
- Exact-head SQLite/full quality workflow `52011784457` for `20dda4e` was pending without an assigned job at checkpoint time. Earlier SQLite/MySQL runs for `71c3409` were cancelled by the subsequent push and are not validation evidence for the current HEAD.
- Current observed `development` HEAD: `9ecb3524429eb27f8c1d07bc9c8f6eaaef0c6921`; current `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was modified.
- Current compare against `development`: **1,616 commits ahead / 1,480 behind**, status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase, merge, cherry-pick or force-push was attempted.
- Existing PR `#180` remains open with base `main`, not `development`; GitHub currently reports `mergeable_state=unstable`. It was not edited, retargeted, closed or merged.
- Conservative implementation estimates remain Financial **97%**, Commercial **68%**, Integrations **92%**, Platform **42%**, Overall **75%**. The estimates do not represent test coverage or merge readiness.
- External/owner gates remain: concrete provider adapter onboarding with current official API contract and valid sandbox credentials; approved tax/accounting rules and protocol vectors; legal data-retention and hold policy; production backup/object-storage recovery evidence and approved RPO/RTO; HSM/KMS key custody; and support/SLA ownership. Provider registries and production dispatch must remain disabled until these approvals are supplied.
- Runtime limitation remains: repository GitHub operations only; there is no checked-out local PHP/Composer/PHPUnit/MySQL/Node/browser runtime in this session. CI evidence is the available validation path.
- Next: collect the exact-head MySQL and SQLite/quality results for `20dda4e`; address only any reproducible failure; then re-evaluate the implementation checklist and branch integration path. Keep `main` and `development` untouched. Do not retarget PR #180 or synchronize the diverged history without explicit owner approval.


### Financial-commercial continuation — cross-batch settlement concurrency and exact-head validation — 2026-12-26

- Verified application/test HEAD: `c251895c6df11ad5bb51a3cb8dfbacc9a6c026de` on `feature/lenya-financial-commercial-platform`. The two new concurrency-test commits are `342d9bf7bb54759e81c5a2aa7cee1c225bc002aa` (cross-batch settlement regression) and `011ad7526166f081af04d2900de6b02ea9f9def8` (worker integration); `c251895c6df11ad5bb51a3cb8dfbacc9a6c026de` aligns the test with the existing strict `settlement-sale-match` worker scenario. The worker only reports `EXPECTED_CONFLICT: line` when the validation error actually contains the `line` field; other validation errors fail the worker.
- Added/verified MySQL-only regression `OperationsConcurrencyTest::test_concurrent_partial_settlements_across_batches_cannot_exceed_a_posted_sale`: two independent workers attempt distinct 6.0000 settlement batches against one 10.0000 posted sale. Expected outcome is one match, one exact validation conflict, 6.0000 total matched, one audit event, and no duplicate ledger posting.
- Exact-head security audit for `c251895`: **success**, run `52014166801`.
- Exact-head MySQL 8.4 run `52014166870` / job `160823312153`: clean full migrations **succeeded**; complete Laravel suite is **in progress**; migration rollback/reapply is pending. No PHPUnit or rollback pass is claimed yet.
- Exact-head SQLite/full quality workflow `52014166790`: full SQLite PHPUnit suite is **in progress**. Setup, PHP/Node dependencies, Laravel environment, route inventory export, and AI load-test-tooling validation completed successfully. Frontend contracts/build, Pint/static quality and migration rollback/reapply remain pending.
- Earlier superseded MySQL run `52014041798` was cancelled during initial migration execution. Its cleanup rollback then failed because the partially migrated schema still had FK `tax_outbox_assignment_credential_fk` referencing `tax_credentials` from `tax_invoice_outbox_fiscal_assignments`. Since the full migration step itself was cancelled before completion, this is **not** treated as a valid clean-schema rollback result or as a confirmed migration defect. The new clean run `52014166870` completed all initial migrations and is the authoritative run in progress.
- Current observed refs: feature `c251895c6df11ad5bb51a3cb8dfbacc9a6c026de`; development `93240d4d59fccfdc21061e2fdb53ca26bd5e609e`; main `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development is **1630 ahead / 1485 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No changes were made to `development` or `main`.
- PR `#180` remains open against `main` (not `development`), unmerged; current mergeable state `unstable`, 1129 changed files / 4984 commits. No retarget, rebase, merge or cherry-pick was performed.
- Next: collect both exact-head suites and migration rollback/reapply; fix only reproducible failures. The cumulative settlement read in `WorkspaceCommerceSettlementService::matchSaleLine` remains under review for MySQL REPEATABLE READ snapshot visibility; the new race test will determine whether a locking/current read is required.
- Remaining non-CI owner/runtime gates remain unchanged: concrete marketplace/OTA provider selection with official API contract and real Sandbox credentials; authenticated/current tax rulebook and official conformance vectors plus tax Sandbox; customer HSM/KMS and key custody; approved legal retention/hold policy; production backup restore evidence and signed RPO/RTO; support/SLA ownership; and local WAMP/browser RTL/responsive/keyboard acceptance. Do not mark mocks/configuration as live-provider or legal conformance.
- No merge, rebase, PR retarget or protected-branch change is authorized by this continuation.


## Authoritative continuation — 2026-12-26 (latest GitHub verification)

- Current feature branch / PR #180 head: `0b42f23a37e69f60d3091b767ef3f6c9425281e0`. The latest commit is a documentation-only update to `docs/DEVELOPMENT_CHECKPOINT.md`; it does not contain a new application-code validation run.
- Current comparison against `development`: **1,638 ahead / 1,498 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; GitHub comparison exposes 300 files. The compare endpoint reports the current development base SHA as `cce9f4b93e9af0a17f1b2e90f9764d961b5295e9`. `main` remains at `0339f608ea3055254128e7008210a1311838a14d`.
- PR `#180` remains open, unmerged, and targets **main** (not development). PR head is the feature branch at `0b42f23...`; GitHub reports mergeable=true, but that is not integration approval and does not resolve the branch divergence. No PR retarget, merge, rebase, cherry-pick or force-push was performed.
- Latest exact implementation/test validation is for `c251895c6df11ad5bb51a3cb8dfbacc9a6c026de`, not the current docs-only head:
  - MySQL 8.4 run `52014166870`, job `160823312153`: **success**; complete Laravel suite **2,134 passed, 3 skipped, 25,004 assertions**; latest three migration rollback/reapply step executed after the suite and the job completed successfully.
  - Security Audit run `52014166801`: **success**.
  - SQLite quality run `52014166790`, job `160824791084`: **failure** at `composer ci:check:static`, Pint `ordered_imports` in `tests/Support/OperationsMutationWorker.php`. SQLite PHPUnit and migration rollback/reapply had passed before this stage. The fetched current branch version of that worker now has the expected sorted imports, but no fresh green SQLite quality run for the current PR head is available. The skipped OpenAPI lint, frontend contract tests and production build are not validated by that failed run.
  - Workflow lookup for the current head `0b42f23...` returned no push runs. Do not treat the older code-head results as exact-current-head CI.
- Existing regression coverage includes: exact/idempotent settlement ingestion and signed totals; source-reference sale matching; exact bank payout reconciliation; cumulative partial sale settlement across batches; immutable credit-note refund matching; refund-record retry safety; MySQL independent-worker concurrency for cross-batch sale over-allocation, credit-note/refund-record/bank-payout uniqueness; POS ledger posting; cash-shift closure/movement/payment serialization; purchase and sale return concurrency; supplier credit-note and payable settlement; procurement budget serialization.
- A source review confirmed `matchSaleLine` serializes on the posted sale row and performs a locking/current read of all prior matches before checking cumulative partial settlement, addressing MySQL REPEATABLE READ snapshot visibility. The cross-batch worker test asserts only one 6.0000 match can be accepted against a 10.0000 sale, with one exact conflict, one audit event, and no extra ledger posting.
- Concrete commerce/OTA provider adapters remain intentionally absent: provider registries are empty and credentials/sandbox evidence are not present. This cannot be represented as complete or live-connected. Tax/fiscal integration code and mocked contract tests exist, but statutory rulebook/version, official conformance vectors and real tax sandbox evidence require owner-provided authoritative sources and credentials.
- Remaining owner/runtime acceptance gates: choose and approve concrete marketplace/OTA providers and API versions; supply valid isolated sandbox credentials; approve applicable accounting/tax/legal retention rules; decide customer HSM/KMS/key custody; perform a real production backup/object-storage restore and approve RPO/RTO; assign support/SLA ownership; run local WAMP/browser RTL, responsive, keyboard and end-to-end acceptance.
- Runtime limitation: this session has GitHub repository/CI access but no checked-out local WAMP/PHP/Composer/PHPUnit/MySQL/Node/browser runtime. Do not claim local acceptance.
- Current conservative estimate remains **75% overall** (Financial 97%, Commercial 68%, Integrations 92%, Platform 42%). These are implementation estimates, not test coverage or merge readiness.
- Next: (1) run current-head SQLite quality so the current import ordering is verified and collect frontend/OpenAPI/build results; (2) run current-head security and MySQL 8.4/rollback checks; (3) continue only reproducible code/test gaps; (4) prepare a separate, owner-approved integration plan for the 1,638/1,498 divergence and incorrect PR base. Keep `main` and `development` untouched. Do not merge or retarget PR #180 without explicit owner approval.


## Platform administration continuation — duplicate subscription integrity — 2026-12-26

- Implemented on `feature/lenya-financial-commercial-platform`; implementation HEAD before checkpoint-only updates: `46d024e1aa956700526f8171dfe01556e0e48e0e`.
- Fixed `PlatformAdminCapacityMetrics::workspaceCapacityOverview()`: effective active subscriptions are collapsed to one deterministic row per tenant before joining workspace usage. This prevents duplicate active subscription records from multiplying tenant/workspace counts.
- Added the aggregate `tenants_with_multiple_active_subscriptions` signal and exposed it as an amber integrity-warning metric on the Platform Admin dashboard. The dashboard explicitly states that capacity is counted once while duplicate subscription data needs review.
- Added `PlatformAdminCapacityMetricsTest::test_workspace_capacity_counts_a_tenant_once_and_surfaces_duplicate_active_subscriptions` to cover legacy/schema-drift duplicate active rows and assert that tenant, workspace and plan totals are not duplicated.
- Changed files: `app/Services/PlatformAdmin/PlatformAdminCapacityMetrics.php`, `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`, `resources/js/pages/admin/dashboard.tsx`.
- Commits: `643baa78d4f51ce38da79a574539509eff058372` (metrics fix), `ad985a98863ff48b29829d5fc4228396fd10124a` (regression test), `46d024e1aa956700526f8171dfe01556e0e48e0e` (admin UI signal).
- Validation: no local PHP/Composer/PHPUnit/MySQL/Node/browser runtime is available in this session; the new regression test and frontend build have **not** been executed. Combined status for implementation HEAD returned no status contexts; a PR-event Security Audit run `52021772852` was queued at the last poll. No CI pass is claimed.
- Current compare to `development`: **1,643 ahead / 1,498 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Comparison is capped at 300 files. No synchronization was attempted.
- `main` and `development` remain untouched. PR #180 remains open; no retarget, rebase, merge, cherry-pick or force-push was performed.
- Next: collect the queued Security Audit, obtain exact-head SQLite/Pint/OpenAPI/frontend/build and MySQL 8.4 validation, then continue the remaining Platform Admin audit for access control, operational health and data-integrity gaps. Do not mark the platform section or branch merge-ready until tests and integration topology are resolved.


### Platform administration continuation — queue observability fail-closed state — 2026-12-26

- Added an explicit dashboard warning when database queue metrics are unavailable (including external queue drivers or inaccessible/missing queue tables). The UI no longer silently omits queue cards in a way that could be mistaken for an empty/healthy queue.
- Added a separate warning when failed-job storage metrics are unavailable.
- Added `PlatformAdminCapacityMetricsTest::test_platform_queue_metrics_report_external_drivers_as_unavailable_not_empty`, asserting that a `sync` queue driver is reported as unavailable and its queue counts remain `null`, not zero.
- Additional commits: `076f448399fc6f15131e03ddda11de2d8c01a033` (queue metrics regression test), `75d19bd21f589afb2346d7619204251faec1b921` (dashboard unavailable-state warnings).
- Latest implementation/UI HEAD: `75d19bd21f589afb2346d7619204251faec1b921`. No workflow run or combined status context was returned for this exact SHA at the latest poll; tests/build remain unverified.
- Latest observed compare to `development`: **1,647 ahead / 1,499 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No integration operation was performed.
- Next: continue auditing Platform Admin operational metrics and authorization coverage; run exact-head CI when a supported workflow trigger becomes available. Preserve `main` and `development`; no PR retarget or merge without explicit approval.


### Platform administration follow-up — global subscription anomaly coverage — 2026-12-26

- Refined the duplicate-active-subscription metric so it is evaluated for every tenant, including tenants that have no business Workspace. Previously the aggregation loop skipped zero-Workspace tenants before recording the anomaly; this is corrected.
- Expanded the regression test to include a second tenant with duplicate active subscriptions but no business Workspace. Expected integrity signal is two affected tenants while the business Workspace usage totals remain one tenant / one Workspace.
- Commits: `2eab9e044a8f65a50c1ee9ae59a03bd75ffc8d42` (platform-wide anomaly aggregation), `4a17f3de0f15afb7732eb3863b4a11035b861fe4` (no-Workspace regression coverage).
- Latest implementation/test HEAD: `4a17f3de0f15afb7732eb3863b4a11035b861fe4`. No workflow run or combined status context was returned for this exact SHA. No test, Pint, TypeScript, Vite or MySQL pass is claimed for the new changes.
- Latest observed compare to `development`: **1,651 ahead / 1,500 behind**, `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase or merge was performed.
- Next: validate the new platform-admin tests and frontend warning states on the exact branch head; continue the remaining access-control and operational-health review. Protected branches remain untouched.


### Platform administration continuation — allowlist write safety and storage quota integrity — 2026-12-26

- Hardened `PlatformAdminAllowlistFile::append()`: the environment file is now exclusively locked before reading and remains locked through validation and writing, preventing concurrent setup commands from silently overwriting one another. Existing malformed/duplicate allowlist values are rejected before changes; configured IDs are validated instead of silently skipped.
- Added a regression test that malformed existing IDs are rejected and the environment file remains byte-for-byte unchanged.
- Found and fixed a second duplicate-subscription aggregation gap in `storageOverview()`: effective subscriptions are collapsed to one deterministic latest persisted row per tenant before plan/storage quota joins. Previously, duplicate active rows could multiply both tenant usage and quota totals.
- Extended the storage metrics regression with two active subscription rows on different plans; the test asserts the newest row determines the single tenant quota, while stored/reserved bytes are counted once. The test explicitly expects two active subscription *records* in the separate subscription count.
- Files changed in this continuation: `app/Services/PlatformAdmin/PlatformAdminAllowlistFile.php`, `app/Services/PlatformAdmin/PlatformAdminCapacityMetrics.php`, `tests/Feature/PlatformAdmin/PlatformAdminSetupCommandTest.php`, `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`.
- Commits: `1687091d18d5ca21516ca15eca01e82809d85776` (locked allowlist update), `2aae44ff177989f2666111e7c5d4b7efa43ea09e` (malformed allowlist regression), `bd4be60fd11d61caa9123a37f37a61c42a2f3dfd` (storage aggregation fix), `e9870e1fb4dab8e2bdee52a53573fbbbc89a9646` (storage regression), `8aac83c78d97ccf5051ac3f33997e68874b34817` (subscription-record assertion correction).
- Exact-head CI for `8aac83c78d97ccf5051ac3f33997e68874b34817`: tests run `52022447515`, MySQL run `52022447522`, Security Audit run `52022447663` were queued at last poll; no result is claimed yet. Earlier run `52022414082` on prior SHA `e9870e1...` was cancelled during container initialization; its tests did not execute.
- Latest compare to `development`: **1,659 ahead / 1,500 behind**, `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. PR #180 remains open with base `main`; no retarget, rebase, merge or force-push was performed. Protected branches remain untouched.
- Next: collect exact-head CI results, resolve any failures, then continue remaining Platform Admin authorization, operational-health and data-integrity audit. Do not mark the platform section or branch merge-ready until exact-head tests and integration topology are resolved.


### Platform administration follow-up — strict environment allowlist parsing — 2026-12-26

- Fixed a privilege-escalation edge case in `config/growth.php`: the previous integer cast could turn malformed values such as `17garbage` into administrator ID `17`. Environment IDs now use strict positive-integer validation and out-of-range values are rejected.
- Added a regression test covering malformed suffixes, zero, negative IDs and integer overflow; only the valid ID is accepted.
- Normalized the touched Platform Admin regression test formatting.
- Additional commits: `8d7a2358bae67fcd7eff046a80d9ccd6a8edc2c4` (strict config parsing), `0f2e31decf399bd2f0e4df6e70dea0fb5b3df4be` (config regression test), `d55ed4429d40d4a48d29c5c571395713c59b9e83` and `98dfd0968e0642b8f827202843eea23ceab3875e` (test formatting).
- Latest implementation/test HEAD before this checkpoint update: `98dfd0968e0642b8f827202843eea23ceab3875e`. No workflow run was returned for this exact SHA at the last poll.
- The previous CI attempt for `8aac83c78d97ccf5051ac3f33997e68874b34817` reported Security Audit **success** (run `52022447663`), while quality tests remained in progress and the MySQL job was cancelled during dependency installation. Those results do not validate the later strict-parser changes.
- Latest observed compare to `development`: **1,665 ahead / 1,500 behind**, `diverged`. PR #180 remains open against `main`; no retarget, rebase or merge. `main` and `development` remain untouched.
- Next: obtain CI on the current exact head (PHPUnit, Pint, OpenAPI, frontend contracts/build, MySQL migrations and Security Audit), resolve findings, then finish the remaining platform-admin operational and authorization review. Do not mark the branch merge-ready while validation and history divergence remain unresolved.


### Repository state refresh after Platform Admin security review — 2026-12-26

- Current branch tip after checkpoint commits: `7e25636b5470cd7243b888bccb66ce1b16fee53b`.
- PR #180: open, unmerged, head `feature/lenya-financial-commercial-platform`, base `main`, 5,021 commits and 1,130 changed files reported by GitHub. `mergeable=true` is not a readiness signal. No PR metadata or branch target was changed.
- Current compare to `development`: **1,667 ahead / 1,500 behind**, `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- Workflow run `52022447663` (Security Audit) succeeded on implementation commit `8aac83c78d97ccf5051ac3f33997e68874b34817`. The associated SQLite quality job `52022447515` was still running its full PHPUnit suite at last poll; MySQL run `52022447522` was cancelled during dependency installation. These do not validate the later strict environment parser or final branch tip. No current-tip CI pass is claimed.
- `main` and `development` remain untouched. Continue on this feature branch only; do not retarget, rebase or merge without explicit owner approval.


### Platform administration continuation — CSV formula safety and allowlist recovery — 2026-12-26

- Fixed a spreadsheet formula-injection gap in Intelligence Center CSV exports: aggregate summary values and measurement/message notes now pass through the same cell sanitizer already used for collection values. Static labels remain unchanged.
- Added regression coverage for formula prefixes (`=`, `+`, `-`, `@`), leading whitespace, ordinary text, null and non-scalar values.
- Hardened `PlatformAdminAllowlistFile::append()` failure handling. A failed truncate/write/flush now attempts to restore the exact original bytes while the exclusive lock remains held, and the thrown error distinguishes successful restoration from an unsuccessful recovery attempt.
- Files changed: `app/Http/Controllers/PlatformAdmin/PlatformIntelligenceController.php`, `tests/Feature/PlatformAdmin/PlatformIntelligenceAccessTest.php`, `app/Services/PlatformAdmin/PlatformAdminAllowlistFile.php`.
- Validation: source-level review only; no PHP/Composer/PHPUnit runtime is available in this session. No test pass is claimed. CI on the previous branch head `65c9865c0329cea325dbf24111cf9c7b2c537431` returned no push workflow runs; older runs were cancelled or targeted older SHAs.
- Repository state before these changes: feature head `65c9865c0329cea325dbf24111cf9c7b2c537431`; development head `aef73d7e415bc16982f41ee973b90ce631b770c7`; comparison `diverged`, 1,669 ahead / 1,500 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. PR #180 remains open against `main`; no PR retarget, rebase, merge, or protected-branch change was made.
- Next: verify current code and tests with CI/runtime; continue Platform Admin route authorization and health/retention review. Preserve `main` and `development`.


### Platform administration continuation — CSV, allowlist overflow and route guard audit — 2026-12-26

- Completed the Intelligence Center CSV safety pass: summary values and measurement/message notes now use `safeCsvCell()` as collection values already did. Added direct regression coverage for `=`, `+`, `-`, `@`, leading whitespace, ordinary text, null and non-scalar inputs.
- Completed the allowlist writer recovery pass: failed prepare/write/flush paths attempt to restore the original `.env` bytes under the existing exclusive file lock. The method reports whether restoration succeeded rather than silently ignoring a failed recovery.
- Closed an additional privilege-config edge case: both configured and persisted allowlist IDs are now validated with `FILTER_VALIDATE_INT` and a positive minimum before casting. Oversized decimal strings are rejected instead of overflowing to `PHP_INT_MAX`. Added regression coverage for out-of-range values in both sources and verifies no file changes.
- Reviewed `routes/growth.php`: platform dashboard, Intelligence Center overview/sections, CSV export, customer profile and the `/admin/growth` route group all inherit `auth`, `EnsureGrowthPlatformAdmin`, and the `growth-admin` throttle. Existing feature tests cover the intelligence section guard and dashboard authorization. No unguarded platform-admin route was identified in this route group review.
- New commits: `4c03b2eaf7b31a172cd0bfd14d89f326b3bba1d1` (sanitize every data-backed CSV cell); `a2841fa7df265882493ddf39457cdf61c23c3edf` (CSV sanitizer regression); `cc0500ea0d8305521ec07d06a7ac84a14d5dcd48` (allowlist write recovery); `51dfa8095b1a8579254c97ae7abd8f0ba7e44246` (reject overflowing IDs); `82583b6414e7b665ef4a9a1063e0c34f81f817de` (overflow regression tests).
- Files changed in this continuation: `app/Http/Controllers/PlatformAdmin/PlatformIntelligenceController.php`, `tests/Feature/PlatformAdmin/PlatformIntelligenceAccessTest.php`, `app/Services/PlatformAdmin/PlatformAdminAllowlistFile.php`, `tests/Feature/PlatformAdmin/PlatformAdminSetupCommandTest.php`.
- Current branch head: `82583b6414e7b665ef4a9a1063e0c34f81f817de`. `development`: `acbf2732d2b538f5523a5535aba1cad533783a1e`; `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged). Feature vs development remains `diverged`, 1,677 ahead / 1,501 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains open and unmerged, head matches this branch, base remains `main`; `mergeable=true` does not resolve its wrong target or history divergence. No retarget, rebase, merge, cherry-pick or force-push was performed.
- Exact-head CI was automatically queued for `82583b6`: Security Audit run `52023245276` pending; Tests run `52023245250` pending; MySQL operations run `52023245254` queued. No results are claimed yet. No local PHP/Composer/PHPUnit/MySQL/Node/browser runtime is available in this session, so no local tests or build were run.
- Next: poll all three exact-head CI runs and fix reproducible failures; add deeper failure-path tests for the allowlist writer if CI/runtime permits; continue Platform Admin data minimization, retention/health signals and integration review. Owner gates remain: real provider selection/credentials, official tax rules and conformance evidence, KMS/HSM custody, approved retention/legal policy, real backup restore/RPO/RTO, support/SLA and local WAMP/browser acceptance. Do not mark the branch merge-ready until validation and the integration topology are resolved.
- `main` and `development` remain untouched; PR #180 must not be retargeted or merged without explicit authorization.


### Platform administration authorization regression follow-up — 2026-12-26

- Extended `PlatformIntelligenceAccessTest::test_each_intelligence_section_uses_the_same_platform_admin_guard` to explicitly assert that a regular authenticated user is forbidden from opening an individual customer profile and downloading an Intelligence Center CSV export. This supplements the per-section route guard checks and the existing dashboard authorization tests.
- Commit: `bcefc6c16c2664ab4f719ab2e47cb6063df73e61`.
- Current branch head before this checkpoint update: `bcefc6c16c2664ab4f719ab2e47cb6063df73e61`. Compare to `development`: `diverged`, 1,680 ahead / 1,501 behind. PR #180 remains open, unmerged, and targets `main`; no target or history operation was performed.
- CI: exact test commit `bcefc6c...` has Security Audit run `52023387020` pending under the PR event. No exact-head PHPUnit/quality or MySQL run was returned for this test-only commit. The previous three workflow runs belong to code commit `82583b6...`, not this latest test commit; their pending/in-progress states are not a completed validation. No local PHP/Composer/PHPUnit/MySQL/Node/browser runtime is available.
- Next: collect the PR Security Audit and determine whether quality/MySQL jobs trigger for this commit; rerun through supported workflow paths if available. Continue review only on this feature branch. `main` and `development` remain untouched; no merge or PR retarget is authorized.


### Platform admin setup command environment guard regression — 2026-12-26

- Added a regression test proving `lenya:setup-platform-admin` refuses to run when the Laravel environment is `production`, does not create `admin@lenya.test`, and leaves the environment file byte-for-byte unchanged.
- Commit: `d7d56c27739fd627f132b0196cd37b89603991ba`.
- This is test-only. It follows the route-guard test commit `bcefc6c16c2664ab4f719ab2e47cb6063df73e61`; the latest code changes remain those recorded above.
- Current branch head before this checkpoint update: `d7d56c27739fd627f132b0196cd37b89603991ba`. Development has advanced to `acbf2732d2b538f5523a5535aba1cad533783a1e` at the last confirmed read; latest comparison is `diverged`, 1,683 ahead / 1,503 behind. PR #180 remains open against `main` and unmerged. `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Exact-head CI lookup for `d7d56c2...` had not returned any workflow runs at checkpoint time. Security Audit `52023245276` succeeded for prior code SHA `82583b6...`; SQLite quality `52023245250` and MySQL run `52023245254` also target that prior SHA, with MySQL cancelled and SQLite still in progress at the last poll. Security Audit `52023387020` targets `bcefc6c...` and was pending at the last poll. None of these validate the latest test-only commit.
- No local runtime is available; no local tests are claimed. Next: poll exact-head workflows, inspect quality-suite result and any route/test failures, then continue hardening only reproducible issues. Preserve protected branches and do not retarget/merge PR #180.


### Final Git reference refresh — 2026-12-26

- Verified feature branch before this documentation refresh: `6d2511be018006559df12bf8253969c39ddbe610`.
- `development` has advanced to `66fb117fe67a095737c0e3084e3deb21c655d71b`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Latest compare: `diverged`, 1,685 ahead / 1,503 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No branch synchronization attempted.
- PR #180 head matches the feature branch, remains open/unmerged and still targets `main`; GitHub's `mergeable=true` does not mean safe or approved. No PR metadata changed.
- CI status at this refresh: Security Audit `52023245276` succeeded on `82583b6...`; SQLite quality `52023245250` remained in progress on `82583b6...`; MySQL `52023245254` was cancelled on that SHA. Security Audit `52023387020` for `bcefc6c...` was cancelled. Security Audit `52023509133` for `d7d56c2...` was pending. No completed exact-current-head PHPUnit, MySQL or frontend build result is available.
- `main` and `development` remain untouched. Continue on this feature branch only; do not retarget or merge PR #180 without explicit owner approval.


### Platform health accuracy and cross-engine test repair — 2026-12-26

- Current implementation/test commit: `4dff0c3b1fee4d7fd59dd4eeae769a7885a09e3c` (current feature branch head before this checkpoint-only update).
- Platform retention staleness is now based on the worker heartbeat timestamp (`updated_at`), not the original `last_run_started_at`. Long-running jobs that continue heartbeating are no longer falsely flagged stale. The regression test now covers both an old run with an old heartbeat and an old run with a fresh heartbeat.
- Platform Admin dashboard now renders explicit unavailable states for non-database queue drivers/missing queue telemetry and failed-job storage, rather than silently hiding those metrics or presenting unknown as zero. It also displays stale retention warnings. The frontend contract test covers these states; canonical Oxfmt workflow succeeded on the dashboard update and created the formatter commit `7cbd86473eb7f1722825ae8d0e76389915e657a9`.
- Repaired two SQLite test defects found in the prior quality run: tests no longer try to insert duplicate subscription rows into the production schema's unique `subscriptions.tenant_id` index. Legacy duplicate-row behavior is now exercised on a dedicated isolated in-memory SQLite schema with no uniqueness constraint, preserving the real production invariant. The storage test now tests the actual single-subscription quota path. Also changed a commerce-order assertion to use exact `Decimal::compare()`, so SQLite integer-like decimal serialization and MySQL fixed-scale serialization are compared by value without floats.
- New commits: `87a12795f8ed2568265bcda3bc65a2eb8a1e8403` (heartbeat-based staleness), `a72316e0060a93ac2e3ab079ee04a55b8eecf13f` (staleness regression), `588cc70ef2731adb59549d0c755b1bf0162ebdb7` (isolated legacy subscription fixtures), `4dff0c3b1fee4d7fd59dd4eeae769a7885a09e3c` (exact decimal assertion).
- Previous SQLite run `52023245250` on older SHA `82583b6...` failed: two tests attempted to violate the subscriptions tenant unique index, and one commerce assertion expected a fixed-scale string while SQLite returned an equivalent integer-like decimal. Those exact causes have been corrected in the newer code; this is not yet a claim that the repaired suite passes.
- Exact-head CI for `4dff0c3...`: Security Audit `52024512548` **success**; MySQL 8.4 `52024512639` **in progress** (initial migrations running, full suite and rollback/reapply pending); SQLite/quality `52024512550` **pending** without an assigned job at last poll. No local runtime is available. Do not claim PHPUnit, MySQL or frontend build success until those runs complete.
- Current Git refs: feature `4dff0c3b1fee4d7fd59dd4eeae769a7885a09e3c`; development `66fb117fe67a095737c0e3084e3deb21c655d71b`; main `0339f608ea3055254128e7008210a1311838a14d`. Compare remains `diverged`, 1695 ahead / 1503 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. PR #180 remains `open`, unmerged, and targets `main`.
- No merge, rebase, cherry-pick, force-push, PR retarget or protected-branch change was made. `main` and `development` remain untouched.
- Next: collect the exact-head SQLite and MySQL results; fix only reproducible remaining failures; then continue the financial/commercial integration matrix and owner-gated operational readiness. Do not mark the branch merge-ready until CI, divergence and the incorrect PR target are resolved under explicit owner direction.


### Exact-head validation correction — duplicate import cleanup — 2026-12-26

- Removed the duplicate `App\\Support\\Operations\\Decimal` import introduced while making the commerce-order total assertion compare exact decimal values. The test file now has exactly one import, in canonical namespace order.
- Fix commit: `7fc0a07b1e04f10bd1272f5b0f73c7008be50f2a`.
- Prior exact-head MySQL run `52024512639` on `4dff0c3...` successfully completed all migrations and the latest-three-migration rollback/reapply, but the full Laravel suite stopped immediately on the duplicate import fatal error. No PHPUnit pass was obtained from that run.
- Exact-head CI for `7fc0a07...`: Security Audit push run `52024810591` **success** and PR-event run `52024815099` **success**; MySQL 8.4 run `52024810132` has completed initial migrations and is currently running the complete Laravel suite; SQLite/quality run `52024810091` is pending without an assigned job. Results are not yet final.
- Current Git refs: feature `7fc0a07b1e04f10bd1272f5b0f73c7008be50f2a`; development `8deaa7c02fa695cf080bb09ac80873036bdb8758`; main `0339f608ea3055254128e7008210a1311838a14d`. Compare remains `diverged`, 1699 ahead / 1504 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. PR #180 remains `open`, unmerged, and targets `main`.
- No merge, rebase, cherry-pick, force-push, PR retarget or protected-branch change was made. `main` and `development` remain untouched.
- Next: collect the current MySQL and SQLite/quality results. If the suite exposes new reproducible failures, fix them and rerun. Do not mark the branch merge-ready until all required validation and owner-gated integration decisions are complete.


### Latest protected-branch and CI reference refresh — 2026-12-26

- Current feature branch before this documentation refresh: `5f54a2541124f1a87c706e54a5de7748a6e0273f`.
- `development` advanced to `8deaa7c02fa695cf080bb09ac80873036bdb8758`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Current compare: `diverged`, 1,701 ahead / 1,504 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains open, unmerged, and based on `main`; no PR or branch integration operation was performed.
- Latest code/test CI remains tied to `7fc0a07b1e04f10bd1272f5b0f73c7008be50f2a`: Security Audit passed; MySQL initial migrations passed and full Laravel suite is still in progress; SQLite/quality workflow remains pending. Documentation-only commits do not change that code-validation target.
- Protected branches remain untouched. Continue on the feature branch only; do not retarget PR #180, synchronize diverged history, or merge without explicit owner approval.


### Platform Admin and CSV security continuation — 2026-12-26

- Implemented stricter spreadsheet formula-injection neutralization in Intelligence Center CSV exports. Formula prefixes are now detected after Unicode separators, whitespace/control characters and Unicode format characters, including tabs, line breaks, non-breaking space and BOM. Added regression assertions for these cases.
- GitHub commits: `9420e9421a80cceb76d50d7a40475e337e466bd3` (CSV sanitizer); `d6e5c6b64dc69391891443f99009c3eb32cc9625` (Unicode CSV regression tests); `8d99f6b2f616f518cd610408bb96e2e5fa05b078` (capacity aggregation signal fix).
- A completed SQLite quality run `52024810091` for older code SHA `7fc0a07b1e04f10bd1272f5b0f73c7008be50f2a` ran 2,150 tests / 25,585 assertions / 32 skipped and found one failure: `PlatformAdminCapacityMetricsTest::test_capacity_aggregations_remain_per_tenant_for_legacy_duplicate_subscription_rows` expected two tenants with duplicate active subscriptions but observed zero. The query already calculated `active_subscription_count` in its subquery but omitted that field from the outer projection. Commit `8d99f6b2f616f518cd610408bb96e2e5fa05b078` adds it to the outer select. The exact test is retained as regression coverage.
- Previous MySQL run `52024810132` for SHA `7fc0a07...` was cancelled; migrations had completed, but it does not constitute a full MySQL suite pass. Run `52025763136` (MySQL on `d6e5c6b...`) was also cancelled before validating the final capacity fix. No test pass is claimed for current HEAD.
- Exact-head push workflows for `8d99f6b...`: Security Audit `52025862660` queued; MySQL `52025862683` pending; Tests/quality `52025862666` pending. Await their actual conclusions; no local PHP/Composer/PHPUnit/MySQL/Node/browser runtime is available in this session.
- Current Git refs: feature `8d99f6b2f616f518cd610408bb96e2e5fa05b078`; development `5f5f452eb25434d29f4f2005b3646638491d910a`; main `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development remains `diverged`, 1,706 ahead / 1,505 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains open and unmerged, head matches the feature branch, base remains `main`. No PR target, merge, rebase, cherry-pick, force-push or protected-branch change was made. `main` and `development` remain untouched.
- Next: poll all exact-head workflows, resolve any reproducible failures, continue Platform Admin/financial integration audit and update this checkpoint. Do not mark the branch merge-ready while CI, severe history divergence, wrong PR base and owner-gated real-provider/tax/KMS/backup/SLA requirements remain unresolved.


### Financial close multi-currency regression coverage — 2026-12-26

- Added `test_period_snapshot_keeps_currency_totals_separate_instead_of_combining_them` to `tests/Feature/Financial/FinancialAccountingPeriodCloseTest.php`. It closes a Workspace period containing independent USD and EUR ledger entries, then asserts two sorted currency snapshots, each with matching exact debit/credit totals, and verifies the aggregate entry/line counts. This protects the rule that balances and reports must never net unlike currencies together.
- Commit: `8bba171ce78217568b65d39cf68d848ea0e23c17`.
- No local PHP/Composer/PHPUnit runtime is available; no local test result is claimed. Exact-head workflows for this commit: Security Audit `52026741095` queued, Tests `52026741074` pending, MySQL 8.4 `52026741055` pending.
- Previous exact-code validation for `8d99f6b2f616f518cd610408bb96e2e5fa05b078` was still running when last inspected: MySQL migrations passed and the complete Laravel suite was in progress; SQLite full PHPUnit suite was in progress. Do not treat either as completed.
- Current branch HEAD: `8bba171ce78217568b65d39cf68d848ea0e23c17`. development remains `5f5f452eb25434d29f4f2005b3646638491d910a`; main remains `0339f608ea3055254128e7008210a1311838a14d`. Compare to development: `diverged`, 1,709 ahead / 1,505 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains open, unmerged, and still targets `main`; no PR retarget, rebase, merge, cherry-pick, force-push or protected-branch change was made.
- Next: collect exact-head tests, MySQL and Security Audit results, fix only reproducible regressions, and continue the financial/commercial integration matrix. External provider selection, authoritative tax rules, KMS/HSM custody, real restore/RPO/RTO and SLA remain owner-gated.


### Multi-currency period-close fixture completion — 2026-12-26

- Completed the new multi-currency period-close regression fixture by recording an explicit USD→EUR workspace exchange rate effective on the test period start. Without this, the financial transaction service correctly rejects foreign-currency posting when no effective rate exists. The test continues to assert two separate EUR/USD snapshots and exact debit/credit totals.
- Follow-up commit: `a7b6001c1f10d78b12be8fb5001a927003d7576e` (test-only correction to `8bba171ce78217568b65d39cf68d848ea0e23c17`).
- The prior Security Audit on `8bba171...` succeeded (`52026741095`), but Tests (`52026741074`) remained pending and MySQL (`52026741055`) in progress at last poll; neither is an exact validation of this follow-up fixture correction. Current-head CI must be observed before claiming test success.
- No local PHP/Composer/PHPUnit runtime is available. `main` and `development` remain untouched; PR #180 remains open against `main` and unmerged. Continue validation on the feature branch only.


### Cash-shift evidence immutability hardening — 2026-12-26

- Added migration `2026_12_26_000200_enforce_cash_shift_immutable_evidence.php`: SQLite/MySQL triggers reject updates/deletes of cash movement evidence, reject all cash-shift deletions, and prevent any update to a shift once it is closed. The supported open→closed transition remains permitted. Rollback refuses to remove the guards while cash movements or closed-shift evidence exists.
- Added `test_cash_movements_and_closed_shift_snapshots_are_immutable_evidence` covering a valid cash shift close and all four prohibited mutation paths (cash movement update/delete; closed shift update/delete).
- Commits: `f1fef2f898ea1c4c935abeeeabed6179a4020ebe` (migration); `c5e6ab8deaeceebadcff070bcaefac8e8a3edb7c` (regression test).
- No local PHP/Composer/PHPUnit/MySQL runtime is available. The next exact-head Tests and MySQL workflows must validate trigger DDL on SQLite/MySQL 8.4 and verify that cash-shift closure continues to work before the change is considered verified.
- Continue on this feature branch only. `main` and `development` remain untouched; PR #180 remains open against `main` and unmerged. No rebase, retarget, cherry-pick or merge was performed.


### Cash-shift evidence guard completion and exact-head CI refresh — 2026-12-26

- Finalized the cash-shift evidence immutability migration `database/migrations/2026_12_26_000200_enforce_cash_shift_immutable_evidence.php`. SQLite/MySQL triggers deny cash movement update/delete, deny cash-shift deletion, and deny any change to a closed cash shift while permitting the normal open→closed transition. Rollback now refuses when any cash-shift row or cash movement exists, preserving operational evidence even for an open shift.
- Added `test_open_cash_shift_prevents_rollback_of_history_guards` and `test_cash_movements_and_closed_shift_snapshots_are_immutable_evidence` in `tests/Feature/Operations/SharedOperationsServiceTest.php`. The latter performs a genuine cash movement and close, then asserts update/delete operations fail and values remain unchanged. Corrected the new RuntimeException catch syntax in the tests.
- Additional commits after the initial migration: `7dc1290cf42c2eb299b5df3cddbd172a6307f679` (strict rollback guard), `810969524d32d6b4997b472ad20a46369144b01a` (open-shift rollback test), `ccbc3f76142e1a8ccbc056e80cac41e0526228b0` (test syntax correction). Initial migration/test commits remain `f1fef2f898ea1c4c935abeeeabed6179a4020ebe` and `c5e6ab8deaeceebadcff070bcaefac8e8a3edb7c`.
- Exact-head CI for `ccbc3f76142e1a8ccbc056e80cac41e0526228b0`: Security Audit run `52027677482` **success**; MySQL 8.4 run `52027677408` has completed installation and initial migrations successfully and is running the full Laravel suite; SQLite quality run `52027677427` is running the full PHPUnit suite. No current-head PHPUnit/MySQL full-suite pass is claimed yet. Local PHP/Composer/PHPUnit/MySQL/Node/browser runtime is unavailable in this session.
- Added multi-currency accounting period close regression test `test_period_snapshot_keeps_currency_totals_separate_instead_of_combining_them`, with an explicit effective-dated USD→EUR FX rate. Commits: `8bba171ce78217568b65d39cf68d848ea0e23c17` and fixture correction `a7b6001c1f10d78b12be8fb5001a927003d7576e`. Those previous exact-head test/MySQL runs were cancelled while newer commits superseded them; no passing result is claimed for that test until current CI completes.
- Current refs: feature `ccbc3f76142e1a8ccbc056e80cac41e0526228b0`; development `07e89484a684d850fa73a7e59e179b8856b37f52`; main `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development remains `diverged`, **1,723 ahead / 1,507 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains open and unmerged, head matches this feature, and base remains `main`. No PR retarget, rebase, merge, cherry-pick, force-push or protected-branch change was made. `main` and `development` remain untouched.
- Next: collect the exact-head SQLite/MySQL full-suite and migration rollback/reapply outcomes; repair only reproduced failures; then continue financial/commercial integration audit. Provider selection and sandbox verification, statutory tax rules, KMS/HSM custody, real backup restore/RPO/RTO and SLA remain owner-gated. Do not mark the branch merge-ready while CI, history divergence and PR target remain unresolved.


### Fixed-asset event history and commerce settlement database isolation — 2026-12-26

- Added `database/migrations/2026_12_26_000300_enforce_fixed_asset_event_immutability.php`; SQLite/MySQL reject direct updates/deletes of fixed-asset event history. Rollback refuses while event evidence exists.
- Corrected the fixed-asset regression test block after an earlier commit accidentally placed a method declaration inside the revision assertion array. The test now independently verifies foreign-tenant asset isolation and event-history update/delete protection.
- Added `database/migrations/2026_12_26_000400_enforce_commerce_settlement_bank_scope.php`. It preflights existing immutable matches and adds SQLite/MySQL insert guards requiring the settlement batch, bank transaction and match row to share tenant, Workspace, financial account, currency and exact payout amount, with date-window and non-ignored-status checks.
- Added `test_database_rejects_cross_tenant_commerce_settlement_bank_match`, which imports a bank transaction under a second tenant and proves a direct attempt to attach it to the first tenant's batch is rejected by the database.
- Files changed: `tests/Feature/Financial/FixedAssetRegisterTest.php`, `database/migrations/2026_12_26_000400_enforce_commerce_settlement_bank_scope.php`, `tests/Feature/Financial/CommerceSettlementReconciliationTest.php`, this checkpoint.
- Validation at commit creation: source-level review only; no local PHP/PHPUnit/MySQL/SQLite runtime is available. Exact-head GitHub Actions must validate the migration triggers and regression tests; no pass is claimed until finished.
- Refs observed before this continuation: feature `f9391a04b963f8dae18dad2fc61eb77a3951b8c2`, development `efdfbb62b4b479bbda50b841719279b5a3279ba6`, main `0339f608ea3055254128e7008210a1311838a14d`. PR #180 remains open against `main`; no retarget, rebase or merge is performed. Protected branches remain untouched.
- Next: collect current-head SQLite and MySQL tests, then finish the financial/commercial integration matrix and reconcile branch divergence/PR base only with explicit owner authorization.


### Commerce settlement payout evidence lifecycle guard — 2026-12-26

- Extended `2026_12_26_000400_enforce_commerce_settlement_bank_scope.php` so provider payout references are compared byte-exactly when present (including MySQL binary comparison), as well as tenant/Workspace/account, currency, amount and payout period.
- Added a SQLite/MySQL update guard on linked bank transactions. Once immutable settlement evidence references a bank transaction, its tenant, Workspace, account, date, amount, currency and external reference cannot be changed, and the transaction cannot be marked ignored. Normal matching-status and ledger-match metadata updates remain permitted.
- `FinancialDocumentService::ignoreBankTransaction()` now rejects attempts to ignore a transaction already linked to commerce settlement evidence, while the database trigger protects direct writes and races.
- Added `test_linked_settlement_bank_transaction_cannot_be_ignored_or_rewritten`, covering the service rejection and direct database attempts to change status, amount and payout reference.
- Validation: source review only; latest exact-head PHPUnit, MySQL 8.4 and Security Audit runs are required before claiming success. No local PHP runtime is available.
- Next: collect exact-head CI and continue remaining cross-module settlement/concurrency checks. Preserve `main`; no PR retarget or merge is authorized by this task.


### Commerce settlement guard portability correction — 2026-12-26

- Replaced the previous draft of `2026_12_26_000400_enforce_commerce_settlement_bank_scope.php` with an explicit, independently authored SQLite and MySQL implementation. Both engines now receive the insert-scope trigger and the linked-bank-transaction update trigger; provider payout references are compared byte-exactly.
- Confirmed source-level trigger inventory: two create-trigger statements in the SQLite branch and two in the MySQL branch, with both trigger names removed on rollback. This is static inspection, not an engine execution result.
- Exact-head CI for the preceding commit was queued/pending when this correction was prepared and is superseded by this commit; no test pass is claimed.


### Settlement lifecycle rollback and authorization refinement — 2026-12-26

- Moved the application-level settlement-link check in `FinancialDocumentService::ignoreBankTransaction()` after branch access validation, preventing a branch-restricted finance user from inferring settlement-link state for an inaccessible branch.
- The settlement-scope migration now refuses rollback while any batch, line, line-match or bank-match evidence exists. Both SQLite/MySQL guard triggers remain installed until evidence is safely absent.
- Extended `test_linked_settlement_bank_transaction_cannot_be_ignored_or_rewritten` to assert that rollback cannot remove the database guards while linked evidence exists.
- Validation remains pending on GitHub Actions for the latest branch head; no local test result is claimed.


### Exact branch and validation checkpoint — 2026-12-26

Repository: moeinmehrabanstarboy/lenya-ci-public
Active branch: feature/lenya-financial-commercial-platform
Latest code HEAD at this checkpoint: 50dd74325b810fd6d9d5bf374b4735ef24310211
Development observed HEAD: 661a7d5aeedbc8b19e44ff830734a15165c66db5
Main observed HEAD: 0339f608ea3055254128e7008210a1311838a14d

Implementation estimate remains the previously documented conservative assessment: Financial 97%, Commercial 68%, Integrations 92%, Platform 42%, overall 75%. These are implementation estimates only, not coverage or production/merge-readiness claims.

Latest continuation changes on this branch:
- Added database-level tenant/workspace/account/currency/amount/date/status guards for commerce settlement bank matches.
- Added exact provider payout-reference matching on SQLite and MySQL.
- Added immutable lifecycle protection for a bank transaction after it is linked to settlement evidence; the service refuses ignore attempts and DB triggers reject changes to protected financial/provenance fields.
- Moved service-level link detection after branch authorization to avoid exposing settlement-link state across inaccessible branches.
- Prevented rollback from dropping settlement guards while settlement evidence exists.
- Added regression coverage for cross-tenant bank transaction references, linked payout mutation/ignore attempts, and rollback protection.
- Repaired the fixed-asset regression block that was malformed by an earlier concurrent commit; the foreign-tenant isolation test and immutable event-history test are now separate methods.
- Four commits in this continuation: 247a74572a80d41767b71eac2e09795c3b3d8635, fb4d2f2840560e4efebdf59fdaff3b5d997a3776, cbce4a8b9dc141a4bb0c7dbe8bc4befd7e7caa12, 50dd74325b810fd6d9d5bf374b4735ef24310211.

Exact-head CI for 50dd74325b810fd6d9d5bf374b4735ef24310211 at the latest poll:
- Security Audit: success (runs 52030712954 and 52030707652).
- MySQL 8.4: initial migrations succeeded; complete Laravel test suite was in progress; migration rollback/reapply had not started.
- SQLite quality workflow: full PHPUnit suite was in progress; subsequent SQLite regressions, migration rollback/reapply, frontend contracts/build and remaining quality steps had not started.
- No full test suite, rollback/reapply, static-analysis, frontend-build or production-readiness pass is claimed until these exact-head workflows finish.
- Runtime in this session has PHP 8.4.24 and Node 22.16.0 but no Composer or checked-out project; no local application PHPUnit suite was run.

Latest branch topology:
- Feature vs development: diverged, 1,739 commits ahead / 1,522 behind; merge base abdd55484c8502d63508554e6a93f324cce50d04.
- PR #180 remains open and unmerged, head matches this feature, base is main. GitHub reports mergeable=true, but that is not a readiness signal and does not resolve the incorrect base or divergent history.
- Main and development were not changed by this continuation. No PR retarget, rebase, merge, cherry-pick or force-push was performed.

Next action: collect exact-head SQLite and MySQL suite results and the final migration rollback/reapply outcomes. Fix only reproduced failures. After validation, complete the documented remaining cross-module reconciliation cases and obtain owner-approved official provider/tax/KMS, legal-retention, real backup-restore/RPO/RTO and support/SLA evidence. Branch synchronization and PR-base correction remain owner-gated; do not merge without explicit approval.


### Exact provider payout reference case-sensitivity regression — 2026-12-26

- Extended `test_linked_settlement_bank_transaction_cannot_be_ignored_or_rewritten` with a bank CSV fixture whose external payout reference differs from the immutable settlement batch only by letter case.
- A direct database insert into `financial_commerce_settlement_bank_matches` must be rejected before the supported exact-reference `linkBankPayout()` path is exercised. This specifically guards against a case-insensitive MySQL text collation weakening provider-reference comparison.
- Validation is pending on GitHub Actions for the resulting code commit. No SQLite/MySQL execution result is claimed until current-head workflows finish.


### Cross-representation refund source integrity — 2026-12-26

- Added a SQLite/MySQL insert trigger to the settlement line-match table that rejects matching a customer credit note when any of its immutable refund records are already matched, and rejects matching a refund record when its parent credit note has already been matched.
- The migration preflights existing data and fails closed if both representations are already linked. Rollback keeps the additional trigger while any settlement evidence exists and only drops it after the evidence tables are empty.
- Extended `test_refund_record_settlement_match_is_safe_to_retry` with a direct database insert attempt that bypasses the service and tries to match the parent credit note after its refund record is linked. The database must reject this duplicate representation.
- Exact-head SQLite, MySQL 8.4 and Security Audit are required; source inspection alone is not a pass.


### Exact payout-reference mutation and fixture correction — 2026-12-26

- Corrected the case-sensitivity regression fixture so it temporarily changes the imported bank reference to a lowercase variant, proves a direct settlement-bank-match insert is rejected, restores the exact original reference, and then exercises the successful service link. The successful-link flow no longer receives the intentionally mismatched reference.
- Hardened linked-bank update triggers to compare external references byte-for-byte on both SQLite and MySQL. Added a case-only mutation attempt after settlement linking so a case-insensitive MySQL collation cannot weaken immutable payout provenance.
- Exact-head CI for the previous commit is superseded by this correction; all full-suite and migration rollback/reapply results must be collected again for the new head.


### Cash shift currency and exact-precision regression coverage — 2026-12-26

- Extended `test_cash_shift_rejects_negative_opening_and_closing_balances` to cover rejection of a foreign-currency drawer and opening balances beyond the Workspace currency precision, with no shift created for invalid input.
- Added `test_cash_movement_rejects_foreign_currency_and_excess_precision` to verify that cash movement rejects a currency different from the Workspace base currency and rejects amounts that would require silent rounding. The same test records one valid movement, closes the shift at the exact ledger-backed balance, and asserts a zero discrepancy.
- Validation at commit creation: static source review only. The previous exact-head run for `5a58294b9773a065f7094e48330ebf23ed4ace64` had Security Audit success; the complete SQLite and MySQL 8.4 PHPUnit suites were still in progress. This new test commit supersedes those runs; no PHPUnit, frontend, or migration rollback/reapply pass is claimed yet.
- Files changed: `tests/Feature/Operations/SharedOperationsServiceTest.php`, this checkpoint.
- Next: collect fresh exact-head SQLite/MySQL results, including the new cash precision test and migration rollback/reapply. Fix only reproduced failures.


### Open cash-shift opening evidence guard — 2026-12-26

- Extended `2026_12_26_000200_enforce_cash_shift_immutable_evidence.php` with SQLite/MySQL update guards for open shifts. The only permitted update is a complete `open → closed` transition; the shift ID, tenant/workspace, branch, financial account, opened-by identity, opening amount, opened-at timestamp and creation timestamp must remain unchanged.
- The database rejects attempts to edit opening evidence, leave an open shift in a modified state, or set `status=closed` without a complete closing snapshot and closer/timestamp. The existing valid close path remains permitted; closed shifts remain immutable.
- Added `test_open_cash_shift_rejects_mutation_of_its_opening_evidence`, covering direct changes to opening amount, account, opened-at and incomplete direct closure, followed by a successful application-level close with unchanged opening evidence.
- Validation is source review only; the previous HEAD's full SQLite/MySQL suites were still queued/in progress. The new commit requires fresh exact-head CI and migration rollback/reapply.


### Cash-shift insert-state guard — 2026-12-26

- Added SQLite/MySQL `BEFORE INSERT` guards to require every new cash-shift record to start in `open` state with a non-negative opening amount and no closer, close timestamp or closing reconciliation snapshot. Direct creation of an already-closed shift is rejected.
- Added the new trigger to rollback cleanup; rollback remains blocked while any cash-shift or movement history exists.
- Extended `test_open_cash_shift_rejects_mutation_of_its_opening_evidence` to attempt a direct closed-shift insert with forged close snapshots and assert the database rejects it before the normal application-managed open-to-close transition.
- Validation: source review only; the exact-head CI for this change must validate both SQLite and MySQL trigger DDL plus the cash-shift tests and rollback/reapply.

### Exact-head financial/commercial CI triage — 2026-12-26

- Branch: `feature/lenya-financial-commercial-platform`.
- HEAD at triage: `016d84d0b2635b8190b09a24a101fbaba1f86bc8` (`fix(operations): reject forged cash shift snapshots`).
- `development` observed at `7bc174e88a8698db4b5bcf21728b3f4e1a69cc7f`; `main` observed at `0339f608ea3055254128e7008210a1311838a14d`.
- Compare to development: `diverged`, 1,746 ahead / 1,553 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No synchronization was attempted.
- PR #180 remains open/unmerged and still targets `main`; no PR retarget, rebase, merge, cherry-pick or force-push was performed.
- Exact-head Security Audit runs `52032615953` (pull request) and `52032608962` (push) succeeded. Tests run `52032608956` was pending at the last poll.
- Exact-head MySQL 8.4 run `52032608958`: initial migrations succeeded; migration rollback/reapply step succeeded; complete Laravel suite failed with **2,153 passed, 3 failed, 3 skipped** (25,184 assertions). Failures were isolated to `CommerceSettlementReconciliationTest`:
  1. `test_refund_record_settlement_match_is_safe_to_retry`: direct insert of a parent credit-note representation was not rejected by the new cross-representation refund-source trigger.
  2. `test_database_rejects_cross_tenant_commerce_settlement_bank_match`: fixture ingestion failed before reaching the intended cross-tenant database guard because it puts a fee on a `sale` line, while the domain contract requires fees as separate `fee` lines.
  3. `test_linked_settlement_bank_transaction_cannot_be_ignored_or_rewritten`: same invalid mixed sale/fee fixture shape, before the payout-evidence guard assertions.
- Relevant files inspected: `database/migrations/2026_12_26_000400_enforce_commerce_settlement_bank_scope.php`, `app/Services/Financial/WorkspaceCommerceSettlementService.php`, and `tests/Feature/Financial/CommerceSettlementReconciliationTest.php`. No source code or tests were changed in this triage step; this commit records findings only.
- Implementation estimate remains 75% overall (Financial 97%, Commercial 68%, Integrations 92%, Platform 42%); these are implementation estimates, not test coverage or merge-readiness.
- Next: repair the two invalid test fixtures by separating fee lines; diagnose and fix why the MySQL refund-source trigger did not reject the cross-representation insert; rerun exact-head MySQL and SQLite quality suites plus rollback/reapply; then resume the financial/commercial matrix.
- Official tax rules/vectors, production HSM/KMS, authorized provider sandbox, legal retention confirmation, real restore/RPO/RTO evidence and SLA remain owner/customer-evidence gates. Do not mark the branch merge-ready until CI, topology and the incorrect PR target are resolved under explicit owner direction.
- `main` and `development` remain unchanged by this triage; no merge was performed.


### Exact-head MySQL settlement regression triage — 2026-12-27

- MySQL 8.4 run `52032608958` completed all migrations and migration rollback/reapply, then ran 2,153 tests / 25,184 assertions: 3 failed, 3 skipped. Security Audit `52032608962` succeeded. SQLite run `52032608956` was still pending at last poll.
- The two bank-payout regression fixtures used a `sale` line carrying a fee, contrary to the settlement contract which requires fees to be separate `fee` lines. Corrected both fixtures to a fee-free sale of 9.0000 against a 9.0000 payout.
- Root cause of the MySQL refund-source regression: the MySQL-specific `fin_commerce_settlement_refund_source_insert` trigger block had been placed inside the SQLite driver branch, so MySQL never installed the cross-representation guard. Moved the MySQL DDL into the MySQL branch; the SQLite trigger remains in the SQLite branch.
- Next: run exact-head SQLite/MySQL and Security Audit after this correction. The prior 2,153/3-failure MySQL result is historical and does not validate the corrected code. Do not mark the branch merge-ready until corrected CI passes and PR #180's base/history divergence is resolved with owner authorization.


### Receipt-scoped supplier credit notes — 2026-12-27

- Added nullable, tenant/workspace-scoped \`purchase_receipt_item_id\` provenance to purchase return lines, with a composite foreign key to the exact purchase receipt item. Rollback is blocked once allocation evidence exists.
- Supplier-credit returns now resolve one posted payable and its exact purchase receipt, allocate every returned order line to a matching receipt item, enforce receipt-level remaining quantity, and fail closed for ambiguous historical return lines on multi-receipt orders. Existing single-receipt requests remain compatible when exactly one receipt item can be inferred.
- Financial posting now validates the selected payable against that receipt and verifies returned quantity against receipt/payable line quantities before adjusting the payable and journal.
- Purchasing page data now lists all eligible receipt-specific posted payables, exposes receipt-line balances, and blocks options where legacy unallocated multi-receipt return history makes the available quantity ambiguous. The UI sends exact receipt-item allocation and caps quantity inputs against that receipt.
- Added a multi-receipt regression that posts two receipt payables, verifies both are selectable, rejects a cross-receipt allocation, and verifies a valid allocation reduces only the selected payable.
- Exact-head application tests, MySQL migrations, and rollback/reapply are pending after this commit. No local PHP runtime was used; results will be recorded from CI.
- Feature branch HEAD before the first part of this stage was \`46970895f5e733395f5700661fbf0ac3e976f581\`; current intermediate commits: \`477af705ae8cef9849df762f85a1f29ced10faf8\` and \`b3c183e2b1cbd61383424b654763e7bb4f28a9f6\`. Changes are confined to \`feature/lenya-financial-commercial-platform\`; \`main\` and \`development\` were not targeted. PR #180 remains open and unmerged with its existing base; no merge or PR retarget was performed.


### UI and transaction-scope repair — 2026-12-27

- Rebuilt the purchasing operations UI from the pre-stage file before applying receipt allocation changes. The first implementation had inserted a JSX fragment into the purchase-receipt workflow and a receipt field into the sales-return payload; both mistakes are removed.
- The purchase-return quantity controls and submit payload now use the selected payable's receipt-item balances; sales-return behavior and purchase receiving/weight workflows are restored unchanged.
- Captured the supplier-credit selection flag in the returnPurchase transaction closure so receipt allocation is actually reached without an undefined variable.
- The initial frontend-format CI run on ef7e8a72d8af993739a78ca37632c66536c66549 failed to parse the malformed JSX (around line 4752). This repair is committed separately; exact-head CI is required to validate it.


### Receipt allocation hardening — 2026-12-27

- Replaced an unavailable decimal aggregation helper in FinancialDocumentService with explicit Decimal addition over receipt-scoped return quantities.
- Page data now treats legacy return history as ambiguous when one receipt contains repeated rows for the same order item, matching the backend fail-closed behavior.
- Changing the supplier payable selection now resets return quantities to the exact selected receipt's available balances (or aggregate availability when no supplier credit is selected), preventing stale quantities from a previous receipt selection.
- The first corrected UI format job succeeded; the broader tests/MySQL jobs were cancelled when the formatter automation created its follow-up formatting commit. A fresh exact-head CI run is required after this hardening commit.


### Receipt option grouping correction — 2026-12-27

- Preserved the receipt identifier in each mapped receipt-item row before grouping the collection by receipt ID. Without the grouping key, the query would have returned empty receipt-item arrays for each payable despite valid SQL results; the multi-receipt regression now exercises this data contract.


### Database-enforced purchase return allocation provenance — 2026-12-27

- Added MySQL 8.4 and SQLite insert triggers that require a non-null receipt allocation to point to a receipt item whose order item and parent receipt belong to the same purchase order as the return header; installation first checks existing allocation rows.
- Purchase return item rows are now append-only immutable stock/accounting evidence at database level on both supported engines. The rollback path refuses to remove the guards while any return item row remains.
- Extended the multi-receipt regression with a second purchase order and an attempted direct SQL cross-order receipt allocation, plus a direct attempt to clear the persisted receipt link. Both must fail at the database layer, leaving the original allocation unchanged.
- Exact-head MySQL/SQLite tests and migration rollback/reapply are pending. The preceding code head `39d9716c2004781e70d926c8088e610ede09db5a` has MySQL initial migrations passing and full Laravel suite in progress; its results do not validate this new migration/trigger stage.


### Namespace syntax correction — 2026-12-27

- Corrected doubled namespace separators in the new migration and its regression exception handlers before allowing CI to validate the stage. No runtime test result is claimed until the new exact-head workflows finish.


### Purchase return header immutability — 2026-12-27

- Added SQLite/MySQL guards preventing purchase return headers from being rebound, edited or deleted after creation. The sole allowed header update is the one-time `NULL → ledger_entry_id` transition when a matching immutable cash-refund or supplier-credit journal record already exists.
- Added regression coverage proving an attempt to retarget an issued purchase return to a different valid purchase order in the same workspace is rejected and the original order/journal linkage remains unchanged.
- This closes the parent-cascade loophole around immutable return-line evidence while preserving the financial posting sequence, which writes the verified journal link after the refund/credit evidence row exists.


### Complete purchase return parent-scope guard — 2026-12-27

- Expanded the database insert guard to validate every purchase return line, including cash-return lines without a receipt allocation: the order item must belong to the purchase order referenced by its return header. When a receipt ID is present, the receipt item must also belong to that same order and exact order item.
- Added a header insert-state trigger so direct inserts cannot pre-forge `ledger_entry_id`; the only valid financial link remains the one-time verified update after an immutable refund/credit-note record is created.
- Added a direct SQL regression for cross-order return-line insertion with a null receipt item, alongside the foreign receipt allocation case.


### Engine-specific trigger SQL correction — 2026-12-27

- Replaced the prior assembled trigger block with explicit SQLite and MySQL implementations. SQLite now uses `WHEN ... BEGIN SELECT RAISE(...)`, while MySQL uses `BEGIN IF ... SIGNAL ... END IF; END`; the scope rule is identical on both engines and applies to all return lines, whether or not a receipt item is supplied.
- Added a direct regression for an unallocated line that references an order item from a different purchase order. This fix supersedes the earlier mixed-engine SQL in commit `5ebf15cbb6882b0e8c3b28858b73a4ab6fb0ee94`; no tests are claimed for that intermediate migration.


### Sales return database evidence protection — 2026-12-27

- Added MySQL/SQLite preflight and database guards for sales-return lines: each line must point to a sale-order item belonging to its parent sales order; line updates/deletes are blocked.
- Sales-return headers now reject pre-forged ledger links, edits to identity/order/idempotency/reason/actor/time fields, and deletion. The only permitted financial linkage is a one-time NULL-to-journal transition when an exact immutable financial_receivable_credit_notes row already references that return and journal.
- Preserved the existing two-step sale-return accounting flow: a single first allocation of order_discount_amount is accepted while the header is unposted/unlinked, and a later verified journal link is accepted. Subsequent discount edits or journal rewrites are rejected.
- Added a feature regression with a posted customer sale, successful return/credit note, a second sale in the same workspace, and direct SQL attempts to add a foreign order item, rewrite/delete return lines, retarget/delete the return header. Each attempt must fail and the original evidence must remain intact.
- Exact-head SQLite/MySQL workflows and migration rollback/reapply are required before counting this stage as validated. No local PHP/database runtime was available in this session.
- Prior exact-head financial-return guard migration 7d90b9eb45a34d0cc790ec76210fec71efd666f2 had MySQL initial migrations passing; full Laravel suite and rollback/reapply were still running at time this stage was prepared and are not represented as a pass for this new stage.


### Outgoing multi-payable cheque regression — 2026-12-26

- Added an end-to-end feature test for an issued outgoing cheque allocating 8.00 USD across two posted supplier payables (5.00 + 3.00).
- The regression verifies both payable balances and the two payment rows after settlement, then reverses the cheque settlement, retries the exact reversal, and verifies both payable balances return to zero with both payment records marked reversed.
- This test adds explicit outgoing direction coverage alongside the existing incoming multi-document and multi-reversal cheque scenarios.
- Validation status for previous HEAD \`be9b01296320cbe8756fab8c50c6cf3f52085fdb\`: security audit succeeded; full Tests and Operations MySQL workflows were still in progress at last poll. This new regression has not yet been executed; exact-head CI is required.


### Supplier-credit posting closure fix — 2026-12-26

- Final code review found the receipt-item join in `postPurchaseReturnSupplierCreditNote` referenced the selected `$payable` inside a PHP closure without capturing it. The closure now explicitly captures the selected payable; this prevents an undefined-variable failure while preserving the exact receipt scope.
- The outgoing multi-payable cheque regression was added in the preceding commit. The current exact-head workflow run is being refreshed after this runtime correction; no new test pass is claimed until it finishes.


### Purchase-return idempotency regression repair and exact-head validation — 2026-12-27

- Active branch: `feature/lenya-financial-commercial-platform`.
- Source implementation commit: `7d3a1ad0326b878f5ad11bbed37518ad7f1385e3`.
- Fixed `SharedOperationsService::returnPurchase`: the tenant/workspace-scoped idempotency lookup and payload-hash comparison now run immediately after the purchase-order scope/status check and before looking up the selected supplier payable or receipt. An exact retry is acknowledged without depending on mutable payable status; a changed payload using the same key reliably returns an `idempotency_key` validation error, even when its changed payable reference is invalid.
- Changed source: `app/Services/Operations/SharedOperationsService.php`. Existing regression: `tests/Feature/Operations/SharedOperationsServiceTest.php::test_purchase_return_supplier_credit_note_reduces_the_matching_payable_and_posts_wac_journal_once`.
- Root-cause evidence on prior exact HEAD `d457bf470bc1dfb3e6cec5d02063ebc24e6399f2`: SQLite full suite failed only this regression (2,160 passed, 32 skipped, 1 failed); MySQL 8.4 full suite also failed the same assertion (2,157 passed, 3 skipped, 1 failed; 25,204 assertions). The assertion expected the changed request to fail under `idempotency_key`, but payable lookup ran first and returned the wrong validation field.
- Exact-head security audits for `7d3a1ad0326b878f5ad11bbed37518ad7f1385e3`: push run `52099996603` and follow-up security run `52099999664` both **success**.
- Exact-head application validation at checkpoint time: SQLite test run `52099996611` was still running its full PHPUnit suite; MySQL 8.4 run `52099996656` was still running the full Laravel suite. No pass is claimed until both complete. The test/format and MySQL workflows are path-filtered to source/test files; this checkpoint-only update does not change application sources.
- Branch governance snapshot: `development` = `0139988e699a88ae8761c08e6b737bb18c1ac305`; `main` = `0339f608ea3055254128e7008210a1311838a14d` (unchanged); feature HEAD = `7d3a1ad0326b878f5ad11bbed37518ad7f1385e3`.
- Comparison with current development: **1,765 ahead / 1,684 behind**, status `diverged`; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase, merge, cherry-pick or force-push was performed.
- PR #180 remains open and unmerged, but currently targets `main` rather than `development`; it lists 1,136 changed files. Do not merge it. The PR target and large divergence must be explicitly reconciled before any integration; a green test run alone does not make this branch merge-ready.
- Conservative mission estimate remains **75% overall** (Financial 97%, Commercial 68%, Integrations 92%, Platform 42%). Remaining work includes the cross-module commercial reconciliation/concurrency matrix, genuinely verified provider sandboxes/adapters, production restore/RPO/RTO evidence, approved retention/legal and support/SLA policies, and complete current-head SQLite/MySQL/frontend/browser validation.
- Next: collect the exact-head SQLite/MySQL outcomes; fix only reproduced failures; append the results here; then finish the remaining commercial and platform-owned tasks. Keep `main` and `development` untouched and do not merge without explicit owner approval.


### Cross-engine purchase-return receipt-allocation rollback correction — 2026-12-27

- Active feature branch: `feature/lenya-financial-commercial-platform`; latest source HEAD at this checkpoint: `32105287b35078a294323d7fab6b64a152a54957`.
- Related source commits:
  - `7d3a1ad0326b878f5ad11bbed37518ad7f1385e3`: fixes purchase-return replay/idempotency validation ordering in `app/Services/Operations/SharedOperationsService.php`.
  - `7ecb610891c6237bb7bd69cc30b3710755d2fe7b`: first makes the receipt-allocation FK rollback use column-based removal for SQLite.
  - `444d049e79396d9744282760420f1a9cb7c6ad7e`: intermediate attempt to preserve MySQL's custom FK name; its Actions were cancelled when the follow-up correction was pushed. Do not treat it as validated.
  - `32105287b35078a294323d7fab6b64a152a54957`: final driver-aware rollback correction and PHP syntax correction in `database/migrations/2026_12_27_000100_add_receipt_allocation_to_purchase_return_items.php`.
- Final rollback strategy:
  - SQLite removes the composite FK by constrained columns `tenant_id, workspace_id, purchase_receipt_item_id` because its grammar does not support dropping the custom FK by name.
  - MySQL removes the FK by the exact custom name registered by `up()`: `ops_purchase_return_receipt_item_fk`. This avoids the convention-name mismatch that would occur if a columns array were passed to MySQL.
  - Unsupported engines fail explicitly; the evidence-preservation guard still blocks rollback when receipt allocations exist.
- Validation:
  - Security Audit on exact final HEAD `32105287b35078a294323d7fab6b64a152a54957`: runs `52100911160` and `52100918247` both **success**.
  - On preceding SQLite-compatible code HEAD `7ecb610891c6237bb7bd69cc30b3710755d2fe7b`, full SQLite PHPUnit suite and purchase-receipt integrity step both **success**. The SQLite branch of `down()` is unchanged in final HEAD `3210528`; the broader workflow regression step was still running when last checked, and SQLite migration rollback/reapply had not yet run.
  - Exact final HEAD `3210528`: Operations MySQL run `52100911166` has initial MySQL 8.4 migrations **success** and the complete Laravel suite **in progress**; its migration rollback/reapply step has not yet run.
  - Exact final HEAD `3210528`: Tests run `52100911299` is **pending**; no exact-HEAD full SQLite/quality/frontend/OpenAPI/build result is claimed.
  - The intermediate `444d049` test/MySQL/security runs were cancelled by the subsequent syntax correction; they are not validation evidence.
- Latest branch governance snapshot: feature HEAD `32105287b35078a294323d7fab6b64a152a54957`; `development` HEAD `72955c789733d6b025376221c5e395cad7d0322e`; `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`. No changes were made to `development` or `main`.
- Current comparison with development: **1,769 ahead / 1,688 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase, merge, cherry-pick or force-push was performed.
- PR #180 remains open and unmerged, points to the exact feature HEAD, but its base remains `main` instead of `development`; it lists 1,136 changed files. No target change or merge was performed.
- Mission estimate remains **75% overall** (Financial 97%, Commercial 68%, Integrations 92%, Platform 42%); these are implementation estimates, not test coverage or readiness.
- Remaining owner/environment gates: actual provider API/version selection and isolated Sandbox credentials; official tax/fiscal rulebook and conformance vectors; HSM/KMS custody and key-rotation approval; legal retention/hold policy; production encrypted backup/object-storage restore evidence with approved RPO/RTO; support/SLA ownership; local WAMP/browser RTL, responsive, keyboard and end-to-end acceptance.
- Next: collect the final-HEAD `3210528` tests and MySQL 8.4 full-suite plus rollback/reapply results; fix only reproduced failures; then agree a safe integration plan for the severe history divergence and incorrect PR base. Keep `main` and `development` untouched; do not merge or retarget PR #180 without explicit owner approval.


### Exact-head formatter correction and cross-engine validation update — 2026-12-27

- Latest source implementation commit: `489663b263ea2b3c064f890ff7c3126a8341547f`.
- Updated `database/migrations/2026_12_27_000100_add_receipt_allocation_to_purchase_return_items.php` to satisfy the repository Pint rule by using the unqualified imported/global `RuntimeException` style. This is formatting-only; the driver-specific rollback behavior from `3210528` remains unchanged.
- Confirmed final migration behavior:
  - SQLite removes the composite FK by constrained columns.
  - MySQL drops the exact custom FK name `ops_purchase_return_receipt_item_fk`.
  - Rollback fails closed when immutable receipt allocation evidence exists; unsupported engines are rejected.
- Exact prior code-head validation evidence:
  - `7ecb610891c6237bb7bd69cc30b3710755d2fe7b`: complete SQLite PHPUnit, purchase-receipt integrity, workflow regression and SQLite migration rollback/reapply all **success**. Frontend `npm ci` and Wayfinder generation also **success**. Static quality alone failed on the now-corrected RuntimeException style; OpenAPI/frontend contract/build steps were skipped after that failure.
  - `32105287b35078a294323d7fab6b64a152a54957`: MySQL 8.4 initial migrations **success**; MySQL migration rollback/reapply **success**; full Laravel suite was cancelled before a complete result when a subsequent source correction superseded the run. SQLite full PHPUnit was running at last poll; exact-head style check still needed the formatting correction.
- Exact source HEAD `489663b263ea2b3c064f890ff7c3126a8341547f`:
  - Security Audit runs `52101338504` and `52101331092` **success**.
  - Operations MySQL run `52101331084`: initial MySQL 8.4 migrations **success**; full Laravel suite **in progress** at last poll; rollback/reapply step not yet reached.
  - Tests run `52101331138` remained **pending/queued** at last poll; exact-head SQLite quality, Pint, OpenAPI, frontend contract and build are not yet claimed as passing.
- No local PHP/Composer/PHPUnit/MySQL/Node/browser runtime is available in this session; validations are from GitHub Actions only.
- Governance snapshot at source HEAD `489663b263ea2b3c064f890ff7c3126a8341547f`: development `72955c789733d6b025376221c5e395cad7d0322e`; main `0339f608ea3055254128e7008210a1311838a14d` (unchanged). Feature vs development remains `diverged`, **1,771 ahead / 1,688 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains open and unmerged, points at the feature branch, but still targets `main` rather than `development`; 1,136 changed files. No PR retarget or merge was performed.
- Implementation estimate remains **75% overall** (Financial 97%, Commercial 68%, Integrations 92%, Platform 42%). External/owner-gated readiness remains: concrete external provider selection and Sandbox credentials; official tax/fiscal protocol and conformance vectors; HSM/KMS/key-custody and rotation approval; approved legal retention/hold policy; actual production encrypted backup/object-store restore with approved RPO/RTO; support/SLA ownership; local WAMP/browser RTL, responsive, keyboard and E2E sign-off.
- Next: collect the exact-`489663b` SQLite quality and MySQL 8.4 full-suite/rollback outcomes; fix only reproducible regressions; then agree an owner-authorized integration plan for the severe history divergence and incorrect PR base. Keep `main` and `development` untouched; do not merge or retarget PR #180 without explicit approval.


### Platform Admin allowlist failure-path regressions — 2026-12-27

- Latest source/test commit: `4edd4017e0ab7f12b9465f604225f4f4d9c9bbf2`.
- Extended `tests/Feature/PlatformAdmin/PlatformAdminSetupCommandTest.php` with three deterministic tests:
  1. Reject invalid administrator ID `0` and preserve the original environment file byte-for-byte.
  2. Reject a missing environment file without creating it.
  3. Create a missing `GROWTH_PLATFORM_ADMIN_IDS` setting while preserving preceding environment content and deduplicating configured IDs before appending the new administrator ID.
- The allowlist writer itself was not changed; existing validation and locking implementation remains under test.
- Exact-head CI for `4edd4017e0ab7f12b9465f604225f4f4d9c9bbf2`:
  - Security Audit runs `52101717633` and `52101713523` **success**.
  - Tests run `52101713409` remained **pending/queued** at last poll.
  - Operations MySQL run `52101713382` was in progress at its MySQL 8.4 migration step; no PHPUnit or rollback/reapply result yet.
- Older, non-final evidence: SQLite PHPunit, purchase receipt, workflow regression and migration rollback/reapply passed on code HEAD `7ecb610`; static quality had only the subsequently fixed migration formatting failure. That run does not include these three new tests. The code-head `3210528` MySQL run's migration rollback/reapply step succeeded, but its full Laravel suite was cancelled before completion. The later exact `489663b` validation was cancelled when this test-only commit superseded it.
- Governance: current feature HEAD `4edd4017e0ab7f12b9465f604225f4f4d9c9bbf2`; last confirmed `development` `72955c789733d6b025376221c5e395cad7d0322e`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison last returned **1,773 ahead / 1,689 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains open/unmerged and still targets `main` rather than `development`; no retarget, rebase or merge was performed.
- Next: collect tests and MySQL results for `4edd401`; fix only reproduced failures. Keep the 75% implementation estimate conservative until further commercial/platform-owned implementation is complete. External integration, legal, key-custody, production recovery and support approvals remain owner-gated; branch is not merge-ready while validation, divergence and the wrong PR base remain unresolved.


### Governance and pending CI refresh after allowlist tests — 2026-12-27

- Latest source/test commit: `4edd4017e0ab7f12b9465f604225f4f4d9c9bbf2`; latest checkpoint commit before this update: `367707353bf8dcec3438a521caff59146b48b542`.
- New tests in `tests/Feature/PlatformAdmin/PlatformAdminSetupCommandTest.php`: invalid administrator ID rejection with byte-for-byte file preservation; missing environment file refusal without implicit creation; and missing-setting append that preserves prior environment content and deduplicates configured IDs.
- The allowlist test commit triggered fresh runs. Exact `4edd401` Security Audit runs `52101717633` and `52101713523` both **success**. Operations MySQL run `52101713382` passed initial PHP install and was running the full Laravel suite against MySQL 8.4 at last poll. Tests run `52101713409` remained **pending/queued**; the older SQLite Tests run `52100911299` was still running workflow regression after its full PHPUnit and receipt-integrity steps succeeded. No complete exact-`4edd401` SQLite result is claimed.
- The preceding exact source commit `489663b` had Security Audit success; its SQLite/MySQL application runs were cancelled when the three allowlist tests were added. The formatting-only migration fix is included in `489663b` and was not reverted.
- Latest branch refs at update: feature `367707353bf8dcec3438a521caff59146b48b542`, development `e5eaa9097311632e523904caef32f61e7f10339c`, main `0339f608ea3055254128e7008210a1311838a14d`. Development advanced independently during this task; no commits or changes were made to it. Main remains unchanged.
- Compare to development: **1774 ahead / 1690 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase, merge, cherry-pick or force-push was performed.
- PR #180: state `open`, merged `false`, base `main`, head `367707353bf8dcec3438a521caff59146b48b542`, changed files `1136`. It still targets `main`, not `development`; no retarget or merge was performed.
- Overall mission estimate remains **75%** (Financial 97%, Commercial 68%, Integrations 92%, Platform 42%). External provider selection/Sandbox, official tax rules/vectors, HSM/KMS custody, legal retention, production restore/RPO/RTO, support/SLA and local WAMP/browser acceptance remain gated by owner decisions/evidence.
- Next: collect the pending exact-`4edd401` SQLite and MySQL results; fix only reproducible failures; then resolve the integration topology/PR base only with explicit owner authorization. Keep `main` and `development` untouched.

### Allowlist regression formatting repair and exact-head validation refresh — 2026-12-27

- Active branch: `feature/lenya-financial-commercial-platform`.
- Latest feature HEAD: `e4a36beed4730516911cd06381d92c69661dfe48` (`style(platform-admin): format allowlist writer regression tests`).
- Root cause on preceding source/test HEAD `4edd4017e0ab7f12b9465f604225f4f4d9c9bbf2`: the application test suite, workflow regressions, SQLite migration rollback/reapply and the full Operations MySQL 8.4 job succeeded, but the aggregate Tests workflow stopped at the changed-file Pint check. The only reported formatting issue was Laravel concatenation spacing and duplicate blank lines in `tests/Feature/PlatformAdmin/PlatformAdminSetupCommandTest.php`.
- Applied the exact Pint formatting correction in `e4a36be`; no behavior or assertions were changed.
- Exact `e4a36be` CI at checkpoint update:
  - Security Audit run `52161430456`: **success**.
  - SQLite Tests run `52161424538`: in progress in the full PHPUnit suite; no final result yet.
  - Operations MySQL 8.4 run `52161424407`: in progress in the complete Laravel suite; no final result yet.
- No local PHP/Composer/PHPUnit/MySQL/Node/browser runtime is available in this session. No local test result is claimed.
- Latest observed refs: feature `e4a36beed4730516911cd06381d92c69661dfe48`; development `cf6bd68a21addeb577d85fd72d3226de75b93df5`; main `0339f608ea3055254128e7008210a1311838a14d`. Only the feature branch was updated; development and main were read-only and remain unchanged by this work.
- Feature vs development remains severely `diverged`: **1,776 ahead / 1,694 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; GitHub reports 300 changed files. No rebase, merge, cherry-pick, force-push or PR retarget was performed.
- PR #180 remains open and unmerged, and its base is `main` rather than `development`. This incorrect target and the large history divergence prevent a merge-ready claim; resolving either requires an explicit owner-approved integration plan.
- Conservative implementation estimate remains **75% overall** (Financial 97%, Commercial 68%, Integrations 92%, Platform 42%). External provider sandbox credentials, approved tax/fiscal policy, production backup/object restore and RPO/RTO evidence, legal retention/hold policy, HSM/KMS custody and support/SLA ownership remain unverified or owner-gated.
- Next: collect exact-`e4a36be` SQLite and MySQL results; fix only reproducible failures; continue the commercial reconciliation and platform controls; then document an integration plan without changing protected branch refs or PR target.

### Supplier credit-note versus payable-payment concurrency coverage — 2026-12-27

- Latest code/test HEAD: `6b6fecbdaef71336a2d3545514c564b403d908b7`; new regression test: `test_supplier_credit_note_and_payable_payment_race_never_overconsume_open_payable_balance` in `tests/Feature/Operations/OperationsConcurrencyTest.php`.
- The test runs an independent supplier-credit purchase return and a payable payment against the same original payable. Both operations are individually valid at the initial balance, while their combined amount exceeds it. It asserts one success, one expected business conflict, no deadlock, and a non-negative final payable balance with exactly one matching immutable evidence record.
- Lock-order review confirmed the write-enabled `SharedOperationsService::context()` obtains the Workspace row lock before purchase-order/payable locks. No production lock-order change was necessary; this increment adds direct cross-operation concurrency regression coverage only.
- Validation for exact `6b6fecb` at update: Tests run `52161948121` pending/in progress; Operations MySQL 8.4 run `52161948116` in progress; Security Audit run `52161953121` in progress. Final results are not yet available.
- Latest observed refs: feature `6b6fecbdaef71336a2d3545514c564b403d908b7`; development `16f468048fc5cc344733b2f2ea81fa781a08f373`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development remains `diverged`: **1,779 ahead / 1,699 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; GitHub reports 300 changed files. PR #180 remains open/unmerged, targets `main`, and reports 1,136 changed files. No retarget, rebase, merge, cherry-pick or force-push was performed.
- No changes were made to `development` or `main`. Continue to treat the 75% overall implementation estimate as provisional and keep external provider credentials/sandbox, approved statutory policy, production restore/RPO/RTO, key custody, legal retention and support ownership as explicit release gates.
- Next: collect the exact-head CI results, resolve any reproducible failure, then proceed with remaining commercial/platform coverage. Do not claim merge readiness until the approved target-branch integration plan and divergence are addressed.

### POS channel settlement coverage and platform payment-health observability — 2026-12-27

- Active feature branch: `feature/lenya-financial-commercial-platform`.
- Latest code/test HEAD before this checkpoint: `e61d858046d8982e475f67519ef79ffa50313b15`.
- Commercial/POS regression coverage added in `tests/Feature/Financial/CommerceSettlementReconciliationTest.php`:
  - Creates and posts a POS sale with a stable external order reference and full cash payment to a POS clearing account.
  - Imports a provider settlement line with the exact external order reference.
  - Verifies the sale candidate, idempotent line match, exact bank payout-reference/amount match and idempotent payout link.
  - Asserts reconciliation evidence does not create another ledger/revenue entry.
- Platform payment-health additions:
  - `gateway_unknown_older_than_30m`: aggregates ambiguous provider outcomes separately from old pending and failed payments; this is not reported as a confirmed payment failure.
  - `vandar_withdrawals_awaiting_reconciliation`: counts Vandar payments with a persistent withdrawal ID and pending/gateway_unknown status; does not expose customer, tenant or provider transaction identifiers.
  - Both fields are wired into the Platform Admin dashboard, regression tests and `docs/platform/billing-health-observability.md`.
- Exact-head security check for `e61d858`: Security Audit runs `52166156675` and `52166149959` both **success**.
- Validation status at checkpoint:
  - Earlier SQLite run `52165491438` on intermediate code head `4788924419e0b69c9113ee21c9b4c1a876db25c3` executed 2,165 tests / 25,687 assertions and reported one failure: the test's expected payment-metric key list predated the new `gateway_unknown_older_than_30m` field. That run began before the paired test update was pushed; it is not the final branch validation.
  - Later Tests run `52165667017` on `2cdeb867ce91e9c8e2fc05c2bc8cdadcb4a19b22` is in progress in the full SQLite PHPUnit suite. This head includes the updated metric keys and Vandar backlog fixture/assertion, but predates the new POS regression.
  - Exact `e61d858` Tests run `52166149966` is pending behind the previous Tests run.
  - Exact `e61d858` Operations MySQL 8.4 run `52166149938` is in progress in the complete Laravel suite.
  - Exact `e61d858` Security Audit is **success**.
  - Frontend formatter run `52165667040` on `2cdeb867` completed Oxfmt write/check successfully, then failed at its stale-HEAD guard before committing because the branch had advanced during the run. No formatter bot push was made.
- No local PHP/Composer/PHPUnit/MySQL/Node/browser runtime is available in this session; no local test result is claimed.
- Latest observed refs before this checkpoint: feature `e61d858046d8982e475f67519ef79ffa50313b15`; development `adc576d355d5a3cad05a75696de9392c758eb2db`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development remains severely `diverged`: **1,790 ahead / 1,706 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; GitHub reports 300 changed files.
- PR #180 remains open/unmerged and still targets `main`, not `development`; head is `e61d858` and GitHub reports 1,136 changed files. No target change, rebase, merge, cherry-pick or force-push was performed.
- Main and development were read-only throughout this work. Do not merge or retarget PR #180 without explicit owner approval.
- Overall mission estimate remains conservatively **75%**: Financial 97%, Commercial 68%→approximately 70% implementation coverage after POS reconciliation tests, Integrations 92%, Platform 42%→approximately 45% after payment-health metrics. These are implementation estimates, not evidence of production readiness.
- External provider sandbox credentials/adapters, approved statutory/tax rules, production backup/object restore and RPO/RTO evidence, HSM/KMS custody, legal retention/hold policy and support/SLA ownership remain owner-gated.
- Next: collect the pending SQLite/MySQL results on exact `e61d858`; fix only reproduced failures; re-run the full checks after any fix. A branch integration plan is still required before the branch can truthfully be called merge-ready.

### Follow-up: gateway-unknown timestamp fixture correction and exact-head rerun — 2026-12-27

- Latest implementation/test commit: `88dbd994424553d4db9949dc00508ec13d2a5451`.
- SQLite Tests run `52165667017` on `2cdeb867ce91eda1eae914fe23e6754851c38faa` completed with 2,165 tests, 25,677 assertions and one failure at `PlatformAdminCapacityMetricsTest::test_platform_capacity_reports_payment_health_as_currency_separated_aggregates_only`. The failed assertion was the expected stale `gateway_unknown` count: Eloquent fixture timestamp fields were not persisted as intended, so `updated_at` remained recent.
- Corrective test-only change in `88dbd99`: after creating the gateway-unknown Payment, the fixture now sets `created_at` and `updated_at` directly through the query builder to guarantee a stale database timestamp. Production metric logic continues to count gateway_unknown rows older than 30 minutes from `updated_at`.
- The new exact-`88dbd99` Actions:
  - Tests run `52166703833`: pending.
  - Operations MySQL 8.4 run `52166703904`: in progress.
  - Security Audit runs `52166703886` and `52166708895`: **success**.
- Exact-`e61d858` Tests `52166149966` and Operations MySQL `52166149938` were superseded/cancelled by the fixture correction commit; no pass is claimed for those runs.
- Latest observed refs before this checkpoint update: feature `88dbd994424553d4db9949dc00508ec13d2a5451`; development `9f68d816429f2f4a9a3c22eb231129befa314e3e`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development remains `diverged`: **1,792 ahead / 1,709 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; GitHub reports 300 changed files.
- PR #180 remains open and unmerged, targets `main`, and has feature head `88dbd99`; no retarget/rebase/merge was performed.
- Continue to protect `development` and `main`; no change was made to either branch. Keep merge readiness blocked on an owner-approved integration plan, severe history divergence and the incorrect PR target.

### CI follow-up after exact SQLite failure diagnosis — 2026-12-27

- Code/test head remains `88dbd994424553d4db9949dc00508ec13d2a5451`; current feature ref includes the checkpoint-only commit immediately after it.
- SQLite Tests run `52165667017` on `2cdeb867ce91e9c8e2fc05c2bc8cdadcb4a19b22` completed: **2,165 tests, 25,677 assertions, 1 failure, 33 skipped**. The one failure was `gateway_unknown_older_than_30m` returning 0 instead of 1 because Eloquent fixture timestamp fields were not retained as stale values.
- The cause is addressed in `88dbd99` by persisting the gateway-unknown fixture `created_at` and `updated_at` directly through the query builder. The metric remains based on the actual database `updated_at` age, so production logic was not weakened.
- Exact `88dbd99` current validation:
  - Tests run `52166703833`: pending.
  - Operations MySQL 8.4 run `52166703904`: in progress; MySQL service initialized and PHP application installed; migration validation was active at last poll.
  - Security Audit run `52166703886`: **success**.
- Previous exact-`e61d858` SQLite run `52166149966` was still running when the timestamp fixture was corrected and therefore cannot validate the fix. Its MySQL run `52166149938` was cancelled when `88dbd99` was pushed; do not treat it as a pass.
- The POS channel-settlement regression remains included in `e61d858` and therefore in `88dbd99`: exact external order reference, bank payout evidence, idempotent replay and no duplicate ledger posting.
- Latest observed refs before this checkpoint update: feature code/test `88dbd994424553d4db9949dc00508ec13d2a5451`; development `9f68d816429f2f4a9a3c22eb231129befa314e3e`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development remains `diverged`: **1,792 ahead / 1,709 behind**, common merge base `abdd55484c8502d63508554e6a93f324cce50d04`; 300 changed files. PR #180 remains open/unmerged and points to `main`. No protected-branch writes or integration actions occurred.
- Next: require exact-`88dbd99` SQLite and MySQL completion before any further feature commit; then re-evaluate frontend formatting and update this checkpoint with final results.

### Payment-status UX labels and successful canonical frontend formatting — 2026-12-27

- Latest code/test commit: `7d8c8951339ea75f4f953f40d5a87b9360e0daef`; formatter-only commit: `103c2e0e14b96c088562ce0b64de0d4f6b9dc850` (`style(finance-commercial): apply canonical Oxfmt [skip ci]`).
- Platform payment health groups now map `gateway_unknown`, `canceled`, `refunded` and `expired` to Persian labels rather than exposing raw provider status strings. Added Frontend contract assertions for the mapping and retained the existing amber ambiguous-outcome card.
- Frontend formatter run `52167288004` on `7d8c895`: **success**. Canonical Oxfmt write/check completed and the automation committed only `resources/js/pages/admin/dashboard.tsx` formatting as `103c2e0`; compare confirms that formatter commit changed only that one file (7 additions, 2 deletions). No stale-HEAD error this time.
- Exact code test results still pending:
  - SQLite Tests run `52166703833` on `88dbd99`: in progress in the full SQLite PHPUnit suite; includes the direct timestamp fixture correction but predates the new Persian status label contract test.
  - Exact `103c2e0` Tests run `52167344613`: pending behind the previous SQLite run; includes the dashboard status contract test.
  - Exact `103c2e0` Operations MySQL 8.4 run `52167347663`: in progress; migrations had not yet completed at the most recent poll.
  - Exact `103c2e0` Security Audit run `52167350510`: **success**.
  - Previous MySQL run `52166703904` on `88dbd99` was cancelled when the formatter commit moved the branch; no pass is claimed for it.
- Latest observed refs before this checkpoint update: feature `103c2e0e14b96c088562ce0b64de0d4f6b9dc850`; development `9f68d816429f2f4a9a3c22eb231129befa314e3e`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development remains severely `diverged`: **1,795 ahead / 1,709 behind**, common merge base `abdd55484c8502d63508554e6a93f324cce50d04`; 300 changed files. PR #180 remains open, unmerged, and still targets `main`; no PR retarget, rebase or merge was performed.
- No writes were made to `development` or `main`. Keep the overall implementation estimate at **75%** until exact-head SQLite/MySQL and POS reconciliation coverage finish; merge readiness is still blocked by divergence and the wrong PR base, in addition to owner-gated production/provider decisions.

### POS SQLite numeric normalization repair and exact-head validation — 2026-12-27

- Latest code/test commit: `ee7535f38b0bda437b58e4fcf751fdccb812900d`.
- SQLite Tests run `52166703833` on `88dbd99` completed with **2,166 tests, 25,717 assertions, 1 failure, 33 skipped**. The only failure was the new POS reconciliation test reading SQLite DECIMAL `financial_receivables.received_amount` as `10` while the assertion expected `10.0000`; it was a storage-format comparison, not a financial arithmetic or reconciliation failure.
- Corrective test-only change in `ee7535f`: normalize `received_amount` with `Decimal::add('0.0000', ...)` before comparing. No production service logic was changed for this SQLite representation difference.
- Exact-head validation on `ee7535f`:
  - Tests run `52168028349`: **in progress** in the full SQLite PHPUnit suite.
  - Operations MySQL 8.4 run `52168028386`: **in progress** in the complete Laravel suite; migration stage had passed and the full suite had started.
  - Security Audit run `52168032622`: **success**.
  - Previous Tests run `52167344613` on `103c2e0` and MySQL run `52167347663` were cancelled when the POS decimal assertion fix was pushed; do not claim a pass for those older runs.
- The POS regression continues to verify an exact provider order reference, candidate match, payout matching, idempotent retries and no duplicate ledger posting. The only observed failure so far was the SQLite DECIMAL string representation noted above.
- Latest observed refs: feature `ee7535f38b0bda437b58e4fcf751fdccb812900d`; development `9f68d816429f2f4a9a3c22eb231129befa314e3e`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development remains severely `diverged`: **1,798 ahead / 1,709 behind**, common merge base `abdd55484c8502d63508554e6a93f324cce50d04`; GitHub reports 300 changed files. PR #180 remains open/unmerged and still targets `main`, not `development`.
- No writes were made to `development` or `main`. No PR retarget, rebase, merge or force-push was performed. Keep merge readiness blocked until the user authorizes an integration plan for the severe divergence and the incorrect PR target.
- Overall implementation estimate remains conservatively **75%** until exact-head CI and remaining Platform Admin billing/reconciliation coverage are verified. Next implementation candidate: include Vandar cancellation-requested attempts still awaiting provider reconciliation in the aggregate backlog metric, while excluding finalized canceled payments; verify with both SQLite and MySQL JSON-column tests.

### Vandar cancellation backlog scope, dashboard copy and Pint cleanup — 2026-12-27

- Latest code/test commit: `30857bd0793ddca78ffc6c57180c026f3ca7802c`.
- Platform Admin Vandar reconciliation backlog now includes:
  - payments with a known `provider_withdrawal_id` and status `pending` or `gateway_unknown`;
  - payments carrying the durable `tax_snapshot.vandar_cancel_requested=true` marker with status `pending`, `gateway_unknown` or `canceled`, including cancellation requests where the provider withdrawal ID has not yet been recovered.
- A canceled payment without the cancellation-request marker is excluded as finalized. Query remains aggregate-only and does not expose provider IDs, payment IDs, tenant IDs or snapshot contents.
- Regression fixture adds an unresolved cancellation-requested payment and an ordinary terminal canceled payment. Assertions cover the aggregate count and the combined `vandar|IRR|canceled` currency/status group, so SQLite/MySQL JSON filtering is tested.
- Dashboard card detail and billing observability documentation now accurately describe both known withdrawals and unresolved cancellation requests. Frontend contract test asserts the updated Persian wording.
- Corrected the three Pint-reported fully-qualified `Illuminate\\Database\\QueryException` catches to use the existing `QueryException` import in `tests/Feature/Financial/CommerceSettlementReconciliationTest.php`.
- Prior exact `ee7535f` validation:
  - SQLite PHPUnit, purchase-receipt integrity, workflow regression and SQLite migration rollback/reapply all **passed**.
  - The aggregate Tests workflow failed only at static quality because of those three catch-format lines; frontend contract/build stages were skipped due to that gate.
  - MySQL 8.4 run `52168028386` was still in the full Laravel suite at last poll and did not publish a final conclusion before the new commit. No MySQL pass is claimed.
  - Security Audit on `ee7535f` succeeded.
- New exact-head CI for `30857bd`: Frontend formatter `52169569699` queued; Tests `52169569715` queued; Operations MySQL `52169569707` pending; Security Audit `52169569719` queued. Final results are pending.
- Latest observed refs before this checkpoint commit: feature code/test `30857bd0793ddca78ffc6c57180c026f3ca7802c`; development `9f68d816429f2f4a9a3c22eb231129befa314e3e`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development remains severely `diverged`: **1,800 ahead / 1,709 behind**, common merge base `abdd55484c8502d63508554e6a93f324cce50d04`; GitHub reports 300 changed files. PR #180 remains open/unmerged and still targets `main`, not `development`.
- No writes were made to `development` or `main`. No PR target change, rebase, merge or force-push was performed. The branch is not merge-ready until exact-head CI passes and an owner-approved integration plan resolves the severe history divergence and incorrect PR base.
- Overall implementation estimate remains conservatively **75%**. Provider sandbox credentials/adapters, statutory/tax approval, production recovery/RPO/RTO, key custody, legal retention and operational ownership remain owner-gated.
- Next: collect the exact-`30857bd` frontend formatter, SQLite, MySQL 8.4 and Security Audit results. Fix only reproduced failures and append their real outcomes here.

### Exact-head validation complete for financial/commercial platform increments — 2026-12-27

- Code/test commit validated: `30857bd0793ddca78ffc6c57180c026f3ca7802c`.
- Checkpoint-only branch HEAD after this work: `ef125a14a622e34adbfc4840d143e40c181e5067`. The checkpoint commit does not alter application or test code.
- Exact `30857bd` SQLite Tests run `52169639168`: **success**. Completed full PHPUnit, purchase-receipt integrity tests, workflow regression tests, SQLite migration rollback/reapply, Wayfinder generation, static quality, OpenAPI lint, frontend contract tests, frontend build and the separate SQLite loyalty regression job.
- Exact `30857bd` Operations MySQL 8.4 run `52169641578`: **success**. Completed the full Laravel suite and MySQL migration rollback/reapply.
- Frontend formatter run `52169569699` on `30857bd`: **success** (Oxfmt).
- Security Audit run `52169701320` on the latest checkpoint HEAD `ef125a14`: **success**.
- Validated implementation increments include the supplier-credit/payable-payment concurrency guard test, POS settlement and payout reconciliation without duplicate ledger posting, platform payment-health counters, unresolved Vandar cancellation backlog with finalized-cancellation exclusion, and Persian payment status labels.
- Vandar backlog uses the durable `tax_snapshot.vandar_cancel_requested` marker for unresolved cancellation-requested states and counts canceled rows only while that marker remains true. Tests include both a marker-positive unresolved cancellation and a terminal canceled payment without the marker.
- All code changes remain on `feature/lenya-financial-commercial-platform`. Latest protected refs: development `9f68d816429f2f4a9a3c22eb231129befa314e3e`; main `0339f608ea3055254128e7008210a1311838a14d`. Neither protected branch was modified.
- Feature vs development remains severely `diverged`: **1,801 ahead / 1,709 behind**, common merge base `abdd55484c8502d63508554e6a93f324cce50d04`; GitHub reports 300 changed files.
- PR #180 remains **open and unmerged**, with base `main` and head `ef125a14`; GitHub reports 1,136 changed files. No target change, rebase, merge or force-push was performed.
- Overall implementation estimate remains conservatively **75%**. The branch is technically validated for the implemented slice but is **not merge-ready** until its integration topology/history divergence and incorrect PR base are resolved with explicit owner authorization. Live third-party provider onboarding, statutory/tax approval, production recovery/RPO/RTO, key custody, legal retention and operational ownership remain evidence/owner-gated.
- Next: continue the remaining commercial and platform scope without touching `main` or `development`; prepare a separate, owner-approved integration plan for the diverged branch and PR #180 before any merge-readiness claim.

### Purchase payment idempotency, exact reversal replay and latest cross-engine checkpoint — 2026-12-29

- Active branch: `feature/lenya-financial-commercial-platform`; observed source HEAD: `44f70b34eb6bda9977de2826ae2c904fd06c1f66`.
- Reversal retry hardening (commits `870837a9c5981f3e8514ba29075ac76422360b56` and `cf712d5bf4fbc6fdde5e6a26b5237a18513d0adc`):
  - A completed business purchase-payment reversal is now recognized before checking mutable purchase-order status or account details.
  - Exact replay validates the idempotency key and payload hash, and verifies that the referenced journal row is a reversal linked to the original payment ledger entry.
  - A stale or inconsistent reversal marker still fails closed; no second reversal journal can be posted.
- Original purchase-payment retry hardening (commits `f0a77febba3afee72153e00036a4c011a4736525` and `d32ec8c7c551d72a240e768ffc3e0b7fc15b8b32`):
  - The tenant/workspace-scoped idempotency lookup for an existing purchase payment now runs before the mutable order-status guard.
  - The purchase-payment regression moves the order to `ordered` after the original payment and reversal have committed, replays the original payment request and the exact reversal request, and asserts the payment row and reversal journal remain singletons.
- A subsequent feature-branch commit `44f70b34eb6bda9977de2826ae2c904fd06c1f66` additionally:
  - Centralizes Growth private-media path validation and rejects traversal segments for preview, download, delete and retention prune paths.
  - Uses driver-aware foreign-key removal in the purchase-payment reversal migration rollback: constrained columns for SQLite and explicit FK names for MySQL.
  - Adds a traversal regression preserving an unrelated private export file and the referenced media record.
- Exact-HEAD validation for `44f70b3` at this update:
  - Security Audit run `52626541118`: **success**.
  - Operations MySQL run `52626541034`: initial setup/application installation succeeded; MySQL 8.4 migrations were **in progress**. Full Laravel suite and rollback/reapply had not started.
  - Tests run `52626541387`: **pending**; no SQLite PHPUnit, migration rollback/reapply, static quality, OpenAPI, frontend contract or build result is claimed.
  - No local runtime test has been performed in this session; validation evidence is from GitHub Actions only.
- Latest observed governance snapshot: development `f47070cc2c5a33a3d3fcb7e8cc1445b5f5355e3c`; main `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development remains `diverged`, **1,816 ahead / 1,787 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains **open and unmerged**, head `44f70b3`, base `main` (not `development`). No retarget, rebase, merge, cherry-pick or force-push was performed. Protected branches remain read-only.
- No production data, live provider credentials or secret material were accessed.
- Next: collect exact-`44f70b3` SQLite and MySQL 8.4 completion, including both migration rollback/reapply paths; fix only reproducible regressions. Continue the commercial settlement/concurrency matrix and platform lifecycle scope, then refresh the integration topology review. The branch is **not merge-ready** while CI is incomplete, history is severely diverged, PR #180 targets `main`, and the documented external/legal/production owner gates remain unresolved.

### Replay integrity and branch authorization checkpoint — 2026-12-29

- Feature source/test head reviewed before this documentation update: `6b985e8048e33cbe9c81a850fa676ed3110074ac`; active branch remains `feature/lenya-financial-commercial-platform`.
- AP/AR payment replay after account deactivation:
  - `FinancialDocumentService::payPayable` and `receiveReceivable` now validate the exact tenant/workspace-scoped idempotency record, document reference, account reference, payload and persisted FX rate before loading the account with `is_active = true`.
  - Exact previous payments/receipts therefore replay safely after later account deactivation; new writes still require an active, locked account and retain branch/currency checks.
  - Regression in `tests/Feature/Financial/FinancialAccountTest.php` deactivates the account after recording both a payable payment and a receivable receipt, replays both, and checks neither payment rows nor ledger entries are duplicated.
  - Commits: `d1f0956a7af44cf21d6e40089ff824cec99b7171`, `83998fd42659829a69c6d405b112138a5298fa21`, syntax correction `636bdebed16c187aee7781ed27283ccd615cadbc`.
- Business purchase payment/reversal replay authorization:
  - `BusinessFinancialIntegrationService` now injects the canonical `FinancialAccountAuthorization` and checks current access to both the purchase-order branch and the original financial-account branch before replaying an existing payment or reversal.
  - The stored account is resolved by tenant/workspace/account ID without an active-only filter, preserving valid retry after deactivation; account type rules for new payment replay remain compatible with the original transaction path, while reversal keeps its existing cash/bank restriction.
  - Regression in `tests/Feature/Operations/StoreVerticalRoutesTest.php` posts and reverses the payment as a branch finance/operations manager assigned to the order branch, changes that same actor's branch membership to a different branch, then asserts both exact replays are forbidden and ledger evidence is unchanged.
  - Commits: `0e58cb4d1454ff21e93f210750704473568d243a`, `84d668a01cca9f8ca40c7e27557985aac07896af`, same-actor branch-membership refinement `c323b40ae13b6fc1314d116226b677f6c577c6cb`, account-type compatibility `f1f00e33742edf9422e791b07e632562cfc373a9`, tenant typing `e55ab4f5146a5ab584714652c4192cc84085231e`.
- Additional branch update `6b985e8048e33cbe9c81a850fa676ed3110074ac`:
  - Extends supplier-payment reversal regression to verify exact replay returns the original reversal, changed payload under the same key is rejected, and a second key cannot create a second reversal.
  - Fixes frontend contract tests to inspect the shared source fixture and the dedicated capacity metrics mapping rather than the old inline string location.
- Changed files in this continuation: `app/Services/Financial/FinancialDocumentService.php`, `app/Services/Operations/BusinessFinancialIntegrationService.php`, `tests/Feature/Financial/FinancialAccountTest.php`, `tests/Feature/Operations/StoreVerticalRoutesTest.php`, `tests/Feature/Financial/BankReconciliationTest.php`, and `tests/Frontend/PlatformAdmin/contract.test.mjs`.
- Exact-head validation for `6b985e8`:
  - Security Audit run `52628404134`: dependency audit steps completed successfully; workflow result was still in progress at last poll.
  - Operations MySQL run `52628404177`: MySQL job initialized but container setup was still in progress; migrations, full Laravel suite and rollback/reapply not yet reached.
  - Tests run `52628404118`: pending; no SQLite suite, migration, Pint/static, OpenAPI, frontend contract or build result is claimed.
  - No local PHP/MySQL/Node/browser runtime is available in this session; no local test result is claimed.
- Governance snapshot: development `10f3523f47e00aeb84c622c5642b3d9403e91bec`; main remains `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development remains `diverged`, **1826 ahead / 1793 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains **open and unmerged**, base `main`, head `6b985e8048e33cbe9c81a850fa676ed3110074ac`. No retarget, rebase, merge, cherry-pick or force-push was performed. Main and development remain read-only.
- External provider Sandbox credentials, statutory/tax approval, key custody, legal retention/hold, real production backup restore with RPO/RTO, support/SLA ownership and local WAMP/browser acceptance remain owner/environment gates. Last conservative implementation estimate remains **75%**; it is not test coverage or production/merge readiness.
- Next: collect exact-`6b985e8` SQLite and MySQL 8.4 results including both migration rollback/reapply paths; resolve only reproduced failures, then continue remaining commercial settlement and platform lifecycle scope. The branch is not merge-ready while validation, divergence and the incorrect PR target remain unresolved.


### AP/AR replay integrity, concurrency and exact-head CI — 2026-12-29

- Additional implementation and regression work after `6b985e8`:
  - AP and AR payment creation now have process-level concurrency regressions: two concurrent partial payments/receipts cannot overpay a payable or overcollect a receivable. Both service paths lock the Workspace and target document row in the same order before calculating the remaining balance.
  - Exact reversal retries now verify the persisted reversal marker and that the referenced journal row is a `reversal` whose `reversal_of_id` points to the original payment journal. A non-matching or inconsistent audit reference fails closed; no second reversal is posted.
  - Separate payable and receivable regressions deliberately point the reversal foreign key at the original journal entry, assert the replay is rejected, and restore the valid pointer inside the test transaction.
  - The branch-membership replay test fixture explicitly includes `finance.view` as well as manage permissions, because creating the original ledger entry requires read authorization. This is a test-fixture correction; application authorization rules were not weakened.
- Relevant commits: `54912e066bb18ac36578b45650a57e9077fc1ade` (concurrent payable payments), `ff0065c2ce5a8d5ce41c3d032a04fdc84f055caa` (concurrent receivable receipts), `a39275b22cd994cf4db27a4556a1845849a95dac` (verify persisted reversal evidence before replay), `e05ff983c59e7393ddea654e0ef743a466fbbf96` (branch finance test fixture read permission), `5840d843731ba11d404e944ebb12de51c2971bb9` (payable reversal evidence regression), and `1b80ee0d3564c84a0055cba8d361222cb5d8b1cc` (receivable reversal evidence regression).
- Exact-head CI for code/test SHA `1b80ee0`:
  - Security Audit runs `52629753095` and `52629761546`: **success**.
  - Tests run `52629753149`: **in progress**. The quality job completed checkout, PHP/Node setup, dependency installation, Laravel environment preparation and route inventory. It was still validating AI load-test tooling; full SQLite PHPUnit, specific regressions, migration rollback/reapply, static checks, OpenAPI, frontend contracts and build had not started at the last poll.
  - Operations MySQL run `52629753102`: MySQL 8.4 container setup, PHP installation and application installation **success**; initial MySQL 8.4 migrations **success**; complete Laravel suite **in progress**; migration rollback/reapply had not started.
  - No local PHP/Composer/PHPUnit/MySQL/Node/browser runtime is available in this session. No local test result is claimed.
- Current governance snapshot: development `1bdb40f769169109ce6d9c141a4af888b702b05b`; main `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development remains `diverged`, **1,834 ahead / 1,796 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04` (GitHub comparison is capped at 300 files).
- PR #180 remains **open and unmerged**, base `main`, head `feature/lenya-financial-commercial-platform`. The user has not authorized retargeting, merging, rebasing or resolving the divergence. `main` and `development` remain untouched.
- External/provider and production readiness remain owner-gated: actual commerce/reservation provider selection and isolated Sandbox credentials; approved statutory/tax rules and conformance vectors; KMS/HSM key custody and rotation; approved legal retention/hold policy; real production database plus object-store restore and evidenced RPO/RTO; support/SLA ownership; local WAMP/browser RTL, responsive, keyboard and E2E acceptance. The provider registries intentionally remain unconfigured rather than pretending a live provider is connected.
- Next: collect exact-`1b80ee0` SQLite and MySQL full-suite outcomes, including both rollback/reapply paths; resolve only reproduced failures; then finish owner-approved provider and production evidence gates. Do not mark the branch merge-ready until validation, the severe branch divergence, PR target and owner-gated items are resolved.


## Continuation checkpoint — cash-shift and cheque replay integrity — 2026-12-29

- Verified feature implementation HEAD before this documentation commit: `34b70b3ecb2ca67de67a7d5c899d57382c1dee6b`.
- Latest implementation changes in this continuation:
  - `f8b1c67b91dd0194166ba1ff955230b413ef1f35`: corrected the payable concurrency regression to assert the financial posting's actual `journal` entry type (the test had incorrectly expected `expense`).
  - `33c6a6fcb8255d3a2e041ccd0e47f980066ba4da`: added a cash-shift reconciliation regression covering opening float, a direct shift movement and independent income/expense ledger activity without double-counting.
  - `d56952bfc247c3ad7b3dbc1411d1ba4161da6d68`: added customer receivable cash collection coverage for exact retry, no duplicate payment, over-receipt rejection without a new journal, and a balanced shift close.
  - `34b70b3ecb2ca67de67a7d5c899d57382c1dee6b`: hardened cheque reversal replay. A replay now requires the payment row, immutable reversal evidence, original journal, actual `reversal` journal with matching `reversal_of_id`, actor/reason/branch/direction and stored idempotency metadata to agree. Added a tampered-pointer regression using a valid FK to the original journal; replay must fail closed without adding a ledger row.
- Exact-code-HEAD CI for `34b70b3ecb2ca67de67a7d5c899d57382c1dee6b` at this checkpoint:
  - Security audit run `52632664334`: **success**.
  - Operations MySQL run `52632664381`: **in progress**. MySQL 8.4 setup, dependency installation and migrations completed successfully; the full Laravel suite was still running. Migration rollback/reapply had not started.
  - Tests workflow run `52632664322`: **pending**; no SQLite/full quality result is claimed.
  - No local PHP, PHPUnit, MySQL, SQLite, Node or browser run was available in this session. No local test result is claimed.
- Governance snapshot: development `7d937c7271af849698d348e2c1e0f9396b125209`; main `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development: **1,841 ahead / 1,818 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 is still **open and unmerged**, head `feature/lenya-financial-commercial-platform`, base `main` (not the intended `development`). No retarget, merge, rebase, cherry-pick or force-push was performed. Neither `main` nor `development` was changed.
- Conservative mission progress estimates from the preceding checkpoint remain unchanged: Financial 97%, Commercial 68%, Integrations 92%, Platform 42%, Overall 75%. These are implementation estimates only, not coverage, production-readiness or merge-readiness.
- Next: finish and inspect exact-`34b70b3ecb2ca67de67a7d5c899d57382c1dee6b` MySQL and SQLite/quality CI; resolve only reproduced failures. Extend outgoing multi-document cheque reversal tampered-pointer regression if the current suite confirms the existing single-document guard. Then update the branch checkpoint from the final verified CI outcome. Keep provider, statutory policy, key custody, retention and production restore/SLA gates owner-approved.


## Follow-up checkpoint — inactive-account replay and outgoing cheque proof — 2026-12-29

- Latest implementation commit before this documentation update: `c94ffcbc72af9c6546b46ea81e17281cfa8aff12`.
- New implementation and regression coverage:
  - `c94ffcbc72af9c6546b46ea81e17281cfa8aff12`: settlement batch ingest now reads the tenant/workspace-scoped bank account even when inactive, verifies branch membership and all payload identity fields, returns an existing exact idempotent batch first, and only then rejects a new import when the account is inactive. This avoids a retry failure after a successful import while keeping new imports blocked on inactive accounts.
  - The same commit adds regression coverage for exact settlement replay after deactivation, refusal of a new batch on the inactive account, and the outgoing multi-document cheque reversal path. The outgoing-cheque test temporarily substitutes a valid pointer to the original journal, asserts fail-closed replay with no ledger growth, restores the correct reversal pointer, and confirms the exact retry succeeds.
- Exact-code-HEAD CI for `c94ffcbc72af9c6546b46ea81e17281cfa8aff12`:
  - Security audit run `52633988906`: **success**.
  - Duplicate security audit run `52633995735`: **success**.
  - MySQL 8.4 run `52633988934`: **in progress** at runner checkout/initialization on the last poll; full suite and migration rollback/reapply not yet reported.
  - Tests/SQLite workflow run `52633989138`: **pending**, no job or SQLite PHPUnit result yet.
  - No local PHP/PHPUnit/MySQL/SQLite/Node/browser tests were run in this session.
- Governance snapshot at capture: feature vs development **1,843 ahead / 1,839 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; observed development HEAD `125fe455c8f8aab62cf3f933d6ed3c47303911ae`; observed main HEAD `0339f608ea3055254128e7008210a1311838a14d`.
- PR #180 remains **open and unmerged**, head branch `feature/lenya-financial-commercial-platform`, base `main`; it has not been retargeted to `development`. `main` and `development` were not changed. No rebase, merge, cherry-pick or force-push was performed.
- Previous conservative estimates remain: Financial 97%, Commercial 68%, Integrations 92%, Platform 42%, Overall 75%. These are implementation estimates only.
- Next: wait for exact-`c94ffcbc72af9c6546b46ea81e17281cfa8aff12` MySQL and SQLite/quality results, resolve reproduced failures, then rerun the consolidated validation against the final code SHA. Keep production/provider/legal gates owner-approved.

## Continuation checkpoint — reversal evidence, plan publication locking and exact-head validation — 2026-12-29

- Current implementation HEAD: `9fb792b3268607596120bac016144a6483aa8895`.
- Commits in this continuation:
  - `be954bb3517600a051bad97021a4dd44254f7e2d`: hardens supplier purchase-return cash-refund and supplier credit-note reversal replay. An exact idempotent retry now requires a tenant/workspace-scoped ledger entry with type `reversal` and `reversal_of_id` matching the actual original journal, plus matching stored branch, actor, reason and idempotency payload. Regression tests seed a structurally valid but semantically wrong pointer to the original journal and assert replay fails closed without changing the ledger or payable.
  - `babd449370cc681d14b33f99209bcae81374ffd2`: fixes the single trailing class-separator formatting issue identified by Pint in `tests/Feature/Financial/ChequeManagementTest.php`.
  - `9fb792b3268607596120bac016144a6483aa8895`: moves first-publication plan readiness validation into the transaction after the plan row is locked, reads and locks the current entitlement rows under the same transaction, and adds a stale route-bound-model regression proving a concurrently unpublished plan cannot be re-published without current workspace-capacity and module entitlements. Also keeps the formatter import ordering in the plan test.
- CI evidence for the preceding code/formatting HEAD `3541c839d31a19a8e7c1a6dbf33d7537d5a8e2dc`:
  - Security Audit: success (runs `52636787825` and `52636797575`).
  - SQLite full PHPUnit suite: success.
  - SQLite purchase-receipt integrity tests: success.
  - SQLite workflow regression tests: success.
  - SQLite migration rollback/reapply: success.
  - SQLite Static Quality: failed only on one extra blank line at end of `ChequeManagementTest.php`; corrected in `babd449`. OpenAPI lint, frontend contract tests and frontend build were skipped because the static-quality step failed.
  - MySQL 8.4 full Laravel suite: success.
  - MySQL 8.4 migration rollback/reapply: success.
- Exact final HEAD `9fb792b...` validation has been newly triggered and was queued at checkpoint time: tests run `52638440220`, operations-MySQL run `52638440183`, security audit run `52638440200`. No result is claimed for those runs yet. The newly added stale-plan publication regression therefore still requires this exact-HEAD CI pass.
- No local PHP/PHPUnit/MySQL/SQLite/Node/browser tests were run in this session; all claimed test results above are from GitHub Actions.
- Governance snapshot: feature vs `development` is **1,848 ahead / 1,853 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; observed `development` HEAD `d8ab35968eff99162dfb2d0c3db5edd13385d645`. PR #180 remains **open and unmerged**, currently targets `main` rather than intended `development`. `main` and `development` were not changed. No merge, rebase, cherry-pick, retarget or force-push was performed.
- Conservative implementation estimates remain Financial 97%, Commercial 68%, Integrations 92%, Platform 44%, Overall 75%. These estimates do not represent test coverage, production readiness or merge readiness.
- Next: inspect exact-`9fb792b` CI, resolve any reproduced formatting/test failures, then complete OpenAPI, frontend contract and build checks. Continue the remaining platform/operations backlog only after this validation cycle. Provider Sandbox credentials, statutory/tax approval, KMS/HSM custody, legal retention policy, production backup/restore evidence and support/SLA ownership remain owner-gated.

## Continuation checkpoint — reversal idempotency, inactive-account retries and streaming period close — 2026-12-30

- Latest application/test implementation HEAD: `2c9c497f42c39a4ebefd2286e05fe1a754aadf37`.
- Commits added after `1958e942608c24b5b6ae511eca27d990d97cfd41`:
  - `fa51aa4763b38f5f2d33a96a46ee8b2b929d1145`: extends purchase payment reversal coverage so an exact reversal retry succeeds after the historical financial account is deactivated, with no duplicate ledger entry.
  - `f5d96f6c0681da1a1fe3aebdbddf0996157162c9`: applies the two Pint-required fixes to `FinancialDocumentService` (imports actually-used query types; removes an unused transaction closure capture) and removes the trailing blank line in `SharedOperationsServiceTest`.
  - `aa6b77f6895da06358e3dd68421378d95331fc60`: adds a purchase payment idempotency regression: exact retry after account deactivation is allowed without ledger growth, but a new payment key on the inactive account is rejected without ledger mutation. The exact reversal retry after deactivation remains covered.
  - `2c9c497f42c39a4ebefd2286e05fe1a754aadf37`: replaces the accounting-period close's all-entry in-memory accumulator with streaming one-entry-at-a-time validation and aggregation. Memory retained by the close now scales with distinct currency buckets and one current entry, rather than total ledger entries. Multi-currency coverage now folds two USD entries into one USD total while retaining EUR separately; entry/line counts and per-currency debit-credit balance remain checked.
- Prior exact-code-HEAD CI for `1958e942608c24b5b6ae511eca27d990d97cfd41`:
  - Security Audit: **success** (runs `52639899122`, `52639909257`).
  - SQLite full PHPUnit suite, purchase receipt integrity, SQLite workflow regressions, and migration rollback/reapply: **success**.
  - SQLite Static Quality: **failure**, limited to 2 Pint formatting issues in `FinancialDocumentService.php` and `SharedOperationsServiceTest.php`; corrected in `f5d96f6`. OpenAPI, frontend contract, frontend build and loyalty steps were skipped after Static Quality failed.
  - MySQL 8.4 full Laravel suite and migration rollback/reapply: **success** (run `52639899193`).
- Exact final HEAD `2c9c497...` CI is newly running:
  - Tests run `52642831491`, quality job `162908619859`: **in progress**.
  - MySQL run `52642831331`, job `162908617243`: **in progress**.
  - Security audit run `52642831283`: **success**. Duplicate security audit run `52642837806`: **in progress** at checkpoint update.
  - No result is claimed for the exact `2c9c497...` SQLite suite, Pint, OpenAPI, Frontend, MySQL suite or migration rollback/reapply yet.
- No local PHP, PHPUnit, MySQL, SQLite, Node or browser tests were run in this session; every test result above is from GitHub Actions.
- Governance snapshot: feature vs `development` is **1,855 ahead / 1,862 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; observed `development` HEAD `84828bf3d65c6ddccf460348e4c6fddbaa7ec4ba`. PR #180 remains **open and unmerged**, head branch `feature/lenya-financial-commercial-platform`, base `main` (not intended `development`). No merge, rebase, cherry-pick, retarget or force-push was performed. Neither `main` nor `development` was changed.
- Conservative implementation estimates remain Financial 97%, Commercial 68%, Integrations 92%, Platform 44%, Overall 75%; these estimates are not test coverage, release readiness or merge readiness.
- Next: inspect exact-`2c9c497` test/quality and MySQL outputs. Resolve only reproduced CI failures, rerun validation on the final code SHA, then continue remaining commercial/platform work. Provider Sandbox credentials, statutory/tax approval, KMS/HSM custody/rotation, legal retention, production restore/RPO/RTO and support/SLA remain owner-gated.


## Continuation checkpoint — Stripe cancellation idempotency and CI regression repair — 2026-12-30

- Code/test HEAD covered by current CI: `cc08a41e155e5287beb52c7c1725d8f06b8a4177`. This checkpoint-only update follows on the same feature branch; application and test sources are unchanged by this documentation commit.
- Stripe subscription cancellation now versions the provider idempotency key with the latest immutable `cancellation_scheduled` / `cancellation_resumed` event ID. A new cancel → resume → cancel cycle therefore receives a new key, while a retry after the local transaction rolls back retains the same revision. The calculation is outside the HTTP headers array and the key is sent only in `Idempotency-Key`.
- Added `test_stripe_cancellation_cycle_uses_a_fresh_idempotency_key_after_resuming` in `tests/Feature/Subscriptions/SubscriptionLifecycleTest.php`; it verifies three distinct keys for schedule → resume → schedule and the final subscription history/state.
- Exact prior code HEAD `2c9c497f42c39a4ebefd2286e05fe1a754aadf37` CI result: security audit succeeded; SQLite full suite had one test error (2,176 tests, 25,871 assertions, 1 error, 35 skipped). The error was an undefined `$ledgerCountBeforeInactiveAccountReplay` in `StoreVerticalRoutesTest.php:1329`. Commit `cc08a41e155e5287beb52c7c1725d8f06b8a4177` records the ledger count after the first reversal and before exact payment/reversal replay checks. The matching MySQL run was cancelled; no MySQL pass is claimed for `2c9c497...`.
- Exact code/test HEAD `cc08a41e155e5287beb52c7c1725d8f06b8a4177` validation at checkpoint time: tests run `52643551086` **pending**; Operations MySQL run `52643550970` **in progress** at MySQL migrations; Security Audit run `52643551034` **success** (duplicate run `52643559837` also **success**). No exact-HEAD full test or migration result is claimed yet.
- No local Laravel/PHPUnit/MySQL test suite was executed in this session. Results above are from GitHub Actions only.
- Governance snapshot: feature vs `development` is **1,860 ahead / 1,868 behind**, status **diverged**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; observed `development` HEAD `1386df6efdff3b1d33143aec1dee9ba3b4d8f514`. PR #180 remains **open and unmerged** and still targets `main`. Observed `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`. Neither `main` nor `development` was changed. No merge, rebase, cherry-pick, PR retarget or force-push was performed.
- Next: inspect the `cc08a41...` SQLite, MySQL and security workflow outcomes; fix only reproduced failures, then continue remaining commercial/platform work. Provider Sandbox credentials, statutory/tax approval, KMS/HSM custody/rotation, legal retention, production restore/RPO/RTO evidence, local WAMP/browser acceptance and support/SLA ownership remain owner-gated.


## Continuation checkpoint — provider identity and retention heartbeat guards — 2026-12-30

- Exact application/test HEAD: `32d529811b4b45c3451d3c470349056bef08ceab`.
- `ManageSubscriptionCancellation` now allows local-only subscriptions only when both provider and remote subscription ID are absent. Incomplete identities (known provider with missing ID), unsupported non-null providers and orphan remote IDs fail closed before local state or audit/history changes. Vandar resume additionally requires the subscription row's own `payment_provider` and `provider_subscription_id` to match; a Payment-only fallback is not accepted because the renewal scheduler depends on the subscription's provider identity. Stripe may continue using its existing latest-payment fallback when a valid Stripe ID exists.
- Added regression coverage in `tests/Feature/Subscriptions/SubscriptionLifecycleTest.php` for missing/unsupported provider identities and Vandar Payment-only identity fallback. Existing provider-null local subscription behavior remains covered by the original owner cancellation test.
- `PlatformAdminCapacityMetrics::retentionRunOverview` now marks a running retention worker with a null heartbeat as stale (fail-closed); the metrics read remains non-mutating. Added regression coverage in `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php`.
- Current exact-HEAD validation: tests run `52644801391` **pending**; Operations MySQL run `52644801384` **in progress**; Security Audit push run `52644801487` **in progress** and PR run `52644810336` **in progress**. Previous SQLite run for exact code/test HEAD `cc08a41e155e5287beb52c7c1725d8f06b8a4177` remained in progress at last inspection; its MySQL run was cancelled after the new code push. The earlier `692da024...` SQLite suite failed only on the already-fixed undefined ledger baseline, so it is not evidence for the current HEAD. No pass is claimed yet for `32d5298...`.
- No local Laravel/PHPUnit/MySQL suite was run in this session; validation evidence is from GitHub Actions only.
- Governance snapshot at this checkpoint: feature vs `development` is diverged, **1,862 ahead / 1,871 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; observed `development` HEAD `19bfed99b2b233bce8563255af42d284f67dd37e`. PR #180 remains **open and unmerged**, targeting `main`. Observed `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`. Neither protected branch was changed; no rebase, merge, cherry-pick, PR retarget or force-push was performed.
- Next: inspect exact-HEAD `32d5298...` SQLite, MySQL and security results; resolve only reproduced failures and continue commercial integration / data recovery work. Provider Sandbox credentials, statutory/tax approval, KMS/HSM custody/rotation, legal retention, production restore/RPO/RTO evidence, local WAMP/browser acceptance and support/SLA ownership remain owner-gated.


## Continuation checkpoint — provider retry and tenant-isolated recovery — 2026-12-30

- Exact application/test HEAD: `92a21ff8581996aa5ada04378935a77beb42237b`.
- Stripe subscription cancellation uses the most recent immutable cancellation schedule/resume event ID to version the provider idempotency key. A cancel → resume → cancel sequence cannot reuse the first cancel key; a retry after local rollback keeps its operation revision.
- Subscription cancellation provider fallback now reads only paid Payment rows linked to the exact current subscription. An unrelated or unlinked historical payment can no longer make a locally managed subscription appear to belong to Stripe/Vandar. Regression test added: `test_cancellation_does_not_infer_provider_from_an_unlinked_paid_payment`.
- External subscription transitions fail closed when provider identity is incomplete/unsupported; Vandar resume requires the subscription's own provider identity, and it now also requires a non-null, non-terminal next-renewal result before clearing local cancellation. Null/terminal renewal results leave cancellation state and audit/event history unchanged. Regression test added for the null-renewal outcome.
- Vandar renewal selection/cancellation/finalization and its raw reconciliation update now carry explicit `tenant_id` scope. Reconciliation resolves a Subscription by both tenant and subscription IDs. Tenant ID is captured inside the finalization transaction closure. This hardens against cross-tenant association drift.
- Platform retention metrics mark a running worker with a null heartbeat as stale without mutating worker state; regression test is present. Earlier CI failure from an undefined ledger baseline was fixed in `cc08a41...`.
- Current exact code/test HEAD `92a21ff...`: Security Audit `52645583461` **success**. Tests run `52645576864` **pending** (no job assigned at last check). Operations MySQL run `52645576857` **in progress** at `Run migrations against MySQL 8.4`; full suite and migration rollback/reapply remain pending. Earlier test/MySQL runs for `d643a2d...` were cancelled by the subsequent closure-capture correction; no SQLite/MySQL pass is claimed for current HEAD.
- No local Laravel/PHPUnit/MySQL suite was executed in this session. CI results above are the only test evidence currently available.
- Governance snapshot: feature vs `development` is diverged, **1,867 ahead / 1,872 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; observed `development` HEAD `11177c3a1038ed8c5a3c4b8aff58f3d681266146`. PR #180 remains **open and unmerged**, targeting `main`. Observed `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`. Neither protected branch was changed; no rebase, merge, cherry-pick, PR retarget or force-push was performed.
- Remaining owner/environment gates: Vandar/Stripe sandbox merchant credentials and signed-off provider/currency/tax/refund policy; marketplace/POS adapter onboarding with official contracts and sandbox validation (registry intentionally empty); KMS/HSM key custody and rotation; legal retention/deletion policy; production backup restore evidence with approved RPO/RTO; local WAMP/browser acceptance; and named support/SLA ownership. These cannot be honestly claimed complete from code-only changes.
- Next: wait for exact-HEAD SQLite and MySQL workflows to finish, fix only reproduced failures, then re-run/verify. Continue platform recovery and reconciliation only where it can be validated without production credentials or destructive actions.


## Continuation checkpoint — Stripe refund ambiguity recovery — 2026-12-30

- Exact application/test HEAD: `acb577e8d288429dd6be9ad5e19381b37d1ac778` (current source SHA before this checkpoint-only commit).
- Stripe refund retry now reconciles every payment that was already `refund_pending` before a new invocation, including legacy rows without the new reconcile flag. It performs a provider-side refund list lookup by PaymentIntent and verifies exact PaymentIntent, payment metadata ID, unique refund ID, amount, currency and terminal/pending status before updating local state. Empty, multiple, incomplete, mismatched or unavailable provider evidence leaves the payment pending and never sends another refund POST. Ambiguous 5xx and malformed/mismatched responses are retained as reconciliation-required; explicit client rejection is marked failed. Existing pre-request connection timeout keeps the stable idempotency key and remains eligible for safe lookup on retry.
- Added/updated Stripe regression tests in `tests/Feature/Payments/StripeRefundTest.php`: ambiguous 500 → matching provider refund reconciliation; no provider evidence → no second POST; legacy pending record → GET-only reconciliation. The earlier stale legacy fixture body was removed and verified absent.
- Source/test paths changed since the previous documented code HEAD include `app/Services/Payments/StripeRefundService.php` and `tests/Feature/Payments/StripeRefundTest.php`, in addition to prior subscription, Vandar, financial and platform metric hardening recorded above.
- Exact code/test HEAD CI: Tests `52646434034` **in progress** (quality job `162921891734`, full SQLite PHPUnit suite); Operations MySQL `52646434106` **in progress** (job `162920775317`, complete Laravel suite on MySQL 8.4); Security Audit `52646434097` and `52646442304` **success**. No exact-HEAD full test or MySQL pass is claimed yet. No local Laravel/PHPUnit/MySQL suite was run in this session.
- A defensive Vandar refund tenant-scope improvement has been prepared as unattached Git blobs only; no source ref has been changed for it yet. It will be committed only after the current test/MySQL run finishes to avoid canceling those validations.
- Governance snapshot: observed `development` HEAD `0e0ac26586d67b22dba993d36c53dcb332396cf1`; observed `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`. PR #180 remains **open and unmerged**, base `main`, head `feature/lenya-financial-commercial-platform`; current PR head is `acb577e8d288429dd6be9ad5e19381b37d1ac778`. Feature vs development comparison: **1871 ahead / 1876 behind**, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No changes were made to `main` or `development`; no merge, rebase, cherry-pick, PR retarget or force-push was performed.
- Existing owner/environment gates remain: real Vandar/Stripe sandbox credentials and provider approvals; official marketplace/POS provider contracts and sandbox validation (registry intentionally empty); tax/legal policy approval; KMS/HSM custody/rotation; lawful retention/deletion approval; production backup and restore evidence with approved RPO/RTO; local WAMP/browser acceptance; and named support/SLA ownership.
- Next: finish and inspect current exact-HEAD SQLite/MySQL tests, then commit the prepared Vandar refund tenant-scope guard and add focused regression coverage; rerun the affected validations. Continue remaining financial/commercial integration only where its external provider contracts and evidence can be validated.


## CI result update — exact code/test HEAD acb577e — 2026-12-30

- SQLite quality run `52646434034` completed **failure** only at the final changed-PHP-format check for `tests/Feature/Payments/StripeRefundTest.php`: one `class_attributes_separation` whitespace / EOF newline issue. The complete preceding SQLite PHPUnit suite succeeded: **2,184 tests, 25,918 assertions, 35 skipped, 0 failures**. Targeted regression tests following it also succeeded, including purchase receipt, Store Vertical, cheque aging, payroll authorization, tax, restaurant/gaming/hospitality, data exchange resource limits and webhook tests. The formatter issue is being fixed.
- Operations MySQL run `52646434106` remains **in progress** on the full Laravel suite against MySQL 8.4. No MySQL pass or failure is claimed yet.
- Security Audit `52646434097` completed **success** for exact code/test HEAD `acb577e8d288429dd6be9ad5e19381b37d1ac778`.
- The Stripe test style correction and Vandar refund service tenant-scope regression are prepared as Git blobs only; no source ref is updated yet. The Vandar patch will be applied after the current MySQL job completes, avoiding cancelling the active validation.


## Continuation checkpoint — MySQL pass, Stripe formatting repair and Vandar tenant isolation — 2026-12-30

- Exact application/test HEAD: `41947d92c895bfa10a39c67539113dc195dfee47`.
- Stripe refund ambiguity recovery remains in `StripeRefundService`: every pre-existing `refund_pending` row, including legacy rows, is reconciled against Stripe before another POST. The lookup must resolve exactly one refund matching PaymentIntent, payment metadata, amount and currency; missing, multiple, incomplete or mismatched provider evidence keeps the payment pending and does not send another refund.
- Fixed the precise Pint failure previously observed on `acb577e...`: removed the extra blank line before the class closing brace and restored the final newline in `tests/Feature/Payments/StripeRefundTest.php`.
- Vandar refund persistence now uses explicit `tenant_id + payment_id` scope for initial row lock, rejection handling, provider-result mismatch handling and final response persistence. Final response persistence re-locks the current row and does not overwrite a fast provider callback that already moved it to a terminal state.
- Vandar refund callbacks contain no tenant ID; the saved random refund payment number is therefore required to resolve to exactly one Payment. Missing or duplicate references fail closed before any Payment/Event update. Tests added for a forged cross-tenant Payment reference and duplicate refund payment numbers across tenants.
- Prior exact source/test HEAD `acb577e8d288429dd6be9ad5e19381b37d1ac778` results: SQLite full suite **2,184 tests / 25,918 assertions / 35 skipped / 0 failures**; SQLite migration rollback/reapply and targeted regression suites succeeded. Its overall Tests workflow failed only at Pint formatting on the trailing blank line in `StripeRefundTest.php`. Operations MySQL 8.4 workflow `52646434106` completed **success**, including full Laravel suite and rollback/reapply. Security audits succeeded.
- Current exact HEAD `41947d9...` CI: Tests `52648406583` **in progress** at full SQLite PHPUnit suite; Operations MySQL `52648406645` **in progress** (container/application setup); Security Audit `52648415374` and `52648406696` **success**. No exact-`41947d9` full test or MySQL pass is claimed yet. No local WAMP/PHPUnit run was possible in this GitHub-only environment.
- Governance snapshot: feature vs `development` is diverged, **1,874 ahead / 1,877 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; observed `development` HEAD `1d865f4e34109c3851dc54e4fdb8338f62495cbd`. PR #180 remains **open and unmerged**, base `main`, head `feature/lenya-financial-commercial-platform`. Observed `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`. Neither protected branch was changed; no rebase, merge, cherry-pick, PR retarget or force-push was performed.
- Conservative mission estimates carried forward from the prior mission audit: Financial **97%**, Commercial **68%**, Integrations **92%**, Platform **42%**, Overall **75%**. These are engineering estimates, not test coverage or production/merge readiness.
- Remaining implementation/release gates: finish exact-`41947d9...` SQLite/MySQL and Pint/static checks; close remaining cross-module settlement/concurrency gaps only when reproducible; official Vandar/Stripe/marketplace/POS contracts and isolated Sandbox credentials; statutory/tax approval; KMS/HSM custody/rotation; approved legal retention/deletion; production DB/object-store restore with evidenced RPO/RTO; local WAMP/browser/RTL/accessibility acceptance; and named support/SLA ownership. Provider registries remain deliberately unconfigured rather than claiming live integrations.
- Next: collect exact-`41947d9...` CI outcomes, repair only reproduced failures and rerun. Keep the severe branch divergence and PR #180 base-target mismatch visible; do not claim merge readiness or integrate into `development`/ `main` without an approved plan.

 
## 2026-12-30 — Financial/commercial branch continuation

- Exact parent HEAD before this checkpoint commit: `30aab0db30b359e76596a9384bdb138364e476db`; branch: `feature/lenya-financial-commercial-platform`.
- Recent commits on this branch: `f94b6a5` (refund/settlement/restore regression coverage), `cb43a26` (concurrency test trait fix), `444eb5b` (Vandar ambiguous retry hardening and concurrency-test execution order), `de07c05` (Pint and time-fixture corrections), `73f4f49` (Vite+ security upgrade), and `30aab0d` (npm-generated lockfile).
- Financial work: Stripe retryable responses (`408/409/425/429`) and ambiguous provider responses remain pending until provider reconciliation; no automatic duplicate refund POST. Vandar now applies the same fail-closed/manual-reconciliation rule. Vandar/Stripe regression tests passed on the preceding full run.
- Workspace lifecycle: restore is blocked when the current plan has no business-workspace quota, but the archived workspace remains recoverable once quota returns. The test restores the tenant context around plan updates and HTTP requests.
- Commerce settlements: added a true two-process MySQL test proving two settlement batches cannot claim the same bank payout; one worker succeeds and one conflicts, with exactly one bank match and no duplicate ledger posting. This test passed on MySQL 8.4.
- Ordering/fixture correction: moved the MySQL-only settlement concurrency test into `tests/Feature/Subscriptions` so its `DatabaseTruncation` does not delete seeded Lenya Club catalogue data before those tests run.
- CI on exact `444eb5b`: SQLite PHPUnit completed **2,190 tests / 25,959 assertions / 36 skipped / 0 PHPUnit failures**, then failed the static job on three Pint formatting issues. MySQL 8.4 completed **2,186 passed / 1 failed / 3 skipped / 25,551 assertions**; the only failure was a one-second timestamp race in `PlatformAdminCapacityMetricsTest`. MySQL migration rollback/reapply succeeded. All three Pint corrections and the deterministic timestamp fixture were applied in `de07c05`.
- Dependency security: upgraded `vite-plus` to **1.12.0**, Vite alias/core to **8.4.5000**, and pinned the bundled Vitest line at **5.1.2**. npm generated the lockfile in CI; the resulting exact lock records the versions and integrity hashes. On the lockfile-refresh run, `npm ci`, `npm audit --audit-level=high`, and `npm run test:frontend:contracts` passed. The temporary workflow's build step failed because that isolated runner did not install Composer's `vendor/autoload.php`; Wayfinder therefore could not call Artisan. This is not recorded as an application-build pass or as a Vite regression.
- The one-use workflow `.github/workflows/temporary-npm-lock-refresh.yml` is removed in the checkpoint commit after lockfile generation. The next normal Tests workflow installs Composer before Vite build and is the authoritative production-build check.
- Validation still required on the post-cleanup HEAD: complete SQLite suite, full MySQL 8.4 suite and migration rollback/reapply, static/Pint checks, npm security audit on the final lockfile, and the normal Composer-backed production build. The generated-lock commit did not trigger the standard push workflows because it was created by the Actions token; this checkpoint commit also touches a test path to trigger fresh validation.
- Governance: PR #180 remains open and unmerged, and still targets `main`. Do not retarget, merge, rebase or cherry-pick as part of this continuation. `main` and `development` remain untouched. Feature/development divergence is substantial; compute an exact compare again before any future integration decision. No provider sandbox credentials, legal/tax approval, key-custody sign-off, production restore evidence, or formal support/SLA ownership is inferred from code/tests.
- Next: inspect the newly triggered final-HEAD CI, fix only reproduced failures, then refresh both checkpoints with the exact commit and outcomes. No merge-readiness claim until the above checks pass and remaining owner-gated items are resolved.

## Financial-commercial continuation — exact-head static-format repair — 2026-12-30

- Branch: `feature/lenya-financial-commercial-platform`.
- Previous exact HEAD: `7c0a67637101e838ad5682c328e490161dfbde58`.
- Reproduced CI failure from Tests run `52656846558`: the full SQLite PHPUnit suite, purchase-receipt integrity tests, SQLite workflow regressions, and migration rollback/reapply all succeeded. Static Quality then failed only on Pint formatting in `tests/Feature/PlatformAdmin/PlatformAdminCapacityMetricsTest.php` (import ordering and duplicate trailing blank lines). OpenAPI, frontend contract and build steps were skipped after this static failure.
- Operations MySQL run `52656846515`: **success**, including MySQL 8.4 full Laravel suite and migration rollback/reapply.
- Security Audit run `52656846516`: **success**.
- Applied the exact Pint formatting correction in commit `680e4b04d0064a9198dcaea28d62a7e1cf588681`; no application behavior was changed.
- Validation for the corrected exact HEAD is pending: the push-triggered workflow has not yet appeared in the workflow-run listing. Do not claim the corrected head is green until the new Tests, MySQL and Security runs are inspected.
- Governance: PR #180 remains open/unmerged and currently targets `main`; it was not retargeted or merged. No change was made to `main` or `development`; no rebase, cherry-pick or force-push was performed.
- Owner/environment gates remain: provider sandbox credentials and signed-off contracts/policies, statutory tax/legal approval, KMS/HSM custody/rotation, lawful retention/deletion policy, production restore evidence and approved RPO/RTO, local WAMP/browser acceptance, and named support/SLA ownership.
- Next: verify exact-head CI for `680e4b04...`, fix only reproduced failures, and continue the remaining commercial/platform validation. Do not claim merge readiness while owner-gated items and branch divergence/PR target mismatch remain unresolved.

## CI poll update — corrected financial branch head — 2026-12-30

- Corrected code/test commit: `680e4b04d0064a9198dcaea28d62a7e1cf588681`.
- Exact-head push workflow runs now visible:
  - Tests run `52658634311`, quality job `162961117810`: **in progress** in the full SQLite PHPUnit suite; no final SQLite, Pint, OpenAPI, frontend-contract or build result is claimed yet.
  - Operations MySQL run `52658634318`, job `162961115502`: **in progress** at MySQL 8.4 migrations; full suite and rollback/reapply remain pending.
  - Security Audit run `52658634342`: **success**.
- The previous `7c0a676...` run remains historical evidence only: SQLite functional suite passed (2,190 tests / 25,959 assertions / 36 skipped), MySQL 8.4 full suite and rollback/reapply succeeded, and security audit succeeded; its static stage failed only on the formatting issue corrected in `680e4b0...`.
- The corrected source commit is followed by checkpoint-only commits `b3fa3398e866b8097ae0227e176f12fbadb4d2e9` and `c06441286cb4930630e80797550152d9fd7dc328`. No application behavior changed in those documentation commits.
- Latest observed PR #180 head: `c06441286cb4930630e80797550152d9fd7dc328`; PR remains open/unmerged and targets `main`. Feature vs `development` is diverged (1,885 ahead / 2,425 behind at this poll; merge base `abdd55484c8502d63508554e6a93f324cce50d04`). Protected refs remain unchanged.
- Next: collect the final outcomes for runs `52658634311` and `52658634318`; if the static stage is green, verify OpenAPI, frontend contracts and the Composer-backed production build. Continue code-only commercial/platform work where evidence is available, but keep external provider, legal/tax, KMS/HSM, production recovery and support/SLA gates explicitly owner-approved.

## Financial-commercial continuation — exact CI reconciliation and Pint correction

- Current implementation branch: `feature/lenya-financial-commercial-platform`; current application/test HEAD before this documentation update: `dcc0c3abc3856cef1324652b2b24ddfff9cccbb5`.
- CI evidence on the preceding code revision (`680e4b04d0064a9198dcaea28d62a7e1cf588681`): full SQLite PHPUnit suite **2,190 tests / 25,959 assertions / 36 skipped / 0 PHPUnit failures**; SQLite purchase-receipt integrity tests passed; SQLite workflow regression tests passed; SQLite migration rollback/reapply passed. `npm ci` completed with **0 reported vulnerabilities**, and Wayfinder route/action generation succeeded.
- That Tests workflow then failed at static quality only: Pint required `Illuminate\\Support\\Str` to sort after the `Illuminate\\Support\\Facades\\DB` and `Schema` imports. OpenAPI lint, frontend contract tests and production build were skipped because the static stage stopped the job.
- Corrected the import order in commit `dcc0c3abc3856cef1324652b2b24ddfff9cccbb5`; no runtime code behavior changed. The new exact-HEAD Security Audit run `52659887218` completed **success**. No exact-`dcc0c3a` Tests/MySQL rerun is visible yet.
- Operations MySQL run `52658634318` was **cancelled during the full Laravel suite**. Initial MySQL 8.4 migrations succeeded and its final migration rollback/reapply step succeeded; this is not a full MySQL suite pass. A job retry was requested, but no completed retry result is confirmed here.
- CI trigger limitation: `.github/workflows/tests.yml` and `.github/workflows/operations-mysql.yml` accept pull requests only when the base is `development`; PR #180 currently targets `main`. Security Audit does include `main` PRs and ran successfully. Do not change the PR base without explicit owner approval. Both workflows also expose `workflow_dispatch`, but no dispatch action is available in this runtime.
- Current branch comparison: feature is **1,888 commits ahead / 2,427 behind** `development`, status `diverged`; observed development HEAD `f7c84746f50405b9bd4378b405ab075249271583`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. PR #180 remains open/unmerged and still targets `main` (base SHA `0339f608ea3055254128e7008210a1311838a14d`). No protected branch was changed; no rebase, merge, cherry-pick or retarget was performed.
- Next validation: manually dispatch the Tests and Operations MySQL workflows against the current feature head from GitHub Actions (or change CI's target policy only after owner authorization); confirm Pint, OpenAPI, frontend contracts, Composer-backed build, full MySQL suite and migration rollback/reapply. Keep external provider sandbox, statutory/legal, key custody, retention, production restore/RPO/RTO and support/SLA gates explicitly owner-approved.

## Commercial reconciliation matrix review — 2026-12-30

- Re-audited the existing branch test inventory against the earlier remaining-work note. The cross-module reconciliation matrix is already implemented in the current branch; the old statement that these cases still need implementation is stale and should be treated as superseded by this inventory.
- `tests/Feature/Financial/CommerceSettlementReconciliationTest.php` contains 13 regression tests, including POS sale → provider settlement → exact bank payout without duplicate ledger posting, partial sale settlements across batches, refund-to-credit-note matching, refund idempotency, branch/account isolation, and immutable settlement evidence.
- `tests/Feature/Operations/OperationsConcurrencyTest.php` contains 30 concurrency cases, including sale posting, purchase receipt/payable creation, exact sale/purchase return replay, inventory reservation, cash-shift close vs cash movement, payable/receivable payment races, accounting-period close, and duplicate settlement evidence prevention.
- `tests/Feature/Operations/SharedOperationsServiceTest.php` covers weighted-average purchase receipts, supplier credit notes and payable allocation, supplier cash refunds, POS ledger posting, sale return COGS, cash-shift reconciliation, and foreign-currency bank payments. `StoreVerticalRoutesTest.php` covers received-purchase inventory/payable posting and POS ledger posting.
- These tests are present in the **2,190-test SQLite suite** that passed on the preceding code revision. Exact-current-branch MySQL verification remains pending; the retry of MySQL job `162965775689` is currently in the full Laravel suite after successful MySQL 8.4 migrations.
- The isolated MySQL 8.4 backup/restore rehearsal is implemented and scoped to two disposable CI databases; it validates exact DECIMAL values, foreign keys, procedure, trigger execution and event metadata. It is not production backup proof and has not been claimed as one. Production backup coverage, encryption/key custody, cross-region copy, restore credentials, approved RPO/RTO and owner sign-off remain external operational gates.
- No new accounting formula, historical FX rewrite, production purge, live-provider call, or production restore was introduced. Such actions still require approved policy or owner-controlled infrastructure.

## Latest branch/ref poll — 2026-12-30

- Feature ref before this checkpoint append: `edac08c3158f0a85a4d883d28045bb53f45fbe5f`; latest code/test change remains `dcc0c3abc3856cef1324652b2b24ddfff9cccbb5` (the subsequent commits only updated checkpoints).
- MySQL retry: workflow run `52658634318`, latest attempt job `162965775689`, has completed setup and MySQL 8.4 migrations and is still executing the full Laravel suite; migration rollback/reapply is pending. No completed MySQL result is claimed.
- Security Audit `52659887218` passed on the formatting-corrected code head `dcc0c3a`. The standard Tests/Operations MySQL workflows have no new run on the current PR head because their pull-request triggers target `development` only, while PR #180 targets `main`; no workflow dispatch action is available in this runtime.
- Fresh Git ref check: `main` remains exactly `0339f608ea3055254128e7008210a1311838a14d` (unchanged); `development` is now `628393ea5d4c49da0f6e5c6e62bedee101c27026`; feature ref is `edac08c3158f0a85a4d883d28045bb53f45fbe5f` before this append.
- Fresh compare: feature is **1,891 ahead / 2,429 behind** `development`, status `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. PR #180 remains open/unmerged and targets `main`. No protected ref was modified and no integration operation was performed.

## Financial domain regression inventory — 2026-12-30

- Re-audited the remaining bank/cheque, legacy FX and report scope against committed tests. The listed functional edge cases are already implemented and covered; the remaining finance gate is primarily approved policy/operational sign-off, not an unimplemented transaction workflow.
- `tests/Feature/Financial/ChequeManagementTest.php` contains 20 tests: tenant/workspace/branch scope, incoming/outgoing cheque book lifecycle, partial and multi-document settlement/reversal, stored FX snapshot and idempotent retry after rate revision, append-only event history, aging buckets and organization timezone, payroll permission boundaries, bank statement matching/import, reminder idempotency/privacy, working-day maturity adjustments and multi-currency account settlement.
- `tests/Feature/Financial/LegacyLedgerFxSnapshotTest.php` contains 4 tests for immutable/idempotent snapshots, reversal reporting, paginated legacy review backlog, closed-period guards and workspace/currency-pair isolation.
- `tests/Feature/Financial/FinancialReportTest.php` contains 14 tests for reversal-aware/currency-separated reports, exact decimal aggregation, legacy base vs unconvertible FX treatment, journal categories, organization-timezone filters, CSV formula-injection defense, branch-scoped cash-flow forecasts and cheque maturity handling.
- These tests are part of the full SQLite run that passed on the pre-Pint-fix code revision. Exact-current-branch MySQL verification remains pending in job `162965775689`; the full Laravel suite is still running after successful MySQL migrations.
- Do not invent statutory posting formulas or bulk-rewrite historic FX records. A statutory accounting policy, source-document evidence, migration operator and owner-approved reconciliation procedure are required before those operations can be finalized.

## Final poll for this continuation — 2026-12-30

- Current feature ref before this checkpoint append: `d9ae8a76e1e4c2710131627af2a21dfcbe6fadf3`; current code/test fix remains `dcc0c3abc3856cef1324652b2b24ddfff9cccbb5`.
- Protected refs verified directly: `main` = `0339f608ea3055254128e7008210a1311838a14d` (unchanged); `development` = `628393ea5d4c49da0f6e5c6e62bedee101c27026`.
- Fresh feature/development comparison: **1,895 ahead / 2,429 behind**, `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 head = `d9ae8a76e1e4c2710131627af2a21dfcbe6fadf3`; state open, unmerged, target `main`. No PR target change, merge, rebase or cherry-pick.
- MySQL job retry `162965775689` remains in progress in the full Laravel suite; initial MySQL 8.4 migrations passed, migration rollback/reapply is pending. No completed MySQL suite claim.
- SQLite suite passed on `680e4b0` (2,190 tests / 25,959 assertions / 36 skipped); SQLite purchase-receipt integrity, workflow regression and migration rollback/reapply checks passed. Pint was corrected in `dcc0c3a`; Security Audit `52659887218` passed on that corrected code head. OpenAPI, frontend contracts, Composer-backed build and latest-HEAD test matrix are still unverified.
- Neither `main` nor `development` was changed. This checkpoint does not grant merge approval or production release authorization.

## Frontend static-quality repair and MySQL verification — continuation

- Financial application/test changes on this continuation: `dcc0c3abc3856cef1324652b2b24ddfff9cccbb5` (Pint import-order correction); cross-project lint fixes in `resources/js/landing-experience.ts` (`89113045b677263cbdc9187c11a7b1d3469a4baa`) and `resources/js/landing.ts` (`2a44f597378beec6bc05218d1b0783ce9b17056a`). The two frontend changes replace three meaningless `void element.offsetWidth` expressions with `element.getBoundingClientRect()`, preserving the synchronous layout read used to restart CSS transitions while removing the three TypeScript lint warnings. No business or financial behavior changed.
- Exact `dcc0c3a` Tests run `52659879698`: SQLite PHPUnit **2,190 tests / 25,959 assertions / 36 skipped / 0 PHPUnit failures**; receipt integrity, workflow regression and SQLite migration rollback/reapply all passed. Pint then passed, but `vp check --no-fmt` failed on exactly three `typescript(no-meaningless-void-operator)` warnings in the two landing scripts; OpenAPI, frontend contracts and build were skipped.
- The three warnings were corrected. The first follow-up Tests run `52670054874` (head `8911304`, which contains the first of the two frontend fixes) is currently running the full SQLite suite. The final head Tests run `52670061722` (head `2a44f59`, containing both fixes) is queued behind the first run due workflow concurrency; exact-head Security Audit `52670064399` completed **success**. Do not claim final Static Quality/OpenAPI/Frontend/Build until the latest head workflow completes.
- MySQL 8.4 run `52658634318`, retry attempt job `162965775689`, completed **success**: full Laravel suite **2,187 passed / 3 skipped / 25,557 assertions**, followed by successful MySQL migration rollback/reapply. Its source SHA was `680e4b0`; the only later PHP-source delta was the import-order-only correction in `dcc0c3a`, and the two later changes are frontend-only. This is strong functional evidence, but not a claim that the latest frontend-only SHA was re-run on MySQL.
- Exact `dcc0c3a` Security Audit `52659887218` passed; exact `2a44f59` Security Audit `52670064399` passed.
- Current branch head before this checkpoint append: `2a44f597378beec6bc05218d1b0783ce9b17056a`; latest observed `development` = `6f9f849ec9f81048449f35a1eae55e84869a4229`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development: **1,899 ahead / 2,433 behind**, `diverged`, merge base `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains open/unmerged targeting `main`. Do not retarget, merge, rebase or cherry-pick without explicit owner approval. Neither protected branch was modified.
- Next: let the first Tests run finish, then inspect queued latest-head Tests `52670061722`; confirm Pint/TypeScript quality, OpenAPI lint, frontend contract suite and Composer-backed Vite build. Re-run only the validation steps that actually fail. Keep the provider, statutory policy, key-custody, production recovery and support/SLA gates owner-approved.

## Isolated MySQL backup/restore rehearsal verification

- Exact-current rehearsal script and workflow changes were validated by backup/restore run `51668797506`, commit `5a3e261ff7ed3d7e69a87ca9191ab20d694c9066`: workflow/job **success** on MySQL **8.4.13**.
- The isolated run used two separate run-scoped disposable databases. It verified the restored rows and exact DECIMAL amounts, foreign-key enforcement, stored procedure, trigger execution and scheduled-event metadata. It generated an 8,278-byte dump; SHA-256 `cdda6fbdaaff41847338bd17dffd963c3f108a0f691ae3bea0d2e81a74757687`; observed backup duration 63 ms and restore duration 78 ms in that synthetic CI fixture.
- This confirms the script's isolated CI restore path only. It is not a production database/file restore, encryption/key-custody proof, cross-region copy, or an approved RPO/RTO guarantee. Production recovery remains owner/infrastructure-gated.

## Follow-up CI result — final landing lint correction queued

- Tests run `52670054874`, source head `89113045b677263cbdc9187c11a7b1d3469a4baa`, completed with **failure only at static quality**. Full SQLite PHPUnit suite **2,190 tests / 25,959 assertions / 36 skipped / 0 failures**; purchase receipt integrity, SQLite workflow regressions and SQLite migration rollback/reapply all passed. npm install and Wayfinder generation passed. Pint passed. TypeScript check found exactly one remaining `no-meaningless-void-operator` warning in `resources/js/landing.ts:307`; OpenAPI, frontend contracts, build and loyalty tests were skipped after static failure.
- That one remaining expression was then corrected in `2a44f597378beec6bc05218d1b0783ce9b17056a`. Source verification confirms zero remaining `void <element>.offsetWidth` expressions in either landing script. Latest-head Tests run `52670061722` is now **in progress** on `2a44f59`; no final Static Quality/OpenAPI/Frontend/Build result is claimed yet. Exact-head Security Audit `52670064399` passed.
- The complete MySQL 8.4 suite remains proven at code-equivalent `680e4b0`: 2,187 passed / 3 skipped / 25,557 assertions, migration rollback/reapply success. The only post-`680e4b0` PHP edit was import sorting in a test file; the subsequent changes are frontend-only.
- Isolated backup/restore rehearsal on the current rehearsal script (commit `5a3e261`, run `51668797506`) passed on MySQL 8.4.13; synthetic restore validated row/decimal values, FK, procedure, trigger and event. This is not a production restore or RPO/RTO sign-off.

## Mission evidence retention safety improvement — 2026-12-30

- Added `--dry-run` to `platform-missions:purge-expired-evidence` in commit `5185ac9719b22d3fd1ca54fa1ba48e4c7166a459`. It counts selected expired final-state records, counts those with safe storage metadata, and separately reports unsafe paths/disk references. The path performs no file access/deletion, DB update, quota release or Audit write.
- Added non-destructive tests in `fc0c45183b4e077b5e5cad961ec05b2151928dc6` for eligible candidates and unsafe path rejection. Extended the compatibility alias in `8fc90b0221ce96a00cb4eff772b709abb418f08d` to forward `--dry-run`, and added alias non-mutation coverage in `5e478e68ad31bce294b95c873642dd63e438f2a3`.
- Documented the operator preflight and the fact the destructive mission-evidence purge is intentionally **not scheduled** pending approved legal retention periods, legal-hold handling, named data owner, and recovery evidence. Default execution now refuses; permanent deletion requires explicit `--force` after approval. No purge was run during this work.
- Latest code-head Security Audit `52671838000` passed. Tests workflow `52671832679` is queued; Operations MySQL workflow `52671832694`, job `163004719292`, has begun MySQL service initialization. No result for the new command/tests is claimed until both runs finish.
- Latest code/test head at the time of this note: `5e478e68ad31bce294b95c873642dd63e438f2a3`. Main remains `0339f608ea3055254128e7008210a1311838a14d`; development was last read at `2b0e650201447507af02ae885a2feaa81249dce3`. PR #180 remains open/unmerged targeting `main`; no protected branch or PR target was changed.

## Explicit confirmation for irreversible mission-evidence purge — 2026-12-30

- The destructive command `platform-missions:purge-expired-evidence` now requires `--force`; invoking it without `--dry-run` or `--force` returns failure before any file, DB, quota or Audit mutation. The non-destructive `--dry-run` remains available without confirmation.
- The compatibility alias `platform-missions:prune-evidence` forwards both flags; `--force` behavior and default refusal have dedicated tests. The legacy purge-only test invocations were updated to pass `--force` explicitly. Code/test/docs changes: `776ad56`, `ba93468`, `0119f26`, `aa59f37`.
- Security Audit on code head `0119f26` passed (`52672931358`). Security Audit on docs-updated head `aa59f37` is in progress. SQLite Tests run `52672931502` (head `0119f26`) is executing the full SQLite suite. Operations MySQL run `52672931388` (head `0119f26`) completed migrations successfully and is executing the full Laravel suite; no new final result is claimed yet.
- Earlier CI on `05ff2ce` was superseded before completion. Its SQLite suite had not yet been reported; the previous static failure on `fc0c451` was only the extra blank line in the new test file and has been corrected in `05ff2ce`.
- The destructive purge remains unscheduled. `--force` is a technical confirmation gate, not evidence that legal retention, legal holds or production recovery have been approved. No purge operation was run.
- Latest feature ref before this checkpoint append: `aa59f37f44fe25dd218536217c9049efe02aa745`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`; `development` is `756c5617aac437ac4e58b7ea4303691d0db794cb`. PR #180 remains open/unmerged targeting `main`; no protected ref changed, no PR retarget or merge.

## Current explicit-force validation status — 2026-12-30

- Added `--force` to the purge command and compatibility alias; omission now returns failure before mutation. `--dry-run` continues to work without force. Added tests for default refusal/no mutation and alias forwarding of explicit force; updated existing purge tests to state force explicitly.
- Main implementation commit `776ad56e7f48687fb9d4a29a6f43d903a70a154c`; alias `ba934680a0e954b159b4fde7e9e39860418b5788`; tests `0119f26190c83734c87b8a05198f9ac39a65372b`; operator docs `aa59f37f44fe25dd218536217c9049efe02aa745`.
- Tests run `52672931502` (test job `163008581347`, code head `0119f26`) is executing the full SQLite PHPUnit suite. MySQL run `52672931388` (job `163008372365`) passed installation and initial MySQL 8.4 migrations and is executing the full Laravel suite; no final result yet. Security Audit on `0119f26` passed (`52672931358`). Security Audit for latest docs head is queued.
- Current feature ref before this checkpoint-only update: `517f78951ae4d1377a7682c31a7a17bb838cfe72`; observed `main` remains `0339f608ea3055254128e7008210a1311838a14d`; `development` is `5993976f4199054d5512466fac00384e083f3207`. Feature vs development: 1,919 ahead / 2,441 behind, diverged; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`.
- PR #180 remains open/unmerged targeting `main`. No protected branch, PR target or integration history was changed.

## Latest static-format correction and revalidation — 2026-12-30

- Test run `52672931502` on code head `0119f26190c83734c87b8a05198f9ac39a65372b` completed all SQLite PHPUnit stages successfully: full suite, receipt integrity, workflow regression and migration rollback/reapply. Static Quality then failed only because of one extra blank line before the compatibility-alias dry-run test in `tests/Feature/PlatformMissions/PurgeExpiredPlatformMissionEvidenceTest.php` (`class_attributes_separation`). OpenAPI, frontend contract and build steps were skipped after this static failure.
- Corrected the exact blank line in commit `d6fc0c2111ca9e32d1564dfd572618450b82769b`; no behavior or assertions changed. Exact-head Tests run `52673917782` is now active on the quality job, first running AI load-test tooling validation before SQLite. Exact-head Operations MySQL run `52673917781` is queued; latest-head Security Audit `52673925551` is in progress.
- Earlier Tests run `52672931502` had a full SQLite suite pass and all migration/regression checks pass; only the one style rule blocked later steps. MySQL run `52672931388` on the same PHP changes passed Composer install and MySQL migrations and remained in the full Laravel suite; it was superseded by the new head before a final result was confirmed.
- Latest branch ref before this checkpoint append: `d6fc0c2111ca9e32d1564dfd572618450b82769b`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`; `development` is `58fd3005205089e0e926cb7fdb5898ec76b5dc1f`. PR #180 remains open/unmerged targeting `main`; no protected refs, PR target or integration history changed.

## Scheduled retention preview coverage — 2026-12-30

- Added `--dry-run` to scheduled AI Knowledge, Data Export, Data Import, SMS delivery-report and API idempotency cleanup commands. The dry-run paths only count expired candidates and report unsafe private-storage metadata; they do not delete files/rows, release quota or write Audit records.
- Added matching non-mutating preview methods for Data Export and Data Import. Import preview path matching was corrected to use the exact same local-disk/32-hex filename rule as the purge implementation in commit `2e8535a`.
- AI Knowledge actual cleanup now refuses source paths outside the source's exact Tenant/Workspace directory before deleting chunks or files. Empty paths remain eligible for record-only cleanup; unsafe paths are skipped and reported as failed cleanup attempts.
- Added regressions for AI preview (including cross-workspace path rejection), Import/Export previews (file, record, quota and Audit preservation), SMS preview plus existing normal pruning behavior, and API idempotency preview plus normal pruning behavior.
- Code/test commits: `e6d0bff`, `4105ed6`, `2f1557d`, `6889788`, `a7d4aef`, `4237521`, `c13e609`, `d09db49`, `b1216b0`, `fe65636`, `2b45310`, `f54fe84`, `192b1e8`, `2e8535a`.
- Prior complete CI on `d6fc0c2` passed: full SQLite suite, purchase receipt, workflow regression, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, frontend build and loyalty regression. The updated preview commit is now in fresh validation: Tests run `52675200887`, Operations MySQL run `52675200966`, Security Audit `52675207577`; at checkpoint time these are pending/queued, so no passing result is claimed for the latest preview changes.
- MySQL 8.4 run `52675097358` on prior preview head `192b1e8` was still in progress at the last poll; it was superseded by the Import path-regex correction. Latest preview head before this checkpoint update: `2e8535affba449ecada1b2a048872783ac23741e`.
- Current protected refs at the last fresh read: `main` = `0339f608ea3055254128e7008210a1311838a14d`; `development` = `0e88c3ab723682bbe15e811815aea1868052836a`. PR #180 remains open/unmerged targeting `main`; no merge, rebase or retarget was performed.

## Retention preview test correction and current validation — 2026-12-30

- MySQL run `52675200966` on code head `2e8535a` passed Composer installation and MySQL 8.4 migrations, then failed before PHPUnit execution because two newly-added Data Exchange test methods had duplicate names. The fatal declaration was in `tests/Feature/DataExchange/DataExchangeWorkflowTest.php`; no migration or application logic failed in that run.
- Removed the duplicate second copies of the Import and Export dry-run tests in commit `bc97f0e6d3d5f0987b206ed3e65020f2222de677`. A full duplicate-method scan now reports no repeated test names in the four affected retention test files.
- During path-parity review, Export preview's filename regex was aligned with the actual purge regex in `e84d4b9ef793f7e87243a875ca07b71575f9faa0`; Import preview regex was previously aligned in `2e8535a`. Both previews now recognize the same safe 32-hex private filenames as the corresponding destructive command.
- Latest code-head Security Audit `52675868705` succeeded. Operations MySQL run `52675859855` has passed setup/install and migrations and is currently in the full Laravel suite. Tests run `52675859966` is pending runner assignment. Older SQLite run `52675683048` is still running full suite on `bc97f0e`; its Import/Export preview path behavior predates the final Export regex correction and is not final-head evidence.
- The previous full CI on `d6fc0c2` passed SQLite, receipt/workflow regressions, migration rollback/reapply, static quality, OpenAPI, frontend contracts, frontend build and loyalty tests. That green result validates the earlier force/dry-run mission purge work, not the newest scheduled-retention preview changes.
- Latest code/test head under validation: `e84d4b9ef793f7e87243a875ca07b71575f9faa0`. Current refs at last read: `main` = `0339f608ea3055254128e7008210a1311838a14d`; `development` = `5d6780922a2bdcf0067f9277e89b248debfe316d`. PR #180 remains open/unmerged targeting `main`; no protected branch or PR target was modified.

## Current-head static repair and CI reconciliation — 2026-12-30

- Current code change: `2063e531f8fe41009ebc138220190093392ad7f2` adds the missing import for `ManageWorkspaceExchangeRates` and replaces its fully-qualified inline reference in `DataExportService`. This is a lint-only refactor; no runtime behavior or retention criteria changed.
- On prior functional code head `e84d4b9ef793f7e87243a875ca07b71575f9faa0`, MySQL 8.4 Operations run `52675859855` succeeded end-to-end: **2,197 passed / 3 skipped / 25,625 assertions**, including MySQL 8.4 migrations and migration rollback/reapply.
- SQLite Tests run `52675859966` on `e84d4b9` passed the full PHPUnit suite, purchase receipt integrity, workflow regression and SQLite migration rollback/reapply. It failed only at Static Quality because `ManageWorkspaceExchangeRates::SOURCES` used a fully-qualified class name without the required import. OpenAPI, frontend contracts, frontend build and loyalty tests were skipped after that static failure.
- Corrected in `2063e53`. Exact-head Security Audits `52679064011` and `52679070156` succeeded. Tests run `52679063948` is running the full SQLite suite; Operations MySQL run `52679063996` passed setup/install and MySQL 8.4 migrations and is running the full Laravel suite. Latest-head test outcomes are not yet final.
- Current branch head before this checkpoint-only update: `2063e531f8fe41009ebc138220190093392ad7f2`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`; `development` was last observed as `8aed22178b0c4b79ab577eb3b6deb2848559ee74`. PR #180 remains open/unmerged targeting `main`. Feature branch is still diverged substantially from development (last compare: 1,946 ahead / 2,463 behind); do not rebase or merge without owner approval.
- The scheduled-retention preview changes apply only to expired AI memory/knowledge, Data Exchange import/export files, SMS delivery reports and API idempotency records. They add inspection-only flags and do not alter retention windows or scheduler cadence. Financial ledgers, invoices, payments, reservations and Provider operation history remain excluded from automatic purge absent a separately approved policy.

## Current scope and historical completion estimate reconciliation — 2026-12-30

- Historical estimate on the earlier branch snapshot (`75% overall; Financial 97%, Commercial 68%, Integrations 92%, Platform 42%`) is **superseded** and must not be used as the current status. It predates the later reconciliation/concurrency, cheque/FX/report and retention-preview inventories recorded below.
- The cross-module commercial reconciliation matrix is implemented and represented in the branch tests: POS/provider settlement to bank payout, partial settlement batches, refund/credit-note reconciliation and idempotency, purchase receipt/payable creation, supplier credit/refund, sale/purchase returns, cash-shift reconciliation, AR/AP partial payment races, accounting period close and prevention of duplicate settlement posting.
- Financial edge-case coverage is also present: 20 cheque lifecycle/reversal/FX/maturity tests, 4 legacy-FX snapshot/review/immutability tests, and 14 financial report/cash-flow/currency/CSV-safety tests. Their exact files/test names are documented in the earlier “Financial domain regression inventory” section.
- Subscription lifecycle, data retention previews and guarded mission-evidence purge are implemented; the mission purge requires `--force` for actual deletion, while `--dry-run` never mutates records or files. The scheduled AI/Data Exchange/SMS/API cleanup commands now expose non-destructive previews.
- Remaining implementation/release work is no longer the missing settlement matrix. The unresolved gates are external/owner-controlled: official Vandar/Stripe/marketplace/POS contracts and isolated Sandbox credentials; statutory/tax approval and official conformance vectors; HSM/KMS key custody/rotation; approved legal retention and legal-hold policy; production encrypted database/object-store restore evidence with approved RPO/RTO; local WAMP/browser/RTL/accessibility acceptance; named support/SLA ownership.
- Latest exact code/test change is `2063e531f8fe41009ebc138220190093392ad7f2` (lint-only import correction). MySQL on immediately preceding functional code `e84d4b9` passed **2,197 tests / 25,625 assertions / 3 skipped** with migration rollback/reapply; SQLite suite, receipt, workflow regression and migration rollback/reapply passed on the same code, with Static Quality then failing only for the missing import now fixed. Exact-head tests and MySQL are in progress on `2063e53`; Security Audits succeeded.
- PR #180 remains open, empty description/body, targets `main`, and reports 1,160 changed files / 280,044 additions / 13,791 deletions. The branch is diverged from `development` (latest compare: 1,948 ahead / 2,469 behind). This is **not merge-ready**. Do not retarget, rebase or merge without explicit owner approval.

## Exact code-head SQLite quality result — 2026-12-30

- Tests run `52679063948`, quality job `163028463174`, for code head `2063e531f8fe41009ebc138220190093392ad7f2` completed **success**.
- Passed steps: full SQLite PHPUnit suite; purchase receipt integrity; workflow regression; SQLite migration rollback/reapply; npm dependency installation (0 reported vulnerabilities); Wayfinder definitions; Static Quality; OpenAPI lint; frontend contract tests; frontend production build; SQLite loyalty regression.
- Exact-head Security Audits `52679064011` and `52679070156` succeeded.
- Operations MySQL run `52679063996`, job `163028461462`, passed MySQL 8.4 setup, dependency installation and initial migrations; complete Laravel suite remains **in progress**. MySQL migration rollback/reapply is pending and no latest-head MySQL success is claimed yet.
- This replaces the earlier `e84d4b9` quality failure record: its only defect was the missing `ManageWorkspaceExchangeRates` import, fixed by `2063e53`. All final quality stages now pass on the corrected code head.

## Exact-head SQLite suite and frontend evidence — 2026-12-30

- Exact code head `2063e531f8fe41009ebc138220190093392ad7f2`, Tests run `52679063948`, quality job `163028463174`: **success**.
- Full SQLite PHPUnit: **2,200 tests / 26,027 assertions / 36 skipped**.
- SQLite purchase receipt integrity, workflow regression and migration rollback/reapply: **success**.
- Frontend contract tests: **591 passed / 0 failed**. Static Quality, public OpenAPI lint, production frontend build, Wayfinder generation, npm installation and loyalty regression: **success**. npm audit in that job reported **0 vulnerabilities**.
- Exact-code Security Audit runs `52679064011` and `52679070156`: **success**.
- MySQL 8.4 run `52679063996`, job `163028461462`: migrations passed; full Laravel suite remains in progress and migration rollback/reapply is pending. No exact-head MySQL success claim yet.

## Latest final ref poll — 2026-12-30

- Current implementation/test code head: `2063e531f8fe41009ebc138220190093392ad7f2` (the subsequent commits only updated documentation/checkpoints).
- Exact-head Tests run `52679063948`: **success** — 2,200 SQLite PHPUnit tests / 26,027 assertions / 36 skipped; receipt integrity, workflow regression, SQLite migration rollback/reapply, Static Quality, OpenAPI lint, 591 frontend contract tests, frontend build and loyalty regression all passed.
- Exact code-head Security Audit `52679064011` / `52679070156`: **success**. Latest checkpoint Security Audits `52680272304`, `52680457289`: **success**.
- MySQL 8.4 Operations run `52679063996`, job `163028461462`: setup, install and initial migrations passed; complete Laravel suite is still in progress; migration rollback/reapply remains pending. Earlier functional equivalent `e84d4b9` completed 2,197 passed / 3 skipped / 25,625 assertions and rollback/reapply, but exact `2063e53` MySQL outcome is not yet confirmed.
- Latest branch ref before this checkpoint append: `58b0caa1c6ab46e26b0170caaf5fd5657ac46f09`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`; `development` is now `e6b70867d148b38d74e01a991060037eb10350fb`.
- Fresh compare: feature branch is **1,954 ahead / 2,475 behind** development, diverged; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. PR #180 remains open/unmerged targeting `main`; no merge, rebase or retarget.
- No changes were made to `main` or `development`. This branch is not merge-ready until the exact-head MySQL run completes and an owner-approved branch integration/PR-target plan resolves the severe divergence. Provider contracts/sandboxes, statutory policy, KMS/HSM custody, legal hold/retention, production restore/RPO/RTO and support/SLA remain owner-gated.


## Financial/commercial implementation closure and exact-head validation — 2026-12-30

- Branch: `feature/lenya-financial-commercial-platform`. Code/test head: `2063e531f8fe41009ebc138220190093392ad7f2`. Previous branch HEAD before this checkpoint commit: `7fd712b16e142c0b26a95ee8d516db6f7f6dab2c`.
- Exact-head Tests run `52679063948`: **success**. SQLite suite: **2,200 tests / 26,027 assertions / 36 skipped**. Purchase-receipt integrity, workflow regression and migration rollback/reapply passed. Static Quality, OpenAPI lint, frontend production build, Wayfinder, loyalty regression and **591 frontend contracts (0 failures)** passed; npm audit reported **0 vulnerabilities**.
- Exact-head Operations MySQL run `52679063996`, job `163028461462`: **success** on MySQL 8.4. Full Laravel suite: **2,197 passed / 3 skipped / 25,625 assertions**. MySQL migration rollback/reapply also passed.
- Exact-code Security Audit runs `52679064011` and `52679070156`: **success**. The latest lint-only code correction imports `ManageWorkspaceExchangeRates` in `DataExportService`; no business behavior changed.
- Implementation coverage in this branch includes the cross-domain sales/POS settlement-to-bank, refunds/credit notes, purchase receipt/payable and supplier refund flows; bank and cheque reconciliation; accounting-period closing and immutable snapshots; currency/legacy-FX safeguards and reports; subscription lifecycle and quotas; and non-mutating retention previews with guarded irreversible purge. The detailed preceding sections of this checkpoint remain the feature inventory.
- Remaining release gates are external/owner-controlled, not safe autonomous implementation tasks: verified official provider contracts and sandbox credentials (Vandar/Stripe/marketplace/POS); approved statutory/tax rules and conformance vectors; KMS/HSM key custody and rotation; approved retention/legal-hold policy; production encrypted database/object-store restore evidence and signed RPO/RTO; local WAMP and real-browser RTL/accessibility acceptance; and named support/SLA ownership. No live provider transaction, statutory submission, production purge, production restore or key-custody operation was performed.
- GitHub CI evidence is not a substitute for local WAMP/browser or production acceptance. The exact-head CI jobs above passed; the browser-specific assistant job in that workflow was skipped, so no real-browser pass is claimed.
- PR **#180** remains open/unmerged and currently targets `main`. Feature vs `development` is **1,956 ahead / 2,475 behind**, diverged from merge base `abdd55484c8502d63508554e6a93f324cce50d04`. This is **not merge-ready**. Do not retarget, rebase, merge or cherry-pick without explicit owner approval.
- At this checkpoint: `main` = `0339f608ea3055254128e7008210a1311838a14d`; `development` = `e6b70867d148b38d74e01a991060037eb10350fb`. Neither protected branch was modified. Only this feature branch's checkpoint documents are updated in the following commit.
- Next: collect the named external approvals/evidence above, then produce an owner-approved integration plan for the diverged branch; rerun validation on the eventual integration candidate. No merge or release authorization is implied by these green CI results.


## Ref reconciliation after checkpoint validation — 2026-12-30

- Immediately before this documentation-only follow-up: feature HEAD `64e62ce995417fd48f7cc78ade2d6e671bc9af6e`; `development` HEAD `71474c5199dad18c916b2d58aeb24ba2025169f4`; `main` HEAD `0339f608ea3055254128e7008210a1311838a14d`.
- At that exact poll, feature vs `development` was **1,957 ahead / 2,477 behind**, status **diverged**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. The earlier 1,956/2,475 snapshot predates parallel commits on `development`.
- PR #180 remained open/unmerged, head `64e62ce995417fd48f7cc78ade2d6e671bc9af6e`, base `main`. No PR target, branch history or protected ref was changed.
- This follow-up updates only the two checkpoint documents. Validated application code/test head remains `2063e531f8fe41009ebc138220190093392ad7f2`; no code behavior changed and no new test run is claimed for a documentation-only commit.


## Integration attempt and conflict gate — 2026-12-30

- User explicitly requested integration and merge. The destination was kept on `development`; `main` was not modified.
- PR #180 was retargeted from `main` to `development` (metadata change only). It remains open and unmerged.
- Latest ref poll at this note: feature `56c5b1c649813e18e14f55730ca903733bc1d3da`; `development` `414e9f471eb84aa6937225b78f8ba42d4bc671fa`; `main` `0339f608ea3055254128e7008210a1311838a14d`.
- Fresh compare: **1,958 ahead / 2,480 behind**, merge base `abdd55484c8502d63508554e6a93f324cce50d04`; branch history remains diverged.
- PR #180 current snapshot: base `development`, head `56c5b1c649813e18e14f55730ca903733bc1d3da`, **358 changed files**, 81,276 additions / 5,787 deletions; GitHub reports `mergeable=false`, `mergeable_state=dirty`.
- A full tree comparison against the common merge base found 276 files changed only on the feature side, 375 only on the development side, and **79 paths changed differently on both sides** (3 additional shared paths have identical final blob content). These 79 are potential content-conflict paths; this is not a claim that every one is a literal textual conflict.
- The overlapping set includes core financial controllers/services, financial documents, reconciliation/cheque logic, Data Exchange, operations services, subscriptions/permissions, routes, finance pages and regression tests. Blindly choosing one side would risk losing independent work.
- No rebase, force-push, cherry-pick, merge commit or direct write to `development` was performed. No code was changed during this integration attempt. `main` remains untouched.
- The feature-only validation evidence remains: SQLite 2,200 tests / 26,027 assertions / 36 skipped; MySQL 8.4 2,197 passed / 25,625 assertions / 3 skipped; 591 frontend contracts; Static Quality, OpenAPI, build, rollback/reapply and exact-code Security Audit passed. **These results do not validate the combined development + financial tree.**
- PR Security Audit after retargeting passed, but the full Tests/MySQL workflows have not produced an exact combined-tree result. The current PR base branch advanced after the last stored PR base SHA; recalculate mergeability after conflict resolution.
- Integration is blocked until the 79 overlapping paths are reconciled without dropping either branch's work, a merge candidate is created, and full SQLite/MySQL/security/frontend/browser validation passes on that exact candidate. The current GitHub-only environment did not provide a checked-out working tree for a local three-way merge/test run.
- Next: use a full checkout at the current `development` HEAD, perform a real three-way merge of the feature, resolve all conflicts, commit the merge candidate without force-updating either protected ref, validate exact candidate, then merge PR #180 into `development` only after green checks.
