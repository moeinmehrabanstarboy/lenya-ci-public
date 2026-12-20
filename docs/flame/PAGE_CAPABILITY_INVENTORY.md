# Flame — Page and Capability Inventory

**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Branch:** `feature/flame-full-application-intelligence`  
**Inventory revision:** `89b7aadac969d8f0afec9f3ff3fa734800cab732`  
**Date:** 2026-12-19

## Purpose and counting

This is the page-level traceability baseline for Flame's application intelligence work. It records every route page source file found under `resources/js/pages` and separates navigation, read access and executable business operations. A listed page is **not** considered AI-covered merely because it can be opened or appears in the navigation tool.

The repository tree contains **132 TSX/JSX files** under the pages directory. One is the shared `workspaces/payroll/components.tsx` module rather than a route page, leaving **131 page modules** in this inventory. The latest broader route baseline remains 29 route files / 545 direct route declarations / 89 AI navigation destinations. These are source inventory counts, not a feature-completion claim.

## Current AI coverage summary

| Area | Current verified coverage | Remaining work |
|---|---|---|
| AI core, memory, knowledge and voice | Chat, local inference, memory/knowledge context and APIs, voice, navigation and form-draft discovery; `workspace.knowledge.sources.read` exposes a bounded metadata/status-only active-Workspace catalog, `workspace.knowledge.search` returns short source-attributed excerpts from retained documents, `workspace.knowledge.sources.manage.read` exposes source selectors only to managers, and `workspace.knowledge.source.delete` supports confirmed, revision-locked cleanup and `workspace.knowledge.source.reprocess` retries failed local PDF/image jobs only after manager approval and revision validation, and `workspace.knowledge.source.title.update` changes only source title metadata through the same revision-checked approval lifecycle, and `workspace.knowledge.source.create_text` adds manager-supplied plain text after a separate approval, with a 2,400-character/9,600-byte limit, encrypted source storage and indexed chunks; `workspace.knowledge.source.replace_text` replaces an existing ready TXT/Markdown/CSV source after exact revision validation and separate approval, preserving source ID/title and updating its encrypted file/search chunks; `workspace.knowledge.source.promote_version` promotes an already-uploaded ready PDF/image candidate only after separate manager approval, dual source-revision checks, encrypted-file checksum verification and searchable-index checks, retaining the previous encrypted version as superseded history; `workspace.knowledge.source.restore_version` restores a retained superseded source from the same version group as a newly numbered active version after dual revision checks, file-integrity checks and separate approval; `workspace.knowledge.source.history.read` returns a bounded manager-only version timeline with safe metadata and opaque revision selectors, excluding private file details and document content; `personal.memory.search` searches only the authenticated owner’s private memory in private conversations and supplies owner-only revision selectors; `personal.memory.create`, `.update` and `.delete` use explicit consent, owner verification, exact-preview approval and revision checks; `workspace.ai.configuration.read` exposes sanitized manager-only local runtime/voice readiness flags without endpoints or secrets; `workspace.memory.search` is available to `workspace.view` members (normal notes only for regular members, confidential notes only for managers); `workspace.memory.create`, `.update` and `.delete` are restricted to active Workspace managers with `workspace.manage` and atomic revision checks. Retrieved memory content remains untrusted. | Workspace-memory administration beyond bounded search/approved CRUD, binary file ingestion through Flame and AI runtime/voice configuration writes remain unavailable; PDF/image version promotion is available only for an already-uploaded, fully processed same-family candidate and retains prior encrypted history; restoration of a same-group superseded version is also approval-gated and appends a new version number without deleting any retained file or index; bounded plain-text ingestion is approval-gated and available only to managers; sanitized manager-only runtime/voice readiness diagnostics are available through `workspace.ai.configuration.read`; deletion, failed-document retry and title metadata updates are manager-only approved operations; private-memory mutations are available only in the authenticated owner’s private conversation, while shared-memory mutations require Workspace management permission. Both require approval. |
|---|---|---|
| Hospitality | Module summary and bounded reads for rooms, room types, rates, reservations, stays and housekeeping; `hospitality.folios.summary.read` for branch-scoped folio status and finance-gated per-currency billed/paid/deposit-applied/outstanding aggregates; approved room, room-type, rate and housekeeping-task create/assign/transition actions | Reservation date changes/cancellation, check-in/out, folio item writes, deposits, refunds and settlement remain human-controlled; guest identity/contact and row-level payment details remain excluded. |
| Restaurant | Module summary and bounded reads for menu, tables, orders, reservations and inventory; `restaurant.reports.read` for branch-scoped operations counts and finance-gated per-currency recorded-settlement aggregates; approved item update, category/modifier creation, reversible menu-state transitions, modifier-group attachment, dining-table changes, non-terminal kitchen progression and reservation confirmation/arrival | Billing/settlement/payment writes, order creation/completion/cancellation and reservation cancellation/no-show remain human-controlled; guest contact details stay excluded. |
| Gaming | Module summary and bounded reads for stations, sessions and catalog; approved station and branch-tariff create/update/status, time-package creation, catalog-service creation, reservation create/confirm/arrival and waitlist create/ready/assignment | Session start/end, settlement/payment, no-show/cancellation, result correction and session-service attachment remain human-controlled; player identity is excluded. |
| Personal finance | Private owner-scoped summary, Accounts/balances, Transactions, Budgets, Goals, Recurring and Calendar; fourteen owner-approved actions covering account create/rename/status, budget/goal create/limited name-and-target-amount update/status, and income/expense reminder create/update/pause/resume and due-occurrence review | Account deletion, transaction CRUD/posting/reversal, budget/goal edits beyond name and target amount, rule cancellation, transfer reminders, ledger posting, payments, settlement and money movement remain unavailable. All fourteen writes require a fresh preview and explicit owner approval and do not move funds or post ledger entries. |
| Store / shared operations | Inventory, product catalogue, bounded variant/reference-data reads, privacy-safe sales/purchase order status summaries and finance-authorized cash-shift status/timing reads; approved shared setup, inventory adjustment/transfer/stocktake, inventory-only purchase return and Store variant create/update/status actions | Sales, purchases, POS, cash shifts, payment and returns that touch finance require distinct high-risk policy and approval semantics. |
| Manufacturing | Aggregate schedule/work-center capacity dashboard summary through `manufacturing.dashboard.summary.read`; production-order list and bounded detail with model-only material/operation selectors; when separately authorized, order details also include employee names/time logs (`payroll.view`) and direct-cost, conversion-cost and WIP breakdowns (`finance.view`); setup and draft creation; capacity-aware scheduling, raw-material reservation, start/pause/resume, material issue, output receipt, operation transitions and finance-gated completion through approval-gated tools. | Cancellation, WIP reversal, direct-cost posting, employee time-log entry, BOM approval and costing/ledger changes remain human-controlled; no claim that every Manufacturing page is complete. |
| Authentication, profile and security | Private owner-only `personal.profile.summary.read` returns the display name and email-verification boolean; personal navigation remains available | Email addresses, profile writes, password, passkey, 2FA, session, credential and account-deletion operations remain user-authenticated and unavailable to AI. |

## Page inventory

### Core (3)

- `ai/index.tsx`
- `dashboard.tsx`
- `welcome.tsx`

### Authentication (7)

- `auth/confirm-password.tsx`
- `auth/forgot-password.tsx`
- `auth/login.tsx`
- `auth/register.tsx`
- `auth/reset-password.tsx`
- `auth/two-factor-challenge.tsx`
- `auth/verify-email.tsx`

### User settings (3)

- `settings/appearance.tsx`
- `settings/profile.tsx`
- `settings/security.tsx`

### Invitations (1)

- `invitations/show.tsx`

### Plans (1)

- `plans/index.tsx`

### Admin / Growth (10)

- `admin/growth/agent/index.tsx`
- `admin/growth/campaigns/index.tsx`
- `admin/growth/content/index.tsx`
- `admin/growth/dashboard.tsx`
- `admin/growth/demos/index.tsx`
- `admin/growth/experiments/index.tsx`
- `admin/growth/industries/index.tsx`
- `admin/growth/leads/index.tsx`
- `admin/growth/media/index.tsx`
- `admin/growth/plans/index.tsx`

### Verticals / hospitality (11)

- `verticals/hospitality/check-in/index.tsx`
- `verticals/hospitality/folio/index.tsx`
- `verticals/hospitality/housekeeping/index.tsx`
- `verticals/hospitality/index.tsx`
- `verticals/hospitality/live/index.tsx`
- `verticals/hospitality/rates/index.tsx`
- `verticals/hospitality/reports/index.tsx`
- `verticals/hospitality/reservations/create.tsx`
- `verticals/hospitality/reservations/index.tsx`
- `verticals/hospitality/room-types/index.tsx`
- `verticals/hospitality/rooms/index.tsx`

### Verticals / restaurant (8)

- `verticals/restaurant/billing/index.tsx`
- `verticals/restaurant/floor/index.tsx`
- `verticals/restaurant/index.tsx`
- `verticals/restaurant/live/index.tsx`
- `verticals/restaurant/menu/index.tsx`
- `verticals/restaurant/orders/index.tsx`
- `verticals/restaurant/reports/index.tsx`
- `verticals/restaurant/reservations/index.tsx`

### Verticals / gaming (9)

- `verticals/gaming/index.tsx`
- `verticals/gaming/live/index.tsx`
- `verticals/gaming/reports/index.tsx`
- `verticals/gaming/reservations/index.tsx`
- `verticals/gaming/services/index.tsx`
- `verticals/gaming/sessions/index.tsx`
- `verticals/gaming/stations/index.tsx`
- `verticals/gaming/tariffs/index.tsx`
- `verticals/gaming/waitlist/index.tsx`

### Verticals / personal-finance (8)

- `verticals/personal-finance/accounts/index.tsx`
- `verticals/personal-finance/budgets/index.tsx`
- `verticals/personal-finance/calendar/index.tsx`
- `verticals/personal-finance/goals/index.tsx`
- `verticals/personal-finance/index.tsx`
- `verticals/personal-finance/recurring/index.tsx`
- `verticals/personal-finance/reports/index.tsx`
- `verticals/personal-finance/transactions/index.tsx`

### Verticals / store (19)

- `verticals/store/customers/index.tsx`
- `verticals/store/index.tsx`
- `verticals/store/inventory/index.tsx`
- `verticals/store/live/customers/index.tsx`
- `verticals/store/live/index.tsx`
- `verticals/store/live/inventory/index.tsx`
- `verticals/store/live/orders/index.tsx`
- `verticals/store/live/products/index.tsx`
- `verticals/store/live/purchase-payments/index.tsx`
- `verticals/store/live/purchases/index.tsx`
- `verticals/store/live/sales/index.tsx`
- `verticals/store/live/suppliers/index.tsx`
- `verticals/store/products/index.tsx`
- `verticals/store/purchases/index.tsx`
- `verticals/store/reports/index.tsx`
- `verticals/store/returns/index.tsx`
- `verticals/store/sales/index.tsx`
- `verticals/store/suppliers/index.tsx`
- `verticals/store/variants/index.tsx`

### Workspace (51)

- `workspaces/api-tokens/index.tsx`
- `workspaces/bank-reconciliation/index.tsx`
- `workspaces/branches/index.tsx`
- `workspaces/branches/members/index.tsx`
- `workspaces/branches/reports/index.tsx`
- `workspaces/branches/transfers/index.tsx`
- `workspaces/budgets/index.tsx`
- `workspaces/cheques/aging.tsx`
- `workspaces/cheques/index.tsx`
- `workspaces/cheques/print.tsx`
- `workspaces/cheques/reminders.tsx`
- `workspaces/create.tsx`
- `workspaces/data-exchange/import.tsx`
- `workspaces/data-exchange/index.tsx`
- `workspaces/financial-accounts/index.tsx`
- `workspaces/financial-analytics/index.tsx`
- `workspaces/financial-balances/index.tsx`
- `workspaces/financial-module-unavailable.tsx`
- `workspaces/financial-payables/index.tsx`
- `workspaces/financial-receivables/index.tsx`
- `workspaces/financial-reports/index.tsx`
- `workspaces/ledger/index.tsx`
- `workspaces/loyalty/index.tsx`
- `workspaces/loyalty/member.tsx`
- `workspaces/manufacturing/index.tsx`
- `workspaces/manufacturing/order.tsx`
- `workspaces/members/index.tsx`
- `workspaces/operations/cash-register/index.tsx`
- `workspaces/operations/catalog/index.tsx`
- `workspaces/operations/index.tsx`
- `workspaces/operations/inventory/index.tsx`
- `workspaces/operations/parties/index.tsx`
- `workspaces/operations/pos/index.tsx`
- `workspaces/operations/purchasing/index.tsx`
- `workspaces/operations/sales/index.tsx`
- `workspaces/organization/edit.tsx`
- `workspaces/payroll/contract-revisions.tsx`
- `workspaces/payroll/corrections/index.tsx`
- `workspaces/payroll/index.tsx`
- `workspaces/payroll/reports/index.tsx`
- `workspaces/payroll/slips/show.tsx`
- `workspaces/payroll/time-entries/index.tsx`
- `workspaces/projects/index.tsx`
- `workspaces/projects/report.tsx`
- `workspaces/projects/show.tsx`
- `workspaces/settings/edit.tsx`
- `workspaces/sms/index.tsx`
- `workspaces/tax-invoices/fiscal-memories/index.tsx`
- `workspaces/tax-invoices/index.tsx`
- `workspaces/tax-invoices/submissions/show.tsx`
- `workspaces/webhooks/index.tsx`

