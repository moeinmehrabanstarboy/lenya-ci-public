# Assistant 2 — Manufacturing, Factory & Project Accounting

> Last updated: 2026-12-05
> Status: `IN_PROGRESS` — core manufacturing and contract-accounting flows are implemented and exact-SHA GitHub CI is green; inventory-costing policy, WBS baselines and some advanced workflows remain.
> Source of truth: live GitHub branch refs, commit history, files and workflow results.

## 1. Mission and boundaries

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `assistant-2-manufacturing-project-accounting`
- Base branch: `development`
- Protected branch: `main` — unchanged.
- Integration owner: project coordinator. No self-merge into `development`.
- Never modify other assistant branches, delete branches, force-push, or rewrite history.

Assigned scope:
- Manufacturing BOM and formula management, versions, multi-level components, alternatives, yield, scrap and effective dates.
- Work centers and stations, production orders, production stages, reservations, material issues/receipts, operator/time tracking and order history.
- Manufacturing direct costs, variance, unit cost, WIP and profitability (subject to approved inventory valuation policy).
- Projects, contracts and revisions, milestones, subcontractors, finance allocations, documents, valuations and settlements.
- WBS stages, approved weights, weighted physical/financial progress, daily logs and project dashboards.

## 2. Branch and recovery state

- Current branch HEAD before this documentation refresh: `546bf1cdb24c85452697a540ad2ad20902035e2a`.
- Current `development` base: `d811ca0c6881a2ab9281a9a030ce6f978f34e58a`; branch is 228 commits ahead and 0 behind (GitHub compare reports 95 changed files).
- Manufacturing order writes now enforce active branch membership for reservation, status transitions, material issue, output, operation status, time logs and direct costs. Branch-specific BOM operations are copied only into orders for their own branch; time-log operators must belong to that same branch.
- The branch includes the two-parent development integration commit `d1a8e46cc738536fe08e6b92f6c6ea3ae70cce72`; no merge was made into `development`.
- PR #64: `https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/64`, Draft, target `development`, unmerged.
- `main` and other assistants' branches remain untouched.

## 3. Capability completion matrix

Percentages are implementation estimates only and are not test-pass claims.

| Capability | Estimated implementation | Remaining work |
|---|---:|---|
| BOM definition, versions, units, yield, scrap, validity and multi-level formulas | 85% | More edge-case and concurrency tests; Additional UI edge cases and nested BOM availability beyond the visible BOM list |
| BOM alternatives and per-order selection | 80% | Additional nested BOM UI edge cases; nested alternative selection is implemented and covered by Feature/Frontend contract tests |
| Work centers, stations and routing operations | 92% | MySQL concurrency edge cases and full browser-level interaction coverage |
| Production order lifecycle, reservations, issues, outputs and history | 90% | Automatic parent/child scheduling for semi-finished items and richer planned-vs-actual schedule |
| Separate semi-finished production orders | 70% | Automatic parent/child production-order orchestration is not implemented |
| Direct labor/overhead costs through shared Ledger | 70% | Planned-vs-actual cost sheets, period aggregation and cost variance report |
| Material cost, unit cost, WIP valuation and product profitability | 20% | Blocked pending explicit valuation-policy decision; not implemented as final accounting |
| Projects, parties, contracts, revisions, subcontractors and guarantee lifecycle | 92% | Full amendment approval/delta trail and broader contract balance reconciliation |
| Contract milestone schedule, invoicing and receipts | 92% | Settlement/correction reconciliation edge cases and guarantee-to-milestone traceability |
| Contract guarantees: issue, cap, expiry, release, private documents and audit | 95% | Additional lifecycle/concurrency edge cases and guarantee-to-milestone linkage |
| WBS hierarchy and approved weights | 80% | WBS version/change approvals and baseline revisions |
| Weighted physical and financial progress and daily reporting | 85% | Trend reports and planned-vs-actual progress dashboard |
| Valuations, journal posting, corrections and partial settlements | 80% | Full accounting reconciliation, edge-case tests and MySQL verification |
| Private project documents and downloads | 92% | Additional failure-mode and attachment-permission edge cases |
| RTL React/Inertia screens | 87% | Browser-level empty/error/loading and full interaction verification |
| Tenant/Workspace/Branch auth, finance permissions, audit and idempotency | 90% | Further concurrency and adversarial authorization review |
| CI, MySQL 8.4 and full quality evidence | 100% | Exact-SHA push and PR checks are green; local WAMP/MySQL validation remains pending |

