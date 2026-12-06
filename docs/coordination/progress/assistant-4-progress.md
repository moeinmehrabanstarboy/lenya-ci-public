# Assistant 4 — Operations & Vertical UX Progress

> Durable handoff. Update this file before and after each logical implementation checkpoint.

## Mission and boundaries

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `assistant-4-operations-vertical-ux`
- Mission base commit: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- Latest checkpoint: `d6d739793595a9dd6dda2b79ae8cde07071772be` (progress file bootstrap)
- Scope: shared operations, customers/suppliers, Store, Restaurant, Gaming Center, Hospitality, and UX.
- Exclusions: payroll/tax/cheques; manufacturing/WIP/project accounting; subscriptions, external payments, loyalty, API, webhooks and import/export except documented consumer contracts.
- Do not modify `development`, `main`, or any other assistant branch. No branch deletion or force push.

## Current status

- Mission state: repository audit complete for party flows; first UI integration fix is planned.
- Actual overall progress: **4%**. This reflects branch/history bootstrap, tree inventory and end-to-end review of the priority party paths; vertical audits and implementation remain.
- Completed audit findings:
  - The customer/supplier filter already runs in the server Query Builder before `paginate(20)`; it includes `both` records for either relevant directory.
  - Existing server route `PATCH /workspaces/{workspace}/operations/parties/{party}`, Controller validation and `SharedOperationsService::updateParty()` already exist.
  - Service updates are transaction-scoped, lock the party row, enforce Tenant/Workspace scope, reject duplicate name/code and write an Audit event.
  - Branch-scoped users are intentionally denied access to the workspace-wide party directory; existing feature coverage checks read and update denial.
  - UI is stale/incorrect: it states server filtering and editing do not exist; its search submits to the general `/operations/parties` URL even on customer/supplier Store pages, dropping the vertical's `party_kind`; there is no party edit form/action; local filtering is applied only to the current page.
- Existing route/page families found:
  - Store live pages: overview, products, inventory, purchases, purchase payments, sales, orders, customers, suppliers, variants, returns and reports.
  - Restaurant: menu, floor, orders, reservations, billing and reports.
  - Gaming: sessions, stations, tariffs, services, reservations, waitlist and reports.
  - Hospitality: rooms, room types, rates, reservations, check-in, folio, housekeeping and reports.
  - These are inventories, not assertions that every flow has passed audit.

## Historical work inspected

- PR #42 (closed): live vertical page compatibility entries and operations dashboard. Do not duplicate.
- PR #54 (closed): backend audited gaming results and immutable purchase snapshots. Do not reimplement or modify its source branches.
- No existing PR currently uses this branch as its head (bootstrap audit).

## Files changed / unfinished work

- Mission code changes so far: none.
- Progress file was created in commit `d6d739793595a9dd6dda2b79ae8cde07071772be`.
- Local working-tree contents are not observable through GitHub connector; preserve and inspect them when using a local clone. No local changes have been deleted.
- Next planned code files:
  - `resources/js/components/workspaces/operations/operations-live-page.tsx`: correct search URL, remove current-page-only filtering, add real edit form using existing PATCH route, pass optimistic revision token.
  - `app/Services/Operations/SharedOperationsService.php`: validate optimistic timestamp/revision token within existing transaction and include revision facts in safe audit metadata.
  - `app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php`: validate optional expected update token.
  - `tests/Feature/Operations/StoreVerticalRoutesTest.php`: prove filter-before-pagination, search and stale-edit handling.
  - `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`: guard against regressing to wrong customer/supplier URL and missing real edit route.

## Backend contracts and ownership

- Party query: `pageData($workspaceId, $actor, 'parties', ['search', 'status', 'party_kind'])`; query scope is `tenant_id + workspace_id`, then type `whereIn([$partyKind, 'both'])`, search/status and ordering, followed by `paginate(20)->withQueryString()`.
- Store customer/supplier page mapping is `/workspaces/{workspace}/store/customers` and `/suppliers`; controller injects `party_kind` from the fixed page definition, not user input.
- Existing update endpoint: `PATCH /workspaces/{workspace}/operations/parties/{party}`; request fields: `name`, `code`, `type`, `phone`, `email`.
- Party unique indexes exist for (Tenant, Workspace, name) and (Tenant, Workspace, code). The DB remains the final concurrency guard.
- Add an optional optimistic token based on the record's current `updated_at`; do not store contact information in Audit metadata.
- Backend contract for the other vertical services has not yet been exhaustively audited. Reuse existing service/controller contracts and record any cross-assistant dependency before modifying shared files.

## Technical decisions

- No parallel domain tables/services or fake data.
- Backend authorization is authoritative.
- Do not expose Workspace-wide customer/supplier contact data to branch-only users. Keep the existing fail-closed behavior.
- Treat success state as successful only after Inertia/server success.
- For party list, server query controls filtering and pagination; browser must not filter only the current page.
- Use timestamp optimistic concurrency for party edits; preserve existing unique DB constraints and Audit behavior.
- No edit to other assistants' ownership areas.

## Dependencies and environment

- GitHub repository access and push permission are available.
- GitHub connector can inspect/update remote files and branch refs, but it does not expose a local WAMP/MySQL/browser session or local git working-tree status.
- CI/workflow status and MySQL 8.4 must be evaluated after a commit/PR triggers available workflows. No local/manual test is to be reported as passed unless actually executed.

## Tests and validation

- At bootstrap: no tests run.
- Existing focused tests found:
  - `tests/Feature/Operations/StoreVerticalRoutesTest.php` includes type filtering, update audit, cross-Workspace denial and branch-scoped denial.
  - `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs` covers vertical page/server workflows but does not yet assert the customer/supplier search URL or edit UI contract.
- Current change-set tests: pending implementation.
- Full required suite pending feature freeze: Operations, Store, Restaurant, Gaming, Hospitality, isolation, MySQL 8.4, concurrency, frontend contract, TypeScript, lint/format, build, browser/accessibility, security.

## Exact next step

1. Correct the customer/supplier search URL to preserve the fixed vertical kind and use server pagination only.
2. Add a visible edit action/form bound to the existing PATCH route with a stale-update token.
3. Add focused feature and frontend contract regression coverage.
4. Commit this checkpoint and trigger CI before moving to the next logical subsystem.
