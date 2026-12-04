# Assistant 4 — Vertical UX audit and Backend handoff

## Scope and branch

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `assistant-4-vertical-ux`
- Branch base: current `development` head at creation, `77d5686621da3d69416e8b276379d3ad6424d113`
- Frontend-only scope. No backend route, schema, model, service, or authorization behavior is changed in this branch.

## PR #42 review

PR #42 (`feat/connected-vertical-subpages`) is open and Draft, targeting `development`. Its head was `f6b87c20f144fba9e027fb7c26330151e22f9d6b`. Compared with the current `development` head, the histories are diverged: current development contains 193 commits not in the PR head, while the PR head contains 33 commits not in development. GitHub reports the PR as not mergeable. Its changes must be re-reviewed/reworked against current development; do not merge or cherry-pick the old branch as-is.

Recorded CI for that PR head:
- The dedicated connected vertical route feature tests passed.
- The full MySQL Laravel suite failed: 35 failed, 1 skipped, 446 passed. Failures include missing `gaming_time_packages`, missing hospitality reservation columns, a restaurant FK/index migration conflict, and entitlement/quota fixture errors.
- Frontend lint passed.
- TypeScript failed on nullable `memberQuota.limit` / `memberQuota.remaining` handling in the PR head.
- One Frontend Contract test failed on the unlimited-member-quota assertion in `tests/Frontend/CoreWorkspace/core-workspace.test.mjs`.
- Frontend production build passed.

These CI results belong to the PR head above, not to this branch's new commits.

## Live route map verified against current development

| Product area | Active server-backed entry | Verified behavior |
| --- | --- | --- |
| Store overview | `/workspaces/{workspace}/store` | Server counts and links to live products, inventory, purchasing, sales, customers, suppliers, catalog extensions and reports |
| Store products / inventory / purchases / orders / sales | `routes/operations.php` → `SharedOperationsController::storePage` → `OperationsLivePage` | Backend pagination and filtering; product/catalog management; stock adjustment/transfer/stocktake; purchase receipt and returns; sales posting, POS and returns |
| Store variants / price lists | `routes/store-catalog.php` | Server data endpoint and create/update/status/price-list/stock-reservation actions |
| Store purchase payments | `routes/business-finance.php` | Real page and POST payment endpoint backed by `BusinessFinancialIntegrationService`; partial payments use the financial ledger |
| Restaurant | `routes/restaurant.php` → `RestaurantController::show` → `verticals/restaurant/live/index` | Menu, dining areas/tables, orders, kitchen state, bills, bill splitting and bill payments use the branch-scoped service contract; orders, reservations and waitlist have dedicated server-backed pages/endpoints |
| Gaming | `routes/gaming.php` → `GamingCenterController::show` → `verticals/gaming/live/index` | Stations, sessions, tariffs, time packages, services, reservations, waitlist, session settlement and payments are server-backed. No direct hardware integration is present or requested |
| Hospitality | `routes/hospitality.php` → `HospitalityController::show` → `verticals/hospitality/live/index` | Rooms/types/rates, server availability, reservations, date changes, check-in/out, folio and housekeeping operations use the hospitality service |
| Operational reports | `routes/vertical-reports.php` → `BuildVerticalOperationalReport` | Store, Restaurant, Gaming and Hospitality reports are sourced from database queries and tenant/workspace/branch permission-scoped data; date filters reload through Inertia |

Legacy files such as `verticals/store/products/index.tsx`, `verticals/restaurant/menu/index.tsx`, `verticals/gaming/sessions/index.tsx`, and `verticals/hospitality/rooms/index.tsx` still contain local sample scenarios. The live routes reviewed above do not render those prototype components: their URLs resolve to the shared server-backed pages. Keep these files for now; do not remove product surface area merely to hide legacy code. The Frontend contract test added with this audit protects the active route mapping.

## Backend handoff — Assistant 3

### A. Customer / Supplier directory

Current frontend entry points `/workspaces/{workspace}/store/customers` and `/suppliers` both render `OperationsLivePage section="parties"`. The backend currently returns the same party query for both pages. `SharedOperationsService::pageData` paginates all parties but does not filter by party type; `SharedOperationsController::storePage` passes only `search` and `status`. Current routes support creating a party and changing its active status, but no party update endpoint exists.

Required backend contract:
1. Add a validated customer/supplier type filter to the party query **before pagination** (for example `type=customer` or `type=supplier`), so page totals and results are correct.
2. Ensure `storePage` supplies the correct type for the customers and suppliers route, and preserve the active filters in pagination URLs.
3. Add a tenant/workspace-scoped update operation for name, code, type, phone and email, with the project's normal authorization, concurrency/audit and validation conventions.
4. Preserve the existing branch-access boundary: users who are not allowed to see the workspace-wide partner directory must not receive it merely because the UI requests another filter.

Until these APIs exist, the frontend must not claim that the two pages are independently filtered or that party editing is supported.

### B. Gaming match results

No match-result route, controller operation, service method, or persisted result contract was found in the current development tree. The live gaming session UI must not invent winners/losers or treat local state as the recorded result.

Required backend contract:
1. Define the persisted match/result structure and how participants relate to a branch-scoped session.
2. Add an authorized, tenant/workspace/branch-scoped result read/write contract (including winner, loser or draw semantics and validation).
3. Enforce the appropriate gaming permission, session lifecycle/revision checks, idempotency, and audit trail on the server.
4. Return the authoritative saved result to the frontend. Do not infer the result from a station or device; no hardware integration is part of this task.

The exact route and payload should be finalized by the backend owner with the service/model contract rather than fabricated in this frontend branch.

### C. Scope notes

- Store returns currently exist as actions on purchase/sales orders; no separate live returns route/page contract was found. The legacy standalone returns prototype is not a live workflow.
- Purchase payments are already implemented and are not a backend blocker.
- The operational report pages are already shared and database-backed; frontend work should preserve server metrics and access filtering rather than add client-calculated financial totals.

## QA boundary

The GitHub CI failures listed above are historical results from PR #42's old head. The frontend test added in this branch is a source-contract check; it is not a substitute for browser-based RTL, mobile, keyboard, screen-reader, Inertia scroll and actual form-flow testing. Those reviews and a full CI run must be completed against the new branch commit before marking the work Ready for Review.