Overall implementation estimate: **approximately 84%**. This is a scope-based engineering estimate, not a test-pass percentage.

## 4. Implemented files and architecture

### Database and domain

Migrations:
- `database/migrations/2026_12_04_130000_create_manufacturing_and_project_accounting_tables.php`
- `database/migrations/2026_12_04_140000_add_manufacturing_setup_idempotency.php`
- `database/migrations/2026_12_04_150000_add_project_document_idempotency.php`
- `database/migrations/2026_12_04_160000_link_project_valuation_items_to_contract_milestones.php`
- `database/migrations/2026_12_04_170000_create_project_accounting_contract_guarantees.php`
- `database/migrations/2026_12_04_180000_link_guarantees_project_documents.php`

The schema uses tenant/workspace composite keys, branch ownership, decimal quantities/amounts, audit metadata and idempotency keys. The milestone and guarantee-document FK migrations use driver-aware rollback handling: SQLite drops foreign keys by column list; MySQL drops the explicit FK name. The WBS self-referencing composite FK was reordered to create the referenced scoped unique key before the self-FK (MySQL requirement).

### Services, controllers and routes

- `app/Services/Manufacturing/ManufacturingService.php`
- `app/Services/Projects/ProjectAccountingService.php`
- `app/Http/Controllers/Manufacturing/ManufacturingController.php`
- `app/Http/Controllers/Projects/ProjectAccountingController.php`
- `routes/manufacturing.php`
- `routes/projects.php`
- Contract guarantee issue/release endpoints are routed through the same project/finance authorization context.
- `RecordAuditEvent` registers guarantee issue/release events, validates normalized audit metadata, and checks the guarantee subject against the current Tenant/Workspace.
- Module permissions are registered in `WorkspacePermissionCatalog`.

Manufacturing stock goes through the existing `SharedOperationsService`. Financial transactions and valuation journals go through Lenya's shared Ledger services. No parallel ledger or direct stock-balance mutation was added.

### Frontend

- `resources/js/pages/workspaces/manufacturing/index.tsx`
- `resources/js/pages/workspaces/manufacturing/order.tsx`
- `resources/js/pages/workspaces/projects/index.tsx`
- `resources/js/pages/workspaces/projects/show.tsx`
- `resources/js/pages/workspaces/projects/report.tsx`
- Workspace module entry points are guarded by module permissions.
- The manufacturing BOM page now exposes standard routing-operation creation, centre/station selection, standard minutes and finance-gated rates.
- Routing operation payloads use typed FormData reads; service queries are restricted to the user's visible branch work centres.
- Pages are Persian, RTL and responsive.

### Tests

- `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`
- `tests/Feature/Projects/ProjectAccountingWorkflowTest.php`
- `tests/Frontend/Assistant2/extension-contract.test.mjs`
- Frontend contract test is added to `npm run test:frontend:contracts`.
- Manufacturing tests cover routing-step creation/idempotency, planned operation minutes, branch-specific visibility, and finance-rate redaction for a branch-limited member.
- Guarantee Feature coverage checks amount caps, idempotent issuance, expiry display, idempotent release, private project-document links and both audit events.
- Manufacturing tests deny production-order writes from a non-member branch and enforce same-branch operator time logging.
- Project document tests simulate an audit failure and verify the private file and database row are cleaned up.

Feature scenarios include shared inventory movements, stock reservations/issues/receipts, BOM alternatives, separate semi-finished orders, tenant isolation, permission denial, WBS weighted progress, contract milestones, shared-ledger valuations, partial settlements and private document idempotency.

## 5. Technical decisions and safeguards

- No inventory valuation method was chosen. Material value, finished-goods unit cost, WIP and product profitability must remain unavailable/unposted until the product owner approves the valuation method and accounts.
- Contract guarantees are capped against the approved contract revision's guarantee amount, are idempotent, retain expired/released history, and are released with audit metadata. Guarantee financial amounts are not posted as a parallel Ledger balance.
- Semi-finished goods are supported using separate production orders. Automatic parent/child order orchestration remains open.
- Quantities and money use exact decimal/string arithmetic; no float arithmetic for persistent values.
- Material reservation, issue, release and receipt use SharedOperations inventory movements. There is no direct stock balance adjustment in manufacturing services.
- Project valuation posting uses the shared Ledger. Corrections reverse original journals instead of mutating posted entries.
- Project budgets, stage budgets and financial progress writes require finance.manage. Financial outputs are masked server-side without finance.view.
- Production and project actions use scoped queries, authorization, audit and idempotency where implemented.
- Production-order writes enforce active branch membership before side effects; operation time logs require the selected operator to belong to the same order branch.
- Guarantee supporting documents must belong to the same tenant, workspace and project and are downloaded through the existing private document authorization route.
- Uploaded private project files are deleted if the metadata/audit transaction fails.

