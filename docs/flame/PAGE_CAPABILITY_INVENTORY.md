# Flame — Page and Capability Inventory

**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Branch:** `feature/flame-full-application-intelligence`  
**Inventory revision:** `1ec1123084dd7d41a277c4a24f4fb04e80b8f139`  
**Date:** 2026-12-17

## Purpose and counting

This is the page-level traceability baseline for Flame's application intelligence work. It records every route page source file found under `resources/js/pages` and separates navigation, read access and executable business operations. A listed page is **not** considered AI-covered merely because it can be opened or appears in the navigation tool.

The repository tree contains **132 TSX/JSX files** under the pages directory. One is the shared `workspaces/payroll/components.tsx` module rather than a route page, leaving **131 page modules** in this inventory. The latest broader route baseline remains 29 route files / 545 direct route declarations / 86 AI navigation destinations. These are source inventory counts, not a feature-completion claim.

## Current AI coverage summary

| Area | Current verified coverage | Remaining work |
|---|---|---|
| Hospitality | Module summary and bounded reads for rooms, room types, rates, reservations, stays and housekeeping; approved room/rate/reservation/waitlist/task workflows as catalogued | Folio and payment details require finance-specific read policy; check-in/out, cancellation and deposit refund remain human-controlled; add read sections only after page/service scope and privacy review. |
| Restaurant | Module summary and bounded reads for menu, tables, orders, reservations and inventory; current tranche adds menu categories, modifier groups, modifiers and dining areas | Billing/settlement stays finance-restricted; expand order/kitchen, reservation and waitlist page workflows with revision/branch controls; never expose guest contact details. |
| Gaming | Module summary and bounded reads for stations, sessions and catalog; approved waitlist creation/transitions | Reservations, waitlist details, session start/end, result correction and settlement need separate scope/risk review; do not expose payment or player identity fields. |
| Personal finance | Private personal-finance summary; owner-scoped reads for Accounts, Transactions, Budgets, Goals, Recurring and current-month Calendar | Personal writes and further detailed page reads need a dedicated personal-scope lifecycle; workspace-only permission checks must not be weakened. |
| Store / shared operations | Inventory, product catalogue, bounded variant/reference-data reads, privacy-safe sales/purchase order status summaries and finance-authorized cash-shift status/timing reads; approved shared setup, inventory adjustment/transfer/stocktake and inventory-only purchase return actions | Sales, purchases, POS, cash shifts, payment and returns that touch finance require distinct high-risk policy and approval semantics. |
| Manufacturing | Production-order list plus bounded per-order material and operation progress reads; selected draft/configuration writes | BOM approval, scheduling changes, material reservation/consumption, production output, WIP reversals and direct-cost recording remain separately scoped actions with approval and finance gates. | Reconcile every page action; financial posting, payroll approval/payment, fiscal submission, secrets, external messaging, destructive actions and broad admin operations remain restricted until separately designed and tested. |
| Authentication, profile and security | Navigation/user-facing flows only | Never let AI impersonate the user or perform password, passkey, session, credential or account-security operations. |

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

At this revision, this file is an inventory baseline. **No claim is made that all 131 pages are fully AI-enabled or audited.** Continue page-by-page reconciliation, updating this document and `OPERATION_COVERAGE_MATRIX.md` after each tested tranche.


## Application map supplied to Flame — 2026-12-18

The assistant now receives an authorized destination map for the active private account or Workspace. It contains only route keys and user-facing labels selected by the navigation registry, plus non-sensitive Workspace context. It is not a substitute for reading page data or performing actions; those still require registered tools, permissions and the normal approval lifecycle. The 131-page inventory is still a page-by-page audit baseline, not a fully completed integration claim. The currently registered navigation map contains 89 authorized destinations (75 Workspace and 14 private-account targets); this count does not mean all 131 pages or their operations are integrated.


## Recently mapped destinations — 2026-12-18

New page-map entries cover Store orders, customers, suppliers, reports and purchase payments; Operations catalog, parties, cash register and POS; Payroll components, time entries, corrections and contract revisions; and Hospitality, Restaurant and Gaming reports. The latest map contains 75 Workspace destinations and 14 private-account destinations after profile/permission/branch filtering. This is navigation discovery only and does not change the page-operation audit status.


## Party directory operation mapping — 2026-12-18

The shared Operations parties page now has a model-facing read path backed by the existing party directory service. It supports bounded pages and safe search/status/type filters. Only party selector/revision plus business name, code, classification and status are exposed; personal contact fields remain excluded. Tenant/workspace/branch/profile/role checks stay in the domain service. Page navigation inventory still does not imply full party write or financial operation coverage.


## Store order item intelligence — 2026-12-18

Flame can now retrieve the safe line items for an exact, previously listed sales/purchase order. The bounded output exposes only product identity (name/SKU/unit) and quantity/returned quantity under the same tenant/workspace/branch scope. Prices, totals, party data, payments and financial accounts remain excluded. This is a read capability; posting, receipt, refund and settlement are not enabled by it.


## Loyalty page AI read boundary — 2026-12-18