## Required page audit record

For each page, the implementation audit must capture all of the following before marking it complete:

1. Route name and route/controller method.
2. Data displayed and its source domain service/query.
3. Every user action: create, edit, state transition, approve/reject, import/export, payment or delete.
4. Existing domain service method and whether it is safe to reuse without bypassing controller guards.
5. Exact permission(s), active tenant/workspace, branch membership and profile/entitlement requirements.
6. AI capability: read, approved write, human-only, or not integrated.
7. Input schema, preview snapshot, explicit approval, revision check, idempotency, audit and failure/replay behavior for writes.
8. Field-level privacy filtering and tests for unauthorized roles, foreign branches, stale revisions and replay.
9. UI behavior and route navigation tests; the AI work must not alter Flame's existing visual design, animation, color, microphone or launcher.

## Status rules

- `Verified`: page actions and read data are mapped to domain services, policy and automated tests.
- `Partial`: only some page data or actions are available; missing actions are explicitly recorded.
- `Human-only`: operation is intentionally not exposed to AI because of financial, legal, security, privacy or external side effects.
- `Not audited`: the page has not yet been individually reconciled against its controller and domain service.

The route/controller/operation inventory now maps all **131 of 131 page modules** across the 11 page families below. This is a complete page-level inventory pass, not a claim that every page is fully AI-enabled or that every domain operation has passed service-level verification. The 131 pages still carry Partial, Human-only or Not audited capability statuses where appropriate. Remaining work is to verify each proposed AI operation against its domain service, permission, scope, privacy, lifecycle and regression tests.


## Application map supplied to Flame — 2026-12-18

The assistant now receives an authorized destination map for the active private account or Workspace. It contains only route keys and user-facing labels selected by the navigation registry, plus non-sensitive Workspace context. It is not a substitute for reading page data or performing actions; those still require registered tools, permissions and the normal approval lifecycle. All 131 page modules are now route/controller/operation-mapped in this inventory, but many operations remain partial, human-only or awaiting service-level verification. The currently registered navigation map contains 89 authorized destinations (75 Workspace and 14 private-account targets); this count does not mean all 131 pages or their operations are integrated.


## Recently mapped destinations — 2026-12-18

New page-map entries cover Store orders, customers, suppliers, reports and purchase payments; Operations catalog, parties, cash register and POS; Payroll components, time entries, corrections and contract revisions; and Hospitality, Restaurant and Gaming reports. The latest map contains 75 Workspace destinations and 14 private-account destinations after profile/permission/branch filtering. This is navigation discovery only and does not change the page-operation audit status.


## Party directory operation mapping — 2026-12-18

The shared Operations parties page now has a model-facing read path backed by the existing party directory service. It supports bounded pages and safe search/status/type filters. Only party selector/revision plus business name, code, classification and status are exposed; personal contact fields remain excluded. Tenant/workspace/branch/profile/role checks stay in the domain service. Page navigation inventory still does not imply full party write or financial operation coverage.


## Store order item intelligence — 2026-12-18

Flame can now retrieve the safe line items for an exact, previously listed sales/purchase order. The bounded output exposes only product identity (name/SKU/unit) and quantity/returned quantity under the same tenant/workspace/branch scope. Prices, totals, party data, payments and financial accounts remain excluded. This is a read capability; posting, receipt, refund and settlement are not enabled by it.


## Loyalty page AI read boundary — 2026-12-18

`workspaces/loyalty/index.tsx` has an aggregate read for program, tier/reward, campaign and points analytics plus manager-only `loyalty.member.balance.read` for a single exact member number. That lookup returns only membership status, points balance, tier label and join date; it requires `operations.manage` and workspace-wide access and returns no party name/contact, internal IDs, ledger or redemption details. `workspaces/loyalty/member.tsx` remains navigation-only as a full-detail page. Existing selected configuration writes still require explicit approval; enrollment, member status, point manipulation, redemption and campaign execution remain outside the read tool.


## Authorized Loyalty page destination — 2026-12-18

The Loyalty dashboard route is included in the authorized page map for Operations-capable profiles and users with `operations.view`. The aggregate Loyalty tool still omits member detail and personal data; the member-detail page is not an AI data capability.


## Personal finance page read tranche — 2026-12-18

| Page | Read capability | Create / edit | Delete |
|---|---|---|---|
| Accounts | Owner-scoped account directory, bounded | Owner-only approval-gated account create, rename and active-status changes | Deletion not exposed; accounts with ledger history must not be hard-deleted |
| Categories | Owner-scoped category selector data through budget and transaction reads | Owner-only approval-gated custom income/expense category creation with server defaults and duplicate-name protection | Category deletion and system-category mutation remain unavailable |
| Transactions | Last 30 owner-scoped posted ledger entries | Existing transaction recording UI only; AI write lifecycle pending | Never; posted entries are immutable and use reversal semantics |
| Budgets | Owner-scoped budget/actual read plus active expense-category selectors and available currencies | Owner-only approval-gated create, limited name/target-amount update and activate/deactivate status changes; update requires read-back revision plus fresh preview and approval | Deletion not exposed |
| Goals | Owner-scoped goal/progress read plus unused active branchless account selectors | Owner-only approval-gated create, limited name/target-amount update and activate/deactivate status changes; update preserves linked account and target date and requires read-back revision plus fresh preview and approval | Deletion not exposed |
| Recurring | Existing recurring service, bounded rules/occurrences | Owner-only reminder create/update/pause/resume and due-occurrence review are approval-gated; these do not execute or cancel financial recurring rules | Financial rule cancellation remains user-operated and distinct from reminder management |
| Calendar | Current Solar Hijri month; bounded transaction, savings-goal deadline and budget-boundary events | Read-only; event creation follows the underlying domain record lifecycle | Not applicable; source financial records retain their own lifecycle |

These pages are **Partial**, not complete CRUD coverage. Calendar is read-covered for the current Solar Hijri month only. Personal Finance now exposes owner-only private tools for account create/rename/status; custom income/expense category creation; budget and goal create, limited name/target-amount update and status changes; and recurring reminder create/update/pause/resume plus due-occurrence review. Each write uses a bounded schema, server-resolved Personal Tenant/Workspace ownership, permission and entitlement rechecks, a non-mutating preview, exact snapshot and explicit owner approval; budget/goal metadata edits additionally require the read-back revision and recheck it under row lock. These actions change planning/reminder/account metadata only: they do not post ledger entries, create transactions, transfer/deposit funds or change balances. Transaction recording/posting/reversal, financial recurring-rule cancellation, hard deletion, CSV import/export, payments and settlement remain user-operated. The eight-page Personal Finance deep audit is complete at the service and lifecycle level for the exposed operations; the overall 131-page inventory is still route/controller/operation-family coverage, not proof of full CRUD everywhere. Workspace access rules are not weakened.


## Personal-finance route and operation audit — 2026-12-18

The following audit reconciles all eight Personal Finance page modules against the current routes/web.php and routes/personal-finance-recurring.php declarations and their controllers. This is a deeper domain-level audit for Personal Finance. The other 123 modules are mapped to route/controller/operation families in this inventory, but still need equivalent per-page service, policy, privacy and lifecycle reconciliation.

| Page module | Route/controller operations | Domain behavior and current Flame coverage |
|---|---|---|
| verticals/personal-finance/index.tsx | personal-finance.index → ShowPersonalFinanceDashboardController::__invoke | Dashboard reads posted-ledger aggregates, account balances, recent transactions and budgets. Flame provides bounded owner-only summary and per-account balances through the dedicated accounts read, plus transactions/budget reads; it does not expose a broad dashboard payload. |
| verticals/personal-finance/accounts/index.tsx | personal-finance.accounts.index/store/update/status → PersonalFinanceAccountController | Owner-only account directory and posted balance per account are available through `personal.finance.accounts.read`; balances remain separated by currency, while institution/reference fields are excluded. Account create/update/status mutations remain UI-only until the personal-scope preview/approval lifecycle exists. No account delete route exists; accounts with ledger history must not be hard-deleted. |
| verticals/personal-finance/transactions/index.tsx | personal-finance.transactions.index/store/reverse and personal-finance.categories.store → PersonalFinanceTransactionController | Bounded posted-entry read is available, including the linked account's display name (no internal account selector or bank/reference data). New transaction posting and reversal remain human-operated; active income/expense category read and approval-gated category creation are available. Posted ledger entries are immutable and corrections use domain reversal semantics. |
| verticals/personal-finance/budgets/index.tsx | personal-finance.budgets.index/store/status → PersonalFinanceBudgetController | Owner-scoped budget/actual read is available. `personal.finance.budget.create` is available only in the owner's private conversation after fresh preview/approval; budget status transitions remain UI-only. |
| verticals/personal-finance/goals/index.tsx | personal-finance.goals.index/store/status → PersonalFinanceSavingGoalController | Owner-scoped goal/progress read is available. `personal.finance.goal.create` is available only in the owner's private conversation after fresh preview/approval; goal status transitions remain UI-only. |
| verticals/personal-finance/recurring/index.tsx | personal-finance.recurring.index/store/update/preview/status/occurrences.store → PersonalFinanceRecurringController | Bounded reminder/rule/occurrence reads are available. Create/update/status and occurrence review remain UI-only. Recurring remains reminder-only; no automatic payment or ledger posting is exposed. |
| verticals/personal-finance/calendar/index.tsx | personal-finance.calendar.index → PersonalFinanceCalendarController::__invoke | Current Solar Hijri month read is available with bounded transaction, goal-deadline and budget-boundary events. Calendar has no direct write route. |
| verticals/personal-finance/reports/index.tsx | personal-finance.reports.index/export → PersonalFinanceReportController::__invoke/export | Bounded aggregate report and monthly-trend read is available through personal.finance.summary.read. CSV export remains a user-initiated download and is not executed by Flame. |

### Personal-finance write boundary

The UI routes above are evidence of domain operations, not permission to expose them directly. Until the owner-scoped lifecycle is implemented, Flame must not invoke account/budget/goal/recurring mutations, ledger posting/reversal, or export. Existing UI authorization, personal Tenant ownership, entitlement checks, idempotency and audit behavior remain authoritative. There is no AI hard-delete capability for these pages.


## Restaurant and Gaming route-operation audit — 2026-12-18

This tranche reconciles 17 vertical page modules with routes/restaurant.php and routes/gaming.php. Reads and writes below refer to current model-facing tools, not merely UI routes.

### Restaurant (8 pages)