## 6. CI and test evidence

Previous code baseline `546bf1cdb24c85452697a540ad2ad20902035e2a` passed all listed checks. Latest feature HEAD `f94e47998222a3dda80547ac570100d75f0e99b8` is currently under CI validation:

- Push workflow `assistant-2-validation` run `47477826446`: **in progress** at documentation update.
- Quality job: **success**, including SQLite migration rollback/reapply, frontend contract tests and production frontend build.
- MySQL 8.4 job: **success**, including all migrations, the full Laravel suite, `migrate:rollback --step=3` and re-application.
- Full MySQL 8.4 Laravel suite: previous baseline **success**; latest HEAD run `47477830369` is **in progress**.
- Security job and Composer/npm audits: **success**.
- Payment gateway job: **success**.
- Pint formatter job: **success**.
- Latest HEAD checks: `tests` (`47477830523`), `operations-mysql` (`47477830369`), `security-audit` (`47477830394`), `payment-gateway` (`47477830400`) are **in progress**; frontend format (`47477826456`) is **success**. PR #64 remains Draft and unmerged.
- Two MySQL rollback failures caused by explicitly named milestone and guarantee-document FKs were fixed by using the declared FK names for MySQL and column lists for SQLite. The complete exact-SHA CI then passed.
- Local PHP/Composer/Node/Vite/WAMP MySQL 8.4 have not been executed in this session; local validation on the user's environment remains outstanding.
- Tests were not weakened or deleted to obtain green status.

## 7. Remaining risks and dependencies

1. Product owner must approve inventory valuation method and posting mappings before material costing, WIP and final unit costs; no valuation policy has been invented or silently assumed.
2. Additional nested BOM UI edge cases, automatic parent/child production-order orchestration, and broader parent/child lifecycle coverage.
3. Add production cost sheets, planned-vs-actual variance and period reports after costing-policy approval.
4. Complete guarantee-to-milestone traceability and full contract amendment approval/delta trail.
5. Add WBS revision/change approvals and baseline comparisons; approved project progress trend chart is now implemented.
6. Expand settlement/correction, private-document failure, tenant/branch authorization and concurrency edge-case coverage; the current full CI baseline is green.
7. Full browser-level interaction tests and local WAMP/MySQL 8.4 verification remain outstanding.

## 8. Latest completed work

- Added BOM item idempotency keys and payload hashes required by the database schema.
- Added per-order BOM alternative selection with unit and ownership checks, quantity factor and cycle validation.
- Added semi-finished production workflow tests using separate production orders.
- Enforced minimum material consumption before order completion and sequential completion of production operations.
- Added overlap protection for operator time logs.
- Added project contract milestone editor and revision milestone display.
- Added branch-scoped BOM routing operations, branch/centre/station selection in the manufacturing UI, standard-minute schedule display and finance permission-gating for labor/overhead rates.
- Added tests for routing operation idempotency, calculated planned operation minutes, cross-branch read isolation and redaction of financial rates for members without finance.view.
- Enforced active branch checks for all production order write actions, plus same-branch operator time logging; filtered branch-specific routes when production orders are created.
- Fixed MySQL-only workstation audit and BOM cycle-query errors discovered by the full suite.
- Added a test proving a failed document audit removes the uploaded private file and leaves no document row.
- Enforced finance.manage for positive project/stage budgets and nonzero financial progress.
- Added project budget remaining calculation against allocated actual expenses.
- Added private document upload idempotency and file existence assertion.
- Linked valuation items to approved contract milestones, enforced milestone caps and added invoicing/receipt/remaining-balance progress to the project dashboard.
- Added contract guarantee records, issue and release services/routes/UI, revision guarantee-cap enforcement, expiry display and audit registry events.
- Added Feature and frontend contract tests for guarantee caps, retry safety, expiry and release audit history.
- Linked guarantees to private project documents from the same project only, with protected downloads and rollback cleanup.
- Added a Feature test proving document upload cleanup after audit failure.
- Made milestone and guarantee-document FK migrations rollback-safe on both SQLite and MySQL.
- Integrated the latest `development` store catalog fix into this work branch through a merge commit; `development` itself was not changed.
- Draft PR #64 remains unmerged.

