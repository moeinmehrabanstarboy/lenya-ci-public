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

- Mission state: party/customer/supplier checkpoint committed; Hospitality reservation date/availability/branch-authorization test coverage is the active workstream.
- Actual overall progress: **10%**. Repository/history audit, customer/supplier end-to-end review and the first revision-safe party UI/backend checkpoint are complete; vertical audit and feature work remain.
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

- Mission code checkpoint committed in `e83612c23b02b76f88f6b44234c693bbe89d11e0`: Store party UI, Controller/Service update revision+idempotency, append-only party history migration, and Feature/Frontend regression tests.
- Progress file bootstrapped in `d6d739793595a9dd6dda2b79ae8cde07071772be` and party audit checkpoint updated in `9e3fb7605752123ab5d7cfaaa546df4fe236e5d2`.
- Current CI lint issue being fixed in this checkpoint: unused `useMemo` import left behind after switching party list to server filtering.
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
- Party edits use monotonic `revision`, required `expected_revision`, payload-hash Idempotency and append-only `operations_party_events`; Audit metadata contains only changed field names and type/revision transitions, not contact values.
- Backend contract for the other vertical services has not yet been exhaustively audited. Reuse existing service/controller contracts and record any cross-assistant dependency before modifying shared files.

## Technical decisions

- No parallel domain tables/services or fake data.
- Backend authorization is authoritative.
- Do not expose Workspace-wide customer/supplier contact data to branch-only users. Keep the existing fail-closed behavior.
- Treat success state as successful only after Inertia/server success.
- For party list, server query controls filtering and pagination; browser must not filter only the current page.
- Use revision-based optimistic concurrency for party edits; preserve existing unique DB constraints and Audit behavior.
- No edit to other assistants' ownership areas.

## Dependencies and environment

- GitHub repository access and push permission are available.
- GitHub connector can inspect/update remote files and branch refs, but it does not expose a local WAMP/MySQL/browser session or local git working-tree status.
- CI/workflow status and MySQL 8.4 must be evaluated after a commit/PR triggers available workflows. No local/manual test is to be reported as passed unless actually executed.

## Tests and validation

- GitHub Actions for implementation SHA `e83612c23b02b76f88f6b44234c693bbe89d11e0`: SQLite workflow regression tests passed; SQLite migrations rolled back and reapplied; security dependency audit passed; static checks failed solely on an unused `useMemo` import in the party UI. Frontend contracts and production build were skipped because static checks halted the job.
- MySQL 8.4 migration step passed. The full Laravel suite on SHA `e83612c23b02b76f88f6b44234c693bbe89d11e0` completed with 656 passed, 1 failed, 1 skipped (5,021 assertions); the only failure was a new supplier-paging assertion expecting 25 instead of 26. The 26th row is the intentionally shared `both` party, which belongs in both lists. Corrected expectation is committed as `b9218eeb11035812a4da6d96dba15b3d49f5140e`; verification on that SHA is running.
- No local WAMP/browser test was executed.
- Existing focused tests found:
  - `tests/Feature/Operations/StoreVerticalRoutesTest.php` includes type filtering, update audit, cross-Workspace denial and branch-scoped denial.
  - `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs` covers vertical page/server workflows but does not yet assert the customer/supplier search URL or edit UI contract.
- New tests were added for customer/supplier filtering before pagination, server search, update replay, stale revision, workspace isolation and branch authorization. The frontend contract was extended for server-side party filters and the revision-safe edit route. CI has not yet executed the frontend contract after the unused-import fix.
- Full required suite pending feature freeze: Operations, Store, Restaurant, Gaming, Hospitality, isolation, MySQL 8.4, concurrency, frontend contract, TypeScript, lint/format, build, browser/accessibility, security.

## Active workstream checkpoint — Hospitality reservation validation