`workspaces/loyalty/index.tsx` now has an aggregate read capability for program, tier/reward, campaign and points analytics. `workspaces/loyalty/member.tsx` remains navigation-only: individual member rows, identity, contact, balances and ledger entries are not exposed through the assistant. Existing selected configuration writes still require explicit approval; enrollment, point manipulation, redemption and campaign execution remain outside the read tool.


## Authorized Loyalty page destination — 2026-12-18

The Loyalty dashboard route is included in the authorized page map for Operations-capable profiles and users with `operations.view`. The aggregate Loyalty tool still omits member detail and personal data; the member-detail page is not an AI data capability.


## Personal finance page read tranche — 2026-12-18

| Page | Read capability | Create / edit | Delete |
|---|---|---|---|
| Accounts | Owner-scoped account directory, bounded | Existing UI only; AI write lifecycle pending | Not exposed; accounts with ledger history must not be hard-deleted |
| Transactions | Last 30 owner-scoped posted ledger entries | Existing transaction recording UI only; AI write lifecycle pending | Never; posted entries are immutable and use reversal semantics |
| Budgets | Existing budget service with bounded result | Existing UI only; AI write lifecycle pending | Not exposed |
| Goals | Existing savings-goal service with bounded result | Existing UI only; AI write lifecycle pending | Not exposed |
| Recurring | Existing recurring service, bounded rules/occurrences | Existing UI only; AI write lifecycle pending | Cancellation remains distinct from deletion; AI write lifecycle pending |
| Calendar | Current Solar Hijri month; bounded transaction, savings-goal deadline and budget-boundary events | Read-only; event creation follows the underlying domain record lifecycle | Not applicable; source financial records retain their own lifecycle |

These pages are **Partial**, not complete CRUD coverage. Calendar is read-covered for the current Solar Hijri month only. Automated regression coverage is added in `PersonalFinancePageReadToolTest`; execution is deferred to final verification. No hard-delete tool is introduced. Personal finance AI writes require a dedicated owner-scoped preview/approval/idempotency/audit lifecycle and may not weaken the Workspace permission guard.


## Personal-finance route and operation audit — 2026-12-18

The following audit reconciles all eight Personal Finance page modules against the current routes/web.php and routes/personal-finance-recurring.php declarations and their controllers. This is a domain-level audit; the other 123 page modules still require the same route/controller/service/policy reconciliation.

| Page module | Route/controller operations | Domain behavior and current Flame coverage |
|---|---|---|
| verticals/personal-finance/index.tsx | personal-finance.index → ShowPersonalFinanceDashboardController::__invoke | Dashboard reads posted-ledger aggregates, account balances, recent transactions and budgets. Flame has bounded owner-only summary and account/transaction/budget reads; the dashboard's account balances and recent transaction detail are intentionally not exposed through a single broad payload. |
| verticals/personal-finance/accounts/index.tsx | personal-finance.accounts.index/store/update/status → PersonalFinanceAccountController | Owner-only account directory read is available. Account create/update/status mutations remain UI-only until the personal-scope preview/approval lifecycle exists. No account delete route exists; accounts with ledger history must not be hard-deleted. |
| verticals/personal-finance/transactions/index.tsx | personal-finance.transactions.index/store/reverse and personal-finance.categories.store → PersonalFinanceTransactionController | Bounded posted-entry read is available. New transaction posting, category creation and reversal remain human-operated; posted ledger entries are immutable and corrections use domain reversal semantics. |
| verticals/personal-finance/budgets/index.tsx | personal-finance.budgets.index/store/status → PersonalFinanceBudgetController | Owner-scoped budget/actual read is available. Create and active/inactive status transitions remain UI-only pending dedicated personal action lifecycle. |
| verticals/personal-finance/goals/index.tsx | personal-finance.goals.index/store/status → PersonalFinanceSavingGoalController | Owner-scoped goal/progress read is available. Create and status transitions remain UI-only pending dedicated personal action lifecycle. |
| verticals/personal-finance/recurring/index.tsx | personal-finance.recurring.index/store/update/preview/status/occurrences.store → PersonalFinanceRecurringController | Bounded reminder/rule/occurrence reads are available. Create/update/status and occurrence review remain UI-only. Recurring remains reminder-only; no automatic payment or ledger posting is exposed. |
| verticals/personal-finance/calendar/index.tsx | personal-finance.calendar.index → PersonalFinanceCalendarController::__invoke | Current Solar Hijri month read is available with bounded transaction, goal-deadline and budget-boundary events. Calendar has no direct write route. |
| verticals/personal-finance/reports/index.tsx | personal-finance.reports.index/export → PersonalFinanceReportController::__invoke/export | Bounded aggregate report and monthly-trend read is available through personal.finance.summary.read. CSV export remains a user-initiated download and is not executed by Flame. |

### Personal-finance write boundary

The UI routes above are evidence of domain operations, not permission to expose them directly. Until the owner-scoped lifecycle is implemented, Flame must not invoke account/budget/goal/recurring mutations, ledger posting/reversal, or export. Existing UI authorization, personal Tenant ownership, entitlement checks, idempotency and audit behavior remain authoritative. There is no AI hard-delete capability for these pages.