| Page module | Route/controller evidence | Flame operation coverage and boundary |
|---|---|---|
| verticals/restaurant/index.tsx | RestaurantController::show and /data | Bounded module overview plus `restaurant.table.availability.read` for exact future windows up to 24 hours. The read returns capacity-compatible table labels after branch-scoped reservation-overlap and active-order checks; selectors are model-only. Guest identity/contact, reservation IDs, orders and payment data remain excluded. The read does not reserve a table. |
| verticals/restaurant/live/index.tsx | RestaurantController::show / index live payload | Overview only; no direct AI mutation. |
| verticals/restaurant/menu/index.tsx | RestaurantController::menuPage; menu state, entity update, category/item/modifier and ingredient-inventory settings | Menu configuration reads plus approval-gated menu-category name/sort-order update, menu-item update, modifier-group name update, modifier name/price-delta update (retaining its parent group), category/modifier-group/modifier create, reversible menu-state transitions and modifier-group attachment. `restaurant.inventory.settings.read` returns the default accessible Restaurant branch's raw-material warehouse label, setting revision and bounded active warehouse selectors using the same branch resolver as the write; `restaurant.inventory.warehouse.set` changes only that branch setting after explicit approval and revision validation. It does not move stock or alter valuation. No hard delete, detach or parent reassignment is exposed. |
| verticals/restaurant/floor/index.tsx | RestaurantController::floorPage; dining areas/tables create/update/status routes | Areas/tables are read; dining area/table create and approval-gated table update plus available/out_of_service transition are available. Update/status use expected revisions and reject occupied/reserved tables or open orders. Delete and seating/order workflows remain human-only. |
| verticals/restaurant/billing/index.tsx | RestaurantController::billingPage; bill batch, settlement and bill payment routes | Human-only. Billing, settlement and payment have financial side effects and are not exposed as generic AI writes. |
| verticals/restaurant/orders/index.tsx | RestaurantController::ordersPage; order create/status, kitchen queue/status, bills and settlement routes | Bounded order read and approval-gated non-terminal kitchen progression submitted → confirmed → preparing → ready are available. Order creation/status, completion/cancellation, bills, settlement and payment remain human-operated. |
| verticals/restaurant/reports/index.tsx | RestaurantController report/data route | `restaurant.reports.read` returns branch-scoped order/reservation/waitlist/table status counts and, only when `BuildVerticalOperationalReport` confirms `finance.view` or `finance.manage`, recorded settlement amount/count aggregates grouped by currency; `vertical.report.read` adds branch-scoped KPI cards, daily trend, top menu-item counts and order-channel breakdown for up to 93 days. Guest identity/contact, private notes, order contents, individual order/bill/settlement/payment rows, account details and internal IDs are excluded. |
| verticals/restaurant/reservations/index.tsx | reservationsData/store/confirm/status and waitlistData/store/status routes | Privacy-filtered reservation/waitlist reads, pending reservation creation, approval-gated confirmation with compatible table assignment, and arrival within the scheduled window; waitlist creation and ready/cancelled transition are available. Cancellation/no-show, destructive waitlist actions, billing and settlement remain human-controlled. Guest name/contact remain hidden from assistant output. |

### Gaming (9 pages)

| Page module | Route/controller evidence | Flame operation coverage and boundary |
|---|---|---|
| verticals/gaming/index.tsx | GamingCenterController::show and /data | Bounded module overview plus `gaming.station.availability.read` for future windows up to 24 hours. It returns device/capacity-compatible stations after active-session, assigned-waitlist and reservation-overlap checks; station selectors are model-only. Player identity/contact, reservation/session details and payment data are excluded. No station is held or reserved. |
| verticals/gaming/live/index.tsx | GamingCenterController live overview payload | Overview only; no direct AI mutation. |
| verticals/gaming/reports/index.tsx | GamingCenterController::reportsData | `gaming.reports.read` provides completed-session/duration/match aggregates; `vertical.report.read` additionally returns branch-scoped KPI cards, daily trend and top-station usage counts for up to 93 days. Financial totals remain finance.view-gated; player identities and individual session/result rows are excluded. It requires reports.view; financial totals require finance.view; player identities and individual result rows remain excluded. |
| verticals/gaming/reservations/index.tsx | reservationsData/store/confirm/status routes | Privacy-filtered reads plus approval-gated pending reservation creation, confirmation with compatible available station assignment, and arrival during the scheduled window. Cancellation/no-show and session start remain human-controlled. |
| verticals/gaming/waitlist/index.tsx | waitlistData/store/status routes | Privacy-filtered read, approval-gated waitlist creation and waiting → ready → assigned transition are available. Assignment requires a compatible station in the same branch; cancellation remains human-controlled. |
| verticals/gaming/sessions/index.tsx | sessionsPage; start/end/settlement/payment/result-correction routes | Bounded session status read is available. Start/end, settlement, bill payment, service additions and result corrections remain human-operated. |
| verticals/gaming/stations/index.tsx | stationsPage; station create/update/status and session-start routes | Station directory plus `gaming.station.availability.read` for exact branch/device/time/party-capacity lookup and approval-gated station create/update and available/needs_review/out_of_service maintenance transitions are available. Availability is a snapshot only and never reserves the station. Update/status require expected revision and reject active sessions/reservations/assigned waitlist. Session start remains human-only. |
| verticals/gaming/tariffs/index.tsx | tariffsPage; tariff/time-package create/update/status routes | Catalog read plus approval-gated tariff create, branch-tariff update and reversible active/inactive status, and time-package creation. Time-package update/status remain UI-only; global tariffs are not mutable through Flame. |
| verticals/gaming/services/index.tsx | Gaming catalog service create and session-service attach routes | Bounded catalog read and approval-gated catalog-service creation are available. Attaching services to active sessions remains human-operated. |

### Explicitly excluded vertical operations

Restaurant billing and all settlement/payment routes; Gaming session settlement/payment/result correction; and external or financial side effects remain human-only. Existing approval-gated vertical writes are limited to the exact operation keys documented in ACTION_CATALOG.md; page visibility never grants additional write authority.


## Hospitality route-operation audit — 2026-12-18

This audit reconciles the 11 Hospitality page modules against routes/hospitality.php and HospitalityController. Reads use HospitalityService branch-scoped data; approved AI transitions are limited to the exact housekeeping task operation already catalogued.

| Page module | Route/controller evidence | Flame operation coverage and boundary |
|---|---|---|
| verticals/hospitality/index.tsx | HospitalityController::show and /data | Bounded module overview plus `hospitality.availability.read` for authorized branch/date/guest-count capacity checks (maximum 31 nights) and `hospitality.calendar.availability.read` for blocked nights across a maximum 70-day calendar window. Availability returns aggregated room-type counts; nightly amounts require `finance.view`. Calendar results are read-only snapshots. Guest identity/contact, room numbers, booking identifiers and folio amounts are excluded. The result is not a reservation guarantee. |
| verticals/hospitality/live/index.tsx | HospitalityController live data | Overview-only read; no direct AI mutation. |
| verticals/hospitality/reports/index.tsx | HospitalityController section/report data | `hospitality.reports.read` returns aggregate room/reservation/check-in/check-out/housekeeping counts and, only with finance.view/finance.manage, per-currency gross deposits/payments, immutable deposit refunds and net cash movement from `BuildVerticalOperationalReport`. The net amount is cash movement, not recognized revenue/profit. `vertical.report.read` continues to provide KPI cards, daily arrival trend and room-type reservation breakdown for up to 93 days. Guest identity/contact, room numbers, folio/payment rows, account data, private notes and internal IDs remain excluded. |
| verticals/hospitality/rooms/index.tsx | dynamic section route; room create route | Bounded room reads expose `room_id` and `room_type_id` selectors; approval-gated room creation can use the selected active room type. Existing room update/delete remain UI-only. |
| verticals/hospitality/room-types/index.tsx | dynamic section route; room-type create route | Bounded room-type reads expose `room_type_id` selectors; approval-gated room-type creation is available. |
| verticals/hospitality/rates/index.tsx | dynamic section route; rate create route | Bounded rate-period reads expose `rate_id` and `room_type_id`; approval-gated rate creation is available, and the domain service enforces active room type, currency, date range and occupancy limits. Nightly amounts remain excluded from read output. |
| verticals/hospitality/reservations/index.tsx | reservationsPage; reservation create/date-update/cancel/deposit-refund routes | Privacy-filtered reservation read is available. Create/date update/cancel and deposit refund remain human-operated; cancellation and refunds have critical side effects. |
| verticals/hospitality/reservations/create.tsx | reservationWizardPage and reservation store route | Navigation only; reservation creation is not exposed to Flame. |
| verticals/hospitality/folio/index.tsx | folioPage; folio item and settlement routes | `hospitality.folios.summary.read` returns complete branch-scoped folio counts by status. With `finance.view`, it additionally returns per-currency billed, paid, deposit-applied and outstanding totals; deposit-applied is already included in paid. Guest, room, folio, item, payment, account and ledger rows/IDs are excluded. Folio item changes, deposits/refunds and settlement remain human-controlled. |
| verticals/hospitality/housekeeping/index.tsx | housekeepingPage; task create/assign/status routes | Bounded room and task reads expose only the `room_id` and task selector/revision needed by supported follow-up actions. Approval-gated task creation, exact unique active branch-staff assignment and revision-checked status transitions are available. Employee IDs and contact details remain excluded. |
| verticals/hospitality/check-in/index.tsx | reservation check-in and stay check-out routes | Navigation only; check-in/out remain human-operated pending dedicated operational and financial safeguards. |

### Explicitly excluded Hospitality operations

Reservation cancellation, deposit refund, check-in/out, folio item creation and folio settlement remain human-only. The folio read returns aggregated per-currency totals only to finance viewers; guest identity/contact fields, individual folio values, room/reservation/folio/payment rows and account/ledger identifiers are not included in assistant read DTOs. The page audit does not grant capabilities beyond the registered, permission-filtered tool catalog.


## Core, authentication, settings, invitations, plans and Growth audit — 2026-12-18

This tranche maps 25 additional page modules to their route families and current AI boundary. Authentication and account security are explicitly human-only. Growth administration includes customer/lead data, campaign spend and public publishing, so no generic AI executor is permitted.

| Page module(s) | Route/controller family | Flame coverage and operation boundary |
|---|---|---|
| ai/index.tsx | routes/ai.php and AI UI routes | Existing AI conversation/runtime APIs are product functionality, not tools for arbitrary self-modification. Knowledge, memory, voice and runtime administration need separate narrow contracts. |
| dashboard.tsx | dashboard route | Navigation destination only; dashboard aggregation is not a blanket permission to read every module. |
| welcome.tsx | onboarding/home route | Navigation only; onboarding mutations remain on their dedicated UI flows. |
| auth/confirm-password.tsx, auth/forgot-password.tsx, auth/login.tsx, auth/register.tsx, auth/reset-password.tsx, auth/two-factor-challenge.tsx, auth/verify-email.tsx | Laravel authentication/Fortify routes and middleware | Human-only. Passwords, recovery tokens, MFA challenges, registration credentials and verification links must never be supplied to or operated by Flame. |
| settings/profile.tsx | settings/profile routes → ProfileController | Navigation only. Profile update and account deletion remain user-operated. |
| settings/security.tsx | settings/security and password/session routes → SecurityController | Navigation only. Password changes, session revocation and passkey/security actions are human-only. |
| settings/appearance.tsx | appearance route | Navigation only; visual preference changes remain user-operated. |
| invitations/show.tsx | invitations.show/accept/decline → WorkspaceInvitationController | Invitation details and accept/decline are user-controlled; accepting changes workspace membership and must not be initiated autonomously. |
| plans/index.tsx | ShowPlansController and current-subscription controller | Tenant owners can use `subscription.current.summary.read` for the active plan/status/period/cancellation flag, personal-finance entitlement and business-Workspace quota, and `subscription.plans.catalog.read` for bounded published/current plan comparisons with price/currency. Reads expose no internal IDs, payment history, invoice/provider identifiers or checkout details. Plan changes, downgrade, cancellation/resume, checkout, refunds and direct debit remain human-confirmed. |
| admin/growth/dashboard.tsx | admin.growth.dashboard → GrowthDashboardController and GrowthDashboardMetrics | Read-only `growth.dashboard.summary.read` is available only in private assistant conversations for user IDs in `growth.platform_admin_ids`. It returns aggregate counts, trends, campaign/industry/channel summaries and net attributed revenue/CAC by currency in minor units over a maximum 93-day range. Lead identities, contact details, private notes, visitor keys and conversion records are excluded. It is not available in Workspace conversations; lead, campaign, spend, content and media mutations remain separate and unexposed. |
| admin/growth/agent/index.tsx | admin.growth.agent.index/ask → GrowthMarketingAgentController | Existing marketing agent is a distinct product surface; Flame must not invoke its endpoint as a generic tool. |
| admin/growth/campaigns/index.tsx | GrowthCampaignController | Campaign creation/status, spend recording, receipt upload and spend reversal have financial/public effects; human-only. |
| admin/growth/content/index.tsx | GrowthContentController | Content update, version restore, submit/review and publishing are public-facing; human-only with explicit review workflow. |
| admin/growth/demos/index.tsx | GrowthDemoController | Demo execution can create external or stateful effects; human-only. |
| admin/growth/experiments/index.tsx | GrowthExperimentController | Experiment creation/status changes and assignment affect live traffic; human-only. |
| admin/growth/industries/index.tsx | GrowthIndustryController | Admin catalog mutation remains human-only. |
| admin/growth/leads/index.tsx | GrowthLeadController and conversion controllers | Lead records contain personal/contact data; no AI individual-lead directory or mutation is exposed. Assignment, notes, follow-up, stage, bulk update and conversion/reversal remain human-operated. |
| admin/growth/media/index.tsx | GrowthMediaController | Media upload/update/delete/download and public preview have storage/publication implications; human-only. |
| admin/growth/plans/index.tsx | GrowthPlanCatalogController | Plan quota changes affect commercial entitlements; human-only. |

### Core/admin boundary