- Backend review confirms `HospitalityService::availability()` excludes non-ready rooms, insufficient room capacity, and room/date overlaps; the overlap predicate uses half-open date ranges (`existing.arrival < requested.departure` and `existing.departure > requested.arrival`).
- `createReservation()` locks the branch-scoped room row before checking overlap, then persists an idempotency hash, reservation event and audit record.
- `updateReservationDates()` checks revision/status, keeps check-in date fixed after arrival, only extends an active stay, locks the room, rechecks rate coverage and overlapping reservations, and updates the open folio when a checked-in stay is extended.
- Authorization context denies a user with active branch assignments from reading or writing another branch in the same Workspace.
- Coverage gap: repository tree currently contains only `tests/Feature/Hospitality/HospitalityBillingWorkflowTest.php`; no dedicated test class for availability/date updates/branch-only access was found.
- Added `tests/Feature/Hospitality/HospitalityReservationWorkflowTest.php` with three focused scenarios: adjacent versus overlapping ranges and revision/idempotency; checked-in stay extension updates the open folio; branch-scoped members cannot read or write another branch.
- Hospitality Feature tests ran against MySQL 8.4 on SHA `03e38944dfa32b8d2755391464224b754f63c50d`: two of three new scenarios passed (availability/overlap/revision/idempotency and checked-in extension/folio); the branch-access scenario initially failed because the test called `CreateBranch` directly after HTTP requests had cleared `CurrentTenant`. The test now explicitly restores the tenant context before the direct service call.
- The full suite result on SHA `03e38944dfa32b8d2755391464224b754f63c50d` was 659 passed, 1 failed, 1 skipped (5,079 assertions); the one failure was the branch test setup issue and is fixed. On SHA `f46f487d17f480bcee3c522ae5b633bad5b85933`, static checking stopped at one Pint style issue in the new test file (`Collection` import/PHPDoc); this has been corrected in the current checkpoint. Frontend Oxfmt verification is still pending.

## Active workstream checkpoint — Restaurant reservation and Waitlist

- Reviewed live routes/controller/service and Frontend page. Restaurant operations use branch-scoped endpoints under `/workspaces/{workspace}/branches/{branch}/restaurant`.
- Existing Restaurant Feature tests cover menu, dining tables, order creation/idempotency, modifiers, order state transitions/cancellation, split bills/ledger payments, and basic branch authorization; they contain no dedicated reservation or Waitlist test.
- Service contracts inspected: reservation create is branch-scoped, future-dated, UTC-normalized and payload-hash idempotent; confirmation locks reservation and table, checks table status/capacity/area, then rejects schedule overlap and active orders; transitions require revision and allowed state, cancellation/no-show reasons, and no-show only after end time. Waitlist create and transitions similarly use revisions, locks, payload hashes, event history and required cancellation reason.
- Planned focused cases: duplicate reservation replay and mismatched-key payload rejection; table confirmation overlap defense; cancellation reason; no-show time gate; waitlist replay/state history, required cancellation reason and stale revision; branch assignment cannot access another branch.
- Added `tests/Feature/Restaurant/RestaurantReservationWorkflowTest.php` with three focused end-to-end scenarios: reservation create/confirm/cancel/no-show with idempotency and overlapping-table protection; Waitlist create/replay/ready/cancel/revision history; branch-member read/write denial for another branch.
- No production Restaurant code changed in this checkpoint; the tests must pass on both SQLite and MySQL 8.4 before the next backend change.

## Latest CI checkpoint

- Current branch head before this checkpoint: `182e0e4e1f5695ba0fe4bd9a8e7b15b75474d538`.
- Security Audit on this SHA: success.
- Tests workflow: SQLite purchase receipt tests, SQLite workflow regressions, SQLite migration rollback/reapply and Laravel Pint passed. JS check passed with no warnings in 197 files. Changed-frontend Oxfmt check still fails on `resources/js/components/workspaces/operations/operations-live-page.tsx` and `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`; OpenAPI, frontend contract and build steps were skipped after this failure.
- MySQL 8.4 full test workflow and payment-gateway workflow were still running at last observation.
- No local WAMP, manual browser, production or mobile test was executed.

## Exact next step

1. Add `tests/Feature/Restaurant/RestaurantReservationWorkflowTest.php` with reservation and Waitlist replay, state-transition, table-overlap and branch authorization tests; keep production service unchanged unless a regression proves a defect.
2. Resolve Oxfmt on the two changed frontend files using the formatter used by CI, then rerun the full static quality checks.
3. Verify current MySQL 8.4 run including the corrected Hospitality branch test, then proceed to Restaurant/Gaming/Store UX and accessibility gaps.
4. Update this progress file and commit each logical checkpoint; keep PR #67 Draft until the complete mission is validated.
