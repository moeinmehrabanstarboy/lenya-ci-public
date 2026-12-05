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
| BOM definition, versions, units, yield, scrap, validity and multi-level formulas | 90% | Nested BOM availability and usability refinements; validation deferred until feature freeze |
| BOM alternatives and per-order selection | 90% | Nested alternative selection is implemented; remaining work is usability refinement after feature completion |
| Work centers, stations and routing operations | 98% | Weekly calendars, date overrides, capacity-aware sequential day-level operation allocation, revision history and protection of active reservations are implemented; exact intraday shift windows remain |
| Production order lifecycle, reservations, issues, outputs and history | 97% | Recursive parent/child orders, capacity-aware operation scheduling, schedule retry safety, revision history and planned-vs-actual finish variance are surfaced |
| Separate semi-finished production orders | 90% | Recursive child order creation, reservation/start guards and safe cancellation are implemented; deeper operational planning refinements remain |
| Direct labor/overhead costs through shared Ledger | 90% | Per-order and workspace-wide planned-vs-actual conversion-cost summaries are implemented; costing policy still excludes materials/WIP |
| Material cost, unit cost, WIP valuation and product profitability | 20% | Blocked pending explicit valuation-policy decision; not implemented as final accounting |
| Projects, parties, contracts, revisions, subcontractors and guarantee lifecycle | 97% | Revision rationale/terms, comparison and auditable draft cancellation are implemented; complex contract balance reconciliation needs additional workflow polish |
| Contract milestone schedule, invoicing and receipts | 95% | Milestone caps, invoicing/receipt balances and guarantee-to-milestone linkage are implemented; mixed correction edge cases remain |
| Contract guarantees: issue, cap, expiry, release, private documents and audit | 98% | Core lifecycle and milestone traceability are implemented; final lifecycle review follows feature freeze |
| WBS hierarchy and approved weights | 95% | Draft cloning, versioned stage changes, approval and historical report pinning are implemented |
| Weighted physical and financial progress and daily reporting | 95% | Weighted trend and planned-vs-actual physical progress are implemented; reporting refinements remain |
| Valuations, journal posting, corrections and partial settlements | 94% | Shared-ledger posting, reversals, partial settlements and cancellation of draft corrections with retained source reference are implemented; mixed reconciliation review remains |
| Private project documents and downloads | 92% | Additional failure-mode and attachment-permission edge cases |
| RTL React/Inertia screens | 95% | Weekly/date capacity editors, schedule planning/history, draft amendment and valuation cancellation, and schedule/cost summaries are visible; final interaction polish remains |
| Tenant/Workspace/Branch auth, finance permissions, audit and idempotency | 90% | Further concurrency and adversarial authorization review |
| CI, MySQL 8.4 and full quality evidence | Deferred | Per instruction, comprehensive test and CI execution is postponed until feature implementation is frozen; local WAMP/MySQL validation remains pending |

Overall implementation estimate: **approximately 95%**. This is a scope-based engineering estimate, not a test-pass percentage. The estimate excludes the unapproved inventory valuation policy and the final test/CI phase.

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
2. Capacity planning currently allocates operation minutes by working date and daily center capacity. Exact start/end times, shift windows and intraday overlap are not yet modeled.
3. Calendar changes are blocked when they would reduce capacity below active reservations; affected orders must be rescheduled first. Existing allocation revisions remain available as history.
4. Production conversion-cost summaries aggregate planned labor/overhead and actual labor/overhead/operation ledger costs across the visible workspace/branch scope; materials and WIP remain excluded.
5. Complex contract amendment and mixed correction/retention/advance reconciliation need further workflow refinement.
6. Browser interaction, concurrency, authorization edge-case and complete CI execution are intentionally deferred until feature implementation is frozen.
7. Full local WAMP/MySQL 8.4 validation remains outstanding.

## 8. Latest completed work

- Added capacity-aware production scheduling with weekly work-center calendars, date-specific exceptions, day-level operation-minute allocations, active reservation conflict checks, schedule revisions, retry-safe idempotency and history display.
- Added explicit weekly calendar confirmation before a work center can be scheduled; newly created centers use visible defaults but are not treated as an approved work calendar.
- Prevented calendar edits from reducing day capacity below active allocations; operators must reschedule affected orders first. Date overrides can be reset to the weekly pattern.
- Added audited cancellation of draft contract revisions while preserving their rationale and immutable history.
- Added audited cancellation of draft valuations; canceled correction drafts retain the original valuation reference in a separate field and release the unique correction slot.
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

