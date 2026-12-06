# Assistant 4 — Operations & Vertical UX Progress

> Durable handoff. Update this file before and after each logical implementation checkpoint.

## Mission and boundaries

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `assistant-4-operations-vertical-ux`
- Base commit supplied for this mission: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- Initial branch HEAD verified: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- Scope: shared business operations, party/customer/supplier flows, Store, Restaurant, Gaming Center, Hospitality, and their UX.
- Explicit exclusions: payroll/tax/cheques, manufacturing/WIP/project accounting, subscriptions/payments/loyalty/API/webhooks/import-export unless a documented integration contract requires a consumer-side change.
- Protected branches: `development` and `main`; neither is to be modified directly.
- Other assistants' branches are read-only.

## Current status

- Mission state: initial audit in progress; no implementation change made yet.
- Last completed commit: `77be2108a658aa12c58c828d0fa9e76277bc105c` (mission starting point; merge commit).
- Last validated SHA: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- Actual overall progress: **2%** (repository/branch/history bootstrap completed; code-level audit and implementation remain).
- Completed capabilities: repository and branch access verified; base SHA and branch HEAD match; repository tree inventoried (961 blobs); no prior Assistant 4 progress file found.
- In progress: code and contract audit for party records and shared operations; then Store, Restaurant, Gaming, Hospitality route/page coverage.
- Remaining: full audit; customer/supplier server-side filtering and update flow; gaps across shared operations and verticals; frontend/UX fixes; security/accessibility review; feature freeze; comprehensive testing; draft PR to `development`.

## Historical work inspected

- PR #42: closed historical PR for wiring legacy vertical entry pages and the Workspace operations dashboard; do not reopen or duplicate without evidence of a current defect.
- PR #54: closed historical PR documenting audited gaming results and immutable purchase snapshots; backend-only and not to be reimplemented in this workstream.
- No open PR was found with this branch as its head at bootstrap.
- These historical PRs and their source branches must remain untouched.

## Route and page inventory (initial tree scan)

- Domain controllers/services present: `RestaurantController`, `GamingCenterController`, `HospitalityController`, `StoreBranchController`, `StoreBusinessWorkspaceController`, `StoreCatalogExtensionController`; services include Restaurant, Gaming, Hospitality, StoreCatalogExtension and SharedOperations.
- Route files present: `routes/operations.php`, `routes/store-catalog.php`, `routes/restaurant.php`, `routes/gaming.php`, `routes/hospitality.php`.
- Frontend vertical page families present under `resources/js/pages/verticals/{store,restaurant,gaming,hospitality}`.
- Existing feature test families include Operations, Restaurant, Gaming and Hospitality; exact coverage and correctness still require review.
- This is an existence inventory only, not a claim that every route or workflow is complete.

## Files changed / unfinished work

- Files changed by this mission: none at initial checkpoint (this progress file is the first planned change).
- Files with uncommitted changes: not observable through the GitHub connector; check local working tree when available. Do not discard any local changes.
- Partially edited files: none known.
- Last committed logical checkpoint: mission bootstrap / progress file creation.

## Backend contracts and blockers

- Party filter and edit defects are priority targets. Exact route/controller/service contract and authorization behavior are not yet established; inspect before modifying.
- Need verify that customer/supplier role filtering is applied in the database query before pagination, not in the browser.
- Need verify that party updates call real authenticated routes/controllers/services and enforce validation, tenancy, workspace, branch authorization, audit, revision and idempotency as appropriate.
- No backend blocker is confirmed yet. Record exact request/response fields and ownership contracts once inspected.

## Technical decisions

- Reuse existing domain services, policies, form requests, route middleware, Inertia props and frontend components.
- Keep server-side authorization authoritative; never rely on hidden UI controls as security.
- Preserve existing live Backend connections; do not replace them with mocks or prototypes.
- Treat money, stock, reservations and sales as successful only after the authoritative server response.
- Do not change another assistant's ownership areas or shared files without first reviewing ownership and dependencies.
- Keep changes small, scoped, and committed after each logical checkpoint.

## Dependencies and environment

- GitHub repository access is available and push permission is reported for the connected account.
- Runtime WAMP/MySQL/browser execution is not available through the GitHub connector; local execution and actual browser checks are therefore unverified unless a CI workflow performs them.
- No CI run for the starting SHA was returned by the queried branch workflow-runs endpoint; verify relevant workflow runs once a new commit/PR exists.
- Record external service dependencies only when a reviewed contract requires them.

## Tests and validation

- At bootstrap: no tests executed.
- GitHub Actions for starting SHA: no runs returned by branch-filtered query.
- Final acceptance must include PHP feature tests, MySQL 8.4 migration/workflow checks, TypeScript/frontend contract tests, lint/format, build, security checks, and browser/accessibility verification where executable.
- Never report local WAMP, manual browser, production, or mobile tests as passed unless actually executed.

## Exact next step

1. Read the existing operations/party product contract, route definitions, controller, service, request validation, model relationships and focused feature tests.
2. Trace the party index and update flow end to end; document the exact gap before making the first functional change.
3. Commit the reviewed contract/audit checkpoint, then implement the server-side party filter and real update operation first.