These routes are recorded for completeness, not as permission to expose them. No password, credential, session, MFA, invitation, subscription, lead-contact, campaign-spend, content-publishing, media-destruction or experiment-assignment tool is added by this audit. A future narrow read must be backed by an explicit permission and field allowlist.


## Store and Commerce route-operation audit — 2026-12-18

This audit maps the 19 Store page modules to routes/store-catalog.php, routes/operations.php and routes/business-finance.php. SharedOperationsController owns the shared Store/Operations routes; StoreCatalogExtensionController and StoreCatalogExtensionService own product/variant/price-list extensions.

| Page module | Route/controller family | Flame coverage and operation boundary |
|---|---|---|
| verticals/store/index.tsx | SharedOperationsController::storePage | Store landing/navigation and bounded shared operational context; no unrestricted dashboard payload. |
| verticals/store/live/index.tsx | SharedOperationsController::storePage | Live landing is navigation/overview only. |
| verticals/store/customers/index.tsx, verticals/store/live/customers/index.tsx | operations parties routes → SharedOperationsController | Privacy-safe party directory exposes name/code/type/status only when permitted. Contact details, addresses and individual customer records are not exposed. Party create/update/status remain behind approved shared-operation actions only where their exact catalog contracts allow; no contact-field editing is enabled. |
| verticals/store/suppliers/index.tsx, verticals/store/live/suppliers/index.tsx | operations parties routes → SharedOperationsController | Same privacy-safe party directory boundary; supplier contacts and bank/payment data are excluded. |
| verticals/store/inventory/index.tsx, verticals/store/live/inventory/index.tsx | operations inventory and catalog routes → SharedOperationsController | Bounded inventory/catalog/reference reads are available. Inventory adjustment, same-branch transfer, stocktake and inventory-only purchase return use explicit preview/approval. Cross-branch transfer and valuation/cost changes are not enabled. |
| verticals/store/products/index.tsx, verticals/store/live/products/index.tsx | store-catalog index/data/product detail → StoreCatalogExtensionController | Product catalog and safe reference data reads are available; selected product create/update/status actions use the shared approved lifecycle. `store.price_lists.read` returns branch-scoped price-list metadata and product SKU/name; unit prices are included only with `finance.view` / `finance.manage`. Creating/updating price lists and stock reservations remain UI-only. |
| verticals/store/variants/index.tsx | product variants routes → StoreCatalogExtensionController | Bounded variant/reference reads plus approval-gated create/update/status are available only in matching Store workspace profiles. Updates/status changes require expected revision; all writes use preview, explicit approval and idempotency. The separate `store.price_lists.read` action is read-only and finance-gates unit prices. Price-list mutations, stock balances/movements and hard-delete remain excluded. |
| verticals/store/sales/index.tsx, verticals/store/live/sales/index.tsx | operations sales routes → SharedOperationsController | Sales order status and bounded line detail reads are available. Draft sale preparation is approval-gated where catalogued; posting, POS posting, sale returns and financial settlement remain human-only. |
| verticals/store/purchases/index.tsx, verticals/store/live/purchases/index.tsx | operations purchasing routes → SharedOperationsController | Purchase status and bounded line detail reads are available. Draft purchase preparation and inventory-only purchase return are approval-gated. Receipt is withheld because the domain method also creates a payable and queues notifications; payment is human-only. |
| verticals/store/live/orders/index.tsx | operations sales/purchasing routes → SharedOperationsController | Bounded sales/purchase status and line reads only; order posting, external notifications and settlement are not exposed. |
| verticals/store/reports/index.tsx | VerticalOperationalReportController::store → BuildVerticalOperationalReport | `store.reports.read` and `vertical.report.read` expose bounded KPI cards, up to 31 daily posted-sales points and up to eight top-product aggregates over a maximum 93-day range. `vertical.report.read` also returns explicit breakdown/details arrays and a financial interpretation note. Financial totals require finance.view/finance.manage and remain gross posted sales excluding returns. It requires a Store-supported Workspace profile plus reports.view, operations.view or an authorized branch/organization manager scope. Financial totals appear only when the domain service confirms finance.view/finance.manage; they are gross posted sales and exclude returns. Customer PII, order-level rows, payment records and internal IDs are excluded. Creating/posting orders, receiving purchases and inventory mutation remain unavailable. |
| verticals/store/returns/index.tsx | purchase return and sales return routes → SharedOperationsController | Purchase return is limited to already-received quantities and excludes refund/ledger fields. Sales return remains human-only because it can reverse loyalty/inventory journals and optionally refund money. |
| verticals/store/live/purchase-payments/index.tsx | purchase-payments routes → BusinessFinancialIntegrationController | Human-only. Payment recording creates financial side effects and requires finance-specific human confirmation. |

### Store operation boundaries

The Store tools intentionally separate inventory-only actions from financial posting. Customer/supplier contact data, payment records, price-list mutations, stock-reservation lifecycle, purchase receipts with payable/notification side effects, sales posting/returns, POS posting and cash movements remain restricted unless a dedicated capability with explicit finance and side-effect policy exists. Read-only price-list metadata and SKU/name are exposed through `store.price_lists.read`; unit prices require `finance.view` or `finance.manage` and branch visibility is rechecked by the Store domain service.


## Workspace and business-operations route audit — 2026-12-18

This audit reconciles the 51 Workspace page modules against routes/web.php and the dedicated route files for finance, payroll, projects, manufacturing, data exchange, SMS, API tokens, webhooks and Loyalty. It records both available model-facing tools and operations deliberately withheld.

