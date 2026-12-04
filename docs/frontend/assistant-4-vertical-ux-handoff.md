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
| Store variants / price lists | `routes/store-catalog.php` → `StoreCatalogExtensionController::index` → `StoreCatalogExtensionService::catalogData` | Search (`q`), status/type/branch filters, sort and per-page now reload through validated server query parameters; page navigation and result counts use the real `productsPagination` response. Create/update/status, price-list and stock-reservation actions remain server-backed |
| Store purchase payments | `routes/business-finance.php` | Real page and POST payment endpoint backed by `BusinessFinancialIntegrationService`; partial payments use the financial ledger |
| Restaurant | `routes/restaurant.php` → `RestaurantController::show` → `verticals/restaurant/live/index` | Menu, dining areas/tables, orders, kitchen state, bills, bill splitting and bill payments use the branch-scoped service contract; orders, reservations and waitlist have dedicated server-backed pages/endpoints |
| Gaming | `routes/gaming.php` → `GamingCenterController::show` → `verticals/gaming/live/index` | Stations, sessions, tariffs, time packages, services, reservations, waitlist, session settlement and payments are server-backed. No direct hardware integration is present or requested |
| Hospitality | `routes/hospitality.php` → `HospitalityController::show` → `verticals/hospitality/live/index` | Rooms/types/rates, server availability, reservations, date changes, check-in/out, folio and housekeeping operations use the hospitality service |
| Operational reports | `routes/vertical-reports.php` → `BuildVerticalOperationalReport` | Store, Restaurant, Gaming and Hospitality reports are sourced from database queries and tenant/workspace/branch permission-scoped data; date filters reload through Inertia |

Legacy files such as `verticals/store/products/index.tsx`, `verticals/restaurant/menu/index.tsx`, `verticals/gaming/sessions/index.tsx`, and `verticals/hospitality/rooms/index.tsx` still contain local sample scenarios. The live routes reviewed above do not render those prototype components: their URLs resolve to the shared server-backed pages. Keep these files for now; do not remove product surface area merely to hide legacy code. The Frontend contract test added with this audit protects the active route mapping.

## Backend handoff — Assistant 3

### A. Customer / Supplier directory

Current frontend entry points `/workspaces/{workspace}/store/customers` and `/suppliers` both render the shared `OperationsLivePage` with distinct `partyKind` props. The UI now uses the correct page title and a customer/supplier default when creating a record, and visibly discloses that the returned directory still includes all Workspace parties. This is intentional: `SharedOperationsService::pageData` paginates all parties but does not filter by party type; `SharedOperationsController::storePage` passes only `search` and `status`. Current routes support creating a party and changing its active status, but no party update endpoint exists. The UI does not pretend to filter the paginated results locally.

Required backend contract:
1. Add a validated customer/supplier type filter to the party query **before pagination** (for example `type=customer` or `type=supplier`), so page totals and results are correct.
2. Ensure `storePage` supplies the correct type for the customers and suppliers route, and preserve the active filters in pagination URLs.
3. Add a tenant/workspace-scoped update operation for name, code, type, phone and email, with the project's normal authorization, concurrency/audit and validation conventions.
4. Preserve the existing branch-access boundary: users who are not allowed to see the workspace-wide partner directory must not receive it merely because the UI requests another filter.

Until these APIs exist, the frontend must not claim that the two pages are independently filtered or that party editing is supported.

### B. Gaming match results — integration with PR #54

The original `development` base for PR #55 did not contain match-result persistence. Assistant 3 has since added the contract on PR #54 (`assistant-3-specialized-backend`), including:

1. `PATCH /sessions/{session}/end`: billiard and PlayStation sessions require distinct `winner_name` and `loser_name`; the result is written in the same transaction as session completion, scoped to tenant/workspace/branch/session, actor-attributed and immutable.
2. `POST /sessions/{session}/result/corrections`: an authorized manager submits `expected_revision`, the replacement winner/loser, a correction reason and an idempotency key. Corrections append to immutable history; the original row is not updated.
3. `GET /data`: each session exposes the effective result and append-only correction history.
4. Database-level update/delete protection and audit events are included in PR #54. No hardware connection is created or assumed.

The Frontend now sends the required winner/loser values when ending billiard/PlayStation sessions, renders server-returned results/history, and submits corrections only with revision, reason and idempotency key. Assistant 3's latest PR #54 `pageData` exposes `matchResultsEnabled` based on the result schema table and `canCorrectMatchResults` based on both `canManage` and the corrections schema table. PR #55 consumes these exact flags; session result capture stays closed unless `matchResultsEnabled` is true, and correction UI additionally requires the explicit `canCorrectMatchResults === true` capability flag. If the flag is absent or false, the correction UI remains hidden (fail-closed).

Keep both gates until PR #54 is merged into `development` and its migrations/endpoints are deployed. Do not treat the feature as active merely because the Frontend code or a route exists.
### C. Scope notes

- Store returns currently exist as actions on purchase/sales orders; no separate live returns route/page contract was found. The legacy standalone returns prototype is not a live workflow.
- Purchase payments are already implemented and are not a backend blocker.
- The operational report pages are already shared and database-backed; frontend work should preserve server metrics and access filtering rather than add client-calculated financial totals.

## QA boundary

The GitHub CI failures listed above are historical results from PR #42's old head. For Assistant 4 branch head `e1e7373aa9388c0358c3a8fbb6f30cc15d8bfdd9`, the recorded Frontend CI results are:
- Static Quality / TypeScript / lint / repository formatting: passed; no warnings or lint errors in 170 files.
- Frontend Contract tests: **124 passed, 0 failed**.
- Production Frontend build: passed.
- Dependency Security Audit: passed.
- MySQL 8.4 migrations: passed. Full Laravel suite: 476 passed, 1 skipped, 1 failed (3,229 assertions). The sole failure is `GamingSessionWorkflowTest.php:631`, which expects a `status` validation error when attempting a station status change during an active session. The service rejects the operation under `station_id`. PR #54 on its current Backend branch has the corrected test contract and a green MySQL 8.4 suite; the PR #55 run still uses the older `development` base, so rerun MySQL after the Backend change reaches `development`.

Assistant 3's Backend PR #54 MySQL suite passed on head `beecec883b52dda01d68a8a1b481ae6a8f435635` (482 passed, 1 skipped, 3,372 assertions). Its Frontend Contract workflow still has three inherited failures (workspace member quota, POS list compatibility and inventory-transfer restrictions): 112 passed, 3 failed. PR #55 now contains the corresponding frontend/contract fixes and passes 124/124.

These source-contract and CI checks are not a substitute for browser-based RTL, mobile, keyboard, screen-reader, Inertia navigation/scroll and real form-flow review. Those visual/browser reviews remain outstanding; do not mark the PR Ready for Review until PR #54 and its updated base are integrated, all required CI suites pass, and the browser QA is completed.