## 9. Latest work and validation status

- Added automatic parent/child production-order orchestration for BOM lines with `supply_mode=manufacture`. Child orders are created recursively inside the parent transaction with deterministic idempotency keys and matching tenant/workspace/branch/warehouse scope.
- Parent material reservation and parent start are blocked until every manufactured child is completed. Parent cancellation recursively cancels only planned/reserved children and releases their stock reservations; cancellation is rejected if any child has started. A child attached to an active parent cannot be cancelled independently.
- The manufacturing order page shows supply mode and the linked child order status. Feature tests cover retry safety, cascade cancellation, released child reservations and the in-progress-child guard.
- Added planned-versus-actual conversion-cost reporting. Planned labor and overhead use BOM standard minutes multiplied by the per-minute rates; actual conversion cost aggregates posted labor, overhead and operation entries. The variance is actual minus planned. Material valuation and WIP are expressly excluded until the product owner selects an inventory valuation policy.
- Labor/overhead rates are labeled per standard minute in the BOM UI. Cost variance values are returned only to members with `finance.view`; costs and rates remain server-side redacted for other roles.
- Added WBS revision history with draft cloning, approval/supersession, draft-only stage editing, cycle checks, idempotency and before/after audit snapshots. Progress reports are pinned to their originating WBS revision and remain approvable against that historical revision after a newer baseline is approved.
- Added schedule baseline-versus-actual physical progress variance using each report's own WBS revision. The trend selects the latest 24 approved reports and then presents them chronologically.
- Added composite database constraints so a WBS parent cannot cross project/revision boundaries and a progress item cannot link a report and stage from different projects or WBS revisions. Existing progress items are backfilled from their report/stage links; the migration fails closed when legacy data is inconsistent.
- Contract revision approvals now supersede prior approved revisions. New valuations and guarantees must use the latest approved contract revision; corrections remain pinned to their original revision. Active guarantees from superseded revisions count against the current contract guarantee cap.
- Settlement now validates financial-account branch scope and persists the actual receipt time. Explicit receipt times are part of the idempotency payload; server-generated receipt times do not break retries. Additional Feature tests cover overpayment, branch mismatches, settlement timestamp retries, correction retries/reversals and carried-forward guarantee limits.
- Audit subject/metadata allowlists and normalization were extended for WBS and contract revision events. WBS audit snapshots redact budget values for users without `finance.view`.
- Current branch tip at the time of this documentation edit: `80ee7c465f07dd632c43b21ecbfb12ae32396bf5`; branch is 336 commits ahead of `development`, 0 behind. PR #64 remains open and Draft; no merge to `development` or change to `main` was performed.
- The previous exact-SHA validation found a PHP import-order issue after adding `QueryException` to a Feature test. The branch-specific Pint workflow corrected the import in the current branch tip. Full exact-tip validation including the new WBS scope migration is still pending; earlier failures must not be interpreted as a green final run.
- SQLite migration/rollback checks passed on the code revisions before the latest import-order-only correction and the WBS consistency migration. They must be re-run against the final exact tip. MySQL 8.4 must likewise complete migrations, full Laravel tests, and rollback/reapply on that tip.

## 10. Remaining work and explicit dependencies

1. Re-run the full SQLite, MySQL 8.4, frontend contract/build, security and payment workflows on the exact final branch SHA; resolve any newly exposed failures.
2. Expand MySQL concurrency coverage for production reservation and WBS/contract revision approval races. Current database locking and unique/idempotency checks are implemented, but concurrency behavior needs dedicated parallel-connection tests.
3. Add more parent/child nested-depth and cross-branch authorization edge cases, including full three-level cancellation/rollback scenarios.
4. Complete contract guarantee-to-milestone traceability and additional reconciliation edge cases; existing guarantee caps and milestone valuation links are in place.
5. Inventory valuation method is an explicit product-owner decision. FIFO, weighted average, WIP capitalization and material unit-cost reporting must remain unimplemented until that policy and posting mappings are approved.
6. Full local WAMP/MySQL 8.4 and browser interaction validation remain outstanding on the user's machine.

Keep PR #64 Draft and unmerged until all feasible tasks are complete, CI is green on the final exact SHA, and the coordinator receives the readiness report.