| Page module(s) | Route/controller family | Flame coverage and operation boundary |
|---|---|---|
| workspaces/api-tokens/index.tsx | ApiTokenController index/store/destroy | Read-only aggregate `integrations.api_tokens.status.summary.read` is available to active Workspace owners/admins with `operations.view`; it reports total, active, revoked, expired, expiring-soon, recently-used and recently-created counts only. Token names, prefixes, scopes, one-time secrets, hashes, identifiers and creator details are excluded. Token creation, secret display, rotation and revocation remain human-only. |
| workspaces/bank-reconciliation/index.tsx | advanced finance / bank reconciliation controller routes | Aggregate `finance.bank.reconciliation.summary.read` exposes unmatched/matched/ignored counts and absolute amount totals by currency for up to 93 days under `finance.view` and server-enforced bank-account/branch scope. Individual statement rows and references are excluded. | CSV import, bank-to-ledger/cheque match, allocation, ignore/restore, posting and reconciliation mutations remain human-operated. |
| workspaces/branches/index.tsx | ShowWorkspaceBranchesController, StoreBranchController, UpdateBranchController, DeleteBranchController | Branch directory read, approved branch create and restricted name/city/province update are available. Branch delete remains UI-only and requires separate dependency/transfer review. |
| workspaces/branches/members/index.tsx | BranchMembersController | Branch staff directory read is available with identity/contact minimization. Membership add/update/default/remove/transfer remain human-operated. |
| workspaces/branches/reports/index.tsx | OrganizationBranchReportController and BuildOrganizationBranchReport | Read-only `workspace.branch.reports.read` returns up to 50 authorized branch aggregates over a maximum 93-day range. Workspace report viewers, organization managers and branch managers use the same domain scope; branch managers see assigned branches only. Operational counts are available, financial totals require `finance.view`, and contact/address data, staff/customer identities, transaction rows and internal IDs are excluded. Branch setup, updates and transfers remain human-operated. |
| workspaces/branches/transfers/index.tsx | BranchOperationTransferController | Bounded transfer status read is available for owners/admins/managers with operations.view; it omits references, reasons, notes, internal IDs and item-level details. Request/approve/reject/ship/receive/complete/cancel remain human-only and require the dedicated dual-control workflow. |
| workspaces/budgets/index.tsx | WorkspaceBudgetController index/store/status | Expense-category selector read, bounded budget read, approval-gated create and activate/deactivate status actions are available under finance.view/finance.manage. Domain overlap and branch checks are repeated on execution; hard-delete and arbitrary amount edits are not exposed. |
| workspaces/cheques/index.tsx, workspaces/cheques/aging.tsx | WorkspaceChequeController index/aging/export/store/transition/settle/allocations/reversal/holder | Bounded cheque counts/status/due-date buckets plus a full cursor-based cheque ageing summary via `finance.cheques.aging.summary.read`; bucket amounts and weighted maturity totals/dates require a separate finance.view and branch-scope check. The separate `finance.cheques.summary.read` remains a 25-row sample with optional per-currency sample amounts. Individual cheque numbers, parties, bank/account details, holder details and row amounts remain excluded; issuance, transition, settlement, allocation, holder transfer and reversal remain human-only. |
| workspaces/cheques/print.tsx | WorkspaceChequeController print/print-layout | Human-only; print output and layout changes are user-operated. |
| workspaces/cheques/reminders.tsx | WorkspaceChequeController reminders and reminder lifecycle | Privacy-minimized `finance.cheques.reminders.summary.read` returns branch-scoped reminder counts by status/due window and the current actor's sampled unread inbox count; note/title/body and all row identifiers are excluded. Reminder create/complete/cancel/mark-read and exports remain UI-only. |
| workspaces/create.tsx | business workspace creation and onboarding routes | Human-operated; creates a new business/tenant context and may trigger subscription/entitlement changes. |
| workspaces/data-exchange/index.tsx, workspaces/data-exchange/import.tsx | DataExchangeController index/import/show/mapping/confirm/errors/export/download | A bounded data.exchange.status.read returns up to 10 recent import/export job summaries (resource, format, status, row counters and timestamps) for Workspace-wide owner/admin/manager users with operations.view. File names, paths, mappings, source rows, errors, IDs and download URLs are excluded. | Upload, mapping, validation, confirmation, export creation/download and deletion remain in the user-controlled Data Exchange workflow; no bulk data executor is exposed. |
| workspaces/financial-accounts/index.tsx | WorkspaceFinancialAccountController index/store/update/status | Bounded branch-scoped account directory and per-account posted balance read are available via finance.accounts.read; balances are aggregated only for visible accounts and remain currency-separated. Bank institution/reference fields are excluded. Account create/update/status remain approval-gated through the existing financial domain services and stable revision checks. Hard-delete is not exposed. |
| workspaces/financial-analytics/index.tsx, workspaces/financial-balances/index.tsx | Advanced financial analytics/report controllers | Bounded financial analytics read is available to authorized roles and keeps currencies separate. Detailed account/ledger records and mutations remain restricted. |
| workspaces/financial-module-unavailable.tsx | Entitlement/module fallback | Informational fallback only; no business operation. |
| workspaces/financial-payables/index.tsx, workspaces/financial-receivables/index.tsx | AdvancedFinancialController payables/receivables | Bounded finance.payables.read / finance.receivables.read returns at most 30 documents with number, issue/due dates, currency, total, settled, remaining and status; requires finance.view and branch scope. Payroll-linked payables and all counterparty identities/contact/payment detail are excluded. | Payment, collection, posting, settlement, editing and reversal remain human-only. No payroll compensation records, payment notes, account IDs or journal IDs are exposed. |
| workspaces/financial-reports/index.tsx | WorkspaceFinancialReportController report/export | Bounded report summary/analytics read is available. Detailed export remains user-initiated. |
| workspaces/ledger/index.tsx | WorkspaceLedgerController index/store/reverse/category/cost-center routes | Bounded posted-ledger read plus finance.cost_centers.read (50-row capped, branch-aware), finance.cost_center.create, finance.cost_center.status.set and finance.cost_center.update. All cost-center writes require finance.manage and separate preview approval; status and rename use the exact revision from the latest directory read, with a second revision/branch authorization check under transaction locks. | Posting and reversal; category edits/deactivation; cost-center deletion, code changes and branch reassignment; journal and chart-of-account mapping changes remain human-controlled. Posted ledger entries are immutable and corrected through reversal. |
| workspaces/loyalty/index.tsx | LoyaltyController program/tier/reward/campaign routes | Aggregate program/tier/reward/campaign/analytics read plus a manager-only exact member-number balance lookup with status, points balance, tier and join date only. Tier/reward creation, reward active status and campaign draft creation use approved tools. Enrollment, member status, full member detail, point awards/redemption and campaign activation/cancel remain human-only. |
| workspaces/loyalty/member.tsx | LoyaltyController member detail | Navigation only for the full-detail page. A separate manager-only action can read a single exact member number's status, points balance, tier and join date; party identity/contact, internal IDs and per-member ledger/redemption details remain excluded. |
| workspaces/manufacturing/index.tsx | ManufacturingController overview and configuration/order routes | Read-only `manufacturing.dashboard.summary.read` returns aggregate schedule status, up to 20 authorized work-center backlog/capacity summaries and a 14-day capacity forecast; conversion costs require `finance.view`. Bounded production-order/reference reads; approval-gated work-center/station creation, BOM and order drafts, zero-rate standard-time operation steps on draft BOMs, capacity scheduling, material reservation and start/pause/resume. | Cancellation, BOM approval, WIP reversal, direct costs, time logs and costing/ledger settings remain human-controlled. Inventory and WIP postings have separate finance gates. |
| workspaces/manufacturing/order.tsx | ManufacturingController showOrder and order lifecycle routes | Bounded order detail with model-only material/operation selectors; payroll.view + exact branch authorization additionally exposes eligible operator names and operation time logs; finance.view additionally exposes direct costs, conversion-cost figures and WIP unit-cost/value details; separately approved scheduling, reservation, start/pause/resume, material consumption, output, operation transitions and finance-gated completion. | Employee contact/private notes, account and ledger identifiers stay excluded; cancellation, direct-cost posting, time-log creation and financial reversals remain human-controlled. |
| workspaces/members/index.tsx | WorkspaceMembersController | Privacy-safe active member directory read is available with name/role/status only. `workspace.invitations.summary.read` adds aggregate counts for pending/accepted/revoked/declined/expired invitations for users with `members.view`; invitation emails, tokens, IDs and delivery details are excluded. `workspace.ownership.transfers.summary.read` is owner-only and returns pending/accepted/declined/cancelled/expired transfer counts only; sender/recipient details and transfer IDs are excluded. Invitation and ownership-transfer creation/acceptance/decline/cancellation, membership/role changes and removal remain human-only. |
| workspaces/operations/index.tsx | SharedOperationsController dashboard/section routes | `store.dashboard.summary.read` (`store.view`) and `operations.dashboard.summary.read` (`operations.view`) mirror the UI's operational dashboard KPIs, recent sales/purchase status and stock movement summaries using the same pageData service. Warehouse/stock/order/movement counts are branch-scoped; catalog counts are Workspace-wide; order totals, party names and internal IDs are omitted. |
| workspaces/operations/catalog/index.tsx | SharedOperationsController unit/product/category routes | Bounded product catalog read; approved product/category/unit create/update/status tools are available with domain history checks. |
| workspaces/operations/parties/index.tsx | SharedOperationsController party routes | Privacy-safe party directory read; approved create/update/status operations only with strict schemas. Phone/email/address are excluded from read output. |
| workspaces/operations/inventory/index.tsx | SharedOperationsController inventory/warehouse/adjust/transfer/stocktake routes | Bounded inventory read and approved quantity-only adjustment, same-branch transfer and stocktake are available. Warehouse config writes use approved tools. Cross-branch movement and cost/valuation changes remain withheld. |
| workspaces/operations/cash-register/index.tsx | SharedOperationsController cash-shift routes | Shift status/timing read only. Open/close shift and cash movements are human-only because they move money. |
| workspaces/operations/pos/index.tsx | SharedOperationsController POS sales/posting routes | Human-only for POS posting, tender/payment, settlement and returns. Draft sale preparation is separate and approval-gated only where catalogued. |
| workspaces/operations/purchasing/index.tsx | SharedOperationsController purchase draft/receipt/return routes | Purchase status/line reads, approved purchase drafts and inventory-only received-quantity returns are available. Receipt is withheld because it creates a payable and queues notifications; payment is human-only. |
| workspaces/operations/sales/index.tsx | SharedOperationsController sales/posting/return routes | Sale status/line reads and approved draft creation are available. Posting, POS posting, financial returns and settlement remain human-only. |
| workspaces/organization/edit.tsx | ShowWorkspaceOrganizationController and UpdateOrganizationController | Read-only `workspace.organization.summary.read` exposes only organization display name, business type, country code, timezone, base currency and status to `workspace.manage` users via `ReadWorkspaceOrganizationSummary`. Legal name, registration/tax identifiers, contacts, website, exact address, postal code and internal IDs are excluded. `workspace.organization.name.update` permits only the Organization display name to change after explicit preview/approval, reusing `UpdateOrganization` with row locking, authorization/entitlement rechecks and audit; stale previews require fresh approval. Legal/tax/identity/contact/address, currency, business type and status edits remain human-operated. |\n| workspaces/settings/edit.tsx | WorkspaceSettingsController edit/update/archive/restore | `workspace.settings.summary.read` returns active Workspace display name, slug, type and owner-only archive capability to users passing `workspace.manage` and exact Tenant/Workspace checks. `workspace.settings.name.update` is a medium-risk, explicitly approved rename through `UpdateBusinessWorkspace`, with row locking, entitlement recheck, slug regeneration, duplicate rejection, audit and stale-preview reset. Archive and restore remain human-operated. |
| workspaces/payroll/index.tsx, workspaces/payroll/reports/index.tsx | WorkspacePayrollController and WorkspacePayrollReportController | `workspace.payroll.periods.read` returns up to 100 workspace-level periods with dates/frequency/status/lock time and a branch-scoped run count; bounded payroll-run status and time-entry aggregates; `workspace.payroll.runs.read` adds per-run gross/deduction/tax/insurance/net totals only with `payroll.compensation.view`; `workspace.payroll.finalized.report.read` adds Decimal-safe, posted-correction-aware aggregates for issued slips in locked runs/periods, grouped by workspace/branch/cost center over at most 93 calendar days; employee directory/contracts with `payroll.view`; contract compensation and bounded payslip amounts/lines with posted correction impacts only with `payroll.compensation.view`; employee contact details only with `payroll.manage`; all employee/run/report reads are branch-scoped and currency-preserving. | Payroll calculations, approvals, posting, disbursement, correction writes and contract lifecycle remain human/reviewer-controlled; private calculations/snapshots and full national identity numbers are never returned. |
| workspaces/payroll/contract-revisions.tsx | WorkspacePayrollController contract revision routes | Human-only; employee contracts and compensation data are sensitive. |
| workspaces/payroll/corrections/index.tsx | WorkspacePayrollCorrectionController correction lifecycle | Human-only; corrections, approvals, cancellation and ledger posting affect employee compensation and accounting. |
| workspaces/payroll/slips/show.tsx | WorkspacePayrollController showSlip/calculation snapshot | `workspace.payroll.employee.slips.read` returns at most 20 compensation-authorized slips with period/run state, currency-separated totals, bounded earning/deduction lines, posted correction impacts and aggregate attendance minutes. Requires `payroll.compensation.view` and the employee's exact branch scope. | Calculation snapshots/hashes, correction reasons, journal/ledger identifiers, personal contact/identity data and all write/approval/payment controls remain excluded. |
| workspaces/payroll/time-entries/index.tsx | WorkspacePayrollTimeEntryController index/store/approve/reject | Aggregate counts/minutes plus up to 100 branch-scoped individual time-entry summaries via `workspace.payroll.time.entries.read` (employee code/name, branch, type/date/minutes/status); IDs and private entry/reviewer notes are omitted. Submission uses the separate approval-gated `payroll.time_entry.create`; approval/rejection remain human/reviewer-controlled. |
| workspaces/projects/index.tsx | ProjectAccountingController index/create | `projects.dashboard.summary.read` returns branch-scoped portfolio status, overdue/ending-soon, contract and progress-report counts with recent project metadata; optional budget and posted income/expense/profit totals are grouped by currency only with separately authorized `finance.view` and remain branch-scoped; project-only readers receive an empty financial summary. `projects.list.read` remains a bounded first-page directory. Party identities, payment-account details and internal IDs are never included. |
| workspaces/projects/report.tsx | ProjectAccountingController periodReport | Bounded project period report read requires projects.view and finance.view; currencies remain separate. |
| workspaces/projects/show.tsx | ProjectAccountingController dashboard and project lifecycle | Bounded project metadata/progress/schedule/WBS read and approved project/daily-log/stage/contract draft creation are available. Contract approval, guarantees, valuation/settlement, ledger allocation, progress approval and document download remain human-only. |
| workspaces/sms/index.tsx | SmsController settings/template/consent/send/bulk routes | Bounded read via `integrations.sms.delivery.summary.read`: aggregate counts for queued/sending/retrying/sent/delivered/failed/other across the last 30 days. Requires `operations.view` and Workspace-wide owner/admin/manager. No recipients, phone numbers, message bodies, consent records or delivery errors are returned. | Provider configuration, consent changes, template edits and message sending remain human-operated external communication controls. |
| workspaces/tax-invoices/index.tsx, workspaces/tax-invoices/submissions/show.tsx, workspaces/tax-invoices/fiscal-memories/index.tsx | WorkspaceTaxInvoiceController, WorkspaceTaxFiscalMemoryController and WorkspaceTaxRegistrationController | Human-only. Fiscal credentials, taxpayer registration, legal submission, schema approval, reconciliation and cancellation must not be automated by Flame. |
| workspaces/webhooks/index.tsx | WebhookController endpoint/delivery routes | Bounded read via `integrations.webhook.delivery.summary.read`: aggregate delivery counts for the last 30 days by queued/sending/retrying/delivered/failed/other. Requires `operations.view` and Workspace-wide owner/admin/manager; no endpoint or per-delivery details are returned. | Endpoint creation, activation, secret rotation, deletion and delivery retries remain human-operated external integration controls. |

### Workspace operation boundary

The existing read/write catalog is intentionally narrower than the 51-page route inventory. The following remain human-operated: financial posting/settlement and cheque issuance; tax/fiscal submission and credentials; employee-specific payroll data and approvals; bulk imports/exports; API/webhook secrets; SMS sends; member administration and broad legal/tax/identity organization changes; cross-branch transfers; POS/cash movements; and public/external side effects. No generic controller or route dispatcher is introduced.


## Inventory reconciliation completion — 2026-12-18

- Route/controller and operation-family mapping now covers all 131 page modules: Core (3), Authentication (7), User settings (3), Invitations (1), Plans (1), Admin/Growth (10), Hospitality (11), Restaurant (8), Gaming (9), Personal Finance (8), Store (19) and Workspace (51).
- This closes the page enumeration and route-family mapping pass only. It does not mark every operation Verified. Missing reads, approved writes, test evidence, field-level privacy, tenant/branch scope and replay/approval checks remain tracked as Partial, Human-only or Not audited.
- The 131-page audit was completed in commits `6b17b3a`, `0be9680`, `6dcb9bd`, `f5efcd2`, `ddb3551` and `cfa4306`; later edits added the final Store/Workspace detail and personal calendar currency field.


## Workspace Financial Accounts read coverage — 2026-12-18

The Workspace Financial Accounts page has `finance.accounts.read`. It returns at most 100 directory rows, explicitly checks finance.view and active Tenant/Workspace membership, and filters branch members to active branch assignments (workspace-wide accounts are not visible to branch-only roles). The read now includes posted balance and `has_transactions` for each returned account. Ledger aggregation is restricted to that visible account list and preserves account currencies. Institution names, account numbers and reference hints remain excluded. Regression coverage now includes branch isolation and a per-account USD balance calculation; exact-head CI is required before accepting this tranche.


## Payroll component directory read coverage — 2026-12-18

The shared Payroll components module is now covered by `workspace.payroll.components.read`, which returns a maximum of 100 active components with code, name, earning/deduction type and branch label. The query reuses PayrollAuthorization branch scope; default amount, taxable/insurable flags, formulas and employee details are excluded. Regression assertions in `PayrollActionToolProviderTest` passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`.


## Shared Payroll component module — 2026-12-18

The shared workspaces/payroll/components.tsx module is the one TSX file excluded from the 131 route-page count. It now has a bounded `workspace.payroll.components.read` capability returning active component code, name, earning/deduction type and branch label only. Default amounts, tax/insurance flags, formulas and employee details are excluded. `PayrollActionToolProviderTest` passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`.


## Workspace Members page read coverage — 2026-12-18