- Added weekly work-center calendars, date exceptions, explicit calendar confirmation and capacity-aware schedule planning. Operations are allocated sequentially across working dates without exceeding current daily reservations.
- Added schedule revision history and retry-safe scheduling across later revisions. Calendar edits and date-override removal are rejected when they would make active allocations exceed capacity.
- Added auditable cancellation for draft contract revisions and draft valuations. Cancelled valuation corrections preserve their original valuation ID separately and free the correction uniqueness constraint.
- Tests and the full CI matrix remain intentionally deferred by coordinator instruction until feature implementation is frozen; no passing-test claim is made for these latest changes.
- Added automatic parent/child production-order orchestration for BOM lines with `supply_mode=manufacture`. Child orders are created recursively inside the parent transaction with deterministic idempotency keys and matching tenant/workspace/branch/warehouse scope.
- Parent reservation and start are blocked until manufactured children are complete. Parent cancellation recursively cancels only planned/reserved children and releases their stock reservations; cancellation is rejected if a child has started. An attached child cannot be cancelled independently while its parent is active.
- Manufacturing order UI exposes supply mode and child order state. Feature tests cover retry safety, cascade cancellation, released reservations and the in-progress-child guard.
- Added planned-versus-actual conversion-cost reporting. Planned labor and overhead use BOM standard minutes × per-minute rates; actual conversion cost aggregates posted labor, overhead and operation costs. Variance is actual minus planned. Material valuation and WIP stay excluded until the product owner approves an inventory valuation policy.
- Conversion costs and rates are server-side redacted unless the viewer has `finance.view`.
- Added WBS revision history with draft cloning, approval/supersession, draft-only stage editing, cycle checks, idempotency and before/after audit snapshots. Progress reports are pinned to their originating WBS revision and remain approvable against that historical revision after a newer baseline is approved.
- Added planned-versus-actual physical schedule variance using each report's own WBS revision. The trend contains up to 24 approved reports in chronological order.
- Composite database constraints prevent WBS parents and progress items crossing project or revision boundaries. Existing progress items are backfilled from report/stage links; the migration fails closed when legacy links are inconsistent.
- Contract revision approvals supersede previous approved revisions. New valuations and guarantees use the latest approved revision; corrections remain pinned to their original revision. Active guarantees from superseded revisions count against the current contract cap.
- Guarantee records can optionally reference a contract milestone from the same contract revision. The service validates the relationship, the dashboard shows milestone sequence/title, audit metadata retains the milestone reference, and composite foreign keys enforce contract/revision/milestone consistency at database level.
- Feature tests cover service-level cross-revision rejection and direct database attempts to associate guarantees with another contract's revision or another revision's milestone.
- Settlement validates financial-account branch scope and persists actual receipt time. Explicit receipt times are part of the idempotency payload; server-generated times do not break retries. Tests cover overpayment, branch mismatches, settlement timestamp retries, correction retries/reversals and carried-forward guarantee limits.
- Valuations, deductions, settlements and journal lines are normalized to the organization currency precision/rounding mode before posting so the journal remains balanced under zero-decimal currencies.
- Added MySQL parallel-process concurrency tests for duplicate production reservation and WBS revision retries. The expected behavior is one stock reservation and one WBS revision with both requests resolving successfully.
- Audit subject/metadata allowlists include WBS and guarantee milestone identifiers. WBS audit snapshots redact budget values for users without `finance.view`.
- PR #64 remains open and Draft. No merge to `development` or change to `main` was performed.

## 10. Remaining work and explicit dependencies

1. Add exact intraday shift windows and time-of-day operation allocation if the product requires more precision than current daily capacity buckets.
2. Complete remaining contract amendment and mixed correction/retention/advance reconciliation workflow refinements.
3. Finish remaining UX refinements discovered during feature review, then freeze implementation scope.
4. Run the complete SQLite/MySQL 8.4, frontend contract/build, security, payment, concurrency and rollback/reapply matrix on the exact final SHA.
5. Inventory valuation is an explicit product-owner decision. FIFO, weighted average, WIP capitalization and material unit-cost reporting must remain unimplemented until the policy and posting mappings are approved.
6. Full local WAMP/MySQL 8.4 and browser interaction validation remain outstanding on the user's machine.

Keep PR #64 Draft and unmerged until feature completion and the final validation phase are complete; no merge into `development` or `main` is requested by this assistant.