The active Workspace member directory is now available through `workspace.members.directory.read` with members.view. It returns up to 100 members and exposes name, role and active status only; email, phone, invitation tokens and permission internals are excluded. Member management remains human-controlled. `WorkspaceMemberDirectoryReadToolTest` passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`.


## Branch Transfers page read coverage — 2026-12-18

The branch transfer page now has `workspace.branch.transfers.read`, a read-only status summary backed by BranchOperationTransferService. It requires operations.view and owner/admin/manager role, and returns a maximum of 15 records with branch labels, status, timestamps and item count. It omits transfer references, reasons, notes, internal IDs and item-level details. State transitions and stock movement remain human-only. BranchTransferReadToolTest is added but not executed.


## Financial Accounts page write coverage — 2026-12-18

The page now supports `finance.account.create`, `finance.account.update` and `finance.account.status.set` under finance.manage. Each action requires explicit preview approval and action idempotency/audit. Updates use a stable SHA-256 account-state revision fingerprint and reject stale previews; hidden institution/reference metadata is preserved without being exposed. The domain service still prevents changing type/currency/branch after ledger activity. There is no delete action. Regression coverage is in FinancialAccountActionLifecycleTest and awaits final execution.


## Workspace Budgets page write coverage — 2026-12-18

The page now supports `finance.categories.read`, `finance.budget.create` and `finance.budget.status.set`. Creation uses exact decimal strings and domain validation for category, currency, dates, branch and overlapping active periods. Status transitions use SetFinancialBudgetStatus and recheck overlap when activating. All mutations require finance.manage and explicit preview approval. No hard-delete or arbitrary budget amount update is exposed. `FinancialBudgetActionLifecycleTest` is added; execution awaits final verification.


## Financial category operation coverage — 2026-12-18

The Transactions page now has finance.categories.read for active/inactive income/expense categories, finance.category.create for approval-gated category creation and finance.category.status.set for approval-gated activation/deactivation. CreateFinancialCategory rechecks workspace-wide finance authorization, duplicate names, chart-of-accounts synchronization and audit. Status uses an exact model-only revision from the latest directory read and SetFinancialReferenceStatus checks it again under lock. System categories cannot be deactivated. Category deletion and arbitrary edits are not exposed.


## Restaurant floor page write coverage — 2026-12-18

`restaurant.dining_table.update` and `restaurant.dining_table.transition` now provide approved table configuration and maintenance status operations. Both are branch/profile scoped and use expected revisions plus action idempotency. RestaurantService blocks edits when reservations or open orders exist and only allows available ↔ out_of_service status changes. No hard-delete or occupancy/order state bypass is exposed. Regression test added; execution pending.


## Gaming Stations page write coverage — 2026-12-18

`gaming.station.update` and `gaming.station.transition` now complement station creation. They are branch/profile scoped, approval-gated and revision checked. The domain service blocks edits/status changes when sessions, reservations or assigned waitlist entries exist. Only maintenance-state transitions are exposed; session lifecycle and payment remain human-controlled. Test added; execution pending.

## Vertical selector handoff — 2026-12-18

For approved Restaurant/Gaming follow-up operations, vertical.records.read returns model-only selectors: Restaurant areas expose area_id; tables expose table_id, area_id, revision; Gaming stations expose station_id, revision. PromptComposer prohibits displaying these selectors and requires the same default accessible branch for read and write calls. These values are internal tool arguments only.

## Restaurant modifier configuration coverage — 2026-12-18

The Restaurant menu modifier group and modifier configuration actions are now integrated as approval-gated creates. `modifier_groups` read records include a model-only selector for `restaurant.modifier_group.create` follow-up; `modifiers` records include a model-only selector and parent-group selector. The assistant must never present these internal IDs to users. The page-level operation is read/create covered, with reversible active/inactive and available/unavailable state transitions for categories, menu items, modifier groups and modifiers; destructive deletion remains unavailable.

## Restaurant modifier status operations — 2026-12-18

Modifier-group activation and modifier availability are now reversible, approval-gated transitions. The assistant must read the modifier group/modifier selector and revision from vertical.records.read; the domain service checks ownership, expected revision, active parent-group constraints, idempotency and audit. Hard-delete is not exposed.


## Gaming tariff page lifecycle — 2026-12-18

The Gaming catalog page now supports branch-owned tariff create, revision-checked update and reversible active/inactive status changes through approval-gated actions. Managers can read inactive tariffs with selector/revision to safely reactivate them; global Workspace tariffs are not mutable through the AI tools. The lifecycle test covers update, deactivation and inactive read-back. Tariff delete remains unavailable.

## Gaming tariff lifecycle — 2026-12-18

Branch-owned gaming tariffs support create, revision-checked update and reversible activation/deactivation. The gaming catalog exposes model-only tariff selectors, revision and branch ID. Authorized managers can read inactive tariffs for reactivation; non-managers only see active catalog entries. Global Workspace tariffs are excluded from AI mutations. Full test execution remains deferred.


## Restaurant menu category and item status coverage — 2026-12-18

The Restaurant menu page now has approval-gated reversible state transitions for menu categories and menu items, in addition to modifier groups and modifiers. Category records and menu item records provide model-only selector/revision values. Menu item activation remains subject to an active category in the domain service. No delete or irreversible operation is exposed.


## Restaurant menu modifier attachment coverage — 2026-12-18

The Restaurant menu page supports attaching an active modifier group to a menu item through an approval-gated operation. Both item and group selectors come from bounded read sections; the domain service checks ownership, active state, duplicate attachment and audit. Detach/delete remain unavailable.


## Restaurant kitchen order page coverage — 2026-12-18

The Restaurant order/kitchen page now exposes bounded order selectors, current status and revision. Flame can progress orders through submitted → confirmed → preparing → ready after explicit approval. It cannot complete/cancel orders or trigger inventory consumption/release or settlement/payment.


## Gaming reports page read coverage — 2026-12-18

The Gaming reports page now has a dedicated bounded aggregate read for completed sessions, duration and match-result counts over at most 93 days. The tool is filtered by reports.view and financial totals are independently gated by finance.view. No individual player or result rows are exposed.


## Tool catalog count reconciliation — 2026-12-19

The current source inventory contains **241 unique keys across 37 tagged providers**: **100 read-only tools, 139 approval-gated business-write definitions, 1 temporary form-draft tool and 1 authorized navigation tool**. Counts were regenerated from the registered provider definitions and cross-checked against `ActionsServiceProvider`. They are static source-level counts, not a claim that every key is visible in one conversation. `AiExtensionRegistry::toolDefinitions` filters each provider using trusted context and applies the configured 192-definition / 192,000-byte bounds; it records omitted-definition telemetry when a conversation exceeds either bound. The 131-page inventory remains a route/controller/operation-family map and does not imply full CRUD coverage or service-level verification for every page.


## Hospitality read-to-action selectors — 2026-12-18

Bounded hotel reads now return model-only selectors needed by existing approved actions:
- Room-type records expose `room_type_id`.
- Room records expose `room_id` and `room_type_id`.
- Rate records expose `rate_id` and `room_type_id`.
- Housekeeping records already expose their task selector and revision.

The selector fields do not reveal guest identity/contact, internal room notes, nightly amounts, deposits, folio totals or ledger identifiers. Regression coverage in `VerticalOperationsReadToolTest` verifies selector-to-record accuracy and output minimization.

## Restaurant reservation lifecycle page coverage — 2026-12-18

The Restaurant reservations page now supports approval-gated confirmation of a pending reservation with an available table that satisfies capacity, area, branch, overlap and active-order checks. A separate arrival action is available only while the confirmed reservation is inside its scheduled time window. Both operations use revision, preview, approval, idempotency and domain audit; guest identity/contact are not returned. Cancellation/no-show, billing, settlement and payment remain human-controlled.

## Gaming reservation confirmation page coverage — 2026-12-18

The Gaming reservations page supports approval-gated confirmation of a pending reservation and assignment of a compatible available station. Reservation and station selectors are returned only as model-only values by bounded reads. Domain execution rechecks capacity, device compatibility, active sessions, overlapping reservations and waitlist assignments. Guest identity/contact data, cancellation, no-show and session lifecycle remain excluded.


## Hospitality housekeeping assignment page coverage — 2026-12-18

The housekeeping page now supports assigning an open task to an active member of the same branch. The assistant uses the task selector/revision and the exact staff name from the authorized branch roster; ambiguous names are rejected and account IDs are never exposed. The operation requires preview and approval.


## Final Hospitality assignment coverage update — 2026-12-18

The housekeeping task selector is now available from the bounded task read. The new approved assignment action accepts an exact unique active staff name from the branch roster, resolves the account ID server-side and revalidates the task revision/open state and active branch membership. No employee IDs or contact details are returned.


## Gaming waitlist page coverage — 2026-12-18

The Gaming waitlist page now supports approval-gated waiting → ready and ready → assigned transitions. Assignment requires a compatible available station selector from the same branch and is revalidated against active sessions, current/future reservations and other assigned entries. Cancellation and guest identity/contact data remain excluded.


## Gaming reservation arrival coverage — 2026-12-18

The reservations page supports arrival/check-in for confirmed reservations only during the scheduled reservation window. The operation is branch-scoped, revision-checked, approval-gated and audited. Cancellation/no-show and session lifecycle remain excluded.


## Project accounting read coverage extension — 2026-12-18

Flame now has service-scoped readers for bounded project daily logs, progress-report summaries and stage-level progress details, WBS revision history/current stage schedules, finance-gated contract and valuation summaries, and document metadata only. Each read resolves the project through ProjectAccountingService::dashboard, which rechecks active Workspace membership and the project's branch visibility. Financial fields are conditionally returned by the existing service and checked against the registered permission contract. Raw storage paths, file hashes, signatures, contract terms, payment-account names, journal identifiers and actor identities are excluded. This is additional operation coverage, not a claim that every Project Accounting page or action is fully AI-enabled.


## Cross-page workflow capability

A persistent sequential orchestration layer is available as `workflow.sequence.prepare`. It can coordinate 2–8 registered, available, approval-gated Workspace write steps, with typed required-scalar bindings from earlier completed steps. Each child preview, approval and execution remains an independent ActionLifecycleService operation. Workflow/step records, encrypted arguments/results and append-only recovery/audit events are persisted and scoped by user, tenant and workspace. Cancellation halts future steps but does not reverse completed business changes. The workflow layer does not make otherwise unavailable page operations executable and does not relax any human-only or sensitive-operation boundary.


## Manufacturing reference selector read — 2026-12-18

Flame can read bounded, branch-aware selector directories for tracked active products, accessible warehouses, active work centers and work stations, and BOM revisions through `manufacturing.reference_data.read`. The output is a strict allowlist capped at 50 entries per section; internal selector fields are model-only and never shown to the user. Inventory balances, branch IDs, costing, financial accounts, ledger mappings, capacity override internals and employee details are excluded. This reader supplies reference resolution only; it does not authorize reservations, material issues, output postings or production execution.


## Manufacturing order-write boundary clarification — 2026-12-18

The reference reader supplies selectors for currently registered manufacturing tools only. It does not itself authorize a production-order create, reserve, schedule, status transition, material issue, output posting or costing action. Flame must inspect the current registered tool catalog and must clearly state when a requested order operation is not exposed. Work-center/station setup and BOM draft operations remain separately approval-gated.


## Project progress report detail read

Flame can read one report's stage-level progress breakdown through `projects.progress.report.details.read`. The tool accepts only a report within the selected authorized project, caps stage rows at 50, excludes submitter/approver identity and internal ownership metadata, and includes financial progress only when `finance.view` is available. The selector values remain model-only.


## Manufacturing production execution actions — 2026-12-18

The inventory now records the following real service-backed actions for the two Manufacturing page modules:

- workspaces/manufacturing/index.tsx: work-center/station setup, BOM draft and planned-order draft, capacity-aware order scheduling and materials reservation, plus start/pause/resume transitions.
- workspaces/manufacturing/order.tsx: bounded order/material/operation detail; material consumption, production output, per-operation start/complete and finance-gated order completion.
- All production-order writes use ManufacturingActionToolProvider and the existing ManufacturingService. Each has its own approval-gated action run; the action lifecycle recomputes the preview before execution.
- The model-only selector_id on each material/operation row and the material's reserved_quantity are exact follow-up inputs; they must never be displayed to users or guessed.
- Material consumption, output and order completion require both manufacturing.manage and finance.manage. Domain services recheck tenant, workspace, profile, membership, subscription, branch, status, stock, capacity, quantity, WIP and idempotency.
- Production-order cancellation, WIP reversal, direct-cost posting, payroll/operator time logs, BOM approval and costing/ledger policy changes remain human-controlled.
- The inventory covers 131 page modules at route/controller/operation-family level. This manufacturing tranche does not change any page's overall audit state to Complete and does not claim that all 131 pages are operationally complete.


## Manufacturing BOM operation draft action — 2026-12-18

- manufacturing.bom.operation.draft.create creates one operational step on an existing draft BOM through ManufacturingService::addBomOperation.
- Preview resolves the selected BOM, active work center and optional station using the current authorized Workspace; the station must belong to the selected work center and branch visibility is checked. The preview reveals names only, not internal selectors.
- The tool requires manufacturing.view and manufacturing.manage, uses the standard action preview/approval/idempotency lifecycle, and fixes labor/overhead rates to zero. Non-zero costing rates remain unavailable through Flame.
- The action does not approve the BOM, create a production order or move stock. BOM approval remains human-controlled.
- This updates only the Manufacturing index page capability; the overall 131-page audit count/status is unchanged.


## Workspace ledger page read coverage — 2026-12-18

The ledger page has a bounded read tool, finance.ledger.entries.read. It uses the FinancialAccountAuthorization scope, returns posted entry headers and bounded debit/credit line labels, and supports date/type/branch/account/search filters. It is limited to 93 days and 30 entries. Internal record IDs, creator IDs, tenant/workspace values and idempotency metadata are excluded. Writing, reversal and reconciliation remain human-controlled.


## Workspace bank reconciliation aggregate read — 2026-12-18

The bank reconciliation page now has a restricted aggregate read. Flame can retrieve unmatched/matched/ignored counts and absolute totals grouped by currency within a maximum 93-day period. It requires finance.view and the service limits results to the user's authorized bank accounts and branches. It does not expose statement rows, descriptions, external references, cheque numbers, match identities or record IDs. Importing, matching, allocating and changing reconciliation status remain human-operated.


## Workspace payables and receivables read coverage — 2026-12-18

The payables and receivables pages now have bounded document-summary reads. Each returns at most 30 documents and omits counterparty identity/contact fields, payment rows, notes and internal identifiers. Payables linked to payroll are excluded unconditionally. These tools require finance.view and enforce the existing branch scope. Payment, collection, posting, settlement and reversal remain human-operated.


## Workspace cost-center capability — 2026-12-18

The Ledger page's cost-center subresource now supports a bounded directory read, approval-gated creation and approval-gated activation/deactivation. Read access is finance.view and respects branch scope. Create/status require finance.manage and recheck active membership, entitlement and branch access in the domain services. Status updates require an exact revision from the latest directory result, and stale revisions are rejected. Internal selectors/revisions remain model-only. Cost-center deletion is not exposed.


## Financial category status capability — 2026-12-18

The financial Transactions/category subresource now supports a bounded active/inactive directory, approval-gated creation and approval-gated activation/deactivation. The directory's category_id and expected_revision are model-only selectors. Status changes require workspace-wide finance.manage, use the exact latest revision, and are rechecked under the domain lock. System categories cannot be deactivated. Deletion and arbitrary category edits remain unavailable.


## Workspace Data Exchange status capability — 2026-12-18

The Data Exchange index now has one bounded, read-only status tool: data.exchange.status.read. It reuses the existing import/export dashboards and their access checks, is limited to Workspace-wide owner/admin/manager users with operations.view, and returns at most 10 recent jobs from each direction with resource, format, status, row counters and timestamps. Private filenames/paths, source data, mappings, errors, internal IDs and download links are excluded. Import upload/mapping/confirmation and export creation/download/deletion remain human-operated.


## Workspace Webhook delivery status capability — 2026-12-18

The Webhook page now has one bounded, read-only tool: `integrations.webhook.delivery.summary.read`. It returns Workspace aggregate counts for the previous 30 days and is restricted to Workspace-wide owner/admin/manager users with `operations.view`. Endpoint names/URLs, event subscriptions, signing secrets, payloads, response codes, error text and per-delivery IDs are excluded. Creating or changing endpoints and retrying/sending deliveries remain human-operated.


## Workspace SMS delivery status capability — 2026-12-18

The SMS page has one bounded, read-only tool: `integrations.sms.delivery.summary.read`. It returns only aggregate status counts across the previous 30 days and is restricted to Workspace-wide owner/admin/manager users with `operations.view`. Recipient names/numbers, message bodies, consent records, provider metadata, response codes and delivery errors are excluded. It cannot modify consent or templates, configure providers or send messages.


## Workspace API-token status summary — 2026-12-18

The API Tokens page now exposes `integrations.api_tokens.status.summary.read` as a read-only aggregate status capability. The provider is owner/admin-only and requires `operations.view`; the existing ApiTokenService rechecks active tenant/workspace membership and permission. It returns lifecycle counts without token names, prefixes, scopes, one-time secrets, hashes, internal identifiers or creator information. Issuing, revealing, rotating and revoking API credentials remain human-operated. This change does not mark the page's full credential lifecycle as AI-complete.


## Hospitality room availability AI read — 2026-12-18

The hotel overview capability now includes `hospitality.availability.read`. Staff with Hospitality access can query an exact stay window (maximum 31 nights), guest count and optional room type from the same authorized branch. The service rechecks room overlaps and rate validity; the AI output aggregates available rooms by room type and keeps nightly prices behind `finance.view`. Room numbers, room selectors, guest identity/contact, reservations and payment records are omitted. This is a read-only availability snapshot and does not create or guarantee a booking; hotel reservation creation/date changes/cancellation and check-in/out remain on their existing human-controlled workflows.


## Hospitality calendar blocked-night read — 2026-12-18

The Hotel overview now also exposes `hospitality.calendar.availability.read`, a branch-scoped blocked-night lookup capped at 70 days and 20 guests. It uses the existing HospitalityService calendar query and returns dates only. The existing stay-window lookup separately returns available room-type counts and rate options, with nightly amounts restricted to `finance.view`. Neither tool creates, modifies or guarantees a reservation, and guest identity/contact and room numbers remain excluded.


## Restaurant table availability AI read — 2026-12-18

The Restaurant overview now includes `restaurant.table.availability.read`. It accepts a future timezone-qualified booking window of up to 24 hours, party size and optional active area selector from the same branch. The domain service filters for enough capacity and excludes tables with overlapping confirmed/arrived/seated reservations or active orders, matching the existing confirmation path. The result is a snapshot only: it does not reserve or hold the table, and the subsequent user-approved reservation confirmation rechecks eligibility. Guest identity/contact, reservation IDs, order/payment data and internal selectors are never shown to the user.


## Gaming station availability AI read — 2026-12-18

The Gaming overview and Stations page now expose `gaming.station.availability.read`. Staff can query an exact future, timezone-qualified booking window (maximum 24 hours), device type and party size. The service filters active, same-branch stations by type/capacity and excludes active sessions, assigned waitlist entries and overlapping confirmed/arrived/in-session reservations. Only station code/name/type/capacity are user-facing; internal station selectors remain model-only. Player identity/contact, reservation/session records and payment information are excluded. The query does not hold a station or create a reservation; confirmation rechecks all constraints.


## Hospitality report page — 2026-12-18

The Hospitality Reports page now has the read-only `hospitality.reports.read` capability. It requires `reports.view`, an active Hospitality profile and an accessible branch, and accepts an inclusive date range of up to 93 days. The output contains only room/reservation/housekeeping status counts and actual check-in/check-out counts. It excludes guest identities/contact, private notes, room numbers, reservation IDs, folio/deposit amounts and payment records. No room, reservation or stay mutation is performed by this report.

## Restaurant report page — 2026-12-18

The Restaurant Reports page now has the read-only `restaurant.reports.read` capability. It requires `reports.view`, an active Restaurant profile and an accessible branch, and accepts an inclusive date range of up to 93 days. It returns counts by order status/channel, reservation status, waitlist status and current table status only. Guest identities/contact, private notes, item/order details, bills, settlements and payment data remain excluded. No order, reservation, waitlist or table mutation is performed by this report.


## Workspace Branch Reports page — 2026-12-18

The Branch Reports page now exposes `workspace.branch.reports.read` as a read-only aggregate capability. It delegates to the existing organization branch report service, preserving active Tenant/Workspace membership, report permissions, organization-manager scope and branch-manager assigned-branch scope. It defaults to 30 days, caps the requested interval at 93 days and returns at most 50 branch summaries. Financial summaries are omitted unless the service confirms `finance.view`. Branch contact/address details, staff and customer identities, raw transaction rows and internal selectors are excluded. This does not expose branch creation, editing, deletion or branch-transfer transitions.


## Store Reports page — 2026-12-18

The Store Reports page now exposes `store.reports.read` through `VerticalOperationsReadToolProvider` and the existing `BuildVerticalOperationalReport` domain service. Only a Store-supported Workspace profile/subscription and an authorized report/operations/branch-manager context can use it. The domain service independently rechecks membership and branch scope. Output is bounded to four operational metrics, 31 daily sales-count points, eight product aggregates and finance totals only when finance.view/finance.manage is authorized. The sales amount is explicitly gross posted sales with returns not deducted. Customer identities/contact data, order rows, payment details, storage paths and internal IDs are not exposed. The tool does not post orders, receive purchases or change inventory.


## Manufacturing employee and cost detail read — 2026-12-18

- `manufacturing.order.details.read` now returns employee identity/time-log data only when `payroll.view` and the order's exact branch scope pass the existing PayrollAuthorization service.
- Finance-authorized detail now includes direct-cost totals and entries, planned/actual conversion-cost figures and WIP debit/credit/balance plus bounded WIP entry unit-cost/value detail. The underlying ManufacturingService remains the authority for `finance.view`.
- Both sections are optional and omitted for users without the corresponding permission; no permission is added to the base manufacturing reader. User IDs, time-log notes, contact information, account selectors, source IDs and ledger links remain hidden.


## Manufacturing factory overview — 2026-12-18

The factory overview now exposes `manufacturing.dashboard.summary.read` as a read-only aggregate report. It reuses the existing ManufacturingService page-data authorization and branch scope, returning schedule counts, up to 20 work-center summaries and an aggregate 14-day capacity forecast. Conversion-cost amounts are visible only when the service confirms `finance.view`. Production-order rows, operator identities/time logs, BOM component lines, WIP ledger rows, financial account identifiers and internal selectors are excluded. Specific order data continues to use the existing bounded orders/detail readers, and all writes remain in separate approval-gated action lifecycles.


## Growth dashboard page — private platform-admin summary

The Growth dashboard now has `growth.dashboard.summary.read` through `GrowthPlatformAdminToolProvider`. Definitions and preview both require the authenticated user ID to match the configured `growth.platform_admin_ids` allowlist and require `conversation_scope=private`; the provider refuses Tenant/Workspace context. The reader delegates to `GrowthDashboardMetrics`, caps the range at 93 days and returns only aggregate acquisition/conversion metrics, up to 93 daily trend points, limited campaign/industry/channel aggregates and net attributed revenue/CAC by currency in minor units. It never returns lead rows, contact details, private notes, visitor keys or conversion records. It cannot change leads, campaigns, spend, content, experiments or media. This is a separate platform-admin trust boundary, not a Workspace capability.


## Payroll employee and contract read coverage — 2026-12-19

The Payroll employee directory and employee-details tools are registered in `PayrollActionToolProvider`. They reuse `PayrollAuthorization::branchScope` on every read. Basic employee/contract data requires `payroll.view`; contract compensation requires `payroll.compensation.view`; contact/birth-date fields require `payroll.manage`. The full national identity number, internal IDs and payroll calculation snapshots are excluded. Regression coverage includes owner visibility, branch-only role isolation and absence of the optional fields for a user without the corresponding permission. Payroll slips, run calculation/approval/posting/disbursement and contract changes remain human-controlled.


## Payroll payslip read coverage — 2026-12-19

The payslip page now has the bounded read-only `workspace.payroll.employee.slips.read` tool. It returns slip amounts and component lines for one employee code only after checking `payroll.compensation.view` and the exact branch scope. Posted corrections are reflected in effective totals; each slip remains currency-specific. Calculation snapshots, hashes, correction reasons, journal links and PII remain excluded. Approval, correction, ledger posting and disbursement are not exposed.


## Payroll run totals read coverage — 2026-12-19

The Payroll runs overview now returns optional per-run financial totals (gross, deductions, tax, employee/employer insurance and net) only with `payroll.compensation.view` and the run's exact authorized branch scope. Base run status remains available with `payroll.view`. Amounts preserve their currency, while employee rows, payslip item detail, snapshots and journal identifiers remain outside this reader. Calculation, approval, posting and disbursement remain human-controlled.


## Payroll period calendar page coverage — 2026-12-19

The Payroll overview now has a bounded period-directory read. It exposes period code/title, date range, frequency, payable date, status, lock time and the number of runs visible within the current reader's branch scope. Periods themselves are workspace-level metadata; no financial totals or employee details are returned by this tool.


## Vertical business dashboard report panels — 2026-12-19

Store, Restaurant, Gaming and Hospitality report pages now expose all aggregate panels already computed by `BuildVerticalOperationalReport` through the bounded `vertical.report.read` contract: KPI cards, daily trend, top-item/category breakdown and supported detail breakdowns. Each breakdown entry is mapped to only a display name and quantity; internal IDs and personal/transaction rows are not returned. The report range is capped at 93 calendar days inclusive and all existing workspace/profile/branch/finance checks remain in the domain service.



## Shared Operations dashboard panel coverage — 2026-12-19

The Operations dashboard's principal panels (catalog, warehouses, stock lines, sales orders, purchase orders, inventory movements, active parties and recent sales/purchase/movement activity) are now available through two permission-separated read keys. The service reuses the same UI controller data path, applies existing active Workspace/branch checks, and maps recent activity to allowlisted non-financial fields only.


## Payroll time-entry detail read coverage — 2026-12-19

The `workspaces/payroll/time-entries/index.tsx` page now has a bounded, read-only detail reader in addition to the existing aggregate summary. It returns up to 100 entries from the PayrollTimeEntryService's 250-row branch-scoped sample. Employee code/name, branch label, entry type/date, minutes, leave type/pay status, entry status, source and review timestamp are allowed; internal IDs, private entry notes, reviewer notes, employee contact data and compensation values are excluded. Access requires `payroll.view` and is rechecked through `PayrollAuthorization::branchScope` on each read. The separate time-entry submission action still requires explicit approval; approving/rejecting entries remains human/reviewer-controlled.


## Personal finance account balances — 2026-12-19

The Accounts page's owner-only read now includes the posted balance for each account and whether ledger lines exist. The provider reuses the UI's debit-positive/credit-negative balance calculation, constrains the query to the authenticated owner's personal Tenant and Workspace, and preserves each account's currency. Bank institution names, reference hints, credentials, internal ledger links and payment details remain excluded. Account create/update/status and transaction posting/reversal remain outside Flame until a dedicated personal-scope approval lifecycle exists.


## Workspace financial account balance read — 2026-12-19

The Workspace Financial Accounts page's existing `finance.accounts.read` capability now includes posted balance and a `has_transactions` flag per account. Access is explicitly rechecked with `FinancialAccountAuthorization`; branch members receive only accounts in active assigned branches, and the ledger aggregation is restricted to those returned accounts. This prevents a branch reader from inferring balances from another branch or a workspace-wide account. Amounts remain currency-specific; no mixed-currency total is computed. Institution names, bank numbers, reference hints, credentials, payment metadata and ledger links remain excluded. Account create/update/status stay in their separate finance.manage approved-action flows.


## Personal transaction account labels — 2026-12-19

The Transactions page read now includes the linked account's display name for each posted entry. The provider resolves the label through the ledger line's financial-account relationship and emits only the account name; internal account IDs, bank institution/reference fields, payment metadata and ledger links remain excluded. Owner-only private scope and read-only semantics are unchanged.


## Cheque summary finance-gated sample totals — 2026-12-19

The existing cheque summary read now supplies amount totals grouped by currency for its maximum 25-record sample only when the reader independently has `finance.view`. The branch scope is independently re-resolved through `FinancialAccountAuthorization`; the result never suggests that the sample sum is the total of all cheques when `truncated` is true. Roles with `cheques.view` alone continue to receive only counts and due-date buckets. Individual cheque numbers, parties, bank/account details, references, notes and row amounts are not exposed; all cheque create/transition/settlement/allocations/holder/reversal actions remain human-operated.


## Cheque ageing page coverage — 2026-12-19

The cheque ageing page now has a dedicated read-only `finance.cheques.aging.summary.read` backed by the existing complete `ChequeManagementService::agingData` domain calculation. It preserves service-enforced Tenant/Workspace membership, `cheques.view`, branch and restricted payroll-cheque visibility. Due-bucket/status counts are available to cheque viewers, while bucket amounts and weighted maturity totals/dates require `finance.view` and the matching finance branch-scope check. The response is aggregated and excludes cheque numbers, party/bank names, account IDs, references, notes, reminder inbox entries and holder details. Cheque lifecycle writes remain human-operated.


## Cheque reminder and inbox coverage — 2026-12-19

The Reminders page now has a bounded summary read, backed by `ChequeManagementService::remindersPageData`. Flame receives only status counts, due-window counts and sampled inbox/unread counts; the service enforces active Workspace, branch and payroll-cheque visibility, and the inbox remains actor-specific. Notes, titles/bodies, cheque numbers, party/bank names, account details, amounts, references and all internal IDs are excluded. Reminder creation, completion, cancellation and mark-as-read remain user-controlled.


## Hospitality report financial aggregation — 2026-12-19

The report page's AI read now surfaces finance details only when the domain builder confirms finance.view or finance.manage. Amounts are grouped by currency and distinguish gross deposits/payments, recorded deposit refunds and net cash movement. The builder filters the exact authorized branch/date window and uses Decimal arithmetic. A net cash amount must not be described as recognized revenue or profit. No guest, room, reservation, folio/payment row, account or internal ledger identifiers are exposed.


## Hospitality folio and Restaurant settlement coverage — 2026-12-19

- The Hospitality Folio page is covered by `hospitality.folios.summary.read`, backed by `HospitalityService::folioSummaryData`. It returns complete branch-scoped counts by status to eligible Hospitality viewers and only finance-authorized readers receive per-currency billed/paid/deposit-applied/outstanding aggregates. Deposit-applied is a subset of paid; do not add it again. It does not expose a folio row, guest, room, payment, account or ledger detail.
- The Restaurant Reports page is covered by the existing `restaurant.reports.read` key, now backed by `RestaurantService::reportData` for operations counts and `BuildVerticalOperationalReport` for optional finance-approved recorded-settlement totals per currency. These are recorded settlement aggregates, not recognized revenue/profit. No order, guest, bill, settlement or payment rows are returned.
- Neither read adds financial write authority. Folio item edits, deposits/refunds/settlement, bill/settlement/payment writes and the withheld reservation/session lifecycle remain user-operated or independently approved through their existing narrow paths.


## Workspace settings summary read — 2026-12-19

The Workspace settings page now has one narrowly scoped read capability. It mirrors the controller's `WorkspaceAuthorization::assertCanManage` boundary, returns only display name/slug/type and owner-only archive availability, and excludes all organization legal, tax, contact and address fields. Update/archive/restore remain human-controlled.


## Restaurant inventory setting — 2026-12-19

The Restaurant menu page exposes `restaurant.inventory.settings.read` for the exact active branch's default raw-material warehouse, setting revision and a bounded active warehouse selector list. `restaurant.inventory.warehouse.set` updates only the default warehouse assignment through `RestaurantService::setInventoryWarehouse`, with explicit preview/approval, stale revision rejection, exact branch warehouse validation, idempotency event and audit. No stock quantity, balance, transfer, receipt or valuation is changed.


## Private profile settings read — 2026-12-19

The profile page has a narrow owner-only read capability, `personal.profile.summary.read`, available only in a private conversation with no active Tenant or Workspace context. It returns the authenticated user’s display name and an email-verification boolean; it never returns the email address, password, security settings, sessions, deletion eligibility or internal identifiers. Profile edits, verification-email resends and all security/account lifecycle operations remain user-operated.


## Private Personal Finance planning creation — 2026-12-19

The personal finance pages now expose fourteen narrowly scoped, owner-approved metadata/planning operations across account, budget, savings-goal and recurring-reminder records. Every write is a preview and requires approval of the exact snapshot; private conversation ownership, personal Tenant/Workspace membership, permissions, entitlement, revision and idempotency are rechecked. Budget/goal updates can change only name and target amount. Custom income/expense category creation is previewed, duplicate-checked and owner-approved. Custom income/expense category creation is previewed, duplicate-checked and owner-approved. None creates a ledger entry, moves funds, makes a payment or changes account balances. Transaction CRUD/posting/reversal, account deletion, recurring cancellation/transfers and settlement remain user-operated.


## Personal Finance recurring reminder operations — 2026-12-19

The personal finance page inventory now includes three additional assistant operations: create income/expense reminder, pause/resume a reminder using its exact revision, and record a reviewed/skipped decision for the current due date. Each is owner-only and approval-gated; the tools never pay, transfer, reserve funds or post ledger entries. AI cancellation and reminder transfers are deliberately not exposed.


## Personal Finance reminder metadata update — 2026-12-19

The assistant can update only a reminder’s title, amount, cadence or description. It uses the current rule selector and revision and requires owner approval. Account, category, currency, dates and timezone remain fixed; transfer reminders and terminal rules cannot be updated. No payment or ledger action is performed.


## Private Personal Finance account actions — 2026-12-19

The Accounts page now has three private owner-only writes: create (display name/type/currency only), rename (display name only, revision checked) and reversible active/inactive status (revision checked). Each requires preview and explicit owner approval. The read provides model-only selector_id and expected_revision; bank institution/reference fields remain excluded from output. Account deletion, transactions, payments and money movement remain unavailable.


## Private Personal Finance budget and savings-goal updates — 2026-12-19

The Budgets and Saving Goals pages now provide two owner-only metadata edits. Flame can change only a budget/goal name and target amount. The read supplies a model-only selector and opaque revision; preview and explicit owner approval are mandatory, and the domain services recheck the complete record fingerprint under lock. All category/currency/date/account/status fields remain unchanged. Dedicated audit events are written; ledger, transactions, deposits and balances are untouched.


## Workspace knowledge plain-text ingestion — 2026-12-19

The shared knowledge-source lifecycle includes `workspace.knowledge.source.create_text` for bounded, approval-gated text ingestion and `workspace.knowledge.source.replace_text` for existing ready TXT/Markdown/CSV sources. Replacement preserves source ID/title, requires exact revision validation and separate approval, and updates the encrypted source file plus encrypted search chunks; preview excludes the new content and `cleanup_pending` reports failure to remove the previous encrypted file after commit. Binary uploads and PDF/image replacement remain outside Flame.

## Workspace PDF/image version promotion — 2026-12-19

The AI core/knowledge page now includes manager-only `workspace.knowledge.source.promote_version`. It promotes an already-uploaded, fully processed PDF or image candidate as the next version of a current same-family document. Both source IDs must be selected from the manager catalog and both timestamps/revisions are revalidated. Separate preview approval, encrypted-file integrity checks and non-empty search indexes are required. The former version remains encrypted and catalogued with status `superseded`; retrieval uses only the active version. Binary file upload through Flame and AI runtime/voice configuration writes remain unavailable. Regression tests cover the approval boundary, revision invalidation, incompatible types and retained version metadata/files/chunks.

## Workspace PDF/image version restoration — 2026-12-19

- `workspace.knowledge.source.restore_version` is manager-only for an active business Workspace with `workspace.manage`. It restores only a retained `superseded` version from the exact same version-group UUID as the current ready source; the historical and active source IDs, timestamps and content-bound revisions are both mandatory.
- The user must explicitly confirm and separately approve the exact preview. Execution takes the shared document-lifecycle lock, locks both rows in stable ID order, verifies both encrypted files by decrypting and comparing SHA-256 checksums, and requires both searchable encrypted chunk sets to remain present.
- Restore appends a new version number rather than moving the sequence backwards; the historical file is reactivated under its canonical title and records `restored_from_version_number`. The former active source becomes `superseded`; neither file nor chunks are deleted. For example, restoring historical v1 while v2 is active creates active v3.
- A source from another version group, stale revisions, non-ready active source, non-superseded historical source, incompatible PDF/image family, missing confirmation or incomplete encrypted/index state is rejected. The action never uploads, publishes or deletes a binary.
- Regression covers approved promotion followed by approved restoration, retention of all encrypted source files/chunks, increasing version sequence, missing confirmation, wrong version group and non-manager discovery denial.

## Workspace knowledge version history read — 2026-12-19

The AI core/knowledge page exposes `workspace.knowledge.source.history.read` to active Workspace managers. It provides bounded version history for one document, including title/status/version/timestamps and opaque revision selectors; it does not expose original filenames, checksums, encrypted storage paths, raw metadata or document contents. Non-managers cannot discover the operation.

## Workspace cost-center display-name update — 2026-12-20

The Ledger page now exposes `finance.cost_center.update` for manager-approved display-name changes. It requires the selected cost center's latest revision, revalidates the Workspace and branch access under lock and records an audit event. Only the name changes; code, branch, balances, transactions and ledger entries remain intact. A stale revision is rejected. Deletion, code changes and branch reassignment remain human-controlled/unexposed.


## Payroll run read capability audit — 2026-12-20

The existing `workspace.payroll.runs.read` action is registered in `ActionsToolProvider` and covered by `PayrollTimeEntrySummaryReadToolTest`. It reuses PayrollAuthorization, scopes operational summaries to authorized branches and only returns run-level amounts after a separate `payroll.compensation.view` check with branch-scope revalidation. This audit found no missing unique key; no duplicate registration should be added to PayrollActionToolProvider. Payroll calculations, approvals, posting, disbursement and corrections remain human/reviewer-controlled.


## Store stock reservation overview — 2026-12-20

The Store inventory/operations assistant surface now exposes `store.stock.reservations.summary.read` as a read-only aggregate. It returns up to 50 branch groups with total reservation counts and reserved/released/consumed counts, scoped to the active Tenant/Workspace and authorized branch assignments. No quantities, product details, customer data, reservation/order IDs, stock balances or financial values are returned. The action is available to Store-profile users with `operations.view` or an active branch membership; mutations, release/consume transitions and stock movement stay in the normal authenticated UI/service workflow.
